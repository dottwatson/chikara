<?php

namespace Chikara\Entities;

use InvalidArgumentException;

final class Form
{
    /** @var array<string, Field> */
    private array $fields = [];

    public function __construct(private Data $data)
    {
        foreach ($this->data->all() as $attribute) {
            if (! $attribute->onForm) {
                continue;
            }

            $this->fields[$attribute->name] = Field::fromAttribute($attribute);
        }
    }

    public function field(string $name): ?Field
    {
        $attribute = $this->data->find($name);

        if ($attribute === null) {
            throw new InvalidArgumentException("field() richiede un campo di data() [{$name}].");
        }

        if (! $attribute->onForm) {
            return null;
        }

        return $this->fields[$name];
    }

    /**
     * @return list<Field>
     */
    public function fields(): array
    {
        return array_values($this->fields);
    }
}
