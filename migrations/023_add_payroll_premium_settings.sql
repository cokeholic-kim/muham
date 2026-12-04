-- 5인 이상 사업장 가산수당(근로기준법 제56조) 계산을 위한 설정
ALTER TABLE payroll_settings
    ADD COLUMN five_or_more_employees TINYINT(1) NOT NULL DEFAULT 0 AFTER deduction_type;

INSERT INTO app_settings (setting_key, setting_value, description)
VALUES
    ('payroll.premium_rate', '0.5', '연장·야간·휴일(8시간 이내) 근로 가산율, 통상임금의 50%'),
    ('payroll.holiday_overtime_premium_rate', '1.0', '휴일 8시간 초과 근로 가산율, 통상임금의 100%'),
    ('payroll.night_start_minute', '1320', '야간근로 시작 시각(자정부터 분), 22:00'),
    ('payroll.night_end_minute', '360', '야간근로 종료 시각(자정부터 분), 06:00'),
    ('payroll.daily_regular_minutes', '480', '1일 법정 근로시간(분), 8시간'),
    ('payroll.weekly_regular_minutes', '2400', '1주 법정 근로시간(분), 40시간')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
