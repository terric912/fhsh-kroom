<?php
require __DIR__ . '/utils.php';
require __DIR__ . '/Router.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/penalty.php';

const ANNOUNCE_IMG_URL = 'img/announce/';
const ANNOUNCE_IMG_DIR = __DIR__ . '/../public/' . ANNOUNCE_IMG_URL;
const ANNOUNCE_IMG_MAX_SIZE = 5 * 1024 * 1024;

session_start();
$today = date('Y-m-d');
$nowTime = date('H:i');

$configFile = __DIR__ . '/../config/config.php';
$configSample = __DIR__ . '/../config/config.example.php';
$config = file_exists($configFile) ? require $configFile : require $configSample;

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
	$appealEnabled = $db->setting('appeal_enabled', '0') === '1';
	autoReviewAppeals($pdo, $db, $appealEnabled);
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
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_nav' && $currentUser !== null) {
		$allowed = navAllowedItems($currentUser);
		$items = array_values(array_unique(array_filter(explode(',', trimStr($_POST, 'nav_items')), fn($code) => isset($allowed[$code]))));
		if ($items && count($items) <= 5) {
			$stmt = $pdo->prepare('UPDATE users SET nav_items = ? WHERE account = ?');
			$stmt->execute([implode(',', $items), $currentUser['account']]);
		}
		redirect($_SERVER['REQUEST_URI']);
	}
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'appeal_violation' && $appealEnabled && $currentUser !== null) {
		$id = (int) ($_POST['id'] ?? 0);
		$reason = trimStr($_POST, 'appeal_reason');
		if ($reason !== '' && mb_strlen($reason) <= 100) {
			$stmt = $pdo->prepare("INSERT INTO appeals (vio_id, reason, created_at)
				 SELECT id, ?, NOW() FROM violations WHERE id = ? AND account = ? AND cleared_at IS NULL
				 AND TIMESTAMP(DATE(created_at) + INTERVAL 1 DAY, CONCAT(?, ':00')) > NOW()
				 AND NOT EXISTS (SELECT 1 FROM appeals WHERE vio_id = violations.id)");
			$stmt->execute([$reason, $id, $currentUser['account'], $penaltyTime]);
			if ($stmt->rowCount() > 0) {
				$notice = '申訴已送出，處分暫緩執行。';
				writeLog($pdo, $currentUser['account'], 'appeal_vio', "#{$id} {$reason}" . ($impersonator ? ' (管理員代操作)' : ''));
				if ($impersonator) writeLog($pdo, $impersonator['account'], 'appeal_vio', "#{$id} (切換成 {$currentUser['account']} 申訴)");
			}
		}
		$_SESSION['notice'] = $notice ?? '申訴未送出：處分已生效、已申訴過，或原因不正確。';
		redirect($_SERVER['REQUEST_URI']);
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
