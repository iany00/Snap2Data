<?php

declare(strict_types=1);

namespace App\Extraction\Validation;

use App\Extraction\FieldStatus;
use App\Extraction\Schema\ReceiptSchema;
use App\Extraction\Schema\Shape;
use App\Extraction\Support\Currency;
use App\Extraction\Support\Decimal;
use App\Extraction\Support\Values;
use App\Extraction\ValidationReport;

final class ReceiptValidator extends Validator
{
    /** Quantities are checked at their own precision, up to this many decimals. */
    private const MAX_QUANTITY_SCALE = 6;

    public function shape(): Shape
    {
        return ReceiptSchema::shape();
    }

    protected function rules(array $document, ValidationReport $report): void
    {
        $currency = Values::string($document, 'currency');
        if ($currency !== null && ! Currency::isCode($currency)) {
            $report->mark('currency', FieldStatus::Invalid, 'Not an ISO 4217 code (e.g. EUR)');
        }
        $scale = Currency::minorDigits($currency);

        $this->checkDate($document, 'date', 'date', $report);

        $lineSum = $this->checkLines($document, $report, $scale);
        $vatTotal = $this->money($document, 'vat_total', 'vat_total', $report, $scale);
        $total = $this->money($document, 'total', 'total', $report, $scale);

        $this->checkVat($document, $report, $scale, $vatTotal);

        if ($lineSum === null || $total === null) {
            return;
        }

        $pricesIncludeVat = ($document['prices_include_vat'] ?? null) !== false;
        if ($pricesIncludeVat) {
            $expected = $lineSum;
            $explain = 'Lines add up to '.Decimal::format($lineSum, $scale);
        } elseif ($vatTotal !== null) {
            $expected = $lineSum + $vatTotal;
            $explain = 'Lines + VAT = '.Decimal::format($lineSum, $scale).' + '.Decimal::format($vatTotal, $scale).' = '.Decimal::format($expected, $scale);
        } else {
            return;
        }

        if (abs($expected - $total) > $this->tolerances->totalMinorUnits) {
            $report->mark('total', FieldStatus::Suspect, $explain.', but the total says '.Decimal::format($total, $scale));
        }
    }

    /**
     * Checks every line; returns the sum of line totals, or null when any line
     * total is missing (then the receipt total cannot be checked).
     *
     * @param  array<mixed>  $document
     */
    private function checkLines(array $document, ValidationReport $report, int $scale): ?int
    {
        $sum = 0;
        $complete = true;

        foreach (Values::rows($document, 'lines') as $i => $row) {
            $p = "lines.{$i}";

            $quantity = null;
            $quantityScale = 0;
            $rawQuantity = Values::string($row, 'quantity');
            if ($rawQuantity !== null) {
                $quantityScale = min(Decimal::scaleOf($rawQuantity), self::MAX_QUANTITY_SCALE);
                $quantity = Decimal::toScaled($rawQuantity, $quantityScale);
                if ($quantity === null) {
                    $report->mark("{$p}.quantity", FieldStatus::Invalid, 'Not a number');
                } elseif ($quantity === 0) {
                    $report->mark("{$p}.quantity", FieldStatus::Invalid, 'Quantity is zero');
                    $quantity = null;
                }
            }

            $unitPrice = $this->money($row, 'unit_price', "{$p}.unit_price", $report, $scale);
            $lineTotal = $this->money($row, 'line_total', "{$p}.line_total", $report, $scale);

            $kind = Values::string($row, 'kind');
            if ($kind !== null && ! in_array(strtolower($kind), ['product', 'discount'], true)) {
                $report->mark("{$p}.kind", FieldStatus::Invalid, 'Must be "product" or "discount"');
            }

            if ($quantity !== null && $unitPrice !== null && $lineTotal !== null) {
                $expected = self::product($quantity, $unitPrice, $quantityScale);
                if ($expected === null) {
                    $report->mark("{$p}.quantity", FieldStatus::Suspect, 'Too large to check against the line total');
                } elseif (abs($expected - $lineTotal) > $this->tolerances->lineMinorUnits) {
                    $report->mark("{$p}.line_total", FieldStatus::Suspect, sprintf(
                        '%s × %s = %s, but the line says %s',
                        Decimal::canonical((string) $rawQuantity) ?? $rawQuantity,
                        Decimal::format($unitPrice, $scale),
                        Decimal::format($expected, $scale),
                        Decimal::format($lineTotal, $scale),
                    ));
                }
            }

            if ($lineTotal !== null && $kind !== null) {
                if (strtolower($kind) === 'discount' && $lineTotal > 0) {
                    $report->mark("{$p}.line_total", FieldStatus::Suspect, 'A discount line should be negative');
                } elseif (strtolower($kind) === 'product' && $lineTotal < 0) {
                    $report->mark("{$p}.line_total", FieldStatus::Suspect, 'A product line is negative: is it a discount?');
                }
            }

            if ($lineTotal === null) {
                $complete = false;
            } else {
                $sum += $lineTotal;
            }
        }

        return $complete ? $sum : null;
    }

    /**
     * @param  array<mixed>  $document
     */
    private function checkVat(array $document, ValidationReport $report, int $scale, ?int $vatTotal): void
    {
        $rows = Values::rows($document, 'vat_rates');
        $sum = 0;
        $complete = $rows !== [];

        foreach ($rows as $i => $row) {
            $rate = Values::string($row, 'rate');
            if ($rate !== null) {
                $percent = Decimal::toScaled($rate, 2);
                if ($percent === null || $percent < 0 || $percent > 100_00) {
                    $report->mark("vat_rates.{$i}.rate", FieldStatus::Invalid, 'Not a percentage between 0 and 100');
                }
            }
            $this->money($row, 'base', "vat_rates.{$i}.base", $report, $scale);
            $amount = $this->money($row, 'amount', "vat_rates.{$i}.amount", $report, $scale);
            if ($amount === null) {
                $complete = false;
            } else {
                $sum += $amount;
            }
        }

        if ($complete && $vatTotal !== null && abs($sum - $vatTotal) > $this->tolerances->totalMinorUnits) {
            $report->mark('vat_total', FieldStatus::Suspect, 'VAT per rate adds up to '.Decimal::format($sum, $scale).', but the VAT total says '.Decimal::format($vatTotal, $scale));
        }
    }

    /**
     * @param  array<mixed>  $data
     */
    private function money(array $data, string $key, string $path, ValidationReport $report, int $scale): ?int
    {
        $raw = Values::string($data, $key);
        if ($raw === null) {
            return null;
        }

        $value = Decimal::toScaled($raw, $scale);
        if ($value === null) {
            $report->mark($path, FieldStatus::Invalid, 'Not a number');
        }

        return $value;
    }

    /**
     * quantity × unit price in minor units, rounded half away from zero; null
     * when the product would not fit in an integer.
     */
    private static function product(int $quantity, int $unitPrice, int $quantityScale): ?int
    {
        if ($unitPrice !== 0 && abs($quantity) > intdiv(PHP_INT_MAX, abs($unitPrice))) {
            return null;
        }

        return self::divRound($quantity * $unitPrice, 10 ** $quantityScale);
    }

    private static function divRound(int $numerator, int $denominator): int
    {
        $half = intdiv($denominator, 2);

        return $numerator >= 0
            ? intdiv($numerator + $half, $denominator)
            : -intdiv(-$numerator + $half, $denominator);
    }
}
