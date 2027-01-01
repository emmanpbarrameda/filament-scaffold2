# Filament Scaffold 2

[![Latest Version on Packagist](https://img.shields.io/packagist/v/emmanpbarrameda/filament-scaffold2.svg?style=flat-square)](https://packagist.org/packages/emmanpbarrameda/filament-scaffold2)
[![Total Downloads](https://img.shields.io/packagist/dt/emmanpbarrameda/filament-scaffold2.svg?style=flat-square)](https://packagist.org/packages/emmanpbarrameda/filament-scaffold2)

**Describe a table once. Get the whole Filament module.**

One form in your panel (or one JSON file an AI can write) creates the **migration, model, factory, seeder, Filament resource, controller, route, Shield policy and API service**, and shows you the code before anything is written. For **Filament v4 and v5**.

## 📖 [Read the full documentation here >>](https://emmanpbarrameda.github.io/dev-notes/filament-scaffold2/)

[![Watch the demo](https://raw.githubusercontent.com/emmanpbarrameda/filament-scaffold2/main/art/demo-video.png)](https://github.com/user-attachments/assets/a6aaf5a7-7fb6-4a31-ac86-d65a18e8986f)

## 📖 [Read the full documentation here >>](https://emmanpbarrameda.github.io/dev-notes/filament-scaffold2/)

Every feature, step by step, with screenshots: columns and relationships, sample seeder data, the preview, JSON specs and the AI prompt, terminal commands, configuration and permissions.

## Install

```bash
composer require emmanpbarrameda/filament-scaffold2
```

```php
// app/Providers/Filament/AdminPanelProvider.php
use Emmanpbarrameda\FilamentScaffold2\FilamentScaffoldPlugin;

->plugins([
    FilamentScaffoldPlugin::make(),
])
```

Open **System > Scaffold2 Manager** in your panel. It is on only when `APP_ENV=local`: it writes files and runs migrations, so build locally and commit the files.

**Requires** PHP 8.2+, Laravel 11 / 12 / 13, Filament v4 or v5.

## More

- [Changelog](https://github.com/emmanpbarrameda/filament-scaffold2/blob/main/CHANGELOG.md)
- [Security policy](https://github.com/emmanpbarrameda/filament-scaffold2/blob/main/SECURITY.md): please report vulnerabilities [privately](https://github.com/emmanpbarrameda/filament-scaffold2/security/advisories/new)
- Issues and pull requests are welcome. Please include your Filament, Laravel and PHP versions.

## Credits

- [Emmanuel P. Barrameda](https://github.com/emmanpbarrameda): Filament v4/v5 rebuild and maintenance
- [Solution Forest](https://github.com/solutionforest) and the contributors of [solution-forest/filament-scaffold](https://github.com/solutionforest/filament-scaffold) (Filament v3): the original package this project is based on
- [All Contributors](https://github.com/emmanpbarrameda/filament-scaffold2/graphs/contributors)

## License

The MIT License (MIT). This project keeps the original copyright notice of solution-forest/filament-scaffold. See the [License File](https://github.com/emmanpbarrameda/filament-scaffold2/blob/main/LICENSE.md).
