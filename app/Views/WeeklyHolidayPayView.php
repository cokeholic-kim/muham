<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\PayrollPolicy;
use App\Dto\WeeklyHolidayPayInput;
use App\Dto\WeeklyHolidayPayResult;

/**
 * 공개 주휴수당 계산기 화면. 서버에서 첫 결과를 그리고, 입력을 바꾸면 스크립트가 바로 다시 계산한다.
 */
final class WeeklyHolidayPayView
{
    public const PATH = '/weekly-holiday-pay-calculator';
    private const QUICK_HOURS = [15, 20, 30, 40];
    private const MINUTES_PER_HOUR = 60;

    /**
     * @param array<int, WeeklyHolidayPayResult> $examples
     */
    public function page(WeeklyHolidayPayResult $result, PayrollPolicy $policy, array $examples, float $weeksPerMonth): string
    {
        return $this->header($policy)
            . '<div class="row g-3 mb-4">' . $this->form($result, $policy, $weeksPerMonth) . $this->resultCard($result) . '</div>'
            . $this->methodSection($policy, $weeksPerMonth)
            . $this->examplesSection($examples, $policy)
            . $this->faqSection($policy)
            . $this->callToAction()
            . $this->script();
    }

    /**
     * 검색 결과에 질문·답변을 보여 주기 위한 FAQPage 구조화 데이터.
     */
    public function structuredData(PayrollPolicy $policy): string
    {
        $items = array_map(
            static fn (array $qa): array => ['@type' => 'Question', 'name' => $qa[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]]],
            $this->faqItems($policy)
        );
        $json = json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? '' : '<script type="application/ld+json">' . $json . '</script>';
    }

    private function header(PayrollPolicy $policy): string
    {
        return sprintf(
            '<div class="mb-4"><h1 class="h3 mb-1">주휴수당 계산기</h1><p class="text-secondary mb-0">시급과 한 주 근무시간을 넣으면 주휴수당과 한 달 예상 금액을 바로 계산합니다. %s년 최저시급은 %s원입니다.</p></div>',
            $policy->minimumWageYear,
            number_format($policy->minimumHourlyWage)
        );
    }

    private function form(WeeklyHolidayPayResult $result, PayrollPolicy $policy, float $weeksPerMonth): string
    {
        return sprintf(
            '<div class="col-12 col-lg-5"><form id="holidayPayForm" class="border rounded-2 bg-white p-3 h-100" method="get" action="%s" data-min="%d" data-full="%d" data-paid="%d" data-weeks="%s">
                <div class="mb-3"><label class="form-label" for="hpWage">시급(원)</label><input class="form-control" id="hpWage" name="wage" type="number" inputmode="numeric" min="1" max="%d" step="10" value="%d" required></div>
                <div class="mb-2"><label class="form-label" for="hpHours">한 주 근무시간(휴게 제외)</label><input class="form-control" id="hpHours" name="hours" type="number" inputmode="decimal" min="0" max="%d" step="0.5" value="%s" required></div>
                <div class="d-flex flex-wrap gap-2 mb-3">%s</div>
                <button class="btn btn-primary w-100" type="submit">계산하기</button>
            </form></div>',
            self::PATH,
            $policy->weeklyHolidayMinMinutes,
            $policy->weeklyHolidayFullMinutes,
            $policy->weeklyHolidayPaidMinutes,
            $weeksPerMonth,
            WeeklyHolidayPayInput::MAX_HOURLY_WAGE,
            $result->input->hourlyWage,
            WeeklyHolidayPayInput::MAX_WEEKLY_HOURS,
            $this->hours($result->input->weeklyHours()),
            $this->quickButtons()
        );
    }

    private function quickButtons(): string
    {
        return implode('', array_map(
            static fn (int $hours): string => sprintf('<button class="btn btn-sm btn-outline-secondary" type="button" data-hours="%d">주 %d시간</button>', $hours, $hours),
            self::QUICK_HOURS
        ));
    }

    private function resultCard(WeeklyHolidayPayResult $result): string
    {
        return sprintf(
            '<div class="col-12 col-lg-7"><section class="border rounded-2 bg-white p-3 h-100" aria-live="polite">
                <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h6 mb-0">계산 결과</h2><span id="hpBadge" class="badge %s">%s</span></div>
                <div class="text-secondary small">1주 주휴수당</div>
                <div id="hpWeekly" class="display-6 fw-semibold mb-1">%s원</div>
                <div id="hpPaidHours" class="text-secondary small mb-3">%s</div>
                <div class="row g-2">%s%s%s</div>
            </section></div>',
            $result->eligible ? 'text-bg-success' : 'text-bg-secondary',
            $result->eligible ? '주휴수당 대상' : '주휴수당 대상 아님',
            number_format($result->weeklyAmount),
            $this->paidHoursText($result),
            $this->stat('hpMonthly', '한 달 예상 주휴수당', number_format($result->monthlyAmount) . '원'),
            $this->stat('hpBase', '1주 기본급', number_format($result->weeklyBasePay) . '원'),
            $this->stat('hpEffective', '주휴수당 포함 시급', number_format($result->effectiveHourlyWage) . '원')
        );
    }

    private function stat(string $id, string $label, string $value): string
    {
        return sprintf('<div class="col-12 col-sm-4"><div class="border rounded-2 p-2 h-100"><div class="text-secondary small">%s</div><div id="%s" class="fw-semibold">%s</div></div></div>', $label, $id, $value);
    }

    private function paidHoursText(WeeklyHolidayPayResult $result): string
    {
        return $result->eligible
            ? sprintf('유급 주휴 %s시간 × 시급 %s원', $this->hours($result->paidHours()), number_format($result->input->hourlyWage))
            : '한 주 근무시간이 기준보다 적어 주휴수당이 생기지 않아요.';
    }

    private function methodSection(PayrollPolicy $policy, float $weeksPerMonth): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-4"><h2 class="h5">주휴수당 계산 방법</h2>
                <p class="mb-2">주휴수당은 한 주 동안 정해진 근무일을 모두 나온 근로자에게 쉬는 날(주휴일)에도 하루치 임금을 주는 제도입니다.</p>
                <ul class="mb-3"><li>한 주 근무시간이 <strong>%1$s시간 이상</strong>이어야 합니다.</li><li>그 주에 정해진 근무일을 <strong>모두 출근(개근)</strong>해야 합니다.</li><li>다음 주에도 계속 일할 예정이어야 합니다.</li></ul>
                <div class="bg-light rounded-2 p-3 mb-2 fw-semibold">주휴수당 = (한 주 근무시간 ÷ %2$s) × %3$s시간 × 시급</div>
                <p class="text-secondary small mb-0">한 주에 %2$s시간 넘게 일해도 %2$s시간으로 계산하므로 주휴수당은 최대 %3$s시간분입니다. 한 달 금액은 한 달을 평균 %4$s주로 보고 계산합니다.</p>
            </section>',
            $this->hours($policy->weeklyHolidayMinMinutes / self::MINUTES_PER_HOUR),
            $this->hours($policy->weeklyHolidayFullMinutes / self::MINUTES_PER_HOUR),
            $this->hours($policy->weeklyHolidayPaidMinutes / self::MINUTES_PER_HOUR),
            number_format($weeksPerMonth, 3)
        );
    }

    /**
     * @param array<int, WeeklyHolidayPayResult> $examples
     */
    private function examplesSection(array $examples, PayrollPolicy $policy): string
    {
        $rows = implode('', array_map(
            fn (WeeklyHolidayPayResult $row): string => sprintf(
                '<tr><td>주 %s시간</td><td class="text-end">%s원</td><td class="text-end">%s원</td></tr>',
                $this->hours($row->input->weeklyHours()),
                number_format($row->weeklyAmount),
                number_format($row->monthlyAmount)
            ),
            $examples
        ));

        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-4"><h2 class="h5">%s년 최저시급(%s원) 기준 주휴수당 예시</h2><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>한 주 근무</th><th class="text-end">1주 주휴수당</th><th class="text-end">한 달 예상</th></tr></thead><tbody>%s</tbody></table></div></section>',
            $policy->minimumWageYear,
            number_format($policy->minimumHourlyWage),
            $rows
        );
    }

    private function faqSection(PayrollPolicy $policy): string
    {
        $items = implode('', array_map(
            static fn (array $qa): string => sprintf('<details class="border-bottom py-2"><summary class="fw-semibold">%s</summary><p class="text-secondary mb-0 mt-2">%s</p></details>', htmlspecialchars($qa[0], ENT_QUOTES), htmlspecialchars($qa[1], ENT_QUOTES)),
            $this->faqItems($policy)
        ));

        return '<section class="border rounded-2 bg-white p-3 mb-4"><h2 class="h5">주휴수당 자주 묻는 질문</h2>' . $items . '</section>';
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function faqItems(PayrollPolicy $policy): array
    {
        $minHours = $this->hours($policy->weeklyHolidayMinMinutes / self::MINUTES_PER_HOUR);
        $fullHours = $this->hours($policy->weeklyHolidayFullMinutes / self::MINUTES_PER_HOUR);
        $paidHours = $this->hours($policy->weeklyHolidayPaidMinutes / self::MINUTES_PER_HOUR);

        return [
            ['알바도 주휴수당을 받을 수 있나요?', sprintf('네. 알바·파트타임도 한 주에 %s시간 이상 일하고 정해진 근무일을 모두 나왔다면 주휴수당을 받을 수 있습니다.', $minHours)],
            [sprintf('주 %s시간 미만이면 주휴수당이 없나요?', $minHours), sprintf('네. 4주 평균으로 한 주 근무시간이 %s시간 미만인 초단시간 근로자는 주휴수당 대상이 아닙니다.', $minHours)],
            ['하루 결근하면 주휴수당은 어떻게 되나요?', '그 주에 정해진 근무일을 다 나오지 않았다면 그 주 주휴수당은 생기지 않습니다. 지각이나 조퇴는 결근이 아니므로 받을 수 있습니다.'],
            [sprintf('주 %s시간 넘게 일하면 주휴수당이 더 많아지나요?', $fullHours), sprintf('아니요. 주휴수당은 %s시간을 상한으로 계산하므로 그 이상 일해도 %s시간분이 최대입니다. 넘는 시간은 연장근로로 따로 따집니다.', $fullHours, $paidHours)],
            ['주휴수당 포함 시급은 무엇인가요?', '한 주 기본급에 주휴수당을 더한 금액을 실제 일한 시간으로 나눈 값입니다. 내가 받는 돈이 한 시간에 얼마인지 비교할 때 씁니다.'],
        ];
    }

    private function callToAction(): string
    {
        return '<section class="border rounded-2 bg-white p-3 mb-3 d-flex justify-content-between align-items-center gap-3 flex-wrap">
            <div><h2 class="h6 mb-1">매주 계산하기 번거롭다면</h2><p class="text-secondary mb-0">머함에 근무시간을 기록하면 주휴수당과 공휴일 가산까지 반영한 월 예상 급여를 자동으로 계산해 드려요.</p></div>
            <a class="btn btn-primary" href="/signup">무료로 시작하기</a>
        </section>
        <section class="border rounded-2 bg-white p-3 mb-3 d-flex justify-content-between align-items-center gap-3 flex-wrap">
            <div><h2 class="h6 mb-1">한 달 월급과 실수령액도 궁금하다면</h2><p class="text-secondary mb-0">하루 근무시간과 주 근무일수로 주휴수당 포함 월급과 3.3%·4대보험 공제 후 실수령액을 계산해 보세요.</p></div>
            <a class="btn btn-outline-primary" href="' . MonthlyPayView::PATH . '">알바 월급 계산기</a>
        </section>
        <p class="text-secondary small mb-0">이 계산기는 참고용입니다. 실제 지급액은 근로계약, 소정근로시간, 사업장 사정에 따라 다를 수 있습니다.</p>';
    }

    private function hours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
    }

    private function script(): string
    {
        return <<<'HTML'
<script>
(function () {
    var form = document.getElementById('holidayPayForm');
    if (!form) { return; }
    var wage = document.getElementById('hpWage'), hours = document.getElementById('hpHours'), d = form.dataset;
    function won(n) { return Math.round(n).toLocaleString('ko-KR') + '원'; }
    function text(id, value) { document.getElementById(id).textContent = value; }
    function badge(ok) {
        var el = document.getElementById('hpBadge');
        el.className = 'badge ' + (ok ? 'text-bg-success' : 'text-bg-secondary');
        el.textContent = ok ? '주휴수당 대상' : '주휴수당 대상 아님';
    }
    function update() {
        var w = Math.max(0, Number(wage.value) || 0), minutes = Math.round(Math.max(0, Number(hours.value) || 0) * 60);
        var ok = minutes >= Number(d.min) && w > 0;
        // 서버 계산과 같게: 주 40시간 상한, 근무시간 비례 유급 시간
        var paid = ok ? Math.floor(Math.min(minutes, Number(d.full)) * Number(d.paid) / Number(d.full)) : 0;
        var weekly = Math.round(paid * w / 60), base = Math.round(minutes * w / 60);
        badge(ok);
        text('hpWeekly', won(weekly));
        text('hpPaidHours', ok ? '유급 주휴 ' + (Math.round(paid / 60 * 100) / 100) + '시간 × 시급 ' + won(w) : '한 주 근무시간이 기준보다 적어 주휴수당이 생기지 않아요.');
        text('hpMonthly', won(weekly * Number(d.weeks)));
        text('hpBase', won(base));
        text('hpEffective', won(minutes > 0 ? (base + weekly) * 60 / minutes : 0));
    }
    form.addEventListener('input', update);
    form.querySelectorAll('[data-hours]').forEach(function (button) {
        button.addEventListener('click', function () { hours.value = button.dataset.hours; update(); });
    });
})();
</script>
HTML;
    }
}
