<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\MonthlyPayInput;
use App\Dto\MonthlyPayResult;
use App\Dto\PayrollLineItem;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollSetting;
use App\Dto\WeeklyHolidayPayInput;
use App\Services\MonthlyPayCalculator;

/**
 * 공개 알바 월급 계산기 화면. 서버에서 첫 결과를 그리고, 입력을 바꾸면 스크립트가 바로 다시 계산한다.
 */
final class MonthlyPayView
{
    public const PATH = '/monthly-pay-calculator';
    private const MINUTES_PER_HOUR = 60;
    private const MONTHS_PER_YEAR = 12;

    /**
     * @param array<int, MonthlyPayResult> $examples
     */
    public function page(MonthlyPayResult $result, PayrollPolicy $policy, array $examples, float $weeksPerMonth): string
    {
        return $this->header($policy)
            . '<div class="row g-3 mb-4">' . $this->form($result->input, $policy, $weeksPerMonth) . $this->resultCard($result) . '</div>'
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
            '<div class="mb-4"><h1 class="h3 mb-1">알바 월급 계산기</h1><p class="text-secondary mb-0">시급, 하루 근무시간, 주 근무일수를 넣으면 주휴수당을 포함한 한 달 월급과 세금 뗀 실수령액을 계산합니다. %s년 최저시급은 %s원입니다.</p></div>',
            $policy->minimumWageYear,
            number_format($policy->minimumHourlyWage)
        );
    }

    private function form(MonthlyPayInput $input, PayrollPolicy $policy, float $weeksPerMonth): string
    {
        return sprintf(
            '<div class="col-12 col-lg-5"><form id="monthlyPayForm" class="border rounded-2 bg-white p-3 h-100" method="get" action="%s" %s>
                <div class="mb-3"><label class="form-label" for="mpWage">시급(원)</label><input class="form-control" id="mpWage" name="wage" type="number" inputmode="numeric" min="1" max="%d" step="10" value="%d" required></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label" for="mpHours">하루 근무시간</label><input class="form-control" id="mpHours" name="hours" type="number" inputmode="decimal" min="0" max="%d" step="0.5" value="%s" required><div class="form-text">휴게시간 제외</div></div>
                    <div class="col-6"><label class="form-label" for="mpDays">주 근무일수</label><select class="form-select" id="mpDays" name="days">%s</select></div>
                </div>
                <div class="mb-3"><label class="form-label" for="mpDeduction">세금·보험</label><select class="form-select" id="mpDeduction" name="deduction">%s</select></div>
                <button class="btn btn-primary w-100" type="submit">계산하기</button>
            </form></div>',
            self::PATH,
            $this->policyAttributes($policy, $weeksPerMonth),
            WeeklyHolidayPayInput::MAX_HOURLY_WAGE,
            $input->hourlyWage,
            MonthlyPayInput::MAX_DAILY_HOURS,
            $this->hours($input->dailyHours()),
            $this->dayOptions($input->workDays),
            $this->deductionOptions($input->deductionType, $policy)
        );
    }

    /**
     * 스크립트가 서버와 같은 기준으로 다시 계산하도록 정책값을 넘긴다.
     */
    private function policyAttributes(PayrollPolicy $policy, float $weeksPerMonth): string
    {
        return sprintf(
            'data-min="%d" data-full="%d" data-paid="%d" data-weeks="%s" data-tax="%s" data-pension="%s" data-health="%s" data-care="%s" data-employment="%s"',
            $policy->weeklyHolidayMinMinutes,
            $policy->weeklyHolidayFullMinutes,
            $policy->weeklyHolidayPaidMinutes,
            $weeksPerMonth,
            $policy->incomeTaxRate,
            $policy->nationalPensionRate,
            $policy->healthInsuranceRate,
            $policy->longTermCareRate,
            $policy->employmentInsuranceRate
        );
    }

    private function dayOptions(int $selected): string
    {
        $html = '';

        for ($days = 1; $days <= MonthlyPayInput::MAX_WORK_DAYS; $days++) {
            $html .= sprintf('<option value="%d"%s>주 %d일</option>', $days, $days === $selected ? ' selected' : '', $days);
        }

        return $html;
    }

    private function deductionOptions(string $selected, PayrollPolicy $policy): string
    {
        $html = '';

        foreach (MonthlyPayInput::DEDUCTION_LABELS as $value => $label) {
            $suffix = $value === PayrollSetting::DEDUCTION_INCOME_TAX ? sprintf('(%s%%)', MonthlyPayCalculator::percent($policy->incomeTaxRate)) : '';
            $html .= sprintf('<option value="%s"%s>%s%s</option>', $value, $value === $selected ? ' selected' : '', $label, $suffix);
        }

        return $html;
    }

    private function resultCard(MonthlyPayResult $result): string
    {
        return sprintf(
            '<div class="col-12 col-lg-7"><section class="border rounded-2 bg-white p-3 h-100" aria-live="polite">
                <h2 class="h6 mb-2">예상 실수령액</h2>
                <div id="mpNet" class="display-6 fw-semibold mb-1">%s원</div>
                <div id="mpSummary" class="text-secondary small mb-3">%s</div>
                <table class="table table-sm mb-2"><tbody>%s</tbody><tbody id="mpDeductions">%s</tbody></table>
                <div class="text-secondary small">세전 연봉 환산 <strong id="mpAnnual">%s원</strong></div>
            </section></div>',
            number_format($result->netPay()),
            $this->summaryText($result),
            $this->payRows($result),
            $this->deductionRows($result->deductions),
            number_format($result->grossPay() * self::MONTHS_PER_YEAR)
        );
    }

    private function summaryText(MonthlyPayResult $result): string
    {
        return sprintf(
            '주 %s시간 · 한 달 약 %s시간 근무 · %s',
            $this->hours($result->input->weeklyMinutes() / self::MINUTES_PER_HOUR),
            $this->hours(round($result->monthlyHours(), 1)),
            $result->weekly->eligible ? '주휴수당 포함' : '주휴수당 대상 아님'
        );
    }

    private function payRows(MonthlyPayResult $result): string
    {
        return $this->row('월 기본급', 'mpBase', $result->monthlyBasePay)
            . $this->row('월 주휴수당', 'mpHoliday', $result->monthlyHolidayPay)
            . $this->row('세전 월급', 'mpGross', $result->grossPay(), true);
    }

    /**
     * @param array<int, PayrollLineItem> $deductions
     */
    private function deductionRows(array $deductions): string
    {
        return implode('', array_map(
            fn (PayrollLineItem $item): string => $this->row($item->label, '', $item->amount),
            $deductions
        ));
    }

    private function row(string $label, string $id, int $amount, bool $strong = false): string
    {
        return sprintf(
            '<tr%s><th class="fw-normal text-secondary">%s</th><td class="text-end"%s>%s원</td></tr>',
            $strong ? ' class="fw-semibold"' : '',
            htmlspecialchars($label, ENT_QUOTES),
            $id === '' ? '' : ' id="' . $id . '"',
            number_format($amount)
        );
    }

    private function methodSection(PayrollPolicy $policy, float $weeksPerMonth): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-4"><h2 class="h5">알바 월급 계산 방법</h2>
                <div class="bg-light rounded-2 p-3 mb-2 fw-semibold">월급 = (한 주 근무시간 × 시급 + 주휴수당) × %1$s주</div>
                <ul class="mb-3"><li>한 달은 평균 %1$s주(365일 ÷ 7일 ÷ 12개월)로 계산합니다.</li><li>한 주에 %2$s시간 이상 일하면 주휴수당이 더해집니다. 자세한 계산은 <a href="%3$s">주휴수당 계산기</a>에서 볼 수 있어요.</li></ul>
                <h3 class="h6">세금·보험은 어떤 걸 고르나요?</h3>
                <ul class="mb-0"><li><strong>사업소득세 %4$s%%</strong>: 4대보험 없이 프리랜서처럼 일할 때 떼는 세금입니다.</li><li><strong>4대보험</strong>: 국민연금 %5$s%%, 건강보험 %6$s%%(장기요양보험은 건강보험료의 %7$s%%), 고용보험 %8$s%%를 뗍니다.</li><li>어떤 방식인지 모르겠다면 급여명세서나 근로계약서를 확인해 보세요.</li></ul>
            </section>',
            number_format($weeksPerMonth, 3),
            $this->hours($policy->weeklyHolidayMinMinutes / self::MINUTES_PER_HOUR),
            WeeklyHolidayPayView::PATH,
            MonthlyPayCalculator::percent($policy->incomeTaxRate),
            MonthlyPayCalculator::percent($policy->nationalPensionRate),
            MonthlyPayCalculator::percent($policy->healthInsuranceRate),
            MonthlyPayCalculator::percent($policy->longTermCareRate),
            MonthlyPayCalculator::percent($policy->employmentInsuranceRate)
        );
    }

    /**
     * @param array<int, MonthlyPayResult> $examples
     */
    private function examplesSection(array $examples, PayrollPolicy $policy): string
    {
        $rows = implode('', array_map(
            fn (MonthlyPayResult $row): string => sprintf(
                '<tr><td>주 %d일 × 하루 %s시간</td><td class="text-end">%s원</td><td class="text-end">%s원</td></tr>',
                $row->input->workDays,
                $this->hours($row->input->dailyHours()),
                number_format($row->monthlyHolidayPay),
                number_format($row->grossPay())
            ),
            $examples
        ));

        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-4"><h2 class="h5">%s년 최저시급(%s원) 기준 알바 월급 예시</h2><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>근무 형태</th><th class="text-end">월 주휴수당</th><th class="text-end">세전 월급</th></tr></thead><tbody>%s</tbody></table></div></section>',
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

        return '<section class="border rounded-2 bg-white p-3 mb-4"><h2 class="h5">알바 월급 자주 묻는 질문</h2>' . $items . '</section>';
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function faqItems(PayrollPolicy $policy): array
    {
        $tax = MonthlyPayCalculator::percent($policy->incomeTaxRate);

        return [
            ['알바 월급은 어떻게 계산하나요?', sprintf('한 주 근무시간에 시급을 곱하고, 주 %s시간 이상이면 주휴수당을 더한 뒤 한 달 평균 주 수(약 4.345주)를 곱합니다.', $this->hours($policy->weeklyHolidayMinMinutes / self::MINUTES_PER_HOUR))],
            [sprintf('알바 월급에서 %s%%를 떼는 이유는 무엇인가요?', $tax), sprintf('4대보험에 가입하지 않고 사업소득으로 처리하면 소득세 3%%와 지방소득세 0.3%%를 합친 %s%%를 원천징수합니다. 다음 해 5월 종합소득세 신고로 일부를 돌려받을 수도 있습니다.', $tax)],
            ['4대보험과 3.3% 중 무엇이 실수령액이 많나요?', '한 달 실수령액만 보면 보통 3.3%가 더 많지만, 4대보험은 실업급여·건강보험 같은 보장을 받을 수 있습니다. 어떤 방식인지는 사업장이 정하므로 근로계약서를 확인해 보세요.'],
            ['한 달이 4주인데 왜 4.345주로 계산하나요?', '한 달은 28일~31일이라 4주보다 조금 깁니다. 1년 365일을 7일과 12개월로 나눈 평균 4.345주로 계산해야 실제 월급에 가깝습니다.'],
            ['야간이나 휴일에 일한 것도 포함되나요?', '이 계산기는 기본 시급과 주휴수당만 계산합니다. 5인 이상 사업장의 야간·연장·휴일 가산수당은 머함에 근무 기록을 남기면 자동으로 계산해 드려요.'],
        ];
    }

    private function callToAction(): string
    {
        return '<section class="border rounded-2 bg-white p-3 mb-3 d-flex justify-content-between align-items-center gap-3 flex-wrap">
            <div><h2 class="h6 mb-1">근무시간이 매주 다르다면</h2><p class="text-secondary mb-0">머함에 출근·퇴근을 기록하면 실제 근무시간으로 주휴수당, 야간·휴일 가산, 공제까지 반영한 월 예상 급여를 계산해 드려요.</p></div>
            <a class="btn btn-primary" href="/signup">무료로 시작하기</a>
        </section>
        <section class="border rounded-2 bg-white p-3 mb-3 d-flex justify-content-between align-items-center gap-3 flex-wrap">
            <div><h2 class="h6 mb-1">주휴수당만 따로 확인하려면</h2><p class="text-secondary mb-0">한 주 근무시간으로 주휴수당 대상 여부와 금액, 주휴수당 포함 시급을 바로 볼 수 있어요.</p></div>
            <a class="btn btn-outline-primary" href="' . WeeklyHolidayPayView::PATH . '">주휴수당 계산기</a>
        </section>
        <p class="text-secondary small mb-0">이 계산기는 참고용입니다. 실제 지급액은 근로계약, 근무 일정, 사업장 사정에 따라 다를 수 있습니다.</p>';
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
    var form = document.getElementById('monthlyPayForm');
    if (!form) { return; }
    var d = form.dataset, UNIT = 10;
    function val(id) { return Math.max(0, Number(document.getElementById(id).value) || 0); }
    function won(n) { return Math.round(n).toLocaleString('ko-KR') + '원'; }
    function floor10(n) { return Math.floor(n / UNIT) * UNIT; }
    function text(id, value) { document.getElementById(id).textContent = value; }
    function holiday(weeklyMinutes, wage) {
        if (weeklyMinutes < Number(d.min)) { return 0; }
        var paid = Math.floor(Math.min(weeklyMinutes, Number(d.full)) * Number(d.paid) / Number(d.full));
        return Math.round(Math.round(paid * wage / 60) * Number(d.weeks));
    }
    // 서버와 같은 순서·절사로 공제액을 구한다
    function deductions(type, gross) {
        if (type === 'income_tax') { return [['사업소득세(' + Math.round(Number(d.tax) * 1000) / 10 + '%)', floor10(gross * Number(d.tax))]]; }
        if (type !== 'social_insurance') { return []; }
        var health = floor10(gross * Number(d.health));
        return [['국민연금', floor10(gross * Number(d.pension))], ['건강보험', health], ['장기요양보험', floor10(health * Number(d.care))], ['고용보험', floor10(gross * Number(d.employment))]];
    }
    function renderDeductions(list) {
        var body = document.getElementById('mpDeductions');
        body.innerHTML = '';
        list.forEach(function (item) {
            var tr = document.createElement('tr'), th = document.createElement('th'), td = document.createElement('td');
            th.className = 'fw-normal text-secondary'; th.textContent = item[0];
            td.className = 'text-end'; td.textContent = won(-item[1]);
            tr.appendChild(th); tr.appendChild(td); body.appendChild(tr);
        });
    }
    function update() {
        var wage = val('mpWage'), weekly = Math.round(val('mpHours') * 60) * Number(document.getElementById('mpDays').value);
        var base = Math.round(Math.round(weekly * wage / 60) * Number(d.weeks)), extra = weekly > 0 ? holiday(weekly, wage) : 0, gross = base + extra;
        var list = deductions(document.getElementById('mpDeduction').value, gross);
        var total = list.reduce(function (sum, item) { return sum + item[1]; }, 0);
        text('mpBase', won(base)); text('mpHoliday', won(extra)); text('mpGross', won(gross));
        text('mpNet', won(gross - total)); text('mpAnnual', won(gross * 12));
        text('mpSummary', '주 ' + Math.round(weekly / 60 * 100) / 100 + '시간 · 한 달 약 ' + Math.round(weekly * Number(d.weeks) / 60 * 10) / 10 + '시간 근무 · ' + (weekly >= Number(d.min) ? '주휴수당 포함' : '주휴수당 대상 아님'));
        renderDeductions(list);
    }
    form.addEventListener('input', update);
    form.addEventListener('change', update);
})();
</script>
HTML;
    }
}
