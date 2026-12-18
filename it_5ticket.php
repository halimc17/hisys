<?php
## Setup Ticket per PT : aktif, email notifikasi, dan penangan. Dipakai oleh lib/ticketlib.php
require_once('master_validation.php');
include('lib/nangkoelib.php');
include_once('lib/zLib.php');
include_once('lib/ticketlib.php');
echo open_body();
require_once('lib/zSelect2.php');
include('master_mainMenu.php');
?>
<script language=javascript src='js/zSelect2.js?ver=1'></script>
<script language=javascript src='js/it_5ticket.js?v=<?php echo time(); ?>'></script>
<?php
OPEN_BOX('','<span class=judul>'.getMenu('it_5ticket').'</span><br>');

if(!bolehSetupTicket()){
	echo "Anda tidak memiliki akses ke menu ini.";
	CLOSE_BOX();
	echo close_body();
	exit;
}

$optpt="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
$res = fetchdata("select kodeorganisasi,namaorganisasi from ".$dbname.".organisasi where tipe='PT' order by kodeorganisasi asc");
foreach($res as $bar){
	$optpt.="<option value='".htmlspecialchars($bar['kodeorganisasi'],ENT_QUOTES)."'>".htmlspecialchars($bar['kodeorganisasi']." - ".$bar['namaorganisasi'])."</option>";
}

$optpic="";
$res = fetchdata("select a.namauser,b.namakaryawan from ".$dbname.".user a left join ".$dbname.".datakaryawan b on a.karyawanid=b.karyawanid where a.status='1' order by a.namauser asc");
foreach($res as $bar){
	$optpic.="<option value='".htmlspecialchars($bar['namauser'],ENT_QUOTES)."'>".htmlspecialchars($bar['namauser'].($bar['namakaryawan']!='' ? " - ".$bar['namakaryawan'] : ""))."</option>";
}

echo"<fieldset style='width:620px;'>
	<legend>".$_SESSION['lang']['form']."</legend>
	<table border=0 cellpadding=1 cellspacing=1>
		<tr>
			<td>PT</td><td>:</td>
			<td><select class=select2 id=kodept style=\"width:420px;\">".$optpt."</select></td>
		</tr>
		<tr>
			<td>Status</td><td>:</td>
			<td><select class=select2 id=aktif style=\"width:420px;\"><option value='1'>Aktif</option><option value='0'>Tidak Aktif</option></select></td>
		</tr>
		<tr>
			<td>Email Notifikasi</td><td>:</td>
			<td><input type=text id=email class=myinputtext maxlength=250 style=\"width:414px;\" placeholder='Lebih dari satu dipisah koma'></td>
		</tr>
		<tr>
			<td>Penangan (PIC)</td><td>:</td>
			<td><select class=select2 id=pic multiple style=\"width:420px;\">".$optpic."</select></td>
		</tr>
		<tr>
			<td></td><td></td>
			<td><input type=hidden id=method value='insert'>
				<button class=mybutton onclick=simpan()>".$_SESSION['lang']['save']."</button>
				<button class=mybutton onclick=batal()>".$_SESSION['lang']['cancel']."</button></td>
		</tr>
	</table>
</fieldset>";
CLOSE_BOX();

OPEN_BOX();
echo"<fieldset>
	<legend>".$_SESSION['lang']['list']."</legend>
	<div id=container></div><script>loaddata()</script>
</fieldset>";
CLOSE_BOX();
echo close_body();
?>