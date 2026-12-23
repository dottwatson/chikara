# Define resources and record scope

A screen gives a resource its identity, routes, and permissions; a definition describes its data. Use this page after [scaffolding your first screen](quickstart.md#scaffold-articles) to see which files to edit and how data reaches each operation.

## Scaffold or extend a resource

```sh
php artisan chikara:entity create
```

The table must exist first. Create lists only the tables of the current connection database, then writes missing files and updates the entity directory and top menu. Review warnings for schema columns it cannot map. See [command arguments](commands.md#chikaraentity).

| File or class | Responsibility |
| --- | --- |
| `app/Models/{Class}.php` | Eloquent table, fillable attributes, casts, relations, and `SoftDeletes` when needed |
| `app/Entities/{Class}Entity.php` | Slug, model, labels, `can*` checks, definition and alternative list engine |
| `app/Entities/{Class}/Definition.php` | Blueprint, relation label column, record scope, attachment declarations |
| `app/Entities/{Class}/{Index,Create,Edit,Show,Delete}.php` | Operation settings. The class name and namespace link it to the definition. |
| `app/Http/Controllers/Entities/{Class}/` | Authorization, view assembly, persistence calls, redirects |
| `resources/views/{slug}/` | Screen pages and heading actions |
| `bootstrap/chikara-entities.php` | Registered slugs, classes, and active operations |
| `config/menu/*.php` | Visible navigation, independent of route authorization |

Model, screen, and definition are generated unconditionally. List generates `Index`, its controller, and `index.blade.php`. Create and Edit each generate the corresponding controller and view; Show also needs the Create class for its default scheme, and Inline also needs the Edit class. Show generates its own operation, controller, and view. Delete generates its operation and controller.

### Configure the screen

```php
<?php

namespace App\Entities;

use App\Models\Article;
use Chikara\Http\Entities\EntityScreen;

class ArticleEntity extends EntityScreen
{
    public static function slug(): string
    {
        return 'articles';
    }

    public static function model(): string
    {
        return Article::class;
    }

    public static function definition(): ?string
    {
        return Article\Definition::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public function singular(): string
    {
        return 'Article';
    }

    public function plural(): string
    {
        return 'Articles';
    }
}
```

| Method | Contract |
| --- | --- |
| `slug(): string` | URL segment and middle of the `chikara.{slug}.{action}` route name |
| `model(): string` | Eloquent class-string, matching `Definition::$model` |
| `definition(): ?string` | Definition class-string; `null` when the screen only uses a hand-written list engine |
| `listing(): ?string` | `null` uses the definition's Index; an engine class replaces it for `rows()` and `inlineRecord()` |
| `singular(): string`, `plural(): string` | Form, detail, and list titles |
| `permissionName($operation)`, `can*` | Ability naming and operation checks; see [Permissions](permissions.md) |

The registry allows only one definition class per Eloquent model. If several screens share that definition, definition-based slug and gate lookup uses the first matching screen in the directory. Do not expect those screens to resolve independently through definition-backed forms and embeds. For one read-only catalogue, enable List and Show only; its generated menu has `Elenco` and no `Aggiungi`.

### Register and discover screens

```sh
php artisan chikara:refresh
php artisan chikara:doctor
```

Run these after writing or moving classes by hand. Refresh scans `chikara.screens` and infers operations from matching operation classes and controllers. Create is inferred from its controller; Edit, Inline, and archive also check for the controller methods `edit()`, `inline()`, and `softDelete()`. Runtime registration reads the directory only; it does not scan paths or read handwritten route blocks. Without the directory, no entity routes are registered. Direct screen lookup, `chikara:doctor`, and `chikara:permissions` require the file to exist. Create or refresh writes it.

> **Note:** After a manual registration, add a menu item yourself or use `chikara:entity edit` once the directory entry exists. See [generated menu blocks](navigation.md#generated-and-programmatic-menus).

### Assemble screen pages

Each generated controller extends `Chikara\Http\Controllers\EntityController` and identifies the screen:

```php
protected function entity(): string
{
    return ArticleEntity::class;
}
```

| Page | Body | Heading |
| --- | --- | --- |
| Index | `$listing` from `Listing::of(...)->adapter($this->tableAdapter())->forScreen($this->listingContext())` | `$this->indexHeading()` |
| Create | `$form` from `Form::create(...)->forScreen()` | `$this->createHeading($form)` |
| Edit | `$form` from `Form::update(...)->forScreen()` | `$this->editHeading($form)` |
| Show | `$show` from `Form::show(...)->forScreen()` | `$this->showHeading($id)` |

The page prints its body and `$actions`; a controller can modify the group after building it. Create and Edit save with `persist()`, and Delete calls `remove()` or `archive()`. The package does not rewrite existing generated views. For registered paths, see [resource routes](reference.md#resource-routes).

## Describe the data

### Definition and blueprint

Use the definition's `scheme()` to declare attributes used by list, forms, and detail.

```php
use App\Models\Article;
use App\Models\Category;
use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;

class Definition extends EntityDefinition
{
    public static ?string $model = Article::class;
    public static ?string $label = 'title';

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;

        $scheme->id();
        $scheme->string('title', 180)->label('Title')->validate('min:3');
        $scheme->string('slug', 180)->label('Slug')->unique();
        $scheme->foreignId('category_id')->label('Category')->belongsTo('category', Category::class);
        $scheme->boolean('published')->label('Published')->default(false);
        $scheme->date('published_on')->label('Date')->nullable();
        $scheme->decimal('price', 10, 2)->label('Price')->nullable();
        $scheme->json('tags')->label('Tags')->nullable();
        $scheme->timestamps();

        return $scheme;
    }
}
```

| Method | Default or return behavior | Limits |
| --- | --- | --- |
| `id($column = 'id')` | Key attribute | Off the form, not manageable |
| `string($column, $length = null)` | String attribute; length defaults to 255 | Length must be ≥ 1 |
| `integer($column, $autoIncrement = false, $unsigned = false)` | Integer attribute | |
| `foreignId($column)` | Integer relation key | Single id only |
| `decimal($column, $total = 8, $places = 2)` | Decimal attribute | Total ≥ 1; places from 0 to total |
| `boolean($column)`, `date($column)`, `dateTime($column, $precision = null)` | Attributes of the corresponding type | |
| `json($column)` | JSON attribute | Not listable by default |
| `timestamps($precision = null)` | `created_at` and `updated_at` | Off the form, not manageable |
| `softDeletes($column = 'deleted_at', $precision = null)` | Nullable deletion timestamp | Off the list and form, not manageable |
| `has($column)`, `attribute($column)`, `all()` | Boolean presence, named attribute, ordered map | `attribute()` errors on an unknown name |

Column names are required where there is no default. An empty or repeated name throws. Attribute declarations can be chained.

### Attribute controls

| Method | Default or argument | Effect |
| --- | --- | --- |
| `nullable($value = true)`, `default($value)` | Boolean or explicit default value | Accept null; provide a default that lets the create field stay empty |
| `unsigned($value = true)`, `index($name = null)`, `comment($text)` | Schema metadata; `index(false)` clears it | Describe the attribute |
| `unique($name = null)` | `false` clears it | Adds validation; update ignores the loaded record |
| `listable($on = true)`, `form($on = true)`, `manageable($on = true)` | Flags; see defaults below | Candidate for list, candidate for form, and included in validation/save, respectively |
| `api($on = true)` | Stored flag | The package list, form, and show flows do not read it |
| `label($text)`, `resolvedLabel()` | Label must be non-empty | Label for list, form, filters, and validation; resolved label falls back to column name |
| `field($type = null)` | No argument materializes the default control | Selects a [form control](forms.md#controls-and-settings) |
| `validate(...$rules)` | Additional Laravel rules, with nested arrays accepted one level deep | Does not replace type rules |
| `belongsTo($relation, $relatedModel)` | Relation method and model class | Only for `foreignId` or `json` |

| Attribute | Listable | On form | Manageable |
| --- | --- | --- | --- |
| `id()` | Yes | No | No |
| Ordinary types | Yes | Yes | Yes |
| `json()` | No | Yes | Yes |
| `timestamps()` | Yes | No | No |
| `softDeletes()` | No | No | No |

For a visible but read-only SKU, use `->form(true)->manageable(false)`. Disabling the control in the UI is separate from making the value unmanageable. Any attribute saved by mass assignment must be in `$fillable`.

### Connect relations

```php
$scheme->foreignId('category_id')->label('Category')->belongsTo('category', Category::class);
```

The model must expose the named relation. Validation adds `exists`, excluding soft-deleted related records. Lookup queries use the related definition's scope. Labels come from the form's `setting('label', ...)` or the registered related definition's `$label`. If neither is available, a relation control that needs a label throws. Registration requires a screen that exposes the definition.

For multiple values, declare a `json` attribute with `belongsTo()` and set `multiple` on the form field. `multiple` on a `foreignId` throws. See [relation search](forms.md#relation-search).

### Restrict record visibility

```php
public function scopeRecords(Builder $query): void
{
    $query->where('account_id', auth()->user()->account_id);
}
```

With `Illuminate\Database\Eloquent\Builder` imported, this example limits list, edit, detail, delete, inline, embeds, and related lookups to matching records. A record outside the scope returns 404, as does a soft-deleted record in the standard lookup. For list-only restrictions, use `Index::query()`.

### Linked operations

`getIndexDefinition()`, `getCreateDefinition()`, `getEditDefinition()`, `getShowDefinition()`, and `getDeleteDefinition()` return operation instances in the definition's namespace, extending `EntityIndex`, `EntityCreate`, `EntityEdit`, `EntityShow`, and `EntityDelete` respectively. A missing or wrongly typed class raises an error. For other lookups, see the [API reference](reference.md#screens-definitions-and-context).
