<?php

namespace Chikara\Entities;

use InvalidArgumentException;

/**
 * The columns of one list, in the order the Index asked for.
 *
 * The constructor keeps a column for every listable blueprint attribute. order() sets which of
 * those come first. Names that are not on the scheme throw. Repeated names throw. A non-listable
 * name is skipped. column() returns the stored column, or a fresh one when the attribute is not
 * listable. addColumn() appends a column that does not come from the scheme. columns() returns the
 * ordered listable columns, then the remaining listable columns, then the added columns.
 */
final class Listing
{
    /** @var array<string, Column> */
    private array $fields = [];

    /** @var list<string> */
    private array $order = [];

    /** @var list<Column> */
    private array $extras = [];

    /**
     * Build a column for every listable attribute.
     *
     * @param  EntityBlueprint  $blueprint  Scheme whose attributes are scanned.
     * @return void
     */
    public function __construct(private EntityBlueprint $blueprint)
    {
        foreach ($this->blueprint->all() as $attribute) {
            if (! $attribute->listable) {
                continue;
            }

            $this->fields[$attribute->name] = Column::fromAttribute($attribute);
        }
    }

    /**
     * Put these listable attributes first.
     *
     * @param  string  ...$names  Attribute names. A repeated name or a name missing from the scheme throws. A non-listable name is ignored.
     */
    public function order(string ...$names): void
    {
        $seen = [];
        $order = [];

        foreach ($names as $name) {
            if (isset($seen[$name])) {
                throw new InvalidArgumentException("Il campo [{$name}] è ripetuto in order().");
            }

            $seen[$name] = true;
            if (! $this->blueprint->has($name)) {
                throw new InvalidArgumentException("order() richiede un attributo dello scheme [{$name}].");
            }

            $attribute = $this->blueprint->attribute($name);

            if (! $attribute->listable) {
                continue;
            }

            $order[] = $name;
        }

        $this->order = $order;
    }

    /**
     * Return the column of one scheme attribute.
     *
     * @param  string  $name  Attribute name. A name missing from the scheme throws.
     * @return Column The stored column, or a new one when the attribute is not listable.
     */
    public function column(string $name): Column
    {
        if (! $this->blueprint->has($name)) {
            throw new InvalidArgumentException("column() richiede un attributo dello scheme [{$name}].");
        }

        $attribute = $this->blueprint->attribute($name);

        if (! $attribute->listable) {
            return Column::fromAttribute($attribute);
        }

        return $this->fields[$name];
    }

    /**
     * Append a column that is not a scheme field.
     *
     * @param  Column  $column  Extra column. A name that already belongs to a field, or that was already added, throws.
     */
    public function addColumn(Column $column): void
    {
        if ($this->blueprint->has($column->name)) {
            throw new InvalidArgumentException("La colonna [{$column->name}] nasce già da un campo.");
        }

        foreach ($this->extras as $existing) {
            if ($existing->name === $column->name) {
                throw new InvalidArgumentException("La colonna [{$column->name}] è già stata aggiunta.");
            }
        }

        $this->extras[] = $column;
    }

    /**
     * List the columns in display order.
     *
     * @return list<Column> Ordered listable columns, then the other listable columns, then the added columns.
     */
    public function columns(): array
    {
        $pending = $this->fields;
        $ordered = [];

        foreach ($this->order as $name) {
            if (! array_key_exists($name, $pending)) {
                continue;
            }

            $ordered[] = $pending[$name];
            unset($pending[$name]);
        }

        foreach ($pending as $column) {
            $ordered[] = $column;
        }

        foreach ($this->extras as $column) {
            $ordered[] = $column;
        }

        return $ordered;
    }
}
