<?php
require __DIR__ . '/utils.php';
require __DIR__ . '/Router.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/penalty.php';

session_start();
$today = date('Y-m-d');
$nowTime = date('H:i');

$configFile = __DIR__ . '/../config/config.php';
$configSample = __DIR__ . '/../config/config.example.php';
$config = file_exists($configFile) ? require $configFile : require $configSample;

try {
	$db = new Db($config);
	$pdo = $db->pdo();
	$siteTitle = $db->setting('site_title');
	$googleClientId = $db->setting('google_client_id');
	$appealEnabled = $db->setting('appeal_enabled', '0') === '1';
	$penaltyTime = $db->setting('penalty_effective_time', PENALTY_EFFECTIVE_TIME);
	// 時段結束與取消截止時間，讀系統設定，沒設定用預設值
	$slotEnds = [];
	$cancelDeadlines = [];
	foreach (SLOTS as $slot => $info) {
		$key = strtolower($slot);
		$slotEnds[$slot] = $db->setting("slot_end_{$key}", $info['end']);
		$cancelDeadlines[$slot] = $db->setting("cancel_deadline_{$key}", $info['deadline']);
	}

	// 先處理自動審核，再執行處分
	autoReviewAppeals($pdo, $db, $appealEnabled);
	executeDueViolations($pdo, $penaltyTime);

	// 清除超過保留天數的操作紀錄，0 表示不清除
	$logDays = (int) $db->setting('log_retention_days', '365');
	if ($logDays > 0) {
		$stmt = $pdo->prepare('DELETE FROM action_logs WHERE created_at < NOW() - INTERVAL ? DAY');
		$stmt->execute([$logDays]);
	}

	$auth = new Auth($db);
	$currentUser = $auth->currentUser();
	$realUser = $auth->realUser();
	$impersonator = !empty($_SESSION['impersonate']) && $realUser !== null && (int) $realUser['is_admin'] === 1 ? $realUser : null;

	// Google帳號登入
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['credential'])) {
		$googleUser = $auth->verifyGoogle((string) $_POST['credential']);
		if ($googleUser === null) { exit('登入失敗！'); }
		$auth->login($googleUser);
		writeLog($pdo, $googleUser['account'], 'login', userAgentInfo());
		redirect('./');
	}
	require __DIR__ . '/actions.php'; // 除了登入以外的全站動作
} catch (Throwable $e) {
	http_response_code(500);
	exit('資料庫尚未連線！');
}
