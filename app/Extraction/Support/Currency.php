<?php

declare(strict_types=1);

namespace App\Extraction\Support;

final class Currency
{
    /** ISO 4217 currencies without a minor unit that could plausibly show up. */
    private const ZERO_DECIMAL = ['JPY', 'KRW', 'HUF', 'ISK', 'CLP', 'VND'];

    public static function minorDigits(?string $currency): int
    {
        return in_array(strtoupper((string) $currency), self::ZERO_DECIMAL, true) ? 0 : 2;
    }

    public static function isCode(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Z]{3}$/', $value) === 1;
    }
}
