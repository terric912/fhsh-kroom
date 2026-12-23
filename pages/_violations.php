<?php
$slotNames = ['AM' => '早', 'PM' => '午', 'NT' => '晚'];
$error = '';
$notice = '';
$failedList = [];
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
		$ruleTitle = trim((string) ($_POST['title'] ?? ''));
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
				header('Location: _violations#rules');
				exit;
			} catch (PDOException $e) {
				$ruleError = '違規名稱可能重複，未儲存。';
			}
		}
	} elseif ($action === 'delete_rule') {
		$stmt = $pdo->prepare('DELETE FROM violation_rules WHERE id = ?');
		$stmt->execute([(int) ($_POST['id'] ?? 0)]);
		header('Location: _violations#rules');
		exit;
	} elseif ($action === 'clear_violation') {
		$id = (int) ($_POST['id'] ?? 0);
		$reason = trim((string) ($_POST['clear_reason'] ?? ''));
		$stmt = $pdo->prepare('UPDATE violations SET cleared_by = ?, cleared_at = NOW(), clear_reason = ? WHERE id = ? AND cleared_at IS NULL');
		$stmt->execute([$currentUser['account'], $reason === '' ? null : $reason, $id]);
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
	}
}
// 紀錄查詢：文字查姓名，5 碼班級座號，6 碼學號
$q = trim((string) ($_GET['q'] ?? ''));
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
$stmt = $pdo->prepare("SELECT v.*, u.name, u.cls_no FROM violations v LEFT JOIN users u ON u.account = v.account {$whereSql} ORDER BY v.vio_date DESC, v.id DESC {$limitSql}");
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
	<div class="card-header fw-semibold">違規紀錄</div>
	<div class="card-body">
		<form method="get" class="d-flex flex-wrap align-items-center gap-2 mb-3">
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
		<table class="table table-sm align-middle">
			<?php $ths = ['日期', '學號', '班級座號', '姓名', '座位', '違規', '記點', '停權', '取消', '登記', '狀態', '功能']; ?>
			<tr><th><?= join('</th><th>', $ths) ?></th></tr>
			<?php foreach ($violations as $v): ?>
			<tr class="<?= $v['cleared_at'] ? 'text-muted' : '' ?>">
				<td class="text-nowrap"><?= e($v['vio_date']) ?></td>
				<td><?= e($v['account']) ?></td>
				<td><?= e($v['cls_no'] ?? '') ?></td>
				<td><?= e($v['name'] ?? '') ?></td>
				<td class="text-nowrap"><?= e($v['seat_no'] ?? '') ?><?= $v['slot'] ? ' ' . e($slotNames[$v['slot']] ?? $v['slot']) : '' ?></td>
				<td><?= e($v['vio_rule']) ?></td>
				<td><?= (int) $v['points'] ?></td>
				<td><?= (int) $v['suspend_days'] ?> 天</td>
				<td><?= (int) $v['cancel_days'] === -1 ? '全部訂位' : "{$v['cancel_days']} 天訂位" ?></td>
				<td class="text-nowrap small"><?= e($v['created_by']) ?><br><?= e($v['created_at']) ?></td>
				<td class="text-nowrap small">
					<?php if ($v['cleared_at']): ?>已清除<br><?= e($v['cleared_by']) ?> <?= e($v['cleared_at']) ?><?= $v['clear_reason'] ? '<br>' . e($v['clear_reason']) : '' ?>
					<?php else: ?><span class="badge text-bg-danger">未清除</span><?php endif; ?>
				</td>
				<td>
					<?php if (!$v['cleared_at']): ?>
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
		</table>
		</div>
		<?php if ($pages > 1): ?>
		<nav><ul class="pagination pagination-sm mb-0">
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
	<div class="card-body">
		<?php if ($rules): ?>
		<div class="list-group">
			<?php foreach ($rules as $rule): ?>
			<div class="list-group-item d-flex flex-wrap align-items-center gap-2<?= $rule['is_active'] ? '' : ' text-muted' ?>">
				<span class="fw-semibold" style="width:10rem;"><?= e($rule['title']) ?></span>
				<span class="badge text-bg-secondary">記點 <?= (int) $rule['points'] ?></span>
				<span class="badge text-bg-danger">停權 <?= (int) $rule['suspend_days'] ?> 天</span>
				<span class="badge text-bg-warning">取消 <?= (int) $rule['cancel_days'] === -1 ? '全部訂位' : "{$rule['cancel_days']} 天訂位" ?></span>
				<?php if (!$rule['is_active']): ?><span class="badge text-bg-secondary">停用中</span><?php endif; ?>
				<span class="ms-auto d-inline-flex gap-1">
					<button type="button" class="btn btn-sm btn-outline-primary" onclick='openRule(<?= js($rule) ?>)'>編輯</button>
					<form method="post" class="d-inline" onsubmit="return confirm('確定刪除這條規則？已登記的紀錄不受影響。')">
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
function getElm(id) { return document.getElementById(id); }

let ruleModal = null;
function openRule(data = null) {
	getElm('ruleModalTitle').textContent = data ? '編輯規則' : '新增規則';
	getElm('ruleId').value = data ? data.id : '';
	getElm('ruleTitle').value = data ? data.title : '';
	getElm('rulePoints').value = data ? data.points : 0;
	getElm('ruleSuspend').value = data ? data.suspend_days : 0;
	getElm('ruleCancel').value = data ? data.cancel_days : 0;
	getElm('ruleActive').checked = data ? data.is_active == 1 : true;
	ruleModal ??= new bootstrap.Modal(getElm('ruleModal'));
	ruleModal.show();
}
<?php if ($ruleError !== ''): ?>
document.addEventListener('DOMContentLoaded', () => {
	ruleModal = new bootstrap.Modal(getElm('ruleModal'));
	ruleModal.show();
});
<?php endif; ?>

function clearViolation(form) {
	const reason = prompt('清除這筆違規？原因選填，取消則不清除。');
	if (reason === null) return false;
	form.querySelector('[name=clear_reason]').value = reason.trim();
	return true;
}
</script>