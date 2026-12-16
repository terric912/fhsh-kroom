<?php
require __DIR__ . '/../src/init.php';

$page = Router::page();
if ($page === 'error') {
	http_response_code(404);
}
?>
<!doctype html>
<html lang="zh-Hant">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="Author" content="Terric Chen, terric_AT_gmail_com">
	<link rel="icon" href="../img/Kroom.png">
	<link rel="apple-touch-icon" href="../img/Kroom.png">
	<title><?= e($siteTitle) ?></title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">
	<style>
		body { padding-bottom: 90px; }
		.site-nav { background: linear-gradient(90deg, #33566e, #6b8296); }
		.site-footer {
			background: url('../img/footer_bg.png') no-repeat #808080;
			min-height: 70px;
		}
		@media (max-width: 576px) {
			.site-footer { background-position-x: -56px;}
		}
	</style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark site-nav">
	<div class="container-fluid">
		<a class="navbar-brand fw-bold" href="./"><?= e($siteTitle) ?></a>
	</div>
</nav>
<main class="container py-4">
<?php require __DIR__ . '/../pages/' . $page . '.php'; ?>
</main>
<footer class="site-footer fixed-bottom text-light d-flex"><div class="align-content-end ms-auto pe-2 d-none d-sm-block">Copyright &copy; reserved.</div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
