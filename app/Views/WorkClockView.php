<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\WorkClock;
use DateTimeImmutable;

final class WorkClockView
{
    private const BASE_PATH = '/work-clock';

    /**
     * @param string $workplaceField 근무지 선택 상자(근무지 1곳이면 숨은 값)
     * @param array<int, string> $workplaceNames 근무지 ID => 이름
     */
    public function panel(?WorkClock $clock, string $csrfInput, string $workplaceField, array $workplaceNames): string
    {
        if ($clock === null) {
            return $this->idlePanel($csrfInput, $workplaceField);
        }

        $workplaceLabel = count($workplaceNames) > 1 ? ($workplaceNames[(int)$clock->workplaceId] ?? '') : '';

        return $this->runningPanel($clock, $csrfInput, $workplaceLabel);
    }

    private function idlePanel(string $csrfInput, string $workplaceField): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3 d-flex justify-content-between align-items-center gap-3 flex-wrap" aria-label="출퇴근">
                <div><h2 class="h5 mb-1">출근하셨나요?</h2><p class="text-secondary small mb-0">출근할 때 누르고 퇴근할 때 한 번 더 누르면 근무 기록이 저장됩니다.</p></div>
                <form class="d-flex align-items-end gap-2" method="post" action="%s/in">%s<div>%s</div><button class="btn btn-success btn-lg text-nowrap" type="submit">출근하기</button></form>
            </section>',
            self::BASE_PATH,
            $csrfInput,
            $workplaceField
        );
    }

    private function runningPanel(WorkClock $clock, string $csrfInput, string $workplaceLabel): string
    {
        $startedAt = new DateTimeImmutable($clock->startedAt);

        return sprintf(
            '<section class="border border-success rounded-2 bg-white p-3 mb-3" aria-label="출퇴근">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <div>
                        <div class="badge text-bg-success mb-2">근무 중%s</div>
                        <h2 class="h5 mb-1">%s 출근 · <span id="clockElapsed" data-started="%d">%s</span> 경과</h2>
                        <p class="text-secondary small mb-0">퇴근하면 휴게시간은 법정 기준으로 자동 계산되며, 저장 후 수정할 수 있습니다.</p>
                    </div>
                    <div class="d-flex gap-2">
                        <form method="post" action="%s/out">%s<button class="btn btn-primary btn-lg" type="submit">퇴근하기</button></form>
                        <form method="post" action="%s/cancel" onsubmit="return confirm(\'출근 기록을 취소할까요? 근무 기록은 저장되지 않습니다.\');">%s<button class="btn btn-outline-secondary btn-lg" type="submit">출근 취소</button></form>
                    </div>
                </div>
            </section>%s',
            $workplaceLabel === '' ? '' : ' · ' . $this->h($workplaceLabel),
            $this->h($startedAt->format('n월 j일 H:i')),
            $startedAt->getTimestamp(),
            $this->h($this->formatElapsed($clock->elapsedMinutes(new DateTimeImmutable()))),
            self::BASE_PATH,
            $csrfInput,
            self::BASE_PATH,
            $csrfInput,
            $this->elapsedScript()
        );
    }

    private function elapsedScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var el = document.getElementById('clockElapsed');
    if (!el) { return; }
    var started = parseInt(el.dataset.started, 10) * 1000;
    function render() {
        var minutes = Math.max(0, Math.floor((Date.now() - started) / 60000));
        el.textContent = Math.floor(minutes / 60) + '시간 ' + String(minutes % 60).padStart(2, '0') + '분';
    }
    render();
    setInterval(render, 30000);
})();
</script>
HTML;
    }

    private function formatElapsed(int $minutes): string
    {
        return sprintf('%d시간 %02d분', intdiv($minutes, 60), $minutes % 60);
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
