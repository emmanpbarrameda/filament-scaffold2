<?php

namespace Emmanpbarrameda\FilamentScaffold2\Actions;

use Emmanpbarrameda\FilamentScaffold2\Generators\FactoryWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\MigrationWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\ModelWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\RouteWriter;
use Emmanpbarrameda\FilamentScaffold2\Generators\SeederWriter;
use Emmanpbarrameda\FilamentScaffold2\Integrations\ApiServiceGenerator;
use Emmanpbarrameda\FilamentScaffold2\Integrations\ShieldPolicyGenerator;
use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/******
 * ! src/Actions/PreviewScaffold.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold preview (dry run)
 * - Used by the "Preview" button and by `php artisan scaffold2:make` (plan and --dry-run)
 * - Follows the same steps and checks as GenerateScaffold, but writes nothing and runs no command
 * - The migration, model and route come from the same writers as the real run, so the preview is exactly
 *   what Create Scaffold writes; the Filament resource can only be listed (Filament generates it)
 * ******/
final class PreviewScaffold
{
    /******
     * ! MARK: BUILD THE PREVIEW
     * ******/

    /**
     * @return array{error: string|null, steps: list<array{0: string, 1: string}>, code: array<string, array{0: string, 1: string}>}
     *               steps: [level (create|skip|warn|run), html text]; code: title => [path, code]
     */
    public static function build(array $data): array
    {
        $data['Table'] = array_values($data['Table'] ?? []);
        $preview = ['error' => null, 'steps' => [], 'code' => []];

        /******
         * STEP 1: Same server-side validation as Create Scaffold
         * ? detector: Scaffold validation (server side)
         * ******/
        try {
            ScaffoldValidator::validateData($data);
        } catch (InvalidArgumentException $e) {
            $preview['error'] = $e->getMessage();

            return $preview;
        }

        $tableName = $data['Table Name'];
        $modelName = Naming::getFileName($data['Model']);

        /******
         * STEP 2: Migration
         * ? detector: Migration writer (create table file)
         * ******/
        if ($data['create_migration'] ?? false) {
            if (DbSchema::hasTable($tableName)) {
                $preview['steps'][] = ['skip', 'Migration skipped: table <b>' . e($tableName) . '</b> already exists.'];
            } else {
                $path = 'database/migrations/' . date('Y_m_d_His') . "_create_{$tableName}_table.php";
                $preview['steps'][] = ['create', 'Create <code>' . e($path) . '</code>'];
                $preview['code']['Migration'] = [$path, MigrationWriter::buildMigration($data)];

                if ($data['run_migrate'] ?? false) {
                    $preview['steps'][] = ['run', 'Run <code>php artisan migrate</code>'];
                }
            }
        }

        /******
         * STEP 3: Model (+ belongsTo relations)
         * ? detector: Model writer (fillable, belongsTo)
         * ******/
        if ($data['create_model'] ?? false) {
            $path = "app/Models/{$modelName}.php";

            if (File::exists(base_path($path))) {
                $preview['steps'][] = ['skip', 'Model <b>' . e($modelName) . '</b> already exists and will not be overwritten.'];
            } else {
                [$relations, $missing] = ModelWriter::splitRelations($data, $modelName);
                $preview['steps'][] = ['create', 'Create <code>' . e($path) . '</code>'];
                $preview['code']['Model'] = [$path, ModelWriter::buildModel($data, $relations)];

                foreach ($missing as $relation) {
                    $preview['steps'][] = ['warn', 'No <b>App\\Models\\' . e($relation['model']) . '</b> model, so <code>' . e($relation['method']) . '()</code> will not be added.'];
                }
            }
        }

        /******
         * STEP 4: Factory (also needed by "Fake data" sample data)
         * ? detector: Factory writer (fake data per column)
         * ******/
        $seedMode = $data['seed_mode'] ?? 'none';

        if (($data['create_factory'] ?? false) || $seedMode === 'fake') {
            $path = FactoryWriter::path($modelName);

            if (File::exists(base_path($path))) {
                $preview['steps'][] = ['skip', 'Factory <code>' . e($path) . '</code> already exists and will not be overwritten.'];
            } else {
                $preview['steps'][] = ['create', 'Create <code>' . e($path) . '</code> (fake data for every column)'];
                $preview['code']['Factory'] = [$path, FactoryWriter::buildFactory($data)];
            }
        }

        /******
         * STEP 4.1: Sample data (seeder, and running it)
         * ? detector: Seeder writer (sample data)
         * ******/
        if (in_array($seedMode, ['fake', 'rows'], true)) {
            $path = SeederWriter::path($modelName);
            $what = $seedMode === 'fake'
                ? (int) ($data['seed_count'] ?? 0) . ' fake rows'
                : count(SeederWriter::rows($data)) . ' rows';

            if (File::exists(base_path($path))) {
                $preview['steps'][] = ['skip', 'Seeder <code>' . e($path) . '</code> already exists and will not be overwritten.'];
            } else {
                $preview['steps'][] = ['create', 'Create <code>' . e($path) . '</code> (' . e($what) . ')'];
                $preview['code']['Seeder'] = [$path, SeederWriter::buildSeeder($data)];
            }

            if ($data['run_seeder'] ?? false) {
                $preview['steps'][] = ['run', 'Run <code>php artisan db:seed --class=' . e($modelName) . 'Seeder</code>'];

                foreach (self::emptyRelatedTables($data, $tableName) as $column => $related) {
                    $preview['steps'][] = ['warn', '<b>' . e($related) . '</b> has no rows yet, so <code>' . e($column) . '</code> would be empty and the seeder would fail. Add rows there first, or make the column nullable.'];
                }
            }
        }

        // STEP 5: Filament resource (+ labels)
        if ($data['create_resource'] ?? false) {
            $path = str_replace('\\', '/', Naming::expectedResourceLabel($modelName)) . '.php';
            $layout = ($data['simple_resource'] ?? false) ? 'simple: one page with modals, form and table in Schemas/ and Tables/' : 'with Schemas/, Tables/ and Pages/';
            $exists = File::exists(base_path($path));

            $preview['steps'][] = [$exists ? 'warn' : 'create', ($exists ? 'Overwrite' : 'Create') . ' <code>' . e($path) . '</code> (' . e($layout) . ', make:filament-resource --generate)'];

            $labels = self::labels($data);
            if ($labels !== []) {
                $preview['steps'][] = [
                    'create',
                    'Add labels: ' . implode(', ', array_map(
                        fn($name, $label) => '<code>' . e($name) . '</code> → "' . e($label) . '"',
                        array_keys($labels),
                        $labels,
                    ))
                ];
            }
        }

        /******
         * STEP 6: Controller + route
         * ? detector: Route writer (routes/web.php)
         * ******/
        if ($data['create_controller'] ?? false) {
            $path = "app/Http/Controllers/{$modelName}Controller.php";
            $preview['steps'][] = File::exists(base_path($path))
                ? ['skip', 'Controller <code>' . e($path) . '</code> already exists.']
                : ['create', 'Create <code>' . e($path) . '</code> (make:controller --resource)'];

            if ($data['create_route'] ?? false) {
                if (RouteWriter::routeExists($modelName)) {
                    $preview['steps'][] = ['skip', 'Route for <b>' . e($modelName) . 'Controller</b> already in <code>routes/web.php</code>.'];
                } else {
                    $preview['steps'][] = ['create', 'Add a route to <code>routes/web.php</code>'];
                    $preview['code']['Route'] = ['routes/web.php', RouteWriter::line($tableName, $modelName)];
                }
            }
        }

        /******
         * STEP 7: Caches, Shield, API
         * ? detector: Shield policy + permissions (shield:generate)
         * ? detector: API service (rupadana/filament-api-service)
         * ******/
        $preview['steps'][] = ['run', 'Clear caches (<code>optimize:clear</code> + Filament components)'];

        if (($data['create_policy'] ?? false) && ($data['create_resource'] ?? false) && ShieldPolicyGenerator::isAvailable()) {
            $preview['steps'][] = ['run', 'Run <code>shield:generate</code>: policy + permissions, given to super_admin (an existing policy is kept)'];
        }

        if (($data['create_api'] ?? false) && ApiServiceGenerator::isAvailable()) {
            $preview['steps'][] = ['run', 'Run <code>make:filament-api-service</code>'];
        }

        return $preview;
    }

    /******
     * - foreignId columns that are NOT NULL but point to a table without rows: a fake row would get an empty
     *   id there. A self-reference (parent_id) counts too, because the table is still empty when seeding starts
     * - Only for fake data; typed rows are already checked by ScaffoldValidator
     * ******/
    /** @return array<string, string> column => related table */
    protected static function emptyRelatedTables(array $data, string $tableName): array
    {
        if (($data['seed_mode'] ?? 'none') !== 'fake') {
            return [];
        }

        $empty = [];
        foreach ($data['Table'] ?? [] as $column) {
            if (($column['type'] ?? '') !== 'foreignId' || ($column['nullable'] ?? false)) {
                continue;
            }

            $related = (string) ($column['related_table'] ?? '');
            if ($related === $tableName || !DbSchema::hasTable($related) || !DB::table($related)->exists()) {
                $empty[(string) $column['name']] = $related;
            }
        }

        return $empty;
    }

    /******
     * ! MARK: RENDER (MODAL CONTENT)
     * - Inline styles only: the panel's Tailwind build doesn't include classes from package files
     * ******/
    public static function render(array $preview): HtmlString
    {
        if ($preview['error'] !== null) {
            return new HtmlString('<p style="color: rgb(220 38 38);">' . e($preview['error']) . '</p>');
        }

        // Heroicons (20px solid, the set Filament uses) as inline SVG: plain text symbols like ▶ turn into emoji on Windows
        $icons = [
            'create' => ['rgb(22 163 74)', 'M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-11.25a.75.75 0 0 0-1.5 0v2.5h-2.5a.75.75 0 0 0 0 1.5h2.5v2.5a.75.75 0 0 0 1.5 0v-2.5h2.5a.75.75 0 0 0 0-1.5h-2.5v-2.5Z'],
            'run' => ['rgb(37 99 235)', 'M2 10a8 8 0 1 1 16 0 8 8 0 0 1-16 0Zm6.39-2.908a.75.75 0 0 1 .766.027l3.5 2.25a.75.75 0 0 1 0 1.262l-3.5 2.25A.75.75 0 0 1 8 12.25v-4.5a.75.75 0 0 1 .39-.658Z'],
            'skip' => ['rgb(115 115 115)', 'M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM6.75 9.25a.75.75 0 0 0 0 1.5h6.5a.75.75 0 0 0 0-1.5h-6.5Z'],
            'warn' => ['rgb(217 119 6)', 'M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 5Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z'],
        ];
        $codeStyle = 'style="padding: 0.05rem 0.3rem; border-radius: 0.25rem; background: rgba(127, 127, 127, 0.15); font-size: 0.8em;"';
        $html = '<div style="display: flex; flex-direction: column; gap: 0.75rem; font-size: 0.875rem;">';

        // STEP 1: What will happen
        $html .= '<div><p style="font-weight: 600; margin-bottom: 0.5rem;">What will happen</p><ul style="display: flex; flex-direction: column; gap: 0.35rem;">';
        foreach ($preview['steps'] as [$level, $text]) {
            [$color, $path] = $icons[$level] ?? $icons['run'];
            $svg = '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" style="width: 1.125rem; height: 1.125rem; flex-shrink: 0; margin-top: 0.05rem; color: ' . $color . ';"><path fill-rule="evenodd" clip-rule="evenodd" d="' . $path . '"/></svg>';
            $html .= '<li style="display: flex; gap: 0.5rem; align-items: flex-start;">' . $svg . '<span>' . str_replace('<code>', '<code ' . $codeStyle . '>', $text) . '</span></li>';
        }
        $html .= '</ul></div>';

        // STEP 2: Code, collapsed by default. Native <details>/<summary> opens and closes without JS,
        // and survives Livewire re-renders
        foreach ($preview['code'] as $title => [$path, $code]) {
            $html .= '<details style="border: 1px solid rgba(127, 127, 127, 0.25); border-radius: 0.5rem;">'
                . '<summary style="cursor: pointer; padding: 0.5rem 0.75rem; user-select: none;"><span style="font-weight: 600;">' . e($title) . '</span> <span style="opacity: 0.7;">' . e($path) . '</span></summary>'
                . '<pre style="margin: 0 0.5rem 0.5rem; padding: 0.75rem 1rem; border-radius: 0.375rem; background: rgba(127, 127, 127, 0.12); overflow-x: auto; font-size: 0.75rem; line-height: 1.5;"><code>'
                . e($code) . '</code></pre></details>';
        }

        if ($preview['code'] === []) {
            $html .= '<p style="opacity: 0.7;">No new files with code to show.</p>';
        }

        $html .= '<p style="opacity: 0.7; font-size: 0.75rem;">Nothing has been written yet. The Filament resource is generated by Filament itself, so only its file is listed.</p></div>';

        return new HtmlString($html);
    }

    /** @return array<string, string> column => label, only labels that differ from Filament's default */
    protected static function labels(array $data): array
    {
        $labels = [];

        foreach ($data['Table'] ?? [] as $column) {
            $name = (string) ($column['name'] ?? '');
            $label = trim((string) ($column['label'] ?? ''));

            if ($name !== '' && $label !== '' && $label !== Naming::defaultLabel($name)) {
                $labels[$name] = $label;
            }
        }

        return $labels;
    }
}
