<?php
const ANNOUNCE_IMG_URL = 'img/announce/';
const ANNOUNCE_IMG_DIR = __DIR__ . '/../public/' . ANNOUNCE_IMG_URL;
const ANNOUNCE_IMG_MAX_SIZE = 5 * 1024 * 1024;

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

// 手機底部導覽可選項目：代碼 => [名稱, 連結, 圖示, 身分]，身分 login/staff/admin。
const NAV_ITEMS = [
	'home' => ['首頁', './', 'bi-house-fill', 'login'],
	'booking' => ['訂位', './#booking', 'bi-calendar2-check', 'login'],
	'_announce' => ['公告', '_announce', 'bi-megaphone', 'admin'],
	'_accounts' => ['帳號', '_accounts', 'bi-people', 'admin'],
	'_violations' => ['違規', '_violations', 'bi-exclamation-triangle', 'admin'],
	'_history' => ['紀錄', '_history', 'bi-clock-history', 'admin'],
	'_rooms' => ['場館', '_rooms', 'bi-building', 'admin'],
	'_settings' => ['設定', '_settings', 'bi-gear', 'admin'],
	'rollcall' => ['點名', 'rollcall', 'bi-list-check', 'staff'],
	'records' => ['個人專區', 'records', 'bi-person-fill', 'login'],
];

// 場館開放判斷：基本規則打底，特例後寫的贏
function roomOpenState($pdo, $date, $slot) {
	$weekday = (int) date('w', strtotime($date));
	$open = [];
	$stmt = $pdo->prepare('SELECT room, is_open FROM room_rules WHERE start_date <= ? AND end_date >= ? AND weekday = ? AND slot = ?');
	$stmt->execute([$date, $date, $weekday, $slot]);
	foreach ($stmt->fetchAll() as $rule) $open[$rule['room']] = (bool) $rule['is_open'];
	$stmt = $pdo->prepare('SELECT room, is_open, reason FROM room_exceptions WHERE start_date <= ? AND end_date >= ? AND slot = ? ORDER BY id');
	$stmt->execute([$date, $date, $slot]);
	$reasons = [];
	foreach ($stmt->fetchAll() as $exc) {
		foreach (str_split($exc['room']) as $code) {
			$open[$code] = (bool) $exc['is_open'];
			$reasons[$code] = $exc['reason'];
		}
	}
	return [$open, $reasons];
}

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

// 提示訊息：success 自動消失，info／warning／danger 留著。
function setNotice($text, $type = 'success') {
	$_SESSION['notice'] = $text;
	$_SESSION['notice_type'] = $type;
}
function showNotice($text = null, $type = null) {
	if ($text === null) {
		$text = (string) ($_SESSION['notice'] ?? '');
		$type ??= (string) ($_SESSION['notice_type'] ?? 'success');
		unset($_SESSION['notice'], $_SESSION['notice_type']);
	}
	if ($text !== '') echo '<div class="alert alert-' . e($type ?? 'success') . '">' . e($text) . '</div>';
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

// 從 User-Agent 解析使用者環境：裝置、作業系統、瀏覽器（附主版本），給登入登出紀錄用。
function userAgentInfo() {
	$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
	if ($ua === '') return '';
	$device = preg_match('/iPad|Tablet/i', $ua) ? '平板' : (preg_match('/Mobile|iPhone|Android/i', $ua) ? '手機' : '桌機');
	if (preg_match('/iPhone OS (\d+)[_.]/', $ua, $m) || preg_match('/CPU OS (\d+)[_.]/', $ua, $m)) $os = 'iOS ' . $m[1];
	elseif (preg_match('/Android (\d+)/', $ua, $m)) $os = 'Android ' . $m[1];
	elseif (str_contains($ua, 'Windows')) $os = 'Windows';
	elseif (str_contains($ua, 'Macintosh')) $os = 'macOS';
	elseif (str_contains($ua, 'Linux')) $os = 'Linux';
	else $os = '';
	if (preg_match('/Edg\/(\d+)/', $ua, $m)) $browser = 'Edge ' . $m[1];
	elseif (preg_match('/OPR\/(\d+)/', $ua, $m)) $browser = 'Opera ' . $m[1];
	elseif (preg_match('/CriOS\/(\d+)/', $ua, $m) || preg_match('/Chrome\/(\d+)/', $ua, $m)) $browser = 'Chrome ' . $m[1];
	elseif (preg_match('/FxiOS\/(\d+)/', $ua, $m) || preg_match('/Firefox\/(\d+)/', $ua, $m)) $browser = 'Firefox ' . $m[1];
	elseif (preg_match('/Version\/(\d+).*Safari/', $ua, $m)) $browser = 'Safari ' . $m[1];
	else $browser = '';
	return trim("{$device} {$os} / {$browser}");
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
	'longterm_book' => '長期訂位',
	'longterm_cancel' => '取消長期訂位',

	'rollcall' => '點名',
	'violation' => '登記違規',
	'cancel_vio' => '清除違規',
	'delete_vio' => '刪除違規紀錄',
	'execute_vio' => '處分執行',
	'appeal_vio' => '申訴違規',
	'approve_appeal' => '申訴通過',
	'reject_appeal' => '申訴駁回',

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
