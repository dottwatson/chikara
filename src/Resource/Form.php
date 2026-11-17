<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class Form
{
    /** @var array<string, FormOverride> */
    private array $overrides = [];

    public function __construct(private Data $data) {}

    public function override(string $name): FormOverride
    {
        $attribute = $this->data->find($name);

        if ($attribute === null || ! $attribute->onForm) {
            throw new InvalidArgumentException("override() richiede un campo onForm [{$name}].");
        }

        if (isset($this->overrides[$name])) {
            throw new InvalidArgumentException("Il campo [{$name}] è già sovrascritto nel form.");
        }

        $override = new FormOverride;
        $this->overrides[$name] = $override;

        return $override;
    }

    public function overrideFor(string $name): ?FormOverride
    {
        return $this->overrides[$name] ?? null;
    }
}
