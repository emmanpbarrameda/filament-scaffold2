<?php

namespace Emmanpbarrameda\FilamentScaffold2\Generators;

use Emmanpbarrameda\FilamentScaffold2\Support\FakerColumnGuesser;
use Emmanpbarrameda\FilamentScaffold2\Support\Naming;

/******
 * ! src/Generators/FactoryWriter.php
 * ? detector: Filament Scaffold 2
 * ? detector: Factory writer (fake data per column)
 * - Writes database/factories/{Model}Factory.php with a Faker value for every column,
 *   instead of the empty definition from make:factory
 * - An existing factory is never overwritten (it may be hand-edited)
 * ******/
final class FactoryWriter
{
    public static function path(string $modelName): string
    {
        return "database/factories/{$modelName}Factory.php";
    }

    /******
     * ! MARK: FACTORY FILE
     * ? detector: Fake data per column (Faker)
     * ******/
    public static function buildFactory(array $data): string
    {
        $modelName = Naming::getFileName($data['Model']);

        // STEP 1: One line per column: 'name' => fake()->...
        $lines = [];
        foreach ($data['Table'] ?? [] as $column) {
            $name = (string) ($column['name'] ?? '');

            if ($name !== '') {
                $lines[] = '            ' . var_export($name, true) . ' => ' . FakerColumnGuesser::expression($column, $modelName) . ',';
            }
        }

        $definition = implode("\n", $lines);

        // STEP 2: Render the file. The heredoc indentation IS the output's indentation; don't re-indent this block.
        // rtrim() + "\n": the file always ends with one newline, whatever an editor does to the blank line above PHP;
        return rtrim(<<<PHP
        <?php

        namespace Database\Factories;

        use App\Models\\{$modelName};
        use Illuminate\Database\Eloquent\Factories\Factory;

        /**
         * @extends Factory<{$modelName}>
         */
        class {$modelName}Factory extends Factory
        {
            protected \$model = {$modelName}::class;

            /**
             * @return array<string, mixed>
             */
            public function definition(): array
            {
                return [
        {$definition}
                ];
            }
        }
        PHP) . "\n";
    }
}
