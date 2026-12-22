<?php
// 輸出文字前跳脫，避免 XSS。
function e($text) {
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// 把 PHP 值轉成可直接放進 onclick 的 JS 值，引號不會被姓名內容弄壞。
// 注意 onclick='...js()...' 要用單引號！
function js($value) {
	return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);
}

// 檢查日期是不是 YYYY-MM-DD 格式且真實存在（例如 2 月 30 日不算）。
function validDate($date) {
	return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}
