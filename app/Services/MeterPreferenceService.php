<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Dto\MeterPreference;
use App\Repositories\MeterPreferenceRepository;
use PDO;
use Throwable;

/**
 * 출근 미터기 꾸미기 설정. 조회 오류가 나도 기본 미터기는 그대로 보이게 한다.
 */
final class MeterPreferenceService
{
    private const AUDIT_ACTION = 'meter_preference.update';
    private const AUDIT_ENTITY = 'meter_preference';

    public function __construct(
        private readonly MeterPreferenceRepository $repository,
        private readonly AuditLogService $auditLogService,
        /** @var array<string, string|null> */
        private readonly array $requestContext
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function forUser(array $actor): MeterPreference
    {
        try {
            return $this->repository->find((int)$actor['id']) ?? MeterPreference::defaults();
        } catch (Throwable $e) {
            error_log('[meter-preference] ' . $e->getMessage());

            return MeterPreference::defaults();
        }
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $payload
     */
    public function save(array $actor, array $payload): MeterPreference
    {
        $userId = (int)$actor['id'];
        $preference = MeterPreference::fromInput($payload);

        Database::transactionWithRetry(function (PDO $pdo) use ($userId, $preference): void {
            $before = $this->repository->findForUpdate($pdo, $userId);
            $this->repository->upsert($pdo, $userId, $preference);
            $this->auditLogService->recordInTransaction($pdo, $userId, $userId, self::AUDIT_ACTION, self::AUDIT_ENTITY, $userId, $before?->toRow(), $preference->toRow(), $this->requestContext);
        });

        return $preference;
    }
}
