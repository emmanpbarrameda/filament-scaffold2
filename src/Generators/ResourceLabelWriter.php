<?php

namespace Emmanpbarrameda\FilamentScaffold2\Generators;

use Emmanpbarrameda\FilamentScaffold2\Integrations\ApiServiceGenerator;
use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Illuminate\Support\Facades\File;

/******
 * ! src/Generators/ResourceLabelWriter.php
 * ? detector: Filament Scaffold 2
 * ? detector: Column labels writer (->label() in the resource)
 * - Adds ->label('...') to the generated resource for columns that have a Label
 * - Runs after make:filament-resource --generate (that command writes the files, not this package)
 * - Never fatal: a field it can't find is reported back, and the resource still works with the default label
 * ******/
final class ResourceLabelWriter
{
    /******
     * ! MARK: APPLY LABELS
     * ? detector: Scaffold naming helpers (model, resource, label, relation names)
     * ******/

    /**
     * @param  array<int, array<string, mixed>>  $columns  the form's "Table" repeater rows
     * @return array{applied: list<string>, kept: list<string>, missing: list<string>}
     */
    public static function apply(string $modelName, array $columns): array
    {
        // STEP 1: Only labels that differ from Filament's own default
        $labels = [];
        $relations = [];
        foreach ($columns as $column) {
            $name = (string) ($column['name'] ?? '');
            $label = trim((string) ($column['label'] ?? ''));

            if ($name !== '' && $label !== '' && $label !== Naming::defaultLabel($name)) {
                $labels[$name] = $label;

                // For a foreignId, --generate's table column is the relationship (category.name)
                if (($column['type'] ?? '') === 'foreignId') {
                    $relations[$name] = Naming::relationName($name);
                }
            }
        }

        if ($labels === []) {
            return ['applied' => [], 'kept' => [], 'missing' => []];
        }

        // STEP 2: The generated files (resource + Schemas/ + Tables/ in the v4/v5 layout)
        $files = self::resourceFiles("{$modelName}Resource");
        $applied = [];
        $kept = [];

        // STEP 3: Insert ->label() after every make('field') call of each labeled column.
        // A make('field') that already has ->label() is left alone (it may be hand-edited)
        foreach ($files as $path) {
            $original = File::get($path);
            $code = $original;

            foreach ($labels as $name => $label) {
                $fragments = [preg_quote($name, '/')];
                if (isset($relations[$name])) {
                    $fragments[] = preg_quote($relations[$name], '/') . '\.[A-Za-z0-9_]+';
                }

                foreach ($fragments as $fragment) {
                    $code = self::insertLabelFor($code, $fragment, $label, $found, $hasLabel);

                    if ($found) {
                        $applied[$name] = true;
                    }

                    if ($hasLabel) {
                        $kept[$name] = true;
                    }
                }
            }

            if ($code !== $original) {
                File::put($path, $code);
            }
        }

        $kept = array_diff_key($kept, $applied);

        return [
            'applied' => array_keys($applied),
            'kept' => array_keys($kept),
            'missing' => array_values(array_diff(array_keys($labels), array_keys($applied), array_keys($kept))),
        ];
    }

    /******
     * ! MARK: HELPERS
     * ******/

    /******
     * - Adds ->label() on its own line after `Something::make('field')`, keeping the indentation
     * - Skips calls that already have ->label() right after make() ($hasLabel = true)
     * ******/
    public static function insertLabel(string $code, string $name, string $label, ?bool &$found = null, ?bool &$hasLabel = null): string
    {
        return self::insertLabelFor($code, preg_quote($name, '/'), $label, $found, $hasLabel);
    }

    // Same as insertLabel(), with the make() argument given as a regex fragment (e.g. category\.[A-Za-z0-9_]+)
    protected static function insertLabelFor(string $code, string $nameFragment, string $label, ?bool &$found = null, ?bool &$hasLabel = null): string
    {
        $found = false;
        $call = '\b[A-Z][A-Za-z0-9_\\\\]*::make\(\s*[\'"]' . $nameFragment . '[\'"]\s*\)';
        $hasLabel = (bool) preg_match('/' . $call . '\s*->label\(/', $code);
        $pattern = '/^([ \t]*)(.*?' . $call . ')(?!\s*->label\()/m';

        return preg_replace_callback($pattern, function (array $m) use ($label, &$found) {
            $found = true;

            return $m[1] . $m[2] . "\n" . $m[1] . '    ->label(' . var_export($label, true) . ')';
        }, $code);
    }

    /** @return list<string> the resource file and the files next to it (Schemas/, Tables/, ...) */
    protected static function resourceFiles(string $resourceClassName): array
    {
        /******
         * ? detector: Resource file finder (v3 and v4/v5 layout)
         * ******/
        $resourceFile = ApiServiceGenerator::findResourceFile($resourceClassName);

        if ($resourceFile === null) {
            return [];
        }

        $directory = dirname($resourceFile);

        // Flat v3 layout (resource directly in app/Filament/Resources): never scan other resources
        if (realpath($directory) === realpath(app_path('Filament/Resources'))) {
            return [$resourceFile];
        }

        return collect(File::allFiles($directory))
            ->filter(fn($file) => $file->getExtension() === 'php')
            ->map(fn($file) => $file->getPathname())
            ->values()
            ->all();
    }
}
