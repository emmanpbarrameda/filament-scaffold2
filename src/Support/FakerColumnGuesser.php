<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Throwable;

/******
 * ! src/Support/FakerColumnGuesser.php
 * ? detector: Filament Scaffold 2
 * ? detector: Fake data per column (Faker)
 * - Guesses a Faker call for each column, from its name first (email, phone, first_name, ...) and then its type
 * - expression() is the PHP code written into the factory; value() runs the same guess now, for the
 *   "Fill with fake data" button
 * - Faker (fakerphp/faker) comes with Laravel as a dev dependency, so fake data is for local use
 * ******/
final class FakerColumnGuesser
{
    /******
     * ! MARK: NAME RULES
     * - Checked before the type, so `email` (string) becomes an email and not random words
     * - Only for text-like types; a number column named `title` still gets a number
     * ******/
    private const NAME_RULES = [
        'email' => ['safeEmail'],
        'first_name' => ['firstName'],
        'middle_name' => ['lastName'],
        'last_name' => ['lastName'],
        'full_name' => ['name'],
        'name' => ['name'],
        'username' => ['userName'],
        'phone' => ['phoneNumber'],
        'phone_number' => ['phoneNumber'],
        'mobile' => ['phoneNumber'],
        'mobile_number' => ['phoneNumber'],
        'contact_number' => ['phoneNumber'],
        'address' => ['address'],
        'street' => ['streetAddress'],
        'city' => ['city'],
        'province' => ['state'],
        'state' => ['state'],
        'country' => ['country'],
        'zip_code' => ['postcode'],
        'postal_code' => ['postcode'],
        'company' => ['company'],
        'job_title' => ['jobTitle'],
        'position' => ['jobTitle'],
        'url' => ['url'],
        'website' => ['url'],
        'slug' => ['slug'],
        'title' => ['sentence', [3]],
        'description' => ['paragraph'],
        'body' => ['paragraph'],
        'content' => ['paragraph'],
        'notes' => ['sentence'],
        'remarks' => ['sentence'],
        'message' => ['paragraph'],
        'summary' => ['sentence'],
        'code' => ['bothify', ['??-####']],
        'sku' => ['bothify', ['??-####']],
        'color' => ['hexColor'],
        'uuid' => ['uuid'],
    ];

    private const TEXT_TYPES = ['string', 'char', 'text', 'mediumText', 'longText'];

    /******
     * ! MARK: TYPE RULES
     * ******/
    private const TYPE_RULES = [
        'string' => ['words', [3, true]],
        'char' => ['lexify', ['?']],
        'text' => ['paragraph'],
        'mediumText' => ['paragraph'],
        'longText' => ['paragraph'],
        'integer' => ['numberBetween', [0, 1000]],
        'bigInteger' => ['numberBetween', [0, 100000]],
        'smallInteger' => ['numberBetween', [0, 100]],
        'mediumInteger' => ['numberBetween', [0, 1000]],
        'tinyInteger' => ['numberBetween', [0, 100]],
        'float' => ['randomFloat', [2, 0, 10000]],
        'double' => ['randomFloat', [2, 0, 10000]],
        'decimal' => ['randomFloat', [2, 0, 10000]],
        'boolean' => ['boolean'],
        'date' => ['date'],
        'time' => ['time'],
        'dateTime' => ['dateTime'],
        'timestamp' => ['dateTime'],
        'binary' => ['sha256'],
        'ipAddress' => ['ipv4'],
        'macAddress' => ['macAddress'],
    ];

    /******
     * ! MARK: GUESS
     * ******/

    /**
     * @param  array{name?: string, type?: string, key?: string|null, enum_values?: string, related_table?: string}  $column
     * @return array{kind: 'faker', method: string, args: list<mixed>, unique: bool}|array{kind: 'enum', values: list<string>}|array{kind: 'foreign', table: string}|array{kind: 'json'}
     */
    public static function guess(array $column): array
    {
        $name = strtolower((string) ($column['name'] ?? ''));
        $type = (string) ($column['type'] ?? 'string');
        $unique = ($column['key'] ?? '') === 'unique';

        if ($type === 'enum') {
            return ['kind' => 'enum', 'values' => ScaffoldValidator::parseEnumValues($column['enum_values'] ?? '')];
        }

        if ($type === 'foreignId') {
            return ['kind' => 'foreign', 'table' => (string) ($column['related_table'] ?? '')];
        }

        if ($type === 'json' || $type === 'jsonb') {
            return ['kind' => 'json'];
        }

        // Also match the end of a name: contact_email, home_phone, mailing_address, ...
        $rule = null;
        if (in_array($type, self::TEXT_TYPES, true)) {
            $rule = self::NAME_RULES[$name] ?? null;

            foreach (['email', 'phone', 'address', 'url'] as $suffix) {
                if ($rule === null && str_ends_with($name, '_' . $suffix)) {
                    $rule = self::NAME_RULES[$suffix];
                }
            }

            // A long text from the name rules doesn't fit a 255-character string column
            if ($rule !== null && $type === 'string' && $rule[0] === 'paragraph') {
                $rule = ['sentence'];
            }
        }

        $rule ??= self::TYPE_RULES[$type] ?? self::TYPE_RULES['string'];

        return ['kind' => 'faker', 'method' => $rule[0], 'args' => $rule[1] ?? [], 'unique' => $unique];
    }

    /******
     * ! MARK: PHP CODE (FACTORY)
     * ? detector: Safe PHP literals (var_export)
     * - The related model is used when it exists, otherwise the DB facade, so the factory never
     *   refers to a class that isn't there
     * ******/
    public static function expression(array $column, string $modelName): string
    {
        $guess = self::guess($column);

        return match ($guess['kind']) {
            'enum' => 'fake()->randomElement(' . PhpExport::list($guess['values']) . ')',
            'json' => "json_encode(['value' => fake()->word()])",
            'foreign' => self::foreignExpression($guess['table'], $modelName),
            default => 'fake()->' . ($guess['unique'] ? 'unique()->' : '') . $guess['method']
                . '(' . implode(', ', array_map(fn ($arg) => var_export($arg, true), $guess['args'])) . ')',
        };
    }

    protected static function foreignExpression(string $table, string $modelName): string
    {
        $relatedModel = Naming::modelNameFromTable($table);

        if ($relatedModel === $modelName || class_exists("App\\Models\\{$relatedModel}")) {
            return "\\App\\Models\\{$relatedModel}::query()->inRandomOrder()->value('id')";
        }

        return "\\Illuminate\\Support\\Facades\\DB::table(" . var_export($table, true) . ")->inRandomOrder()->value('id')";
    }

    /******
     * ! MARK: VALUE NOW ("FILL WITH FAKE DATA")
     * - Returns plain values (dates as text), because they go into form fields
     * - A foreign key gets a random existing id, or null when the related table is empty or missing
     * ******/
    public static function value(array $column): mixed
    {
        $guess = self::guess($column);

        if ($guess['kind'] === 'enum') {
            return $guess['values'] === [] ? null : fake()->randomElement($guess['values']);
        }

        if ($guess['kind'] === 'json') {
            return json_encode(['value' => fake()->word()]);
        }

        if ($guess['kind'] === 'foreign') {
            try {
                return DbSchema::hasTable($guess['table'])
                    ? DB::table($guess['table'])->inRandomOrder()->value('id')
                    : null;
            } catch (Throwable) {
                return null;
            }
        }

        $faker = $guess['unique'] ? fake()->unique() : fake();
        $value = $faker->{$guess['method']}(...$guess['args']);

        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => $value,
        };
    }

    // Faker is a dev dependency of Laravel apps, so it is missing after `composer install --no-dev`
    public static function isAvailable(): bool
    {
        return class_exists(\Faker\Factory::class);
    }
}
