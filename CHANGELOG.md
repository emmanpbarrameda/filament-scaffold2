# Changelog

All notable changes to `emmanpbarrameda/filament-scaffold2` will be documented in this file.

## 1.3.0 - 2026-12-29

### Added
* **`php artisan scaffold2:make <spec.json>`**: makes the same scaffold as the page from a JSON spec (also `-` for standard input). `--dry-run` prints the plan and the migration/model/route code without writing anything; `--panel=` picks the panel; an existing Filament resource is only overwritten with `--force`. Results and warnings are printed instead of shown as notifications. Uses the same validation, pipeline and `enabled` switch as the page.
* **`php artisan scaffold2:example`**: prints the spec format (every key, its allowed values and defaults) with an example, for you or an AI. `--json` prints only the JSON, `--output=` writes it to a file (UTF-8), `--from-table=` builds the spec of an existing table.
* **Copy as JSON** and **Load JSON** buttons on the page, using the same format. Copy has Copy and Download buttons; Load fills the whole form (nothing is created until Create Scaffold). Load JSON has a collapsed **Prompt for an AI** with a ready prompt (format, rules, example) and a Copy button.
* **Sample Seeder Data** section: **Fake data** (a factory with a Faker value per column, picked from the column name then its type, and a seeder that makes N rows) or **Rows** (a table with one input per column; **Fill with fake data** adds editable rows). Writes `database/seeders/<Model>Seeder.php`; **Run the seeder after creating** runs it right away. A Rows seeder can run again without duplicates (`updateOrCreate` on unique columns). Rows are validated (required columns, enum values, numbers, dates, existing related ids). Preview shows the factory and seeder code, and warns when a required foreign key's table is empty.
* Spec key `seed` (`{"count": 20}` or a list of rows) and `generate.run_seeder` (default `false`), used by the page JSON buttons and `scaffold2:make`.
* Spec files saved as UTF-16 (PowerShell `>`) or with a UTF-8 BOM are read correctly.

### Changed
* Copy as JSON and Load JSON open as slide-overs.
* **Create Scaffold shows the preview first**: a slide-over with every step and the code, and **Yes, create scaffold** / **Cancel** under it. The separate Preview button is gone. Empty required fields are marked on the form before the panel opens; if the preview finds an error, the Yes button is hidden. `Ctrl+S` still opens it.
* Long helper texts (Choose table, Model, Resource, sample data fields) moved into a **?** tooltip next to the label.
* README: a screenshot for every feature (in `art/`). `art/` is left out of Composer installs (`.gitattributes`).
* **Table Structure**: each column is a collapsible item with a one-line summary (`title · string · required · unique · label "Title"`), Collapse all / Expand all, and a duplicate button. Field name, type, label and nullable are on the first row; key, default value and comment are under **More options** (open when one of them has a value). The repeater is labelled "Columns" and its button "Add column". Form state keys are unchanged.
* **Simple Resource** now passes `--not-embedded` to `make:filament-resource`, so the form and the table are written to their own `Schemas/` and `Tables/` files instead of inside the Resource (the same layout as a full resource; the Resource only connects them). Labels are applied in those files.
* Code comments follow one style: a file header with the path, `? detector:` search tags only where files connect, `! MARK:` sections, and steps only where the order matters.

### Fixed
* "Create Factory" now writes a factory with a value for every column, instead of an empty `definition()`.
* Turning off timestamps now adds `public $timestamps = false;` to the model, so saving a record no longer fails on a missing `updated_at`.
* Generated migrations, models, factories and seeders always end with a newline.
* Duplicate column names are now rejected (form and server) instead of failing later inside `migrate`.
* "Choose Table" now sets the timestamps and soft delete options from the table's columns. Before, soft delete stayed on for tables without `deleted_at`, so the model got `SoftDeletes` and its queries failed.

## 1.2.0 - 2026-11-30

### Added
* **Preview (dry run)**: a **Preview** button next to Create Scaffold opens a modal listing every step (create / skip / overwrite / run) and the exact migration, model and route code, using the same validation and writers as the real run. Nothing is written and no command runs.
* **Relationships**: new `foreignId` column type with **Related table** and **On delete** (`restrict` default, `cascade`, `set null`). It writes `foreignId()->constrained('...')->...OnDelete()` in the migration and a `belongsTo()` in the model, so `make:filament-resource --generate` builds a relationship `Select` and a `relation.title` table column.
* Self-references (`parent_id` → the table being created) are supported.
* "Choose Table" turns existing single-column foreign keys into `foreignId` rows.
* Labels also apply to the relationship table column (`category.name`).

### Notes
* A `belongsTo()` is only written when the related model exists in `app/Models`; the notification lists any that were skipped, and the relationships to add by hand when the model already existed.
* foreignId columns must end with `_id`; `set null` needs Nullable.

## 1.1.0 - 2026-11-30

### Added
* Column **Label**: the repeater's "Translation" field (it was never used, here or in the original package) is now **Label**. When filled, it is added as `->label('...')` to the generated form field and table column. The placeholder shows Filament's default label (`full_name` → "Full name"), and labels equal to it are not written.
* The final notification says how many labels were applied, and warns when a field couldn't be found or already had a label (existing labels are never overwritten).

### Changed
* Form state key `translation` → `label` (also in the columns loaded by "Choose Table").

## 1.0.2 - 2026-11-28

### Fixed
* Shield permissions had no effect on the Scaffold Manager page: the package's `Scaffold` model had no policy, and Laravel's auto-discovery never looks in `App\Policies` for a package model, so Filament allowed every user. The package now registers `App\Policies\ScaffoldPolicy` (configurable via `filament-scaffold2.policy`) when the class exists and the app hasn't registered its own.

### Docs
* README: generate the policy with `shield:generate --resource=ScaffoldResource`.

## 1.0.1 - 2026-11-27

### Fixed
* Fatal error on Filament v4 versions where `Resource::getNavigationLabel()` returns `string` ("Declaration of ScaffoldResource::getNavigationLabel(): Htmlable|string must be compatible"). The override now returns `string`, which is compatible with every v4 and v5 release.

### Changed
* `enabled` now defaults to ON when `APP_ENV=local` and OFF in every other environment. `FILAMENT_SCAFFOLD2_ENABLED=true|false` still overrides it anywhere. If you published the config before 1.0.1, update its `enabled` line to get the new default.
* README: install as a regular dependency with `FilamentScaffoldPlugin::make()`.

## 1.0.0 - 2026-11-25

First release as `emmanpbarrameda/filament-scaffold2`, rebuilt from solution-forest/filament-scaffold for Filament v4/v5.

### Renamed
* Package `solution-forest/filament-scaffold` → `emmanpbarrameda/filament-scaffold2`.
* Namespace `Solutionforest\FilamentScaffold` → `Emmanpbarrameda\FilamentScaffold2`.
* Config file, config key, plugin ID and publish tag → `filament-scaffold2` / `filament-scaffold2-config`.
* Environment variable → `FILAMENT_SCAFFOLD2_ENABLED`.

### Changed
* Requires Filament v4 or v5 (uses the v4+ Schemas API), PHP 8.2+, Laravel 11+.
* Disabled by default: set `FILAMENT_SCAFFOLD2_ENABLED=true` in your local `.env` only.
* Navigation group, icon, sort and label come from `config/filament-scaffold2.php`.
* Migrations are written in full by the package instead of regex-patching the `make:migration` stub.
* Generation order: migration (+ migrate) and model are created before `make:filament-resource --generate`, so the generated form and table read the real columns.
* Resources use Filament's own v4/v5 layout (Resource + Schemas/ + Tables/ + Pages/); the old regex overwrite of `form()`/`table()` was removed.
* Table/column introspection uses Laravel's `Schema` builder (works on MySQL, MariaDB, SQLite, PostgreSQL) instead of `SHOW TABLES` / `SHOW COLUMNS`.
* Cache clearing runs `optimize:clear` and `filament:clear-cached-components` in-process (no `proc_open`, no `config:cache`/`route:cache`).
* The scaffold page no longer runs inside the panel's database transaction.
* Database notifications go to the current user and are skipped when the app has no notifications table.

### Internal
* `ScaffoldResource` (~1000 lines) split into focused classes, with no behavior change: `Schemas\ScaffoldForm`, `Actions\GenerateScaffold`, `Generators\{MigrationWriter, ModelWriter, RouteWriter}`, `Database\TableInspector`, `Integrations\{ShieldPolicyGenerator, ApiServiceGenerator}`, `Support\{ScaffoldRules, ScaffoldValidator, Naming, PhpExport, ScaffoldNotifier}`.
* The static helpers that used to live on `ScaffoldResource` (`generateFiles()`, `buildMigration()`, `getTableColumns()`, `validateData()`, ...) now live only on those classes; `ScaffoldResource` keeps navigation, access, form and pages.

### Added
* Enum columns: comma-separated values field; enum values are read back from existing MySQL tables.
* Server-side validation of table, model and column names, column types and index keys before any file is written.

### Fixed
* Generated policies used Shield 3 permission names (`view_any::model`), so Shield 4 denied access and new resources were hidden. Policies and permissions are now created by `shield:generate`, follow `config/filament-shield.php`, and are given to `super_admin`. Existing policies are kept.
* `key = NULL` produced `->()` (invalid PHP) and empty default/comment produced `->default('')` / `->comment('')`.
* Values in default/comment are escaped with `var_export()`, so quotes can't break or inject into generated PHP.
* Model class name extraction on Linux/macOS (`basename()` doesn't split backslashes there).
* Factory and controller were named after the table (`productsFactory`) instead of the model (`ProductFactory`).
* `routes\web.php` path only worked on Windows; routes now use the controller FQCN, kebab-case URIs and are not duplicated.
* "Create Route" without "Create Controller" produced a broken route; the option is now only shown with the controller.
* `HasPanelShield` (a User-model trait) is no longer added to every generated model.
* API service lookup finds resources in the nested v4/v5 folders.
* New resources didn't appear in the sidebar or the Shield Roles page when the panel components were cached (`php artisan optimize` / `filament:cache-components`). Filament only hooks `filament:optimize-clear` into `optimize:clear` in the console, so the scaffold page (a web request) now clears the panel component cache explicitly (`filament:clear-cached-components`).
* Existing models/policies are not overwritten; existing tables skip the migration with a warning.
* Removed dependencies on application classes (`App\Traits\HasNavigationConfig`, `App\Filament\Resources\VariableStorerResource`).
* Removed `composer.json` aliases to classes that don't exist.

---

# Original history (solution-forest/filament-scaffold)

## 0.0.8 - 2025-01-14

### What's Changed

* Model form should singular by @hazbu in https://github.com/solutionforest/filament-scaffold/pull/5

### New Contributors

* @hazbu made their first contribution in https://github.com/solutionforest/filament-scaffold/pull/5

**Full Changelog**: https://github.com/solutionforest/filament-scaffold/compare/0.0.7...0.0.8

## 0.0.7 - 2024-08-13

### What's Changed

* Update README.md by @pranab-acharya in https://github.com/solutionforest/filament-scaffold/pull/3
* Fix undefined array key by @joy2fun in https://github.com/solutionforest/filament-scaffold/pull/4
* Fix windows or linux basename path issue

### New Contributors

* @pranab-acharya made their first contribution in https://github.com/solutionforest/filament-scaffold/pull/3
* @joy2fun made their first contribution in https://github.com/solutionforest/filament-scaffold/pull/4

**Full Changelog**: https://github.com/solutionforest/filament-scaffold/compare/0.0.6...0.0.7

## 0.0.6 - 2024-08-02

### What's Changed

* Improvements by emmanpbarrameda - 080224 by @emmanpbarrameda in https://github.com/solutionforest/filament-scaffold/pull/2

### New Contributors

* @emmanpbarrameda made their first contribution in https://github.com/solutionforest/filament-scaffold/pull/2

**Full Changelog**: https://github.com/solutionforest/filament-scaffold/compare/0.0.5...0.0.6

## 0.0.5 - 2024-07-26

**Full Changelog**: https://github.com/solutionforest/filament-scaffold/compare/0.0.4...0.0.5

## 0.0.4 - 2024-07-25

**Full Changelog**: https://github.com/solutionforest/filament-scaffold/compare/0.0.3...0.0.4

## 0.0.3 - 2024-07-25

**Full Changelog**: https://github.com/solutionforest/filament-scaffold/compare/0.0.2...0.0.3

## 0.0.1 - 2024-07-24

### What's Changed

* Bump dependabot/fetch-metadata from 1.6.0 to 2.2.0 by @dependabot in https://github.com/solutionforest/filament-scaffold/pull/1

### New Contributors

* @dependabot made their first contribution in https://github.com/solutionforest/filament-scaffold/pull/1

**Full Changelog**: https://github.com/solutionforest/filament-scaffold/commits/0.0.1

## 1.0.0 - 202X-XX-XX

- initial release
