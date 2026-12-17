<?php

declare(strict_types=1);

namespace App\Eval;

use App\Extraction\DocumentType;
use App\Extraction\FieldStatus;
use App\Extraction\Schema\Shape;
use App\Extraction\Schema\ValueKind;
use App\Extraction\Support\FieldValue;
use App\Extraction\Support\Values;
use App\Extraction\ValidationReport;

/**
 * Compares a reading with the ground truth, following docs/eval-rules.md.
 *
 * A misread is "caught" when the user was told to look at it: the field was
 * not marked ok; for a missing or extra row, the collection or the row was
 * not marked ok; for a document where every reading failed, always (the UI
 * says so and offers an empty form). It is "missed" when it was shown as ok.
 */
final readonly class Comparer
{
    public const LINE_MATCH_SIMILARITY = 0.8;

    public const TEXT_CORRECT_SIMILARITY = 0.9;

    private Shape $shape;

    private ScoreSheet $sheet;

    /**
     * @param  array<mixed>  $truth
     * @param  array<mixed>  $predicted
     */
    private function __construct(
        DocumentType $type,
        private array $truth,
        private array $predicted,
        private ValidationReport $report,
        private bool $failed,
    ) {
        $this->shape = $type->shape();
        $this->sheet = new ScoreSheet;
    }

    /**
     * @param  array<mixed>  $truth
     * @param  array<mixed>|null  $predicted  null when every reading failed
     */
    public static function compare(DocumentType $type, array $truth, ?array $predicted, ?ValidationReport $report): DocumentScore
    {
        $comparer = new self($type, $truth, $predicted ?? [], $report ?? new ValidationReport, $predicted === null);

        foreach ($comparer->shape->fields as $field) {
            $comparer->field($field, $field, $truth[$field] ?? null, $comparer->predicted[$field] ?? null, $comparer->flagged($field));
        }
        foreach (array_keys($comparer->shape->collections) as $collection) {
            $comparer->collection($collection);
        }

        return $comparer->sheet->toScore();
    }

    private function collection(string $collection): void
    {
        $columns = $this->shape->collections[$collection];
        $truthRows = Values::rows($this->truth, $collection);
        $predictedRows = Values::rows($this->predicted, $collection);
        $matches = $this->matchRows($collection, $truthRows, $predictedRows);

        foreach ($truthRows as $i => $truthRow) {
            $j = $matches[$i];
            $allCorrect = $j !== null;
            foreach ($columns as $column) {
                $allCorrect = $this->field(
                    "{$collection}.{$i}.{$column}",
                    "{$collection}.0.{$column}",
                    $truthRow[$column] ?? null,
                    $j === null ? null : ($predictedRows[$j][$column] ?? null),
                    // A matched row's cell answers for itself; a missing row is
                    // flagged only through its collection.
                    $j === null ? $this->flagged($collection) : $this->flagged("{$collection}.{$j}.{$column}"),
                ) && $allCorrect;
            }
            if ($collection === 'lines') {
                $this->sheet->line($allCorrect);
            }
        }

        // Rows the model read that are not on the document: one wrong field each.
        $matched = array_flip(array_filter($matches, fn (?int $j): bool => $j !== null));
        foreach (array_keys($predictedRows) as $j) {
            if (! isset($matched[$j])) {
                $flagged = $this->flagged($collection)
                    || array_any($columns, fn (string $column): bool => $this->flagged("{$collection}.{$j}.{$column}"));
                $this->sheet->wrong("{$collection}.extra.{$j}", null, 'extra row', $flagged || $this->failed);
            }
        }
    }

    /**
     * Scores one field; returns whether it was right (or not counted).
     *
     * @param  string  $kindPath  a path the shape knows, for the value kind
     */
    private function field(string $path, string $kindPath, mixed $expected, mixed $got, bool $flagged): bool
    {
        if (Values::isEmpty($expected) && Values::isEmpty($got)) {
            return true; // not on the document and not invented: not counted
        }

        if (self::equal($this->shape->kind($kindPath), $expected, $got)) {
            $this->sheet->right($path, $flagged);

            return true;
        }

        $this->sheet->wrong($path, FieldValue::text($expected), FieldValue::text($got), $flagged || $this->failed);

        return false;
    }

    private function flagged(string $path): bool
    {
        return $this->report->status($path) !== FieldStatus::Ok;
    }

    /**
     * Truth row index => predicted row index (or null).
     *
     * First pass, by the match key: the row at the same position if its key
     * agrees, otherwise the best-agreeing unmatched row. Second pass, for truth
     * rows still unmatched: the row at the same position, if no other truth row
     * took it. So a row whose key was misread or left empty is still compared
     * cell by cell, and a skipped row does not shift the rest.
     *
     * @param  list<array<mixed>>  $truthRows
     * @param  list<array<mixed>>  $predictedRows
     * @return array<int, int|null>
     */
    private function matchRows(string $collection, array $truthRows, array $predictedRows): array
    {
        $key = $this->shape->matchKey($collection);
        $used = [];
        $matches = array_fill(0, count($truthRows), null);

        if ($key !== null) {
            $kind = $this->shape->kind("{$collection}.0.{$key}");
            foreach ($truthRows as $i => $truthRow) {
                $agreement = fn (int $j): float => self::keyAgreement($kind, $truthRow[$key] ?? null, $predictedRows[$j][$key] ?? null);

                if (isset($predictedRows[$i]) && ! isset($used[$i]) && $agreement($i) >= self::LINE_MATCH_SIMILARITY) {
                    $best = $i;
                } else {
                    $unused = array_keys(array_diff_key($predictedRows, $used));
                    $best = self::best(array_map($agreement, array_combine($unused, $unused)));
                }

                if ($best !== null) {
                    $matches[$i] = $best;
                    $used[$best] = true;
                }
            }
        }

        foreach (array_keys($truthRows) as $i) {
            if ($matches[$i] === null && isset($predictedRows[$i]) && ! isset($used[$i])) {
                $matches[$i] = $i;
                $used[$i] = true;
            }
        }

        return $matches;
    }

    /**
     * The candidate with the highest agreement, if it reaches the threshold.
     *
     * @param  array<int, float>  $candidates  predicted row => agreement
     */
    private static function best(array $candidates): ?int
    {
        $candidates = array_filter($candidates, fn (float $a): bool => $a >= self::LINE_MATCH_SIMILARITY);
        if ($candidates === []) {
            return null;
        }
        arsort($candidates);

        return array_key_first($candidates);
    }

    public static function equal(ValueKind $kind, mixed $expected, mixed $got): bool
    {
        if (Values::isEmpty($expected) || Values::isEmpty($got)) {
            return Values::isEmpty($expected) && Values::isEmpty($got);
        }

        return $kind === ValueKind::Text
            ? self::similarity((string) FieldValue::text($expected), (string) FieldValue::text($got)) >= self::TEXT_CORRECT_SIMILARITY
            : $kind->canonical($expected) === $kind->canonical($got);
    }

    /**
     * 1 − normalized Levenshtein distance over folded text. Levenshtein works
     * on bytes and up to 255 of them; longer text falls back to similar_text().
     */
    public static function similarity(string $a, string $b): float
    {
        $a = FieldValue::fold($a);
        $b = FieldValue::fold($b);
        if ($a === $b) {
            return 1.0;
        }
        $longest = max(strlen($a), strlen($b));
        if ($longest > 255) {
            similar_text($a, $b, $percent);

            return $percent / 100;
        }

        return 1 - levenshtein($a, $b) / $longest;
    }

    /**
     * Text keys agree by similarity; numbers and dates must be the same value.
     * An empty key never agrees.
     */
    private static function keyAgreement(ValueKind $kind, mixed $truth, mixed $predicted): float
    {
        if (Values::isEmpty($truth) || Values::isEmpty($predicted)) {
            return 0.0;
        }

        return $kind === ValueKind::Text
            ? self::similarity((string) FieldValue::text($truth), (string) FieldValue::text($predicted))
            : (self::equal($kind, $truth, $predicted) ? 1.0 : 0.0);
    }
}
