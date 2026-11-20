<?php

namespace Chikara\Entities;

use InvalidArgumentException;

final class Listing
{
    /** @var array<string, Column> */
    private array $fields = [];

    /** @var list<string> */
    private array $order = [];

    /** @var list<Column> */
    private array $extras = [];

    public function __construct(private Data $data)
    {
        foreach ($this->data->all() as $attribute) {
            if (! $attribute->listable) {
                continue;
            }

            $this->fields[$attribute->name] = Column::fromAttribute($attribute);
        }
    }

    public function order(string ...$names): void
    {
        $seen = [];
        $order = [];

        foreach ($names as $name) {
            if (isset($seen[$name])) {
                throw new InvalidArgumentException("Il campo [{$name}] è ripetuto in order().");
            }

            $seen[$name] = true;
            $attribute = $this->data->find($name);

            if ($attribute === null) {
                throw new InvalidArgumentException("order() richiede un campo di data() [{$name}].");
            }

            if (! $attribute->listable) {
                continue;
            }

            $order[] = $name;
        }

        $this->order = $order;
    }

    /**
     * Nomi listable tenuti da order(). I campi presenti ma non listabili non entrano.
     * Non espande i listable rimasti né le colonne custom.
     *
     * @return list<string>
     */
    public function orderNames(): array
    {
        return $this->order;
    }

    public function column(string $name): Column
    {
        $attribute = $this->data->find($name);

        if ($attribute === null) {
            throw new InvalidArgumentException("column() richiede un campo di data() [{$name}].");
        }

        if (! $attribute->listable) {
            return Column::fromAttribute($attribute);
        }

        return $this->fields[$name];
    }

    public function addColumn(Column $column): void
    {
        if ($this->data->has($column->name)) {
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
     * @return list<Column>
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
