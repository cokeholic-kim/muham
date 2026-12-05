<?php
declare(strict_types=1);

namespace App\Dto;

use InvalidArgumentException;

/**
 * 출근 미터기 꾸미기 설정: 테마 1개와 요소별 표시 여부.
 */
final class MeterPreference
{
    public const DEFAULT_THEME = 'classic';

    /** 테마 키 => 이름 */
    public const THEMES = [
        'classic' => '클래식 앰버',
        'led' => '초록 LED',
        'neon' => '네온 보라',
        'paper' => '라이트',
    ];

    /** 요소 키 => [DB 컬럼, 이름] */
    public const ELEMENTS = [
        'horse' => ['show_horse', '달리는 말'],
        'elapsed' => ['show_elapsed', '경과 시간'],
        'amount' => ['show_amount', '예상 금액'],
        'food' => ['show_food', '외식 환산'],
        'startedAt' => ['show_started_at', '출근 시각'],
        'workplace' => ['show_workplace', '근무지 이름'],
        'wage' => ['show_wage', '시급 안내'],
    ];

    /**
     * @param array<string, bool> $visible 요소 키 => 표시 여부
     */
    public function __construct(
        public readonly string $theme,
        public readonly array $visible
    ) {
    }

    public static function defaults(): self
    {
        return new self(self::DEFAULT_THEME, array_fill_keys(array_keys(self::ELEMENTS), true));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $visible = [];

        foreach (self::ELEMENTS as $key => [$column]) {
            $visible[$key] = (int)($row[$column] ?? 1) === 1;
        }

        $theme = (string)($row['theme'] ?? self::DEFAULT_THEME);

        return new self(isset(self::THEMES[$theme]) ? $theme : self::DEFAULT_THEME, $visible);
    }

    /**
     * 꾸미기 화면 입력: 체크하지 않은 요소는 값이 오지 않으므로 꺼진 것으로 본다.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromInput(array $payload): self
    {
        $theme = (string)($payload['theme'] ?? '');

        if (!isset(self::THEMES[$theme])) {
            throw new InvalidArgumentException('미터기 테마를 다시 선택해 주세요.');
        }

        $selected = is_array($payload['elements'] ?? null) ? $payload['elements'] : [];
        $visible = [];

        foreach (array_keys(self::ELEMENTS) as $key) {
            $visible[$key] = in_array($key, $selected, true);
        }

        return new self($theme, $visible);
    }

    public function shows(string $element): bool
    {
        return $this->visible[$element] ?? true;
    }

    /**
     * @return array<string, int|string> DB 컬럼 => 값
     */
    public function toRow(): array
    {
        $row = ['theme' => $this->theme];

        foreach (self::ELEMENTS as $key => [$column]) {
            $row[$column] = $this->shows($key) ? 1 : 0;
        }

        return $row;
    }
}
