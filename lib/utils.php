<?php
require_once("util_session.php");
require_once("util_DEF.php");
require_once("util_db.php");
include_once("util_html.php");
require_once("Classes/PHPExcel.php");
date_default_timezone_set('Asia/Taipei');

function isAuthorized() {
	$login=getSession("login");
	if(!isset($login)) return false;
	return ($login["auth"] & AUTH_MANAGE)==AUTH_MANAGE;
}
function isAdmin() {
	$login=getSession("login");
	if(!isset($login)) return false;
	return ($login["auth"] & AUTH_ADMIN)==AUTH_ADMIN;
}
function isDisabled() {
	$disabled=false;
	$login=getSession("login");
	if(isset($login)) {
		global $myDB;
		if($login["auth"] & AUTH_DISABLE) {
			$disabled=true;
		} else if($myDB->getCount("SELECT id FROM recentViolation WHERE user=?",[$login["id"]])) {
			$disabled=true;
		}
	}
	return $disabled;

}
function isLogined() {
	return (issetSession("login"));
}
function encryptPW($pw,$id) {
	return crypt($pw,"$$".$id."&^%*@**");
}
function indent($level) {
	return str_repeat("\t",$level);	
}
function ClsNo2Uid($clsno) {
	if(strlen($clsno)!=5) return $clsno;
	if(intval($clsno)!=$clsno) return $clsno;
	global $myDB;
	$uid_like=G2U(substr($clsno,0,1));
	$num=$clsno%100;
	$class=($clsno%10000-$num)/100;
	$uid=$myDB->doQuery("SELECT user_id FROM account WHERE class=? AND num=? AND user_id LIKE ?",[$class,$num,$uid_like."%"],true)[0];
	if(strlen($uid)!=6) return $clsno;
	return $uid;
}
function getExcel($filename) {
	$data=array();
	foreach(PHPExcel_IOFactory::load($filename)->getAllSheets() as $sheet) {
			$data[$sheet->getTitle()]=$sheet->toArray(null,false,false,false);
	}
	return $data;
}
function showRoom($roomid) {
		printf("<table id='%s' class='text-center' width='100%%'>","RS".$roomid);
		$fp=fopen("../data/".$roomid.".txt","r");
		while($data=fgetcsv($fp)) {
			printf("<tr><td>&nbsp;</td>");
			foreach($data as $d) {
				$d=trim($d);
				if(is_numeric($d)) {
					$sid=$roomid.$d;
					printf("<td id='%s' class='isseat'>%s</td>",$sid,$sid);
				} else {
					switch($d) {
						case "D": $str="門"; break;
						case "T": $str="柱"; break;
						case "W": $str="廁"; break;
						case "C": $str="所"; break;
						default:  $str="&nbsp;"; break;
					}
					printf("<td class='noseat'>%s</td>",$str);
				}
			}
			printf("<td>&nbsp;</td></tr>");
		}
		fclose($fp);
		printf("</table>\n");
}
function doPenalty($uid) {
	global $myDB;
	$user=$myDB->doQuery("SELECT penalty,authority FROM account WHERE user_id=?",array($uid),true);
	$penalty=$user["penalty"]+1;
	$auth=$user["authority"] | AUTH_DISABLE;
	/**
	 * date(w):	0	1	2	3	4	5	6
	 * G3		1	2	3	4	5	601	01
	 * G1、G2	123	234	345	456	560	601	012
	 */
	$daystr="+2 days";
	if(U2G($uid)==3) {
		switch(date("w")) {
			case 5: $daystr="+2 days"; break;
			case 6: $daystr="+1 day"; break;
			default: $daystr="now"; break;//0~4
		}
	}
	$myDB->doQuery("UPDATE account SET penalty=?,authority=?,disabled_until=? WHERE user_id=?",
		[$penalty,$auth,date("Ymd",strtotime($daystr)),$uid]);
	$myDB->doQuery("DELETE FROM reservation WHERE user=? AND bookdate BETWEEN ? AND ? AND unbook_time is NULL",
		[$uid,date("Ymd"),date("Ymd",strtotime($daystr))]);
}
function getPages($nowpage,$maxpage) {
	$pages=($maxpage<6)?range(1,$maxpage):
		range(($nowpage<4)?1:$nowpage-2,($nowpage>$maxpage-2)?$maxpage:$nowpage+2);
	if($pages[0]>1) {
		if($pages[0]>2) array_unshift($pages,0);
		array_unshift($pages,1);
	}
	if($pages[count($pages)-1]<$maxpage) {
		if($pages[count($pages)-1]<$maxpage-1) array_push($pages,0);
		array_push($pages,$maxpage);
	}
	return $pages;
}
?>
