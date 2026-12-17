<?php

declare(strict_types=1);

namespace App\Demo;

use App\Extraction\DocumentType;
use Illuminate\Redis\Connections\PhpRedisConnection;

/**
 * Status and result of one upload, and its image, in Redis only. Both expire
 * after the TTL; the image is deleted as soon as the job is done with it.
 * Ids are 128 random bits and a job is readable only by the session that
 * created it.
 *
 * @phpstan-type JobRecord array{
 *     id: string, owner: string, type: string, status: string, stage: ?string,
 *     budget_day: string, reserved_nano: int, result: ?array<mixed>, error: ?string
 * }
 */
final readonly class JobStore
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public function __construct(
        private PhpRedisConnection $redis,
        private int $ttlSeconds,
    ) {}

    public static function ownerFor(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    public function create(string $owner, DocumentType $type, string $jpeg, string $budgetDay, int $reservedNano): string
    {
        $id = bin2hex(random_bytes(16));

        $this->redis->setex($this->imageKey($id), $this->ttlSeconds, $jpeg);
        $this->write($id, [
            'id' => $id,
            'owner' => $owner,
            'type' => $type->value,
            'status' => self::QUEUED,
            'stage' => null,
            'budget_day' => $budgetDay,
            'reserved_nano' => $reservedNano,
            'result' => null,
            'error' => null,
        ]);

        return $id;
    }

    /**
     * @return JobRecord|null
     */
    public function find(string $id): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $id) !== 1) {
            return null;
        }

        $raw = $this->redis->get($this->jobKey($id));
        $record = is_string($raw) ? json_decode($raw, true) : null;

        /** @var JobRecord|null */
        return is_array($record) ? $record : null;
    }

    /**
     * @return JobRecord|null
     */
    public function findFor(string $id, string $owner): ?array
    {
        $record = $this->find($id);

        return $record !== null && hash_equals($record['owner'], $owner) ? $record : null;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function update(string $id, array $changes): void
    {
        $record = $this->find($id);
        if ($record !== null) {
            $this->write($id, [...$record, ...$changes]);
        }
    }

    public function image(string $id): ?string
    {
        $bytes = $this->redis->get($this->imageKey($id));

        return is_string($bytes) ? $bytes : null;
    }

    public function forgetImage(string $id): void
    {
        $this->redis->del($this->imageKey($id));
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function write(string $id, array $record): void
    {
        $this->redis->setex($this->jobKey($id), $this->ttlSeconds, json_encode($record, JSON_THROW_ON_ERROR));
    }

    private function jobKey(string $id): string
    {
        return "snap2data:job:{$id}";
    }

    private function imageKey(string $id): string
    {
        return "snap2data:image:{$id}";
    }
}
