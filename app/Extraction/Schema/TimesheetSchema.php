<?php

declare(strict_types=1);

namespace App\Extraction\Schema;

use App\Extraction\Schema\JsonSchema as S;
use App\Extraction\Schema\ValueKind as K;

final class TimesheetSchema
{
    public static function shape(): Shape
    {
        return new Shape(
            fieldKinds: ['person' => K::Text, 'week_start' => K::Exact, 'total_hours' => K::Duration],
            collectionKinds: [
                'lines' => [
                    'date' => K::Exact,
                    'start' => K::Clock,
                    'end' => K::Clock,
                    'break_minutes' => K::Number,
                    'hours' => K::Duration,
                    'activity' => K::Text,
                ],
            ],
            required: ['lines', 'total_hours'],
            matchOn: ['lines' => 'date'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function jsonSchema(): array
    {
        return S::object([
            'person' => S::nullableString('Name of the person the timesheet belongs to.'),
            'week_start' => S::nullableString('First day of the week covered, as YYYY-MM-DD.'),
            'lines' => S::arrayOf(S::object([
                'date' => S::nullableString('YYYY-MM-DD.'),
                'start' => S::nullableString('Start time, 24h "HH:MM".'),
                'end' => S::nullableString('End time, 24h "HH:MM".'),
                'break_minutes' => S::nullableString('Break length in whole minutes as a string, e.g. "30". Null if not written.'),
                'hours' => S::nullableString('Hours worked as written, as decimal hours, e.g. "7.5".'),
                'activity' => S::nullableString('What was worked on, as written.'),
            ]), 'One entry per written row, in order.'),
            'total_hours' => S::nullableString('Weekly total as written, decimal hours, e.g. "38.5".'),
            'unreadable_fields' => S::unreadableFields(),
        ]);
    }
}
