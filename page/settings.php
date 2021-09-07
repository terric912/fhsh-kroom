<?php
	include_once("../lib/utils.php");
	if(!isAdmin()) {
		header("Location: index.php");
		exit;
	}
	putHtmlHeader();
	putNavBar();

	$settings=[];
	$data=$myDB->doQuery("SELECT * FROM settings");
	foreach($data as $d) {
		$settings[$d["key"]]=$d["value"];
	}
	if(!isset($settings["grade_year"])) $settings["grade_year"]=GRADE_YEAR;
	if(!isset($settings["booking_default"])) $settings["booking_default"]=7;
?>
<div class="container">
<form id="frmSettings" method="post" class="form-inline">
<h4>系統設定</h4>
<div class="well well-sm">
	<p>目前是 <input type="number" class="form-control" name="grade_year" value="<?php echo $settings["grade_year"];?>" min="<?php echo (date("Y") - 1912);?>" max="<?php echo (date("Y") - 1911);?>"> 學年度</P>
	<p>允許預訂 <input type="number" class="form-control" name="booking_default" value="<?php echo $settings["booking_default"];?>" min="1" max="30"> 日內的座位</p>
</div>
<div class="panel-group" id="lsSettings" role="tablist">
<?php
	$ids=["G3","G2","G1"]; $titles=["高三","高二","高一"];
	for($i=0;$i<3;$i++) {
		$id=$ids[$i]; $title=$titles[$i];
?>
	<div class="panel panel-default">
		<div class="panel-heading" role="tab">
			<h2 class="panel-title"><?php echo $title;?></h2>
		</div>
		<div class="panel-collapse" role="tabpanel" id="<?php echo $id;?>">
			<div class="panel-body">
<?php
		if(intval($settings["date_booking_".$id])>0) {
			$cbs_checked=" checked";
			$dateStart=$settings["date_start_".$id];
			$dateBooking=$settings["date_booking_".$id];
		} else {
			$cbs_checked="";
			$dateStart=date("Y-m-d");
			$dateBooking=date("Y-m-d",strtotime("+".$settings["booking_default"]." days"));
		}
		if(intval($settings["date_end_".$id])>0) {
			$cbe_checked=" checked";
			$dateEnd=$settings["date_end_".$id];
		} else {
			$cbe_checked="";
			$dateEnd=date("Y-m-d",strtotime("tomorrow"));
		}
?>
				<div>
					<input type="checkbox" name=<?php printf("\"cbs%s\"%s",$id,$cbs_checked);?>> 自 
					<input type="date" class="form-control" name="date_start_<?php printf("%s\" value=\"%s",$id,$dateStart);?>"> 起開放訂位到
					<input type="date" class="form-control" name="date_booking_<?php printf("%s\" value=\"%s",$id,$dateBooking);?>">
				</div>
				<div>
					<input type="checkbox" name=<?php printf("\"cbe%s\"%s",$id,$cbe_checked);?>> 自 
					<input type="date" class="form-control" name="date_end_<?php printf("%s\" value=\"%s",$id,$dateEnd);?>"> 起停止訂位
				</div>
			</div>
		</div>
	</div>
<?php } //for ?>
</div>
<div class="text-center"><button class="btn btn-lg btn-success" onclick="doSetting();">完成設定</button></div>
</form>
</div>
<script>
function doSetting() {
	$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
		data:{cmd:"sysSettings",data:$("#frmSettings").serializeArray()},
		success: function(data) {
			alert("設定完成");
		}
	});
}
</script>
<?php	
	putHtmlFooter();
?>
