<?php
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	if ($action === 'save_grades') {
		$stmt = $pdo->prepare('INSERT INTO grade_settings (grade, open_start, open_end, book_days, long_days) VALUES (?, ?, ?, ?, ?)
			ON DUPLICATE KEY UPDATE open_start = VALUES(open_start), open_end = VALUES(open_end), book_days = VALUES(book_days), long_days = VALUES(long_days)');
		foreach ([1, 2, 3] as $grade) {
			$start = (string) ($_POST["open_start_{$grade}"] ?? '');
			$end = (string) ($_POST["open_end_{$grade}"] ?? '');
			$bookDays = (int) ($_POST["book_days_{$grade}"] ?? 0);
			$longDays = (int) ($_POST["long_days_{$grade}"] ?? 0);
			if ($start === '' || $end === '' || $start > $end || $bookDays < 0 || $longDays < 0) {
				$error = "{$grade} 年級設定有誤：開放起訖日必填且開始不可晚於截止，天數不可為負。";
				break;
			}
			$stmt->execute([$grade, $start, $end, $bookDays, $longDays]);
		}
		if ($error === '') {
			writeLog($pdo, $realUser['account'], 'save_settings', '儲存年級設定');
			redirect('_settings?saved=grades');
		}
	} elseif ($action === 'save_site') {
		$siteTitleInput = trimStr($_POST, 'site_title');
		$googleHd = trimStr($_POST, 'google_hd');
		$googleClientIdInput = trimStr($_POST, 'google_client_id');
		$logDays = (int) ($_POST['log_retention_days'] ?? 0);
		$appealEnabledInput = isset($_POST['appeal_enabled']);
		$autoApproveDays = (int) ($_POST['appeal_auto_approve_days'] ?? $db->setting('appeal_auto_approve_days', '0'));
		$autoRejectDays = (int) ($_POST['appeal_auto_reject_days'] ?? $db->setting('appeal_auto_reject_days', '0'));
		$times = [];
		foreach (['am', 'pm', 'nt'] as $key) {
			$times["cancel_deadline_{$key}"] = (string) ($_POST["cancel_deadline_{$key}"] ?? '');
			$times["slot_end_{$key}"] = (string) ($_POST["slot_end_{$key}"] ?? '');
		}
		$times['penalty_effective_time'] = (string) ($_POST['penalty_effective_time'] ?? '');
		$pendingAppeals = $appealEnabled && !$appealEnabledInput
			? (int) $pdo->query("SELECT COUNT(*) FROM appeals WHERE result = 'pending'")->fetchColumn() : 0;
		if ($pendingAppeals > 0) {
			$error = "尚有 {$pendingAppeals} 筆申訴中的案件，不能關閉申訴功能。";
		} elseif ($siteTitleInput === '' || in_array('', $times, true) || min($logDays, $autoApproveDays, $autoRejectDays) < 0) {
			$error = '站台標題與各時間不能空白，紀錄保留天數不可為負。';
		} else {
			$db->setSetting('site_title', $siteTitleInput);
			$db->setSetting('google_hd', $googleHd);
			$db->setSetting('google_client_id', $googleClientIdInput);
			$db->setSetting('log_retention_days', (string) $logDays);
			$db->setSetting('appeal_enabled', $appealEnabledInput ? '1' : '0');
			$db->setSetting('longterm_enabled', isset($_POST['longterm_enabled']) ? '1' : '0');
			$db->setSetting('appeal_auto_approve_days', (string) $autoApproveDays);
			$db->setSetting('appeal_auto_reject_days', (string) $autoRejectDays);
			foreach ($times as $name => $value) $db->setSetting($name, $value);
			writeLog($pdo, $realUser['account'], 'save_settings', '儲存系統設定');
			redirect('_settings?saved=site');
		}
	}
}
$grades = [];
foreach ($pdo->query('SELECT * FROM grade_settings')->fetchAll() as $row) {
	$grades[(int) $row['grade']] = $row;
}
?>
<h1 class="h4 mb-3">系統設定</h1>
<?php if (($_GET['saved'] ?? '') !== ''): ?><div class="alert alert-success">已儲存。</div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="card mb-3">
	<div class="card-header fw-bold">年級設定</div>
	<form method="post">
	<div class="card-body">
			<input type="hidden" name="action" value="save_grades">
			<?php foreach ([1, 2, 3] as $grade): $g = $grades[$grade] ?? ['open_start' => '', 'open_end' => '', 'book_days' => 0, 'long_days' => 0]; ?>
			<div class="fw-bold mb-2 bg-info-subtle"><?= $grade ?> 年級</div>
			<div class="row g-2 mb-3">
				<div class="col-6 col-md-3"><label class="form-label">訂位開放日</label><input type="date" class="form-control" name="open_start_<?= $grade ?>" value="<?= e($g['open_start']) ?>" required></div>
				<div class="col-6 col-md-3"><label class="form-label">訂位截止日</label><input type="date" class="form-control" name="open_end_<?= $grade ?>" value="<?= e($g['open_end']) ?>" required></div>
				<div class="col-6 col-md-3"><label class="form-label">平常可訂位天數</label><input type="number" class="form-control" name="book_days_<?= $grade ?>" value="<?= (int) $g['book_days'] ?>" min="1" required></div>
				<div class="col-6 col-md-3 long-days"><label class="form-label">長期訂位天數</label><input type="number" class="form-control" name="long_days_<?= $grade ?>" value="<?= (int) $g['long_days'] ?>" min="0" required placeholder="0 表示不能長期訂位"></div>
			</div>
			<?php endforeach; ?>
	</div>
	<div class="card-footer d-flex"><button class="btn btn-primary ms-auto">儲存年級設定</button></div>
	</form>
</div>

<div class="card mb-3">
	<div class="card-header fw-bold">站台設定</div>
	<form method="post">
		<div class="card-body">
			<input type="hidden" name="action" value="save_site">
			<div class="mb-3">
				<label class="form-label">站台標題</label>
				<input class="form-control" name="site_title" value="<?= e($db->setting('site_title')) ?>" required>
			</div>
			<div class="mb-3">
				<label class="form-label">Google 登入網域</label>
				<input class="form-control" name="google_hd" value="<?= e($db->setting('google_hd')) ?>">
			</div>
			<div class="mb-3">
				<label class="form-label">Google Client ID</label>
				<input class="form-control" name="google_client_id" value="<?= e($db->setting('google_client_id')) ?>">
			</div>
			<div class="mb-3">
				<label class="form-label">操作紀錄保留天數</label>
				<input type="number" class="form-control" name="log_retention_days" value="<?= e($db->setting('log_retention_days', '365')) ?>" min="0" placeholder="0 表示不自動清除操作紀錄" required>
			</div>
			<div class="form-check form-switch mb-3">
				<input type="checkbox" class="form-check-input" id="appealEnabled" name="appeal_enabled" value="1" <?= $appealEnabled ? 'checked' : '' ?> onchange="toggleAppealDays(this.checked)">
				<label class="form-check-label" for="appealEnabled">啟用違規申訴功能</label>
			</div>
			<div class="row g-2 mb-3" id="appealDays" <?= $appealEnabled ? '' : 'style="display:none"' ?>>
				<div class="col-6"><label class="form-label">申訴自動通過日數</label>
					<input type="number" class="form-control" name="appeal_auto_approve_days" value="<?= e($db->setting('appeal_auto_approve_days', '0')) ?>" min="0" placeholder="0 表示不自動核准" required></div>
				<div class="col-6"><label class="form-label">申訴自動駁回日數</label>
					<input type="number" class="form-control" name="appeal_auto_reject_days" value="<?= e($db->setting('appeal_auto_reject_days', '0')) ?>" min="0" placeholder="0 表示不自動駁回" required></div>
				<div class="text-danger small">※兩者相同(皆不為0)視為自動通過；否則天數少的優先執行。</div>
			</div>
			<div class="form-check form-switch mb-3">
				<input type="checkbox" class="form-check-input" id="longtermEnabled" name="longterm_enabled" value="1" <?= $longtermEnabled ? 'checked' : '' ?> onchange="toggleLongterm(this.checked)">
				<label class="form-check-label" for="longtermEnabled">啟用長期訂位功能</label>
				<div class="text-danger small" id="longtermHint">※記得設定各年級長期訂位天數。</div>
			</div>
			<div class="mb-3">
				<label class="form-label">處分生效時間（登記隔天）</label>
				<input type="time" class="form-control" name="penalty_effective_time" value="<?= e($penaltyTime) ?>" required>
			</div>
			<div class="fw-bold mb-2 bg-info-subtle">訂位時間</div>
			<?php foreach (SLOTS as $slot => $info): $key = strtolower($slot); ?>
			<div class="row g-2 mb-2">
				<div class="col-2 d-flex align-items-center"><?= $info['name'] ?></div>
				<div class="col-5"><label class="form-label">取消截止</label><input type="time" class="form-control" name="cancel_deadline_<?= $key ?>" value="<?= e($db->setting("cancel_deadline_{$key}", $info['deadline'])) ?>" required></div>
				<div class="col-5"><label class="form-label">時段結束</label><input type="time" class="form-control" name="slot_end_<?= $key ?>" value="<?= e($db->setting("slot_end_{$key}", $info['end'])) ?>" required></div>
			</div>
			<?php endforeach; ?>
		</div>
		<div class="card-footer d-flex"><button class="btn btn-primary ms-auto">儲存系統設定</button></div>
	</form>
</div>
<script>
function toggleAppealDays(on) {
	const box = getElm('appealDays');
	box.style.display = on ? '' : 'none';
	box.querySelectorAll('input').forEach(input => input.disabled = !on);
}
toggleAppealDays(getElm('appealEnabled').checked);
function toggleLongterm(on) {
	getElm('longtermHint').classList.toggle("d-none", !on);
	queryAll('.long-days').forEach(x => x.classList.toggle("d-none", !on));
}
toggleLongterm(getElm('longtermEnabled').checked);
</script>
