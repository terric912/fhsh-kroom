<?php
$slotNames = array_map(fn($slot) => $slot['short'], SLOTS);
$error = '';
$notice = '';
$failedList = [];

$vioError = '';
$vioAccount = '';
$vioRuleId = 0;
$vioDate = date('Y-m-d');
$vioSeat = '';
$vioSlot = '';

$ruleError = '';
$ruleId = '';
$ruleTitle = '';
$rulePoints = 0;
$ruleSuspend = 0;
$ruleCancel = 0;
$ruleActive = 1;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	if ($action === 'save_rule') {
		$ruleId = (string) ($_POST['id'] ?? '');
		$ruleTitle = trimStr($_POST, 'title');
		$rulePoints = (int) ($_POST['points'] ?? 0);
		$ruleSuspend = (int) ($_POST['suspend_days'] ?? 0);
		$ruleCancel = (int) ($_POST['cancel_days'] ?? 0);
		$ruleActive = isset($_POST['is_active']) ? 1 : 0;
		if ($ruleTitle === '') {
			$ruleError = '違規名稱不能空白。';
		} elseif ($rulePoints < 0 || $ruleSuspend < 0 || $ruleCancel < -1) {
			$ruleError = '記點、停權不可為負，取消天數最小 -1。';
		} else {
			try {
				if ($ruleId !== '') {
					$stmt = $pdo->prepare('UPDATE violation_rules SET title = ?, points = ?, suspend_days = ?, cancel_days = ?, is_active = ? WHERE id = ?');
					$stmt->execute([$ruleTitle, $rulePoints, $ruleSuspend, $ruleCancel, $ruleActive, (int) $ruleId]);
				} else {
					$stmt = $pdo->prepare('INSERT INTO violation_rules (title, points, suspend_days, cancel_days, is_active) VALUES (?, ?, ?, ?, ?)');
					$stmt->execute([$ruleTitle, $rulePoints, $ruleSuspend, $ruleCancel, $ruleActive]);
				}
				writeLog($pdo, $currentUser['account'], ($ruleId !== '')? 'edit_vio_rule' : 'add_vio_rule', $ruleTitle);
				redirect('_violations#rules');
			} catch (PDOException $e) {
				$ruleError = '違規名稱可能重複，未儲存。';
			}
		}
	} elseif ($action === 'add_violation') {
		$vioAccount = trimStr($_POST, 'account');
		$vioRuleId = (int) ($_POST['rule_id'] ?? 0);
		$vioDate = (string) ($_POST['vio_date'] ?? '');
		$vioSeat = trimStr($_POST, 'seat_no');
		$vioSlot = (string) ($_POST['slot'] ?? '');
		$account = $vioAccount;
		$ruleId = $vioRuleId;
		$seatNo = $vioSeat;
		$slot = $vioSlot;
		if (preg_match('/^\d{5}$/', $account)) {
			$stmt = $pdo->prepare('SELECT account FROM users WHERE cls_no = ?');
			$stmt->execute([$account]);
			$account = (string) $stmt->fetchColumn();
		}
		$stmt = $pdo->prepare('SELECT * FROM violation_rules WHERE id = ? AND is_active = 1');
		$stmt->execute([$ruleId]);
		$rule = $stmt->fetch();
		$stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE account = ?');
		$stmt->execute([$account]);
		if (!$stmt->fetchColumn()) {
			$vioError = '查無此學號或班級座號，未登記。';
		} elseif (!$rule) {
			$vioError = '請選擇違規規則。';
		} elseif (!validDate($vioDate)) {
			$vioError = '發生日期不正確。';
		} else {
			$stmt = $pdo->prepare('INSERT INTO violations (account, seat_no, vio_date, slot, vio_rule, points, suspend_days, cancel_days, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
			$stmt->execute([$account, $seatNo === '' ? null : $seatNo, $vioDate, isset($slotNames[$slot]) ? $slot : null, $rule['title'], $rule['points'], $rule['suspend_days'], $rule['cancel_days'], $currentUser['account']]);
			writeLog($pdo, $currentUser['account'], 'violation', "{$account} {$rule['title']} {$vioDate} " . ($slotNames[$slot] ?? '') . " {$seatNo}");
			redirect('_violations');
		}
	} elseif ($action === 'delete_rule') {
		$stmt = $pdo->prepare('DELETE FROM violation_rules WHERE id = ?');
		$stmt->execute([(int) ($_POST['id'] ?? 0)]);
		if ($stmt->rowCount() > 0) writeLog($pdo, $currentUser['account'], 'delete_vio_rule', '#' . (int) ($_POST['id'] ?? 0));
		redirect('_violations#rules');
	} elseif ($action === 'clear_violation') {
		$id = (int) ($_POST['id'] ?? 0);
		$reason = trimStr($_POST, 'clear_reason');
		$stmt = $pdo->prepare('UPDATE violations SET cleared_by = ?, cleared_at = NOW(), clear_reason = ? WHERE id = ? AND cleared_at IS NULL');
		$stmt->execute([$currentUser['account'], $reason === '' ? null : $reason, $id]);
		$cleared = $stmt->rowCount();
		// 還原被這筆違規取消的訂位，座位已被別人訂走的還原不了就留著
		$stmt = $pdo->prepare('SELECT id, seat_no, book_date, slot FROM bookings WHERE cancel_by = ? ORDER BY book_date, slot');
		$stmt->execute(["#{$id}"]);
		$restored = 0;
		$failed = [];
		foreach ($stmt->fetchAll() as $booking) {
			try {
				$pdo->prepare('UPDATE bookings SET cancel_by = NULL, cancelled_at = NULL WHERE id = ?')->execute([$booking['id']]);
				$restored++;
			} catch (PDOException $e) {
				$slotName = $slotNames[$booking['slot']] ?? $booking['slot'];
				$failed[] = "{$booking['book_date']} {$booking['seat_no']} {$slotName}";
			}
		}
		$notice = "違規已清除，還原訂位 {$restored} 筆";
		if ($failed) $notice .= '；無法還原 ' . count($failed) . ' 筆（座位或時段已被占用）';
		$notice .= '。';
		$failedList = $failed;
		if ($cleared > 0) writeLog($pdo, $currentUser['account'], 'cancel_vio', "#{$id}，還原訂位 {$restored} 筆");
	} elseif ($action === 'approve_appeal' && $appealEnabled) {
		$id = (int) ($_POST['id'] ?? 0);
		$stmt = $pdo->prepare("UPDATE appeals SET result = 'approved', reviewed_by = ?, reviewed_at = NOW() WHERE vio_id = ? AND result = 'pending'");
		$stmt->execute([$currentUser['account'], $id]);
		if ($stmt->rowCount() > 0) {
			$pdo->prepare("UPDATE violations SET cleared_by = ?, cleared_at = NOW(), clear_reason = '申訴通過' WHERE id = ? AND cleared_at IS NULL")->execute([$currentUser['account'], $id]);
			writeLog($pdo, $currentUser['account'], 'approve_appeal', "#{$id}");
			$notice = '申訴已通過，違規已清除。';
		}
	} elseif ($action === 'reject_appeal' && $appealEnabled) {
		$id = (int) ($_POST['id'] ?? 0);
		$points = (int) ($_POST['points'] ?? 0);
		$suspend = (int) ($_POST['suspend_days'] ?? 0);
		$cancel = (int) ($_POST['cancel_days'] ?? 0);
		$stmt = $pdo->prepare("SELECT 1 FROM violations v JOIN appeals a ON a.vio_id = v.id WHERE v.id = ? AND v.cleared_at IS NULL AND a.result = 'pending'");
		$stmt->execute([$id]);
		if ($stmt->fetchColumn() === false) {
			$error = '這筆申訴已處理或不存在。';
		} elseif ($points < 0 || $suspend < 0 || $cancel < -1) {
			$error = '記點、停權不可為負，取消天數最小 -1。';
		} else {
			$stmt = $pdo->prepare("UPDATE appeals SET result = 'rejected', reviewed_by = ?, reviewed_at = NOW() WHERE vio_id = ? AND result = 'pending'");
			$stmt->execute([$currentUser['account'], $id]);
			$rejected = $stmt->rowCount() > 0;
			if ($rejected) $pdo->prepare('UPDATE violations SET points = ?, suspend_days = ?, cancel_days = ? WHERE id = ?')->execute([$points, $suspend, $cancel, $id]);
			if ($rejected) {
				writeLog($pdo, $currentUser['account'], 'reject_appeal', "#{$id} 記點 {$points} 停權 {$suspend} 取消 {$cancel}");
				$notice = '申訴已駁回，處分依生效時間執行。';
			}
		}
	} elseif ($action === 'delete_violation') {
		$id = (int) ($_POST['id'] ?? 0);
		$stmt = $pdo->prepare('DELETE FROM violations WHERE id = ? AND cleared_at IS NOT NULL');
		$stmt->execute([$id]);
		if ($stmt->rowCount() > 0) writeLog($pdo, $currentUser['account'], 'delete_vio', "#{$id}");
		redirect('_violations');
	}
}
// 紀錄查詢：文字查姓名，5 碼班級座號，6 碼學號
$q = trimStr($_GET, 'q');
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$status = (string) ($_GET['status'] ?? 'all');
$per = (int) ($_GET['per'] ?? 50);
if (!in_array($per, [20, 50, 100, 0], true)) $per = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$where = [];
$params = [];
if ($q !== '') {
	if (preg_match('/^\d{5}$/', $q)) {
		$where[] = 'u.cls_no = ?';
		$params[] = $q;
	} elseif (preg_match('/^\d{6}$/', $q)) {
		$where[] = 'v.account = ?';
		$params[] = $q;
	} else {
		$where[] = 'u.name LIKE ?';
		$params[] = "%{$q}%";
	}
}
if (validDate($from)) {
	$where[] = 'v.vio_date >= ?';
	$params[] = $from;
}
if (validDate($to)) {
	$where[] = 'v.vio_date <= ?';
	$params[] = $to;
}
if ($status === 'open') $where[] = 'v.cleared_at IS NULL';
if ($status === 'cleared') $where[] = 'v.cleared_at IS NOT NULL';
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = $pdo->prepare("SELECT COUNT(*) FROM violations v LEFT JOIN users u ON u.account = v.account {$whereSql}");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = $per > 0 ? max(1, (int) ceil($total / $per)) : 1;
if ($page > $pages) $page = $pages;
$offset = ($page - 1) * $per;
$limitSql = $per > 0 ? "LIMIT {$per} OFFSET {$offset}" : '';
$last_cancelled_date = "(SELECT MAX(book_date) FROM bookings WHERE cancel_by = CONCAT('#', v.id)) AS last_cancelled_date";
$stmt = $pdo->prepare("SELECT v.*, u.name, u.cls_no, a.result AS appeal_result, a.reason AS appeal_reason, a.reviewed_at, {$last_cancelled_date} FROM violations v LEFT JOIN users u ON u.account = v.account LEFT JOIN appeals a ON a.vio_id = v.id {$whereSql} ORDER BY v.vio_date DESC, v.id DESC {$limitSql}");
$stmt->execute($params);
$violations = $stmt->fetchAll();
$rules = $pdo->query('SELECT * FROM violation_rules ORDER BY id')->fetchAll();
$queryBase = http_build_query(['q' => $q, 'from' => $from, 'to' => $to, 'status' => $status, 'per' => $per]);
?>

<h1 class="h3 mb-3">違規管理</h1>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice !== ''): ?><div class="alert alert-success"><?= e($notice) ?>
<?php if ($failedList): ?><details class="small mt-2"><summary>無法還原的列表</summary><ul class="mb-0 mt-1"><?php foreach ($failedList as $failedItem): ?><li><?= e($failedItem) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
</div><?php endif; ?>
<div class="card mb-4">
	<div class="card-header fw-semibold d-flex align-items-center">違規紀錄
		<button type="button" class="btn btn-sm btn-success ms-auto" onclick='openViolation()'>新增違規</button>
	</div>
	<div class="card-body p-0">
		<form method="get" class="d-flex flex-wrap align-items-center gap-2 m-3">
			<input class="form-control w-auto" name="q" size="30" style="max-width:100%" placeholder="學號(6)/班級座號(5)/姓名" value="<?= e($q) ?>">
			<input class="form-control w-auto" type="date" name="from" value="<?= e($from) ?>" aria-label="起始日期">
			～
			<input class="form-control w-auto" type="date" name="to" value="<?= e($to) ?>" aria-label="結束日期">
			<select class="form-select w-auto" name="status" aria-label="狀態">
				<option value="all" <?= $status === 'all' ? 'selected' : '' ?>>全部</option>
				<option value="open" <?= $status === 'open' ? 'selected' : '' ?>>未清除</option>
				<option value="cleared" <?= $status === 'cleared' ? 'selected' : '' ?>>已清除</option>
			</select>
			<select class="form-select w-auto" name="per" aria-label="單頁筆數">
				<?php foreach ([20, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?> 筆</option><?php endforeach; ?>
				<option value="0" <?= $per === 0 ? 'selected' : '' ?>>全部</option>
			</select>
			<button class="btn btn-sm btn-outline-primary">查詢</button>
			<span class="text-muted small">共 <?= $total ?> 筆</span>
		</form>
		<?php if ($violations): ?>
		<div class="table-responsive">
		<table class="table table-sm table-striped align-middle text-nowrap" id="tb_result">
			<thead><tr><th><?= join('</th><th>', ['日期', '學號', '班級座號', '姓名', '座位', '違規', '登記', '狀態', '功能']) ?></th></tr></thead>
			<tbody>
			<?php foreach ($violations as $v): ?>
			<?php
			$createdDate = date('Y-m-d', strtotime($v['created_at']));
			$effectiveAt = penaltyEffectiveAt($v['created_at'], $v['reviewed_at'], $penaltyTime);
			$until = date('Y-m-d', strtotime($effectiveAt) + ((int) $v['suspend_days'] - 1) * 86400);
			$isSuspending = (!$v['cleared_at']) && ($v['appeal_result'] !== 'pending') && ((int) $v['suspend_days'] > 0) && (date('Y-m-d H:i:s') >= $effectiveAt) && ($today <= $until);
			$canRestore = !$v['cleared_at'] && $v['last_cancelled_date'] && $v['last_cancelled_date'] >= $today;
			$cancelText = (int) $v['cancel_days'] === -1 ? '全部訂位' : "{$v['cancel_days']} 天訂位";
			$detail = "記點：{$v['points']}<br>停權：{$v['suspend_days']} 天<br>取消：{$cancelText}";
			?>
			<tr class="<?= $v['cleared_at'] ? 'text-muted' : '' ?>">
				<td><?= e($v['vio_date']) ?></td>
				<td><?= e($v['account']) ?></td>
				<td><?= e($v['cls_no'] ?? '') ?></td>
				<td><?= e($v['name'] ?? '') ?></td>
				<td><?= $v['slot'] ? e($slotNames[$v['slot']] ?? $v['slot']) : '' ?> <span class="badge text-bg-primary"><?= e($v['seat_no'] ?? '') ?></span></td>
				<td><?= e($v['vio_rule']) ?></td>
				<td><div class="d-flex gap-1">
					<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="popover" data-bs-trigger="click" data-bs-placement="left" data-bs-container="body" data-bs-html="true" data-bs-content="<?= e($detail) ?>" aria-label="處分明細"><i class="bi bi-eye"></i></button>
					<span class="text-nowrap small"><?= e($v['created_by']) ?><br><?= e($v['created_at']) ?></span></div></td>
				<td class="small">
					<?php if ($v['appeal_result'] === 'pending' && !$v['cleared_at']): ?><span class="badge text-bg-info">申訴中</span>：<?= e($v['appeal_reason']) ?>
					<?php elseif ($v['cleared_at']): ?>已清除<?= ($v['clear_reason'] ? '：' . e($v['clear_reason']) : '') ?><br><?= e($v['cleared_by']) ?> (<?= e($v['cleared_at']) ?>)
					<?php else: ?>
					<?php if ($v['appeal_result'] === 'rejected'): ?><span class="badge text-bg-dark">申訴駁回</span><?php endif; ?>
					<?php if ($isSuspending): ?><span class="badge text-bg-danger">停權中</span><?php endif; ?>
					<?php if ($canRestore): ?><span class="badge text-bg-warning">尚可回復訂位</span><?php endif; ?>
					<?php endif; ?>
				</td>
				<td>
					<?php if ($v['cleared_at']): ?>
					<form method="post" class="d-inline" onsubmit="return confirmSubmit(this, '確定刪除這筆已清除的違規紀錄？刪除後無法復原。')">
						<input type="hidden" name="action" value="delete_violation">
						<input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
						<button class="btn btn-sm btn-outline-danger">刪除</button>
					</form>
					<?php elseif ($appealEnabled && $v['appeal_result'] === 'pending'): ?>
					<button type="button" class="btn btn-sm btn-warning" onclick="openAppeal(this)" <?php
						printf("data-id='%d' data-student='%s(%s)' data-rule='%s' data-reason='%s' data-points='%d' data-suspend='%d' data-cancel='%d'", 
							$v['id'], e($v['name'] ?? ''), e($v['account']), e($v['vio_rule']), e($v['appeal_reason'] ?? ''), $v['points'], $v['suspend_days'], $v['cancel_days']);
					?>>審核</button>
					<?php else: ?>
					<form method="post" class="d-inline" onsubmit="return clearViolation(this)">
						<input type="hidden" name="action" value="clear_violation">
						<input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
						<input type="hidden" name="clear_reason" value="">
						<button class="btn btn-sm btn-outline-primary">清除</button>
					</form>
					<?php endif; ?>
				</td>
			</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php if ($pages > 1): ?>
		<nav class="p-3 pb-0"><ul class="pagination justify-content-center">
			<?php for ($i = 1; $i <= $pages; $i++): ?>
			<li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="_violations?<?= e($queryBase) ?>&page=<?= $i ?>"><?= $i ?></a></li>
			<?php endfor; ?>
		</ul></nav>
		<?php endif; ?>
		<?php elseif ($q !== '' || $from !== '' || $to !== '' || $status !== 'all'): ?>
		<p class="text-muted mb-0">查無違規紀錄。</p>
		<?php endif; ?>
	</div>
</div>
<div class="card mb-4" id="rules">
	<div class="card-header fw-semibold d-flex align-items-center">違規規則
		<button type="button" class="btn btn-sm btn-success ms-auto" onclick='openRule()'>新增規則</button>
	</div>
	<div class="card-body p-0">
		<?php if ($rules): ?>
		<div class="list-group">
			<?php foreach ($rules as $rule): ?>
			<div class="list-group-item d-flex flex-wrap align-items-center gap-2<?= $rule['is_active'] ? '' : ' text-muted' ?>">
				<span class="fw-semibold"><?= e($rule['title']) ?></span>
				<?php if (!$rule['is_active']): ?>
				<span class="badge text-bg-secondary">停用中</span>
				<?php endif; ?>
				<span class="d-flex align-items-center gap-1 ms-auto">
				<?php if ($rule['is_active']): ?>
					<span class="badge text-bg-secondary">記點 <?= (int) $rule['points'] ?></span>
					<span class="badge text-bg-danger">停權 <?= (int) $rule['suspend_days'] ?> 天</span>
					<span class="badge text-bg-warning">取消 <?= (int) $rule['cancel_days'] === -1 ? '全部訂位' : "{$rule['cancel_days']} 天訂位" ?></span>
				<?php endif; ?>
					<button type="button" class="btn btn-sm btn-outline-primary" onclick='openRule(<?= js($rule) ?>)'>編輯</button>
					<form method="post" class="d-inline" onsubmit="return confirmSubmit(this, '確定刪除這條規則？已登記的紀錄不受影響。')">
						<input type="hidden" name="action" value="delete_rule">
						<input type="hidden" name="id" value="<?= (int) $rule['id'] ?>">
						<button class="btn btn-sm btn-outline-danger">刪除</button>
					</form>
				</span>
			</div>
			<?php endforeach; ?>
		</div>
		<?php else: ?>
		<p class="text-muted mb-0">請先新增違規規則。</p>
		<?php endif; ?>
	</div>
</div>

<div class="modal fade" id="appealModal" tabindex="-1" aria-labelledby="appealModalTitle" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title fw-bold" id="appealModalTitle">審核申訴</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
			</div>
			<form method="post">
			<div class="modal-body">
				<input type="hidden" name="id" id="appealId">
				<p class="mb-1"><span id="appealStudent" class="fw-semibold"></span>　<span id="appealRule"></span></p>
				<p class="mb-3">申訴原因：<span id="appealReason"></span></p><hr>
				<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
					<label class="form-label mb-0 fw-semibold" style="width:3rem" for="appealPoints">記點</label>
					<input class="form-control w-auto" type="number" name="points" id="appealPoints" min="0" style="width:6rem"> 點
				</div>
				<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
					<label class="form-label mb-0 fw-semibold" style="width:3rem" for="appealSuspend">停權</label>
					<input class="form-control w-auto" type="number" name="suspend_days" id="appealSuspend" min="0" style="width:6rem" placeholder="0不執行"> 天
				</div>
				<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
					<label class="form-label mb-0 fw-semibold" style="width:3rem" for="appealCancel">取消</label>
					<input class="form-control w-auto" type="number" name="cancel_days" id="appealCancel" min="-1" style="width:6rem" placeholder="0不執行，-1 表示全部取消"> 天的訂位
				</div>
				<p class="text-muted small m-0">通過：清除這筆違規，不執行處分。<br>駁回：處分依生效時間執行，可調整上面三個數字。</p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
				<button class="btn btn-danger" name="action" value="reject_appeal">駁回</button>
				<button class="btn btn-success" name="action" value="approve_appeal">通過</button>
			</div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="violationModal" tabindex="-1" aria-labelledby="violationModalTitle" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title fw-bold" id="violationModalTitle">新增違規</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
			</div>
			<div class="modal-body">
				<?php if ($vioError !== ''): ?><div class="alert alert-danger"><?= e($vioError) ?></div><?php endif; ?>
				<form method="post" id="violationForm">
					<input type="hidden" name="action" value="add_violation">
					<div class="mb-3"><input class="form-control" name="account" required placeholder="學號(6)或班級座號(5)" value="<?= e($vioAccount) ?>"></div>
					<div class="mb-3">
						<select class="form-select" name="rule_id" required>
							<option value="">選擇違規規則</option>
							<?php foreach ($rules as $rule): ?><?php if ($rule['is_active']): ?><option value="<?= (int) $rule['id'] ?>" <?= $vioRuleId === (int) $rule['id'] ? 'selected' : '' ?>><?= e($rule['title']) ?></option><?php endif; ?><?php endforeach; ?>
						</select>
					</div>
					<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
						<label class="form-label mb-0 fw-semibold" style="width:3rem">日期</label>
						<input class="form-control w-auto" type="date" name="vio_date" required value="<?= e($vioDate) ?>">
					</div>
					<div class="d-flex flex-wrap align-items-center gap-2">
						<label class="form-label mb-0 fw-semibold" style="width:3rem">座位</label>
						<input class="form-control w-auto" name="seat_no" maxlength="10" placeholder="選填，如 A01" style="width:8rem" value="<?= e($vioSeat) ?>">
						<select class="form-select w-auto" name="slot">
							<option value="">時段選填</option>
							<?php foreach ($slotNames as $slot => $slotName): ?><option value="<?= $slot ?>" <?= $vioSlot === $slot ? 'selected' : '' ?>><?= $slotName ?></option><?php endforeach; ?>
						</select>
					</div>
				</form>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
				<button class="btn btn-primary" form="violationForm">登記違規</button>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="ruleModal" tabindex="-1" aria-labelledby="ruleModalTitle" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title fw-bold" id="ruleModalTitle"><?= $ruleId !== '' ? '編輯規則' : '新增規則' ?></h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
			</div>
			<div class="modal-body">
				<?php if ($ruleError !== ''): ?><div class="alert alert-danger"><?= e($ruleError) ?></div><?php endif; ?>
				<form method="post" id="ruleForm">
					<input type="hidden" name="action" value="save_rule">
					<input type="hidden" name="id" id="ruleId" value="<?= e($ruleId) ?>">
					<div class="mb-3"><input class="form-control" name="title" id="ruleTitle" maxlength="50" required placeholder="違規名稱" value="<?= e($ruleTitle) ?>"></div>
					<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
						<label class="form-label mb-0 fw-semibold" style="width:3rem" for="rulePoints">記點</label>
						<input class="form-control w-auto" type="number" name="points" id="rulePoints" min="0" style="width:6rem" value="<?= $rulePoints ?>">
					</div>
					<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
						<label class="form-label mb-0 fw-semibold" style="width:3rem" for="ruleSuspend">停權</label>
						<input class="form-control w-auto" type="number" name="suspend_days" id="ruleSuspend" min="0" style="width:6rem" value="<?= $ruleSuspend ?>"> 天
					</div>
					<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
						<label class="form-label mb-0 fw-semibold" style="width:3rem" for="ruleCancel">取消</label>
						<input class="form-control w-auto" type="number" name="cancel_days" id="ruleCancel" min="-1" style="width:6rem" placeholder="-1 表示全部取消" value="<?= $ruleCancel ?>"> 天的訂位
					</div>
					<div class="form-check form-switch">
						<input class="form-check-input" type="checkbox" name="is_active" id="ruleActive" <?= $ruleActive ? 'checked' : '' ?>>
						<label class="form-check-label" for="ruleActive">啟用</label>
					</div>
				</form>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
				<button class="btn btn-primary" form="ruleForm">儲存規則</button>
			</div>
		</div>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
	queryAll('[data-bs-toggle="popover"]').forEach(el => new bootstrap.Popover(el));
	queryAll('#tb_result tr > :is(th, td):nth-child(-n+5)').forEach(cell => cell.classList.add('text-center'));
});

function openAppeal(btn) {
	getElm('appealId').value = btn.dataset.id;
	getElm('appealStudent').textContent = btn.dataset.student;
	getElm('appealRule').textContent = btn.dataset.rule;
	getElm('appealReason').textContent = btn.dataset.reason;
	getElm('appealPoints').value = btn.dataset.points;
	getElm('appealSuspend').value = btn.dataset.suspend;
	getElm('appealCancel').value = btn.dataset.cancel;
	showModal('appealModal');
}

function openViolation() {
	showModal('violationModal');
}
<?php if ($vioError !== ''): ?> document.addEventListener('DOMContentLoaded', openViolation); <?php endif; ?>

function openRuleModal() {
	showModal('ruleModal');
}
<?php if ($ruleError !== ''): ?> document.addEventListener('DOMContentLoaded', openRuleModal); <?php endif; ?>

function openRule(data = null) {
	getElm('ruleModalTitle').textContent = data ? '編輯規則' : '新增規則';
	getElm('ruleId').value = data ? data.id : '';
	getElm('ruleTitle').value = data ? data.title : '';
	getElm('rulePoints').value = data ? data.points : 0;
	getElm('ruleSuspend').value = data ? data.suspend_days : 0;
	getElm('ruleCancel').value = data ? data.cancel_days : 0;
	getElm('ruleActive').checked = data ? data.is_active == 1 : true;
	openRuleModal();
}
function clearViolation(form) {
	promptModal('清除這筆違規？原因選填，取消則不清除。').then(reason => {
		if (reason === null) return;
		form.querySelector('[name=clear_reason]').value = reason.trim().slice(0, 100);
		form.submit();
	});
	return false;
}
</script>