<?php
require __DIR__ . '/../src/home-data.php';
?>
<div class="card mb-3">
	<div class="card-header fw-bold"<?= $currentUser !== null ? ' role="button" data-bs-toggle="collapse" data-bs-target="#announceBody"' : '' ?>>公告欄</div>
	<div class="card-body p-0 collapse show" id="announceBody">
	<?php if ($announcements === []): ?>
		<p class="text-muted p-3 mb-0">目前沒有公告。</p>
	<?php else: ?>
		<div class="accordion accordion-flush" id="announcements">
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
	</div>
</div>
