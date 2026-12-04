<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\PayrollAdjustment;
use App\Dto\PayrollEstimate;
use App\Dto\PayrollLineItem;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollSetting;
use DateTimeImmutable;

/**
 * DB에 의존하지 않는 순수 급여 계산기. 새 수당/공제 규칙은 이 클래스에 항목 생성 메서드로 추가한다.
 */
final class PayrollCalculator
{
    private const MINUTES_PER_HOUR = 60;
    private const ROUNDING_UNIT = 10;

    /**
     * @param array<int, PayrollAdjustment> $adjustments
     * @param array<int, array<string, mixed>> $entries
     */
    public function calculate(
        PayrollSetting $setting,
        PayrollPolicy $policy,
        array $adjustments,
        array $entries,
        string $from,
        string $to
    ): PayrollEstimate {
        $workMinutes = array_sum(array_map(fn (array $entry): int => (int)$entry['work_minutes'], $entries));
        $earnings = $this->earnings($setting, $policy, $adjustments, $entries, $workMinutes);
        $gross = array_sum(array_map(fn (PayrollLineItem $item): int => $item->amount, $earnings));
        $deductions = [...$this->statutoryDeductions($setting, $policy, $gross), ...$this->customItems($adjustments, true)];

        return new PayrollEstimate(
            $from,
            $to,
            $workMinutes,
            $setting->hourlyWage,
            $earnings,
            $deductions,
            $setting->hourlyWage < $policy->minimumHourlyWage
        );
    }

    /**
     * @param array<int, PayrollAdjustment> $adjustments
     * @param array<int, array<string, mixed>> $entries
     * @return array<int, PayrollLineItem>
     */
    private function earnings(PayrollSetting $setting, PayrollPolicy $policy, array $adjustments, array $entries, int $workMinutes): array
    {
        $items = [$this->basePay($setting, $workMinutes)];

        if ($setting->weeklyHolidayAllowanceEnabled) {
            $items[] = $this->weeklyHolidayAllowance($setting, $policy, $entries);
        }

        return [...$items, ...$this->customItems($adjustments, false)];
    }

    private function basePay(PayrollSetting $setting, int $workMinutes): PayrollLineItem
    {
        return new PayrollLineItem(
            '기본급',
            $this->payForMinutes($workMinutes, $setting->hourlyWage),
            sprintf('%s × %s원', $this->formatMinutes($workMinutes), number_format($setting->hourlyWage))
        );
    }

    /**
     * 주휴수당: 월~일 한 주 실근무가 기준(15시간) 이상이면 (주 근무시간 / 40) × 8시간분을 지급한다.
     *
     * @param array<int, array<string, mixed>> $entries
     */
    private function weeklyHolidayAllowance(PayrollSetting $setting, PayrollPolicy $policy, array $entries): PayrollLineItem
    {
        $paidMinutes = 0;
        $eligibleWeeks = 0;

        foreach ($this->minutesByWeek($entries) as $weekMinutes) {
            if ($weekMinutes < $policy->weeklyHolidayMinMinutes) {
                continue;
            }

            $cappedMinutes = min($weekMinutes, $policy->weeklyHolidayFullMinutes);
            $paidMinutes += intdiv($cappedMinutes * $policy->weeklyHolidayPaidMinutes, $policy->weeklyHolidayFullMinutes);
            $eligibleWeeks++;
        }

        return new PayrollLineItem(
            '주휴수당',
            $this->payForMinutes($paidMinutes, $setting->hourlyWage),
            sprintf('주 %d시간 이상 근무한 주 %d주', intdiv($policy->weeklyHolidayMinMinutes, self::MINUTES_PER_HOUR), $eligibleWeeks)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array<string, int>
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
     * @param array<int, PayrollAdjustment> $adjustments
     * @return array<int, PayrollLineItem>
     */
    private function customItems(array $adjustments, bool $deduction): array
    {
        $matched = array_filter($adjustments, fn (PayrollAdjustment $item): bool => $item->isDeduction() === $deduction);

        return array_values(array_map(
            fn (PayrollAdjustment $item): PayrollLineItem => new PayrollLineItem($item->label, $deduction ? -$item->amount : $item->amount, '직접 추가한 항목'),
            $matched
        ));
    }

    private function deduction(string $label, float $amount): PayrollLineItem
    {
        return new PayrollLineItem($label, -$this->floorToUnit($amount));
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
