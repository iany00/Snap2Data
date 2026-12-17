<?php

declare(strict_types=1);

namespace App\Demo;

use App\Extraction\Cascade\Outcome;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\Claude\Prompts;
use App\Extraction\Claude\Reading;
use App\Extraction\Support\Nanodollars;

/**
 * The JSON the result screen renders. Also the format of the precomputed
 * results for the sample images.
 */
final readonly class OutcomePresenter
{
    public function __construct(
        private ModelCatalog $models,
        private Prompts $prompts,
        private bool $debug = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(Outcome $outcome): array
    {
        $shownModel = $outcome->shownModel();

        $result = [
            'type' => $outcome->type->value,
            'failed' => $outcome->failed(),
            'document' => $outcome->document ?? $outcome->type->shape()->blank(),
            'fields' => $outcome->report?->toArray() ?? [],
            'disagreements' => $outcome->disagreements,
            'meta' => [
                'model' => $shownModel === null ? null : $this->models->label($shownModel),
                'escalated' => $outcome->escalated(),
                'escalation_reasons' => $outcome->escalationReasons,
                'input_tokens' => $outcome->inputTokens(),
                'output_tokens' => $outcome->outputTokens(),
                'cost_usd' => Nanodollars::toUsd($outcome->costNano()),
                'latency_ms' => $outcome->latencyMs(),
                'readings' => array_map(fn (Reading $r): array => [
                    ...$r->meta(),
                    'model' => $this->models->label($r->model),
                    'cost_usd' => Nanodollars::toUsd($r->costNano),
                ], $outcome->readings),
            ],
        ];

        if ($this->debug) {
            $result['debug'] = [
                'system_prompt' => $this->prompts->system($outcome->type),
                'readings' => array_map(fn (Reading $r): array => [
                    'model' => $this->models->id($r->model),
                    'document' => $r->document,
                    'failure_detail' => $r->failureDetail,
                ], $outcome->readings),
            ];
        }

        return $result;
    }
}
