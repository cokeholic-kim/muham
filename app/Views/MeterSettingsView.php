<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\MeterPreference;

/**
 * 미터기 꾸미기 화면: 테마와 보일 요소를 고르면 위의 미리보기에 바로 반영되고, 저장하면 출근 화면에 적용된다.
 */
final class MeterSettingsView
{
    /** 테마 키 => 미리보기 색 [배경, 강조] */
    private const THEME_SWATCHES = [
        'classic' => ['#111827', '#fbbf24'],
        'led' => ['#03140a', '#22c55e'],
        'neon' => ['#1e1033', '#f0abfc'],
        'paper' => ['#fffbeb', '#b45309'],
    ];

    public function page(MeterPreference $preference, string $previewHtml, string $csrfInput): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-3 flex-wrap">
                <div><h1 class="h3 mb-1">🎨 미터기 꾸미기</h1><p class="text-secondary mb-0">출근 중 미터기에 보일 요소와 색을 고르세요. 아래에서 바꾸면 미리보기에 바로 보입니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            %s
            <form method="post" action="%s" class="border rounded-2 bg-white p-3 mb-3" id="meterSettingsForm">%s
                <h2 class="h6">테마</h2>
                <div class="row g-2 mb-3">%s</div>
                <h2 class="h6">보일 요소</h2>
                <div class="row g-2 mb-3">%s</div>
                <button class="btn btn-primary" type="submit">저장</button>
            </form>%s',
            $previewHtml,
            WorkClockView::CUSTOMIZE_PATH,
            $csrfInput,
            $this->themeOptions($preference),
            $this->elementOptions($preference),
            $this->liveScript()
        );
    }

    private function themeOptions(MeterPreference $preference): string
    {
        $html = '';

        foreach (MeterPreference::THEMES as $key => $label) {
            [$background, $accent] = self::THEME_SWATCHES[$key];
            $html .= sprintf(
                '<div class="col-6 col-md-3"><input class="btn-check" type="radio" name="theme" id="theme-%1$s" value="%1$s"%2$s>
                    <label class="btn btn-outline-secondary w-100 d-flex align-items-center gap-2" for="theme-%1$s"><span class="rounded-circle border" style="width:1.1rem;height:1.1rem;background:%3$s;box-shadow:inset 0 0 0 .3rem %4$s"></span>%5$s</label></div>',
                $this->h($key),
                $preference->theme === $key ? ' checked' : '',
                $this->h($background),
                $this->h($accent),
                $this->h($label)
            );
        }

        return $html;
    }

    private function elementOptions(MeterPreference $preference): string
    {
        $html = '';

        foreach (MeterPreference::ELEMENTS as $key => [, $label]) {
            $html .= sprintf(
                '<div class="col-6 col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="elements[]" id="el-%1$s" value="%1$s"%2$s><label class="form-check-label" for="el-%1$s">%3$s</label></div></div>',
                $this->h($key),
                $preference->shows($key) ? ' checked' : '',
                $this->h($label)
            );
        }

        return $html;
    }

    private function liveScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var form = document.getElementById('meterSettingsForm'), meter = document.getElementById('clockMeter');
    if (!form || !meter) { return; }
    // 저장 전에도 미리보기에 바로 반영(테마 클래스 교체, 요소 hidden 토글)
    form.addEventListener('change', function (event) {
        var input = event.target;
        if (input.name === 'theme') {
            meter.className = meter.className.replace(/meter-theme-\S+/, 'meter-theme-' + input.value);
        }
        if (input.name === 'elements[]') {
            meter.querySelectorAll('[data-meter-el="' + input.value + '"]').forEach(function (el) { el.hidden = !input.checked; });
        }
        meter.dispatchEvent(new Event('meter-theme-change'));
    });
})();
</script>
HTML;
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
