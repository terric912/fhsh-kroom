<?php
require __DIR__ . '/utils.php';
require __DIR__ . '/Router.php';
require __DIR__ . '/Db.php';

$configFile = __DIR__ . '/../config/config.php';
$configSample = __DIR__ . '/../config/config.example.php';
$config = file_exists($configFile) ? require $configFile : require $configSample;

$db = null;
$pdo = null;
$siteTitle = 'K館訂位系統';
try {
	$db = new Db($config);
	$pdo = $db->pdo();
	$siteTitle = $db->setting('site_title', $siteTitle);
} catch (Throwable $e) {
	$db = null;
	$pdo = null;
}
