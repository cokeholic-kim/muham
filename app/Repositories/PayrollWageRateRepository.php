<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\PayrollWageRate;
use PDO;

final class PayrollWageRateRepository
{
    private const COLUMNS = 'id, user_id, workplace_id, hourly_wage, effective_from';
    private const STATUS_ACTIVE = 'active';
    private const STATUS_DELETED = 'deleted';

    /**
     * @return array<int, PayrollWageRate>
     */
    public function listActive(int $userId, int $workplaceId): array
    {
        $rows = Database::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM payroll_wage_rates
            WHERE user_id = :user_id AND workplace_id = :workplace_id AND status = :status
            ORDER BY effective_from ASC',
            ['user_id' => $userId, 'workplace_id' => $workplaceId, 'status' => self::STATUS_ACTIVE]
        );

        return array_map(fn (array $row): PayrollWageRate => PayrollWageRate::fromRow($row), $rows);
    }

    /**
     * @return array<int, PayrollWageRate>
     */
    public function listActiveForUpdate(PDO $pdo, int $userId, int $workplaceId): array
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM payroll_wage_rates
            WHERE user_id = :user_id AND workplace_id = :workplace_id AND status = :status
            ORDER BY effective_from ASC FOR UPDATE'
        );
        $statement->execute(['user_id' => $userId, 'workplace_id' => $workplaceId, 'status' => self::STATUS_ACTIVE]);

        return array_map(fn (array $row): PayrollWageRate => PayrollWageRate::fromRow($row), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * 같은 날짜의 이력이 삭제 상태로 남아 있으면 다시 활성화한다.
     */
    public function upsert(PDO $pdo, PayrollWageRate $rate): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO payroll_wage_rates (user_id, workplace_id, hourly_wage, effective_from, status)
            VALUES (:user_id, :workplace_id, :hourly_wage, :effective_from, :status)
            ON DUPLICATE KEY UPDATE hourly_wage = VALUES(hourly_wage), status = VALUES(status), deleted_at = NULL'
        );
        $statement->execute([
            'user_id' => $rate->userId,
            'workplace_id' => $rate->workplaceId,
            'hourly_wage' => $rate->hourlyWage,
            'effective_from' => $rate->effectiveFrom,
            'status' => self::STATUS_ACTIVE,
        ]);
    }

    public function findActiveByDate(PDO $pdo, int $workplaceId, string $effectiveFrom): ?PayrollWageRate
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM payroll_wage_rates
            WHERE workplace_id = :workplace_id AND effective_from = :effective_from AND status = :status LIMIT 1'
        );
        $statement->execute(['workplace_id' => $workplaceId, 'effective_from' => $effectiveFrom, 'status' => self::STATUS_ACTIVE]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? PayrollWageRate::fromRow($row) : null;
    }

    public function findActiveForUpdate(PDO $pdo, int $id, int $userId): ?PayrollWageRate
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM payroll_wage_rates
            WHERE id = :id AND user_id = :user_id AND status = :status LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $id, 'user_id' => $userId, 'status' => self::STATUS_ACTIVE]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? PayrollWageRate::fromRow($row) : null;
    }

    public function softDelete(PDO $pdo, int $id): void
    {
        $statement = $pdo->prepare(
            'UPDATE payroll_wage_rates SET status = :status, deleted_at = :deleted_at WHERE id = :id'
        );
        $statement->execute(['status' => self::STATUS_DELETED, 'deleted_at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }
}
