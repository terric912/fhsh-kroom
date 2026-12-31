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

<?php if ($currentUser !== null && $myToday !== []): ?>
<div class="card mb-3">
	<div class="card-header fw-bold" role="button" data-bs-toggle="collapse" data-bs-target="#myTodayBody">今日訂位（<?= e($today) ?> 週<?= WEEKDAY_NAMES[date('w')] ?>）</div>
	<div class="collapse<?= $myToday !== []? " show":"" ?>" id="myTodayBody">
	<div class="card-body">
		<div class="d-flex flex-wrap gap-2">
			<?php foreach ($slotNames as $s => $slotName): ?>
			<?php if (!isset($myToday[$s])) continue; ?>
			<span class="border rounded px-2 py-1">
				<?= $slotName ?>：
				<strong class="badge fs-6 text-bg-primary"><?= e($myToday[$s]['seat_no']) ?></strong>
				<?php if ($isAdmin || $nowTime < $cancelDeadlines[$s]): ?>
				<form method="post" class="d-inline" onsubmit="return confirmSubmit(this, '<?php printf('確定取消 %s %s %s 的訂位？', e($today), e($slotName), e($myToday[$s]['seat_no'])); ?>')">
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
							<a href="<?= ANNOUNCE_IMG_URL . e($image['file_name']) ?>" target="_blank"><img src="<?= ANNOUNCE_IMG_URL . e($image['file_name']) ?>" class="img-fluid rounded announce-img"></a>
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

<?php if ($currentUser !== null && $isActive && $suspendedUntil === null && $gradeError === ''): ?>
<div class="card mb-3" id="booking">
	<div class="card-header fw-bold d-flex align-items-center">
		<span class="flex-grow-1" role="button" data-bs-toggle="collapse" data-bs-target="#bookingBody"><i class="bi <?= NAV_ITEMS['booking'][2] ?> me-2"></i>我要訂位</span>
	<?php if ($longtermEnabled): ?>
		<a class="btn btn-sm btn-outline-info" href="longterm">長期訂位</a>
	<?php endif; ?>
	</div>
	<div class="card-body collapse" id="bookingBody">
		<form method="get" action="#booking" class="d-flex flex-wrap align-items-end gap-2 mb-3">
			<div><label class="form-label mb-1" for="dateInput">日期</label>
				<input type="date" class="form-control" id="dateInput" name="date" value="<?= e($date) ?>"
					min="<?= e($minDate) ?>" <?= $maxDate !== null ? 'max="' . e($maxDate) . '"' : '' ?> onchange="this.form.submit()">
			</div>
			<div><label class="form-label mb-1">時段</label>
				<div class="btn-group d-block" role="group">
					<?php foreach ($slotNames as $s => $slotName): ?>
					<a class="btn btn-<?= $s === $slot ? 'primary' : 'outline-primary' ?>"
						href="./?date=<?= e($date) ?>&slot=<?= $s ?>&room=<?= e($room) ?><?= $proxyCode !== '' ? '&proxy=' . e($proxyCode) : '' ?>#booking"><?= $slotName ?></a>
					<?php endforeach; ?>
				</div>
			</div>
			<input type="hidden" name="slot" value="<?= e($slot) ?>">
			<input type="hidden" name="room" value="<?= e($room) ?>">
			<?php if ($proxyCode !== ''): ?><input type="hidden" name="proxy" value="<?= e($proxyCode) ?>"><?php endif; ?>
		</form>
		<?php if ($isAdmin): ?>
		<form method="get" action="#booking" class="d-flex flex-wrap align-items-center gap-2 mb-3">
			<input type="hidden" name="date" value="<?= e($date) ?>">
			<input type="hidden" name="slot" value="<?= e($slot) ?>">
			<input type="hidden" name="room" value="<?= e($room) ?>">
			<div class="form-check form-switch mb-0">
				<input class="form-check-input" type="checkbox" id="proxySwitch" <?= $proxyCode !== '' ? 'checked' : '' ?> onchange="getElm('proxyBox').classList.toggle('d-none', !this.checked); if (!this.checked) { queryOne('#proxyBox input').disabled = true; this.form.submit(); }">
				<label class="form-check-label" for="proxySwitch">代學生訂位</label>
			</div>
			<span id="proxyBox" class="d-flex gap-2 <?= $proxyCode === '' ? 'd-none' : '' ?>">
				<input class="form-control" name="proxy" value="<?= e($proxyCode) ?>" placeholder="學號 6 碼或班級座號 5 碼" pattern="[0-9]{5,6}" title="學號 6 碼或班級座號 5 碼">
				<button class="btn btn-outline-primary text-nowrap">查詢</button>
			</span>
			<?php if ($proxyCode !== '' && $proxyStudent === null): ?>
				<span class="badge text-bg-warning">找不到這個學生（<?= e($proxyCode) ?>）</span>
			<?php elseif ($proxyStudent !== null): ?>
				<?php if ((int) $proxyStudent['is_active'] !== 1): ?>
				<span class="badge text-bg-secondary"><?= e($proxyStudent['name']) ?>（<?= e($proxyStudent['account']) ?>）停用中</span>
				<?php elseif ($proxyStudent['suspended_until']): ?>
				<span class="badge text-bg-danger">代 <?= e($proxyStudent['name']) ?>（<?= e($proxyStudent['account']) ?> 停權中）訂位</span>
				<?php else: ?>
				<span class="badge text-bg-success">代 <?= e($proxyStudent['name']) ?>（<?= e($proxyStudent['account']) ?>）訂位</span>
				<?php endif; ?>
			<?php endif; ?>
		</form>
		<?php endif; ?>

		<ul class="nav nav-tabs mb-3">
		<?php foreach ($rooms as $r): ?>
			<li class="nav-item">
			<?php if (empty($roomOpen[$r['code']]) && !$isAdmin): ?>
				<span class="nav-link disabled">
			<?php else: ?>
				<a class="nav-link <?= $r['code'] === $room ? 'active' : '' ?>"
					href="./?date=<?= e($date) ?>&slot=<?= e($slot) ?>&room=<?= e($r['code']) ?><?= $proxyCode !== '' ? '&proxy=' . e($proxyCode) : '' ?>#booking">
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
				<?php if ($proxyStudent !== null): ?><span class="badge text-bg-success">代訂</span><?php endif; ?>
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
					$proxyMine = $proxyStudent && $isBooked && $bookedSeats[$seatNo]['account'] === $proxyStudent['account'] && $bookedSeats[$seatNo]['create_by'] === $account;
					$bookable = !$isBooked && $cell['status'] !== SEAT_DISABLED
						&& ($proxyCode !== '' ? $proxyStudent && (int) $proxyStudent['is_active'] === 1 : ($canBook && $mySeat === null && ($cell['status'] === SEAT_AVAILABLE || ($cell['status'] === SEAT_RESERVED && $isAdmin))));
					$state = $isMine ? SEAT_MINE : ($isBooked ? SEAT_BOOKED : $cell['status']);
					$color = SEAT_COLORS[$state][1];
				?>
				<button type="button" class="btn btn-<?= $proxyMine ? 'success' : $color ?> px-0 seat-btn" <?= ($bookable || $proxyMine) ? '' : 'disabled' ?>
					<?php if ($proxyMine): ?>onclick='confirmProxyCancel(<?= js($seatNo) ?>, <?= (int) $bookedSeats[$seatNo]['id'] ?>)'<?php elseif ($bookable): ?>onclick='<?= $proxyStudent ? 'submitBook' : 'confirmBook' ?>(<?= js($seatNo) ?>)'<?php endif; ?>><?= e($seatNo) ?></button>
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
			<li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-violations" type="button">近兩週違規</button></li>
			<li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-bookings" type="button">近兩週訂位</button></li>
		</ul>
		<div class="tab-content">
			<div class="tab-pane fade show active" id="tab-violations">
				<?php if ($myViolations === []): ?>
				<p class="text-muted mb-0">近兩週沒有違規紀錄。</p>
				<?php else: ?>
				<div class="table-responsive">
				<table class="table table-sm table-striped align-middle text-nowrap mb-0">
					<thead><tr><th style="width:120px">日期</th><th style="width:60px">時段</th><th style="width:60px">座位</th><th style="width:240px">違規</th><th>狀態</th></tr></thead>
					<tbody>
					<?php foreach ($myViolations as $v): ?>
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
								<?php if ((int) $v['points'] > 0): ?><span class="badge text-bg-secondary">記點 <?= (int) $v['points'] ?></span><?php endif; ?>
								<?php if ((int) $v['suspend_days'] > 0): ?><span class="badge text-bg-danger">停權 <?= (int) $v['suspend_days'] ?> 天</span><?php endif; ?>
								<?php if ((int) $v['cancel_days'] === -1): ?><span class="badge text-bg-warning">取消全部訂位</span>
								<?php elseif ((int) $v['cancel_days'] > 0): ?><span class="badge text-bg-warning">取消 <?= (int) $v['cancel_days'] ?> 天訂位</span><?php endif; ?>
								<?php if (date('Y-m-d H:i') < penaltyEffectiveAt($v['created_at'], 0, $penaltyTime)): ?>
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
			</div>
			<div class="tab-pane fade" id="tab-bookings">
				<?php if ($recentBookings === []): ?>
				<p class="text-muted mb-0">近兩週沒有訂位紀錄。</p>
				<?php else: ?>
				<div class="table-responsive">
				<table class="table table-sm table-striped align-middle text-nowrap mb-0">
					<thead><tr><th style="width:120px">日期</th><th style="width:60px">時段</th><th style="width:60px">座位</th><th>狀態</th></tr></thead>
					<tbody>
					<?php foreach ($recentBookings as $booking): ?>
					<tr>
						<td><?= e($booking['book_date']) ?> 週<?= WEEKDAY_NAMES[date('w', strtotime($booking['book_date']))] ?></td>
						<td><?= $slotNames[$booking['slot']] ?></td>
						<td><span class="badge text-bg-primary"><?= e($booking['seat_no']) ?></span></td>
						<td>
							<?php if ($booking['cancelled_at']): ?>
							<span class="badge text-bg-secondary">已取消</span>
							<?php elseif ($booking['book_date'] > $today || $isAdmin || ($booking['book_date'] === $today && $nowTime < $cancelDeadlines[$booking['slot']])): ?>
							<form method="post" class="ms-auto" onsubmit="return confirmSubmit(this, '<?php printf('確定取消 %s %s %s 的訂位？', e($booking['book_date']), e($slotNames[$booking['slot']]), e($booking['seat_no'])); ?>')">
								<input type="hidden" name="action" value="cancel">
								<input type="hidden" name="id" value="<?= $booking['id'] ?>">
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
			</div>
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
	<?php if ($proxyCode !== ''): ?><input type="hidden" name="proxy" value="<?= e($proxyCode) ?>"><?php endif; ?>
</form>
<form method="post" id="proxyCancelForm" class="d-none">
	<input type="hidden" name="action" value="proxy_cancel">
	<input type="hidden" name="id" id="proxyCancelId">
	<input type="hidden" name="date" value="<?= e($date) ?>">
	<input type="hidden" name="slot" value="<?= e($slot) ?>">
	<input type="hidden" name="room" value="<?= e($room) ?>">
	<input type="hidden" name="proxy" value="<?= e($proxyCode) ?>">
</form>
<script>
async function confirmBook(seatNo) {
	if (!await confirmModal(`訂位確認：<?= e($date) . $slotNames[$slot] ?> ${seatNo}\n你確定知道不可以帶食物和飲料進Ｋ館嗎？`)) return;
	submitBook(seatNo);
}
function submitBook(seatNo) {
	getElm('bookSeatNo').value = seatNo;
	getElm('bookForm').submit();
}
async function confirmProxyCancel(seatNo, id) {
	if (!await confirmModal(`取消代訂：${seatNo}？`)) return;
	getElm('proxyCancelId').value = id;
	getElm('proxyCancelForm').submit();
}
</script>
