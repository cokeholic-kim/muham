<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 예상 급여의 한 줄 항목. 지급 항목은 양수, 공제 항목은 음수 금액을 가진다.
 */
final class PayrollLineItem
{
    public function __construct(
        public readonly string $label,
        public readonly int $amount,
        public readonly string $note = ''
    ) {
    }

    public function isDeduction(): bool
    {
        return $this->amount < 0;
    }
}
