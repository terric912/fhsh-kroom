<?php
/* 第一次設定：填 google_client_id 與 hd，設定後自動關閉。 */
$clientId = $db->setting('google_client_id');
$message = '';

if ($clientId !== '') {
	header('Location: ./');
	exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$newClientId = trim((string) ($_POST['google_client_id'] ?? ''));
	$newHd = trim((string) ($_POST['google_hd'] ?? ''));
	if ($newClientId !== '') {
		$db->setSetting('google_client_id', $newClientId);
		$db->setSetting('google_hd', $newHd === '' ? '*' : $newHd);
		header('Location: ./');
		exit;
	}
	$message = 'google_client_id 不能空白。';
}
?>

<?php if ($message !== ''): ?>
<p class="alert alert-warning"><?= e($message) ?></p>
<?php endif; ?>

<div class="card">
	<div class="card-header h3">第一次設定</div>
	<form method="post" class="card-body">
		<input class="form-control my-2" name="google_client_id" placeholder="Google Auth client id" required>
		<input class="form-control my-2" name="google_hd" placeholder="登入信箱網域" value="<?= e($db->setting('google_hd')) ?>">
		<p>請先輸入 Google 登入設定。<br>設定後回首頁再按 Google 登入，第一個登入的帳號會成為管理者。</p>
		<button class="btn btn-primary" type="submit">儲存設定</button>
	</form>
</div>
