<?php

declare(strict_types=1);

namespace App\Demo;

use Illuminate\Redis\Connections\PhpRedisConnection;

/**
 * The daily spending cap for the public demo, in nanodollars.
 *
 * Before a job is queued, its worst-case cost is reserved atomically (a Lua
 * script: check and increment in one step, so parallel uploads cannot both
 * slip under the cap). When the job finishes, the reservation is replaced by
 * the real cost. Every operation goes through a script so the key is always
 * addressed the same way.
 */
final readonly class CostBudget
{
    private const RESERVE = <<<'LUA'
        local current = tonumber(redis.call('GET', KEYS[1]) or '0')
        if current + tonumber(ARGV[1]) > tonumber(ARGV[2]) then
            return 0
        end
        redis.call('INCRBY', KEYS[1], ARGV[1])
        redis.call('EXPIRE', KEYS[1], 172800)
        return 1
        LUA;

    private const ADJUST = <<<'LUA'
        local value = redis.call('INCRBY', KEYS[1], ARGV[1])
        redis.call('EXPIRE', KEYS[1], 172800)
        return value
        LUA;

    private const READ = <<<'LUA'
        return tonumber(redis.call('GET', KEYS[1]) or '0')
        LUA;

    public function __construct(
        private PhpRedisConnection $redis,
        private int $dailyLimitNano,
    ) {}

    public function dayKey(?string $day = null): string
    {
        return 'snap2data:budget:'.($day ?? now('UTC')->format('Y-m-d'));
    }

    /**
     * @return bool false when the reservation would go over today's cap
     */
    public function reserve(int $nano, string $dayKey): bool
    {
        return self::int($this->redis->eval(self::RESERVE, 1, $dayKey, $nano, $this->dailyLimitNano)) === 1;
    }

    /**
     * Replaces a reservation with what the job really cost.
     */
    public function settle(string $dayKey, int $reservedNano, int $actualNano): void
    {
        $this->redis->eval(self::ADJUST, 1, $dayKey, $actualNano - $reservedNano);
    }

    public function spent(?string $dayKey = null): int
    {
        return self::int($this->redis->eval(self::READ, 1, $dayKey ?? $this->dayKey()));
    }

    public function canAfford(int $nano): bool
    {
        return $this->spent() + $nano <= $this->dailyLimitNano;
    }

    private static function int(mixed $value): int
    {
        return is_int($value) || (is_string($value) && is_numeric($value)) ? (int) $value : 0;
    }
}
