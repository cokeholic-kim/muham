<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 알바 월급 계산기 입력값. 잘못된 값은 기본값으로 대신한다.
 */
final class MonthlyPayInput
{
    public const MAX_DAILY_HOURS = 24;
    public const MAX_WORK_DAYS = 7;
    public const DEDUCTION_LABELS = [
        PayrollSetting::DEDUCTION_NONE => '공제 없음',
        PayrollSetting::DEDUCTION_INCOME_TAX => '사업소득세',
        PayrollSetting::DEDUCTION_SOCIAL_INSURANCE => '4대보험',
    ];
    private const MINUTES_PER_HOUR = 60;

    public function __construct(
        public readonly int $hourlyWage,
        public readonly int $dailyMinutes,
        public readonly int $workDays,
        public readonly string $deductionType
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    public static function fromQuery(array $query, self $defaults): self
    {
        $wage = self::number($query['wage'] ?? null, 1, WeeklyHolidayPayInput::MAX_HOURLY_WAGE);
        $hours = self::number($query['hours'] ?? null, 0, self::MAX_DAILY_HOURS);
        $days = self::number($query['days'] ?? null, 1, self::MAX_WORK_DAYS);
        $deduction = is_string($query['deduction'] ?? null) ? $query['deduction'] : '';

        return new self(
            $wage === null ? $defaults->hourlyWage : (int)round($wage),
            $hours === null ? $defaults->dailyMinutes : (int)round($hours * self::MINUTES_PER_HOUR),
            $days === null ? $defaults->workDays : (int)round($days),
            array_key_exists($deduction, self::DEDUCTION_LABELS) ? $deduction : $defaults->deductionType
        );
    }

    public function weeklyMinutes(): int
    {
        return $this->dailyMinutes * $this->workDays;
    }

    public function dailyHours(): float
    {
        return $this->dailyMinutes / self::MINUTES_PER_HOUR;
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
