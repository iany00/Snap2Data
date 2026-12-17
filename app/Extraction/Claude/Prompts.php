<?php

declare(strict_types=1);

namespace App\Extraction\Claude;

use App\Extraction\DocumentType;
use RuntimeException;

/**
 * The prompts, one Markdown file per document type ("receipt.md").
 */
final readonly class Prompts
{
    public function __construct(private string $directory) {}

    public function system(DocumentType $type): string
    {
        $path = "{$this->directory}/{$type->value}.md";
        $text = is_file($path) ? file_get_contents($path) : false;

        if ($text === false) {
            throw new RuntimeException("Missing prompt file {$path}");
        }

        return trim($text);
    }

    public function user(DocumentType $type): string
    {
        return match ($type) {
            DocumentType::Receipt => 'Read this receipt.',
            DocumentType::Timesheet => 'Read this handwritten timesheet.',
        };
    }
}
