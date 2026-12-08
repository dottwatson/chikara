<?php

namespace Chikara\Support;

use InvalidArgumentException;

/**
 * Build a SQL LIKE pattern from a user string.
 *
 * Percent, underscore, and backslash in the user string are escaped, so they match literally.
 */
final class LikePattern
{
    /**
     * Turn $value into a LIKE pattern for the chosen match mode.
     *
     * @param  string  $value  The raw search text. Wildcard characters inside it are escaped.
     * @param  string  $mode  "contains" wraps both sides, "starts" wraps the end, "ends" wraps the start. Any other mode throws InvalidArgumentException.
     * @return string The escaped LIKE pattern, including the wildcards for $mode.
     */
    public static function likePattern(string $value, string $mode = 'contains'): string
    {
        $escaped = addcslashes($value, '%_\\');

        return match ($mode) {
            'contains' => '%'.$escaped.'%',
            'starts' => $escaped.'%',
            'ends' => '%'.$escaped,
            default => throw new InvalidArgumentException("Il modo like [{$mode}] non è valido."),
        };
    }
}
