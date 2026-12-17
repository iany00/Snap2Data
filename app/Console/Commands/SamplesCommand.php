<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\ImageIntake;
use App\Demo\OutcomePresenter;
use App\Demo\Samples;
use App\Extraction\Cascade\Cascade;
use App\Extraction\Cascade\Strategy;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\Claude\Prompts;
use App\Extraction\DocumentType;
use App\Extraction\Support\Nanodollars;
use App\Models\ExtractionRun;
use Illuminate\Console\Command;

/**
 * Precomputes the results shown for the sample images, so they appear
 * instantly, cost nothing and keep working when the daily budget is spent.
 * The results stay frozen until this runs again.
 */
final class SamplesCommand extends Command
{
    protected $signature = 'snap2data:samples {--force : Do not ask before spending money}';

    protected $description = 'Run the sample images through the cascade and store their results';

    public function handle(Cascade $cascade, ModelCatalog $models, ImageIntake $intake, Prompts $prompts): int
    {
        $samples = Samples::manifest();
        if ($samples === []) {
            $this->error('resources/samples/samples.json lists no samples.');

            return self::FAILURE;
        }

        $worstCase = count($samples) * Strategy::Cascade->worstCaseCost($models);
        $this->info(sprintf('%d samples. Worst case cost: $%s.', count($samples), Nanodollars::toUsd($worstCase)));
        if (! $this->option('force') && ! $this->confirm('Call the Claude API?', true)) {
            return self::SUCCESS;
        }

        // Without debug output: these files are public.
        $presenter = new OutcomePresenter($models, $prompts, debug: false);
        @mkdir(public_path('samples'), 0775, true);
        @mkdir(resource_path('samples/results'), 0775, true);

        foreach ($samples as $sample) {
            $source = base_path($sample['source']);
            if (! is_file($source)) {
                $this->warn("Skipping {$sample['slug']}: {$sample['source']} not found");

                continue;
            }

            $jpeg = $intake->prepare((string) file_get_contents($source));
            file_put_contents(Samples::imagePath($sample['slug']), $jpeg);

            $outcome = $cascade->run(DocumentType::from($sample['type']), $jpeg);
            ExtractionRun::record($outcome, 'sample');
            file_put_contents(
                Samples::resultPath($sample['slug']),
                json_encode($presenter->present($outcome), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n",
            );

            $this->line(sprintf(
                '%s: %s, %s, $%s',
                $sample['slug'],
                $outcome->failed() ? 'FAILED' : 'read',
                $outcome->escalated() ? 'escalated' : 'not escalated',
                Nanodollars::toUsd($outcome->costNano()),
            ));
        }

        return self::SUCCESS;
    }
}
