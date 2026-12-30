<?php
// 執行處分：登記隔天生效，取消生效日起的訂位（cancel_days -1 全部、0 不取消）。
// 任何人開頁時在 init.php 呼叫；執行過的標 executed_at，不會重複執行。
function executeDueViolations($pdo, $penaltyTime) {
	$stmt = $pdo->prepare("SELECT id, account, cancel_days, DATE(created_at) + INTERVAL 1 DAY AS effective_date FROM violations
			 WHERE cleared_at IS NULL AND executed_at IS NULL AND TIMESTAMP(DATE(created_at) + INTERVAL 1 DAY, CONCAT(?, ':00')) <= NOW()");
	$stmt->execute([$penaltyTime]);
	$due = $stmt->fetchAll();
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
