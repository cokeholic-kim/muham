<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\FoodPrice;
use App\Repositories\FoodPriceRepository;
use Throwable;

/**
 * 번 돈을 외식 메뉴 개수로 환산하는 재미 요소용 가격 목록. 오류가 나면 환산 문구만 빠진다.
 */
final class FoodPriceService
{
    /** @var array<int, FoodPrice>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly FoodPriceRepository $repository
    ) {
    }

    /**
     * @return array<int, FoodPrice> 가격 오름차순
     */
    public function activePrices(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        try {
            $this->cache = $this->repository->listActive();
        } catch (Throwable $e) {
            error_log('[food-price] ' . $e->getMessage());
            $this->cache = [];
        }

        return $this->cache;
    }
}
