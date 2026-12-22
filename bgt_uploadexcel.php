<?php
require_once('master_validation.php');
include('lib/nangkoelib.php');
include_once('lib/zLib.php');
include('lib/zFunction.php');
echo open_body();
include('master_mainMenu.php');
?>
<script src='js/Chart.js'></script>
<link href='lib/select2/css/select2.css' rel='stylesheet'>
<script src='lib/select2/js/select2.js'></script>
<script language=javascript1.2 src='js/bgt_uploadexcel.js?v=<?php echo time(); ?>'></script>
<?php

OPEN_BOX('', '<span class=judul>' . getMenu('bgt_uploadexcel') . '</span>');
echo "<table border=0>
	<tr valign=middle>
		<td align=center style='width:100px;cursor:pointer;' onclick=inputBaru()>
			<img class=delliconBig src=images/skyblue/addbig.png title='Isi budget satu per satu di sistem'><br>" . $_SESSION['lang']['new'] . "
		</td>
		<td align=center style='width:100px;cursor:pointer;' onclick=uploadBaru()>
			<img class=delliconBig src=images/skyblue/upload.png title='Isi atau ganti budget sekaligus dari file Excel'><br>Upload Excel
		</td>
		<td align=center style='width:100px;cursor:pointer;' onclick=daftarUpload()>
			<img class=delliconBig src=images/skyblue/list.png title='" . $_SESSION['lang']['list'] . "'><br>" . $_SESSION['lang']['list'] . "
		</td>
	</tr></table>";
CLOSE_BOX();

# jenis upload menurut tipe unit PPP yang boleh diakses user; kunci dan nama sama dengan uxl_jenis() di slave
$namajenis = array('KEBUN' => 'Kebun', 'HOLDING' => 'HO', 'PABRIK' => 'Pabrik', 'KANWIL' => 'RO');
$unitjenis = array();
$milik = getOrgDetail(1);
$milik = is_array($milik) ? array_keys($milik) : array();
if (count($milik) > 0) {
	$st = $owlPDO->prepare("select kodeorganisasi, tipe from organisasi where induk='PPP' and length(kodeorganisasi)=4 and kodeorganisasi in (" . implode(',', array_fill(0, count($milik), '?')) . ") order by kodeorganisasi");
	$st->execute($milik);
	foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $bar) {
		$unitjenis[$bar['tipe']][] = $bar['kodeorganisasi'];
	}
}
$optJenis = $tanpaunit = '';
foreach ($namajenis as $kode => $nama) {
	if (isset($unitjenis[$kode])) {
		$optJenis .= "<option value='" . $kode . "' data-unit='" . htmlspecialchars(implode(', ', $unitjenis[$kode]), ENT_QUOTES, 'UTF-8') . "'>" . $nama . "</option>";
	} else {
		$tanpaunit .= ($tanpaunit == '' ? '' : ', ') . $nama;
	}
}

echo "<div id=formUpload style='display:none'>";
OPEN_BOX();
echo "<div style='display:flex;flex-wrap:wrap;gap:8px;'><fieldset style='flex:1 1 380px;margin:0;'><legend>" . $_SESSION['lang']['form'] . "</legend>
	<table border=0>
		<tr>
			<td nowrap>" . $_SESSION['lang']['budgetyear'] . "</td><td>:</td>
			<td><input type=text class=myinputtextnumber id=tahunBudget maxlength=4 style='width:145px;' value='" . (date('Y') + 1) . "' onkeypress=\"return angka_doang(event);\" oninput=\"gantiFile();cekTemplate();\"></td>
		</tr>
		<tr>
			<td>Jenis</td><td>:</td>
			<td><select id=jenisBudget onchange=gantiJenis() style='width:150px;'><option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>" . $optJenis . "</select>"
				. ($tanpaunit == '' ? '' : "<br><small>Tidak tampil karena tidak ada unit yang bisa anda akses: " . $tanpaunit . "</small>") . "</td>
		</tr>
		<tr>
			<td>" . $_SESSION['lang']['unit'] . "</td><td>:</td>
			<td id=unitJenis>-</td>
		</tr>
		<tr>
			<td>Template</td><td>:</td>
			<td><select id=unitTemplate onchange=cekTemplate() style='width:150px;' title='Unit yang tampil di daftar pilihan template'></select>
				<button class=mybutton onclick=unduhTemplate()>Unduh Template</button>
				<div id=pilihTemplate style='display:none;margin-top:4px;line-height:1.6;'>
					<label id=labelTerisi><input type=radio name=isiTemplate id=templateTerisi value=1> Terisi data budget yang sudah ada</label><br>
					<label><input type=radio name=isiTemplate id=templateKosong value=0 checked> Kosong</label><br>
					<small id=ketTemplate></small>
				</div></td>
		</tr>
		<tr>
			<td nowrap>" . $_SESSION['lang']['file'] . " (.xlsx)</td><td>:</td>
			<td><input type=file id=fileBudget accept='.xlsx' onchange=gantiFile()></td>
		</tr>
		<tr>
			<td></td><td></td>
			<td>
				<button class=mybutton onclick=previewUpload() style='color:blue;'>Preview</button>
				<button class=mybutton id=btnSimpan onclick=simpanUpload() disabled>" . $_SESSION['lang']['save'] . "</button>
			</td>
		</tr>
	</table>
	</fieldset>
	<fieldset style='flex:2 1 480px;margin:0;'><legend>Cara pakai</legend>
		<ol style='margin:4px 0;padding-left:20px;line-height:1.5;'>
		<li>Isi Tahun Budget, pilih Jenis, klik Unduh Template, lalu isi di Excel. Kolom berjudul kuning tinggal dipilih dari daftar, kolom abu-abu terisi sendiri.
			Blok di sheet Areal dan divisi di sheet Produksi sudah terisi dari Setup Blok, tinggal diperiksa dan diisi tonnya.
			Kalau budget tahun itu sudah pernah diisi, pilih template Terisi untuk merevisi data yang ada, atau Kosong untuk mengisi dari awal.</li>
		<li>Pilih file lalu klik Preview. Tahun di file harus sama dengan Tahun Budget di form. Baris merah harus diperbaiki di Excel, baris kuning hanya catatan.
			<ul style='margin:0;padding-left:16px;'>
			<li>Susunan sheet Kebun sama dengan Excel RAT: per fase, Inti dan Pls (plasma). Semua kegiatan sudah tertulis, cukup isi TK, KONTRAK, dan Fisik per bulan.</li>
			<li>Sebaran per bulan terisi sendiri: % dari Fisik per bulan, lalu Rp = Biaya x %. Tanpa fisik, isi % sendiri atau kosongkan supaya dibagi rata 12 bulan.</li>
			<li>Template HO dan RO sama: Biaya_Umum dan Capex. Template Pabrik: Biaya_Pabrik per stasiun, Produksi_Olah, Biaya_Umum, dan Capex. Sheet dan unit jenis lain dilewati.</li>
			<li>Setelah Preview muncul dashboard budget: ringkasan, grafik, material per barang, VRA per kendaraan, dan produksi. Dashboard yang sudah tersimpan dibuka lewat ikon Lihat di daftar.</li>
			</ul></li>
		<li>Klik Simpan. Upload ulang mengganti upload sebelumnya untuk tahun dan unit yang sama, data jenis lain tidak berubah.</li>
		<li>Salah sedikit tidak perlu upload ulang: klik ikon Edit pada satu unit di daftar, lalu di tab Input pakai ikon Ubah, Hapus, atau tombol Tambah. Dashboard ada di tab Hasil, sisanya di tab Informasi. Budget juga bisa diisi satu per satu tanpa Excel lewat tombol Baru.
			Setiap perubahan tercatat di Riwayat Perubahan. Kegiatan Kebun baru bisa diisi setelah Areal ada (tombol Areal atau Excel). Produksi, bibit, dan biaya per kendaraan tetap lewat Excel.</li>
		<li>Bila sudah final, klik ikon Tutup (gembok) di daftar supaya budget tidak bisa diganti lagi.</li>
		</ol>
	</fieldset>
	<fieldset style='flex:2 1 480px;margin:0;'><legend>Material dan VRA (template Kebun)</legend>
		<ul style='margin:4px 0;padding-left:20px;line-height:1.5;'>
		<li>Material: sudah terisi barang yang dipakai 12 bulan terakhir per unit. Isi Kebutuhan 1 Th atau Kebutuhan per bulan, periksa Harga Sat. Yang tidak dipakai dibiarkan kosong.</li>
		<li>VRA: kendaraan aktif sudah terisi, sama dengan REKAP RAT VRA PER UNIT. Isi TOTAL HM, KM dan biayanya, Rp/HM terhitung sendiri. Kode Alat diisi dari master kendaraan. Yang belum dibeli memakai kode sementara: kode unit, 3 angka, lalu NEW.</li>
		<li>Alokasi_VRA: isi HM/KM per kegiatan dan divisi atau unit. Biayanya masuk sendiri ke kolom VRA di sheet fase dan Biaya_Umum. Sheet Cek Alokasi VRA menunjukkan yang belum dialokasikan.</li>
		<li>Budget per kendaraan ikut tersimpan ke Budget Traksi. Total budget tidak dobel karena biaya itu dihitung lewat kegiatan.</li>
		<li>Bibit diisi di sheet Kebutuhan_Bibit (pokok dan harga), jangan diisi lagi di sheet Material.</li>
		<li>Template Pabrik: barang dan kendaraan tetap diisi per baris di sheet Biaya_Pabrik.</li>
		</ul>
	</fieldset></div>";
CLOSE_BOX();
echo "</div>";

# Baru: isi budget satu baris di sistem. Form dan Rincian unit tampil di sini, bukan di pop up.
$optInput = '';
foreach ($namajenis as $kode => $nama) {
	if (isset($unitjenis[$kode]) and $kode != 'PABRIK') {
		$optInput .= "<option value='" . $kode . "' data-unit='" . htmlspecialchars(implode(', ', $unitjenis[$kode]), ENT_QUOTES, 'UTF-8') . "'>" . $nama . "</option>";
	}
}
echo "<div id=kotakKerja style='display:none'>";
OPEN_BOX();
echo "<div id=pilihBaru style='display:none'><fieldset style='margin:0 0 8px;'><legend>Isi Budget di Sistem</legend>
	<table border=0>
		<tr>
			<td nowrap>" . $_SESSION['lang']['budgetyear'] . "</td><td>:</td>
			<td><input type=text class=myinputtextnumber id=tahunInput maxlength=4 style='width:145px;' value='" . (date('Y') + 1) . "' onkeypress=\"return angka_doang(event);\" oninput=tutupForm()></td>
		</tr>
		<tr>
			<td>Jenis</td><td>:</td>
			<td><select id=jenisInput onchange=gantiJenisInput() style='width:150px;'><option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>" . $optInput . "</select></td>
		</tr>
		<tr>
			<td>" . $_SESSION['lang']['unit'] . "</td><td>:</td>
			<td><select id=unitInput onchange=tutupForm() style='width:150px;'></select></td>
		</tr>
		<tr>
			<td>Bagian</td><td>:</td>
			<td><select id=bagianInput onchange=tutupForm() style='width:150px;'></select></td>
		</tr>
		<tr>
			<td></td><td></td>
			<td><button class=mybutton onclick=bukaFormBaru()>Buka Form</button> <button class=mybutton onclick=daftarUpload()>Batal</button></td>
		</tr>
	</table>
	<small>Satu kali simpan = satu baris (satu kegiatan pada satu fase, satu akun Biaya Umum, atau satu barang Capex). Sesudah disimpan, Rincian unit itu terbuka untuk menambah baris berikutnya.
	Budget Pabrik hanya lewat Upload Excel.</small>
	</fieldset></div>
	<div id=wadahForm style='display:none'></div>
	<div id=isiRincian></div>";
CLOSE_BOX();
echo "</div>";

echo "<div id=kotakHasil>";
OPEN_BOX();
echo "<div id=hasilPreview style='display:none'></div>";
echo "<div id=daftarBudget style='overflow-x:auto;'></div>";
CLOSE_BOX();
echo "</div>";
echo "<script>pasangFilter();daftarUpload();</script>";
echo close_body();
?>
