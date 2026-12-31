<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

/******
 * ! src/Support/ScaffoldSpecGuide.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold spec guide (format reference + AI prompt)
 * - The JSON spec format in words: every key, its allowed values and defaults
 * - Used by `php artisan scaffold2:example` and by the AI prompt in Load JSON, so both show the
 *   same rules. Values come from ScaffoldRules and ScaffoldSpec, so the text follows the code
 * ******/
final class ScaffoldSpecGuide
{
    /******
     * ! MARK: FORMAT REFERENCE
     * ******/

    /**
     * @return list<string>
     */
    public static function referenceLines(): array
    {
        $types = implode(', ', array_keys(ScaffoldRules::columnTypes()));
        $generate = implode(', ', array_map(
            fn ($key) => $key . '=' . (ScaffoldSpec::DEFAULTS[$key] ? 'true' : 'false'),
            array_keys(ScaffoldSpec::GENERATE),
        ));

        return [
            'table            required. snake_case plural, e.g. "product_categories"',
            'model            optional. Defaults to the singular of the table, e.g. "ProductCategory"',
            'columns          list of columns. Leave it out to use the columns of an existing table',
            '                 (id, created_at, updated_at and deleted_at are added for you; don\'t list them)',
            '  name           required. snake_case, e.g. "unit_price"',
            "  type           default \"string\". One of: {$types}",
            '  label          optional. Label in the generated form and table',
            '  nullable       true/false, default true',
            '  key            "unique", "index" or leave it out',
            '  default        optional default value',
            '  comment        optional database comment',
            '  values         enum only: ["draft", "published"]',
            '  related_table  foreignId only: an existing table (or this table, for parent_id). The name must end with _id',
            '  on_delete      foreignId only: "restrict" (default), "cascade" or "set null" (needs nullable: true)',
            'timestamps       true/false, default true',
            'soft_deletes     true/false, default true (also adds SoftDeletes to the model)',
            'seed             optional sample data, written to database/seeders/<Model>Seeder.php:',
            '                 {"count": 20} = 20 fake rows made by the factory (Faker), or',
            '                 [{"title": "Hello", "status": "draft"}, ...] = these exact rows (keys = column names)',
            '                 Add "run_seeder": true in generate to add them to the database right away',
            "generate         optional, defaults: {$generate}",
            '                 policy needs Filament Shield, api needs rupadana/filament-api-service',
        ];
    }

    /******
     * ! MARK: AI PROMPT
     * - Copied from Load JSON into an AI chat; the AI's answer is pasted back into Load JSON
     * - Plain text on purpose: it works in any AI chat
     * ******/
    public static function aiPrompt(): string
    {
        $lines = [
            'Write a JSON spec for Filament Scaffold 2 (a Laravel package that creates the migration, model and Filament resource from it).',
            'Reply with only the JSON: no explanation, no code fence.',
            '',
            'My table:',
            '<describe it here: table name, columns, which are required or unique, relationships to other tables, labels, sample rows>',
            '',
            'Format:',
            ...self::referenceLines(),
            '',
            'Rules:',
            '- Only use the keys and values listed above.',
            '- Leave out keys that keep their default.',
            '- Sample rows ("seed" as a list) must use the column names as keys and fill every column that is not nullable and has no default.',
            '',
            'Example:',
            ScaffoldSpec::encode(ScaffoldSpec::example()),
        ];

        return rtrim(implode("\n", $lines)) . "\n";
    }
}
