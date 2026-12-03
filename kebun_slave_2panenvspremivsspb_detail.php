<?php
/*
 * Rincian no transaksi untuk satu tanggal panen + satu blok
 * (popup dari laporan Kegiatan Panen vs Premi Pemanen vs SPB)
 */
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');

$theme = isset($_SESSION['theme']) ? $_SESSION['theme'] : '';
if ($theme == 'skyblue' or $theme == '') {
    $gen = 'generic.css';
} else if ($theme == 'red') {
    $gen = 'genericRed.css';
} else {
    $gen = 'genericGray.css';
}
echo "<link rel=stylesheet type=text/css href=style/".$gen.">";

$blok          = checkPostGet('blok', '');
$tglInput      = checkPostGet('tgl', '');
$statusposting = checkPostGet('statusposting', 'semua');

#======================== Validasi ========================
if ($blok == '' or !preg_match('/^[A-Za-z0-9]+$/', $blok)) {
    exit("Warning: Blok tidak valid");
}
$listKebun = getOrgDetail(23);
if (!is_array($listKebun) or !isset($listKebun[substr($blok, 0, 4)])) {
    exit("Warning: Unit tidak valid atau tidak ada hak akses");
}
if (!preg_match('/^\d{2}-\d{2}-\d{4}$/', $tglInput)) {
    exit("Warning: Format tanggal tidak valid");
}
$tgl = substr($tglInput, 6, 4).'-'.substr($tglInput, 3, 2).'-'.substr($tglInput, 0, 2);
if (!checkdate((int)substr($tgl, 5, 2), (int)substr($tgl, 8, 2), (int)substr($tgl, 0, 4))) {
    exit("Warning: Tanggal tidak valid");
}
if ($statusposting != 'posting') {
    $statusposting = 'semua';
}

function ambilRincianPanenPremiSpb($sql, $param)
{
    global $owlPDO;
    $st = $owlPDO->prepare($sql);
    if (!$st or !$st->execute($param)) {
        $err = $st ? $st->errorInfo() : $owlPDO->errorInfo();
        exit("Error: Gagal ambil data : ".(isset($err[2]) ? $err[2] : ''));
    }
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

#1. Kegiatan Panen (BKM panen asli, tanpa hasil posting premi)
$kp = ambilRincianPanenPremiSpb("select v.notransaksi, k.nobkm, v.karyawanid, v.tph, sum(v.hasilkerja) as jjg, sum(v.hasilkerjakg) as kg, v.jurnal
    from ".$dbname.".kebun_prestasi_vw v
    left join ".$dbname.".kebun_aktifitas k on k.notransaksi=v.notransaksi
    where v.kodeorg=? and v.tanggal=?
    and not exists (select 1 from ".$dbname.".kebun_aktifitas k2
        inner join ".$dbname.".kebun_3premipemanen p on p.notransaksi=k2.noreferensi
        where k2.notransaksi=v.notransaksi)"
    .($statusposting == 'posting' ? " and v.jurnal='1'" : "")."
    group by v.notransaksi, k.nobkm, v.karyawanid, v.tph, v.jurnal
    order by v.notransaksi, v.karyawanid", array($blok, $tgl));

#2. Premi Pemanen
$pr = ambilRincianPanenPremiSpb("select notransaksi, nospb, karyawanid, sum(jjgbuahbesar+jjgbuahkecil) as jjg, sum(kgbuahbesar+kgbuahkecil) as kg, posting
    from ".$dbname.".kebun_3premipemanen
    where blok=? and tanggalpanen=?"
    .($statusposting == 'posting' ? " and posting='1'" : "")."
    group by notransaksi, nospb, karyawanid, posting
    order by notransaksi, nospb, karyawanid", array($blok, $tgl));

#3. SPB (tanpa tujuan 4)
$spb = ambilRincianPanenPremiSpb("select a.nospb, a.tanggal, a.tph, a.pemanen as karyawanid, sum(a.jjg) as jjg, sum(a.kgwbnetto) as kg, a.posting
    from ".$dbname.".kebun_spb_vw a
    left join ".$dbname.".kebun_spbht h on a.nospb=h.nospb
    where a.blok=? and a.tanggalpanen=?
    and (h.tujuan is null or h.tujuan<>'4')"
    .($statusposting == 'posting' ? " and a.posting='1'" : "")."
    group by a.nospb, a.tanggal, a.tph, a.pemanen, a.posting
    order by a.nospb, a.pemanen", array($blok, $tgl));

#3b. SPB hasil Ambil Kg Timbangan (sudah dipecah ke blok kecil, kg dari tiket timbang)
$spbKg = ambilRincianPanenPremiSpb("select d.nospb, d.blok, sum(d.jjg) as jjg, sum(d.kgwbnetto) as kg, h.posting
    from ".$dbname.".kebun_spbdt_detail d
    inner join ".$dbname.".kebun_spbht h on d.nospb=h.nospb
    where d.indukblok=? and d.tanggalpanen=? and h.tujuan<>'4'"
    .($statusposting == 'posting' ? " and h.posting='1'" : "")."
    group by d.nospb, d.blok, h.posting
    order by d.nospb, d.blok", array($blok, $tgl));

#nama karyawan
$idKary = array();
foreach (array($kp, $pr, $spb) as $list) {
    foreach ($list as $bar) {
        if ($bar['karyawanid'] != '') {
            $idKary[$bar['karyawanid']] = $bar['karyawanid'];
        }
    }
}
$namaKary = array();
if (count($idKary) > 0) {
    $tanda = implode(',', array_fill(0, count($idKary), '?'));
    foreach (ambilRincianPanenPremiSpb("select karyawanid, nik, namakaryawan from ".$dbname.".datakaryawan where karyawanid in (".$tanda.")", array_values($idKary)) as $bar) {
        $namaKary[$bar['karyawanid']] = $bar['nik']." - ".$bar['namakaryawan'];
    }
}
function namaKaryPanenPremiSpb($id)
{
    global $namaKary;
    return isset($namaKary[$id]) ? $namaKary[$id] : $id;
}
function statusPanenPremiSpb($v)
{
    return ($v == '1') ? 'Posted' : "<font color=red>Belum Posting</font>";
}

$tot = array();
foreach (array('kp' => $kp, 'pr' => $pr, 'spb' => $spb) as $k => $list) {
    $tot[$k] = array('jjg' => 0, 'kg' => 0);
    foreach ($list as $bar) {
        $tot[$k]['jjg'] += $bar['jjg'];
        $tot[$k]['kg'] += $bar['kg'];
    }
}

#janjang SPB yang dibandingkan = hasil Ambil Kg Timbangan (sama dengan tab Pembanding)
$totInputSpb = 0;
foreach ($spb as $bar) {
    $totInputSpb += $bar['jjg'];
}
$tot['spb'] = array('jjg' => 0, 'kg' => 0);
foreach ($spbKg as $bar) {
    $tot['spb']['jjg'] += $bar['jjg'];
    $tot['spb']['kg'] += $bar['kg'];
}

#ringkasan
echo "<fieldset><legend>Ringkasan Blok ".$blok." Tanggal ".$tglInput."</legend>
<table class=sortable cellspacing=1 cellpadding=2 border=0>
<thead><tr class=rowheader>
    <th align=center>Sumber</th><th align=center>".$_SESSION['lang']['jjg']."</th><th align=center>".$_SESSION['lang']['kg']."</th><th align=center>Selisih Jjg vs Keg Panen</th>
</tr></thead><tbody>";
foreach (array('kp' => 'Kegiatan Panen', 'pr' => 'Premi Pemanen', 'spb' => 'SPB (hasil Ambil Kg Timbangan)') as $k => $label) {
    $sel = $tot[$k]['jjg'] - $tot['kp']['jjg'];
    echo "<tr class=rowcontent><td>".$label."</td>
        <td align=right>".number_format($tot[$k]['jjg'], (abs($tot[$k]['jjg'] - round($tot[$k]['jjg'])) < 0.005 ? 0 : 2))."</td>
        <td align=right>".number_format($tot[$k]['kg'], 2)."</td>
        <td align=right>".($k == 'kp' ? "" : (round($sel, 2) != 0 ? "<font color=red>".number_format($sel)."</font>" : "0"))."</td></tr>";
}
echo "</tbody></table></fieldset>";

#1. Kegiatan Panen
echo "<fieldset><legend>Kegiatan Panen (".count($kp)." baris)</legend>
<table class=sortable cellspacing=1 cellpadding=2 border=0 width=100%>
<thead><tr class=rowheader>
    <th align=center>".$_SESSION['lang']['nourut']."</th><th align=center>No Transaksi</th><th align=center>No BKM</th>
    <th align=center>".$_SESSION['lang']['namakaryawan']."</th><th align=center>TPH</th>
    <th align=center>".$_SESSION['lang']['jjg']."</th><th align=center>".$_SESSION['lang']['kg']."</th><th align=center>".$_SESSION['lang']['status']."</th>
</tr></thead><tbody>";
$no = 0;
foreach ($kp as $bar) {
    $no++;
    echo "<tr class=rowcontent><td align=center>".$no."</td><td>".$bar['notransaksi']."</td><td>".$bar['nobkm']."</td>
        <td>".namaKaryPanenPremiSpb($bar['karyawanid'])."</td><td>".$bar['tph']."</td>
        <td align=right>".number_format($bar['jjg'])."</td><td align=right>".number_format($bar['kg'])."</td>
        <td align=center>".statusPanenPremiSpb($bar['jurnal'])."</td></tr>";
}
if ($no == 0) {
    echo "<tr class=rowcontent><td colspan=8 align=center>Tidak ada data</td></tr>";
}
echo "<tr bgcolor=#E0ECF8 style='font-weight:bold;'><td colspan=5>".$_SESSION['lang']['total']."</td>
    <td align=right>".number_format($tot['kp']['jjg'])."</td><td align=right>".number_format($tot['kp']['kg'])."</td><td></td></tr>";
echo "</tbody></table></fieldset>";

#2. Premi Pemanen
echo "<fieldset><legend>Premi Pemanen (".count($pr)." baris)</legend>
<table class=sortable cellspacing=1 cellpadding=2 border=0 width=100%>
<thead><tr class=rowheader>
    <th align=center>".$_SESSION['lang']['nourut']."</th><th align=center>No Transaksi Premi</th><th align=center>No SPB</th>
    <th align=center>".$_SESSION['lang']['namakaryawan']."</th>
    <th align=center>".$_SESSION['lang']['jjg']."</th><th align=center>".$_SESSION['lang']['kg']."</th><th align=center>".$_SESSION['lang']['status']."</th>
</tr></thead><tbody>";
$no = 0;
foreach ($pr as $bar) {
    $no++;
    echo "<tr class=rowcontent><td align=center>".$no."</td><td>".$bar['notransaksi']."</td><td>".$bar['nospb']."</td>
        <td>".namaKaryPanenPremiSpb($bar['karyawanid'])."</td>
        <td align=right>".number_format($bar['jjg'])."</td><td align=right>".number_format($bar['kg'])."</td>
        <td align=center>".statusPanenPremiSpb($bar['posting'])."</td></tr>";
}
if ($no == 0) {
    echo "<tr class=rowcontent><td colspan=7 align=center>Tidak ada data</td></tr>";
}
echo "<tr bgcolor=#E0ECF8 style='font-weight:bold;'><td colspan=4>".$_SESSION['lang']['total']."</td>
    <td align=right>".number_format($tot['pr']['jjg'])."</td><td align=right>".number_format($tot['pr']['kg'])."</td><td></td></tr>";
echo "</tbody></table></fieldset>";

#3. SPB per TPH (input SPB)
echo "<fieldset><legend>SPB per TPH - input SPB (".count($spb)." baris)</legend>
<table class=sortable cellspacing=1 cellpadding=2 border=0 width=100%>
<thead><tr class=rowheader>
    <th align=center>".$_SESSION['lang']['nourut']."</th><th align=center>No SPB</th><th align=center>Tgl SPB</th>
    <th align=center>TPH</th><th align=center>Pemanen</th>
    <th align=center>".$_SESSION['lang']['jjg']."</th><th align=center>".$_SESSION['lang']['status']."</th>
</tr></thead><tbody>";
$no = 0;
foreach ($spb as $bar) {
    $no++;
    echo "<tr class=rowcontent><td align=center>".$no."</td><td>".$bar['nospb']."</td><td align=center>".tanggalnormal($bar['tanggal'])."</td>
        <td>".$bar['tph']."</td><td>".namaKaryPanenPremiSpb($bar['karyawanid'])."</td>
        <td align=right>".number_format($bar['jjg'])."</td>
        <td align=center>".statusPanenPremiSpb($bar['posting'])."</td></tr>";
}
if ($no == 0) {
    echo "<tr class=rowcontent><td colspan=7 align=center>Tidak ada data</td></tr>";
}
echo "<tr bgcolor=#E0ECF8 style='font-weight:bold;'><td colspan=5>".$_SESSION['lang']['total']."</td>
    <td align=right>".number_format($totInputSpb)."</td><td></td></tr>";
echo "</tbody></table></fieldset>";

#4. SPB hasil Ambil Kg Timbangan
echo "<fieldset><legend>SPB hasil Ambil Kg Timbangan per blok kecil (".count($spbKg)." baris)</legend>
<table class=sortable cellspacing=1 cellpadding=2 border=0 width=100%>
<thead><tr class=rowheader>
    <th align=center>".$_SESSION['lang']['nourut']."</th><th align=center>No SPB</th><th align=center>Blok</th>
    <th align=center>".$_SESSION['lang']['jjg']."</th><th align=center>Kg Netto</th><th align=center>".$_SESSION['lang']['status']."</th>
</tr></thead><tbody>";
$no = 0;
foreach ($spbKg as $bar) {
    $no++;
    echo "<tr class=rowcontent><td align=center>".$no."</td><td>".$bar['nospb']."</td><td>".$bar['blok']."</td>
        <td align=right>".number_format($bar['jjg'], 2)."</td><td align=right>".number_format($bar['kg'], 2)."</td>
        <td align=center>".statusPanenPremiSpb($bar['posting'])."</td></tr>";
}
if ($no == 0) {
    echo "<tr class=rowcontent><td colspan=6 align=center>Tidak ada data (SPB belum diproses Ambil Kg Timbangan)</td></tr>";
}
echo "<tr bgcolor=#E0ECF8 style='font-weight:bold;'><td colspan=3>".$_SESSION['lang']['total']."</td>
    <td align=right>".number_format($tot['spb']['jjg'], 2)."</td><td align=right>".number_format($tot['spb']['kg'], 2)."</td><td></td></tr>";
echo "</tbody></table></fieldset>";
?>
