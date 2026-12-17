<?php

declare(strict_types=1);

namespace App\Extraction\Claude;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Messages\OutputConfig\Effort;
use Anthropic\Messages\TextBlock;
use App\Extraction\DocumentType;
use Closure;

/**
 * One call to the Messages API with structured outputs. The response is
 * trusted only when the model finished normally: a refusal or a reply cut
 * at max_tokens may not match the schema, so it is never parsed.
 *
 * Retries are done here, not by the SDK (its maxRetries must be 0): only for
 * 429, 529 and other 5xx, which are not billed, and only while the first
 * attempts were quick, so one reading stays under ~95 s. A timeout or a
 * dropped connection is never retried and is counted at the model's worst
 * case: the request may have been processed and billed.
 */
final readonly class ClaudeExtractionClient implements ExtractionClient
{
    /** No retry once this much time has gone by in one reading. */
    public const RETRY_WINDOW_MS = 30_000;

    /** @var Closure(int): void */
    private Closure $sleep;

    /**
     * @param  (Closure(int): void)|null  $sleep  milliseconds; replaced in tests
     */
    public function __construct(
        private Client $client,
        private ModelCatalog $models,
        private Prompts $prompts,
        private int $maxTokens,
        private Effort $effort,
        private int $maxRetries = 2,
        ?Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    public function read(DocumentType $type, string $jpeg, string $model): Reading
    {
        $started = hrtime(true);
        $elapsed = fn (): int => (int) ((hrtime(true) - $started) / 1_000_000);
        $failed = fn (string $failure, string $detail, int $in = 0, int $out = 0): Reading => new Reading(
            $model, null, $failure, $detail, $in, $out, $this->models->cost($model, $in, $out), $elapsed(),
        );

        for ($attempt = 0; ; $attempt++) {
            try {
                $message = $this->client->messages->create(
                    maxTokens: $this->maxTokens,
                    model: $this->models->id($model),
                    system: $this->prompts->system($type),
                    messages: [[
                        'role' => 'user',
                        'content' => [
                            [
                                'type' => 'image',
                                'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($jpeg)],
                            ],
                            ['type' => 'text', 'text' => $this->prompts->user($type)],
                        ],
                    ]],
                    outputConfig: [
                        'effort' => $this->effort,
                        'format' => ['type' => 'json_schema', 'schema' => $type->jsonSchema()],
                    ],
                );

                break;
            } catch (APITimeoutException $e) {
                return $this->unknownOutcome($model, Reading::FAILED_TIMEOUT, $e->getMessage(), $elapsed());
            } catch (APIStatusException $e) {
                $status = $e->status ?? 0;
                if (($status === 429 || $status >= 500) && $attempt < $this->maxRetries && $elapsed() < self::RETRY_WINDOW_MS) {
                    ($this->sleep)(1000 * 2 ** $attempt);

                    continue;
                }

                return $failed(Reading::FAILED_API_ERROR, 'HTTP '.$status.': '.$e->getMessage());
            } catch (APIConnectionException $e) {
                return $this->unknownOutcome($model, Reading::FAILED_API_ERROR, 'Connection: '.$e->getMessage(), $elapsed());
            } catch (AnthropicException $e) {
                return $failed(Reading::FAILED_API_ERROR, $e->getMessage());
            }
        }

        $in = $message->usage->inputTokens;
        $out = $message->usage->outputTokens;

        if ($message->stopReason === 'refusal') {
            return $failed(Reading::FAILED_REFUSAL, $message->stopDetails->category ?? 'refused', $in, $out);
        }
        if ($message->stopReason === 'max_tokens') {
            return $failed(Reading::FAILED_TRUNCATED, 'Reply cut at max_tokens', $in, $out);
        }

        $text = null;
        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text = $block->text;
                break;
            }
        }

        $document = $text === null ? null : json_decode($text, true);
        if (! is_array($document)) {
            return $failed(Reading::FAILED_INVALID_JSON, 'No JSON object in the reply', $in, $out);
        }

        return new Reading($model, $document, null, null, $in, $out, $this->models->cost($model, $in, $out), $elapsed());
    }

    /**
     * The request may have reached the API and been billed: count the worst case.
     */
    private function unknownOutcome(string $model, string $failure, string $detail, int $latencyMs): Reading
    {
        return new Reading($model, null, $failure, $detail.' (cost counted at the worst case)', 0, 0, $this->models->maxCost($model), $latencyMs);
    }
}
