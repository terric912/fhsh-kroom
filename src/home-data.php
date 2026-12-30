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
	$stmt = $pdo->prepare("SELECT v.*, a.result AS appeal_result FROM violations v LEFT JOIN appeals a ON a.vio_id = v.id
			 WHERE v.account = ? AND v.vio_date >= ? ORDER BY v.vio_date DESC, v.id DESC");
	$stmt->execute([$currentUser['account'], date('Y-m-d', strtotime('-13 days'))]);
	$myViolations = $stmt->fetchAll();
}
