-- 鳳新K館訂位系統 建表 SQL（MySQL）
-- 2026-12-29 定版，共 14 張表。

SET NAMES utf8mb4;

-- users（帳號）
CREATE TABLE users (
	account VARCHAR(50) NOT NULL COMMENT '帳號為信箱前段，主鍵',
	name VARCHAR(50) NOT NULL COMMENT '姓名',
	cls_no CHAR(5) NULL COMMENT '班級座號5碼',
	is_staff TINYINT(1) NOT NULL DEFAULT 0 COMMENT '工讀生旗標',
	is_admin TINYINT(1) NOT NULL DEFAULT 0 COMMENT '管理者旗標',
	is_active TINYINT(1) NOT NULL DEFAULT 0 COMMENT '啟用中旗標，新帳號待啟用為 0',
	last_login_at DATETIME NULL COMMENT '最後登入時間',
	last_login_ip VARCHAR(50) NULL COMMENT '最後登入 IP',
	nav_items VARCHAR(100) NULL COMMENT '手機底部導覽自選項目，逗號分隔代碼',
	PRIMARY KEY (account),
	KEY idx_users_cls_no (cls_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='帳號';

-- bookings（訂位）
-- 一筆訂位一個時段。取消不刪紀錄，cancelled_at 為 NULL 才是有效訂位。
-- MySQL 沒有部分唯一索引，改用產生欄位防重複有效訂位：
-- active_seat_key／active_account_key 在有效訂位時是組合字串、已取消時是 NULL，
-- 唯一鍵對 NULL 不互相衝突，所以取消後同座位、同帳號同時段都能再訂。
CREATE TABLE bookings (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	account VARCHAR(50) NOT NULL COMMENT '帳號',
	seat_no VARCHAR(10) NOT NULL COMMENT '座位號',
	book_date DATE NOT NULL COMMENT '訂位日期',
	slot CHAR(2) NOT NULL COMMENT '時段代碼 AM/PM/NT',
	create_by VARCHAR(50) NOT NULL COMMENT '訂位來源：帳號，或長期訂位碼 #long_code',
	cancel_by VARCHAR(50) NULL COMMENT '取消來源：帳號，或處罰取消填 #vio_id',
	batch_code VARCHAR(20) NULL COMMENT '長期訂位批次編號，單次訂位為 NULL',
	created_at DATETIME NOT NULL COMMENT '建立時間',
	cancelled_at DATETIME NULL COMMENT '取消時間，NULL 為有效訂位',
	active_seat_key VARCHAR(30) GENERATED ALWAYS AS (
		CASE WHEN cancelled_at IS NULL
			THEN CONCAT(seat_no, '|', book_date, '|', slot)
			ELSE NULL END
	) STORED COMMENT '有效訂位座位唯一鍵輔助欄，防止同時間同座位有多人訂位',
	active_account_key VARCHAR(70) GENERATED ALWAYS AS (
		CASE WHEN cancelled_at IS NULL
			THEN CONCAT(account, '|', book_date, '|', slot)
			ELSE NULL END
	) STORED COMMENT '有效訂位帳號唯一鍵輔助欄，防止同時間同一人訂多位',
	PRIMARY KEY (id),
	UNIQUE KEY uk_bookings_active_seat (active_seat_key),
	UNIQUE KEY uk_bookings_active_account (active_account_key),
	KEY idx_bookings_account_date (account, book_date),
	KEY idx_bookings_date_slot_seat (book_date, slot, seat_no),
	KEY idx_bookings_create_by (create_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='訂位';

-- seats（座位與座位圖格子）
CREATE TABLE seats (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	room CHAR(1) NOT NULL COMMENT '館別代號',
	row_no SMALLINT UNSIGNED NOT NULL COMMENT '列',
	col_no SMALLINT UNSIGNED NOT NULL COMMENT '欄',
	cell_type VARCHAR(10) NOT NULL COMMENT '類型 座/道/門/柱/櫃/廁',
	seat_no VARCHAR(10) NULL COMMENT '座位號含館別，僅座位格有值',
	status VARCHAR(10) NULL COMMENT '狀態 available/disabled/reserved',
	PRIMARY KEY (id),
	UNIQUE KEY uk_seats_seat_no (seat_no),
	UNIQUE KEY uk_seats_room_row_col (room, row_no, col_no),
	KEY idx_seats_room_status (room, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='座位與座位圖格子';

-- violation_rules（違規規則）
CREATE TABLE violation_rules (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	title VARCHAR(50) NOT NULL COMMENT '違規名稱',
	points SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '違規記點',
	suspend_days SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '暫停訂位天數，0 不執行',
	cancel_days SMALLINT NOT NULL DEFAULT 0 COMMENT '清除未來訂位天數，0 不執行，-1 全部清除',
	is_active TINYINT(1) NOT NULL DEFAULT 1 COMMENT '啟用中旗標，停用不刪除',
	PRIMARY KEY (id),
	UNIQUE KEY uk_violation_rules_title (title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='違規規則';

-- violations（違規紀錄）
CREATE TABLE violations (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	account VARCHAR(50) NOT NULL COMMENT '帳號',
	seat_no VARCHAR(10) NULL COMMENT '座位號含館別，缺席才有',
	vio_date DATE NOT NULL COMMENT '發生日期',
	slot CHAR(2) NULL COMMENT '時段代碼，缺席才有',
	vio_rule VARCHAR(50) NOT NULL COMMENT '違規名稱快照',
	source VARCHAR(20) NOT NULL DEFAULT 'manual' COMMENT '來源：manual 手動登記、rollcall 點名缺席',
	points SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '記點快照',
	suspend_days SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '暫停訂位天數快照',
	cancel_days SMALLINT NOT NULL DEFAULT 0 COMMENT '清除未來訂位天數快照，-1 全部清除',
	created_by VARCHAR(50) NOT NULL COMMENT '登記人帳號',
	created_at DATETIME NOT NULL COMMENT '登記時間',
	executed_at DATETIME NULL COMMENT '處分執行時間，NULL 為未執行',
	cleared_by VARCHAR(50) NULL COMMENT '清除人帳號',
	cleared_at DATETIME NULL COMMENT '清除時間，NULL 為未清除',
	clear_reason VARCHAR(100) NULL COMMENT '清除原因',
	PRIMARY KEY (id),
	KEY idx_violations_account_date (account, vio_date),
	KEY idx_violations_date (vio_date),
	KEY idx_violations_date_seat_slot (vio_date, seat_no, slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='違規紀錄';

-- appeals（違規申訴，一筆違規最多一筆）
CREATE TABLE appeals (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	vio_id BIGINT UNSIGNED NOT NULL COMMENT '違規流水號',
	reason VARCHAR(100) NOT NULL COMMENT '申訴原因',
	result VARCHAR(10) NOT NULL DEFAULT 'pending' COMMENT 'pending/approved/rejected',
	created_at DATETIME NOT NULL COMMENT '申訴時間',
	reviewed_by VARCHAR(50) NULL COMMENT '審核人帳號，或系統自動審核',
	reviewed_at DATETIME NULL COMMENT '審核時間',
	PRIMARY KEY (id),
	UNIQUE KEY uq_appeals_vio_id (vio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='違規申訴';

-- announcements（公告）
CREATE TABLE announcements (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	title VARCHAR(100) NOT NULL COMMENT '標題',
	body TEXT NOT NULL COMMENT '內文',
	created_by VARCHAR(50) NOT NULL COMMENT '發布人帳號',
	created_at DATETIME NOT NULL COMMENT '發布時間',
	is_pinned TINYINT(1) NOT NULL DEFAULT 0 COMMENT '置頂旗標',
	show_until DATETIME NULL COMMENT '顯示截止日期時間，NULL表示不下架',
	PRIMARY KEY (id),
	KEY idx_announcements_pinned_created (is_pinned, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='公告';

-- announcement_images（公告圖片）
CREATE TABLE announcement_images (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	announcement_id BIGINT UNSIGNED NOT NULL COMMENT '公告 id',
	file_name VARCHAR(255) NOT NULL COMMENT '檔案名稱',
	caption VARCHAR(100) NULL COMMENT '單行圖說',
	sort_no TINYINT UNSIGNED NOT NULL COMMENT '順序',
	PRIMARY KEY (id),
	UNIQUE KEY uk_announcement_images_sort (announcement_id, sort_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='公告圖片';

-- rooms（場館）
CREATE TABLE rooms (
	code CHAR(1) NOT NULL COMMENT '館別代號，單一英文字母，主鍵',
	name VARCHAR(50) NOT NULL COMMENT '場館名稱',
	is_active TINYINT(1) NOT NULL DEFAULT 1 COMMENT '啟用中旗標，停用不刪除',
	PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='場館';

-- room_rules（場館基本開放規則）
CREATE TABLE room_rules (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	start_date DATE NOT NULL COMMENT '基本規則區間開始日',
	end_date DATE NOT NULL COMMENT '基本規則區間結束日',
	room CHAR(1) NOT NULL COMMENT '館別代號',
	weekday TINYINT UNSIGNED NOT NULL COMMENT '星期幾，0 週日至 6 週六',
	slot CHAR(2) NOT NULL COMMENT '時段代碼 AM/PM/NT',
	is_open TINYINT(1) NOT NULL DEFAULT 0 COMMENT '開不開放',
	PRIMARY KEY (id),
	UNIQUE KEY uk_room_rules_combo (start_date, end_date, room, weekday, slot),
	KEY idx_room_rules_room_weekday_slot (room, weekday, slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='場館基本開放規則';

-- room_exceptions（場館開放特例）
CREATE TABLE room_exceptions (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	start_date DATE NOT NULL COMMENT '特例開始日',
	end_date DATE NOT NULL COMMENT '特例結束日',
	room VARCHAR(26) NOT NULL COMMENT '適用館別組合，如 A、AB、ABCD',
	slot CHAR(2) NOT NULL COMMENT '時段代碼 AM/PM/NT',
	is_open TINYINT(1) NOT NULL DEFAULT 0 COMMENT '開或關',
	reason VARCHAR(50) NULL COMMENT '原因，如段考週、維修、寒假',
	PRIMARY KEY (id),
	KEY idx_room_exceptions_range (start_date, end_date, room, slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='場館開放特例';

-- grade_settings（年級設定）
CREATE TABLE grade_settings (
	grade TINYINT UNSIGNED NOT NULL COMMENT '年級 1/2/3，主鍵',
	open_start DATE NOT NULL COMMENT '開放訂位開始日',
	open_end DATE NOT NULL COMMENT '開放訂位截止日',
	book_days SMALLINT UNSIGNED NOT NULL COMMENT '可訂未來天數',
	long_days SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '長期訂位天數，0 不能長期訂位',
	PRIMARY KEY (grade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='年級設定';

-- action_logs（動作紀錄）
CREATE TABLE action_logs (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '流水號，主鍵',
	account VARCHAR(50) NOT NULL COMMENT '帳號，誰做的',
	action VARCHAR(30) NOT NULL COMMENT '動作代碼 login/logout/book/cancel/long 等',
	detail VARCHAR(255) NULL COMMENT '對象說明',
	ip VARCHAR(45) NOT NULL COMMENT 'IP 位址',
	created_at DATETIME NOT NULL COMMENT '時間',
	PRIMARY KEY (id),
	KEY idx_action_logs_account_created (account, created_at),
	KEY idx_action_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='動作紀錄';

-- settings（系統設定）
CREATE TABLE settings (
	name VARCHAR(50) NOT NULL COMMENT '設定名稱，主鍵',
	value VARCHAR(255) NOT NULL COMMENT '設定值',
	PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='系統設定';

-- 只預置程式沒有預設值的設定，其餘儲存系統設定時寫入
INSERT INTO settings (name, value) VALUES
	('site_title', 'K館訂位系統'),
	('google_hd', '*'),
	('google_client_id', '');

INSERT INTO violation_rules (title, points, suspend_days, cancel_days, is_active)
	VALUES ('點名時未在座位', 1, 0, 0, 1);
