<?php
// 全站共用 POST 處理，由 init.php 在組裝變數後載入。
$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? trimStr($_POST, 'action') : '';

// 檢視使用者畫面，代使用者操作
if ($action === 'impersonate' && $realUser !== null && (int) $realUser['is_admin'] === 1) {
	$target = (string) ($_POST['account'] ?? '');
	$stmt = $pdo->prepare('SELECT account FROM users WHERE account = ?');
	$stmt->execute([$target]);
	if ($stmt->fetch() !== false && $target !== $realUser['account']) {
		$_SESSION['impersonate'] = $target;
		writeLog($pdo, $realUser['account'], 'impersonate', $target);
	}
	redirect('./');
}

// 切換回管理者
if ($action === 'switch_back' && $impersonator !== null) {
	writeLog($pdo, $realUser['account'], 'switch_back', "原檢視 {$_SESSION['impersonate']}");
	unset($_SESSION['impersonate']);
	redirect('./');
}

// 儲存底部導覽列
if ($action === 'save_nav' && $currentUser !== null) {
	$allowed = $navAllowed;
	$items = array_values(array_unique(array_filter(explode(',', trimStr($_POST, 'nav_items')), fn($code) => isset($allowed[$code]))));
	if ($items && count($items) <= 5) {
		$stmt = $pdo->prepare('UPDATE users SET nav_items = ? WHERE account = ?');
		$stmt->execute([implode(',', $items), $currentUser['account']]);
	}
	redirect($_SERVER['REQUEST_URI']);
}

// 提出申訴
if ($action === 'appeal_violation' && $appealEnabled && $currentUser !== null) {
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
	setNotice($notice ?? '申訴未送出：處分已生效、已申訴過，或原因不正確。', isset($notice) ? 'success' : 'danger');
	redirect($_SERVER['REQUEST_URI']);
}

// 取消訂位
if ($action === 'cancel' && $currentUser !== null) {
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
		$noticeType = 'success';
		$notice = "已取消 {$booking['book_date']} {$slotName} {$booking['seat_no']}。";
	}
	setNotice($notice, $noticeType ?? 'danger');
	redirect($_SERVER['REQUEST_URI']);
}
