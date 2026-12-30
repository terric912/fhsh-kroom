<?php
$slotNames = array_map(fn($slot) => $slot['name'], SLOTS);
$notice = (string) ($_SESSION['notice'] ?? '');
unset($_SESSION['notice']);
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
$appealResults = [];
if ($violations) {
	$ids = implode(',', array_map(fn($v) => (int) $v['id'], $violations));
	foreach ($pdo->query("SELECT vio_id, result FROM appeals WHERE vio_id IN ({$ids})")->fetchAll() as $a) $appealResults[(int) $a['vio_id']] = $a['result'];
}
foreach ($violations as &$v) $v['appeal_result'] = $appealResults[(int) $v['id']] ?? null;
unset($v);
$queryBase = http_build_query(['from' => $from, 'to' => $to, 'per' => $per, 'tab' => $tab]);
$pages = $tab === 'violations' ? $vioPages : $bookPages;
$curPage = $tab === 'violations' ? $vioPage : $bookPage;
?>

<?php if ($notice !== ''): ?><div class="alert alert-info"><?= e($notice) ?></div><?php endif; ?>

<div class="card mb-3">
	<div class="card-header fw-bold">個人專區</div>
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
		<div class="table-responsive">
		<table class="table table-sm table-striped align-middle text-nowrap mb-0">
			<thead><tr><th style="width:120px">日期</th><th style="width:60px">時段</th><th style="width:60px">座位</th><th>狀態</th></tr></thead>
			<tbody>
		<?php foreach ($bookings as $b): ?>
			<tr>
				<td><?= e($b['book_date']) ?></td>
				<td><?= e($slotNames[$b['slot']] ?? $b['slot']) ?></td>
				<td><span class="badge text-bg-primary"><?= e($b['seat_no']) ?></span></td>
				<td><?= $b['cancelled_at'] === null ? '' : '<span class="badge text-bg-secondary">已取消</span>' ?></td>
				<td>
					<?php if ($b['cancelled_at']): ?>
					<span class="badge text-bg-secondary">已取消</span>
					<?php elseif ($b['book_date'] > $today || $isAdmin || ($b['book_date'] === $today && $nowTime < $cancelDeadlines[$b['slot']])): ?>
					<form method="post" class="ms-auto" onsubmit="return confirmSubmit(this, '<?php printf('確定取消 %s %s %s 的訂位？', e($b['book_date']), e($slotNames[$b['slot']]), e($b['seat_no'])); ?>')">
						<input type="hidden" name="action" value="cancel">
						<input type="hidden" name="id" value="<?= $b['id'] ?>">
						<button class="btn btn-sm btn-outline-danger">取消</button>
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
	<?php if ($violations === []): ?>
		<p class="text-muted p-3 mb-0">沒有違規紀錄。</p>
	<?php else: ?>
		<div class="table-responsive">
		<table class="table table-sm table-striped align-middle text-nowrap mb-0">
			<thead><tr><th style="width:120px">日期</th><th style="width:60px">時段</th><th style="width:60px">座位</th><th style="width:240px">違規</th><th>狀態</th></tr></thead>
			<tbody>
		<?php foreach ($violations as $v): ?>
			<tr>
				<td><?= e($v['vio_date']) ?></td>
				<td><?= e($v['slot'] !== null ? ($slotNames[$v['slot']] ?? $v['slot']) : '—') ?></td>
				<td><?= e($v['seat_no'] ?? '—') ?></td>
				<td><?= e($v['vio_rule']) ?></td>
				<td><div class="d-flex align-items-center gap-1">
				<?php if ($v['appeal_result'] === 'approved'): ?>
					<span class="badge text-bg-success">申訴通過</span>
				<?php elseif ($v['cleared_at'] !== null): ?>
					<span class="badge text-bg-secondary">已清除</span>
				<?php elseif ($v['appeal_result'] === 'pending'): ?>
					<span class="badge text-bg-info">申訴中</span>
				<?php else: ?>
					<?php if ($v['appeal_result'] === 'rejected'): ?><span class="badge text-bg-dark">申訴駁回</span><?php endif; ?>
					<?php if ((int) $v['points'] > 0): ?><span class="badge text-bg-secondary">記點 <?= $v['points'] ?></span><?php endif; ?>
					<?php if ((int) $v['suspend_days'] > 0): ?><span class="badge text-bg-danger">停權 <?= $v['suspend_days'] ?> 天</span><?php endif; ?>
					<?php if ((int) $v['cancel_days'] === -1): ?><span class="badge text-bg-warning">取消全部訂位</span>
					<?php elseif ((int) $v['cancel_days'] > 0): ?><span class="badge text-bg-warning">取消 <?= $v['cancel_days'] ?> 天訂位</span><?php endif; ?>
					<?php if (date('Y-m-d H:i') < penaltyEffectiveAt($v['created_at'],0,$penaltyTime)): ?>
						<span class="badge text-bg-light">處分尚未生效</span>
						<?php if ($appealEnabled && $v['appeal_result'] === null): ?>
						<form method="post" class="d-inline ms-auto" onsubmit="return appealViolation(this)">
							<input type="hidden" name="action" value="appeal_violation">
							<input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
							<input type="hidden" name="appeal_reason">
							<button class="btn btn-sm btn-info">申訴</button>
						</form>
						<?php endif; ?>
					<?php endif; ?>
				<?php endif; ?>
			</div></td>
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
			<li class="page-item <?= $i === $curPage ? 'active' : '' ?>"><a class="page-link" href="records?<?= e($queryBase) ?>&page=<?= $i ?>"><?= $i ?></a></li>
			<?php endfor; ?>
		</ul></nav>
	<?php endif; ?>
	</div>
</div>

<div class="card mb-3">
	<div class="card-header fw-bold" role="button" data-bs-toggle="collapse" data-bs-target="#navBody">導覽列設定</div>
	<div class="collapse" id="navBody">
		<form method="post">
		<div class="card-body">
			<input type="hidden" name="action" value="save_nav">
			<input type="hidden" name="nav_items" id="navItemsInput" value="<?= e(implode(',', navUserItems($currentUser))) ?>">
			<p class="text-muted small"><?= !empty($currentUser['is_admin'])
				? '勾選要放在手機底部導覽的項目，最多 5 項；可拖動預覽以調整順序。'
				: '可拖動預覽，調整手機底部導覽的順序。' ?></p>
			<div id="navPreview" class="d-flex text-center border rounded-pill shadow-sm py-2 mb-3" style="touch-action:none"></div>
		<?php if (!empty($currentUser['is_admin'])): foreach (navAllowedItems($currentUser) as $code => $item): ?>
			<div class="form-check">
				<input class="form-check-input nav-check" type="checkbox" id="nav-<?= e($code) ?>" value="<?= e($code) ?>"<?= in_array($code, navUserItems($currentUser), true) ? ' checked' : '' ?>>
				<label class="form-check-label" for="nav-<?= e($code) ?>"><?= e($item[0]) ?></label>
			</div>
		<?php endforeach; endif; ?>
		</div>
		<div class="card-footer d-flex">
			<button class="btn btn-primary ms-auto" id="navSave">儲存</button>
		</div>
		</form>
	</div>
</div>
<script>
let navOrder = <?= js(navUserItems($currentUser)) ?>;
const navLabels = <?= js(array_map(fn($item) => [$item[0], $item[2]], navAllowedItems($currentUser))) ?>;
function navSync() {
	getElm('navItemsInput').value = navOrder.join(',');
	queryAll('.nav-check').forEach(check => check.disabled = !check.checked && navOrder.length >= 5);
	getElm('navSave').disabled = navOrder.length === 0;
	getElm('navPreview').innerHTML = navOrder.map(code =>
		`<div class="flex-fill nav-drag" data-code="${code}" style="cursor:grab;user-select:none"><i class="bi ${navLabels[code][1]} d-block fs-5"></i>${navLabels[code][0]}</div>`).join('')
		|| '<div class="flex-fill text-muted">尚未勾選</div>';
	queryAll('.nav-drag').forEach(el => el.addEventListener('pointerdown', navDragStart));
}
function navDragStart(event) {
	const el = event.currentTarget;
	const code = el.dataset.code;
	const move = e => {
		const target = document.elementFromPoint(e.clientX, e.clientY)?.closest('.nav-drag');
		if (!target || target.dataset.code === code) return;
		const from = navOrder.indexOf(code);
		const to = navOrder.indexOf(target.dataset.code);
		navOrder.splice(to, 0, navOrder.splice(from, 1)[0]);
		navSync();
	};
	const up = () => {
		document.removeEventListener('pointermove', move);
		document.removeEventListener('pointerup', up);
	};
	document.addEventListener('pointermove', move);
	document.addEventListener('pointerup', up);
}
queryAll('.nav-check').forEach(check => check.addEventListener('change', () => {
	navOrder = check.checked ? [...navOrder, check.value] : navOrder.filter(code => code !== check.value);
	navSync();
}));
navSync();
</script>
