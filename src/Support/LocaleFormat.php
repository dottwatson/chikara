<?php

namespace Chikara\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use NumberFormatter;
use Throwable;

class LocaleFormat
{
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
