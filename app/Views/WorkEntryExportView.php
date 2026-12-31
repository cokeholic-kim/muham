<?php
declare(strict_types=1);

namespace App\Views;

use DateTimeImmutable;

/**
 * 근무 기록 내보내기: 엑셀용 CSV와 인쇄용 근무확인서.
 */
final class WorkEntryExportView
{
    private const WEEKDAYS = ['', '월', '화', '수', '목', '금', '토', '일'];
    private const CSV_HEADER = ['근무일', '요일', '시작', '종료', '휴게(분)', '실근무(분)', '실근무(시간)', '메모', '근무지'];
    /** 엑셀에서 한글이 깨지지 않도록 붙이는 UTF-8 BOM */
    private const UTF8_BOM = "\xEF\xBB\xBF";
    /** 엑셀 수식으로 해석될 수 있는 첫 글자 (CSV 수식 주입 방지) */
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param array<int, array<string, mixed>> $entries
     * @param array<int, string> $workplaceNames 근무지 ID => 이름
     */
    public function csv(array $entries, array $workplaceNames): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::CSV_HEADER, ',', '"', '');

        foreach ($entries as $entry) {
            $row = [...$this->csvRow($entry), $workplaceNames[(int)($entry['workplace_id'] ?? 0)] ?? (string)reset($workplaceNames)];
            fputcsv($handle, array_map(fn (string $value): string => $this->csvSafe($value), $row), ',', '"', '');
        }

        rewind($handle);
        $content = (string)stream_get_contents($handle);
        fclose($handle);

        return self::UTF8_BOM . $content;
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, mixed> $summary
     */
    public function printPage(string $workerName, string $from, string $to, array $entries, array $summary): string
    {
        return sprintf(
            '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
            <title>근무확인서 %1$s ~ %2$s</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>body{background:#fff}.sheet{max-width:820px}.entry-table td:last-child{overflow-wrap:anywhere}@media screen and (max-width:575.98px){.entry-table{font-size:.8rem}.entry-table th,.entry-table td{white-space:nowrap}.entry-table td:last-child{white-space:normal;min-width:8rem}}@media print{.table-responsive{overflow:visible}}.sign-box{min-width:160px;border-bottom:1px solid #000;display:inline-block;height:2rem}@media print{.no-print{display:none!important}.sheet{max-width:none}@page{size:A4;margin:16mm}}</style>
            </head><body><div class="container sheet py-4">
            %3$s
            <h1 class="h3 text-center mb-4">근 무 확 인 서</h1>
            <table class="table table-bordered table-sm mb-3"><tbody>
                <tr><th class="table-light" style="width:20%%">성명</th><td>%4$s</td><th class="table-light" style="width:20%%">기간</th><td>%1$s ~ %2$s</td></tr>
                <tr><th class="table-light">근무일수</th><td>%5$d일</td><th class="table-light">총 실근무</th><td>%6$s</td></tr>
            </tbody></table>
            <div class="table-responsive"><table class="entry-table table table-bordered table-sm align-middle"><thead class="table-light"><tr><th>근무일</th><th>요일</th><th>시작</th><th>종료</th><th>휴게</th><th>실근무</th><th>메모</th></tr></thead><tbody>%7$s</tbody></table></div>
            <p class="mt-4">위와 같이 근무하였음을 확인합니다.</p>
            <p class="text-end">%8$s</p>
            <div class="d-flex justify-content-end gap-5 mt-4"><div>근로자 <span class="sign-box"></span> (서명)</div><div>사업주 <span class="sign-box"></span> (서명)</div></div>
            </div></body></html>',
            $this->h($from),
            $this->h($to),
            $this->printToolbar($from, $to),
            $this->h($workerName),
            (int)($summary['total_work_days'] ?? 0),
            $this->h($this->formatMinutes((int)($summary['work_minutes'] ?? 0))),
            $this->printRows($entries),
            $this->h((new DateTimeImmutable())->format('Y년 n월 j일'))
        );
    }

    private function printToolbar(string $from, string $to): string
    {
        return sprintf(
            '<div class="no-print d-flex justify-content-between gap-2 mb-4">
                <a class="btn btn-outline-secondary" href="/work-entries/search?from=%s&amp;to=%s">조회 화면으로</a>
                <button class="btn btn-primary" type="button" onclick="window.print()">인쇄 / PDF 저장</button>
            </div>',
            rawurlencode($from),
            rawurlencode($to)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    private function printRows(array $entries): string
    {
        if ($entries === []) {
            return '<tr><td colspan="7" class="text-center text-secondary">근무 기록이 없습니다.</td></tr>';
        }

        $html = '';

        foreach ($entries as $entry) {
            [$date, $weekday, $start, $end, $break, , $hours, $memo] = $this->csvRow($entry);
            $html .= sprintf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s분</td><td>%s</td><td>%s</td></tr>',
                $this->h($date), $this->h($weekday), $this->h($start), $this->h($end), $this->h($break), $this->h($hours), $this->h($memo)
            );
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<int, string>
     */
    private function csvRow(array $entry): array
    {
        $date = (string)$entry['work_date'];
        $minutes = (int)$entry['work_minutes'];

        return [
            $date,
            self::WEEKDAYS[(int)(new DateTimeImmutable($date))->format('N')],
            $this->timeLabel((string)$entry['start_at'], $date),
            $this->timeLabel((string)$entry['end_at'], $date),
            (string)(int)$entry['break_minutes'],
            (string)$minutes,
            $this->formatMinutes($minutes),
            (string)($entry['memo'] ?? ''),
        ];
    }

    /**
     * 근무일과 다른 날짜(자정 넘김)는 날짜를 함께 표시한다.
     */
    private function timeLabel(string $dateTime, string $workDate): string
    {
        $time = substr($dateTime, 11, 5);

        return substr($dateTime, 0, 10) === $workDate ? $time : substr($dateTime, 5, 5) . ' ' . $time;
    }

    private function csvSafe(string $value): string
    {
        return $value !== '' && in_array($value[0], self::FORMULA_PREFIXES, true) ? "'" . $value : $value;
    }

    private function formatMinutes(int $minutes): string
    {
        return sprintf('%d시간 %02d분', intdiv($minutes, 60), $minutes % 60);
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
