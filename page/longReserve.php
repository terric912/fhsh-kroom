<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();
	
	$weekname=["週日/早午晚","週一/早午晚","週二/早午晚","週三/早午晚","週四/早午晚","週五/早午晚","週六/早午晚"];
?>
<div class="container">
<h4>長期預訂</h4>
	<div class="well text-center row" style="max-width:768px; margin:0 0 20px 0;">
		<div class="form-inline col-sm-10">
			從<input id="fromDate" type="date" class="form-control" min="<?php echo date("Y-m-d",strtotime("tomorrow"));?>">
			到<input id="toDate" type="date" class="form-control" min="<?php echo date("Y-m-d",strtotime("tomorrow"));?>">
		</div>
		<div class="col-sm-2"><button class='btn btn-lg btn-warning' onclick='doBooking();'>預訂完成</button></div>
	</div>
	<div class="table-responsive text-center" style="max-width:768px;">
	<table id="table" class="table table-striped table-condensed table-bordered">
	<tr style="vertical-align:middle;"><th><input type="button" value="新增一筆" onclick="addRow();"></th>
		<th>全選 <input type="checkbox" onclick="selectAll(this,null);"></th><?php
	for($i=0;$i<count($weekname);$i++) {
		printf("<th>");
		foreach([TIME_AM,TIME_PM,TIME_NT] as $t) {
			printf("<input type=\"checkbox\" onclick=\"selectAll(this,'-%d-%d');\"> ",$i,$t);
		}
		printf("</th>");
	}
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
			for($j=0;$j<count($weekname);$j++) {
				printf("<td>");
				foreach([TIME_AM,TIME_PM,TIME_NT] as $t) {
					printf("<input type=\"checkbox\" id=\"%s-%d-%d\" value=\"%d-%d\"> ",$id,$j,$t,$j,$t);
				}
				printf("</td>");
			}
			printf("</tr>\n");
		}
	}
?>
	</table>
	<datalist id="seats"><?php
$maxseat=[130,120,136,84];
for($r=0;$r<4;$r++) {
	for($i=1;$i<=$maxseat[$r];$i++) {
		printf("<option value=\"%s%d\">",chr($r+65),$i);
	}
}
?></datalist>
	</div>
</div>
<script>
function chkClsno(elm) {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"check_clsno",data:elm.value},
		beforeSend: function() {
			return elm.value.length>0;
		},
		success: function(data) {
			if(data==="false") {
				$(elm).addClass("bg-danger");
			} else {
				$(elm).removeClass("bg-danger");
			}
		}
	});
}
function addRow() {
	var table=document.getElementById("table");
	var tr=table.insertRow(-1);
	var td;
	var num=table.rows.length-2;
	tr.setAttribute("id","tr"+num);
	td=tr.insertCell(0);
	td.innerHTML="<input id=\"tr"+num+"id\" type=\"text\" onblur='chkClsno(this)' maxlength=5 size=5>";
	td=tr.insertCell(1);
	td.innerHTML="<input id=\"tr"+num+"st\" list=\"seats\" size=3>";
	for(i=0;i<7;i++) {
		td=tr.insertCell(-1);
		td.innerHTML="";
		for(let t of [<?php echo join(",",[TIME_AM,TIME_PM,TIME_NT]);?>]) {
			td.innerHTML+=`<input type='checkbox' id='tr${num}-${i}-${t}' value='${i}-${t}' tabindex=-1 checked> `;
		}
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
		var clsno=$(`#tr${i}id`).val().length?$(`#tr${i}id`).val():null;
		var seat=$(`#tr${i}st`).val().length?$(`#tr${i}st`).val().toUpperCase():null;
		var daytime=[0,0,0,0,0,0,0];
		$(`input[id^='tr${i}-']:checked`).each(function(){
			var v=$(this).val().split("-");
			daytime[v[0]]|=parseInt(v[1]);
		});
		data.push([clsno,seat,daytime]);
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
					$(this).addClass("bg-danger");
				} else {
					$(this).removeClass("bg-danger");
					sid.push(d);
				}
				if($(this).hasClass("bg-danger")) ret=false;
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
			console.log(data);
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
