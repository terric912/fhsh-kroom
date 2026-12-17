<?php
require __DIR__ . '/utils.php';
require __DIR__ . '/Router.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/Auth.php';

session_start();

$configFile = __DIR__ . '/../config/config.php';
$configSample = __DIR__ . '/../config/config.example.php';
$config = file_exists($configFile) ? require $configFile : require $configSample;

try {
	$db = new Db($config);
	$pdo = $db->pdo();
	$siteTitle = $db->setting('site_title');
	$googleClientId = $db->setting('google_client_id');
	$auth = new Auth($db);
	$currentUser = $auth->currentUser();
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['credential'])) {
		$googleUser = $auth->verifyGoogle((string) $_POST['credential']);
		if ($googleUser === null) { exit('登入失敗！'); }
		$currentUser = $auth->login($googleUser);
	}
} catch (Throwable $e) {
	http_response_code(500);
	exit('資料庫尚未連線！');
}
