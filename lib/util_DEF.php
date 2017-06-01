<?php
define("GRADE_YEAR",105);
function U2G($uid) {
	return ((GRADE_YEAR % 10 + 10) - substr($uid,0,1)) % 10 + 1;
}
function G2U($grade) {
	return (GRADE_YEAR % 10 + 11 - $grade) % 10;
}
function isG3($uid) {
	return (is_numeric($uid) && U2G($uid)==3);
}
function isG2($uid) {
	return (is_numeric($uid) && U2G($uid)==2);
}
function isG1($uid) {
	return (is_numeric($uid) && U2G($uid)==1);
}

define("UPLOAD_DIR","../upload/");
/**
 * 權限：0:學生/2:教師/4:工讀生/6:管理員
 **/
define("AUTH_DISABLE",1);//停用
define("AUTH_STAFF",2);//職員
define("AUTH_MANAGE",4);//管理權限
define("AUTH_ADMIN", AUTH_MANAGE | AUTH_STAFF);//管理員

function getAuthStr($auth) {
	//if($auth & AUTH_DISABLE) return "停用";
	if(($auth & AUTH_ADMIN) == AUTH_ADMIN) return "管理員";
	if(($auth & AUTH_STAFF) == AUTH_STAFF) return "教師";
	if(($auth & AUTH_MANAGE) == AUTH_MANAGE) return "工讀生";
	return "學生";
}

/**
 * 時段：1:晚上/2:下午/4:上午/6:白天/7:全天/0:不開放
 **/
define("TIME_AM",4);//上午
define("TIME_PM",2);//下午
define("TIME_NT",1);//晚上
define("TIME_OFF",0);//不開放

?>
