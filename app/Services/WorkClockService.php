<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Dto\WorkClock;
use App\Repositories\WorkClockRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

final class WorkClockService
{
    private const DATETIME_FORMAT = 'Y-m-d H:i:00';
    /** 퇴근을 깜빡한 기록이 수일치 근무로 저장되지 않도록 한 번에 기록할 수 있는 최대 시간(분) */
    private const MAX_CLOCK_MINUTES = 1440;

    public function __construct(
        private readonly WorkClockRepository $clockRepository,
        private readonly WorkEntryService $workEntryService,
        private readonly WorkplaceService $workplaceService,
        private readonly AuditLogService $auditLogService,
        /** @var array<string, string|null> */
        private readonly array $requestContext
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function running(array $actor): ?WorkClock
    {
        return $this->clockRepository->findRunning((int)$actor['id']);
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function clockIn(array $actor, mixed $workplaceId = null): WorkClock
    {
        $userId = (int)$actor['id'];

        return Database::transactionWithRetry(function (PDO $pdo) use ($userId, $workplaceId): WorkClock {
            if ($this->clockRepository->findRunningForUpdate($pdo, $userId) !== null) {
                throw new InvalidArgumentException('이미 출근 중입니다. 퇴근 또는 출근 취소를 먼저 해 주세요.');
            }

            $resolvedWorkplaceId = $this->workplaceService->resolveId($pdo, $userId, $workplaceId);
            $clock = $this->clockRepository->insertRunning($pdo, $userId, $resolvedWorkplaceId, $this->now()->format(self::DATETIME_FORMAT));
            $this->audit($pdo, $userId, 'clock_in', $clock->id, null, $clock->toArray());

            return $clock;
        });
    }

    /**
     * 퇴근 시각까지를 근무 기록으로 저장하고, 휴게시간은 법정 기준으로 자동 계산한다.
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed> 생성된 근무 기록
     */
    public function clockOut(array $actor): array
    {
        $userId = (int)$actor['id'];

        return Database::transactionWithRetry(function (PDO $pdo) use ($actor, $userId): array {
            $clock = $this->requireRunning($pdo, $userId);
            $endedAt = $this->now();
            $entry = $this->workEntryService->create($actor, $this->entryPayload($clock, $endedAt));
            $this->clockRepository->finish($pdo, $clock->id, WorkClock::STATUS_COMPLETED, $endedAt->format(self::DATETIME_FORMAT), (int)$entry['id']);
            $this->audit($pdo, $userId, 'clock_out', $clock->id, $clock->toArray(), ['status' => WorkClock::STATUS_COMPLETED, 'work_entry_id' => (int)$entry['id']]);

            return $entry;
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function cancel(array $actor): void
    {
        $userId = (int)$actor['id'];

        Database::transactionWithRetry(function (PDO $pdo) use ($userId): void {
            $clock = $this->requireRunning($pdo, $userId);
            $this->clockRepository->finish($pdo, $clock->id, WorkClock::STATUS_CANCELED, $this->now()->format(self::DATETIME_FORMAT), null);
            $this->audit($pdo, $userId, 'cancel_clock_in', $clock->id, $clock->toArray(), ['status' => WorkClock::STATUS_CANCELED]);
        });
    }

    private function requireRunning(PDO $pdo, int $userId): WorkClock
    {
        return $this->clockRepository->findRunningForUpdate($pdo, $userId)
            ?? throw new InvalidArgumentException('출근 기록이 없습니다. 먼저 출근하기를 눌러 주세요.');
    }

    /**
     * @return array<string, mixed>
     */
    private function entryPayload(WorkClock $clock, DateTimeImmutable $endedAt): array
    {
        $spanMinutes = $clock->elapsedMinutes($endedAt);

        if ($spanMinutes < 1) {
            throw new InvalidArgumentException('출근 후 1분이 지나야 퇴근을 기록할 수 있습니다.');
        }

        if ($spanMinutes > self::MAX_CLOCK_MINUTES) {
            throw new InvalidArgumentException('출근 후 24시간이 지나 자동 기록할 수 없습니다. 출근을 취소하고 직접 입력해 주세요.');
        }

        return [
            'workDate' => substr($clock->startedAt, 0, 10),
            'startAt' => $clock->startedAt,
            'endAt' => $endedAt->format(self::DATETIME_FORMAT),
            'breakMinutes' => $this->workEntryService->breakTimePolicy()->suggestedBreak($spanMinutes),
            'memo' => null,
            'workplaceId' => $clock->workplaceId,
        ];
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function audit(PDO $pdo, int $userId, string $action, int $clockId, ?array $before, ?array $after): void
    {
        $this->auditLogService->recordInTransaction($pdo, $userId, $userId, $action, 'work_clock', $clockId, $before, $after, $this->requestContext);
    }
}
