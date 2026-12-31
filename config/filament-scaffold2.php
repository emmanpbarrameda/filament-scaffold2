<?php

/******
 * ! config/filament-scaffold2.php
 * ? detector: Filament Scaffold 2
 * - Publish with: php artisan vendor:publish --tag=filament-scaffold2-config
 * ******/
return [

    /******
     * ! MARK: ENABLE THE SCAFFOLD MANAGER
     * ? detector: Scaffold2 enabled switch (FILAMENT_SCAFFOLD2_ENABLED)
     * - The Scaffold Manager writes PHP files (models, migrations, resources, policies, routes)
     *   to disk from user input
     * - Default: ON when APP_ENV=local, OFF in every other environment
     * - Set FILAMENT_SCAFFOLD2_ENABLED=true or false in .env to override it
     * - Enabling it on a production server is possible but not recommended
     * ******/
    'enabled' => env('FILAMENT_SCAFFOLD2_ENABLED', env('APP_ENV', 'production') === 'local'),

    /******
     * ! MARK: POLICY FOR THE SCAFFOLD MANAGER PAGE
     * ? detector: Scaffold Manager policy (ScaffoldPolicy)
     * - Registered for the package's Scaffold model when the class exists, so role permissions
     *   (e.g. Filament Shield) control who can open the page
     * - Generate it with: php artisan shield:generate --resource=ScaffoldResource
     * - Set to null to skip it
     * ******/
    'policy' => 'App\\Policies\\ScaffoldPolicy',

    /******
     * ! MARK: NAVIGATION
     * ? detector: Scaffold Manager navigation (group, icon, sort, label)
     * ******/
    'navigation' => [
        'group' => 'System',
        'icon' => 'heroicon-o-cube-transparent',
        'sort' => 99,
        'label' => 'Scaffold2 Manager',
    ],

];
