<?php
declare(strict_types=1);

namespace App\Dto;

final class PayrollSetting
{
    public const DEDUCTION_NONE = 'none';
    public const DEDUCTION_INCOME_TAX = 'income_tax';
    public const DEDUCTION_SOCIAL_INSURANCE = 'social_insurance';
    public const DEDUCTION_TYPES = [
        self::DEDUCTION_NONE,
        self::DEDUCTION_INCOME_TAX,
        self::DEDUCTION_SOCIAL_INSURANCE,
    ];

    public function __construct(
        public readonly ?int $id,
        public readonly int $userId,
        public readonly int $workplaceId,
        public readonly bool $weeklyHolidayAllowanceEnabled,
        public readonly string $deductionType,
        public readonly bool $fiveOrMoreEmployees = false
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int)$row['id'],
            (int)$row['user_id'],
            (int)$row['workplace_id'],
            (int)$row['weekly_holiday_allowance_enabled'] === 1,
            (string)$row['deduction_type'],
            (int)($row['five_or_more_employees'] ?? 0) === 1
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->userId,
            'workplace_id' => $this->workplaceId,
            'weekly_holiday_allowance_enabled' => $this->weeklyHolidayAllowanceEnabled,
            'deduction_type' => $this->deductionType,
            'five_or_more_employees' => $this->fiveOrMoreEmployees,
        ];
    }
}
