<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * Per-field verdict. Ordered by severity: a field keeps the worst status any
 * rule gave it, and collects every reason.
 */
enum FieldStatus: string
{
    case Ok = 'ok';
    case Suspect = 'suspect';
    case Unreadable = 'unreadable';
    case Invalid = 'invalid';

    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Suspect => 1,
            self::Unreadable => 2,
            self::Invalid => 3,
        };
    }

    public function worst(self $other): self
    {
        return $other->severity() > $this->severity() ? $other : $this;
    }
}
