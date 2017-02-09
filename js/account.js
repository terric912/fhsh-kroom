var timer;
function chkID(uid) {
	$.post("ajaxAdmin.php",{cmd:"chkID",uid:uid},function(data){
		var x=$("#divuid");
		var y=$("#uidfeedback");
		if(data=="ok") {
			x.addClass("has-success");
			y.addClass("fa-check");
			x.removeClass("has-error");
			y.removeClass("fa-times");
		} else {
			x.addClass("has-error");
			y.addClass("fa-times");
			x.removeClass("has-success");
			y.removeClass("fa-check");
		}
	});
}
function chkPW(prefix) {
	var pw1=document.getElementById(prefix+"Pw1").value;
	var pw2=document.getElementById(prefix+"Pw2").value;
	if(pw1==pw2 || pw1.length==0 || pw2.length==0) {
		$("#"+prefix+"feedback1").removeClass("fa-times");
		$("#"+prefix+"feedback2").removeClass("fa-times");
		return true;
	} else {
		$("#"+prefix+"feedback1").addClass("fa-times");
		$("#"+prefix+"feedback2").addClass("fa-times");
		return false;
	}
}
function chkAll(chk) {
	$("[name=chk]").each(function(){
		$(this).prop("checked",chk.checked);
	});
	chkAny();
}
function chkAny() {
	var anychk=false;
	$("[name=chk]").each(function(){
		anychk |= $(this).prop("checked");
	});
	if(anychk) {
		$("#btnBanAll").removeClass("disabled");
		$("#btnEnaAll").removeClass("disabled");
		$("#btnDelAll").removeClass("disabled");
		$("#btnLongResr").removeClass("disabled");
	} else {
		$("#btnBanAll").addClass("disabled");
		$("#btnEnaAll").addClass("disabled");
		$("#btnDelAll").addClass("disabled");
		$("#btnLongResr").addClass("disabled");
	}
}
function doSearch(target) {
	var searchText=target?target:document.getElementById("searchText").value;
	listAjax("list,"+searchText);
}
function createListTable(data) {
	var table=document.createElement("table");
	document.getElementById("list").appendChild(table);
	table.className="table table-bordered table-striped table-condensed";
	var tr=table.insertRow(0);
	var th=["","帳號","班級座號","姓名","違規","權限","功能"];
	var td=[];
	for(i=0;i<th.length;i++) {
		td[i]=tr.insertCell(i);
		td[i].innerHTML=th[i];
	}
	td[6].style.minWidth="120px";
	td[6].style.width="50%";
	var chkall=document.createElement("input");
	chkall.setAttribute("type","checkbox");
	chkall.setAttribute("onchange","chkAll(this);");
	td[0].appendChild(chkall);

	var div,chk,z,a=[],s=[],t=["啟用","停用","刪除","編輯"];
	for(i in data) {
		x=data[i];
		tr=table.insertRow(-1);
		tr.id="tr"+x.uid;
		z=["",x.uid,x.cln,x.name,x.penalty,x.auth,""];
		for(i=0;i<td.length;i++) {
			td[i]=tr.insertCell(i);
			td[i].innerHTML=z[i];
		}

		div=document.createElement("div");
		div.className="btn-group btn-group-justified";
		div.setAttribute("role","group");
		for(j=0;j<t.length;j++) {
			a[j]=document.createElement("a");
			s[j]=document.createElement("span");
			s[j].className="tabtext";
			s[j].innerHTML=t[j];
			a[j].appendChild(s[j]);
			div.appendChild(a[j]);
		}
		a[0].className="btn btn-primary fa fa-key";
		a[0].setAttribute("onclick","enable('"+x.uid+"');");
		a[1].className="btn btn-warning fa fa-ban";
		a[1].setAttribute("onclick","ban('"+x.uid+"');");
		a[2].className="btn btn-danger fa fa-user-times";
		a[2].setAttribute("onclick","del('"+x.uid+"');");
		a[3].className="btn btn-success fa fa-pencil-square-o";
		a[3].setAttribute("onclick","edit('"+x.uid+"');");
		if(x.self) {
			a[0].className+=" disabled";
			a[1].className+=" disabled";
			a[2].className+=" disabled";
		}
		if(x.disable) {
			a[1].style.display="none";
		} else {
			a[0].style.display="none";
		}
		chk=document.createElement("input");
		chk.setAttribute("type","checkbox");
		chk.setAttribute("name","chk");
		chk.setAttribute("value",x.uid);
		chk.setAttribute("onchange","chkAny();");
		td[0].appendChild(chk);
		td[6].appendChild(div);
	}
}
function listAjax(opt) {
	$.post("ajaxAdmin.php",{cmd:"listUser",list:opt},function(data,status){
		if(status=="success") {
			$("#list").html("");
			var d=JSON.parse(data);
			if (d.length == 0) {
				$("#list").html("找不到結果。");
			} else {
				var a=[],s=[],t=["停用勾選","啟用勾選","刪除勾選","長期訂位"],id=["btnBanAll","btnEnaAll","btnDelAll","btnLongResr"];
				for(j=0;j<t.length;j++) {
					a[j]=document.createElement("a");
					a[j].id=id[j];
					s[j]=document.createElement("span");
					s[j].innerHTML=t[j];
					a[j].appendChild(s[j]);
					document.getElementById("list").appendChild(a[j]);
				}
				a[0].className="btn btn-warning fa fa-ban disabled";
				a[0].setAttribute("onclick","ban();");
				a[1].className="btn btn-primary fa fa-key disabled";
				a[1].setAttribute("onclick","enable();");
				a[2].className="btn btn-danger fa fa-user-times disabled";
				a[2].setAttribute("onclick","del();");
				a[3].className="btn btn-success fa fa-calendar-check-o disabled";
				a[3].setAttribute("onclick","longResr();");
				createListTable(d);
			}
			$("#accountTab a[href='#list']").tab("show");
		}
	});
}
function addUser() {
	var frm=$("#addModal form");
	frm.submit(function(e){
		if(!chkPW('add')) return false;
		e.preventDefault();
		$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
			success: function(data) {
				var uid=$("#uid").val();
				$("#addModal").modal("hide");
				doSearch(uid);
			},
			error: function() {
				alert("註冊失敗");
			},
			data:{cmd:"addUser",data:frm.serialize()}
		});
	});
}
function editUser() {
	var frm=$("#editForm");
	frm.submit(function(e){
		if(!chkPW('edit')) return false;
		e.preventDefault();
		$.ajax({url:"ajaxAdmin.php",type:"POST",cache:false,
			success: function(data) {
				$("#editModal").modal("hide");
			},
			error: function() {
				alert("修改失敗");
			},
			data:{cmd:"editUser",data:frm.serialize()}
		});
	});
}
function progress() {
	var n = parseInt($("#progbar").text()) + 1;
	$("#progbar").width(n + "%");
	$("#progbar").text(n + "%");
	if(n==40) {
		clearInterval(timer);
		timer=setInterval(progress,1000);
	} else if (n==80) {
		clearInterval(timer);
		timer=setInterval(progress,2000);
	} else if (n==99) {
		clearInterval(timer);
	}
}
function addExcel() {
	var frm=document.getElementById("frmExcel");
	var file=document.getElementById("myExcel").files[0];
	var frmdata = new FormData(frm);
	var reader = new FileReader();
	reader.readAsDataURL(file);
	reader.onloadend=function(e) {
		frmdata.append("cmd", "addExcel");
		frmdata.append("data", reader.result);
		$.ajax({url:"ajaxAdmin.php",type:"POST",
			processData:false,contentType:false,cache:false,
			enctype: 'multipart/form-data',
			data:frmdata,
			beforeSend: function() {
				frm.style.display="none";
				$("#btnExcel").addClass("hidden");
				$("#addResult").removeClass("hidden");
				timer=setInterval(progress,500);
			},
			success: function(data) {
				clearInterval(timer);
				$("#progbar").width("100%");$("#progbar").text("100%");
				setTimeout(function(){$("#addResult").html(data);},1000);
			}
		});
	};
}
function ban(uid) {
	var uidArray=[];
	if(uid==undefined) {
		$("[name=chk]").each(function(){
			if($(this).prop("checked")) {
				uidArray.push($(this).val());
			}
		});
	} else {
		uidArray=[uid];
	}
	$.post("ajaxAdmin.php",{cmd:"ban",uid:uidArray},function(data,status){
		if(status=="success") {
			for(i in uidArray) {
				id="#tr" + uidArray[i];
				$(id+" a").css("display","");
				$(id+" a:eq(1)").css("display","none");
			}
		}
	});
}
function enable(uid) {
	var uidArray=[];
	if(uid==undefined) {
		$("[name=chk]").each(function(){
			if($(this).prop("checked")) {
				uidArray.push($(this).val());
			}
		});
	} else {
		uidArray=[uid];
	}
	$.post("ajaxAdmin.php",{cmd:"enable",uid:uidArray},function(data,status){
		if(status=="success") {
			for(i in uidArray) {
				id="#tr" + uidArray[i];
				$(id+" a").css("display","");
				$(id+" a:eq(0)").css("display","none");
			}
		}
	});
}
function del(uid) {
	var uidArray=[];
	if(uid==undefined) {
		$("[name=chk]").each(function(){
			if($(this).prop("checked")) {
				uidArray.push($(this).val());
			}
		});
	} else {
		uidArray=[uid];
	}
	if(confirm("確定要刪除 "+uidArray.join()+" 嗎？") == false) return false;
	$.post("ajaxAdmin.php",{cmd:"del",uid:uidArray},function(data,status){
		if(status=="success") {
			for(i in uidArray) {
				id="#tr" + uidArray[i];
				$(id).remove();
			}
		}
	});
}
function edit(uid) {
	$.post("ajaxAdmin.php",{cmd:"edit",uid:uid},function(data,status){
			if(status=="success") {
				var user=JSON.parse(data);
				$("#userid").text(user.user_id);
				$("#editUid").val(user.user_id);
				$("#editCls").val(user.class);
				$("#editNum").val(user.num);
				$("#editName").val(user.name);
				$("#editPoint").val(user.penalty);
				$("#editIDN").val(user.idNum);
				$("#editSexM").prop("checked",user.gender=="男");
				$("#editSexF").prop("checked",user.gender=="女");
				$("#editAuth"+user.auth).prop("checked",true);
				$("#editDis").prop("checked",user.disable);
				$("#editDisDate").prop("disabled",!user.disable);
				$("#editDisDate").prop("required",user.disable);
				if(user.disable) {
					$("#editDisDate").val(user.disDate);
				}
				$("#editPw1").val("");
				$("#editPw2").val("");
				$("input:radio").parent().removeClass("active");
				$("input:radio:checked").parent().addClass("active");
				$("#editModal").modal("show");
			}
	});
}
function disChg() {
	var chk=$("#editDis").prop("checked");
	$("#editDisDate").prop("required",chk);
	$("#editDisDate").prop("disabled",!chk);
}
function longResr() {
	var form=$('<form></form>');
	form.attr("method","post");
	form.attr("action","longReserve.php");
	$("input[name=chk]:checked").each(function(){
		var clsno=$(this).parent().next().next().text();
		var field = $('<input>');
		field.attr("type","hidden");
		field.attr("name","uid[]");
		field.attr("value",clsno);
		form.append(field);
	});
	$(form).appendTo('body').submit();
}
$(document).ready(function(){
	$("#searchAccount").submit(function(e){
		e.preventDefault();
		doSearch();
	});
});
