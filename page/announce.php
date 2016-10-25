<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();
	if(@$_POST["title"]) {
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
			<a href="#addAnnounce" aria-controls="addAnnounce" data-toggle="collapse" data-parent="#announceList" aria-expanded="true"><h4 class="panel-title">新增公告</h4></a>
		</div>
		<div id="addAnnounce" class="panel-collapse collapse in" role="tabpanel">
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
			<a href="#listAnn" aria-controls="listAnn" data-toggle="collapse" data-parent="#announceList" aria-expanded="false"><h4 class="panel-title">公告管理</h4></a>
		</div>
		<div id="listAnn" class="panel-collapse collapse" role="tabpanel">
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
		$attachment=($d["attachment"])?sprintf("<a target=\"_blank\" href='%s/%s'><span class='fa fa-paperclip'></span></a>",UPLOAD_DIR,$d["attachment"]):"　";
		$del=sprintf("<span class='fa fa-trash' onclick='delAnn(%s);'></span>",$id);

		printf("%s<tr id=\"ann_title%s\">",indent(5),$id);
		printf("<td width='91px'>%s",$date);
		printf("</td><td style=\"cursor:pointer;\" href=\"#ann_%s\" data-toggle=\"collapse\">%s%s",$id,$top,$title);
		printf("</td><td width='30px'>%s</td></tr>\n",$del);

		printf("%s<tr id=\"ann_%s\" class=\"collapse\">",indent(5),$id);
		printf("<td colspan=2>%s",$body);
		printf("</td><td>%s</td></tr>\n",$attachment);
	}
	printf("%s</table>\n",indent(4));
?>
			</div>
		</div>
	</div>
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
</script>
<?php	
	putHtmlFooter();
?>