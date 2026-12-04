<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\PayrollAdjustment;
use App\Dto\PayrollEstimate;
use App\Dto\PayrollLineItem;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollSetting;
use App\Dto\PayrollWageRate;
use App\Dto\PayrollWageSchedule;

final class PayrollView
{
    private const SETTINGS_PATH = '/payroll-settings';
    private const DEDUCTION_LABELS = [
        PayrollSetting::DEDUCTION_NONE => ['공제 없음', '세금·보험을 떼지 않은 금액으로 봅니다.'],
        PayrollSetting::DEDUCTION_INCOME_TAX => ['3.3% 공제', '프리랜서·사업소득으로 신고하는 경우'],
        PayrollSetting::DEDUCTION_SOCIAL_INSURANCE => ['4대보험', '국민연금·건강·장기요양·고용보험 근로자 부담분'],
    ];

    public function estimatePanel(?PayrollEstimate $estimate, string $title): string
    {
        if ($estimate === null) {
            return $this->emptyPanel($title);
        }

        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3" aria-label="%1$s">
                %2$s%3$s
                <div class="row g-3 mb-2">%4$s</div>
                %5$s
            </section>',
            $this->h($title),
            $this->panelHeader($title, sprintf('%s ~ %s · 저장된 근무 기록 기준 추정치', $estimate->from, $estimate->to)),
            $this->minimumWageWarning($estimate),
            $this->totalCards($estimate),
            $this->lineItemDetails($estimate)
        );
    }

    /**
     * @param array<int, PayrollAdjustment> $adjustments
     */
    public function settingsPage(?PayrollSetting $setting, PayrollWageSchedule $schedule, array $adjustments, PayrollPolicy $policy, string $csrfInput): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">급여 설정</h1><p class="text-secondary mb-0">시급과 공제 방식을 저장하면 근무 기록으로 예상 급여를 계산합니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            %s%s%s
            <p class="small text-secondary mb-0">예상 급여는 저장된 근무 기록만으로 계산한 참고용 금액입니다. 가산수당은 일요일을 주휴일로 보고 계산하며, 공휴일·비과세 항목·보험료 상·하한 등은 반영되지 않아 실제 지급액과 다를 수 있습니다.</p>',
            $this->settingForm($setting, $schedule, $policy, $csrfInput),
            $this->wageHistorySection($schedule, $csrfInput),
            $this->adjustmentSection($adjustments, $csrfInput)
        );
    }

    private function emptyPanel(string $title): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3">
                %s
                <p class="text-secondary mb-0">시급을 입력하면 근무 기록을 바탕으로 예상 급여를 보여 드립니다.</p>
            </section>',
            $this->panelHeader($title, '아직 시급이 설정되지 않았습니다.', '시급 입력하기', 'btn-primary')
        );
    }

    private function panelHeader(string $title, string $subtitle, string $actionLabel = '급여 설정', string $actionClass = 'btn-outline-secondary'): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-3 flex-wrap">
                <div><h2 class="h5 mb-1">%s</h2><p class="text-secondary small mb-0">%s</p></div>
                <a class="btn btn-sm %s" href="%s">%s</a>
            </div>',
            $this->h($title),
            $this->h($subtitle),
            $this->h($actionClass),
            self::SETTINGS_PATH,
            $this->h($actionLabel)
        );
    }

    private function minimumWageWarning(PayrollEstimate $estimate): string
    {
        if (!$estimate->belowMinimumWage) {
            return '';
        }

        return '<div class="alert alert-warning py-2 small" role="alert">입력한 시급이 올해 최저시급보다 낮습니다. 시급을 다시 확인해 주세요.</div>';
    }

    private function totalCards(PayrollEstimate $estimate): string
    {
        $cards = [
            ['지급 합계', $estimate->grossPay(), 'text-body'],
            ['공제 합계', -$estimate->totalDeduction(), 'text-danger'],
            ['예상 실수령액', $estimate->netPay(), 'text-primary'],
        ];
        $html = '';

        foreach ($cards as [$label, $amount, $textClass]) {
            $html .= sprintf(
                '<div class="col-12 col-sm-4"><div class="border rounded-2 p-3 h-100"><div class="text-secondary small">%s</div><div class="fs-4 fw-semibold %s">%s</div></div></div>',
                $this->h($label),
                $this->h($textClass),
                $this->h($this->won($amount))
            );
        }

        return $html;
    }

    private function lineItemDetails(PayrollEstimate $estimate): string
    {
        return sprintf(
            '<details class="mt-2">
                <summary class="small text-secondary">항목별 내역 보기</summary>
                <div class="table-responsive mt-2"><table class="table table-sm align-middle mb-0"><tbody>%s%s</tbody></table></div>
            </details>',
            $this->lineItemRows($estimate->earnings),
            $this->lineItemRows($estimate->deductions)
        );
    }

    /**
     * @param array<int, PayrollLineItem> $items
     */
    private function lineItemRows(array $items): string
    {
        $html = '';

        foreach ($items as $item) {
            $html .= sprintf(
                '<tr><th class="fw-normal">%s<div class="small text-secondary">%s</div></th><td class="text-end %s">%s</td></tr>',
                $this->h($item->label),
                $this->h($item->note),
                $item->isDeduction() ? 'text-danger' : '',
                $this->h($this->won($item->amount))
            );
        }

        return $html;
    }

    private function settingForm(?PayrollSetting $setting, PayrollWageSchedule $schedule, PayrollPolicy $policy, string $csrfInput): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3">
                <h2 class="h5 mb-3">기본 설정</h2>
                <form class="row g-3" method="post" action="%s">%s
                    %s%s%s%s%s
                    <div class="col-12"><button class="btn btn-primary" type="submit">저장</button></div>
                </form>
            </section>',
            self::SETTINGS_PATH,
            $csrfInput,
            $this->hourlyWageField($schedule, $policy),
            $this->effectiveFromField($schedule),
            $this->weeklyHolidayField($setting),
            $this->fiveOrMoreField($setting),
            $this->deductionField($setting)
        );
    }

    private function hourlyWageField(PayrollWageSchedule $schedule, PayrollPolicy $policy): string
    {
        $current = $schedule->rateOn(date('Y-m-d'));

        return sprintf(
            '<div class="col-12 col-md-6">
                <label class="form-label" for="hourlyWage">시급(원)</label>
                <input class="form-control" id="hourlyWage" name="hourlyWage" type="number" min="1" step="1" inputmode="numeric" value="%s" placeholder="%s" required>
                <div class="form-text">올해 최저시급은 %s원입니다.</div>
            </div>',
            $current > 0 ? (string)$current : '',
            (string)$policy->minimumHourlyWage,
            $this->h(number_format($policy->minimumHourlyWage))
        );
    }

    /**
     * 처음 설정할 때는 모든 근무에 적용되므로 적용 시작일을 받지 않는다.
     */
    private function effectiveFromField(PayrollWageSchedule $schedule): string
    {
        if ($schedule->isEmpty()) {
            return '<div class="col-12 col-md-6 d-flex align-items-end"><div class="form-text">처음 입력한 시급은 지난 근무 기록 전체에 적용됩니다.</div></div>';
        }

        return sprintf(
            '<div class="col-12 col-md-6">
                <label class="form-label" for="effectiveFrom">시급 적용 시작일</label>
                <input class="form-control" id="effectiveFrom" name="effectiveFrom" type="date" value="%s" required>
                <div class="form-text">시급이 바뀌면 이 날짜부터의 근무에만 새 시급이 적용됩니다.</div>
            </div>',
            $this->h(date('Y-m-01'))
        );
    }

    private function wageHistorySection(PayrollWageSchedule $schedule, string $csrfInput): string
    {
        if ($schedule->isEmpty()) {
            return '';
        }

        $rows = '';

        foreach (array_reverse($schedule->rates()) as $rate) {
            $rows .= $this->wageHistoryRow($rate, $csrfInput);
        }

        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3">
                <h2 class="h5 mb-1">시급 변경 이력</h2>
                <p class="text-secondary small mb-3">근무일마다 그날 적용되던 시급으로 계산합니다.</p>
                <ul class="list-group">%s</ul>
            </section>',
            $rows
        );
    }

    private function wageHistoryRow(PayrollWageRate $rate, string $csrfInput): string
    {
        $deleteForm = $rate->isBase() ? '' : sprintf(
            '<form method="post" action="%s/wage-rates/%d/delete" onsubmit="return confirm(\'이 시급 이력을 삭제할까요?\');">%s<button class="btn btn-sm btn-outline-secondary" type="submit">삭제</button></form>',
            self::SETTINGS_PATH,
            (int)$rate->id,
            $csrfInput
        );

        return sprintf(
            '<li class="list-group-item d-flex justify-content-between align-items-center gap-2"><div>%s</div><div class="d-flex align-items-center gap-2"><span class="fw-semibold">%s</span>%s</div></li>',
            $this->h($rate->isBase() ? '처음부터' : $rate->effectiveFrom . '부터'),
            $this->h($this->won($rate->hourlyWage)),
            $deleteForm
        );
    }

    private function weeklyHolidayField(?PayrollSetting $setting): string
    {
        $checked = $setting === null || $setting->weeklyHolidayAllowanceEnabled ? ' checked' : '';

        return sprintf(
            '<div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" id="weeklyHolidayAllowance" name="weeklyHolidayAllowance" type="checkbox" value="1"%s>
                    <label class="form-check-label" for="weeklyHolidayAllowance">주휴수당 포함</label>
                </div>
                <div class="form-text">월~일 한 주에 15시간 이상 일한 주마다 근무시간에 비례해 최대 8시간분을 더합니다.</div>
            </div>',
            $checked
        );
    }

    private function fiveOrMoreField(?PayrollSetting $setting): string
    {
        return sprintf(
            '<div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" id="fiveOrMoreEmployees" name="fiveOrMoreEmployees" type="checkbox" value="1"%s>
                    <label class="form-check-label" for="fiveOrMoreEmployees">상시 근로자 5인 이상 사업장</label>
                </div>
                <div class="form-text">켜면 연장(하루 8시간·주 40시간 초과), 야간(22시~06시), 휴일(일요일) 근무에 가산수당을 더합니다. 5인 미만 사업장은 가산수당 의무가 없습니다.</div>
            </div>',
            $setting?->fiveOrMoreEmployees ? ' checked' : ''
        );
    }

    private function deductionField(?PayrollSetting $setting): string
    {
        $selected = $setting?->deductionType ?? PayrollSetting::DEDUCTION_NONE;
        $options = '';

        foreach (self::DEDUCTION_LABELS as $value => [$label, $help]) {
            $options .= sprintf(
                '<div class="form-check"><input class="form-check-input" type="radio" name="deductionType" id="deduction_%1$s" value="%1$s"%2$s><label class="form-check-label" for="deduction_%1$s">%3$s <span class="small text-secondary">%4$s</span></label></div>',
                $this->h($value),
                $value === $selected ? ' checked' : '',
                $this->h($label),
                $this->h($help)
            );
        }

        return '<div class="col-12"><label class="form-label d-block">공제 방식</label>' . $options . '</div>';
    }

    /**
     * @param array<int, PayrollAdjustment> $adjustments
     */
    private function adjustmentSection(array $adjustments, string $csrfInput): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3">
                <h2 class="h5 mb-1">추가 수당·공제 항목</h2>
                <p class="text-secondary small mb-3">식대, 교통비 같은 고정 수당이나 가불·물품 구입 같은 차감액을 월 단위 금액으로 더하거나 뺍니다.</p>
                %s%s
            </section>',
            $this->adjustmentList($adjustments, $csrfInput),
            $this->adjustmentForm($csrfInput)
        );
    }

    /**
     * @param array<int, PayrollAdjustment> $adjustments
     */
    private function adjustmentList(array $adjustments, string $csrfInput): string
    {
        if ($adjustments === []) {
            return '<p class="small text-secondary">등록된 항목이 없습니다.</p>';
        }

        $rows = '';

        foreach ($adjustments as $adjustment) {
            $rows .= $this->adjustmentRow($adjustment, $csrfInput);
        }

        return '<ul class="list-group mb-3">' . $rows . '</ul>';
    }

    private function adjustmentRow(PayrollAdjustment $adjustment, string $csrfInput): string
    {
        return sprintf(
            '<li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                <div><span class="badge %s me-2">%s</span>%s</div>
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-semibold">%s</span>
                    <form method="post" action="%s/adjustments/%d/delete" onsubmit="return confirm(\'이 항목을 제외할까요?\');">%s<button class="btn btn-sm btn-outline-secondary" type="submit">제외</button></form>
                </div>
            </li>',
            $adjustment->isDeduction() ? 'text-bg-danger' : 'text-bg-success',
            $adjustment->isDeduction() ? '공제' : '수당',
            $this->h($adjustment->label),
            $this->h($this->won($adjustment->isDeduction() ? -$adjustment->amount : $adjustment->amount)),
            self::SETTINGS_PATH,
            (int)$adjustment->id,
            $csrfInput
        );
    }

    private function adjustmentForm(string $csrfInput): string
    {
        return sprintf(
            '<form class="row g-2 align-items-end" method="post" action="%s/adjustments">%s
                <div class="col-12 col-md-3"><label class="form-label" for="adjustmentType">종류</label><select class="form-select" id="adjustmentType" name="adjustmentType"><option value="%s">추가 수당</option><option value="%s">차감</option></select></div>
                <div class="col-12 col-md-4"><label class="form-label" for="adjustmentLabel">항목 이름</label><input class="form-control" id="adjustmentLabel" name="label" maxlength="60" placeholder="예: 식대" required></div>
                <div class="col-8 col-md-3"><label class="form-label" for="adjustmentAmount">월 금액(원)</label><input class="form-control" id="adjustmentAmount" name="amount" type="number" min="1" step="1" inputmode="numeric" required></div>
                <div class="col-4 col-md-2"><button class="btn btn-outline-primary w-100" type="submit">추가</button></div>
            </form>',
            self::SETTINGS_PATH,
            $csrfInput,
            PayrollAdjustment::TYPE_ALLOWANCE,
            PayrollAdjustment::TYPE_DEDUCTION
        );
    }

    private function won(int $amount): string
    {
        return ($amount < 0 ? '-' : '') . number_format(abs($amount)) . '원';
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
