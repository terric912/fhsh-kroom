<?php
require __DIR__ . '/../src/home-data.php';
require __DIR__ . '/../src/booking.php';
?>
<?php if ($notice !== ''): ?><div class="alert alert-info"><?= e($notice) ?></div><?php endif; ?>
<?php if ($currentUser !== null): ?>
	<?php if (!$isActive): ?>
<div class="alert alert-secondary mb-2">帳號停用中，不能訂位。</div>
	<?php elseif ($suspendedUntil !== null): ?>
<div class="alert alert-danger mb-2">違規暫停訂位至 <?= e($suspendedUntil) ?>。</div>
	<?php elseif ($gradeError !== ''): ?>
<div class="alert alert-warning mb-2"><?= e($gradeError) ?></div>
	<?php endif; ?>
<?php endif; ?>

<?php if ($currentUser !== null && ($myToday !== [] || !$isActive || $suspendedUntil !== null)): ?>
<div class="card mb-3">
	<div class="card-header fw-bold" role="button" data-bs-toggle="collapse" data-bs-target="#myTodayBody">我的訂位（<?= e($today) ?> 週<?= $weekdayNames[date('w')] ?>）</div>
	<div class="collapse<?= $myToday !== []? " show":"" ?>" id="myTodayBody">
	<div class="card-body">
		<div class="d-flex flex-wrap gap-2">
			<?php foreach ($slotNames as $s => $slotName): ?>
			<?php if (!isset($myToday[$s])) continue; ?>
			<span class="border rounded px-2 py-1">
				<?= $slotName ?>：
				<strong class="badge fs-6 text-bg-primary"><?= e($myToday[$s]['seat_no']) ?></strong>
				<?php if ($isAdmin || $nowTime < $cancelDeadlines[$s]): ?>
				<form method="post" class="d-inline" onsubmit="return confirm('確定取消 <?= e($today) ?> <?= $slotName ?> <?= e($myToday[$s]['seat_no']) ?> 的訂位？')">
					<input type="hidden" name="action" value="cancel">
					<input type="hidden" name="id" value="<?= $myToday[$s]['id'] ?>">
					<button class="btn btn-link text-danger"><i class="bi bi-trash"></i></button>
				</form>
				<?php else: ?>
				<span class="text-muted small">已過取消截止</span>
				<?php endif; ?>
			</span>
			<?php endforeach; ?>
		</div>
	</div>
	</div>
</div>
<?php endif; ?>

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
							<a href="<?= ANNOUNCE_IMG_URL . e($image['file_name']) ?>" target="_blank"><img src="img/announce/<?= e($image['file_name']) ?>" class="img-fluid rounded announce-img"></a>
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

<?php if ($currentUser !== null && $isActive && $gradeError === ''): ?>
<div class="card mb-3" id="booking">
	<div class="card-header fw-bold" role="button" data-bs-toggle="collapse" data-bs-target="#bookingBody">我要訂位</div>
	<div class="card-body collapse show" id="bookingBody">
		<form method="get" class="d-flex flex-wrap align-items-end gap-2 mb-3">
			<div><label class="form-label mb-1" for="dateInput">日期</label>
				<input type="date" class="form-control" id="dateInput" name="date" value="<?= e($date) ?>"
					min="<?= e($minDate) ?>" <?= $maxDate !== null ? 'max="' . e($maxDate) . '"' : '' ?> onchange="this.form.submit()">
			</div>
			<div><label class="form-label mb-1">時段</label>
				<div class="btn-group d-block" role="group">
					<?php foreach ($slotNames as $s => $slotName): ?>
					<a class="btn btn-<?= $s === $slot ? 'primary' : 'outline-primary' ?>"
						href="./?date=<?= e($date) ?>&slot=<?= $s ?>&room=<?= e($room) ?>"><?= $slotName ?></a>
					<?php endforeach; ?>
				</div>
			</div>
			<input type="hidden" name="slot" value="<?= e($slot) ?>">
			<input type="hidden" name="room" value="<?= e($room) ?>">
		</form>

		<ul class="nav nav-tabs mb-3">
		<?php foreach ($rooms as $r): ?>
			<li class="nav-item">
			<?php if (empty($roomOpen[$r['code']]) && !$isAdmin): ?>
				<span class="nav-link disabled">
			<?php else: ?>
				<a class="nav-link <?= $r['code'] === $room ? 'active' : '' ?>"
					href="./?date=<?= e($date) ?>&slot=<?= e($slot) ?>&room=<?= e($r['code']) ?>">
			<?php endif; ?>
					<?= e($r['name']) ?>
					<?php if (empty($roomOpen[$r['code']])): ?>
					<span class="badge text-bg-secondary">未開放</span>
					<?php else: ?>
					<span class="badge text-bg-success">剩 <?= $remaining[$r['code']] ?> 位</span>
					<?php endif; ?>
				<?php if (empty($roomOpen[$r['code']]) && !$isAdmin): ?></span><?php else: ?></a><?php endif; ?>
			</li>
		<?php endforeach; ?>
		</ul>

	<?php if ($room === ''): ?>
		<p class="text-muted">目前沒有場館。</p>
	<?php elseif (empty($roomOpen[$room]) && !$isAdmin): ?>
		<div class="alert alert-secondary">本時段未開放<?= !empty($roomReasons[$room]) ? '：' . e($roomReasons[$room]) : '' ?>。</div>
	<?php elseif ($slotEnded): ?>
		<div class="alert alert-secondary">這個時段已經結束。</div>
	<?php else: ?>
		<div class="overflow-auto d-grid seat-grid-wrap">
			<div class="d-flex flex-wrap gap-2 mb-2 small">
				<?php foreach (SEAT_COLORS as [$label, $color]): ?>
				<span class="badge text-bg-<?= $color ?>"><?= $label ?></span>
				<?php endforeach; ?>
			</div>
			<style>.seat-grid { grid-template-columns: <?= e(implode(' ', $gridCols)) ?>; }</style>
			<div class="d-grid gap-1 seat-grid">
			<?php foreach ($cells as $cell): ?>
			<?php if ($cell['cell_type'] !== SEAT): ?>
				<span class="text-muted text-center small align-self-center"><?= $cell['cell_type'] === AISLE ? '' : e($cell['cell_type']) ?></span>
			<?php else: ?>
				<?php
					$seatNo = $cell['seat_no'];
					$isMine = $seatNo === $mySeat;
					$isBooked = isset($bookedSeats[$seatNo]);
					$bookable = $canBook && !$isBooked && $mySeat === null
						&& ($cell['status'] === SEAT_AVAILABLE || ($cell['status'] === SEAT_RESERVED && $isAdmin));
					$state = $isMine ? SEAT_MINE : ($isBooked ? SEAT_BOOKED : $cell['status']);
					$color = SEAT_COLORS[$state][1];
				?>
				<button type="button" class="btn btn-<?= $color ?> px-0 seat-btn" <?= $bookable ? '' : 'disabled' ?>
					<?php if ($bookable): ?>onclick='confirmBook(<?= js($seatNo) ?>)'<?php endif; ?>><?= e($seatNo) ?></button>
			<?php endif; ?>
			<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
	</div>
</div>
<?php endif; ?>

<?php if ($currentUser !== null): ?>
<div class="card mb-3">
	<div class="card-header fw-bold" role="button" data-bs-toggle="collapse" data-bs-target="#myStatusBody">我的近況</div>
	<div class="collapse show" id="myStatusBody">
	<div class="card-body">
		<ul class="nav nav-tabs mb-3" role="tablist">
			<li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-violations" type="button">近日違規</button></li>
			<li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-week0" type="button">本週訂位</button></li>
			<li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-week1" type="button">下週訂位</button></li>
		</ul>
		<div class="tab-content">
			<div class="tab-pane fade show active" id="tab-violations">
				<?php if ($myViolations === []): ?>
				<p class="text-muted mb-0">近日沒有違規紀錄。</p>
				<?php else: ?>
				<ul class="list-group list-group-flush">
					<?php foreach ($myViolations as $v): ?>
					<li class="list-group-item d-flex flex-wrap align-items-center gap-2 <?= $v['cleared_at'] ? 'text-muted' : '' ?>">
						<span><?= e($v['vio_date']) ?></span>
						<span class="vio-name"><?= e($v['vio_rule']) ?></span>
						<span class="ms-auto d-flex flex-wrap justify-content-start gap-2">
						<?php if ((int) $v['points'] > 0): ?><span class="badge text-bg-secondary">記點 <?= (int) $v['points'] ?></span><?php endif; ?>
						<?php if ((int) $v['suspend_days'] > 0): ?><span class="badge text-bg-danger">停權 <?= (int) $v['suspend_days'] ?> 天</span><?php endif; ?>
						<?php if ((int) $v['cancel_days'] !== 0): ?><span class="badge text-bg-warning">取消 <?= (int) $v['cancel_days'] === -1 ? '全部訂位' : "{$v['cancel_days']} 天訂位" ?></span><?php endif; ?>
						<?php if ($v['cleared_at']): ?><span class="badge text-bg-secondary">已清除</span><?php endif; ?>
						</span>
					</li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
			</div>
			<?php foreach ([0, 1] as $week): ?>
			<div class="tab-pane fade" id="tab-week<?= $week ?>">
				<?php if ($weekBookings[$week] === []): ?>
				<p class="text-muted mb-0">這週沒有訂位紀錄。</p>
				<?php else: ?>
				<ul class="list-group list-group-flush">
					<?php foreach ($weekBookings[$week] as $booking): ?>
					<li class="list-group-item d-flex align-items-center gap-2 <?= $booking['cancelled_at'] ? 'text-muted' : '' ?>">
						<span><?= e($booking['book_date']) ?> 週<?= $weekdayNames[date('w', strtotime($booking['book_date']))] ?></span>
						<span><?= $slotNames[$booking['slot']] ?></span>
						<span class="badge text-bg-primary"><?= e($booking['seat_no']) ?></span>
						<?php if ($booking['cancelled_at']): ?>
						<span class="badge text-bg-secondary">已取消</span>
						<?php elseif ($booking['book_date'] > $today || $isAdmin
							|| ($booking['book_date'] === $today && $nowTime < $cancelDeadlines[$booking['slot']])): ?>
						<form method="post" class="ms-auto" onsubmit="return confirm('確定取消 <?= e($booking['book_date']) ?> <?= $slotNames[$booking['slot']] ?> <?= e($booking['seat_no']) ?> 的訂位？')">
							<input type="hidden" name="action" value="cancel">
							<input type="hidden" name="id" value="<?= $booking['id'] ?>">
							<button class="btn btn-sm btn-outline-danger">取消</button>
						</form>
						<?php endif; ?>
					</li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
			</div>
			<?php endforeach; ?>
		</div>
	</div>
	</div>
</div>
<?php endif; ?>

<form method="post" id="bookForm" class="d-none">
	<input type="hidden" name="action" value="book">
	<input type="hidden" name="date" value="<?= e($date) ?>">
	<input type="hidden" name="slot" value="<?= e($slot) ?>">
	<input type="hidden" name="seat_no" id="bookSeatNo">
</form>
<script>
function confirmBook(seatNo) {
	const text = `訂位確認：<?= e($date) . $slotNames[$slot] ?> ${seatNo}\n你確定知道不可以帶食物和飲料進Ｋ館嗎？`;
	if (!confirm(text)) return;
	document.getElementById('bookSeatNo').value = seatNo;
	document.getElementById('bookForm').submit();
}
</script>
