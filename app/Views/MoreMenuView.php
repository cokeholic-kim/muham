<?php
declare(strict_types=1);

namespace App\Views;

/**
 * 더보기: 매일 쓰지 않는 설정과 도움말, 로그아웃을 한곳에 모은 화면.
 */
final class MoreMenuView
{
    public const PATH = '/more';

    /** 묶음 이름 => [주소, 이름, 설명] 목록 */
    private const GROUPS = [
        '급여와 근무지' => [
            ['/payroll-settings', '급여 설정', '시급, 주휴수당, 세금·보험 공제'],
            ['/workplaces', '근무지 관리', '일하는 곳 추가와 이름 변경'],
        ],
        '기록과 알림' => [
            ['/work-entries/import', '여러 날 한 번에 입력', '적어 둔 근무 메모를 붙여 넣어 저장'],
            [self::NOTIFICATION_PATH, '정기 발송', '매월 근무 요약을 텔레그램이나 디스코드로 받기'],
            [WorkClockView::CUSTOMIZE_PATH, '미터기 꾸미기', '출근 중 화면의 색과 보일 내용'],
        ],
        '계산기와 도움말' => [
            [WeeklyHolidayPayView::PATH, '주휴수당 계산기', ''],
            [MonthlyPayView::PATH, '월급 계산기', ''],
            ['/guide', '사용 방법', ''],
            [self::SUPPORT_PATH, '문의하기', '오류나 불편한 점 보내기'],
        ],
    ];

    private const ADMIN_GROUP = [
        ['/admin/ai-users', '사용자 관리', 'AI 권한과 접속 상태'],
        ['/admin/support-inquiries', '문의 관리', '사용자 문의에 답변'],
        ['/health', '서버 상태', '환경과 DB 점검'],
        ['/index.html', 'AI 파서 시험 화면', ''],
    ];

    private const NOTIFICATION_PATH = '/notification-settings';
    private const SUPPORT_PATH = '/support';

    public function page(string $name, string $email, bool $isAdmin, string $notificationState, int $unreadCount, string $csrfInput): string
    {
        $states = [self::NOTIFICATION_PATH => $notificationState, self::SUPPORT_PATH => $unreadCount > 0 ? sprintf('새 답변 %d건', $unreadCount) : ''];
        $groups = self::GROUPS + ($isAdmin ? ['관리자' => self::ADMIN_GROUP] : []);
        $html = '';

        foreach ($groups as $title => $items) {
            $html .= $this->group($title, $items, $states);
        }

        return sprintf(
            '<h1 class="h3 mb-1">더보기</h1><p class="text-secondary mb-4">%s (%s)</p>%s
            <form method="post" action="/logout">%s<button class="btn btn-outline-secondary" type="submit">로그아웃</button></form>',
            $this->h($name),
            $this->h($email),
            $html,
            $csrfInput
        );
    }

    /**
     * @param array<int, array{0: string, 1: string, 2: string}> $items
     * @param array<string, string> $states 주소 => 오른쪽에 보일 현재 상태
     */
    private function group(string $title, array $items, array $states): string
    {
        $rows = '';

        foreach ($items as [$href, $label, $description]) {
            $rows .= sprintf(
                '<li><a href="%s"><span><strong>%s</strong>%s</span><span class="menu-state">%s</span></a></li>',
                $this->h($href),
                $this->h($label),
                $description === '' ? '' : '<small>' . $this->h($description) . '</small>',
                $this->h($states[$href] ?? '')
            );
        }

        return sprintf('<section class="mb-4"><h2 class="h6 mb-2">%s</h2><ul class="menu-list panel overflow-hidden">%s</ul></section>', $this->h($title), $rows);
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
