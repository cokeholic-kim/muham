<?php
declare(strict_types=1);

namespace App\Services;

use App\Dto\HolidaySettings;
use RuntimeException;

/**
 * 공공데이터포털 한국천문연구원 특일 정보(getRestDeInfo) 클라이언트.
 */
final class HolidayApiClient
{
    private const SUCCESS_CODE = '00';
    private const ROWS_PER_YEAR = 100;
    private const HOLIDAY_FLAG = 'Y';
    private const SNIPPET_LENGTH = 200;

    /**
     * @return array<int, array{date: string, name: string}>
     */
    public function fetchYear(HolidaySettings $settings, string $serviceKey, int $year): array
    {
        $query = http_build_query([
            'serviceKey' => $serviceKey,
            'solYear' => (string)$year,
            'numOfRows' => self::ROWS_PER_YEAR,
            '_type' => 'json',
        ]);

        return $this->parse($this->request($settings->apiUrl . '?' . $query, $settings->timeoutSeconds));
    }

    private function request(string $url, int $timeoutSeconds): string
    {
        $curl = curl_init($url);

        if ($curl === false) {
            throw new RuntimeException('공휴일 API 연결을 준비하지 못했습니다.');
        }

        $this->configure($curl, $timeoutSeconds);
        $body = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($body === false || $status !== 200) {
            throw new RuntimeException(sprintf('공휴일 API 호출 실패(HTTP %d) %s', $status, $error));
        }

        return (string)$body;
    }

    private function configure(\CurlHandle $curl, int $timeoutSeconds): void
    {
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
    }

    /**
     * @return array<int, array{date: string, name: string}>
     */
    private function parse(string $body): array
    {
        $json = json_decode($body, true);
        $resultCode = is_array($json) ? (string)($json['response']['header']['resultCode'] ?? '') : '';

        if ($resultCode !== self::SUCCESS_CODE) {
            throw new RuntimeException('공휴일 API 응답 오류: ' . mb_substr(strip_tags($body), 0, self::SNIPPET_LENGTH));
        }

        return $this->holidayItems($json['response']['body']['items']['item'] ?? []);
    }

    /**
     * 결과가 한 건이면 item이 배열이 아닌 객체로 오므로 목록으로 맞춘다.
     *
     * @return array<int, array{date: string, name: string}>
     */
    private function holidayItems(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $list = array_is_list($items) ? $items : [$items];
        $result = [];

        foreach ($list as $item) {
            if (is_array($item) && ($item['isHoliday'] ?? '') === self::HOLIDAY_FLAG) {
                $result[] = ['date' => $this->toDate((string)($item['locdate'] ?? '')), 'name' => trim((string)($item['dateName'] ?? ''))];
            }
        }

        return $result;
    }

    private function toDate(string $locdate): string
    {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $locdate, $matches) !== 1) {
            throw new RuntimeException('공휴일 날짜 형식이 올바르지 않습니다: ' . $locdate);
        }

        return sprintf('%s-%s-%s', $matches[1], $matches[2], $matches[3]);
    }
}
