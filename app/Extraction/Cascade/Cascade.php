<?php

declare(strict_types=1);

namespace App\Extraction\Cascade;

use App\Extraction\Claude\ExtractionClient;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\Claude\Reading;
use App\Extraction\DocumentType;
use App\Extraction\Validation\Tolerances;
use Closure;

/**
 * Haiku reads; the validator checks; on fixed rules Sonnet reads the same
 * image independently (it never sees Haiku's answer). Sonnet's reading is
 * shown, and every field the two disagree on is marked suspect with both
 * values: two independent readings that differ cannot both be right.
 *
 * A Haiku reading with no problems is not escalated. The eval measures how
 * many misreads slip through that way.
 */
final readonly class Cascade
{
    public function __construct(
        private ExtractionClient $client,
        private ModelCatalog $models,
        private Tolerances $tolerances = new Tolerances,
    ) {}

    /**
     * @param  (Closure(string): void)|null  $onStage  receives "reading:haiku", "verifying:sonnet", …
     */
    public function run(DocumentType $type, string $jpeg, Strategy $strategy = Strategy::Cascade, ?Closure $onStage = null): Outcome
    {
        $onStage ??= static function (string $stage): void {};

        if ($strategy !== Strategy::Cascade) {
            $model = $strategy->models()[0];
            $onStage("reading:{$model}");
            $reading = $this->client->read($type, $jpeg, $model);

            return $this->single($type, $strategy, $reading, []);
        }

        // The models come from the strategy, which the budget reservation uses too.
        [$firstModel, $secondModel] = Strategy::Cascade->models();

        $onStage("reading:{$firstModel}");
        $first = $this->client->read($type, $jpeg, $firstModel);

        $validator = $type->validator($this->tolerances);
        $firstReport = $first->ok() ? $validator->validate((array) $first->document) : null;

        $reasons = $firstReport === null
            ? ['The first reading failed: '.$first->failure]
            : EscalationPolicy::reasons($firstReport, $type->shape());

        if ($reasons === []) {
            return new Outcome($type, $strategy, $first->document, $firstReport, [$first], [], []);
        }

        $onStage("verifying:{$secondModel}");
        $second = $this->client->read($type, $jpeg, $secondModel);

        if (! $second->ok()) {
            // Fall back to the first reading if there is one; its problems stay marked.
            return new Outcome($type, $strategy, $first->document, $firstReport, [$first, $second], $reasons, []);
        }

        $document = (array) $second->document;
        $report = $validator->validate($document);
        $disagreements = [];

        if ($first->ok()) {
            $disagreements = Disagreement::mark(
                $type,
                (array) $first->document,
                $document,
                $report,
                $this->models->label($firstModel),
                $this->models->label($secondModel),
            );
        }

        return new Outcome($type, $strategy, $document, $report, [$first, $second], $reasons, $disagreements);
    }

    /**
     * @param  list<string>  $reasons
     */
    private function single(DocumentType $type, Strategy $strategy, Reading $reading, array $reasons): Outcome
    {
        $report = $reading->ok() ? $type->validator($this->tolerances)->validate((array) $reading->document) : null;

        return new Outcome($type, $strategy, $reading->document, $report, [$reading], $reasons, []);
    }
}
