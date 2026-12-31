<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 한 해에 적용되는 4대보험 근로자 부담률. 장기요양은 건강보험료 대비 비율이다.
 */
final class InsuranceRates
{
    public function __construct(
        public readonly float $nationalPension,
        public readonly float $healthInsurance,
        public readonly float $longTermCare,
        public readonly float $employmentInsurance
    ) {
    }
}
