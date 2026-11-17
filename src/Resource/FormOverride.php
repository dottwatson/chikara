<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class FormOverride
{
    public ?string $label = null;

    public ?string $hint = null;

    public bool $hintOverridden = false;

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta del campo è vuota.');
        }

        $this->label = $label;

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;
        $this->hintOverridden = true;

        return $this;
    }
}
