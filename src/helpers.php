<?php

use Chikara\Support\FluentPipe;
use Illuminate\Support\Collection;

if (! function_exists('pipe')) {
    function pipe(mixed $passable): FluentPipe
    {
        return new FluentPipe($passable);
    }
}


if (! function_exists('is_falsy')) {
    /**
     * Verifica se un valore è falsy, gestendo anche stringhe booleane e collection.
     */
    function is_falsy(mixed $value): bool
    {
        // Gestisce null, "", "   ", [] e Collection/Countable vuote
        if (blank($value)) {
            return true;
        }

        // Gestisce false, 0, 0.0, "0", "false", "no", "off"
        if (is_bool($value) || is_numeric($value) || is_string($value)) {
            $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            
            if ($bool === false) {
                return true;
            }
        }

        return false;
    }
}