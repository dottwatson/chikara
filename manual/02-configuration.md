# Configuration

`config/chikara.php` is the published copy. Keys that are missing from the application file stay those of the package.

After every change: `php artisan config:clear` if config is cached.

## Keys

### Identity and panel access

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `name` | string | `env('APP_NAME', 'Chikara')` | Name in the title and next to the logo. |
| `prefix` | string | `admin` | URL prefix of every panel route. `admin` produces `/admin/login`, `/admin`, `/admin/{slug}`. |
| `gate` | `null` or string | `null` | Laravel ability on the **already authenticated** group. `null`, empty string, or only spaces: no `can:` middleware. A non-empty string after `trim`: adds `can:{name}`. Anyone who fails sees 403 on the whole authenticated panel, login excluded. |
| `middleware` | array | `[]` | Extra middleware in the `Chikara::routes()` group, after `web` and the locale middleware. A value that is not an array is treated as `[]`. |
| `auth.guard` | `null` or string | `null` | Laravel guard for login, logout, and authenticated middleware. `null` or empty string: the application default guard. The login field stays `email`. |
| `locale` | `null` or string | `null` | Panel language when the user has no valid `locale` attribute. `null`: use the application locale. Accepted format: `^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})?$`. Dates, times, and numbers on columns without their own `render` follow the active locale. The stored value, filters, and ordering stay in machine format. |

Use `gate` when the whole back office is reserved for a subset of signed-in users. Use screen `can*` methods when each resource has its own permission. The two checks stack: a user must pass `gate` **and** the screen permission.

### Appearance

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `theme` | string | `light` | Starting theme when the browser has not chosen yet. Values: `light`, `dark`, `system`. `system` follows the operating system before the first paint. An invalid value is treated as `system` by the head script. |
| `skin` | string | `neutral` | Starting skin when the browser has not chosen yet. See [Skins](#skins). |
| `logo` | `null` or string | `null` | Logo URL in the light theme. `null`: no logo, the name remains. |
| `logo_dark` | `null` or string | `null` | Logo URL in the dark theme. If missing, `logo` is used. |
| `topbar` | bool or `null` | `true` | Draws the top bar. `false` hides it. Items stay registered. `null` or a missing key: on. |
| `sidebar` | bool or `null` | `true` | Draws the left column. Same rules as `topbar`. |

Turning both bars off leaves the content and a strip with theme and the user menu. Login, as a guest, does not show the bars.

### Lists

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `table` | class-string | `Chikara\DataTables\DatatablesAdapter::class` | List adapter when `Screen::listing()` is `null`. Must extend `Chikara\Tables\Adapter`. The generated `index()` and `rows()` read it through `tableAdapter()`. The index controller can replace it with `tableAdapter()`. |
| `tables.max_length` | integer | `100` | Maximum rows per page. In the Ajax request, `length = -1` or a value above the ceiling becomes the ceiling. A non-numeric value becomes `min(10, ceiling)`. The minimum is `1`. Also applies to `StaticAdapter`. If the key is missing or invalid, the ceiling is `100`. |

### Entity directory

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `screens` | `null`, list of paths, or class-string | `null` | Used **only** by `chikara:refresh`. `null` means `[app_path('Entities')]`. A listed class that does not implement `Screen` is an error. Runtime lookups do **not** scan this list: they read the directory. |
| `entities` | `null` or path | `null` | Path of the directory file. `null` uses `bootstrap/chikara-entities.php`. Only `EntitiesDescriptor` reads and writes that file. |

### Panel permissions

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `superadmin_roles` | list of strings | `['developer']` | Role names that pass every **panel** check: operations, menu, columns, embeds, assistant. This is not a global `Gate::before`. Only non-empty strings. Another shape in config is treated as an empty list: no bypass. Empty list: every check stays on its own permission. The package does not create or assign the roles. |

### Log

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `log.enabled` | bool | `true` | Turns on the `chikara` channel. `false`: the channel exists and discards messages. |
| `log.retention` | integer | `14` | Number of daily files kept. |
| `log.level` | string | `debug` | Monolog level of the channel. Also used by `Chikara::log()`. Typical values: `debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency`. |

If the application already defines `logging.channels.chikara`, the package does not overwrite it. Otherwise it registers a `daily` channel on `storage/logs/chikara.log`.

### Attachments

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `attachments.disk` | string | `public` | Laravel disk of the permanent file, when the slot does not override `disk()`. Empty string or missing key: `public`. The upload draft stays on the `local` disk. |
| `attachments.chunk` | integer | `1048576` | Piece size in bytes (1 MiB) when the slot does not override `chunkBytes()`. Missing key or not an integer ≥ 1: same default. The effective value may drop to stay under `upload_max_filesize` and `post_max_size`. |

### Assistant

| Key | Type | Default | Values and effect |
| --- | --- | --- | --- |
| `ai.enabled` | bool | `false` (`CHIKARA_AI_ENABLED`) | `true`: button in the bar, panel, and `chikara.ai.*` routes. `false`: no button, routes not registered (404). |
| `ai.provider` | string | `deepseek` (`CHIKARA_AI_PROVIDER`) | Provider name in Laravel AI `config/ai.php`. |
| `ai.model` | `null` or string | `null` (`CHIKARA_AI_MODEL`) | Model. Empty: the provider’s default text model. |
| `ai.profile` | `null` or class-string | `null` (`CHIKARA_AI_PROFILE`) | Class that implements `Chikara\Ai\Contracts\Profile`. Empty: `DefaultProfile`, which reads `ai.instructions`. A class that does not implement the contract throws. |
| `ai.permission` | `null` or string | `null` (`CHIKARA_AI_PERMISSION`) | Ability checked on the current user. Empty: every authenticated user may use the assistant. Set: button and routes only if the ability is granted (or the user is a panel superadmin). |
| `ai.instructions` | string | default text (`CHIKARA_AI_INSTRUCTIONS`) | System prompt of `DefaultProfile`. With a profile set, this key is not read. |

For the `deepseek` provider you need `DEEPSEEK_API_KEY` in the environment. Other providers use the keys Laravel AI expects.

## Skins

The skin is the Bootstrap stylesheet. Light/dark theme sits on top, with `data-bs-theme`.

Compiled names, in selector order:

**Base:** `neutral`

**Studio:** `clean`, `quill`, `quartz`, `inkwell`, `ledger`, `harbor`, `north`, `mist`, `atelier`, `grove`, `vellum`, `linen`, `cedar`, `parchment`

**Bootswatch:** `superhero`, `materia`, `journal`, `solar`, `sandstone`, `cerulean`, `cyborg`, `slate`, `united`, `lumen`, `pulse`, `simplex`, `cosmo`, `flatly`, `litera`, `sketchy`, `spacelab`, `minty`

`cyborg`, `slate`, `solar`, and `superhero` stay dark even with a light theme, because their light palette is already dark.

A name **outside** this list may use a PHP palette. The panel looks first in `resources/chikara/skins/{name}.php` in the application, then in the package file of the same name. The file returns `light` and `dark` keys, each with CSS variables:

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

Set `'skin' => 'acme'` and create `resources/chikara/skins/acme.php`. The Skin selector lists compiled skins and, if different, the configured one.

The operator’s choice stays in `localStorage` (`chikara-skin`). Config applies only until the browser has chosen.

If the configured name is in the compiled list, the panel uses the CSS file, not a PHP palette of the same name.

## Theme

Values: `light`, `dark`, `system`.

The operator chooses with the three buttons in the bar. The choice stays in `localStorage` (`chikara-theme`). `config('chikara.theme')` applies only when that choice is absent.

## Minimal config example

```php
<?php

return [
    'name' => 'Back office',
    'prefix' => 'admin',
    'locale' => 'en',
    'theme' => 'system',
    'skin' => 'neutral',
    'gate' => 'access-panel',
    'superadmin_roles' => ['developer'],
    'auth' => [
        'guard' => null,
    ],
];
```

In this example only users with the `access-panel` ability enter the authenticated panel. `developer` roles pass every internal check. Other keys stay at the package default if the published file is complete; if you publish only a subset, Laravel still merges the package config.

The file published by `chikara:install` contains **every** key. Start from that file.

## Scenarios

### Dedicated admin guard

The application already has a `web` guard for the public site and wants the panel on `admin`.

1. Define the `admin` guard and its user provider in `config/auth.php`.
2. Set `'auth' => ['guard' => 'admin']` in `config/chikara.php`.
3. Users of that provider must have an `email` field. Login still posts `email`.

### Hide the chrome for an embedded back office

The application already has its own shell and wants only Chikara content.

```php
'topbar' => false,
'sidebar' => false,
```

Menu items stay registered. Skin, theme, and the user menu remain in a thin strip. Login still has no bars.

### Restrict who may enter the panel

```php
'gate' => 'access-panel',
```

Register `access-panel` in the application Gate and assign it. Panel superadmin does **not** skip this middleware. See [Permissions](12-permissions.md).

### Company skin and logos

```php
'skin' => 'acme',
'logo' => '/images/logo.svg',
'logo_dark' => '/images/logo-dark.svg',
```

Create `resources/chikara/skins/acme.php` with `light` and `dark`. Operators who already chose a skin keep that choice until they pick another one or clear site storage.

## QA

**I changed the prefix and login is still on `/admin`.**  
Config is cached, or you are opening an old URL. Run `php artisan config:clear` and use the new prefix.

**I set `gate` and nobody can enter.**  
The ability must be registered in the application Gate and assigned to users. Panel superadmin does **not** replace `config('chikara.gate')`: that check uses Laravel `can:` middleware.

**The skin does not change.**  
The browser already has `chikara-skin` in `localStorage`. Pick the skin from the selector, or clear site storage. Also check that assets are published.

**`superadmin_roles` has no effect.**  
The user model must expose `hasRole()`, or the application must rebind `RoleChecker`. Without one of the two, role checks deny. See [Permissions](12-permissions.md).

**The assistant does not appear.**  
`ai.enabled` must be true **and** config must not be cached with the old value. If `ai.permission` is set, the user must have that ability.
