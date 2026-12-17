<?php
/* 首頁：公告欄 */
$stmt = $pdo->prepare(
	'SELECT id, title, body, created_at, is_pinned FROM announcements'
	. ' WHERE show_until IS NULL OR show_until >= ?'
	. ' ORDER BY is_pinned DESC, created_at DESC'
);
$stmt->execute([date('Y-m-d H:i')]);
$announcements = $stmt->fetchAll();
$images = [];
foreach ($pdo->query('SELECT * FROM announcement_images ORDER BY announcement_id, sort_no')->fetchAll() as $image) {
	$images[$image['announcement_id']][] = $image;
}
?>
<h1 class="h3 mb-3">最新公告</h1>
<?php if ($announcements === []): ?>
<p class="text-muted">目前沒有公告。</p>
<?php else: ?>
<div class="accordion" id="announcements">
<?php foreach ($announcements as $announcement): ?>
	<div class="accordion-item">
		<h2 class="accordion-header">
			<button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#announcement-<?= $announcement['id'] ?>">
				<?= $announcement['is_pinned'] ? '<i class="bi bi-pin-angle-fill text-danger me-1" title="置頂"></i>' : '' ?>
				<?= e($announcement['title']) ?>
				<?= strtotime($announcement['created_at']) >= strtotime('-7 days') ? '<span class="badge text-bg-warning badge-new ms-2"><span>N</span><span>E</span><span>W</span></span>' : '' ?>
				<span class="text-muted small ms-auto"><?= e($announcement['created_at']) ?></span>
			</button>
		</h2>
		<div id="announcement-<?= $announcement['id'] ?>" class="accordion-collapse collapse" data-bs-parent="#announcements">
			<div class="accordion-body">
				<?= nl2br(e($announcement['body'])) ?>
				<?php foreach ($images[$announcement['id']] ?? [] as $image): ?>
				<figure class="mt-2 mb-0">
					<a href="<?= ANNOUNCE_IMG_URL . e($image['file_name']) ?>" target="_blank"><img src="img/announce/<?= e($image['file_name']) ?>" class="img-fluid rounded" style="max-height: 300px"></a>
					<?php if ($image['caption']): ?><figcaption class="text-muted small"><?= e($image['caption']) ?></figcaption><?php endif; ?>
				</figure>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
