<?php
	include_once("../lib/utils.php");
	putHtmlHeader();
	putNavBar();
?>
<div class="container">
<h4>統計訂位及違規人數</h4>
	<div class="well">
		<div class="form-inline text-center">
			從<input id="fromDate" type="date" class="form-control" min="2016-01-01" max="<?php echo date("Y-m-d");?>">
			到<input id="toDate" type="date" class="form-control" min="2016-01-01" max="<?php echo date("Y-m-d");?>">
			<input type="button" class="btn btn-default btn-success" value="統計人數" onClick="getHistory();">
			<input type="button" class="btn btn-default btn-warning" value="統計前三十名" onClick="getRank(30);">
			<input type="button" class="btn btn-default btn-info" value="高三人數統計" onClick="getSenior();">
		</div>
	</div>
	<div id="result" class="table-responsive"></div>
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
<script>
function createTable(data) {
	var table=document.createElement("table");
	document.getElementById("result").appendChild(table);
	table.className="table table-striped table-condensed text-center";
	var tr=table.insertRow(0);
	var th=["日期","Ａ","Ｂ","Ｃ","Ｄ","違規人數"];
	var td=[];
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].innerHTML=th[i];
	}
	for(i=0;i<data.count;i++) {
		x=data[i];
		tr=table.insertRow(-1);
		tr.setAttribute("id","tr"+x.id);
		z=[x.date,x.A,x.B,x.C,x.D,x.X];
		for(j=0;j<z.length;j++) {
			td[j]=tr.insertCell(j);
			td[j].innerHTML=z[j];
		}
	}
}
function getHistory() {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getHistory",date1:$("#fromDate").val(),date2:$("#toDate").val()},
		beforeSend: function() {
			return ($("#fromDate").val().length > 0) && ($("#toDate").val().length > 0);
		},
		success: function(data) {
			data=JSON.parse(data);
			if(data.count>0) {
				$("#result").html("");
				createTable(data);
			} else {
				$("#result").html("查無資料。");
			}
		}
	});
}
function createRank(data) {
	var table=document.createElement("table");
	document.getElementById("result").appendChild(table);
	table.className="table table-striped table-condensed text-center";
	var tr=table.insertRow(0);
	var th=["學號/姓名","留Ｋ次數","名次","學號/姓名","違規次數"];
	var td=[];
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].innerHTML=th[i];
	}
	td[2].className="bg-success";
	for(i=0;i<data.count;i++) {
		x=data[i];
		tr=table.insertRow(-1);
		tr.setAttribute("id","tr"+x.id);
		z=[x.Ruser,x.Rnum,i+1,x.Vuser,x.Vnum];
		for(j=0;j<z.length;j++) {
			td[j]=tr.insertCell(j);
			td[j].innerHTML=z[j];
		}
		td[2].className="bg-success";
		if(x.Ruser != "--") {
			infoR=document.createElement("i");
			infoR.className="fa fa-info-circle fa-fw";
			infoR.setAttribute("onClick","getInfo('"+x.Ruid+"');");
			td[0].appendChild(infoR);
		}
		if(x.Vuser != "--") {
			infoV=document.createElement("i");
			infoV.className="fa fa-info-circle fa-fw";
			infoV.setAttribute("onClick","getInfo('"+x.Vuid+"');");
			td[3].appendChild(infoV);
		}
	}
}
function getRank(num) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getRank",rank:num,date1:$("#fromDate").val(),date2:$("#toDate").val()},
		beforeSend: function() {
			return ($("#fromDate").val().length > 0) && ($("#toDate").val().length > 0);
		},
		success: function(data) {
			data=JSON.parse(data);
			if(data.count>0) {
				$("#result").html("");
				createRank(data);
			} else {
				$("#result").html("查無資料。");
			}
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
function getSenior() {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getSenior",date1:$("#fromDate").val(),date2:$("#toDate").val()},
		beforeSend: function() {
			return ($("#fromDate").val().length > 0) && ($("#toDate").val().length > 0);
		},
		success: function(data) {
			$("#result").html("");
			data=JSON.parse(data);
			var frm=$("<form>").attr({method:"post",target:"_blank",action:"ajaxAdmin.php"});
			frm.append($("<input>").attr({type:"hidden",name:"cmd",value:"exportSenior"}));
			frm.append($("<input>").attr({type:"hidden",name:"date1",value:$("#fromDate").val()}));
			frm.append($("<input>").attr({type:"hidden",name:"date2",value:$("#toDate").val()}));
			frm.append($("<input>").attr({type:"submit",value:"匯出表格"}).addClass("btn btn-default btn-sm"));
			$("#result").append($("<div>").addClass("text-right").append(frm));
			var table=document.createElement("table");
			document.getElementById("result").appendChild(table);
			table.className="table table-bordered table-striped table-condensed text-center";
			var tr,x;
			var td=data.data;
			for(i=0;i<data.count;i++) {
				x=td[i];
				tr=table.insertRow(-1);
				for(j=0;j<data.length;j++) {
					(tr.insertCell(j)).innerHTML=x[j];
				}
			}
			if(data.msg.length>0) {
				$("#result").append($("<div>").addClass("well").html(data.msg));
			};
		}
	});
}
</script>
<?php	
	putHtmlFooter();
?>
