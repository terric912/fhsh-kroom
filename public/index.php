<?php
ob_start();
require __DIR__ . '/../src/init.php';

$page = Router::page();
if ($page === 'error') {
	http_response_code(404);
}
$permission = Router::permission($page);
if ($permission !== 'public' && $currentUser === null) {
	redirect('./');
}
if ($permission === 'staff' && empty($currentUser['is_admin']) && empty($currentUser['is_staff'])) {
	http_response_code(403);
	$page = 'error';
}
if ($permission === 'admin' && empty($currentUser['is_admin'])) {
	http_response_code(403);
	$page = 'error';
}
$currentPage = $page;
?>
<!doctype html>
<html lang="zh-Hant">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="Author" content="Terric Chen, terric_AT_gmail_com">
	<link rel="icon" href="img/Kroom.png">
	<link rel="apple-touch-icon" href="img/Kroom.png">
	<title><?= e($siteTitle) ?></title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">
	<style>
		.alert-success { transition: opacity .5s; }
		.table thead th { background-color: #f8f9fa; }
		.table :is(th, td):first-child { padding-left: 1rem; }
		.google-circle { width:40px; height:40px; border-radius:50%; background:white; display:grid; place-items:center; transition: all 0.2s; }
		.google-circle:hover { transform: scale(0.95); }
		.site-nav { background: linear-gradient(90deg, #33566e, #6b8296); }
		.badge-new { font-size: 0.75em; line-height: 0.1; }
		.badge-new span { display: inline-block; animation: badge-wave 1.2s ease-in-out infinite; }
		.badge-new span:nth-child(2) { animation-delay: 0.3s; }
		.badge-new span:nth-child(3) { animation-delay: 0.6s; }
		@keyframes badge-wave { 50% { transform: translateY(-3px); } }
		.accordion-button::after { display: none;}
		.accordion-button:not(.collapsed) { font-size:large; font-weight:bold; }
		.announce-img { max-height: 300px; }
		.seat-grid-wrap { place-items: safe center; }
		.seat-btn { white-space: nowrap; }
		.site-footer { background: url('img/footer_bg.png') no-repeat #808080; min-height: 70px; }
		@media (max-width: 576px) { .site-footer { background-position-x: -56px;} }
		.bottom-nav { position: fixed; left: 1rem; right: 1rem; bottom: 1rem; z-index: 1030; background: #fff; border-radius: 2rem; box-shadow: 0 .25rem 1rem rgba(0,0,0,.25); }
		.bottom-nav a { color: #6c757d; text-decoration: none; padding: .6rem 0; }
		.bottom-nav a.active { color: #0d6efd; font-weight: bold; }
		@media (max-width: 767.98px) { body { padding-bottom: 5.5rem; } }
	</style>
	<script>
		function getElm(id) { return document.getElementById(id); }
		function queryOne(qstr) { return document.querySelector(qstr); }
		function queryAll(qstr) { return document.querySelectorAll(qstr); }
	</script>
</head>
<body class="d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark site-nav">
	<div class="container-fluid">
		<a class="navbar-brand fw-bold" href="./"><?= e($siteTitle) ?></a>
		<div class="d-flex align-items-center ms-auto">
<?php if ($currentUser === null && $googleClientId !== ''): ?>
			<div id="g_id_onload" data-ux_mode="popup" data-auto_prompt="false" data-callback="signIn" data-hd="<?= e($db->setting("google_hd")) ?>" data-client_id="<?= e($googleClientId) ?>"></div>
			<div class="g_id_signin google-circle" data-type="icon" data-shape="circle"></div>
			<script src="https://accounts.google.com/gsi/client" async></script>
			<script>
			function signIn(response) {
				fetch('./', { method:'POST', headers:{'Content-Type': 'application/x-www-form-urlencoded'},
					body:'credential='+encodeURIComponent(response.credential)
				}).then(r => r.text()).then(t => {
					if (t.startsWith("登入失敗")) { alertModal(t); console.log(t); } else { location.reload(); }
				});
			}
			</script>
<?php elseif ($currentUser === null): ?>
			<a href="setup" title="第一次登入" class="google-circle"><img src="https://thumb.wikimedia.org/wikipedia/commons/thumb/3/3c/Google_Favicon_2025.svg/500px-Google_Favicon_2025.svg.png" alt="File:Google Favicon 2025.svg" width="16"></a>
<?php else: ?>
			<div class="dropdown">
				<a href="#" class="google-circle" data-bs-toggle="dropdown" title="<?= e($currentUser['name']) ?>">
					<img src="<?= e($_SESSION['google_pic']) ?>" alt="<?= e($currentUser['name']) ?>" class="google-circle">
				</a>
				<ul class="dropdown-menu dropdown-menu-end">
					<?php $emoji=["😀","😁","😄","😊","😎","☺️","🤩","🤪","😇","🥳","🤓"];
						$greetings="嗨！ {$currentUser['name']} {$emoji[array_rand($emoji)]}"; ?>
					<li><span class="dropdown-item-text"><?= e($greetings) ?></span></li>
					<li><hr class="dropdown-divider"></li>
					<li><a class="dropdown-item" href="./"><i class="bi <?= NAV_ITEMS['home'][2] ?> me-2"></i>回首頁</a></li>
	<?php if (!empty($currentUser['is_admin'])): ?>
		<?php $adm_menu = [
				'_announce' => '公告管理',
				'_accounts' => '帳號管理',
				'_violations' => '違規管理',
				'_history' => '紀錄管理',
				'_rooms' => '場館管理',
				'_settings' => '系統設定',
				'rollcall' => '現場點名',
			];
			foreach ($adm_menu as $code => $label): ?>
					<li><a class="dropdown-item" href="<?= e($code) ?>"><i class="bi <?= NAV_ITEMS[$code][2] ?> me-2"></i><?= e($label) ?></a></li>
		<?php endforeach; ?>
	<?php elseif (!empty($currentUser['is_staff'])): ?>
					<li><a class="dropdown-item" href="rollcall"><i class="bi <?= NAV_ITEMS['rollcall'][2] ?> me-2"></i>現場點名</a></li>
	<?php endif; ?>
	<?php if ($longtermEnabled): ?>
					<li><a class="dropdown-item" href="longterm"><i class="bi bi-calendar3-week me-2"></i>長期訂位</a></li>
	<?php endif; ?>
					<li><a class="dropdown-item" href="records"><i class="bi <?= NAV_ITEMS['records'][2] ?> me-2"></i>個人專區</a></li>
					<li><a class="dropdown-item" href="logout"><i class="bi bi-box-arrow-right me-2"></i>登出</a></li>
				</ul>
			</div>
<?php endif; ?>
		</div>
	</div>
</nav>
<main class="container py-4 flex-grow-1">
<?php if (!empty($impersonator)): ?>
<div class="alert alert-info d-flex align-items-center gap-2">
	<span>正在以 <?= e($currentUser['name']) ?>（<?= e($currentUser['account']) ?>）身分檢視</span>
	<form method="post" action="./" class="ms-auto"><input type="hidden" name="action" value="switch_back"><button type="submit" class="btn btn-sm btn-outline-danger">切換回管理員</button></form>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../pages/' . $page . '.php'; ?>
</main>
<div class="modal fade" id="askModal" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-body">
				<p id="askMessage" class="mb-3" style="white-space:pre-line"></p>
				<input class="form-control d-none" id="askInput" maxlength="100">
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" id="askCancel" data-bs-dismiss="modal">取消</button>
				<button type="button" class="btn btn-primary" id="askOk">確定</button>
			</div>
		</div>
	</div>
</div>
<?php if ($currentUser !== null): ?>
<nav class="bottom-nav d-flex d-md-none text-center">
<?php foreach ($navItems as $code): $item = NAV_ITEMS[$code]; ?>
	<a href="<?= e($item[1]) ?>" class="flex-fill<?= $currentPage === $code ? ' active' : '' ?>"
		data-nav="<?= e($code) ?>"><i class="bi <?= e($item[2]) ?> d-block fs-5"></i><?= e($item[0]) ?></a>
<?php endforeach; ?>
</nav>
<script>
	function showModal(id) { bootstrap.Modal.getOrCreateInstance(getElm(id)).show(); }
	function askModal(message, mode) {
		const withInput = mode === 'prompt';
		return new Promise(resolve => {
			const modal = getElm('askModal');
			const input = getElm('askInput');
			getElm('askMessage').textContent = message;
			input.classList.toggle('d-none', !withInput);
			getElm('askCancel').classList.toggle('d-none', mode === 'alert');
			input.value = '';
			let result = withInput ? null : false;
			modal.addEventListener('hidden.bs.modal', () => resolve(result), {once: true});
			getElm('askOk').onclick = () => { result = withInput ? input.value : true; bootstrap.Modal.getInstance(modal).hide(); };
			showModal('askModal');
			input.onkeydown = event => { if (event.key === 'Enter') getElm('askOk').click(); };
			if (withInput) modal.addEventListener('shown.bs.modal', () => input.focus(), {once: true});
		});
	}
	function confirmModal(message) { return askModal(message, 'confirm'); }
	function promptModal(message) { return askModal(message, 'prompt'); }
	function alertModal(message) { return askModal(message, 'alert'); }
	function confirmSubmit(form, message) {
		confirmModal(message).then(ok => { if (ok) form.submit(); });
		return false;
	}
	function appealViolation(form) {
		promptModal('申訴原因：').then(reason => {
			if (reason === null || reason.trim() === '') return;
			form.querySelector('[name=appeal_reason]').value = reason.trim().slice(0, 100);
			form.submit();
		});
		return false;
	}

	document.addEventListener('DOMContentLoaded', ()=>{
		queryAll('.alert-success').forEach(el => setTimeout(() => {
			el.style.opacity = '0';
			setTimeout(() => el.remove(), 500);
		}, 4500));
		if (getElm('booking')) {
			const openBooking = () => bootstrap.Collapse.getOrCreateInstance(getElm('bookingBody')).show();
			queryOne('.bottom-nav a[data-nav="booking"]')?.addEventListener('click', openBooking);
			if (location.hash === '#booking') openBooking();
			const updateNav = () => {
				const code = location.hash === '#booking' ? 'booking' : 'home';
				queryAll('.bottom-nav a').forEach(a => a.classList.toggle('active', a.dataset.nav === code));
			};
			addEventListener('hashchange', updateNav);
			updateNav();
		}
	});
</script>
<?php endif; ?>
<footer class="site-footer text-light d-flex"><div class="align-content-end ms-auto pe-2 d-none d-sm-block">Copyright &copy; reserved.</div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
