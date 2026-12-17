<?php

declare(strict_types=1);

namespace App\Extraction\Support;

final class Minutes
{
    /**
     * "08:30" → 510. Null for anything that is not a valid 24h clock time.
     */
    public static function fromClock(mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($value), $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /**
     * A duration written as decimal hours ("7.5") or as "7:30" → minutes.
     */
    public static function fromDuration(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (preg_match('/^(\d{1,3}):([0-5]\d)$/', $value, $m) === 1) {
            return (int) $m[1] * 60 + (int) $m[2];
        }

        $hundredths = Decimal::toScaled($value, 2);
        if ($hundredths === null || $hundredths < 0) {
            return null;
        }

        return intdiv($hundredths * 60 + 50, 100);
    }

    public static function format(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $minutes = abs($minutes);

        return sprintf('%s%d:%02d', $sign, intdiv($minutes, 60), $minutes % 60);
    }
}
