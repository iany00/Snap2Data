<?php

declare(strict_types=1);

namespace App\Extraction\Support;

use Normalizer;

/**
 * Text helpers for field values as the model or the user wrote them.
 */
final class FieldValue
{
    /**
     * Case-folded text without diacritics or repeated whitespace.
     */
    public static function fold(string $text): string
    {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        $text = is_string($decomposed) ? $decomposed : $text;
        $text = (string) preg_replace('/\p{Mn}+/u', '', $text);

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    /**
     * A scalar as text ("true"/"false" for booleans); null for anything else.
     */
    public static function text(mixed $value): ?string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => null,
        };
    }
}
