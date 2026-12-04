-- 시급 변경 이력: 근무일마다 그 날짜에 적용되던 시급으로 계산하기 위한 테이블
CREATE TABLE IF NOT EXISTS payroll_wage_rates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    hourly_wage INT UNSIGNED NOT NULL,
    effective_from DATE NOT NULL,
    status ENUM('active', 'deleted') NOT NULL DEFAULT 'active',
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payroll_wage_rates_user_date (user_id, effective_from),
    KEY idx_payroll_wage_rates_user_status (user_id, status),
    CONSTRAINT fk_payroll_wage_rates_user_id
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 기존 시급은 "처음부터" 적용되는 기본 시급(1970-01-01)으로 옮긴다
INSERT INTO payroll_wage_rates (user_id, hourly_wage, effective_from)
SELECT user_id, hourly_wage, '1970-01-01' FROM payroll_settings
ON DUPLICATE KEY UPDATE hourly_wage = VALUES(hourly_wage);

ALTER TABLE payroll_settings DROP COLUMN hourly_wage;
