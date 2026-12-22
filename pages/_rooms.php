<?php
$today = date('Y-m-d');
$weekdayNames = ['日', '一', '二', '三', '四', '五', '六'];
$slotNames = ['AM' => '早', 'PM' => '午', 'NT' => '晚'];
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
$excStates = ['AM' => 'none', 'PM' => 'none', 'NT' => 'none'];
$excReason = '';
$excError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	if ($action === 'add_room') {
		$name = trim((string) ($_POST['name'] ?? ''));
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
			header('Location: _rooms');
			exit;
		}
	} elseif ($action === 'save_room') {
		$code = (string) ($_POST['code'] ?? '');
		$name = trim((string) ($_POST['name'] ?? ''));
		if ($name === '') {
			$error = '場館名稱不能空白。';
		} else {
			$stmt = $pdo->prepare('UPDATE rooms SET name = ?, is_active = ? WHERE code = ?');
			$stmt->execute([$name, isset($_POST['is_active']) ? 1 : 0, $code]);
			header('Location: _rooms');
			exit;
		}
	} elseif ($action === 'delete_room') {
		$code = (string) ($_POST['code'] ?? '');
		$name = trim((string) ($_POST['name'] ?? ''));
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
			header('Location: _rooms');
			exit;
		}
	} elseif ($action === 'delete_interval') {
		$start = (string) ($_POST['start'] ?? '');
		$end = (string) ($_POST['end'] ?? '');
		if ($start <= $today && $today <= $end) {
			$error = '進行中的區間不能刪除。';
		} else {
			$stmt = $pdo->prepare('DELETE FROM room_rules WHERE start_date = ? AND end_date = ?');
			$stmt->execute([$start, $end]);
			header('Location: _rooms');
			exit;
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
			header('Location: _rooms?start=' . $editStart . '&end=' . $editEnd);
			exit;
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
		$excReason = trim((string) ($_POST['exc_reason'] ?? ''));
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
			header('Location: _rooms#exceptions');
			exit;
		}
	} elseif ($action === 'delete_exception') {
		$ids = array_filter(array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
		if ($ids) {
			$stmt = $pdo->prepare('DELETE FROM room_exceptions WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
			$stmt->execute($ids);
		}
		header('Location: _rooms#exceptions');
		exit;
	}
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
					<form method="post" class="d-inline" onsubmit="return confirm('確定刪除這組區間？')">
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
						<tr><th></th><th><?= join("</th><th>",$weekdayNames); ?></th></tr>
					<?php foreach ($slotNames as $slot => $slotName): ?>
						<tr><td class="text-nowrap"><?= $slotName ?></td>
							<?php for ($weekday = 0; $weekday <= 6; $weekday++): ?>
							<td><div class="form-check form-switch mb-0">
								<input class="form-check-input" type="checkbox" name="open[<?= e($room['code']) ?>][<?= $weekday ?>][<?= $slot ?>]" value="1" <?= isset($openSet[$room['code'] . '|' . $weekday . '|' . $slot]) ? 'checked' : '' ?> <?= $readonly ? 'disabled' : '' ?>>
							</div></td>
							<?php endfor; ?>
						</tr>
					<?php endforeach; ?>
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
					<form method="post" class="d-inline" onsubmit="return confirm('確定刪除這組特例？')">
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
						<input class="form-control flex-grow-1 w-auto" name="exc_reason" id="excReason" maxlength="200" placeholder="管理者備註（選填）" value="<?= e($excReason) ?>">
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
			<button class="btn btn-sm btn-outline-primary">儲存</button>
			<button type="submit" class="btn btn-sm btn-outline-danger" data-code="<?= e($room['code']) ?>" data-name="<?= e($room['name']) ?>" onclick="return deleteRoom(this)">刪除</button>
		</form>
		<?php endforeach; ?>
	</div>
	</div>
</div>
<script>
function getElm(id) { return document.getElementById(id); }

let exceptionModal = null;
function openException(data = null) {
	getElm('exceptionModalTitle').textContent = data ? '編輯特例' : '新增特例';
	getElm('excIds').value = data ? data.ids : '';
	getElm('excStart').value = data ? data.start : '';
	getElm('excEnd').value = data ? data.end : '';
	document.querySelectorAll('[name="exc_rooms[]"]').forEach(box => box.checked = data ? data.rooms.includes(box.value) : false);
	for (const slot of ['AM', 'PM', 'NT']) {
		const state = data && slot in data.slots ? (data.slots[slot] ? 'open' : 'close') : 'none';
		getElm('excState_' + slot + '_' + state).checked = true;
	}
	getElm('excReason').value = data ? data.reason : '';
	exceptionModal ??= new bootstrap.Modal(getElm('exceptionModal'));
	exceptionModal.show();
}
<?php if ($excError !== ''): ?>
document.addEventListener('DOMContentLoaded', () => {
	exceptionModal = new bootstrap.Modal(getElm('exceptionModal'));
	exceptionModal.show();
});
<?php endif; ?>

async function addRoom() {
	const name = prompt('新場館名稱（代號由系統自動給下一個英文字母）');
	if (name === null || name.trim() === '') return;
	const body = new URLSearchParams({action: 'add_room', name: name.trim()});
	await fetch('_rooms', {method: 'POST', body});
	location.reload();
}
function deleteRoom(button) {
	const name = button.dataset.name;
	if (!confirm('確定要刪除場館「' + name + '」？相關訂位資料也會被刪除喔！')) return false;
	if (prompt('第二次確認：請輸入場館名稱「' + name + '」才能刪除') !== name) {
		alert('名稱不正確，未刪除。');
		return false;
	}
	button.form.querySelector('[name=action]').value = 'delete_room';
	return true;
}
</script>