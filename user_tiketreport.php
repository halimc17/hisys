<?
require_once('master_validation.php');
require_once('lib/nangkoelib.php');
require_once ('config/connection.php');
require_once('lib/zLib.php');
echo open_body();
require_once('master_mainMenu.php');
require_once('lib/zDatatables.php');
require_once('lib/zSelect2Lite.php');
require_once('lib/ticketlib.php');

OPEN_BOX('','<span class=judul>'.getMenu('user_tiketreport').'</span><br>');

$s="select id, caption, caption2, caption3 from ".$dbname.".menu where action='user_tiketreport'";
$r=fetchdata($s);
$idmenu = $r[0]['id'];

//<script language="javascript" src="js/zSelect2.js?ver=4.9"></script>
?>
<script language=javascript src='js/option.js?v=<?php echo time(); ?>'></script>
<script>
	$(document).ready(function() {
		$('.select2.help').select2({
			dropdownAutoWidth:false
		});
	});
	function loaddataticketsupport999999999(idmenu,curentpage) {
		//cari= trim(document.getElementById('cari').value);

		param = 'method=loaddata';
		param += paramFilterTicket();
		//param += '&cari=' + cari;
		tujuan = 'user_tiketreport_slave.php';
		post_response_text(tujuan, param, respog);

		function respog() {
			if (con.readyState == 4) {
				if (con.status == 200) {
					busy_off();
					if (!isTicketResponse(con.responseText)) {
						alert(con.responseText);
					} else {
						document.getElementById('outputticketsupport999999999').innerHTML = con.responseText;
						$(document).ready(function() {
							var table = $('#mytable').DataTable({
								// supaya tidak ada overflow horisontal
								//responsive: true,
								// fixedColumns:   {
									// leftColumns: 1,
									// rightColumns: 2
								// },
								ordering: false,
								fixedHeader: true,
								// pake paging atau tidak
								paging: true,
								// columnDefs: [
									// {"className": "dt-body-nowrap", "targets": [0,1,2,3,4,5,6,7,8,9,10,11,12,13]}
								// ],
								// drag kolom
								//colReorder: true,
								// jumlah per page
								"iDisplayLength": 10,
								// tinggi / height
								scrollY: '65vh',
								scrollX: true,
								scrollCollapse: true,
								dom: 'Blfrtip',
								//select: true,
								
								language: {
									searchBuilder: {
										title: 'Filter',
										button: 'Filter'
									}
								},
								buttons: ['searchBuilder', 'excel', 'print',{
										text: 'New',
										action: function () {
											tambahreporthelppopup(idmenu);
										}
									}
								]
							});
							
							//double click untuk freeze column
							$(table.table().container()).on('dblclick', 'td', function () {
								var row = table.column(this);
									new $.fn.dataTable.FixedColumns(table, {
											leftColumns: row.index()+1
											//   rightColumns: 1
										}); 
								//console.log('Row Index = ' + row.index());
							});
							
							//right click untuk freeze column
							$(table.table().container()).on('dblclick', 'th', function () {
								var row = table.column(this);
									new $.fn.dataTable.FixedColumns(table, {
											leftColumns: row.index()+1
										}); 
								//console.log('Row Index = ' + row.index());
							});
						} );
						$('select[name*="mytable_length"]').attr("style", "height:30px;");
						$(document).ready(function() {
							$('.select2.help').select2({
								dropdownAutoWidth:true
							});
						});
						
						if(curentpage>0){						
							var table = $('#mytable').DataTable();
								table.page(parseFloat(curentpage)).draw( false );
						}
					}
				} else {
					busy_off();
					error_catch(con.status);
				}
			}
		}
	}
	
	// filter Ticket Report
	function paramFilterTicket(){
		var p = '';
		['tgldari','tglsampai','fpt','fstatus','fjenis','fprioritas'].forEach(function(id){
			var el = document.getElementById(id);
			if(el){ p += '&' + id + '=' + encodeURIComponent(el.value); }
		});
		return p;
	}
	function tampilkanTicket(){
		var dari = document.getElementById('tgldari').value, sampai = document.getElementById('tglsampai').value;
		var iso = function(t){ return t.substr(6,4)+t.substr(3,2)+t.substr(0,2); };
		if(dari!='' && sampai!='' && iso(dari)>iso(sampai)){
			alertify.alert('Tanggal dari lebih besar dari tanggal sampai.'); return;
		}
		loaddataticketsupport999999999(document.getElementById('tempidmenusupport999999999').value);
	}
	function filterStatusTicket(kode){
		$('#fstatus').val(kode).trigger('change.select2');
		tampilkanTicket();
	}
	function resetFilterTicket(){
		document.getElementById('tgldari').value='';
		document.getElementById('tglsampai').value='';
		$('#fpt,#fstatus,#fjenis,#fprioritas').val('').trigger('change.select2');
		tampilkanTicket();
	}

	window.onload=setInterval(function(){
		var table = $('#mytable').DataTable();
		var info = table.page.info();
		var curentpage = info.page;
		loaddataticketsupport999999999(idmenu,curentpage)
	},60000);
</script>
<?
## Filter Ticket Report
$optpt="<option value=''>Semua</option>";
foreach(ptDitanganiTicket() as $pt){
	$optpt.="<option value='".htmlspecialchars($pt,ENT_QUOTES)."'>".htmlspecialchars($pt)."</option>";
}
$optstatus="<option value=''>Semua</option>";
foreach(['terbuka'=>'Belum Solved','menunggu'=>'Menunggu','proses'=>'Dalam Proses','selesai'=>'Selesai oleh IT','solved'=>'Solved','tolak'=>'Ditolak','terlambat'=>'Terlalu Lama'] as $k=>$v){
	$optstatus.="<option value='".$k."'>".$v."</option>";
}
$optjenis="<option value=''>Semua</option>";
foreach(['0'=>'Perubahan','1'=>'Saran','2'=>'Bugs','3'=>'Pengecekan','4'=>'Support','5'=>'Unposting'] as $k=>$v){
	$optjenis.="<option value='".$k."'>".$v."</option>";
}
$optprioritas="<option value=''>Semua</option>";
foreach(TICKET_PRIORITAS as $k=>$v){
	$optprioritas.="<option value='".$k."'>".$v."</option>";
}
echo "<fieldset style='margin-top:6px;'><legend>Filter</legend>
	<table cellpadding=2 cellspacing=1 border=0><tr>
		<td>Tanggal</td><td>:</td>
		<td nowrap><input type=text class=myinputtext id=tgldari readonly onmousemove='setCalendar(this.id)' onkeypress='return false;' style='width:85px;' placeholder='dari'> s/d
			<input type=text class=myinputtext id=tglsampai readonly onmousemove='setCalendar(this.id)' onkeypress='return false;' style='width:85px;' placeholder='sampai'></td>".
		(count(ptDitanganiTicket())>0 ? "<td>&nbsp;PT</td><td>:</td><td><select class='select2 help' id=fpt style='width:90px;'>".$optpt."</select></td>" : "")."
		<td>&nbsp;Status</td><td>:</td><td><select class='select2 help' id=fstatus style='width:150px;'>".$optstatus."</select></td>
		<td>&nbsp;Jenis</td><td>:</td><td><select class='select2 help' id=fjenis style='width:110px;'>".$optjenis."</select></td>
		<td>&nbsp;Prioritas</td><td>:</td><td><select class='select2 help' id=fprioritas style='width:100px;'>".$optprioritas."</select></td>
		</tr><tr><td colspan=3></td><td colspan=12><button class=mybutton onclick=tampilkanTicket()>Tampilkan</button><button class=mybutton onclick=resetFilterTicket()>Reset</button></td>
	</tr></table></fieldset>";
CLOSE_BOX();
OPEN_BOX();
echo"<input style=display:none; id='tempidmenusupport999999999' value=".$idmenu.">";
echo"<div id='outputticketsupport999999999' style=min-height:80vh><script>loaddataticketsupport999999999(".$idmenu.")</script></div>";
CLOSE_BOX();
echo close_body();
?>

<script type="text/javascript">
	idmenu = document.getElementById('tempidmenusupport999999999').value;
	setInterval( function () {
		loaddataticketsupport999999999(idmenu);
	}, 600000); // reload per 10 menit
</script>