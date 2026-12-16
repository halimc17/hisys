<?php
require_once('master_validation.php');
include('lib/nangkoelib.php');
include_once('lib/zLib.php');
echo open_body();
include('master_mainMenu.php');
require_once('lib/zSelect2.php');
?>
<script language=javascript src=js/zTools.js></script>
<script language=javascript src='js/zReport.js'></script>
<link rel=stylesheet type=text/css href=style/zTable.css>
<script language=javascript src='js/lgl_2perjanjian.js?v=<?php echo time(); ?>'></script>

<?php
#PT: holding boleh semua PT, selain holding hanya PT sesi (dikunci juga di slave)
if ($_SESSION['empl']['tipelokasitugas'] == 'HOLDING') {
	$optpt = "<option value=''>Seluruhnya</option>";
	$wherept = "";
} else {
	$optpt = "";
	$wherept = " and kodeorganisasi=" . $owlPDO->quote($_SESSION['empl']['kodeorganisasi']);
}
$str = "select kodeorganisasi,namaorganisasi from " . $dbname . ".organisasi where tipe='PT' " . $wherept . " order by kodeorganisasi";
foreach (fetchData($str) as $bar) {
	$optpt .= "<option value='" . $bar['kodeorganisasi'] . "'>" . $bar['kodeorganisasi'] . " - " . $bar['namaorganisasi'] . "</option>";
}

OPEN_BOX('', '<span class=judul><b>' . getMenu('lgl_2perjanjian') . '</b><br><br></span>');
echo "<fieldset style=width:330px;float:left><legend><b>Form</b></legend>
<table>
	<tr>
		<td>" . $_SESSION['lang']['pt'] . "</td>
		<td>:</td>
		<td><select id=pt class=select2 style=\"width:200px;\">" . $optpt . "</select></td>
	</tr>
	<tr>
		<td>Tanggal Acuan</td>
		<td>:</td>
		<td><input id=tglacuan type=text value='" . date('d-m-Y') . "' style=\"width:95px;text-align:center\" class=myinputtext onmousemove='setCalendar(this.id)' onkeypress='return false;' readonly/></td>
	</tr>
	<tr>
		<td colspan=2></td>
		<td>
			<button onclick=preview('html') class=mybutton id=preview>" . $_SESSION['lang']['preview'] . "</button>
			<button onclick=preview('excel') class=mybutton id=excel>" . $_SESSION['lang']['excel'] . "</button>
			<button onclick=preview('pdf') class=mybutton id=pdf>" . $_SESSION['lang']['pdf'] . "</button>
		</td>
	</tr>
	<tr>
		<td colspan=2></td>
		<td><button onclick=batal() class=mybutton id=btnBatal style='width:100%'>" . $_SESSION['lang']['cancel'] . "</button></td>
	</tr>
</table>
</fieldset>";
CLOSE_BOX();

OPEN_BOX('', '<span class=judul><b>List</b><br><br></span>');
echo "<div id='printContainer' style='height:65vh;overflow:auto'></div>";
CLOSE_BOX();
echo close_body();
?>
