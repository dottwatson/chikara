# Chikara

Chikara is a Laravel admin panel for Eloquent resources with numeric primary keys. It provides an authenticated back office with lists, forms, and record actions, while models, authorization rules, and application logic stay in the Laravel app.

The package supplies the panel layout, sign-in and account pages, a resource scaffolder, and reusable list and form components. It also provides menus, attachments, embeds, and an optional assistant. The application owns its domain tables, users and sessions, permission assignments, and resource-specific rules.

## Requirements

| Requirement | Value |
| --- | --- |
| PHP | `^8.3` |
| Laravel | `^13.0`, with an `APP_KEY`, users, and sessions |
| Database | Working connection; resource primary keys must be numeric |

Permissions go through an ACL adapter. The default adapter uses Laravel Gate for abilities and `hasRole()` for roles. A separate role or permission package is optional. `SpatieAclAdapter` is available when `spatie/laravel-permission` is installed.

## Install

Chikara is installed from GitHub. Composer does not find the package on Packagist, so register the repository first, then require it from the Laravel application root:

```sh
composer config repositories.chikara vcs https://github.com/dottwatson/chikara.git
composer require dottwatson/chikara:dev-main --no-interaction
```

The repository has no release tags yet, so `dev-main` is the version to require. Composer discovers `Chikara\ChikaraServiceProvider`; no manual registration is needed.

Then set up the panel:

```sh
php artisan chikara:install
```

The installer creates missing configuration, route, menu, `app/Acl/AclAdapter.php`, and `bootstrap/chikara-entities.php` files, publishes the compiled frontend from `dist/`, and copies the Laravel AI conversation migrations when they are absent. `laravel/ai` publishes those files and does not load them. The entity directory starts as an empty `return [];`.

On an interactive terminal, install then checks the required tables, including `agent_conversations` and `agent_conversation_messages`, offers `php artisan migrate` when they are missing, and offers the first account when the users table is empty. `--no-interaction` skips those prompts. `--dry-run` prints the plan and writes nothing.

After a real install, the command runs `chikara:doctor` on the same terminal. `/admin/login` is the sign-in page.

The install stub returns `true` from `superadmin()`, so every signed-in user currently bypasses panel role and permission checks. Restrict that method before production. `chikara:doctor` reports an adapter that accepts ten random users as superadmin.

To scaffold the first resource:

```sh
php artisan chikara:entity create
```

Useful checks after a code change:

```sh
php artisan chikara:doctor
php artisan chikara:man
```

`chikara:man` opens this package documentation in the terminal.

## Permissions

`config('chikara.acl')` must name a class that extends `Chikara\Support\AclAdapter`. The adapter answers one role, one permission, and the superadmin check. A missing role or permission is a denial.

Built-in `GateAclAdapter` and `SpatieAclAdapter` deny superadmin. The application adapter decides who bypasses later panel role and permission checks. Panel superadmin does not skip the optional entry `gate` or a screen `can*()` override that returns `false`.

`php artisan chikara:permissions` lists the ability names for registered screens. The application assigns those abilities.

## Languages

The panel ships strings for Arabic, Bulgarian, Czech, Danish, German, Greek, English, Spanish, Finnish, French, Hindi, Croatian, Hungarian, Indonesian, Italian, Japanese, Korean, Norwegian Bokmål, Dutch, Polish, Portuguese, Brazilian Portuguese, Romanian, Russian, Slovak, Swedish, Turkish, Ukrainian, and Simplified Chinese.

Set `chikara.locale` or the user's `locale` attribute to select a language. A regional tag such as `fr_FR` uses the language file when a region file is absent. Publish the files with `php artisan vendor:publish --tag=chikara-lang` to override them in `lang/vendor/chikara/{locale}/chikara.php`.

## IDE skills

The package ships Agent Skills at `resources/boost/skills/chikara-development/` and `resources/boost/skills/chikara-package/`. Each skill is a directory with `SKILL.md` and `references/manual.md`, which maps tasks to `user-manual/` pages. The same trees are also published under `.agents/skills`, `.claude/skills`, `.cursor/skills`, and `.github/skills` for package checkouts.

If the application uses Laravel Boost, run `php artisan boost:update` and include `dottwatson/chikara` so the IDE assistant receives those skills. These IDE skills are separate from the optional panel assistant.

## Commands

| Command | Purpose |
| --- | --- |
| `chikara:install` | Publish panel files, copy assistant migrations, check tables, run doctor |
| `chikara:entity` | Create, edit, list, or remove a resource |
| `chikara:refresh` | Rebuild the entity directory from screen classes |
| `chikara:permissions` | List screen ability names |
| `chikara:doctor` | Check routes, screens, SoftDeletes, and the ACL adapter |
| `chikara:embed` | Generate a reusable list or form class |
| `chikara:inline-editor` | Generate a custom inline editor |
| `chikara:man` | Open the user manual in the terminal |

## Documentation

Start from the [user manual](user-manual/index.md).

- [Quickstart](user-manual/quickstart.md): install from GitHub, scaffold Articles, and try CRUD
- [Configuration and sign-in](user-manual/configuration.md)
- [Resources and data definitions](user-manual/resources.md)
- [Lists and inline editing](user-manual/lists.md)
- [Forms, detail, and deletion](user-manual/forms.md)
- [Permissions](user-manual/permissions.md)
- [Attachments](user-manual/attachments.md)
- [Embeds](user-manual/embeds.md)
- [Menus and actions](user-manual/navigation.md)
- [Panel customization](user-manual/customization.md)
- [Assistant](user-manual/assistant.md)
- [Maintenance and troubleshooting](user-manual/troubleshooting.md)
- [Artisan commands](user-manual/commands.md)
- [API and route reference](user-manual/reference.md)

## License

MIT. See [LICENSE](LICENSE).
