<?php
//@Copy nangkoelframework
// ----- ind -----
require_once('master_validation.php');
include('lib/nangkoelib.php');
include_once('lib/zLib.php');
echo open_body();
include('master_mainMenu.php');
?>
<script language=javascript src=js/zTools.js></script>
<script language=javascript src=js/zReport.js></script>
<script language=javascript1.2 src='js/bgt_prosuksi_kebun.js?v=<?php echo time(); ?>'></script>

<?php
$optOrg="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
$optws="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
//tutup=0
$optthnttp="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
$optorgclose="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
//untuk lokasi tugas
$lokasitugas=$_SESSION['empl']['lokasitugas'];

OPEN_BOX('','<span class=judul>'.strtoupper('BUDGET '.$_SESSION['lang']['produksikebun']).'</span>');
echo"<br /><fieldset style='float:left;'>
<legend>".$_SESSION['lang']['entryForm']."</legend> 
<table border=0 cellpadding=1 cellspacing=1>
	<tr><td>".$_SESSION['lang']['budgetyear']."</td><td width=7>:</td><td><input type=text class=myinputtextnumber id=thnbudget name=thnbudget onkeypress=\"return angka_doang(event);\" style=\"width:125px;\" maxlength=4 onblur='getKodeblok(0,0,0)'></td></tr>
	<tr><td>".$_SESSION['lang']['blok']."</td><td>:</td><td><select id=kdblok name=kdblok  onchange=ambil_pokok(0,0) style=\"width:128px;\">".$optOrg."</select>&nbsp;<img id='kdblok' onclick=z.elSearch('kdblok',event) class='resicon' src='images/skyblue/zoom.png' style='position:relative;top:2px;'>
	</td></tr>
	<tr><td>".$_SESSION['lang']['pkkproduktif']." </td><td>:</td><td><input type=text class=myinputtextnumber id=pokprod name=pokprod  style=\"width:125px;\" readyonly onblur=jumlahkan('a') disabled></td></tr>
	<tr><td>".$_SESSION['lang']['bjr']."</td><td>:</td><td><input type=text class=myinputtextnumber disabled id=bjr name=bjr onkeypress=\"return angka_doang(event);\" style=\"width:125px;\" readyonly onkeyup=jumlahkan('a')></td></tr>
	<tr><td>".$_SESSION['lang']['jenjangpokoktahun']."</td><td>:</td><td><input type=text class=myinputtextnumber id=jjg name=jjg onkeypress=\"return angka_doang(event);\" onkeyup=jumlahkan('a') style=\"width:125px;\" readyonly  ></td></tr>
	<tr><td>".$_SESSION['lang']['luasareal']."</td><td>:</td><td><input type=text class=myinputtextnumber id=luas name=luas style=\"width:125px;\" disabled ></td></tr>
	<tr><td>".$_SESSION['lang']['total']." (Jjg)</td><td>:</td><td><input onkeyup=jumlahkan('b') type=text class=myinputtextnumber id=total name=total onkeypress=\"return angka_doang(event);\" style=\"width:125px;\"  ></td></tr>
	<tr><td>".$_SESSION['lang']['total']." (Kg)</td><td>:</td><td><input onkeyup=jumlahkan('b') type=text class=myinputtextnumber id=totalKg name=totalKg onkeypress=\"return angka_doang(event);\" style=\"width:125px;\" ></td></tr>

	<tr><td colspan=4 align=right><div id=tmblSave>
			<button onclick=saveHead() class=mybutton name=saveDt id=saveDt>".$_SESSION['lang']['save']."</button>	 
			<button class=mybutton onclick=batal() name=btl id=btl>".$_SESSION['lang']['cancel']."</button>
			<button class=mybutton onclick=reloadframe() >Refresh</button>
			
			</div></td></tr>
</table></fieldset><input type=hidden id=method value=saveData />";


echo"<fieldset  style='float:left'><legend>".$_SESSION['lang']['tutup']."</legend>
    <table>
		<tr><td>".$_SESSION['lang']['budgetyear']."</td><td>:</td><td><select id=thnttp style='widht:150px'>".$optthnttp."</select></td></tr>
		<tr><td>".$_SESSION['lang']['unit']."</td><td>:</td><td><select id=lkstgs style='widht:150px'>".$optorgclose."</select></td></tr>";
echo"<tr><td colspan=3><button class=\"mybutton\"  id=\"saveData\" onclick='closeBudget()'>".$_SESSION['lang']['tutup']."</button></td></tr></table></fieldset>";

//##### untuk form cari #####

$arrBln=array("1"=>"Jan","2"=>"Feb","3"=>"Mar","4"=>"Apr","5"=>"Mei","6"=>"Jun","7"=>"Jul","8"=>"Aug","9"=>"Sep","10"=>"Okt","11"=>"Nov","12"=>"Des");
$tot=count($arrBln);

echo "<div id='printContainer'></div>";
CLOSE_BOX();

OPEN_BOX();

$optTahunBudgetHeader="<option value=''>".$_SESSION['lang']['all']."</option>";
$optKodeBlokHeader="<option value=''>".$_SESSION['lang']['all']."</option>";
echo"<fieldset><legend><b>".$_SESSION['lang']['list']."</b></legend>";
echo"<table><tr>";
echo"<td>".$_SESSION['lang']['budgetyear']."</td><td>: <select id='thnbudgetHeader' style='width:150px;' onchange='ubah_list()'>".$optTahunBudgetHeader."</select></td></tr>";
echo"<td>".$_SESSION['lang']['kodeblok']."</td><td>: <select id='kodeblokHeader' style='width:150px;' onchange='ubah_list()'>".$optKodeBlokHeader."</select></td></tr>";
echo"</tr></table><hr>";
echo"<div id='contain'>";
echo"<script>loadData()</script></div>";
echo"</fieldset>";
CLOSE_BOX();
include_once('lib/bgtKunciPpp.php'); echo bgt_ppp_sembunyi();
close_body();
?>