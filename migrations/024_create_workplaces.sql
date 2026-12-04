-- 근무지 여러 곳 지원: 근무 기록·급여 설정·시급 이력·수당·출퇴근을 근무지 단위로 나눈다.
CREATE TABLE IF NOT EXISTS workplaces (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    status ENUM('active', 'deleted') NOT NULL DEFAULT 'active',
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_workplaces_user_status (user_id, status),
    CONSTRAINT fk_workplaces_user_id
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 기존 사용자마다 기본 근무지를 하나 만든다
INSERT INTO workplaces (user_id, name)
SELECT u.id, '기본 근무지' FROM users u
WHERE NOT EXISTS (SELECT 1 FROM workplaces w WHERE w.user_id = u.id);

-- 근무 기록
ALTER TABLE work_entries
    ADD COLUMN workplace_id BIGINT UNSIGNED NULL AFTER user_id,
    ADD KEY idx_work_entries_user_workplace_date (user_id, workplace_id, work_date),
    ADD CONSTRAINT fk_work_entries_workplace_id FOREIGN KEY (workplace_id) REFERENCES workplaces (id) ON DELETE SET NULL;

UPDATE work_entries e
JOIN (SELECT user_id, MIN(id) AS id FROM workplaces GROUP BY user_id) d ON d.user_id = e.user_id
SET e.workplace_id = d.id
WHERE e.workplace_id IS NULL;

-- 급여 설정: 사용자당 1건 → 근무지당 1건
ALTER TABLE payroll_settings
    ADD COLUMN workplace_id BIGINT UNSIGNED NULL AFTER user_id,
    ADD KEY idx_payroll_settings_user (user_id);

UPDATE payroll_settings s
JOIN (SELECT user_id, MIN(id) AS id FROM workplaces GROUP BY user_id) d ON d.user_id = s.user_id
SET s.workplace_id = d.id;

ALTER TABLE payroll_settings
    DROP INDEX uq_payroll_settings_user_id,
    MODIFY COLUMN workplace_id BIGINT UNSIGNED NOT NULL,
    ADD UNIQUE KEY uq_payroll_settings_workplace (workplace_id),
    ADD CONSTRAINT fk_payroll_settings_workplace_id FOREIGN KEY (workplace_id) REFERENCES workplaces (id) ON DELETE CASCADE;

-- 시급 이력
ALTER TABLE payroll_wage_rates
    ADD COLUMN workplace_id BIGINT UNSIGNED NULL AFTER user_id;

UPDATE payroll_wage_rates r
JOIN (SELECT user_id, MIN(id) AS id FROM workplaces GROUP BY user_id) d ON d.user_id = r.user_id
SET r.workplace_id = d.id;

ALTER TABLE payroll_wage_rates
    DROP INDEX uq_payroll_wage_rates_user_date,
    MODIFY COLUMN workplace_id BIGINT UNSIGNED NOT NULL,
    ADD UNIQUE KEY uq_payroll_wage_rates_workplace_date (workplace_id, effective_from),
    ADD CONSTRAINT fk_payroll_wage_rates_workplace_id FOREIGN KEY (workplace_id) REFERENCES workplaces (id) ON DELETE CASCADE;

-- 수당·공제 항목
ALTER TABLE payroll_adjustments
    ADD COLUMN workplace_id BIGINT UNSIGNED NULL AFTER user_id;

UPDATE payroll_adjustments a
JOIN (SELECT user_id, MIN(id) AS id FROM workplaces GROUP BY user_id) d ON d.user_id = a.user_id
SET a.workplace_id = d.id;

ALTER TABLE payroll_adjustments
    MODIFY COLUMN workplace_id BIGINT UNSIGNED NOT NULL,
    ADD KEY idx_payroll_adjustments_workplace_status (workplace_id, status),
    ADD CONSTRAINT fk_payroll_adjustments_workplace_id FOREIGN KEY (workplace_id) REFERENCES workplaces (id) ON DELETE CASCADE;

-- 출퇴근: 출근할 때 고른 근무지로 퇴근 기록을 저장한다
ALTER TABLE work_clocks
    ADD COLUMN workplace_id BIGINT UNSIGNED NULL AFTER user_id,
    ADD CONSTRAINT fk_work_clocks_workplace_id FOREIGN KEY (workplace_id) REFERENCES workplaces (id) ON DELETE SET NULL;

UPDATE work_clocks c
JOIN (SELECT user_id, MIN(id) AS id FROM workplaces GROUP BY user_id) d ON d.user_id = c.user_id
SET c.workplace_id = d.id
WHERE c.workplace_id IS NULL;
