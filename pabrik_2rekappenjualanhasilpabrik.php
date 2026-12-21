<?php
require_once('master_validation.php');
require_once('lib/nangkoelib.php');
require_once('config/connection.php');
require_once('lib/zLib.php');
echo open_body();
require_once('master_mainMenu.php');
?>
<script language=javascript src=js/zTools.js></script>
<script language=javascript src='js/zReport.js'></script>
<link rel=stylesheet type=text/css href=style/zTable.css>
<?php

$optorg = "";
$str = "select namaorganisasi,kodeorganisasi from " . $dbname . ".organisasi where tipe='PABRIK' order by namaorganisasi asc ";
$res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while ($bar = $res->fetch()) {
    if ($bar['kodeorganisasi'] == $_SESSION['empl']['lokasitugas']) {
        $optorg .= "<option value='" . $bar['kodeorganisasi'] . "' selected>" . $bar['kodeorganisasi'] . " - " . $bar['namaorganisasi'] . "</option>";
    } else {
        $optorg .= "<option value='" . $bar['kodeorganisasi'] . "'>" . $bar['kodeorganisasi'] . " - " . $bar['namaorganisasi'] . "</option>";
    }
}

$optTahun = "";
$tahunSekarang = (int) date('Y');
for ($t = $tahunSekarang + 1; $t >= $tahunSekarang - 5; $t--) {
    $selected = ($t == $tahunSekarang) ? " selected" : "";
    $optTahun .= "<option value='" . $t . "'" . $selected . ">" . $t . "</option>";
}

OPEN_BOX('', '<span class=judul>' . getMenu('pabrik_2rekappenjualanhasilpabrik') . '</span>');
echo "<br>";
$arr = "##unit##tahun";
echo "<fieldset style='float:left;'>
        <legend>Form</legend>
            <table border=0 cellpadding=1 cellspacing=1>
                <tr>
                    <td>" . $_SESSION['lang']['unit'] . "</td>
                    <td>:</td>
                    <td><select id=unit>" . $optorg . "</select></td>
                </tr>
                <tr>
                    <td>" . $_SESSION['lang']['tahun'] . "</td>
                    <td>:</td>
                    <td><select id=tahun>" . $optTahun . "</select></td>
                </tr>
                <tr>
                    <td></td>
                    <td></td>
                    <td>
                        <button onclick=\"zPreview('pabrik_slave_2rekappenjualanhasilpabrik','" . $arr . "','printContainer')\" class=mybutton name=preview id=preview>" . $_SESSION['lang']['preview'] . "</button>
                        <button onclick=\"zExcel(event,'pabrik_slave_2rekappenjualanhasilpabrik.php','" . $arr . "')\" class=mybutton name=excel id=excel>" . $_SESSION['lang']['excel'] . "</button>
                    </td>
                </tr>
            </table>
</fieldset>";

echo "
<fieldset style='clear:both'><legend><b>" . $_SESSION['lang']['printArea'] . "</b></legend>
<div id='printContainer' style='overflow:auto;max-height:70vh;'>
</div></fieldset>";

CLOSE_BOX();
echo close_body();
?>
