<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\ClockMeterData;
use App\Dto\ClockReceipt;
use App\Dto\FoodEquivalent;
use App\Dto\FoodPrice;
use App\Dto\MeterPreference;
use App\Dto\WorkClock;

final class WorkClockView
{
    private const BASE_PATH = '/work-clock';
    private const SETTINGS_PATH = '/payroll-settings';
    public const CUSTOMIZE_PATH = '/meter-settings';
    // 미터기 금액이 올라가는 단위(원)
    private const AMOUNT_STEP = 10;
    private const SECONDS_PER_HOUR = 3600;
    // 꾸미기 미리보기에서 보여 줄 가상 경과 시간(1시간 23분 45초)
    private const PREVIEW_ELAPSED_SECONDS = 5025;
    private const PREVIEW_WORKPLACE = '스타카페';

    public function __construct(
        private readonly ClockMeterAssets $assets
    ) {
    }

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
        array $foodPrices = [],
        ?MeterPreference $preference = null
    ): string {
        if ($clock === null) {
            return $this->assets->styles() . ($receipt === null ? '' : $this->receiptCard($receipt, $foodPrices)) . $this->idlePanel($csrfInput, $workplaceField, $preference ?? MeterPreference::defaults());
        }

        $data = new ClockMeterData(
            strtotime($clock->startedAt) ?: time(),
            time(),
            $this->workplaceLabel($clock, $workplaceNames),
            $hourlyWage,
            $foodPrices,
            $preference ?? MeterPreference::defaults(),
            $this->settingsPath($clock->workplaceId)
        );

        return $this->meter($data, $this->meterActions($csrfInput));
    }

    /**
     * 근무지가 1곳이어도 이름을 보여 주고, 근무지 없이 시작한 기록은 유일한 근무지 이름으로 대신한다.
     *
     * @param array<int, string> $workplaceNames
     */
    private function workplaceLabel(WorkClock $clock, array $workplaceNames): string
    {
        $name = $workplaceNames[(int)$clock->workplaceId] ?? null;
        if ($name === null && count($workplaceNames) === 1) {
            $name = reset($workplaceNames);
        }

        return (string)$name;
    }

    /**
     * 꾸미기 화면 미리보기: 가상 출근 기록으로 미터기를 그리고 버튼은 누를 수 없게 한다.
     *
     * @param array<int, FoodPrice> $foodPrices
     */
    public function preview(MeterPreference $preference, int $hourlyWage, array $foodPrices): string
    {
        $now = time();
        $data = new ClockMeterData($now - self::PREVIEW_ELAPSED_SECONDS, $now, self::PREVIEW_WORKPLACE, $hourlyWage, $foodPrices, $preference, self::SETTINGS_PATH);

        return $this->meter($data, $this->previewActions());
    }

    /**
     * 소개 페이지 첫 화면: 가상 출근 기록으로 실제처럼 움직이는 미터기.
     *
     * @param array<int, FoodPrice> $foodPrices
     */
    public function demo(int $hourlyWage, array $foodPrices): string
    {
        $now = time();
        $data = new ClockMeterData($now - self::PREVIEW_ELAPSED_SECONDS, $now, self::PREVIEW_WORKPLACE, $hourlyWage, $foodPrices, MeterPreference::defaults(), self::SETTINGS_PATH);

        return $this->meter($data, '<p class="clock-meter-sub mb-0">올해 최저시급으로 1시간 23분 일한 예시 화면입니다.</p>');
    }

    private function meter(ClockMeterData $data, string $actions): string
    {
        return $this->assets->styles() . $this->runningPanel($data, $actions) . $this->assets->meterScript() . $this->assets->horseScript() . $this->assets->fullscreenScript();
    }

    /**
     * 출근 전 미터기: 고른 테마 그대로, 말은 멈춰 서 있다가 출근하면 달린다.
     */
    private function idlePanel(string $csrfInput, string $workplaceField, MeterPreference $preference): string
    {
        return sprintf(
            '<section id="clockMeter" class="clock-meter clock-idle meter-theme-%s rounded-3 p-3 mb-3" data-idle="1" aria-label="출퇴근">
                <div><h2 class="h4 mb-1">출근하셨나요?</h2><p class="clock-meter-sub mb-0">퇴근할 때 한 번 더 누르면 근무 기록이 저장됩니다.</p></div>
                %s
                <form class="clock-idle-form" method="post" action="%s/in">%s<div>%s</div><button class="btn btn-clock btn-lg text-nowrap" type="submit">출근하기</button></form>
            </section>%s',
            $this->h($preference->theme),
            $this->horseBlock($preference),
            self::BASE_PATH,
            $csrfInput,
            $workplaceField,
            $this->assets->horseScript()
        );
    }

    private function runningPanel(ClockMeterData $data, string $actions): string
    {
        return sprintf(
            '<section id="clockMeter" class="clock-meter meter-theme-%s rounded-3 p-3 mb-3" aria-label="출퇴근" data-started="%d" data-server-now="%d" data-wage="%d" data-step="%d" data-foods="%s">
                %s
                <div class="meter-top d-flex justify-content-between align-items-start gap-3 flex-wrap mb-2">%s%s</div>
                %s
                %s
            </section>',
            $this->h($data->preference->theme),
            $data->startedAt,
            $data->now,
            $data->hourlyWage,
            self::AMOUNT_STEP,
            $this->h($this->foodsJson($data->foodPrices)),
            $this->assets->fullscreenButton(),
            $this->elapsedBlock($data),
            $this->amountBlock($data),
            $this->horseBlock($data->preference),
            $actions
        );
    }

    /**
     * 꾸미기에서 끈 요소도 미리보기에서 바로 켤 수 있게 지우지 않고 hidden으로 둔다.
     */
    private function element(MeterPreference $preference, string $key, string $tag, string $class, string $inner, string $extra = ''): string
    {
        return sprintf('<%1$s class="%2$s" data-meter-el="%3$s"%4$s%5$s>%6$s</%1$s>', $tag, $class, $key, $preference->shows($key) ? '' : ' hidden', $extra, $inner);
    }

    private function elapsedBlock(ClockMeterData $data): string
    {
        $preference = $data->preference;
        $workplace = $data->workplaceLabel === '' ? '' : $this->element($preference, 'workplace', 'span', '', $this->h($data->workplaceLabel));

        return sprintf(
            '<div>
                <div class="clock-meter-badge"><span class="clock-meter-dot" aria-hidden="true"></span>근무 중%s</div>
                %s%s
            </div>',
            $workplace,
            $this->element($preference, 'elapsed', 'div', '', sprintf('<div class="clock-meter-label">경과 시간</div><div class="clock-meter-time" id="clockElapsed">%s</div>', $this->h($this->formatClock($data->elapsedSeconds())))),
            $this->element($preference, 'startedAt', 'div', 'clock-meter-sub', $this->h(date('n월 j일 H:i', $data->startedAt) . ' 출근'))
        );
    }

    private function amountBlock(ClockMeterData $data): string
    {
        $preference = $data->preference;

        if ($data->hourlyWage <= 0) {
            $link = sprintf('<div class="clock-meter-label">지금까지 예상 금액</div><a class="btn btn-sm btn-outline-warning mt-1" href="%s">시급을 입력하면 금액이 올라가요</a>', $this->h($data->wageSettingsPath));

            return '<div class="ms-auto text-end">' . $this->element($preference, 'amount', 'div', '', $link) . '</div>';
        }

        $amount = $this->meterAmount($data->elapsedSeconds(), $data->hourlyWage);
        $food = FoodEquivalent::pick($amount, $data->foodPrices);

        return sprintf(
            '<div class="ms-auto text-end">%s%s%s</div>',
            $this->element($preference, 'amount', 'div', '', sprintf('<div class="clock-meter-label">지금까지 예상 금액</div><div class="clock-meter-amount"><span aria-hidden="true">₩ </span><span id="clockOdo" class="odo" aria-label="약 %1$s원">%1$s</span></div>', $this->h(number_format($amount)))),
            $this->element($preference, 'food', 'div', 'clock-meter-food', $food === null ? '' : $this->h($food->label() . ' 어치'), ' id="meterFood" aria-live="polite"'),
            $this->element($preference, 'wage', 'div', 'clock-meter-sub', $this->h(sprintf('시급 %s원, 휴게시간을 빼기 전 금액', number_format($data->hourlyWage))))
        );
    }

    private function horseBlock(MeterPreference $preference): string
    {
        return $this->element($preference, 'horse', 'div', 'meter-horse-track', '<canvas id="meterHorse" width="320" height="56"></canvas>', ' aria-hidden="true"');
    }

    /**
     * @param array<int, FoodPrice> $foodPrices
     */
    private function foodsJson(array $foodPrices): string
    {
        $json = json_encode(array_map(fn (FoodPrice $food): array => $food->toClientArray(), $foodPrices), JSON_UNESCAPED_UNICODE);

        return $json === false ? '[]' : $json;
    }

    private function meterActions(string $csrfInput): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <p class="clock-meter-sub mb-0">퇴근하면 휴게시간은 법정 기준으로 자동 계산되며, 저장 후 수정할 수 있습니다. <a class="meter-link" href="%3$s">꾸미기</a></p>
                <div class="d-flex gap-2 ms-auto">
                    <form method="post" action="%1$s/out">%2$s<button class="btn btn-clock btn-lg" type="submit">퇴근하기</button></form>
                    <form method="post" action="%1$s/cancel" onsubmit="return confirm(\'출근 기록을 취소할까요? 근무 기록은 저장되지 않습니다.\');">%2$s<button class="btn btn-outline-light btn-lg meter-cancel" type="submit">출근 취소</button></form>
                </div>
            </div>',
            self::BASE_PATH,
            $csrfInput,
            self::CUSTOMIZE_PATH
        );
    }

    private function previewActions(): string
    {
        return '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <p class="clock-meter-sub mb-0">미리보기입니다. 실제 출근 기록이 아닙니다.</p>
                <div class="d-flex gap-2 ms-auto">
                    <button class="btn btn-clock btn-lg" type="button" disabled>퇴근하기</button>
                    <button class="btn btn-outline-light btn-lg meter-cancel" type="button" disabled>출근 취소</button>
                </div>
            </div>';
    }

    /**
     * @param array<int, FoodPrice> $foodPrices
     */
    private function receiptCard(ClockReceipt $receipt, array $foodPrices): string
    {
        return sprintf(
            '<section class="clock-receipt border border-primary-subtle rounded-3 bg-white p-3 mb-3" aria-label="오늘 근무 정산">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <div><div class="small text-secondary">수고하셨어요. 오늘 근무를 저장했습니다</div><div class="fw-semibold">%s ~ %s, 휴게 %d분 빼고 %s 근무</div></div>
                    %s
                </div>
            </section>%s',
            $this->h($receipt->startTime),
            $this->h($receipt->endTime),
            $receipt->breakMinutes,
            $this->h(sprintf('%d시간 %02d분', intdiv($receipt->workMinutes, 60), $receipt->workMinutes % 60)),
            $this->receiptAmount($receipt, FoodEquivalent::pick($receipt->amount(), $foodPrices)),
            $receipt->hourlyWage > 0 ? $this->assets->receiptScript() : ''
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

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
