<?php

declare(strict_types=1);

namespace App\Extraction\Claude;

/**
 * One model's reading of one image: the document it returned, or why it
 * failed, and what it cost.
 */
final readonly class Reading
{
    public const FAILED_REFUSAL = 'refusal';

    public const FAILED_TRUNCATED = 'max_tokens';

    public const FAILED_INVALID_JSON = 'invalid_json';

    public const FAILED_TIMEOUT = 'timeout';

    public const FAILED_API_ERROR = 'api_error';

    /**
     * @param  array<mixed>|null  $document
     */
    public function __construct(
        public string $model,
        public ?array $document,
        public ?string $failure,
        public ?string $failureDetail,
        public int $inputTokens,
        public int $outputTokens,
        public int $costNano,
        public int $latencyMs,
    ) {}

    public function ok(): bool
    {
        return $this->failure === null && $this->document !== null;
    }

    /**
     * What a reading cost and how it ended, without its content.
     *
     * @return array{model: string, ok: bool, failure: ?string, input_tokens: int, output_tokens: int, latency_ms: int}
     */
    public function meta(): array
    {
        return [
            'model' => $this->model,
            'ok' => $this->ok(),
            'failure' => $this->failure,
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
            'latency_ms' => $this->latencyMs,
        ];
    }
}
