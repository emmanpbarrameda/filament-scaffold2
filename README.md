# Filament Scaffold 2

[![Latest Version on Packagist](https://img.shields.io/packagist/v/emmanpbarrameda/filament-scaffold2.svg?style=flat-square)](https://packagist.org/packages/emmanpbarrameda/filament-scaffold2)
[![Total Downloads](https://img.shields.io/packagist/dt/emmanpbarrameda/filament-scaffold2.svg?style=flat-square)](https://packagist.org/packages/emmanpbarrameda/filament-scaffold2)

Generate a complete Filament module from one form in your panel, or from a JSON file in the terminal.

Describe a table once, and Filament Scaffold 2 creates the **migration, model, factory, seeder, Filament resource, controller, route, Shield policy and API service** for it.

Works with **Filament v4 and v5**.

![Scaffold Manager](art/scaffold-manager.png)

> [!NOTE]
> This is a rebuild of [solution-forest/filament-scaffold](https://github.com/solutionforest/filament-scaffold), which supports Filament v3 only. See [Credits](#credits).

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Using the Scaffold Manager](#using-the-scaffold-manager)
- [Terminal and AI (JSON spec)](#terminal-and-ai-json-spec)
- [Configuration](#configuration)
- [Permissions (Filament Shield)](#permissions-filament-shield)
- [Changelog, contributing, security, credits, license](#changelog)

## Features

- **Full module in one step**: migration (and `migrate`), model, factory, seeder, resource, controller, route, policy and API service.
- **Form and table from the real columns**: the resource is made with Filament's own `make:filament-resource --generate`.
- **Clean file layout**: the form and the table always get their own files (`Schemas/` and `Tables/`), also for a simple resource.
- **Relationships**: a `foreignId` column becomes `constrained()` in the migration, `belongsTo()` in the model, and a dropdown in the form.
- **Labels**: give a column your own label, and it is used in the generated form and table.
- **New or existing tables**: design the columns yourself, or load them from a table that already exists.
- **Sample Seeder Data**: type the rows yourself or let Faker make them, saved as a seeder you can run again.
- **Preview before creating**: Create Scaffold first shows every file and the exact code, then asks to confirm.
- **Terminal and AI**: make the same scaffold from a JSON file with `php artisan scaffold2:make`.
- **Safe by default**: on only in local development, never overwrites your models or policies, and checks every name before writing.
- **Optional integrations**: [Filament Shield](https://github.com/bezhanSalleh/filament-shield) and [Filament API Service](https://github.com/rupadana/filament-api-service), shown only when installed.
- **Any database** supported by Laravel: MySQL, MariaDB, SQLite, PostgreSQL.

## Requirements

- PHP 8.2+
- Laravel 11, 12 or 13
- Filament v4 or v5

## Installation

**1. Install the package**

```bash
composer require emmanpbarrameda/filament-scaffold2
```

**2. Add the plugin to your panel** (for example `app/Providers/Filament/AdminPanelProvider.php`)

```php
use Emmanpbarrameda\FilamentScaffold2\FilamentScaffoldPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugins([
            FilamentScaffoldPlugin::make(),
        ]);
}
```

**3. Done.** With `APP_ENV=local`, the page **System > Scaffold2 Manager** is now in your panel.

In any other environment (for example `production`) it is **off**. To change that, set this in the `.env` of that environment:

```env
FILAMENT_SCAFFOLD2_ENABLED=true   # turn on
FILAMENT_SCAFFOLD2_ENABLED=false  # turn off
```

> [!WARNING]
> The Scaffold Manager writes PHP files and runs migrations. Use it in local development, then commit the files. Turning it on in production is possible, but not recommended.

## Quick start

1. Open **System > Scaffold2 Manager**.
2. Type a **Table name**, for example `articles`. The model and resource names are filled in for you.
3. Add the **columns**: a name and a type for each, for example `title` (string) and `body` (text).
4. Click **Create Scaffold**. A panel shows what will be created.
5. Click **Yes, create scaffold**.

![Create Scaffold shows what will be created](art/create-preview.png)

The new resource appears in your panel right away:

![The generated resource](art/generated-resource.png)

## Using the Scaffold Manager

### Columns

Each column is one item in the **Columns** list:

| Field | Meaning |
|---|---|
| Field Name | The column name, in `snake_case` (e.g. `unit_price`) |
| Type | The column type (`string`, `text`, `integer`, `decimal`, `enum`, `foreignId`, ...) |
| Label | Optional. Your own label in the generated form and table |
| Nullable | Whether the column may be empty |
| More options | Key (`unique` / `index`), default value and database comment |

- `id`, `created_at`, `updated_at` and `deleted_at` are added for you. Don't add them yourself.
- Each item can be collapsed, and its header sums it up (`title · string · required · unique`). Use **Collapse all** when the list gets long.
- The copy icon duplicates a column.

![Table Structure with collapsed columns](art/table-structure.png)

### Relationships

Set the **Type** to `foreignId` to link this table to another one.

- The name must end with `_id`, for example `category_id`.
- **Related table**: the table it points to, for example `categories`. The table you are creating is in the list too, for a self-reference like `parent_id`.
- **On delete**: what happens to these rows when the related record is deleted:
  - `restrict` (default): the related record can't be deleted while it is still used
  - `cascade`: these rows are deleted too
  - `set null`: the column becomes empty (needs **Nullable**)

The model gets a `belongsTo()` method, and the generated form gets a dropdown instead of a number field.

![A foreignId column](art/column-relationship.png)

The `belongsTo()` is only added when the related model exists in `app/Models` (for example `Category` for `categories`). If it doesn't exist yet, the final message tells you which relationship to add later. The other side (`hasMany()`) is not added for you.

### Labels

The **Label** placeholder shows the label Filament would use anyway (`full_name` → "Full name"). Type your own to change it, for example "Buong Pangalan". It is added as `->label()` in the generated form and table.

### Existing tables

Pick a table in **Choose table** to load its columns, including its foreign keys. "Create Migration" is then turned off, and the timestamps and soft delete options follow the table.

![Choose an existing table](art/choose-existing-table.png)

### Sample Seeder Data

The **Sample Seeder Data** section writes a seeder (`database/seeders/ArticleSeeder.php`), so the new table is not empty when you open the page. Pick one:

| Option | What it writes |
|---|---|
| **None** | No seeder (default) |
| **Fake data** | A factory with a Faker value for every column, and a seeder that makes the number of rows you set |
| **Rows** | A seeder with the exact rows you typed (your own data) |

#### Fake data

1. Pick **Fake data** and set **Number of fake rows** (1 to 1000).

   ![Fake data](art/sample-data-fake.png)

2. Create the scaffold. You get `database/factories/ArticleFactory.php` and `database/seeders/ArticleSeeder.php`.

Faker picks a value from the column name first (`email`, `first_name`, `phone`, `address`, `city`, `title`, `slug`...), then from the type. A `foreignId` gets the id of a random record of the related table, so add rows there first.

```php
// database/factories/ArticleFactory.php
return [
    'title' => fake()->unique()->sentence(3),
    'body' => fake()->paragraph(),
    'category_id' => \App\Models\Category::query()->inRandomOrder()->value('id'),
    'status' => fake()->randomElement(['draft', 'published']),
];

// database/seeders/ArticleSeeder.php
Article::factory()->count(20)->create();
```

#### Rows (your own data)

Use this for real starting data, like a list of categories, statuses or countries.

1. Add your columns in **Table Structure** first. The rows table takes its columns from there.
2. Pick **Rows**, then click **Add row** and type the values. Each column gets an input that fits its type: a dropdown for `enum` and `foreignId` (with the related table's records), a date picker for dates, a checkbox for `boolean`.
3. Optional: **Fill with fake data** adds rows made by Faker. You can still edit or delete them before creating.
4. Create the scaffold.

![Rows: your own sample data](art/sample-data-rows.png)

![Fill with fake data](art/sample-data-fill-fake.png)

Required columns (not nullable and without a default) must be filled. Empty cells are left out, so the database default (or `NULL`) is used.

The seeder holds the rows exactly as you typed them:

```php
// database/seeders/ContactSeeder.php
$rows = [
    ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com', 'company_id' => 1],
    ['first_name' => 'John', 'last_name' => 'Smith', 'company_id' => 2],
];

Contact::unguarded(function () use ($rows) {
    foreach ($rows as $row) {
        $match = array_filter(array_intersect_key($row, array_flip(['email'])), fn ($value) => $value !== null);

        $match === [] ? Contact::query()->firstOrCreate($row) : Contact::query()->updateOrCreate($match, $row);
    }
});
```

So running a **Rows** seeder again does not add duplicates: rows are matched by their `unique` columns (or by all their values) and updated. A **Fake data** seeder adds new rows each time.

The same rows in a JSON spec:

```json
"seed": [
  { "first_name": "Jane", "last_name": "Doe", "email": "jane@example.com", "company_id": 1 },
  { "first_name": "John", "last_name": "Smith", "company_id": 2 }
]
```

#### Running the seeder

Check **Run the seeder after creating** to add the rows right away (it needs the table, so keep **Create migration** and **Run migrate** on, or use an existing table). Otherwise run it later:

```bash
php artisan db:seed --class=ArticleSeeder
```

To run it with `php artisan db:seed`, add it to `database/seeders/DatabaseSeeder.php`:

```php
$this->call(ArticleSeeder::class);
```

> [!NOTE]
> Faker (`fakerphp/faker`) is a dev dependency of Laravel. It is installed in development, which is where this package runs.

### Preview (before creating)

**Create Scaffold** first opens a panel that shows what it will do. Nothing is written until you click **Yes, create scaffold**; **Cancel** only closes the panel. It shows:

- every step: create, skip (already exists), overwrite, or run a command
- the migration, model, factory, seeder and route code, exactly as they will be written
- any error in the form (then the Yes button is hidden)

Empty required fields are marked on the form first, and the panel stays closed.

The Filament resource itself is made by Filament, so the preview lists its files but can't show their code.

![Preview with the migration code](art/create-preview-code.png)

### What Create Scaffold does

The steps run in this order:

1. Write the migration, then run `migrate`
2. Write the model
3. Write the factory, and the seeder (then run it if checked)
4. Make the Filament resource (`--generate`), then add your labels
5. Make the controller and the route
6. Clear the caches, so the new resource shows up right away
7. Make the Shield policy and permissions (given to `super_admin`)
8. Make the API service

Each step runs only when it is checked in **Generation Options**.

- An existing **model**, **policy**, **factory** or **seeder** is never overwritten.
- If the **table** already exists, no migration is written.
- An existing **resource** is replaced. The panel marks it as "Overwrite" first.

When it is done, a notification sums up what was created:

![Scaffold created](art/created.png)

### What gets created

For a table `articles`:

```
app/
├── Models/Article.php
├── Policies/ArticlePolicy.php                 (with Filament Shield)
├── Http/Controllers/ArticleController.php     (if checked)
└── Filament/Resources/Articles/
    ├── ArticleResource.php                    connects the files below
    ├── Schemas/ArticleForm.php                form fields
    ├── Tables/ArticlesTable.php               columns, filters, actions
    └── Pages/ManageArticles.php               one page with modals (Simple Resource)
                                               or List / Create / Edit pages
database/
├── migrations/xxxx_xx_xx_xxxxxx_create_articles_table.php
├── factories/ArticleFactory.php               (if checked, or with Fake data)
└── seeders/ArticleSeeder.php                  (with Sample Seeder Data)
```

> [!NOTE]
> Filament picks each form field and table column from the database column type. Review the generated files and adjust them as needed.

![The generated form](art/generated-form.png)

## Terminal and AI (JSON spec)

You can make the same scaffold from a JSON file. This is handy for repeating a scaffold, keeping it in Git, or letting an AI write it.

### 1. Write a spec

```json
{
  "table": "articles",
  "columns": [
    { "name": "title", "type": "string", "label": "Title", "nullable": false, "key": "unique" },
    { "name": "body", "type": "text" },
    { "name": "category_id", "type": "foreignId", "related_table": "categories", "on_delete": "cascade", "nullable": false },
    { "name": "status", "type": "enum", "values": ["draft", "published"], "default": "draft", "nullable": false }
  ],
  "seed": { "count": 20 },
  "generate": { "run_seeder": true }
}
```

Anything you leave out gets the same default as the form. Run `php artisan scaffold2:example` to see every key and its allowed values.

`"seed": { "count": 20 }` makes 20 fake rows. To seed your own rows instead (a manual seeder), give `seed` a list. Each row uses the column names as keys:

```json
{
  "table": "tags",
  "columns": [
    { "name": "name", "type": "string", "nullable": false, "key": "unique" },
    { "name": "color", "type": "string" },
    { "name": "is_active", "type": "boolean", "default": "1", "nullable": false }
  ],
  "seed": [
    { "name": "News", "color": "#2563eb" },
    { "name": "Tutorial", "is_active": true },
    { "name": "Archive", "is_active": false }
  ],
  "generate": { "run_seeder": true }
}
```

- Fill every column that is not nullable and has no default (here only `name`). Leave out the rest, or use `null`.
- Values are single values only: text, numbers, `true` / `false` or `null`. A `foreignId` takes the id of an existing record.
- Running the seeder again does not add duplicates: rows are matched by their `unique` columns (here `name`) and updated.
- **Load JSON** shows these rows in the **Rows** table, so you can check or edit them on the page.

### 2. Check it, then create it

```bash
php artisan scaffold2:make scaffolds/articles.json --dry-run   # show the plan and the code; nothing is written
php artisan scaffold2:make scaffolds/articles.json             # create it (asks to confirm)
```

![scaffold2:make --dry-run](art/terminal-dry-run.png)

![scaffold2:make](art/terminal-make.png)

### Commands

| Command | What it does |
|---|---|
| `scaffold2:make <file>` | Creates the scaffold from a spec file (`-` reads it from standard input) |
| `scaffold2:make <file> --dry-run` | Shows the plan and the code without writing anything |
| `scaffold2:make <file> --force` | Allows replacing an existing Filament resource |
| `scaffold2:make <file> --panel=admin` | Uses this panel (default: the default panel) |
| `scaffold2:make <file> -n` | Answers "yes" to the confirmation |
| `scaffold2:example` | Prints every key, its allowed values, and an example |
| `scaffold2:example --output=scaffolds/x.json` | Writes the example to a file |
| `scaffold2:example --from-table=products` | Writes the spec of an existing table |

- Leave `columns` out to use the columns of an existing table.
- The commands follow the same on/off switch as the page.
- On Windows PowerShell, pass the file path instead of piping it (`Get-Content x.json | ...` can change non-English letters).

![scaffold2:example](art/terminal-example.png)

### Spec reference

| Key | Required | Meaning |
|---|---|---|
| `table` | yes | Table name, plural `snake_case` (e.g. `product_categories`) |
| `model` | no | Model name. Default: the singular of the table (`ProductCategory`) |
| `columns` | for a new table | List of columns (see below) |
| `timestamps` | no | `created_at` / `updated_at`. Default `true` |
| `soft_deletes` | no | `deleted_at` + `SoftDeletes` on the model. Default `true` |
| `seed` | no | Sample data: `{"count": 20}` for 20 fake rows, or a list of rows `[{"title": "Hello", "status": "draft"}]` (keys are column names). Leave it out for none |
| `generate` | no | What to create: `migration`, `run_migrate`, `model`, `factory`, `resource`, `simple_resource`, `controller`, `route`, `policy`, `api`, `run_seeder` (default `false`) |

Each column:

| Key | Meaning |
|---|---|
| `name` | Required. Column name, `snake_case` |
| `type` | Default `string`. Any type from the form's Type list |
| `label` | Your own label in the form and table |
| `nullable` | `true` / `false`. Default `true` |
| `key` | `unique` or `index` |
| `default` | Default value |
| `comment` | Database comment |
| `values` | `enum` only: `["draft", "published"]` |
| `related_table` | `foreignId` only: the related table |
| `on_delete` | `foreignId` only: `restrict` (default), `cascade` or `set null` |

### Using it with an AI

Copy the prompt from **Load JSON → Prompt for an AI** (or give the AI the output of `php artisan scaffold2:example`) and describe your table. For example:

> Using this format, write a scaffold2 spec for an `employees` table: first and last name (required), birthdate, phone, email (unique), and a `department_id` that belongs to `departments` (set null on delete). Add 5 sample rows. Only output the JSON.

Save the answer as a `.json` file, run it with `--dry-run`, and create it when the plan looks right.

### JSON on the page

The Scaffold Manager uses the same format:

- **Copy as JSON** shows the current form as a spec, with Copy and Download buttons.

  ![Copy as JSON](art/copy-as-json.png)

- **Load JSON** fills the form from a spec, so you can check it before creating. Its **Prompt for an AI** box (closed at first) has a ready prompt with the whole format: copy it, describe your table, send it to an AI, and paste the answer back.

  ![Load JSON with the prompt for an AI](art/load-json-ai-prompt.png)

  ![Load JSON with a pasted spec](art/load-json-pasted.png)

Create Scaffold, Copy as JSON and Load JSON open as a panel on the right side. Long field explanations are in the **?** icon next to the label.

## Configuration

Publishing the config file is optional:

```bash
php artisan vendor:publish --tag="filament-scaffold2-config"
```

```php
return [
    'enabled' => env('FILAMENT_SCAFFOLD2_ENABLED', env('APP_ENV', 'production') === 'local'),

    'policy' => 'App\\Policies\\ScaffoldPolicy',

    'navigation' => [
        'group' => 'System',
        'icon' => 'heroicon-o-cube-transparent',
        'sort' => 99,
        'label' => 'Scaffold2 Manager',
    ],
];
```

| Key | Meaning |
|---|---|
| `enabled` | On when `APP_ENV=local`, off everywhere else. When off, the page is hidden and the commands refuse to run |
| `policy` | The policy for the Scaffold Manager page (see below). Set to `null` to skip it |
| `navigation` | Where the page appears in the sidebar |

## Permissions (Filament Shield)

If you use [Filament Shield](https://github.com/bezhanSalleh/filament-shield), generate the policy for the Scaffold Manager page:

```bash
php artisan shield:generate --resource=ScaffoldResource --panel=admin --option=policies_and_permissions
```

The package registers `App\Policies\ScaffoldPolicy` for you, so the Scaffold permissions in **Roles** decide who can open the page. Without a policy, every user of the panel can open it.

## Changelog

See the [CHANGELOG](CHANGELOG.md) for what has changed in each version.

## Contributing

Issues and pull requests are welcome on [GitHub](https://github.com/emmanpbarrameda/filament-scaffold2). Please include your Filament, Laravel and PHP versions.

## Security Vulnerabilities

The Scaffold Manager turns form input into PHP files, so it is off outside local development by default. If you find a security issue, please [open a private security advisory](../../security/advisories/new) instead of a public issue.

## Credits

- [Emmanuel P. Barrameda](https://github.com/emmanpbarrameda): Filament v4/v5 rebuild and maintenance
- [Solution Forest](https://github.com/solutionforest) and the contributors of [solution-forest/filament-scaffold](https://github.com/solutionforest/filament-scaffold): the original package this project is based on
- [All Contributors](../../contributors)

## License

The MIT License (MIT). This project keeps the original copyright notice of solution-forest/filament-scaffold. See the [License File](LICENSE.md) for more information.
