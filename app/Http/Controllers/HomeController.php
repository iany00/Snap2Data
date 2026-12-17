<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Demo\CostBudget;
use App\Demo\Samples;
use App\Extraction\Cascade\Strategy;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\DocumentType;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController
{
    public function __invoke(CostBudget $budget, ModelCatalog $models): Response
    {
        [$first, $second] = Strategy::Cascade->models();

        return Inertia::render('Home', [
            'samples' => Samples::available(),
            'types' => array_map(fn (DocumentType $t): array => ['value' => $t->value, 'label' => $t->label()], DocumentType::cases()),
            'uploadsAvailable' => $budget->canAfford(Strategy::Cascade->worstCaseCost($models)),
            'maxUploadMb' => intdiv(config()->integer('snap2data.image.max_bytes'), 1024 * 1024),
            'models' => ['first' => $models->label($first), 'second' => $models->label($second)],
        ]);
    }
}
