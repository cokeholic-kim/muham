<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\ClockReceipt;
use App\Dto\FoodEquivalent;
use App\Dto\FoodPrice;
use App\Dto\WorkClock;
use DateTimeImmutable;

final class WorkClockView
{
    private const BASE_PATH = '/work-clock';
    private const SETTINGS_PATH = '/payroll-settings';
    // 미터기 금액이 올라가는 단위(원)
    private const AMOUNT_STEP = 10;
    private const SECONDS_PER_HOUR = 3600;

    /**
     * @param string $workplaceField 근무지 선택 상자(근무지 1곳이면 숨은 값)
     * @param array<int, string> $workplaceNames 근무지 ID => 이름
     * @param int $hourlyWage 근무 중인 근무지의 오늘 시급(없으면 0)
     * @param array<int, FoodPrice> $foodPrices 금액을 외식 메뉴로 환산할 가격표(가격 오름차순)
     */
    public function panel(
        ?WorkClock $clock,
        string $csrfInput,
        string $workplaceField,
        array $workplaceNames,
        int $hourlyWage = 0,
        ?ClockReceipt $receipt = null,
        array $foodPrices = []
    ): string {
        if ($clock === null) {
            return $this->styles() . ($receipt === null ? '' : $this->receiptCard($receipt, $foodPrices)) . $this->idlePanel($csrfInput, $workplaceField);
        }

        $workplaceLabel = count($workplaceNames) > 1 ? ($workplaceNames[(int)$clock->workplaceId] ?? '') : '';

        return $this->styles() . $this->runningPanel($clock, $csrfInput, $workplaceLabel, $hourlyWage, $foodPrices) . $this->meterScript();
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

    /**
     * @param array<int, FoodPrice> $foodPrices
     */
    private function runningPanel(WorkClock $clock, string $csrfInput, string $workplaceLabel, int $hourlyWage, array $foodPrices): string
    {
        $startedAt = new DateTimeImmutable($clock->startedAt);
        $now = new DateTimeImmutable();
        $amount = $hourlyWage > 0 ? $this->meterAmount($now->getTimestamp() - $startedAt->getTimestamp(), $hourlyWage) : 0;

        return sprintf(
            '<section id="clockMeter" class="clock-meter rounded-3 p-3 mb-3" aria-label="출퇴근" data-started="%d" data-server-now="%d" data-wage="%d" data-step="%d" data-foods="%s">
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">%s%s</div>
                %s
            </section>',
            $startedAt->getTimestamp(),
            $now->getTimestamp(),
            $hourlyWage,
            self::AMOUNT_STEP,
            $this->h($this->foodsJson($foodPrices)),
            $this->elapsedBlock($startedAt, $now, $workplaceLabel),
            $this->amountBlock($clock, $hourlyWage, $amount, FoodEquivalent::pick($amount, $foodPrices)),
            $this->meterActions($csrfInput)
        );
    }

    /**
     * @param array<int, FoodPrice> $foodPrices
     */
    private function foodsJson(array $foodPrices): string
    {
        $json = json_encode(array_map(fn (FoodPrice $food): array => $food->toClientArray(), $foodPrices), JSON_UNESCAPED_UNICODE);

        return $json === false ? '[]' : $json;
    }

    private function elapsedBlock(DateTimeImmutable $startedAt, DateTimeImmutable $now, string $workplaceLabel): string
    {
        return sprintf(
            '<div>
                <div class="clock-meter-badge"><span class="clock-meter-dot" aria-hidden="true"></span>근무 중%s</div>
                <div class="clock-meter-label">경과 시간</div>
                <div class="clock-meter-time" id="clockElapsed">%s</div>
                <div class="clock-meter-sub">%s 출근</div>
            </div>',
            $workplaceLabel === '' ? '' : ' · ' . $this->h($workplaceLabel),
            $this->h($this->formatClock(max(0, $now->getTimestamp() - $startedAt->getTimestamp()))),
            $this->h($startedAt->format('n월 j일 H:i'))
        );
    }

    private function amountBlock(WorkClock $clock, int $hourlyWage, int $amount, ?FoodEquivalent $food): string
    {
        if ($hourlyWage <= 0) {
            return sprintf(
                '<div class="ms-auto text-end"><div class="clock-meter-label">지금까지 예상 금액</div><a class="btn btn-sm btn-outline-warning mt-1" href="%s">시급을 입력하면 금액이 올라가요</a></div>',
                $this->h($this->settingsPath($clock->workplaceId))
            );
        }

        return sprintf(
            '<div class="ms-auto text-end">
                <div class="clock-meter-label">지금까지 예상 금액</div>
                <div class="clock-meter-amount"><span aria-hidden="true">₩ </span><span id="clockOdo" class="odo" aria-label="약 %1$s원">%1$s</span></div>
                <div class="clock-meter-food" id="meterFood" aria-live="polite">%3$s</div>
                <div class="clock-meter-sub">시급 %2$s원 · 휴게시간 차감 전 · 참고용</div>
            </div>',
            $this->h(number_format($amount)),
            $this->h(number_format($hourlyWage)),
            $food === null ? '' : $this->h($food->label() . ' 어치')
        );
    }

    private function meterActions(string $csrfInput): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <p class="clock-meter-sub mb-0">퇴근하면 휴게시간은 법정 기준으로 자동 계산되며, 저장 후 수정할 수 있습니다.</p>
                <div class="d-flex gap-2 ms-auto">
                    <form method="post" action="%1$s/out">%2$s<button class="btn btn-warning btn-lg fw-semibold" type="submit">퇴근하기</button></form>
                    <form method="post" action="%1$s/cancel" onsubmit="return confirm(\'출근 기록을 취소할까요? 근무 기록은 저장되지 않습니다.\');">%2$s<button class="btn btn-outline-light btn-lg" type="submit">출근 취소</button></form>
                </div>
            </div>',
            self::BASE_PATH,
            $csrfInput
        );
    }

    /**
     * @param array<int, FoodPrice> $foodPrices
     */
    private function receiptCard(ClockReceipt $receipt, array $foodPrices): string
    {
        return sprintf(
            '<section class="clock-receipt border border-primary-subtle rounded-3 bg-white p-3 mb-3" aria-label="오늘 근무 정산">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <div><div class="small text-secondary">수고하셨어요! 오늘 근무가 저장됐어요</div><div class="fw-semibold">%s ~ %s · 휴게 %d분 · 실근무 %s</div></div>
                    %s
                </div>
            </section>%s',
            $this->h($receipt->startTime),
            $this->h($receipt->endTime),
            $receipt->breakMinutes,
            $this->h(sprintf('%d시간 %02d분', intdiv($receipt->workMinutes, 60), $receipt->workMinutes % 60)),
            $this->receiptAmount($receipt, FoodEquivalent::pick($receipt->amount(), $foodPrices)),
            $receipt->hourlyWage > 0 ? $this->receiptScript() : ''
        );
    }

    private function receiptAmount(ClockReceipt $receipt, ?FoodEquivalent $food): string
    {
        if ($receipt->hourlyWage <= 0) {
            return sprintf('<a class="btn btn-sm btn-outline-primary" href="%s">시급을 입력하면 금액도 계산해 드려요</a>', $this->h($this->settingsPath($receipt->workplaceId)));
        }

        return sprintf(
            '<div class="ms-auto text-end"><div class="small text-secondary">기본급 기준 약</div><div class="fs-3 fw-bold text-primary" id="receiptAmount" data-amount="%d">%s원</div>%s</div>',
            $receipt->amount(),
            $this->h(number_format($receipt->amount())),
            $food === null ? '' : sprintf('<div class="small text-secondary" title="%s">%s 어치</div>', $this->h($food->food->sourceLabel()), $this->h($food->label()))
        );
    }

    private function meterAmount(int $elapsedSeconds, int $hourlyWage): int
    {
        $raw = intdiv(max(0, $elapsedSeconds) * $hourlyWage, self::SECONDS_PER_HOUR);

        return intdiv($raw, self::AMOUNT_STEP) * self::AMOUNT_STEP;
    }

    private function settingsPath(?int $workplaceId): string
    {
        return self::SETTINGS_PATH . ($workplaceId === null ? '' : '?workplace=' . $workplaceId);
    }

    private function formatClock(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    private function styles(): string
    {
        return <<<'HTML'
<style>
.clock-meter{background:#111827;color:#f9fafb;border:2px solid #f59e0b}
.clock-meter-badge{display:inline-flex;align-items:center;gap:.45rem;font-size:.8rem;color:#fcd34d;margin-bottom:.5rem}
.clock-meter-dot{width:.55rem;height:.55rem;border-radius:50%;background:#22c55e;animation:clockPulse 1.6s infinite}
.clock-meter-label{font-size:.75rem;color:#9ca3af}
.clock-meter-sub{font-size:.75rem;color:#9ca3af}
.clock-meter-food{font-size:.85rem;color:#fde68a;min-height:1.3em}
.clock-meter-food.food-up{animation:foodUp .6s ease-out}
.clock-meter-time{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:1.75rem;font-variant-numeric:tabular-nums;letter-spacing:.04em}
.clock-meter-amount{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:2.25rem;font-weight:700;color:#fbbf24;line-height:1.2;text-shadow:0 0 12px rgba(251,191,36,.35);white-space:nowrap}
.odo{display:inline-flex}
.odo-digit{display:inline-block;height:1.2em;overflow:hidden;vertical-align:top}
.odo-strip{display:flex;flex-direction:column;transition:transform .6s cubic-bezier(.2,.8,.2,1)}
.odo-instant .odo-strip{transition:none}
.odo-strip span{display:block;height:1.2em;line-height:1.2em;text-align:center}
.clock-receipt{animation:receiptIn .5s ease-out}
@keyframes clockPulse{0%{box-shadow:0 0 0 0 rgba(34,197,94,.7)}70%{box-shadow:0 0 0 .5rem rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
@keyframes foodUp{0%{transform:scale(1.25);color:#fff}100%{transform:none}}
@keyframes receiptIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none}}
@media (prefers-reduced-motion:reduce){.odo-strip{transition:none}.clock-meter-dot,.clock-receipt,.clock-meter-food.food-up{animation:none}}
</style>
HTML;
    }

    private function meterScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var meter = document.getElementById('clockMeter');
    if (!meter) { return; }
    var started = parseInt(meter.dataset.started, 10) * 1000;
    var offset = parseInt(meter.dataset.serverNow, 10) * 1000 - Date.now();
    var wage = parseInt(meter.dataset.wage, 10) || 0;
    var step = parseInt(meter.dataset.step, 10) || 1;
    var timeEl = document.getElementById('clockElapsed');
    var odo = document.getElementById('clockOdo');
    var foodEl = document.getElementById('meterFood');
    var foods = [];
    try { foods = JSON.parse(meter.dataset.foods || '[]'); } catch (e) { foods = []; }
    function pad(n) { return String(n).padStart(2, '0'); }
    // 서버 기준 출근 시각과의 차이로 매번 다시 계산해 탭이 잠들어도 어긋나지 않게 한다
    function elapsed() { return Math.max(0, Math.floor((Date.now() + offset - started) / 1000)); }
    function renderTime(s) { timeEl.textContent = pad(Math.floor(s / 3600)) + ':' + pad(Math.floor(s % 3600 / 60)) + ':' + pad(s % 60); }
    function digitCell() {
        var cell = document.createElement('span'), strip = document.createElement('span');
        cell.className = 'odo-digit'; strip.className = 'odo-strip'; cell.setAttribute('aria-hidden', 'true');
        for (var d = 0; d < 10; d++) { var n = document.createElement('span'); n.textContent = d; strip.appendChild(n); }
        cell.appendChild(strip);
        return cell;
    }
    function buildOdo(text) {
        odo.textContent = '';
        text.split('').forEach(function (ch) {
            if (/\d/.test(ch)) { odo.appendChild(digitCell()); return; }
            var sep = document.createElement('span'); sep.textContent = ch; sep.setAttribute('aria-hidden', 'true'); odo.appendChild(sep);
        });
    }
    // FoodEquivalent::pick 과 같은 규칙: 살 수 있는 가장 비싼 메뉴, 없으면 가장 싼 메뉴의 소수 개수
    function renderFood(amount) {
        if (!foodEl || !foods.length || amount <= 0) { return; }
        var chosen = foods[0];
        foods.forEach(function (f) { if (f.price <= amount) { chosen = f; } });
        var count = Math.floor(amount / chosen.price * 10) / 10;
        var text = chosen.emoji + ' ' + chosen.name + ' ' + count.toLocaleString('ko-KR', { maximumFractionDigits: 1 }) + chosen.unit + ' 어치';
        if (foodEl.dataset.name && foodEl.dataset.name !== chosen.name) { foodEl.classList.remove('food-up'); void foodEl.offsetWidth; foodEl.classList.add('food-up'); }
        foodEl.dataset.name = chosen.name;
        foodEl.textContent = text;
    }
    function renderAmount(s) {
        if (!odo || wage <= 0) { return; }
        var amount = Math.floor(s * wage / 3600 / step) * step;
        renderFood(amount);
        var text = amount.toLocaleString('ko-KR');
        if (odo.dataset.text === text) { return; }
        // 처음 그리거나 자릿수가 바뀌면 굴리지 않고 바로 맞춘 뒤, 이후 변화만 굴린다
        var rebuilt = !odo.dataset.text || odo.dataset.text.length !== text.length;
        if (rebuilt) { odo.classList.add('odo-instant'); buildOdo(text); }
        var strips = odo.querySelectorAll('.odo-strip'), digits = text.replace(/\D/g, '');
        for (var i = 0; i < strips.length; i++) { strips[i].style.transform = 'translateY(-' + (parseInt(digits[i], 10) * 1.2) + 'em)'; }
        if (rebuilt) { void odo.offsetHeight; odo.classList.remove('odo-instant'); }
        odo.dataset.text = text;
        odo.setAttribute('aria-label', '약 ' + text + '원');
    }
    function tick() { var s = elapsed(); renderTime(s); renderAmount(s); }
    tick();
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', tick);
})();
</script>
HTML;
    }

    private function receiptScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var el = document.getElementById('receiptAmount');
    if (!el || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    var target = parseInt(el.dataset.amount, 10) || 0, duration = 1200, begin = null;
    // 0원부터 정산 금액까지 빠르게 세어 올라가는 연출
    function frame(ts) {
        if (begin === null) { begin = ts; }
        var p = Math.min(1, (ts - begin) / duration), eased = 1 - Math.pow(1 - p, 3);
        el.textContent = Math.round(target * eased).toLocaleString('ko-KR') + '원';
        if (p < 1) { requestAnimationFrame(frame); }
    }
    requestAnimationFrame(frame);
})();
</script>
HTML;
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
