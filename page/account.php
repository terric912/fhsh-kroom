<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();
?>
<div class="container">
<div role="tabpanel">
	<ul class="nav nav-tabs" role="tablist" id="accountTab">
		<li role="presentation" class="active"><a href="#search" aria-controls="list" role="tab" data-toggle="tab"><span class="tabtext">搜尋 </span><i class="fa fa-search" aria-hidden="true"></i></a></li>
		<li role="presentation"><a href="#list" aria-controls="list" role="tab" data-toggle="tab"><span class="tabtext">列表 </span><i class="fa fa-list" aria-hidden="true"></i></a></li>
		<li role="presentation"><a href="#add" aria-controls="add" role="tab" data-toggle="tab"><span class="tabtext">新增 </span><i class="fa fa-user-plus" aria-hidden="true"></i></a></li>
	</ul><br>
	
	<div class="tab-content">
		<div role="tabpanel" class="tab-pane active" id="search">
			<form id="searchAccount" class="form-horizontal" role="form">
				<div class="form-group">
					<label class="col-sm-2 control-label">列出：</label>
					<div class="col-sm-6">
						<div class="btn-group" role="group">
							<button type="button" onclick="listAjax('listA,0');" class="btn btn-default">停用帳號</button>
							<button type="button" onclick="listAjax('listA,1');" class="btn btn-default">教職員</button>
							<button type="button" onclick="listAjax('listA,2');" class="btn btn-default">工讀生</button>
							<button type="button" onclick="listAjax('listA,3');" class="btn btn-default">管理員</button>
						</div>
					</div>
				</div>
				<div class="form-group">
					<label class="col-sm-2 control-label">尋找：</label>
					<div class="col-sm-5">
						<div class="input-group">
							<input id="searchText" type="search" class="form-control" placeholder="班級(3碼)、班級座號(5碼)、帳號、姓名">
							<span class="input-group-btn">
								<button type="button" onclick="doSearch();" class="btn btn-default"><span class="fa fa-search"></span></button>
							</span>
						</div>
					</div>
				</div>
			</form>
<?php
	$warningList="";
	$d1=$myDB->doQuery("SELECT def_pw,count(*) as N FROM account GROUP BY def_pw HAVING N>1");
	foreach($d1 as $p) {
		if(strlen($p["def_pw"])!=10) continue;
		$warningList.="身分證號碼相同：".$p["def_pw"]."<ul>";
		$data=$myDB->doQuery("SELECT user_id,class,num,name FROM account WHERE def_pw=?",[$p["def_pw"]]);
		foreach($data as $d) {
			$warningList.=sprintf("<li>%d%02d%02d %s %s</li>",U2G($d["user_id"]),$d["class"],$d["num"],$d["name"],$d["user_id"]);
		}
		$warningList.="</ul>";
	}
	$d1=$myDB->doQuery("SELECT LEFT(user_id,1) as G,class,num,count(*) as N FROM account GROUP BY G,class,num HAVING N>1");
	foreach($d1 as $u) {
		$warningList.="班級座號相同：<ul>";
		$data=$myDB->doQuery("SELECT user_id,name FROM account WHERE user_id LIKE '".$u["G"]."%' AND class=? AND num=?",[$u["class"],$u["num"]]);
		foreach($data as $d) {
			$warningList.=sprintf("<li>%d%02d%02d %s %s</li>",U2G($d["user_id"]),$u["class"],$u["num"],$d["name"],$d["user_id"]);
		}
		$warningList.="</ul>";
	}
	if(strlen($warningList)) printf("<div class='well'>%s</div>\n",$warningList);
?>
		</div>
		<div role="tabpanel" class="tab-pane table-responsive" id="list"></div>
		<div role="tabpanel" class="tab-pane" id="add">
			<button type="button" class="btn btn-default" data-toggle="modal" data-target="#addModal">註冊帳號</button>
			<button type="button" class="btn btn-default" data-toggle="modal" data-target="#addUsersModal">批次新增/修改</button>
			<div>
			<dl>
				<dt>註冊帳號</dt><dd>新增一個帳號。</dd>
				<dt>批次新增/修改</dt>
					<dd>上傳一個EXCEL檔案以新增/修改大量帳號。<br>
					若該學號不存在則新增，若該學號已存在則修改為上傳的資料。<br>
					欄位依序是　<b>年級、班級、座號、學號、性別、姓名、身份證</b>。
					</dd>
			</dl>
			</div>
			<div class="modal fade" id="addUsersModal">
				<div class="modal-dialog"><div class="modal-content">
				<div class="modal-header">
					<button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button>
					<h4>批次新增</h4>
				</div>
				<div class="modal-body">
					<form id="frmExcel">
						<input type="file" id="myExcel" accept="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel">
					</form>
					<div id="addResult" class="hidden">
						請稍候…<div class="progress"><div id="progbar" class="progress-bar progress-bar-info progress-bar-striped active" role="progressbar">0</div></div>
					</div>
				</div>
				<div class="modal-footer">
					<button id="btnExcel" type="button" class="btn btn-primary btn-block" onclick="addExcel();">批次新增</button>
				</div>
				</div></div>
			</div>
				
			<div class="modal fade" id="addModal">
				<div class="modal-dialog"><div class="modal-content">
				<div class="modal-header">
					<button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button>
					<h4>註冊帳號</h4>
				</div>
				<div class="modal-body">
					<form role="form" class="form-horizontal" method="post">
					<div id="divuid" class="form-group has-feedback">
						<label class="col-sm-3 control-label">帳號：</label>
						<div class="col-sm-6">
							<input type="text" id="uid" name="uid" class="form-control" required onblur="chkID(this.value);" maxlength="16" placeholder="除學號外，不可以數字開頭。">
							<span id="uidfeedback" class="fa form-control-feedback" aria-hidden="true"></span>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">班級座號：</label>
						<div class="col-sm-6">
							<input type="text" name="clsnum" class="form-control" placeholder="請輸入班級座號5碼。">
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">姓名：</label>
						<div class="col-sm-6"><input type="text" name="name" class="form-control" required></div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">性別：</label>
						<div class="col-sm-6">
							<div class="btn-group" data-toggle="buttons">
								<label class="btn btn-default active">
									<input type="radio" name="gender" value="男" autocomplete="off" checked>男</label>
								<label class="btn btn-default">
									<input type="radio" name="gender" value="女" autocomplete="off">女</label>
							</div>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">身份證字號：</label>
						<div class="col-sm-6"><input type="text" name="idNum" class="form-control" required></div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">權限：</label>
						<div class="col-sm-6">
							<div class="btn-group" data-toggle="buttons">
								<label class="btn btn-default active">
									<input type="radio" name="auth" value="0" autocomplete="off" checked>學生</label>
								<label class="btn btn-default">
									<input type="radio" name="auth" value="1" autocomplete="off">教職員</label>
								<label class="btn btn-default">
									<input type="radio" name="auth" value="2" autocomplete="off">工讀生</label>
								<label class="btn btn-default">
									<input type="radio" name="auth" value="3" autocomplete="off">管理員</label>
							</div><br>
							<input type="checkbox" name="disable">暫停登入
						</div>
					</div>
					<div class="form-group has-feedback">
						<label class="col-sm-3 control-label" for="addPw1">密碼：</label>
						<div class="col-sm-6">
							<input type="password" id="addPw1" name="pswd" class="form-control" required onblur="chkPW('add');">
							<span id="addfeedback1" class="fa form-control-feedback" aria-hidden="true"></span>
						</div>
					</div>
					<div class="form-group has-feedback">
						<label class="col-sm-3 control-label" for="addPw2">再輸入一次密碼：</label>
						<div class="col-sm-6">
							<input type="password" id="addPw2" class="form-control" required onblur="chkPW('add');">
							<span id="addfeedback2" class="fa form-control-feedback" aria-hidden="true"></span>
						</div>
					</div>
					<div class="form-group">
						<span class="col-sm-3"></span>
						<button type="submit" class="btn btn-primary col-sm-6" onclick="addUser();">確定註冊</button>
					</div>
				</form>
				</div>
				</div></div>
			</div>
		</div>

		<div class="modal fade" id="editModal">
			<div class="modal-dialog"><div class="modal-content">
			<div class="modal-header">
				<h4>編輯帳號<button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button></h4>
			</div>
			<div class="modal-body">
				<form role="form" id="editForm" class="form-horizontal" method="post">
					<div class="form-group">
						<label class="col-sm-3 control-label">帳號：</label>
						<div class="col-sm-6"><p id="userid" class="form-control-static"></p>
						<input type="hidden" id="editUid" name="uid"></div>
					</div>
					<div class="form-group form-inline">
						<label class="col-sm-3 control-label">班級座號：</label>
						<div class="col-sm-6"><select id="editCls" name="class" class="form-control">
							<?php foreach(range(1,19) as $i) echo "<option value=$i>$i</option>"; ?>
						</select>班<select id="editNum" name="num" class="form-control">
							<?php foreach(range(1,50) as $i) echo "<option value=$i>$i</option>"; ?>
						</select>號</div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">姓名：</label>
						<div class="col-sm-6"><input type="text" id="editName" name="name" class="form-control" required></div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">性別：</label>
						<div class="col-sm-6">
							<div class="btn-group" data-toggle="buttons">
								<label class="btn btn-default">
									<input type="radio" id="editSexM" name="gender" value="男" autocomplete="off">男</label>
								<label class="btn btn-default">
									<input type="radio" id="editSexF" name="gender" value="女" autocomplete="off">女</label>
							</div>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">身份證字號：</label>
						<div class="col-sm-6"><input type="text" id="editIDN" name="idNum" class="form-control" required></div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">權限：</label>
						<div class="col-sm-6">
							<div class="btn-group" data-toggle="buttons">
								<label class="btn btn-default">
									<input type="radio" id="editAuth0" name="auth" value="0" autocomplete="off">學生</label>
								<label class="btn btn-default">
									<input type="radio" id="editAuth1" name="auth" value="1" autocomplete="off">教職員</label>
								<label class="btn btn-default">
									<input type="radio" id="editAuth2" name="auth" value="2" autocomplete="off">工讀生</label>
								<label class="btn btn-default">
									<input type="radio" id="editAuth3" name="auth" value="3" autocomplete="off">管理員</label>
							</div><br>
							<input type="checkbox" id="editDis" name="disable" onchange="disChg();">暫停登入直到
							<input type="date" id="editDisDate" name="disDate" disabled>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">違規點數：</label>
						<div class="col-sm-6"><select id="editPoint" name="penalty" class="form-control">
							<?php foreach(range(0,9) as $i) echo "<option value=$i>$i</option>"; ?>
						</select></div>
					</div>
					<div class="form-group has-feedback">
						<label class="col-sm-3 control-label" for="editPw1">密碼：</label>
						<div class="col-sm-6">
							<input type="password" id="editPw1" name="pswd" class="form-control" onblur="chkPW('edit');">
							<span id="editfeedback1" class="fa form-control-feedback" aria-hidden="true"></span>
						</div>
					</div>
					<div class="form-group has-feedback">
						<label class="col-sm-3 control-label" for="editPw2">再輸入一次密碼：</label>
						<div class="col-sm-6">
							<input type="password" id="editPw2" class="form-control" onblur="chkPW('edit');">
							<span id="editfeedback2" class="fa form-control-feedback" aria-hidden="true"></span>
						</div>
					</div>
					<div class="form-group">
						<span class="col-sm-3"></span>
						<button type="submit" class="btn btn-primary col-sm-6" onclick="editUser();">確定修改</button>
					</div>
				</form>
			</div>
			</div></div>
		</div>
	</div>	
</div>
</div>
<script src="../js/account.js"></script>
<?php	
	putHtmlFooter();
?>
