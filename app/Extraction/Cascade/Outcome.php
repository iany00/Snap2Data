<?php

declare(strict_types=1);

namespace App\Extraction\Cascade;

use App\Extraction\Claude\Reading;
use App\Extraction\DocumentType;
use App\Extraction\ValidationReport;

/**
 * What the user sees: the document that is shown, the verdict per field, and
 * how it was obtained.
 */
final readonly class Outcome
{
    /**
     * @param  array<mixed>|null  $document  null when every reading failed
     * @param  list<Reading>  $readings  in call order
     * @param  list<string>  $escalationReasons
     * @param  array<string, string>  $disagreements  path => both values, where the two readings differ
     */
    public function __construct(
        public DocumentType $type,
        public Strategy $strategy,
        public ?array $document,
        public ?ValidationReport $report,
        public array $readings,
        public array $escalationReasons,
        public array $disagreements,
    ) {}

    public function failed(): bool
    {
        return $this->document === null;
    }

    public function escalated(): bool
    {
        return $this->strategy === Strategy::Cascade && count($this->readings) > 1;
    }

    public function costNano(): int
    {
        return array_sum(array_map(fn (Reading $r): int => $r->costNano, $this->readings));
    }

    public function latencyMs(): int
    {
        return array_sum(array_map(fn (Reading $r): int => $r->latencyMs, $this->readings));
    }

    public function inputTokens(): int
    {
        return array_sum(array_map(fn (Reading $r): int => $r->inputTokens, $this->readings));
    }

    public function outputTokens(): int
    {
        return array_sum(array_map(fn (Reading $r): int => $r->outputTokens, $this->readings));
    }

    /**
     * The model whose reading is shown.
     */
    public function shownModel(): ?string
    {
        foreach (array_reverse($this->readings) as $reading) {
            if ($reading->ok()) {
                return $reading->model;
            }
        }

        return null;
    }
}
