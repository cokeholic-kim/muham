<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 알바 월급 계산 결과. 공제 항목은 음수 금액을 가진다.
 */
final class MonthlyPayResult
{
    private const MINUTES_PER_HOUR = 60;

    /**
     * @param array<int, PayrollLineItem> $deductions
     */
    public function __construct(
        public readonly MonthlyPayInput $input,
        public readonly WeeklyHolidayPayResult $weekly,
        public readonly float $monthlyMinutes,
        public readonly int $monthlyBasePay,
        public readonly int $monthlyHolidayPay,
        public readonly array $deductions
    ) {
    }

    public function grossPay(): int
    {
        return $this->monthlyBasePay + $this->monthlyHolidayPay;
    }

    public function totalDeduction(): int
    {
        return -array_sum(array_map(static fn (PayrollLineItem $item): int => $item->amount, $this->deductions));
    }

    public function netPay(): int
    {
        return $this->grossPay() - $this->totalDeduction();
    }

    public function monthlyHours(): float
    {
        return $this->monthlyMinutes / self::MINUTES_PER_HOUR;
    }
}
