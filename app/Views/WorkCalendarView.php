<?php
declare(strict_types=1);

namespace App\Views;

use DateTimeImmutable;

/**
 * 월 달력(월요일 시작). 날짜를 누르면 기록이 있는 날은 그날 조회, 없는 날은 입력 화면으로 이동한다.
 * 공휴일은 빨간 날짜와 이름으로 표시한다.
 */
final class WorkCalendarView
{
    private const WEEKDAY_LABELS = ['월', '화', '수', '목', '금', '토', '일'];
    private const DAYS_PER_WEEK = 7;
    private const HOLIDAY_CLASS = 'text-danger';

    /**
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, string> $holidays 날짜(Y-m-d) => 공휴일 이름
     */
    public function page(DateTimeImmutable $month, array $entries, string $payrollPanel, array $holidays = []): string
    {
        $minutesByDate = $this->minutesByDate($entries);

        return sprintf(
            '%s
            <section class="border rounded-2 bg-white p-2 p-sm-3 mb-3">
                <table class="table table-bordered mb-0 work-calendar" style="table-layout:fixed">
                    <thead><tr>%s</tr></thead>
                    <tbody>%s</tbody>
                </table>
                <p class="small text-secondary mt-2 mb-0">근무 %d일 · 실근무 %s%s · 날짜를 누르면 그날 기록을 보거나 새로 입력합니다.</p>
            </section>
            %s',
            $this->header($month),
            $this->weekdayHeader(),
            $this->weeks($month, $minutesByDate, $holidays),
            count($minutesByDate),
            $this->h($this->formatMinutes(array_sum($minutesByDate))),
            $this->holidayWorkSummary($minutesByDate, $holidays),
            $payrollPanel
        );
    }

    private function header(DateTimeImmutable $month): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-center gap-3 mb-3 flex-wrap">
                <h1 class="h3 mb-0">%s</h1>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" href="%s" aria-label="이전 달">&lt;</a>
                    <a class="btn btn-outline-secondary" href="/work-entries/calendar">이번 달</a>
                    <a class="btn btn-outline-secondary" href="%s" aria-label="다음 달">&gt;</a>
                    <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
                </div>
            </div>',
            $this->h($month->format('Y년 n월')),
            $this->h($this->monthPath($month->modify('-1 month'))),
            $this->h($this->monthPath($month->modify('+1 month')))
        );
    }

    private function weekdayHeader(): string
    {
        $html = '';

        foreach (self::WEEKDAY_LABELS as $index => $label) {
            $html .= sprintf('<th class="text-center small %s">%s</th>', $this->weekdayClass($index), $this->h($label));
        }

        return $html;
    }

    /**
     * @param array<string, int> $minutesByDate
     * @param array<string, string> $holidays
     */
    private function weeks(DateTimeImmutable $month, array $minutesByDate, array $holidays): string
    {
        $cursor = $month->modify('monday this week');
        $end = $month->modify('last day of this month')->modify('sunday this week');
        $html = '';

        while ($cursor <= $end) {
            $html .= '<tr>' . $this->weekCells($cursor, $month, $minutesByDate, $holidays) . '</tr>';
            $cursor = $cursor->modify('+' . self::DAYS_PER_WEEK . ' days');
        }

        return $html;
    }

    /**
     * @param array<string, int> $minutesByDate
     * @param array<string, string> $holidays
     */
    private function weekCells(DateTimeImmutable $weekStart, DateTimeImmutable $month, array $minutesByDate, array $holidays): string
    {
        $html = '';

        for ($offset = 0; $offset < self::DAYS_PER_WEEK; $offset++) {
            $day = $weekStart->modify('+' . $offset . ' days');
            $html .= $day->format('Y-m') === $month->format('Y-m')
                ? $this->dayCell($day, $offset, $minutesByDate[$day->format('Y-m-d')] ?? null, $holidays[$day->format('Y-m-d')] ?? null)
                : '<td class="bg-light"></td>';
        }

        return $html;
    }

    private function dayCell(DateTimeImmutable $day, int $weekdayIndex, ?int $minutes, ?string $holidayName): string
    {
        $date = $day->format('Y-m-d');
        $isToday = $date === date('Y-m-d');
        $href = $minutes === null
            ? '/work-entries/create?date=' . rawurlencode($date)
            : '/work-entries/search?from=' . rawurlencode($date) . '&to=' . rawurlencode($date);

        return sprintf(
            '<td class="p-0 %s" style="height:64px"><a class="d-flex flex-column h-100 p-1 p-sm-2 text-decoration-none text-body" href="%s" aria-label="%s">
                <span class="small fw-semibold %s">%s</span>%s%s
            </a></td>',
            $isToday ? 'table-primary' : '',
            $this->h($href),
            $this->h($date . ($holidayName === null ? '' : ' ' . $holidayName) . ($minutes === null ? ' 근무 입력' : ' 근무 보기')),
            $holidayName === null ? $this->weekdayClass($weekdayIndex) : self::HOLIDAY_CLASS,
            $day->format('j'),
            $this->holidayLabel($holidayName),
            $minutes === null ? '' : sprintf('<span class="badge text-bg-success mt-auto align-self-start" style="font-size:.68rem;padding:.25em .35em">%s</span>', $this->h($this->formatHours($minutes)))
        );
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array<string, int>
     */
    private function minutesByDate(array $entries): array
    {
        $result = [];

        foreach ($entries as $entry) {
            $date = (string)$entry['work_date'];
            $result[$date] = ($result[$date] ?? 0) + (int)$entry['work_minutes'];
        }

        return $result;
    }

    private function holidayLabel(?string $holidayName): string
    {
        if ($holidayName === null) {
            return '';
        }

        return sprintf('<span class="text-danger text-truncate lh-sm" style="font-size:.62rem" title="%1$s">%1$s</span>', $this->h($holidayName));
    }

    /**
     * 공휴일에 근무한 날을 따로 알려 준다(5인 이상 사업장이면 휴일근로 가산 대상).
     *
     * @param array<string, int> $minutesByDate
     * @param array<string, string> $holidays
     */
    private function holidayWorkSummary(array $minutesByDate, array $holidays): string
    {
        $workedHolidays = array_intersect_key($minutesByDate, $holidays);

        if ($workedHolidays === []) {
            return '';
        }

        return sprintf(' · <span class="text-danger">공휴일 근무 %d일(%s)</span>', count($workedHolidays), $this->h($this->formatMinutes(array_sum($workedHolidays))));
    }

    private function weekdayClass(int $index): string
    {
        return match ($index) {
            5 => 'text-primary',
            6 => 'text-danger',
            default => '',
        };
    }

    private function monthPath(DateTimeImmutable $month): string
    {
        return '/work-entries/calendar?month=' . rawurlencode($month->format('Y-m'));
    }

    private function formatHours(int $minutes): string
    {
        return $minutes % 60 === 0 ? sprintf('%d시간', intdiv($minutes, 60)) : sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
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
