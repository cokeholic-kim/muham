<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Dto\ClockReceipt;
use App\Dto\Workplace;
use App\Config\Env;
use App\Database\HealthCheck;
use App\Middleware\AuthMiddleware;
use App\Services\AdminAiUserService;
use App\Services\AppSettingService;
use App\Services\AuditLogService;
use App\Services\CsrfService;
use App\Services\FoodPriceService;
use App\Services\MeterPreferenceService;
use App\Views\MeterSettingsView;
use App\Views\WeeklyHolidayPayView;
use App\Views\MonthlyPayView;
use App\Services\MonthlyPayCalculator;
use App\Dto\MonthlyPayInput;
use App\Services\WeeklyHolidayPayCalculator;
use App\Dto\WeeklyHolidayPayInput;
use App\Services\WageBenchmarkService;
use App\Views\WageComparisonView;
use App\Services\HolidayService;
use App\Services\NotificationSettingService;
use App\Services\PayrollService;
use App\Services\SessionService;
use App\Services\SupportInquiryService;
use App\Services\WebhookService;
use App\Services\WorkClockService;
use App\Services\WorkplaceService;
use App\Services\WorkEntryService;
use App\Services\WorkEntryImportService;
use App\Views\PayrollView;
use App\Views\WorkCalendarView;
use App\Views\WorkEntryExportView;
use App\Views\WorkplaceView;
use App\Views\WorkClockView;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class WebController
{
    /** 근무 기록이 하나도 없을 때 입력 폼의 기본 시작·종료 시각 */
    private const DEFAULT_ENTRY_TIMES = ['start' => '09:00', 'end' => '18:00'];

    public function __construct(
        private readonly AuthController $authController,
        private readonly AuthMiddleware $authMiddleware,
        private readonly WorkEntryService $workEntryService,
        private readonly WorkEntryImportService $workEntryImportService,
        private readonly AdminAiUserService $adminAiUserService,
        private readonly AppSettingService $appSettingService,
        private readonly NotificationSettingService $notificationSettingService,
        private readonly SupportInquiryService $supportInquiryService,
        private readonly AuditLogService $auditLogService,
        private readonly WebhookService $webhookService,
        private readonly PayrollService $payrollService,
        private readonly PayrollView $payrollView,
        private readonly WorkClockService $workClockService,
        private readonly WorkClockView $workClockView,
        private readonly WorkCalendarView $workCalendarView,
        private readonly WorkEntryExportView $workEntryExportView,
        private readonly WorkplaceService $workplaceService,
        private readonly WorkplaceView $workplaceView,
        private readonly HolidayService $holidayService,
        private readonly FoodPriceService $foodPriceService,
        private readonly WageBenchmarkService $wageBenchmarkService,
        private readonly WageComparisonView $wageComparisonView,
        private readonly MeterPreferenceService $meterPreferenceService,
        private readonly MeterSettingsView $meterSettingsView,
        private readonly WeeklyHolidayPayCalculator $weeklyHolidayPayCalculator,
        private readonly WeeklyHolidayPayView $weeklyHolidayPayView,
        private readonly MonthlyPayCalculator $monthlyPayCalculator,
        private readonly MonthlyPayView $monthlyPayView
    ) {
    }

    public function home(): never
    {
        $this->render(
            '머함 - 알바 근무시간 관리',
            $this->landingPage(),
            [
                'fullTitle' => '머함 - 알바 근무시간 관리',
                'description' => '머함은 알바·파트타임 근무시간을 기록하고 주휴수당까지 반영한 예상 급여와 월별 내역을 정리하는 웹앱입니다.',
                'keywords' => '머함, 뭐함, 알바 근무시간, 파트타임 근무시간, 근무시간 관리, 알바 급여 계산, 주휴수당 계산',
                'robots' => 'index,follow',
                'canonical' => '/',
            ]
        );
    }

    public function features(): never
    {
        $this->render(
            '기능',
            $this->featuresPage(),
            [
                'fullTitle' => '머함 기능 - 근무시간 입력과 월별 정리',
                'description' => '머함은 근무시간 입력, 월별 조회, 주휴수당과 공휴일 가산을 반영한 예상 급여 계산, 출근 미터기로 파트타임 근무 내역 관리를 돕습니다.',
                'keywords' => '머함 기능, 뭐함 기능, 알바 근무시간 관리, 알바 급여 계산, 주휴수당 계산, 공휴일 근무, 최저임금 비교',
                'robots' => 'index,follow',
                'canonical' => '/features',
            ]
        );
    }

    public function guide(): never
    {
        $this->render(
            '사용 가이드',
            $this->guidePage(),
            [
                'fullTitle' => '머함 사용 가이드 - 알바 근무시간 기록 방법',
                'description' => '머함에서 알바 근무시간을 기록하고 월별 내역을 확인한 뒤 필요한 사람에게 전달하는 기본 사용 방법입니다.',
                'keywords' => '머함 사용법, 뭐함 사용법, 알바 근무시간 기록, 근무시간 정리 방법',
                'robots' => 'index,follow',
                'canonical' => '/guide',
            ]
        );
    }

    public function faq(): never
    {
        $this->render(
            '자주 묻는 질문',
            $this->faqPage(),
            [
                'fullTitle' => '머함 FAQ - 근무시간 관리 질문',
                'description' => '머함 근무시간 관리 웹앱의 사용 범위, AI 변환, 알림 발송, 데이터 관리에 대한 자주 묻는 질문입니다.',
                'keywords' => '머함 FAQ, 뭐함 FAQ, 근무시간 관리 질문, 알바 근무 기록',
                'robots' => 'index,follow',
                'canonical' => '/faq',
            ]
        );
    }

    /**
     * 공개 주휴수당 계산기. 쿼리(wage, hours)가 없으면 올해 최저시급·주 20시간으로 보여 준다.
     *
     * @param array<string, mixed> $query
     */
    public function weeklyHolidayPayCalculator(array $query): never
    {
        $body = $this->weeklyHolidayPayBody($query);

        $this->render('주휴수당 계산기', $body, [
            'fullTitle' => '주휴수당 계산기 ' . $this->calculatorYear() . ' - 알바 주휴수당 계산 방법 | 머함',
            'description' => '시급과 한 주 근무시간만 넣으면 알바·파트타임 주휴수당과 한 달 예상 금액, 주휴수당 포함 시급을 바로 계산합니다. 주 15시간 조건과 계산 공식도 안내합니다.',
            'keywords' => '주휴수당 계산기, 주휴수당 계산, 알바 주휴수당, 주휴수당 조건, 주 15시간 주휴수당, 주휴수당 포함 시급, 최저시급 주휴수당',
            'robots' => 'index,follow',
            'canonical' => WeeklyHolidayPayView::PATH,
            'structuredData' => $this->weeklyHolidayPayStructuredData(),
        ]);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function weeklyHolidayPayBody(array $query): string
    {
        try {
            $policy = $this->weeklyHolidayPayCalculator->policy();
            $input = WeeklyHolidayPayInput::fromQuery($query, $policy->minimumHourlyWage, self::CALCULATOR_DEFAULT_WEEKLY_MINUTES);

            return $this->weeklyHolidayPayView->page(
                $this->weeklyHolidayPayCalculator->calculate($input),
                $policy,
                $this->weeklyHolidayPayCalculator->examples(),
                WeeklyHolidayPayCalculator::WEEKS_PER_MONTH
            );
        } catch (Throwable $e) {
            error_log('[weekly-holiday-pay] ' . $e->getMessage());

            return '<div class="alert alert-warning">계산 기준을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.</div>';
        }
    }

    /**
     * 계산기 제목에 붙일 연도: 실제 적용 중인 최저시급의 연도(조회 실패 시 올해).
     */
    private function calculatorYear(): int
    {
        try {
            return $this->weeklyHolidayPayCalculator->policy()->minimumWageYear;
        } catch (Throwable) {
            return (int)date('Y');
        }
    }

    private function weeklyHolidayPayStructuredData(): string
    {
        try {
            return $this->weeklyHolidayPayView->structuredData($this->weeklyHolidayPayCalculator->policy());
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * 공개 알바 월급 계산기. 쿼리(wage, hours, days, deduction)가 없으면 최저시급·하루 5시간·주 5일로 보여 준다.
     *
     * @param array<string, mixed> $query
     */
    public function monthlyPayCalculator(array $query): never
    {
        $body = $this->monthlyPayBody($query);

        $this->render('알바 월급 계산기', $body, [
            'fullTitle' => '알바 월급 계산기 ' . $this->calculatorYear() . ' - 주휴수당·3.3%·4대보험 실수령액 | 머함',
            'description' => '시급, 하루 근무시간, 주 근무일수만 넣으면 주휴수당을 포함한 알바 월급과 3.3% 또는 4대보험을 뗀 실수령액을 바로 계산합니다.',
            'keywords' => '알바 월급 계산기, 알바 월급 계산, 시급 월급 계산기, 알바 실수령액, 3.3% 계산기, 4대보험 계산, 파트타임 월급',
            'robots' => 'index,follow',
            'canonical' => MonthlyPayView::PATH,
            'structuredData' => $this->monthlyPayStructuredData(),
        ]);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function monthlyPayBody(array $query): string
    {
        try {
            $input = MonthlyPayInput::fromQuery($query, $this->monthlyPayCalculator->defaults());

            return $this->monthlyPayView->page(
                $this->monthlyPayCalculator->calculate($input),
                $this->monthlyPayCalculator->policy(),
                $this->monthlyPayCalculator->examples(),
                WeeklyHolidayPayCalculator::WEEKS_PER_MONTH
            );
        } catch (Throwable $e) {
            error_log('[monthly-pay] ' . $e->getMessage());

            return '<div class="alert alert-warning">계산 기준을 불러오지 못했습니다. 잠시 후 다시 시도해 주세요.</div>';
        }
    }

    private function monthlyPayStructuredData(): string
    {
        try {
            return $this->monthlyPayView->structuredData($this->monthlyPayCalculator->policy());
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * 없는 주소: 검색엔진에는 404를 알리고, 방문자에게는 자주 찾는 페이지로 가는 길을 보여 준다.
     */
    public function notFound(): never
    {
        $links = [
            ['/', '홈'],
            [WeeklyHolidayPayView::PATH, '주휴수당 계산기'],
            [MonthlyPayView::PATH, '알바 월급 계산기'],
            ['/guide', '사용 가이드'],
            ['/faq', '자주 묻는 질문'],
        ];
        $buttons = implode('', array_map(
            fn (array $link): string => sprintf('<a class="btn btn-outline-primary" href="%s">%s</a>', $this->h($link[0]), $this->h($link[1])),
            $links
        ));

        $this->render('페이지를 찾을 수 없음', sprintf(
            '<section class="py-5 text-center"><h1 class="h3 mb-2">페이지를 찾을 수 없어요</h1><p class="text-secondary mb-4">주소가 바뀌었거나 없는 페이지입니다. 아래에서 원하는 곳으로 이동해 주세요.</p><div class="d-flex flex-wrap justify-content-center gap-2">%s</div></section>',
            $buttons
        ), ['status' => 404, 'robots' => 'noindex,follow', 'fullTitle' => '페이지를 찾을 수 없음 | 머함']);
    }

    public function privacy(): never
    {
        $this->render(
            '개인정보처리방침',
            $this->privacyPage(),
            [
                'fullTitle' => '머함 개인정보처리방침',
                'description' => '머함의 개인정보 수집, 이용, 보관, 보안 처리 기준을 안내합니다.',
                'keywords' => '머함 개인정보처리방침, 근무시간 관리 개인정보, 알바 근무 기록 개인정보',
                'robots' => 'index,follow',
                'canonical' => '/privacy',
            ]
        );
    }

    public function terms(): never
    {
        $this->render(
            '이용약관',
            $this->termsPage(),
            [
                'fullTitle' => '머함 이용약관',
                'description' => '머함 근무시간 관리 서비스 이용 조건과 사용자 책임을 안내합니다.',
                'keywords' => '머함 이용약관, 근무시간 관리 약관, 알바 근무 기록 서비스',
                'robots' => 'index,follow',
                'canonical' => '/terms',
            ]
        );
    }

    public function robotsTxt(): never
    {
        http_response_code(200);
        $this->securityHeaders();
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\n";
        echo "Allow: /\n";
        echo "Disallow: /admin/\n";
        echo "Disallow: /api/\n";
        echo "Disallow: /health\n";
        echo "Disallow: /health.json\n";
        echo "Disallow: /index.html\n";
        echo "Disallow: /notification-settings\n";
        echo "Disallow: /work-entries\n";
        echo 'Sitemap: ' . $this->absoluteUrl('/sitemap.xml') . "\n";
        exit;
    }

    /** 공개 페이지별 실제 내용 변경일(검색엔진 사이트맵 lastmod) */
    /** 링크 공유 미리보기 이미지(1200×630, 약 90KB) */
    private const OG_IMAGE = ['path' => '/pwa-icons/og-image.jpg', 'width' => 1200, 'height' => 630];

    /** 주휴수당 계산기 첫 화면의 한 주 근무시간(분), 주 20시간 */
    private const CALCULATOR_DEFAULT_WEEKLY_MINUTES = 1200;

    private const PUBLIC_PAGE_LASTMOD = [
        '/' => '2026-12-12',
        '/features' => '2026-12-12',
        '/guide' => '2026-12-12',
        '/faq' => '2026-12-12',
        WeeklyHolidayPayView::PATH => '2026-12-12',
        MonthlyPayView::PATH => '2026-12-12',
        '/privacy' => '2026-05-25',
        '/terms' => '2026-05-25',
    ];

    public function sitemapXml(): never
    {
        http_response_code(200);
        $this->securityHeaders();
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach (self::PUBLIC_PAGE_LASTMOD as $url => $lastmod) {
            echo "  <url>\n";
            echo '    <loc>' . $this->h($this->absoluteUrl($url)) . "</loc>\n";
            echo '    <lastmod>' . $lastmod . "</lastmod>\n";
            echo "  </url>\n";
        }

        echo "</urlset>\n";
        exit;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function loginForm(array $query): never
    {
        $returnTo = $this->appReturnPathFromPayload($query, '/work-entries');

        if (SessionService::userId() !== null) {
            $this->redirect($returnTo);
        }

        $signupHref = '/signup';

        if ($returnTo !== '/work-entries') {
            $signupHref .= '?returnTo=' . rawurlencode($returnTo);
        }

        $this->render('로그인', $this->authPage('로그인', '/login', '로그인', '계정이 없나요?', $signupHref, '회원가입', $returnTo));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function login(array $payload): never
    {
        $returnTo = $this->appReturnPathFromPayload($payload, '/work-entries');
        $loginPath = '/login';

        if ($returnTo !== '/work-entries') {
            $loginPath .= '?returnTo=' . rawurlencode($returnTo);
        }

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect($loginPath);
        }

        try {
            $this->authController->login($payload);
            $this->flash('success', '로그인되었습니다.');
            $this->redirect($returnTo);
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect($loginPath);
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public function signupForm(array $query): never
    {
        $returnTo = $this->appReturnPathFromPayload($query, '/work-entries');

        if (SessionService::userId() !== null) {
            $this->redirect($returnTo);
        }

        $loginHref = '/login';

        if ($returnTo !== '/work-entries') {
            $loginHref .= '?returnTo=' . rawurlencode($returnTo);
        }

        $this->render('회원가입', $this->authPage('회원가입', '/signup', '회원가입', '이미 계정이 있나요?', $loginHref, '로그인', $returnTo));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function signup(array $payload): never
    {
        $returnTo = $this->appReturnPathFromPayload($payload, '/work-entries');
        $signupPath = '/signup';

        if ($returnTo !== '/work-entries') {
            $signupPath .= '?returnTo=' . rawurlencode($returnTo);
        }

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect($signupPath);
        }

        try {
            $this->authController->signup($payload);
            $this->flash('success', '회원가입이 완료되었습니다.');
            $this->redirect($returnTo);
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect($signupPath);
        }
    }

    public function logout(): never
    {
        if (!$this->validateCsrf($_POST)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/work-entries');
        }

        $this->authController->logout();
        $this->flash('success', '로그아웃되었습니다.');
        $this->redirect('/login');
    }

    public function supportForm(): never
    {
        $user = $this->requireWebUser();

        try {
            $inquiries = $this->supportInquiryService->listForUser($user);
            $messagesByInquiry = $this->supportMessagesByInquiryForUser($user, $inquiries);
            $this->supportInquiryService->markAnsweredAsRead($user);
        } catch (Throwable $e) {
            $inquiries = [];
            $messagesByInquiry = [];
            $this->flash('danger', $e->getMessage());
        }

        $this->render('문의하기', $this->supportPage($inquiries, $messagesByInquiry));
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $files
     */
    public function submitSupportInquiry(array $payload, array $files): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/support');
        }

        try {
            $this->supportInquiryService->submit($user, $payload, $files);
            $this->flash('success', '문의가 접수되었습니다. 확인 후 답변드리겠습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/support');
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function addSupportInquiryMessage(int $inquiryId, array $payload): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/support');
        }

        try {
            $change = $this->supportInquiryService->addUserMessage($user, $inquiryId, $payload);
            $this->auditLogService->record(
                (int)$user['id'],
                (int)$user['id'],
                'add_support_inquiry_message',
                'support_inquiry',
                $inquiryId,
                $this->supportInquiryForAudit($change['before']),
                $this->supportInquiryForAudit($change['after']),
                $this->requestContext()
            );
            $this->flash('success', '추가 질문을 보냈습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/support');
    }

    /**
     * @param array<string, mixed> $query
     */
    public function adminSupportInquiries(array $query): never
    {
        $this->requireAdminUser();
        $status = $this->supportStatusFromPayload($query);

        try {
            $inquiries = $this->supportInquiryService->listForAdmin($status);
            $messagesByInquiry = $this->supportMessagesByInquiryForAdmin($inquiries);
            $counts = $this->supportInquiryService->adminStatusCounts();
            $rateLimits = $this->appSettingService->supportRateLimits();
        } catch (Throwable $e) {
            $inquiries = [];
            $messagesByInquiry = [];
            $counts = ['all' => 0, 'open' => 0, 'answered' => 0, 'closed' => 0];
            $rateLimits = ['maxPerHour' => 3, 'maxPerDay' => 10];
            $this->flash('danger', $e->getMessage());
        }

        $this->render('문의 관리', $this->adminSupportInquiriesPage($inquiries, $messagesByInquiry, $status, $counts, $rateLimits));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function updateSupportInquirySettings(array $payload): never
    {
        $admin = $this->requireAdminUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/admin/support-inquiries');
        }

        try {
            $change = $this->appSettingService->updateSupportRateLimits($admin, $payload);
            $this->auditLogService->record(
                (int)$admin['id'],
                null,
                'update_support_rate_limits',
                'app_setting',
                null,
                $change['before'],
                $change['after'],
                $this->requestContext()
            );
            $this->flash('success', '문의 작성 제한 설정을 저장했습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/admin/support-inquiries');
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function answerSupportInquiry(int $inquiryId, array $payload): never
    {
        $admin = $this->requireAdminUser();
        $redirectPath = $this->adminSupportInquiriesPath($payload);

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect($redirectPath);
        }

        try {
            $change = $this->supportInquiryService->answer($admin, $inquiryId, $payload);
            $this->auditLogService->record(
                (int)$admin['id'],
                (int)$change['after']['user_id'],
                'answer_support_inquiry',
                'support_inquiry',
                $inquiryId,
                $this->supportInquiryForAudit($change['before']),
                $this->supportInquiryForAudit($change['after']),
                $this->requestContext()
            );
            $this->flash('success', '문의 답변을 저장했습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect($redirectPath);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function closeSupportInquiry(int $inquiryId, array $payload): never
    {
        $admin = $this->requireAdminUser();
        $redirectPath = $this->adminSupportInquiriesPath($payload);

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect($redirectPath);
        }

        try {
            $change = $this->supportInquiryService->close($admin, $inquiryId);
            $this->auditLogService->record(
                (int)$admin['id'],
                (int)$change['after']['user_id'],
                'close_support_inquiry',
                'support_inquiry',
                $inquiryId,
                $this->supportInquiryForAudit($change['before']),
                $this->supportInquiryForAudit($change['after']),
                $this->requestContext()
            );
            $this->flash('success', '문의를 종료 처리했습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect($redirectPath);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function workEntries(array $query): never
    {
        $user = $this->requireWebUser();
        $monthFrom = date('Y-m-01');
        $monthTo = date('Y-m-d');

        try {
            $entries = $this->labelWorkplaces($user, $this->workEntryService->recent($user, 10));
            $summary = $this->workEntryService->summary($user, ['from' => $monthFrom, 'to' => $monthTo]);
            $notificationSetting = $this->notificationSettingService->findForUser($user);
        } catch (Throwable $e) {
            $entries = [];
            $summary = $this->emptySummary($monthFrom, $monthTo);
            $notificationSetting = null;
            $this->flash('danger', $e->getMessage());
        }

        $topPanels = $this->clockPanel($user);
        $payrollPanel = $this->payrollPanel($user, $monthFrom, date('Y-m-t'), '이번 달 예상 급여');
        $this->render('근무 기록', $this->workEntriesHomePage($user, $entries, $summary, $notificationSetting, $topPanels, $payrollPanel));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function createWorkEntryForm(array $query): never
    {
        $user = $this->requireWebUser();

        try {
            $times = $this->workEntryService->lastEntryTimes($user) ?? self::DEFAULT_ENTRY_TIMES;
            $workplaceField = $this->workplaceView->selectField($this->workplaceService->list($user), (int)($times['workplaceId'] ?? 0));
            $body = $this->createWorkEntryPage($this->queryDate($query, 'date'), $times, $this->workEntryService->breakTimePolicy()->toJson(), $workplaceField);
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/work-entries');
        }

        $this->render('근무시간 입력', $body);
    }

    /**
     * 쿼리 문자열의 날짜가 올바르지 않으면 오늘 날짜를 쓴다.
     *
     * @param array<string, mixed> $query
     */
    private function queryDate(array $query, string $key): string
    {
        $value = $query[$key] ?? null;

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false) {
            return $value;
        }

        return date('Y-m-d');
    }

    public function importWorkEntriesForm(): never
    {
        $user = $this->requireWebUser();
        $this->render('근무시간 일괄 입력', $this->importWorkEntriesPage($this->workEntryImportService->aiStatus($user)));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function searchWorkEntries(array $query): never
    {
        $user = $this->requireWebUser();
        [$from, $to] = $this->monthRange($query);
        $workplaceId = $this->filterWorkplaceId($user, $query);

        try {
            $periodQuery = ['from' => $from, 'to' => $to, 'workplaceId' => $workplaceId, 'includeUnassigned' => $workplaceId === array_key_first($this->workplaceNames($user))];
            $entries = $this->labelWorkplaces($user, $this->workEntryService->list($user, $periodQuery));
            $summary = $this->workEntryService->summary($user, $periodQuery);
            $shareSummaryText = $this->workEntryService->shareSummaryText($user, $periodQuery);
        } catch (Throwable $e) {
            $entries = [];
            $summary = $this->emptySummary($from, $to);
            $shareSummaryText = $this->emptyShareSummaryText($user, $from, $to);
            $this->flash('danger', $e->getMessage());
        }

        $payrollPanel = $this->payrollPanel($user, $from, $to, '조회 기간 예상 급여', $workplaceId);
        $filterField = $this->workplaceFilterField($user, $workplaceId);
        $this->render('근무시간 조회', $this->searchWorkEntriesPage($from, $to, $entries, $summary, $shareSummaryText, $payrollPanel, $filterField));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function workEntryCalendar(array $query): never
    {
        $user = $this->requireWebUser();
        $month = $this->queryMonth($query);
        $from = $month->format('Y-m-01');
        $to = $month->format('Y-m-t');

        try {
            $entries = $this->workEntryService->list($user, ['from' => $from, 'to' => $to]);
        } catch (Throwable $e) {
            $entries = [];
            $this->flash('danger', $e->getMessage());
        }

        $payrollPanel = $this->payrollPanel($user, $from, $to, $month->format('n월') . ' 예상 급여');
        $holidays = $this->holidayService->namesBetween($from, $to);
        $this->render('근무 달력', $this->workCalendarView->page($month, $entries, $payrollPanel, $holidays));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function exportWorkEntriesCsv(array $query): never
    {
        $user = $this->requireWebUser();
        [$from, $to] = $this->monthRange($query);

        try {
            $csv = $this->workEntryExportView->csv($this->workEntryService->list($user, ['from' => $from, 'to' => $to]), $this->workplaceNames($user));
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/work-entries/search');
        }

        $this->securityHeaders();
        header('Content-Type: text/csv; charset=utf-8');
        header(sprintf('Content-Disposition: attachment; filename="work-entries_%s_%s.csv"', $from, $to));
        header('Cache-Control: no-store');
        echo $csv;
        exit;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function printWorkEntries(array $query): never
    {
        $user = $this->requireWebUser();
        [$from, $to] = $this->monthRange($query);

        try {
            $periodQuery = ['from' => $from, 'to' => $to];
            $entries = $this->labelWorkplaces($user, $this->workEntryService->list($user, $periodQuery));
            $html = $this->workEntryExportView->printPage((string)$user['name'], $from, $to, $entries, $this->workEntryService->summary($user, $periodQuery));
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/work-entries/search');
        }

        $this->securityHeaders();
        header('X-Robots-Tag: noindex,nofollow');
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        exit;
    }

    /**
     * ?month=YYYY-MM 값이 올바르지 않으면 이번 달 1일을 쓴다.
     *
     * @param array<string, mixed> $query
     */
    private function queryMonth(array $query): DateTimeImmutable
    {
        $value = $query['month'] ?? null;

        if (is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1) {
            return new DateTimeImmutable($value . '-01');
        }

        return new DateTimeImmutable(date('Y-m-01'));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function payrollSettingsForm(array $query): never
    {
        $user = $this->requireWebUser();

        try {
            $body = $this->payrollSettingsBody($user, $this->workplaceService->pick($user, $query['workplace'] ?? null));
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/work-entries');
        }

        $this->render('급여 설정', $body);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function savePayrollSettings(array $payload): never
    {
        $this->handlePayrollAction($payload, '급여 설정이 저장되었습니다.', function (array $user) use ($payload): void {
            $this->payrollService->saveSetting($user, $this->workplaceService->pick($user, $payload['workplaceId'] ?? null), $payload);
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function addPayrollAdjustment(array $payload): never
    {
        $this->handlePayrollAction($payload, '수당·공제 항목이 추가되었습니다.', function (array $user) use ($payload): void {
            $this->payrollService->addAdjustment($user, $this->workplaceService->pick($user, $payload['workplaceId'] ?? null), $payload);
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function deletePayrollAdjustment(int $id, array $payload): never
    {
        $this->handlePayrollAction($payload, '수당·공제 항목을 제외했습니다.', function (array $user) use ($id): void {
            $this->payrollService->deleteAdjustment($user, $id);
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function deletePayrollWageRate(int $id, array $payload): never
    {
        $this->handlePayrollAction($payload, '시급 이력을 삭제했습니다.', function (array $user) use ($id): void {
            $this->payrollService->deleteWageRate($user, $id);
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function clockIn(array $payload): never
    {
        $this->handleRedirectAction($payload, '/work-entries', function (array $user) use ($payload): string {
            $clock = $this->workClockService->clockIn($user, $payload['workplaceId'] ?? null);

            return sprintf('%s에 출근했습니다.', substr($clock->startedAt, 11, 5));
        });
    }

    public function meterSettingsForm(): never
    {
        $user = $this->requireWebUser();
        $preference = $this->meterPreferenceService->forUser($user);
        $preview = $this->workClockView->preview($preference, $this->previewHourlyWage($user), $this->foodPriceService->activePrices());

        $this->render('미터기 꾸미기', $this->meterSettingsView->page($preference, $preview, CsrfService::input()));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function saveMeterSettings(array $payload): never
    {
        $this->handleRedirectAction($payload, WorkClockView::CUSTOMIZE_PATH, function (array $user) use ($payload): string {
            $this->meterPreferenceService->save($user, $payload);

            return '미터기 꾸미기를 저장했습니다. 다음 출근부터 적용돼요.';
        });
    }

    /**
     * 미리보기 금액: 기본 근무지의 오늘 시급, 없으면 최저시급으로 보여 준다.
     *
     * @param array<string, mixed> $user
     */
    private function previewHourlyWage(array $user): int
    {
        $wage = $this->safeHourlyWage($user, null, date('Y-m-d'));

        try {
            return $wage > 0 ? $wage : $this->payrollService->policy()->minimumHourlyWage;
        } catch (Throwable $e) {
            error_log('[meter-preference] ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function clockOut(array $payload): never
    {
        $this->handleRedirectAction($payload, '/work-entries', function (array $user): string {
            $entry = $this->workClockService->clockOut($user);
            $this->storeClockReceipt($user, $entry);

            return '퇴근 기록을 저장했습니다. 시간이 다르면 최근 근무 기록에서 수정해 주세요.';
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function cancelClockIn(array $payload): never
    {
        $this->handleRedirectAction($payload, '/work-entries', function (array $user): string {
            $this->workClockService->cancel($user);

            return '출근 기록을 취소했습니다.';
        });
    }

    public function workplacesPage(): never
    {
        $user = $this->requireWebUser();

        try {
            $body = $this->workplaceView->page($this->workplaceService->list($user), CsrfService::input());
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/work-entries');
        }

        $this->render('근무지 관리', $body);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function createWorkplace(array $payload): never
    {
        $this->handleRedirectAction($payload, '/workplaces', function (array $user) use ($payload): string {
            $workplace = $this->workplaceService->create($user, $payload);

            return sprintf('근무지 "%s"을(를) 추가했습니다. 급여 설정에서 시급을 입력해 주세요.', $workplace->name);
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function renameWorkplace(int $id, array $payload): never
    {
        $this->handleRedirectAction($payload, '/workplaces', function (array $user) use ($id, $payload): string {
            $this->workplaceService->rename($user, $id, $payload);

            return '근무지 이름을 바꿨습니다.';
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function deleteWorkplace(int $id, array $payload): never
    {
        $this->handleRedirectAction($payload, '/workplaces', function (array $user) use ($id): string {
            $this->workplaceService->delete($user, $id);

            return '근무지를 삭제했습니다.';
        });
    }

    /**
     * 근무지가 2곳 이상이면 메모 앞에 [근무지] 를 붙여 목록에서 구분되게 한다.
     *
     * @param array<string, mixed> $user
     * @param array<int, array<string, mixed>> $entries
     * @return array<int, array<string, mixed>>
     */
    private function labelWorkplaces(array $user, array $entries): array
    {
        $names = $this->workplaceNames($user);

        if (count($names) <= 1) {
            return $entries;
        }

        $defaultName = reset($names);

        return array_map(function (array $entry) use ($names, $defaultName): array {
            $label = $names[(int)($entry['workplace_id'] ?? 0)] ?? $defaultName;

            return ['memo' => trim(sprintf('[%s] %s', $label, (string)($entry['memo'] ?? '')))] + $entry;
        }, $entries);
    }

    /**
     * @param array<string, mixed> $user
     * @return array<int, string> 근무지 ID => 이름
     */
    private function workplaceNames(array $user): array
    {
        return $this->workplaceNameMap($this->workplaceService->list($user));
    }

    /**
     * @param array<int, \App\Dto\Workplace> $workplaces
     * @return array<int, string>
     */
    private function workplaceNameMap(array $workplaces): array
    {
        $names = [];

        foreach ($workplaces as $workplace) {
            $names[$workplace->id] = $workplace->name;
        }

        return $names;
    }

    /**
     * 조회 화면 ?workplace= 값. 본인 근무지가 아니거나 비어 있으면 전체(null)로 본다.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $query
     */
    private function filterWorkplaceId(array $user, array $query): ?int
    {
        $requested = (int)($query['workplace'] ?? 0);

        return array_key_exists($requested, $this->workplaceNames($user)) ? $requested : null;
    }

    /**
     * @param array<string, mixed> $user
     */
    private function workplaceFilterField(array $user, ?int $selectedId): string
    {
        $names = $this->workplaceNames($user);

        if (count($names) <= 1) {
            return '';
        }

        $options = '<option value="">전체 근무지</option>';

        foreach ($names as $id => $name) {
            $options .= sprintf('<option value="%d"%s>%s</option>', $id, $id === $selectedId ? ' selected' : '', $this->h($name));
        }

        return sprintf('<div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="workplaceFilter">근무지</label><select class="form-select" id="workplaceFilter" name="workplace">%s</select></div>', $options);
    }

    /**
     * POST 공통 흐름: 로그인·CSRF 검증 → 작업 실행(성공 메시지 반환) → 결과 메시지 → 지정 경로로 이동
     *
     * @param array<string, mixed> $payload
     * @param callable(array<string, mixed>): string $action
     */
    private function handleRedirectAction(array $payload, string $redirectPath, callable $action): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect($redirectPath);
        }

        try {
            $this->flash('success', $action($user));
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect($redirectPath);
    }

    /**
     * 출퇴근 상태 조회 실패가 홈 화면 전체를 막지 않도록 패널만 생략한다.
     *
     * @param array<string, mixed> $user
     */
    private function clockPanel(array $user): string
    {
        try {
            $workplaces = $this->workplaceService->list($user);
            $lastWorkplaceId = (int)($this->workEntryService->lastEntryTimes($user)['workplaceId'] ?? 0);
            $clock = $this->workClockService->running($user);

            return $this->workClockView->panel(
                $clock,
                CsrfService::input(),
                $this->workplaceView->selectField($workplaces, $lastWorkplaceId, 'clockWorkplaceId'),
                $this->workplaceNameMap($workplaces),
                $clock === null ? 0 : $this->safeHourlyWage($user, $clock->workplaceId, substr($clock->startedAt, 0, 10)),
                $clock === null ? $this->takeClockReceipt() : null,
                $this->foodPriceService->activePrices(),
                $clock === null ? null : $this->meterPreferenceService->forUser($user)
            );
        } catch (Throwable $e) {
            error_log('[work-clock] ' . $e->getMessage());

            return '';
        }
    }

    /**
     * 퇴근 정산 카드는 다음 화면에서 한 번만 보여 준다. 시급 조회 실패는 금액 없이 보여 준다.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $entry
     */
    private function storeClockReceipt(array $user, array $entry): void
    {
        $wage = $this->safeHourlyWage($user, $entry['workplace_id'] ?? null, (string)$entry['work_date']);
        SessionService::start();
        $_SESSION['clockReceipt'] = ClockReceipt::fromEntry($entry, $wage)->toArray();
    }

    private function takeClockReceipt(): ?ClockReceipt
    {
        SessionService::start();
        $data = $_SESSION['clockReceipt'] ?? null;
        unset($_SESSION['clockReceipt']);

        return is_array($data) ? ClockReceipt::fromArray($data) : null;
    }

    /**
     * @param array<string, mixed> $user
     */
    private function safeHourlyWage(array $user, mixed $workplaceId, string $date): int
    {
        try {
            return $this->payrollService->hourlyWageOn($user, $workplaceId, $date);
        } catch (Throwable $e) {
            error_log('[work-clock] ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * @param array<string, mixed> $user
     */
    private function payrollSettingsBody(array $user, Workplace $workplace): string
    {
        $schedule = $this->payrollService->wageSchedule($user, $workplace);
        $policy = $this->payrollService->policy();

        return $this->payrollView->settingsPage(
            $this->workplaceService->list($user),
            $workplace,
            $this->payrollService->findSetting($user, $workplace),
            $schedule,
            $this->payrollService->listAdjustments($user, $workplace),
            $policy,
            CsrfService::input(),
            $this->wageComparisonView->card($this->wageBenchmarkService->compare($schedule->rateOn(date('Y-m-d')), $policy))
        );
    }

    /**
     * 급여 설정 POST 공통 흐름: 로그인·CSRF 검증 → 작업 실행 → 결과 메시지 → 설정 화면으로 이동
     *
     * @param array<string, mixed> $payload
     * @param callable(array<string, mixed>): void $action
     */
    private function handlePayrollAction(array $payload, string $successMessage, callable $action): never
    {
        $workplaceId = (int)($payload['workplaceId'] ?? 0);
        $redirectPath = '/payroll-settings' . ($workplaceId > 0 ? '?workplace=' . $workplaceId : '');

        $this->handleRedirectAction($payload, $redirectPath, function (array $user) use ($action, $successMessage): string {
            $action($user);

            return $successMessage;
        });
    }

    /**
     * 예상 급여 계산 실패가 근무 기록 화면 전체를 막지 않도록 패널만 대체 문구로 바꾼다.
     *
     * @param array<string, mixed> $user
     */
    private function payrollPanel(array $user, string $from, string $to, string $title, ?int $workplaceId = null): string
    {
        try {
            $items = $this->payrollService->estimates($user, $from, $to);
            $filtered = array_values(array_filter($items, fn (array $item): bool => $workplaceId === null || $item['workplace']->id === $workplaceId));

            return $this->payrollView->estimatePanels($filtered === [] ? $items : $filtered, $title, $this->foodPriceService->activePrices());
        } catch (Throwable $e) {
            error_log('[payroll] ' . $e->getMessage());

            return '<div class="alert alert-secondary small" role="status">예상 급여를 불러오지 못했습니다.</div>';
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function createWorkEntry(array $payload): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/work-entries/create');
        }

        try {
            $this->workEntryService->create($user, $this->formToWorkPayload($payload));
            $this->flash('success', '근무 기록이 저장되었습니다.');
            $this->redirect('/work-entries');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/work-entries/create');
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function previewWorkEntryImport(array $payload): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/work-entries/import');
        }

        try {
            $result = $this->workEntryImportService->preview($user, $payload);
            $workplaceField = $this->workplaceView->selectField($this->workplaceService->list($user), 0, 'importWorkplaceId');
            $this->render('근무시간 일괄 입력 확인', $this->importPreviewPage($result['entries'], $result['source'], $workplaceField));
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/work-entries/import');
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function saveWorkEntryImport(array $payload): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/work-entries/import');
        }

        try {
            $entries = $this->importEntriesFromPayload($payload);
            $created = $this->workEntryService->bulkCreate($user, $entries);
            [$from, $to] = $this->entryRange($created);
            $this->flash('success', sprintf('%d건의 근무 기록을 저장했습니다.', count($created)));
            $this->redirect('/work-entries/search?from=' . rawurlencode($from) . '&to=' . rawurlencode($to));
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/work-entries/import');
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public function editWorkEntryForm(int $id, array $query): never
    {
        $user = $this->requireWebUser();
        $entry = $this->workEntryService->find($user, $id);

        if ($entry === null) {
            $this->flash('danger', '근무 기록을 찾을 수 없습니다.');
            $this->redirect('/work-entries');
        }

        $returnTo = $this->returnPathFromPayload($query, '/work-entries');
        $workplaceField = $this->workplaceView->selectField($this->workplaceService->list($user), (int)($entry['workplace_id'] ?? 0));
        $this->render('근무 기록 수정', $this->editWorkEntryPage($entry, $returnTo, $this->workEntryService->breakTimePolicy()->toJson(), $workplaceField));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function updateWorkEntry(int $id, array $payload): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/work-entries/' . $id . '/edit');
        }

        try {
            $this->workEntryService->update($user, $id, $this->formToWorkPayload($payload));
            $this->flash('success', '근무 기록이 수정되었습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect($this->returnPathFromPayload($payload, '/work-entries'));
    }

    public function deleteWorkEntry(int $id): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($_POST)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect($this->returnPathFromPayload($_POST, '/work-entries'));
        }

        try {
            $this->workEntryService->delete($user, $id);
            $this->flash('success', '근무 기록이 삭제되었습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect($this->returnPathFromPayload($_POST, '/work-entries'));
    }

    public function health(): never
    {
        $this->requireWebUser();
        $checks = HealthCheck::run();
        $rows = '';

        foreach ($checks as $label => $value) {
            $rows .= sprintf(
                '<tr><th>%s</th><td>%s</td></tr>',
                $this->h(ucwords(str_replace('_', ' ', (string)$label))),
                $this->h((string)$value)
            );
        }

        $statusClass = $checks['status'] === 'ok' ? 'success' : 'danger';
        $body = sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">환경 점검</h1><p class="text-secondary mb-0">PHP, PDO, MySQL 연결 상태입니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">근무시간</a>
            </div>
            <div class="alert alert-%s"><strong>Database: %s</strong><div>%s</div></div>
            <div class="table-responsive"><table class="table table-sm align-middle">%s</table></div>',
            $statusClass,
            $this->h(strtoupper((string)$checks['status'])),
            $this->h((string)$checks['message']),
            $rows
        );

        $this->render('환경 점검', $body);
    }

    public function aiParserPrototype(): never
    {
        $this->requireWebUser();
        $path = dirname(__DIR__, 2) . '/index.html';

        if (!is_file($path) || !is_readable($path)) {
            http_response_code(404);
            $this->securityHeaders();
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not Found';
            exit;
        }

        http_response_code(200);
        $this->securityHeaders();
        header('X-Robots-Tag: noindex,nofollow');
        header('Content-Type: text/html; charset=utf-8');
        readfile($path);
        exit;
    }

    public function notificationSettingsForm(): never
    {
        $user = $this->requireWebUser();
        $setting = $this->notificationSettingService->findForUser($user);

        $this->render('정기 발송 설정', $this->notificationSettingsPage($setting));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function saveNotificationSettings(array $payload): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/notification-settings');
        }

        try {
            $before = $this->notificationSettingService->findForUser($user);
            $setting = $this->notificationSettingService->saveForUser($user, $payload);
            $this->auditLogService->record(
                (int)$user['id'],
                (int)$user['id'],
                'save_notification_setting',
                'notification_setting',
                (int)$setting['id'],
                $this->settingForAudit($before),
                $this->settingForAudit($setting),
                $this->requestContext()
            );
            $this->flash('success', '정기 발송 설정이 저장되었습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/notification-settings');
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function sendNotificationNow(array $payload): never
    {
        $user = $this->requireWebUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/notification-settings');
        }

        try {
            $result = $this->webhookService->dispatchManualNotification($user);
            $type = match ($result['result']) {
                'success' => 'success',
                'rate_limited', 'skipped' => 'warning',
                default => 'danger',
            };
            $message = (string)$result['message'];

            if (isset($result['periodFrom'], $result['periodTo'])) {
                $message .= sprintf(' (%s ~ %s)', (string)$result['periodFrom'], (string)$result['periodTo']);
            }

            $this->flash($type, $message);
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/notification-settings');
    }

    public function adminAiUsers(): never
    {
        $admin = $this->requireAdminUser();

        try {
            $users = $this->adminAiUserService->listUsers();
            $logs = $this->adminAiUserService->recentUsageLogs();
        } catch (Throwable $e) {
            $users = [];
            $logs = [];
            $this->flash('danger', $e->getMessage());
        }

        $this->render('AI 사용자 관리', $this->adminAiUsersPage($users, $logs, (int)$admin['id']));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function updateAdminAiUser(int $userId, array $payload): never
    {
        $admin = $this->requireAdminUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/admin/ai-users');
        }

        try {
            $change = $this->adminAiUserService->updateUserAccess($userId, $payload);
            $this->auditLogService->record(
                (int)$admin['id'],
                $userId,
                'update_user_ai_access',
                'user',
                $userId,
                $this->userAiAccessForAudit($change['before']),
                $this->userAiAccessForAudit($change['after']),
                $this->requestContext()
            );
            $this->flash('success', 'AI 사용 권한을 저장했습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/admin/ai-users');
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function revokeAdminUserAccess(int $userId, array $payload): never
    {
        $admin = $this->requireAdminUser();

        if (!$this->validateCsrf($payload)) {
            $this->flash('danger', '요청 보안 토큰이 올바르지 않습니다.');
            $this->redirect('/admin/ai-users');
        }

        if ((int)$admin['id'] === $userId) {
            $this->flash('danger', '현재 로그인한 관리자 본인의 접속은 차단할 수 없습니다.');
            $this->redirect('/admin/ai-users');
        }

        try {
            $change = $this->adminAiUserService->revokeLoginAccess($userId);
            $this->auditLogService->record(
                (int)$admin['id'],
                $userId,
                'revoke_user_login_access',
                'user',
                $userId,
                $change['before'],
                $change['after'],
                $this->requestContext()
            );
            $this->flash('success', '해당 계정의 접속 세션과 자동로그인을 모두 제거했습니다.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/admin/ai-users');
    }

    private function authPage(
        string $title,
        string $action,
        string $button,
        string $altText,
        string $altHref,
        string $altLabel,
        string $returnTo = '/work-entries'
    ): string {
        $nameField = $action === '/signup'
            ? '<div class="mb-3"><label class="form-label" for="name">이름</label><input class="form-control" id="name" name="name" required maxlength="100"></div>'
            : '';
        $passwordAttributes = $action === '/signup'
            ? 'autocomplete="new-password" minlength="10"'
            : 'autocomplete="current-password"';
        $returnToField = $returnTo !== '/work-entries'
            ? sprintf('<input type="hidden" name="returnTo" value="%s">', $this->h($returnTo))
            : '';
        $rememberField = $action === '/login'
            ? '<div class="form-check mb-3"><input class="form-check-input" id="rememberMe" type="checkbox" name="rememberMe" value="1"><label class="form-check-label" for="rememberMe">자동로그인</label></div>'
            : '';

        return sprintf(
            '<div class="row justify-content-center">
                <div class="col-12 col-sm-10 col-md-7 col-lg-5">
                    <h1 class="h3 mb-3">%s</h1>
                    <form class="border rounded-2 bg-white p-4" method="post" action="%s">
                        %s
                        %s
                        %s
                        <div class="mb-3"><label class="form-label" for="email">이메일</label><input class="form-control" id="email" type="email" name="email" required autocomplete="email"></div>
                        <div class="mb-3"><label class="form-label" for="password">비밀번호</label><input class="form-control" id="password" type="password" name="password" required %s></div>
                        %s
                        <button class="btn btn-primary w-100" type="submit">%s</button>
                    </form>
                    <div class="mt-3 text-center text-secondary">%s <a href="%s">%s</a></div>
                </div>
            </div>',
            $this->h($title),
            $this->h($action),
            CsrfService::input(),
            $returnToField,
            $nameField,
            $passwordAttributes,
            $rememberField,
            $this->h($button),
            $this->h($altText),
            $this->h($altHref),
            $this->h($altLabel)
        );
    }

    private function landingPage(): string
    {
        $loggedIn = $this->hasSessionCookie() && SessionService::userId() !== null;
        $primaryHref = $loggedIn ? '/work-entries' : '/signup';
        $primaryLabel = $loggedIn ? '내 근무 기록 보기' : '무료로 시작하기';

        return sprintf(
            '<section class="py-4 py-md-5">
                <div class="row align-items-center g-4 g-lg-5">
                    <div class="col-12 col-lg-7">
                        <span class="badge text-bg-primary mb-3">머함 · 파트타임 근무시간 관리</span>
                        <h1 class="display-5 fw-semibold mb-3">머함에서 알바 근무시간을 기록하고 정리해서 바로 전달하세요</h1>
                        <p class="lead text-secondary mb-4">머함은 출근과 퇴근 시간, 휴게 시간, 월별 합계를 한 곳에서 관리하고 주휴수당과 공휴일 가산까지 반영한 예상 급여를 계산하는 웹앱입니다. 뭐함처럼 쉽게 근무 내역을 입력하고 필요한 기간만 빠르게 확인할 수 있습니다.</p>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-primary btn-lg" href="%s">%s</a>
                            <a class="btn btn-outline-secondary btn-lg" href="/guide">사용 방법</a>
                            <a class="btn btn-outline-secondary btn-lg" href="%s">주휴수당 계산기</a>
                            <a class="btn btn-outline-secondary btn-lg" href="%s">월급 계산기</a>
                        </div>
                    </div>
                    <div class="col-12 col-lg-5">
                        <div class="border rounded-2 bg-white p-3 shadow-sm">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <img src="/pwa-icons/icon-192.png" width="56" height="56" alt="" class="rounded-2">
                                <div>
                                    <div class="fw-semibold">이번 달 근무 요약</div>
                                    <div class="text-secondary small">모바일에서도 바로 확인</div>
                                </div>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-4"><div class="border rounded-2 p-2"><div class="text-secondary small">근무일</div><div class="fs-5 fw-semibold">12일</div></div></div>
                                <div class="col-4"><div class="border rounded-2 p-2"><div class="text-secondary small">실근무</div><div class="fs-5 fw-semibold">58:30</div></div></div>
                                <div class="col-4"><div class="border rounded-2 p-2"><div class="text-secondary small">기록</div><div class="fs-5 fw-semibold">18건</div></div></div>
                            </div>
                            <div class="list-group list-group-flush border rounded-2">
                                <div class="list-group-item d-flex justify-content-between"><span>05/03 09:00 - 14:00</span><strong>5:00</strong></div>
                                <div class="list-group-item d-flex justify-content-between"><span>05/05 18:00 - 22:30</span><strong>4:30</strong></div>
                                <div class="list-group-item d-flex justify-content-between"><span>05/08 10:00 - 16:00</span><strong>5:30</strong></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section class="py-4 border-top">
                <div class="row g-3">
                    %s
                </div>
            </section>',
            $this->h($primaryHref),
            $this->h($primaryLabel),
            WeeklyHolidayPayView::PATH,
            MonthlyPayView::PATH,
            $this->featureCards([
                ['빠른 입력', '날짜, 시작/종료 시간, 휴게 시간을 간단히 입력합니다.', $this->featureEntryPath('/work-entries/create')],
                ['월별 정리', '기간별 근무일, 실근무 시간, 휴게 시간을 자동 합산합니다.', $this->featureEntryPath('/work-entries/search')],
                ['일괄 변환', '여러 줄의 근무 메모를 한 번에 근무 기록으로 변환합니다.', $this->featureEntryPath('/work-entries/import')],
                ['정기 발송', '필요한 근무 요약을 텔레그램이나 디스코드로 전달합니다.', $this->featureEntryPath('/notification-settings')],
                ['출근 미터기', '출근 버튼을 누르면 택시 미터기처럼 지금까지 번 돈이 실시간으로 올라갑니다.', $this->featureEntryPath('/work-entries')],
                ['예상 급여 계산', '시급을 입력하면 주휴수당과 연장·야간·휴일 가산을 반영한 월 예상 급여를 보여 줍니다.', $this->featureEntryPath('/payroll-settings')],
                ['공휴일 자동 반영', '공공데이터 특일 정보로 공휴일을 달력에 표시하고 휴일근로 가산에 반영합니다.', $this->featureEntryPath('/work-entries/calendar')],
                ['최저임금 비교', '내 시급을 올해 최저임금, 전국 평균 시급과 나란히 비교해 볼 수 있습니다.', $this->featureEntryPath('/payroll-settings')],
            ])
        );
    }

    private function featuresPage(): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">머함 기능</h1><p class="text-secondary mb-0">파트타임 근무 내역을 기록하고 정리하는 데 필요한 기본 기능입니다.</p></div>
                <a class="btn btn-primary" href="/signup">시작하기</a>
            </div>
            <section class="border-top border-bottom py-4 mb-4">
                <div class="row g-4">
                    <div class="col-12 col-md-4"><h2 class="h5">알바 근무시간 계산</h2><p class="text-secondary mb-0">출근, 퇴근, 휴게 시간을 입력하면 월별 실근무 시간을 확인할 수 있습니다.</p></div>
                    <div class="col-12 col-md-4"><h2 class="h5">파트타임 근무 기록</h2><p class="text-secondary mb-0">매장, 업무, 메모를 함께 남겨 나중에 급여 확인이나 근무 내역 전달에 활용할 수 있습니다.</p></div>
                    <div class="col-12 col-md-4"><h2 class="h5">월별 근무시간 정리</h2><p class="text-secondary mb-0">이번 달과 지난달 기록을 빠르게 비교하고 필요한 기간만 선택해 조회합니다.</p></div>
                    <div class="col-12 col-md-4"><h2 class="h5">알바 급여·주휴수당 계산</h2><p class="text-secondary mb-0">시급과 근무 기록으로 주휴수당을 포함한 월 예상 급여를 계산하고, 5인 이상 사업장이면 연장·야간·휴일 가산도 반영합니다.</p></div>
                    <div class="col-12 col-md-4"><h2 class="h5">공휴일 근무 확인</h2><p class="text-secondary mb-0">공공데이터 특일 정보로 공휴일을 달력에 표시하고, 공휴일에 일한 날을 따로 모아 보여 줍니다.</p></div>
                    <div class="col-12 col-md-4"><h2 class="h5">최저임금 비교</h2><p class="text-secondary mb-0">내 시급이 올해 최저임금과 전국 평균 시급에 비해 어느 정도인지 한눈에 확인합니다.</p></div>
                </div>
            </section>
            <section class="row g-3 mb-4">%s</section>
            %s',
            $this->featureCards([
                ['근무시간 입력', '근무일, 시작 시간, 종료 시간, 휴게 시간을 저장하고 나중에 수정할 수 있습니다.'],
                ['기간별 조회', '이번 달, 지난달, 직접 지정한 기간의 근무 기록과 합계를 확인합니다.'],
                ['AI 일괄 입력', '권한이 있는 사용자는 자유 형식 근무 메모를 서버 AI로 변환할 수 있습니다.'],
                ['알림 발송', '저장한 근무 요약을 수동 또는 정기 발송 흐름으로 전달할 수 있습니다.'],
                ['변경 이력', '근무 기록 수정과 삭제는 버전 및 감사 로그를 남기는 방향으로 관리합니다.'],
                ['PWA 지원', '모바일에서 설치해 앱처럼 사용할 수 있도록 manifest와 service worker를 제공합니다.'],
                ['출근 미터기', '출근 중에는 지금까지 번 돈과 경과 시간이 달리는 픽셀 말과 함께 실시간으로 올라가고, 전체화면으로 크게 볼 수 있습니다.'],
                ['미터기 꾸미기', '테마 4종과 보일 요소를 골라 나만의 출근 미터기를 만들 수 있습니다.'],
                ['외식 메뉴 환산', '번 돈을 김밥, 자장면, 삼계탕 같은 외식 메뉴 개수로 바꿔 보여 줍니다.'],
                ['근무확인서', '기간별 근무 내역을 인쇄용 근무확인서나 CSV 파일로 내려받을 수 있습니다.'],
            ]),
            $this->calculatorLinks()
        );
    }

    private function guidePage(): string
    {
        return
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">머함 사용 가이드</h1><p class="text-secondary mb-0">근무시간을 입력하고 월별로 정리하는 기본 흐름입니다.</p></div>
                <a class="btn btn-primary" href="/signup">시작하기</a>
            </div>
            <section class="mb-4">
                <p class="text-secondary mb-0">머함은 알바 근무시간 계산과 파트타임 근무 기록을 간단하게 만들기 위한 도구입니다. 근무가 끝날 때마다 기록하거나, 여러 날의 메모를 한 번에 정리해 월별 근무시간을 확인할 수 있습니다.</p>
            </section>
            <section class="border rounded-2 bg-white p-3">
                <ol class="mb-0">
                    <li class="mb-3"><strong>계정을 만듭니다.</strong><div class="text-secondary">개인 근무 기록은 로그인한 사용자 기준으로 분리됩니다.</div></li>
                    <li class="mb-3"><strong>근무시간을 입력합니다.</strong><div class="text-secondary">근무일, 시작/종료 시간, 휴게 시간, 메모를 저장합니다.</div></li>
                    <li class="mb-3"><strong>기간별로 조회합니다.</strong><div class="text-secondary">이번 달 또는 원하는 기간의 실근무 시간을 확인합니다. 공휴일은 달력에 따로 표시됩니다.</div></li>
                    <li class="mb-3"><strong>시급을 입력해 예상 급여를 봅니다.</strong><div class="text-secondary">급여 설정에 시급을 넣으면 주휴수당과 가산수당을 반영한 예상 급여, 최저임금 비교를 함께 보여 줍니다.</div></li>
                    <li><strong>필요한 방식으로 전달합니다.</strong><div class="text-secondary">정기 발송 설정을 사용하면 저장된 근무 요약을 메시지로 보낼 수 있습니다.</div></li>
                </ol>
            </section>' . $this->calculatorLinks();
    }

    private function faqPage(): string
    {
        return
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">머함 자주 묻는 질문</h1><p class="text-secondary mb-0">공개 서비스 사용 전에 확인할 수 있는 기본 안내입니다.</p></div>
                <a class="btn btn-primary" href="/signup">시작하기</a>
            </div>
            <section class="accordion" id="faqList">
                ' . $this->faqItem('faqOne', '누가 사용하면 좋나요?', '머함은 알바, 파트타임, 단기 근무처럼 매달 근무 시간이 달라지는 사람이 자신의 근무 내역을 정리할 때 적합합니다.', true) . '
                ' . $this->faqItem('faqTwo', 'AI 기능은 누구나 사용할 수 있나요?', '기본값은 사용 불가입니다. 관리자가 사용자별로 AI 사용 여부와 일일 한도를 설정한 경우에만 사용할 수 있습니다.', false) . '
                ' . $this->faqItem('faqThree', '브라우저에 API Key를 입력해야 하나요?', '아니요. 운영 기능은 서버에 설정된 API Key를 사용하고, 사용자별 권한과 횟수 제한을 적용합니다.', false) . '
                ' . $this->faqItem('faqFour', '근무 기록은 공개되나요?', '아니요. 근무 기록과 알림 설정은 로그인 후 본인 계정 기준으로 접근합니다.', false) . '
                ' . $this->faqItem('faqFive', '주휴수당도 계산되나요?', '네. 급여 설정에 시급을 입력하면 한 주에 15시간 이상 일한 주의 주휴수당을 포함해 예상 급여를 계산합니다. 실제 지급액은 근로계약과 사업장 사정에 따라 다를 수 있습니다.', false) . '
                ' . $this->faqItem('faqSix', '공휴일에 일하면 가산수당이 붙나요?', '5인 이상 사업장으로 설정하면 일요일과 관공서 공휴일 근무를 휴일근로로 보고 가산을 반영합니다. 공휴일은 공공데이터 특일 정보로 자동 반영됩니다.', false) . '
                ' . $this->faqItem('faqSeven', '출근 미터기는 무엇인가요?', '출근 버튼을 누르면 택시 미터기처럼 지금까지 번 돈이 실시간으로 올라가는 화면입니다. 테마와 보일 요소를 꾸밀 수 있고 전체화면으로도 볼 수 있습니다.', false) . '
            </section>' . $this->calculatorLinks();
    }

    /**
     * 공개 페이지 하단에 붙이는 무료 계산기 안내(계산기 페이지로 내부 링크를 모은다).
     */
    private function calculatorLinks(): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mt-4"><h2 class="h5 mb-3">가입 없이 쓰는 무료 계산기</h2><div class="row g-3">
                <div class="col-12 col-md-6"><a class="d-block border rounded-2 p-3 h-100 text-decoration-none text-body" href="%s"><div class="fw-semibold mb-1">주휴수당 계산기 &gt;</div><div class="text-secondary small">시급과 한 주 근무시간으로 주휴수당과 한 달 예상 금액을 계산합니다.</div></a></div>
                <div class="col-12 col-md-6"><a class="d-block border rounded-2 p-3 h-100 text-decoration-none text-body" href="%s"><div class="fw-semibold mb-1">알바 월급 계산기 &gt;</div><div class="text-secondary small">주휴수당 포함 월급과 3.3%%·4대보험 공제 후 실수령액을 계산합니다.</div></a></div>
            </div></section>',
            WeeklyHolidayPayView::PATH,
            MonthlyPayView::PATH
        );
    }

    /**
     * @param array<int, array<string, mixed>> $inquiries
     * @param array<int, array<int, array<string, mixed>>> $messagesByInquiry
     */
    private function supportPage(array $inquiries, array $messagesByInquiry): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">문의하기</h1><p class="text-secondary mb-0">오류, 개선 요청, 사용 중 불편한 점을 보내주세요.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            <section class="border rounded-2 bg-white p-3 mb-3">
                <form class="row g-3" method="post" action="/support" enctype="multipart/form-data">
                    %s
                    <div class="col-12">
                        <label class="form-label" for="subject">제목</label>
                        <input class="form-control" id="subject" name="subject" maxlength="120" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="message">내용</label>
                        <textarea class="form-control" id="message" name="message" rows="8" maxlength="5000" required></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="image">이미지 첨부</label>
                        <input class="form-control" id="image" type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif">
                        <div class="form-text">PNG, JPG, WEBP, GIF 이미지를 8MB 이하로 첨부할 수 있습니다. 이미지는 저장하지 않고 Discord 알림으로만 전송합니다. 일반 사용자는 관리자 설정에 따라 문의 등록 횟수가 제한될 수 있습니다.</div>
                    </div>
                    <div class="col-12"><button class="btn btn-primary" type="submit">문의 보내기</button></div>
                </form>
            </section>
            <section class="border rounded-2 bg-white">
                <div class="p-3 border-bottom">
                    <h2 class="h5 mb-1">내 문의 내역</h2>
                    <p class="text-secondary mb-0">답변이 등록되면 이 화면에서 확인할 수 있습니다.</p>
                </div>
                %s
            </section>',
            CsrfService::input(),
            $this->supportInquiryList($inquiries, $messagesByInquiry)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $inquiries
     * @param array<int, array<int, array<string, mixed>>> $messagesByInquiry
     */
    private function supportInquiryList(array $inquiries, array $messagesByInquiry): string
    {
        if ($inquiries === []) {
            return '<div class="p-4 text-center text-secondary">아직 등록한 문의가 없습니다.</div>';
        }

        $items = '';

        foreach ($inquiries as $inquiry) {
            $newReplyBadge = (string)$inquiry['status'] === 'answered' && ($inquiry['user_read_at'] ?? null) === null
                ? '<span class="badge text-bg-primary ms-2">새 답변</span>'
                : '';
            $messages = $messagesByInquiry[(int)$inquiry['id']] ?? [];
            $conversation = $this->supportConversationTimeline($messages, $newReplyBadge);
            $followUp = (string)$inquiry['status'] === 'closed'
                ? '<div class="mt-3 p-3 rounded-2 bg-light text-secondary">종료된 문의입니다. 추가 질문이 필요하면 새 문의를 등록해 주세요.</div>'
                : sprintf(
                    '<form class="mt-3" method="post" action="/support/%d/messages">
                        %s
                        <label class="form-label" for="supportMessage%d">추가 질문</label>
                        <textarea class="form-control" id="supportMessage%d" name="message" rows="3" maxlength="5000" required></textarea>
                        <button class="btn btn-sm btn-primary mt-2" type="submit">추가 질문 보내기</button>
                    </form>',
                    (int)$inquiry['id'],
                    CsrfService::input(),
                    (int)$inquiry['id'],
                    (int)$inquiry['id']
                );

            $items .= sprintf(
                '<article class="p-3 border-bottom">
                    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                        <div>
                            <h3 class="h6 mb-1">%s</h3>
                            <div class="text-secondary small">%s · %s</div>
                        </div>
                        %s
                    </div>
                    %s
                    %s
                </article>',
                $this->h((string)$inquiry['subject']),
                $this->h('#' . (string)$inquiry['id']),
                $this->h((string)$inquiry['created_at']),
                $this->supportStatusBadge((string)$inquiry['status']),
                $conversation,
                $followUp
            );
        }

        return $items;
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     */
    private function supportConversationTimeline(array $messages, string $newReplyBadge = ''): string
    {
        if ($messages === []) {
            return '<div class="mt-3 p-3 rounded-2 bg-light text-secondary">대화 내역을 불러오지 못했습니다.</div>';
        }

        $items = '';

        foreach ($messages as $message) {
            $senderRole = (string)($message['sender_role'] ?? 'user');
            $isAdmin = $senderRole === 'admin';
            $label = $isAdmin ? '관리자 답변' : (((bool)($message['is_initial'] ?? false)) ? '최초 문의' : '추가 질문');
            $class = $isAdmin ? 'border-primary-subtle bg-primary-subtle' : 'bg-light';
            $badge = $isAdmin ? $newReplyBadge : '';

            $items .= sprintf(
                '<div class="p-3 rounded-2 %s">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2 flex-wrap">
                        <div class="fw-semibold">%s%s</div>
                        <div class="text-secondary small">%s</div>
                    </div>
                    <div class="text-break">%s</div>
                </div>',
                $class,
                $this->h($label),
                $badge,
                $this->h((string)($message['created_at'] ?? '')),
                nl2br($this->h((string)($message['message'] ?? '')))
            );
        }

        return '<div class="mt-3 d-grid gap-2">' . $items . '</div>';
    }

    /**
     * @param array<string, mixed> $user
     * @param array<int, array<string, mixed>> $inquiries
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function supportMessagesByInquiryForUser(array $user, array $inquiries): array
    {
        $messagesByInquiry = [];

        foreach ($inquiries as $inquiry) {
            $inquiryId = (int)$inquiry['id'];
            $messagesByInquiry[$inquiryId] = $this->supportInquiryService->messagesForUser($user, $inquiryId);
        }

        return $messagesByInquiry;
    }

    /**
     * @param array<int, array<string, mixed>> $inquiries
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function supportMessagesByInquiryForAdmin(array $inquiries): array
    {
        $messagesByInquiry = [];

        foreach ($inquiries as $inquiry) {
            $inquiryId = (int)$inquiry['id'];
            $messagesByInquiry[$inquiryId] = $this->supportInquiryService->messagesForAdmin($inquiryId);
        }

        return $messagesByInquiry;
    }

    private function supportStatusBadge(string $status): string
    {
        $label = match ($status) {
            'answered' => '답변 완료',
            'closed' => '종료',
            default => '접수',
        };
        $class = match ($status) {
            'answered' => 'success',
            'closed' => 'secondary',
            default => 'warning text-dark',
        };

        return sprintf('<span class="badge text-bg-%s">%s</span>', $class, $this->h($label));
    }

    private function privacyPage(): string
    {
        return
            '<div class="mb-4">
                <h1 class="h3 mb-1">개인정보처리방침</h1>
                <p class="text-secondary mb-0">머함은 근무시간 관리에 필요한 최소한의 정보를 사용합니다.</p>
            </div>
            <section class="border rounded-2 bg-white p-3">
                <h2 class="h5">수집하는 정보</h2>
                <p class="text-secondary">회원가입과 로그인에 필요한 이메일, 이름, 비밀번호 해시를 저장합니다. 사용자가 입력한 근무일, 시작/종료 시간, 휴게 시간, 메모, 알림 설정도 서비스 제공을 위해 저장됩니다.</p>
                <h2 class="h5 mt-4">이용 목적</h2>
                <p class="text-secondary">근무시간 입력, 조회, 월별 근무 내역 정리, 알림 발송, 보안 감사 로그 기록에 사용합니다.</p>
                <h2 class="h5 mt-4">보관과 보호</h2>
                <p class="text-secondary">비밀번호는 원문이 아닌 해시로 저장합니다. 알림 토큰 등 민감 정보는 서버 측에서 보호하며, 사용자의 근무 기록은 로그인한 본인 기준으로 접근을 제한합니다.</p>
                <h2 class="h5 mt-4">문의</h2>
                <p class="text-secondary mb-0">개인정보 관련 문의는 서비스 운영자에게 전달해 주세요.</p>
            </section>';
    }

    private function termsPage(): string
    {
        return
            '<div class="mb-4">
                <h1 class="h3 mb-1">이용약관</h1>
                <p class="text-secondary mb-0">머함 이용 전 확인해야 할 기본 조건입니다.</p>
            </div>
            <section class="border rounded-2 bg-white p-3">
                <h2 class="h5">서비스 목적</h2>
                <p class="text-secondary">머함은 사용자가 알바와 파트타임 근무시간을 기록하고 월별 내역을 정리할 수 있도록 돕는 웹앱입니다.</p>
                <h2 class="h5 mt-4">사용자 책임</h2>
                <p class="text-secondary">사용자는 본인의 근무 기록을 정확하게 입력하고, 계정 정보를 안전하게 관리해야 합니다. 급여 정산이나 공식 증빙 제출 전에는 실제 근무 조건과 사업장 기준을 함께 확인해야 합니다.</p>
                <h2 class="h5 mt-4">서비스 제한</h2>
                <p class="text-secondary">AI 변환, 알림 발송 등 일부 기능은 관리자 설정, 사용 한도, 외부 서비스 상태에 따라 제한될 수 있습니다.</p>
                <h2 class="h5 mt-4">변경</h2>
                <p class="text-secondary mb-0">운영상 필요한 경우 서비스 기능과 약관은 변경될 수 있습니다.</p>
            </section>';
    }

    /**
     * @param array<int, array{0: string, 1: string, 2?: string}> $items
     */
    private function featureCards(array $items): string
    {
        $html = '';

        foreach ($items as $item) {
            [$title, $description] = $item;
            $href = isset($item[2]) && is_string($item[2]) ? $item[2] : null;

            if ($href !== null) {
                $html .= sprintf(
                    '<div class="col-12 col-md-6 col-lg-3"><a class="border rounded-2 bg-white p-3 h-100 d-flex flex-column text-decoration-none text-body" href="%s"><div class="d-flex justify-content-between align-items-start gap-3 mb-2"><h2 class="h6 mb-0">%s</h2><span class="text-primary fw-semibold" aria-hidden="true">&gt;</span></div><p class="text-secondary mb-0">%s</p></a></div>',
                    $this->h($href),
                    $this->h($title),
                    $this->h($description)
                );
                continue;
            }

            $html .= sprintf(
                '<div class="col-12 col-md-6 col-lg-3"><div class="border rounded-2 bg-white p-3 h-100"><h2 class="h6 mb-2">%s</h2><p class="text-secondary mb-0">%s</p></div></div>',
                $this->h($title),
                $this->h($description)
            );
        }

        return $html;
    }

    private function featureEntryPath(string $targetPath): string
    {
        if ($this->hasSessionCookie() && SessionService::userId() !== null) {
            return $targetPath;
        }

        return '/login?returnTo=' . rawurlencode($targetPath);
    }

    private function faqItem(string $id, string $question, string $answer, bool $open): string
    {
        return sprintf(
            '<div class="accordion-item">
                <h2 class="accordion-header"><button class="accordion-button%s" type="button" data-bs-toggle="collapse" data-bs-target="#%s" aria-expanded="%s" aria-controls="%s">%s</button></h2>
                <div id="%s" class="accordion-collapse collapse%s" data-bs-parent="#faqList"><div class="accordion-body text-secondary">%s</div></div>
            </div>',
            $open ? '' : ' collapsed',
            $this->h($id),
            $open ? 'true' : 'false',
            $this->h($id),
            $this->h($question),
            $this->h($id),
            $open ? ' show' : '',
            $this->h($answer)
        );
    }

    /**
     * @param array<string, mixed> $user
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, mixed> $summary
     * @param array<string, mixed>|null $notificationSetting
     */
    private function workEntriesHomePage(array $user, array $entries, array $summary, ?array $notificationSetting, string $topPanels, string $payrollPanel): string
    {
        $adminAction = ($user['role'] ?? '') === 'admin'
            ? '<a class="btn btn-outline-primary" href="/admin/ai-users">AI 사용자 관리</a><a class="btn btn-outline-primary" href="/admin/support-inquiries">문의 관리</a>'
            : '';

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">근무 기록</h1><p class="text-secondary mb-0">%s · %s</p></div>
                <div class="d-flex gap-2 flex-wrap">%s<form method="post" action="/logout">%s<button class="btn btn-outline-secondary" type="submit">로그아웃</button></form></div>
            </div>
            %s
            <section class="row g-3 mb-3">
                %s
            </section>
            %s
            <section class="border rounded-2 bg-white p-3 mb-3">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3 flex-wrap">
                    <div><h2 class="h5 mb-1">빠른 작업</h2><p class="text-secondary mb-0">자주 쓰는 근무시간 관리 기능입니다.</p></div>
                    <a class="btn btn-sm btn-outline-secondary" href="/work-entries/search">이번 달 전체 보기</a>
                </div>
                <div class="row g-3">
                    %s
                </div>
            </section>
            <section class="border rounded-2 bg-white">
                <div class="d-flex justify-content-between align-items-center gap-3 p-3 border-bottom flex-wrap">
                    <h2 class="h5 mb-0">최근 근무 기록</h2>
                    <a class="btn btn-sm btn-outline-primary" href="/work-entries/search">전체 조회</a>
                </div>
                %s
            </section>',
            $this->h((string)$user['name']),
            $this->h((string)$user['email']),
            $adminAction,
            CsrfService::input(),
            $topPanels,
            $this->dashboardSummaryCards($summary, $notificationSetting),
            $payrollPanel,
            $this->quickActionCards(),
            $this->entriesTable($entries, '/work-entries')
        );
    }

    /**
     * @param array<string, mixed> $summary
     * @param array<string, mixed>|null $notificationSetting
     */
    private function dashboardSummaryCards(array $summary, ?array $notificationSetting): string
    {
        $cards = [
            ['이번 달 실근무', $this->formatMinutes((int)($summary['work_minutes'] ?? 0)), '저장된 근무시간 기준'],
            ['근무일', (string)(int)($summary['total_work_days'] ?? 0) . '일', '이번 달 출근한 날짜'],
            ['기록 수', (string)(int)($summary['total_entries'] ?? 0) . '건', '활성 근무 기록'],
            ['정기 발송', $this->notificationSettingStatus($notificationSetting), '요약 메시지 설정'],
        ];
        $html = '';

        foreach ($cards as [$label, $value, $help]) {
            $html .= sprintf(
                '<div class="col-6 col-lg-3">
                    <div class="border rounded-2 bg-white p-3 h-100">
                        <div class="text-secondary small mb-1">%s</div>
                        <div class="fs-4 fw-semibold">%s</div>
                        <div class="text-secondary small mt-1">%s</div>
                    </div>
                </div>',
                $this->h($label),
                $this->h($value),
                $this->h($help)
            );
        }

        return $html;
    }

    /**
     * @param array<string, mixed>|null $notificationSetting
     */
    private function notificationSettingStatus(?array $notificationSetting): string
    {
        if ($notificationSetting === null) {
            return '미설정';
        }

        return (int)($notificationSetting['is_active'] ?? 0) === 1 ? '활성' : '비활성';
    }

    private function quickActionCards(): string
    {
        $actions = [
            ['/work-entries/create', '근무시간 입력', '근무일, 시작·종료 시간, 휴게 시간을 저장합니다.'],
            ['/work-entries/search', '근무시간 조회·복사', '원하는 기간의 합계와 공유용 근무요약을 확인합니다.'],
            ['/work-entries/calendar', '근무 달력', '한 달 근무를 달력으로 보고 날짜를 눌러 바로 입력합니다.'],
            ['/work-entries/import', '일괄 입력', '여러 줄의 근무 메모를 한 번에 기록으로 바꿉니다.'],
            ['/notification-settings', '정기 발송 설정', '근무 요약을 텔레그램이나 디스코드로 보냅니다.'],
        ];
        $html = '';

        foreach ($actions as [$href, $title, $description]) {
            $html .= sprintf(
                '<div class="col-12 col-md-4 col-lg">
                    <a class="d-flex flex-column border rounded-2 p-3 h-100 text-decoration-none text-body" href="%s">
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                            <h3 class="h6 mb-0">%s</h3>
                            <span class="text-primary fw-semibold" aria-hidden="true">&gt;</span>
                        </div>
                        <p class="text-secondary small mb-3">%s</p>
                        <span class="btn btn-sm btn-outline-primary align-self-end mt-auto">열기</span>
                    </a>
                </div>',
                $this->h($href),
                $this->h($title),
                $this->h($description)
            );
        }

        return $html;
    }

    /**
     * @param array<int, array<string, mixed>> $users
     * @param array<int, array<string, mixed>> $logs
     */
    private function adminAiUsersPage(array $users, array $logs, int $adminUserId): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">AI 사용자 관리</h1><p class="text-secondary mb-0">사용자별 AI 권한과 계정 접속 상태를 관리합니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            <section class="border rounded-2 bg-white mb-3">
                <div class="p-3 border-bottom">
                    <h2 class="h5 mb-1">사용자 권한과 접속</h2>
                    <p class="text-secondary mb-0">새 사용자는 기본적으로 AI 사용 불가, 일일 한도 0회입니다. 원치 않는 접속은 세션과 자동로그인을 함께 제거합니다.</p>
                </div>
                <div class="table-responsive d-none d-lg-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>사용자</th><th>역할</th><th class="text-end">오늘</th><th class="text-end">전체</th><th>접속</th><th>최근 사용</th><th class="text-end">권한</th></tr></thead>
                        <tbody>%s</tbody>
                    </table>
                </div>
                <div class="d-lg-none">%s</div>
            </section>
            <section class="border rounded-2 bg-white">
                <div class="p-3 border-bottom">
                    <h2 class="h5 mb-1">최근 AI 사용 로그</h2>
                    <p class="text-secondary mb-0">입력 원문은 저장하지 않고 SHA-256 해시와 결과만 기록합니다.</p>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>시간</th><th>사용자</th><th>모델</th><th>결과</th><th>오류</th></tr></thead>
                        <tbody>%s</tbody>
                    </table>
                </div>
            </section>',
            $this->adminAiUserRows($users, $adminUserId),
            $this->adminAiUserCards($users, $adminUserId),
            $this->adminAiUsageLogRows($logs)
        );
    }

    /**
     * @param array{all: int, open: int, answered: int, closed: int} $counts
     * @param array{maxPerHour: int, maxPerDay: int} $rateLimits
     */
    private function adminSupportInquiriesPage(array $inquiries, array $messagesByInquiry, string $status, array $counts, array $rateLimits): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">문의 관리</h1><p class="text-secondary mb-0">사용자 문의를 확인하고 앱 내부 답변함으로 답변합니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            %s
            <section class="border rounded-2 bg-white">
                <div class="d-flex justify-content-between align-items-start gap-3 p-3 border-bottom flex-wrap">
                    <div>
                        <h2 class="h5 mb-1">최근 문의</h2>
                        <p class="text-secondary mb-0">이미지는 서버에 저장하지 않으며, Discord 전송용 메타데이터만 남습니다.</p>
                    </div>
                    %s
                </div>
                <div class="table-responsive d-none d-lg-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>문의</th><th>사용자</th><th>상태</th><th>내용</th><th>첨부</th><th>처리</th></tr></thead>
                        <tbody>%s</tbody>
                    </table>
                </div>
                <div class="d-lg-none">%s</div>
            </section>',
            $this->supportRateLimitSettingsPanel($rateLimits),
            $this->adminSupportFilterLinks($status, $counts),
            $this->adminSupportInquiryRows($inquiries, $messagesByInquiry, $status),
            $this->adminSupportInquiryCards($inquiries, $messagesByInquiry, $status)
        );
    }

    /**
     * @param array{maxPerHour: int, maxPerDay: int} $rateLimits
     */
    private function supportRateLimitSettingsPanel(array $rateLimits): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3">
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                    <div>
                        <h2 class="h5 mb-1">문의 작성 제한</h2>
                        <p class="text-secondary mb-0">일반 사용자가 문의를 과도하게 등록하지 않도록 제한합니다. 0은 제한 없음입니다.</p>
                    </div>
                    <form class="d-flex align-items-end gap-2 flex-wrap" method="post" action="/admin/support-inquiries/settings">
                        %s
                        <div>
                            <label class="form-label small mb-1" for="supportMaxPerHour">1시간</label>
                            <input class="form-control form-control-sm text-end" id="supportMaxPerHour" type="number" min="0" max="1000" name="supportMaxPerHour" value="%d" required style="width: 96px">
                        </div>
                        <div>
                            <label class="form-label small mb-1" for="supportMaxPerDay">하루</label>
                            <input class="form-control form-control-sm text-end" id="supportMaxPerDay" type="number" min="0" max="1000" name="supportMaxPerDay" value="%d" required style="width: 96px">
                        </div>
                        <button class="btn btn-sm btn-primary" type="submit">저장</button>
                    </form>
                </div>
            </section>',
            CsrfService::input(),
            (int)$rateLimits['maxPerHour'],
            (int)$rateLimits['maxPerDay']
        );
    }

    /**
     * @param array{all: int, open: int, answered: int, closed: int} $counts
     */
    private function adminSupportFilterLinks(string $activeStatus, array $counts): string
    {
        $items = [
            'all' => '전체',
            'open' => '접수',
            'answered' => '답변 완료',
            'closed' => '종료',
        ];
        $html = '<div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="문의 상태 필터">';

        foreach ($items as $status => $label) {
            $class = $status === $activeStatus ? 'btn-primary' : 'btn-outline-primary';
            $href = $status === 'all' ? '/admin/support-inquiries' : '/admin/support-inquiries?status=' . rawurlencode($status);
            $html .= sprintf(
                '<a class="btn %s" href="%s">%s <span class="badge text-bg-light text-primary">%d</span></a>',
                $class,
                $this->h($href),
                $this->h($label),
                (int)($counts[$status] ?? 0)
            );
        }

        return $html . '</div>';
    }

    /**
     * @param array<int, array<string, mixed>> $inquiries
     */
    private function adminSupportInquiryRows(array $inquiries, array $messagesByInquiry, string $activeStatus): string
    {
        if ($inquiries === []) {
            return '<tr><td class="text-center text-secondary py-4" colspan="6">문의가 없습니다.</td></tr>';
        }

        $rows = '';

        foreach ($inquiries as $inquiry) {
            $image = isset($inquiry['image_filename']) && $inquiry['image_filename'] !== null
                ? sprintf(
                    '<div>%s</div><div class="text-secondary small">%s</div>',
                    $this->h((string)$inquiry['image_filename']),
                    $this->h($this->formatBytes((int)($inquiry['image_size'] ?? 0)))
                )
                : '<span class="text-secondary">없음</span>';
            $discord = (int)($inquiry['discord_sent'] ?? 0) === 1
                ? '<div class="text-success small">Discord 전송됨</div>'
                : '<div class="text-warning small">Discord 미전송</div>';
            $discordError = isset($inquiry['discord_error']) && trim((string)$inquiry['discord_error']) !== ''
                ? '<div class="text-danger small text-break">' . $this->h((string)$inquiry['discord_error']) . '</div>'
                : '';
            $readState = isset($inquiry['user_read_at']) && $inquiry['user_read_at'] !== null
                ? '<div class="text-success small">사용자 확인: ' . $this->h((string)$inquiry['user_read_at']) . '</div>'
                : ((string)$inquiry['status'] === 'answered' ? '<div class="text-warning small">사용자 미확인</div>' : '');
            $closeForm = (string)$inquiry['status'] === 'closed'
                ? '<div class="text-secondary small">종료: ' . $this->h((string)($inquiry['closed_at'] ?? '')) . '</div>'
                : sprintf(
                    '<form class="mt-2" method="post" action="/admin/support-inquiries/%d/close" onsubmit="return confirm(\'문의를 종료 처리하시겠습니까?\')">%s<input type="hidden" name="status" value="%s"><button class="btn btn-sm btn-outline-secondary" type="submit">종료 처리</button></form>',
                    (int)$inquiry['id'],
                    CsrfService::input(),
                    $this->h($activeStatus)
                );
            $answerForm = $this->adminSupportAnswerForm($inquiry, $activeStatus, 'adminReply');

            $rows .= sprintf(
                '<tr>
                    <td><div class="fw-semibold">%s</div><div class="text-secondary small">#%d · %s</div></td>
                    <td><div>%s</div><div class="text-secondary small">%s</div></td>
                    <td>%s</td>
                    <td style="min-width:300px;white-space:normal">%s</td>
                    <td>%s%s%s</td>
                    <td style="min-width:280px;white-space:normal">
                        %s
                        %s
                        %s
                    </td>
                </tr>',
                $this->h((string)$inquiry['subject']),
                (int)$inquiry['id'],
                $this->h((string)$inquiry['created_at']),
                $this->h((string)($inquiry['name'] ?? '')),
                $this->h((string)($inquiry['email'] ?? '')),
                $this->supportStatusBadge((string)$inquiry['status']),
                $this->supportConversationTimeline($messagesByInquiry[(int)$inquiry['id']] ?? []),
                $image,
                $discord,
                $discordError,
                $answerForm,
                $readState,
                $closeForm
            );
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $inquiries
     * @param array<int, array<int, array<string, mixed>>> $messagesByInquiry
     */
    private function adminSupportInquiryCards(array $inquiries, array $messagesByInquiry, string $activeStatus): string
    {
        if ($inquiries === []) {
            return '<div class="p-4 text-center text-secondary">문의가 없습니다.</div>';
        }

        $cards = '';

        foreach ($inquiries as $inquiry) {
            $image = isset($inquiry['image_filename']) && $inquiry['image_filename'] !== null
                ? sprintf(
                    '<div class="small"><span class="fw-semibold">첨부</span> %s <span class="text-secondary">(%s)</span></div>',
                    $this->h((string)$inquiry['image_filename']),
                    $this->h($this->formatBytes((int)($inquiry['image_size'] ?? 0)))
                )
                : '<div class="small text-secondary">첨부 없음</div>';
            $discord = (int)($inquiry['discord_sent'] ?? 0) === 1
                ? '<div class="text-success small">Discord 전송됨</div>'
                : '<div class="text-warning small">Discord 미전송</div>';
            $discordError = isset($inquiry['discord_error']) && trim((string)$inquiry['discord_error']) !== ''
                ? '<div class="text-danger small text-break">' . $this->h((string)$inquiry['discord_error']) . '</div>'
                : '';
            $readState = isset($inquiry['user_read_at']) && $inquiry['user_read_at'] !== null
                ? '<div class="text-success small">사용자 확인: ' . $this->h((string)$inquiry['user_read_at']) . '</div>'
                : ((string)$inquiry['status'] === 'answered' ? '<div class="text-warning small">사용자 미확인</div>' : '');
            $closeForm = (string)$inquiry['status'] === 'closed'
                ? '<div class="text-secondary small mt-2">종료: ' . $this->h((string)($inquiry['closed_at'] ?? '')) . '</div>'
                : sprintf(
                    '<form class="mt-2" method="post" action="/admin/support-inquiries/%d/close" onsubmit="return confirm(\'문의를 종료 처리하시겠습니까?\')">%s<input type="hidden" name="status" value="%s"><button class="btn btn-outline-secondary w-100" type="submit">종료 처리</button></form>',
                    (int)$inquiry['id'],
                    CsrfService::input(),
                    $this->h($activeStatus)
                );

            $cards .= sprintf(
                '<article class="p-3 border-bottom">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="min-w-0">
                            <h3 class="h6 mb-1 text-break">%s</h3>
                            <div class="text-secondary small">#%d · %s</div>
                        </div>
                        %s
                    </div>
                    <div class="mb-3">
                        <div class="fw-semibold">%s</div>
                        <div class="text-secondary small text-break">%s</div>
                    </div>
                    %s
                    <div class="mt-3">%s%s%s%s</div>
                    <div class="mt-3">%s%s</div>
                </article>',
                $this->h((string)$inquiry['subject']),
                (int)$inquiry['id'],
                $this->h((string)$inquiry['created_at']),
                $this->supportStatusBadge((string)$inquiry['status']),
                $this->h((string)($inquiry['name'] ?? '')),
                $this->h((string)($inquiry['email'] ?? '')),
                $this->supportConversationTimeline($messagesByInquiry[(int)$inquiry['id']] ?? []),
                $image,
                $discord,
                $discordError,
                $readState,
                $this->adminSupportAnswerForm($inquiry, $activeStatus, 'adminReplyMobile'),
                $closeForm
            );
        }

        return $cards;
    }

    /**
     * @param array<string, mixed> $inquiry
     */
    private function adminSupportAnswerForm(array $inquiry, string $activeStatus, string $idPrefix): string
    {
        if ((string)$inquiry['status'] === 'closed') {
            return '<div class="p-3 rounded-2 bg-light text-secondary small">종료된 문의입니다.</div>';
        }

        $fieldId = $idPrefix . (string)$inquiry['id'];
        $answeredAt = isset($inquiry['answered_at']) && $inquiry['answered_at'] !== null
            ? '<div class="text-secondary small mt-2">최근 답변: ' . $this->h((string)$inquiry['answered_at']) . '</div>'
            : '';

        return sprintf(
            '<form method="post" action="/admin/support-inquiries/%d/answer">
                %s
                <label class="form-label small" for="%s">답변</label>
                <textarea class="form-control form-control-sm mb-2" id="%s" name="adminReply" rows="4" maxlength="5000" required></textarea>
                <input type="hidden" name="status" value="%s">
                <button class="btn btn-sm btn-primary w-100" type="submit">답변 보내기</button>
                %s
            </form>',
            (int)$inquiry['id'],
            CsrfService::input(),
            $this->h($fieldId),
            $this->h($fieldId),
            $this->h($activeStatus),
            $answeredAt
        );
    }

    /**
     * @param array<int, array<string, mixed>> $users
     */
    private function adminAiUserRows(array $users, int $adminUserId): string
    {
        if ($users === []) {
            return '<tr><td class="text-center text-secondary py-4" colspan="7">사용자가 없습니다.</td></tr>';
        }

        $rows = '';

        foreach ($users as $user) {
            $enabled = (int)($user['ai_enabled'] ?? 0) === 1;
            $dailyLimit = (int)($user['ai_daily_limit'] ?? 0);
            $usedToday = (int)($user['ai_used_today'] ?? 0);
            $remaining = max(0, $dailyLimit - $usedToday);
            $lastUsedAt = isset($user['last_used_at']) && $user['last_used_at'] !== null
                ? (string)$user['last_used_at']
                : '-';
            $sessionCount = (int)($user['active_session_count'] ?? 0);
            $rememberCount = (int)($user['active_remember_token_count'] ?? 0);
            $revokeAction = (int)$user['id'] === $adminUserId
                ? '<div class="text-secondary small">현재 관리자</div>'
                : sprintf(
                    '<form method="post" action="/admin/ai-users/%d/revoke-access" onsubmit="return confirm(\'해당 계정의 모든 접속과 자동로그인을 제거하시겠습니까?\')">%s<button class="btn btn-sm btn-outline-danger" type="submit">접속 차단</button></form>',
                    (int)$user['id'],
                    CsrfService::input()
                );

            $rows .= sprintf(
                '<tr>
                    <td><div class="fw-semibold">%s</div><div class="text-secondary small">%s</div></td>
                    <td>%s</td>
                    <td class="text-end">%d/%d회<div class="text-secondary small">남은 %d회</div></td>
                    <td class="text-end">%d회</td>
                    <td><div>세션 %d개</div><div class="text-secondary small">자동로그인 %d개</div>%s</td>
                    <td>%s</td>
                    <td>
                        <form class="d-flex justify-content-end align-items-center gap-2 flex-wrap" method="post" action="/admin/ai-users/%d">
                            %s
                            <input type="hidden" name="aiEnabled" value="0">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" id="aiEnabled%d" type="checkbox" name="aiEnabled" value="1"%s>
                                <label class="form-check-label small" for="aiEnabled%d">허용</label>
                            </div>
                            <label class="visually-hidden" for="aiDailyLimit%d">일일 한도</label>
                            <input class="form-control form-control-sm text-end" id="aiDailyLimit%d" type="number" min="0" max="10000" name="aiDailyLimit" value="%d" style="width: 104px">
                            <button class="btn btn-sm btn-primary" type="submit">저장</button>
                        </form>
                    </td>
                </tr>',
                $this->h((string)$user['name']),
                $this->h((string)$user['email']),
                $this->h((string)$user['role']),
                $usedToday,
                $dailyLimit,
                $remaining,
                (int)($user['ai_total_usage_count'] ?? 0),
                $sessionCount,
                $rememberCount,
                $revokeAction,
                $this->h($lastUsedAt),
                (int)$user['id'],
                CsrfService::input(),
                (int)$user['id'],
                $enabled ? ' checked' : '',
                (int)$user['id'],
                (int)$user['id'],
                (int)$user['id'],
                $dailyLimit
            );
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $users
     */
    private function adminAiUserCards(array $users, int $adminUserId): string
    {
        if ($users === []) {
            return '<div class="p-4 text-center text-secondary">사용자가 없습니다.</div>';
        }

        $cards = '';

        foreach ($users as $user) {
            $enabled = (int)($user['ai_enabled'] ?? 0) === 1;
            $dailyLimit = (int)($user['ai_daily_limit'] ?? 0);
            $usedToday = (int)($user['ai_used_today'] ?? 0);
            $remaining = max(0, $dailyLimit - $usedToday);
            $lastUsedAt = isset($user['last_used_at']) && $user['last_used_at'] !== null
                ? (string)$user['last_used_at']
                : '-';
            $sessionCount = (int)($user['active_session_count'] ?? 0);
            $rememberCount = (int)($user['active_remember_token_count'] ?? 0);
            $revokeAction = (int)$user['id'] === $adminUserId
                ? '<div class="text-secondary small">현재 관리자</div>'
                : sprintf(
                    '<form method="post" action="/admin/ai-users/%d/revoke-access" onsubmit="return confirm(\'해당 계정의 모든 접속과 자동로그인을 제거하시겠습니까?\')">%s<button class="btn btn-outline-danger w-100" type="submit">접속 차단</button></form>',
                    (int)$user['id'],
                    CsrfService::input()
                );

            $cards .= sprintf(
                '<article class="p-3 border-bottom">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                        <div class="min-w-0">
                            <h3 class="h6 mb-1 text-break">%s</h3>
                            <div class="text-secondary small text-break">%s</div>
                        </div>
                        <span class="badge text-bg-secondary">%s</span>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6"><div class="border rounded-2 p-2"><div class="text-secondary small">오늘</div><div class="fw-semibold">%d/%d회</div><div class="text-secondary small">남은 %d회</div></div></div>
                        <div class="col-6"><div class="border rounded-2 p-2"><div class="text-secondary small">전체</div><div class="fw-semibold">%d회</div><div class="text-secondary small">최근 %s</div></div></div>
                        <div class="col-6"><div class="border rounded-2 p-2"><div class="text-secondary small">세션</div><div class="fw-semibold">%d개</div></div></div>
                        <div class="col-6"><div class="border rounded-2 p-2"><div class="text-secondary small">자동로그인</div><div class="fw-semibold">%d개</div></div></div>
                    </div>
                    <form class="d-grid gap-2" method="post" action="/admin/ai-users/%d">
                        %s
                        <input type="hidden" name="aiEnabled" value="0">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" id="aiEnabledMobile%d" type="checkbox" name="aiEnabled" value="1"%s>
                            <label class="form-check-label small" for="aiEnabledMobile%d">AI 사용 허용</label>
                        </div>
                        <label class="form-label small mb-0" for="aiDailyLimitMobile%d">일일 한도</label>
                        <input class="form-control text-end" id="aiDailyLimitMobile%d" type="number" min="0" max="10000" name="aiDailyLimit" value="%d">
                        <button class="btn btn-primary" type="submit">권한 저장</button>
                    </form>
                    <div class="mt-2">%s</div>
                </article>',
                $this->h((string)$user['name']),
                $this->h((string)$user['email']),
                $this->h((string)$user['role']),
                $usedToday,
                $dailyLimit,
                $remaining,
                (int)($user['ai_total_usage_count'] ?? 0),
                $this->h($lastUsedAt),
                $sessionCount,
                $rememberCount,
                (int)$user['id'],
                CsrfService::input(),
                (int)$user['id'],
                $enabled ? ' checked' : '',
                (int)$user['id'],
                (int)$user['id'],
                (int)$user['id'],
                $dailyLimit,
                $revokeAction
            );
        }

        return $cards;
    }

    /**
     * @param array<int, array<string, mixed>> $logs
     */
    private function adminAiUsageLogRows(array $logs): string
    {
        if ($logs === []) {
            return '<tr><td class="text-center text-secondary py-4" colspan="5">AI 사용 로그가 없습니다.</td></tr>';
        }

        $rows = '';

        foreach ($logs as $log) {
            $errorMessage = isset($log['error_message']) && is_string($log['error_message']) && trim($log['error_message']) !== ''
                ? $log['error_message']
                : '-';

            $rows .= sprintf(
                '<tr>
                    <td>%s</td>
                    <td><div class="fw-semibold">%s</div><div class="text-secondary small">%s</div></td>
                    <td>%s<div class="text-secondary small">%s</div></td>
                    <td>%s</td>
                    <td class="text-break">%s</td>
                </tr>',
                $this->h((string)$log['created_at']),
                $this->h((string)$log['name']),
                $this->h((string)$log['email']),
                $this->h((string)$log['provider']),
                $this->h((string)$log['model']),
                $this->aiUsageResultBadge((string)$log['result']),
                $this->h($errorMessage)
            );
        }

        return $rows;
    }

    private function aiUsageResultBadge(string $result): string
    {
        $class = match ($result) {
            'success' => 'success',
            'failed' => 'danger',
            'rate_limited' => 'warning text-dark',
            'disabled' => 'secondary',
            default => 'info text-dark',
        };

        return sprintf('<span class="badge text-bg-%s">%s</span>', $class, $this->h($result));
    }

    /**
     * @param array{start: string, end: string} $times
     */
    private function createWorkEntryPage(string $workDate, array $times, string $breakRulesJson, string $workplaceField): string
    {
        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">근무시간 입력</h1><p class="text-secondary mb-0">근무일, 시작/종료 시간, 휴게 시간을 입력합니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            <section class="border rounded-2 bg-white p-3">
                <form class="row g-3" method="post" action="/work-entries">
                    %s
                    %s
                    <div class="col-12"><button class="btn btn-success" type="submit">저장</button></div>
                </form>
            </section>',
            CsrfService::input(),
            $this->workEntryFormFields($workDate, $times, $breakRulesJson, $workplaceField)
        );
    }

    /**
     * @param array<string, mixed> $aiStatus
     */
    private function importWorkEntriesPage(array $aiStatus): string
    {
        $aiUsable = (bool)($aiStatus['usable'] ?? false);
        $aiHelp = $this->aiUsageHelp($aiStatus);
        $sample = "04/04 5:30 - 16:00\n04/05 14:00 - 16:30\n\n04/13 9:30 - 10:00 , 14:15 - 16:15";

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">근무시간 일괄 입력</h1><p class="text-secondary mb-0">정규 포맷은 빠르게 해석하고, 권한이 있는 사용자는 서버 AI로 애매한 텍스트를 변환합니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            <section class="border rounded-2 bg-white p-3">
                <form class="row g-3" method="post" action="/work-entries/import/preview">
                    %s
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="baseYear">기준 연도</label>
                        <input class="form-control" id="baseYear" name="baseYear" inputmode="numeric" value="%s" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="parserMode">변환 방식</label>
                        <select class="form-select" id="parserMode" name="parserMode">
                            <option value="auto">정규 포맷 우선</option>
                            <option value="pattern">정규 포맷만</option>
                            <option value="ai"%s>AI로 변환</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">AI 사용 상태</label>
                        <div class="form-control bg-light">%s</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="rawText">근무시간 텍스트</label>
                        <textarea class="form-control font-monospace" id="rawText" name="rawText" rows="12" required placeholder="%s"></textarea>
                    </div>
                    <div class="col-12"><button class="btn btn-primary" type="submit">변환 미리보기</button></div>
                </form>
            </section>',
            CsrfService::input(),
            $this->h(date('Y')),
            $aiUsable ? '' : ' disabled',
            $this->h($aiHelp),
            $this->h($sample)
        );
    }

    /**
     * @param array<string, mixed> $aiStatus
     */
    private function aiUsageHelp(array $aiStatus): string
    {
        if (!($aiStatus['configured'] ?? false)) {
            return '서버 AI Key 미설정';
        }

        if (!($aiStatus['enabled'] ?? false)) {
            return 'AI 사용 불가';
        }

        $dailyLimit = (int)($aiStatus['dailyLimit'] ?? 0);
        $usedToday = (int)($aiStatus['usedToday'] ?? 0);
        $provider = (string)($aiStatus['provider'] ?? '');
        $model = (string)($aiStatus['model'] ?? '');

        if ($dailyLimit < 1) {
            return 'AI 일일 한도 0회';
        }

        return sprintf('%s / %s · 오늘 %d/%d회 사용', $provider, $model, $usedToday, $dailyLimit);
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    private function importPreviewPage(array $entries, string $source, string $workplaceField): string
    {
        $rows = '';
        $hidden = '';

        foreach ($entries as $index => $entry) {
            $start = substr((string)$entry['startAt'], 11, 5);
            $end = substr((string)$entry['endAt'], 11, 5);
            $minutes = $this->minutesBetween((string)$entry['startAt'], (string)$entry['endAt']);
            $rows .= sprintf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td class="text-end">%s</td><td>%s</td></tr>',
                $this->h((string)$entry['workDate']),
                $this->h($start),
                $this->h($end),
                $this->h($this->formatMinutes($minutes)),
                $this->h((string)($entry['memo'] ?? ''))
            );

            foreach (['workDate', 'startAt', 'endAt', 'breakMinutes', 'memo'] as $field) {
                $hidden .= sprintf(
                    '<input type="hidden" name="entries[%d][%s]" value="%s">',
                    $index,
                    $this->h($field),
                    $this->h((string)($entry[$field] ?? ''))
                );
            }
        }

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">일괄 입력 확인</h1><p class="text-secondary mb-0">%s 방식으로 %d건을 변환했습니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries/import">다시 입력</a>
            </div>
            <form method="post" action="/work-entries/import">
                %s
                %s
                <section class="border rounded-2 bg-white mb-3">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr><th>근무일</th><th>시작</th><th>종료</th><th class="text-end">시간</th><th>메모</th></tr></thead>
                            <tbody>%s</tbody>
                        </table>
                    </div>
                </section>
                <div class="mb-3" style="max-width:320px">%s</div>
                <button class="btn btn-success" type="submit">확인 후 일괄 저장</button>
            </form>',
            $this->h($source === 'ai' ? 'AI' : '정규 포맷'),
            count($entries),
            CsrfService::input(),
            $hidden,
            $rows,
            $workplaceField
        );
    }

    /**
     * @param array<string, mixed>|null $setting
     */
    private function notificationSettingsPage(?array $setting): string
    {
        $channel = (string)($setting['channel'] ?? 'telegram');
        $summaryPeriodType = (string)($setting['summary_period_type'] ?? 'previous_month');
        $customPeriodFrom = (string)($setting['custom_period_from'] ?? date('Y-m-01'));
        $customPeriodTo = (string)($setting['custom_period_to'] ?? date('Y-m-d'));
        $monthlySendDay = (int)($setting['monthly_send_day'] ?? (int)date('j'));
        $isActive = $setting === null || (int)$setting['is_active'] === 1;
        $appUrl = rtrim(Env::get('APP_URL', 'http://localhost:8000'), '/');
        $triggerDate = date('Y-m-d');
        $examplePayload = json_encode(
            [
                'triggerDate' => $triggerDate,
                'requestId' => 'scheduled-work-summary-' . $triggerDate,
            ],
            JSON_UNESCAPED_SLASHES
        );

        if ($examplePayload === false) {
            $examplePayload = '{"triggerDate":"' . $triggerDate . '"}';
        }

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">정기 발송 설정</h1><p class="text-secondary mb-0">외부 서버가 매일 웹훅을 호출하면 발송일이 맞는 설정만 근무 요약을 전송합니다.</p></div>
                <a class="btn btn-outline-secondary" href="/work-entries">홈</a>
            </div>
            <section class="border rounded-2 bg-white p-3 mb-3">
                <form class="row g-3" method="post" action="/notification-settings">
                    %s
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="channel">전송 채널</label>
                        <select class="form-select" id="channel" name="channel" data-notification-channel required>
                            <option value="telegram"%s>Telegram</option>
                            <option value="discord"%s>Discord</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="monthlySendDay">매월 발송일</label>
                        <select class="form-select" id="monthlySendDay" name="monthlySendDay" required>%s</select>
                    </div>
                    <div class="col-12 col-md-4 d-flex align-items-end">
                        <div class="form-check form-switch pb-2">
                            <input class="form-check-input" id="isActive" type="checkbox" name="isActive" value="1"%s>
                            <label class="form-check-label" for="isActive">활성화</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label d-block">요약 기간 기준</label>
                        <div class="d-flex flex-wrap gap-2" data-summary-period-options>%s</div>
                        <div class="form-text">외부 서버는 매일 실행 신호만 보내고, 실제 요약 기간은 선택한 기준으로 자동 계산합니다.</div>
                    </div>
                    <div class="col-12 col-md-4%s" data-custom-period-panel>
                        <label class="form-label" for="customPeriodFrom">직접 지정 시작일</label>
                        <input class="form-control" id="customPeriodFrom" type="date" name="customPeriodFrom" value="%s">
                    </div>
                    <div class="col-12 col-md-4%s" data-custom-period-panel>
                        <label class="form-label" for="customPeriodTo">직접 지정 종료일</label>
                        <input class="form-control" id="customPeriodTo" type="date" name="customPeriodTo" value="%s">
                    </div>
                    <div class="col-12"><hr></div>
                    <div class="col-12 col-lg-6%s" data-channel-panel="telegram">
                        <h2 class="h6 mb-3">Telegram</h2>
                        <label class="form-label" for="telegramBotToken">Bot token</label>
                        <input class="form-control mb-2" id="telegramBotToken" type="password" name="telegramBotToken" placeholder="%s"%s>
                        <label class="form-label" for="telegramChatId">Chat ID</label>
                        <input class="form-control" id="telegramChatId" name="telegramChatId" placeholder="%s"%s>
                    </div>
                    <div class="col-12 col-lg-6%s" data-channel-panel="discord">
                        <h2 class="h6 mb-3">Discord</h2>
                        <label class="form-label" for="discordWebhookUrl">Webhook URL</label>
                        <input class="form-control" id="discordWebhookUrl" type="password" name="discordWebhookUrl" placeholder="%s"%s>
                    </div>
                    <div class="col-12"><button class="btn btn-primary" type="submit">설정 저장</button></div>
                </form>
            </section>
            <section class="border rounded-2 bg-white p-3 mb-3">
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                    <div>
                        <h2 class="h5 mb-1">수동 발송</h2>
                        <p class="text-secondary mb-0">저장된 정기 발송 설정과 요약 기간 기준으로 지금 바로 메시지를 보냅니다. 사용자별 1시간 3회까지 가능합니다.</p>
                    </div>
                    <form method="post" action="/notification-settings/send">
                        %s
                        <button class="btn btn-primary" type="submit">지금 발송</button>
                    </form>
                </div>
            </section>
            <section class="border rounded-2 bg-white p-3">
                <h2 class="h5 mb-3">외부 서버 호출 예시</h2>
                <pre class="bg-light border rounded-2 p-3 mb-0 overflow-auto"><code>curl -X POST %s/api/webhooks/work-summary \\
  -H "Content-Type: application/json" \\
  -H "X-Webhook-Secret: ${WEBHOOK_SHARED_SECRET}" \\
  -d \'%s\'</code></pre>
            </section>
            <script>
            (() => {
                const select = document.querySelector("[data-notification-channel]");
                if (!select) return;
                const panels = [...document.querySelectorAll("[data-channel-panel]")];
                const syncPanels = () => {
                    panels.forEach((panel) => {
                        const active = panel.dataset.channelPanel === select.value;
                        panel.classList.toggle("d-none", !active);
                        panel.querySelectorAll("input, select, textarea").forEach((input) => {
                            input.disabled = !active;
                            if (input.dataset.requiredWhenActive === "1") {
                                input.required = active;
                            }
                        });
                    });
                };
                select.addEventListener("change", syncPanels);
                syncPanels();
            })();
            (() => {
                const radios = [...document.querySelectorAll("input[name=\'summaryPeriodType\']")];
                const panels = [...document.querySelectorAll("[data-custom-period-panel]")];
                const syncCustomPeriod = () => {
                    const selected = radios.find((radio) => radio.checked)?.value;
                    const active = selected === "custom";
                    panels.forEach((panel) => {
                        panel.classList.toggle("d-none", !active);
                        panel.querySelectorAll("input").forEach((input) => {
                            input.disabled = !active;
                            input.required = active;
                        });
                    });
                };
                radios.forEach((radio) => radio.addEventListener("change", syncCustomPeriod));
                syncCustomPeriod();
            })();
            </script>',
            CsrfService::input(),
            $channel === 'telegram' ? ' selected' : '',
            $channel === 'discord' ? ' selected' : '',
            $this->dayOptions($monthlySendDay),
            $isActive ? ' checked' : '',
            $this->summaryPeriodOptions($summaryPeriodType),
            $summaryPeriodType === 'custom' ? '' : ' d-none',
            $this->h($customPeriodFrom),
            $summaryPeriodType === 'custom' ? '' : ' d-none',
            $this->h($customPeriodTo),
            $channel === 'telegram' ? '' : ' d-none',
            $this->h($this->secretPlaceholder($setting['telegram_bot_token'] ?? null, 'Bot token')),
            $this->requiredWhenEmpty($setting['telegram_bot_token'] ?? null),
            $this->h($this->secretPlaceholder($setting['telegram_chat_id'] ?? null, 'Chat ID')),
            $this->requiredWhenEmpty($setting['telegram_chat_id'] ?? null),
            $channel === 'discord' ? '' : ' d-none',
            $this->h($this->secretPlaceholder($setting['discord_webhook_url'] ?? null, 'Webhook URL')),
            $this->requiredWhenEmpty($setting['discord_webhook_url'] ?? null),
            CsrfService::input(),
            $this->h($appUrl),
            $this->h($examplePayload)
        );
    }

    private function summaryPeriodOptions(string $selectedType): string
    {
        $options = [
            'previous_month' => '지난달',
            'current_month' => '이번달 현재까지',
            'previous_7_days' => '최근 7일',
            'custom' => '직접 지정',
        ];
        $html = '';

        foreach ($options as $value => $label) {
            $id = 'summaryPeriodType' . str_replace('_', '', ucwords($value, '_'));
            $html .= sprintf(
                '<input class="btn-check" type="radio" name="summaryPeriodType" id="%s" value="%s"%s>
                <label class="btn btn-outline-primary" for="%s">%s</label>',
                $this->h($id),
                $this->h($value),
                $value === $selectedType ? ' checked' : '',
                $this->h($id),
                $this->h($label)
            );
        }

        return $html;
    }

    private function dayOptions(int $selectedDay): string
    {
        $html = '';

        for ($day = 1; $day <= 31; $day++) {
            $selected = $day === $selectedDay ? ' selected' : '';
            $html .= sprintf('<option value="%d"%s>%d일</option>', $day, $selected, $day);
        }

        return $html;
    }

    private function secretPlaceholder(mixed $value, string $label): string
    {
        if (is_string($value) && $value !== '') {
            return '저장됨: ' . $this->notificationSettingService->mask($value);
        }

        return $label . ' 입력';
    }

    private function requiredWhenEmpty(mixed $value): string
    {
        if (is_string($value) && trim($value) !== '') {
            return '';
        }

        return ' data-required-when-active="1"';
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, mixed> $summary
     */
    private function searchWorkEntriesPage(string $from, string $to, array $entries, array $summary, string $shareSummaryText, string $payrollPanel, string $filterField): string
    {
        $returnTo = '/work-entries/search?from=' . rawurlencode($from) . '&to=' . rawurlencode($to);

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">근무시간 조회</h1><p class="text-secondary mb-0">%s ~ %s</p></div>
                <div class="d-flex gap-2 flex-wrap">%s<a class="btn btn-outline-secondary" href="/work-entries">홈</a></div>
            </div>
            <section class="border rounded-2 bg-white p-3 mb-3">
                <form class="row g-3 align-items-end" method="get" action="/work-entries/search">
                    <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="from">시작일</label><input class="form-control" id="from" type="date" name="from" value="%s" required></div>
                    <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="to">종료일</label><input class="form-control" id="to" type="date" name="to" value="%s" required></div>
                    %s
                    <div class="col-12 col-sm-12 col-lg-2"><button class="btn btn-primary w-100" type="submit">조회</button></div>
                    <div class="col-12 col-lg-4"><div class="btn-group w-100" role="group" aria-label="빠른 기간 선택">%s</div></div>
                </form>
            </section>
            <div class="row g-3 mb-3">
                %s
            </div>
            %s
            %s
            <section class="border rounded-2 bg-white">
                %s
            </section>
            %s',
            $this->h($from),
            $this->h($to),
            $this->exportLinks($from, $to),
            $this->h($from),
            $this->h($to),
            $filterField,
            $this->periodPresetLinks($from, $to),
            $this->summaryCards($summary),
            $payrollPanel,
            $this->shareSummaryPanel($shareSummaryText),
            $this->entriesTable($entries, $returnTo),
            $this->shareSummaryScript()
        );
    }

    private function shareSummaryPanel(string $shareSummaryText): string
    {
        return sprintf(
            '<section class="border rounded-2 bg-white p-3 mb-3">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3 flex-wrap">
                    <div>
                        <h2 class="h5 mb-1">근무요약 복사</h2>
                        <p class="text-secondary mb-0">웹훅 설정 없이 공유할 수 있는 근무요약입니다.</p>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="small text-secondary" data-share-summary-status aria-live="polite"></span>
                        <button class="btn btn-primary" type="button" data-share-summary-copy>요약 복사</button>
                    </div>
                </div>
                <textarea class="form-control font-monospace small" rows="12" readonly data-share-summary-text>%s</textarea>
            </section>',
            $this->h($shareSummaryText)
        );
    }

    private function shareSummaryScript(): string
    {
        return '<script>
        (() => {
            const button = document.querySelector("[data-share-summary-copy]");
            const textarea = document.querySelector("[data-share-summary-text]");
            const status = document.querySelector("[data-share-summary-status]");
            if (!button || !textarea) return;

            const setStatus = (message) => {
                if (!status) return;
                status.textContent = message;
                if (message !== "") {
                    window.setTimeout(() => {
                        status.textContent = "";
                    }, 2200);
                }
            };

            button.addEventListener("click", async () => {
                const text = textarea.value;
                try {
                    if (navigator.clipboard && window.isSecureContext) {
                        await navigator.clipboard.writeText(text);
                    } else {
                        textarea.focus();
                        textarea.select();
                        document.execCommand("copy");
                    }
                    setStatus("복사되었습니다.");
                } catch (error) {
                    textarea.focus();
                    textarea.select();
                    setStatus("직접 복사해 주세요.");
                }
            });
        })();
        </script>';
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    private function entriesTable(array $entries, string $returnTo): string
    {
        return sprintf(
            '<div class="d-none d-md-block table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>근무일</th><th>시작</th><th>종료</th><th class="text-end">휴게</th><th class="text-end">실근무</th><th>메모</th><th class="text-end">버전</th><th class="text-end">작업</th></tr></thead>
                    <tbody>%s</tbody>
                </table>
            </div>
            <div class="d-md-none">%s</div>',
            $this->entryRows($entries, $returnTo),
            $this->entryCards($entries, $returnTo)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    private function entryRows(array $entries, string $returnTo): string
    {
        $rows = '';

        foreach ($entries as $entry) {
            $rows .= sprintf(
                '<tr>
                    <td>%s</td>
                    <td>%s</td>
                    <td>%s</td>
                    <td class="text-end">%s</td>
                    <td class="text-end">%s</td>
                    <td>%s</td>
                    <td class="text-end">%s</td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-secondary" href="/work-entries/%d/edit?returnTo=%s">수정</a>
                        <form class="d-inline" method="post" action="/work-entries/%d/delete" onsubmit="return confirm(\'삭제하시겠습니까?\')">%s<input type="hidden" name="returnTo" value="%s"><button class="btn btn-sm btn-outline-danger" type="submit">삭제</button></form>
                    </td>
                </tr>',
                $this->h((string)$entry['work_date']),
                $this->h(substr((string)$entry['start_at'], 11, 5)),
                $this->h(substr((string)$entry['end_at'], 11, 5)),
                $this->h((string)$entry['break_minutes']),
                $this->h($this->formatMinutes((int)$entry['work_minutes'])),
                $this->h((string)($entry['memo'] ?? '')),
                $this->h((string)$entry['version']),
                (int)$entry['id'],
                rawurlencode($returnTo),
                (int)$entry['id'],
                CsrfService::input(),
                $this->h($returnTo)
            );
        }

        if ($rows === '') {
            return '<tr><td class="text-center text-secondary py-4" colspan="8">조회된 근무 기록이 없습니다.</td></tr>';
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    private function entryCards(array $entries, string $returnTo): string
    {
        if ($entries === []) {
            return '<div class="text-center text-secondary py-4">조회된 근무 기록이 없습니다.</div>';
        }

        $cards = '<div class="list-group list-group-flush">';

        foreach ($entries as $entry) {
            $cards .= sprintf(
                '<div class="list-group-item p-3">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="fw-semibold">%s</div>
                            <div class="text-secondary small">%s ~ %s</div>
                        </div>
                        <div class="text-end">
                            <div class="fw-semibold">%s</div>
                            <div class="text-secondary small">휴게 %s분</div>
                        </div>
                    </div>
                    %s
                    <div class="d-flex justify-content-between align-items-center gap-2 mt-3">
                        <span class="text-secondary small">버전 %s</span>
                        <div class="d-flex gap-2">
                            <a class="btn btn-sm btn-outline-secondary" href="/work-entries/%d/edit?returnTo=%s">수정</a>
                            <form method="post" action="/work-entries/%d/delete" onsubmit="return confirm(\'삭제하시겠습니까?\')">%s<input type="hidden" name="returnTo" value="%s"><button class="btn btn-sm btn-outline-danger" type="submit">삭제</button></form>
                        </div>
                    </div>
                </div>',
                $this->h((string)$entry['work_date']),
                $this->h(substr((string)$entry['start_at'], 11, 5)),
                $this->h(substr((string)$entry['end_at'], 11, 5)),
                $this->h($this->formatMinutes((int)$entry['work_minutes'])),
                $this->h((string)$entry['break_minutes']),
                $this->entryMemoBlock($entry['memo'] ?? null),
                $this->h((string)$entry['version']),
                (int)$entry['id'],
                rawurlencode($returnTo),
                (int)$entry['id'],
                CsrfService::input(),
                $this->h($returnTo)
            );
        }

        return $cards . '</div>';
    }

    private function entryMemoBlock(mixed $memo): string
    {
        if (!is_string($memo) || trim($memo) === '') {
            return '';
        }

        return sprintf('<div class="text-secondary small text-break">%s</div>', $this->h($memo));
    }

    /**
     * @param array{start: string, end: string} $times
     */
    private function workEntryFormFields(string $workDate, array $times, string $breakRulesJson, string $workplaceField): string
    {
        return sprintf(
            '<div class="col-12">%s</div>
            <div class="col-12 col-md-3"><label class="form-label" for="workDate">근무일</label><input class="form-control" id="workDate" type="date" name="workDate" value="%s" required></div>
            <div class="col-12 col-md-3">%s</div>
            <div class="col-12 col-md-3">%s</div>
            <div class="col-12 col-md-3">%s</div>
            <div class="col-12"><label class="form-label" for="memo">메모</label><input class="form-control" id="memo" name="memo" maxlength="2000"></div>',
            $workplaceField,
            $this->h($workDate),
            $this->timeSelectGroup('시작', 'start', substr($times['start'], 0, 2), $this->normalizedFiveMinute(substr($times['start'], 3, 2))),
            $this->timeSelectGroup('종료', 'end', substr($times['end'], 0, 2), $this->normalizedFiveMinute(substr($times['end'], 3, 2))),
            $this->breakField(0, $breakRulesJson, true)
        );
    }

    /**
     * 휴게시간 입력칸. 자동 모드에서는 시작·종료 시간이 바뀔 때 법정 휴게시간으로 채운다.
     */
    private function breakField(int $value, string $breakRulesJson, bool $autoFill): string
    {
        return sprintf(
            '<label class="form-label" for="breakMinutes">휴게(분)</label>
            <input class="form-control" id="breakMinutes" type="number" name="breakMinutes" min="0" value="%d" required data-break-rules="%s" data-auto-fill="%s">
            <div class="form-text" id="breakHint">근무시간에 맞춰 법정 휴게시간을 채웁니다. 직접 고치면 그 값을 씁니다.</div>%s',
            $value,
            $this->h($breakRulesJson),
            $autoFill ? '1' : '0',
            $this->breakAutoScript()
        );
    }

    private function breakAutoScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    var field = document.getElementById('breakMinutes');
    if (!field) { return; }
    var rules = JSON.parse(field.dataset.breakRules || '[]');
    var ids = ['startHour', 'startMinute', 'endHour', 'endMinute'];
    function span() {
        var v = ids.map(function (id) { return parseInt(document.getElementById(id).value, 10); });
        return (v[2] * 60 + v[3]) - (v[0] * 60 + v[1]);
    }
    function suggested(minutes) {
        for (var i = 0; i < rules.length; i++) {
            if (minutes - rules[i]['break'] >= rules[i].threshold) { return rules[i]['break']; }
        }
        return 0;
    }
    var auto = field.dataset.autoFill === '1' || parseInt(field.value, 10) === suggested(span());
    function apply() { if (auto && span() > 0) { field.value = suggested(span()); } }
    ids.forEach(function (id) { document.getElementById(id).addEventListener('change', apply); });
    field.addEventListener('input', function () { auto = false; });
    apply();
})();
</script>
HTML;
    }

    private function timeSelectGroup(string $label, string $prefix, string $selectedHour, string $selectedMinute): string
    {
        return sprintf(
            '<div>
                <label class="form-label" for="%sHour">%s</label>
                <div class="d-flex gap-2">
                    <select class="form-select" id="%sHour" name="%sHour" aria-label="%s 시" required>%s</select>
                    <select class="form-select" id="%sMinute" name="%sMinute" aria-label="%s 분" required>%s</select>
                </div>
            </div>',
            $this->h($prefix),
            $this->h($label),
            $this->h($prefix),
            $this->h($prefix),
            $this->h($label),
            $this->hourOptions($selectedHour),
            $this->h($prefix),
            $this->h($prefix),
            $this->h($label),
            $this->minuteOptions($selectedMinute)
        );
    }

    private function hourOptions(string $selectedHour): string
    {
        $html = '';

        for ($hour = 0; $hour <= 23; $hour++) {
            $value = sprintf('%02d', $hour);
            $selected = $value === $selectedHour ? ' selected' : '';
            $html .= sprintf('<option value="%s"%s>%s시</option>', $value, $selected, $value);
        }

        return $html;
    }

    private function minuteOptions(string $selectedMinute): string
    {
        $html = '';

        for ($minute = 0; $minute <= 55; $minute += 5) {
            $value = sprintf('%02d', $minute);
            $selected = $value === $selectedMinute ? ' selected' : '';
            $html .= sprintf('<option value="%s"%s>%s분</option>', $value, $selected, $value);
        }

        return $html;
    }

    private function timeParts(string $dateTime): array
    {
        $time = substr($dateTime, 11, 5);

        return [
            substr($time, 0, 2),
            substr($time, 3, 2),
        ];
    }

    private function normalizedFiveMinute(string $minute): string
    {
        $value = (int)$minute;
        $value = (int)(floor($value / 5) * 5);

        return sprintf('%02d', $value);
    }

    private function timeFromPayload(array $payload, string $prefix, string $fallbackKey): string
    {
        $hour = $payload[$prefix . 'Hour'] ?? null;
        $minute = $payload[$prefix . 'Minute'] ?? null;

        if ($hour === null && $minute === null && isset($payload[$fallbackKey])) {
            return $this->stringInput($payload, $fallbackKey);
        }

        if (!is_string($hour) || !ctype_digit($hour) || (int)$hour < 0 || (int)$hour > 23) {
            throw new InvalidArgumentException(sprintf('%sHour 값이 올바르지 않습니다.', $prefix));
        }

        if (!is_string($minute) || !ctype_digit($minute) || (int)$minute < 0 || (int)$minute > 55 || (int)$minute % 5 !== 0) {
            throw new InvalidArgumentException(sprintf('%sMinute 값은 5분 단위여야 합니다.', $prefix));
        }

        return sprintf('%02d:%02d', (int)$hour, (int)$minute);
    }

    private function exportLinks(string $from, string $to): string
    {
        $query = 'from=' . rawurlencode($from) . '&amp;to=' . rawurlencode($to);

        return sprintf(
            '<a class="btn btn-outline-primary" href="/work-entries/export.csv?%1$s">CSV 내려받기</a><a class="btn btn-outline-primary" href="/work-entries/print?%1$s" target="_blank" rel="noopener">근무확인서 인쇄</a>',
            $query
        );
    }

    /**
     * 조회 화면의 빠른 기간 버튼. 현재 조회 기간과 같은 버튼은 강조한다.
     */
    private function periodPresetLinks(string $currentFrom, string $currentTo): string
    {
        $presets = [
            '이번 주' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))],
            '지난주' => [date('Y-m-d', strtotime('monday last week')), date('Y-m-d', strtotime('sunday last week'))],
            '이번 달' => [date('Y-m-01'), date('Y-m-t')],
            '지난달' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
        ];
        $html = '';

        foreach ($presets as $label => [$from, $to]) {
            $html .= sprintf(
                '<a class="btn btn-sm %s" href="/work-entries/search?from=%s&amp;to=%s">%s</a>',
                $from === $currentFrom && $to === $currentTo ? 'btn-secondary' : 'btn-outline-secondary',
                rawurlencode($from),
                rawurlencode($to),
                $this->h($label)
            );
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function editWorkEntryPage(array $entry, string $returnTo, string $breakRulesJson, string $workplaceField): string
    {
        $date = (string)$entry['work_date'];
        [$startHour, $startMinute] = $this->timeParts((string)$entry['start_at']);
        [$endHour, $endMinute] = $this->timeParts((string)$entry['end_at']);

        return sprintf(
            '<div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                <div><h1 class="h3 mb-1">근무 기록 수정</h1><p class="text-secondary mb-0">%s</p></div>
                <a class="btn btn-outline-secondary" href="%s">목록</a>
            </div>
            <form class="border rounded-2 bg-white p-3 row g-3" method="post" action="/work-entries/%d/edit">
                %s
                <input type="hidden" name="returnTo" value="%s">
                <div class="col-12">%s</div>
                <div class="col-12 col-md-3"><label class="form-label" for="workDate">근무일</label><input class="form-control" id="workDate" type="date" name="workDate" value="%s" required></div>
                <div class="col-12 col-md-3">%s</div>
                <div class="col-12 col-md-3">%s</div>
                <div class="col-12 col-md-3">%s</div>
                <div class="col-12"><label class="form-label" for="memo">메모</label><input class="form-control" id="memo" name="memo" value="%s" maxlength="2000"></div>
                <div class="col-12"><button class="btn btn-primary" type="submit">수정</button></div>
            </form>',
            $this->h($date),
            $this->h($returnTo),
            (int)$entry['id'],
            CsrfService::input(),
            $this->h($returnTo),
            $workplaceField,
            $this->h($date),
            $this->timeSelectGroup('시작', 'start', $startHour, $this->normalizedFiveMinute($startMinute)),
            $this->timeSelectGroup('종료', 'end', $endHour, $this->normalizedFiveMinute($endMinute)),
            $this->breakField((int)$entry['break_minutes'], $breakRulesJson, false),
            $this->h((string)($entry['memo'] ?? ''))
        );
    }

    /**
     * @param array<string, mixed> $summary
     */
    private function summaryCards(array $summary): string
    {
        $items = [
            ['근무일', (string)$summary['total_work_days'] . '일'],
            ['기록', (string)$summary['total_entries'] . '건'],
            ['전체', $this->formatMinutes((int)$summary['gross_minutes'])],
            ['휴게', $this->formatMinutes((int)$summary['break_minutes'])],
            ['실근무', $this->formatMinutes((int)$summary['work_minutes'])],
        ];
        $html = '';

        foreach ($items as [$label, $value]) {
            $html .= sprintf(
                '<div class="col-6 col-lg"><div class="border rounded-2 bg-white p-3 h-100"><div class="text-secondary small">%s</div><div class="fs-5 fw-semibold">%s</div></div></div>',
                $this->h($label),
                $this->h($value)
            );
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function formToWorkPayload(array $payload): array
    {
        $workDate = $this->stringInput($payload, 'workDate');

        return [
            'workDate' => $workDate,
            'startAt' => $workDate . ' ' . $this->timeFromPayload($payload, 'start', 'startTime'),
            'endAt' => $workDate . ' ' . $this->timeFromPayload($payload, 'end', 'endTime'),
            'breakMinutes' => (int)($payload['breakMinutes'] ?? 0),
            'memo' => isset($payload['memo']) ? (string)$payload['memo'] : null,
            'workplaceId' => $payload['workplaceId'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<int, array<string, mixed>>
     */
    private function importEntriesFromPayload(array $payload): array
    {
        $rows = $payload['entries'] ?? null;

        if (!is_array($rows)) {
            throw new InvalidArgumentException('저장할 근무 기록이 없습니다.');
        }

        $entries = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $entries[] = [
                'workDate' => $this->stringInput($row, 'workDate'),
                'startAt' => $this->stringInput($row, 'startAt'),
                'endAt' => $this->stringInput($row, 'endAt'),
                'breakMinutes' => isset($row['breakMinutes']) ? (int)$row['breakMinutes'] : 0,
                'memo' => isset($row['memo']) ? (string)$row['memo'] : null,
                'workplaceId' => $payload['workplaceId'] ?? null,
            ];
        }

        return $entries;
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array{0: string, 1: string}
     */
    private function entryRange(array $entries): array
    {
        $dates = array_map(fn (array $entry): string => (string)$entry['work_date'], $entries);
        sort($dates);

        return [$dates[0] ?? date('Y-m-01'), $dates[count($dates) - 1] ?? date('Y-m-d')];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function stringInput(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;

        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('%s 값이 필요합니다.', $key));
        }

        return trim($value);
    }

    /**
     * @param array<string, mixed> $query
     * @return array{0: string, 1: string}
     */
    private function monthRange(array $query): array
    {
        $today = date('Y-m-d');
        $from = isset($query['from']) && is_string($query['from']) && $query['from'] !== ''
            ? $query['from']
            : date('Y-m-01');
        $to = isset($query['to']) && is_string($query['to']) && $query['to'] !== ''
            ? $query['to']
            : date('Y-m-t', strtotime($today));

        return [$from, $to];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySummary(string $from, string $to): array
    {
        return [
            'from' => $from,
            'to' => $to,
            'total_entries' => 0,
            'total_work_days' => 0,
            'gross_minutes' => 0,
            'break_minutes' => 0,
            'work_minutes' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function emptyShareSummaryText(array $user, string $from, string $to): string
    {
        return implode("\n", [
            '[근무시간 요약]',
            '이름: ' . (string)$user['name'],
            '대상 기간: ' . $from . ' ~ ' . $to,
            '총 근무일: 0일',
            '총 기록: 0건',
            '총 근무시간: 0시간 00분',
            '총 휴게시간: 0시간 00분',
            '실제 근무시간: 0시간 00분',
            '',
            '[근무 기록]',
            '조회된 근무 기록이 없습니다.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireWebUser(): array
    {
        try {
            return $this->authMiddleware->requireUser();
        } catch (RuntimeException $e) {
            $loginPath = '/login';
            $currentPath = $this->currentPath();

            if ($this->isSafeAppReturnPath($currentPath)) {
                $loginPath .= '?returnTo=' . rawurlencode($currentPath);
            }

            $this->flash('danger', '로그인이 필요합니다.');
            $this->redirect($loginPath);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function requireAdminUser(): array
    {
        try {
            return $this->authMiddleware->requireRole('admin');
        } catch (RuntimeException $e) {
            if ($e->getMessage() === '접근 권한이 없습니다.') {
                $this->flash('danger', '관리자 권한이 필요합니다.');
                $this->redirect('/work-entries');
            }

            $this->flash('danger', '로그인이 필요합니다.');
            $this->redirect('/login');
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function returnPathFromPayload(array $payload, string $default): string
    {
        $returnTo = $payload['returnTo'] ?? null;

        if (!is_string($returnTo) || $returnTo === '' || !str_starts_with($returnTo, '/work-entries')) {
            return $default;
        }

        if (str_contains($returnTo, "\r") || str_contains($returnTo, "\n")) {
            return $default;
        }

        return $returnTo;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function appReturnPathFromPayload(array $payload, string $default): string
    {
        $returnTo = $payload['returnTo'] ?? null;

        if (!is_string($returnTo) || !$this->isSafeAppReturnPath($returnTo)) {
            return $default;
        }

        return $returnTo;
    }

    private function isSafeAppReturnPath(string $path): bool
    {
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return false;
        }

        if (str_contains($path, "\r") || str_contains($path, "\n")) {
            return false;
        }

        $allowed = [
            '/work-entries',
            '/notification-settings',
            '/payroll-settings',
            '/workplaces',
            '/support',
        ];

        foreach ($allowed as $prefix) {
            if (
                $path === $prefix ||
                str_starts_with($path, $prefix . '/') ||
                str_starts_with($path, $prefix . '?')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed>|null $setting
     * @return array<string, mixed>|null
     */
    private function settingForAudit(?array $setting): ?array
    {
        if ($setting === null) {
            return null;
        }

        $setting['telegram_bot_token'] = $this->notificationSettingService->mask(
            isset($setting['telegram_bot_token']) ? (string)$setting['telegram_bot_token'] : null
        );
        $setting['telegram_chat_id'] = $this->notificationSettingService->mask(
            isset($setting['telegram_chat_id']) ? (string)$setting['telegram_chat_id'] : null
        );
        $setting['discord_webhook_url'] = $this->notificationSettingService->mask(
            isset($setting['discord_webhook_url']) ? (string)$setting['discord_webhook_url'] : null
        );

        return $setting;
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function userAiAccessForAudit(array $user): array
    {
        return [
            'id' => (int)$user['id'],
            'email' => (string)$user['email'],
            'ai_enabled' => (int)($user['ai_enabled'] ?? 0),
            'ai_daily_limit' => (int)($user['ai_daily_limit'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $inquiry
     * @return array<string, mixed>
     */
    private function supportInquiryForAudit(array $inquiry): array
    {
        return [
            'id' => (int)$inquiry['id'],
            'user_id' => (int)$inquiry['user_id'],
            'status' => (string)$inquiry['status'],
            'has_reply' => isset($inquiry['admin_reply']) && trim((string)$inquiry['admin_reply']) !== '',
            'answered_by' => $inquiry['answered_by'] ?? null,
            'answered_at' => $inquiry['answered_at'] ?? null,
            'user_read_at' => $inquiry['user_read_at'] ?? null,
            'closed_by' => $inquiry['closed_by'] ?? null,
            'closed_at' => $inquiry['closed_at'] ?? null,
        ];
    }

    private function supportUnreadAnswerCount(): int
    {
        $userId = SessionService::userId();

        if ($userId === null) {
            return 0;
        }

        try {
            return $this->supportInquiryService->unreadAnswerCount(['id' => $userId]);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function supportStatusFromPayload(array $payload): string
    {
        $status = $payload['status'] ?? 'all';

        return is_string($status) ? $this->supportInquiryService->statusFilter($status) : 'all';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function adminSupportInquiriesPath(array $payload): string
    {
        $status = $this->supportStatusFromPayload($payload);

        return $status === 'all' ? '/admin/support-inquiries' : '/admin/support-inquiries?status=' . rawurlencode($status);
    }

    /**
     * @return array<string, string|null>
     */
    private function requestContext(): array
    {
        $requestId = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
        $requestId = is_string($requestId) ? trim($requestId) : '';

        if ($requestId === '') {
            $requestId = bin2hex(random_bytes(16));
        }

        return [
            'request_ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 512) : null,
            'request_id' => substr($requestId, 0, 120),
        ];
    }

    /**
     * @param array<string, string> $meta
     */
    private function render(string $title, string $body, array $meta = []): never
    {
        $hasSession = session_status() === PHP_SESSION_ACTIVE || $this->hasSessionCookie();
        $flash = null;

        if ($hasSession) {
            SessionService::start();
            $flash = $_SESSION['flash'] ?? null;
            unset($_SESSION['flash']);
        }

        $flashHtml = '';

        if (is_array($flash) && isset($flash['type'], $flash['message'])) {
            $flashHtml = sprintf(
                '<div class="alert alert-%s" role="alert">%s</div>',
                $this->h((string)$flash['type']),
                $this->h((string)$flash['message'])
            );
        }

        $fullTitle = ($meta['fullTitle'] ?? ($title . ' · 근무시간 관리'));
        $description = $meta['description'] ?? '근무시간 입력, 조회, 기간별 정리를 위한 웹앱입니다.';
        $keywords = $meta['keywords'] ?? '';
        $robots = $meta['robots'] ?? 'noindex,nofollow';
        $canonical = $this->absoluteUrl($meta['canonical'] ?? $this->currentPath());
        $ogImage = $this->absoluteUrl(self::OG_IMAGE['path']);
        $isLoggedIn = $hasSession && SessionService::userId() !== null;
        $supportUnreadCount = $isLoggedIn ? $this->supportUnreadAnswerCount() : 0;
        $supportBadge = $supportUnreadCount > 0
            ? sprintf(' <span class="badge text-bg-danger">%d</span>', $supportUnreadCount)
            : '';
        $navAction = $isLoggedIn
            ? '<a class="btn btn-sm btn-primary" href="/work-entries">🏠 홈</a>'
            : '<a class="btn btn-sm btn-primary" href="/login">로그인</a>';
        $internalLinks = $isLoggedIn
            ? '<a class="btn btn-sm btn-outline-secondary" href="/support">문의' . $supportBadge . '</a><a class="btn btn-sm btn-outline-secondary" href="/health">상태</a><a class="btn btn-sm btn-outline-secondary" href="/index.html">AI 파서</a>'
            : '';
        $publicLinks = '<a class="btn btn-sm btn-outline-secondary" href="/features">기능</a><a class="btn btn-sm btn-outline-secondary" href="/guide">가이드</a><a class="btn btn-sm btn-outline-secondary" href="/faq">FAQ</a><a class="btn btn-sm btn-outline-secondary" href="' . WeeklyHolidayPayView::PATH . '">주휴수당 계산기</a><a class="btn btn-sm btn-outline-secondary" href="' . MonthlyPayView::PATH . '">월급 계산기</a>';
        $mobileActionBar = $isLoggedIn && $this->showMobileActionBar($this->currentPath())
            ? $this->mobileActionBar()
            : '';
        $bodyClass = $mobileActionBar !== '' ? ' class="has-mobile-actions"' : '';

        http_response_code((int)($meta['status'] ?? 200));
        $this->securityHeaders();
        if (str_contains($robots, 'noindex')) {
            header('X-Robots-Tag: ' . $robots);
        }
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . $this->h($fullTitle) . '</title>';
        echo '<meta name="description" content="' . $this->h($description) . '">';
        if ($keywords !== '') {
            echo '<meta name="keywords" content="' . $this->h($keywords) . '">';
        }
        echo '<meta name="robots" content="' . $this->h($robots) . '">';
        echo '<link rel="canonical" href="' . $this->h($canonical) . '">';
        echo '<meta property="og:type" content="website">';
        echo '<meta property="og:locale" content="ko_KR">';
        echo '<meta property="og:site_name" content="머함">';
        echo '<meta property="og:title" content="' . $this->h($fullTitle) . '">';
        echo '<meta property="og:description" content="' . $this->h($description) . '">';
        echo '<meta property="og:url" content="' . $this->h($canonical) . '">';
        echo '<meta property="og:image" content="' . $this->h($ogImage) . '">';
        echo '<meta property="og:image:width" content="' . self::OG_IMAGE['width'] . '">';
        echo '<meta property="og:image:height" content="' . self::OG_IMAGE['height'] . '">';
        echo '<meta name="twitter:card" content="summary_large_image">';
        echo '<meta name="twitter:title" content="' . $this->h($fullTitle) . '">';
        echo '<meta name="twitter:description" content="' . $this->h($description) . '">';
        echo '<meta name="twitter:image" content="' . $this->h($ogImage) . '">';
        echo '<link rel="icon" type="image/png" sizes="192x192" href="/pwa-icons/icon-192.png">';
        echo '<link rel="apple-touch-icon" href="/pwa-icons/icon-192.png">';
        echo '<link rel="manifest" href="/manifest.json"><meta name="theme-color" content="#05285f">';
        echo '<meta name="application-name" content="머함"><meta name="apple-mobile-web-app-title" content="머함">';
        echo $this->structuredData($fullTitle, $description, $canonical);
        echo $meta['structuredData'] ?? '';
        echo $this->googleAnalyticsSnippet($title);
        echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
        echo '<style>html{min-height:100%}body{background:#f6f7f9;min-height:100vh;display:flex;flex-direction:column}main{flex:1 0 auto}.navbar{border-bottom:1px solid #dee2e6}.container-narrow{max-width:1120px}.table th,.table td{white-space:nowrap}.table td:nth-child(6){white-space:normal;min-width:160px}.display-5{letter-spacing:0}.lead{line-height:1.65}.site-footer{border-top:1px solid #dee2e6;background:#fff;flex-shrink:0}.mobile-action-bar{display:none}@media(max-width:767.98px){.has-mobile-actions{padding-bottom:50px}.mobile-action-bar{display:block;position:fixed;left:0;right:0;bottom:0;z-index:1030;background:#fff;border-top:1px solid #dee2e6;padding:4px 10px calc(2px + env(safe-area-inset-bottom));box-shadow:0 -6px 18px rgba(15,23,42,.08)}.mobile-action-bar .btn{display:flex;align-items:center;justify-content:center;height:40px;min-height:40px;padding-top:0;padding-bottom:0;line-height:1;font-size:.82rem}}@media(max-width:575.98px){.container-narrow{padding-left:14px;padding-right:14px}.table th,.table td{font-size:.875rem}}</style>';
        echo '</head><body' . $bodyClass . '><nav class="navbar bg-white"><div class="container container-narrow"><a class="navbar-brand fw-semibold" href="/">머함</a><div class="d-flex gap-2 flex-wrap">' . $publicLinks . $internalLinks . $navAction . '</div></div></nav>';
        echo '<main class="container container-narrow py-4">' . $flashHtml . $body . '</main>';
        echo $this->footerHtml();
        echo $mobileActionBar;
        echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>';
        echo '<script>if ("serviceWorker" in navigator) { window.addEventListener("load", function () { navigator.serviceWorker.register("/sw.js?v=3"); }); }</script>';
        echo '</body></html>';
        exit;
    }

    private function googleAnalyticsSnippet(string $title): string
    {
        if (Env::get('APP_ENV') !== 'production') {
            return '';
        }

        $measurementId = trim(Env::get('GA_MEASUREMENT_ID'));

        if ($measurementId === '' || preg_match('/^G-[A-Z0-9]+$/', $measurementId) !== 1) {
            return '';
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        if ($path === '/health') {
            return '';
        }

        $encodedId = rawurlencode($measurementId);
        $pagePathJson = json_encode($path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $pageTitleJson = json_encode($title . ' · 근무시간 관리', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($pagePathJson === false || $pageTitleJson === false) {
            return '';
        }

        return sprintf(
            '<script async src="https://www.googletagmanager.com/gtag/js?id=%s"></script>
            <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag("js", new Date());
            gtag("config", "%s", {"send_page_view": false});
            gtag("event", "page_view", {"page_path": %s, "page_title": %s});
            </script>',
            $encodedId,
            $this->h($measurementId),
            $pagePathJson,
            $pageTitleJson
        );
    }

    private function structuredData(string $title, string $description, string $url): string
    {
        $payload = [
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => '머함',
            'alternateName' => ['뭐함', '근무시간 관리'],
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'url' => $url,
            'description' => $description,
            'inLanguage' => 'ko-KR',
            'offers' => [
                '@type' => 'Offer',
                'price' => '0',
                'priceCurrency' => 'KRW',
            ],
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            return '';
        }

        return '<script type="application/ld+json">' . $json . '</script>';
    }

    private function footerHtml(): string
    {
        return '<footer class="site-footer py-4">
            <div class="container container-narrow d-flex justify-content-between align-items-center gap-3 flex-wrap">
                <div class="text-secondary small">머함 · 알바·파트타임 근무시간 관리</div>
                <nav class="d-flex gap-3 flex-wrap small" aria-label="하단 링크">
                    <a class="link-secondary text-decoration-none" href="/features">기능</a>
                    <a class="link-secondary text-decoration-none" href="/guide">가이드</a>
                    <a class="link-secondary text-decoration-none" href="/faq">FAQ</a>
                    <a class="link-secondary text-decoration-none" href="' . WeeklyHolidayPayView::PATH . '">주휴수당 계산기</a>
                    <a class="link-secondary text-decoration-none" href="' . MonthlyPayView::PATH . '">알바 월급 계산기</a>
                    <a class="link-secondary text-decoration-none" href="/support">문의하기</a>
                    <a class="link-secondary text-decoration-none" href="/privacy">개인정보처리방침</a>
                    <a class="link-secondary text-decoration-none" href="/terms">이용약관</a>
                </nav>
            </div>
        </footer>';
    }

    private function showMobileActionBar(string $path): bool
    {
        foreach (['/work-entries', '/notification-settings', '/payroll-settings', '/workplaces', '/support', '/admin'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    private function mobileActionBar(): string
    {
        $items = [
            ['/work-entries/create', '입력'],
            ['/work-entries/search', '조회'],
            ['/work-entries/calendar', '달력'],
            ['/work-entries/import', '일괄'],
            ['/notification-settings', '설정'],
        ];
        $html = '<nav class="mobile-action-bar" aria-label="빠른 작업"><div class="container container-narrow"><div class="row g-2">';

        foreach ($items as [$href, $label]) {
            $html .= sprintf(
                '<div class="col"><a class="btn btn-outline-primary w-100 px-1" href="%s">%s</a></div>',
                $this->h($href),
                $this->h($label)
            );
        }

        return $html . '</div></div></nav>';
    }

    private function flash(string $type, string $message): void
    {
        SessionService::start();
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function validateCsrf(array $payload): bool
    {
        $token = $payload[CsrfService::FIELD_NAME] ?? null;

        return is_string($token) && CsrfService::validate($token);
    }

    private function securityHeaders(): void
    {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://www.googletagmanager.com https://www.google-analytics.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self' https://www.google-analytics.com https://region1.google-analytics.com https://generativelanguage.googleapis.com https://api.openai.com https://api.anthropic.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

        if (Env::get('APP_ENV') === 'production') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path);
        exit;
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function hasSessionCookie(): bool
    {
        $sessionId = $_COOKIE['muham_session'] ?? null;

        return is_string($sessionId) && $sessionId !== '';
    }

    private function absoluteUrl(string $path): string
    {
        $baseUrl = rtrim(Env::get('APP_URL', 'http://localhost:8000'), '/');

        if ($path === '') {
            $path = '/';
        }

        if (preg_match('#^https?://#', $path) === 1) {
            return $path;
        }

        return $baseUrl . '/' . ltrim($path, '/');
    }

    private function currentPath(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    private function formatMinutes(int $minutes): string
    {
        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return sprintf('%.1fMB', $bytes / 1024 / 1024);
        }

        return sprintf('%.1fKB', max(1, $bytes) / 1024);
    }

    private function minutesBetween(string $startAt, string $endAt): int
    {
        return (int)((strtotime($endAt) - strtotime($startAt)) / 60);
    }
}
