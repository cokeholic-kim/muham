<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\InsuranceRates;
use App\Dto\PayrollPolicy;
use PDOException;
use RuntimeException;

final class PayrollPolicyRepository
{
    private const KEY_PREFIX = 'payroll.';

    public function load(): PayrollPolicy
    {
        $values = $this->fetchValues();
        $wagesByYear = $this->fetchMinimumWages();
        [$wageYear, $minimumWage] = $this->currentMinimumWage($wagesByYear, (int)$this->required($values, 'minimum_hourly_wage'), (int)date('Y'));
        $ratesByYear = $this->fetchInsuranceRates();
        $currentRates = $this->currentInsuranceRates($values, $ratesByYear);

        return new PayrollPolicy(
            $minimumWage,
            (float)$this->required($values, 'income_tax_rate'),
            $currentRates->nationalPension,
            $currentRates->healthInsurance,
            $currentRates->longTermCare,
            $currentRates->employmentInsurance,
            (int)$this->required($values, 'weekly_holiday_min_minutes'),
            (int)$this->required($values, 'weekly_holiday_full_minutes'),
            (int)$this->required($values, 'weekly_holiday_paid_minutes'),
            (float)$this->required($values, 'premium_rate'),
            (float)$this->required($values, 'holiday_overtime_premium_rate'),
            (int)$this->required($values, 'night_start_minute'),
            (int)$this->required($values, 'night_end_minute'),
            (int)$this->required($values, 'daily_regular_minutes'),
            (int)$this->required($values, 'weekly_regular_minutes'),
            $wageYear,
            $wagesByYear,
            $ratesByYear
        );
    }

    /**
     * @return array<int, InsuranceRates> 연도 => 4대보험 요율. 마이그레이션 전(테이블 없음)이면 빈 배열.
     */
    private function fetchInsuranceRates(): array
    {
        try {
            $rows = Database::fetchAll('SELECT rate_year, national_pension_rate, health_insurance_rate, long_term_care_rate, employment_insurance_rate FROM insurance_rates ORDER BY rate_year', []);
        } catch (PDOException $e) {
            error_log('[payroll-policy] 연도별 보험 요율을 읽지 못해 기본값을 씁니다: ' . $e->getMessage());

            return [];
        }

        $rates = [];

        foreach ($rows as $row) {
            $rates[(int)$row['rate_year']] = $this->insuranceRates($row);
        }

        return $rates;
    }

    /**
     * 올해(이미 지난 가장 최근 해 포함) 요율. 연도별 값이 없으면 app_settings 값을 쓴다.
     *
     * @param array<string, string> $values
     * @param array<int, InsuranceRates> $ratesByYear
     */
    private function currentInsuranceRates(array $values, array $ratesByYear): InsuranceRates
    {
        $thisYear = (int)date('Y');
        $pastYears = array_filter(array_keys($ratesByYear), static fn (int $year): bool => $year <= $thisYear);

        return $pastYears === [] ? $this->insuranceRates($values) : $ratesByYear[max($pastYears)];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insuranceRates(array $values): InsuranceRates
    {
        return new InsuranceRates(
            (float)$this->required($values, 'national_pension_rate'),
            (float)$this->required($values, 'health_insurance_rate'),
            (float)$this->required($values, 'long_term_care_rate'),
            (float)$this->required($values, 'employment_insurance_rate')
        );
    }

    /**
     * @return array<int, int> 연도 => 최저시급. 마이그레이션 전(테이블 없음)이면 빈 배열.
     */
    private function fetchMinimumWages(): array
    {
        try {
            $rows = Database::fetchAll('SELECT wage_year, hourly_wage FROM minimum_wages ORDER BY wage_year', []);
        } catch (PDOException $e) {
            error_log('[payroll-policy] 연도별 최저시급을 읽지 못해 기본값을 씁니다: ' . $e->getMessage());

            return [];
        }

        $wages = [];

        foreach ($rows as $row) {
            $wages[(int)$row['wage_year']] = (int)$row['hourly_wage'];
        }

        return $wages;
    }

    /**
     * 올해(이미 지난 가장 최근 해 포함) 최저시급과 그 연도. 연도별 값이 없으면 app_settings 값을 올해 값으로 본다.
     *
     * @param array<int, int> $wagesByYear
     * @return array{0: int, 1: int}
     */
    private function currentMinimumWage(array $wagesByYear, int $fallbackWage, int $thisYear): array
    {
        $pastYears = array_filter(array_keys($wagesByYear), static fn (int $year): bool => $year <= $thisYear);

        if ($pastYears === []) {
            return [$thisYear, $fallbackWage];
        }

        $year = max($pastYears);

        return [$year, $wagesByYear[$year]];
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
     * @param array<string, mixed> $values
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
