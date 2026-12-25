<?php
declare(strict_types=1);

namespace App\Views;

/**
 * 모든 화면이 함께 쓰는 위쪽 메뉴, 휴대폰 아래쪽 탭, 바닥글.
 */
final class AppLayoutView
{
    public const HOME_PATH = '/work-entries';

    private const STYLESHEET = '/assets/app.css';
    private const FONT_URL = 'https://cdn.jsdelivr.net/npm/pretendard@1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css';

    /** 로그인 후 메뉴: 주소 => [이름, 24×24 아이콘 경로] */
    private const APP_LINKS = [
        self::HOME_PATH => ['홈', 'M4 11l8-7 8 7v9h-6v-6h-4v6H4z'],
        '/work-entries/calendar' => ['달력', 'M4 6h16v14H4zM4 10h16M8 3v5M16 3v5'],
        '/work-entries/create' => ['입력', 'M12 5v14M5 12h14'],
        '/work-entries/search' => ['조회', 'M11 5a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM15.5 15.5L20 20'],
        MoreMenuView::PATH => ['더보기', 'M4 7h16M4 12h16M4 17h16'],
    ];

    private const PUBLIC_LINKS = [
        '/features' => '기능',
        '/guide' => '사용 방법',
        '/faq' => '자주 묻는 질문',
        WeeklyHolidayPayView::PATH => '주휴수당 계산기',
        MonthlyPayView::PATH => '월급 계산기',
    ];

    private const FOOTER_LINKS = [
        '/support' => '문의하기',
        '/privacy' => '개인정보처리방침',
        '/terms' => '이용약관',
    ];

    public function stylesheets(string $rootPath): string
    {
        // 배포로 파일이 바뀌면 주소도 바뀌어 예전 스타일이 남지 않는다
        $version = (string)(@filemtime($rootPath . self::STYLESHEET) ?: 1);

        return sprintf('<link href="%s" rel="stylesheet"><link href="%s?v=%s" rel="stylesheet">', self::FONT_URL, self::STYLESHEET, $version);
    }

    public function appNav(string $currentPath, int $unreadCount, string $csrfInput): string
    {
        $links = '';

        foreach (self::APP_LINKS as $href => [$label]) {
            $links .= sprintf('<a href="%s"%s>%s</a>', $href, $this->current($href, $currentPath), $label);
        }

        return $this->navShell('is-app', self::HOME_PATH, sprintf('<div class="site-links">%s</div>%s', $links, $this->accountMenu($unreadCount, $csrfInput)));
    }

    public function publicNav(string $currentPath): string
    {
        $links = '';

        foreach (self::PUBLIC_LINKS as $href => $label) {
            $links .= sprintf('<a href="%s"%s>%s</a>', $href, $href === $currentPath ? ' aria-current="page"' : '', $label);
        }

        return $this->navShell('is-public', '/', sprintf(
            '<div class="site-links" id="siteLinks">%s</div>
            <a class="btn btn-sm btn-primary" href="/login">로그인</a>
            <button class="btn btn-sm btn-outline-secondary nav-toggle" type="button" aria-expanded="false" aria-controls="siteLinks" onclick="this.setAttribute(\'aria-expanded\',document.getElementById(\'siteLinks\').classList.toggle(\'is-open\'))">메뉴</button>',
            $links
        ));
    }

    public function tabBar(string $currentPath, int $unreadCount): string
    {
        $tabs = '';

        foreach (self::APP_LINKS as $href => [$label, $icon]) {
            $badge = $href === MoreMenuView::PATH ? $this->unreadBadge($unreadCount, 'tab-badge') : '';
            $tabs .= sprintf(
                '<a href="%s"%s><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="%s"/></svg>%s%s</a>',
                $href,
                $this->current($href, $currentPath),
                $icon,
                $label,
                $badge
            );
        }

        return '<nav class="tab-bar" aria-label="주요 메뉴">' . $tabs . '</nav>';
    }

    public function footer(): string
    {
        $links = '';

        foreach (self::PUBLIC_LINKS + self::FOOTER_LINKS as $href => $label) {
            $links .= sprintf('<a href="%s">%s</a>', $href, $label);
        }

        return '<footer class="site-footer py-4"><div class="container container-narrow">
            <p class="fw-semibold mb-2">머함, 알바 근무시간과 월급 관리</p>
            <nav class="d-flex flex-wrap small" style="gap:.25rem 1.1rem" aria-label="하단 링크">' . $links . '</nav>
        </div></footer>';
    }

    private function navShell(string $class, string $brandHref, string $inner): string
    {
        return sprintf(
            '<nav class="site-nav %s" aria-label="상단 메뉴"><div class="container container-narrow"><a class="site-brand" href="%s"><img src="/pwa-icons/icon-192.png" width="28" height="28" alt="">머함</a>%s</div></nav>',
            $class,
            $brandHref,
            $inner
        );
    }

    private function accountMenu(int $unreadCount, string $csrfInput): string
    {
        return sprintf(
            '<div class="dropdown account-menu">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">계정%s</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="/payroll-settings">급여 설정</a></li>
                    <li><a class="dropdown-item" href="/support">문의하기%s</a></li>
                    <li><form method="post" action="/logout">%s<button class="dropdown-item" type="submit">로그아웃</button></form></li>
                </ul>
            </div>',
            $this->unreadBadge($unreadCount, 'badge text-bg-danger'),
            $this->unreadBadge($unreadCount, 'badge text-bg-danger ms-2'),
            $csrfInput
        );
    }

    private function unreadBadge(int $count, string $class): string
    {
        return $count > 0 ? sprintf('<span class="%s" aria-label="새 답변 %d건">%d</span>', $class, $count, $count) : '';
    }

    /**
     * 메뉴에 없는 화면(급여 설정, 근무지 등)은 더보기 아래에 있으므로 더보기를 현재 위치로 표시한다.
     */
    private function current(string $href, string $currentPath): string
    {
        $active = isset(self::APP_LINKS[$currentPath]) ? $currentPath : MoreMenuView::PATH;

        if (preg_match('#^/work-entries/\d+/edit$#', $currentPath) === 1) {
            $active = '/work-entries/search';
        }

        if ($active !== $href || isset(self::PUBLIC_LINKS[$currentPath]) || $currentPath === '/') {
            return '';
        }

        return $href === $currentPath ? ' aria-current="page"' : ' aria-current="true"';
    }
}
