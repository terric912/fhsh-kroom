<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();
	if(@$_POST["annId"]) {
		$sql="UPDATE announce SET title=?,content=?,topmost=?";
		$opt=array(htmlentities($_POST["title"]),htmlentities($_POST["content"]),(@$_POST["top"]=="on")?1:0);
		if($_FILES["attachment"]["error"]==UPLOAD_ERR_OK) {
			if(@$_POST["origAttach"]) {
				unlink(UPLOAD_DIR.$_POST["origAttach"]);
			}
			$filename=date("YmdHis").".".pathinfo($_FILES["attachment"]["name"],PATHINFO_EXTENSION);
			move_uploaded_file($_FILES["attachment"]["tmp_name"],UPLOAD_DIR.$filename);

			$sql.=",attachment=?";
			array_push($opt,$filename);
		}
		$sql.=" WHERE id=?";
		array_push($opt,$_POST["annId"]);
		$myDB->doQuery($sql,$opt);
	} else if(@$_POST["title"]) {
		$uid=getSession("login")["id"];
		$sql="INSERT INTO announce (title,content,topmost,author,attachment) VALUES (?,?,?,?,?)";
		$filename=null;
		if($_FILES["attachment"]["error"]==UPLOAD_ERR_OK) {
			$filename=date("YmdHis").".".pathinfo($_FILES["attachment"]["name"],PATHINFO_EXTENSION);
			move_uploaded_file($_FILES["attachment"]["tmp_name"],UPLOAD_DIR.$filename);
		}
		$myDB->doQuery($sql,array(htmlentities($_POST["title"]),htmlentities($_POST["content"]),(@$_POST["top"]=="on")?1:0,$uid,$filename));
	}
?>
<div class="container">
<div class="panel-group" id="announceList" role="tablist">
	<div class="panel panel-default">
		<div class="panel-heading collapsed" role="tab">
			<a href="#addAnnounce" aria-controls="addAnnounce" data-toggle="collapse" data-parent="#announceList" aria-expanded="false"><h4 class="panel-title">新增公告</h4></a>
		</div>
		<div id="addAnnounce" class="panel-collapse collapse" role="tabpanel">
			<div class="panel-body">
			<form role="form" class="form-horizontal" method="post" action="announce.php" enctype="multipart/form-data">
				<div class="form-group">
					<label class="col-sm-2 control-label" for="title">標題：</label>
					<div class="col-sm-6">
						<input type="text" id="title" name="title" class="form-control" required>
						<label><input type="checkbox" name="top">是否置頂</label>
					</div>
				</div>
				<div class="form-group">
					<label class="col-sm-2 control-label">內容：</label>
					<div class="col-sm-6">
						<textarea name="content" class="form-control" rows="6"></textarea>
					</div>
				</div>
				<div class="form-group">
					<label class="col-sm-2 control-label">附件：</label>
					<div class="col-sm-6"><input type="file" name="attachment"></div>
				</div>
				<div class="form-group">
					<label class="col-sm-2"></label>
					<div class="col-sm-6"><input type="submit" class="form-control btn btn-primary" value="新增公告"></div>
				</div>
			</form>
			</div>
		</div>
	</div>
	<div class="panel panel-default">
		<div class="panel-heading collapsed" role="tab">
			<a href="#listAnn" aria-controls="listAnn" data-toggle="collapse" data-parent="#announceList" aria-expanded="true"><h4 class="panel-title">公告管理</h4></a>
		</div>
		<div id="listAnn" class="panel-collapse collapse in" role="tabpanel">
			<div class="panel-body">
<?php
	$data=$myDB->doQuery("SELECT * FROM announce ORDER BY topmost DESC,create_time DESC");
	printf("%s<table class=\"table table-bordered table-striped\">\n",indent(4));
	foreach($data as $d) {
		$id=$d["id"];
		$title=$d["title"];
		$date=date("Y-m-d",strtotime($d["create_time"]));
		$body=str_replace("\n","<br>",$d["content"]);
		$top=($d["topmost"])?"<span class=\"fa fa-thumb-tack\" style=\"color:red;\"></span> ":"";
		$edit=sprintf("<span class='fa fa-pencil-square-o' onclick='edit(%s);'></span>",$id);
		$attachment=($d["attachment"])?sprintf("<a target=\"_blank\" href='%s%s'><span class='fa fa-paperclip'></span></a>",UPLOAD_DIR,$d["attachment"]):"　";
		$del=sprintf("<span class='fa fa-trash' onclick='delAnn(%s);'></span>",$id);

		printf("%s<tr id=\"ann_title%s\">",indent(5),$id);
		printf("<td width='91px'>%s",$date);
		printf("</td><td style=\"cursor:pointer;\" href=\"#ann_%s\" data-toggle=\"collapse\">%s%s",$id,$top,$title);
		printf("</td><td width='30px'>%s</td><td width='30px'>%s</td></tr>\n",$edit,$del);

		printf("%s<tr id=\"ann_%s\" class=\"collapse\">",indent(5),$id);
		printf("<td colspan=3>%s",$body);
		printf("</td><td>%s</td></tr>\n",$attachment);
	}
	printf("%s</table>\n",indent(4));
?>
			</div>
		</div>
	</div>
</div>
	<div class="modal fade" id="editAnnModal">
		<div class="modal-dialog"><div class="modal-content">
		<div class="modal-header">
			<button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button>
			<h4>修改公告</h4>
		</div>
		<div class="modal-body">
			<form id="frmEdit" class="form-horizontal" method="post" action="announce.php" enctype="multipart/form-data">
				<input type="hidden" name="annId">
				<input type="hidden" name="origAttach">
				<div class="form-group">
					<label class="col-sm-2 control-label" for="title">標題：</label>
					<div class="col-sm-6">
						<input type="text" id="editTitle" name="title" class="form-control" required>
						<label><input type="checkbox" id="editTop" name="top">是否置頂</label>
					</div>
				</div>
				<div class="form-group">
					<label class="col-sm-2 control-label">內容：</label>
					<div class="col-sm-6">
						<textarea id="editTA" name="content" class="form-control" rows="6"></textarea>
					</div>
				</div>
				<div class="form-group">
					<label class="col-sm-2 control-label">附件：</label>
					<div class="col-sm-6"><a id="origAtch" target="_blank"></a><input type="file" name="attachment"></div>
				</div>
			</form>
		</div>
		<div class="modal-footer">
			<button id="btnEdit" type="button" class="btn btn-primary btn-block" onclick="saveAnn();">修改完成</button>
		</div>
		</div></div>
	</div>
</div>
<script>
function delAnn(id) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"delAnn",id:id},
		beforeSend: function() {
			return confirm("確定要刪除嗎？");
		},
		success: function(data) {
			$("#ann_"+id).remove();
			$("#ann_title"+id).remove();
		}
	});
}
function edit(id) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getAnn",id:id},
		success: function(data) {
			data=JSON.parse(data);
			$("input[name=annId]").val(data.id);
			$("#editTitle").val(data.title);
			$("#editTA").text(data.content);
			if(data.topmost=="1") $("#editTop").prop("checked",true);
			else $("#editTop").prop("checked",false);
			if(data.attachment) {
				$("input[name=origAttach]").val(data.attachment);
				$("#origAtch").text("原始附件");
				$("#origAtch").attr("href","<?php echo UPLOAD_DIR;?>"+data.attachment);
			} else {
				$("input[name=origAttach]").val("");
				$("#origAtch").text("");
				$("#origAtch").attr("href","");
			}
		}
	});
	$("#editAnnModal").modal("show");
}
function saveAnn() {
	$("#frmEdit").submit();
}
</script>
<?php	
	putHtmlFooter();
?>
