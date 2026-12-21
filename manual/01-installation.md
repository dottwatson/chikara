# Installation

## Requirements

| Requirement | Value |
| --- | --- |
| PHP | `^8.3` |
| Laravel | `^13.0` |
| Authentication | users and sessions already present in the application |
| Resource primary keys | numeric |

The package also requires `yajra/laravel-datatables-oracle`, `yajra/laravel-datatables-html`, `laravel/ai`, `openspout/openspout`, `dompdf/dompdf`, `brick/varexporter`, and `dottwatson/cli-render-md`. Composer installs them with Chikara.

A permission package (for example Spatie) is **not** required. You need one only if the application wants permissions and roles in the database. See [Permissions](12-permissions.md).

## Add the package

From a public Composer repository:

```sh
composer require dottwatson/chikara
```

If the package lives in a local folder, declare it as a `path` repository in the application `composer.json`, then require it:

```json
"repositories": [
    {
        "type": "path",
        "url": "packages/chikara",
        "options": { "symlink": true }
    }
]
```

```sh
composer require dottwatson/chikara
```

The service provider `Chikara\ChikaraServiceProvider` is discovered by Composer. Do not register it by hand.

## Guided install

```sh
php artisan chikara:install
```

The command, **only when the files are missing**:

1. copies `config/chikara.php`;
2. writes `routes/chikara.php` with `Chikara::routes()`;
3. writes `config/menu/top.php` and `config/menu/sidebar.php`;
4. adds `require __DIR__.'/chikara.php';` in `routes/web.php`, unless the panel is already loaded from `web.php` or from `bootstrap/app.php`;
5. publishes assets with the `chikara-assets` tag, if the package `dist/` folder exists.

A second run **does not overwrite** files that are already present.

```sh
php artisan chikara:install --dry-run
```

`--dry-run` prints the plan and writes nothing.

The command does not change `bootstrap/app.php`, `vite.config.js`, or `package.json`. It does not install a permission package. It does not create application tables.

If `routes/web.php` is missing, the command stops with an error.

## Migrations

The package loads the attachment migration itself. Run:

```sh
php artisan migrate
```

This creates `entity_attachments` and `entity_attachment_refs`. Domain tables stay those of the application.

## Manual publish

The same artifacts can be published with tags:

| Tag | Destination |
| --- | --- |
| `chikara-config` | `config/chikara.php` |
| `chikara-routes` | `routes/chikara.php`, `config/menu/top.php`, `config/menu/sidebar.php` |
| `chikara-views` | `resources/views/vendor/chikara` |
| `chikara-lang` | `lang/vendor/chikara` |
| `chikara-assets` | `public/vendor/chikara` |

```sh
php artisan vendor:publish --tag=chikara-config
php artisan vendor:publish --tag=chikara-assets
```

Use `--force` only when you want to overwrite files that were already published.

Published views and translations take precedence over the package files. Publishing them is optional: without a publish, the panel uses the package files.

## Assets

The panel front end is already compiled in the package. The application does **not** add Chikara entries to its own Vite build.

After `chikara:install` (or after `vendor:publish --tag=chikara-assets`) `public/vendor/chikara/manifest.json` must exist. If it is missing, panel pages fail with a message that tells you to republish the assets.

When you update the package, republish the assets:

```sh
php artisan vendor:publish --tag=chikara-assets --force
```

## Routes

`chikara:install` writes this stub when `routes/chikara.php` is missing:

```php
<?php

use Chikara\Chikara;

Chikara::routes(function (): void {
    // Application routes that must sit in the authenticated panel group.
});
```

Entity routes are **not** declared in this file. `Chikara::routes()` registers them at runtime by reading the directory. The closure is only for extra routes (custom pages, your own Ajax endpoints), already inside the authenticated group.

The file must be included from `routes/web.php` (or an equivalent load). Install does that itself when the include is missing.

`Chikara::routes()` also registers login, password, dashboard, account, relation search (`chikara.relations`), and the attachment endpoints. See [Authentication](14-authentication.md), [Form](06-form.md), and [Attachments](08-attachments.md).

## First check

With the default prefix `admin`:

1. `GET /admin/login` shows the login page.
2. After sign-in, `GET /admin` shows the dashboard.
3. The sidebar contains the **Pannello** item (the generated dashboard link).
4. `php artisan chikara:doctor` succeeds when routes, directory, and models are consistent.

Resource lists and forms do not arrive with install. Add them with [Entities](03-entities.md) and `php artisan chikara:entity create`.

`php artisan about` includes a Chikara section (prefix, guard, log level) once the package is installed.

## Optional helpers

The package file `src/helpers.php` defines `pipe()` and `is_falsy()`. The package `composer.json` does **not** autoload them. If the application uses them, add the file to `autoload.files` in your own `composer.json` and run `composer dump-autoload`. See [Public APIs](17-api.md).

## Scenarios

### New application, panel only

You want login and a dashboard, with no resources yet.

1. Install Laravel 13 with users and sessions migrated.
2. `composer require dottwatson/chikara`
3. `php artisan chikara:install`
4. `php artisan migrate`
5. Open `/{prefix}/login`

No entity permission is required yet. The sidebar shows **Pannello**. The top bar starts empty.

### Package kept as a local path

The application and the package live in the same repository. Use the `path` repository above, then `composer require dottwatson/chikara` and `chikara:install`. After a package update, republish `chikara-assets` with `--force`.

### Existing application that already has `routes/web.php`

Install adds the `require` only when neither `web.php` nor `bootstrap/app.php` already loads the panel. If you load routes yourself, call `Chikara::routes()` once. Calling it twice duplicates routes and `chikara:doctor` reports them.

## QA

**Login returns 404.**  
`routes/chikara.php` is not included, or `Chikara::routes()` is not called. Check `routes/web.php` and the prefix in `config/chikara.php`.

**“Unable to locate file in Vite manifest” or a Chikara manifest error.**  
`public/vendor/chikara/manifest.json` is missing. Run `php artisan vendor:publish --tag=chikara-assets`. The application must not compile the panel entries in its own Vite build.

**`chikara:install` did not update the config.**  
The command does not overwrite existing files. Compare `config/chikara.php` with the package file, or republish with `--force` only if you accept losing local edits.

**Attachment tables do not exist.**  
Run `php artisan migrate`. The migration is loaded by the package; do not copy it by hand.

**Composer rejects the package for the PHP or Laravel version.**  
You need PHP `^8.3` and Laravel `^13`. Align the environment before `composer require`.
