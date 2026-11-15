<?php

namespace Chikara\DataTables;

use Chikara\Console\ColumnField;
use Chikara\Support\Authorizes;
use Chikara\Support\LocaleFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Facades\DataTables;
use Yajra\DataTables\Html\Column;

abstract class ResourceTable
{
    /**
     * @var array<string, \Closure>
     */
    protected array $columnRenders = [];

    /**
     * @var array<string, array{name: string, label: string, type: string, placeholder: string, options: list<array{value: string, label: string}>}>
     */
    protected array $columnFilters = [];

    /**
     * @var array<string, \Closure>
     */
    protected array $columnFilterLogics = [];

    /**
     * @var array<string, array{type: ?string, options: list<array{value: string, label: string}>, rules: array{roles: list<string>, permissions: list<string>}, class?: class-string<InlineEditor>}>
     */
    protected array $columnEditors = [];

    /**
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $schemaColumns = null;

    private string $surfaceAssets = '';

    private ?Model $storedModel = null;

    /**
     * @var array<string, mixed>
     */
    private array $storedRow = [];

    /**
     * @var list<string>
     */
    private const EDITOR_TYPES = ['text', 'textarea', 'number', 'date', 'datetime', 'time', 'select', 'boolean'];

    /**
     * @return list<Column>
     */
    abstract public function columns(): array;

    abstract public function query(): Builder;

    /**
     * @return list<array{name: string, label: string, type: string, placeholder: string, options: list<array{value: string, label: string}>}>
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
     * @return list<array{name: string, type: string, nullable: bool, max: ?int, options: list<array{value: string, label: string}>}>
     */
    public function editors(): array
    {
        $this->surfaceAssets = '';
        $visible = $this->visibleColumns()->map(fn (Column $column) => $column->name)->all();
        $model = $this->query()->getModel();
        $schema = $this->schemaColumns($model);
        $editors = [];

        foreach ($this->columnEditors as $name => $definition) {
            if (! in_array($name, $visible, true) || ! $this->allowsColumn($definition['rules'])) {
                continue;
            }

            $column = $this->visibleColumns()->first(fn (Column $column): bool => $column->name === $name);
            $label = (string) ($column->title ?? $name);
            $editor = is_string($definition['class'] ?? null)
                ? $this->surfaceEditor($name, $label, $definition['class'])
                : $this->resolveEditor($name, $definition, $model, $schema[$name] ?? null);

            if ($editor !== null) {
                $editors[] = $editor;
            }
        }

        return $editors;
    }

    /**
     * Script and stylesheet tags lifted out of inline-editor views.
     * They belong on the page, not inside the modal body.
     */
    public function editorAssets(): string
    {
        $this->editors();

        return $this->surfaceAssets;
    }

    public function ajax(): JsonResponse
    {
        return $this->prepare($this->dataTable($this->query()))->toJson();
    }

    /**
     * Values the inline editor writes back into the row.
     *
     * The column key is what the cell shows. Every inline editor also receives
     * `{name}__chikara_raw`, the stored attribute.
     *
     * @return array<string, mixed>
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
        $payload[$name] = $render instanceof \Closure
            ? $render($model)
            : $this->presentStored($model, $name, $stored);

        return $payload;
    }

    public function dataTable(Builder $query): EloquentDataTable
    {
        return DataTables::eloquent($query);
    }

    /**
     * @param  array<string, mixed>|string  $options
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

        foreach (['searchable', 'orderable', 'exportable', 'printable'] as $flag) {
            if (array_key_exists($flag, $options)) {
                $column->{$flag}((bool) $options[$flag]);
            }
        }

        if (isset($options['width'])) {
            $column->width($options['width']);
        }

        if (isset($options['addClass'])) {
            $column->addClass($options['addClass']);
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

        if (array_key_exists('editable', $options) && $options['editable'] !== false && $options['editable'] !== null) {
            $this->columnEditors[$column->name] = $this->editorDefinition($options['editable']);
        } else {
            unset($this->columnEditors[$column->name]);
        }

        if (isset($options['filter']) && is_array($options['filter'])) {
            $this->columnFilters[$column->name] = [
                'name' => $column->name,
                'label' => (string) ($options['label'] ?? $column->title),
                'type' => (string) ($options['filter']['type'] ?? 'text'),
                'placeholder' => (string) ($options['filter']['placeholder'] ?? ''),
                'options' => $this->filterOptions($options['filter']['options'] ?? []),
            ];

            if (($options['filter']['logic'] ?? null) instanceof \Closure) {
                $this->columnFilterLogics[$column->name] = $options['filter']['logic'];
            } else {
                unset($this->columnFilterLogics[$column->name]);
            }
        }

        return $column;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{roles: list<string>, permissions: list<string>}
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
     * @param  array{roles: list<string>, permissions: list<string>}  $rules
     */
    protected function allowsColumn(array $rules): bool
    {
        if ($rules['roles'] === [] && $rules['permissions'] === []) {
            return true;
        }

        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if ($this->hasAnyRole($user, $rules['roles'])) {
            return true;
        }

        foreach ($rules['permissions'] as $permission) {
            if (Authorizes::can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    protected function names(mixed $values): array
    {
        return array_values(array_filter(
            array_map(strval(...), (array) $values),
            fn (string $value): bool => $value !== '',
        ));
    }

    /**
     * @param  list<string>  $roles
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

    protected function prepare(EloquentDataTable $dataTable): EloquentDataTable
    {
        $columns = $this->visibleColumns();
        $model = $this->query()->getModel();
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

            if ($render instanceof \Closure) {
                $raw[] = $name;
                $dataTable->editColumn($name, $render);
            } elseif ($this->displayKind($name, $model) !== null) {
                $dataTable->editColumn($name, function (Model $row) use ($name) {
                    return $this->presentStored($row, $name, $this->storedAttribute($row, $name));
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

        $this->applyLogicFilters($prepared);
        $this->applyRangeFilters($prepared);

        return $prepared;
    }

    /**
     * A logic closure replaces Yajra's search for that column. Yajra calls the
     * handler twice, from the column search and from ColumnControl, so the
     * closure itself runs once.
     */
    protected function applyLogicFilters(EloquentDataTable $dataTable): void
    {
        $visible = $this->visibleColumns()->map(fn (Column $column) => $column->name)->all();
        $applied = [];

        foreach ($this->columnFilterLogics as $name => $logic) {
            if (! in_array($name, $visible, true)) {
                continue;
            }

            $dataTable->filterColumn($name, function (Builder $query, string $keyword) use ($name, $logic, &$applied): void {
                $global = trim((string) request()->input('search.value', ''));
                $terms = preg_split('/\s+/', $global, -1, PREG_SPLIT_NO_EMPTY) ?: [];

                if ($terms !== [] && in_array($keyword, $terms, true) && ! isset($applied['global:'.$name.':'.$keyword])) {
                    $applied['global:'.$name.':'.$keyword] = true;
                    $column = $query->getModel()->qualifyColumn($name);
                    $wrapped = $query->getQuery()->getGrammar()->wrap($column);
                    $query->whereRaw('lower('.$wrapped.') like ?', ['%'.mb_strtolower($global, 'UTF-8').'%']);

                    return;
                }

                if (isset($applied[$name])) {
                    return;
                }

                $applied[$name] = true;
                $arguments = $this->filterLogicArguments($name);

                if ($arguments === null) {
                    return;
                }

                $logic($query, $arguments['type'], $name, $arguments['condition'], $arguments['value']);
            });
        }
    }

    /**
     * @return array{type: string, condition: string, value: string|array<int, string>|null}|null
     */
    private function filterLogicArguments(string $name): ?array
    {
        $filter = $this->columnFilters[$name] ?? null;

        if (! is_array($filter)) {
            return null;
        }

        $column = collect(request()->array('columns'))
            ->first(fn (mixed $column): bool => is_array($column) && (string) ($column['name'] ?? '') === $name);

        if (! is_array($column)) {
            return null;
        }

        $type = $filter['type'];
        $control = is_array($column['columnControl'] ?? null) ? $column['columnControl'] : [];

        if ($type === 'list') {
            $list = $control['list'] ?? [];

            if (! is_array($list) || $list === []) {
                return null;
            }

            return [
                'type' => $type,
                'condition' => 'in',
                'value' => array_values(array_map(strval(...), $list)),
            ];
        }

        $search = is_array($control['search'] ?? null) ? $control['search'] : [];
        $condition = (string) ($search['logic'] ?? '');
        $value = trim((string) ($search['value'] ?? ''));
        $range = is_array($control['range'] ?? null) ? $control['range'] : null;

        if ($condition === 'empty' || $condition === 'notEmpty') {
            return [
                'type' => $type,
                'condition' => $condition,
                'value' => null,
            ];
        }

        if (in_array($type, ['number', 'date'], true) && ($value === 'range' || $condition === 'between' || $range !== null)) {
            $from = trim((string) ($range['from'] ?? ''));
            $to = trim((string) ($range['to'] ?? ''));

            if ($from === '' && $to === '') {
                return null;
            }

            return [
                'type' => $type,
                'condition' => 'between',
                'value' => [$from, $to],
            ];
        }

        if ($value === '') {
            return null;
        }

        if ($condition === '') {
            $condition = $type === 'text' ? 'contains' : 'equal';
        }

        return [
            'type' => $type,
            'condition' => $condition,
            'value' => $value,
        ];
    }

    /**
     * A range has two bounds. ColumnControl only submits one search value, so the
     * client sends the word "range" and the bounds beside it. This handler consumes
     * that request; otherwise Yajra would compare the column to the word "range".
     */
    protected function applyRangeFilters(EloquentDataTable $dataTable): void
    {
        $filters = collect($this->filters())->keyBy('name');

        foreach (request()->array('columns') as $column) {
            if (! is_array($column)) {
                continue;
            }

            $name = (string) ($column['name'] ?? '');
            $filter = $filters->get($name);
            $range = $column['columnControl']['range'] ?? null;

            if (isset($this->columnFilterLogics[$name])) {
                continue;
            }

            if (! is_array($filter) || ! in_array($filter['type'], ['number', 'date'], true) || ! is_array($range)) {
                continue;
            }

            $from = trim((string) ($range['from'] ?? ''));
            $to = trim((string) ($range['to'] ?? ''));

            if (! $this->rangeBound($filter['type'], $from) && ! $this->rangeBound($filter['type'], $to)) {
                continue;
            }

            $dataTable->filterColumn($name, function (Builder $query) use ($filter, $from, $to): void {
                if ($filter['type'] === 'date') {
                    if ($this->rangeBound('date', $from)) {
                        $query->whereDate($filter['name'], '>=', $from);
                    }

                    if ($this->rangeBound('date', $to)) {
                        $query->whereDate($filter['name'], '<=', $to);
                    }

                    return;
                }

                if ($this->rangeBound('number', $from)) {
                    $query->where($filter['name'], '>=', $from + 0);
                }

                if ($this->rangeBound('number', $to)) {
                    $query->where($filter['name'], '<=', $to + 0);
                }
            });
        }
    }

    /**
     * @param  array<mixed>  $options
     * @return list<array{value: string, label: string}>
     */
    protected function filterOptions(array $options): array
    {
        $normalized = [];

        foreach ($options as $key => $value) {
            if (is_array($value) && array_key_exists('value', $value) && array_key_exists('label', $value)) {
                $normalized[] = [
                    'value' => (string) $value['value'],
                    'label' => (string) $value['label'],
                ];

                continue;
            }

            $normalized[] = [
                'value' => (string) $key,
                'label' => (string) $value,
            ];
        }

        return $normalized;
    }

    private function rangeBound(string $type, string $value): bool
    {
        if ($value === '') {
            return false;
        }

        if ($type === 'date') {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
                return false;
            }

            return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
        }

        return is_numeric($value);
    }

    public function inlineEditor(string $name): ?InlineEditor
    {
        $this->visibleColumns();

        $class = $this->columnEditors[$name]['class'] ?? null;

        if (! is_string($class) || ! is_subclass_of($class, InlineEditor::class)) {
            return null;
        }

        $column = $this->visibleColumns()->first(fn (Column $column): bool => $column->name === $name);

        return new $class($name, (string) ($column->title ?? $name));
    }

    /**
     * @return array{type: ?string, options: list<array{value: string, label: string}>, rules: array{roles: list<string>, permissions: list<string>}, class?: class-string<InlineEditor>}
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
     * @return array{body: string, assets: string}
     */
    private function splitSurfaceMarkup(string $html): array
    {
        $assets = '';

        foreach (['/<script\b[^>]*>.*?<\/script>/is', '/<link\b[^>]*>/is'] as $pattern) {
            $html = preg_replace_callback($pattern, function (array $match) use (&$assets): string {
                $assets .= $match[0];

                return '';
            }, $html) ?? $html;
        }

        return [
            'body' => trim($html),
            'assets' => $assets,
        ];
    }

    /**
     * @return class-string<InlineEditor>|null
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
     * @param  class-string<InlineEditor>  $class
     * @return array{name: string, label: string, type: string, nullable: bool, max: null, options: list<empty>, surface: string, size: ?string, side: ?string, width: ?int, body: string}|null
     */
    private function surfaceEditor(string $name, string $label, string $class): ?array
    {
        if (! is_subclass_of($class, InlineEditor::class)) {
            return null;
        }

        $instance = new $class($name, $label);
        $markup = $this->splitSurfaceMarkup($instance->render(null));
        $this->surfaceAssets .= $markup['assets'];

        return [
            'name' => $name,
            'label' => $instance->label,
            'type' => 'surface',
            'nullable' => true,
            'max' => null,
            'options' => [],
            'surface' => $instance->surface(),
            'size' => $instance->size(),
            'side' => $instance->side(),
            'width' => $instance->width(),
            'body' => $markup['body'],
        ];
    }

    /**
     * @param  array{type: ?string, options: list<array{value: string, label: string}>, rules: array{roles: list<string>, permissions: list<string>}}  $definition
     * @param  array<string, mixed>|null  $schema
     * @return array{name: string, type: string, nullable: bool, max: ?int, options: list<array{value: string, label: string}>}|null
     */
    private function resolveEditor(string $name, array $definition, Model $model, ?array $schema): ?array
    {
        $type = $definition['type'];
        $options = $definition['options'];
        $nullable = (bool) ($schema['nullable'] ?? true);
        $max = null;

        if ($type === null) {
            $fromCast = $this->typeFromCast($model, $name);

            if ($fromCast !== null) {
                $type = $fromCast;
            }
        }

        if (($type === null || ($type === 'select' && $options === [])) && is_array($schema)) {
            $column = $schema;
            $column['auto_increment'] = (bool) ($schema['auto_increment'] ?? false);
            $column['generation'] = $schema['generation'] ?? null;
            $interpreted = ColumnField::interpret($column);

            if ($interpreted !== null) {
                $type ??= match ($interpreted->kind) {
                    'money' => 'number',
                    'enum' => 'select',
                    'text' => $this->schemaIsLongText($schema) ? 'textarea' : 'text',
                    default => $interpreted->kind,
                };

                if ($options === []) {
                    $options = $this->filterOptions($interpreted->options);
                }

                $max = $interpreted->max;
                $nullable = ! $interpreted->required;
            }
        }

        if (! is_string($type) || ! in_array($type, self::EDITOR_TYPES, true)) {
            return null;
        }

        if ($type === 'boolean' && $options === []) {
            $options = $this->filterOptions(['0' => 'No', '1' => 'Sì']);
        }

        if ($type === 'select' && $options === []) {
            return null;
        }

        return [
            'name' => $name,
            'type' => $type,
            'nullable' => $nullable,
            'max' => $max,
            'options' => $options,
        ];
    }

    private function typeFromCast(Model $model, string $name): ?string
    {
        $cast = $model->getCasts()[$name] ?? null;

        if (! is_string($cast)) {
            return null;
        }

        $cast = strtolower($cast);

        if (str_starts_with($cast, 'decimal')) {
            return 'number';
        }

        return match ($cast) {
            'date', 'immutable_date' => 'date',
            'datetime', 'immutable_datetime', 'timestamp', 'immutable_timestamp' => 'datetime',
            'bool', 'boolean' => 'boolean',
            'int', 'integer', 'float', 'double', 'real' => 'number',
            'array', 'json', 'collection', 'object' => 'textarea',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function schemaIsLongText(array $schema): bool
    {
        return in_array(strtolower((string) ($schema['type_name'] ?? '')), ['text', 'tinytext', 'mediumtext', 'longtext', 'json'], true);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function schemaColumns(Model $model): array
    {
        if ($this->schemaColumns !== null) {
            return $this->schemaColumns;
        }

        $this->schemaColumns = [];

        try {
            $columns = $model->getConnection()->getSchemaBuilder()->getColumns($model->getTable());
        } catch (\Throwable) {
            return $this->schemaColumns;
        }

        foreach ($columns as $column) {
            if (is_array($column) && isset($column['name'])) {
                $this->schemaColumns[(string) $column['name']] = $column;
            }
        }

        return $this->schemaColumns;
    }

    private function presentStored(Model $model, string $name, mixed $stored): mixed
    {
        $kind = $this->displayKind($name, $model);

        if ($kind === null) {
            return $stored;
        }

        return LocaleFormat::present(
            $kind,
            $stored,
            $kind === 'decimal' ? $this->decimalScale($model, $name) : 0,
        );
    }

    private function displayKind(string $name, Model $model): ?string
    {
        if (isset($this->columnRenders[$name]) || $name === $model->getKeyName() || str_ends_with($name, '_id')) {
            return null;
        }

        $schema = $this->schemaColumns($model)[$name] ?? null;

        if (is_array($schema) && ($schema['auto_increment'] ?? false)) {
            return null;
        }

        $cast = strtolower((string) ($model->getCasts()[$name] ?? ''));

        if (str_starts_with($cast, 'decimal')) {
            return 'decimal';
        }

        $fromCast = match ($cast) {
            'date', 'immutable_date' => 'date',
            'datetime', 'immutable_datetime', 'timestamp', 'immutable_timestamp' => 'datetime',
            'int', 'integer' => 'integer',
            'float', 'double', 'real' => 'decimal',
            default => null,
        };

        if ($fromCast !== null) {
            return $fromCast;
        }

        if (! is_array($schema)) {
            return null;
        }

        $typeName = strtolower((string) ($schema['type_name'] ?? ''));
        $type = strtolower((string) ($schema['type'] ?? ''));

        if ($typeName === 'tinyint' || str_starts_with($type, 'tinyint')) {
            return null;
        }

        return match ($typeName) {
            'date' => 'date',
            'datetime', 'timestamp' => 'datetime',
            'time' => 'time',
            'decimal', 'numeric', 'float', 'double', 'real' => 'decimal',
            'int', 'integer', 'bigint', 'smallint', 'mediumint' => 'integer',
            default => null,
        };
    }

    private function decimalScale(Model $model, string $name): int
    {
        $cast = strtolower((string) ($model->getCasts()[$name] ?? ''));

        if (preg_match('/^decimal:(\d+)/', $cast, $match)) {
            return (int) $match[1];
        }

        $type = strtolower((string) ($this->schemaColumns($model)[$name]['type'] ?? ''));

        if (preg_match('/(?:decimal|numeric)\(\d+,\s*(\d+)\)/', $type, $match)) {
            return (int) $match[1];
        }

        return 2;
    }

    private function storedAttribute(Model $model, string $name): mixed
    {
        if ($this->storedModel !== $model) {
            $this->storedModel = $model;
            $this->storedRow = $model->toArray();
        }

        return $this->storedRow[$name] ?? null;
    }

    private function inlineEditorShows(string $name): bool
    {
        $definition = $this->columnEditors[$name] ?? null;

        if ($definition === null || ! $this->allowsColumn($definition['rules'])) {
            return false;
        }

        $model = $this->query()->getModel();

        return $this->resolveEditor($name, $definition, $model, $this->schemaColumns($model)[$name] ?? null) !== null;
    }

    /**
     * @return Collection<int, Column>
     */
    protected function visibleColumns(): Collection
    {
        return collect($this->columns())
            ->filter(fn (Column $column) => $column->isAuthorized())
            ->values();
    }
}
