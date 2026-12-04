<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 적용 시작일 순으로 정렬된 시급 이력. 특정 날짜에 적용되는 시급을 찾는다.
 */
final class PayrollWageSchedule
{
    /** @var array<int, PayrollWageRate> */
    private readonly array $rates;

    /**
     * @param array<int, PayrollWageRate> $rates
     */
    public function __construct(array $rates)
    {
        usort($rates, fn (PayrollWageRate $a, PayrollWageRate $b): int => strcmp($a->effectiveFrom, $b->effectiveFrom));
        $this->rates = array_values($rates);
    }

    public function isEmpty(): bool
    {
        return $this->rates === [];
    }

    /**
     * @return array<int, PayrollWageRate>
     */
    public function rates(): array
    {
        return $this->rates;
    }

    public function rateOn(string $date): int
    {
        return $this->rateRecordOn($date)?->hourlyWage ?? 0;
    }

    public function rateRecordOn(string $date): ?PayrollWageRate
    {
        $matched = null;

        foreach ($this->rates as $rate) {
            if ($rate->effectiveFrom > $date) {
                break;
            }

            $matched = $rate;
        }

        return $matched;
    }

    /**
     * 기간 중 하루라도 적용된 시급 중 기준보다 낮은 것이 있는지 확인한다.
     */
    public function hasRateBelow(int $minimum, string $from, string $to): bool
    {
        foreach ($this->rates as $rate) {
            $appliesInPeriod = $rate->effectiveFrom <= $to && ($this->nextStart($rate) ?? '9999-12-31') > $from;

            if ($appliesInPeriod && $rate->hourlyWage < $minimum) {
                return true;
            }
        }

        return false;
    }

    private function nextStart(PayrollWageRate $current): ?string
    {
        foreach ($this->rates as $rate) {
            if ($rate->effectiveFrom > $current->effectiveFrom) {
                return $rate->effectiveFrom;
            }
        }

        return null;
    }
}
