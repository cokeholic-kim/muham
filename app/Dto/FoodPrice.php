<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 외식 메뉴 1개의 기준 가격(한국소비자원 참가격 외식비).
 */
final class FoodPrice
{
    public function __construct(
        public readonly string $name,
        public readonly string $unit,
        public readonly string $emoji,
        public readonly int $price,
        public readonly string $region,
        public readonly string $referenceMonth,
        public readonly string $source
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (string)$row['name'],
            (string)$row['unit'],
            (string)$row['emoji'],
            (int)$row['price'],
            (string)$row['region'],
            (string)$row['reference_month'],
            (string)$row['source']
        );
    }

    /**
     * 출근 미터기 스크립트에 넘길 값만 추린다.
     *
     * @return array{name: string, unit: string, emoji: string, price: int}
     */
    public function toClientArray(): array
    {
        return ['name' => $this->name, 'unit' => $this->unit, 'emoji' => $this->emoji, 'price' => $this->price];
    }

    public function sourceLabel(): string
    {
        return sprintf('%s %s 평균(%s 기준)', $this->source, $this->region, $this->referenceMonth);
    }
}
