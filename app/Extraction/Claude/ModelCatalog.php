<?php

declare(strict_types=1);

namespace App\Extraction\Claude;

use InvalidArgumentException;

/**
 * Model ids and prices (built from config/snap2data.php by the service
 * provider). Keys are "haiku", "sonnet", "opus"; costs are integer nanodollars.
 */
final readonly class ModelCatalog
{
    /**
     * @param  array<string, array{id: string, label: string, input_nano_per_token: int, output_nano_per_token: int}>  $models
     */
    public function __construct(
        private array $models,
        private int $maxOutputTokens,
        private int $reserveInputTokens,
    ) {}

    public function id(string $key): string
    {
        return $this->model($key)['id'];
    }

    public function label(string $key): string
    {
        return $this->model($key)['label'];
    }

    public function cost(string $key, int $inputTokens, int $outputTokens): int
    {
        $model = $this->model($key);

        return $inputTokens * $model['input_nano_per_token'] + $outputTokens * $model['output_nano_per_token'];
    }

    /**
     * The most one call can cost: a worst-case image and a reply cut at max_tokens.
     */
    public function maxCost(string $key): int
    {
        return $this->cost($key, $this->reserveInputTokens, $this->maxOutputTokens);
    }

    /**
     * @return array{id: string, label: string, input_nano_per_token: int, output_nano_per_token: int}
     */
    private function model(string $key): array
    {
        return $this->models[$key] ?? throw new InvalidArgumentException("Unknown model key [{$key}]");
    }
}
