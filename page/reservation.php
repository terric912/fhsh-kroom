<?php
	include_once("../lib/utils.php");
	putHtmlHeader();
	putNavBar();
	
	$rooms=$myDB->doQuery("SELECT * FROM room");
	$title=array("A館","B館","C館","1F閱覽室");
?>
<div class="container">
	<div>
		<div class="input-group">
			<input id="searchText" type="search" class="form-control" placeholder="請輸入學號(6碼)或班級座號(5碼)">
			<span class="input-group-btn">
				<button type="button" onclick="doSearch();" class="btn btn-default"><span class="fa fa-search"></span></button>
				<button type="button" onclick="KB.showKB('#searchText');" class="btn btn-default kb" tabindex="-1"><i class="fa fa-keyboard-o"></i></button>
			</span>
		</div>
		<div id="searchResult"><br></div>
	</div>
	<div class="panel-group" id="rooms" role="tablist">
<?php
	for($i=0;$i<count($rooms);$i++) {
		$roomid=$rooms[$i]["room_id"];
		$room_avail=$myDB->doQuery("SELECT avail".date("N")." FROM room WHERE room_id=?",array($roomid),true)[0];
		if($room_avail==0) continue;
?>
		<div class="panel panel-default">
			<div class="panel-heading collapsed" role="tab">
				<a <?php printf("id=\"title%1\$s\" href=\"#room%1\$s\" aria-controls=\"room%1\$s\"",$roomid); ?> data-toggle="collapse" data-parent="#rooms" aria-expanded="false">
					<h2 class="panel-title"><?php echo $title[$i];?><span style="float:right;" class="badge">0</span></h2></a>
			</div>
			<div class="panel-collapse collapse" role="tabpanel" <?php printf("aria-labelledby=\"title%1\$s\" id=\"room%1\$s\"",$roomid);?>>
				<div class="panel-body table-responsive">
					<div class="text-center"><span class="isseat">無人使用</span>／<span class="isseat can">尚可預約</span>／<span class="isseat full">預約已滿</span>／<span class="isseat reserved">保留座位</span></div>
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
function doSearch() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"searchBooked",text:$("#searchText").val()},
		beforeSend: function() {
			$("#searchResult").html("<br>");
			$("#searchResult").removeClass("well well-sm");
			return ($("#searchText").val().length>0);
		},
		success: function(data) {
			$("#searchResult").html(data);
			$("#searchResult").addClass("well well-sm");
		}
	});
}
function setReserved() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"getReservedSeat"},
		success: function(data) {
			var seat=JSON.parse(data);
			for(i in seat) {
				$("#"+seat[i][0]).addClass("reserved");
				if(seat[i][1]>1) {
					$("#"+seat[i][0]).addClass("r"+seat[i][1]);
					$("#"+seat[i][0]).attr("data-toggle","tooltip");
					$("#"+seat[i][0]).tooltip({container:"body",placement:"auto top",title:seat[i][1]});
				}
			}
			$('[data-toggle="tooltip"]').tooltip();
		}
	});
}
function setBooked() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"getBookedSeat",date:"<?php echo date("Ymd");?>"},
		success: function(data) {
			var seat=JSON.parse(data);
			for(i in seat) {
				var x=seat[i];
				$("#"+x.id).attr("tabindex","-1");
				$("#"+x.id).addClass(x.class);
				$("#"+x.id).popover({
					toggle:"popover",
					container:"body",
					html:true,
					placement:"auto right",
					title:x.id+"<span class='close' onclick='clspop(this);'>&times;</span>",
					trigger:"hover click",
					content:"早上："+ x.am +"<br>下午："+ x.pm +"<br>晚上："+ x.nt
				});
			}
			var rid=["A","B","C","D"];
			for(i in rid) {
				r=rid[i];
				$("#title"+r+" span").text("尚餘"+$("td.isseat:not(.reserved,.full)[id^='"+r+"']").length+"位");
			}
			$('[data-toggle="popover"]').popover();
		}
	});
}
function clspop(x) {
	pid=$(x).parents("div").attr("id");
	$("#"+pid).popover("hide");
}
$(document).ready(function(){
	KB=$(document).keyboard();
	$(window).resize(function(){
		if($(window).width()<500) {
			KB.hideKB();
			$(".input-group-btn .kb").hide();
		} else {
			$(".input-group-btn .kb").show();
		}
	});
	setReserved();setBooked();
	$("#searchText").keydown(function(e){
		if(e.which == 13) doSearch();
	});
});
</script>
<style>
a.close {
	font-size:16px;
}
</style>
<?php	
	putHtmlFooter();
?>
