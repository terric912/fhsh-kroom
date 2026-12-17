<?php
class Db {
	private PDO $pdo;

	public function __construct(array $config) {
		$dsn = 'mysql:host=' . $config['host']
			. ';dbname=' . $config['dbname']
			. ';charset=utf8mb4';
		$this->pdo = new PDO($dsn, $config['user'], $config['pass']);
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
		$this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}

	public function pdo(): PDO {
		return $this->pdo;
	}

	public function setting(string $name, string $default = ''): string {
		$stmt = $this->pdo->prepare('SELECT value FROM settings WHERE name = ?');
		$stmt->execute([$name]);
		$value = $stmt->fetchColumn();
		return $value === false ? $default : (string) $value;
	}

	public function setSetting(string $name, string $value): void {
		$stmt = $this->pdo->prepare(
			'INSERT INTO settings (name, value) VALUES (?, ?)'
			. ' ON DUPLICATE KEY UPDATE value = VALUES(value)'
		);
		$stmt->execute([$name, $value]);
	}
}
