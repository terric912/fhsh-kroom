<?php
class MyDB extends PDO {
	private $_db = null;
	private $_link = null;
	
	public function __construct() {
		$dbname="kroom2";
		$dbuser="kroomadmin";
		$dbpswd="nimdamoork";
		$_DSN=sprintf("mysql:host=localhost;dbname=%s;charset=UTF8",$dbname);
		$this->_db=new PDO($_DSN,$dbuser,$dbpswd);
	}
	public function dbClose() {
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
	public function beginTransaction() {
		return $this->_db->beginTransaction();
	}
	public function commit() {
		return $this->_db->commit();
	}
	public function rollback() {
		return $this->_db->rollback();
	}
	public function lastInsId() {
		return $this->_db->lastInsertId();
	}
}

global $myDB;
$myDB = new MyDB();
?>
