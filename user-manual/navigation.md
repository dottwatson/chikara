# Build menus and page actions

Menus help operators reach screens; actions put commands in a page heading or list row. Neither replaces [route authorization](permissions.md#protect-a-custom-route).

## Define a menu in configuration

Put ordered lists in `config/menu/top.php` and `config/menu/sidebar.php`. Laravel exposes them as `menu.top` and `menu.sidebar`. The files are independent; `config:cache` accepts entries expressed with strings and `::class`.

```php
use App\Entities\ArticleEntity;

return [
    [
        'label' => 'Articles',
        'icon' => 'article',
        'children' => [
            ['screen' => ArticleEntity::class, 'action' => 'index', 'label' => 'List'],
            ['screen' => ArticleEntity::class, 'action' => 'create', 'label' => 'Add', 'roles' => ['editor']],
        ],
    ],
    ['divider' => 'System'],
    ['label' => 'Dashboard', 'route' => 'chikara.dashboard'],
];
```

| Key | Type or values | Required | Effect |
| --- | --- | --- | --- |
| `label` | text | Item or group | Visible caption |
| `icon` | Tabler name, with optional `ti-` | No | Icon; a child without one uses `point`, a top-level sidebar item uses its first letter |
| `children` | list | Group | Turns the item into a group; incompatible with link destinations |
| `route`, `url`, `screen` | Named route, `http`/`https` URL, or `EntityScreen` class | One per link | Selects its destination |
| `action` | `index` or `create` | With `screen` | Chooses the screen route |
| `permission`, `roles` | Ability; role string or list | No | Additional visibility checks |
| `divider` | `true` or non-empty string | Divider only | Line or section title; cannot carry other keys |

Same-label groups merge on one bar; the first keeps the icon and permissions, children are merged, and same labels on different bars remain independent. Config entries use file order and children have order `0`. Dividers between visible items are kept; edge or isolated dividers are removed, and consecutive ones collapse to the later divider.

### Visibility

An index link needs `canList()` and a create link needs `canCreate()`, even if no additional checks are configured. `permission` uses `Allowable::allowAny()` and `roles` accepts any named role; when both are present the item must pass both checks. A group with no visible children is omitted. Panel superadmin passes extra role and permission checks. Disabled bars hide items without unregistering them.

## Generated and programmatic menus

The installer puts `Pannello` in the sidebar for `chikara.dashboard`. Entity create/edit maintains a top-menu block between `// @chikara:menu-begin {slug}` and `// @chikara:menu-end {slug}`, with `Elenco` and `Aggiungi` as applicable. You can rename the labels. If you move screen references outside the markers, `remove` does not rewrite the file.

### Register links in a provider

```php
use App\Entities\ArticleEntity;
use Chikara\Chikara;
use Chikara\Menu\Menu;

Chikara::menu(function (Menu $menu): void {
    $menu->group('Articles', 2)
        ->icon('article')
        ->position('both')
        ->list(ArticleEntity::class, 'List', 'list', 1)
        ->create(ArticleEntity::class, 'Add', 'plus', 2, null, ['editor']);

    $menu->divider('System', 'sidebar');
    $menu->link('Dashboard', route('chikara.dashboard'))
        ->position('sidebar')
        ->permission('view_dashboard');
});
```

This registers an ordered group on both bars and shows the dashboard link in the sidebar only to users who pass `view_dashboard`. It does not change authorization for the dashboard route.

| Surface | Method | Inputs / defaults |
| --- | --- | --- |
| `Menu` | `group($label, $order = 0)` | Opens a group |
| `Menu` | `link($label, $url)`, `external($label, $url)` | A link can use a URL string or closure; `external()` is for external links |
| `Menu` | `divider($caption = null, $position = 'topbar')` | Line or titled divider |
| `MenuGroup` / `MenuLink` | `icon($name)`, `position($position)`, `order($order)` | Tabler name; `topbar`, `sidebar`, or `both`; lower integer sorts first |
| `MenuGroup` / `MenuLink` | `permission($ability)`, `roles($roles)` | Extra ability and OR across roles |
| `MenuLink` | `when($closure)` | Must return exactly `true`; replaces the previous `when`, including the one set by `roles()` |
| `MenuGroup` | `link($label, $url)`, `divider($caption = null)` | Child URL link or divider |
| `MenuGroup` | `list()` and `create()` | Screen, label, icon, order, permission, roles |

`when()` is for links only. For example, `->when(fn (): bool => now()->isWeekday())` displays a link on weekdays. `Chikara::topbarItems()`, `sidebarItems()`, and `menuItems()` return filtered, sorted items; `menuItems()` aliases the top bar. The provider clears the registry with `Chikara::flush()` at boot.

## Build an action

```php
use Chikara\Actions\Action;

$preview = (new Action)
    ->name('preview')
    ->label('Preview')
    ->icon('eye')
    ->url('/articles/__ID__/preview')
    ->ability('preview_article')
    ->blank(true);
```

In a row, this renders a Preview link in a new tab; `__ID__` becomes the row key. Protect the preview route separately.

| Method | Input or default | Effect |
| --- | --- | --- |
| `label($text)`, `icon($name)` | Text and Tabler name | At least one must be set or `render()` throws |
| `url($url)` | Non-empty string | Destination |
| `method($method)` | `GET` or `DELETE` | Other methods throw; use a form or dedicated route for POST |
| `ability($name)` | String or `null` | Null means no extra check; empty string throws |
| `blank($on)`, `outline($on)` | bool | Open in new tab, or use `btn-outline-secondary` for a heading button |
| `name($name)` | String or `null` | Supports removal by name; label is not a removal key |
| `visible(): bool` | No arguments | Uses the current panel user's ability check; an action without an ability is visible |
| `render(?string $id = null, bool $header = false, bool $menu = false): string` | Optional row id and render flags | Renders HTML; `header` is for the page heading and `menu` is for a dropdown item |

The setters read with no argument and set and return the action with an argument. Factories `create`, `show`, `edit`, `delete`, and `cancel` take `($url, $ability = null)`. `delete()` sets `DELETE`; `cancel()` uses a secondary outline. `save($formId, $choices)` binds the submit button to a form; choices are `index`, `stay`, and `create`.

### Group actions

| `ActionGroup` method | Input or result |
| --- | --- |
| `layout($layout)` | `ActionLayout::Gap` (default, spaced), `Group` (joined buttons), `Dropdown` |
| `label($text)` | Non-empty label; required to render a visible dropdown group |
| `add(...$items)`, `prepend(...$items)` | Actions or nested groups |
| `actions()` | Items in the group |
| `remove($target)` | Searches recursively by action name; removes by object identity only among direct items |
| `hasVisible(): bool` | Whether any visible action remains |
| `render(?string $id = null, bool $header = false, bool $joined = false, bool $start = false): string` | Renders the group. `start` aligns row actions to the start; headings stay at the end. |

Cycles, duplicate names, and duplicate objects throw. `ActionGroup` is `Htmlable`; print `$actions` in the page view or use the [registered components](customization.md#blade-components).

### Row actions

Override `rowActions()` in the resource's `Index` to change the default group. Import `Action`, `ActionGroup`, and `ActionLayout` from `Chikara\Actions`. This example assumes the application provides the Duplicate route.

```php
public function rowActions(ActionGroup $actions, ?object $row = null): void
{
    $actions->layout(ActionLayout::Dropdown)->label('More');
    $actions->remove('show');
    $actions->prepend(
        (new Action)->name('duplicate')->label('Duplicate')->icon('copy')->url('/articles/__ID__/duplicate')
    );
}
```

Order of execution: default `show`, `edit`, and `delete` when routes and permissions allow; then the bound `EntityIndex::rowActions()`; then the concrete adapter's protected `rowActions()`. Both hooks receive the same group and record, with a new group per row. Set `actions` to `head` or `tail` in [list settings](lists.md#control-paging-plugins-and-export); there's no positioning method on `Listing`.

Static tables omit the Actions column if no current row has a visible action. DataTables probes once with `$row = null`, so an action added only for real records can be hidden along with the entire column. Row buttons use Tabler icons and `btn btn-sm btn-outline-secondary`, with `btn-outline-danger` for Delete. Delete is a CSRF-protected POST form with `_method=DELETE` and `data-chikara-delete`; static tables add `return` with the current URL, set `data-chikara-confirm`, and load the table script when the column is shown. `Listing::actions(false)` or `Adapter::useRowActions(false)` skips both hooks.

> **Breaking:** The signature includes `?object $row = null` on both Index and Adapter. An override accepting only `ActionGroup $actions` is incompatible with the current parent declaration. Use `protected` on the adapter override.

### Heading actions

```php
protected function headerActions(): array
{
    return [
        (new Action)
            ->label('Export')
            ->icon('download')
            ->url(route('articles.export'))
            ->ability('articles_export'),
    ];
}
```

In the index controller, `$this->indexHeading()` combines these actions with Create when its route and permission exist. Modify the returned group to add or remove items; do not re-declare Create in `headerActions()`. The heading helpers for the other pages are listed under [screen page assembly](resources.md#assemble-screen-pages).

> **Note:** Heading actions have no row, so `__ID__` stays literal. The example hides Export from users without the ability; its route still needs its own check.
