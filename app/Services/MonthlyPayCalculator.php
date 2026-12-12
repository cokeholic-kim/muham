<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\MonthlyPayInput;
use App\Dto\MonthlyPayResult;
use App\Dto\PayrollLineItem;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollSetting;
use App\Dto\WeeklyHolidayPayInput;

/**
 * 공개 알바 월급 계산기. 주휴수당은 주휴수당 계산기와 같은 방식으로 구하고,
 * 공제는 근무 기록 급여 계산과 같은 요율·절사 단위를 쓴다.
 */
final class MonthlyPayCalculator
{
    /** 첫 화면 기본값: 하루 5시간, 주 5일, 공제 없음 */
    private const DEFAULT_DAILY_MINUTES = 300;
    private const DEFAULT_WORK_DAYS = 5;
    /** 예시 표: [주 근무일수, 하루 근무시간] */
    public const EXAMPLE_SHIFTS = [[2, 5], [3, 5], [5, 4], [5, 6], [5, 8]];
    private const MINUTES_PER_HOUR = 60;
    /** 공제액 원 단위 절사(10원 미만 버림) */
    private const ROUNDING_UNIT = 10;

    public function __construct(private readonly WeeklyHolidayPayCalculator $weeklyHolidayPayCalculator)
    {
    }

    public function policy(): PayrollPolicy
    {
        return $this->weeklyHolidayPayCalculator->policy();
    }

    public function defaults(): MonthlyPayInput
    {
        return new MonthlyPayInput($this->policy()->minimumHourlyWage, self::DEFAULT_DAILY_MINUTES, self::DEFAULT_WORK_DAYS, PayrollSetting::DEDUCTION_NONE);
    }

    public function calculate(MonthlyPayInput $input): MonthlyPayResult
    {
        $weekly = $this->weeklyHolidayPayCalculator->calculate(new WeeklyHolidayPayInput($input->hourlyWage, $input->weeklyMinutes()));
        $holidayPay = $input->weeklyMinutes() > 0 ? $weekly->monthlyAmount : 0;
        $basePay = (int)round($weekly->weeklyBasePay * WeeklyHolidayPayCalculator::WEEKS_PER_MONTH);

        return new MonthlyPayResult(
            $input,
            $weekly,
            $input->weeklyMinutes() * WeeklyHolidayPayCalculator::WEEKS_PER_MONTH,
            $basePay,
            $holidayPay,
            $this->deductions($input->deductionType, $basePay + $holidayPay)
        );
    }

    /**
     * 올해 최저시급, 공제 없음 기준 근무 형태별 월급 예시.
     *
     * @return array<int, MonthlyPayResult>
     */
    public function examples(): array
    {
        $wage = $this->policy()->minimumHourlyWage;

        return array_map(
            fn (array $shift): MonthlyPayResult => $this->calculate(new MonthlyPayInput($wage, $shift[1] * self::MINUTES_PER_HOUR, $shift[0], PayrollSetting::DEDUCTION_NONE)),
            self::EXAMPLE_SHIFTS
        );
    }

    /**
     * @return array<int, PayrollLineItem>
     */
    private function deductions(string $type, int $gross): array
    {
        $policy = $this->policy();

        return match ($type) {
            PayrollSetting::DEDUCTION_INCOME_TAX => [$this->deduction(sprintf('사업소득세(%s%%)', self::percent($policy->incomeTaxRate)), $gross * $policy->incomeTaxRate)],
            PayrollSetting::DEDUCTION_SOCIAL_INSURANCE => $this->socialInsurance($policy, $gross),
            default => [],
        };
    }

    /**
     * @return array<int, PayrollLineItem>
     */
    private function socialInsurance(PayrollPolicy $policy, int $gross): array
    {
        // 장기요양보험은 건강보험료에 요율을 곱해 계산한다
        $health = $this->floorToUnit($gross * $policy->healthInsuranceRate);

        return [
            $this->deduction('국민연금', $gross * $policy->nationalPensionRate),
            $this->deduction('건강보험', $health),
            $this->deduction('장기요양보험', $health * $policy->longTermCareRate),
            $this->deduction('고용보험', $gross * $policy->employmentInsuranceRate),
        ];
    }

    private function deduction(string $label, float $amount): PayrollLineItem
    {
        return new PayrollLineItem($label, -$this->floorToUnit($amount));
    }

    public static function percent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate * 100, 3, '.', ''), '0'), '.');
    }

    private function floorToUnit(float $amount): int
    {
        return (int)(floor($amount / self::ROUNDING_UNIT) * self::ROUNDING_UNIT);
    }
}
