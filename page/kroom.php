<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();

	switch(@$_SERVER["QUERY_STRING"]) {
	case "seat": {
		$rooms=$myDB->doQuery("SELECT * FROM room");
		$title=array("A館","B館","C館","1F閱覽室");
		$timevalue=array(TIME_AM,TIME_PM,TIME_NT);
		$timename=array("上午","下午","晚上");
		$weekname=array("週一","週二","週三","週四","週五","週六","週日");
?>
<div class="container">
<h4>館室座位管理</h4>
	<div class="well well-sm">設定保留座位：
		<div class='btn-group' data-toggle='buttons'>
			<label class='btn btn-default reserved'><input type='radio' name='rvset' value='1' checked>保留</label>
<?php
for($i=301;$i<=319;$i++) {
	printf("%s<label class='btn btn-default reserved r%d'><input type='radio' name='rvset' value='%d'>%d</label>\n",indent(3),$i,$i,$i);
}
?>
		</div>
	</div>
	<div class="panel-group" id="rooms" role="tablist">
<?php
	for($i=0;$i<count($rooms);$i++) {
		$roomid=$rooms[$i]["room_id"];
?>
		<div class="panel panel-default">
			<div class="panel-heading collapsed" role="tab">
				<a <?php printf("id=\"head%1\$s\" href=\"#room%1\$s\" aria-controls=\"room%1\$s\"",$roomid); ?> data-toggle="collapse" data-parent="#rooms" aria-expanded="false"><h2 class="panel-title"><?php echo $title[$i];?></h2></a>
			</div>
			<div class="panel-collapse collapse" role="tabpanel" <?php printf("aria-labelledby=\"head%1\$s\" id=\"room%1\$s\"",$roomid);?>>
				<div class="panel-body table-responsive">
					<div>開放時段：</div>
					<table class="table table-condensed text-center">
						<tr><td><?php echo join("</td><td>",$weekname);?></td></tr>
						<tr>
<?php
	for($w=1;$w<=count($weekname);$w++) {
		printf("%s<td><div class='btn-group-vertical' data-toggle='buttons'>",indent(6));
		$name="w".$w.$roomid;
		$avail=$rooms[$i]["avail".$w];
		for($j=0;$j<count($timevalue);$j++) {
			$checked=$avail & $timevalue[$j];
			printf("%s<label class='btn btn-default'><input type='checkbox' name='%s' value='%d'%s>%s</label>\n",
				indent(7),$name,$timevalue[$j],($checked?" checked":""),$timename[$j]);
		}
		printf("</div></td>\n");
	}
?>
					</tr>
					</table>
					<div class="text-center"><span class="isseat">開放座位</span>／<span class="isseat reserved">保留座位</span>：點擊座位即可切換。</div>
					<?php showRoom($roomid); ?>
				</div>
			</div>
		</div>
<?php
	} //for rooms
?>
	</div>
	<div class="text-center"><span class="btn btn-primary btn-lg" onclick="saveSeat();">儲存設定</span></div><br>
</div>
<script>
function setReserved() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"getReservedSeat"},
		success: function(data) {
			var seat=JSON.parse(data);
			for(i in seat) {
				$("#"+seat[i][0]).addClass("reserved");
				if(seat[i][1]>1) {
					$("#"+seat[i][0]).addClass("r"+seat[i][1]);
				}
			}
		}
	});
}
function saveSeat() {
	var reserved=[], chks=[];
	var room=["A","B","C","D"];
	for(r in room) {
		var chk=[];
		for(i=1;i<=7;i++) {
			var value=0;
			$("input[name=w"+i+room[r]+"]:checked").each(function(){
				value+=parseInt($(this).val());
			});
			chk.push(value);
		}
		chk.push(room[r]);
		chks.push(chk);
	}
	$("td.isseat.reserved").each(function(){
		var cls=$(this).get(0).className.match(/r\d{3}/);
		var val=1;
		if(cls) {
			val=cls[0].substr(1);
		}
		reserved.push([val,$(this).text()]);
	});
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"saveReservedSeat",chks:chks,reserved:reserved},
		success: function(data) {location.reload();}
	});
}
$(document).ready(function(){
	setReserved();
	$("input:checked").parent().addClass("active");
	$("td.isseat").on("click",function() {
		if($(this).hasClass("reserved")) {
			$(this).get(0).className="isseat";
		} else {
			$(this).addClass("reserved");
			var rvset=$("input[name=rvset]:checked").val();
			if(rvset > 1) $(this).addClass("r"+rvset);
		}
	});
});
</script>
<style>
.reserved { background-color:lightpink; }
</style>
<?php
		} break;
	case "rule": {
		$rules=$myDB->doQuery("SELECT id,rule FROM rules ORDER BY rank ASC");
?>
<div class="container">
<h4>違規管理</h4>
<div class="panel-group" id="listPunish" role="tablist">
	<div class="panel panel-default">
		<div class="panel-heading collapsed" role="tab">
			<a href="#rules" aria-controls="rules" data-parent="#listPunish" data-toggle="collapse" aria-expanded="false"><h2 class="panel-title">規則管理</h2></a>
		</div>
		<div class="panel-collapse collapse" role="tabpanel" id="rules">
			<div class="panel-body">
				<ul class="list-group rules">
<?php	foreach($rules as $rule) { ?>
					<li class="list-group-item" ruleid="<?php echo $rule["id"];?>">
						<span class="btn btn-default btn-xs fa fa-chevron-up up" onclick="moveUp(this);"></span>
						<span class="btn btn-default btn-xs fa fa-chevron-down down" onclick="moveDown(this);"></span>
						<span><?php echo $rule["rule"];?></span>
						<span class="fa fa-trash close" onclick="delItem(this);"></span></li>
<?php	} ?>
					<li class="list-group-item">
						<div class="input-group">
							<input type="text" class="form-control" id="newrule" placeholder="新增規則">
							<span class="input-group-addon btn btn-warning" onclick="addItem(this);"><i class="fa fa-plus"></i></span>
						</div>
					</li>
				</ul>
				<div class="text-center"><span class="btn btn-primary btn-lg" onclick="saveRule();">儲存設定</span></div>
			</div>
		</div>
	</div>
	<div class="panel panel-default">
		<div class="panel-heading collapsed" role="tab">
			<a href="#violation" aria-controls="violation" data-parent="#listPunish" data-toggle="collapse" aria-expanded="false"><h2 class="panel-title">違規紀錄</h2></a>
		</div>
		<div class="panel-collapse collapse" role="tabpanel" id="violation">
			<div class="panel-body">
				<div class="form-inline text-center">
					<div class="input-group">
						<input id="s_id" type="search" class="form-control" placeholder="輸入學號或班級座號">
						<span class="input-group-btn">
							<button type="button" onclick="searchID();" class="btn btn-default"><span class="fa fa-search"></span></button>
						</span>
					</div>　
					<div class="input-group">
						<input id="s_date" type="date" class="form-control" placeholder="輸入日期">
						<span class="input-group-btn">
							<button type="button" onclick="searchDate();" class="btn btn-default"><span class="fa fa-search"></span></button>
						</span>
					</div>
				</div><br>
				<div id="searchResult" class="table-responsive"></div>
				<div id="infoModal" class="modal fade" tabindex="-1" role="dialog">
					<div class="modal-dialog modal-sm">
						<div class="modal-content">
							<div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
								<h5 class="modal-title"></h5></div>
							<div class="modal-body">
								<div id="top10resv"></div>
								<div id="top10viol"></div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
</div>
<script>
function moveUp(item) {
	li=$(item).parent();
	if(li.index()>0) {
		li.insertBefore(li.prev());
	}
}
function moveDown(item) {
	li=$(item).parent();
	len=li.siblings().length-1;
	if(li.index() < len) {
		li.insertAfter(li.next());
	}
}
function delItem(item) {
	li=$(item).parent();
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"delRule",ruleid:li.attr("ruleid")},
		beforeSend: function() {
			return confirm("確定要刪除此規則嗎？");
		},
		success: function(data) {
			location.reload();
		}
	});
}
function addItem(item) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"addRule",newrule:$("#newrule").val()},
		success: function(data) {location.reload();}
	});
}
function saveRule() {
	var rules=[];
	$(".rules li").each(function(){
		rules.push($(this).attr("ruleid"));
	});
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"saveRule",rules:rules},
		success: function(data) {location.reload();}
	});
}
function createTable(data) {
	data=JSON.parse(data);
	if(data.count>0) {
		$("#searchResult").html("");
	} else {
		$("#searchResult").html("找不到違規紀錄");
		return;
	}
	var table=document.createElement("table");
	document.getElementById("searchResult").appendChild(table);
	table.className="table table-striped table-condensed text-center";
	var tr=table.insertRow(0);
	var th=["#","違規日期","違規人","違規事項","刪除"];
	var td=[];
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].innerHTML=th[i];
	}
	for(i=0;i<data.count;i++) {
		x=data[i];
		tr=table.insertRow(-1);
		tr.setAttribute("id","tr"+x.id);
		del=document.createElement("span");
		del.className="fa fa-trash";
		del.setAttribute("onClick","delPunish("+x.id+");");
		info=document.createElement("i");
		info.className="fa fa-info-circle fa-fw";
		info.setAttribute("onClick","getInfo("+x.uid+");");
		z=[i+1,x.date,x.name,x.item,""];
		for(j=0;j<z.length;j++) {
			td[j]=tr.insertCell(j);
			td[j].innerHTML=z[j];
		}
		createTooltip(td[2],x.tooltip);
		td[2].appendChild(info);
		td[td.length-1].appendChild(del);
	}
	$('[data-toggle="tooltip"]').tooltip();
}
function createTooltip(elem,tooltip) {
	$(elem).attr("data-toggle","tooltip");
	$(elem).tooltip({
		container:"table",
		placement:"auto top",
		title:tooltip
	});
}
function getInfo(uid) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getInfo",uid:uid},
		success: function(data) {
			data=JSON.parse(data);
			$(".modal-title").text(data.clsno + " " + data.name);
			table=document.createElement("table");
			table.className="table table-striped table-condensed text-center";
			$("#top10resv").html("最近"+data.seat.length+"次訂位紀錄").append(table);
			for(i=0;i<data.seat.length;i++) {
				tr=table.insertRow(-1);
				x=data.seat[i];
				t=["","晚上","下午",,"早上"];
				z=[x.bookdate,t[x.booked],x.seat];
				for(j=0;j<z.length;j++) {
					tr.insertCell(j).innerHTML=z[j];
				}
			}
			table=document.createElement("table");
			table.className="table table-striped table-condensed text-center";
			$("#top10viol").html("最近"+data.fault.length+"次違規紀錄").append(table);
			for(i=0;i<data.fault.length;i++) {
				tr=table.insertRow(-1);
				x=data.fault[i];
				z=[x.date,x.fault];
				for(j=0;j<z.length;j++) {
					tr.insertCell(j).innerHTML=z[j];
				}
			}
			$("#infoModal").modal('show');
		}
	});
}
function searchID() {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getViolation",opt:1,data:$("#s_id").val()},
		beforeSend: function() {
			var len=$("#s_id").val().length;
			return ((len==5)||(len==6));
		},
		success: function(data) {
			createTable(data);
		}
	});
}
function searchDate() {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getViolation",opt:2,data:$("#s_date").val()},
		beforeSend: function() {
			return ($("#s_date").val().length > 0);
		},
		success: function(data) {
			createTable(data);
		}
	});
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
$(document).ready(function(){
	$("#s_id").keydown(function(e){
		if(e.which == 13) searchID();
	});
	$("#s_date").keydown(function(e){
		if(e.which == 13) searchDate();
	});
});
</script>
<?php
		} break;
		case "reservation": {
?>
<div class="container">
<h4>訂位紀錄管理</h4>
	<div class="form-inline text-center well">
		<div class="input-group">
			<a class="btn btn-success" href="seat.php">座位表查詢</a>　
			<div class="btn btn-primary" onclick="$('#addModal').modal('show');">新增訂位</div>
		</div>　
		<div class="form-group">
			<select class="form-control" id="perpage">
				<option value="-1">顯示全部</option>
				<option value="20" selected>每頁20筆</option>
				<option value="50">每頁50筆</option>
				<option value="100">每頁100筆</option>
			</select>
		</div>　
		<div class="input-group">
			<input id="s_seat" type="text" class="form-control" placeholder="輸入座位" size=6>
			<span class="input-group-btn">
				<button type="button" onclick="searchSeat(1);" class="btn btn-default"><span class="fa fa-search"></span></button>
			</span>
		</div>　
		<div class="input-group">
			<input id="s_id" type="text" class="form-control" placeholder="輸入學號或班級座號" size=8>
			<span class="input-group-btn">
				<button type="button" onclick="searchID(1);" class="btn btn-default"><span class="fa fa-search"></span></button>
			</span>
		</div>　
		<div class="input-group">
			<input id="s_date" type="date" class="form-control" placeholder="輸入日期">
			<span class="input-group-btn">
				<button type="button" onclick="searchDate(1);" class="btn btn-default"><span class="fa fa-search"></span></button>
			</span>
		</div>
	</div>
	<div id="searchResult" class="table-responsive"></div>
	<div class="text-center"><ul id="pagination" class="pagination"></ul></div>
	<div id="infoModal" class="modal fade" tabindex="-1" role="dialog">
		<div class="modal-dialog modal-sm">
			<div class="modal-content">
				<div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
					<h5 class="modal-title"></h5></div>
				<div class="modal-body">
					<div id="top10resv"></div>
					<div id="top10viol"></div>
				</div>
			</div>
		</div>
	</div>
	<div id="addModal" class="modal fade" tabindex="-1" role="dialog">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
					<h5 class="modal-title">新增訂位</h5></div>
				<div class="modal-body">
				<form id="frmAdd" class="form-horizontal" method="post">
					<div class="form-group">
						<label class="col-sm-3 control-label">帳號：</label>
						<div class="col-sm-6"><input type="text" name="uid" class="form-control" placeholder="請輸入學號(6碼)或班級座號(5碼)" required></div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">日期：</label>
						<div class="col-sm-6"><input type="date" name="date" class="form-control" min="<?php echo date("Y-m-d");?>" required></div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">時段：</label>
						<div class="col-sm-6">
							<div class="btn-group" data-toggle="buttons">
								<label class="btn btn-default"><input type="radio" name="time" value="<?php echo TIME_AM;?>">早上</label>
								<label class="btn btn-default"><input type="radio" name="time" value="<?php echo TIME_PM;?>">下午</label>
								<label class="btn btn-default active"><input type="radio" name="time" value="<?php echo TIME_NT;?>" checked>晚上</label>
							</div>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-3 control-label">座位：</label>
						<div class="col-sm-6"><input type="text" name="seat" list="seats" class="form-control" disabled required></div>
					</div>
				</form>
				</div>
				<div class="modal-footer">
					<button id="btnAdd" type="button" class="btn btn-warning" onclick="doBooking();">確定新增</button>
				</div>
				<datalist id="seats"></datalist>
			</div>
		</div>
	</div>
</div>
<script>
function chkAll(all) {
	$("input[id^='cbx']").prop("checked",all.checked);
}
function sortColumn() {
	idx=this.cellIndex;
	if(idx<1 || idx>6) return;
	table=$("#searchResult table").get(0);
	data=[];
	for(i=1;i<table.rows.length;i++) {
		tr=table.rows[i];
		data.push(["#"+tr.id,tr.cells[idx].textContent]);
	}
	if($(this).hasClass("fa")) {
		$(this).toggleClass("fa-sort-desc fa-sort-asc");
	} else {
		$("td.fa").removeClass("fa fa-sort-asc fa-sort-desc");
		$(this).addClass("fa fa-sort-asc");
	}
	if($(this).hasClass("fa-sort-asc")) {
		data.sort(function(a,b){return a[1].toLowerCase().localeCompare(b[1].toLowerCase());});
	} else {
		data.sort(function(b,a){return a[1].toLowerCase().localeCompare(b[1].toLowerCase());});
	}
	$newtable=$("<table>").addClass(table.className).append($("#trHead"));
	for(i in data) $newtable.append($(data[i][0]));
	$("#searchResult").html($newtable);
	$("#searchResult").prepend($("<div>").addClass("text-right text-info small").text("註：點擊標題可排序"));
}
function createTable(data) {
	$("#searchResult").append($("<div>").addClass("text-right text-info small").text("註：點擊標題可排序"));
	var table=document.createElement("table");
	document.getElementById("searchResult").appendChild(table);
	table.className="table table-striped table-condensed text-center";
	var tr=table.insertRow(0);
	var th=["日期","時段","座位","訂位者","預訂時間","取消時間","刪除"];
	var td=[];
	tr.id="trHead";
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].addEventListener("click",sortColumn);
		td[i].innerHTML=th[i];
	}
	(tr.insertCell(0)).innerHTML="<input type='checkbox' onclick='chkAll(this);'>　<span class='fa fa-trash' onclick='delReservations();'></span>";
	for(i=0;i<data.count;i++) {
		x=data[i];
		tr=table.insertRow(-1);
		tr.id="tr"+x.id;
		z=[x.date,x.time,x.seat,x.user,x.t1,x.t0,""];
		for(j=0;j<td.length;j++) {
			td[j]=tr.insertCell(j);
			td[j].innerHTML=z[j];
		}
		createTooltip(td[3],x.tooltip);
		span=document.createElement("span");
		span.className="fa fa-trash";
		span.setAttribute("onClick","delReservation("+x.id+");");
		info=document.createElement("i");
		info.className="fa fa-info-circle fa-fw";
		info.setAttribute("onClick","getInfo("+x.uid+");");
		td[3].appendChild(info);
		td[td.length-1].appendChild(span);
		str="";
		if(x.date > "<?php echo date("Ymd");?>" && x.t0 == "--") {
			str="<input type='checkbox' id='cbx"+x.id+"' value='"+x.id+"'>";
		}
		(tr.insertCell(0)).innerHTML=str;
	}
	$('[data-toggle="tooltip"]').tooltip();
}
function createTooltip(elem,tooltip) {
	$(elem).attr("data-toggle","tooltip");
	$(elem).tooltip({
		container:"table",
		placement:"auto top",
		title:tooltip
	});
}
function delReservations() {
	data=[];
	$("input[id^='cbx']:checked").each(function(){ data.push($(this).val()); });
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"delReservation",data:data},
		beforeSend: function() {
			return (data.length > 0) && confirm("確定要刪除所有勾選項目嗎？");
		},
		success: function(s) {
			for(i in data) {
				$("#tr"+data[i]).remove();
			}
		}
	});
}
function delReservation(id) {
	data=[id];
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"delReservation",data:data},
		beforeSend: function() {
			return confirm("確定要刪除記錄嗎？");
		},
		success: function(data) {
			$("#tr"+id).remove();
		}
	});
}
function getInfo(uid) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getInfo",uid:uid},
		success: function(data) {
			data=JSON.parse(data);
			$(".modal-title").text(data.clsno + " " + data.name);
			table=document.createElement("table");
			table.className="table table-striped table-condensed text-center";
			$("#top10resv").html("最近"+data.seat.length+"次訂位紀錄").append(table);
			for(i=0;i<data.seat.length;i++) {
				tr=table.insertRow(-1);
				x=data.seat[i];
				t=["","晚上","下午",,"早上"];
				z=[x.bookdate,t[x.booked],x.seat];
				for(j=0;j<z.length;j++) {
					tr.insertCell(j).innerHTML=z[j];
				}
			}
			table=document.createElement("table");
			table.className="table table-striped table-condensed text-center";
			$("#top10viol").html("最近"+data.fault.length+"次違規紀錄").append(table);
			for(i=0;i<data.fault.length;i++) {
				tr=table.insertRow(-1);
				x=data.fault[i];
				z=[x.date,x.fault];
				for(j=0;j<z.length;j++) {
					tr.insertCell(j).innerHTML=z[j];
				}
			}
			$("#infoModal").modal('show');
		}
	});
}
function searchSeat(page) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getReservation",opt:3,data:$("#s_seat").val(),page:page,recperpage:$("#perpage").val()},
		beforeSend: function() {
			return ($("#s_seat").val().length > 0);
		},
		success: function(data) {
			data=JSON.parse(data);
			$("#searchResult").html("");
			$("#pagination").html("");
			if(data.count>0) {
				createTable(data);
				showPage(page,data.pages,"searchSeat");
			} else {
				$("#searchResult").html("找不到訂位紀錄。");
			}
		}
	});
}
function searchID(page) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getReservation",opt:1,data:$("#s_id").val(),page:page,recperpage:$("#perpage").val()},
		beforeSend: function() {
			var len=$("#s_id").val().length;
			return ((len==5)||(len==6));
		},
		success: function(data) {
			data=JSON.parse(data);
			$("#searchResult").html("");
			$("#pagination").html("");
			if(data.count>0) {
				createTable(data);
				showPage(page,data.pages,"searchID");
			} else {
				$("#searchResult").html("找不到訂位紀錄。");
			}
		}
	});
}
function searchDate(page) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getReservation",opt:2,data:$("#s_date").val(),page:page,recperpage:$("#perpage").val()},
		beforeSend: function() {
			return ($("#s_date").val().length > 0);
		},
		success: function(data) {
			data=JSON.parse(data);
			$("#searchResult").html("");
			$("#pagination").html("");
			if(data.count>0) {
				createTable(data);
				showPage(page,data.pages,"searchDate");
			} else {
				$("#searchResult").html("找不到訂位紀錄。");
			}
		}
	});
}
function showPage(p,page,func) {
	for(i in page) {
		var q=page[i];
		var li=$("<li>");
		if(q==0) {
			li.addClass("disabled").append($("<a>").text("…"));
		} else {
			li.attr("onclick",func+"("+q+");").append($("<a>").text(q));
			if(p==q) {
				li.addClass("active");
			}
		}
		$("#pagination").append(li);
	}
}
function getAvailSeats() {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getAvSeats",date:$("input[name='date']").val(),time:$("input[name='time']:checked").val()},
		beforeSend: function() {
			$("input[name='seat']").prop("disabled");
			$("#seats").html("");
		},
		success: function(data) {
			data=JSON.parse(data);
			for(i in data) {
				$("#seats").append($("<option>").attr("value",data[i]));
			}
			if(data.length<=0) {
				$("input[name='seat']").prop("disabled","disabled");
				alert("沒有位子或未開放！")
			} else {
				$("input[name='seat']").removeProp("disabled");
			}
		}
	});
}
function doBooking() {
	var data={
		uid:$("input[name='uid']").val(),
		date:$("input[name='date']").val(),
		time:$("input[name='time']:checked").val(),
		seat:$("input[name='seat']").val(),
	};
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"doBooking",data:data},
		beforeSend: function() {
			var len1=$("input[name='uid']").val().length;
			var len2=$("input[name='seat']").val().length;
			return (len1==5 || len1==6) && (len2>0);
		},
		success: function(data) {
			data=JSON.parse(data);
			alert(data.msg);
			if(data.error==0) {
				$("#addModal").modal("hide");
			}
		}
	});
}
$(document).ready(function(){
	$("#s_id").keydown(function(e){
		if(e.which == 13) searchID(1);
	});
	$("#s_date").keydown(function(e){
		if(e.which == 13) searchDate(1);
	});
	$("#s_seat").keydown(function(e){
		if(e.which == 13) searchSeat(1);
	});
	$("input[name='date']").on("change",getAvailSeats);
	$("input[name='time']").on("change",getAvailSeats);
});
</script>
<?php
		} break;
	} //switch.QUERY_STRING
	putHtmlFooter();
?>
