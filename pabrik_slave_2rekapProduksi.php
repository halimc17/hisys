<?php
require_once('master_validation.php');
include_once('lib/nangkoelib.php');
require_once('config/connection.php');
$unit=checkPostGet('unit',''); $periode=checkPostGet('periode',''); $kind=checkPostGet('jenis',''); $format=checkPostGet('format','html');
if (!preg_match('/^(20[0-9]{2}|2100)-(0[1-9]|1[0-2])$/',$periode) || !in_array($kind,array('harian','bulanan'),true) || !in_array($format,array('html','excel'),true)) exit('Parameter periode tidak valid.');
list($year, $month) = explode('-', $periode);
$check = $owlPDO->prepare(
    "SELECT o.namaorganisasi
     FROM organisasi o
     WHERE o.tipe = 'PABRIK' AND o.kodeorganisasi = ?
       AND EXISTS (SELECT 1 FROM pabrik_timbangan t WHERE t.millcode = o.kodeorganisasi)"
);
$check->execute(array($unit));
$namaPabrik = $check->fetchColumn();
if ($namaPabrik === false) exit('Pilih unit pabrik yang tercatat di timbangan.');
$start=$kind==='harian' ? "$year-$month-01" : "$year-01-01";
$end=$kind==='harian' ? date('Y-m-d',strtotime($start.' +1 month')) : ((int)$year+1).'-01-01';
$q=$owlPDO->prepare('SELECT tanggal,tbsmasuk,tbsdiolah,oer,oerpk,sisatbskemarin,sisahariini,cangkang,ffa,keterangan FROM pabrik_produksi WHERE kodeorg=? AND tanggal>=? AND tanggal<? ORDER BY tanggal'); $q->execute(array($unit,$start,$end));
$extras = array();
$groups=array();
while ($r=$q->fetch(PDO::FETCH_ASSOC)) {
 $key=$kind==='harian' ? substr($r['tanggal'],0,10) : substr($r['tanggal'],0,7);
 if (!isset($groups[$key])) $groups[$key]=array('awal'=>$r['sisatbskemarin'],'akhir'=>$r['sisahariini'],'masuk'=>0,'olah'=>0,'cpo'=>0,'kernel'=>0);
 $groups[$key]['akhir']=$r['sisahariini'];
 foreach(array('masuk'=>'tbsmasuk','olah'=>'tbsdiolah','cpo'=>'oer','kernel'=>'oerpk') as $k=>$col) $groups[$key][$k]+=(float)$r[$col];
 $day = substr($r['tanggal'], 0, 10);
 $extras[$day]['Produksi Cangkang'] = $r['cangkang'];
 if ($r['ffa'] !== null && (float)$r['oer'] > 0) {
     $extras[$day]['FFA'] = array((float)$r['ffa'], (float)$r['oer']);
 }
 if (trim((string)$r['keterangan']) !== '') $extras[$day]['Catatan'][] = trim($r['keterangan']);
}
$timbangan = $owlPDO->prepare(
    "SELECT DATE(t.tanggal) AS tanggal, t.kodeorg, t.kodesupplier,
            o.namaorganisasi, p.kodeorganisasi AS kodept, p.namaorganisasi AS namapt,
            s.namasupplier, SUM(t.beratbersih) AS berat
     FROM pabrik_timbangan t
     LEFT JOIN organisasi o ON o.kodeorganisasi = t.kodeorg
     LEFT JOIN organisasi p ON p.kodeorganisasi = o.induk AND p.tipe = 'PT'
     LEFT JOIN log_5supplier s ON s.supplierid = t.kodesupplier
     WHERE t.millcode = ? AND t.kodebarang = '40000003'
       AND t.tanggal >= ? AND t.tanggal < ?
     GROUP BY DATE(t.tanggal), t.kodeorg, t.kodesupplier, o.namaorganisasi,
              p.kodeorganisasi, p.namaorganisasi, s.namasupplier
     ORDER BY t.kodeorg, t.kodesupplier, DATE(t.tanggal)"
);
$timbangan->execute(array($unit, $start, $end));
$asalLabels = array();
$asalData = array();
while ($row = $timbangan->fetch(PDO::FETCH_ASSOC)) {
    $kodeOrg = trim((string)$row['kodeorg']);
    $kodeSupplier = trim((string)$row['kodesupplier']);
    if ($kodeOrg !== '' && !empty($row['kodept'])) {
        $id = 'pt:' . $row['kodept'];
        $label = trim($row['namapt']);
    } elseif ($kodeOrg !== '') {
        $id = 'org:' . $kodeOrg;
        $label = $kodeOrg . ($row['namaorganisasi'] ? ' - ' . trim($row['namaorganisasi']) : '');
    } elseif ($kodeSupplier !== '') {
        $id = 'supplier:' . $kodeSupplier;
        $label = $row['namasupplier'] ? trim($row['namasupplier']) : $kodeSupplier;
    } else {
        $id = 'unknown';
        $label = 'Asal belum tercatat';
    }
    $asalLabels[$id] = $label;
    $key = $kind === 'harian' ? $row['tanggal'] : substr($row['tanggal'], 0, 7);
    if (!isset($asalData[$key][$id])) $asalData[$key][$id] = 0;
    $asalData[$key][$id] += (float)$row['berat'];
    if (!isset($groups[$key])) {
        $groups[$key] = array('awal'=>null, 'akhir'=>null, 'masuk'=>0, 'olah'=>null, 'cpo'=>null, 'kernel'=>null);
    }
}
ksort($groups);

// Baca sumber operasional secara terpisah agar transaksi timbangan, mesin, dan tangki tidak saling menggandakan.
$rangeQuery = function ($sql) use ($owlPDO, $unit, $start, $end) {
    $stmt = $owlPDO->prepare($sql);
    $stmt->execute(array($unit, $start, $end));
    return $stmt;
};
$shipments = $rangeQuery(
    "SELECT DATE(t.tanggal) AS hari, b.inisial,
            SUM(CASE WHEN COALESCE(t.wbcond,'') <> 'langsirgudang' THEN t.beratbersih ELSE 0 END) AS kirim,
            SUM(CASE WHEN t.wbcond = 'Return' THEN t.beratbersih ELSE 0 END) AS reject_kg
     FROM pabrik_timbangan t JOIN log_5masterbarang b ON b.kodebarang=t.kodebarang
     WHERE t.millcode=? AND t.tanggal>=? AND t.tanggal<? AND b.inisial IN ('CPO','PK','CS')
     GROUP BY DATE(t.tanggal), b.inisial"
);
$products = array('CPO'=>'CPO', 'PK'=>'Kernel', 'CS'=>'Cangkang');
foreach ($shipments as $row) {
    $product = $products[$row['inisial']];
    $extras[$row['hari']]['Pengiriman '.$product] = $row['kirim'];
    $extras[$row['hari']]['Reject '.$product] = $row['reject_kg'];
}
$grading = $rangeQuery(
    "SELECT DATE(tanggal) AS hari, SUM(kgpotsortasi) AS grading
     FROM pabrik_timbangan WHERE millcode=? AND tanggal>=? AND tanggal<? AND kodebarang='40000003'
     GROUP BY DATE(tanggal)"
);
foreach ($grading as $row) $extras[$row['hari']]['TBS Grading / kembali'] = $row['grading'];

$sounding = $rangeQuery(
    "SELECT DATE(t.tanggal) AS hari, m.komoditi, m.kodetangki, m.keterangan,
            SUM(t.kuantitas) AS cpo, SUM(t.kernelquantity) AS kernel, AVG(t.cpoffa) AS ffa
     FROM pabrik_masukkeluartangki t
     JOIN pabrik_5tangki m ON m.kodeorg=t.kodeorg AND m.kodetangki=t.kodetangki
     WHERE t.kodeorg=? AND t.tanggal>=? AND t.tanggal<? AND m.komoditi IN ('CPO','KER')
     GROUP BY DATE(t.tanggal), m.komoditi, m.kodetangki, m.keterangan"
);
foreach ($sounding as $row) {
    $day = $row['hari'];
    $cpo = $row['komoditi'] === 'CPO';
    $stock = $cpo ? 'Stok CPO' : 'Stok Kernel';
    $weight = $cpo ? $row['cpo'] : $row['kernel'];
    if ($weight !== null) $extras[$day][$stock] = ($extras[$day][$stock] ?? 0) + (float)$weight;
    $tankLabels = array('ST01'=>'ST 01', 'ST02'=>'ST 02');
    $label = $tankLabels[$row['kodetangki']] ?? (strtoupper(trim($row['keterangan'])) === 'DAILY' ? 'DT' : null);
    if ($cpo && $label && $row['ffa'] !== null) $extras[$day][$label] = array((float)$row['ffa'], 1);
}

$processing = $rangeQuery(
    "SELECT DATE(tanggal) AS hari, keterangan
     FROM pabrik_pengolahan WHERE kodeorg=? AND tanggal>=? AND tanggal<?
     ORDER BY tanggal, shift"
);
foreach ($processing as $row) {
    $day = $row['hari'];
    if (trim((string)$row['keterangan']) !== '') $extras[$day]['Catatan'][] = trim($row['keterangan']);
}

$pressQuery = $owlPDO->query("SELECT nilai FROM setup_parameterappl WHERE kodeaplikasi='PK' AND kodeparameter='LHPMSP'");
$pressStations = array_filter(array_map('trim', explode(',', (string)$pressQuery->fetchColumn())));
$machineHours = $rangeQuery(
    "SELECT DATE(tanggal) AS hari, substation, SUM(hourproses) AS jam
     FROM pabrik_hmmesin WHERE unit=? AND tanggal>=? AND tanggal<?
     GROUP BY DATE(tanggal), substation"
);
foreach ($machineHours as $row) {
    // Laporan Produksi Harian memakai CBC CARM070001 dan jam Press dari LHPMSP dibagi dua.
    $isCbc = $row['substation'] === 'CARM070001';
    if (!$isCbc && !in_array($row['substation'], $pressStations, true)) continue;
    $label = $isCbc ? 'Jam Olah CBC' : 'Jam Olah PRESS';
    $day = $row['hari'];
    $extras[$day][$label] = ($extras[$day][$label] ?? 0) + (float)$row['jam'] / ($isCbc ? 1 : 2);
}

ksort($extras);
$extraPeriods = array();
$extraTotals = array();
$closing = array('Stok CPO', 'Stok Kernel');
foreach ($extras as $day => $metrics) {
    $key = $kind === 'harian' ? $day : substr($day, 0, 7);
    if (!isset($groups[$key])) {
        $groups[$key] = array('awal'=>null,'akhir'=>null,'olah'=>null,'cpo'=>null,'kernel'=>null);
    }
    foreach ($metrics as $label => $value) {
        if ($value === null) continue;
        if ($label === 'Catatan') {
            foreach ($value as $note) $extraPeriods[$key][$label][] = ($kind === 'bulanan' ? date('d-m', strtotime($day)).': ' : '').$note;
        } elseif (is_array($value)) {
            // FFA produksi berbobot berat CPO; kualitas tangki memakai rata-rata sampel.
            $weighted = $value[0] * $value[1];
            foreach (array(&$extraPeriods[$key], &$extraTotals) as &$bucket) {
                $current = $bucket[$label] ?? array(0, 0);
                $bucket[$label] = array($current[0] + $weighted, $current[1] + $value[1]);
            }
            unset($bucket);
        } elseif (in_array($label, $closing, true)) {
            $extraPeriods[$key][$label] = $extraTotals[$label] = $value;
        } else {
            $extraPeriods[$key][$label] = ($extraPeriods[$key][$label] ?? 0) + (float)$value;
            $extraTotals[$label] = ($extraTotals[$label] ?? 0) + (float)$value;
        }
    }
}
ksort($groups);
$finishExtra = function ($metrics, $olah) use ($kind) {
    foreach ($metrics as $label => $value) {
        if ($label === 'Catatan') $metrics[$label] = implode(' | ', array_unique($value));
        elseif (is_array($value)) $metrics[$label] = $value[1] > 0 ? $value[0] / $value[1] : null;
    }
    foreach (array('CBC','PRESS') as $machine) {
        $hours = $metrics['Jam Olah '.$machine] ?? 0;
        if ($hours > 0 && $olah !== null) $metrics['Kapasitas '.$machine] = $olah / $hours;
    }
    if ($olah > 0 && isset($metrics['Produksi Cangkang'])) {
        $metrics['Rendemen Cangkang'] = $metrics['Produksi Cangkang'] / $olah * 100;
    }
    if ($kind === 'bulanan' && $olah > 0 && isset($metrics['Pengiriman Cangkang'])) {
        $metrics['Persentase Pengiriman Cangkang'] = $metrics['Pengiriman Cangkang'] / $olah * 100;
    }
    return $metrics;
};
$asalColumns = array();
foreach ($asalLabels as $id => $label) $asalColumns[$id] = 'TBS ' . $label;
$columnGroups = array(
    'TBS Masuk' => array_merge(array_values($asalColumns), array('Total TBS Masuk')),
    'TBS Diolah' => array('TBS Awal','TBS Tersedia','Set Olah','Kap Rebusan','TBS Grading / kembali','TBS Diolah','TBS Akhir'),
    'Hasil Produksi' => array('Produksi CPO','Produksi Kernel','Produksi Cangkang','Produksi PAO'),
    'Rendemen' => array('Rendemen CPO (%)','Rendemen Kernel (%)','ST 01','ST 02','DT','FFA','Rendemen Cangkang','Rendemen PAO'),
    'Pengiriman' => array('Pengiriman CPO','Pengiriman Kernel','Pengiriman Cangkang','Pengiriman PAO'),
    'Reject' => array('Reject CPO','Reject Kernel','Reject Cangkang','Reject PAO'),
    'Stok Produksi' => array('Stok CPO','Stok Kernel','Stok Cangkang','Stok PAO'),
    'Jam Olah' => array('Jam Olah CBC','Jam Olah PRESS'),
    'Kapasitas Pabrik' => array('Kapasitas CBC','Kapasitas PRESS'),
);
if ($kind === 'bulanan') {
    $columnGroups['Pengiriman'][] = 'Pengiriman CPO ASTING';
    $columnGroups['Pengiriman'][] = 'Persentase Pengiriman Cangkang';
}
$columns = array_merge(...array_values($columnGroups));
$columns[] = 'Catatan';
$esc=function($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');};
$formatAngka = function ($nilai) use ($format) {
    return number_format((float)$nilai, 2, '.', $format === 'excel' ? '' : ',');
};
$gayaAngka = $format === 'excel' ? ' style="mso-number-format:\'\\#\\,\\#\\#0.00\'"' : '';
if ($format==='excel') { header('Content-Type: application/vnd.ms-excel; charset=UTF-8'); header('Content-Disposition: attachment; filename="rekap-produksi-'.$kind.'-'.$year.'.xls"'); echo "\xEF\xBB\xBF"; }
if ($format === 'excel') {
    echo '<p><strong>Rekap Produksi Pabrik</strong><br>'.$esc($unit.' - '.$namaPabrik)
        .' | '.$esc($kind === 'harian' ? "$year-$month" : $year).' | Satuan berat: kg</p>';
}
if ($format === 'html') {
    echo '<div class="table-scroll rekap-produksi-scroll">';
}
echo '<table class="sortable" cellspacing="1" cellpadding="7"'.($format === 'excel' ? ' border="1"' : '').'>';
echo '<thead><tr class="rowheader"><th rowspan="2" scope="col">Tgl</th>';
foreach ($columnGroups as $label => $details) {
    echo '<th scope="colgroup" colspan="'.count($details).'">'.$esc($label).'</th>';
}
echo '<th rowspan="2" scope="col">Catatan</th></tr><tr class="rowheader">';
foreach ($columnGroups as $details) {
    foreach ($details as $label) {
        echo '<th scope="col">'.$esc($label).'</th>';
    }
}
echo '</tr></thead><tbody>';
$totalMasuk = $totalOlah = $totalCpo = $totalKernel = 0;
$totalAsal = array_fill_keys(array_keys($asalColumns), 0);
$hasOlah = $hasCpo = $hasKernel = false;
$awalPeriode = null;
$akhirPeriode = null;
$firstGroup = true;
foreach($groups as $key=>$r){
 if ($firstGroup) { $awalPeriode = $r['awal']; $firstGroup = false; }
 $akhirPeriode = $r['akhir'];
 $beratMasuk = 0;
 $values = array();
 foreach ($asalColumns as $id => $label) {
  $berat = isset($asalData[$key][$id]) ? $asalData[$key][$id] : 0;
  $values[$label] = $berat;
  $totalAsal[$id] += $berat;
  $beratMasuk += $berat;
 }
 $totalMasuk += $beratMasuk;
 foreach (array('olah'=>&$totalOlah,'cpo'=>&$totalCpo,'kernel'=>&$totalKernel) as $field=>&$total) {
  if ($r[$field] !== null) $total += $r[$field];
 }
 unset($total);
 $hasOlah = $hasOlah || $r['olah'] !== null;
 $hasCpo = $hasCpo || $r['cpo'] !== null;
 $hasKernel = $hasKernel || $r['kernel'] !== null;
 $values += array('Total TBS Masuk'=>$beratMasuk,'TBS Awal'=>$r['awal'],'TBS Tersedia'=>$r['awal'] === null ? null : (float)$r['awal']+$beratMasuk,'TBS Diolah'=>$r['olah'],'TBS Akhir'=>$r['akhir'],'Produksi CPO'=>$r['cpo'],'Produksi Kernel'=>$r['kernel']);
 if ($r['olah'] !== null && $r['olah'] != 0) {
  if ($r['cpo'] !== null) $values['Rendemen CPO (%)']=$r['cpo']/$r['olah']*100;
  if ($r['kernel'] !== null) $values['Rendemen Kernel (%)']=$r['kernel']/$r['olah']*100;
 }
 $values += $finishExtra($extraPeriods[$key] ?? array(), $r['olah']);
 $tanggalTampil = $kind === 'harian' ? date('d-m-Y', strtotime($key)) : $key;
 echo '<tr class="rowcontent"><td style="white-space:nowrap">'.$esc($tanggalTampil).'</td>';
 foreach ($columns as $label) {
  if ($label === 'Catatan') echo '<td>'.$esc($values[$label] ?? '').'</td>';
  else echo '<td align="right"'.$gayaAngka.'>'.(isset($values[$label]) ? $formatAngka($values[$label]) : '').'</td>';
 }
 echo '</tr>';
}
if (!$groups) {
 echo '<tr><td colspan="'.(count($columns)+1).'">Tidak ada data produksi untuk periode ini.</td></tr>';
} else {
 $totals = array('Total TBS Masuk'=>$totalMasuk, 'TBS Awal'=>$awalPeriode,
     'TBS Tersedia'=>$awalPeriode === null ? null : (float)$awalPeriode + $totalMasuk,
     'TBS Diolah'=>$hasOlah ? $totalOlah : null, 'TBS Akhir'=>$akhirPeriode,
     'Produksi CPO'=>$hasCpo ? $totalCpo : null, 'Produksi Kernel'=>$hasKernel ? $totalKernel : null);
 foreach ($asalColumns as $id => $label) $totals[$label] = $totalAsal[$id];
 $totals += $finishExtra($extraTotals, $hasOlah ? $totalOlah : null);
 if ($hasOlah && $totalOlah != 0) {
  if ($hasCpo) $totals['Rendemen CPO (%)'] = $totalCpo / $totalOlah * 100;
  if ($hasKernel) $totals['Rendemen Kernel (%)'] = $totalKernel / $totalOlah * 100;
 }
 echo '<tr class="rowheader"><th scope="row">Total</th>';
 foreach ($columns as $label) {
  echo '<th align="right"'.$gayaAngka.'>'.(isset($totals[$label]) ? $formatAngka($totals[$label]) : '').'</th>';
 }
 echo '</tr>';
}
echo '</tbody></table>';
if ($format === 'html') {
    echo '</div>';
}
?>
