<?php

declare(strict_types=1);

namespace App\Demo;

use RuntimeException;

final class RejectedImage extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
