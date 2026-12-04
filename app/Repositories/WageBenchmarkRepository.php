<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\WageBenchmark;

final class WageBenchmarkRepository
{
    /**
     * @return array<int, WageBenchmark>
     */
    public function listActive(): array
    {
        $rows = Database::fetchAll(
            'SELECT label, hourly_wage, reference_period, source FROM wage_benchmarks WHERE is_active = 1 AND hourly_wage > 0 ORDER BY hourly_wage ASC, id ASC'
        );

        return array_map(fn (array $row): WageBenchmark => WageBenchmark::fromRow($row), $rows);
    }
}
