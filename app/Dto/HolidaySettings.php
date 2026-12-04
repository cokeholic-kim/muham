<?php
declare(strict_types=1);

namespace App\Dto;

/**
 * 공휴일 API 호출·캐시 설정(app_settings의 holiday.* 값).
 */
final class HolidaySettings
{
    public function __construct(
        public readonly string $apiUrl,
        public readonly int $refreshDays,
        public readonly int $retryMinutes,
        public readonly int $timeoutSeconds
    ) {
    }
}
