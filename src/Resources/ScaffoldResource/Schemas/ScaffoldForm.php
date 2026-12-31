<?php

namespace Emmanpbarrameda\FilamentScaffold2\Resources\ScaffoldResource\Schemas;

use Closure;
use Emmanpbarrameda\FilamentScaffold2\Database\TableInspector;
use Emmanpbarrameda\FilamentScaffold2\Integrations\ApiServiceGenerator;
use Emmanpbarrameda\FilamentScaffold2\Integrations\ShieldPolicyGenerator;
use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldRules;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldValidator;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Schema as DbSchema;

/******
 * ! src/Resources/ScaffoldResource/Schemas/ScaffoldForm.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold Manager form (table, options, columns)
 * - The field names ("Table Name", "Model", "Table", ...) are the array keys GenerateScaffold and
 *   ScaffoldSpec read; renaming a field breaks generation
 * ******/
final class ScaffoldForm
{
    /******
     * ! MARK: LAYOUT
     * - 3 columns: info (2) + options (1), then full-width sections
     * ******/
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                self::tableAndResourceSection(),
                self::generationOptionsSection(),
                self::tableStructureSection(),
                /******
                 * ? detector: Scaffold Manager form - Sample data section
                 * ******/
                SampleDataSection::make(),
                self::migrationFeaturesSection(),
            ])
            ->columns(3);
    }

    /******
     * ! MARK: TABLE & RESOURCE INFORMATION
     * ? detector: Existing table reader (Choose Table)
     * ? detector: Scaffold naming helpers (model, resource, label, relation names)
     * - Table name, existing-table picker, model name, derived resource name
     * - Typing a table name or picking a table fills Model + Resource; picking a table also loads its
     *   columns and unchecks Create Migration
     * ******/
    protected static function tableAndResourceSection(): Section
    {
        return Section::make('Table & Resource Information')
            ->schema([
                Grid::make(2)
                    ->schema([
                        TextInput::make('Table Name')
                            ->live(onBlur: true)
                            ->regex(ScaffoldRules::IDENTIFIER_REGEX)
                            ->validationMessages(['regex' => 'Use letters, numbers and underscores only (e.g. product_categories).'])
                            ->afterStateUpdated(function (Set $set, $state) {
                                if (blank($state)) {
                                    return;
                                }
                                $modelName = Naming::modelNameFromTable($state);
                                $set('Model', 'app\\Models\\' . $modelName);
                                $set('Resource', Naming::expectedResourceLabel($modelName));
                            })
                            ->required(),

                        Select::make('Choose Table')
                            ->options(fn() => TableInspector::getAllTableNames())
                            ->searchable()
                            ->dehydrated(false)
                            ->live()
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Pick an existing table to load its columns. "Create Migration" is turned off, and timestamps / soft delete follow the table.')
                            ->afterStateUpdated(function (Set $set, $state) {
                                if (!$state) {
                                    return;
                                }

                                $modelName = Naming::modelNameFromTable($state);
                                $set('Table Name', $state);
                                $set('Model', 'app\\Models\\' . $modelName);
                                $set('Resource', Naming::expectedResourceLabel($modelName));
                                $set('Table', TableInspector::getTableColumns($state));
                                $set('create_migration', false);
                                // Follow the table's own columns: soft_delete adds SoftDeletes to the model,
                                // which breaks every query when the table has no deleted_at
                                $set('Created_at & Updated_at', DbSchema::hasColumn($state, 'created_at'));
                                $set('soft_delete', DbSchema::hasColumn($state, 'deleted_at'));
                            }),
                    ]),

                Grid::make(2)
                    ->schema([
                        TextInput::make('Model')
                            ->default('app\\Models\\')
                            ->required()
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Models are always written to app/Models. Only the class name (last segment) is used.')
                            ->rule(function () {
                                return function (string $attribute, $value, Closure $fail) {
                                    $name = Naming::getFileName((string) $value);
                                    if (!preg_match(ScaffoldRules::MODEL_NAME_REGEX, $name)) {
                                        $fail('The model class name must be PascalCase (e.g. app\\Models\\ProductCategory).');
                                    }
                                };
                            })
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, $state) {
                                $set('Resource', Naming::expectedResourceLabel(Naming::getFileName((string) $state)));
                            }),

                        TextInput::make('Resource')
                            ->disabled()
                            ->dehydrated(false)
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Derived from the model name by make:filament-resource.'),
                    ]),
            ])
            ->columnSpan(2);
    }

    /******
     * ! MARK: GENERATION OPTIONS
     * ? detector: Shield policy + permissions (shield:generate)
     * ? detector: API service (rupadana/filament-api-service)
     * - Which files and commands to run
     * - Create Policy / Create API are hidden when Shield / rupadana aren't installed
     * ******/
    protected static function generationOptionsSection(): Section
    {
        return Section::make('Generation Options')
            ->schema([
                Checkbox::make('create_resource')
                    ->default(true)
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Generate Filament resource files (list, create, edit pages)'),

                Checkbox::make('create_model')
                    ->default(true)
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Create an Eloquent model for the table (skipped if the file already exists)'),

                Checkbox::make('simple_resource')
                    ->default(true)
                    ->label('Simple Resource')
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'One page with modal forms instead of separate Create / Edit pages. The form and the table still get their own files (Schemas/ and Tables/)'),

                Checkbox::make('create_migration')
                    ->default(true)
                    ->live()
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Create migration file (only for new tables)'),

                Checkbox::make('create_factory')
                    ->default(false)
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Generate factory for test/demo data generation'),

                Checkbox::make('create_controller')
                    ->default(false)
                    ->live()
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Create traditional Laravel resource controller'),

                Checkbox::make('run_migrate')
                    ->default(true)
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Run the migration right away (needed for the resource to read the columns)')
                    ->hidden(fn(Get $get) => !$get('create_migration')),

                Checkbox::make('create_route')
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Add a Route::resource() line to routes/web.php')
                    ->hidden(fn(Get $get) => !$get('create_controller')),

                Checkbox::make('create_policy')
                    ->default(true)
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Generate policy + permissions with shield:generate and give them to super_admin (requires Filament Shield and Create Resource)')
                    ->hidden(fn() => !ShieldPolicyGenerator::isAvailable()),

                Checkbox::make('create_api')
                    ->label('Create API')
                    ->default(true)
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Generate API endpoints (requires rupadana/filament-api-service)')
                    ->hidden(fn() => !ApiServiceGenerator::isAvailable()),
            ])
            ->columns(2)
            ->columnSpan(1);
    }

    /******
     * ! MARK: TABLE STRUCTURE
     * ? detector: Scaffold rules (names, types, keys, on delete)
     * - The column repeater (one item per column)
     * - id/timestamps/deleted_at are rejected here; the migration writer adds them
     * - Grid/Section below are layout only (no state path), so the item keys stay name, label, type, ...
     *   (the keys GenerateScaffold and ScaffoldSpec read)
     * ******/
    protected static function tableStructureSection(): Section
    {
        return Section::make('Table Structure')
            ->description('One item per column. id, timestamps and deleted_at are added for you.')
            ->schema([
                Repeater::make('Table')
                    ->label('Columns')
                    ->minItems(1)
                    ->addActionLabel('Add column')
                    ->collapsible()
                    ->cloneable()
                    // The collapsed item still shows the column in one line (see columnSummary())
                    ->itemLabel(fn(array $state): string => self::columnSummary($state))
                    ->schema([
                        // Main row: what almost every column needs
                        Grid::make(['default' => 1, 'md' => 2, 'xl' => 12])
                            ->schema([
                                TextInput::make('name')
                                    ->label('Field Name')
                                    ->required()
                                    ->live(onBlur: true) // Refreshes the Label placeholder and the item summary
                                    ->distinct()
                                    ->regex(ScaffoldRules::IDENTIFIER_REGEX)
                                    ->notIn(ScaffoldRules::RESERVED_COLUMNS)
                                    ->rule('ends_with:_id', fn(Get $get) => $get('type') === 'foreignId')
                                    ->validationMessages([
                                        'regex' => 'Letters, numbers and underscores only.',
                                        'not_in' => 'id and timestamp columns are added automatically.',
                                        'ends_with' => 'A foreignId column must end with _id (e.g. category_id).',
                                        'distinct' => 'Another column already has this name.',
                                    ])
                                    ->columnSpan(['default' => 1, 'md' => 1, 'xl' => 3]),
                                Select::make('type')
                                    ->native(false)
                                    ->searchable()
                                    ->options(ScaffoldRules::columnTypes())
                                    ->default('string')
                                    ->required()
                                    ->live()
                                    ->columnSpan(['default' => 1, 'md' => 1, 'xl' => 4]),
                                // Optional; the placeholder shows the label Filament uses when this is left empty
                                TextInput::make('label')
                                    ->label('Label')
                                    ->maxLength(255)
                                    ->placeholder(fn(Get $get) => Naming::defaultLabel((string) $get('name')))
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Shown as the label in the generated form and table. Leave empty to use the default.')
                                    ->columnSpan(['default' => 1, 'md' => 1, 'xl' => 4]),
                                Checkbox::make('nullable')
                                    ->inline(false)
                                    ->default(true)
                                    ->columnSpan(['default' => 1, 'md' => 1, 'xl' => 1]),
                            ]),

                        // Only for some types (enum values, foreignId relation)
                        TextInput::make('enum_values')
                            ->label('Enum values')
                            ->placeholder('draft,published,archived')
                            ->helperText('Comma-separated')
                            ->required(fn(Get $get) => $get('type') === 'enum')
                            ->visible(fn(Get $get) => $get('type') === 'enum'),
                        // foreignId only: the related table, and what happens to these rows when it is deleted
                        Grid::make(['default' => 1, 'md' => 2])
                            ->schema([
                                Select::make('related_table')
                                    ->label('Related table')
                                    ->options(fn(Get $get) => self::relatedTableOptions((string) $get('../../Table Name')))
                                    ->searchable()
                                    ->required(fn(Get $get) => $get('type') === 'foreignId')
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'The table this column points to. The model gets a belongsTo() relationship, and the resource gets a dropdown.'),
                                Select::make('on_delete')
                                    ->label('On delete')
                                    ->options(ScaffoldRules::ON_DELETE)
                                    ->default(array_key_first(ScaffoldRules::ON_DELETE))
                                    ->selectablePlaceholder(false),
                            ])
                            ->visible(fn(Get $get) => $get('type') === 'foreignId'),

                        // Rarely needed: collapsed unless one of them already has a value (e.g. from "Choose Table")
                        Section::make('More options: key, default value, comment')
                            ->compact()
                            ->collapsed(fn(Get $get) => blank($get('key')) && blank($get('default')) && blank($get('comment')))
                            ->schema([
                                Select::make('key')
                                    ->options([
                                        '' => 'NULL',
                                        'unique' => 'Unique',
                                        'index' => 'Index',
                                    ])
                                    ->default(''),
                                TextInput::make('default'),
                                Textarea::make('comment')
                                    ->rows(1)
                                    ->autosize(),
                            ])
                            ->columns(['default' => 1, 'md' => 3]),
                    ]),
            ])
            ->columnSpan('full');
    }

    /******
     * - One-line summary shown on each column item, e.g. "title · string · unique · label "Pamagat""
     * - Must return a string: Filament 4.0's itemLabel() doesn't accept Htmlable
     * ******/
    public static function columnSummary(array $state): string
    {
        $name = trim((string) ($state['name'] ?? ''));
        $type = (string) ($state['type'] ?? '');
        $parts = [$name !== '' ? $name : 'New column'];

        if ($type === 'foreignId') {
            $related = (string) ($state['related_table'] ?? '');
            $parts[] = 'foreignId → ' . ($related !== '' ? $related : '?') . ' (' . ($state['on_delete'] ?? 'restrict') . ')';
        } elseif ($type === 'enum') {
            $parts[] = 'enum: ' . implode(', ', ScaffoldValidator::parseEnumValues($state['enum_values'] ?? ''));
        } elseif ($type !== '') {
            $parts[] = $type;
        }

        $parts[] = ($state['nullable'] ?? false) ? 'nullable' : 'required';

        if (filled($state['key'] ?? null)) {
            $parts[] = (string) $state['key'];
        }
        if (filled($state['default'] ?? null)) {
            $parts[] = 'default ' . $state['default'];
        }
        if (filled($state['label'] ?? null)) {
            $parts[] = 'label "' . $state['label'] . '"';
        }

        return implode(' · ', $parts);
    }

    /**
     * Existing tables + the table being scaffolded, so a self-reference (parent_id → this table) works.
     *
     * @return array<string, string>
     */
    protected static function relatedTableOptions(string $currentTable): array
    {
        $options = TableInspector::getAllTableNames();

        if (preg_match(ScaffoldRules::IDENTIFIER_REGEX, $currentTable) && !isset($options[$currentTable])) {
            $options = [$currentTable => "{$currentTable} (this table)"] + $options;
        }

        return $options;
    }

    /******
     * ! MARK: MIGRATION ADDITIONAL FEATURES
     * - Timestamps and soft deletes (soft_delete also adds SoftDeletes to the model and
     *   --soft-deletes to the resource)
     * ******/
    protected static function migrationFeaturesSection(): Section
    {
        return Section::make('Migration Additional Features')
            ->schema([
                Checkbox::make('Created_at & Updated_at')
                    ->label('Created_at & Updated_at timestamps')
                    ->default(true)
                    ->inline(),
                Checkbox::make('soft_delete')
                    ->label('soft_delete (recycle bin)')
                    ->default(true)
                    ->inline(),
            ])
            ->columns(3)
            ->columnSpan('full');
    }
}
