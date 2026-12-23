# Chikara documentation

Chikara is a Laravel admin panel for Eloquent resources with numeric primary keys. Use it to build an authenticated back office with lists, forms, and record actions while keeping models, authorization rules, and application logic in your Laravel app.

## What the package provides

Chikara supplies the panel layout, sign-in and account pages, a resource scaffolder, and reusable list and form components. It also provides menus, attachments, embeds, and an optional assistant. The application owns its domain tables, users and sessions, permission assignments, and resource-specific rules.

The package declares PHP `^8.3` and Laravel `^13.0`. Your application's Composer lock may impose a newer PHP requirement. Permissions use Laravel Gate; a separate role or permission package is optional. See the [installation requirements](quickstart.md#prerequisites).

## How a resource fits together

1. `Chikara::routes()` reads the generated [entity directory](resources.md#register-and-discover-screens) to register routes for active operations. It does not scan for screens at runtime.
2. The screen identifies the resource by slug and model and supplies labels and authorization checks. The controller handles the request and builds the page.
3. The definition declares attributes, relations, record scope, and attachment slots. Operation classes use it to configure the list, forms, detail, and delete behavior.
4. The application's Eloquent model handles table mapping, fillable attributes, casts, and relations. Application controllers and Blade views own the generated screen pages.

## Reading order

### Set up the panel

- [Quickstart](quickstart.md): install from GitHub, scaffold Articles, try all four CRUD operations, and give the IDE assistant the Chikara skill.
- [Configuration and sign-in](configuration.md): defaults, environment variables, skins, guards, account behavior, and session handling.

### Build and secure resources

- [Resources and data definitions](resources.md): screens, scaffolding, directory, blueprint, and record scope.
- [Lists and inline editing](lists.md): query, columns, search, filters, sorting, paging, and adapters.
- [Forms, detail, and deletion](forms.md): controls, validation, persistence hooks, record display, and archive.
- [Permissions](permissions.md): operation checks, roles, custom routes, and panel-wide access.

### Extend the panel

- [Attachments](attachments.md): slots, metadata, uploads, processing, and downloads.
- [Embeds](embeds.md): lists and forms in custom pages or Ajax fragments.
- [Menus and actions](navigation.md): config menus, programmatic links, and row and heading actions.
- [Panel customization](customization.md): Blade overrides, translations, assets, and extension points.
- [Assistant](assistant.md): setup, profiles, operator limits, and access.

### Diagnose and look up behavior

- [Maintenance and troubleshooting](troubleshooting.md): diagnostics, common errors, and package updates.
- [Artisan commands](commands.md): command names, arguments, effects, and limitations.
- [API and route reference](reference.md): documented classes, signatures, routes, status codes, and links to detailed method tables.
