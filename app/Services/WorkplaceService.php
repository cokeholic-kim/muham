<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Dto\Workplace;
use App\Repositories\WorkplaceRepository;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * 근무지 관리. 사용자마다 근무지가 최소 1곳(기본 근무지) 있도록 보장한다.
 */
final class WorkplaceService
{
    private const DEFAULT_NAME = '기본 근무지';
    private const MAX_NAME_LENGTH = 60;
    private const MAX_WORKPLACES = 10;

    public function __construct(
        private readonly WorkplaceRepository $workplaceRepository,
        private readonly AuditLogService $auditLogService,
        /** @var array<string, string|null> */
        private readonly array $requestContext
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<int, Workplace> 첫 번째가 기본 근무지
     */
    public function list(array $actor): array
    {
        $userId = (int)$actor['id'];
        $workplaces = $this->workplaceRepository->listActive($userId);

        if ($workplaces !== []) {
            return $workplaces;
        }

        return [Database::transactionWithRetry(fn (PDO $pdo): Workplace => $this->ensureDefault($pdo, $userId))];
    }

    /**
     * 화면에서 넘어온 근무지 ID를 검증한다. 비어 있거나 없는 근무지면 기본 근무지를 쓴다.
     *
     * @param array<string, mixed> $actor
     */
    public function pick(array $actor, mixed $workplaceId): Workplace
    {
        $workplaces = $this->list($actor);

        foreach ($workplaces as $workplace) {
            if ($workplace->id === (int)$workplaceId) {
                return $workplace;
            }
        }

        return $workplaces[0];
    }

    /**
     * 근무 기록·출퇴근 저장용: 지정한 근무지가 본인 것인지 확인하고, 지정하지 않았으면 기본 근무지 ID를 준다.
     */
    public function resolveId(PDO $pdo, int $userId, mixed $workplaceId): int
    {
        if ($workplaceId === null || $workplaceId === '') {
            return $this->ensureDefault($pdo, $userId)->id;
        }

        $workplace = $this->workplaceRepository->findActive($pdo, (int)$workplaceId, $userId)
            ?? throw new InvalidArgumentException('근무지를 찾을 수 없습니다.');

        return $workplace->id;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $payload
     */
    public function create(array $actor, array $payload): Workplace
    {
        $userId = (int)$actor['id'];
        $name = $this->name($payload['name'] ?? null);

        return Database::transactionWithRetry(function (PDO $pdo) use ($userId, $name): Workplace {
            $this->ensureDefault($pdo, $userId);

            if (count($this->workplaceRepository->listActiveForUpdate($pdo, $userId)) >= self::MAX_WORKPLACES) {
                throw new InvalidArgumentException(sprintf('근무지는 최대 %d곳까지 등록할 수 있습니다.', self::MAX_WORKPLACES));
            }

            $workplace = $this->workplaceRepository->insert($pdo, $userId, $name);
            $this->audit($pdo, $userId, 'create_workplace', $workplace->id, null, $workplace->toArray());

            return $workplace;
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $payload
     */
    public function rename(array $actor, int $id, array $payload): void
    {
        $userId = (int)$actor['id'];
        $name = $this->name($payload['name'] ?? null);

        Database::transactionWithRetry(function (PDO $pdo) use ($userId, $id, $name): void {
            $before = $this->requireOwned($pdo, $id, $userId);
            $this->workplaceRepository->rename($pdo, $id, $name);
            $this->audit($pdo, $userId, 'rename_workplace', $id, $before->toArray(), ['id' => $id, 'name' => $name]);
        });
    }

    /**
     * 근무 기록이 남아 있거나 마지막 근무지면 삭제하지 않는다.
     *
     * @param array<string, mixed> $actor
     */
    public function delete(array $actor, int $id): void
    {
        $userId = (int)$actor['id'];

        Database::transactionWithRetry(function (PDO $pdo) use ($userId, $id): void {
            $before = $this->requireOwned($pdo, $id, $userId);

            if (count($this->workplaceRepository->listActiveForUpdate($pdo, $userId)) <= 1) {
                throw new InvalidArgumentException('근무지는 최소 1곳이 있어야 합니다.');
            }

            if ($this->workplaceRepository->countActiveEntries($pdo, $id) > 0) {
                throw new InvalidArgumentException('근무 기록이 있는 근무지는 삭제할 수 없습니다. 이름을 바꿔서 사용해 주세요.');
            }

            $this->workplaceRepository->softDelete($pdo, $id);
            $this->audit($pdo, $userId, 'delete_workplace', $id, $before->toArray(), null);
        });
    }

    private function ensureDefault(PDO $pdo, int $userId): Workplace
    {
        $existing = $this->workplaceRepository->listActiveForUpdate($pdo, $userId);

        if ($existing !== []) {
            return $existing[0];
        }

        $workplace = $this->workplaceRepository->insert($pdo, $userId, self::DEFAULT_NAME);
        $this->audit($pdo, $userId, 'create_workplace', $workplace->id, null, $workplace->toArray());

        return $workplace;
    }

    private function requireOwned(PDO $pdo, int $id, int $userId): Workplace
    {
        return $this->workplaceRepository->findActive($pdo, $id, $userId, true)
            ?? throw new RuntimeException('근무지를 찾을 수 없습니다.');
    }

    private function name(mixed $value): string
    {
        $name = is_string($value) ? trim($value) : '';

        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new InvalidArgumentException(sprintf('근무지 이름은 1~%d자로 입력해야 합니다.', self::MAX_NAME_LENGTH));
        }

        return $name;
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function audit(PDO $pdo, int $userId, string $action, int $workplaceId, ?array $before, ?array $after): void
    {
        $this->auditLogService->recordInTransaction($pdo, $userId, $userId, $action, 'workplace', $workplaceId, $before, $after, $this->requestContext);
    }
}
