<?php
	include_once("../lib/utils.php");
	putHtmlHeader();
	putNavBar();
?>
<div class="container">
<h4>最新公告</h4>
<?php
	$data=$myDB->doQuery("SELECT * FROM announce ORDER BY topmost DESC,create_time DESC");
	printf("\t<table class=\"table table-bordered table-hover\" style=\"max-width:750px;\">\n");
	foreach($data as $d) {
		$id=$d["id"];
		$title=$d["title"];
		$newpost=((strtotime("now")-strtotime($d["create_time"]))<(3*86400))?"<img src='../img/new.gif'>":"";
		$date=date("Y-m-d",strtotime($d["create_time"]));
		$click=sprintf("<code id='click%s' style='float:right'></code>",$id);
		$body=str_replace("\n","<br>",$d["content"]);
		$top=($d["topmost"])?"<span class=\"fa fa-thumb-tack\" style=\"color:red;\"></span> ":"";
		$attachment=($d["attachment"])?sprintf("<a target=\"_blank\" href='%s/%s'><span class='fa fa-paperclip'></span></a>",UPLOAD_DIR,$d["attachment"]):"　";
		
		printf("\t\t<tr id='tr%s'><td width='92px' style='min-width:92px;'>%s",$id,$date);
		printf("</td><td style=\"cursor:pointer;\" data-toggle=\"collapse\" href=\"#ann%s\" onclick=\"doClick(%s);\">%s%s%s",
			$id,$id,$top,$title,$newpost);
		printf("</td><td width='30px'>%s</td></tr>\n",$attachment);

		printf("\t\t<tr id=\"ann%s\" class=\"collapse\"><td colspan=3>%s",$id,$body);
		printf("<br>%s</td></tr>\n",$click);
	}
	printf("\t</table>\n");
?>
</div>
<script>
function doClick(id) {
	$("tr").removeClass("bg-success bg-warning");
	if(!$("#ann"+id).hasClass("in")) {
		$(".collapse").collapse("hide");
		$("#tr"+id).addClass("bg-warning");
		$("#ann"+id).addClass("bg-success");
		$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
			data:{cmd:"clickAnn",id:id},
			success: function(data) {
				$("#click"+id).text("點閱人數："+data);
			}
		});
	}
}
</script>
<?php	
	putHtmlFooter();
?>