<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();
?>
<script src="../js/Chart-2.7.0.min.js"></script>
<div class="container">
<h4>統計訂位及違規人數</h4>
	<div class="well">
		<div class="form-inline text-center">
			從<input id="fromDate" type="date" class="form-control" min="2016-01-01" max="<?php echo date("Y-m-d");?>" oninput="$('#toDate').prop('min',this.value);">
			到<input id="toDate" type="date" class="form-control" min="2016-01-01" max="2099-12-31">
			<input type="button" class="btn btn-default btn-success" value="統計人數" onClick="getHistory();">
		</div>
	</div>
	<div id="history" style="display:none;">
		<ul class="nav nav-tabs">
			<li class="active"><a data-toggle="tab" href="#GR">各館人數</a></li>
			<li><a data-toggle="tab" href="#G3">高三</a></li>
			<li><a data-toggle="tab" href="#G2">高二</a></li>
			<li><a data-toggle="tab" href="#G1">高一</a></li>
		</ul>
		<div class="tab-content">
			<div id="GR" class="text-center tab-pane fade in active"><div id="TR"></div><br><canvas id="C0"></canvas><a id="L0" class="btn btn-info">匯出圖檔</a></div>
			<div id="G3" class="text-center tab-pane fade"><div id="T3"></div><br><canvas id="C3"></canvas><a id="L3" class="btn btn-info">匯出圖檔</a></div>
			<div id="G2" class="text-center tab-pane fade"><div id="T2"></div><br><canvas id="C2"></canvas><a id="L2" class="btn btn-info">匯出圖檔</a></div>
			<div id="G1" class="text-center tab-pane fade"><div id="T1"></div><br><canvas id="C1"></canvas><a id="L1" class="btn btn-info">匯出圖檔</a></div>
		</div>
	</div>
</div>
<script>
function createTable(data) {
	var table=document.createElement("table");
	table.className="table table-striped table-condensed text-center";
	$("#TR").html("").append(table);

	var tr=table.insertRow(0);
	var th=["日期","Ａ","Ｂ","Ｃ","Ｄ","總共","違規人數"];
	var td=[];
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].innerHTML=th[i];
		if(i) td[i].style.width="14%";
	}
	for(i=0;i<data.count;i++) {
		tr=table.insertRow(-1);
		x=data[i];
		z=[x.date,x.A,x.B,x.C,x.D,x.S,x.X];
		for(j=0;j<z.length;j++) {
			tr.insertCell(-1).innerHTML=z[j];
		}
	}

	for(i=1;i<=3;i++){
		table=document.createElement("table");
		table.className="table table-striped table-condensed text-center";
		$("#T"+i).html("").append(table);

		if(i==3 && data.grad) {
			tr=table.insertRow(0);
			th=["日期","班級座號","學號","姓名","座位"];
			td=[];
			for(i=0;i<th.length;i++) {
				td[i]=tr.insertCell(i);
				td[i].innerHTML=th[i];
				td[i].style.width="20%";
			}
			for(i=0;i<data.grad.length;i++) {
				tr=table.insertRow(-1);
				x=data.grad[i];
				z=[x.bookdate,x.clsno,x.user,x.name,x.seat];
				for(j=0;j<z.length;j++) {
					tr.insertCell(-1).innerHTML=z[j];
				}
			}
			return;
		}
		tr1=table.insertRow(-1); tr2=table.insertRow(-1);
		tr1.insertCell(-1).innerHTML="班級";
		tr2.insertCell(-1).innerHTML="人次";
		for(j=1;j<=19;j++) {
			k=i*100+j;
			tr1.insertCell(-1).innerHTML=k;
			tr2.insertCell(-1).innerHTML=(data.G[k])?data.G[k]:0;
		}
	}
}
Ct=[];
function createChart(data) {
	for(i=0;i<=3;i++) {
		if(typeof(Ct[i])!="undefined") Ct[i].destroy();
		$("#C"+i).html("");
	}
	LC=[];DC=[];
	for(i=1;i<=3;i++){
		LC[i]=[];DC[i]=[];
		for(j=1;j<=19;j++) {
			k=i*100+j
			LC[i].push(k);
			DC[i].push((data.G[k])?Number(data.G[k]):0);
		}
	}
	Ld=[[],[],[],[],[],[]];
	for(i=0;i<data.count-1;i++) {
		x=data[i];
		z=[x.date,x.A,x.B,x.C,x.D,x.S];
		for(j=0;j<z.length;j++) {
			Ld[j].push(z[j]);
		}
	}
	optAnimationOnComplete=function(){
		var ctx=this.chart.ctx;
		ctx.font = "10px Arial";
		ctx.fillStyle = "black";
		ctx.textAlign = 'center';
		ctx.textBaseline = 'bottom';
		this.data.datasets.forEach(function(dataset) {
			for(i=0;i<dataset.data.length;i++) {
				for(key in dataset._meta) {
					var model=dataset._meta[key].data[i]._model;
					ctx.fillText(dataset.data[i],model.x,model.y-5);
				}
			}
		});
	};
	opt1={
			legend:{position:'bottom'},
			title:{display:true,text:data.title,fontSize:16},
			hover:{animationDuration:0},
			animation:{duration:1,onComplete:optAnimationOnComplete}
		};
	opt2=$.extend({},opt1,{
		legend:{display:false},
		elements:{rectangle:{backgroundColor:"rgba(255,0,0,0.1)"}},
	});

	Ct[0]=new Chart($("#C0"),{type:'line', options:opt1,
		data:{
			labels:Ld[0],
			datasets:[
				{label:"A", data:Ld[1], backgroundColor:'rgba(0,255,255,0.1)'},
				{label:"B", data:Ld[2], backgroundColor:'rgba(0,255,0,0.1)'},
				{label:"C", data:Ld[3], backgroundColor:'rgba(0,0,255,0.1)'},
				{label:"D", data:Ld[4], backgroundColor:'rgba(255,255,0,0.1)'},
				{label:"總共", data:Ld[5], backgroundColor:'rgba(255,0,0,0.1)'},
			]
		}
	});
	LN=["總計_","高一_","高二_","高三_"];
	for(i=0;i<=3;i++) {
		if(i) Ct[i]=new Chart($("#C"+i),{type:'bar',data:{labels:LC[i],datasets:[{data:DC[i]}]},options:opt2});
		$("#L"+i).prop("download",LN[i]+data.title+".png").on("click",function(){this.href=this.previousSibling.toDataURL();});
	}
}
function getHistory() {
	var d1=new Date($("#fromDate").val());
	var d2=new Date($("#toDate").val());
	var d1m6=new Date(d1.getFullYear(),5);
	var d1m8=new Date(d1.getFullYear(),7);
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"getHistory",date1:d1.toDateString(),date2:d2.toDateString(),grad:(d1m6<=d1 && d2<d1m8)},
		beforeSend: function() {
			$("#history").hide();
			return (!isNaN(d1.getDate()) && !isNaN(d2.getDate())) && (d1 <= d2);
		},
		success: function(data) {
			data=JSON.parse(data);
			if(data.count<=0) {
				$("#history").html("查無資料。");
				return;
			}
			createTable(data);
			createChart(data);
			$("#history").show();
		}
	});
}
</script>
<?php	
	putHtmlFooter();
?>
