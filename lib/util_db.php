<?php
if(!file_exists("../lib/db_settings.php")) {
	define("DBHOST","localhost");
	define("DBNAME","dbname");//to be changed.
	define("DBUSER","dbuser");//to be changed.
	define("DBPSWD","dbpass");//to be changed.
} else require_once("../lib/db_settings.php");

class MyDB extends PDO {
	private $_db = null;
	private $_link = null;

	public function __construct() {
		$_DSN=sprintf("mysql:host=%s;dbname=%s;charset=UTF8",DBHOST,DBNAME);
		$this->_db=new PDO($_DSN,DBUSER,DBPSWD);
	}
	public function __destruct() {
		$this->dbClose();
    }
	public function dbClose() {
		unset($this->_db);
		unset($this->_link);
		$this->_db=null;
	}
	public function setPrepare($sql) {
		$this->_link = $this->_db->prepare($sql);
	}
	public function doExecute($opt=null) {
		if ($opt) $this->_link->execute($opt);
		else $this->_link->execute();
	}
	private function _query($sql=null,$opt=null) {
		if(!isset($sql)) return;
		$this->setPrepare($sql);
		$this->doExecute($opt);
	}
	public function getCount($sql=null,$opt=null) {
		$this->_query($sql,$opt);
		return $this->_link->rowCount();
	}
	public function doQuery($sql,$opt=null,$onlyone=false) {
		$this->_query($sql,$opt);
		if ($onlyone) return $this->_link->fetch(PDO::FETCH_BOTH);
		return $this->_link->fetchAll(PDO::FETCH_ASSOC);
	}
	public function beginTransaction():bool {
		return $this->_db->beginTransaction();
	}
	public function commit():bool {
		return $this->_db->commit();
	}
	public function rollback():bool {
		return $this->_db->rollback();
	}
	public function lastInsId() {
		return $this->_db->lastInsertId();
	}
}

global $myDB;
$myDB = new MyDB();
?>
