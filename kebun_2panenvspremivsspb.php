<?php
/* Laporan Kegiatan Panen vs Premi Pemanen vs SPB
 * Pola halaman mengikuti kebun_2pemeliharaan.php (tab form drawTab, select2, Show/Hide Filter) */
require_once('master_validation.php');
include('lib/nangkoelib.php');
include_once('lib/zLib.php');
echo open_body();
include('master_mainMenu.php');
require_once('lib/zSelect2.php');

#unit kebun sesuai hak akses user
$optOrg = "<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
$listKebun = getOrgDetail(23);
if (!is_array($listKebun)) {
    $listKebun = array();
}
foreach ($listKebun as $key => $val) {
    $optOrg .= "<option value='".$key."'>".$key." - ".$val."</option>";
}
$optStatus = "<option value='semua'>".$_SESSION['lang']['all']."</option><option value='posting'>Posted</option>";
$optTampil = "<option value='0'>Semua Baris</option><option value='1'>Hanya yang Selisih</option>";

#periode panen (pola kebun_3premipemanenv4_spb.php), default periode terakhir
$optPeriode = "";
$periodeAwal = "";
$str = "select distinct(substr(tanggal,1,7)) as periode from ".$dbname.".kebun_aktifitas order by periode desc limit 13";
$res = $owlPDO->query($str);
if ($res) {
    $res->setFetchMode(PDO::FETCH_ASSOC);
    while ($bar = $res->fetch()) {
        if (!preg_match('/^\d{4}-\d{2}$/', $bar['periode'])) {
            continue;
        }
        if ($periodeAwal == '') {
            $periodeAwal = $bar['periode'];
        }
        $optPeriode .= "<option value='".$bar['periode']."'>".$bar['periode']."</option>";
    }
}
if ($periodeAwal == '') {
    $periodeAwal = date('Y-m');
    $optPeriode = "<option value='".$periodeAwal."'>".$periodeAwal."</option>";
}
#tanggal awal dan akhir periode terakhir (dd-mm-yyyy)
$tglAwalDefault = "01-".substr($periodeAwal, 5, 2)."-".substr($periodeAwal, 0, 4);
$tglAkhirDefault = date('t', strtotime($periodeAwal."-01"))."-".substr($periodeAwal, 5, 2)."-".substr($periodeAwal, 0, 4);
?>
<script language=javascript src='js/zTools.js'></script>
<script language=javascript src='js/zReport.js'></script>
<script language=javascript src='js/kebun_2panenvspremivsspb.js?v=<?php echo time(); ?>'></script>
<script language="javascript" src="js/zSelect2.js?ver=1"></script>
<link rel=stylesheet type='text/css' href='style/zTable.css'>
<?php
OPEN_BOX('', '<span class=judul>'.getMenu('kebun_2panenvspremivsspb').'</span>');

#tab: pembanding 3 sumber + detail tiap sumber
#pilihan tambahan per tab: 'tampil' = filter selisih (pembanding), lainnya = pilihan subtotal
$daftarTab = array(
    'semua' => array(
        'judul' => 'Pembanding',
        'pilihan' => 'tampil',
        'info' => array(
            'Membandingkan janjang per tanggal panen dan blok dari input Kegiatan Panen, Premi Pemanen, dan SPB.',
            'Janjang dan kg SPB diambil dari hasil Ambil Kg Timbangan.',
            'Angka merah berarti janjang tidak sama. Klik angka janjang untuk melihat no transaksinya.',
            'SPB dengan tujuan TPH Besar tidak dihitung karena buahnya belum diangkut ke pabrik.',
        ),
    ),
    'kp' => array(
        'judul' => 'Detail Kegiatan Panen',
        'pilihan' => array('tanggal' => 'Per Tanggal', 'karyawan' => 'Per Karyawan'),
        'info' => array(
            'Hasil kerja panen per karyawan per blok.',
            'Janjang dan brondolan dari input Kegiatan Panen.',
        ),
    ),
    'pr' => array(
        'judul' => 'Detail Premi Pemanen',
        'pilihan' => array('tanggal' => 'Per Tanggal', 'karyawan' => 'Per Karyawan'),
        'info' => array(
            'Premi per karyawan per SPB, sampai rupiahnya.',
            'Kolom Masuk Gaji menunjukkan apakah premi sudah masuk gaji.',
        ),
    ),
    'spb' => array(
        'judul' => 'Detail SPB',
        'pilihan' => array('tanggal' => 'Per Tanggal', 'nospb' => 'Per No SPB'),
        'info' => array(
            'Hasil proses Ambil Kg Timbangan: SPB dipecah ke blok kecil, lengkap dengan no tiket timbang.',
            'Subtotal Per No SPB untuk mencocokkan kg dengan tiket timbang.',
            'SPB yang belum diproses Ambil Kg Timbangan belum tampil.',
        ),
    ),
);
$hfrm = array();
$frm = array();
$i = 0;
foreach ($daftarTab as $jenis => $tab) {
    if ($tab['pilihan'] == 'tampil') {
        $idPilihan = "selisihsaja".$i;
        $labelPilihan = "Tampilkan";
        $optPilihan = $optTampil;
    } else {
        $idPilihan = "kelompok".$i;
        $labelPilihan = "Subtotal";
        $optPilihan = "";
        foreach ($tab['pilihan'] as $k => $v) {
            $optPilihan .= "<option value='".$k."'>".$v."</option>";
        }
    }
    $arr = "##kdUnit".$i."##divisi".$i."##periode".$i."##tgl1".$i."##tgl2".$i."##statusposting".$i."##".$idPilihan."##jenis".$i;
    $info = "";
    foreach ($tab['info'] as $baris) {
        $info .= "<li>".$baris."</li>";
    }
    $hfrm[$i] = $tab['judul'];
    #grid 2 kolom: semua field lebar 170px, label kolom kanan diberi jarak
    $frm[$i] = "<div class=wadahPanenPremiSpb>
<fieldset class=formPanenPremiSpb>
<legend><b>".$_SESSION['lang']['form']."</b></legend>
<input type=hidden id=jenis".$i." value='".$jenis."'>
<table cellspacing=1 border=0>
<tr><td class=lbl>".$_SESSION['lang']['kebun']."</td><td>:</td><td class=fld><select class=select2 id=kdUnit".$i." style='width:170px' onchange='getDivisiPanenPremiSpb(".$i.")'>".$optOrg."</select></td>
<td class='lbl kanan'>".$_SESSION['lang']['divisi']."</td><td>:</td><td class=fld><select class=select2 id=divisi".$i." style='width:170px'><option value=''>".$_SESSION['lang']['all']."</option></select></td></tr>
<tr><td class=lbl>".$_SESSION['lang']['periode']."</td><td>:</td><td class=fld><select class=select2 id=periode".$i." style='width:170px' onchange='periodePanenPremiSpb(".$i.")'>".$optPeriode."</select></td>
<td class='lbl kanan'>Status Posting</td><td>:</td><td class=fld><select class=select2 id=statusposting".$i." style='width:170px'>".$optStatus."</select></td></tr>
<tr><td class=lbl>Tgl Panen</td><td>:</td><td class=fld><span class=tglPanenPremiSpb>
<input type=text class=myinputtext id=tgl1".$i." value='".$tglAwalDefault."' onmousemove='setCalendar(this.id);' onkeypress='return false;' maxlength=10 readonly/><span>s.d.</span>
<input type=text class=myinputtext id=tgl2".$i." value='".$tglAkhirDefault."' onmousemove='setCalendar(this.id);' onkeypress='return false;' maxlength=10 readonly/></span></td>
<td class='lbl kanan'>".$labelPilihan."</td><td>:</td><td class=fld><select class=select2 id=".$idPilihan." style='width:170px'>".$optPilihan."</select></td></tr>
<tr><td colspan=2></td><td colspan=4 style='padding-top:4px;'>
    <button onclick=\"previewPanenPremiSpb(".$i.",'".$arr."')\" class=mybutton>".$_SESSION['lang']['preview']."</button>
    <button onclick=\"excelPanenPremiSpb(event,".$i.",'".$arr."')\" class=mybutton>".$_SESSION['lang']['excel']."</button>
    <button onclick=\"pdfPanenPremiSpb(".$i.",'".$arr."')\" class=mybutton>PDF</button>
    <button onclick='batalPanenPremiSpb(".$i.")' class=mybutton>".$_SESSION['lang']['cancel']."</button></td></tr>
</table>
</fieldset>
<fieldset class=infoPanenPremiSpb>
<legend><b>Info</b></legend>
<ul>".$info."<li>Tgl Panen harus di dalam periode yang dipilih (maksimal 31 hari).</li></ul>
</fieldset>
</div>";
    $i++;
}
#Form dan Info sejajar dan sama tinggi; blok filter selebar isinya (tidak penuh ke kanan),
#4 tab sama lebar dan ujungnya sejajar dengan kotak di bawahnya
echo "<style>
.blokFilterPanenPremiSpb{display:inline-block;}
.blokFilterPanenPremiSpb > table:first-child{table-layout:fixed;}
fieldset[id^=contentFRM]{width:auto !important;margin-right:0;}
.wadahPanenPremiSpb{display:flex;align-items:stretch;gap:8px;}
.wadahPanenPremiSpb > fieldset{margin:0;}
.formPanenPremiSpb{flex:0 0 auto;}
.infoPanenPremiSpb{flex:0 0 540px;width:540px;min-width:0;}
.infoPanenPremiSpb ul{margin:0;padding-left:16px;line-height:1.6;}
.formPanenPremiSpb td.lbl{white-space:nowrap;}
.formPanenPremiSpb td.kanan{padding-left:14px;}
.formPanenPremiSpb td.fld{width:170px;}
.tglPanenPremiSpb{display:inline-flex;align-items:center;width:170px;box-sizing:border-box;}
.tglPanenPremiSpb input{flex:1 1 0;min-width:0;width:0;box-sizing:border-box;}
.tglPanenPremiSpb span{padding:0 4px;}
</style>";
echo "<div id=tableheader><div class=blokFilterPanenPremiSpb>";
drawTab('FRM', $hfrm, $frm, '', '1300px');
echo "</div></div>";
#lebar baris tab = lebar kotak Form+Info, 4 tab dibagi rata
echo "<script>
function lebarTabPanenPremiSpb() {
    var isi = document.getElementById('contentFRM0');
    var tab = document.querySelector('.blokFilterPanenPremiSpb > table');
    if (!isi || !tab || isi.offsetWidth == 0) {
        return;
    }
    tab.style.width = isi.offsetWidth + 'px';
    var td = tab.getElementsByTagName('td');
    for (var x = 0; x < td.length; x++) {
        td[x].style.width = (100 / td.length) + '%';
    }
}
lebarTabPanenPremiSpb();
window.addEventListener('load', lebarTabPanenPremiSpb);
</script>";
CLOSE_BOX();
OPEN_BOX();
echo "<div id=tombolexport style=display:none;>
    <table>
        <tr><td>
            <button onclick='showheader()' class=\"mybutton\" id=showhead>Show Filter</button>
        </td>
    </table>
    </div>";
echo "<div id='printContainer' class='table-scroll' style='height:73vh;'></div>";
CLOSE_BOX();
echo close_body();
?>
