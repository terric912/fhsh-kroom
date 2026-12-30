<?php
require __DIR__ . '/utils.php';
require __DIR__ . '/Router.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/Auth.php';

const ANNOUNCE_IMG_URL = 'img/announce/';
const ANNOUNCE_IMG_DIR = __DIR__ . '/../public/' . ANNOUNCE_IMG_URL;
const ANNOUNCE_IMG_MAX_SIZE = 5 * 1024 * 1024;

session_start();
$today = date('Y-m-d');
$nowTime = date('H:i');

$configFile = __DIR__ . '/../config/config.php';
$configSample = __DIR__ . '/../config/config.example.php';
$config = file_exists($configFile) ? require $configFile : require $configSample;

// 執行處分：登記隔天生效，取消生效日起的訂位（cancel_days -1 全部、0 不取消）。
// 任何人開頁時在 init.php 呼叫；執行過的標 executed_at，不會重複執行。
function executeDueViolations($pdo, $penaltyTime) {
	$stmt = $pdo->prepare("SELECT id, account, cancel_days, DATE(created_at) + INTERVAL 1 DAY AS effective_date FROM violations
			 WHERE cleared_at IS NULL AND executed_at IS NULL AND TIMESTAMP(DATE(created_at) + INTERVAL 1 DAY, CONCAT(?, ':00')) <= NOW()");
	$stmt->execute([$penaltyTime]);
	$due = $stmt->fetchAll();
	foreach ($due as $v) {
		$cancelDays = (int) $v['cancel_days'];
		$cancelled = 0;
		if ($cancelDays !== 0) {
			$sql = "UPDATE bookings SET cancelled_at = NOW(), cancel_by = ? WHERE account = ? AND cancelled_at IS NULL AND book_date >= ?";
			$params = ["#{$v['id']}", $v['account'], $v['effective_date']];
			if ($cancelDays > 0) {
				$lastDay = $cancelDays - 1;
				$sql .= ' AND book_date <= ?';
				$params[] = date('Y-m-d', strtotime("{$v['effective_date']} +{$lastDay} days"));
			}
			$stmt = $pdo->prepare($sql);
			$stmt->execute($params);
			$cancelled = $stmt->rowCount();
		}
		$pdo->prepare('UPDATE violations SET executed_at = NOW() WHERE id = ?')->execute([$v['id']]);
		writeLog($pdo, $v['account'], 'execute_vio', "#{$v['id']}，取消訂位 {$cancelled} 筆");
	}
}

try {
	$db = new Db($config);
	$pdo = $db->pdo();
	// 時段結束與取消截止時間，讀系統設定，沒設定用預設值
	$slotEnds = [];
	$cancelDeadlines = [];
	foreach (SLOTS as $slot => $info) {
		$key = strtolower($slot);
		$slotEnds[$slot] = $db->setting("slot_end_{$key}", $info['end']);
		$cancelDeadlines[$slot] = $db->setting("cancel_deadline_{$key}", $info['deadline']);
	}
	$penaltyTime = $db->setting('penalty_effective_time', PENALTY_EFFECTIVE_TIME);
	executeDueViolations($pdo, $penaltyTime);
	$siteTitle = $db->setting('site_title');
	$googleClientId = $db->setting('google_client_id');
	$auth = new Auth($db);
	$currentUser = $auth->currentUser();
	$realUser = $auth->realUser();
	$impersonator = !empty($_SESSION['impersonate']) && $realUser !== null && (int) $realUser['is_admin'] === 1 ? $realUser : null;
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'impersonate' && $realUser !== null && (int) $realUser['is_admin'] === 1) {
		$target = (string) ($_POST['account'] ?? '');
		$stmt = $pdo->prepare('SELECT account FROM users WHERE account = ?');
		$stmt->execute([$target]);
		if ($stmt->fetch() !== false && $target !== $realUser['account']) {
			$_SESSION['impersonate'] = $target;
			writeLog($pdo, $realUser['account'], 'impersonate', $target);
		}
		redirect('./');
	}
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'switch_back' && $impersonator !== null) {
		writeLog($pdo, $realUser['account'], 'switch_back', "原檢視 {$_SESSION['impersonate']}");
		unset($_SESSION['impersonate']);
		redirect('./');
	}
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel' && $currentUser !== null) {
		$account = $currentUser['account'];
		$isAdmin = (int) $currentUser['is_admin'] === 1;
		$id = (int) ($_POST['id'] ?? 0);
		$stmt = $pdo->prepare('SELECT seat_no, book_date, slot FROM bookings WHERE id = ? AND account = ? AND cancelled_at IS NULL');
		$stmt->execute([$id, $account]);
		$booking = $stmt->fetch();
		if (!$booking) {
			$notice = '找不到這筆訂位。';
		} elseif (!$isAdmin && $booking['book_date'] === $today && $nowTime >= $cancelDeadlines[$booking['slot']]) {
			$notice = '已過取消截止時間，不能取消。';
		} elseif ($booking['book_date'] < $today) {
			$notice = '過去的訂位不能取消。';
		} else {
			$stmt = $pdo->prepare('UPDATE bookings SET cancelled_at = NOW(), cancel_by = ? WHERE id = ? AND cancelled_at IS NULL');
			$stmt->execute([$impersonator['account'] ?? $account, $id]);
			$slotName = SLOTS[$booking['slot']]['name'];
			writeLog($pdo, $account, 'cancel', "{$booking['book_date']} {$slotName} {$booking['seat_no']}" . ($impersonator ? ' (管理員代操作)' : ''));
			if ($impersonator) writeLog($pdo, $impersonator['account'], 'cancel', "{$booking['book_date']} {$slotName} {$booking['seat_no']} (切換成 {$account} 取消)");
			$notice = "已取消 {$booking['book_date']} {$slotName} {$booking['seat_no']}。";
		}
		$_SESSION['notice'] = $notice;
		redirect($_SERVER['REQUEST_URI']);
	}
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['credential'])) {
		$googleUser = $auth->verifyGoogle((string) $_POST['credential']);
		if ($googleUser === null) { exit('登入失敗！'); }
		$auth->login($googleUser);
		writeLog($pdo, $googleUser['account'], 'login', userAgentInfo());
		redirect('./');
	}
} catch (Throwable $e) {
	http_response_code(500);
	exit('資料庫尚未連線！');
}
