<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\HolidaySettings;
use PDO;
use RuntimeException;

final class PublicHolidayRepository
{
    private const SETTING_PREFIX = 'holiday.';

    /**
     * 같은 날 공휴일이 겹치면(예: 어린이날·부처님오신날) 이름을 이어 붙인다.
     *
     * @return array<string, string> 날짜(Y-m-d) => 공휴일 이름
     */
    public function namesBetween(string $from, string $to): array
    {
        $rows = Database::fetchAll(
            'SELECT holiday_date, name FROM public_holidays WHERE holiday_date BETWEEN :from AND :to ORDER BY holiday_date, id',
            ['from' => $from, 'to' => $to]
        );
        $result = [];

        foreach ($rows as $row) {
            $date = (string)$row['holiday_date'];
            $result[$date] = isset($result[$date]) ? $result[$date] . ' · ' . $row['name'] : (string)$row['name'];
        }

        return $result;
    }

    /**
     * @return array{status: string, synced_at: string}|null
     */
    public function findSync(int $year): ?array
    {
        $row = Database::fetchOne('SELECT status, synced_at FROM public_holiday_syncs WHERE sync_year = :year', ['year' => $year]);

        return $row === null ? null : ['status' => (string)$row['status'], 'synced_at' => (string)$row['synced_at']];
    }

    /**
     * 임시공휴일 추가·취소를 반영하려고 연도 단위로 통째로 바꾼다.
     *
     * @param array<int, array{date: string, name: string}> $items
     */
    public function replaceYear(PDO $pdo, int $year, array $items): void
    {
        $pdo->prepare('DELETE FROM public_holidays WHERE source_year = :year')->execute(['year' => $year]);
        $insert = $pdo->prepare('INSERT IGNORE INTO public_holidays (holiday_date, name, source_year) VALUES (:date, :name, :year)');

        foreach ($items as $item) {
            $insert->execute(['date' => $item['date'], 'name' => $item['name'], 'year' => $year]);
        }
    }

    public function saveSync(PDO $pdo, int $year, string $status, int $count, ?string $message): void
    {
        $pdo->prepare(
            'INSERT INTO public_holiday_syncs (sync_year, status, item_count, message, synced_at) VALUES (:year, :status, :count, :message, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), item_count = VALUES(item_count), message = VALUES(message), synced_at = VALUES(synced_at)'
        )->execute(['year' => $year, 'status' => $status, 'count' => $count, 'message' => $message]);
    }

    public function settings(): HolidaySettings
    {
        $rows = Database::fetchAll('SELECT setting_key, setting_value FROM app_settings WHERE setting_key LIKE :prefix', ['prefix' => self::SETTING_PREFIX . '%']);
        $values = array_column($rows, 'setting_value', 'setting_key');

        return new HolidaySettings(
            $this->required($values, 'api_url'),
            (int)$this->required($values, 'refresh_days'),
            (int)$this->required($values, 'retry_minutes'),
            (int)$this->required($values, 'timeout_seconds')
        );
    }

    /**
     * @param array<string, string> $values
     */
    private function required(array $values, string $key): string
    {
        $value = $values[self::SETTING_PREFIX . $key] ?? null;

        if ($value === null || $value === '') {
            throw new RuntimeException('공휴일 설정이 없습니다: ' . self::SETTING_PREFIX . $key);
        }

        return (string)$value;
    }
}
