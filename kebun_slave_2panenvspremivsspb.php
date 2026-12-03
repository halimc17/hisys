<?php
/*
 * Laporan Kegiatan Panen vs Premi Pemanen vs SPB
 * Tab:
 *  - semua : Pembanding janjang per tanggal panen per blok (SPB blok kecil dijumlah ke bloknya)
 *            Kegiatan Panen : kebun_prestasi_vw, input panen asli (tanpa transaksi hasil posting premi)
 *            Premi Pemanen  : kebun_3premipemanen
 *            SPB            : kebun_spbdt_detail (hasil Ambil Kg Timbangan, sudah dipecah ke blok kecil),
 *                             tanpa SPB tujuan TPH Besar (4)
 *  - kp    : Detail Kegiatan Panen per karyawan per blok; kg, HK, upah, premi dari transaksi hasil proses premi
 *  - pr    : Detail Premi Pemanen per karyawan per SPB sampai status masuk gaji
 *  - spb   : Detail SPB hasil Ambil Kg Timbangan per blok kecil + no tiket timbang
 */
require_once('master_validation.php');
require_once('lib/zLib.php');

$proses = checkPostGet('proses', '');
#form dikirim dari salah satu tab (id field berakhiran nomor tab 0-3, pola kebun_2pemeliharaan.php)
$sfx = '';
for ($t = 0; $t <= 3; $t++) {
    if (checkPostGet('jenis'.$t, '') != '') {
        $sfx = (string)$t;
        break;
    }
}
$jenis         = checkPostGet('jenis'.$sfx, 'semua');
$kdorg         = checkPostGet('kdUnit'.$sfx, '');
$divisi        = checkPostGet('divisi'.$sfx, '');
$periode       = checkPostGet('periode'.$sfx, '');
$tgl1Input     = checkPostGet('tgl1'.$sfx, '');
$tgl2Input     = checkPostGet('tgl2'.$sfx, '');
$statusposting = checkPostGet('statusposting'.$sfx, 'semua');
$selisihsaja   = checkPostGet('selisihsaja'.$sfx, '0');
$kelompok      = checkPostGet('kelompok'.$sfx, 'tanggal');

#======================== Validasi ========================
if ($proses != 'preview' and $proses != 'excel' and $proses != 'pdf') {
    exit("Warning: Proses tidak dikenal");
}
$kelompokBoleh = array(
    'semua' => array('tanggal'),
    'kp'    => array('tanggal', 'karyawan'),
    'pr'    => array('tanggal', 'karyawan'),
    'spb'   => array('tanggal', 'nospb'),
);
if (!isset($kelompokBoleh[$jenis])) {
    exit("Warning: Jenis laporan tidak dikenal");
}
if (!in_array($kelompok, $kelompokBoleh[$jenis])) {
    exit("Warning: Pilihan subtotal tidak dikenal");
}
if ($kdorg == '') {
    exit("Warning: Kebun tidak boleh kosong");
}
#unit harus termasuk unit kebun yang boleh diakses user
$listKebun = getOrgDetail(23);
if (!is_array($listKebun) or !isset($listKebun[$kdorg])) {
    exit("Warning: Unit tidak valid atau tidak ada hak akses");
}
if ($divisi != '' and substr($divisi, 0, 4) != $kdorg) {
    exit("Warning: Divisi tidak sesuai dengan unit");
}
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
    exit("Warning: Periode tidak boleh kosong");
}
if ($tgl1Input == '' or $tgl2Input == '') {
    exit("Warning: Tanggal panen tidak boleh kosong");
}
if (!preg_match('/^\d{2}-\d{2}-\d{4}$/', $tgl1Input) or !preg_match('/^\d{2}-\d{2}-\d{4}$/', $tgl2Input)) {
    exit("Warning: Format tanggal tidak valid");
}
$tgl1 = substr($tgl1Input, 6, 4).'-'.substr($tgl1Input, 3, 2).'-'.substr($tgl1Input, 0, 2);
$tgl2 = substr($tgl2Input, 6, 4).'-'.substr($tgl2Input, 3, 2).'-'.substr($tgl2Input, 0, 2);
if (!checkdate((int)substr($tgl1, 5, 2), (int)substr($tgl1, 8, 2), (int)substr($tgl1, 0, 4))
    or !checkdate((int)substr($tgl2, 5, 2), (int)substr($tgl2, 8, 2), (int)substr($tgl2, 0, 4))) {
    exit("Warning: Tanggal tidak valid");
}
if (substr($tgl1, 0, 7) != $periode or substr($tgl2, 0, 7) != $periode) {
    exit("Warning: Tgl Panen harus di dalam periode ".$periode);
}
if ($tgl1 > $tgl2) {
    exit("Warning: Tanggal pertama tidak boleh lebih besar dari tanggal kedua");
}
$jumlahHari = (int)round((strtotime($tgl2) - strtotime($tgl1)) / 86400) + 1;
if ($jumlahHari > 31) {
    exit("Warning: Rentang tanggal maksimal 31 hari");
}
if ($statusposting != 'posting') {
    $statusposting = 'semua';
}
$selisihsaja = ($selisihsaja == '1') ? '1' : '0';

#filter lokasi blok: divisi bila diisi, kalau tidak seluruh unit
$likeBlok = ($divisi != '' ? $divisi : $kdorg).'%';

#transaksi kebun_prestasi yang berasal dari posting Premi Pemanen (noreferensi = no transaksi premi)
$sqlDariPremi = "select 1 from ".$dbname.".kebun_aktifitas k
            inner join ".$dbname.".kebun_3premipemanen p on p.notransaksi=k.noreferensi
            where k.notransaksi=v.notransaksi";

#nama tujuan SPB (sama dengan kebun_slave_save_spb.php)
$arrTujuan = array('0' => 'Internal', '1' => 'Afiliasi', '3' => 'External', '4' => 'TPH Besar');

#======================== Fungsi umum ========================
function ambilBarisPanenPremiSpb($sql, $param)
{
    global $owlPDO;
    $st = $owlPDO->prepare($sql);
    if (!$st or !$st->execute($param)) {
        $err = $st ? $st->errorInfo() : $owlPDO->errorInfo();
        exit("Error: Gagal ambil data : ".(isset($err[2]) ? $err[2] : ''));
    }
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

#nama karyawan (nik - nama) untuk kumpulan karyawanid
function namaKaryawanPanenPremiSpb($ids)
{
    global $dbname;
    $hasil = array();
    $ids = array_values(array_unique(array_filter($ids, 'strlen')));
    foreach (array_chunk($ids, 500) as $potong) {
        $tanda = implode(',', array_fill(0, count($potong), '?'));
        foreach (ambilBarisPanenPremiSpb("select karyawanid, nik, namakaryawan from ".$dbname.".datakaryawan where karyawanid in (".$tanda.")", $potong) as $bar) {
            $hasil[$bar['karyawanid']] = $bar['nik']." - ".$bar['namakaryawan'];
        }
    }
    return $hasil;
}

#format angka: nol tampil "-"; jjg tanpa desimal kecuali hasil proporsi (pecahan)
function nilaiSelPanenPremiSpb($v, $fmt)
{
    if ($fmt == 'text') {
        return ($v === null or $v === '') ? '' : $v;
    }
    $v = (float)$v;
    if ($fmt == 'jjg') {
        $dec = (abs($v - round($v)) < 0.005) ? 0 : 2;
    } else if ($fmt == 'kg' or $fmt == 'hk' or $fmt == 'dec2') {
        $dec = 2;
    } else {
        $dec = 0;
    }
    if (round($v, $dec) == 0) {
        return '-';
    }
    return number_format($v, $dec);
}

function statusPostingPanenPremiSpb($v)
{
    return ($v == '1') ? 'Posted' : 'Belum Posting';
}

#nama organisasi, tahun tanam dan induk blok (dipakai semua tab)
$namaOrg = makeOption($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi', "kodeorganisasi like '".$kdorg."%'");
$thnTanam = array();
$indukBlok = array();
foreach (ambilBarisPanenPremiSpb("select kodeorg, indukblok, tahuntanam from ".$dbname.".setup_blok where kodeorg like ?", array($kdorg.'%')) as $bar) {
    $thnTanam[$bar['kodeorg']] = $bar['tahuntanam'];
    if ($bar['indukblok'] != '') {
        $indukBlok[$bar['kodeorg']] = $bar['indukblok'];
    }
}
function blokBesarPanenPremiSpb($blok)
{
    global $indukBlok;
    return isset($indukBlok[$blok]) ? $indukBlok[$blok] : $blok;
}

$namaUnit = isset($namaOrg[$kdorg]) ? $namaOrg[$kdorg] : $kdorg;
$judulTab = array(
    'semua' => 'Pembanding Kegiatan Panen vs Premi Pemanen vs SPB',
    'kp'    => 'Detail Kegiatan Panen',
    'pr'    => 'Detail Premi Pemanen',
    'spb'   => 'Detail SPB (Hasil Ambil Kg Timbangan)',
);
$judulFilter = "Kebun : ".$namaUnit
    ."  |  Divisi : ".($divisi != '' ? (isset($namaOrg[$divisi]) ? $namaOrg[$divisi] : $divisi) : "Seluruhnya")
    ."  |  Tgl Panen : ".tanggalnormal($tgl1)." s/d ".tanggalnormal($tgl2)
    ."  |  Status : ".($statusposting == 'posting' ? "Posted" : "Seluruhnya");

$styleTabel = "style='font-size:12px;' cellspacing=1 cellpadding=5 class=sortable";
function thPanenPremiSpb($label, $proses, $atribut = '')
{
    $sticky = ($proses == 'preview') ? " style='position:sticky;top:0;z-index:3;'" : "";
    return "<th align=center".$atribut.$sticky.">".$label."</th>";
}

#======================== Tab detail: tabel, subtotal per kelompok ========================
#$kolom: list array(key, label, align, format, ditotal, bobot lebar PDF[, judul kelompok header[, label PDF]])
#         kolom tanpa judul kelompok tampil rowspan 2 bila tabel memakai header dua tingkat
#baris boleh punya '_merah' => array(key => true) untuk menandai sel berwarna merah
#$rows : baris yang sudah urut, tiap baris punya '_grup' (label kelompok subtotal)
#         dan boleh punya '_grup2' (label subtotal tingkat dalam, di dalam '_grup')
function tabelDetailPanenPremiSpb($kolom, $rows, $proses, $kolomLabel)
{
    global $styleTabel;
    $border = ($proses == 'excel') ? 1 : 0;
    #data-beku: kolom kiri (No + 2 kolom) tetap terlihat saat tabel digeser ke kanan (preview).
    #Sel kolom kiri diberi class bk1..bk3; posisinya diatur satu aturan CSS (tanpa loop per sel di browser)
    $h = "<table ".$styleTabel." border=".$border.($proses == 'preview' ? " data-beku=3" : "")."><thead><tr class=rowheader>";
    $adaKelompok = false;
    foreach ($kolom as $k) {
        if (isset($k[6]) and $k[6] != '') {
            $adaKelompok = true;
        }
    }
    if (!$adaKelompok) {
        $h .= thPanenPremiSpb($_SESSION['lang']['nomor'], $proses, " class=bk1");
        foreach ($kolom as $ki => $k) {
            $h .= thPanenPremiSpb($k[1], $proses, ($ki < 2 ? " class=bk".($ki + 2) : ""));
        }
        $h .= "</tr>";
    } else {
        $h .= thPanenPremiSpb($_SESSION['lang']['nomor'], $proses, " rowspan=2 class=bk1");
        $baris2 = "";
        $jml = count($kolom);
        for ($x = 0; $x < $jml; $x++) {
            $grup = isset($kolom[$x][6]) ? $kolom[$x][6] : '';
            if ($grup == '') {
                $h .= thPanenPremiSpb($kolom[$x][1], $proses, " rowspan=2".($x < 2 ? " class=bk".($x + 2) : ""));
                continue;
            }
            $span = 0;
            while ($x + $span < $jml and isset($kolom[$x + $span][6]) and $kolom[$x + $span][6] == $grup) {
                $baris2 .= thPanenPremiSpb($kolom[$x + $span][1], $proses);
                $span++;
            }
            $h .= thPanenPremiSpb($grup, $proses, " colspan=".$span);
            $x += $span - 1;
        }
        $h .= "</tr><tr class=rowheader>".$baris2."</tr>";
    }
    $h .= "</thead><tbody>";
    if (count($rows) == 0) {
        return $h."<tr class=rowcontent><td colspan=".(count($kolom) + 1)." align=center>Tidak ada data</td></tr></tbody></table>";
    }
    $no = 0;
    $grand = array();
    $sub = array();
    $sub2 = array();
    $jml2 = 0;
    $grupAktif = null;
    $grup2Aktif = null;
    $adaGrup2 = isset($rows[0]['_grup2']);
    foreach ($rows as $bar) {
        $ganti1 = ($grupAktif !== null and $bar['_grup'] !== $grupAktif);
        $ganti2 = ($adaGrup2 and $grup2Aktif !== null and ($ganti1 or $bar['_grup2'] !== $grup2Aktif));
        if ($ganti2) {
            #subtotal dalam hanya ditampilkan kalau isinya lebih dari 1 baris
            if ($jml2 > 1) {
                $h .= barisTotalDetailPanenPremiSpb($kolom, $sub2, "Subtotal ".$grup2Aktif, "#F4ECF7", $kolomLabel);
            }
            $sub2 = array();
            $jml2 = 0;
        }
        if ($ganti1) {
            $h .= barisTotalDetailPanenPremiSpb($kolom, $sub, "Subtotal ".$grupAktif, "#E8DAEF", $kolomLabel);
            $sub = array();
        }
        $grupAktif = $bar['_grup'];
        $grup2Aktif = $adaGrup2 ? $bar['_grup2'] : null;
        $jml2++;
        $no++;
        $h .= "<tr class=rowcontent><td align=center class=bk1>".$no."</td>";
        foreach ($kolom as $ki => $k) {
            $isi = isset($bar[$k[0]]) ? $bar[$k[0]] : '';
            $merah = isset($bar['_merah'][$k[0]]) ? " style='color:#C00000;font-weight:bold;'" : "";
            $h .= "<td align=".$k[2]." nowrap".$merah.($ki < 2 ? " class=bk".($ki + 2) : "").">".nilaiSelPanenPremiSpb($isi, $k[3])."</td>";
            if ($k[4]) {
                $sub[$k[0]] = (isset($sub[$k[0]]) ? $sub[$k[0]] : 0) + (float)$isi;
                $sub2[$k[0]] = (isset($sub2[$k[0]]) ? $sub2[$k[0]] : 0) + (float)$isi;
                $grand[$k[0]] = (isset($grand[$k[0]]) ? $grand[$k[0]] : 0) + (float)$isi;
            }
        }
        $h .= "</tr>";
    }
    if ($adaGrup2 and $jml2 > 1) {
        $h .= barisTotalDetailPanenPremiSpb($kolom, $sub2, "Subtotal ".$grup2Aktif, "#F4ECF7", $kolomLabel);
    }
    $h .= barisTotalDetailPanenPremiSpb($kolom, $sub, "Subtotal ".$grupAktif, "#E8DAEF", $kolomLabel);
    $h .= barisTotalDetailPanenPremiSpb($kolom, $grand, "T O T A L", "#27ED1C", $kolomLabel);
    return $h."</tbody></table>";
}

#baris subtotal/total: label menutup kolom no + $kolomLabel kolom pertama
function barisTotalDetailPanenPremiSpb($kolom, $total, $label, $bg, $kolomLabel)
{
    $h = "<tr class=rowcontent style='background-color:".$bg.";font-weight:bold;'><td colspan=".($kolomLabel + 1).">".$label."</td>";
    foreach ($kolom as $i => $k) {
        if ($i < $kolomLabel) {
            continue;
        }
        $h .= "<td align=".$k[2]." nowrap>".($k[4] ? nilaiSelPanenPremiSpb(isset($total[$k[0]]) ? $total[$k[0]] : 0, $k[3]) : "")."</td>";
    }
    return $h."</tr>";
}

#lebar kolom PDF: kolom No tetap, sisanya dibagi sesuai bobot ($k[5])
function lebarPdfPanenPremiSpb($i, $width)
{
    global $kolomPdfPPS;
    $no = 0.025 * $width;
    if ($i < 0) {
        return $no;
    }
    $bobot = 0;
    foreach ($kolomPdfPPS as $k) {
        $bobot += $k[5];
    }
    return ($width - $no) * $kolomPdfPPS[$i][5] / $bobot;
}

function totalPdfPanenPremiSpb($pdf, $kolom, $total, $label, $kolomLabel, $width, $height, $abu)
{
    $pdf->SetFont('Arial', 'B', 6);
    $pdf->SetFillColor($abu, $abu, $abu);
    $lebarLabel = lebarPdfPanenPremiSpb(-1, $width);
    for ($i = 0; $i < $kolomLabel; $i++) {
        $lebarLabel += lebarPdfPanenPremiSpb($i, $width);
    }
    $pdf->Cell($lebarLabel, $height, $label, 1, 0, 'L', 1);
    $akhir = count($kolom) - 1;
    foreach ($kolom as $i => $k) {
        if ($i < $kolomLabel) {
            continue;
        }
        $pdf->Cell(lebarPdfPanenPremiSpb($i, $width), $height, ($k[4] ? nilaiSelPanenPremiSpb(isset($total[$k[0]]) ? $total[$k[0]] : 0, $k[3]) : ''), 1, ($i == $akhir ? 1 : 0), 'R', 1);
    }
}

#kop + header kolom PDF (pola kebun_slave_3premipemanenv3_spb_pdf.php)
if ($proses == 'pdf') {
    require_once('lib/fpdf.php');
    $ptkode = getindukPT($kdorg);
    $hdpt = setheadreport($ptkode, $ptkode);

    class PDFPanenPremiSpb extends FPDF
    {
        function Header()
        {
            global $hdpt, $judulFilter, $judulTab, $jenis, $kolomPdfPPS;
            $width = $this->w - $this->lMargin - $this->rMargin;
            $height = 11;
            if (file_exists($hdpt['logo'])) {
                $this->Image($hdpt['logo'], $this->lMargin, $this->tMargin, 42);
            }
            $this->SetFont('Arial', 'B', 10);
            $this->SetXY($this->lMargin + 50, $this->tMargin + 6);
            $this->Cell(400, 12, $hdpt['nama'], 0, 1, 'L');
            $this->SetY($this->tMargin + 40);
            $this->SetFont('Arial', 'B', 11);
            $this->Cell($width, $height, $judulTab[$jenis], 0, 1, 'C');
            $this->SetFont('Arial', '', 8);
            $this->Cell($width, $height, $judulFilter, 0, 1, 'C');
            $this->Ln(2);
            $this->SetFont('Arial', 'B', 6);
            $this->SetFillColor(220, 220, 220);
            $this->Cell(lebarPdfPanenPremiSpb(-1, $width), 2 * $height, 'No', 1, 0, 'C', 1);
            $akhir = count($kolomPdfPPS) - 1;
            $x = $this->GetX();
            $y = $this->GetY();
            foreach ($kolomPdfPPS as $i => $k) {
                $w = lebarPdfPanenPremiSpb($i, $width);
                $this->SetXY($x, $y);
                $this->Rect($x, $y, $w, 2 * $height, 'DF');
                #label PDF (indeks 7) dipakai bila ada, karena PDF tanpa header kelompok
                $lbl = isset($k[7]) ? $k[7] : $k[1];
                $this->MultiCell($w, ($this->GetStringWidth($lbl) > $w - 2 ? $height : 2 * $height), $lbl, 0, 'C');
                $x += $w;
            }
            $this->SetXY($this->lMargin, $y + 2 * $height);
        }

        function Footer()
        {
            $this->SetY(-15);
            $this->SetFont('Arial', 'I', 7);
            $this->Cell(0, 10, 'Print Time: '.date('H:i:s, d/m/Y').' By: '.$_SESSION['empl']['name'].'   Page '.$this->PageNo(), 0, 0, 'L');
        }
    }
}

function pdfDetailPanenPremiSpb($kolom, $rows, $kolomLabel, $catatan)
{
    global $kolomPdfPPS;
    $kolomPdfPPS = $kolom;
    $pdf = new PDFPanenPremiSpb('L', 'pt', 'A4');
    $width = $pdf->w - $pdf->lMargin - $pdf->rMargin;
    $height = 10;
    $pdf->AddPage();
    $akhir = count($kolom) - 1;
    $no = 0;
    $grand = array();
    $sub = array();
    $sub2 = array();
    $jml2 = 0;
    $grupAktif = null;
    $grup2Aktif = null;
    $adaGrup2 = isset($rows[0]['_grup2']);
    foreach ($rows as $bar) {
        $ganti1 = ($grupAktif !== null and $bar['_grup'] !== $grupAktif);
        $ganti2 = ($adaGrup2 and $grup2Aktif !== null and ($ganti1 or $bar['_grup2'] !== $grup2Aktif));
        if ($ganti2) {
            if ($jml2 > 1) {
                totalPdfPanenPremiSpb($pdf, $kolom, $sub2, 'Subtotal '.$grup2Aktif, $kolomLabel, $width, $height, 245);
            }
            $sub2 = array();
            $jml2 = 0;
        }
        if ($ganti1) {
            totalPdfPanenPremiSpb($pdf, $kolom, $sub, 'Subtotal '.$grupAktif, $kolomLabel, $width, $height, 235);
            $sub = array();
        }
        $grupAktif = $bar['_grup'];
        $grup2Aktif = $adaGrup2 ? $bar['_grup2'] : null;
        $jml2++;
        $no++;
        $pdf->SetFont('Arial', '', 6);
        $pdf->Cell(lebarPdfPanenPremiSpb(-1, $width), $height, $no, 1, 0, 'C');
        foreach ($kolom as $i => $k) {
            $isi = isset($bar[$k[0]]) ? $bar[$k[0]] : '';
            $pdf->Cell(lebarPdfPanenPremiSpb($i, $width), $height, nilaiSelPanenPremiSpb($isi, $k[3]), 1, ($i == $akhir ? 1 : 0), ($k[2] == 'right' ? 'R' : ($k[2] == 'center' ? 'C' : 'L')));
            if ($k[4]) {
                $sub[$k[0]] = (isset($sub[$k[0]]) ? $sub[$k[0]] : 0) + (float)$isi;
                $sub2[$k[0]] = (isset($sub2[$k[0]]) ? $sub2[$k[0]] : 0) + (float)$isi;
                $grand[$k[0]] = (isset($grand[$k[0]]) ? $grand[$k[0]] : 0) + (float)$isi;
            }
        }
    }
    if ($no == 0) {
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell($width, $height, 'Tidak ada data', 1, 1, 'C');
    } else {
        if ($adaGrup2 and $jml2 > 1) {
            totalPdfPanenPremiSpb($pdf, $kolom, $sub2, 'Subtotal '.$grup2Aktif, $kolomLabel, $width, $height, 245);
        }
        totalPdfPanenPremiSpb($pdf, $kolom, $sub, 'Subtotal '.$grupAktif, $kolomLabel, $width, $height, 235);
        totalPdfPanenPremiSpb($pdf, $kolom, $grand, 'TOTAL', $kolomLabel, $width, $height, 200);
    }
    if ($catatan != '') {
        $pdf->Ln(4);
        $pdf->SetFont('Arial', 'I', 7);
        $pdf->MultiCell($width, 9, $catatan);
    }
    $pdf->Output();
}

#simpan isi HTML ke file excel (pola laporan HISYS lain)
function simpanExcelPanenPremiSpb($isi)
{
    global $jenis, $kdorg, $tgl1, $tgl2;
    $isi .= "<br>Print Time : ".date('H:i:s, d/m/Y')."<br>By : ".$_SESSION['empl']['name'];
    $nop_ = "panen_vs_premi_vs_spb_".$jenis."_".$kdorg."_".str_replace('-', '', $tgl1)."_".str_replace('-', '', $tgl2);
    $handle = fopen("tempExcel/".$nop_.".xls", 'w');
    if (!$handle or !fwrite($handle, $isi)) {
        echo "<script language=javascript1.2>parent.window.alert('Gagal membuat file excel');</script>";
        exit;
    }
    fclose($handle);
    echo "<script language=javascript1.2>window.location='tempExcel/".$nop_.".xls';</script>";
}

function judulHtmlPanenPremiSpb()
{
    global $judulTab, $jenis, $judulFilter;
    return "<div style='margin:2px 0 6px 0;font-size:12px;'><b>".$judulTab[$jenis]."</b><br>".$judulFilter."</div>";
}

#keluarkan hasil tab detail sesuai proses (preview / excel / pdf)
function keluarkanDetailPanenPremiSpb($kolom, $rows, $kolomLabel, $catatan)
{
    global $proses;
    if ($proses == 'pdf') {
        pdfDetailPanenPremiSpb($kolom, $rows, $kolomLabel, $catatan);
        return;
    }
    $isi = judulHtmlPanenPremiSpb()
        .tabelDetailPanenPremiSpb($kolom, $rows, $proses, $kolomLabel)
        .($catatan != '' ? "<div style='margin-top:6px;font-size:11px;'><i>".$catatan."</i></div>" : "");
    if ($proses == 'preview') {
        echo $isi;
        return;
    }
    simpanExcelPanenPremiSpb($isi);
}

#urutkan baris: kunci kelompok dulu, lalu kunci urut lain
function urutBarisPanenPremiSpb(&$rows, $kunci)
{
    usort($rows, function ($a, $b) use ($kunci) {
        foreach ($kunci as $k) {
            $x = isset($a[$k]) ? (string)$a[$k] : '';
            $y = isset($b[$k]) ? (string)$b[$k] : '';
            if ($x != $y) {
                return strcmp($x, $y);
            }
        }
        return 0;
    });
}

#======================== Tab Detail Kegiatan Panen ========================
if ($jenis == 'kp') {
    #1. input panen asli per karyawan per blok (tanpa pecahan TPH)
    $input = ambilBarisPanenPremiSpb("select v.tanggal, v.notransaksi, v.kodeorg as blok, v.nikmandor, v.karyawanid,
            sum(v.hasilkerja) as jjg, sum(v.brondolan) as brondolan, v.jurnal
        from ".$dbname.".kebun_prestasi_vw v
        where v.kodeorg like ? and v.tanggal between ? and ?
        and not exists (".$sqlDariPremi.")"
        .($statusposting == 'posting' ? " and v.jurnal='1'" : "")."
        group by v.tanggal, v.notransaksi, v.kodeorg, v.nikmandor, v.karyawanid, v.jurnal", array($likeBlok, $tgl1, $tgl2));
    #2. transaksi hasil posting Premi Pemanen: di sini kg, HK, upah, premi dan denda panen tercatat
    $dariPremi = ambilBarisPanenPremiSpb("select v.tanggal, v.notransaksi, v.kodeorg as blok, v.karyawanid,
            sum(v.hasilkerja) as jjg, sum(v.hasilkerjakg) as kg, sum(v.jumlahhk) as hk, sum(v.upahkerja) as upah,
            sum(v.upahpremilebihbasis) as premilb, sum(v.premibrondol) as premibrd, sum(v.rupiahpenalty) as denda
        from ".$dbname.".kebun_prestasi_vw v
        where v.kodeorg like ? and v.tanggal between ? and ?
        and exists (".$sqlDariPremi.")"
        .($statusposting == 'posting' ? " and v.jurnal='1'" : "")."
        group by v.tanggal, v.notransaksi, v.kodeorg, v.karyawanid", array($likeBlok, $tgl1, $tgl2));

    #gabung per tanggal + blok + karyawan
    $gabung = array();
    $ids = array();
    $kosong = array('jjg' => 0, 'brondolan' => 0, 'jjgpremi' => 0, 'kg' => 0, 'hk' => 0, 'upah' => 0, 'premilb' => 0, 'premibrd' => 0, 'denda' => 0);
    foreach ($input as $bar) {
        $kunci = substr($bar['tanggal'], 0, 10).'|'.$bar['blok'].'|'.$bar['karyawanid'];
        if (!isset($gabung[$kunci])) {
            $gabung[$kunci] = array_merge($kosong, array('tanggal' => substr($bar['tanggal'], 0, 10), 'blok' => $bar['blok'], 'karyawanid' => $bar['karyawanid'],
                'nikmandor' => $bar['nikmandor'], 'notrans' => array(), 'notranspremi' => array(), 'jurnal' => array()));
        }
        $gabung[$kunci]['notrans'][$bar['notransaksi']] = $bar['notransaksi'];
        $gabung[$kunci]['jurnal'][] = $bar['jurnal'];
        $gabung[$kunci]['jjg'] += $bar['jjg'];
        $gabung[$kunci]['brondolan'] += $bar['brondolan'];
        $ids[] = $bar['karyawanid'];
        $ids[] = $bar['nikmandor'];
    }
    foreach ($dariPremi as $bar) {
        $kunci = substr($bar['tanggal'], 0, 10).'|'.$bar['blok'].'|'.$bar['karyawanid'];
        if (!isset($gabung[$kunci])) {
            $gabung[$kunci] = array_merge($kosong, array('tanggal' => substr($bar['tanggal'], 0, 10), 'blok' => $bar['blok'], 'karyawanid' => $bar['karyawanid'],
                'nikmandor' => '', 'notrans' => array(), 'notranspremi' => array(), 'jurnal' => array()));
        }
        $gabung[$kunci]['notranspremi'][$bar['notransaksi']] = $bar['notransaksi'];
        foreach (array('kg', 'hk', 'upah', 'premilb', 'premibrd', 'denda') as $k) {
            $gabung[$kunci][$k] += $bar[$k];
        }
        $gabung[$kunci]['jjgpremi'] += $bar['jjg'];
        $ids[] = $bar['karyawanid'];
    }
    $nama = namaKaryawanPanenPremiSpb($ids);
    $rows = array();
    foreach ($gabung as $bar) {
        $bar['tgl'] = tanggalnormal($bar['tanggal']);
        $bar['mandor'] = isset($nama[$bar['nikmandor']]) ? $nama[$bar['nikmandor']] : $bar['nikmandor'];
        $bar['karyawan'] = isset($nama[$bar['karyawanid']]) ? $nama[$bar['karyawanid']] : $bar['karyawanid'];
        $bar['notransaksi'] = implode(', ', $bar['notrans']);
        $bar['notransaksipremi'] = implode(', ', $bar['notranspremi']);
        $bar['total'] = $bar['upah'] + $bar['premilb'] + $bar['premibrd'] - $bar['denda'];
        if (count($bar['notrans']) == 0) {
            $bar['status'] = 'Tidak ada input panen';
        } else {
            $bar['status'] = in_array('0', $bar['jurnal']) ? 'Belum Posting' : 'Posted';
        }
        #Per Tanggal: total per blok di dalam total per tanggal; Per Karyawan: total per tanggal di dalam total per orang
        if ($kelompok == 'karyawan') {
            $bar['_grup'] = $bar['karyawan'];
            $bar['_grup2'] = 'Tgl '.$bar['tgl'];
        } else {
            $bar['_grup'] = $bar['tgl'];
            $bar['_grup2'] = 'Blok '.$bar['blok'];
        }
        $rows[] = $bar;
    }
    urutBarisPanenPremiSpb($rows, ($kelompok == 'karyawan') ? array('karyawan', 'tanggal', 'blok') : array('tanggal', 'blok', 'karyawan'));
    #key, label, align, format, ditotal, bobot lebar PDF
    $kolom = array(
        array('tgl', 'Tanggal', 'center', 'text', false, 5),
        array('blok', 'Blok', 'left', 'text', false, 5),
        array('mandor', 'Mandor', 'left', 'text', false, 10),
        array('karyawan', 'Karyawan', 'left', 'text', false, 11),
        array('notransaksi', 'No Transaksi Panen', 'left', 'text', false, 10),
        array('jjg', 'Jjg', 'right', 'jjg', true, 3),
        array('brondolan', 'Brondolan (Kg)', 'right', 'kg', true, 4),
        array('status', 'Status', 'center', 'text', false, 5),
    );
    keluarkanDetailPanenPremiSpb($kolom, $rows, 5, "Jjg dan brondolan dari input Kegiatan Panen.");
    exit;
}

#======================== Tab Detail Premi Pemanen ========================
if ($jenis == 'pr') {
    $rows = ambilBarisPanenPremiSpb("select notransaksi, periode, tanggalpanen, nospb, mandor, karyawanid, blok,
            sum(jjgbuahbesar+jjgbuahkecil) as jjg, sum(kgbuahbesar+kgbuahkecil) as kg,
            sum(basisbuahbesar+basisbuahkecil) as basis, sum(hkbuahbesar+hkbuahkecil) as hk,
            sum(rphkbuahbesar+rphkbuahkecil) as rphk, sum(hkbuahbesarpot+hkbuahkecilpot) as hkpot,
            sum(rphkbuahbesarpot+rphkbuahkecilpot) as rphkpot,
            sum(lbbuahbesar+lbbuahkecil) as kglb, sum(rplbbuahbesar+rplbbuahkecil) as rplb,
            sum(brondolan) as brondolan, sum(rpbrondolan) as rpbrondolan, sum(dendapanen) as denda,
            sum((rplbbuahkecil+rplbbuahbesar)+(rphkbuahbesar+rphkbuahkecil)-(rphkbuahbesarpot+rphkbuahkecilpot)-dendapanen+rpbrondolan) as total,
            posting
        from ".$dbname.".kebun_3premipemanen
        where blok like ? and tanggalpanen between ? and ?"
        .($statusposting == 'posting' ? " and posting='1'" : "")."
        group by notransaksi, periode, tanggalpanen, nospb, mandor, karyawanid, blok, posting", array($likeBlok, $tgl1, $tgl2));
    $ids = array();
    $idKary = array();
    $periodeList = array();
    foreach ($rows as $bar) {
        $ids[] = $bar['karyawanid'];
        if ($bar['karyawanid'] != '') {
            $idKary[$bar['karyawanid']] = $bar['karyawanid'];
        }
        $periodeList[$bar['periode']] = $bar['periode'];
    }
    $nama = namaKaryawanPanenPremiSpb($ids);

    #status proses gaji per periode dan nilai Premi (32) / Penalti (34) di gaji
    $sudahGaji = array();
    $gajiKomp = array();
    if (count($periodeList) > 0 and count($idKary) > 0) {
        $tandaPrd = implode(',', array_fill(0, count($periodeList), '?'));
        foreach (ambilBarisPanenPremiSpb("select periode, sudahproses from ".$dbname.".sdm_5periodegaji where kodeorg=? and periode in (".$tandaPrd.")", array_merge(array($kdorg), array_values($periodeList))) as $bar) {
            $sudahGaji[$bar['periode']] = $bar['sudahproses'];
        }
        foreach (array_chunk(array_values($idKary), 500) as $potong) {
            $tandaK = implode(',', array_fill(0, count($potong), '?'));
            foreach (ambilBarisPanenPremiSpb("select karyawanid, periodegaji, idkomponen, sum(jumlah) as jumlah from ".$dbname.".sdm_gaji
                    where idkomponen in (32,34) and periodegaji in (".$tandaPrd.") and karyawanid in (".$tandaK.")
                    group by karyawanid, periodegaji, idkomponen", array_merge(array_values($periodeList), $potong)) as $bar) {
                $gajiKomp[$bar['karyawanid']][$bar['periodegaji']][$bar['idkomponen']] = $bar['jumlah'];
            }
        }
    }

    foreach ($rows as $i => $bar) {
        $bar['tgl'] = tanggalnormal($bar['tanggalpanen']);
        $bar['karyawan'] = isset($nama[$bar['karyawanid']]) ? $nama[$bar['karyawanid']] : $bar['karyawanid'];
        $bar['rphkbersih'] = $bar['rphk'] - $bar['rphkpot'];
        $bar['status'] = statusPostingPanenPremiSpb($bar['posting']);
        if ($bar['posting'] != '1') {
            $bar['gaji'] = 'Belum (premi belum posting)';
        } else if (isset($sudahGaji[$bar['periode']]) and $sudahGaji[$bar['periode']] == '1') {
            $k32 = isset($gajiKomp[$bar['karyawanid']][$bar['periode']][32]) ? $gajiKomp[$bar['karyawanid']][$bar['periode']][32] : 0;
            $k34 = isset($gajiKomp[$bar['karyawanid']][$bar['periode']][34]) ? $gajiKomp[$bar['karyawanid']][$bar['periode']][34] : 0;
            $bar['gaji'] = 'Sudah, gaji '.$bar['periode'].' (Premi '.number_format($k32).', Penalti '.number_format($k34).')';
        } else {
            $bar['gaji'] = 'Menunggu proses gaji '.$bar['periode'];
        }
        #Per Tanggal: total per orang di dalam total per tanggal; Per Karyawan: total per tanggal di dalam total per orang
        if ($kelompok == 'karyawan') {
            $bar['_grup'] = $bar['karyawan'];
            $bar['_grup2'] = 'Tgl '.$bar['tgl'];
        } else {
            $bar['_grup'] = $bar['tgl'];
            $bar['_grup2'] = $bar['karyawan'];
        }
        $rows[$i] = $bar;
    }
    urutBarisPanenPremiSpb($rows, ($kelompok == 'karyawan') ? array('karyawan', 'tanggalpanen', 'blok', 'nospb') : array('tanggalpanen', 'karyawan', 'blok', 'nospb'));
    $kolom = array(
        array('tgl', 'Tgl Panen', 'center', 'text', false, 5),
        array('notransaksi', 'No Transaksi Premi', 'left', 'text', false, 10),
        array('nospb', 'No SPB', 'left', 'text', false, 8),
        array('blok', 'Blok', 'left', 'text', false, 5),
        array('karyawan', 'Karyawan', 'left', 'text', false, 10),
        array('jjg', 'Jjg', 'right', 'jjg', true, 3),
        array('kg', 'Kg', 'right', 'kg', true, 4),
        array('basis', 'Basis (Kg)', 'right', 'kg', true, 4),
        array('hk', 'HK', 'right', 'hk', true, 3),
        array('rphk', 'Upah HK (Rp)', 'right', 'rp', true, 4),
        array('hkpot', 'HK Potongan', 'right', 'hk', true, 3),
        array('rphkpot', 'Potongan Upah HK (Rp)', 'right', 'rp', true, 4),
        array('kglb', 'Lebih Basis (Kg)', 'right', 'kg', true, 4),
        array('rplb', 'Premi Lebih Basis (Rp)', 'right', 'rp', true, 4),
        array('brondolan', 'Brondolan (Kg)', 'right', 'kg', true, 4),
        array('rpbrondolan', 'Premi Brondolan (Rp)', 'right', 'rp', true, 4),
        array('denda', 'Denda (Rp)', 'right', 'rp', true, 4),
        array('total', 'Total (Rp)', 'right', 'rp', true, 4),
        array('status', 'Status', 'center', 'text', false, 5),
        array('gaji', 'Masuk Gaji', 'left', 'text', false, 13),
    );
    $catatan = "HK Potongan: bagian HK yang dipotong karena hasil kg karyawan di tanggal itu belum mencapai basis (contoh: baru 80% basis, potongan 0,2 HK). "
        ."Potongan Upah HK = upah dari HK yang dipotong. Total = Upah HK - Potongan Upah HK + Premi Lebih Basis + Premi Brondolan - Denda. "
        ."Masuk Gaji: premi yang sudah diposting masuk ke proses gaji sebagai komponen Premi, denda sebagai komponen Penalti. "
        ."Nilai Premi/Penalti di kolom ini adalah total gaji karyawan sebulan (termasuk premi selain panen).";
    keluarkanDetailPanenPremiSpb($kolom, $rows, 5, $catatan);
    exit;
}

#======================== Tab Detail SPB (hasil Ambil Kg Timbangan) ========================
if ($jenis == 'spb') {
    $rows = ambilBarisPanenPremiSpb("select d.nospb, d.indukblok, d.blok, d.tanggalpanen, h.tanggal as tglspb, h.tujuan, h.posting,
            sum(d.jjg) as jjg, sum(d.brondolan) as brondolan, max(d.bjr) as bjr, sum(d.kgbjr) as kgbjr,
            sum(d.kgwb) as kgwb, sum(d.kgwbnetto) as kgwbnetto
        from ".$dbname.".kebun_spbdt_detail d
        inner join ".$dbname.".kebun_spbht h on d.nospb=h.nospb
        where d.indukblok like ? and d.tanggalpanen between ? and ?"
        .($statusposting == 'posting' ? " and h.posting='1'" : "")."
        group by d.nospb, d.indukblok, d.blok, d.tanggalpanen, h.tanggal, h.tujuan, h.posting", array($likeBlok, $tgl1, $tgl2));

    #tiket timbang per SPB: tujuan External pakai tiket millcode EXTM, selain itu tiket bukan EXTM (sama dengan Ambil Kg Timbangan)
    $listSpb = array();
    $tujuanSpb = array();
    foreach ($rows as $bar) {
        $listSpb[$bar['nospb']] = $bar['nospb'];
        $tujuanSpb[$bar['nospb']] = $bar['tujuan'];
    }
    $tiket = array();
    #tujuan External: SPB juga ditimbang di timbangan kebun (tiket bukan EXTM), disimpan terpisah untuk pembanding
    $tiketKebun = array();
    #total kg netto hasil Ambil Kg Timbangan per SPB (semua blok), untuk membagi kg timbangan kebun ke blok
    $nettoSpb = array();
    foreach (array_chunk(array_values($listSpb), 500) as $potong) {
        $tanda = implode(',', array_fill(0, count($potong), '?'));
        foreach (ambilBarisPanenPremiSpb("select nospb, sum(kgwbnetto) as netto from ".$dbname.".kebun_spbdt_detail
                where nospb in (".$tanda.") group by nospb", $potong) as $bar) {
            $nettoSpb[$bar['nospb']] = $bar['netto'];
        }
        foreach (ambilBarisPanenPremiSpb("select nospb, notransaksi, tanggal, millcode, beratbersih from ".$dbname.".pabrik_timbangan
                where nospb in (".$tanda.") order by tanggal", $potong) as $bar) {
            $extm = ($bar['millcode'] == 'EXTM');
            if ($tujuanSpb[$bar['nospb']] == '3' and !$extm) {
                if (!isset($tiketKebun[$bar['nospb']])) {
                    $tiketKebun[$bar['nospb']] = array('no' => array(), 'netto' => 0);
                }
                $tiketKebun[$bar['nospb']]['no'][] = $bar['notransaksi'];
                $tiketKebun[$bar['nospb']]['netto'] += $bar['beratbersih'];
                continue;
            }
            if (($tujuanSpb[$bar['nospb']] == '3') != $extm) {
                continue;
            }
            if (!isset($tiket[$bar['nospb']])) {
                $tiket[$bar['nospb']] = array('no' => array(), 'tgl' => substr($bar['tanggal'], 0, 10), 'netto' => 0);
            }
            $tiket[$bar['nospb']]['no'][] = $bar['notransaksi'];
            $tiket[$bar['nospb']]['netto'] += $bar['beratbersih'];
        }
    }

    foreach ($rows as $i => $bar) {
        $t = isset($tiket[$bar['nospb']]) ? $tiket[$bar['nospb']] : null;
        $bar['notiket'] = $t ? implode(', ', $t['no']) : 'Tidak ada tiket';
        $bar['tgltiket'] = $t ? tanggalnormal($t['tgl']) : '';
        #timbangan kebun (khusus tujuan External): kg dibagi ke blok sesuai porsi kg netto blok di SPB
        $tk = isset($tiketKebun[$bar['nospb']]) ? $tiketKebun[$bar['nospb']] : null;
        $bar['notiketkebun'] = $tk ? implode(', ', $tk['no']) : '';
        $bar['kgkebun'] = 0;
        $bar['selisihkebun'] = 0;
        if ($tk and isset($nettoSpb[$bar['nospb']]) and $nettoSpb[$bar['nospb']] > 0) {
            $bar['kgkebun'] = round($tk['netto'] * $bar['kgwbnetto'] / $nettoSpb[$bar['nospb']], 2);
            $bar['selisihkebun'] = $bar['kgkebun'] - $bar['kgwbnetto'];
            #selisih lebih dari 1% netto ditandai merah
            if (abs($bar['selisihkebun']) > 0.01 * abs($bar['kgwbnetto'])) {
                $bar['_merah'] = array('selisihkebun' => true);
            }
        }
        $bar['tglpanen'] = tanggalnormal($bar['tanggalpanen']);
        $bar['tglspb_n'] = tanggalnormal($bar['tglspb']);
        $bar['tujuan_n'] = isset($arrTujuan[$bar['tujuan']]) ? $arrTujuan[$bar['tujuan']] : $bar['tujuan'];
        $bar['thntanam'] = isset($thnTanam[$bar['blok']]) ? $thnTanam[$bar['blok']] : '';
        $bar['status'] = statusPostingPanenPremiSpb($bar['posting']);
        if ($kelompok == 'nospb') {
            $bar['_grup'] = 'SPB '.$bar['nospb'].($t ? ' (Tiket '.$bar['notiket'].', netto '.number_format($t['netto']).' Kg' : ' (tidak ada tiket timbang')
                .($tk ? '; Tiket Kebun '.$bar['notiketkebun'].', netto '.number_format($tk['netto']).' Kg)' : ')');
        } else {
            $bar['_grup'] = $bar['tglpanen'];
        }
        $rows[$i] = $bar;
    }
    urutBarisPanenPremiSpb($rows, ($kelompok == 'nospb') ? array('nospb', 'tanggalpanen', 'blok') : array('tanggalpanen', 'indukblok', 'blok', 'nospb'));
    #urutan: Tgl Panen dan No SPB di kiri (tetap terlihat saat digeser), lalu kelompok header
    $kolom = array(
        array('tglpanen', 'Tgl Panen', 'center', 'text', false, 5),
        array('nospb', 'No SPB', 'left', 'text', false, 8),
        array('tglspb_n', 'Tgl SPB', 'center', 'text', false, 5, 'SPB'),
        array('tujuan_n', 'Tujuan', 'center', 'text', false, 5, 'SPB'),
        array('indukblok', 'Blok Besar', 'left', 'text', false, 5, 'Blok'),
        array('blok', 'Blok', 'left', 'text', false, 5, 'Blok'),
        array('thntanam', 'Thn Tanam', 'center', 'text', false, 4, 'Blok'),
        array('jjg', 'Jjg', 'right', 'dec2', true, 4, 'Hasil Panen'),
        array('brondolan', 'Brondolan (Kg)', 'right', 'kg', true, 4, 'Hasil Panen'),
        array('bjr', 'BJR', 'right', 'dec2', false, 3, 'Hasil Panen'),
        array('kgbjr', 'Kg BJR', 'right', 'kg', true, 5, 'Hasil Panen'),
        array('notiket', 'No Tiket', 'left', 'text', false, 6, 'Timbang Eksternal (dipakai)', 'No Tiket Eksternal'),
        array('tgltiket', 'Tgl Timbang', 'center', 'text', false, 5, 'Timbang Eksternal (dipakai)'),
        array('kgwb', 'Bruto (Kg)', 'right', 'kg', true, 5, 'Timbang Eksternal (dipakai)', 'Bruto Eksternal (Kg)'),
        array('kgwbnetto', 'Netto (Kg)', 'right', 'kg', true, 5, 'Timbang Eksternal (dipakai)', 'Netto Eksternal (Kg)'),
        array('notiketkebun', 'No Tiket', 'left', 'text', false, 6, 'Timbang Kebun', 'No Tiket Kebun'),
        array('kgkebun', 'Netto (Kg)', 'right', 'kg', true, 5, 'Timbang Kebun', 'Netto Kebun (Kg)'),
        array('selisihkebun', 'Selisih Kebun - Eksternal (Kg)', 'right', 'kg', true, 5, 'Timbang Kebun'),
        array('status', 'Status', 'center', 'text', false, 5),
    );
    $catatan = "Data dari proses Ambil Kg Timbangan: janjang SPB dipecah ke blok kecil menurut tahun tanam, "
        ."lalu kg tiket timbang dibagi ke blok kecil sesuai Kg BJR. Subtotal per No SPB sama dengan netto tiket timbang. "
        ."SPB yang belum diproses Ambil Kg Timbangan belum tampil. "
        ."Tujuan External: Kg Timbang Netto dari tiket EXTM (sudah dipotong sortasi, dipakai di Ambil Kg Timbangan dan tab Pembanding); "
        ."Kg Timbang Kebun dari tiket timbangan kebun (berat bersih, tanpa potongan sortasi), dibagi ke blok sesuai porsi Kg Timbang Netto.";
    $catatan .= " Selisih kebun lebih dari 1% dari netto eksternal ditandai merah.";
    keluarkanDetailPanenPremiSpb($kolom, $rows, 7, $catatan);
    exit;
}

#======================== Tab Pembanding ========================
#$data[divisi][tanggal][blok besar] = array('r' => angka blok besar, 'kecil' => [blok kecil => angka])
$data = array();
function kosongPanenPremiSpb()
{
    return array('kp_jjg' => 0, 'pr_jjg' => 0, 'pr_kg' => 0, 'spb_jjg' => 0, 'spb_kg' => 0);
}
function tambahDataPanenPremiSpb($tgl, $blok, $besar, $nilai)
{
    global $data;
    $tgl = substr($tgl, 0, 10);
    $div = substr($besar, 0, 6);
    if (!isset($data[$div][$tgl][$besar])) {
        $data[$div][$tgl][$besar] = array('r' => kosongPanenPremiSpb(), 'kecil' => array());
    }
    foreach ($nilai as $k => $v) {
        $data[$div][$tgl][$besar]['r'][$k] += (float)$v;
    }
    if ($blok != $besar) {
        if (!isset($data[$div][$tgl][$besar]['kecil'][$blok])) {
            $data[$div][$tgl][$besar]['kecil'][$blok] = kosongPanenPremiSpb();
        }
        foreach ($nilai as $k => $v) {
            $data[$div][$tgl][$besar]['kecil'][$blok][$k] += (float)$v;
        }
    }
}

#1. Kegiatan Panen (input panen asli)
foreach (ambilBarisPanenPremiSpb("select v.tanggal, v.kodeorg as blok, sum(v.hasilkerja) as jjg
        from ".$dbname.".kebun_prestasi_vw v
        where v.kodeorg like ? and v.tanggal between ? and ?
        and not exists (".$sqlDariPremi.")"
        .($statusposting == 'posting' ? " and v.jurnal='1'" : "")."
        group by v.tanggal, v.kodeorg", array($likeBlok, $tgl1, $tgl2)) as $bar) {
    tambahDataPanenPremiSpb($bar['tanggal'], $bar['blok'], blokBesarPanenPremiSpb($bar['blok']), array('kp_jjg' => $bar['jjg']));
}

#2. Premi Pemanen
foreach (ambilBarisPanenPremiSpb("select tanggalpanen as tanggal, blok, sum(jjgbuahbesar+jjgbuahkecil) as jjg, sum(kgbuahbesar+kgbuahkecil) as kg
        from ".$dbname.".kebun_3premipemanen
        where blok like ? and tanggalpanen between ? and ?"
        .($statusposting == 'posting' ? " and posting='1'" : "")."
        group by tanggalpanen, blok", array($likeBlok, $tgl1, $tgl2)) as $bar) {
    tambahDataPanenPremiSpb($bar['tanggal'], $bar['blok'], blokBesarPanenPremiSpb($bar['blok']), array('pr_jjg' => $bar['jjg'], 'pr_kg' => $bar['kg']));
}

#3. SPB hasil Ambil Kg Timbangan (per blok kecil), tanpa tujuan TPH Besar
foreach (ambilBarisPanenPremiSpb("select d.tanggalpanen as tanggal, d.indukblok, d.blok, sum(d.jjg) as jjg, sum(d.kgwbnetto) as kg
        from ".$dbname.".kebun_spbdt_detail d
        inner join ".$dbname.".kebun_spbht h on d.nospb=h.nospb
        where d.indukblok like ? and d.tanggalpanen between ? and ?
        and h.tujuan<>'4'"
        .($statusposting == 'posting' ? " and h.posting='1'" : "")."
        group by d.tanggalpanen, d.indukblok, d.blok", array($likeBlok, $tgl1, $tgl2)) as $bar) {
    $besar = ($bar['indukblok'] != '') ? $bar['indukblok'] : blokBesarPanenPremiSpb($bar['blok']);
    tambahDataPanenPremiSpb($bar['tanggal'], $bar['blok'], $besar, array('spb_jjg' => $bar['jjg'], 'spb_kg' => $bar['kg']));
}

if (count($data) == 0) {
    exit("Warning: Data kosong");
}
ksort($data);
foreach ($data as $div => $listTgl) {
    ksort($listTgl);
    foreach ($listTgl as $tgl => $listBesar) {
        ksort($listBesar);
        foreach ($listBesar as $besar => $isi) {
            ksort($isi['kecil']);
            $listBesar[$besar] = $isi;
        }
        $listTgl[$tgl] = $listBesar;
    }
    $data[$div] = $listTgl;
}

#kolom pembanding: key, label, format
$kolomBanding = array(
    array('kp_jjg', 'Keg Panen (Jjg)', 'jjg'),
    array('pr_jjg', 'Premi (Jjg)', 'jjg'),
    array('pr_kg', 'Premi (Kg)', 'kg'),
    array('spb_jjg', 'SPB (Jjg)', 'jjg'),
    array('spb_kg', 'SPB Netto (Kg)', 'kg'),
    array('sel_pr', 'Selisih Premi - Keg Panen (Jjg)', 'jjg'),
    array('sel_spb', 'Selisih SPB - Keg Panen (Jjg)', 'jjg'),
);
function selisihPanenPremiSpb($r)
{
    $r['sel_pr'] = round($r['pr_jjg'] - $r['kp_jjg'], 2);
    $r['sel_spb'] = round($r['spb_jjg'] - $r['kp_jjg'], 2);
    return $r;
}
function tambahTotalPanenPremiSpb(&$total, $r)
{
    foreach (kosongPanenPremiSpb() as $k => $v) {
        $total[$k] = (isset($total[$k]) ? $total[$k] : 0) + $r[$k];
    }
}

#susun baris (dipakai Preview, Excel, PDF)
#jenis baris: blok, subtgl, subdiv, grand (blok kecil sudah dijumlah ke blok besar)
$baris = array();
$grand = kosongPanenPremiSpb();
$jumlahBesar = 0;
$jumlahSelisih = 0;
$noBesar = 0;
foreach ($data as $div => $listTgl) {
    $namaDiv = isset($namaOrg[$div]) ? $namaOrg[$div] : $div;
    $totalDiv = kosongPanenPremiSpb();
    $adaDiv = false;
    foreach ($listTgl as $tgl => $listBesar) {
        $totalTgl = kosongPanenPremiSpb();
        $adaTgl = false;
        foreach ($listBesar as $besar => $isi) {
            $r = selisihPanenPremiSpb($isi['r']);
            $jumlahBesar++;
            $beda = ($r['sel_pr'] != 0 or $r['sel_spb'] != 0);
            if ($beda) {
                $jumlahSelisih++;
            }
            if ($selisihsaja == '1' and !$beda) {
                continue;
            }
            $adaTgl = true;
            $noBesar++;
            $baris[] = array('jenis' => 'blok', 'no' => $noBesar, 'tgl' => $tgl, 'div' => $namaDiv, 'blok' => $besar, 'r' => $r);
            tambahTotalPanenPremiSpb($totalTgl, $r);
        }
        if ($adaTgl) {
            $adaDiv = true;
            $baris[] = array('jenis' => 'subtgl', 'label' => 'Subtotal '.$namaDiv.' Tanggal '.tanggalnormal($tgl), 'r' => selisihPanenPremiSpb($totalTgl));
            tambahTotalPanenPremiSpb($totalDiv, $totalTgl);
        }
    }
    if ($adaDiv) {
        $baris[] = array('jenis' => 'subdiv', 'label' => 'Total '.$namaDiv, 'r' => selisihPanenPremiSpb($totalDiv));
        tambahTotalPanenPremiSpb($grand, $totalDiv);
    }
}
if (count($baris) > 0) {
    $baris[] = array('jenis' => 'grand', 'label' => 'T O T A L', 'r' => selisihPanenPremiSpb($grand));
}
$infoSelisih = "Blok yang janjangnya tidak sama : ".number_format($jumlahSelisih)." dari ".number_format($jumlahBesar);

#angka merah: selisih tidak nol, dan janjang sumber yang ikut berselisih
function merahPanenPremiSpb($key, $r)
{
    if ($key == 'sel_pr' or $key == 'sel_spb') {
        return ($r[$key] != 0);
    }
    if ($key == 'pr_jjg') {
        return ($r['sel_pr'] != 0);
    }
    if ($key == 'spb_jjg') {
        return ($r['sel_spb'] != 0);
    }
    if ($key == 'kp_jjg') {
        return ($r['sel_pr'] != 0 or $r['sel_spb'] != 0);
    }
    return false;
}

function tabelPanenPremiSpb($baris, $proses)
{
    global $kolomBanding, $statusposting, $styleTabel, $jumlahBesar;
    $border = ($proses == 'excel') ? 1 : 0;
    $h = "<table ".$styleTabel." border=".$border."><thead><tr class=rowheader>";
    foreach (array($_SESSION['lang']['nomor'], 'Tgl Panen', 'Divisi', 'Blok') as $label) {
        $h .= thPanenPremiSpb($label, $proses);
    }
    foreach ($kolomBanding as $k) {
        $h .= thPanenPremiSpb($k[1], $proses);
    }
    $h .= "</tr></thead><tbody>";
    if (count($baris) == 0) {
        $pesan = ($jumlahBesar == 0) ? "Tidak ada data" : "Tidak ada selisih janjang";
        return $h."<tr class=rowcontent><td colspan=".(4 + count($kolomBanding))." align=center>".$pesan."</td></tr></tbody></table>";
    }
    $warnaBaris = array('subtgl' => '#E8DAEF', 'subdiv' => '#D2B4DE', 'grand' => '#27ED1C');
    foreach ($baris as $b) {
        $r = $b['r'];
        if ($b['jenis'] == 'blok') {
            $h .= "<tr class=rowcontent>
                <td align=center>".$b['no']."</td>
                <td align=center nowrap>".tanggalnormal($b['tgl'])."</td>
                <td nowrap>".$b['div']."</td>
                <td nowrap>".$b['blok']."</td>";
        } else {
            $h .= "<tr class=rowcontent style='font-weight:bold;background-color:".$warnaBaris[$b['jenis']].";'>
                <td colspan=4>".$b['label']."</td>";
        }
        foreach ($kolomBanding as $k) {
            $isi = nilaiSelPanenPremiSpb($r[$k[0]], $k[2]);
            if (merahPanenPremiSpb($k[0], $r)) {
                $isi = "<font color=red>".$isi."</font>";
            }
            $klik = "";
            if ($proses == 'preview' and $b['jenis'] == 'blok' and in_array($k[0], array('kp_jjg', 'pr_jjg', 'spb_jjg'))) {
                $klik = " style='cursor:pointer;text-decoration:underline;' title='Klik untuk lihat rincian no transaksi' onclick=\"detailPanenPremiSpb('".$b['blok']."','".tanggalnormal($b['tgl'])."','".$statusposting."')\"";
            }
            $h .= "<td align=right nowrap".$klik.">".$isi."</td>";
        }
        $h .= "</tr>";
    }
    return $h."</tbody></table>";
}

$keteranganBanding = "Per tanggal panen per blok. Janjang dan kg SPB dari hasil Ambil Kg Timbangan (blok kecil dijumlah ke bloknya). "
    ."SPB tujuan TPH Besar tidak dihitung. Klik angka janjang untuk melihat no transaksinya.";

switch ($proses) {
    case 'preview':
        echo "<div style='margin:2px 0 6px 0;font-size:12px;'><b>".$judulTab['semua']."</b><br>".$judulFilter."<br>".$infoSelisih."</div>";
        echo tabelPanenPremiSpb($baris, $proses);
        echo "<div style='margin-top:6px;font-size:11px;'><i>".$keteranganBanding."</i></div>";
        break;

    case 'excel':
        simpanExcelPanenPremiSpb("<b>".$judulTab['semua']."</b><br>".$judulFilter."<br>".$infoSelisih."<br><br>"
            .tabelPanenPremiSpb($baris, $proses)."<br><i>".$keteranganBanding."</i>");
        break;

    case 'pdf':
        #kolom PDF memakai format yang sama dengan tab detail
        $kolomPdfPPS = array(
            array('tgl', 'Tgl Panen', 'center', 'text', false, 6),
            array('div', 'Divisi', 'left', 'text', false, 10),
            array('blok', 'Blok', 'left', 'text', false, 7),
        );
        foreach ($kolomBanding as $k) {
            $kolomPdfPPS[] = array($k[0], $k[1], 'right', $k[2], true, 7);
        }
        $pdf = new PDFPanenPremiSpb('L', 'pt', 'A4');
        $width = $pdf->w - $pdf->lMargin - $pdf->rMargin;
        $height = 10;
        $pdf->AddPage();
        $akhir = count($kolomPdfPPS) - 1;
        foreach ($baris as $b) {
            $r = $b['r'];
            if ($b['jenis'] == 'blok') {
                $pdf->SetFont('Arial', '', 6);
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Cell(lebarPdfPanenPremiSpb(-1, $width), $height, $b['no'], 1, 0, 'C', 1);
                $pdf->Cell(lebarPdfPanenPremiSpb(0, $width), $height, tanggalnormal($b['tgl']), 1, 0, 'C', 1);
                $pdf->Cell(lebarPdfPanenPremiSpb(1, $width), $height, $b['div'], 1, 0, 'L', 1);
                $pdf->Cell(lebarPdfPanenPremiSpb(2, $width), $height, $b['blok'], 1, 0, 'L', 1);
            } else {
                $pdf->SetFont('Arial', 'B', 6);
                $abu = ($b['jenis'] == 'grand') ? 200 : 235;
                $pdf->SetFillColor($abu, $abu, $abu);
                $lebar = lebarPdfPanenPremiSpb(-1, $width);
                for ($i = 0; $i < 3; $i++) {
                    $lebar += lebarPdfPanenPremiSpb($i, $width);
                }
                $pdf->Cell($lebar, $height, $b['label'], 1, 0, 'L', 1);
            }
            foreach ($kolomBanding as $j => $k) {
                $i = $j + 3;
                $pdf->SetTextColor(merahPanenPremiSpb($k[0], $r) ? 200 : 0, 0, 0);
                $pdf->Cell(lebarPdfPanenPremiSpb($i, $width), $height, nilaiSelPanenPremiSpb($r[$k[0]], $k[2]), 1, ($i == $akhir ? 1 : 0), 'R', 1);
                $pdf->SetTextColor(0, 0, 0);
            }
        }
        if (count($baris) == 0) {
            $pdf->SetFont('Arial', '', 8);
            $pdf->Cell($width, $height, ($jumlahBesar == 0 ? 'Tidak ada data' : 'Tidak ada selisih janjang'), 1, 1, 'C');
        }
        $pdf->Ln(4);
        $pdf->SetFont('Arial', 'I', 7);
        $pdf->MultiCell($width, 9, $infoSelisih.'. '.$keteranganBanding);
        $pdf->Output();
        break;
}
?>
