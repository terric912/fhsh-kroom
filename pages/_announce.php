<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	$id = (int) ($_POST['id'] ?? 0);
	if ($action === 'save') {
		$title = trimStr($_POST, 'title');
		$body = trimStr($_POST, 'body');
		$isPinned = isset($_POST['is_pinned']) ? 1 : 0;
		$showUntil = isset($_POST['show_until_enabled']) ? (trimStr($_POST, 'show_until') ?: null) : null;
		if ($showUntil !== null) {
			$showUntil = str_replace('T', ' ', $showUntil); //input datetime-local to mysql datetime
		}
		if ($title !== '' && $body !== '') {
			if ($id > 0) {
				$stmt = $pdo->prepare('UPDATE announcements SET title = ?, body = ?, is_pinned = ?, show_until = ? WHERE id = ?');
				$stmt->execute([$title, $body, $isPinned, $showUntil, $id]);
				writeLog($pdo, $currentUser['account'], 'edit_announce', "#{$id} {$title}");
			} else {
				$stmt = $pdo->prepare('INSERT INTO announcements (title, body, created_at, is_pinned, show_until, created_by) VALUES (?, ?, NOW(), ?, ?, ?)');
				$stmt->execute([$title, $body, $isPinned, $showUntil, $currentUser['account']]);
				$id = (int) $pdo->lastInsertId();
				writeLog($pdo, $currentUser['account'], 'add_announce', "#{$id} {$title}");
			}
			foreach ((array) ($_POST['caption'] ?? []) as $imageId => $caption) {
				$stmt = $pdo->prepare('UPDATE announcement_images SET caption = ? WHERE id = ? AND announcement_id = ?');
				$stmt->execute([trim((string) $caption) ?: null, (int) $imageId, $id]);
			}
			if (!empty($_FILES['images']['name'][0])) {
				$dir = ANNOUNCE_IMG_DIR;
				if (!is_dir($dir)) mkdir($dir, 0775, true);
				$types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
				$stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_no), 0) FROM announcement_images WHERE announcement_id = ?');
				$stmt->execute([$id]);
				$sortNo = (int) $stmt->fetchColumn();
				foreach ($_FILES['images']['tmp_name'] as $i => $tmp) {
					if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK || $_FILES['images']['size'][$i] > ANNOUNCE_IMG_MAX_SIZE) continue;
					$info = getimagesize($tmp);
					if ($info === false || !isset($types[$info[2]])) continue;
					$fileName = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $types[$info[2]];
					if (move_uploaded_file($tmp, $dir . $fileName)) {
						$stmt = $pdo->prepare('INSERT INTO announcement_images (announcement_id, file_name, caption, sort_no) VALUES (?, ?, NULL, ?)');
						$stmt->execute([$id, $fileName, ++$sortNo]);
					}
				}
			}
		}
	} elseif ($action === 'delete' && $id > 0) {
		$stmt = $pdo->prepare('SELECT file_name FROM announcement_images WHERE announcement_id = ?');
		$stmt->execute([$id]);
		foreach ($stmt->fetchAll() as $image) {
			@unlink(ANNOUNCE_IMG_DIR . $image['file_name']);
		}
		$stmt = $pdo->prepare('DELETE FROM announcement_images WHERE announcement_id = ?');
		$stmt->execute([$id]);
		$stmt = $pdo->prepare('DELETE FROM announcements WHERE id = ?');
		$stmt->execute([$id]);
		if ($stmt->rowCount() > 0) writeLog($pdo, $currentUser['account'], 'delete_announce', "#{$id}");
	} elseif ($action === 'delete_image' && $id > 0) {
		$stmt = $pdo->prepare('SELECT file_name FROM announcement_images WHERE id = ?');
		$stmt->execute([$id]);
		if ($fileName = $stmt->fetchColumn()) {
			@unlink(ANNOUNCE_IMG_DIR . $fileName);
			$stmt = $pdo->prepare('DELETE FROM announcement_images WHERE id = ?');
			$stmt->execute([$id]);
			writeLog($pdo, $currentUser['account'], 'delete_announce_image', "#{$id}");
		}
	}
	redirect('_announce');
}

$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
	$stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ?');
	$stmt->execute([$editId]);
	$edit = $stmt->fetch() ?: null;
}
$announcements = $pdo->query('SELECT * FROM announcements ORDER BY is_pinned DESC, created_at DESC')->fetchAll();
$images = [];
foreach ($pdo->query('SELECT * FROM announcement_images ORDER BY announcement_id, sort_no')->fetchAll() as $image) {
	$images[$image['announcement_id']][] = $image;
}
?>
<h1 class="h3 mb-3">公告管理</h1>
<form method="post" enctype="multipart/form-data" class="card mb-4">
	<div class="card-body">
		<input type="hidden" name="action" value="save">
		<input type="hidden" name="id" value="<?= e($edit['id'] ?? 0) ?>">
		<div class="mb-3">
			<label class="form-label">標題</label>
			<input class="form-control" name="title" maxlength="100" required value="<?= e($edit['title'] ?? '') ?>">
		</div>
		<div class="mb-3">
			<label class="form-label">內文</label>
			<textarea class="form-control" name="body" rows="5" required><?= e($edit['body'] ?? '') ?></textarea>
		</div>
		<div class="mb-3">
			<label class="form-label">圖片（可多選，jpg/png/gif/webp，單張 5MB 內）</label>
			<input class="form-control" type="file" name="images[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple>
		</div>
		<?php foreach ($images[$edit['id'] ?? 0] ?? [] as $image): ?>
		<div class="d-flex align-items-center gap-2 mb-2">
			<img src="<?= ANNOUNCE_IMG_URL . e($image['file_name']) ?>" class="img-thumbnail" style="max-height: 80px">
			<input class="form-control" name="caption[<?= $image['id'] ?>]" maxlength="100" placeholder="圖說" value="<?= e($image['caption'] ?? '') ?>">
			<button type="button" class="btn btn-sm btn-outline-danger text-nowrap" onclick="deleteImage(<?= $image['id'] ?>)">刪除圖片</button>
		</div>
		<?php endforeach; ?>
		<div class="form-check form-switch mb-3">
			<input class="form-check-input" type="checkbox" name="is_pinned" id="is_pinned" <?= !empty($edit['is_pinned']) ? 'checked' : '' ?>>
			<label class="form-check-label" for="is_pinned">置頂</label>
		</div>
		<div class="form-check form-switch mb-3 d-flex align-items-center gap-2">
			<input class="form-check-input" type="checkbox" name="show_until_enabled" id="show_until_enabled" <?= !empty($edit['show_until']) ? 'checked' : '' ?> onchange="getElm('show_until').disabled = !this.checked;">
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
			<span class="fw-semibold<?= $announcement['show_until'] && $announcement['show_until'] < date('Y-m-d H:i') ? ' text-decoration-line-through text-muted' : '' ?>"><?= e($announcement['title']) ?></span>
			<?= $announcement['show_until'] ? '<span class="badge text-bg-light text-nowrap">顯示至 ' . e(substr($announcement['show_until'], 0, 16)) . '</span>' : '' ?>
			<span class="text-muted small ms-auto text-nowrap"><?= e($announcement['created_by']) ?>@<?= e(substr($announcement['created_at'], 0, 16)) ?></span>
			<a class="btn btn-sm btn-outline-primary text-nowrap" href="_announce?edit=<?= e($announcement['id']) ?>">編輯</a>
			<button class="btn btn-sm btn-outline-danger text-nowrap" onclick="deleteAnnouncement(<?= $announcement['id'] ?>)">刪除</button>
		</div>
		<div class="px-3 py-2">
			<?= nl2br(e($announcement['body'])) ?>
			<?php foreach ($images[$announcement['id']] ?? [] as $image): ?>
			<figure class="mt-2 mb-0">
				<a href="<?= ANNOUNCE_IMG_URL . e($image['file_name']) ?>" target="_blank"><img src="<?= ANNOUNCE_IMG_URL . e($image['file_name']) ?>" class="img-fluid rounded" style="max-height: 300px"></a>
				<?php if ($image['caption']): ?><figcaption class="text-muted small"><?= e($image['caption']) ?></figcaption><?php endif; ?>
			</figure>
			<?php endforeach; ?>
		</div>
	</div>
<?php endforeach; ?>
</div>
<script>
async function deleteImage(id) {
	if(await confirmModal('確定刪除這張圖片？')) fetch('_announce', { method: 'POST', body: new URLSearchParams({ action: 'delete_image', id }) }).then(() => location.reload());
}
async function deleteAnnouncement(id) {
	if(await confirmModal('確定刪除這則公告？')) fetch('_announce', { method: 'POST', body: new URLSearchParams({ action: 'delete', id }) }).then(() => location.reload());
}
</script>