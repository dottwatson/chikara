# Actions

An action is a button or a menu item. It is used in the list header, in the Actions column, or in a view with the Blade components.

## Action

Setters without arguments **read**. With an argument they set and return the action.

| Method | Values | Effect |
| --- | --- | --- |
| `label($text)` | string | Text |
| `icon($name)` | Tabler name | Icon. `ti-` prefix is accepted |
| `url($url)` | non-empty string | Destination. `__ID__` is replaced with the row key |
| `method($method)` | `GET` or `DELETE` | Any other method: error |
| `ability($name)` | string or `null` | Ability required to show the action. Empty string: error. `null`: no extra check |
| `blank($on)` | bool | `true`: opens in a new tab |
| `outline($on)` | bool | `true`: heading button uses `btn-outline-secondary` |
| `name($name)` | string or `null` | Name for `remove()` and for recognizing default actions (`show`, `edit`, `delete`) |

An action needs a label or an icon. Both empty: `render()` throws. `outline(true)` draws a heading button as `btn-outline-secondary`. `ActionGroup` is `Htmlable`: `{!! $actions !!}` prints heading buttons.

Factories:

| Method | Use |
| --- | --- |
| `Action::create($url, $ability = null)` | Create button |
| `Action::show($url, $ability = null)` | Detail |
| `Action::edit($url, $ability = null)` | Edit |
| `Action::delete($url, $ability = null)` | Delete, method `DELETE` |
| `Action::cancel($url, $ability = null)` | Cancel link, secondary outline in the heading |
| `Action::save($formId, $choices)` | Save submit bound to the form. `$choices` are `index`, `stay`, `create` |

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

`visible($checker)` tells whether the current user sees the action. `render()` produces the HTML.

Only `GET` and `DELETE` are allowed. A POST action does not belong here: use a form or a dedicated route.

## Group

| Method | Effect |
| --- | --- |
| `layout($layout)` | `ActionLayout::Gap`, `Group`, `Dropdown` |
| `label($text)` | Dropdown or group label |
| `add(...$items)` | Adds actions or nested groups |
| `prepend(...$items)` | Inserts at the front |
| `actions()` | Current list |
| `remove($target)` | Removes by name, or by the same object |
| `hasVisible($checker)` | `true` if at least one visible action remains |

Duplicate names, cycles, and duplicate objects throw.

| Layout | Drawing |
| --- | --- |
| `Gap` | Spaced buttons. Default |
| `Group` | Joined Bootstrap group |
| `Dropdown` | Dropdown menu |

```php
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;

public function rowActions(ActionGroup $actions): void
{
    $actions->layout(ActionLayout::Dropdown)->label('More');
    $actions->remove('show');
    $actions->prepend(
        (new Action)->name('duplicate')->label('Duplicate')->icon('copy')->url('/articles/__ID__/duplicate')
    );
}
```

Default row actions arrive already in the group when the route and the permission exist. `rowActions()` receives them and may change them. An embed with `actions(false)` hides the column; on DataTables the hook still runs.

## Header

On the index controller:

```php
protected function headerActions(): array
{
    return [
        (new Action)
            ->label('Export directory')
            ->icon('download')
            ->url(route('articles.export')),
    ];
}
```

The generated `index()` assigns `$actions = $this->indexHeading()`. That group already contains `headerActions()` and Create when the route and `canCreate` exist. You do not declare Create in `headerActions()`. After that line the controller may `$actions->add(...)` or `$actions->remove('create')`. The `{slug}.index` view prints `{!! $actions !!}` in the page heading. `showHeading($id)`, `createHeading($form)`, and `editHeading($form)` fill the same kind of group for the other Screen pages.

Header URLs have no row. Do not use `__ID__` there.

## Blade components

```blade
<x-chikara.action :action="$preview" />

<x-chikara.actions :group="$group" />
```

`<x-chikara.table>` is the list component. See [Interface](13-interface.md).

## Scenarios

### Preview that opens in a new tab

Add the action in `rowActions()` as in the first example. Protect `/articles/{id}/preview` with `OperationGate` or your own middleware. The `ability()` on the action only hides the button.

### Dropdown instead of three buttons

```php
$actions->layout(ActionLayout::Dropdown)->label('Actions');
```

Use this when the row is narrow or you add several custom actions.

### Remove Edit from the list, keep it on the detail page

```php
$actions->remove('edit');
```

The default name is `edit`. An action added without `name()` cannot be removed by label.

### Header export for managers only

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

This hides the button. The export route still needs its own authorization.

## QA

**The custom action does not appear.**  
`url()` is missing, or `ability()` is not granted, or `rowActions()` did not add it. Superadmin still sees actions protected by a panel ability.

**`method('POST')` throws.**  
Only `GET` and `DELETE` are allowed.

**`remove('edit')` does not remove Edit.**  
The default name is `edit`. An action added without `name()` cannot be removed by label.

**`__ID__` stays literal.**  
The placeholder works in list row-action URLs. The header has no row: use a URL without `__ID__`.
