<?php

declare(strict_types=1);

use App\Extraction\DocumentType;
use App\Extraction\Export\CsvExporter;
use App\Extraction\Validation\ReceiptValidator;
use App\Extraction\Validation\Tolerances;

it('neutralizes cells a spreadsheet would run as formulas', function (string $value): void {
    expect(CsvExporter::cell($value))->toBe("'".$value);
})->with(['=HYPERLINK("http://x")', '+1+1', '-2+3', '-1-cmd|calc', '@SUM(A1)', "\tx", "\rx"]);

it('leaves ordinary text and plain numbers alone, negative amounts included', function (string $value): void {
    expect(CsvExporter::cell($value))->toBe($value);
})->with(['Apples', '-2.00', '25.00', '-3', '0.456']);

it('exports one row per field with its status', function (): void {
    $document = receipt(['merchant' => '=cmd|calc']);
    $csv = CsvExporter::export(DocumentType::Receipt, $document, (new ReceiptValidator(new Tolerances, fixedToday()))->validate($document));

    expect($csv)->toStartWith("field,value,status,notes\n")
        ->toContain("merchant,'=cmd|calc,ok,")
        ->toContain('lines.1.line_total,25.00,ok,');
});
