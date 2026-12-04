<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\PayrollSetting;
use PDO;

final class PayrollSettingRepository
{
    private const COLUMNS = 'id, user_id, workplace_id, weekly_holiday_allowance_enabled, deduction_type, five_or_more_employees';

    public function findByWorkplace(int $userId, int $workplaceId): ?PayrollSetting
    {
        $row = Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM payroll_settings WHERE user_id = :user_id AND workplace_id = :workplace_id LIMIT 1',
            ['user_id' => $userId, 'workplace_id' => $workplaceId]
        );

        return $row === null ? null : PayrollSetting::fromRow($row);
    }

    public function findByWorkplaceForUpdate(PDO $pdo, int $userId, int $workplaceId): ?PayrollSetting
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM payroll_settings WHERE user_id = :user_id AND workplace_id = :workplace_id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['user_id' => $userId, 'workplace_id' => $workplaceId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? PayrollSetting::fromRow($row) : null;
    }

    public function upsert(PDO $pdo, PayrollSetting $setting): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO payroll_settings (user_id, workplace_id, weekly_holiday_allowance_enabled, deduction_type, five_or_more_employees)
            VALUES (:user_id, :workplace_id, :weekly_holiday_allowance_enabled, :deduction_type, :five_or_more_employees)
            ON DUPLICATE KEY UPDATE
                weekly_holiday_allowance_enabled = VALUES(weekly_holiday_allowance_enabled),
                deduction_type = VALUES(deduction_type),
                five_or_more_employees = VALUES(five_or_more_employees)'
        );
        $statement->execute([
            'user_id' => $setting->userId,
            'workplace_id' => $setting->workplaceId,
            'weekly_holiday_allowance_enabled' => $setting->weeklyHolidayAllowanceEnabled ? 1 : 0,
            'deduction_type' => $setting->deductionType,
            'five_or_more_employees' => $setting->fiveOrMoreEmployees ? 1 : 0,
        ]);
    }
}
