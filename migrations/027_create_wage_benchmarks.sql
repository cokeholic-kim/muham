-- 내 시급을 전국 평균과 비교하기 위한 기준 시급(고용노동부 고용형태별근로실태조사, 시간당 임금총액).
-- 매년 조사 결과가 나오면 hourly_wage·reference_period만 갱신하면 된다. 최저임금은 app_settings 값을 쓴다.
CREATE TABLE IF NOT EXISTS wage_benchmarks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    benchmark_key VARCHAR(40) NOT NULL,
    label VARCHAR(40) NOT NULL,
    hourly_wage INT UNSIGNED NOT NULL,
    reference_period VARCHAR(30) NOT NULL,
    source VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wage_benchmarks_key (benchmark_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO wage_benchmarks (benchmark_key, label, hourly_wage, reference_period, source)
VALUES
    ('nonregular_average', '비정규직 평균', 18635, '2025년 6월', '고용노동부 고용형태별근로실태조사'),
    ('all_average', '전체 근로자 평균', 25839, '2025년 6월', '고용노동부 고용형태별근로실태조사'),
    ('regular_average', '정규직 평균', 28599, '2025년 6월', '고용노동부 고용형태별근로실태조사')
ON DUPLICATE KEY UPDATE benchmark_key = benchmark_key;
