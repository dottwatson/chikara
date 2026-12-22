<?php

namespace Chikara\Embed;

use InvalidArgumentException;

/**
 * JSON-safe associative bag carried by Listing::with() and Form::with().
 *
 * The bag holds only scalars, null, and nested arrays. Objects, resources, and closures are
 * rejected. A later with() call merges keys and the later value wins. Tokens store the bag as
 * JSON. A missing token key is an empty bag. A malformed bag is rejected so the token reader
 * can answer 404.
 */
final class Bag
{
    /**
     * Accept a with() payload.
     *
     * @param  array<mixed>  $data  Candidate bag.
     * @return array<string, mixed> The same values, with string keys. Throws InvalidArgumentException when the payload is not a JSON-safe associative array.
     */
    public static function accept(array $data): array
    {
        if ($data !== [] && array_is_list($data)) {
            throw new InvalidArgumentException('with() richiede un array associativo.');
        }

        $accepted = [];

        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('with() richiede chiavi stringa.');
            }

            $accepted[$key] = self::value($value);
        }

        return $accepted;
    }

    /**
     * Merge a later with() payload onto the bag already stored.
     *
     * @param  array<string, mixed>  $current  Bag already accepted.
     * @param  array<mixed>  $incoming  New payload. Later keys replace earlier ones.
     * @return array<string, mixed> The merged bag.
     */
    public static function merge(array $current, array $incoming): array
    {
        return [...$current, ...self::accept($incoming)];
    }

    /**
     * Read a bag from a decrypted token.
     *
     * Null, which is a missing key, becomes an empty bag. Any other value must be a JSON-safe
     * associative array.
     *
     * @param  mixed  $payload  Value stored under with in the token, or null when the key is absent.
     * @return array<string, mixed> The bag. Throws InvalidArgumentException when the shape is wrong.
     */
    public static function fromToken(mixed $payload): array
    {
        if ($payload === null) {
            return [];
        }

        if (! is_array($payload)) {
            throw new InvalidArgumentException('with non è valido.');
        }

        try {
            return self::accept($payload);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('with non è valido.');
        }
    }

    /**
     * Accept one JSON-safe value.
     *
     * @param  mixed  $value  Candidate value.
     * @return mixed The same scalar, null, or nested array. Throws InvalidArgumentException for objects, resources, closures, and non-finite floats.
     */
    private static function value(mixed $value): mixed
    {
        if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
            return $value;
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                throw new InvalidArgumentException('with() accetta solo valori JSON.');
            }

            return $value;
        }

        if (! is_array($value)) {
            throw new InvalidArgumentException('with() accetta solo valori JSON.');
        }

        $nested = [];

        foreach ($value as $key => $item) {
            if (! is_int($key) && ! is_string($key)) {
                throw new InvalidArgumentException('with() accetta solo valori JSON.');
            }

            $nested[$key] = self::value($item);
        }

        return $nested;
    }
}
