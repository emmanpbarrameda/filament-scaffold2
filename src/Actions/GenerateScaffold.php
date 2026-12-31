<?php

namespace Emmanpbarrameda\FilamentScaffold2\Actions;

use Emmanpbarrameda\FilamentScaffold2\Generators\FactoryWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\MigrationWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\ModelWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\ResourceLabelWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\RouteWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\SeederWriter;
use Emmanpbarrameda\FilamentScaffold2\Integrations\ApiServiceGenerator;
use Emmanpbarrameda\FilamentScaffold2\Integrations\ShieldPolicyGenerator;
use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldNotifier;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldValidator;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;

/******
 * ! src/Actions/GenerateScaffold.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold pipeline (writes the files and runs the commands)
 * - Runs on "Create Scaffold" (page) and on `php artisan scaffold2:make` (terminal)
 * ******/
final class GenerateScaffold
{
    /******
     * ! MARK: PIPELINE
     * - The ORDER of the steps matters:
     *   the migration (+ migrate) and the model must exist BEFORE make:filament-resource --generate,
     *   otherwise the generated form/table can't read the columns;
     *   caches are cleared BEFORE Shield, which runs in a fresh PHP process
     * ******/
    public static function handle(array $data): void
    {
        // STEP 0: Some Artisan commands read the STDIN constant, which isn't defined in a web request
        if (!defined('STDIN')) {
            define('STDIN', fopen('php://stdin', 'r'));
        }

        /******
         * STEP 1: Server-side validation (mirrors the form rules), before anything is written
         * ? detector: Scaffold validation (server side)
         * ******/
        ScaffoldValidator::validateData($data);

        $tableName = $data['Table Name'];
        $modelName = Naming::getFileName($data['Model']);
        $panelId = Filament::getCurrentPanel()?->getId() ?? Filament::getDefaultPanel()->getId();
        $warnings = [];
        $notes = [];

        // STEP 2: Migration (written in full, then migrated so --generate sees the columns)
        if ($data['create_migration'] ?? false) {
            $warnings[] = self::createMigration($data, $tableName);
        }

        // STEP 3: Model (must exist before make:filament-resource)
        if ($data['create_model'] ?? false) {
            $warnings[] = self::createModel($data, $modelName);
        }

        /******
         * STEP 4: Factory (also needed by "Fake data" sample data)
         * ? detector: Factory writer (fake data per column)
         * ******/
        if (($data['create_factory'] ?? false) || ($data['seed_mode'] ?? 'none') === 'fake') {
            self::createFactory($data, $modelName);
        }

        /******
         * STEP 4.1: Sample data: write the seeder, then run it when asked.
         * After the migration, the model and the factory, which the seeder uses
         * ? detector: Seeder writer (sample data)
         * ******/
        if (in_array($data['seed_mode'] ?? 'none', ['fake', 'rows'], true)) {
            [$note, $warning] = self::createSeeder($data, $tableName, $modelName);
            $notes[] = $note;
            $warnings[] = $warning;
        }

        // STEP 5: Filament resource
        if ($data['create_resource'] ?? false) {
            self::createResource($data, $modelName, $panelId);

            // STEP 5.1: Column labels → ->label('...') in the generated form and table
            [$note, $warning] = self::applyLabels($data, $modelName);
            $notes[] = $note;
            $warnings[] = $warning;
        }

        /******
         * STEP 6: Controller + route
         * ? detector: Route writer (routes/web.php)
         * ******/
        if ($data['create_controller'] ?? false) {
            self::createController($modelName);

            if ($data['create_route'] ?? false) {
                RouteWriter::addRoutes($tableName, $modelName);
            }
        }

        // STEP 7: Clear caches in-process (Laravel + Filament panel components),
        // before Shield, so its fresh boot discovers the new resource
        self::clearCaches();

        /******
         * STEP 8: Policy + permissions (Filament Shield, separate PHP process)
         * ? detector: Shield policy + permissions (shield:generate)
         * ******/
        if (($data['create_policy'] ?? false) && ($data['create_resource'] ?? false) && ShieldPolicyGenerator::isAvailable()) {
            $warnings[] = ShieldPolicyGenerator::generateShieldPolicy($modelName, $panelId);
        }

        /******
         * STEP 9: API service
         * ? detector: API service (rupadana/filament-api-service)
         * ******/
        if (($data['create_api'] ?? false) && ApiServiceGenerator::isAvailable()) {
            ApiServiceGenerator::generateApiService($modelName, $panelId);
        }

        // STEP 10: Final notification, with the notes and warnings collected above (nulls = nothing to say)
        self::notifyDone(
            $modelName,
            array_values(array_filter($warnings, fn($warning) => $warning !== null)),
            array_values(array_filter($notes, fn($note) => $note !== null)),
        );
    }

    /******
     * ! MARK: STEPS
     * ******/

    /******
     * ? detector: Migration writer (create table file)
     * ******/
    /** @return string|null A warning when the table already exists. */
    private static function createMigration(array $data, string $tableName): ?string
    {
        if (DbSchema::hasTable($tableName)) {
            return "Table <b>{$tableName}</b> already exists, so no migration was created.";
        }

        $migrationPath = database_path('migrations/' . date('Y_m_d_His') . "_create_{$tableName}_table.php");
        File::put($migrationPath, MigrationWriter::buildMigration($data));

        if ($data['run_migrate'] ?? false) {
            Artisan::call('migrate', ['--no-interaction' => true]);
        }

        return null;
    }

    /******
     * ? detector: Model writer (fillable, belongsTo)
     * ******/
    /**
     * @return string|null A warning when the model file already exists (it is never overwritten)
     *                     or when a related model is missing (that belongsTo() is left out).
     */
    private static function createModel(array $data, string $modelName): ?string
    {
        $modelPath = app_path("Models/{$modelName}.php");
        $relations = ModelWriter::relations($data);

        if (File::exists($modelPath)) {
            $warning = "Model <b>{$modelName}</b> already exists and was not overwritten.";

            if ($relations !== []) {
                $warning .= ' Add the relationship yourself: <code>' . e(implode(', ', array_map(fn($r) => "{$r['method']}()", $relations))) . '</code>.';
            }

            return $warning;
        }

        [$relations, $missing] = ModelWriter::splitRelations($data, $modelName);

        File::ensureDirectoryExists(dirname($modelPath));
        File::put($modelPath, ModelWriter::buildModel($data, $relations));

        if ($missing === []) {
            return null;
        }

        return implode('<br>', array_map(
            fn($r) => 'No <b>App\\Models\\' . e($r['model']) . '</b> model, so <code>' . e($r['method']) . '()</code> was not added. Create that model, then add the relationship.',
            $missing,
        ));
    }

    // An existing factory is kept (it may be hand-edited)
    private static function createFactory(array $data, string $modelName): void
    {
        $path = base_path(FactoryWriter::path($modelName));

        if (File::exists($path)) {
            return;
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, FactoryWriter::buildFactory($data));
    }

    /******
     * - An existing seeder is kept and still run when asked (it may be hand-edited)
     * - A failed run is a warning, not an error: the files are already written, and the usual causes
     *   (an empty related table, a required column without data) are fixed in the data, not here
     * ******/
    /** @return array{0: string|null, 1: string|null} [note, warning] for the final notification */
    private static function createSeeder(array $data, string $tableName, string $modelName): array
    {
        $path = base_path(SeederWriter::path($modelName));
        $command = 'php artisan db:seed --class=' . $modelName . 'Seeder';

        // STEP 1: Write the seeder
        if (!File::exists($path)) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, SeederWriter::buildSeeder($data));
        }

        if (!($data['run_seeder'] ?? false)) {
            return ['Sample data: run <code>' . e($command) . '</code> to add it.', null];
        }

        // STEP 2: Run it, and count the rows it added
        if (!DbSchema::hasTable($tableName)) {
            return [null, "The seeder was not run: table <b>{$tableName}</b> doesn't exist yet. Run <code>" . e($command) . '</code> after migrating.'];
        }

        try {
            $before = DB::table($tableName)->count();
            Artisan::call('db:seed', ['--class' => SeederWriter::className($modelName), '--force' => true, '--no-interaction' => true]);
            $added = DB::table($tableName)->count() - $before;

            return ["Sample data: {$added} row(s) added to <b>{$tableName}</b>.", null];
        } catch (Throwable $e) {
            Log::warning('[filament-scaffold2] Seeder failed', ['exception' => $e]);

            return [null, 'The seeder failed: ' . e(Str::limit($e->getMessage(), 300)) . ' Fix the data, then run <code>' . e($command) . '</code>.'];
        }
    }

    /******
     * - --generate builds the form & table from the DB columns,
     *   in the v4/v5 layout (Resource + Schemas/ + Tables/ + Pages/)
     * - A simple resource also gets --not-embedded: without it, Filament puts the form and the table
     *   inside the Resource; with it, they get their own Schemas/ and Tables/ files like any other resource
     * - A failure here is logged and rethrown, so the page shows "Scaffold failed"
     * ******/
    private static function createResource(array $data, string $modelName, string $panelId): void
    {
        $options = [
            'model' => $modelName,
            '--generate' => true,
            '--force' => true,
            '--panel' => $panelId,
            '--no-interaction' => true,
        ];

        if ($data['simple_resource'] ?? false) {
            $options['--simple'] = true;
            $options['--not-embedded'] = true;
        }

        if ($data['soft_delete'] ?? false) {
            $options['--soft-deletes'] = true;
        }

        try {
            Artisan::call('make:filament-resource', $options);
            Log::info('[filament-scaffold2] make:filament-resource output', ['output' => Artisan::output()]);
        } catch (Throwable $e) {
            Log::error('[filament-scaffold2] Resource generation failed', ['exception' => $e]);

            throw $e;
        }
    }

    /******
     * ? detector: Column labels writer (->label() in the resource)
     * ******/
    /** @return array{0: string|null, 1: string|null} [note, warning] for the final notification */
    private static function applyLabels(array $data, string $modelName): array
    {
        $result = ResourceLabelWriter::apply($modelName, $data['Table'] ?? []);

        $note = $result['applied'] === []
            ? null
            : 'Labels applied to ' . count($result['applied']) . ' ' . (count($result['applied']) === 1 ? 'field' : 'fields') . '.';

        $warnings = [];
        if ($result['kept'] !== []) {
            $warnings[] = 'Kept the existing label for <b>' . e(implode(', ', $result['kept'])) . '</b> (the resource already had one).';
        }
        if ($result['missing'] !== []) {
            $warnings[] = 'Could not apply the label for <b>' . e(implode(', ', $result['missing'])) . '</b>; set it manually in the resource.';
        }
        $warning = $warnings === [] ? null : implode('<br>', $warnings);

        return [$note, $warning];
    }

    private static function createController(string $modelName): void
    {
        Artisan::call('make:controller', [
            'name' => "{$modelName}Controller",
            '--model' => $modelName,
            '--resource' => true,
            '--no-interaction' => true,
        ]);
    }

    /******
     * ! MARK: HELPERS
     * ******/

    /******
     * - Clears Laravel's caches AND Filament's cached panel components
     * - The panel cache must be cleared EXPLICITLY: Filament only hooks filament:optimize-clear into
     *   optimize:clear when runningInConsole(), and the page runs in a WEB request. Without it, a panel
     *   cached by `php artisan optimize` / filament:cache-components never discovers the new resource
     *   (missing from the sidebar and the Shield Roles page)
     * - filament:clear-cached-components, not filament:optimize-clear: the latter also runs icons:clear,
     *   which blade-icons only registers in the console ("no commands in the icons namespace")
     * - Never fatal; a failed clear only means a manual `php artisan optimize:clear` is needed
     * ******/
    public static function clearCaches(): void
    {
        foreach (['optimize:clear', 'filament:clear-cached-components'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable $e) {
                Log::warning("[filament-scaffold2] {$command} failed", ['message' => $e->getMessage()]);
            }
        }
    }

    /******
     * ? detector: Scaffold notifications (toast, database, terminal)
     * ******/
    /**
     * @param  array<string>  $warnings
     * @param  array<string>  $notes
     */
    private static function notifyDone(string $modelName, array $warnings, array $notes = []): void
    {
        $body = 'The scaffold for <b>' . e($modelName) . '</b> has been created.';
        if ($notes !== []) {
            $body .= '<br>' . implode('<br>', $notes);
        }
        if ($warnings !== []) {
            $body .= '<br><br>' . implode('<br>', $warnings);
        }

        ScaffoldNotifier::notify(
            Notification::make()
                ->success()
                ->persistent()
                ->title('Scaffold created')
                ->body(new HtmlString($body))
                ->icon('heroicon-o-cube-transparent')
        );
    }
}
