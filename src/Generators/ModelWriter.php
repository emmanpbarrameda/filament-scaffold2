<?php

namespace Emmanpbarrameda\FilamentScaffold2\Generators;

use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Emmanpbarrameda\FilamentScaffold2\Support\PhpExport;

/********************************************
 * ! Writes the Eloquent model file (always app/Models)
 * ? Only the last segment of the "Model" input is used as the class name
 * foreignId columns become belongsTo() methods (see relations())
 ********************************************/
final class ModelWriter
{
    /* =========================================
     * ! MARK: Model file
     * ========================================= */
    /**
     * @param  list<array{method: string, model: string, column: string}>|null  $relations  null = every foreignId column
     */
    public static function buildModel(array $data, ?array $relations = null): string
    {
        $modelName = Naming::getFileName($data['Model']);
        $tableName = $data['Table Name'];
        $softDeletes = (bool) ($data['soft_delete'] ?? false);

        // STEP 1: Imports + traits (SoftDeletes only when the migration has softDeletes())
        $imports = ['Illuminate\Database\Eloquent\Factories\HasFactory', 'Illuminate\Database\Eloquent\Model'];
        $traits = ['HasFactory'];

        if ($softDeletes) {
            $imports[] = 'Illuminate\Database\Eloquent\SoftDeletes';
            $traits[] = 'SoftDeletes';
        }

        $relations ??= self::relations($data);
        if ($relations !== []) {
            $imports[] = 'Illuminate\Database\Eloquent\Relations\BelongsTo';
        }

        sort($imports);

        // STEP 2: $table + $fillable (every column from the repeater)
        $useLines = implode("\n", array_map(fn ($import) => "use {$import};", $imports));
        $traitLine = 'use ' . implode(', ', $traits) . ';';
        $fillable = PhpExport::list(array_column($data['Table'] ?? [], 'name'));
        $tableExport = var_export($tableName, true);
        $relationMethods = self::renderRelations($relations);

        // STEP 3: Render the file
        // ? detector: the heredoc indentation IS the output's indentation; don't re-indent this block
        return <<<PHP
        <?php

        namespace App\Models;

        {$useLines}

        class {$modelName} extends Model
        {
            {$traitLine}

            protected \$table = {$tableExport};

            protected \$fillable = {$fillable};{$relationMethods}
        }

        PHP;
    }

    /* =========================================
     * ? MARK: Relationships
     * ========================================= */

    /**
     * One belongsTo per foreignId column: category_id → category(): BelongsTo → Category (from the related table).
     *
     * @return list<array{method: string, model: string, column: string}>
     */
    public static function relations(array $data): array
    {
        $relations = [];

        foreach ($data['Table'] ?? [] as $column) {
            if (($column['type'] ?? '') !== 'foreignId') {
                continue;
            }

            $relations[] = [
                'method' => Naming::relationName((string) $column['name']),
                'model' => Naming::modelNameFromTable((string) ($column['related_table'] ?? '')),
                'column' => (string) $column['name'],
            ];
        }

        return $relations;
    }

    /**
     * Splits relations into the ones that can be written and the ones whose related model is missing.
     * ? detector: a belongsTo() to a class that doesn't exist breaks make:filament-resource --generate,
     *   so only relations whose model exists (or this same model, for a self-reference) are written
     *
     * @return array{0: list<array{method: string, model: string, column: string}>, 1: list<array{method: string, model: string, column: string}>}
     */
    public static function splitRelations(array $data, string $modelName): array
    {
        $ok = [];
        $missing = [];

        foreach (self::relations($data) as $relation) {
            if ($relation['model'] === $modelName || class_exists("App\\Models\\{$relation['model']}")) {
                $ok[] = $relation;
            } else {
                $missing[] = $relation;
            }
        }

        return [$ok, $missing];
    }

    /** @param  list<array{method: string, model: string, column: string}>  $relations */
    protected static function renderRelations(array $relations): string
    {
        $code = '';

        foreach ($relations as $relation) {
            // ? detector: the method name comes from the column (category_id → category), so Laravel's
            //   default foreign key matches and no second argument is needed
            $code .= "\n\n    public function {$relation['method']}(): BelongsTo"
                . "\n    {"
                . "\n        return \$this->belongsTo({$relation['model']}::class);"
                . "\n    }";
        }

        return $code;
    }
}
