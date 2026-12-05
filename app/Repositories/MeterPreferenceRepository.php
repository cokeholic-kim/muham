<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\MeterPreference;
use PDO;

final class MeterPreferenceRepository
{
    public function find(int $userId): ?MeterPreference
    {
        $row = Database::fetchOne('SELECT * FROM meter_preferences WHERE user_id = :user_id', ['user_id' => $userId]);

        return $row === null ? null : MeterPreference::fromRow($row);
    }

    public function findForUpdate(PDO $pdo, int $userId): ?MeterPreference
    {
        $statement = $pdo->prepare('SELECT * FROM meter_preferences WHERE user_id = :user_id FOR UPDATE');
        $statement->execute(['user_id' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? MeterPreference::fromRow($row) : null;
    }

    public function upsert(PDO $pdo, int $userId, MeterPreference $preference): void
    {
        $row = $preference->toRow();
        $columns = array_keys($row);
        $updates = implode(', ', array_map(fn (string $column): string => sprintf('%1$s = VALUES(%1$s)', $column), $columns));

        $pdo->prepare(sprintf(
            'INSERT INTO meter_preferences (user_id, %s) VALUES (:user_id, :%s) ON DUPLICATE KEY UPDATE %s',
            implode(', ', $columns),
            implode(', :', $columns),
            $updates
        ))->execute(['user_id' => $userId, ...$row]);
    }
}
