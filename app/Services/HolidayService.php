<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\Database\Database;
use App\Dto\HolidaySettings;
use App\Repositories\PublicHolidayRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * 공휴일 조회. 필요한 연도의 캐시가 오래됐으면 API에서 다시 받아 저장한다.
 * 공휴일은 부가 정보이므로 API·DB 오류가 나도 화면과 급여 계산을 막지 않고 빈 값으로 처리한다.
 */
final class HolidayService
{
    private const API_KEY_ENV = 'HOLIDAY_API_KEY';
    private const STATUS_SUCCESS = 'success';
    private const STATUS_FAILED = 'failed';
    private const MESSAGE_LENGTH = 255;

    public function __construct(
        private readonly PublicHolidayRepository $repository,
        private readonly HolidayApiClient $apiClient
    ) {
    }

    /**
     * @return array<string, string> 날짜(Y-m-d) => 공휴일 이름
     */
    public function namesBetween(string $from, string $to): array
    {
        try {
            $this->refreshYears((int)substr($from, 0, 4), (int)substr($to, 0, 4));

            return $this->repository->namesBetween($from, $to);
        } catch (Throwable $e) {
            error_log('[holiday] ' . $e->getMessage());

            return [];
        }
    }

    private function refreshYears(int $fromYear, int $toYear): void
    {
        $serviceKey = Env::get(self::API_KEY_ENV);

        if ($serviceKey === '') {
            return;
        }

        $settings = $this->repository->settings();

        for ($year = $fromYear; $year <= $toYear; $year++) {
            if ($this->needsRefresh($settings, $year)) {
                $this->syncYear($settings, $serviceKey, $year);
            }
        }
    }

    private function needsRefresh(HolidaySettings $settings, int $year): bool
    {
        $sync = $this->repository->findSync($year);

        if ($sync === null) {
            return true;
        }

        $wait = $sync['status'] === self::STATUS_SUCCESS
            ? sprintf('+%d days', $settings->refreshDays)
            : sprintf('+%d minutes', $settings->retryMinutes);

        return (new DateTimeImmutable($sync['synced_at']))->modify($wait) <= new DateTimeImmutable();
    }

    private function syncYear(HolidaySettings $settings, string $serviceKey, int $year): void
    {
        try {
            $items = $this->apiClient->fetchYear($settings, $serviceKey, $year);
            Database::transaction(function (PDO $pdo) use ($year, $items): void {
                $this->repository->replaceYear($pdo, $year, $items);
                $this->repository->saveSync($pdo, $year, self::STATUS_SUCCESS, count($items), null);
            });
        } catch (Throwable $e) {
            // 실패도 기록해 두어야 재시도 간격 동안 매 요청마다 API를 부르지 않는다
            error_log('[holiday] ' . $year . ' 동기화 실패: ' . $e->getMessage());
            $this->repository->saveSync(Database::connection(), $year, self::STATUS_FAILED, 0, mb_substr($e->getMessage(), 0, self::MESSAGE_LENGTH));
        }
    }
}
