<?php	
require_once("utils.php");

function putLink($href,$title,$indent) {
	printf("%s<li><a href=\"%s\">%s</a></li>\n",indent($indent),$href,$title);
}
function putNavBar() { print<<<EOT
<nav class="navbar navbar-default navbar-fixed-top">
	<div class="container-fluid">
		<div class="navbar-header">
			<button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#navbar" aria-expanded="false" aria-controls="navbar">
				<span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span>
			</button>
			<a class="navbar-brand hover" href="index.php"><b>Ｋ書中心訂位系統</b></a>
		</div>
		<div id="navbar" class="navbar-collapse collapse">
			<ul class="nav navbar-nav">

EOT;
	putLink("reservation.php","今日座位情形",4);
	if (isLogined()) {
		if (!isDisabled()) putLink("booking.php","我要訂位",4);
		if (isAuthorized()) {
			putLink("admin.php?list","點名簿",4);
			putLink("admin.php?punish","違規登記",4);
			if (isAdmin()) {
				putLink("seat.php","座位表查詢",4);
				print<<<EOT
			<li class="dropdown">
				<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">系統管理<span class="caret"></span></a>
				<ul class="dropdown-menu">

EOT;
				putLink("announce.php","公告管理",5);
				putLink("account.php","帳號管理",5);
				putLink("kroom.php?seat","座位管理",5);
				putLink("kroom.php?rule","違規管理",5);
				putLink("kroom.php?reservation","訂位紀錄",5);
				putLink("history.php","歷史統計",5);
				putLink("longReserve.php","長期訂位",5);
				putLink("settings.php","系統設定",5);
				printf("%s</ul>\n%s</li>\n",indent(4),indent(3));
			}
		}
	}
	print<<<EOT
			</ul>
			<ul class="nav navbar-nav navbar-right">

EOT;
	if (isLogined()) {
		$user=getSession("login");
		if (mb_strlen($user["f_name"])>2) {
			printf("%s<li><span style=\"display:block;padding:15px;\">哈囉，%s</span></li>\n", indent(4), $user["g_name"]);
		}
		print<<<EOT
				<li class="dropdown">
					<img class="dropdown-toggle loginIcon" data-toggle="dropdown" src="${user["photo"]}">
					<ul class="dropdown-menu">
EOT;
		putLink("profile.php?info","基本資料",6);
		putLink("profile.php?resevation","訂位紀錄",6);
		putLink("profile.php?violation","違規紀錄",6);
		putLink("#\" onclick=\"signOut();","登出",6);
		printf("%s</ul>\n%s</li>\n",indent(5),indent(4));
	} else {
		printf("%s<li><a class=\"loginIcon bg-success\" href=\"login.php\">登入</a></li>\n",indent(4));
		print<<<EOT
				<li><div id="g_id_onload" data-client_id="1049354953354-7n5el6sbsbkg5ce9bnlavilfrr1dghtg.apps.googleusercontent.com" data-context="signin" data-ux_mode="popup" data-callback="signIn" data-auto_prompt="false"></div><div class="g_id_signin loginIcon" data-type="icon" data-shape="circle" data-theme="outline" data-text="signin_with" data-size="large"></div></li>

EOT;
	}
	print<<<EOT
			</ul>
		</div>
	</div>
</nav>

EOT;
	if(isDisabled()) {
		printf("<div class='alert alert-danger' style='margin:0 50px 20px;'><a class='close' data-dismiss='alert'>&times;</a>暫停訂位中，有問題請洽管理員。</div>\n");
	}
}
function putHtmlHeader() { print<<<EOT
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<!-- The above 3 meta tags *must* come first in the head; any other head content must come *after* these tags -->
	<meta name="Author" content="Terric Chen, terric_AT_gmail_com">
	<link rel="icon" href="../img/Kroom.png">
	<link rel="apple-touch-icon" href="../img/Kroom.png">
	<link rel="apple-touch-icon" href="../img/Kroom.png" sizes="76x76">
	<link rel="apple-touch-icon" href="../img/Kroom.png" sizes="120x120">
	<link rel="apple-touch-icon" href="../img/Kroom.png" sizes="152x152">

	<title>鳳新高中Ｋ書中心訂位系統</title>

	<script src="../js/jquery-3.1.1.min.js"></script>
	<script src="../js/bootstrap-3.3.7.min.js"></script>
	<script src="../js/ie10-viewport-bug-workaround.js"></script>
	<script src="https://accounts.google.com/gsi/client" async defer></script>
	<script src="../js/google_auth.js"></script>

	<link href="../css/bootstrap-3.3.7.min.css" rel="stylesheet">
	<link href="../css/font-awesome-4.7.0.min.css" rel="stylesheet">
	<link href="../css/ie10-viewport-bug-workaround.css" rel="stylesheet">
	<link href="../css/kroom.css" rel="stylesheet">
</head>
<body>

EOT;
} 
function putHtmlFooter() { print<<<EOT
<div class="footer" style="display:flex;">
	<div style="margin:auto 0 0 auto;">Copyright &copy; reserved.</div>
</div>
</body>
</html>
EOT;
}
?>
