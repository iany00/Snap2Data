<?php

declare(strict_types=1);

namespace App\Eval;

use App\Extraction\Cascade\Strategy;
use InvalidArgumentException;

/**
 * One configuration to evaluate, written as "cascade", "haiku", "sonnet",
 * "opus", optionally with an image size: "cascade@2576".
 */
final readonly class EvalConfig
{
    public function __construct(
        public Strategy $strategy,
        public int $maxLongEdge,
    ) {}

    public static function parse(string $spec, int $defaultEdge): self
    {
        [$name, $edge] = array_pad(explode('@', trim($spec), 2), 2, null);
        $strategy = Strategy::tryFrom((string) $name)
            ?? throw new InvalidArgumentException("Unknown configuration [{$spec}]. Use cascade, haiku, sonnet or opus, optionally @<pixels>.");

        if ($edge !== null && (! ctype_digit($edge) || (int) $edge < 200 || (int) $edge > 8000)) {
            throw new InvalidArgumentException("Bad image size in [{$spec}].");
        }

        return new self($strategy, $edge === null ? $defaultEdge : (int) $edge);
    }

    public function name(): string
    {
        return "{$this->strategy->value}@{$this->maxLongEdge}";
    }
}
