<?php

namespace Chikara\Support;

/**
 * The maximum number of rows one list page may return.
 *
 * The ceiling is config("chikara.tables.max_length"). A missing or non-positive value falls back
 * to 100. A request that asks for every row (length -1) or for more than the ceiling receives the
 * ceiling.
 */
final class TableLimit
{
    /**
     * Read the configured page ceiling.
     *
     * @return int A positive row cap. 100 when the config value is missing or not positive.
     */
    public static function cap(): int
    {
        $cap = (int) config('chikara.tables.max_length', 100);

        return $cap > 0 ? $cap : 100;
    }

    /**
     * Turn a requested page length into an allowed length.
     *
     * @param  mixed  $length  The requested length. Non-numeric values become min(10, cap). -1 and values above the cap become the cap. Other numbers are clamped to at least 1.
     * @return int The length the list is allowed to return.
     */
    public static function page(mixed $length): int
    {
        $cap = self::cap();

        if (! is_numeric($length)) {
            return min(10, $cap);
        }

        $length = (int) $length;

        if ($length === -1 || $length > $cap) {
            return $cap;
        }

        return max(1, $length);
    }
}
