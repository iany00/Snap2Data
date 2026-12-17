<?php

declare(strict_types=1);

use App\Extraction\FieldStatus;
use App\Extraction\Validation\ReceiptValidator;
use App\Extraction\Validation\Tolerances;
use App\Extraction\ValidationReport;

function checkReceipt(array $document): ValidationReport
{
    return (new ReceiptValidator(new Tolerances, fixedToday()))->validate($document);
}

it('marks every field of a consistent receipt ok', function (): void {
    $report = checkReceipt(receipt());

    expect($report->counts())->toMatchArray(['suspect' => 0, 'invalid' => 0, 'unreadable' => 0])
        ->and($report->status('lines.0.quantity'))->toBe(FieldStatus::Ok);
});

it('flags a line whose quantity times price does not match its total', function (): void {
    $report = checkReceipt(withLine(receipt(['total' => '34.46']), 1, ['line_total' => '35.00']));

    expect($report->status('lines.1.line_total'))->toBe(FieldStatus::Suspect)
        ->and($report->get('lines.1.line_total')->reasons)->toContain('2 × 12.50 = 25.00, but the line says 35.00');
});

it('accepts fractional quantities for weighed goods within one minor unit', function (): void {
    // 0.456 × 3.20 = 1.4592: printed as 1.46 or, by some tills, 1.45
    $report = checkReceipt(withLine(receipt(['total' => '24.45']), 0, ['line_total' => '1.45']));

    expect($report->status('lines.0.line_total'))->toBe(FieldStatus::Ok);
});

it('does not add VAT to the line sum when prices include it', function (): void {
    $report = checkReceipt(receipt(['total' => '26.48'])); // 24.46 + 2.02: double-counted VAT

    expect($report->status('total'))->toBe(FieldStatus::Suspect)
        ->and($report->get('total')->reasons[0])->toBe('Lines add up to 24.46, but the total says 26.48');
});

it('adds VAT when prices exclude it', function (): void {
    expect(checkReceipt(receipt(['prices_include_vat' => false, 'total' => '26.48']))->status('total'))->toBe(FieldStatus::Ok)
        ->and(checkReceipt(receipt(['prices_include_vat' => false]))->status('total'))->toBe(FieldStatus::Suspect);
});

it('treats an unknown prices_include_vat as included, the norm for receipts', function (): void {
    expect(checkReceipt(receipt(['prices_include_vat' => null]))->status('total'))->toBe(FieldStatus::Ok);
});

it('skips the total check when a line total is missing', function (): void {
    $report = checkReceipt(withLine(receipt(['total' => '99.00']), 1, ['line_total' => null]));

    expect($report->status('total'))->toBe(FieldStatus::Ok);
});

it('expects discount lines to be negative and product lines positive', function (): void {
    $positiveDiscount = checkReceipt(withLine(receipt(['total' => '28.46']), 2, ['line_total' => '2.00']));
    $negativeProduct = checkReceipt(withLine(receipt(), 2, ['kind' => 'product']));

    expect($positiveDiscount->get('lines.2.line_total')->reasons)->toContain('A discount line should be negative')
        ->and($negativeProduct->get('lines.2.line_total')->reasons)->toContain('A product line is negative: is it a discount?');
});

it('checks the VAT breakdown against the VAT total', function (): void {
    $report = checkReceipt(receipt(['vat_total' => '2.50']));

    expect($report->status('vat_total'))->toBe(FieldStatus::Suspect);
});

it('rejects dates in the future or in the wrong format', function (string $date, string $reason): void {
    $report = checkReceipt(receipt(['date' => $date]));

    expect($report->status('date'))->toBe(FieldStatus::Invalid)
        ->and($report->get('date')->reasons)->toContain($reason);
})->with([
    ['2027-01-05', 'The date is in the future'],
    ['03.11.2026', 'Not a valid date (YYYY-MM-DD)'],
    ['2026-02-30', 'Not a valid date (YYYY-MM-DD)'],
]);

it('rejects values that are not numbers', function (): void {
    $report = checkReceipt(withLine(receipt(), 1, ['unit_price' => '12,50']));

    expect($report->status('lines.1.unit_price'))->toBe(FieldStatus::Invalid);
});

it('rejects a currency that is not an ISO code', function (): void {
    expect(checkReceipt(receipt(['currency' => 'lei']))->status('currency'))->toBe(FieldStatus::Invalid);
});

it('marks fields the model could not read as unreadable', function (): void {
    $report = checkReceipt(receipt(['merchant' => null, 'unreadable_fields' => ['merchant']]));

    expect($report->status('merchant'))->toBe(FieldStatus::Unreadable);
});

it('marks an empty optional field ok and an empty required field unreadable', function (): void {
    $report = checkReceipt(receipt(['vat_total' => null, 'vat_rates' => [], 'total' => null]));

    expect($report->status('vat_total'))->toBe(FieldStatus::Ok)
        ->and($report->status('total'))->toBe(FieldStatus::Unreadable);
});

it('marks a receipt without lines unreadable', function (): void {
    expect(checkReceipt(receipt(['lines' => []]))->status('lines'))->toBe(FieldStatus::Unreadable);
});

it('keeps a value the model flagged as hard to read, but marks it suspect', function (): void {
    $report = checkReceipt(receipt(['unreadable_fields' => ['merchant']]));

    expect($report->status('merchant'))->toBe(FieldStatus::Suspect);
});

it('uses the currency minor unit', function (): void {
    $yen = receipt([
        'currency' => 'JPY',
        'lines' => [['description' => 'Tea', 'quantity' => '2', 'unit_price' => '150', 'line_total' => '300', 'kind' => 'product']],
        'vat_rates' => [],
        'vat_total' => null,
        'total' => '300',
    ]);

    expect(checkReceipt($yen)->counts()['suspect'])->toBe(0);
});

it('checks quantities at their own precision', function (): void {
    // 0.4567 × 99.99 = 45.665…, printed 45.67; rounding the quantity to 0.457 would give 45.70.
    $document = receipt(['lines' => [['description' => 'Cheese', 'quantity' => '0.4567', 'unit_price' => '99.99', 'line_total' => '45.67', 'kind' => 'product']], 'vat_rates' => [], 'vat_total' => null, 'total' => '45.67']);

    expect(checkReceipt($document)->status('lines.0.line_total'))->toBe(FieldStatus::Ok);
});

it('does not crash on a product too large for an integer', function (): void {
    $document = withLine(receipt(), 0, ['quantity' => '999999999999', 'unit_price' => '9999999999999']);

    expect(checkReceipt($document)->status('lines.0.quantity'))->toBe(FieldStatus::Suspect);
});

it('accepts tomorrow, for timezones ahead of the server', function (): void {
    expect(checkReceipt(receipt(['date' => '2026-12-18']))->status('date'))->toBe(FieldStatus::Ok)
        ->and(checkReceipt(receipt(['date' => '2026-12-19']))->status('date'))->toBe(FieldStatus::Invalid);
});
