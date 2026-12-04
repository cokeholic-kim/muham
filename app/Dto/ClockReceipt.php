<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 퇴근 직후 한 번 보여 주는 오늘 근무 정산(기본급 기준 참고 금액).
 */
final class ClockReceipt
{
    public function __construct(
        public readonly string $startTime,
        public readonly string $endTime,
        public readonly int $breakMinutes,
        public readonly int $workMinutes,
        public readonly int $hourlyWage,
        public readonly ?int $workplaceId
    ) {
    }

    /**
     * @param array<string, mixed> $entry 저장된 근무 기록
     */
    public static function fromEntry(array $entry, int $hourlyWage): self
    {
        $workplaceId = $entry['workplace_id'] ?? null;

        return new self(
            substr((string)$entry['start_at'], 11, 5),
            substr((string)$entry['end_at'], 11, 5),
            (int)$entry['break_minutes'],
            (int)$entry['work_minutes'],
            $hourlyWage,
            $workplaceId === null ? null : (int)$workplaceId
        );
    }

    /**
     * @param array<string, mixed> $data 세션에 저장했던 값
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string)($data['startTime'] ?? ''),
            (string)($data['endTime'] ?? ''),
            (int)($data['breakMinutes'] ?? 0),
            (int)($data['workMinutes'] ?? 0),
            (int)($data['hourlyWage'] ?? 0),
            isset($data['workplaceId']) ? (int)$data['workplaceId'] : null
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function amount(): int
    {
        return intdiv($this->workMinutes * $this->hourlyWage, 60);
    }
}
