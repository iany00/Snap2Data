<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Eval\Dataset;
use App\Eval\DatasetItem;
use App\Eval\EvalConfig;
use App\Eval\EvalRunner;
use App\Eval\MarkdownReport;
use App\Eval\RunMetrics;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\DocumentType;
use App\Extraction\Support\Nanodollars;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class EvalCommand extends Command
{
    protected $signature = 'snap2data:eval
        {--config=cascade : Comma-separated: cascade, haiku, sonnet, opus; optionally @<pixels>, e.g. cascade@2576}
        {--runs=3 : Passes per configuration; the models are not deterministic}
        {--split=frozen : dev (for tuning prompts) or frozen (for reporting)}
        {--type= : Only receipt or timesheet}
        {--output= : Markdown file to write (default docs/eval-results.md for the frozen split)}
        {--force : Do not ask before spending money}';

    protected $description = 'Run the labelled image set through the models and report accuracy, caught/missed misreads, cost and latency';

    public function handle(EvalRunner $runner, ModelCatalog $models): int
    {
        $defaultEdge = config()->integer('snap2data.image.max_long_edge');

        try {
            $configs = array_map(
                fn (string $spec): EvalConfig => EvalConfig::parse($spec, $defaultEdge),
                array_filter(explode(',', (string) $this->option('config'))),
            );
            $type = $this->option('type') ? DocumentType::from((string) $this->option('type')) : null;
            $split = (string) $this->option('split');
            $items = Dataset::load(base_path('eval/dataset'), $split, $type);
        } catch (InvalidArgumentException|\RuntimeException|\ValueError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $runs = max(1, (int) $this->option('runs'));

        if ($items === []) {
            $this->error("No labelled images in eval/dataset/*/{$split}. See eval/README.md.");

            return self::FAILURE;
        }

        $worstCase = 0;
        foreach ($configs as $config) {
            $perDocument = $config->strategy->worstCaseCost($models);
            $worstCase += $perDocument * count($items) * $runs;
        }
        $this->info(sprintf(
            '%d documents × %d runs × %d configuration(s). Worst case cost: $%s.',
            count($items), $runs, count($configs), Nanodollars::toUsd($worstCase),
        ));
        if (! $this->option('force') && ! $this->confirm('Call the Claude API?', true)) {
            return self::SUCCESS;
        }

        /** @var array<string, list<RunMetrics>> $results */
        $results = [];
        foreach ($configs as $config) {
            for ($run = 1; $run <= $runs; $run++) {
                $this->line("<comment>{$config->name()}</comment> run {$run}/{$runs}");
                $results[$config->name()][] = $runner->run(
                    $config,
                    $items,
                    fn (DatasetItem $item, int $n) => $this->line(sprintf('  [%d/%d] %s', $n + 1, count($items), $item->id())),
                );
            }
        }

        $date = now()->format('Y-m-d');
        $markdown = MarkdownReport::render($results, $split, $date);
        $this->newLine();
        $this->line($markdown);

        $output = $this->option('output') ?: ($split === 'frozen' ? base_path('docs/eval-results.md') : null);
        if (is_string($output)) {
            file_put_contents($output, "# Snap2Data eval results\n\n".$markdown);
            $this->info("Wrote {$output}");
        }

        $raw = base_path('eval/results/'.now()->format('Ymd-His')."-{$split}.json");
        @mkdir(dirname($raw), 0775, true);
        file_put_contents($raw, json_encode(array_map(
            fn (array $runs): array => array_map(fn (RunMetrics $m): array => [...$m->toArray(), 'errors' => $m->errors], $runs),
            $results,
        ), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->info("Raw results: {$raw}");

        return self::SUCCESS;
    }
}
