<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\WorkClock;
use PDO;

final class WorkClockRepository
{
    private const COLUMNS = 'id, user_id, workplace_id, started_at, status';
    private const RUNNING_FLAG = 1;

    public function findRunning(int $userId): ?WorkClock
    {
        $row = Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM work_clocks WHERE user_id = :user_id AND status = :status LIMIT 1',
            ['user_id' => $userId, 'status' => WorkClock::STATUS_RUNNING]
        );

        return $row === null ? null : WorkClock::fromRow($row);
    }

    public function findRunningForUpdate(PDO $pdo, int $userId): ?WorkClock
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM work_clocks WHERE user_id = :user_id AND status = :status LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['user_id' => $userId, 'status' => WorkClock::STATUS_RUNNING]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? WorkClock::fromRow($row) : null;
    }

    public function insertRunning(PDO $pdo, int $userId, int $workplaceId, string $startedAt): WorkClock
    {
        $statement = $pdo->prepare(
            'INSERT INTO work_clocks (user_id, workplace_id, started_at, status, running_flag) VALUES (:user_id, :workplace_id, :started_at, :status, :running_flag)'
        );
        $statement->execute([
            'user_id' => $userId,
            'workplace_id' => $workplaceId,
            'started_at' => $startedAt,
            'status' => WorkClock::STATUS_RUNNING,
            'running_flag' => self::RUNNING_FLAG,
        ]);

        return new WorkClock((int)$pdo->lastInsertId(), $userId, $workplaceId, $startedAt, WorkClock::STATUS_RUNNING);
    }

    /**
     * 근무 중 상태를 끝낸다. running_flag 를 비워 다음 출근을 허용한다.
     */
    public function finish(PDO $pdo, int $id, string $status, string $endedAt, ?int $workEntryId): void
    {
        $statement = $pdo->prepare(
            'UPDATE work_clocks SET status = :status, ended_at = :ended_at, running_flag = NULL, work_entry_id = :work_entry_id WHERE id = :id'
        );
        $statement->execute(['status' => $status, 'ended_at' => $endedAt, 'work_entry_id' => $workEntryId, 'id' => $id]);
    }
}
