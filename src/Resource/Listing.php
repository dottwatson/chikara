<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class Listing
{
    /** @var list<string> */
    private array $order = [];

    /** @var list<Column> */
    private array $columns = [];

    /** @var array<string, ColumnOverride> */
    private array $overrides = [];

    public function __construct(private Data $data) {}

    public function order(string ...$names): void
    {
        $seen = [];

        foreach ($names as $name) {
            if (isset($seen[$name])) {
                throw new InvalidArgumentException("Il campo [{$name}] è ripetuto in order().");
            }

            $seen[$name] = true;
            $attribute = $this->data->find($name);

            if ($attribute === null || ! $attribute->listable) {
                throw new InvalidArgumentException("order() richiede un campo listable [{$name}].");
            }
        }

        $this->order = $names;
    }

    public function override(string $name): ColumnOverride
    {
        $attribute = $this->data->find($name);

        if ($attribute === null || ! $attribute->listable) {
            throw new InvalidArgumentException("override() richiede un campo listable [{$name}].");
        }

        if (isset($this->overrides[$name])) {
            throw new InvalidArgumentException("Il campo [{$name}] è già sovrascritto in lista.");
        }

        $override = new ColumnOverride;
        $this->overrides[$name] = $override;

        return $override;
    }

    public function addColumn(Column $column): void
    {
        if ($this->data->has($column->name)) {
            throw new InvalidArgumentException("La colonna [{$column->name}] nasce già da un campo.");
        }

        foreach ($this->columns as $existing) {
            if ($existing->name === $column->name) {
                throw new InvalidArgumentException("La colonna [{$column->name}] è già stata aggiunta.");
            }
        }

        $this->columns[] = $column;
    }

    /**
     * @return list<string>
     */
    public function orderNames(): array
    {
        return $this->order;
    }

    /**
     * @return list<Column>
     */
    public function columns(): array
    {
        return $this->columns;
    }

    public function overrideFor(string $name): ?ColumnOverride
    {
        return $this->overrides[$name] ?? null;
    }
}
