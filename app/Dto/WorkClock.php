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
        public readonly string $startedAt,
        public readonly string $status
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self((int)$row['id'], (int)$row['user_id'], (string)$row['started_at'], (string)$row['status']);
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
        return ['id' => $this->id, 'user_id' => $this->userId, 'started_at' => $this->startedAt, 'status' => $this->status];
    }
}
