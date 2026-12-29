<?php
$slotNames = array_map(fn($slot) => $slot['name'], SLOTS);
$notice = (string) ($_SESSION['notice'] ?? '');
unset($_SESSION['notice']);

$tab = ($_GET['tab'] ?? 'bookings') === 'logs' ? 'logs' : 'bookings';
$q = trimStr($_GET, 'q');
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$logAction = (string) ($_GET['action'] ?? '');
$per = (int) ($_GET['per'] ?? 50);
if (!in_array($per, [20, 50, 100, 0], true)) $per = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$query = ['tab' => $tab, 'q' => $q, 'from' => $from, 'to' => $to, 'status' => $status, 'action' => $logAction, 'per' => $per, 'page' => $page];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = (string) ($_POST['action'] ?? '');
	$id = (int) ($_POST['id'] ?? 0);
	$stmt = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
	$stmt->execute([$id]);
	$booking = $stmt->fetch();
	if ($booking === false) {
		$_SESSION['notice'] = '找不到這筆訂位。';
	} elseif ($action === 'cancel_booking' && $booking['cancelled_at'] === null) {
		$stmt = $pdo->prepare('UPDATE bookings SET cancelled_at = NOW(), cancel_by = ? WHERE id = ? AND cancelled_at IS NULL');
		$stmt->execute([$currentUser['account'], $id]);
		$detail = "{$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}";
		writeLog($pdo, $booking['account'], 'cancel', "{$detail} (管理員取消)");
		writeLog($pdo, $currentUser['account'], 'cancel', "{$detail} ({$booking['account']})");
		$_SESSION['notice'] = "已取消 {$booking['account']} {$detail}。";
	} elseif ($action === 'delete_booking' && $booking['cancelled_at'] !== null) {
		$stmt = $pdo->prepare('DELETE FROM bookings WHERE id = ? AND cancelled_at IS NOT NULL');
		$stmt->execute([$id]);
		$detail = "{$booking['book_date']} {$slotNames[$booking['slot']]} {$booking['seat_no']}";
		writeLog($pdo, $currentUser['account'], 'delete_booking', "{$detail} ({$booking['account']})");
		$_SESSION['notice'] = "已刪除 {$booking['account']} {$detail}。";
	} else {
		$_SESSION['notice'] = '這筆訂位目前不能這樣處理。';
	}
	redirect('_history?' . http_build_query($query));
}

function pagedList($pdo, $select, $fromSql, $where, $params, $order, $per, $page) {
	$whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
	$stmt = $pdo->prepare("SELECT COUNT(*) FROM {$fromSql} {$whereSql}");
	$stmt->execute($params);
	$total = (int) $stmt->fetchColumn();
	$pages = $per > 0 ? max(1, (int) ceil($total / $per)) : 1;
	if ($page > $pages) $page = $pages;
	$offset = ($page - 1) * $per;
	$limitSql = $per > 0 ? "LIMIT {$per} OFFSET {$offset}" : '';
	$stmt = $pdo->prepare("SELECT {$select} FROM {$fromSql} {$whereSql} ORDER BY {$order} {$limitSql}");
	$stmt->execute($params);
	return [$stmt->fetchAll(), $total, $pages, $page];
}

$where = [];
$params = [];
if ($q !== '') {
	$where[] = '(bookings.account LIKE ? OR users.cls_no LIKE ? OR users.name LIKE ?)';
	$params = array_merge($params, ["%{$q}%", "%{$q}%", "%{$q}%"]);
}
if (validDate($from)) {
	$where[] = 'bookings.book_date >= ?';
	$params[] = $from;
}
if (validDate($to)) {
	$where[] = 'bookings.book_date <= ?';
	$params[] = $to;
}
if ($status === 'active') $where[] = 'bookings.cancelled_at IS NULL';
if ($status === 'cancelled') $where[] = 'bookings.cancelled_at IS NOT NULL';
[$bookings, $bookTotal, $bookPages, $bookPage] = pagedList($pdo, 'bookings.*, users.name, users.cls_no', 'bookings LEFT JOIN users ON users.account = bookings.account', $where, $params, 'bookings.book_date DESC, bookings.id DESC', $per, $page);

$where = [];
$params = [];
if ($q !== '') {
	$where[] = 'account LIKE ?';
	$params[] = "%{$q}%";
}
if (isset(ACTION_NAMES[$logAction])) {
	$where[] = 'action = ?';
	$params[] = $logAction;
}
if (validDate($from)) {
	$where[] = 'DATE(created_at) >= ?';
	$params[] = $from;
}
if (validDate($to)) {
	$where[] = 'DATE(created_at) <= ?';
	$params[] = $to;
}
[$logs, $logTotal, $logPages, $logPage] = pagedList($pdo, '*', 'action_logs', $where, $params, 'created_at DESC, id DESC', $per, $page);

$pages = $tab === 'logs' ? $logPages : $bookPages;
$curPage = $tab === 'logs' ? $logPage : $bookPage;
?>

<?php if ($notice !== ''): ?><div class="alert alert-success"><?= e($notice) ?></div><?php endif; ?>

<div class="card mb-3">
	<div class="card-header fw-bold">紀錄管理</div>
	<div class="card-body p-0">

	<form method="get" class="p-3 pb-0">
		<input type="hidden" name="tab" value="<?= e($tab) ?>">
		<input type="hidden" name="per" value="<?= $per ?>">
		<div class="d-flex flex-wrap align-items-end gap-2 mb-3">
			<div><label class="form-label mb-1">關鍵字</label><input type="text" class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= $tab === 'logs' ? '帳號' : '學號／班級座號／姓名' ?>"></div>
			<div><label class="form-label mb-1">起始日期</label><input type="date" class="form-control" name="from" value="<?= e($from) ?>"></div>
			<div><label class="form-label mb-1">結束日期</label><input type="date" class="form-control" name="to" value="<?= e($to) ?>"></div>
			<?php if ($tab === 'bookings'): ?>
			<div><label class="form-label mb-1">狀態</label>
				<select class="form-select" name="status">
					<option value="">全部</option>
					<option value="active" <?= $status === 'active' ? 'selected' : '' ?>>有效</option>
					<option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>已取消</option>
				</select>
			</div>
			<?php else: ?>
			<div><label class="form-label mb-1">動作</label>
				<select class="form-select" name="action">
					<option value="">全部</option>
					<?php foreach (ACTION_NAMES as $code => $name): ?>
					<option value="<?= e($code) ?>" <?= $logAction === $code ? 'selected' : '' ?>><?= e($name) ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php endif; ?>
			<div class="ms-auto ms-sm-1"><button type="submit" class="btn btn-outline-primary">查詢</button></div>
		</div>
	</form>

	<ul class="nav nav-tabs px-3">
		<li class="nav-item"><a class="nav-link <?= $tab === 'bookings' ? 'active' : '' ?>" href="_history?<?= e(http_build_query(array_merge($query, ['tab' => 'bookings', 'page' => 1]))) ?>">訂位紀錄（<?= $bookTotal ?>）</a></li>
		<li class="nav-item"><a class="nav-link <?= $tab === 'logs' ? 'active' : '' ?>" href="_history?<?= e(http_build_query(array_merge($query, ['tab' => 'logs', 'page' => 1]))) ?>">操作紀錄（<?= $logTotal ?>）</a></li>
	</ul>

<?php if ($tab === 'bookings'): ?>
	<?php if ($bookings === []): ?>
	<p class="text-muted p-3 mb-0">沒有訂位紀錄。</p>
	<?php else: ?>
	<div class="table-responsive">
	<table class="table table-sm table-striped align-middle text-nowrap mb-0">
		<thead class="table-light"><tr><th class="ps-3">日期</th><th>時段</th><th>座位</th><th>學生</th><th>訂位時間</th><th>狀態</th><th>功能</th></tr></thead>
		<tbody>
		<?php foreach ($bookings as $b): ?>
		<tr>
			<td class="ps-3"><?= e($b['book_date']) ?></td>
			<td><?= e($slotNames[$b['slot']] ?? $b['slot']) ?></td>
			<td><span class="badge text-bg-primary"><?= e($b['seat_no']) ?></span></td>
			<td><?= e($b['name'] ?? '') ?>（<?= e($b['account']) ?><?= $b['cls_no'] ? '／' . e($b['cls_no']) : '' ?>）</td>
			<td><?= e($b['created_at']) . " @" . e($b['create_by']) ?></td>
			<td>
				<?php if ($b['cancelled_at'] === null): ?>
				<span class="badge text-bg-success">有效</span>
				<?php else: ?>
				<span class="badge text-bg-secondary">已取消</span>
				<?= e($b['cancelled_at']) . " @" . e($b['cancel_by']) ?>
				<?php endif; ?>
			</td>
			<td>
				<?php if ($b['cancelled_at'] === null): ?>
				<form method="post" action="_history?<?= e(http_build_query($query)) ?>" class="d-inline" onsubmit="return confirm('確定取消 <?= e($b['account']) ?> <?= e($b['book_date']) ?> <?= e($slotNames[$b['slot']] ?? $b['slot']) ?> <?= e($b['seat_no']) ?> 的訂位？')">
					<input type="hidden" name="action" value="cancel_booking">
					<input type="hidden" name="id" value="<?= $b['id'] ?>">
					<button type="submit" class="btn btn-sm btn-outline-danger">取消</button>
				</form>
				<?php else: ?>
				<form method="post" action="_history?<?= e(http_build_query($query)) ?>" class="d-inline" onsubmit="return confirm('確定刪除這筆已取消的訂位紀錄？刪掉就找不回來了。')">
					<input type="hidden" name="action" value="delete_booking">
					<input type="hidden" name="id" value="<?= $b['id'] ?>">
					<button type="submit" class="btn btn-sm btn-outline-secondary">刪除</button>
				</form>
				<?php endif; ?>
			</td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<?php endif; ?>
<?php else: ?>
	<?php if ($logs === []): ?>
	<p class="text-muted p-3 mb-0">沒有操作紀錄。</p>
	<?php else: ?>
	<div class="table-responsive">
	<table class="table table-sm table-striped align-middle text-nowrap mb-0">
		<thead class="table-light"><tr><th class="ps-3">時間</th><th>帳號</th><th>動作</th><th>細節</th><th>IP</th></tr></thead>
		<tbody>
		<?php foreach ($logs as $log): ?>
		<tr>
			<td class="ps-3"><?= e($log['created_at']) ?></td>
			<td><?= e($log['account']) ?></td>
			<td><?= e(ACTION_NAMES[$log['action']] ?? $log['action']) ?></td>
			<td class="text-wrap"><?= e($log['detail'] ?? '') ?></td>
			<td><?= e($log['ip']) ?></td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<?php endif; ?>
<?php endif; ?>

<?php if ($pages > 1): ?>
	<nav class="p-3 pb-0"><ul class="pagination justify-content-center">
		<?php for ($i = 1; $i <= $pages; $i++): ?>
		<li class="page-item <?= $i === $curPage ? 'active' : '' ?>"><a class="page-link" href="_history?<?= e(http_build_query(array_merge($query, ['page' => $i]))) ?>"><?= $i ?></a></li>
		<?php endfor; ?>
	</ul></nav>
<?php endif; ?>
	</div>
</div>
