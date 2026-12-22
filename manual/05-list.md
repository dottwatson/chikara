# List

The list is declared in `Index`, which extends `Chikara\EntityIndex`. The index controller builds `$listing` as `Listing::of(Definition::class)->adapter($this->tableAdapter())->forScreen($this->listingContext())`, assigns `$actions = $this->indexHeading()`, and returns `resources/views/{slug}/index.blade.php`. That embed uses the Screen context, inline when the gate allows it, and `rows` without an embed token. Heading buttons are the `$actions` group. The generated view prints `$listing` and `{!! $actions !!}`.

```php
<?php

namespace App\Entities\Article;

use Chikara\Actions\ActionGroup;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityIndex;
use Illuminate\Database\Eloquent\Builder;

class Index extends EntityIndex
{
    public function scheme(Listing $list): void
    {
        $list->column('title')->label('Title')->searchable();
        $list->column('category_id')->label('Category');
        $list->column('published')->label('Published');
        $list->column('published_on')->label('Date');
    }

    public function order(Listing $list): void
    {
        $list->order('title', 'category_id', 'published', 'published_on');
    }

    public function filters(Filters $filters): void
    {
        $filters->filter('published')->type('boolean');
    }

    public function query(Builder $query): void
    {
        $query->orderByDesc('published_on');
    }
}
```

The four methods `scheme`, `order`, `filters`, and `query` are required.

`Chikara\Entities\Listing` builds columns. It is not the embed class. Embeds use `Chikara\Embed\Listing`. See [Embeds](09-embeds.md).

## Optional Index methods

| Method | Default | Effect |
| --- | --- | --- |
| `canExport($user)` | `true` | `false` hides Copy, CSV, Excel, and Print. It does not remove data from the JSON response. |
| `plugins()` | `null` | `null`: adapter defaults. An array turns on only the known names. |
| `settings()` | `[]` | Overrides adapter-known keys: on `DatatablesAdapter`, `paging`, `scroll`, `compact`, and `actions`; on `StaticAdapter`, `actions` only. |
| `rowActions($actions, $row = null)` | no change | Changes layout and content of the Actions column. The adapter rebuilds a fresh group per row and passes the current record (`null` in the DataTables column probe). |
| `totalCount($query)` | absent | If the Index class defines it, the adapter uses it as the total count without counting the filtered query. Clone the query if you still need the original. |

`totalCount` is not declared on `EntityIndex`. The DataTables adapter detects it with `method_exists`. Signature: `totalCount(Builder $query): int`.

## Listing

| Method | Effect |
| --- | --- |
| `order(...$names)` | Puts those listable columns first. Repeated or unknown name: error. Non-listable name: ignored. |
| `column($name)` | Column of the attribute, to configure. |
| `addColumn($column)` | Adds a custom column. Duplicate name, or a name that collides with a scheme field: error. |
| `columns()` | Ordered columns, then remaining listable columns, then custom columns. |

Listable columns not named in `order()` stay at the end, in scheme order.

## Column

A column from an attribute starts orderable, not searchable, editor off. A custom column starts not orderable.

| Method | Values | Effect |
| --- | --- | --- |
| `see($ability)` | ability string, or `null` | Hides the column from anyone without the ability. Empty string: error. `null`: no extra check. |
| `label($text)` | non-empty string | Header |
| `render($closure)` | `fn (Model $row) => mixed` | Cell content. A `string` is escaped. Raw HTML only with `Htmlable` (`HtmlString`). |
| `searchable($on = true)` | bool | Enters global search. Default: out. An explicit call includes the column even when the database type is not text-like. |
| `orderable($on = true)` | bool | Allows a click on the header |
| `orderLogic($closure)` | `fn (Builder $query, string $direction)` | Custom order. `$direction` is `asc` or `desc`. |
| `hidden($on = true)` | bool | Column present but hidden at start |
| `exportable($on = true)` | bool | Default `true`. `false`: excluded from export and print |
| `align($align)` | `left`, `center`, `right` | Alignment. Any other value: error. |
| `editor(...)` | see below | Turns the pencil on |

```php
use Chikara\Entities\Column;
use Illuminate\Support\HtmlString;

$list->addColumn(
    Column::custom('status_label')
        ->label('Status')
        ->align('center')
        ->render(function ($row): string {
            return $row->published ? 'Published' : 'Draft';
        })
);

$list->column('title')->render(function ($row): HtmlString {
    return new HtmlString('<strong>'.e($row->title).'</strong>');
});
```

Dates, times, and numbers without their own `render` are formatted in the active locale. A `render` is left as returned. `LocaleFormat` formats dates in UTC.

`Chikara\Support\LocaleFormat::present($kind, $value, $decimals = 0)` formats `date`, `datetime`, `time`, `integer`, `decimal` when you need the same format inside a `render`.

Visible `belongsTo` columns are eager-loaded. The cell still prints the stored id unless you add a `render` that reads the relation.

Custom columns have no blueprint filter. `Filters::filter()` accepts scheme attribute names only.

## Filters

Default filters are born from listable attributes that have a widget. Filters follow **visible** columns: a column hidden by `see()` does not keep its filter for that user. Custom columns are not filtered.

| Method on `Filter` | Effect |
| --- | --- |
| `type($type)` | Replaces the widget. Empty string: error. |
| `options($array)` | **Replaces** the bag; it does not merge. |
| `label($text)` | Filter label |

`Filters::filter($name)` returns the filter even for a non-listable attribute. An unknown scheme name is an error. `named($name)` returns `null` when that name has no stored filter. `filters()` returns every stored filter.

### Widgets

| Declared type | Control on the page |
| --- | --- |
| `text` | text |
| `number` | number / range |
| `date` | date / range |
| `boolean` | yes/no list |
| `select` | list. Choices live in `options['options']` as `value => label` |
| `relation` | list only when `options['options']` is an array; otherwise the relation filter is dropped from the page |

```php
public function filters(Filters $filters): void
{
    $filters->filter('status')->type('select')->options([
        'options' => [
            'draft' => 'Draft',
            'published' => 'Published',
        ],
    ]);

    $filters->filter('title')->label('Title');
}
```

### Custom logic

```php
$filters->filter('title')->options([
    'logic' => function ($query, string $type, string $name, string $condition, string|array|null $value): void {
        if (is_string($value) && $value !== '') {
            $query->where('title', 'like', '%'.$value.'%');
        }
    },
]);
```

The `logic` value must be a `Closure`. Any other type is an error.

### Programmatic comparisons

`Filters::apply($field, $condition, $value, $query)` accepts:

`contains`, `notContains`, `equal`, `notEqual`, `starts`, `ends`, `greater`, `greaterOrEqual`, `less`, `lessOrEqual`, `empty`, `notEmpty`, `between`, `in`

`between` wants `[from, to]`. `in` wants a list. `empty` and `notEmpty` ignore the value. An empty string does not apply the comparison. An unknown condition is a no-op.

The table **Search** box is independent of column filters: it queries only columns with `searchable()`. Application `config('datatables.search.*')` (`smart`, `multi_term`, `starts_with`, `case_insensitive`) still affects that search.

## Plugins and settings (DataTables)

Default adapter: `Chikara\DataTables\DatatablesAdapter`.

### Plugins

| Name | Default | On | Off |
| --- | --- | --- | --- |
| `filters` | on | Fields under the headers and Clear filters | Fields and Clear disappear. Search stays. |
| `columns` | on | Columns button | Button absent |
| `export` | on | Copy, CSV, Excel, Print if `canExport()` is true | The four buttons disappear for everyone |

```php
public function plugins(): ?array
{
    // Columns off; filters and export on.
    return ['filters', 'export'];
}
```

An unknown name is ignored. The Index array replaces the adapter array.

`StaticAdapter` has no plugins. It accepts only the `actions` setting (`tail` default, `head`).

### Settings (`DatatablesAdapter`)

| Key | Default | Values | Effect |
| --- | --- | --- | --- |
| `paging` | `bottom` | `bottom`, `top`, `both` | Position of the page buttons |
| `scroll` | `false` | `true`, `false` | `true`: the body scrolls vertically |
| `compact` | `false` | `true`, `false` | `true`: tighter cells |
| `actions` | `tail` | `tail`, `head` | `tail`: Actions column at the end. `head`: Actions column first. Also on `StaticAdapter`. |

A value outside the list is ignored. Write only the keys you want to change.

On a Screen page the table lives in `chikara::embed.listing`. A `scroll`, `compact`, or `responsive` variable set only on `{slug}.index` does not reach that embed. `responsive` stays a view variable and is `false` when the embed does not receive it.

```php
public function settings(): array
{
    return [
        'paging' => 'both',
        'compact' => true,
    ];
}
```

Row ceiling: `config('chikara.tables.max_length')`. Page-length menu: 10, 25, 50, 100. Starting length: 25. Table state is saved in the browser until it is cleared. Search delay: 400 ms.

## Export

Export runs in the browser, on the same JSON rows as the list. Anyone who can see the list can copy the data even when the buttons are hidden.

To hide the buttons from one user: `canExport()`. To turn them off for everyone: drop the `export` plugin. To exclude a column: `exportable(false)`.

Useful CSS classes in a `render`: `chikara-no-export`, `chikara-no-print`.

## Inline editing

The pencil appears when:

1. the `inline` operation is on in the directory;
2. the user has `canInline` (permission `{slug}_entity_inline`, which does **not** follow `canEdit`);
3. for an attribute column, the field is named in the Edit `scheme()` and the attribute is `manageable`.

If the Edit class is missing, the adapter treats every column name as eligible. Keep Edit present whenever inline is on.

The editor starts **off**. Turn it on in `scheme()`:

```php
use Chikara\DataTables\InlineEditor;

$list->column('title')->editor();

$list->column('body')->editor(function (InlineEditor $editor): void {
    $editor->inline();
});

$list->column('notes')->editor(NotesEditor::class, function (NotesEditor $editor): void {
    $editor->offcanvas('end', '40vw');
});
```

| Call | Effect |
| --- | --- |
| `editor()` / `editor(true)` on an attribute column | Default editor of the type |
| `editor(false)` | Off |
| `editor(Class::class)` | Custom editor, subclass of `InlineEditor` |
| `editor($closure)` | Same as `editor(true, $closure)` |
| `editor(true)` on a custom column | No change |

Types with a default editor: `text`, `textarea`, `number`, `decimal`, `email`, `date`, `datetime`, `time`, `boolean`. `select` uses the table dropdown. `file` and relations have no default editor: you need an `InlineEditor` class.

When you do not set a field type, the resolver may still pick an editor from the database schema or the model cast: an enum becomes `select`, a long text column becomes `textarea`, a datetime cast becomes `datetime`.

### Editor surface

| Method | Values |
| --- | --- |
| `modal($size = null)` | `sm`, `lg`, `xl`, or `null` for the default size. Default surface: modal. |
| `offcanvas($side = null, $width = null)` | Side: `start`, `end`, `sx`, `dx`, `left`, `right`. Default side: `end`. Width: CSS length with a unit (`px`, `em`, `rem`, `%`, `vw`, `vh`, `vmin`, `vmax`, `ch`, `ex`). |
| `inline()` | Control in the cell |

The last call among `modal()`, `offcanvas()`, and `inline()` wins.

Custom editor: `php artisan chikara:inline-editor NotesEditor`. See [Commands](16-commands.md).

Saving an attribute cell uses the same rules and the Edit `beforeSave` / `afterSave` hooks. The column must be `$fillable`. Attachments are **not** promoted by an inline save.

A custom editor runs its own `validate()` and `save()` in a transaction. It does not run the Edit hooks unless your `save()` calls them.

## Row actions

Detail, Edit, and Delete appear when the route and the permission exist. Names are `show`, `edit`, `delete`. Delete points at `soft-delete` when the model uses `SoftDeletes` and `canSoftDelete` is true; otherwise at `delete` when `canDelete` is true.

**Call order:** default `show`, `edit`, `delete` (when their URLs exist), then `EntityIndex::rowActions()`, then `protected Adapter::rowActions()` on the concrete adapter. `DatatablesAdapter` and `StaticAdapter` call the base hook after the Index. The hook receives the same `ActionGroup` API (`layout()`, `add()`, `prepend()`, `remove()`, nested groups). Row actions hidden with `Listing::actions(false)` or `Adapter::useRowActions(false)` skip **both** hooks.

Parent signature on `EntityIndex` and `Adapter`: `rowActions(ActionGroup $actions, ?object $row = null): void`. Both hooks are always called with two arguments. The adapter rebuilds a fresh `ActionGroup` per row and passes the current record in `$row` (`null` in the DataTables column probe). Action URLs may still use `__ID__`, replaced when the row renders. On PHP 8.4, an override that declares only `ActionGroup $actions` is a fatal compatibility error; app overrides must declare `?object $row = null` even when they ignore the record.

**Actions column position:** only from resolved `settings()`. Adapter `settings()` is applied first; Index `settings()` replaces the same keys. Key `actions`: `tail` (default) or `head`. Unknown keys or values are ignored. `Listing` has no placement method. Embeds honor the bound Index `settings()`. Legacy list tokens may still carry `actionsAtStart` or `perRowActions`; decrypt ignores those keys.

**Column visibility:** `StaticAdapter` omits the Actions header unless at least one row in the current payload has a visible action (other rows may be empty). `DatatablesAdapter` decides from a probe group without a record at column build time; the header does not toggle per Ajax page. See [Actions](11-actions.md).

| Hook | Class | Default | Effect |
| --- | --- | --- | --- |
| `rowActions($actions, $row = null)` | `EntityIndex` | no change | Changes layout and content of the Actions column for that Index. Receives a fresh group per row and the current record. |
| `rowActions($actions, $row = null)` | `Chikara\Tables\Adapter` (override on `DatatablesAdapter` / `StaticAdapter`) | no change | Same group and same `$row`, after the Index; use on a custom engine subclass. |
| `settings()` key `actions` | `EntityIndex` / adapter | `tail` | `head` places the Actions column before the other displayed columns. |

On the Index:

```php
use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;

public function rowActions(ActionGroup $actions, ?object $row = null): void
{
    $actions->layout(ActionLayout::Dropdown)->label('Actions');

    $actions->add(
        (new Action)
            ->name('preview')
            ->label('Preview')
            ->icon('eye')
            ->url('/articles/__ID__/preview')
            ->ability('preview_article')
            ->blank(true)
    );
}
```

`__ID__` is replaced with the row key. See [Actions](11-actions.md).

The generated `index()` assigns `$actions = $this->indexHeading()`. That `ActionGroup` already contains `headerActions()` and Create when the route and `canCreate` exist. The `{slug}.index` view prints `{!! $actions !!}` in the page heading.

## Static adapter

`Chikara\Tables\StaticAdapter` prints rows in HTML, with no Ajax, filters, export, or paging. Ceiling: `tables.max_length`. `rows` and `inline` answer 404. Useful for short embeds. Set it with `Embed\Listing::adapter(StaticAdapter::class)` (already the embed default) or with `config('chikara.table')` / `tableAdapter()`. Row actions use the same `ActionGroup` as DataTables, with the same call order and permission gating. Delete still posts the hidden `return` field on the static table. When the Actions column is shown, the static view loads the table script and `data-chikara-confirm` for delete. `Listing::actions(false)` or `useRowActions(false)` hides the column and skips both hooks.

## Hand-written list

When `Index` is not enough:

1. create a class that extends `DatatablesAdapter` (or another `Adapter`);
2. point `Screen::listing()` at that class;
3. `rows()` and `inlineRecord()` use that engine and no longer read `Index`.

The generated `index()` still prints `Listing::of(Definition)` with `tableAdapter()`. To show the hand-written engine on the page, rewrite `index()` so it authorizes `list`, assigns `$listing = $this->engine()->page($this->listingContext())` and `$actions = $this->indexHeading()`, and returns `{slug}.index`. `Adapter::page()` returns `chikara::embed.listing`.

Slug, permissions, and menu stay on the screen.

A hand-written DataTables column may carry `permission`, `permissions`, or roles. Entity Index columns use `see()` instead.

Minimal adapter sketch:

```php
use Chikara\DataTables\DatatablesAdapter;

class ArticleTable extends DatatablesAdapter
{
    // Declare columns, query, and filters in the adapter API
    // used by hand-written lists. Screen::listing() returns this class.
}
```

Prefer `Index` unless the query or the columns cannot be expressed there.

## Scenarios

### Search only title and slug

```php
$list->column('title')->searchable();
$list->column('slug')->searchable();
$list->column('body'); // visible, not in global search
```

Without `searchable()`, global search ignores the column.

### Price visible only to finance

```php
$list->column('price')->label('Price')->see('articles_see_price');
```

Users without the ability do not see the column or its filter. Superadmin still sees it.

### Status as a badge, not a raw boolean

```php
$list->addColumn(
    Column::custom('status_label')
        ->label('Status')
        ->exportable(true)
        ->render(fn ($row) => $row->published ? 'Published' : 'Draft')
);
$list->column('published')->hidden();
```

Keep `published` if you still want its boolean filter. Hide it when the badge is enough.

### Relation column that shows the category name

```php
$list->column('category_id')
    ->label('Category')
    ->render(function ($row): string {
        return $row->category?->name ?? '';
    });
```

The list eager-loads `category` when the column is visible. Without `render`, the cell shows the stored id.

### Inline edit of the title in the cell

1. Turn Inline edit on in the directory.
2. Grant `{slug}_entity_inline`.
3. Keep `title` in `Edit::scheme()` and `$fillable`.
4. `$list->column('title')->editor(fn ($editor) => $editor->inline());`

### Compact list without export

```php
public function plugins(): ?array
{
    return ['filters', 'columns'];
}

public function settings(): array
{
    return ['compact' => true, 'paging' => 'both'];
}

public function canExport($user): bool
{
    return false;
}
```

### Large table with a fixed total

```php
public function totalCount(Builder $query): int
{
    return (clone $query)->toBase()->getCountForPagination();
}
```

Use this only when counting the filtered query is too expensive and you can supply a correct total.

## QA

**Global search does not find a column.**  
`searchable()` is missing. The default is not searchable.

**The pencil does not appear.**  
Check the `inline` operation in the directory, permission `{slug}_entity_inline`, `->editor()` on the column, and the field present and `manageable` in `Edit::scheme()`. The column must also be `$fillable`.

**Filters are not visible.**  
The `filters` plugin is off, or the adapter is `StaticAdapter`. A relation filter without `options['options']` is dropped.

**Export is visible to someone who should not have it.**  
`canExport()` hides only the buttons. To withhold the list, remove `canList`.

**A custom column does not sort.**  
Custom columns start not orderable. Call `orderable()` and, if needed, `orderLogic()`.

**`order('foo')` throws.**  
`foo` is not on the scheme. Names are column names, not labels.

**The list loads every TEXT column.**  
`query()` does not restrict `select`. If you need that, call `$query->select([...])` in `Index::query()`.

**Inline save returns 404.**  
The column has no editor, the record is outside `scopeRecords()`, or the attribute is not fillable.
