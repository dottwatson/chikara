# Chikara user manual

Read the [source vs. documentation audit](00-source-audit.md) for known differences between the existing chapters and the current package.

## Proposed contents

The [Quickstart](quickstart.md) is the new draft. The other links point to the topic chapters. Those chapters describe Screen pages in `resources/views/{slug}/` and the listing and form embeds in `forScreen()` mode.

1. **What Chikara is and what you need.** A Laravel admin panel for Eloquent resources; package requirements, numeric record IDs, and what the app still owns. See [Installation](01-installation.md#requirements).
2. **Installation and initial configuration.** Composer, publishing routes and assets, migrations, guard, and first login. See [Installation](01-installation.md), [Configuration](02-configuration.md), and [Authentication](14-authentication.md).
3. **[Quickstart: Your first CRUD in 5 minutes](quickstart.md).** Create an Articles screen, grant access to one user, and try create, read, update, and delete. See also [Scenarios](19-scenarios.md).
4. **Core concepts and architecture.** Follow a request from route and entity directory to screen, controller, definition, operation, and Eloquent model. Explain where generated forms validate and distinguish that flow from Laravel Form Requests in custom controllers. See [Entities](03-entities.md), [Definition](04-definition.md), [Lists](05-list.md), [Forms](06-form.md), and [Detail and delete](07-detail-and-delete.md).
5. **Advanced customization.** Change views, translations, layout, and menu; add actions, persistence hooks, attachments, and embeds; configure permissions and the optional assistant. See [Customization](18-customization.md), [Interface](13-interface.md), [Menu](10-menu.md), [Actions](11-actions.md), [Forms](06-form.md), [Attachments](08-attachments.md), [Embeds](09-embeds.md), [Permissions](12-permissions.md), and [Assistant](15-assistant.md).
6. **Troubleshooting.** Diagnose missing assets, login failures, 403/404 responses, and out-of-sync routes or entity definitions. See [FAQ](20-faq.md).
7. **Quick reference.** Artisan commands, common config keys, route and ability names, and key public APIs. See [Commands](16-commands.md), [Configuration](02-configuration.md), and [Public APIs](17-api.md).

This manual lives in `manual/`. `php artisan chikara:man` opens the same files in the terminal: pick a file, then a caption, and view it with nested captions.
