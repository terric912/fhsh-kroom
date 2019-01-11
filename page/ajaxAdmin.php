<?php
require_once("../lib/utils.php");
if(!isAdmin()) {
	exit;
}
switch(@$_POST["cmd"]) {
	case "chkID": {
		$uid=@$_POST["uid"];
		$ret="error";
		if(strlen($uid)>0 && ((!is_numeric(substr($uid,0,1))) || (strlen($uid)==6 && is_numeric($uid)))) {
			if(0 == $myDB->getCount("SELECT * FROM account WHERE user_id=?",[@$_POST["uid"]])) {
				$ret="ok";
			}
		}
		echo $ret;
		exit;
	}
	case "listUser": {
		$sql="SELECT user_id,class,num,name,penalty,authority FROM account";
		$data=[];
		$cmd=explode(",",@$_POST["list"]);
		if(count($cmd)==2) {
			$cmdlen=strlen($cmd[1]);
			switch($cmd[0]) {
				case "listA":
					if($cmdlen!=1) break;
					switch($cmd[1]) {
						case "0": $auth="&1"; break; //停用帳號
						case "1": $auth="&2"; break; //教師
						case "2": $auth="=4"; break; //工讀生
						case "3": $auth="=6"; break; //管理員
					}
					$data=$myDB->doQuery($sql." WHERE authority".$auth." ORDER BY user_id ASC");
					break;
				case "list":
					if(!is_numeric(substr($cmd[1],0,1)) && $cmdlen > 0) {
						$data=$myDB->doQuery($sql." WHERE (user_id LIKE ? OR name=?) ORDER BY user_id ASC",["%".$cmd[1]."%",$cmd[1]]);
					} elseif($cmdlen==1) { //年級
						$uid_like=G2U($cmd[1]);
						$data=$myDB->doQuery($sql." WHERE user_id LIKE ? ORDER BY user_id ASC",[$uid_like."%"]);
					} elseif($cmdlen==3) { //班級
						$uid_like=G2U(substr($cmd[1],0,1));
						$class=$cmd[1]%100;
						$data=$myDB->doQuery($sql." WHERE class=? AND user_id LIKE ? ORDER BY num ASC",[$class,$uid_like."%"]);
					} elseif($cmdlen==5) { //班級座號
						$uid_like=G2U(substr($cmd[1],0,1));
						$num=$cmd[1]%100;
						$class=($cmd[1]%10000-$num)/100;
						$data=$myDB->doQuery($sql." WHERE class=? AND num=? AND user_id LIKE ? ORDER BY user_id ASC",[$class,$num,$uid_like."%"]);
					} else { //帳號
						$data=$myDB->doQuery($sql." WHERE user_id=? ORDER BY user_id ASC",[$cmd[1]]);
					}
					break;
			}
		}
		$newdata=[];
		foreach($data as $d) {
			$uid=$d["user_id"];
			$clsno="無";
			if(is_numeric($uid)) {
				$clsno=sprintf("%d%02d%02d",U2G($uid),$d["class"],$d["num"]);
			}
			$nd["uid"]=$uid;
			$nd["cln"]=$clsno;
			$nd["name"]=$d["name"];
			$nd["penalty"]=$d["penalty"];
			$nd["auth"]=getAuthStr($d["authority"]);
			$nd["disable"]=($d["authority"] & AUTH_DISABLE);
			$nd["self"]=(getSession("login")["id"] == $uid);
			array_push($newdata,$nd);
		}
		echo json_encode($newdata);
		exit;//listUser
	}
	case "addUser": {
		parse_str($_POST["data"],$data);
		$auth=0;
		switch($data["auth"]) {
			case 0: $auth=0; break;
			case 1: $auth=AUTH_STAFF; break;
			case 2: $auth=AUTH_MANAGE; break;
			case 3: $auth=AUTH_ADMIN; break;
		}
		if(isset($data["disable"])) $auth|=AUTH_DISABLE;
		$myDB->doQuery("INSERT INTO account (user_id,pswd,authority,name,gender,def_pw) VALUES (?,?,?,?,?,?)",
			[$data["uid"],encryptPW($data["pswd"],$data["uid"]),$auth,$data["name"],$data["gender"],$data["idNum"]]);
		if(isset($data["clsnum"])) {
			$clsnum=$data["clsnum"];
			$num=$clsnum%100;
			$cls=(($clsnum-$num)/100)%100;
			$myDB->doQuery("UPDATE account SET class=?, num=? WHERE user_id=?",[$cls,$num,$data["uid"]]);
		}
		exit;
	}
	case "editUser": {
		parse_str($_POST["data"],$data);
		$auth=0;
		$disDate=NULL;
		switch($data["auth"]) {
			case 0: $auth=0; break;
			case 1: $auth=AUTH_STAFF; break;
			case 2: $auth=AUTH_MANAGE; break;
			case 3: $auth=AUTH_ADMIN; break;
		}
		if(isset($data["disable"])) {
			$auth|=AUTH_DISABLE;
			$disDate=date("Ymd",strtotime($data["disDate"]));
		}
		$myDB->doQuery("UPDATE account SET authority=?,name=?,gender=?,def_pw=?,penalty=?,disabled_until=? WHERE user_id=?",
			[$auth,$data["name"],$data["gender"],$data["idNum"],$data["penalty"],$disDate,$data["uid"]]);
		if(isset($data["class"]) && isset($data["num"])) {
			$myDB->doQuery("UPDATE account SET class=?, num=? WHERE user_id=?",[$data["class"],$data["num"],$data["uid"]]);
		}
		if(isset($data["pswd"])) {
			$myDB->doQuery("UPDATE account SET pswd=? WHERE user_id=?",[encryptPW($data["pswd"],$data["uid"]),$data["uid"]]);
		}
		exit;
	}
	case "addExcel": {
		set_time_limit(0);
		$uploadfile=tempnam(UPLOAD_DIR,"php");
		file_put_contents($uploadfile,base64_decode(substr($_POST["data"],strpos($_POST["data"],"base64")+7)));
		$data=getExcel($uploadfile);
		unlink($uploadfile);
		$newuser=[]; $exist=[];
		//年級、班級、座號、學號、性別、姓名、身份證
		foreach($data as $sheet) {
			foreach($sheet as $row) {
				list(,$cls,$num,$uid,$sex,$name,$defpw)=$row;
				if(0 == $myDB->getCount("SELECT * FROM account WHERE user_id=?",[$uid])) {
					array_push($newuser,[$uid,encryptPW($defpw,$uid),$cls,$num,$sex,$name,0,$defpw]);
				} else {
					array_push($exist,[$cls,$num,$sex,$name,$defpw,$uid]);
				}
			}
		}
		$myDB->setPrepare("INSERT INTO account (user_id,pswd,class,num,gender,name,authority,def_pw) VALUES (?,?,?,?,?,?,?,?)");
		foreach($newuser as $data) {
			$myDB->doExecute($data);
		}
		$myDB->setPrepare("UPDATE account SET class=?,num=?,gender=?,name=?,def_pw=? WHERE user_id=?");
		foreach($exist as $data) {
			$myDB->doExecute($data);
		}
		printf("新增%d筆，修改%d筆。",count($newuser),count($exist));
		if(count($exist)>0) {
			$msg=[];
			foreach($exist as $data) array_push($msg,join("　",$data));
			printf("<div>修改的是：<br>%s</div>",join("<br>　",$msg));
		}
		exit;
	}
	case "ban": {
		foreach($_POST["uid"] as $uid) {
			if(getSession("login")["id"] == $uid) continue;
			$user=$myDB->doQuery("SELECT authority FROM account WHERE user_id=?",[$uid],true);
			$auth=$user["authority"] | AUTH_DISABLE;
			$myDB->doQuery("UPDATE account SET authority=? WHERE user_id=?",[$auth,$uid]);
			$myDB->doQuery("DELETE FROM reservation WHERE user=? AND bookdate>=?",[$uid,date("Ymd")]);
		}
		exit;
	}
	case "enable": {
		foreach($_POST["uid"] as $uid) {
			if(getSession("login")["id"] == $uid) continue;
			$user=$myDB->doQuery("SELECT authority FROM account WHERE user_id=?",[$uid],true);
			$auth=$user["authority"] & (~AUTH_DISABLE);
			$myDB->doQuery("UPDATE account SET authority=? WHERE user_id=?",[$auth,$uid]);
		}
		exit;
	}
	case "del": {
		foreach($_POST["uid"] as $uid) {
			if(getSession("login")["id"] == $uid) continue;
			$myDB->doQuery("DELETE FROM account WHERE user_id=?",[$uid]);
			$myDB->doQuery("DELETE FROM reservation WHERE user=?",[$uid]);
			$myDB->doQuery("DELETE FROM absent WHERE user=?",[$uid]);
			$myDB->doQuery("DELETE FROM violation WHERE user=?",[$uid]);
			$myDB->doQuery("DELETE FROM recentViolation WHERE user=?",[$uid]);
		}
		exit;
	}
	case "edit": {
		$user=$myDB->doQuery("SELECT user_id,class,num,name,gender,penalty,def_pw,authority,disabled_until FROM account WHERE user_id=?",[$_POST["uid"]],true);
		$user["disable"]=($user["authority"] & AUTH_DISABLE);
		if($user["disabled_until"]) {
			$user["disDate"]=date("Y-m-d",strtotime($user["disabled_until"]));
		} else {
			$user["disDate"]="2999-12-31";
		}
		$user["self"]=(getSession("login")["id"] == $_POST["uid"]);
		$user["idNum"]=$user["def_pw"];$user["def_pw"]=null;//change name to transfer
		switch($user["authority"] & (~AUTH_DISABLE)) {
			case AUTH_ADMIN: $user["auth"]=3; break;
			case AUTH_MANAGE: $user["auth"]=2; break;
			case AUTH_STAFF: $user["auth"]=1; break;
			default: $user["auth"]=0; break;
		}
		echo json_encode($user);
		exit;
	}
	//-----------------
	case "longReserve": {
		$user=[]; $seat=[];
		for($i=1;$i<count($_POST["data"]);$i++) {
			$user[$i]=ClsNo2Uid($_POST["data"][$i][0]);
			$seat[$i]=strtoupper($_POST["data"][$i][1]);
		}
		$check=[]; $data=[];
		$dt=strtotime($_POST["data"][0][0]);
		$dtend=strtotime($_POST["data"][0][1]);
		while($dt <= $dtend){
			$week=date("w",$dt);
			$date=date("Ymd",$dt);
			for($i=1;$i<count($_POST["data"]);$i++) {
				$days=$_POST["data"][$i][2];
				if($days[$week]==1) {
					array_push($check,[$seat[$i],TIME_NT,$date]);
					array_push($data,[$user[$i],$seat[$i],TIME_NT,$date]);
				}
			}
			$dt=strtotime("+1 day",$dt);
		}
		$msg="";
		$myDB->beginTransaction();
		for($i=0;$i<count($data);$i++){
			if(0==$myDB->getCount("SELECT user FROM reservation WHERE seat=? AND booked=? AND bookdate=? AND unbook_time is NULL",$check[$i])) {
				$myDB->doQuery("INSERT INTO reservation (user,seat,booked,bookdate) VALUES (?,?,?,?)",$data[$i]);
			} else {
				$msg.=sprintf("　%s %s %s\n",$data[$i][0],$data[$i][3],$data[$i][1]);
			}
		}
		$myDB->commit();
		if(strlen($msg)>0) {
			$msg="以下資料預訂失敗：\n".$msg;
		} else {
			$msg="完成預訂！";
		}
		echo $msg;
		exit;
	}
	case "doBooking": {
		$seat=strtoupper($_POST["data"]["seat"]);
		$date=date("Ymd",strtotime($_POST["data"]["date"]));
		$time=$_POST["data"]["time"];
		$uid=$_POST["data"]["uid"];
		$user=ClsNo2Uid($uid);
		if(strlen($user)==6) {
			$myDB->doQuery("INSERT INTO reservation (user,seat,booked,bookdate) VALUES (?,?,?,?)",[$user,$seat,$time,$date]);
			echo json_encode(["error"=>0,"msg"=>"訂位成功！"]);
		} else {
			echo json_encode(["error"=>1,"msg"=>"查無此人！"]);
		}
		exit;
	}
	case "getAvSeats": {
		$avr=$myDB->doQuery("SELECT room_id FROM room WHERE avail".date("N",strtotime($_POST["date"]))."&".$_POST["time"]);
		$avrs="'[";
		foreach($avr as $r) $avrs.=$r["room_id"];
		$avrs.="]'";
		$allseats=$myDB->doQuery("SELECT seat_id FROM seat WHERE reserved=0 AND seat_id REGEXP ".$avrs);
		$booked=$myDB->doQuery("SELECT seat FROM reservation WHERE bookdate=? AND booked=? AND unbook_time IS NULL",
			[date("Ymd",strtotime($_POST["date"])),$_POST["time"]]);
		$a=[]; $b=[];
		foreach($allseats as $x) array_push($a,$x["seat_id"]);
		foreach($booked as $x) array_push($b,$x["seat"]);
		echo json_encode(array_diff($a,$b));
		exit;
	}
	case "saveReservedSeat": {
		$myDB->setPrepare("UPDATE room SET avail".join("=?, avail",range(1,7))."=? WHERE room_id=?");
		foreach($_POST["chks"] as $week) {
			$myDB->doExecute($week);
		}
		$myDB->doQuery("UPDATE seat SET reserved=0 WHERE reserved > 0");
		$myDB->setPrepare("UPDATE seat SET reserved=? WHERE seat_id=?");
		foreach($_POST["reserved"] as $rsv) {
			$myDB->doExecute($rsv);
		}
		exit;
	}
	case "saveRule": {
		$myDB->setPrepare("UPDATE rules SET rank=? WHERE id=?");
		for($rank=0;$rank<count($_POST["rules"]);$rank++) {
			$myDB->doExecute([$rank,$_POST["rules"][$rank]]);
		}
		exit;
	}
	case "addRule": {
		$max=$myDB->doQuery("SELECT MAX(rank) FROM rules",null,true)[0];
		$myDB->doQuery("UPDATE rules SET rank=? WHERE id=0",[$max+1]);
		$myDB->doQuery("INSERT INTO rules (rule,rank) VALUES (?,?)",[$_POST["newrule"],$max]);
		exit;
	}
	case "delRule": {
		$myDB->doQuery("DELETE FROM rules WHERE id=?",[$_POST["ruleid"]]);
		exit;
	}
	case "getViolation": {
		switch($_POST["opt"]) {
			case 1:
				$id=ClsNo2Uid($_POST["data"]);
				$violation=$myDB->doQuery("SELECT id,user,fault,name,date,class,num,penalty FROM violation,account WHERE user=user_id AND user=? ORDER BY timestamp DESC",[$id]);
				break;
			case 2:
				$date=date("Ymd",strtotime($_POST["data"]));
				$violation=$myDB->doQuery("SELECT id,user,fault,name,date,class,num,penalty FROM violation,account WHERE user=user_id AND date=? ORDER BY user ASC",[$date]);
				break;
			default: exit;
		}
		$count=count($violation);
		$data=[];
		for($i=0;$i<$count;$i++) {
			$data[$i]["id"]=$violation[$i]["id"];
			$data[$i]["uid"]=$violation[$i]["user"];
			$data[$i]["date"]=date("Y-m-d",strtotime($violation[$i]["date"]));
			$data[$i]["name"]=sprintf("%s/%s",$violation[$i]["user"],$violation[$i]["name"]);
			$data[$i]["item"]=$violation[$i]["fault"];
			if($violation[$i]["class"] && $violation[$i]["num"]) {
				$data[$i]["tooltip"]=sprintf("%d年%d班%d號／違規%d點",
					U2G($violation[$i]["user"]),$violation[$i]["class"],$violation[$i]["num"],$violation[$i]["penalty"]);
			} else {
				$data[$i]["tooltip"]=sprintf("無班級座號");
			}
		}
		$data["count"]=$count;
		echo json_encode($data);
		exit;
	}
	case "getReservation": {
		$page=$_POST["page"];
		$RPP=$_POST["recperpage"];
		switch($_POST["opt"]) {
			case 1:
				$id="user";
				$opt=ClsNo2Uid($_POST["data"]);
				break;
			case 2:
				$id="bookdate";
				$opt=date("Ymd",strtotime($_POST["data"]));
				break;
			case 3:
				$id="seat";
				$opt=$_POST["data"];
				break;
			default: exit;
		}
		$sql="SELECT id,seat,bookdate,booked,user,timestamp,unbook_time,name,class,num,penalty FROM reservation,account WHERE user=user_id AND ".$id."=? ORDER BY bookdate DESC,timestamp DESC";
		if($RPP>0) {
			$sql.=sprintf(" LIMIT %d,%d",($page-1)*$RPP,$RPP);
			$max=$myDB->getCount("SELECT id FROM reservation WHERE ".$id."=?",[$opt]);
			$max=ceil($max/$RPP);
		} else {
			$max=1;
		}
		$reservation=$myDB->doQuery($sql,[$opt]);
		$count=count($reservation);
		$tval=[TIME_AM,TIME_PM,TIME_NT];
		$tname=["上午","下午","晚上"];
		$data=[];
		for($i=0;$i<$count;$i++) {
			for($t=0;$t<count($tval);$t++) {
				if($reservation[$i]["booked"] & $tval[$t]) {
					$data[$i]["id"]=$reservation[$i]["id"];
					$data[$i]["uid"]=$reservation[$i]["user"];
					$data[$i]["seat"]=$reservation[$i]["seat"];
					$data[$i]["date"]=sprintf("%s (%s)",$reservation[$i]["bookdate"],getWeekName($reservation[$i]["bookdate"]));
					$data[$i]["time"]=$tname[$t];
					$data[$i]["t0"]=($reservation[$i]["unbook_time"])?$reservation[$i]["unbook_time"]:"--";
					$data[$i]["t1"]=$reservation[$i]["timestamp"];
					$data[$i]["user"]=sprintf("%s/%s",$reservation[$i]["user"],$reservation[$i]["name"]);
					if($reservation[$i]["class"] && $reservation[$i]["num"]) {
						$data[$i]["tooltip"]=sprintf("%d年%d班%d號／違規%d點",
							U2G($reservation[$i]["user"]),$reservation[$i]["class"],$reservation[$i]["num"],$reservation[$i]["penalty"]);
					} else {
						$data[$i]["tooltip"]=sprintf("無班級座號");
					}
				}
			}
		}
		$data["count"]=$count;
		$data["pages"]=getPages($page,$max);
		echo json_encode($data);
		exit;
	}
	case "delReservation": {
		$myDB->doQuery("DELETE FROM reservation WHERE id IN (".join(",",$_POST["data"]).")");
		exit;
	}
	case "getInfo": {
		$uid=$_POST["uid"];
		$info=$myDB->doQuery("SELECT name,class,num FROM account WHERE user_id=?",[$uid],true);
		$seat=$myDB->doQuery("SELECT bookdate,booked,seat FROM reservation WHERE user=? AND unbook_time is NULL ORDER BY bookdate DESC LIMIT 0,10",[$uid]);
		$vios=$myDB->doQuery("SELECT date,fault FROM violation WHERE user=? ORDER BY timestamp DESC LIMIT 0,10",[$uid]);
		$data=[];
		$data["name"]=$info["name"];
		$data["clsno"]=sprintf("%d年%d班%d號",U2G($uid),$info["class"],$info["num"]);
		$data["seat"]=$seat;
		$data["fault"]=$vios;
		echo json_encode($data);
		exit;
	}
	//-----------------
	case "getAnn": {
		$data=$myDB->doQuery("SELECT * FROM announce WHERE id=?",[$_POST["id"]],true);
		echo json_encode($data);
		exit;
	}
	case "delAnn": {
		$attachment=$myDB->doQuery("SELECT attachment FROM announce WHERE id=?",[$_POST["id"]],true)[0];
		if($attachment) {
			@unlink(UPLOAD_DIR.$attachment);
		}
		$myDB->doQuery("DELETE FROM announce WHERE id=?",[$_POST["id"]]);
		exit;
	}
	//-----------------
	case "getHistory": {
		$date1=date("Ymd",strtotime($_POST["date1"]));
		$date2=date("Ymd",strtotime($_POST["date2"]));
		$vios=$myDB->doQuery("SELECT date,COUNT(*) as N FROM violation WHERE date BETWEEN ? AND ? GROUP BY date ORDER BY date",[$date1,$date2]);
		$seats=$myDB->doQuery("SELECT bookdate,SUBSTRING(seat,1,1) as R,COUNT(*) as N FROM reservation WHERE bookdate BETWEEN ? AND ? AND unbook_time is NULL GROUP BY bookdate,R ORDER BY bookdate ASC",[$date1,$date2]);
		$clsRv=$myDB->doQuery("SELECT substring(user,1,1) as G,class,COUNT(*) as N FROM reservation,account WHERE user=user_id AND bookdate BETWEEN ? AND ? AND unbook_time is NULL GROUP BY G,class",[$date1,$date2]);
		$item=[];
		foreach($seats as $s) {
			$d=$s["bookdate"];
			if(!array_key_exists($d,$item)) {
				$item[$d]["A"]=$item[$d]["B"]=$item[$d]["C"]=$item[$d]["D"]=$item[$d]["S"]=$item[$d]["X"]=0;
			}
			$item[$d][$s["R"]]=$s["N"];
			$item[$d]["S"]+=$s["N"];
		}
		foreach($vios as $v) {
			$d=$v["date"];
			if(!array_key_exists($d,$item)) {
				$item[$d]["A"]=$item[$d]["B"]=$item[$d]["C"]=$item[$d]["D"]=0;
			}
			$item[$d]["X"]=$v["N"];
		}
		$data=[];
		$sum["date"]="總　計";
		$sum["A"]=$sum["B"]=$sum["C"]=$sum["D"]=$sum["S"]=$sum["X"]=0;
		foreach(array_keys($item) as $k) {
			$A=$item[$k];
			$A["date"]=sprintf("%s (%s)",$k,getWeekName($k));
			foreach(["A","B","C","D","S","X"] as $i) {
				$sum[$i] += $A[$i];
			}
			array_push($data,$A);
		}
		array_push($data,$sum);
		$data["count"]=count($data);
		$data["title"]=sprintf("%s-%s",$date1,$date2);
		$data["G"]=[];
		foreach($clsRv as $c) {
			$G=U2G($c["G"])*100+$c["class"];
			$data["G"][$G]=$c["N"];
		}
		echo json_encode($data);
		exit;
	}
	case "getRank": {
		$date1=date("Ymd",strtotime($_POST["date1"]));
		$date2=date("Ymd",strtotime($_POST["date2"]));
		$rank=$_POST["rank"];
		$vios=$myDB->doQuery("SELECT user,name,COUNT(*) FROM violation,account WHERE user=user_id AND date BETWEEN ? AND ? GROUP BY user ORDER BY COUNT(*) DESC,user ASC LIMIT 0,".$rank,[$date1,$date2]);
		$seats=$myDB->doQuery("SELECT user,name,COUNT(*) FROM reservation,account WHERE user=user_id AND unbook_time is NULL AND bookdate BETWEEN ? AND ? GROUP BY user ORDER BY COUNT(*) DESC,user ASC LIMIT 0,".$rank,[$date1,$date2]);
		$data=[];
		for($i=0;$i<$rank;$i++) {
			if($i>=count($vios)) {
				$item["Vuser"]="--";
				$item["Vnum"]="N/A";
			} else {
				$item["Vuid"]=$vios[$i]["user"];
				$item["Vuser"]=sprintf("%s/%s",$vios[$i]["user"],$vios[$i]["name"]);
				$item["Vnum"]=$vios[$i]["COUNT(*)"];
			}
			if($i>=count($seats)) {
				$item["Ruser"]="--";
				$item["Rnum"]="N/A";
			} else {
				$item["Ruid"]=$seats[$i]["user"];
				$item["Ruser"]=sprintf("%s/%s",$seats[$i]["user"],$seats[$i]["name"]);
				$item["Rnum"]=$seats[$i]["COUNT(*)"];
			}
			array_push($data,$item);
		}
		$data["count"]=max(count($vios),count($seats));
		echo json_encode($data);
		exit;
	}
	case "getSenior": {
		$date1=date("Ymd",strtotime($_POST["date1"]));
		$date2=date("Ymd",strtotime($_POST["date2"]));
		$result=[];$data=[["出席人數"]];$date=[""];

		//班級
		$acls=$myDB->doQuery("SELECT class FROM senior WHERE date BETWEEN ? AND ? GROUP BY class ORDER BY class",[$date1,$date2]);
		foreach($acls as $c) array_push($data[0],$c["class"]);
		array_push($data[0],"總共");
		$lenCol=count($data[0]);

		//日期
		$dates=$myDB->doQuery("SELECT date FROM senior WHERE date BETWEEN ? AND ? GROUP BY date ORDER BY date",[$date1,$date2]);
		foreach($dates as $d) {
			array_push($date,$d["date"]);
			array_push($data,array_pad([$d["date"]],$lenCol,""));
		}
		array_push($data,array_pad(["平均"],$lenCol,0));
		$lenRow=count($date);

		//預設填入保留人數
		$all=$myDB->doQuery("SELECT date,class,num FROM senior WHERE date BETWEEN ? AND ? GROUP BY date,class,num",[$date1,$date2]);
		foreach($all as $a) {
			$d=array_search($a["date"],$date);
			$c=array_search($a["class"],$data[0]);
			$data[$d][$c]=$a["num"];

			$data[$lenRow][$c]+=$a["num"];
			$data[$d][$lenCol-1]+=$a["num"];
			$data[$lenRow][$lenCol-1]+=$a["num"];
		}

		//找出有缺席的最小值，修改出席人數
		$all=$myDB->doQuery("SELECT date,class,num,MIN(absent) as min FROM senior WHERE absent>0 AND absent<num AND date BETWEEN ? AND ? GROUP BY date,class,num",[$date1,$date2]);
		foreach($all as $a) {
			$d=array_search($a["date"],$date);
			$c=array_search($a["class"],$data[0]);
			$data[$d][$c]=sprintf("%d/%d",$a["num"]-$a["min"],$a["num"]);

			$data[$lenRow][$c]-=$a["min"];
			$data[$d][$lenCol-1]-=$a["min"];
			$data[$lenRow][$lenCol-1]-=$a["min"];
		}
		for($j=1;$j<$lenCol;$j++) $data[$lenRow][$j]=round($data[$lenRow][$j]/($lenRow-1),2);

		$result["d1"]=$date[1];
		$result["d2"]=$date[$lenRow-1];
		$result["length"]=$lenCol;
		$result["count"]=$lenRow+1;
		$result["data"]=$data;

		$alert_times=3;
		$user=$myDB->doQuery("SELECT user FROM reservation WHERE bookdate>? AND unbook_time is NULL GROUP BY user",[date("Ymd",strtotime("+1 week"))]);
		$data=$myDB->doQuery("SELECT user,name,class,num,COUNT(user) as N FROM violation,account WHERE user=user_id AND user IN (".join(",",array_column($user,"user")).") AND date BETWEEN ? AND ? GROUP BY user HAVING N>=? ORDER BY N DESC,class ASC,num ASC",[$date1,$date2,$alert_times]);
		$result["msg"]="";
		if(count($data)>0) {
			$result["msg"]=sprintf("違規次數 %d 次以上的有：",$alert_times);
			foreach($data as $d) {
				$color=($d["N"]>4)?"text-danger bg-danger":(($d["N"]<4)?"text-primary":"text-danger bg-warning");
				$result["msg"].=sprintf("<br>　<span class=\"%s\">%d年%02d班%02d號 %s(%s) 違規%d次</span>",$color,U2G($d["user"]),$d["class"],$d["num"],$d["name"],$d["user"],$d["N"]);
			}
		}
		echo json_encode($result);
		exit;
	}
	case "exportSenior": {
		$date1=date("Ymd",strtotime($_POST["date1"]));
		$date2=date("Ymd",strtotime($_POST["date2"]));
		$data=[["出席人數"]];$date=[""];

		//班級
		$acls=$myDB->doQuery("SELECT class FROM senior WHERE date BETWEEN ? AND ? GROUP BY class ORDER BY class",[$date1,$date2]);
		foreach($acls as $c) array_push($data[0],$c["class"]);
		array_push($data[0],"總共");
		$lenCol=count($data[0]);

		//日期
		$dates=$myDB->doQuery("SELECT date FROM senior WHERE date BETWEEN ? AND ? GROUP BY date ORDER BY date",[$date1,$date2]);
		foreach($dates as $d) {
			array_push($date,$d["date"]);
			array_push($data,array_pad([$d["date"]],$lenCol,0));
		}
		array_push($data,array_pad(["平均"],$lenCol,0));
		$lenRow=count($date);

		//預設填入保留人數
		$all=$myDB->doQuery("SELECT date,class,num FROM senior WHERE date BETWEEN ? AND ? GROUP BY date,class,num",[$date1,$date2]);
		foreach($all as $a) {
			$d=array_search($a["date"],$date);
			$c=array_search($a["class"],$data[0]);
			$data[$d][$c]=$a["num"];

			$data[$lenRow][$c]+=$a["num"];
			$data[$d][$lenCol-1]+=$a["num"];
			$data[$lenRow][$lenCol-1]+=$a["num"];
		}

		//找出有缺席的最小值，修改出席人數
		$all=$myDB->doQuery("SELECT date,class,num,MIN(absent) as min FROM senior WHERE absent>0 AND absent<num AND date BETWEEN ? AND ? GROUP BY date,class,num",[$date1,$date2]);
		foreach($all as $a) {
			$d=array_search($a["date"],$date);
			$c=array_search($a["class"],$data[0]);
			$data[$d][$c]=$a["num"]-$a["min"];

			$data[$lenRow][$c]-=$a["min"];
			$data[$d][$lenCol-1]-=$a["min"];
			$data[$lenRow][$lenCol-1]-=$a["min"];
		}
		for($j=1;$j<$lenCol;$j++) $data[$lenRow][$j]=round($data[$lenRow][$j]/($lenRow-1),2);

		//統計每天各座位的出席情況
		$excel=new PHPExcel(); $sheet=[];
		$activeSheet=$excel->getSheet(0)->setTitle("高三班級統計")->fromArray($data);
		$activeSheet->getColumnDimension("A")->setAutoSize(true);

		$result=[];$seats=[]; $rows=[]; $dates=["出席座位"];
		$data=$myDB->doQuery("SELECT bookdate FROM reservation WHERE bookdate BETWEEN ? AND ? GROUP BY bookdate ORDER BY bookdate",[$date1,$date2]);
		foreach($data as $d) array_push($dates,$d["bookdate"]);
		foreach(range('A','D') as $a) {
			$rows[$a]=[];
			array_push($rows[$a],$dates);
		}
		$len=count($dates);
		$data=$myDB->doQuery("SELECT seat_id FROM seat");
		foreach($data as $d) {
			$result[$d["seat_id"]]=array_fill(0,$len+1,"");
			$result[$d["seat_id"]][0]=$d["seat_id"];
			array_push($seats,$d["seat_id"]);
		}
		natsort($seats);

		$absent=[];
		$data=$myDB->doQuery("SELECT date,seat FROM absent WHERE date BETWEEN ? AND ? AND time=?",[$date1,$date2,TIME_NT]);
		foreach($data as $d) array_push($absent,sprintf("%s-%s",date("Ymd",strtotime($d["date"])),$d["seat"]));

		$data=$myDB->doQuery("SELECT seat,bookdate,name,user,class,num FROM reservation,account WHERE user=user_id AND bookdate BETWEEN ? AND ? AND booked=? AND unbook_time is NULL",[$date1,$date2,TIME_NT]);
		foreach($data as $a) {
			if(FALSE===array_search(sprintf("%s-%s",$a["bookdate"],$a["seat"]),$absent)) {
				$idx=array_search($a["bookdate"],$dates);
				$result[$a["seat"]][$idx]=sprintf("%d%02d%02d\n%s",U2G($a["user"]),$a["class"],$a["num"],$a["name"]);
			}
		}
		foreach($seats as $s) array_push($rows[substr($s,0,1)],$result[$s]);
		//下載xlsx檔
		foreach(range('A','D') as $r) {
			$sheet[$r]=new PHPExcel_Worksheet($excel,$r);
			$sheet[$r]->fromArray($rows[$r]);
			foreach(range('A',$sheet[$r]->getHighestDataColumn()) as $col) $sheet[$r]->getColumnDimension($col)->setWidth(11);
			foreach($sheet[$r]->getCellCollection(false) as $cell) {
				$sheet[$r]->getCell($cell)->getStyle()->getAlignment()
					->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER)
					->setVertical(PHPExcel_Style_Alignment::VERTICAL_CENTER)
					->setWrapText(true);
			}
			$excel->addSheet($sheet[$r]);
		}
		$filename=sprintf("kroom_%s-%s.xlsx",$date1,$date2);
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment;filename='.$filename);
		$objWriter = new PHPExcel_Writer_Excel2007($excel);
		$objWriter->setPreCalculateFormulas(false);
		$objWriter->save('php://output');
		exit;
	}
	case "exportSeat": {
		$date=date("Ymd",strtotime($_POST["date"]));
		$time=$_POST["time"];
		$result=[];$seats=[];$absent=[];

		$data=$myDB->doQuery("SELECT seat_id FROM seat");
		foreach($data as $d) array_push($seats,$d["seat_id"]);
		natsort($seats);

		$data=$myDB->doQuery("SELECT seat,user FROM absent WHERE date=? AND time=?",[$date,$time]);
		foreach($data as $d) array_push($absent,$d["seat"]);

		$data=$myDB->doQuery("SELECT seat,name,user,class,num FROM reservation,account WHERE user=user_id AND bookdate=? AND booked=? AND unbook_time is NULL",[$date,$time]);
		foreach($data as $a) {
			$clsno=sprintf("%d%02d%02d",U2G($a["user"]),$a["class"],$a["num"]);
			$result[$a["seat"]]=[$a["seat"],$clsno,$a["name"],((in_array($a["seat"],$absent))?"缺":"")];
		}
		//下載xlsx檔
		$rows=[];
		foreach(range('A','D') as $a) {
			$rows[$a]=[];
			array_push($rows[$a],["座位","班級座號","姓名","缺席"]);
		}
		foreach($seats as $s) {
			array_push($rows[substr($s,0,1)],(array_key_exists($s,$result)?$result[$s]:[$s]));
		}
		$excel=new PHPExcel(); $sheet=[];
		$excel->removeSheetByIndex($excel->getActiveSheetIndex());
		foreach(range('A','D') as $r) {
			$sheet[$r]=new PHPExcel_Worksheet($excel,$r);
			$sheet[$r]->fromArray($rows[$r]);
			$excel->addSheet($sheet[$r]);
		}
		$filename=sprintf("seat_%s%s.xlsx",$date,($time==1)?"NT":(($time==2)?"PM":"AM"));
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment;filename='.$filename);
		$objWriter = new PHPExcel_Writer_Excel2007($excel);
		$objWriter->setPreCalculateFormulas(false);
		$objWriter->save('php://output');
		exit;
	}
	case "getSeat": {
		$date=date("Ymd",strtotime($_POST["data"]["date"]));
		$time=$_POST["data"]["time"];
		$result=[];$absent=[];$reserved=[];
		$data=$myDB->doQuery("SELECT seat,user FROM absent WHERE date=? AND time=?",[$date,$time]);
		foreach($data as $d) array_push($absent,$d["seat"]);
		$data=$myDB->doQuery("SELECT seat_id,reserved FROM seat WHERE reserved > 0");
		foreach($data as $a) {
			$seat["id"]=$a["seat_id"];
			$seat["name"]=($a["reserved"]>1)? $a["reserved"]:$a["seat_id"];
			$seat["class"]=($a["reserved"]>1)? "reserved r".$a["reserved"]:"reserved";
			array_push($result,$seat);
			array_push($reserved,$a["seat_id"]);
		}
		$data=$myDB->doQuery("SELECT seat,name,user,class,num FROM reservation,account WHERE user=user_id AND bookdate=? AND booked=? AND unbook_time is NULL",[$date,$time]);
		foreach($data as $a) {
			$seat["id"]=$a["seat"];
			$seat["name"]=sprintf("<code>%s</code><small>%d%02d%02d<br>%s</small>",$a["seat"],U2G($a["user"]),$a["class"],$a["num"],$a["name"]);
			$seat["class"]=(in_array($a["seat"],$absent))?"absent":"attend";
			array_push($result,$seat);
		}
		echo json_encode($result);
		exit;
	}
	case "sysSettings": {
		$settings=[];
		foreach($_POST["data"] as $d) {
			$settings[$d["name"]]=$d["value"];
		}
		foreach(["G1","G2","G3"] as $G) {
			if(!isset($settings["cbs".$G])) {
				$settings["date_start_".$G]=0;
				$settings["date_booking_".$G]=0;
			}
			if(!isset($settings["cbe".$G])) {
				$settings["date_end_".$G]=0;
			}
			unset($settings["cbs".$G]);
			unset($settings["cbe".$G]);
		}
		$myDB->setPrepare("UPDATE settings SET settings.value=? WHERE settings.key=?");
		foreach(array_keys($settings) as $k) {
			$myDB->doExecute([$settings[$k],$k]);
		}
		exit;
	}
	default: exit;
}
?>
