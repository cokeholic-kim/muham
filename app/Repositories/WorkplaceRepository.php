<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\Workplace;
use PDO;

final class WorkplaceRepository
{
    private const COLUMNS = 'id, user_id, name';
    private const STATUS_ACTIVE = 'active';
    private const STATUS_DELETED = 'deleted';

    /**
     * 먼저 만든 근무지가 기본 근무지가 되도록 생성 순으로 돌려준다.
     *
     * @return array<int, Workplace>
     */
    public function listActive(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM workplaces WHERE user_id = :user_id AND status = :status ORDER BY id ASC',
            ['user_id' => $userId, 'status' => self::STATUS_ACTIVE]
        );

        return array_map(fn (array $row): Workplace => Workplace::fromRow($row), $rows);
    }

    /**
     * @return array<int, Workplace>
     */
    public function listActiveForUpdate(PDO $pdo, int $userId): array
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM workplaces WHERE user_id = :user_id AND status = :status ORDER BY id ASC FOR UPDATE'
        );
        $statement->execute(['user_id' => $userId, 'status' => self::STATUS_ACTIVE]);

        return array_map(fn (array $row): Workplace => Workplace::fromRow($row), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findActive(PDO $pdo, int $id, int $userId, bool $forUpdate = false): ?Workplace
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM workplaces WHERE id = :id AND user_id = :user_id AND status = :status LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $statement->execute(['id' => $id, 'user_id' => $userId, 'status' => self::STATUS_ACTIVE]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? Workplace::fromRow($row) : null;
    }

    public function insert(PDO $pdo, int $userId, string $name): Workplace
    {
        $statement = $pdo->prepare('INSERT INTO workplaces (user_id, name, status) VALUES (:user_id, :name, :status)');
        $statement->execute(['user_id' => $userId, 'name' => $name, 'status' => self::STATUS_ACTIVE]);

        return new Workplace((int)$pdo->lastInsertId(), $userId, $name);
    }

    public function rename(PDO $pdo, int $id, string $name): void
    {
        $statement = $pdo->prepare('UPDATE workplaces SET name = :name WHERE id = :id');
        $statement->execute(['name' => $name, 'id' => $id]);
    }

    public function softDelete(PDO $pdo, int $id): void
    {
        $statement = $pdo->prepare('UPDATE workplaces SET status = :status, deleted_at = :deleted_at WHERE id = :id');
        $statement->execute(['status' => self::STATUS_DELETED, 'deleted_at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function countActiveEntries(PDO $pdo, int $workplaceId): int
    {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM work_entries WHERE workplace_id = :workplace_id AND status = :status AND deleted_at IS NULL'
        );
        $statement->execute(['workplace_id' => $workplaceId, 'status' => 'active']);

        return (int)$statement->fetchColumn();
    }
}
