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
$unitjenis = $namaunit = array();
$milik = getOrgDetail(1);
$milik = is_array($milik) ? array_keys($milik) : array();
if (count($milik) > 0) {
	$st = $owlPDO->prepare("select kodeorganisasi, tipe, namaorganisasi from organisasi where induk='PPP' and length(kodeorganisasi)=4 and kodeorganisasi in (" . implode(',', array_fill(0, count($milik), '?')) . ") order by kodeorganisasi");
	$st->execute($milik);
	foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $bar) {
		$unitjenis[$bar['tipe']][] = $bar['kodeorganisasi'];
		$namaunit[$bar['kodeorganisasi']] = $bar['kodeorganisasi'] . ' - ' . trim($bar['namaorganisasi']);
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
echo "<div class=uxlTiga><fieldset><legend>" . $_SESSION['lang']['form'] . "</legend>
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
	<fieldset><legend>Cara pakai</legend>
		<ol class=uxlLangkah>
		<li>Pilih Tahun, Jenis, Template, lalu klik Unduh Template.</li>
		<li>Isi di Excel: kolom kuning pilih dari daftar, abu-abu otomatis.</li>
		<li>Pilih file, klik Preview: merah wajib diperbaiki, kuning catatan.</li>
		<li>Simpan: mengganti upload lama untuk tahun dan unit yang sama.</li>
		<li>Ubah kecil lewat ikon Edit di Daftar. Final: klik ikon gembok.</li>
		</ol>
		<a href=# class=uxlPetunjuk onclick='bukaPetunjuk();return false;'>Petunjuk lengkap</a>
	</fieldset>
	<fieldset><legend>Material dan VRA (template Kebun)</legend>
		<ul class=uxlLangkah>
		<li>Material: isi kebutuhan dan cek harga. Bibit di Kebutuhan_Bibit.</li>
		<li>VRA: isi HM/KM dan biaya. Kendaraan baru pakai kode ...NEW.</li>
		<li>Alokasi_VRA: bagi HM/KM ke kegiatan, cek di Cek Alokasi VRA.</li>
		<li>Biaya VRA masuk lewat kegiatan, jadi total tidak dobel.</li>
		<li>Pabrik: barang dan kendaraan diisi per baris di Biaya_Pabrik.</li>
		</ul>
		<a href=# class=uxlPetunjuk onclick='bukaPetunjuk();return false;'>Petunjuk lengkap</a>
	</fieldset></div>
	<div id=isiPetunjuk style='display:none'>
		<div class=uxlPetunjukIsi>
		<h4>Template</h4>
		<ul>
		<li>Blok di sheet Areal dan divisi di sheet Produksi sudah terisi dari Setup Blok, tinggal diperiksa dan diisi tonnya.</li>
		<li>Kalau budget tahun itu sudah pernah diisi, pilih template Terisi untuk merevisi data yang ada, atau Kosong untuk mengisi dari awal.</li>
		<li>Susunan sheet Kebun sama dengan Excel RAT: per fase, Inti dan Pls (plasma). Semua kegiatan sudah tertulis, cukup isi TK, KONTRAK, dan Fisik per bulan.</li>
		<li>Sebaran per bulan terisi sendiri: % dari Fisik per bulan, lalu Rp = Biaya x %. Tanpa fisik, isi % sendiri atau kosongkan supaya dibagi rata 12 bulan.</li>
		<li>Template HO dan RO sama: Biaya_Umum dan Capex. Template Pabrik: Biaya_Pabrik per stasiun, Produksi_Olah, Biaya_Umum, dan Capex. Sheet dan unit jenis lain dilewati.</li>
		</ul>
		<h4>Preview dan Simpan</h4>
		<ul>
		<li>Tahun di file harus sama dengan Tahun Budget di form. Baris merah harus diperbaiki di Excel lalu di-preview lagi, baris kuning hanya catatan.</li>
		<li>Setelah Preview muncul dashboard budget: ringkasan, grafik, material per barang, VRA per kendaraan, dan produksi.</li>
		<li>Upload ulang mengganti upload sebelumnya untuk tahun dan unit yang sama, termasuk yang diinput dan diubah di sistem. Data jenis lain tidak berubah.</li>
		</ul>
		<h4>Sesudah disimpan</h4>
		<ul>
		<li>Klik ikon Edit pada satu unit di Daftar: tab Input untuk Ubah, Hapus, atau Tambah; tab Hasil untuk dashboard; tab Informasi untuk Pengajuan Baru, VRA, Areal, dan Riwayat Perubahan.</li>
		<li>Budget juga bisa diisi tanpa Excel: tombol Baru, pilih Tahun, Jenis, dan Unit, lalu Buka Rincian.</li>
		<li>Kegiatan Kebun baru bisa diisi setelah Areal ada (tombol Areal atau Excel). Produksi, bibit, dan biaya per kendaraan tetap lewat Excel.</li>
		<li>Bila sudah final, klik ikon Tutup (gembok) di Daftar supaya budget tidak bisa diganti lagi.</li>
		</ul>
		<h4>Material dan VRA</h4>
		<ul>
		<li>Material sudah terisi barang yang dipakai 12 bulan terakhir per unit. Isi Kebutuhan 1 Th atau Kebutuhan per bulan, periksa Harga Sat. Yang tidak dipakai dibiarkan kosong.</li>
		<li>VRA: kendaraan aktif sudah terisi, sama dengan REKAP RAT VRA PER UNIT. Isi TOTAL HM, KM dan biayanya, Rp/HM terhitung sendiri. Kode Alat diisi dari master kendaraan. Yang belum dibeli memakai kode sementara: kode unit, 3 angka, lalu NEW.</li>
		<li>Alokasi_VRA: isi HM/KM per kegiatan dan divisi atau unit. Biayanya masuk sendiri ke kolom VRA di sheet fase dan Biaya_Umum. Sheet Cek Alokasi VRA menunjukkan yang belum dialokasikan.</li>
		<li>Budget per kendaraan ikut tersimpan ke Budget Traksi. Total budget tidak dobel karena biaya itu dihitung lewat kegiatan.</li>
		<li>Bibit diisi di sheet Kebutuhan_Bibit (pokok dan harga), jangan diisi lagi di sheet Material.</li>
		<li>Template Pabrik: barang dan kendaraan tetap diisi per baris di sheet Biaya_Pabrik.</li>
		</ul>
		</div>
	</div>";
CLOSE_BOX();
echo "</div>";

# Baru: isi budget satu baris di sistem. Form dan Rincian unit tampil di sini, bukan di pop up.
$optInput = '';
foreach ($namajenis as $kode => $nama) {
	if (isset($unitjenis[$kode]) and $kode != 'PABRIK') {
		$label = array();
		foreach ($unitjenis[$kode] as $u) {
			$label[] = $namaunit[$u];
		}
		# data-nama: teks pilihan unit (kode - nama), urutannya sama dengan data-unit
		$optInput .= "<option value='" . $kode . "' data-unit='" . htmlspecialchars(implode(', ', $unitjenis[$kode]), ENT_QUOTES, 'UTF-8') . "' data-nama='" . htmlspecialchars(implode('|', $label), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>" . $nama . "</option>";
	}
}
# gaya A (sama dengan Lihat): kotak putih bergaris tipis, judul navy, baris tabel putih. Hanya tampilan, isi dan fungsinya tetap.
echo "<style>
	#isiRincian div[data-panel]{background-color:#EEF3F8;}
	#isiRincian fieldset,#wadahForm fieldset,#pilihBaru fieldset,#hasilPreview fieldset{background-color:#FFFFFF;border:1px solid #D6E1EC;border-radius:6px;box-shadow:none;padding:8px 12px 10px;margin:0 0 12px;}
	#isiRincian legend,#wadahForm legend,#pilihBaru legend,#hasilPreview legend{height:auto;background:none;padding:0 4px;margin:0;border-radius:0;color:#275370;font-size:13px;}
	#isiRincian tr.rowcontent,#wadahForm tr.rowcontent,#daftarBudget tr.rowcontent,#hasilPreview tr.rowcontent[data-jenis=biasa]{background-color:#FFFFFF;}
	#isiRincian tr.rowcontent:hover,#wadahForm tr.rowcontent:hover,#daftarBudget tr.rowcontent:hover{background-color:#EAF2FB;}
	#isiRincian details>summary{border-radius:4px;}
	.uxlTiga{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;align-items:stretch;}
	.uxlTiga>fieldset{margin:0;min-width:0;background-color:#FFFFFF;border:1px solid #D6E1EC;border-radius:6px;box-shadow:none;padding:8px 12px 10px;}
	.uxlTiga legend{height:auto;background:none;padding:0 4px;margin:0;border-radius:0;color:#275370;font-size:13px;}
	ol.uxlLangkah{list-style:decimal inside;margin:6px 0 4px;padding-left:4px;line-height:1.9;}
	ul.uxlLangkah{list-style:disc inside;margin:6px 0 4px;padding-left:4px;line-height:1.9;}
	.uxlLangkah li{display:list-item;list-style:inherit;list-style-position:inside;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
	.uxlPetunjuk{color:#1F6FB2;font-size:11px;}
	.uxlPetunjukIsi{padding:4px 10px;line-height:1.5;font-size:12px;}
	.uxlPetunjukIsi h4{margin:10px 0 2px;color:#275370;}
	@media (max-width:1100px){.uxlTiga{grid-template-columns:1fr;}.uxlLangkah li{white-space:normal;}}
</style>";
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
			<td><select id=unitInput style='width:320px;'></select></td>
		</tr>
		<tr>
			<td></td><td></td>
			<td><button class=mybutton onclick=bukaFormBaru()>Buka Rincian</button> <button class=mybutton onclick=daftarUpload()>Batal</button></td>
		</tr>
	</table>
	<small>Unit yang belum punya budget juga bisa dipilih. Budget Pabrik hanya lewat Upload Excel.</small>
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
