<?php

namespace Chikara\DataTables;

use Chikara\Support\SchemaInspector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Apply one date comparison so a datetime column stays sargable.
 *
 * A DATE column, or a value that is not a calendar day, is compared directly. A DATETIME or
 * TIMESTAMP column and a YYYY-MM-DD value become a range of that day: the start is inclusive and
 * the next midnight is exclusive. Greater-than starts at the next day. Less-than stops before the
 * day. Not-equal is outside that range.
 */
final class DateBound
{
    /**
     * Keep the schema reader used to detect datetime columns.
     *
     * @param  SchemaInspector  $schema  Reads the column type of the query model.
     * @return void
     */
    public function __construct(private SchemaInspector $schema) {}

    /**
     * Add the date condition to the query.
     *
     * @param  Builder  $query  Query the condition is added to.
     * @param  string  $column  Column name, possibly qualified. The type is read from the bare name.
     * @param  string  $operator  Comparison operator. Anything other than >, >=, <, <=, and != becomes an equality range on a datetime day.
     * @param  string  $value  Bound value. A real calendar day on a datetime column is expanded to a day range.
     */
    public function constrain(Builder $query, string $column, string $operator, string $value): void
    {
        $bare = str_contains($column, '.') ? substr($column, (int) strrpos($column, '.') + 1) : $column;

        if (! $this->isDateTime($query, $bare) || ! $this->isDay($value)) {
            $query->where($column, $operator, $value);

            return;
        }

        $start = $value.' 00:00:00';
        $next = Carbon::parse($value)->addDay()->startOfDay()->format('Y-m-d H:i:s');

        match ($operator) {
            '>' => $query->where($column, '>=', $next),
            '>=' => $query->where($column, '>=', $start),
            '<' => $query->where($column, '<', $start),
            '<=' => $query->where($column, '<', $next),
            '!=' => $query->where(function (Builder $group) use ($column, $start, $next): void {
                $group->where($column, '<', $start)->orWhere($column, '>=', $next);
            }),
            default => $query->where($column, '>=', $start)->where($column, '<', $next),
        };
    }

    /**
     * Detect a datetime or timestamp column.
     *
     * @param  Builder  $query  Query whose model is inspected.
     * @param  string  $column  Bare column name.
     * @return bool True when the schema type contains "datetime" or "timestamp".
     */
    private function isDateTime(Builder $query, string $column): bool
    {
        $type = strtolower((string) $this->schema->type($query->getModel(), $column));

        return str_contains($type, 'datetime') || str_contains($type, 'timestamp');
    }

    /**
     * Accept a real YYYY-MM-DD date.
     *
     * @param  string  $value  Candidate day.
     * @return bool True when the text is that shape and checkdate() accepts it.
     */
    private function isDay(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
