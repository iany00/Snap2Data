<?php

declare(strict_types=1);

use App\Extraction\Support\Decimal;
use App\Extraction\Support\Minutes;

it('parses decimal strings into scaled integers without floats', function (mixed $input, int $scale, ?int $expected): void {
    expect(Decimal::toScaled($input, $scale))->toBe($expected);
})->with([
    ['12.50', 2, 1250],
    ['12.5', 2, 1250],
    ['-2.00', 2, -200],
    ['0.456', 3, 456],
    ['3', 2, 300],
    ['1.005', 2, 101],   // half away from zero
    ['-1.005', 2, -101],
    ['12,50', 2, null],  // the model must normalize; a comma is not accepted
    ['abc', 2, null],
    ['', 2, null],
    [null, 2, null],
    [7, 2, 700],
]);

it('formats scaled integers', function (): void {
    expect(Decimal::format(1250, 2))->toBe('12.50')
        ->and(Decimal::format(-5, 2))->toBe('-0.05')
        ->and(Decimal::format(0, 2))->toBe('0.00')
        ->and(Decimal::format(42, 0))->toBe('42');
});

it('gives equal numbers the same canonical form', function (): void {
    expect(Decimal::canonical('12.50'))->toBe(Decimal::canonical('12.5'))
        ->and(Decimal::canonical('12.500'))->toBe('12.5')
        ->and(Decimal::canonical('3.00'))->toBe('3')
        ->and(Decimal::canonical('Apples'))->toBeNull();
});

it('reads clock times and durations as minutes', function (): void {
    expect(Minutes::fromClock('08:30'))->toBe(510)
        ->and(Minutes::fromClock('8:05'))->toBe(485)
        ->and(Minutes::fromClock('24:00'))->toBeNull()
        ->and(Minutes::fromClock('8.30'))->toBeNull()
        ->and(Minutes::fromDuration('7.5'))->toBe(450)
        ->and(Minutes::fromDuration('7:30'))->toBe(450)
        ->and(Minutes::fromDuration('0.25'))->toBe(15)
        ->and(Minutes::fromDuration('-1'))->toBeNull()
        ->and(Minutes::format(450))->toBe('7:30');
});
