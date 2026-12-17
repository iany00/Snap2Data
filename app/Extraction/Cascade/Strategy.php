<?php

declare(strict_types=1);

namespace App\Extraction\Cascade;

use App\Extraction\Claude\ModelCatalog;

/**
 * How a document is read. The app uses Cascade; the eval compares all of them.
 */
enum Strategy: string
{
    case Cascade = 'cascade';
    case Haiku = 'haiku';
    case Sonnet = 'sonnet';
    case Opus = 'opus';

    /**
     * Model keys that may be called, in order: used to reserve budget.
     *
     * @return list<string>
     */
    public function models(): array
    {
        return match ($this) {
            self::Cascade => ['haiku', 'sonnet'],
            self::Haiku => ['haiku'],
            self::Sonnet => ['sonnet'],
            self::Opus => ['opus'],
        };
    }

    /**
     * The most one document can cost: every model it may call, each at its worst case.
     */
    public function worstCaseCost(ModelCatalog $models): int
    {
        return array_sum(array_map($models->maxCost(...), $this->models()));
    }
}
