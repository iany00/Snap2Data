<?php

declare(strict_types=1);

namespace App\Models;

use App\Extraction\Cascade\Outcome;
use App\Extraction\Claude\Reading;
use Illuminate\Database\Eloquent\Model;

/**
 * Anonymous telemetry for one extraction: cost, latency and the validation
 * verdict counts. Never any document content.
 *
 * @property int $id
 * @property string $source
 * @property string $document_type
 * @property string $strategy
 * @property bool $escalated
 * @property bool $failed
 * @property list<string> $models
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cost_nano
 * @property int $latency_ms
 * @property int $fields_ok
 * @property int $fields_suspect
 * @property int $fields_unreadable
 * @property int $fields_invalid
 */
final class ExtractionRun extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'escalated' => 'boolean',
            'failed' => 'boolean',
            'models' => 'array',
        ];
    }

    public static function record(Outcome $outcome, string $source): self
    {
        $counts = $outcome->report?->counts() ?? ['ok' => 0, 'suspect' => 0, 'unreadable' => 0, 'invalid' => 0];

        return self::query()->create([
            'source' => $source,
            'document_type' => $outcome->type->value,
            'strategy' => $outcome->strategy->value,
            'escalated' => $outcome->escalated(),
            'failed' => $outcome->failed(),
            'models' => array_map(fn (Reading $r): string => $r->model.($r->ok() ? '' : ':'.$r->failure), $outcome->readings),
            'input_tokens' => $outcome->inputTokens(),
            'output_tokens' => $outcome->outputTokens(),
            'cost_nano' => $outcome->costNano(),
            'latency_ms' => $outcome->latencyMs(),
            'fields_ok' => $counts['ok'],
            'fields_suspect' => $counts['suspect'],
            'fields_unreadable' => $counts['unreadable'],
            'fields_invalid' => $counts['invalid'],
        ]);
    }
}
