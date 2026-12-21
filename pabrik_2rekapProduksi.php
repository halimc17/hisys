<?php
require_once('master_validation.php');
include('lib/nangkoelib.php');
require_once('config/connection.php');
echo open_body();
include('master_mainMenu.php');
require_once('lib/zSelect2.php');
?>
<script src="js/zSelect2.js?ver=1"></script>
<link rel="stylesheet" href="style/zTable.css">
<style>
    .rekap-filter { padding: 8px 12px 12px; max-width: 100%; box-sizing: border-box; }
    .rekap-filter table { border-spacing: 0 6px; }
    .rekap-filter td:first-child { padding-right: 16px; white-space: nowrap; }
    .rekap-filter td:nth-child(2) { padding-right: 8px; }
    .rekap-filter select, .rekap-filter input { width: 180px; max-width: 58vw; box-sizing: border-box; height: 28px; }
    .rekap-filter input { text-align: left; padding-left: 8px; }
    .rekap-produksi-scroll thead { position: sticky; top: 0; z-index: 3; }
    .rekap-produksi-scroll thead th { position: static; }
</style>
<?php
$units = $owlPDO->query(
    "SELECT o.kodeorganisasi, o.namaorganisasi
     FROM organisasi o
     WHERE o.tipe = 'PABRIK'
       AND EXISTS (SELECT 1 FROM pabrik_timbangan t WHERE t.millcode = o.kodeorganisasi)
     ORDER BY o.kodeorganisasi"
)->fetchAll(PDO::FETCH_ASSOC);
$periods = $owlPDO->query(
    "SELECT DISTINCT DATE_FORMAT(tanggal, '%Y-%m') AS periode
     FROM pabrik_produksi
     WHERE tanggal >= '2000-01-01' AND tanggal < '2101-01-01'
     ORDER BY periode DESC"
)->fetchAll(PDO::FETCH_COLUMN);
OPEN_BOX('', '<span class=judul>Rekap Produksi Pabrik</span>');
?>
<br>
<fieldset class="rekap-filter" style="float:left">
    <legend>Form</legend>
    <table border="0" cellpadding="1" cellspacing="1">
        <tr>
            <td><label for="rekap_unit">Unit</label></td><td>:</td>
            <td>
                <select class="select2" id="rekap_unit" style="width:180px;max-width:58vw">
                    <option value="">Pilih pabrik</option>
                    <?php foreach ($units as $unit) {
                        $code = htmlspecialchars($unit['kodeorganisasi'], ENT_QUOTES, 'UTF-8');
                        $name = htmlspecialchars(preg_replace('/^PABRIK\s*-\s*/i', '', $unit['namaorganisasi']), ENT_QUOTES, 'UTF-8');
                        echo '<option value="'.$code.'">'.$code.' - '.$name.'</option>';
                    } ?>
                </select>
            </td>
        </tr>
        <tr>
            <td><label for="rekap_jenis">Jenis Rekap</label></td><td>:</td>
            <td><select class="select2" id="rekap_jenis" style="width:180px;max-width:58vw">
                <option value="harian">Harian</option>
                <option value="bulanan">Bulanan</option>
            </select></td>
        </tr>
        <tr>
            <td><label for="rekap_periode">Periode</label></td><td>:</td>
            <td><select class="select2" id="rekap_periode" style="width:180px;max-width:58vw">
                <option value="">Pilih periode</option>
                <?php foreach ($periods as $periode) {
                    $value = htmlspecialchars($periode, ENT_QUOTES, 'UTF-8');
                    echo '<option value="'.$value.'">'.$value.'</option>';
                } ?>
            </select></td>
        </tr>
        <tr>
            <td colspan="2"></td>
            <td>
                <button type="button" class="mybutton" onclick="rekapProduksi('html')">Preview</button>
                <button type="button" class="mybutton" onclick="rekapProduksi('excel')">Excel</button>
            </td>
        </tr>
    </table>
</fieldset>
<div style="clear:both"></div>
<?php
CLOSE_BOX();
OPEN_BOX();
echo '<div id="rekap_hasil"></div>';
CLOSE_BOX();
?>
<script src="js/pabrik_2rekapProduksi.js?v=<?php echo filemtime(__DIR__.'/js/pabrik_2rekapProduksi.js'); ?>"></script>
<?php close_body(); ?>
