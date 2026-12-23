# Chikara API and route reference

Use this page to look up package entry points, classes, route names, and status codes. Feature-specific parameter tables live with the corresponding usage examples.

## Package entry point

```php
use Chikara\Chikara;

Chikara::routes();
```

In the panel route file, this registers package and entity routes. The optional closure runs inside the authenticated group, before entity route registration.

| `Chikara\Chikara` method | Input and default | Documented result |
| --- | --- | --- |
| `routes(?Closure $resources = null): void` | Optional route-registration closure | Registers the panel and directory-backed resources |
| `packageRouteNames(): array` | None | Package route names; assistant included only when enabled |
| `menu(Closure $define): void` | Callback that receives a `Menu` | Registers menu additions |
| `flush()` | None | Clears the menu registry |
| `topbarEnabled()`, `sidebarEnabled()` | None | Bar enabled state; null config means on |
| `topbarItems()`, `sidebarItems()`, `menuItems()` | None | Resolved menu items; `menuItems()` aliases the top bar |
| `guardName()` | None | Configured guard name or `null` for the default |
| `aiEnabled()`, `aiPermission()`, `aiAllowed()` | None | Assistant enablement, configured permission, and current user access |
| `logDebug`, `logInfo`, `logWarning`, `logError` | `string\|\Stringable $message`, `array $context = []` | Return `void`; write to the `chikara` channel at the named level |
| `log(string\|\Stringable $message, array $context = []): void` | Message required; optional context | Writes at the configured channel level |

`packageRouteNames()` includes login, password, dashboard, account, relation lookup, and attachment names. See [configuration](configuration.md) for the corresponding defaults.

## Public classes and method tables

### Screens, definitions, and context

| Class or contract | Purpose / methods |
| --- | --- |
| `Chikara\Http\Entities\Screen`, `EntityScreen` | [Screen methods and identity](resources.md#configure-the-screen), [authorization methods](permissions.md#grant-screen-abilities) |
| `Chikara\EntityDefinition` | `scheme()` is required; `scopeRecords($query)` defaults to no constraint; `attachments()` defaults to `[]`; `slug()` normally comes from the screen; `labelColumn()` reads `$label`; `isSoftDelete()` detects `SoftDeletes`; `table()` returns the model table; `attachmentTypes()` returns validated slot classes |
| `Chikara\EntityIndex`, `EntityCreate`, `EntityEdit`, `EntityShow`, `EntityDelete` | [Linked operations](resources.md#linked-operations); [list](lists.md) and [form, show, delete](forms.md) usage |
| `Chikara\EntityContext` | Shared operation behavior; `find()` applies record scope, `layout()` and `formView()` are overridable, `getWith()` reads the embed bag |
| `Chikara\Entities\EntityBlueprint`, `EntityBlueprintAttribute` | [Blueprint and attribute methods](resources.md#describe-the-data) |
| `Chikara\Entities\EntitiesDescriptor` | Reads and writes the directory; see [directory methods](#directory-methods). Prefer `chikara:entity` or `chikara:refresh` for normal usage. |

| Lookup | Input | Result |
| --- | --- | --- |
| `Screens::find(string $slug): ?string` | Slug | Screen class or `null` |
| `Screens::forDefinition(string $definition): ?string` | Definition class | First matching screen in directory order or `null` |
| `Screens::forModel(string $model): array` | Model class | List of matching screen classes |
| `Screens::map(): array` | None | Directory-backed slug map; throws if the directory is missing or different definitions claim the same model |
| `Screens::discover(): array` | None | Instance method: map of discovered slugs to screen classes from `chikara.screens`, used by `chikara:refresh` |
| `Screens::flush(): void` | None | Instance method: clears the cached map |
| `EntityDefinition::findForModel(string $model): ?static` | Model class | Registered definition instance if compatible with the called class; otherwise `null` |
| `EntityDefinition::forModel(string $model): static` | Model class | Same lookup, but throws when no compatible instance exists |

`Screens` is `Chikara\Http\Entities\Screens`; resolve it from the container for instance methods. The first three lookups are static.

### Directory methods

| `EntitiesDescriptor` method | Result |
| --- | --- |
| `path(): string` | Configured path or `bootstrap/chikara-entities.php` in the application |
| `read(): array` | Validated entries keyed by slug; throws when the file is absent or invalid |
| `all(): array` | Same validated map, or `[]` if the file is absent |
| `write(array $entries): void` | Validates and replaces the full directory, sorting by slug |
| `get(string $slug): ?array` | One entry, `null` when the slug or file is absent |
| `describe(string $slug): ?EntityEntry` | One `Chikara\Entities\EntityEntry` value object, or `null` |
| `put(string $slug, array $entry): void` | Validates and writes one entry, creating the file if missing |
| `forget(string $slug): void` | Removes the entry if present |
| `flush(): void` | Clears the parsed entry cache |

### Lists and forms

| Class or contract | Purpose / methods |
| --- | --- |
| `Chikara\Entities\Listing`, `Column`, `Filters`, `Filter` | [Column and filter methods](lists.md); distinct from the listing embed |
| `Chikara\Entities\AttributeField`, `Form`, `FormLayout`, `FormOperation` | [Fields and layouts](forms.md#choose-and-arrange-form-fields); `FormOperation` cases `Create`, `Update` |
| `Chikara\Form\Field` | [Read-only display](forms.md#show-a-record) |
| `Chikara\Http\Controllers\EntityController` | `rows()`, `inlineRecord()`, `tableAdapter()`, `headerActions()`, `listingContext()`, `indexHeading()`, `showHeading($id)`, `createHeading($form)`, `editHeading($form)`; the app supplies `index()` |
| `Chikara\Tables\Adapter`, `StaticAdapter` | `page()` renders the listing embed for a hand-written engine; `getWith()` returns the bound bag; [adapter setup](lists.md#adapters-and-hand-written-engines) |
| `Chikara\DataTables\DatatablesAdapter`, `InlineEditor` | [DataTables configuration](lists.md#control-paging-plugins-and-export) and [inline editors](lists.md#inline-editing) |
| `Chikara\Http\Lists\Engine` | `table(Context $context): array` builds the payload; `page(Context $context): View\|Responsable` returns the page body |
| `Chikara\Http\Lists\ServesRows` | `rows(Request $request): Responsable` serves Ajax rows |
| `Chikara\Http\Lists\EditsCells` | `saveCell(Request $request, Model $model): Responsable` saves a cell |

`Context` is `Chikara\Http\Lists\Context`. `Request` is `Illuminate\Http\Request`, `Model` is `Illuminate\Database\Eloquent\Model`, `View` is `Illuminate\View\View`, and `Responsable` is `Illuminate\Contracts\Support\Responsable`.

The `Chikara\Entities\Form` constructor stores the required `FormOperation $operation`, `string $action`, `string $method`, and attribute array. Optional fields are `?FormLayout $layout = null`, `?Model $model = null`, `array $returns = []`, `string $view = 'chikara::form'`, and `?string $attachmentDraft = null`.

| `Chikara\Entities\Form` method | Result |
| --- | --- |
| `enctype(): ?string` | `multipart/form-data` for a file field; otherwise `null` |
| `fieldView(EntityBlueprintAttribute $attribute): string` | Blade view for the attribute control |
| `tree(): FormLayout` | Form layout with the attributes placed |

### Access, UI, and attachments

| Class or contract | Purpose / methods |
| --- | --- |
| `Chikara\Support\Access`, `Allowable`, `OperationGate`, `AclAdapter`, `GateAclAdapter`, `SpatieAclAdapter` | [Ability, role, and operation checks](permissions.md) |
| `Chikara\Actions\Action`, `ActionGroup`, `ActionLayout` | [Action builders, factories, and groups](navigation.md#build-an-action) |
| `Chikara\Menu\Menu`, `MenuGroup`, `MenuLink` | [Programmatic menu API](navigation.md#register-links-in-a-provider) |
| `Chikara\Embed\Listing`, `Form` | [Embed methods, tokens, and fragment flags](embeds.md) |
| `Chikara\EntityAttachment`, `Chikara\Attachments\AttachmentScheme`, `SchemeRelation`, `AttachmentOutcome`, `AttachmentRecord` | [Slots, metadata, outcomes, and hooks](attachments.md) |
| `Chikara\Ai\Contracts\Profile`, `Chikara\Ai\DefaultProfile` | [Assistant profile contract](assistant.md#supply-a-custom-profile) |
| `Chikara\Support\LocaleFormat::present($kind, $value, $decimals = 0)` | Locale-formatted `date`, `datetime`, `time`, `integer`, or `decimal`, including use inside column renderers |
| `Chikara\Support\TableLimit::cap()`, `page($length)` | Row ceiling and normalized page length |
| `Chikara\Support\Assets`, `Skin` | [Published asset and skin helpers](customization.md#assets-and-browser-integration) |
| `Chikara\Logging\Channel::NAME` | `chikara` |

`AttachmentRecord` is the Eloquent model for `entity_attachments`. Its relation methods are `attachable(): MorphTo` for the owning model and `references(): HasMany` for its metadata references.

## Helpers

The package does not autoload `src/helpers.php`. To use these helpers, add that file to the application's Composer `autoload.files`, then run `composer dump-autoload`.

### `is_falsy($value)`

Returns true for `null`, a trimmed empty string, empty array, empty collection, `false`, `0`, `0.0`, `"0"`, `"false"`, `"off"`, or `"no"` (including case and space variants). `"1"`, `1`, `"true"`, `"on"`, `"yes"`, and other values are not falsy.

### `pipe($value)`

Queues application steps and runs them only at `get()`:

```php
$result = pipe($article)
    ->then(function ($article) {
        $article->touch();

        return $article;
    })
    ->withTransaction()
    ->catch(function ($exception) {
        report($exception);
    })
    ->get();
```

| Method | Input or default | Result |
| --- | --- | --- |
| `then($pipe)` | One-parameter closure, callable, or class name | Closure receives the value and passes on its return. Other callable takes `($value, $next)`; a class resolves from the container and uses `handle`. |
| `thenIf($condition, $pipe)` | Condition (may be a closure) and step | Runs the step only when true |
| `withTransaction()` | None | Wraps `get()` in a transaction |
| `catch($callback)` | Callback | Called instead of rethrowing a step exception |
| `get()` | None | Runs steps and returns the value |

## Routes

Paths below are relative to the configured panel prefix (`/admin` by default). For resources, `articles` is the example slug.

### Panel and authentication routes

| Method and relative path | Name |
| --- | --- |
| `GET /` | `chikara.dashboard` |
| `GET /login` | `chikara.login` |
| `POST /login` | `chikara.login.store` |
| `POST /logout` | `chikara.logout` |
| `GET /password/forgot` | `chikara.password.request` |
| `POST /password/forgot` | `chikara.password.email` |
| `GET /password/reset/{token}` | `chikara.password.reset` |
| `POST /password/reset` | `chikara.password.update` |
| `GET /account` | `chikara.account` |
| `PUT /account` | `chikara.account.update` |
| `GET /relations/{screen}/{column}` | `chikara.relations` |

### Resource routes

| Method and relative path | Route name | Operation |
| --- | --- | --- |
| `GET`, `POST /articles/rows` | `chikara.articles.rows` | List rows |
| `GET /articles` | `chikara.articles.index` | List page |
| `GET /articles/create` | `chikara.articles.create` | Create form |
| `POST /articles/store` | `chikara.articles.store` | Store |
| `GET /articles/edit/{id}` | `chikara.articles.edit` | Edit form |
| `PUT`, `PATCH /articles/update/{id}` | `chikara.articles.update` | Update |
| `PATCH /articles/inline/{id}` | `chikara.articles.inline` | Inline |
| `DELETE /articles/soft-delete/{id}` | `chikara.articles.soft-delete` | Archive; registered when Delete is enabled and directory `soft_deletes` is true. The handler requires `SoftDeletes`. |
| `DELETE /articles/delete/{id}` | `chikara.articles.delete` | Permanent delete |
| `GET /articles/show/{id}` | `chikara.articles.show` | Detail |

Fixed paths such as `create` and `rows` are registered before id paths. `{id}` accepts integers only, and the controller looks up the primary key without implicit model binding. See [abilities](permissions.md#grant-screen-abilities).

### Attachment routes

| Method and relative path | Name |
| --- | --- |
| `POST /attachments/{draft}` | `chikara.attachments.upload` |
| `PUT /attachments/{draft}/order` | `chikara.attachments.order` |
| `PATCH /attachments/{draft}/items/{item}` | `chikara.attachments.meta` |
| `DELETE /attachments/{draft}/items/{item}` | `chikara.attachments.destroy` |
| `GET /attachments/{draft}/items/{item}` | `chikara.attachments.download` |
| `GET /attachments/files/{attachment}` | `chikara.attachments.file` |

### Assistant routes

| Method and relative path | Name | Operation |
| --- | --- | --- |
| `GET /ai/conversations` | `chikara.ai.conversations.index` | List conversations |
| `GET /ai/conversations/{conversation}` | `chikara.ai.conversations.show` | Show a conversation |
| `DELETE /ai/conversations/{conversation}` | `chikara.ai.conversations.destroy` | Delete a conversation |
| `POST /ai/messages` | `chikara.ai.messages.store` | Send a message; Laravel `throttle:30,1` |
| `GET /ai/files/{file}` | `chikara.ai.files.download` | Download a generated file |

`{conversation}` and `{file}` must be UUIDs. The assistant routes exist only when enabled and apply the assistant authorization middleware.

## Status codes

| Code | Documented cases |
| --- | --- |
| 401 | Guest Ajax or JSON request to an authenticated route; ordinary browser requests redirect to login |
| 403 | Entry or operation permission denied |
| 404 | Missing or unavailable route, operation or record; non-numeric id; unreadable, expired, or mismatched embed token; assistant data owned by another user |
| 419 | CSRF/session token expired |
| 422 | Fragment validation, rejected return URL (not the same origin), or typically an attachment upload failure |
| 429 | Laravel rate limiter on the assistant message endpoint |

Panel 403/404/419 pages use `chikara::errors.403`, `chikara::errors.404`, and `chikara::errors.419`; Ajax or JSON requests use JSON. For response details, see [fragment submits](embeds.md#submit-and-refresh-a-fragment) and [upload responses](attachments.md#read-upload-responses).

## Hooks and browser events

| Surface | Hooks or events |
| --- | --- |
| Create/Edit | `afterValidation`, `beforeSave`, `afterSave`; [signature and order](forms.md#validate-and-save) |
| Delete | `beforeDelete`, `afterDelete`; no package delete event, application Eloquent observers still apply |
| Attachment slot | `process`, `stored`, `deleting`; [options](attachments.md#slot-options-and-file-processing) |
| Index/adapter | `rowActions(ActionGroup $actions, ?object $row = null): void`; [call order](navigation.md#row-actions) |
| Inline editor in browser | `chikara-inline-open`, `chikara-inline-sync`, `chikara-inline-close`; value element uses `data-chikara-editor-input` |

The editor events bubble from the table cell for `inline()` or the modal/offcanvas pane for those surfaces. `event.detail` carries `name`, `label`, `pane`, `input` (the value element or `null`), and `value`. `open` fires after the control receives its initial value, `sync` fires before the client reads the submitted value, and `close` fires when the surface is released. The close event uses an empty label; for the inline surface, the input may already have been detached when the event is delivered.

See the [Artisan command reference](commands.md) for CLI arguments and [update workflow](troubleshooting.md#update-the-package) for maintenance.
