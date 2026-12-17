<?php

declare(strict_types=1);

namespace App\Extraction\Schema;

use App\Extraction\Schema\JsonSchema as S;
use App\Extraction\Schema\ValueKind as K;

final class ReceiptSchema
{
    public static function shape(): Shape
    {
        return new Shape(
            fieldKinds: [
                'merchant' => K::Text,
                'date' => K::Exact,
                'currency' => K::Exact,
                'prices_include_vat' => K::Bool,
                'vat_total' => K::Number,
                'total' => K::Number,
            ],
            collectionKinds: [
                'lines' => [
                    'description' => K::Text,
                    'quantity' => K::Number,
                    'unit_price' => K::Number,
                    'line_total' => K::Number,
                    'kind' => K::Exact,
                ],
                'vat_rates' => ['rate' => K::Number, 'base' => K::Number, 'amount' => K::Number],
            ],
            required: ['date', 'total', 'lines'],
            matchOn: ['lines' => 'description', 'vat_rates' => 'rate'],
        );
    }

    /**
     * 14 nullable (union) properties: under the 16 that one request allows.
     *
     * @return array<string, mixed>
     */
    public static function jsonSchema(): array
    {
        $amount = 'Decimal string with a dot, no thousands separator or currency sign, e.g. "1234.50". Negative for discounts.';

        return S::object([
            'merchant' => S::nullableString('Store or business name as printed.'),
            'date' => S::nullableString('Purchase date as YYYY-MM-DD.'),
            'currency' => S::nullableString('ISO 4217 code, e.g. "RON", "EUR", "USD".'),
            'prices_include_vat' => [
                'type' => ['boolean', 'null'],
                'description' => 'True when line prices already include VAT (normal for retail receipts in the EU).',
            ],
            'lines' => S::arrayOf(S::object([
                'description' => S::nullableString('Item text as printed.'),
                'quantity' => S::nullableString('Decimal string; may be fractional for weighed goods, e.g. "0.456". Null if not printed.'),
                'unit_price' => S::nullableString($amount),
                'line_total' => S::nullableString($amount),
                'kind' => S::nullableEnum(['product', 'discount'], 'A discount, voucher or rebate line is "discount".'),
            ]), 'Every item and discount line, in printed order.'),
            'vat_rates' => S::arrayOf(S::object([
                'rate' => S::nullableString('VAT rate in percent as a decimal string, e.g. "19" or "9".'),
                'base' => S::nullableString($amount),
                'amount' => S::nullableString($amount),
            ]), 'The VAT breakdown per rate, if printed. Empty if absent.'),
            'vat_total' => S::nullableString('Total VAT if printed. '.$amount),
            'total' => S::nullableString('The amount paid. '.$amount),
            'unreadable_fields' => S::unreadableFields(),
        ]);
    }
}
