<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\PayrollSetting;
use PDO;

final class PayrollSettingRepository
{
    private const COLUMNS = 'id, user_id, hourly_wage, weekly_holiday_allowance_enabled, deduction_type';

    public function findByUserId(int $userId): ?PayrollSetting
    {
        $row = Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM payroll_settings WHERE user_id = :user_id LIMIT 1',
            ['user_id' => $userId]
        );

        return $row === null ? null : PayrollSetting::fromRow($row);
    }

    public function findByUserIdForUpdate(PDO $pdo, int $userId): ?PayrollSetting
    {
        $statement = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM payroll_settings WHERE user_id = :user_id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['user_id' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? PayrollSetting::fromRow($row) : null;
    }

    public function upsert(PDO $pdo, PayrollSetting $setting): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO payroll_settings (user_id, hourly_wage, weekly_holiday_allowance_enabled, deduction_type)
            VALUES (:user_id, :hourly_wage, :weekly_holiday_allowance_enabled, :deduction_type)
            ON DUPLICATE KEY UPDATE
                hourly_wage = VALUES(hourly_wage),
                weekly_holiday_allowance_enabled = VALUES(weekly_holiday_allowance_enabled),
                deduction_type = VALUES(deduction_type)'
        );
        $statement->execute([
            'user_id' => $setting->userId,
            'hourly_wage' => $setting->hourlyWage,
            'weekly_holiday_allowance_enabled' => $setting->weeklyHolidayAllowanceEnabled ? 1 : 0,
            'deduction_type' => $setting->deductionType,
        ]);
    }
}
