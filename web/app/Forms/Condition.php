<?php

namespace App\Forms;

use InvalidArgumentException;

/**
 * Evaluates a DSL display condition against form data. Mirrored in resources/js/lib/form-dsl.ts.
 *
 * Leaf:        {"field": "is_replacement", "op": "eq", "value": "yes"}
 * Combinators: {"all": [...]}, {"any": [...]}, {"not": {...}}
 */
final class Condition
{
    public const OPERATORS = ['eq', 'neq', 'in', 'not_in', 'contains', 'filled', 'empty'];

    /**
     * @param  array<string, mixed>|null  $condition
     * @param  array<string, mixed>  $data
     */
    public static function evaluate(?array $condition, array $data): bool
    {
        if ($condition === null || $condition === []) {
            return true;
        }

        if (isset($condition['all'])) {
            return collect($condition['all'])->every(fn ($c) => self::evaluate($c, $data));
        }

        if (isset($condition['any'])) {
            return collect($condition['any'])->contains(fn ($c) => self::evaluate($c, $data));
        }

        if (isset($condition['not'])) {
            return ! self::evaluate($condition['not'], $data);
        }

        $actual = $data[$condition['field'] ?? ''] ?? null;
        $expected = $condition['value'] ?? null;

        return match ($condition['op'] ?? null) {
            'eq' => $actual === $expected,
            'neq' => $actual !== $expected,
            'in' => in_array($actual, (array) $expected, true),
            'not_in' => ! in_array($actual, (array) $expected, true),
            'contains' => is_array($actual) && in_array($expected, $actual, true),
            'filled' => ! self::isEmpty($actual),
            'empty' => self::isEmpty($actual),
            default => throw new InvalidArgumentException('Unknown condition operator: '.json_encode($condition['op'] ?? null)),
        };
    }

    /**
     * Field ids referenced by a condition.
     *
     * @param  array<string, mixed>|null  $condition
     * @return list<string>
     */
    public static function referencedFields(?array $condition): array
    {
        if ($condition === null || $condition === []) {
            return [];
        }

        foreach (['all', 'any'] as $key) {
            if (isset($condition[$key])) {
                return array_values(array_unique(array_merge(...array_map(self::referencedFields(...), $condition[$key]))));
            }
        }

        if (isset($condition['not'])) {
            return self::referencedFields($condition['not']);
        }

        return isset($condition['field']) ? [$condition['field']] : [];
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
