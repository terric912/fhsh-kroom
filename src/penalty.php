<?php
// 處分生效時間：登記隔天設定時間；申訴駁回後取原生效時間與審核時間較晚者。
function penaltyEffectiveAt($createdAt, $reviewedAt, $penaltyTime) {
	$original = date("Y-m-d {$penaltyTime}:00", strtotime(date('Y-m-d', strtotime($createdAt)) . ' +1 day'));
	return max($original, $reviewedAt ?? $original);
}

// 執行處分：登記隔天生效，取消生效日起的訂位（cancel_days -1 全部、0 不取消）。
// 任何人開頁時在 init.php 呼叫；執行過的標 executed_at，不會重複執行。
function executeDueViolations($pdo, $penaltyTime) {
	$stmt = $pdo->query("SELECT v.*, a.reviewed_at FROM violations v LEFT JOIN appeals a ON a.vio_id = v.id
			 WHERE v.cleared_at IS NULL AND v.executed_at IS NULL AND (a.result IS NULL OR a.result <> 'pending')");
	$due = [];
	foreach ($stmt->fetchAll() as $v) {
		$effectiveAt = penaltyEffectiveAt($v['created_at'], $v['reviewed_at'], $penaltyTime);
		if ($effectiveAt <= date('Y-m-d H:i:s')) $due[] = $v + ['effective_date' => date('Y-m-d', strtotime($effectiveAt))];
	}
	foreach ($due as $v) {
		$cancelDays = (int) $v['cancel_days'];
		$cancelled = 0;
		if ($cancelDays !== 0) {
			$sql = "UPDATE bookings SET cancelled_at = NOW(), cancel_by = ? WHERE account = ? AND cancelled_at IS NULL AND book_date >= ?";
			$params = ["#{$v['id']}", $v['account'], $v['effective_date']];
			if ($cancelDays > 0) {
				$lastDay = $cancelDays - 1;
				$sql .= ' AND book_date <= ?';
				$params[] = date('Y-m-d', strtotime("{$v['effective_date']} +{$lastDay} days"));
			}
			$stmt = $pdo->prepare($sql);
			$stmt->execute($params);
			$cancelled = $stmt->rowCount();
		}
		$pdo->prepare('UPDATE violations SET executed_at = NOW() WHERE id = ?')->execute([$v['id']]);
		writeLog($pdo, $v['account'], 'execute_vio', "#{$v['id']}，取消訂位 {$cancelled} 筆");
	}
}

// 自動審核申訴：設定天數到就通過或駁回，0 天不執行；兩個都有設以天數小者優先。
function autoReviewAppeals($pdo, $db, $appealEnabled) {
	if (!$appealEnabled) return;
	$approveDays = (int) $db->setting('appeal_auto_approve_days', '0');
	$rejectDays = (int) $db->setting('appeal_auto_reject_days', '0');
	if ($approveDays <= 0 && $rejectDays <= 0) return;
	$approve = (0 < $approveDays) && ($approveDays <= $rejectDays || $rejectDays <= 0);
	$days = $approve ? $approveDays : $rejectDays;
	$stmt = $pdo->prepare("SELECT v.id, v.account, v.created_at FROM violations v JOIN appeals a ON a.vio_id = v.id
			 WHERE v.cleared_at IS NULL AND a.result = 'pending' AND a.created_at + INTERVAL ? DAY <= NOW()");
	$stmt->execute([$days]);
	foreach ($stmt->fetchAll() as $v) {
		if ($approve) {
			$pdo->prepare("UPDATE violations SET cleared_by = '系統自動', cleared_at = NOW(), clear_reason = '申訴通過（自動）' WHERE id = ?")->execute([$v['id']]);
		}
		$pdo->prepare("UPDATE appeals SET result = ?, reviewed_by = '系統自動', reviewed_at = NOW() WHERE vio_id = ? AND result = 'pending'")
			->execute([$approve ? 'approved' : 'rejected', $v['id']]);
		writeLog($pdo, $v['account'], $approve ? 'approve_appeal' : 'reject_appeal', "#{$v['id']} (自動)");
	}
}
