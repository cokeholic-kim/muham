<?php
declare(strict_types=1);

namespace App\Dto;

final class PayrollEstimate
{
    /**
     * @param array<int, PayrollLineItem> $earnings
     * @param array<int, PayrollLineItem> $deductions
     */
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly int $workMinutes,
        public readonly int $hourlyWage,
        public readonly array $earnings,
        public readonly array $deductions,
        public readonly bool $belowMinimumWage
    ) {
    }

    public function grossPay(): int
    {
        return $this->sum($this->earnings);
    }

    public function totalDeduction(): int
    {
        return -$this->sum($this->deductions);
    }

    public function netPay(): int
    {
        return $this->grossPay() - $this->totalDeduction();
    }

    /**
     * @param array<int, PayrollLineItem> $items
     */
    private function sum(array $items): int
    {
        return array_sum(array_map(fn (PayrollLineItem $item): int => $item->amount, $items));
    }
}
