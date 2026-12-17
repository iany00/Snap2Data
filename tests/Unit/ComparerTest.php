<?php

declare(strict_types=1);

use App\Eval\Comparer;
use App\Eval\EvalConfig;
use App\Eval\MarkdownReport;
use App\Eval\RunMetrics;
use App\Extraction\Cascade\Outcome;
use App\Extraction\Cascade\Strategy;
use App\Extraction\DocumentType;
use App\Extraction\FieldStatus;
use App\Extraction\Validation\ReceiptValidator;
use App\Extraction\Validation\Tolerances;

function score(array $truth, ?array $predicted)
{
    $report = $predicted === null ? null : (new ReceiptValidator(new Tolerances, fixedToday()))->validate($predicted);

    return Comparer::compare(DocumentType::Receipt, $truth, $predicted, $report);
}

it('scores a perfect reading as fully correct', function (): void {
    $score = score(receipt(), receipt());

    // 6 top-level fields + 3 lines × 5 cells, minus the discount line's 2 empty ones + 1 VAT row × 3
    expect($score->correct())->toBeTrue()
        ->and($score->fields)->toBe(6 + 13 + 3)
        ->and($score->fieldsCorrect)->toBe($score->fields)
        ->and($score->lines)->toBe(3)
        ->and($score->linesCorrect)->toBe(3);
});

it('normalizes numbers and free text before comparing', function (): void {
    $predicted = withLine(receipt(['merchant' => 'corner grocer', 'total' => '24.460']), 1, ['description' => 'Coffee  beans']);

    expect(score(receipt(), $predicted)->correct())->toBeTrue();
});

it('counts a misread the checks flagged as caught', function (): void {
    $predicted = withLine(receipt(), 1, ['line_total' => '35.00']); // arithmetic breaks

    $score = score(receipt(), $predicted);

    expect($score->errors)->toHaveCount(1)
        ->and($score->caught())->toBe(1)
        ->and($score->missed())->toBe(0);
});

it('counts a coherent misread as missed', function (): void {
    // 7 read as 1 in the merchant name: nothing to check it against.
    $score = score(receipt(['merchant' => 'Shop 7']), receipt(['merchant' => 'Shop 1']));

    expect($score->missed())->toBe(1);
});

it('matches rows by description, not only by position', function (): void {
    $truth = receipt();
    $predicted = receipt();
    $predicted['lines'] = [$truth['lines'][1], $truth['lines'][0], $truth['lines'][2]];

    expect(score($truth, $predicted)->correct())->toBeTrue();
});

it('counts a missing row as errors', function (): void {
    $predicted = receipt();
    array_pop($predicted['lines']);

    $score = score(receipt(), $predicted);

    expect(array_column($score->errors, 'path'))->toContain('lines.2.line_total')
        ->and($score->linesCorrect)->toBe(2);
});

it('counts an extra row as one error', function (): void {
    $predicted = receipt();
    $predicted['lines'][] = ['description' => 'Gift wrap', 'quantity' => '1', 'unit_price' => '1.00', 'line_total' => '1.00', 'kind' => 'product'];

    $score = score(receipt(), $predicted);

    expect(array_column($score->errors, 'path'))->toBe(['lines.extra.3'])
        // The sum check flags the total, not the row itself: by the rules, missed.
        ->and($score->missed())->toBe(1);
});

it('counts a field invented where the truth is empty', function (): void {
    expect(score(receipt(['vat_total' => null]), receipt())->errors)->toHaveCount(1);
});

it('scores a failed reading as all wrong but caught: the UI says nothing was read', function (): void {
    $score = score(receipt(), null);

    expect($score->fieldsCorrect)->toBe(0)
        ->and($score->caught())->toBe($score->fields)
        ->and($score->missed())->toBe(0);
});

it('keeps a row matched by position when its description was left unreadable', function (): void {
    $predicted = withLine(receipt(), 1, ['description' => null]);
    $predicted['unreadable_fields'] = ['lines.1.description'];
    $score = score(receipt(), $predicted);

    expect($score->errors)->toHaveCount(1)
        ->and($score->errors[0]['path'])->toBe('lines.1.description')
        ->and($score->caught())->toBe(1);
});

it('keeps a row matched by position when a short description is misread', function (): void {
    $truth = withLine(receipt(), 0, ['description' => 'Apa']);
    $predicted = withLine(receipt(), 0, ['description' => 'Ape']);

    expect(score($truth, $predicted)->errors)->toHaveCount(1);
});

it('matches VAT rows by rate as a number', function (): void {
    $predicted = receipt();
    $predicted['vat_rates'][0]['rate'] = '9.00';

    expect(score(receipt(), $predicted)->correct())->toBeTrue();
});

it('matches a skipped line to the right row, not by position', function (): void {
    $predicted = receipt();
    array_splice($predicted['lines'], 0, 1);
    $score = score(receipt(), $predicted);

    // The first line is missing (its 5 cells); the others still match their own rows.
    expect($score->errors)->toHaveCount(5)
        ->and(array_unique(array_map(fn (array $e): string => substr($e['path'], 0, 7), $score->errors)))->toBe(['lines.0']);
});

it('does not count a matched cell as caught only because its collection was flagged', function (): void {
    $predicted = withLine(receipt(), 0, ['description' => 'Pears']);
    $report = (new ReceiptValidator(new Tolerances, fixedToday()))->validate($predicted);
    $report->mark('lines', FieldStatus::Suspect, 'row count differs');
    $score = Comparer::compare(DocumentType::Receipt, receipt(), $predicted, $report);

    expect($score->missed())->toBe(1);
});

it('parses configurations', function (): void {
    expect(EvalConfig::parse('cascade', 1600)->name())->toBe('cascade@1600')
        ->and(EvalConfig::parse('haiku@2576', 1600)->maxLongEdge)->toBe(2576)
        ->and(fn () => EvalConfig::parse('gpt', 1600))->toThrow(InvalidArgumentException::class);
});

it('renders counts as x / y with the range over runs', function (): void {
    $outcome = new Outcome(DocumentType::Receipt, Strategy::Cascade, receipt(), null, [reading('haiku', receipt())], [], []);
    $good = new RunMetrics;
    $good->add('r1', $outcome, score(receipt(), receipt()));
    $bad = new RunMetrics;
    $bad->add('r1', $outcome, score(receipt(['merchant' => 'Shop 7']), receipt(['merchant' => 'Shop 1'])));

    $markdown = MarkdownReport::render(['cascade@1600' => [$good, $bad]], 'frozen', '2026-12-17');

    expect($markdown)->toContain('n = 1 documents')
        ->toContain('| `cascade@1600` | 21.5 / 22 [21–22] | 3 / 3 | 0.5 / 1 [0–1] | 0 / 0.5 |')
        ->toContain('indicative only');
});
