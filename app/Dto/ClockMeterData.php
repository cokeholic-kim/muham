<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 출근 미터기 한 장을 그리는 데 필요한 값(실제 출근 중 화면과 꾸미기 미리보기에서 함께 쓴다).
 */
final class ClockMeterData
{
    /**
     * @param array<int, FoodPrice> $foodPrices 가격 오름차순
     */
    public function __construct(
        public readonly int $startedAt,
        public readonly int $now,
        public readonly string $workplaceLabel,
        public readonly int $hourlyWage,
        public readonly array $foodPrices,
        public readonly MeterPreference $preference,
        public readonly string $wageSettingsPath
    ) {
    }

    public function elapsedSeconds(): int
    {
        return max(0, $this->now - $this->startedAt);
    }
}
