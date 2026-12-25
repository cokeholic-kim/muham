<?php
declare(strict_types=1);

namespace App\Views;

/**
 * 근무 기록 목록과 홈·조회 화면. 기록을 누르면 수정 화면으로 간다(삭제는 수정 화면 안에 있다).
 */
final class WorkEntryListView
{
    private const WEEKDAYS = ['일', '월', '화', '수', '목', '금', '토'];
    private const WEEKDAY_CLASSES = [0 => 'is-sun', 6 => 'is-sat'];

    /**
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, mixed> $summary
     */
    public function homePage(string $clockPanel, string $payrollPanel, array $entries, array $summary): string
    {
        return sprintf(
            '<h1 class="visually-hidden">근무 기록</h1>%s%s
            <section class="panel mb-3">
                <div class="d-flex justify-content-between align-items-center gap-3 px-3 py-2">
                    <div><h2 class="h5 mb-0">최근 근무</h2><p class="text-secondary small mb-0">이번 달 %d일, %s</p></div>
                    <a class="btn btn-sm btn-outline-primary" href="/work-entries/search">이번 달 전체</a>
                </div>
                <div class="border-top">%s</div>
            </section>',
            $clockPanel,
            $payrollPanel,
            (int)($summary['total_work_days'] ?? 0),
            $this->duration((int)($summary['work_minutes'] ?? 0)),
            $this->rows($entries, AppLayoutView::HOME_PATH)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    public function rows(array $entries, string $returnTo): string
    {
        if ($entries === []) {
            return '<div class="text-center p-4"><p class="text-secondary mb-3">이 기간에 저장된 근무가 없습니다.</p><a class="btn btn-primary" href="/work-entries/create">근무시간 입력</a></div>';
        }

        $items = implode('', array_map(fn (array $entry): string => '<li>' . $this->row($entry, $returnTo) . '</li>', $entries));

        return '<ul class="entry-list">' . $items . '</ul>';
    }

    /**
     * @param array<string, mixed> $summary
     */
    public function summary(array $summary): string
    {
        return sprintf(
            '<div class="pay-net">%s</div><dl class="pay-lines mb-0"><div><dt>근무일</dt><dd>%d일</dd></div><div><dt>기록</dt><dd>%d건</dd></div><div><dt>휴게</dt><dd>%s</dd></div><div><dt>휴게 포함</dt><dd>%s</dd></div></dl>',
            $this->duration((int)$summary['work_minutes']),
            (int)$summary['total_work_days'],
            (int)$summary['total_entries'],
            $this->duration((int)$summary['break_minutes']),
            $this->duration((int)$summary['gross_minutes'])
        );
    }

    /**
     * 수정 화면 아래의 삭제 버튼. 어떤 기록을 지우는지 확인 창에 다시 보여 준다.
     *
     * @param array<string, mixed> $entry
     */
    public function deleteForm(array $entry, string $returnTo, string $csrfInput): string
    {
        $question = sprintf('%s %s 근무를 삭제할까요? 삭제하면 목록과 급여 계산에서 빠집니다.', $this->dateText($entry), $this->timeText($entry));

        return sprintf(
            '<form class="mt-3" method="post" action="/work-entries/%d/delete" data-question="%s" onsubmit="return confirm(this.dataset.question)">%s<input type="hidden" name="returnTo" value="%s"><button class="btn btn-outline-danger" type="submit">이 근무 삭제</button></form>',
            (int)$entry['id'],
            $this->h($question),
            $csrfInput,
            $this->h($returnTo)
        );
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function title(array $entry): string
    {
        return $this->dateText($entry) . ' ' . $this->timeText($entry);
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function row(array $entry, string $returnTo): string
    {
        $timestamp = strtotime((string)$entry['work_date']) ?: 0;
        $weekday = (int)date('w', $timestamp);
        $break = (int)$entry['break_minutes'];

        return sprintf(
            '<a class="entry-row" href="/work-entries/%d/edit?returnTo=%s"><span class="entry-date">%s <span class="%s">%s</span></span><span class="entry-time">%s</span><span class="entry-note">%s</span><span class="entry-hours">%s%s</span></a>',
            (int)$entry['id'],
            rawurlencode($returnTo),
            date('n/j', $timestamp),
            self::WEEKDAY_CLASSES[$weekday] ?? '',
            self::WEEKDAYS[$weekday],
            $this->h($this->timeText($entry)),
            $this->h($this->note($entry)),
            $this->duration((int)$entry['work_minutes']),
            $break > 0 ? sprintf('<small>휴게 %d분</small>', $break) : ''
        );
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function dateText(array $entry): string
    {
        $timestamp = strtotime((string)$entry['work_date']) ?: 0;

        return date('n/j', $timestamp) . ' ' . self::WEEKDAYS[(int)date('w', $timestamp)];
    }

    /**
     * 자정을 넘겨 끝난 근무는 종료 시각 앞에 '다음 날'을 붙인다.
     *
     * @param array<string, mixed> $entry
     */
    private function timeText(array $entry): string
    {
        $start = (string)$entry['start_at'];
        $end = (string)$entry['end_at'];
        $nextDay = substr($start, 0, 10) === substr($end, 0, 10) ? '' : '다음 날 ';

        return substr($start, 11, 5) . ' ~ ' . $nextDay . substr($end, 11, 5);
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function note(array $entry): string
    {
        $memo = trim((string)($entry['plain_memo'] ?? $entry['memo'] ?? ''));

        return implode(', ', array_filter([(string)($entry['workplace_label'] ?? ''), $memo], static fn (string $part): bool => $part !== ''));
    }

    private function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        if ($rest === 0) {
            return $hours . '시간';
        }

        return $hours === 0 ? $rest . '분' : sprintf('%d시간 %d분', $hours, $rest);
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
