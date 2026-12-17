<?php

declare(strict_types=1);

use App\Extraction\FieldStatus;
use App\Extraction\Validation\TimesheetValidator;
use App\Extraction\Validation\Tolerances;
use App\Extraction\ValidationReport;

function checkTimesheet(array $document): ValidationReport
{
    return (new TimesheetValidator(new Tolerances, fixedToday()))->validate($document);
}

it('marks a consistent timesheet ok', function (): void {
    expect(checkTimesheet(timesheet())->counts())->toMatchArray(['suspect' => 0, 'invalid' => 0, 'unreadable' => 0]);
});

it('flags hours that do not match start, end and break', function (): void {
    $report = checkTimesheet(withLine(timesheet(['total_hours' => '12']), 0, ['hours' => '7.5']));

    expect($report->status('lines.0.hours'))->toBe(FieldStatus::Suspect)
        ->and($report->get('lines.0.hours')->reasons)->toContain('17:00 − 08:30 − 30 min = 8:00, but 7:30 is written');
});

it('allows a few minutes of rounding', function (): void {
    expect(checkTimesheet(withLine(timesheet(), 1, ['end' => '13:34']))->status('lines.1.hours'))->toBe(FieldStatus::Ok);
});

it('handles a shift that ends after midnight', function (): void {
    $night = timesheet([
        'lines' => [['date' => '2026-11-02', 'start' => '22:00', 'end' => '06:00', 'break_minutes' => '30', 'hours' => '7.5', 'activity' => 'Night shift']],
        'total_hours' => '7.5',
    ]);

    expect(checkTimesheet($night)->counts()['suspect'])->toBe(0);
});

it('flags a row outside the declared week', function (): void {
    expect(checkTimesheet(withLine(timesheet(), 1, ['date' => '2026-11-10']))->status('lines.1.date'))->toBe(FieldStatus::Suspect);
});

it('rejects more than 16 hours on one day, across rows', function (): void {
    $long = timesheet([
        'lines' => [
            ['date' => '2026-11-02', 'start' => '06:00', 'end' => '15:00', 'break_minutes' => null, 'hours' => '9', 'activity' => 'A'],
            ['date' => '2026-11-02', 'start' => '15:00', 'end' => '23:00', 'break_minutes' => null, 'hours' => '8', 'activity' => 'B'],
        ],
        'total_hours' => '17',
    ]);
    $report = checkTimesheet($long);

    expect($report->status('lines.0.hours'))->toBe(FieldStatus::Invalid)
        ->and($report->status('lines.1.hours'))->toBe(FieldStatus::Invalid);
});

it('flags a total that does not match the rows', function (): void {
    expect(checkTimesheet(timesheet(['total_hours' => '13.5']))->status('total_hours'))->toBe(FieldStatus::Suspect);
});

it('reads totals written as hours and minutes', function (): void {
    expect(checkTimesheet(timesheet(['total_hours' => '12:30']))->status('total_hours'))->toBe(FieldStatus::Ok);
});

it('rejects times that are not HH:MM', function (): void {
    expect(checkTimesheet(withLine(timesheet(), 0, ['start' => '8.30']))->status('lines.0.start'))->toBe(FieldStatus::Invalid);
});
