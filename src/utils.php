<?php
const WEEKDAY_NAMES = ['日', '一', '二', '三', '四', '五', '六'];
const SLOT_AM = 'AM';
const SLOT_PM = 'PM';
const SLOT_NT = 'NT';
// 各時段的預設值，之後改讀系統設定。
const SLOTS = [
	SLOT_AM => ['name' => '早上', 'short' => '早', 'end' => '12:00', 'deadline' => '07:00'],
	SLOT_PM => ['name' => '下午', 'short' => '午', 'end' => '17:00', 'deadline' => '12:00'],
	SLOT_NT => ['name' => '晚上', 'short' => '晚', 'end' => '21:00', 'deadline' => '15:30'],
];
// 處罰生效時間預設值，之後改讀系統設定。
const PENALTY_EFFECTIVE_TIME = '13:00';

const SEAT = '座';
const AISLE = '道';
const CELL_TYPES = [SEAT => 'success', AISLE => 'secondary', '門' => 'primary', '柱' => 'dark', '櫃' => 'warning', '廁' => 'info'];

const SEAT_AVAILABLE = 'available';
const SEAT_DISABLED = 'disabled';
const SEAT_RESERVED = 'reserved';
const SEAT_BOOKED = 'booked';
const SEAT_MINE = 'mine';
const SEAT_STATUS = [
	SEAT_AVAILABLE => ['可用', 'success'],
	SEAT_DISABLED => ['停用', 'secondary'],
	SEAT_RESERVED => ['保留', 'warning'],
];
const SEAT_COLORS = [
	SEAT_AVAILABLE => ['可訂', 'light border'],
	SEAT_BOOKED => ['已訂', 'danger'],
	SEAT_DISABLED => ['停用', 'secondary'],
	SEAT_RESERVED => ['保留', 'warning'],
	SEAT_MINE => ['我的', 'primary'],
];

// 輸出文字前跳脫，避免 XSS。
function e($text) {
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// 把 PHP 值轉成可直接放進 onclick 的 JS 值，引號不會被姓名內容弄壞。
// 注意 onclick='...js()...' 要用單引號！
function js($value) {
	return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);
}

// 檢查日期是不是 YYYY-MM-DD 格式且真實存在（例如 2 月 30 日不算）。
function validDate($date) {
	return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

// 跳轉到指定網址後結束，不會漏寫 exit。
function redirect($url) {
	header("Location: {$url}");
	exit;
}

// 取 GET／POST 文字欄位並去頭尾空白，沒送或不是文字都回空字串。
function trimStr($source, $name) {
	$value = $source[$name] ?? '';
	return is_string($value) ? trim($value) : '';
}

// 寫操作紀錄：誰、做了什麼、細節，附來源 IP。
function writeLog($pdo, $account, $action, $detail) {
	$stmt = $pdo->prepare('INSERT INTO action_logs (account, action, detail, ip, created_at) VALUES (?, ?, ?, ?, NOW())');
	$stmt->execute([$account, $action, $detail, $_SERVER['REMOTE_ADDR'] ?? '']);
}

// 操作紀錄動作代碼與中文名稱，寫紀錄與紀錄管理共用。
const ACTION_NAMES = [
	'book' => '訂位',
	'cancel' => '取消訂位',
	'delete_booking' => '刪除訂位紀錄',

	'rollcall' => '點名',
	'violation' => '登記違規',
	'cancel_vio' => '清除違規',
	'delete_vio' => '刪除違規紀錄',
	'execute_vio' => '處分執行',

	'add_announce' => '新增公告',
	'edit_announce' => '編輯公告',
	'delete_announce' => '刪除公告',
	'delete_announce_image' => '刪除公告圖片',

	'import_accounts' => '匯入帳號',
	'add_account' => '新增帳號',
	'edit_account' => '編輯帳號',
	'delete_account' => '刪除帳號',
	'batch_delete' => '批次刪除帳號',
	'batch_disable' => '批次停用帳號',
	'batch_enable' => '批次啟用帳號',

	'add_room' => '新增場館',
	'edit_room' => '編輯場館',
	'delete_room' => '刪除場館',
	'save_seats' => '儲存座位',
	'add_room_rules' => '新增場館規則',
	'edit_room_rules' => '編輯場館規則',
	'delete_room_rules' => '刪除場館規則',
	'add_exception' => '新增特例',
	'edit_exception' => '編輯特例',
	'delete_exception' => '刪除特例',

	'add_vio_rule' => '新增違規規則',
	'edit_vio_rule' => '編輯違規規則',
	'delete_vio_rule' => '刪除違規規則',

	'impersonate' => '切換檢視',
	'switch_back' => '切回管理員',
	'save_settings' => '儲存設定',
	'login' => '登入',
	'logout' => '登出',
];
