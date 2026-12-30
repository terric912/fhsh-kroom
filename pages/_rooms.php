<?php
$cellTypes = CELL_TYPES;
$seatStatus = SEAT_STATUS;

$slotNames = array_map(fn($slot) => $slot['short'], SLOTS);
$error = '';

// 表單狀態：編輯哪一組區間、哪些開關是開的。存檔失敗時用送出的值重畫。
$origStart = '';
$origEnd = '';
$editStart = '';
$editEnd = '';
$openSet = [];
$readonly = false;

// 特例表單狀態
$excIds = '';
$excRooms = [];
$excStart = '';
$excEnd = '';
$excStates = array_fill_keys(array_keys(SLOTS), 'none');
$excReason = '';
$excError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	if ($action === 'add_room') {
		$name = trimStr($_POST, 'name');
		$codes = $pdo->query('SELECT code FROM rooms')->fetchAll(PDO::FETCH_COLUMN);
		$code = '';
		foreach (range('A', 'Z') as $letter) {
			if (!in_array($letter, $codes, true)) {
				$code = $letter;
				break;
			}
		}
		if ($name === '') {
			$error = '場館名稱不能空白。';
		} elseif ($code === '') {
			$error = '場館已達 26 間上限。';
		} else {
			$pdo->beginTransaction();
			$stmt = $pdo->prepare('INSERT INTO rooms (code, name, is_active) VALUES (?, ?, 1)');
			$stmt->execute([$code, $name]);
			// 已存在的區間也要有這間的規則列，預設全關，之後在開關表打開
			$intervals = $pdo->query('SELECT DISTINCT start_date, end_date FROM room_rules')->fetchAll();
			$stmt = $pdo->prepare('INSERT INTO room_rules (start_date, end_date, room, weekday, slot, is_open) VALUES (?, ?, ?, ?, ?, 0)');
			foreach ($intervals as $interval) {
				for ($weekday = 0; $weekday <= 6; $weekday++) {
					foreach ($slotNames as $slot => $slotName) {
						$stmt->execute([$interval['start_date'], $interval['end_date'], $code, $weekday, $slot]);
					}
				}
			}
			$pdo->commit();
			writeLog($pdo, $currentUser['account'], 'add_room', "#{$code}:{$name}");
			redirect('_rooms');
		}
	} elseif ($action === 'save_room') {
		$code = (string) ($_POST['code'] ?? '');
		$name = trimStr($_POST, 'name');
		if ($name === '') {
			$error = '場館名稱不能空白。';
		} else {
			$stmt = $pdo->prepare('UPDATE rooms SET name = ?, is_active = ? WHERE code = ?');
			$stmt->execute([$name, isset($_POST['is_active']) ? 1 : 0, $code]);
			writeLog($pdo, $currentUser['account'], 'edit_room', "#{$code}:{$name}");
			redirect('_rooms');
		}
	} elseif ($action === 'delete_room') {
		$code = (string) ($_POST['code'] ?? '');
		$name = trimStr($_POST, 'name');
		$stmt = $pdo->prepare('SELECT name FROM rooms WHERE code = ?');
		$stmt->execute([$code]);
		$roomName = $stmt->fetchColumn();
		if ($roomName === false || $name !== $roomName) {
			$error = '場館名稱不正確，未刪除。';
		} else {
			$pdo->beginTransaction();
			$stmt = $pdo->prepare('DELETE FROM room_rules WHERE room = ?');
			$stmt->execute([$code]);
			$stmt = $pdo->prepare("UPDATE room_exceptions SET room = REPLACE(room, ?, '') WHERE room LIKE ?");
			$stmt->execute([$code, '%' . $code . '%']);
			$pdo->exec("DELETE FROM room_exceptions WHERE room = ''");
			$stmt = $pdo->prepare('DELETE FROM rooms WHERE code = ?');
			$stmt->execute([$code]);
			$stmt = $pdo->prepare('DELETE FROM seats WHERE room = ?');
			$stmt->execute([$code]);
			$stmt = $pdo->prepare('DELETE FROM bookings WHERE seat_no LIKE ?');
			$stmt->execute([$code . '%']);
			$stmt = $pdo->prepare('DELETE FROM violations WHERE seat_no LIKE ?');
			$stmt->execute([$code . '%']);
			$pdo->commit();
			writeLog($pdo, $currentUser['account'], 'delete_room', "#{$code}:{$roomName}");
			redirect('_rooms');
		}
	} elseif ($action === 'save_seats') {
		$code = (string) ($_POST['code'] ?? '');
		$rows = (int) ($_POST['rows'] ?? 0);
		$cols = (int) ($_POST['cols'] ?? 0);
		$cells = json_decode((string) ($_POST['cells'] ?? ''), true);
		$stmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE code = ?');
		$stmt->execute([$code]);
		if (!$stmt->fetchColumn() || $rows < 1 || $rows > 30 || $cols < 1 || $cols > 30 || !is_array($cells) || count($cells) !== $rows * $cols) {
			$error = '座位配置資料不正確，未儲存。';
		} else {
			// 原座位格的編號、狀態保留；改成非座位就消失
			$old = [];
			$stmt = $pdo->prepare('SELECT row_no, col_no, seat_no, status FROM seats WHERE room = ?');
			$stmt->execute([$code]);
			foreach ($stmt->fetchAll() as $cell) {
				$old[$cell['row_no'] . '|' . $cell['col_no']] = $cell;
			}
			$pdo->beginTransaction();
			$stmt = $pdo->prepare('DELETE FROM seats WHERE room = ?');
			$stmt->execute([$code]);
			$stmt = $pdo->prepare('INSERT INTO seats (room, row_no, col_no, cell_type, seat_no, status) VALUES (?, ?, ?, ?, ?, ?)');
			$seen = [];
			foreach ($cells as $i => $cell) {
				$row = intdiv($i, $cols) + 1;
				$col = $i % $cols + 1;
				$type = is_array($cell) ? (string) ($cell[0] ?? AISLE) : AISLE;
				if (!isset($cellTypes[$type])) $type = AISLE;
				$number = $type === SEAT && is_array($cell) ? (int) ($cell[1] ?? 0) : 0;
				$seatNo = $number > 0 && !isset($seen[$number]) ? $code . str_pad($number, 2, '0', STR_PAD_LEFT) : null;
				if ($seatNo !== null) $seen[$number] = true;
				$status = $type === SEAT && is_array($cell) && isset($seatStatus[$cell[2] ?? '']) ? $cell[2] : SEAT_AVAILABLE;
				$stmt->execute([$code, $row, $col, $type, $seatNo, $type === SEAT ? $status : null]);
			}
			$pdo->commit();
			writeLog($pdo, $currentUser['account'], 'save_seats', "#{$code}館 {$rows}x{$cols}");
			redirect('_rooms');
		}
	} elseif ($action === 'delete_interval') {
		$start = (string) ($_POST['start'] ?? '');
		$end = (string) ($_POST['end'] ?? '');
		if ($start <= $today && $today <= $end) {
			$error = '進行中的區間不能刪除。';
		} else {
			$stmt = $pdo->prepare('DELETE FROM room_rules WHERE start_date = ? AND end_date = ?');
			$stmt->execute([$start, $end]);
			if ($stmt->rowCount() > 0) writeLog($pdo, $currentUser['account'], 'delete_room_rules', "{$start}～{$end}");
			redirect('_rooms');
		}
	} elseif ($action === 'save_rules') {
		$origStart = (string) ($_POST['orig_start'] ?? '');
		$origEnd = (string) ($_POST['orig_end'] ?? '');
		$editStart = (string) ($_POST['start'] ?? '');
		$editEnd = (string) ($_POST['end'] ?? '');
		foreach ((array) ($_POST['open'] ?? []) as $code => $weekdays) {
			foreach ((array) $weekdays as $weekday => $slots) {
				foreach ((array) $slots as $slot => $value) {
					$openSet[$code . '|' . $weekday . '|' . $slot] = true;
				}
			}
		}
		if (!validDate($editStart) || !validDate($editEnd) || $editStart > $editEnd) {
			$error = '區間日期不正確。';
		} elseif ($origEnd !== '' && $origEnd < $today) {
			$error = '過期區間不能修改，只能複製或刪除。';
			$readonly = true;
		} else {
			// 區間不能重疊（自己那組不算）
			$stmt = $pdo->query('SELECT DISTINCT start_date, end_date FROM room_rules');
			foreach ($stmt->fetchAll() as $interval) {
				if ($interval['start_date'] === $origStart && $interval['end_date'] === $origEnd) continue;
				if ($editStart <= $interval['end_date'] && $interval['start_date'] <= $editEnd) {
					$error = '與區間 ' . $interval['start_date'] . '～' . $interval['end_date'] . ' 重疊。';
					break;
				}
			}
		}
		if ($error === '') {
			$rooms = $pdo->query('SELECT code FROM rooms ORDER BY code')->fetchAll(PDO::FETCH_COLUMN);
			$pdo->beginTransaction();
			if ($origStart !== '') {
				$stmt = $pdo->prepare('DELETE FROM room_rules WHERE start_date = ? AND end_date = ?');
				$stmt->execute([$origStart, $origEnd]);
			}
			$stmt = $pdo->prepare('INSERT INTO room_rules (start_date, end_date, room, weekday, slot, is_open) VALUES (?, ?, ?, ?, ?, ?)');
			foreach ($rooms as $code) {
				for ($weekday = 0; $weekday <= 6; $weekday++) {
					foreach ($slotNames as $slot => $slotName) {
						$stmt->execute([$editStart, $editEnd, $code, $weekday, $slot, isset($openSet[$code . '|' . $weekday . '|' . $slot]) ? 1 : 0]);
					}
				}
			}
			$pdo->commit();
			writeLog($pdo, $currentUser['account'], $origStart === '' ? 'add_room_rules' : 'edit_room_rules', "{$editStart}～{$editEnd}");
			redirect('_rooms?start=' . $editStart . '&end=' . $editEnd);
		}
	} elseif ($action === 'save_exception') {
		$excIds = (string) ($_POST['ids'] ?? '');
		$excRooms = array_values(array_filter((array) ($_POST['exc_rooms'] ?? []), 'is_string'));
		$excStart = (string) ($_POST['exc_start'] ?? '');
		$excEnd = (string) ($_POST['exc_end'] ?? '');
		foreach ($slotNames as $slot => $slotName) {
			$state = (string) ($_POST['exc_state_' . $slot] ?? 'none');
			$excStates[$slot] = in_array($state, ['open', 'close'], true) ? $state : 'none';
		}
		$excReason = trimStr($_POST, 'exc_reason');
		$codes = $pdo->query('SELECT code FROM rooms ORDER BY code')->fetchAll(PDO::FETCH_COLUMN);
		$excRooms = array_values(array_intersect($codes, $excRooms));
		if (!$excRooms) {
			$excError = '請至少選一間場館。';
		} elseif (!validDate($excStart) || !validDate($excEnd) || $excStart > $excEnd) {
			$excError = '特例日期不正確。';
		} elseif (!array_filter($excStates, fn($state) => $state !== 'none')) {
			$excError = '請至少設定一個時段。';
		} else {
			$pdo->beginTransaction();
			$ids = array_filter(array_map('intval', explode(',', $excIds)));
			if ($ids) {
				$stmt = $pdo->prepare('DELETE FROM room_exceptions WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
				$stmt->execute($ids);
			}
			$stmt = $pdo->prepare('INSERT INTO room_exceptions (start_date, end_date, room, slot, is_open, reason) VALUES (?, ?, ?, ?, ?, ?)');
			foreach ($excStates as $slot => $state) {
				if ($state === 'none') continue;
				$stmt->execute([$excStart, $excEnd, implode('', $excRooms), $slot, $state === 'open' ? 1 : 0, $excReason === '' ? null : $excReason]);
			}
			$pdo->commit();
			writeLog($pdo, $currentUser['account'], $excIds === '' ? 'add_exception' : 'edit_exception', implode('', $excRooms) . " {$excStart}～{$excEnd}");
			redirect('_rooms#exceptions');
		}
	} elseif ($action === 'delete_exception') {
		$ids = array_filter(array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
		if ($ids) {
			$stmt = $pdo->prepare('DELETE FROM room_exceptions WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
			$stmt->execute($ids);
			writeLog($pdo, $currentUser['account'], 'delete_exception', '#' . implode('、#', $ids));
		}
		redirect('_rooms#exceptions');
	}
}

$seatData = [];
$seatCounts = [];
foreach ($pdo->query('SELECT room, row_no, col_no, cell_type, seat_no, status FROM seats ORDER BY room, row_no, col_no')->fetchAll() as $cell) {
	$seatData[$cell['room']]['rows'] = max($seatData[$cell['room']]['rows'] ?? 0, (int) $cell['row_no']);
	$seatData[$cell['room']]['cols'] = max($seatData[$cell['room']]['cols'] ?? 0, (int) $cell['col_no']);
	$seatData[$cell['room']]['cells'][] = $cell;
	if ($cell['cell_type'] === SEAT) $seatCounts[$cell['room']] = ($seatCounts[$cell['room']] ?? 0) + 1;
}
$rooms = $pdo->query('SELECT * FROM rooms ORDER BY code')->fetchAll();
$intervals = $pdo->query('SELECT DISTINCT start_date, end_date FROM room_rules ORDER BY start_date ASC')->fetchAll();

// 特例整組：連續寫入且同日期區間、館別組合、原因的列併成一組
$exceptionGroups = [];
$lastKey = null;
foreach ($pdo->query('SELECT * FROM room_exceptions ORDER BY id ASC')->fetchAll() as $exc) {
	$key = implode('|', [$exc['start_date'], $exc['end_date'], $exc['room'], $exc['reason'] ?? '']);
	if ($key !== $lastKey) {
		$exceptionGroups[] = $exc + ['ids' => [], 'slots' => []];
		$lastKey = $key;
	}
	$exceptionGroups[count($exceptionGroups) - 1]['ids'][] = $exc['id'];
	$exceptionGroups[count($exceptionGroups) - 1]['slots'][$exc['slot']] = (bool) $exc['is_open'];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	if (isset($_GET['new'])) {
		// 新增區間，開關全關
	} elseif (isset($_GET['copyStart'], $_GET['copyEnd'])) {
		// 複製到下面表單：日期區間和開關設定都帶下來，改好日期再存檔
		$editStart = (string) $_GET['copyStart'];
		$editEnd = (string) $_GET['copyEnd'];
		$stmt = $pdo->prepare('SELECT room, weekday, slot FROM room_rules WHERE start_date = ? AND end_date = ? AND is_open = 1');
		$stmt->execute([$_GET['copyStart'], $_GET['copyEnd']]);
		foreach ($stmt->fetchAll() as $rule) {
			$openSet[$rule['room'] . '|' . $rule['weekday'] . '|' . $rule['slot']] = true;
		}
	} else {
		$selected = null;
		foreach ($intervals as $interval) {
			if (($_GET['start'] ?? '') === $interval['start_date'] && ($_GET['end'] ?? '') === $interval['end_date']) {
				$selected = $interval;
				break;
			}
		}
		if ($selected === null) {
			foreach ($intervals as $interval) {
				if ($interval['start_date'] <= $today && $today <= $interval['end_date']) {
					$selected = $interval;
					break;
				}
			}
		}
		if ($selected !== null) {
			$origStart = $editStart = $selected['start_date'];
			$origEnd = $editEnd = $selected['end_date'];
			$readonly = $editEnd < $today;
			$stmt = $pdo->prepare('SELECT room, weekday, slot FROM room_rules WHERE start_date = ? AND end_date = ? AND is_open = 1');
			$stmt->execute([$editStart, $editEnd]);
			foreach ($stmt->fetchAll() as $rule) {
				$openSet[$rule['room'] . '|' . $rule['weekday'] . '|' . $rule['slot']] = true;
			}
		}
	}
}
?>
<h1 class="h3 mb-3">場館管理</h1>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="card mb-4<?= ($rooms) ? '' : ' d-none' ?>">
	<div class="card-header fw-semibold d-flex align-items-center">基本開放規則
		<a class="btn btn-sm btn-success ms-auto" href="_rooms?new=1#rulesForm">新增區間</a>
	</div>
	<div class="card-body">
		<?php if ($intervals): ?>
		<div class="list-group mb-3">
			<?php foreach ($intervals as $interval): ?>
			<div class="list-group-item d-flex flex-wrap align-items-center gap-2<?= $interval['start_date'] === $origStart && $interval['end_date'] === $origEnd ? ' list-group-item-primary' : '' ?>">
				<span class="fw-semibold"><?= e($interval['start_date']) ?>～<?= e($interval['end_date']) ?></span>
				<?php if ($interval['end_date'] < $today): ?><span class="badge text-bg-secondary">已過期</span>
				<?php elseif ($interval['start_date'] > $today): ?><span class="badge text-bg-info">未來</span>
				<?php else: ?><span class="badge text-bg-success">進行中</span><?php endif; ?>
				<span class="ms-auto d-inline-flex gap-1">
					<a class="btn btn-sm btn-outline-primary" href="_rooms?start=<?= e($interval['start_date']) ?>&end=<?= e($interval['end_date']) ?>#rulesForm">編輯</a>
					<a class="btn btn-sm btn-outline-secondary" href="_rooms?copyStart=<?= e($interval['start_date']) ?>&copyEnd=<?= e($interval['end_date']) ?>#rulesForm">複製</a>
					<?php if (!($interval['start_date'] <= $today && $today <= $interval['end_date'])): ?>
					<form method="post" class="d-inline" onsubmit="return confirmSubmit(this, '確定刪除這組區間？')">
						<input type="hidden" name="action" value="delete_interval">
						<input type="hidden" name="start" value="<?= e($interval['start_date']) ?>">
						<input type="hidden" name="end" value="<?= e($interval['end_date']) ?>">
						<button class="btn btn-sm btn-outline-danger">刪除</button>
					</form>
					<?php endif; ?>
				</span>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
		<form method="post" id="rulesForm">
			<input type="hidden" name="action" value="save_rules">
			<input type="hidden" name="orig_start" value="<?= e($origStart) ?>">
			<input type="hidden" name="orig_end" value="<?= e($origEnd) ?>">
			<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
				<label class="form-label mb-0 fw-semibold" style="width:3rem">區間</label>
				<input class="form-control w-auto" type="date" name="start" required value="<?= e($editStart) ?>" <?= $readonly ? 'readonly' : '' ?>>
				～
				<input class="form-control w-auto" type="date" name="end" required value="<?= e($editEnd) ?>" <?= $readonly ? 'readonly' : '' ?>>
				<?php if ($readonly): ?><span class="badge text-bg-secondary">已過期，只能查看</span><?php endif; ?>
			</div>
			<div class="d-flex flex-row flex-wrap gap-3 mb-3">
			<?php foreach ($rooms as $room): ?>
			<div class="card">
				<div class="card-header fw-semibold"><span class="badge text-bg-secondary"><?= e($room['code']) ?></span> <?= e($room['name']) ?><?php if (!$room['is_active']): ?> <span class="badge text-bg-warning">停用中</span><?php endif; ?></div>
				<div class="card-body p-2">
					<table class="table table-sm align-middle w-auto mb-0 text-center">
						<thead><tr><th></th><th><?= join("</th><th>",WEEKDAY_NAMES); ?></th></tr></thead>
					<tbody>
					<?php foreach ($slotNames as $slot => $slotName): ?>
						<tr><td class="text-nowrap"><?= $slotName ?></td>
							<?php for ($weekday = 0; $weekday <= 6; $weekday++): ?>
							<td><div class="form-check form-switch mb-0">
								<input class="form-check-input" type="checkbox" name="open[<?= e($room['code']) ?>][<?= $weekday ?>][<?= $slot ?>]" value="1" <?= isset($openSet[$room['code'] . '|' . $weekday . '|' . $slot]) ? 'checked' : '' ?> <?= $readonly ? 'disabled' : '' ?>>
							</div></td>
							<?php endfor; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
					</table>
				</div>
			</div>
			<?php endforeach; ?>
			</div>
			<?php if (!$readonly): ?>
			<div class="text-end"><button class="btn btn-primary">儲存基本規則</button></div>
			<?php endif; ?>
		</form>
	</div>
</div>

<div class="card mb-4<?= $rooms ? '' : ' d-none' ?>" id="exceptions">
	<div class="card-header fw-semibold d-flex align-items-center">特例設定
		<button type="button" class="btn btn-link btn-sm text-secondary p-0 ms-2" data-bs-toggle="modal" data-bs-target="#exceptionHelp" aria-label="特例規則說明"><i class="bi bi-question-circle"></i></button>
		<button type="button" class="btn btn-sm btn-success ms-auto" onclick='openException()'>新增特例</button>
	</div>
	<div class="card-body">
		<?php if ($exceptionGroups): ?>
		<div class="list-group">
			<?php foreach ($exceptionGroups as $group): ?>
			<div class="list-group-item d-flex flex-wrap align-items-center gap-2<?= $group['end_date'] < $today ? ' text-muted' : '' ?>">
				<span class="fw-semibold"><?= e($group['start_date']) ?>～<?= e($group['end_date']) ?></span>
				<?php foreach (str_split($group['room']) as $code): ?><span class="badge text-bg-secondary"><?= e($code) ?></span><?php endforeach; ?>
				<?php foreach ($slotNames as $slot => $slotName): ?><?php if (isset($group['slots'][$slot])): ?><span class="badge <?= $group['slots'][$slot] ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $slotName ?>/<?= $group['slots'][$slot] ? '開' : '關' ?></span><?php endif; ?><?php endforeach; ?>
				<?php if ($group['reason']): ?><span class="badge text-bg-light text-muted small">原因：<?= e($group['reason']) ?></span><?php endif; ?>
				<span class="ms-auto d-inline-flex gap-1">
					<button type="button" class="btn btn-sm btn-outline-primary" onclick='openException(<?= js([
						"ids" => implode(",", $group["ids"]),
						"rooms" => str_split($group["room"]),
						"start" => $group["start_date"],
						"end" => $group["end_date"],
						"slots" => $group["slots"],
						"reason" => $group["reason"] ?? ""
					]) ?>)'>編輯</button>
					<form method="post" class="d-inline" onsubmit="return confirmSubmit(this, '確定刪除這組特例？')">
						<input type="hidden" name="action" value="delete_exception">
						<input type="hidden" name="ids" value="<?= e(implode(',', $group['ids'])) ?>">
						<button class="btn btn-sm btn-outline-danger">刪除</button>
					</form>
				</span>
			</div>
			<?php endforeach; ?>
		</div>
		<?php else: ?>
		<p class="text-muted mb-0">尚無特例時段。</p>
		<?php endif; ?>
	</div>
</div>

<div class="modal fade" id="exceptionModal" tabindex="-1" aria-labelledby="exceptionModalTitle" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title fw-bold" id="exceptionModalTitle"><?= $excIds !== '' ? '編輯特例' : '新增特例' ?></h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
			</div>
			<div class="modal-body">
				<?php if ($excError !== ''): ?><div class="alert alert-danger"><?= e($excError) ?></div><?php endif; ?>
				<form method="post" id="exceptionForm">
					<input type="hidden" name="action" value="save_exception">
					<input type="hidden" name="ids" id="excIds" value="<?= e($excIds) ?>">
					<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
						<span class="fw-semibold" style="width:3rem">場館</span>
						<?php foreach ($rooms as $room): ?>
						<input class="btn-check" type="checkbox" name="exc_rooms[]" value="<?= e($room['code']) ?>" id="excRoom_<?= e($room['code']) ?>" <?= in_array($room['code'], $excRooms, true) ? 'checked' : '' ?>>
						<label class="btn btn-sm btn-outline-secondary" for="excRoom_<?= e($room['code']) ?>"><?= e($room['code']) ?></label>
						<?php endforeach; ?>
					</div>
					<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
						<label class="form-label mb-0 fw-semibold" style="width:3rem">區間</label>
						<input class="form-control w-auto" type="date" name="exc_start" id="excStart" required value="<?= e($excStart) ?>">
						～
						<input class="form-control w-auto" type="date" name="exc_end" id="excEnd" required value="<?= e($excEnd) ?>">
					</div>
					<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
						<span class="fw-semibold" style="width:3rem">時段</span>
						<?php foreach ($slotNames as $slot => $slotName): ?>
						<span><?= $slotName ?>
							<span class="btn-group btn-group-sm ms-1" role="group">
								<input class="btn-check" type="radio" name="exc_state_<?= $slot ?>" value="open" id="excState_<?= $slot ?>_open" <?= $excStates[$slot] === 'open' ? 'checked' : '' ?>>
								<label class="btn btn-outline-success" for="excState_<?= $slot ?>_open">開</label>
								<input class="btn-check" type="radio" name="exc_state_<?= $slot ?>" value="close" id="excState_<?= $slot ?>_close" <?= $excStates[$slot] === 'close' ? 'checked' : '' ?>>
								<label class="btn btn-outline-danger" for="excState_<?= $slot ?>_close">關</label>
								<input class="btn-check" type="radio" name="exc_state_<?= $slot ?>" value="none" id="excState_<?= $slot ?>_none" <?= $excStates[$slot] === 'none' ? 'checked' : '' ?>>
								<label class="btn btn-outline-secondary" for="excState_<?= $slot ?>_none">無</label>
							</span>
						</span>
						<?php endforeach; ?>
					</div>
					<div class="d-flex flex-wrap align-items-center gap-2">
						<label class="form-label mb-0 fw-semibold" style="width:3rem" for="excReason">原因</label>
						<input class="form-control flex-grow-1 w-auto" name="exc_reason" id="excReason" maxlength="50" placeholder="管理者備註（選填）" value="<?= e($excReason) ?>">
					</div>
				</form>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
				<button class="btn btn-primary" form="exceptionForm">儲存特例</button>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="exceptionHelp" tabindex="-1" aria-labelledby="exceptionHelpTitle" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="exceptionHelpTitle">說明</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
			</div>
			<div class="modal-body">
				<p>場館開放與否的判定順序：</p>
				<ol>
					<li>有特例，依特例設定。</li>
					<li>沒特例，依基本規則。</li>
					<li>不在基本規則也沒特例，預設不開放。</li>
					<li>特例衝突時，<strong>後寫的贏</strong>。列表順序越下面越新、越優先；<br>編輯過的特例會變成最新的一組。</li>
				</ol>
				<p class="mb-0">原因只給管理者看，不會顯示給學生。</p>
			</div>
		</div>
	</div>
</div>

<div class="card mb-4">
	<div class="card-header fw-semibold d-flex flex-wrap align-items-center gap-2">
		<div class="flex-grow-1" data-bs-toggle="collapse" data-bs-target="#roomsBody">場館設定</div>
		<button type="button" class="btn btn-sm btn-success text-nowrap" onclick="addRoom()" <?= count($rooms) >= 26 ? 'disabled' : '' ?>>新增場館</button>
	</div>
	<div class="collapse<?= !$rooms ? ' show' : '' ?>" id="roomsBody">
	<div class="card-body">
		<?php if (!$rooms): ?>
		<p class="text-muted">請先新增場館。</p>
		<?php endif; ?>
		<?php foreach ($rooms as $room): ?>
		<form method="post" class="d-flex flex-wrap align-items-center gap-2 mb-2">
			<input type="hidden" name="action" value="save_room">
			<input type="hidden" name="code" value="<?= e($room['code']) ?>">
			<span class="badge text-bg-secondary"><?= e($room['code']) ?></span>
			<input class="form-control w-auto" name="name" maxlength="50" required value="<?= e($room['name']) ?>">
			<div class="form-check form-switch mb-0">
				<input class="form-check-input" type="checkbox" name="is_active" id="active_<?= e($room['code']) ?>" <?= $room['is_active'] ? 'checked' : '' ?>>
				<label class="form-check-label" for="active_<?= e($room['code']) ?>">啟用</label>
			</div>
			<span class="badge text-bg-light text-muted">座位 <?= $seatCounts[$room['code']] ?? 0 ?> 個</span>
			<button type="button" class="btn btn-sm btn-outline-secondary" onclick='openSeats(<?= js($room['code']) ?>, <?= js($room['name']) ?>)'>座位管理</button>
			<button class="btn btn-sm btn-outline-primary">儲存</button>
			<button type="submit" class="btn btn-sm btn-outline-danger" data-code="<?= e($room['code']) ?>" data-name="<?= e($room['name']) ?>" onclick="deleteRoom(this); return false">刪除</button>
		</form>
		<?php endforeach; ?>
	</div>
	</div>
</div>

<div class="modal fade" id="seatsModal" tabindex="-1" aria-labelledby="seatsModalTitle" aria-hidden="true">
	<div class="modal-dialog modal-fullscreen">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title fw-bold"><span id="seatsModalTitle">座位配置</span>
					<button type="button" class="btn btn-sm btn-outline-secondary ms-2" onclick="toggleSeatMode()" title="切換配置與管理"><i class="bi bi-tools"></i></button>
				</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
			</div>
			<div class="modal-body">
				<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
					<span class="d-none align-items-center gap-2" id="numberWrap">
						<input class="btn-check" type="radio" name="seatTool" value="編號" id="toolNumber">
						<label class="btn btn-outline-success" for="toolNumber">設定座位編號</label>
						<span class="d-none align-items-center gap-1" id="nextNoWrap">
							下一個號碼 <input class="form-control w-auto" type="number" id="nextNo" min="1" style="width:5rem">
						</span>
					</span>
					<span class="d-inline-flex align-items-center gap-1" id="sizeWrap">
						<input class="form-control w-auto" type="number" id="seatRows" min="1" max="30" style="width:5rem" aria-label="列數"> 列 ×
						<input class="form-control w-auto" type="number" id="seatCols" min="1" max="30" style="width:5rem" aria-label="欄數"> 欄
						<button type="button" class="btn btn-outline-primary" onclick="resizeSeats()">套用尺寸</button>
					</span>
					<button type="button" class="btn btn-outline-secondary" id="undoSeats" onclick="undoSeats()">復原</button>
					<span class="text-muted" id="seatCount"></span>
				</div>
				<div class="overflow-auto d-grid" style="place-items:safe center">
					<div id="seatGrid" class="d-grid gap-1" style="user-select:none"></div>
				</div>
			</div>
			<div class="modal-footer justify-content-between">
				<span class="btn-group d-none" role="group" id="statusTools">
					<?php foreach ($seatStatus as $status => [$label, $color]): ?>
					<input class="btn-check" type="radio" name="seatTool" value="<?= $status ?>" id="tool_<?= $status ?>">
					<label class="btn btn-outline-<?= $color ?>" for="tool_<?= $status ?>"><?= $label ?></label>
					<?php endforeach; ?>
				</span>
				<span class="btn-group" role="group" id="seatTools">
					<?php foreach ($cellTypes as $type => $color): ?>
					<input class="btn-check" type="radio" name="seatTool" value="<?= $type ?>" id="tool_<?= $type ?>" <?= $type === SEAT ? 'checked' : '' ?>>
					<label class="btn btn-outline-<?= $color ?>" for="tool_<?= $type ?>"><?= $type ?></label>
					<?php endforeach; ?>
				</span>
				<form method="post" id="seatsForm" onsubmit="return saveSeats(this)">
					<input type="hidden" name="action" value="save_seats">
					<input type="hidden" name="code" id="seatsCode">
					<input type="hidden" name="rows" id="seatsRows">
					<input type="hidden" name="cols" id="seatsCols">
					<input type="hidden" name="cells" id="seatsCells">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
					<button class="btn btn-primary">儲存配置</button>
				</form>
			</div>
		</div>
	</div>
</div>
<script>
function openException(data = null) {
	getElm('exceptionModalTitle').textContent = data ? '編輯特例' : '新增特例';
	getElm('excIds').value = data ? data.ids : '';
	getElm('excStart').value = data ? data.start : '';
	getElm('excEnd').value = data ? data.end : '';
	queryAll('[name="exc_rooms[]"]').forEach(box => box.checked = data ? data.rooms.includes(box.value) : false);
	for (const slot of <?= js(array_keys(SLOTS)) ?>) {
		const state = data && slot in data.slots ? (data.slots[slot] ? 'open' : 'close') : 'none';
		getElm('excState_' + slot + '_' + state).checked = true;
	}
	getElm('excReason').value = data ? data.reason : '';
	showModal('exceptionModal');
}
<?php if ($excError !== ''): ?>
document.addEventListener('DOMContentLoaded', () => {
	showModal('exceptionModal');
});
<?php endif; ?>

async function addRoom() {
	const name = await promptModal('新場館名稱（代號由系統自動給下一個英文字母）');
	if (name === null || name.trim() === '') return;
	const body = new URLSearchParams({action: 'add_room', name: name.trim()});
	await fetch('_rooms', {method: 'POST', body});
	location.reload();
}
async function deleteRoom(button) {
	const name = button.dataset.name;
	if (!await confirmModal('確定要刪除場館「' + name + '」？相關訂位資料也會被刪除喔！')) return false;
	if (await promptModal('第二次確認：請輸入場館名稱「' + name + '」才能刪除') !== name) {
		await alertModal('名稱不正確，未刪除。');
		return false;
	}
	button.form.querySelector('[name=action]').value = 'delete_room';
	button.form.submit();
	return false;
}

const SEAT = <?= js(SEAT) ?>;
const AISLE = <?= js(AISLE) ?>;
const SEAT_AVAILABLE = <?= js(SEAT_AVAILABLE) ?>;
const SEAT_DISABLED = <?= js(SEAT_DISABLED) ?>;
const SEAT_RESERVED = <?= js(SEAT_RESERVED) ?>;
const statusColors = <?= js(array_map(fn($info) => 'btn-' . $info[1], [SEAT_AVAILABLE => SEAT_COLORS[SEAT_AVAILABLE], SEAT_DISABLED => SEAT_COLORS[SEAT_DISABLED], SEAT_RESERVED => SEAT_COLORS[SEAT_RESERVED]])) ?>;
const seatData = <?= js($seatData) ?>;
let seatHistory = [];
let seatCells = [];
let seatRowCount = 0;
let seatColCount = 0;
let painting = false;
let seatMode = 'config';
let seatRoomCode = '';
let seatRoomName = '';
function toggleSeatMode() {
	seatMode = seatMode === 'config' ? 'daily' : 'config';
	getElm('nextNoWrap').classList.add('d-none');
	getElm('nextNoWrap').classList.remove('d-inline-flex');
	drawSeats();
}
function openSeats(code, name) {
	seatRoomCode = code;
	seatRoomName = name;
	getElm('seatsCode').value = code;
	const data = seatData[code];
	seatRowCount = data ? data.rows : 10;
	seatColCount = data ? data.cols : 10;
	seatCells = Array.from({length: seatRowCount * seatColCount}, () => ({type: AISLE, no: null, status: SEAT_AVAILABLE}));
	seatHistory = [];
	if (data) {
		for (const cell of data.cells) {
			const no = cell.seat_no ? parseInt(cell.seat_no.slice(1)) : null;
			seatCells[(cell.row_no - 1) * seatColCount + (cell.col_no - 1)] = {type: cell.cell_type, no: no || null, status: cell.status || SEAT_AVAILABLE};
		}
	}
	seatMode = seatCells.some(cell => cell.type === SEAT && cell.no) ? 'daily' : 'config';
	getElm('nextNo').value = Math.max(0, ...seatCells.map(cell => cell.no || 0)) + 1;
	getElm('seatRows').value = seatRowCount;
	getElm('seatCols').value = seatColCount;
	drawSeats();
	showModal('seatsModal');
}
function drawSeats() {
	const grid = getElm('seatGrid');
	const colWide = Array(seatColCount).fill(false);
	const rowWide = Array(seatRowCount).fill(false);
	seatCells.forEach((cell, i) => {
		if (cell.type === SEAT) {
			colWide[i % seatColCount] = true;
			rowWide[Math.floor(i / seatColCount)] = true;
		}
	});
	grid.style.gridTemplateColumns = colWide.map(wide => wide ? 'minmax(1rem, 3rem)' : 'minmax(0.5rem, 1.5rem)').join(' ');
	grid.style.gridTemplateRows = rowWide.map(wide => wide ? 'minmax(1rem, 3rem)' : 'minmax(0.5rem, 1.5rem)').join(' ');
	grid.innerHTML = '';
	const colors = <?= js(array_map(fn($color) => 'btn-' . $color, $cellTypes)) ?>;
	colors[AISLE] = 'btn-light text-muted';
	const numbers = seatCells.filter(cell => cell.type === SEAT && cell.no).map(cell => cell.no);
	seatCells.forEach((seat, i) => {
		const cell = document.createElement('button');
		cell.type = 'button';
		cell.className = 'btn btn-sm p-0 ' + colors[seat.type];
		if (seatMode === 'daily') {
			cell.className = seat.type === SEAT ? `btn btn-sm p-0 border ${statusColors[seat.status]}` : 'btn btn-sm p-0 btn-light';
			cell.disabled = seat.type !== SEAT;
			cell.textContent = seat.type === SEAT ? `${seatRoomCode}${seat.no ? String(seat.no).padStart(2, '0') : '?'}` : (seat.type === AISLE ? '' : seat.type);
		} else if (seat.type === SEAT) {
			if (seat.status !== SEAT_AVAILABLE) cell.className = `btn btn-sm p-0 ${statusColors[seat.status]}`;
			cell.textContent = seat.no ?? '?';
			if (!seat.no || numbers.filter(no => no === seat.no).length > 1) cell.classList.add('border', 'border-danger', 'border-3');
		} else {
			cell.textContent = seat.type;
		}
		cell.onmousedown = () => { painting = true; paintSeat(i); };
		cell.onmouseenter = () => { if (painting) paintSeat(i); };
		grid.appendChild(cell);
	});
	const seats = seatCells.filter(cell => cell.type === SEAT);
	const unnumbered = seats.filter(cell => !cell.no).length;
	getElm('seatCount').textContent = `座位 ${seats.length} 個${unnumbered ? `，未編號 ${unnumbered} 個` : ''}`;
	const daily = seatMode === 'daily';
	getElm('seatsModalTitle').textContent = `【${seatRoomName}】${daily ? '座位管理' : '座位配置'}`;
	getElm('numberWrap').classList.toggle('d-none', daily || !seats.length);
	getElm('numberWrap').classList.toggle('d-inline-flex', !daily && !!seats.length);
	getElm('statusTools').classList.toggle('d-none', !daily);
	getElm('sizeWrap').classList.toggle('d-inline-flex', !daily);
	getElm('sizeWrap').classList.toggle('d-none', daily);
	getElm('seatTools').classList.toggle('d-none', daily);
	getElm('undoSeats').classList.toggle('d-none', daily);
	if (daily && queryOne('[name=seatTool]:checked').value.length === 1) getElm('tool_' + SEAT_AVAILABLE).checked = true;
	if (!daily && queryOne('[name=seatTool]:checked').value.length > 1 && queryOne('[name=seatTool]:checked').value !== '編號') queryOne(`[name=seatTool][value=${SEAT}]`).checked = true;
	if (!seats.length && !queryOne(`[name=seatTool][value=${SEAT}]`).checked && queryOne('[name=seatTool]:checked').value.length > 1) {
		queryOne(`[name=seatTool][value=${SEAT}]`).checked = true;
		getElm('nextNoWrap').classList.add('d-none');
		getElm('nextNoWrap').classList.remove('d-inline-flex');
	}
}
document.addEventListener('mouseup', () => painting = false);
function pushHistory() {
	seatHistory.push(JSON.stringify(seatCells));
	if (seatHistory.length > 100) seatHistory.shift();
}
function undoSeats() {
	if (!seatHistory.length) return;
	seatCells = JSON.parse(seatHistory.pop());
	drawSeats();
}
queryAll('[name=seatTool]').forEach(tool => tool.onchange = () => {
	const numbering = queryOne('[name=seatTool]:checked').value === '編號';
	getElm('nextNoWrap').classList.toggle('d-none', !numbering);
	getElm('nextNoWrap').classList.toggle('d-inline-flex', numbering);
});
function paintSeat(i) {
	const tool = queryOne('[name=seatTool]:checked').value;
	if (tool === '編號') {
		painting = false;
		if (seatCells[i].type === SEAT) numberSeat(i);
		return;
	}
	if (tool in statusColors) {
		if (seatCells[i].type !== SEAT || seatCells[i].status === tool) return;
		pushHistory();
		seatCells[i].status = tool;
		drawSeats();
		return;
	}
	if (seatCells[i].type === tool) return;
	pushHistory();
	seatCells[i] = {...seatCells[i], type: tool, no: tool === SEAT ? seatCells[i].no : null};
	drawSeats();
}
function numberSeat(i) {
	if (seatCells[i].no) {
		pushHistory();
		seatCells[i].no = null;
	} else {
		const no = parseInt(getElm('nextNo').value);
		if (!(no > 0)) return;
		pushHistory();
		seatCells[i].no = no;
		getElm('nextNo').value = no + 1;
	}
	drawSeats();
}
function resizeSeats() {
	pushHistory();
	const rows = Math.min(30, Math.max(1, parseInt(getElm('seatRows').value) || seatRowCount));
	const cols = Math.min(30, Math.max(1, parseInt(getElm('seatCols').value) || seatColCount));
	const cells = Array.from({length: rows * cols}, () => ({type: AISLE, no: null, status: SEAT_AVAILABLE}));
	for (let r = 0; r < Math.min(rows, seatRowCount); r++) {
		for (let c = 0; c < Math.min(cols, seatColCount); c++) {
			cells[r * cols + c] = seatCells[r * seatColCount + c];
		}
	}
	seatRowCount = rows;
	seatColCount = cols;
	seatCells = cells;
	getElm('seatRows').value = rows;
	getElm('seatCols').value = cols;
	drawSeats();
}
function saveSeats(form) {
	getElm('seatsRows').value = seatRowCount;
	getElm('seatsCols').value = seatColCount;
	const unnumbered = seatCells.filter(cell => cell.type === SEAT && !cell.no).length;
	const submit = () => {
		getElm('seatsCells').value = JSON.stringify(seatCells.map(cell => [cell.type, cell.no, cell.status]));
		form.submit();
	};
	if (unnumbered) confirmModal('還有 ' + unnumbered + ' 個座位未編號，確定儲存？').then(ok => { if (ok) submit(); });
	else submit();
	return false;
}
</script>