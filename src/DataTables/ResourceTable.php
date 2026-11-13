<?php

namespace Chikara\DataTables;

use Chikara\Support\Authorizes;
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

    public function ajax(): JsonResponse
    {
        return $this->prepare($this->dataTable($this->query()))->toJson();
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

        foreach ($this->columnRenders as $name => $render) {
            if ($columns->contains(fn (Column $column): bool => $column->name === $name)) {
                $dataTable->editColumn($name, $render);
            }
        }

        $prepared = $dataTable
            ->addColumn('id', fn (Model $model) => $model->getKey())
            ->only([
                ...$columns->map(fn (Column $column) => $column->data)->all(),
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
