<?php

declare(strict_types=1);

namespace App\Eval;

use App\Demo\ImageIntake;
use App\Demo\RejectedImage;
use App\Extraction\Cascade\Cascade;
use App\Models\ExtractionRun;
use Closure;
use RuntimeException;

final readonly class EvalRunner
{
    public function __construct(private Cascade $cascade, private ImageIntake $intake) {}

    /**
     * @param  list<DatasetItem>  $items
     * @param  (Closure(DatasetItem, int): void)|null  $progress
     */
    public function run(EvalConfig $config, array $items, ?Closure $progress = null): RunMetrics
    {
        $intake = $this->intake->withMaxLongEdge($config->maxLongEdge);
        $metrics = new RunMetrics;

        foreach ($items as $n => $item) {
            $progress?->__invoke($item, $n);

            try {
                $jpeg = $intake->prepare((string) file_get_contents($item->imagePath));
            } catch (RejectedImage $e) {
                throw new RuntimeException("{$item->id()}: {$e->getMessage()}", previous: $e);
            }

            $outcome = $this->cascade->run($item->type, $jpeg, $config->strategy);
            $score = Comparer::compare($item->type, $item->truth, $outcome->document, $outcome->report);
            $metrics->add($item->id(), $outcome, $score);

            ExtractionRun::record($outcome, 'eval');
        }

        return $metrics;
    }
}
