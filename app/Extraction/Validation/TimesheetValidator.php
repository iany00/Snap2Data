<?php

declare(strict_types=1);

namespace App\Extraction\Validation;

use App\Extraction\FieldStatus;
use App\Extraction\Schema\Shape;
use App\Extraction\Schema\TimesheetSchema;
use App\Extraction\Support\Dates;
use App\Extraction\Support\Decimal;
use App\Extraction\Support\Minutes;
use App\Extraction\Support\Values;
use App\Extraction\ValidationReport;

final class TimesheetValidator extends Validator
{
    public function shape(): Shape
    {
        return TimesheetSchema::shape();
    }

    protected function rules(array $document, ValidationReport $report): void
    {
        $weekStart = null;
        $rawWeek = Values::string($document, 'week_start');
        if ($rawWeek !== null) {
            $weekStart = Dates::parse($rawWeek);
            if ($weekStart === null) {
                $report->mark('week_start', FieldStatus::Invalid, 'Not a valid date (YYYY-MM-DD)');
            }
        }

        $sum = 0;
        $complete = true;
        /** @var array<string, list<int>> $linesByDate line indexes per date */
        $linesByDate = [];
        /** @var array<string, int> $minutesByDate */
        $minutesByDate = [];

        foreach (Values::rows($document, 'lines') as $i => $row) {
            $p = "lines.{$i}";
            $date = $this->checkDate($row, 'date', "{$p}.date", $report);
            $start = $this->clock($row, 'start', "{$p}.start", $report);
            $end = $this->clock($row, 'end', "{$p}.end", $report);
            $break = $this->breakMinutes($row, "{$p}.break_minutes", $report);
            $hours = $this->duration($row, "{$p}.hours", $report);

            if ($start !== null && $end !== null && $hours !== null) {
                $span = $end >= $start ? $end - $start : $end + 1440 - $start;
                $worked = $span - ($break ?? 0);
                if (abs($worked - $hours) > $this->tolerances->timesheetLineMinutes) {
                    $report->mark("{$p}.hours", FieldStatus::Suspect, sprintf(
                        '%s − %s%s = %s, but %s is written',
                        Values::string($row, 'end'),
                        Values::string($row, 'start'),
                        $break ? " − {$break} min" : '',
                        Minutes::format($worked),
                        Minutes::format($hours),
                    ));
                }
            }

            if ($date !== null && $weekStart !== null) {
                $days = (int) $weekStart->diff($date)->format('%r%a');
                if ($days < 0 || $days > 6) {
                    $report->mark("{$p}.date", FieldStatus::Suspect, 'Outside the week starting '.$weekStart->format('Y-m-d'));
                }
            }

            if ($hours === null) {
                $complete = false;

                continue;
            }

            $sum += $hours;
            $key = $date?->format('Y-m-d') ?? "line-{$i}";
            $linesByDate[$key][] = $i;
            $minutesByDate[$key] = ($minutesByDate[$key] ?? 0) + $hours;
        }

        foreach ($minutesByDate as $day => $minutes) {
            if ($minutes > $this->tolerances->maxMinutesPerDay) {
                foreach ($linesByDate[$day] as $i) {
                    $report->mark("lines.{$i}.hours", FieldStatus::Invalid, sprintf(
                        'More than %d h in one day (%s)',
                        intdiv($this->tolerances->maxMinutesPerDay, 60),
                        Minutes::format($minutes),
                    ));
                }
            }
        }

        $total = $this->duration($document, 'total_hours', $report, 'total_hours');
        if ($complete && $total !== null && abs($sum - $total) > $this->tolerances->timesheetTotalMinutes) {
            $report->mark('total_hours', FieldStatus::Suspect, 'Rows add up to '.Minutes::format($sum).', but the total says '.Minutes::format($total));
        }
    }

    /**
     * @param  array<mixed>  $row
     */
    private function clock(array $row, string $key, string $path, ValidationReport $report): ?int
    {
        $raw = Values::string($row, $key);
        if ($raw === null) {
            return null;
        }
        $minutes = Minutes::fromClock($raw);
        if ($minutes === null) {
            $report->mark($path, FieldStatus::Invalid, 'Not a time (HH:MM, 24h)');
        }

        return $minutes;
    }

    /**
     * @param  array<mixed>  $row
     */
    private function breakMinutes(array $row, string $path, ValidationReport $report): ?int
    {
        $raw = Values::string($row, 'break_minutes');
        if ($raw === null) {
            return null;
        }
        $minutes = Decimal::toScaled($raw, 0);
        if ($minutes === null || $minutes < 0) {
            $report->mark($path, FieldStatus::Invalid, 'Not a number of minutes');

            return null;
        }

        return $minutes;
    }

    /**
     * @param  array<mixed>  $data
     */
    private function duration(array $data, string $path, ValidationReport $report, string $key = 'hours'): ?int
    {
        $raw = Values::string($data, $key);
        if ($raw === null) {
            return null;
        }
        $minutes = Minutes::fromDuration($raw);
        if ($minutes === null) {
            $report->mark($path, FieldStatus::Invalid, 'Not a number of hours');
        }

        return $minutes;
    }
}
