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
.clock-idle{display:grid;grid-template-columns:auto 1fr auto;gap:.75rem 1.5rem;align-items:center}
.clock-idle .meter-horse-track{margin:0}
.clock-idle-form{display:flex;align-items:flex-end;gap:.6rem}
.clock-idle-form>div:not(:has(select)){display:none}
.clock-idle .form-label{color:var(--meter-sub);font-size:.85rem;margin-bottom:.25rem}
.clock-idle .form-select{min-height:54px;min-width:9.5rem}
@media(max-width:767.98px){.clock-idle{grid-template-columns:1fr}.clock-idle-form>div:has(select){flex:1}.clock-idle-form .btn{flex:1}}
.meter-horse-track{margin:.25rem -.25rem .75rem;height:56px}
.meter-horse-track canvas{display:block;width:100%;height:56px;image-rendering:pixelated}
.odo{display:inline-flex}
.odo-digit{display:inline-block;height:1.2em;overflow:hidden;vertical-align:top}
.odo-strip{display:flex;flex-direction:column;transition:transform .6s cubic-bezier(.2,.8,.2,1)}
.odo-instant .odo-strip{transition:none}
.odo-strip span{display:block;height:1.2em;line-height:1.2em;text-align:center}
.clock-meter{position:relative}
.clock-meter .meter-top{padding-right:2.5rem}
.meter-fullscreen-btn{position:absolute;top:.6rem;right:.6rem;width:2.1rem;height:2.1rem;display:inline-flex;align-items:center;justify-content:center;padding:0;border:1px solid var(--meter-sub);border-radius:.5rem;background:transparent;color:var(--meter-text);opacity:.8;z-index:2}
.meter-fullscreen-btn:hover,.meter-fullscreen-btn:focus-visible{opacity:1;background:var(--meter-sub);color:var(--meter-bg)}
.meter-fullscreen-btn .icon-exit{display:none}
.clock-meter.is-fullscreen .meter-fullscreen-btn .icon-enter{display:none}
.clock-meter.is-fullscreen .meter-fullscreen-btn .icon-exit{display:inline}
.clock-meter.meter-fullscreen{position:fixed;inset:0;z-index:2000;margin:0!important;border-radius:0!important;overflow:auto}
.clock-meter.is-fullscreen{display:flex;flex-direction:column;justify-content:center;gap:2vh;padding:4vh 5vw!important;border-width:0}
.clock-meter.is-fullscreen .meter-top{justify-content:space-around!important;align-items:center!important;padding-right:0}
.clock-meter.is-fullscreen .clock-meter-badge{font-size:clamp(.9rem,2vw,1.4rem)}
.clock-meter.is-fullscreen .clock-meter-label,.clock-meter.is-fullscreen .clock-meter-sub{font-size:clamp(.85rem,1.8vw,1.25rem)}
.clock-meter.is-fullscreen .clock-meter-time{font-size:clamp(2.5rem,9vw,7rem)}
.clock-meter.is-fullscreen .clock-meter-amount{font-size:clamp(3rem,11vw,9rem)}
.clock-meter.is-fullscreen .clock-meter-food{font-size:clamp(1rem,2.6vw,2rem)}
.clock-meter.is-fullscreen .meter-horse-track,.clock-meter.is-fullscreen .meter-horse-track canvas{height:clamp(72px,22vh,220px)}
.clock-meter-amount,.clock-meter-time{transition:font-size .2s}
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
        // 막 출근해 0.1개도 안 되면 아직 보여 주지 않는다
        if (count <= 0) { foodEl.textContent = ''; return; }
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
    // 말 높이(16칸)+땅 여백 2칸 기준으로 캔버스 높이에 맞춰 픽셀 크기를 정한다(전체화면에서 커짐)
    var ROWS = 18, MIN_SCALE = 3, WIDTH_RATIO = 0.85, FRAME_MS = 110, GROUND_SPEED_RATIO = 7 / 3;
    var still = meter.dataset.idle === '1' || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var frame = 0, ground = 0, last = 0, scale = MIN_SCALE;
    function palette() {
        var style = getComputedStyle(meter);
        return { '#': style.getPropertyValue('--horse-body'), 'm': style.getPropertyValue('--horse-mane'), 'o': style.getPropertyValue('--meter-bg'), ground: style.getPropertyValue('--meter-ground') };
    }
    function fit() {
        var width = Math.max(120, Math.round(canvas.clientWidth)), height = Math.max(56, Math.round(canvas.clientHeight));
        if (canvas.width !== width || canvas.height !== height) { canvas.width = width; canvas.height = height; }
        // 세로 높이에 맞추되 좁은 화면에서는 말이 가로로 잘리지 않게 줄인다
        scale = Math.max(MIN_SCALE, Math.min(Math.floor(height / ROWS), Math.floor(width * WIDTH_RATIO / BODY[0].length)));
    }
    function drawHorse(colors, f) {
        var rows = BODY.concat(LEGS[f]), left = Math.round(Math.min(canvas.width * 0.3, (canvas.width - BODY[0].length * scale) / 2));
        var top = canvas.height - (rows.length + 1) * scale - (f === 2 ? scale : 0);
        rows.forEach(function (row, y) {
            for (var x = 0; x < row.length; x++) {
                var color = colors[row[x]];
                if (color) { ctx.fillStyle = color; ctx.fillRect(left + x * scale, top + y * scale, scale, scale); }
            }
        });
    }
    function draw() {
        fit();
        var colors = palette(), dash = scale * 6;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.fillStyle = colors.ground;
        for (var x = -(ground % dash); x < canvas.width; x += dash) { ctx.fillRect(x, canvas.height - scale, dash / 2, scale); }
        drawHorse(colors, frame);
    }
    function loop(ts) {
        // 숨겨져 있으면(꾸미기에서 끔) 그리지 않고 기다린다
        if (!canvas.closest('[hidden]') && ts - last >= FRAME_MS) {
            last = ts;
            frame = (frame + 1) % LEGS.length;
            ground = (ground + scale * GROUND_SPEED_RATIO) % (scale * 6);
            draw();
        }
        requestAnimationFrame(loop);
    }
    draw();
    if (!still) { requestAnimationFrame(loop); }
    window.addEventListener('resize', draw);
    meter.addEventListener('meter-theme-change', draw);
})();
</script>
HTML;
    }

    /**
     * 미터기 오른쪽 위 전체화면 버튼(펼치기/접기 아이콘).
     */
    public function fullscreenButton(): string
    {
        return '<button type="button" class="meter-fullscreen-btn" aria-label="전체화면으로 보기" title="전체화면으로 보기" aria-pressed="false">'
            . '<svg class="icon-enter" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>'
            . '<svg class="icon-exit" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>'
            . '</button>';
    }

    /**
     * 브라우저 전체화면 API를 쓰고, 지원하지 않으면(아이폰 Safari 등) 화면을 덮는 방식으로 대신한다.
     * 지원하는 기기에서는 전체화면 동안 화면이 꺼지지 않게 한다.
     */
    public function fullscreenScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var meter = document.getElementById('clockMeter');
    var button = meter ? meter.querySelector('.meter-fullscreen-btn') : null;
    if (!button) { return; }
    var wakeLock = null, FALLBACK_DELAY_MS = 700;
    function nativeFull() { return document.fullscreenElement === meter || document.webkitFullscreenElement === meter; }
    function isFull() { return nativeFull() || meter.classList.contains('meter-fullscreen'); }
    function keepAwake(on) {
        if (on && !wakeLock && navigator.wakeLock) { navigator.wakeLock.request('screen').then(function (lock) { wakeLock = lock; lock.addEventListener('release', function () { wakeLock = null; }); }).catch(function () {}); }
        if (!on && wakeLock) { wakeLock.release().catch(function () {}); wakeLock = null; }
    }
    function sync() {
        if (nativeFull()) { meter.classList.remove('meter-fullscreen'); }
        var full = isFull(), label = full ? '전체화면 끝내기' : '전체화면으로 보기';
        meter.classList.toggle('is-fullscreen', full);
        document.body.style.overflow = meter.classList.contains('meter-fullscreen') ? 'hidden' : '';
        button.setAttribute('aria-pressed', full ? 'true' : 'false');
        button.setAttribute('aria-label', label);
        button.title = label;
        keepAwake(full);
        // 크기가 바뀐 뒤 말 캔버스를 다시 그린다
        requestAnimationFrame(function () { meter.dispatchEvent(new Event('meter-theme-change')); });
    }
    function useOverlay() { meter.classList.add('meter-fullscreen'); sync(); }
    function enter() {
        var request = meter.requestFullscreen || meter.webkitRequestFullscreen;
        if (!request) { useOverlay(); return; }
        var result = request.call(meter);
        if (result && result.catch) { result.catch(useOverlay); }
        // 앱 내장 웹뷰처럼 요청이 응답 없이 멈추면 화면 채움 방식으로 대신한다
        setTimeout(function () { if (!isFull()) { useOverlay(); } }, FALLBACK_DELAY_MS);
    }
    function exit() {
        if (meter.classList.contains('meter-fullscreen')) { meter.classList.remove('meter-fullscreen'); sync(); return; }
        (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    }
    button.addEventListener('click', function () { if (isFull()) { exit(); } else { enter(); } });
    document.addEventListener('fullscreenchange', sync);
    document.addEventListener('webkitfullscreenchange', sync);
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && meter.classList.contains('meter-fullscreen')) { exit(); } });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible' && isFull()) { keepAwake(true); } });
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
