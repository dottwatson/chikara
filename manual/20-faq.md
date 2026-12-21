# FAQ

Recurring problems. Each chapter also has its own QA section.

## Installation and assets

**404 on `/admin/login`.**  
`Chikara::routes()` is missing, or `routes/chikara.php` is not included. Check the prefix.

**Pages without CSS/JS.**  
Publish `chikara-assets`. `public/vendor/chikara/manifest.json` must exist.

**`chikara:install` does not update files that already exist.**  
That is intended. Edit by hand, or republish with `--force` only if you accept the overwrite.

**Composer: PHP or Laravel version.**  
PHP `^8.3`, Laravel `^13`.

## Directory and routes

**Entity 404.**  
`php artisan chikara:refresh`, then `chikara:doctor`. Check slug and operations.

**`doctor`: missing or duplicate route.**  
`Chikara::routes()` once. Assistant off: `chikara.ai.*` routes must not be present.

**Non-numeric `{id}`: 404.**  
Panel keys are numeric.

**I wrote entity routes in `routes/chikara.php`.**  
Not needed. The directory registers them. Remove manual blocks to avoid duplicates.

## Permissions

**403 on every entity.**  
Register and assign `{slug}_entity_*`. `php artisan chikara:permissions`. Check `hasRole()` if you use roles or superadmin.

**Menu visible, page 403.**  
The item may have different checks from the route. Align menu permissions and `can*`.

**Page visible, item missing.**  
`canList` / `canCreate`, `permission`, `roles`, bar off, group with no visible children.

**Superadmin cannot enter.**  
Role not in `superadmin_roles`, or `hasRole()` missing, or config `gate` denies entry (panel superadmin does not skip `gate`).

**Pencil missing with edit permission.**  
You need `inline`, `->editor()`, and the field in Edit `manageable`.

## Data and forms

**Save: MassAssignmentException.**  
Add the fields to `$fillable`.

**Required field that the form leaves empty.**  
`nullable()` or `default()`, or `allowEmpty()`. `attr('required', false)` removes only the HTML.

**Relation as text.**  
`belongsTo()` is missing, or the related model has no definition.

**Record 404 on edit.**  
Outside `scopeRecords()`, soft-deleted, or wrong id.

**Soft delete does not start.**  
The `SoftDeletes` trait is missing.

**Unique fails on update.**  
The operation must load the record. Numeric id, Edit present.

## List

**Global search silent.**  
`searchable()` on the columns.

**Filters missing.**  
`filters` plugin, DataTables adapter. A relation filter needs `options['options']` to appear as a list.

**Too many rows.**  
`tables.max_length`. `length=-1` uses the ceiling, not “all”.

**Export hidden but data can still be copied.**  
Export is UI. To close the data, remove `canList`.

## Embeds

**403 on the embed.**  
Operation gate, or an extra Allowable declaration and a user who passes.

**rows 403 on a DataTables embed.**  
Outside `forScreen()`, the `_chikara_embed` token of that list is required. A Screen page sends `rows` without a token and needs `canList`.

**404 on the token.**  
Expired (24 hours) or tampered. Reload the page.

## Attachments

**Mime rejected.**  
Align `mime()` with the real file type. Mime is checked again after `process()`.

**File not on the record.**  
Save the form. Inline does not promote attachments.

**File not reachable as a URL.**  
`public` disk without `storage:link`, or a custom disk without a URL. Download through `chikara.attachments.file`.

**Show layout hid the attachments.**  
A Show layout with no `attachment()` nodes shows no boards.

## Authentication

**Login ok, then login again.**  
Session, domain, `APP_URL`.

**Throttle.**  
5 attempts / 60 seconds per email and IP. Reset-email sends count even when the email was delivered.

**Reset outside the panel.**  
`Chikara::routes()` must run.

**Account email change rejected.**  
`current_password` is required when the email changes.

## Assistant

**Button missing.**  
`ai.enabled`, permission, config cache.

**Provider error.**  
API key and `config/ai.php`.

**Attachment rejected.**  
At most 4 files; images 4 MiB; spreadsheets 2 MiB.

## Interface

**Wrong language.**  
Config `locale` or user attribute. Publish `chikara-lang` for your own texts.

**Theme/skin do not stick.**  
`localStorage` blocked or another host.

**View overrides after update.**  
Published copies win over the package.

## Commands

**`entity create` with a slug argument.**  
Rejected. Run `create` without a slug.

**`refresh` does not find the Screen.**  
It must live in the `chikara.screens` paths and implement `Screen`.

**`permissions` empty.**  
Directory empty or missing.

**`entity remove` in CI.**  
Needs an interactive confirmation.

## Where to look

1. `php artisan chikara:doctor`
2. `php artisan chikara:entity list`
3. `php artisan route:list --name=chikara`
4. `storage/logs/chikara.log` if the log is on
5. `storage/logs/laravel.log` for exceptions
6. The topic chapter in this manual
