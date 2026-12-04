<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\FoodPrice;

final class FoodPriceRepository
{
    /**
     * @return array<int, FoodPrice> 가격 오름차순
     */
    public function listActive(): array
    {
        $rows = Database::fetchAll(
            'SELECT name, unit, emoji, price, region, reference_month, source FROM food_prices WHERE is_active = 1 AND price > 0 ORDER BY price ASC, id ASC'
        );

        return array_map(fn (array $row): FoodPrice => FoodPrice::fromRow($row), $rows);
    }
}
