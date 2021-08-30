function parseJwt(token,parsed) {
    var base64Url=token.split('.')[1];
    var base64=base64Url.replace(/-/g,'+').replace(/_/g,'/');
    var payload=decodeURIComponent(atob(base64).split('').map(function(c){return '%'+('00'+c.charCodeAt(0).toString(16)).slice(-2);}).join(''));
    return parsed?JSON.parse(payload):payload;
}
function signIn(resp) {
    user=parseJwt(resp.credential,0);
    $.ajax({url:"ajaxAction.php",type:"POST",cache:false,async:false,
        data:{cmd:"login", data:user},
        success: function(data) {
            if(data.length>0) alert(data);
            else location.reload();
        }
    });
}
function signOut() {
    $.ajax({url:"ajaxAction.php",type:"POST",cache:false,async:false,
        data:{cmd:"logout"},
        success: function(data) {
            google.accounts.id.revoke(data,done=>{console.log(done.error);});
            location.reload();
        }
    });
}
