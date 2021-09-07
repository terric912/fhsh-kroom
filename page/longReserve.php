<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();
	
	$weekname=array("週一/晚","週二/晚","週三/晚","週四/晚","週五/晚");
?>
<div class="container">
<h4>長期預訂</h4>
	<div class="well text-center row" style="max-width:720px; margin:0 0 20px 0;">
		<div class="form-inline col-sm-10">
			從<input id="fromDate" type="date" class="form-control" min="<?php echo date("Y-m-d",strtotime("tomorrow"));?>">
			到<input id="toDate" type="date" class="form-control" min="<?php echo date("Y-m-d",strtotime("tomorrow"));?>">
		</div>
		<div class="col-sm-2"><button class='btn btn-lg btn-warning' onclick='doBooking();'>預訂完成</button></div>
	</div>
	<div class="table-responsive text-center" style="max-width:720px;">
	<table id="table" class="table table-striped table-condensed table-bordered">
	<tr style="vertical-align:middle;"><th><input type="button" value="新增一筆" onclick="addRow();"></th>
		<th>全選 <input type="checkbox" onclick="selectAll(this,null);"></th><?php
	for($i=1;$i<=count($weekname);$i++) 
		printf("<th><input type=\"checkbox\" onclick=\"selectAll(this,'-%d');\"></th>",$i);
?>
	</tr>
	<tr><th>班級座號</th><th>座位</th><th><?php echo join("</th><th>",$weekname); ?></th></tr>
<?php
	if(@$_POST["uid"]) {
		for($i=0;$i<count($_POST["uid"]);$i++) {
			$id="tr".($i+1);
			printf("<tr id=\"%s\"><td>",$id);
			printf("<input id=\"%sid\" type=\"text\" maxlength=\"5\" size=\"5\" value=\"%s\"></td><td>",$id,$_POST["uid"][$i]);
			printf("<input id=\"%sst\" list=\"seats\" size=\"3\"></td>",$id);
			for($j=1;$j<=5;$j++) {
				printf("<td><input id=\"%s-%d\" type=\"checkbox\" value=\"%d\"></td>",$id,$j,$j);
			}
			printf("</tr>\n");
		}
	}
?>
	</table>
	<datalist id="seats"><?php
$maxseat=array(156,151,136,84);
for($r=0;$r<4;$r++) {
	for($i=1;$i<=$maxseat[$r];$i++) {
		printf("<option value=\"%s%d\">",chr($r+65),$i);
		
	}
}
?></datalist>
	</div>
	
</div>
<script>
function addRow() {
	var table=document.getElementById("table");
	var tr=table.insertRow(-1);
	var td;
	var num=table.rows.length-2;
	tr.setAttribute("id","tr"+num);
	td=tr.insertCell(0);
	td.innerHTML="<input id=\"tr"+num+"id\" type=\"text\" maxlength=5 size=5>";
	td=tr.insertCell(1);
	td.innerHTML="<input id=\"tr"+num+"st\" list=\"seats\" size=3>";
	for(i=1;i<=5;i++) {
		td=tr.insertCell(-1);
		td.innerHTML="<input id=\"tr"+num+"-"+i+"\" type=\"checkbox\" value=\""+i+"\" tabindex=-1 checked>";
	}
}
function selectAll(t,s) {
	if(s) $("input[id*="+s+"]").prop("checked",$(t).prop("checked"));
	else $("input[type=checkbox]").prop("checked",$(t).prop("checked"));
}
function doBooking() {
	var num=table.rows.length-2;
	var data=[];
	data.push([$("#fromDate").val(),$("#toDate").val()]);
	for(i=1;i<=num;i++) {
		var id="#tr"+i;
		var day=[0];day[6]=0;
		$("input[id^='tr"+i+"-']").each(function(){
			day[$(this).val()]=($(this).prop("checked"))?1:0;
		});
		data.push([$(id+"id").val(),$(id+"st").val().toUpperCase(),day]);
	}
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"longReserve",data:data},
		beforeSend: function() {
			var ret=true;
			if(num<1) return false;
			$("input[type=date]").each(function(){
				if($(this).val()=="") {
					alert("日期忘了填喔！");ret=false;
					return false;//end each
				}
			});
			var sid=[];
			$("input[id$='id']").each(function(){
				var d=$(this).val();
				if((d.length!=5)||(-1!==sid.indexOf(d))) {
					$(this).addClass("bg-danger");ret=false;
				} else {
					$(this).removeClass("bg-danger");
					sid.push(d);
				}
			});
			var seats=[];
			$("input[id$='st']").each(function(){
				var s=$(this).val().toUpperCase();
				var a=s.charCodeAt(0);
				if((s=="")||(-1!==seats.indexOf(s))||(a<65||a>68)) {
					$(this).addClass("bg-danger");ret=false;
				} else {
					$(this).removeClass("bg-danger");
					seats.push(s);
				}
			});
			if(!ret) alert("請檢查是否全部填寫正確！");
			return ret;
		},
		success: function(data) {
			alert(data);
			location.reload();
		}
	});
}
</script>
<style>
th {
	text-align:center;
}
</style>
<?php	
	putHtmlFooter();
?>
