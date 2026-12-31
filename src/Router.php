<?php
class Router {
	// 每頁需要的權限：public 不用登入、login 要登入、staff 工讀生或管理者、admin 要管理者。
	// 沒登記的頁面預設要登入。
	private static array $permissions = [
		'home' => 'public',
		'setup' => 'public',
		'logout' => 'public',
		'error' => 'public',
		'_announce' => 'admin',
		'_accounts' => 'admin',
		'_violations' => 'admin',
		'_history' => 'admin',
		'_rooms' => 'admin',
		'_settings' => 'admin',
		'rollcall' => 'staff',
		'longterm' => 'login',
		'records' => 'login',
	];

	public static function permission(string $page): string {
		return self::$permissions[$page] ?? 'login';
	}

	public static function page(): string {
		$path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/', '/');
		$base = trim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
		if ($base === 'public') {
			$base = '';
		} elseif (str_ends_with($base, '/public')) {
			$base = substr($base, 0, -strlen('/public'));
		}
		if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
			$path = trim(substr($path, strlen($base)), '/');
		}
		if (str_starts_with($path, 'public/')) {
			$path = trim(substr($path, strlen('public/')), '/');
		}
		if ($path === '' || $path === 'index.php' || $path === 'home' || $path === 'public') {
			$page = 'home';
		} else {
			$page = $path;
		}
		if (!preg_match('/^[a-z0-9_-]+$/', $page) || !file_exists(__DIR__ . '/../pages/' . $page . '.php')) {
			return 'error';
		}
		return $page;
	}
}
