<?php
require_once("../lib/utils.php");

function getRoomAvail($week) {
	global $myDB;
	$avail="avail".$week;
	$room=$myDB->doQuery("SELECT room_id,$avail FROM room");
	//return array_combine(array_column($room,"room_id"),array_column($room,$avail));
	$data=array();
	foreach($room as $r) {
		$data[$r["room_id"]]=$r[$avail];
	}
	return $data;
}

switch(@$_POST["cmd"]) {
	case "clickAnn": {
		$id=$_POST["id"];
		$myDB->doQuery("UPDATE announce SET click=click+1 WHERE id=?",array($id));
		$data=$myDB->doQuery("SELECT click FROM announce WHERE id=?",array($id),true)[0];
		echo $data;
		exit;
	}
	case "searchBooked": {
		$text=$_POST["text"];
		$sql="SELECT user_id,name FROM account WHERE ";
		if(strlen($text)==5 && is_numeric(substr($text,0,1))) {
			$uid_like=G2U(substr($text,0,1));
			$num=$text % 100;
			$class=($text % 10000 - $num)/100;
			$sql.="class=? AND num=? AND user_id LIKE ?";
			$opt=array($class,$num,$uid_like."%");
		} else {
			$sql.="user_id=? OR name=?";
			$opt=array($text,$text);
		}
		$user=$myDB->doQuery($sql,$opt);
		if(count($user)>0) {
			$user=$user[0];
			$data=$myDB->doQuery("SELECT seat,booked FROM reservation WHERE user=? AND bookdate=? AND unbook_time is NULL ORDER BY booked DESC",array($user["user_id"],date("Ymd")));
			$msg=sprintf("<kbd>%s</kbd> 今日",$text);
			if(count($data)>0) {
				$tval=array(TIME_AM,TIME_PM,TIME_NT);
				$tname=array("上午","下午","晚上");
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
		//echo json_encode(array_column($seat,"seat_id"));
		$data=array();
		foreach($seat as $s) {
			array_push($data,array($s["seat_id"],$s["reserved"]));
		}
		echo json_encode($data);
		exit;
	}
	case "getBookedSeat": {
		$rav=getRoomAvail(date("N",strtotime($_POST["date"])));
		$bookdate=date("Ymd",strtotime($_POST["date"]));
		$sql="SELECT seat,booked,name,user_id FROM reservation,account WHERE bookdate=? AND user=user_id AND unbook_time is NULL";
		$bookSeat=$myDB->doQuery($sql,array($bookdate));
		$tval=array(TIME_AM,TIME_PM,TIME_NT);
		$s=array();
		$data=array();
		$self=array("--","--","--");
		$uid=getSession("login")["id"];
		foreach($bookSeat as $a) {
			$s[$a["seat"]]=array("--","--","--",0);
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
		echo json_encode(getRoomAvail($_POST["week"]));
		exit;
	}
	case "doBooking": {
		$user=getSession("login")["id"];
		$date=$_POST["date"];
		$seat=$_POST["seat"];
		$tval=array(TIME_AM,TIME_PM,TIME_NT);
		$myDB->beginTransaction();
		for($t=0;$t<count($tval);$t++) {
			if(0==strlen($seat[$t])) continue;
			if(0==$data=$myDB->getCount("SELECT user FROM reservation WHERE seat=? AND booked=? AND bookdate=? AND unbook_time is NULL",array($seat[$t],$tval[$t],$date))) {
				$myDB->doQuery("INSERT INTO reservation (user,seat,booked,bookdate) VALUES (?,?,?,?)",array($user,$seat[$t],$tval[$t],$date));
			}
		}
		$myDB->commit();
		exit;
	}
	//-----------------
	case "getInfo": {
		$uid=getSession("login")["id"];
		$user=$myDB->doQuery("SELECT user_id,class,num,name,gender,def_pw,penalty,disabled_until FROM account WHERE user_id=?",array($uid),true);
		if($user["disabled_until"]) {
			$user["penalty"]=sprintf("%s　(停用至%s)",$user["penalty"],date("Y-m-d",strtotime($user["disabled_until"])));
		}
		if($user["class"] && $user["num"]) {
			$user["clsno"]=sprintf("%d%02d%02d",U2G($user["user_id"]),$user["class"],$user["num"]);
		} else {
			$user["clsno"]="無";
		}
		$user["idNum"]=$user["def_pw"];$user["def_pw"]=null;//change name to transfer
		echo json_encode($user);
		exit;
	}
	case "savePSWD": {
		$uid=getSession("login")["id"];
		$pswd=$_POST["data"];
		$myDB->doQuery("UPDATE account SET pswd=? WHERE user_id=?",array(encryptPW($pswd,$uid),$uid));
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
		$max=$myDB->getCount("SELECT id FROM reservation WHERE user=? AND unbook_time is NULL",array($uid));
		$max=ceil($max/$RPP);
		$reservation=$myDB->doQuery("SELECT id,bookdate,seat,booked FROM reservation WHERE user=? AND unbook_time is NULL ORDER BY bookdate DESC LIMIT ".sprintf("%d,%d",($page-1)*$RPP,$RPP),array($uid));
		$count=count($reservation);
		$tval=array(TIME_AM,TIME_PM,TIME_NT);
		$tname=array("上午","下午","晚上");
		$tcancel=array("060000","100000","153000");
		$data=array();
		for($i=0;$i<$count;$i++) {
			$cancel=(date("Ymd") < $reservation[$i]["bookdate"]);
			for($t=0;$t<count($tval);$t++) {
				if($reservation[$i]["booked"] & $tval[$t]) {
					$data[$i]["time"]=$tname[$t];
					if((date("Ymd") == $reservation[$i]["bookdate"]) && (date("His") < $tcancel[$t])) {
						$cancel=true;
					}
				}
			}
			$data[$i]["id"]=$reservation[$i]["id"];
			$data[$i]["date"]=$reservation[$i]["bookdate"];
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
		$max=$myDB->getCount("SELECT id FROM violation WHERE user=?",array($uid));
		$max=ceil($max/$RPP);

		$data=[]; $idx=0;
		if($page==1 && 0 < $myDB->getCount("SELECT fault,timestamp FROM recentViolation WHERE user=?",[$uid])) {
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
		$rav=getRoomAvail(date("N"));
		$bookdate=date("Ymd");
		$time=$_POST["time"];
		$absent=[];
		$data=$myDB->doQuery("SELECT seat FROM absent WHERE date=? AND time=?",[date("Y-m-d"),$time]);
		foreach($data as $d) array_push($absent,$d["seat"]);
		$bookSeat=$myDB->doQuery("SELECT seat,name,user,class,num FROM reservation,account WHERE user=user_id AND bookdate=? AND booked=? AND unbook_time is NULL",[$bookdate,$time]);
		$data=array();
		foreach($bookSeat as $a) {
			$seat["id"]=$a["seat"];
			$seat["name"]=sprintf("<code>%s</code><small> %d%02d%02d<br>%s</small>",$a["seat"],U2G($a["user"]),$a["class"],$a["num"],$a["name"]);
			array_push($data,$seat);
		}
		$n=count($data);
		$data["count"]=$n;
		$data["absent"]=$absent;
		echo json_encode($data);
		exit;
	}
	case "doRollcall": {
		$admin=getSession("login")["id"];
		$tval=array(TIME_OFF,TIME_AM,TIME_PM,TIME_NT,TIME_NT);
		$time=$tval[$_POST["time"]];
		$doPenalty=($_POST["time"]<count($tval)-1); //晚上第二節不記違規
		$fault=$myDB->doQuery("SELECT rule FROM rules WHERE id=1",null,true)[0];

		$allrsv=[];/* 所有保留位 */
		$data=$myDB->doQuery("SELECT seat_id,reserved FROM seat WHERE reserved >= 1");
		foreach($data as $d) $allrsv[$d["seat_id"]]=$d["reserved"];
		$allusr=[];/* 所有訂位者 */
		$data=$myDB->doQuery("SELECT seat,user FROM reservation WHERE bookdate=? AND booked=? AND unbook_time is NULL",[date("Ymd"),$time]);
		foreach($data as $d) $allusr[$d["seat"]]=$d["user"];
		$allcls=[];/* 班級保留位 */
		$data=$myDB->doQuery("SELECT reserved as C,COUNT(reserved) as N FROM seat WHERE reserved > 1 GROUP BY reserved");
		foreach($data as $d) $allcls[$d["C"]]=[$d["N"],0];

		foreach($_POST["data"] as $d) {
			/* 不重覆記缺席 */
			if($myDB->getCount("SELECT id FROM absent WHERE date=? AND time=? AND seat=?",[date("Y-m-d"),$time,$d])) {
				continue;
			}
			/* 記個人違規 */
			if(array_key_exists($d,$allusr) && $doPenalty) {
				$myDB->doQuery("INSERT INTO absent (date,time,seat,user) VALUES (?,?,?,?)",[date("Y-m-d"),$time,$d,$allusr[$d]]);
				$myDB->doQuery("INSERT INTO recentViolation (user,admin,seat,fault,date) VALUES (?,?,?,?,?)",
					[$allusr[$d],$admin,$d,$fault,date("Ymd")]);
			}
			/* 記班級缺席數 */
			if(array_key_exists($d,$allrsv) && $allrsv[$d] > 1) {
				$myDB->doQuery("INSERT INTO absent (date,time,seat,user) VALUES (?,?,?,?)",[date("Y-m-d"),$time,$d,$allrsv[$d]]);
				$allcls[$allrsv[$d]][1]++;
			}
		}
		foreach(array_keys($allcls) as $k) {
			$myDB->doQuery("INSERT INTO senior (date,time,class,num,absent) VALUES (?,?,?,?,?)",
				[date("Y-m-d"),$time,$k,$allcls[$k][0],$allcls[$k][1]]);
		}
		exit;
	}
	case "delRecentVio": {
		$myDB->doQuery("DELETE FROM recentViolation WHERE id=?",[$_POST["id"]]);
		exit;
	}
	case "delPunish": {
		$id=$_POST["id"];
		$myDB->doQuery("DELETE FROM violation WHERE id=?",array($id));
		exit;
	}
	default: exit;
}
?>
