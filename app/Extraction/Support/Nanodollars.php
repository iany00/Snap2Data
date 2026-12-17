<?php

declare(strict_types=1);

namespace App\Extraction\Support;

/**
 * Costs are integer nanodollars (1 USD = 10⁹ n$): a Haiku token costs 100 n$,
 * so sums stay exact, with no floats.
 */
final class Nanodollars
{
    public const PER_USD = 1_000_000_000;

    public static function fromUsd(float $usd): int
    {
        return (int) round($usd * self::PER_USD);
    }

    /**
     * "0.001234": six decimals, enough for the cost of one call.
     */
    public static function toUsd(int $nano): string
    {
        return number_format($nano / self::PER_USD, 6, '.', '');
    }
}
