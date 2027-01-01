<?php
$account = $currentUser['account'];
$isAdmin = (int) $currentUser['is_admin'] === 1;
$isActive = (int) $currentUser['is_active'] === 1;
$slotNames = array_map(fn($slot) => $slot['name'], SLOTS);

// 停權判斷（與首頁訂位相同）
$stmt = $pdo->prepare("SELECT v.created_at, v.suspend_days, a.reviewed_at FROM violations v LEFT JOIN appeals a ON a.vio_id = v.id
	 WHERE v.account = ? AND v.cleared_at IS NULL AND v.suspend_days > 0 AND (a.result IS NULL OR a.result <> 'pending')");
$stmt->execute([$account]);
$suspendedUntil = null;
foreach ($stmt->fetchAll() as $v) {
	$effectiveAt = penaltyEffectiveAt($v['created_at'], $v['reviewed_at'], $penaltyTime);
	$until = date('Y-m-d', strtotime($effectiveAt) + ((int) $v['suspend_days'] - 1) * 86400);
	if ($effectiveAt <= date('Y-m-d H:i:s') && $until >= $today) $suspendedUntil = max($suspendedUntil ?? $until, $until);
}

// 年級長期訂位天數
$gradeSetting = null;
if (!$isAdmin) {
	$grade = (int) substr((string) ($currentUser['cls_no'] ?? ''), 0, 1);
	$stmt = $pdo->prepare('SELECT * FROM grade_settings WHERE grade = ?');
	$stmt->execute([$grade]);
	$gradeSetting = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $longtermEnabled) {
	$action = trimStr($_POST, 'action');
	if ($action === 'longterm_book') {
		$start = trimStr($_POST, 'start_date');
		$end = trimStr($_POST, 'end_date');
		$seatNo = strtoupper(trimStr($_POST, 'seat_no'));
		$roomCode = substr($seatNo, 0, 1);
		$patterns = [];
		foreach ((array) ($_POST['pattern'] ?? []) as $pattern) {
			[$weekday, $slot] = array_pad(explode('-', (string) $pattern), 2, '');
			if (ctype_digit($weekday) && (int) $weekday <= 6 && isset($slotNames[$slot])) $patterns[] = [(int) $weekday, $slot];
		}
		// 代訂對象
		$proxyCode = $isAdmin ? trimStr($_POST, 'proxy') : '';
		$proxyStudent = null;
		if ($proxyCode !== '') {
			$field = strlen($proxyCode) === 5 ? 'cls_no' : 'account';
			$stmt = $pdo->prepare("SELECT account, name, is_active FROM users WHERE {$field} = ?");
			$stmt->execute([$proxyCode]);
			$proxyStudent = $stmt->fetch() ?: null;
		}
		$target = $proxyStudent['account'] ?? $account;
		$stmt = $pdo->prepare('SELECT status FROM seats WHERE seat_no = ? AND cell_type = ?');
		$stmt->execute([$seatNo, SEAT]);
		$seatStatus = $stmt->fetchColumn();

		if ($proxyCode !== '' && !$proxyStudent) {
			$notice = '找不到這個學生。';
		} elseif ($proxyStudent && (int) $proxyStudent['is_active'] !== 1) {
			$notice = '帳號停用中，不能代訂。';
		} elseif (!$proxyStudent && (!$isActive || $suspendedUntil !== null)) {
			$notice = '目前不能訂位。';
		} elseif (!validDate($start) || !validDate($end) || $end < $start || $start < $today || !$patterns || $seatStatus === false) {
			$notice = '長期訂位資料不正確。';
		} elseif ($seatStatus === SEAT_DISABLED) {
			$notice = '這個座位停用中。';
		} elseif ($seatStatus === SEAT_RESERVED && !$isAdmin) {
			$notice = '保留座位不能訂。';
		} elseif (!$isAdmin && (!$gradeSetting || (int) $gradeSetting['long_days'] <= 0)) {
			$notice = '目前不能長期訂位，請洽管理員。';
		} elseif (!$isAdmin && ($start < $gradeSetting['open_start'] || $end > $gradeSetting['open_end']
			|| $end > date('Y-m-d', strtotime("{$today} +{$gradeSetting['long_days']} days")))) {
			$notice = "長期訂位只能訂到 {$gradeSetting['long_days']} 天內，且要在開放期間內。";
		} else {
			$batchCode = date('ymdHis') . random_int(10, 99);
			$booked = 0;
			$conflicts = [];
			$skipped = 0;
			for ($date = $start; $date <= $end; $date = date('Y-m-d', strtotime("{$date} +1 day"))) {
				$weekday = (int) date('w', strtotime($date));
				foreach ($patterns as [$patternWeekday, $slot]) {
					if ($patternWeekday !== $weekday) continue;
					if ($date === $today && $nowTime >= $slotEnds[$slot]) { $skipped++; continue; }
					[$open] = roomOpenState($pdo, $date, $slot);
					if (empty($open[$roomCode])) { $skipped++; continue; }
					try {
						$stmt = $pdo->prepare('INSERT INTO bookings (account, seat_no, book_date, slot, create_by, batch_code, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
						$stmt->execute([$target, $seatNo, $date, $slot, $proxyStudent ? $account : ($impersonator['account'] ?? $account), $batchCode]);
						$booked++;
					} catch (PDOException $e) {
						$conflicts[] = "{$date} {$slotNames[$slot]}";
					}
				}
			}
			$notice = "長期訂位完成：成功 {$booked} 筆";
			if ($skipped) $notice .= "，未開放或已結束跳過 {$skipped} 筆";
			if ($conflicts) $notice .= '，衝突未訂：' . implode('、', $conflicts);
			$notice .= '。';
			$noticeType = $booked === 0 ? 'danger' : ($conflicts !== [] || $skipped > 0 ? 'warning' : 'success');
			if ($booked > 0) {
				writeLog($pdo, $target, 'longterm_book', "{$start}～{$end} {$seatNo} 成功 {$booked} 筆" . ($proxyStudent ? ' (管理員代訂)' : ($impersonator ? ' (管理員代操作)' : '')));
				if ($proxyStudent) writeLog($pdo, $account, 'longterm_book', "{$start}～{$end} {$seatNo} 成功 {$booked} 筆 (代 {$target} 訂位)");
				if ($impersonator) writeLog($pdo, $impersonator['account'], 'longterm_book', "{$start}～{$end} {$seatNo} 成功 {$booked} 筆 (切換成 {$account} 訂位)");
			}
		}
		setNotice($notice, $noticeType ?? 'danger');
		redirect('longterm');
	} elseif ($action === 'longterm_cancel') {
		$batchCode = trimStr($_POST, 'batch_code');
		// 管理員可取消自己代訂的批次，學生取消自己的
		$stmt = $pdo->prepare('SELECT account, seat_no, COUNT(*) AS total FROM bookings WHERE batch_code = ? AND cancelled_at IS NULL AND book_date >= ? AND (account = ? OR create_by = ?) GROUP BY account, seat_no');
		$stmt->execute([$batchCode, $today, $account, $account]);
		$batch = $stmt->fetch();
		if (!$batch) {
			$notice = '找不到這批長期訂位。';
		} else {
			$stmt = $pdo->prepare('UPDATE bookings SET cancelled_at = NOW(), cancel_by = ? WHERE batch_code = ? AND cancelled_at IS NULL AND book_date >= ? AND (account = ? OR create_by = ?)');
			$stmt->execute([$impersonator['account'] ?? $account, $batchCode, $today, $account, $account]);
			$total = $stmt->rowCount();
			$noticeType = 'success';
			$notice = "已取消長期訂位 {$total} 筆。";
			writeLog($pdo, $batch['account'], 'longterm_cancel', "{$batch['seat_no']} {$total} 筆" . ($batch['account'] !== $account ? ' (管理員代訂取消)' : ($impersonator ? ' (管理員代操作)' : '')));
			if ($batch['account'] !== $account) writeLog($pdo, $account, 'longterm_cancel', "{$batch['seat_no']} {$total} 筆 (代 {$batch['account']} 取消)");
			if ($impersonator) writeLog($pdo, $impersonator['account'], 'longterm_cancel', "{$batch['seat_no']} {$total} 筆 (切換成 {$account} 取消)");
		}
		setNotice($notice, $noticeType ?? 'danger');
		redirect('longterm');
	}
}

// 可選座位清單
$seats = $pdo->query("SELECT seat_no FROM seats WHERE cell_type = '" . SEAT . "' AND status <> '" . SEAT_DISABLED . "' ORDER BY seat_no")->fetchAll(PDO::FETCH_COLUMN);

// 我的長期訂位批次（含管理員代訂出去的）
$stmt = $pdo->prepare('SELECT batch_code, account, seat_no, MIN(book_date) AS start_date, MAX(book_date) AS end_date, COUNT(*) AS total,
	GROUP_CONCAT(DISTINCT slot ORDER BY slot) AS slots
	FROM bookings WHERE batch_code IS NOT NULL AND cancelled_at IS NULL AND book_date >= ? AND (account = ? OR create_by = ?)
	GROUP BY batch_code, account, seat_no ORDER BY start_date, batch_code');
$stmt->execute([$today, $account, $account]);
$batches = $stmt->fetchAll();
?>
<div class="d-flex align-items-center mb-3">
	<h5 class="mb-0 fw-bold"><i class="bi bi-calendar3-week me-2"></i>長期訂位</h5>
</div>
<?php showNotice(); ?>
<?php if (!$longtermEnabled): ?>
<div class="alert alert-warning">長期訂位功能尚未開放。</div>
<?php elseif (!$isAdmin && (!$isActive || $suspendedUntil !== null)): ?>
<?php ($isActive)? showNotice("停權中，停權到 {$suspendedUntil}，不能長期訂位。", 'danger') : showNotice('帳號停用中，不能長期訂位。', 'warning'); ?>
<?php else: ?>
<div class="card mb-3">
	<div class="card-header fw-bold">新增長期訂位</div>
	<div class="card-body">
		<form method="post">
			<input type="hidden" name="action" value="longterm_book">
			<?php if ($isAdmin): ?>
			<div class="mb-3">
				<label class="form-label">代學生訂位（學號或班級座號，空白為自己）</label>
				<input class="form-control" name="proxy" maxlength="6">
			</div>
			<?php endif; ?>
			<div class="row g-2 mb-3">
				<div class="col-6"><label class="form-label">開始日期</label><input type="date" class="form-control" name="start_date" value="<?= e($today) ?>" min="<?= e($today) ?>" required></div>
				<div class="col-6"><label class="form-label">結束日期</label><input type="date" class="form-control" name="end_date" value="<?= e($today) ?>" min="<?= e($today) ?>" required></div>
			</div>
			<div class="mb-3">
				<label class="form-label">座位</label>
				<input class="form-control" name="seat_no" list="seatList" required placeholder="例如 B01">
				<datalist id="seatList">
				<?php foreach ($seats as $seatNo): ?><option value="<?= e($seatNo) ?>"><?php endforeach; ?>
				</datalist>
			</div>
			<div class="mb-3">
				<label class="form-label">一週內的時段</label>
				<div class="table-responsive">
				<table class="table table-bordered text-center align-middle mb-0">
					<thead><tr><th></th><?php foreach (WEEKDAY_NAMES as $weekday => $name): ?><th>週<?= e($name) ?></th><?php endforeach; ?></tr></thead>
					<tbody>
					<?php foreach (SLOTS as $slot => $info): ?>
					<tr><th><?= e($info['name']) ?></th>
					<?php foreach (WEEKDAY_NAMES as $weekday => $name): ?>
						<td><input class="form-check-input" type="checkbox" name="pattern[]" value="<?= $weekday ?>-<?= e($slot) ?>"></td>
					<?php endforeach; ?>
					</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			</div>
			<div class="d-flex"><button class="btn btn-info ms-auto">確定要長期訂位</button></div>
		</form>
	</div>
</div>
<?php endif; ?>
<div class="card mb-3">
	<div class="card-header fw-bold">我的長期訂位</div>
	<div class="card-body p-0">
	<?php if (!$batches): ?>
		<div class="p-3 text-muted">目前沒有未來的長期訂位。</div>
	<?php else: ?>
		<div class="table-responsive">
		<table class="table table-striped text-nowrap align-middle mb-0">
			<thead><tr><th>帳號</th><th>座位</th><th>區間</th><th>時段</th><th>筆數</th><th>功能</th></tr></thead>
			<tbody>
			<?php foreach ($batches as $batch): ?>
			<tr>
				<td><?= e($batch['account']) ?></td>
				<td><span class="badge text-bg-primary"><?= e($batch['seat_no']) ?></span></td>
				<td><?= e($batch['start_date']) ?>～<?= e($batch['end_date']) ?></td>
				<td><?= e(implode('、', array_map(fn($slot) => $slotNames[$slot], explode(',', $batch['slots'])))) ?></td>
				<td><?= (int) $batch['total'] ?></td>
				<td>
					<form method="post" onsubmit="return confirmSubmit(this, '確定取消這批未來的長期訂位？')">
						<input type="hidden" name="action" value="longterm_cancel">
						<input type="hidden" name="batch_code" value="<?= e($batch['batch_code']) ?>">
						<button class="btn btn-sm btn-outline-danger">整批取消</button>
					</form>
				</td>
			</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
	<?php endif; ?>
	</div>
</div>
