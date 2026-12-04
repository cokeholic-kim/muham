<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 비교 기준 시급 1개(최저임금 또는 통계 평균).
 */
final class WageBenchmark
{
    public function __construct(
        public readonly string $label,
        public readonly int $hourlyWage,
        public readonly string $referencePeriod,
        public readonly string $source
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self((string)$row['label'], (int)$row['hourly_wage'], (string)$row['reference_period'], (string)$row['source']);
    }
}
