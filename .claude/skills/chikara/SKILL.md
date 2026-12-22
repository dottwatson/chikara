---
name: chikara
description: >-
  Builds and maintains Chikara Laravel admin resources, screens, lists, forms,
  permissions, attachments, embeds, menus, and package code. Use when the task
  mentions Chikara, chikara:entity, chikara:install, EntityScreen,
  EntityDefinition, embeds, the admin panel, or files under packages/chikara
  or app/Entities.
---

# Chikara

Use this skill when installing the panel, scaffolding or editing a resource, changing lists, forms, permissions, attachments, embeds, or menus, or modifying the Chikara package.

## Source of truth

1. Read the matching page in `user-manual/` before changing behavior. Paths below are relative to the Chikara package root.
2. If package code and `user-manual/` disagree, follow the code.
3. Do not use `manual/` or `docs/` as the source for this work.
4. Do not invent APIs, options, signatures, or behaviors that are absent from the manual and the code.

Start from [user-manual/index.md](../../../user-manual/index.md).

## Choose the scope

- **Application work:** `app/Entities`, Eloquent models, Gate abilities, generated controllers, and views in `resources/views/{slug}/`. Prefer application overrides over package patches.
- **Package work:** `src/`, `stubs/`, `resources/`, `lang/`, and `dist/`. Run package tests from the Chikara checkout. Run `npm run build` after frontend source changes.

The application owns domain tables, users, sessions, permission assignments, and resource rules. Chikara does not create domain tables.

## Install or verify the panel

Follow [user-manual/quickstart.md](../../../user-manual/quickstart.md).

1. Confirm PHP `^8.3`, Laravel `^13.0`, `APP_KEY`, users, and sessions.
2. From a local checkout at `packages/chikara`:

```sh
composer config repositories.chikara path packages/chikara
composer require 'dottwatson/chikara:@dev' --no-interaction
php artisan chikara:install --no-interaction
```

3. Confirm `routes/chikara.php` is loaded and calls `Chikara::routes()`.
4. Confirm `public/vendor/chikara/manifest.json` exists. Do not add Chikara entries to the application Vite build.
5. Clear cached config and routes after changing them.

Defaults: prefix `admin`, application guard, no panel-wide Gate. Screen permissions still apply.

## Add or change a resource

Follow [user-manual/resources.md](../../../user-manual/resources.md) and [user-manual/commands.md](../../../user-manual/commands.md).

1. Create the database table first. Resource primary keys must be numeric.
2. Prefer `php artisan chikara:entity create`. The command is interactive.
3. After writing or moving classes by hand, run `php artisan chikara:refresh`, then `php artisan chikara:doctor`.
4. Runtime routes come only from the entity directory, default `bootstrap/chikara-entities.php`. `Chikara::routes()` does not scan screen classes.
5. Keep one definition class per Eloquent model. If several screens share that definition, definition-based slug and gate lookup uses the first matching screen in the directory.
6. Register Gate abilities named `{slug}_entity_{operation}`. `php artisan chikara:permissions` lists names and does not create or assign them.
7. Put every mass-assigned attribute in the model `$fillable`.
8. Use `scopeRecords()` for record visibility on list, edit, detail, delete, inline, embeds, and related lookups. A record outside the scope returns 404.

Generated files:

| Path | Role |
| --- | --- |
| `app/Models/{Class}.php` | Table, fillable attributes, casts, relations, `SoftDeletes` when needed |
| `app/Entities/{Class}Entity.php` | Slug, model, labels, `can*` checks, definition |
| `app/Entities/{Class}/Definition.php` | Blueprint, label column, record scope, attachment slots |
| `app/Entities/{Class}/{Index,Create,Edit,Show,Delete}.php` | Operation settings |
| `app/Http/Controllers/Entities/{Class}/` | Authorization, page assembly, persistence |
| `resources/views/{slug}/` | Screen pages |

`Index` must implement `scheme()`, `order()`, `filters()`, and `query()`. `Chikara\Entities\Listing` defines columns. `Chikara\Embed\Listing` renders a list.

## Lists, forms, and deletion

- Lists and inline editing: [user-manual/lists.md](../../../user-manual/lists.md)
- Forms, detail, and delete: [user-manual/forms.md](../../../user-manual/forms.md)

Rules that are easy to miss:

- `query()` on Index is list-specific. Use `scopeRecords()` to restrict lookup everywhere.
- Set a field type before its settings. Changing the type clears settings.
- `disabled()` hides editing in the UI. `manageable(false)` excludes the value from validation and save.
- Full form saves run `beforeSave()` → fillable check and fill → save → `afterSave()` → attachment promotion.
- Inline writes use Edit validation and hooks and do not promote attachments.
- Archive needs `SoftDeletes`, the directory `soft_deletes` flag, and a delete controller with `softDelete()`. List Delete prefers archive when it is registered and allowed.
- Archive leaves attachment rows and files in place. Permanent parent deletion calls slot `deleting()` and removes files after commit.
- Override `rowActions(ActionGroup $actions, ?object $row = null): void`. DataTables probes once with `$row = null`.

## Permissions, embeds, attachments, and menus

Read the matching page before editing:

- [user-manual/permissions.md](../../../user-manual/permissions.md)
- [user-manual/embeds.md](../../../user-manual/embeds.md)
- [user-manual/attachments.md](../../../user-manual/attachments.md)
- [user-manual/navigation.md](../../../user-manual/navigation.md)
- [user-manual/customization.md](../../../user-manual/customization.md)
- [user-manual/configuration.md](../../../user-manual/configuration.md)
- [user-manual/assistant.md](../../../user-manual/assistant.md)

Rules that are easy to miss:

- Hiding a menu item or action does not protect the URL. Authorize custom routes with `OperationGate`.
- Panel superadmin does not skip the entry `gate`.
- Embed builders use `allowAny()`, `allowAll()`, `allowUntil()`, or `isSuperadmin()`. There is no `allow()` alias.
- An embed declaration is an alternative authorization path. It does not grant permanent file download.
- Permanent download checks `canShow` or `canEdit` on the declaring screen and does not apply `scopeRecords()`.
- Use an attachment slot for galleries, order, and metadata. Use a plain `file` field when the path is an ordinary model attribute.
- Custom routes inside `Chikara::routes()` sit in the authenticated group and still need their own authorization.
- The optional assistant is off by default. A custom `Profile` supplies its own instructions, skills, and tools.

## Diagnose and look up

```sh
php artisan chikara:doctor
php artisan chikara:entity list
php artisan route:list --name=chikara
```

- Common failures: [user-manual/troubleshooting.md](../../../user-manual/troubleshooting.md)
- Signatures, routes, and status codes: [user-manual/reference.md](../../../user-manual/reference.md)

## Finish the change

- [ ] The entity directory matches the screen classes and active operations.
- [ ] `chikara:doctor` reports no problems when a directory exists.
- [ ] Gate abilities exist for every enabled operation.
- [ ] `$fillable` matches the attributes the operations save.
- [ ] Generated views were edited in the application, not by patching package views for one screen.
- [ ] Package tests were run if `src/` changed.
- [ ] `user-manual/` was updated if a public behavior changed.

## Reading map

| Task | Page |
| --- | --- |
| Install and first CRUD | [quickstart.md](../../../user-manual/quickstart.md) |
| Config, guard, skins | [configuration.md](../../../user-manual/configuration.md) |
| Screens, definitions, scope | [resources.md](../../../user-manual/resources.md) |
| Lists and inline editing | [lists.md](../../../user-manual/lists.md) |
| Forms, detail, deletion | [forms.md](../../../user-manual/forms.md) |
| Permissions | [permissions.md](../../../user-manual/permissions.md) |
| Attachments | [attachments.md](../../../user-manual/attachments.md) |
| Embeds | [embeds.md](../../../user-manual/embeds.md) |
| Menus and actions | [navigation.md](../../../user-manual/navigation.md) |
| Views, translations, assets | [customization.md](../../../user-manual/customization.md) |
| Panel assistant | [assistant.md](../../../user-manual/assistant.md) |
| Diagnostics and updates | [troubleshooting.md](../../../user-manual/troubleshooting.md) |
| Artisan commands | [commands.md](../../../user-manual/commands.md) |
| API and routes | [reference.md](../../../user-manual/reference.md) |
