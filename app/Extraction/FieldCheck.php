<?php

declare(strict_types=1);

namespace App\Extraction;

final readonly class FieldCheck
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public FieldStatus $status = FieldStatus::Ok,
        public array $reasons = [],
    ) {}

    public function with(FieldStatus $status, ?string $reason): self
    {
        $reasons = $this->reasons;
        if ($reason !== null && ! in_array($reason, $reasons, true)) {
            $reasons[] = $reason;
        }

        return new self($this->status->worst($status), $reasons);
    }

    /**
     * @return array{status: string, reasons: list<string>}
     */
    public function toArray(): array
    {
        return ['status' => $this->status->value, 'reasons' => $this->reasons];
    }
}
