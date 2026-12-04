-- 공휴일(한국천문연구원 특일 정보 API) 캐시: 달력 표시와 5인 이상 사업장 휴일근로 가산에 사용한다.
CREATE TABLE IF NOT EXISTS public_holidays (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    holiday_date DATE NOT NULL,
    name VARCHAR(60) NOT NULL,
    source_year SMALLINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_public_holidays_date_name (holiday_date, name),
    KEY idx_public_holidays_year (source_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 연도별 동기화 결과. 성공 후 일정 기간, 실패 후 일정 시간 동안은 다시 호출하지 않는다.
CREATE TABLE IF NOT EXISTS public_holiday_syncs (
    sync_year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    status ENUM('success', 'failed') NOT NULL,
    item_count INT UNSIGNED NOT NULL DEFAULT 0,
    message VARCHAR(255) NULL,
    synced_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings (setting_key, setting_value, description)
VALUES
    ('holiday.api_url', 'https://apis.data.go.kr/B090041/openapi/service/SpcdeInfoService/getRestDeInfo', '공휴일 조회 API 주소(한국천문연구원 특일 정보)'),
    ('holiday.refresh_days', '30', '공휴일 동기화 성공 후 다시 받기까지의 일수(임시공휴일 반영)'),
    ('holiday.retry_minutes', '360', '공휴일 동기화 실패 후 다시 시도하기까지의 분'),
    ('holiday.timeout_seconds', '5', '공휴일 API 응답 대기 시간(초)')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
