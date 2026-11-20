<?php

namespace Chikara\Entities;

use InvalidArgumentException;

final class Filters
{
    /** @var array<string, Filter> */
    private array $filters = [];

    public function __construct(private Data $data)
    {
        foreach ($this->data->all() as $attribute) {
            if (! $attribute->listable || $attribute->type->filterType() === null) {
                continue;
            }

            $this->filters[$attribute->name] = Filter::fromAttribute($attribute);
        }
    }

    public function filter(string $name): Filter
    {
        $attribute = $this->data->find($name);

        if ($attribute === null) {
            throw new InvalidArgumentException("filter() richiede un campo di data() [{$name}].");
        }

        if (! $attribute->listable || $attribute->type->filterType() === null) {
            return Filter::fromAttribute($attribute);
        }

        return $this->filters[$name];
    }

    /**
     * @return list<Filter>
     */
    public function filters(): array
    {
        return array_values($this->filters);
    }
}
