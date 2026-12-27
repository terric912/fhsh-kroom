<?php
$slotNames = array_map(fn($slot) => $slot['name'], SLOTS);
$account = $currentUser['account'];
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$per = (int) ($_GET['per'] ?? 50);
if (!in_array($per, [20, 50, 100, 0], true)) $per = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$tab = ($_GET['tab'] ?? 'bookings') === 'violations' ? 'violations' : 'bookings';

function recordList($pdo, $table, $dateCol, $account, $from, $to, $per, $page) {
	$where = ['account = ?'];
	$params = [$account];
	if (validDate($from)) {
		$where[] = "{$dateCol} >= ?";
		$params[] = $from;
	}
	if (validDate($to)) {
		$where[] = "{$dateCol} <= ?";
		$params[] = $to;
	}
	$whereSql = 'WHERE ' . implode(' AND ', $where);
	$stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} {$whereSql}");
	$stmt->execute($params);
	$total = (int) $stmt->fetchColumn();
	$pages = $per > 0 ? max(1, (int) ceil($total / $per)) : 1;
	if ($page > $pages) $page = $pages;
	$offset = ($page - 1) * $per;
	$limitSql = $per > 0 ? "LIMIT {$per} OFFSET {$offset}" : '';
	$stmt = $pdo->prepare("SELECT * FROM {$table} {$whereSql} ORDER BY {$dateCol} DESC, id DESC {$limitSql}");
	$stmt->execute($params);
	return [$stmt->fetchAll(), $total, $pages, $page];
}

[$bookings, $bookTotal, $bookPages, $bookPage] = recordList($pdo, 'bookings', 'book_date', $account, $from, $to, $per, $page);
[$violations, $vioTotal, $vioPages, $vioPage] = recordList($pdo, 'violations', 'vio_date', $account, $from, $to, $per, $page);
$queryBase = http_build_query(['from' => $from, 'to' => $to, 'per' => $per, 'tab' => $tab]);
$pages = $tab === 'violations' ? $vioPages : $bookPages;
$curPage = $tab === 'violations' ? $vioPage : $bookPage;
?>

<div class="card mb-3">
	<div class="card-header fw-bold">我的紀錄</div>
	<div class="card-body p-0">

<form method="get" class="p-3 pb-0">
	<input type="hidden" name="tab" value="<?= e($tab) ?>">
	<input type="hidden" name="per" value="<?= $per ?>">
	<div class="d-flex flex-wrap align-items-end gap-2 mb-3">
		<div><label class="form-label mb-1">起始日期</label><input type="date" class="form-control" name="from" value="<?= e($from) ?>"></div>
		<div><label class="form-label mb-1">結束日期</label><input type="date" class="form-control" name="to" value="<?= e($to) ?>"></div>
		<div class="ms-auto ms-sm-1"><button type="submit" class="btn btn-outline-primary">查詢</button></div>
	</div>
</form>

<ul class="nav nav-tabs px-3">
	<li class="nav-item"><a class="nav-link <?= $tab === 'bookings' ? 'active' : '' ?>" href="records?page=1&<?= e(http_build_query(['from' => $from, 'to' => $to, 'per' => $per, 'tab' => 'bookings'])) ?>">訂位紀錄（<?= $bookTotal ?>）</a></li>
	<li class="nav-item"><a class="nav-link <?= $tab === 'violations' ? 'active' : '' ?>" href="records?page=1&<?= e(http_build_query(['from' => $from, 'to' => $to, 'per' => $per, 'tab' => 'violations'])) ?>">違規紀錄（<?= $vioTotal ?>）</a></li>
</ul>

<?php if ($tab === 'bookings'): ?>
	<?php if ($bookings === []): ?>
<p class="text-muted p-3 mb-0">沒有訂位紀錄。</p>
	<?php else: ?>
<table class="table table-sm table-striped align-middle text-nowrap mb-0">
	<thead class="table-light"><tr><th class="ps-3">日期</th><th>時段</th><th>座位</th><th>狀態</th></tr></thead>
	<tbody>
	<?php foreach ($bookings as $b): ?>
	<tr>
		<td class="ps-3"><?= e($b['book_date']) ?></td>
		<td><?= e($slotNames[$b['slot']] ?? $b['slot']) ?></td>
		<td><span class="badge text-bg-primary"><?= e($b['seat_no']) ?></span></td>
		<td><?= $b['cancelled_at'] === null ? '' : '<span class="badge text-bg-secondary">已取消</span>' ?></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
	<?php endif; ?>
<?php else: ?>
	<?php if ($violations === []): ?>
<p class="text-muted p-3 mb-0">沒有違規紀錄。</p>
	<?php else: ?>
<table class="table table-sm table-striped align-middle text-nowrap mb-0">
	<thead class="table-light"><tr><th class="ps-3">日期</th><th>時段</th><th>座位</th><th>違規</th><th>狀態</th></tr></thead>
	<tbody>
	<?php foreach ($violations as $v): ?>
	<tr>
		<td class="ps-3"><?= e($v['vio_date']) ?></td>
		<td><?= e($v['slot'] !== null ? ($slotNames[$v['slot']] ?? $v['slot']) : '—') ?></td>
		<td><?= e($v['seat_no'] ?? '—') ?></td>
		<td class="text-wrap"><?= e($v['vio_rule']) ?></td>
		<td class="text-wrap">
			<?php if ($v['cleared_at'] !== null): ?>
				<span class="badge text-bg-secondary">已清除</span>
			<?php else: ?>
				<?php if ((int) $v['points'] > 0): ?><span class="badge text-bg-secondary">記點 <?= $v['points'] ?></span><?php endif; ?>
				<?php if ((int) $v['suspend_days'] > 0): ?><span class="badge text-bg-danger">停權 <?= $v['suspend_days'] ?> 天</span><?php endif; ?>
				<?php if ((int) $v['cancel_days'] === -1): ?><span class="badge text-bg-warning">取消全部訂位</span>
				<?php elseif ((int) $v['cancel_days'] > 0): ?><span class="badge text-bg-warning">取消 <?= $v['cancel_days'] ?> 天訂位</span><?php endif; ?>
			<?php endif; ?>
		</td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
	<?php endif; ?>
<?php endif; ?>

<?php if ($pages > 1): ?>
<nav class="p-3 pb-0"><ul class="pagination">
	<?php for ($i = 1; $i <= $pages; $i++): ?>
	<li class="page-item <?= $i === $curPage ? 'active' : '' ?>"><a class="page-link" href="records?<?= e($queryBase) ?>&page=<?= $i ?>"><?= $i ?></a></li>
	<?php endfor; ?>
</ul></nav>
<?php endif; ?>
	</div>
</div>
