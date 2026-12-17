<?php

declare(strict_types=1);

namespace App\Extraction\Support;

/**
 * Typed reads from decoded JSON, where every value is `mixed`.
 */
final class Values
{
    /**
     * @param  array<mixed>  $data
     */
    public static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        return is_int($value) || is_float($value) ? (string) $value : null;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array<mixed>>
     */
    public static function rows(array $data, string $key): array
    {
        $rows = $data[$key] ?? [];
        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_filter($rows, 'is_array'));
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $items = $data[$key] ?? [];
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter($items, 'is_string'));
    }

    public static function isEmpty(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
