<?php
$today = date('Y-m-d');
$weekdayNames = ['日', '一', '二', '三', '四', '五', '六'];
$slotNames = ['AM' => '早上', 'PM' => '下午', 'NT' => '晚上'];
$error = '';

// 表單狀態：編輯哪一組區間、哪些開關是開的。存檔失敗時用送出的值重畫。
$origStart = '';
$origEnd = '';
$editStart = '';
$editEnd = '';
$openSet = [];
$readonly = false;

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
		$validDate = function ($date) {
			return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
		};
		if (!$validDate($editStart) || !$validDate($editEnd) || $editStart > $editEnd) {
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
	}
}

$rooms = $pdo->query('SELECT * FROM rooms ORDER BY code')->fetchAll();
$intervals = $pdo->query('SELECT DISTINCT start_date, end_date FROM room_rules ORDER BY start_date ASC')->fetchAll();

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
<?php if ($error !== ''): ?>
<div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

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
				<label class="form-label mb-0">區間</label>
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