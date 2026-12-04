<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\PayrollAdjustment;
use PDO;

final class PayrollAdjustmentRepository
{
    private const COLUMNS = 'id, user_id, workplace_id, label, adjustment_type, amount';
    private const STATUS_ACTIVE = 'active';
    private const STATUS_DELETED = 'deleted';

    /**
     * @return array<int, PayrollAdjustment>
     */
    public function listActive(int $userId, int $workplaceId): array
    {
        $rows = Database::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM payroll_adjustments
            WHERE user_id = :user_id AND workplace_id = :workplace_id AND status = :status
            ORDER BY adjustment_type ASC, id ASC',
            ['user_id' => $userId, 'workplace_id' => $workplaceId, 'status' => self::STATUS_ACTIVE]
        );

        return array_map(fn (array $row): PayrollAdjustment => PayrollAdjustment::fromRow($row), $rows);
    }

    public function countActive(PDO $pdo, int $workplaceId): int
    {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM payroll_adjustments WHERE workplace_id = :workplace_id AND status = :status'
        );
        $statement->execute(['workplace_id' => $workplaceId, 'status' => self::STATUS_ACTIVE]);

        return (int)$statement->fetchColumn();
    }

    public function insert(PDO $pdo, PayrollAdjustment $adjustment): int
    {
        $statement = $pdo->prepare(
            'INSERT INTO payroll_adjustments (user_id, workplace_id, label, adjustment_type, amount, status)
            VALUES (:user_id, :workplace_id, :label, :adjustment_type, :amount, :status)'
        );
        $statement->execute([
            'user_id' => $adjustment->userId,
            'workplace_id' => $adjustment->workplaceId,
            'label' => $adjustment->label,
            'adjustment_type' => $adjustment->adjustmentType,
            'amount' => $adjustment->amount,
            'status' => self::STATUS_ACTIVE,
        ]);

        return (int)$pdo->lastInsertId();
    }

    public function findActiveForUpdate(PDO $pdo, int $id, int $userId): ?PayrollAdjustment
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM payroll_adjustments
            WHERE id = :id AND user_id = :user_id AND status = :status
            LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $id, 'user_id' => $userId, 'status' => self::STATUS_ACTIVE]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? PayrollAdjustment::fromRow($row) : null;
    }

    public function softDelete(PDO $pdo, int $id): void
    {
        $statement = $pdo->prepare(
            'UPDATE payroll_adjustments SET status = :status, deleted_at = :deleted_at WHERE id = :id'
        );
        $statement->execute([
            'status' => self::STATUS_DELETED,
            'deleted_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);
    }
}
