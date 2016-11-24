<?php
	include_once("../lib/utils.php");
	if(!isAuthorized()) {
		header("Location: index.php");
		exit;
	}
	if(@$_POST["cmd"]=="punish") {
		$admin=getSession("login")["id"];
		$user=ClsNo2Uid($_POST["sid"]);
		$seat=(@$_POST["seat"])?$_POST["seat"]:null;
		$date=date("Ymd",strtotime($_POST["date"]));
		if($_POST["rules"] == 0) {
			$fault=$_POST["newrule"];
			$max=$myDB->doQuery("SELECT MAX(rank) FROM rules",null,true)[0];
			$myDB->doQuery("UPDATE rules SET rank=? WHERE id=0",array($max+1));
			$myDB->doQuery("INSERT INTO rules (rule,rank) VALUES (?,?)",array($fault,$max));
		} else {
			$fault=$myDB->doQuery("SELECT rule FROM rules WHERE id=?",array($_POST["rules"]),true)[0];
		}
		$myDB->doQuery("INSERT INTO violation (user,seat,fault,admin,date) VALUES (?,?,?,?,?)",
			array($user,$seat,$fault,$admin,$date));
		doPenalty($user);
		header("Location: admin.php?punish");
		exit;
	}
	putHtmlHeader();
	putNavBar();

	switch(@$_SERVER["QUERY_STRING"]) {
		case "list": {
			$rooms=$myDB->doQuery("SELECT * FROM room");
			$title=array("A館","B館","C館","1F閱覽室");
			$weekname=array("日","一","二","三","四","五","六","日");
			$tname=array("非開放時段","早上","下午","晚上第一節","晚上第二節");
			$tval=array(TIME_OFF,TIME_AM,TIME_PM,TIME_NT,TIME_NT);
			$now=date("His");
			$t_now=($now<"083000")?0:(($now < "120000")?1:(($now < "170000")?2:(($now < "195000")?3:(($now < "220000")?4:0))));
?>
<div class="container">
	<div class="row">
		<div class="col-xs-7 col-xs-offset-1">
			<p>現在時段是：<br><?php printf("%s (%s) %s",date("Y-m-d"),$weekname[date("N")],$tname[$t_now]);?></p>
		</div>
<?php if($t_now) { ?>
		<div class="col-xs-2"><a class="btn btn-success" onclick="rollcall();">完成點名</a></div>
<?php } ?>
	</div><br>
	<div class="panel-group" id="rooms" role="tablist">
<?php
	for($i=0;$i<count($rooms);$i++) {
		$roomid=$rooms[$i]["room_id"];
		$room_avail=$myDB->doQuery("SELECT avail".date("N")." FROM room WHERE room_id=?",array($roomid),true)[0];
		if(!($room_avail & $tval[$t_now])) continue;
?>
		<div class="panel panel-default">
			<div class="panel-heading collapsed" role="tab">
				<a <?php printf("href=\"#room%s\" aria-controls=\"room%s\"",$roomid,$roomid); ?> data-toggle="collapse" data-parent="#rooms" aria-expanded="false"><h2 class="panel-title"><?php echo $title[$i];?></h2></a>
			</div>
			<div class="panel-collapse collapse" role="tabpanel" <?php printf("id=\"room%s\"",$roomid);?>>
				<div class="panel-body hide" id="Hide<?php echo $roomid;?>">未開放。</div>
				<div class="panel-body table-responsive" id="Room<?php echo $roomid;?>">
					<div class="text-center"><span class="isseat">無人座位</span>／<span class="isseat attend">出席座位</span>／<span class="isseat absent">缺席座位</span>／<span class="isseat reserved">保留座位</span></div>
					<?php showRoom($roomid); ?>
				</div>
			</div>
		</div>
<?php
	} //for rooms
?>
	</div>
	<div class="well well-sm">
		<p>說明：12:00前為早上時段，17:00前為下午時段，19:50前為晚上第一節，19:50之後為晚上第二節，22:00至隔日8:30為非開放時段。<br>點擊座位，會自動切換出缺席，完成點名後會自動將缺席者登記「點名時不在座位上」的違規記錄。</p>
	</div>
</div>
<script>
function toggleAttend(id) {
	$("#"+id+":not(.reserved)").toggleClass("attend");
	$("#"+id).toggleClass("absent");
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
					$("#"+seat[i][0]).attr("onclick","toggleAttend('"+seat[i][0]+"');");
					$("#"+seat[i][0]).attr("data-toggle","tooltip");
					$("#"+seat[i][0]).tooltip({container:"body",placement:"auto top",title:seat[i][1]});
				}
			}
			$('[data-toggle="tooltip"]').tooltip();
		}
	});
}
function setBooked() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,async:false,
		data:{cmd:"getBookedNow",time:<?php echo $tval[$t_now];?>},
		success: function(data) {
			var seat=JSON.parse(data);
			$("td.isseat:not(.reserved)").each(function() {
				$(this).attr("class","isseat");
			});
			for(i=0;i<seat.count;i++) {
				var x=seat[i];
				$("#"+x.id).html(x.name);
				$("#"+x.id).addClass("attend");
				$("#"+x.id).attr("onclick","toggleAttend('"+x.id+"');");
			}
			for(i in seat.absent) {
				$("#"+seat.absent[i]).removeClass("attend");
				$("#"+seat.absent[i]).addClass("absent");
			}
		}
	});
}
function rollcall() {
	var data=[];
	$("td.absent").each(function(){
		data.push($(this).attr("id"));
	});
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"doRollcall",data:data,time:<?php echo $t_now;?>},
		success: function(data) {
			alert("登記完成");
			setBooked();
		}
	});
}
$(document).ready(function(){
	setReserved();
	setBooked();
});
</script>
<style>
.isseat {
	min-width:80px;
	height:40px;
	background-color: transparent;
}
.reserved	{ background-color: wheat; }
.isseat.attend	{ background-color: lightgreen; }
.isseat.absent	{ background-color: lightpink; }
</style>
<?php
			break;
		}
		case "punish": {
			$rules=$myDB->doQuery("SELECT id,rule FROM rules ORDER BY rank ASC");
?>
<div class="container">
<div class="panel-group" id="listPunish" role="tablist">
	<div class="panel panel-default">
		<div class="panel-heading collapsed" role="tab">
			<a href="#punish" aria-controls="punish" data-toggle="collapse" data-parent="#listPunish" aria-expanded="true"><h4 class="panel-title">違規登記</h4></a>
		</div>
		<div id="punish" class="panel-collapse collapse in" role="tabpanel">
			<div class="panel-body">
				<form role="form" class="form-horizontal" method="post" action="admin.php">
					<input type="hidden" name="cmd" value="punish">
					<div class="form-group">
						<label class="col-sm-2 control-label" for="sid">學號：</label>
						<div class="col-sm-6"><input type="text" id="sid" name="sid" class="form-control" placeholder="請輸入學號(6碼)或班級座號(5碼)" required></div>
					</div>
					<div class="form-group">
						<label class="col-sm-2 control-label" for="seat">座位：</label>
						<div class="col-sm-6"><input type="text" id="seat" name="seat" class="form-control" placeholder="可不填"></div>
					</div>
					<div class="form-group">
						<label class="col-sm-2 control-label" for="seat">違規日期：</label>
						<div class="col-sm-6"><input type="date" id="date" name="date" class="form-control" min="2016-01-01" max="2999-12-31" value="<?php echo date("Y-m-d");?>"></div>
					</div>
					<div class="form-group">
						<label class="col-sm-2 control-label" for="rules">違規事由：</label>
						<div class="col-sm-6"><select class="form-control" id="rules" name="rules" onchange="addRule();">
<?php
	foreach($rules as $r) {
		printf("%s<option value='%d'>%s</option>\n",indent(7),$r["id"],$r["rule"]);
	}
?>
							</select>
						</div>
					</div>
					<div id="newrule" class="form-group hide">
						<label class="col-sm-2 control-label"></label>
						<div class="col-sm-6"><input type="text" name="newrule" class="form-control" placeholder="新增違規事由"></div>
					</div>
					<div class="form-group">
						<label class="col-sm-2"></label>
						<div class="col-sm-6"><input type="submit" class="form-control btn btn-primary" value="登記"></div>
					</div>
				</form>
			</div>
		</div>
	</div>
	<div class="panel panel-default">
		<div class="panel-heading collapsed" role="tab">
			<a href="#todayViolation" aria-controls="todayViolation" data-toggle="collapse" data-parent="#listPunish" aria-expanded="false"><h4 class="panel-title">今日違規記錄</h4></a>
		</div>
		<div id="todayViolation" class="panel-collapse collapse" role="tabpanel">
			<div class="panel-body text-center">
<?php
	$data=$myDB->doQuery("SELECT id,user,fault,timestamp,class,num,name FROM violation,account WHERE user=user_id AND timestamp like ? ORDER BY timestamp DESC",[date("Y-m-d %")]);
	printf("%s<div class='text-right text-info small'>註：點擊標題可排序</div>\n",indent(4));
	printf("%s<table id='tableVio'>\n",indent(4));
	printf("%s<tr id='trHead'><th>%s</th></tr>\n",indent(4),join("</th><th>",["學號","班級座號","姓名","違規","登記時間","刪除"]));
	foreach($data as $d) {
		$id=$d["id"];
		$user=$d["user"];
		$fault=$d["fault"];
		$name=$d["name"];
		$time=$d["timestamp"];
		$clsno=sprintf("%d%02d%02d",U2G($user),$d["class"],$d["num"]);
		$del=sprintf("<span class='fa fa-trash' onclick='delPunish(%s);'></span>",$id);

		printf("%s<tr id=\"tr%s\"><td>%s",indent(4),$id,join("</td><td>",[$user,$clsno,$name,$fault,$time]));
		printf("</td><td width='40px'>%s</td></tr>\n",$del);
	}
	printf("%s</table>\n",indent(4));
?>
			</div>
		</div>
	</div>
</div>
</div>
<script>
function addRule() {
	if($("#rules").val()==0) {
		$("#newrule").removeClass("hide");
		$("input[name=newrule]").attr("required","");
	} else {
		$("#newrule").addClass("hide");
		$("input[name=newrule]").removeAttr("required");
	}
}
function delPunish(id) {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"delPunish",id:id},
		beforeSend: function() {
			return confirm("確定要刪除記錄嗎？");
		},
		success: function(data) {
			$("#tr"+id).remove();
		}
	});
}
function sortColumn() {
	idx=this.cellIndex;
	if(idx<0 || idx>4) return;
	table=$("#tableVio").get(0);
	data=[];
	for(i=1;i<table.rows.length;i++) {
		tr=table.rows[i];
		data.push([tr.id,tr.cells[idx].textContent]);
	}
	if($(this).hasClass("fa")) {
		$(this).toggleClass("fa-sort-desc fa-sort-asc");
	} else {
		$("th.fa").removeClass("fa fa-sort-asc fa-sort-desc");
		$(this).addClass("fa fa-sort-asc");
	}
	if($(this).hasClass("fa-sort-asc")) {
		data.sort(function(a,b){return a[1].toLowerCase().localeCompare(b[1].toLowerCase());});
	} else {
		data.sort(function(b,a){return a[1].toLowerCase().localeCompare(b[1].toLowerCase());});
	}
	for(i in data) $(table).append($("#"+data[i][0]));
}
$(document).ready(function(){
	$("#tableVio").addClass("table table-bordered table-striped table-condensed text-center");
	$("#trHead th").addClass("text-center").on("click",sortColumn);
});
</script>
<?php
		}
		break;
	}
	putHtmlFooter();
?>
