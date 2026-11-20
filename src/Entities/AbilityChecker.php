<?php

namespace Chikara\Entities;

interface AbilityChecker
{
    /**
     * Un'ability null è consentita: il chiamante non deve trattarla come un diniego.
     */
    public function allows(?string $ability): bool;
}
