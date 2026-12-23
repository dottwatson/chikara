---
name: chikara-development
description: Builds and maintains a Chikara Laravel admin panel, including install, resources, lists, forms, ACL adapters, permissions, attachments, embeds, and menus. Use when the task mentions Chikara, chikara:install, chikara:entity, chikara:doctor, EntityScreen, the admin panel, app/Entities, or app/Acl/AclAdapter.
license: MIT
metadata:
  author: dottwatson
---

# Chikara development

Use this skill for application work on a Laravel app that depends on `dottwatson/chikara`. For changes to the package source, tests, stubs, or `user-manual/`, use the `chikara-package` skill.

This skill is for the IDE assistant. It is not the optional panel assistant.

## Source of truth

1. Open [the manual map](references/manual.md) and read the matching `user-manual/` page before changing behavior.
2. Locate the manual at `vendor/dottwatson/chikara/user-manual/`, or at `user-manual/` in a package checkout. `php artisan chikara:man` opens the same files.
3. If package code and the manual disagree, follow the code.
4. Do not invent APIs, options, signatures, or behaviors that are absent from the manual and the code.

## Choose the scope

- Application work lives in `app/Entities`, Eloquent models, `app/Acl/AclAdapter.php`, Gate abilities, generated controllers, and `resources/views/{slug}/`.
- Prefer application overrides over package patches.
- The application owns domain tables, users, sessions, permission assignments, and resource rules. Chikara does not create domain tables.

## Install or verify the panel

Read `user-manual/quickstart.md`.

1. Confirm PHP `^8.3`, Laravel `^13.0`, `APP_KEY`, users, and sessions.
2. Install from GitHub:

```sh
composer config repositories.chikara vcs https://github.com/dottwatson/chikara.git
composer require dottwatson/chikara:dev-main --no-interaction
php artisan chikara:install --no-interaction
```

Install writes `bootstrap/chikara-entities.php` with an empty `return [];` when that file is absent. Install copies the Laravel AI conversation migrations when they are absent. Interactive install offers migrate when required tables are missing, including `agent_conversations` and `agent_conversation_messages`, and offers the first account when the users table is empty. `--no-interaction` skips those prompts. After install the command runs `chikara:doctor` on the same terminal.

3. Confirm `routes/chikara.php` is loaded and calls `Chikara::routes()`.
4. Confirm `public/vendor/chikara/manifest.json` exists. Do not add Chikara entries to the application Vite build.
5. Restrict `superadmin()` in `app/Acl/AclAdapter.php` before production. The install stub returns `true`.
6. If Laravel Boost is installed, run `php artisan boost:update` and include `dottwatson/chikara` so IDE agents receive this skill.

Defaults: prefix `admin`, application guard, no panel-wide Gate. Screen permissions still apply.

Panel strings ship for the locales in `user-manual/customization.md`. Override them in `lang/vendor/chikara/{locale}/chikara.php`. A regional tag such as `fr_FR` uses the language file when the region file is absent.

## Add or change a resource

Read `user-manual/resources.md` and `user-manual/commands.md`.

1. Create the database table first. Resource primary keys must be numeric.
2. Prefer `php artisan chikara:entity create`. The table prompt lists only the tables of the current connection database.
3. After writing or moving classes by hand, run `php artisan chikara:refresh`, then `php artisan chikara:doctor`.
4. Runtime routes come only from the entity directory, default `bootstrap/chikara-entities.php`.
5. Register Gate abilities named `{slug}_entity_{operation}`. `php artisan chikara:permissions` lists names and does not assign them.
6. Put every mass-assigned attribute in `$fillable`.
7. Use `scopeRecords()` for record visibility. A record outside the scope returns 404.

## Lists, forms, and deletion

Read `user-manual/lists.md` and `user-manual/forms.md`.

- `query()` on Index is list-specific. Use `scopeRecords()` to restrict lookup everywhere.
- Set a field type before its settings. Changing the type clears settings.
- `disabled()` hides editing in the UI. `manageable(false)` excludes the value from validation and save.
- Archive needs `SoftDeletes`, the directory `soft_deletes` flag, and a delete controller with `softDelete()`.
- Override `rowActions(ActionGroup $actions, ?object $row = null): void`. DataTables probes once with `$row = null`.

## Permissions and the ACL adapter

Read `user-manual/permissions.md`.

- `config('chikara.acl')` must extend `Chikara\Support\AclAdapter`.
- `role($role, $user)`, `permission($permission, $user)`, and `superadmin($user)` return a boolean.
- A missing role or permission is a denial. Return `false`. Do not throw.
- Built-in `GateAclAdapter` and `SpatieAclAdapter` deny superadmin. The application adapter decides who bypasses panel checks.
- `Access` applies the superadmin bypass after `superadmin()` returns.
- Panel superadmin does not skip the entry `gate` or a screen `can*()` override that returns `false`.
- Selecting `SpatieAclAdapter` without `spatie/laravel-permission` throws.

## Embeds, attachments, and menus

Read `user-manual/embeds.md`, `user-manual/attachments.md`, and `user-manual/navigation.md`.

- Hiding a menu item or action does not protect the URL. Authorize custom routes with `OperationGate`.
- Embed builders use `allowAny()`, `allowAll()`, `allowUntil()`, or `isSuperadmin()`.
- Permanent download checks `canShow` or `canEdit` on the declaring screen and does not apply `scopeRecords()`.

## Finish the change

- [ ] The entity directory matches the screen classes and active operations.
- [ ] `php artisan chikara:doctor` reports no problems when a directory exists.
- [ ] Gate abilities exist for every enabled operation.
- [ ] `$fillable` matches the attributes the operations save.
- [ ] `superadmin()` is restricted if the install stub is still in place.
