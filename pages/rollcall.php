<?php
$date = validDate($_GET['date'] ?? '') ? $_GET['date'] : $today;
$slotNames = array_map(fn($slot) => $slot['name'], SLOTS);
$slot = isset(SLOTS[$_GET['slot'] ?? '']) ? $_GET['slot'] : ($nowTime < $db->setting('slot_end_am', SLOTS[SLOT_AM]['end']) ? SLOT_AM : ($nowTime < $db->setting('slot_end_pm', SLOTS[SLOT_PM]['end']) ? SLOT_PM : SLOT_NT));
$rooms = $pdo->query('SELECT code, name FROM rooms WHERE is_active = 1 ORDER BY code')->fetchAll();
$room = (string) ($_GET['room'] ?? '');
if (!in_array($room, array_column($rooms, 'code'), true)) $room = $rooms[0]['code'] ?? '';
$rules = $pdo->query('SELECT * FROM violation_rules WHERE is_active = 1 ORDER BY id')->fetchAll();
$defaultRule = null;
foreach ($rules as $rule) {
	if ($rule['title'] === '點名時未在座位') $defaultRule = $rule;
}
$error = '';

function ruleById($rules, $id) {
	foreach ($rules as $rule) {
		if ((int) $rule['id'] === (int) $id) return $rule;
	}
	return null;
}

function seatExists($pdo, $seatNo) {
	$stmt = $pdo->prepare('SELECT COUNT(*) FROM seats WHERE seat_no = ? AND cell_type = ?');
	$stmt->execute([$seatNo, SEAT]);
	return (int) $stmt->fetchColumn() > 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	$postDate = validDate($_POST['date'] ?? '') ? $_POST['date'] : $date;
	$postSlot = isset(SLOTS[$_POST['slot'] ?? '']) ? $_POST['slot'] : $slot;
	$postRoom = (string) ($_POST['room'] ?? $room);
	if ($action === 'save_rollcall') {
		$rule = ruleById($rules, $_POST['rule_id'] ?? 0) ?? $defaultRule;
		$absent = array_values(array_unique(array_map('strval', $_POST['absent'] ?? [])));
		if (!in_array($postRoom, array_column($rooms, 'code'), true)) {
			$error = '場館資料不正確。';
		} elseif ($rule === null) {
			$error = '請先在違規管理建立違規規則。';
		} else {
			$stmt = $pdo->prepare('SELECT account, seat_no FROM bookings WHERE book_date = ? AND slot = ? AND cancelled_at IS NULL AND seat_no LIKE ?');
			$stmt->execute([$postDate, $postSlot, "{$postRoom}%"]);
			$booked = [];
			foreach ($stmt->fetchAll() as $b) $booked[$b['seat_no']] = $b['account'];
			$absent = array_values(array_filter($absent, fn($seatNo) => isset($booked[$seatNo])));
			$stmt = $pdo->prepare('SELECT id, seat_no, executed_at FROM violations WHERE vio_date = ? AND slot = ? AND seat_no LIKE ? AND source = ? AND cleared_at IS NULL');
			$stmt->execute([$postDate, $postSlot, "{$postRoom}%", 'rollcall']);
			$existing = [];
			foreach ($stmt->fetchAll() as $v) $existing[$v['seat_no']][] = $v;
			$added = 0;
			$cancelled = 0;
			foreach ($absent as $seatNo) {
				if (!isset($booked[$seatNo]) || isset($existing[$seatNo])) continue;
				$stmt = $pdo->prepare('INSERT INTO violations (account, seat_no, vio_date, slot, vio_rule, source, points, suspend_days, cancel_days, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
				$stmt->execute([$booked[$seatNo], $seatNo, $postDate, $postSlot, $rule['title'], 'rollcall', $rule['points'], $rule['suspend_days'], $rule['cancel_days'], $currentUser['account']]);
				$added++;
			}
			foreach ($existing as $seatNo => $list) {
				if (in_array($seatNo, $absent, true)) continue;
				foreach ($list as $v) {
					if ($v['executed_at'] !== null) continue;
					$stmt = $pdo->prepare('UPDATE violations SET cleared_by = ?, cleared_at = NOW(), clear_reason = ? WHERE id = ?');
					$stmt->execute([$currentUser['account'], '點名改回出席', $v['id']]);
					$cancelled++;
				}
			}
			writeLog($pdo, $currentUser['account'], 'rollcall', "{$postDate} {$slotNames[$postSlot]} {$postRoom}館 缺席 " . count($absent) . " 人，新增違規 {$added} 筆，取消 {$cancelled} 筆");
			setNotice("點名儲存完成：缺席 " . count($absent) . " 人，新增違規 {$added} 筆，改回出席取消 {$cancelled} 筆。");
			redirect("rollcall?date={$postDate}&slot={$postSlot}&room={$postRoom}");
		}
	} elseif ($action === 'add_violation') {
		$account = trimStr($_POST, 'account');
		$rule = ruleById($rules, $_POST['rule_id'] ?? 0);
		$seatNo = strtoupper(trimStr($_POST, 'seat_no'));
		if (preg_match('/^\d{5}$/', $account)) {
			$stmt = $pdo->prepare('SELECT account FROM users WHERE cls_no = ?');
			$stmt->execute([$account]);
			$account = (string) ($stmt->fetchColumn() ?: '');
		}
		$stmt = $pdo->prepare('SELECT account FROM users WHERE account = ?');
		$stmt->execute([$account]);
		if ($stmt->fetch() === false) {
			$error = '找不到這個帳號。';
		} elseif ($seatNo !== '' && !seatExists($pdo, $seatNo)) {
			$error = "座位 {$seatNo} 不存在，請確認後再登記。";
		} elseif ($rule === null) {
			$error = '請選擇違規規則。';
		} else {
			$stmt = $pdo->prepare('INSERT INTO violations (account, seat_no, vio_date, slot, vio_rule, points, suspend_days, cancel_days, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
			$stmt->execute([$account, $seatNo === '' ? null : $seatNo, $postDate, $postSlot, $rule['title'], $rule['points'], $rule['suspend_days'], $rule['cancel_days'], $currentUser['account']]);
			writeLog($pdo, $currentUser['account'], 'violation', "{$account} {$rule['title']} {$postDate} {$slotNames[$postSlot]} {$seatNo}");
			setNotice("已登記 {$account}「{$rule['title']}」。");
			redirect("rollcall?date={$postDate}&slot={$postSlot}&room={$postRoom}");
		}
	}
}

$cells = [];
$gridCols = [];
if ($room !== '') {
	$stmt = $pdo->prepare('SELECT * FROM seats WHERE room = ? ORDER BY row_no, col_no');
	$stmt->execute([$room]);
	$cells = $stmt->fetchAll();
	$colIsSeat = [];
	foreach ($cells as $cell) if ($cell['cell_type'] === SEAT) $colIsSeat[$cell['col_no']] = true;
	$maxCol = $cells === [] ? 0 : max(array_column($cells, 'col_no'));
	for ($col = 1; $col <= $maxCol; $col++) $gridCols[] = isset($colIsSeat[$col]) ? 'minmax(3rem, 4rem)' : 'minmax(0.75rem, 1.5rem)';
}
$stmt = $pdo->prepare('SELECT b.seat_no, b.account, u.name, u.cls_no FROM bookings b JOIN users u ON u.account = b.account WHERE b.book_date = ? AND b.slot = ? AND b.cancelled_at IS NULL AND b.seat_no LIKE ? ORDER BY b.seat_no');
$stmt->execute([$date, $slot, "{$room}%"]);
$bookings = $stmt->fetchAll();
$bookedBySeat = [];
foreach ($bookings as $b) $bookedBySeat[$b['seat_no']] = $b;
$stmt = $pdo->prepare('SELECT DISTINCT seat_no FROM violations WHERE vio_date = ? AND slot = ? AND seat_no LIKE ? AND source = ? AND cleared_at IS NULL');
$stmt->execute([$date, $slot, "{$room}%", 'rollcall']);
$absentSeats = array_filter(array_column($stmt->fetchAll(), 'seat_no'), fn($seatNo) => isset($bookedBySeat[$seatNo]));
$seatList = $pdo->query("SELECT seat_no FROM seats WHERE cell_type = '" . SEAT . "' AND seat_no IS NOT NULL ORDER BY seat_no")->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="card mb-3">
	<div class="card-header d-flex align-items-center">
		<span class="fw-bold">現場點名</span>
		<button type="button" class="btn btn-danger ms-auto" data-bs-toggle="modal" data-bs-target="#manualVioModal">新增違規</button>
	</div>
	<div class="card-body p-0">
<?php showNotice(); ?>
<?php showNotice($error, 'danger'); ?>

<form method="get" class="d-flex flex-wrap align-items-end gap-2 p-3 pb-0">
	<div>
		<label class="form-label mb-1" for="dateInput">日期</label>
		<input type="date" class="form-control" id="dateInput" name="date" value="<?= e($date) ?>" onchange="this.form.submit()">
	</div>
	<div>
		<label class="form-label mb-1">時段</label>
		<div class="btn-group d-block" role="group">
			<?php foreach ($slotNames as $s => $slotName): ?>
			<a class="btn btn-<?= $s === $slot ? 'primary' : 'outline-primary' ?>" href="rollcall?date=<?= e($date) ?>&slot=<?= $s ?>&room=<?= e($room) ?>"><?= $slotName ?></a>
			<?php endforeach; ?>
		</div>
	</div>
	<div>
		<label class="form-label mb-1" for="absentRule">缺席預設違規規則</label>
		<select class="form-select" id="absentRule" name="rule_id" form="rollcallForm">
			<?php foreach ($rules as $rule): ?>
			<option value="<?= $rule['id'] ?>" <?= $defaultRule !== null && $rule['id'] === $defaultRule['id'] ? 'selected' : '' ?>><?= e($rule['title']) ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<input type="hidden" name="slot" value="<?= e($slot) ?>">
	<input type="hidden" name="room" value="<?= e($room) ?>">
</form>

<ul class="nav nav-tabs px-3 pt-3">
	<?php foreach ($rooms as $r): ?>
	<li class="nav-item"><a class="nav-link <?= $r['code'] === $room ? 'active' : '' ?>" href="rollcall?date=<?= e($date) ?>&slot=<?= e($slot) ?>&room=<?= e($r['code']) ?>"><?= e($r['name']) ?></a></li>
	<?php endforeach; ?>
</ul>

<form method="post" id="rollcallForm">
	<input type="hidden" name="action" value="save_rollcall">
	<input type="hidden" name="date" value="<?= e($date) ?>">
	<input type="hidden" name="slot" value="<?= e($slot) ?>">
	<input type="hidden" name="room" value="<?= e($room) ?>">
	<ul class="nav nav-pills px-3 pt-3" role="tablist">
		<li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#view-seat" type="button">座位表</button></li>
		<li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#view-list" type="button">列表</button></li>
	</ul>
	<div class="tab-content">
		<div class="tab-pane fade show active p-3 pb-0" id="view-seat">
			<p class="small m-2 mt-0"><span class="badge text-bg-success">出席</span> <span class="badge text-bg-danger">缺席</span> <span class="text-muted">點座位切換出席／缺席；登記違規請用列表或右上角新增違規</span></p>
			<div class="overflow-auto d-grid seat-grid-wrap">
				<style>.seat-grid { grid-template-columns: <?= e(implode(' ', $gridCols)) ?>; }</style>
				<div class="d-grid gap-1 seat-grid">
				<?php foreach ($cells as $cell): ?>
				<?php if ($cell['cell_type'] !== SEAT): ?>
					<span class="text-muted text-center small align-self-center"><?= $cell['cell_type'] === AISLE ? '' : e($cell['cell_type']) ?></span>
				<?php else: ?>
					<?php $seatNo = $cell['seat_no']; $b = $bookedBySeat[$seatNo] ?? null; $isAbsent = in_array($seatNo, $absentSeats, true); ?>
					<button type="button" class="btn px-0 seat-btn rollcall-seat btn-<?= $b === null ? 'light border' : ($isAbsent ? 'danger' : 'success') ?>"
						data-seat="<?= e($seatNo) ?>" data-account="<?= e($b['account'] ?? '') ?>" data-name="<?= e($b['name'] ?? '') ?>"
						<?= $b === null ? 'disabled' : '' ?> title="<?= e($b ? "{$b['cls_no']} {$b['name']}" : '') ?>"><?= e($seatNo) ?></button>
					<?php if ($b !== null): ?>
					<input type="checkbox" class="d-none absent-check" name="absent[]" value="<?= e($seatNo) ?>" <?= $isAbsent ? 'checked' : '' ?>>
					<?php endif; ?>
				<?php endif; ?>
				<?php endforeach; ?>
				</div>
			</div>
		</div>
		<div class="tab-pane fade" id="view-list">
			<?php if ($bookings === []): ?>
			<p class="text-muted p-3 mb-0">這個時段沒有人訂位。</p>
			<?php else: ?>
			<p class="small m-3 mb-0"><span class="badge text-bg-success">出席</span> <span class="badge text-bg-danger">缺席</span> <span class="text-muted">點列切換出席／缺席；右側按鈕登記違規</span></p>
			<table class="table table-sm table-striped align-middle text-nowrap mb-0">
				<thead><tr><th><?= join('</th><th>', ['座位', '學號', '班級座號', '姓名', '狀態', '功能']) ?></th></tr></thead>
				<tbody>
				<?php foreach ($bookings as $b): ?>
				<?php $isAbsent = in_array($b['seat_no'], $absentSeats, true); ?>
				<tr class="rollcall-row" data-seat="<?= e($b['seat_no']) ?>" data-account="<?= e($b['account']) ?>" data-name="<?= e($b['name']) ?>" role="button">
					<td><span class="badge text-bg-primary"><?= e($b['seat_no']) ?></span></td>
					<td><?= e($b['account']) ?></td>
					<td><?= e($b['cls_no'] ?? '—') ?></td>
					<td><?= e($b['name']) ?></td>
					<td><span class="badge absent-badge text-bg-<?= $isAbsent ? 'danger' : 'success' ?>"><?= $isAbsent ? '缺席' : '出席' ?></span></td>
					<td><button type="button" class="btn btn-sm btn-outline-danger vio-btn" data-seat="<?= e($b['seat_no']) ?>" data-account="<?= e($b['account']) ?>" data-name="<?= e($b['name']) ?>">登記違規</button></td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>
	</div>
</form>
	</div>
	<div class="card-footer d-flex align-items-center">
		<span class="text-muted">應到 <?= count($bookings) ?> 人，出席 <span id="presentCount"><?= count($bookings) - count($absentSeats) ?></span> 人，缺席 <span id="absentCount"><?= count($absentSeats) ?></span> 人</span>
		<button type="submit" class="btn btn-primary ms-auto" form="rollcallForm">儲存點名</button>
	</div>
</div>

<div class="modal fade" id="manualVioModal" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post">
				<input type="hidden" name="action" value="add_violation">
				<input type="hidden" name="date" value="<?= e($date) ?>">
				<input type="hidden" name="slot" value="<?= e($slot) ?>">
				<input type="hidden" name="room" value="<?= e($room) ?>">
				<div class="modal-header">
					<h5 class="modal-title fw-bold">手動登記違規</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
				</div>
				<div class="modal-body">
					<div class="mb-2"><label class="form-label mb-1">學號或班級座號</label>
						<input class="form-control" name="account" required placeholder="學號6碼或班級座號5碼"></div>
					<div class="mb-2"><label class="form-label mb-1">座位（選填）</label>
						<input class="form-control" name="seat_no" list="seatList" oninput="setCustomValidity(value === '' || Array.from(queryAll('#seatList option')).some(x => x.value === value)? '' : '請從清單選擇座位')">
						<datalist id="seatList"><?php foreach ($seatList as $sn): ?><option value="<?= e($sn) ?>"><?php endforeach; ?></datalist></div>
					<div>
						<label class="form-label mb-1">違規規則</label>
						<select class="form-select" name="rule_id" required>
							<?php foreach ($rules as $rule): ?>
							<option value="<?= $rule['id'] ?>"><?= e($rule['title']) ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
					<button type="submit" class="btn btn-danger">登記</button>
				</div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="vioModal" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post">
				<input type="hidden" name="action" value="add_violation">
				<input type="hidden" name="date" value="<?= e($date) ?>">
				<input type="hidden" name="slot" value="<?= e($slot) ?>">
				<input type="hidden" name="room" value="<?= e($room) ?>">
				<input type="hidden" name="account" id="vioAccount">
				<input type="hidden" name="seat_no" id="vioSeat">
				<div class="modal-header">
					<h5 class="modal-title fw-bold" id="vioTitle">登記違規</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
				</div>
				<div class="modal-body">
					<label class="form-label mb-1">違規規則</label>
					<select class="form-select" name="rule_id" required>
						<?php foreach ($rules as $rule): ?>
						<option value="<?= $rule['id'] ?>"><?= e($rule['title']) ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
					<button type="submit" class="btn btn-danger">登記</button>
				</div>
			</form>
		</div>
	</div>
</div>
<script>
function syncAbsent(seat) {
	const check = queryOne(`.absent-check[value="${seat}"]`);
	if (!check) return;
	const absent = check.checked;
	const btn = queryOne(`.rollcall-seat[data-seat="${seat}"]`);
	if (btn) btn.className = btn.className.replace(/btn-(success|danger)/, absent ? 'btn-danger' : 'btn-success');
	const row = queryOne(`.rollcall-row[data-seat="${seat}"] .absent-badge`);
	if (row) {
		row.className = `badge absent-badge text-bg-${absent ? 'danger' : 'success'}`;
		row.textContent = absent ? '缺席' : '出席';
	}
	const absentTotal = queryAll('.absent-check:checked').length;
	getElm('absentCount').textContent = absentTotal;
	getElm('presentCount').textContent = <?= count($bookings) ?> - absentTotal;
}
function toggleAbsent(seat) {
	const check = queryOne(`.absent-check[value="${seat}"]`);
	if (!check) return;
	check.checked = !check.checked;
	syncAbsent(seat);
}
function openVio(el) {
	getElm('vioAccount').value = el.dataset.account;
	getElm('vioSeat').value = el.dataset.seat;
	getElm('vioTitle').textContent = `登記違規：${el.dataset.seat} ${el.dataset.name}`;
	showModal('vioModal');
}
queryAll('.rollcall-seat, .rollcall-row').forEach(el => {
	el.addEventListener('click', () => toggleAbsent(el.dataset.seat));
});
queryAll('.vio-btn').forEach(el => {
	el.addEventListener('click', e => { e.stopPropagation(); openVio(el); });
});
</script>
