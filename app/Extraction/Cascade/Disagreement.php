<?php

declare(strict_types=1);

namespace App\Extraction\Cascade;

use App\Extraction\DocumentType;
use App\Extraction\FieldStatus;
use App\Extraction\Support\Values;
use App\Extraction\ValidationReport;

/**
 * Two independent readings of the same image. Where they differ, at least one
 * is wrong, whatever the arithmetic says: mark the field suspect and show both.
 */
final class Disagreement
{
    /**
     * @param  array<mixed>  $first
     * @param  array<mixed>  $second  the reading that is shown
     * @return array<string, string> path => "Haiku 5.5: 7, Sonnet 5.5: 1" for every disagreement
     */
    public static function mark(
        DocumentType $type,
        array $first,
        array $second,
        ValidationReport $report,
        string $firstLabel,
        string $secondLabel,
    ): array {
        $shape = $type->shape();
        $disagreements = [];

        foreach (array_keys($shape->collections) as $collection) {
            $a = count(Values::rows($first, $collection));
            $b = count(Values::rows($second, $collection));
            if ($a !== $b) {
                $reason = "{$firstLabel} read {$a} rows, {$secondLabel} read {$b}";
                $report->mark($collection, FieldStatus::Suspect, $reason);
                $disagreements[$collection] = $reason;
            }
        }

        $firstFlat = $shape->flatten($first);
        foreach ($shape->flatten($second) as $path => $value) {
            if (! array_key_exists($path, $firstFlat)) {
                continue; // a row only one model read: covered by the row count above
            }
            $other = $firstFlat[$path];
            $kind = $shape->kind($path);
            if ($kind->canonical($other) !== $kind->canonical($value)) {
                $reason = sprintf('%s: %s, %s: %s', $firstLabel, self::display($other), $secondLabel, self::display($value));
                $report->mark($path, FieldStatus::Suspect, $reason);
                $disagreements[$path] = $reason;
            }
        }

        return $disagreements;
    }

    private static function display(mixed $value): string
    {
        if (Values::isEmpty($value)) {
            return '(unreadable)';
        }
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        return is_scalar($value) ? (string) $value : '?';
    }
}
