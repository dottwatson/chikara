# Embed lists and forms in other pages

Embed a list or form in a custom page, dashboard, or modal while reusing the definition and operations. Generated [screen pages](resources.md#assemble-screen-pages) also use embeds, in `forScreen()` mode.

## Generate an embed class

```sh
php artisan chikara:embed articles list RecentArticles
php artisan chikara:embed articles form ArticleForm
```

The generated list class extends `EntityIndex`, implements `scheme`, `order`, `filters`, and `query`, and exposes `listing()` returning `Embed\Listing::of(...)->context(self::class)`. A generated form exposes `form()` returning `Form::create(...)`. See [command arguments](commands.md#chikaraembed).

## Render a list

```php
use App\Entities\Article\Definition;
use Chikara\Embed\Listing;

$listing = Listing::of(Definition::class)
    ->where('category_id', $category->id)
    ->columns('title', 'published_on')
    ->actions(false);
```

In the view, print `{{ $listing }}`; the builder implements `Htmlable`. This example renders a short static list for the category, with no row actions.

| Method | Input | Default / effect |
| --- | --- | --- |
| `of($definition)` | Required definition class | Starts the list |
| `context($class)` | `EntityIndex` of the same definition | Defaults to the definition's Index |
| `columns(...$names)` | One or more valid column identifiers | All context columns by default. An empty selection or invalid identifier throws at configuration time; a valid identifier absent from the list throws at render time. |
| `where($column, $operator, $value = null)` | Column, operator, value; two arguments imply `=` | No fixed constraint by default; repeatable |
| `actions($enabled = true)` | bool | `false` hides the column and skips both row-action hooks |
| `adapter($class)` | Adapter class-string | Defaults to `StaticAdapter` |
| `forScreen($context)` | Screen listing context | Uses screen URLs, inline context and tokenless `rows`; clears a declaration set earlier |
| `fromToken($token)` | List token | Restores the list and bag; unreadable or expired token returns 404 |
| `toHtml()` | No arguments | Returns rendered HTML and injects the context bag for this render |

`where()` supports `=`, `!=`, `<>`, `<`, `>`, `<=`, `>=`, `like`, and `not like`. Its column matches `^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$`, allowing a direct column or `relation.column`.

### Enable DataTables paging

```php
$listing = Listing::of(Definition::class)
    ->where('category_id', $category->id)
    ->adapter(DatatablesAdapter::class);
```

Import `Chikara\DataTables\DatatablesAdapter`. Static embeds render up to `tables.max_length` without Ajax. DataTables requests the registered `{slug}/rows` route; outside `forScreen()` it includes `_chikara_embed`, a list token valid for 24 hours. The token must name the exact definition returned by the screen; a mismatch is 404.

Outside `forScreen()` there is no inline pencil or heading Create button. Row links follow screen permissions. On a screen, the token is empty, the screen's list gate applies, and the Create action lives in the page heading.

## Render a form

```php
use App\Entities\Article\Definition;
use Chikara\Embed\Form;

$form = Form::create(Definition::class)->refresh('#article-list');
```

Print `{{ $form }}` in Blade. Place the listing inside a node matching `#article-list`; for DataTables it must contain `[data-chikara-listing]`.

| Method | Input | Default / effect |
| --- | --- | --- |
| `create($definition)` | Definition class required | Empty store form |
| `update($definition, $id)` | Definition and id required | Edit form, protected by edit |
| `delete($definition, $id)` | Definition and id required | Confirmation and permanent delete, not archive |
| `show($definition, $id)` | Definition and id required | Read-only display, no form |
| `forScreen()` | No arguments | Screen body without mark or fragment; throws on delete |
| `id()`, `returns()`, `record()` | No arguments | HTML form id, return URLs for create/update, and record for update/show (`null` on create) |
| `refresh($selector = '')` | CSS selector, no newlines | After fragment success refresh the selector; empty means reload. Throws on Show. |

An unavailable operation throws. Outside `forScreen()`, create, update and delete send `_chikara_embed` as an encrypted form mark valid for 24 hours; Show has no mark.

## Carry application context

```php
$listing->with(['category_id' => $category->id]);
```

Read it in Index or Adapter code with `$this->getWith()`. The same builder method is available on forms, where Create, Edit, Delete, and Show can read the bag. `with(array $data): static` accepts an empty array or an associative array with string keys. Values may be JSON-safe scalars, `null`, or nested arrays (including lists). A second call merges top-level keys; last value wins. Objects, resources, closures, non-finite floats, and non-empty top-level lists are rejected with `InvalidArgumentException`. `getWith(): Illuminate\Support\Collection` returns an empty collection when no bag is bound.

| Request or phase | Where the bag is available |
| --- | --- |
| Initial HTML | Bound to list Index and Adapter or form operation, including same-request screen rendering |
| DataTables rows with list token | Index and Adapter share the restored bag, including both row-action hooks |
| Marked store, update, or delete | Bound before scheme, validation, and save; fragment 422 restores it |
| Marked relation and attachment requests | Available to code reading the form scheme |
| Screen rows or POST without a token/mark | Empty on that request |
| Show embed | Render only |
| Inline PATCH | Restored only if a list token is supplied; normal screen inline does not send one, and non-screen embeds do not offer inline |

Use `getWith()`; `useWith()`, `Constraint`, and `Sign` are internal. Malformed token `with` data yields 404. The `actions` position comes from resolved adapter/Index settings; legacy `actionsAtStart` and `perRowActions` token keys are ignored.

## Grant embed-only access

```php
Listing::of(Definition::class)->allowAny(roles: ['reviewer']);
```

This opens the embed to reviewers without granting the index, menu, tokenless rows, or screen row links. A declaration gives an alternative authorization path for the embed, not an additional mandatory check.

| Declaration | Inputs | Check |
| --- | --- | --- |
| `allowAny($permissions, $roles)` | At least one permission or role | Any named ability or role |
| `allowAll($permissions, $roles)` | At least one permission or role | All named abilities and roles |
| `allowUntil($permissions, $roles)` | At least one permission or role | `Allowable::allowUntil()` on the declared names |
| `isSuperadmin()` | No arguments | Panel superadmin |

On both embed builders, the permission and role arguments are `string|array|null` and each defaults to `null`. Strings become single-item lists; null or empty arrays omit a side. Empty strings and non-string entries error; names are trimmed and deduplicated. Last declaration wins. There is no `allow()` alias. For screen mode, use the screen permissions and leave extra declarations off.

| Context | Authorization |
| --- | --- |
| List HTML | List gate, or the builder's extra declaration |
| Rows with matching list token | List gate, or the token's extra declaration when present |
| Rows without token | List gate only |
| Form HTML | Operation gate, or the declared extra check |
| Store, update, delete | Operation gate, or the extra check carried by a mark matching the definition, operation, and record id |
| Screen GET create, edit, show | Screen gate; query marks are ignored |

The matching form mark may also authorize relation search and attachment Ajax, but does not open permanent file download.

### Use a definition without a screen

```php
public function slug(): string
{
    return 'article-rows';
}
```

A manually embedded static list can name its unregistered definition this way. It uses the [model-level fallback](permissions.md#protect-a-custom-route), not an owning screen's per-operation checks. Overriding `slug()` does not register routes. Rendering an Ajax list with no named rows route throws `InvalidArgumentException`; if the route exists but its screen returns a different definition, the rows request returns 404. A writable form embed still needs the named persistence route for its operation.

## Submit and refresh a fragment

| Request field or header | Value | Effect |
| --- | --- | --- |
| `_chikara_fragment` or `X-Chikara-Fragment` | `1` | Response without full-page redirect |
| `_chikara_check` or `X-Chikara-Check` | `1` | With fragment mode enabled, checks without writing. Success `{"valid": true}`, header `X-Chikara-Valid: 1`. |
| `_chikara_refresh` | Selector or empty | Refresh the selector, or reload the page |
| `_chikara_listing` | Listing token | Regenerate list HTML in the selector |

Failed fragment validation returns HTTP 422 and form HTML with errors. A matching form mark restores the `with()` bag and extra allow declaration. Without refresh, success returns `{"ok": true}` and the client closes an enclosing `.modal`. A non-empty selector yields `X-Chikara-Refresh` and returns `{"refresh":"#selector"}` or listing HTML if the submit carries a list token. An empty selector returns `{"reload": true}` with `X-Chikara-Reload: 1`. Without a fragment, the ordinary redirect remains.

After manually inserting a table into an Ajax node, call `window.chikaraInitTables(root)`. The panel already does this for embed refreshes.
