<?php
session_start();
define("SESSION_PREFIX","kroom_");

function setSession($key,$value) {
	$_SESSION[SESSION_PREFIX.$key]=$value;
}
function unsetSession($key) {
	$_SESSION[SESSION_PREFIX.$key]=NULL;
	unset($_SESSION[SESSION_PREFIX.$key]);
}
function getSession($key) {
	if(!issetSession($key)) return NULL;
	return $_SESSION[SESSION_PREFIX.$key];
}
function issetSession($key) {
	return isset($_SESSION[SESSION_PREFIX.$key]);
}
?>