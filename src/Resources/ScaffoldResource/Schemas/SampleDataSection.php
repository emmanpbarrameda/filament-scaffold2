<?php

namespace Emmanpbarrameda\FilamentScaffold2\Resources\ScaffoldResource\Schemas;

use Emmanpbarrameda\FilamentScaffold2\Support\FakerColumnGuesser;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldRules;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldValidator;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Str;
use Throwable;

/******
 * ! src/Resources/ScaffoldResource/Schemas/SampleDataSection.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold Manager form - Sample data section
 * - "Sample Seeder Data" in the Scaffold Manager form: None, Fake data (a number of Faker rows) or Rows
 *   (typed in a table, or filled with fake data first and then edited)
 * - The row fields are built from the Table Structure columns, so they change when the columns change
 * - The state keys (seed_mode, seed_count, seed_rows, run_seeder) are read by SeederWriter and ScaffoldSpec
 * ******/
final class SampleDataSection
{
    /******
     * ! MARK: SECTION
     * ? detector: Seeder writer (sample data)
     * ******/
    public static function make(): Section
    {
        $mode = fn (Get $get) => $get('seed_mode') ?? 'none';

        return Section::make('Sample Seeder Data')
            ->description('Optional. Writes a seeder in database/seeders. Run it right away with "Run the seeder", or later with php artisan db:seed --class=...Seeder.')
            ->collapsible()
            ->schema([
                ToggleButtons::make('seed_mode')
                    ->hiddenLabel()
                    ->options(ScaffoldRules::SEED_MODES)
                    ->icons([
                        'none' => 'heroicon-o-minus-circle',
                        'fake' => 'heroicon-o-sparkles',
                        'rows' => 'heroicon-o-table-cells',
                    ])
                    ->default('none')
                    ->grouped()
                    ->live(),

                TextInput::make('seed_count')
                    ->label('Number of fake rows')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(ScaffoldRules::SEED_MAX_ROWS)
                    ->default(10)
                    ->required(fn (Get $get) => $mode($get) === 'fake')
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Made by the factory with Faker each time the seeder runs. "Fake data" also creates the factory.')
                    ->visible(fn (Get $get) => $mode($get) === 'fake'),

                // Rows takes its columns from Table Structure, so say so while there are none yet.
                Text::make('Add your columns in Table Structure first (each with a Field Name). The rows table shows here, one input per column.')
                    ->color('warning')
                    ->visible(fn (Get $get) => $mode($get) === 'rows' && self::namedColumns((array) $get('Table')) === []),

                Repeater::make('seed_rows')
                    ->label('Rows')
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'One row per record. The columns come from Table Structure.')
                    ->table(fn (Get $get) => self::tableColumns((array) $get('Table')))
                    ->schema(fn (Get $get) => self::rowFields((array) $get('Table'), (string) $get('Table Name')))
                    ->defaultItems(0)
                    ->minItems(fn (Get $get) => $mode($get) === 'rows' ? 1 : null)
                    ->maxItems(ScaffoldRules::SEED_MAX_ROWS)
                    ->addActionLabel('Add row')
                    ->reorderable(false)
                    ->visible(fn (Get $get) => $mode($get) === 'rows' && self::namedColumns((array) $get('Table')) !== []),

                Actions::make([self::fillWithFakeDataAction()])
                    ->key('sampleDataActions')
                    ->visible(fn (Get $get) => $mode($get) === 'rows' && self::namedColumns((array) $get('Table')) !== []),

                Checkbox::make('run_seeder')
                    ->label('Run the seeder after creating')
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Adds the rows to the database right away (after the migration).')
                    ->default(false)
                    ->visible(fn (Get $get) => $mode($get) !== 'none'),
            ])
            ->columnSpan('full');
    }

    /******
     * ! MARK: ROW FIELDS (FROM THE COLUMNS)
     * - One field per column, picked by the column type; the field name IS the column name
     * - Required when the column is NOT NULL without a default, like ScaffoldValidator checks
     * ******/
    protected static function rowFields(array $columns, string $tableName): array
    {
        return array_map(function (array $column) use ($tableName): Field {
            $name = (string) $column['name'];
            $type = (string) ($column['type'] ?? 'string');

            $field = match (true) {
                $type === 'enum' => Select::make($name)->options(self::enumOptions($column)),
                $type === 'foreignId' => Select::make($name)
                    ->options(fn () => self::relatedRecordOptions((string) ($column['related_table'] ?? ''), $tableName))
                    ->searchable(),
                $type === 'boolean' => Checkbox::make($name),
                $type === 'date' => DatePicker::make($name),
                in_array($type, ['dateTime', 'timestamp'], true) => DateTimePicker::make($name),
                $type === 'time' => TimePicker::make($name),
                in_array($type, ScaffoldRules::NUMERIC_TYPES, true) => TextInput::make($name)->numeric(),
                in_array($type, ['text', 'mediumText', 'longText', 'json', 'jsonb'], true) => Textarea::make($name)->rows(1)->autosize(),
                default => TextInput::make($name),
            };

            return $field->required(self::isRequired($column));
        }, self::namedColumns($columns));
    }

    // Table headers, in the same order as rowFields()
    protected static function tableColumns(array $columns): array
    {
        return array_map(
            fn (array $column) => TableColumn::make((string) $column['name'])->markAsRequired(self::isRequired($column)),
            self::namedColumns($columns),
        );
    }

    /******
     * ! MARK: FILL WITH FAKE DATA
     * ? detector: Fake data per column (Faker)
     * - Adds rows now, with the same guesses the factory uses, so they can be edited before Create
     * ******/
    protected static function fillWithFakeDataAction(): Action
    {
        return Action::make('fillWithFakeData')
            ->label('Fill with fake data')
            ->icon('heroicon-o-sparkles')
            ->color('gray')
            ->modalHeading('Fill with fake data')
            ->modalDescription('Adds rows made with Faker. You can edit them before creating.')
            ->modalWidth('sm')
            ->modalSubmitActionLabel('Add rows')
            ->schema([
                TextInput::make('count')
                    ->label('Rows to add')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(100)
                    ->default(5)
                    ->required(),
            ])
            ->action(function (array $data, Get $get, Set $set) {
                if (!FakerColumnGuesser::isAvailable()) {
                    Notification::make()
                        ->danger()
                        ->title('Faker is not installed')
                        ->body('Fake data needs fakerphp/faker (a dev dependency of Laravel). Run composer install without --no-dev.')
                        ->send();

                    return;
                }

                $columns = self::namedColumns((array) $get('Table'));
                $rows = (array) ($get('seed_rows') ?? []);
                $count = min((int) $data['count'], ScaffoldRules::SEED_MAX_ROWS - count($rows));

                for ($i = 0; $i < $count; $i++) {
                    $row = [];
                    foreach ($columns as $column) {
                        $row[$column['name']] = FakerColumnGuesser::value($column);
                    }

                    $rows[(string) Str::uuid()] = $row;
                }

                $set('seed_rows', $rows);
            });
    }

    /******
     * ! MARK: HELPERS
     * ******/

    // Columns with a usable name (a column still being typed is left out until it has one)
    protected static function namedColumns(array $columns): array
    {
        return array_values(array_filter(
            $columns,
            fn ($column) => is_array($column) && preg_match(ScaffoldRules::IDENTIFIER_REGEX, (string) ($column['name'] ?? '')),
        ));
    }

    protected static function isRequired(array $column): bool
    {
        return !($column['nullable'] ?? false) && blank($column['default'] ?? null);
    }

    protected static function enumOptions(array $column): array
    {
        $values = ScaffoldValidator::parseEnumValues($column['enum_values'] ?? '');

        return array_combine($values, $values) ?: [];
    }

    /******
     * - Rows of the related table as "#3 Category name", for the foreignId dropdown
     * - The label is the first of name / title / label / email / code that the table has, else only the id
     * - Empty for this same table (it doesn't exist yet) and for a table that isn't there
     * ******/
    protected static function relatedRecordOptions(string $related, string $tableName): array
    {
        if ($related === '' || $related === $tableName) {
            return [];
        }

        try {
            if (!DbSchema::hasTable($related)) {
                return [];
            }

            $label = collect(['name', 'title', 'label', 'email', 'code'])
                ->first(fn ($column) => DbSchema::hasColumn($related, $column));

            return DB::table($related)
                ->orderBy('id')
                ->limit(500)
                ->get(array_filter(['id', $label]))
                ->mapWithKeys(fn ($row) => [$row->id => '#' . $row->id . ($label ? ' ' . $row->{$label} : '')])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
