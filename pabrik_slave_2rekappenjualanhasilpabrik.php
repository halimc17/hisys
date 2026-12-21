<?php
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');

$proses = checkPostGet('proses', '');
$unit = checkPostGet('unit', '');
$tahun = checkPostGet('tahun', date('Y'));

$bulanList = array(
    1 => 'JANUARI',
    2 => 'FEBRUARI',
    3 => 'MARET',
    4 => 'APRIL',
    5 => 'MEI',
    6 => 'JUNI',
    7 => 'JULI',
    8 => 'AGUSTUS',
    9 => 'SEPTEMBER',
    10 => 'OKTOBER',
    11 => 'NOVEMBER',
    12 => 'DESEMBER'
);

$prodData = array();
$totalTbsDiolah = 0;

$strProd = "SELECT MONTH(tanggal) AS bln,
                   SUM(oer) AS cpo,
                   SUM(oerpk) AS kernel,
                   SUM(tbsdiolah) AS tbsdiolah
            FROM " . $dbname . ".pabrik_produksi
            WHERE kodeorg = '" . addslashes($unit) . "'
              AND LEFT(tanggal, 4) = '" . addslashes($tahun) . "'
            GROUP BY MONTH(tanggal)";
$resProd = $owlPDO->query($strProd);
$resProd->setFetchMode(PDO::FETCH_ASSOC);
while ($row = $resProd->fetch()) {
    $bln = (int) $row['bln'];
    $prodData[$bln] = array(
        'cpo' => (float) $row['cpo'],
        'kernel' => (float) $row['kernel'],
        'cangkang' => 0
    );
    $totalTbsDiolah += (float) $row['tbsdiolah'];
}

$loadData = array();
$strLoad = "SELECT MONTH(t.tanggal) AS bln,
                   COALESCE(NULLIF(c.namacustomer, ''), NULLIF(t.kodecustomer, ''), 'LAINNYA') AS tujuan,
                   t.kodebarang,
                   SUM(t.beratbersih) AS berat
            FROM " . $dbname . ".pabrik_timbangan t
            LEFT JOIN " . $dbname . ".pmn_4customer c ON c.kodecustomer = t.kodecustomer
            WHERE t.millcode = '" . addslashes($unit) . "'
              AND LEFT(t.tanggal, 4) = '" . addslashes($tahun) . "'
              AND t.kodebarang IN ('40000001', '40000043', '40000010', '40000002', '40000005')
            GROUP BY MONTH(t.tanggal), tujuan, t.kodebarang
            ORDER BY bln ASC, tujuan ASC";
$resLoad = $owlPDO->query($strLoad);
$resLoad->setFetchMode(PDO::FETCH_ASSOC);
while ($row = $resLoad->fetch()) {
    $bln = (int) $row['bln'];
    $tujuan = $row['tujuan'];
    $kb = $row['kodebarang'];
    $berat = (float) $row['berat'];
    if (!isset($loadData[$bln][$tujuan])) {
        $loadData[$bln][$tujuan] = array(
            '40000001' => 0,
            '40000043' => 0,
            '40000010' => 0,
            '40000002' => 0,
            '40000005' => 0
        );
    }
    $loadData[$bln][$tujuan][$kb] += $berat;
}

function fmtNum($val) {
    return ($val != 0) ? number_format($val, 0, '.', ',') : '';
}

function fmtDash($val) {
    return ($val != 0) ? number_format($val, 0, '.', ',') : '-';
}

$stream = "";
$stream .= "<div style='text-align:center;font-weight:bold;margin-bottom:8px;'>";
$stream .= "REKAP PENJUALAN HASIL PABRIK<br>";
$stream .= "TAHUN " . htmlspecialchars($tahun);
$stream .= "</div>";

if ($proses == 'excel') {
    $stream .= "<table class=sortable cellspacing=0 cellpadding=3 border=1 style='border-collapse:collapse;'>";
    $stream .= "<thead>";
} else {
    $stream .= "<table class=sortable cellspacing=0 cellpadding=3 border=1 width=100% style='border-collapse:collapse;'>";
    $stream .= "<thead style='position:sticky;top:0;z-index:2;'>";
}

$stream .= "
<tr class=rowheader>
    <td rowspan=2 align=center>BULAN</td>
    <td colspan=3 align=center>PRODUKSI</td>
    <td rowspan=2 align=center>TUJUAN</td>
    <td colspan=5 align=center>LOADING</td>
</tr>
<tr class=rowheader>
    <td align=center>CPO</td>
    <td align=center>KERNEL</td>
    <td align=center>CANGKANG</td>
    <td align=center>CPO</td>
    <td align=center>PALM ACID OIL</td>
    <td align=center>CPO ASTING</td>
    <td align=center>KERNEL</td>
    <td align=center>CANGKANG</td>
</tr>
</thead>
<tbody>";

$subProdCpo = 0;
$subProdKernel = 0;
$subProdCangkang = 0;
$subLoadCpo = 0;
$subLoadPao = 0;
$subLoadAsting = 0;
$subLoadKernel = 0;
$subLoadCangkang = 0;

foreach ($bulanList as $blnNum => $bulanNama) {
    $pCpo = isset($prodData[$blnNum]['cpo']) ? $prodData[$blnNum]['cpo'] : 0;
    $pKernel = isset($prodData[$blnNum]['kernel']) ? $prodData[$blnNum]['kernel'] : 0;
    $pCangkang = isset($prodData[$blnNum]['cangkang']) ? $prodData[$blnNum]['cangkang'] : 0;

    $subProdCpo += $pCpo;
    $subProdKernel += $pKernel;
    $subProdCangkang += $pCangkang;

    $tujuanMap = isset($loadData[$blnNum]) ? $loadData[$blnNum] : array('-' => array(
        '40000001' => 0,
        '40000043' => 0,
        '40000010' => 0,
        '40000002' => 0,
        '40000005' => 0
    ));

    $rowspan = count($tujuanMap);
    $totBlnCpo = 0;
    $totBlnPao = 0;
    $totBlnAsting = 0;
    $totBlnKernel = 0;
    $totBlnCangkang = 0;

    $idx = 0;
    foreach ($tujuanMap as $tujuan => $vals) {
        $lCpo = $vals['40000001'];
        $lPao = $vals['40000043'];
        $lAsting = $vals['40000010'];
        $lKernel = $vals['40000002'];
        $lCangkang = $vals['40000005'];

        $totBlnCpo += $lCpo;
        $totBlnPao += $lPao;
        $totBlnAsting += $lAsting;
        $totBlnKernel += $lKernel;
        $totBlnCangkang += $lCangkang;

        $stream .= "<tr class=rowcontent>";
        if ($idx === 0) {
            $stream .= "<td rowspan=" . $rowspan . " align=center valign=middle>" . $bulanNama . "</td>";
            $stream .= "<td align=right>" . fmtNum($pCpo) . "</td>";
            $stream .= "<td align=right>" . fmtNum($pKernel) . "</td>";
            $stream .= "<td align=right>" . fmtNum($pCangkang) . "</td>";
        } else {
            $stream .= "<td align=right></td>";
            $stream .= "<td align=right></td>";
            $stream .= "<td align=right></td>";
        }
        $stream .= "<td align=left>" . htmlspecialchars($tujuan) . "</td>";
        $stream .= "<td align=right>" . fmtNum($lCpo) . "</td>";
        $stream .= "<td align=right>" . fmtNum($lPao) . "</td>";
        $stream .= "<td align=right>" . fmtNum($lAsting) . "</td>";
        $stream .= "<td align=right>" . fmtNum($lKernel) . "</td>";
        $stream .= "<td align=right>" . fmtNum($lCangkang) . "</td>";
        $stream .= "</tr>";
        $idx++;
    }

    $subLoadCpo += $totBlnCpo;
    $subLoadPao += $totBlnPao;
    $subLoadAsting += $totBlnAsting;
    $subLoadKernel += $totBlnKernel;
    $subLoadCangkang += $totBlnCangkang;

    $stream .= "<tr class=rowcontent style='font-weight:bold;background-color:#d9edf7;'>";
    $stream .= "<td colspan=5 align=center>TOTAL " . $bulanNama . "</td>";
    $stream .= "<td align=right>" . fmtDash($totBlnCpo) . "</td>";
    $stream .= "<td align=right>" . fmtDash($totBlnPao) . "</td>";
    $stream .= "<td align=right>" . fmtDash($totBlnAsting) . "</td>";
    $stream .= "<td align=right>" . fmtDash($totBlnKernel) . "</td>";
    $stream .= "<td align=right>" . fmtDash($totBlnCangkang) . "</td>";
    $stream .= "</tr>";
}

$stream .= "<tr class=rowcontent style='font-weight:bold;background-color:#dff0d8;'>";
$stream .= "<td align=center>SUB TOTAL</td>";
$stream .= "<td align=right>" . fmtDash($subProdCpo) . "</td>";
$stream .= "<td align=right>" . fmtDash($subProdKernel) . "</td>";
$stream .= "<td align=right>" . fmtDash($subProdCangkang) . "</td>";
$stream .= "<td align=center></td>";
$stream .= "<td align=right>" . fmtDash($subLoadCpo) . "</td>";
$stream .= "<td align=right>" . fmtDash($subLoadPao) . "</td>";
$stream .= "<td align=right>" . fmtDash($subLoadAsting) . "</td>";
$stream .= "<td align=right>" . fmtDash($subLoadKernel) . "</td>";
$stream .= "<td align=right>" . fmtDash($subLoadCangkang) . "</td>";
$stream .= "</tr>";

$pctCpo = ($totalTbsDiolah > 0) ? number_format(($subProdCpo / $totalTbsDiolah) * 100, 2, '.', ',') . " %" : "0.00 %";
$pctKernel = ($totalTbsDiolah > 0) ? number_format(($subProdKernel / $totalTbsDiolah) * 100, 2, '.', ',') . " %" : "0.00 %";

$stream .= "<tr class=rowcontent style='font-weight:bold;'>";
$stream .= "<td align=left>TBS DIOLAH<br>" . number_format($totalTbsDiolah, 0, '.', ',') . "</td>";
$stream .= "<td align=right>" . $pctCpo . "</td>";
$stream .= "<td align=right>" . $pctKernel . "</td>";
$stream .= "<td colspan=7 align=left></td>";
$stream .= "</tr>";

$stream .= "</tbody></table>";

switch ($proses) {
    case 'preview':
        echo $stream;
        break;
    case 'excel':
        $nop_ = "Rekap_Penjualan_Hasil_Pabrik_" . $unit . "_" . $tahun . "_" . date("His");
        if (strlen($stream) > 0) {
            header("Content-type: application/vnd.ms-excel");
            header("Content-Disposition: attachment; filename=" . $nop_ . ".xls");
            header("Pragma: no-cache");
            header("Expires: 0");
            echo $stream;
        }
        break;
    default:
        break;
}
?>
