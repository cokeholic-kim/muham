<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 급여 계산에 쓰는 법정 기준값. app_settings(payroll.*)와 연도별 테이블에서 읽어 온다.
 * 보험 요율 속성은 올해 값이며, 근무 기록 계산에는 insuranceRatesFor()로 근무한 해의 값을 쓴다.
 */
final class PayrollPolicy
{
    /**
     * @param array<int, int> $minimumWagesByYear 연도 => 최저시급(minimum_wages 테이블)
     * @param array<int, InsuranceRates> $insuranceRatesByYear 연도 => 4대보험 요율(insurance_rates 테이블, 연도 오름차순)
     */
    public function __construct(
        public readonly int $minimumHourlyWage,
        public readonly float $incomeTaxRate,
        public readonly float $nationalPensionRate,
        public readonly float $healthInsuranceRate,
        public readonly float $longTermCareRate,
        public readonly float $employmentInsuranceRate,
        public readonly int $weeklyHolidayMinMinutes,
        public readonly int $weeklyHolidayFullMinutes,
        public readonly int $weeklyHolidayPaidMinutes,
        public readonly float $premiumRate,
        public readonly float $holidayOvertimePremiumRate,
        public readonly int $nightStartMinute,
        public readonly int $nightEndMinute,
        public readonly int $dailyRegularMinutes,
        public readonly int $weeklyRegularMinutes,
        public readonly int $minimumWageYear = 0,
        public readonly array $minimumWagesByYear = [],
        public readonly array $insuranceRatesByYear = []
    ) {
    }

    /**
     * 날짜(YYYY-MM-DD)가 속한 해의 최저시급. 그 해 값이 없으면 가장 가까운 지난해 값, 그것도 없으면 현재 값을 쓴다.
     */
    public function minimumWageFor(string $date): int
    {
        $year = (int)substr($date, 0, 4);
        $known = array_filter($this->minimumWagesByYear, static fn (int $wageYear): bool => $wageYear <= $year, ARRAY_FILTER_USE_KEY);

        if ($known === []) {
            return $this->minimumHourlyWage;
        }

        return $known[max(array_keys($known))];
    }

    /**
     * 날짜(YYYY-MM-DD)가 속한 해의 4대보험 요율. 그 해 값이 없으면 가장 가까운 지난해 값, 그것도 없으면 가장 이른 해 값을 쓴다.
     */
    public function insuranceRatesFor(string $date): InsuranceRates
    {
        if ($this->insuranceRatesByYear === []) {
            return new InsuranceRates($this->nationalPensionRate, $this->healthInsuranceRate, $this->longTermCareRate, $this->employmentInsuranceRate);
        }

        $year = (int)substr($date, 0, 4);
        $years = array_keys($this->insuranceRatesByYear);
        $pastYears = array_filter($years, static fn (int $rateYear): bool => $rateYear <= $year);

        return $this->insuranceRatesByYear[$pastYears === [] ? min($years) : max($pastYears)];
    }
}
