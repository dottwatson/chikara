# Interface

## Layout

The authenticated layout is `chikara::layouts.panel`. It contains:

- name and logo (`config('chikara.name')`, `logo`, `logo_dark`);
- top bar and/or sidebar, when on;
- skin selector, theme selector, user menu;
- content;
- assistant, when on and allowed.

Login, password recovery, and reset use the guest views, without bars.

With top bar and sidebar together, name and logo sit in the left cell, as wide as the sidebar. If the sidebar is off, they return to the top bar. If the top bar is off, they sit at the top of the sidebar.

From `lg` up the sidebar is a column. The button at the top collapses it: icons remain. The choice stays in `localStorage` (`chikara-sidebar-collapsed`). Below `lg` the sidebar is an offcanvas.

Skin select, theme, and avatar sit in the top bar. If the top bar is off and the sidebar is on, they sit at the bottom of the sidebar.

The avatar shows the initials of the name, or of the email when the name is missing. The menu contains account and log out.

## Theme

| Value | Effect |
| --- | --- |
| `light` | Light theme |
| `dark` | Dark theme |
| `system` | Follows `prefers-color-scheme` |

Config: `chikara.theme`. Operator choice: `localStorage.chikara-theme`. The buttons have `data-chikara-theme`.

`data-bs-theme` on the page is only `light` or `dark`, never the string `system`.

## Skin

Full list and PHP palettes: [Configuration](02-configuration.md#skins).

The operator choice lives in `localStorage.chikara-skin`. Changing the skin also changes the bars, not only the content.

## Language

Order:

1. `locale` attribute on the user model, if it exists and has a valid shape;
2. `config('chikara.locale')`, if valid;
3. application locale.

Format: `^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})?$`.

The package includes `en` and `it`. Namespace: `chikara::chikara.{key}`.

To change the texts: `php artisan vendor:publish --tag=chikara-lang`, then edit `lang/vendor/chikara/{locale}/chikara.php`.

Groups: `auth`, `error`, `attachment`, `assistant`. The rest are top-level keys (`save`, `create`, `theme_light`, …).

Dates and numbers without their own `render` follow the locale. `LocaleFormat` formats instants in UTC. The stored value stays in machine format.

## Dashboard

`GET /{prefix}` is `chikara.dashboard`, view `chikara::dashboard`. For a different home, publish the views and replace that Blade, or add a custom route and a menu item.

## Errors in the panel

Under the prefix, 403, 404, and 419 use the views `chikara::errors.403`, `404`, `419`. Ajax or JSON requests receive JSON.

| Code | When |
| --- | --- |
| 401 | Guest on an authenticated route. Ajax: JSON. Otherwise redirect to login |
| 403 | Permission denied |
| 404 | Missing route, record, embed token, or operation |
| 419 | CSRF expired |

## Blade components

Registered:

| Tag | Use |
| --- | --- |
| `<x-chikara.table>` | List. Receives the adapter and includes its view |
| `<x-chikara.action>` | One action |
| `<x-chikara.actions>` | Action group |

In the view namespace:

| Tag | Use |
| --- | --- |
| `<x-chikara::page-heading>` | Page title |
| `<x-chikara::form>` | Form |
| `<x-chikara::form.input>` | Login, password, account input |
| `<x-chikara::form.group>` | Field group |
| `<x-chikara::form.node>` | Layout node |

Publish views only when you must change them: `php artisan vendor:publish --tag=chikara-views`. Files in `resources/views/vendor/chikara` take precedence.

Other views you may override after publishing: `layouts/panel`, `dashboard`, `account`, `auth/*`, `embed/*`, `form/fields/*`, `form/actions`, `attachments/*`, `tables/*`, `errors/*`, `inline-editor/*`.

Each entity owns its Screen pages in `resources/views/{slug}/`. Those files print `$listing`, `$form`, or `$show` and `$actions`.

## Assets

After publish, the manifest is `public/vendor/chikara/manifest.json`.

The layout loads the panel style and script. The DataTables view loads the table style and script. The static table view loads the table script only when the Actions column is shown (delete confirm and `data-chikara-delete`). Login, dashboard, and forms do **not** load DataTables.

The application does not add Chikara entries to its own Vite build. For your own CSS or JS, use the published layout or the application assets.

`Chikara\Support\Assets` resolves published URLs. Useful methods:

| Method | Use |
| --- | --- |
| `Assets::PANEL_STYLE` / `PANEL_SCRIPT` | Panel shell entries |
| `Assets::TABLE_STYLE` / `TABLE_SCRIPT` | DataTables entries |
| `Assets::BOOTSTRAP` | Bootstrap entry used by the `neutral` skin |
| `Assets::skin($name)` | Manifest key of a compiled skin |
| `Assets::url($entry)` | Public URL of one entry |
| `Assets::styles($entry)` / `script($entry)` | Stylesheet and script URLs |
| `Assets::render($entries)` | HTML tags. Adds `nonce` when the container binds a non-empty `csp-nonce` |
| `Assets::flush()` | Drops the in-memory manifest cache |

A missing or invalid manifest throws and tells you to publish `chikara-assets`.

`Chikara\Support\Skin::compiled()` lists compiled names. `choices()` is the selector list. `stylesheets()` is the head swap map for a custom layout.

## List in the browser

The Screen list page is `resources/views/{slug}/index.blade.php`. It prints the listing embed. `chikara::embed.listing` renders `<x-chikara.table>`. A hand-written engine rendered with `Adapter::page()` uses the same listing embed.

Fixed DataTables behavior:

| Option | Value |
| --- | --- |
| server side | yes |
| saved state | yes, until cleared |
| search delay | 400 ms |
| starting length | 25 |
| length menu | 10, 25, 50, 100 |
| ceiling | `tables.max_length` |

Filters, plugins, and settings: [List](05-list.md).

After inserting a table into an Ajax node: `window.chikaraInitTables(root)`.

## Icons

Icons are Tabler. In config and in the APIs pass the name without prefix (`notebook`) or with `ti-`. On the page they become `<i class="ti ti-{name}">`.

## Scenarios

### Custom authenticated page

A reports page must look like the panel.

1. Register the route inside `Chikara::routes()`.
2. Extend `chikara::layouts.panel`.
3. Do not load DataTables unless the page has a table.
4. Authorize the controller. The layout does not check resource permissions.

Select2 and calendars come from the panel layout. A page that does not extend it will miss them.

### Italian panel, English application

Set `'locale' => 'it'` in `config/chikara.php`, or store `locale` on the user. Publish `chikara-lang` only if you need to change the strings.

### Replace the dashboard

Publish `chikara-views` and edit `resources/views/vendor/chikara/dashboard.blade.php`. After a package update, compare your copy with the package view.

### Content Security Policy

Bind `csp-nonce` in the container as a non-empty string. The inline head script of the layout then receives `nonce`. Without the binding, the attribute is absent.

## QA

**The panel has no style.**  
Assets are not published. `php artisan vendor:publish --tag=chikara-assets`.

**I published the views and a package update is not visible.**  
Published views win. Compare them with the package views, or delete the copy if you no longer need the override.

**The language stays English.**  
Set `locale` in config, or the `locale` attribute on the user. Publish `chikara-lang` if you added a language.

**The theme returns to light on every visit.**  
`localStorage` is blocked, or you are opening the panel on another domain/port.

**A custom authenticated page has no Select2 / calendars.**  
It must extend `chikara::layouts.panel` (or load the same panel assets). Do not include DataTables again if the page has no table.
