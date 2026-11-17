<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class ColumnOverride
{
    public ?string $label = null;

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta della colonna è vuota.');
        }

        $this->label = $label;

        return $this;
    }
}
