<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\WageBenchmark;
use App\Dto\WageComparison;

/**
 * 내 시급 비교 카드: 최저임금·전국 평균 시급 눈금 위에 내 시급 위치를 표시한다.
 */
final class WageComparisonView
{
    private const FULL_RATIO = 100;

    public function card(?WageComparison $comparison): string
    {
        if ($comparison === null) {
            return '';
        }

        return sprintf(
            '%s<section class="border rounded-2 bg-white p-3 mb-3" aria-label="내 시급 비교">
                <h2 class="h5 mb-1">내 시급은 어느 정도일까?</h2>
                <p class="small text-secondary mb-0">%s</p>
                <div class="wage-scale" role="img" aria-label="%s">%s</div>
                <ul class="list-unstyled small mb-2">%s</ul>
                <p class="small text-body-tertiary mb-0">%s</p>
            </section>',
            $this->styles(),
            $this->headline($comparison),
            $this->h(sprintf('내 시급 %s원', number_format($comparison->myWage))),
            $this->scale($comparison),
            $this->rows($comparison),
            $this->h($this->sources($comparison))
        );
    }

    private function headline(WageComparison $comparison): string
    {
        $target = $comparison->nextTarget();

        if ($target === null) {
            return sprintf('내 시급 <strong class="text-body">%s원</strong>은 아래 기준을 모두 넘었어요 👏', $this->h(number_format($comparison->myWage)));
        }

        return sprintf(
            '내 시급 <strong class="text-body">%s원</strong> · 다음 목표 <strong class="text-body">%s</strong>까지 시간당 %s원 남았어요',
            $this->h(number_format($comparison->myWage)),
            $this->h($target->label),
            $this->h(number_format($target->hourlyWage - $comparison->myWage))
        );
    }

    /**
     * 눈금 이름이 겹치지 않도록 위·아래로 번갈아 단다.
     */
    private function scale(WageComparison $comparison): string
    {
        $html = '<div class="wage-scale-track"></div>';

        foreach ($comparison->benchmarks as $index => $benchmark) {
            $html .= sprintf(
                '<div class="wage-scale-tick %s" style="left:%.2f%%"><span>%s</span></div>',
                $index % 2 === 0 ? 'is-below' : 'is-above',
                $comparison->position($benchmark->hourlyWage),
                $this->h($benchmark->label)
            );
        }

        return $html . sprintf('<div class="wage-scale-me" style="left:%.2f%%"><span>나</span></div>', $comparison->position($comparison->myWage));
    }

    private function rows(WageComparison $comparison): string
    {
        $html = '';

        foreach ($comparison->benchmarks as $benchmark) {
            $ratio = $comparison->ratioTo($benchmark);
            $html .= sprintf(
                '<li class="d-flex justify-content-between gap-2 border-bottom py-1"><span>%s <span class="text-secondary">%s원</span></span><span class="badge %s">%s</span></li>',
                $this->h($benchmark->label),
                $this->h(number_format($benchmark->hourlyWage)),
                $ratio >= self::FULL_RATIO ? 'text-bg-success' : 'text-bg-light border',
                $this->h($this->ratioLabel($ratio))
            );
        }

        return $html;
    }

    private function ratioLabel(int $ratio): string
    {
        $diff = $ratio - self::FULL_RATIO;

        return $diff >= 0 ? sprintf('%d%% 높아요', $diff) : sprintf('%d%% 수준', $ratio);
    }

    private function sources(WageComparison $comparison): string
    {
        $sources = array_unique(array_map(
            fn (WageBenchmark $benchmark): string => sprintf('%s(%s)', $benchmark->source, $benchmark->referencePeriod),
            $comparison->benchmarks
        ));

        return '출처: ' . implode(', ', $sources) . ' · 평균은 시간당 임금총액(상여 포함) 기준이라 참고용입니다.';
    }

    private function styles(): string
    {
        return <<<'HTML'
<style>
.wage-scale{position:relative;height:4.25rem;margin:.5rem .75rem 1rem}
.wage-scale-track{position:absolute;left:0;right:0;top:50%;height:.5rem;margin-top:-.25rem;border-radius:1rem;background:linear-gradient(90deg,#e5e7eb,#c7d2fe)}
.wage-scale-tick{position:absolute;top:50%;width:2px;height:1rem;margin-top:-.5rem;background:#6b7280}
.wage-scale-tick span{position:absolute;left:50%;transform:translateX(-50%);white-space:nowrap;font-size:.7rem;color:#6b7280}
.wage-scale-tick.is-above span{bottom:1.1rem}
.wage-scale-tick.is-below span{top:1.1rem}
.wage-scale-me{position:absolute;top:50%;width:1rem;height:1rem;margin:-.5rem 0 0 -.5rem;border-radius:50%;background:#0d6efd;box-shadow:0 0 0 .25rem rgba(13,110,253,.25);animation:wageIn .8s ease-out}
.wage-scale-me span{position:absolute;left:50%;bottom:1.15rem;transform:translateX(-50%);font-size:.75rem;font-weight:700;color:#0d6efd}
@keyframes wageIn{from{left:0}}
@media (prefers-reduced-motion:reduce){.wage-scale-me{animation:none}}
</style>
HTML;
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
