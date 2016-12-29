<?php
	include_once("../lib/utils.php");
	if(!isLogined()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();

	switch(@$_SERVER["QUERY_STRING"]) {
		case "info": {
?>
<div class="container">
	<form role="form" id="frmInfo" class="form-horizontal" method="post">
		<div class="form-group">
			<label class="col-sm-3 control-label">帳號：</label>
			<div class="col-sm-6"><p id="userid" class="form-control-static"></p></div>
		</div>
		<div class="form-group form-inline">
			<label class="col-sm-3 control-label">班級座號：</label>
			<div class="col-sm-6"><p id="clsno" class="form-control-static"></p></div>
		</div>
		<div class="form-group">
			<label class="col-sm-3 control-label">姓名：</label>
			<div class="col-sm-6"><p id="name" class="form-control-static"></p></div>
		</div>
		<div class="form-group">
			<label class="col-sm-3 control-label">身份證字號：</label>
			<div class="col-sm-6"><p id="idNum" class="form-control-static"></p></div>
		</div>
		<div class="form-group">
			<label class="col-sm-3 control-label">目前違規點數：</label>
			<div class="col-sm-6"><p id="penalty" class="form-control-static"></p></div>
		</div>
		<div class="form-group has-feedback">
			<label class="col-sm-3 control-label" for="pw1">密碼：</label>
			<div class="col-sm-6">
				<input type="password" id="pw1" name="pswd" class="form-control" onblur="chkPW();">
				<span id="feedback1" class="fa form-control-feedback" aria-hidden="true"></span>
			</div>
		</div>
		<div class="form-group has-feedback">
			<label class="col-sm-3 control-label" for="pw2">再輸入一次密碼：</label>
			<div class="col-sm-6">
				<input type="password" id="pw2" class="form-control" onblur="chkPW();">
				<span id="feedback2" class="fa form-control-feedback" aria-hidden="true"></span>
			</div>
		</div>
		<div class="form-group">
			<span class="col-sm-3"></span>
			<button type="submit" class="btn btn-primary col-sm-6" onclick="savePSWD();">確定修改</button>
		</div>
	</form>
</div>
<script>
function chkPW() {
	var pw1=document.getElementById("pw1").value;
	var pw2=document.getElementById("pw2").value;
	if(pw1==pw2 || pw1.length==0 || pw2.length==0) {
		$("#feedback1").removeClass("fa-times");
		$("#feedback2").removeClass("fa-times");
		return true;
	} else {
		$("#feedback1").addClass("fa-times");
		$("#feedback2").addClass("fa-times");
		return false;
	}
}
function savePSWD() {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"savePSWD",data:$("#pw1").val()},
		beforeSend:function() {
			return ($("#pw1").val().length > 0) && chkPW();
		},
		success:function(data) {
			alert("修改完成");
		}
	});
}
function getInfo() {
	$.post("ajaxAction.php",{cmd:"getInfo"},function(data,status){
			if(status=="success") {
				var user=JSON.parse(data);
				$("#userid").text(user.user_id);
				$("#idNum").text(user.idNum+" (有錯誤請通知管理員。)");
				$("#penalty").text(user.penalty);
				$("#clsno").text(user.clsno);
				$("#name").text(user.name);
				$("#pw1").val("");
				$("#pw2").val("");
			}
	});
}
$(document).ready(function(){
	getInfo();
});
</script>
<?php
		}	break;
		case "resevation": {
?>
<div class="container">
<h4>我的訂位紀錄</h4>
	<div class="well well-sm">
		註：早上六點前可取消早上時段；早上十點前可取消下午時段；下午三點半前可取消晚上時段。
	</div>
	<div id="resevation" class="table-responsive"></div>
	<div class="text-center"><ul id="pagination" class="pagination"></ul></div>
</div>
<script>
function createTable(data) {
	var table=document.createElement("table");
	document.getElementById("resevation").appendChild(table);
	table.className="table table-striped table-condensed text-center";
	var tr=table.insertRow(0);
	var th=["預約日期","座位","時段","取消"];
	var td=[];
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].innerHTML=th[i];
	}
	for(i=0;i<data.count;i++) {
		x=data[i];
		tr=table.insertRow(-1);
		tr.id="tr"+x.id;
		z=[x.date,x.seat,x.time,""];
		for(j=0;j<td.length;j++) {
			td[j]=tr.insertCell(j);
			td[j].innerHTML=z[j];
		}
		if(x.cancel) {
			span=document.createElement("span");
			span.className="fa fa-trash";
			span.setAttribute("onclick","cancel("+x.id+");");
			td[3].appendChild(span);
		}
	}
}
function cancel(id) {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"cancelBooking",id:id},
		beforeSend: function() {
			return confirm("確定要取消訂位嗎？");
		},
		success: function(data) {
			$("#tr"+id).remove();
		}
	});
}
function getBooked(page) {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"getMyBooked",page:page,recperpage:20},
		success: function(data) {
			data=JSON.parse(data);
			if(data.count>0) {
				$("#resevation").html("");
				createTable(data);
				showPage(page,data.pages);
			} else {
				$("#resevation").html("您沒有訂位紀錄。");
			}
		}
	});
}
function showPage(p,page) {
	$("#pagination").html("");
	ul=document.getElementById("pagination");
	for(i in page) {
		q=page[i];
		var li=document.createElement("li");
		var a=document.createElement("a");
		if(q==0) {
			a.innerHTML="…";
			li.setAttribute("class","disabled");
		} else {
			if (p==q) {
				li.setAttribute("class","active");
			}
			a.innerHTML=q;
			li.setAttribute("onclick","getBooked("+q+");");
		}
		li.appendChild(a);
		ul.appendChild(li);
	}
}
$(document).ready(function(){
	getBooked(1);
});
</script>
<?php
		}	break;
		case "violation": {
?>
<div class="container">
<h4>我的違規紀錄</h4>
	<div id="violation" class="table table-responsive"></div>
	<div class="text-center"><ul id="pagination" class="pagination"></ul></div>
</div>
<script>
function createTable(data) {
	$("#violation").html("");
	var table=document.createElement("table");
	document.getElementById("violation").appendChild(table);
	table.className="table table-striped table-condensed text-center";
	var tr=table.insertRow(0);
	var th=["違規日期","違規事項"];
	var td=[];
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].innerHTML=th[i];
	}
	for(i=0;i<data.count;i++) {
		x=data[i];
		tr=table.insertRow(-1);
		z=[x.date,x.item];
		for(j=0;j<td.length;j++) {
			td[j]=tr.insertCell(j);
			td[j].innerHTML=z[j];
		}
	}
}
function showPage(p,page) {
	$("#pagination").html("");
	ul=document.getElementById("pagination");
	for(i in page) {
		q=page[i];
		var li=document.createElement("li");
		var a=document.createElement("a");
		if(q==0) {
			a.innerHTML="…";
			li.setAttribute("class","disabled");
		} else {
			if (p==q) {
				li.setAttribute("class","active");
			}
			a.innerHTML=q;
			li.setAttribute("onclick","getPage("+q+");");
		}
		li.appendChild(a);
		ul.appendChild(li);
	}
}
function getPage(page) {
	$.ajax({url:"ajaxAction.php",type:"POST",cache:false,
		data:{cmd:"getMyViolation",page:page,recperpage:10},
		success: function(data) {
			data=JSON.parse(data);
			if(data.count>0) {
				createTable(data);
				showPage(page,data.pages);
			} else {
				$("#violation").html("您沒有違規紀錄。");
			}
		}
	});
}
$(document).ready(function(){
	getPage(1);
});
</script>
<?php
		}	break;
	}
	putHtmlFooter();
?>
