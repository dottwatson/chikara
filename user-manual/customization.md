# Customize the panel without patching the package

Use application Blade views, translation files, controllers, and adapters to change the panel's presentation or behavior. For global defaults, start with [Configuration](configuration.md).

## Extend the panel layout

### Add an authenticated page

```php
Chikara::routes(function (): void {
    Route::get('reports', ReportController::class)->name('admin.reports');
});
```

In the existing `routes/chikara.php` registration, add the route to the closure. Use `Chikara\Chikara` and your application's `ReportController`. Extend `chikara::layouts.panel` in the view to receive the panel style, script, Select2, and calendars.

> **Caution:** The authenticated group does not grant resource access. [Authorize the controller](permissions.md#protect-a-custom-route) as needed. Custom route names are free; `chikara.*` names belong to the package and resources.

### Panel structure

The authenticated layout shows the name/logo, configured bars, skin/theme choices, user menu, content, and optional assistant. Login, recovery, and reset use guest views. With both bars on, branding sits over the sidebar; with only one bar, branding moves to that bar.

At `lg` and above, the sidebar is a column and can collapse to icons (`chikara-sidebar-collapsed` in `localStorage`); below `lg` it is an offcanvas. Selectors and the avatar are normally in the top bar and move to the bottom of the sidebar if only that bar is shown. The avatar uses initials from the name, or email when name is missing. Its menu includes Account and Log out.

## Override views and translations

### Views and custom fields

```sh
php artisan vendor:publish --tag=chikara-views
```

Published views under `resources/views/vendor/chikara` override package views. To change only one screen, edit its pages under `resources/views/{slug}/` instead. For example, publish and edit `dashboard.blade.php` to replace the home page.

| Target | Override point |
| --- | --- |
| Layout and dashboard | `layouts/panel`, `dashboard`; add application CSS in `layouts/panel.blade.php` or load it from a view composer |
| Authentication and account | `auth/*`, `account` |
| Screen list, form, detail wrapper | `embed/listing`, `embed/screen-form`, `embed/show` |
| Field control and form actions | `form/fields/{type}`, `form/actions` |
| File card and boards | `attachments/*` or per-slot `itemView()` |
| Form body | Operation `formView()`; default `chikara::form` |
| Other presentation | `tables/*`, `errors/*`, `inline-editor/*` |

Set `->field('stars')` on an attribute in Create or Edit and create `form/fields/stars.blade.php` under the published vendor views. The type resolves to `chikara::form.fields.stars`. For example, render a numeric control for an integer rating:

```blade
<x-chikara::form.input
    type="number"
    :name="$attribute->name"
    :label="$attribute->field()->caption()"
    :value="$value"
    :required="! $attribute->field()->allowsEmpty()"
    min="1"
    max="5"
/>
```

The field view receives `$attribute`, an `EntityBlueprintAttribute`, and `$value`, which prefers old input and falls back to the field's resolved model or default value. The shared input component shows validation errors by attribute name. Browser limits do not enforce server rules; declare `min:1` and `max:5` with `validate()` on the integer attribute for this example.

Published overrides remain after package upgrades. Compare maintained copies with the package version if behavior or markup changes.

### Blade components

| Component | Purpose |
| --- | --- |
| `x-chikara.table` | Includes a list adapter's view |
| `x-chikara.action`, `x-chikara.actions` | Single `action` or action `group` |
| `x-chikara::page-heading` | Page title |
| `x-chikara::form` | Form |
| `x-chikara::form.input` | Auth/account input: `name`, `label`, `type` (default `text`), `value`, `required` |
| `x-chikara::form.group`, `x-chikara::form.node` | Field group or layout node |

Icons are Tabler names such as `notebook`, optionally prefixed `ti-`.

### Translations

```sh
php artisan vendor:publish --tag=chikara-lang
```

The package ships panel strings for `ar`, `bg`, `cs`, `da`, `de`, `el`, `en`, `es`, `fi`, `fr`, `hi`, `hr`, `hu`, `id`, `it`, `ja`, `ko`, `nb`, `nl`, `pl`, `pt`, `pt_BR`, `ro`, `ru`, `sk`, `sv`, `tr`, `uk`, and `zh_CN`. A regional tag such as `fr_FR` uses the language file when a region file is absent. Arabic sets `dir="rtl"` on the panel document. DataTables, column filters, and Select2 follow the same locale.

Edit or copy a shipped file to `lang/vendor/chikara/{locale}/chikara.php`. Set `chikara.locale` or the user's `locale` attribute to select a language. The namespace is `chikara::chikara.{key}`; grouped keys include `auth`, `error`, `attachment`, `assistant`, and `table`, with keys such as `save` and `create` at the top level.

## Assets and browser integration

Panel and table assets come from `public/vendor/chikara/manifest.json`; don't add Chikara entries to the application's Vite build. The layout loads panel assets. DataTables loads table assets, and the static view loads the table script only when the Actions column is shown. Login, the dashboard, and ordinary forms do not load DataTables.

```javascript
window.chikaraInitTables(root)
```

Call this after inserting a table manually into an Ajax container. Embed refresh already initializes its own replacements.

| Helper | Effect |
| --- | --- |
| `Assets::PANEL_STYLE`, `PANEL_SCRIPT`, `TABLE_STYLE`, `TABLE_SCRIPT`, `BOOTSTRAP` | Manifest entry constants |
| `Assets::skin($name)` | Compiled skin manifest key |
| `Assets::url($entry)`, `styles($entry)`, `script($entry)` | Public asset URLs |
| `Assets::render($entries)` | Renders HTML tags, adding a nonce if configured |
| `Assets::flush()` | Clears the in-memory manifest cache |
| `Skin::compiled()`, `choices()`, `stylesheets()` | Compiled skins, selector choices, and head swap map |

To pass a CSP nonce, bind `csp-nonce` in the container as a non-empty string. The layout puts it on the inline head script; without the binding, the attribute is absent.

## Choose a behavior extension point

- For one resource, edit the application's screen, generated controller methods, or [operation classes](resources.md). Use [form and delete hooks](forms.md) for transactional application logic.
- For list behavior, prefer [Index configuration](lists.md). Use a controller's `tableAdapter()` for one adapter override or `Screen::listing()` for an alternative engine. Use [a custom editor](commands.md#chikarainline-editor) when the default editor is insufficient.
- For a custom sidebar link or toolbar button, use [Menus and actions](navigation.md). For an independent role or permission store, set [`chikara.acl`](permissions.md#replace-the-acl-adapter).
- For shared middleware, add entries through [`chikara.middleware`](configuration.md#identity-and-access). For package logging, define `logging.channels.chikara` or use the package defaults, then call, for example, `Chikara::logInfo('...')`.

Config does not change the `email` login field, numeric route ids, package route names, embed token lifetime, login throttle, or assistant message rate limit. See [maintenance and troubleshooting](troubleshooting.md) for diagnostics and upgrade checks.
