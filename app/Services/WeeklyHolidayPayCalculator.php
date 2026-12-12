<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\PayrollPolicy;
use App\Dto\WeeklyHolidayPayInput;
use App\Dto\WeeklyHolidayPayResult;
use App\Repositories\PayrollPolicyRepository;

/**
 * 공개 주휴수당 계산기. 근무 기록 급여 계산과 같은 정책값(payroll.*)을 쓴다.
 */
final class WeeklyHolidayPayCalculator
{
    /** 한 달 평균 주 수(365일 ÷ 7일 ÷ 12개월) */
    public const WEEKS_PER_MONTH = 365 / 7 / 12;
    /** 예시 표에 보여 줄 주 근무시간 */
    public const EXAMPLE_WEEKLY_HOURS = [10, 15, 20, 25, 30, 40];
    private const MINUTES_PER_HOUR = 60;

    private ?PayrollPolicy $policy = null;

    public function __construct(private readonly PayrollPolicyRepository $policyRepository)
    {
    }

    public function policy(): PayrollPolicy
    {
        return $this->policy ??= $this->policyRepository->load();
    }

    public function calculate(WeeklyHolidayPayInput $input): WeeklyHolidayPayResult
    {
        $policy = $this->policy();
        $eligible = $input->weeklyMinutes >= $policy->weeklyHolidayMinMinutes;
        $paidMinutes = $eligible ? $this->paidMinutes($policy, $input->weeklyMinutes) : 0;
        $basePay = $this->pay($input->weeklyMinutes, $input->hourlyWage);
        $weeklyAmount = $this->pay($paidMinutes, $input->hourlyWage);

        return new WeeklyHolidayPayResult(
            $input,
            $eligible,
            $paidMinutes,
            $basePay,
            $weeklyAmount,
            (int)round($weeklyAmount * self::WEEKS_PER_MONTH),
            $input->weeklyMinutes > 0 ? (int)round(($basePay + $weeklyAmount) * self::MINUTES_PER_HOUR / $input->weeklyMinutes) : 0
        );
    }

    /**
     * 올해 최저시급 기준 주 근무시간별 주휴수당 예시.
     *
     * @return array<int, WeeklyHolidayPayResult>
     */
    public function examples(): array
    {
        $wage = $this->policy()->minimumHourlyWage;

        return array_map(
            fn (int $hours): WeeklyHolidayPayResult => $this->calculate(new WeeklyHolidayPayInput($wage, $hours * self::MINUTES_PER_HOUR)),
            self::EXAMPLE_WEEKLY_HOURS
        );
    }

    private function paidMinutes(PayrollPolicy $policy, int $weeklyMinutes): int
    {
        // 주 40시간을 넘는 근무는 40시간으로 보고, 근무시간에 비례해 유급 시간을 준다
        $capped = min($weeklyMinutes, $policy->weeklyHolidayFullMinutes);

        return intdiv($capped * $policy->weeklyHolidayPaidMinutes, $policy->weeklyHolidayFullMinutes);
    }

    private function pay(int $minutes, int $hourlyWage): int
    {
        return (int)round($minutes * $hourlyWage / self::MINUTES_PER_HOUR);
    }
}
