<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 내 시급과 기준 시급들의 비교 결과.
 */
final class WageComparison
{
    // 막대 오른쪽 끝에 여유를 두어 가장 큰 값의 표시가 잘리지 않게 한다
    private const SCALE_HEADROOM = 1.1;
    private const PERCENT = 100;

    /**
     * @param array<int, WageBenchmark> $benchmarks 시급 오름차순
     */
    public function __construct(
        public readonly int $myWage,
        public readonly array $benchmarks
    ) {
    }

    /**
     * 막대에서의 위치(0~100%).
     */
    public function position(int $wage): float
    {
        $max = max($this->myWage, ...array_map(fn (WageBenchmark $benchmark): int => $benchmark->hourlyWage, $this->benchmarks));

        return $max <= 0 ? 0.0 : min(self::PERCENT, $wage / ($max * self::SCALE_HEADROOM) * self::PERCENT);
    }

    /**
     * 내 시급이 기준 대비 몇 % 수준인지(예: 64).
     */
    public function ratioTo(WageBenchmark $benchmark): int
    {
        return $benchmark->hourlyWage <= 0 ? 0 : (int)round($this->myWage / $benchmark->hourlyWage * self::PERCENT);
    }

    /**
     * 내 시급보다 바로 위에 있는 기준(없으면 null). 다음 목표로 보여 준다.
     */
    public function nextTarget(): ?WageBenchmark
    {
        foreach ($this->benchmarks as $benchmark) {
            if ($benchmark->hourlyWage > $this->myWage) {
                return $benchmark;
            }
        }

        return null;
    }
}
