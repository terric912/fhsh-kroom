<?php
// 輸出文字前跳脫，避免 XSS。
function e($text) {
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}
