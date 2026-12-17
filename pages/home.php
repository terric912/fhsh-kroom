<?php
/* 首頁：公告欄 */
$stmt = $pdo->prepare(
	'SELECT id, title, body, created_at, is_pinned FROM announcements'
	. ' WHERE show_until IS NULL OR show_until >= ?'
	. ' ORDER BY is_pinned DESC, created_at DESC'
);
$stmt->execute([date('Y-m-d H:i')]);
$announcements = $stmt->fetchAll();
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
			<div class="accordion-body"><?= nl2br(e($announcement['body'])) ?></div>
		</div>
	</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
