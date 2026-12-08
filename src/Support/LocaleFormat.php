<?php

namespace Chikara\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use NumberFormatter;
use Throwable;

/**
 * Format a date or a number with the application locale.
 *
 * present() accepts date, datetime, time, integer, and decimal. Dates are formatted in UTC with
 * the short Intl style. An empty value becomes an empty string. A value that cannot be formatted
 * falls back to its scalar string, or to an empty string when it is not scalar.
 */
class LocaleFormat
{
    /**
     * Format one value for display.
     *
     * @param  string  $kind  "date", "datetime", "time", "integer", or "decimal". Any other kind falls through to the scalar fallback.
     * @param  mixed  $value  Value to format. Null and "" return an empty string.
     * @param  int  $decimals  Fraction digits for a decimal. Ignored by the other kinds. Defaults to 0.
     * @return string The localized text, the scalar fallback, or an empty string.
     */
    public static function present(string $kind, mixed $value, int $decimals = 0): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            $formatted = match ($kind) {
                'date' => self::date($value, IntlDateFormatter::SHORT, IntlDateFormatter::NONE),
                'datetime' => self::date($value, IntlDateFormatter::SHORT, IntlDateFormatter::SHORT),
                'time' => self::date($value, IntlDateFormatter::NONE, IntlDateFormatter::SHORT),
                'integer' => self::number($value, 0),
                'decimal' => self::number($value, $decimals),
                default => null,
            };
        } catch (Throwable) {
            $formatted = null;
        }

        if (is_string($formatted) && $formatted !== '') {
            return $formatted;
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Format an instant with Intl in UTC.
     *
     * @param  mixed  $value  A date string, a timestamp, or a DateTime. A value that is not an instant returns null.
     * @param  int  $dateStyle  IntlDateFormatter date style. NONE hides the date.
     * @param  int  $timeStyle  IntlDateFormatter time style. NONE hides the time.
     * @return string|null The formatted text, or null when the value is not a date or Intl returns nothing.
     */
    private static function date(mixed $value, int $dateStyle, int $timeStyle): ?string
    {
        $instant = self::instant($value);

        if ($instant === null) {
            return null;
        }

        $formatter = new IntlDateFormatter(
            app()->getLocale(),
            $dateStyle,
            $timeStyle,
            'UTC',
            IntlDateFormatter::GREGORIAN,
        );
        $formatted = $formatter->format($instant);

        return is_string($formatted) ? $formatted : null;
    }

    /**
     * Format a number with the locale decimal formatter.
     *
     * @param  mixed  $value  A numeric value. Anything else returns null.
     * @param  int  $decimals  Fraction digits. Negative values are treated as zero.
     * @return string|null The formatted number, or null when the value is not numeric or Intl returns nothing.
     */
    private static function number(mixed $value, int $decimals): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, max(0, $decimals));
        $formatted = $formatter->format((float) $value);

        return is_string($formatted) ? $formatted : null;
    }

    /**
     * Parse a value as a UTC DateTimeImmutable.
     *
     * @param  mixed  $value  A DateTimeInterface, a date string, or a numeric timestamp string.
     * @return DateTimeImmutable|null The instant in UTC, or null when the value cannot be parsed.
     */
    private static function instant(mixed $value): ?DateTimeImmutable
    {
        $zone = new DateTimeZone('UTC');

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone($zone);
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        try {
            return new DateTimeImmutable((string) $value, $zone);
        } catch (Throwable) {
            return null;
        }
    }
}
