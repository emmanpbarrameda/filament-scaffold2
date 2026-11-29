<?php

namespace Emmanpbarrameda\FilamentScaffold2\Generators;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/********************************************
 * ? Appends a Route::resource() line to routes/web.php
 * Only when "Create Controller" + "Create Route" are both checked
 ********************************************/
final class RouteWriter
{
    /* =========================================
     * ? MARK: Resource route
     * ========================================= */
    public static function addRoutes(string $tableName, string $modelName): void
    {
        $filePath = base_path('routes/web.php');

        if (! File::exists($filePath)) {
            return;
        }

        // STEP 1: Append once
        // ? detector: running the same scaffold twice must not add a duplicate route
        if (! self::routeExists($modelName)) {
            File::append($filePath, "\n" . self::line($tableName, $modelName) . "\n");
        }
    }

    /** The Route::resource() line: kebab-case URI, controller by FQCN. */
    public static function line(string $tableName, string $modelName): string
    {
        $uri = str_replace('_', '-', Str::snake($tableName));

        return "Route::resource('{$uri}', \\App\\Http\\Controllers\\{$modelName}Controller::class)->only(['index', 'show']);";
    }

    public static function routeExists(string $modelName): bool
    {
        $filePath = base_path('routes/web.php');

        return File::exists($filePath) && str_contains(File::get($filePath), "{$modelName}Controller::class");
    }
}
