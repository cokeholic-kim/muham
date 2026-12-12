<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 주휴수당 계산기 입력값(시급, 주 근무시간). 잘못된 값은 기본값으로 대신한다.
 */
final class WeeklyHolidayPayInput
{
    public const MAX_HOURLY_WAGE = 1000000;
    public const MAX_WEEKLY_HOURS = 168;
    private const MINUTES_PER_HOUR = 60;

    public function __construct(
        public readonly int $hourlyWage,
        public readonly int $weeklyMinutes
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    public static function fromQuery(array $query, int $defaultWage, int $defaultMinutes): self
    {
        $wage = self::number($query['wage'] ?? null, 1, self::MAX_HOURLY_WAGE);
        $hours = self::number($query['hours'] ?? null, 0, self::MAX_WEEKLY_HOURS);

        return new self(
            $wage === null ? $defaultWage : (int)round($wage),
            $hours === null ? $defaultMinutes : (int)round($hours * self::MINUTES_PER_HOUR)
        );
    }

    public function weeklyHours(): float
    {
        return $this->weeklyMinutes / self::MINUTES_PER_HOUR;
    }

    private static function number(mixed $value, float $min, float $max): ?float
    {
        $text = is_string($value) ? str_replace(',', '', trim($value)) : '';

        if ($text === '' || !is_numeric($text)) {
            return null;
        }

        return min($max, max($min, (float)$text));
    }
}
