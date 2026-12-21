# Menu

The menu lives in two files:

- `config/menu/top.php` — top bar
- `config/menu/sidebar.php` — left column

Laravel exposes them as `config('menu.top')` and `config('menu.sidebar')`. The files must return lists (arrays with keys `0..n`). `config:cache` accepts them when they contain strings and `::class`.

Order is the order of the file. Config items have no position key. Use the programmatic API when you need `order()` or `position('both')`.

Hiding a menu item does **not** protect the route. Protection lives in the controller.

## Config item

Every item has `label`. Optional: `icon` (Tabler name, with or without the `ti-` prefix).

An element with `children` is a **group**. A group does not also carry `route`, `url`, or `screen`.

A link has **one** destination:

| Key | Value |
| --- | --- |
| `route` | Laravel route name |
| `url` | Only `http://` or `https://` |
| `screen` + `action` | Screen. `action`: `index` or `create` |

`screen` is accepted at the first level and among children.

```php
<?php

use App\Entities\ArticleEntity;

return [
    [
        'label' => 'Articles',
        'icon' => 'article',
        'children' => [
            [
                'screen' => ArticleEntity::class,
                'action' => 'index',
                'label' => 'List',
                'icon' => 'list',
            ],
            [
                'screen' => ArticleEntity::class,
                'action' => 'create',
                'label' => 'Add',
                'icon' => 'plus',
                'roles' => ['editor'],
            ],
        ],
    ],
    ['divider' => 'System'],
    [
        'label' => 'Dashboard',
        'route' => 'chikara.dashboard',
        'icon' => 'layout-dashboard',
        'permission' => 'view_dashboard',
    ],
    [
        'label' => 'Documentation',
        'url' => 'https://example.com/docs',
        'icon' => 'book',
    ],
];
```

### Keys

| Key | Where | Effect |
| --- | --- | --- |
| `label` | item and group | Text. Required, except for a divider |
| `icon` | item and group | Tabler icon |
| `children` | group | List of children |
| `route` | link | Named route |
| `url` | link | External http/https URL |
| `screen` | link | `EntityScreen` class |
| `action` | with `screen` | `index` or `create` |
| `permission` | item and group | Extra ability, on top of the screen gate |
| `roles` | item and group | String or list. One match is enough |
| `divider` | first level or children | `true`: line. Non-empty string: section title. No other key |

Two groups with the **same label on the same bar** become one group: the first keeps icon, permission, and roles; children are merged. The same label in the two files stays two items, one per bar.

A child without an icon shows the `point` bullet. Without an icon, a first-level sidebar item shows the first letter.

Config children always use order `0`. They keep the order of the file.

## Divider

`['divider' => true]` is a line. `['divider' => 'Records']` is a title.

At draw time, dividers that separate two visible items stay. A divider at the top, at the bottom, or left alone because the items in between are hidden, is not drawn. Adjacent dividers collapse to the later one.

## Visibility

| Item | Checks, all required when present |
| --- | --- |
| `screen` + `index` | `canList()` |
| `screen` + `create` | `canCreate()` |
| `permission` | Ability on the current user via `Allowable::allowAny()` |
| `roles` | At least one role via `MenuAccess::anyRole()` → `Allowable::allowAny()` |

A group with no visible children is not drawn. Panel superadmin sees the item even when it asks for another role or permission.

Without a user, a required role hides the item. A missing role does not break the page: the item is hidden.

## Generated blocks

`chikara:entity create` and `edit` insert into `config/menu/top.php`:

```php
// @chikara:menu-begin articles
// ...
// @chikara:menu-end articles
```

with `Elenco` when the list is on and `Aggiungi` when create is on. `remove` deletes that block. You may rename those labels or move the items outside the markers; if the class is still cited outside the markers, `remove` does not rewrite the file.

The install stub for the sidebar uses the label `Pannello` for `chikara.dashboard`.

## Programmatic API

Besides the files, you can register items in a service provider:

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
        ->icon('layout-dashboard')
        ->position('sidebar')
        ->permission('view_dashboard');

    $menu->external('Documentation', 'https://example.com/docs')
        ->icon('book')
        ->position('topbar');
});
```

### `Menu`

| Method | Effect |
| --- | --- |
| `group($label, $order = 0)` | Opens a group |
| `link($label, $url)` | Link. `$url` string or closure |
| `external($label, $url)` | External link |
| `divider($caption = null, $position = 'topbar')` | Line or title |

### `MenuGroup` and `MenuLink`

| Method | Values |
| --- | --- |
| `icon($name)` | Tabler name |
| `position($position)` | `topbar`, `sidebar`, `both`. Any other value: error |
| `order($order)` | Integer. Lower = first |
| `permission($ability)` | Extra ability |
| `roles($roles)` | List of roles, OR |
| `when($closure)` | Links only. Must return exactly `true`. Replaces the previous `when`, including the one set by `roles()` |
| `link($label, $url)` | On a group: child with a plain URL |
| `divider($caption = null)` | On a group: child divider |

`MenuGroup::list()` and `create()` accept screen, label, icon, order, permission, roles.

`when()` exists on `MenuLink`, not on `MenuGroup`. A group uses `permission()` and `roles()`.

`Chikara::topbarItems()`, `sidebarItems()`, and `menuItems()` (alias of the top bar) return items already filtered and sorted.

`Chikara::flush()` clears the registry. The provider calls it on every boot; the application does not need it in normal conditions.

## Bars turned off

`config('chikara.topbar')` and `sidebar` set to `false` hide the bar. Items stay registered. See [Interface](13-interface.md).

## Scenarios

### Editorial menu in config

Put Articles as a group in `config/menu/top.php`, with List and Add. Restrict Add with `'roles' => ['editor']`. Users without `canCreate` still do not see Add, even without the role key.

### Same group on both bars, from code

Config files are independent. To show Articles on the top bar and the sidebar, either repeat the group in both files or register it once with `position('both')`.

### Custom report page

```php
$menu->link('Reports', route('admin.reports'))
    ->icon('chart-bar')
    ->position('sidebar')
    ->permission('view_reports');
```

Register `admin.reports` inside the `Chikara::routes()` closure and protect the controller. The menu item only hides the link.

### Item visible only on weekdays

```php
$menu->link('Digest', route('admin.digest'))
    ->when(fn (): bool => now()->isWeekday());
```

`when()` must return exactly `true`. Any other value hides the item.

## QA

**The item does not appear.**  
Check `canList` / `canCreate`, `permission`, `roles`, and that the bar is on. A group with no visible children disappears.

**`config/menu/top.php` throws at boot.**  
The file must return a list. A group cannot have both `children` and `route`/`url`/`screen`. A divider cannot have other keys. `url` must be http or https.

**Two equal groups merged.**  
Same label on the same bar: that is intended. Change the label if they must stay distinct.

**I put the item in the sidebar and I am looking for it in the top bar.**  
The two files are independent. For both bars, repeat the item or use the API with `position('both')`.

**The item is there but the page is 403.**  
The menu hides; the controller authorizes. Assign the operation permission.
