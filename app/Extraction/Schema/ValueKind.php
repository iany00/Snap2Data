<?php

declare(strict_types=1);

namespace App\Extraction\Schema;

use App\Extraction\Support\Decimal;
use App\Extraction\Support\FieldValue;
use App\Extraction\Support\Minutes;

/**
 * What a field holds, and so when two readings of it are the same value.
 * Used to compare two model readings (Disagreement) and a reading with the
 * ground truth (Comparer), so both agree on what "the same value" means.
 */
enum ValueKind
{
    /** Amounts, quantities, rates: "12.5" = "12.50". */
    case Number;
    /** A time of day: "8:30" = "08:30". */
    case Clock;
    /** Hours worked: "7.5" = "7:30". */
    case Duration;
    case Bool;
    /** Free text: compared by similarity in the eval, folded otherwise. */
    case Text;
    /** Dates, codes, enums: same text, case-insensitive. */
    case Exact;

    /**
     * Null for an empty value. A value that does not parse as its kind keeps
     * its folded text, so it still equals only the same text.
     */
    public function canonical(mixed $value): ?string
    {
        $text = FieldValue::text($value);
        if ($text === null || trim($text) === '') {
            return null;
        }

        $parsed = match ($this) {
            self::Number => Decimal::canonical($text),
            self::Clock => self::minutes(Minutes::fromClock($text)),
            self::Duration => self::minutes(Minutes::fromDuration($text)),
            self::Bool => filter_var($text, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
            self::Text, self::Exact => null,
        };

        return $parsed ?? FieldValue::fold($text);
    }

    private static function minutes(?int $minutes): ?string
    {
        return $minutes === null ? null : (string) $minutes;
    }
}
