<?php
declare(strict_types=1);

namespace App\Views;

use DateTimeImmutable;

/**
 * 월 달력(월요일 시작). 날짜를 누르면 기록이 있는 날은 그날 조회, 없는 날은 입력 화면으로 이동한다.
 */
final class WorkCalendarView
{
    private const WEEKDAY_LABELS = ['월', '화', '수', '목', '금', '토', '일'];
    private const DAYS_PER_WEEK = 7;

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    public function page(DateTimeImmutable $month, array $entries, string $payrollPanel): string
    {
        $minutesByDate = $this->minutesByDate($entries);

        return sprintf(
            '%s
            <section class="border rounded-2 bg-white p-2 p-sm-3 mb-3">
                <table class="table table-bordered mb-0 work-calendar" style="table-layout:fixed">
                    <thead><tr>%s</tr></thead>
                    <tbody>%s</tbody>
                </table>
                <p class="small text-secondary mt-2 mb-0">근무 %d일 · 실근무 %s · 날짜를 누르면 그날 기록을 보거나 새로 입력합니다.</p>
            </section>
            %s',
            $this->header($month),
            $this->weekdayHeader(),
            $this->weeks($month, $minutesByDate),
            count($minutesByDate),
            $this->h($this->formatMinutes(array_sum($minutesByDate))),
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
     */
    private function weeks(DateTimeImmutable $month, array $minutesByDate): string
    {
        $cursor = $month->modify('monday this week');
        $end = $month->modify('last day of this month')->modify('sunday this week');
        $html = '';

        while ($cursor <= $end) {
            $html .= '<tr>' . $this->weekCells($cursor, $month, $minutesByDate) . '</tr>';
            $cursor = $cursor->modify('+' . self::DAYS_PER_WEEK . ' days');
        }

        return $html;
    }

    /**
     * @param array<string, int> $minutesByDate
     */
    private function weekCells(DateTimeImmutable $weekStart, DateTimeImmutable $month, array $minutesByDate): string
    {
        $html = '';

        for ($offset = 0; $offset < self::DAYS_PER_WEEK; $offset++) {
            $day = $weekStart->modify('+' . $offset . ' days');
            $html .= $day->format('Y-m') === $month->format('Y-m')
                ? $this->dayCell($day, $offset, $minutesByDate[$day->format('Y-m-d')] ?? null)
                : '<td class="bg-light"></td>';
        }

        return $html;
    }

    private function dayCell(DateTimeImmutable $day, int $weekdayIndex, ?int $minutes): string
    {
        $date = $day->format('Y-m-d');
        $isToday = $date === date('Y-m-d');
        $href = $minutes === null
            ? '/work-entries/create?date=' . rawurlencode($date)
            : '/work-entries/search?from=' . rawurlencode($date) . '&to=' . rawurlencode($date);

        return sprintf(
            '<td class="p-0 %s" style="height:64px"><a class="d-flex flex-column h-100 p-1 p-sm-2 text-decoration-none text-body" href="%s" aria-label="%s">
                <span class="small fw-semibold %s">%s</span>%s
            </a></td>',
            $isToday ? 'table-primary' : '',
            $this->h($href),
            $this->h($date . ($minutes === null ? ' 근무 입력' : ' 근무 보기')),
            $this->weekdayClass($weekdayIndex),
            $day->format('j'),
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
