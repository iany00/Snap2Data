<?php

declare(strict_types=1);

use App\Extraction\Cascade\Cascade;
use App\Extraction\Cascade\Disagreement;
use App\Extraction\Cascade\EscalationPolicy;
use App\Extraction\Cascade\Strategy;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\Claude\Reading;
use App\Extraction\DocumentType;
use App\Extraction\FieldStatus;
use App\Extraction\Validation\ReceiptValidator;
use App\Extraction\Validation\Tolerances;
use App\Extraction\ValidationReport;
use Tests\Support\FakeExtractionClient;

function cascadeWith(FakeExtractionClient $client): Cascade
{
    return new Cascade($client, app(ModelCatalog::class), new Tolerances);
}

it('keeps the first reading when it passes every check', function (): void {
    $client = (new FakeExtractionClient)->push(reading('haiku', receipt()));

    $outcome = cascadeWith($client)->run(DocumentType::Receipt, 'jpeg');

    expect($client->models())->toBe(['haiku'])
        ->and($outcome->escalated())->toBeFalse()
        ->and($outcome->shownModel())->toBe('haiku')
        ->and($outcome->costNano())->toBe(2500 * 100 + 600 * 500);
});

it('escalates on two suspect fields and marks every disagreement', function (): void {
    // Haiku misreads 25.00 as 35.00: the line and the total no longer add up.
    $haiku = withLine(receipt(), 1, ['line_total' => '35.00']);
    $client = (new FakeExtractionClient)->push(reading('haiku', $haiku), reading('sonnet', receipt()));

    $outcome = cascadeWith($client)->run(DocumentType::Receipt, 'jpeg');

    expect($client->models())->toBe(['haiku', 'sonnet'])
        ->and($outcome->escalated())->toBeTrue()
        ->and($outcome->escalationReasons[0])->toStartWith('2 suspect fields')
        ->and($outcome->document)->toBe(receipt())
        ->and($outcome->report?->status('lines.1.line_total'))->toBe(FieldStatus::Suspect)
        ->and($outcome->disagreements)->toBe(['lines.1.line_total' => 'Haiku 5.5: 35.00, Sonnet 5.5: 25.00']);
});

it('does not escalate on a single suspect field', function (): void {
    $client = (new FakeExtractionClient)->push(reading('haiku', receipt(['vat_total' => '2.50'])));

    expect(cascadeWith($client)->run(DocumentType::Receipt, 'jpeg')->escalated())->toBeFalse();
});

it('escalates when the first call fails, and shows the second reading', function (): void {
    $client = (new FakeExtractionClient)->push(reading('haiku', null, Reading::FAILED_REFUSAL), reading('sonnet', receipt()));

    $outcome = cascadeWith($client)->run(DocumentType::Receipt, 'jpeg');

    expect($outcome->escalated())->toBeTrue()
        ->and($outcome->shownModel())->toBe('sonnet')
        ->and($outcome->disagreements)->toBe([]);
});

it('falls back to the first reading, problems marked, when the second call fails', function (): void {
    $haiku = receipt(['date' => '2099-01-01']);
    $client = (new FakeExtractionClient)->push(reading('haiku', $haiku), reading('sonnet', null, Reading::FAILED_TRUNCATED));

    $outcome = cascadeWith($client)->run(DocumentType::Receipt, 'jpeg');

    expect($outcome->failed())->toBeFalse()
        ->and($outcome->document)->toBe($haiku)
        ->and($outcome->report?->status('date'))->toBe(FieldStatus::Invalid);
});

it('fails when both readings fail, and still counts their cost', function (): void {
    $client = (new FakeExtractionClient)->push(
        reading('haiku', null, Reading::FAILED_TIMEOUT, 0, 0),
        reading('sonnet', null, Reading::FAILED_REFUSAL, 2600, 10),
    );

    $outcome = cascadeWith($client)->run(DocumentType::Receipt, 'jpeg');

    expect($outcome->failed())->toBeTrue()
        ->and($outcome->costNano())->toBe(2600 * 2000 + 10 * 10000);
});

it('runs a single model for the other strategies', function (): void {
    $client = (new FakeExtractionClient)->push(reading('sonnet', withLine(receipt(), 1, ['line_total' => '35.00'])));

    $outcome = cascadeWith($client)->run(DocumentType::Receipt, 'jpeg', Strategy::Sonnet);

    expect($client->models())->toBe(['sonnet'])->and($outcome->escalated())->toBeFalse();
});

it('reports stages as it goes', function (): void {
    $client = (new FakeExtractionClient)->push(reading('haiku', receipt(['total' => null])), reading('sonnet', receipt()));
    $stages = [];

    cascadeWith($client)->run(DocumentType::Receipt, 'jpeg', onStage: function (string $stage) use (&$stages): void {
        $stages[] = $stage;
    });

    expect($stages)->toBe(['reading:haiku', 'verifying:sonnet']);
});

it('escalates on an invalid field or an unreadable required field', function (): void {
    $shape = DocumentType::Receipt->shape();
    $validator = new ReceiptValidator(new Tolerances, fixedToday());

    expect(EscalationPolicy::reasons($validator->validate(receipt(['currency' => 'lei'])), $shape))->toHaveCount(1)
        ->and(EscalationPolicy::reasons($validator->validate(receipt(['total' => null, 'unreadable_fields' => ['total']])), $shape))->toHaveCount(1)
        ->and(EscalationPolicy::reasons($validator->validate(receipt(['merchant' => null, 'unreadable_fields' => ['merchant']])), $shape))->toBe([]);
});

it('compares readings as values, not as text', function (): void {
    $report = new ValidationReport;
    $marked = Disagreement::mark(
        DocumentType::Receipt,
        withLine(receipt(['merchant' => 'CORNER  GROCER']), 1, ['line_total' => '25']),
        receipt(),
        $report,
        'A',
        'B',
    );

    expect($marked)->toBe([]);
});

it('marks a different number of rows on the collection', function (): void {
    $report = new ValidationReport;
    $fewer = receipt();
    array_pop($fewer['lines']);

    $marked = Disagreement::mark(DocumentType::Receipt, $fewer, receipt(), $report, 'A', 'B');

    expect($marked)->toBe(['lines' => 'A read 2 rows, B read 3'])
        ->and($report->status('lines'))->toBe(FieldStatus::Suspect);
});

it('does not mark different spellings of the same time as a disagreement', function (): void {
    $other = withLine(timesheet(['total_hours' => '12:30']), 0, ['start' => '8:30', 'hours' => '8:00']);

    $marked = Disagreement::mark(DocumentType::Timesheet, $other, timesheet(), new ValidationReport, 'A', 'B');

    expect($marked)->toBe([]);
});
