<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 주휴수당 계산 결과. 금액은 원 단위 정수.
 */
final class WeeklyHolidayPayResult
{
    private const MINUTES_PER_HOUR = 60;

    public function __construct(
        public readonly WeeklyHolidayPayInput $input,
        public readonly bool $eligible,
        public readonly int $paidMinutes,
        public readonly int $weeklyBasePay,
        public readonly int $weeklyAmount,
        public readonly int $monthlyAmount,
        public readonly int $effectiveHourlyWage
    ) {
    }

    public function paidHours(): float
    {
        return $this->paidMinutes / self::MINUTES_PER_HOUR;
    }
}
