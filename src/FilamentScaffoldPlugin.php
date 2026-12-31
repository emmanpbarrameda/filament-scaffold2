<?php

namespace Emmanpbarrameda\FilamentScaffold2;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Emmanpbarrameda\FilamentScaffold2\Resources\ScaffoldResource;

/******
 * ! src/FilamentScaffoldPlugin.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold2 panel plugin
 * - Added to a panel with ->plugins([FilamentScaffoldPlugin::make()])
 * ******/
class FilamentScaffoldPlugin implements Plugin
{
    public function getId(): string
    {
        return 'filament-scaffold2';
    }

    /******
     * ! MARK: REGISTER
     * ? detector: Scaffold Manager resource (navigation, access, form, pages)
     * ? detector: Scaffold2 enabled switch (FILAMENT_SCAFFOLD2_ENABLED)
     * - First gate: when the switch is off, the resource isn't registered at all
     * - ScaffoldResource::canAccess() is the second gate
     * ******/
    public function register(Panel $panel): void
    {
        if (config('filament-scaffold2.enabled', false)) {
            $panel->resources([
                ScaffoldResource::class,
            ]);
        }
    }

    public function boot(Panel $panel): void
    {
        //
    }

    /******
     * ! MARK: FACTORY HELPERS
     * ******/
    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }
}
