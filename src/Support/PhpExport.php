<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

/******
 * ! src/Support/PhpExport.php
 * ? detector: Filament Scaffold 2
 * ? detector: Safe PHP literals (var_export)
 * - Writes user input into generated code as PHP literals
 * - var_export() escapes quotes and backslashes, so user input can't break the file
 * ******/
final class PhpExport
{
    // ['a', "it's"] → "['a', 'it\'s']"
    public static function list(array $values): string
    {
        return '[' . implode(', ', array_map(fn($value) => var_export((string) $value, true), $values)) . ']';
    }
}
