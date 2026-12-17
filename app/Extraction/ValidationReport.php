<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * The verdict for every field of one reading, keyed by field path
 * ("total", "lines.2.unit_price").
 */
final class ValidationReport
{
    /** @var array<string, FieldCheck> */
    private array $fields = [];

    public function mark(string $path, FieldStatus $status, ?string $reason = null): void
    {
        $this->fields[$path] = ($this->fields[$path] ?? new FieldCheck)->with($status, $reason);
    }

    public function get(string $path): FieldCheck
    {
        return $this->fields[$path] ?? new FieldCheck;
    }

    public function status(string $path): FieldStatus
    {
        return $this->get($path)->status;
    }

    /**
     * @return array<string, FieldCheck>
     */
    public function all(): array
    {
        return $this->fields;
    }

    /**
     * @return list<string>
     */
    public function pathsWith(FieldStatus $status): array
    {
        $paths = [];
        foreach ($this->fields as $path => $check) {
            if ($check->status === $status) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * @return array{ok: int, suspect: int, unreadable: int, invalid: int}
     */
    public function counts(): array
    {
        $counts = ['ok' => 0, 'suspect' => 0, 'unreadable' => 0, 'invalid' => 0];
        foreach ($this->fields as $check) {
            $counts[$check->status->value]++;
        }

        return $counts;
    }

    /**
     * @return array<string, array{status: string, reasons: list<string>}>
     */
    public function toArray(): array
    {
        return array_map(fn (FieldCheck $check): array => $check->toArray(), $this->fields);
    }
}
