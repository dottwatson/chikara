<?php

namespace Chikara\DataTables;

use Chikara\Support\LikePattern;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Yajra\DataTables\EloquentDataTable;

/**
 * Column filters and global search for an Eloquent DataTable.
 *
 * apply() limits the filters to the visible columns, binds custom logic and number or date ranges,
 * and runs the global search from inside the table filter. While filtered() sees an active request
 * filter, the unfiltered record count is skipped.
 */
final class ColumnFilters
{
    /**
     * Keep the date bounds and the global search this filter set uses.
     *
     * @param  DateBound  $dates  Applies date comparisons for date filters.
     * @param  GlobalSearch  $search  Applies the global search keyword to the columns passed to apply().
     * @return void
     */
    public function __construct(
        private DateBound $dates,
        private GlobalSearch $search,
    ) {}

    /**
     * Bind column filters and the global search on the DataTable.
     *
     * When filtered() is true, skipTotalRecords() is called. Filter definitions are reduced to the
     * visible names. Custom logic is bound first, then number and date ranges that have no custom
     * logic. The table filter callback is registered with Yajra's global-search auto-filter turned
     * off. Inside it, a non-builder query is ignored; otherwise GlobalSearch::apply() runs and
     * applyHidden() adds the controls Yajra will not search.
     *
     * @param  EloquentDataTable  $dataTable  Table that receives skipTotalRecords(), filterColumn(), and filter().
     * @param  array<string, array{name: string, label: string, type: string, placeholder: string, options: list<array{value: string, label: string}>}>  $filters  Filter definitions keyed by column name. Keys outside $visible are dropped.
     * @param  array<string, Closure>  $logics  Custom filter closures keyed by column name. Each is later called with the builder, type, name, condition, and value.
     * @param  list<string>  $visible  Column names that may be filtered.
     * @param  list<string>  $globalColumns  Column names passed through to the global search.
     */
    public function apply(EloquentDataTable $dataTable, array $filters, array $logics, array $visible, array $globalColumns): void
    {
        if ($this->filtered()) {
            $dataTable->skipTotalRecords();
        }

        $filters = array_intersect_key($filters, array_flip($visible));

        $this->bindLogics($dataTable, $filters, $logics, $visible);
        $this->bindRanges($dataTable, $filters, $logics);

        $dataTable->filter(function (mixed $query) use ($filters, $logics, $globalColumns): void {
            if (! $query instanceof Builder) {
                return;
            }

            $this->search->apply($query, $globalColumns);
            $this->applyHidden($query, $filters, $logics);
        }, false);
    }

    /**
     * Register each visible custom filter so it runs once with the parsed arguments.
     *
     * A closure whose name is not in the visible list is ignored. The filter callback returns
     * immediately after the first call for that name. arguments() supplies the type, condition, and
     * value; a null result runs no logic.
     *
     * @param  EloquentDataTable  $dataTable  Table that receives filterColumn() for each visible closure.
     * @param  array<string, array{name: string, label: string, type: string, placeholder: string, options: list<array{value: string, label: string}>}>  $filters  Filter definitions used to parse the request. Only the entry for the closure name is read.
     * @param  array<string, Closure>  $logics  Closures keyed by column name. The closure receives the builder, the filter type, the column name, the condition, and the parsed value.
     * @param  list<string>  $visible  Names that may be bound. Other closure keys are skipped.
     */
    private function bindLogics(EloquentDataTable $dataTable, array $filters, array $logics, array $visible): void
    {
        $applied = [];

        foreach ($logics as $name => $logic) {
            if (! in_array($name, $visible, true)) {
                continue;
            }

            $dataTable->filterColumn($name, function (Builder $query) use ($name, $logic, $filters, &$applied): void {
                if (isset($applied[$name])) {
                    return;
                }

                $applied[$name] = true;
                $arguments = $this->arguments($name, $filters);

                if ($arguments === null) {
                    return;
                }

                $logic($query, $arguments['type'], $name, $arguments['condition'], $arguments['value']);
            });
        }
    }

    /**
     * Bind inclusive range filters for number and date columns that have no custom logic.
     *
     * Each request column is read for columnControl.range. A column is skipped when it has custom
     * logic, its filter is missing or not an array, its type is not number or date, or the range is
     * not an array. It is also skipped when neither end passes bound(). A date filter calls
     * DateBound::constrain() with >= and <= on the filter name. A number filter calls where() with
     * those operators after adding zero to the end. The filter name is used as the column, not a
     * qualified name.
     *
     * @param  EloquentDataTable  $dataTable  Table that receives filterColumn() for each accepted range.
     * @param  array<string, array{name: string, type: string}>  $filters  Filters keyed by column name. name is the column passed to the comparison.
     * @param  array<string, Closure>  $logics  Columns present here are skipped so the custom closure stays in charge.
     */
    private function bindRanges(EloquentDataTable $dataTable, array $filters, array $logics): void
    {
        foreach (request()->array('columns') as $column) {
            if (! is_array($column)) {
                continue;
            }

            $name = (string) ($column['name'] ?? '');
            $filter = $filters[$name] ?? null;
            $range = $column['columnControl']['range'] ?? null;

            if (isset($logics[$name]) || ! is_array($filter) || ! in_array($filter['type'], ['number', 'date'], true) || ! is_array($range)) {
                continue;
            }

            $from = trim((string) ($range['from'] ?? ''));
            $to = trim((string) ($range['to'] ?? ''));

            if (! $this->bound($filter['type'], $from) && ! $this->bound($filter['type'], $to)) {
                continue;
            }

            $dataTable->filterColumn($name, function (Builder $query) use ($filter, $from, $to): void {
                if ($filter['type'] === 'date') {
                    if ($this->bound('date', $from)) {
                        $this->dates->constrain($query, $filter['name'], '>=', $from);
                    }

                    if ($this->bound('date', $to)) {
                        $this->dates->constrain($query, $filter['name'], '<=', $to);
                    }

                    return;
                }

                if ($this->bound('number', $from)) {
                    $query->where($filter['name'], '>=', $from + 0);
                }

                if ($this->bound('number', $to)) {
                    $query->where($filter['name'], '<=', $to + 0);
                }
            });
        }
    }

    /**
     * Apply filters for request columns that this class treats as not searched by Yajra.
     *
     * A column is skipped when searchedByYajra() is true, when its name is empty, or when that name
     * has no filter. Custom logic is called with the parsed arguments when arguments() returns them,
     * and skipped when it returns null. Every other column is passed to applyBuiltin().
     *
     * @param  Builder  $query  Eloquent query the conditions are added to.
     * @param  array<string, array{name: string, type: string}>  $filters  Filters keyed by column name.
     * @param  array<string, Closure>  $logics  Custom logic keyed by column name. A matching closure receives the query, type, name, condition, and value.
     */
    private function applyHidden(Builder $query, array $filters, array $logics): void
    {
        foreach (request()->array('columns') as $column) {
            if (! is_array($column) || $this->searchedByYajra($column)) {
                continue;
            }

            $name = (string) ($column['name'] ?? '');

            if ($name === '' || ! isset($filters[$name])) {
                continue;
            }

            if (isset($logics[$name])) {
                $arguments = $this->arguments($name, $filters);

                if ($arguments === null) {
                    continue;
                }

                $logics[$name]($query, $arguments['type'], $name, $arguments['condition'], $arguments['value']);

                continue;
            }

            $this->applyBuiltin($query, $name, $column, $filters[$name]);
        }
    }

    /**
     * Apply one builtin column control to the query.
     *
     * The column is qualified through the query model. A list control uses whereIn of its string
     * values, and a missing or empty list does nothing. A number or date type with a range array
     * applies each end that bound() accepts, using DateBound for dates and where() after a numeric
     * cast for numbers, then returns. Search logic empty and notEmpty become whereNull and
     * whereNotNull. An empty search value, or the value range, does nothing. A missing condition
     * becomes contains for text and equal otherwise. notContains, starts, ends, and contains use LIKE,
     * with LikePattern for the pattern. equal and notEqual compare the trimmed text. The four
     * inequalities use a numeric cast when the value is numeric. An unknown condition does nothing.
     * Date columns with equal, notEqual, or those inequalities go through DateBound instead of
     * where().
     *
     * @param  Builder  $query  Query the condition is added to.
     * @param  string  $name  Column name. It is qualified on the query model; the filter name is not used.
     * @param  array<string, mixed>  $column  Request column. columnControl list, range, and search are read.
     * @param  array{name: string, type: string}  $filter  Filter whose type selects the control.
     */
    private function applyBuiltin(Builder $query, string $name, array $column, array $filter): void
    {
        $control = is_array($column['columnControl'] ?? null) ? $column['columnControl'] : [];
        $type = (string) $filter['type'];
        $qualified = $query->getModel()->qualifyColumn($name);

        if ($type === 'list') {
            $list = $control['list'] ?? [];

            if (! is_array($list) || $list === []) {
                return;
            }

            $query->whereIn($qualified, array_values(array_map(strval(...), $list)));

            return;
        }

        $range = is_array($control['range'] ?? null) ? $control['range'] : null;

        if (in_array($type, ['number', 'date'], true) && is_array($range)) {
            $from = trim((string) ($range['from'] ?? ''));
            $to = trim((string) ($range['to'] ?? ''));

            if ($type === 'date') {
                if ($this->bound('date', $from)) {
                    $this->dates->constrain($query, $qualified, '>=', $from);
                }

                if ($this->bound('date', $to)) {
                    $this->dates->constrain($query, $qualified, '<=', $to);
                }

                return;
            }

            if ($this->bound('number', $from)) {
                $query->where($qualified, '>=', $from + 0);
            }

            if ($this->bound('number', $to)) {
                $query->where($qualified, '<=', $to + 0);
            }

            return;
        }

        $search = is_array($control['search'] ?? null) ? $control['search'] : [];
        $condition = (string) ($search['logic'] ?? '');
        $value = trim((string) ($search['value'] ?? ''));

        if ($condition === 'empty') {
            $query->whereNull($qualified);

            return;
        }

        if ($condition === 'notEmpty') {
            $query->whereNotNull($qualified);

            return;
        }

        if ($value === '' || $value === 'range') {
            return;
        }

        if ($condition === '') {
            $condition = $type === 'text' ? 'contains' : 'equal';
        }

        $operator = match ($condition) {
            'notContains' => 'not like',
            'equal' => '=',
            'notEqual' => '!=',
            'starts', 'ends', 'contains' => 'like',
            'greater' => '>',
            'greaterOrEqual' => '>=',
            'less' => '<',
            'lessOrEqual' => '<=',
            default => null,
        };

        if ($operator === null) {
            return;
        }

        $compared = match ($condition) {
            'contains', 'notContains' => LikePattern::likePattern($value, 'contains'),
            'starts' => LikePattern::likePattern($value, 'starts'),
            'ends' => LikePattern::likePattern($value, 'ends'),
            'greater', 'greaterOrEqual', 'less', 'lessOrEqual' => is_numeric($value) ? $value + 0 : $value,
            default => $value,
        };

        if ($type === 'date' && in_array($condition, ['equal', 'notEqual', 'greater', 'greaterOrEqual', 'less', 'lessOrEqual'], true)) {
            $this->dates->constrain($query, $qualified, $operator, $value);

            return;
        }

        $query->where($qualified, $operator, $compared);
    }

    /**
     * Parse the request column control into the arguments a custom filter receives.
     *
     * A missing filter array, or no request column with this name, returns null. A list type returns
     * condition in and the string values, or null when the list is missing or empty. empty and
     * notEmpty return a null value. A number or date whose search value is range, whose condition is
     * between, or whose range is present returns between and the from/to strings, or null when both
     * ends are empty. Any other empty search value returns null. A missing condition becomes contains
     * for text and equal otherwise.
     *
     * @param  string  $name  Column name to find in the filters and in the request columns.
     * @param  array<string, array{name: string, type: string}>  $filters  Filter definitions. The entry for $name must be an array with a type.
     * @return array{type: string, condition: string, value: string|array<int, string>|null}|null The parsed arguments, or null when this column has nothing to apply.
     */
    private function arguments(string $name, array $filters): ?array
    {
        $filter = $filters[$name] ?? null;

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
     * Report whether this request column is marked searchable.
     *
     * @param  array<string, mixed>  $column  Request column. The searchable key is read. A missing key is treated as the string true.
     * @return bool True when searchable is boolean true or the string true. Every other present value is false.
     */
    private function searchedByYajra(array $column): bool
    {
        $flag = $column['searchable'] ?? 'true';

        return $flag === true || $flag === 'true';
    }

    /**
     * Report whether the request already constrains the rows.
     *
     * This is true when the global search.value is not blank after trimming. It is also true for a
     * request column when its search value is a non-blank string, its column-control list has values,
     * either range end is non-blank, its search logic is empty or notEmpty, or its search value is
     * neither blank nor range.
     *
     * @return bool True when any of those inputs is present.
     */
    private function filtered(): bool
    {
        if (trim((string) request()->input('search.value', '')) !== '') {
            return true;
        }

        foreach (request()->array('columns') as $column) {
            if (! is_array($column)) {
                continue;
            }

            $search = $column['search']['value'] ?? '';

            if (is_string($search) && trim($search) !== '') {
                return true;
            }

            if (! is_array($column['columnControl'] ?? null)) {
                continue;
            }

            $control = $column['columnControl'];
            $list = $control['list'] ?? [];

            if (is_array($list) && $list !== []) {
                return true;
            }

            $range = is_array($control['range'] ?? null) ? $control['range'] : [];
            $from = trim((string) ($range['from'] ?? ''));
            $to = trim((string) ($range['to'] ?? ''));

            if ($from !== '' || $to !== '') {
                return true;
            }

            $logic = (string) ($control['search']['logic'] ?? '');
            $value = trim((string) ($control['search']['value'] ?? ''));

            if ($logic === 'empty' || $logic === 'notEmpty' || ($value !== '' && $value !== 'range')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Report whether a range end is usable for its filter type.
     *
     * An empty string is rejected. Date values must match YYYY-MM-DD and checkdate() must accept that
     * month, day, and year. Every other type is accepted only when the value is numeric.
     *
     * @param  string  $type  Filter type. Only date is parsed as a calendar day.
     * @param  string  $value  Bound text from the request. An empty string returns false.
     * @return bool True when the value may be compared.
     */
    private function bound(string $type, string $value): bool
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
}
