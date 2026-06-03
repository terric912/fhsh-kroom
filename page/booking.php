<?php
	include_once("../lib/utils.php");
	if(!isLogined()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();
	
	$rooms=$myDB->doQuery("SELECT * FROM room");
	$title=array("A館","B館","C館","1F閱覽室");

	$disabled=getSession("login")["disabled"];
	$booking=getSession("login")["booking"];
	$minDate=getSession("login")["minDate"];
	$maxDate=getSession("login")["maxDate"];
?>
<div class="container">
	<div class="well well-sm row">
		<div class="col-xs-5">
			請選擇日期：
<?php
	printf("%s<input type='date' id='selectDate' value='%s' min='%s' max='%s' onchange='setWeek(this.value);'>",indent(3),$minDate,$minDate,$maxDate);

	if($booking>7) {
		printf("<br>%s<a class='btn btn-xs btn-info' style='margin-top:10px;' href='bookings.php'>長期訂位</a>",indent(3));
	}
?>
		</div>
		<div class="col-xs-4">早上：<span id="book1" seat=''>--</span><br>下午：<span id="book2" seat=''>--</span><br>晚上：<span id="book3" seat=''>--</span></div>
		<div class="col-xs-3">
<?php
	if($disabled) {
		printf("%s<button class='btn btn-danger disabled' style='float:right;white-space:normal;width:60px;'>暫停訂位</button>\n",indent(3));
	} else {
		printf("%s<button class='btn btn-success' style='float:right;white-space:normal;width:60px;' onclick='doBooking();'>我要訂位</button>\n",indent(3));
	}
?>
		</div>
	</div>
	<div class="panel-group" id="rooms" role="tablist">
<?php
	for($i=0;$i<count($rooms);$i++) {
		$roomid=$rooms[$i]["room_id"];
?>
		<div class="panel panel-default hide" id="Room<?php echo $roomid;?>">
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
	<div class="well well-sm">
		<p>說明：點擊座位會跳出相關資訊，點擊右上角&times;即可關閉。
		<ol><li>先選擇無人使用或尚可預約的座位，點<kbd>預約</kbd>按鈕，上方資訊區會顯示您選的座位。</li>
		<li>您可按顯示座位旁邊的刪除鈕後，再重新選擇座位。</li>
		<li>若確定要訂位，請按<KBD>我要訂位</KBD>綠色按鈕即完成訂位。</li>
		<li>若先前已訂過位了，請先到訂位紀錄頁面取消。</li></ol>
	</div>	
</div>
<script>
var room;
function isAvail(r,bkid) {
	var bktime=[0,4,2,1];
	return ((room[r] & bktime[bkid]) > 0);
}
function setWeek(date) {
	if(($("#selectDate").val() < $("#selectDate").attr("min")) || ($("#selectDate").val() > $("#selectDate").attr("max"))) {
		alert("請設定在 "+$("#selectDate").attr("min")+" 至 "+$("#selectDate").attr("max")+" 之間。\n或改用其它瀏覽器，如 Chrome。");
		return false;
	}
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,async:false,
		data:{cmd:"getRoomAvail",date:date},
		beforeSend: function() {
			$('[data-toggle="tooltip"]').tooltip("destroy");
			$('[data-toggle="popover"]').popover("destroy");
			$("td.isseat").each(function(){
				var td=$("<td>").attr({id:$(this).attr("id"),class:"isseat"}).text($(this).attr("id"));
				$(this).replaceWith(td);
			});
		},
		success: function(data) {
			room=JSON.parse(data);
			setReserved();
			setBooked(date);
			var rid=["A","B","C","D"];
			var avail=[];
			for(i in rid) {
				avail[i]=$("td.isseat:not(.reserved,.full,.can)[id^='"+rid[i]+"']").length;
			}
			var open=[true, true, true, true];
			//var open=[true, true, (avail[0]+avail[1])<20, avail[2]<20];
			for(i in rid) {
				r=rid[i];
				if(room[r]>0 && open[i]) {
					$("#Room"+r).removeClass("hide");
				} else {
					$("#Room"+r).addClass("hide");
				}
				$("#title"+r+" span").text("尚餘"+avail[i]+"位");
			}
		}
	});
}
function setReserved() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,async:false,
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
function setBooked(date) {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,async:false,
		data:{cmd:"getBookedSeat",date:date},
		success: function(data) {
			var seat=JSON.parse(data);
			$("td.isseat:not(.reserved)").each(function() {
				$(this).attr({"data-toggle":"popover", "data-container":"body",
					"data-placement":"auto right", "data-trigger":"focus click", "data-html":"true",
					"data-title": $(this).attr("id") + "<span class='close' onclick='clspop(this);'>&times;</span>",
					"data-content":toPopoverContent($(this).attr("id"),"--","--","--")});
			});
			for(i=0;i<seat.count;i++) {
				var x=seat[i];
				$("#"+x.id).removeClass("reserved");
				$("#"+x.id).addClass(x.class);
				$("#"+x.id).attr({"data-toggle":"popover", "data-container":"body",
					"data-placement":"auto right", "data-trigger":"focus click", "data-html":"true",
					"data-title": x.id + "<span class='close' onclick='clspop(this);'>&times;</span>",
					"data-content":toPopoverContent(x.id,x.am,x.pm,x.nt)});
			}
			for(i=0;i<3;i++) {
				if(seat.self[i] != "--") {
					$("#book"+(i+1)).html("<kbd>"+seat.self[i]+"</kbd>");
				} else {
					$("#book"+(i+1)).html("--");
				}
			}
			$('[data-toggle="popover"]').popover();
		}
	});
}
function unbook(t) {
	$("#book"+t).attr("seat","");
	$("#book"+t).html("--");
}
function book(t,id) {
	if(!isAvail(id.charAt(0),t)) {
		$("#book"+t).html("<kbd>未開放</kbd>");
	} else if($("#book"+t).html()=="--") {
		$("#book"+t).attr("seat",id);
		$("#book"+t).html("<kbd>"+id+"</kbd><span class='fa fa-trash' onclick='unbook("+t+");'></span>");
	}
}
function doBooking() {
	var data=[],ret=false;
	$('[data-toggle="popover"]').popover("hide");
	for(i=1;i<=3;i++) {
		var seat=$("#book"+i).attr("seat");
		data.push(seat);
		ret = ret || (seat.length > 0);
	}
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"doBooking",seat:data,date:$("#selectDate").val()},
		beforeSend: function() {
			if(($("#selectDate").val() < $("#selectDate").attr("min")) || ($("#selectDate").val() > $("#selectDate").attr("max"))) {
				alert("日期請設定在 "+$("#selectDate").attr("min")+" 至 "+$("#selectDate").attr("max")+" 之間。");
				return false;
			}
			return confirm("你確定知道不可以帶食物和飲料進Ｋ館嗎？") && ret;
		},
		success: function(data) {
			if(data) {
				alert(data);
			} else {
				location="profile.php?resevation";
			}
		}
	});
}
function toPopoverContent(id,am,pm,nt) {
	if(!isAvail(id.charAt(0),1)) {
		am="<code>未開放</code>";
	} else if(am=="--") {
		am="<button class='btn btn-primary btn-xs' onclick=\"book(1,'"+id+"');\">預約</button>";
	}
	if(!isAvail(id.charAt(0),2)) {
		pm="<code>未開放</code>";
	} else if(pm=="--") {
		pm="<button class='btn btn-primary btn-xs' onclick=\"book(2,'"+id+"');\">預約</button>";
	}
	if(!isAvail(id.charAt(0),3)) {
		nt="<code>未開放</code>";
	} else if(nt=="--") {
		nt="<button class='btn btn-primary btn-xs' onclick=\"book(3,'"+id+"');\">預約</button>";
	}
	return "早上："+ am +"<br>下午："+ pm +"<br>晚上："+ nt;
}
function clspop(x) {
	pid=$(x).parents("div").attr("id");
	$("#"+pid).popover("hide");
}
$(document).ready(function(){
	setWeek(<?php 
		//echo date("'Y-m-d'",strtotime((date("Hi")<"1830")?"today":"tomorrow"));
		echo date("'Y-m-d'"); //因應防疫實名制，不限制訂位時間
	?>);
});
</script>
<?php	
	putHtmlFooter();
?>
