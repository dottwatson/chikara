# Maintain and troubleshoot Chikara

Start with route registration, directory consistency, and the panel log. For a first installation, follow the [quickstart](quickstart.md) before diagnosing a resource.

## Diagnose the application

```sh
php artisan chikara:doctor
php artisan chikara:entity list
php artisan route:list --name=chikara
```

`chikara:install` runs `doctor` at the end of a real install. `doctor` checks registered routes, directory/class consistency, soft-delete setup, and an ACL adapter whose `superadmin()` accepts ten random users. The entity list shows the directory's slugs, models, and operations. `php artisan about` includes the Chikara prefix, guard, and log level after installation. Check `storage/logs/chikara.log` when the package channel is enabled, or `storage/logs/laravel.log` for exceptions. A custom [`logging.channels.chikara`](configuration.md#logging-and-attachments) may use a different destination.

### Package code and local verification

The service provider and routing entry point are in `src/`. Commands and scaffold logic are in `src/Console/`, while `stubs/` holds the installer templates. HTTP code is under `src/Http/`; attachments, embeds, and adapters have their own namespaces. Blade and frontend sources are under `resources/`, translations under `lang/`, and compiled assets under `dist/`. See the [API map](reference.md) and [customization guide](customization.md) before modifying a package surface for an application-specific need.

Run package tests from the Chikara checkout with its Composer dependencies, including dev dependencies, installed:

```sh
vendor/bin/phpunit
vendor/bin/phpunit tests/EmbedWithTest.php
```

The package uses PHPUnit 12 and Orchestra Testbench 11. `phpunit.xml` bootstraps the package autoloader and selects SQLite `:memory:`; enable PDO SQLite for the PHP CLI used to run the suite. Feature tests extending `Chikara\Tests\TestCase` boot the package provider, create a temporary entity directory, and use a fake asset manifest. You do not need a host application database or a Vite build for those tests.

For frontend source changes, run `npm run build` in the package checkout after installing its JS dependencies. The Vite build produces the package assets that the host app publishes.

## Common failures

### Installation and assets

| Symptom | Check or fix |
| --- | --- |
| Login returns 404 | Check the prefix, `routes/chikara.php` include, and the `Chikara::routes()` call. |
| Missing styles, scripts, or Vite manifest error | Publish `chikara-assets` from a checkout with `dist/`. Check `public/vendor/chikara/manifest.json`; don't add Chikara entries to the app's Vite build. |
| Installer leaves existing config untouched | Expected. Compare the published config with the package copy; use `--force` only if you intend to overwrite the published file. |
| Missing attachment tables | Run `php artisan migrate`; the package loads its own migration. |
| Missing assistant conversation tables | Run `php artisan chikara:install` so the Laravel AI migrations are copied, then `php artisan migrate`. `laravel/ai` does not load those migrations on its own. |
| Composer rejects PHP or Laravel | Compare the [requirements](quickstart.md#prerequisites) and the application lock. |
| IDE assistant does not use the Chikara skills | Confirm `vendor/dottwatson/chikara/resources/boost/skills/chikara-development/SKILL.md` exists, then run `php artisan boost:update` and include `dottwatson/chikara`. See [IDE assistant skill](quickstart.md#ide-assistant-skill). |
| Old prefix still in use | Clear config cache and use the new prefix. |

### Directory, routes, and records

| Symptom | Check or fix |
| --- | --- |
| `doctor` reports duplicate routes | Check for a second `Chikara::routes()` call, include, or manually declared entity routes. |
| Screen is missing after hand-written changes | Ensure it implements `Screen` and is in discovery paths, then run `chikara:refresh` followed by `chikara:doctor`. |
| Resource URL is 404 | Check prefix, slug, directory, and active operations. A disabled or missing Show operation does not provide a detail page. |
| Existing record is 404 | Check numeric primary key, `scopeRecords()`, and whether it is soft-deleted. |
| List is empty but records exist | Check `scopeRecords()` and `Index::query()` for restrictive constraints. |
| Delete archives or archive gives 404 | Check the [`SoftDeletes` trait and permissions](forms.md#delete-or-archive). |
| Permissions command errors instead of listing | Missing directory is a read error; create or refresh it. An existing empty directory produces no rows. |

### Authentication and authorization

| Symptom | Check or fix |
| --- | --- |
| Correct credentials fail | Check `chikara.auth.guard`, `config/auth.php`, and the provider's `email` field. |
| Sign-in returns to sign-in | Check session cookie, domain, `APP_URL`, and `SESSION_DOMAIN`; the prefix must be reachable on the same host. |
| Too many attempts or wrong reset destination | Wait for the 60-second limiter; successful reset-email sends count. Verify that `Chikara::routes()` registers the reset URL. |
| Account change rejected | Email and password changes require `current_password`; a new password must be confirmed and satisfy app rules. |
| Every resource returns 403 | Register and grant the [screen abilities](permissions.md#grant-screen-abilities). For roles, check `hasRole()` or the configured [ACL adapter](permissions.md#replace-the-acl-adapter). |
| Superadmin still gets panel-wide 403 | The entry gate is Laravel `can:`. Assign its ability or leave `gate` unset and use screen permissions. |
| `doctor` reports that `superadmin()` accepted 10 random users | The install stub, or another open adapter, still treats every sampled user as superadmin. Restrict `superadmin()` in the configured ACL adapter. |
| Menu hidden but URL works, or vice versa | Review the [menu checks](navigation.md#visibility) separately from route authorization. |

### Lists and forms

| Symptom | Check or fix |
| --- | --- |
| Global search misses a column | Set `searchable()` on that column. |
| Filters are missing | Check the plugin, visible columns, and DataTables adapter. A relation filter needs its choices map. |
| Wrong row ceiling | Check `tables.max_length`; `length=-1` uses the ceiling, not all rows. |
| Pencil missing | Verify Inline is on, `canInline`, `editor()`, and that Edit includes a manageable attribute. |
| Inline save 404 | Check editor availability, record scope, and `$fillable`. |
| `MassAssignmentException` | Add saved fields to `$fillable`. Check that the operation includes the attribute and it is manageable if no change gets saved. |
| Unique rejects an unchanged value | Verify Edit loads the correct record with a numeric id. |
| Relation renders as text or search is empty | Check `belongsTo()`, the registered definition/label, field type, and scope. A one-letter term is treated as empty. |
| Field loses choices or layout placement | Apply `setting('choices', ...)` after setting the type and use the exact attribute name in layouts. |
| Save/delete goes to the list | Check the selected after-save action, target route, and same-origin return value. |
| Detail shows ids or hides boards | Default relation display is the stored id; use custom fields for resolved text. A Show layout with no `attachment()` nodes hides all boards. |

### Embeds and files

| Symptom | Check or fix |
| --- | --- |
| Embed 403 | Check the operation gate and any extra declaration on the same builder instance. |
| Rows 403 or token 404 | Check that the generated token is sent outside screen mode, matches the registered screen's definition, and is readable and less than 24 hours old. Reload the page to renew it. |
| Modal saves, but list does not refresh | Check `refresh('#selector')`, the target node, and `[data-chikara-listing]` for DataTables. |
| MIME rejected or chunk too large | Check allowed MIME types, including after `process()`, and the configured chunk size and PHP upload limits. |
| Files stay in draft | Save the full form and check for a failed save. Inline writes don't promote attachments. |
| File has no public URL | Check `storage:link` for the public disk. Use `chikara.attachments.file` for authorized permanent download. |

### Assistant and interface

| Symptom | Check or fix |
| --- | --- |
| Button missing or route 403 | Check `ai.enabled`, `ai.permission`, and cached config. |
| Provider replies fail | Check credentials and `config/ai.php`. |
| Spreadsheet import or file generation reports a missing class | Check Composer installed `openspout/openspout` for spreadsheet support and `dompdf/dompdf` for PDF generation. Both are runtime requirements declared by the package. |
| Generated download 404 | Only the generating user may download it; check the file UUID. |
| Locale or theme does not apply | Check user locale before panel/app locale. Browser skin and theme selections take precedence over defaults. Check `localStorage` and host/port. |
| Update not visible in overridden views | Published copies take precedence; compare with the current package view. |
| Select2 or calendars missing | Extend `chikara::layouts.panel` or load the same panel assets. |

## Update the package

```sh
composer update dottwatson/chikara
php artisan vendor:publish --tag=chikara-assets --force
php artisan chikara:doctor
```

After updating, compare your published `config/chikara.php`, view overrides, and translations with the new package copies. Run `php artisan migrate` if the package adds migrations. Check [the row-action signature](navigation.md#row-actions) if you override it, and do not rely on legacy token keys to position the Actions column.

This is a checkout-level update checklist, not a version-by-version migration guide. In particular, keep the current row-action override signature and republish the built assets after frontend changes.
