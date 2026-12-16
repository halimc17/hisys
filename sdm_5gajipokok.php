<?
require_once('master_validation.php');
include('lib/nangkoelib.php');
include('lib/zLib.php');
include('lib/zFunction.php');
echo open_body();
require_once('master_mainMenu.php');
require_once('lib/zSelect2.php');

?>
<script language=javascript src='js/zMaster.js'></script>
<script language=javascript src='js/zTools.js'></script>
<script language="javascript" src="js/zSelect2.js?ver=1"></script>
<script language=javascript1.2 src='js/sdm_5gajipokok.js?v=<?php echo time(); ?>'></script>
<?



$optTipe = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
$optkmpn = "<option value=''>" . $_SESSION['lang']['all'] . "</option>";
$optkary = "<option value=''>" . $_SESSION['lang']['all'] . "</option>";
$sTp = "select id,name from " . $dbname . ".sdm_ho_component where type='basic' order by id asc";
$qTp = $owlPDO->query($sTp) or die(print " Gagal: " . PDOException::getMessage());
$qTp->setFetchMode(PDO::FETCH_ASSOC);
while ($rTp = $qTp->fetch()) {
	$optTipe .= "<option value='" . $rTp['id'] . "'>" . $rTp['name'] . "</option>";
	$optkmpn .= "<option value='" . $rTp['id'] . "'>" . $rTp['name'] . "</option>";
}

$optTipe2 = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";

#jabatan
$optJbtn = $optGol = "<option value=''>" . $_SESSION['lang']['all'] . "</option>";
$sjbtn = "select * from " . $dbname . ".sdm_5jabatan where 
        lower(namajabatan) not like '%manager%'  and lower(namajabatan) not like '%head%' and lower(namajabatan) not like '%komisaris%'
        and lower(namajabatan) not like '%asisten%' and lower(namajabatan) not like '%Direktur%' and lower(namajabatan) not like '%senior%'
        order by namajabatan asc";
$rjbtn = fetchData($sjbtn);
foreach ($rjbtn as $row => $lstJbtn) {
	$optJbtn .= "<option value='" . $lstJbtn['kodejabatan'] . "'>" . $lstJbtn['namajabatan'] . "</option>";
}

##golongan
$i = "select * from " . $dbname . ".sdm_5golongan where kodegolongan not in ('BOD')";
$n = $owlPDO->query($i) or die(print " Gagal: " . PDOException::getMessage());
$n->setFetchMode(PDO::FETCH_ASSOC);
while ($d = $n->fetch()) {
	$optGol .= "<option value='" . $d['kodegolongan'] . "'>" . $d['kodegolongan'] . " => " . $d['namagolongan'] . "</option>";
}


$i = "select * from " . $dbname . ".organisasi where 1=1 and kodeorganisasi in (" . getOrgDetail(2) . ") ";
// if($_SESSION['empl']['tipelokasitugas']=='HOLDING'){

// }else{
//     $i="select * from ".$dbname.".organisasi where induk='".$_SESSION['empl']['kodeorganisasi']."' and  tipe!='HOLDING' ";
// }

$optUnit = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
$n = $owlPDO->query($i) or die(print " Gagal: " . PDOException::getMessage());
$n->setFetchMode(PDO::FETCH_ASSOC);
while ($d = $n->fetch()) {
	$optUnit .= "<option value='" . $d['kodeorganisasi'] . "'>" . $d['kodeorganisasi'] . " - " . $d['namaorganisasi'] . "</option>";
}

$optUnit2 = "<option value=''>" . $_SESSION['lang']['all'] . "</option>";
$n = $owlPDO->query($i) or die(print " Gagal: " . PDOException::getMessage());
$n->setFetchMode(PDO::FETCH_ASSOC);
while ($d = $n->fetch()) {
	$optUnit2 .= "<option value='" . $d['kodeorganisasi'] . "'>" . $d['kodeorganisasi'] . " - " . $d['namaorganisasi'] . "</option>";
}


$optTipe3 = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
$opttpkar = "<option value=''>" . $_SESSION['lang']['all'] . "</option>";

$whrd = "";
if (trim($_SESSION['empl']['tipelokasitugas']) == 'HOLDING' || trim($_SESSION['empl']['tipelokasitugas']) == 'KANWIL') {
	$whrd = " and id not in ('0')";
} else {
	$whrd = " and id not in ('0')";
}

$sTp2 = "select distinct id,tipe from " . $dbname . ".sdm_5tipekaryawan where 1=1 " . $whrd . " and aktif='1' order by no asc";
$qTp2 = $owlPDO->query($sTp2) or die(print " Gagal: " . PDOException::getMessage());
$qTp2->setFetchMode(PDO::FETCH_ASSOC);
while ($rTp = $qTp2->fetch()) {
	$optTipe3 .= "<option value='" . $rTp['id'] . "'>" . $rTp['tipe'] . "</option>";
	$opttpkar .= "<option value='" . $rTp['id'] . "'>" . $rTp['tipe'] . "</option>";
}
$arrd = array("0" => "Per Orang/Per Person", "1" => $_SESSION['lang']['all'], "2" => "Hanya yg belum ada Gapok");
$optTipe5 = "";
foreach ($arrd as $rwdd => $lstarr) {

	$optTipe5 .= "<option value='" . $rwdd . "'>" . $lstarr . "</option>";
}

$arr = "##thn##pilInp##karyawanId##idKomponen##jmlhDt##method##tpKary##kdUnit##golongan##jabatan";


OPEN_BOX('', '<span class=judul>' . getMenu('sdm_5gajipokok') . '</span><br>');
$opttahun = "";
$currentDate = new DateTime();
$format = 'Y-m';

for ($x = 2; $x >= -10; $x--) {
	// Clone the current date to avoid modifying it
	$date = clone $currentDate;
	// Modify the date by adding/subtracting months
	$date->modify("{$x} month");

	$value = $date->format($format);

	if ($value == $currentDate->format($format)) {
		$opttahun .= "<option value='{$value}' selected>{$value}</option>";
	} else {
		$opttahun .= "<option value='{$value}'>{$value}</option>";
	}
}

#== FORM PENCARIAN ==
echo "<table>
     <tr valign=middle>
	 <td align=center style='width:100px;cursor:pointer;' onclick=add_new_data()>
		<img class=delliconBig src=images/skyblue/addbig.png title='" . $_SESSION['lang']['new'] . "'><br>" . $_SESSION['lang']['new'] . "</td>
	 <td align=center style='width:100px;cursor:pointer;' onclick=displayList()>
		<img class=delliconBig src=images/skyblue/list.png title='" . $_SESSION['lang']['list'] . "'><br>" . $_SESSION['lang']['list'] . "</td>
	 <td align=center style='width:100px;cursor:pointer;' onclick=showUploadData()>
		<img class=delliconBig src=images/skyblue/upload.png title='Upload Excel'><br>Upload Excel</td>
	 <td hidden align=center style='width:75px;cursor:pointer;' onclick=updatetrans()>
			<img class=delliconBig src=images/archive.png title='Update'><br>Update
	 </td>
	 <td>
		<fieldset><legend>" . $_SESSION['lang']['find'] . "</legend>
			<table border=0>
				<tr>
					<td>" . $_SESSION['lang']['periode'] . "</td>
					<td>
						<select class=select2 id=opttahun style='width:150px;''>" . $opttahun . "</select>
					</td>
					<td>" . $_SESSION['lang']['namakaryawan'] . "</td>
					<td>
						<input type=text style='width:145px'; class=myinputtext  id=nmKar name=nmKar  onkeypress=\"return tanpa_kutip(event);\" onkeypress=\"enterkey(event,loadData);\" style=\"width:150px;\" />
					</td>
					<td>" . $_SESSION['lang']['unitkerja'] . "</td>
					<td>
						<select class=select2  id=kdUnitCr style='width:150px;'>" . $optUnit2 . "</select>
					</td>
				</tr>
				<tr>
					<td>" . $_SESSION['lang']['tipekaryawan'] . "</td>
					<td>
						<select class=select2 id=tpKaryCr style=width:150px;>" . $opttpkar . "</select>
					</td>
					<td>" . $_SESSION['lang']['idkomponen'] . "</td>
					<td>
						<select class=select2 id=idKomponenCr style=width:150px;>" . $optkmpn . "</select>
					</td>
					<td>" . $_SESSION['lang']['kodejabatan'] . "</td>
					<td>
						<select class=select2 id=idjabatan style=width:150px;>" . $optJbtn . "</select>
					</td>
				</tr>
				<tr>
					<td></td>
					<td colspan=6>
						<button onclick=loadData() class=mybutton >" . $_SESSION['lang']['find'] . "</button>
						<button onclick=dataKeExcel(event) class=mybutton>Excel</button>  
					</td>
				</tr>
			</table>
		</fieldset>
     </tr></table>
</fieldset>";
CLOSE_BOX();


$opttahun1 = "";
$currentDate = new DateTime();
$format = 'Y-m';

for ($x = -2; $x <= 8; $x++) {
	// Clone the current date to avoid modifying it
	$date = clone $currentDate;
	// Modify the date by adding/subtracting months
	$date->modify("{$x} month");

	$value = $date->format($format);

	if ($value == $currentDate->format($format)) {
		$opttahun1 .= "<option value='{$value}' selected>{$value}</option>";
	} else {
		$opttahun1 .= "<option value='{$value}'>{$value}</option>";
	}
}

// keterangan copy beda untuk HOLDING/KANWIL dan unit
if (trim($_SESSION['empl']['tipelokasitugas']) == 'HOLDING' || trim($_SESSION['empl']['tipelokasitugas']) == 'KANWIL') {
	$infoCopy = "ID : Copy upah dari konfigurasi periode gaji tertentu ke periode tertentu";
	$idCariDl = "searchKaryawanDl1";
} else {
	$infoCopy = "Info : Copy gaji dari konfigurasi gaji periode tertentu ke periode tertentu dan data yang tidak tercopy merupakan data yang berbeda dengan data karyawan , silahkan input manual";
	$idCariDl = "searchKaryawanDl2";
}

echo "<style>
	.gp-wrap{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-start;}
	.gp-card{margin:0;padding:4px 10px 8px 10px;width:330px;max-width:100%;box-sizing:border-box;}
	.gp-card legend{font-weight:bold;}
	.gp-tbl{width:100%;table-layout:fixed;border-collapse:collapse;}
	.gp-tbl td{padding:2px 3px;vertical-align:middle;}
	.gp-tbl col.gp-c1{width:100px;}
	.gp-tbl col.gp-c2{width:8px;}
	.gp-tbl td.gp-lbl{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
	.gp-tbl select:not(.select2-hidden-accessible),.gp-tbl input.myinputtext,.gp-tbl input.myinputtextnumber{width:100% !important;box-sizing:border-box;}
	.gp-tbl .select2-container{width:100% !important;}
	.gp-tbl td.gp-ico select:not(.select2-hidden-accessible){width:calc(100% - 22px) !important;}
	.gp-tbl td.gp-ico .select2-container{width:calc(100% - 22px) !important;}
	.gp-tbl td.gp-ico .resicon{margin-left:4px;vertical-align:middle;}
	.gp-tbl td.gp-btn{padding-top:6px;}
	.gp-tbl td.gp-note{font-size:11px;color:#444;line-height:1.6;}
	.gp-hr{border:0;border-top:1px solid #9cb6d8;margin:6px 0;}
</style>";

echo "<div id=inputdata style=display:none;>";
OPEN_BOX();
echo "<div class=gp-wrap>";

#== FORM ==
echo "<fieldset class=gp-card>
	<legend><b>Form</b></legend>
	<table class=gp-tbl border=0>
	<colgroup><col class=gp-c1><col class=gp-c2><col></colgroup>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['periode'] . "</td><td>:</td>
		<td><input type=text class=myinputtextnumber id=thn name=thn style=width:145px; onkeypress=\"return angka_doang(event);\" maxlength='7' value='" . date('Y-m') . "'></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['unitkerja'] . "</td><td>:</td>
		<td><select class=select2 onchange=getKar() id=kdUnit style=width:150px;>" . $optUnit . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['tipekaryawan'] . "</td><td>:</td>
		<td><select class=select2 id=tpKary onchange=getKar() style=width:150px;>" . $optTipe3 . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['kodegolongan'] . "</td><td>:</td>
		<td><select class=select2 id=golongan onchange=getKar() style=width:150px;>" . $optGol . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['kodejabatan'] . "</td><td>:</td>
		<td class=gp-ico><select class=select2 id=jabatan onchange=getKar() style=width:150px;>" . $optJbtn . "</select><img id='jabatan' onclick=z.elSearch('jabatan',event) class='resicon' src='images/onebit_02.png'></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['pilih'] . "</td><td>:</td>
		<td><select class=select2 id=pilInp style=width:150px;>" . $optTipe5 . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['idkomponen'] . "</td><td>:</td>
		<td><select class=select2 id=idKomponen style=width:150px;>" . $optTipe . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['namakaryawan'] . "</td><td>:</td>
		<td class=gp-ico><select class=select2 id=karyawanId style=width:150px;>" . $optTipe2 . "</select><img id='karyawanId' onclick=z.elSearch('karyawanId',event) class='resicon' src='images/onebit_02.png'></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['jumlah'] . "</td><td>:</td>
		<td><input type=text class=myinputtextnumber id=jmlhDt name=jmlhDt onkeypress=\"return angka_doang(event);\" style=\"width:145px;\" maxlength='12' /><input type=hidden class=myinputtext id=karyPdf name=karyPdf></td>
	</tr>
	<tr>
		<td colspan=2></td>
		<td class=gp-btn>
			<input type=hidden value=insert id=method>
			<button class=mybutton onclick=saveFranco('sdm_slave_5gajipokok','" . $arr . "')>" . $_SESSION['lang']['save'] . "</button>
			<button class=mybutton onclick=cancelIsi()>" . $_SESSION['lang']['cancel'] . "</button>
		</td>
	</tr>
	</table>
</fieldset>";

#== COPY ==
echo "<fieldset class=gp-card>
	<legend><b>Copy</b></legend>
	<table class=gp-tbl border=0>
	<colgroup><col class=gp-c1><col class=gp-c2><col></colgroup>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['unitkerja'] . "</td><td>:</td>
		<td><select class=select2 id=kdUnit2 style=width:200px>" . $optUnit . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>" . $_SESSION['lang']['dari'] . " " . $_SESSION['lang']['periode'] . "</td><td>:</td>
		<td><select class=select2 id=tahun1 style=width:100px>" . $opttahun1 . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>Ke " . $_SESSION['lang']['periode'] . "</td><td>:</td>
		<td><select class=select2 id=tahun2 style=width:100px>" . $opttahun1 . "</select></td>
	</tr>
	<tr>
		<td colspan=2></td>
		<td class=gp-btn><button onclick=copyTahun() class=mybutton>" . $_SESSION['lang']['proses'] . "</button></td>
	</tr>
	<tr><td colspan=3><hr class=gp-hr></td></tr>
	<tr><td colspan=3 class=gp-note>" . $infoCopy . "</td></tr>
	</table>
</fieldset>";

echo "</div>";
CLOSE_BOX();
echo "</div>";

#== TEMPLATE & UPLOAD EXCEL (dibuka dari ikon Upload) ==
echo "<div id=uploadData style=display:none;>";
OPEN_BOX();
echo "<div class='gp-wrap gp-wrap2'>";
echo "<fieldset class=gp-card>
	<legend><b>Download Template Excel</b></legend>
	<table class=gp-tbl border=0>
	<colgroup><col class=gp-c1><col class=gp-c2><col></colgroup>
	<tr>
		<td class=gp-lbl>Periode</td><td>:</td>
		<td><input type=text class=myinputtextnumber id=thnDl style=width:145px; maxlength='7' value='" . date('Y-m') . "'></td>
	</tr>
	<tr>
		<td class=gp-lbl>Unit Kerja</td><td>:</td>
		<td><select class=select2 id=kdUnitDl onchange='getKarDl()' style=width:150px;>" . $optUnit . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>Tipe Karyawan</td><td>:</td>
		<td><select class=select2 id=tpKaryDl onchange='getKarDl()' style=width:150px;>" . $optTipe3 . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>Golongan</td><td>:</td>
		<td><select class=select2 id=golonganDl onchange='getKarDl()' style=width:150px;>" . $optGol . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>Jabatan</td><td>:</td>
		<td><select class=select2 id=jabatanDl onchange='getKarDl()' style=width:150px;>" . $optJbtn . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>ID Komponen</td><td>:</td>
		<td><select class=select2 id=idKomponenDl style=width:150px;>" . $optTipe . "</select></td>
	</tr>
	<tr>
		<td class=gp-lbl>Nama Karyawan</td><td>:</td>
		<td class=gp-ico><select class=select2 id=karyawanIdDl style=width:150px;>" . $optTipe2 . "</select><img id='" . $idCariDl . "' onclick=z.elSearch('karyawanIdDl',event) class='resicon' src='images/onebit_02.png'></td>
	</tr>
	<tr>
		<td colspan=2></td>
		<td class=gp-btn><button class=mybutton onclick=downloadTemplate()>Download Template</button></td>
	</tr>
	</table>
</fieldset>";
echo "<fieldset class=gp-card>
	<legend><b>Upload File Excel</b></legend>
	<table class=gp-tbl border=0>
	<colgroup><col class=gp-c1><col class=gp-c2><col></colgroup>
	<tr>
		<td class=gp-lbl>File (.xlsx)</td><td>:</td>
		<td><input type=file id=filex name=filex class=mybutton style='max-width:100%;'></td>
	</tr>
	<tr>
		<td colspan=2></td>
		<td class=gp-btn><button class=mybutton onclick=submitUpload()>Upload File</button></td>
	</tr>
	<tr><td colspan=3><hr class=gp-hr></td></tr>
	<tr>
		<td colspan=3 class=gp-note>
			<b>Format Kolom Excel:</b><br/>
			A: Periode | B: Unit Kerja | C: NIK | D: Nama Karyawan | E: Tipe Karyawan | F: Golongan | G: Jabatan | H: ID Komponen | I: Jumlah Upah
		</td>
	</tr>
	</table>
</fieldset>";
echo "</div>";
CLOSE_BOX();
echo "</div>";

$optorg = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
foreach (getOrgDetail(11) as $key => $val) {
	$induk = makeOption($dbname, 'organisasi', 'kodeorganisasi,induk', "kodeorganisasi='" . $key . "'");
	$d = $induk[$key];
	if ($d != $n) {
		$nmorg = makeOption($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi', "kodeorganisasi='" . $d . "'");
		$optorg .= "<optgroup label='" . $d . " - " . $nmorg[$d] . "'>";
	}
	$optorg .= "<option value=" . $key . ">" . $key . " - " . $val . "</option>";
	$n = $d;
	if ($d != $n) {
		$optorg .= "</optgroup>";
	}
}

$optidkmpn = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
$str = "select id,name from " . $dbname . ".sdm_ho_component where type='basic' and id='1' order by name";
$res = fetchData($str);
foreach ($res as $bar) {
	$optidkmpn .= "<option value='" . $bar['id'] . "'>" . $bar['name'] . "</option>";
}

OPEN_BOX();
echo "<div id=updatedata style=display:none;>";
echo "<fieldset style='float:left;'>
     <legend><b>Update Transaksi</b></legend>
	 <table>
	 <tr>
	    <td>" . $_SESSION['lang']['kodeorg'] . "</td>
		<td>:</td>
		<td><select class=select2 onchange=getperiode('kodeorg') id=kodeorg style=width:150px;>" . $optorg . "</select></td>
		
		<td>" . $_SESSION['lang']['periode'] . " " . $_SESSION['lang']['transaksi'] . "</td>
		<td>:</td>
		<td><select class=select2 id=periode style=width:150px;></select></td>
	 </tr>
	 <tr>
		<td>Periode Upah</td>
		<td>:</td>
		<td><select class=select2 id=tahun style=width:150px;>" . $opttahun . "</select></td>
	 
		<td>" . $_SESSION['lang']['tipekaryawan'] . " </td>
		<td>:</td>
	    <td><select class=select2 id=tipekary onchange=getperiode('tipekary') style=width:150px;>" . $optTipe3 . "</select></td>
	</tr>	
	<tr>
	   <td>" . $_SESSION['lang']['idkomponen'] . " </td><td>:</td>
	    <td><select class=select2 id=idkomponen  style=width:150px;>" . $optidkmpn . "</select></td>

	
	   <td>" . $_SESSION['lang']['namakaryawan'] . " </td><td>:</td>
	    <td><select class=select2 id=namakaryawan  style=width:150px;>" . $optkary . "</select>
			<img id='namakaryawan' onclick=z.elSearch('namakaryawan',event) class='zImgBtn' src='images/skyblue/zoom.png' style='position:relative;top:3px;left:3px;'>
		</td>

	</tr>	
	<tr>
		<td colspan=2></td>
		<td>
			<button class=mybutton onclick=prevupdate()>Preview</button>
		</td>
	</tr>
	 </table>
	 </fieldset>";
echo "<div style=clear:both;></div>";

echo "<div id=containerupdate></div>";
echo "</div>";


##LIST DATA
echo "<div id=listdata>";
#echo"<fieldset style=float:left;>
#	<legend>".$_SESSION['lang']['list']."</legend>";
echo "<div id=container><script>loadData()</script></div>";
#echo"</fieldset>";
echo "</div>";
CLOSE_BOX();

echo close_body();
?>