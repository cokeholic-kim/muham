-- 출근 미터기 꾸미기: 사용자별 테마와 미터기에 보일 요소.
CREATE TABLE IF NOT EXISTS meter_preferences (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    theme VARCHAR(20) NOT NULL DEFAULT 'classic',
    show_horse TINYINT(1) NOT NULL DEFAULT 1,
    show_elapsed TINYINT(1) NOT NULL DEFAULT 1,
    show_amount TINYINT(1) NOT NULL DEFAULT 1,
    show_food TINYINT(1) NOT NULL DEFAULT 1,
    show_started_at TINYINT(1) NOT NULL DEFAULT 1,
    show_workplace TINYINT(1) NOT NULL DEFAULT 1,
    show_wage TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_meter_preferences_user_id
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
