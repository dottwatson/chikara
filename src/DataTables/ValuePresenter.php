<?php

namespace Chikara\DataTables;

use Chikara\Support\LocaleFormat;
use Chikara\Support\SchemaInspector;
use Illuminate\Database\Eloquent\Model;

/**
 * Format a stored list value for display, using the application locale.
 *
 * present() leaves the stored value unchanged when kind() has no format. Primary keys, names
 * ending in _id, auto-increment columns, rendered columns, and tinyint columns are not formatted.
 * Decimal scale comes from a decimal cast or from the column type, and otherwise is 2.
 */
final class ValuePresenter
{
    /**
     * Keep the schema reader used to detect column types.
     *
     * @param  SchemaInspector  $schema  Reads the column metadata of the model.
     * @return void
     */
    public function __construct(private SchemaInspector $schema) {}

    /**
     * Format one cell when its kind is known.
     *
     * @param  Model  $model  Row the value belongs to.
     * @param  string  $name  Attribute name.
     * @param  mixed  $stored  Raw stored value.
     * @param  bool  $rendered  True when a custom render already produced the cell. Rendered cells are not formatted.
     * @return mixed The localized string, or $stored when there is no kind.
     */
    public function present(Model $model, string $name, mixed $stored, bool $rendered): mixed
    {
        $kind = $this->kind($model, $name, $rendered);

        if ($kind === null) {
            return $stored;
        }

        return LocaleFormat::present(
            $kind,
            $stored,
            $kind === 'decimal' ? $this->scale($model, $name) : 0,
        );
    }

    /**
     * Choose the locale format for one attribute.
     *
     * @param  Model  $model  Row the attribute belongs to.
     * @param  string  $name  Attribute name.
     * @param  bool  $rendered  True when a custom render already produced the cell.
     * @return string|null "date", "datetime", "time", "integer", or "decimal". Null when the value should stay as stored.
     */
    public function kind(Model $model, string $name, bool $rendered): ?string
    {
        if ($rendered || $name === $model->getKeyName() || str_ends_with($name, '_id')) {
            return null;
        }

        $column = $this->schema->columns($model)[$name] ?? null;

        if (is_array($column) && ($column['auto_increment'] ?? false)) {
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

        if (! is_array($column)) {
            return null;
        }

        $typeName = strtolower((string) ($column['type_name'] ?? ''));
        $type = strtolower((string) ($column['type'] ?? ''));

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

    /**
     * Read the decimal scale of one attribute.
     *
     * @param  Model  $model  Row the attribute belongs to.
     * @param  string  $name  Attribute name.
     * @return int Scale from a decimal cast, then from a decimal or numeric column type, otherwise 2.
     */
    private function scale(Model $model, string $name): int
    {
        $cast = strtolower((string) ($model->getCasts()[$name] ?? ''));

        if (preg_match('/^decimal:(\d+)/', $cast, $match)) {
            return (int) $match[1];
        }

        $type = strtolower((string) ($this->schema->columns($model)[$name]['type'] ?? ''));

        if (preg_match('/(?:decimal|numeric)\(\d+,\s*(\d+)\)/', $type, $match)) {
            return (int) $match[1];
        }

        return 2;
    }
}
