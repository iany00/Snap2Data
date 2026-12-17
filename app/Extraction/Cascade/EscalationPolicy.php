<?php

declare(strict_types=1);

namespace App\Extraction\Cascade;

use App\Extraction\FieldStatus;
use App\Extraction\Schema\Shape;
use App\Extraction\ValidationReport;

/**
 * Fixed rules for when the small model's reading goes to the big model.
 * No judgement calls: the same reading always gives the same decision.
 */
final class EscalationPolicy
{
    /** One field that breaks a rule outright is enough. */
    public const INVALID_THRESHOLD = 1;

    /** One suspect field is often a rounding quirk; two rarely are. */
    public const SUSPECT_THRESHOLD = 2;

    /**
     * The reasons to escalate; empty when the reading can stand.
     *
     * @return list<string>
     */
    public static function reasons(ValidationReport $report, Shape $shape): array
    {
        $reasons = [];

        $invalid = $report->pathsWith(FieldStatus::Invalid);
        if (count($invalid) >= self::INVALID_THRESHOLD) {
            $reasons[] = sprintf('%d invalid field(s): %s', count($invalid), implode(', ', $invalid));
        }

        $suspect = $report->pathsWith(FieldStatus::Suspect);
        if (count($suspect) >= self::SUSPECT_THRESHOLD) {
            $reasons[] = sprintf('%d suspect fields: %s', count($suspect), implode(', ', $suspect));
        }

        $requiredUnreadable = array_values(array_filter(
            $report->pathsWith(FieldStatus::Unreadable),
            fn (string $path): bool => $shape->isRequired($path),
        ));
        if ($requiredUnreadable !== []) {
            $reasons[] = 'Required field unreadable: '.implode(', ', $requiredUnreadable);
        }

        return $reasons;
    }
}
