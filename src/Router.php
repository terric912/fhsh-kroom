<?php
class Router {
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
		if ($path === '' || $path === 'index.php' || $path === 'home') {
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
