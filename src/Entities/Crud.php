<?php

namespace Chikara\Entities;

use InvalidArgumentException;

final class Crud
{
    public ?string $listAbility = null;

    public ?string $readAbility = null;

    public ?string $createAbility = null;

    public ?string $updateAbility = null;

    public ?string $deleteAbility = null;

    public ?string $exportAbility = null;

    public function list(?string $ability = null): void
    {
        $this->listAbility = $this->ability($ability);
    }

    public function read(?string $ability = null): void
    {
        $this->readAbility = $this->ability($ability);
    }

    public function create(?string $ability = null): void
    {
        $this->createAbility = $this->ability($ability);
    }

    public function update(?string $ability = null): void
    {
        $this->updateAbility = $this->ability($ability);
    }

    public function delete(?string $ability = null): void
    {
        $this->deleteAbility = $this->ability($ability);
    }

    public function export(?string $ability = null): void
    {
        $this->exportAbility = $this->ability($ability);
    }

    private function ability(?string $ability): ?string
    {
        if ($ability === '') {
            throw new InvalidArgumentException('L\'ability è vuota.');
        }

        return $ability;
    }
}
