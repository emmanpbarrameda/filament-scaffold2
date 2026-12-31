<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use InvalidArgumentException;

/******
 * ! src/Support/ScaffoldValidator.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold validation (server side)
 * - Mirrors the form rules, and runs before anything is written, because these values end up
 *   inside generated PHP files
 * - The form can be bypassed (direct Livewire calls, the JSON spec), so never rely on it alone
 * ******/
final class ScaffoldValidator
{
    /******
     * ! MARK: VALIDATE SCAFFOLD DATA
     * ? detector: Scaffold rules (names, types, keys, on delete)
     * ******/

    /** @throws InvalidArgumentException */
    public static function validateData(array $data): void
    {
        // STEP 1: Table name
        $table = (string) ($data['Table Name'] ?? '');
        if (!preg_match(ScaffoldRules::IDENTIFIER_REGEX, $table)) {
            throw new InvalidArgumentException("Invalid table name [{$table}].");
        }

        // STEP 2: Model class name (last segment of the "Model" input)
        $model = Naming::getFileName($data['Model'] ?? '');
        if (!preg_match(ScaffoldRules::MODEL_NAME_REGEX, $model)) {
            throw new InvalidArgumentException("Invalid model name [{$model}].");
        }

        // STEP 3: Each column — name (once), type, key, enum values
        $types = array_keys(ScaffoldRules::columnTypes());
        $seen = [];

        foreach ($data['Table'] ?? [] as $column) {
            $name = (string) ($column['name'] ?? '');
            if (!preg_match(ScaffoldRules::IDENTIFIER_REGEX, $name) || in_array(strtolower($name), ScaffoldRules::RESERVED_COLUMNS, true)) {
                throw new InvalidArgumentException("Invalid column name [{$name}].");
            }

            // A duplicate would only fail later, inside migrate (e.g. after "Duplicate" on a row)
            if (isset($seen[strtolower($name)])) {
                throw new InvalidArgumentException("Duplicate column name [{$name}].");
            }
            $seen[strtolower($name)] = true;

            if (!in_array($column['type'] ?? '', $types, true)) {
                throw new InvalidArgumentException("Invalid column type for [{$name}].");
            }

            if (!in_array($column['key'] ?? '', ScaffoldRules::COLUMN_KEYS, true)) {
                throw new InvalidArgumentException("Invalid key for [{$name}].");
            }

            if (($column['type'] ?? '') === 'enum' && self::parseEnumValues($column['enum_values'] ?? '') === []) {
                throw new InvalidArgumentException("Enum column [{$name}] needs at least one value.");
            }

            if (($column['type'] ?? '') === 'foreignId') {
                self::validateForeignId($column, $name, $table);
            }
        }

        // STEP 4: Sample data (seeder)
        self::validateSampleData($data, $table, $model);
    }

    /******
     * ! MARK: FOREIGNID
     * - The related table ends up inside constrained('...'), so it must be a real table
     *   (or this same table, for a self-reference like parent_id)
     * ******/
    protected static function validateForeignId(array $column, string $name, string $table): void
    {
        if (!str_ends_with($name, '_id')) {
            throw new InvalidArgumentException("foreignId column [{$name}] must end with _id.");
        }

        $related = (string) ($column['related_table'] ?? '');
        if (!preg_match(ScaffoldRules::IDENTIFIER_REGEX, $related) || ($related !== $table && !DbSchema::hasTable($related))) {
            throw new InvalidArgumentException("foreignId column [{$name}] needs an existing related table.");
        }

        $onDelete = $column['on_delete'] ?? null;
        if ($onDelete !== null && $onDelete !== '' && !array_key_exists($onDelete, ScaffoldRules::ON_DELETE)) {
            throw new InvalidArgumentException("Invalid on delete action for [{$name}].");
        }

        if ($onDelete === 'set null' && !($column['nullable'] ?? false)) {
            throw new InvalidArgumentException("foreignId column [{$name}] needs Nullable for \"set null\".");
        }
    }

    /******
     * ! MARK: SAMPLE DATA
     * ? detector: Seeder writer (sample data)
     * - The row values end up inside the seeder file, so they are checked like the column names:
     *   one value per known column, plain values only, the right kind for the column type
     * ******/
    protected static function validateSampleData(array $data, string $table, string $model): void
    {
        $mode = $data['seed_mode'] ?? 'none';

        if (!array_key_exists($mode, ScaffoldRules::SEED_MODES)) {
            throw new InvalidArgumentException("Invalid sample data option [{$mode}].");
        }

        if ($mode === 'none') {
            return;
        }

        // STEP 1: The seeder uses the model, and running it needs the table
        if (!($data['create_model'] ?? false) && !class_exists("App\\Models\\{$model}")) {
            throw new InvalidArgumentException('Sample data needs the model: check "Create Model".');
        }

        if (($data['run_seeder'] ?? false) && !DbSchema::hasTable($table) && !(($data['create_migration'] ?? false) && ($data['run_migrate'] ?? false))) {
            throw new InvalidArgumentException('Running the seeder needs the table: check "Create Migration" and "Run Migrate", or uncheck "Run the seeder".');
        }

        // STEP 2: Fake data = only a number of rows
        if ($mode === 'fake') {
            $count = filter_var($data['seed_count'] ?? null, FILTER_VALIDATE_INT);

            if ($count === false || $count < 1 || $count > ScaffoldRules::SEED_MAX_ROWS) {
                throw new InvalidArgumentException('The number of fake rows must be between 1 and ' . ScaffoldRules::SEED_MAX_ROWS . '.');
            }

            return;
        }

        // STEP 3: Rows = every value checked against its column
        $rows = array_values(array_filter($data['seed_rows'] ?? [], 'is_array'));

        if ($rows === []) {
            throw new InvalidArgumentException('Add at least one sample row, or choose another sample data option.');
        }

        if (count($rows) > ScaffoldRules::SEED_MAX_ROWS) {
            throw new InvalidArgumentException('At most ' . ScaffoldRules::SEED_MAX_ROWS . ' sample rows.');
        }

        foreach ($rows as $index => $row) {
            foreach ($data['Table'] ?? [] as $column) {
                self::validateSampleValue($row[$column['name'] ?? ''] ?? null, $column, $index + 1, $table);
            }
        }
    }

    protected static function validateSampleValue(mixed $value, array $column, int $rowNumber, string $table): void
    {
        $name = (string) ($column['name'] ?? '');
        $type = (string) ($column['type'] ?? 'string');
        $where = "Sample row {$rowNumber}, [{$name}]";

        if ($value === null || $value === '') {
            // A column that is NOT NULL without a default needs a value in every row
            if (!($column['nullable'] ?? false) && blank($column['default'] ?? null)) {
                throw new InvalidArgumentException("{$where} is required.");
            }

            return;
        }

        if (!is_scalar($value)) {
            throw new InvalidArgumentException("{$where} must be a single value.");
        }

        $valid = match (true) {
            in_array($type, ScaffoldRules::NUMERIC_TYPES, true), $type === 'foreignId' => is_numeric($value),
            $type === 'boolean' => in_array($value, [true, false, 0, 1, '0', '1'], true),
            $type === 'enum' => in_array((string) $value, self::parseEnumValues($column['enum_values'] ?? ''), true),
            in_array($type, ScaffoldRules::DATE_TYPES, true) => strtotime((string) $value) !== false,
            default => true,
        };

        if (!$valid) {
            throw new InvalidArgumentException("{$where} is not a valid {$type} value.");
        }

        // A foreign key must point to a row that exists (a row of this same table can't be checked yet)
        $related = (string) ($column['related_table'] ?? '');
        if ($type === 'foreignId' && $related !== $table && DbSchema::hasTable($related) && !DB::table($related)->where('id', $value)->exists()) {
            throw new InvalidArgumentException("{$where}: no row with id {$value} in {$related}.");
        }
    }

    /******
     * ! MARK: HELPERS
     * ******/

    // "a, b,,a" → ['a', 'b'] (trimmed, no blanks, no duplicates)
    public static function parseEnumValues(?string $values): array
    {
        return collect(explode(',', (string) $values))
            ->map(fn($value) => trim($value))
            ->filter(fn($value) => $value !== '')
            ->unique()
            ->values()
            ->all();
    }
}
