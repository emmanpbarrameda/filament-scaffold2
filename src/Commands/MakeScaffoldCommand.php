<?php

namespace Emmanpbarrameda\FilamentScaffold2\Commands;

use Emmanpbarrameda\FilamentScaffold2\Actions\GenerateScaffold;
use Emmanpbarrameda\FilamentScaffold2\Actions\PreviewScaffold;
use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldNotifier;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldSpec;
use Filament\Facades\Filament;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Formatter\OutputFormatter;
use InvalidArgumentException;
use Throwable;

/******
 * ! src/Commands/MakeScaffoldCommand.php
 * ? detector: Filament Scaffold 2
 * ? detector: scaffold2:make command
 * - php artisan scaffold2:make <spec.json> [--dry-run] [--panel=admin] [--force]
 * - Same scaffold as the "Create Scaffold" page, from a JSON spec (written by you or an AI)
 * ******/
class MakeScaffoldCommand extends Command
{
    protected $signature = 'scaffold2:make
        {spec : Path to the JSON spec file ("-" reads it from standard input)}
        {--dry-run : Show what would be created, without writing anything}
        {--panel= : Filament panel ID (default: the default panel)}
        {--force : Allow overwriting a Filament resource that already exists}';

    protected $description = 'Create a scaffold (migration, model, Filament resource, policy, ...) from a JSON spec. See scaffold2:example for the format.';

    /******
     * ! MARK: RUN
     * ******/
    public function handle(): int
    {
        /******
         * STEP 1: Same switch as the page (on in local, off in production unless turned on)
         * ? detector: Scaffold2 enabled switch (FILAMENT_SCAFFOLD2_ENABLED)
         * ******/
        if (!config('filament-scaffold2.enabled', false)) {
            $this->components->error('Filament Scaffold 2 is turned off. It is on by default only when APP_ENV=local; set FILAMENT_SCAFFOLD2_ENABLED=true to turn it on.');

            return self::FAILURE;
        }

        /******
         * STEP 2: Read the spec -> the same data the form sends
         * ? detector: Scaffold JSON spec (JSON <-> form data)
         * ******/
        try {
            $data = ScaffoldSpec::toFormData(ScaffoldSpec::decode($this->readSpec((string) $this->argument('spec'))));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        // STEP 3: Panel (the page uses the panel it is on)
        if (!$this->usePanel()) {
            return self::FAILURE;
        }

        /******
         * STEP 4: The plan, with the same checks as the preview on the page
         * ? detector: Scaffold preview (dry run)
         * ******/
        $preview = PreviewScaffold::build($data);

        if ($preview['error'] !== null) {
            $this->components->error($preview['error']);

            return self::FAILURE;
        }

        $this->printPlan($preview);

        if ($this->option('dry-run')) {
            $this->printCode($preview);
            $this->components->info('Dry run: nothing was written.');

            return self::SUCCESS;
        }

        // STEP 4.1: The page overwrites an existing resource after its confirm modal; here the run can be
        // unattended (-n, or an AI agent), so overwriting hand-made resource files needs --force
        $resourcePath = $this->existingResourcePath($data);

        if ($resourcePath !== null && !$this->option('force')) {
            $this->components->error("[{$resourcePath}] already exists and would be overwritten. Run again with --force to overwrite it, or set \"generate\": {\"resource\": false}.");

            return self::FAILURE;
        }

        // STEP 4.2: Confirm. With -n / --no-interaction the answer is the default (yes)
        if (!$this->confirm('Create this scaffold?', true)) {
            $this->components->warn('Cancelled. Nothing was written.');

            return self::SUCCESS;
        }

        /******
         * STEP 5: Run the pipeline and print its notifications
         * ? detector: Scaffold pipeline (writes the files and runs the commands)
         * ? detector: Scaffold notifications (toast, database, terminal)
         * ******/
        $notifications = [];

        try {
            ScaffoldNotifier::capture(fn() => GenerateScaffold::handle($data), $notifications);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            Log::error('[filament-scaffold2] Scaffold generation failed', ['exception' => $e]);
            $this->printNotifications($notifications ?? []);
            $this->components->error('Scaffold failed: ' . $e->getMessage() . ' Files created before the error were kept; check storage/logs for details.');

            return self::FAILURE;
        }

        $this->printNotifications($notifications ?? []);

        return self::SUCCESS;
    }

    /******
     * ! MARK: INPUT
     * ******/

    protected function readSpec(string $path): string
    {
        if ($path === '-') {
            $json = stream_get_contents(STDIN);

            if ($json === false || trim($json) === '') {
                throw new InvalidArgumentException('No spec on standard input.');
            }

            return $json;
        }

        // A relative path is read from the current folder first, then from the project root
        foreach ([$path, base_path($path)] as $candidate) {
            if (File::isFile($candidate)) {
                return File::get($candidate);
            }
        }

        throw new InvalidArgumentException("Spec file [{$path}] not found.");
    }

    protected function usePanel(): bool
    {
        $id = $this->option('panel');

        if (blank($id)) {
            return true; // GenerateScaffold falls back to the default panel
        }

        $panels = Filament::getPanels();

        if (!array_key_exists($id, $panels)) {
            $this->components->error("Panel [{$id}] not found. Panels: " . implode(', ', array_keys($panels)) . '.');

            return false;
        }

        Filament::setCurrentPanel($panels[$id]);

        return true;
    }

    // The resource file that make:filament-resource --force would replace, or null
    protected function existingResourcePath(array $data): ?string
    {
        if (!($data['create_resource'] ?? false)) {
            return null;
        }

        $path = str_replace('\\', '/', Naming::expectedResourceLabel(Naming::getFileName($data['Model']))) . '.php';

        return File::exists(base_path($path)) ? $path : null;
    }

    /******
     * ! MARK: OUTPUT
     * ******/

    protected function printPlan(array $preview): void
    {
        $this->newLine();
        $this->line('  <options=bold>What will happen</>');

        $marks = ['create' => '<fg=green>+</>', 'run' => '<fg=blue>></>', 'skip' => '<fg=gray>-</>', 'warn' => '<fg=yellow>!</>'];

        foreach ($preview['steps'] as [$level, $html]) {
            $this->line('  ' . ($marks[$level] ?? ' ') . ' ' . OutputFormatter::escape($this->plain($html)));
        }

        $this->newLine();
    }

    protected function printCode(array $preview): void
    {
        foreach ($preview['code'] as $title => [$path, $code]) {
            $this->line('  <options=bold>' . OutputFormatter::escape($title) . '</> <fg=gray>' . OutputFormatter::escape($path) . '</>');
            $this->line(OutputFormatter::escape($code));
            $this->newLine();
        }
    }

    protected function printNotifications(array $notifications): void
    {
        foreach ($notifications as $notification) {
            [$status, $title, $body] = ScaffoldNotifier::toText($notification);

            $method = match ($status) {
                'danger' => 'error',
                'warning' => 'warn',
                default => 'info',
            };

            $this->components->{$method}($title);

            if ($body !== '') {
                foreach (explode("\n", $body) as $line) {
                    $this->line('  ' . OutputFormatter::escape(trim($line)));
                }
                $this->newLine();
            }
        }
    }

    // Step HTML (from PreviewScaffold) -> terminal text
    protected function plain(string $html): string
    {
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
    }
}
