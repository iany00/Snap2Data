<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Extraction\Claude\ExtractionClient;
use App\Extraction\Claude\Reading;
use App\Extraction\DocumentType;
use RuntimeException;

/**
 * Returns queued readings per model and records every call.
 */
final class FakeExtractionClient implements ExtractionClient
{
    /** @var array<string, list<Reading>> */
    private array $queue = [];

    /** @var list<array{type: DocumentType, model: string, bytes: int}> */
    public array $calls = [];

    public function push(Reading ...$readings): self
    {
        foreach ($readings as $reading) {
            $this->queue[$reading->model][] = $reading;
        }

        return $this;
    }

    public function read(DocumentType $type, string $jpeg, string $model): Reading
    {
        $this->calls[] = ['type' => $type, 'model' => $model, 'bytes' => strlen($jpeg)];

        return array_shift($this->queue[$model]) ?? throw new RuntimeException("No reading queued for {$model}");
    }

    /**
     * @return list<string>
     */
    public function models(): array
    {
        return array_column($this->calls, 'model');
    }
}
