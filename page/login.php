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
			//if(date("Hi")<"1730") {
			if(true) { //因應防疫實名制，不限制訂位時間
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
		<input id="loginID" name="name" type="text" class="form-control input-lg" placeholder="請輸入帳號／學號">
		<br>
		<input id="loginPW" name="pass" type="password" class="form-control input-lg" placeholder="請輸入密碼">
		<div class="help-block row">
			<span class="col-md-9 col-sm-12 col-xs-12 text-left">※ 預設登入密碼為身份證字號，字母大寫。</span>
		</div><br>
		<button type="submit" class="btn btn-info btn-lg btn-block">確定</button>
	</form>
	</div>
</div>
<?php	
	putHtmlFooter();
?>
