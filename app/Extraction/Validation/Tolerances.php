<?php

declare(strict_types=1);

namespace App\Extraction\Validation;

final readonly class Tolerances
{
    public function __construct(
        public int $lineMinorUnits = 1,
        public int $totalMinorUnits = 5,
        public int $timesheetLineMinutes = 5,
        public int $timesheetTotalMinutes = 5,
        public int $maxMinutesPerDay = 960,
    ) {}
}
