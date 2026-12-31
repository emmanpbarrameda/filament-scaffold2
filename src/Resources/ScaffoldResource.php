<?php

namespace Emmanpbarrameda\FilamentScaffold2\Resources;

use BackedEnum;
use Emmanpbarrameda\FilamentScaffold2\Models\Scaffold;
use Emmanpbarrameda\FilamentScaffold2\Resources\ScaffoldResource\Pages;
use Emmanpbarrameda\FilamentScaffold2\Resources\ScaffoldResource\Schemas\ScaffoldForm;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/******
 * ! src/Resources/ScaffoldResource.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold Manager resource (navigation, access, form, pages)
 * - Only wires the module together: navigation, access, form and pages
 * - The work happens in Actions\GenerateScaffold (create) and Actions\PreviewScaffold (preview)
 * ******/
class ScaffoldResource extends Resource
{
    /******
     * ? detector: Scaffold placeholder model (no table)
     * ******/
    protected static ?string $model = Scaffold::class;

    protected static ?string $pluralModelLabel = 'Scaffold';

    protected static ?string $modelLabel = 'Scaffold';

    protected static bool $shouldRegisterNavigation = true;

    /******
     * ! MARK: NAVIGATION
     * ? detector: Scaffold Manager navigation (group, icon, sort, label)
     * - Read from config/filament-scaffold2.php
     * ******/
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return config('filament-scaffold2.navigation.group', 'System');
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return config('filament-scaffold2.navigation.icon', 'heroicon-o-cube-transparent');
    }

    public static function getNavigationSort(): ?int
    {
        return config('filament-scaffold2.navigation.sort', 99);
    }

    // The return type stays `string`: Filament 4.0 declares string, and an override may not widen it
    public static function getNavigationLabel(): string
    {
        return config('filament-scaffold2.navigation.label', 'Scaffold Manager');
    }

    /******
     * ! MARK: ACCESS
     * ? detector: Scaffold2 enabled switch (FILAMENT_SCAFFOLD2_ENABLED)
     * - Second gate on top of the plugin's register() check, so the page is unreachable
     *   when the switch is off
     * ******/
    public static function canAccess(): bool
    {
        return (bool) config('filament-scaffold2.enabled', false) && parent::canAccess();
    }

    /******
     * ! src/Resources/ScaffoldResource/Schemas/ScaffoldForm.php
     * ? detector: Scaffold Manager form (table, options, columns)
     * ******/
    public static function form(Schema $schema): Schema
    {
        return ScaffoldForm::configure($schema);
    }

    /******
     * ! src/Resources/ScaffoldResource/Pages/CreateScaffold.php
     * ? detector: Scaffold Manager page (Create, Preview, JSON buttons)
     * ******/
    public static function getPages(): array
    {
        return [
            'index' => Pages\CreateScaffold::route('/'),
        ];
    }
}
