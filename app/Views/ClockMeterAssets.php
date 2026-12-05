<?php
declare(strict_types=1);

namespace App\Views;

/**
 * 출근 미터기 스타일·스크립트(테마, 숫자 굴림, 픽셀 말 애니메이션).
 */
final class ClockMeterAssets
{
    public function styles(): string
    {
        return <<<'HTML'
<style>
.clock-meter{--meter-bg:#111827;--meter-border:#f59e0b;--meter-text:#f9fafb;--meter-sub:#9ca3af;--meter-accent:#fbbf24;--meter-food:#fde68a;--horse-body:#fbbf24;--horse-mane:#b45309;--meter-ground:#4b5563;background:var(--meter-bg);color:var(--meter-text);border:2px solid var(--meter-border);transition:background .3s,border-color .3s}
.meter-theme-led{--meter-bg:#03140a;--meter-border:#16a34a;--meter-text:#bbf7d0;--meter-sub:#4ade80;--meter-accent:#22c55e;--meter-food:#86efac;--horse-body:#22c55e;--horse-mane:#166534;--meter-ground:#14532d}
.meter-theme-neon{--meter-bg:#1e1033;--meter-border:#d946ef;--meter-text:#fae8ff;--meter-sub:#c4b5fd;--meter-accent:#f0abfc;--meter-food:#f5d0fe;--horse-body:#f0abfc;--horse-mane:#a21caf;--meter-ground:#6b21a8}
.meter-theme-paper{--meter-bg:#fffbeb;--meter-border:#d97706;--meter-text:#1f2937;--meter-sub:#6b7280;--meter-accent:#b45309;--meter-food:#92400e;--horse-body:#92400e;--horse-mane:#451a03;--meter-ground:#d6d3d1}
.meter-theme-led .clock-meter-time,.meter-theme-led .clock-meter-amount{text-shadow:0 0 10px rgba(34,197,94,.55)}
.clock-meter-badge{display:inline-flex;align-items:center;gap:.45rem;font-size:.8rem;color:var(--meter-accent);margin-bottom:.5rem}
.clock-meter-dot{width:.55rem;height:.55rem;border-radius:50%;background:#22c55e;animation:clockPulse 1.6s infinite}
.clock-meter-label,.clock-meter-sub{font-size:.75rem;color:var(--meter-sub)}
.clock-meter-time{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:1.75rem;font-variant-numeric:tabular-nums;letter-spacing:.04em}
.clock-meter-amount{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:2.25rem;font-weight:700;color:var(--meter-accent);line-height:1.2;text-shadow:0 0 12px rgba(251,191,36,.35);white-space:nowrap}
.clock-meter-food{font-size:.85rem;color:var(--meter-food);min-height:1.3em}
.clock-meter-food.food-up{animation:foodUp .6s ease-out}
.clock-meter .meter-cancel{color:var(--meter-text);border-color:var(--meter-sub)}
.clock-meter .meter-cancel:hover{background:var(--meter-sub);color:var(--meter-bg)}
.clock-meter .meter-link{color:var(--meter-sub);font-size:.75rem}
.meter-horse-track{margin:.25rem -.25rem .75rem;height:56px}
.meter-horse-track canvas{display:block;width:100%;height:56px;image-rendering:pixelated}
.odo{display:inline-flex}
.odo-digit{display:inline-block;height:1.2em;overflow:hidden;vertical-align:top}
.odo-strip{display:flex;flex-direction:column;transition:transform .6s cubic-bezier(.2,.8,.2,1)}
.odo-instant .odo-strip{transition:none}
.odo-strip span{display:block;height:1.2em;line-height:1.2em;text-align:center}
.clock-receipt{animation:receiptIn .5s ease-out}
@keyframes clockPulse{0%{box-shadow:0 0 0 0 rgba(34,197,94,.7)}70%{box-shadow:0 0 0 .5rem rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
@keyframes foodUp{0%{transform:scale(1.25)}100%{transform:none}}
@keyframes receiptIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none}}
@media (prefers-reduced-motion:reduce){.odo-strip{transition:none}.clock-meter-dot,.clock-receipt,.clock-meter-food.food-up{animation:none}}
</style>
HTML;
    }

    /**
     * 경과 시간·금액 미터기. 요소가 숨겨져 있거나 없으면 그 부분만 건너뛴다.
     */
    public function meterScript(): string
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
    function renderTime(s) { if (timeEl) { timeEl.textContent = pad(Math.floor(s / 3600)) + ':' + pad(Math.floor(s % 3600 / 60)) + ':' + pad(s % 60); } }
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
        if (wage <= 0) { return; }
        var amount = Math.floor(s * wage / 3600 / step) * step;
        renderFood(amount);
        if (!odo) { return; }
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

    /**
     * 택시 미터기처럼 제자리에서 달리는 픽셀 말. 색은 테마의 CSS 변수(--horse-body 등)를 따른다.
     * 동작 줄이기 설정이면 멈춘 한 장면만 그린다.
     */
    public function horseScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var canvas = document.getElementById('meterHorse');
    if (!canvas || !canvas.getContext) { return; }
    var meter = document.getElementById('clockMeter'), ctx = canvas.getContext('2d');
    var BODY = [
        '...................m.m..', '..................m####.', '.................m##o###', '................m#######',
        '...............m###..###', '..............m###......', '.............m####......', '..mm........m#####......',
        '.mm.##############......', 'mm.###############......', 'm..###############......', '...##############.......'
    ];
    // 질주 4동작(다리만 바뀜): 뻗기 → 차기 → 모으기 → 내딛기
    var LEGS = [
        ['..##..........##........', '.##............##.......', '##..............##......', '#................#......'],
        ['...##.........##........', '...#..........#.#.......', '..#...........#..#......', '..#..........#...#......'],
        ['....##......###.........', '.....##....##...........', '......#...#.............', '......#...#.............'],
        ['...###.......##.........', '..#...#.......##........', '.#.....#.......##.......', '#.......#.......#.......']
    ];
    var SCALE = 3, FRAME_MS = 110, DASH = 18, GROUND_SPEED = 7;
    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var frame = 0, ground = 0, last = 0;
    function palette() {
        var style = getComputedStyle(meter);
        return { '#': style.getPropertyValue('--horse-body'), 'm': style.getPropertyValue('--horse-mane'), 'o': style.getPropertyValue('--meter-bg'), ground: style.getPropertyValue('--meter-ground') };
    }
    function fit() {
        var width = Math.max(120, Math.round(canvas.clientWidth));
        if (canvas.width !== width) { canvas.width = width; canvas.height = 56; }
    }
    function drawHorse(colors, f) {
        var rows = BODY.concat(LEGS[f]), left = Math.round(canvas.width * 0.3), top = (f === 2 ? 1 : 4);
        rows.forEach(function (row, y) {
            for (var x = 0; x < row.length; x++) {
                var color = colors[row[x]];
                if (color) { ctx.fillStyle = color; ctx.fillRect(left + x * SCALE, top + y * SCALE, SCALE, SCALE); }
            }
        });
    }
    function draw() {
        fit();
        var colors = palette();
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.fillStyle = colors.ground;
        for (var x = -ground; x < canvas.width; x += DASH) { ctx.fillRect(x, 52, DASH / 2, 3); }
        drawHorse(colors, frame);
    }
    function loop(ts) {
        // 숨겨져 있으면(꾸미기에서 끔) 그리지 않고 기다린다
        if (!canvas.closest('[hidden]') && ts - last >= FRAME_MS) {
            last = ts;
            frame = (frame + 1) % LEGS.length;
            ground = (ground + GROUND_SPEED) % DASH;
            draw();
        }
        requestAnimationFrame(loop);
    }
    draw();
    if (!reduced) { requestAnimationFrame(loop); }
    window.addEventListener('resize', draw);
    meter.addEventListener('meter-theme-change', draw);
})();
</script>
HTML;
    }

    public function receiptScript(): string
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
}
