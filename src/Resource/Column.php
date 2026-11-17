<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class Column
{
    public ?string $seeAbility = null;

    public ?string $label = null;

    private function __construct(public string $name) {}

    public static function show(string $name): self
    {
        if ($name === '') {
            throw new InvalidArgumentException('Il nome della colonna è vuoto.');
        }

        return new self($name);
    }

    public function see(?string $ability): self
    {
        if ($ability === '') {
            throw new InvalidArgumentException('L\'ability see è vuota.');
        }

        $this->seeAbility = $ability;

        return $this;
    }

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta della colonna è vuota.');
        }

        $this->label = $label;

        return $this;
    }
}
