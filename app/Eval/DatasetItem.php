<?php

declare(strict_types=1);

namespace App\Eval;

use App\Extraction\DocumentType;

final readonly class DatasetItem
{
    /**
     * @param  array<mixed>  $truth  hand-written ground truth, same shape as a reading
     */
    public function __construct(
        public DocumentType $type,
        public string $split,
        public string $name,
        public string $imagePath,
        public array $truth,
    ) {}

    public function id(): string
    {
        return "{$this->type->value}/{$this->split}/{$this->name}";
    }
}
