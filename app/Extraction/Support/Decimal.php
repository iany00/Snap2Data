<?php

declare(strict_types=1);

namespace App\Extraction\Support;

/**
 * Decimal strings to scaled integers and back. Money is never a float here:
 * "12.50" at scale 2 is 1250 minor units.
 */
final class Decimal
{
    private const PATTERN = '/^(-)?(\d+)(?:\.(\d+))?$/';

    /**
     * Parses a normalized decimal ("-12.5", "0.456", "3") into an integer with
     * $scale implied decimals, rounding half away from zero. Null when the value
     * is not a plain decimal number.
     */
    public static function toScaled(mixed $value, int $scale): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        } elseif (is_float($value)) {
            $value = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        }
        if (! is_string($value)) {
            return null;
        }

        $value = str_replace(' ', '', trim($value));
        if (preg_match(self::PATTERN, $value, $m) !== 1) {
            return null;
        }

        $negative = $m[1] === '-';
        $fraction = $m[3] ?? '';
        $kept = str_pad(substr($fraction, 0, $scale), $scale, '0');
        $roundUp = (int) substr($fraction, $scale, 1) >= 5;

        $digits = ltrim($m[2].$kept, '0');
        if (strlen($digits) > 15) {
            return null; // out of any sane range for a receipt; avoids int overflow
        }

        $scaled = (int) ($digits === '' ? '0' : $digits) + ($roundUp ? 1 : 0);

        return $negative ? -$scaled : $scaled;
    }

    /**
     * Number of decimals written: "0.4567" → 4, "3" → 0, not a number → 0.
     */
    public static function scaleOf(string $value): int
    {
        $value = str_replace(' ', '', trim($value));

        return preg_match(self::PATTERN, $value, $m) === 1 ? strlen($m[3] ?? '') : 0;
    }

    public static function format(int $scaled, int $scale): string
    {
        $negative = $scaled < 0;
        $abs = (string) abs($scaled);
        if ($scale === 0) {
            return ($negative ? '-' : '').$abs;
        }

        $abs = str_pad($abs, $scale + 1, '0', STR_PAD_LEFT);
        $whole = substr($abs, 0, -$scale);
        $fraction = substr($abs, -$scale);

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    /**
     * Canonical text for comparing two readings of the same number: "12.50",
     * "12.5" and "12.500" are the same value.
     */
    public static function canonical(string $value): ?string
    {
        $scaled = self::toScaled($value, 6);

        if ($scaled === null) {
            return null;
        }

        $formatted = rtrim(self::format($scaled, 6), '0');

        return rtrim($formatted, '.');
    }
}
