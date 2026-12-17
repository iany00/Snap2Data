<?php

declare(strict_types=1);

use App\Extraction\Claude\ExtractionClient;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\Claude\Reading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeExtractionClient;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Unit');
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

pest()->beforeEach(function (): void {
    Redis::connection()->flushdb();
})->in('Feature');

/**
 * A receipt that passes every check. Override any key.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function receipt(array $overrides = []): array
{
    return [
        'merchant' => 'Corner Grocer',
        'date' => '2026-11-03',
        'currency' => 'EUR',
        'prices_include_vat' => true,
        'lines' => [
            ['description' => 'Apples', 'quantity' => '0.456', 'unit_price' => '3.20', 'line_total' => '1.46', 'kind' => 'product'],
            ['description' => 'Coffee beans', 'quantity' => '2', 'unit_price' => '12.50', 'line_total' => '25.00', 'kind' => 'product'],
            ['description' => 'Loyalty discount', 'quantity' => null, 'unit_price' => null, 'line_total' => '-2.00', 'kind' => 'discount'],
        ],
        'vat_rates' => [
            ['rate' => '9', 'base' => '22.44', 'amount' => '2.02'],
        ],
        'vat_total' => '2.02',
        'total' => '24.46',
        'unreadable_fields' => [],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function timesheet(array $overrides = []): array
{
    return [
        'person' => 'A. Tester',
        'week_start' => '2026-11-02',
        'lines' => [
            ['date' => '2026-11-02', 'start' => '08:30', 'end' => '17:00', 'break_minutes' => '30', 'hours' => '8', 'activity' => 'Inventory'],
            ['date' => '2026-11-03', 'start' => '09:00', 'end' => '13:30', 'break_minutes' => null, 'hours' => '4.5', 'activity' => 'Training'],
        ],
        'total_hours' => '12.5',
        'unreadable_fields' => [],
        ...$overrides,
    ];
}

/**
 * Replaces one line of a document.
 *
 * @param  array<string, mixed>  $document
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function withLine(array $document, int $index, array $changes, string $collection = 'lines'): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = $document[$collection];
    $rows[$index] = [...$rows[$index], ...$changes];
    $document[$collection] = $rows;

    return $document;
}

/**
 * @param  array<mixed>|null  $document
 */
function reading(string $model, ?array $document, ?string $failure = null, int $in = 2500, int $out = 600): Reading
{
    $cost = app(ModelCatalog::class)->cost($model, $in, $out);

    return new Reading($model, $failure === null ? $document : null, $failure, $failure, $in, $out, $cost, 1200);
}

function fixedToday(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-12-17');
}

function photo(int $width = 1200, int $height = 1600): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    imagejpeg($image);

    return UploadedFile::fake()->createWithContent('receipt.jpg', (string) ob_get_clean());
}

function fakeClient(): FakeExtractionClient
{
    $client = new FakeExtractionClient;
    app()->instance(ExtractionClient::class, $client);

    return $client;
}

/**
 * Sends the session cookie of an earlier response, like a browser would.
 */
function sameBrowser(TestCase $test, TestResponse $response): void
{
    $name = config()->string('session.cookie');
    // JSON requests only send cookies with credentials, as fetch() does with credentials: "same-origin".
    $test->withCredentials()->withCookie($name, (string) $response->getCookie($name)?->getValue());
}
