<?php
require_once("../lib/utils.php");

function getRoomAvail($date) {
	global $myDB;
	$avail="avail".date("N",strtotime($date));
	$room=$myDB->doQuery("SELECT room_id,$avail FROM room");
	$data=[];
	foreach($room as $r) {
		$data[$r["room_id"]]=$r[$avail];
	}
	return $data;
}

switch(@$_POST["cmd"]) {
	case "login": {
/* payload {
	"hd": "gmail.com", // If present, the host domain of the user's GSuite email address
	"email": "elisa.g.beckett@gmail.com", // The user's email address
	"name": "Elisa Beckett",
	"picture": "https://lh3.googleusercontent.com/a-/e2718281828459045235360uler",
	"given_name": "Elisa",
	"family_name": "Beckett",
	"iat": 1596474000, // Unix timestamp of the assertion's creation time
	"exp": 1596477600, // Unix timestamp of the assertion's expiration time
} */
		$user=json_decode($_POST["data"],true);
		if(!isset($user["hd"]) || strcmp($user["hd"],"fhsh.khc.edu.tw")) exit("請使用校內帳號登入！");
		$data=$myDB->doQuery("SELECT * FROM account WHERE email=?",[$user["email"]],true);
		if(!$data || count($data)==0) {
			$uid=explode("@",$user["email"])[0];
			if (U2G($uid)>3) exit("校友帳號請洽圖書館。");
			if (mb_strlen($user["family_name"])>2) {
				$name=$user["given_name"];
			} else {
				$name=$user["name"];
			}
			$myDB->doQuery("INSERT INTO account (user_id,name,email) VALUES (?,?,?)", [$uid,$name,$user["email"]]);
			$data=$myDB->doQuery("SELECT * FROM account WHERE email=?",[$user["email"]],true);
		}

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
			"email"		=> $user["email"],
			"photo"		=> $user["picture"],
			"f_name"	=> $user["family_name"],
			"g_name"	=> $user["given_name"],
			"auth"		=> $data["authority"],
			"booking"	=> $booking,
			"minDate"	=> $minDateStr,
			"maxDate"	=> $maxDateStr,
			"disabled"	=> $disabled
		];
		setSession("login",$sdata);
		exit;
	}
	case "logout": {
		$myDB->dbClose();
		$login=getSession("login");
		if($login) printf("%s",$login["email"]);
		session_destroy();
		exit;
	}
	case "clickAnn": {
		$id=$_POST["id"];
		$myDB->doQuery("UPDATE announce SET click=click+1 WHERE id=?",[$id]);
		$data=$myDB->doQuery("SELECT click FROM announce WHERE id=?",[$id],true)[0];
		echo $data;
		exit;
	}
	case "searchBooked": {
		if(!isset($_POST["text"])) exit;
		$text=$_POST["text"];
		$sql="SELECT user_id,name FROM account WHERE ";
		if(strcmp("@",substr($text,-1))==0) {
			$sql.="user_id=?";
			$opt=[substr($text,0,-1)];
		} else if(strlen($text)==5 && is_numeric(substr($text,0,1))) {
			$uid_like=G2U(substr($text,0,1));
			$num=intval($text) % 100;
			$class=(intval($text) % 10000 - $num)/100;
			$sql.="class=? AND num=? AND user_id LIKE ?";
			$opt=[$class,$num,$uid_like."%"];
		} else {
			$sql.="user_id=? OR name=?";
			$opt=[$text,$text];
		}
		$user=$myDB->doQuery($sql,$opt);
		if(count($user)>0) {
			$user=$user[0];
			$data=$myDB->doQuery("SELECT seat,booked FROM reservation WHERE user=? AND bookdate=? AND unbook_time is NULL ORDER BY booked DESC",[$user["user_id"],date("Ymd")]);
			$msg=sprintf("<kbd>%s</kbd> 今日",$text);
			if(count($data)>0) {
				$tval=[TIME_AM,TIME_PM,TIME_NT];
				$tname=["上午","下午","晚上"];
				foreach($data as $d) {
					for($t=0;$t<count($tval);$t++) {
						if($d["booked"] & $tval[$t]) {
							$msg.=sprintf("%s在<kbd>%s</kbd> ",$tname[$t],$d["seat"]);
						}
					}
				}
			} else {
				$msg.="沒有預約座位。";
			}
		} else {
			$msg="找不到該使用者。";
		}
		printf("%s",$msg);
		exit;
	}
	case "getReservedSeat": {
		$seat=$myDB->doQuery("SELECT seat_id,reserved FROM seat WHERE reserved > 0");
		$data=[];
		foreach($seat as $s) {
			array_push($data,[$s["seat_id"],$s["reserved"]]);
		}
		echo json_encode($data);
		exit;
	}
	case "getBookedSeat": {
		$rav=getRoomAvail($_POST["date"]);
		$bookdate=date("Ymd",strtotime($_POST["date"]));
		$bookSeat=$myDB->doQuery("SELECT seat,booked,name,user_id FROM reservation,account WHERE bookdate=? AND user=user_id AND unbook_time is NULL",[$bookdate]);
		$tval=[TIME_AM,TIME_PM,TIME_NT];
		$s=[]; $self=["--","--","--"];
		if(isLogined()) {
			$uid=getSession("login")["id"];
		} else $uid=NULL;
		foreach($bookSeat as $a) {
			$s[$a["seat"]]=["--","--","--",0];
		}
		foreach($bookSeat as $a) {
			$rid=substr($a["seat"],0,1);
			$name=mb_substr($a["name"],0,1,'UTF-8')."ｏ".mb_substr($a["name"],-1,1,'UTF-8');
			for($t=0;$t<count($tval);$t++) {
				if(!($rav[$rid] & $tval[$t])) {
					$s[$a["seat"]][$t]="未開放";
				} else if($a["booked"] & $tval[$t]) {
					$s[$a["seat"]][$t]=$name;
					$s[$a["seat"]][3]+=$tval[$t];
					if($a["user_id"] == $uid) {
						$self[$t]=$a["seat"];
					}
				}
			}
		}
		$data=[];
		foreach(array_keys($s) as $i) {
			$seat["id"]=$i;
			$seat["am"]=$s[$i][0];
			$seat["pm"]=$s[$i][1];
			$seat["nt"]=$s[$i][2];
			$seat["class"]=($s[$i][3]==$rav[substr($i,0,1)])?"full":"can";
			array_push($data,$seat);
		}
		$data["count"]=count($data);
		$data["self"]=$self;
		echo json_encode($data);
		exit;
	}
	//-----------------
	case "getRoomAvail": {
		echo json_encode(getRoomAvail($_POST["date"]));
		exit;
	}
	case "doBooking": {
		if(!isLogined()) {
			echo "請重新登入！";
			exit;
		}
		$user=getSession("login")["id"];
		$date=date("Ymd",strtotime($_POST["date"]));
		$seat=$_POST["seat"];
		$rav=getRoomAvail($date);
		$tval=[TIME_AM,TIME_PM,TIME_NT];
		$myDB->beginTransaction();
		for($t=0;$t<count($tval);$t++) {
			if(0==strlen($seat[$t])) continue;
			if(!($rav[substr($seat[$t],0,1)] & $tval[$t])) continue;
			if(0 < $myDB->getCount("SELECT id FROM reservation WHERE (user=? OR seat=?) AND booked=? AND bookdate=? AND unbook_time is NULL",[$user,$seat[$t],$tval[$t],$date])) continue;

			$myDB->doQuery("INSERT INTO reservation (user,seat,booked,bookdate) VALUES (?,?,?,?)",
				[$user,$seat[$t],$tval[$t],$date]);
		}
		$myDB->commit();
		exit;
	}
	//-----------------
	case "getInfo": {
		$email=getSession("login")["email"];
		$user=$myDB->doQuery("SELECT user_id,class,num,name,email,penalty,disabled_until FROM account WHERE email=?",[$email],true);
		if($user["disabled_until"]) {
			$user["penalty"]=sprintf("%s　(停用至%s)",$user["penalty"],date("Y-m-d",strtotime($user["disabled_until"])));
		}
		if($user["class"] && $user["num"]) {
			$user["clsno"]=sprintf("%d%02d%02d",U2G($user["user_id"]),$user["class"],$user["num"]);
		} else {
			$user["clsno"]="無";
		}
		echo json_encode($user);
		exit;
	}
	case "cancelBooking": {
		$myDB->doQuery("UPDATE reservation SET unbook_time=? WHERE id=?",[date("Y-m-d H:i:s"),$_POST["id"]]);
		exit;
	}
	case "getMyBooked": {
		$uid=getSession("login")["id"];
		$RPP=$_POST["recperpage"];
		$page=$_POST["page"];
		$max=$myDB->getCount("SELECT id FROM reservation WHERE user=? AND unbook_time is NULL",[$uid]);
		$max=ceil($max/$RPP);
		$reservation=$myDB->doQuery("SELECT id,bookdate,seat,booked FROM reservation WHERE user=? AND unbook_time is NULL ORDER BY bookdate DESC LIMIT ".sprintf("%d,%d",($page-1)*$RPP,$RPP),[$uid]);
		$count=count($reservation);
		$tval=[TIME_AM,TIME_PM,TIME_NT];
		$tname=["上午","下午","晚上"];
		$tcancel=["0600","1000","1530"];
		$data=[];
		for($i=0;$i<$count;$i++) {
			$cancel=(date("Ymd") < $reservation[$i]["bookdate"]);
			for($t=0;$t<count($tval);$t++) {
				if($reservation[$i]["booked"] & $tval[$t]) {
					$data[$i]["time"]=$tname[$t];
					if((date("Ymd") == $reservation[$i]["bookdate"]) && (date("Hi") < $tcancel[$t])) {
						$cancel=true;
					}
				}
			}
			$data[$i]["id"]=$reservation[$i]["id"];
			$data[$i]["date"]=sprintf("%s (%s)",$reservation[$i]["bookdate"],getWeekName($reservation[$i]["bookdate"]));
			$data[$i]["seat"]=$reservation[$i]["seat"];
			$data[$i]["cancel"]=$cancel;
		}
		$data["count"]=$count;
		$data["pages"]=getPages($page,$max);
		echo json_encode($data);
		exit;
	}
	case "getMyViolation": {
		$uid=getSession("login")["id"];
		$RPP=$_POST["recperpage"];
		$page=$_POST["page"];
		$max=$myDB->getCount("SELECT id FROM violation WHERE user=?",[$uid]);
		$max=ceil($max/$RPP);

		$data=[]; $idx=0;
		if($page==1) {
			$recent=$myDB->doQuery("SELECT fault,timestamp FROM recentViolation WHERE user=? ORDER BY timestamp DESC",[$uid]);
			foreach($recent as $r) {
				$data[$idx]["date"]=date("Y-m-d H:i",strtotime($r["timestamp"]));
				$data[$idx]["item"]=$r["fault"];
				$idx++;
			}
		}
		$violation=$myDB->doQuery("SELECT fault,timestamp FROM violation WHERE user=? ORDER BY timestamp DESC LIMIT ".sprintf("%d,%d",($page-1)*$RPP,$RPP),[$uid]);
		foreach($violation as $v) {
			$data[$idx]["date"]=date("Y-m-d H:i",strtotime($v["timestamp"]));
			$data[$idx]["item"]=$v["fault"];
			$idx++;
		}
		$data["count"]=$idx;
		$data["pages"]=getPages($page,$max);
		echo json_encode($data);
		exit;
	}
	//-----------------
	case "getBookedNow": {
		$rav=getRoomAvail("now");
		$bookdate=date("Ymd");
		$time=$_POST["time"];
		$absent=[];
		$data=$myDB->doQuery("SELECT seat FROM absent WHERE date=? AND time=?",[date("Y-m-d"),$time]);
		foreach($data as $d) array_push($absent,$d["seat"]);
		$bookSeat=$myDB->doQuery("SELECT seat,name,user,class,num FROM reservation,account WHERE user=user_id AND bookdate=? AND booked=? AND unbook_time is NULL",[$bookdate,$time]);
		$data=[];
		foreach($bookSeat as $a) {
			$seat["id"]=$a["seat"];
			if($a["class"]) {
				$seat["name"]=sprintf("<code>%s</code> <small>%d%02d%02d<br>%s</small>",$a["seat"],U2G($a["user"]),$a["class"],$a["num"],$a["name"]);
			} else {
				$seat["name"]=sprintf("<code>%s</code><br><small>%s</small>",$a["seat"],$a["name"]);
			}
			array_push($data,$seat);
		}
		$n=count($data);
		$data["count"]=$n;
		$data["absent"]=$absent;
		echo json_encode($data);
		exit;
	}
	case "doRollcall": {
		if(!isLogined()) {
			echo "請重新登入";
			exit;
		}
		if(!isset($_POST["data"])) {
			echo "無人缺席";
			exit;
		}
		$admin=getSession("login")["id"];
		$tval=[TIME_OFF,TIME_AM,TIME_PM,TIME_NT,TIME_NT];
		$time=$tval[$_POST["time"]];
		$fault=$myDB->doQuery("SELECT rule FROM rules WHERE id=1",null,true)[0];

		$allrsv=[];/* 所有保留位 */
		$data=$myDB->doQuery("SELECT seat_id,reserved FROM seat WHERE reserved >= 1");
		foreach($data as $d) $allrsv[$d["seat_id"]]=$d["reserved"];
		$allusr=[];/* 所有訂位者 */
		$data=$myDB->doQuery("SELECT seat,user FROM reservation WHERE bookdate=? AND booked=? AND unbook_time is NULL",[date("Ymd"),$time]);
		foreach($data as $d) $allusr[$d["seat"]]=$d["user"];
		$myDB->beginTransaction();
		foreach($_POST["data"] as $d) {
			/* 不重覆記缺席 */
			if($myDB->getCount("SELECT id FROM absent WHERE date=? AND time=? AND seat=?",[date("Y-m-d"),$time,$d])) {
				continue;
			}
			/* 記個人違規 */
			if(array_key_exists($d,$allusr)) {
				$myDB->doQuery("INSERT INTO absent (date,time,seat,user) VALUES (?,?,?,?)",[date("Y-m-d"),$time,$d,$allusr[$d]]);
				$absId=$myDB->lastInsId();
				$myDB->doQuery("INSERT INTO recentViolation (user,admin,seat,fault,date,absentId) VALUES (?,?,?,?,?,?)",
					[$allusr[$d],$admin,$d,$fault,date("Ymd"),$absId]);
			}
		}
		$myDB->commit();
		echo "登記完成";
		exit;
	}
	case "delRecentVio": {
		$absId=$myDB->doQuery("SELECT absentId FROM recentViolation WHERE id=?",[$_POST["id"]],true)[0];
		if(is_numeric($absId)) $myDB->doQuery("DELETE FROM absent WHERE id=?",[$absId]);
		$myDB->doQuery("DELETE FROM recentViolation WHERE id=?",[$_POST["id"]]);
		exit;
	}
	case "delPunish": {
		$data=$myDB->doQuery("SELECT user,authority,penalty,disabled_until FROM violation,account WHERE user=user_id AND id=?",[$_POST["id"]],true);
		if($data["disabled_until"] > date("Ymd")) {
			$penalty=$data["penalty"]-1;
			$auth=$data["authority"];
			$sql="UPDATE account SET penalty=?,authority=?";
			if($penalty <= 0) {
				$auth=$data["authority"] & (~AUTH_DISABLE);
				$sql.=",disabled_until=NULL";
			}
			$myDB->doQuery($sql." WHERE user_id=?",[$penalty,$auth,$data["user"]]);
		}
		$myDB->doQuery("DELETE FROM violation WHERE id=?",[$_POST["id"]]);
		exit;
	}
	case "getSeatFree": {
		$seat=strtoupper(trim($_POST["data"][0]));
		$room=substr($seat,0,1);
		$num=intval(substr($seat,1),10);
		$seat=$room.$num;
		$df=[];$wk=[];$tn=[];$val=[];
		$data=$myDB->doQuery("SELECT reserved FROM seat WHERE seat_id=?",[$seat],true);
		if($data && (count($data)<=0 || $data["reserved"])) {
			//no seat or reserved seat
		} else if(in_array($room,['A','B'])) {
			$data=$myDB->doQuery("SELECT * FROM room WHERE room_id=?",[$room],true);
			$avail=array_fill(1,7,0);
			foreach($avail as $k=>$v) {
				$avail[$k]=$data["avail".$k];
			}
			$dates=[];$dts=[];
			$d1=new DateTime($_POST["data"][1]);
			$d2=new DateTime($_POST["data"][2]);
			$d2=$d2->modify("+1 day");
			$interval=new DateInterval("P1D");
			foreach(new DatePeriod($d1, $interval, $d2) as $d) {
				$w=$d->format("N");
				if($w<6 && $avail[$w]>0) {
					foreach([TIME_AM,TIME_PM,TIME_NT] as $t) {
						if(($avail[$w] & $t) != $t) continue;
						array_push($dates,$d->format("Ymd"));
						array_push($dts,sprintf("%s-%d",$d->format("Ymd"),$t));
					}
				}
			}
			$timename=[TIME_AM=>"早上",TIME_PM=>"下午",TIME_NT=>"晚上"];
			$data=$myDB->doQuery("SELECT CONCAT(bookdate,'-',booked) as bookdatetime FROM reservation WHERE seat=? AND unbook_time IS NULL AND bookdate IN (".join(",",$dates).")",[$seat]);
			foreach(array_values(array_diff($dts,array_column($data,"bookdatetime"))) as $dt) {
				$d=explode("-",$dt);
				array_push($df,$d[0]);
				array_push($wk,sprintf(" (%s)",getWeekName($d[0])));
				array_push($tn,$timename[$d[1]]);
				array_push($val,$dt);
			}
		}
		echo json_encode(["s"=>$seat,"d"=>$df,"w"=>$wk,"t"=>$tn,"v"=>$val]);
		exit;
	}
	case "doBookings": {
		$user=getSession("login")["id"];
		$seat=strtoupper(trim($_POST["data"][0]));
		if($myDB->doQuery("SELECT reserved FROM seat WHERE seat_id=?",[$seat],true)[0]) {
			//the seat is reserved
		} else if(in_array(substr($seat,0,1),['A','B'])) {
			$myDB->beginTransaction();
			foreach(explode(",",$_POST["data"][1]) as $dts) {
				$dt=explode("-",$dts);
				if(0==$myDB->getCount("SELECT * FROM reservation WHERE bookdate=? AND booked=? AND unbook_time IS NULL",[$dt[0],$dt[1]])) {
					$myDB->doQuery("INSERT INTO reservation (user,seat,bookdate,booked) VALUES (?,?,?,?)",[$user,$seat,$dt[0],$dt[1]]);
				}
			}
			$myDB->commit();
		}
		exit;
	}
	default: exit;
}
?>
