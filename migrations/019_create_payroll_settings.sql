CREATE TABLE IF NOT EXISTS payroll_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    hourly_wage INT UNSIGNED NOT NULL,
    weekly_holiday_allowance_enabled TINYINT(1) NOT NULL DEFAULT 1,
    deduction_type ENUM('none', 'income_tax', 'social_insurance') NOT NULL DEFAULT 'none',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payroll_settings_user_id (user_id),
    CONSTRAINT fk_payroll_settings_user_id
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_adjustments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(60) NOT NULL,
    adjustment_type ENUM('allowance', 'deduction') NOT NULL,
    amount INT UNSIGNED NOT NULL,
    status ENUM('active', 'deleted') NOT NULL DEFAULT 'active',
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payroll_adjustments_user_status (user_id, status),
    CONSTRAINT fk_payroll_adjustments_user_id
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings (setting_key, setting_value, description)
VALUES
    ('payroll.minimum_hourly_wage', '10320', '최저시급(원), 2026년 기준'),
    ('payroll.income_tax_rate', '0.033', '사업소득 원천징수율(소득세 3% + 지방소득세 0.3%)'),
    ('payroll.national_pension_rate', '0.0475', '국민연금 근로자 부담률, 2026년 기준'),
    ('payroll.health_insurance_rate', '0.03595', '건강보험 근로자 부담률, 2026년 기준'),
    ('payroll.long_term_care_rate', '0.1314', '장기요양보험료율(건강보험료 대비), 2026년 기준'),
    ('payroll.employment_insurance_rate', '0.009', '고용보험 근로자 부담률, 2026년 기준'),
    ('payroll.weekly_holiday_min_minutes', '900', '주휴수당 발생 최소 주간 근무시간(분), 주 15시간'),
    ('payroll.weekly_holiday_full_minutes', '2400', '주휴수당 산정 상한 주간 근무시간(분), 주 40시간'),
    ('payroll.weekly_holiday_paid_minutes', '480', '주 40시간 근무 시 주휴 유급시간(분), 8시간')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
