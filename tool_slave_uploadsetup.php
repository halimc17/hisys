<?php
/* =====================================================================================
 * Upload setup dan data awal dari Excel/CSV (menu Administrator > Tools, tab Upload).
 * method: template = unduh Excel, preview = periksa isi file tanpa menyimpan, simpan = simpan,
 *         riwayat / rincian / batal = riwayat upload, kelengkapan = dashboard.
 * Pengaman: cara simpan bawaan hanya menambah, periode yang sudah ditutup ditolak, semua perubahan dicatat lewat lib/toolUploadRiwayat.php.
 * Respons sukses diawali OK####, selain itu pesan untuk user.
 * ===================================================================================== */
ob_start(); # spasi dari file include tidak boleh ikut ke file yang diunduh
require_once('master_validation.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
require_once('lib/toolUpload.php');

header('Content-Type: text/html; charset=UTF-8');
@set_time_limit(600);
@ini_set('memory_limit', '512M');

if (!tup_boleh()) {
	exit('Warning : Menu ini hanya untuk bagian IT dan BOD.');
}

$method = checkPostGet('method', '');
$jenis = checkPostGet('jenis', '');
$pt = checkPostGet('pt', '');
$unit = checkPostGet('unit', '');
$cara = checkPostGet('cara', '') === 'ubah' ? 'ubah' : 'tambah';
$daftar = tup_jenis();

try {
	if ($method == 'kelengkapan') {
		require_once('lib/toolKelengkapan.php');
		exit('OK####' . tkl_tampil());
	}
	if ($method == 'riwayat') {
		$isi = array();
		foreach (array('carijenis', 'cari', 'dari', 'sampai') as $k) {
			$v = checkPostGet($k, '');
			$isi[] = is_string($v) ? trim($v) : '';
		}
		exit('OK####' . tur_daftar($isi[0], $isi[1], $isi[2], $isi[3], (int)checkPostGet('hal', 0)));
	}
	if ($method == 'rincian') {
		$aksi = checkPostGet('aksi', '');
		exit('OK####' . tur_rincian((int)checkPostGet('id', 0), is_string($aksi) ? $aksi : '', (int)checkPostGet('hal', 0)));
	}
	if ($method == 'batal') {
		if ($_SERVER['REQUEST_METHOD'] != 'POST' or !isset($_POST['id'])) {
			throw new TupException('Perintah tidak dikenal.');
		}
		$owlPDO->beginTransaction();
		tur_batal((int)$_POST['id']);
		$owlPDO->commit();
		exit('OK####Upload dibatalkan. Data kembali seperti sebelum upload.');
	}
	if (!is_string($jenis) or (!isset($daftar[$jenis]) and $jenis != 'SEMUA')) {
		throw new TupException('Jenis data belum dipilih.');
	}
	if ($jenis != 'SEMUA' and ($x = tup_tolak_jenis($jenis)) !== '') {
		throw new TupException($x);
	}
	$setup = ($jenis == 'SEMUA' or isset($daftar[$jenis]['sheet']));
	if ($jenis != 'SEMUA' and empty($daftar[$jenis]['ubah'])) {
		$cara = 'tambah';
	}
	if ($setup) { # setup: sheet Ubah Data hanya mengubah, sheet Tambah Baru hanya menambah
		$cara = 'ubah';
	}
	$ctx = array('cara' => $cara, 'pt' => '', 'unit' => array(), 'satu' => '', 'hasil' => array(), 'blok' => array(), 'blokbaru' => array());
	if ($setup) {
		ups_lingkup($ctx, $pt, $unit);
	}

	switch ($method) {
		case 'template':
			if ($setup) {
				ups_template($ctx, $jenis == 'SEMUA' ? ups_urutan() : array($jenis));
			} else {
				ups_template_data($jenis);
			}
			break;

		case 'preview':
			list($berkas, $ext) = ups_berkas();
			ups_periksa($ctx, $berkas, $ext, $jenis);
			$tampil = ups_tampil($ctx);
			echo 'OK####' . $tampil[0] . '####' . ups_sidik($berkas, $jenis, $pt, $unit, $cara) . '####' . $tampil[1];
			break;

		case 'simpan':
			tur_siap();
			list($berkas, $ext) = ups_berkas();
			$sidik = checkPostGet('sidik', '');
			if (!is_string($sidik) or $sidik === '' or $sidik !== ups_sidik($berkas, $jenis, $pt, $unit, $cara)) {
				throw new TupException('File atau pilihan berbeda dengan yang di-preview. Silakan klik Preview lagi.');
			}
			# upload bersamaan diproses bergantian supaya nomor otomatis tidak kembar
			if (tup_query("select get_lock('hisys_tool_upload',30)")->fetchColumn() != 1) {
				throw new TupException('Ada upload lain yang sedang disimpan. Silakan coba lagi sebentar.');
			}
			$owlPDO->beginTransaction();
			ups_periksa($ctx, $berkas, $ext, $jenis);
			$n = ups_jumlah($ctx);
			if ($n['SALAH'] > 0) {
				throw new TupException('Masih ada ' . $n['SALAH'] . ' baris salah. Silakan klik Preview untuk melihatnya.');
			}
			if ($n['BARU'] + $n['UBAH'] == 0) {
				throw new TupException('Tidak ada perubahan yang perlu disimpan.');
			}
			tur_simpan($ctx['hasil'], $jenis, $cara, $ctx['pt'], $ctx['satu'], basename((string)$_FILES['filex']['name']));
			$owlPDO->commit();
			$teks = array();
			foreach ($ctx['hasil'] as $kode => $h) {
				if ($h['BARU'] + $h['UBAH'] > 0) {
					$teks[] = tup_h($daftar[$kode]['nama']) . ': ' . $h['BARU'] . ' baru, ' . $h['UBAH'] . ' diubah';
				}
			}
			echo 'OK####<b>Data tersimpan.</b><br>' . implode('<br>', $teks) . '<br>Rinciannya ada di tab Riwayat Upload.';
			if (isset($ctx['hasil']['PANEN']) and $ctx['hasil']['PANEN']['BARU'] + $ctx['hasil']['PANEN']['UBAH'] > 0) {
				echo '<br><br>Basis Panen masih berstatus Belum diajukan. Ajukan di menu Kebun > Setup > Basis Panen (Kg) supaya dipakai proses premi.';
			}
			break;

		default:
			throw new TupException('Perintah tidak dikenal.');
	}
} catch (Exception $e) {
	if ($owlPDO->inTransaction()) {
		$owlPDO->rollBack();
	}
	if ($e instanceof TupException) {
		exit('Warning : ' . tup_h($e->getMessage()));
	}
	error_log('tool_slave_uploadsetup: ' . $e->getMessage());
	exit('Error : Terjadi kesalahan database, tidak ada data yang disimpan. Silakan hubungi tim IT.');
}

/* =====================================================================================
 * PARAMETER
 * ===================================================================================== */
function ups_urutan()
{
	$hasil = array();
	foreach (array('AREAL', 'BJR', 'HK', 'LEMBUR', 'UMP', 'TRAKSI', 'PANEN', 'MUAT', 'TANDAN', 'ANGKUT') as $kode) {
		if (tup_tolak_jenis($kode) === '') {
			$hasil[] = $kode;
		}
	}
	return $hasil;
}

# PT dan unit dibatasi ke unit yang boleh diakses user
function ups_lingkup(&$ctx, $pt, $unit)
{
	if (!is_string($pt) or !preg_match('/^[A-Z0-9]{3}$/', $pt)) {
		throw new TupException('PT belum dipilih.');
	}
	foreach (tup_ambil("select kodeorganisasi,tipe from organisasi where induk=? and length(kodeorganisasi)=4 and kodeorganisasi in (" . getOrgDetail(2) . ") order by kodeorganisasi", array($pt)) as $r) {
		$ctx['unit'][$r['kodeorganisasi']] = $r['tipe'];
	}
	if (count($ctx['unit']) == 0) {
		throw new TupException('Anda tidak punya akses ke unit di PT ' . $pt . '.');
	}
	if (!is_string($unit) or ($unit !== '' and !isset($ctx['unit'][$unit]))) {
		throw new TupException('Unit tidak termasuk PT ' . $pt . ' atau tidak bisa anda akses.');
	}
	if ($unit !== '') {
		$ctx['unit'] = array($unit => $ctx['unit'][$unit]);
		$ctx['satu'] = $unit;
	}
	$ctx['pt'] = $pt;
}

function ups_berkas()
{
	if (!isset($_FILES['filex']) or !is_string($_FILES['filex']['tmp_name']) or $_FILES['filex']['error'] != 0 or !is_uploaded_file($_FILES['filex']['tmp_name'])) {
		throw new TupException('File belum dipilih atau gagal dikirim.');
	}
	$ext = strtolower(pathinfo($_FILES['filex']['name'], PATHINFO_EXTENSION));
	if ($ext != 'xlsx' and $ext != 'csv') {
		throw new TupException('Format file harus .xlsx atau .csv.');
	}
	if ($_FILES['filex']['size'] <= 0 or $_FILES['filex']['size'] > TUP_MAKS_FILE) {
		throw new TupException('Ukuran file maksimal 10 MB.');
	}
	return array($_FILES['filex']['tmp_name'], $ext);
}

function ups_sidik($berkas, $jenis, $pt, $unit, $cara)
{
	return sha1(sha1_file($berkas) . '|' . $jenis . '|' . $pt . '|' . $unit . '|' . $cara . '|' . session_id());
}

/* =====================================================================================
 * SUSUNAN SHEET
 * 'kunci' = [judul, lebar], 'isi' = [kolom database, judul, tipe, pilihan atau batas, lebar]
 * ===================================================================================== */
function ups_tabel($jenis)
{
	static $simpan = array();
	if (isset($simpan[$jenis])) {
		return $simpan[$jenis];
	}
	$ha = array(0, 100000);
	$penanda = array('>=' => '>=', '>' => '>', '<=' => '<=', '<' => '<');
	$status = array('TBM' => 'TBM', 'TM' => 'TM', 'TB' => 'TB', 'BBT' => 'BBT', 'BANGUNAN' => 'BANGUNAN', 'CADANGAN' => 'CADANGAN');
	switch ($jenis) {
		case 'AREAL':
			$tanah = $topo = $bibit = array();
			foreach (tup_ambil("select kode from setup_kelaslahan where aktif=1 order by kode") as $r) {
				$tanah[$r['kode']] = $r['kode'];
			}
			foreach (tup_ambil("select topografi from setup_topografi order by topografi") as $r) {
				$topo[$r['topografi']] = $r['topografi'];
			}
			foreach (tup_ambil("select jenisbibit from setup_jenisbibit order by jenisbibit") as $r) {
				$bibit[$r['jenisbibit']] = $r['jenisbibit'];
			}
			$isi = array(
				array('tahuntanam', 'Tahun Tanam', 'bulat', array(1900, 2100), 9), array('luasareaproduktif', 'Luas Produktif (Ha)', 'angka', $ha, 10),
				array('luasareanonproduktif', 'Luas Non Produktif (Ha)', 'angka', $ha, 10), array('jumlahpokok', 'Jumlah Pokok', 'bulat', array(0, 1000000), 9),
				array('statusblok', 'Status Blok', 'pilih', $status, 11), array('bulanmulaipanen', 'Bulan Mulai Panen', 'bulat', array(0, 12), 9),
				array('tahunmulaipanen', 'Tahun Mulai Panen', 'bulat', array(0, 2100), 9), array('klasifikasitanah', 'Kelas Lahan', 'pilih', $tanah, 8),
				array('topografi', 'Topografi', 'pilih', $topo, 10), array('jenisbibit', 'Jenis Bibit', 'pilih', $bibit, 14),
				array('intiplasma', 'Inti / Plasma', 'pilih', array('I' => 'Inti', 'P' => 'Plasma'), 9), array('buahkecil', 'Basis Buah', 'pilih', array('0' => 'Besar', '1' => 'Kecil', '2' => 'Tanpa basis'), 10)
			);
			foreach (array('cadangan' => 'Cadangan', 'rendahan' => 'Rendahan', 'rumah' => 'Rumah', 'jalan' => 'Jalan', 'kolam' => 'Kolam', 'umum' => 'Umum', 'arealberbatu' => 'Areal Berbatu', 'konservasi' => 'Konservasi') as $k => $n) {
				$isi[] = array($k, $n . ' (Ha)', 'angka', $ha, 10);
			}
			$t = array('kunci' => array(array('Unit', 7), array('Divisi', 9), array('Induk Blok', 12), array('Kode Blok', 13), array('Nama Blok', 10)), 'isi' => $isi, 'ket' => 'Satu baris = satu blok.', 'tambah' => 0);
			break;
		case 'BJR':
			$t = array('kunci' => array(array('Unit', 7), array('Divisi', 9), array('Induk Blok', 12), array('Kode Blok', 13), array('Tahun Tanam', 9), array('Luas Produktif (Ha)', 10), array('Jumlah Pokok', 9), array('Kelompok', 22)),
				'isi' => array(array('statusblok', 'Status Blok', 'pilih', $status, 11), array('bjr', 'BJR (Kg/Janjang)', 'angka', array(0, 100), 10), array('periode', 'Periode BJR (YYYY-MM)', 'periode', null, 12),
					array('bulanmulaipanen', 'Bulan Mulai Panen', 'bulat', array(0, 12), 9), array('tahunmulaipanen', 'Tahun Mulai Panen', 'bulat', array(0, 2100), 9)),
				'ket' => 'Blok yang tidak tampil boleh diisi di baris kosong paling bawah, cukup isi Kode Blok.', 'tambah' => 30);
			break;
		case 'TRAKSI':
			$isi = array();
			foreach (array(1 => array('penanda', 'basis', 'pengurangprestasi', 'premilebihbasis'), 2 => array('penanda2', 'basis2', 'pengurangprestasi2', 'premibasis2')) as $n => $k) {
				$isi[] = array($k[0], 'Penanda ' . $n, 'pilih', $penanda, 9);
				$isi[] = array($k[1], 'Basis ' . $n, 'angka', array(0, 100000000), 10);
				$isi[] = array($k[2], 'Pengurang Prestasi ' . $n, 'angka', array(0, 100000000), 10);
				$isi[] = array($k[3], 'Premi ' . $n . ' (Rp)', 'angka', array(0, 100000000), 11);
			}
			$isi[] = array('upahkontanan', 'Upah Kontanan (Rp)', 'angka', array(0, 100000000), 11);
			$isi[] = array('statuspremi', 'Status', 'pilih', array('1' => 'Aktif', '0' => 'Non Aktif'), 10);
			$t = array('kunci' => array(array('Unit', 7), array('Divisi', 9), array('Kode Kend.', 8), array('Jenis Kendaraan', 18), array('Kode Kegiatan', 12), array('Nama Kegiatan', 38), array('Satuan', 8), array('Jenis Hari', 9), array('Jenis Basis', 11), array('Posisi', 10)),
				'isi' => $isi, 'ket' => 'Satu baris = unit, divisi, kendaraan, kegiatan, jenis hari, jenis basis dan posisi.', 'tambah' => 50);
			break;
		case 'PANEN':
			$t = array('kunci' => array(array('Unit', 7), array('Divisi', 9), array('Induk Blok', 12), array('Tahun Tanam', 12), array('Luas TM (Ha)', 10), array('Tipe Hari', 9)),
				'isi' => array(array('basis', 'Basis (Kg/HK)', 'angka', array(0, 100000), 10), array('basisha', 'Basis (Ha/HK)', 'angka', array(0, 1000), 10), array('premilebihbasis', 'Premi Lebih Basis (Rp/Kg)', 'angka', array(0, 100000), 12),
					array('premibrondolan', 'Premi Brondolan (Rp/Kg)', 'angka', array(0, 100000), 12), array('tahun', 'Berlaku Mulai (YYYY-MM)', 'periode', null, 12)),
				'ket' => 'Basis dipasang per induk blok. Berlaku Mulai wajib diisi untuk setiap baris yang diubah.', 'tambah' => 0);
			break;
		case 'MUAT':
			$t = array('kunci' => array(array('Unit', 7), array('Divisi', 9), array('Nama Divisi', 24), array('Kode Kegiatan', 12), array('Nama Kegiatan', 30), array('Jenis Hari', 15)),
				'isi' => array(array('harga', 'Tarif Muat (Rp/Kg)', 'angka', array(0, 100000), 10), array('basismuat', 'Basis Muat (Kg/HK)', 'angka', array(0, 1000000), 10), array('tanggalberlaku', 'Berlaku Mulai (tanggal)', 'tanggal', null, 13)),
				'ket' => 'Berlaku Mulai wajib diisi untuk setiap baris yang diubah. Kolom Basis Muat belum disimpan sistem.', 'tambah' => 20);
			break;
		case 'UMP':
			$t = array('kunci' => array(array('Unit', 7), array('Nama Unit', 34), array('Tahun', 8)), 'isi' => array(array('jumlah', 'UMP (Rp per bulan)', 'angka', array(0, 100000000), 14)),
				'ket' => 'Satu baris = satu unit untuk satu tahun.', 'tambah' => 10);
			break;
		case 'ANGKUT':
			$isi = array(array('tanggalberlaku', 'Berlaku Mulai (tanggal)', 'tanggal', null, 13));
			foreach (ups_angkut_kolom() as $k => $n) {
				$isi[] = array($k, $n . ' (Rp/Kg)', 'angka', array(0, 100000), 11);
			}
			$t = array('kunci' => array(array('Unit', 7), array('Divisi', 9), array('Induk Blok', 12), array('Tahun Tanam', 14), array('Luas (Ha)', 9), array('PKS Tujuan', 10), array('Jenis Kendaraan', 10), array('No SPK', 14), array('Kode Kegiatan Angkut', 12), array('Kode Kegiatan Muat', 12)),
				'isi' => $isi, 'ket' => 'Satu baris = induk blok, PKS tujuan, jenis kendaraan, dan No SPK. Setiap upload membuat harga dengan tanggal berlaku baru, status Belum diajukan.', 'tambah' => 30);
			break;
		case 'TANDAN':
			$t = array('kunci' => array(array('Kelas Lahan', 8), array('Nama Kelas Lahan', 16), array('Tahun Tanam', 9), array('Jumlah Blok di PT Ini', 10)),
				'isi' => array(array('periode1', 'Periode Awal (YYYY-MM)', 'periode', null, 12), array('periode2', 'Periode Akhir (YYYY-MM)', 'periode', null, 12), array('nilai', 'Tandan per Pokok per Tahun', 'angka', array(0, 100), 12)),
				'ket' => 'Satu baris = kelas lahan, tahun tanam, dan rentang periode. Berlaku untuk semua PT. Untuk tahun baru isi Periode Awal, Periode Akhir, dan nilainya.', 'tambah' => 20);
			break;
	}
	return $simpan[$jenis] = $t;
}

function ups_label($f, $nilai)
{
	if ($nilai === null or $nilai === '') {
		return '';
	}
	if ($f[2] == 'pilih') {
		return isset($f[3][$nilai]) ? (string)$f[3][$nilai] : (($nilai === '0') ? '' : (string)$nilai);
	}
	return is_numeric($nilai) ? (float)$nilai : (string)$nilai;
}

# hasil: [nilai database, pesan salah]
function ups_nilai($f, $teks)
{
	switch ($f[2]) {
		case 'pilih':
			foreach ($f[3] as $kode => $nama) {
				if (strcasecmp($teks, (string)$kode) == 0 or strcasecmp($teks, (string)$nama) == 0) {
					return array((string)$kode, '');
				}
			}
			$pilihan = count($f[3]) > 12 ? 'lihat sheet Petunjuk' : implode(', ', $f[3]);
			return array(null, $f[1] . ' "' . $teks . '" tidak dikenal (pilihan: ' . $pilihan . ').');
		case 'periode':
			$v = tup_periode($teks);
			return $v === false ? array(null, $f[1] . ' "' . $teks . '" harus berbentuk YYYY-MM.') : array($v, '');
		case 'tanggal':
			$v = tup_tanggal($teks);
			return $v === false ? array(null, $f[1] . ' "' . $teks . '" harus berbentuk YYYY-MM-DD.') : array($v, '');
	}
	$v = tup_angka($teks);
	if ($v === false) {
		return array(null, $f[1] . ' "' . $teks . '" bukan angka.');
	}
	if ($f[2] == 'bulat' and $v != floor($v)) {
		return array(null, $f[1] . ' harus angka bulat.');
	}
	if ($v < $f[3][0] or $v > $f[3][1]) {
		return array(null, $f[1] . ' ' . tup_angka_teks($v) . ' di luar batas ' . $f[3][0] . ' sampai ' . $f[3][1] . '.');
	}
	return array(tup_angka_teks($v), '');
}

function ups_sama($a, $b)
{
	if (is_numeric($a) and is_numeric($b)) {
		return abs($a - $b) < 0.000001;
	}
	return (string)$a === (string)$b;
}

/* =====================================================================================
 * SETUP YANG ADA SEKARANG
 * hasil: [kunci => ['id' => isi kolom kunci, 'lama' => [kolom => nilai], 'ada' => sudah punya setup, 'tampil' => masuk template 'sekarang', 'kosong' => masuk template data awal, 'catatan']]
 * ===================================================================================== */
function ups_sekarang($ctx, $jenis)
{
	$unit = array_map('strval', array_keys($ctx['unit']));
	$tanya = tup_tanya($unit);
	$hasil = array();
	switch ($jenis) {
		case 'AREAL':
			foreach (tup_ambil("select o.kodeorganisasi,o.namaorganisasi,o.indukblok as indukorg,b.* from organisasi o left join setup_blok b on b.kodeorg=o.kodeorganisasi
				where left(o.kodeorganisasi,4) in (" . $tanya . ") and length(o.kodeorganisasi)=10 and (o.tipe='BLOK' or b.kodeorg is not null) order by o.kodeorganisasi", $unit) as $r) {
				$k = $r['kodeorganisasi'];
				$ada = $r['kodeorg'] !== null;
				$hasil[$k] = array('id' => array(substr($k, 0, 4), substr($k, 0, 6), $ada ? $r['indukblok'] : $r['indukorg'], $k, $r['namaorganisasi']), 'lama' => $ada ? $r : array(), 'ada' => $ada, 'tampil' => $ada, 'kosong' => !$ada, 'catatan' => $ada ? '' : 'Belum punya setup');
			}
			break;

		case 'BJR':
			$bjr = array();
			foreach (tup_ambil("select kodeorg,periode,bjr,kelaspohon from kebun_5bjr where left(kodeorg,4) in (" . $tanya . ") order by periode", $unit) as $r) {
				$bjr[$r['kodeorg']][$r['periode']] = $r;
			}
			foreach (tup_ambil("select * from setup_blok where left(kodeorg,4) in (" . $tanya . ") order by kodeorg", $unit) as $r) {
				$k = $r['kodeorg'];
				$akhir = isset($bjr[$k]) ? end($bjr[$k]) : null;
				$barutm = ($r['statusblok'] == 'TM' and $r['tahunmulaipanen'] >= date('Y'));
				$hasil[$k] = array('id' => array(substr($k, 0, 4), substr($k, 0, 6), $r['indukblok'], $k, (float)$r['tahuntanam'], (float)$r['luasareaproduktif'], (float)$r['jumlahpokok'], $r['statusblok'] == 'TBM' ? 'Masih TBM' : ($barutm ? 'TM tahun ini' : '')),
					'lama' => array('statusblok' => $r['statusblok'], 'bulanmulaipanen' => $r['bulanmulaipanen'], 'tahunmulaipanen' => $r['tahunmulaipanen'], 'bjr' => $akhir ? $akhir['bjr'] : null, 'periode' => $akhir ? $akhir['periode'] : null),
					'bjr' => isset($bjr[$k]) ? $bjr[$k] : array(), 'ada' => true, 'tampil' => ($r['luasareaproduktif'] > 0 and ($r['statusblok'] == 'TBM' or $barutm)), 'kosong' => ($akhir === null and $r['luasareaproduktif'] > 0), 'catatan' => $akhir === null ? 'Belum punya BJR' : '');
			}
			break;

		case 'TRAKSI':
			$posisi = ups_posisi();
			foreach (tup_ambil("select p.*,coalesce(k.namakegiatan,(select max(g.namakegiatan) from setup_kegiatan g where g.kodekegiatan=p.kodekegiatan),'(tidak ada di master kegiatan)') as namakegiatan,coalesce(k.satuan,(select max(g.satuan) from setup_kegiatan g where g.kodekegiatan=p.kodekegiatan)) as satuan,j.namajenisvhc from vhc_5premikegiatan p left join vhc_kegiatan k on k.kodekegiatan=p.kodekegiatan left join vhc_5jenisvhc j on j.jenisvhc=p.vhc
				where p.kodept=? and p.unit in (" . $tanya . ") order by p.unit,p.divisi,p.vhc,p.kodekegiatan,p.jenishari,p.posisi", array_merge(array($ctx['pt']), $unit)) as $r) {
				$k = implode('|', array($r['unit'], $r['divisi'], $r['vhc'], $r['kodekegiatan'], strtoupper($r['jenishari']), $r['jenisbasis'], $r['posisi']));
				$hasil[$k] = array('id' => array($r['unit'], $r['divisi'] == '' ? 'UMUM' : $r['divisi'], $r['vhc'], $r['namajenisvhc'], $r['kodekegiatan'], $r['namakegiatan'], $r['satuan'], strtoupper($r['jenishari']), $r['jenisbasis'], isset($posisi[$r['posisi']]) ? $posisi[$r['posisi']] : $r['posisi']),
					'lama' => $r, 'ada' => true, 'tampil' => true, 'kosong' => false, 'catatan' => '');
			}
			break;

		case 'PANEN':
			$blok = array();
			foreach (tup_ambil("select o.indukblok,b.tahuntanam,b.statusblok,b.luasareaproduktif,b.buahkecil from organisasi o left join setup_blok b on b.kodeorg=o.kodeorganisasi
				where o.tipe='BLOK' and left(o.kodeorganisasi,4) in (" . $tanya . ") and length(o.indukblok)=9 order by o.indukblok,b.tahuntanam", $unit) as $r) {
				$i = $r['indukblok'];
				if (!isset($blok[$i])) {
					$blok[$i] = array('tt' => array(), 'ha' => 0, 'kecil' => true);
				}
				if ($r['buahkecil'] !== '1') {
					$blok[$i]['kecil'] = false;
				}
				if ($r['statusblok'] == 'TM') {
					$blok[$i]['tt'][(int)$r['tahuntanam']] = (int)$r['tahuntanam'];
					$blok[$i]['ha'] += $r['luasareaproduktif'];
				}
			}
			# urutan sama dengan proses premi pemanen: di periode yang sama, baris yang terbaca terakhir yang dipakai
			$ada = array();
			foreach (tup_ambil("select * from kebun_5basispanen2 where 1=1 order by tahun asc") as $r) {
				if (in_array(substr($r['kodeorg'], 0, 4), $unit, true)) {
					$ada[$r['kodeorg']][$r['tipehari']][$r['tipebuah']][] = $r;
					if (!isset($blok[$r['kodeorg']])) {
						$blok[$r['kodeorg']] = array('tt' => array(), 'ha' => 0, 'kecil' => false);
					}
				}
			}
			ksort($blok);
			foreach ($blok as $i => $b) {
				$buah = $b['kecil'] ? 'KECIL' : 'BESAR';
				foreach (array('KERJA', 'LIBUR') as $hari) {
					$baris = isset($ada[$i][$hari][$buah]) ? $ada[$i][$hari][$buah] : array();
					$pakai = ups_basis_berlaku($baris, date('Y-m'));
					$hasil[$i . '|' . $hari] = array('id' => array(substr($i, 0, 4), substr($i, 0, 6), $i, implode(', ', $b['tt']), round($b['ha'], 2), $hari), 'lama' => $pakai === null ? array() : $pakai, 'ada' => $pakai !== null, 'tampil' => $pakai !== null, 'kosong' => ($pakai === null and $b['ha'] > 0),
						'catatan' => ($b['kecil'] ? 'Basis KECIL. ' : '') . ($pakai === null ? 'Belum punya basis yang disetujui' : ''), 'baris' => $baris, 'buah' => $buah);
				}
			}
			break;

		case 'MUAT':
			$keg = ups_kegiatan_muat();
			$div = array();
			foreach (tup_ambil("select kodeorganisasi,namaorganisasi from organisasi where tipe='AFDELING' and left(kodeorganisasi,4) in (" . $tanya . ") order by kodeorganisasi", $unit) as $r) {
				$div[$r['kodeorganisasi']] = $r['namaorganisasi'];
			}
			$punya = array();
			foreach (tup_ambil("select a.*,(select max(k.namakegiatan) from setup_kegiatan k where k.kodekegiatan=a.kegiatan) as namakegiatan from kebun_5premibmtbs a where a.kodeorg in (" . $tanya . ") order by a.divisi,a.kegiatan,a.jenispremi,a.tanggalberlaku", $unit) as $r) {
				$k = $r['divisi'] . '|' . $r['kegiatan'] . '|' . $r['jenispremi'];
				$punya[$r['divisi']] = true;
				$baris = isset($hasil[$k]) ? $hasil[$k]['baris'] : array();
				$baris[$r['tanggalberlaku']] = $r;
				$hasil[$k] = array('id' => array($r['kodeorg'], $r['divisi'], isset($div[$r['divisi']]) ? $div[$r['divisi']] : '', $r['kegiatan'], $r['namakegiatan'] == '' ? '(tidak ada di master kegiatan)' : $r['namakegiatan'], $r['jenispremi']), 'lama' => $r, 'ada' => true, 'tampil' => true, 'kosong' => false, 'catatan' => isset($keg[$r['kegiatan']]) ? '' : 'Kegiatan ini tidak ada di pilihan muat SPB (parameter BMTBS)', 'baris' => $baris);
			}
			foreach ($div as $d => $nama) {
				if (isset($punya[$d])) {
					continue;
				}
				foreach ($keg as $g => $namakeg) {
					foreach (array('KERJA', 'LIBUR') as $hari) {
						$hasil[$d . '|' . $g . '|' . $hari] = array('id' => array(substr($d, 0, 4), $d, $nama, (string)$g, $namakeg, $hari), 'lama' => array(), 'ada' => false, 'tampil' => false, 'kosong' => true, 'catatan' => 'Belum punya tarif', 'baris' => array());
					}
				}
			}
			break;

		case 'UMP':
			$nama = array();
			foreach (tup_ambil("select kodeorganisasi,namaorganisasi from organisasi where kodeorganisasi in (" . $tanya . ")", $unit) as $r) {
				$nama[$r['kodeorganisasi']] = $r['namaorganisasi'];
			}
			foreach (tup_ambil("select kodeorg,tahun,jumlah from sdm_5gajipokok where idkomponen=87 and karyawanid=0 and kodeorg in (" . $tanya . ") order by kodeorg,tahun", $unit) as $r) {
				$k = $r['kodeorg'] . '|' . trim($r['tahun']);
				$hasil[$k] = array('id' => array($r['kodeorg'], isset($nama[$r['kodeorg']]) ? $nama[$r['kodeorg']] : '', trim($r['tahun'])), 'lama' => array('jumlah' => $r['jumlah']), 'ada' => true, 'tampil' => true, 'kosong' => false, 'catatan' => '');
			}
			foreach ($unit as $u) {
				foreach (array(date('Y'), date('Y') + 1) as $th) {
					if (!isset($hasil[$u . '|' . $th])) {
						$hasil[$u . '|' . $th] = array('id' => array($u, isset($nama[$u]) ? $nama[$u] : '', (string)$th), 'lama' => array(), 'ada' => false, 'tampil' => false, 'kosong' => true, 'catatan' => 'Belum ada UMP tahun ' . $th);
					}
				}
			}
			break;

		case 'ANGKUT':
			$blok = array();
			foreach (tup_ambil("select indukblok,tahuntanam,luasareaproduktif from setup_blok where left(kodeorg,4) in (" . $tanya . ") and tahuntanam<>'0' and length(indukblok)=9 order by indukblok,tahuntanam", $unit) as $r) {
				$i = $r['indukblok'];
				if (!isset($blok[$i])) {
					$blok[$i] = array('tt' => array(), 'ha' => 0);
				}
				$blok[$i]['tt'][(int)$r['tahuntanam']] = (int)$r['tahuntanam'];
				$blok[$i]['ha'] += $r['luasareaproduktif'];
			}
			$set = array();
			foreach (tup_ambil("select * from kebun_5hargaangkut where left(blok,4) in (" . $tanya . ") order by blok,pkstujuan,jenisvhc,nospk,tanggalberlaku", $unit) as $r) {
				$set[$r['blok'] . '|' . $r['pkstujuan'] . '|' . $r['jenisvhc'] . '|' . $r['nospk']][$r['tanggalberlaku']][$r['jenis'] . '_' . $r['tujuan']] = $r;
			}
			$punya = array();
			foreach ($set as $k => $tgl) {
				list($i, $pks, $vhc, $spk) = explode('|', $k);
				$punya[$i] = true;
				$akhir = end($tgl);
				$tglakhir = key($tgl);
				$lama = array('tanggalberlaku' => $tglakhir);
				$keg = array();
				$posting = '1';
				foreach (ups_angkut_kolom() as $kol => $n) {
					$lama[$kol] = isset($akhir[$kol]) ? (float)$akhir[$kol]['harga'] : 0;
					if (isset($akhir[$kol])) {
						$keg[$kol] = $akhir[$kol]['kodekeg'];
						if ($akhir[$kol]['posting'] != '1') {
							$posting = $akhir[$kol]['posting'];
						}
					}
				}
				$b = isset($blok[$i]) ? $blok[$i] : array('tt' => array(), 'ha' => 0);
				$hasil[$k] = array('id' => array(substr($i, 0, 4), substr($i, 0, 6), $i, implode(', ', $b['tt']), round($b['ha'], 2), $pks, $vhc, $spk, ups_angkut_keg($keg, 'angkut'), ups_angkut_keg($keg, 'muat')), 'lama' => $lama, 'keg' => $keg, 'tanggal' => $tgl, 'ada' => true, 'tampil' => true, 'kosong' => false,
					'catatan' => $posting == '1' ? '' : 'Harga tanggal ' . $tglakhir . ($posting == '9' ? ' sedang diajukan' : ' belum diajukan'));
			}
			foreach ($blok as $i => $b) {
				if (!isset($punya[$i]) and $b['ha'] > 0) {
					$hasil[$i . '|*'] = array('id' => array(substr($i, 0, 4), substr($i, 0, 6), $i, implode(', ', $b['tt']), round($b['ha'], 2), '', 'GLOBAL', '', '', ''), 'lama' => array(), 'ada' => false, 'tampil' => false, 'kosong' => true, 'catatan' => 'Belum punya harga angkut');
				}
			}
			break;

		case 'TANDAN':
			$nama = $blok = array();
			foreach (tup_ambil("select kode,nama from setup_kelaslahan order by kode") as $r) {
				$nama[$r['kode']] = $r['nama'];
			}
			foreach (tup_ambil("select klasifikasitanah,tahuntanam,count(*) as jumlah from setup_blok where left(kodeorg,4) in (" . $tanya . ") and klasifikasitanah<>'' and tahuntanam>0 group by klasifikasitanah,tahuntanam", $unit) as $r) {
				$blok[strtoupper($r['klasifikasitanah']) . '|' . (int)$r['tahuntanam']] = (int)$r['jumlah'];
			}
			$kini = date('Y-m');
			foreach (tup_ambil("select * from kebun_5tandanhathn order by kodelahan,tahuntanam,periode1") as $r) {
				$k = strtoupper(trim($r['kodelahan'])) . '|' . (int)$r['tahuntanam'];
				if (!isset($hasil[$k])) {
					$hasil[$k] = array('baris' => array(), 'pakai' => false);
				}
				$hasil[$k]['baris'][$r['periode1'] . '|' . $r['periode2']] = $r;
				$hasil[$k]['lama'] = $r; # rentang paling akhir
				if ($r['periode1'] <= $kini and $r['periode2'] >= $kini) {
					$hasil[$k]['pakai'] = true;
				}
			}
			foreach ($blok as $k => $n) {
				if (!isset($hasil[$k])) {
					$hasil[$k] = array('baris' => array(), 'pakai' => false, 'lama' => array());
				}
			}
			ksort($hasil);
			foreach ($hasil as $k => $d) {
				list($kelas, $tt) = explode('|', $k);
				$n = isset($blok[$k]) ? $blok[$k] : 0;
				$hasil[$k] = array('id' => array($kelas, isset($nama[$kelas]) ? $nama[$kelas] : '(tidak ada di master kelas lahan)', (float)$tt, $n), 'lama' => $d['lama'], 'baris' => $d['baris'], 'ada' => count($d['baris']) > 0,
					'tampil' => count($d['baris']) > 0, 'kosong' => (!$d['pakai'] and $n > 0), 'catatan' => $d['pakai'] ? '' : 'Belum ada nilai untuk periode ' . $kini);
			}
			break;
	}
	return $hasil;
}

# baris basis panen yang berlaku di satu periode: disetujui, periode terbaru
function ups_basis_berlaku($baris, $periode)
{
	$pakai = null;
	foreach ($baris as $r) {
		if ($r['posting'] == '1' and $r['tahun'] <= $periode) {
			$pakai = $r;
		}
	}
	return $pakai;
}

function ups_posisi()
{
	return array('0' => 'Operator', '1' => 'Helper', '2' => 'Driver');
}

function ups_kegiatan_muat()
{
	$kode = array();
	foreach (tup_ambil("select nilai from setup_parameterappl where kodeaplikasi='BM' and kodeparameter='BMTBS'") as $r) {
		foreach (explode(',', $r['nilai']) as $k) {
			if (trim($k) !== '') {
				$kode[] = trim($k, " '");
			}
		}
	}
	$hasil = array();
	foreach (tup_ambil("select kodekegiatan,namakegiatan from setup_kegiatan where status='1' and kodekegiatan in (" . tup_tanya($kode) . ") order by kodekegiatan", $kode) as $r) {
		$hasil[$r['kodekegiatan']] = $r['namakegiatan'];
	}
	return $hasil;
}

# kolom harga Harga Loading dan Angkut TBS: jenis_tujuan => judul
function ups_angkut_kolom()
{
	$hasil = array();
	foreach (array('angkut' => 'Angkut', 'muat' => 'Muat') as $j => $nj) {
		for ($i = 1; $i <= 7; $i++) {
			$hasil[$j . '_tphpks' . $i] = $nj . ' TPH-PKS ' . $i;
		}
	}
	return $hasil;
}

# kegiatan yang tampil di template: yang terbanyak dipakai di satu jenis
function ups_angkut_keg($keg, $jenis)
{
	$n = array();
	foreach ($keg as $k => $v) {
		if (strpos($k, $jenis . '_') === 0) {
			$n[$v] = isset($n[$v]) ? $n[$v] + 1 : 1;
		}
	}
	arsort($n);
	return count($n) > 0 ? (string)key($n) : '';
}

/* =====================================================================================
 * PERIKSA FILE SETUP
 * Setiap baris: [baris Excel, kunci, aksi BARU/UBAH/SAMA/SALAH, perubahan [[nama, lama, baru]], salah [], perhatian [], tulis [[perintah, tabel, kolom, syarat]]]
 * ===================================================================================== */
function ups_periksa(&$ctx, $berkas, $ext, $jenis)
{
	$daftar = tup_jenis();
	if ($jenis == 'SEMUA' or isset($daftar[$jenis]['sheet'])) {
		ups_olah($ctx, $berkas, $ext, $jenis);
	} else {
		ups_olah_data($ctx, $berkas, $ext, $jenis);
	}
}

function ups_olah(&$ctx, $berkas, $ext, $jenis)
{
	if ($ext != 'xlsx') {
		throw new TupException('Upload setup memakai file .xlsx dari template.');
	}
	$sheet = tup_baca_xlsx($berkas);
	$daftar = tup_jenis();
	$kerja = array();
	foreach (tup_batas_jenis() as $kode => $x) {
		if (tup_tolak_jenis($kode) !== '' and (isset($sheet[$daftar[$kode]['sheet']]) or isset($sheet[ups_sheet_baru($kode)]))) {
			throw new TupException('File berisi sheet ' . $daftar[$kode]['sheet'] . '. ' . $x[1] . ' Hapus sheet itu dari file.');
		}
	}
	foreach ($jenis == 'SEMUA' ? ups_urutan() : array($jenis) as $kode) {
		if (isset($sheet[$daftar[$kode]['sheet']]) or isset($sheet[ups_sheet_baru($kode)])) {
			$kerja[] = $kode;
		} else if ($jenis != 'SEMUA') {
			throw new TupException('Sheet "' . $daftar[$kode]['sheet'] . '" tidak ada di file. Sheet yang ada: ' . implode(', ', array_keys($sheet)) . '.');
		}
	}
	if (count($kerja) == 0) {
		throw new TupException('Tidak ada sheet setup yang dikenali di file. Pakai template dari menu ini.');
	}
	foreach ($kerja as $kode) {
		$ctx['hasil'][$kode] = array('BARU' => 0, 'UBAH' => 0, 'SAMA' => 0, 'SALAH' => 0, 'LEWAT' => 0, 'baris' => array());
		$isi = isset($sheet[$daftar[$kode]['sheet']]) ? $sheet[$daftar[$kode]['sheet']] : null;
		if ($kode == 'HK') {
			ups_olah_hk($ctx, $isi);
		} else if ($kode == 'LEMBUR') {
			ups_olah_lembur($ctx, $isi);
		} else {
			if ($isi !== null) {
				ups_olah_tabel($ctx, $kode, $isi, false);
			}
			if (isset($sheet[ups_sheet_baru($kode)])) {
				ups_olah_tabel($ctx, $kode, $sheet[ups_sheet_baru($kode)], true);
			}
		}
	}
}

function ups_catat(&$ctx, $kode, $b)
{
	$b += array('ubah' => array(), 'salah' => array(), 'perhatian' => array(), 'tulis' => array());
	if (count($b['salah']) > 0) {
		$b['aksi'] = 'SALAH';
		$b['tulis'] = array();
	} else if (count($b['tulis']) == 0) {
		$b['aksi'] = count($b['perhatian']) > 0 ? 'LEWAT' : 'SAMA';
	} else if ($b['aksi'] == 'UBAH' and $ctx['cara'] != 'ubah') {
		$b['aksi'] = 'LEWAT';
		$b['tulis'] = array();
		$b['perhatian'] = array('Sudah ada, dilewati. Pilih "Tambah dan ubah yang sudah ada" bila memang ingin diubah.');
	}
	$ctx['hasil'][$kode][$b['aksi']]++;
	if ($b['aksi'] != 'SAMA') {
		$ctx['hasil'][$kode]['baris'][] = $b;
	}
}

# periode yang sudah tutup buku atau payroll-nya sudah diproses ditolak; dicek lagi saat upload dibatalkan
function ups_cek_periode($ctx, &$b, $kunci)
{
	if ($b['aksi'] == 'UBAH' and $ctx['cara'] != 'ubah') {
		return; # baris ini dilewati
	}
	$b['kunciperiode'] = isset($b['kunciperiode']) ? array_merge($b['kunciperiode'], $kunci) : $kunci;
	$x = tur_cek_kunci($kunci);
	if ($x !== '') {
		$b['salah'][] = $x;
	}
}

function ups_rapi($teks)
{
	return strtolower(preg_replace('/\s+/', ' ', trim($teks)));
}

# nama sheet Tambah Baru untuk satu setup
function ups_sheet_baru($kode)
{
	$daftar = tup_jenis();
	return $daftar[$kode]['sheet'] . ' (Baru)';
}

# kunci yang sudah punya setup: di sheet Ubah Data wajib sudah ada, di sheet Tambah Baru wajib belum ada
function ups_sudah_ada($kode, $d)
{
	if ($d === null) {
		return false;
	}
	return $kode == 'BJR' ? count($d['bjr']) > 0 : !empty($d['ada']);
}

function ups_olah_tabel(&$ctx, $kode, $isi, $lembarbaru)
{
	$t = ups_tabel($kode);
	$nk = count($t['kunci']);
	$ni = count($t['isi']);
	$mulai = $lembarbaru ? $nk : $nk + $ni; # kolom pertama yang diisi
	$nama_sheet = $lembarbaru ? ups_sheet_baru($kode) : tup_jenis()[$kode]['sheet'];
	$judul = isset($isi[6]) ? $isi[6] : array();
	$harap = array();
	foreach ($t['kunci'] as $i => $k) {
		$harap[$i] = $k[0];
	}
	foreach ($t['isi'] as $i => $f) {
		if (!$lembarbaru) {
			$harap[$nk + $i] = $f[1];
		}
		$harap[$mulai + $i] = $f[1];
	}
	foreach ($harap as $i => $nama) {
		if (!isset($judul[$i]) or ups_rapi($judul[$i]) != ups_rapi($nama)) {
			throw new TupException('Sheet ' . $nama_sheet . ': judul kolom ' . tup_huruf_kolom($i) . ' baris 6 seharusnya "' . $nama . '"' . (isset($judul[$i]) ? ', di file "' . $judul[$i] . '"' : ', di file kosong') . '. Jangan mengubah susunan kolom template.');
		}
	}
	$data = ups_sekarang($ctx, $kode);
	$master = in_array($kode, array('TRAKSI', 'MUAT', 'TANDAN', 'ANGKUT'), true) ? ups_master($ctx, $kode, $data) : array();
	$dipakai = array();
	foreach ($isi as $no => $sel) {
		if ($no < 7) {
			continue;
		}
		$id = $baru = $salah = array();
		for ($i = 0; $i < $nk; $i++) {
			$id[$i] = isset($sel[$i]) ? $sel[$i] : '';
		}
		if ($lembarbaru and isset($sel[$mulai + $ni + 1]) and strpos($sel[$mulai + $ni + 1], 'CONTOH') === 0) {
			continue; # baris contoh di template
		}
		$adaisi = false;
		foreach ($t['isi'] as $i => $f) {
			$teks = isset($sel[$mulai + $i]) ? $sel[$mulai + $i] : '';
			if ($teks === '') {
				continue;
			}
			$adaisi = true;
			list($v, $pesan) = ups_nilai($f, $teks);
			if ($pesan != '') {
				$salah[] = 'Kolom ' . tup_huruf_kolom($mulai + $i) . ': ' . $pesan;
			} else {
				$baru[$f[0]] = $v;
			}
		}
		if (!$adaisi) {
			continue;
		}
		list($kunci, $sebut, $pesan) = ups_kunci($ctx, $kode, $id, $data, $master);
		if ($pesan != '') {
			$salah[] = $pesan;
		}
		$b = array('no' => $no, 'kunci' => $sebut, 'aksi' => '', 'salah' => $salah, 'sheet' => $nama_sheet);
		if ($lembarbaru) {
			$b['lembar'] = 'Baru';
		}
		if (count($salah) == 0) {
			$ada = ups_sudah_ada($kode, isset($data[$kunci]) ? $data[$kunci] : null);
			if ($lembarbaru and $ada) {
				$b['salah'][] = 'Sudah ada di sistem. Ubah lewat sheet ' . tup_jenis()[$kode]['sheet'] . '.';
			} else if (!$lembarbaru and !$ada and $kode != 'BJR') {
				$b['salah'][] = 'Belum ada di sistem. Tambahkan lewat sheet ' . ups_sheet_baru($kode) . '.';
			}
		}
		if (count($b['salah']) == 0) {
			# periode/tanggal berlaku ikut menentukan baris yang sama
			$ulang = $kunci;
			foreach (array('periode', 'tahun', 'tanggalberlaku', 'periode1', 'periode2') as $k) {
				$ulang .= '|' . (isset($baru[$k]) ? $baru[$k] : '');
			}
			if (isset($dipakai[$ulang])) {
				$b['salah'][] = 'Sama dengan baris ' . $dipakai[$ulang] . '. Sisakan satu.';
			} else {
				$dipakai[$ulang] = $no;
				$d = isset($data[$kunci]) ? $data[$kunci] : null;
				$olah = 'ups_banding_' . strtolower($kode);
				if ($kode == 'ANGKUT') {
					ups_banding_angkut($ctx, $t, $b, $kunci, $d, $baru, $id);
				} else {
					$olah($ctx, $t, $b, $kunci, $d, $baru);
				}
			}
		}
		ups_catat($ctx, $kode, $b);
	}
}

# master untuk kunci baru
function ups_master($ctx, $kode, $data)
{
	$m = array();
	if ($kode == 'MUAT') {
		$m['kegiatan'] = ups_kegiatan_muat();
	} else if ($kode == 'TANDAN') {
		foreach (tup_ambil("select kode from setup_kelaslahan") as $r) {
			$m['kelas'][strtoupper($r['kode'])] = true;
		}
	} else if ($kode == 'ANGKUT') { # pilihan sama dengan menu Harga Loading dan Angkut TBS
		foreach (tup_ambil("select kodeorganisasi as kode from organisasi where tipe='PABRIK' and namaorganisasi not like '%BULKING%' union select distinct b.kodecustomer from pmn_4komoditi a join pmn_4customer b on a.kodecustomer=b.kodecustomer where a.kodebarang='40000003'") as $r) {
			$m['pks'][strtoupper($r['kode'])] = true;
		}
		$m['vhc']['GLOBAL'] = true;
		foreach (tup_ambil("select jenisvhc from vhc_5jenisvhc") as $r) {
			$m['vhc'][strtoupper($r['jenisvhc'])] = true;
		}
		foreach (tup_ambil("select kodekegiatan from setup_kegiatan where noakun like '611%'") as $r) {
			$m['kegiatan'][(string)$r['kodekegiatan']] = true;
		}
	} else {
		$unit = array_map('strval', array_keys($ctx['unit']));
		foreach (tup_ambil("select kodeorganisasi from organisasi where tipe in ('AFDELING','BIBITAN') and induk in (" . tup_tanya($unit) . ")", $unit) as $r) {
			$m['divisi'][$r['kodeorganisasi']] = true;
		}
		foreach (tup_ambil("select kodekegiatan from vhc_kegiatan where tipe='traksi'") as $r) {
			$m['kegiatan'][$r['kodekegiatan']] = true;
		}
		foreach (tup_ambil("select jenisvhc from vhc_5jenisvhc where kelompokvhc in ('KD','AB')") as $r) {
			$m['vhc'][$r['jenisvhc']] = true;
		}
		# satu kombinasi hanya boleh punya satu jenis basis, sama dengan menu Premi Kegiatan
		foreach ($data as $k => $d) {
			$p = explode('|', $k);
			$m['basis'][implode('|', array($p[0], $p[1], $p[2], $p[3], $p[4], $p[6]))] = $p[5];
		}
	}
	return $m;
}

# hasil: [kunci, sebutan untuk user, pesan salah]
function ups_kunci($ctx, $kode, $id, $data, $m)
{
	$id = array_map('trim', $id);
	$unit = strtoupper($id[0]);
	switch ($kode) {
		case 'AREAL':
		case 'BJR':
			$k = strtoupper($id[3]);
			if ($k === '') {
				return array('', '(tanpa kode)', 'Kode Blok kosong.');
			}
			if (!isset($ctx['unit'][substr($k, 0, 4)])) {
				return array($k, $k, 'Blok bukan milik ' . ups_sebut_lingkup($ctx) . '.');
			}
			if (!isset($data[$k]) and !($kode == 'BJR' and isset($ctx['blokbaru'][$k]))) {
				return array($k, $k, $kode == 'BJR' ? 'Blok belum punya Setup Blok.' : 'Blok belum ada di Struktur Organisasi.');
			}
			return array($k, $k, '');

		case 'PANEN':
			$k = strtoupper($id[2]) . '|' . strtoupper($id[5]);
			$s = strtoupper($id[2]) . ' ' . strtoupper($id[5]);
			if (!isset($ctx['unit'][substr($k, 0, 4)])) {
				return array($k, $s, 'Induk blok bukan milik ' . ups_sebut_lingkup($ctx) . '.');
			}
			return array($k, $s, isset($data[$k]) ? '' : 'Induk Blok tidak ada di Struktur Organisasi, atau Tipe Hari bukan KERJA/LIBUR.');

		case 'MUAT':
			$divisi = strtoupper($id[1]);
			$hari = strtoupper($id[5]);
			$k = $divisi . '|' . $id[3] . '|' . $hari;
			$s = $divisi . ' ' . $id[3] . ' ' . $hari;
			if (isset($data[$k])) {
				return array($k, $s, '');
			}
			if (!isset($ctx['unit'][substr($divisi, 0, 4)])) {
				return array($k, $s, 'Divisi bukan milik ' . ups_sebut_lingkup($ctx) . '.');
			}
			if (count(tup_ambil("select 1 from organisasi where kodeorganisasi=? and tipe='AFDELING'", array($divisi))) == 0) {
				return array($k, $s, 'Divisi ' . $divisi . ' tidak ada.');
			}
			if (!isset($m['kegiatan'][$id[3]])) {
				return array($k, $s, 'Kode Kegiatan ' . $id[3] . ' bukan kegiatan muat TBS.');
			}
			return array($k, $s, in_array($hari, array('KERJA', 'LIBUR', 'LIBUR NASIONAL'), true) ? '' : 'Jenis Hari harus KERJA, LIBUR, atau LIBUR NASIONAL.');

		case 'UMP':
			$k = $unit . '|' . $id[2];
			$s = $unit . ' tahun ' . $id[2];
			if (!isset($ctx['unit'][$unit])) {
				return array($k, $s, 'Unit bukan milik ' . ups_sebut_lingkup($ctx) . '.');
			}
			return array($k, $s, preg_match('/^20[0-9]{2}$/', $id[2]) ? '' : 'Tahun harus 4 angka.');

		case 'ANGKUT':
			$blok = strtoupper($id[2]);
			$vhc = $id[6] === '' ? 'GLOBAL' : strtoupper($id[6]);
			$k = $blok . '|' . strtoupper($id[5]) . '|' . $vhc . '|' . $id[7];
			$s = $blok . ' ' . strtoupper($id[5]) . ' ' . $vhc . ($id[7] === '' ? '' : ' SPK ' . $id[7]);
			if (isset($data[$k])) {
				return array($k, $s, '');
			}
			$p = array();
			if (!isset($ctx['unit'][substr($blok, 0, 4)])) {
				$p[] = 'Induk Blok bukan milik ' . ups_sebut_lingkup($ctx) . '.';
			} else if (count(tup_ambil("select 1 from setup_blok where indukblok=? limit 1", array($blok))) == 0) {
				$p[] = 'Induk Blok ' . $blok . ' tidak ada di Setup Blok.';
			}
			if (!isset($m['pks'][strtoupper($id[5])])) {
				$p[] = $id[5] === '' ? 'PKS Tujuan kosong.' : 'PKS Tujuan "' . $id[5] . '" tidak dikenal.';
			}
			if (!isset($m['vhc'][$vhc])) {
				$p[] = 'Jenis Kendaraan "' . $id[6] . '" tidak dikenal.';
			}
			return array($k, $s, implode(' ', $p));

		case 'TANDAN':
			$kelas = strtoupper($id[0]);
			$tt = $id[2];
			$k = $kelas . '|' . (is_numeric($tt) ? (int)$tt : $tt);
			$s = $kelas . ' tahun tanam ' . $tt;
			if (isset($data[$k])) {
				return array($k, $s, '');
			}
			if (!isset($m['kelas'][$kelas])) {
				return array($k, $s, 'Kelas Lahan "' . $id[0] . '" tidak ada di master kelas lahan.');
			}
			if (!preg_match('/^(19|20)[0-9]{2}$/', $tt)) {
				return array($k, $s, 'Tahun Tanam harus 4 angka.');
			}
			return array($k, $s, '');

		case 'TRAKSI':
			$divisi = (strtoupper($id[1]) == 'UMUM' or $id[1] === '') ? '' : strtoupper($id[1]);
			$posisi = array_search(strtolower($id[9]), array_map('strtolower', ups_posisi()));
			$k = implode('|', array($unit, $divisi, strtoupper($id[2]), $id[4], strtoupper($id[7]), strtoupper($id[8]), (string)$posisi));
			$s = $unit . ' ' . ($divisi == '' ? 'UMUM' : $divisi) . ' ' . strtoupper($id[2]) . ' ' . $id[4] . ' ' . strtoupper($id[7]) . ' ' . strtoupper($id[8]) . ' ' . $id[9];
			if (isset($data[$k])) {
				return array($k, $s, '');
			}
			$p = array();
			if (!isset($ctx['unit'][$unit])) {
				$p[] = 'Unit bukan milik ' . ups_sebut_lingkup($ctx) . '.';
			} else if ($divisi != '' and (!isset($m['divisi'][$divisi]) or substr($divisi, 0, 4) != $unit)) {
				$p[] = 'Divisi ' . $divisi . ' tidak ada di unit ' . $unit . '.';
			}
			if (!isset($m['vhc'][strtoupper($id[2])])) {
				$p[] = 'Kode Kend. "' . $id[2] . '" tidak dikenal.';
			}
			if (!isset($m['kegiatan'][$id[4]])) {
				$p[] = 'Kode Kegiatan "' . $id[4] . '" bukan kegiatan traksi.';
			}
			if (!in_array(strtoupper($id[7]), array('KERJA', 'LIBUR'), true)) {
				$p[] = 'Jenis Hari harus KERJA atau LIBUR.';
			}
			if (!in_array(strtoupper($id[8]), array('PRESTASI', 'RIT', 'KMHM', 'KMHM/RIT', 'TETAP'), true)) {
				$p[] = 'Jenis Basis harus PRESTASI, RIT, KMHM, KMHM/RIT, atau TETAP.';
			}
			if ($posisi === false) {
				$p[] = 'Posisi harus Operator, Helper, atau Driver.';
			}
			$lain = implode('|', array($unit, $divisi, strtoupper($id[2]), $id[4], strtoupper($id[7]), (string)$posisi));
			if (count($p) == 0 and isset($m['basis'][$lain])) {
				$p[] = 'Kombinasi ini sudah ada dengan Jenis Basis ' . $m['basis'][$lain] . '. Ganti jenis basis lewat menu Premi Kegiatan.';
			}
			return array($k, $s, implode(' ', $p));
	}
}

function ups_sebut_lingkup($ctx)
{
	return $ctx['satu'] != '' ? 'unit ' . $ctx['satu'] : 'PT ' . $ctx['pt'] . ' yang bisa anda akses';
}

# isi $b['ubah'] dengan kolom yang benar-benar berbeda, hasilnya kolom => nilai baru
function ups_beda($t, &$b, $lama, $baru, $lewati = array())
{
	$beda = array();
	foreach ($t['isi'] as $f) {
		$k = $f[0];
		if (!isset($baru[$k]) or in_array($k, $lewati, true)) {
			continue;
		}
		$l = isset($lama[$k]) ? $lama[$k] : null;
		if ($l === null or !ups_sama($l, $baru[$k])) {
			$beda[$k] = $baru[$k];
			$tahun = strpos($k, 'tahun') === 0; # tahun tampil tanpa pemisah ribuan
			$b['ubah'][] = array($f[1], $tahun ? (string)ups_label($f, $l) : ups_label($f, $l), $tahun ? (string)ups_label($f, $baru[$k]) : ups_label($f, $baru[$k]));
		}
	}
	return $beda;
}

function ups_wajib($t, &$b, $baru, $wajib)
{
	foreach ($t['isi'] as $f) {
		if (in_array($f[0], $wajib, true) and !isset($baru[$f[0]])) {
			$b['salah'][] = $f[1] . ' wajib diisi untuk setup baru.';
		}
	}
}

function ups_cek_panen_tm(&$b, $lama, $baru)
{
	$v = $baru + array('statusblok' => isset($lama['statusblok']) ? $lama['statusblok'] : '', 'bulanmulaipanen' => isset($lama['bulanmulaipanen']) ? $lama['bulanmulaipanen'] : 0, 'tahunmulaipanen' => isset($lama['tahunmulaipanen']) ? $lama['tahunmulaipanen'] : 0);
	if (isset($baru['statusblok']) and $baru['statusblok'] == 'TM' and (!isset($lama['statusblok']) or $lama['statusblok'] != 'TM') and ((int)$v['bulanmulaipanen'] == 0 or (int)$v['tahunmulaipanen'] == 0)) {
		$b['perhatian'][] = 'Status menjadi TM, tetapi Bulan atau Tahun Mulai Panen belum ada.';
	}
	if (isset($baru['tahunmulaipanen']) and $baru['tahunmulaipanen'] != 0 and $baru['tahunmulaipanen'] < 1900) {
		$b['salah'][] = 'Tahun Mulai Panen harus 4 angka.';
	}
}

function ups_banding_areal(&$ctx, $t, &$b, $kunci, $d, $baru)
{
	if (!$d['ada']) {
		ups_wajib($t, $b, $baru, array('tahuntanam', 'luasareaproduktif', 'jumlahpokok', 'statusblok', 'intiplasma', 'buahkecil'));
	}
	$beda = ups_beda($t, $b, $d['lama'], $baru);
	ups_cek_panen_tm($b, $d['lama'], $baru);
	if (count($b['salah']) > 0 or count($beda) == 0) {
		return;
	}
	if ($d['ada'] and $ctx['cara'] != 'ubah') { # dilewati ups_catat, jadi sheet BJR tetap membandingkan dengan isi sistem
		$b['aksi'] = 'UBAH';
		$b['tulis'][] = array('update', 'setup_blok', $beda, array('kodeorg' => $kunci));
		return;
	}
	$ctx['blok'][$kunci] = $baru;
	if ($d['ada']) {
		$b['aksi'] = 'UBAH';
		$b['tulis'][] = array('update', 'setup_blok', $beda, array('kodeorg' => $kunci));
	} else {
		if ($d['id'][2] == '') {
			$b['salah'][] = 'Induk Blok di Struktur Organisasi masih kosong.';
			return;
		}
		$b['aksi'] = 'BARU';
		$ctx['blokbaru'][$kunci] = $baru;
		$b['tulis'][] = array('insert', 'setup_blok', $beda + array('kodeorg' => $kunci, 'indukblok' => $d['id'][2]));
	}
}

function ups_banding_bjr(&$ctx, $t, &$b, $kunci, $d, $baru)
{
	if ($d === null) { # blok yang baru ditambahkan di sheet Areal Statement file yang sama
		$d = array('lama' => $ctx['blokbaru'][$kunci], 'bjr' => array());
	}
	if (isset($baru['bjr']) != isset($baru['periode'])) {
		$b['salah'][] = 'BJR dan Periode BJR harus diisi dua-duanya.';
	}
	if (isset($baru['bjr']) and $baru['bjr'] <= 0) {
		$b['salah'][] = 'BJR harus lebih dari 0.';
	}
	$lama = $d['lama'];
	foreach (array('statusblok', 'bulanmulaipanen', 'tahunmulaipanen') as $k) {
		if (isset($baru[$k]) and isset($ctx['blok'][$kunci][$k])) {
			if (!ups_sama($baru[$k], $ctx['blok'][$kunci][$k])) {
				$b['salah'][] = 'Berbeda dengan isian blok ini di sheet Areal Statement.';
				return;
			}
			$lama[$k] = $baru[$k];
		}
	}
	ups_cek_panen_tm($b, $lama, $baru);
	$beda = ups_beda($t, $b, $lama, $baru, array('bjr', 'periode'));
	if (isset($beda['statusblok']) and $beda['statusblok'] == 'TM' and !isset($baru['bjr']) and (!isset($lama['bjr']) or $lama['bjr'] <= 0)) {
		$b['perhatian'][] = 'Status menjadi TM, tetapi blok ini belum punya BJR.';
	}
	if (count($b['salah']) > 0) {
		return;
	}
	if (count($beda) > 0) {
		$b['aksi'] = 'UBAH';
		$b['tulis'][] = array('update', 'setup_blok', $beda, array('kodeorg' => $kunci));
	}
	if (isset($baru['bjr'])) {
		$p = $baru['periode'];
		$ada = isset($d['bjr'][$p]) ? $d['bjr'][$p] : null;
		if ($ada === null or !ups_sama($ada['bjr'], $baru['bjr'])) {
			$b['ubah'][] = array('BJR ' . $p, $ada === null ? '' : (float)$ada['bjr'], (float)$baru['bjr']);
			$kolom = array('bjr' => $baru['bjr'], 'updateby' => ups_user());
			if ($ada === null) {
				$akhir = count($d['bjr']) > 0 ? end($d['bjr']) : array('kelaspohon' => '');
				$b['aksi'] = $b['aksi'] == 'UBAH' ? 'UBAH' : 'BARU';
				$b['tulis'][] = array('insert', 'kebun_5bjr', $kolom + array('kodeorg' => $kunci, 'periode' => $p, 'tahunproduksi' => substr($p, 0, 4), 'kelaspohon' => $akhir['kelaspohon']));
			} else {
				$b['aksi'] = 'UBAH';
				$b['tulis'][] = array('update', 'kebun_5bjr', $kolom, array('kodeorg' => $kunci, 'periode' => $p));
			}
			ups_cek_periode($ctx, $b, array(array('gaji', substr($kunci, 0, 4), $p), array('buku', substr($kunci, 0, 4), $p)));
		}
	}
}

function ups_banding_traksi(&$ctx, $t, &$b, $kunci, $d, $baru)
{
	$lama = $d === null ? array() : $d['lama'];
	if ($d === null) {
		ups_wajib($t, $b, $baru, array('premilebihbasis'));
	}
	foreach (array(array('penanda', 'basis', '1'), array('penanda2', 'basis2', '2')) as $p) {
		$basis = isset($baru[$p[1]]) ? $baru[$p[1]] : (isset($lama[$p[1]]) ? $lama[$p[1]] : 0);
		$tanda = isset($baru[$p[0]]) ? $baru[$p[0]] : (isset($lama[$p[0]]) ? $lama[$p[0]] : '');
		if (isset($baru[$p[1]]) and $basis > 0 and ($tanda === '' or $tanda === '0')) {
			$b['salah'][] = 'Basis ' . $p[2] . ' diisi tetapi Penanda ' . $p[2] . ' kosong.';
		}
	}
	$beda = ups_beda($t, $b, $lama, $baru);
	if (count($b['salah']) > 0 or count($beda) == 0) {
		return;
	}
	$k = explode('|', $kunci);
	$syarat = array('kodept' => $ctx['pt'], 'unit' => $k[0], 'divisi' => $k[1], 'vhc' => $k[2], 'kodekegiatan' => $k[3], 'jenishari' => strtolower($k[4]), 'jenisbasis' => $k[5], 'posisi' => $k[6]);
	$beda += array('updateby' => ups_user());
	if ($d === null) {
		$b['aksi'] = 'BARU';
		$awal = array('penanda' => '', 'basis' => 0, 'pengurangprestasi' => 0, 'penanda2' => '', 'basis2' => 0, 'pengurangprestasi2' => 0, 'premibasis2' => 0, 'penanda3' => '', 'basis3' => 0, 'pengurangprestasi3' => 0, 'premibasis3' => 0, 'upahkontanan' => 0, 'statuspremi' => '1');
		$b['tulis'][] = array('insert', 'vhc_5premikegiatan', $beda + $awal + $syarat + array('createby' => ups_user(), 'createtime' => date('Y-m-d H:i:s')));
	} else {
		$b['aksi'] = 'UBAH';
		$b['tulis'][] = array('update', 'vhc_5premikegiatan', $beda, $syarat);
	}
}

function ups_banding_panen(&$ctx, $t, &$b, $kunci, $d, $baru)
{
	if (!isset($baru['tahun'])) {
		$b['salah'][] = 'Berlaku Mulai wajib diisi.';
		return;
	}
	$p = $baru['tahun'];
	$sama = array();
	foreach ($d['baris'] as $r) {
		if ($r['tahun'] == $p) {
			if ($r['posting'] == '1' or $r['posting'] == '9' or $r['posting'] == '3') {
				$nama = array('1' => 'disetujui', '9' => 'dalam proses persetujuan', '3' => 'ditolak');
				$b['salah'][] = 'Periode ' . $p . ' sudah ada dan ' . $nama[$r['posting']] . '. Pakai periode lain.';
				return;
			}
			$sama[] = $r;
		}
	}
	$dasar = count($sama) > 0 ? end($sama) : ups_basis_berlaku($d['baris'], $p);
	if ($dasar === null) {
		ups_wajib($t, $b, $baru, array('basis', 'basisha', 'premilebihbasis', 'premibrondolan'));
		$dasar = array();
	}
	$beda = ups_beda($t, $b, $dasar, $baru, array('tahun'));
	if (count($b['salah']) > 0 or (count($sama) > 0 and count($beda) == 0)) {
		return;
	}
	$b['ubah'][] = array('Berlaku Mulai', isset($dasar['tahun']) ? $dasar['tahun'] : '', $p);
	list($induk, $hari) = explode('|', $kunci);
	if (count($sama) > 0) {
		$b['aksi'] = 'UBAH';
		$b['tulis'][] = array('update', 'kebun_5basispanen2', $beda + array('updateby' => ups_user()), array('kodeorg' => $induk, 'tahun' => $p, 'tipehari' => $hari, 'tipebuah' => $d['buah']), " and posting in ('0','2')");
	} else {
		$b['aksi'] = 'BARU';
		$isi = array('kodeorg' => $induk, 'tahun' => $p, 'tipehari' => $hari, 'tipebuah' => $d['buah'], 'createby' => ups_user(), 'createdate' => date('Y-m-d H:i:s'), 'updateby' => ups_user(), 'posting' => 0, 'nopengajuan' => '');
		foreach (array('basis', 'basisha', 'premilebihbasis', 'premibrondolan') as $k) {
			$isi[$k] = isset($baru[$k]) ? $baru[$k] : $dasar[$k];
		}
		$b['tulis'][] = array('insert', 'kebun_5basispanen2', $isi);
	}
	ups_cek_periode($ctx, $b, array(array('gaji', substr($induk, 0, 4), $p), array('buku', substr($induk, 0, 4), $p)));
}

function ups_banding_muat(&$ctx, $t, &$b, $kunci, $d, $baru)
{
	if (isset($baru['basismuat'])) {
		$b['perhatian'][] = 'Basis Muat tidak disimpan, sistem belum punya kolomnya.';
		if (count($baru) == 1) {
			return;
		}
	}
	if (!isset($baru['tanggalberlaku'])) {
		$b['salah'][] = 'Berlaku Mulai wajib diisi.';
		return;
	}
	$tgl = $baru['tanggalberlaku'];
	$baris = $d === null ? array() : $d['baris'];
	$sama = isset($baris[$tgl]) ? $baris[$tgl] : null;
	$dasar = $sama;
	if ($dasar === null) {
		ksort($baris);
		foreach ($baris as $mulai => $r) {
			if ($mulai <= $tgl) {
				$dasar = $r;
			}
		}
	}
	if (!isset($baru['harga'])) {
		$b['salah'][] = 'Tarif Muat wajib diisi.';
		return;
	}
	$beda = ups_beda($t, $b, $dasar === null ? array() : $dasar, $baru, array('basismuat', 'tanggalberlaku'));
	if ($sama !== null and count($beda) == 0) {
		return;
	}
	$b['ubah'][] = array('Berlaku Mulai', $dasar === null ? '' : $dasar['tanggalberlaku'], $tgl);
	list($divisi, $keg, $hari) = explode('|', $kunci);
	$syarat = array('divisi' => $divisi, 'kegiatan' => $keg, 'tanggalberlaku' => $tgl, 'jenispremi' => $hari);
	if ($sama !== null) {
		$b['aksi'] = 'UBAH';
		$b['tulis'][] = array('update', 'kebun_5premibmtbs', array('harga' => $baru['harga'], 'updateby' => ups_user()), $syarat);
	} else {
		$b['aksi'] = 'BARU';
		$b['tulis'][] = array('insert', 'kebun_5premibmtbs', $syarat + array('kodeorg' => substr($divisi, 0, 4), 'harga' => $baru['harga'], 'denda' => $dasar === null ? 0 : $dasar['denda'], 'toleransi' => $dasar === null ? 0 : $dasar['toleransi'], 'updateby' => ups_user()));
	}
	ups_cek_periode($ctx, $b, array(array('gaji', substr($divisi, 0, 4), substr($tgl, 0, 7)), array('buku', substr($divisi, 0, 4), substr($tgl, 0, 7))));
	if (substr($tgl, 8) != '01') {
		$b['perhatian'][] = 'Berlaku Mulai bukan tanggal 1, premi baru memakainya mulai bulan berikutnya.';
	}
}

# UMP disimpan di sdm_5gajipokok komponen 87 tanpa karyawan, sama dengan menu UMP Daerah
function ups_banding_ump(&$ctx, $t, &$b, $kunci, $d, $baru)
{
	if (!isset($baru['jumlah'])) {
		return;
	}
	list($unit, $tahun) = explode('|', $kunci);
	$syarat = array('tahun' => $tahun, 'karyawanid' => 0, 'idkomponen' => 87, 'kodeorg' => $unit, 'keterangan' => '');
	if ($d === null or !$d['ada']) {
		if ($baru['jumlah'] <= 0) {
			$b['salah'][] = 'UMP harus lebih dari 0.';
			return;
		}
		$b['aksi'] = 'BARU';
		$b['ubah'][] = array('UMP (Rp per bulan)', '', (float)$baru['jumlah']);
		$b['tulis'][] = array('insert', 'sdm_5gajipokok', $syarat + array('jumlah' => $baru['jumlah'], 'updateby' => ups_user()));
	} else {
		$beda = ups_beda($t, $b, $d['lama'], $baru);
		if (count($beda) == 0) {
			return;
		}
		$b['aksi'] = 'UBAH';
		$b['tulis'][] = array('update', 'sdm_5gajipokok', $beda + array('updateby' => ups_user()), $syarat);
	}
	ups_cek_periode($ctx, $b, array(array('gajitahun', $unit, $tahun)));
}

# setiap baris membuat satu set harga dengan tanggal berlaku baru (posting 0), sama dengan simpan di menu
function ups_banding_angkut(&$ctx, $t, &$b, $kunci, $d, $baru, $id = array())
{
	$lama = $d === null ? array() : $d['lama'];
	if (!isset($baru['tanggalberlaku'])) {
		$b['salah'][] = 'Berlaku Mulai wajib diisi.';
		return;
	}
	$tgl = $baru['tanggalberlaku'];
	if ($d !== null and isset($d['tanggal'][$tgl])) {
		$b['salah'][] = 'Tanggal berlaku ' . $tgl . ' sudah ada di kombinasi ini. Pakai tanggal lain.';
		return;
	}
	list($blok, $pks, $vhc, $spk) = explode('|', $kunci);
	if (count(tup_ambil("select 1 from kebun_5hargaangkut_additional where blok=? and pkstujuan=? and jenisvhc=? and nospk=? and tglakhir>=? limit 1", array($blok, $pks, $vhc, $spk, $tgl))) > 0) {
		$b['salah'][] = 'Sudah ada tambahan biaya di tanggal ' . $tgl . ' atau sesudahnya. Pakai tanggal sesudahnya.';
		return;
	}
	if (isset($lama['tanggalberlaku']) and $tgl < $lama['tanggalberlaku']) {
		$b['perhatian'][] = 'Tanggal berlaku lebih awal dari harga terakhir (' . $lama['tanggalberlaku'] . ').';
	}
	if (!isset($ctx['mangkut'])) {
		$ctx['mangkut'] = ups_master($ctx, 'ANGKUT', array());
	}
	$m = $ctx['mangkut'];
	$kegisi = array('angkut' => isset($id[8]) ? trim($id[8]) : '', 'muat' => isset($id[9]) ? trim($id[9]) : '');
	$adaharga = false;
	$sama = true;
	$tulis = array();
	$b['ubah'][] = array('Berlaku Mulai', isset($lama['tanggalberlaku']) ? $lama['tanggalberlaku'] : '', $tgl);
	# satu jenis (angkut/muat) disimpan lengkap TPH-PKS 1-7 termasuk yang 0, sama dengan menu
	$harga = $pakai = array();
	foreach (ups_angkut_kolom() as $kol => $nama) {
		$h = isset($baru[$kol]) ? $baru[$kol] : (isset($lama[$kol]) ? $lama[$kol] : 0);
		$l = isset($lama[$kol]) ? $lama[$kol] : 0;
		$harga[$kol] = $h;
		$jenis = substr($kol, 0, strpos($kol, '_'));
		if ($h > 0 or ($d !== null and isset($d['keg'][$kol]))) {
			$pakai[$jenis] = true;
		}
		if ($h > 0) {
			$adaharga = true;
		}
		if (!ups_sama($h, $l)) {
			$sama = false;
			$b['ubah'][] = array($nama, (float)$l, (float)$h);
		}
	}
	foreach ($harga as $kol => $h) {
		list($jenis, $tujuan) = explode('_', $kol);
		if (!isset($pakai[$jenis])) {
			continue;
		}
		# kegiatan: ikut kegiatan lama per kolom kecuali kode kegiatan di file diganti
		$keg = ($d !== null and isset($d['keg'][$kol]) and $kegisi[$jenis] === $d['id'][$jenis == 'angkut' ? 8 : 9]) ? $d['keg'][$kol] : $kegisi[$jenis];
		if ($keg === '') {
			$b['salah'][] = 'Kode Kegiatan ' . ucfirst($jenis) . ' wajib diisi karena ada harga ' . $jenis . '.';
			return;
		}
		if (!isset($m['kegiatan'][$keg])) {
			$b['salah'][] = 'Kode Kegiatan ' . ucfirst($jenis) . ' ' . $keg . ' bukan kegiatan angkut/muat (akun 611).';
			return;
		}
		$tulis[] = array('insert', 'kebun_5hargaangkut', array('blok' => $blok, 'jenis' => $jenis, 'tujuan' => $tujuan, 'kodekeg' => $keg, 'pkstujuan' => $pks, 'jenisvhc' => $vhc, 'harga' => $h, 'updateby' => ups_user(), 'lastupdate' => date('Y-m-d H:i:s'), 'posting' => 0, 'nopengajuan' => '', 'tanggalberlaku' => $tgl, 'nospk' => $spk));
	}
	if (!$adaharga) {
		$b['salah'][] = 'Belum ada harga yang diisi.';
		return;
	}
	if ($d !== null and $sama) {
		$b['salah'][] = 'Harga baru sama dengan harga sekarang. Isi harga yang berubah.';
		return;
	}
	$b['aksi'] = 'BARU';
	$b['tulis'] = $tulis;
	$b['perhatian'][] = 'Masuk sebagai Belum diajukan. Ajukan lewat menu Harga Loading dan Angkut TBS.';
	ups_cek_periode($ctx, $b, array(array('buku', substr($blok, 0, 4), substr($tgl, 0, 7))));
}

# rentang periode per kelas lahan dan tahun tanam tidak boleh bertumpuk, supaya Ambil Kg Timbangan hanya menemukan satu nilai
function ups_banding_tandan(&$ctx, $t, &$b, $kunci, $d, $baru)
{
	$baris = ($d === null) ? array() : $d['baris'];
	$lama = ($d === null) ? array() : $d['lama'];
	$v = array();
	foreach (array('periode1', 'periode2', 'nilai') as $k) {
		$v[$k] = isset($baru[$k]) ? $baru[$k] : (isset($lama[$k]) ? $lama[$k] : null);
	}
	if ($v['periode1'] === null or $v['periode2'] === null or $v['nilai'] === null) {
		$b['salah'][] = 'Periode Awal, Periode Akhir, dan Tandan per Pokok per Tahun wajib diisi untuk kombinasi baru.';
		return;
	}
	if ($v['periode1'] > $v['periode2']) {
		$b['salah'][] = 'Periode Awal lebih besar dari Periode Akhir.';
		return;
	}
	list($kelas, $tt) = explode('|', $kunci);
	$sama = isset($baris[$v['periode1'] . '|' . $v['periode2']]) ? $baris[$v['periode1'] . '|' . $v['periode2']] : null;
	if ($sama !== null) {
		if (ups_sama($sama['nilai'], $v['nilai'])) {
			return;
		}
		$b['aksi'] = 'UBAH';
		$b['kunci'] .= ', periode ' . $v['periode1'] . ' s/d ' . $v['periode2'];
		$b['ubah'][] = array('Tandan per Pokok per Tahun', (float)$sama['nilai'], (float)$v['nilai']);
		$b['tulis'][] = array('update', 'kebun_5tandanhathn', array('nilai' => $v['nilai']), array('kodelahan' => $sama['kodelahan'], 'tahuntanam' => $sama['tahuntanam'], 'periode1' => $sama['periode1'], 'periode2' => $sama['periode2']));
	} else {
		$lain = isset($ctx['tandan'][$kunci]) ? $ctx['tandan'][$kunci] : array();
		foreach (array_merge(array_values($baris), $lain) as $r) {
			if (!($v['periode2'] < $r['periode1'] or $v['periode1'] > $r['periode2'])) {
				$b['salah'][] = 'Bertumpuk dengan periode ' . $r['periode1'] . ' s/d ' . $r['periode2'] . (isset($r['baru']) ? ' di baris ' . $r['baru'] . ' file ini.' : ' yang sudah ada (nilai ' . (float)$r['nilai'] . '). Ubah rentangnya lewat menu Tandan Pokok/Thn.');
				return;
			}
		}
		$ctx['tandan'][$kunci][] = array('periode1' => $v['periode1'], 'periode2' => $v['periode2'], 'baru' => $b['no']);
		$b['aksi'] = 'BARU';
		$b['ubah'][] = array('Periode', '', $v['periode1'] . ' s/d ' . $v['periode2']);
		$b['ubah'][] = array('Tandan per Pokok per Tahun', '', (float)$v['nilai']);
		$b['tulis'][] = array('insert', 'kebun_5tandanhathn', array('periode1' => $v['periode1'], 'periode2' => $v['periode2'], 'kodelahan' => $kelas, 'tahuntanam' => $tt, 'nilai' => $v['nilai']));
	}
	# nilai ini dipakai semua unit yang punya blok dengan kelas lahan dan tahun tanam yang sama
	$kunciperiode = $lainpt = array();
	foreach (tup_ambil("select distinct left(kodeorg,4) as unit from setup_blok where klasifikasitanah=? and tahuntanam=? order by 1", array($kelas, $tt)) as $r) {
		$kunciperiode[] = array('buku', $r['unit'], $v['periode1']);
		if (!isset($ctx['unit'][$r['unit']])) {
			$lainpt[] = $r['unit'];
		}
	}
	if (count($lainpt) > 0) {
		$b['perhatian'][] = 'Ikut dipakai unit lain: ' . implode(', ', $lainpt) . '.';
	}
	if (count($kunciperiode) > 0) {
		ups_cek_periode($ctx, $b, $kunciperiode);
	}
}

function ups_user()
{
	return (int)$_SESSION['standard']['userid'];
}

/* ------------------------------------- LEMBUR ------------------------------------- */
function ups_hari_lembur()
{
	return array('0' => 'Hari Kerja', '1' => 'Hari Minggu', '2' => 'Hari Libur', '4' => 'Hari Libur Spesial');
}

function ups_lembur_sekarang($ctx)
{
	$unit = array_map('strval', array_keys($ctx['unit']));
	$hasil = array();
	foreach (tup_ambil("select * from sdm_5lembur where kodeorg in (" . tup_tanya($unit) . ")", $unit) as $r) {
		$hasil[$r['kodeorg']][$r['tipelembur']][tup_angka_teks($r['jamaktual'])] = $r['jamlembur'];
	}
	return $hasil;
}

function ups_olah_lembur(&$ctx, $isi)
{
	$harap = array(5 => array(0 => 'Jam Aktual', 1 => 'HARI KERJA', 3 => 'HARI MINGGU', 5 => 'HARI LIBUR', 7 => 'HARI LIBUR SPESIAL'), 6 => array(2 => 'JADI', 4 => 'JADI', 6 => 'JADI', 8 => 'JADI'));
	foreach ($harap as $no => $kol) {
		foreach ($kol as $i => $nama) {
			if (!isset($isi[$no][$i]) or ups_rapi($isi[$no][$i]) != ups_rapi($nama)) {
				throw new TupException('Sheet Lembur: judul ' . tup_huruf_kolom($i) . $no . ' seharusnya "' . $nama . '". Jangan mengubah susunan kolom template.');
			}
		}
	}
	$lama = ups_lembur_sekarang($ctx);
	$dipakai = array();
	$batas = false;
	foreach ($isi as $no => $sel) {
		if ($no < 7) {
			continue;
		}
		if (isset($sel[0]) and stripos($sel[0], 'Batas') === 0) {
			$batas = true;
		}
		if ($batas) {
			if (isset($sel[4]) and strtoupper($sel[4]) != 'JADI') {
				ups_catat($ctx, 'LEMBUR', array('no' => $no, 'kunci' => isset($sel[0]) ? $sel[0] : '', 'aksi' => '', 'perhatian' => array('Batas lembur belum disimpan, menunya sedang disembunyikan.')));
			}
			continue;
		}
		$kol = 0;
		foreach (ups_hari_lembur() as $tipe => $nama) {
			$kol += 2;
			$teks = isset($sel[$kol]) ? $sel[$kol] : '';
			if ($teks === '') {
				continue;
			}
			$jam = tup_angka(isset($sel[0]) ? $sel[0] : '');
			$b = array('no' => $no, 'kunci' => $nama . ' ' . (isset($sel[0]) ? $sel[0] : '?') . ' jam', 'aksi' => '', 'salah' => array());
			$nilai = tup_angka($teks);
			if ($jam === '' or $jam === false or $jam <= 0 or $jam > 24) {
				$b['salah'][] = 'Jam Aktual harus angka lebih dari 0 sampai 24.';
			}
			if ($nilai === false or $nilai < 0 or $nilai > 200) {
				$b['salah'][] = 'Jam lembur "' . $teks . '" harus angka 0 sampai 200.';
			}
			if (count($b['salah']) == 0) {
				$j = tup_angka_teks($jam);
				if (isset($dipakai[$tipe][$j])) {
					$b['salah'][] = 'Jam Aktual sama dengan baris ' . $dipakai[$tipe][$j] . '.';
				}
				$dipakai[$tipe][$j] = $no;
			}
			if (count($b['salah']) > 0) {
				ups_catat($ctx, 'LEMBUR', $b);
				continue;
			}
			# unit yang hasilnya sama digabung satu baris
			$grup = array();
			foreach ($ctx['unit'] as $u => $x) {
				$l = isset($lama[$u][$tipe][$j]) ? $lama[$u][$tipe][$j] : null;
				if ($l === null or !ups_sama($l, $nilai)) {
					$grup[$l === null ? '' : tup_angka_teks($l)][] = (string)$u;
				}
			}
			if (count($grup) == 0) {
				ups_catat($ctx, 'LEMBUR', $b);
			}
			foreach ($grup as $l => $unit) {
				$c = $b;
				$c['kunci'] .= ' (' . implode(', ', $unit) . ')';
				$c['ubah'] = array(array('Jam lembur', $l === '' ? '' : (float)$l, $nilai));
				$c['aksi'] = $l === '' ? 'BARU' : 'UBAH';
				foreach ($unit as $u) {
					$syarat = array('kodeorg' => $u, 'tipelembur' => (string)$tipe, 'jamaktual' => $j);
					$c['tulis'][] = $l === '' ? array('insert', 'sdm_5lembur', $syarat + array('jamlembur' => tup_angka_teks($nilai))) : array('update', 'sdm_5lembur', array('jamlembur' => tup_angka_teks($nilai)), $syarat);
				}
				ups_catat($ctx, 'LEMBUR', $c);
			}
		}
	}
}

/* --------------------------------------- HK ---------------------------------------
 * Aturan simpan sama dengan sdm_slave_5hkEfektif.php (hkeSimpan dan kompSimpan). Bila aturan di sana berubah, sesuaikan di sini.
 * --------------------------------------------------------------------------------- */
function ups_payroll_sudah($pt, $periode, $sampailebih)
{
	return count(tup_ambil("select 1 from sdm_gaji where periodegaji" . ($sampailebih ? '>=' : '=') . "? and kodeorg in (select kodeorganisasi from organisasi where induk=?) limit 1", array($periode, $pt))) > 0;
}

function ups_transaksi_hke($pt, $periode, $sampailebih)
{
	$awal = $periode . '-01';
	$akhir = $sampailebih ? date('Y-m-d', strtotime(date('Y-m-01') . ' +2 month')) : date('Y-m-d', strtotime($awal . ' +1 month'));
	$ada = array();
	if (count(tup_ambil("select 1 from sdm_absensidt a join datakaryawan d on d.karyawanid=a.karyawanid where a.tanggal>=? and a.tanggal<? and a.umr>0 and d.sistemgaji='Bulanan' and d.lokasitugas in (select kodeorganisasi from organisasi where induk=?) limit 1", array($awal, $akhir, $pt))) > 0) {
		$ada[] = 'absensi/BKM';
	}
	if (count(tup_ambil("select 1 from vhc_runhk a join vhc_runht b on b.notransaksi=a.notransaksi where a.tanggal>=? and a.tanggal<? and a.upahharian>0 and b.kodeorg in (select kodeorganisasi from organisasi where induk=?) limit 1", array($awal, $akhir, $pt))) > 0) {
		$ada[] = 'HK Traksi';
	}
	return implode(' dan ', $ada);
}

function ups_komponen_basic()
{
	$o = array();
	foreach (tup_ambil("select id,name from sdm_ho_component where type='basic' and plus=1 order by id") as $r) {
		$o[(int)$r['id']] = trim($r['name']);
	}
	$o[118] = 'Catu (Tunj. Keluarga Natura)';
	ksort($o);
	return $o;
}

# komponen yang berlaku di satu periode: [periode mulai, [id => id]]
function ups_komponen_berlaku($pt, $periode)
{
	$mulai = tup_query("select max(periodemulai) from sdm_hke_komponen where kodept=? and periodemulai<=?", array($pt, $periode))->fetchColumn();
	$ids = array(1 => 1);
	if ($mulai) {
		foreach (tup_ambil("select idkomponen from sdm_hke_komponen where kodept=? and periodemulai=?", array($pt, $mulai)) as $r) {
			$ids[(int)$r['idkomponen']] = (int)$r['idkomponen'];
		}
	}
	return array((string)$mulai, $ids);
}

function ups_hari_minggu($periode)
{
	$n = 0;
	for ($i = 1; $i <= (int)date('t', strtotime($periode . '-01')); $i++) {
		if (date('w', strtotime($periode . '-' . sprintf('%02d', $i))) == 0) {
			$n++;
		}
	}
	return $n;
}

function ups_olah_hk(&$ctx, $isi)
{
	$pt = $ctx['pt'];
	foreach (array(0 => 'Periode', 6 => 'JADI Minggu', 7 => 'JADI Libur') as $i => $nama) {
		if (!isset($isi[7][$i]) or ups_rapi($isi[7][$i]) != ups_rapi($nama)) {
			throw new TupException('Sheet HK: judul ' . tup_huruf_kolom($i) . '7 seharusnya "' . $nama . '". Jangan mengubah susunan kolom template.');
		}
	}
	$ada = $dipakai = array();
	foreach (tup_ambil("select * from sdm_hke_periode where kodept=?", array($pt)) as $r) {
		$ada[$r['periode']] = $r;
	}
	$bagian = 'A';
	$komponen = array();
	$mulai = '';
	$nomulai = $nokomp = 0;
	foreach ($isi as $no => $sel) {
		if ($no < 8) {
			continue;
		}
		if (isset($sel[0]) and preg_match('/^B\./', $sel[0])) {
			$bagian = 'B';
			continue;
		}
		if ($bagian == 'B') {
			$v = isset($sel[4]) ? $sel[4] : '';
			if (isset($sel[1]) and stripos($sel[1], 'Berlaku mulai') === 0) {
				$mulai = $v;
				$nomulai = $no;
			} else if (isset($sel[0]) and ctype_digit($sel[0]) and $v !== '') {
				$komponen[(int)$sel[0]] = $v;
				$nokomp = $nokomp ? $nokomp : $no;
			}
			continue;
		}
		$g = isset($sel[6]) ? $sel[6] : '';
		$h = isset($sel[7]) ? $sel[7] : '';
		if ($g === '' and $h === '') {
			continue;
		}
		$p = tup_periode(isset($sel[0]) ? $sel[0] : '');
		$b = array('no' => $no, 'kunci' => $pt . ' ' . (isset($sel[0]) ? $sel[0] : '(tanpa periode)'), 'aksi' => '', 'salah' => array());
		if ($p === '' or $p === false) {
			$b['salah'][] = 'Periode harus berbentuk YYYY-MM.';
			ups_catat($ctx, 'HK', $b);
			continue;
		}
		$b['kunci'] = $pt . ' ' . $p;
		$l = isset($ada[$p]) ? $ada[$p] : null;
		# yang dikosongkan mengikuti nilai sekarang, atau kalender bila belum ada, sama dengan rumus di template
		$minggu = $g === '' ? ($l === null ? ups_hari_minggu($p) : (int)$l['minggu']) : tup_angka($g);
		$libur = $h === '' ? ($l === null ? 0 : (int)$l['libur']) : tup_angka($h);
		if ($minggu === false or $minggu != floor($minggu) or $minggu < 0 or $minggu > 6) {
			$b['salah'][] = 'Minggu harus angka bulat 0 sampai 6.';
		}
		if ($libur === false or $libur != floor($libur) or $libur < 0 or $libur > 31) {
			$b['salah'][] = 'Libur harus angka bulat 0 sampai 31.';
		}
		if (isset($dipakai[$p])) {
			$b['salah'][] = 'Periode sama dengan baris ' . $dipakai[$p] . '.';
		}
		$dipakai[$p] = $no;
		if (count($b['salah']) == 0) {
			$hari = (int)date('t', strtotime($p . '-01'));
			$hke = $hari - (int)$minggu - (int)$libur;
			if ($hke < 1) {
				$b['salah'][] = 'HKE menjadi ' . $hke . ', minimal 1.';
			} else if ($l === null or (int)$l['minggu'] != $minggu or (int)$l['libur'] != $libur) {
				if (ups_payroll_sudah($pt, $p, false)) {
					$b['salah'][] = 'Payroll periode ini sudah diproses, HKE tidak bisa diubah.';
				} else if ($l !== null and ($trx = ups_transaksi_hke($pt, $p, false)) !== '') {
					$b['salah'][] = 'Periode ini sudah punya transaksi (' . $trx . '), HKE tidak bisa diubah.';
				} else {
					$b['aksi'] = $l === null ? 'BARU' : 'UBAH';
					$b['ubah'] = array(array('Minggu', $l === null ? '' : (int)$l['minggu'], (int)$minggu), array('Libur', $l === null ? '' : (int)$l['libur'], (int)$libur), array('HKE', $l === null ? '' : (int)$l['hke'], $hke));
					$catat = isset($sel[9]) ? $sel[9] : '';
					if ($catat === '' or stripos($catat, 'Belum diisi') === 0) {
						$catat = $l === null ? '' : tup_utf($l['catatan']);
					}
					$catat = (string)@iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $catat);
					if (strlen($catat) > 100) {
						$b['salah'][] = 'Catatan maksimal 100 karakter.';
					}
					$kolom = array('minggu' => (int)$minggu, 'libur' => (int)$libur, 'hke' => $hke, 'catatan' => $catat, 'updateby' => ups_user());
					$kunci = array('kodept' => $pt, 'periode' => $p);
					$b['kunciperiode'] = array(array('hke', $pt, $p));
					$b['tulis'][] = $l === null ? array('insert', 'sdm_hke_periode', $kolom + $kunci) : array('update', 'sdm_hke_periode', $kolom, $kunci);
				}
			}
		}
		ups_catat($ctx, 'HK', $b);
	}

	if (count($komponen) == 0 and $mulai === '') {
		return;
	}
	$b = array('no' => $nokomp ? $nokomp : $nomulai, 'kunci' => $pt . ' komponen dasar upah', 'aksi' => '', 'salah' => array());
	$p = tup_periode($mulai);
	if ($p === '' or $p === false) {
		$b['salah'][] = 'Berlaku mulai periode (YYYY-MM) di bawah daftar komponen wajib diisi.';
	} else if (count($komponen) == 0) {
		$b['salah'][] = 'Berlaku mulai diisi, tetapi tidak ada komponen yang diubah.';
	} else {
		$nama = ups_komponen_basic();
		list($dari, $ids) = ups_komponen_berlaku($pt, $p);
		$lama = $ids;
		foreach ($komponen as $id => $v) {
			$ya = in_array(strtolower($v), array('ya', 'y', '1'), true);
			if (!isset($nama[$id])) {
				$b['salah'][] = 'Komponen ' . $id . ' bukan komponen upah.';
			} else if (!$ya and !in_array(strtolower($v), array('tidak', 't', '0'), true)) {
				$b['salah'][] = $nama[$id] . ' harus Ya atau Tidak.';
			} else if ($id == 1 and !$ya) {
				$b['salah'][] = 'Gaji Pokok selalu ikut, tidak bisa Tidak.';
			} else if ($ya) {
				$ids[$id] = $id;
			} else {
				unset($ids[$id]);
			}
		}
		ksort($ids);
		ksort($lama);
		if (count($b['salah']) == 0 and $ids != $lama) {
			$aktif = tup_ambil("select aktif,periodemulai from sdm_hke_pengaturan where kodept=?", array($pt));
			if (ups_payroll_sudah($pt, $p, true)) {
				$b['salah'][] = 'Payroll periode ' . $p . ' atau sesudahnya sudah diproses. Pilih periode yang belum diproses.';
			} else if (count($aktif) > 0 and (int)$aktif[0]['aktif'] == 1 and $aktif[0]['periodemulai'] != '' and ($trx = ups_transaksi_hke($pt, max($p, $aktif[0]['periodemulai']), true)) !== '') {
				$b['salah'][] = 'Sudah ada transaksi (' . $trx . ') yang memakai komponen ini, tidak bisa diubah.';
			} else {
				$b['aksi'] = $dari == $p ? 'UBAH' : 'BARU';
				foreach ($nama as $id => $n) {
					if (isset($ids[$id]) != isset($lama[$id])) {
						$b['ubah'][] = array($n, isset($lama[$id]) ? 'Ya' : 'Tidak', isset($ids[$id]) ? 'Ya' : 'Tidak');
					}
				}
				$b['ubah'][] = array('Berlaku mulai', $dari, $p);
				$b['kunciperiode'] = array(array('hkekomp', $pt, $p));
				# hanya komponen yang bertambah atau berkurang di periode itu yang ditulis
				$punya = array();
				foreach (tup_ambil("select idkomponen from sdm_hke_komponen where kodept=? and periodemulai=?", array($pt, $p)) as $r) {
					$punya[(int)$r['idkomponen']] = true;
					if (!isset($ids[(int)$r['idkomponen']])) {
						$b['tulis'][] = array('delete', 'sdm_hke_komponen', array(), array('kodept' => $pt, 'periodemulai' => $p, 'idkomponen' => (int)$r['idkomponen']));
					}
				}
				foreach ($ids as $id) {
					if (!isset($punya[$id])) {
						$b['tulis'][] = array('insert', 'sdm_hke_komponen', array('kodept' => $pt, 'periodemulai' => $p, 'idkomponen' => $id, 'updateby' => ups_user()));
					}
				}
			}
		}
	}
	ups_catat($ctx, 'HK', $b);
}

/* =====================================================================================
 * TAMPILAN PREVIEW
 * ===================================================================================== */
function ups_jumlah($ctx)
{
	$n = array('BARU' => 0, 'UBAH' => 0, 'SAMA' => 0, 'SALAH' => 0, 'LEWAT' => 0);
	foreach ($ctx['hasil'] as $h) {
		foreach ($n as $k => $x) {
			$n[$k] += $h[$k];
		}
	}
	return $n;
}

function ups_angka($v)
{
	if (is_int($v) or is_float($v)) {
		return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
	}
	return tup_h($v);
}

function ups_tampil($ctx)
{
	$n = ups_jumlah($ctx);
	$daftar = tup_jenis();
	$nama = array('BARU' => 'Baru', 'UBAH' => 'Diubah', 'SALAH' => 'Salah', 'LEWAT' => 'Tidak disimpan');
	if ($n['SALAH'] > 0) {
		$x = "<div class='upPesan upSalah'><b>" . $n['SALAH'] . " baris salah.</b> Lihat kolom Letak di Excel dan Keterangan merah di bawah, perbaiki di file, lalu Preview lagi. Belum ada data yang disimpan.</div>";
	} else if ($n['BARU'] + $n['UBAH'] == 0) {
		$x = "<div class='upPesan upInfo'><b>Tidak ada perubahan.</b> Isinya sama dengan di sistem, atau barisnya dilewati karena sudah ada.</div>";
	} else {
		$x = "<div class='upPesan upBenar'><b>Siap disimpan:</b> " . $n['BARU'] . " baris baru dan " . $n['UBAH'] . " baris diubah. Periksa dulu, lalu klik Simpan di bawah. Bila ternyata keliru setelah disimpan, bisa dibatalkan di tab Riwayat Upload.</div>";
	}
	$x .= "<table class=sortable cellspacing=1 cellpadding=4 border=0><thead><tr class=rowheader><td>Jenis Data</td><td align=center>Baru</td><td align=center>Diubah</td><td align=center>Sama</td><td align=center>Salah</td><td align=center>Tidak disimpan</td></tr></thead><tbody>";
	foreach ($ctx['hasil'] as $kode => $h) {
		$x .= "<tr class=rowcontent><td>" . tup_h($daftar[$kode]['nama']) . "</td>";
		foreach (array('BARU', 'UBAH', 'SAMA', 'SALAH', 'LEWAT') as $k) {
			$x .= "<td align=right" . ($k == 'SALAH' and $h[$k] > 0 ? " style='color:#C00000;font-weight:bold'" : '') . ">" . number_format($h[$k], 0, ',', '.') . "</td>";
		}
		$x .= "</tr>";
	}
	$x .= "</tbody></table>";
	if ($n['BARU'] + $n['UBAH'] + $n['SALAH'] + $n['LEWAT'] > 0) {
		$x .= "<div style='margin:10px 0 6px'>Tampilkan: <select id=upSaring onchange=uploadSaring() class=myinputtext><option value=''>Semua</option>";
		foreach ($nama as $k => $v) {
			if ($n[$k] > 0) {
				$x .= "<option value=" . $k . ">" . $v . " (" . $n[$k] . ")</option>";
			}
		}
		$x .= "</select></div>";
	}
	foreach ($ctx['hasil'] as $kode => $h) {
		if (count($h['baris']) == 0) {
			continue;
		}
		$urut = array('SALAH' => array(), 'LEWAT' => array(), 'BARU' => array(), 'UBAH' => array());
		foreach ($h['baris'] as $b) {
			$urut[$b['aksi']][] = $b;
		}
		$baris = array_merge($urut['SALAH'], $urut['LEWAT'], $urut['BARU'], $urut['UBAH']);
		$x .= "<div class=upJudul>" . tup_h($daftar[$kode]['nama']) . "</div><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><td width=150>Letak di Excel</td><td width=300>Data</td><td align=center width=90>Status</td><td>Sekarang &rarr; Menjadi</td><td>Keterangan</td></tr></thead><tbody>";
		foreach (array_slice($baris, 0, TUP_MAKS_TAMPIL) as $b) {
			$ket = array();
			foreach ($b['salah'] as $p) {
				$ket[] = "<span style='color:#C00000'>" . tup_h($p) . "</span>";
			}
			foreach ($b['perhatian'] as $p) {
				$ket[] = "<span style='color:#9C5700'>" . tup_h($p) . "</span>";
			}
			$letak = isset($b['sheet']) ? 'Sheet ' . $b['sheet'] : (isset($daftar[$kode]['sheet']) ? 'Sheet ' . $daftar[$kode]['sheet'] : 'File');
			$x .= "<tr class=rowcontent data-aksi=" . $b['aksi'] . "><td>" . tup_h($letak) . ($b['no'] > 0 ? '<br><b>baris ' . (int)$b['no'] . '</b>' : '') . "</td><td>" . tup_h($b['kunci']) . "</td><td align=center><span class='upTanda up" . $b['aksi'] . "'>" . $nama[$b['aksi']] . "</span></td><td>" . tur_teks_ubah($b['ubah'], $b['aksi']) . "</td><td>" . implode('<br>', $ket) . "</td></tr>";
		}
		$x .= "</tbody></table>";
		if (count($baris) > TUP_MAKS_TAMPIL) {
			$x .= "<small>Ditampilkan " . TUP_MAKS_TAMPIL . " dari " . number_format(count($baris), 0, ',', '.') . " baris, yang salah didahulukan. Semua baris tetap diproses.</small>";
		}
	}
	return array($n['SALAH'] > 0 ? $n['SALAH'] : ($n['BARU'] + $n['UBAH'] == 0 ? -1 : 0), $x);
}

/* =====================================================================================
 * PERIKSA FILE DATA AWAL (CSV/Excel biasa, judul di baris pertama)
 * ===================================================================================== */
function ups_olah_data(&$ctx, $berkas, $ext, $jenis)
{
	$daftar = tup_jenis();
	$kolom = $daftar[$jenis]['kolom'];
	$x = tup_baca_data($berkas, $ext, $jenis, 'auto', $nomor);
	if (count($x) < 2) {
		throw new TupException('File tidak berisi data. Baris pertama harus judul kolom, data mulai baris kedua.');
	}
	if ($jenis == 'PO') {
		tupo_olah($ctx, $x, $nomor);
		return;
	}
	foreach ($kolom as $i => $k) {
		if (!isset($x[0][$i]) or $x[0][$i] != $k[0]) {
			throw new TupException('Judul kolom ke-' . ($i + 1) . ' seharusnya "' . tup_judul($jenis, $k) . '"' . (isset($x[0][$i]) ? ', di file "' . $x[0][$i] . '"' : '') . '. Urutan kolom harus sama dengan template.');
		}
	}
	for ($i = count($kolom); $i < count($x[0]); $i++) {
		if ($x[0][$i] !== '') {
			throw new TupException('Kolom "' . $x[0][$i] . '" tidak ada di template. Hapus kolom itu.');
		}
	}
	if (isset($daftar[$jenis]['master'])) {
		tum_olah($ctx, $jenis, $x, $nomor);
		return;
	}
	$ctx['hasil'][$jenis] = array('BARU' => 0, 'UBAH' => 0, 'SAMA' => 0, 'SALAH' => 0, 'LEWAT' => 0, 'baris' => array());
	$master = array(
		'akun' => "select noakun from keu_5akun where length(noakun)=7", 'unit' => "select kodeorganisasi from organisasi where length(kodeorganisasi)=4", 'pt' => "select kodeorganisasi from organisasi where tipe='PT'",
		'gudang' => "select kodeorganisasi from organisasi where tipe like 'GUDANG%'", 'barang' => "select kodebarang from log_5masterbarang", 'supplier' => "select supplierid from log_5supplier", 'customer' => "select kodecustomer from pmn_4customer",
		'kegiatan' => "select kodekegiatan from setup_kegiatan", 'blok' => "select kodeorg from setup_blok", 'karyawanid' => "select karyawanid from datakaryawan", 'komponen' => "select id from sdm_ho_component", 'pajak' => "select inisial from sdm_5statuspajak",
		'nik' => "select nik from datakaryawan where nik<>''"
	);
	$sebut = array('akun' => 'Nomor akun', 'unit' => 'Kode unit', 'pt' => 'Kode PT', 'gudang' => 'Kode gudang', 'barang' => 'Kode barang', 'supplier' => 'Kode supplier', 'customer' => 'Kode customer', 'kegiatan' => 'Kode kegiatan', 'blok' => 'Kode blok', 'karyawanid' => 'ID karyawan', 'komponen' => 'ID komponen', 'pajak' => 'Status pajak', 'nik' => 'NIK');
	$isi = array();
	foreach ($kolom as $k) {
		$m = $k[1] == 'akun0' ? 'akun' : $k[1];
		if (isset($master[$m]) and !isset($isi[$m])) {
			$isi[$m] = array_count_values(array_map('strval', tup_query($master[$m])->fetchAll(PDO::FETCH_COLUMN)));
		}
	}
	# aturan yang sama dengan proses simpan PTKP: periode gaji tertua yang masih terbuka harus Januari
	$januari = array();
	if ($jenis == 'PTKP') {
		foreach (tup_ambil("select a.nik,a.lokasitugas,min(b.periode) as periode from datakaryawan a left join sdm_5periodegaji b on b.kodeorg=a.lokasitugas and b.sudahproses='0' where a.nik<>'' group by a.nik,a.lokasitugas") as $r) {
			$januari[$r['nik']] = $r;
		}
	}
	$tunggal = $sudah = $baris = array();
	$total = $mutlak = 0;
	for ($n = 1; $n < count($x); $n++) {
		$p = array();
		$r = array();
		foreach ($kolom as $i => $k) {
			$v = isset($x[$n][$i]) ? (string)$x[$n][$i] : '';
			$r[$k[0]] = $v;
			if ($v === '') {
				if ($k[2]) {
					$p[] = tup_judul($jenis, $k) . ' kosong.';
				}
				continue;
			}
			$m = $k[1] == 'akun0' ? 'akun' : $k[1];
			if ($k[1] == 'akun0' and $v === '0') {
				continue;
			}
			if (isset($isi[$m])) {
				if (!isset($isi[$m][$v])) {
					$p[] = $sebut[$m] . ' "' . $v . '" tidak terdaftar.';
				} else if ($m == 'nik' and $isi[$m][$v] > 1) {
					$p[] = 'NIK "' . $v . '" dipakai ' . $isi[$m][$v] . ' karyawan, isi lewat menu supaya tidak tertukar.';
				}
			} else if (($m == 'angka' or $m == 'angkaplus') and !is_numeric($v)) {
				$p[] = tup_judul($jenis, $k) . ' "' . $v . '" bukan angka.';
			} else if ($m == 'angkaplus' and $v <= 0) {
				$p[] = tup_judul($jenis, $k) . ' harus lebih dari 0.';
			} else if ($m == 'tanggal' and tup_tanggal($v) === false) {
				$p[] = tup_judul($jenis, $k) . ' "' . $v . '" harus berbentuk YYYY-MM-DD.';
			} else if (($m == 'periode' or $m == 'periode6') and tup_periode($v) === false) {
				$p[] = tup_judul($jenis, $k) . ' "' . $v . '" harus berbentuk ' . ($m == 'periode' ? 'YYYY-MM' : 'YYYYMM') . '.';
			}
		}
		$satu = $jenis == 'ACCBAL' ? array('kodeorg', 'periode') : ($jenis == 'JOURNAL' ? array('nojurnal', 'tanggal') : ($jenis == 'INV' ? array('kodeorg', 'periode', 'kodegudang') : array()));
		foreach ($satu as $k) {
			if (isset($tunggal[$k]) and $tunggal[$k] !== $r[$k]) {
				$p[] = tup_judul($jenis, array($k)) . ' berbeda dengan baris pertama, satu file hanya untuk satu ' . tup_judul($jenis, array($k)) . '.';
			} else {
				$tunggal[$k] = $r[$k];
			}
		}
		$kunci = array('ACCBAL' => 'noakun', 'INV' => 'kodebarang', 'PTKP' => 'nik');
		$u = isset($kunci[$jenis]) ? $r[$kunci[$jenis]] : ($jenis == 'GAPOK' ? $r['tahun'] . '|' . $r['nik'] . '|' . $r['idkomponen'] : '');
		if ($u !== '') {
			if (isset($sudah[$u])) {
				$p[] = 'Sama dengan baris ' . $sudah[$u] . '.';
			}
			$sudah[$u] = $nomor[$n];
		}
		if ($jenis == 'PTKP' and isset($januari[$r['nik']]) and substr((string)$januari[$r['nik']]['periode'], 5, 2) != '01') {
			$p[] = 'Periode gaji terbuka di ' . $januari[$r['nik']]['lokasitugas'] . ' ' . ($januari[$r['nik']]['periode'] == '' ? 'tidak ada' : $januari[$r['nik']]['periode']) . ', status pajak hanya bisa diubah di periode Januari.';
		}
		if ($jenis == 'JOURNAL' and is_numeric($r['jumlah'])) {
			$total += $r['jumlah'];
			$mutlak += abs($r['jumlah']);
		}
		$baris[] = array('r' => $r, 'b' => array('no' => $nomor[$n], 'kunci' => implode(' ', array_slice(array_filter($r, 'strlen'), 0, 3)), 'aksi' => 'BARU', 'ubah' => array(), 'salah' => $p, 'perhatian' => array(), 'tulis' => array(), 'kunciperiode' => array(), 'pt' => ''));
	}
	$umum = array(); # kesalahan yang bukan milik satu baris
	if ($jenis == 'JOURNAL') {
		if (count($x) < 3) {
			$umum[] = 'Jurnal minimal 2 baris.';
		}
		if (abs($total) > 100) {
			$umum[] = 'Debet dan kredit tidak seimbang, selisih ' . number_format($total, 2, ',', '.') . '.';
		}
		if (count(tup_ambil("select 1 from keu_jurnalht where nojurnal=? union all select 1 from keu_jurnaldt where nojurnal=? limit 1", array($tunggal['nojurnal'], $tunggal['nojurnal']))) > 0) {
			$umum[] = 'Nomor Jurnal ' . $tunggal['nojurnal'] . ' sudah ada di sistem. Jurnal yang sudah ada tidak bisa diganti dari sini.';
		}
	}
	if ($jenis == 'INV' and count(tup_ambil("select 1 from setup_periodeakuntansi where periode=? and kodeorg=? and tutupbuku=0", array($tunggal['periode'], $tunggal['kodegudang']))) == 0) {
		$umum[] = 'Periode ' . $tunggal['periode'] . ' gudang ' . $tunggal['kodegudang'] . ' belum dibuka atau sudah ditutup.';
	}
	foreach ($umum as $p) {
		ups_catat($ctx, $jenis, array('no' => 0, 'kunci' => 'Seluruh file', 'aksi' => '', 'salah' => array($p)));
	}
	$olah = 'ups_tulis_' . strtolower($jenis);
	$m = array('mutlak' => $mutlak, 'nourut' => array());
	foreach ($baris as $d) {
		$b = $d['b'];
		if (count($b['salah']) == 0) {
			$olah($ctx, $b, $d['r'], $m);
			tum_cek_panjang($b);
		}
		ups_catat($ctx, $jenis, $b);
	}
}

function ups_tulis_accbal($ctx, &$b, $r, &$m)
{
	$p = substr($r['periode'], 0, 4) . '-' . substr($r['periode'], 4, 2);
	$b['kunci'] = $r['kodeorg'] . ' ' . $r['periode'] . ' akun ' . $r['noakun'];
	$b['pt'] = tum_pt($r['kodeorg']);
	ups_cek_periode($ctx, $b, array(array('bukusesudah', $r['kodeorg'], $p)));
	if (!isset($m['ada'])) {
		$m['ada'] = array_flip(array_map('strval', tup_query("select noakun from keu_saldobulanan where kodeorg=? and periode=?", array($r['kodeorg'], $r['periode']))->fetchAll(PDO::FETCH_COLUMN)));
	}
	if (isset($m['ada'][$r['noakun']])) {
		$b['salah'][] = 'Saldo akun ini sudah ada di periode itu, tidak bisa diganti dari sini.';
	}
	$b['ubah'] = array(array('Saldo Awal (Rp)', '', (float)$r['saldo']));
	$b['tulis'][] = array('insert', 'keu_saldobulanan', array('kodeorg' => $r['kodeorg'], 'periode' => $r['periode'], 'noakun' => $r['noakun'], 'awal' . substr($r['periode'], 4, 2) => $r['saldo']));
}

function ups_tulis_journal($ctx, &$b, $r, &$m)
{
	$r['kurs'] = $r['kurs'] === '' ? '1' : $r['kurs'];
	$r['revisi'] = $r['revisi'] === '' ? '0' : $r['revisi'];
	if ($r['nourut'] === '') {
		$r['nourut'] = count($m['nourut']) > 0 ? max(array_keys($m['nourut'])) + 1 : 1;
	}
	if (isset($m['nourut'][(int)$r['nourut']])) {
		$b['salah'][] = 'Nomor Urut sama dengan baris ' . $m['nourut'][(int)$r['nourut']] . '.';
	}
	$m['nourut'][(int)$r['nourut']] = $b['no'];
	$b['kunci'] = $r['nojurnal'] . ' urut ' . $r['nourut'] . ' akun ' . $r['noakun'];
	$b['pt'] = tum_pt($r['kodeorg']);
	ups_cek_periode($ctx, $b, array(array('buku', $r['kodeorg'], substr($r['tanggal'], 0, 7))));
	$daftar = tup_jenis();
	foreach ($daftar['JOURNAL']['kolom'] as $k) {
		if ($r[$k[0]] !== '' and $k[0] != 'nojurnal') {
			$b['ubah'][] = array(tup_judul('JOURNAL', $k), '', $k[0] == 'jumlah' ? (float)$r[$k[0]] : (string)$r[$k[0]]);
		}
	}
	if (!isset($m['kepala'])) {
		$m['kepala'] = true;
		$b['tulis'][] = array('insert', 'keu_jurnalht', array('nojurnal' => $r['nojurnal'], 'kodejurnal' => 'Hist', 'tanggal' => $r['tanggal'], 'tanggalentry' => date('Y-m-d'), 'posting' => 1, 'totaldebet' => $m['mutlak'] / 2, 'totalkredit' => -$m['mutlak'] / 2, 'amountkoreksi' => '0', 'noreferensi' => $r['noreferensi'], 'autojurnal' => 1, 'matauang' => $r['matauang'], 'kurs' => $r['kurs'], 'revisi' => 0));
	}
	$b['tulis'][] = array('insert', 'keu_jurnaldt', $r);
}

function ups_tulis_inv($ctx, &$b, $r, &$m)
{
	$g = $r['kodegudang'];
	$b['kunci'] = $g . ' ' . $r['periode'] . ' barang ' . $r['kodebarang'];
	$b['pt'] = tum_pt($g);
	ups_cek_periode($ctx, $b, array(array('bukusesudah', $g, $r['periode'])));
	if (!isset($m['ada'])) {
		$m['ada'] = array_flip(array_map('strval', tup_query("select kodebarang from log_5saldobulanan where kodegudang=? and periode=? union select kodebarang from log_5masterbarangdt where kodegudang=?", array($g, $r['periode'], $g))->fetchAll(PDO::FETCH_COLUMN)));
	}
	if (isset($m['ada'][$r['kodebarang']])) {
		$b['salah'][] = 'Barang ini sudah punya stok atau saldo di gudang itu, tidak bisa diganti dari sini.';
	}
	$nilai = $r['saldoakhirqty'] * $r['hargarata'];
	$b['ubah'] = array(array('Jumlah Stok', '', (float)$r['saldoakhirqty']), array('Harga Rata-rata (Rp)', '', (float)$r['hargarata']), array('Nilai (Rp)', '', (float)$nilai));
	$kunci = array('kodeorg' => $r['kodeorg'], 'kodebarang' => $r['kodebarang'], 'kodegudang' => $g, 'lastuser' => 0);
	$b['tulis'][] = array('insert', 'log_5saldobulanan', $kunci + array('periode' => $r['periode'], 'saldoakhirqty' => $r['saldoakhirqty'], 'hargarata' => $r['hargarata'], 'nilaisaldoakhir' => $nilai, 'saldoawalqty' => $r['saldoakhirqty'], 'hargaratasaldoawal' => $r['hargarata'], 'nilaisaldoawal' => $nilai));
	$b['tulis'][] = array('insert', 'log_5masterbarangdt', $kunci + array('saldoqty' => $r['saldoakhirqty'], 'hargalastin' => $r['hargarata'], 'hargalastout' => $r['hargarata']));
}

function ups_tulis_gapok($ctx, &$b, $r, &$m)
{
	$k = tup_ambil("select karyawanid,namakaryawan,lokasitugas,tipekaryawan from datakaryawan where nik=?", array($r['nik']));
	$k = $k[0];
	if (!isset($m['komponen'])) {
		$m['komponen'] = array();
		foreach (tup_ambil("select id,name from sdm_ho_component") as $c) {
			$m['komponen'][$c['id']] = trim(tup_utf($c['name']));
		}
	}
	$b['kunci'] = $r['nik'] . ' ' . tup_utf($k['namakaryawan']) . ', ' . $m['komponen'][$r['idkomponen']] . ' ' . $r['tahun'];
	$b['pt'] = tum_pt($k['lokasitugas']);
	$ada = tup_ambil("select * from sdm_5gajipokok where tahun=? and karyawanid=? and idkomponen=?", array($r['tahun'], $k['karyawanid'], $r['idkomponen']));
	if (count($ada) == 1 and ups_sama($ada[0]['jumlah'], $r['jumlah'])) {
		return;
	}
	$b['aksi'] = count($ada) > 0 ? 'UBAH' : 'BARU';
	$b['ubah'] = array(array('Jumlah (Rp)', count($ada) > 0 ? (float)$ada[0]['jumlah'] : '', (float)$r['jumlah']));
	if (count($ada) > 1 and $ctx['cara'] == 'ubah') {
		$b['salah'][] = 'Komponen ini punya ' . count($ada) . ' baris di sistem, perbaiki lewat menu Gaji Pokok.';
	}
	ups_cek_periode($ctx, $b, array(array('gaji', $k['lokasitugas'], $r['tahun'], $k['tipekaryawan'] == '4' ? 'H' : 'B'), array('gajikary', $k['karyawanid'], $r['tahun'])));
	$isi = array('jumlah' => $r['jumlah'], 'updateby' => ups_user());
	$kunci = array('tahun' => $r['tahun'], 'karyawanid' => $k['karyawanid'], 'idkomponen' => $r['idkomponen']);
	if (count($ada) > 0) {
		$b['tulis'][] = array('update', 'sdm_5gajipokok', $isi, $kunci + array('kodeorg' => $ada[0]['kodeorg'], 'keterangan' => $ada[0]['keterangan']));
	} else {
		$b['tulis'][] = array('insert', 'sdm_5gajipokok', $isi + $kunci + array('kodeorg' => $k['lokasitugas']));
	}
}

function ups_tulis_ptkp($ctx, &$b, $r, &$m)
{
	$k = tup_ambil("select karyawanid,namakaryawan,lokasitugas,statuspajak,insstatuspajak,(select min(p.periode) from sdm_5periodegaji p where p.kodeorg=datakaryawan.lokasitugas and p.sudahproses=0) as periode from datakaryawan where nik=?", array($r['nik']));
	$k = $k[0];
	$b['kunci'] = $r['nik'] . ' ' . tup_utf($k['namakaryawan']);
	$b['pt'] = tum_pt($k['lokasitugas']);
	if ($k['statuspajak'] === $r['statuspajak'] and $k['insstatuspajak'] === $r['statuspajak']) {
		return;
	}
	$b['aksi'] = (string)$k['statuspajak'] === '' ? 'BARU' : 'UBAH';
	$b['ubah'] = array(array('Status Pajak', (string)$k['statuspajak'], $r['statuspajak']));
	ups_cek_periode($ctx, $b, array(array('gajikary', $k['karyawanid'], (string)$k['periode'])));
	$b['tulis'][] = array('update', 'datakaryawan', array('statuspajak' => $r['statuspajak'], 'insstatuspajak' => $r['statuspajak']), array('karyawanid' => $k['karyawanid']));
}

/* =====================================================================================
 * TEMPLATE
 * ===================================================================================== */
function ups_template($ctx, $kerja)
{
	$daftar = tup_jenis();
	$lembar = array();
	foreach ($kerja as $kode) {
		if ($kode == 'HK' or $kode == 'LEMBUR') {
			$lembar[] = $kode == 'HK' ? ups_tpl_hk($ctx) : ups_tpl_lembur($ctx);
		} else {
			$lembar[] = ups_tpl_tabel($ctx, $kode, false);
			$lembar[] = ups_tpl_tabel($ctx, $kode, true);
		}
	}
	$lingkup = $ctx['satu'] != '' ? $ctx['satu'] : 'PT ' . $ctx['pt'];
	$p = array(
		1 => array(array('Template Upload Setup ' . $lingkup, 'judul')),
		2 => array(array('Diunduh ' . date('d-m-Y H:i') . '. Upload lewat Administrator > Tools > Upload.', 'ket')),
		4 => array(array('Langkah', 'hkunci'), array('Yang dilakukan', 'hkunci')),
		5 => array(array('1', 'kunci'), array('Buka sheet datanya, lalu cari baris yang mau diisi.', 'catat')),
		6 => array(array('2', 'kunci'), array('Mengubah data yang sudah ada: pakai sheet tanpa tanda (Baru), isi kolom kuning yang berubah saja. Menambah data baru: pakai sheet bertanda (Baru), isi kode dan semua kolom kuning.', 'catat')),
		7 => array(array('3', 'kunci'), array('Simpan file, lalu pilih file ini di menu Upload.', 'catat')),
		8 => array(array('4', 'kunci'), array('Klik Preview. Baris yang salah ditunjukkan nomor baris dan alasannya.', 'catat')),
		9 => array(array('5', 'kunci'), array('Kalau sudah benar, klik Simpan. Sebelum itu tidak ada data yang berubah.', 'catat')),
		11 => array(array('Warna', 'hkunci'), array('Artinya', 'hkunci')),
		12 => array(array('Kuning', 'barut'), array('Diisi. Klik selnya untuk melihat petunjuk atau daftar pilihan.', 'catat')),
		13 => array(array('Abu-abu', 'lamat'), array('Nilai di sistem sekarang. Hanya untuk dibaca.', 'catat')),
		14 => array(array('Putih', 'kunci'), array('Kode dan nama data yang sudah ada. Jangan diubah. Kode data baru diisi di sheet (Baru).', 'catat')),
		16 => array(array('Isi sel', 'hkunci'), array('Hasilnya', 'hkunci')),
		17 => array(array('(kosong)', 'kunci'), array('Nilai tetap seperti sekarang.', 'catat')),
		18 => array(array('0', 'kunci'), array('Nilai diubah menjadi 0.', 'catat')),
		20 => array(array('Sheet', 'hkunci'), array('Menu di HISYS', 'hkunci'), array('Yang terjadi saat disimpan', 'hkunci'), array('Perhatikan', 'hkunci'))
	);
	$no = 21;
	foreach ($kerja as $kode) {
		$p[$no++] = array(array($daftar[$kode]['sheet'] . (($kode == 'HK' or $kode == 'LEMBUR') ? '' : ' dan ' . ups_sheet_baru($kode)), 'catat'), array($daftar[$kode]['menu'], 'catat'), array($daftar[$kode]['cara'], 'catat'), array(implode(' ', $daftar[$kode]['catatan']), 'catat'));
	}
	if (in_array('AREAL', $kerja, true)) {
		$t = ups_tabel('AREAL');
		$no++;
		$p[$no++] = array(array('Jenis Bibit yang terdaftar', 'tebal'));
		foreach (array_chunk($t['isi'][9][3], 6) as $x) {
			$p[$no++] = array(array(implode(', ', $x), 'biasa'));
		}
	}
	array_unshift($lembar, array('nama' => 'Petunjuk', 'baris' => $p, 'lebar' => array(24, 85, 95, 130)));
	$nama = count($kerja) > 1 ? 'Semua_Setup' : $daftar[$kerja[0]]['sheet'];
	tup_kirim_xlsx($lembar, 'Template_' . $nama . '_' . ($ctx['satu'] != '' ? $ctx['satu'] : $ctx['pt']) . '_' . date('Ymd') . '.xlsx');
}

# $lembarbaru: sheet Tambah Baru (kode + kolom isian saja), selain itu sheet Ubah Data (sekarang + diubah jadi)
function ups_tpl_tabel($ctx, $kode, $lembarbaru)
{
	$daftar = tup_jenis();
	$t = ups_tabel($kode);
	$nk = count($t['kunci']);
	$ni = count($t['isi']);
	$mulai = $lembarbaru ? $nk : $nk + $ni; # kolom isian pertama
	$akhirkol = $mulai + $ni;
	$wajib = array('AREAL' => array(3), 'BJR' => array(3), 'TRAKSI' => array(0, 1, 2, 4, 7, 8, 9), 'PANEN' => array(2, 5), 'MUAT' => array(1, 3, 5), 'TANDAN' => array(0, 2), 'ANGKUT' => array(2, 5, 6, 8), 'UMP' => array(0, 2));
	$kosongan = $lembarbaru ? $t['tambah'] : ($kode == 'BJR' ? 30 : 0);
	$b5 = $b6 = $lebar = array();
	foreach ($t['kunci'] as $i => $k) {
		$b5[] = array($i == 0 ? ($lembarbaru ? 'DATA BARU' : 'DATA SETUP') : '', 'hkunci');
		$b6[] = array($k[0], 'hkunci');
		$lebar[] = $k[1] + 2;
	}
	$kelompok = $lembarbaru ? array('DIISI' => 'hbaru') : array('SEKARANG DI SISTEM' => 'hlama', 'DIUBAH JADI (isi yang berubah saja)' => 'hbaru');
	foreach ($kelompok as $judul => $g) {
		foreach ($t['isi'] as $i => $f) {
			$b5[] = array($i == 0 ? $judul : '', $g);
			$b6[] = array($f[1], $g);
			$lebar[] = $f[4] + 2;
		}
	}
	$b5[] = array('KETERANGAN', 'hkunci');
	$b5[] = array('', 'hkunci');
	$b6[] = array('Diisi?', 'hkunci');
	$b6[] = array('Catatan', 'hkunci');
	$lebar[] = 10;
	$lebar[] = 40;
	$lingkup = $ctx['satu'] != '' ? $ctx['satu'] : 'PT ' . $ctx['pt'];
	if ($lembarbaru) {
		$ket3 = 'TAMBAH BARU: hanya untuk data yang belum ada di sistem. Kolom kode berwarna kuning wajib diisi, baris abu-abu CONTOH tidak ikut disimpan. Mengubah data yang sudah ada lewat sheet ' . $daftar[$kode]['sheet'] . '.';
	} else {
		$ket3 = 'UBAH DATA: setup per ' . date('d-m-Y') . '. Isi kolom kuning yang berubah saja. Data baru lewat sheet ' . ups_sheet_baru($kode) . '.';
	}
	$baris = array(1 => array(array($daftar[$kode]['nama'] . ($lembarbaru ? ' (Tambah Baru) ' : ' (Ubah Data) ') . $lingkup, 'judul')), 2 => array(array('Menu ' . $daftar[$kode]['menu'] . '. ' . $t['ket'], 'ket')), 3 => array(array($ket3, 'tebal')), 5 => $b5, 6 => $b6);
	$no = 7;
	$a = tup_huruf_kolom($mulai);
	$z = tup_huruf_kolom($akhirkol - 1);
	$isi = array();
	$contoh = null;
	foreach (ups_sekarang($ctx, $kode) as $d) {
		$ada = ups_sudah_ada($kode, $d);
		if ($contoh === null and $d['tampil'] and count($d['lama']) > 0) {
			$contoh = $d;
		}
		if ($lembarbaru ? ($d['kosong'] and !$ada) : $d['tampil']) {
			$isi[] = $d;
		}
	}
	if ($lembarbaru and $kosongan > 0 and $contoh !== null) {
		$x = array();
		foreach ($contoh['id'] as $v) {
			$x[] = array($v, 'lamat');
		}
		foreach ($t['isi'] as $f) {
			$v = ups_label($f, isset($contoh['lama'][$f[0]]) ? $contoh['lama'][$f[0]] : null);
			$x[] = array($v, is_float($v) ? 'lama' : 'lamat');
		}
		$x[] = array('', 'catat');
		$x[] = array('CONTOH, tidak ikut disimpan', 'catat');
		$baris[$no++] = $x;
	}
	if ($lembarbaru and count($isi) == 0 and $kosongan == 0) {
		$baris[$no++] = array(array($kode == 'AREAL' ? 'Semua blok di Struktur Organisasi sudah punya setup. Blok baru dibuat dulu di Struktur Organisasi, lalu unduh template lagi.' : 'Semua induk blok yang punya luas TM sudah punya basis. Induk blok baru muncul di sini setelah bloknya TM.', 'tebal'));
	}
	for ($i = 0; $i < $kosongan; $i++) {
		$isi[] = array('id' => array_fill(0, $nk, ''), 'lama' => array(), 'catatan' => '', 'kosongan' => true);
	}
	foreach ($isi as $d) {
		$x = array();
		foreach ($d['id'] as $i => $v) {
			$x[] = array($v, ((isset($d['kosongan']) or ($lembarbaru and $v === '')) and in_array($i, $wajib[$kode], true)) ? 'barut' : 'kunci');
		}
		if (!$lembarbaru) {
			foreach ($t['isi'] as $f) {
				$v = ups_label($f, isset($d['lama'][$f[0]]) ? $d['lama'][$f[0]] : null);
				$x[] = array($v, is_float($v) ? 'lama' : 'lamat');
			}
		}
		foreach ($t['isi'] as $f) {
			$x[] = array('', ($f[2] == 'periode' or $f[2] == 'tanggal' or $f[2] == 'pilih') ? 'barut' : 'baru');
		}
		$x[] = array('=IF(COUNTA(' . $a . $no . ':' . $z . $no . ')>0,"Ya","")', 'catat');
		$x[] = array(isset($d['kosongan']) ? ($lembarbaru ? '' : 'Blok lain: cukup isi Kode Blok') : $d['catatan'], 'catat');
		$baris[$no++] = $x;
	}
	$akhir = max(7, $no - 1);
	$pilihan = array();
	$tambah = function ($kol, $daftarisi) use (&$pilihan, $akhir) {
		if (count($daftarisi) > 0 and strlen(implode(',', $daftarisi)) <= 250) {
			$h = tup_huruf_kolom($kol);
			$pilihan[] = array($h . '7:' . $h . $akhir, $daftarisi);
		}
	};
	foreach ($t['isi'] as $i => $f) {
		$h = tup_huruf_kolom($mulai + $i);
		$daftarisi = ($f[2] == 'pilih' and strlen(implode(',', $f[3])) <= 250) ? array_values($f[3]) : array();
		$pilihan[] = array($h . '7:' . $h . $akhir, $daftarisi, $f[1], ups_bantuan($f, $lembarbaru));
	}
	if ($kode == 'TRAKSI') {
		$tambah(7, array('KERJA', 'LIBUR'));
		$tambah(8, array('PRESTASI', 'RIT', 'KMHM', 'KMHM/RIT', 'TETAP'));
		$tambah(9, array_values(ups_posisi()));
	}
	if ($kode == 'MUAT') {
		$tambah(3, array_map('strval', array_keys(ups_kegiatan_muat())));
		$tambah(5, array('KERJA', 'LIBUR', 'LIBUR NASIONAL'));
	}
	if ($kode == 'TANDAN') {
		$m = ups_master($ctx, 'TANDAN', array());
		$tambah(0, array_keys($m['kelas']));
	}
	if ($kode == 'UMP') {
		$tambah(0, array_map('strval', array_keys($ctx['unit'])));
	}
	if ($kode == 'ANGKUT') {
		$m = ups_master($ctx, 'ANGKUT', array());
		$tambah(5, array_map('strval', array_keys($m['pks'])));
		$tambah(6, array_map('strval', array_keys($m['vhc'])));
	}
	$g = array('A5:' . tup_huruf_kolom($nk - 1) . '5', tup_huruf_kolom($nk) . '5:' . tup_huruf_kolom($nk + $ni - 1) . '5', tup_huruf_kolom($akhirkol) . '5:' . tup_huruf_kolom($akhirkol + 1) . '5');
	if (!$lembarbaru) {
		$g[] = $a . '5:' . $z . '5';
	}
	$beku = array('AREAL' => 'E7', 'BJR' => 'E7', 'TRAKSI' => 'G7', 'PANEN' => 'D7', 'MUAT' => 'F7', 'TANDAN' => 'E7', 'ANGKUT' => 'D7', 'UMP' => 'D7');
	return array('nama' => $lembarbaru ? ups_sheet_baru($kode) : $daftar[$kode]['sheet'], 'baris' => $baris, 'lebar' => $lebar, 'beku' => $beku[$kode], 'saring' => 'A6:' . tup_huruf_kolom($akhirkol + 1) . $akhir, 'gabung' => $g, 'pilihan' => $pilihan, 'tinggi' => array(6 => 42));
}

# petunjuk singkat satu kolom kuning
function ups_bantuan($f, $lembarbaru = false)
{
	$contoh = array('pilih' => 'Pilih dari daftar.', 'periode' => 'Tulis tahun-bulan. Contoh: ' . date('Y-m') . '.', 'tanggal' => 'Tulis tahun-bulan-tanggal. Contoh: ' . date('Y-m-01') . '.', 'bulat' => 'Isi angka bulat.', 'angka' => 'Isi angka saja, tanpa Rp atau satuan.');
	return $contoh[$f[2]] . ($lembarbaru ? '' : ' Kosongkan bila tidak berubah.');
}

function ups_tpl_lembur($ctx)
{
	$lama = ups_lembur_sekarang($ctx);
	$jam = array();
	foreach ($lama as $u => $x) {
		foreach ($x as $y) {
			foreach ($y as $j => $v) {
				$jam[(string)$j] = (float)$j;
			}
		}
	}
	for ($i = 0.5; $i <= 22; $i += 0.5) {
		$jam[(string)$i] = $i;
	}
	asort($jam);
	$b5 = array(array('Jam Aktual', 'hkunci'));
	$b6 = array(array('', 'hkunci'));
	foreach (ups_hari_lembur() as $nama) {
		$b5[] = array(strtoupper($nama), 'hkunci');
		$b5[] = array('', 'hkunci');
		$b6[] = array('SEKARANG', 'hlama');
		$b6[] = array('JADI', 'hbaru');
	}
	$b5[] = array('Catatan', 'hkunci');
	$b6[] = array('', 'hkunci');
	$baris = array(
		1 => array(array('Lembur ' . ($ctx['satu'] != '' ? $ctx['satu'] : 'PT ' . $ctx['pt']), 'judul')),
		2 => array(array('Menu Setup > Absensi dan Penggajian > Lembur. Jam Aktual = jam yang dikerjakan, isian = jam yang dibayar setelah pengali.', 'ket')),
		3 => array(array('Berlaku untuk unit: ' . implode(', ', array_keys($ctx['unit'])) . '. Bila hanya untuk satu unit, pilih unitnya di menu Upload.', 'ket')),
		5 => $b5, 6 => $b6
	);
	$no = 7;
	foreach ($jam as $j) {
		$x = array(array($j, 'lama'));
		$catat = '';
		foreach (ups_hari_lembur() as $tipe => $nama) {
			$nilai = array();
			foreach ($ctx['unit'] as $u => $z) {
				$v = isset($lama[$u][$tipe][tup_angka_teks($j)]) ? tup_angka_teks($lama[$u][$tipe][tup_angka_teks($j)]) : '';
				$nilai[$v][] = $u;
			}
			if (count($nilai) == 1) {
				$x[] = array(key($nilai) === '' ? '' : (float)key($nilai), 'lama');
			} else {
				$x[] = array('beda', 'lama');
				$sebut = array();
				foreach ($nilai as $v => $u) {
					$sebut[] = ($v === '' ? 'kosong' : $v) . ' (' . implode(', ', $u) . ')';
				}
				$catat .= $nama . ': ' . implode('; ', $sebut) . '. ';
			}
			$x[] = array('', 'baru');
		}
		$x[] = array(trim($catat), 'catat');
		$baris[$no++] = $x;
	}
	return array('nama' => 'Lembur', 'baris' => $baris, 'lebar' => array(11, 12, 12, 12, 12, 12, 12, 12, 12, 50), 'beku' => 'B7', 'gabung' => array('B5:C5', 'D5:E5', 'F5:G5', 'H5:I5'));
}

function ups_tpl_hk($ctx)
{
	$pt = $ctx['pt'];
	$ada = array();
	foreach (tup_ambil("select * from sdm_hke_periode where kodept=?", array($pt)) as $r) {
		$ada[$r['periode']] = $r;
	}
	$kepala = array(array('Periode', 'hkunci'), array('Jumlah Hari', 'hkunci'), array('Hari Minggu menurut kalender', 'hkunci'), array('SEKARANG Minggu', 'hlama'), array('SEKARANG Libur', 'hlama'), array('SEKARANG HKE', 'hlama'), array('JADI Minggu', 'hbaru'), array('JADI Libur', 'hbaru'), array('JADI HKE (otomatis)', 'hkunci'), array('Catatan', 'hkunci'));
	$baris = array(
		1 => array(array('HK (Hari Kerja Efektif) PT ' . $pt, 'judul')),
		2 => array(array('Menu SDM > Setup > Hari Kerja Efektif. Upah harian karyawan Bulanan = dasar upah / HKE. Berlaku untuk satu PT.', 'ket')),
		3 => array(array('HKE dihitung sistem: jumlah hari dikurangi hari Minggu dan hari libur. Isi Minggu dan Libur saja.', 'ket')),
		4 => array(array('Periode yang payroll-nya sudah diproses, atau yang HKE-nya sudah dipakai transaksi, ditolak.', 'ket')),
		6 => array(array('A. HKE per periode', 'tebal')), 7 => $kepala
	);
	$no = 8;
	for ($i = 0; $i < 13; $i++) {
		$p = date('Y-m', strtotime(date('Y-m-01') . ' +' . $i . ' month'));
		$r = isset($ada[$p]) ? $ada[$p] : null;
		$baris[$no] = array(array($p, 'kunci'), array((int)date('t', strtotime($p . '-01')), 'lama'), array(ups_hari_minggu($p), 'lama'), array($r === null ? '' : (int)$r['minggu'], 'lama'), array($r === null ? '' : (int)$r['libur'], 'lama'), array($r === null ? '' : (int)$r['hke'], 'lama'), array('', 'baru'), array('', 'baru'),
			array('=IF(COUNT(G' . $no . ':H' . $no . ')=0,"",B' . $no . '-IF(G' . $no . '="",IF(D' . $no . '="",C' . $no . ',D' . $no . '),G' . $no . ')-IF(H' . $no . '="",N(E' . $no . '),H' . $no . '))', 'lama'), array($r === null ? 'Belum diisi di sistem' : $r['catatan'], 'catat'));
		$no++;
	}
	$no++;
	$baris[$no++] = array(array('B. Komponen dasar upah harian (karyawan Bulanan)', 'tebal'));
	$baris[$no++] = array(array('ID', 'hkunci'), array('Komponen', 'hkunci'), array('', 'hkunci'), array('SEKARANG', 'hlama'), array('JADI', 'hbaru'));
	list($mulai, $ids) = ups_komponen_berlaku($pt, '9999-12');
	$awal = $no;
	foreach (ups_komponen_basic() as $id => $nama) {
		$baris[$no++] = array(array($id, 'lama'), array($nama, 'kunci'), array('', 'kunci'), array(isset($ids[$id]) ? 'Ya' : 'Tidak', 'lamat'), array('', 'barut'));
	}
	$baris[$no] = array(array('', 'kunci'), array('Berlaku mulai periode (YYYY-MM)', 'kunci'), array('', 'kunci'), array($mulai, 'lamat'), array('', 'barut'));
	return array('nama' => 'HK', 'baris' => $baris, 'lebar' => array(11, 32, 16, 12, 12, 12, 12, 12, 14, 45), 'tinggi' => array(7 => 32), 'pilihan' => array(array('E' . $awal . ':E' . ($no - 1), array('Ya', 'Tidak'))));
}

function ups_template_data($jenis)
{
	$daftar = tup_jenis();
	$j = $daftar[$jenis];
	$judul = $lebar = $pilihan = array();
	$p = array(1 => array(array('Template ' . $j['nama'], 'judul')), 2 => array(array($j['ringkas'], 'ket')), 3 => array(array('Isi di sheet Data mulai baris 2. ' . $j['cara'], 'ket')), 4 => array(array(implode(' ', $j['catatan']), 'ket')),
		6 => array(array('Kolom', 'hkunci'), array('Wajib', 'hkunci'), array('Contoh', 'hkunci'), array('Keterangan', 'hkunci')));
	$no = 7;
	$daftarkode = $jenis == 'PO' ? tupo_daftar() : (isset($j['master']) ? tum_daftar($jenis) : array());
	$namakolom = array();
	foreach ($j['kolom'] as $k) {
		$namakolom[$k[0]] = tup_judul($jenis, $k);
	}
	$rentang = $kode = $lebarkode = array();
	foreach ($daftarkode as $k => $isi) { # sheet Daftar Kode, satu kolom per jenis kode
		$h = tup_huruf_kolom(count($lebarkode));
		$rentang[$k] = "'Daftar Kode'!$" . $h . "$2:$" . $h . "$" . (max(1, count($isi)) + 1);
		$kode[1][count($lebarkode)] = array($namakolom[$k], 'hkunci');
		foreach ($isi as $i => $v) {
			$kode[$i + 2][count($lebarkode)] = array($v, 'kunci');
		}
		$lebarkode[] = min(60, max(array_map('strlen', array_merge(array('Kelompok Supplier'), $isi))) + 2);
	}
	foreach ($j['kolom'] as $k) {
		$nama = tup_judul($jenis, $k);
		$h = tup_huruf_kolom(count($judul));
		$pilihan[] = array($h . '2:' . $h . '201', isset($rentang[$k[0]]) ? $rentang[$k[0]] : ($k[1] == 'pajak' ? array_column(tup_ambil("select inisial from sdm_5statuspajak order by inisial"), 'inisial') : array()), $nama, $k[4] . '.' . ($k[3] === '' ? '' : ' Contoh: ' . $k[3] . '.') . ($k[2] ? ($k[2] == 2 ? ' Wajib di baris pertama nomor PO.' : ' Wajib diisi.') : ' Boleh kosong.'));
		$judul[] = array($nama . ($k[2] ? ' *' : ''), $k[2] ? 'hbaru' : 'hlama');
		$lebar[] = max(14, strlen($nama) + 5);
		$p[$no++] = array(array($nama, 'kunci'), array($k[2] ? ($k[2] == 2 ? 'Baris pertama' : 'Ya') : '', 'kunci'), array($k[3], 'kunci'), array($k[4], 'catat'));
	}
	$p[$no + 1] = array(array('Judul kuning dengan tanda * wajib diisi. Klik sel di sheet Data untuk melihat petunjuk dan contohnya.', 'ket'));
	$sel = array();
	foreach ($j['kolom'] as $k) {
		$sel[] = array('', substr($k[1], 0, 5) == 'angka' ? 'biasa' : 'barut');
	}
	$data = array(1 => $judul);
	for ($i = 2; $i <= 201; $i++) {
		$data[$i] = $sel;
	}
	$lembar = array(array('nama' => 'Data', 'baris' => $data, 'lebar' => $lebar, 'beku' => $jenis == 'PO' ? 'B2' : 'A2', 'pilihan' => $pilihan), array('nama' => 'Petunjuk', 'baris' => $p, 'lebar' => array(26, 14, 28, 100)));
	if (count($kode) > 0) {
		$lembar[] = array('nama' => 'Daftar Kode', 'baris' => array_map(function ($b) {
			ksort($b);
			return $b;
		}, $kode), 'lebar' => $lebarkode, 'beku' => 'A2');
	}
	tup_kirim_xlsx($lembar, 'Template_' . $jenis . '.xlsx');
}
