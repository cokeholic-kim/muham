<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Dto\BreakTimePolicy;
use RuntimeException;

final class WorkPolicyRepository
{
    private const KEY_PREFIX = 'work.';

    public function breakTimePolicy(): BreakTimePolicy
    {
        $values = $this->fetchValues();

        return new BreakTimePolicy([
            ['threshold' => $this->required($values, 'break_short_threshold_minutes'), 'break' => $this->required($values, 'break_short_minutes')],
            ['threshold' => $this->required($values, 'break_long_threshold_minutes'), 'break' => $this->required($values, 'break_long_minutes')],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function fetchValues(): array
    {
        $rows = Database::fetchAll(
            'SELECT setting_key, setting_value FROM app_settings WHERE setting_key LIKE :prefix',
            ['prefix' => self::KEY_PREFIX . '%']
        );
        $values = [];

        foreach ($rows as $row) {
            $values[substr((string)$row['setting_key'], strlen(self::KEY_PREFIX))] = trim((string)$row['setting_value']);
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    private function required(array $values, string $key): int
    {
        $value = $values[$key] ?? '';

        if ($value === '' || !ctype_digit($value)) {
            throw new RuntimeException(sprintf('근무 기준값(%s%s)이 설정되지 않았습니다.', self::KEY_PREFIX, $key));
        }

        return (int)$value;
    }
}
