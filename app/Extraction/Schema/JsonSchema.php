<?php

declare(strict_types=1);

namespace App\Extraction\Schema;

/**
 * Small builders for the subset of JSON Schema that structured outputs accept.
 * Every property is listed as required but may be null: the model is never
 * forced to put a plausible value where it cannot read one.
 */
final class JsonSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function nullableString(string $description): array
    {
        return ['type' => ['string', 'null'], 'description' => $description];
    }

    /**
     * @param  list<string>  $values
     * @return array<string, mixed>
     */
    public static function nullableEnum(array $values, string $description): array
    {
        return ['type' => ['string', 'null'], 'enum' => [...$values, null], 'description' => $description];
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    public static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $items
     * @return array<string, mixed>
     */
    public static function arrayOf(array $items, string $description): array
    {
        return ['type' => 'array', 'items' => $items, 'description' => $description];
    }

    /**
     * @return array<string, mixed>
     */
    public static function unreadableFields(): array
    {
        return self::arrayOf(
            ['type' => 'string'],
            'Paths of fields you could not read, e.g. "total" or "lines.2.unit_price". Each listed field must be null.',
        );
    }
}
