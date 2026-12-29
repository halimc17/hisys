<?php
require_once('master_validation.php');
include('lib/nangkoelib.php');
include_once('lib/zLib.php');
include('lib/zFunction.php');
echo open_body();
include('master_mainMenu.php');
require_once('lib/zSelect2.php');
?>
<script language=javascript1.2 src='js/bgt_2ringkasanrat.js?v=<?php echo time(); ?>'></script>
<?php

OPEN_BOX('', '<span class=judul>' . getMenu('bgt_2ringkasanrat') . '</span>');

# jenis menurut tipe unit PPP yang boleh diakses user; kunci dan nama sama dengan rrt_jenis() di slave
$namajenis = array('KEBUN' => 'Kebun', 'HOLDING' => 'HO', 'PABRIK' => 'Pabrik', 'KANWIL' => 'RO');
$unitjenis = array();
$milik = getOrgDetail(1);
$milik = is_array($milik) ? array_keys($milik) : array();
if (count($milik) > 0) {
	$st = $owlPDO->prepare("select kodeorganisasi, namaorganisasi, tipe from organisasi where induk='PPP' and length(kodeorganisasi)=4 and kodeorganisasi in (" . implode(',', array_fill(0, count($milik), '?')) . ") order by kodeorganisasi");
	$st->execute($milik);
	foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $bar) {
		$unitjenis[$bar['tipe']][] = $bar['kodeorganisasi'] . '|' . $bar['namaorganisasi'];
	}
}
$optJenis = '';
foreach ($namajenis as $kode => $nama) {
	if (isset($unitjenis[$kode])) {
		$optJenis .= "<option value='" . $kode . "' data-unit='" . htmlspecialchars(implode('##', $unitjenis[$kode]), ENT_QUOTES, 'UTF-8') . "'>" . $nama . "</option>";
	}
}

# tahun yang sudah punya budget PPP, ditambah tahun depan sebagai pilihan awal
$depan = date('Y') + 1;
$arrTahun = array($depan => $depan);
$st = $owlPDO->query("select distinct tahunbudget from bgt_budget where left(kodeorg,4) in (select kodeorganisasi from organisasi where induk='PPP')
	union select distinct tahunbudget from bgt_kapital where kodeunit in (select kodeorganisasi from organisasi where induk='PPP')");
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $bar) {
	if ($bar['tahunbudget'] > 2000) {
		$arrTahun[(int)$bar['tahunbudget']] = (int)$bar['tahunbudget'];
	}
}
krsort($arrTahun);
$optTahun = '';
foreach ($arrTahun as $thn) {
	$optTahun .= "<option value='" . $thn . "'" . ($thn == $depan ? ' selected' : '') . ">" . $thn . "</option>";
}

echo "<fieldset style='margin:0;'><legend>" . $_SESSION['lang']['find'] . "</legend>
	<table border=0>
		<tr>
			<td>" . $_SESSION['lang']['budgetyear'] . "</td><td>:</td>
			<td style='width:110px;'><select class=select2 id=tahun style='width:100px;'>" . $optTahun . "</select></td>
			<td>Jenis</td><td>:</td>
			<td style='width:130px;'><select class=select2 id=jenis onchange=gantiJenisRat() style='width:120px;'>" . $optJenis . "</select></td>
			<td>" . $_SESSION['lang']['unit'] . "</td><td>:</td>
			<td style='width:300px;'><select class=select2 id=unit style='width:290px;'></select></td>
			<td>
				<button class=mybutton onclick=cariRat()>" . $_SESSION['lang']['preview'] . "</button>
				<button class=mybutton onclick=excelRat()>" . $_SESSION['lang']['excel'] . "</button>
				<button class=mybutton onclick=pdfRat(0)>PDF</button>
			</td>
		</tr>
	</table>
	</fieldset>";
CLOSE_BOX();

# gaya A (sama dengan Lihat di Upload Budget): baris tabel putih, judul navy. Hanya tampilan.
echo "<style>
	#hasilRat tr.rowcontent{background-color:#FFFFFF;}
	#hasilRat tr.rowcontent:hover{background-color:#EAF2FB;}
	#hasilRat fieldset{background-color:#FFFFFF;border:1px solid #D6E1EC;border-radius:6px;box-shadow:none;}
	#hasilRat legend{height:auto;background:none;padding:0 4px;margin:0;border-radius:0;color:#275370;font-size:13px;}
</style>";
OPEN_BOX();
echo "<div id=hasilRat style='overflow:auto;height:68vh;width:100%;'>" . ($optJenis == '' ? 'Tidak ada unit PPP yang bisa anda akses.' : 'Pilih filter lalu klik ' . $_SESSION['lang']['preview'] . '.') . "</div>";
CLOSE_BOX();
echo close_body();
?>
