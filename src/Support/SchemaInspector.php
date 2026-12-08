<?php

namespace Chikara\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cached column metadata for Eloquent tables.
 *
 * columns() reads the connection schema builder once per connection and table, keeps the result in
 * memory, and also stores it in the cache for a year. flush() drops the memory, forgets the cache,
 * and bumps a generation key so other processes reload. MigrationsEnded and SchemaLoaded call
 * flush(). A schema read that throws returns an empty column map.
 */
final class SchemaInspector
{
    private const GENERATION = 'chikara.schema.generation';

    private const DATA = 'chikara.schema';

    private int $generation = -1;

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $memory = [];

    /**
     * Return the columns of the model table, keyed by column name.
     *
     * @param  Model  $model  Model whose table is inspected.
     * @return array<string, array<string, mixed>> Column descriptors from the schema builder. Empty when the read fails.
     */
    public function columns(Model $model): array
    {
        $this->sync();
        $key = $this->key($model);

        if (! isset($this->memory[$key])) {
            $this->memory[$key] = $this->read($model);
            $this->persist();
        }

        return $this->memory[$key];
    }

    /**
     * Report whether the table has this column.
     *
     * @param  Model  $model  Model whose table is inspected.
     * @param  string  $column  Column name.
     * @return bool True when columns() contains $column.
     */
    public function hasColumn(Model $model, string $column): bool
    {
        return isset($this->columns($model)[$column]);
    }

    /**
     * Return the database type name of one column.
     *
     * @param  Model  $model  Model whose table is inspected.
     * @param  string  $column  Column name.
     * @return string|null type_name when present, otherwise type, or null when the column or the type is missing.
     */
    public function type(Model $model, string $column): ?string
    {
        $type = $this->columns($model)[$column]['type_name'] ?? $this->columns($model)[$column]['type'] ?? null;

        return is_string($type) ? $type : null;
    }

    /**
     * Return the collation of one column.
     *
     * @param  Model  $model  Model whose table is inspected.
     * @param  string  $column  Column name.
     * @return string|null The collation, or null when the column has none.
     */
    public function collation(Model $model, string $column): ?string
    {
        $collation = $this->columns($model)[$column]['collation'] ?? null;

        return is_string($collation) ? $collation : null;
    }

    /**
     * Drop the cached schema and invalidate other processes.
     */
    public function flush(): void
    {
        $this->memory = [];
        $this->generation = -1;
        $next = ((int) Cache::get(self::GENERATION, 0)) + 1;
        Cache::put(self::GENERATION, $next, now()->addYear());
        Cache::forget(self::DATA);
    }

    /**
     * Reload memory from the cache when the generation key changed.
     */
    private function sync(): void
    {
        $generation = (int) Cache::get(self::GENERATION, 0);

        if ($generation === $this->generation) {
            return;
        }

        $this->generation = $generation;
        $stored = Cache::get(self::DATA);
        $this->memory = [];

        if (! is_array($stored)) {
            return;
        }

        foreach ($stored as $key => $columns) {
            if (is_string($key) && is_array($columns)) {
                $this->memory[$key] = $columns;
            }
        }
    }

    /**
     * Store the in-memory column maps in the cache for one year.
     */
    private function persist(): void
    {
        Cache::put(self::DATA, $this->memory, now()->addYear());
    }

    /**
     * Build the cache key of one model table.
     *
     * @param  Model  $model  Model whose connection and table name are used.
     * @return string "{connection}.{table}".
     */
    private function key(Model $model): string
    {
        $connection = $model->getConnectionName() ?? $model->getConnection()->getName();

        return $connection.'.'.$model->getTable();
    }

    /**
     * Read the live column list from the database.
     *
     * @param  Model  $model  Model whose table is inspected.
     * @return array<string, array<string, mixed>> Columns keyed by name. Empty when the schema builder throws or a row has no name.
     */
    private function read(Model $model): array
    {
        try {
            $columns = $model->getConnection()->getSchemaBuilder()->getColumns($model->getTable());
        } catch (Throwable) {
            return [];
        }

        $indexed = [];

        foreach ($columns as $column) {
            if (is_array($column) && isset($column['name'])) {
                $indexed[(string) $column['name']] = $column;
            }
        }

        return $indexed;
    }
}
