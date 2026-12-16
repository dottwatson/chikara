<?php

namespace Chikara\DataTables;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Chikara;
use Chikara\Entities\AbilityChecker;
use Chikara\Entities\Column as EntityColumn;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityContext;
use Chikara\EntityIndex;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\EditsCells;
use Chikara\Http\Lists\ServesRows;
use Chikara\Logging\Channel;
use Chikara\Support\Superadmin;
use Chikara\Support\TableLimit;
use Chikara\Tables\Adapter;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Facades\DataTables;
use Yajra\DataTables\Html\Column;

/**
 * Yajra DataTables engine for a list.
 *
 * columns() registers the Yajra columns, filters, editors, and row actions. table() builds the
 * view payload, rows() and ajax() return the JSON rows, and saveCell() writes one inline cell.
 * forIndex() binds an entity index. availablePlugins() and availableSettings() list what this
 * table accepts. plugins() from the Index, or from this adapter when the Index returns null,
 * turns filters, columns, and export on or off. settings() overrides paging, scroll, and compact.
 * Unknown names and keys are ignored.
 */
class DatatablesAdapter extends Adapter implements EditsCells, ServesRows
{
    /**
     * Return the Blade view this adapter renders.
     *
     * @return string The view name chikara::tables.datatables.
     */
    public static function view(): string
    {
        return 'chikara::tables.datatables';
    }

    /**
     * List the plugins this table can turn on or off.
     *
     * filters draws the fields under the headings and applies them on rows. columns shows the
     * column chooser. export shows Copy, CSV, Excel, and Print. Each one starts on. The search box
     * is not a plugin.
     *
     * @return array<string, bool> Plugin name and whether it starts on.
     */
    public static function availablePlugins(): array
    {
        return array_fill_keys(self::PLUGIN_NAMES, true);
    }

    /**
     * List the settings this table reads, with the values it accepts.
     *
     * paging places the page buttons. bottom is the default, at the right of the row under the
     * table. top moves them to the row just above the table. both keeps the lower ones and adds
     * the upper ones. Vertical scrolling hides the buttons either way. scroll turns that vertical
     * scroller on. compact tightens the cells. Both default to false, and only a boolean replaces
     * that default. The page views read an explicit scroll or compact variable before these values.
     *
     * @return array<string, array{default: string|bool, values: list<string>|list<bool>}> Setting name, its default, and the accepted values.
     */
    public static function availableSettings(): array
    {
        return [
            'paging' => [
                'default' => 'bottom',
                'values' => self::PAGING_PLACES,
            ],
            'scroll' => [
                'default' => false,
                'values' => [false, true],
            ],
            'compact' => [
                'default' => false,
                'values' => [false, true],
            ],
        ];
    }

    /**
     * @var array<string, Closure>
     */
    protected array $columnRenders = [];

    /**
     * @var array<string, Closure>
     */
    private array $columnOrders = [];

    /**
     * @var array<string, array{name: string, label: string, type: string, placeholder: string, options: list<array{value: string, label: string}>}>
     */
    protected array $columnFilters = [];

    /**
     * @var array<string, Closure>
     */
    protected array $columnFilterLogics = [];

    /**
     * @var array<string, array{type: ?string, options: list<array{value: string, label: string}>, rules: array{roles: list<string>, permissions: list<string>}, class?: class-string<InlineEditor>, configure?: Closure, field?: string}>
     */
    protected array $columnEditors = [];

    private string $surfaceAssets = '';

    private ?Model $storedModel = null;

    /**
     * @var array<string, mixed>
     */
    private array $storedRow = [];

    /**
     * @var array<string, true>
     */
    private array $globalColumns = [];

    private ?ActionGroup $headerGroup = null;

    private ?ActionGroup $rowGroup = null;

    private ?string $screenCreate = null;

    private ?string $screenShow = null;

    private ?string $screenEdit = null;

    private ?string $screenDelete = null;

    private bool $editSchemeKnown = false;

    /** @var list<string>|null */
    private ?array $editSchemeNames = null;

    /** @var list<string> */
    private const PLUGIN_NAMES = ['filters', 'columns', 'export'];

    /** @var list<string> */
    private const PAGING_PLACES = ['bottom', 'top', 'both'];

    private bool $pluginsResolved = false;

    /** @var array<string, bool> */
    private array $enabledPlugins = [];

    private bool $settingsResolved = false;

    /** @var array<string, mixed> */
    private array $appliedSettings = [];

    /**
     * Build the Yajra columns for the list.
     *
     * Display columns and the entity list filters are passed to ListedColumns::translate(). Each
     * result is registered through column(), then withActionColumn() may append the actions column.
     *
     * @return list<Column> The registered columns, including the actions column when one was added.
     */
    public function columns(): array
    {
        $columns = [];
        $list = $this->entityList();

        foreach (app(ListedColumns::class)->translate($this->displayColumns(), $list->filters()) as $column) {
            $columns[] = $this->column($column['name'], $column);
        }

        return $this->withActionColumn($columns);
    }

    /**
     * Report whether an entity index is bound.
     *
     * @return bool True when index() is not null.
     */
    public function usesEntity(): bool
    {
        return $this->index() !== null;
    }

    /**
     * Report whether the list may export.
     *
     * Returns false when the export plugin is off. When index() is not an EntityIndex, this returns
     * true. Otherwise it returns that index's canExport() for the user from
     * Auth::guard(Chikara::guardName()), or for null when that user is missing or is not an
     * Authenticatable.
     *
     * @return bool True when export stays available.
     */
    public function exports(): bool
    {
        if (! $this->pluginEnabled('export')) {
            return false;
        }

        $index = $this->index();

        if (! $index instanceof EntityIndex) {
            return true;
        }

        $user = Auth::guard(Chikara::guardName())->user();

        return $index->canExport($user instanceof Authenticatable ? $user : null);
    }

    /**
     * Render the header actions of a bound entity.
     *
     * @return string HTML from the action group, or an empty string when no entity index is bound.
     */
    public function renderHeader(): string
    {
        if (! $this->usesEntity()) {
            return '';
        }

        return $this->headerGroup()->render($this->access(), header: true);
    }

    /**
     * Join the entity header and the context header actions into one HTML string.
     *
     * Each context header action is rendered with header set to true. One part is returned as-is.
     * Several parts are rendered through the chikara::components.action-group view. No parts yield an
     * empty string.
     *
     * @param  Context  $context  List context whose headerActions are rendered.
     * @return string The header HTML, or an empty string when there is nothing to show.
     */
    private function pageHeader(Context $context): string
    {
        $parts = [];
        $resourceHeader = $this->renderHeader();

        if ($resourceHeader !== '') {
            $parts[] = $resourceHeader;
        }

        foreach ($context->headerActions as $action) {
            $parts[] = $action->render(header: true);
        }

        if ($parts === []) {
            return '';
        }

        if (count($parts) === 1) {
            return $parts[0];
        }

        return view('chikara::components.action-group', [
            'actions' => $parts,
        ])->render();
    }

    /**
     * Store the screen URLs and forget the cached action groups.
     *
     * @param  string|null  $create  Create URL, or null when create is absent.
     * @param  string|null  $show  Detail URL, or null when show is absent.
     * @param  string|null  $edit  Edit URL, or null when edit is absent.
     * @param  string|null  $delete  Delete URL, or null when delete is absent.
     */
    public function bindScreen(?string $create, ?string $show, ?string $edit, ?string $delete): void
    {
        $this->screenCreate = $create;
        $this->screenShow = $show;
        $this->screenEdit = $edit;
        $this->screenDelete = $delete;
        $this->headerGroup = null;
        $this->rowGroup = null;
    }

    /**
     * Bind an entity index and clear the edit-scheme cache and the action groups.
     *
     * The stored scheme flag and names are reset before parent::forIndex() runs, so the next edit
     * check reads the new index. Plugin and setting resolution, and the stored column filters, are
     * cleared with them. The cached header and row groups are dropped after that call.
     *
     * @param  EntityContext  $index  Index passed to the parent binding.
     */
    public function forIndex(EntityContext $index): void
    {
        $this->editSchemeKnown = false;
        $this->editSchemeNames = null;
        $this->pluginsResolved = false;
        $this->enabledPlugins = [];
        $this->settingsResolved = false;
        $this->appliedSettings = [];
        $this->columnFilters = [];
        $this->columnFilterLogics = [];
        parent::forIndex($index);
        $this->headerGroup = null;
        $this->rowGroup = null;
    }

    /**
     * Report whether one known plugin is on.
     *
     * The result is cached until forIndex(). A null plugin list from the Index and from this
     * adapter leaves every known plugin on. An array turns on only the known names it contains.
     *
     * @param  string  $name  One of filters, columns, or export.
     * @return bool True when that plugin stays on.
     */
    private function pluginEnabled(string $name): bool
    {
        $this->resolvePlugins();

        return $this->enabledPlugins[$name] ?? false;
    }

    /**
     * Store which known plugins are on.
     *
     * @return void The cache is filled once. A later call does nothing until forIndex() clears it.
     */
    private function resolvePlugins(): void
    {
        if ($this->pluginsResolved) {
            return;
        }

        $this->pluginsResolved = true;
        $declared = $this->declaredPlugins();

        foreach (self::PLUGIN_NAMES as $plugin) {
            $this->enabledPlugins[$plugin] = $declared === null || in_array($plugin, $declared, true);
        }
    }

    /**
     * Read the plugin list that replaces the defaults.
     *
     * An Index array wins. A null Index list falls through to this adapter's plugins(). Null from
     * both means the defaults stay on.
     *
     * @return list<string>|null The names to treat as the active set, or null to keep the defaults.
     */
    private function declaredPlugins(): ?array
    {
        $index = $this->index();

        if ($index instanceof EntityIndex) {
            $fromIndex = $index->plugins();

            if (is_array($fromIndex)) {
                return $this->pluginNames($fromIndex);
            }
        }

        $fromAdapter = $this->plugins();

        if (is_array($fromAdapter)) {
            return $this->pluginNames($fromAdapter);
        }

        return null;
    }

    /**
     * Keep the string names from a plugin list.
     *
     * @param  array<mixed>  $names  Values returned by plugins(). Non-strings and empty strings are dropped.
     * @return list<string> The remaining names, including ones this adapter does not know.
     */
    private function pluginNames(array $names): array
    {
        $clean = [];

        foreach ($names as $name) {
            if (is_string($name) && $name !== '') {
                $clean[] = $name;
            }
        }

        return $clean;
    }

    /**
     * Store the recognized setting overrides.
     *
     * Adapter settings() is applied first. Index settings() then replace the same keys. The cache
     * lasts until forIndex().
     *
     * @return void The cache is filled once.
     */
    private function resolveSettings(): void
    {
        if ($this->settingsResolved) {
            return;
        }

        $this->settingsResolved = true;
        $this->appliedSettings = $this->acceptedSettings($this->settings());
        $index = $this->index();

        if ($index instanceof EntityIndex) {
            $this->appliedSettings = array_replace(
                $this->appliedSettings,
                $this->acceptedSettings($index->settings()),
            );
        }
    }

    /**
     * Keep the setting keys this adapter knows.
     *
     * A key is kept when availableSettings() lists it and the value is one of that setting's values.
     * Every other key, and any other value, is dropped.
     *
     * @param  array<mixed>  $settings  Values returned by settings().
     * @return array<string, mixed> The recognized keys.
     */
    private function acceptedSettings(array $settings): array
    {
        $accepted = [];

        foreach (self::availableSettings() as $name => $setting) {
            $value = $settings[$name] ?? null;

            if (in_array($value, $setting['values'], true)) {
                $accepted[$name] = $value;
            }
        }

        return $accepted;
    }

    /**
     * Return where the page buttons sit.
     *
     * @return string bottom, top, or both. bottom is the default.
     */
    private function paging(): string
    {
        $this->resolveSettings();
        $paging = $this->appliedSettings['paging'] ?? self::availableSettings()['paging']['default'];

        return is_string($paging) ? $paging : self::availableSettings()['paging']['default'];
    }

    /**
     * Return one boolean setting after the recognized overrides are applied.
     *
     * @param  string  $name  A key of availableSettings() whose accepted values are booleans.
     * @return bool True only when the resolved value is true. An omitted or rejected key uses the setting default.
     */
    private function booleanSetting(string $name): bool
    {
        $this->resolveSettings();
        $value = $this->appliedSettings[$name] ?? self::availableSettings()[$name]['default'];

        return $value === true;
    }

    /**
     * Return the column filters that belong to visible columns.
     *
     * Filters whose name is not among visibleColumns() are left out. The result is reindexed.
     *
     * @return list<array{name: string, label: string, type: string, placeholder: string, options: list<array{value: string, label: string}>}> The filters for visible columns.
     */
    public function filters(): array
    {
        $visible = $this->visibleColumns()->map(fn (Column $column) => $column->name)->all();

        return array_values(array_filter(
            $this->columnFilters,
            fn (array $filter): bool => in_array($filter['name'], $visible, true),
        ));
    }

    /**
     * Resolve the inline editors for visible, allowed columns that are in the edit scheme.
     *
     * surfaceAssets is cleared first. A stored editor is skipped when its column is not visible,
     * allowsColumn() rejects its rules, attributeInEditScheme() rejects the name, or
     * InlineEditorResolver::resolve() returns null. Accepted asset markup is appended to
     * surfaceAssets.
     *
     * @return list<array{name: string, type: string, nullable: bool, max: ?int, options: list<array{value: string, label: string}>, label?: string, surface?: string, size?: string|null, side?: string|null, width?: string|null, body?: string}> One resolver editor per accepted column. Builtin editors carry name, type, nullable, max, and options. Surface editors also carry label, surface, size, side, width, and body.
     */
    public function editors(): array
    {
        $this->surfaceAssets = '';
        $visible = $this->visibleColumns()->map(fn (Column $column) => $column->name)->all();
        $model = $this->query()->getModel();
        $resolver = app(InlineEditorResolver::class);
        $editors = [];

        foreach ($this->columnEditors as $name => $definition) {
            if (! in_array($name, $visible, true) || ! $this->allowsColumn($definition['rules']) || ! $this->attributeInEditScheme($name)) {
                continue;
            }

            $column = $this->visibleColumns()->first(fn (Column $column): bool => $column->name === $name);
            $resolved = $resolver->resolve($name, (string) ($column->title ?? $name), $definition, $model);

            if ($resolved === null) {
                continue;
            }

            $this->surfaceAssets .= $resolved['assets'];
            $editors[] = $resolved['editor'];
        }

        return $editors;
    }

    /**
     * Return the script and stylesheet tags collected while resolving inline editors.
     *
     * This calls editors(), which clears and refills surfaceAssets before the markup is returned.
     *
     * @return string The concatenated asset markup, or an empty string when no editor contributed any.
     */
    public function editorAssets(): string
    {
        $this->editors();

        return $this->surfaceAssets;
    }

    /**
     * Build the payload the table view consumes.
     *
     * When row actions are hidden, show, edit, and destroy on a cloned context are set to null before
     * those URLs are stored. A bound entity passes the context URLs to bindScreen(). A non-empty
     * entity header replaces createUrl with null. Editors are resolved only when inlineUrl is set, and
     * that URL is cleared when an index is bound and no editor resolves. Filters are limited to names
     * that also appear in the columns, and are empty when the filters plugin is off. colvis follows
     * the columns plugin. paging is bottom, top, or both. settings carries scroll and compact for
     * the page views, which prefer an explicit view variable of the same name. editorAssets() runs
     * only while an inline URL remains, and that call resolves the editors again.
     *
     * @param  Context  $context  Title, operation URLs, and header actions for this list.
     * @return array{title: string, columns: list<array<string, mixed>>, filters: list<array{name: string, label: string, type: string, placeholder: string, options: list<array{value: string, label: string}>}>, dataUrl: string|null, export: bool, colvis: bool, paging: string, settings: array{scroll: bool, compact: bool}, headerActions: string, createUrl: string|null, showUrl: string|null, editUrl: string|null, destroyUrl: string|null, editors: list<array<string, mixed>>, editorAssets: string, inlineUrl: string|null} The view payload. editors and editorAssets are empty when inlineUrl ends up null.
     */
    public function table(Context $context): array
    {
        if (! $this->showsRowActions()) {
            $context = clone $context;
            $context->showUrl = null;
            $context->editUrl = null;
            $context->destroyUrl = null;
        }

        if ($this->usesEntity()) {
            $this->bindScreen(
                $context->createUrl,
                $context->showUrl,
                $context->editUrl,
                $context->destroyUrl,
            );
        }

        $columns = $this->tableColumns();
        $headerReplacesCreate = $this->usesEntity() && $this->renderHeader() !== '';
        $inlineUrl = $context->inlineUrl;
        $editors = $inlineUrl === null ? [] : $this->editors();

        if ($inlineUrl !== null && $this->index() !== null && $editors === []) {
            $inlineUrl = null;
        }

        return [
            'title' => $context->title,
            'columns' => $columns,
            'filters' => collect($this->filters())
                ->filter(fn (array $filter): bool => collect($columns)->contains('name', $filter['name']))
                ->values()
                ->all(),
            'dataUrl' => $context->dataUrl,
            'export' => $this->exports(),
            'colvis' => $this->pluginEnabled('columns'),
            'paging' => $this->paging(),
            'settings' => [
                'scroll' => $this->booleanSetting('scroll'),
                'compact' => $this->booleanSetting('compact'),
            ],
            'headerActions' => $this->pageHeader($context),
            'createUrl' => $headerReplacesCreate ? null : $context->createUrl,
            'showUrl' => $context->showUrl,
            'editUrl' => $context->editUrl,
            'destroyUrl' => $context->destroyUrl,
            'editors' => $inlineUrl === null ? [] : $editors,
            'editorAssets' => $inlineUrl === null ? '' : $this->editorAssets(),
            'inlineUrl' => $inlineUrl,
        ];
    }

    /**
     * Answer the rows request with the DataTables JSON.
     *
     * The request replaces the application request, then constrainListRequest() rewrites its input.
     * When the Context attribute is present and row actions are hidden, show, edit, and destroy on a
     * clone are set to null. A bound entity stores the context URLs. The JSON comes from ajax().
     *
     * @param  Request  $request  Incoming rows request, including paging, search, and column input. Its length is capped and search regex flags are forced off.
     * @return Responsable The ajax JSON wrapped so it can be returned as a response.
     */
    public function rows(Request $request): Responsable
    {
        app()->instance('request', $request);
        $this->constrainListRequest($request);

        $context = $request->attributes->get(Context::class);

        if ($context instanceof Context && ! $this->showsRowActions()) {
            $context = clone $context;
            $context->showUrl = null;
            $context->editUrl = null;
            $context->destroyUrl = null;
        }

        if ($context instanceof Context && $this->usesEntity()) {
            $this->bindScreen(
                $context->createUrl,
                $context->showUrl,
                $context->editUrl,
                $context->destroyUrl,
            );
        }

        return $this->asResponsable($this->ajax());
    }

    /**
     * Validate and store one inline cell, then return the refreshed row values.
     *
     * column must match an editor from editors() and the model must be fillable for that name; either
     * failure aborts with 404. When the index definition's scheme has that attribute, the edit
     * definition writes the submitted value. Otherwise the column InlineEditor validates value and
     * saves it inside a transaction, and a missing editor aborts with 404. The model is refreshed in
     * both cases.
     *
     * @param  Request  $request  Inline request. column is the attribute name and value is the submitted cell.
     * @param  Model  $model  Row being saved. isFillable() must accept the column name.
     * @return Responsable JSON whose data key is inlinePayload() for the saved column.
     */
    public function saveCell(Request $request, Model $model): Responsable
    {
        $name = (string) $request->input('column');
        $editor = collect($this->editors())->firstWhere('name', $name);

        abort_unless(is_array($editor), 404);
        abort_unless($model->isFillable($name), 404);

        $definition = $this->index()?->definition();
        $attribute = null;

        if ($definition !== null) {
            $scheme = $definition->scheme();

            if ($scheme->has($name)) {
                $attribute = $scheme->attribute($name);
            }
        }

        if ($definition !== null && $attribute instanceof EntityBlueprintAttribute) {
            $definition->getEditDefinition()->writeAttribute($request, $model, $attribute, $request->input('value'));
        } else {
            $inline = $this->inlineEditor($name);

            abort_if($inline === null, 404);

            $validated = Validator::make(
                ['value' => $request->input('value')],
                ['value' => $inline->validate()],
            )->validate();

            DB::transaction(fn () => $inline->save($model, $validated['value']));
        }

        $model->refresh();

        return $this->asResponsable(response()->json([
            'data' => $this->inlinePayload($model, $name),
        ]));
    }

    /**
     * Build the DataTables JSON for the current query.
     *
     * datatables.error is set to throw around prepare() and dataTable(), then restored to its previous
     * value. A QueryException is logged on Channel::NAME and answered with draw from the current
     * request, zero record counts, an empty data list, and the translated query error.
     *
     * @return JsonResponse The DataTables payload, or that error payload when the query throws QueryException.
     */
    public function ajax(): JsonResponse
    {
        $previous = config('datatables.error');
        config(['datatables.error' => 'throw']);

        try {
            return $this->prepare($this->dataTable($this->query()))->toJson();
        } catch (QueryException $exception) {
            Log::channel(Channel::NAME)->error($exception->getMessage(), [
                'exception' => $exception,
            ]);

            return new JsonResponse([
                'draw' => (int) request()->input('draw', 0),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => __('chikara::chikara.error.query'),
            ]);
        } finally {
            config(['datatables.error' => $previous]);
        }
    }

    /**
     * Build the values an inline save writes back into the row.
     *
     * visibleColumns() runs first. id is the model key and the column key starts as the stored
     * attribute. When inlineEditorShows() is true, that stored value moves to {name}__chikara_raw and
     * the column key becomes the render closure result, or the presenter result when no closure is
     * stored.
     *
     * @param  Model  $model  Row whose stored attribute is read. The same instance reuses the cached toArray() from storedAttribute().
     * @param  string  $name  Column name to read and, when an editor shows, to render.
     * @return array<string, mixed> id, the column value, and the raw key when the editor shows.
     */
    public function inlinePayload(Model $model, string $name): array
    {
        $this->visibleColumns();

        $stored = $this->storedAttribute($model, $name);
        $payload = [
            'id' => $model->getKey(),
            $name => $stored,
        ];

        if (! $this->inlineEditorShows($name)) {
            return $payload;
        }

        $render = $this->columnRenders[$name] ?? null;
        $payload[$name.'__chikara_raw'] = $stored;
        $payload[$name] = $render instanceof Closure
            ? $this->renderedColumn($render($model))
            : app(ValuePresenter::class)->present($model, $name, $stored, false);

        return $payload;
    }

    /**
     * Wrap the list query in an Eloquent DataTable.
     *
     * When the bound Index defines totalCount(), that integer becomes recordsTotal and Yajra skips
     * its count of this query. An Index without that method keeps Yajra's count. The builder passed
     * to totalCount() is a clone, so constraints added there stay out of the page query.
     *
     * @param  Builder  $query  Eloquent query DataTables::eloquent() reads.
     * @return EloquentDataTable The Yajra table before prepare() adds columns, filters, and order.
     */
    public function dataTable(Builder $query): EloquentDataTable
    {
        $table = DataTables::eloquent($query);
        $index = $this->index();

        if ($index !== null && method_exists($index, 'totalCount')) {
            $table->setTotalRecords($index->totalCount(clone $query));
        }

        return $table;
    }

    /**
     * Register one Yajra column and store the options that affect search, order, edit, and filter.
     *
     * A string is read as the label. label, data, orderable, exportable, printable, width, addClass,
     * and responsivePriority are applied when those keys are set. hidden true makes the column
     * invisible. searchable is taken from SearchableColumn::allows() for the query model:
     * searchable_explicit forces the explicit flag, otherwise the flag is explicit when searchable is
     * present, and a missing searchable key requests search. Alignment comes from
     * EntityColumn::alignment(), using left when align is missing or not a string. Alignment classes
     * are added unless addClass already contains chikara-actions and align was not passed. permission
     * or permissions install an allowsColumn() callback. render is stored as given.
     * orderLogic is kept only when it is a Closure. editable other than false or null stores an editor
     * definition; false, null, or a missing key removes one. An array filter stores name, label, type,
     * placeholder, and options, and keeps filter logic only when it is a Closure. The filters plugin
     * being off drops that column's filter instead.
     *
     * @param  string  $name  Column name passed to Column::make().
     * @param  array<string, mixed>|string  $options  Column options, or a string used as the label. Keys this method does not read are ignored. Defaults to an empty array, which leaves the Yajra defaults except for the search and alignment handling above.
     * @return Column The configured Yajra column.
     */
    protected function column(string $name, array|string $options = []): Column
    {
        if (is_string($options)) {
            $options = ['label' => $options];
        }

        $column = Column::make($name);

        if (isset($options['label'])) {
            $column->title($options['label']);
        }

        if (isset($options['data'])) {
            $column->data($options['data']);
        }

        foreach (['orderable', 'exportable', 'printable'] as $flag) {
            if (array_key_exists($flag, $options)) {
                $column->{$flag}((bool) $options[$flag]);
            }
        }

        $explicit = array_key_exists('searchable_explicit', $options)
            ? (bool) $options['searchable_explicit']
            : array_key_exists('searchable', $options);
        $requested = array_key_exists('searchable', $options) ? (bool) $options['searchable'] : true;
        $searchable = app(SearchableColumn::class)->allows($this->query()->getModel(), $name, $explicit, $requested);
        $column->searchable($searchable);

        if ($searchable) {
            $this->globalColumns[$name] = true;
        } else {
            unset($this->globalColumns[$name]);
        }

        if (array_key_exists('hidden', $options) && (bool) $options['hidden']) {
            $column->visible(false);
        }

        if (isset($options['width'])) {
            $column->width($options['width']);
        }

        if (isset($options['addClass'])) {
            $column->addClass($options['addClass']);
        }

        $align = EntityColumn::alignment(is_string($options['align'] ?? null) ? $options['align'] : 'left');
        $addedClass = (string) ($options['addClass'] ?? '');

        if (! str_contains($addedClass, 'chikara-actions') || array_key_exists('align', $options)) {
            $column->addClass('dt-head-'.$align.' dt-body-'.$align);
        }

        if (isset($options['responsivePriority'])) {
            $column->responsivePriority($options['responsivePriority']);
        }

        if (isset($options['permission']) || isset($options['permissions'])) {
            $rules = $this->permissionRules($options);
            $column->authorized(fn (): bool => $this->allowsColumn($rules));
        }

        if (isset($options['render'])) {
            $this->columnRenders[$column->name] = $options['render'];
        }

        $this->rememberColumnOrder($column->name, $options);

        if (array_key_exists('editable', $options) && $options['editable'] !== false && $options['editable'] !== null) {
            $definition = $this->editorDefinition($options['editable']);
            $configure = $options['editorConfigure'] ?? null;

            if ($configure instanceof Closure) {
                $definition['configure'] = $configure;
            }

            if (is_string($options['field'] ?? null) && $options['field'] !== '') {
                $definition['field'] = $options['field'];
            }

            $this->columnEditors[$column->name] = $definition;
        } else {
            unset($this->columnEditors[$column->name]);
        }

        if (! $this->pluginEnabled('filters')) {
            unset($this->columnFilters[$column->name], $this->columnFilterLogics[$column->name]);
        } elseif (isset($options['filter']) && is_array($options['filter'])) {
            $this->columnFilters[$column->name] = [
                'name' => $column->name,
                'label' => (string) ($options['label'] ?? $column->title),
                'type' => (string) ($options['filter']['type'] ?? 'text'),
                'placeholder' => (string) ($options['filter']['placeholder'] ?? ''),
                'options' => $this->filterOptions($options['filter']['options'] ?? []),
            ];

            if (($options['filter']['logic'] ?? null) instanceof Closure) {
                $this->columnFilterLogics[$column->name] = $options['filter']['logic'];
            } else {
                unset($this->columnFilterLogics[$column->name]);
            }
        }

        return $column;
    }

    /**
     * Collect role and permission names from column options.
     *
     * A string permissions value becomes one permission. An array is read for its permissions and
     * roles keys; a list without those keys contributes no names. The singular permission value is
     * appended to the permission list. names() drops empty strings.
     *
     * @param  array<string, mixed>  $options  Options that may contain permission and permissions. permissions may be a string or an array. permission may be one name or a list.
     * @return array{roles: list<string>, permissions: list<string>} The names allowsColumn() checks.
     */
    protected function permissionRules(array $options): array
    {
        $rules = $options['permissions'] ?? [];

        if (is_string($rules)) {
            $rules = ['permissions' => [$rules]];
        }

        $permissions = $this->names($rules['permissions'] ?? []);

        if (isset($options['permission'])) {
            $permissions = [...$permissions, ...$this->names($options['permission'])];
        }

        return [
            'roles' => $this->names($rules['roles'] ?? []),
            'permissions' => $permissions,
        ];
    }

    /**
     * Decide whether the current guard user may see a column with these rules.
     *
     * Empty role and permission lists allow the column. No user from Auth::guard(Chikara::guardName())
     * rejects it. A user who holds a role from config('chikara.superadmin_roles') is allowed.
     * hasAnyRole() allows it when a role matches. Otherwise any permission for which
     * AbilityChecker::allows() is true allows it.
     *
     * @param  array{roles: list<string>, permissions: list<string>}  $rules  Role and permission names, as returned by permissionRules().
     * @return bool True when the lists are empty, the user holds a superadmin role, or the user matches a role or a permission.
     */
    protected function allowsColumn(array $rules): bool
    {
        if ($rules['roles'] === [] && $rules['permissions'] === []) {
            return true;
        }

        $user = Auth::guard(Chikara::guardName())->user();

        if ($user === null) {
            return false;
        }

        if (Superadmin::allows($user)) {
            return true;
        }

        if ($this->hasAnyRole($user, $rules['roles'])) {
            return true;
        }

        foreach ($rules['permissions'] as $permission) {
            if (app(AbilityChecker::class)->allows($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Turn mixed names into a list of non-empty strings.
     *
     * The value is cast to an array, each entry is cast with strval, and empty strings are removed.
     *
     * @param  mixed  $values  One name or a list of names. Objects and other array-castable values are stringified entry by entry.
     * @return list<string> The remaining names, reindexed.
     */
    protected function names(mixed $values): array
    {
        return array_values(array_filter(
            array_map(strval(...), (array) $values),
            fn (string $value): bool => $value !== '',
        ));
    }

    /**
     * Report whether the user has any of the given roles.
     *
     * An empty role list, or a user with no hasRole() method, returns false. Each name is passed to
     * hasRole(). A throwable whose class is Spatie\Permission\Exceptions\RoleDoesNotExist is ignored.
     * Any other throwable is rethrown.
     *
     * @param  object  $user  Object that may expose hasRole(). Without that method this returns false.
     * @param  list<string>  $roles  Role names to test. An empty list returns false.
     * @return bool True when hasRole() accepts one of the names.
     */
    protected function hasAnyRole(object $user, array $roles): bool
    {
        if ($roles === [] || ! method_exists($user, 'hasRole')) {
            return false;
        }

        foreach ($roles as $role) {
            try {
                if ($user->hasRole($role)) {
                    return true;
                }
            } catch (\Throwable $e) {
                if ($e::class !== 'Spatie\\Permission\\Exceptions\\RoleDoesNotExist') {
                    throw $e;
                }
            }
        }

        return false;
    }

    /**
     * Attach cell rendering, raw editor values, the id, filters, and custom order to the DataTable.
     *
     * For each visible column, a showing inline editor adds {name}__chikara_raw from
     * storedAttribute(). A render Closure replaces the cell through renderedColumn() and is marked
     * raw. Otherwise a presenter kind other than null replaces the cell with the presented stored
     * value. Those raw names are passed to rawColumns(). id is the model key. only() keeps each column
     * data key, the raw keys, and id. whitelist() keeps the names of columns that are searchable or
     * orderable. ColumnFilters::apply() then receives the stored filters, their closures, the visible
     * names, and the global-search names among those columns. When the filters plugin is off, the
     * filter map and the closures are empty, so a request cannot filter by column, and the global
     * search names are still passed. Stored order closures are applied last.
     *
     * @param  EloquentDataTable  $dataTable  Table built from the list query.
     * @return EloquentDataTable The same table after those columns, filters, and orders are registered.
     */
    protected function prepare(EloquentDataTable $dataTable): EloquentDataTable
    {
        $columns = $this->visibleColumns();
        $model = $this->query()->getModel();
        $presenter = app(ValuePresenter::class);
        $raw = [];

        foreach ($columns as $column) {
            $name = $column->name;
            $render = $this->columnRenders[$name] ?? null;

            if ($this->inlineEditorShows($name)) {
                $raw[] = $name.'__chikara_raw';
                $dataTable->addColumn($name.'__chikara_raw', function (Model $model) use ($name) {
                    return $this->storedAttribute($model, $name);
                });
            }

            if ($render instanceof Closure) {
                $raw[] = $name;
                $dataTable->editColumn($name, function (Model $row) use ($render): string {
                    return $this->renderedColumn($render($row));
                });
            } elseif ($presenter->kind($model, $name, false) !== null) {
                $dataTable->editColumn($name, function (Model $row) use ($name, $presenter): mixed {
                    return $presenter->present($row, $name, $this->storedAttribute($row, $name), false);
                });
            }
        }

        if ($raw !== []) {
            $dataTable->rawColumns($raw);
        }

        $prepared = $dataTable
            ->addColumn('id', fn (Model $model) => $model->getKey())
            ->only([
                ...$columns->map(fn (Column $column) => $column->data)->all(),
                ...$raw,
                'id',
            ])
            ->whitelist(
                $columns
                    ->filter(fn (Column $column) => $column->searchable || $column->orderable)
                    ->map(fn (Column $column) => $column->name)
                    ->all()
            );

        $names = $columns->map(fn (Column $column): string => $column->name)->all();
        $filtersEnabled = $this->pluginEnabled('filters');

        app(ColumnFilters::class)->apply(
            $prepared,
            $filtersEnabled ? $this->columnFilters : [],
            $filtersEnabled ? $this->columnFilterLogics : [],
            $names,
            array_values(array_intersect(array_keys($this->globalColumns), $names)),
        );
        $this->applyColumnOrders($prepared);

        return $prepared;
    }

    /**
     * Store or drop the custom order closure for a column.
     *
     * @param  string  $name  Column name used as the storage key.
     * @param  array<string, mixed>  $options  Column options. orderLogic is kept only when it is a Closure. Any other value, including a missing key, removes a previously stored closure.
     */
    private function rememberColumnOrder(string $name, array $options): void
    {
        $logic = $options['orderLogic'] ?? null;

        if ($logic instanceof Closure) {
            $this->columnOrders[$name] = $logic;

            return;
        }

        unset($this->columnOrders[$name]);
    }

    /**
     * Register each stored order closure on the DataTable.
     *
     * The DataTables callback ignores a query that is not an Eloquent Builder. The direction given to
     * the closure is normalized by sortDirection().
     *
     * @param  EloquentDataTable  $dataTable  Table that receives orderColumn() for each stored closure.
     */
    private function applyColumnOrders(EloquentDataTable $dataTable): void
    {
        foreach ($this->columnOrders as $name => $logic) {
            $dataTable->orderColumn($name, function (mixed $query, string $direction) use ($logic): void {
                if (! $query instanceof Builder) {
                    return;
                }

                $logic($query, $this->sortDirection($direction));
            });
        }
    }

    /**
     * Normalize a DataTables order direction.
     *
     * @param  string  $direction  Direction text. The comparison is case-insensitive.
     * @return string "desc" when the lowercase value is desc, otherwise "asc".
     */
    private function sortDirection(string $direction): string
    {
        return strtolower($direction) === 'desc' ? 'desc' : 'asc';
    }

    /**
     * Normalize filter options into value and label pairs.
     *
     * The options are passed to FilterOptions::normalize(). An entry that already has value and label
     * is cast to strings. Any other entry uses its key as the value and the entry as the label.
     *
     * @param  array<mixed>  $options  Raw option list or map. Non-string values are cast to strings by the normalizer.
     * @return list<array{value: string, label: string}> The normalized options.
     */
    protected function filterOptions(array $options): array
    {
        return app(FilterOptions::class)->normalize($options);
    }

    /**
     * Make the InlineEditor registered for a column.
     *
     * visibleColumns() runs first, which rebuilds the column definitions. A stored class is used
     * when it is an InlineEditor subclass. Otherwise the resolver picks the default class for the
     * column type. Select, relation, and file have no class and return null. The instance is built
     * with the column name and the visible column title, or the name when that column has no title.
     * A stored closure runs after the constructor and before this method returns.
     *
     * @param  string  $name  Column name looked up in the editor definitions.
     * @return InlineEditor|null A new editor, or null when this column has no editor class.
     */
    public function inlineEditor(string $name): ?InlineEditor
    {
        $columns = $this->visibleColumns();
        $definition = $this->columnEditors[$name] ?? null;

        if ($definition === null) {
            return null;
        }

        $column = $columns->first(fn (Column $column): bool => $column->name === $name);

        return app(InlineEditorResolver::class)->make(
            $name,
            (string) ($column->title ?? $name),
            $definition,
            $this->query()->getModel(),
        );
    }

    /**
     * Normalize the editable option into an editor definition.
     *
     * An InlineEditor instance or subclass name becomes a definition with a null type, no options,
     * empty rules, and that class. Any other string is wrapped as the type. Any other non-array,
     * including true, false, and null, becomes an empty definition. The type is lowercased, and an
     * empty string is stored as null. Options are normalized when they are an array, otherwise they
     * are empty. Rules come from permissionRules().
     *
     * @param  mixed  $editable  An InlineEditor instance, a subclass name, a type string, or an array with type, options, permission, and permissions. Other values produce an empty definition and are not rejected here.
     * @return array{type: ?string, options: list<array{value: string, label: string}>, rules: array{roles: list<string>, permissions: list<string>}, class?: class-string<InlineEditor>} The stored definition. class is present only for an InlineEditor instance or subclass.
     */
    protected function editorDefinition(mixed $editable): array
    {
        $class = $this->inlineEditorClass($editable);

        if ($class !== null) {
            return [
                'type' => null,
                'options' => [],
                'rules' => ['roles' => [], 'permissions' => []],
                'class' => $class,
            ];
        }

        if (is_string($editable)) {
            $editable = ['type' => $editable];
        }

        if (! is_array($editable)) {
            $editable = [];
        }

        $type = isset($editable['type']) ? strtolower((string) $editable['type']) : null;

        return [
            'type' => $type === '' ? null : $type,
            'options' => $this->filterOptions(is_array($editable['options'] ?? null) ? $editable['options'] : []),
            'rules' => $this->permissionRules($editable),
        ];
    }

    /**
     * Read an InlineEditor class from the editable option.
     *
     * @param  mixed  $editable  An InlineEditor instance, whose class is returned, or a class name. A string is accepted only when the class exists and is a subclass of InlineEditor. Every other value is rejected by returning null.
     * @return class-string<InlineEditor>|null The class name, or null when the value is not an editor class.
     */
    private function inlineEditorClass(mixed $editable): ?string
    {
        if ($editable instanceof InlineEditor) {
            return $editable::class;
        }

        if (! is_string($editable) || ! class_exists($editable) || ! is_subclass_of($editable, InlineEditor::class)) {
            return null;
        }

        return $editable;
    }

    /**
     * Read one attribute from the model's array form.
     *
     * The first call for a model instance stores toArray(). A later call for that same instance reuses
     * the array. A different instance replaces the cache.
     *
     * @param  Model  $model  Row whose attributes are cached by object identity.
     * @param  string  $name  Attribute key in that array.
     * @return mixed The stored value, or null when the key is absent.
     */
    private function storedAttribute(Model $model, string $name): mixed
    {
        if ($this->storedModel !== $model) {
            $this->storedModel = $model;
            $this->storedRow = $model->toArray();
        }

        return $this->storedRow[$name] ?? null;
    }

    /**
     * Report whether a column may be edited under the current scheme.
     *
     * Scheme names are resolved once and reused. A null scheme allows every name. That includes a
     * missing index and an edit definition that throws InvalidArgumentException.
     *
     * @param  string  $name  Column or attribute name.
     * @return bool True when the scheme is null or the name is in it.
     */
    private function attributeInEditScheme(string $name): bool
    {
        if (! $this->editSchemeKnown) {
            $this->editSchemeNames = $this->resolveEditSchemeNames();
            $this->editSchemeKnown = true;
        }

        if ($this->editSchemeNames === null) {
            return true;
        }

        return in_array($name, $this->editSchemeNames, true);
    }

    /**
     * Read the edit-scheme attribute names, or null when there is nothing to enforce.
     *
     * A missing index returns null. InvalidArgumentException from the edit definition's scheme() also
     * returns null. Otherwise each attribute name on that scheme is collected.
     *
     * @return list<string>|null The attribute names, or null when the scheme is not available.
     */
    private function resolveEditSchemeNames(): ?array
    {
        $index = $this->index();

        if ($index === null) {
            return null;
        }

        try {
            $attributes = $index->definition()->getEditDefinition()->scheme();
        } catch (InvalidArgumentException) {
            return null;
        }

        $names = [];

        foreach ($attributes as $attribute) {
            $names[] = $attribute->name;
        }

        return $names;
    }

    /**
     * Report whether a column currently has a usable inline editor.
     *
     * This returns false when no definition is stored, allowsColumn() rejects its rules, the name is
     * outside the edit scheme, or InlineEditorResolver::resolve() returns null. The resolver receives
     * the column name as both the name and the label, plus the query model.
     *
     * @param  string  $name  Column name.
     * @return bool True when the resolver returns an editor.
     */
    private function inlineEditorShows(string $name): bool
    {
        $definition = $this->columnEditors[$name] ?? null;

        if ($definition === null || ! $this->allowsColumn($definition['rules']) || ! $this->attributeInEditScheme($name)) {
            return false;
        }

        return app(InlineEditorResolver::class)->resolve(
            $name,
            $name,
            $definition,
            $this->query()->getModel(),
        ) !== null;
    }

    /**
     * Return the authorized columns and rebuild the global-search column set.
     *
     * globalColumns is cleared first. columns() then runs, which fills search, filter, editor, and
     * order state again. Only columns for which isAuthorized() is true are kept.
     *
     * @return Collection<int, Column> The authorized columns, reindexed.
     */
    protected function visibleColumns(): Collection
    {
        $this->globalColumns = [];

        return collect($this->columns())
            ->filter(fn (Column $column) => $column->isAuthorized())
            ->values();
    }

    /**
     * Append the actions column when the row has actions to render.
     *
     * The list is returned unchanged when row actions are hidden or the row group has nothing left
     * to show. Otherwise an actions column is added with the translated actions label, search, order,
     * export, and print turned off, and the chikara-actions classes. Its render closure returns the
     * row group's HTML for the model key.
     *
     * @param  list<Column>  $columns  Columns already built.
     * @return list<Column> The same list, plus the actions column when one was added.
     */
    private function withActionColumn(array $columns): array
    {
        if (! $this->showsRowActions() || ! $this->rowGroup()->hasVisible($this->access())) {
            return $columns;
        }

        $columns[] = $this->column('actions', [
            'label' => __('chikara::chikara.actions'),
            'searchable' => false,
            'orderable' => false,
            'exportable' => false,
            'printable' => false,
            'addClass' => 'text-end text-nowrap chikara-actions',
            'render' => function (Model $row): HtmlString {
                return new HtmlString($this->rowGroup()->render(
                    $this->access(),
                    (string) $row->getKey(),
                ));
            },
        ]);

        return $columns;
    }

    /**
     * Build the header actions once for this screen.
     *
     * Create is the only action added, and only when its URL is set and an index is bound. The
     * index rowActions() method is not called here. A later call returns the same instance until
     * the screen or the index changes.
     *
     * @return ActionGroup The cached header group.
     */
    private function headerGroup(): ActionGroup
    {
        if ($this->headerGroup instanceof ActionGroup) {
            return $this->headerGroup;
        }

        $group = new ActionGroup;

        if ($this->screenCreate !== null && $this->index() !== null) {
            $group->add(Action::create($this->screenCreate, null));
        }

        $this->headerGroup = $group;

        return $group;
    }

    /**
     * Build the row actions once for this screen.
     *
     * Show, edit, and delete are added when their URLs are set and an index is bound. Each URL
     * may contain __ID__, replaced per row when the row is rendered. The index then receives the
     * group through rowActions(), so it can change the layout or the list. A later call returns
     * the same instance until the screen or the index changes.
     *
     * @return ActionGroup The cached row group.
     */
    private function rowGroup(): ActionGroup
    {
        if ($this->rowGroup instanceof ActionGroup) {
            return $this->rowGroup;
        }

        $group = new ActionGroup;

        if ($this->index() !== null) {
            $items = [];

            if ($this->screenShow !== null) {
                $items[] = Action::show($this->screenShow, null);
            }

            if ($this->screenEdit !== null) {
                $items[] = Action::edit($this->screenEdit, null);
            }

            if ($this->screenDelete !== null) {
                $items[] = Action::delete($this->screenDelete, null);
            }

            if ($items !== []) {
                $group->add(...$items);
            }

            $this->index()->rowActions($group);
        }

        $this->rowGroup = $group;

        return $group;
    }

    /**
     * Map the authorized Yajra columns into the arrays the client table expects.
     *
     * columns() is filtered with isAuthorized(). data, name, title, orderable, searchable, and visible
     * are always present. name and title fall back to data. orderable and searchable fall back to
     * true, and visible is true unless the attribute is exactly false. className is included when any
     * class remains, with chikara-no-export or chikara-no-print added when exportable or printable is
     * false and that token is not already present. width is included when it is set and not an empty
     * string. responsivePriority is included when it is set.
     *
     * @return list<array{data: mixed, name: mixed, title: mixed, orderable: bool, searchable: bool, visible: bool, className?: string, width?: mixed, responsivePriority?: mixed}> One array per authorized column.
     */
    protected function tableColumns(): array
    {
        $columns = collect($this->columns())
            ->filter(fn (object $column): bool => $column->isAuthorized());

        return $columns
            ->map(function (object $column): array {
                $attributes = $column->toArray();
                $mapped = [
                    'data' => $attributes['data'],
                    'name' => $attributes['name'] ?? $attributes['data'],
                    'title' => $attributes['title'] ?? $attributes['data'],
                    'orderable' => (bool) ($attributes['orderable'] ?? true),
                    'searchable' => (bool) ($attributes['searchable'] ?? true),
                    'visible' => ($attributes['visible'] ?? true) !== false,
                ];

                $class = trim((string) ($attributes['className'] ?? ''));

                if ($column->exportable === false && ! $this->classListed($class, 'chikara-no-export')) {
                    $class = trim($class.' chikara-no-export');
                }

                if ($column->printable === false && ! $this->classListed($class, 'chikara-no-print')) {
                    $class = trim($class.' chikara-no-print');
                }

                if ($class !== '') {
                    $mapped['className'] = $class;
                }

                if (isset($attributes['width']) && $attributes['width'] !== '') {
                    $mapped['width'] = $attributes['width'];
                }

                if (isset($attributes['responsivePriority'])) {
                    $mapped['responsivePriority'] = $attributes['responsivePriority'];
                }

                return $mapped;
            })
            ->values()
            ->all();
    }

    /**
     * Report whether a class attribute already contains a token.
     *
     * @param  string  $class  Class attribute. It is split on whitespace. An empty string has no tokens.
     * @param  string  $token  Token to find. The comparison is exact.
     * @return bool True when the token is one of the split parts.
     */
    private function classListed(string $class, string $token): bool
    {
        return in_array($token, preg_split('/\s+/', $class, -1, PREG_SPLIT_NO_EMPTY) ?: [], true);
    }

    /**
     * Cap the page length and force search regex off on the rows request.
     *
     * length is replaced with TableLimit::page(), using 10 when length is missing. When search is an
     * array, its regex entry becomes the string false. Each column whose search value is an array gets
     * the same regex entry. The merged array replaces the request input.
     *
     * @param  Request  $request  Rows request whose input is rewritten.
     */
    private function constrainListRequest(Request $request): void
    {
        $input = $request->all();
        $input['length'] = TableLimit::page($input['length'] ?? 10);

        if (isset($input['search']) && is_array($input['search'])) {
            $input['search']['regex'] = 'false';
        }

        if (isset($input['columns']) && is_array($input['columns'])) {
            foreach ($input['columns'] as $index => $column) {
                if (! is_array($column) || ! isset($column['search']) || ! is_array($column['search'])) {
                    continue;
                }

                $input['columns'][$index]['search']['regex'] = 'false';
            }
        }

        $request->merge($input);
    }

    /**
     * Turn a column render result into an HTML string.
     *
     * @param  mixed  $value  Render result. An Htmlable is returned from toHtml(). Anything else is cast to string and escaped with e().
     * @return string HTML for the cell.
     */
    private function renderedColumn(mixed $value): string
    {
        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        return e((string) $value);
    }

    /**
     * Wrap a Symfony response so it satisfies Responsable.
     *
     * @param  Response  $response  Response the wrapper returns from toResponse().
     * @return Responsable Anonymous wrapper that holds this response.
     */
    private function asResponsable(Response $response): Responsable
    {
        return new class($response) implements Responsable
        {
            /**
             * Store the response this wrapper returns.
             *
             * @param  Response  $response  Response toResponse() returns unchanged.
             * @return void
             */
            public function __construct(private Response $response) {}

            /**
             * Return the stored response.
             *
             * @param  mixed  $request  Ignored. The parameter is untyped and is not read.
             * @return Response The response given to the constructor.
             */
            public function toResponse($request): Response
            {
                return $this->response;
            }
        };
    }
}
