<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	$id = (int) ($_POST['id'] ?? 0);
	if ($action === 'save') {
		$title = trim((string) ($_POST['title'] ?? ''));
		$body = trim((string) ($_POST['body'] ?? ''));
		$isPinned = isset($_POST['is_pinned']) ? 1 : 0;
		$showUntil = isset($_POST['show_until_enabled']) ? (trim((string) ($_POST['show_until'] ?? '')) ?: null) : null;
		if ($showUntil !== null) {
			$showUntil = str_replace('T', ' ', $showUntil); //input datetime-local to mysql datetime
		}
		if ($title !== '' && $body !== '') {
			if ($id > 0) {
				$stmt = $pdo->prepare('UPDATE announcements SET title = ?, body = ?, is_pinned = ?, show_until = ? WHERE id = ?');
				$stmt->execute([$title, $body, $isPinned, $showUntil, $id]);
			} else {
				$stmt = $pdo->prepare('INSERT INTO announcements (title, body, created_at, is_pinned, show_until, created_by) VALUES (?, ?, NOW(), ?, ?, ?)');
				$stmt->execute([$title, $body, $isPinned, $showUntil, $currentUser['account']]);
			}
		}
	} elseif ($action === 'delete' && $id > 0) {
		$stmt = $pdo->prepare('DELETE FROM announcements WHERE id = ?');
		$stmt->execute([$id]);
	}
	header('Location: _announce');
	exit;
}

$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
	$stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ?');
	$stmt->execute([$editId]);
	$edit = $stmt->fetch() ?: null;
}
$announcements = $pdo->query('SELECT * FROM announcements ORDER BY is_pinned DESC, created_at DESC')->fetchAll();
?>
<h1 class="h3 mb-3">公告管理</h1>
<form method="post" class="card mb-4">
	<div class="card-body">
		<input type="hidden" name="action" value="save">
		<input type="hidden" name="id" value="<?= e($edit['id'] ?? 0) ?>">
		<div class="mb-3">
			<label class="form-label">標題</label>
			<input class="form-control" name="title" maxlength="200" required value="<?= e($edit['title'] ?? '') ?>">
		</div>
		<div class="mb-3">
			<label class="form-label">內文</label>
			<textarea class="form-control" name="body" rows="5" required><?= e($edit['body'] ?? '') ?></textarea>
		</div>
		<div class="form-check form-switch mb-3">
			<input class="form-check-input" type="checkbox" name="is_pinned" id="is_pinned" <?= !empty($edit['is_pinned']) ? 'checked' : '' ?>>
			<label class="form-check-label" for="is_pinned">置頂</label>
		</div>
		<div class="form-check form-switch mb-3 d-flex align-items-center gap-2">
			<input class="form-check-input" type="checkbox" name="show_until_enabled" id="show_until_enabled" <?= !empty($edit['show_until']) ? 'checked' : '' ?> onchange="document.getElementById('show_until').disabled = !this.checked;">
			<label class="form-check-label" for="show_until_enabled"> 顯示公告到</label>
			<input class="form-control d-inline-block w-auto" type="datetime-local" name="show_until" id="show_until" <?= empty($edit['show_until']) ? 'disabled' : '' ?> value="<?= e(!empty($edit['show_until']) ? str_replace(' ', 'T', substr($edit['show_until'], 0, 16)) : '') ?>">
			會自動下架
		</div>
		<div class="text-end">
			<?php if ($edit): ?><a class="btn btn-outline-secondary" href="_announce">取消編輯</a><?php endif; ?>
			<button class="btn btn-primary"><?= $edit ? '儲存修改' : '新增公告' ?></button>
		</div>
	</div>
</form>
<div class="list-group">
<?php foreach ($announcements as $announcement): ?>
	<div class="list-group-item p-0 overflow-hidden">
		<div class="d-flex flex-wrap align-items-center gap-2 bg-body-secondary px-3 py-2">
			<?= $announcement['is_pinned'] ? '<i class="bi bi-pin-angle-fill text-danger" title="置頂"></i>' : '' ?>
			<span class="fw-semibold"><?= e($announcement['title']) ?></span>
			<?= $announcement['show_until'] ? '<span class="badge text-bg-light text-nowrap">顯示至 ' . e(substr($announcement['show_until'], 0, 16)) . '</span>' : '' ?>
			<span class="text-muted small ms-auto text-nowrap"><?= e($announcement['created_by']) ?>@<?= e(substr($announcement['created_at'], 0, 16)) ?></span>
			<a class="btn btn-sm btn-outline-primary text-nowrap" href="_announce?edit=<?= e($announcement['id']) ?>">編輯</a>
			<button class="btn btn-sm btn-outline-danger text-nowrap" onclick="deleteAnnouncement(<?= $announcement['id'] ?>)">刪除</button>
		</div>
		<div class="px-3 py-2"><?= nl2br(e($announcement['body'])) ?></div>
	</div>
<?php endforeach; ?>
</div>
<script>
function deleteAnnouncement(id) {
	if(confirm('確定刪除這則公告？')) fetch('_announce', { method: 'POST', body: new URLSearchParams({ action: 'delete', id }) }).then(() => location.reload());
}
</script>