<?php
const SLOT_AM = 'AM';
const SLOT_PM = 'PM';
const SLOT_NT = 'NT';
const SLOTS = [
	SLOT_AM => ['name' => '早上', 'short' => '早'],
	SLOT_PM => ['name' => '下午', 'short' => '午'],
	SLOT_NT => ['name' => '晚上', 'short' => '晚'],
];

// 處罰生效時間預設值，之後改讀系統設定。
const PENALTY_EFFECTIVE_TIME = '13:00';

const SEAT = '座';
const AISLE = '道';
const CELL_TYPES = [SEAT => 'success', AISLE => 'secondary', '門' => 'primary', '柱' => 'dark', '櫃' => 'warning', '廁' => 'info'];

const SEAT_AVAILABLE = 'available';
const SEAT_DISABLED = 'disabled';
const SEAT_RESERVED = 'reserved';
const SEAT_STATUS = [
	SEAT_AVAILABLE => ['可用', 'success'],
	SEAT_DISABLED => ['停用', 'secondary'],
	SEAT_RESERVED => ['保留', 'warning'],
];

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
