<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;

it('renders the landing page', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Home')
            ->where('uploadsAvailable', true)
            ->has('types', 2)
            ->where('models.first', 'Haiku 5.5'));
});

it('hides uploads once the budget is spent', function (): void {
    config(['snap2data.budget.daily_usd' => 0.0]);

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('uploadsAvailable', false));
});

it('re-validates a corrected document with the same rules', function (): void {
    $response = $this->postJson('/validate', ['type' => 'receipt', 'document' => withLine(receipt(), 1, ['line_total' => '35.00'])])
        ->assertOk()
        ->assertJsonPath('fields.total.status', 'suspect');

    expect($response->json('fields')['lines.1.line_total']['status'])->toBe('suspect');
});

it('rejects an unknown document type', function (): void {
    $this->postJson('/validate', ['type' => 'invoice', 'document' => []])->assertStatus(422);
});

it('exports CSV with formula injection neutralized', function (): void {
    $this->post('/export/csv', ['type' => 'receipt', 'document' => receipt(['merchant' => '=HYPERLINK("x")'])])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertSee("merchant,\"'=HYPERLINK(\"\"x\"\")\",ok", false);
});

it('exports the model disagreements the screen still shows, and ignores unknown paths', function (): void {
    $csv = (string) $this->postJson('/export/csv', [
        'type' => 'receipt',
        'document' => receipt(),
        'disagreements' => ['total' => 'Haiku 5.5: 24.16, Sonnet 5.5: 24.46', 'nope.1.x' => 'ignored'],
    ])->assertOk()->getContent();

    expect($csv)->toContain('total,24.46,suspect,"Haiku 5.5: 24.16, Sonnet 5.5: 24.46"')
        ->and($csv)->not->toContain('ignored');
});

it('serves precomputed sample results and nothing else', function (): void {
    $this->getJson('/sample-results/does-not-exist')->assertNotFound();
    $this->getJson('/sample-results/..%2F..%2F.env')->assertNotFound();
});
