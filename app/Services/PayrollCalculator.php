<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\PayrollAdjustment;
use App\Dto\PayrollEstimate;
use App\Dto\PayrollLineItem;
use App\Dto\PayrollPeriod;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollSetting;
use App\Dto\PayrollWageSchedule;
use DateTimeImmutable;

/**
 * DB에 의존하지 않는 순수 급여 계산기. 새 수당/공제 규칙은 이 클래스에 항목 생성 메서드로 추가한다.
 */
final class PayrollCalculator
{
    private const MINUTES_PER_HOUR = 60;
    private const ROUNDING_UNIT = 10;
    private const DAYS_UNTIL_SUNDAY = 6;
    private const FRACTION_EPSILON = 0.0001;

    public function __construct(
        private readonly PremiumPayCalculator $premiumPayCalculator
    ) {
    }

    /**
     * @param array<int, PayrollAdjustment> $adjustments
     * @param array<int, array<string, mixed>> $entries 기간이 걸친 주 전체(월~일) 범위의 근무 기록
     * @param array<string, string> $holidays 날짜(Y-m-d) => 공휴일 이름
     */
    public function calculate(
        PayrollSetting $setting,
        PayrollPolicy $policy,
        PayrollWageSchedule $schedule,
        array $adjustments,
        array $entries,
        PayrollPeriod $period,
        array $holidays = []
    ): PayrollEstimate {
        $periodEntries = array_values(array_filter($entries, fn (array $entry): bool => $period->contains((string)$entry['work_date'])));
        $earnings = $this->earnings($setting, $policy, $schedule, $adjustments, $entries, $periodEntries, $period, $holidays);
        $gross = $this->sumAmounts($earnings);
        $deductions = [...$this->statutoryDeductions($setting, $policy, $gross), ...$this->customItems($adjustments, true, $period)];

        return new PayrollEstimate(
            $period->from,
            $period->to,
            $this->sumMinutes($periodEntries),
            $schedule->rateOn($period->to),
            $earnings,
            $deductions,
            $schedule->hasRateBelow($policy->minimumWageFor($period->to), $period->from, $period->to)
        );
    }

    /**
     * @param array<int, PayrollAdjustment> $adjustments
     * @param array<int, array<string, mixed>> $entries
     * @param array<int, array<string, mixed>> $periodEntries
     * @param array<string, string> $holidays
     * @return array<int, PayrollLineItem>
     */
    private function earnings(
        PayrollSetting $setting,
        PayrollPolicy $policy,
        PayrollWageSchedule $schedule,
        array $adjustments,
        array $entries,
        array $periodEntries,
        PayrollPeriod $period,
        array $holidays
    ): array {
        $items = [$this->basePay($schedule, $periodEntries)];

        if ($setting->weeklyHolidayAllowanceEnabled) {
            $items[] = $this->weeklyHolidayAllowance($policy, $schedule, $entries, $period);
        }

        if ($setting->fiveOrMoreEmployees) {
            $items = [...$items, ...$this->premiumPayCalculator->calculate($policy, $schedule, $entries, $period, $holidays)];
        }

        return [...$items, ...$this->customItems($adjustments, false, $period)];
    }

    /**
     * 근무일마다 그날 적용되던 시급으로 계산해 시급별로 합산한다.
     *
     * @param array<int, array<string, mixed>> $entries
     */
    private function basePay(PayrollWageSchedule $schedule, array $entries): PayrollLineItem
    {
        $minutesByWage = [];

        foreach ($entries as $entry) {
            $wage = $schedule->rateOn((string)$entry['work_date']);
            $minutesByWage[$wage] = ($minutesByWage[$wage] ?? 0) + (int)$entry['work_minutes'];
        }

        $amount = 0;
        $notes = [];

        foreach ($minutesByWage as $wage => $minutes) {
            $amount += $this->payForMinutes($minutes, $wage);
            $notes[] = sprintf('%s × %s원', $this->formatMinutes($minutes), number_format($wage));
        }

        return new PayrollLineItem('기본급', $amount, $notes === [] ? '근무 기록 없음' : implode(' + ', $notes));
    }

    /**
     * 주휴수당: 주휴일(일요일)이 기간 안에 있는 주만 대상으로, 그 주 전체(월~일) 실근무가
     * 기준(15시간) 이상이면 (주 근무시간 / 40) × 8시간분을 주휴일 시급으로 지급한다.
     *
     * @param array<int, array<string, mixed>> $entries
     */
    private function weeklyHolidayAllowance(PayrollPolicy $policy, PayrollWageSchedule $schedule, array $entries, PayrollPeriod $period): PayrollLineItem
    {
        $amount = 0;
        $eligibleWeeks = 0;

        foreach ($this->minutesByWeek($entries) as $weekStart => $weekMinutes) {
            $holiday = (new DateTimeImmutable($weekStart))->modify('+' . self::DAYS_UNTIL_SUNDAY . ' days')->format('Y-m-d');

            if (!$period->contains($holiday) || $weekMinutes < $policy->weeklyHolidayMinMinutes) {
                continue;
            }

            $amount += $this->payForMinutes($this->weeklyPaidMinutes($policy, $weekMinutes), $schedule->rateOn($holiday));
            $eligibleWeeks++;
        }

        $note = sprintf('주 %d시간 이상 근무한 주 %d주 (주휴일이 기간 안에 있는 주 기준)', intdiv($policy->weeklyHolidayMinMinutes, self::MINUTES_PER_HOUR), $eligibleWeeks);

        return new PayrollLineItem('주휴수당', $amount, $note);
    }

    private function weeklyPaidMinutes(PayrollPolicy $policy, int $weekMinutes): int
    {
        $cappedMinutes = min($weekMinutes, $policy->weeklyHolidayFullMinutes);

        return intdiv($cappedMinutes * $policy->weeklyHolidayPaidMinutes, $policy->weeklyHolidayFullMinutes);
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array<string, int> 주 시작일(월요일) => 실근무 분
     */
    private function minutesByWeek(array $entries): array
    {
        $weeks = [];

        foreach ($entries as $entry) {
            $weekStart = (new DateTimeImmutable((string)$entry['work_date']))->modify('monday this week')->format('Y-m-d');
            $weeks[$weekStart] = ($weeks[$weekStart] ?? 0) + (int)$entry['work_minutes'];
        }

        return $weeks;
    }

    /**
     * @return array<int, PayrollLineItem>
     */
    private function statutoryDeductions(PayrollSetting $setting, PayrollPolicy $policy, int $gross): array
    {
        return match ($setting->deductionType) {
            PayrollSetting::DEDUCTION_INCOME_TAX => [
                $this->deduction(sprintf('사업소득세(%s%%)', $this->formatPercent($policy->incomeTaxRate)), $gross * $policy->incomeTaxRate),
            ],
            PayrollSetting::DEDUCTION_SOCIAL_INSURANCE => $this->socialInsuranceDeductions($policy, $gross),
            default => [],
        };
    }

    /**
     * @return array<int, PayrollLineItem>
     */
    private function socialInsuranceDeductions(PayrollPolicy $policy, int $gross): array
    {
        $health = $this->floorToUnit($gross * $policy->healthInsuranceRate);

        return [
            $this->deduction('국민연금', $gross * $policy->nationalPensionRate),
            $this->deduction('건강보험', $health),
            $this->deduction('장기요양보험', $health * $policy->longTermCareRate),
            $this->deduction('고용보험', $gross * $policy->employmentInsuranceRate),
        ];
    }

    /**
     * 월 단위로 입력한 수당·공제는 조회 기간에 해당하는 비율만큼만 반영한다.
     *
     * @param array<int, PayrollAdjustment> $adjustments
     * @return array<int, PayrollLineItem>
     */
    private function customItems(array $adjustments, bool $deduction, PayrollPeriod $period): array
    {
        $fraction = $period->monthFraction();
        $note = $this->monthFractionNote($fraction, $period);
        $matched = array_filter($adjustments, fn (PayrollAdjustment $item): bool => $item->isDeduction() === $deduction);

        return array_values(array_map(function (PayrollAdjustment $item) use ($deduction, $fraction, $note): PayrollLineItem {
            $amount = (int)round($item->amount * $fraction);

            return new PayrollLineItem($item->label, $deduction ? -$amount : $amount, $note);
        }, $matched));
    }

    private function monthFractionNote(float $fraction, PayrollPeriod $period): string
    {
        $wholeMonths = (int)round($fraction);

        if (abs($fraction - $wholeMonths) < self::FRACTION_EPSILON) {
            return sprintf('월 고정 항목 %d개월분', $wholeMonths);
        }

        return sprintf('월 금액 × %s개월분 (조회 기간 %d일 비율)', rtrim(rtrim(number_format($fraction, 2, '.', ''), '0'), '.'), $period->dayCount());
    }

    private function deduction(string $label, float $amount): PayrollLineItem
    {
        return new PayrollLineItem($label, -$this->floorToUnit($amount));
    }

    /**
     * @param array<int, PayrollLineItem> $items
     */
    private function sumAmounts(array $items): int
    {
        return array_sum(array_map(fn (PayrollLineItem $item): int => $item->amount, $items));
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    private function sumMinutes(array $entries): int
    {
        return array_sum(array_map(fn (array $entry): int => (int)$entry['work_minutes'], $entries));
    }

    private function payForMinutes(int $minutes, int $hourlyWage): int
    {
        return (int)round($minutes * $hourlyWage / self::MINUTES_PER_HOUR);
    }

    private function floorToUnit(float $amount): int
    {
        return (int)(floor($amount / self::ROUNDING_UNIT) * self::ROUNDING_UNIT);
    }

    private function formatPercent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate * 100, 2, '.', ''), '0'), '.');
    }

    private function formatMinutes(int $minutes): string
    {
        return sprintf('%d시간 %02d분', intdiv($minutes, self::MINUTES_PER_HOUR), $minutes % self::MINUTES_PER_HOUR);
    }
}
