<?php
/* =====================================================================================
 * Upload data di menu Administrator > Tools, tab Upload.
 * Dipakai tool_admin.php (keterangan di halaman), tool_slave_uploadsetup.php (template, preview, simpan, riwayat)
 * dan tool_slave_uploadData.php (baca file gaji pokok dan status pajak dari menu SDM). Dashboard kelengkapan data ada di lib/toolKelengkapan.php.
 * Baris Excel setup: judul kelompok di baris 5, judul kolom di baris 6, data mulai baris 7.
 * ===================================================================================== */

require_once(__DIR__ . '/toolUploadPo.php');
require_once(__DIR__ . '/toolUploadMaster.php');
require_once(__DIR__ . '/toolUploadRiwayat.php');

define('TUP_MAKS_FILE', 10485760);
define('TUP_MAKS_TAMPIL', 300);

# kesalahan yang pesannya boleh dibaca user; pesan database tidak ditampilkan mentah
class TupException extends Exception
{
}

function tup_boleh()
{
	return isset($_SESSION['empl']['bagian']) and ($_SESSION['empl']['bagian'] == 'IT' or $_SESSION['empl']['bagian'] == 'BOD');
}

# hak buka menu dari Pengaturan Akses, sama dengan master_mainMenu: security off = semua, detail = tabel auth, selain itu access_level
function tup_akses_menu($action)
{
	if (isset($_SESSION['security']) and $_SESSION['security'] == 'off') {
		return true;
	}
	$menu = tup_ambil("select id,access_level from menu where action=? and hide=0", array($action));
	if (isset($_SESSION['access_type']) and $_SESSION['access_type'] == 'detail') {
		$punya = array_map('trim', explode(',', isset($_SESSION['allpriv']) ? (string)$_SESSION['allpriv'] : ''));
		foreach ($menu as $m) {
			if (in_array((string)$m['id'], $punya, true)) {
				return true;
			}
		}
		return false;
	}
	$level = isset($_SESSION['standard']['access_level']) ? (int)$_SESSION['standard']['access_level'] : 0;
	foreach ($menu as $m) {
		if ((int)$m['access_level'] >= $level) {
			return true;
		}
	}
	return false;
}

# jenis upload yang dibatasi lebih ketat: kode => [action menu yang wajib bisa dibuka, alasan]
function tup_batas_jenis()
{
	return array('TANDAN' => array('kebun_5tandanhathn', 'Upload Tandan per Pokok hanya untuk user yang punya akses menu Kebun > Setup > Tandan Pokok/Thn, karena nilainya dipakai semua PT.'));
}

# '' = boleh, selain itu alasan ditolak
function tup_tolak_jenis($kode)
{
	$batas = tup_batas_jenis();
	if (!isset($batas[$kode]) or tup_akses_menu($batas[$kode][0])) {
		return '';
	}
	return $batas[$kode][1];
}

function tup_h($teks)
{
	return htmlspecialchars(tup_utf($teks), ENT_QUOTES, 'UTF-8');
}

function tup_utf($teks)
{
	return preg_match('//u', (string)$teks) ? (string)$teks : iconv('ISO-8859-1', 'UTF-8', (string)$teks);
}

function tup_query($sql, $isi = array())
{
	global $owlPDO;
	$st = $owlPDO->prepare($sql);
	$st->execute(array_values($isi));
	return $st;
}

function tup_ambil($sql, $isi = array())
{
	return tup_query($sql, $isi)->fetchAll(PDO::FETCH_ASSOC);
}

function tup_tanya($isi)
{
	return count($isi) > 0 ? implode(',', array_fill(0, count($isi), '?')) : "''";
}

/* =====================================================================================
 * JENIS DATA
 * ===================================================================================== */

# 'cara' = apa yang terjadi saat disimpan, 'catatan' = syarat yang perlu diketahui user
# 'ubah' = boleh memilih cara simpan Tambah dan ubah; tanpa itu hanya bisa menambah
function tup_jenis()
{
	static $simpan = null;
	if ($simpan !== null) {
		return $simpan;
	}
	$simpan = array(
		'AREAL' => array(
			'grup' => 'Setup', 'nama' => 'Areal Statement (Setup Blok)', 'sheet' => 'Areal Statement', 'menu' => 'Setup Blok',
			'ringkas' => 'Tahun tanam, luas, jumlah pokok, status, mulai panen, kelas lahan, dan rincian areal per blok.',
			'kunci' => 'Kode Blok',
			'cara' => 'Sheet Areal Statement (Baru) menambah setup blok yang belum ada. Sheet Areal Statement mengubah blok yang sudah ada, hanya di kolom yang diisi.',
			'catatan' => array('Kode blok harus sudah ada di Struktur Organisasi.', 'Blok baru wajib diisi: Tahun Tanam, Luas Produktif, Jumlah Pokok, Status Blok, Inti / Plasma, Basis Buah.')
		),
		'BJR' => array(
			'grup' => 'Setup', 'nama' => 'BJR dan Blok TBM ke TM', 'sheet' => 'BJR TBM ke TM', 'menu' => 'Kebun > Setup > BJR (Berat Janjang Sample)',
			'ringkas' => 'BJR per blok per periode, sekaligus mengubah status blok TBM menjadi TM dan bulan mulai panennya.',
			'kunci' => 'Kode Blok + Periode BJR',
			'cara' => 'Sheet BJR TBM ke TM (Baru) untuk blok yang belum punya BJR. Sheet BJR TBM ke TM untuk blok yang sudah ada: periode baru ditambahkan, periode yang sama dan status blok diubah.',
			'catatan' => array('BJR dan Periode BJR diisi berpasangan.', 'Blok harus sudah punya Setup Blok.', 'Ditolak bila periode BJR sudah tutup buku atau payroll-nya sudah diproses.')
		),
		'HK' => array(
			'grup' => 'Setup', 'nama' => 'HK (Hari Kerja Efektif)', 'sheet' => 'HK', 'menu' => 'SDM > Setup > Hari Kerja Efektif',
			'ringkas' => 'Jumlah hari Minggu dan libur per periode, dan komponen dasar upah harian karyawan Bulanan.',
			'kunci' => 'PT + Periode',
			'cara' => 'Periode yang belum ada ditambahkan, periode yang sudah ada diubah. HKE dihitung sistem.',
			'catatan' => array('Berlaku untuk satu PT, bukan per unit.', 'Periode yang payroll-nya sudah diproses atau yang HKE-nya sudah dipakai transaksi ditolak.')
		),
		'LEMBUR' => array(
			'grup' => 'Setup', 'nama' => 'Lembur', 'sheet' => 'Lembur', 'menu' => 'Setup > Absensi dan Penggajian > Lembur',
			'ringkas' => 'Jam yang dibayar untuk setiap jam lembur, menurut jenis hari.',
			'kunci' => 'Unit + Jenis Hari + Jam Aktual',
			'cara' => 'Jam yang belum ada ditambahkan ke unit yang dipilih, atau ke semua unit PT bila Unit dikosongkan. Jam yang sudah ada diubah.',
			'catatan' => array('Pilih Unit bila perubahan hanya untuk satu unit.', 'Bagian Batas Lembur di sheet belum disimpan, menunya sedang disembunyikan.')
		),
		'UMP' => array(
			'grup' => 'Setup', 'nama' => 'UMP Daerah', 'sheet' => 'UMP Daerah', 'menu' => 'SDM > Setup > UMP Daerah',
			'ringkas' => 'Upah minimum per unit per tahun. Dipakai proses gaji dan BPJS.',
			'kunci' => 'Unit + Tahun',
			'cara' => 'Sheet UMP Daerah (Baru) untuk tahun yang belum ada. Sheet UMP Daerah mengubah nilai tahun yang sudah ada.',
			'catatan' => array('Satu unit satu nilai per tahun.', 'Ditolak bila payroll unit itu di tahun tersebut sudah ada yang diproses.')
		),
		'TRAKSI' => array(
			'grup' => 'Setup', 'nama' => 'Premi Traksi', 'sheet' => 'Premi Traksi', 'menu' => 'Traksi > Setup > Premi Kegiatan 1',
			'ringkas' => 'Basis dan premi kegiatan kendaraan dan alat berat.',
			'kunci' => 'Unit + Divisi + Kendaraan + Kegiatan + Jenis Hari + Jenis Basis + Posisi',
			'cara' => 'Sheet Premi Traksi (Baru) menambah kombinasi baru. Sheet Premi Traksi mengubah yang sudah ada di kolom yang diisi.',
			'catatan' => array('Divisi UMUM berarti berlaku tanpa divisi.', 'Baris baru wajib diisi Premi 1.', 'Setup ini tidak punya tanggal berlaku, jadi langsung dipakai proses premi berikutnya.')
		),
		'PANEN' => array(
			'grup' => 'Setup', 'nama' => 'Basis Panen per Blok', 'sheet' => 'Basis Panen per Blok', 'menu' => 'Kebun > Setup > Basis Panen (Kg)',
			'ringkas' => 'Basis kg, basis ha, premi lebih basis, dan premi brondolan per induk blok.',
			'kunci' => 'Induk Blok + Tipe Hari + Berlaku Mulai',
			'cara' => 'Masuk sebagai setup periode baru dengan status Belum diajukan. Kolom yang kosong mengikuti nilai sekarang.',
			'catatan' => array('Berlaku Mulai wajib diisi.', 'Belum dipakai proses premi sebelum diajukan dan disetujui di menu Basis Panen (Kg).', 'Periode yang sudah disetujui atau sedang diajukan tidak bisa diganti, pakai periode lain.', 'Ditolak bila periode itu sudah tutup buku atau payroll-nya sudah diproses.')
		),
		'MUAT' => array(
			'grup' => 'Setup', 'nama' => 'Upah Angkut TBS (Basis Muat, Kebun)', 'sheet' => 'Basis Muat', 'menu' => 'Kebun > Setup > Upah Angkut TBS',
			'ringkas' => 'Tarif muat TBS Rp/Kg per divisi, kegiatan, dan jenis hari.',
			'kunci' => 'Divisi + Kegiatan + Jenis Hari + Berlaku Mulai',
			'cara' => 'Sheet Basis Muat (Baru) untuk divisi, kegiatan, dan jenis hari yang belum punya tarif. Sheet Basis Muat untuk tarif yang sudah ada: tanggal berlaku baru ditambahkan, tanggal yang sama diubah.',
			'catatan' => array('Berlaku Mulai wajib diisi, sebaiknya tanggal 1.', 'Ditolak bila periode itu sudah tutup buku atau payroll-nya sudah diproses.', 'Kolom Basis Muat belum disimpan karena sistem belum punya tempatnya.')
		),
		'TANDAN' => array(
			'grup' => 'Setup', 'nama' => 'Tandan per Pokok per Tahun', 'sheet' => 'Tandan per Pokok', 'menu' => 'Kebun > Setup > Tandan Pokok/Thn',
			'ringkas' => 'Jumlah tandan per pokok per tahun untuk setiap kelas lahan dan tahun tanam. Dipakai menu Ambil Kg Timbangan.',
			'kunci' => 'Kelas Lahan + Tahun Tanam + Periode Awal + Periode Akhir',
			'cara' => 'Sheet Tandan per Pokok (Baru) untuk kelas lahan dan tahun tanam yang belum punya nilai. Sheet Tandan per Pokok untuk yang sudah ada: rentang periode baru ditambahkan, rentang yang sama diubah.',
			'catatan' => array('Setup ini tidak dibedakan per PT, jadi berlaku untuk semua PT yang punya blok dengan kelas lahan dan tahun tanam itu.', 'Rentang periode tidak boleh bertumpuk dengan rentang yang sudah ada.', 'Ditolak bila Periode Awal sudah tutup buku di unit yang memakai nilai itu.')
		),
		'ANGKUT' => array(
			'grup' => 'Setup', 'nama' => 'Harga Loading dan Angkut TBS (Kontrak)', 'sheet' => 'Harga Angkut TBS', 'menu' => 'Kontrak > Setup > Harga Loading dan Angkut TBS',
			'ringkas' => 'Harga angkut dan muat TBS kontraktor Rp/Kg per induk blok, PKS tujuan, jenis kendaraan, dan No SPK, untuk TPH-PKS 1 sampai 7.',
			'kunci' => 'Induk Blok + PKS Tujuan + Jenis Kendaraan + No SPK + Berlaku Mulai',
			'cara' => 'Masuk sebagai harga dengan tanggal berlaku baru dan status Belum diajukan. Sheet Harga Angkut TBS (Baru) untuk kombinasi yang belum punya harga. Di sheet Harga Angkut TBS, harga yang dikosongkan ikut harga sekarang.',
			'catatan' => array('Berlaku Mulai wajib diisi dan belum boleh ada di kombinasi itu.', 'Setelah disimpan, ajukan lewat menu Harga Loading dan Angkut TBS supaya disetujui.', 'Angkut atau muat yang dipakai disimpan lengkap TPH-PKS 1 sampai 7, yang kosong jadi 0, sama dengan menu.', 'Ditolak bila periode tanggal berlaku sudah tutup buku.')
		),
		'GAPOK' => array(
			'grup' => 'Gaji dan pajak karyawan', 'nama' => 'Gaji Pokok dan Tunjangan', 'menu' => 'SDM > Setup > Gaji Pokok',
			'ringkas' => 'Nilai komponen gaji per karyawan per periode.',
			'cara' => 'Komponen yang belum ada ditambahkan. Dengan pilihan Ubah, komponen yang sama di periode yang sama ikut diubah.',
			'catatan' => array('Unit mengikuti lokasi tugas karyawan.', 'Ditolak bila payroll periode itu sudah diproses.'),
			'kolom' => array(
				array('tahun', 'periode', 1, '2026-12', 'Periode gaji, YYYY-MM'),
				array('nik', 'nik', 1, '112050037', 'NIK karyawan'),
				array('idkomponen', 'komponen', 1, '1', 'ID komponen gaji, 1 = Gaji Pokok'),
				array('jumlah', 'angka', 1, '3500000', 'Nilai rupiah')
			)
		),
		'PTKP' => array(
			'grup' => 'Gaji dan pajak karyawan', 'nama' => 'Status Pajak (PTKP)', 'menu' => 'SDM > Data Karyawan',
			'ringkas' => 'Status pajak karyawan.',
			'cara' => 'Karyawan yang status pajaknya kosong diisi. Dengan pilihan Ubah, status pajak yang sudah ada ikut diubah.',
			'catatan' => array('Hanya bisa saat periode gaji unit yang masih terbuka adalah Januari.'),
			'kolom' => array(
				array('nik', 'nik', 1, '112050037', 'NIK karyawan'),
				array('statuspajak', 'pajak', 1, 'K1', 'Status pajak: TK0 sampai TK3, K0 sampai K3')
			)
		),
		'ACCBAL' => array(
			'grup' => 'Data awal akuntansi dan gudang', 'nama' => 'Saldo Awal Akun', 'menu' => 'Keuangan',
			'ringkas' => 'Saldo awal akun satu unit untuk satu periode.',
			'cara' => 'Hanya menambah. Akun yang sudah punya saldo di unit dan periode itu ditolak.',
			'catatan' => array('Satu file untuk satu unit dan satu periode.', 'Ditolak bila periode itu atau sesudahnya sudah tutup buku.'),
			'kolom' => array(
				array('kodeorg', 'unit', 1, 'PPPE', 'Kode unit, 4 huruf'),
				array('periode', 'periode6', 1, '202612', 'Periode, YYYYMM tanpa tanda hubung'),
				array('noakun', 'akun', 1, '1110001', 'Nomor akun, 7 angka'),
				array('saldo', 'angka', 1, '190000', 'Saldo awal, kredit ditulis minus')
			)
		),
		'JOURNAL' => array(
			'grup' => 'Data awal akuntansi dan gudang', 'nama' => 'Riwayat Jurnal', 'menu' => 'Keuangan > Jurnal',
			'ringkas' => 'Satu jurnal riwayat beserta rinciannya, langsung berstatus posting.',
			'cara' => 'Hanya menambah. Nomor jurnal yang sudah ada ditolak.',
			'catatan' => array('Satu file untuk satu nomor jurnal, minimal 2 baris.', 'Total debet dan kredit harus seimbang (selisih maksimal 100).', 'Ditolak bila bulan jurnalnya sudah tutup buku.'),
			'kolom' => array(
				array('nojurnal', 'teks', 1, '20261231/PPPE/HIS/001', 'Nomor jurnal'),
				array('tanggal', 'tanggal', 1, '2026-12-31', 'Tanggal, YYYY-MM-DD'),
				array('nourut', 'angka', 0, '1', 'Nomor urut baris'),
				array('noakun', 'akun0', 1, '2111101', 'Nomor akun, 7 angka'),
				array('keterangan', 'teks', 0, 'Saldo hutang supplier', 'Keterangan'),
				array('jumlah', 'angka', 1, '-300000', 'Debet plus, kredit minus'),
				array('matauang', 'teks', 1, 'IDR', 'Mata uang'),
				array('kurs', 'angka', 0, '1', 'Kurs, kosong = 1'),
				array('kodeorg', 'unit', 1, 'PPPE', 'Kode unit'),
				array('kodekegiatan', 'kegiatan', 0, '', 'Kode kegiatan'),
				array('kodeasset', 'teks', 0, '', 'Kode aset'),
				array('kodebarang', 'teks', 0, '', 'Kode barang'),
				array('nik', 'karyawanid', 0, '', 'ID karyawan (karyawanid), bukan NIK'),
				array('kodecustomer', 'customer', 0, '', 'Kode customer'),
				array('kodesupplier', 'supplier', 0, 'S001000001', 'Kode supplier'),
				array('noreferensi', 'teks', 0, '', 'Nomor referensi'),
				array('kodevhc', 'teks', 0, '', 'Kode kendaraan'),
				array('kodeblok', 'blok', 0, '', 'Kode blok, 10 huruf'),
				array('revisi', 'angka', 0, '0', 'Revisi, isi 0'),
				array('kodesegment', 'teks', 0, '0000000001', 'Kode segmen')
			)
		),
		'INV' => array(
			'grup' => 'Data awal akuntansi dan gudang', 'nama' => 'Saldo Awal Gudang', 'menu' => 'Pengadaan > Gudang',
			'ringkas' => 'Saldo awal barang satu gudang untuk satu periode.',
			'cara' => 'Hanya menambah. Barang yang sudah punya stok atau saldo di gudang itu ditolak.',
			'catatan' => array('Satu file untuk satu gudang dan satu periode.', 'Periode akuntansi gudang harus masih terbuka.'),
			'kolom' => array(
				array('kodeorg', 'pt', 1, 'PPP', 'Kode PT pemilik barang'),
				array('kodebarang', 'barang', 1, '31200026', 'Kode barang'),
				array('saldoakhirqty', 'angkaplus', 1, '10', 'Jumlah stok, lebih dari 0'),
				array('hargarata', 'angkaplus', 1, '275000', 'Harga rata-rata, lebih dari 0'),
				array('periode', 'periode', 1, '2026-12', 'Periode, YYYY-MM'),
				array('kodegudang', 'gudang', 1, 'PPPE10', 'Kode gudang')
			)
		),
		'PO' => array(
			'grup' => 'Data awal akuntansi dan gudang', 'nama' => 'PO yang Masih Berjalan', 'menu' => 'Pengadaan > PO',
			'ringkas' => 'PO lama yang barangnya belum diterima semua, langsung berstatus rilis.',
			'cara' => 'Hanya menambah. Nomor PO yang sudah ada ditolak.',
			'catatan' => array('Satu baris = satu barang, isi jumlah yang belum diterima saja.', 'Data kepala PO cukup di baris pertama setiap nomor PO, baris berikutnya boleh kosong.', 'Subtotal, PPN, PPh, dan Nilai PO dihitung otomatis bila kosong.'),
			'kolom' => tupo_kolom()
		)
	) + tum_jenis();
	foreach (array('AREAL', 'BJR', 'HK', 'LEMBUR', 'UMP', 'TRAKSI', 'PANEN', 'MUAT', 'TANDAN', 'ANGKUT', 'GAPOK', 'PTKP') as $kode) {
		$simpan[$kode]['ubah'] = 1;
	}
	return $simpan;
}

# judul kolom data awal yang dibaca user; nama kolom sistem tetap diterima saat upload
function tup_judul($jenis, $k)
{
	if (isset($k[5])) {
		return $k[5];
	}
	$nama = array('kodeorg' => ($jenis == 'PO' or $jenis == 'INV') ? 'Kode PT' : 'Kode Unit', 'tahun' => 'Periode Gaji', 'nik' => $jenis == 'JOURNAL' ? 'ID Karyawan' : 'NIK', 'idkomponen' => 'ID Komponen Gaji', 'jumlah' => $jenis == 'JOURNAL' ? 'Jumlah (Debet +, Kredit -)' : 'Jumlah (Rp)', 'statuspajak' => 'Status Pajak',
		'periode' => 'Periode', 'noakun' => 'Nomor Akun', 'saldo' => 'Saldo Awal (Rp)', 'nojurnal' => 'Nomor Jurnal', 'tanggal' => 'Tanggal', 'nourut' => 'Nomor Urut', 'keterangan' => 'Keterangan', 'matauang' => 'Mata Uang', 'kurs' => 'Kurs', 'kodekegiatan' => 'Kode Kegiatan',
		'kodeasset' => 'Kode Aset', 'kodebarang' => 'Kode Barang', 'kodecustomer' => 'Kode Customer', 'kodesupplier' => 'Kode Supplier', 'noreferensi' => 'Nomor Referensi', 'kodevhc' => 'Kode Kendaraan', 'kodeblok' => 'Kode Blok', 'revisi' => 'Revisi', 'kodesegment' => 'Kode Segmen',
		'saldoakhirqty' => 'Jumlah Stok', 'hargarata' => 'Harga Rata-rata (Rp)', 'kodegudang' => 'Kode Gudang', 'nopo' => 'Nomor PO', 'diskonpersen' => 'Diskon (%)', 'nilaidiskon' => 'Nilai Diskon (Rp)', 'ppn' => 'PPN (Rp)', 'subtotal' => 'Subtotal (Rp)', 'nilaipo' => 'Nilai PO (Rp)',
		'satuan' => 'Satuan', 'jumlahpesan' => 'Jumlah Pesan', 'hargasatuan' => 'Harga Satuan (Rp)');
	if ($jenis == 'PO') {
		$nama = array_merge($nama, tupo_judul());
	}
	return isset($nama[$k[0]]) ? $nama[$k[0]] : $k[0];
}

# keterangan untuk ditampilkan di halaman
function tup_info()
{
	$hasil = array();
	foreach (tup_jenis() as $kode => $j) {
		if (tup_tolak_jenis($kode) !== '') {
			continue; # tidak tampil di pilihan
		}
		$hasil[$kode] = array('nama' => $j['nama'], 'grup' => $j['grup'], 'menu' => $j['menu'], 'ringkas' => $j['ringkas'], 'cara' => $j['cara'], 'catatan' => $j['catatan'], 'setup' => isset($j['sheet']) ? 1 : 0, 'ubah' => isset($j['ubah']) ? 1 : 0);
		if (isset($j['sheet'])) {
			$hasil[$kode]['kunci'] = $j['kunci'];
			$hasil[$kode]['sheet'] = $j['sheet'];
		} else {
			$hasil[$kode]['kolom'] = array();
			foreach ($j['kolom'] as $k) {
				$hasil[$kode]['kolom'][] = array(tup_judul($kode, $k), '', $k[2], $k[3], $k[4]);
			}
		}
	}
	$hasil['SEMUA'] = array('nama' => 'Semua setup dalam satu file', 'grup' => 'Setup', 'menu' => '', 'setup' => 1, 'ubah' => 1, 'sheet' => 'sesuai isi file', 'kunci' => 'sesuai sheet',
		'ringkas' => 'Satu file Excel berisi beberapa sheet setup, misalnya Template Perubahan Setup PPP.',
		'cara' => 'Sheet yang dikenali diproses sekaligus. Bila satu baris salah, tidak ada yang disimpan.',
		'catatan' => array('Urutan proses: Areal Statement, BJR, HK, Lembur, UMP Daerah, Premi Traksi, Basis Panen, Basis Muat, Tandan per Pokok, Harga Angkut TBS.'));
	return $hasil;
}

/* =====================================================================================
 * BACA FILE
 * ===================================================================================== */
function tup_xml($zip, $nama, $wajib = true)
{
	$info = $zip->statName($nama);
	if ($info !== false and $info['size'] > 62914560) {
		throw new TupException('Isi file terlalu besar.');
	}
	$isi = $info === false ? false : $zip->getFromName($nama);
	if ($isi === false) {
		if ($wajib) {
			throw new TupException('File Excel rusak atau bukan .xlsx asli.');
		}
		return null;
	}
	# .xlsx asli tidak pernah memakai DOCTYPE
	if (stripos($isi, '<!DOCTYPE') !== false) {
		throw new TupException('File Excel tidak bisa dibaca.');
	}
	$lama = libxml_use_internal_errors(true);
	$xml = simplexml_load_string($isi, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
	libxml_clear_errors();
	libxml_use_internal_errors($lama);
	if ($xml === false) {
		throw new TupException('File Excel tidak bisa dibaca.');
	}
	return $xml;
}

function tup_teks_si($si)
{
	if (isset($si->t)) {
		return (string)$si->t;
	}
	$teks = '';
	if (isset($si->r)) {
		foreach ($si->r as $r) {
			$teks .= (string)$r->t;
		}
	}
	return $teks;
}

# hasil: [nama sheet => [nomor baris => [indeks kolom => nilai teks]]]
function tup_baca_xlsx($berkas)
{
	if (!class_exists('ZipArchive')) {
		throw new TupException('Ekstensi zip PHP belum aktif di server.');
	}
	$zip = new ZipArchive();
	if ($zip->open($berkas) !== true) {
		throw new TupException('File Excel tidak bisa dibuka.');
	}
	$teks = array();
	$ss = tup_xml($zip, 'xl/sharedStrings.xml', false);
	if ($ss !== null) {
		foreach ($ss->si as $si) {
			$teks[] = tup_teks_si($si);
		}
	}
	$alamat = array();
	foreach (tup_xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $r) {
		$t = str_replace('\\', '/', (string)$r['Target']);
		$alamat[(string)$r['Id']] = substr($t, 0, 1) == '/' ? ltrim($t, '/') : 'xl/' . $t;
	}
	$hasil = array();
	foreach (tup_xml($zip, 'xl/workbook.xml')->sheets->sheet as $s) {
		$atr = $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
		$id = (string)$atr['id'];
		if (!isset($alamat[$id]) or strpos($alamat[$id], 'worksheets') === false) {
			continue;
		}
		$isi = array();
		$no = 0;
		foreach (tup_xml($zip, $alamat[$id])->sheetData->row as $row) {
			$no = isset($row['r']) ? (int)$row['r'] : $no + 1;
			$kolom = -1;
			$baris = array();
			foreach ($row->c as $c) {
				$kolom++;
				if (isset($c['r']) and preg_match('/^([A-Z]+)/', (string)$c['r'], $m)) {
					$kolom = tup_nomor_kolom($m[1]);
				}
				$tipe = (string)$c['t'];
				if ($tipe == 'inlineStr') {
					$nilai = tup_teks_si($c->is);
				} else if (!isset($c->v)) {
					continue;
				} else if ($tipe == 's') {
					$nilai = isset($teks[(int)$c->v]) ? $teks[(int)$c->v] : '';
				} else {
					$nilai = (string)$c->v;
				}
				$nilai = trim(str_replace("\xC2\xA0", ' ', $nilai));
				if ($nilai !== '') {
					$baris[$kolom] = $nilai;
				}
			}
			if (count($baris) > 0) {
				$isi[$no] = $baris;
			}
		}
		$hasil[trim((string)$s['name'])] = $isi;
	}
	$zip->close();
	return $hasil;
}

function tup_nomor_kolom($huruf)
{
	$n = 0;
	for ($i = 0; $i < strlen($huruf); $i++) {
		$n = $n * 26 + ord($huruf[$i]) - 64;
	}
	return $n - 1;
}

function tup_huruf_kolom($n)
{
	$h = '';
	for ($n = $n + 1; $n > 0; $n = (int)(($n - 1) / 26)) {
		$h = chr(65 + ($n - 1) % 26) . $h;
	}
	return $h;
}

# tanggal/periode yang diketik di Excel sering berubah menjadi nomor seri tanggal
function tup_seri_tanggal($nilai, $awal = 36000)
{
	if (preg_match('/^\d{5}(\.\d+)?$/', $nilai) and $nilai > $awal and $nilai < 73000) {
		return gmdate('Y-m-d', ((int)$nilai - 25569) * 86400);
	}
	return null;
}

# hasil: 'YYYY-MM', '' bila kosong, false bila salah
function tup_periode($nilai)
{
	$nilai = trim((string)$nilai);
	if ($nilai === '') {
		return '';
	}
	$seri = tup_seri_tanggal($nilai);
	if ($seri !== null) {
		return substr($seri, 0, 7);
	}
	if (preg_match('/^(20\d\d)[-\/](0?[1-9]|1[0-2])$/', $nilai, $m) or preg_match('/^(20\d\d)(0[1-9]|1[0-2])$/', $nilai, $m)) {
		return $m[1] . '-' . sprintf('%02d', $m[2]);
	}
	if (preg_match('/^(0?[1-9]|1[0-2])[-\/](20\d\d)$/', $nilai, $m)) {
		return $m[2] . '-' . sprintf('%02d', $m[1]);
	}
	return false;
}

# hasil: 'YYYY-MM-DD', '' bila kosong, false bila salah. Tulisan 01-02-2027 dibaca hari-bulan-tahun.
# $lama = tahun 19xx juga diterima, untuk tanggal lahir dan tanggal masuk
function tup_tanggal($nilai, $lama = false)
{
	$nilai = trim((string)$nilai);
	if ($nilai === '') {
		return '';
	}
	$seri = tup_seri_tanggal($nilai, $lama ? 9999 : 36000);
	if ($seri !== null) {
		return $seri;
	}
	$abad = $lama ? '((?:19|20)\d\d)' : '(20\d\d)';
	if (preg_match('/^' . $abad . '[-\/]?(\d{1,2})[-\/]?(\d{1,2})$/', $nilai, $m)) {
		$t = array($m[1], $m[2], $m[3]);
	} else if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/]' . $abad . '$/', $nilai, $m)) {
		$t = array($m[3], $m[2], $m[1]);
	} else {
		return false;
	}
	return checkdate((int)$t[1], (int)$t[2], (int)$t[0]) ? sprintf('%04d-%02d-%02d', $t[0], $t[1], $t[2]) : false;
}

# hasil: angka, '' bila kosong, false bila salah. Teks 1.234,5 dan 3,4 juga dibaca.
function tup_angka($nilai)
{
	$nilai = trim((string)$nilai);
	if ($nilai === '') {
		return '';
	}
	if (is_numeric($nilai)) {
		return round((float)$nilai, 6);
	}
	if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $nilai) or preg_match('/^-?\d+,\d+$/', $nilai)) {
		return round((float)str_replace(',', '.', str_replace('.', '', $nilai)), 6);
	}
	return false;
}

# pemisah kolom CSV dikenali dari baris judul
function tup_pemisah($baris)
{
	$pilih = ',';
	$banyak = 0;
	foreach (array(',', ';', "\t", '|') as $p) {
		$n = substr_count($baris, $p);
		if ($n > $banyak) {
			$banyak = $n;
			$pilih = $p;
		}
	}
	return $pilih;
}

# baca file data awal (CSV atau Excel) menjadi [[kolom, ...], ...]; baris pertama = judul, baris kosong dibuang
# $nomor diisi nomor baris asli di file
function tup_baca_data($berkas, $ext, $jenis, $pemisah = 'auto', &$nomor = null)
{
	$semua = tup_jenis();
	$kolom = isset($semua[$jenis]['kolom']) ? $semua[$jenis]['kolom'] : array();
	$hasil = $nomor = array();
	if ($ext == 'xlsx') {
		$sheet = tup_baca_xlsx($berkas);
		$isi = isset($sheet['Data']) ? $sheet['Data'] : reset($sheet);
		$lebar = 0;
		foreach (($isi === false ? array() : $isi) as $no => $b) {
			if ($lebar == 0) {
				$lebar = max(array_keys($b)) + 1;
			}
			$baris = array();
			for ($i = 0; $i < $lebar; $i++) {
				$baris[$i] = isset($b[$i]) ? $b[$i] : '';
			}
			$hasil[] = $baris;
			$nomor[] = $no;
		}
	} else {
		$isi = file_get_contents($berkas);
		if (strpos($isi, "\0") !== false) {
			throw new TupException('File bukan CSV teks. Simpan ulang sebagai CSV, atau pakai .xlsx.');
		}
		$isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi);
		if ($pemisah == 'auto' or $pemisah == '') {
			$pemisah = tup_pemisah(strtok($isi, "\r\n"));
		}
		$fp = fopen('php://temp', 'r+');
		fwrite($fp, str_replace(array("\r\n", "\r"), "\n", $isi));
		rewind($fp);
		$no = 0;
		while (($b = fgetcsv($fp, 0, $pemisah, '"', '\\')) !== false) {
			$no++;
			$b = array_map('trim', array_map('strval', $b));
			if (implode('', $b) === '' or substr($b[0], 0, 1) == '#') {
				continue;
			}
			$hasil[] = $b;
			$nomor[] = $no;
		}
		fclose($fp);
	}
	# seri tanggal Excel dikembalikan ke bentuk yang dipakai sistem
	$bentuk = array();
	if (count($hasil) > 0) {
		foreach ($hasil[0] as $i => $judul) {
			$judul = trim(rtrim(trim($judul), '*'));
			$hasil[0][$i] = strtolower($judul);
			foreach ($kolom as $k) {
				if (strcasecmp($judul, tup_judul($jenis, $k)) == 0) {
					$hasil[0][$i] = $k[0];
				}
				if ($k[0] == $hasil[0][$i]) {
					$bentuk[$i] = $k[1];
				}
			}
		}
	}
	for ($n = 1; $n < count($hasil); $n++) {
		foreach ($bentuk as $i => $tipe) {
			$v = isset($hasil[$n][$i]) ? $hasil[$n][$i] : '';
			if ($tipe == 'tanggal' or $tipe == 'tanggallama') {
				$v = tup_tanggal($v, $tipe == 'tanggallama');
			} else if ($tipe == 'periode' or $tipe == 'periode6') {
				$v = tup_periode($v);
				if ($tipe == 'periode6' and $v !== false) {
					$v = str_replace('-', '', $v);
				}
			} else if (substr($tipe, 0, 5) == 'angka' or $tipe == 'bulat') {
				$v = tup_angka($v);
				$v = is_float($v) ? tup_angka_teks($v) : $v;
			}
			if ($v !== false) {
				$hasil[$n][$i] = $v;
			}
		}
	}
	return $hasil;
}

# angka tanpa notasi ilmiah dan tanpa nol di belakang
function tup_angka_teks($angka)
{
	$t = number_format((float)$angka, 6, '.', '');
	$t = rtrim(rtrim($t, '0'), '.');
	return ($t === '' or $t === '-0') ? '0' : $t;
}

/* =====================================================================================
 * TULIS EXCEL
 * $sheet = array('nama', 'baris' => [nomor => [[nilai, gaya], ...]], 'lebar', 'beku' => sel, 'saring' => rentang,
 *                'gabung' => [rentang], 'pilihan' => [[rentang, isi], ...])
 * ===================================================================================== */
function tup_gaya()
{
	# nama => [font, fill, border, numFmt, rata tengah/bungkus]
	return array(
		'biasa' => array(0, 0, 0, 0, 0), 'judul' => array(1, 0, 0, 0, 0), 'ket' => array(2, 0, 0, 0, 0), 'tebal' => array(3, 0, 0, 0, 0),
		'hkunci' => array(4, 2, 1, 0, 1), 'hlama' => array(3, 3, 1, 0, 1), 'hbaru' => array(3, 4, 1, 0, 1),
		'kunci' => array(0, 0, 1, 49, 0), 'lama' => array(5, 5, 1, 0, 0), 'lamat' => array(5, 5, 1, 49, 0), 'lamad' => array(5, 5, 1, 14, 0),
		'baru' => array(0, 6, 1, 0, 0), 'barut' => array(0, 6, 1, 49, 0), 'barud' => array(0, 6, 1, 14, 0), 'catat' => array(2, 0, 1, 0, 0)
	);
}

function tup_x($teks)
{
	return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', tup_utf($teks)), ENT_QUOTES, 'UTF-8');
}

function tup_sheet_xml($s, $pertama)
{
	$gaya = array_flip(array_keys(tup_gaya()));
	$x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"' . ($pertama ? ' tabSelected="1"' : '') . '>';
	if (isset($s['beku']) and preg_match('/^([A-Z]+)(\d+)$/', $s['beku'], $m)) {
		$kol = tup_nomor_kolom($m[1]);
		$x .= '<pane' . ($kol > 0 ? ' xSplit="' . $kol . '"' : '') . ' ySplit="' . ($m[2] - 1) . '" topLeftCell="' . $s['beku'] . '" activePane="' . ($kol > 0 ? 'bottomRight' : 'bottomLeft') . '" state="frozen"/>';
	}
	$x .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols>';
	foreach ($s['lebar'] as $i => $l) {
		$x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $l . '" customWidth="1"/>';
	}
	$x .= '</cols><sheetData>';
	ksort($s['baris']);
	foreach ($s['baris'] as $no => $baris) {
		$x .= '<row r="' . $no . '"' . ((isset($s['tinggi'][$no])) ? ' ht="' . $s['tinggi'][$no] . '" customHeight="1"' : '') . '>';
		foreach ($baris as $i => $sel) {
			$a = '<c r="' . tup_huruf_kolom($i) . $no . '" s="' . $gaya[$sel[1]] . '"';
			$v = $sel[0];
			if ($v === '' or $v === null) {
				$x .= $a . '/>';
			} else if (is_int($v) or is_float($v)) {
				$x .= $a . '><v>' . tup_angka_teks($v) . '</v></c>';
			} else if (substr($v, 0, 2) == '=I') {
				$x .= $a . ' t="str"><f>' . tup_x(substr($v, 1)) . '</f><v></v></c>';
			} else {
				$x .= $a . ' t="inlineStr"><is><t xml:space="preserve">' . tup_x($v) . '</t></is></c>';
			}
		}
		$x .= '</row>';
	}
	$x .= '</sheetData>';
	if (isset($s['saring'])) {
		$x .= '<autoFilter ref="' . $s['saring'] . '"/>';
	}
	if (isset($s['gabung']) and count($s['gabung']) > 0) {
		$x .= '<mergeCells count="' . count($s['gabung']) . '">';
		foreach ($s['gabung'] as $g) {
			$x .= '<mergeCell ref="' . $g . '"/>';
		}
		$x .= '</mergeCells>';
	}
	if (isset($s['pilihan']) and count($s['pilihan']) > 0) {
		$x .= '<dataValidations count="' . count($s['pilihan']) . '">';
		foreach ($s['pilihan'] as $p) {
			# [sel, daftar pilihan, judul petunjuk, petunjuk]; batas Excel: judul 32 huruf, petunjuk 255 huruf
			# daftar pilihan bisa berupa array atau rentang sel ('Daftar Kode'!$A$2:$A$9)
			$rumus = is_array($p[1]) ? (count($p[1]) > 0 ? '"' . tup_x(implode(',', $p[1])) . '"' : '') : tup_x($p[1]);
			$x .= '<dataValidation' . ($rumus !== '' ? ' type="list"' . (is_array($p[1]) ? '' : ' errorStyle="warning"') . ' showErrorMessage="1" errorTitle="Pilihan" error="' . (is_array($p[1]) ? 'Pilih dari daftar.' : 'Tidak ada di daftar. Kode saja tanpa keterangan juga boleh.') . '"' : '') . ' allowBlank="1"' . (isset($p[3]) ? ' showInputMessage="1" promptTitle="' . tup_x(substr($p[2], 0, 32)) . '" prompt="' . tup_x(substr($p[3], 0, 255)) . '"' : '') . ' sqref="' . $p[0] . '"' . ($rumus !== '' ? '><formula1>' . $rumus . '</formula1></dataValidation>' : '/>');
		}
		$x .= '</dataValidations>';
	}
	return $x . '</worksheet>';
}

function tup_kirim_xlsx($sheets, $nama)
{
	$fonts = array('<sz val="10"/><name val="Arial"/>', '<b/><sz val="14"/><name val="Arial"/>', '<sz val="9"/><color rgb="FF666666"/><name val="Arial"/>', '<b/><sz val="10"/><name val="Arial"/>',
		'<b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/>', '<sz val="10"/><color rgb="FF555555"/><name val="Arial"/>');
	$isi = array('1F4E78', 'BFBFBF', 'FFD966', 'EDEDED', 'FFF9DB');
	$st = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="' . count($fonts) . '"><font>' . implode('</font><font>', $fonts) . '</font></fonts><fills count="' . (count($isi) + 2) . '"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
	foreach ($isi as $w) {
		$st .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $w . '"/></patternFill></fill>';
	}
	$sisi = '';
	foreach (array('left', 'right', 'top', 'bottom') as $b) {
		$sisi .= '<' . $b . ' style="thin"><color rgb="FFD0D0D0"/></' . $b . '>';
	}
	$st .= '</fills><borders count="2"><border/><border>' . $sisi . '</border></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="' . count(tup_gaya()) . '">';
	foreach (tup_gaya() as $g) {
		$st .= '<xf numFmtId="' . $g[3] . '" fontId="' . $g[0] . '" fillId="' . $g[1] . '" borderId="' . $g[2] . '" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">' . ($g[4] ? '<alignment horizontal="center" vertical="center" wrapText="1"/>' : '<alignment vertical="center"/>') . '</xf>';
	}
	$st .= '</cellXfs></styleSheet>';

	$tmp = tempnam(sys_get_temp_dir(), 'tup');
	$zip = new ZipArchive();
	if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
		throw new TupException('File template tidak bisa dibuat.');
	}
	$ct = $wb = $rel = $dn = '';
	foreach (array_values($sheets) as $i => $s) {
		$n = $i + 1;
		$ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		$wb .= '<sheet name="' . tup_x($s['nama']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
		$rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
		if (isset($s['saring'])) {
			$dn .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\'' . tup_x($s['nama']) . '\'!' . preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $s['saring']) . '</definedName>';
		}
		$zip->addFromString('xl/worksheets/sheet' . $n . '.xml', tup_sheet_xml($s, $i == 0));
	}
	$kepala = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
	$zip->addFromString('[Content_Types].xml', $kepala . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $ct . '</Types>');
	$zip->addFromString('_rels/.rels', $kepala . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
	$zip->addFromString('xl/workbook.xml', $kepala . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wb . '</sheets>' . ($dn == '' ? '' : '<definedNames>' . $dn . '</definedNames>') . '<calcPr calcId="0" fullCalcOnLoad="1"/></workbook>');
	$zip->addFromString('xl/_rels/workbook.xml.rels', $kepala . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rel . '<Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
	$zip->addFromString('xl/styles.xml', $st);
	$zip->close();
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
	header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $nama) . '"');
	header('Content-Length: ' . filesize($tmp));
	header('Cache-Control: max-age=0');
	readfile($tmp);
	unlink($tmp);
}
