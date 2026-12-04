-- 번 돈을 외식 메뉴 개수로 환산해 보여 주기 위한 외식비 기준 가격(한국소비자원 참가격 외식비, 서울 평균).
-- 가격이 바뀌면 이 테이블의 price·reference_month만 갱신하면 된다.
CREATE TABLE IF NOT EXISTS food_prices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_key VARCHAR(30) NOT NULL,
    name VARCHAR(30) NOT NULL,
    unit VARCHAR(10) NOT NULL,
    emoji VARCHAR(16) NOT NULL,
    price INT UNSIGNED NOT NULL,
    region VARCHAR(20) NOT NULL,
    reference_month CHAR(7) NOT NULL,
    source VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_food_prices_item_key (item_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO food_prices (item_key, name, unit, emoji, price, region, reference_month, source)
VALUES
    ('gimbap', '김밥', '줄', '🍙', 3623, '서울', '2025-07', '한국소비자원 참가격 외식비'),
    ('jajangmyeon', '자장면', '그릇', '🍜', 7577, '서울', '2025-07', '한국소비자원 참가격 외식비'),
    ('kimchi_stew', '김치찌개 백반', '인분', '🍲', 8577, '서울', '2025-07', '한국소비자원 참가격 외식비'),
    ('kalguksu', '칼국수', '그릇', '🍜', 9692, '서울', '2025-07', '한국소비자원 참가격 외식비'),
    ('bibimbap', '비빔밥', '그릇', '🥗', 11538, '서울', '2025-07', '한국소비자원 참가격 외식비'),
    ('naengmyeon', '냉면', '그릇', '🥢', 12423, '서울', '2025-07', '한국소비자원 참가격 외식비'),
    ('samgyetang', '삼계탕', '그릇', '🍗', 18000, '서울', '2025-07', '한국소비자원 참가격 외식비')
ON DUPLICATE KEY UPDATE item_key = item_key;
