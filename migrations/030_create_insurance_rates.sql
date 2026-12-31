-- 연도별 4대보험 근로자 부담률. 근무한 해의 값을 쓰므로 새 요율을 넣어도 지난해 근무 계산은 바뀌지 않는다.
-- long_term_care_rate 는 건강보험료 대비 비율(장기요양보험료율 ÷ 건강보험료율, 소수점 다섯째 자리에서 반올림)이다.
CREATE TABLE IF NOT EXISTS insurance_rates (
    rate_year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    national_pension_rate DECIMAL(7,6) NOT NULL,
    health_insurance_rate DECIMAL(7,6) NOT NULL,
    long_term_care_rate DECIMAL(7,6) NOT NULL,
    employment_insurance_rate DECIMAL(7,6) NOT NULL,
    source VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2026년: 기존 app_settings(payroll.*) 값과 같다.
-- 2027년: 국민연금 10%·고용보험(실업급여) 2.0%·건강보험 7.19%는 노사 절반 부담, 장기요양 0.9994% ÷ 7.19% = 0.1390
INSERT INTO insurance_rates
    (rate_year, national_pension_rate, health_insurance_rate, long_term_care_rate, employment_insurance_rate, source)
VALUES
    (2026, 0.047500, 0.035950, 0.131400, 0.009000, '2026년 적용 요율(019 마이그레이션 값)'),
    (2027, 0.050000, 0.035950, 0.139000, 0.010000, '국민연금법 연도별 인상, 건강보험료율 동결, 노인장기요양보험법 시행령 제4조, 고용산재보험료징수법 시행령 제12조')
ON DUPLICATE KEY UPDATE
    national_pension_rate = VALUES(national_pension_rate),
    health_insurance_rate = VALUES(health_insurance_rate),
    long_term_care_rate = VALUES(long_term_care_rate),
    employment_insurance_rate = VALUES(employment_insurance_rate),
    source = VALUES(source);
