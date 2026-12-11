<?php

namespace Chikara\DataTables;

use Chikara\Support\SchemaInspector;
use Illuminate\Database\Eloquent\Model;

/**
 * Decide whether the global search may look inside one column.
 *
 * When the column was marked explicitly, the explicit searchable flag wins. When nobody called
 * searchable(), a column is searched only when its flag is already on and the database type is
 * text-like. Index columns start with the flag off, so they stay out until searchable() is called.
 */
final class SearchableColumn
{
    private const TEXT = [
        'char',
        'varchar',
        'character',
        'character varying',
        'nchar',
        'nvarchar',
        'string',
        'text',
        'tinytext',
        'mediumtext',
        'longtext',
        'citext',
        'enum',
        'set',
        'bpchar',
        'clob',
    ];

    /**
     * Keep the schema reader used to detect text columns.
     *
     * @param  SchemaInspector  $schema  Reads the database type of a model attribute.
     * @return void
     */
    public function __construct(private SchemaInspector $schema) {}

    /**
     * Say whether the global search includes this column.
     *
     * @param  Model  $model  Row model, used to look up the column type.
     * @param  string  $name  Attribute name.
     * @param  bool  $explicit  True when the scheme called searchable() for this column.
     * @param  bool  $searchable  The searchable flag from the scheme.
     * @return bool True when an explicit column is searchable, or when a non-explicit searchable column has a text type.
     */
    public function allows(Model $model, string $name, bool $explicit, bool $searchable): bool
    {
        if ($explicit) {
            return $searchable;
        }

        return $searchable && $this->isText($model, $name);
    }

    /**
     * Detect a text-like database column.
     *
     * @param  Model  $model  Row model.
     * @param  string  $name  Attribute name.
     * @return bool True when the base column type is one of the text, char, or enum types this class lists.
     */
    private function isText(Model $model, string $name): bool
    {
        $type = strtolower((string) $this->schema->type($model, $name));
        $base = strtok($type, '(');

        return is_string($base) && in_array($base, self::TEXT, true);
    }
}
