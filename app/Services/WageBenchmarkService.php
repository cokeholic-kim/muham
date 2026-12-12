<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\PayrollPolicy;
use App\Dto\WageBenchmark;
use App\Dto\WageComparison;
use App\Repositories\WageBenchmarkRepository;
use Throwable;

/**
 * 내 시급을 최저임금·전국 평균 시급과 비교한다. 오류가 나면 비교 카드만 빠진다.
 */
final class WageBenchmarkService
{
    private const MINIMUM_WAGE_LABEL = '최저임금';
    private const MINIMUM_WAGE_SOURCE = '최저임금위원회 고시';

    public function __construct(
        private readonly WageBenchmarkRepository $repository
    ) {
    }

    public function compare(int $myWage, PayrollPolicy $policy): ?WageComparison
    {
        if ($myWage <= 0) {
            return null;
        }

        try {
            $benchmarks = [$this->minimumWage($policy), ...$this->repository->listActive()];
        } catch (Throwable $e) {
            error_log('[wage-benchmark] ' . $e->getMessage());

            return null;
        }

        usort($benchmarks, fn (WageBenchmark $a, WageBenchmark $b): int => $a->hourlyWage <=> $b->hourlyWage);

        return new WageComparison($myWage, $benchmarks);
    }

    private function minimumWage(PayrollPolicy $policy): WageBenchmark
    {
        return new WageBenchmark(self::MINIMUM_WAGE_LABEL, $policy->minimumHourlyWage, $policy->minimumWageYear . '년', self::MINIMUM_WAGE_SOURCE);
    }
}
