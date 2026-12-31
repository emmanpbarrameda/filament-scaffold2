<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

use Illuminate\Support\Str;

/******
 * ! src/Support/Naming.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold naming helpers (model, resource, label, relation names)
 * - Turns user input (paths, table and column names) into class, method and label names
 * ******/
final class Naming
{
    /******
     * - Last segment of a class path, without ".php"
     * - Accepts both / and \ — basename() doesn't split backslashes on Linux/macOS
     * ******/
    public static function getFileName(?string $path): string
    {
        $path = str_replace('/', '\\', (string) $path);
        $name = Str::afterLast($path, '\\');

        return Str::beforeLast($name, '.php');
    }

    // category_id → category, main_author_id → mainAuthor (the belongsTo method name)
    public static function relationName(string $column): string
    {
        return Str::camel(Str::beforeLast($column, '_id'));
    }

    // product_categories → ProductCategory
    public static function modelNameFromTable(string $table): string
    {
        return Str::studly(Str::singular($table));
    }

    /******
     * - The label Filament shows for a field or column without ->label():
     *   full_name → "Full name", createdAt → "Created at"
     * - Mirrors Filament's Field::getDefaultLabel() / Column::getLabel(), so the form placeholder
     *   and ResourceLabelWriter's "same as default" check match what Filament renders
     * ******/
    public static function defaultLabel(string $name): string
    {
        return (string) Str::of($name)->afterLast('.')->kebab()->replace(['-', '_'], ' ')->ucfirst();
    }

    // The resource class make:filament-resource will create (v4/v5 nested layout), shown in the form
    public static function expectedResourceLabel(string $modelName): string
    {
        if ($modelName === '') {
            return '';
        }

        return 'app\\Filament\\Resources\\' . Str::plural($modelName) . '\\' . $modelName . 'Resource';
    }
}
