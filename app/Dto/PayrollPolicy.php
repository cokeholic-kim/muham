<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 급여 계산에 쓰는 법정 기준값. app_settings(payroll.*)에서 읽어 온다.
 */
final class PayrollPolicy
{
    public function __construct(
        public readonly int $minimumHourlyWage,
        public readonly float $incomeTaxRate,
        public readonly float $nationalPensionRate,
        public readonly float $healthInsuranceRate,
        public readonly float $longTermCareRate,
        public readonly float $employmentInsuranceRate,
        public readonly int $weeklyHolidayMinMinutes,
        public readonly int $weeklyHolidayFullMinutes,
        public readonly int $weeklyHolidayPaidMinutes
    ) {
    }
}
