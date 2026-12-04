<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\PayrollPolicy;
use RuntimeException;

final class PayrollPolicyRepository
{
    private const KEY_PREFIX = 'payroll.';

    public function load(): PayrollPolicy
    {
        $values = $this->fetchValues();

        return new PayrollPolicy(
            (int)$this->required($values, 'minimum_hourly_wage'),
            (float)$this->required($values, 'income_tax_rate'),
            (float)$this->required($values, 'national_pension_rate'),
            (float)$this->required($values, 'health_insurance_rate'),
            (float)$this->required($values, 'long_term_care_rate'),
            (float)$this->required($values, 'employment_insurance_rate'),
            (int)$this->required($values, 'weekly_holiday_min_minutes'),
            (int)$this->required($values, 'weekly_holiday_full_minutes'),
            (int)$this->required($values, 'weekly_holiday_paid_minutes'),
            (float)$this->required($values, 'premium_rate'),
            (float)$this->required($values, 'holiday_overtime_premium_rate'),
            (int)$this->required($values, 'night_start_minute'),
            (int)$this->required($values, 'night_end_minute'),
            (int)$this->required($values, 'daily_regular_minutes'),
            (int)$this->required($values, 'weekly_regular_minutes')
        );
    }

    /**
     * @return array<string, string>
     */
    private function fetchValues(): array
    {
        $rows = Database::fetchAll(
            'SELECT setting_key, setting_value FROM app_settings WHERE setting_key LIKE :prefix',
            ['prefix' => self::KEY_PREFIX . '%']
        );
        $values = [];

        foreach ($rows as $row) {
            $values[substr((string)$row['setting_key'], strlen(self::KEY_PREFIX))] = trim((string)$row['setting_value']);
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    private function required(array $values, string $key): string
    {
        $value = $values[$key] ?? '';

        if ($value === '' || !is_numeric($value)) {
            throw new RuntimeException(sprintf('급여 기준값(%s%s)이 설정되지 않았습니다.', self::KEY_PREFIX, $key));
        }

        return $value;
    }
}
