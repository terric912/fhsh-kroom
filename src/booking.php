<?php
$slotNames = array_map(fn($slot) => $slot['name'], SLOTS);
$weekdayNames = ['日', '一', '二', '三', '四', '五', '六'];
$today = date('Y-m-d');
$nowTime = date('H:i');
$account = $currentUser['account'] ?? '';
$isAdmin = $currentUser !== null && (int) $currentUser['is_admin'] === 1;
$isActive = $currentUser !== null && (int) $currentUser['is_active'] === 1;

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

// 帳號目前停權到哪一天（停權最後一天），沒停權是 null。
$stmt = $pdo->prepare("SELECT MAX(DATE(created_at) + INTERVAL suspend_days DAY) FROM violations
		WHERE account = ? AND cleared_at IS NULL AND suspend_days > 0
			AND TIMESTAMP(DATE(created_at) + INTERVAL 1 DAY, CONCAT(?, ':00')) <= NOW()
			AND DATE(created_at) + INTERVAL suspend_days DAY >= CURDATE()"
);
$stmt->execute([$account, $penaltyTime]);
$suspendedUntil = $stmt->fetchColumn() ?: null;

// 時段結束與取消截止時間，讀系統設定，沒設定用預設值
$slotEnds = [];
$cancelDeadlines = [];
foreach (SLOTS as $slot => $info) {
	$key = strtolower($slot);
	$slotEnds[$slot] = $db->setting("slot_end_{$key}", $info['end']);
	$cancelDeadlines[$slot] = $db->setting("cancel_deadline_{$key}", $info['deadline']);
}

// 可訂日期範圍：管理者不限；學生依年級設定，年級從班級座號第一碼判斷
$minDate = $today;
$maxDate = null;
$gradeError = '';
if (!$isAdmin) {
	$grade = (int) substr((string) ($currentUser['cls_no'] ?? ''), 0, 1);
	$stmt = $pdo->prepare('SELECT * FROM grade_settings WHERE grade = ?');
	$stmt->execute([$grade]);
	$gradeSetting = $stmt->fetch();
	if (!$gradeSetting) {
		$gradeError = '尚未開放訂位，請洽管理員。';
	} else {
		$minDate = max($today, $gradeSetting['open_start']);
		$maxDate = min($gradeSetting['open_end'], date('Y-m-d', strtotime("+{$gradeSetting['book_days']} days")));
		if ($maxDate < $minDate) $gradeError = '目前不在開放訂位期間。';
	}
}
$canBook = $isActive && $suspendedUntil === null && $gradeError === '';

// 代學生訂位：管理員專用，輸入學號 6 碼或班級座號 5 碼
$proxyCode = $isAdmin ? trim((string) ($_GET['proxy'] ?? $_POST['proxy'] ?? '')) : '';
$proxyStudent = null;
if ($proxyCode !== '') {
	$field = strlen($proxyCode) === 5 ? 'cls_no' : 'account';
	$stmt = $pdo->prepare("SELECT account, name, cls_no, is_active,
		(SELECT MAX(DATE(created_at) + INTERVAL suspend_days DAY) FROM violations
			WHERE account = users.account AND cleared_at IS NULL AND suspend_days > 0
				AND TIMESTAMP(DATE(created_at) + INTERVAL 1 DAY, CONCAT(?, ':00')) <= NOW()
				AND DATE(created_at) + INTERVAL suspend_days DAY >= CURDATE()) AS suspended_until
		FROM users WHERE {$field} = ?");
	$stmt->execute([$penaltyTime, $proxyCode]);
	$proxyStudent = $stmt->fetch() ?: null;
}

// 選的日期、時段、場館。
$date = (string) ($_GET['date'] ?? '');
if (!validDate($date)) $date = $nowTime >= $slotEnds[SLOT_NT] ? date('Y-m-d', strtotime('+1 day')) : $today;
if ($date < $minDate) $date = $minDate;
if ($maxDate !== null && $date > $maxDate) $date = $maxDate;
$slot = (string) ($_GET['slot'] ?? '');
if (!isset($slotNames[$slot])) {
	$slot = $nowTime < $slotEnds[SLOT_AM] ? SLOT_AM : ($nowTime < $slotEnds[SLOT_PM] ? SLOT_PM : SLOT_NT);
	if ($date !== $today) $slot = SLOT_AM;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = (string) ($_POST['action'] ?? '');
	$notice = '';
	if ($action === 'book') {
		$bookDate = (string) ($_POST['date'] ?? '');
		$bookSlot = (string) ($_POST['slot'] ?? '');
		$seatNo = (string) ($_POST['seat_no'] ?? '');
		$roomCode = substr($seatNo, 0, 1);
		[$open] = roomOpenState($pdo, $bookDate, $bookSlot);
		$stmt = $pdo->prepare('SELECT status FROM seats WHERE seat_no = ? AND cell_type = ?');
		$stmt->execute([$seatNo, SEAT]);
		$seatStatus = $stmt->fetchColumn();
		$target = $proxyStudent['account'] ?? $account;
		if ($proxyCode !== '' && !$proxyStudent) {
			$notice = '找不到這個學生。';
		} elseif ($proxyStudent && (int) $proxyStudent['is_active'] !== 1) {
			$notice = '帳號停用中，不能代訂。';
		} elseif (!$proxyStudent && !$canBook) {
			$notice = '目前不能訂位。';
		} elseif (!validDate($bookDate) || !isset($slotNames[$bookSlot]) || $seatStatus === false) {
			$notice = '訂位資料不正確。';
		} elseif (!$isAdmin && ($bookDate < $minDate || ($maxDate !== null && $bookDate > $maxDate))) {
			$notice = '這個日期不在可訂範圍內。';
		} elseif ($bookDate === $today && $nowTime >= $slotEnds[$bookSlot]) {
			$notice = '這個時段已經結束。';
		} elseif (!$isAdmin && empty($open[$roomCode])) {
			$notice = '這個場館本時段未開放。';
		} elseif ($seatStatus === SEAT_DISABLED) {
			$notice = '這個座位停用中。';
		} elseif ($seatStatus === SEAT_RESERVED && !$isAdmin) {
			$notice = '保留座位不能訂。';
		} else {
			try {
				$stmt = $pdo->prepare("INSERT INTO bookings (account, seat_no, book_date, slot, create_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
				$stmt->execute([$target, $seatNo, $bookDate, $bookSlot, $proxyStudent ? $account : ($impersonator['account'] ?? $account)]);
				if ($proxyStudent) {
					writeLog($pdo, $target, 'book', "{$bookDate} {$slotNames[$bookSlot]} {$seatNo}（管理員代訂）");
					writeLog($pdo, $account, 'book', "代 {$target} 訂位 {$bookDate} {$slotNames[$bookSlot]} {$seatNo}");
					$notice = "代訂成功：{$proxyStudent['name']} {$bookDate} {$slotNames[$bookSlot]} {$seatNo}。";
				} else {
					writeLog($pdo, $account, 'book', "{$bookDate} {$slotNames[$bookSlot]} {$seatNo}" . ($impersonator ? '（管理員代操作）' : ''));
					if ($impersonator) writeLog($pdo, $impersonator['account'], 'book', "代 {$account} 訂位 {$bookDate} {$slotNames[$bookSlot]} {$seatNo}");
					$notice = "訂位成功：{$bookDate} {$slotNames[$bookSlot]} {$seatNo}。";
				}
			} catch (PDOException $e) {
				$notice = '訂位失敗，座位已被訂走，或你這個時段已經訂了座位。';
			}
		}
		$_SESSION['notice'] = $notice;
		header('Location: ./?' . http_build_query(['date' => $bookDate, 'slot' => $bookSlot, 'room' => $roomCode, 'proxy' => $proxyCode]));
		exit;
	} elseif ($action === 'cancel') {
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
			writeLog($pdo, $account, 'cancel', "{$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}" . ($impersonator ? '（管理員代操作）' : ''));
			if ($impersonator) writeLog($pdo, $impersonator['account'], 'cancel', "代 {$account} 取消 {$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}");
			$notice = "已取消 {$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}。";
		}
		$_SESSION['notice'] = $notice;
		header('Location: ./');
		exit;
	} elseif ($action === 'proxy_cancel') {
		$id = (int) ($_POST['id'] ?? 0);
		$stmt = $pdo->prepare('SELECT account, seat_no, book_date, slot FROM bookings WHERE id = ? AND create_by = ? AND cancelled_at IS NULL');
		$stmt->execute([$id, $account]);
		$booking = $stmt->fetch();
		if (!$isAdmin || !$booking) {
			$notice = '找不到這筆代訂訂位。';
		} else {
			$pdo->prepare('UPDATE bookings SET cancelled_at = NOW(), cancel_by = ? WHERE id = ? AND cancelled_at IS NULL')->execute([$account, $id]);
			writeLog($pdo, $booking['account'], 'cancel', "{$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}（管理員代訂取消）");
			writeLog($pdo, $account, 'cancel', "代 {$booking['account']} 取消 {$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}");
			$notice = "已取消代訂 {$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}。";
		}
		$_SESSION['notice'] = $notice;
		header('Location: ./?' . http_build_query(['date' => $_POST['date'] ?? '', 'slot' => $_POST['slot'] ?? '', 'room' => $_POST['room'] ?? '', 'proxy' => $proxyCode]));
		exit;
	}
}
$notice = (string) ($_SESSION['notice'] ?? '');
unset($_SESSION['notice']);

// 我的訂位：當天三個時段
$stmt = $pdo->prepare('SELECT id, seat_no, slot FROM bookings WHERE account = ? AND book_date = ? AND cancelled_at IS NULL ORDER BY slot');
$stmt->execute([$account, $today]);
$myToday = [];
foreach ($stmt->fetchAll() as $booking) $myToday[$booking['slot']] = $booking;

// 近兩週訂位紀錄
$stmt = $pdo->prepare('SELECT id, seat_no, book_date, slot, cancelled_at FROM bookings WHERE account = ? AND book_date BETWEEN ? AND ? ORDER BY book_date, slot, id');
$stmt->execute([$account, $today, date('Y-m-d', strtotime("{$today} +13 days"))]);
$recentBookings = $stmt->fetchAll();

// 場館與座位圖
$rooms = $pdo->query('SELECT code, name FROM rooms WHERE is_active = 1 ORDER BY code')->fetchAll();
[$roomOpen, $roomReasons] = roomOpenState($pdo, $date, $slot);
$room = (string) ($_GET['room'] ?? '');
if (!in_array($room, array_column($rooms, 'code'), true)) {
	$room = '';
	foreach ($rooms as $r) {
		if (!empty($roomOpen[$r['code']])) { $room = $r['code']; break; }
	}
	if ($room === '' && $rooms) $room = $rooms[0]['code'];
}

// 各館剩餘座位：可用座位扣掉已訂，管理者連保留座位一起算
$remaining = [];
$adminReserved = $isAdmin ? " OR s.status = '" . SEAT_RESERVED . "'" : '';
foreach ($rooms as $r) {
	$stmt = $pdo->prepare("SELECT COUNT(*) FROM seats s WHERE s.room = ? AND s.cell_type = ? AND (s.status = ? {$adminReserved})
		AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.seat_no = s.seat_no AND b.book_date = ? AND b.slot = ? AND b.cancelled_at IS NULL)");
	$stmt->execute([$r['code'], SEAT, SEAT_AVAILABLE, $date, $slot]);
	$remaining[$r['code']] = (int) $stmt->fetchColumn();
}

$cells = [];
$bookedSeats = [];
$mySeat = null;
if ($room !== '') {
	$stmt = $pdo->prepare('SELECT row_no, col_no, cell_type, seat_no, status FROM seats WHERE room = ? ORDER BY row_no, col_no');
	$stmt->execute([$room]);
	$cells = $stmt->fetchAll();
	// 已訂座位只標示已訂、不顯示是誰；查詢先備好帳號，之後要改顯示方式不用動查詢
	$stmt = $pdo->prepare("SELECT id, seat_no, account, create_by FROM bookings WHERE seat_no LIKE ? AND book_date = ? AND slot = ? AND cancelled_at IS NULL");
	$stmt->execute([$room . '%', $date, $slot]);
	foreach ($stmt->fetchAll() as $booking) {
		$bookedSeats[$booking['seat_no']] = $booking;
		if ($booking['account'] === $account) $mySeat = $booking['seat_no'];
	}
}
$colIsSeat = [];
foreach ($cells as $cell) {
	if ($cell['cell_type'] === SEAT) $colIsSeat[$cell['col_no']] = true;
}
$maxCol = $cells ? max(array_column($cells, 'col_no')) : 0;
$gridCols = [];
for ($col = 1; $col <= $maxCol; $col++) {
	$gridCols[] = isset($colIsSeat[$col]) ? 'minmax(3rem, 4rem)' : 'minmax(0.75rem, 1.5rem)';
}
$slotEnded = $date === $today && $nowTime >= $slotEnds[$slot];
