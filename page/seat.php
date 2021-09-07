<?php
	require_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();

	$rooms=$myDB->doQuery("SELECT * FROM room");
	$title=array("A館","B館","C館","1F閱覽室");
?>
<div class="container">
<h4>座位表查詢</h4>
	<div class="well form-inline text-center">
		<form method="post" target="_blank" action="ajaxAdmin.php">
		<input type="hidden" name="cmd" value="exportSeat">
		<input type="date" name="date" class="form-control" placeholder="輸入日期">　
		<div class="btn-group" data-toggle="buttons">
			<label class="btn btn-default"><input type="radio" name="time" value="<?php echo TIME_AM;?>">早上</label>
			<label class="btn btn-default"><input type="radio" name="time" value="<?php echo TIME_PM;?>">下午</label>
			<label class="btn btn-default active"><input type="radio" name="time" value="<?php echo TIME_NT;?>" checked>晚上</label>
		</div>　
		<div class="btn btn-success" onclick="getSeat();">查　詢</div>
		<div class="btn btn-default" onclick="exportSeat();">匯　出</div>
		</form>
	</div>
	<div class="panel-group" id="rooms" role="tablist">
<?php
	for($i=0;$i<count($rooms);$i++) {
		$roomid=$rooms[$i]["room_id"];
?>
		<div class="panel panel-default">
			<div class="panel-heading collapsed" role="tab">
				<a <?php printf("id=\"title%1\$s\" href=\"#room%1\$s\" aria-controls=\"room%1\$s\"",$roomid); ?> data-toggle="collapse" data-parent="#rooms" aria-expanded="false">
					<h2 class="panel-title"><?php echo $title[$i];?><span style="float:right;" class="badge"></span></h2></a>
			</div>
			<div class="panel-collapse collapse" role="tabpanel" <?php printf("aria-labelledby=\"title%1\$s\" id=\"room%1\$s\"",$roomid);?>>
				<div class="panel-body table-responsive">
					<div class="text-center"><span class="isseat attend">出席</span>／<span class="isseat absent">缺席</span>／<span class="isseat reserved">保留座位</span></div>
					<?php showRoom($roomid); ?>
				</div>
			</div>
		</div>
<?php
	} //for rooms
?>
	</div>
</div>
<script>
function exportSeat() {
	if($("input[name='date']").val().length > 0) {
		$("form").submit();
	} else {
		alert("請先輸入日期");
	}
}
function getSeat() {
	var data={
		date:$("input[name='date']").val(),
		time:$("input[name='time']:checked").val(),
	};
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getSeat",data:data},
		beforeSend: function() {
			return ($("input[name='date']").val().length > 0);
		},
		success: function(data) {
			$("td.isseat").each(function(){
				$(this).html($(this).attr("id"));
				$(this).attr("class","isseat");
			});
			data=JSON.parse(data);
			for(i in data) {
				x=data[i];
				$("#"+x.id).addClass(x.class);
				$("#"+x.id).html(x.name);
			}
			var rid=["A","B","C","D"];
			for(i in rid) {
				r=rid[i];
				$("#title"+r+" span").text("缺席"+$("td.isseat.absent[id^='"+r+"']").length+"位");
			}
		}
	});
}
</script>
<style>
.isseat {
	min-width:80px;
	height:40px;
	background-color: transparent;
}
.reserved { background-color: wheat; }
.isseat.attend	{ background-color: lightgreen; }
.isseat.absent	{ background-color: lightpink; }
</style>
<?php	
	putHtmlFooter();
?>
