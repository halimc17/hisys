<? //@Copy nangkoelframework
require_once('master_validation.php');
include('lib/nangkoelib.php');
echo open_body();
require_once('lib/zSelect2.php');
require_once('lib/zLib.php');
require_once('lib/toolUpload.php');
?>
<script language=javascript src=js/zTools.js></script>
<script language=javascript1.2 src='js/tool_admin.js?v=<?php echo time(); ?>'></script>
<script language=javascript1.2 src='js/tool_uploadsetup.js?v=<?php echo time(); ?>'></script>
<?

$arr = "##listTransaksi##pilUn_1##unitId##method";
include('master_mainMenu.php');
echo "<script language=javascript src=js/zSelect2.js?ver=1></script>";

##Jenis Transaksi##
$opt = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
// $pil=array("1"=>$_SESSION['lang']['kasbank'],"2"=>'Kasir',"3"=>$_SESSION['lang']['kontrak'],"4"=>$_SESSION['lang']['tbm']."/".$_SESSION['lang']['tm']."/".$_SESSION['lang']['panen'],"5"=>$_SESSION['lang']['traksi'],"6"=>"Tagihan","7"=>"Penerimaan TBS","8"=>"Penerimaan TBS Ramp","10"=>"Penagihan","12"=>$_SESSION['lang']['notadebet'],"11"=>$_SESSION['lang']['kaskecil']." Top Up","13"=>$_SESSION['lang']['kaskecil']." ".$_SESSION['lang']['pengeluaran'],"14"=>"Project");//"7"=>"Penerimaan TBS",,"16"=>"Transaksi Gudang"
$pil = array(
	"1" => $_SESSION['lang']['kasbank'] . " Menghapus nomor voucher (Keuangan)",
	"2" => 'Kasir  Menghapus nomor voucher (Keuangan)',
	// "3" => "BAPP (Kontrak SPK)", #dinonaktifkan: unposting BAPP dipindah ke halaman BAPP Kontraktor
	"4" => "BKM Rawat / " . $_SESSION['lang']['panen'] . " (Kebun)",
	"5" => $_SESSION['lang']['traksi'] . "",
	"6" => "Tagihan / Invoice Pembelian (Keuangan)",
	"10" => "Penagihan / Invoice Penjualan (Keuangan)",
	"14" => "Project (Traksi/Keuangan)",
	"15" => "Pembayaran TBS (Sales)",
	"17" => "Fee TBS (Sales)",
	"18" => $_SESSION['lang']['kasbank'] . " Tidak menghapus nomor voucher (Keuangan)",
	"19" => "Kasir Tidak menghapus nomor voucher (Keuangan)",
	"20" => "Ganti Dokumen Finance (Keuangan)",
	"21" => "BA Mutasi Stok (Pabrik/Bulking)",
	"22" => "BA Transport (Bulking/Sales)",
	"23" => "BA Pengiriman (Sales)",
	"24" => "BAST Kontrak Penjualan (Sales)",
	// "25" => "Penerimaan Non Inventory (Procurment/Gudang)",
	"26" => "Harga Beli TBS (Sales)",
	"27" => "Harga Jual TBS (Sales)",
	"28" => "Transfer Produk (Pabrik/Bulking)",
	"29" => $_SESSION['lang']['jurnalmemo'] . " (Keuangan)",
	// "30" => "BAPP (Per Termin)", #dinonaktifkan: unposting BAPP dipindah ke halaman BAPP Kontraktor
	"31" => "Upload Absensi HO (SDM)",
	"32" => "Surat Peringatan (SDM)",
	"33" => "Pengajuan Service (Traksi)",
	"34" => "Service (Traksi)",
	"35" => "Pekerjaan (Traksi)",
	"36" => "BA Beli TBS (Sales)",
	"37" => "BKM Sipil (Traksi)"
);
asort($pil);
foreach ($pil as $dtl => $vw) {
	$opt .= "<option value='" . $dtl . "'>" . $vw . "</option>";
}

##Periode Akutansi##
$optUnit2 = $optUnit = $optPrd = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
$sPeriode = "select distinct periode from " . $dbname . ".setup_periodeakuntansi order by periode desc";
$qPeriode = $owlPDO->query($sPeriode) or die(print " Gagal: " . PDOException::getMessage());
$qPeriode->setFetchMode(PDO::FETCH_ASSOC);
while ($rPeriode = $qPeriode->fetch()) {
	$optPrd .= "<option value='" . $rPeriode['periode'] . "'>" . $rPeriode['periode'] . "</option>";
}

##List Unit##
$sUnit = "select distinct kodeorganisasi,namaorganisasi from " . $dbname . ".organisasi where CHAR_LENGTH(kodeorganisasi)=4 order by namaorganisasi asc";
$qUnit = $owlPDO->query($sUnit) or die(print " Gagal: " . PDOException::getMessage());
$qUnit->setFetchMode(PDO::FETCH_ASSOC);
while ($rUnit = $qUnit->fetch()) {
	$optUnit .= "<option value='" . $rUnit['kodeorganisasi'] . "'>" . $rUnit['kodeorganisasi'] . " - " . $rUnit['namaorganisasi'] . "</option>";
	if (substr($rUnit['kodeorganisasi'], 3, 1) == 'E') {
		$optUnit2 .= "<option value='" . $rUnit['kodeorganisasi'] . "'>" . $rUnit['kodeorganisasi'] . " - " . $rUnit['namaorganisasi'] . "</option>";
	}
}

##Form Unposting##
$frm[0] = "<div style='display:flex;align-items:stretch'>
	<div style='padding-right:14px'>
			<fieldset style='width:420px;box-sizing:border-box'>
			<legend>Unposting</legend>
			<table style='width:100%'>
				<colgroup><col style='width:95px'><col></colgroup>
				<tr>
					<td valign=top>" . $_SESSION['lang']['notransaksi'] . "</td>
					<td><textarea id=listTransaksi name=listTransaksi style='width:100%;height:80px;box-sizing:border-box;font-family:inherit'></textarea></td>
				</tr>
				<tr hidden>
					<td>" . $_SESSION['lang']['unit'] . "</td>
					<td>
						<select id=unitId style=width:150px>" . $optUnit . "</select>
					</td>
				</tr>
				<tr>
					<td>" . $_SESSION['lang']['jenis'] . "</td>
					<td>
						<select class='select2' id=pilUn_1 style='width:100%' onchange=getInfo()>" . $opt . "</select>
					</td>
				</tr>
				<tr>
					<td></td>
					<td><button class=mybutton id=tmblDt onclick=saveFranco('tool_slave_admin','" . $arr . "')>" . $_SESSION['lang']['proses'] . "</button></td>
				</tr>
			</table>
			
			</fieldset>
			<input type=hidden id=method value=getData />";

$arrpjl = "##tanggalpenjualan##nokontrak##nodo##methodpenjualan";
$frm[0] .= "<fieldset hidden><legend>Unposting Pengakuan Penjualan</legend>
	<table>
	<tr>
		<td>" . $_SESSION['lang']['tanggal'] . "</td>
		<td><input type=text class=myinputtext id=tanggalpenjualan onmousemove=setCalendar(this.id) onkeypress=return false;  size=10 maxlength=10 value='" . date('d-m-Y') . "' readonly /></td>
	</tr>
	<tr>
		<td>" . $_SESSION['lang']['NoKontrak'] . "</td>
		<td><input type='text' class='myinputtext' id='nokontrak' size='15' maxlength='150' style=\"width:200px;\"/></td></td>
	</tr>
    <tr>
		<td>" . $_SESSION['lang']['nodo'] . "</td>
		<td>
			<input type='text' class='myinputtext' id='nodo' size='15' maxlength='150' style=\"width:200px;\"/></td>
		</td>
	</tr>
</table>
<button class=mybutton id=tmblDtPjl onclick=savePjl('tool_slave_admin','" . $arrpjl . "')>" . $_SESSION['lang']['proses'] . "</button>
</fieldset><input type=hidden id=methodpenjualan value=getDataPenjualan />";


if ($_SESSION['empl']['bagian'] == "IT") {
	$frm[0] .= "<fieldset style=width:350px;float:left; hidden>
		<legend>" . $_SESSION['lang']['ganti'] . " " . $_SESSION['lang']['blok'] . "</legend>
		<table>
			<tr>
				<td>" . $_SESSION['lang']['kebun'] . "</td>
                <td><select id=kebuncoy style=width:150px onchange=getBlok(this.options[this.selectedIndex].value)>" . $optUnit2 . "</select></td>
			</tr>
            <tr>
				<td>" . $_SESSION['lang']['bloklm'] . "</td>
				<td>
					<select id=bloklama style=width:150px onchange=updateBlokBaru(this.options[this.selectedIndex].value)><option value=''></option></select>
					<img id='bloklama' onclick=z.elSearch('bloklama',event) class='resicon' src='images/onebit_02.png' style='position:relative;top:3px;left:3px;'>
				</td>
			</tr>
			<tr>
				<td>" . $_SESSION['lang']['blokbr'] . "</td>
				<td>
					<input type='text' class='myinputtext' id='blokbaru' size='10' maxlength='10' style=\"width:100px;\"/></td>
			</tr>
		</table>
		<button class=mybutton id=tombolganti onclick=gantiblok('tool_slave_admin')>" . $_SESSION['lang']['proses'] . "</button>
		</fieldset><input type=hidden id=method2 value=blokganti />";
}

##LIST GUDANG##
#unit sesuai detail akses user, dengan nama unit
$str = "select kodeorganisasi,namaorganisasi from " . $dbname . ".organisasi where tipe not like '%GUDANG%'  and length(kodeorganisasi)=4 and kodeorganisasi IN (" . getOrgDetail(2) . ") order by kodeorganisasi";
$res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_OBJ);
$optOpenClose1 = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
while ($bar = $res->fetch()) {
	$optOpenClose1 .= "<option value='" . $bar->kodeorganisasi . "'>" . $bar->kodeorganisasi . " - " . $bar->namaorganisasi . "</option>";
} //<select id=openclose><option value='OPEN'>Open</option><option value='CLOSE'>Close</option></select>
$frm[0] .= "<div style=clear:both></div>
	<fieldset style='width:420px;box-sizing:border-box;margin-top:10px'>
	<legend>Open Periode For Accounting</legend>
	<table style='width:100%'>
		<colgroup><col style='width:95px'><col></colgroup>
		<tr><td>Action</td><td><select class='select2' id=openclose style='width:100%'><option value='OPEN'>Open</option></select></td></tr>
		<tr><td>Unit</td><td><select class='select2' id=unitopenclose style='width:100%' onchange=getPeriode(this.options[this.selectedIndex].value)>" . $optOpenClose1 . "</select></td></tr>
		<tr><td>From</td><td><span id=periodeopenclose style='display:block;width:100%'></span></td></tr>
		<tr><td></td><td><button class=mybutton onclick=prosesDong() id=buttonDong style='display:none;margin-top:4px'>Proses!</button></td></tr>
	</table>
	</fieldset>";

$frm[0] .= "<div style=clear:both></div>
	<fieldset style='width:420px;box-sizing:border-box;margin-top:10px'>
	<legend>Open Periode For Closing Bank</legend>
	<table style='width:100%'>
		<colgroup><col style='width:95px'><col></colgroup>
		<tr><td>Action</td><td><select class='select2' id=openclosebank style='width:100%'><option value='OPEN'>Open</option></select></td></tr>
		<tr><td>Unit</td><td><select class='select2' id=unitopenclosebank style='width:100%' onchange=getPeriodebank(this.options[this.selectedIndex].value)>" . $optOpenClose1 . "</select></td></tr>
		<tr><td>From</td><td><span id=periodeopenclosebank style='display:block;width:100%'></span></td></tr>
		<tr><td></td><td><button class=mybutton onclick=prosesbank() id=buttonbank style='display:none;margin-top:4px'>Proses</button></td></tr>
	</table>
	</fieldset>";
##Tipe Transaksi Gudang##
$optj = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
$optjen = array("1" => $_SESSION['lang']['penerimaanbarang'], "3" => $_SESSION['lang']['terimamutasi'], "5" => $_SESSION['lang']['pengeluaranbarang'], "7" => $_SESSION['lang']['mutasi']);
foreach ($optjen as $dtl => $vw) {
	$optj .= "<option value='" . $dtl . "'>" . $vw . "</option>";
}
$arr2 = "##listTransaksi2##pilUn_5##method3";
if ($_SESSION['lang'] == 'ID') {
	$aks = 'getInfo2()';
} else {
	$aks = '';
}

$frm[0] .= "<fieldset style='display:none'><legend>Unposting Warehouse</legend>
	<table>
	<tr>
		<td>" . $_SESSION['lang']['notransaksi'] . "</td>
		<td><textarea id=listTransaksi2 name=listTransaksi2></textarea></td>
	</tr>
    <tr>
		<td>" . $_SESSION['lang']['jenis'] . "</td>
		<td>
			<select id=pilUn_5 style=width:150px onchange=" . $aks . ">" . $optj . "</select>
		</td>
	</tr>
</table>
<button class=mybutton id=tmblDt onclick=saveFranco2('tool_slave_admin','" . $arr2 . "')>" . $_SESSION['lang']['proses'] . "</button>
</fieldset><input type=hidden id=method3 value=getData2 />";

$frm[0] .= "</div>
	<div style='flex:0 0 420px'>
		<fieldset style='width:420px;height:100%;box-sizing:border-box'><legend>" . $_SESSION['lang']['info'] . "</legend><div id=infoTip style=align:justify><script>getInfo()</script>";
$frm[0] .= "</div></fieldset></div></div>";

$frm[0] .= "<table><tr></td>";
$frm[0] .= "<div id=listData style=display:none>";
// OPEN_BOX('','<span class=judul>'.strtoupper('Admin Tool').'</span>');
OPEN_BOX('', '<span class=judul>' . getMenu('tool_admin') . '</span>');
$frm[0] .= "<fieldset style=float:left;><legend>" . $_SESSION['lang']['list'] . "</legend><div id=container>";

$frm[0] .= "</div></fieldset></td></tr></table>";

#===========================================================================================
$frm[1] = '';
if ($_SESSION['empl']['bagian'] == "IT" || $_SESSION['empl']['bagian'] == "BOD") {

	$infoUpload = tup_info();
	$grup = array();
	foreach ($infoUpload as $kode => $j) {
		$grup[$j['grup']][] = "<option value='" . $kode . "'>" . tup_h($j['nama']) . "</option>";
	}
	$optJenisUpload = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
	foreach ($grup as $namagrup => $isigrup) {
		$optJenisUpload .= "<optgroup label='" . tup_h($namagrup) . "'>" . implode('', $isigrup) . "</optgroup>";
	}
	# PT dan unit yang boleh diakses user
	$unitUpload = array();
	$optPTUpload = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
	foreach (tup_ambil("select u.kodeorganisasi,u.namaorganisasi,u.induk,p.namaorganisasi as namapt from organisasi u join organisasi p on p.kodeorganisasi=u.induk and p.tipe='PT' where length(u.kodeorganisasi)=4 and u.kodeorganisasi in (" . getOrgDetail(2) . ") order by u.induk,u.kodeorganisasi") as $r) {
		if (!isset($unitUpload[$r['induk']])) {
			$optPTUpload .= "<option value='" . tup_h($r['induk']) . "'>" . tup_h($r['induk'] . ' - ' . $r['namapt']) . "</option>";
		}
		$unitUpload[$r['induk']][] = array($r['kodeorganisasi'], tup_utf($r['namaorganisasi']));
	}
	$frm[1] .= "<style>
		.upLangkah{display:flex;flex-wrap:wrap;gap:12px;align-items:stretch;margin-bottom:12px}
		.upKartu{flex:1 1 270px;box-sizing:border-box;background:#FFFFFF;border:1px solid #B7CBE3;border-radius:6px;padding:12px 14px}
		.upKartu h4{margin:0 0 10px;font-size:13px;color:#1F4E78}
		.upKartu h4 span{display:inline-block;width:20px;height:20px;line-height:20px;margin-right:6px;border-radius:50%;background:#1F4E78;color:#FFFFFF;text-align:center}
		.upKartu label.upLabel{display:block;margin:8px 0 3px}
		.upKartu select{width:100%;box-sizing:border-box}
		.upKartu #upSaring{width:auto}
		.upCari{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px}.upKartu #upAksiRincian{width:auto}
		.upKartu .mybutton{padding:5px 14px}
		.upLepas{display:block;position:relative;border:2px dashed #8FB0D3;border-radius:6px;padding:14px 10px;text-align:center;cursor:pointer;background:#F5F9FE;margin-bottom:10px;word-break:break-all}
		.upLepas.upAda{border-style:solid;border-color:#2E7D32;background:#E8F5E9}
		.upLepas.upSeret{background:#DCEEFB}
		.upLepas input{position:absolute;width:1px;height:1px;opacity:0}
		.upLepas:focus-within{outline:2px solid #1F4E78}
		.upMati{opacity:.45;pointer-events:none}
		.upPesan{padding:8px 12px;margin:4px 0 10px;border-left:4px solid}
		.upBenar{background:#E8F5E9;border-color:#2E7D32}
		.upSalah{background:#FDECEA;border-color:#C00000}
		.upInfo{background:#FFF8E1;border-color:#B7791F}
		.upJudul{font-weight:bold;margin:14px 0 6px}
		.upTanda{padding:1px 8px;border-radius:8px;white-space:nowrap}
		.upBARU{background:#DCEEFB}.upUBAH{background:#FFF2CC}.upSALAH{background:#F8D7DA}.upLEWAT{background:#EEEEEE}
		#upSimpan:disabled{opacity:.45;cursor:not-allowed}
		#upPopup{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:2147483000;display:none}
		#upPopup .upKotak{position:absolute;left:3%;right:3%;top:4%;bottom:4%;background:#fff;border-radius:6px;display:flex;flex-direction:column;box-shadow:0 4px 18px rgba(0,0,0,.35)}
		#upPopup .upKepala{padding:10px 14px;background:#1F4E78;color:#fff;font-weight:bold;border-radius:6px 6px 0 0}
		#upPopupIsi{flex:1;overflow:auto;padding:10px 14px}
		#upPopup .upKaki{padding:10px 14px;border-top:1px solid #ddd;text-align:right}
		.upPenuh{margin:0 0 12px}
		.kl{padding:4px 8px;white-space:nowrap}
		td.kl{text-align:center}
		.klLengkap{background:#DDF3E0 !important;color:#1B5E20}.klSebagian{background:#FFF2CC !important;color:#7A4B00}.klKosong{background:#F8D7DA !important;color:#9B0000}.klBebas{background:#F1F1F1 !important;color:#666666}
		.klBisa{cursor:pointer;text-decoration:underline}
		.klJudul{font-weight:bold;background:#E3EDF8;padding:5px 8px}
		.klKet{margin:0 0 10px;line-height:26px}.klKet .kl{border-radius:4px}
		.klKartu{display:flex;flex-wrap:wrap;gap:6px}.klKartu .kl{border-radius:4px}
		.klBatang{height:5px;background:#8FA9C4;border-radius:3px;margin-top:3px}.klBatang div{height:5px;background:#7BD389;border-radius:3px}
	</style>
	<script>var infoUpload=" . json_encode($infoUpload, JSON_HEX_TAG | JSON_HEX_AMP) . ";var unitUpload=" . json_encode($unitUpload, JSON_HEX_TAG | JSON_HEX_AMP) . ";</script>
	<div class=upLangkah>
		<div class=upKartu>
			<h4><span>1</span>Pilih data</h4>
			<label class=upLabel for=upJenis>Data yang mau di-upload</label>
			<select id=upJenis class=myinputtext style='width:100%' onchange=uploadGantiJenis()>" . $optJenisUpload . "</select>
			<div data-untuk=setup style='display:none'>
				<label class=upLabel for=upPT>PT</label>
				<div><select id=upPT class=select2 style='width:100%' onchange=uploadGantiPT()>" . $optPTUpload . "</select></div>
				<label class=upLabel for=upUnit>" . $_SESSION['lang']['unit'] . "</label>
				<div><select id=upUnit class=select2 style='width:100%' onchange=uploadReset()><option value=''>Semua unit</option></select></div>
			</div>
		</div>
		<div class='upKartu upMati' data-langkah=1>
			<h4><span>2</span>Unduh dan isi template</h4>
			<p data-untuk=setup style='display:none;margin:0 0 10px;line-height:20px'>Satu file untuk ubah dan tambah. Sheet biasa untuk <b>mengubah</b> data yang sudah ada, sheet bertanda <b>(Baru)</b> untuk <b>menambah</b> data baru.</p>
			<button type=button class=mybutton onclick=uploadTemplate()>Unduh Template Excel</button>
			<p style='margin:10px 0 0'>Klik sel di Excel untuk melihat petunjuk isinya. Kolom berjudul kuning yang diisi.</p>
		</div>
		<div class='upKartu upMati' data-langkah=1>
			<h4><span>3</span>Upload dan periksa</h4>
			<label class=upLepas id=upLepas><input type=file id=filex name=filex onchange=uploadGantiFile()><span id=upNamaFile></span></label>
			<div data-untuk=ubah style='display:none;margin-bottom:10px;line-height:22px'>
				<label><input type=radio name=upCara id=upCaraTambah onchange=uploadReset() checked> Tambah saja, yang sudah ada dilewati</label><br>
				<label><input type=radio name=upCara id=upCaraUbah onchange=uploadReset()> Tambah dan ubah yang sudah ada</label>
			</div>
			<button type=button class=mybutton onclick=uploadPreview()>Preview</button>
			<button type=button class=mybutton id=upSimpan onclick=uploadSimpan() disabled>" . $_SESSION['lang']['save'] . "</button>
			<p style='margin:10px 0 0'>Preview membuka jendela hasil pemeriksaan. Simpan aktif setelah Preview tanpa kesalahan.</p>
		</div>
	</div>
	<div class='upKartu upPenuh' id=upKotakInfo style='display:none'><div id=upInfo></div></div>
	<div class='upKartu upPenuh' id=upKotakHasil style='display:none'><h4>Hasil</h4><div id=upHasil style='overflow:auto'></div></div>
	<div id=upPopup><div class=upKotak><div class=upKepala>Preview Upload: periksa sebelum disimpan</div><div id=upPopupIsi></div>
		<div class=upKaki><button type=button class=mybutton id=upPopupSimpan onclick=uploadSimpan() style='display:none'>" . $_SESSION['lang']['save'] . "</button> <button type=button class=mybutton onclick=uploadTutupPopup()>Tutup</button></div></div></div>";
	$frm[2] = "<div class='upKartu upPenuh'>
		<div class=upCari>
			<select id=upCariJenis class=myinputtext style='width:320px'>" . str_replace("<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>", "<option value=''>Semua data</option>", $optJenisUpload) . "</select>
			<input type=text id=upCari class=myinputtext maxlength=60 placeholder='Nama user atau file'>
			<label>Dari <input type=date id=upDari class=myinputtext></label>
			<label>Sampai <input type=date id=upSampai class=myinputtext></label>
			<button type=button class=mybutton onclick=uploadRiwayat(0)>Cari</button>
		</div>
		<div id=upRiwayat></div>
	</div>";
	$frm[3] = "<div class='upKartu upPenuh'>
		<h4>Kelengkapan data per PT <button type=button class=mybutton style='margin-left:8px' onclick=uploadKelengkapan()>Muat ulang</button></h4>
		<div id=upKelengkapan></div>
	</div>";
} else {
	$frm[1] = 'Not authorized';
}
#============================================================================================
$hfrm[0] = 'Unposting';
$hfrm[1] = 'Upload';
if (isset($frm[2])) { # tabFRM2 dan tabFRM3 dipakai js/tool_uploadsetup.js
	$hfrm[2] = 'Riwayat Upload';
	$hfrm[3] = 'Kelengkapan Data';
}
//$hfrm[1]=$_SESSION['lang']['list'];
//draw tab, jangan ganti parameter pertama, krn dipakai di javascript
drawTab('FRM', $hfrm, $frm, 200, '100%');

CLOSE_BOX();
echo "</div>";
echo close_body();
?>