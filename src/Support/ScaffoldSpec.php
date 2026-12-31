<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

use Emmanpbarrameda\FilamentScaffold2\Database\TableInspector;
use Emmanpbarrameda\FilamentScaffold2\Generators\SeederWriter;
use Illuminate\Support\Facades\Schema as DbSchema;
use InvalidArgumentException;
use JsonException;

/******
 * ! src/Support/ScaffoldSpec.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold JSON spec (JSON <-> form data)
 * - Used by scaffold2:make, scaffold2:example and the page's "Copy as JSON" / "Load JSON"
 * - The JSON spec is only another way to fill the form: toFormData() returns the same array the form
 *   sends, so the command and the page run the same validation and the same pipeline
 * - Anything left out of a spec gets the form's own default (see DEFAULTS / COLUMN_DEFAULTS)
 * ******/
final class ScaffoldSpec
{
    /******
     * ! MARK: FORMAT
     * ? detector: Scaffold rules (names, types, keys, on delete)
     * ******/

    // Allowed top-level keys
    public const TOP_KEYS = ['table', 'model', 'columns', 'timestamps', 'soft_deletes', 'seed', 'generate'];

    // Allowed column keys
    public const COLUMN_KEYS = ['name', 'type', 'label', 'nullable', 'key', 'default', 'comment', 'values', 'related_table', 'on_delete'];

    // "generate" key => form field
    public const GENERATE = [
        'migration' => 'create_migration',
        'run_migrate' => 'run_migrate',
        'model' => 'create_model',
        'factory' => 'create_factory',
        'resource' => 'create_resource',
        'simple_resource' => 'simple_resource',
        'controller' => 'create_controller',
        'route' => 'create_route',
        'policy' => 'create_policy',
        'api' => 'create_api',
        'run_seeder' => 'run_seeder',
    ];

    // Same defaults as the form (ScaffoldForm)
    public const DEFAULTS = [
        'migration' => true,
        'run_migrate' => true,
        'model' => true,
        'factory' => false,
        'resource' => true,
        'simple_resource' => true,
        'controller' => false,
        'route' => false,
        'policy' => true,
        'api' => true,
        'run_seeder' => false,
        'timestamps' => true,
        'soft_deletes' => true,
    ];

    // Same column defaults as the form's repeater
    public const COLUMN_DEFAULTS = [
        'type' => 'string',
        'nullable' => true,
        'key' => '',
        'on_delete' => 'restrict',
    ];

    /******
     * ! MARK: JSON TEXT -> SPEC ARRAY
     * ******/

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public static function decode(string $json): array
    {
        // STEP 1: Encoding. PowerShell 5 `>` writes UTF-16 with a BOM, editors may add a UTF-8 BOM
        if (str_starts_with($json, "\xFF\xFE") || str_starts_with($json, "\xFE\xFF")) {
            $json = mb_convert_encoding(substr($json, 2), 'UTF-8', str_starts_with($json, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        }
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }

        // STEP 2: Decode
        try {
            $spec = json_decode(trim($json), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('The spec is not valid JSON: ' . $e->getMessage() . '.');
        }

        if (! is_array($spec) || array_is_list($spec)) {
            throw new InvalidArgumentException('The spec must be a JSON object like {"table": "...", "columns": [...]}.');
        }

        return $spec;
    }

    /******
     * ! MARK: SPEC -> FORM DATA
     * - Checks the SHAPE (unknown keys, wrong value types). The values themselves (names, types,
     *   related tables) are checked later by ScaffoldValidator, like the form's
     * ******/

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed> the same array the Scaffold form sends
     *
     * @throws InvalidArgumentException
     */
    public static function toFormData(array $spec): array
    {
        self::assertKnownKeys($spec, self::TOP_KEYS, 'the spec');

        // STEP 1: Table + model
        $table = $spec['table'] ?? null;
        if (! is_string($table) || trim($table) === '') {
            throw new InvalidArgumentException('"table" is required (e.g. "table": "articles").');
        }
        $table = trim($table);

        $model = $spec['model'] ?? null;
        if ($model !== null && ! is_string($model)) {
            throw new InvalidArgumentException('"model" must be a class name like "Article".');
        }
        $model = filled($model) ? Naming::getFileName(trim($model)) : Naming::modelNameFromTable($table);

        /******
         * STEP 2: Columns. Left out = read them from the existing table (like "Choose Table")
         * ? detector: Existing table reader (Choose Table)
         * ******/
        $columns = $spec['columns'] ?? null;
        $loadedFromTable = false;

        if ($columns === null || $columns === []) {
            if (! preg_match(ScaffoldRules::IDENTIFIER_REGEX, $table) || ! DbSchema::hasTable($table)) {
                throw new InvalidArgumentException('"columns" is required for a new table. Leave it out only to use the columns of an existing table.');
            }

            $rows = TableInspector::getTableColumns($table);
            $loadedFromTable = true;
        } elseif (! is_array($columns) || ! array_is_list($columns)) {
            throw new InvalidArgumentException('"columns" must be a list: [{"name": "title", "type": "string"}, ...].');
        } else {
            $rows = [];
            foreach ($columns as $index => $column) {
                $rows[] = self::columnToRow($column, $index);
            }
        }

        // STEP 3: Generation options + migration features
        $generate = $spec['generate'] ?? [];
        if (! is_array($generate) || ($generate !== [] && array_is_list($generate))) {
            throw new InvalidArgumentException('"generate" must be an object like {"factory": true}.');
        }
        self::assertKnownKeys($generate, array_keys(self::GENERATE), '"generate"');

        // For an existing table, timestamps / soft deletes follow its columns, like "Choose Table":
        // soft_deletes also adds SoftDeletes to the model, which breaks queries when deleted_at is missing
        $data = [
            'Table Name' => $table,
            'Model' => 'app\\Models\\' . $model,
            'Table' => $rows,
            'Created_at & Updated_at' => self::bool($spec, 'timestamps', $loadedFromTable ? DbSchema::hasColumn($table, 'created_at') : self::DEFAULTS['timestamps'], 'timestamps'),
            'soft_delete' => self::bool($spec, 'soft_deletes', $loadedFromTable ? DbSchema::hasColumn($table, 'deleted_at') : self::DEFAULTS['soft_deletes'], 'soft_deletes'),
        ];

        foreach (self::GENERATE as $key => $field) {
            // Like "Choose Table", columns read from an existing table turn the migration off by default
            $default = $key === 'migration' && $loadedFromTable ? false : self::DEFAULTS[$key];
            $data[$field] = self::bool($generate, $key, $default, "generate.{$key}");
        }

        /******
         * STEP 4: Sample data
         * ? detector: Seeder writer (sample data)
         * ******/
        return $data + self::seedToFormData($spec['seed'] ?? null, array_column($rows, 'name'));
    }

    /******
     * ! MARK: SAMPLE DATA ("seed")
     * - {"count": 20} = fake data made by the factory; [{...}, {...}] = these exact rows
     * - Row keys must be column names, so a typo is an error instead of a silently missing value
     * ******/
    protected static function seedToFormData(mixed $seed, array $columnNames): array
    {
        $none = ['seed_mode' => 'none', 'seed_count' => 10, 'seed_rows' => []];

        if ($seed === null || $seed === []) {
            return $none;
        }

        if (!is_array($seed)) {
            throw new InvalidArgumentException('"seed" must be {"count": 20} or a list of rows like [{"title": "Hello"}].');
        }

        // Fake data: {"count": n}
        if (!array_is_list($seed)) {
            self::assertKnownKeys($seed, ['count'], '"seed"');

            if (!is_int($seed['count'] ?? null)) {
                throw new InvalidArgumentException('"seed.count" must be a whole number, e.g. {"count": 20}.');
            }

            return ['seed_mode' => 'fake', 'seed_count' => $seed['count'], 'seed_rows' => []];
        }

        // Rows: [{...}, ...]
        foreach ($seed as $index => $row) {
            $where = 'seed[' . $index . ']';

            if (!is_array($row) || ($row !== [] && array_is_list($row))) {
                throw new InvalidArgumentException("{$where} must be an object like {\"title\": \"Hello\"}.");
            }

            self::assertKnownKeys($row, $columnNames, $where);

            foreach ($row as $name => $value) {
                if ($value !== null && !is_scalar($value)) {
                    throw new InvalidArgumentException("{$where}.{$name} must be a single value (text, number, true/false or null).");
                }
            }
        }

        return ['seed_mode' => 'rows', 'seed_count' => 10, 'seed_rows' => $seed];
    }

    // One spec column -> one repeater row
    protected static function columnToRow(mixed $column, int $index): array
    {
        $path = "columns[{$index}]";

        if (! is_array($column) || array_is_list($column)) {
            throw new InvalidArgumentException("{$path} must be an object like {\"name\": \"title\", \"type\": \"string\"}.");
        }

        self::assertKnownKeys($column, self::COLUMN_KEYS, $path);

        $name = $column['name'] ?? null;
        if (! is_string($name) || trim($name) === '') {
            throw new InvalidArgumentException("{$path}.name is required.");
        }
        $path = "column \"{$name}\"";

        $type = $column['type'] ?? self::COLUMN_DEFAULTS['type'];
        if (! is_string($type) || ! array_key_exists($type, ScaffoldRules::columnTypes())) {
            throw new InvalidArgumentException("{$path}: unknown type " . json_encode($type) . '. Allowed: ' . implode(', ', array_keys(ScaffoldRules::columnTypes())) . '.');
        }

        $key = $column['key'] ?? self::COLUMN_DEFAULTS['key'];
        if (! in_array($key, ScaffoldRules::COLUMN_KEYS, true)) {
            throw new InvalidArgumentException("{$path}: \"key\" must be \"unique\", \"index\" or empty.");
        }

        // Enum values: a list ["draft", "live"] or the form's text "draft,live"
        $values = $column['values'] ?? null;
        if (is_array($values)) {
            foreach ($values as $value) {
                if (! is_string($value) && ! is_int($value)) {
                    throw new InvalidArgumentException("{$path}: \"values\" must be a list of texts.");
                }
                if (str_contains((string) $value, ',')) {
                    throw new InvalidArgumentException("{$path}: an enum value can't contain a comma.");
                }
            }
            $values = implode(',', $values);
        } elseif ($values !== null && ! is_string($values)) {
            throw new InvalidArgumentException("{$path}: \"values\" must be a list like [\"draft\", \"live\"].");
        }

        $row = [
            'name' => trim($name),
            'label' => self::text($column, 'label', $path),
            'type' => $type,
            'enum_values' => (string) ($values ?? ''),
            'nullable' => self::bool($column, 'nullable', self::COLUMN_DEFAULTS['nullable'], "{$path}.nullable"),
            'key' => (string) $key,
            'default' => self::text($column, 'default', $path, allowScalars: true),
            'comment' => self::text($column, 'comment', $path),
        ];

        if ($type === 'foreignId') {
            $row['related_table'] = self::text($column, 'related_table', $path);
            $row['on_delete'] = self::text($column, 'on_delete', $path) ?: self::COLUMN_DEFAULTS['on_delete'];
        } elseif (isset($column['related_table']) || isset($column['on_delete'])) {
            throw new InvalidArgumentException("{$path}: \"related_table\" and \"on_delete\" are only for type \"foreignId\".");
        }

        if ($type !== 'enum' && $values !== null) {
            throw new InvalidArgumentException("{$path}: \"values\" is only for type \"enum\".");
        }

        return $row;
    }

    /******
     * ! MARK: FORM DATA -> SPEC
     * - Used by "Copy as JSON" and scaffold2:example --from-table
     * - Written so toFormData(fromFormData($data)) gives the same scaffold back; column keys that only
     *   repeat a default are left out to keep the JSON short
     * ******/

    /** @return array<string, mixed> */
    public static function fromFormData(array $data): array
    {
        $columns = [];

        foreach (array_values($data['Table'] ?? []) as $row) {
            $type = (string) ($row['type'] ?? self::COLUMN_DEFAULTS['type']);
            $column = ['name' => (string) ($row['name'] ?? ''), 'type' => $type];

            if (filled($row['label'] ?? null)) {
                $column['label'] = (string) $row['label'];
            }
            if ($type === 'enum') {
                $column['values'] = ScaffoldValidator::parseEnumValues($row['enum_values'] ?? '');
            }
            if ($type === 'foreignId') {
                $column['related_table'] = (string) ($row['related_table'] ?? '');
                $column['on_delete'] = (string) (($row['on_delete'] ?? null) ?: self::COLUMN_DEFAULTS['on_delete']);
            }

            $column['nullable'] = (bool) ($row['nullable'] ?? false);

            if (filled($row['key'] ?? null)) {
                $column['key'] = (string) $row['key'];
            }
            if (filled($row['default'] ?? null)) {
                $column['default'] = (string) $row['default'];
            }
            if (filled($row['comment'] ?? null)) {
                $column['comment'] = (string) $row['comment'];
            }

            $columns[] = $column;
        }

        $generate = [];
        foreach (self::GENERATE as $key => $field) {
            $generate[$key] = (bool) ($data[$field] ?? false);
        }

        $spec = [
            'table' => (string) ($data['Table Name'] ?? ''),
            'model' => Naming::getFileName((string) ($data['Model'] ?? '')),
            'columns' => $columns,
            'timestamps' => (bool) ($data['Created_at & Updated_at'] ?? false),
            'soft_deletes' => (bool) ($data['soft_delete'] ?? false),
        ];

        /******
         * ? detector: Seeder writer (sample data)
         * ******/
        $mode = $data['seed_mode'] ?? 'none';

        if ($mode === 'fake') {
            $spec['seed'] = ['count' => (int) ($data['seed_count'] ?? 0)];
        } elseif ($mode === 'rows') {
            $spec['seed'] = SeederWriter::rows($data);
        }

        return $spec + ['generate' => $generate];
    }

    public static function encode(array $spec): string
    {
        return json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    // A filled-in example (scaffold2:example)
    public static function example(): array
    {
        return [
            'table' => 'articles',
            'model' => 'Article',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'label' => 'Title', 'nullable' => false, 'key' => 'unique'],
                ['name' => 'body', 'type' => 'text', 'nullable' => true],
                ['name' => 'category_id', 'type' => 'foreignId', 'related_table' => 'categories', 'on_delete' => 'cascade', 'nullable' => false],
                ['name' => 'status', 'type' => 'enum', 'values' => ['draft', 'published'], 'default' => 'draft', 'nullable' => false],
                ['name' => 'published_at', 'type' => 'dateTime', 'nullable' => true],
            ],
            'timestamps' => true,
            'soft_deletes' => true,
            'seed' => ['count' => 10],
            'generate' => [
                'migration' => true,
                'run_migrate' => true,
                'model' => true,
                'factory' => false,
                'resource' => true,
                'simple_resource' => true,
                'controller' => false,
                'route' => false,
                'policy' => true,
                'api' => false,
                'run_seeder' => false,
            ],
        ];
    }

    /******
     * ! MARK: HELPERS
     * ******/

    protected static function assertKnownKeys(array $values, array $allowed, string $where): void
    {
        $unknown = array_diff(array_keys($values), $allowed);

        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown key ' . implode(', ', array_map(fn ($key) => '"' . $key . '"', $unknown)) . " in {$where}. Allowed: " . implode(', ', $allowed) . '.');
        }
    }

    protected static function bool(array $values, string $key, bool $default, string $where): bool
    {
        if (! array_key_exists($key, $values) || $values[$key] === null) {
            return $default;
        }

        if (! is_bool($values[$key])) {
            throw new InvalidArgumentException("\"{$where}\" must be true or false.");
        }

        return $values[$key];
    }

    // Optional text value; '' when left out
    protected static function text(array $values, string $key, string $where, bool $allowScalars = false): string
    {
        $value = $values[$key] ?? null;

        if ($value === null) {
            return '';
        }

        if ($allowScalars && (is_int($value) || is_float($value))) {
            return (string) $value;
        }

        if ($allowScalars && is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException("{$where}: \"{$key}\" must be text.");
        }

        return $value;
    }
}
