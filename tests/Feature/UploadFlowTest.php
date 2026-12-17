<?php

declare(strict_types=1);

use App\Demo\CostBudget;
use App\Extraction\Claude\ModelCatalog;
use App\Jobs\ExtractDocument;
use App\Models\ExtractionRun;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    if (! extension_loaded('gd')) {
        $this->markTestSkipped('needs ext-gd (run the suite in Docker)');
    }
});

it('reads an upload through the queue and serves the result to its session only', function (): void {
    $client = fakeClient()->push(reading('haiku', withLine(receipt(), 1, ['line_total' => '35.00'])), reading('sonnet', receipt()));

    $response = $this->post('/documents', ['type' => 'receipt', 'image' => photo()])->assertStatus(202);
    $id = $response->json('id');
    sameBrowser($this, $response);

    expect($id)->toMatch('/^[a-f0-9]{32}$/')
        ->and($client->models())->toBe(['haiku', 'sonnet']);

    $this->getJson("/documents/{$id}")
        ->assertOk()
        ->assertJsonPath('status', 'done')
        ->assertJsonPath('result.meta.escalated', true)
        ->assertJsonPath('result.disagreements', ['lines.1.line_total' => 'Haiku 5.5: 35.00, Sonnet 5.5: 25.00'])
        ->assertJsonPath('result.fields.total.status', 'ok')
        ->assertJsonMissingPath('result.debug');

    // Another browser cannot read it.
    $this->withCookie(config()->string('session.cookie'), str_repeat('b', 40));
    $this->getJson("/documents/{$id}")->assertNotFound();

    $run = ExtractionRun::query()->sole();
    expect($run->escalated)->toBeTrue()
        ->and($run->models)->toBe(['haiku', 'sonnet'])
        ->and($run->cost_nano)->toBeGreaterThan(0);
});

it('sends the model a resized JPEG, never the original file', function (): void {
    $client = fakeClient()->push(reading('haiku', receipt()));

    $this->post('/documents', ['type' => 'receipt', 'image' => photo(4000, 3000)])->assertStatus(202);

    expect($client->calls[0]['bytes'])->toBeLessThan(500_000);
});

it('settles the budget to the real cost after the job', function (): void {
    fakeClient()->push(reading('haiku', receipt(), null, 2500, 600));
    $budget = app(CostBudget::class);

    $this->post('/documents', ['type' => 'receipt', 'image' => photo()])->assertStatus(202);

    expect($budget->spent())->toBe(2500 * 100 + 600 * 500);
});

it('refuses uploads once the daily budget cannot cover the worst case', function (): void {
    config(['snap2data.budget.daily_usd' => 0.05]); // below Haiku + Sonnet worst case
    Queue::fake();

    $this->postJson('/documents', ['type' => 'receipt', 'image' => photo()])
        ->assertStatus(429)
        ->assertJsonPath('error', 'budget_exhausted');

    Queue::assertNothingPushed();
});

it('reserves the worst case before queueing', function (): void {
    Queue::fake();
    $models = app(ModelCatalog::class);

    $this->post('/documents', ['type' => 'receipt', 'image' => photo()])->assertStatus(202);

    Queue::assertPushed(ExtractDocument::class);
    expect(app(CostBudget::class)->spent())->toBe($models->maxCost('haiku') + $models->maxCost('sonnet'));
});

it('limits uploads per IP', function (): void {
    Queue::fake();
    config(['snap2data.rate_limits.uploads_per_hour' => 2]);

    $this->post('/documents', ['type' => 'receipt', 'image' => photo(10, 10)])->assertStatus(202);
    $this->post('/documents', ['type' => 'receipt', 'image' => photo(10, 10)])->assertStatus(202);
    $this->postJson('/documents', ['type' => 'receipt', 'image' => photo(10, 10)])
        ->assertStatus(429)
        ->assertJsonPath('error', 'rate_limited');
});

it('rejects files that are not images, by content', function (): void {
    Queue::fake();
    $pdf = UploadedFile::fake()->createWithContent('receipt.jpg', '%PDF-1.7 fake');

    $this->postJson('/documents', ['type' => 'receipt', 'image' => $pdf])
        ->assertStatus(422)
        ->assertJsonPath('error', 'unsupported_type');

    expect(app(CostBudget::class)->spent())->toBe(0);
});

it('returns a blank, checkable form when both models fail', function (): void {
    fakeClient()->push(reading('haiku', null, 'refusal'), reading('sonnet', null, 'timeout'));

    $response = $this->post('/documents', ['type' => 'timesheet', 'image' => photo()]);
    $id = $response->json('id');
    sameBrowser($this, $response);

    $this->getJson("/documents/{$id}")
        ->assertJsonPath('status', 'failed')
        ->assertJsonPath('result.failed', true)
        ->assertJsonPath('result.document.lines', []);
});
