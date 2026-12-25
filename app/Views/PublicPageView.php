<?php
declare(strict_types=1);

namespace App\Views;

use App\Dto\MonthlyPayResult;

/**
 * 로그인 전 소개 페이지(첫 화면, 기능, 사용 방법, 자주 묻는 질문).
 */
final class PublicPageView
{
    /** 묶음 제목 => [기능 이름, 설명] 목록 */
    private const FEATURE_GROUPS = [
        '알바 근무시간 기록' => [
            ['출근·퇴근 버튼', '출근할 때와 퇴근할 때 한 번씩 누르면 근무시간이 저장됩니다. 휴게시간은 법정 기준으로 채워 줍니다.'],
            ['직접 입력', '버튼을 못 눌렀다면 날짜와 시간을 골라 나중에 넣을 수 있습니다.'],
            ['여러 날 한 번에 입력', '메모장에 적어 둔 근무시간을 붙여 넣으면 날짜별 기록으로 바꿔 줍니다.'],
            ['근무 달력', '한 달 근무와 공휴일을 달력에서 봅니다. 날짜를 누르면 바로 입력합니다.'],
        ],
        '급여와 주휴수당 계산' => [
            ['이번 달 예상 월급', '시급을 넣어 두면 주휴수당을 더하고 3.3%나 4대보험을 뺀 금액을 보여 줍니다.'],
            ['연장·야간·휴일 가산', '5인 이상 사업장이면 가산수당까지 계산합니다. 공휴일은 자동으로 반영됩니다.'],
            ['근무지 여러 곳', '두 곳 이상에서 일해도 근무지마다 시급과 공제를 따로 정하고 합계를 봅니다.'],
            ['최저임금 비교', '내 시급이 올해 최저임금과 전국 평균에 비해 어느 정도인지 확인합니다.'],
        ],
        '근무 내역 전달' => [
            ['요약 복사', '기간을 고르고 복사해 사장님께 메신저로 보냅니다.'],
            ['근무확인서와 CSV', '근무 내역을 인쇄하거나 엑셀에서 열 수 있는 파일로 받습니다.'],
            ['정기 발송', '매월 정한 날에 근무 요약을 텔레그램이나 디스코드로 받습니다.'],
        ],
        '출근 미터기' => [
            ['실시간 금액', '일하는 동안 번 돈이 택시 미터기처럼 올라갑니다. 전체화면으로도 볼 수 있습니다.'],
            ['외식 메뉴 환산', '번 돈이 김밥 몇 줄, 삼계탕 몇 그릇인지 알려 줍니다.'],
            ['꾸미기', '색 테마 4가지와 화면에 보일 내용을 고릅니다.'],
        ],
    ];

    private const GUIDE_STEPS = [
        ['계정을 만듭니다.', '이름, 이메일, 비밀번호만 적으면 됩니다. 내 근무 기록은 나만 볼 수 있습니다.'],
        ['시급을 넣습니다.', '더보기의 급여 설정에서 시급과 공제 방식을 고릅니다. 주휴수당 포함 여부도 여기서 정합니다.'],
        ['출근할 때 누르고, 퇴근할 때 누릅니다.', '근무시간과 휴게시간이 자동으로 저장됩니다. 깜빡했다면 입력 화면에서 직접 넣으면 됩니다.'],
        ['이번 달 월급을 확인합니다.', '홈에서 예상 실수령액을, 조회에서 기간별 근무시간을 봅니다.'],
        ['근무 내역을 보냅니다.', '조회 화면에서 요약을 복사하거나 근무확인서를 인쇄합니다.'],
    ];

    private const FAQ_ITEMS = [
        ['무료인가요?', '네. 근무 기록, 급여 계산, 근무확인서까지 무료로 쓸 수 있습니다.'],
        ['누가 쓰면 좋나요?', '알바, 파트타임, 단기 근무처럼 일하는 시간이 매달 달라지는 분에게 맞습니다. 여러 곳에서 일해도 근무지별로 나눠 기록할 수 있습니다.'],
        ['내 근무 기록을 다른 사람이 볼 수 있나요?', '아니요. 근무 기록과 급여 설정은 로그인한 본인만 볼 수 있습니다.'],
        ['주휴수당도 계산되나요?', '네. 급여 설정에 시급을 입력하면 한 주에 15시간 이상 일한 주의 주휴수당을 포함해 예상 급여를 계산합니다. 실제 지급액은 근로계약과 사업장 사정에 따라 다를 수 있습니다.'],
        ['공휴일에 일하면 가산수당이 붙나요?', '5인 이상 사업장으로 설정하면 일요일과 관공서 공휴일 근무에 휴일 가산을 반영합니다. 공휴일은 정부 공공데이터로 자동 표시됩니다.'],
        ['출근 미터기는 무엇인가요?', '출근 버튼을 누르면 지금까지 번 돈이 택시 미터기처럼 올라가는 화면입니다. 색과 보일 내용을 바꿀 수 있고 전체화면으로도 볼 수 있습니다.'],
        ['AI 입력은 누구나 쓸 수 있나요?', '아니요. 관리자가 허용한 계정만 쓸 수 있습니다. AI 없이도 "04/05 14:00 - 16:30"처럼 적은 메모는 한 번에 입력됩니다.'],
        ['휴대폰에 앱처럼 설치할 수 있나요?', '네. 휴대폰 브라우저 메뉴에서 홈 화면에 추가를 고르면 앱처럼 열 수 있습니다.'],
    ];

    public function landing(string $demoMeter, ?MonthlyPayResult $example, bool $isLoggedIn): string
    {
        return sprintf(
            '<section class="hero">
                <div>
                    <h1 class="mb-3">알바 출근하면 번 돈이 실시간으로 올라가요</h1>
                    <p class="hero-text mb-4">출근과 퇴근만 누르면 근무시간이 기록되고, 주휴수당과 세금까지 계산한 이번 달 월급을 보여 줍니다.</p>
                    <div class="d-flex flex-wrap gap-2"><a class="btn btn-primary btn-lg" href="%s">%s</a><a class="btn btn-outline-secondary btn-lg" href="%s">가입 없이 월급 계산</a></div>
                </div>
                <div>%s</div>
            </section>%s
            <section class="intro-split"><div><h2>기록한 다음은 머함이 합니다</h2><p class="text-secondary">근무 내역을 정리하고 보내는 일까지 이어집니다.</p><a href="/features">기능 전체 보기</a></div>%s</section>%s',
            $isLoggedIn ? AppLayoutView::HOME_PATH : '/signup',
            $isLoggedIn ? '내 근무 기록 보기' : '무료로 시작하기',
            MonthlyPayView::PATH,
            $demoMeter,
            $example === null ? '' : $this->payExample($example),
            $this->featureList([self::FEATURE_GROUPS['알바 근무시간 기록'][2], self::FEATURE_GROUPS['급여와 주휴수당 계산'][2], ...array_slice(self::FEATURE_GROUPS['근무 내역 전달'], 0, 2)]),
            $this->calculatorLinks()
        );
    }

    public function features(): string
    {
        $groups = '';

        foreach (self::FEATURE_GROUPS as $title => $items) {
            $groups .= sprintf('<section class="feature-group"><h2>%s</h2>%s</section>', $this->h($title), $this->featureList($items));
        }

        return $this->header('머함 기능', '근무를 기록하고, 월급을 확인하고, 내역을 보내는 데 필요한 기능입니다.') . $groups . $this->calculatorLinks();
    }

    public function guide(): string
    {
        $steps = implode('', array_map(
            fn (array $step): string => sprintf('<li class="mb-3"><strong>%s</strong><div class="text-secondary">%s</div></li>', $this->h($step[0]), $this->h($step[1])),
            self::GUIDE_STEPS
        ));

        return $this->header('머함 사용 방법', '가입하고 첫 월급을 확인하기까지의 순서입니다.') . '<ol class="fs-5 mb-4">' . $steps . '</ol>' . $this->calculatorLinks();
    }

    public function faq(): string
    {
        $items = '';

        foreach (self::FAQ_ITEMS as $index => [$question, $answer]) {
            $items .= $this->faqItem('faq' . $index, $question, $answer);
        }

        return $this->header('자주 묻는 질문', '머함을 쓰기 전에 많이 궁금해하는 내용입니다.') . '<section class="accordion mb-5">' . $items . '</section>' . $this->calculatorLinks();
    }

    private function header(string $title, string $description): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-end gap-3 mb-4 flex-wrap"><div><h1 class="h2 mb-1">%s</h1><p class="text-secondary mb-0">%s</p></div><a class="btn btn-primary" href="/signup">무료로 시작하기</a></div>',
            $this->h($title),
            $this->h($description)
        );
    }

    /**
     * 계산기와 같은 계산식으로 만든 한 달 급여 예시.
     */
    private function payExample(MonthlyPayResult $result): string
    {
        return sprintf(
            '<section class="intro-split"><div><h2>주휴수당, 빠뜨리지 않게</h2><p class="text-secondary mb-0">일주일에 15시간 넘게 일하면 주휴수당이 붙습니다. 시급만 넣어 두면 머함이 주마다 확인해서 더합니다.</p></div>
            <div><p class="mb-2">시급 %s원, 하루 %s시간, 주 %d일 일하면</p><table class="sum-table"><tbody>
                <tr><th scope="row">한 달 기본급</th><td>%s원</td></tr><tr><th scope="row">주휴수당</th><td>%s원</td></tr><tr class="is-total"><th scope="row">한 달 월급</th><td>%s원</td></tr>
            </tbody></table><p class="small text-secondary mt-2 mb-0">세금과 보험을 떼기 전 금액입니다.</p></div></section>',
            number_format($result->input->hourlyWage),
            rtrim(rtrim(number_format($result->input->dailyMinutes / 60, 1), '0'), '.'),
            $result->input->workDays,
            number_format($result->monthlyBasePay),
            number_format($result->monthlyHolidayPay),
            number_format($result->grossPay())
        );
    }

    /**
     * @param array<int, array{0: string, 1: string}> $items
     */
    private function featureList(array $items): string
    {
        $html = '';

        foreach ($items as [$title, $description]) {
            $html .= sprintf('<div><dt>%s</dt><dd>%s</dd></div>', $this->h($title), $this->h($description));
        }

        return '<dl class="feature-list">' . $html . '</dl>';
    }

    private function faqItem(string $id, string $question, string $answer): string
    {
        return sprintf(
            '<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#%1$s" aria-expanded="false" aria-controls="%1$s">%2$s</button></h2>
                <div id="%1$s" class="accordion-collapse collapse"><div class="accordion-body text-secondary">%3$s</div></div></div>',
            $id,
            $this->h($question),
            $this->h($answer)
        );
    }

    /**
     * 공개 페이지 하단에 붙이는 무료 계산기 안내(계산기 페이지로 내부 링크를 모은다).
     */
    private function calculatorLinks(): string
    {
        return sprintf(
            '<section class="intro-split"><div><h2>가입 없이 쓰는 무료 계산기</h2></div><div class="calc-links">
                <a href="%s"><strong>주휴수당 계산기</strong>시급과 한 주 근무시간으로 주휴수당을 계산합니다.</a>
                <a href="%s"><strong>알바 월급 계산기</strong>주휴수당을 더하고 3.3%%나 4대보험을 뺀 실수령액을 계산합니다.</a>
            </div></section>',
            WeeklyHolidayPayView::PATH,
            MonthlyPayView::PATH
        );
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
