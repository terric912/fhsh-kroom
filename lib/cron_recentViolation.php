<?php
	/* Only running under CLI mode, avoid running via HTTP */
	if(!isset($_SERVER['SHELL'])) { 
		header("Location: ../index.php");
		exit; 
	}
	/**
	 * Setting crontab to run this file at daily 12:00 noon
	 *  0 12 * * *	/usr/bin/php /root/www/html/kroom/lib/cron_recentViolation.php
	 */
	require_once("utils.php");

	$data=$myDB->doQuery("SELECT user,admin,seat,fault,date,timestamp FROM recentViolation WHERE date=? ORDER BY timestamp DESC",[date("Ymd",strtotime("yesterday"))]);
	$myDB->setPrepare("INSERT INTO violation (user,admin,seat,fault,date,timestamp) VALUES (?,?,?,?,?,?)");
	foreach($data as $d) {
		$myDB->doExecute(array_values($d));
	}
	foreach($data as $d) {
		doPenalty($d["user"]);
	}
	$myDB->doQuery("DELETE FROM recentViolation WHERE date=?",[date("Ymd",strtotime("yesterday"))]);

?>
