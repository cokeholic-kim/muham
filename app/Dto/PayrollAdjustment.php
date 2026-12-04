<?php
declare(strict_types=1);

namespace App\Dto;

final class PayrollAdjustment
{
    public const TYPE_ALLOWANCE = 'allowance';
    public const TYPE_DEDUCTION = 'deduction';
    public const TYPES = [self::TYPE_ALLOWANCE, self::TYPE_DEDUCTION];

    public function __construct(
        public readonly ?int $id,
        public readonly int $userId,
        public readonly int $workplaceId,
        public readonly string $label,
        public readonly string $adjustmentType,
        public readonly int $amount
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
            (string)$row['label'],
            (string)$row['adjustment_type'],
            (int)$row['amount']
        );
    }

    public function isDeduction(): bool
    {
        return $this->adjustmentType === self::TYPE_DEDUCTION;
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
            'label' => $this->label,
            'adjustment_type' => $this->adjustmentType,
            'amount' => $this->amount,
        ];
    }
}
