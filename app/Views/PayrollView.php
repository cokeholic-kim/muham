<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\FoodEquivalent;
use App\Dto\FoodPrice;
use App\Dto\PayrollAdjustment;
use App\Dto\PayrollEstimate;
use App\Dto\PayrollLineItem;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollSetting;
use App\Dto\PayrollWageRate;
use App\Dto\PayrollWageSchedule;
use App\Dto\Workplace;

final class PayrollView
{
    private const SETTINGS_PATH = '/payroll-settings';
    private const DEDUCTION_LABELS = [
        PayrollSetting::DEDUCTION_NONE => ['공제 없음', '세금·보험을 떼지 않은 금액으로 봅니다.'],
        PayrollSetting::DEDUCTION_INCOME_TAX => ['3.3% 공제', '프리랜서·사업소득으로 신고하는 경우'],
        PayrollSetting::DEDUCTION_SOCIAL_INSURANCE => ['4대보험', '국민연금·건강·장기요양·고용보험 근로자 부담분'],
    ];

    /**
     * 근무지가 1곳이면 단일 패널, 여러 곳이면 합계와 근무지별 내역을 함께 보여 준다.
     *
     * @param array<int, array{workplace: Workplace, estimate: ?PayrollEstimate}> $items
     * @param array<int, FoodPrice> $foodPrices 실수령액을 외식 메뉴로 환산할 가격표
     */
    public function estimatePanels(array $items, string $title, array $foodPrices = []): string
    {
        if (count($items) === 1) {
            return $this->estimatePanel($items[0]['estimate'], $title, $this->settingsPath($items[0]['workplace']), $foodPrices);
        }

        $estimates = array_values(array_filter(array_column($items, 'estimate')));

        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3" aria-label="%1$s">
                %2$s%3$s
                <div class="row g-3 mb-2">%4$s</div>%6$s
                <div class="list-group mt-3">%5$s</div>
            </section>',
            $this->h($title),
            $this->panelHeader($title, sprintf('근무지 %d곳 합계 · 저장된 근무 기록 기준 추정치', count($items)), '급여 설정', 'btn-outline-secondary', self::SETTINGS_PATH),
            $this->belowMinimumAlert($items),
            $this->totalCards($this->sumOf($estimates, 'grossPay'), $this->sumOf($estimates, 'totalDeduction'), $this->sumOf($estimates, 'netPay')),
            implode('', array_map(fn (array $item): string => $this->workplaceDetail($item['workplace'], $item['estimate']), $items)),
            $this->foodLine($this->sumOf($estimates, 'netPay'), $foodPrices)
        );
    }

    /**
     * @param array<int, FoodPrice> $foodPrices
     */
    public function estimatePanel(?PayrollEstimate $estimate, string $title, string $settingsPath = self::SETTINGS_PATH, array $foodPrices = []): string
    {
        if ($estimate === null) {
            return $this->emptyPanel($title, $settingsPath);
        }

        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3" aria-label="%1$s">
                %2$s%3$s
                <div class="row g-3 mb-2">%4$s</div>%6$s
                %5$s
            </section>',
            $this->h($title),
            $this->panelHeader($title, sprintf('%s ~ %s · 저장된 근무 기록 기준 추정치', $estimate->from, $estimate->to), '급여 설정', 'btn-outline-secondary', $settingsPath),
            $estimate->belowMinimumWage ? $this->minimumWageAlert() : '',
            $this->totalCards($estimate->grossPay(), $estimate->totalDeduction(), $estimate->netPay()),
            $this->lineItemDetails($estimate),
            $this->foodLine($estimate->netPay(), $foodPrices)
        );
    }

    /**
     * @param array<int, Workplace> $workplaces
     * @param array<int, PayrollAdjustment> $adjustments
     */
    public function settingsPage(
        array $workplaces,
        Workplace $workplace,
        ?PayrollSetting $setting,
        PayrollWageSchedule $schedule,
        array $adjustments,
        PayrollPolicy $policy,
        string $csrfInput,
        string $wageComparisonCard = ''
    ): string {
        $formHidden = $csrfInput . sprintf('<input type="hidden" name="workplaceId" value="%d">', $workplace->id);

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-3 flex-wrap">
                <div><h1 class="h3 mb-1">급여 설정</h1><p class="text-secondary mb-0">%s · 시급과 공제 방식을 저장하면 근무 기록으로 예상 급여를 계산합니다.</p></div>
                <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="/workplaces">근무지 관리</a><a class="btn btn-outline-secondary" href="/work-entries">홈</a></div>
            </div>
            %s%s%s%s%s
            <p class="small text-secondary mb-0">예상 급여는 저장된 근무 기록만으로 계산한 참고용 금액입니다. 가산수당은 일요일(주휴일)과 공휴일을 휴일로 보고 계산하며, 비과세 항목·보험료 상·하한 등은 반영되지 않아 실제 지급액과 다를 수 있습니다.</p>',
            $this->h($workplace->name),
            $this->workplaceTabs($workplaces, $workplace),
            $this->settingForm($setting, $schedule, $policy, $formHidden),
            $wageComparisonCard,
            $this->wageHistorySection($schedule, $formHidden),
            $this->adjustmentSection($adjustments, $formHidden)
        );
    }

    /**
     * @param array<int, Workplace> $workplaces
     */
    private function workplaceTabs(array $workplaces, Workplace $current): string
    {
        if (count($workplaces) <= 1) {
            return '';
        }

        $tabs = '';

        foreach ($workplaces as $workplace) {
            $tabs .= sprintf(
                '<li class="nav-item"><a class="nav-link%s" href="%s">%s</a></li>',
                $workplace->id === $current->id ? ' active' : '',
                $this->h($this->settingsPath($workplace)),
                $this->h($workplace->name)
            );
        }

        return '<ul class="nav nav-pills mb-3" aria-label="근무지 선택">' . $tabs . '</ul>';
    }

    private function workplaceDetail(Workplace $workplace, ?PayrollEstimate $estimate): string
    {
        if ($estimate === null) {
            return sprintf(
                '<div class="list-group-item d-flex justify-content-between align-items-center gap-2"><span>%s <span class="small text-secondary">시급 미설정</span></span><a class="btn btn-sm btn-primary" href="%s">시급 입력하기</a></div>',
                $this->h($workplace->name),
                $this->h($this->settingsPath($workplace))
            );
        }

        return sprintf(
            '<details class="list-group-item"><summary class="d-flex justify-content-between gap-2"><span>%s</span><span class="fw-semibold">%s</span></summary>
                <div class="table-responsive mt-2"><table class="table table-sm align-middle mb-2"><tbody>%s%s</tbody></table></div>
                <a class="btn btn-sm btn-outline-secondary" href="%s">이 근무지 급여 설정</a>
            </details>',
            $this->h($workplace->name),
            $this->h('실수령 ' . $this->won($estimate->netPay())),
            $this->lineItemRows($estimate->earnings),
            $this->lineItemRows($estimate->deductions),
            $this->h($this->settingsPath($workplace))
        );
    }

    private function settingsPath(Workplace $workplace): string
    {
        return self::SETTINGS_PATH . '?workplace=' . $workplace->id;
    }

    /**
     * @param array<int, PayrollEstimate> $estimates
     */
    private function sumOf(array $estimates, string $method): int
    {
        return array_sum(array_map(fn (PayrollEstimate $estimate): int => $estimate->{$method}(), $estimates));
    }

    /**
     * 최저시급 미만 근무지가 있으면 어느 근무지인지 이름을 붙여 경고한다.
     *
     * @param array<int, array{workplace: Workplace, estimate: ?PayrollEstimate}> $items
     */
    private function belowMinimumAlert(array $items): string
    {
        $names = [];

        foreach ($items as $item) {
            if ($item['estimate']?->belowMinimumWage) {
                $names[] = $item['workplace']->name;
            }
        }

        return $names === [] ? '' : $this->minimumWageAlert(implode(', ', $names));
    }

    private function emptyPanel(string $title, string $settingsPath): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3">
                %s
                <p class="text-secondary mb-0">시급을 입력하면 근무 기록을 바탕으로 예상 급여를 보여 드립니다.</p>
            </section>',
            $this->panelHeader($title, '아직 시급이 설정되지 않았습니다.', '시급 입력하기', 'btn-primary', $settingsPath)
        );
    }

    private function panelHeader(string $title, string $subtitle, string $actionLabel, string $actionClass, string $settingsPath): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-3 flex-wrap">
                <div><h2 class="h5 mb-1">%s</h2><p class="text-secondary small mb-0">%s</p></div>
                <a class="btn btn-sm %s" href="%s">%s</a>
            </div>',
            $this->h($title),
            $this->h($subtitle),
            $this->h($actionClass),
            $this->h($settingsPath),
            $this->h($actionLabel)
        );
    }

    /**
     * 예상 실수령액을 외식 메뉴 개수로 바꿔 보여 주는 한 줄(재미 요소).
     *
     * @param array<int, FoodPrice> $foodPrices
     */
    private function foodLine(int $netPay, array $foodPrices): string
    {
        $food = FoodEquivalent::pick($netPay, $foodPrices);

        if ($food === null) {
            return '';
        }

        return sprintf(
            '<p class="small text-secondary mb-0">예상 실수령액이면 <strong class="text-body">%s</strong> 어치예요 <span class="text-body-tertiary">· %s</span></p>',
            $this->h($food->label()),
            $this->h($food->food->sourceLabel())
        );
    }

    private function minimumWageAlert(string $workplaceNames = ''): string
    {
        $prefix = $workplaceNames === '' ? '' : $this->h($workplaceNames) . ': ';

        return '<div class="alert alert-warning py-2 small" role="alert">' . $prefix . '입력한 시급이 올해 최저시급보다 낮습니다. 시급을 다시 확인해 주세요.</div>';
    }

    private function totalCards(int $gross, int $deduction, int $net): string
    {
        $cards = [
            ['지급 합계', $gross, 'text-body'],
            ['공제 합계', -$deduction, 'text-danger'],
            ['예상 실수령액', $net, 'text-primary'],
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
                <div class="form-text">켜면 연장(하루 8시간·주 40시간 초과), 야간(22시~06시), 휴일(일요일·공휴일) 근무에 가산수당을 더합니다. 5인 미만 사업장은 가산수당 의무가 없습니다.</div>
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
