<?php

declare(strict_types=1);

namespace App\Extraction\Export;

use App\Extraction\DocumentType;
use App\Extraction\Support\FieldValue;
use App\Extraction\ValidationReport;

/**
 * One row per field: path, value, status. The text comes from images anyone
 * can upload, so a cell that a spreadsheet would run as a formula is
 * prefixed with an apostrophe.
 */
final class CsvExporter
{
    /**
     * @param  array<mixed>  $document
     */
    public static function export(DocumentType $type, array $document, ValidationReport $report): string
    {
        $handle = fopen('php://temp', 'r+');
        assert($handle !== false);

        fputcsv($handle, ['field', 'value', 'status', 'notes'], escape: '');
        foreach ($type->shape()->flatten($document) as $path => $value) {
            $check = $report->get($path);
            fputcsv($handle, [
                $path,
                self::cell(FieldValue::text($value) ?? ''),
                $check->status->value,
                self::cell(implode('; ', $check->reasons)),
            ], escape: '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Prefixes a quote to text a spreadsheet would run as a formula (OWASP CSV
     * injection). A plain number, negative amounts included, stays a number,
     * so a discount line of -2.00 still adds up in the sheet.
     */
    public static function cell(string $value): string
    {
        if (preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
