<?php

declare(strict_types=1);

namespace App\Eval;

/**
 * Tallies one document while the Comparer walks it.
 */
final class ScoreSheet
{
    private int $fields = 0;

    private int $correct = 0;

    private int $lines = 0;

    private int $linesCorrect = 0;

    /** @var list<array{path: string, expected: ?string, got: ?string, caught: bool}> */
    private array $errors = [];

    /** @var list<string> */
    private array $falseAlarms = [];

    /**
     * @param  bool  $flagged  whether the user was told to look at this field
     */
    public function right(string $path, bool $flagged): void
    {
        $this->fields++;
        $this->correct++;
        if ($flagged) {
            $this->falseAlarms[] = $path;
        }
    }

    public function wrong(string $path, ?string $expected, ?string $got, bool $caught): void
    {
        $this->fields++;
        $this->errors[] = ['path' => $path, 'expected' => $expected, 'got' => $got, 'caught' => $caught];
    }

    public function line(bool $correct): void
    {
        $this->lines++;
        $this->linesCorrect += $correct ? 1 : 0;
    }

    public function toScore(): DocumentScore
    {
        return new DocumentScore($this->fields, $this->correct, $this->lines, $this->linesCorrect, $this->errors, $this->falseAlarms);
    }
}
