<?php
declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

final class WorkClock
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELED = 'canceled';

    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly ?int $workplaceId,
        public readonly string $startedAt,
        public readonly string $status
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $workplaceId = $row['workplace_id'] ?? null;

        return new self((int)$row['id'], (int)$row['user_id'], $workplaceId === null ? null : (int)$workplaceId, (string)$row['started_at'], (string)$row['status']);
    }

    public function elapsedMinutes(DateTimeImmutable $now): int
    {
        return max(0, intdiv($now->getTimestamp() - (new DateTimeImmutable($this->startedAt))->getTimestamp(), 60));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'user_id' => $this->userId, 'workplace_id' => $this->workplaceId, 'started_at' => $this->startedAt, 'status' => $this->status];
    }
}
