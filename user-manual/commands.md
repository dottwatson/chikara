# Artisan command reference

Use these commands from the Laravel application root. Chikara's commands are not hooked to `optimize`; run discovery and diagnostics explicitly when you change screen classes.

## `chikara:install`

Set up the panel files and publish the frontend when the package has `dist/`.

```sh
php artisan chikara:install --dry-run
php artisan chikara:install
```

| Option | Type | Default | Required | Effect |
| --- | --- | --- | --- | --- |
| `--dry-run` | flag | Off | No | Print the plan without writing |

It creates missing config, route, menu, `app/Acl/AclAdapter.php`, and `bootstrap/chikara-entities.php` files and adds the route include when needed. An empty entity directory is written as `<?php` followed by `return [];`. A newly published config points `acl` at `App\Acl\AclAdapter`. The install stub returns `true` from `superadmin()`. It also copies the Laravel AI conversation migrations into `database/migrations` when they are absent: `laravel/ai` publishes those files and does not load them. After the files, it checks the guard user table, the password-reset table, `sessions` when the session driver is `database`, `entity_attachments`, `entity_attachment_refs`, `agent_conversations`, and `agent_conversation_messages`. On an interactive terminal it offers `php artisan migrate` when those tables are missing, then offers to create the first account when the users table is empty. Superadmin is not stored on that account: `superadmin()` in the application adapter decides who bypasses panel checks. `--no-interaction` skips migrate and account creation. `--dry-run` prints the plan and does not migrate, create a user, or run doctor. After a real install it runs `chikara:doctor` and writes that command's messages on the same terminal. A doctor failure does not change the install exit code. It does not change `bootstrap/app.php`, `vite.config.js`, or `package.json`, or install a permission package. If `routes/web.php` is missing, it stops before publishing assets; config, routes, menu, ACL, or entity directory files may already have been created. If migrate fails, install stops before doctor. See [setup](quickstart.md#guided-setup).

## `chikara:entity`

Manage the application classes and directory entry for a resource.

```sh
php artisan chikara:entity list
php artisan chikara:entity create
php artisan chikara:entity edit articles
php artisan chikara:entity remove articles
```

| Operation | `slug` argument | Result |
| --- | --- | --- |
| `list` | Forbidden | Prints slugs, models, and operations |
| `create` | Forbidden | Prompts for table, entity name, slug, list, and operations; writes missing scaffold files, directory entry, menu block |
| `edit` | Required | Changes which operations remain. Does not prompt for identity or overwrite files still in use; can delete obsolete operation files after confirmation. |
| `remove` | Required | After confirmation, removes generated files, four operation views, directory entry, and generated menu block |

The table must already exist. `create` lists only the tables of the current connection database. Slugs match `^[a-z][a-z0-9]*(-[a-z0-9]+)*$`; `login`, `password`, and `account` are reserved. Operations offered: Show, Create, Edit, Inline edit, Delete. On `create`, selecting another operation without List turns List on and warns; declining List and selecting nothing exits with failure.

> **Caution:** Removal stops without deleting if it cannot ask for confirmation. It does not drop the table. It reports permission names and related tests for possible manual cleanup and leaves other files in the slug view directory. To change the resource identity, edit classes and refresh, or use remove and create.

## `chikara:embed`

Generate a reusable list or form class for a registered screen.

```sh
php artisan chikara:embed articles list RecentArticles
php artisan chikara:embed articles form ArticleForm
```

| Argument | Type | Default | Required | Effect |
| --- | --- | --- | --- | --- |
| `slug` | Registered slug | Prompt in an interactive terminal | No on the command line | Screen with a definition |
| `type` | `list` or `form` | Prompt in an interactive terminal | No on the command line | Selects class kind |
| `name` | PHP class name | Prompt in an interactive terminal | No on the command line | Destination class name |

Classes land under the definition namespace in `Embed/List/{Name}.php` or `Embed/Form/{Name}.php`. Invalid arguments, a missing screen definition, or an existing file are rejected. See [Embeds](embeds.md).

## `chikara:inline-editor`

Generate an editor subclass with its own view.

```sh
php artisan chikara:inline-editor NotesEditor
```

| Argument | Type | Required | Effect |
| --- | --- | --- | --- |
| `name` | Valid PHP class name | Yes | Becomes the editor and determines the Blade filename |

This writes `app/DataTables/InlineEditor/NotesEditor.php` and `resources/views/chikara/inline-editor/notes-editor.blade.php` without overwriting existing files. The generated editor uses a modal, validates a nullable string, and updates the same-named column.

```php
$list->column('notes')->editor(NotesEditor::class, fn ($editor) => $editor->offcanvas('end', '40vw'));
```

Implement `render($value)`, `validate()`, and `save($model, $value)`. `persist($model, $value)` on a subclass writes the column and treats an empty string as `null`. The value element needs `data-chikara-editor-input`. See [inline editor events](reference.md#hooks-and-browser-events).

## Directory and diagnostics

### `chikara:refresh`

```sh
php artisan chikara:refresh
```

Rebuilds the directory from `chikara.screens` and the operations present on disk. It does not read the route file. Use after creating or moving classes by hand. No additional arguments are documented.

### `chikara:permissions`

```sh
php artisan chikara:permissions
```

Prints entity slug and ability name, sorted by entity then name. No database writes. An existing empty directory produces no permissions; a missing file raises a read error. The command uses `EntitiesDescriptor::read()` rather than the missing-file-tolerant `all()` used by route registration.

### `chikara:doctor`

```sh
php artisan chikara:doctor
```

Checks that package routes are registered exactly once, directory operations match classes and controllers, a model with `deleted_at` uses `SoftDeletes`, registered model/definition/listing match the Screen (including the definition's model), and the configured ACL adapter does not accept ten random users as superadmin. Exits successfully only when every check reports no issues. `chikara:install` runs this command after a real install and prints the same messages.

## `chikara:man`

```sh
php artisan chikara:man
```

Opens the package Markdown files in `user-manual/`. The index is two columns; select a file and caption by number. Inside a caption list:

| Input | Effect |
| --- | --- |
| `v` | View the caption and its children; Enter continues paging, `q` stops |
| `n`, `p` | Next or previous caption at the same level |
| `0` | Back; exits at the file index |
| Last menu item | Search at least two letters; up to eight hits, each opening a caption |
