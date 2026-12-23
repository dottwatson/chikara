# Configure lists and inline editing

Use the resource's `Index` to define columns, search, filters, and query defaults. This page assumes a [registered screen and definition](resources.md); use [Embeds](embeds.md) for a list inside another page.

## Set up the list

```php
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityIndex;
use Illuminate\Database\Eloquent\Builder;

class Index extends EntityIndex
{
    public function scheme(Listing $list): void
    {
        $list->column('title')->label('Title')->searchable();
        $list->column('published')->label('Published');
    }

    public function order(Listing $list): void
    {
        $list->order('title', 'published');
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

All four methods are required. The example makes title searchable, puts it before Published, adds a boolean filter, and sets a query order. `query()` is list-specific; to restrict record lookup everywhere, use [`scopeRecords()`](resources.md#restrict-record-visibility).

| Method | Input or default | Result |
| --- | --- | --- |
| `column($name)` | Declared attribute name | Stored builder for a listable attribute; temporary builder for a non-listable attribute; unknown names throw |
| `order(...$names)` | Listable scheme names and custom names already added with `addColumn()` | Puts named columns first, in that sequence; remaining listable scheme columns follow in declaration order; remaining custom columns follow in `addColumn()` order |
| `addColumn($column)` | Custom column | Appends a column; duplicate or scheme name collisions throw |
| `columns()` | No arguments | Named columns first, in `order()` sequence, then remaining listable scheme columns, then remaining custom columns |

Unknown or repeated names in `order()` throw; non-listable scheme names are ignored. Custom columns must be added in `scheme()` before `order()` runs; that is already the Index lifecycle. `column($name)` stays scheme-only. `Chikara\Entities\Listing` defines columns and has no `adapter()` method; `Chikara\Embed\Listing` renders a list.

## Display, search, and sort columns

### Configure a column

```php
$list->column('category_id')
    ->label('Category')
    ->render(function ($row): string {
        return $row->category?->name ?? '';
    });

$list->column('price')->see('articles_see_price');
```

Relations of authorized columns are eager-loaded by the Index query, but without a renderer the cell prints the stored id. An initially hidden column is still authorized unless `see()` excludes it. A string from `render()` is escaped; only `Htmlable` values are printed as raw markup. Without a renderer, supported date/time and numeric types use the active locale; `LocaleFormat` uses UTC for dates.

| Method | Type or values | Default / effect |
| --- | --- | --- |
| `see($ability)` | String or `null` | No extra check when null; empty string throws. Removes the column and filter for users without the ability. |
| `label($text)`, `render($closure)` | Non-empty string; `fn (Model $row) => mixed` | Header and cell content |
| `searchable($on = true)` | bool | Off initially; opt in for global search even on non-text types |
| `orderable($on = true)` | bool | On for attribute columns, off for custom columns |
| `orderLogic($closure)` | `fn (Builder $query, string $direction)` | Custom order; direction is `asc` or `desc` |
| `hidden($on = true)` | bool | Hides a column initially without removing it |
| `exportable($on = true)` | bool | On initially; `false` excludes from export and print |
| `align($align)` | `left`, `center`, `right` | Any other alignment throws |
| `editor(...)` | See [inline editing](#inline-editing) | Off initially |

### Add a computed column

```php
use Chikara\Entities\Column;

$list->addColumn(
    Column::custom('status_label')
        ->label('Status')
        ->align('center')
        ->render(fn ($row) => $row->published ? 'Published' : 'Draft')
);
```

Custom columns have no blueprint filter. Enable `orderable()` and supply `orderLogic()` if needed. After `addColumn()`, `order()` can place a custom column among listable scheme columns. Custom columns that `order()` does not name stay last, in `addColumn()` order. The global search box is independent of column filters and uses only `searchable()` columns. Application settings `datatables.search.smart`, `multi_term`, `starts_with`, and `case_insensitive` still apply.

## Filter records

### Configure a widget

```php
$filters->filter('status')->type('select')->options([
    'options' => ['draft' => 'Draft', 'published' => 'Published'],
]);
```

`Filters::filter($name)` returns the stored filter for a listable attribute with a filter widget. For other declared attributes it returns a temporary filter; configuring it does not add a filter to the table. An unknown name throws; `named($name)` returns `null` if nothing is stored, and `filters()` returns the stored filters in blueprint order. Call `label($text)` to change the label, `type($type)` to choose a non-empty widget type, and `options($array)` to replace the entire options bag.

| Blueprint type | Default filter | Widget behavior |
| --- | --- | --- |
| String | `text` | Text |
| Integer, decimal | `number` | Number or range |
| Date, datetime | `date` | Date or range |
| Boolean | `boolean` | Yes/no |
| Foreign id | `relation` | List only when `options['options']` is an array |
| Id, JSON | None | |
| Explicit widget | `select` | Map of `value => label` in `options['options']` |

Default filters come from listable attributes with widgets. Filters follow visible columns. The static adapter does not render these controls.

### Customize comparison logic

```php
$filters->filter('title')->options([
    'logic' => function ($query, string $type, string $name, string $condition, string|array|null $value): void {
        if (is_string($value) && $value !== '') {
            $query->where('title', 'like', '%'.$value.'%');
        }
    },
]);
```

`logic` must be a `Closure`. `Filters::apply(string $fieldName, string $condition, string|array|null $value, Builder $query): Builder` supports `contains`, `notContains`, `equal`, `notEqual`, `starts`, `ends`, `greater`, `greaterOrEqual`, `less`, `lessOrEqual`, `empty`, `notEmpty`, `between`, and `in`. `between` takes `[from, to]` and applies each non-blank endpoint; `in` takes a list. `empty` and `notEmpty` test for `null` and ignore the supplied value. Blank comparison values and unknown conditions are no-ops. Qualify the column yourself if the query joins other tables.

## Control paging, plugins, and export

```php
public function plugins(): ?array
{
    return ['filters', 'columns'];
}

public function settings(): array
{
    return ['compact' => true, 'paging' => 'both'];
}
```

This list has compact cells, page controls above and below, and no export buttons.

| Option | Type or values | Default | Effect |
| --- | --- | --- | --- |
| `plugins()` | array or `null` | `null` | An Index array replaces the adapter's selection. `null` falls back to the adapter; if both return `null` all three plugins are on. An array enables only the recognized names it lists. |
| `filters` | plugin name | On | Fields below headers and Clear filters; Search remains when off |
| `columns` | plugin name | On | Columns button |
| `export` | plugin name | On | Copy, CSV, Excel, Print if `canExport($user)` permits |
| `canExport(?Authenticatable $user): bool` | Authenticated user or `null` | `true` | Hides export UI for a user when false |
| `paging` | `bottom`, `top`, `both` | `bottom` | Position of page buttons |
| `scroll` | bool | `false` | Enables vertical body scrolling and hides pager controls when responsive mode is off |
| `compact` | bool | `false` | Tighter cells |
| `actions` | `tail`, `head` | `tail` | Position of the Actions column; also used by `StaticAdapter` |

Index `settings()` defaults to `[]` and overrides adapter settings by key; unknown keys and values are ignored. DataTables runs server-side, starts at 25 rows, offers 10/25/50/100, respects [`tables.max_length`](configuration.md#lists-and-discovery), saves state in the browser, and uses a 400 ms search delay.

> **Caution:** Export uses the same JSON rows as the list. Hiding buttons or adding `chikara-no-export` / `chikara-no-print` affects the UI, not data access. Use [list permission](permissions.md) to withhold rows.

On a generated Screen page, `scroll`, `compact`, and `responsive` variables on `{slug}.index` alone do not reach the embed. `responsive` is a view variable and defaults to `false` when absent from the embed.

### Override the total count

```php
public function totalCount(Builder $query): int
{
    return $query->toBase()->getCountForPagination();
}
```

Define the method on your Index when you can supply the correct total without relying on Yajra's default total count. DataTables passes a clone of the list query and uses the returned integer as `recordsTotal`; it still calculates the filtered result count. The method is optional and is detected with `method_exists`.

## Inline editing

```php
$list->column('title')->editor(fn ($editor) => $editor->inline());
```

Enable the Inline operation, grant `canInline`, and include the fillable and manageable attribute in `Edit::scheme()`. With an editor enabled, a pencil appears. If the Edit class is missing, the adapter treats column names as eligible for rendering; keep Edit present for inline use.

| Call | Type or values | Behavior |
| --- | --- | --- |
| `editor()` / `editor(true)` | Attribute column | Default editor; no change for a custom column |
| `editor(false)` | bool | Disables editing |
| `editor(Class::class)` | `InlineEditor` subclass | Custom editor |
| `editor($closure)` | Closure | Equivalent to `editor(true, $closure)` |
| `modal($size = null)` | `sm`, `lg`, `xl`, `null` | Default surface; `null` uses default size |
| `offcanvas($side = null, $width = null)` | `start`, `end`, `sx`, `dx`, `left`, `right`; CSS length with unit | Default side `end`. Documented units include `px`, `em`, `rem`, `%`, `vw`, `vh`, `vmin`, `vmax`, `ch`, `ex`. |
| `inline()` | No arguments | Control in the cell |

The last surface call wins. Default editors cover text, textarea, number, decimal, email, date, datetime, time, and boolean; select uses a dropdown. Files and relations need a custom editor. If a type is not set, resolution may use schema or casts (for example an enum as `select`). Attribute writes use Edit validation and hooks but do not promote attachments. Custom editors run their own `validate()` and `save()` in a transaction, and do not call Edit hooks unless you arrange it in `save()`.

See [the editor generator](commands.md#chikarainline-editor) and [browser events](reference.md#hooks-and-browser-events).

## Adapters and hand-written engines

For one static list, override the index controller:

```php
protected function tableAdapter(): string
{
    return \Chikara\Tables\StaticAdapter::class;
}
```

Leave `Screen::listing()` at `null`. Static lists render HTML with no Ajax, filters, export, or paging; `rows` and `inline` return 404. They obey the row ceiling and can still render [row actions](navigation.md#row-actions). To change all lists, set `chikara.table`; to change one embed, call `Chikara\Embed\Listing::adapter()`.

For a hand-written engine, extend `DatatablesAdapter` or another `Adapter`, and return the engine class from `Screen::listing()`. Then `rows()` and `inlineRecord()` use it instead of Index. To render it on the page, authorize `list` in your `index()` and assign:

```php
$listing = $this->engine()->page($this->listingContext());
$actions = $this->indexHeading();
```

Return the `{slug}.index` view with those variables. `Adapter::page()` renders `chikara::embed.listing`. When there is no bound `Index`, a hand-written DataTables engine supplies its own Eloquent query and columns:

```php
use App\Models\Article;
use Chikara\DataTables\DatatablesAdapter;
use Illuminate\Database\Eloquent\Builder;

class ArticleTable extends DatatablesAdapter
{
    public function query(): Builder
    {
        return Article::query();
    }

    public function columns(): array
    {
        return [
            $this->column('title', ['label' => 'Title', 'searchable' => true]),
            $this->column('published', ['filter' => ['type' => 'boolean']]),
        ];
    }
}
```

| Method or option | Signature or shape | Behavior |
| --- | --- | --- |
| `query()` | `public function query(): Builder` | Source query for the table; apply the application's record constraints here when not using the bound Index |
| `columns()` | `public function columns(): array` | List of Yajra HTML columns |
| `column()` | `protected function column(string $name, array\|string $options = []): \Yajra\DataTables\Html\Column` | Registers one column; a string is shorthand for its label |
| `filter` | `['type' => 'text', 'placeholder' => '', 'options' => [], 'logic' => $closure]` | Pass as part of the column options. `logic` is optional and only used if it is a `Closure`. |
| `permission`, `permissions` | Ability name/list for `permission`; ability string or array with `permissions` and `roles` keys for `permissions` | The column accepts any listed ability or role; use `see()` for ordinary Index columns |
| Other column options | `label`, `data`, `orderable`, `exportable`, `printable`, `searchable`, `searchable_explicit`, `hidden`, `width`, `addClass`, `align`, `responsivePriority`, `render`, `orderLogic`, `editable`, `editorConfigure`, `field` | Configure rendering, sorting, presentation, or editing |

Overriding `columns()` does not automatically add the Actions column that the base implementation adds. See [engine interfaces](reference.md#lists-and-forms) for custom implementations outside `DatatablesAdapter`.
