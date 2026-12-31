<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

/******
 * ! src/Support/ScaffoldRules.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold rules (names, types, keys, on delete)
 * - One source for the form (client side), ScaffoldValidator (server side) and ScaffoldSpec (JSON),
 *   so they can't drift apart
 * ******/
final class ScaffoldRules
{
    /******
     * ! MARK: IDENTIFIERS
     * - These values end up INSIDE generated PHP code, so keep them strict
     * ******/

    // Table, column and model names
    public const IDENTIFIER_REGEX = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    // Model class names must be PascalCase
    public const MODEL_NAME_REGEX = '/^[A-Z][A-Za-z0-9]*$/';

    // Columns added automatically by the migration writer
    public const RESERVED_COLUMNS = ['id', 'created_at', 'updated_at', 'deleted_at'];

    // Allowed per-column key values ('' and null mean "no key")
    public const COLUMN_KEYS = ['', null, 'unique', 'index'];

    // foreignId "On delete" options (value => label). The first one is the default
    public const ON_DELETE = [
        'restrict' => 'Restrict (block deleting the related record)',
        'cascade' => 'Cascade (delete these rows too)',
        'set null' => 'Set null (needs Nullable)',
    ];

    /******
     * ! MARK: SAMPLE DATA
     * ? detector: Seeder writer (sample data)
     * ******/

    // "Sample data" options (value => label)
    public const SEED_MODES = [
        'none' => 'None',
        'fake' => 'Fake data',
        'rows' => 'Rows',
    ];

    // Most rows a seeder may make or list, so a typo like 100000 can't fill the database
    public const SEED_MAX_ROWS = 1000;

    public const NUMERIC_TYPES = ['integer', 'bigInteger', 'smallInteger', 'mediumInteger', 'tinyInteger', 'float', 'double', 'decimal'];

    public const DATE_TYPES = ['date', 'time', 'dateTime', 'timestamp'];

    /******
     * ! MARK: COLUMN TYPES
     * - Blueprint column types offered in the form (value => label)
     * ******/
    public static function columnTypes(): array
    {
        return [
            'string' => 'string',
            'integer' => 'integer',
            'bigInteger' => 'bigInteger',
            'text' => 'text',
            'float' => 'float',
            'double' => 'double',
            'decimal' => 'decimal',
            'boolean' => 'boolean',
            'date' => 'date',
            'time' => 'time',
            'dateTime' => 'dateTime',
            'timestamp' => 'timestamp',
            'char' => 'char',
            'mediumText' => 'mediumText',
            'longText' => 'longText',
            'tinyInteger' => 'tinyInteger',
            'smallInteger' => 'smallInteger',
            'mediumInteger' => 'mediumInteger',
            'json' => 'json',
            'jsonb' => 'jsonb',
            'binary' => 'binary',
            'enum' => 'enum',
            'ipAddress' => 'ipAddress',
            'macAddress' => 'macAddress',
            'foreignId' => 'foreignId (relationship)',
        ];
    }
}
