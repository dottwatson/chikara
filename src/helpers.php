<?php

use Chikara\Helpers\Pipe;

if (! function_exists('pipe')) {
    /**
     * Start a pipeline that carries one value through queued steps.
     *
     * The steps are added on the returned Pipe and run only when get() is called.
     *
     * @param  mixed  $passable  Value the first step receives.
     * @return Pipe The pipeline that carries $passable.
     */
    function pipe(mixed $passable): Pipe
    {
        return new Pipe($passable);
    }
}

if (! function_exists('is_falsy')) {
    /**
     * Decide whether a value should be treated as false.
     *
     * Null, a string that trims to empty, an empty array, and an empty Countable such as a
     * Collection are false. false, 0, 0.0, "0", and the words "false", "off", and "no" are false
     * too. Those words match in any letter case, including when spaces surround them. "1", 1,
     * "true", "on", "yes", and any other value, such as "2" or "0.0", are not false.
     *
     * @param  mixed  $value  Value to test.
     * @return bool True when the value is empty or one of the false forms above.
     */
    function is_falsy(mixed $value): bool
    {
        if (blank($value)) {
            return true;
        }

        if (is_bool($value) || is_numeric($value) || is_string($value)) {
            $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($bool === false) {
                return true;
            }
        }

        return false;
    }
}
