# Embeds

An embed prints a list or a form: Screen page body, custom view, controller, or Ajax response. Persistence and rules stay those of Create, Edit, and Delete.

`Listing` and `Form` implement `Htmlable`: in Blade print them with `{{ $listing }}` or `{!! $form !!}` / `{{ $form }}`.

Use an embed when the list or the form must sit inside another page (a category detail, a modal, a dashboard widget). The Screen pages print the same embeds in `forScreen()` mode: the index uses `Listing::of(...)->adapter(...)->forScreen($this->listingContext())`, create and edit use `Form::create(...)->forScreen()` and `Form::update(...)->forScreen()`, and show uses `Form::show(...)->forScreen()`. Screen mode keeps inline on the list, sends `rows` without a token, leaves Create and Save on the page `$actions` group, and puts no `_chikara_embed` mark on the form.

## Create the embed class

```sh
php artisan chikara:embed articles list RecentArticles
php artisan chikara:embed articles form ArticleForm
```

| Argument | Values |
| --- | --- |
| `slug` | Slug of a screen already in the directory |
| `type` | `list` or `form` |
| `name` | PHP class name |

If an argument is missing and the terminal is interactive, the command asks for it. It refuses an unknown slug, a type other than `list`/`form`, an invalid name, a screen without a definition, and an existing file.

Files land in `{Definition namespace}/Embed/List/{Name}.php` or `Embed/Form/{Name}.php`.

A generated list class extends `EntityIndex`, implements `scheme`, `order`, `filters`, and `query`, and exposes `listing()` that returns `Embed\Listing::of(...)->context(self::class)`. A generated form class exposes `form()` that returns `Form::create(...)`.

`chikara:embed` requires a registered screen. A hand-written embed may still use a definition that no screen exposes, if that definition overrides `slug()`.

## List

```php
use App\Entities\Article\Definition;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Embed\Listing;

Listing::of(Definition::class)
    ->columns('title', 'published_on')
    ->where('published', true)
    ->actions(false)
    ->adapter(DatatablesAdapter::class);
```

| Method | Default | Effect |
| --- | --- | --- |
| `of($definition)` | required | Definition of the list |
| `context($class)` | Index of the definition | Another `EntityIndex` of the same definition |
| `columns(...$names)` | every column of the context | Limit and order. No name, or a missing name: error |
| `where($column, $operator, $value = null)` | no constraint | Fixed constraint, repeatable. With two arguments the operator is `=` |
| `actions($enabled = true)` | `true` | `false` removes the Actions column and skips row-action hooks |
| `adapter($class)` | `StaticAdapter` | Another adapter, for example `DatatablesAdapter` |
| `forScreen($context)` | — | Screen page mode: Screen URLs, `rows` without a token, inline from that context, Create off the table. Extra `allow` is ignored |
| `with(array $data)` | empty bag | JSON-safe associative payload for `getWith()` on the bound Index and Adapter (see below). A second call merges keys; the later value wins on the same key. Objects, resources, closures, and a non-associative array: `InvalidArgumentException` |
| `allow($permissions, $roles)` | no extra | Permissions and/or roles **in addition** to the `list` gate |
| `fromToken($token)` | — | Rebuilds the list from the token, including the bag. Unreadable or expired token: 404 |
| `toHtml()` | — | HTML of the list. Injects the bag into Index and Adapter for this render (including `forScreen()` on the same request) |

`adapter()` lives on `Chikara\Embed\Listing`, not on `Chikara\Entities\Listing`.

### `where` operators

`=`, `!=`, `<>`, `<`, `>`, `<=`, `>=`, `like`, `not like`

The column is an identifier or `relation.column`. The pattern is `^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$`.

### Adapters

| Adapter | Behavior |
| --- | --- |
| `StaticAdapter` | Rows in the page, at most `tables.max_length`. No Ajax. Row actions use the same `ActionGroup` as DataTables. The Actions header appears only when at least one current row has a visible action |
| `DatatablesAdapter` | Ajax on `{slug}/rows`. Outside `forScreen()`, the request carries `_chikara_embed`. On a Screen page the token is empty and the Screen `list` gate applies. The Actions column follows a probe without a row at column build time |

Outside `forScreen()`, the embed has **no** Create button in the header and the inline pencil does **not** appear. On a Screen page, Create stays on `$actions` and inline follows the Screen context. Detail / Edit / Delete links stay tied to the screen permissions: an extra declaration does not open them for a user who only has the extra permission.

`actions(false)` calls `Adapter::useRowActions(false)`, hides the Actions column, and does not call `EntityIndex::rowActions()` or `Adapter::rowActions()`.

Outside `forScreen()`, the list token lasts 24 hours. The rows request must carry the token generated by that list. The token’s definition must match the screen definition, or the response is 404. On a Screen page the token is empty and `rows` uses the Screen `list` gate.

## Form

```php
use App\Entities\Article\Definition;
use Chikara\Embed\Form;

Form::create(Definition::class)->refresh('#article-list');

Form::update(Definition::class, $id)->refresh('#article-list');

Form::delete(Definition::class, $id);

Form::show(Definition::class, $id);
```

| Method | Effect |
| --- | --- |
| `create($definition)` | Empty form, store action |
| `update($definition, $id)` | Edit form. The gate is `edit` |
| `delete($definition, $id)` | Confirm and permanent delete (`remove()`) |
| `show($definition, $id)` | Read-only. No form |
| `forScreen()` | Screen page body. No mark, no fragment. On `delete`: error |
| `id()` | HTML id of the create or update form, used by the heading save buttons |
| `returns()` | Return URLs of the create or update form |
| `record()` | Loaded row on update or show. Null on create |
| `refresh($selector = '')` | After success in a fragment, CSS selector to refresh. Empty string: reload the current page. On `show`: error. A newline in the selector: error |
| `with(array $data)` | JSON-safe associative payload for `getWith()` on Create, Edit, Delete, and Show during this embed (see below). Merge rules and rejection rules match `Listing::with()` |
| `allow($permissions, $roles)` | Same rules as the list, in addition to the operation gate |

If the definition does not expose the operation, the embed throws instead of an empty page.

Outside `forScreen()`, create, update, and delete put the hidden field `_chikara_embed` on the form (encrypted mark, 24 hours). Show does not. On a Screen page, create and update render `chikara::embed.screen-form` with no mark and no fragment.

The delete embed always calls permanent delete, not archive. A list-row Delete link may still point at `soft-delete` when the model uses soft deletes and the gate allows it.

## Context bag (`with()` / `getWith()`)

Use `with()` on `Chikara\Embed\Listing` or `Chikara\Embed\Form` when Index, Adapter, Create, Edit, Delete, or Show must know **why** the embed was opened (for example to tweak `scheme()`, `rowActions()`, or validation) without putting that data in the URL.

**Write (builders).**

- `Listing::with(array $data): static`
- `Form::with(array $data): static`
- Accept only a serializable associative array: scalars, `null`, and nested arrays (JSON-safe). Reject objects, resources, closures, non-finite floats, list-shaped top-level arrays, and non-string keys with `InvalidArgumentException`.
- A second `with()` merges keys; the later value wins on the same key.

**Read (receivers).**

- `Chikara\EntityContext::getWith(): Illuminate\Support\Collection`
- `Chikara\Tables\Adapter::getWith(): Illuminate\Support\Collection`
- Always returns a `Collection`. When `with()` was never called and no bag was bound for this request, the collection is empty.
- App code reads the bag with `getWith()` only. Do **not** decrypt `Chikara\Embed\Constraint` or `Chikara\Embed\Sign`; internal `useWith()` stays package-only.

**Transport.**

| Carrier | Field | Rules |
| --- | --- | --- |
| List token | `Chikara\Embed\Constraint` in `_chikara_embed` on rows (and readable from query or POST) | Payload includes optional `with`. Actions column placement is not in the token; it comes from adapter and Index `settings()` (`actions` → `tail` or `head`). Leftover `actionsAtStart` or `perRowActions` keys on old tokens are ignored (still decrypts). Malformed `with`: 404. `Listing::fromToken()` restores the bag |
| Form mark | `Chikara\Embed\Sign` in hidden `_chikara_embed` on create, update, delete embeds | Same `with` rules. Show embed has **no** mark |

**Where the bag is bound.**

| Moment | Effect |
| --- | --- |
| `Listing::toHtml()` | `Adapter::useWith()` and the bound `EntityIndex` see the bag for that HTML render, including `forScreen()` on the same request |
| DataTables `rows` with a list token | Index and Adapter share the same bag; `EntityIndex::rowActions()` and `Adapter::rowActions()` may call `$this->getWith()` |
| `actions(false)` | Still skips row actions (and their hooks); the bag does not re-enable them |
| `Form::toHtml()` | Create, Edit, Delete, and Show contexts used for that render |
| Embed `store` / `update` / `delete` | `persist()`, `remove()`, and `archive()` bind the bag from the request Sign before `scheme()` / validation / save. Controllers keep calling `persist($request)` unchanged |
| Fragment validation 422 | `restoreWith()` from the Sign on the POST |
| Relation lookup | Bag from the Sign in the query before reading Create/Edit `scheme()` |
| Attachment URLs | Form Sign on the query; authorization or render that reads form `scheme()` sees the bound bag |

**Limits.**

- Screen DataTables `rows` without a list token: `getWith()` stays empty on that Ajax request.
- Screen form POST without a Sign: inject the bag on the `forScreen()` render of that page; `persist()` without a Sign sees an empty collection.
- Show embed: no Sign; the bag exists only for that render request.
- DataTables inline: `EntityEdit::writeAttribute()` binds from a list token only when `_chikara_embed` is already on the inline request (query or body). The default Screen inline PATCH does not send the token, so `getWith()` is empty unless you add the token yourself. Embed listings keep `inlineUrl` null, so they do not offer inline.

## Extra declaration

```php
Listing::of(Definition::class)
    ->allowAny(['articles_preview'], ['editor']);
```

`Listing` and `Form` declare the same Allowable checks used everywhere else:

| Method | Check |
| --- | --- |
| `allowAny($permissions, $roles)` | OR of the named permissions and roles |
| `allowAll($permissions, $roles)` | Every named permission and every named role |
| `allowUntil($permissions, $roles)` | `allowUntil()` on those names |
| `isSuperadmin()` | Panel superadmin |

Rules for the three list methods:

- at least one permission or one role is required;
- a string becomes a one-item list;
- `null` or an empty array on one side: that side is absent;
- empty string or a non-string item: error;
- names are trimmed; duplicates are removed;
- the last extra declaration replaces the previous one;
- on authorization the caller uses `Allowable` with the stored method;
- panel superadmin passes `allowAny()`, `allowAll()`, and `allowUntil()`.

The extra declaration **adds** a way in. It does not replace `canList` for the menu, the index, or `rows` without a token.

| Context | Without extra declaration | With extra declaration |
| --- | --- | --- |
| List HTML | `list` only | `list` **or** the declared check |
| `rows` without token | `list` only | `list` only |
| `rows` with token without declaration | `list` only | `list` only |
| `rows` with token with declaration | — | `list` **or** the declared check |
| Form HTML | operation gate | gate **or** the declared check |
| store / update / delete | operation gate | gate **or** a mark consistent with the declaration |
| GET create / edit / show | gate | the mark in the query is ignored |

A user who passes **only** thanks to the extra declaration sees the embed, and does not get the menu, the index, or `canList`.

The same mark can authorize attachment Ajax and relation search for that embed form.

## Fragment

Embed forms submit with Ajax. Useful marks if you build your own client:

| Mark | Value | Use |
| --- | --- | --- |
| `_chikara_fragment` or header `X-Chikara-Fragment` | `1` | Response without a full redirect |
| `_chikara_check` or header `X-Chikara-Check` | `1` | Validation only. Success: `{"valid": true}` and header `X-Chikara-Valid: 1` |
| `_chikara_refresh` | string | Present after `refresh()`. Empty: reload the page |
| `_chikara_listing` | token | Regenerates the list HTML in the selector |

Failed validation in a fragment: HTTP 422 and the form HTML with errors. When the POST carries a consistent form Sign, the regenerated HTML also restores the extra `allow` declaration and the `with()` bag from that Sign. Success without `refresh()`: `{"ok": true}`; if the form sits in a `.modal`, the script closes it. Success with `refresh()`: the selector to update, or the listing HTML when `_chikara_listing` is set. A reload uses `{"reload": true}`.

Without a fragment (normal submit) the full-page redirect stays.

After an HTML update, call `window.chikaraInitTables(root)` if you inserted a table by hand. The panel JS already does that on embed refreshes.

## Definition without a screen

An embed list may use a definition that no Screen exposes. In that case:

```php
public function slug(): string
{
    return 'article-rows';
}
```

Without a Screen and without `slug()`, the definition has no route name.

If no Screen exists for the model, `OperationGate` lets a named definition through without the list check. If at least one Screen exists for that model, `list` on one of those screens is required.

## Scenarios

### Short static list on a category page

```php
$listing = Listing::of(Definition::class)
    ->where('category_id', $category->id)
    ->columns('title', 'published_on')
    ->actions(false);
```

```blade
<div id="article-list">{!! $listing !!}</div>
```

Default adapter: static. No Ajax, no filters.

### DataTables embed that must page

```php
$listing = Listing::of(Definition::class)
    ->where('category_id', $category->id)
    ->adapter(DatatablesAdapter::class);
```

The rows request must include `_chikara_embed`. Without the token, only `canList` is accepted.

### Create form in a modal that refreshes the list

```php
Form::create(Definition::class)->refresh('#article-list');
```

The list embed must sit in a node with id `article-list`. If it is DataTables, that node must contain `[data-chikara-listing]`.

### Reviewer who must not see the menu

```php
Listing::of(Definition::class)
    ->allowAny(roles: ['reviewer']);
```

The reviewer sees that embed list. They do not get the index, the menu, or `rows` without a token. Row links stay on the screen `can*` methods.

### Read-only record inside another page

```php
{!! Form::show(Definition::class, $article->id) !!}
```

`refresh()` is not allowed on show.

## QA

**The embed list is 403.**  
Without an extra declaration, `canList` is required. With one, the user must pass the gate **or** the declared Allowable check.

**DataTables rows of the embed are 403.**  
Outside `forScreen()`, the `rows` request must carry the `_chikara_embed` token generated by that list. Without the token only `canList` applies. A Screen page sends `rows` without a token.

**Expired token: 404.**  
The token lasts 24 hours. Reload the page that prints the embed.

**`refresh()` on show throws.**  
Show has no refresh. Use it only on create, update, delete.

**After save in a modal the list does not update.**  
Call `refresh('#selector')` and make sure the node exists. For DataTables the selector must contain `[data-chikara-listing]`.

**`allowAny()` throws “requires at least one permission or role”.**  
Pass at least one non-empty name.

**Edit links are missing even with an extra declaration.**  
That is intended: row links follow the screen `can*` methods.

**`chikara:embed` says the screen is unknown.**  
The slug must already be in the directory. Create the entity first, or run `chikara:refresh`.
