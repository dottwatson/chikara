<?php

namespace Chikara\Entities;

use InvalidArgumentException;

/**
 * The columns of one list, in the order the Index asked for.
 *
 * The constructor keeps a column for every listable blueprint attribute. order() sets which
 * listable scheme columns and already added custom columns come first. Names that are neither a
 * scheme attribute nor an already added custom column throw. Repeated names throw. A non-listable
 * scheme name is skipped. column() returns the stored column, or a fresh one when the attribute is
 * not listable. addColumn() appends a column that does not come from the scheme. columns() returns
 * the named columns in order() sequence, then the remaining listable scheme columns, then the
 * remaining added columns.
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
     * Put these listable scheme columns and already added custom columns first.
     *
     * @param  string  ...$names  Column names. A repeated name throws. A name that is neither a scheme attribute nor an already added custom column throws. A non-listable scheme name is ignored.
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

            if ($this->blueprint->has($name)) {
                $attribute = $this->blueprint->attribute($name);

                if (! $attribute->listable) {
                    continue;
                }

                $order[] = $name;

                continue;
            }

            if ($this->extra($name) instanceof Column) {
                $order[] = $name;

                continue;
            }

            throw new InvalidArgumentException("order() richiede una colonna dello scheme o una colonna custom [{$name}].");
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
     * @return list<Column> Named columns in order() sequence, then the remaining listable scheme columns, then the remaining added columns.
     */
    public function columns(): array
    {
        $pending = $this->fields;
        $extras = [];

        foreach ($this->extras as $column) {
            $extras[$column->name] = $column;
        }

        $ordered = [];

        foreach ($this->order as $name) {
            if (array_key_exists($name, $pending)) {
                $ordered[] = $pending[$name];
                unset($pending[$name]);

                continue;
            }

            if (array_key_exists($name, $extras)) {
                $ordered[] = $extras[$name];
                unset($extras[$name]);
            }
        }

        foreach ($pending as $column) {
            $ordered[] = $column;
        }

        foreach ($extras as $column) {
            $ordered[] = $column;
        }

        return $ordered;
    }

    /**
     * Return an added custom column by name.
     *
     * @param  string  $name  Custom column name.
     * @return Column|null The added column, or null when addColumn() has not stored that name.
     */
    private function extra(string $name): ?Column
    {
        foreach ($this->extras as $column) {
            if ($column->name === $name) {
                return $column;
            }
        }

        return null;
    }
}
