<?php
declare(strict_types=1);

require_once __DIR__ . '/app/Config/Env.php';
require_once __DIR__ . '/app/Services/CsrfService.php';
require_once __DIR__ . '/app/Services/SessionService.php';
require_once __DIR__ . '/app/Database/Database.php';
require_once __DIR__ . '/app/Database/HealthCheck.php';
require_once __DIR__ . '/app/Services/AdminAiUserService.php';
require_once __DIR__ . '/app/Services/AiUsageService.php';
require_once __DIR__ . '/app/Services/AppSettingService.php';
require_once __DIR__ . '/app/Services/AuditLogService.php';
require_once __DIR__ . '/app/Services/AuthService.php';
require_once __DIR__ . '/app/Services/DiscordService.php';
require_once __DIR__ . '/app/Services/LoginAttemptService.php';
require_once __DIR__ . '/app/Services/NotificationSettingService.php';
require_once __DIR__ . '/app/Services/RememberMeService.php';
require_once __DIR__ . '/app/Services/SupportInquiryService.php';
require_once __DIR__ . '/app/Services/TelegramService.php';
require_once __DIR__ . '/app/Services/WebhookRequestLogService.php';
require_once __DIR__ . '/app/Services/WebhookService.php';
require_once __DIR__ . '/app/Services/WorkEntryService.php';
require_once __DIR__ . '/app/Dto/Workplace.php';
require_once __DIR__ . '/app/Repositories/WorkplaceRepository.php';
require_once __DIR__ . '/app/Services/WorkplaceService.php';
require_once __DIR__ . '/app/Views/WorkplaceView.php';
require_once __DIR__ . '/app/Dto/HolidaySettings.php';
require_once __DIR__ . '/app/Repositories/PublicHolidayRepository.php';
require_once __DIR__ . '/app/Services/HolidayApiClient.php';
require_once __DIR__ . '/app/Services/HolidayService.php';
require_once __DIR__ . '/app/Dto/FoodPrice.php';
require_once __DIR__ . '/app/Dto/FoodEquivalent.php';
require_once __DIR__ . '/app/Repositories/FoodPriceRepository.php';
require_once __DIR__ . '/app/Services/FoodPriceService.php';
require_once __DIR__ . '/app/Dto/WageBenchmark.php';
require_once __DIR__ . '/app/Dto/WageComparison.php';
require_once __DIR__ . '/app/Repositories/WageBenchmarkRepository.php';
require_once __DIR__ . '/app/Services/WageBenchmarkService.php';
require_once __DIR__ . '/app/Views/WageComparisonView.php';
require_once __DIR__ . '/app/Dto/MeterPreference.php';
require_once __DIR__ . '/app/Dto/ClockMeterData.php';
require_once __DIR__ . '/app/Repositories/MeterPreferenceRepository.php';
require_once __DIR__ . '/app/Services/MeterPreferenceService.php';
require_once __DIR__ . '/app/Views/ClockMeterAssets.php';
require_once __DIR__ . '/app/Views/MeterSettingsView.php';
require_once __DIR__ . '/app/Dto/WeeklyHolidayPayInput.php';
require_once __DIR__ . '/app/Dto/WeeklyHolidayPayResult.php';
require_once __DIR__ . '/app/Services/WeeklyHolidayPayCalculator.php';
require_once __DIR__ . '/app/Views/WeeklyHolidayPayView.php';
require_once __DIR__ . '/app/Dto/MonthlyPayInput.php';
require_once __DIR__ . '/app/Dto/MonthlyPayResult.php';
require_once __DIR__ . '/app/Services/MonthlyPayCalculator.php';
require_once __DIR__ . '/app/Views/MonthlyPayView.php';
require_once __DIR__ . '/app/Services/WorkEntryImportService.php';
require_once __DIR__ . '/app/Dto/InsuranceRates.php';
require_once __DIR__ . '/app/Dto/PayrollPolicy.php';
require_once __DIR__ . '/app/Dto/PayrollSetting.php';
require_once __DIR__ . '/app/Dto/PayrollAdjustment.php';
require_once __DIR__ . '/app/Dto/PayrollLineItem.php';
require_once __DIR__ . '/app/Dto/PayrollEstimate.php';
require_once __DIR__ . '/app/Dto/PayrollPeriod.php';
require_once __DIR__ . '/app/Dto/PayrollWageRate.php';
require_once __DIR__ . '/app/Dto/PayrollWageSchedule.php';
require_once __DIR__ . '/app/Repositories/PayrollPolicyRepository.php';
require_once __DIR__ . '/app/Repositories/PayrollSettingRepository.php';
require_once __DIR__ . '/app/Repositories/PayrollAdjustmentRepository.php';
require_once __DIR__ . '/app/Repositories/PayrollWageRateRepository.php';
require_once __DIR__ . '/app/Repositories/WorkPolicyRepository.php';
require_once __DIR__ . '/app/Dto/BreakTimePolicy.php';
require_once __DIR__ . '/app/Services/PremiumPayCalculator.php';
require_once __DIR__ . '/app/Services/PayrollCalculator.php';
require_once __DIR__ . '/app/Services/PayrollService.php';
require_once __DIR__ . '/app/Views/PayrollView.php';
require_once __DIR__ . '/app/Dto/WorkClock.php';
require_once __DIR__ . '/app/Dto/ClockReceipt.php';
require_once __DIR__ . '/app/Repositories/WorkClockRepository.php';
require_once __DIR__ . '/app/Services/WorkClockService.php';
require_once __DIR__ . '/app/Views/WorkClockView.php';
require_once __DIR__ . '/app/Views/WorkCalendarView.php';
require_once __DIR__ . '/app/Views/WorkEntryExportView.php';
require_once __DIR__ . '/app/Views/AppLayoutView.php';
require_once __DIR__ . '/app/Views/MoreMenuView.php';
require_once __DIR__ . '/app/Views/WorkEntryListView.php';
require_once __DIR__ . '/app/Views/PublicPageView.php';
require_once __DIR__ . '/app/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/app/Controllers/AuthController.php';
require_once __DIR__ . '/app/Controllers/WebhookController.php';
require_once __DIR__ . '/app/Controllers/WebController.php';

use App\Controllers\AuthController;
use App\Controllers\WebController;
use App\Controllers\WebhookController;
use App\Config\Env;
use App\Database\HealthCheck;
use App\Middleware\AuthMiddleware;
use App\Services\AdminAiUserService;
use App\Services\AppSettingService;
use App\Services\AuditLogService;
use App\Services\AiUsageService;
use App\Services\AuthService;
use App\Services\DiscordService;
use App\Services\LoginAttemptService;
use App\Repositories\PayrollAdjustmentRepository;
use App\Repositories\PayrollPolicyRepository;
use App\Repositories\PayrollSettingRepository;
use App\Repositories\PayrollWageRateRepository;
use App\Repositories\WorkPolicyRepository;
use App\Repositories\WorkplaceRepository;
use App\Repositories\PublicHolidayRepository;
use App\Services\HolidayApiClient;
use App\Services\HolidayService;
use App\Repositories\FoodPriceRepository;
use App\Services\FoodPriceService;
use App\Repositories\WageBenchmarkRepository;
use App\Services\WageBenchmarkService;
use App\Views\WageComparisonView;
use App\Repositories\MeterPreferenceRepository;
use App\Services\MeterPreferenceService;
use App\Views\ClockMeterAssets;
use App\Views\MeterSettingsView;
use App\Views\WeeklyHolidayPayView;
use App\Views\MonthlyPayView;
use App\Services\MonthlyPayCalculator;
use App\Services\WeeklyHolidayPayCalculator;
use App\Repositories\WorkClockRepository;
use App\Services\NotificationSettingService;
use App\Services\PayrollCalculator;
use App\Services\PremiumPayCalculator;
use App\Services\PayrollService;
use App\Services\WorkClockService;
use App\Services\WorkplaceService;
use App\Services\RememberMeService;
use App\Services\SessionService;
use App\Services\SupportInquiryService;
use App\Services\TelegramService;
use App\Services\WebhookRequestLogService;
use App\Services\WebhookService;
use App\Services\WorkEntryService;
use App\Services\WorkEntryImportService;
use App\Views\PayrollView;
use App\Views\WorkClockView;
use App\Views\WorkplaceView;
use App\Views\WorkCalendarView;
use App\Views\WorkEntryExportView;
use App\Views\AppLayoutView;
use App\Views\MoreMenuView;
use App\Views\WorkEntryListView;
use App\Views\PublicPageView;

Env::load(__DIR__ . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'Asia/Seoul'));

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$routeMethod = $method === 'HEAD' ? 'GET' : $method;

function jsonResponse(array $body, int $status = 200): never
{
    http_response_code($status);
    securityHeaders();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function securityHeaders(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://www.googletagmanager.com https://www.google-analytics.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self' https://www.google-analytics.com https://region1.google-analytics.com https://generativelanguage.googleapis.com https://api.openai.com https://api.anthropic.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

    if (Env::get('APP_ENV') === 'production') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * @return array<string, mixed>
 */
function readJsonPayloadFromRaw(string $rawBody): array
{
    if (trim($rawBody) === '') {
        return [];
    }

    $payload = json_decode($rawBody, true);

    if (!is_array($payload)) {
        throw new \InvalidArgumentException('유효한 JSON 요청 본문이 필요합니다.');
    }

    return $payload;
}

function authRuntimeStatus(\RuntimeException $e): int
{
    $message = $e->getMessage();

    if ($message === '이미 가입된 이메일입니다.') {
        return 409;
    }

    if ($message === '같은 시간대의 근무 기록이 이미 있습니다.') {
        return 409;
    }

    if ($message === '이미 처리된 requestId입니다.') {
        return 409;
    }

    if (
        $message === '로그인 실패 횟수가 많아 10분 후 다시 시도해야 합니다.' ||
        $message === '현재 IP에서 로그인 실패가 많아 10분 후 다시 시도해야 합니다.'
    ) {
        return 429;
    }

    if (
        $message === '이메일 또는 비밀번호가 올바르지 않습니다.' ||
        $message === '로그인이 필요합니다.' ||
        $message === '세션 사용자를 찾을 수 없습니다.'
    ) {
        return 401;
    }

    if ($message === '접근 권한이 없습니다.') {
        return 403;
    }

    if (
        $message === '근무 기록을 찾을 수 없습니다.' ||
        $message === '수정된 근무 기록을 찾을 수 없습니다.' ||
        $message === '삭제된 근무 기록을 찾을 수 없습니다.' ||
        $message === '대상 사용자를 찾을 수 없습니다.'
    ) {
        return 404;
    }

    return 400;
}

/**
 * @return array<string, string|null>
 */
function requestContext(): array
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
 * 화면과 웹훅 API가 같은 급여 계산 구성을 쓰도록 한곳에서 조립한다.
 *
 * @param array<string, string|null> $requestContext
 */
function buildPayrollService(AuditLogService $auditLogService, WorkEntryService $workEntryService, WorkplaceService $workplaceService, array $requestContext): PayrollService
{
    return new PayrollService(
        new PayrollSettingRepository(),
        new PayrollAdjustmentRepository(),
        new PayrollPolicyRepository(),
        new PayrollWageRateRepository(),
        new PayrollCalculator(new PremiumPayCalculator()),
        $workEntryService,
        $workplaceService,
        buildHolidayService(),
        $auditLogService,
        $requestContext
    );
}

function buildHolidayService(): HolidayService
{
    return new HolidayService(new PublicHolidayRepository(), new HolidayApiClient());
}

if (str_starts_with($path, '/api/')) {
    $auditLogService = new AuditLogService();
    $requestContext = requestContext();
    $apiWorkplaceService = new WorkplaceService(new WorkplaceRepository(), $auditLogService, $requestContext);
    $apiWorkEntryService = new WorkEntryService($auditLogService, new WorkPolicyRepository(), $apiWorkplaceService, $requestContext);
    $webhookController = new WebhookController(
        new WebhookService(
            $auditLogService,
            new TelegramService(),
            new DiscordService(),
            new NotificationSettingService(),
            $requestContext,
            buildPayrollService($auditLogService, $apiWorkEntryService, $apiWorkplaceService, $requestContext)
        )
    );
    $webhookRequestLogService = new WebhookRequestLogService();

    try {
        if ($routeMethod === 'POST' && $path === '/api/webhooks/work-summary') {
            $rawBody = file_get_contents('php://input');
            $rawBody = is_string($rawBody) ? $rawBody : '';

            try {
                $payload = readJsonPayloadFromRaw($rawBody);
                $webhookRequestLogService->record(
                    $path,
                    $method,
                    (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                    $rawBody,
                    $payload,
                    trim($rawBody) === '' ? 'empty' : 'parsed',
                    null,
                    false
                );
            } catch (\InvalidArgumentException $e) {
                $webhookRequestLogService->record(
                    $path,
                    $method,
                    (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                    $rawBody,
                    null,
                    'invalid_json',
                    $e->getMessage(),
                    false
                );
                throw $e;
            }

            $result = $webhookController->workSummary($payload);
            jsonResponse($result['body'], $result['status']);
        }

        jsonResponse(['message' => 'Not Found'], 404);
    } catch (\InvalidArgumentException $e) {
        jsonResponse(['message' => $e->getMessage()], 422);
    } catch (\RuntimeException $e) {
        jsonResponse(['message' => $e->getMessage()], authRuntimeStatus($e));
    } catch (\Throwable $e) {
        $body = ['message' => '서버 오류가 발생했습니다.'];

        if (Env::get('APP_DEBUG') === 'true' && Env::get('APP_ENV') !== 'production') {
            $body['debug'] = $e->getMessage();
        }

        jsonResponse($body, 500);
    }
}

if ($path === '/health.json') {
    $checks = HealthCheck::run();

    if (SessionService::userId() === null) {
        jsonResponse(['status' => $checks['status']]);
    }

    jsonResponse($checks);
}

if ($path === '/favicon.ico') {
    $faviconPath = __DIR__ . '/pwa-icons/icon-192.png';

    if (!is_file($faviconPath) || !is_readable($faviconPath)) {
        http_response_code(204);
        exit;
    }

    http_response_code(200);
    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=604800');
    readfile($faviconPath);
    exit;
}

$authService = new AuthService();
$auditLogService = new AuditLogService();
$loginAttemptService = new LoginAttemptService();
$rememberMeService = new RememberMeService();
$authMiddleware = new AuthMiddleware($authService);
$requestContext = requestContext();
$aiUsageService = new AiUsageService();
$appSettingService = new AppSettingService();
$notificationSettingService = new NotificationSettingService();
$workplaceService = new WorkplaceService(new WorkplaceRepository(), $auditLogService, $requestContext);
$workEntryService = new WorkEntryService($auditLogService, new WorkPolicyRepository(), $workplaceService, $requestContext);
$payrollService = buildPayrollService($auditLogService, $workEntryService, $workplaceService, $requestContext);
$webhookService = new WebhookService(
    $auditLogService,
    new TelegramService(),
    new DiscordService(),
    $notificationSettingService,
    $requestContext,
    $payrollService
);
$weeklyHolidayPayCalculator = new WeeklyHolidayPayCalculator(new PayrollPolicyRepository());
$webController = new WebController(
    new AuthController($authService, $authMiddleware, $auditLogService, $loginAttemptService, $rememberMeService, $requestContext),
    $authMiddleware,
    $workEntryService,
    new WorkEntryImportService($aiUsageService),
    new AdminAiUserService(),
    $appSettingService,
    $notificationSettingService,
    new SupportInquiryService(new DiscordService(), $appSettingService),
    $auditLogService,
    $webhookService,
    $payrollService,
    new PayrollView(),
    new WorkClockService(new WorkClockRepository(), $workEntryService, $workplaceService, $auditLogService, $requestContext),
    new WorkClockView(new ClockMeterAssets()),
    new WorkCalendarView(),
    new WorkEntryExportView(),
    $workplaceService,
    new WorkplaceView(),
    buildHolidayService(),
    new FoodPriceService(new FoodPriceRepository()),
    new WageBenchmarkService(new WageBenchmarkRepository()),
    new WageComparisonView(),
    new MeterPreferenceService(new MeterPreferenceRepository(), $auditLogService, $requestContext),
    new MeterSettingsView(),
    $weeklyHolidayPayCalculator,
    new WeeklyHolidayPayView(),
    new MonthlyPayCalculator($weeklyHolidayPayCalculator),
    new MonthlyPayView(),
    new AppLayoutView(),
    new MoreMenuView(),
    new WorkEntryListView(),
    new PublicPageView()
);

$rememberMeService->attemptAutoLogin($authService, $auditLogService, $requestContext);

if ($path === '/' && $routeMethod === 'GET') {
    $webController->home();
}

if ($path === '/features' && $routeMethod === 'GET') {
    $webController->features();
}

if ($path === '/guide' && $routeMethod === 'GET') {
    $webController->guide();
}

if ($path === '/faq' && $routeMethod === 'GET') {
    $webController->faq();
}

if ($path === WeeklyHolidayPayView::PATH && $routeMethod === 'GET') {
    $webController->weeklyHolidayPayCalculator($_GET);
}

if ($path === MonthlyPayView::PATH && $routeMethod === 'GET') {
    $webController->monthlyPayCalculator($_GET);
}

if ($path === '/privacy' && $routeMethod === 'GET') {
    $webController->privacy();
}

if ($path === '/terms' && $routeMethod === 'GET') {
    $webController->terms();
}

if ($path === '/support' && $routeMethod === 'GET') {
    $webController->supportForm();
}

if ($path === '/support' && $method === 'POST') {
    $webController->submitSupportInquiry($_POST, $_FILES);
}

if (preg_match('#^/support/([1-9][0-9]*)/messages$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->addSupportInquiryMessage((int)$matches[1], $_POST);
}

if ($path === '/robots.txt' && $routeMethod === 'GET') {
    $webController->robotsTxt();
}

if ($path === '/sitemap.xml' && $routeMethod === 'GET') {
    $webController->sitemapXml();
}

if ($path === '/health' && $routeMethod === 'GET') {
    $webController->health();
}

if ($path === '/index.html' && $routeMethod === 'GET') {
    $webController->aiParserPrototype();
}

if ($path === '/login' && $routeMethod === 'GET') {
    $webController->loginForm($_GET);
}

if ($path === '/login' && $method === 'POST') {
    $webController->login($_POST);
}

if ($path === '/signup' && $routeMethod === 'GET') {
    $webController->signupForm($_GET);
}

if ($path === '/signup' && $method === 'POST') {
    $webController->signup($_POST);
}

if ($path === '/logout' && $method === 'POST') {
    $webController->logout();
}

if ($path === '/admin/ai-users' && $routeMethod === 'GET') {
    $webController->adminAiUsers();
}

if (preg_match('#^/admin/ai-users/([1-9][0-9]*)$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->updateAdminAiUser((int)$matches[1], $_POST);
}

if (preg_match('#^/admin/ai-users/([1-9][0-9]*)/revoke-access$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->revokeAdminUserAccess((int)$matches[1], $_POST);
}

if ($path === '/admin/support-inquiries' && $routeMethod === 'GET') {
    $webController->adminSupportInquiries($_GET);
}

if ($path === '/admin/support-inquiries/settings' && $method === 'POST') {
    $webController->updateSupportInquirySettings($_POST);
}

if (preg_match('#^/admin/support-inquiries/([1-9][0-9]*)/answer$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->answerSupportInquiry((int)$matches[1], $_POST);
}

if (preg_match('#^/admin/support-inquiries/([1-9][0-9]*)/close$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->closeSupportInquiry((int)$matches[1], $_POST);
}

if ($path === '/notification-settings' && $routeMethod === 'GET') {
    $webController->notificationSettingsForm();
}

if ($path === '/notification-settings' && $method === 'POST') {
    $webController->saveNotificationSettings($_POST);
}

if ($path === '/notification-settings/send' && $method === 'POST') {
    $webController->sendNotificationNow($_POST);
}

if ($path === '/workplaces' && $routeMethod === 'GET') {
    $webController->workplacesPage();
}

if ($path === '/workplaces' && $method === 'POST') {
    $webController->createWorkplace($_POST);
}

if (preg_match('#^/workplaces/([1-9][0-9]*)/rename$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->renameWorkplace((int)$matches[1], $_POST);
}

if (preg_match('#^/workplaces/([1-9][0-9]*)/delete$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->deleteWorkplace((int)$matches[1], $_POST);
}

if ($path === '/payroll-settings' && $routeMethod === 'GET') {
    $webController->payrollSettingsForm($_GET);
}

if ($path === '/payroll-settings' && $method === 'POST') {
    $webController->savePayrollSettings($_POST);
}

if ($path === '/payroll-settings/adjustments' && $method === 'POST') {
    $webController->addPayrollAdjustment($_POST);
}

if (preg_match('#^/payroll-settings/wage-rates/([1-9][0-9]*)/delete$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->deletePayrollWageRate((int)$matches[1], $_POST);
}

if (preg_match('#^/payroll-settings/adjustments/([1-9][0-9]*)/delete$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->deletePayrollAdjustment((int)$matches[1], $_POST);
}

if ($path === '/work-clock/in' && $method === 'POST') {
    $webController->clockIn($_POST);
}

if ($path === '/work-clock/out' && $method === 'POST') {
    $webController->clockOut($_POST);
}

if ($path === '/meter-settings' && $routeMethod === 'GET') {
    $webController->meterSettingsForm();
}

if ($path === '/meter-settings' && $method === 'POST') {
    $webController->saveMeterSettings($_POST);
}

if ($path === '/work-clock/cancel' && $method === 'POST') {
    $webController->cancelClockIn($_POST);
}

if ($path === MoreMenuView::PATH && $routeMethod === 'GET') {
    $webController->moreMenu();
}

if ($path === '/work-entries' && $routeMethod === 'GET') {
    $webController->workEntries($_GET);
}

if ($path === '/work-entries/create' && $routeMethod === 'GET') {
    $webController->createWorkEntryForm($_GET);
}

if ($path === '/work-entries/import' && $routeMethod === 'GET') {
    $webController->importWorkEntriesForm();
}

if ($path === '/work-entries/import/preview' && $method === 'POST') {
    $webController->previewWorkEntryImport($_POST);
}

if ($path === '/work-entries/import' && $method === 'POST') {
    $webController->saveWorkEntryImport($_POST);
}

if ($path === '/work-entries/export.csv' && $routeMethod === 'GET') {
    $webController->exportWorkEntriesCsv($_GET);
}

if ($path === '/work-entries/print' && $routeMethod === 'GET') {
    $webController->printWorkEntries($_GET);
}

if ($path === '/work-entries/calendar' && $routeMethod === 'GET') {
    $webController->workEntryCalendar($_GET);
}

if ($path === '/work-entries/search' && $routeMethod === 'GET') {
    $webController->searchWorkEntries($_GET);
}

if ($path === '/work-entries' && $method === 'POST') {
    $webController->createWorkEntry($_POST);
}

if (preg_match('#^/work-entries/([1-9][0-9]*)/edit$#', $path, $matches) === 1) {
    if ($routeMethod === 'GET') {
        $webController->editWorkEntryForm((int)$matches[1], $_GET);
    }

    if ($method === 'POST') {
        $webController->updateWorkEntry((int)$matches[1], $_POST);
    }
}

if (preg_match('#^/work-entries/([1-9][0-9]*)/delete$#', $path, $matches) === 1 && $method === 'POST') {
    $webController->deleteWorkEntry((int)$matches[1]);
}

if ($routeMethod === 'GET') {
    $webController->notFound();
}

http_response_code(404);
securityHeaders();
header('Content-Type: text/plain; charset=utf-8');
echo 'Not Found';
exit;

if ($path !== '/' && $path !== '/health') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
    exit;
}

$checks = HealthCheck::run();
$dbStatus = $checks['status'];
$dbMessage = $checks['message'];

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>근무시간 관리 시스템</title>
    <style>
        :root {
            --bg: #f7f8fb;
            --surface: #ffffff;
            --border: #d9dee8;
            --text: #1d2433;
            --muted: #5d687c;
            --ok: #0f7b3f;
            --fail: #b42318;
            --link: #185abc;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: var(--bg);
            color: var(--text);
        }
        main {
            width: min(920px, calc(100% - 32px));
            margin: 48px auto;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 28px;
            letter-spacing: 0;
        }
        p {
            margin: 0 0 24px;
            color: var(--muted);
            line-height: 1.6;
        }
        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            overflow: hidden;
        }
        .status {
            display: flex;
            gap: 12px;
            align-items: center;
            padding: 18px 20px;
            border-bottom: 1px solid var(--border);
        }
        .dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: <?= $dbStatus === 'ok' ? 'var(--ok)' : 'var(--fail)' ?>;
            flex: 0 0 auto;
        }
        .status strong {
            display: block;
            margin-bottom: 4px;
        }
        .status span {
            color: var(--muted);
            font-size: 14px;
            word-break: break-word;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 12px 20px;
            border-bottom: 1px solid var(--border);
            text-align: left;
            vertical-align: top;
            font-size: 14px;
        }
        th {
            width: 220px;
            color: var(--muted);
            font-weight: 600;
            background: #fbfcfe;
        }
        tr:last-child th,
        tr:last-child td {
            border-bottom: 0;
        }
        a {
            color: var(--link);
            text-decoration: none;
            font-weight: 600;
        }
        a:hover { text-decoration: underline; }
        .actions {
            margin-top: 16px;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }
    </style>
</head>
<body>
<main>
    <h1>근무시간 관리 시스템</h1>
    <p>PHP 8.4, MySQL 8.0, PDO, .env 기반 로컬 실행 환경 점검 화면입니다.</p>

    <section class="panel" aria-label="환경 점검">
        <div class="status">
            <span class="dot" aria-hidden="true"></span>
            <div>
                <strong>Database: <?= h(strtoupper($dbStatus)) ?></strong>
                <span><?= h($dbMessage) ?></span>
            </div>
        </div>
        <table>
            <tbody>
            <?php foreach ($checks as $label => $value): ?>
                <tr>
                    <th><?= h(ucwords(str_replace('_', ' ', $label))) ?></th>
                    <td><?= h($value) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <div class="actions">
        <a href="/health.json">JSON health check</a>
        <a href="/index.html">기존 AI 근무시간 파서 열기</a>
    </div>
</main>
</body>
</html>
