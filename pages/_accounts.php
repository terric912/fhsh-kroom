<?php
$today = date('Y-m-d');
$error = '';
$importErrors = [];
$importResult = '';
$batchCode = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ'), 0, 4);

function adminCount($pdo) {
	return (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
}
function deleteAccounts($pdo, $accounts) {
	$pdo->beginTransaction();
	$marks = implode(',', array_fill(0, count($accounts), '?'));
	foreach (['bookings', 'violations', 'users'] as $table) {
		$stmt = $pdo->prepare("DELETE FROM {$table} WHERE account IN ({$marks})");
		$stmt->execute($accounts);
	}
	$pdo->commit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	if ($action === 'import') {
		$file = $_FILES['csv'] ?? null;
		if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
			$importErrors[] = '請選擇 CSV 檔案。';
		} elseif (!str_ends_with(strtolower($file['name']), '.csv') || $file['size'] > 2 * 1024 * 1024) {
			$importErrors[] = '只接受 2MB 以內的 .csv 檔案。';
		} else {
			$content = file_get_contents($file['tmp_name']);
			if (!mb_check_encoding($content, 'UTF-8')) {
				$content = mb_convert_encoding($content, 'UTF-8', 'Big5');
			}
			$content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
			$rows = [];
			$seenAccounts = [];
			$seenClsNos = [];
			$shownZeroHint = false;
			foreach (preg_split('/\r\n|\r|\n/', trim($content)) as $i => $line) {
				if (trim($line) === '') continue;
				$cols = array_map('trim', str_getcsv($line));
				$account = trim($cols[0] ?? '', " \t\"'=");
				if ($i === 0 && !preg_match('/^\d+$/', $account)) continue; // 標題列
				$clsNo = $cols[1] ?? '';
				$name = $cols[2] ?? '';
				$lineNo = $i + 1;
				if (!preg_match('/^\d{6}$/', $account)) {
					$msg = "第 {$lineNo} 列：學號「{$cols[0]}」不是 6 碼。";
					if (preg_match('/^\d{5}$/', $account) && !$shownZeroHint) {
						$msg .= '可能是開頭的 0 被 Excel 吃掉，請把學號欄設文字格式或寫成 ="012345" 再存檔。';
						$shownZeroHint = true;
					}
					$importErrors[] = $msg;
				} elseif (!preg_match('/^\d{5}$/', $clsNo)) {
					$importErrors[] = "第 {$lineNo} 列：班級座號「{$clsNo}」不是 5 碼。";
				} elseif ($name === '' || mb_strlen($name) > 50) {
					$importErrors[] = "第 {$lineNo} 列：姓名空白或太長。";
				} elseif (isset($seenAccounts[$account])) {
					$importErrors[] = "第 {$lineNo} 列：學號 {$account} 在檔案裡重複。";
				} elseif (isset($seenClsNos[$clsNo])) {
					$importErrors[] = "第 {$lineNo} 列：班級座號 {$clsNo} 在檔案裡重複。";
				} else {
					$seenAccounts[$account] = true;
					$seenClsNos[$clsNo] = $account;
					$rows[] = [$account, $clsNo, $name];
				}
			}
			if (!$importErrors && !$rows) {
				$importErrors[] = '檔案裡沒有資料列。';
			}
			// 有任何錯誤或衝突，整批不匯
			if (!$importErrors) {
				$added = 0;
				$updated = 0;
				$pdo->beginTransaction();
				$stmt = $pdo->prepare('SELECT disabled_until FROM users WHERE account = ?');
				$insert = $pdo->prepare('INSERT INTO users (account, name, cls_no) VALUES (?, ?, ?)');
				$update = $pdo->prepare('UPDATE users SET name = ?, cls_no = ?, disabled_until = ? WHERE account = ?');
				foreach ($rows as [$account, $clsNo, $name]) {
					$stmt->execute([$account]);
					$disabled = $stmt->fetchColumn();
					if ($disabled === false) {
						$insert->execute([$account, $name, $clsNo]);
						$added++;
					} else {
						// 未知登入被停用到 2999 的，匯入後啟用；其他停權不動
						$update->execute([$name, $clsNo, $disabled === '2999-12-31' ? null : $disabled, $account]);
						$updated++;
					}
				}
				$pdo->commit();
				// 匯入後檢查班級座號重複，有重複在結果裡報告
				$dupCount = (int) $pdo->query('SELECT COUNT(*) FROM (SELECT cls_no FROM users WHERE cls_no IS NOT NULL GROUP BY cls_no HAVING COUNT(*) > 1) AS d')->fetchColumn();
				header('Location: _accounts?imported=' . $added . '&updated=' . $updated . '&dup=' . $dupCount);
				exit;
			}
		}
	} elseif ($action === 'save_account') {
		$account = trim((string) ($_POST['account'] ?? ''));
		$name = trim((string) ($_POST['name'] ?? ''));
		$clsNo = trim((string) ($_POST['cls_no'] ?? ''));
		$isStaff = isset($_POST['is_staff']) ? 1 : 0;
		$isAdmin = isset($_POST['is_admin']) ? 1 : 0;
		$disabled = (string) ($_POST['disabled_until'] ?? '');
		$isNew = ($_POST['is_new'] ?? '') === '1';
		$stmt = $pdo->prepare('SELECT * FROM users WHERE account = ?');
		$stmt->execute([$account]);
		$existing = $stmt->fetch();
		if ($account === '' || mb_strlen($account) > 50) {
			$error = '帳號空白或太長。';
		} elseif ($isNew && $existing) {
			$error = "帳號 {$account} 已存在。";
		} elseif (!$isNew && !$existing) {
			$error = "帳號 {$account} 不存在。";
		} elseif ($name === '' || mb_strlen($name) > 50) {
			$error = '姓名空白或太長。';
		} elseif ($clsNo !== '' && !preg_match('/^\d{5}$/', $clsNo)) {
			$error = '班級座號要是 5 碼，或留空（非學生）。';
		} elseif ($disabled !== '' && !validDate($disabled)) {
			$error = '停用日期不正確。';
		} elseif ($account === $currentUser['account'] && !$isAdmin) {
			$error = '不能拿掉自己的管理者身分。';
		} elseif ($account === $currentUser['account'] && $disabled !== '' && $disabled >= $today) {
			$error = '不能停用自己。';
		} elseif ($existing && $existing['is_admin'] && !$isAdmin && adminCount($pdo) <= 1) {
			$error = '至少要留一位管理者。';
		} else {
			if ($clsNo !== '') {
				$stmt = $pdo->prepare('SELECT account FROM users WHERE cls_no = ? AND account <> ?');
				$stmt->execute([$clsNo, $account]);
				$owner = $stmt->fetchColumn();
				if ($owner !== false) {
					$error = "班級座號 {$clsNo} 已被帳號 {$owner} 使用。";
				}
			}
			if ($error === '') {
				if ($isNew) {
					$stmt = $pdo->prepare('INSERT INTO users (account, name, cls_no, is_staff, is_admin, disabled_until) VALUES (?, ?, ?, ?, ?, ?)');
					$stmt->execute([$account, $name, $clsNo === '' ? null : $clsNo, $isStaff, $isAdmin, $disabled === '' ? null : $disabled]);
				} else {
					$stmt = $pdo->prepare('UPDATE users SET name = ?, cls_no = ?, is_staff = ?, is_admin = ?, disabled_until = ? WHERE account = ?');
					$stmt->execute([$name, $clsNo === '' ? null : $clsNo, $isStaff, $isAdmin, $disabled === '' ? null : $disabled, $account]);
				}
				header('Location: _accounts?q=' . urlencode($account));
				exit;
			}
		}
	} elseif ($action === 'delete_account') {
		$account = trim((string) ($_POST['account'] ?? ''));
		if ($account === $currentUser['account']) {
			$error = '不能刪除自己。';
		} elseif (trim((string) ($_POST['confirm'] ?? '')) !== $account) {
			$error = '學號不正確，未刪除。';
		} else {
			$stmt = $pdo->prepare('SELECT is_admin FROM users WHERE account = ?');
			$stmt->execute([$account]);
			if ($stmt->fetchColumn() && adminCount($pdo) <= 1) {
				$error = '至少要留一位管理者。';
			} else {
				deleteAccounts($pdo, [$account]);
				header('Location: _accounts');
				exit;
			}
		}
	} elseif (in_array($action, ['batch_delete', 'batch_disable', 'batch_enable'], true)) {
		$accounts = array_values(array_filter((array) ($_POST['accounts'] ?? []), 'is_string'));
		$accounts = array_diff($accounts, [$currentUser['account']]);
		if (!$accounts) {
			$error = '請先勾選帳號（自己不能被批次處理）。';
		} elseif ($action === 'batch_delete' && strtoupper(trim((string) ($_POST['confirm'] ?? ''))) !== strtoupper(trim((string) ($_POST['code'] ?? '')))) {
			$error = '確認碼不正確，未刪除。';
		} elseif ($action === 'batch_disable' && !validDate((string) ($_POST['disabled_until'] ?? ''))) {
			$error = '停用日期不正確。';
		} else {
			$marks = implode(',', array_fill(0, count($accounts), '?'));
			$stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE is_admin = 1 AND account IN ({$marks})");
			$stmt->execute($accounts);
			if ($action === 'batch_delete' && adminCount($pdo) - (int) $stmt->fetchColumn() < 1) {
				$error = '至少要留一位管理者，未刪除。';
			} elseif ($action === 'batch_delete') {
				deleteAccounts($pdo, $accounts);
				header('Location: _accounts?deleted=' . count($accounts));
				exit;
			} else {
				$disabled = $action === 'batch_disable' ? $_POST['disabled_until'] : null;
				$stmt = $pdo->prepare("UPDATE users SET disabled_until = ? WHERE account IN ({$marks})");
				$stmt->execute(array_merge([$disabled], $accounts));
				header('Location: _accounts?batched=' . count($accounts));
				exit;
			}
		}
	}
}
if (isset($_GET['imported'], $_GET['updated'])) {
	$importResult = '匯入完成：新增 ' . (int) $_GET['imported'] . ' 筆、更新 ' . (int) $_GET['updated'] . ' 筆。'
		. ((int) ($_GET['dup'] ?? 0) > 0 ? '注意：有 ' . (int) $_GET['dup'] . ' 個班級座號重複，見下方警告。' : '');
} elseif (isset($_GET['deleted'])) {
	$importResult = '已刪除 ' . (int) $_GET['deleted'] . ' 個帳號。';
} elseif (isset($_GET['batched'])) {
	$importResult = '已處理 ' . (int) $_GET['batched'] . ' 個帳號。';
}

// 班級座號重複警告（載入自動查）
$dupClsNos = $pdo->query('SELECT cls_no, GROUP_CONCAT(account) AS accounts FROM users WHERE cls_no IS NOT NULL GROUP BY cls_no HAVING COUNT(*) > 1 ORDER BY cls_no')->fetchAll();

// 各年級學號第一碼：以該年級學生最常見的第一碼為準
$cohortDigit = [];
foreach ([1, 2, 3] as $grade) {
	$stmt = $pdo->prepare('SELECT LEFT(account, 1) AS d, COUNT(*) AS c FROM users WHERE cls_no LIKE ? GROUP BY d ORDER BY c DESC LIMIT 1');
	$stmt->execute([$grade . '%']);
	$digit = $stmt->fetchColumn();
	if ($digit !== false) $cohortDigit[$grade] = $digit;
}

// 查詢：各條件獨立，一次只用一種
$users = null;
$queryLabel = '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	$where = '';
	$params = [];
	$order = 'account';
	$q = trim((string) ($_GET['q'] ?? ''));
	if ($q !== '' && preg_match('/^\d+$/', $q)) {
		if (strlen($q) === 1) {
			$grade = (int) $q;
			$queryLabel = $grade . ' 年級';
			$order = 'cls_no IS NULL, cls_no, account';
			if ($grade === 0) {
				$where = 'cls_no IS NULL';
			} elseif ($grade === 4) {
				$where = 'cls_no IS NOT NULL';
				if ($cohortDigit) {
					$where .= ' AND LEFT(account, 1) NOT IN (' . implode(',', array_fill(0, count($cohortDigit), '?')) . ')';
					$params = array_values($cohortDigit);
				}
			} elseif ($grade >= 1 && $grade <= 3) {
				$where = 'cls_no LIKE ?';
				$params = [$grade . '%'];
				if (isset($cohortDigit[$grade])) {
					$where .= ' AND LEFT(account, 1) = ?';
					$params[] = $cohortDigit[$grade];
				}
			} else {
				$queryLabel = '年級只有 0–4';
				$where = '1 = 0';
			}
		} elseif (strlen($q) === 3) {
			$where = 'cls_no LIKE ?';
			$params = [$q . '%'];
			$queryLabel = '班級 ' . $q;
			$order = 'cls_no';
		} elseif (strlen($q) === 5) {
			$where = 'cls_no = ?';
			$params = [$q];
			$queryLabel = '班級座號 ' . $q;
		} elseif (strlen($q) === 6) {
			$where = 'account = ?';
			$params = [$q];
			$queryLabel = '學號 ' . $q;
		} else {
			$queryLabel = '數字請輸入 1 碼年級、3 碼班級、5 碼班級座號或 6 碼學號';
			$where = '1 = 0';
		}
	} elseif ($q !== '') {
		$where = 'name LIKE ?';
		$params = ['%' . $q . '%'];
		$queryLabel = '姓名含「' . $q . '」';
	} elseif (($_GET['q_role'] ?? '') !== '') {
		$roles = [
			'staff' => ['工讀生', 'is_staff = 1'],
			'admin' => ['管理者', 'is_admin = 1'],
			'disabled' => ['停用中', 'disabled_until >= ?'],
		];
		if (isset($roles[$_GET['q_role']])) {
			[$queryLabel, $where] = $roles[$_GET['q_role']];
			if ($_GET['q_role'] === 'disabled') $params = [$today];
		}
	}
	if ($where !== '') {
		$stmt = $pdo->prepare("SELECT * FROM users WHERE {$where} ORDER BY {$order} LIMIT 1000");
		$stmt->execute($params);
		$users = $stmt->fetchAll();
	}
}
?>
<h1 class="h3 mb-3">帳號管理</h1>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($importResult !== ''): ?><div class="alert alert-success"><?= e($importResult) ?></div><?php endif; ?>
<?php if ($dupClsNos): ?>
<div class="alert alert-warning">班級座號重複：
	<?php foreach ($dupClsNos as $dup): ?><?= e($dup['cls_no']) ?>（<?= e($dup['accounts']) ?>）<?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card mb-4">
	<div class="card-header fw-semibold d-flex align-items-center">CSV 匯入
		<button type="button" class="btn btn-sm btn-success ms-auto" onclick="openAccountModal(null)">新增帳號</button>
	</div>
	<div class="card-body">
		<?php if ($importErrors): ?>
		<div class="alert alert-danger">整批未匯入，請修正後重傳：
			<ul class="mb-0"><?php foreach ($importErrors as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
		</div>
		<?php endif; ?>
		<form method="post" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center gap-2">
			<input type="hidden" name="action" value="import">
			<input class="form-control w-auto" type="file" name="csv" accept=".csv" required>
			<button class="btn btn-primary">匯入</button>
		</form>
		<p class="text-muted small mt-2 mb-0">三欄:學號(6碼)、班級座號(5碼)、姓名。可含標題列。</p>
	</div>
</div>

<div class="card mb-4">
	<div class="card-header fw-semibold">查詢</div>
	<div class="card-body d-flex flex-wrap gap-3">
		<form method="get" class="d-flex align-items-center gap-1">
			<input class="form-control w-auto" name="q" size="36" style="max-width:100%" placeholder="年級(1)/班級(3)/班級座號(5)/學號(6)/姓名" value="<?= e($_GET['q'] ?? '') ?>">
			<button class="btn btn-sm btn-outline-primary">查詢</button>
		</form>
		<form method="get" class="d-flex align-items-center gap-1">
			<label class="form-label mb-0"> / 身分別</label>
			<select class="form-select w-auto" name="q_role">
				<option value="staff" <?= (($_GET['q_role'] ?? '') === 'staff') ? 'selected' : '' ?>>工讀生</option>
				<option value="admin" <?= (($_GET['q_role'] ?? '') === 'admin') ? 'selected' : '' ?>>管理者</option>
				<option value="disabled" <?= (($_GET['q_role'] ?? '') === 'disabled') ? 'selected' : '' ?>>停用中</option>
			</select>
			<button class="btn btn-sm btn-outline-primary">查詢</button>
		</form>
	</div>
	<?php if ($users !== null): ?>
	<div class="card-body border-top">
		<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
			<span><?= e($queryLabel) ?>：共 <?= count($users) ?> 筆<?= count($users) >= 1000 ? '（只顯示前 1000 筆）' : '' ?></span>
			<button type="button" class="btn btn-sm btn-outline-secondary ms-auto" onclick="exportCsv()">匯出 CSV</button>
		</div>
		<form method="post" id="batchForm">
			<input type="hidden" name="action" id="batchAction" value="">
			<input type="hidden" name="confirm" id="batchConfirm" value="">
			<input type="hidden" name="code" value="<?= e($batchCode) ?>">
			<div class="table-responsive">
			<table class="table table-sm align-middle mb-2">
				<tr>
					<th><input class="form-check-input" type="checkbox" id="checkAll" title="全選／全不選"></th>
					<th>學號／帳號</th><th>班級座號</th><th>姓名</th><th>身分</th><th>最後登入</th><th>IP</th><th></th>
				</tr>
				<?php foreach ($users as $user): ?>
				<tr>
					<td><input class="form-check-input account-check" type="checkbox" name="accounts[]" value="<?= e($user['account']) ?>" <?= $user['account'] === $currentUser['account'] ? 'disabled title="自己不能被批次處理"' : '' ?>></td>
					<td><?= e($user['account']) ?></td>
					<td><?= e($user['cls_no'] ?? '—') ?></td>
					<td><?= e($user['name']) ?></td>
					<td>
						<?php if ($user['is_admin']): ?><span class="badge text-bg-danger">管理者</span><?php endif; ?>
						<?php if ($user['is_staff']): ?><span class="badge text-bg-info">工讀生</span><?php endif; ?>
						<?php if ($user['disabled_until'] && $user['disabled_until'] >= $today): ?><span class="badge text-bg-secondary">停用至 <?= e($user['disabled_until']) ?></span><?php endif; ?>
					</td>
					<td><?= e($user['last_login_at'] ?? '—') ?></td>
					<td><?= e($user['last_login_ip'] ?? '—') ?></td>
					<td class="text-end text-nowrap">
						<button type="button" class="btn btn-sm btn-outline-primary" onclick='openAccountModal(<?= json_encode($user, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>編輯</button>
						<?php if ($user['account'] !== $currentUser['account']): ?>
						<button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteAccount('<?= e($user['account']) ?>', '<?= e($user['name']) ?>')">刪除</button>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</table>
			</div>
			<div class="d-flex flex-wrap align-items-center gap-2 border rounded p-2 bg-light">
				<span class="text-muted small" id="checkedCount">已勾選 0 筆</span>
				<span class="d-flex align-items-center gap-1 ms-auto">
					<label class="form-label mb-0 small">停用至</label>
					<input class="form-control form-control-sm w-auto" type="date" name="disabled_until" id="batchDisabledUntil">
					<button type="button" class="btn btn-sm btn-outline-secondary" onclick="batchSubmit('batch_disable')">批次停用</button>
				</span>
				<button type="button" class="btn btn-sm btn-outline-success" onclick="batchSubmit('batch_enable')">批次啟用</button>
				<button type="button" class="btn btn-sm btn-outline-danger" onclick="batchSubmit('batch_delete')">批次刪除</button>
			</div>
		</form>
		<form method="post" id="deleteForm" class="d-none">
			<input type="hidden" name="action" value="delete_account">
			<input type="hidden" name="account" id="deleteAccountInput">
			<input type="hidden" name="confirm" id="deleteConfirmInput">
		</form>
	</div>
	<?php endif; ?>
</div>

<div class="modal fade" id="accountModal" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post">
				<input type="hidden" name="action" value="save_account">
				<input type="hidden" name="is_new" id="modalIsNew" value="1">
				<div class="modal-header">
					<h5 class="modal-title fw-bold" id="accountModalTitle">新增帳號</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
				</div>
				<div class="modal-body">
					<div class="mb-3"><input class="form-control" name="account" id="modalAccount" maxlength="50" required placeholder="學號6碼，或帳號"></div>
					<div class="mb-3"><input class="form-control" name="name" id="modalName" maxlength="50" required placeholder="姓名"></div>
					<div class="mb-3"><input class="form-control" name="cls_no" id="modalClsNo" maxlength="5" placeholder="班級座號5碼，或留空" pattern="[123][0-9]{4}" title="班級座號5碼，第一碼是1、2、3" onblur="reportValidity();"></div>
					<div class="form-check form-switch mb-2">
						<input class="form-check-input" type="checkbox" name="is_staff" id="modalStaff">
						<label class="form-check-label" for="modalStaff">工讀生</label>
					</div>
					<div class="form-check form-switch mb-2">
						<input class="form-check-input" type="checkbox" name="is_admin" id="modalAdmin">
						<label class="form-check-label" for="modalAdmin">管理者</label>
					</div>
					<div class="input-group"><span class="input-group-text">停用至</span><input class="form-control" type="date" name="disabled_until" id="modalDisabled"></div>
					<div class="text-muted small">※ 留空表示不停用。</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
					<button class="btn btn-primary">儲存</button>
				</div>
			</form>
		</div>
	</div>
</div>
<script>
let accountModal = null;
function openAccountModal(user) {
	document.getElementById('accountModalTitle').textContent = user ? '編輯帳號' : '新增帳號';
	document.getElementById('modalIsNew').value = user ? '0' : '1';
	const account = document.getElementById('modalAccount');
	account.value = user ? user.account : '';
	account.readOnly = !!user;
	document.getElementById('modalName').value = user ? user.name : '';
	document.getElementById('modalClsNo').value = user && user.cls_no ? user.cls_no : '';
	document.getElementById('modalStaff').checked = !!(user && +user.is_staff);
	document.getElementById('modalAdmin').checked = !!(user && +user.is_admin);
	document.getElementById('modalDisabled').value = user && user.disabled_until ? user.disabled_until : '';
	if (!accountModal) accountModal = new bootstrap.Modal(document.getElementById('accountModal'));
	accountModal.show();
}
function deleteAccount(account, name) {
	if (!confirm('確定要刪除帳號「' + account + ' ' + name + '」？訂位和違規紀錄也會一起刪除喔！')) return;
	if (prompt('第二次確認：請輸入學號「' + account + '」才能刪除') !== account) {
		alert('學號不正確，未刪除。');
		return;
	}
	document.getElementById('deleteAccountInput').value = account;
	document.getElementById('deleteConfirmInput').value = account;
	document.getElementById('deleteForm').submit();
}
const checks = () => [...document.querySelectorAll('.account-check:not(:disabled)')];
function updateCheckedCount() {
	const el = document.getElementById('checkedCount');
	if (el) el.textContent = '已勾選 ' + checks().filter(c => c.checked).length + ' 筆';
}
const checkAll = document.getElementById('checkAll');
if (checkAll) {
	checkAll.addEventListener('change', () => {
		checks().forEach(c => c.checked = checkAll.checked);
		updateCheckedCount();
	});
	checks().forEach(c => c.addEventListener('change', updateCheckedCount));
}
function batchSubmit(action) {
	const count = checks().filter(c => c.checked).length;
	if (count === 0) {
		alert('請先勾選帳號。');
		return;
	}
	if (action === 'batch_disable' && !document.getElementById('batchDisabledUntil').value) {
		alert('請先選停用日期。');
		return;
	}
	if (action === 'batch_delete') {
		if (!confirm('確定要刪除勾選的 ' + count + ' 個帳號？訂位和違規紀錄也會一起刪除喔！')) return;
		const code = '<?= e($batchCode) ?>';
		if ((prompt('第二次確認：請輸入隨機碼「' + code + '」才能刪除') || '').toUpperCase() !== code) {
			alert('隨機碼不正確，未刪除。');
			return;
		}
		document.getElementById('batchConfirm').value = code;
	} else if (!confirm('確定要' + (action === 'batch_disable' ? '停用' : '啟用') + '勾選的 ' + count + ' 個帳號？')) {
		return;
	}
	document.getElementById('batchAction').value = action;
	document.getElementById('batchForm').submit();
}
function exportCsv() {
	const rows = <?= json_encode($users ? array_map(fn($u) => [$u['account'], $u['cls_no'] ?? '', $u['name']], $users) : [], JSON_UNESCAPED_UNICODE) ?>;
	const csv = '\ufeff學號,班級座號,姓名\n' + rows.map(r =>
		'="' + r[0] + '",' + r[1] + ',"' + String(r[2]).replaceAll('"', '""') + '"').join('\n');
	const a = document.createElement('a');
	a.href = URL.createObjectURL(new Blob([csv], {type: 'text/csv'}));
	a.download = 'accounts.csv';
	a.click();
	URL.revokeObjectURL(a.href);
}
</script>
