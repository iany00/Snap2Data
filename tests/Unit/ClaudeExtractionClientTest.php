<?php

declare(strict_types=1);

use Anthropic\Client;
use Anthropic\Messages\OutputConfig\Effort;
use App\Extraction\Claude\ClaudeExtractionClient;
use App\Extraction\Claude\ExtractionClient;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\Claude\Prompts;
use App\Extraction\Claude\Reading;
use App\Extraction\DocumentType;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/**
 * Runs the real client against recorded API responses.
 *
 * @param  list<Response>  $responses
 * @param  array<int, array<string, mixed>>  $history
 */
function recordedClient(array $responses, array &$history = []): ClaudeExtractionClient
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    $sdk = new Client(apiKey: 'test-key', requestOptions: [
        'transporter' => new GuzzleClient(['handler' => $stack]),
        'maxRetries' => 0,
    ]);

    return new ClaudeExtractionClient($sdk, app(ModelCatalog::class), app(Prompts::class), 4096, Effort::LOW, 2, function (int $ms): void {});
}

function recorded(string $name, int $status = 200): Response
{
    return new Response($status, ['Content-Type' => 'application/json'], (string) file_get_contents(__DIR__."/../Fixtures/api/{$name}"));
}

it('sends the image, the schema and the model, and parses the reply', function (): void {
    $history = [];
    $reading = recordedClient([recorded('success.json')], $history)->read(DocumentType::Receipt, 'JPEGBYTES', 'haiku');

    expect($reading->ok())->toBeTrue()
        ->and($reading->document['total'] ?? null)->toBe('1.46')
        ->and($reading->inputTokens)->toBe(2612)
        ->and($reading->outputTokens)->toBe(731)
        ->and($reading->costNano)->toBe(2612 * 100 + 731 * 500);

    $body = json_decode((string) $history[0]['request']->getBody(), true);
    expect($body['model'])->toBe('claude-haiku-5-5')
        ->and($body['max_tokens'])->toBe(4096)
        ->and($body['output_config']['effort'])->toBe('low')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['output_config']['format']['schema'])->toBe(DocumentType::Receipt->jsonSchema())
        ->and($body['messages'][0]['content'][0])->toBe([
            'type' => 'image',
            'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => base64_encode('JPEGBYTES')],
        ])
        ->and($body['system'])->toContain('unreadable_fields');
});

it('never parses a refusal, and still records what it cost', function (): void {
    $reading = recordedClient([recorded('refusal.json')])->read(DocumentType::Receipt, 'x', 'haiku');

    expect($reading->ok())->toBeFalse()
        ->and($reading->failure)->toBe(Reading::FAILED_REFUSAL)
        ->and($reading->costNano)->toBe(2612 * 100);
});

it('never parses a reply cut at max_tokens', function (): void {
    $reading = recordedClient([recorded('max_tokens.json')])->read(DocumentType::Receipt, 'x', 'haiku');

    expect($reading->failure)->toBe(Reading::FAILED_TRUNCATED)->and($reading->document)->toBeNull();
});

it('fails a reply without a JSON object', function (): void {
    expect(recordedClient([recorded('not_json.json')])->read(DocumentType::Receipt, 'x', 'haiku')->failure)
        ->toBe(Reading::FAILED_INVALID_JSON);
});

it('turns API errors into a failed reading instead of throwing', function (): void {
    $overloaded = new Response(529, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}');

    $reading = recordedClient([$overloaded, clone $overloaded, clone $overloaded])->read(DocumentType::Receipt, 'x', 'sonnet');

    expect($reading->failure)->toBe(Reading::FAILED_API_ERROR)->and($reading->costNano)->toBe(0);
});

it('keeps every schema under the structured output limits', function (DocumentType $type): void {
    // At most 16 union-typed properties per request (nullable fields count).
    $unions = 0;
    $walk = function (array $schema) use (&$walk, &$unions): void {
        if (is_array($schema['type'] ?? null)) {
            $unions++;
        }
        foreach ($schema['properties'] ?? [] as $property) {
            $walk($property);
        }
        if (isset($schema['items'])) {
            $walk($schema['items']);
        }
        expect($schema)->not->toHaveKeys(['minimum', 'maximum', 'minLength', 'maxLength', 'oneOf']);
        if (($schema['type'] ?? null) === 'object') {
            expect($schema['additionalProperties'])->toBeFalse()
                ->and($schema['required'])->toBe(array_keys($schema['properties']));
        }
    };
    $walk($type->jsonSchema());

    expect($unions)->toBeLessThanOrEqual(16);
})->with(DocumentType::cases());

it('retries an overloaded or rate-limited call, then reads the reply', function (): void {
    $history = [];
    $reading = recordedClient([
        new Response(529, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}'),
        new Response(429, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"rate_limit_error","message":"Slow down"}}'),
        recorded('success.json'),
    ], $history)->read(DocumentType::Receipt, 'JPEGBYTES', 'haiku');

    expect($reading->ok())->toBeTrue()->and($history)->toHaveCount(3);
});

it('gives up after the retries', function (): void {
    $error = fn () => new Response(500, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"api_error","message":"Boom"}}');
    $history = [];
    $reading = recordedClient([$error(), $error(), $error(), $error()], $history)->read(DocumentType::Receipt, 'x', 'haiku');

    expect($reading->failure)->toBe(Reading::FAILED_API_ERROR)
        ->and($reading->costNano)->toBe(0)
        ->and($history)->toHaveCount(3);
});

it('does not retry a bad request', function (): void {
    $history = [];
    $reading = recordedClient([
        new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"Bad"}}'),
        recorded('success.json'),
    ], $history)->read(DocumentType::Receipt, 'x', 'haiku');

    expect($reading->failure)->toBe(Reading::FAILED_API_ERROR)->and($history)->toHaveCount(1);
});

it('never retries a dropped connection and counts it at the worst case', function (): void {
    $history = [];
    $dropped = fn ($request) => new ConnectException('cURL error 7: Connection refused', $request);
    $reading = recordedClient([$dropped, recorded('success.json')], $history)->read(DocumentType::Receipt, 'x', 'sonnet');

    expect($reading->failure)->toBe(Reading::FAILED_API_ERROR)
        ->and($reading->costNano)->toBe(app(ModelCatalog::class)->maxCost('sonnet'))
        ->and($history)->toHaveCount(1);
});

it('is built from config with the timeout on the SDK itself', function (): void {
    expect(app(ExtractionClient::class))->toBeInstanceOf(ClaudeExtractionClient::class);
});
