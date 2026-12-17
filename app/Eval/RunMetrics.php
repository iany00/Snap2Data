<?php

declare(strict_types=1);

namespace App\Eval;

use App\Extraction\Cascade\Outcome;

/**
 * Totals for one pass over the dataset with one configuration.
 */
final class RunMetrics
{
    public int $documents = 0;

    public int $documentsCorrect = 0;

    public int $fields = 0;

    public int $fieldsCorrect = 0;

    public int $lines = 0;

    public int $linesCorrect = 0;

    public int $misreads = 0;

    public int $caught = 0;

    public int $falseAlarms = 0;

    public int $escalated = 0;

    public int $failed = 0;

    public int $costNano = 0;

    /** @var list<int> */
    public array $latencies = [];

    /** @var list<array{document: string, path: string, expected: ?string, got: ?string, caught: bool}> */
    public array $errors = [];

    public function add(string $document, Outcome $outcome, DocumentScore $score): void
    {
        $this->documents++;
        $this->documentsCorrect += $score->correct() ? 1 : 0;
        $this->fields += $score->fields;
        $this->fieldsCorrect += $score->fieldsCorrect;
        $this->lines += $score->lines;
        $this->linesCorrect += $score->linesCorrect;
        $this->misreads += count($score->errors);
        $this->caught += $score->caught();
        $this->falseAlarms += count($score->falseAlarms);
        $this->escalated += $outcome->escalated() ? 1 : 0;
        $this->failed += $outcome->failed() ? 1 : 0;
        $this->costNano += $outcome->costNano();
        $this->latencies[] = $outcome->latencyMs();

        foreach ($score->errors as $error) {
            $this->errors[] = ['document' => $document, ...$error];
        }
    }

    public function missed(): int
    {
        return $this->misreads - $this->caught;
    }

    public function costPerDocumentNano(): int
    {
        return $this->documents === 0 ? 0 : intdiv($this->costNano, $this->documents);
    }

    public function percentile(int $p): int
    {
        if ($this->latencies === []) {
            return 0;
        }
        $sorted = $this->latencies;
        sort($sorted);
        $index = (int) ceil($p / 100 * count($sorted)) - 1;

        return $sorted[max(0, min($index, count($sorted) - 1))];
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'documents' => $this->documents,
            'documents_correct' => $this->documentsCorrect,
            'fields' => $this->fields,
            'fields_correct' => $this->fieldsCorrect,
            'lines' => $this->lines,
            'lines_correct' => $this->linesCorrect,
            'misreads' => $this->misreads,
            'caught' => $this->caught,
            'missed' => $this->missed(),
            'false_alarms' => $this->falseAlarms,
            'escalated' => $this->escalated,
            'failed' => $this->failed,
            'cost_nano' => $this->costNano,
            'cost_per_document_nano' => $this->costPerDocumentNano(),
            'latency_p50_ms' => $this->percentile(50),
            'latency_p95_ms' => $this->percentile(95),
        ];
    }
}
