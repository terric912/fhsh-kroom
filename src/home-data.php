<?php
// 公告欄查詢
$stmt = $pdo->prepare("SELECT id, title, body, created_at, is_pinned FROM announcements
	 WHERE show_until IS NULL OR show_until >= ? ORDER BY is_pinned DESC, created_at DESC");
$stmt->execute([date('Y-m-d H:i')]);
$announcements = $stmt->fetchAll();
$images = [];
foreach ($pdo->query('SELECT * FROM announcement_images ORDER BY announcement_id, sort_no')->fetchAll() as $image) {
	$images[$image['announcement_id']][] = $image;
}

// 近兩週違規紀錄
$myViolations = [];
if ($currentUser !== null) {
	$stmt = $pdo->prepare("SELECT vio_date, vio_rule, points, suspend_days, cancel_days, cleared_at FROM violations
			 WHERE account = ? AND vio_date >= ? ORDER BY vio_date DESC, id DESC");
	$stmt->execute([$currentUser['account'], date('Y-m-d', strtotime('-13 days'))]);
	$myViolations = $stmt->fetchAll();
}
