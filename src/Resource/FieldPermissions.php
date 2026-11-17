<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class FieldPermissions
{
    public function __construct(private Data $data) {}

    public function see(string $field, ?string $ability): void
    {
        $this->field($field)->seeAbility = $this->ability($ability);
    }

    public function manage(string $field, ?string $ability): void
    {
        $attribute = $this->field($field);

        if (! $attribute->manageable) {
            throw new InvalidArgumentException("Il campo [{$field}] non è gestibile.");
        }

        $attribute->manageAbility = $this->ability($ability);
    }

    private function field(string $name): Attribute
    {
        $attribute = $this->data->find($name);

        if ($attribute === null) {
            throw new InvalidArgumentException("Il campo [{$name}] non esiste.");
        }

        return $attribute;
    }

    private function ability(?string $ability): ?string
    {
        if ($ability === '') {
            throw new InvalidArgumentException('L\'ability è vuota.');
        }

        return $ability;
    }
}
