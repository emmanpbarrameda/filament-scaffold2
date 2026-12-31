<?php

namespace Emmanpbarrameda\FilamentScaffold2\Commands;

use Emmanpbarrameda\FilamentScaffold2\Database\TableInspector;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldRules;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldSpec;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldSpecGuide;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema as DbSchema;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;

/******
 * ! src/Commands/ScaffoldExampleCommand.php
 * ? detector: Filament Scaffold 2
 * ? detector: scaffold2:example command
 * - php artisan scaffold2:example [--from-table=products] [--output=scaffolds/products.json] [--json]
 * - Prints the JSON spec format for scaffold2:make: a filled-in example plus the allowed values,
 *   so you (or an AI) can write a spec. --from-table writes the spec of an existing table
 * ******/
class ScaffoldExampleCommand extends Command
{
    protected $signature = 'scaffold2:example
        {--from-table= : Build the spec from an existing table}
        {--output= : Write the JSON to this file instead of printing it}
        {--json : Print only the JSON (no reference)}
        {--force : Overwrite the --output file if it exists}';

    protected $description = 'Show the JSON spec format used by scaffold2:make (with a filled-in example).';

    /******
     * ! MARK: RUN
     * ******/
    public function handle(): int
    {
        /******
         * STEP 1: The spec: the example, or an existing table
         * ? detector: Scaffold JSON spec (JSON <-> form data)
         * ******/
        try {
            $spec = filled($this->option('from-table'))
                ? $this->specFromTable((string) $this->option('from-table'))
                : ScaffoldSpec::example();
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $json = ScaffoldSpec::encode($spec);

        // STEP 2: --output writes a UTF-8 file here, not with PowerShell `>`, which saves UTF-16
        // (scaffold2:make reads both)
        if (filled($this->option('output'))) {
            $path = (string) $this->option('output');

            if (File::exists($path) && !$this->option('force')) {
                $this->components->error("[{$path}] already exists. Use --force to overwrite it.");

                return self::FAILURE;
            }

            File::ensureDirectoryExists(dirname($path) === '' ? '.' : dirname($path));
            File::put($path, $json);
            $this->components->info("Spec written to [{$path}]. Edit it, then run: php artisan scaffold2:make {$path} --dry-run");

            return self::SUCCESS;
        }

        // STEP 3: Print (reference first, unless --json)
        if (!$this->option('json')) {
            $this->printReference();
        }

        $this->output->write($json, false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    /******
     * ! MARK: HELPERS
     * ******/

    /******
     * ? detector: Existing table reader (Choose Table)
     * ******/
    protected function specFromTable(string $table): array
    {
        if (!preg_match(ScaffoldRules::IDENTIFIER_REGEX, $table) || !DbSchema::hasTable($table)) {
            throw new InvalidArgumentException("Table [{$table}] not found.");
        }

        return ScaffoldSpec::fromFormData(ScaffoldSpec::toFormData(['table' => $table]));
    }

    /******
     * ? detector: Scaffold spec guide (format reference + AI prompt)
     * ******/
    protected function printReference(): void
    {
        $lines = [
            'Spec format for: php artisan scaffold2:make <file.json> [--dry-run] [--force]',
            '',
            ...ScaffoldSpecGuide::referenceLines(),
            '',
            'Check first with --dry-run. An existing Filament resource is only replaced with --force.',
            '',
            'Example:',
        ];

        foreach ($lines as $line) {
            $this->output->writeln($line, OutputInterface::OUTPUT_RAW);
        }
    }
}
