<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 금액을 외식 메뉴 개수로 바꾼 결과(예: 자장면 3.2그릇).
 */
final class FoodEquivalent
{
    private const DECIMAL_SCALE = 10;

    public function __construct(
        public readonly FoodPrice $food,
        public readonly float $count
    ) {
    }

    /**
     * 살 수 있는 메뉴 중 가장 비싼 메뉴로 환산하고, 아무것도 못 사면 가장 싼 메뉴의 소수 개수로 보여 준다.
     * 출근 미터기 스크립트도 같은 규칙을 쓴다.
     *
     * @param array<int, FoodPrice> $prices 가격 오름차순
     */
    public static function pick(int $amount, array $prices): ?self
    {
        if ($amount <= 0 || $prices === []) {
            return null;
        }

        $chosen = $prices[0];

        foreach ($prices as $price) {
            if ($price->price > 0 && $price->price <= $amount) {
                $chosen = $price;
            }
        }

        return $chosen->price > 0 ? new self($chosen, floor($amount / $chosen->price * self::DECIMAL_SCALE) / self::DECIMAL_SCALE) : null;
    }

    public function label(): string
    {
        return sprintf('%s %s %s%s', $this->food->emoji, $this->food->name, rtrim(rtrim(number_format($this->count, 1), '0'), '.'), $this->food->unit);
    }
}
