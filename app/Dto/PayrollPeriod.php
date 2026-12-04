<?php
declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * 예상 급여 계산 기간. 주휴수당 판단을 위해 기간이 걸친 주 전체 범위도 함께 제공한다.
 */
final class PayrollPeriod
{
    private const DATE_FORMAT = 'Y-m-d';

    public function __construct(
        public readonly string $from,
        public readonly string $to
    ) {
    }

    public function contains(string $date): bool
    {
        return $date >= $this->from && $date <= $this->to;
    }

    /** 시작일이 속한 주의 월요일 */
    public function weekAlignedFrom(): string
    {
        return (new DateTimeImmutable($this->from))->modify('monday this week')->format(self::DATE_FORMAT);
    }

    /** 종료일이 속한 주의 일요일 */
    public function weekAlignedTo(): string
    {
        return (new DateTimeImmutable($this->to))->modify('sunday this week')->format(self::DATE_FORMAT);
    }

    public function dayCount(): int
    {
        return (new DateTimeImmutable($this->from))->diff(new DateTimeImmutable($this->to))->days + 1;
    }

    /**
     * 월 단위 금액을 기간에 맞게 나누기 위한 비율. 달마다 (겹친 일수 / 그 달 일수)를 더한다.
     */
    public function monthFraction(): float
    {
        $fraction = 0.0;
        $cursor = new DateTimeImmutable($this->from);
        $end = new DateTimeImmutable($this->to);

        while ($cursor <= $end) {
            $monthEnd = $cursor->modify('last day of this month');
            $segmentEnd = $monthEnd < $end ? $monthEnd : $end;
            $fraction += ($cursor->diff($segmentEnd)->days + 1) / (int)$cursor->format('t');
            $cursor = $monthEnd->modify('+1 day');
        }

        return $fraction;
    }
}
