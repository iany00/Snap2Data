<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Demo\CostBudget;
use App\Demo\JobStore;
use App\Demo\OutcomePresenter;
use App\Extraction\Cascade\Cascade;
use App\Extraction\DocumentType;
use App\Models\ExtractionRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class ExtractDocument implements ShouldQueue
{
    use Queueable;

    /** API retries happen in ClaudeExtractionClient; a second attempt here would pay twice. */
    public int $tries = 1;

    /**
     * Two readings of at most ~95 s each (retries only in the first 30 s,
     * then one 60 s attempt), with room to spare. Keep below the queue's
     * retry_after (330 s), and the UI's polling limit (240 s) above 2 × 95 s.
     */
    public int $timeout = 300;

    public function __construct(public readonly string $jobId)
    {
        $this->onQueue(config()->string('snap2data.queue'));
    }

    public function handle(JobStore $store, Cascade $cascade, CostBudget $budget, OutcomePresenter $presenter): void
    {
        $job = $store->find($this->jobId);
        if ($job === null) {
            // Expired before a worker got to it. Its reservation stays counted
            // until the day ends: the budget errs on the side of spending less.
            return;
        }

        $image = $store->image($this->jobId);
        if ($image === null) {
            $budget->settle($job['budget_day'], $job['reserved_nano'], 0);
            $store->update($this->jobId, ['status' => JobStore::FAILED, 'error' => 'expired']);

            return;
        }

        $outcome = $cascade->run(
            DocumentType::from($job['type']),
            $image,
            onStage: fn (string $stage) => $store->update($this->jobId, ['status' => JobStore::RUNNING, 'stage' => $stage]),
        );

        $budget->settle($job['budget_day'], $job['reserved_nano'], $outcome->costNano());

        // The result first: it is paid for, and the user is waiting for it.
        $store->update($this->jobId, [
            'status' => $outcome->failed() ? JobStore::FAILED : JobStore::DONE,
            'stage' => null,
            'result' => $presenter->present($outcome),
            'error' => $outcome->failed() ? 'models_failed' : null,
        ]);
        $store->forgetImage($this->jobId);

        try {
            ExtractionRun::record($outcome, 'upload');
        } catch (Throwable $e) {
            report($e); // telemetry must never cost the user their result
        }
    }

    /**
     * Something outside the API calls broke. The real cost is unknown, so the
     * reservation stays as it is: the budget errs on the side of spending less.
     */
    public function failed(?Throwable $exception): void
    {
        $store = app(JobStore::class);
        $store->update($this->jobId, ['status' => JobStore::FAILED, 'stage' => null, 'error' => 'internal']);
        $store->forgetImage($this->jobId);
    }
}
