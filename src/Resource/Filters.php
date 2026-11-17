<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class Filters
{
    /** @var array<string, array{type: ?string, options: array<array-key, mixed>}> */
    private array $overrides = [];

    public function __construct(private Data $data) {}

    /**
     * @param  array<array-key, mixed>  $options
     */
    public function override(string $field, ?string $type = null, array $options = []): void
    {
        $attribute = $this->data->find($field);

        if ($attribute === null || ! $attribute->listable) {
            throw new InvalidArgumentException("Il filtro [{$field}] non è un campo listable.");
        }

        if ($type === '') {
            throw new InvalidArgumentException('Il tipo di filtro è vuoto.');
        }

        if (isset($this->overrides[$field])) {
            throw new InvalidArgumentException("Il filtro [{$field}] è già sovrascritto.");
        }

        $this->overrides[$field] = [
            'type' => $type,
            'options' => $options,
        ];
    }

    /**
     * @return array{type: ?string, options: array<array-key, mixed>}|null
     */
    public function overrideFor(string $field): ?array
    {
        return $this->overrides[$field] ?? null;
    }
}
