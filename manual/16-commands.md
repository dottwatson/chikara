# Commands

Every command is Artisan. None is hooked to `optimize`.

## `chikara:install`

```sh
php artisan chikara:install
php artisan chikara:install --dry-run
```

Publishes config, routes, menu, includes the route file, and publishes assets, when they are missing. Does not overwrite. Detail: [Installation](01-installation.md).

## `chikara:entity`

```sh
php artisan chikara:entity list
php artisan chikara:entity create
php artisan chikara:entity edit articles
php artisan chikara:entity remove articles
```

| Operation | Slug argument | Effect |
| --- | --- | --- |
| `list` | forbidden | Table of slug, model, operations |
| `create` | forbidden | Asks for table, name, slug, list, operations. Writes missing files, including `resources/views/{slug}` |
| `edit` | required | Changes list and operations. Does not ask for table, name, slug. Does not rewrite existing files |
| `remove` | required | Removes generated files, operation views, directory entry, menu block, after confirmation |

Slug: `^[a-z][a-z0-9]*(-[a-z0-9]+)*$`. Reserved: `login`, `password`, `account`.

Operations you can ask for: Show, Create, Edit, Inline edit, Delete. The list is a separate question. If you pick another operation without the list, create turns the list on.

`remove` in a non-interactive terminal stops without deleting. It does not drop the table.

Does not write routes into `routes/chikara.php`. Detail: [Entities](03-entities.md).

## `chikara:embed`

```sh
php artisan chikara:embed
php artisan chikara:embed articles list RecentArticles
php artisan chikara:embed articles form ArticleForm
```

Creates a list or form embed class. Missing arguments are asked when the terminal is interactive. The screen must already be in the directory and must have a definition. Detail: [Embeds](09-embeds.md).

## `chikara:inline-editor`

```sh
php artisan chikara:inline-editor NotesEditor
```

Creates:

- `app/DataTables/InlineEditor/NotesEditor.php`
- `resources/views/chikara/inline-editor/notes-editor.blade.php`

The class extends `InlineEditor`, opens a modal, renders the view, validates a nullable string, and updates the column of the same name. It does not overwrite existing files. The name must become a PHP class.

Then attach the editor:

```php
$list->column('notes')->editor(NotesEditor::class);
```

In the view, the value element must have `data-chikara-editor-input`. Events: `chikara-inline-open`, `chikara-inline-sync`, `chikara-inline-close`.

Methods to implement: `render($value)`, `validate()`, `save($model, $value)`. Surface: `modal()`, `offcanvas()`, `inline()`. See [List](05-list.md).

`persist($model, $value)` is available on subclasses: it writes the column and treats an empty string as `null`.

## `chikara:refresh`

```sh
php artisan chikara:refresh
```

Rebuilds the directory from Screen classes found in `config('chikara.screens')` and from operations present on disk. Does not read the route file.

Use it after creating or moving classes by hand, or when the directory and the classes do not match.

## `chikara:permissions`

```sh
php artisan chikara:permissions
```

Prints a table of entity slug and permission name, sorted by entity and then by name. Does not write to the database.

## `chikara:doctor`

```sh
php artisan chikara:doctor
```

Checks:

1. every package route is registered exactly once;
2. directory operations match classes and controllers;
3. models with `deleted_at` and no `SoftDeletes` trait;
4. Screens whose `model()`, `definition()`, or `listing()` differ from the directory, and `Screen::model()` different from `Definition::$model`.

Exits successfully only when all four lists are empty.

## `chikara:man`

```sh
php artisan chikara:man
```

Opens the file index of this user manual (`manual/`). Lists are two columns. A number opens that file. Inside the file, a number opens a nested caption. The footer of that list is `v`, `n`, `p`, and `0`. `v` shows the current caption and its nested captions. On a terminal the text pages like `more`: Enter continues, `q` stops. `n` and `p` move to the next or previous caption at the same level. `0` goes back. The last item searches. `0` at the file index exits. Search wants at least two letters and returns at most eight hits. A result opens that caption.

## Scenarios

### First resource after install

```sh
php artisan chikara:entity create
php artisan chikara:permissions
php artisan chikara:doctor
```

Assign the printed permission names, then open `/{prefix}/{slug}`.

### Classes moved by hand

```sh
php artisan chikara:refresh
php artisan chikara:doctor
```

### Custom notes editor

```sh
php artisan chikara:inline-editor NotesEditor
```

Edit the generated class and view, then `$list->column('notes')->editor(NotesEditor::class)`.

## QA

**`create` says the slug is already in the directory.**  
Use `edit` to change operations, or `remove` and then `create`.

**`refresh` does not see a Screen.**  
The class must implement `Screen` (in practice extend `EntityScreen`) and live in a path of `config('chikara.screens')`. Default: `app/Entities`.

**`doctor` reports duplicate routes.**  
`Chikara::routes()` is called twice, or `routes/chikara.php` is included twice.

**`inline-editor` rejects the name.**  
It must become a PHP class (`NotesEditor`, not `notes editor`).

**`permissions` is empty.**  
The directory is empty or missing. Create an entity or run `refresh`.

**`remove` did nothing in CI.**  
`remove` requires an interactive confirmation. Run it in a terminal, or delete the generated files, directory entry, and menu block yourself.
