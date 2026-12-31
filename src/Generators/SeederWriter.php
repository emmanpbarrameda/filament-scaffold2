<?php

namespace Emmanpbarrameda\FilamentScaffold2\Generators;

use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Emmanpbarrameda\FilamentScaffold2\Support\PhpExport;

/******
 * ! src/Generators/SeederWriter.php
 * ? detector: Filament Scaffold 2
 * ? detector: Seeder writer (sample data)
 * - Writes database/seeders/{Model}Seeder.php from the "Sample data" section:
 *   "fake" = the factory makes N rows with Faker; "rows" = the rows typed in the form or the JSON spec
 * - The seeder is not added to DatabaseSeeder; it runs with php artisan db:seed --class=...
 * - An existing seeder is never overwritten (it may be hand-edited)
 * ******/
final class SeederWriter
{
    public static function path(string $modelName): string
    {
        return "database/seeders/{$modelName}Seeder.php";
    }

    public static function className(string $modelName): string
    {
        return "Database\\Seeders\\{$modelName}Seeder";
    }

    /******
     * ! MARK: SEEDER FILE
     * ? detector: Safe PHP literals (var_export)
     * ******/
    public static function buildSeeder(array $data): string
    {
        $modelName = Naming::getFileName($data['Model']);
        $mode = $data['seed_mode'] ?? 'none';

        $body = $mode === 'fake'
            ? "        {$modelName}::factory()->count(" . (int) ($data['seed_count'] ?? 0) . ')->create();'
            : self::rowsBody($data, $modelName);

        // The heredoc indentation IS the output's indentation; don't re-indent this block.
        // rtrim() + "\n": the file always ends with one newline, whatever an editor does to the blank line above PHP;
        return rtrim(<<<PHP
        <?php

        namespace Database\Seeders;

        use App\Models\\{$modelName};
        use Illuminate\Database\Seeder;

        class {$modelName}Seeder extends Seeder
        {
            // Sample data from Filament Scaffold 2. Run it with: php artisan db:seed --class={$modelName}Seeder
            public function run(): void
            {
        {$body}
            }
        }
        PHP) . "\n";
    }

    /******
     * ! MARK: ROWS
     * - Running the seeder twice doesn't duplicate rows: a row is matched by its unique columns
     *   (updateOrCreate), or by all its values when the table has no unique column (firstOrCreate)
     * - unguarded(): the rows are saved even when the model's $fillable doesn't list every column
     * ******/
    protected static function rowsBody(array $data, string $modelName): string
    {
        $rows = self::rows($data);
        $uniqueColumns = array_values(array_map(
            fn ($column) => (string) $column['name'],
            array_filter($data['Table'] ?? [], fn ($column) => ($column['key'] ?? '') === 'unique'),
        ));

        $rowLines = implode("\n", array_map(fn ($row) => '            ' . self::exportRow($row) . ',', $rows));

        $save = $uniqueColumns === []
            ? "                {$modelName}::query()->firstOrCreate(\$row);"
            : '                $match = array_filter(array_intersect_key($row, array_flip(' . PhpExport::list($uniqueColumns) . ')), fn ($value) => $value !== null);' . "\n\n"
                . "                \$match === [] ? {$modelName}::query()->firstOrCreate(\$row) : {$modelName}::query()->updateOrCreate(\$match, \$row);";

        return "        \$rows = [\n{$rowLines}\n        ];\n\n"
            . "        {$modelName}::unguarded(function () use (\$rows) {\n"
            . "            foreach (\$rows as \$row) {\n"
            . "{$save}\n"
            . "            }\n"
            . '        });';
    }

    /**
     * The rows as saved: only current columns, and without empty values, so the database default
     * (or NULL) applies to what was left out. Whole numbers for integer and foreignId columns
     * (a number field gives 30.0 for 30).
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(array $data): array
    {
        $types = [];
        foreach ($data['Table'] ?? [] as $column) {
            if (filled($column['name'] ?? null)) {
                $types[(string) $column['name']] = (string) ($column['type'] ?? 'string');
            }
        }

        $wholeNumberTypes = ['integer', 'bigInteger', 'smallInteger', 'mediumInteger', 'tinyInteger', 'foreignId'];
        $rows = [];

        foreach (array_values($data['seed_rows'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $clean = [];
            foreach ($types as $name => $type) {
                $value = $row[$name] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                if (in_array($type, $wholeNumberTypes, true) && is_numeric($value) && (float) $value == (int) $value) {
                    $value = (int) $value;
                }

                $clean[$name] = $value;
            }

            if ($clean !== []) {
                $rows[] = $clean;
            }
        }

        return $rows;
    }

    // ['title' => 'Hello', 'views' => 3] on one line, every value through var_export()
    protected static function exportRow(array $row): string
    {
        $pairs = [];
        foreach ($row as $name => $value) {
            $pairs[] = var_export((string) $name, true) . ' => ' . var_export($value, true);
        }

        return '[' . implode(', ', $pairs) . ']';
    }
}
