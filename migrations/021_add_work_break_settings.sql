-- 근로기준법 제54조 휴게시간 기준: 근로 4시간이면 30분, 8시간이면 1시간 이상
INSERT INTO app_settings (setting_key, setting_value, description)
VALUES
    ('work.break_short_threshold_minutes', '240', '휴게 30분이 필요한 최소 실근무시간(분), 4시간'),
    ('work.break_short_minutes', '30', '실근무 4시간 이상일 때 휴게시간(분)'),
    ('work.break_long_threshold_minutes', '480', '휴게 1시간이 필요한 최소 실근무시간(분), 8시간'),
    ('work.break_long_minutes', '60', '실근무 8시간 이상일 때 휴게시간(분)')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
