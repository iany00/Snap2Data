<?php

declare(strict_types=1);

namespace App\Extraction\Claude;

use App\Extraction\DocumentType;

interface ExtractionClient
{
    /**
     * Reads one JPEG with one model. Never throws for API failures: they come
     * back as a failed Reading, so the cascade can decide what to do.
     *
     * @param  string  $model  a ModelCatalog key: haiku, sonnet, opus
     */
    public function read(DocumentType $type, string $jpeg, string $model): Reading;
}
