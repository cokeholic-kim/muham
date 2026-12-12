<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 급여 계산에 쓰는 법정 기준값. app_settings(payroll.*)에서 읽어 온다.
 */
final class PayrollPolicy
{
    /**
     * @param array<int, int> $minimumWagesByYear 연도 => 최저시급(minimum_wages 테이블)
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
        public readonly array $minimumWagesByYear = []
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
}
