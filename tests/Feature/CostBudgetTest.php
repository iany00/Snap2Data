<?php

declare(strict_types=1);

use App\Demo\CostBudget;
use App\Extraction\Support\Nanodollars;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Redis;

function budget(int $limitNano = 1_000): CostBudget
{
    $connection = Redis::connection();
    assert($connection instanceof PhpRedisConnection);

    return new CostBudget($connection, $limitNano);
}

it('reserves while there is room and refuses past the daily cap', function (): void {
    $budget = budget();
    $day = $budget->dayKey('2026-12-17');

    expect($budget->reserve(600, $day))->toBeTrue()
        ->and($budget->reserve(400, $day))->toBeTrue()
        ->and($budget->reserve(1, $day))->toBeFalse()
        ->and($budget->spent($day))->toBe(1_000);
});

it('replaces a reservation with the real cost', function (): void {
    $budget = budget();
    $day = $budget->dayKey('2026-12-17');

    $budget->reserve(900, $day);
    $budget->settle($day, 900, 120);

    expect($budget->spent($day))->toBe(120)
        ->and($budget->reserve(880, $day))->toBeTrue();
});

// Atomicity comes from the check-and-add running as one Lua script, which
// Redis executes without interleaving; this checks the arithmetic at the cap.
it('never lets a run of reservations overshoot the cap', function (): void {
    $budget = budget(10_000);
    $day = $budget->dayKey('2026-12-17');

    $accepted = 0;
    for ($i = 0; $i < 50; $i++) {
        $accepted += $budget->reserve(700, $day) ? 1 : 0;
    }

    expect($accepted)->toBe(14)->and($budget->spent($day))->toBe(9_800);
});

it('keeps a separate budget per day', function (): void {
    $budget = budget();

    $budget->reserve(1_000, $budget->dayKey('2026-12-16'));

    expect($budget->reserve(1_000, $budget->dayKey('2026-12-17')))->toBeTrue();
});

it('converts dollars to nanodollars', function (): void {
    expect(Nanodollars::fromUsd(1.00))->toBe(1_000_000_000)
        ->and(Nanodollars::fromUsd(0.0008))->toBe(800_000);
});
