<?php
declare(strict_types=1);

namespace App\Dto;

final class PayrollWageRate
{
    /** 처음 등록한 시급은 모든 과거 근무에 적용되도록 이 날짜부터 유효하다. */
    public const BASE_EFFECTIVE_FROM = '1970-01-01';

    public function __construct(
        public readonly ?int $id,
        public readonly int $userId,
        public readonly int $workplaceId,
        public readonly int $hourlyWage,
        public readonly string $effectiveFrom
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self((int)$row['id'], (int)$row['user_id'], (int)$row['workplace_id'], (int)$row['hourly_wage'], (string)$row['effective_from']);
    }

    public function isBase(): bool
    {
        return $this->effectiveFrom === self::BASE_EFFECTIVE_FROM;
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
            'hourly_wage' => $this->hourlyWage,
            'effective_from' => $this->effectiveFrom,
        ];
    }
}
