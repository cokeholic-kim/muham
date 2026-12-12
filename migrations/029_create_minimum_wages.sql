-- 연도별 법정 최저시급. 급여 계산은 그 해(Asia/Seoul) 값을 쓰고, 해가 바뀌면 자동으로 다음 해 값이 적용된다.
CREATE TABLE IF NOT EXISTS minimum_wages (
    wage_year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    hourly_wage INT UNSIGNED NOT NULL,
    source VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO minimum_wages (wage_year, hourly_wage, source) VALUES
    (2026, 10320, '고용노동부 고시 2026년 적용 최저임금'),
    (2027, 10700, '고용노동부 고시 2027년 적용 최저임금(2026-08-05 고시)')
ON DUPLICATE KEY UPDATE hourly_wage = VALUES(hourly_wage), source = VALUES(source);
