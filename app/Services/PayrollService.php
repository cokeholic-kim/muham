<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Dto\PayrollAdjustment;
use App\Dto\PayrollEstimate;
use App\Dto\PayrollPeriod;
use App\Dto\PayrollPolicy;
use App\Dto\PayrollSetting;
use App\Dto\PayrollWageRate;
use App\Dto\PayrollWageSchedule;
use App\Dto\Workplace;
use App\Repositories\PayrollAdjustmentRepository;
use App\Repositories\PayrollPolicyRepository;
use App\Repositories\PayrollSettingRepository;
use App\Repositories\PayrollWageRateRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class PayrollService
{
    private const MAX_HOURLY_WAGE = 1000000;
    private const MAX_ADJUSTMENT_AMOUNT = 10000000;
    private const MAX_ACTIVE_ADJUSTMENTS = 20;
    private const MAX_LABEL_LENGTH = 60;

    public function __construct(
        private readonly PayrollSettingRepository $settingRepository,
        private readonly PayrollAdjustmentRepository $adjustmentRepository,
        private readonly PayrollPolicyRepository $policyRepository,
        private readonly PayrollWageRateRepository $wageRateRepository,
        private readonly PayrollCalculator $calculator,
        private readonly WorkEntryService $workEntryService,
        private readonly WorkplaceService $workplaceService,
        private readonly HolidayService $holidayService,
        private readonly AuditLogService $auditLogService,
        /** @var array<string, string|null> */
        private readonly array $requestContext
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function findSetting(array $actor, Workplace $workplace): ?PayrollSetting
    {
        return $this->settingRepository->findByWorkplace((int)$actor['id'], $workplace->id);
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<int, PayrollAdjustment>
     */
    public function listAdjustments(array $actor, Workplace $workplace): array
    {
        return $this->adjustmentRepository->listActive((int)$actor['id'], $workplace->id);
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function wageSchedule(array $actor, Workplace $workplace): PayrollWageSchedule
    {
        return new PayrollWageSchedule($this->wageRateRepository->listActive((int)$actor['id'], $workplace->id));
    }

    /**
     * 근무지에 그 날짜 기준으로 적용되는 시급. 시급이 없으면 0을 돌려준다.
     *
     * @param array<string, mixed> $actor
     */
    public function hourlyWageOn(array $actor, mixed $workplaceId, string $date): int
    {
        $workplace = $this->workplaceService->pick($actor, $workplaceId);

        return $this->wageSchedule($actor, $workplace)->rateOn($date);
    }

    public function policy(): PayrollPolicy
    {
        return $this->policyRepository->load();
    }

    /**
     * 근무지마다 예상 급여를 계산한다. 시급을 설정하지 않은 근무지는 estimate 가 null 이다.
     *
     * @param array<string, mixed> $actor
     * @return array<int, array{workplace: Workplace, estimate: ?PayrollEstimate}>
     */
    public function estimates(array $actor, string $from, string $to): array
    {
        $workplaces = $this->workplaceService->list($actor);

        return array_map(
            fn (Workplace $workplace): array => ['workplace' => $workplace, 'estimate' => $this->estimate($actor, $workplace, $from, $to, $workplace->id === $workplaces[0]->id)],
            $workplaces
        );
    }

    /**
     * 시급 미설정 근무지는 null을 반환한다.
     * 주휴수당 판단을 위해 기간이 걸친 주 전체(월~일)의 근무 기록을 함께 넘긴다.
     *
     * @param array<string, mixed> $actor
     */
    public function estimate(array $actor, Workplace $workplace, string $from, string $to, bool $isDefault = false): ?PayrollEstimate
    {
        $setting = $this->findSetting($actor, $workplace);
        $schedule = $this->wageSchedule($actor, $workplace);

        if ($setting === null || $schedule->isEmpty()) {
            return null;
        }

        $period = new PayrollPeriod($from, $to);
        $entries = $this->workEntryService->list($actor, [
            'from' => $period->weekAlignedFrom(),
            'to' => $period->weekAlignedTo(),
            'workplaceId' => $workplace->id,
            'includeUnassigned' => $isDefault,
        ]);

        $holidays = $setting->fiveOrMoreEmployees ? $this->holidayService->namesBetween($period->weekAlignedFrom(), $period->weekAlignedTo()) : [];

        return $this->calculator->calculate($setting, $this->policy(), $schedule, $this->listAdjustments($actor, $workplace), $entries, $period, $holidays);
    }

    /**
     * 계산 옵션을 저장하고, 입력한 시급이 적용 시작일 기준 시급과 다르면 시급 이력을 추가한다.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $payload
     */
    public function saveSetting(array $actor, Workplace $workplace, array $payload): PayrollSetting
    {
        $setting = new PayrollSetting(
            null,
            (int)$actor['id'],
            $workplace->id,
            ($payload['weeklyHolidayAllowance'] ?? '') === '1',
            $this->deductionType($payload['deductionType'] ?? null),
            ($payload['fiveOrMoreEmployees'] ?? '') === '1'
        );
        $hourlyWage = $this->positiveInt($payload['hourlyWage'] ?? null, '시급', self::MAX_HOURLY_WAGE);

        return Database::transactionWithRetry(function (PDO $pdo) use ($setting, $hourlyWage, $payload): PayrollSetting {
            $saved = $this->saveSettingRow($pdo, $setting);
            $this->saveWageRateIfChanged($pdo, $setting, $hourlyWage, $payload['effectiveFrom'] ?? null);

            return $saved;
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function deleteWageRate(array $actor, int $id): void
    {
        $userId = (int)$actor['id'];

        Database::transactionWithRetry(function (PDO $pdo) use ($userId, $id): void {
            $before = $this->wageRateRepository->findActiveForUpdate($pdo, $id, $userId)
                ?? throw new RuntimeException('시급 이력을 찾을 수 없습니다.');

            if ($before->isBase()) {
                throw new InvalidArgumentException('처음 등록한 기본 시급은 삭제할 수 없습니다. 시급을 수정해 주세요.');
            }

            $this->wageRateRepository->softDelete($pdo, $id);
            $this->audit($pdo, $userId, 'delete_payroll_wage_rate', 'payroll_wage_rate', $id, $before->toArray(), null);
        });
    }

    private function saveSettingRow(PDO $pdo, PayrollSetting $setting): PayrollSetting
    {
        $before = $this->settingRepository->findByWorkplaceForUpdate($pdo, $setting->userId, $setting->workplaceId);
        $this->settingRepository->upsert($pdo, $setting);
        $after = $this->settingRepository->findByWorkplaceForUpdate($pdo, $setting->userId, $setting->workplaceId)
            ?? throw new RuntimeException('저장된 급여 설정을 찾을 수 없습니다.');
        $this->audit($pdo, $setting->userId, 'save_payroll_setting', 'payroll_setting', $after->id, $before?->toArray(), $after->toArray());

        return $after;
    }

    /**
     * 시급 이력이 없으면 기본 시급(처음부터 적용)으로, 있으면 입력한 적용 시작일부터의 시급으로 저장한다.
     */
    private function saveWageRateIfChanged(PDO $pdo, PayrollSetting $setting, int $hourlyWage, mixed $effectiveFromInput): void
    {
        $schedule = new PayrollWageSchedule($this->wageRateRepository->listActiveForUpdate($pdo, $setting->userId, $setting->workplaceId));
        $effectiveFrom = $schedule->isEmpty() ? PayrollWageRate::BASE_EFFECTIVE_FROM : $this->dateInput($effectiveFromInput, '시급 적용 시작일');

        if (!$schedule->isEmpty() && $schedule->rateOn($effectiveFrom) === $hourlyWage) {
            return;
        }

        $before = $this->wageRateRepository->findActiveByDate($pdo, $setting->workplaceId, $effectiveFrom);
        $this->wageRateRepository->upsert($pdo, new PayrollWageRate(null, $setting->userId, $setting->workplaceId, $hourlyWage, $effectiveFrom));
        $after = $this->wageRateRepository->findActiveByDate($pdo, $setting->workplaceId, $effectiveFrom)
            ?? throw new RuntimeException('저장된 시급 이력을 찾을 수 없습니다.');
        $this->audit($pdo, $setting->userId, 'save_payroll_wage_rate', 'payroll_wage_rate', $after->id, $before?->toArray(), $after->toArray());
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $payload
     */
    public function addAdjustment(array $actor, Workplace $workplace, array $payload): PayrollAdjustment
    {
        $adjustment = $this->buildAdjustment((int)$actor['id'], $workplace, $payload);

        return Database::transactionWithRetry(function (PDO $pdo) use ($adjustment): PayrollAdjustment {
            if ($this->adjustmentRepository->countActive($pdo, $adjustment->workplaceId) >= self::MAX_ACTIVE_ADJUSTMENTS) {
                throw new InvalidArgumentException(sprintf('수당·공제 항목은 근무지마다 최대 %d개까지 등록할 수 있습니다.', self::MAX_ACTIVE_ADJUSTMENTS));
            }

            $id = $this->adjustmentRepository->insert($pdo, $adjustment);
            $created = new PayrollAdjustment($id, $adjustment->userId, $adjustment->workplaceId, $adjustment->label, $adjustment->adjustmentType, $adjustment->amount);
            $this->audit($pdo, $adjustment->userId, 'create_payroll_adjustment', 'payroll_adjustment', $id, null, $created->toArray());

            return $created;
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function deleteAdjustment(array $actor, int $id): void
    {
        $userId = (int)$actor['id'];

        Database::transactionWithRetry(function (PDO $pdo) use ($userId, $id): void {
            $before = $this->adjustmentRepository->findActiveForUpdate($pdo, $id, $userId)
                ?? throw new RuntimeException('수당·공제 항목을 찾을 수 없습니다.');
            $this->adjustmentRepository->softDelete($pdo, $id);
            $this->audit($pdo, $userId, 'delete_payroll_adjustment', 'payroll_adjustment', $id, $before->toArray(), null);
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function buildAdjustment(int $userId, Workplace $workplace, array $payload): PayrollAdjustment
    {
        $type = $payload['adjustmentType'] ?? null;

        if (!is_string($type) || !in_array($type, PayrollAdjustment::TYPES, true)) {
            throw new InvalidArgumentException('항목 종류를 선택해야 합니다.');
        }

        return new PayrollAdjustment(
            null,
            $userId,
            $workplace->id,
            $this->label($payload['label'] ?? null),
            $type,
            $this->positiveInt($payload['amount'] ?? null, '금액', self::MAX_ADJUSTMENT_AMOUNT)
        );
    }

    private function label(mixed $value): string
    {
        $label = is_string($value) ? trim($value) : '';

        if ($label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
            throw new InvalidArgumentException(sprintf('항목 이름은 1~%d자로 입력해야 합니다.', self::MAX_LABEL_LENGTH));
        }

        return $label;
    }

    private function positiveInt(mixed $value, string $field, int $max): int
    {
        $text = is_string($value) ? str_replace(',', '', trim($value)) : (is_int($value) ? (string)$value : '');

        if ($text === '' || !ctype_digit($text) || (int)$text < 1 || (int)$text > $max) {
            throw new InvalidArgumentException(sprintf('%s은(는) 1 이상 %s 이하의 정수로 입력해야 합니다.', $field, number_format($max)));
        }

        return (int)$text;
    }

    private function dateInput(mixed $value, string $field): string
    {
        $text = is_string($value) ? trim($value) : '';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);

        if ($date === false || $date->format('Y-m-d') !== $text) {
            throw new InvalidArgumentException(sprintf('%s을(를) YYYY-MM-DD 형식으로 입력해야 합니다.', $field));
        }

        return $text;
    }

    private function deductionType(mixed $value): string
    {
        if (!is_string($value) || !in_array($value, PayrollSetting::DEDUCTION_TYPES, true)) {
            throw new InvalidArgumentException('공제 방식을 선택해야 합니다.');
        }

        return $value;
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function audit(PDO $pdo, int $userId, string $action, string $entityType, ?int $entityId, ?array $before, ?array $after): void
    {
        $this->auditLogService->recordInTransaction($pdo, $userId, $userId, $action, $entityType, $entityId, $before, $after, $this->requestContext);
    }
}
