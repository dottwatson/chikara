# Public APIs

Reference of the classes the application calls. Usage detail lives in the topic chapters.

## `Chikara\Chikara`

| Method | Effect |
| --- | --- |
| `routes($closure = null)` | Registers panel routes, runs the closure in the authenticated group, then entity routes |
| `menu($closure)` | Passes a `Menu` to the closure |
| `flush()` | Clears the menu registry |
| `topbarEnabled()` / `sidebarEnabled()` | Bar state. `null` config means on |
| `topbarItems()` / `sidebarItems()` / `menuItems()` | Resolved items. `menuItems()` is an alias of the top bar |
| `guardName()` | Configured guard, or `null` |
| `packageRouteNames()` | Package route names; assistant included only when on |
| `aiEnabled()` / `aiPermission()` / `aiAllowed()` | Assistant state |
| `logDebug` / `logInfo` / `logWarning` / `logError` | Write to the `chikara` channel |
| `log($message, $context = [])` | Channel level |

Package route names include login, password, dashboard, account, `chikara.relations`, and the six `chikara.attachments.*` names. Assistant names are added only when `ai.enabled` is true.

## Access, gate, checkers

See [Permissions](12-permissions.md).

- `Chikara\Support\Access`
- `Chikara\Support\Allowable`
- `Chikara\Support\OperationGate`
- `Chikara\Support\RoleChecker`

## Screen and definition

- `Chikara\Http\Entities\Screen`
- `Chikara\Http\Entities\EntityScreen`
- `Chikara\EntityDefinition`
- `Chikara\EntityIndex`
- `Chikara\EntityCreate`
- `Chikara\EntityEdit`
- `Chikara\EntityShow`
- `Chikara\EntityDelete`
- `Chikara\EntityContext`
- `Chikara\EntityAttachment`

Runtime lookup:

| Method | Effect |
| --- | --- |
| `Screens::find($slug)` | Screen class, or `null` |
| `Screens::forDefinition($definition)` | Screen that exposes that definition |
| `Screens::forModel($model)` | List of Screens of that model |
| `EntityDefinition::findForModel($model)` | Registered definition, or `null` |
| `EntityDefinition::forModel($model)` | Registered definition, or error |

`Screens::discover()` serves `chikara:refresh`. At runtime the panel reads the directory.

`EntityContext` is the shared base of Index, Create, Edit, Show, and Delete: `find()` applies `scopeRecords()`, save redirects stay on the same host, `layout()` and `formView()` are overridable.

## Blueprint, list, form

- `Chikara\Entities\EntityBlueprint`
- `Chikara\Entities\EntityBlueprintAttribute`
- `Chikara\Entities\AttributeField`
- `Chikara\Entities\Listing` — columns of an Index. No `adapter()` method
- `Chikara\Entities\Column`
- `Chikara\Entities\Filters`
- `Chikara\Entities\Filter`
- `Chikara\Entities\Form`
- `Chikara\Entities\FormLayout`
- `Chikara\Entities\FormOperation` (`Create`, `Update`)
- `Chikara\Form\Field` (read-only detail)

## HTTP list

- `Chikara\Http\Controllers\EntityController` — `rows()`, `inlineRecord()`, `tableAdapter()`, `headerActions()`, `listingContext()`, `indexHeading()`, `showHeading()`, `createHeading()`, `editHeading()`. Application index controllers write `index()`.
- `Chikara\Tables\Adapter` — `page()` renders `chikara::embed.listing` for a hand-written engine
- `Chikara\Tables\StaticAdapter`
- `Chikara\DataTables\DatatablesAdapter`
- `Chikara\DataTables\InlineEditor`
- `Chikara\Http\Lists\Engine`
- `Chikara\Http\Lists\ServesRows`
- `Chikara\Http\Lists\EditsCells`

## Actions, menu, embeds, attachments

- `Chikara\Actions\Action`
- `Chikara\Actions\ActionGroup`
- `Chikara\Actions\ActionLayout`
- `Chikara\Menu\Menu`
- `Chikara\Menu\MenuGroup`
- `Chikara\Menu\MenuLink`
- `Chikara\Embed\Listing` — `adapter()`, `forScreen()`, `with()`, `allowAny()`, `allowAll()`, `allowUntil()`, `isSuperadmin()`, `where()`, `columns()`
- `Chikara\Embed\Form` — `forScreen()`, `with()`, `id()`, `returns()`, `record()`
- `Chikara\EntityContext` — `getWith()` (embed bag on Index, Create, Edit, Delete, Show)
- `Chikara\Tables\Adapter` — `getWith()` (embed bag on the list adapter)
- `Chikara\Attachments\AttachmentScheme`
- `Chikara\Attachments\SchemeRelation`
- `Chikara\Attachments\AttachmentOutcome`
- `Chikara\Attachments\AttachmentRecord`

## Assistant

- `Chikara\Ai\Contracts\Profile`
- `Chikara\Ai\DefaultProfile`

## Support

| Class | Use for the developer |
| --- | --- |
| `Chikara\Support\LocaleFormat::present($kind, $value, $decimals = 0)` | Locale format inside a `render` |
| `Chikara\Support\TableLimit::cap()` / `page($length)` | Row ceiling and page length |
| `Chikara\Support\Assets` | URLs of published assets |
| `Chikara\Support\Skin::compiled()` / `choices()` | Skin names |
| `Chikara\Logging\Channel::NAME` | Channel name: `chikara` |

## Helpers

Available only if the application autoloads the package `helpers.php`.

### `is_falsy($value)`

True for: `null`, empty string after trim, empty array, empty collection, `false`, `0`, `0.0`, `"0"`, `"false"`, `"off"`, `"no"` (also with spaces and capitals). `"1"`, `1`, `"true"`, `"on"`, `"yes"`, and other values are not falsy.

### `pipe($value)`

Queue of steps. Steps run only at `get()`.

```php
$result = pipe($article)
    ->then(function ($article) {
        $article->touch();

        return $article;
    })
    ->thenIf($notify, function ($article) {
        // ...
        return $article;
    })
    ->withTransaction()
    ->catch(function ($exception) {
        report($exception);
    })
    ->get();
```

| Method | Effect |
| --- | --- |
| `then($pipe)` | Adds a step. One-parameter closure: receives the value and the return is passed on. Other callable: `($value, $next)`. Class name: resolved from the container, method `handle` |
| `thenIf($condition, $pipe)` | Step only when the condition is true. The condition may be a closure |
| `withTransaction()` | `get()` wraps everything in a transaction |
| `catch($callback)` | If a step throws, calls the callback instead of rethrowing |
| `get()` | Runs and returns the value |

## Directory

`Chikara\Entities\EntitiesDescriptor` is the only writer of the directory file. The application usually does not call it: use `chikara:entity` and `chikara:refresh`. Public methods include `path`, `read`, `all`, `write`, `get`, `put`, `forget`.

## QA

**`pipe` is not defined.**  
Add the helper file to the application Composer autoload.

**`Screens::find` is null after creating the classes.**  
The directory entry is missing. `chikara:refresh`.

**`forModel` throws.**  
No definition is registered for that model. The Screen must declare `definition()` and sit in the directory.
