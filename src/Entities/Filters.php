<?php

namespace Chikara\Entities;

use Chikara\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * The filter set built from the listable attributes of one blueprint.
 *
 * The constructor keeps a filter only for attributes that are listable and whose column type has a
 * filter widget. named() reads that set and returns null for an unknown name. filter() is the
 * explicit lookup: the name must be an attribute of the scheme, and a non-listable or unfilterable
 * attribute still returns a filter built for that call.
 */
final class Filters
{
    /** @var array<string, Filter> */
    private array $filters = [];

    /**
     * Build the default filters from the blueprint.
     *
     * @param  EntityBlueprint  $blueprint  Scheme whose attributes are scanned.
     * @return void
     */
    public function __construct(private EntityBlueprint $blueprint)
    {
        foreach ($this->blueprint->all() as $attribute) {
            if (! $attribute->listable || $attribute->type->filterType() === null) {
                continue;
            }

            $this->filters[$attribute->name] = Filter::fromAttribute($attribute);
        }
    }

    /**
     * Return the stored filter for this attribute name.
     *
     * @param  string  $name  Attribute name.
     * @return Filter|null The filter, or null when this name has no stored filter.
     */
    public function named(string $name): ?Filter
    {
        return $this->filters[$name] ?? null;
    }

    /**
     * Return the filter for a scheme attribute, creating one when it was not stored.
     *
     * @param  string  $name  Attribute name. A name that is not on the blueprint throws InvalidArgumentException.
     * @return Filter The stored filter, or a new one from the attribute when the attribute is not listable or has no filter widget.
     */
    public function filter(string $name): Filter
    {
        if (! $this->blueprint->has($name)) {
            throw new InvalidArgumentException("filter() richiede un attributo dello scheme [{$name}].");
        }

        $attribute = $this->blueprint->attribute($name);

        if (! $attribute->listable || $attribute->type->filterType() === null) {
            return Filter::fromAttribute($attribute);
        }

        return $this->filters[$name];
    }

    /**
     * List the filters the constructor stored.
     *
     * @return list<Filter> Stored filters, in blueprint order.
     */
    public function filters(): array
    {
        return array_values($this->filters);
    }

    /**
     * Add one filter condition to the query.
     *
     * The column name is used as given. Qualify it before calling when the query joins
     * another table. The condition selects the comparison. An unknown condition, a blank
     * comparison value, an empty list, or a between whose ends are both blank adds nothing.
     * contains, notContains, starts, and ends use a LIKE pattern with escaped wildcards.
     * equal, notEqual, and the four inequalities use where(). A numeric inequality value is
     * cast to a number. empty and notEmpty ignore the value and test null. between applies
     * each non-blank end, >= for the first and <= for the second, casting a numeric end.
     * in uses whereIn of the string values.
     *
     * @param  string  $fieldName  Column name, already qualified when the query needs a table prefix.
     * @param  string  $condition  contains, notContains, equal, notEqual, starts, ends, greater, greaterOrEqual, less, lessOrEqual, empty, notEmpty, between, or in.
     * @param  string|array<int, string>|null  $value  Comparison text, null for empty and notEmpty, [from, to] for between, or the selected values for in.
     * @param  Builder  $query  Eloquent query the condition is added to.
     * @return Builder
     */
    public function apply(string $fieldName, string $condition, string|array|null $value, Builder $query): Builder
    {
        if ($condition === 'empty') {
            $query->whereNull($fieldName);

            return $query;
        }

        if ($condition === 'notEmpty') {
            $query->whereNotNull($fieldName);

            return $query;
        }

        if ($condition === 'in') {
            if (! is_array($value) || $value === []) {
                return $query;
            }

            $query->whereIn($fieldName, array_values(array_map(strval(...), $value)));

            return $query;
        }

        if ($condition === 'between') {
            if (! is_array($value)) {
                return $query;
            }

            $from = trim((string) ($value[0] ?? ''));
            $to = trim((string) ($value[1] ?? ''));

            if ($from !== '') {
                $query->where($fieldName, '>=', $this->numeric($from));
            }

            if ($to !== '') {
                $query->where($fieldName, '<=', $this->numeric($to));
            }

            return $query;
        }

        if (! is_string($value)) {
            return  $query;
        }

        $value = trim($value);

        if ($value === '') {
            return $query;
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
            return $query;
        }

        $compared = match ($condition) {
            'contains', 'notContains' => LikePattern::likePattern($value, 'contains'),
            'starts' => LikePattern::likePattern($value, 'starts'),
            'ends' => LikePattern::likePattern($value, 'ends'),
            'greater', 'greaterOrEqual', 'less', 'lessOrEqual' => $this->numeric($value),
            default => $value,
        };

        $query->where($fieldName, $operator, $compared);

        return $query;
    }

    /**
     * Cast a numeric comparison end to a number.
     *
     * @param  string  $value  Trimmed comparison text.
     * @return int|float|string The number when the text is numeric, otherwise the text.
     */
    private function numeric(string $value): int|float|string
    {
        if (! is_numeric($value)) {
            return $value;
        }

        return $value + 0;
    }
}
