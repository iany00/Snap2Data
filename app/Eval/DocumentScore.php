<?php

declare(strict_types=1);

namespace App\Eval;

/**
 * How one reading compares with the ground truth.
 */
final readonly class DocumentScore
{
    /**
     * @param  list<array{path: string, expected: ?string, got: ?string, caught: bool}>  $errors
     * @param  list<string>  $falseAlarms  correct fields that were still flagged
     */
    public function __construct(
        public int $fields,
        public int $fieldsCorrect,
        public int $lines,
        public int $linesCorrect,
        public array $errors,
        public array $falseAlarms,
    ) {}

    public function correct(): bool
    {
        return $this->errors === [];
    }

    public function caught(): int
    {
        return count(array_filter($this->errors, fn (array $e): bool => $e['caught']));
    }

    public function missed(): int
    {
        return count($this->errors) - $this->caught();
    }
}
