<?php
	require_once("../lib/utils.php");
	
	function doLogin() {
		global $myDB;

		if(!isset($_POST["name"])) return 1; //user not exist
		$data=$myDB->doQuery("SELECT * FROM account WHERE user_id=?",[$_POST["name"]],true);
		if(!$data || count($data)==0) return 1;//user not exist

		if($_POST["pass"]===$data["def_pw"] || encryptPW($_POST["pass"],$_POST["name"])===$data["pswd"]) {
			$disabled=false;
			$Ymd=date("Ymd");
			if($data["authority"] & AUTH_DISABLE) { //user disabled
				$disabled=true;
				if($data["disabled_until"] == NULL) {
					//do nothing
				} else if($Ymd > $data["disabled_until"]) {
					$disabled=false;
					$auth=$data["authority"] & (~AUTH_DISABLE);
					$myDB->doQuery("UPDATE account SET authority=?,penalty=?,disabled_until=? WHERE user_id=?",array($auth,0,null,$data["user_id"]));
				}
			} else if($myDB->getCount("SELECT id FROM recentViolation WHERE user=?",[$data["user_id"]])) {
				$disabled=true;
			}

			$G=U2G($data["user_id"]);
			$settings=[];
			foreach($myDB->doQuery("SELECT * FROM settings") as $d) {
				$settings[$d["key"]]=$d["value"];
			}
			$booking=intval($settings["booking_default"]);
			if(($data["authority"] & AUTH_MANAGE)==AUTH_MANAGE) {
				$disabled=false;
				$booking=30;
			}
			if(date("Hi")<"1730") {
				$minDateStr=date("Y-m-d",strtotime("today"));
				$maxDateStr=date("Y-m-d",strtotime(sprintf("+%d days",$booking-1)));
			} else {
				$minDateStr=date("Y-m-d",strtotime("tomorrow"));
				$maxDateStr=date("Y-m-d",strtotime(sprintf("+%d days",$booking)));
			}
			if($G>=1 && $G<=3) {
				$bookingDate=$settings["date_booking_G".$G];
				$startDate=$settings["date_start_G".$G];
				$endDate=$settings["date_end_G".$G];
				if(intval($endDate) && ($Ymd >= date("Ymd",strtotime($endDate)))) {
					$disabled=true;
				}
				if(intval($startDate) && ($Ymd < date("Ymd",strtotime($startDate)))) {
					$disabled=true;
				}
				if(intval($bookingDate) && ($Ymd >= date("Ymd",strtotime($startDate)))) {
					$booking=date_diff(date_create(date("Y-m-d")),date_create(date("Y-m-d",strtotime($bookingDate))))->days;
					$maxDateStr=date("Y-m-d",strtotime($bookingDate));
				}
			}

			$sdata=[
				"id"		=> $data["user_id"],
				"name"		=> $data["name"],
				"gender"	=> $data["gender"],
				"auth"		=> $data["authority"],
				"booking"	=> $booking,
				"minDate"	=> $minDateStr,
				"maxDate"	=> $maxDateStr,
				"disabled"	=> $disabled
			];
			setSession("login",$sdata);
			//$myDB->doQuery("INSERT INTO login (userID,fromIP) VALUES (?,?)",[$data["user_id"],$_SERVER['REMOTE_ADDR']]);
			return 0;
		}
		return 2;//password error
	}

	$loginFail=0;
	switch(@$_SERVER['QUERY_STRING']) {
		case "login":
			$loginFail=doLogin();
			if($loginFail == 0) {
				header("Location: index.php");
			}
			break;
		case "logout":
			$myDB->dbClose();
			session_destroy();
			header("Location: index.php");
			break;
		default:
			break;
	}
	if(isLogined()) {
		header("Location: index.php");
		exit;
	}
	
	putHtmlHeader();
	putNavBar();
	
	$failure="登入失敗";
	switch($loginFail) {
		case -1: 
			$failure="帳號停用中，請洽詢管理員。"; break;
		case 1: //$failure="查無此帳號"; break;
		case 2: //$failure="密碼錯誤"; break;
			$failure="帳號密碼錯誤，請重新登入！"; break;
	}
	if($loginFail != 0) {
		print<<<EOT
<div class="alert alert-danger ">
	<a href="#" class="close" data-dismiss="alert" aria-label="close">&times;</a>${failure}
</div>

EOT;
	}
?>
<div class="container-fluid">
	<div class="myForm">
	<form role="form" method="post" action="login.php?login">
		<div class="input-group">
			<input id="loginID" name="name" type="text" class="form-control input-lg" placeholder="請輸入帳號／學號">
			<span class="input-group-btn">
				<button type="button" class="btn btn-default btn-lg kb" onclick="KB.showKB('#loginID');" tabindex="-1"><i class="fa fa-keyboard-o"></i></button>
			</span>
		</div><br>
		<div class="input-group">
			<input id="loginPW" name="pass" type="password" class="form-control input-lg" placeholder="請輸入密碼">
			<span class="input-group-btn">
				<button type="button" class="btn btn-default btn-lg kb" onclick="KB.showKB('#loginPW');" tabindex="-1"><i class="fa fa-keyboard-o"></i></button>
			</span>
		</div>
		<span class="help-block text-left">※ 預設登入密碼為身份證字號，字母大寫。</span><br>
		<button type="submit" class="btn btn-info btn-lg btn-block">確定</button>
	</form>
	</div>
</div>
<script>
$(document).ready(function(){
	KB=$(document).keyboard();
	$(window).resize(function(){
		if($(window).width()<500) {
			KB.hideKB();
			$(".input-group-btn .kb").hide();
		} else {
			$(".input-group-btn .kb").show();
		}
	});
	$("#loginID").focus();
});
</script>
<?php	
	putHtmlFooter();
?>
