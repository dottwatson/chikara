# Configure the panel and sign-in

Use the published `config/chikara.php` to set the panel URL, guard, appearance, and feature defaults. For initial setup, see the [quickstart](quickstart.md); for ability assignments, see [permissions](permissions.md).

## Override defaults

Start from the full file published by the installer. Missing top-level keys keep their package defaults. An application-supplied array such as `ai` replaces that entire default group; keep the other published entries when overriding a nested key.

```sh
php artisan config:clear
```

Run this after changing cached configuration.

> **Caution:** The row limit, attachment and log consumers supply their own fallbacks for missing nested settings. A missing `auth.guard` uses Laravel's default guard. Missing `ai.enabled` is off; missing `ai.model`, `ai.profile`, or `ai.permission` behave like an empty value. A missing provider falls back to `deepseek`, but a missing `ai.instructions` uses the shorter profile fallback rather than the published default prompt: see [assistant configuration](assistant.md#configuration).

In the tables below, all keys are optional application overrides unless a condition is specified.

## Core settings

### Identity and access

Set the URL and identity for the panel independently of screen permissions:

```php
'name' => 'Back office',
'prefix' => 'admin',
'gate' => 'access-panel',
```

With this example, anyone entering the authenticated panel must pass the application ability `access-panel`. Login itself does not require the ability.

| Key | Type | Default | Required | Effect |
| --- | --- | --- | --- | --- |
| `name` | string | `env('APP_NAME', 'Chikara')` | No | Page title and text beside the logo |
| `prefix` | string | `admin` | No | Prefix for panel routes, including `/admin/login` and `/admin/{slug}` |
| `gate` | string or `null` | `null` | No | A trimmed non-empty value adds `can:{name}` to the authenticated group; blank means no entry ability |
| `middleware` | array | `[]` | No | Extra middleware after `web` and the panel locale middleware; non-arrays act as `[]` |
| `auth.guard` | string or `null` | `null` | No | Login, logout, and authenticated middleware guard; `null` or empty uses the app default |
| `locale` | string or `null` | `null` | No | Fallback panel language between a valid user locale and the app locale |
| `acl` | class-string | `GateAclAdapter::class` until install publishes the file | No | Adapter that answers one role, one permission, and superadmin. Must extend `Chikara\Support\AclAdapter`. Install writes `App\Acl\AclAdapter` and points a newly published config at that class. Built-in adapters deny superadmin. |

Locale format: `^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})?$`. The locale middleware reads the user from the current request (`$request->user()`), then falls back to panel config and the application locale. Shipped panel languages and the regional fallback are listed in [Translations](customization.md#translations). The panel formats dates, times, and numbers on columns without a custom renderer; stored values, filtering, and sorting remain in machine format. If the Intl formatter is unavailable or cannot format the value, the presenter falls back to a plain scalar string or an empty string.

### Lists and discovery

| Key | Type | Default | Required | Effect |
| --- | --- | --- | --- | --- |
| `table` | adapter class-string | `Chikara\DataTables\DatatablesAdapter::class` | No | Default when `Screen::listing()` is `null`; must extend `Chikara\Tables\Adapter` |
| `tables.max_length` | integer | `100` | No | Ceiling for DataTables and the static adapter. Cast to integer; a missing or non-positive ceiling uses `100`. A requested `-1` or value above the ceiling uses the ceiling. Non-numeric page length uses `min(10, ceiling)`; other lengths are at least `1`. |
| `screens` | `null` or array of strings | `null` | No | Discovery input for `chikara:refresh` only. Array entries are paths or screen class names; default `[app_path('Entities')]`. A bare string is not accepted. An explicitly listed class must be an instantiable `Screen`. |
| `entities` | path or `null` | `null` | No | Entity directory path; default `bootstrap/chikara-entities.php`. `EntitiesDescriptor` owns reads and writes. |

Discovery rejects empty entries and unknown class-like names. It skips missing paths that do not look like class names. Use explicit directory paths when configuring discovery.

See [per-list adapter overrides](lists.md#adapters-and-hand-written-engines) and [directory discovery](resources.md#register-and-discover-screens).

### Logging and attachments

| Key | Type | Default | Required | Effect |
| --- | --- | --- | --- | --- |
| `log.enabled` | bool | `true` | No | When `false`, the `chikara` channel exists but discards messages |
| `log.retention` | integer | `14` | No | Number of daily files kept |
| `log.level` | string | `debug` | No | Monolog level, also used by `Chikara::log()`; documented values include `debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency` |
| `attachments.disk` | string | `public` | No | Permanent storage when a slot does not override `disk()`; empty or missing uses `public`. Drafts use `local`. |
| `attachments.chunk` | positive integer or digit string | `1048576` | No | Bytes per piece when a slot does not override it. Unset, non-positive, or unsupported values use the default. PHP upload and POST limits can lower the effective size. |

An application-defined `logging.channels.chikara` takes precedence. Otherwise Chikara registers a daily channel writing to `storage/logs/chikara.log`.

## Appearance

### Theme, skin, and chrome

```php
'theme' => 'system',
'skin' => 'acme',
'logo' => '/images/logo.svg',
'logo_dark' => '/images/logo-dark.svg',
```

The browser's selection takes precedence over these theme and skin defaults.

| Key | Type | Default | Required | Effect |
| --- | --- | --- | --- | --- |
| `theme` | string | `light` | No | `light`, `dark`, or `system`; the head script treats invalid values as `system` |
| `skin` | string | `neutral` | No | Chooses the starting Bootstrap stylesheet or PHP palette |
| `logo` | string or `null` | `null` | No | Light logo URL; with no URL the name remains |
| `logo_dark` | string or `null` | `null` | No | Dark logo URL; falls back to `logo` |
| `topbar` | bool or `null` | `true` | No | `false` hides the top bar; `null` means on |
| `sidebar` | bool or `null` | `true` | No | `false` hides the sidebar; `null` means on |

The chosen theme and skin are stored as `chikara-theme` and `chikara-skin` in `localStorage`. The theme buttons use `data-chikara-theme`. `system` follows the operating system before first paint; `data-bs-theme` resolves to `light` or `dark`. Hiding both bars leaves the content and a strip with theme, skin, and the user menu. Menu items stay registered; guest views show neither bar.

### Skins

- **Base:** `neutral`
- **Studio:** `clean`, `quill`, `quartz`, `inkwell`, `ledger`, `harbor`, `north`, `mist`, `atelier`, `grove`, `vellum`, `linen`, `cedar`, `parchment`
- **Bootswatch:** `superhero`, `materia`, `journal`, `solar`, `sandstone`, `cerulean`, `cyborg`, `slate`, `united`, `lumen`, `pulse`, `simplex`, `cosmo`, `flatly`, `litera`, `sketchy`, `spacelab`, `minty`

`cyborg`, `slate`, `solar`, and `superhero` already have a dark light-theme palette. To add `acme`, set `skin` to `acme` and return `light` and `dark` CSS-variable maps from `resources/chikara/skins/acme.php`:

```php
<?php

return [
    'light' => [
        '--bs-primary' => '#1f4e79',
        '--bs-primary-rgb' => '31, 78, 121',
        '--bs-body-bg' => '#f7f8fa',
        '--bs-body-color' => '#1c2430',
        '--bs-body-font-family' => 'system-ui, sans-serif',
    ],
    'dark' => [
        '--bs-primary' => '#8fb4d9',
        '--bs-primary-rgb' => '143, 180, 217',
        '--bs-body-bg' => '#12171c',
        '--bs-body-color' => '#e6ebf0',
        '--bs-body-font-family' => 'system-ui, sans-serif',
    ],
];
```

The application palette is checked before the package palette. For a compiled name, CSS takes precedence over a same-named PHP palette. The selector lists compiled skins and the configured skin if it is different.

## Authentication

### Guard and entry gate

To share users with the main app, leave `auth.guard` unset or `null`. To use a dedicated guard, define `admin` and its provider in `config/auth.php`, then set:

```php
'auth' => ['guard' => 'admin'],
```

The provider's user model must support login by `email`; the field name is fixed. Account updates check the current password against that guard. The optional entry `gate` and [screen permissions](permissions.md) stack, and panel superadmin does not skip the entry gate. The route group needs `web` for sessions and CSRF.

### Login, reset, and account updates

Login supports **Remember me**. Success regenerates the session and goes to the intended URL or dashboard; logout invalidates the session and returns to login. An authenticated user opening login or recovery is redirected. Calling `Chikara::routes()` points Laravel password reset notifications at the panel reset route.

| Operation | Limit or requirement | Result |
| --- | --- | --- |
| Login and password reset | 5 attempts per 60 seconds per email and IP | Successful login or reset clears its limiter |
| Send reset email | 5 attempts per 60 seconds per email and IP | Every send attempt counts, including success |
| Change name only | No current password required | Saves the name |
| Change email or set a new password | `current_password` required; a new password must match `password_confirmation` and pass the app's password rule | Saves the validated change |

> **Note:** Throttling shows `chikara::chikara.auth.throttle` with the wait in seconds. A guest Ajax or JSON request to an authenticated route receives 401 instead of a redirect; the panel script then sends the browser to login.

See the [authentication routes](reference.md#panel-and-authentication-routes) and [login troubleshooting](troubleshooting.md#authentication-and-authorization).

## Optional assistant

The assistant is off by default. Its `ai.*` configuration and provider-specific environment variables are listed in [Assistant](assistant.md#configuration).
