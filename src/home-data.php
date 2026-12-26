<?php
// 首頁資料：公告欄查詢。只準備資料，不輸出畫面。
$stmt = $pdo->prepare("SELECT id, title, body, created_at, is_pinned FROM announcements
	 WHERE show_until IS NULL OR show_until >= ? ORDER BY is_pinned DESC, created_at DESC");
$stmt->execute([date('Y-m-d H:i')]);
$announcements = $stmt->fetchAll();
$images = [];
foreach ($pdo->query('SELECT * FROM announcement_images ORDER BY announcement_id, sort_no')->fetchAll() as $image) {
	$images[$image['announcement_id']][] = $image;
}
