<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\PayrollLineItem;
use App\Dto\PayrollPeriod;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollWageSchedule;
use DateTimeImmutable;

/**
 * 5인 이상 사업장 가산수당(연장·야간·휴일) 계산기. 일요일(주휴일)과 관공서 공휴일을 휴일로 본다.
 * 가산분만 계산하며 기본 시급분은 기본급에 이미 포함되어 있다.
 */
final class PremiumPayCalculator
{
    private const MINUTES_PER_HOUR = 60;
    private const MINUTES_PER_DAY = 1440;
    private const SUNDAY = '7';
    private const DAYS_UNTIL_SUNDAY = 6;

    /**
     * @param array<int, array<string, mixed>> $entries 기간이 걸친 주 전체(월~일) 범위의 근무 기록
     * @param array<string, string> $holidays 날짜(Y-m-d) => 공휴일 이름
     * @return array<int, PayrollLineItem> 금액이 있는 가산 항목만 반환
     */
    public function calculate(PayrollPolicy $policy, PayrollWageSchedule $schedule, array $entries, PayrollPeriod $period, array $holidays = []): array
    {
        $items = [
            $this->overtimePremium($policy, $schedule, $entries, $period, $holidays),
            $this->nightPremium($policy, $schedule, $entries, $period),
            $this->holidayPremium($policy, $schedule, $entries, $period, $holidays),
        ];

        return array_values(array_filter($items, fn (PayrollLineItem $item): bool => $item->amount > 0));
    }

    /**
     * 연장근로: 휴일이 아닌 날 하루 8시간 초과분 + 하루 8시간 이내분의 주 합계가 40시간을 넘는 분.
     *
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, string> $holidays
     */
    private function overtimePremium(PayrollPolicy $policy, PayrollWageSchedule $schedule, array $entries, PayrollPeriod $period, array $holidays): PayrollLineItem
    {
        $minutes = 0;
        $amount = 0.0;

        foreach ($this->minutesByDate($this->weekdayEntries($entries, $holidays)) as $date => $dayMinutes) {
            $excess = max(0, $dayMinutes - $policy->dailyRegularMinutes);

            if ($period->contains($date) && $excess > 0) {
                $minutes += $excess;
                $amount += $this->premium($excess, $schedule->rateOn($date), $policy->premiumRate);
            }
        }

        [$weeklyMinutes, $weeklyAmount] = $this->weeklyOvertime($policy, $schedule, $this->weekdayEntries($entries, $holidays), $period);

        return $this->item('연장근로 가산', $minutes + $weeklyMinutes, $amount + $weeklyAmount, $policy->premiumRate);
    }

    /**
     * 주 단위 연장분은 주휴일(일요일)이 기간 안에 있는 주에만 반영한다.
     *
     * @param array<int, array<string, mixed>> $entries 휴일 근무를 뺀 근무 기록
     * @return array{0: int, 1: float}
     */
    private function weeklyOvertime(PayrollPolicy $policy, PayrollWageSchedule $schedule, array $entries, PayrollPeriod $period): array
    {
        $regularByWeek = [];

        foreach ($this->minutesByDate($entries) as $date => $dayMinutes) {
            $sunday = $this->sundayOf($date);
            $regularByWeek[$sunday] = ($regularByWeek[$sunday] ?? 0) + min($dayMinutes, $policy->dailyRegularMinutes);
        }

        $minutes = 0;
        $amount = 0.0;

        foreach ($regularByWeek as $sunday => $regular) {
            $excess = max(0, $regular - $policy->weeklyRegularMinutes);

            if ($period->contains($sunday) && $excess > 0) {
                $minutes += $excess;
                $amount += $this->premium($excess, $schedule->rateOn($sunday), $policy->premiumRate);
            }
        }

        return [$minutes, $amount];
    }

    /**
     * 야간근로: 22시~06시에 걸친 근무 분. 휴게 위치를 알 수 없어 실근무시간을 넘지 않게 제한한다.
     *
     * @param array<int, array<string, mixed>> $entries
     */
    private function nightPremium(PayrollPolicy $policy, PayrollWageSchedule $schedule, array $entries, PayrollPeriod $period): PayrollLineItem
    {
        $minutes = 0;
        $amount = 0.0;

        foreach ($entries as $entry) {
            $date = (string)$entry['work_date'];

            if (!$period->contains($date)) {
                continue;
            }

            $night = min($this->nightMinutes($policy, (string)$entry['start_at'], (string)$entry['end_at']), (int)$entry['work_minutes']);
            $minutes += $night;
            $amount += $this->premium($night, $schedule->rateOn($date), $policy->premiumRate);
        }

        return $this->item('야간근로 가산', $minutes, $amount, $policy->premiumRate);
    }

    private function nightMinutes(PayrollPolicy $policy, string $startAt, string $endAt): int
    {
        $start = (new DateTimeImmutable($startAt))->getTimestamp();
        $end = (new DateTimeImmutable($endAt))->getTimestamp();
        $day = (new DateTimeImmutable(substr($startAt, 0, 10)))->modify('-1 day');
        $total = 0;

        while ($day->getTimestamp() < $end) {
            $windowStart = $day->getTimestamp() + $policy->nightStartMinute * self::MINUTES_PER_HOUR;
            $windowEnd = $day->getTimestamp() + (self::MINUTES_PER_DAY + $policy->nightEndMinute) * self::MINUTES_PER_HOUR;
            $total += max(0, min($end, $windowEnd) - max($start, $windowStart));
            $day = $day->modify('+1 day');
        }

        return intdiv($total, self::MINUTES_PER_HOUR);
    }

    /**
     * 휴일근로: 일요일·공휴일 근무 중 8시간 이내는 50%, 초과분은 100% 가산.
     *
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, string> $holidays
     */
    private function holidayPremium(PayrollPolicy $policy, PayrollWageSchedule $schedule, array $entries, PayrollPeriod $period, array $holidays): PayrollLineItem
    {
        $minutes = 0;
        $amount = 0.0;
        $holidayEntries = array_filter($entries, fn (array $entry): bool => $this->isHoliday((string)$entry['work_date'], $holidays));

        foreach ($this->minutesByDate($holidayEntries) as $date => $dayMinutes) {
            if (!$period->contains($date)) {
                continue;
            }

            $wage = $schedule->rateOn($date);
            $regular = min($dayMinutes, $policy->dailyRegularMinutes);
            $amount += $this->premium($regular, $wage, $policy->premiumRate)
                + $this->premium($dayMinutes - $regular, $wage, $policy->holidayOvertimePremiumRate);
            $minutes += $dayMinutes;
        }

        return new PayrollLineItem('휴일근로 가산', (int)round($amount), sprintf('일요일·공휴일 근무 %s, 8시간 이내 %s · 초과 %s', $this->formatMinutes($minutes), $this->formatPercent($policy->premiumRate), $this->formatPercent($policy->holidayOvertimePremiumRate)));
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, string> $holidays
     * @return array<int, array<string, mixed>>
     */
    private function weekdayEntries(array $entries, array $holidays): array
    {
        return array_filter($entries, fn (array $entry): bool => !$this->isHoliday((string)$entry['work_date'], $holidays));
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array<string, int>
     */
    private function minutesByDate(array $entries): array
    {
        $result = [];

        foreach ($entries as $entry) {
            $date = (string)$entry['work_date'];
            $result[$date] = ($result[$date] ?? 0) + (int)$entry['work_minutes'];
        }

        return $result;
    }

    /**
     * @param array<string, string> $holidays
     */
    private function isHoliday(string $date, array $holidays): bool
    {
        return isset($holidays[$date]) || $this->isSunday($date);
    }

    private function isSunday(string $date): bool
    {
        return (new DateTimeImmutable($date))->format('N') === self::SUNDAY;
    }

    private function sundayOf(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('monday this week')->modify('+' . self::DAYS_UNTIL_SUNDAY . ' days')->format('Y-m-d');
    }

    private function premium(int $minutes, int $hourlyWage, float $rate): float
    {
        return $minutes * $hourlyWage * $rate / self::MINUTES_PER_HOUR;
    }

    private function item(string $label, int $minutes, float $amount, float $rate): PayrollLineItem
    {
        return new PayrollLineItem($label, (int)round($amount), sprintf('%s × 시급 × %s', $this->formatMinutes($minutes), $this->formatPercent($rate)));
    }

    private function formatPercent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate * 100, 1, '.', ''), '0'), '.') . '%';
    }

    private function formatMinutes(int $minutes): string
    {
        return sprintf('%d시간 %02d분', intdiv($minutes, self::MINUTES_PER_HOUR), $minutes % self::MINUTES_PER_HOUR);
    }
}
