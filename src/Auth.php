<?php
class Auth {
	private Db $db;
	public function __construct(Db $db) {
		$this->db = $db;
	}

	private function base64UrlDecode(string $data): string {
		return (string) base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
	}
	// 把 JWKS 的 n、e 組成 PEM 公鑰。
	private function rsaPublicKeyPem(string $n, string $e): string {
		$encodeLength = function (int $length): string {
			if ($length < 128) {
				return chr($length);
			}
			$bytes = ltrim(pack('N', $length), "\x00");
			return chr(0x80 | strlen($bytes)) . $bytes;
		};
		$encodeInteger = function (string $value) use ($encodeLength): string {
			if (ord($value[0]) >= 0x80) {
				$value = "\x00" . $value;
			}
			return "\x02" . $encodeLength(strlen($value)) . $value;
		};
		$rsaKey = "\x30" . $encodeLength(strlen($encodeInteger($n) . $encodeInteger($e))) . $encodeInteger($n) . $encodeInteger($e);
		$algorithm = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
		$bitString = "\x03" . $encodeLength(strlen($rsaKey) + 1) . "\x00" . $rsaKey;
		$der = "\x30" . $encodeLength(strlen($algorithm . $bitString)) . $algorithm . $bitString;
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64) . "-----END PUBLIC KEY-----\n";
	}

	// 驗證 Google ID token，回傳帳號資料；失敗回傳 null。
	public function verifyGoogle(string $credential): ?array {
		$parts = explode('.', $credential);
		if (count($parts) !== 3) { return null; }
		$header = json_decode($this->base64UrlDecode($parts[0]), true);
		$payload = json_decode($this->base64UrlDecode($parts[1]), true);
		if (!is_array($header) || !is_array($payload) || ($header['alg'] ?? '') !== 'RS256') { return null; }

		$certsJson = @file_get_contents('https://www.googleapis.com/oauth2/v3/certs');
		$certs = json_decode((string) $certsJson, true);
		$key = null;
		foreach ($certs['keys'] ?? [] as $candidate) {
			if (($candidate['kid'] ?? '') === ($header['kid'] ?? '')) {
				$key = $candidate;
				break;
			}
		}
		if ($key === null || empty($key['n']) || empty($key['e'])) { return null; }
		$publicKey = $this->rsaPublicKeyPem($this->base64UrlDecode($key['n']), $this->base64UrlDecode($key['e']));
		$signature = $this->base64UrlDecode($parts[2]);
		if (openssl_verify($parts[0] . '.' . $parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) { return null; }
		if (!in_array($payload['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) { return null; }
		if (($payload['aud'] ?? '') !== $this->db->setting('google_client_id')) { return null; }
		if (($payload['exp'] ?? 0) < time() || ($payload['email_verified'] ?? false) !== true) { return null; }

		$hd = $this->db->setting('google_hd');
		if ($hd !== '' && $hd !== '*' && ($payload['hd'] ?? '') !== $hd) { return null; }
		$email = (string) ($payload['email'] ?? '');
		$account = strstr($email, '@', true);
		if ($account === false || $account === '') { return null; }
		return ['account' => $account, 'name' => (string) ($payload['name'] ?? $account), 'picture' => (string) ($payload['picture'] ?? '')];
	}

	// 登入成功後寫入 users 並建立 session，回傳使用者資料。
	public function login(array $googleUser): array {
		$pdo = $this->db->pdo();
		$stmt = $pdo->prepare('SELECT * FROM users WHERE account = ?');
		$stmt->execute([$googleUser['account']]);
		$user = $stmt->fetch();
		$ip = $_SERVER['REMOTE_ADDR'] ?? '';
		if ($user === false) {
			$count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
			$isAdmin = $count === 0 ? 1 : 0;
			$isActive = $isAdmin ? 1 : 0;
			$stmt = $pdo->prepare("INSERT INTO users (account, name, is_admin, is_active, last_login_at, last_login_ip) VALUES (?, ?, ?, ?, NOW(), ?)");
			$stmt->execute([$googleUser['account'], $googleUser['name'], $isAdmin, $isActive, $ip]);
		} else {
			$stmt = $pdo->prepare('UPDATE users SET name = ?, last_login_at = NOW(), last_login_ip = ? WHERE account = ?');
			$stmt->execute([$googleUser['name'], $ip, $googleUser['account']]);
		}
		session_regenerate_id(true);
		$_SESSION['google_acct'] = $googleUser['account'];
		$_SESSION['google_pic'] = $googleUser['picture'];
		return $this->currentUser();
	}

	public function realUser(): ?array {
		if (empty($_SESSION['google_acct'])) {
			return null;
		}
		$stmt = $this->db->pdo()->prepare('SELECT * FROM users WHERE account = ?');
		$stmt->execute([$_SESSION['google_acct']]);
		$user = $stmt->fetch();
		return $user === false ? null : $user;
	}

	// 管理員切換檢視其他帳號時，回傳被檢視的帳號；頭像仍是管理員自己的。
	public function currentUser(): ?array {
		$real = $this->realUser();
		if ($real === null || empty($_SESSION['impersonate']) || (int) $real['is_admin'] !== 1) {
			return $real;
		}
		$stmt = $this->db->pdo()->prepare('SELECT * FROM users WHERE account = ?');
		$stmt->execute([$_SESSION['impersonate']]);
		$user = $stmt->fetch();
		return $user === false ? $real : $user;
	}

	public function logout(): void {
		unset($_SESSION['google_acct'], $_SESSION['google_pic'], $_SESSION['impersonate']);
	}
}
