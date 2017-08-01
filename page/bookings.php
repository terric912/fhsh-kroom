<?php
	include_once("../lib/utils.php");
	if(!isLogined()) {
		header("Location: index.php");
		exit;
	}
	$disabled=getSession("login")["disabled"];
	$booking=getSession("login")["booking"];
	if(isAuthorized()) {
		$disabled=false;
		$booking=($booking<30)?30:$booking;
	} else if($booking<=7) {
		header("Location: booking.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();

	if(date("Hi")<"1730") {
		$minDateStr="today";
		$maxDateStr=sprintf("+%d days",$booking-1);
	} else {
		$minDateStr="tomorrow";
		$maxDateStr=sprintf("+%d days",$booking);
	}

	if($disabled) {
		printf("暫停訂位");
	} else {
?>
<div class="container">
	<div class="well row" style="max-width:720px;">
		<div class="form-inline col-sm-10">
			座位<input id="qseat" type="text" class="form-control" size="2">
			從<input id="qdate1" type="date" class="form-control" <?php printf("value=\"%s\" min=\"%s\" max=\"%s\"",
	date("Y-m-d",strtotime($minDateStr)),date("Y-m-d",strtotime($minDateStr)),date("Y-m-d",strtotime($maxDateStr))); ?>>
			到<input id="qdate2" type="date" class="form-control" <?php printf("value=\"%s\" min=\"%s\" max=\"%s\"",
	date("Y-m-d",strtotime($minDateStr)),date("Y-m-d",strtotime($minDateStr)),date("Y-m-d",strtotime($maxDateStr))); ?>>
		</div>
		<div class="col-sm-1"><button class='btn btn-lg btn-info' onclick='doQuery();'>查詢</button></div>
	</div>
	說明：查詢座位在日期區間內尚可訂位的日期(不含週末)。
	<div class="table-responsive text-center" style="max-width:720px;">
		<table id="qtable" class="table table-bordered table-striped table-condensed"></table>
		<button id="bookings" class="btn btn-success" style="display:none;">我要訂位</button>
	</div>
</div>
<script>
function selectAll(t) {
	$("input[type=checkbox]").prop("checked",$(t).prop("checked"));
}
function doQuery() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"getSeatFree",data:[$("#qseat").val(),$("#qdate1").val(),$("#qdate2").val()]},
		beforeSend: function() {
			$("#qtable").empty();
			$("#bookings").hide();
		},
		success: function(data) {
			var data=JSON.parse(data);
			$("#qseat").val(data.s);
			if(data.d.length==0) {
				alert("查詢的座位沒有可預訂的時間，請重新查詢。");
				return;
			}
			$("#qtable").append($("<tbody>").append($("<tr>").append(
				$("<td>").attr("width","60").append("<input type='checkbox' onchange='selectAll(this);'>"),
				$("<td>").append("日期"),$("<td>").append("時段"),$("<td>").append("座位")
			)));
			for(i=0;i<data.d.length;i++) {
				$("#qtable tbody").append($("<tr>").append(
					$("<td>").append("<input id='d"+data.d[i]+"' type='checkbox' value='"+data.d[i]+"' tabindex=-1>"),
					$("<td>").append(data.d[i]), $("<td>").append("晚上"), $("<td>").append(data.s)
				));
			}
			$("#bookings").attr("onclick","doBookings('"+data.s+"');").show();
		}
	});
}
function doBookings(s) {
	var data=[s,$("input[id^=d]:checked").map(function(){return this.value;}).get().join(',')];
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"doBookings",data:data},
		success: function(data) {
			location="profile.php?resevation";
		}
	});
}
</script>
<?php	
	putHtmlFooter();
?>
