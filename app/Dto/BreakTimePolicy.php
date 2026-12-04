<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 법정 휴게시간 기준. 근무 구간(시작~종료)에서 휴게를 뺀 실근무가 기준 이상이면 해당 휴게시간을 부여한다.
 */
final class BreakTimePolicy
{
    /** @var array<int, array{threshold: int, break: int}> 휴게시간이 긴 규칙부터 정렬 */
    private readonly array $rules;

    /**
     * @param array<int, array{threshold: int, break: int}> $rules
     */
    public function __construct(array $rules)
    {
        usort($rules, fn (array $a, array $b): int => $b['break'] <=> $a['break']);
        $this->rules = array_values($rules);
    }

    public function suggestedBreak(int $spanMinutes): int
    {
        foreach ($this->rules as $rule) {
            if ($spanMinutes - $rule['break'] >= $rule['threshold']) {
                return $rule['break'];
            }
        }

        return 0;
    }

    /**
     * 화면의 자동 계산 스크립트가 같은 규칙을 쓰도록 JSON으로 내보낸다.
     */
    public function toJson(): string
    {
        return (string)json_encode($this->rules, JSON_THROW_ON_ERROR);
    }
}
