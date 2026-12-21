# Entities and screens

An **entity** is a resource managed by the panel. A **screen** (`Screen`) is the identity of that resource: slug, model, labels, permissions.

Each piece of information has one owner.

| Piece | File | Owns |
| --- | --- | --- |
| Screen | `app/Entities/{Class}Entity.php` | slug, model, labels, `can*`, which definition or engine to use |
| Definition | `app/Entities/{Class}/Definition.php` | attributes, relation label, `scopeRecords()`, attachments |
| Operations | `app/Entities/{Class}/{Index,Create,Edit,Show,Delete}.php` | list shape, form, detail, delete |
| Controller | `app/Http/Controllers/Entities/{Class}/` | HTTP authorization, view, redirect |
| Pages | `resources/views/{slug}/index.blade.php`, `create`, `edit`, `show` | Screen page chrome: title, `$actions`, `{!! $listing !!}` / `{!! $form !!}` / `{!! $show !!}` |
| Directory | `bootstrap/chikara-entities.php` | slug, classes, active operations |
| Menu | `config/menu/*.php` | visible items |
| Model | `app/Models/{Class}.php` | table, `$fillable`, casts, relations |

Titles and slug live **only** on the screen. Columns and rules live **only** in the definition and the operations. Operation permissions live **only** on the screen.

## Create an entity

The table must already exist.

```sh
php artisan chikara:entity create
```

The command asks, in order:

1. **Table** — table name or number.
2. **Entity name** — name that becomes a PHP class, for example `Article`.
3. **Slug** — URL segment. Shape: a lowercase letter, then letters or digits, words separated by a single hyphen (`field-samples`). Reserved: `login`, `password`, `account`.
4. **Include the list?** — whether to generate the list.
5. Operations: Show, Create, Edit, Inline edit, Delete.

It then writes missing files, updates the directory, and inserts a block in `config/menu/top.php` between the markers `// @chikara:menu-begin {slug}` and `// @chikara:menu-end {slug}`. The generated children are labelled `Elenco` (list) and `Aggiungi` (create). Rename those labels in the menu file if you want other text.

It does not rewrite files that already exist. It does not write route blocks into `routes/chikara.php`.

If you choose Show, Create, Edit, Inline edit, or Delete **without** the list, the command turns the list on and warns: those operations return to the index.

Columns the scaffolder cannot map are skipped with a warning. Review the generated definition after create.

Other uses:

```sh
php artisan chikara:entity list
php artisan chikara:entity edit articles
php artisan chikara:entity remove articles
```

`edit` asks only whether to keep the list and which operations remain. `remove` deletes generated files, the directory entry, and the menu block, after confirmation. In a non-interactive terminal, `remove` stops without deleting. `remove` does not drop the database table. It lists permission names and related tests that you may want to clean by hand.

## Generated files

| Always | Path |
| --- | --- |
| Model | `app/Models/{Class}.php` |
| Screen | `app/Entities/{Class}Entity.php` |
| Definition | `app/Entities/{Class}/Definition.php` |

| If the operation is on | Path |
| --- | --- |
| List | `app/Entities/{Class}/Index.php`, `{Class}IndexController`, and `resources/views/{slug}/index.blade.php` |
| Create **or** Show | `app/Entities/{Class}/Create.php` |
| Create | `{Class}CreateController` and `resources/views/{slug}/create.blade.php` |
| Edit **or** inline | `app/Entities/{Class}/Edit.php` |
| Edit | `{Class}EditController` and `resources/views/{slug}/edit.blade.php` |
| Show | `app/Entities/{Class}/Show.php`, `{Class}ShowController`, and `resources/views/{slug}/show.blade.php` |
| Delete | `app/Entities/{Class}/Delete.php` and `{Class}DeleteController` |

The index controller writes `index()`, builds `$listing` with `Listing::of(...)->adapter($this->tableAdapter())->forScreen($this->listingContext())` and `$actions` with `indexHeading()`, and returns the slug view. Create and edit build `$form` with `Form::create(...)->forScreen()` or `Form::update(...)->forScreen()`, and `$actions` with `createHeading($form)` or `editHeading($form)`. Show builds `$show` with `Form::show(...)->forScreen()` and `$actions` with `showHeading($id)`. Those Blade files print those variables: edit them to change one entity. After the heading call, the controller may add or remove actions on the group. `chikara:entity` does not rewrite a view that already exists. `remove` deletes the four operation views and leaves other files in that folder.

Operation classes live in the **same namespace** as the definition. `Definition` resolves `Index`, `Create`, `Edit`, `Show`, and `Delete` by name.

The generated `Show::scheme()` returns the create scheme. Edit it if the detail page must show a different set of attributes.

## Screen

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

    public static function listing(): ?string
    {
        // null: use Index of the definition.
        // A class-string that implements the list engine replaces Index on rows() and inline.
        return null;
    }

    public static function definition(): ?string
    {
        return Article\Definition::class;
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

| Method | Role |
| --- | --- |
| `slug()` | URL segment and the middle part of `chikara.{slug}.{action}` |
| `model()` | Eloquent class |
| `definition()` | `EntityDefinition` class, or `null` when the list is only a hand-written engine |
| `listing()` | Hand-written list engine for `rows()` and `inlineRecord()`, or `null` to use `Index`. The generated `index()` still prints the definition listing embed. To show that engine on the page, rewrite `index()` to assign `$listing = $this->engine()->page($this->listingContext())` |
| `singular()` / `plural()` | Titles of detail, form, and list |
| `permissionName($operation)` | Default ability name `{slug}_entity_{operation}` in snake case (`softDelete` → `soft_delete`) |
| `canList` … `canSoftDelete` | Authorization per operation. See [Permissions](12-permissions.md) |

`Screen::model()` and `Definition::$model` must match.

A definition **without** a screen is allowed for an embed. In that case the definition must override `slug()`. `chikara:embed` still requires a registered screen.

## Directory

The directory is a PHP file, one entry per slug. At runtime the panel reads **only** that file.

```sh
php artisan chikara:refresh
```

Rebuilds the directory from `Screen` classes found in the paths of `config('chikara.screens')` and from operation classes present on disk. It does not read `routes/chikara.php`. It is not hooked to `optimize`.

After you create or move classes by hand, run `chikara:refresh`. Then `chikara:doctor`.

If the directory file is missing, the read fails. `chikara:entity create` and `chikara:refresh` write it.

## Routes of a resource

For slug `articles`:

| Method and path | Name | Operation |
| --- | --- | --- |
| `GET` or `POST articles/rows` | `chikara.articles.rows` | list |
| `GET articles` | `chikara.articles.index` | list |
| `GET articles/create` | `chikara.articles.create` | create |
| `POST articles/store` | `chikara.articles.store` | store (default: create) |
| `GET articles/edit/{id}` | `chikara.articles.edit` | edit |
| `PUT` or `PATCH articles/update/{id}` | `chikara.articles.update` | update (default: edit) |
| `PATCH articles/inline/{id}` | `chikara.articles.inline` | inline |
| `DELETE articles/soft-delete/{id}` | `chikara.articles.soft-delete` | softDelete (only with `SoftDeletes`) |
| `DELETE articles/delete/{id}` | `chikara.articles.delete` | delete |
| `GET articles/show/{id}` | `chikara.articles.show` | show |

`{id}` accepts integers only. A non-numeric segment is 404. There is no implicit binding: the controller looks up the model primary key.

Fixed paths (`create`, `rows`, …) are registered before `{id}`.

Package routes that every screen may use, under the same prefix:

| Name | Use |
| --- | --- |
| `chikara.relations` | Ajax search for a relation field |
| `chikara.attachments.*` | Draft upload, order, metadata, delete, download, permanent file |

## Controllers

Each controller extends `Chikara\Http\Controllers\EntityController` and names the screen:

```php
protected function entity(): string
{
    return ArticleEntity::class;
}
```

| Controller | Job |
| --- | --- |
| Index | `index()` builds the Screen listing embed, `$actions = $this->indexHeading()`, and returns `{slug}.index`; `rows()` stays on `EntityController`; optional `tableAdapter()`, `headerActions()` |
| Create | `Form::create(...)->forScreen()`, `$actions = $this->createHeading($form)`, `{slug}.create`; save with `persist()` |
| Edit | `Form::update(...)->forScreen()`, `$actions = $this->editHeading($form)`, `{slug}.edit`, `persist()`, `inline()` |
| Show | `Form::show(...)->forScreen()`, `$actions = $this->showHeading($id)`, `{slug}.show` |
| Delete | `remove()` and, when available, `archive()` |

Overridable methods on the index controller:

| Method | Default | When to override |
| --- | --- | --- |
| `tableAdapter()` | `config('chikara.table')` | A different adapter for this list only |
| `headerActions()` | `[]` | Extra buttons in the header |
| `listingContext()` | standard context | Advanced cases: title, query, URLs already filtered by permissions |

## Scope and record lookup

`Definition::scopeRecords()` restricts records reachable in the list **and** by id. A record outside the scope answers 404 on edit, detail, delete, and inline.

A soft-deleted record is not found: the Eloquent query excludes it.

## Model

The model must:

- be Eloquent;
- have a numeric primary key;
- list in `$fillable` every attribute saved by the form;
- use the `SoftDeletes` trait if the resource is archived;
- expose relations declared with `belongsTo()`.

A validated attribute that is missing from `$fillable` raises `MassAssignmentException`.

## Scenarios

### Full CRUD on an existing table

1. Migrate `articles`.
2. `php artisan chikara:entity create` — keep the list and every operation.
3. Check `$fillable` on the model.
4. Adjust labels in `Definition`, columns in `Index`, fields in `Create` / `Edit`.
5. `php artisan chikara:permissions` and assign the names.
6. `php artisan chikara:doctor`

### Read-only catalogue

In `create` or `edit`, keep the list and Show. Leave Create, Edit, Inline, and Delete off. The generated menu has `Elenco`, not `Aggiungi`. Write buttons do not appear.

### Classes written by hand

You already have the model and wrote the screen, definition, and operations yourself.

1. Put the screen under a path listed in `config('chikara.screens')` (default `app/Entities`).
2. Run `php artisan chikara:refresh`.
3. Add a menu item, or run `chikara:entity edit` only if the directory entry already exists.
4. Run `php artisan chikara:doctor`.

### Two screens on the same model

A public catalogue and an editorial desk can share `Article` with two screens, two slugs, and two permission sets. Each screen names its own definition (or the same definition). Relation fields resolve a definition only when a screen in the directory exposes it. See [Definition](04-definition.md).

## QA

**`chikara:entity create` says the table does not exist.**  
Migrate the table first. The command reads the schema; it does not create tables.

**The slug is rejected.**  
Use only lowercase letters, digits, and single hyphens. Do not use `login`, `password`, `account`. Do not pass the slug as an argument to `create`: the command asks for it.

**The list page is 404 after writing classes by hand.**  
The directory entry is missing, or routes are not registered. Run `chikara:refresh` and check that `Chikara::routes()` is called. Then `chikara:doctor`.

**`edit` does not change table, name, or slug.**  
That is intended. To change identity: `remove` and `create`, or edit the classes and run `chikara:refresh`.

**I deleted the menu markers and `remove` did not remove the item.**  
If the class is cited outside the markers, the menu file is not rewritten. Remove the item by hand.

**A `{id}` with a UUID returns 404.**  
The route group accepts numeric `{id}` only. Non-numeric keys are not supported.

**I asked for create without the list and the list appeared.**  
The command includes the list when any other operation is on, because those pages return to the index.
