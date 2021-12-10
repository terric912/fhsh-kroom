<?php
define("UPLOAD_DIR","../upload/");
/**
 * 權限：0:學生/2:教職員/4:管理員/6:最高權限
 **/
define("AUTH_DISABLE",1);//停用
define("AUTH_STAFF",2);//教職員
define("AUTH_MANAGE",4);//管理權限
define("AUTH_ADMIN", AUTH_MANAGE | AUTH_STAFF);//最高權限

function getAuthStr($auth) {
	//if($auth & AUTH_DISABLE) return "停用";
	if(($auth & AUTH_ADMIN) == AUTH_ADMIN) return "最高權限";
	if(($auth & AUTH_STAFF) == AUTH_STAFF) return "教職員";
	if(($auth & AUTH_MANAGE) == AUTH_MANAGE) return "管理員";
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
