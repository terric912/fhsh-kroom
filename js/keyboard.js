(function($){
	var myKeyboard = function(jq) {
		var elem=$(jq);
		var _this=this;
		var _KB=$("<div class='keyboard row'>");
		var is_hidden=true;
		var _keys=[
{d:'`',u:'~'},{d:'1',u:'!'},{d:'2',u:'@'},{d:'3',u:'#'},{d:'4',u:'$'},{d:'5',u:'%'},{d:'6',u:'^'},{d:'7',u:'&'},{d:'8',u:'*'},{d:'9',u:'('},{d:'0',u:')'},
{d:'-',u:'_'},{d:'=',u:'+'},{d:'BS',u:'&larr;'},{d:''},
{d:'q',u:'Q'},{d:'w',u:'W'},{d:'e',u:'E'},{d:'r',u:'R'},{d:'t',u:'T'},{d:'y',u:'Y'},{d:'u',u:'U'},{d:'i',u:'I'},{d:'o',u:'O'},{d:'p',u:'P'},
{d:'[',u:'{'},{d:']',u:'}'},{d:'\\',u:'|'},{d:''},
{d:'a',u:'A'},{d:'s',u:'S'},{d:'d',u:'D'},{d:'f',u:'F'},{d:'g',u:'G'},{d:'h',u:'H'},{d:'j',u:'J'},{d:'k',u:'K'},{d:'l',u:'L'},
{d:';',u:':'},{d:"'",u:'&quot;'},{d:'SH',u:'&DoubleUpArrow;'},{d:''},
{d:'z',u:'Z'},{d:'x',u:'X'},{d:'c',u:'C'},{d:'v',u:'V'},{d:'b',u:'B'},{d:'n',u:'N'},{d:'m',u:'M'},
{d:',',u:'<'},{d:'.',u:'>'},{d:'/',u:'?'},{d:'SP',u:'SPACE'}];

		//Private functions
		_init=function() {
			$("body").append(_KB);
			_setup();
			if(is_hidden) _KB.hide();
		};
		_setup=function() {
			var keys=[];
			$.each(_keys,function(key,val){
				if(val.d.length == 0){
					keys.push('<br>');
				} else if(val.d.length == 1){
					keys.push('<button class="btn btn-default CH" data-up="'+val.u+'" data-down="'+val.d+'">'+val.d+'</button>');
				} else {
					keys.push('<button class="btn btn-primary '+val.d+'" >'+val.u+'</button>');
				}
			});
			_KB.append(keys.join(''));
			_KB.append($("<div id='kb-switch'>").append($("<a class='btn btn-sm btn-danger' onclick='KB.hideKB();'>").text("關閉鍵盤")));
			_draw()
		};
		_draw=function() {
			var SH=false,CL=false;
			$('div.keyboard').find('button').click(function(){
				var $this = $(this);
				if ($this.hasClass('BS')) {
					_delete('BS');
					return;
				}
				if ($this.hasClass('DE')) {
					_delete('DE');
					return;
				}
				if ($this.hasClass('SH')) {
					SH=!SH; $this.toggleClass('active');
					$("button.CH").each(function(){$(this).text((SH)?$(this).data("up"):$(this).data("down"));});
					return;
				}
				ch=$(this).text();
				if (SH) {
					SH=false; $('.SH').removeClass('active');
					$("button.CH").each(function(){$(this).text($(this).data("down"));});
				}
				if ($this.hasClass('SP')){
					_delete('CH', ' ');
					return;
				}
				if ($this.hasClass('CH')){
					_delete('CH', ch);
					return;
				}
            });
			elem.focus();
		};
		_delete=function(act,ch) {
			_ss = elem.prop("selectionStart");
			_se = elem.prop("selectionEnd");
			len=elem.val().length;
			arr=elem.val().split('');
			switch(act) {
			case 'BS':
				if (_ss > 0){
					if (_se - _ss == 0) {
						arr.splice(_ss - 1, 1);
						_ss -= 1;
					} else if (_se - _ss > 0) {
						arr.splice(_ss, _se - _ss);
					} else return false;
				}
				break;
			case 'DE':
				if (_ss < len){
					if (_se - _ss == 0) {
						arr.splice(_ss, 1);
					} else if (_se - _ss > 0) {
						arr.splice(_ss, _se - _ss);
					} else return false;
					this._ss = _ss;
				}
				break;
			default:
				if(_se < len) {
					array_1 = arr.slice(0,_ss).concat(ch);
					array_2 = arr.slice(_se,len);
					arr = array_1.concat(array_2);
					_ss += 1;
				}
				if(_se == len){
					arr.push(ch);
					_ss = arr.length;
				}
				break;
			}
			elem.val(arr.join(""));
			elem.prop("selectionStart", _ss);
			elem.prop("selectionEnd", _ss);
			elem.focus();
			return true;
		}
		//Public functions
		_this.init=function() { _init(); };
		_this.showKB=function(elm) {
			elem=$(elm);
			_KB.fadeIn();
			$("div#kb-switch").show();
		};
		_this.hideKB=function() {
			_KB.fadeOut();
			$("div#kb-switch").hide();
		};
	};
	$.fn.keyboard=function(opt){
		var _jq=$(this);
		if(_jq.data("_keyboard")) return;
		var _myKB=new myKeyboard();
		_myKB.init();
		_jq.data("_keyboard",_myKB);
		return _myKB;
	};
})(jQuery);
