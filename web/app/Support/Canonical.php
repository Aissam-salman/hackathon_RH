<?php

namespace App\Support;

/**
 * Deterministic JSON encoding (recursively sorted object keys) so that hashes are stable
 * regardless of key order or database JSON normalisation.
 */
final class Canonical
{
    public static function json(mixed $value): string
    {
        return json_encode(
            self::normalize($value),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
        );
    }

    public static function hash(mixed $value): string
    {
        return hash('sha256', self::json($value));
    }

    private static function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(self::normalize(...), $value);
        }

        ksort($value, SORT_STRING);

        return (object) array_map(self::normalize(...), $value);
    }
}
