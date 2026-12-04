-- 출근·퇴근 버튼 기록. 근무 중(running)인 기록은 사용자당 하나만 허용한다.
CREATE TABLE IF NOT EXISTS work_clocks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    started_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    status ENUM('running', 'completed', 'canceled') NOT NULL DEFAULT 'running',
    running_flag TINYINT UNSIGNED NULL DEFAULT 1 COMMENT 'running 일 때 1, 그 외 NULL (사용자당 근무 중 1건 보장)',
    work_entry_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_work_clocks_user_running (user_id, running_flag),
    KEY idx_work_clocks_user_status (user_id, status),
    CONSTRAINT fk_work_clocks_user_id
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_work_clocks_work_entry_id
        FOREIGN KEY (work_entry_id) REFERENCES work_entries (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
