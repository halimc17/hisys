<?php
/*
 * Upload Budget dari Excel (khusus PT PPP).
 * Template Kebun berisi satu sheet biaya per fase (lihat uxl_tab_fase()), Material, VRA, Alokasi_VRA, Biaya_Umum, Capex, Areal, Produksi,
 * susunannya mengikuti Excel RAT. Material dan VRA tidak diketik di sheet fase: rumusnya mengambil dari sheet Material dan Alokasi_VRA,
 * dan saat dibaca dihitung ulang dari kedua sheet itu. Sheet VRA disimpan seperti menu Budget Traksi (tipebudget TRK dan bgt_vhc_jam).
 * Template Pabrik: Biaya_Pabrik (per stasiun/mesin), Produksi_Olah, Biaya_Umum, Capex. Disimpan ke tabel yang sama dengan menu
 * Budget PKS (bgt_byypabrik.php, bgt_prdpabrik.php). Template HO dan RO sama: Biaya_Umum dan Capex.
 * Sebaran per bulan: Fisik, lalu %, lalu rata 12 bulan (uxl_bobot(), uxl_sebar()), sama dengan rumus di template (uxl_tpl_sebaran()).
 * Template lama dengan Kode Barang dan Kode Kendaraan di sheet fase tetap diterima.
 * Sheet biaya per fase digabung menjadi satu daftar 'Biaya_Kebun'. File lama dengan satu sheet Biaya_Kebun dan kolom Fase tetap diterima.
 * Sheet Kebutuhan_Bibit: pengadaan bibit (kebutuhan dikurangi bibit sendiri) disimpan sebagai material UXL_KODE_BIBIT,
 * jumlah = pokok pengadaan, volume = pokok kebutuhan total. Bibit sendiri = volume - jumlah.
 * Sheet Rangkuman dan Cek Alokasi VRA hanya hitungan di Excel, tidak dibaca.
 * Upload dilakukan per jenis (Kebun, HO, Pabrik, RO) karena tiap bagian dibuat orang yang berbeda.
 * Jenis = tipe unit di organisasi, jadi satu unit hanya milik satu jenis. Tiap jenis hanya membaca
 * sheet dan baris unit miliknya (lihat uxl_jenis()), baris unit jenis lain dilewati.
 * Sheet Biaya_Umum dulu bernama Umum_HO, nama lama tetap diterima.
 *   template: unduh template .xlsx sesuai jenis dan unit, dropdown diambil dari master data
 *   preview : baca + validasi + hitung pembagian, tanpa menulis ke tabel budget. Dashboard-nya dihitung dari tabel sementara.
 *   lihat   : dashboard data upload yang sudah tersimpan, satu tahun + unit
 *   tarik   : data yang sudah tersimpan ke Excel dalam bentuk template, satu unit atau semua unit satu jenis
 *   pdf     : dashboard yang sama dengan lihat ke PDF, satu unit atau semua unit satu jenis. lengkap=1 menambah rincian per kegiatan
 *   simpan  : baca ulang file yang sama, validasi ulang, lalu tulis dalam SATU transaksi
 *   daftar  : ringkasan data hasil upload per tahun + jenis + unit
 *   hapus   : hapus data hasil upload satu tahun + unit
 *   tutup   : tutup budget hasil upload satu tahun + unit
 *   ubahform, ubahhitung, ubahsimpan, ubahbarang, riwayat: ubah, tambah, atau hapus satu baris dari tampilan Lihat satu unit
 *             (Kebun, HO, RO), fungsinya di lib/bgtUbahBudget.php
 * Data milik menu ini ditandai UXL_TANDA di keterangan2 (bgt_budget, bgt_kapital) dan jenisbudget
 * (bgt_produksi_kebun). bgt_blok tidak punya kolom teks bebas, jadi pemiliknya dikenali dari
 * blok yang dipakai baris budget/produksi bertanda pada tahun yang sama, atau dari lastupdate yang
 * persis sama dengan baris bertanda unit itu (satu kali simpan memakai satu waktu). Begitu juga bgt_produksi_pks.
 */
ob_start(); # spasi dari file include tidak boleh ikut ke file template yang diunduh
require_once('master_validation.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
include_once('lib/zFunction.php');
require_once('lib/bgtRingkasanRat.php');
require_once('lib/bgtUbahBudget.php');
require_once('lib/bgtArealBudget.php');
require_once('lib/bgtFaseLama.php');

define('UXL_TANDA', 'UPLOADXLS');
define('UXL_PT', 'PPP');
define('UXL_INTI', 'PPPE');        # unit kebun inti, unit kebun lain adalah plasma
define('UXL_POLA_BARU', '/^' . UXL_PT . '[A-Z]\\d{3}NEW$/D'); # kode sementara kendaraan yang belum dibeli
define('UXL_KODE_TK', 'SDM-TK');   # kode budget untuk semua biaya Tenaga Kerja (TK), harus aktif di bgt_kode
define('UXL_KODE_BIBIT', 'M-909'); # kode budget bibit, M- dan 3 digit awal kode barang kelompok KECAMBAH DAN BIBIT
define('UXL_TOLERANSI', 12);      # selisih rupiah yang masih diterima, sama dengan kolom sebaran di bgt_budget_detail
define('UXL_MAKS_FILE', 10485760); # 10 MB

# kode kegiatan di Excel yang tidak ada di HISYS => kode kegiatan HISYS pengganti
$uxl_peta_kegiatan = array(
	'126160188' => '126140104' # Pengawasan TBM => MANDOR PERAWATAN (akun 1261401)
);

$method = checkPostGet('method', '');

switch ($method) {
	case 'template':
		uxl_siapkan();
		$tahun = uxl_param_tahun();
		$jenis = uxl_param_jenis();
		# terisi: sama dengan Tarik Excel, hanya nama filenya yang berbeda
		if (checkPostGet('terisi', '') === '1') {
			uxl_tarik_excel('Template_Budget_', '_terisi');
			break;
		}
		$cari = uxl_param_unit_jenis($jenis);
		uxl_template($jenis, checkPostGet('unit', '') == '' ? '' : $cari[0], $tahun, null, 'Template_Budget_', '_kosong');
		break;

	# unit yang sudah punya data, untuk pilihan Template terisi atau kosong: unit berisi####unit yang belum
	case 'cektemplate':
		$tahun = uxl_param_tahun();
		$jenis = uxl_param_jenis();
		$cari = uxl_param_unit_jenis($jenis);
		$ada = uxl_unit_berisi($tahun, $cari);
		echo 'OK####' . implode(', ', $ada) . '####' . implode(', ', array_diff($cari, $ada));
		break;

	case 'preview':
		uxl_siapkan();
		$tahun = uxl_param_tahun();
		$jenis = uxl_param_jenis();
		$berkas = uxl_berkas();
		$ctx = uxl_olah($berkas, $jenis, $tahun);
		$ctx['ringkas'] = uxl_hasil_budget($ctx, null);
		echo 'OK####' . $ctx['jmlerror'] . '####' . uxl_sidik($berkas, $jenis, $tahun) . '####' . uxl_tampil($ctx);
		break;

	case 'lihat':
		uxl_siapkan();
		list($tahun, $jenis, $unit, $pilih) = uxl_param_tarik();
		try {
			$syarat = uxl_syarat_dasbor();
			# Lihat hanya untuk melihat. Menambah, mengubah, dan menghapus baris lewat Rincian unit di halaman (case rincian).
			echo 'OK####' . uxl_dasbor($tahun, $jenis, $unit, $syarat, uxl_catatan_dasbor($tahun, $jenis, $unit, $syarat), false, $pilih != '' and $jenis != 'PABRIK');
		} catch (Exception $e) {
			exit('Error : ' . uxl_pesan($e));
		}
		break;

	case 'rincian':
		uxl_siapkan();
		list($tahun, $unit) = uxl_param_unit();
		try {
			echo 'OK####' . uxl_rincian_unit((int)$tahun, uxl_param_jenis(), $unit);
		} catch (Exception $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		break;

	case 'kodebaru':
		uxl_siapkan();
		list($tahun, $unit) = uxl_param_unit();
		try {
			echo 'OK####' . json_encode(uxl_kode_baru((int)$tahun, uxl_param_jenis(), $unit));
		} catch (Exception $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		break;

	case 'rinciantab':
		uxl_siapkan();
		list($tahun, $unit) = uxl_param_unit();
		try {
			echo 'OK####' . uxl_rincian_tab((int)$tahun, uxl_param_jenis(), $unit, checkPostGet('tab', ''));
		} catch (Exception $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		break;

	case 'tarik':
		uxl_siapkan();
		uxl_tarik_excel('Budget_', '');
		break;

	case 'excelringkas':
		uxl_siapkan();
		list($tahun, $jenis, $unit) = uxl_param_tarik();
		try {
			uxl_excel_ringkas($tahun, $jenis, $unit);
		} catch (Exception $e) {
			exit('Error : ' . uxl_pesan($e));
		}
		break;

	case 'pdf':
		uxl_siapkan();
		list($tahun, $jenis, $unit) = uxl_param_tarik();
		try {
			uxl_pdf($tahun, $jenis, $unit, checkPostGet('lengkap', '') === '1');
		} catch (Exception $e) {
			exit('Error : ' . uxl_pesan($e));
		}
		break;

	case 'simpan':
		uxl_siapkan();
		$tahun = uxl_param_tahun();
		$jenis = uxl_param_jenis();
		$berkas = uxl_berkas();
		$sidik = checkPostGet('sidik', '');
		if (!is_string($sidik) or $sidik == '' or $sidik !== uxl_sidik($berkas, $jenis, $tahun)) {
			exit('Warning : File, jenis, atau tahun berbeda dengan yang di-preview. Silakan klik Preview lagi.');
		}
		$ctx = uxl_olah($berkas, $jenis, $tahun);
		if ($ctx['jmlerror'] > 0) {
			exit('Warning : Masih ada ' . $ctx['jmlerror'] . ' kesalahan pada file. Silakan klik Preview untuk melihatnya.');
		}
		try {
			$owlPDO->beginTransaction();
			$hasil = uxl_simpan($ctx);
			$owlPDO->commit();
		} catch (Exception $e) {
			if ($owlPDO->inTransaction()) {
				$owlPDO->rollBack();
			}
			exit('Error : Data tidak disimpan. ' . uxl_pesan($e));
		}
		$daftarjenis = uxl_jenis();
		echo 'OK####Budget ' . $daftarjenis[$jenis]['nama'] . ' tersimpan: ' . number_format($hasil['budget']) . ' baris budget, ' . number_format($hasil['kapital']) . ' baris capex, '
			. ($jenis == 'KEBUN' ? number_format($hasil['blok']) . ' blok areal, ' . number_format($hasil['produksi']) . ' blok produksi.'
			: ($jenis == 'PABRIK' ? number_format($hasil['olah']) . ' sumber TBS olah.' : 'lihat rinciannya lewat tombol Lihat di daftar.'));
		break;

	case 'daftar':
		echo 'OK####' . uxl_daftar();
		break;

	case 'hapus':
		list($tahun, $unit) = uxl_param_unit();
		try {
			$owlPDO->beginTransaction();
			$tutup = uxl_sudah_tutup($tahun, array($unit));
			if (count($tutup) > 0) {
				throw new UxlException('Budget ' . $tahun . ' unit ' . $unit . ' sudah ditutup (' . implode(', ', $tutup) . ').');
			}
			$jml = uxl_hapus_data($tahun, array($unit));
			$owlPDO->commit();
		} catch (Exception $e) {
			if ($owlPDO->inTransaction()) {
				$owlPDO->rollBack();
			}
			exit('Error : ' . uxl_pesan($e));
		}
		echo 'OK####Data upload ' . $tahun . ' unit ' . $unit . ' dihapus (' . number_format($jml) . ' baris).';
		break;

	case 'tutup':
		list($tahun, $unit) = uxl_param_unit();
		if (!uxl_boleh_tutup()) {
			exit('Warning : Jabatan anda tidak terdaftar untuk menutup budget.');
		}
		try {
			$owlPDO->beginTransaction();
			$jml = uxl_tutup($tahun, $unit);
			# tabel riwayat versi lama belum punya aksi TUTUP: tutup tetap jalan seperti sebelumnya, hanya tidak tercatat
			if (uxl_status_ada_log()) {
				uxl_status_catat($tahun, $unit, 'TUTUP', $jml, '');
			}
			$owlPDO->commit();
		} catch (Exception $e) {
			if ($owlPDO->inTransaction()) {
				$owlPDO->rollBack();
			}
			exit('Error : ' . uxl_pesan($e));
		}
		echo 'OK####Budget upload ' . $tahun . ' unit ' . $unit . ' sudah ditutup.';
		break;

	# membalik Tutup untuk satu unit; haknya sama dengan Tutup (setup_posting budget) dan alasannya wajib dicatat di Riwayat
	case 'buka':
		list($tahun, $unit) = uxl_param_unit();
		if (!uxl_boleh_tutup()) {
			exit('Warning : Jabatan anda tidak terdaftar untuk membuka kembali budget.');
		}
		try {
			$alasan = uxl_ubah_teks(checkPostGet('alasan', ''), 'Alasan', 200);
		} catch (UxlException $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		if (mb_strlen($alasan, 'UTF-8') < 5) {
			exit('Warning : Alasan buka kembali wajib diisi (minimal 5 huruf).');
		}
		if (!uxl_status_ada_log()) {
			exit('Warning : Tabel riwayat bgt_upload_log belum versi terbaru (aksi TUTUP/BUKA). Minta tim IT menambahkannya dulu, supaya alasan buka kembali tercatat.');
		}
		try {
			$owlPDO->beginTransaction();
			$jml = uxl_buka($tahun, $unit);
			uxl_status_catat($tahun, $unit, 'BUKA', $jml, $alasan);
			$owlPDO->commit();
		} catch (Exception $e) {
			if ($owlPDO->inTransaction()) {
				$owlPDO->rollBack();
			}
			exit('Error : ' . uxl_pesan($e));
		}
		echo 'OK####Budget upload ' . $tahun . ' unit ' . $unit . ' dibuka kembali (' . number_format($jml) . ' baris). Alasannya tercatat di Riwayat.';
		break;

	case 'ubahform':
		uxl_siapkan();
		$p = uxl_ubah_param();
		try {
			echo 'OK####' . json_encode($p['bagian'] == 'VRA' ? uxl_ganti_form($p) : ($p['bagian'] == 'REQ' ? uxl_req_form($p) : ($p['bagian'] == 'REQAKUN' ? uxl_reqakun_form($p) : uxl_ubah_form($p))));
		} catch (Exception $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		break;

	case 'ubahbarang':
		$p = uxl_ubah_param();
		try {
			echo json_encode(array('results' => uxl_ubah_barang($p, checkPostGet('cari', ''))));
		} catch (Exception $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		break;

	# ubahhitung menjalankan penyimpanan yang sama lalu dibatalkan, supaya total yang disetujui user pasti sama dengan yang tersimpan
	case 'ubahhitung':
	case 'ubahsimpan':
		uxl_siapkan();
		$p = uxl_ubah_param();
		try {
			$owlPDO->beginTransaction();
			$hasil = $p['bagian'] == 'VRA' ? uxl_ganti_jalan($p) : ($p['bagian'] == 'REQ' ? uxl_req_ganti_jalan($p) : ($p['bagian'] == 'REQAKUN' ? uxl_reqakun_jalan($p) : uxl_ubah_jalan($p)));
			if ($method == 'ubahsimpan') {
				$owlPDO->commit();
			} else {
				$owlPDO->rollBack();
			}
		} catch (Exception $e) {
			if ($owlPDO->inTransaction()) {
				$owlPDO->rollBack();
			}
			exit('Warning : ' . uxl_pesan($e));
		}
		if ($p['bagian'] == 'VRA') {
			echo 'OK####' . ($method == 'ubahsimpan' ? 'Kode ' . $p['kode'] . ' sudah diganti menjadi ' . $hasil['baru'] . '.' : uxl_ganti_html($p, $hasil));
			break;
		}
		if ($p['bagian'] == 'REQ') {
			echo 'OK####' . ($method == 'ubahsimpan' ? 'Kegiatan ' . $p['kode'] . ' sudah diganti menjadi ' . checkPostGet('kodebaru', '') . '.' : uxl_req_ganti_html($p, $hasil));
			break;
		}
		if ($p['bagian'] == 'REQAKUN') {
			echo 'OK####' . ($method == 'ubahsimpan' ? 'Akun ' . $p['kode'] . ' sudah diganti menjadi ' . checkPostGet('kodebaru', '') . '.' : uxl_reqakun_html($p, $hasil));
			break;
		}
		echo 'OK####' . ($method == 'ubahsimpan' ? 'Perubahan tersimpan. Total baris: Rp ' . uxl_n(array_sum($hasil[0])) . ' menjadi Rp ' . uxl_n(array_sum($hasil[1])) . '.' : uxl_ubah_html($p, $hasil));
		break;

	# form Areal Kebun di Rincian unit. arealhitung menyimpan lalu dibatalkan, supaya dampak yang dilihat user sama dengan yang tersimpan.
	case 'arealform':
		uxl_siapkan();
		list($tahun, $unit) = uxl_param_unit();
		if (uxl_param_jenis() != 'KEBUN') {
			exit('Warning : Areal hanya untuk budget Kebun.');
		}
		try {
			echo 'OK####' . json_encode(uxl_areal_form((int)$tahun, $unit, checkPostGet('ulang', '') == '1'));
		} catch (Exception $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		break;

	case 'arealhitung':
	case 'arealsimpan':
		uxl_siapkan();
		list($tahun, $unit) = uxl_param_unit();
		if (uxl_param_jenis() != 'KEBUN') {
			exit('Warning : Areal hanya untuk budget Kebun.');
		}
		$isian = json_decode((string)checkPostGet('isi', ''), true);
		try {
			$alasan = uxl_ubah_teks(checkPostGet('alasan', ''), 'Alasan', 200);
			$owlPDO->beginTransaction();
			$hasil = uxl_areal_jalan((int)$tahun, $unit, $isian, $alasan);
			if ($method == 'arealsimpan') {
				$owlPDO->commit();
			} else {
				$owlPDO->rollBack();
			}
		} catch (Exception $e) {
			if ($owlPDO->inTransaction()) {
				$owlPDO->rollBack();
			}
			exit('Warning : ' . uxl_pesan($e));
		}
		echo 'OK####' . ($method == 'arealsimpan' ? 'Areal ' . $tahun . ' unit ' . $unit . ' tersimpan.' : uxl_areal_html($hasil));
		break;

	case 'riwayat':
		list($tahun, $unit) = uxl_param_unit();
		try {
			echo 'OK####' . uxl_ubah_riwayat((int)$tahun, $unit);
		} catch (Exception $e) {
			exit('Warning : ' . uxl_pesan($e));
		}
		break;

	default:
		exit('Warning : Perintah tidak dikenal.');
}

# kesalahan yang pesannya boleh dibaca user; pesan database tidak ditampilkan mentah
class UxlException extends Exception
{
}

function uxl_pesan($e)
{
	if ($e instanceof UxlException) {
		return $e->getMessage();
	}
	error_log('bgt_slave_uploadexcel: ' . $e->getMessage());
	return 'Terjadi kesalahan database, silakan hubungi tim IT.';
}

function uxl_siapkan()
{
	@set_time_limit(900);
	@ini_set('memory_limit', '512M');
}

function uxl_query($sql, $isi = array())
{
	global $owlPDO;
	$st = $owlPDO->prepare($sql);
	$st->execute(array_values($isi));
	return $st;
}

function uxl_ambil($sql, $isi = array())
{
	return uxl_query($sql, $isi)->fetchAll(PDO::FETCH_ASSOC);
}

function uxl_tanya($jumlah)
{
	return implode(',', array_fill(0, $jumlah, '?'));
}

function uxl_h($teks)
{
	return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

# nama/keterangan dari database berkodifikasi latin1, isi Excel utf-8
function uxl_db($teks)
{
	$hasil = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string)$teks);
	return $hasil === false ? preg_replace('/[^\x20-\x7E]/', '', (string)$teks) : $hasil;
}

# kebalikan uxl_db(): teks latin1 dari database ke utf-8
function uxl_utf($teks)
{
	return preg_match('//u', (string)$teks) ? (string)$teks : iconv('ISO-8859-1', 'UTF-8', (string)$teks);
}

function uxl_angka_db($angka, $desimal = 2)
{
	return number_format($angka, $desimal, '.', '');
}

function uxl_unit_user()
{
	static $unit = null;
	if ($unit === null) {
		$unit = array();
		$milik = getOrgDetail(1);
		if (is_array($milik)) {
			$kode = array_keys($milik);
			if (count($kode) > 0) {
				# hanya unit di bawah PT PPP
				foreach (uxl_ambil("select kodeorganisasi, tipe from organisasi where induk=? and length(kodeorganisasi)=4 and kodeorganisasi in (" . uxl_tanya(count($kode)) . ")", array_merge(array(UXL_PT), $kode)) as $bar) {
					$unit[$bar['kodeorganisasi']] = $bar['tipe'];
				}
			}
		}
	}
	return $unit;
}

# jenis upload; kuncinya sama dengan organisasi.tipe. 'tipe' = bgt_budget.tipebudget untuk biaya umum.
# RO sama dengan HO. Pabrik mengikuti menu Budget PKS yang sudah ada.
# Daftar kunci dan nama dipakai juga di dropdown bgt_uploadexcel.php.
# 'akun' = awalan akun yang ditaruh paling atas di dropdown No Akun sheet Biaya_Umum pada template.
function uxl_jenis()
{
	return array(
		'KEBUN' => array('nama' => 'Kebun', 'tipe' => 'ESTATE', 'sheet' => array('Biaya_Kebun', 'Biaya_Umum', 'Capex', 'Areal', 'Produksi'), 'akun' => array('7')),
		'HOLDING' => array('nama' => 'HO', 'tipe' => 'HOLDING', 'sheet' => array('Biaya_Umum', 'Capex'), 'akun' => array('82')),
		'PABRIK' => array('nama' => 'Pabrik', 'tipe' => 'MILL', 'sheet' => array('Biaya_Pabrik', 'Produksi_Olah', 'Biaya_Umum', 'Capex'), 'akun' => array('63104', '63105', '63106', '63107', '63202', '7'),
			'akunpabrik' => array('63101', '63102', '63103', '63201')),
		'KANWIL' => array('nama' => 'RO', 'tipe' => 'KANWIL', 'sheet' => array('Biaya_Umum', 'Capex'), 'akun' => array('82'))
	);
}

# sheet biaya kebun di template => fase, susunannya mengikuti Excel RAT: Inti dan Plasma terpisah
function uxl_tab_fase()
{
	return array('PNN Inti' => 'PNN', 'TM Inti' => 'TM', 'TBM Inti' => 'TBM', 'LC-TB Inti' => 'LC-TB', 'Bibitan Inti' => 'BBT',
		'PNN Pls' => 'PNN', 'TM Pls' => 'TM', 'TBM Pls' => 'TBM', 'LC-TB Pls' => 'LC-TB');
}

function uxl_tab_plasma($tab)
{
	return substr($tab, -4) == ' Pls';
}

# nama sheet sebenarnya di Excel untuk satu jenis. $milik diisi saat membuat template: sheet Inti atau Plasma
# hanya dibuat bila unitnya termasuk yang dipilih.
function uxl_sheet_excel($jenis, $milik = null)
{
	$daftar = uxl_jenis();
	$hasil = array();
	foreach ($daftar[$jenis]['sheet'] as $nama) {
		if ($nama != 'Biaya_Kebun') {
			$hasil[] = $nama;
			continue;
		}
		foreach (array_keys(uxl_tab_fase()) as $t) {
			if ($milik === null or (uxl_tab_plasma($t) ? count(array_diff($milik, array(UXL_INTI))) > 0 : in_array(UXL_INTI, $milik))) {
				$hasil[] = $t;
			}
		}
	}
	return $hasil;
}

function uxl_param_jenis()
{
	$jenis = checkPostGet('jenis', '');
	$daftar = uxl_jenis();
	if (!is_string($jenis) or !isset($daftar[$jenis])) {
		exit('Warning : Jenis budget belum dipilih.');
	}
	if (!in_array($jenis, uxl_unit_user())) {
		exit('Warning : Anda tidak punya akses ke unit ' . $daftar[$jenis]['nama'] . ' ' . UXL_PT . '.');
	}
	return $jenis;
}

function uxl_param_tahun()
{
	$tahun = checkPostGet('tahun', '');
	if (!is_string($tahun) or !preg_match('/^20\d\d$/D', $tahun)) {
		exit('Warning : Tahun budget harus 4 angka, contoh: ' . (date('Y') + 1) . '.');
	}
	return $tahun;
}

# sidik file + jenis + tahun, supaya Simpan tidak bisa memakai pilihan yang berbeda dengan Preview
function uxl_sidik($berkas, $jenis, $tahun)
{
	return md5(md5_file($berkas) . '|' . $jenis . '|' . $tahun);
}

function uxl_param_unit()
{
	$tahun = uxl_param_tahun();
	$unit = checkPostGet('unit', '');
	$jenis = uxl_param_jenis();
	$milik = uxl_unit_user();
	if (!is_string($unit) or !isset($milik[$unit])) {
		exit('Warning : Unit tidak termasuk akses anda.');
	}
	if ($milik[$unit] != $jenis) {
		exit('Warning : Unit ' . $unit . ' tidak sesuai dengan jenis budget.');
	}
	return array($tahun, $unit);
}

function uxl_boleh_tutup()
{
	$jabatan = isset($_SESSION['empl']['jabatan']) ? $_SESSION['empl']['jabatan'] : '';
	return $jabatan != '' and in_array($jabatan, getPostingJabatan('budget'));
}

function uxl_berkas()
{
	if (!isset($_FILES['file']) or !is_string($_FILES['file']['tmp_name']) or $_FILES['file']['error'] != 0) {
		exit('Warning : File belum dipilih atau gagal diunggah.');
	}
	if (strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION)) != 'xlsx') {
		exit('Warning : Format file harus .xlsx');
	}
	if ($_FILES['file']['size'] <= 0 or $_FILES['file']['size'] > UXL_MAKS_FILE) {
		exit('Warning : Ukuran file maksimal 10 MB.');
	}
	if (!is_uploaded_file($_FILES['file']['tmp_name'])) {
		exit('Warning : File tidak valid.');
	}
	return $_FILES['file']['tmp_name'];
}

/* =====================================================================================
 * BACA EXCEL
 * PHPExcel bawaan tidak dipakai: ia membaca kosong file yang alamat sheet-nya absolut
 * (/xl/worksheets/..., termasuk template menu ini), jadi dibaca langsung dari isi .xlsx.
 * ===================================================================================== */
function uxl_xml($zip, $nama, $wajib = true)
{
	$isi = false;
	$info = $zip->statName($nama);
	if ($info !== false) {
		if ($info['size'] > 62914560) {
			exit('Warning : Isi file terlalu besar.');
		}
		$isi = $zip->getFromName($nama);
	}
	if ($isi === false) {
		if ($wajib) {
			exit('Warning : File Excel rusak atau bukan .xlsx asli.');
		}
		return null;
	}
	# .xlsx asli tidak pernah memakai DOCTYPE
	if (stripos($isi, '<!DOCTYPE') !== false) {
		exit('Warning : File Excel tidak bisa dibaca.');
	}
	$lama = libxml_use_internal_errors(true);
	$xml = simplexml_load_string($isi, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
	libxml_clear_errors();
	libxml_use_internal_errors($lama);
	if ($xml === false) {
		exit('Warning : File Excel tidak bisa dibaca.');
	}
	return $xml;
}

function uxl_teks_si($si)
{
	if (isset($si->t)) {
		return (string)$si->t;
	}
	$teks = '';
	if (!isset($si->r)) {
		return $teks;
	}
	foreach ($si->r as $r) {
		$teks .= (string)$r->t;
	}
	return $teks;
}

# hasil: [nama sheet => [nomor baris => [indeks kolom => nilai]]], $semua diisi nama semua sheet di file
function uxl_baca_xlsx($berkas, $perlu, &$semua)
{
	$semua = array();
	if (!class_exists('ZipArchive')) {
		exit('Warning : Ekstensi zip PHP belum aktif di server.');
	}
	$zip = new ZipArchive();
	if ($zip->open($berkas) !== true) {
		exit('Warning : File Excel tidak bisa dibuka.');
	}
	$teks = array();
	$ss = uxl_xml($zip, 'xl/sharedStrings.xml', false);
	if ($ss !== null) {
		foreach ($ss->si as $si) {
			$teks[] = uxl_teks_si($si);
		}
	}
	$alamat = array();
	foreach (uxl_xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $r) {
		$t = str_replace('\\', '/', (string)$r['Target']);
		$alamat[(string)$r['Id']] = substr($t, 0, 1) == '/' ? ltrim($t, '/') : 'xl/' . $t;
	}
	$hasil = array();
	foreach (uxl_xml($zip, 'xl/workbook.xml')->sheets->sheet as $s) {
		$nama = trim((string)$s['name']);
		$atr = $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
		$id = (string)$atr['id'];
		if ($nama == 'Umum_HO') {
			$nama = 'Biaya_Umum'; # nama sheet di template lama
		}
		if (in_array($nama, $semua)) {
			exit('Warning : Sheet ' . uxl_h($nama) . ' ada lebih dari satu (Umum_HO adalah nama lama Biaya_Umum). Sisakan satu saja.');
		}
		$semua[] = $nama;
		if (!in_array($nama, $perlu) or !isset($alamat[$id])) {
			continue;
		}
		$hasil[$nama] = array();
		$no = 0;
		foreach (uxl_xml($zip, $alamat[$id])->sheetData->row as $row) {
			$no = isset($row['r']) ? (int)$row['r'] : $no + 1;
			$kolom = -1;
			$baris = array();
			foreach ($row->c as $c) {
				$kolom++;
				if (isset($c['r']) and preg_match('/^([A-Z]+)/', (string)$c['r'], $m)) {
					$kolom = 0;
					for ($i = 0; $i < strlen($m[1]); $i++) {
						$kolom = $kolom * 26 + ord(substr($m[1], $i, 1)) - 64;
					}
					$kolom--;
				}
				$tipe = (string)$c['t'];
				if ($tipe == 'inlineStr') {
					$nilai = uxl_teks_si($c->is);
				} else if (!isset($c->v)) {
					continue;
				} else if ($tipe == 's') {
					$nilai = isset($teks[(int)$c->v]) ? $teks[(int)$c->v] : '';
				} else {
					$nilai = (string)$c->v;
				}
				$nilai = trim($nilai);
				if ($nilai !== '') {
					$baris[$kolom] = $nilai;
				}
			}
			if (count($baris) > 0) {
				$hasil[$nama][$no] = $baris;
			}
		}
	}
	$zip->close();
	return $hasil;
}

# judul kolom disamakan: huruf kecil, tanpa isi kurung, tanpa tahun di belakang, lalu istilah Excel RAT disamakan dengan nama kolom di menu ini
function uxl_judul($teks)
{
	static $istilah = array(
		'no activity' => 'kode kegiatan', 'pekerjaan' => 'nama kegiatan', 'sat' => 'satuan', 'rot' => 'rotasi', 'fisik dikerjakan' => 'fisik', 'biaya' => 'total', 'total biaya' => 'total',
		'activity no' => 'no akun', 'nama activity' => 'nama akun', 'tenaga kerja' => 'tk', 'jasa kontrak' => 'kontrak',
		'nama item capital' => 'nama item', 'sat item' => 'satuan', 'qty item' => 'qty', 'harga sat' => 'harga satuan', 'renc tb' => 'ha rencana tb',
		'total hm, km' => 'hm', 'lain - lain' => 'lain', 'kode alat' => 'kode kendaraan', 'nama kendaraan' => 'nama kendaraan', 'kode material' => 'jenis material'
	);
	$teks = strtolower(preg_replace('/\([^)]*\)/', '', $teks));
	$teks = trim(preg_replace('/\s+/', ' ', $teks));
	$teks = preg_replace('/ 20\d\d$/', '', $teks);
	return isset($istilah[$teks]) ? $istilah[$teks] : $teks;
}

function uxl_bulan()
{
	return array('jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des');
}

# 'opsional' = kolom yang boleh tidak ada (bentuk template lama dan baru berbeda), 'isi' = kolom yang membuat satu baris dianggap terisi;
# tanpa 'isi' semua kolom dihitung. 'pola' = kolom angka yang namanya mengikuti kode lokasi.
function uxl_kolom_sheet()
{
	$rp = $fis = $ton = $persen = $butuh = $hm = array();
	foreach (uxl_bulan() as $b) {
		$rp[] = 'rp ' . $b;
		$fis[] = 'fisik ' . $b;
		$ton[] = 'ton ' . $b;
		$persen[] = '% ' . $b;
		$butuh[] = 'kebutuhan ' . $b;
		$hm[] = 'hm ' . $b;
	}
	$vra = array_keys(rrt_komponen_vra());
	return array(
		'Biaya_Kebun' => array(
			'teks' => array('unit', 'fase', 'kode kegiatan', 'nama kegiatan', 'no akun', 'satuan', 'kode barang', 'jenis material', 'kode kendaraan'),
			'angka' => array_merge(array('fisik', 'rotasi', 'jumlah barang', 'jam', 'tk', 'material', 'vra', 'kontrak', 'total'), $rp, $fis, $persen),
			# template lama memakai Jenis Material atau kolom barang dan kendaraan di sheet biaya, template baru memakai sheet Material dan Alokasi_VRA
			'opsional' => array_merge(array('kode barang', 'jenis material', 'jumlah barang', 'kode kendaraan', 'jam'), $persen)
		),
		'Biaya_Pabrik' => array(
			'teks' => array('unit', 'stasiun', 'mesin', 'no akun', 'nama akun', 'uraian pekerjaan', 'satuan', 'kode barang', 'kode kendaraan'),
			'angka' => array_merge(array('fisik', 'jumlah barang', 'jam', 'tk', 'material', 'vra', 'kontrak', 'total'), $rp, $fis, $persen),
			'opsional' => array_merge($fis, $persen)
		),
		'Produksi_Olah' => array(
			'teks' => array('unit', 'sumber tbs'),
			'angka' => array_merge(array('oer', 'ker', 'ton setahun'), $ton)
		),
		'Biaya_Umum' => array(
			'teks' => array('unit', 'no akun', 'nama akun'),
			'angka' => array_merge(array('tk', 'material', 'vra', 'kontrak', 'total'), $rp, $persen),
			'opsional' => $persen, 'isi' => array('tk', 'material', 'vra', 'kontrak', 'total')
		),
		'Capex' => array(
			'teks' => array('unit', 'no akun', 'nama akun', 'jenis aset', 'kode barang', 'nama item', 'spesifikasi', 'satuan', 'keterangan kegunaan'),
			'angka' => array_merge(array('qty', 'harga satuan', 'total'), $rp),
			'opsional' => array('kode barang')
		),
		'Areal' => array(
			'teks' => array('unit', 'divisi', 'blok'),
			'angka' => array('ha tm', 'ha tbm3', 'ha tbm2', 'ha tbm1', 'ha rencana tb', 'ha planted', 'pkk tm', 'pkk tbm3', 'pkk tbm2', 'pkk tbm1', 'pkk tb', 'pkk total')
		),
		'Produksi' => array(
			'teks' => array('unit', 'divisi'),
			'angka' => array_merge(array('ton setahun'), $ton)
		),
		'Kebutuhan_Bibit' => array(
			'teks' => array('unit', 'divisi', 'kode barang', 'kegiatan tanam'),
			'angka' => array('pokok rencana tb', 'pokok sisipan', 'total kebutuhan', 'bibit sendiri tersedia', 'pengadaan bibit luar', 'harga per pokok', 'biaya bibit'),
			'isi' => array('pokok rencana tb', 'pokok sisipan', 'total kebutuhan', 'bibit sendiri tersedia', 'pengadaan bibit luar', 'harga per pokok', 'biaya bibit', 'kode barang')
		),
		'Material' => array(
			'teks' => array('unit', 'fase', 'kode kegiatan', 'nama kegiatan', 'kode barang', 'kelompok barang', 'nama barang', 'satuan'),
			'angka' => array_merge(array('kebutuhan 1 th', 'harga satuan', 'total', 'harga rata-rata 12 bln'), $butuh),
			'opsional' => array('harga rata-rata 12 bln', 'kelompok barang', 'nama barang', 'satuan'), 'isi' => array_merge(array('kebutuhan 1 th'), $butuh)
		),
		'VRA' => array(
			'teks' => array('unit', 'kode input rat', 'kode kendaraan', 'nama kendaraan', 'keterangan'),
			'angka' => array_merge(array('hm'), $vra, array('total'), $hm),
			'opsional' => array('keterangan'), 'isi' => array_merge(array('hm'), $vra, $hm)
		),
		'Alokasi_VRA' => array(
			'teks' => array('fase', 'kode kegiatan', 'nama kegiatan', 'kode input rat', 'kode kendaraan'),
			'angka' => array('total hm-km', 'total'), 'pola' => '/^hm ([a-z0-9]{4}|[a-z0-9]{6})$/', 'isi' => array()
		)
	);
}

# bersihkan teks angka bulat dari Excel: 6110101.0 -> 6110101, 1 -> 1
function uxl_kode($teks)
{
	$teks = trim((string)$teks);
	if (preg_match('/^\d+\.0+$/', $teks)) {
		$teks = substr($teks, 0, strpos($teks, '.'));
	}
	return $teks;
}

# isi dropdown template berbentuk "kode - nama", yang dipakai hanya kodenya
function uxl_kode_pilihan($teks)
{
	return preg_match('/^(\S+) - /', $teks, $m) ? $m[1] : $teks;
}

/* =====================================================================================
 * PEMBAGIAN ANGKA
 * ===================================================================================== */
# bagi total menurut bobot; selisih pembulatan masuk ke bagian berbobot terbesar, jumlah hasil = total
function uxl_bagi($total, $bobot, $desimal = 2)
{
	$hasil = array();
	$jumlah = array_sum($bobot);
	$total = round($total, $desimal);
	if ($jumlah <= 0) {
		return $hasil;
	}
	$pakai = 0;
	$besar = null;
	foreach ($bobot as $k => $b) {
		$hasil[$k] = round($total * $b / $jumlah, $desimal);
		$pakai += $hasil[$k];
		if ($besar === null or $b > $bobot[$besar]) {
			$besar = $k;
		}
	}
	$hasil[$besar] = round($hasil[$besar] + $total - $pakai, $desimal);
	return $hasil;
}

# bagi total ke 12 bulan mengikuti pola bulan di Excel
function uxl_bagi_bulan($total, $pola, $cadangan = null, $desimal = 2)
{
	if (array_sum($pola) <= 0 and $cadangan !== null) {
		$pola = $cadangan;
	}
	if ($total == 0 or array_sum($pola) <= 0) {
		return array_fill(0, 12, 0);
	}
	return uxl_bagi($total, $pola, $desimal);
}

# bagi total menurut bobot, dibulatkan per rupiah; sisa pembulatan masuk ke bulan terakhir yang ada bobotnya.
# Aturannya sama persis dengan rumus Rp per bulan di template, jadi hasil upload sama dengan yang terlihat di Excel.
function uxl_sebar($total, $bobot)
{
	$hasil = array_fill(0, 12, 0);
	$jumlah = array_sum($bobot);
	if ($total == 0 or $jumlah <= 0) {
		return $hasil;
	}
	$akhir = 11;
	foreach ($bobot as $i => $b) {
		$hasil[$i] = round($total * $b / $jumlah, 0);
		if ($b > 0) {
			$akhir = $i;
		}
	}
	$hasil[$akhir] = round($hasil[$akhir] + $total - array_sum($hasil), 2);
	return $hasil;
}

# 12 nilai satu kelompok kolom bulan, misalnya 'fisik ' atau 'rp '
function uxl_bulanan($b, $awalan)
{
	$hasil = array();
	foreach (uxl_bulan() as $x) {
		$hasil[] = isset($b[$awalan . $x]) ? $b[$awalan . $x] : 0;
	}
	return $hasil;
}

/*
 * Bobot sebaran satu baris biaya: Fisik per bulan, kalau kosong % per bulan, kalau kosong juga dibagi rata 12 bulan.
 * $persen = false untuk file bentuk lama yang kolom % -nya hanya keterangan.
 */
function uxl_bobot(&$b, $persen)
{
	$fisik = uxl_bulanan($b, 'fisik ');
	$p = $persen ? uxl_bulanan($b, '% ') : array(0);
	if (array_sum($p) > 0 and abs(array_sum($p) - 1) > 0.0005) {
		$b['error'][] = 'Jumlah % sebaran Jan-Des ' . number_format(array_sum($p) * 100, 2) . '%, harus 100%';
	}
	# % boleh diganti sendiri walaupun Fisik terisi, jadi % didahulukan. Nilainya sama dengan sebaran Fisik bila rumusnya tidak diganti.
	if (array_sum($p) > 0) {
		return $p;
	}
	return array_sum($fisik) > 0 ? $fisik : null;
}

/* =====================================================================================
 * BACA MASTER
 * ===================================================================================== */
function uxl_master(&$ctx)
{
	$m = array();
	foreach (uxl_ambil("select kodekegiatan, namakegiatan, satuan, noakun, max(kelompok) as kelompok, max(status) as status from setup_kegiatan group by kodekegiatan, namakegiatan, satuan, noakun order by status asc") as $bar) {
		$m['kegiatan'][$bar['kodekegiatan']] = $bar;
	}
	foreach (uxl_ambil("select noakun, namaakun, max(aktif) as aktif from keu_5akun group by noakun, namaakun order by aktif asc") as $bar) {
		$m['akun'][$bar['noakun']] = $bar;
	}
	foreach (uxl_ambil("select kodebudget, nama, status from bgt_kode") as $bar) {
		$m['kode'][$bar['kodebudget']] = $bar;
	}
	# arus kas hanya diisi bila pasangannya pasti satu, sama seperti upload biaya kebun
	$m['aruskas'] = array();
	foreach (uxl_ambil("select b.noakun, min(a.noaruskas) as noaruskas from keu_5aruskas a inner join keu_5aruskas_detail b on a.noaruskas=b.noaruskas
		where a.tipetransaksi='K' and a.level='3' and a.status='1' group by b.noakun having count(distinct a.noaruskas)=1") as $bar) {
		$m['aruskas'][$bar['noakun']] = $bar['noaruskas'];
	}
	$m['region'] = array();
	foreach (uxl_ambil("select kodeunit, regional from bgt_regional_assignment") as $bar) {
		$m['region'][$bar['kodeunit']] = $bar['regional'];
	}
	$m['topografi'] = array();
	foreach (uxl_ambil("select topografi from setup_topografi") as $bar) {
		$m['topografi'][$bar['topografi']] = 1;
	}
	# kendaraan dan alat milik unit di PT ini; unit plasma memakai kendaraan unit inti. Satuannya sama dengan upload biaya kebun lama.
	$m['vhc'] = array();
	foreach (uxl_ambil("select a.kodevhc, a.nopol, a.detailvhc, a.status, a.jenisvhc, a.kodetraksi, a.kodeorg, if(a.kelompokvhc='KD','KM','HM') as satuan, b.namajenisvhc from vhc_5master a left join vhc_5jenisvhc b on a.jenisvhc=b.jenisvhc
		inner join organisasi o on o.kodeorganisasi=left(if(a.kodetraksi<>'',a.kodetraksi,a.kodeorg),4) where o.induk=? order by a.kodevhc", array(UXL_PT)) as $bar) {
		$nama = array_filter(array(trim(uxl_utf($bar['namajenisvhc'])), trim(preg_replace('/\s+/', ' ', uxl_utf($bar['detailvhc']))), trim(uxl_utf($bar['nopol']))), 'strlen');
		$m['vhc'][$bar['kodevhc']] = array('nama' => implode(', ', $nama), 'satuan' => $bar['satuan'], 'status' => $bar['status'],
			'nopol' => trim(uxl_utf($bar['nopol'])), 'traksi' => trim((string)$bar['kodetraksi']), 'unit' => substr($bar['kodetraksi'] != '' ? $bar['kodetraksi'] : $bar['kodeorg'], 0, 4), 'jenis' => rrt_jenis_alat($bar['jenisvhc'], (string)$bar['detailvhc']));
	}
	# stasiun dan mesin pabrik
	$m['stasiun'] = $m['mesin'] = array();
	foreach (uxl_ambil("select a.kodeorganisasi, a.namaorganisasi, a.tipe from organisasi a inner join organisasi b on left(a.kodeorganisasi,4)=b.kodeorganisasi
		where b.induk=? and b.tipe='PABRIK' and a.tipe in ('STATION','STENGINE') and a.status='1' order by a.kodeorganisasi", array(UXL_PT)) as $bar) {
		$nama = trim(preg_replace('/\s+/', ' ', uxl_utf($bar['namaorganisasi'])));
		if ($bar['tipe'] == 'STATION') {
			$m['stasiun'][$bar['kodeorganisasi']] = $nama;
		} else {
			$m['mesin'][substr($bar['kodeorganisasi'], 0, 6)][$bar['kodeorganisasi']] = $nama;
		}
	}
	# bgt_kapital.jeniskapital hanya 6 karakter
	$m['aset'] = $m['asetakun'] = array();
	foreach (uxl_ambil("select kodetipe, namatipe, akunaset, akunak from sdm_5tipeasset where aktif='1' and length(kodetipe)<=6 order by kodetipe") as $bar) {
		$m['aset'][strtoupper($bar['kodetipe'])] = $bar;
		$m['asetakun'][$bar['akunaset']][] = $bar;
	}
	$m['org'] = array();
	foreach (uxl_ambil("select kodeorganisasi, namaorganisasi, tipe from organisasi where induk=? and length(kodeorganisasi)=4", array(UXL_PT)) as $bar) {
		$m['org'][$bar['kodeorganisasi']] = $bar;
	}

	# blok HISYS: [divisi][nama blok] => daftar sub blok per tahun tanam
	$m['blok'] = $m['divisi'] = array();
	$sub = uxl_ambil("select a.kodeorg, a.indukblok, a.tahuntanam, a.luasareaproduktif, a.jumlahpokok, a.statusblok, a.topografi, a.intiplasma, a.status
		from setup_blok a inner join organisasi b on left(a.kodeorg,4)=b.kodeorganisasi where b.induk=? and length(a.kodeorg)=10 order by a.kodeorg", array(UXL_PT));
	foreach ($sub as $bar) {
		$div = substr($bar['kodeorg'], 0, 6);
		if ($bar['statusblok'] == 'BBT') {
			if ($bar['status'] != 'D') {
				$m['bibitan'][substr($bar['kodeorg'], 0, 4)][$bar['kodeorg']] = $bar;
			}
			continue;
		}
		$m['divisi'][substr($bar['kodeorg'], 0, 4)][$div] = $div;
		$bar['nyasar'] = '';
		$nama = substr($bar['indukblok'], 0, 6) == $div ? substr($bar['indukblok'], 6) : '';
		if ($nama != substr($bar['kodeorg'], 6, 3)) {
			# indukblok tidak sejalan dengan kode bloknya; diputuskan setelah nama blok di Excel diketahui
			$bar['nyasar'] = $nama;
			$m['nyasar'][] = $bar;
			continue;
		}
		$m['blok'][$div][$nama][] = $bar;
	}
	$ctx['m'] = $m;
}

/* =====================================================================================
 * OLAH SEMUA SHEET
 * ===================================================================================== */
function uxl_salah(&$ctx, $pesan)
{
	$ctx['umum_error'][] = $pesan;
	$ctx['jmlerror']++;
}

# pindahkan isi sheet ke baris bernama kolom, sekaligus cek hal yang sama di semua sheet
function uxl_baris_sheet(&$ctx, $nama, $isi, $kolom)
{
	$baris = array();
	# judul kolom di baris 1, atau di bawah kop pada sheet yang bentuknya mengikuti Excel RAT
	$nojudul = 0;
	foreach ($isi as $no => $sel) {
		if ($no > 15) {
			break;
		}
		$j = array_map('uxl_judul', $sel);
		if (in_array('tahun', $j) and (in_array('unit', $j) or in_array('kode input rat', $j))) {
			$nojudul = $no;
			break;
		}
	}
	if ($nojudul == 0) {
		uxl_salah($ctx, 'Sheet ' . $nama . ': judul kolom (Tahun, Unit, dan seterusnya) tidak ditemukan.');
		return $baris;
	}
	$letak = array();
	foreach ($isi[$nojudul] as $i => $judul) {
		$j = uxl_judul($judul);
		if (substr($j, 0, 4) == 'cek ') {
			continue; # kolom CEK 100% hanya untuk dilihat di Excel
		}
		if (isset($letak[$j])) {
			uxl_salah($ctx, 'Sheet ' . $nama . ': kolom "' . $judul . '" ada lebih dari satu.');
		}
		$letak[$j] = $i;
		if (isset($kolom['pola']) and preg_match($kolom['pola'], $j)) {
			$kolom['angka'][] = $j;
			$kolom['isi'][] = $j;
		}
	}
	$kurang = array();
	foreach (array_merge(array('tahun'), $kolom['teks'], $kolom['angka']) as $k) {
		if (!isset($letak[$k])) {
			if (isset($kolom['opsional']) and in_array($k, $kolom['opsional'])) {
				$letak[$k] = -1;
				continue;
			}
			$kurang[] = $k;
		}
	}
	if (count($kurang) > 0) {
		uxl_salah($ctx, 'Sheet ' . $nama . ': kolom tidak ditemukan: ' . implode(', ', $kurang) . '.');
		return $baris;
	}
	$dihitung = function ($k) use ($kolom) {
		return !isset($kolom['isi']) or in_array($k, $kolom['isi']);
	};
	$lain = array();
	$contoh = 0;
	foreach ($isi as $no => $sel) {
		if ($no <= $nojudul or (isset($sel[$letak['tahun']]) and in_array(strtoupper($sel[$letak['tahun']]), array('SUBTOTAL', 'TOTAL')))) {
			continue;
		}
		if (isset($sel[$letak['tahun']]) and strtoupper($sel[$letak['tahun']]) == 'CONTOH') {
			$contoh++;
			continue;
		}
		$b = array('no' => $no, 'error' => array(), 'info' => array());
		$ada = false;
		foreach ($kolom['teks'] as $k) {
			$b[$k] = isset($sel[$letak[$k]]) ? uxl_kode($sel[$letak[$k]]) : '';
			# rumus yang gagal dihitung (#N/A dsb.) dianggap kosong, nilainya dicari lagi dari master
			if (substr($b[$k], 0, 1) == '#') {
				$b[$k] = '';
			}
			if ($k == 'no akun') {
				$b['_akunteks'] = $b[$k]; # akun pengajuan baru boleh ditulis "kode - nama"
			}
			if (in_array($k, array('kode kegiatan', 'no akun', 'kode barang', 'kegiatan tanam', 'kode kendaraan', 'stasiun', 'mesin', 'sumber tbs'))) {
				$b[$k] = uxl_kode_pilihan($b[$k]);
			}
			# kegiatan yang sudah tertulis di template tetapi angkanya belum diisi dianggap baris kosong
			$ada = $ada || ($b[$k] !== '' and $dihitung($k));
		}
		if (isset($b['jenis aset']) and isset($ctx['m']['aset'][strtoupper(uxl_kode_pilihan($b['jenis aset']))])) {
			$b['jenis aset'] = strtoupper(uxl_kode_pilihan($b['jenis aset']));
		}
		# nama hanya keterangan, dilengkapi dari master bila kosong
		if (isset($b['nama kegiatan']) and $b['nama kegiatan'] == '' and isset($ctx['m']['kegiatan'][$b['kode kegiatan']])) {
			$b['nama kegiatan'] = uxl_utf($ctx['m']['kegiatan'][$b['kode kegiatan']]['namakegiatan']);
		}
		if (isset($b['nama akun']) and $b['nama akun'] == '' and isset($ctx['m']['akun'][$b['no akun']])) {
			$b['nama akun'] = uxl_utf($ctx['m']['akun'][$b['no akun']]['namaakun']);
		}
		foreach ($kolom['angka'] as $k) {
			$v = isset($sel[$letak[$k]]) ? $sel[$letak[$k]] : '';
			$b[$k] = 0;
			if ($v === '' or $v === '-' or substr($v, 0, 1) == '#') {
				continue;
			}
			$ada = $ada || (is_numeric($v) and (float)$v != 0 and $dihitung($k));
			if (!is_numeric($v) or !is_finite((float)$v)) {
				$b['error'][] = 'Kolom ' . $k . ' bukan angka';
			} else if ((float)$v < 0) {
				# selisih pembulatan rumus Excel
				if ((float)$v < -0.01) {
					$b['error'][] = 'Kolom ' . $k . ' tidak boleh negatif';
				}
			} else {
				$b[$k] = (float)$v;
			}
		}
		$b['tahun'] = isset($sel[$letak['tahun']]) ? uxl_kode($sel[$letak['tahun']]) : '';
		$b['unit'] = isset($b['unit']) ? strtoupper($b['unit']) : '';
		if (!$ada and count($b['error']) == 0) {
			# kegiatan atau akun yang tertulis di template tetap diingat, karena materialnya atau VRA-nya bisa diisi di sheet lain
			$kode = isset($b['kode kegiatan']) ? $b['kode kegiatan'] : (isset($b['no akun']) ? $b['no akun'] : '');
			if ($kode != '' and $b['unit'] != '') {
				$b['tahun'] = (string)$ctx['thn'];
				$ctx['kosong'][$nama][$b['unit'] . '|' . $kode] = $b;
			}
			continue;
		}
		# baris unit jenis lain bukan urusan upload ini; unit yang tidak dikenal tetap diperiksa di uxl_cek_unit()
		$tipe = $b['unit'] == 'PLASMA' ? 'KEBUN' : (isset($ctx['m']['org'][$b['unit']]) ? $ctx['m']['org'][$b['unit']]['tipe'] : $ctx['jenis']);
		if ($tipe != $ctx['jenis']) {
			uxl_tambah($lain, $b['unit'], 1);
			continue;
		}
		if (!preg_match('/^20\d\d$/', $b['tahun'])) {
			$b['error'][] = 'Tahun budget tidak valid';
		} else if ((int)$b['tahun'] != $ctx['thn']) {
			$b['error'][] = 'Tahun di file ' . $b['tahun'] . ', tahun yang dipilih di form ' . $ctx['thn'];
		}
		$baris[] = $b;
	}
	if ($contoh > 0) {
		$ctx['umum_info'][] = 'Sheet ' . $nama . ': ' . $contoh . ' baris dengan Tahun "CONTOH" dilewati.';
	}
	if (count($lain) > 0) {
		$ctx['umum_info'][] = 'Sheet ' . $nama . ': ' . array_sum($lain) . ' baris unit ' . implode(', ', array_keys($lain)) . ' dilewati karena bukan jenis yang dipilih.';
	}
	return $baris;
}

function uxl_cek_unit(&$ctx, &$b, $plasma)
{
	if ($b['unit'] == 'PLASMA' and $plasma) {
		return;
	}
	if (!isset($ctx['m']['org'][$b['unit']])) {
		$b['error'][] = $b['unit'] == '' ? 'Unit kosong' : 'Unit tidak terdaftar di ' . UXL_PT;
		return;
	}
	if (!isset($ctx['milik'][$b['unit']])) {
		$b['error'][] = 'Unit ' . $b['unit'] . ' tidak termasuk akses anda';
	}
}

/*
 * Cek Total dan sebaran bulannya. Rp per bulan di template adalah rumus; bila nilainya kosong (file belum pernah dibuka di Excel,
 * atau kolomnya dikosongkan) dihitung di sini dengan aturan yang sama: Fisik, lalu %, lalu rata 12 bulan.
 * $persen = kolom % dibaca. $komponen = Total adalah jumlah TK sampai Kontrak.
 */
function uxl_cek_rupiah(&$b, $komponen, $persen = true)
{
	if ($komponen) {
		$jumlah = $b['tk'] + $b['material'] + $b['vra'] + $b['kontrak'];
		if ($b['total'] == 0) {
			$b['total'] = round($jumlah, 2);
		}
		$selisih = $jumlah - $b['total'];
		if (abs($selisih) > UXL_TOLERANSI and !isset($b['beda'])) { # beda karena rincian salah sudah dilaporkan
			$b['error'][] = 'Total tidak sama dengan TK+Material+VRA+Kontrak (selisih ' . number_format($selisih, 2) . ')';
		}
	}
	$bobot = uxl_bobot($b, $persen);
	$bulan = uxl_bulanan($b, 'rp ');
	$b['bobot'] = $bobot === null ? array_fill(0, 12, 1) : $bobot;
	if (array_sum($bulan) <= 0) {
		$bulan = uxl_sebar($b['total'], $b['bobot']);
		foreach (uxl_bulan() as $i => $x) {
			$b['rp ' . $x] = $bulan[$i];
		}
	}
	$b['bulan'] = $bulan;
	if ($bobot === null and $b['total'] > 0 and max($bulan) - min($bulan) <= UXL_TOLERANSI) {
		$b['rata'] = 1;
	}
	$selisih = array_sum($bulan) - $b['total'];
	if (abs($selisih) > UXL_TOLERANSI) {
		$b['error'][] = 'Jumlah Rp Jan-Des tidak sama dengan Total (selisih ' . number_format($selisih, 2) . ')';
	}
}

function uxl_cek_akun(&$ctx, &$b, $akun)
{
	if ($akun == '') {
		$b['error'][] = 'No Akun kosong';
	} else if (!isset($ctx['m']['akun'][$akun])) {
		$b['error'][] = 'Akun ' . $akun . ' belum terdaftar';
	} else if ($ctx['m']['akun'][$akun]['aktif'] != '1') {
		$b['error'][] = 'Akun ' . $akun . ' tidak aktif';
	}
}

# kode akun pengajuan baru: newreq/Conserv, muat di bgt_budget.noakun (11)
function uxl_akun_baru_sah($kode)
{
	return rrt_req_kode($kode) and preg_match('/^[A-Za-z0-9_\-]{1,11}$/D', (string)$kode) == 1;
}

/*
 * Akun pengajuan baru di Biaya Umum (belum ada di Daftar Akun): tidak dicek ke master, ditandai BARU. Namanya wajib karena hanya
 * tersimpan di keterangan: dari Nama Activity, atau dari "kode - nama" di Activity No bila Nama Activity berisi TIDAK ADA DI MASTER.
 */
function uxl_cek_akun_baru(&$b)
{
	if (!uxl_akun_baru_sah($b['no akun'])) {
		$b['error'][] = 'Kode akun pengajuan baru hanya boleh huruf, angka, _ dan -, paling panjang 11';
	}
	$nama = trim((string)$b['nama akun']);
	if (strtoupper($nama) == 'TIDAK ADA DI MASTER') {
		$nama = '';
	}
	if ($nama == '' and isset($b['_akunteks']) and preg_match('/^\S+ - (.+)$/su', trim((string)$b['_akunteks']), $m)) {
		$nama = trim($m[1]);
	}
	# [ ] dan ( ) di akhir nama dipakai penanda HM dan komponen di keterangan
	$nama = trim(preg_replace('/\s+/u', ' ', str_replace(array('[', ']', '|'), ' ', $nama)));
	if ($nama == '') {
		$b['error'][] = 'Nama akun pengajuan baru kosong: isi Nama Activity, atau tulis "kode - nama" di Activity No';
	} else if (mb_strlen($nama, 'UTF-8') > 100) {
		$b['error'][] = 'Nama akun pengajuan baru paling panjang 100 huruf';
	}
	$b['nama akun'] = $nama;
	$b['info'][] = 'Akun pengajuan baru ' . $b['no akun'] . ' (belum ada di Daftar Akun), ditandai BARU. Ganti ke akun asli setelah akunnya dibuat';
}

function uxl_cek_kode(&$ctx, &$b, $kode)
{
	if (!isset($ctx['m']['kode'][$kode])) {
		$b['error'][] = 'Kode budget ' . $kode . ' belum terdaftar';
	} else if ($ctx['m']['kode'][$kode]['status'] != '1') {
		$b['error'][] = 'Kode budget ' . $kode . ' tidak aktif';
	}
}

function uxl_olah($berkas, $jenis, $tahun)
{
	$kolom = uxl_kolom_sheet();
	$daftar = uxl_jenis();
	$ctx = array('umum_error' => array(), 'umum_info' => array(), 'req' => array(), 'jmlerror' => 0, 'thn' => (int)$tahun, 'milik' => uxl_unit_user(), 'sheet' => array(), 'unit' => array(),
		'jenis' => $jenis, 'pakai' => $daftar[$jenis]['sheet'], 'kosong' => array(), 'baru' => false, 'inti' => false, 'vra' => array(), 'trk' => array(), 'jam' => array());
	$semua = array();
	$tab = uxl_tab_fase();
	$perlu = array_unique(array_merge($ctx['pakai'], uxl_sheet_excel($jenis)));
	$rinci = array();
	if ($jenis == 'KEBUN') {
		$rinci = array('Material', 'VRA', 'Alokasi_VRA');
		$perlu = array_merge($perlu, $rinci, array('Kebutuhan_Bibit', 'Konservasi'));
	}
	$isi = uxl_baca_xlsx($berkas, $perlu, $semua);
	uxl_master($ctx);
	$lain = array_diff($semua, $perlu, array('Petunjuk', 'Rangkuman', 'Kebutuhan_Bibit', 'Master', 'Cek Alokasi VRA'));
	if (count($lain) > 0) {
		$ctx['umum_info'][] = 'Sheet ' . implode(', ', $lain) . ' dilewati karena tidak dipakai untuk jenis ' . $daftar[$jenis]['nama'] . '.';
	}
	# bentuk template baru: material dan VRA diisi di sheetnya sendiri
	$adarinci = array_intersect($rinci, $semua);
	$ctx['baru'] = count($adarinci) > 0;
	$ctx['inti'] = isset($isi['PNN Inti']);
	if ($ctx['baru']) {
		foreach (array_diff($rinci, $semua) as $t) {
			uxl_salah($ctx, 'Sheet ' . $t . ' tidak ada di file.');
		}
	}
	foreach ($kolom as $nama => $k) {
		$ctx['sheet'][$nama] = array();
		if (!in_array($nama, $ctx['pakai'])) {
			continue;
		}
		if ($nama == 'Biaya_Kebun') {
			$ada = array_intersect(array_keys($tab), $semua);
			if (count($ada) > 0 and isset($isi[$nama])) {
				uxl_salah($ctx, 'File berisi sheet Biaya_Kebun dan sheet per fase (' . implode(', ', $ada) . '). Pakai salah satu supaya biaya tidak terhitung dua kali.');
				continue;
			}
			if (count($ada) > 0) {
				# nama sheet menggantikan kolom Fase
				$k['teks'] = array_values(array_diff($k['teks'], array('fase')));
				# % per bulan adalah rumus, jadi tidak membuat baris dianggap terisi
				$k['isi'] = array_merge(preg_grep('/^%/', $k['angka'], PREG_GREP_INVERT), array('kode barang', 'kode kendaraan'));
				# sheet Inti dan sheet Plasma boleh salah satu saja (template per unit), tetapi tidak boleh sebagian
				$bagian = array();
				foreach ($ada as $t) {
					$bagian[uxl_tab_plasma($t) ? 1 : 0] = 1;
				}
				foreach ($tab as $t => $fase) {
					$plasma = uxl_tab_plasma($t);
					if (!isset($isi[$t])) {
						if (isset($bagian[$plasma ? 1 : 0])) {
							uxl_salah($ctx, 'Sheet ' . $t . ' tidak ada di file.');
						}
						continue;
					}
					foreach (uxl_baris_sheet($ctx, $t, $isi[$t], $k) as $b) {
						if ($b['unit'] != '' and ($b['unit'] == UXL_INTI) == $plasma) {
							$b['error'][] = 'Unit ' . $b['unit'] . ' tidak sesuai dengan sheet ' . $t;
						}
						$b['fase'] = $fase;
						$b['tab'] = $t;
						$ctx['sheet'][$nama][] = $b;
					}
				}
				# Konservasi bukan fase lagi; isian di sheet lama harus dipindahkan supaya tidak hilang diam-diam
				if (isset($isi['Konservasi'])) {
					foreach (uxl_baris_sheet($ctx, 'Konservasi', $isi['Konservasi'], $k) as $b) {
						$b['fase'] = 'KONSERVASI';
						$b['tab'] = 'Konservasi';
						$ctx['sheet'][$nama][] = $b;
					}
				}
				continue;
			}
		}
		if (!isset($isi[$nama])) {
			uxl_salah($ctx, $nama == 'Biaya_Kebun' ? 'Sheet biaya kebun (' . implode(', ', array_keys($tab)) . ') tidak ada di file.' : 'Sheet ' . $nama . ' tidak ada di file.');
			continue;
		}
		$ctx['sheet'][$nama] = uxl_baris_sheet($ctx, $nama, $isi[$nama], $k);
	}
	foreach ($adarinci as $nama) {
		$ctx['sheet'][$nama] = uxl_baris_sheet($ctx, $nama, $isi[$nama], $kolom[$nama]);
	}
	if ($ctx['baru']) {
		# sheet biaya dulu, lalu rinciannya, lalu sheet lain
		$ctx['pakai'] = array_merge(array('Biaya_Kebun'), $rinci, array_diff($ctx['pakai'], array('Biaya_Kebun')));
	}
	# Kebutuhan_Bibit boleh tidak ada. Bentuk lama hanya hitungan, belum punya kolom harga.
	if (isset($isi['Kebutuhan_Bibit'])) {
		$judul = array();
		foreach (array_slice($isi['Kebutuhan_Bibit'], 0, 15) as $sel) {
			$judul = array_merge($judul, array_map('uxl_judul', $sel));
		}
		if (in_array('harga per pokok', $judul)) {
			$ctx['sheet']['Kebutuhan_Bibit'] = uxl_baris_sheet($ctx, 'Kebutuhan_Bibit', $isi['Kebutuhan_Bibit'], $kolom['Kebutuhan_Bibit']);
			$ctx['pakai'][] = 'Kebutuhan_Bibit';
		} else {
			$ctx['umum_info'][] = 'Sheet Kebutuhan_Bibit memakai bentuk lama, kebutuhan bibitnya tidak disimpan. Unduh template baru bila ingin dimonitor di HISYS.';
		}
	}
	unset($isi);
	if (array_sum(array_map('count', $ctx['sheet'])) == 0) {
		uxl_salah($ctx, 'Tidak ada data budget ' . $daftar[$jenis]['nama'] . ' di file.');
	}

	uxl_olah_areal($ctx);
	uxl_olah_vra($ctx);
	uxl_olah_rinci($ctx);
	uxl_olah_biaya($ctx);
	uxl_olah_bibit($ctx);
	uxl_olah_pabrik($ctx);
	uxl_olah_umum($ctx);
	uxl_olah_capex($ctx);
	uxl_olah_produksi($ctx);
	uxl_olah_tbs($ctx);
	uxl_lepas_areal($ctx);
	uxl_hasil_vra($ctx);
	uxl_cek_database($ctx);

	foreach ($ctx['sheet'] as $baris) {
		foreach ($baris as $b) {
			$ctx['jmlerror'] += count($b['error']);
		}
	}
	if ($ctx['jmlerror'] == 0 and count($ctx['unit']) == 0) {
		uxl_salah($ctx, 'Semua baris budget ' . $daftar[$jenis]['nama'] . ' kosong atau bernilai nol, tidak ada yang disimpan.');
	}
	return $ctx;
}

/*
 * Areal di template sudah terisi untuk semua unit. Unit yang belum punya biaya, capex, atau produksi di file
 * tidak ikut disimpan, supaya data unit itu yang sudah pernah di-upload tidak terhapus.
 */
function uxl_lepas_areal(&$ctx)
{
	$ada = array();
	foreach (array('Biaya_Kebun', 'Biaya_Umum', 'Capex', 'Produksi') as $nama) {
		foreach ($ctx['sheet'][$nama] as $b) {
			if (!isset($b['lewat'])) {
				$ada[$b['unit']] = 1;
			}
		}
	}
	# biaya gabungan plasma dari file lama sudah dipecah per unit
	foreach ($ctx['kelompok'] as $daftar) {
		foreach ($daftar as $d) {
			$ada[$d['unit']] = 1;
		}
	}
	foreach (array_merge($ctx['kapital'], $ctx['olah']) as $k) {
		$ada[$k['unit']] = 1;
	}
	$lepas = array_diff_key($ctx['unit'], $ada);
	if (count($lepas) == 0) {
		return;
	}
	$ctx['unit'] = array_intersect_key($ctx['unit'], $ada);
	foreach ($ctx['blok'] as $kode => $b) {
		if (isset($lepas[$b['unit']])) {
			unset($ctx['blok'][$kode]);
		}
	}
	$ctx['umum_info'][] = 'Areal unit ' . implode(', ', array_keys($lepas)) . ' tidak disimpan karena biaya, capex, dan produksinya belum diisi.';
}

/*
 * Areal: blok Excel -> sub blok HISYS per tahun tanam.
 * Menghasilkan $ctx['blok'] (isi bgt_blok) dan $ctx['luas'][fase][unit][kodeorg] (dasar pembagian biaya).
 */
function uxl_olah_areal(&$ctx)
{
	$ctx['blok'] = array();
	$ctx['luas'] = array('TM' => array(), 'TBM' => array(), 'TB' => array(), 'PLANTED' => array());
	$ctx['planted'] = array();
	$ctx['tb_lewat'] = $ctx['tb_ket'] = array();
	$baris = &$ctx['sheet']['Areal'];

	# sub blok yang indukblok-nya tidak sejalan: pakai indukblok bila blok itu memang ada di Excel, selain itu ikut kode bloknya
	$diexcel = array();
	foreach ($baris as $b) {
		foreach (uxl_divisi($ctx, $b) as $div) {
			$diexcel[$div][strtoupper($b['blok'])] = 1;
		}
	}
	if (isset($ctx['m']['nyasar'])) {
		foreach ($ctx['m']['nyasar'] as $s) {
			$div = substr($s['kodeorg'], 0, 6);
			$asli = substr($s['kodeorg'], 6, 3);
			$nama = ($s['nyasar'] != '' and isset($diexcel[$div][$s['nyasar']])) ? $s['nyasar'] : $asli;
			$ctx['m']['blok'][$div][$nama][] = $s;
		}
	}

	$sudah = array();
	foreach ($baris as &$b) {
		uxl_cek_unit($ctx, $b, false);
		$nama = strtoupper($b['blok']);
		if ($nama == '') {
			$b['error'][] = 'Blok kosong';
		}
		$kunci = $b['unit'] . '|' . $b['divisi'] . '|' . $nama;
		if (isset($sudah[$kunci])) {
			$b['error'][] = 'Blok sudah ada di baris ' . $sudah[$kunci];
		}
		$sudah[$kunci] = $b['no'];
		$ha = $b['ha tm'] + $b['ha tbm1'] + $b['ha tbm2'] + $b['ha tbm3'];
		# kolom jumlah di template berupa rumus, belum ada nilainya bila file belum pernah disimpan lewat Excel
		if ($b['ha planted'] == 0) {
			$b['ha planted'] = $ha + $b['ha rencana tb'];
		}
		if ($b['pkk total'] == 0) {
			$b['pkk total'] = $b['pkk tm'] + $b['pkk tbm1'] + $b['pkk tbm2'] + $b['pkk tbm3'] + $b['pkk tb'];
		}
		if (abs($ha + $b['ha rencana tb'] - $b['ha planted']) > 0.05) {
			$b['info'][] = 'Ha Planted tidak sama dengan jumlah TM+TBM+Rencana TB';
		}
		$divisi = uxl_divisi($ctx, $b);
		$cocok = array();
		foreach ($divisi as $div) {
			if (isset($ctx['m']['blok'][$div][$nama])) {
				$cocok[] = $div;
			}
		}
		if (count($b['error']) > 0) {
			continue;
		}
		$ctx['unit'][$b['unit']] = 1;
		uxl_tambah($ctx['planted'], $b['unit'], $b['ha planted']);
		if ($ha <= 0 and $b['ha rencana tb'] <= 0) {
			$b['info'][] = 'Tidak ada luas, dilewati';
			$b['lewat'] = 1;
			continue;
		}
		if (count($cocok) > 1) {
			$b['error'][] = 'Blok ada di lebih dari satu divisi HISYS: ' . implode(', ', $cocok);
			continue;
		}
		if (count($cocok) == 0 and $ha > 0) {
			$b['error'][] = 'Blok tidak ditemukan di Setup Blok HISYS';
			continue;
		}
		$sub = count($cocok) == 1 ? $ctx['m']['blok'][$cocok[0]][$nama] : array();
		# rencana TB ditulis dengan nama sub bloknya (mis. L19P): dipakai begitu kodenya sudah ada di Setup Blok
		foreach (count($cocok) == 0 ? $divisi : array() as $div) {
			foreach (isset($ctx['m']['blok'][$div][substr($nama, 0, 3)]) ? $ctx['m']['blok'][$div][substr($nama, 0, 3)] : array() as $s) {
				if ($s['kodeorg'] == $div . $nama) {
					$sub = array($s);
				}
			}
		}
		foreach ($sub as $s) {
			if ($s['nyasar'] != '' and $s['luasareaproduktif'] > 0) {
				$b['info'][] = 'Induk blok ' . $s['kodeorg'] . ' di Setup Blok tertulis ' . $s['indukblok'];
			}
		}

		# TM: tahun tanam <= tahun budget - 4
		$ket = array();
		if ($b['ha tm'] > 0) {
			$pakai = array();
			foreach ($sub as $i => $s) {
				if ($s['tahuntanam'] > 0 and $s['tahuntanam'] <= $ctx['thn'] - 4 and $s['luasareaproduktif'] > 0) {
					$pakai[$i] = (float)$s['luasareaproduktif'];
				}
			}
			if (count($pakai) == 0) {
				$b['error'][] = 'Tidak ada sub blok TM (tahun tanam <= ' . ($ctx['thn'] - 4) . ') yang punya luas di Setup Blok';
			} else {
				if (abs(array_sum($pakai) - $b['ha tm']) > 0.05) {
					$b['info'][] = 'Ha TM Excel ' . $b['ha tm'] . ', Setup Blok ' . round(array_sum($pakai), 2);
				}
				$ha1 = uxl_bagi($b['ha tm'], $pakai, 2);
				$pk1 = uxl_bagi($b['pkk tm'], $pakai, 0);
				foreach ($pakai as $i => $x) {
					uxl_isi_blok($ctx, $b['unit'], $sub[$i], 'TM', $ha1[$i], $pk1[$i], 0);
					$ket[] = $sub[$i]['kodeorg'];
				}
			}
		}
		foreach (array(1, 2, 3) as $umur) {
			if ($b['ha tbm' . $umur] <= 0) {
				continue;
			}
			$tt = $ctx['thn'] - $umur;
			$ketemu = null;
			foreach ($sub as $s) {
				if ((int)$s['tahuntanam'] == $tt) {
					$ketemu = $s;
				}
			}
			if ($ketemu === null) {
				$b['error'][] = 'Sub blok tahun tanam ' . $tt . ' (TBM' . $umur . ') belum ada di Setup Blok';
				continue;
			}
			uxl_isi_blok($ctx, $b['unit'], $ketemu, 'TBM', $b['ha tbm' . $umur], $b['pkk tbm' . $umur], 0);
			$ket[] = $ketemu['kodeorg'];
		}

		# rencana TB tahun budget: luas dan biayanya ditaruh di sub blok berstatus TB pada blok yang sama. Kalau belum ada
		# kodenya di Setup Blok, ditaruh di kode divisi (juga di bgt_blok), Setup Blok dan Organisasi tidak ditambah.
		if ($b['ha rencana tb'] > 0) {
			$ketemu = null;
			foreach ($sub as $s) {
				if ($s['statusblok'] == 'TB' and $s['status'] != 'D' and ($ketemu === null or $s['tahuntanam'] >= $ketemu['tahuntanam'])) {
					$ketemu = $s;
				}
			}
			if ($ketemu !== null) {
				uxl_isi_blok($ctx, $b['unit'], $ketemu, 'TB', 0, $b['pkk tb'], $b['ha rencana tb']);
				$wadah = $ketemu['kodeorg'];
			} else if (count($cocok) == 1) {
				$wadah = $cocok[0];
			} else {
				$wadah = count($divisi) == 1 ? reset($divisi) : $b['unit'];
			}
			if (!isset($ctx['luas']['TB'][$b['unit']])) {
				$ctx['luas']['TB'][$b['unit']] = array();
			}
			uxl_tambah($ctx['luas']['TB'][$b['unit']], $wadah, $b['ha rencana tb']);
			# nama bloknya disimpan di keterangan baris LC-TB supaya bisa ditarik lagi ke Excel dan form Areal
			if ($ketemu === null) {
				uxl_isi_blok($ctx, $b['unit'], array('kodeorg' => $wadah, 'topografi' => '', 'tahuntanam' => $ctx['thn'], 'intiplasma' => $b['unit'] == UXL_INTI ? 'I' : 'P', 'luasareaproduktif' => 0, 'jumlahpokok' => 0), 'TB', 0, 0, $b['ha rencana tb']);
				$ctx['tb_lewat'][] = $b['unit'] . ' ' . $nama . ' (' . $b['ha rencana tb'] . ' ha, disimpan di ' . $wadah . ')';
				$b['info'][] = 'Rencana TB ' . $b['ha rencana tb'] . ' ha belum punya kode blok; luas dan biaya LC-TB disimpan di ' . $wadah;
				$ctx['tb_ket'][$wadah][] = preg_replace('/[|;=]/', ' ', $b['divisi']) . '=' . preg_replace('/[|;=]/', ' ', $nama) . '=' . $b['ha rencana tb'] . '=' . $b['pkk tb'];
			}
			$ket[] = $wadah;
		}
		$b['hasil'] = implode(', ', $ket);
	}
	unset($b);
}

function uxl_tambah(&$wadah, $kunci, $nilai)
{
	$wadah[$kunci] = (isset($wadah[$kunci]) ? $wadah[$kunci] : 0) + $nilai;
}

# divisi HISYS yang mungkin untuk satu baris Excel
function uxl_divisi($ctx, $b)
{
	if (!isset($ctx['m']['divisi'][$b['unit']])) {
		return array();
	}
	if (preg_match('/^\d{1,2}$/', $b['divisi'])) {
		$div = $b['unit'] . str_pad($b['divisi'], 2, '0', STR_PAD_LEFT);
		return isset($ctx['m']['divisi'][$b['unit']][$div]) ? array($div) : array();
	}
	if (isset($ctx['m']['divisi'][$b['unit']][strtoupper($b['divisi'])])) {
		return array(strtoupper($b['divisi']));
	}
	# unit plasma: kolom divisi berisi nama plasma, cari di semua divisi unit itu
	return $b['unit'] == 'PPPE' ? array() : $ctx['m']['divisi'][$b['unit']];
}

function uxl_isi_blok(&$ctx, $unit, $s, $status, $ha, $pokok, $lc)
{
	$kode = $s['kodeorg'];
	if (!isset($ctx['blok'][$kode])) {
		$topografi = strtoupper(trim((string)$s['topografi']));
		$ctx['blok'][$kode] = array(
			'unit' => $unit, 'status' => $status, 'tt' => (int)$s['tahuntanam'], 'topografi' => isset($ctx['m']['topografi'][$topografi]) ? $topografi : null,
			'intiplasma' => $s['intiplasma'], 'halalu' => (float)$s['luasareaproduktif'], 'pokoklalu' => (int)$s['jumlahpokok'], 'ha' => 0, 'pokok' => 0, 'lc' => 0
		);
	}
	$ctx['blok'][$kode]['ha'] += $ha;
	$ctx['blok'][$kode]['pokok'] += $pokok;
	$ctx['blok'][$kode]['lc'] += $lc;
	if ($status == 'TM' or $status == 'TBM') {
		foreach (array($status, 'PLANTED') as $f) {
			if (!isset($ctx['luas'][$f][$unit])) {
				$ctx['luas'][$f][$unit] = array();
			}
			uxl_tambah($ctx['luas'][$f][$unit], $kode, $ha);
		}
	}
}

/*
 * Dasar pembagian satu fase pada satu unit: array(daftar kodeorg => bobot, catatan)
 */
function uxl_dasar_blok(&$ctx, $fase, $unit, $kegiatan)
{
	$luas = $ctx['luas'];
	if ($fase == 'PNN' or $fase == 'TM') {
		if (isset($luas['TM'][$unit])) {
			return array($luas['TM'][$unit], '');
		}
	} else if ($fase == 'TBM') {
		if (isset($luas['TBM'][$unit])) {
			return array($luas['TBM'][$unit], '');
		}
	} else if ($fase == 'LC-TB') {
		if (isset($luas['TB'][$unit])) {
			return array($luas['TB'][$unit], '');
		}
		if (isset($luas['PLANTED'][$unit])) {
			return array($luas['PLANTED'][$unit], 'Tidak ada Ha Rencana TB, dibagi menurut Ha Planted');
		}
	} else if ($fase == 'BBT') {
		# main nursery (12802) ke blok MN, pre nursery (12801) ke blok PN, menurut luas bibitan di Setup Blok
		$jenis = substr($kegiatan, 0, 5) == '12801' ? 'PN' : 'MN';
		$semua = isset($ctx['m']['bibitan'][$unit]) ? $ctx['m']['bibitan'][$unit] : array();
		$pilih = array();
		foreach ($semua as $kode => $s) {
			if (substr($kode, 6, 2) == $jenis) {
				$pilih[$kode] = (float)$s['luasareaproduktif'];
			}
		}
		if (count($pilih) > 0) {
			if (array_sum($pilih) <= 0) {
				foreach ($pilih as $kode => $x) {
					$pilih[$kode] = 1;
				}
			}
			foreach ($pilih as $kode => $x) {
				if ($x > 0 and !isset($ctx['blok'][$kode])) {
					uxl_isi_blok($ctx, $unit, $semua[$kode], 'BBT', (float)$semua[$kode]['luasareaproduktif'], 0, 0);
				}
			}
			return array(array_filter($pilih), '');
		}
	}
	return array(array($unit => 1), 'Tidak ada luas ' . $fase . ', disimpan di level unit');
}

# dasar pembagian yang dibatasi pada satu divisi, dipakai pengadaan bibit yang direncanakan per divisi
function uxl_dasar_divisi(&$ctx, $fase, $unit, $kegiatan, $divisi)
{
	$dasar = uxl_dasar_blok($ctx, $fase, $unit, $kegiatan);
	if ($divisi == '') {
		return $dasar;
	}
	$bobot = array();
	foreach ($dasar[0] as $lokasi => $x) {
		if (substr($lokasi, 0, 6) == $divisi) {
			$bobot[$lokasi] = $x;
		}
	}
	return count($bobot) > 0 ? array($bobot, $dasar[1]) : array(array($divisi => 1), 'Tidak ada luas ' . $fase . ' di divisi ini, disimpan di level divisi');
}

# unit PLASMA -> bobot per unit plasma
function uxl_dasar_plasma($ctx, $fase)
{
	$urut = array('PNN' => array('TM'), 'TM' => array('TM'), 'TBM' => array('TBM', 'TB'), 'LC-TB' => array('TB'));
	$daftar = isset($urut[$fase]) ? $urut[$fase] : array();
	$daftar[] = 'PLANTED';
	foreach ($daftar as $i => $f) {
		$bobot = array();
		if ($f == 'PLANTED') {
			$bobot = $ctx['planted'];
			unset($bobot['PPPE']);
		} else {
			foreach ($ctx['luas'][$f] as $unit => $blok) {
				if ($unit != 'PPPE') {
					$bobot[$unit] = array_sum($blok);
				}
			}
		}
		$bobot = array_filter($bobot);
		if (count($bobot) > 0) {
			$nama = array('TB' => 'Ha Rencana TB', 'PLANTED' => 'Ha Planted');
			return array($bobot, ($i > 0 and isset($nama[$f])) ? 'Tidak ada luas ' . $fase . ' plasma, dibagi ke unit menurut ' . $nama[$f] : '');
		}
	}
	return array(array(), '');
}

# barang yang dipakai di satu sheet: [kodebarang => baris log_5masterbarang], nama dan satuan sudah utf-8
function uxl_barang($baris)
{
	$kode = $hasil = array();
	foreach ($baris as $b) {
		if ($b['kode barang'] != '') {
			$kode[$b['kode barang']] = (string)$b['kode barang'];
		}
	}
	foreach (array_chunk(array_values($kode), 500) as $x) {
		foreach (uxl_ambil("select kodebarang, namabarang, satuan, inactive from log_5masterbarang where kodebarang in (" . uxl_tanya(count($x)) . ")", $x) as $bar) {
			$bar['namabarang'] = trim(uxl_utf($bar['namabarang']));
			$bar['satuan'] = trim(uxl_utf($bar['satuan']));
			$hasil[$bar['kodebarang']] = $bar;
		}
	}
	return $hasil;
}

# kode request kegiatan baru berikutnya tahun itu (newreq_<nomor>), tidak bentrok dengan yang sudah tersimpan atau tertulis di file
function uxl_req_berikut(&$ctx)
{
	if (!isset($ctx['reqno'])) {
		$n = 0;
		foreach (uxl_ambil("select keterangan from bgt_budget where tahunbudget=? and kegiatan is null and locate(?,keterangan)>0 group by keterangan", array($ctx['thn'], RRT_REQ . 'newreq_')) as $bar) {
			list(, $k) = rrt_req_pisah($bar['keterangan']);
			if (preg_match('/^newreq_(\d+)$/i', $k, $m)) {
				$n = max($n, (int)$m[1]);
			}
		}
		# capex barang baru memakai urutan yang sama
		foreach (uxl_ambil("select kodebarang from bgt_kapital where tahunbudget=? and kodebarang like 'newreq\\_%' group by kodebarang", array($ctx['thn'])) as $bar) {
			if (preg_match('/^newreq_(\d+)$/i', $bar['kodebarang'], $m)) {
				$n = max($n, (int)$m[1]);
			}
		}
		# akun pengajuan baru di Biaya Umum juga
		foreach (uxl_ambil("select " . rrt_akun_sql('a') . " as noakun from bgt_budget a where a.tahunbudget=? and a.kodebudget='UMUM' and a.noakun is null and a.keterangan like '[AKUN newreq%' group by 1", array($ctx['thn'])) as $bar) {
			if (preg_match('/^newreq_(\d+)$/i', $bar['noakun'], $m)) {
				$n = max($n, (int)$m[1]);
			}
		}
		foreach ($ctx['sheet'] as $baris) {
			foreach ($baris as $b) {
				foreach (array('kode kegiatan', 'kode barang', 'no akun') as $kol) {
					if (isset($b[$kol]) and preg_match('/^newreq_(\d+)$/i', $b[$kol], $m)) {
						$n = max($n, (int)$m[1]);
					}
				}
			}
		}
		$ctx['reqno'] = $n;
	}
	return 'newreq_' . (++$ctx['reqno']);
}

# kelompok barang material baru: kode 3 digit di awal teks, atau nama kode budget M-xxx
function uxl_brg_kelompok($ctx, $teks)
{
	$teks = strtoupper(trim((string)$teks));
	if (preg_match('/^(\d{3})\b/', $teks, $m)) {
		return isset($ctx['m']['kode']['M-' . $m[1]]) ? $m[1] : '';
	}
	foreach ($teks == '' ? array() : $ctx['m']['kode'] as $k => $x) {
		if (substr($k, 0, 2) == 'M-' and isset($x['nama']) and strtoupper(trim($x['nama'])) == $teks) {
			return substr($k, 2, 3);
		}
	}
	return '';
}

# nomor urut barang baru per tahun, satu urutan untuk semua kelompok
function uxl_brg_berikut(&$ctx, $kel)
{
	if (!isset($ctx['brgno'])) {
		$n = 0;
		foreach (uxl_ambil("select distinct kodebarang from bgt_budget where tahunbudget=? and kodebarang like '___REQ___'", array($ctx['thn'])) as $bar) {
			if (rrt_brg_kode($bar['kodebarang'])) {
				$n = max($n, (int)substr($bar['kodebarang'], 6));
			}
		}
		foreach (isset($ctx['sheet']['Material']) ? $ctx['sheet']['Material'] : array() as $b) {
			if (isset($b['kode barang']) and rrt_brg_kode($b['kode barang'])) {
				$n = max($n, (int)substr($b['kode barang'], 6));
			}
		}
		$ctx['brgno'] = $n;
	}
	if ($ctx['brgno'] >= 999) {
		throw new UxlException('Nomor barang baru tahun ' . $ctx['thn'] . ' sudah habis (999).');
	}
	return $kel . 'REQ' . sprintf('%03d', ++$ctx['brgno']);
}

function uxl_cek_barang(&$b, $barang)
{
	$kode = $b['kode barang'];
	$b['nama barang'] = isset($barang[$kode]) ? $barang[$kode]['namabarang'] : '';
	$b['satuan barang'] = isset($barang[$kode]) ? $barang[$kode]['satuan'] : '';
	if ($kode == '') {
		return false;
	}
	if (!isset($barang[$kode])) {
		$b['error'][] = 'Kode Barang tidak ada di master barang';
		return false;
	}
	if ((int)$barang[$kode]['inactive'] != 0) {
		$b['error'][] = 'Kode Barang tidak aktif';
		return false;
	}
	return true;
}

/*
 * Biaya_Kebun: tiap baris dipecah per komponen lalu per unit. Pembagian ke blok dilakukan di uxl_hasil_budget().
 * $ctx['kelompok'][kegiatan|kodebudget|akun|kodebarang|kodevhc] = daftar bagian, supaya kunci unik yang sama tergabung.
 * Material dicatat per nomor barang, VRA per kendaraan. Kegiatan dengan beberapa barang atau kendaraan ditulis beberapa baris,
 * baris barang atau kendaraan yang Fisik-nya kosong mengikuti Fisik baris lain dengan unit, fase, dan kegiatan yang sama.
 */
function uxl_olah_biaya(&$ctx)
{
	global $uxl_peta_kegiatan;
	$ctx['kelompok'] = $fisikisi = $adavolume = array();
	if (!isset($ctx['sheet']['Biaya_Kebun'])) {
		return;
	}
	$barang = uxl_barang($ctx['sheet']['Biaya_Kebun']);
	foreach ($ctx['sheet']['Biaya_Kebun'] as $b) {
		$kunci = $b['unit'] . '|' . strtoupper($b['fase']) . '|' . $b['kode kegiatan'];
		if ($b['fisik'] > 0 and !isset($fisikisi[$kunci])) {
			$fisikisi[$kunci] = $b;
		}
	}
	foreach ($ctx['sheet']['Biaya_Kebun'] as &$b) {
		# file bentuk lama: baris barang atau kendaraan tambahan mengikuti Fisik kegiatannya
		$ikut = false;
		$kunci = $b['unit'] . '|' . strtoupper($b['fase']) . '|' . $b['kode kegiatan'];
		if (!$ctx['baru'] and $b['fisik'] <= 0 and ($b['material'] > 0 or ($b['vra'] > 0 and $b['kode kendaraan'] != '')) and isset($fisikisi[$kunci])) {
			$ikut = true;
			foreach (array('fisik', 'rotasi', 'satuan') as $k) {
				if (empty($b[$k])) {
					$b[$k] = $fisikisi[$kunci][$k];
				}
			}
		}
		uxl_cek_unit($ctx, $b, true);
		$rinci = $ctx['baru'] ? uxl_ambil_rinci($ctx, $b, $kunci, array('material' => 'Material', 'vra' => 'Alokasi_VRA')) : array('material' => array(), 'vra' => array());
		if ($b['fisik'] <= 0) {
			$b['fisik'] = array_sum(uxl_bulanan($b, 'fisik '));
		}
		# material yang punya jadwal sendiri tidak mengikuti % kegiatannya, sama dengan rumus Rp per bulan di template
		$terjadwal = array_fill(0, 12, 0);
		foreach ($rinci['material'] as $x) {
			foreach ($x['bulan'] === null ? array() : uxl_sebar($x['rp'], $x['bulan']) as $i => $n) {
				$terjadwal[$i] += $n;
			}
		}
		if ($ctx['baru'] and array_sum(uxl_bulanan($b, 'rp ')) <= 0) {
			$salin = $b;
			$bobot = uxl_bobot($salin, true);
			$total = $b['tk'] + $b['material'] + $b['vra'] + $b['kontrak'];
			$bl = uxl_bulan();
			foreach (uxl_sebar($total - array_sum($terjadwal), $bobot === null ? array_fill(0, 12, 1) : $bobot) as $i => $n) {
				$b['rp ' . $bl[$i]] = $n + $terjadwal[$i];
			}
		}
		uxl_cek_rupiah($b, true, $ctx['baru']);
		$b['fase'] = strtoupper($b['fase']);
		$fisik = uxl_bulanan($b, 'fisik ');
		if ($b['fase'] == 'KONSERVASI') {
			$b['error'][] = 'Konservasi bukan fase lagi, pindahkan ke sheet fase sesuai kegiatannya';
		} else if (!in_array($b['fase'], array('PNN', 'TM', 'TBM', 'LC-TB', 'BBT'))) {
			$b['error'][] = 'Fase harus PNN, TM, TBM, LC-TB, atau BBT';
		}
		$kg = $b['kode kegiatan'];
		$akun = $b['no akun'];
		if (isset($uxl_peta_kegiatan[$kg])) {
			$b['info'][] = 'Kegiatan Excel ' . $kg . ' disimpan sebagai kegiatan HISYS ' . $uxl_peta_kegiatan[$kg]
				. (isset($ctx['m']['kegiatan'][$uxl_peta_kegiatan[$kg]]) ? ' ' . $ctx['m']['kegiatan'][$uxl_peta_kegiatan[$kg]]['namakegiatan'] : '');
			$kg = $uxl_peta_kegiatan[$kg];
		}
		if ($kg == '' and $b['nama kegiatan'] != '' and $akun != '') {
			# kegiatan baru tanpa kode: diberi kode request berikutnya
			$kg = uxl_req_berikut($ctx);
			$b['kode kegiatan'] = $kg;
			$b['info'][] = 'Kegiatan tanpa kode diberi kode request ' . $kg;
		}
		if ($kg == '') {
			$b['error'][] = 'Kode kegiatan kosong. Kegiatan baru yang belum ada di Setup Kegiatan: isi Nama Kegiatan dan No Akun, kode request dibuat otomatis';
		} else if (rrt_req_kode($kg)) {
			# kegiatan baru (kode request): tidak ditulis ke Setup Kegiatan, disimpan tanpa kode kegiatan dan masuk akunnya
			if (strlen($kg) > 25 or !preg_match('/^[A-Za-z0-9_\-]+$/D', $kg)) {
				$b['error'][] = 'Kode request hanya boleh huruf, angka, _ dan -, paling panjang 25';
			} else if ($b['nama kegiatan'] == '') {
				$b['error'][] = 'Kegiatan baru (kode request ' . $kg . '): isi Nama Kegiatan';
			} else if (isset($ctx['req'][$kg]) and $ctx['req'][$kg]['nama'] != $b['nama kegiatan']) {
				$b['error'][] = 'Kode request ' . $kg . ' sudah dipakai untuk kegiatan lain: ' . $ctx['req'][$kg]['nama'];
			}
			if ($akun == '') {
				$b['error'][] = 'Kegiatan baru (kode request ' . $kg . '): isi No Akun';
			} else {
				uxl_cek_akun($ctx, $b, $akun);
			}
			$b['info'][] = 'Kegiatan baru, belum ada di Setup Kegiatan. Disimpan dengan kode request ' . $kg . ' dan ditandai BARU';
			if (!isset($ctx['req'][$kg])) {
				$ctx['req'][$kg] = array('nama' => $b['nama kegiatan'], 'akun' => $akun);
			}
		} else if (!isset($ctx['m']['kegiatan'][$kg])) {
			$b['error'][] = 'Kode kegiatan belum terdaftar';
		} else {
			$master = $ctx['m']['kegiatan'][$kg];
			if ($master['status'] != '1') {
				$b['error'][] = 'Kode kegiatan tidak aktif';
			}
			if ($akun == '') {
				$akun = trim((string)$master['noakun']);
				$b['info'][] = 'No Akun diambil dari master kegiatan: ' . $akun;
			} else if (trim((string)$master['noakun']) != '' and $akun != trim((string)$master['noakun'])) {
				$b['info'][] = 'No Akun Excel ' . $akun . ' diganti akun HISYS ' . trim((string)$master['noakun']) . ' sesuai master kegiatan';
				$akun = trim((string)$master['noakun']);
			}
			uxl_cek_akun($ctx, $b, $akun);
		}
		$b['no akun'] = $akun;

		if ($ctx['baru']) {
			$b['nama barang'] = $b['satuan barang'] = $b['nama kendaraan'] = '';
			foreach (array('tk' => UXL_KODE_TK, 'vra' => 'VHC', 'kontrak' => 'KONTRAK') as $k => $x) {
				if ($b[$k] > 0) {
					uxl_cek_kode($ctx, $b, $x);
				}
			}
		} else {
			$komponen = uxl_komponen($ctx, $b, $barang);
		}
		if ($b['total'] <= 0 and count($b['error']) == 0) {
			$b['info'][] = 'Total nol, dilewati';
			$b['lewat'] = 1;
			continue;
		}

		# unit tujuan
		if ($b['unit'] == 'PLASMA') {
			list($bobot, $catatan) = uxl_dasar_plasma($ctx, $b['fase']);
			if (count($bobot) == 0) {
				$b['error'][] = 'Tidak ada luas plasma di sheet Areal untuk membagi biaya';
			}
			foreach ($bobot as $unit => $x) {
				if (!isset($ctx['milik'][$unit])) {
					$b['error'][] = 'Unit ' . $unit . ' tidak termasuk akses anda';
				}
			}
			if ($catatan != '') {
				$b['info'][] = $catatan;
			}
		} else {
			$bobot = array($b['unit'] => 1);
		}
		if (count($b['error']) > 0) {
			continue;
		}
		if (isset($b['rata']) and abs(array_sum($terjadwal) - $b['total']) > UXL_TOLERANSI) {
			$b['info'][] = 'Fisik dan % per bulan kosong, biaya dibagi rata 12 bulan';
		}

		$satuan = ($b['satuan'] != '' and $b['satuan'] != '0') ? $b['satuan'] : (isset($ctx['m']['kegiatan'][$kg]) ? $ctx['m']['kegiatan'][$kg]['satuan'] : '');
		$rotasi = $b['rotasi'] > 0 ? $b['rotasi'] : 1;
		$hasil = array();
		foreach ($bobot as $unit => $x) {
			$ctx['unit'][$unit] = 1;
			list($blok, $catatan) = uxl_dasar_blok($ctx, $b['fase'], $unit, $kg);
			$hasil[] = $unit . ': ' . (count($blok) == 1 ? key($blok) : count($blok) . ' lokasi');
			if ($catatan != '') {
				$b['info'][$catatan . $unit] = ($b['unit'] == 'PLASMA' ? $unit . ': ' : '') . $catatan;
			}
		}
		$b['hasil'] = implode('; ', $hasil);

		if ($ctx['baru'] and $b['unit'] != 'PLASMA') {
			# TK, Kontrak, VRA, dan material tanpa jadwal mengikuti Rp per bulan di Excel di luar material yang berjadwal
			$pola = array();
			foreach ($b['bulan'] as $i => $x) {
				$pola[] = max(0, $x - $terjadwal[$i]);
			}
			if (array_sum($pola) <= 0) {
				$pola = $b['bobot'];
			}
			$dasar = array('unit' => $b['unit'], 'fase' => $b['fase'], 'rotasi' => $rotasi, 'satuan' => $satuan, 'bulan' => $pola, 'fisik' => array_sum($fisik) > 0 ? $fisik : $pola);
			foreach (array('tk' => UXL_KODE_TK, 'kontrak' => 'KONTRAK') as $k => $x) {
				if ($b[$k] > 0) {
					$ctx['kelompok'][$kg . '|' . $x . '|' . $akun . '||'][] = array('rp' => round($b[$k], 2), 'volume' => $b['fisik'], 'jumlah' => $b['fisik'], 'satuanj' => $satuan) + $dasar;
				}
			}
			foreach ($rinci['material'] as $x) {
				$kunci = $kg . '|' . $x['kode'] . '|' . $akun . '|' . $x['barang'] . '|';
				$jadwal = $x['bulan'] === null ? $pola : $x['bulan'];
				$volume = isset($adavolume[$kunci][$b['unit']][$b['fase']]) ? 0 : $b['fisik'];
				$adavolume[$kunci][$b['unit']][$b['fase']] = 1;
				$ctx['kelompok'][$kunci][] = array('rp' => $x['rp'], 'volume' => $volume, 'jumlah' => $x['jumlah'], 'satuanj' => $x['satuan'], 'bulan' => $jadwal, 'fisik' => $jadwal) + $dasar;
			}
			$jam = array();
			foreach ($rinci['vra'] as $x) {
				uxl_tambah($jam, $x['vhc'], $x['hm']);
			}
			foreach ($rinci['vra'] as $x) {
				if ($x['rp'] > 0) {
					$ctx['kelompok'][$kg . '|VHC|' . $akun . '||' . $x['vhc']][] = array('rp' => $x['rp'], 'volume' => $b['fisik'] * $x['hm'] / $jam[$x['vhc']], 'jumlah' => $x['hm'], 'satuanj' => $x['satuan'], 'divisi' => $x['divisi'], 'fisik' => $pola) + $dasar;
				}
			}
			continue;
		}
		if ($ctx['baru']) {
			$komponen = array('TK' => UXL_KODE_TK, 'KONTRAK' => 'KONTRAK'); # unit PLASMA tidak punya sheet Material dan VRA
		}

		$rupiah = uxl_rupiah_komponen($b, $komponen);
		$fisikunit = uxl_bagi($b['fisik'], $bobot, 5);
		$qtyunit = uxl_bagi($b['jumlah barang'], $bobot, 5);
		$jamunit = uxl_bagi($b['jam'], $bobot, 5);
		foreach ($rupiah as $jenis => $rp) {
			$rpunit = uxl_bagi($rp, $bobot, 2);
			foreach ($rpunit as $unit => $rp1) {
				if ($rp1 <= 0) {
					continue;
				}
				$mat = $jenis == 'MATERIAL';
				$vhc = ($jenis == 'VRA' and $b['kode kendaraan'] != '');
				$kunci = $kg . '|' . $komponen[$jenis] . '|' . $akun . '|' . ($mat ? $b['kode barang'] : '') . '|' . ($vhc ? $b['kode kendaraan'] : '');
				# Fisik yang diikuti dari baris lain tidak dijumlahkan lagi bila barang atau kendaraannya sama
				$volume = ($ikut and isset($adavolume[$kunci][$unit][$b['fase']])) ? 0 : $fisikunit[$unit];
				$adavolume[$kunci][$unit][$b['fase']] = 1;
				$ctx['kelompok'][$kunci][] = array(
					'unit' => $unit, 'fase' => $b['fase'], 'rp' => $rp1, 'volume' => $volume, 'jumlah' => $mat ? $qtyunit[$unit] : ($vhc ? $jamunit[$unit] : $fisikunit[$unit]),
					'rotasi' => $rotasi, 'satuan' => $satuan, 'satuanj' => $mat ? $b['satuan barang'] : ($vhc ? $b['satuan jam'] : $satuan),
					# jumlah barang dan jam per bulan mengikuti rupiahnya
					'bulan' => $b['bulan'], 'fisik' => ($mat or $vhc) ? $b['bulan'] : $fisik
				);
			}
		}
	}
	unset($b);
}

/*
 * Sheet VRA: anggaran per kendaraan seperti Excel "REKAP RAT VRA PER UNIT". Hasil $ctx['vra'][kode kendaraan], dipakai sebagai tarif
 * Rp/HM di Alokasi_VRA dan disimpan ke Budget Traksi lewat uxl_hasil_vra().
 * Kendaraan yang belum dibeli boleh memakai kode sementara seperti di Excel RAT: kode unit, 3 angka, lalu NEW.
 */
function uxl_olah_vra(&$ctx)
{
	if (!isset($ctx['sheet']['VRA'])) {
		return;
	}
	$jenis = rrt_jenis_vra();
	$komponen = rrt_komponen_vra();
	foreach ($ctx['sheet']['VRA'] as &$b) {
		# di file unit plasma kendaraan milik unit inti hanya dipakai sebagai tarif dan tidak disimpan, jadi akses unitnya tidak diperiksa
		if ($ctx['inti'] or !isset($ctx['m']['org'][$b['unit']])) {
			uxl_cek_unit($ctx, $b, false);
		}
		$vhc = $b['kode kendaraan'] = strtoupper($b['kode kendaraan']);
		$ada = isset($ctx['m']['vhc'][$vhc]);
		$b['satuan jam'] = $ada ? $ctx['m']['vhc'][$vhc]['satuan'] : 'HM';
		if ($vhc == '') {
			$b['error'][] = 'Kode Alat kosong';
		} else if (!$ada and !preg_match(UXL_POLA_BARU, $vhc)) {
			$b['error'][] = 'Kode Alat tidak ada di master kendaraan ' . UXL_PT . '. Untuk kendaraan yang belum dibeli pakai kode sementara: kode unit, 3 angka, lalu NEW';
		} else if (!$ada) {
			$b['info'][] = 'Kendaraan belum ada di master, disimpan dengan kode sementara ' . $vhc;
			if ($b['nama kendaraan'] == '') {
				$b['error'][] = 'Nama Kendaraan kosong';
			}
		} else {
			$b['nama kendaraan'] = $ctx['m']['vhc'][$vhc]['nama'];
			if ($ctx['m']['vhc'][$vhc]['status'] != '1') {
				$b['error'][] = 'Kendaraan tidak aktif';
			}
		}
		if (isset($ctx['vra'][$vhc])) {
			$b['error'][] = 'Kode Alat sudah ada di baris ' . $ctx['vra'][$vhc]['no'];
		}
		if (!isset($jenis[$b['kode input rat']])) {
			$b['error'][] = 'Kode Input RAT tidak dikenal, pilih dari daftar';
		}
		$nilai = array();
		foreach ($komponen as $k => $x) {
			$nilai[$k] = round($b[$k], 2);
			if ($b[$k] > 0) {
				uxl_cek_kode($ctx, $b, uxl_kode_vra($k, $b['kode input rat']));
				uxl_cek_akun($ctx, $b, $x[1]);
			}
		}
		$total = array_sum($nilai);
		if ($b['total'] > 0 and abs($b['total'] - $total) > UXL_TOLERANSI) {
			$b['error'][] = 'TOTAL BIAYA tidak sama dengan jumlah UPAH sampai LAIN - LAIN';
		}
		$b['total'] = $total;
		$bulan = uxl_bulanan($b, 'hm ');
		if ($b['hm'] <= 0) {
			$b['hm'] = array_sum($bulan);
		}
		if ($b['hm'] <= 0 and $total > 0) {
			$b['error'][] = 'TOTAL HM, KM kosong padahal biayanya terisi, Rp/HM tidak bisa dihitung';
		}
		if (array_sum($bulan) > 0 and abs(array_sum($bulan) - $b['hm']) > 0.5) {
			$b['error'][] = 'Jumlah HM Jan-Des tidak sama dengan TOTAL HM, KM';
		}
		if ($b['hm'] > 0 and $total <= 0) {
			$b['info'][] = 'Biaya kendaraan belum diisi, Rp/HM masih nol';
		}
		$b['rate'] = $b['hm'] > 0 ? $total / $b['hm'] : 0;
		$ctx['vra'][$vhc] = array('no' => $b['no'], 'unit' => $b['unit'], 'jenis' => $b['kode input rat'], 'nama' => $b['nama kendaraan'], 'baru' => !$ada, 'hm' => $b['hm'], 'total' => $total, 'nilai' => $nilai,
			'satuan' => $b['satuan jam'], 'bulan' => array_sum($bulan) > 0 ? $bulan : array_fill(0, 12, 1));
	}
	unset($b);
}

# kode budget satu komponen VRA, sama dengan yang dipakai menu Budget Traksi. Suku cadang mengikuti kelompok barang jenis kendaraannya.
function uxl_kode_vra($komponen, $jenis)
{
	$daftar = rrt_komponen_vra();
	if ($komponen != 'suku cadang') {
		return $daftar[$komponen][0];
	}
	$suku = array('VRA Compactor' => 'M-337', 'VRA Jeep-Car' => 'M-342', 'VRA DT' => 'M-343', 'VRA Bus' => 'M-343', 'VRA Trailer' => 'M-343', 'VRA WTR-4 Trailer' => 'M-332', 'VRA Genset' => 'M-346',
		'VRA Kompresor' => 'M-347', 'VRA Las' => 'M-347', 'VRA Mesin Lainnya' => 'M-347', 'VRA Water Pump' => 'M-347');
	return isset($suku[$jenis]) ? $suku[$jenis] : 'M-333';
}

/*
 * Sheet Material dan Alokasi_VRA ditempelkan ke kegiatan di sheet fase (unit + fase + kegiatan) atau ke akun di Biaya_Umum.
 * $ctx['rinci'][unit|fase|kegiatan] = array('material' => daftar, 'vra' => daftar).
 * Kegiatan yang sudah tertulis di template tetapi belum diisi TK-nya ikut dipakai bila punya material atau VRA.
 */
function uxl_olah_rinci(&$ctx)
{
	$ctx['rinci'] = $ctx['alokasi'] = array();
	if (!$ctx['baru']) {
		return;
	}
	$letak = $tertulis = array();
	foreach ($ctx['sheet']['Biaya_Kebun'] as $b) {
		$letak[$b['unit'] . '|' . $b['fase'] . '|' . $b['kode kegiatan']] = 1;
	}
	foreach ($ctx['sheet']['Biaya_Umum'] as $b) {
		$letak[$b['unit'] . '|UMUM|' . $b['no akun']] = 1;
	}
	foreach (uxl_tab_fase() as $t => $f) {
		foreach (isset($ctx['kosong'][$t]) ? $ctx['kosong'][$t] : array() as $k => $b) {
			list($u, $kg) = explode('|', $k);
			$b['fase'] = $f;
			$b['tab'] = $t;
			$tertulis[$u . '|' . $f . '|' . $kg] = array('Biaya_Kebun', $b);
		}
	}
	foreach (isset($ctx['kosong']['Biaya_Umum']) ? $ctx['kosong']['Biaya_Umum'] : array() as $k => $b) {
		list($u, $akun) = explode('|', $k);
		$tertulis[$u . '|UMUM|' . $akun] = array('Biaya_Umum', $b);
	}
	$ctx['kosong'] = array();
	$cari = function ($kunci) use (&$ctx, &$letak, $tertulis) {
		if (!isset($letak[$kunci]) and isset($tertulis[$kunci])) {
			$ctx['sheet'][$tertulis[$kunci][0]][] = $tertulis[$kunci][1];
			$letak[$kunci] = 1;
		}
		return isset($letak[$kunci]);
	};
	$namafase = array_values(array_unique(array_values(uxl_tab_fase())));
	uxl_rinci_material($ctx, $cari, $namafase);
	uxl_rinci_vra($ctx, $cari, $namafase);
}

function uxl_rinci_material(&$ctx, $cari, $namafase)
{
	$barang = uxl_barang($ctx['sheet']['Material']);
	$sudah = array();
	foreach ($ctx['sheet']['Material'] as &$b) {
		uxl_cek_unit($ctx, $b, false);
		$b['fase'] = strtoupper($b['fase']);
		$butuh = uxl_bulanan($b, 'kebutuhan ');
		if ($b['kebutuhan 1 th'] <= 0) {
			$b['kebutuhan 1 th'] = array_sum($butuh);
		}
		if (array_sum($butuh) > 0 and abs(array_sum($butuh) - $b['kebutuhan 1 th']) > 0.01) {
			$b['error'][] = 'Jumlah Kebutuhan Jan-Des tidak sama dengan Kebutuhan 1 Th';
		}
		# pengajuan baru (belum ada di master barang): kode kosong + Nama Barang dan Kelompok Barang terisi, atau kode request 311REQ001
		$namabaru = strtoupper(trim($b['nama barang'])) == 'TIDAK ADA DI DAFTAR' ? '' : trim($b['nama barang']);
		if ($b['kode barang'] == '' and $namabaru != '') {
			$kel = uxl_brg_kelompok($ctx, $b['kelompok barang']);
			if ($kel == '') {
				$b['error'][] = 'Barang baru: isi Kelompok Barang dengan kode 3 digit, contoh 311 (PUPUK)';
			} else {
				$b['kode barang'] = uxl_brg_berikut($ctx, $kel);
				$b['info'][] = 'Barang baru diberi kode ' . $b['kode barang'];
			}
		} else if ($b['kode barang'] == '') {
			$b['error'][] = 'Kode Barang kosong. Barang yang belum ada di sistem: kosongkan kode, isi Nama Barang, Kelompok Barang, dan Sat';
		}
		$b['jumlah barang'] = $b['kebutuhan 1 th'];
		if (rrt_brg_kode($b['kode barang'])) {
			$b['nama barang'] = $namabaru;
			$b['satuan barang'] = trim($b['satuan']);
			$lain = isset($ctx['brg'][$b['kode barang']]) ? $ctx['brg'][$b['kode barang']]['nama'] : $namabaru;
			if ($namabaru == '') {
				$b['error'][] = 'Barang baru ' . $b['kode barang'] . ': isi Nama Barang';
			} else if (strcasecmp($lain, $namabaru) != 0) {
				$b['error'][] = 'Kode ' . $b['kode barang'] . ' sudah dipakai untuk barang ' . $lain . ', beri kode lain';
			} else if ($b['satuan barang'] == '') {
				$b['error'][] = 'Barang baru ' . $b['kode barang'] . ': isi Sat';
			} else {
				$ctx['brg'][$b['kode barang']] = array('nama' => $namabaru, 'satuan' => $b['satuan barang']);
				$b['info'][] = 'Pengajuan baru (belum ada di sistem), ditandai BARU';
			}
			$b['kode budget'] = 'M-' . substr($b['kode barang'], 0, 3);
			uxl_cek_kode($ctx, $b, $b['kode budget']);
		} else if (uxl_cek_barang($b, $barang)) {
			$b['kode budget'] = 'M-' . substr($b['kode barang'], 0, 3);
			uxl_cek_kode($ctx, $b, $b['kode budget']);
		}
		if ($b['harga satuan'] <= 0) {
			$b['error'][] = 'Harga Sat kosong';
		}
		$rp = round($b['kebutuhan 1 th'] * $b['harga satuan'], 0);
		if ($b['total'] > 0 and abs($b['total'] - $rp) > 1) {
			$b['error'][] = 'Total Biaya tidak sama dengan Kebutuhan 1 Th x Harga Sat';
		}
		$b['total'] = $rp;
		$biasa = $b['harga rata-rata 12 bln'];
		if ($biasa > 0 and $b['harga satuan'] > 0 and ($b['harga satuan'] > $biasa * 3 or $b['harga satuan'] < $biasa / 3)) {
			$b['info'][] = 'Harga Sat jauh dari harga rata-rata pemakaian 12 bulan (Rp ' . number_format($biasa, 0) . '), periksa lagi';
		}
		if (!in_array($b['fase'], $namafase)) {
			$b['error'][] = 'Fase harus ' . implode(', ', $namafase);
		}
		$kunci = $b['unit'] . '|' . $b['fase'] . '|' . $b['kode kegiatan'];
		if ($b['kode kegiatan'] == '') {
			$b['error'][] = 'No Activity kosong';
		} else if (!$cari($kunci)) {
			$b['error'][] = 'Kegiatan tidak ada di sheet ' . $b['fase'] . ' unit ' . $b['unit'] . ', tambahkan dulu di sheet itu atau pilih kegiatan lain';
		}
		if (isset($sudah[$kunci . '|' . $b['kode barang']])) {
			$b['info'][] = 'Barang dan kegiatan yang sama sudah ada di baris ' . $sudah[$kunci . '|' . $b['kode barang']] . ', jumlahnya digabung';
		}
		$sudah[$kunci . '|' . $b['kode barang']] = $b['no'];
		if (count($b['error']) == 0) {
			$b['hasil'] = $b['kode budget'];
			$ctx['rinci'][$kunci]['material'][] = array('kode' => $b['kode budget'], 'barang' => $b['kode barang'], 'satuan' => $b['satuan barang'], 'jumlah' => $b['kebutuhan 1 th'], 'rp' => $rp,
				'bulan' => array_sum($butuh) > 0 ? $butuh : null);
		}
	}
	unset($b);
}

function uxl_rinci_vra(&$ctx, $cari, $namafase)
{
	$jenis = rrt_jenis_vra();
	$perjenis = array();
	foreach ($ctx['vra'] as $vhc => $v) {
		uxl_tambah($perjenis, $v['jenis'] . '|hm', $v['hm']);
		uxl_tambah($perjenis, $v['jenis'] . '|total', $v['total']);
	}
	foreach ($ctx['sheet']['Alokasi_VRA'] as &$b) {
		$fase = $b['fase'] = strtoupper($b['fase']);
		$kode = $b['kode kegiatan'];
		$x = $b['kode input rat'];
		$vhc = $b['kode kendaraan'] = strtoupper($b['kode kendaraan']);
		$lokasi = array();
		foreach ($b as $k => $nilai) {
			if (substr($k, 0, 3) == 'hm ' and $nilai > 0) {
				$lokasi[strtoupper(substr($k, 3))] = $nilai;
			}
		}
		$b['hm'] = array_sum($lokasi);
		$b['nama kendaraan'] = isset($ctx['vra'][$vhc]) ? $ctx['vra'][$vhc]['nama'] : '';
		$b['rate'] = $b['total'] = 0;
		if ($fase == 'UMUM') {
			$b['nama kegiatan'] = isset($ctx['m']['akun'][$kode]) ? uxl_utf($ctx['m']['akun'][$kode]['namaakun']) : '';
		}
		if (!isset($jenis[$x])) {
			$b['error'][] = 'Kode Input RAT tidak dikenal, pilih dari daftar';
		} else if ($vhc != '' and !isset($ctx['vra'][$vhc])) {
			$b['error'][] = 'Kode Alat ' . $vhc . ' tidak ada di sheet VRA';
		} else if ($vhc != '' and $ctx['vra'][$vhc]['jenis'] != $x) {
			$b['error'][] = 'Kode Alat ' . $vhc . ' termasuk ' . $ctx['vra'][$vhc]['jenis'] . ', bukan ' . $x;
		} else if ($vhc != '') {
			$b['rate'] = $ctx['vra'][$vhc]['hm'] > 0 ? $ctx['vra'][$vhc]['total'] / $ctx['vra'][$vhc]['hm'] : 0;
		} else if (!empty($perjenis[$x . '|hm'])) {
			$b['rate'] = $perjenis[$x . '|total'] / $perjenis[$x . '|hm'];
		}
		if (!in_array($fase, array_merge($namafase, array('UMUM', 'LAINNYA')))) {
			$b['error'][] = 'Fase harus ' . implode(', ', $namafase) . ', UMUM, atau LAINNYA';
		} else if ($fase != 'LAINNYA' and $kode == '') {
			$b['error'][] = $fase == 'UMUM' ? 'No Akun biaya umum kosong' : 'No Activity kosong';
		}
		foreach ($lokasi as $l => $nilai) {
			$u = substr($l, 0, 4);
			if (!isset($ctx['m']['org'][$u]) or (strlen($l) == 6 and !isset($ctx['m']['divisi'][$u][$l]))) {
				$b['error'][] = 'Kolom HM ' . $l . ' bukan unit atau divisi ' . UXL_PT;
			} else if (!isset($ctx['milik'][$u])) {
				$b['error'][] = 'Unit ' . $u . ' tidak termasuk akses anda';
			} else if (count($b['error']) == 0 and $fase != 'LAINNYA' and !$cari($u . '|' . $fase . '|' . $kode)) {
				$b['error'][] = ($fase == 'UMUM' ? 'Akun ' . $kode . ' tidak ada di sheet Biaya_Umum' : 'Kegiatan tidak ada di sheet ' . $fase) . ' unit ' . $u . ', tambahkan dulu di sheet itu';
			}
		}
		if (count($b['error']) > 0) {
			continue;
		}
		if ($b['rate'] <= 0) {
			$b['info'][] = 'Biaya ' . ($vhc != '' ? $vhc : $x) . ' di sheet VRA belum diisi, alokasi ini belum ada rupiahnya';
		}
		if ($fase == 'LAINNYA') {
			$b['info'][] = 'Fase LAINNYA hanya dihitung di Cek Alokasi VRA, tidak dibebankan ke kegiatan';
		}
		# bila yang dipilih jenisnya, HM dibagi ke kendaraan jenis itu menurut TOTAL HM, rupiahnya menurut TOTAL BIAYA
		$bagihm = $bagirp = array();
		foreach ($vhc != '' ? array($vhc => $ctx['vra'][$vhc]) : $ctx['vra'] as $k => $v) {
			if ($v['jenis'] == $x and $v['hm'] > 0) {
				$bagihm[$k] = $v['hm'];
				$bagirp[$k] = $v['total'];
			}
		}
		foreach ($lokasi as $l => $nilai) {
			$u = substr($l, 0, 4);
			$rp = round($nilai * $b['rate'], 0);
			$b['total'] += $rp;
			uxl_tambah($ctx['alokasi'], $x, $nilai);
			$hm = count($bagihm) > 0 ? uxl_bagi($nilai, $bagihm, 5) : array();
			$rupiah = $rp > 0 ? uxl_bagi($rp, $bagirp, 2) : array();
			foreach ($hm as $k => $n) {
				uxl_tambah($ctx['jam'], $k . '|' . $u, $n);
				if ($fase != 'LAINNYA' and $rp > 0) {
					$ctx['rinci'][$u . '|' . $fase . '|' . $kode]['vra'][] = array('vhc' => $k, 'divisi' => (strlen($l) == 6 and $fase != 'BBT') ? $l : '', 'hm' => $n, 'rp' => isset($rupiah[$k]) ? $rupiah[$k] : 0, 'satuan' => $ctx['vra'][$k]['satuan']);
				}
			}
		}
		$b['hasil'] = count($bagihm) == 1 ? key($bagihm) : count($bagihm) . ' kendaraan';
	}
	unset($b);

	# sisa HM yang belum dialokasikan, sama dengan kolom VAR di Cek Alokasi VRA
	$sisa = $lebih = array();
	foreach ($jenis as $x => $j) {
		$hm = isset($perjenis[$x . '|hm']) ? $perjenis[$x . '|hm'] : 0;
		$beda = $hm - (isset($ctx['alokasi'][$x]) ? $ctx['alokasi'][$x] : 0);
		if ($beda > 0.5) {
			$sisa[] = substr($x, 4) . ' ' . uxl_n($beda, 2);
		} else if ($beda < -0.5) {
			$lebih[] = substr($x, 4) . ' ' . uxl_n(-$beda, 2);
		}
	}
	if (count($sisa) > 0 and $ctx['inti']) {
		$ctx['umum_info'][] = 'HM/KM VRA yang belum dialokasikan: ' . implode('; ', $sisa) . '. Lihat kolom VAR di sheet Cek Alokasi VRA.';
	}
	if (count($lebih) > 0) {
		$ctx['umum_info'][] = 'HM/KM VRA yang dialokasikan melebihi sheet VRA: ' . implode('; ', $lebih) . '.';
	}
}

# Material dan VRA satu baris biaya diambil dari $ctx['rinci']; angka di kolom abu-abu Excel harus sama, supaya yang terlihat = yang disimpan
function uxl_ambil_rinci(&$ctx, &$b, $kunci, $bagian)
{
	$r = isset($ctx['rinci'][$kunci]) ? $ctx['rinci'][$kunci] : array();
	unset($ctx['rinci'][$kunci]); # kegiatan yang ditulis dua kali hanya mendapat rinciannya sekali
	$hasil = array();
	foreach ($bagian as $k => $sheet) {
		$hasil[$k] = isset($r[$k]) ? $r[$k] : array();
		$jumlah = 0;
		foreach ($hasil[$k] as $x) {
			$jumlah += $x['rp'];
		}
		$jumlah = round($jumlah, 2);
		if ($b[$k] > 0 and abs($b[$k] - $jumlah) > UXL_TOLERANSI) {
			$b['error'][] = 'Kolom ' . strtoupper($k) . ' Rp ' . number_format($b[$k]) . ', jumlah yang benar di sheet ' . $sheet . ' Rp ' . number_format($jumlah) . '. Isi lewat sheet ' . $sheet . ' dan perbaiki baris merahnya, jangan diketik di kolom abu-abu';
			$b['beda'] = 1;
		} else if ($b[$k] == 0 and $b['total'] > 0) {
			$b['total'] += $jumlah; # nilai rumusnya belum dihitung Excel
		}
		$b[$k] = $jumlah;
	}
	return $hasil;
}

# periksa komponen satu baris biaya Kebun atau Pabrik, hasil: komponen => kode budget
function uxl_komponen(&$ctx, &$b, $barang)
{
	$komponen = array();
	if ($b['tk'] > 0) {
		uxl_cek_kode($ctx, $b, UXL_KODE_TK);
		$komponen['TK'] = UXL_KODE_TK;
	}
	if ($b['material'] > 0 and $b['kode barang'] == '') {
		$b['error'][] = 'Isi Kode Barang' . (!empty($b['jenis material']) ? ', Jenis Material tidak dipakai lagi (unduh template baru)' : ' karena Material (Rp) terisi');
	}
	if (uxl_cek_barang($b, $barang)) {
		if ($b['material'] <= 0) {
			$b['error'][] = 'Kode Barang terisi tetapi Material (Rp) kosong';
		}
		if ($b['jumlah barang'] <= 0) {
			$b['error'][] = 'Jumlah Barang harus lebih dari nol';
		}
		# kode budget material = M- dan 3 digit awal kode barang, sama dengan upload biaya kebun lama
		$kode = 'M-' . substr($b['kode barang'], 0, 3);
		uxl_cek_kode($ctx, $b, $kode);
		$komponen['MATERIAL'] = $kode;
	} else if ($b['kode barang'] == '' and $b['jumlah barang'] > 0 and $b['material'] <= 0) {
		$b['error'][] = 'Jumlah Barang terisi tetapi Kode Barang dan Material (Rp) kosong';
	}

	$vhc = $b['kode kendaraan'] = strtoupper($b['kode kendaraan']);
	$ada = isset($ctx['m']['vhc'][$vhc]);
	$b['nama kendaraan'] = $ada ? $ctx['m']['vhc'][$vhc]['nama'] : '';
	$b['satuan jam'] = $ada ? $ctx['m']['vhc'][$vhc]['satuan'] : '';
	if ($vhc != '') {
		if (!$ada) {
			$b['error'][] = 'Kode Kendaraan tidak ada di master kendaraan ' . UXL_PT;
		} else if ($ctx['m']['vhc'][$vhc]['status'] != '1') {
			$b['error'][] = 'Kendaraan tidak aktif';
		}
		if ($b['vra'] <= 0) {
			$b['error'][] = 'Kode Kendaraan terisi tetapi VRA (Rp) kosong';
		}
		if ($b['jam'] <= 0) {
			$b['error'][] = 'Jam (HM/KM) harus lebih dari nol karena Kode Kendaraan terisi';
		}
	} else if ($b['jam'] > 0) {
		$b['error'][] = 'Jam (HM/KM) terisi tetapi Kode Kendaraan kosong';
	} else if ($b['vra'] > 0) {
		$b['info'][] = 'VRA belum dirinci, isi Kode Kendaraan dan Jam (HM/KM) supaya terlihat per kendaraan';
	}
	if ($b['vra'] > 0) {
		uxl_cek_kode($ctx, $b, 'VHC');
		$komponen['VRA'] = 'VHC';
	}
	if ($b['kontrak'] > 0) {
		uxl_cek_kode($ctx, $b, 'KONTRAK');
		$komponen['KONTRAK'] = 'KONTRAK';
	}
	return $komponen;
}

# jumlah komponen dibulatkan mengikuti Total, selisih kecil (maks Rp 12) masuk komponen terbesar
function uxl_rupiah_komponen($b, $komponen)
{
	$nilai = array('TK' => $b['tk'], 'MATERIAL' => $b['material'], 'VRA' => $b['vra'], 'KONTRAK' => $b['kontrak']);
	return uxl_bagi($b['total'], array_filter(array_intersect_key($nilai, $komponen)), 2);
}

/*
 * Biaya_Pabrik: sama dengan menu Budget PKS, biaya disimpan per mesin dengan akun pabrik dan tanpa kode kegiatan.
 * Bila Mesin kosong, biaya dibagi rata ke semua mesin di stasiun itu. Stasiun tanpa mesin disimpan di kode stasiunnya.
 */
function uxl_olah_pabrik(&$ctx)
{
	$barang = uxl_barang($ctx['sheet']['Biaya_Pabrik']);
	foreach ($ctx['sheet']['Biaya_Pabrik'] as &$b) {
		uxl_cek_unit($ctx, $b, false);
		uxl_cek_rupiah($b, true);
		if ($b['fisik'] <= 0) {
			$b['fisik'] = array_sum(uxl_bulanan($b, 'fisik '));
		}
		uxl_cek_akun($ctx, $b, $b['no akun']);
		if ($b['no akun'] != '' and !in_array(substr($b['no akun'], 0, 2), array('63', '64'))) {
			$b['error'][] = 'Akun Biaya_Pabrik harus berawalan 63 atau 64, akun lain diisi di sheet Biaya_Umum';
		}
		$st = $b['stasiun'] = strtoupper($b['stasiun']);
		$ms = $b['mesin'] = strtoupper($b['mesin']);
		$b['nama stasiun'] = isset($ctx['m']['stasiun'][$st]) ? $ctx['m']['stasiun'][$st] : '';
		if ($st == '') {
			$b['error'][] = 'Stasiun kosong';
		} else if (!isset($ctx['m']['stasiun'][$st])) {
			$b['error'][] = 'Stasiun tidak terdaftar atau tidak aktif';
		} else if (substr($st, 0, 4) != $b['unit']) {
			$b['error'][] = 'Stasiun bukan milik unit ' . $b['unit'];
		} else if ($ms != '' and !isset($ctx['m']['mesin'][$st][$ms])) {
			$b['error'][] = 'Mesin tidak terdaftar di stasiun ' . $st;
		}
		$komponen = uxl_komponen($ctx, $b, $barang);
		if (count($b['error']) > 0) {
			continue;
		}
		if ($b['total'] <= 0) {
			$b['info'][] = 'Total nol, dilewati';
			$b['lewat'] = 1;
			continue;
		}
		if (isset($b['rata'])) {
			$b['info'][] = 'Fisik dan % per bulan kosong, biaya dibagi rata 12 bulan';
		}
		$ctx['unit'][$b['unit']] = 1;
		$lokasi = array($ms != '' ? $ms : $st => 1);
		if ($ms == '' and isset($ctx['m']['mesin'][$st])) {
			$lokasi = array_fill_keys(array_keys($ctx['m']['mesin'][$st]), 1);
		}
		$satuan = $b['satuan'] == '0' ? '' : $b['satuan'];
		foreach (uxl_rupiah_komponen($b, $komponen) as $jenis => $rp) {
			$mat = $jenis == 'MATERIAL';
			$vhc = ($jenis == 'VRA' and $b['kode kendaraan'] != '');
			$ctx['kelompok']['|' . $komponen[$jenis] . '|' . $b['no akun'] . '|' . ($mat ? $b['kode barang'] : '') . '|' . ($vhc ? $b['kode kendaraan'] : '') . '|' . md5($b['uraian pekerjaan'])][] = array(
				'unit' => $b['unit'], 'fase' => 'Pabrik', 'lokasi' => $lokasi, 'tipe' => 'MILL', 'ket' => $b['uraian pekerjaan'], 'rp' => $rp,
				'volume' => $mat ? 0 : ($vhc ? $b['jam'] : $b['fisik']), 'jumlah' => $mat ? $b['jumlah barang'] : ($vhc ? $b['jam'] : $b['fisik']), 'rotasi' => null,
				'satuan' => $mat ? '' : ($vhc ? $b['satuan jam'] : $satuan), 'satuanj' => $mat ? $b['satuan barang'] : ($vhc ? $b['satuan jam'] : $satuan),
				'bulan' => $b['bulan'], 'fisik' => $b['bulan']
			);
		}
		$b['hasil'] = count($lokasi) == 1 ? key($lokasi) : count($lokasi) . ' mesin di ' . $st;
	}
	unset($b);
}

/*
 * Produksi_Olah: TBS olah per sumber (unit kebun atau supplier luar), isinya sama dengan menu Budget Produksi Pabrik.
 * CPO dan PK tidak disimpan, di semua laporan dihitung dari rendemennya.
 */
function uxl_olah_tbs(&$ctx)
{
	$ctx['olah'] = array();
	if (count($ctx['sheet']['Produksi_Olah']) == 0) {
		return;
	}
	$kebun = $supplier = $sudah = $jumlah = array();
	foreach (uxl_ambil("select kodeorganisasi, namaorganisasi from organisasi where tipe='KEBUN' and length(kodeorganisasi)=4") as $bar) {
		$kebun[$bar['kodeorganisasi']] = trim(uxl_utf($bar['namaorganisasi']));
	}
	foreach (uxl_ambil("select supplierid, namasupplier from log_5supplier") as $bar) {
		$supplier[$bar['supplierid']] = trim(uxl_utf($bar['namasupplier']));
	}
	$ada = array();
	foreach ($ctx['kelompok'] as $daftar) {
		foreach ($daftar as $d) {
			$ada[$d['unit']] = 1;
		}
	}
	foreach (array_merge($ctx['umum'], $ctx['kapital']) as $x) {
		$ada[$x['unit']] = 1;
	}
	foreach ($ctx['sheet']['Produksi_Olah'] as &$b) {
		uxl_cek_unit($ctx, $b, false);
		$s = $b['sumber tbs'] = strtoupper($b['sumber tbs']);
		$b['nama sumber'] = isset($kebun[$s]) ? $kebun[$s] : (isset($supplier[$s]) ? $supplier[$s] : '');
		if ($s == '') {
			$b['error'][] = 'Sumber TBS kosong';
		} else if (!isset($kebun[$s]) and !isset($supplier[$s])) {
			$b['error'][] = 'Sumber TBS bukan unit kebun atau supplier yang terdaftar';
		}
		$kunci = $b['unit'] . '|' . $s;
		if (isset($sudah[$kunci])) {
			$b['error'][] = 'Sumber TBS sudah ada di baris ' . $sudah[$kunci];
		}
		$sudah[$kunci] = $b['no'];
		$ton = array();
		foreach (uxl_bulan() as $x) {
			$ton[] = $b['ton ' . $x];
		}
		if ($b['ton setahun'] == 0) {
			$b['ton setahun'] = array_sum($ton);
		}
		if (abs(array_sum($ton) - $b['ton setahun']) > 0.1) {
			$b['error'][] = 'Jumlah Ton Jan-Des tidak sama dengan Ton Setahun';
		}
		$b['ton cpo'] = $b['ton setahun'] * $b['oer'] / 100;
		$b['ton pk'] = $b['ton setahun'] * $b['ker'] / 100;
		if (array_sum($ton) <= 0) {
			if (count($b['error']) == 0) {
				$b['info'][] = 'Ton belum diisi, dilewati';
				$b['lewat'] = 1;
			}
			continue;
		}
		foreach (array('oer' => 'OER', 'ker' => 'KER') as $k => $nama) {
			if ($b[$k] <= 0 or $b[$k] > 100) {
				$b['error'][] = $nama . ' (%) harus diisi, lebih dari 0 sampai 100, contoh: 22.5';
			} else if ($b[$k] < 1) {
				$b['error'][] = $nama . ' (%) ditulis dalam persen, contoh 22.5, bukan 0.225';
			}
		}
		if (count($b['error']) == 0 and !isset($ada[$b['unit']])) {
			$b['error'][] = 'Isi juga biaya unit ini (Biaya_Pabrik, Biaya_Umum, atau Capex). Produksi olah tidak bisa disimpan tanpa biaya';
		}
		if (count($b['error']) > 0) {
			continue;
		}
		$ctx['unit'][$b['unit']] = 1;
		$kg = array();
		foreach ($ton as $x) {
			$kg[] = round($x * 1000, 2);
		}
		$ctx['olah'][] = array('unit' => $b['unit'], 'kodeunit' => isset($kebun[$s]) ? $s : 'tbsexternal', 'supplier' => $s, 'oer' => $b['oer'], 'ker' => $b['ker'], 'kg' => $kg);
		if (isset($kebun[$s])) {
			uxl_tambah($jumlah, $s, array_sum($kg));
		}
		$b['hasil'] = isset($kebun[$s]) ? 'TBS kebun ' . $s : 'TBS luar';
	}
	unset($b);

	# menu Budget Produksi Pabrik menolak olah yang melebihi budget produksi kebun. Di sini hanya catatan, karena kebun dan
	# pabrik di-upload orang yang berbeda dan urutannya bebas.
	if (count($jumlah) > 0) {
		$sumber = array_map('strval', array_keys($jumlah));
		$budget = array();
		foreach (uxl_ambil("select kodeunit, sum(totalkg) as kg from bgt_produksi_kebun where tahunbudget=? and kodeunit in (" . uxl_tanya(count($sumber)) . ") group by kodeunit", array_merge(array($ctx['thn']), $sumber)) as $bar) {
			$budget[$bar['kodeunit']] = (float)$bar['kg'];
		}
		foreach ($ctx['sheet']['Produksi_Olah'] as &$b) {
			$s = $b['sumber tbs'];
			if (!isset($jumlah[$s]) or count($b['error']) > 0 or isset($b['lewat'])) {
				continue;
			}
			if (empty($budget[$s])) {
				$b['info'][] = 'Budget produksi kebun ' . $s . ' tahun ' . $ctx['thn'] . ' belum ada, jadi belum bisa dibandingkan';
			} else if ($jumlah[$s] > $budget[$s] + 1) {
				$b['info'][] = 'TBS olah dari ' . $s . ' ' . number_format($jumlah[$s] / 1000, 2) . ' ton, melebihi budget produksi kebunnya ' . number_format($budget[$s] / 1000, 2) . ' ton';
			}
		}
		unset($b);
	}
}

/*
 * Kebutuhan_Bibit: pengadaan = pokok rencana tanam + sisipan - bibit sendiri. Kebutuhan yang lebih dari nol masuk
 * $ctx['kelompok'] sebagai material UXL_KODE_BIBIT pada kegiatan tanamnya, dibagi ke blok di divisi itu.
 * volume = kebutuhan total, jumlah = pengadaan. Bila cukup dari bibit sendiri, jumlah dan rupiahnya 0.
 */
function uxl_olah_bibit(&$ctx)
{
	$fase = array('TB' => 'LC-TB', 'TBM' => 'TBM', 'TM' => 'TM');
	$barang = uxl_barang($ctx['sheet']['Kebutuhan_Bibit']);
	foreach ($ctx['sheet']['Kebutuhan_Bibit'] as &$b) {
		$kg = $b['kegiatan tanam'];
		$ada = isset($ctx['m']['kegiatan'][$kg]);
		$b['nama kegiatan'] = $ada ? trim(uxl_utf($ctx['m']['kegiatan'][$kg]['namakegiatan'])) : '';
		$b['nama barang'] = '';
		uxl_cek_unit($ctx, $b, false);
		$b['divisi'] = strtoupper($b['divisi']);
		if (!isset($ctx['m']['divisi'][$b['unit']][$b['divisi']])) {
			$b['error'][] = $b['divisi'] == '' ? 'Divisi kosong' : 'Divisi tidak terdaftar di unit ini';
		}
		$butuh = $b['pokok rencana tb'] + $b['pokok sisipan'];
		$luar = max(0, $butuh - $b['bibit sendiri tersedia']);
		# kolom hitungan belum ada nilainya bila file belum pernah disimpan lewat Excel
		if (($b['total kebutuhan'] > 0 or $b['pengadaan bibit luar'] > 0) and (abs($b['total kebutuhan'] - $butuh) > 0.5 or abs($b['pengadaan bibit luar'] - $luar) > 0.5)) {
			$b['error'][] = 'Total Kebutuhan atau Pengadaan tidak sama dengan hitungannya, jangan mengganti rumus di kolom abu-abu';
		}
		$b['total kebutuhan'] = $butuh;
		$b['pengadaan bibit luar'] = $luar;
		if ($butuh <= 0) {
			$b['biaya bibit'] = 0;
			if (count($b['error']) == 0) {
				$b['lewat'] = 1;
			}
			continue;
		}
		if ($luar <= 0) {
			# file lama belum mengisi dua kolom ini bila tidak ada pengadaan
			if ($b['kode barang'] == '' or $kg == '') {
				$b['biaya bibit'] = 0;
				if (count($b['error']) == 0) {
					$b['info'][] = 'Kebutuhan bibit belum tersimpan, isi Kode Barang dan Kegiatan Tanam supaya bisa dimonitor';
					$b['lewat'] = 1;
				}
				continue;
			}
			$b['info'][] = 'Cukup dari bibit sendiri, yang disimpan hanya kebutuhannya (pengadaan 0)';
		}
		if ($b['kode barang'] == '') {
			$b['error'][] = 'Kode Barang bibit kosong';
		} else if (uxl_cek_barang($b, $barang) and 'M-' . substr($b['kode barang'], 0, 3) != UXL_KODE_BIBIT) {
			$b['error'][] = 'Kode Barang harus dari kelompok ' . substr(UXL_KODE_BIBIT, 2) . ' (kecambah dan bibit)';
		}
		if ($luar > 0 and $b['harga per pokok'] <= 0) {
			$b['error'][] = 'Harga per Pokok kosong, wajib diisi karena ada pengadaan bibit';
		}
		$rp = round($luar * $b['harga per pokok'], 2);
		if ($b['biaya bibit'] > 0 and abs($b['biaya bibit'] - $rp) > 1) {
			$b['error'][] = 'Biaya Bibit tidak sama dengan Pengadaan x Harga per Pokok';
		}
		$b['biaya bibit'] = $rp;
		$akun = '';
		if ($kg == '') {
			$b['error'][] = 'Kegiatan Tanam kosong';
		} else if (!$ada) {
			$b['error'][] = 'Kegiatan Tanam belum terdaftar';
		} else {
			$master = $ctx['m']['kegiatan'][$kg];
			$akun = trim((string)$master['noakun']);
			if ($master['status'] != '1') {
				$b['error'][] = 'Kegiatan Tanam tidak aktif';
			}
			if (!isset($fase[$master['kelompok']]) or strtoupper(trim((string)$master['satuan'])) != 'POKOK') {
				$b['error'][] = 'Kegiatan Tanam harus kegiatan TB, TBM, atau TM yang satuannya POKOK';
			}
			uxl_cek_akun($ctx, $b, $akun);
		}
		uxl_cek_kode($ctx, $b, UXL_KODE_BIBIT);
		if (count($b['error']) > 0) {
			continue;
		}
		$f = $fase[$master['kelompok']];

		# bibit yang juga diisi sebagai material di sheet biaya berisiko terhitung dua kali.
		# jadwal tanam: sebaran Fisik kegiatan yang sama pada unit itu
		$dobel = $pola = array();
		foreach ($ctx['sheet']['Biaya_Kebun'] as $x) {
			if (isset($x['lewat']) or ($x['unit'] != $b['unit'] and ($x['unit'] != 'PLASMA' or $b['unit'] == UXL_INTI))) {
				continue;
			}
			if ('M-' . substr($x['kode barang'], 0, 3) == UXL_KODE_BIBIT) {
				$dobel[] = (isset($x['tab']) ? $x['tab'] : 'Biaya_Kebun') . ' baris ' . $x['no'];
			}
			if ($x['kode kegiatan'] == $kg and count($pola) == 0 and isset($x['bobot']) and !isset($x['rata'])) {
				$pola = $x['bobot'];
			}
		}
		foreach ($ctx['sheet']['Material'] as $x) {
			if ($x['unit'] == $b['unit'] and 'M-' . substr($x['kode barang'], 0, 3) == UXL_KODE_BIBIT) {
				$dobel[] = 'Material baris ' . $x['no'];
			}
		}
		if (count($dobel) > 0) {
			$b['info'][] = 'Periksa, bibit unit ini juga diisi di sheet ' . implode(', ', $dobel) . '. Bila barangnya sama, hapus salah satu supaya tidak terhitung dua kali';
		}
		if (count($pola) == 0) {
			$pola = array_fill(0, 12, 1);
			if ($luar > 0) {
				$b['info'][] = 'Jadwal tanam (Fisik bulanan kegiatan ini) belum diisi, biaya bibit dibagi rata 12 bulan';
			}
		}
		if ($b['pokok rencana tb'] > 0 and $b['pokok sisipan'] > 0) {
			$b['info'][] = 'Bibit sisipan ikut kegiatan ini. Bila kegiatannya berbeda, pindahkan ke baris tambahan';
		}
		$ctx['unit'][$b['unit']] = 1;
		list($blok, $catatan) = uxl_dasar_divisi($ctx, $f, $b['unit'], $kg, $b['divisi']);
		if ($catatan != '') {
			$b['info'][] = $catatan;
		}
		$b['hasil'] = UXL_KODE_BIBIT . ' ' . $f . ': ' . (count($blok) == 1 ? key($blok) : count($blok) . ' lokasi');
		$kunci = $kg . '|' . UXL_KODE_BIBIT . '|' . $akun . '|' . $b['kode barang'] . '|';
		# bibit yang sama dari sheet biaya tergabung di baris ini, volumenya disamakan dengan jumlah barangnya
		foreach (isset($ctx['kelompok'][$kunci]) ? $ctx['kelompok'][$kunci] : array() as $i => $x) {
			if (!isset($x['label'])) {
				$ctx['kelompok'][$kunci][$i]['volume'] = $x['jumlah'];
			}
		}
		$ctx['kelompok'][$kunci][] = array(
			'unit' => $b['unit'], 'divisi' => $b['divisi'], 'label' => 'Kebutuhan Bibit', 'fase' => $f, 'rp' => $rp, 'volume' => $butuh, 'jumlah' => $luar, 'rotasi' => 1,
			'satuan' => $master['satuan'], 'satuanj' => $b['satuan barang'], 'bulan' => $pola, 'fisik' => $pola
		);
	}
	unset($b);
}

function uxl_olah_umum(&$ctx)
{
	$ctx['umum'] = array();
	$daftar = uxl_jenis();
	foreach ($ctx['sheet']['Biaya_Umum'] as &$b) {
		uxl_cek_unit($ctx, $b, false);
		$jam = array();
		if ($ctx['baru']) {
			$rincian = uxl_ambil_rinci($ctx, $b, $b['unit'] . '|UMUM|' . $b['no akun'], array('vra' => 'Alokasi_VRA'));
			foreach ($rincian['vra'] as $x) {
				uxl_tambah($jam, $x['vhc'], $x['hm']);
			}
		}
		uxl_cek_rupiah($b, true, true);
		if (rrt_req_kode($b['no akun'])) {
			uxl_cek_akun_baru($b);
		} else {
			uxl_cek_akun($ctx, $b, $b['no akun']);
		}
		uxl_cek_kode($ctx, $b, 'UMUM');
		if (count($b['error']) > 0) {
			continue;
		}
		if ($b['total'] <= 0) {
			$b['info'][] = 'Total nol, dilewati';
			$b['lewat'] = 1;
			continue;
		}
		if (isset($b['rata'])) {
			$ctx['umumrata'] = isset($ctx['umumrata']) ? $ctx['umumrata'] + 1 : 1; # biaya umum memang umumnya rata, cukup disebut sekali
		}
		$ctx['unit'][$b['unit']] = 1;
		$rinci = array();
		foreach (array('tk' => 'TK', 'material' => 'Material', 'vra' => 'VRA', 'kontrak' => 'Kontrak') as $k => $label) {
			if ($b[$k] > 0) {
				$rinci[] = $label . ' ' . number_format($b[$k], 0, ',', '.');
			}
		}
		# HM per kendaraan ikut disimpan supaya bisa ditarik lagi ke Excel
		$teksjam = array();
		foreach ($jam as $v => $x) {
			$teksjam[] = $v . '=' . round($x, 5);
		}
		$ctx['umum'][] = array(
			'unit' => $b['unit'], 'tipe' => $daftar[$ctx['jenis']]['tipe'], 'akun' => $b['no akun'],
			'rp' => round($b['total'], 2), 'bulan' => $b['bulan'], 'keterangan' => rrt_umum_ket($b['no akun'], $b['nama akun'] . (count($teksjam) > 0 ? ' [HM ' . implode(';', $teksjam) . ']' : '') . ' (' . implode(', ', $rinci) . ')')
		);
	}
	unset($b);
	if (isset($ctx['umumrata'])) {
		$ctx['umum_info'][] = 'Biaya_Umum: ' . $ctx['umumrata'] . ' akun tanpa % per bulan dibagi rata 12 bulan.';
	}
}

function uxl_olah_capex(&$ctx)
{
	$ctx['kapital'] = array();
	$barang = uxl_barang($ctx['sheet']['Capex']);
	foreach ($ctx['sheet']['Capex'] as &$b) {
		uxl_cek_unit($ctx, $b, true);
		if ($b['total'] == 0) {
			$b['total'] = round($b['qty'] * $b['harga satuan'], 2); # nilai rumusnya belum dihitung Excel
		}
		if ($b['total'] > 0 and array_sum(uxl_bulanan($b, 'rp ')) <= 0) {
			$b['error'][] = 'Rp per bulan kosong, isi di bulan rencana belinya';
		}
		uxl_cek_rupiah($b, false);
		uxl_cek_akun($ctx, $b, $b['no akun']);
		if (rrt_req_kode($b['kode barang'])) {
			# capex baru dengan kode request: tidak dicek ke master barang, ditandai BARU
			if (strlen($b['kode barang']) > 12 or !preg_match('/^[A-Za-z0-9_\-]+$/D', $b['kode barang'])) {
				$b['error'][] = 'Kode request barang hanya boleh huruf, angka, _ dan -, paling panjang 12';
			}
			$b['info'][] = 'Capex baru dengan kode request ' . $b['kode barang'] . ', ditandai BARU. Tidak terbaca di pengecekan budget saat PP sampai diganti ke kode barang asli';
		} else if (uxl_cek_barang($b, $barang)) {
			if ($b['nama item'] == '') {
				$b['nama item'] = $b['nama barang'];
			}
		} else if ($b['kode barang'] == '') {
			$b['info'][] = 'Kode Barang kosong: capex ini ditandai BARU dan tidak terbaca di pengecekan budget saat PP';
		}
		if ($b['nama item'] == '') {
			$b['error'][] = 'Nama Item kosong';
		}
		if ($b['qty'] <= 0) {
			$b['error'][] = 'Qty harus lebih dari nol';
		}
		if (abs($b['qty'] * $b['harga satuan'] - $b['total']) > UXL_TOLERANSI) {
			$b['error'][] = 'Qty x Harga Satuan tidak sama dengan Total';
		}
		$pilihan = isset($ctx['m']['asetakun'][$b['no akun']]) ? $ctx['m']['asetakun'][$b['no akun']] : array();
		$aset = null;
		if ($b['jenis aset'] == '') {
			if (count($pilihan) == 1) {
				$aset = $pilihan[0];
				$b['info'][] = 'Jenis Aset otomatis: ' . $aset['kodetipe'] . ' - ' . $aset['namatipe'];
			} else if (count($pilihan) == 0) {
				$b['error'][] = 'Akun ' . $b['no akun'] . ' belum dipasangkan ke jenis aset mana pun, isi kolom Jenis Aset';
			} else {
				$nama = array();
				foreach ($pilihan as $p) {
					$nama[] = $p['kodetipe'] . ' = ' . $p['namatipe'];
				}
				$b['error'][] = 'Isi kolom Jenis Aset, pilihan untuk akun ini: ' . implode('; ', $nama);
			}
		} else {
			$isi = strtoupper($b['jenis aset']);
			if (isset($ctx['m']['aset'][$isi])) {
				$aset = $ctx['m']['aset'][$isi];
			} else {
				foreach (array_merge($pilihan, array_values($ctx['m']['aset'])) as $p) {
					if ($aset === null and strtoupper(trim($p['namatipe'])) == $isi) {
						$aset = $p;
					}
				}
			}
			if ($aset === null) {
				$b['error'][] = 'Jenis Aset tidak terdaftar atau tidak aktif';
			} else if ($aset['akunaset'] != $b['no akun']) {
				if (count($pilihan) > 0) {
					$b['error'][] = 'Jenis Aset ' . $aset['kodetipe'] . ' memakai akun ' . $aset['akunaset'] . ', bukan ' . $b['no akun'];
				} else {
					$b['info'][] = 'Di laporan akan masuk akun ' . $aset['akunaset'] . ' (akun jenis aset ' . $aset['kodetipe'] . ')';
				}
			}
		}
		$bobot = array($b['unit'] => 1);
		if ($b['unit'] == 'PLASMA') {
			list($bobot, $catatan) = uxl_dasar_plasma($ctx, 'CAPEX');
			if (count($bobot) == 0) {
				$b['error'][] = 'Tidak ada Ha Planted plasma di sheet Areal untuk membagi capex';
			}
			foreach ($bobot as $unit => $x) {
				if (!isset($ctx['milik'][$unit])) {
					$b['error'][] = 'Unit ' . $unit . ' tidak termasuk akses anda';
				}
			}
		}
		if (count($b['error']) > 0) {
			continue;
		}
		if ($b['total'] <= 0) {
			$b['info'][] = 'Total nol, dilewati';
			$b['lewat'] = 1;
			continue;
		}
		$ket = $b['nama item'];
		foreach (array('spesifikasi', 'keterangan kegunaan') as $k) {
			if ($b[$k] != '' and $b[$k] != '-' and $b[$k] != '0') {
				$ket .= ' - ' . $b[$k];
			}
		}
		$rp = uxl_bagi($b['total'], $bobot, 2);
		$qty = uxl_bagi($b['qty'], $bobot, 4);
		foreach ($rp as $unit => $x) {
			$ctx['unit'][$unit] = 1;
			$ctx['kapital'][] = array(
				'unit' => $unit, 'jenis' => $aset['kodetipe'], 'aruskas' => isset($ctx['m']['aruskas'][$aset['akunak']]) ? $ctx['m']['aruskas'][$aset['akunak']] : '',
				'keterangan' => $ket, 'barang' => $b['kode barang'], 'qty' => $qty[$unit], 'harga' => $b['harga satuan'], 'rp' => $x, 'bulan' => $b['bulan']
			);
		}
		$b['hasil'] = count($bobot) > 1 ? 'Dibagi ke ' . implode(', ', array_keys($bobot)) : $aset['kodetipe'];
	}
	unset($b);
}

function uxl_olah_produksi(&$ctx)
{
	$ctx['produksi'] = array();
	$sudah = array();
	foreach ($ctx['sheet']['Produksi'] as &$b) {
		uxl_cek_unit($ctx, $b, false);
		$kunci = $b['unit'] . '|' . $b['divisi'];
		if (isset($sudah[$kunci])) {
			$b['error'][] = 'Divisi sudah ada di baris ' . $sudah[$kunci];
		}
		$sudah[$kunci] = $b['no'];
		$ton = array();
		foreach (uxl_bulan() as $x) {
			$ton[] = $b['ton ' . $x];
		}
		if ($b['ton setahun'] == 0) {
			$b['ton setahun'] = array_sum($ton);
		}
		if (abs(array_sum($ton) - $b['ton setahun']) > 0.1) {
			$b['error'][] = 'Jumlah Ton Jan-Des tidak sama dengan Ton Setahun';
		}
		$luas = array();
		$divisi = uxl_divisi($ctx, $b);
		if (isset($ctx['luas']['TM'][$b['unit']])) {
			foreach ($ctx['luas']['TM'][$b['unit']] as $kode => $ha) {
				if (in_array(substr($kode, 0, 6), $divisi)) {
					$luas[$kode] = $ha;
				}
			}
		}
		if (array_sum($ton) > 0 and array_sum($luas) <= 0 and count($b['error']) == 0) {
			$b['error'][] = 'Tidak ada blok TM di sheet Areal untuk divisi ini';
		}
		if (count($b['error']) > 0) {
			continue;
		}
		if (array_sum($ton) <= 0) {
			$b['info'][] = 'Ton belum diisi, dilewati';
			$b['lewat'] = 1;
			continue;
		}
		$ctx['unit'][$b['unit']] = 1;
		foreach ($luas as $kode => $ha) {
			if (!isset($ctx['produksi'][$kode])) {
				$ctx['produksi'][$kode] = array('unit' => $b['unit'], 'kg' => array_fill(0, 12, 0));
			}
		}
		foreach ($ton as $i => $x) {
			foreach (uxl_bagi($x * 1000, $luas, 2) as $kode => $kg) {
				$ctx['produksi'][$kode]['kg'][$i] += $kg;
			}
		}
		$b['hasil'] = count($luas) . ' blok TM';
	}
	unset($b);
}

/* =====================================================================================
 * CEK TERHADAP DATA YANG SUDAH ADA
 * ===================================================================================== */
function uxl_sudah_tutup($tahun, $unit)
{
	$in = uxl_tanya(count($unit));
	$isi = array_merge(array($tahun), $unit);
	$hasil = array();
	$cek = array(
		'budget biaya' => "select distinct left(kodeorg,4) as unit from bgt_budget where tahunbudget=? and left(kodeorg,4) in (" . $in . ") and (tipebudget in ('ESTATE','HOLDING','MILL','KANWIL') or (tipebudget='TRK' and keterangan2='" . UXL_TANDA . "')) and pta='BGT' and tutup='1'",
		'capex' => "select distinct kodeunit as unit from bgt_kapital where tahunbudget=? and kodeunit in (" . $in . ") and pta='BGT' and tutup='1'",
		'areal blok' => "select distinct left(kodeblok,4) as unit from bgt_blok where tahunbudget=? and left(kodeblok,4) in (" . $in . ") and closed='1'",
		'produksi' => "select distinct kodeunit as unit from bgt_produksi_kebun where tahunbudget=? and kodeunit in (" . $in . ") and tutup='1'",
		'produksi olah' => "select distinct millcode as unit from bgt_produksi_pks where tahunbudget=? and millcode in (" . $in . ") and tutup='1'"
	);
	foreach ($cek as $nama => $sql) {
		foreach (uxl_ambil($sql, $isi) as $bar) {
			$hasil[] = $nama . ' ' . $bar['unit'];
		}
	}
	return $hasil;
}

# syarat baris bgt_blok milik menu ini (3 tanda tanya: tanda, tanda)
function uxl_syarat_blok()
{
	return "(exists (select 1 from bgt_budget x where x.tahunbudget=b.tahunbudget and x.kodeorg=b.kodeblok and x.keterangan2=?)
		or exists (select 1 from bgt_produksi_kebun y where y.tahunbudget=b.tahunbudget and y.kodeblok=b.kodeblok and y.jenisbudget=?)
		or (b.tahunbudget, left(b.kodeblok,4), b.lastupdate) in (
			select w.tahunbudget, left(w.kodeorg,4), w.lastupdate from bgt_budget w where w.keterangan2='" . UXL_TANDA . "'
			union select w.tahunbudget, w.kodeunit, w.lastupdate from bgt_kapital w where w.keterangan2='" . UXL_TANDA . "'
			union select w.tahunbudget, w.kodeunit, w.lastupdate from bgt_produksi_kebun w where w.jenisbudget='" . UXL_TANDA . "'"
		# unit yang baru punya Areal dari form (belum ada baris budget): waktunya dicatat di bgt_upload_log
		. (uxl_areal_ada_log() ? " union select l.tahunbudget, l.kodeunit, cast(l.kode as datetime) from bgt_upload_log l where l.bagian='AREAL'" : '') . "))";
}

# syarat baris bgt_produksi_pks (nama lain b) milik menu ini. Upload selalu menyimpannya bersama minimal satu baris biaya atau capex.
function uxl_syarat_olah()
{
	return "(b.tahunbudget, b.millcode, b.lastupdate) in (
			select w.tahunbudget, left(w.kodeorg,4), w.lastupdate from bgt_budget w where w.keterangan2='" . UXL_TANDA . "'
			union select w.tahunbudget, w.kodeunit, w.lastupdate from bgt_kapital w where w.keterangan2='" . UXL_TANDA . "')";
}

/*
 * Sheet VRA disimpan ke tabel menu Budget Traksi: bgt_budget tipe TRK per kendaraan per komponen, dan bgt_vhc_jam untuk HM per unit.
 * Hanya bila unit inti ikut diupload. Di file unit plasma saja, sheet VRA hanya dipakai sebagai tarif.
 */
function uxl_hasil_vra(&$ctx)
{
	$jam0 = $ctx['jam'];
	$ctx['jam'] = array();
	if (count($ctx['vra']) == 0) {
		return;
	}
	foreach ($ctx['vra'] as $vhc => $v) {
		if (!isset($ctx['milik'][$v['unit']]) or !$ctx['inti'] or $v['total'] <= 0) {
			continue;
		}
		$ctx['unit'][$v['unit']] = 1;
		$traksi = (isset($ctx['m']['vhc'][$vhc]) and $ctx['m']['vhc'][$vhc]['traksi'] != '') ? $ctx['m']['vhc'][$vhc]['traksi'] : $v['unit'] . 'TK';
		foreach (rrt_komponen_vra() as $k => $x) {
			if ($v['nilai'][$k] > 0) {
				$ctx['trk'][] = array('unit' => $v['unit'], 'traksi' => $traksi, 'vhc' => $vhc, 'kode' => uxl_kode_vra($k, $v['jenis']), 'akun' => $x[1], 'rp' => $v['nilai'][$k], 'bulan' => $v['bulan'],
					'ket' => 'Upload Excel VRA|' . $x[2] . '|' . $v['jenis'] . '|' . ($v['baru'] ? $v['nama'] : ''));
			}
		}
		# HM per unit mengikuti Alokasi_VRA, sisanya (biaya umum dan yang belum dialokasikan) di unit pemilik kendaraan
		$jam = array();
		foreach (array_keys($ctx['m']['org']) as $u) {
			if ($u != $v['unit'] and isset($jam0[$vhc . '|' . $u])) {
				$jam[$u] = $jam0[$vhc . '|' . $u];
			}
		}
		$sisa = $v['hm'] - array_sum($jam);
		if ($sisa > 0) {
			$jam[$v['unit']] = $sisa;
		}
		foreach ($jam as $u => $n) {
			$ctx['jam'][] = array('vhc' => $vhc, 'unit' => $u, 'jam' => $n, 'traksi' => $traksi, 'bulan' => $v['bulan']);
		}
	}
	if (!$ctx['inti']) {
		$ctx['umum_info'][] = 'Sheet VRA di file ini hanya dipakai sebagai tarif Rp/HM. Budget kendaraan disimpan lewat file unit ' . UXL_INTI . '.';
	}
}

# syarat baris bgt_vhc_jam (nama lain j) milik menu ini. Tabelnya tidak punya kolom keterangan, jadi dikenali dari budget TRK upload
# untuk kendaraan yang sama yang disimpan pada waktu yang sama.
function uxl_syarat_jam()
{
	return "exists (select 1 from bgt_budget w where w.tahunbudget=j.tahunbudget and w.kodevhc=j.kodevhc and w.tipebudget='TRK' and w.keterangan2='" . UXL_TANDA . "' and w.lastupdate=j.lastupdate)";
}

# kendaraan di sheet VRA tidak boleh sudah punya budget atau jam dari menu Budget Traksi, supaya Rp/HM tidak dobel
function uxl_cek_traksi(&$ctx)
{
	$vhc = array();
	foreach (array_merge($ctx['trk'], $ctx['jam']) as $x) {
		$vhc[$x['vhc']] = $x['vhc'];
	}
	if (count($vhc) == 0) {
		return;
	}
	$in = uxl_tanya(count($vhc));
	$isi = array_merge(array($ctx['thn']), array_values($vhc));
	foreach (array(
		'Budget Traksi' => "select distinct b.kodevhc from bgt_budget b where b.tahunbudget=? and b.kodevhc in (" . $in . ") and b.tipebudget='TRK' and (b.keterangan2 is null or b.keterangan2<>'" . UXL_TANDA . "')",
		'Total Jam Kendaraan' => "select distinct j.kodevhc from bgt_vhc_jam j where j.tahunbudget=? and j.kodevhc in (" . $in . ") and not " . uxl_syarat_jam()
	) as $menu => $sql) {
		$ada = array();
		foreach (uxl_ambil($sql, $isi) as $bar) {
			$ada[] = $bar['kodevhc'];
		}
		if (count($ada) > 0) {
			uxl_salah($ctx, 'Kendaraan ' . implode(', ', $ada) . ' sudah diisi lewat menu ' . $menu . ' tahun ' . $ctx['thn'] . '. Hapus dulu di menu tersebut.');
		}
	}
}

# jam per kendaraan dibanding jam yang disediakan di menu Total Jam Kendaraan, hanya bila sudah diisi di sana
function uxl_cek_jam(&$ctx)
{
	if ($ctx['baru']) {
		uxl_cek_traksi($ctx); # jam dari sheet VRA dibandingkan lewat sisa HM di uxl_rinci_vra()
		return;
	}
	$jam = array();
	foreach ($ctx['kelompok'] as $kunci => $daftar) {
		$x = explode('|', $kunci);
		foreach ($x[4] == '' ? array() : $daftar as $d) {
			uxl_tambah($jam, $x[4] . '|' . $d['unit'], $d['jumlah']);
		}
	}
	if (count($jam) == 0) {
		return;
	}
	foreach (uxl_ambil("select kodevhc, unitalokasi, sum(jumlahjam) as jam from bgt_vhc_jam where tahunbudget=? group by kodevhc, unitalokasi", array($ctx['thn'])) as $bar) {
		$k = $bar['kodevhc'] . '|' . $bar['unitalokasi'];
		if (isset($jam[$k]) and $jam[$k] > $bar['jam'] + 0.01) {
			$ctx['umum_info'][] = 'Kendaraan ' . $bar['kodevhc'] . ' di unit ' . $bar['unitalokasi'] . ': jam di file ' . number_format($jam[$k], 2) . ', yang tersedia di menu Total Jam Kendaraan ' . number_format($bar['jam'], 2) . '.';
		}
	}
}

function uxl_cek_database(&$ctx)
{
	uxl_cek_jam($ctx);
	$unit = array_keys($ctx['unit']);
	if (count($unit) == 0) {
		return;
	}
	$tutup = uxl_sudah_tutup($ctx['thn'], $unit);
	if (count($tutup) > 0) {
		uxl_salah($ctx, 'Budget ' . $ctx['thn'] . ' sudah ditutup: ' . implode(', ', $tutup) . '.');
	}
	# data dari menu lain dengan kunci blok yang sama tidak boleh tertimpa
	$bentrok = array();
	$in = uxl_tanya(count($unit));
	foreach (uxl_ambil("select b.kodeblok from bgt_blok b where b.tahunbudget=? and left(b.kodeblok,4) in (" . $in . ") and not " . uxl_syarat_blok(), array_merge(array($ctx['thn']), $unit, array(UXL_TANDA, UXL_TANDA))) as $bar) {
		if (isset($ctx['blok'][$bar['kodeblok']])) {
			$bentrok['Budget Blok'][] = $bar['kodeblok'];
		}
	}
	foreach (uxl_ambil("select kodeblok from bgt_produksi_kebun where tahunbudget=? and kodeunit in (" . $in . ") and jenisbudget<>?", array_merge(array($ctx['thn']), $unit, array(UXL_TANDA))) as $bar) {
		if (isset($ctx['produksi'][$bar['kodeblok']])) {
			$bentrok['Budget Produksi Kebun'][] = $bar['kodeblok'];
		}
	}
	$olah = array();
	foreach ($ctx['olah'] as $o) {
		$olah[$o['unit'] . '|' . $o['supplier']] = 1;
	}
	$lain = array();
	foreach (uxl_ambil("select b.millcode, b.kodesupplier, b.kgolah from bgt_produksi_pks b where b.tahunbudget=? and b.millcode in (" . $in . ") and not " . uxl_syarat_olah(), array_merge(array($ctx['thn']), $unit)) as $bar) {
		if (isset($olah[$bar['millcode'] . '|' . strtoupper($bar['kodesupplier'])])) {
			uxl_salah($ctx, 'TBS olah dari ' . $bar['kodesupplier'] . ' sudah diisi lewat menu Budget Produksi Pabrik. Hapus dulu di menu tersebut.');
		} else {
			uxl_tambah($lain, $bar['millcode'], $bar['kgolah']);
		}
	}
	foreach ($lain as $u => $kg) {
		$ctx['umum_info'][] = 'Unit ' . $u . ' sudah punya TBS olah ' . number_format($kg / 1000, 2) . ' ton dari menu Budget Produksi Pabrik. Data itu tidak diganti dan akan ikut terjumlah di laporan.';
	}
	foreach ($bentrok as $menu => $blok) {
		uxl_salah($ctx, count($blok) . ' blok sudah diisi lewat menu ' . $menu . ' (mis. ' . implode(', ', array_slice($blok, 0, 3)) . '). Hapus dulu di menu tersebut.');
	}
	# budget lain tidak diganti, hanya diberi tahu karena akan menambah total laporan
	$lain = uxl_ambil("select left(kodeorg,4) as unit, count(*) as jml, sum(rupiah) as rp from bgt_budget where tahunbudget=? and left(kodeorg,4) in (" . $in . ")
		and tipebudget in ('ESTATE','HOLDING','MILL','KANWIL') and pta='BGT' and (keterangan2 is null or keterangan2<>?) group by left(kodeorg,4)", array_merge(array($ctx['thn']), $unit, array(UXL_TANDA)));
	foreach ($lain as $bar) {
		$ctx['umum_info'][] = 'Unit ' . $bar['unit'] . ' sudah punya ' . number_format($bar['jml']) . ' baris budget dari menu lain (Rp ' . number_format($bar['rp']) . '). Data itu tidak diganti dan akan ikut terjumlah di laporan.';
	}
	$lama = uxl_ambil("select left(kodeorg,4) as unit, count(*) as jml from bgt_budget where tahunbudget=? and left(kodeorg,4) in (" . $in . ") and keterangan2=? group by left(kodeorg,4)", array_merge(array($ctx['thn']), $unit, array(UXL_TANDA)));
	if (count($lama) > 0) {
		$kode = array();
		foreach ($lama as $bar) {
			$kode[] = $bar['unit'];
		}
		$ctx['umum_info'][] = 'Upload sebelumnya untuk unit ' . implode(', ', $kode) . ' akan diganti.';
		$ctx['editan'] = uxl_ubah_jumlah($ctx['thn'], $kode);
	}
}

/* =====================================================================================
 * HITUNG BARIS BUDGET PER BLOK, dan tulis bila $tulis diisi
 * ===================================================================================== */
function uxl_hasil_budget(&$ctx, $tulis)
{
	$ringkas = array('baris' => 0, 'unit' => array(), 'divisi' => array(), 'bulan' => array_fill(0, 12, 0), 'tanpa_aruskas' => array());
	foreach ($ctx['kelompok'] as $kunci => $daftar) {
		list($kg, $kode, $akun, $barang, $vhc) = explode('|', $kunci);
		$desimal = ($barang == '' and $vhc == '') ? 2 : 5;
		$hasil = array();
		foreach ($daftar as $d) {
			list($bobot, $catatan) = isset($d['lokasi']) ? array($d['lokasi'], '') : uxl_dasar_divisi($ctx, $d['fase'], $d['unit'], $kg, isset($d['divisi']) ? $d['divisi'] : '');
			$label = isset($d['label']) ? $d['label'] : $d['fase'];
			$rp = uxl_bagi($d['rp'], $bobot, 2);
			$volume = uxl_bagi($d['volume'], $bobot, 5);
			$jumlah = uxl_bagi($d['jumlah'], $bobot, $desimal);
			foreach ($rp as $lokasi => $x) {
				if ($x <= 0 and $volume[$lokasi] <= 0) {
					continue;
				}
				$bl = uxl_bagi_bulan($x, $d['bulan']);
				$fs = uxl_bagi_bulan($jumlah[$lokasi], $d['fisik'], $d['bulan'], $desimal);
				if (!isset($hasil[$lokasi])) {
					$hasil[$lokasi] = array('unit' => $d['unit'], 'tipe' => isset($d['tipe']) ? $d['tipe'] : 'ESTATE', 'ket' => isset($d['ket']) ? $d['ket'] : '', 'fase' => array(), 'rp' => 0, 'volume' => 0, 'jumlah' => 0, 'rotasi' => $d['rotasi'], 'satuan' => $d['satuan'], 'satuanj' => $d['satuanj'], 'bl' => array_fill(0, 12, 0), 'fs' => array_fill(0, 12, 0));
				}
				$h = &$hasil[$lokasi];
				$h['fase'][$label] = $label;
				$h['rp'] += $x;
				$h['volume'] += $volume[$lokasi];
				$h['jumlah'] += $jumlah[$lokasi];
				for ($i = 0; $i < 12; $i++) {
					$h['bl'][$i] += $bl[$i];
					$h['fs'][$i] += $fs[$i];
				}
				unset($h);
			}
		}
		$aruskas = ($kode != 'VHC' and isset($ctx['m']['aruskas'][$akun])) ? $ctx['m']['aruskas'][$akun] : '';
		if ($aruskas == '' and $kode != 'VHC') {
			$ringkas['tanpa_aruskas'][$akun] = $akun;
		}
		foreach ($hasil as $lokasi => $h) {
			$ringkas['baris']++;
			uxl_tambah($ringkas['unit'], $h['unit'], $h['rp']);
			uxl_tambah($ringkas['divisi'], strlen($lokasi) == 4 ? $lokasi . ' (level unit)' : substr($lokasi, 0, 6), $h['rp']);
			for ($i = 0; $i < 12; $i++) {
				$ringkas['bulan'][$i] += $h['bl'][$i];
			}
			if ($tulis !== null) {
				$region = substr($kode, 0, 2) == 'M-' && isset($ctx['m']['region'][$h['unit']]) ? $ctx['m']['region'][$h['unit']] : null;
				$tulis->tambah(array(
					$ctx['thn'], $lokasi, '', '', $h['tipe'], $kode, ($kg == '' or rrt_req_kode($kg)) ? null : $kg, $akun, $aruskas, uxl_angka_db($h['volume'], 5), uxl_db(substr($h['satuan'], 0, 15)),
					uxl_angka_db($h['rp']), $vhc == '' ? null : $vhc, $barang == '' ? null : $barang, $h['rotasi'], $region, $_SESSION['standard']['userid'], uxl_angka_db($h['jumlah'], 5), uxl_db(substr($h['satuanj'], 0, 15)),
					uxl_db(($h['ket'] != '' ? $h['ket'] : 'Upload Excel ' . implode(', ', $h['fase']) . ((isset($h['fase']['LC-TB']) and !isset($h['fase']['Kebutuhan Bibit']) and isset($ctx['tb_ket'][$lokasi])) ? '|' . implode(';', $ctx['tb_ket'][$lokasi]) : ''))
						. (rrt_req_kode($kg) ? rrt_req_ket($kg, isset($ctx['req'][$kg]) ? $ctx['req'][$kg]['nama'] : '') : '')
						. ((rrt_brg_kode($barang) and isset($ctx['brg'][$barang])) ? rrt_brg_ket($ctx['brg'][$barang]['nama']) : '')), UXL_TANDA
				), $h['bl'], $h['fs']);
			}
		}
	}
	return $ringkas;
}

/* =====================================================================================
 * SIMPAN
 * ===================================================================================== */
# menulis bgt_budget dan bgt_distribusi berpasangan, per 200 baris
class UxlPenulisBudget
{
	private $antri = array();
	private $langkah = 1;
	private $waktu;
	public $jumlah = 0;

	public function __construct($waktu)
	{
		$this->waktu = $waktu;
		$bar = uxl_ambil("select @@auto_increment_increment as langkah");
		$this->langkah = max(1, (int)$bar[0]['langkah']);
	}

	public function tambah($budget, $rp, $fisik)
	{
		$this->antri[] = array($budget, $rp, $fisik);
		if (count($this->antri) >= 200) {
			$this->kirim();
		}
	}

	public function kirim()
	{
		global $owlPDO;
		if (count($this->antri) == 0) {
			return;
		}
		$isi = array();
		foreach ($this->antri as $a) {
			foreach ($a[0] as $x) {
				$isi[] = $x;
			}
			$isi[] = $this->waktu;
		}
		uxl_query("insert into bgt_budget (tahunbudget,kodeorg,dept,kodews,tipebudget,kodebudget,kegiatan,noakun,aruskas,volume,satuanv,rupiah,kodevhc,kodebarang,rotasi,regional,updateby,jumlah,satuanj,keterangan,keterangan2,notransaksi,lastupdate)
			values " . implode(',', array_fill(0, count($this->antri), '(' . uxl_tanya(21) . ",'',?)")), $isi);
		# satu perintah insert multi baris mendapat nomor berurutan, nomor pertama = lastInsertId
		$kunci = (int)$owlPDO->lastInsertId();
		$isi = array();
		foreach ($this->antri as $a) {
			$isi[] = $kunci;
			for ($i = 0; $i < 12; $i++) {
				$isi[] = uxl_angka_db($a[1][$i]);
				$isi[] = uxl_angka_db($a[2][$i], 5);
			}
			$isi[] = $_SESSION['standard']['userid'];
			$kunci += $this->langkah;
		}
		$kolom = '';
		for ($i = 1; $i <= 12; $i++) {
			$kolom .= sprintf(',rp%02d,fis%02d', $i, $i);
		}
		uxl_query("insert into bgt_distribusi (kunci" . $kolom . ",updateby) values " . implode(',', array_fill(0, count($this->antri), '(' . uxl_tanya(26) . ')')), $isi);
		$this->jumlah += count($this->antri);
		$this->antri = array();
	}
}

function uxl_simpan(&$ctx)
{
	$unit = array_keys($ctx['unit']);
	# kunci baris lama supaya dua orang tidak menyimpan unit yang sama bersamaan
	uxl_query("select kodeorganisasi from organisasi where kodeorganisasi in (" . uxl_tanya(count($unit)) . ") for update", $unit);
	$tutup = uxl_sudah_tutup($ctx['thn'], $unit);
	if (count($tutup) > 0) {
		throw new UxlException('Budget sudah ditutup: ' . implode(', ', $tutup) . '.');
	}
	$fase = $ctx['jenis'] == 'KEBUN' ? uxl_fase_upload($ctx) : array();
	uxl_hapus_data($ctx['thn'], $unit);
	list($hasil, $ringkas) = uxl_tulis($ctx);
	uxl_cek_simpan($ctx, $unit, $ringkas);
	foreach ($fase as $u => $x) {
		uxl_fase_catat_upload($ctx['thn'], $u, $x[0], $x[3], $ctx);
	}
	return $hasil;
}

# tulis isi file ke tabel budget. Dipakai Simpan, dan dashboard Preview dengan tabel sementara (uxl_dasbor_preview()).
function uxl_tulis(&$ctx)
{
	$user = $_SESSION['standard']['userid'];
	$hasil = array('kapital' => 0, 'blok' => 0, 'produksi' => 0, 'olah' => 0);

	# baris yang diubah dari tampilan Lihat tetap memakai waktu upload aslinya (lib/bgtUbahBudget.php)
	$waktu = isset($ctx['waktu']) ? array(array('waktu' => $ctx['waktu'])) : uxl_ambil("select now() as waktu");
	$waktu = $waktu[0]['waktu'];
	$tulis = new UxlPenulisBudget($waktu);
	$ringkas = uxl_hasil_budget($ctx, $tulis);
	foreach ($ctx['umum'] as $u) {
		$tulis->tambah(array(
			$ctx['thn'], $u['unit'], 'ADM', '', $u['tipe'], 'UMUM', null, rrt_req_kode($u['akun']) ? null : $u['akun'], isset($ctx['m']['aruskas'][$u['akun']]) ? $ctx['m']['aruskas'][$u['akun']] : '', 0, null,
			uxl_angka_db($u['rp']), '', '', null, isset($ctx['m']['region'][$u['unit']]) ? $ctx['m']['region'][$u['unit']] : null, $user, 0, '', uxl_db($u['keterangan']), UXL_TANDA
		), uxl_bagi_bulan($u['rp'], $u['bulan']), array_fill(0, 12, 0));
	}
	uxl_tulis_vra($ctx, $tulis, $waktu);
	$tulis->kirim();
	$hasil['budget'] = $tulis->jumlah;

	foreach ($ctx['kapital'] as $k) {
		$isi = array($ctx['thn'], $k['unit'], $k['jenis'], $k['aruskas'], $k['barang'], uxl_db($k['keterangan']), UXL_TANDA, (string)$k['qty'], uxl_angka_db($k['harga']), uxl_angka_db($k['rp']));
		foreach (uxl_bagi_bulan($k['rp'], $k['bulan']) as $x) {
			$isi[] = uxl_angka_db($x);
		}
		$isi[] = $user;
		$isi[] = $k['unit'];
		$isi[] = $waktu;
		uxl_query("insert into bgt_kapital (tahunbudget,kodeunit,jeniskapital,aruskas,kodebarang,keterangan,keterangan2,jumlah,hargasatuan,hargatotal,k01,k02,k03,k04,k05,k06,k07,k08,k09,k10,k11,k12,updateby,lokasi,notransaksi,lastupdate)
			values (" . uxl_tanya(24) . ",'',?)", $isi);
		$hasil['kapital']++;
	}

	foreach ($ctx['blok'] as $kode => $b) {
		# waktu mengubah satu baris, areal yang sudah tersimpan tidak ditulis lagi (hanya blok bibitan yang belum ada)
		if (isset($ctx['waktu']) and count(uxl_ambil("select kodeblok from bgt_blok where tahunbudget=? and kodeblok=?", array($ctx['thn'], $kode))) > 0) {
			continue;
		}
		uxl_query("insert into bgt_blok (tahunbudget,kodeblok,hathnlalu,hamutasi,hathnini,pokokthnlalu,pokokmutasi,pokokthnini,statusblok,topografi,thntnm,hanonproduktif,updateby,closed,sumber,pokokproduksi,lcthnini,intiplasma,lastupdate)
			values (?,?,?,?,?,?,?,?,?,?,?,0,?,0,'LAMA',?,?,?,?)", array(
			$ctx['thn'], $kode, $b['halalu'], round($b['ha'] - $b['halalu'], 2), $b['ha'], $b['pokoklalu'], $b['pokok'] - $b['pokoklalu'], $b['pokok'],
			$b['status'], $b['topografi'], $b['tt'], $user, $b['pokok'], $b['lc'], $b['intiplasma'], $waktu
		));
		$hasil['blok']++;
	}

	foreach ($ctx['produksi'] as $kode => $p) {
		# Excel tidak membedakan kg netto dan bruto, keduanya diisi sama
		$total = uxl_angka_db(array_sum($p['kg']));
		$isi = array($ctx['thn'], $p['unit'], $kode, $ctx['blok'][$kode]['tt'], $ctx['blok'][$kode]['intiplasma'], $total, $total);
		$kolom = '';
		for ($i = 1; $i <= 12; $i++) {
			$kolom .= sprintf(',kg%02d,kgbruto%02d', $i, $i);
			$isi[] = uxl_angka_db($p['kg'][$i - 1]);
			$isi[] = uxl_angka_db($p['kg'][$i - 1]);
		}
		$isi[] = $user;
		$isi[] = UXL_TANDA;
		$isi[] = $waktu;
		uxl_query("insert into bgt_produksi_kebun (tahunbudget,kodeunit,kodeblok,tahuntanam,intiplasma,totaljjg,totalkg,totalkgbruto" . $kolom . ",updateby,jenisbudget,lastupdate) values (?,?,?,?,?,0," . uxl_tanya(29) . ")", $isi);
		$hasil['produksi']++;
	}

	foreach ($ctx['olah'] as $o) {
		$isi = array($ctx['thn'], $o['unit'], $o['kodeunit'], $o['supplier'], uxl_angka_db(array_sum($o['kg'])), $o['oer'], $o['ker'], $user, $waktu);
		$kolom = '';
		for ($i = 1; $i <= 12; $i++) {
			$kolom .= sprintf(',olah%02d', $i);
			$isi[] = uxl_angka_db($o['kg'][$i - 1]);
		}
		uxl_query("insert into bgt_produksi_pks (tahunbudget,millcode,kodeunit,kodesupplier,kgolah,oerbunch,oerkernel,updateby,lastupdate" . $kolom . ") values (" . uxl_tanya(21) . ")", $isi);
		$hasil['olah']++;
	}
	return array($hasil, $ringkas);
}

# budget kendaraan (sheet VRA) ke tabel menu Budget Traksi
function uxl_tulis_vra(&$ctx, $tulis, $waktu)
{
	$user = $_SESSION['standard']['userid'];
	foreach ($ctx['trk'] as $x) {
		$tulis->tambah(array(
			$ctx['thn'], $x['traksi'], '', '', 'TRK', $x['kode'], null, $x['akun'], isset($ctx['m']['aruskas'][$x['akun']]) ? $ctx['m']['aruskas'][$x['akun']] : '', 0, null,
			uxl_angka_db($x['rp']), $x['vhc'], null, null, isset($ctx['m']['region'][$x['unit']]) ? $ctx['m']['region'][$x['unit']] : null, $user, 0, '', uxl_db($x['ket']), UXL_TANDA
		), uxl_bagi_bulan($x['rp'], $x['bulan']), array_fill(0, 12, 0));
	}
	$kolom = '';
	for ($i = 1; $i <= 12; $i++) {
		$kolom .= sprintf(',jam%02d', $i);
	}
	foreach ($ctx['jam'] as $x) {
		$isi = array($ctx['thn'], $x['vhc'], $x['unit'], uxl_angka_db($x['jam'], 5));
		foreach (uxl_bagi_bulan($x['jam'], $x['bulan'], null, 5) as $n) {
			$isi[] = uxl_angka_db($n, 5);
		}
		uxl_query("insert into bgt_vhc_jam (tahunbudget,kodevhc,unitalokasi,jumlahjam" . $kolom . ",kodetraksi,updateby,lastupdate,tutup) values (" . uxl_tanya(19) . ",0)", array_merge($isi, array($x['traksi'], $user, $waktu)));
	}
}

# pemeriksaan terakhir sebelum commit: setiap baris punya sebaran yang cocok dan total sama dengan Excel
function uxl_cek_simpan($ctx, $unit, $ringkas)
{
	$in = uxl_tanya(count($unit));
	$isi = array_merge(array($ctx['thn']), $unit, array(UXL_TANDA));
	$bar = uxl_ambil("select count(*) as jml, sum(a.rupiah) as rp, sum(case when b.kunci is null or abs(b.rp01+b.rp02+b.rp03+b.rp04+b.rp05+b.rp06+b.rp07+b.rp08+b.rp09+b.rp10+b.rp11+b.rp12-a.rupiah)>1 then 1 else 0 end) as salah
		from bgt_budget a left join bgt_distribusi b on a.kunci=b.kunci where a.tahunbudget=? and left(a.kodeorg,4) in (" . $in . ") and a.keterangan2=?", $isi);
	$harus = array_sum($ringkas['unit']);
	foreach (array_merge($ctx['umum'], $ctx['trk']) as $u) {
		$harus += $u['rp'];
	}
	if ($bar[0]['salah'] > 0 or $bar[0]['jml'] != $ringkas['baris'] + count($ctx['umum']) + count($ctx['trk']) or abs($bar[0]['rp'] - $harus) > 1) {
		throw new UxlException('Pemeriksaan akhir tidak cocok (baris atau total rupiah berbeda dengan Excel).');
	}
}

function uxl_hapus_data($tahun, $unit)
{
	$in = uxl_tanya(count($unit));
	$isi = array_merge(array($tahun), $unit);
	$jml = 0;
	# bgt_blok dan bgt_vhc_jam lebih dulu karena pemiliknya dikenali dari baris budget dan produksi
	$blok = uxl_ambil("select b.kodeblok from bgt_blok b where b.tahunbudget=? and left(b.kodeblok,4) in (" . $in . ") and " . uxl_syarat_blok(), array_merge($isi, array(UXL_TANDA, UXL_TANDA)));
	foreach (array_chunk($blok, 500) as $potong) {
		$kode = array($tahun);
		foreach ($potong as $bar) {
			$kode[] = $bar['kodeblok'];
		}
		$jml += uxl_query("delete from bgt_blok where tahunbudget=? and kodeblok in (" . uxl_tanya(count($potong)) . ")", $kode)->rowCount();
	}
	foreach (uxl_ambil("select j.kodevhc, j.unitalokasi from bgt_vhc_jam j where j.tahunbudget=? and left(j.kodetraksi,4) in (" . $in . ") and " . uxl_syarat_jam(), $isi) as $bar) {
		$jml += uxl_query("delete from bgt_vhc_jam where tahunbudget=? and kodevhc=? and unitalokasi=?", array($tahun, $bar['kodevhc'], $bar['unitalokasi']))->rowCount();
	}
	# begitu juga produksi olah pabrik
	foreach (uxl_ambil("select b.kunci from bgt_produksi_pks b where b.tahunbudget=? and b.millcode in (" . $in . ") and " . uxl_syarat_olah(), $isi) as $bar) {
		$jml += uxl_query("delete from bgt_produksi_pks where kunci=?", array($bar['kunci']))->rowCount();
	}
	$isi[] = UXL_TANDA;
	$jml += uxl_query("delete from bgt_produksi_kebun where tahunbudget=? and kodeunit in (" . $in . ") and jenisbudget=?", $isi)->rowCount();
	$jml += uxl_query("delete from bgt_kapital where tahunbudget=? and kodeunit in (" . $in . ") and keterangan2=? and pta='BGT'", $isi)->rowCount();
	uxl_query("delete c from bgt_distribusi c inner join bgt_budget a on a.kunci=c.kunci where a.tahunbudget=? and left(a.kodeorg,4) in (" . $in . ") and a.keterangan2=? and a.pta='BGT'", $isi);
	$jml += uxl_query("delete from bgt_budget where tahunbudget=? and left(kodeorg,4) in (" . $in . ") and keterangan2=? and pta='BGT'", $isi)->rowCount();
	return $jml;
}

function uxl_tutup($tahun, $unit)
{
	$isi = array($tahun, $unit, UXL_TANDA);
	$bar = uxl_ambil("select count(*) as jml, sum(case when b.kunci is null then 1 else 0 end) as kosong from bgt_budget a left join bgt_distribusi b on a.kunci=b.kunci
		where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=?", $isi);
	$kapital = uxl_ambil("select count(*) as jml from bgt_kapital where tahunbudget=? and kodeunit=? and keterangan2=?", $isi);
	if ($bar[0]['jml'] == 0 and $kapital[0]['jml'] == 0) {
		throw new UxlException('Data upload tidak ditemukan.');
	}
	if ($bar[0]['kosong'] > 0) {
		throw new UxlException('Masih ada ' . $bar[0]['kosong'] . ' baris yang belum disebarkan per bulan.');
	}
	return uxl_status_ubah($tahun, $unit, '1');
}

function uxl_buka($tahun, $unit)
{
	if (count(uxl_sudah_tutup($tahun, array($unit))) == 0) {
		throw new UxlException('Budget ' . $tahun . ' unit ' . $unit . ' belum ditutup.');
	}
	return uxl_status_ubah($tahun, $unit, '0');
}

# dipakai Tutup ('1') dan Buka Kembali ('0'), supaya yang dibuka persis yang dikunci.
# lastupdate tidak boleh ikut berubah: waktu upload unit (uxl_ubah_waktu) dan pengenal baris blok, TBS olah, dan jam membacanya.
# Karena itu blok, TBS olah, dan jam diubah lebih dulu, selagi baris budget dan capex masih seperti saat upload.
function uxl_status_ubah($tahun, $unit, $status)
{
	$isi = array($tahun, $unit, UXL_TANDA);
	$jml = 0;
	$jml += uxl_query("update bgt_blok b set b.closed='" . $status . "', b.lastupdate=b.lastupdate where b.tahunbudget=? and left(b.kodeblok,4)=? and " . uxl_syarat_blok(), array($tahun, $unit, UXL_TANDA, UXL_TANDA))->rowCount();
	$jml += uxl_query("update bgt_produksi_pks b set b.tutup='" . $status . "', b.lastupdate=b.lastupdate where b.tahunbudget=? and b.millcode=? and " . uxl_syarat_olah(), array($tahun, $unit))->rowCount();
	$jml += uxl_query("update bgt_vhc_jam j set j.tutup='" . $status . "', j.lastupdate=j.lastupdate where j.tahunbudget=? and left(j.kodetraksi,4)=? and " . uxl_syarat_jam(), array($tahun, $unit))->rowCount();
	$jml += uxl_query("update bgt_budget set tutup='" . $status . "', lastupdate=lastupdate where tahunbudget=? and left(kodeorg,4)=? and keterangan2=? and pta='BGT'", $isi)->rowCount();
	$jml += uxl_query("update bgt_kapital set tutup='" . $status . "', lastupdate=lastupdate where tahunbudget=? and kodeunit=? and keterangan2=? and pta='BGT'", $isi)->rowCount();
	$jml += uxl_query("update bgt_produksi_kebun set tutup='" . $status . "', lastupdate=lastupdate where tahunbudget=? and kodeunit=? and jenisbudget=?", $isi)->rowCount();
	return $jml;
}

# tabel riwayat sudah punya aksi TUTUP/BUKA dan bagian BUDGET (versi lama belum)
function uxl_status_ada_log()
{
	static $ada = null;
	if ($ada === null) {
		$ada = false;
		if (uxl_ada_log()) {
			$tipe = array();
			foreach (uxl_ambil("select column_name as kolom, column_type as tipe from information_schema.columns where table_schema=database() and table_name='bgt_upload_log' and column_name in ('aksi','bagian')") as $bar) {
				$tipe[strtolower($bar['kolom'])] = $bar['tipe'];
			}
			$ada = (isset($tipe['aksi'], $tipe['bagian']) and strpos($tipe['aksi'], "'BUKA'") !== false and strpos($tipe['aksi'], "'TUTUP'") !== false and strpos($tipe['bagian'], "'BUDGET'") !== false);
		}
	}
	return $ada;
}

function uxl_status_catat($tahun, $unit, $aksi, $jml, $alasan)
{
	$lama = $aksi == 'TUTUP' ? 'Terbuka' : 'Ditutup';
	$baru = $aksi == 'TUTUP' ? 'Ditutup' : 'Terbuka';
	uxl_query("insert into bgt_upload_log (tahunbudget,kodeunit,bagian,aksi,fase,kode,nama,rplama,rpbaru,isilama,isibaru,alasan,updateby,waktu) values (" . uxl_tanya(13) . ",now())", array(
		$tahun, $unit, 'BUDGET', $aksi, '', '', 'Status budget', 0, 0, json_encode(array('status' => $lama)), json_encode(array('status' => $baru, 'baris' => (int)$jml)), uxl_db($alasan), $_SESSION['standard']['userid']));
}

/*
 * Judul kolom tiap sheet, istilah dan urutannya mengikuti Excel RAT Kebun dan Budget HO. Kolom tambahan HISYS ada di uxl_kolom_hisys().
 * Saat dibaca, judul disamakan oleh uxl_judul().
 */
function uxl_template_judul($sheet, $thn)
{
	$rp = $fis = $ton = $persen = $cpo = $pk = $butuh = $hm = $persenton = array();
	foreach (uxl_bulan() as $b) {
		$b = ucfirst($b);
		$cpo[] = 'CPO ' . $b;
		$pk[] = 'PK ' . $b;
		$persen[] = '% ' . $b;
		$rp[] = 'Rp ' . $b;
		$fis[] = 'Fisik ' . $b;
		$ton[] = 'Ton ' . $b;
		$butuh[] = 'Kebutuhan ' . $b;
		$hm[] = 'HM ' . $b;
	}
	$tab = uxl_tab_fase();
	$fase = isset($tab[$sheet]) ? $tab[$sheet] : '';
	$judul = array(
		'Biaya_Kebun' => array_merge(array('Tahun', 'Unit', 'No Akun'), $fase == 'LC-TB' ? array('Fase') : array(), array('No Activity', 'Pekerjaan', 'Sat', 'Rot', '%Vol Fisik', 'Fisik Dikerjakan', 'TK (Rp)', 'MATERIAL (Rp)', 'VRA (Rp)', 'KONTRAK (Rp)', 'Biaya (Rp)', 'Biaya/Sat', $fase == 'BBT' ? 'Rp/Pkk' : 'Rp/Ha'),
			($fase == 'PNN' or $fase == 'TM') ? array('Rp/Kg') : array(), $persen, array('CEK 100% (%)'), $fis, array('CEK 100% (Fisik)'), $rp, array('CEK 100% (Rp)', 'Rp Ikut Sebaran', 'Kunci')),
		'Biaya_Pabrik' => array_merge(array('Tahun', 'Unit', 'Stasiun', 'Mesin', 'No Akun', 'Nama Akun', 'Uraian Pekerjaan', 'Satuan', 'Fisik', 'Kelompok Barang', 'Kode Barang', 'Nama Barang', 'Jumlah Barang', 'Satuan Barang', 'Kode Kendaraan', 'Nama Kendaraan', 'Jam (HM/KM)', 'TK (Rp)', 'Material (Rp)', 'VRA (Rp)', 'Kontrak (Rp)', 'Total (Rp)'),
			$persen, array('CEK 100% (%)'), $fis, array('CEK 100% (Fisik)'), $rp, array('CEK 100% (Rp)')),
		'Produksi_Olah' => array_merge(array('Tahun', 'Unit', 'Sumber TBS', 'OER (%)', 'KER (%)', 'Ton Setahun', 'CPO Setahun', 'PK Setahun'), $ton, $cpo, $pk),
		'Biaya_Umum' => array_merge(array('Tahun', 'Unit', 'No Urut', 'Activity No', 'Nama Activity', 'Tenaga Kerja (Rp)', 'Material (Rp)', 'VRA (Rp)', 'Jasa Kontrak (Rp)', 'Total Biaya (Rp)', 'Rp/Ha'), $persen, array('CEK 100% (%)'), $rp, array('CEK 100% (Rp)', 'Kunci')),
		'Capex' => array_merge(array('Tahun', 'Unit', 'No Urut', 'No Akun', 'Nama Akun', 'Jenis Aset', 'Kode Barang', 'Nama Item Capital', 'Spesifikasi', 'Sat Item', 'Qty Item', 'Harga Sat (Rp)', 'Total Biaya (Rp)', 'Rp/Ha', 'Keterangan Kegunaan'), $rp, array('CEK 100% (Rp)')),
		'Areal' => array('Tahun', 'Unit', 'Inti/Plasma', 'Divisi', 'Blok', 'Tahun Tanam', 'Ha TM', 'Ha TBM3', 'Ha TBM2', 'Ha TBM1', 'Ha Rencana TB ' . $thn, 'Ha Planted', 'Pkk TM', 'Pkk TBM3', 'Pkk TBM2', 'Pkk TBM1', 'Pkk TB ' . $thn, 'Pkk Total', 'SPH'),
		'Produksi' => array_merge(array('Tahun', 'Unit', 'Divisi', 'Luas TM (Ha)', 'Jml Pkk', 'SPH', 'Ton Setahun', 'Ton/Ha'), $ton, $persen),
		'Material' => array_merge(array('Tahun', 'Unit', 'Fase', 'No Activity', 'Pekerjaan', 'Kelompok Barang', 'Kode Barang', 'Nama Barang', 'Sat', 'Qty Pakai 12 Bln', 'Rp Pakai 12 Bln', 'Harga Rata-rata 12 Bln', 'Kebutuhan 1 Th', 'Harga Sat (Rp)', 'Total Biaya (Rp)'),
			$butuh, array('CEK 100% (Kebutuhan)'), $rp, array('Rp Berjadwal', 'Kunci')),
		'VRA' => array_merge(array('Tahun', 'Unit', 'No', 'Kode Tipe VRA', 'Kode Input RAT', 'Kode Alat', 'No Polisi', 'Nama Kendaraan', 'TOTAL HM, KM', 'UPAH', 'BBM', 'PELUMAS', 'SUKU CADANG', 'SERVICE EKSTERNAL', 'PAJAK & ASURANSI', 'LAIN - LAIN', 'TOTAL BIAYA', 'RP/HM, KM', 'Keterangan'), $hm, array('CEK 100% (HM)'))
	);
	return $judul[$fase != '' ? 'Biaya_Kebun' : $sheet];
}

# kolom yang tidak ada di Excel RAT tetapi dibutuhkan HISYS; judulnya ditulis hijau supaya mudah dibedakan
function uxl_kolom_hisys($judul)
{
	return in_array($judul, array('Tahun', 'Unit', 'Kode Barang', 'Kelompok Barang', 'Jenis Aset', 'Kode Input RAT', 'Harga Sat (Rp)', 'Qty Pakai 12 Bln', 'Rp Pakai 12 Bln', 'Harga Rata-rata 12 Bln', 'Fase'));
}

function uxl_tpl_kolom($judul)
{
	$kol = array();
	foreach ($judul as $i => $j) {
		$kol[$j] = PHPExcel_Cell::stringFromColumnIndex($i);
	}
	return $kol;
}

function uxl_tpl_isi($s, $rentang, $rgb)
{
	$s->getStyle($rentang)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
}

# judul kolom di baris $baris dan judul kelompok di atasnya. $kelompok: kolom awal => array(kolom akhir, judul)
function uxl_tpl_kepala($s, $kol, $baris, $kelompok)
{
	$ujung = end($kol);
	foreach ($kelompok as $j => $x) {
		$s->setCellValue($kol[$j] . ($baris - 1), $x[1]);
		$s->mergeCells($kol[$j] . ($baris - 1) . ':' . $kol[$x[0]] . ($baris - 1));
	}
	$gaya = $s->getStyle('A' . ($baris - 1) . ':' . $ujung . $baris);
	$gaya->applyFromArray(array(
		'font' => array('bold' => true),
		'alignment' => array('wrap' => true, 'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER, 'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER),
		'borders' => array('allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN, 'color' => array('rgb' => 'A6A6A6')))
	));
	foreach ($kol as $j => $k) {
		$s->setCellValue($k . $baris, $j);
		if (uxl_kolom_hisys($j)) {
			$s->getStyle($k . $baris)->getFont()->getColor()->setRGB('00803C');
		}
	}
	$s->getRowDimension($baris)->setRowHeight(30);
}

# kolom abu-abu yang tidak boleh diketik. Tidak memakai proteksi sheet supaya tombol +/- dan tambah baris tetap bisa dipakai.
function uxl_tpl_kunci($s, $rentang, $pesan)
{
	$dv = new PHPExcel_Cell_DataValidation();
	$dv->setType(PHPExcel_Cell_DataValidation::TYPE_CUSTOM);
	$dv->setFormula1('FALSE');
	$dv->setAllowBlank(false);
	$dv->setShowErrorMessage(true);
	$dv->setErrorStyle(PHPExcel_Cell_DataValidation::STYLE_STOP);
	$dv->setErrorTitle('Terisi sendiri');
	$dv->setError($pesan);
	$s->setDataValidation($rentang, $dv);
}

function uxl_tpl_merah($s, $rentang, $rumus)
{
	$c = new PHPExcel_Style_Conditional();
	$c->setConditionType(PHPExcel_Style_Conditional::CONDITION_EXPRESSION);
	$c->addCondition($rumus);
	$c->getStyle()->getFont()->getColor()->setRGB('9C0006');
	$c->getStyle()->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getEndColor()->setRGB('FFC7CE');
	$lama = $s->getStyle($rentang)->getConditionalStyles();
	$lama[] = $c;
	$s->getStyle($rentang)->setConditionalStyles($lama);
}

/*
 * Rumus sebaran satu baris, sama dengan uxl_bobot() dan uxl_sebar(): Rp bulan = dasar x %, dibulatkan, sisa pembulatan di bulan
 * terakhir yang ada %-nya; % kosong = rata 12 bulan. $dasar = judul kolom yang disebar, $tambah = rumus tambahan per bulan ({bln}).
 * Hasil memakai [judul kolom] dan {n} = nomor baris.
 */
function uxl_tpl_sebaran($dasar, $adafisik, $tambah = '')
{
	$bulan = array_map('ucfirst', uxl_bulan());
	$rumus = array('CEK 100% (%)' => '=IF(ROUND(SUM([% Jan]:[% Des]),4)=0,0,ROUND(1-SUM([% Jan]:[% Des]),4))', 'CEK 100% (Rp)' => '=ROUND(SUM([' . $dasar . '])-SUM([Rp Jan]:[Rp Des]),2)');
	$b = '[' . $dasar . ']';
	foreach ($bulan as $i => $x) {
		if ($adafisik) {
			$rumus['% ' . $x] = '=IF(SUM([Fisik Jan]:[Fisik Des])>0,N([Fisik ' . $x . '])/SUM([Fisik Jan]:[Fisik Des]),0)';
		}
		$bulat = 'ROUND(N(' . $b . ')*N([% ' . $x . ']),0)';
		if ($i > 0) {
			$akhir = 'N(' . $b . ')-SUMPRODUCT(ROUND(N(' . $b . ')*[% Jan]:[% ' . $bulan[$i - 1] . '],0))';
			$bulat = $i == 11 ? $akhir : 'IF(SUM([% ' . $bulan[$i + 1] . ']:[% Des])=0,' . $akhir . ',' . $bulat . ')';
		}
		$rata = $i == 11 ? 'N(' . $b . ')-11*ROUND(N(' . $b . ')/12,0)' : 'ROUND(N(' . $b . ')/12,0)';
		$rumus['Rp ' . $x] = '=IF(N(' . $b . ')=0,0,IF(SUM([% Jan]:[% Des])=0,' . $rata . ',IF(N([% ' . $x . '])=0,0,' . $bulat . ')))' . str_replace('{bln}', $x, $tambah);
	}
	return $rumus;
}

# tulis rumus [judul kolom] ke satu sel
function uxl_tpl_sel($kol)
{
	$sel = array();
	foreach ($kol as $j => $k) {
		$sel['[' . $j . ']'] = $k . '{n}';
	}
	return $sel;
}

function uxl_tpl_format($j)
{
	if (preg_match('/^% |^%Vol/', $j)) {
		return '0.0%;-0.0%;';
	}
	if ($j == 'CEK 100% (%)') {
		return '[Red]0.0%;[Red]-0.0%;"-"';
	}
	if (preg_match('/^CEK /', $j)) {
		return '[Red]#,##0.00;[Red]-#,##0.00;"-"';
	}
	if (preg_match('/^(Fisik|Ha |Luas|Ton|CPO |PK |OER|KER|Jam|Qty|Jumlah Barang|Kebutuhan|HM |TOTAL HM)/', $j)) {
		return '#,##0.00;-#,##0.00;';
	}
	if (preg_match('/^(Rp|Pkk |Jml |SPH|Harga|UPAH|BBM|PELUMAS|SUKU|SERVICE|PAJAK|LAIN|TOTAL|RP\/|Biaya)|\(Rp\)$/', $j)) {
		return '#,##0;-#,##0;';
	}
	return '';
}

# isi satu kolom sheet Master dan beri nama rentangnya
function uxl_template_master($xls, $master, $kolom, $nama, $isi)
{
	$master->setCellValue($kolom . '1', $nama);
	$no = 1;
	foreach ($isi as $x) {
		$no++;
		if (is_int($x) or is_float($x)) {
			$master->setCellValue($kolom . $no, $x);
		} else {
			$master->setCellValueExplicit($kolom . $no, $x, PHPExcel_Cell_DataType::TYPE_STRING);
		}
	}
	$xls->addNamedRange(new PHPExcel_NamedRange($nama, $master, $kolom . '2:' . $kolom . max(2, $no)));
}

function uxl_template_pilihan($sheet, $rentang, $rumus, $bebas, $pesan)
{
	$dv = new PHPExcel_Cell_DataValidation();
	$dv->setType(PHPExcel_Cell_DataValidation::TYPE_LIST);
	$dv->setAllowBlank(true);
	$dv->setShowDropDown(true);
	$dv->setFormula1($rumus);
	$dv->setShowInputMessage(true);
	$dv->setPrompt($pesan);
	# $bebas: boleh mengetik kodenya saja, kebenarannya terlihat dari kolom nama dan diperiksa saat Preview
	$dv->setShowErrorMessage(!$bebas);
	$dv->setErrorStyle(PHPExcel_Cell_DataValidation::STYLE_STOP);
	$dv->setErrorTitle('Tidak ada di daftar');
	$dv->setError('Pilih salah satu dari daftar.');
	$sheet->setDataValidation($rentang, $dv);
}

/*
 * Isi awal sheet Areal dan Produksi dari Setup Blok: satu baris per nama blok, fase dihitung dari tahun tanam
 * dengan aturan yang sama seperti uxl_olah_areal() (TM = tahun tanam <= tahun budget - 4, TBM1-3 = 1-3 tahun).
 * Luas dan pokok diambil dari bgt_blok tahun budget itu, kalau belum ada dari tahun sebelumnya, kalau belum ada dari Setup Blok.
 */
# $lewatini: abaikan Areal yang sudah tersimpan di tahun budget itu (tombol isi ulang di form Areal)
function uxl_areal_awal($milik, $thn, $lewatini = false)
{
	$ctx = array();
	uxl_master($ctx);
	$blok = $ctx['m']['blok'];
	$nyasar = isset($ctx['m']['nyasar']) ? $ctx['m']['nyasar'] : array();
	# blok yang indukblok-nya tidak sejalan, aturannya sama dengan uxl_olah_areal()
	$nama = array();
	foreach ($blok as $div => $x) {
		$nama[$div] = array_fill_keys(array_keys($x), 1);
	}
	foreach ($nyasar as $s) {
		$div = substr($s['kodeorg'], 0, 6);
		if ($s['nyasar'] == '' or !isset($nama[$div][$s['nyasar']])) {
			$nama[$div][substr($s['kodeorg'], 6, 3)] = 1;
		}
	}
	foreach ($nyasar as $s) {
		$div = substr($s['kodeorg'], 0, 6);
		$blok[$div][($s['nyasar'] != '' and isset($nama[$div][$s['nyasar']])) ? $s['nyasar'] : substr($s['kodeorg'], 6, 3)][] = $s;
	}

	$hasil = array('areal' => array(), 'produksi' => array(), 'sumber' => array(), 'divisi' => array(), 'kosong' => 0);
	foreach ($milik as $unit) {
		$lama = array();
		$asal = 0;
		foreach ($lewatini ? array($thn - 1) : array($thn, $thn - 1) as $t) {
			foreach ($asal > 0 ? array() : uxl_ambil("select kodeblok, statusblok, hathnini, pokokthnini, lcthnini from bgt_blok where tahunbudget=? and left(kodeblok,4)=? and statusblok in ('TM','TBM','TB')", array($t, $unit)) as $bar) {
				$lama[$bar['kodeblok']] = $bar;
			}
			if (count($lama) > 0 and $asal == 0) {
				$asal = $t;
			}
		}
		$hasil['sumber'][$asal > 0 ? 'Budget Blok ' . $asal : 'Setup Blok'][] = $unit;
		$divisi = isset($ctx['m']['divisi'][$unit]) ? $ctx['m']['divisi'][$unit] : array();
		sort($divisi);
		foreach ($divisi as $div) {
			$hasil['divisi'][] = $div;
			$daftar = isset($blok[$div]) ? $blok[$div] : array();
			ksort($daftar, SORT_STRING);
			$adatm = false;
			foreach ($daftar as $nm => $sub) {
				$b = array('Unit' => $unit, 'Divisi' => $div, 'Blok' => (string)$nm);
				$ha = $pk = $tt = array();
				$muda = false;
				foreach ($sub as $s) {
					$t = (int)$s['tahuntanam'];
					$umur = $thn - $t;
					if (($t == 0 and $s['statusblok'] != 'TB') or $umur < 0) {
						continue;
					}
					$f = $t == 0 ? '' : ($umur >= 4 ? 'TM' : ($umur == 0 ? 'TB' : 'TBM' . $umur));
					if ($asal == $thn and isset($lama[$s['kodeorg']]) and $lama[$s['kodeorg']]['statusblok'] == 'TB') {
						$f = 'TB';
					}
					$luas = (float)$s['luasareaproduktif'];
					$pokok = (int)$s['jumlahpokok'];
					if ($asal > 0 and isset($lama[$s['kodeorg']])) {
						$luas = (float)($f == 'TB' ? $lama[$s['kodeorg']]['lcthnini'] : $lama[$s['kodeorg']]['hathnini']);
						$pokok = (int)$lama[$s['kodeorg']]['pokokthnini'];
					} else if ($asal == $thn) {
						$luas = $pokok = 0;
					}
					# blok TM tanpa luas di Setup Blok ditolak saat upload
					if ($f == 'TM' and $s['luasareaproduktif'] <= 0) {
						$luas = $pokok = 0;
					}
					if ($luas > 0 and $f != '') {
						uxl_tambah($ha, $f, $luas);
						uxl_tambah($pk, $f, $pokok);
						$tt[$t] = $t;
						$b['Inti/Plasma'] = $s['intiplasma'] == 'P' ? 'Plasma' : 'Inti';
					} else if ($f != 'TM' and $s['status'] != 'D') {
						$muda = true;
						$tt[$t] = $t;
						$b += array('Inti/Plasma' => $s['intiplasma'] == 'P' ? 'Plasma' : 'Inti');
					}
				}
				# blok tanaman muda tanpa luas tetap ditampilkan supaya tinggal diisi luasnya
				if (count($ha) == 0 and !$muda) {
					continue;
				}
				unset($tt[0]);
				sort($tt);
				$b['Tahun Tanam'] = implode(', ', $tt);
				foreach (array('TM' => 'TM', 'TBM3' => 'TBM3', 'TBM2' => 'TBM2', 'TBM1' => 'TBM1', 'TB' => 'Rencana TB ' . $thn) as $f => $j) {
					if (isset($ha[$f])) {
						$b['Ha ' . $j] = round($ha[$f], 2);
						$b['Pkk ' . ($f == 'TB' ? 'TB ' . $thn : $j)] = $pk[$f];
					}
				}
				$hasil['kosong'] += count($ha) == 0 ? 1 : 0;
				$adatm = $adatm || isset($ha['TM']);
				$hasil['areal'][] = $b;
			}
			if ($adatm) {
				$hasil['produksi'][] = array('Unit' => $unit, 'Divisi' => $div);
			}
		}
	}
	return $hasil;
}

# $simpan = hasil uxl_tersimpan(): templatenya sekalian diisi data yang sudah tersimpan (perintah tarik)
function uxl_template($jenis, $unit, $thn, $simpan, $awalan, $akhiran)
{
	require_once('dompdf/PHPExcel.php');
	$daftar = uxl_jenis();
	$nama = $daftar[$jenis]['nama'];
	$thn = (int)$thn;
	$milik = $simpan !== null ? $simpan['unit'] : ($unit == '' ? array_keys(uxl_unit_user(), $jenis) : array($unit));
	sort($milik);
	$terisi = $simpan !== null;

	# --- master data ---
	# fase => kelompok di setup_kegiatan
	$fase = array('PNN' => 'PNN', 'TM' => 'TM', 'TBM' => 'TBM', 'LC-TB' => 'TB', 'BBT' => 'BBT');
	$tab = uxl_tab_fase();
	$kegiatan = array('label' => array(), 'kode' => array(), 'nama' => array(), 'akun' => array(), 'satuan' => array());
	$letak = array();
	foreach (uxl_ambil("select kodekegiatan, max(namakegiatan) as namakegiatan, max(noakun) as noakun, max(satuan) as satuan, min(kelompok) as kelompok from setup_kegiatan where status='1' group by kodekegiatan
		order by field(min(kelompok),'BBT','TB','TBM','TM','PNN') desc, min(kelompok), kodekegiatan") as $i => $bar) {
		$kegiatan['label'][] = $bar['kodekegiatan'] . ' - ' . trim(uxl_utf($bar['namakegiatan']));
		$kegiatan['kode'][] = $bar['kodekegiatan'];
		$kegiatan['nama'][] = trim(uxl_utf($bar['namakegiatan']));
		$kegiatan['akun'][] = trim((string)$bar['noakun']);
		$kegiatan['satuan'][] = trim(uxl_utf($bar['satuan']));
		if (!isset($letak[$bar['kelompok']])) {
			$letak[$bar['kelompok']] = array($i, 0);
		}
		$letak[$bar['kelompok']][1]++;
	}
	$aset = $asetakun = array();
	foreach (uxl_ambil("select kodetipe, namatipe, akunaset from sdm_5tipeasset where aktif='1' and length(kodetipe)<=6 and akunaset<>'' order by akunaset, kodetipe") as $i => $bar) {
		$aset[] = $bar['kodetipe'] . ' - ' . trim(uxl_utf($bar['namatipe']));
		if (!isset($asetakun[$bar['akunaset']])) {
			$asetakun[$bar['akunaset']] = array($i, 0);
		}
		$asetakun[$bar['akunaset']][1]++;
	}

	$akun = array('kode' => array(), 'nama' => array());
	$umum = $capex = array(array(), array());
	foreach (uxl_ambil("select noakun, max(namaakun) as namaakun from keu_5akun where aktif='1' and detail='1' group by noakun order by noakun") as $bar) {
		$label = $bar['noakun'] . ' - ' . trim(uxl_utf($bar['namaakun']));
		$akun['kode'][] = $bar['noakun'];
		$akun['nama'][] = trim(uxl_utf($bar['namaakun']));
		$utama = false;
		foreach ($daftar[$jenis]['akun'] as $x) {
			$utama = $utama || substr($bar['noakun'], 0, strlen($x)) == $x;
		}
		$umum[$utama ? 0 : 1][] = $label;
		if (isset($asetakun[$bar['noakun']])) {
			$capex[0][] = $label;
		} else if (substr($bar['noakun'], 0, 2) == '12') {
			$capex[1][] = $label;
		}
	}
	$umumutama = $umum[0];
	$umum = array_merge($umum[0], $umum[1]);
	$capex = array_merge($capex[0], $capex[1]);

	# barang material kebun: kelompok 3xx yang punya kode budget M-xxx, tanpa suku cadang (32x, 33x, 34x) karena itu biaya VRA.
	# material pabrik: suku cadang pabrik, bahan kimia, bahan bakar, pelumas, perkakas, konstruksi, dan safety. Yang lain boleh diketik kodenya.
	$adabiaya = ($jenis == 'KEBUN' or $jenis == 'PABRIK');
	$kelompok = $letakbarang = array();
	$barang = array('label' => array(), 'kode' => array(), 'nama' => array(), 'satuan' => array());
	if ($adabiaya) {
		foreach (uxl_ambil("select b.kodebarang, b.namabarang, b.satuan, left(b.kodebarang,3) as kel, k.nama from log_5masterbarang b inner join bgt_kode k on k.kodebudget=concat('M-',left(b.kodebarang,3)) and k.status='1'
			where b.inactive='0' and b.kodebarang like '3%' and " . ($jenis == 'KEBUN' ? "left(b.kodebarang,2) not in ('32','33','34')" : "left(b.kodebarang,3) in ('312','321','322','351','352','361','371','372','373','383')") . " order by b.kodebarang") as $i => $bar) {
			$barang['kode'][] = $bar['kodebarang'];
			$barang['nama'][] = trim(uxl_utf($bar['namabarang']));
			$barang['label'][] = $bar['kodebarang'] . ' - ' . trim(uxl_utf($bar['namabarang']));
			$barang['satuan'][] = trim(uxl_utf($bar['satuan']));
			if (!isset($letakbarang[$bar['kel']])) {
				$letakbarang[$bar['kel']] = array($i, 0);
				$kelompok[] = $bar['kel'] . ' - ' . trim(uxl_utf($bar['nama']));
			}
			$letakbarang[$bar['kel']][1]++;
		}
	}
	$barangcapex = array();
	foreach (uxl_ambil("select kodebarang, namabarang from log_5masterbarang where inactive='0' and kodebarang like '9%' order by kodebarang") as $bar) {
		$barangcapex[] = $bar['kodebarang'] . ' - ' . trim(uxl_utf($bar['namabarang']));
	}

	$awal = $jenis == 'KEBUN' ? uxl_areal_awal($milik, $thn) : array('areal' => array(), 'produksi' => array());
	if ($terisi and $jenis == 'KEBUN') {
		uxl_areal_tersimpan($awal, $simpan, $thn);
	}

	# kendaraan, lalu stasiun, mesin, dan sumber TBS untuk pabrik
	$kendaraan = array('label' => array(), 'kode' => array(), 'nama' => array(), 'nopol' => array());
	$namaunit = $vhc = array();
	foreach (uxl_ambil("select kodeorganisasi, namaorganisasi from organisasi where induk=? and length(kodeorganisasi)=4", array(UXL_PT)) as $bar) {
		$namaunit[$bar['kodeorganisasi']] = preg_replace('/^KEBUN\s*-\s*/', '', trim(uxl_utf($bar['namaorganisasi'])));
	}
	$stasiun = $mesin = $mulaimesin = $jumlahmesin = $sumbertbs = array();
	if ($adabiaya) {
		$ctx = array();
		uxl_master($ctx);
		$vhc = $ctx['m']['vhc'];
		foreach ($vhc as $k => $x) {
			if ($x['status'] == '1') {
				$kendaraan['nopol'][] = $x['nopol'];
				$kendaraan['label'][] = $k . ' - ' . $x['nama'];
				$kendaraan['kode'][] = (string)$k;
				$kendaraan['nama'][] = $x['nama'] . ' (' . $x['satuan'] . ')';
			}
		}
		foreach ($jenis == 'PABRIK' ? $ctx['m']['stasiun'] : array() as $k => $x) {
			if (in_array(substr($k, 0, 4), $milik)) {
				$stasiun[$k] = $k . ' - ' . $x;
				$mulaimesin[$k] = count($mesin);
				foreach (isset($ctx['m']['mesin'][$k]) ? $ctx['m']['mesin'][$k] : array() as $y => $z) {
					$mesin[] = $y . ' - ' . $z;
				}
				$jumlahmesin[$k] = count($mesin) - $mulaimesin[$k];
			}
		}
		foreach ($jumlahmesin as $k => $x) {
			# stasiun tanpa mesin: daftarnya satu sel kosong di bawah daftar mesin
			if ($x == 0) {
				$mulaimesin[$k] = count($mesin);
				$jumlahmesin[$k] = 1;
			}
		}
		if ($jenis == 'PABRIK') {
			foreach (uxl_ambil("select kodeorganisasi as kode, namaorganisasi as nama from organisasi where tipe='KEBUN' and length(kodeorganisasi)=4 order by induk=? desc, kodeorganisasi", array(UXL_PT)) as $bar) {
				$sumbertbs[] = $bar['kode'] . ' - ' . trim(uxl_utf($bar['nama']));
			}
			foreach (uxl_ambil("select supplierid as kode, namasupplier as nama from log_5supplier where status='1' order by namasupplier") as $bar) {
				$sumbertbs[] = $bar['kode'] . ' - ' . trim(uxl_utf($bar['nama']));
			}
		}
		unset($ctx);
	}
	$akunpabrik = array(array(), array());
	foreach ($jenis == 'PABRIK' ? $akun['kode'] : array() as $i => $k) {
		# akun yang boleh dipakai sama dengan menu Budget PKS: 63 dan 64, akun biaya langsung ditaruh di atas
		if (in_array(substr($k, 0, 2), array('63', '64')) and strlen($k) == 7) {
			$akunpabrik[in_array(substr($k, 0, 5), $daftar[$jenis]['akunpabrik']) ? 0 : 1][] = $k . ' - ' . $akun['nama'][$i];
		}
	}
	$akunpabrik = array_merge($akunpabrik[0], $akunpabrik[1]);

	# --- sheet Petunjuk dan Master ---
	$xls = new PHPExcel();
	$xls->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);
	$petunjuk = $xls->getActiveSheet();
	$petunjuk->setTitle('Petunjuk');
	$master = $xls->createSheet();
	$master->setTitle('Master');
	uxl_template_master($xls, $master, 'A', 'm_unit', $milik);
	uxl_template_master($xls, $master, 'C', 'm_akunkode', $akun['kode']);
	uxl_template_master($xls, $master, 'D', 'm_akunnama', $akun['nama']);
	uxl_template_master($xls, $master, 'E', 'm_akunumum', $umum);
	uxl_template_master($xls, $master, 'F', 'm_akuncapex', $capex);
	uxl_template_master($xls, $master, 'G', 'm_aset', $aset);
	uxl_template_master($xls, $master, 'H', 'm_asetakun', array_map('strval', array_keys($asetakun)));
	foreach (array('I' => 0, 'J' => 1) as $k => $i) {
		$isi = array();
		foreach ($asetakun as $x) {
			$isi[] = $x[$i];
		}
		uxl_template_master($xls, $master, $k, $i == 0 ? 'm_asetmulai' : 'm_asetjumlah', $isi);
	}
	if ($jenis == 'KEBUN') {
		uxl_template_master($xls, $master, 'N', 'm_kegiatan', $kegiatan['label']);
		uxl_template_master($xls, $master, 'O', 'm_kegiatankode', $kegiatan['kode']);
		uxl_template_master($xls, $master, 'P', 'm_kegiatannama', $kegiatan['nama']);
		uxl_template_master($xls, $master, 'Q', 'm_kegiatanakun', $kegiatan['akun']);
		uxl_template_master($xls, $master, 'AA', 'm_kegiatansatuan', $kegiatan['satuan']);
		# dipakai sheet Material, VRA, dan Alokasi_VRA
		uxl_template_master($xls, $master, 'AN', 'm_fase', array_keys($fase));
		uxl_template_master($xls, $master, 'AO', 'm_fasealokasi', array_merge(array_keys($fase), array('UMUM', 'LAINNYA')));
		uxl_template_master($xls, $master, 'AP', 'm_jenisvra', array_keys(rrt_jenis_vra()));
		$harga = uxl_harga_barang($thn);
		$isi = array(array(), array());
		foreach ($barang['kode'] as $x) {
			foreach (array(0, 1) as $i) {
				$isi[$i][] = isset($harga[$x]) ? $harga[$x][$i] : 0;
			}
		}
		uxl_template_master($xls, $master, 'AQ', 'm_barangharga', $isi[0]);
		uxl_template_master($xls, $master, 'AR', 'm_barangrata', $isi[1]);
		uxl_template_master($xls, $master, 'AS', 'm_kegiatan_umum', $umum);
		uxl_template_master($xls, $master, 'AB', 'm_unitplasma', array_values(array_diff($milik, array(UXL_INTI))));
		# bibit dan kegiatan tanamnya, dipakai sheet Kebutuhan_Bibit
		$bibit = $tanam = array();
		foreach (uxl_ambil("select kodebarang, namabarang from log_5masterbarang where inactive='0' and kodebarang like ? order by kodebarang", array(substr(UXL_KODE_BIBIT, 2) . '%')) as $bar) {
			$bibit[$bar['kodebarang']] = $bar['kodebarang'] . ' - ' . trim(uxl_utf($bar['namabarang']));
		}
		foreach (array('TB', 'TBM', 'TM') as $kel) {
			$x = isset($letak[$kel]) ? $letak[$kel] : array(0, 0);
			for ($i = $x[0]; $i < $x[0] + $x[1]; $i++) {
				if (strtoupper($kegiatan['satuan'][$i]) == 'POKOK' and preg_match('/TANAM/i', $kegiatan['nama'][$i]) and preg_match('/BIBIT|SISIP|SULAM/i', $kegiatan['nama'][$i]) and !preg_match('/PANCANG|TANPA MATERIAL/i', $kegiatan['nama'][$i])) {
					$tanam[$kegiatan['kode'][$i]] = $kegiatan['label'][$i];
				}
			}
		}
		uxl_template_master($xls, $master, 'AC', 'm_bibit', array_values($bibit));
		uxl_template_master($xls, $master, 'AD', 'm_kegiatantanam', array_values($tanam));
		# satu nama rentang per fase, dipakai dropdown Kode Kegiatan
		foreach ($fase as $f => $kel) {
			$x = isset($letak[$kel]) ? $letak[$kel] : array(0, max(1, count($kegiatan['kode'])));
			$xls->addNamedRange(new PHPExcel_NamedRange('m_kegiatan_' . strtolower(str_replace('-', '_', $f)), $master, 'N' . ($x[0] + 2) . ':N' . ($x[0] + 1 + $x[1])));
		}
	}
	if ($adabiaya) {
		uxl_template_master($xls, $master, 'AE', 'm_kendaraan', $kendaraan['label']);
		uxl_template_master($xls, $master, 'AF', 'm_kendaraankode', $kendaraan['kode']);
		uxl_template_master($xls, $master, 'AG', 'm_kendaraannama', $kendaraan['nama']);
		uxl_template_master($xls, $master, 'AT', 'm_kendaraannopol', $kendaraan['nopol']);
		$mulaibarang = $jumlahbarang = array();
		foreach ($letakbarang as $x) {
			$mulaibarang[] = (int)$x[0];
			$jumlahbarang[] = $x[1];
		}
		uxl_template_master($xls, $master, 'R', 'm_kelompok', $kelompok);
		uxl_template_master($xls, $master, 'S', 'm_kelompokmulai', $mulaibarang);
		uxl_template_master($xls, $master, 'T', 'm_kelompokjumlah', $jumlahbarang);
		uxl_template_master($xls, $master, 'U', 'm_barang', $barang['label']);
		uxl_template_master($xls, $master, 'V', 'm_barangkode', $barang['kode']);
		uxl_template_master($xls, $master, 'W', 'm_barangnama', $barang['nama']);
		uxl_template_master($xls, $master, 'X', 'm_barangsatuan', $barang['satuan']);
	}
	if ($jenis == 'PABRIK') {
		uxl_template_master($xls, $master, 'AH', 'm_stasiun', array_values($stasiun));
		uxl_template_master($xls, $master, 'AI', 'm_stasiunmulai', array_values($mulaimesin));
		uxl_template_master($xls, $master, 'AJ', 'm_stasiunjumlah', array_values($jumlahmesin));
		uxl_template_master($xls, $master, 'AK', 'm_mesin', $mesin);
		uxl_template_master($xls, $master, 'AL', 'm_sumbertbs', $sumbertbs);
		uxl_template_master($xls, $master, 'AM', 'm_akunpabrik', $akunpabrik);
	}
	uxl_template_master($xls, $master, 'Y', 'm_barangcapex', $barangcapex);
	if ($jenis == 'KEBUN') {
		uxl_template_master($xls, $master, 'Z', 'm_divisi', $awal['divisi']);
	}
	$master->setSheetState(PHPExcel_Worksheet::SHEETSTATE_HIDDEN);
	$xls->addNamedRange(new PHPExcel_NamedRange('m_tahun', $petunjuk, 'B3:B3'));

	# --- sheet isian ---
	$kel5 = array();
	foreach (uxl_ambil("select noakun, max(namaakun) as namaakun from keu_5akun where length(noakun) in (3,5) group by noakun") as $bar) {
		$kel5[$bar['noakun']] = trim(uxl_utf($bar['namaakun']));
	}
	$warna = array('isi' => 'DDEBF7', 'pilih' => 'FFE699', 'rumus' => 'D9D9D9');
	$dulu = ($jenis == 'KEBUN' and !$terisi) ? uxl_kegiatan_dulu($milik, $thn) : array(0, array());
	foreach ($terisi ? $simpan['biaya'] : array() as $x) {
		foreach ($x as $y) {
			$dulu[1] += array_fill_keys(array_keys($y), 1);
		}
	}
	$jmlmaterial = 0;
	# unit inti ditulis lebih dulu, sama dengan Excel RAT
	$intidulu = array_merge(array_values(array_intersect(array(UXL_INTI), $milik)), array_values(array_diff($milik, array(UXL_INTI))));
	foreach (uxl_sheet_excel($jenis, $milik) as $namasheet) {
		# Material dan VRA diletakkan sebelum Biaya_Umum, sesudah semua sheet fase
		if ($jenis == 'KEBUN' and $namasheet == 'Biaya_Umum') {
			$isi = uxl_material_awal($milik);
			if ($terisi) {
				$isi = uxl_material_tersimpan($simpan['material'], $isi);
			}
			$ada = array_flip($barang['kode']);
			foreach ($isi as $i => $x) {
				if (!$terisi and !isset($ada[$x['barang']])) {
					unset($isi[$i]); # barang yang sudah tidak aktif
				}
			}
			$jmlmaterial = count($isi);
			$namakel = array();
			foreach ($kelompok as $x) {
				$namakel[substr($x, 0, 3)] = $x;
			}
			$s = $xls->createSheet();
			$s->setTitle('Material');
			uxl_template_material($xls, $s, $milik, $thn, array_values($isi), $namakel, $warna);
			# file unit plasma saja: tarif Rp/HM dari budget kendaraan yang sudah diupload unit inti
			$kendaraanlama = $terisi ? $simpan['vra'] : (in_array(UXL_INTI, $milik) ? array() : rrt_vra(array('tahun' => $thn, 'unit' => array(UXL_INTI), 'syarat' => array('budget' => ''))));
			$s = $xls->createSheet();
			$s->setTitle('VRA');
			uxl_template_vra($xls, $s, $thn, $vhc, $kendaraanlama, $warna);
			$s = $xls->createSheet();
			$s->setTitle('Alokasi_VRA');
			uxl_template_alokasi($xls, $s, $intidulu, $thn, $terisi ? $simpan['alokasi'] : uxl_alokasi_awal(), uxl_lokasi_vra($intidulu, $awal['divisi'], $namaunit), $warna);
			$s = $xls->createSheet();
			$s->setTitle('Cek Alokasi VRA');
			uxl_template_cekvra($s, $thn);
		}
		$s = $xls->createSheet();
		$s->setTitle($namasheet);
		if (isset($tab[$namasheet])) {
			$f = $tab[$namasheet];
			# semua kegiatan aktif fase itu, yang pernah dibudgetkan ditaruh di atas
			$tulis = array(array(), array());
			if (isset($letak[$fase[$f]])) {
				for ($i = $letak[$fase[$f]][0]; $i < $letak[$fase[$f]][0] + $letak[$fase[$f]][1]; $i++) {
					$tulis[isset($dulu[1][$kegiatan['kode'][$i]]) ? 0 : 1][] = array($kegiatan['kode'][$i], $kegiatan['nama'][$i], $kegiatan['akun'][$i], $kegiatan['satuan'][$i]);
				}
			}
			$x = uxl_unit_biaya($namasheet, $f, $milik, $awal);
			$isi = ($terisi and isset($simpan['biaya'][$namasheet])) ? $simpan['biaya'][$namasheet] : array();
			if ($terisi and uxl_tab_plasma($namasheet)) {
				# unit yang punya biaya di fase ini selalu ditulis walaupun tidak punya bloknya
				$x[0] = array_values(array_intersect(array_diff($milik, array(UXL_INTI)), array_merge($x[0], array_keys($isi))));
				$x[1] = count($x[0]) < count(array_diff($milik, array(UXL_INTI)));
			}
			$master = array();
			foreach ($kegiatan['kode'] as $i => $k) {
				$master[$k] = array($k, $kegiatan['nama'][$i], $kegiatan['akun'][$i], $kegiatan['satuan'][$i]);
			}
			if ($terisi and isset($simpan['req'])) {
				$master += $simpan['req']; # kegiatan baru (kode request) ditulis di baris tambahan dengan nama dan akunnya
			}
			uxl_template_biaya($xls, $s, $namasheet, $f, array_merge($tulis[0], $tulis[1]), array($x[0], $x[1], $namaunit), $thn, $warna, $isi, $master);
			if ($namasheet == (in_array(UXL_INTI, $milik) ? 'Bibitan Inti' : 'LC-TB Pls')) {
				uxl_template_bibit($xls->createSheet(), $awal, $thn, $bibit, $tanam, $warna, $terisi ? array_values($simpan['bibit']) : array());
			}
			continue;
		}
		if ($namasheet == 'Biaya_Umum') {
			$x = array();
			foreach ($umumutama as $label) {
				$x[] = explode(' - ', $label, 2);
			}
			uxl_template_umum($xls, $s, $jenis, $intidulu, $namaunit, $thn, $x, $kel5, $warna, $terisi ? $simpan['umum'] : array(), array_combine($akun['kode'], $akun['nama']) + ($terisi ? $simpan['akunbaru'] : array()));
			continue;
		}
		if ($namasheet == 'Capex') {
			uxl_template_capex($s, $jenis, $milik, $thn, $capex, $kel5, $warna, $terisi ? $simpan['capex'] : array(), array_combine($akun['kode'], $akun['nama']));
			continue;
		}
		uxl_template_tabel($s, $namasheet, $milik, $thn, isset($awal[strtolower($namasheet)]) ? $awal[strtolower($namasheet)] : array(), $warna);
	}
	uxl_template_rangkuman($xls->createSheet(0), $jenis, $nama, $milik, $thn);
	uxl_template_petunjuk($petunjuk, $jenis, $nama, $thn, $milik, $warna, $awal, $dulu[0], $jmlmaterial, count($kendaraan['kode']), $simpan);
	$xls->setActiveSheetIndex(0);

	# rumus ditulis tanpa nilai: dihitung Excel saat dibuka, dan baris yang tidak disentuh tetap terbaca kosong
	$tulis = new PHPExcel_Writer_Excel2007($xls);
	$tulis->setPreCalculateFormulas(false);
	$tulis->setOffice2003Compatibility(true);
	$berkas = tempnam(sys_get_temp_dir(), 'uxl');
	$tulis->save($berkas);
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
	header('Content-Disposition: attachment; filename="' . $awalan . $nama . ($unit == '' ? '' : '_' . $unit) . '_' . $thn . $akhiran . '.xlsx"');
	header('Content-Length: ' . filesize($berkas));
	header('Cache-Control: no-store');
	readfile($berkas);
	unlink($berkas);
	exit;
}

# kegiatan yang dipakai di budget tahun terakhir sebelum $thn: [tahun, [kode kegiatan => 1]]
function uxl_kegiatan_dulu($milik, $thn)
{
	$di = "left(kodeorg,4) in (" . uxl_tanya(count($milik)) . ") and kegiatan is not null and kegiatan<>''";
	$bar = uxl_ambil("select max(tahunbudget) as tahun from bgt_budget where tahunbudget<? and " . $di, array_merge(array($thn), $milik));
	$hasil = array((int)$bar[0]['tahun'], array());
	if ($hasil[0] > 0) {
		foreach (uxl_ambil("select distinct kegiatan from bgt_budget where tahunbudget=? and " . $di, array_merge(array($hasil[0]), $milik)) as $bar) {
			$hasil[1][$bar['kegiatan']] = 1;
		}
	}
	return $hasil;
}

/*
 * Unit yang kegiatannya ditulis di satu sheet biaya: [daftar unit, masih ada unit yang tidak ditulis].
 * Unit plasma yang tidak punya blok di fase itu tidak ditulis. LC-TB dan TBM menampilkan semua: rencana tanam baru diisi user,
 * dan blok yang ditanam tahun itu langsung punya biaya TBM.
 */
function uxl_unit_biaya($sheet, $fase, $milik, $awal)
{
	if (!uxl_tab_plasma($sheet)) {
		return array(array(UXL_INTI), false);
	}
	$plasma = array_values(array_diff($milik, array(UXL_INTI)));
	if ($fase == 'LC-TB' or $fase == 'TBM') {
		return array($plasma, false);
	}
	$ada = array();
	foreach ($awal['areal'] as $b) {
		if (isset($b['Ha TM'])) {
			$ada[$b['Unit']] = 1;
		}
	}
	$unit = array_values(array_intersect($plasma, array_keys($ada)));
	return array($unit, count($unit) < count($plasma));
}

/*
 * Satu sheet biaya per fase dengan bentuk seperti Excel RAT: kop (luas, produksi, total biaya, Rp/Ha, Rp/Kg) di baris 1-4,
 * jumlah di baris 5, judul kolom di baris 7, lalu semua kegiatan sudah tertulis per unit. Di bawah kegiatan tiap unit ada baris
 * kosong untuk tambahan. Sheet Pls punya baris subtotal per unit, kolom Tahun-nya "SUBTOTAL" supaya dilewati saat upload.
 * MATERIAL diambil dari sheet Material dan VRA dari sheet Alokasi_VRA lewat kolom Kunci (unit|fase|kegiatan) yang disembunyikan.
 */
# $isi = data tersimpan [unit][kegiatan], $master = [kode kegiatan => kode, nama, akun, satuan] untuk kegiatan di luar daftar fase ini
function uxl_template_biaya($xls, $s, $nama, $fase, $kegiatan, $unit, $thn, $warna, $isi = array(), $master = array())
{
	$plasma = uxl_tab_plasma($nama);
	$awal = 8;
	# blok baris per unit: [unit, baris subtotal, baris kegiatan pertama, baris tambahan pertama, baris terakhir]
	$blok = array();
	$n = $awal;
	foreach ($unit[0] as $u) {
		$mulai = $n + ($plasma ? 1 : 0);
		$tambah = $mulai + count($kegiatan);
		$akhir = $tambah + 10 - 1 + (isset($isi[$u]) ? count(array_diff_key($isi[$u], array_flip(array_column($kegiatan, 0)))) : 0);
		$blok[] = array($u, $plasma ? $n : 0, $mulai, $tambah, $akhir);
		$n = $akhir + 1;
	}
	if ($unit[1]) {
		# unit yang tidak ditulis masih bisa diisi lewat baris tambahan, unitnya dipilih sendiri
		$blok[] = array('', $n, $n + 1, $n + 1, $n + 15);
		$n += 16;
	}
	$akhir = $n - 1;
	$kol = uxl_tpl_kolom(uxl_template_judul($nama, $thn));
	$ujung = end($kol);
	$sel = uxl_tpl_sel($kol);
	$bagi = $fase == 'BBT' ? 'Rp/Pkk' : 'Rp/Ha';
	$xls->addNamedRange(new PHPExcel_NamedRange('x_kunci_' . strtolower(str_replace(array('-', ' '), '_', $nama)), $s, '$' . $kol['Kunci'] . '$' . $awal . ':$' . $kol['Kunci'] . '$' . $akhir));

	# --- kop ---
	$areal = array();
	foreach (uxl_tpl_kolom(uxl_template_judul('Areal', $thn)) as $j => $k) {
		$areal[$j] = 'Areal!$' . $k . ':$' . $k;
	}
	$ton = array();
	foreach (uxl_tpl_kolom(uxl_template_judul('Produksi', $thn)) as $j => $k) {
		$ton[$j] = 'Produksi!$' . $k . ':$' . $k;
	}
	$luas = array('PNN' => array('Ha TM'), 'TM' => array('Ha TM'), 'TBM' => array('Ha TBM3', 'Ha TBM2', 'Ha TBM1'), 'LC-TB' => array('Ha Rencana TB ' . $thn), 'BBT' => array());
	$hitungluas = function ($syarat) use ($luas, $fase, $areal) {
		$x = array();
		foreach ($luas[$fase] as $j) {
			$x[] = 'SUMIFS(' . $areal[$j] . ',' . $areal['Unit'] . ',"' . $syarat . '")';
		}
		return $fase == 'BBT' ? 'SUMIFS(Kebutuhan_Bibit!$G:$G,Kebutuhan_Bibit!$B:$B,"' . $syarat . '")' : implode('+', $x);
	};
	$syarat = ($plasma ? '<>' : '') . UXL_INTI;
	$judul = array('PNN' => 'PANEN', 'TM' => 'PEMELIHARAAN TM', 'TBM' => 'PEMELIHARAAN TBM', 'LC-TB' => 'LC-TB', 'BBT' => 'Bibitan');
	$label = array('PNN' => 'Luas TM : ', 'TM' => 'Luas TM : ', 'TBM' => 'Luas TBM : ', 'LC-TB' => 'Luas TB : ', 'BBT' => 'Jml Kebutuhan Bbt : ');
	$s->setCellValue($kol['Pekerjaan'] . '1', 'PT Palma Prima Plantation');
	$s->setCellValue($kol['Pekerjaan'] . '2', 'RAT ' . $judul[$fase] . ' Th. ' . $thn);
	$s->setCellValue($kol['Pekerjaan'] . '3', 'Kalimantan Selatan');
	$s->setCellValue('A4', 'Cukup isi Fisik per bulan, TK, dan KONTRAK. MATERIAL dari sheet Material, VRA dari sheet Alokasi_VRA.');
	$luassel = '$' . $kol['TK (Rp)'] . '$3';
	$kgsel = '$' . $kol['TK (Rp)'] . '$4';
	$total = $kol['Biaya (Rp)'] . '1';
	$kop = array(array('Divisi : ', 'PPP ' . ($plasma ? 'Plasma' : 'Inti'), ''), array('Tahun tanam : ', $fase == 'LC-TB' ? $thn : 'all', ''), array($label[$fase], '=' . $hitungluas($syarat), $fase == 'BBT' ? 'Pkk' : 'Ha'));
	$kanan = array(array('Total Biaya : ', '=' . $kol['Biaya (Rp)'] . '5'), array($bagi . ' : ', '=IFERROR(' . $total . '/' . $luassel . ',0)'));
	if (isset($kol['Rp/Kg'])) {
		$kop[] = array('Prod TBS : ', '=SUMIFS(' . $ton['Ton Setahun'] . ',' . $ton['Unit'] . ',"' . $syarat . '")*1000', 'Kg');
		$kanan[] = array('Rp/Kg : ', '=IFERROR(' . $total . '/' . $kgsel . ',0)');
	} else if ($fase == 'LC-TB') {
		foreach (array('LC', 'TB') as $x) {
			$kanan[] = array('Rp/Ha ' . $x . ' : ', '=IFERROR(SUMIF($' . $kol['Fase'] . '$' . $awal . ':$' . $kol['Fase'] . '$' . $akhir . ',"' . $x . '",$' . $kol['Biaya (Rp)'] . '$' . $awal . ':$' . $kol['Biaya (Rp)'] . '$' . $akhir . ')/' . $luassel . ',0)');
		}
	}
	foreach ($kop as $i => $x) {
		$s->setCellValue($kol['Fisik Dikerjakan'] . ($i + 1), $x[0]);
		$s->setCellValue($kol['TK (Rp)'] . ($i + 1), $x[1]);
		$s->setCellValue($kol['MATERIAL (Rp)'] . ($i + 1), $x[2]);
	}
	foreach ($kanan as $i => $x) {
		$s->setCellValue($kol['KONTRAK (Rp)'] . ($i + 1), $x[0]);
		$s->setCellValue($kol['Biaya (Rp)'] . ($i + 1), $x[1]);
	}
	$s->getStyle('A4')->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
	$s->getStyle($kol['Pekerjaan'] . '1:' . $kol['Pekerjaan'] . '3')->getFont()->setBold(true)->setSize(12);
	$s->getStyle($kol['Fisik Dikerjakan'] . '1:' . $kol['Biaya (Rp)'] . '4')->getFont()->setBold(true);
	foreach (array('Fisik Dikerjakan', 'TK (Rp)', 'KONTRAK (Rp)') as $j) {
		$s->getStyle($kol[$j] . '1:' . $kol[$j] . '4')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
	}
	$s->getStyle($kol['TK (Rp)'] . '3')->getNumberFormat()->setFormatCode($fase == 'BBT' ? '#,##0' : '#,##0.00');
	$s->getStyle($kol['TK (Rp)'] . '4')->getNumberFormat()->setFormatCode('#,##0');
	$s->getStyle($kol['Biaya (Rp)'] . '1:' . $kol['Biaya (Rp)'] . '4')->getNumberFormat()->setFormatCode('#,##0');

	# --- judul kolom dan jumlah ---
	uxl_tpl_kepala($s, $kol, 7, array('TK (Rp)' => array('KONTRAK (Rp)', 'BIAYA'), '% Jan' => array('CEK 100% (%)', '%SEBARAN (dari fisik, boleh diganti)'), 'Fisik Jan' => array('CEK 100% (Fisik)', 'SEBARAN FISIK (diisi)'), 'Rp Jan' => array('CEK 100% (Rp)', 'SEBARAN BIAYA (Rp, terisi sendiri)')));
	$s->setCellValue($kol['Pekerjaan'] . '5', 'JUMLAH');
	$s->getStyle('A5:' . $ujung . '5')->getFont()->setBold(true);
	foreach ($kol as $j => $k) {
		if (preg_match('/^Rp \w{3}$|\(Rp\)$/', $j)) {
			$jumlah = array();
			foreach ($blok as $x) {
				if ($x[1] > 0) {
					$s->setCellValue($k . $x[1], '=SUM(' . $k . $x[2] . ':' . $k . $x[4] . ')');
				}
				$jumlah[] = $x[1] > 0 ? $k . $x[1] : 'SUM(' . $k . $x[2] . ':' . $k . $x[4] . ')';
			}
			$s->setCellValue($k . '5', '=' . implode('+', $jumlah));
			$s->getStyle($k . '5')->getNumberFormat()->setFormatCode(uxl_tpl_format($j));
		}
	}

	# --- rumus: [judul kolom] = sel di baris yang sama, {n} = nomor baris ---
	$kode = 'LEFT(%1$s&" - ",FIND(" - ",%1$s&" - ")-1)';
	$cari = '=IF(%1$s="","",IFERROR(INDEX(%2$s,MATCH(' . $kode . ',%3$s,0)),"%4$s"))';
	$material = 'SUMIF(x_matkunci,[Kunci],x_matrp)';
	$vra = 'SUMIF(x_vrakunci,MID([Kunci],6,99),{rpvra})';
	$rumus = uxl_tpl_sebaran('Rp Ikut Sebaran', true, '+IF(N([MATERIAL (Rp)])=0,0,SUMIF(x_matkunci,[Kunci],x_matrp_{bln}))') + array(
		'%Vol Fisik' => '=IFERROR(N([Fisik Dikerjakan])/{luas},0)',
		'Fisik Dikerjakan' => '=IF(SUM([Fisik Jan]:[Fisik Des])=0,"",SUM([Fisik Jan]:[Fisik Des]))',
		'MATERIAL (Rp)' => '=' . $material,
		'VRA (Rp)' => '=' . $vra,
		'Biaya (Rp)' => '=SUM([TK (Rp)]:[KONTRAK (Rp)])',
		'Biaya/Sat' => '=IFERROR([Biaya (Rp)]/[Fisik Dikerjakan],0)',
		$bagi => '=IFERROR([Biaya (Rp)]/{luas},0)',
		'CEK 100% (Fisik)' => '=IF(SUM([Fisik Jan]:[Fisik Des])=0,0,ROUND(N([Fisik Dikerjakan])-SUM([Fisik Jan]:[Fisik Des]),2))',
		'Rp Ikut Sebaran' => '=N([Biaya (Rp)])-IF(N([MATERIAL (Rp)])=0,0,SUMIF(x_matkunci,[Kunci],x_matjadwal))'
	);
	$rumus['CEK 100% (Rp)'] = '=ROUND(N([Biaya (Rp)])-SUM([Rp Jan]:[Rp Des]),2)';
	if (isset($kol['Rp/Kg'])) {
		$rumus['Rp/Kg'] = '=IFERROR([Biaya (Rp)]/{kg},0)';
	}
	# baris tambahan: kegiatan dipilih, keterangannya terisi sendiri. Kegiatan yang sudah ada di atasnya tidak mendapat material dan VRA lagi.
	$sekali = '=IF([Kunci]="",0,IF(COUNTIF($' . $kol['Kunci'] . '$' . ($awal - 1) . ':$' . $kol['Kunci'] . '{n-1},[Kunci])>0,0,%s))';
	$rumustambah = array(
		'Tahun' => '=IF([No Activity]="","",m_tahun)',
		'Unit' => '=IF([No Activity]="","","{unit}")',
		'Pekerjaan' => sprintf($cari, '[No Activity]', 'm_kegiatannama', 'm_kegiatankode', 'TIDAK ADA DI MASTER'),
		'No Akun' => sprintf($cari, '[No Activity]', 'm_kegiatanakun', 'm_kegiatankode', ''),
		'Sat' => sprintf($cari, '[No Activity]', 'm_kegiatansatuan', 'm_kegiatankode', ''),
		'Kunci' => '=IF([No Activity]="","",[Unit]&"|' . $fase . '|"&' . sprintf($kode, '[No Activity]') . ')',
		'MATERIAL (Rp)' => sprintf($sekali, $material),
		'VRA (Rp)' => sprintf($sekali, $vra)
	);
	if (isset($kol['Fase'])) {
		$rumustambah['Fase'] = '=IF([No Activity]="","",IF(LEFT([No Activity],5)="12601","LC","TB"))';
	}
	$abu = array_flip(array('Tahun', 'Unit', 'No Akun', 'Fase', 'No Activity', 'Pekerjaan', 'Sat', '%Vol Fisik', 'MATERIAL (Rp)', 'VRA (Rp)', 'Biaya (Rp)', 'Biaya/Sat', $bagi, 'Rp/Kg', 'Rp Ikut Sebaran', 'Kunci'));
	$lebar = array('Tahun' => 11, 'Unit' => 8, 'No Akun' => 10, 'Fase' => 6, 'No Activity' => 13, 'Pekerjaan' => 42, 'Sat' => 8, 'Rot' => 6, '%Vol Fisik' => 8, 'Fisik Dikerjakan' => 16, 'KONTRAK (Rp)' => 15, 'Biaya (Rp)' => 17, 'Biaya/Sat' => 12, $bagi => 12, 'Rp/Kg' => 9);
	$rpvra = 'INDEX(x_vrarp,0,MATCH([Unit],x_vraunit,0))';
	foreach ($kol as $j => $k) {
		$rentang = $k . $awal . ':' . $k . $akhir;
		$s->getColumnDimension($k)->setWidth(isset($lebar[$j]) ? $lebar[$j] : (preg_match('/^% /', $j) ? 7 : (preg_match('/^Fisik/', $j) ? 11 : 14)));
		$otomatis = (isset($abu[$j]) or preg_match('/^Rp \w{3}$|^CEK /', $j));
		uxl_tpl_isi($s, $k . '7', $warna[$otomatis ? 'rumus' : 'isi']);
		foreach ($blok as $x) {
			if ($j == 'No Activity') {
				uxl_template_pilihan($s, $k . $x[3] . ':' . $k . $x[4], '=m_kegiatan_' . strtolower(str_replace('-', '_', $fase)), true, 'Pilih kegiatan tambahan atau ketik kodenya saja.');
			} else if ($j == 'Unit' and $x[0] == '') {
				uxl_template_pilihan($s, $k . $x[3] . ':' . $k . $x[4], '=m_unitplasma', false, 'Pilih unit plasma.');
				continue;
			} else if ($j == 'MATERIAL (Rp)' or $j == 'VRA (Rp)' or $j == 'Biaya (Rp)') {
				uxl_tpl_kunci($s, $k . $x[2] . ':' . $k . $x[4], $j == 'Biaya (Rp)' ? 'Biaya adalah jumlah TK, MATERIAL, VRA, dan KONTRAK.' : 'Kolom ini diambil dari sheet ' . ($j == 'VRA (Rp)' ? 'Alokasi_VRA' : 'Material') . '. Isi di sheet itu.');
			}
			foreach (array(array($x[2], $rumus), array($x[3], $rumustambah)) as $r) {
				if (isset($r[1][$j])) {
					# Rp/Ha dan Rp/Kg baris plasma memakai luas dan produksi unitnya, yang ditulis di baris subtotal
					$perunit = ($x[1] > 0 and $x[0] != '');
					$teks = strtr(strtr($r[1][$j], array('{rpvra}' => $x[0] == '' ? $rpvra : 'x_vrarp_' . strtolower($x[0]))), $sel + array('{unit}' => $x[0], '{luas}' => $perunit ? '$' . $kol['Fisik Dikerjakan'] . '$' . $x[1] : $luassel, '{kg}' => $perunit ? '$' . $kol['Kunci'] . '$' . $x[1] : $kgsel));
					if ($x[0] == '' and $j == 'VRA (Rp)') {
						$teks = '=IFERROR(' . substr($teks, 1) . ',0)';
					}
					for ($n = $r[0]; $n <= $x[4]; $n++) {
						$s->setCellValue($k . $n, str_replace(array('{n}', '{n-1}'), array($n, $n - 1), $teks));
					}
				}
			}
		}
		if ($otomatis) {
			$s->getStyle($rentang)->getFont()->getColor()->setRGB('595959');
		}
		if ($otomatis and preg_match('/\(Rp\)$/', $j) and $j != 'CEK 100% (Rp)') {
			uxl_tpl_isi($s, $rentang, 'F2F2F2');
		}
		if (uxl_tpl_format($j) != '') {
			$s->getStyle($rentang)->getNumberFormat()->setFormatCode(uxl_tpl_format($j));
		}
	}
	$s->setShowSummaryBelow(false);
	foreach ($blok as $x) {
		foreach ($x[0] == '' ? array() : $kegiatan as $i => $b) {
			$n = $x[2] + $i;
			$s->setCellValue($kol['Tahun'] . $n, $thn);
			$teks = array('Unit' => $x[0], 'No Activity' => $b[0], 'Pekerjaan' => $b[1], 'No Akun' => $b[2], 'Sat' => $b[3], 'Kunci' => $x[0] . '|' . $fase . '|' . $b[0]);
			if (isset($kol['Fase'])) {
				$teks['Fase'] = substr($b[0], 0, 5) == '12601' ? 'LC' : 'TB';
			}
			foreach ($teks as $j => $y) {
				$s->setCellValueExplicit($kol[$j] . $n, $y, PHPExcel_Cell_DataType::TYPE_STRING);
			}
			if (isset($isi[$x[0]][$b[0]])) {
				uxl_isi_biaya($s, $kol, $n, $isi[$x[0]][$b[0]]);
				unset($isi[$x[0]][$b[0]]);
			}
		}
		# kegiatan tersimpan yang kelompoknya di HISYS bukan fase ini: ditulis di baris tambahan
		$n = $x[3];
		foreach (isset($isi[$x[0]]) ? $isi[$x[0]] : array() as $kg => $y) {
			$kg = (string)$kg;
			$b = isset($master[$kg]) ? $master[$kg] : array($kg, '', '', '');
			$teks = array('Unit' => $x[0], 'No Activity' => $kg . ($b[1] == '' ? '' : ' - ' . $b[1]), 'Pekerjaan' => $b[1], 'No Akun' => $b[2], 'Sat' => $b[3]);
			if (isset($kol['Fase'])) {
				$teks['Fase'] = substr($kg, 0, 5) == '12601' ? 'LC' : 'TB';
			}
			$s->setCellValue($kol['Tahun'] . $n, $thn);
			foreach ($teks as $j => $z) {
				$s->setCellValueExplicit($kol[$j] . $n, $z, PHPExcel_Cell_DataType::TYPE_STRING);
			}
			uxl_isi_biaya($s, $kol, $n, $y);
			$n++;
		}
		uxl_tpl_isi($s, $kol['No Activity'] . $x[3] . ':' . $kol['No Activity'] . $x[4], 'FFF2CC');
		if ($x[1] > 0) {
			$s->setCellValue($kol['Tahun'] . $x[1], 'SUBTOTAL');
			$s->setCellValue($kol['Pekerjaan'] . $x[1], $x[0] == '' ? 'UNIT LAIN (pilih unitnya)' : $x[0] . ' ' . $unit[2][$x[0]]);
			if ($x[0] != '') {
				$s->setCellValue($kol['Fisik Dikerjakan'] . $x[1], '=' . $hitungluas($x[0]));
				$s->getStyle($kol['Fisik Dikerjakan'] . $x[1])->getNumberFormat()->setFormatCode('#,##0.00 "Ha"');
				$s->setCellValue($kol[$bagi] . $x[1], '=IFERROR(' . $kol['Biaya (Rp)'] . $x[1] . '/' . $kol['Fisik Dikerjakan'] . $x[1] . ',0)');
				if (isset($kol['Rp/Kg'])) {
					$s->setCellValue($kol['Kunci'] . $x[1], '=SUMIFS(' . $ton['Ton Setahun'] . ',' . $ton['Unit'] . ',"' . $x[0] . '")*1000');
					$s->setCellValue($kol['Rp/Kg'] . $x[1], '=IFERROR(' . $kol['Biaya (Rp)'] . $x[1] . '/' . $kol['Kunci'] . $x[1] . ',0)');
				}
			}
			$s->getStyle('A' . $x[1] . ':' . $ujung . $x[1])->applyFromArray(array('font' => array('bold' => true, 'color' => array('rgb' => '000000')), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'C6E0B4'))));
			for ($n = $x[2]; $n <= $x[4]; $n++) {
				$s->getRowDimension($n)->setOutlineLevel(1);
			}
		}
	}
	$s->getColumnDimension($kol['Rp Ikut Sebaran'])->setVisible(false);
	$s->getColumnDimension($kol['Kunci'])->setVisible(false);
	$s->freezePane($kol['Sat'] . $awal);
}

/*
 * Harga satuan awal per barang: [kode => array(harga, rata-rata pemakaian 12 bulan)]. Harga dari bgt_masterbarang tahun itu,
 * kalau belum ada tahun sebelumnya, kalau belum ada harga rata-rata pengeluaran gudang 12 bulan terakhir di PT ini.
 * Harga master 1 rupiah atau kurang dianggap belum diisi.
 */
function uxl_harga_barang($thn)
{
	$hasil = array();
	foreach (uxl_ambil("select a.kodebarang, sum(a.jumlah*a.hargarata)/sum(a.jumlah) as harga from log_transaksiht b inner join log_transaksidt a on a.notransaksi=b.notransaksi
		where b.tipetransaksi=5 and b.post=1 and b.untukpt=? and b.tanggal>=? and a.jumlah>0 and a.hargarata>0 group by a.kodebarang", array(UXL_PT, date('Y-m-d', strtotime('-12 months')))) as $bar) {
		$hasil[$bar['kodebarang']] = array(round((float)$bar['harga'], 2), round((float)$bar['harga'], 2));
	}
	foreach (uxl_ambil("select a.kodebarang, a.hargasatuan from bgt_masterbarang a inner join bgt_regional_assignment r on r.regional=a.regional where r.kodeunit=? and a.tahunbudget in (?,?) and a.hargasatuan>1 order by a.tahunbudget", array(UXL_INTI, $thn - 1, $thn)) as $bar) {
		$hasil[$bar['kodebarang']] = array((float)$bar['hargasatuan'], isset($hasil[$bar['kodebarang']]) ? $hasil[$bar['kodebarang']][1] : 0.0);
	}
	return $hasil;
}

/*
 * Barang yang biasa dipakai tiap unit: pengeluaran gudang 12 bulan terakhir untuk kegiatan kebun, di luar yang dipakai kendaraan.
 * Fase dan kegiatan diisi dengan yang rupiahnya terbesar, hanya usulan. Urut per kelompok lalu nilai terbesar.
 */
function uxl_material_awal($milik)
{
	$fase = array('PNN' => 'PNN', 'TM' => 'TM', 'TBM' => 'TBM', 'TB' => 'LC-TB', 'BBT' => 'BBT');
	$hasil = array();
	foreach (uxl_ambil("select b.untukunit as unit, a.kodebarang, k.kelompok, a.kodekegiatan, sum(a.jumlah) as jumlah, sum(a.jumlah*a.hargarata) as rp
		from log_transaksiht b inner join log_transaksidt a on a.notransaksi=b.notransaksi
		inner join (select kodekegiatan, min(kelompok) as kelompok from setup_kegiatan where status='1' group by kodekegiatan) k on k.kodekegiatan=a.kodekegiatan
		left join vhc_5master v on v.kodevhc=a.kodemesin
		where b.tipetransaksi=5 and b.post=1 and b.untukpt=? and b.tanggal>=? and b.untukunit in (" . uxl_tanya(count($milik)) . ") and k.kelompok in ('PNN','TM','TBM','TB','BBT')
			and a.kodebarang like '3%' and left(a.kodebarang,2) not in ('32','33','34') and v.kodevhc is null
		group by b.untukunit, a.kodebarang, k.kelompok, a.kodekegiatan order by rp", array_merge(array(UXL_PT, date('Y-m-d', strtotime('-12 months'))), $milik)) as $bar) {
		$k = $bar['unit'] . '|' . $bar['kodebarang'];
		if (!isset($hasil[$k])) {
			$hasil[$k] = array('unit' => $bar['unit'], 'barang' => $bar['kodebarang'], 'jumlah' => 0, 'rp' => 0);
		}
		$hasil[$k]['jumlah'] += $bar['jumlah'];
		$hasil[$k]['rp'] += $bar['rp'];
		# urut rupiah naik, jadi yang terakhir adalah yang terbesar
		$hasil[$k]['fase'] = $fase[$bar['kelompok']];
		$hasil[$k]['kegiatan'] = $bar['kodekegiatan'];
	}
	usort($hasil, function ($a, $b) {
		$x = strcmp(($a['unit'] == UXL_INTI ? '0' : '1') . $a['unit'] . substr($a['barang'], 0, 3), ($b['unit'] == UXL_INTI ? '0' : '1') . $b['unit'] . substr($b['barang'], 0, 3));
		return $x != 0 ? $x : ($a['rp'] == $b['rp'] ? strcmp($a['barang'], $b['barang']) : ($a['rp'] < $b['rp'] ? 1 : -1));
	});
	return $hasil;
}

# pekerjaan kendaraan 12 bulan terakhir per fase, kegiatan, dan jenis VRA: daftar array(fase, kode, jenis, jam). Hanya baris usulan di Alokasi_VRA.
function uxl_alokasi_awal()
{
	$fase = array('PNN' => 'PNN', 'TM' => 'TM', 'TBM' => 'TBM', 'TB' => 'LC-TB', 'BBT' => 'BBT', 'KNT' => 'UMUM');
	$jenis = array_flip(array_keys(rrt_jenis_vra()));
	$hasil = array();
	foreach (uxl_ambil("select k.kelompok, a.jenispekerjaan, k.noakun, v.jenisvhc, v.detailvhc, sum(a.jumlah) as jam from vhc_runht r inner join vhc_rundt a on a.notransaksi=r.notransaksi inner join vhc_5master v on v.kodevhc=r.kodevhc
		inner join (select kodekegiatan, min(kelompok) as kelompok, max(noakun) as noakun from setup_kegiatan where status='1' group by kodekegiatan) k on k.kodekegiatan=a.jenispekerjaan
		where r.tanggal>=? and left(if(v.kodetraksi<>'',v.kodetraksi,v.kodeorg),4)=? and a.jumlah>0 group by k.kelompok, a.jenispekerjaan, k.noakun, v.jenisvhc, v.detailvhc", array(date('Y-m-d', strtotime('-12 months')), UXL_INTI)) as $bar) {
		if (!isset($fase[$bar['kelompok']]) or ($bar['kelompok'] == 'KNT' and substr($bar['noakun'], 0, 1) != '7')) {
			continue;
		}
		$f = $fase[$bar['kelompok']];
		$kode = $f == 'UMUM' ? trim($bar['noakun']) : $bar['jenispekerjaan'];
		$x = rrt_jenis_alat($bar['jenisvhc'], (string)$bar['detailvhc']);
		$k = $f . '|' . $kode . '|' . $x;
		if (!isset($hasil[$k])) {
			$hasil[$k] = array($f, $kode, $x, 0);
		}
		$hasil[$k][3] += $bar['jam'];
	}
	$urut = array('PNN' => 0, 'TM' => 1, 'TBM' => 2, 'LC-TB' => 3, 'BBT' => 4, 'UMUM' => 5);
	usort($hasil, function ($a, $b) use ($urut, $jenis) {
		return $a[0] != $b[0] ? $urut[$a[0]] - $urut[$b[0]] : ($a[1] != $b[1] ? strcmp($a[1], $b[1]) : $jenis[$a[2]] - $jenis[$b[2]]);
	});
	return $hasil;
}

# nama rentang satu kolom untuk rumus antar sheet
function uxl_tpl_nama($xls, $s, $nama, $kolom, $awal, $akhir, $sampai = '')
{
	$xls->addNamedRange(new PHPExcel_NamedRange($nama, $s, '$' . $kolom . '$' . $awal . ':$' . ($sampai == '' ? $kolom : $sampai) . '$' . $akhir));
}

# tulis rumus per kolom dari baris $awal sampai $akhir, sekalian format angka dan warna tulisan kolom otomatis
function uxl_tpl_rumus($s, $kol, $rumus, $awal, $akhir)
{
	$sel = uxl_tpl_sel($kol);
	foreach ($kol as $j => $k) {
		if (isset($rumus[$j])) {
			$isi = strtr($rumus[$j], $sel);
			for ($n = $awal; $n <= $akhir; $n++) {
				$s->setCellValue($k . $n, str_replace('{n}', $n, $isi));
			}
		}
		if (uxl_tpl_format($j) != '') {
			$s->getStyle($k . $awal . ':' . $k . $akhir)->getNumberFormat()->setFormatCode(uxl_tpl_format($j));
		}
	}
}

# semua nama rentang Kunci di sheet fase yang ada di file ini, dipakai untuk memeriksa kegiatan Material dan Alokasi_VRA
function uxl_tpl_adakegiatan($milik, $kunci, $plasma = null)
{
	$x = array();
	foreach (uxl_sheet_excel('KEBUN', $milik) as $t) {
		if ($t == 'Biaya_Umum' or (array_key_exists($t, uxl_tab_fase()) and ($plasma === null or uxl_tab_plasma($t) == $plasma))) {
			$x[] = 'COUNTIF(x_kunci_' . strtolower(str_replace(array('-', ' '), '_', $t)) . ',' . $kunci . ')';
		}
	}
	return count($x) > 0 ? implode('+', $x) : '0';
}

/*
 * Sheet Material: satu baris satu barang untuk satu kegiatan, sudah terisi barang yang biasa dipakai. Susunan kanan mengikuti
 * sheet Pupuk di Excel RAT (kebutuhan setahun lalu sebaran Jan-Des). Baris tanpa Kebutuhan tidak disimpan.
 */
function uxl_template_material($xls, $s, $milik, $thn, $awaldata, $barang, $warna)
{
	$kol = uxl_tpl_kolom(uxl_template_judul('Material', $thn));
	$ujung = end($kol);
	$awal = 6;
	$tambah = $awal + count($awaldata);
	$akhir = $tambah + 299;
	$s->getTabColor()->setRGB('ED7D31');
	$s->setCellValue('A1', 'PT Palma Prima Plantation');
	$s->setCellValue('A2', 'RAT MATERIAL DAN PUPUK Th. ' . $thn);
	$s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(12);
	$s->setCellValue('A3', isset($awaldata[0]['butuh']) ? 'Berisi ' . count($awaldata) . ' baris yang tersimpan di HISYS. Isi Kebutuhan per bulan, atau Kebutuhan 1 Th saja (per bulannya ikut Fisik kegiatan). Barang lain: pilih di baris kosong paling bawah. Pengajuan baru (belum ada di sistem): kosongkan Kode Barang, isi Kelompok Barang, Nama Barang, Sat, dan Harga Sat.' : 'Sudah terisi ' . count($awaldata) . ' baris barang yang dipakai 12 bulan terakhir (sampai ' . date('d-m-Y') . '). Isi Kebutuhan per bulan, atau Kebutuhan 1 Th saja (per bulannya ikut Fisik kegiatan). Baris tanpa Kebutuhan tidak disimpan. Barang lain: pilih di baris kosong paling bawah. Pengajuan baru (belum ada di sistem): kosongkan Kode Barang, isi Kelompok Barang, Nama Barang, Sat, dan Harga Sat.');
	$s->getStyle('A3')->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
	uxl_tpl_kepala($s, $kol, 5, array('Qty Pakai 12 Bln' => array('Harga Rata-rata 12 Bln', 'PEMAKAIAN 12 BULAN TERAKHIR (acuan)'), 'Kebutuhan 1 Th' => array('Total Biaya (Rp)', 'RENCANA KEBUTUHAN'), 'Kebutuhan Jan' => array('CEK 100% (Kebutuhan)', 'SEBARAN KEBUTUHAN'), 'Rp Jan' => array('Rp Des', 'SEBARAN BIAYA (Rp, terisi sendiri)')));
	$s->setCellValue($kol['Harga Sat (Rp)'] . '2', 'Total Biaya : ');
	$s->setCellValue($kol['Total Biaya (Rp)'] . '2', '=SUM(' . $kol['Total Biaya (Rp)'] . $awal . ':' . $kol['Total Biaya (Rp)'] . $akhir . ')');
	$s->getStyle($kol['Harga Sat (Rp)'] . '2:' . $kol['Total Biaya (Rp)'] . '2')->getFont()->setBold(true);
	$s->getStyle($kol['Total Biaya (Rp)'] . '2')->getNumberFormat()->setFormatCode('#,##0');

	$kode = 'LEFT(%1$s&" - ",FIND(" - ",%1$s&" - ")-1)';
	$cari = '=IF(%1$s="","",IFERROR(INDEX(%2$s,MATCH(' . $kode . ',%3$s,0)),%4$s))';
	$rumus = array(
		'Tahun' => '=IF(AND([Kode Barang]="",[Nama Barang]=""),"",m_tahun)',
		'Pekerjaan' => sprintf($cari, '[No Activity]', 'm_kegiatannama', 'm_kegiatankode', '"TIDAK ADA DI MASTER"'),
		'Nama Barang' => sprintf($cari, '[Kode Barang]', 'm_barangnama', 'm_barangkode', '"TIDAK ADA DI DAFTAR"'),
		'Sat' => sprintf($cari, '[Kode Barang]', 'm_barangsatuan', 'm_barangkode', '""'),
		'Harga Rata-rata 12 Bln' => sprintf($cari, '[Kode Barang]', 'm_barangrata', 'm_barangkode', '0'),
		'Harga Sat (Rp)' => sprintf($cari, '[Kode Barang]', 'm_barangharga', 'm_barangkode', '0'),
		'Kebutuhan 1 Th' => '=IF(SUM([Kebutuhan Jan]:[Kebutuhan Des])=0,"",SUM([Kebutuhan Jan]:[Kebutuhan Des]))',
		'Total Biaya (Rp)' => '=ROUND(N([Kebutuhan 1 Th])*N([Harga Sat (Rp)]),0)',
		'CEK 100% (Kebutuhan)' => '=IF(SUM([Kebutuhan Jan]:[Kebutuhan Des])=0,0,ROUND(N([Kebutuhan 1 Th])-SUM([Kebutuhan Jan]:[Kebutuhan Des]),2))',
		'Rp Berjadwal' => '=SUM([Rp Jan]:[Rp Des])',
		'Kunci' => '=IF(OR(AND([Kode Barang]="",[Nama Barang]=""),[No Activity]="",N([Kebutuhan 1 Th])=0),"",[Unit]&"|"&[Fase]&"|"&' . sprintf($kode, '[No Activity]') . ')'
	);
	if (count($milik) == 1) {
		$rumus['Unit'] = '=IF(AND([Kode Barang]="",[Nama Barang]=""),"","' . $milik[0] . '")';
	}
	$bulan = array_map('ucfirst', uxl_bulan());
	foreach ($bulan as $i => $x) {
		$bulat = 'ROUND(N([Total Biaya (Rp)])*[Kebutuhan ' . $x . ']/SUM([Kebutuhan Jan]:[Kebutuhan Des]),0)';
		if ($i > 0) {
			$sisa = 'N([Total Biaya (Rp)])-SUM([Rp Jan]:[Rp ' . $bulan[$i - 1] . '])';
			$bulat = $i == 11 ? $sisa : 'IF(SUM([Kebutuhan ' . $bulan[$i + 1] . ']:[Kebutuhan Des])=0,' . $sisa . ',' . $bulat . ')';
		}
		$rumus['Rp ' . $x] = '=IF(N([Kebutuhan ' . $x . '])=0,0,' . $bulat . ')';
	}
	uxl_tpl_rumus($s, $kol, $rumus, $awal, $akhir);
	$lebar = array('Tahun' => 8, 'Unit' => 8, 'Fase' => 8, 'No Activity' => 13, 'Pekerjaan' => 34, 'Kelompok Barang' => 24, 'Kode Barang' => 14, 'Nama Barang' => 36, 'Sat' => 8, 'Harga Sat (Rp)' => 14, 'Total Biaya (Rp)' => 17);
	foreach ($kol as $j => $k) {
		$s->getColumnDimension($k)->setWidth(isset($lebar[$j]) ? $lebar[$j] : 13);
		$pilih = in_array($j, array('Fase', 'No Activity', 'Kelompok Barang', 'Kode Barang')) || ($j == 'Unit' and count($milik) > 1);
		$isi = preg_match('/^Kebutuhan|^Harga Sat/', $j);
		uxl_tpl_isi($s, $k . '5', $warna[$pilih ? 'pilih' : ($isi ? 'isi' : 'rumus')]);
		if (!$pilih and !$isi) {
			$s->getStyle($k . $awal . ':' . $k . $akhir)->getFont()->getColor()->setRGB('595959');
		}
		if (preg_match('/12 Bln$|^Total Biaya|^Rp \w{3}$/', $j)) {
			uxl_tpl_isi($s, $k . $awal . ':' . $k . $akhir, 'F2F2F2');
		}
	}
	foreach ($awaldata as $i => $b) {
		$n = $awal + $i;
		foreach (array('Unit' => $b['unit'], 'Fase' => $b['fase'], 'No Activity' => $b['kegiatan'], 'Kode Barang' => $b['barang']) as $j => $x) {
			$s->setCellValueExplicit($kol[$j] . $n, $x, PHPExcel_Cell_DataType::TYPE_STRING);
		}
		$kel = substr($b['barang'], 0, 3);
		$s->setCellValue($kol['Kelompok Barang'] . $n, isset($barang[$kel]) ? $barang[$kel] : $kel);
		if (rrt_brg_kode($b['barang']) and isset($b['namabaru'])) {
			# pengajuan baru: nama dan satuan dari budget, bukan dari daftar barang
			$s->setCellValueExplicit($kol['Nama Barang'] . $n, $b['namabaru'], PHPExcel_Cell_DataType::TYPE_STRING);
			$s->setCellValueExplicit($kol['Sat'] . $n, $b['satbaru'], PHPExcel_Cell_DataType::TYPE_STRING);
			uxl_tpl_isi($s, $kol['Kode Barang'] . $n . ':' . $kol['Nama Barang'] . $n, 'FFF4C2');
		}
		$s->setCellValue($kol['Qty Pakai 12 Bln'] . $n, round($b['jumlah'], 2));
		$s->setCellValue($kol['Rp Pakai 12 Bln'] . $n, round($b['rp'], 0));
		if (isset($b['butuh'])) {
			$s->setCellValue($kol['Tahun'] . $n, $thn);
			$s->setCellValue($kol['Harga Sat (Rp)'] . $n, $b['harga']);
			if ($b['bulan'] === null) {
				$s->setCellValue($kol['Kebutuhan 1 Th'] . $n, $b['butuh']);
			}
			foreach ($b['bulan'] === null ? array() : $b['bulan'] as $i1 => $x) {
				if ($x > 0) {
					$s->setCellValue($kol['Kebutuhan ' . $bulan[$i1]] . $n, $x);
				}
			}
		}
	}
	uxl_tpl_isi($s, $kol['Kode Barang'] . $tambah . ':' . $kol['Kode Barang'] . $akhir, 'FFF2CC');
	$r = function ($j) use ($kol, $awal, $akhir) {
		return $kol[$j] . $awal . ':' . $kol[$j] . $akhir;
	};
	if (count($milik) > 1) {
		uxl_template_pilihan($s, $r('Unit'), '=m_unit', false, 'Pilih unit.');
	}
	$g = '$' . $kol['Kelompok Barang'] . $awal;
	uxl_template_pilihan($s, $r('Fase'), '=m_fase', false, 'Fase = sheet tempat kegiatannya.');
	uxl_template_pilihan($s, $r('No Activity'), '=INDIRECT("m_kegiatan_"&LOWER(SUBSTITUTE($' . $kol['Fase'] . $awal . ',"-","_")))', true, 'Daftar mengikuti Fase. Boleh ketik kodenya saja.');
	uxl_template_pilihan($s, $r('Kelompok Barang'), '=m_kelompok', false, 'Pilih kelompok supaya daftar Kode Barang lebih pendek.');
	uxl_template_pilihan($s, $r('Kode Barang'), '=OFFSET(m_barang,IFERROR(INDEX(m_kelompokmulai,MATCH(' . $g . ',m_kelompok,0)),0),0,IFERROR(INDEX(m_kelompokjumlah,MATCH(' . $g . ',m_kelompok,0)),ROWS(m_barang)),1)', true, 'Pilih barang atau ketik kodenya saja.');
	uxl_tpl_kunci($s, $r('Total Biaya (Rp)'), 'Total Biaya = Kebutuhan 1 Th x Harga Sat.');
	$x = '$' . $kol['Kunci'] . $awal;
	uxl_tpl_merah($s, $kol['Fase'] . $awal . ':' . $kol['Pekerjaan'] . $akhir, 'AND(' . $x . '<>"",' . uxl_tpl_adakegiatan($milik, $x) . '=0)');
	$x = '$' . $kol['Harga Rata-rata 12 Bln'] . $awal;
	$y = '$' . $kol['Harga Sat (Rp)'] . $awal;
	uxl_tpl_merah($s, $r('Harga Sat (Rp)'), 'AND(N(' . $x . ')>0,OR(N(' . $y . ')>' . $x . '*3,N(' . $y . ')<' . $x . '/3))');
	uxl_tpl_nama($xls, $s, 'x_matkunci', $kol['Kunci'], $awal, $akhir);
	uxl_tpl_nama($xls, $s, 'x_matrp', $kol['Total Biaya (Rp)'], $awal, $akhir);
	uxl_tpl_nama($xls, $s, 'x_matjadwal', $kol['Rp Berjadwal'], $awal, $akhir);
	foreach ($bulan as $x) {
		uxl_tpl_nama($xls, $s, 'x_matrp_' . $x, $kol['Rp ' . $x], $awal, $akhir);
	}
	$s->getColumnDimension($kol['Rp Berjadwal'])->setVisible(false);
	$s->getColumnDimension($kol['Kunci'])->setVisible(false);
	$s->setAutoFilter('A5:' . $ujung . $akhir);
	$s->freezePane($kol['Sat'] . $awal);
}

/*
 * Sheet VRA: sama dengan "REKAP RAT VRA PER UNIT" di Excel RAT. Kendaraan aktif sudah tertulis per jenis, tiap jenis punya 3 baris kosong.
 * $simpan = budget kendaraan yang sudah tersimpan, dipakai di file unit plasma supaya tarif Rp/HM-nya sudah ada.
 */
function uxl_template_vra($xls, $s, $thn, $vhc, $simpan, $warna)
{
	$kol = uxl_tpl_kolom(uxl_template_judul('VRA', $thn));
	$ujung = end($kol);
	$awal = 6;
	$s->getTabColor()->setRGB('4472C4');
	$s->setCellValue('A1', 'PT Palma Prima Plantation');
	$s->setCellValue('A2', 'REKAP RAT VRA PER UNIT Th ' . $thn);
	$s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(12);
	$s->setCellValue('A3', 'Isi TOTAL HM, KM dan biayanya per kendaraan. Kendaraan yang belum dibeli: di baris kosong ketik kode sementaranya (kode unit, 3 angka, lalu NEW) dan namanya. Biaya ini dibebankan ke kegiatan lewat sheet Alokasi_VRA.');
	$s->getStyle('A3')->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
	uxl_tpl_kepala($s, $kol, 5, array('UPAH' => array('TOTAL BIAYA', 'BIAYA'), 'HM Jan' => array('CEK 100% (HM)', 'SEBARAN HM, KM (boleh kosong = rata)')));
	$perjenis = array();
	foreach ($vhc as $k => $x) {
		if ($x['status'] == '1') {
			$perjenis[$x['jenis']][$k] = $x;
		}
	}
	foreach ($simpan as $x) {
		# jenis yang tersimpan yang dipakai, termasuk kendaraan yang belum ada di master atau sudah tidak aktif
		$k = $x['kodevhc'];
		$ada = isset($vhc[$k]) ? $vhc[$k] : array('unit' => UXL_INTI, 'nopol' => '', 'nama' => $x['nama'], 'jenis' => $x['jenis']);
		unset($perjenis[$ada['jenis']][$k]);
		$perjenis[$x['jenis']][$k] = $ada;
		$lama[$x['kodevhc']] = $x;
	}
	$lama = isset($lama) ? $lama : array();
	$angka = array('TOTAL HM, KM', 'UPAH', 'BBM', 'PELUMAS', 'SUKU CADANG', 'SERVICE EKSTERNAL', 'PAJAK & ASURANSI', 'LAIN - LAIN', 'TOTAL BIAYA');
	$n = $awal;
	$subtotal = $baris = array();
	foreach (rrt_jenis_vra() as $jenis => $x) {
		$daftar = isset($perjenis[$jenis]) ? $perjenis[$jenis] : array();
		ksort($daftar);
		$sub = $n;
		$subtotal[$jenis] = $sub;
		$s->setCellValue('A' . $n, 'SUBTOTAL');
		$s->setCellValue($kol['Kode Tipe VRA'] . $n, $x[0]);
		$s->setCellValue($kol['Nama Kendaraan'] . $n, $x[1]);
		$ahr = $n + count($daftar) + 3;
		foreach ($angka as $j) {
			$s->setCellValue($kol[$j] . $n, '=SUM(' . $kol[$j] . ($n + 1) . ':' . $kol[$j] . $ahr . ')');
		}
		foreach (uxl_bulan() as $b) {
			$k = $kol['HM ' . ucfirst($b)];
			$s->setCellValue($k . $n, '=SUM(' . $k . ($n + 1) . ':' . $k . $ahr . ')');
		}
		$s->getStyle('A' . $n . ':' . $ujung . $n)->applyFromArray(array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'C6E0B4'))));
		$no = 0;
		foreach ($daftar + array('+1' => null, '+2' => null, '+3' => null) as $k => $v) {
			$n++;
			$no++;
			$baris[] = array($n, $jenis, $v === null ? '' : (string)$k, $v);
			$s->setCellValue($kol['No'] . $n, $no);
			$s->setCellValue($kol['Kode Tipe VRA'] . $n, $x[0]);
			$s->setCellValue($kol['Kode Input RAT'] . $n, $jenis);
		}
		$n++;
	}
	$akhir = $n - 1;
	$rumus = array(
		'TOTAL HM, KM' => '=IF(SUM([HM Jan]:[HM Des])=0,"",SUM([HM Jan]:[HM Des]))', 'TOTAL BIAYA' => '=SUM([UPAH]:[LAIN - LAIN])', 'RP/HM, KM' => '=IFERROR([TOTAL BIAYA]/[TOTAL HM, KM],0)',
		'CEK 100% (HM)' => '=IF(SUM([HM Jan]:[HM Des])=0,0,ROUND(N([TOTAL HM, KM])-SUM([HM Jan]:[HM Des]),2))'
	);
	$kosong = array(
		'Tahun' => '=IF([Kode Alat]="","",m_tahun)', 'Unit' => '=IF([Kode Alat]="","","' . UXL_INTI . '")',
		'No Polisi' => '=IF([Kode Alat]="","",IFERROR(INDEX(m_kendaraannopol,MATCH([Kode Alat],m_kendaraankode,0)),""))', 'Nama Kendaraan' => '=IF([Kode Alat]="","",IFERROR(INDEX(m_kendaraannama,MATCH([Kode Alat],m_kendaraankode,0)),""))'
	);
	uxl_tpl_rumus($s, $kol, array('RP/HM, KM' => $rumus['RP/HM, KM']), $awal, $akhir + 1);
	foreach ($baris as $b) {
		list($n, $jenis, $k, $v) = $b;
		uxl_tpl_rumus($s, $kol, $rumus + ($v === null ? $kosong : array()), $n, $n);
		if ($v === null) {
			uxl_tpl_isi($s, $kol['Kode Alat'] . $n, 'FFF2CC');
			uxl_template_pilihan($s, $kol['Kode Alat'] . $n, '=m_kendaraankode', true, '(isi kode kendaraan dari master). Yang belum dibeli: kode unit, 3 angka, lalu NEW.');
			continue;
		}
		$s->setCellValue($kol['Tahun'] . $n, $thn);
		foreach (array('Unit' => $v['unit'], 'Kode Alat' => $k, 'No Polisi' => $v['nopol'], 'Nama Kendaraan' => $v['nama']) as $j => $x) {
			$s->setCellValueExplicit($kol[$j] . $n, $x, PHPExcel_Cell_DataType::TYPE_STRING);
		}
		if (isset($lama[$k])) {
			if (isset($lama[$k]['bulan'])) {
				foreach (uxl_bulan() as $i => $x) {
					$s->setCellValue($kol['HM ' . ucfirst($x)] . $n, $lama[$k]['bulan'][$i]);
				}
			} else {
				$s->setCellValue($kol['TOTAL HM, KM'] . $n, round($lama[$k]['hm'], 5));
			}
			foreach (array_values($lama[$k]['komponen']) as $i => $x) {
				$s->setCellValue($kol[$angka[$i + 1]] . $n, round($x, 2));
			}
		}
	}
	$jadi = array($awal, $akhir);
	# GRAND TOTAL lalu rekap per jenis
	$no = $akhir + 1;
	$s->setCellValue('A' . $no, 'TOTAL');
	$s->setCellValue($kol['Nama Kendaraan'] . $no, 'GRAND TOTAL BUDGET VRA');
	$kolangka = array_merge($angka, array_map(function ($b) {
		return 'HM ' . ucfirst($b);
	}, uxl_bulan()));
	foreach ($kolangka as $j) {
		$x = array();
		foreach ($subtotal as $b) {
			$x[] = $kol[$j] . $b;
		}
		$s->setCellValue($kol[$j] . $no, '=' . implode('+', $x));
	}
	$s->getStyle('A' . $no . ':' . $ujung . $no)->applyFromArray(array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'D9D9D9'))));
	$no += 2;
	$s->setCellValue('A' . $no, 'TOTAL');
	$s->setCellValue($kol['Nama Kendaraan'] . $no, 'REKAP PER JENIS KENDARAAN');
	$s->getStyle($kol['Nama Kendaraan'] . $no)->getFont()->setBold(true);
	foreach (rrt_jenis_vra() as $jenis => $x) {
		$no++;
		$s->setCellValue('A' . $no, 'TOTAL');
		$s->setCellValue($kol['Kode Tipe VRA'] . $no, $x[0]);
		$s->setCellValue($kol['Kode Input RAT'] . $no, $jenis);
		$s->setCellValue($kol['Nama Kendaraan'] . $no, 'Subtotal ' . $x[1]);
		foreach ($angka as $j) {
			$s->setCellValue($kol[$j] . $no, '=' . $kol[$j] . $subtotal[$jenis]);
		}
	}
	uxl_tpl_rumus($s, $kol, array('RP/HM, KM' => $rumus['RP/HM, KM']), $akhir + 3, $no);
	foreach ($kolangka as $j) {
		$s->getStyle($kol[$j] . $awal . ':' . $kol[$j] . $no)->getNumberFormat()->setFormatCode(uxl_tpl_format($j));
	}
	$lebar = array('Tahun' => 11, 'Unit' => 8, 'No' => 5, 'Kode Tipe VRA' => 9, 'Kode Input RAT' => 28, 'Kode Alat' => 14, 'No Polisi' => 12, 'Nama Kendaraan' => 48, 'TOTAL BIAYA' => 17, 'Keterangan' => 26);
	foreach ($kol as $j => $k) {
		$s->getColumnDimension($k)->setWidth(isset($lebar[$j]) ? $lebar[$j] : (preg_match('/^HM /', $j) ? 10 : 15));
		$isi = preg_match('/^(TOTAL HM|UPAH|BBM|PELUMAS|SUKU|SERVICE|PAJAK|LAIN|Keterangan|HM )/', $j);
		uxl_tpl_isi($s, $k . '5', $warna[$isi ? 'isi' : 'rumus']);
	}
	uxl_tpl_kunci($s, $kol['TOTAL BIAYA'] . $awal . ':' . $kol['TOTAL BIAYA'] . $akhir, 'TOTAL BIAYA adalah jumlah UPAH sampai LAIN - LAIN.');
	foreach (array('x_vraalat' => 'Kode Alat', 'x_vrajenis' => 'Kode Input RAT', 'x_vrahm' => 'TOTAL HM, KM', 'x_vratotal' => 'TOTAL BIAYA', 'x_vranama' => 'Nama Kendaraan') as $nama => $j) {
		uxl_tpl_nama($xls, $s, $nama, $kol[$j], $jadi[0], $jadi[1]);
	}
	$s->freezePane($kol['TOTAL HM, KM'] . $awal);
}

# kolom lokasi HM di Alokasi_VRA: kode => judul. Unit inti per divisi, plasma per unit, sama dengan Excel RAT.
function uxl_lokasi_vra($milik, $divisi, $nama)
{
	$hasil = array();
	foreach ($milik as $u) {
		$hasil[$u] = $u == UXL_INTI ? 'INTI (umum, bibitan)' : (isset($nama[$u]) ? $nama[$u] : $u);
		foreach ($u == UXL_INTI ? $divisi : array() as $d) {
			if (substr($d, 0, 4) == $u) {
				$hasil[$d] = 'INTI DIVISI ' . (int)substr($d, 4);
			}
		}
	}
	return $hasil;
}

/*
 * Sheet Alokasi_VRA: HM/KM per kegiatan, jenis VRA, dan divisi atau unit. Biaya = HM x Rp/HM dari sheet VRA.
 * Hasilnya mengisi kolom VRA di sheet fase (x_vrakunci, x_vrarp_unit) dan sheet Cek Alokasi VRA.
 */
function uxl_template_alokasi($xls, $s, $milik, $thn, $awaldata, $lokasi, $warna)
{
	$judul = array('Tahun', 'Fase', 'No Activity', 'Pekerjaan', 'Kode Input RAT', 'Kode Alat', 'Nama Kendaraan', 'Jml HM Pakai 12 Bln');
	foreach ($lokasi as $l => $x) {
		$judul[] = 'HM ' . $l;
	}
	array_push($judul, 'Total HM-KM', 'Rp/HM-KM', 'Total Biaya (Rp)', 'Jml HM Inti', 'Jml HM Plasma', 'Jml Rp Inti', 'Jml Rp Plasma', 'Kunci', 'Cek Kegiatan');
	foreach ($milik as $u) {
		$judul[] = 'Jml Rp ' . $u;
	}
	$kol = uxl_tpl_kolom($judul);
	$awal = 6;
	$tambah = $awal + count($awaldata);
	$akhir = $tambah + 99;
	$s->getTabColor()->setRGB('4472C4');
	$s->setCellValue('A1', 'PT Palma Prima Plantation');
	$s->setCellValue('A2', 'ALOKASI VRA Th ' . $thn);
	$s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(12);
	$s->setCellValue('A3', 'Isi HM/KM di divisi atau unit yang memakai. ' . (isset($awaldata[0][5]) ? 'Berisi ' . count($awaldata) . ' baris yang tersimpan di HISYS. ' : 'Sudah tertulis ' . count($awaldata) . ' pasangan kegiatan dan jenis VRA yang dikerjakan 12 bulan terakhir, yang tidak dipakai dibiarkan kosong. ') . 'Kode Alat hanya diisi bila untuk satu kendaraan tertentu. Biaya umum: Fase UMUM, No Activity = nomor akun.');
	$s->getStyle('A3')->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
	$ujunglokasi = 'HM ' . key(array_slice($lokasi, -1, 1, true));
	uxl_tpl_kepala($s, $kol, 5, array('Total HM-KM' => array('Total Biaya (Rp)', 'TOTAL')));
	foreach ($lokasi as $l => $x) {
		$s->setCellValue($kol['HM ' . $l] . '4', $x);
	}
	foreach ($milik as $u) {
		$s->setCellValue($kol['Jml Rp ' . $u] . '4', $u);
	}
	$kode = 'LEFT(%1$s&" - ",FIND(" - ",%1$s&" - ")-1)';
	$x = sprintf($kode, '[No Activity]');
	$rumus = array(
		'Tahun' => '=IF([Fase]="","",m_tahun)',
		'Pekerjaan' => '=IF([No Activity]="","",IFERROR(INDEX(m_kegiatannama,MATCH(' . $x . ',m_kegiatankode,0)),IFERROR(INDEX(m_akunnama,MATCH(' . $x . ',m_akunkode,0)),"TIDAK ADA DI MASTER")))',
		'Nama Kendaraan' => '=IF([Kode Alat]="","",IFERROR(INDEX(x_vranama,MATCH([Kode Alat],x_vraalat,0)),"TIDAK ADA DI SHEET VRA"))',
		'Total HM-KM' => '=SUM([' . 'HM ' . key($lokasi) . ']:[' . $ujunglokasi . '])',
		'Rp/HM-KM' => '=IF([Kode Input RAT]="",0,IF([Kode Alat]<>"",IFERROR(SUMIF(x_vraalat,[Kode Alat],x_vratotal)/SUMIF(x_vraalat,[Kode Alat],x_vrahm),0),IFERROR(SUMIF(x_vrajenis,[Kode Input RAT],x_vratotal)/SUMIF(x_vrajenis,[Kode Input RAT],x_vrahm),0)))',
		'Kunci' => '=IF(OR([No Activity]="",[Fase]="",[Fase]="LAINNYA",[Total HM-KM]=0),"",[Fase]&"|"&' . $x . ')'
	);
	$hm = $rp = array(0 => array(), 1 => array());
	$cek = array();
	foreach ($milik as $u) {
		$i = $u == UXL_INTI ? 0 : 1;
		$bagian = array();
		foreach ($lokasi as $l => $x) {
			if (substr($l, 0, 4) == $u) {
				$hm[$i][] = 'N([HM ' . $l . '])';
				$bagian[] = 'ROUND(N([HM ' . $l . '])*[Rp/HM-KM],0)';
			}
		}
		$rumus['Jml Rp ' . $u] = '=' . implode('+', $bagian);
		$rp[$i][] = '[Jml Rp ' . $u . ']';
		$cek[] = '(AND([Jml Rp ' . $u . ']>0,' . uxl_tpl_adakegiatan($milik, '"' . $u . '|"&[Kunci]', $i == 1) . '=0))';
	}
	foreach (array('Inti', 'Plasma') as $i => $x) {
		$rumus['Jml HM ' . $x] = '=' . (count($hm[$i]) > 0 ? implode('+', $hm[$i]) : '0');
		$rumus['Jml Rp ' . $x] = '=' . (count($rp[$i]) > 0 ? implode('+', $rp[$i]) : '0');
	}
	$rumus['Total Biaya (Rp)'] = '=[Jml Rp Inti]+[Jml Rp Plasma]';
	$rumus['Cek Kegiatan'] = '=IF([Kunci]="",0,IF(OR(' . implode(',', $cek) . '),1,0))';
	uxl_tpl_rumus($s, $kol, $rumus, $awal, $akhir);
	$lebar = array('Tahun' => 8, 'Fase' => 10, 'No Activity' => 14, 'Pekerjaan' => 38, 'Kode Input RAT' => 28, 'Kode Alat' => 13, 'Nama Kendaraan' => 24, 'Total Biaya (Rp)' => 17);
	foreach ($kol as $j => $k) {
		$s->getColumnDimension($k)->setWidth(isset($lebar[$j]) ? $lebar[$j] : 12);
		$pilih = in_array($j, array('Fase', 'No Activity', 'Kode Input RAT', 'Kode Alat'));
		$isi = substr($j, 0, 3) == 'HM ';
		uxl_tpl_isi($s, $k . '5', $warna[$pilih ? 'pilih' : ($isi ? 'isi' : 'rumus')]);
		if (!$pilih and !$isi) {
			$s->getStyle($k . $awal . ':' . $k . $akhir)->getFont()->getColor()->setRGB('595959');
		}
		if (preg_match('/HM|Rp/', $j) and !$isi) {
			$s->getStyle($k . $awal . ':' . $k . $akhir)->getNumberFormat()->setFormatCode(strpos($j, 'HM') !== false && substr($j, 0, 3) != 'Rp/' ? '#,##0.00;-#,##0.00;' : '#,##0;-#,##0;');
		}
		if (preg_match('/^(Jml (HM|Rp) (Inti|Plasma|[A-Z0-9]{4})|Kunci|Cek Kegiatan)$/', $j)) {
			$s->getColumnDimension($k)->setVisible(false);
		}
	}
	foreach ($awaldata as $i => $b) {
		$n = $awal + $i;
		foreach (array('Fase' => $b[0], 'No Activity' => $b[1], 'Kode Input RAT' => $b[2]) as $j => $x) {
			$s->setCellValueExplicit($kol[$j] . $n, $x, PHPExcel_Cell_DataType::TYPE_STRING);
		}
		if ($b[3] > 0) {
			$s->setCellValue($kol['Jml HM Pakai 12 Bln'] . $n, round($b[3], 2));
		}
		if (isset($b[5])) {
			$s->setCellValue($kol['Tahun'] . $n, $thn);
			if ($b[4] != '') {
				$s->setCellValueExplicit($kol['Kode Alat'] . $n, $b[4], PHPExcel_Cell_DataType::TYPE_STRING);
			}
			foreach ($b[5] as $l => $x) {
				$s->setCellValue($kol['HM ' . $l] . $n, round($x, 5));
			}
		}
	}
	uxl_tpl_isi($s, $kol['Fase'] . $tambah . ':' . $kol['Fase'] . $akhir, 'FFF2CC');
	$r = function ($j, $sampai = '') use ($kol, $awal, $akhir) {
		return $kol[$j] . $awal . ':' . $kol[$sampai == '' ? $j : $sampai] . $akhir;
	};
	uxl_template_pilihan($s, $r('Fase'), '=m_fasealokasi', false, 'Fase = sheet tempat kegiatannya. UMUM = sheet Biaya_Umum. LAINNYA = tidak dibebankan ke budget ini.');
	uxl_template_pilihan($s, $r('No Activity'), '=INDIRECT("m_kegiatan_"&LOWER(SUBSTITUTE($' . $kol['Fase'] . $awal . ',"-","_")))', true, 'Daftar mengikuti Fase. Untuk UMUM pilih nomor akun.');
	uxl_template_pilihan($s, $r('Kode Input RAT'), '=m_jenisvra', false, 'Jenis VRA. Tarifnya rata-rata semua kendaraan jenis itu di sheet VRA.');
	uxl_template_pilihan($s, $r('Kode Alat'), '=x_vraalat', true, 'Boleh kosong. Diisi bila hanya satu kendaraan yang dipakai, tarifnya mengikuti kendaraan itu.');
	uxl_tpl_kunci($s, $r('Total HM-KM', 'Total Biaya (Rp)'), 'Terisi sendiri dari HM/KM dan sheet VRA.');
	uxl_tpl_merah($s, $r('Fase', 'Pekerjaan'), '$' . $kol['Cek Kegiatan'] . $awal . '=1');
	uxl_tpl_nama($xls, $s, 'x_vrakunci', $kol['Kunci'], $awal, $akhir);
	foreach (array('x_alofase' => 'Fase', 'x_alojenis' => 'Kode Input RAT', 'x_alohm' => 'Total HM-KM', 'x_alorp' => 'Total Biaya (Rp)', 'x_alohminti' => 'Jml HM Inti', 'x_alohmplasma' => 'Jml HM Plasma', 'x_alorpinti' => 'Jml Rp Inti', 'x_alorpplasma' => 'Jml Rp Plasma') as $nama => $j) {
		uxl_tpl_nama($xls, $s, $nama, $kol[$j], $awal, $akhir);
	}
	foreach ($milik as $u) {
		uxl_tpl_nama($xls, $s, 'x_vrarp_' . strtolower($u), $kol['Jml Rp ' . $u], $awal, $akhir);
	}
	uxl_tpl_nama($xls, $s, 'x_vrarp', $kol['Jml Rp ' . $milik[0]], $awal, $akhir, $kol['Jml Rp ' . end($milik)]);
	uxl_tpl_nama($xls, $s, 'x_vraunit', $kol['Jml Rp ' . $milik[0]], 4, 4, $kol['Jml Rp ' . end($milik)]);
	$s->setAutoFilter('A5:' . $kol['Total Biaya (Rp)'] . $akhir);
	$s->freezePane($kol['Nama Kendaraan'] . $awal);
}

# sama dengan sheet Rekap di Excel "Cek Alokasi VRA": budget kendaraan dibanding yang sudah dialokasikan. Semua rumus, tidak dibaca saat upload.
function uxl_template_cekvra($s, $thn)
{
	$s->getTabColor()->setRGB('4472C4');
	$s->setCellValue('A1', 'PT Palma Prima Plantation');
	$s->setCellValue('A2', 'Cek Alokasi RAT VRA Th ' . $thn);
	$s->setCellValue('A3', 'Terisi sendiri. VAR merah = HM atau biaya kendaraan yang belum (atau kelebihan) dialokasikan di sheet Alokasi_VRA.');
	$s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(12);
	$fase = array('Panen' => 'PNN', 'TM' => 'TM', 'TBM' => 'TBM', 'LC-TB' => 'LC-TB', 'BBT' => 'BBT', 'Umum' => 'UMUM', 'Lainnya' => 'LAINNYA', 'Total' => '');
	$grup = array('RAT' => 3, 'TERINPUT' => 3, 'VAR' => 3, 'HM-KM ALOKASI' => 8, 'BIAYA ALOKASI' => 8, 'CEK RP/HM' => 8);
	$kolom = function ($i) {
		return PHPExcel_Cell::stringFromColumnIndex($i);
	};
	$abu = array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'D9D9D9')), 'alignment' => array('horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER, 'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER, 'wrap' => true));
	$n = 5;
	foreach (array(array('TOTAL PPP', 'x_alohm', 'x_alorp'), array('TERINPUT INTI', 'x_alohminti', 'x_alorpinti'), array('TERINPUT PLASMA', 'x_alohmplasma', 'x_alorpplasma')) as $urut => $blok) {
		$s->setCellValue('A' . $n, $blok[0]);
		$s->getStyle('A' . $n)->getFont()->setBold(true)->setSize(12);
		$atas = $n + 1;
		$i = 3;
		foreach ($grup as $g => $x) {
			$s->setCellValue($kolom($i) . $atas, $g);
			$s->mergeCells($kolom($i) . $atas . ':' . $kolom($i + $x - 1) . $atas);
			foreach ($x == 3 ? array('Total HMKM', 'Total Biaya Rp.', 'Rp/HM-KM') : array_keys($fase) as $y => $j) {
				$s->setCellValue($kolom($i + $y) . ($atas + 1), $j);
			}
			$i += $x;
		}
		foreach (array('Kode VRA', 'Kode Input RAT', 'Nama Kendaraan') as $i => $j) {
			$s->setCellValue($kolom($i) . ($atas + 1), $j);
		}
		$ujung = $kolom(35);
		$s->getStyle('A' . $atas . ':' . $ujung . ($atas + 1))->applyFromArray($abu);
		$n = $atas + 2;
		$mulai = $n;
		$isi = function ($n, $rumus) use ($s, $kolom, $urut) {
			for ($i = 3; $i < 36; $i++) {
				$k = $kolom($i);
				if ($urut > 0 and ($i < 6 or ($i > 8 and $i < 12))) {
					continue; # blok Inti dan Plasma tidak punya budget kendaraan sendiri
				}
				if ($i == 11) {
					# selisih tarif hanya berarti bila sudah ada yang dialokasikan; pembulatan rupiah diabaikan
					$x = '=IF(' . $kolom(6) . $n . '=0,0,ROUND(' . $kolom(5) . $n . '-' . $kolom(8) . $n . ',0))';
				} else if ($i == 5 or $i == 8) {
					$x = '=IFERROR(' . $kolom($i - 1) . $n . '/' . $kolom($i - 2) . $n . ',0)';
				} else if ($i >= 9 and $i < 12) {
					$x = '=ROUND(' . $kolom($i - 6) . $n . '-' . $kolom($i - 3) . $n . ',2)';
				} else if ($i >= 28) {
					$x = '=IFERROR(' . $kolom($i - 8) . $n . '/' . $kolom($i - 16) . $n . ',0)';
				} else {
					$x = $rumus($i);
				}
				$s->setCellValue($k . $n, $x);
			}
		};
		foreach (rrt_jenis_vra() as $jenis => $x) {
			$s->setCellValue('A' . $n, $x[0]);
			$s->setCellValue('B' . $n, $jenis);
			$s->setCellValue('C' . $n, 'Subtotal ' . $x[1]);
			$isi($n, function ($i) use ($n, $blok, $fase, $kolom) {
				if ($i == 3 or $i == 4) {
					return '=SUMIF(x_vrajenis,$B' . $n . ',' . ($i == 3 ? 'x_vrahm' : 'x_vratotal') . ')';
				}
				if ($i == 6 or $i == 7) {
					return '=' . $kolom($i == 6 ? 19 : 27) . $n;
				}
				$f = array_values($fase);
				$y = ($i - 12) % 8;
				if ($y == 7) {
					return '=SUM(' . $kolom($i - 7) . $n . ':' . $kolom($i - 1) . $n . ')';
				}
				return '=SUMIFS(' . $blok[$i < 20 ? 1 : 2] . ',x_alojenis,$B' . $n . ',x_alofase,"' . $f[$y] . '")';
			});
			$n++;
		}
		$s->setCellValue('C' . $n, 'Total');
		$isi($n, function ($i) use ($n, $mulai, $kolom) {
			return '=SUM(' . $kolom($i) . $mulai . ':' . $kolom($i) . ($n - 1) . ')';
		});
		$s->getStyle('A' . $n . ':' . $ujung . $n)->applyFromArray(array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'D9D9D9'))));
		$s->getStyle('A' . $atas . ':' . $ujung . $n)->applyFromArray(array('borders' => array('allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN, 'color' => array('rgb' => 'BFBFBF')))));
		$s->getStyle('D' . $mulai . ':' . $ujung . $n)->getNumberFormat()->setFormatCode('#,##0;-#,##0;"-"');
		$s->getStyle('J' . $mulai . ':L' . $n)->getNumberFormat()->setFormatCode('[Red]#,##0.00;[Red]-#,##0.00;"-"');
		$n += 2;
	}
	foreach (array(9, 30, 30) as $i => $x) {
		$s->getColumnDimension($kolom($i))->setWidth($x);
	}
	for ($i = 3; $i < 36; $i++) {
		$s->getColumnDimension($kolom($i))->setWidth(in_array($i, array(4, 7, 10)) || ($i >= 20 && $i < 28) ? 16 : 12);
	}
	$s->freezePane('D5');
	$s->getProtection()->setSheet(true); # tanpa kata sandi, hanya mencegah rumus tertimpa
}

/*
 * Biaya_Umum: akun sudah tertulis per kelompok seperti sheet Umum di Excel RAT dan Budget HO, diulang per unit.
 * $akun = daftar array(kode, nama), $kelompok = [5 digit => nama].
 */
# $isi = data tersimpan [unit][akun], $namaakun = [akun => nama]
function uxl_template_umum($xls, $s, $jenis, $milik, $namaunit, $thn, $akun, $kelompok, $warna, $isi = array(), $namaakun = array())
{
	$kebun = $jenis == 'KEBUN';
	$kol = uxl_tpl_kolom(uxl_template_judul('Biaya_Umum', $thn));
	$ujung = end($kol);
	$awal = 8;
	$judul = array('KEBUN' => array('REKAP BUDGET UMUM Th ' . $thn, 'KEBUN'), 'HOLDING' => array('Rekap RAT Umum - Kantor Jakarta (HO)', 'Th ' . $thn), 'KANWIL' => array('Rekap RAT Umum - Regional Office (RO)', 'Th ' . $thn), 'PABRIK' => array('REKAP BUDGET UMUM Th ' . $thn, 'PABRIK'));
	$s->setCellValue('A1', 'PT Palma Prima Plantation');
	$s->setCellValue('A2', $judul[$jenis][0]);
	$s->setCellValue('A3', $judul[$jenis][1]);
	$s->getStyle('A1:A3')->getFont()->setBold(true)->setSize(12);
	$s->setCellValue('A4', 'Isi biaya setahun di akun yang dipakai. Sebaran per bulan: isi % tiap bulan, atau biarkan kosong supaya dibagi rata 12 bulan.' . ($kebun ? ' VRA diambil dari sheet Alokasi_VRA (Fase UMUM).' : ''));
	$s->getStyle('A4')->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
	uxl_tpl_kepala($s, $kol, 7, array('Tenaga Kerja (Rp)' => array('Jasa Kontrak (Rp)', 'Biaya (Rp)'), '% Jan' => array('CEK 100% (%)', '%SEBARAN (boleh kosong = rata)'), 'Rp Jan' => array('CEK 100% (Rp)', 'SEBARAN BIAYA (Rp, terisi sendiri)')));
	$areal = uxl_tpl_kolom(uxl_template_judul('Areal', $thn));
	if ($kebun) {
		foreach (array('TB' => array('Ha Rencana TB ' . $thn), 'TBM' => array('Ha TBM3', 'Ha TBM2', 'Ha TBM1'), 'TM' => array('Ha TM'), 'Planted' => array('Ha Planted')) as $x => $y) {
			$z = array();
			foreach ($y as $j) {
				# baris CONTOH tidak punya unit, jadi yang dijumlahkan hanya baris berunit
				$z[] = 'SUMIFS(Areal!$' . $areal[$j] . ':$' . $areal[$j] . ',Areal!$' . $areal['Unit'] . ':$' . $areal['Unit'] . ',"????")';
			}
			$i = isset($i) ? $i + 1 : 1;
			$k = $i == 4 ? array('Jasa Kontrak (Rp)', 'Total Biaya (Rp)') : array('Tenaga Kerja (Rp)', 'Material (Rp)');
			$s->setCellValue($kol[$k[0]] . ($i == 4 ? 1 : $i), 'Luas ' . $x . ' (Ha) : ');
			$s->getStyle($kol[$k[0]] . ($i == 4 ? 1 : $i))->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
			$s->setCellValue($kol[$k[1]] . ($i == 4 ? 1 : $i), '=' . implode('+', $z));
			$s->getStyle($kol[$k[1]] . ($i == 4 ? 1 : $i))->getNumberFormat()->setFormatCode('#,##0.00');
		}
	}
	$kode = 'LEFT(%1$s&" - ",FIND(" - ",%1$s&" - ")-1)';
	$rumus = uxl_tpl_sebaran('Total Biaya (Rp)', false) + array('Total Biaya (Rp)' => '=SUM([Tenaga Kerja (Rp)]:[Jasa Kontrak (Rp)])');
	$tambahan = array(
		'Tahun' => '=IF([Activity No]="","",m_tahun)',
		'Nama Activity' => '=IF([Activity No]="","",IFERROR(INDEX(m_akunnama,MATCH(' . sprintf($kode, '[Activity No]') . ',m_akunkode,0)),"TIDAK ADA DI MASTER"))'
	);
	$angka = preg_grep('/\(Rp\)$|^Rp \w{3}$/', array_keys($kol));
	$sub = array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'E2EFDA')));
	$n = $awal;
	$unitbaris = array();
	foreach ($milik as $u) {
		$baris = $n;
		$unitbaris[] = $baris;
		$s->setCellValue('A' . $n, 'SUBTOTAL');
		$s->setCellValue($kol['Nama Activity'] . $n, $u . ' ' . (isset($namaunit[$u]) ? $namaunit[$u] : ''));
		$luas = $kebun ? 'SUMIFS(Areal!$' . $areal['Ha Planted'] . ':$' . $areal['Ha Planted'] . ',Areal!$' . $areal['Unit'] . ':$' . $areal['Unit'] . ',"' . $u . '")' : '0';
		$s->setCellValue($kol['Kunci'] . $n, '=' . $luas);
		$perha = '=IFERROR([Total Biaya (Rp)]/$' . $kol['Kunci'] . '$' . $baris . ',0)';
		$khusus = array('Rp/Ha' => $perha) + ($kebun ? array('VRA (Rp)' => '=IF([Kunci]="",0,SUMIF(x_vrakunci,MID([Kunci],6,99),x_vrarp_' . strtolower($u) . '))') : array());
		$n++;
		$grup = array();
		$no = 0;
		$kini = '';
		$mulai = $n;
		$tutup = function ($dari, $sampai) use (&$grup, $s, $kol, $angka) {
			foreach ($angka as $j) {
				$s->setCellValue($kol[$j] . $dari, '=SUM(' . $kol[$j] . ($dari + 1) . ':' . $kol[$j] . $sampai . ')');
			}
			$grup[] = $dari;
		};
		$judulgrup = 0;
		# akun tersimpan di luar daftar ditulis di AKUN LAIN, yang tetap punya 5 baris kosong
		$punya = isset($isi[$u]) ? $isi[$u] : array();
		$lain = array_map('strval', array_keys(array_diff_key($punya, array_flip(array_column($akun, 0)))));
		foreach (array_merge($akun, array_fill(0, 5 + count($lain), null)) as $x) {
			$g = $x === null ? '+' : substr($x[0], 0, 5);
			if ($x !== null and !isset($kelompok[$g]) and isset($kelompok[substr($g, 0, 3)])) {
				$g = substr($g, 0, 3); # akun tanpa kelompok 5 digit digabung ke kelompok 3 digitnya
			}
			if ($g != $kini) {
				if ($judulgrup > 0) {
					$tutup($judulgrup, $n - 1);
				}
				$kini = $g;
				$judulgrup = $n;
				$s->setCellValue('A' . $n, 'SUBTOTAL');
				$s->setCellValue($kol['No Urut'] . $n, chr(65 + count($grup) % 26));
				if ($g != '+') {
					$s->setCellValueExplicit($kol['Activity No'] . $n, $g, PHPExcel_Cell_DataType::TYPE_STRING);
				}
				$s->setCellValue($kol['Nama Activity'] . $n, $g == '+' ? 'AKUN LAIN (pilih akunnya)' : (isset($kelompok[$g]) ? $kelompok[$g] : $g));
				$s->getStyle('A' . $n . ':' . $ujung . $n)->applyFromArray($sub);
				$n++;
			}
			$no++;
			$s->setCellValue($kol['No Urut'] . $n, $no);
			if ($x === null) {
				uxl_tpl_rumus($s, $kol, array('Unit' => '=IF([Activity No]="","","' . $u . '")', 'Kunci' => '=IF([Activity No]="","","' . $u . '|UMUM|"&' . sprintf($kode, '[Activity No]') . ')') + $tambahan, $n, $n);
				uxl_tpl_isi($s, $kol['Activity No'] . $n, 'FFF2CC');
				uxl_template_pilihan($s, $kol['Activity No'] . $n, '=m_akunumum', true, 'Pilih dari daftar atau ketik nomor akunnya saja.');
				if (count($lain) > 0) {
					$y = array_shift($lain);
					$s->setCellValue($kol['Tahun'] . $n, $thn);
					$s->setCellValueExplicit($kol['Unit'] . $n, $u, PHPExcel_Cell_DataType::TYPE_STRING);
					$s->setCellValueExplicit($kol['Activity No'] . $n, $y . (isset($namaakun[$y]) ? ' - ' . $namaakun[$y] : ''), PHPExcel_Cell_DataType::TYPE_STRING);
					if (rrt_req_kode($y) and isset($namaakun[$y])) {
						# akun pengajuan baru tidak ada di daftar akun Excel, namanya ditulis langsung
						$s->setCellValueExplicit($kol['Nama Activity'] . $n, $namaakun[$y], PHPExcel_Cell_DataType::TYPE_STRING);
					}
					uxl_isi_umum($s, $kol, $n, $punya[$y], $kebun);
				}
			} else {
				if (isset($punya[$x[0]])) {
					uxl_isi_umum($s, $kol, $n, $punya[$x[0]], $kebun);
				}
				$s->setCellValue($kol['Tahun'] . $n, $thn);
				foreach (array('Unit' => $u, 'Activity No' => $x[0], 'Nama Activity' => $x[1], 'Kunci' => $u . '|UMUM|' . $x[0]) as $j => $y) {
					$s->setCellValueExplicit($kol[$j] . $n, $y, PHPExcel_Cell_DataType::TYPE_STRING);
				}
			}
			$n++;
		}
		$tutup($judulgrup, $n - 1);
		foreach ($grup as $i => $g) {
			$ahr = isset($grup[$i + 1]) ? $grup[$i + 1] - 1 : $n - 1;
			uxl_tpl_rumus($s, $kol, $rumus + $khusus, $g + 1, $ahr);
			$s->setCellValue($kol['Rp/Ha'] . $g, str_replace('{n}', $g, strtr($perha, uxl_tpl_sel($kol))));
		}
		foreach ($angka as $j) {
			$x = array();
			foreach ($grup as $g) {
				$x[] = $kol[$j] . $g;
			}
			$s->setCellValue($kol[$j] . $baris, '=' . implode('+', $x));
		}
		$s->setCellValue($kol['Rp/Ha'] . $baris, str_replace('{n}', $baris, strtr($perha, uxl_tpl_sel($kol))));
		$s->getStyle('A' . $baris . ':' . $ujung . $baris)->applyFromArray(array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'C6E0B4'))));
		for ($i = $mulai; $i < $n and count($milik) > 1; $i++) {
			$s->getRowDimension($i)->setOutlineLevel(1);
		}
	}
	$akhir = $n - 1;
	$s->setCellValue($kol['Nama Activity'] . '5', 'JUMLAH');
	foreach ($angka as $j) {
		$x = array();
		foreach ($unitbaris as $g) {
			$x[] = $kol[$j] . $g;
		}
		$s->setCellValue($kol[$j] . '5', '=' . implode('+', $x));
		$s->getStyle($kol[$j] . '5:' . $kol[$j] . $akhir)->getNumberFormat()->setFormatCode(uxl_tpl_format($j));
	}
	$s->getStyle('A5:' . $ujung . '5')->getFont()->setBold(true);
	$s->getStyle($kol['Rp/Ha'] . $awal . ':' . $kol['Rp/Ha'] . $akhir)->getNumberFormat()->setFormatCode('#,##0;-#,##0;');
	$lebar = array('Tahun' => 11, 'Unit' => 8, 'No Urut' => 7, 'Activity No' => 13, 'Nama Activity' => 46, 'Rp/Ha' => 12);
	foreach ($kol as $j => $k) {
		$s->getColumnDimension($k)->setWidth(isset($lebar[$j]) ? $lebar[$j] : (preg_match('/^% /', $j) ? 7 : 15));
		$isi = preg_match('/^% |^Tenaga|^Material|^Jasa/', $j) || ($j == 'VRA (Rp)' and !$kebun);
		uxl_tpl_isi($s, $k . '7', $warna[$isi ? 'isi' : 'rumus']);
	}
	uxl_tpl_kunci($s, $kol['Total Biaya (Rp)'] . $awal . ':' . $kol['Total Biaya (Rp)'] . $akhir, 'Total Biaya adalah jumlah Tenaga Kerja sampai Jasa Kontrak.');
	if ($kebun) {
		uxl_tpl_kunci($s, $kol['VRA (Rp)'] . $awal . ':' . $kol['VRA (Rp)'] . $akhir, 'Kolom ini diambil dari sheet Alokasi_VRA, Fase UMUM.');
		uxl_tpl_isi($s, $kol['VRA (Rp)'] . '7', $warna['rumus']);
		uxl_tpl_nama($xls, $s, 'x_kunci_biaya_umum', $kol['Kunci'], $awal, $akhir);
	}
	$s->getColumnDimension($kol['Kunci'])->setVisible(false);
	if (!$kebun) {
		$s->getColumnDimension($kol['Rp/Ha'])->setVisible(false);
	}
	$s->setShowSummaryBelow(false);
	$s->freezePane($kol['Tenaga Kerja (Rp)'] . $awal);
}

/*
 * Capex: dikelompokkan per akun 5 digit seperti "INPUT BUDGET CAPITAL EXPENDITURE" di Excel RAT, tiap kelompok 30 baris kosong.
 * $akun = daftar label akun (kode - nama) sesuai urutan m_akuncapex, $kelompok = [5 digit => nama].
 */
# $isi = data tersimpan, $namaakun = [akun => nama]
function uxl_template_capex($s, $jenis, $milik, $thn, $akun, $kelompok, $warna, $isi = array(), $namaakun = array())
{
	$kebun = $jenis == 'KEBUN';
	$kol = uxl_tpl_kolom(uxl_template_judul('Capex', $thn));
	$ujung = end($kol);
	$awal = 8;
	$s->setCellValue('A1', 'PT Palma Prima Plantation');
	$s->setCellValue('A2', 'INPUT BUDGET CAPITAL EXPENDITURE NON TANAMAN Th ' . $thn);
	$s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(12);
	$s->setCellValue('A4', 'Satu baris satu barang. Pilih No Akun dulu, daftar Jenis Aset mengikuti akun. Isi Rp di bulan rencana belinya.');
	$s->getStyle('A4')->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
	uxl_tpl_kepala($s, $kol, 7, array('No Akun' => array('Jenis Aset', 'ALOKASI AKUN'), 'Kode Barang' => array('Harga Sat (Rp)', 'RENCANA KEBUTUHAN'), 'Rp Jan' => array('CEK 100% (Rp)', 'SEBARAN BIAYA (Rp, diisi)')));
	$areal = uxl_tpl_kolom(uxl_template_judul('Areal', $thn));
	$luas = '$' . $kol['Harga Sat (Rp)'] . '$1';
	if ($kebun) {
		$s->setCellValue($kol['Qty Item'] . '1', 'Luas Planted (Ha) : ');
		$s->getStyle($kol['Qty Item'] . '1')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
		$s->setCellValue($kol['Harga Sat (Rp)'] . '1', '=SUMIFS(Areal!$' . $areal['Ha Planted'] . ':$' . $areal['Ha Planted'] . ',Areal!$' . $areal['Unit'] . ':$' . $areal['Unit'] . ',"????")');
		$s->getStyle($kol['Harga Sat (Rp)'] . '1')->getNumberFormat()->setFormatCode('#,##0.00');
	}
	$kode = 'LEFT([No Akun]&" - ",FIND(" - ",[No Akun]&" - ")-1)';
	$rumus = array(
		'Tahun' => '=IF(AND([No Akun]="",[Nama Item Capital]=""),"",m_tahun)',
		'Nama Akun' => '=IF([No Akun]="","",IFERROR(INDEX(m_akunnama,MATCH(' . $kode . ',m_akunkode,0)),"TIDAK ADA DI MASTER"))',
		'Total Biaya (Rp)' => '=ROUND(N([Qty Item])*N([Harga Sat (Rp)]),2)',
		'CEK 100% (Rp)' => '=ROUND([Total Biaya (Rp)]-SUM([Rp Jan]:[Rp Des]),2)'
	);
	if ($kebun) {
		$rumus['Rp/Ha'] = '=IFERROR([Total Biaya (Rp)]/' . $luas . ',0)';
	}
	if (count($milik) == 1) {
		$rumus['Unit'] = '=IF(AND([No Akun]="",[Nama Item Capital]=""),"","' . $milik[0] . '")';
	}
	# letak akun tiap kelompok di m_akuncapex; akun yang tidak berurutan masuk kelompok terakhir
	$letak = array();
	foreach ($akun as $i => $x) {
		$g = substr($x, 0, 5);
		if (!isset($letak[$g])) {
			$letak[$g] = array($i, 0);
		}
		if ($letak[$g][0] + $letak[$g][1] == $i) {
			$letak[$g][1]++;
		}
	}
	$grup = array();
	foreach (array('12701', '12702', '12703', '12704', '12705', '12706', '12707') as $g) {
		if (isset($letak[$g])) {
			$grup[$g] = isset($kelompok[$g]) ? $kelompok[$g] : $g;
		}
	}
	$grup['+'] = 'LAINNYA';
	$angka = preg_grep('/^Total Biaya|^Rp \w{3}$|^CEK/', array_keys($kol));
	$pergrup = array();
	$bulan = uxl_bulan();
	foreach ($isi as $x) {
		$g = substr($x['No Akun'], 0, 5);
		$pergrup[isset($grup[$g]) ? $g : '+'][] = $x;
	}
	$n = $awal;
	$urut = 0;
	$jumlah = array();
	foreach ($grup as $g => $nama) {
		$urut++;
		$punya = isset($pergrup[$g]) ? $pergrup[$g] : array();
		$ahr = $n + max(30, count($punya) + 10);
		$jumlah[] = $n;
		$s->setCellValue('A' . $n, 'SUBTOTAL');
		$s->setCellValue($kol['No Urut'] . $n, $urut);
		if ($g != '+') {
			$s->setCellValueExplicit($kol['No Akun'] . $n, (string)$g, PHPExcel_Cell_DataType::TYPE_STRING);
		}
		$s->setCellValue($kol['Nama Akun'] . $n, $nama);
		foreach ($angka as $j) {
			$s->setCellValue($kol[$j] . $n, '=SUM(' . $kol[$j] . ($n + 1) . ':' . $kol[$j] . $ahr . ')');
		}
		$s->getStyle('A' . $n . ':' . $ujung . $n)->applyFromArray(array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'C6E0B4'))));
		$m = $n + 1;
		uxl_tpl_rumus($s, $kol, $rumus, $m, $ahr);
		for ($i = $m; $i <= $ahr; $i++) {
			$s->setCellValue($kol['No Urut'] . $i, $i - $n);
		}
		foreach ($punya as $i => $x) {
			$s->setCellValue($kol['Tahun'] . ($m + $i), $thn);
			foreach ($x['bulan'] as $j => $y) {
				if ($y > 0) {
					$s->setCellValue($kol['Rp ' . ucfirst($bulan[$j])] . ($m + $i), $y);
				}
			}
			unset($x['bulan'], $x['kunci']);
			if (isset($namaakun[$x['No Akun']])) {
				$x['No Akun'] .= ' - ' . $namaakun[$x['No Akun']];
			}
			foreach ($x as $j => $y) {
				if (is_string($y) and $y != '') {
					$s->setCellValueExplicit($kol[$j] . ($m + $i), $y, PHPExcel_Cell_DataType::TYPE_STRING);
				} else if (!is_string($y)) {
					$s->setCellValue($kol[$j] . ($m + $i), $y);
				}
			}
		}
		$r = function ($j) use ($kol, $m, $ahr) {
			return $kol[$j] . $m . ':' . $kol[$j] . $ahr;
		};
		$x = 'LEFT($' . $kol['No Akun'] . $m . ',7)';
		if (count($milik) > 1) {
			uxl_template_pilihan($s, $r('Unit'), '=m_unit', false, 'Pilih unit.');
		}
		uxl_template_pilihan($s, $r('No Akun'), $g == '+' ? '=m_akuncapex' : '=OFFSET(m_akuncapex,' . $letak[$g][0] . ',0,' . $letak[$g][1] . ',1)', true, 'Pilih dari daftar atau ketik nomor akunnya saja.');
		uxl_template_pilihan($s, $r('Jenis Aset'), '=OFFSET(m_aset,IFERROR(INDEX(m_asetmulai,MATCH(' . $x . ',m_asetakun,0)),0),0,IFERROR(INDEX(m_asetjumlah,MATCH(' . $x . ',m_asetakun,0)),ROWS(m_aset)),1)', false, 'Daftar mengikuti No Akun yang dipilih.');
		uxl_template_pilihan($s, $r('Kode Barang'), '=m_barangcapex', true, 'Pilih dari daftar atau ketik kodenya saja. Boleh kosong bila barangnya belum ada di master.');
		uxl_tpl_kunci($s, $r('Total Biaya (Rp)'), 'Total Biaya = Qty Item x Harga Sat.');
		$n = $ahr + 1;
	}
	$s->setCellValue($kol['Nama Akun'] . '5', 'JUMLAH');
	foreach ($angka as $j) {
		$x = array();
		foreach ($jumlah as $b) {
			$x[] = $kol[$j] . $b;
		}
		$s->setCellValue($kol[$j] . '5', '=' . implode('+', $x));
		$s->getStyle($kol[$j] . '5:' . $kol[$j] . ($n - 1))->getNumberFormat()->setFormatCode(uxl_tpl_format($j));
	}
	$s->getStyle('A5:' . $ujung . '5')->getFont()->setBold(true);
	$lebar = array('Tahun' => 11, 'Unit' => 8, 'No Urut' => 7, 'No Akun' => 30, 'Nama Akun' => 30, 'Jenis Aset' => 28, 'Kode Barang' => 30, 'Nama Item Capital' => 30, 'Spesifikasi' => 22, 'Sat Item' => 8, 'Qty Item' => 10, 'Harga Sat (Rp)' => 16, 'Total Biaya (Rp)' => 17, 'Keterangan Kegunaan' => 28);
	foreach ($kol as $j => $k) {
		$s->getColumnDimension($k)->setWidth(isset($lebar[$j]) ? $lebar[$j] : 14);
		$pilih = in_array($j, array('No Akun', 'Jenis Aset', 'Kode Barang')) || ($j == 'Unit' and count($milik) > 1);
		uxl_tpl_isi($s, $k . '7', $warna[$pilih ? 'pilih' : ((isset($rumus[$j]) or $j == 'No Urut') ? 'rumus' : 'isi')]);
	}
	if (!$kebun) {
		$s->getColumnDimension($kol['Rp/Ha'])->setVisible(false);
	}
	$s->freezePane($kol['Nama Akun'] . $awal);
}

/*
 * Sheet berbentuk tabel biasa: Areal dan Produksi (kebun, kolomnya mengikuti Ha Planted dan Produksi TBS di Excel RAT),
 * Biaya_Pabrik dan Produksi_Olah (mengikuti menu Budget PKS). $isiawal = baris dari database.
 */
function uxl_template_tabel($s, $namasheet, $milik, $thn, $isiawal, $warna)
{
	$kol = uxl_tpl_kolom(uxl_template_judul($namasheet, $thn));
	$ujung = end($kol);
	$awal = 6;
	$akhir = $awal - 1 + count($isiawal) + ($namasheet == 'Biaya_Pabrik' ? 500 : ($namasheet == 'Areal' ? 100 : ($namasheet == 'Produksi' ? 20 : 60)));
	$judul = array('Areal' => array('HA PLANTED Th ' . $thn, 'Terisi dari Setup Blok. Periksa Ha dan pokoknya, isi Ha Rencana TB di blok yang akan ditanam.'), 'Produksi' => array('PRODUKSI TBS Th ' . $thn, 'Isi ton per bulan. Luas, pokok, dan % terisi sendiri.'),
		'Biaya_Pabrik' => array('BUDGET BIAYA PABRIK Th ' . $thn, 'Isi biaya setahun dan Fisik per bulan, sebaran % dan Rp per bulan terisi sendiri. Fisik boleh kosong: isi % saja, atau biarkan kosong supaya dibagi rata 12 bulan.'), 'Produksi_Olah' => array('BUDGET PRODUKSI OLAH Th ' . $thn, 'Isi ton TBS per bulan, satu baris satu sumber TBS.'));
	$s->setCellValue('A1', 'PT Palma Prima Plantation');
	$s->setCellValue('A2', $judul[$namasheet][0]);
	$s->setCellValue('A3', $judul[$namasheet][1]);
	$s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(12);
	$s->getStyle('A3')->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
	$kelompok = array('Areal' => array('Ha TM' => array('Ha Planted', 'LUAS TANAMAN (Ha)'), 'Pkk TM' => array('Pkk Total', 'JUMLAH POKOK')), 'Produksi' => array('Ton Setahun' => array('Ton/Ha', 'RAT ' . $thn), 'Ton Jan' => array('Ton Des', 'SEBARAN TON'), '% Jan' => array('% Des', '%SEBARAN')),
		'Biaya_Pabrik' => array('TK (Rp)' => array('Total (Rp)', 'BIAYA'), '% Jan' => array('CEK 100% (%)', '%SEBARAN (dari fisik, boleh diganti)'), 'Fisik Jan' => array('CEK 100% (Fisik)', 'SEBARAN FISIK (diisi)'), 'Rp Jan' => array('CEK 100% (Rp)', 'SEBARAN BIAYA (Rp, terisi sendiri)')),
		'Produksi_Olah' => array('Ton Jan' => array('Ton Des', 'SEBARAN TBS (Ton)'), 'CPO Jan' => array('CPO Des', 'CPO (Ton)'), 'PK Jan' => array('PK Des', 'PK (Ton)')));
	uxl_tpl_kepala($s, $kol, 5, $kelompok[$namasheet]);

	# kode di depan " - ", berlaku juga bila yang diketik kodenya saja
	$kode = 'LEFT(%1$s&" - ",FIND(" - ",%1$s&" - ")-1)';
	$cari = '=IF(%1$s="","",IFERROR(INDEX(%2$s,MATCH(' . $kode . ',%3$s,0)),"%4$s"))';
	$salah = 'TIDAK ADA DI MASTER';
	$rumus = array('Tahun' => '=IF([Unit]="","",m_tahun)');
	$pilih = array('Unit' => array('=m_unit', false, 'Pilih unit.'));
	$isian = '';
	if ($namasheet == 'Biaya_Pabrik') {
		$x = '$' . $kol['Stasiun'] . $awal;
		$y = '$' . $kol['Kelompok Barang'] . $awal;
		$isian = '/^(Uraian|Satuan$|Fisik|Jumlah Barang|Jam|TK|Material|VRA|Kontrak|% )/';
		$rumus += uxl_tpl_sebaran('Total (Rp)', true) + array(
			'Nama Akun' => sprintf($cari, '[No Akun]', 'm_akunnama', 'm_akunkode', $salah),
			'Nama Barang' => sprintf($cari, '[Kode Barang]', 'm_barangnama', 'm_barangkode', 'TIDAK ADA DI DAFTAR'),
			'Satuan Barang' => sprintf($cari, '[Kode Barang]', 'm_barangsatuan', 'm_barangkode', ''),
			'Nama Kendaraan' => sprintf($cari, '[Kode Kendaraan]', 'm_kendaraannama', 'm_kendaraankode', $salah),
			'Fisik' => '=IF(SUM([Fisik Jan]:[Fisik Des])=0,"",SUM([Fisik Jan]:[Fisik Des]))',
			'Total (Rp)' => '=SUM([TK (Rp)]:[Kontrak (Rp)])',
			'CEK 100% (Fisik)' => '=IF(SUM([Fisik Jan]:[Fisik Des])=0,0,ROUND(N([Fisik])-SUM([Fisik Jan]:[Fisik Des]),2))'
		);
		$pilih['Stasiun'] = array('=m_stasiun', false, 'Pilih stasiun pabrik.');
		$pilih['Mesin'] = array('=OFFSET(m_mesin,IFERROR(INDEX(m_stasiunmulai,MATCH(' . $x . ',m_stasiun,0)),0),0,IFERROR(INDEX(m_stasiunjumlah,MATCH(' . $x . ',m_stasiun,0)),ROWS(m_mesin)),1)', false, 'Daftar mengikuti stasiun. Boleh kosong: biaya dibagi rata ke semua mesin di stasiun itu.');
		$pilih['No Akun'] = array('=m_akunpabrik', true, 'Pilih dari daftar atau ketik nomor akunnya saja.');
		$pilih['Kelompok Barang'] = array('=m_kelompok', false, 'Pilih kelompok supaya daftar Kode Barang lebih pendek.');
		$pilih['Kode Barang'] = array('=OFFSET(m_barang,IFERROR(INDEX(m_kelompokmulai,MATCH(' . $y . ',m_kelompok,0)),0),0,IFERROR(INDEX(m_kelompokjumlah,MATCH(' . $y . ',m_kelompok,0)),ROWS(m_barang)),1)', true, 'Wajib bila Material (Rp) terisi. Satu baris satu barang. Boleh ketik kodenya saja.');
		$pilih['Kode Kendaraan'] = array('=m_kendaraan', true, 'Isi bersama Jam bila VRA (Rp) terisi. Satu baris satu kendaraan.');
	} else if ($namasheet == 'Produksi_Olah') {
		$isian = '/^(OER|KER|Ton \w{3}$)/';
		$pilih['Sumber TBS'] = array('=m_sumbertbs', true, 'Pilih unit kebun atau supplier TBS luar. Boleh ketik kodenya saja.');
		$rumus['Ton Setahun'] = '=IF([Sumber TBS]="","",SUM([Ton Jan]:[Ton Des]))';
		foreach (array('CPO' => 'OER (%)', 'PK' => 'KER (%)') as $x => $y) {
			foreach (array_merge(array('setahun'), uxl_bulan()) as $b) {
				$rumus[$x . ' ' . ucfirst($b)] = '=IF([Sumber TBS]="","",N([Ton ' . ucfirst($b) . '])*[' . $y . ']/100)';
			}
		}
	} else if ($namasheet == 'Areal') {
		$isian = '/^(Ha|Pkk) |^Blok$|^Tahun Tanam$|^Inti/';
		$pilih['Divisi'] = array('=m_divisi', false, 'Pilih kode divisi.');
		$rumus['Ha Planted'] = '=IF([Blok]="","",SUM([Ha TM]:[Ha Rencana TB ' . $thn . ']))';
		$rumus['Pkk Total'] = '=IF([Blok]="","",SUM([Pkk TM]:[Pkk TB ' . $thn . ']))';
		$rumus['SPH'] = '=IFERROR([Pkk Total]/[Ha Planted],0)';
	} else {
		$isian = '/^Ton \w{3}$/';
		$pilih['Divisi'] = array('=m_divisi', false, 'Pilih kode divisi.');
		$areal = uxl_tpl_kolom(uxl_template_judul('Areal', $thn));
		foreach (array('Luas TM (Ha)' => 'Ha TM', 'Jml Pkk' => 'Pkk TM') as $x => $y) {
			$rumus[$x] = '=SUMIFS(Areal!$' . $areal[$y] . ':$' . $areal[$y] . ',Areal!$' . $areal['Divisi'] . ':$' . $areal['Divisi'] . ',[Divisi])';
		}
		$rumus['SPH'] = '=IFERROR([Jml Pkk]/[Luas TM (Ha)],0)';
		$rumus['Ton Setahun'] = '=IF([Divisi]="","",SUM([Ton Jan]:[Ton Des]))';
		$rumus['Ton/Ha'] = '=IFERROR(N([Ton Setahun])/[Luas TM (Ha)],0)';
		foreach (uxl_bulan() as $b) {
			$rumus['% ' . ucfirst($b)] = '=IFERROR(N([Ton ' . ucfirst($b) . '])/[Ton Setahun],0)';
		}
	}
	uxl_tpl_rumus($s, $kol, $rumus, $awal, $akhir);
	$lebar = array('Tahun' => 9, 'Unit' => 10, 'No Akun' => 34, 'Nama Akun' => 32, 'Kelompok Barang' => 28, 'Kode Barang' => 40, 'Nama Barang' => 34, 'Satuan Barang' => 9, 'Satuan' => 9, 'Divisi' => 9, 'Blok' => 9, 'Inti/Plasma' => 11, 'Tahun Tanam' => 24,
		'Stasiun' => 28, 'Mesin' => 34, 'Uraian Pekerjaan' => 34, 'Kode Kendaraan' => 34, 'Nama Kendaraan' => 34, 'Jam (HM/KM)' => 11, 'Sumber TBS' => 36, 'OER (%)' => 9, 'KER (%)' => 9, 'SPH' => 8);
	foreach ($kol as $j => $k) {
		$s->getColumnDimension($k)->setWidth(isset($lebar[$j]) ? $lebar[$j] : (preg_match('/^% /', $j) ? 7 : 13));
		$diisi = (!isset($rumus[$j]) or $namasheet == 'Biaya_Pabrik') && preg_match($isian, $j);
		$x = isset($pilih[$j]) ? 'pilih' : ($diisi ? 'isi' : 'rumus');
		if ($namasheet == 'Areal' and $diisi and count($isiawal) > 0) {
			$x = 'pilih'; # sudah terisi dari database, tinggal diperiksa
		}
		uxl_tpl_isi($s, $k . '5', $warna[$x]);
		if (isset($pilih[$j])) {
			uxl_template_pilihan($s, $k . $awal . ':' . $k . $akhir, $pilih[$j][0], $pilih[$j][1], $pilih[$j][2]);
		}
		if ($x == 'rumus') {
			$s->getStyle($k . $awal . ':' . $k . $akhir)->getFont()->getColor()->setRGB('595959');
		}
	}
	foreach ($isiawal as $i => $b) {
		$s->setCellValue($kol['Tahun'] . ($i + $awal), $thn);
		foreach ($b as $j => $nilai) {
			if (is_string($nilai)) {
				$s->setCellValueExplicit($kol[$j] . ($i + $awal), $nilai, PHPExcel_Cell_DataType::TYPE_STRING);
			} else {
				$s->setCellValue($kol[$j] . ($i + $awal), $nilai);
			}
		}
	}
	$s->freezePane($namasheet == 'Areal' || $namasheet == 'Produksi' ? 'D' . $awal : 'C' . $awal);
}

/*
 * Kebutuhan bibit per divisi, mengikuti tabel Kebutuhan Bibit di Excel RAT (Note Bibit).
 * Yang disimpan kebutuhan total dan pengadaannya, lihat uxl_olah_bibit(). Kolom Rangkuman dan kop Bibitan merujuk huruf kolom di sini.
 */
function uxl_template_bibit($s, $awal, $thn, $bibit, $tanam, $warna, $isi = array())
{
	$s->setTitle('Kebutuhan_Bibit');
	$s->setCellValue('A1', 'KEBUTUHAN BIBIT ' . $thn);
	$s->getStyle('A1')->getFont()->setBold(true)->setSize(13);
	$stok = array();
	$unit = array();
	foreach ($awal['divisi'] as $div) {
		$unit[substr($div, 0, 4)] = substr($div, 0, 4);
	}
	if (count($unit) > 0) {
		foreach (uxl_ambil("select left(kodeorg,4) as unit, sum(jumlah) as jumlah from bibitan_mutasi where post=1 and left(kodeorg,4) in (" . uxl_tanya(count($unit)) . ") group by left(kodeorg,4)", array_values($unit)) as $bar) {
			$stok[] = $bar['unit'] . ' ' . number_format($bar['jumlah'], 0, ',', '.');
		}
	}
	$s->setCellValue('A2', 'Stok bibit di HISYS per ' . date('d-m-Y') . ' (yang sudah diposting): ' . (count($stok) > 0 ? implode(', ', $stok) . ' pokok' : 'tidak ada') . '.');
	$s->setCellValue('A3', 'Isi Pokok Sisipan, Bibit Sendiri Tersedia, dan Harga per Pokok. Total Kebutuhan dan Pengadaan Bibit Luar disimpan ke HISYS sebagai budget bibit, jadi jangan diisi lagi di sheet LC-TB atau Bibitan.');
	$judul = array('Tahun', 'Unit', 'Divisi', 'Ha Rencana TB ' . $thn, 'Pokok Rencana TB ' . $thn, 'Pokok Sisipan', 'Total Kebutuhan', 'Bibit Sendiri Tersedia', 'Selisih', 'Pengadaan Bibit Luar', 'Kode Barang', 'Harga per Pokok (Rp)', 'Biaya Bibit (Rp)', 'Kegiatan Tanam');
	$kol = array();
	foreach (uxl_template_judul('Areal', $thn) as $i => $j) {
		$kol[$j] = PHPExcel_Cell::stringFromColumnIndex($i);
	}
	$areal = 'SUMIFS(Areal!$%1$s:$%1$s,Areal!$' . $kol['Unit'] . ':$' . $kol['Unit'] . ',$B%2$d,Areal!$' . $kol['Divisi'] . ':$' . $kol['Divisi'] . ',$C%2$d)';
	foreach ($judul as $i => $j) {
		$k = PHPExcel_Cell::stringFromColumnIndex($i);
		$s->setCellValue($k . '5', $j);
		$s->getColumnDimension($k)->setWidth($i < 3 ? 10 : ($k == 'K' ? 32 : ($k == 'N' ? 48 : 16)));
		$s->getStyle($k . '5')->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setRGB($warna[in_array($k, array('F', 'H', 'L')) ? 'isi' : (($k == 'K' or $k == 'N') ? 'pilih' : 'rumus')]);
	}
	# pilihan awal: bibit sawit, dan kegiatan ecer dan tanam bibit sesuai kebutuhannya (rencana tanam, sisip TM, atau sisip TBM)
	$utama = isset($bibit['90901001']) ? $bibit['90901001'] : (string)reset($bibit);
	$giat = array();
	foreach (array('126060405', '621050305', '126110205') as $i => $x) {
		$giat[$i] = isset($tanam[$x]) ? $tanam[$x] : '';
	}
	$awaltambah = 6 + count($awal['divisi']);
	$akhir = $awaltambah + 14 + count($isi);
	for ($no = 6; $no <= $akhir; $no++) {
		if ($no < $awaltambah) {
			$div = $awal['divisi'][$no - 6];
			$s->setCellValue('A' . $no, $thn);
			$s->setCellValueExplicit('B' . $no, substr($div, 0, 4), PHPExcel_Cell_DataType::TYPE_STRING);
			$s->setCellValueExplicit('C' . $no, $div, PHPExcel_Cell_DataType::TYPE_STRING);
			$s->setCellValue('D' . $no, '=' . sprintf($areal, $kol['Ha Rencana TB ' . $thn], $no));
			$s->setCellValue('E' . $no, '=' . sprintf($areal, $kol['Pkk TB ' . $thn], $no));
		} else {
			# baris tambahan untuk sisipan dengan kegiatan atau jenis bibit yang berbeda
			$s->setCellValue('A' . $no, '=IF(C' . $no . '="","",m_tahun)');
			$s->setCellValue('B' . $no, '=LEFT(C' . $no . ',4)');
		}
		$s->setCellValue('G' . $no, '=N(E' . $no . ')+F' . $no);
		$s->setCellValue('I' . $no, '=H' . $no . '-G' . $no);
		$s->setCellValue('J' . $no, '=MAX(0,-I' . $no . ')');
		$s->setCellValue('K' . $no, '=IF(G' . $no . '>0,"' . str_replace('"', '""', $utama) . '","")');
		$s->setCellValue('M' . $no, '=J' . $no . '*L' . $no);
		$s->setCellValue('N' . $no, '=IF(G' . $no . '=0,"",IF(N(E' . $no . ')>0,"' . str_replace('"', '""', $giat[0]) . '",IF(' . sprintf($areal, $kol['Ha TM'], $no) . '>0,"' . str_replace('"', '""', $giat[1]) . '","' . str_replace('"', '""', $giat[2]) . '")))');
	}
	# data tersimpan: satu di baris divisinya, sisanya di baris tambahan. Kebutuhan fase LC-TB adalah rencana tanam, selain itu sisipan.
	$letakdivisi = array_flip($awal['divisi']);
	$no = $awaltambah;
	foreach ($isi as $x) {
		if (isset($letakdivisi[$x['divisi']])) {
			$baris = 6 + $letakdivisi[$x['divisi']];
			unset($letakdivisi[$x['divisi']]);
		} else {
			$baris = $no++;
			$s->setCellValue('A' . $baris, $thn);
			$s->setCellValueExplicit('B' . $baris, $x['unit'], PHPExcel_Cell_DataType::TYPE_STRING);
			$s->setCellValueExplicit('C' . $baris, $x['divisi'], PHPExcel_Cell_DataType::TYPE_STRING);
		}
		$butuh = round($x['butuh'], 2);
		$luar = round($x['luar'], 2);
		$s->setCellValue('E' . $baris, $x['tanam'] ? $butuh : 0);
		if (!$x['tanam']) {
			$s->setCellValue('F' . $baris, $butuh);
		}
		if ($butuh > $luar) {
			$s->setCellValue('H' . $baris, round($butuh - $luar, 2));
		}
		if ($luar > 0) {
			$s->setCellValue('L' . $baris, uxl_harga_satuan(round($x['rp'], 2), $luar, 2));
		}
		$s->setCellValueExplicit('K' . $baris, isset($bibit[$x['barang']]) ? $bibit[$x['barang']] : $x['barang'], PHPExcel_Cell_DataType::TYPE_STRING);
		$s->setCellValueExplicit('N' . $baris, isset($tanam[$x['kegiatan']]) ? $tanam[$x['kegiatan']] : $x['kegiatan'], PHPExcel_Cell_DataType::TYPE_STRING);
	}
	uxl_template_pilihan($s, 'C' . $awaltambah . ':C' . $akhir, '=m_divisi', false, 'Baris tambahan: untuk bibit sisipan yang kegiatannya berbeda.');
	uxl_template_pilihan($s, 'K6:K' . $akhir, '=m_bibit', true, 'Pilih jenis bibit.');
	uxl_template_pilihan($s, 'N6:N' . $akhir, '=m_kegiatantanam', true, 'Kegiatan tanam yang menanggung biaya bibit.');
	$s->getStyle('C' . $awaltambah . ':C' . $akhir)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID)->getStartColor()->setRGB('FFF2CC');
	$total = $akhir + 1;
	$s->setCellValue('A' . $total, 'TOTAL');
	foreach (array('D', 'E', 'F', 'G', 'H', 'J', 'M') as $k) {
		$s->setCellValue($k . $total, '=SUM(' . $k . '6:' . $k . $akhir . ')');
	}
	$s->getStyle('A5:N5')->getFont()->setBold(true);
	$s->getStyle('A5:N5')->getAlignment()->setWrapText(true)->setVertical(PHPExcel_Style_Alignment::VERTICAL_CENTER);
	$s->getStyle('A' . $total . ':N' . $total)->getFont()->setBold(true);
	$s->getStyle('D6:D' . $total)->getNumberFormat()->setFormatCode('#,##0.00');
	$s->getStyle('E6:J' . $total)->getNumberFormat()->setFormatCode('#,##0');
	$s->getStyle('L6:M' . $total)->getNumberFormat()->setFormatCode('#,##0');
	$s->freezePane('D6');
}

/*
 * Rangkuman semua sheet: Inti, Plasma, Total, lalu tiap unit plasma. Semua rumus, tidak dibaca saat upload.
 * Baris contoh tidak ikut karena kolom Tahun-nya "CONTOH".
 */
function uxl_template_rangkuman($s, $jenis, $namajenis, $milik, $thn)
{
	$kebun = $jenis == 'KEBUN';
	$pabrik = $jenis == 'PABRIK';
	$s->setTitle('Rangkuman');
	$s->getTabColor()->setRGB('70AD47');
	# selain Kebun: kolom unit itu saja, atau TOTAL lalu tiap unit
	$plasma = $kebun ? array_values(array_diff($milik, array(UXL_INTI))) : (count($milik) > 1 ? $milik : array());
	$judul = array_merge(array('Uraian', 'Satuan'), $kebun ? array('INTI (' . UXL_INTI . ')', 'PLASMA', 'TOTAL') : array(count($milik) > 1 ? 'TOTAL' : $milik[0]), $plasma);
	$ujung = PHPExcel_Cell::stringFromColumnIndex(count($judul) - 1);
	$s->setCellValue('A1', 'RANGKUMAN BUDGET ' . strtoupper($namajenis) . ' ' . UXL_PT . ' ' . $thn);
	$s->getStyle('A1')->getFont()->setBold(true)->setSize(14);
	$s->setCellValue('A2', 'Terisi sendiri dari sheet lain, tidak perlu diketik.');
	foreach ($judul as $i => $j) {
		$s->setCellValue(PHPExcel_Cell::stringFromColumnIndex($i) . '4', $j);
	}

	# SUMIFS satu kolom sheet per unit; %s = kode unit
	$ambil = function ($sheet, $kolom) use ($thn) {
		if ($sheet == 'Kebutuhan_Bibit') {
			return "SUMIFS(Kebutuhan_Bibit!$" . $kolom . ":$" . $kolom . ",Kebutuhan_Bibit!\$B:\$B,\"%s\")";
		}
		$kol = array();
		foreach (uxl_template_judul($sheet, $thn) as $i => $j) {
			$kol[$j] = '$' . PHPExcel_Cell::stringFromColumnIndex($i) . ':$' . PHPExcel_Cell::stringFromColumnIndex($i);
		}
		$x = "'" . $sheet . "'!";
		return 'SUMIFS(' . $x . $kol[$kolom] . ',' . $x . $kol['Unit'] . ',"%s",' . $x . $kol['Tahun'] . ',"<>CONTOH")';
	};
	# biaya per fase: unit inti dari sheet Inti, unit plasma dari sheet Plasma. Sheet yang tidak dibuat bernilai 0.
	$sheet = uxl_sheet_excel('KEBUN', $milik);
	$fase = function ($t, $kolom) use ($ambil, $sheet) {
		$inti = $t . ' Inti';
		return array('inti' => in_array($inti, $sheet) ? $ambil($inti, $kolom) : '0', 'plasma' => in_array($t . ' Pls', $sheet) ? $ambil($t . ' Pls', $kolom) : '0');
	};
	$tab = $kebun ? array('PNN', 'TM', 'TBM', 'LC-TB', 'Bibitan') : ($pabrik ? array('Biaya_Pabrik') : array());
	$nama = $kebun ? array('PNN' => 'Panen (PNN)', 'TM' => 'Rawat TM', 'TBM' => 'TBM', 'LC-TB' => 'LC-TB', 'Bibitan' => 'Bibitan', 'Kebutuhan_Bibit' => 'Pengadaan Bibit')
		: ($pabrik ? array('Biaya_Pabrik' => 'Biaya Pabrik') : array());
	$nama += array('Biaya_Umum' => 'Biaya Umum', 'Capex' => 'Capex');
	$komponen = array('TK', 'Material', 'VRA', 'Kontrak');
	$kolomumum = array('TK' => 'Tenaga Kerja (Rp)', 'Material' => 'Material (Rp)', 'VRA' => 'VRA (Rp)', 'Kontrak' => 'Jasa Kontrak (Rp)');

	# [kunci, uraian, satuan, jenis baris, isi]; jenis: bagian | unit (rumus per unit) | hitung (rumus dari baris lain di kolom yang sama, {kunci} = selnya)
	$baris = !$kebun ? array() : array(
		array('', 'A. LUAS AREAL', '', 'bagian', ''),
		array('tm', 'TM', 'Ha', 'unit', $ambil('Areal', 'Ha TM')),
		array('tbm3', 'TBM3', 'Ha', 'unit', $ambil('Areal', 'Ha TBM3')),
		array('tbm2', 'TBM2', 'Ha', 'unit', $ambil('Areal', 'Ha TBM2')),
		array('tbm1', 'TBM1', 'Ha', 'unit', $ambil('Areal', 'Ha TBM1')),
		array('tbm', 'Total TBM', 'Ha', 'hitung', 'SUM({tbm3}:{tbm1})'),
		array('tanam', 'Total TM + TBM', 'Ha', 'hitung', '{tm}+{tbm}'),
		array('tb', 'Rencana TB ' . $thn, 'Ha', 'unit', $ambil('Areal', 'Ha Rencana TB ' . $thn)),
		array('', 'B. KEBUTUHAN BIBIT', '', 'bagian', ''),
		array('bibit', 'Kebutuhan bibit', 'Pokok', 'unit', $ambil('Kebutuhan_Bibit', 'G')),
		array('sedia', 'Bibit sendiri', 'Pokok', 'hitung', '{bibit}-{luar}'),
		array('luar', 'Pengadaan bibit luar', 'Pokok', 'unit', $ambil('Kebutuhan_Bibit', 'J')),
		array('', 'C. PRODUKSI TBS', '', 'bagian', ''),
		array('ton', 'Produksi TBS', 'Ton', 'unit', $ambil('Produksi', 'Ton Setahun')),
		array('yield', 'Hasil per Ha TM', 'Ton/Ha', 'hitung', 'IFERROR({ton}/{tm},0)'),
	);
	if ($pabrik) {
		$baris = array(
			array('', 'A. PRODUKSI OLAH', '', 'bagian', ''),
			array('tbs', 'TBS Olah', 'Ton', 'unit', $ambil('Produksi_Olah', 'Ton Setahun')),
			array('cpo', 'CPO', 'Ton', 'unit', $ambil('Produksi_Olah', 'CPO Setahun')),
			array('pk', 'PK (Kernel)', 'Ton', 'unit', $ambil('Produksi_Olah', 'PK Setahun')),
			array('oer', 'Rendemen CPO (OER)', '%', 'hitung', 'IFERROR({cpo}/{tbs}*100,0)'),
			array('ker', 'Rendemen PK (KER)', '%', 'hitung', 'IFERROR({pk}/{tbs}*100,0)')
		);
	}
	$baris[] = array('', ($kebun ? 'D' : ($pabrik ? 'B' : 'A')) . '. BIAYA', '', 'bagian', '');
	foreach ($nama as $t => $n) {
		$satu = ($t == 'Capex' or $t == 'Kebutuhan_Bibit');
		$baris[] = array($t, $n, 'Rp', $satu ? 'unit' : 'hitung', $satu ? $ambil($t, $t == 'Capex' ? 'Total Biaya (Rp)' : 'M') : 'SUM({' . $t . ' TK}:{' . $t . ' Kontrak})');
	}
	$baris[] = array('grand', 'GRAND TOTAL', 'Rp', 'hitung', 'SUM({' . key($nama) . '}:{Capex})');
	if ($kebun) {
		$baris[] = array('hpp', 'Biaya per kg TBS (Panen + TM + Umum)', 'Rp/Kg', 'hitung', 'IFERROR(({PNN}+{TM}+{Biaya_Umum})/({ton}*1000),0)');
		$baris[] = array('opex', 'Biaya per Ha TM (Panen + TM + Umum)', 'Rp/Ha', 'hitung', 'IFERROR(({PNN}+{TM}+{Biaya_Umum})/{tm},0)');
		$baris[] = array('hatbm', 'Biaya TBM per Ha (TBM + rencana TB)', 'Rp/Ha', 'hitung', 'IFERROR({TBM}/({tbm}+{tb}),0)');
		$baris[] = array('hatb', 'Biaya LC-TB per Ha (termasuk bibit)', 'Rp/Ha', 'hitung', 'IFERROR(({LC-TB}+{Kebutuhan_Bibit})/{tb},0)');
	}
	if ($pabrik) {
		$baris[] = array('hpp', 'Biaya per kg TBS olah (Pabrik + Umum)', 'Rp/Kg', 'hitung', 'IFERROR(({Biaya_Pabrik}+{Biaya_Umum})/({tbs}*1000),0)');
		$baris[] = array('hpk', 'Biaya per kg CPO + PK (Pabrik + Umum)', 'Rp/Kg', 'hitung', 'IFERROR(({Biaya_Pabrik}+{Biaya_Umum})/(({cpo}+{pk})*1000),0)');
	}
	$baris[] = array('', ($kebun ? 'E' : ($pabrik ? 'C' : 'B')) . '. RINCIAN BIAYA PER KOMPONEN', '', 'bagian', '');
	foreach (array_merge($tab, array('Biaya_Umum')) as $t) {
		foreach ($komponen as $k) {
			$baris[] = array($t . ' ' . $k, $nama[$t] . ' - ' . ($k == 'TK' ? 'Tenaga Kerja' : $k), 'Rp', 'unit', $t == 'Biaya_Pabrik' ? $ambil($t, $k . ' (Rp)') : ($t == 'Biaya_Umum' ? $ambil($t, $kolomumum[$k]) : $fase($t, ($k == 'TK' ? $k : strtoupper($k)) . ' (Rp)')));
		}
	}
	foreach ($komponen as $k) {
		$x = array();
		foreach (array_merge($tab, array('Biaya_Umum')) as $t) {
			$x[] = '{' . $t . ' ' . $k . '}';
		}
		if ($k == 'Material' and $kebun) {
			$x[] = '{Kebutuhan_Bibit}';
		}
		$baris[] = array('jumlah ' . $k, 'Jumlah ' . ($k == 'TK' ? 'Tenaga Kerja' : $k) . ' (tanpa Capex)', 'Rp', 'hitung', implode('+', $x));
	}

	$letak = array();
	foreach ($baris as $i => $b) {
		if ($b[0] !== '') {
			$letak['{' . $b[0] . '}'] = $i + 5;
		}
	}
	$akhir = count($baris) + 4;
	$s->getStyle('A4:' . $ujung . $akhir)->applyFromArray(array(
		'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'F2F2F2')),
		'borders' => array('allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN, 'color' => array('rgb' => 'D9D9D9')))
	));
	$tebal = array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'D9D9D9')));
	foreach ($baris as $i => $b) {
		$no = $i + 5;
		$s->setCellValue('A' . $no, $b[1]);
		$s->setCellValue('B' . $no, $b[2]);
		if ($b[3] == 'bagian' or $b[0] == 'grand') {
			$s->getStyle('A' . $no . ':' . $ujung . $no)->applyFromArray($tebal);
		}
		if ($b[3] == 'bagian') {
			continue;
		}
		for ($x = 2; $x < count($judul); $x++) {
			$k = PHPExcel_Cell::stringFromColumnIndex($x);
			if ($b[3] == 'hitung') {
				$sel = array();
				foreach ($letak as $kunci => $n) {
					$sel[$kunci] = $k . $n;
				}
				$isi = strtr($b[4], $sel);
			} else if (!$kebun) {
				$isi = ($x == 2 and count($plasma) > 0) ? 'SUM(D' . $no . ':' . $ujung . $no . ')' : sprintf($b[4], $judul[$x]);
			} else if ($x == 3) {
				$isi = count($plasma) > 0 ? 'SUM(F' . $no . ':' . $ujung . $no . ')' : '0';
			} else if ($x == 4) {
				$isi = 'C' . $no . '+D' . $no;
			} else {
				$isi = sprintf(is_array($b[4]) ? $b[4][$x == 2 ? 'inti' : 'plasma'] : $b[4], $x == 2 ? UXL_INTI : $judul[$x]);
			}
			$s->setCellValue($k . $no, '=' . $isi);
		}
		$s->getStyle('C' . $no . ':' . $ujung . $no)->getNumberFormat()->setFormatCode(in_array($b[2], array('Ha', 'Ton', 'Ton/Ha', '%', 'Rp/Kg')) ? '#,##0.00' : '#,##0');
	}
	$s->getStyle('A4:' . $ujung . '4')->applyFromArray($tebal);
	$s->getStyle('C4:' . $ujung . '4')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
	$s->getStyle($kebun ? 'E5:E' . $akhir : 'C5:C' . $akhir)->getFont()->setBold(true);
	$s->getColumnDimension('A')->setWidth(42);
	$s->getColumnDimension('B')->setWidth(9);
	for ($x = 2; $x < count($judul); $x++) {
		$s->getColumnDimension(PHPExcel_Cell::stringFromColumnIndex($x))->setWidth(19);
	}
	$s->freezePane('C5');
	$s->getProtection()->setSheet(true); # tanpa kata sandi, hanya mencegah rumus tertimpa
}

function uxl_template_petunjuk($s, $jenis, $nama, $thn, $milik, $warna, $awal, $dulu, $jmlmaterial, $jmlvhc, $simpan = null)
{
	$s->setCellValue('A1', ($simpan === null ? 'TEMPLATE UPLOAD' : 'DATA TERSIMPAN') . ' BUDGET ' . strtoupper($nama) . ' ' . UXL_PT);
	$s->getStyle('A1')->getFont()->setBold(true)->setSize(14);
	$s->setCellValue('A3', 'Tahun budget');
	$s->setCellValue('B3', $thn);
	$s->setCellValue('C3', 'Sesuai tahun yang dipilih di HISYS. Untuk tahun lain, unduh template baru.');
	$s->setCellValue('A4', 'Unit');
	$s->setCellValue('B4', implode(', ', $milik));
	$s->setCellValue('A6', 'Warna judul kolom');
	foreach (array(7 => array('pilih', 'Kuning', 'Pilih dari daftar (klik tanda panah).' . ($jenis == 'KEBUN' ? ' Di Areal: periksa angkanya.' : '')), 8 => array('rumus', 'Abu-abu', 'Terisi sendiri, tidak perlu diketik.'), 9 => array('isi', 'Biru', 'Diketik sendiri.')) as $no => $x) {
		$s->setCellValue('A' . $no, $x[1]);
		$s->setCellValue('B' . $no, $x[2]);
		uxl_tpl_isi($s, 'A' . $no, $warna[$x[0]]);
	}
	$s->setCellValue('A10', 'Tulisan hijau');
	$s->getStyle('A10')->getFont()->getColor()->setRGB('00803C');
	$s->setCellValue('B10', 'Kolom tambahan untuk HISYS, tidak ada di Excel RAT.');
	$baris = array(array('Sheet', 'Diisi dengan', 'Catatan'));
	$baris[] = array('Rangkuman', 'Tidak perlu diisi.', $jenis == 'KEBUN' ? 'Terisi sendiri: luas, kebutuhan bibit, produksi, dan biaya, dipisah Inti, Plasma, dan tiap unit plasma.'
		: 'Terisi sendiri dari sheet lain. Tampilan yang sama muncul di HISYS saat Preview dan lewat tombol Lihat di daftar.');
	if ($jenis == 'PABRIK') {
		$baris[] = array('Biaya_Pabrik', 'Biaya olah dan pemeliharaan per stasiun.', 'Pilih Stasiun dan No Akun, lalu isi Uraian Pekerjaan. Mesin boleh kosong: biayanya dibagi rata ke semua mesin di stasiun itu, sama seperti menu Budget PKS.');
		$baris[] = array('', 'Sebaran per bulan otomatis.', 'Isi Fisik per bulan. % dan Rp per bulan terisi sendiri. Bila tidak ada fisik, isi % sendiri (jumlahnya 100%), atau kosongkan supaya dibagi rata 12 bulan.');
		$baris[] = array('', 'Material: satu baris satu barang.', 'Pilih Kelompok Barang, lalu Kode Barang, isi Jumlah Barang dan Material (Rp). Barang kedua dan seterusnya ditulis di baris baru dengan stasiun dan akun yang sama.');
		$baris[] = array('', 'VRA: satu baris satu kendaraan atau alat.', 'Pilih Kode Kendaraan, isi Jam (HM/KM) dan VRA (Rp). Bila kendaraannya belum diketahui, VRA (Rp) boleh diisi tanpa kode, nanti muncul catatan kuning.');
		$baris[] = array('Produksi_Olah', 'Ton TBS olah per bulan, satu baris satu sumber.', 'Sumber TBS: unit kebun atau supplier luar. OER dan KER ditulis dalam persen, contoh 22.5. CPO dan PK terhitung sendiri.');
	}
	if ($jenis == 'KEBUN') {
		$baris[] = array('PNN, TM, TBM, LC-TB, Bibitan', 'Fisik per bulan, TK, dan KONTRAK per kegiatan.', 'Susunannya sama dengan Excel RAT. Semua kegiatan fase itu sudah tertulis, yang tidak dipakai dibiarkan kosong.' . ($dulu > 0 ? ' Kegiatan yang dipakai di budget ' . $dulu . ' ditaruh di urutan atas.' : ''));
		$baris[] = array('', 'Sebaran per bulan otomatis.', '% = Fisik bulan itu dibagi Fisik setahun. Rp per bulan = Biaya x %. Bila tidak ada fisik, isi % sendiri (jumlahnya 100%), atau kosongkan supaya dibagi rata 12 bulan.');
		$baris[] = array('', 'MATERIAL dan VRA tidak diketik di sini.', 'Kolom abu-abu itu terisi dari sheet Material dan Alokasi_VRA. Baris tambahan (sel kuning muda) ada di bawah kegiatan tiap unit.');
		$baris[] = array('', 'Inti dan Pls.', 'Sheet Inti untuk unit ' . UXL_INTI . ', sheet Pls untuk plasma: kegiatannya diulang per unit dan ada subtotal per unit. Di PNN dan TM, unit plasma yang tidak punya blok TM tidak ditulis.');
		$baris[] = array('', 'Kegiatan konservasi.', 'Bukan fase sendiri. Setelah kode kegiatannya didaftarkan di HISYS, kegiatannya muncul di sheet fase sesuai kelompoknya.');
		$baris[] = array('Kebutuhan_Bibit', 'Kebutuhan dan pengadaan bibit per divisi.', 'Rencana tanam diambil dari sheet Areal. Isi Pokok Sisipan, Bibit Sendiri Tersedia, dan Harga per Pokok, lalu periksa jenis bibit dan Kegiatan Tanam. Biaya bibit disimpan dari sheet ini (' . UXL_KODE_BIBIT . '), jangan diisi lagi di sheet Material.');
		$baris[] = array('Material', 'Kebutuhan barang per kegiatan.', 'Sudah terisi ' . $jmlmaterial . ' baris barang yang dipakai 12 bulan terakhir. Fase dan No Activity diisi dengan pemakaian terbesarnya, silakan diganti. Satu barang untuk beberapa kegiatan ditulis beberapa baris.');
		$baris[] = array('', 'Harga.', 'Harga Sat diambil dari master harga budget ' . $thn . ' atau ' . ($thn - 1) . ', kalau belum ada dari harga rata-rata gudang 12 bulan. Merah berarti lebih dari 3 kali atau kurang dari sepertiga harga rata-rata, periksa lagi.');
		$baris[] = array('', 'Jadwal.', 'Isi Kebutuhan per bulan bila jadwalnya tertentu (misalnya pupuk). Bila hanya Kebutuhan 1 Th yang diisi, sebarannya mengikuti kegiatannya.');
		$baris[] = array('VRA', 'Budget per kendaraan.', 'Sama dengan REKAP RAT VRA PER UNIT di Excel RAT. Sudah terisi ' . $jmlvhc . ' kendaraan aktif. Isi TOTAL HM, KM dan biayanya, Rp/HM terhitung sendiri.');
		$baris[] = array('Alokasi_VRA', 'Pemakaian HM/KM per kegiatan dan divisi atau unit.', 'Pilih Fase, No Activity, dan Kode Input RAT, lalu isi HM/KM. Biayanya masuk sendiri ke kolom VRA di sheet fase atau Biaya_Umum. Merah berarti kegiatannya belum ada di sheet fase unit itu.');
		$baris[] = array('Cek Alokasi VRA', 'Tidak perlu diisi.', 'Budget kendaraan dibanding yang sudah dialokasikan. Kolom VAR harus nol.');
	}
	$umum = array('KEBUN' => 'Biaya umum kebun per akun.', 'HOLDING' => 'Biaya kantor HO per akun.', 'KANWIL' => 'Biaya kantor RO per akun.', 'PABRIK' => 'Biaya umum pabrik per akun, di luar sheet Biaya_Pabrik.');
	$baris[] = array('Biaya_Umum', $umum[$jenis], 'Akunnya sudah tertulis per kelompok. Isi biaya setahun dan % per bulan. % kosong berarti dibagi rata 12 bulan.');
	$baris[] = array('Capex', 'Rencana beli aset, satu baris satu barang.', 'Pilih No Akun dulu, daftar Jenis Aset mengikuti akun. Rp per bulan diisi di bulan rencana belinya. Kode Barang diisi supaya capex terbaca saat pengecekan budget di PP.');
	if ($jenis == 'KEBUN') {
		$sumber = array();
		foreach ($awal['sumber'] as $x => $u) {
			$sumber[] = $x . ' (' . implode(', ', $u) . ')';
		}
		$baris[] = array('Areal', 'Luas (Ha) dan jumlah pokok per blok.', 'Sudah terisi ' . count($awal['areal']) . ' blok dari HISYS, fasenya dihitung dari tahun tanam. Periksa angkanya dan koreksi bila perlu, tidak perlu mengetik blok.');
		$baris[] = array('', 'Sumber luas dan pokok.', implode('; ', $sumber) . '.');
		if ($awal['kosong'] > 0) {
			$baris[] = array('', 'Blok tanaman muda tanpa luas.', $awal['kosong'] . ' blok belum punya luas di Setup Blok. Isi Ha sesuai tahun tanamnya, atau biarkan kosong bila tidak jadi ditanam.');
		}
		$baris[] = array('', 'Rencana tanam ' . $thn . '.', 'Isi kolom Ha Rencana TB ' . $thn . ' di baris blok yang akan ditanam. Bila bloknya belum ada, tambah baris baru di bawah.');
		$baris[] = array('Produksi', 'Ton TBS per divisi per bulan.', 'Divisi yang punya blok TM sudah terisi, tinggal isi ton per bulan. Sistem membagi ke blok TM menurut luas. Baris tanpa ton dilewati.');
	}
	$baris[] = array('', '', '');
	$baris[] = array('Yang perlu diingat', '', '');
	$ingat = array(
		'Semua kolom CEK 100% harus bertanda "-". Merah berarti sebaran bulannya belum sama dengan jumlah setahun.',
		'Jangan mengubah nama sheet dan judul kolom.',
		'Baris yang tidak dipakai biarkan kosong, tidak perlu dihapus.',
		'Bila kegiatan, akun, atau barang tidak ada di daftar, minta didaftarkan dulu di HISYS lalu unduh template baru.',
		'Simpan file, lalu di HISYS isi Tahun Budget ' . $thn . ', pilih Jenis ' . $nama . ', pilih file, klik Preview, kemudian Simpan.'
	);
	foreach ($ingat as $i => $x) {
		$baris[] = array(($i + 1) . '. ' . $x, '', '');
	}
	if ($simpan !== null) {
		# tarikan data: keterangannya ditaruh paling atas
		$oleh = isset($_SESSION['empl']['name']) ? $_SESSION['empl']['name'] : $_SESSION['standard']['username'];
		$atas = array(array('Data tersimpan', '', ''), array('Ditarik dari HISYS ' . date('d-m-Y H:i') . ' oleh ' . uxl_utf($oleh) . '. Bisa direvisi lalu di-upload ulang; upload ulang mengganti data unit yang ada di file ini.', '', ''));
		foreach ($simpan['total'] as $u => $x) {
			$atas[] = array('Total ' . $u . ' (Rp)', uxl_n($x), 'Harus sama dengan GRAND TOTAL di sheet Rangkuman.');
		}
		foreach ($simpan['catatan'] as $x) {
			$atas[] = array('Catatan', $x, '');
		}
		$baris = array_merge($atas, array(array('', '', '')), $baris);
	}
	$no = 12;
	foreach ($baris as $b) {
		foreach (array('A', 'B', 'C') as $i => $k) {
			$s->setCellValue($k . $no, $b[$i]);
		}
		if ($b[0] == 'Sheet' or $b[0] == 'Yang perlu diingat' or $b[0] == 'Data tersimpan') {
			$s->getStyle('A' . $no . ':C' . $no)->getFont()->setBold(true);
		}
		$no++;
	}
	$s->getStyle('A3:A6')->getFont()->setBold(true);
	$s->getStyle('B3')->applyFromArray(array('font' => array('bold' => true), 'alignment' => array('horizontal' => 'left'), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'FFF2CC'))));
	$s->getColumnDimension('A')->setWidth(28);
	$s->getColumnDimension('B')->setWidth(52);
	$s->getColumnDimension('C')->setWidth(110);
}

/* =====================================================================================
 * TARIK DATA TERSIMPAN
 * Excel: data di database disusun lagi menjadi isi template (uxl_tersimpan()), lalu ditulis oleh uxl_template() yang sama, supaya bisa
 * direvisi dan di-upload ulang. PDF: isi dashboard yang sama dengan tombol Lihat.
 * ===================================================================================== */
# unit yang boleh diakses user dan punya data upload. Unit kosong = semua unit jenis itu.
function uxl_param_tarik()
{
	$tahun = uxl_param_tahun();
	$jenis = uxl_param_jenis();
	$ada = uxl_unit_berisi($tahun, uxl_param_unit_jenis($jenis));
	if (count($ada) == 0) {
		exit('Warning : Data upload tahun ' . $tahun . ' tidak ditemukan.');
	}
	return array((int)$tahun, $jenis, uxl_inti_dulu($ada), checkPostGet('unit', ''));
}

# unit yang dipilih, atau semua unit jenis itu yang boleh diakses user bila pilihannya kosong
function uxl_param_unit_jenis($jenis)
{
	$unit = checkPostGet('unit', '');
	$milik = uxl_unit_user();
	if (!is_string($unit) or ($unit != '' and (!isset($milik[$unit]) or $milik[$unit] != $jenis))) {
		exit('Warning : Unit tidak sesuai dengan jenis budget atau akses anda.');
	}
	return $unit == '' ? array_map('strval', array_keys($milik, $jenis)) : array($unit);
}

# dari $cari, unit yang sudah punya data di tahun itu (upload maupun input di sistem)
function uxl_unit_berisi($tahun, $cari)
{
	$in = uxl_tanya(count($cari));
	$ada = array();
	foreach (uxl_ambil("select distinct left(kodeorg,4) as unit from bgt_budget where tahunbudget=? and left(kodeorg,4) in (" . $in . ") and keterangan2=?
		union select distinct kodeunit from bgt_kapital where tahunbudget=? and kodeunit in (" . $in . ") and keterangan2=?", array_merge(array($tahun), $cari, array(UXL_TANDA, $tahun), $cari, array(UXL_TANDA))) as $bar) {
		$ada[] = $bar['unit'];
	}
	return $ada;
}

# data tersimpan dalam format template, bisa direvisi lalu di-upload ulang
function uxl_tarik_excel($awalan, $akhiran)
{
	list($tahun, $jenis, $unit, $pilih) = uxl_param_tarik();
	if ($jenis == 'PABRIK') {
		exit('Warning : Excel data tersimpan belum tersedia untuk jenis Pabrik. Silakan pakai PDF, atau Excel di laporan Ringkasan RAT.');
	}
	try {
		uxl_template($jenis, count($unit) == 1 ? $unit[0] : $pilih, $tahun, uxl_tersimpan($jenis, $unit, $tahun), $awalan, $akhiran);
	} catch (Exception $e) {
		exit('Error : ' . uxl_pesan($e));
	}
}

function uxl_inti_dulu($unit)
{
	sort($unit);
	return array_merge(array_values(array_intersect(array(UXL_INTI), $unit)), array_values(array_diff($unit, array(UXL_INTI))));
}

# harga satuan paling sederhana yang hasil kalinya tetap sama dengan rupiah yang tersimpan
function uxl_harga_satuan($rp, $jumlah, $bulat = 0)
{
	$harga = $rp / $jumlah;
	foreach (array(0, 2, 4, 6) as $n) {
		if (abs(round($jumlah * round($harga, $n), $bulat) - $rp) < 0.005) {
			return round($harga, $n);
		}
	}
	return $harga;
}

# sebaran 12 bulan dalam pecahan (jumlahnya tepat 1), null bila rata atau kosong
function uxl_persen_bulan($rp)
{
	$total = array_sum($rp);
	if ($total <= 0 or uxl_sebaran_sama($rp, array_fill(0, 12, 1))) {
		return null;
	}
	return uxl_bagi(1, $rp, 8);
}

# rupiah per bulan mengikuti bobot ini? Selisih kecil berasal dari pembulatan saat disimpan.
function uxl_sebaran_sama($rp, $bobot)
{
	$total = array_sum($rp);
	$jumlah = array_sum($bobot);
	if ($jumlah <= 0) {
		return false;
	}
	foreach ($rp as $i => $x) {
		if (abs($x - $total * $bobot[$i] / $jumlah) > 12 + $total * 0.000001) {
			return false;
		}
	}
	return true;
}

/*
 * Kebalikan dari uxl_olah() dan uxl_tulis(): baris per blok dijumlahkan lagi menjadi isi sheet template.
 * $hanya: kode kegiatan yang dibaca saja ('-' = tanpa biaya kegiatan), dipakai form ubah satu baris.
 * Hasil: unit, biaya[sheet][unit][kegiatan], material, vra, alokasi, umum[unit][akun], capex, produksi[divisi], bibit, rencana (TB), total, catatan.
 */
function uxl_tersimpan($jenis, $unit, $thn, $hanya = null)
{
	$h = array('unit' => $unit, 'biaya' => array(), 'material' => array(), 'vra' => array(), 'alokasi' => array(), 'umum' => array(), 'akunbaru' => array(), 'capex' => array(), 'produksi' => array(), 'bibit' => array(), 'rencana' => array(),
		'total' => array_fill_keys($unit, 0), 'catatan' => array());
	$in = uxl_tanya(count($unit));
	$isi = array_merge(array($thn), $unit, array(UXL_TANDA));
	$bulan = '';
	for ($i = 1; $i <= 12; $i++) {
		$bulan .= sprintf(', sum(s.rp%1$02d) as rp%1$02d, sum(s.fis%1$02d) as fis%1$02d', $i);
	}
	$ambilbulan = function ($bar, $awalan) {
		$x = array();
		for ($i = 1; $i <= 12; $i++) {
			$x[] = (float)$bar[sprintf($awalan . '%02d', $i)];
		}
		return $x;
	};

	# --- Biaya_Umum ---
	$vraumum = array();
	foreach (uxl_ambil("select left(b.kodeorg,4) as unit, " . rrt_akun_sql('b') . " as noakun, b.keterangan, b.kunci, sum(b.rupiah) as rupiah" . $bulan . " from bgt_budget b inner join bgt_distribusi s on s.kunci=b.kunci
		where b.tahunbudget=? and left(b.kodeorg,4) in (" . $in . ") and b.keterangan2=? and b.kodebudget='UMUM' group by b.kunci order by b.kunci", $isi) as $bar) {
		$u = $bar['unit'];
		$a = (string)$bar['noakun'];
		$h['total'][$u] += $bar['rupiah'];
		if (rrt_req_kode($a)) {
			$h['akunbaru'][$a] = rrt_umum_nama(uxl_utf($bar['keterangan']));
		}
		if (!isset($h['umum'][$u][$a])) {
			$h['umum'][$u][$a] = array('TK' => 0, 'MAT' => 0, 'VRA' => 0, 'KONTRAK' => 0, 'rp' => array_fill(0, 12, 0));
		}
		foreach (rrt_pecah_komponen('UMUM', $bar['keterangan'], (float)$bar['rupiah']) as $k => $x) {
			if ($k == 'LAIN') {
				$h['catatan'][] = 'Biaya_Umum ' . $u . ' akun ' . $a . ': rincian komponennya tidak terbaca, seluruhnya ditulis di Jasa Kontrak.';
				$k = 'KONTRAK';
			}
			$h['umum'][$u][$a][$k] += $x;
			if ($k == 'VRA' and $jenis == 'KEBUN') {
				$vraumum[] = array('unit' => $u, 'akun' => $a, 'rp' => $x, 'hm' => preg_match('/ \[HM ([^\[\]]+)\] \(/', $bar['keterangan'], $m) ? $m[1] : '');
			}
		}
		foreach ($ambilbulan($bar, 'rp') as $i => $x) {
			$h['umum'][$u][$a]['rp'][$i] += $x;
		}
	}
	foreach ($h['umum'] as $u => $x) {
		foreach ($x as $a => $b) {
			$h['umum'][$u][$a]['persen'] = uxl_persen_bulan($b['rp']);
		}
	}

	# --- Capex ---
	$kapital = '';
	for ($i = 1; $i <= 12; $i++) {
		$kapital .= sprintf(', b.k%1$02d as rp%1$02d', $i);
	}
	foreach (uxl_ambil("select b.kodeunit as unit, b.jeniskapital, t.namatipe, ifnull(t.akunaset,'') as noakun, b.kodebarang, m.namabarang, b.keterangan, b.jumlah, b.hargasatuan, b.hargatotal, b.kunci" . $kapital . "
		from bgt_kapital b left join (select kodetipe, max(namatipe) as namatipe, max(akunaset) as akunaset from sdm_5tipeasset group by kodetipe) t on t.kodetipe=b.jeniskapital
		left join log_5masterbarang m on m.kodebarang=b.kodebarang and b.kodebarang<>''
		where b.tahunbudget=? and b.kodeunit in (" . $in . ") and b.keterangan2=? order by b.kodeunit=? desc, b.kodeunit, noakun, b.kunci", array_merge($isi, array(UXL_INTI))) as $bar) {
		$h['total'][$bar['unit']] += $bar['hargatotal'];
		# keterangan disimpan "nama item - spesifikasi - kegunaan"
		$ket = explode(' - ', trim(uxl_utf($bar['keterangan'])), 3);
		$qty = (float)$bar['jumlah'] > 0 ? (float)$bar['jumlah'] : 1;
		$harga = (float)$bar['hargasatuan'];
		$h['capex'][] = array('kunci' => $bar['kunci'], 'Unit' => $bar['unit'], 'No Akun' => (string)$bar['noakun'], 'Jenis Aset' => $bar['jeniskapital'] . ($bar['namatipe'] === null ? '' : ' - ' . trim(uxl_utf($bar['namatipe']))),
			'Kode Barang' => $bar['kodebarang'] == '' ? '' : $bar['kodebarang'] . ($bar['namabarang'] === null ? '' : ' - ' . trim(uxl_utf($bar['namabarang']))), 'Nama Item Capital' => $ket[0], 'Spesifikasi' => isset($ket[1]) ? $ket[1] : '',
			'Qty Item' => $qty, 'Harga Sat (Rp)' => abs($qty * $harga - $bar['hargatotal']) <= 0.01 ? $harga : $bar['hargatotal'] / $qty, 'Keterangan Kegunaan' => isset($ket[2]) ? $ket[2] : '', 'bulan' => $ambilbulan($bar, 'rp'));
	}
	if (count($h['capex']) > 0) {
		$h['catatan'][] = 'Capex: satuan barang (Sat Item) tidak tersimpan di HISYS, jadi kolomnya kosong.';
	}
	if ($jenis != 'KEBUN') {
		return $h;
	}

	# --- biaya per kegiatan ---
	$biaya = $hm = $rpvhc = $barang = $belumha = array();
	$tanpavhc = 0;
	foreach (uxl_ambil("select left(b.kodeorg,4) as unit, left(b.kodeorg,6) as lokasi, min(length(b.kodeorg)) as panjang, b.kodebudget, ifnull(b.kegiatan," . rrt_req_sql('b') . ") as kegiatan, ifnull(b.kodebarang,'') as kodebarang, ifnull(b.kodevhc,'') as kodevhc, b.keterangan, max(b.noakun) as noakun,
			max(b.rotasi) as rotasi, max(b.satuanv) as satuan, max(b.satuanj) as satuanj, sum(b.volume) as volume, sum(b.jumlah) as jumlah, sum(b.rupiah) as rupiah" . $bulan . "
		from bgt_budget b inner join bgt_distribusi s on s.kunci=b.kunci where b.tahunbudget=? and left(b.kodeorg,4) in (" . $in . ") and b.keterangan2=? and b.kodebudget<>'UMUM' and b.tipebudget<>'TRK'" . ($hanya === null ? '' : ' and ifnull(b.kegiatan,' . rrt_req_sql('b') . ')=?') . "
		group by left(b.kodeorg,4), left(b.kodeorg,6), b.kodebudget, b.kegiatan, b.kodebarang, b.kodevhc, b.keterangan order by min(b.kunci)", $hanya === null ? $isi : array_merge($isi, array($hanya))) as $bar) {
		$u = $bar['unit'];
		$rp = (float)$bar['rupiah'];
		$h['total'][$u] += $rp;
		list($ket, $req, $namareq) = rrt_req_pisah($bar['keterangan']);
		if ($req != '' and !isset($h['req'][$req])) {
			$h['req'][$req] = array($req, trim(uxl_utf($namareq)), (string)$bar['noakun'], trim(uxl_utf($bar['satuan'])));
		}
		$ket = explode('|', substr($ket, strlen('Upload Excel ')), 2);
		$fase = explode(', ', $ket[0]);
		if (in_array('Kebutuhan Bibit', $fase)) {
			$k = $bar['lokasi'] . '|' . $bar['kegiatan'] . '|' . $bar['kodebarang'];
			if (!isset($h['bibit'][$k])) {
				$h['bibit'][$k] = array('unit' => $u, 'divisi' => strlen($bar['lokasi']) == 6 ? $bar['lokasi'] : '', 'kegiatan' => $bar['kegiatan'], 'barang' => $bar['kodebarang'], 'tanam' => in_array('LC-TB', $fase), 'butuh' => 0, 'luar' => 0, 'rp' => 0);
			}
			$h['bibit'][$k]['butuh'] += $bar['volume'];
			$h['bibit'][$k]['luar'] += $bar['jumlah'];
			$h['bibit'][$k]['rp'] += $rp;
			continue;
		}
		# satu kegiatan yang ditulis di dua fase tergabung saat disimpan, ditulis di fase pertamanya
		$f = $fase[0];
		$sheet = array_search($f, uxl_tab_fase());
		if ($u != UXL_INTI) {
			$sheet = $f == 'BBT' ? 'LC-TB Pls' : substr($sheet, 0, -5) . ' Pls';
		}
		if ($sheet == 'LC-TB Pls') {
			$f = 'LC-TB';
		}
		if ($f == 'LC-TB' and $bar['panjang'] < 10 and $bar['kodebudget'] != 'VHC') {
			if (isset($ket[1])) {
				foreach (explode(';', $ket[1]) as $x) {
					$x = explode('=', $x);
					if (count($x) == 4) {
						$h['rencana'][$u . '|' . $x[0] . '|' . $x[1]] = array('unit' => $u, 'divisi' => $x[0], 'blok' => $x[1], 'ha' => (float)$x[2], 'pokok' => (float)$x[3]);
					}
				}
			} else {
				$belumha[$bar['lokasi']] = $bar['lokasi'];
			}
		}
		$k = $u . '|' . $f . '|' . $bar['kegiatan'];
		if (!isset($biaya[$k])) {
			$biaya[$k] = array('sheet' => $sheet, 'TK' => 0, 'KONTRAK' => 0, 'rotasi' => $bar['rotasi'], 'satuan' => trim(uxl_utf($bar['satuan'])), 'volume' => array(), 'fisik' => array(), 'rp' => array_fill(0, 12, 0));
		}
		$b = &$biaya[$k];
		$jb = substr($bar['kodebudget'], 0, 2) == 'M-' ? 'MAT' : $bar['kodebudget'];
		$asal = $jb . '|' . $bar['kodebarang'] . '|' . $bar['kodevhc'];
		uxl_tambah($b['volume'], $asal, (float)$bar['volume']);
		$rpbulan = $ambilbulan($bar, 'rp');
		$fisbulan = $ambilbulan($bar, 'fis');
		if (!isset($b['fisik'][$asal])) {
			$b['fisik'][$asal] = array_fill(0, 12, 0);
		}
		foreach ($jb == 'VHC' ? $rpbulan : $fisbulan as $i => $x) {
			$b['fisik'][$asal][$i] += $x;
		}
		if ($jb != 'MAT') {
			foreach ($rpbulan as $i => $x) {
				$b['rp'][$i] += $x;
			}
		}
		unset($b);
		if ($jb == 'MAT') {
			$x = $k . '|' . $bar['kodebarang'];
			if (!isset($barang[$x])) {
				$barang[$x] = array('unit' => $u, 'fase' => $f, 'kegiatan' => $bar['kegiatan'], 'barang' => $bar['kodebarang'], 'butuh' => 0, 'rp' => 0, 'bulan' => array_fill(0, 12, 0), 'rpbulan' => array_fill(0, 12, 0));
				if (rrt_brg_kode($bar['kodebarang'])) {
					list(, $nb) = rrt_brg_pisah($bar['keterangan']);
					$barang[$x]['namabaru'] = trim(uxl_utf($nb));
					$barang[$x]['satbaru'] = trim(uxl_utf($bar['satuanj']));
				}
			}
			$barang[$x]['butuh'] += $bar['jumlah'];
			$barang[$x]['rp'] += $rp;
			for ($i = 0; $i < 12; $i++) {
				$barang[$x]['bulan'][$i] += $fisbulan[$i];
				$barang[$x]['rpbulan'][$i] += $rpbulan[$i];
			}
		} else if ($jb == 'VHC' and $bar['kodevhc'] == '') {
			$tanpavhc += $rp;
			$biaya[$k]['KONTRAK'] += $rp;
		} else if ($jb == 'VHC') {
			$kolom = ($u == UXL_INTI and $f != 'BBT' and $bar['panjang'] > 4) ? $bar['lokasi'] : $u;
			$x = $f . '|' . $bar['kegiatan'];
			$v = (string)$bar['kodevhc'];
			$hm[$x][$v][$kolom] = (isset($hm[$x][$v][$kolom]) ? $hm[$x][$v][$kolom] : 0) + $bar['jumlah'];
			$rpvhc[$x][$v][$kolom] = (isset($rpvhc[$x][$v][$kolom]) ? $rpvhc[$x][$v][$kolom] : 0) + $rp;
		} else {
			$biaya[$k][$jb == 'KONTRAK' ? 'KONTRAK' : 'TK'] += $rp;
		}
	}
	if ($tanpavhc > 0) {
		$h['catatan'][] = 'VRA Rp ' . uxl_n($tanpavhc) . ' dari upload bentuk lama tidak punya kode kendaraan, ditulis di kolom KONTRAK kegiatannya.';
	}
	foreach ($biaya as $k => $b) {
		list($u, $f, $kg) = explode('|', $k);
		# Fisik semua komponen sama; diambil dari TK, lalu Kontrak, VRA, dan Material
		$asal = '';
		foreach (array(UXL_KODE_TK, 'KONTRAK', 'VHC', 'MAT') as $jb) {
			foreach ($b['volume'] as $x => $n) {
				if ($asal == '' and $n > 0 and strtok($x, '|') == $jb) {
					$asal = $x;
				}
			}
		}
		$volume = $asal == '' ? 0 : $b['volume'][$asal];
		if ($asal != '' and strtok($asal, '|') == 'VHC') {
			$volume = 0;
			foreach ($b['volume'] as $x => $n) {
				# volume dibagi ke kolom lokasi yang sama untuk tiap kendaraan, jadi cukup satu kendaraan
				$volume = max($volume, strtok($x, '|') == 'VHC' ? $n : 0);
			}
		}
		$fisik = ($volume > 0 and array_sum($b['fisik'][$asal]) > 0) ? uxl_bagi($volume, $b['fisik'][$asal], 5) : ($volume > 0 ? uxl_bagi($volume, array_fill(0, 12, 1), 5) : array());
		$persen = null;
		if (array_sum($b['rp']) > 0 and (count($fisik) == 0 ? !uxl_sebaran_sama($b['rp'], array_fill(0, 12, 1)) : !uxl_sebaran_sama($b['rp'], $fisik))) {
			$persen = uxl_bagi(1, $b['rp'], 8);
		}
		$h['biaya'][$b['sheet']][$u][$kg] = array('tk' => round($b['TK'], 2), 'kontrak' => round($b['KONTRAK'], 2), 'rotasi' => (float)$b['rotasi'], 'satuan' => $b['satuan'], 'fisik' => $fisik, 'persen' => $persen);
	}

	# --- Material --- kebutuhan per bulan hanya ditulis bila jadwalnya berbeda dengan kegiatannya
	foreach ($barang as $k => $x) {
		$b = $biaya[$x['unit'] . '|' . $x['fase'] . '|' . $x['kegiatan']];
		if ($x['butuh'] <= 0) {
			$x['butuh'] = 1;
			$x['bulan'] = $x['rpbulan'];
		}
		$x['butuh'] = round($x['butuh'], 5);
		$x['harga'] = uxl_harga_satuan(round($x['rp'], 0), $x['butuh']);
		$ikut = (array_sum($b['rp']) > 0 and uxl_sebaran_sama($x['rpbulan'], $b['rp']));
		$x['bulan'] = $ikut ? null : uxl_bagi($x['butuh'], array_sum($x['bulan']) > 0 ? $x['bulan'] : $x['rpbulan'], 5);
		$h['material'][] = $x;
	}
	$urut = array_flip(array_values(array_unique(array_values(uxl_tab_fase()))));
	usort($h['material'], function ($a, $b) use ($urut) {
		$kunci = array();
		foreach (array($a, $b) as $x) {
			$kunci[] = ($x['unit'] == UXL_INTI ? '0' : '1') . $x['unit'] . $urut[$x['fase']] . substr($x['barang'], 0, 3) . $x['kegiatan'] . $x['barang'];
		}
		return strcmp($kunci[0], $kunci[1]);
	});

	# --- VRA --- budget kendaraan dibaca penuh hanya bila unit inti ikut ditarik, sama dengan templatenya
	$h['vra'] = rrt_vra(array('tahun' => $thn, 'unit' => array(UXL_INTI), 'syarat' => array('budget' => in_array(UXL_INTI, $unit) ? " and b.keterangan2='" . UXL_TANDA . "'" : '')));
	$jamunit = array();
	if (count($h['vra']) > 0) {
		$kol = array();
		for ($i = 1; $i <= 12; $i++) {
			$kol[] = sprintf('sum(jam%1$02d) as rp%1$02d', $i);
		}
		$kode = array();
		foreach ($h['vra'] as $i => $x) {
			$kode[$x['kodevhc']] = $i;
		}
		$cari = array_map('strval', array_keys($kode));
		foreach (uxl_ambil("select kodevhc, " . implode(', ', $kol) . " from bgt_vhc_jam where tahunbudget=? and kodevhc in (" . uxl_tanya(count($cari)) . ") group by kodevhc", array_merge(array($thn), $cari)) as $bar) {
			$x = $ambilbulan($bar, 'rp');
			# sebaran HM rata dibiarkan kosong
			if (max($x) - min($x) > 0.001) {
				$h['vra'][$kode[$bar['kodevhc']]]['bulan'] = uxl_bagi($h['vra'][$kode[$bar['kodevhc']]]['hm'], $x, 5);
			}
		}
		foreach (uxl_ambil("select kodevhc, unitalokasi, sum(jumlahjam) as jam from bgt_vhc_jam where tahunbudget=? and kodevhc in (" . uxl_tanya(count($cari)) . ") group by kodevhc, unitalokasi", array_merge(array($thn), $cari)) as $bar) {
			$jamunit[$bar['unitalokasi']][$bar['kodevhc']] = (float)$bar['jam'];
		}
	}
	uxl_tersimpan_vra($h, $hm, $rpvhc, $vraumum, $jamunit, $biaya, $thn);

	# --- Produksi ---
	$kol = array();
	for ($i = 1; $i <= 12; $i++) {
		$kol[] = sprintf('sum(b.kg%1$02d)/1000 as rp%1$02d', $i);
	}
	foreach (uxl_ambil("select left(b.kodeblok,6) as divisi, " . implode(', ', $kol) . " from bgt_produksi_kebun b where b.tahunbudget=? and b.kodeunit in (" . $in . ") and b.jenisbudget=? group by left(b.kodeblok,6) order by 1", $isi) as $bar) {
		$x = array();
		foreach ($ambilbulan($bar, 'rp') as $n) {
			$x[] = round($n, 5);
		}
		$h['produksi'][$bar['divisi']] = $x;
	}
	# rencana TB di level divisi yang belum punya biaya LC-TB, namanya dari riwayat Areal
	foreach ($jenis == 'KEBUN' ? $unit : array() as $u) {
		foreach (uxl_areal_rencana($thn, $u) as $x) {
			$h['rencana'][$u . '|' . $x['divisi'] . '|' . $x['blok']] = array('unit' => $u, 'divisi' => $x['divisi'], 'blok' => $x['blok'], 'ha' => $x['ha'], 'pokok' => $x['pokok']);
			unset($belumha[$x['divisi']]);
		}
	}
	if (count($belumha) > 0) {
		foreach ($belumha as $x) {
			if (strlen($x) == 6) {
				$h['rencana'][$x] = array('unit' => substr($x, 0, 4), 'divisi' => $x, 'blok' => 'ISI BLOK', 'ha' => 0, 'pokok' => 0);
			}
		}
		$h['catatan'][] = 'Areal: Ha Rencana TB ' . implode(', ', $belumha) . ' tidak tersimpan karena bloknya belum punya kode. Isi lagi Blok, Ha, dan pokoknya di sheet Areal sebelum upload ulang, supaya biaya LC-TB tetap di divisi itu.';
	}
	return $h;
}

/*
 * HM/KM per kendaraan => baris Alokasi_VRA. Kegiatan yang dulu diisi per jenis VRA (dibagi ke semua kendaraan jenis itu menurut TOTAL HM)
 * ditulis lagi per jenis, yang lain per Kode Alat.
 */
function uxl_tersimpan_vra(&$h, $hm, $rpvhc, $vraumum, $jamunit, $biaya, $thn)
{
	$vra = array();
	foreach ($h['vra'] as $i => $x) {
		$vra[$x['kodevhc']] = $i;
	}
	# upload bentuk lama tidak punya budget per kendaraan: HM dan biayanya dijumlahkan dari kegiatan
	$lama = array();
	foreach ($hm as $k => $x) {
		foreach ($x as $v => $y) {
			if (!isset($vra[$v])) {
				$lama[$v] = array((isset($lama[$v]) ? $lama[$v][0] : 0) + array_sum($y), (isset($lama[$v]) ? $lama[$v][1] : 0) + array_sum($rpvhc[$k][$v]));
			}
		}
	}
	if (count($lama) > 0) {
		$kode = array_map('strval', array_keys($lama));
		$info = array();
		foreach (uxl_ambil("select kodevhc, jenisvhc, detailvhc from vhc_5master where kodevhc in (" . uxl_tanya(count($kode)) . ")", $kode) as $bar) {
			$info[$bar['kodevhc']] = $bar;
		}
		foreach ($lama as $v => $x) {
			$v = (string)$v;
			$vra[$v] = count($h['vra']);
			$h['vra'][] = array('kodevhc' => $v, 'nama' => isset($info[$v]) ? trim(uxl_utf($info[$v]['detailvhc'])) : $v, 'jenis' => isset($info[$v]) ? rrt_jenis_alat($info[$v]['jenisvhc'], (string)$info[$v]['detailvhc']) : 'VRA Mesin Lainnya',
				'hm' => $x[0] > 0 ? round($x[0], 5) : 1, 'komponen' => array_merge(array_fill_keys(array_keys(rrt_komponen_vra()), 0), array('lain' => round($x[1], 2))), 'total' => round($x[1], 2));
		}
		$h['catatan'][] = 'VRA: kendaraan ' . implode(', ', $kode) . ' belum punya budget per kendaraan. HM dan biayanya dijumlahkan dari kegiatan dan ditulis di LAIN - LAIN.';
	}
	$tarif = array();
	foreach ($vra as $v => $i) {
		$tarif[$v] = $h['vra'][$i]['hm'] > 0 ? $h['vra'][$i]['total'] / $h['vra'][$i]['hm'] : 0;
	}
	# yang menentukan rupiahnya, jadi HM disesuaikan bila tarifnya sudah berubah sejak disimpan
	$ubah = false;
	$pakai = array();
	foreach ($hm as $k => $x) {
		foreach ($x as $v => $y) {
			foreach ($y as $kolom => $n) {
				$rp = $rpvhc[$k][$v][$kolom];
				if ($tarif[$v] > 0 and abs($n * $tarif[$v] - $rp) > 2 + $rp * 0.0001) {
					$n = $rp / $tarif[$v];
					$ubah = true;
				}
				$hm[$k][$v][$kolom] = $n;
				$u = substr($kolom, 0, 4);
				$pakai[$u][$v] = (isset($pakai[$u][$v]) ? $pakai[$u][$v] : 0) + $n;
			}
		}
	}
	if ($ubah) {
		$h['catatan'][] = 'Alokasi_VRA: sebagian HM/KM disesuaikan supaya rupiahnya tetap sama dengan yang tersimpan, karena tarif kendaraannya berbeda.';
	}

	# biaya umum: HM per kendaraan ada di keterangan. Data lama belum menyimpannya, dibagi dari HM unit itu yang belum teralokasi ke kegiatan.
	$kira = $sisarp = array();
	foreach ($vraumum as $b) {
		$k = 'UMUM|' . $b['akun'];
		if ($b['hm'] == '') {
			$kira[] = $b;
			continue;
		}
		foreach (explode(';', $b['hm']) as $x) {
			$x = explode('=', $x);
			if (count($x) == 2 and isset($vra[$x[0]])) {
				$hm[$k][$x[0]][$b['unit']] = (isset($hm[$k][$x[0]][$b['unit']]) ? $hm[$k][$x[0]][$b['unit']] : 0) + (float)$x[1];
				$pakai[$b['unit']][$x[0]] = (isset($pakai[$b['unit']][$x[0]]) ? $pakai[$b['unit']][$x[0]] : 0) + (float)$x[1];
			}
		}
	}
	foreach ($kira as $b) {
		$u = $b['unit'];
		$sisa = array();
		foreach ($tarif as $v => $t) {
			$x = (isset($jamunit[$u][$v]) ? $jamunit[$u][$v] : 0) - (isset($pakai[$u][$v]) ? $pakai[$u][$v] : 0);
			if ($x > 0.01 and $t > 0) {
				$sisa[$v] = $x;
			}
		}
		if (count($sisa) == 0) {
			foreach ($tarif as $v => $t) {
				if ($t > 0) {
					$sisa[$v] = $h['vra'][$vra[$v]]['hm'];
				}
			}
		}
		$nilai = 0;
		foreach ($sisa as $v => $x) {
			$nilai += $x * $tarif[$v];
		}
		if ($nilai <= 0) {
			$h['umum'][$u][$b['akun']]['KONTRAK'] += $b['rp'];
			$h['catatan'][] = 'Biaya_Umum ' . $u . ' akun ' . $b['akun'] . ': VRA Rp ' . uxl_n($b['rp']) . ' ditulis di Jasa Kontrak karena budget kendaraannya tidak ada.';
			continue;
		}
		foreach ($sisa as $v => $x) {
			$hm['UMUM|' . $b['akun']][$v][$u] = $x * $b['rp'] / $nilai;
		}
		$sisarp[$b['akun']] = $b['akun'];
	}
	if (count($sisarp) > 0) {
		$h['catatan'][] = 'Alokasi_VRA Fase UMUM (akun ' . implode(', ', $sisarp) . '): rupiahnya sama dengan yang tersimpan, tetapi jenis kendaraan dan HM-nya perkiraan karena belum disimpan waktu upload. Periksa dan ganti bila perlu. Upload berikutnya sudah menyimpannya.';
	}

	# luas per divisi unit inti, untuk mengenali HM yang dulu diisi di kolom unit lalu dibagi menurut luas blok
	$luas = array();
	if (in_array(UXL_INTI, $h['unit'])) {
		foreach (uxl_ambil("select left(kodeblok,6) as divisi, statusblok, sum(if(statusblok='TB',lcthnini,hathnini)) as ha from bgt_blok where tahunbudget=? and left(kodeblok,4)=? group by left(kodeblok,6), statusblok", array($thn, UXL_INTI)) as $bar) {
			foreach (array('TM' => array('PNN', 'TM'), 'TBM' => array('TBM'), 'TB' => array('LC-TB')) as $s => $x) {
				foreach ($bar['statusblok'] == $s ? $x : array() as $f) {
					$luas[$f][$bar['divisi']] = (float)$bar['ha'];
				}
			}
		}
	}
	$anggota = array();
	foreach ($vra as $v => $i) {
		if ($h['vra'][$i]['hm'] > 0) {
			$anggota[$h['vra'][$i]['jenis']][$v] = $h['vra'][$i]['hm'];
		}
	}
	$urutfase = array_flip(array('PNN', 'TM', 'TBM', 'LC-TB', 'BBT', 'UMUM'));
	uksort($hm, function ($a, $b) use ($urutfase) {
		$x = explode('|', $a);
		$y = explode('|', $b);
		return $x[0] != $y[0] ? $urutfase[$x[0]] - $urutfase[$y[0]] : strcmp($x[1], $y[1]);
	});
	foreach ($hm as $k => $x) {
		list($f, $kode) = explode('|', $k);
		foreach ($anggota as $jenis => $daftar) {
			$isi = array_intersect_key($x, $daftar);
			if (count($isi) == 0) {
				continue;
			}
			$total = array_sum($daftar);
			$kolom = array();
			foreach ($isi as $y) {
				foreach ($y as $l => $n) {
					uxl_tambah($kolom, $l, $n);
				}
			}
			$perjenis = true;
			foreach ($kolom as $l => $n) {
				foreach ($daftar as $v => $y) {
					$m = isset($isi[$v][$l]) ? $isi[$v][$l] : 0;
					$perjenis = ($perjenis and abs($m - $n * $y / $total) <= max(0.01, $m * 0.0002));
				}
			}
			$baris = array();
			if ($perjenis) {
				$baris[''] = $kolom;
			} else {
				$baris = $isi;
			}
			foreach ($baris as $v => $y) {
				# semua divisi sebanding dengan luasnya = diisi di kolom unit
				$divisi = $lain = array();
				foreach ($y as $l => $n) {
					if (strlen($l) == 6) {
						$divisi[$l] = $n;
					} else {
						$lain[$l] = $n;
					}
				}
				if (isset($luas[$f]) and count($divisi) > 1 and array_sum($luas[$f]) > 0) {
					$jumlah = array_sum($divisi);
					$sama = true;
					foreach ($luas[$f] + $divisi as $l => $n) {
						$sama = ($sama and abs((isset($divisi[$l]) ? $divisi[$l] : 0) - $jumlah * (isset($luas[$f][$l]) ? $luas[$f][$l] : 0) / array_sum($luas[$f])) <= max(0.01, $jumlah * 0.00005));
					}
					if ($sama) {
						uxl_tambah($lain, UXL_INTI, $jumlah);
						$y = $lain;
					}
				}
				$h['alokasi'][] = array($f, $kode, $jenis, 0, (string)$v, $y);
			}
		}
	}
}

# isi satu baris sheet fase dari data tersimpan. Biaya, MATERIAL, dan VRA tetap rumus.
function uxl_isi_biaya($s, $kol, $n, $x)
{
	foreach (array('TK (Rp)' => $x['tk'], 'KONTRAK (Rp)' => $x['kontrak'], 'Rot' => $x['rotasi']) as $j => $y) {
		if ($y > 0) {
			$s->setCellValue($kol[$j] . $n, $y);
		}
	}
	if ($x['satuan'] != '') {
		$s->setCellValueExplicit($kol['Sat'] . $n, $x['satuan'], PHPExcel_Cell_DataType::TYPE_STRING);
	}
	foreach (uxl_bulan() as $i => $b) {
		if (isset($x['fisik'][$i]) and $x['fisik'][$i] > 0) {
			$s->setCellValue($kol['Fisik ' . ucfirst($b)] . $n, $x['fisik'][$i]);
		}
		if ($x['persen'] !== null) {
			$s->setCellValue($kol['% ' . ucfirst($b)] . $n, $x['persen'][$i]);
		}
	}
}

# isi satu akun Biaya_Umum dari data tersimpan. VRA kebun tetap rumus dari Alokasi_VRA.
function uxl_isi_umum($s, $kol, $n, $x, $kebun)
{
	$nilai = array('Tenaga Kerja (Rp)' => $x['TK'], 'Material (Rp)' => $x['MAT'], 'Jasa Kontrak (Rp)' => $x['KONTRAK']);
	if (!$kebun) {
		$nilai['VRA (Rp)'] = $x['VRA'];
	}
	foreach ($nilai as $j => $y) {
		if ($y > 0) {
			$s->setCellValue($kol[$j] . $n, round($y, 2));
		}
	}
	foreach ($x['persen'] === null ? array() : uxl_bulan() as $i => $b) {
		if ($x['persen'][$i] > 0) {
			$s->setCellValue($kol['% ' . ucfirst($b)] . $n, $x['persen'][$i]);
		}
	}
}

# ton per divisi dan rencana TB yang belum punya kode blok ditambahkan ke isi awal sheet Areal dan Produksi
function uxl_areal_tersimpan(&$awal, $simpan, $thn)
{
	$bulan = uxl_bulan();
	$letak = array();
	foreach ($awal['produksi'] as $i => $b) {
		$letak[$b['Divisi']] = $i;
	}
	foreach ($simpan['produksi'] as $div => $ton) {
		if (!isset($letak[$div])) {
			$letak[$div] = count($awal['produksi']);
			$awal['produksi'][] = array('Unit' => substr($div, 0, 4), 'Divisi' => (string)$div);
		}
		foreach ($ton as $i => $x) {
			if ($x > 0) {
				$awal['produksi'][$letak[$div]]['Ton ' . ucfirst($bulan[$i])] = $x;
			}
		}
	}
	$letak = array();
	foreach ($awal['areal'] as $i => $b) {
		$letak[$b['Divisi'] . '|' . strtoupper($b['Blok'])] = $i;
	}
	foreach ($simpan['rencana'] as $x) {
		$k = $x['divisi'] . '|' . strtoupper($x['blok']);
		if (!isset($letak[$k])) {
			$letak[$k] = count($awal['areal']);
			$awal['areal'][] = array('Unit' => $x['unit'], 'Divisi' => $x['divisi'], 'Blok' => $x['blok'], 'Inti/Plasma' => $x['unit'] == UXL_INTI ? 'Inti' : 'Plasma', 'Tahun Tanam' => (string)$thn);
		}
		if ($x['ha'] > 0) {
			$awal['areal'][$letak[$k]]['Ha Rencana TB ' . $thn] = $x['ha'];
			$awal['areal'][$letak[$k]]['Pkk TB ' . $thn] = $x['pokok'];
		}
	}
}

# baris Material dari data tersimpan, kolom pemakaian 12 bulannya diambil dari $awal (uxl_material_awal())
function uxl_material_tersimpan($simpan, $awal)
{
	$hasil = $pakai = array();
	foreach ($awal as $x) {
		$pakai[$x['unit'] . '|' . $x['barang']] = $x;
	}
	foreach ($simpan as $x) {
		$k = $x['unit'] . '|' . $x['barang'];
		$ada = isset($pakai[$k]) ? $pakai[$k] : array('jumlah' => 0, 'rp' => 0);
		$hasil[] = array('jumlah' => $ada['jumlah'], 'rp' => $ada['rp'], 'kegiatan' => (string)$x['kegiatan'], 'barang' => (string)$x['barang']) + $x;
	}
	return $hasil;
}

/*
 * Excel Ringkasan dari Lihat: sheet Ringkasan (kartu, kelompok, per bulan, semua kegiatan per kelompok) dan sheet Rincian per kelompok, akun, kegiatan.
 * Angkanya dari fungsi yang sama dengan Lihat dan PDF. Bukan template upload: Excel untuk upload ulang tetap lewat method=tarik.
 */
function uxl_excel_ringkas($tahun, $jenis, $unit)
{
	require_once('dompdf/PHPExcel.php');
	$syarat = uxl_syarat_dasbor();
	$d = rrt_data($tahun, $jenis, $unit, false, '', array('tanpaaktual' => true, 'lengkap' => true, 'syarat' => $syarat));
	$baris = rrt_ringkasan($d);
	$semua = rrt_rincian_lengkap($d);
	$a = uxl_angka_utama($baris, $d['tahun']);
	$total = $a['total'];
	list($bagian, $kecil, $intiplasma) = uxl_kartu_utama($d, $baris);
	$persen = function ($x) use ($total) {
		return $total != 0 ? $x / $total : 0;
	};
	$xls = new PHPExcel();
	$xls->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
	$rp = '#,##0;-#,##0;"-"';
	$pc = '0.0%;-0.0%;"-"';
	$garis = array('borders' => array('allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN, 'color' => array('rgb' => 'C9D6E3'))));
	$kepala = array('font' => array('bold' => true, 'color' => array('rgb' => 'FFFFFF')), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => '275370')),
		'alignment' => array('horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER, 'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER, 'wrap' => true));
	$judulbagian = function ($s, $sel, $teks) {
		$s->setCellValue($sel, $teks);
		$s->getStyle($sel)->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('275370');
	};
	# tulis satu tabel mulai baris $r: judul kolom lalu isi; $format per kolom (null = teks). Hasil: baris berikutnya
	$tabel = function ($s, $r, $kolom, $isi, $format, $tebal = array()) use ($garis, $kepala) {
		$akhir = PHPExcel_Cell::stringFromColumnIndex(count($kolom) - 1);
		foreach ($kolom as $i => $k) {
			$s->setCellValueByColumnAndRow($i, $r, $k);
		}
		$s->getStyle('A' . $r . ':' . $akhir . $r)->applyFromArray($kepala);
		$awal = $r;
		foreach ($isi as $n => $b) {
			$r++;
			foreach ($b as $i => $x) {
				if ($x === null or $x === '') {
					continue;
				}
				if ($format[$i] === null) {
					$s->getCellByColumnAndRow($i, $r)->setValueExplicit((string)$x, PHPExcel_Cell_DataType::TYPE_STRING);
				} else {
					$s->setCellValueByColumnAndRow($i, $r, (float)$x);
				}
			}
			if (in_array($n, $tebal, true)) {
				$s->getStyle('A' . $r . ':' . $akhir . $r)->applyFromArray(array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => 'EEF3F8'))));
			}
		}
		if ($r > $awal) {
			foreach ($format as $i => $f) {
				if ($f !== null) {
					$k = PHPExcel_Cell::stringFromColumnIndex($i);
					$s->getStyle($k . ($awal + 1) . ':' . $k . $r)->getNumberFormat()->setFormatCode($f);
				}
			}
		}
		$s->getStyle('A' . $awal . ':' . $akhir . $r)->applyFromArray($garis);
		return $r + 2;
	};

	# --- sheet Ringkasan ---
	$s = $xls->getActiveSheet();
	$s->setTitle('Ringkasan');
	$s->setCellValue('A1', str_replace(' | ', ' - ', uxl_judul_lihat($d)));
	$s->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('275370');
	$s->setCellValue('A2', str_replace(' | ', ' - ', uxl_info_status($tahun, $unit, $syarat)) . ' - dicetak ' . date('d-m-Y H:i'));
	$s->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('6B7F8F');
	$r = 3;
	foreach (uxl_catatan_dasbor($tahun, $jenis, $unit, $syarat) as $x) {
		$s->setCellValue('A' . $r, $x);
		$s->getStyle('A' . $r)->getFont()->setItalic(true)->getColor()->setRGB('7D6608');
		$r++;
	}
	$r++;
	$judulbagian($s, 'A' . $r, 'Angka utama');
	$isi = array(array('Total Budget ' . $d['tahun'], $total, 1, ''));
	foreach ($bagian as $j => $x) {
		$isi[] = array('   ' . $j, $x, $persen($x), '');
	}
	if ($intiplasma != '') {
		foreach ($kartuisi = uxl_isi_dasbor($d, $baris)['kartu'] as $x) {
			if ($x[0] == 'Inti' or $x[0] == 'Plasma') {
				$isi[] = array('   ' . $x[0], (float)$x[1], $persen((float)$x[1]), '');
			}
		}
	}
	$angkakecil = array('Biaya per Ha TM' => array($a['perha'], 'Rp/Ha'), 'Biaya per kg TBS' => array($a['perkg'], 'Rp/kg'), 'Biaya per kg TBS olah' => array($a['perkg'], 'Rp/kg'));
	foreach ($kecil as $k) {
		if (isset($angkakecil[$k[0]])) {
			$isi[] = array($k[0] . ' (' . $angkakecil[$k[0]][1] . ')', $angkakecil[$k[0]][0], null, str_replace(' | ', ', ', $k[2]));
		}
	}
	if ($jenis == 'KEBUN') {
		foreach (array('Luas TM (Ha)' => $a['tm'], 'Luas TBM (Ha)' => $a['tbm'], 'Rencana TB (Ha)' => $a['tb'], 'Produksi TBS (ton)' => $a['ton']) as $j => $x) {
			$isi[] = array($j, $x, null, '');
		}
	} else if ($jenis == 'PABRIK') {
		$kartuisi = array();
		foreach (uxl_isi_dasbor($d, $baris)['kartu'] as $x) {
			$kartuisi[$x[0]] = (float)$x[1];
		}
		foreach (array('TBS olah (ton)' => $a['ton'], 'CPO (ton)' => isset($kartuisi['CPO']) ? $kartuisi['CPO'] : 0, 'PK (Kernel) (ton)' => isset($kartuisi['PK (Kernel)']) ? $kartuisi['PK (Kernel)'] : 0) as $j => $x) {
			$isi[] = array($j, $x, null, '');
		}
	}
	$r0 = $r + 1;
	$r = $tabel($s, $r + 1, array('Uraian', 'Nilai', '% dari total', 'Keterangan'), $isi, array(null, $rp, $pc, null), array(0));
	# luas, produksi, dan Rp/kg pakai desimal
	for ($i = $r0 + 1; $i < $r - 1; $i++) {
		$u = (string)$s->getCell('A' . $i)->getValue();
		if (preg_match('/\((Ha|ton|Rp\/kg)\)$/', $u)) {
			$s->getStyle('B' . $i)->getNumberFormat()->setFormatCode('#,##0.00;-#,##0.00;"-"');
		}
	}

	$judulbagian($s, 'A' . $r, 'Budget per kelompok');
	$isi = array();
	foreach ($semua as $f => $x) {
		$v = rrt_total_baris(end($x['baris']));
		if (abs($v) >= 0.5) {
			$isi[] = array($x['nama'], $v, $persen($v));
		}
	}
	$isi[] = array('Total', $total, 1);
	$r = $tabel($s, $r + 1, array('Kelompok', 'Total (Rp)', '% dari total'), $isi, array(null, $rp, $pc), array(count($isi) - 1));

	$judulbagian($s, 'A' . $r, 'Budget per bulan (Rp)');
	$bulan = rrt_bulanan($d);
	$nama = array_map('ucfirst', uxl_bulan());
	$isi = array();
	foreach (array('Biaya (tanpa Capex)' => 'Biaya', 'Capex' => 'Capex', 'Total' => 'Total') as $k => $j) {
		$isi[] = array_merge(array($j), array_values($bulan[$k]), array(array_sum($bulan[$k])));
	}
	$r = $tabel($s, $r + 1, array_merge(array('Uraian'), $nama, array('Setahun')), $isi, array_merge(array(null), array_fill(0, 13, $rp)), array(2));

	list($jml, $rpbaru, $perjenis) = uxl_baru_ringkas(uxl_usulan_data($d));
	if ($jml > 0) {
		$rinci = array();
		foreach ($perjenis as $j => $x) {
			$rinci[] = $j . ' ' . uxl_n($x[0]) . ' (Rp ' . uxl_n($x[1]) . ')';
		}
		$s->setCellValue('A' . $r, 'BARU: ' . uxl_n($jml) . ' kode belum ada di sistem (Rp ' . uxl_n($rpbaru) . '): ' . implode(', ', $rinci));
		$s->getStyle('A' . $r)->getFont()->setItalic(true)->getColor()->setRGB('7A5D00');
		$r += 2;
	}
	# semua kegiatan per kelompok (Biaya Umum per akun, Capex per barang), sama dengan PDF Ringkas
	$judulbagian($s, 'A' . $r, 'Semua kegiatan per kelompok (Biaya Umum per akun, Capex per barang)');
	$isi = $tebal = array();
	$jumlah = 0;
	foreach ($semua as $f => $x) {
		$sub = rrt_total_baris(end($x['baris']));
		if (abs($sub) < 0.5) {
			continue;
		}
		$daftar = array_filter($x['baris'], function ($b) {
			return $b[0] == 'biasa';
		});
		if (count($daftar) == 0) {
			$daftar = array_filter($x['baris'], function ($b) {
				return $b[0] == 'jumlah';
			});
		}
		$tebal[] = count($isi);
		$isi[] = array($x['nama'], '', null, null);
		foreach ($daftar as $b) {
			$v = rrt_total_baris($b);
			if (abs($v) < 0.5) {
				continue;
			}
			$baru = rrt_baru($b[2]);
			$isi[] = array($b[1], $baru ? substr($b[2], 7) . ' [BARU]' : $b[2], $v, $persen($v));
		}
		$tebal[] = count($isi);
		$isi[] = array('', 'Subtotal ' . $x['nama'], $sub, $persen($sub));
		$jumlah += $sub;
	}
	$tebal[] = count($isi);
	$isi[] = array('', 'TOTAL BUDGET', $jumlah, $persen($jumlah));
	$r = $tabel($s, $r + 1, array('Kode', 'Nama Kegiatan / Akun / Barang', 'Total (Rp)', '% dari total'), $isi, array(null, null, $rp, $pc), $tebal);
	$s->setCellValue('A' . ($r - 1), uxl_pembagi());
	$s->getStyle('A' . ($r - 1))->getFont()->setItalic(true)->getColor()->setRGB('6B7F8F');
	$s->getColumnDimension('A')->setWidth(34);
	$s->getColumnDimension('B')->setWidth(42);
	foreach (range('C', 'N') as $k) {
		$s->getColumnDimension($k)->setWidth(17);
	}
	$s->getColumnDimension('D')->setWidth(22);
	$s->freezePane('A4');
	$s->getPageSetup()->setOrientation(PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PHPExcel_Worksheet_PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);

	# --- sheet Rincian ---
	$s = $xls->createSheet();
	$s->setTitle('Rincian');
	$s->setCellValue('A1', str_replace(' | ', ' - ', uxl_judul_lihat($d)) . ' - rincian per kelompok, akun, kegiatan');
	$s->getStyle('A1')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('275370');
	$s->setCellValue('A2', uxl_pembagi() . ' % = terhadap total kelompoknya.');
	$s->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('6B7F8F');
	$komponen = rrt_komponen();
	$adalain = false;
	foreach ($semua as $x) {
		$adalain = ($adalain or !empty(end($x['baris'])[6]['LAIN']));
	}
	if (!$adalain) {
		unset($komponen['LAIN']);
	}
	$kolom = array_merge(array('Kelompok', 'No. Akun', 'Kode', 'Nama', 'Total (Rp)', '%', 'Rp/Ha'), array_values($komponen), array('Fisik', 'Satuan', 'Rp/Satuan'), $nama);
	$format = array_merge(array(null, null, null, null, $rp, $pc, $rp), array_fill(0, count($komponen), $rp), array('#,##0.00;-#,##0.00;"-"', null, $rp), array_fill(0, 12, $rp));
	$isi = $tebal = array();
	foreach ($semua as $f => $x) {
		$jumlah = rrt_total_baris(end($x['baris']));
		if (abs($jumlah) < 0.5) {
			continue;
		}
		foreach ($x['baris'] as $b) {
			$v = rrt_total_baris($b);
			$akun = $b[0] == 'jumlah';
			$jumlahbaris = $b[0] == 'total';
			$baru = rrt_baru($b[2]);
			$baris1 = array($x['nama'], $akun ? $b[1] : '', $akun || $jumlahbaris ? '' : $b[1], $jumlahbaris ? 'TOTAL ' . strtoupper($x['nama']) : ($baru ? substr($b[2], 7) . ' [BARU]' : $b[2]), $v, $jumlah != 0 ? $v / $jumlah : 0, $b['rpha']);
			foreach ($komponen as $k => $n) {
				$baris1[] = $f == 'CAPEX' ? null : (isset($b[6][$k]) ? $b[6][$k] : 0);
			}
			$biasa = $b[0] == 'biasa';
			array_push($baris1, $biasa ? $b['fisik'] : null, $biasa ? $b[3] : '', $biasa ? $b['rpsat'] : null);
			$isi[] = array_merge($baris1, array_values($b['bulan']));
			if (!$biasa) {
				$tebal[] = count($isi) - 1;
			}
		}
	}
	$isi[] = array_merge(array('', '', '', 'TOTAL BUDGET', $total), array_fill(0, count($kolom) - 5, null));
	$tebal[] = count($isi) - 1;
	foreach ($bulan['Total'] as $i => $x) {
		$isi[count($isi) - 1][count($kolom) - 12 + $i] = $x;
	}
	$tabel($s, 4, $kolom, $isi, $format, $tebal);
	foreach ($kolom as $i => $k) {
		$s->getColumnDimension(PHPExcel_Cell::stringFromColumnIndex($i))->setWidth($k == 'Nama' ? 46 : ($k == 'Kelompok' ? 16 : (in_array($k, array('No. Akun', 'Kode', 'Satuan', '%')) ? 11 : 15)));
	}
	$s->freezePane('E5');
	$s->setAutoFilter('A4:' . PHPExcel_Cell::stringFromColumnIndex(count($kolom) - 1) . (4 + count($isi)));
	$s->getPageSetup()->setOrientation(PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PHPExcel_Worksheet_PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
	$s->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(4, 4);
	$xls->setActiveSheetIndex(0);

	$tulis = new PHPExcel_Writer_Excel2007($xls);
	$berkas = tempnam(sys_get_temp_dir(), 'uxl');
	$tulis->save($berkas);
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
	header('Content-Disposition: attachment; filename="Budget_Ringkasan_' . $d['namajenis'] . (count($unit) == 1 ? '_' . $unit[0] : '') . '_' . $tahun . '.xlsx"');
	header('Content-Length: ' . filesize($berkas));
	header('Cache-Control: no-store');
	readfile($berkas);
	unlink($berkas);
	exit;
}

/*
 * PDF dashboard. Halaman 1 sama dengan tampilan Lihat (ringkasan eksekutif), angkanya dari fungsi yang sama.
 * PDF Lengkap: ditambah rincian per kelompok, akun, kegiatan, sebaran per bulan, dan lampiran lain.
 */
function uxl_pdf($tahun, $jenis, $unit, $lengkap)
{
	require_once('lib/bgtRatPdf.php');
	$syarat = uxl_syarat_dasbor();
	$d = rrt_data($tahun, $jenis, $unit, false, '', array('tanpaaktual' => true, 'lengkap' => true, 'syarat' => $syarat));
	$baris = rrt_ringkasan($d);
	$semua = rrt_rincian_lengkap($d);
	$pdf = new RatPdf('BUDGET ' . strtoupper($d['namajenis']), $d);
	uxl_pdf_ringkas($pdf, $d, $baris, $semua, uxl_usulan_data($d), uxl_info_status($tahun, $unit, $syarat), uxl_catatan_dasbor($tahun, $jenis, $unit, $syarat), !$lengkap);
	if ($lengkap) {
		$pdf->AddPage();
		uxl_pdf_rincian($pdf, $semua);
		# lampiran: isi bagian Rincian lain di Lihat
		$r = uxl_isi_dasbor($d, $baris);
		$isi = array();
		$jumlah = array_sum($r['komposisi']);
		foreach ($r['komposisi'] as $j => $x) {
			$isi[] = array('biasa', array($j), array($x, $jumlah > 0 ? $x / $jumlah * 100 : 0), array(0, 1));
		}
		$isi[] = array('total', array('Total'), array($jumlah, $jumlah > 0 ? 100 : 0), array(0, 1));
		$pdf->tabel('Komposisi Biaya', array('Komponen', 'Rupiah', '%'), array(60, 40, 18), 1, $isi);
		$pdf->ringkasan('Rangkuman (format sheet Rangkuman di Excel)', $d, $baris, false);
		$isi = array();
		foreach (rrt_produksi($d) as $x) {
			$isi[] = array($x[0], $x[1], $x[2], $x[3], 2);
		}
		$pdf->bulanan($jenis == 'PABRIK' ? 'Produksi Olah per Bulan (Ton)' : 'Produksi TBS per Divisi per Bulan (Ton)', $isi);
		if ($jenis == 'KEBUN' or $jenis == 'PABRIK') {
			$isi = array();
			foreach (rrt_barang($d) as $x) {
				$isi[] = array('biasa', array($x['kodebarang'], $x['nama'], $x['satuan']), array((float)$x['jumlah'], (float)$x['rp']), array(2, 0));
			}
			$pdf->tabel('Material per Barang', array('Kode Barang', 'Nama Barang', 'Satuan', 'Jumlah', 'Rupiah'), array(28, 130, 20, 35, 40), 3, $isi, 'Material di Biaya Umum tidak termasuk karena dibudgetkan per akun.');
			$isi = array();
			foreach (rrt_kendaraan($d) as $x) {
				$ada = $x['kodevhc'] != '';
				$isi[] = array('biasa', array($ada ? $x['kodevhc'] : '-', $ada ? $x['nama'] : 'Belum dirinci per kendaraan', $ada ? $x['satuan'] : ''), array($ada ? (float)$x['jumlah'] : null, (float)$x['rp']), array(2, 0));
			}
			$pdf->tabel('VRA per Kendaraan / Alat', array('Kode', 'Kendaraan / Alat', 'Satuan', 'Jam (HM/KM)', 'Rupiah'), array(28, 130, 20, 35, 40), 3, $isi, 'VRA di Biaya Umum tidak termasuk karena dibudgetkan per akun.');
			$pdf->vra($d);
		}
	}
	$pdf->kirim('Budget_' . ($lengkap ? 'Lengkap_' : 'Ringkas_') . $d['namajenis'] . (count($unit) == 1 ? '_' . $unit[0] : '') . '_' . $tahun . '.pdf');
}

# status dan waktu data terakhir untuk kepala Lihat dan PDF; Preview (tanpa syarat) belum tersimpan
function uxl_info_status($tahun, $unit, $syarat)
{
	if (count($syarat) == 0) {
		return 'Preview isi file, belum disimpan';
	}
	$tutup = array();
	foreach (uxl_sudah_tutup($tahun, $unit) as $x) {
		$tutup[substr($x, strrpos($x, ' ') + 1)] = 1;
	}
	$status = count($tutup) == 0 ? 'Terbuka' : (count($tutup) >= count($unit) ? 'Ditutup' : 'Ditutup sebagian (' . implode(', ', array_keys($tutup)) . ')');
	$in = uxl_tanya(count($unit));
	$waktu = '';
	foreach (array("select max(lastupdate) w from bgt_budget where tahunbudget=? and left(kodeorg,4) in (" . $in . ") and keterangan2=?", "select max(lastupdate) w from bgt_kapital where tahunbudget=? and kodeunit in (" . $in . ") and keterangan2=?") as $sql) {
		foreach (uxl_ambil($sql, array_merge(array($tahun), $unit, array(UXL_TANDA))) as $bar) {
			$waktu = max($waktu, (string)$bar['w']);
		}
	}
	return 'Status: ' . $status . ($waktu != '' ? ' | data sampai ' . date('d-m-Y H:i', strtotime($waktu)) : '');
}

# judul halaman Lihat dan PDF: Budget Kebun 2027 | PPPE (PPP INTI)
function uxl_judul_lihat($d)
{
	$judul = rrt_judul_unit($d);
	return 'Budget ' . $d['namajenis'] . ' ' . $d['tahun'] . ' | ' . (count($d['unit']) == 1 ? preg_replace('/^(\S+) - (.+)$/', '$1 ($2)', $judul)
		: str_replace(array('SEMUA UNIT ' . strtoupper($d['namajenis']), 'PLASMA'), array('Semua unit ' . strtolower($d['namajenis']), 'plasma'), $judul));
}

# PDF Ringkas: kartu, kelompok + grafik per bulan, kode baru, lalu semua kegiatan per kelompok dengan subtotal (bisa beberapa halaman)
function uxl_pdf_ringkas($pdf, $d, $baris, $semua, $usulan, $info, $catatan, $pakaidaftar = true)
{
	$a = uxl_angka_utama($baris, $d['tahun']);
	$total = $a['total'];
	list($bagian, $kecil, $intiplasma) = uxl_kartu_utama($d, $baris);
	$titik = function ($x) {
		return str_replace(' | ', ' ' . chr(183) . ' ', $x);
	};
	$navy = array(39, 83, 112);
	$biru = array(37, 125, 224);
	$oranye = array(244, 114, 48);
	$abu = array(107, 127, 143);
	$warna = function ($w, $jenis = 'teks') use ($pdf) {
		if ($jenis == 'teks') {
			$pdf->SetTextColor($w[0], $w[1], $w[2]);
		} else if ($jenis == 'isi') {
			$pdf->SetFillColor($w[0], $w[1], $w[2]);
		} else {
			$pdf->SetDrawColor($w[0], $w[1], $w[2]);
		}
	};
	$kotak = function ($x, $y, $w, $h) use ($pdf, $warna) {
		$warna(array(214, 225, 236), 'garis');
		$pdf->Rect($x, $y, $w, $h, 'D');
	};
	$tulis = function ($x, $y, $w, $h, $teks, $gaya, $ukuran, $rata = 'L', $w8 = null) use ($pdf, $warna) {
		$pdf->SetFont('Arial', $gaya, $ukuran);
		if ($w8 !== null) {
			$warna($w8);
		}
		$pdf->SetXY($x, $y);
		$pdf->Cell($w, $h, $pdf->potong($teks, $w + 2), 0, 0, $rata);
	};

	# judul dan status
	$tulis(8, 29.5, 200, 6, $titik(uxl_judul_lihat($d)), 'B', 12, 'L', $navy);
	$tulis(8, 35.5, 200, 4, $titik($info), '', 7, 'L', $abu);
	$y = 41;
	foreach ($catatan as $x) {
		$tulis(8, $y, 281, 4, $x, 'I', 7, 'L', array(125, 102, 8));
		$y += 4;
	}

	# kartu
	$unitlebar = (281 - 3 * count($kecil)) / (2 + count($kecil));
	$tinggi = 27;
	$kotak(8, $y, 2 * $unitlebar, $tinggi);
	$warna($navy, 'isi');
	$pdf->Rect(8, $y, 1.4, $tinggi, 'F');
	$tulis(12, $y + 2, 80, 4, 'TOTAL BUDGET ' . $d['tahun'], '', 6.5, 'L', $abu);
	$tulis(12, $y + 6, 2 * $unitlebar - 8, 7, 'Rp ' . uxl_n($total), 'B', 15, 'L', $navy);
	$kol = (2 * $unitlebar - 8) / count($bagian);
	$i = 0;
	foreach ($bagian as $j => $x) {
		$tulis(12 + $i * $kol, $y + 14.5, $kol - 2, 3.5, strtoupper($j), '', 6, 'L', $abu);
		$tulis(12 + $i * $kol, $y + 18, $kol - 2, 4, abs($x) < 0.005 ? '-' : 'Rp ' . uxl_n($x), 'B', 8, 'L', array(29, 43, 54));
		$i++;
	}
	if ($intiplasma != '') {
		$tulis(12, $y + 22.5, 2 * $unitlebar - 8, 3.5, $titik($intiplasma), '', 6.5, 'L', $abu);
	}
	foreach ($kecil as $i => $k) {
		$x = 8 + 2 * $unitlebar + 3 + $i * ($unitlebar + 3);
		$kotak($x, $y, $unitlebar, $tinggi);
		$tulis($x + 3, $y + 2, $unitlebar - 6, 4, strtoupper($k[0]), '', 6.5, 'L', $abu);
		$tulis($x + 3, $y + 7, $unitlebar - 6, 6, $k[1], 'B', 12, 'L', array(29, 43, 54));
		$pdf->SetFont('Arial', '', 6.5);
		$warna($abu);
		$pdf->SetXY($x + 3, $y + 15);
		$pdf->MultiCell($unitlebar - 6, 3.2, $pdf->teks($titik($k[2])), 0, 'L');
	}
	$y += $tinggi + 3;

	# kiri: kelompok, kanan: grafik per bulan
	$lebar = (281 - 4) / 2;
	$tinggi = 76;
	$kotak(8, $y, $lebar, $tinggi);
	$kotak(8 + $lebar + 4, $y, $lebar, $tinggi);
	$tulis(12, $y + 2.5, 80, 5, 'Budget per kelompok', 'B', 9, 'L', $navy);
	$fase = array();
	foreach ($semua as $f => $x) {
		$v = rrt_total_baris(end($x['baris']));
		if (abs($v) >= 0.5) {
			$fase[] = array($x['nama'], $v);
		}
	}
	$puncak = count($fase) > 0 ? max(1, max(array_map(function ($x) {
		return abs($x[1]);
	}, $fase))) : 1;
	$pjbatang = $lebar - 8 - 34 - 36 - 13 - 3;
	foreach ($fase as $i => $x) {
		$yy = $y + 10 + $i * 7.6;
		$tulis(12, $yy, 33, 5, $x[0], '', 7.5, 'L', array(29, 43, 54));
		$warna($biru, 'isi');
		$pdf->Rect(12 + 34, $yy + 1.3, max(0.3, $pjbatang * abs($x[1]) / $puncak), 2.6, 'F');
		$tulis(12 + 34 + $pjbatang + 1, $yy, 36, 5, 'Rp ' . uxl_n($x[1]), 'B', 7.5, 'R', array(29, 43, 54));
		$tulis(12 + 34 + $pjbatang + 37, $yy, 12, 5, $total != 0 ? uxl_n($x[1] / $total * 100, 1) . '%' : '-', '', 7, 'R', $abu);
	}
	uxl_pdf_grafik($pdf, rrt_bulanan($d), 8 + $lebar + 4, $y, $lebar, $tinggi, $tulis, $warna, $biru, $oranye, $navy, $abu);
	$y += $tinggi + 3;

	# kode baru: satu baris sendiri di bawah grafik (dulu di kotak 5 terbesar dan bisa terpotong di tepi bawah)
	$baru = uxl_baru_ringkas($usulan);
	if ($baru[0] > 0) {
		$rinci = array();
		foreach ($baru[2] as $j => $x) {
			$rinci[] = $j . ' ' . uxl_n($x[0]) . ' (Rp ' . uxl_n($x[1]) . ')';
		}
		$warna(array(255, 244, 194), 'isi');
		$warna(array(230, 198, 90), 'garis');
		$pdf->Rect(8, $y + 0.8, 9, 3.2, 'DF');
		$tulis(8, $y + 0.8, 9, 3.2, 'BARU', 'B', 5.5, 'C', array(122, 93, 0));
		$tulis(19, $y, 270, 5, uxl_n($baru[0]) . ' kode belum ada di sistem (Rp ' . uxl_n($baru[1]) . '): ' . implode(' ' . chr(183) . ' ', $rinci), '', 6.5, 'L', $abu);
		$y += 5.5;
	}
	$pdf->SetFont('Arial', 'I', 6.5);
	$warna($abu);
	$pdf->SetXY(8, $y);
	$pdf->MultiCell(281, 3.2, $pdf->teks(uxl_pembagi() . ' Rincian per komponen (TK, material, VRA, kontrak), fisik, dan per bulan ada di PDF Lengkap.'), 0, 'L');
	$pdf->SetTextColor(0);
	$pdf->SetDrawColor(150);
	$pdf->SetFillColor(232);
	$pdf->SetY($pdf->GetY() + 2);

	# semua kegiatan per kelompok (Biaya Umum per akun, Capex per barang): satu baris satu kode, kepala kolom diulang tiap halaman
	$isi = array();
	$jumlah = 0;
	foreach ($semua as $f => $r) {
		$akhir = end($r['baris']);
		$sub = rrt_total_baris($akhir);
		if (abs($sub) < 0.5) {
			continue;
		}
		$daftar = array_filter($r['baris'], function ($b) {
			return $b[0] == 'biasa';
		});
		if (count($daftar) == 0) {
			$daftar = array_filter($r['baris'], function ($b) {
				return $b[0] == 'jumlah';
			});
		}
		$isi[] = array('bagian', array($r['nama'] . ' (Rp ' . uxl_n($sub) . ($total != 0 ? ', ' . uxl_n($sub / $total * 100, 1) . '%' : '') . ')'), array(), 0);
		foreach ($daftar as $b) {
			$nilai = rrt_total_baris($b);
			if (abs($nilai) < 0.5) {
				continue;
			}
			$isbaru = rrt_baru($b[2]);
			$isi[] = array('biasa', array($b[1], ($isbaru ? substr($b[2], 7) . ' [BARU]' : $b[2])), array($nilai, $total != 0 ? $nilai / $total * 100 : 0), array(0, 1));
		}
		$isi[] = array('jumlah', array('', 'Subtotal ' . $r['nama']), array($sub, $total != 0 ? $sub / $total * 100 : 0), array(0, 1));
		$jumlah += $sub;
	}
	# PDF Lengkap tidak memakai daftar ini karena rinciannya sudah lengkap di halaman berikutnya
	if ($pakaidaftar and count($isi) > 0) {
		$isi[] = array('total', array('', 'TOTAL BUDGET'), array($jumlah, $total != 0 ? $jumlah / $total * 100 : 0), array(0, 1));
		$pdf->tabel('Semua kegiatan per kelompok (Biaya Umum per akun, Capex per barang)', array('Kode', 'Nama Kegiatan / Akun / Barang', 'Total (Rp)', '% dari total'), array(30, 281 - 30 - 42 - 24, 42, 24), 2, $isi, '', 7);
	}
}

# grafik batang bertumpuk per bulan di PDF, skala sama dengan uxl_grafik_bulan()
function uxl_pdf_grafik($pdf, $bulan, $x, $y, $w, $h, $tulis, $warna, $biru, $oranye, $navy, $abu)
{
	$tulis($x + 4, $y + 2.5, 80, 5, 'Budget per bulan', 'B', 9, 'L', $navy);
	$maks = max(1, max($bulan['Total']));
	$langkah = pow(10, floor(log10($maks / 4)));
	foreach (array(1, 2, 5, 10) as $kali) {
		if ($maks / ($langkah * $kali) <= 5) {
			$langkah *= $kali;
			break;
		}
	}
	$puncak = ceil($maks / $langkah) * $langkah;
	$kiri = $x + 24;
	$kanan = $x + $w - 4;
	$atas = $y + 11;
	$bawah = $y + $h - 14;
	$yv = function ($v) use ($puncak, $atas, $bawah) {
		return $bawah - ($bawah - $atas) * $v / $puncak;
	};
	for ($g = 0; $g <= $puncak + 0.5; $g += $langkah) {
		$warna(array(237, 242, 247), 'garis');
		$pdf->Line($kiri, $yv($g), $kanan, $yv($g));
		$tulis($x + 2, $yv($g) - 1.6, 21, 3.2, uxl_n($g), '', 5.5, 'R', $abu);
	}
	$kolom = ($kanan - $kiri) / 12;
	$bw = $kolom * 0.6;
	foreach (array_map('ucfirst', uxl_bulan()) as $i => $b) {
		$xx = $kiri + $i * $kolom + ($kolom - $bw) / 2;
		$dasar = 0;
		foreach (array('Biaya (tanpa Capex)' => $biru, 'Capex' => $oranye) as $s => $w8) {
			$v = $bulan[$s][$i];
			if ($v > 0) {
				$warna($w8, 'isi');
				$tinggi = $yv($dasar) - $yv($dasar + $v) - ($dasar > 0 ? 0.5 : 0);
				if ($tinggi > 0) {
					$pdf->Rect($xx, $yv($dasar + $v), $bw, $tinggi, 'F');
				}
			}
			$dasar += $v;
		}
		$tulis($kiri + $i * $kolom, $bawah + 0.8, $kolom, 3.5, $b, '', 6, 'C', array(51, 71, 91));
	}
	$warna(array(157, 179, 198), 'garis');
	$pdf->Line($kiri, $bawah, $kanan, $bawah);
	# legenda dan total setahun
	$xx = $x + 4;
	foreach (array('Biaya (tanpa Capex)' => array('Biaya', $biru), 'Capex' => array('Capex', $oranye)) as $s => $k) {
		if (array_sum($bulan[$s]) == 0) {
			continue;
		}
		$warna($k[1], 'isi');
		$pdf->Rect($xx, $y + $h - 7.6, 2.6, 2.6, 'F');
		$teks = $k[0] . ' Rp ' . uxl_n(array_sum($bulan[$s]));
		$tulis($xx + 3.5, $y + $h - 8.4, 60, 4, $teks, '', 7, 'L', array(29, 43, 54));
		$pdf->SetFont('Arial', '', 7);
		$xx += 3.5 + $pdf->GetStringWidth($teks) + 6;
	}
	$i = array_search(max($bulan['Total']), $bulan['Total']);
	$tulis($xx, $y + $h - 8.4, $kanan - $xx, 4, 'Terbesar ' . ucfirst(uxl_bulan()[$i]) . ' Rp ' . uxl_n($bulan['Total'][$i]), '', 6.5, 'R', $abu);
}

# rincian PDF Lengkap: tiap kelompok per akun dan kegiatan (kolom sama dengan rincian di Lihat), lalu sebaran per bulan
function uxl_pdf_rincian($pdf, $semua)
{
	$komponen = rrt_komponen();
	foreach ($semua as $f => $r) {
		$akhir = end($r['baris']);
		$jumlah = rrt_total_baris($akhir);
		if (abs($jumlah) < 0.5) {
			continue;
		}
		$capex = $f == 'CAPEX';
		$pakai = $komponen;
		if (empty($akhir[6]['LAIN'])) {
			unset($pakai['LAIN']);
		}
		$isi = $perbulan = array();
		foreach ($r['baris'] as $b) {
			$nilai = rrt_total_baris($b);
			$akun = $b[0] == 'jumlah';
			$baru = rrt_baru($b[2]);
			$nama = ($b[0] == 'biasa' ? '   ' : '') . ($baru ? substr($b[2], 7) . ' [BARU]' : $b[2]);
			$teks = $b[0] == 'total' ? array('', '', 'TOTAL ' . strtoupper($r['nama']), '') : array($akun ? $b[1] : '', $akun ? '' : $b[1], $nama, $b[0] == 'biasa' ? $b[3] : '');
			$x = array($nilai, $jumlah != 0 ? $nilai / $jumlah * 100 : 0, $b['rpha']);
			foreach ($pakai as $k => $n) {
				$x[] = $capex ? null : (isset($b[6][$k]) ? $b[6][$k] : 0);
			}
			array_push($x, $b[0] == 'biasa' ? $b['fisik'] : null, $b[0] == 'biasa' ? $b['rpsat'] : null);
			$desimal = array_merge(array(0, 1, 0), array_fill(0, count($pakai), 0), array(2, 0));
			$isi[] = array($b[0], $teks, $x, $desimal);
			$perbulan[] = array($b[0], array($b[0] == 'total' ? '' : $b[1], $b[0] == 'total' ? 'TOTAL ' . strtoupper($r['nama']) : $nama), array_merge($b['bulan'], array(array_sum($b['bulan']))), 0);
		}
		$angka = array_merge(array('Total (Rp)', '%', 'Rp/Ha'), array_values($pakai), array('Fisik', 'Rp/Satuan'));
		$lebar = array(15, 21, 0, 13);
		foreach ($angka as $x) {
			$lebar[] = $x == '%' ? 10 : ($x == 'Total (Rp)' ? 21 : (in_array($x, array('Fisik', 'Rp/Satuan', 'Rp/Ha')) ? 16 : 19));
		}
		$lebar[2] = 281 - array_sum($lebar);
		$judul = $r['nama'] . ' per Akun dan ' . ($capex ? 'Barang' : 'Kegiatan') . ' (Rp ' . number_format($jumlah) . ')';
		$pdf->tabel($judul, array_merge(array('No. Akun', 'Kode', $capex ? 'Nama Akun / Barang' : 'Nama Akun / Kegiatan', 'Satuan'), $angka), $lebar, 4, $isi, $f == 'CAPEX' ? '' : uxl_pembagi(), 6.3);
		$pdf->tabel($r['nama'] . ' per Bulan (Rp)', array('Kode', $capex ? 'Nama Akun / Barang' : 'Nama Akun / Kegiatan', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des', 'Setahun'),
			array_merge(array(18, 49), array_fill(0, 12, 16.2), array(19.6)), 2, $perbulan, '', 6);
	}
}

/* =====================================================================================
 * DASHBOARD
 * Semua angka dihitung fungsi rrt_* yang sama dengan laporan Ringkasan RAT (lib/bgtRingkasanRat.php).
 * ===================================================================================== */
/*
 * Dashboard Preview: isi file ditulis dulu ke tabel sementara yang namanya sama dengan tabel budget. Tabel sementara hanya
 * terlihat oleh koneksi ini dan menutupi tabel aslinya, jadi data asli tidak tersentuh dan rumusnya bisa sama persis.
 */
function uxl_dasbor_preview($ctx)
{
	$unit = array_map('strval', array_keys($ctx['unit']));
	if (count($unit) == 0) {
		return '';
	}
	sort($unit);
	$tabel = array('bgt_budget', 'bgt_distribusi', 'bgt_kapital', 'bgt_blok', 'bgt_produksi_kebun', 'bgt_produksi_pks', 'bgt_vhc_jam');
	$jadi = array();
	try {
		foreach ($tabel as $t) {
			uxl_query("create temporary table uxl_tmp_" . $t . " like " . $t);
			$jadi[$t] = 'uxl_tmp_' . $t;
		}
		foreach ($tabel as $t) {
			uxl_query("alter table uxl_tmp_" . $t . " rename to " . $t);
			$jadi[$t] = $t;
		}
		uxl_tulis($ctx);
		# file unit plasma saja tidak menyimpan budget kendaraan, jadi nama kendaraan barunya diambil dari sheet VRA
		$namabaru = array();
		foreach ($ctx['vra'] as $k => $x) {
			if ($x['baru']) {
				$namabaru[$k] = $x['nama'];
			}
		}
		rrt_nama_vhc_baru($ctx['thn'], $namabaru);
		$catatan = $ctx['jmlerror'] > 0 ? array('Baris merah belum ikut dihitung di dashboard ini.') : array();
		# dua hal yang membuat angka luas berbeda dengan sheet Rangkuman di Excel
		$belum = array();
		foreach ($ctx['sheet']['Areal'] as $b) {
			if ($b['unit'] != '' and !in_array($b['unit'], $unit)) {
				$belum[$b['unit']] = $b['unit'];
			}
		}
		if (count($belum) > 0) {
			$catatan[] = 'Unit ' . implode(', ', $belum) . ' belum punya biaya, jadi luasnya belum dihitung di sini. Di sheet Rangkuman Excel luas unit itu sudah ikut, sehingga Rp/Ha Plasma bisa berbeda.';
		}
		if (count($ctx['tb_lewat']) > 0) {
			$catatan[] = 'Luas rencana TB ' . $ctx['thn'] . ' yang belum punya kode blok tidak disimpan, jadi tidak tampil di sini walaupun ada di sheet Rangkuman Excel.';
		}
		$hasil = uxl_dasbor($ctx['thn'], $ctx['jenis'], $unit, array(), $catatan);
	} catch (Exception $e) {
		error_log('bgt_slave_uploadexcel dashboard: ' . $e->getMessage());
		$hasil = "<div style='padding:8px;margin:5px 0;background-color:#FCF3CF;color:#7D6608;'>Dashboard belum bisa ditampilkan, hasil pemeriksaan di bawah tetap berlaku.</div>";
	}
	foreach ($jadi as $t) {
		uxl_query("drop temporary table if exists " . $t);
	}
	return $hasil;
}

# Dashboard data upload yang sudah tersimpan. Budget dari menu lain tidak dijumlahkan, hanya disebut di catatan.
function uxl_syarat_dasbor()
{
	$blok = str_replace('?', "'" . UXL_TANDA . "'", uxl_syarat_blok());
	return array('budget' => " and b.keterangan2='" . UXL_TANDA . "'", 'kapital' => " and b.keterangan2='" . UXL_TANDA . "'", 'blok' => ' and ' . $blok,
		'produksi' => " and b.jenisbudget='" . UXL_TANDA . "'", 'olah' => ' and ' . uxl_syarat_olah());
}

function uxl_catatan_dasbor($tahun, $jenis, $unit, $syarat)
{
	$total = array();
	foreach (array($syarat, array()) as $i => $x) {
		$d = rrt_data((int)$tahun, $jenis, $unit, false, '', array('tanpaaktual' => true, 'syarat' => $x));
		$total[$i] = array_sum(array_map('array_sum', $d['budget']));
	}
	if (abs($total[1] - $total[0]) <= 1) {
		return array();
	}
	return array('Unit ini juga punya budget Rp ' . uxl_n($total[1] - $total[0]) . ' dari menu lain. Di sini tidak dijumlahkan, di laporan Ringkasan RAT ikut dijumlahkan.');
}

# kartu ringkas [judul, nilai, satuan, desimal] dan komposisi biaya [komponen => rupiah], dipakai tampilan dan PDF
function uxl_isi_dasbor($d, $baris)
{
	$jenis = $d['jenis'];
	$nilai = array();
	foreach ($baris as $b) {
		if ($b[0] != 'bagian') {
			$nilai[$b[1]] = $b;
		}
	}
	$ambil = function ($uraian, $kolom = 'TOTAL') use ($nilai) {
		$x = isset($nilai[$uraian]) ? $nilai[$uraian][4] : array(0);
		return isset($x[$kolom]) ? $x[$kolom] : reset($x);
	};

	$kartu = array(array('Total Budget', $ambil('GRAND TOTAL'), 'Rp', 0));
	if ($jenis == 'KEBUN') {
		# hanya bila unitnya memang campuran inti dan plasma, selain itu sama dengan Total Budget
		if (!empty($d['kolom']['INTI']) and !empty($d['kolom']['PLASMA'])) {
			$kartu[] = array('Inti', $ambil('GRAND TOTAL', 'INTI'), 'Rp', 0);
			$kartu[] = array('Plasma', $ambil('GRAND TOTAL', 'PLASMA'), 'Rp', 0);
		}
		$kartu[] = array('Luas TM', $ambil('TM'), 'Ha', 2);
		$kartu[] = array('Luas TBM', $ambil('Total TBM'), 'Ha', 2);
		$kartu[] = array('Produksi TBS', $ambil('Produksi TBS'), 'Ton', 2);
		$kartu[] = array('Biaya per Ha TM', $ambil('Biaya per Ha TM (Panen + TM + Umum)'), 'Rp/Ha', 0);
		$kartu[] = array('Biaya per Kg TBS', $ambil('Biaya per kg TBS (Panen + TM + Umum)'), 'Rp/Kg', 2);
	} else {
		if ($jenis == 'PABRIK') {
			$kartu[] = array('Biaya Pabrik', $ambil('Biaya Pabrik'), 'Rp', 0);
		}
		$kartu[] = array('Biaya Umum', $ambil('Biaya Umum'), 'Rp', 0);
		$kartu[] = array('Capex', $ambil('Capex'), 'Rp', 0);
		if ($jenis == 'PABRIK') {
			$kartu[] = array('TBS Olah', $ambil('TBS Olah'), 'Ton', 2);
			$kartu[] = array('CPO', $ambil('CPO'), 'Ton', 2);
			$kartu[] = array('PK (Kernel)', $ambil('PK (Kernel)'), 'Ton', 2);
			$kartu[] = array('Biaya per Kg TBS Olah', $ambil('Biaya per kg TBS olah (Pabrik + Umum)'), 'Rp/Kg', 2);
		}
	}

	# komposisi: komponen biaya di luar Biaya Umum, lalu Biaya Umum dan Capex, jumlahnya = Total Budget
	$nama = rrt_komponen();
	$komposisi = array_fill_keys(array_values($nama), 0);
	$umum = 0;
	foreach ($d['komponen'] as $k => $x) {
		list($f, $k) = explode('|', $k);
		if ($f == 'UMUM') {
			$umum += array_sum($x);
		} else {
			$komposisi[$nama[$k]] += array_sum($x);
		}
	}
	if ($komposisi['Tidak dirinci'] == 0) {
		unset($komposisi['Tidak dirinci']);
	}
	if ($jenis == 'HOLDING' or $jenis == 'KANWIL') {
		$komposisi = array_filter($komposisi);
	}
	$komposisi += array('Biaya Umum' => $umum, 'Capex' => $ambil('Capex'));
	return array('kartu' => $kartu, 'komposisi' => $komposisi);
}

# kartu ringkas, komposisi, grafik per bulan, dan rangkuman. Dipakai Lihat (pop up) dan Rincian unit di halaman.
/*
 * Usulan Baru: kegiatan, capex, material, dan kendaraan yang belum punya kode di HISYS (kode request, capex tanpa kode barang,
 * barang di luar master, kendaraan kode sementara NEW). Kosong bila tidak ada.
 */
function uxl_pendek($teks, $batas = 160)
{
	return preg_match('/^(.{' . $batas . '}).+$/us', (string)$teks, $m) ? $m[1] . '...' : (string)$teks;
}

function uxl_usulan_baru($d, $tombol = false)
{
	return uxl_usulan_html(uxl_usulan_data($d, $tombol), $tombol);
}

# banyaknya kode per jenis, aturannya sama dengan kolom Jumlah di kotak Pengajuan Baru: Capex per baris, selain itu per kode
function uxl_usulan_jumlah($jenis, $baris)
{
	return $jenis == 'Capex' ? count($baris) : count(array_unique(array_map('reset', $baris)));
}

# per jenis: daftar baris array(kode, nama, unit, rp, aksi). Jenis yang kosong tidak ikut.
function uxl_usulan_data($d, $tombol = false)
{
	$unit = $d['unit'];
	$in = uxl_tanya(count($unit));
	$isi = array_merge(array($d['tahun']), $unit);
	$sah = " and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1'))";
	# per jenis: daftar baris array(kode, nama, unit, rp, aksi)
	$daftar = array('Kegiatan' => array(), 'Akun' => array(), 'Capex' => array(), 'Material' => array(), 'Kendaraan' => array());
	$kg = array();
	foreach (uxl_ambil("select left(b.kodeorg,4) as unit, b.keterangan, sum(b.rupiah) as rp from bgt_budget b where b.tahunbudget=? and left(b.kodeorg,4) in (" . $in . ") and b.kegiatan is null and locate('" . RRT_REQ . "',b.keterangan)>0" . $sah . " group by left(b.kodeorg,4), b.keterangan", $isi) as $bar) {
		list(, $kode, $nama) = rrt_req_pisah($bar['keterangan']);
		$k = $kode . '|' . $bar['unit'];
		if (!isset($kg[$k])) {
			$kg[$k] = array($kode, rrt_utf($nama), $bar['unit'], 0, $tombol === 'semua' ? "gantiReq('" . $kode . "')" : '');
		}
		$kg[$k][3] += $bar['rp'];
	}
	$daftar['Kegiatan'] = array_values($kg);
	# akun pengajuan baru di Biaya Umum, namanya di keterangan
	$ak = array();
	foreach (uxl_ambil("select left(b.kodeorg,4) as unit, " . rrt_akun_sql('b') . " as noakun, b.keterangan, b.rupiah from bgt_budget b where b.tahunbudget=? and left(b.kodeorg,4) in (" . $in . ") and b.kodebudget='UMUM' and b.noakun is null and b.keterangan like '[AKUN %'" . $sah . " order by 2", $isi) as $bar) {
		$k = $bar['noakun'] . '|' . $bar['unit'];
		if (!isset($ak[$k])) {
			$ak[$k] = array((string)$bar['noakun'], rrt_umum_nama(rrt_utf($bar['keterangan'])), $bar['unit'], 0, ($tombol === 'semua' and uxl_akun_baru_sah($bar['noakun'])) ? "gantiAkun('" . $bar['noakun'] . "')" : '');
		}
		$ak[$k][3] += $bar['rupiah'];
	}
	$daftar['Akun'] = array_values($ak);
	foreach (uxl_ambil("select b.kodeunit, ifnull(b.kodebarang,'') as kode, b.keterangan, b.hargatotal from bgt_kapital b where b.tahunbudget=? and b.kodeunit in (" . $in . ")" . $sah . "
		and (ifnull(b.kodebarang,'')='' or b.kodebarang like 'newreq%' or b.kodebarang like 'conserv%') order by b.hargatotal desc", $isi) as $bar) {
		$daftar['Capex'][] = array($bar['kode'] == '' ? '-' : $bar['kode'], rrt_utf($bar['keterangan']), $bar['kodeunit'], (float)$bar['hargatotal'], '');
	}
	foreach (uxl_ambil("select left(b.kodeorg,4) as unit, b.kodebarang, max(if(locate('" . RRT_BRG . "',b.keterangan)>0,substring_index(b.keterangan,'" . RRT_BRG . "',-1),'')) as nama, sum(b.rupiah) as rp
		from bgt_budget b left join log_5masterbarang m on m.kodebarang=b.kodebarang where b.tahunbudget=? and left(b.kodeorg,4) in (" . $in . ") and ifnull(b.kodebarang,'')<>'' and m.kodebarang is null" . $sah . "
		group by left(b.kodeorg,4), b.kodebarang order by rp desc", $isi) as $bar) {
		$daftar['Material'][] = array($bar['kodebarang'], $bar['nama'] == '' ? 'tidak ada di master barang' : rrt_utf($bar['nama']), $bar['unit'], (float)$bar['rp'], '');
	}
	foreach (uxl_ambil("select b.kodevhc, max(b.keterangan) as keterangan, sum(b.rupiah) as rp from bgt_budget b where b.tahunbudget=? and left(b.kodeorg,4) in (" . $in . ") and b.tipebudget='TRK' and b.kodevhc regexp ?" . $sah . " group by b.kodevhc order by b.kodevhc",
		array_merge($isi, array('^' . UXL_PT . '[A-Z][0-9]{3}NEW$'))) as $bar) {
		$ket = explode('|', (string)$bar['keterangan']);
		$daftar['Kendaraan'][] = array($bar['kodevhc'], rrt_utf(trim(isset($ket[3]) ? $ket[3] : '')), UXL_INTI, (float)$bar['rp'], $tombol ? "gantiKode('" . $bar['kodevhc'] . "')" : '');
	}
	return array_filter($daftar);
}

function uxl_usulan_html($daftar, $tombol = false)
{
	if (count($daftar) == 0) {
		return '';
	}
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Pengajuan Baru (belum ada di sistem)</b></legend><table cellspacing=1 cellpadding=4 border=0 style='min-width:420px;'><thead><tr class=rowheader><th align=center>Jenis</th><th align=center>Jumlah</th><th align=center>Rp</th></tr></thead><tbody>";
	foreach ($daftar as $jenis => $baris) {
		$h .= "<tr class=rowcontent style='cursor:pointer;background-color:#FFF4C2;' title='Klik untuk melihat daftarnya' onclick=\"var r=this.nextElementSibling,b=r.style.display=='none';r.style.display=b?'':'none';this.cells[0].firstChild.textContent=b?'\u25BE ':'\u25B8 ';\"><td nowrap><span>&#9656; </span><b>" . $jenis . "</b></td><td align=right>" . uxl_n(uxl_usulan_jumlah($jenis, $baris)) . "</td><td align=right nowrap>" . uxl_n(array_sum(array_map(function ($x) { return $x[3]; }, $baris))) . "</td></tr>";
		$h .= "<tr style='display:none;'><td colspan=3 style='padding:4px 0 8px 18px;'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th align=center>Kode</th><th align=center>Nama</th><th align=center>Unit</th><th align=center>Rp</th>" . ($tombol && in_array($jenis, array('Kegiatan', 'Akun', 'Kendaraan')) ? '<th></th>' : '') . "</tr></thead><tbody>";
		foreach ($baris as $x) {
			$h .= '<tr class=rowcontent><td nowrap>' . uxl_h($x[0]) . '</td><td>' . uxl_h($x[1]) . '</td><td align=center>' . uxl_h($x[2]) . '</td><td align=right nowrap>' . uxl_n($x[3]) . '</td>'
				. ($tombol && in_array($jenis, array('Kegiatan', 'Akun', 'Kendaraan')) ? '<td align=center>' . ($x[4] != '' ? "<button class=mybutton onclick=\"event.stopPropagation();" . $x[4] . "\">Ganti ke kode asli</button>" : '') . '</td>' : '') . '</tr>';
		}
		$h .= '</tbody></table></td></tr>';
	}
	return $h . "</tbody></table><small>Klik jenis untuk melihat daftarnya (Jumlah = banyaknya kode). Di rincian baris ini ditandai [BARU] dan berlatar kuning.</small></fieldset>";
}

function uxl_dasbor_ringkas($d, $baris)
{
	$jenis = $d['jenis'];
	$r = uxl_isi_dasbor($d, $baris);
	$kartu = $r['kartu'];
	$komposisi = $r['komposisi'];
	$h = '';
	$h .= "<div style='display:flex;flex-wrap:wrap;gap:8px;margin:8px 0;'>";
	foreach ($kartu as $i => $x) {
		$h .= "<div style='border:1px solid #C8C8C8;border-radius:4px;background-color:#FFFFFF;color:#222222;padding:8px 14px;min-width:130px;'><div style='color:#555555;'>" . $x[0] . "</div><div style='font-size:" . ($i == 0 ? 20 : 16) . "px;font-weight:bold;white-space:nowrap;'>" . uxl_n($x[1], $x[3]) . " <small style='font-weight:normal;color:#555555;'>" . $x[2] . '</small></div></div>';
	}
	$h .= '</div>';

	$jumlah = array_sum($komposisi);
	$puncak = max(1, max($komposisi));
	$h .= "<div style='display:flex;flex-wrap:wrap;gap:8px;align-items:stretch;'><fieldset style='flex:1 1 380px;margin:0;min-width:0;'><legend><b>Komposisi Biaya</b></legend><table cellspacing=0 cellpadding=4 border=0 width=100%>";
	foreach ($komposisi as $j => $x) {
		$persen = $jumlah > 0 ? $x / $jumlah * 100 : 0;
		$h .= "<tr title='" . $j . ": Rp " . uxl_n($x) . " (" . uxl_n($persen, 1) . "%)'><td nowrap>" . $j . "</td><td width=60%><div style='height:14px;width:" . round($x / $puncak * 100, 2) . "%;background-color:#2A78D6;border-radius:0 4px 4px 0;'></div></td><td align=right nowrap>" . uxl_n($x) . "</td><td align=right nowrap>" . uxl_n($persen, 1) . "%</td></tr>";
	}
	$h .= "<tr><td colspan=2><b>Total (Rp)</b></td><td align=right><b>" . uxl_n($jumlah) . "</b></td><td align=right>" . ($jumlah > 0 ? '100.0%' : '-') . "</td></tr></table></fieldset>";

	$bulan = rrt_bulanan($d);
	$nb = array_map('ucfirst', uxl_bulan());
	$grafik = function ($judul, $satuan, $isi, $bagi) use ($nb) {
		$x = array();
		foreach ($isi as $y) {
			$x[] = round($y / $bagi, 2);
		}
		return "<fieldset style='flex:1 1 480px;margin:0;min-width:0;'><legend><b>" . $judul . "</b></legend><div style='position:relative;height:220px;'><canvas data-grafik='" . uxl_h(json_encode(array('bulan' => $nb, 'satuan' => $satuan, 'isi' => $x))) . "'></canvas></div></fieldset>";
	};
	$h .= $grafik('Sebaran Biaya per Bulan (Rp juta)', 'Rp juta', $bulan['Total'], 1000000);
	$produksi = rrt_produksi($d);
	if (count($produksi) > 0) {
		# Pabrik: baris pertama TBS olah. Kebun: baris terakhir total semua divisi.
		$p = $jenis == 'PABRIK' ? $produksi[0] : $produksi[count($produksi) - 1];
		$h .= $grafik($jenis == 'PABRIK' ? 'TBS Olah per Bulan (Ton)' : 'Produksi TBS per Bulan (Ton)', 'Ton', $p[2], 1);
	}
	$h .= '</div>';

	$h .= uxl_rangkuman_html($d, $baris);
	return array($h, $bulan, $produksi);
}

# rangkuman, susunannya sama dengan sheet Rangkuman di template
function uxl_rangkuman_html($d, $baris)
{
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Rangkuman</b> (sama dengan sheet Rangkuman di Excel)</legend><div style='overflow:auto;max-height:520px;'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th align=center>Uraian</th><th align=center>Satuan</th>";
	$kolom = array_keys($d['kolom'] + $d['kolomunit']);
	foreach ($kolom as $k) {
		$h .= '<th align=center>' . ($k === 'INTI' ? 'INTI (' . UXL_INTI . ')' : uxl_h($k)) . '</th>';
	}
	$h .= '</tr></thead><tbody>';
	foreach ($baris as $b) {
		$gaya = $b[0] == 'biasa' ? '' : " style='font-weight:bold;" . ($b[0] == 'jumlah' ? '' : 'background-color:#D9D9D9;') . "'";
		$h .= '<tr class=rowcontent' . $gaya . '>';
		if ($b[0] == 'bagian') {
			$h .= '<td colspan=' . (2 + count($kolom)) . '>' . $b[1] . '</td></tr>';
			continue;
		}
		$h .= '<td nowrap>' . uxl_h($b[1]) . '</td><td align=center>' . $b[2] . '</td>';
		foreach ($kolom as $k) {
			$h .= '<td align=right nowrap>' . (abs($b[4][$k]) < 0.005 ? '-' : uxl_n($b[4][$k], $b[3])) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table></div></fieldset>';
}

/*
 * Tampilan Lihat yang ringkas: satu angka Total dan rumusnya, kartu ringkas, komposisi per jenis biaya, pita kode baru,
 * satu tabel per kelompok (dibuka ke kegiatan dan sub kegiatan, kolom bulan lewat centang), dan grafik per bulan.
 * Semua angkanya dari fungsi rrt_* yang sama dengan tampilan lama, yang lama tetap ada di bagian Rincian lain.
 */
/*
 * Angka utama satu kolom rrt_ringkasan() (kode unit, INTI, PLASMA, atau TOTAL). Dipakai kartu Lihat dan List Data,
 * jadi Total, Biaya Umum, Capex, luas, Biaya per Ha TM, dan Biaya per Kg di kedua tampilan selalu sama.
 * Kolom kosong = TOTAL bila ada, selain itu kolom pertama (tampilan satu unit).
 */
function uxl_angka_utama($baris, $tahun, $kolom = '')
{
	$nilai = array();
	foreach ($baris as $b) {
		if ($b[0] != 'bagian') {
			$x = $b[4];
			$nilai[$b[1]] = (float)($kolom != '' && isset($x[$kolom]) ? $x[$kolom] : ($kolom == '' && isset($x['TOTAL']) ? $x['TOTAL'] : ($kolom == '' ? reset($x) : 0)));
		}
	}
	$ambil = function ($uraian) use ($nilai) {
		return isset($nilai[$uraian]) ? $nilai[$uraian] : 0;
	};
	$a = array('total' => $ambil('GRAND TOTAL'), 'umum' => $ambil('Biaya Umum'), 'capex' => $ambil('Capex'), 'tm' => $ambil('TM'), 'tbm' => $ambil('Total TBM'),
		'tb' => $ambil('Rencana TB ' . (int)$tahun), 'ton' => $ambil('Produksi TBS') + $ambil('TBS Olah'), 'perha' => $ambil('Biaya per Ha TM (Panen + TM + Umum)'),
		'perkg' => $ambil('Biaya per kg TBS (Panen + TM + Umum)') + $ambil('Biaya per kg TBS olah (Pabrik + Umum)'));
	# Biaya Kebun / Pabrik = semua biaya di luar Biaya Umum dan Capex
	$a['kebun'] = $a['total'] - $a['umum'] - $a['capex'];
	return $a;
}

# pembagi Rp/Ha tiap kelompok, ditulis di Lihat, PDF, dan Excel Ringkasan
function uxl_pembagi()
{
	return 'Rp/Ha: Panen, Rawat TM, Biaya Umum dibagi luas TM; TBM dibagi (TBM + rencana TB); LC-TB dan pengadaan bibit dibagi rencana TB; Bibitan dan Capex tanpa Rp/Ha.';
}

/*
 * Isi kartu angka utama untuk Lihat, PDF, dan Excel Ringkasan.
 * Hasil: [bagian Total: label => Rp], [kartu kecil: label, nilai, keterangan (pemisah ' | '), penjelasan], teks Inti/Plasma ('' bila bukan campuran).
 */
function uxl_kartu_utama($d, $baris)
{
	$jenis = $d['jenis'];
	$a = uxl_angka_utama($baris, $d['tahun']);
	$total = $a['total'];
	$kartuisi = array();
	foreach (uxl_isi_dasbor($d, $baris)['kartu'] as $x) {
		$kartuisi[$x[0]] = (float)$x[1];
	}
	$nol = function ($x, $desimal = 0) {
		return abs($x) < 0.005 ? '-' : uxl_n($x, $desimal);
	};
	$rp = function ($x, $desimal = 0) {
		return abs($x) < 0.005 ? '-' : 'Rp ' . uxl_n($x, $desimal);
	};
	$persen = function ($x) use ($total) {
		return $total != 0 ? uxl_n($x / $total * 100, 1) . '%' : '-';
	};
	$bagian = array();
	if ($jenis == 'KEBUN' or $jenis == 'PABRIK') {
		$bagian[$jenis == 'KEBUN' ? 'Biaya kebun' : 'Biaya pabrik'] = $a['kebun'];
	}
	$bagian['Biaya umum'] = $a['umum'];
	$bagian['Capex'] = $a['capex'];
	$intiplasma = isset($kartuisi['Inti'], $kartuisi['Plasma']) ? 'Inti ' . $rp($kartuisi['Inti']) . ' (' . $persen($kartuisi['Inti']) . ') | Plasma ' . $rp($kartuisi['Plasma']) . ' (' . $persen($kartuisi['Plasma']) . ')' : '';
	$kecil = array();
	if ($jenis == 'KEBUN') {
		$kecil[] = array('Biaya per Ha TM', $rp($a['perha']), 'luas TM ' . $nol($a['tm'], 2) . ' Ha', 'Panen + Rawat TM + Biaya Umum, dibagi luas TM');
		$kecil[] = array('Biaya per kg TBS', $rp($a['perkg'], 2), 'produksi ' . $nol($a['ton'], 2) . ' ton', 'Panen + Rawat TM + Biaya Umum, dibagi produksi TBS');
		$kecil[] = array('Luas TM + TBM', abs($a['tm'] + $a['tbm']) < 0.005 ? '-' : uxl_n($a['tm'] + $a['tbm'], 2) . ' Ha', 'TM ' . $nol($a['tm'], 2) . ' | TBM ' . $nol($a['tbm'], 2) . ' | TB ' . $nol($a['tb'], 2), 'TB = rencana tanam baru ' . (int)$d['tahun']);
	} else if ($jenis == 'PABRIK') {
		$kecil[] = array('Biaya per kg TBS olah', $rp($a['perkg'], 2), 'TBS olah ' . $nol($a['ton'], 2) . ' ton', 'Biaya Pabrik + Biaya Umum, dibagi TBS olah');
		$kecil[] = array('CPO', $nol(isset($kartuisi['CPO']) ? $kartuisi['CPO'] : 0, 2) . ' ton', '', '');
		$kecil[] = array('PK (Kernel)', $nol(isset($kartuisi['PK (Kernel)']) ? $kartuisi['PK (Kernel)'] : 0, 2) . ' ton', '', '');
	} else {
		$kecil[] = array('Biaya Umum', $rp($a['umum']), $persen($a['umum']) . ' dari total', '');
		$kecil[] = array('Capex', $rp($a['capex']), $persen($a['capex']) . ' dari total', '');
	}
	return array($bagian, $kecil, $intiplasma);
}

# 5 baris terbesar: kegiatan di luar Capex, atau akun bila unitnya tidak punya kegiatan (HO, RO). Hasil: [pakai akun?, daftar [fase, baris]]
function uxl_top_calon($semua)
{
	$calon = $akun = array();
	foreach ($semua as $f => $x) {
		foreach ($x['baris'] as $b) {
			if ($f != 'CAPEX' and $b[0] == 'biasa') {
				$calon[] = array($f, $b);
			}
			if ($f != 'CAPEX' and $b[0] == 'jumlah') {
				$akun[] = array($f, $b);
			}
		}
	}
	$pakaiakun = count($calon) == 0;
	if ($pakaiakun) {
		$calon = $akun;
	}
	usort($calon, function ($p, $q) {
		$a = rrt_total_baris($p[1]);
		$b = rrt_total_baris($q[1]);
		return $a == $b ? 0 : ($a < $b ? 1 : -1);
	});
	return array($pakaiakun, array_slice($calon, 0, 5));
}

# jumlah kode baru: [jumlah, rupiah, per jenis => [jumlah, rupiah]], hitungannya sama dengan kotak Pengajuan Baru
function uxl_baru_ringkas($usulan)
{
	$jml = $rp = 0;
	$perjenis = array();
	foreach ($usulan as $j => $x) {
		$n = uxl_usulan_jumlah($j, $x);
		$s = array_sum(array_map(function ($y) {
			return $y[3];
		}, $x));
		$jml += $n;
		$rp += $s;
		$perjenis[$j] = array($n, $s);
	}
	return array($jml, $rp, $perjenis);
}

/*
 * Tampilan Lihat gaya ringkasan eksekutif: kepala, kartu angka utama, batang per kelompok dan grafik per bulan berdampingan,
 * 5 kegiatan terbesar, lalu rincian per kelompok yang terbuka bila kelompoknya diklik. Angka dari uxl_angka_utama() dan rrt_*.
 * Hasil: array(html utama, html komposisi jenis biaya untuk bagian Rincian lain).
 */
# $sisip: html tambahan tepat di bawah Budget per kelompok dan per bulan (tab Hasil: grafik produksi)
function uxl_dasbor_utama($d, $baris, $usulan, $judul, $info, $sisip = '')
{
	$jenis = $d['jenis'];
	$r = uxl_isi_dasbor($d, $baris);
	$a = uxl_angka_utama($baris, $d['tahun']);
	$total = $a['total'];
	$semua = rrt_rincian_lengkap($d);
	$komponen = rrt_komponen();
	$jumlahkomp = array_fill_keys(array_keys($komponen), 0);
	$fase = array();
	foreach ($semua as $f => $x) {
		$akhir = end($x['baris']);
		$fase[$f] = rrt_total_baris($akhir);
		if ($f != 'CAPEX') {
			foreach ($komponen as $k => $j) {
				$jumlahkomp[$k] += isset($akhir[6][$k]) ? $akhir[6][$k] : 0;
			}
		}
	}
	$nol = function ($x, $desimal = 0) {
		return abs($x) < 0.005 ? '-' : uxl_n($x, $desimal);
	};
	$rp = function ($x, $desimal = 0) {
		return abs($x) < 0.005 ? '-' : 'Rp ' . uxl_n($x, $desimal);
	};
	$persen = function ($x) use ($total) {
		return $total != 0 ? uxl_n($x / $total * 100, 1) . '%' : '-';
	};
	$kartuisi = array();
	foreach ($r['kartu'] as $x) {
		$kartuisi[$x[0]] = (float)$x[1];
	}

	$h = "<style>
		.uxlEks{background:#EEF3F8;padding:12px;border-radius:6px;max-width:1320px;margin:0 auto;box-sizing:border-box;color:#1D2B36;font:12px Arial,sans-serif;}
		.uxlEks .kartu{background:#FFFFFF;border:1px solid #D6E1EC;border-radius:6px;padding:12px 14px;min-width:0;box-sizing:border-box;}
		.uxlEks .judulK{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:0 0 8px;font-size:13px;font-weight:bold;color:#275370;}
		.uxlEks .lbl{color:#5A6E80;font-size:11px;text-transform:uppercase;white-space:nowrap;}
		.uxlEks .nil{margin:4px 0 2px;font-size:20px;font-weight:bold;white-space:nowrap;}
		.uxlEks .sub{color:#6B7F8F;font-size:11px;line-height:16px;}
		.uxlEks .redup{color:#6B7F8F;}
		.uxlKepala{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px;margin:0 0 12px;}
		.uxlKepala .jdl{font-size:18px;font-weight:bold;line-height:24px;color:#275370;}
		.uxlKartu4{display:grid;gap:12px;margin:0 0 12px;}
		.uxlEks .kartu.total{border-left:5px solid #275370;}
		.uxlEks .kartu.total .nil{font-size:26px;color:#275370;}
		.uxlBagian{display:grid;gap:10px;margin-top:8px;}
		.uxlBagian b{display:block;margin-top:2px;font-size:13px;white-space:nowrap;}
		.uxlDua{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px;margin:0 0 12px;align-items:stretch;}
		.uxlKel{display:grid;grid-template-columns:150px minmax(40px,1fr) 140px 46px;align-items:center;gap:8px;padding:6px 4px;border-radius:4px;cursor:pointer;}
		.uxlKel:hover,.uxlKel.aktif{background:#EAF2FB;}
		.uxlKel .nm{white-space:nowrap;}
		.uxlKel .bt{height:12px;background:#257DE0;border-radius:0 3px 3px 0;}
		.uxlKel .rp{text-align:right;font-weight:bold;white-space:nowrap;}
		.uxlKel .ps{text-align:right;color:#6B7F8F;white-space:nowrap;}
		.uxlTag{display:inline-block;margin-left:5px;padding:0 4px;border:1px solid #E6C65A;border-radius:3px;background:#FFF4C2;color:#7A5D00;font-size:10px;font-weight:bold;vertical-align:1px;}
		.uxlTombolK{padding:2px 8px;border:1px solid #B5C7DA;border-radius:4px;background:#FFFFFF;color:#24506F;font:11px Arial,sans-serif;cursor:pointer;white-space:nowrap;}
		.uxlTombolK:hover{background:#E3EEF9;}
		.uxlLeg{display:flex;flex-wrap:wrap;gap:6px 22px;margin-top:6px;}
		.uxlLeg>span{white-space:nowrap;}
		.uxlLeg i{display:inline-block;width:10px;height:10px;margin-right:5px;border-radius:2px;vertical-align:-1px;}
		.uxlGrafik rect.kolom:hover{fill:#EAF2FB;}
		table.uxlTop{width:100%;border-collapse:collapse;}
		table.uxlTop th{padding:5px 6px;border-bottom:1px solid #D6E1EC;background:#FFFFFF;color:#5A6E80;font-size:11px;font-weight:normal;white-space:nowrap;}
		table.uxlTop td{padding:6px;border-bottom:1px solid #EDF2F7;}
		table.uxlTop tr.klik{cursor:pointer;}
		table.uxlTop tr.klik:hover td{background:#EAF2FB;}
		.uxlRinciTop{padding:6px 0 10px;}
		.uxlRinciTop table{border-collapse:collapse;}
		.uxlRinciTop th,.uxlRinciTop td{padding:3px 6px;border:1px solid #E3EBF2;white-space:nowrap;}
		.uxlRinciTop th{background:#F3F7FB;color:#33475B;font-weight:normal;}
		.uxlRinciTop table.uxlBlok td{text-align:right;}
		.uxlRinciTop table.uxlBlok td:first-child{text-align:left;}
		.uxlKomp{display:flex;height:22px;margin:6px 0 4px;overflow:hidden;border-radius:4px;background:#FFFFFF;}
		.uxlKomp div{height:100%;border-right:2px solid #FFFFFF;}
		.uxlKomp div:last-child{border-right:0;}
		.uxlPanel{margin:0 0 12px;}
		table.uxlTabel tr.uxlA td{background-color:#EEF6FD;}
		table.uxlTabel tr.uxlC td{background-color:#FFFFFF;}
		table.uxlTabel tr[data-id]:hover td{background-color:#FFF688;cursor:pointer;}
		table.uxlTabel .uxlBln{display:none;}
		table.uxlTabel.uxlTampilBln .uxlBln{display:table-cell;}
		.uxlPanah{display:inline-block;width:12px;color:#275370;}
		.uxlLain>details{margin:5px 0;}
		.uxlLain>details>summary{padding:5px;background-color:#D9D9D9;color:#222222;font-weight:bold;cursor:pointer;}
		@media (max-width:1000px){.uxlDua{grid-template-columns:minmax(0,1fr);}}
	</style><div class=uxlEks>";

	# kepala: judul, status, tombol tarik (alatDasbor diisi lihatUpload() di js, di Preview dibiarkan kosong)
	$h .= "<div class=uxlKepala><div><div class=jdl>" . str_replace(' | ', ' &middot; ', uxl_h($judul)) . "</div><div class=redup style='font-size:12px;line-height:18px;'>" . str_replace(' | ', ' &middot; ', uxl_h($info)) . "</div></div><div class=alatDasbor></div></div>";

	# kartu angka utama: Total dan bagiannya, lalu kartu menurut jenis (isi dari uxl_kartu_utama, sama dengan PDF dan Excel)
	list($bagian, $kecil, $intiplasma) = uxl_kartu_utama($d, $baris);
	$isibagian = '';
	foreach ($bagian as $j => $x) {
		$isibagian .= '<div><span class=lbl>' . $j . '</span><b>' . $rp($x) . '</b></div>';
	}
	$kartu = "<div class='kartu total'><div class=lbl>Total Budget " . (int)$d['tahun'] . "</div><div class=nil>Rp " . uxl_n($total) . "</div><div class=uxlBagian style='grid-template-columns:repeat(" . count($bagian) . ",minmax(0,1fr));'>" . $isibagian . '</div>';
	if ($intiplasma != '') {
		$kartu .= "<div class=sub style='margin-top:8px;'>" . str_replace(' | ', ' &middot; ', $intiplasma) . '</div>';
	}
	$kartu .= '</div>';
	foreach ($kecil as $i => $x) {
		$kecil[$i][2] = str_replace(' | ', ' &middot; ', uxl_h($x[2]));
	}
	foreach ($kecil as $x) {
		$kartu .= "<div class=kartu" . ($x[3] != '' ? " title='" . uxl_h($x[3]) . "'" : '') . "><div class=lbl>" . $x[0] . '</div><div class=nil>' . $x[1] . '</div><div class=sub>' . $x[2] . '</div></div>';
	}
	$h .= "<div class=uxlKartu4 style='grid-template-columns:minmax(0,2fr) repeat(" . count($kecil) . ",minmax(0,1fr));'>" . $kartu . '</div>';

	# kiri: batang per kelompok, klik membuka rinciannya. Kanan: grafik per bulan.
	$puncak = count($fase) > 0 ? max(1, max(array_map('abs', $fase))) : 1;
	$kel = '';
	foreach ($semua as $f => $x) {
		if (abs($fase[$f]) < 0.5) {
			continue;
		}
		$id = 'g' . preg_replace('/[^A-Za-z0-9]/', '', $f);
		$kel .= "<div class=uxlKel data-kel=" . $id . " onclick=uxlKelompok(this) title='Klik untuk melihat rincian " . uxl_h($x['nama']) . "'><div class=nm><span class=uxlPanah>&#9656;</span>" . uxl_h($x['nama']) . "</div><div><div class=bt style='width:" . round(abs($fase[$f]) / $puncak * 100, 2) . "%;'></div></div><div class=rp>Rp " . uxl_n($fase[$f]) . '</div><div class=ps>' . $persen($fase[$f]) . '</div></div>';
	}
	$bulan = rrt_bulanan($d);
	$h .= "<div class=uxlDua><div class=kartu><div class=judulK><span>Budget per kelompok</span><span class=redup style='font-size:11px;font-weight:normal;'>klik baris untuk rincian</span></div>" . ($kel != '' ? $kel : '<div class=redup>Belum ada biaya.</div>') . '</div>'
		. "<div class=kartu><div class=judulK><span>Budget per bulan</span><button type=button class=uxlTombolK onclick=uxlTampil(this,'angkaBulan')>Lihat angka</button></div>" . uxl_grafik_bulan($bulan)
		. "<div data-tempat=angkaBulan style='display:none;'>" . uxl_dasbor_bulan('Budget per Bulan', array_map(function ($j, $x) {
			return array($j, 'Rp', $x, 0, $j == 'Total');
		}, array_keys($bulan), array_values($bulan))) . '</div></div></div>' . $sisip;

	# rincian per kelompok, tersembunyi sampai kelompoknya diklik
	$h .= uxl_panel_kelompok($semua, $fase, $jumlahkomp, $komponen, $nol);

	# 5 kegiatan terbesar (unit tanpa kegiatan: 5 akun terbesar), klik untuk sebaran per bulan dan per blok
	$h .= uxl_top_kegiatan($d, $semua, $total, $nol, $usulan);

	# komposisi jenis biaya untuk Rincian lain
	$komp = '';
	$jumlahkomp = array_filter($jumlahkomp, function ($x) {
		return abs($x) >= 0.5;
	});
	$tanpacapex = array_sum($jumlahkomp);
	if ($tanpacapex > 0) {
		$warna = array('TK' => '#275370', 'MAT' => '#257DE0', 'VRA' => '#8DBDEB', 'KONTRAK' => '#F47230', 'LAIN' => '#A6A6A6');
		$batang = $leg = '';
		foreach ($jumlahkomp as $k => $x) {
			$p = uxl_n($x / $tanpacapex * 100, 1) . '%';
			$batang .= "<div style='width:" . round($x / $tanpacapex * 100, 3) . "%;background-color:" . $warna[$k] . ";' title='" . $komponen[$k] . ': Rp ' . uxl_n($x) . ' (' . $p . ")'></div>";
			$leg .= "<span><i style='background-color:" . $warna[$k] . ";'></i>" . $komponen[$k] . ' <b>' . $p . "</b> &middot; Rp " . uxl_n($x) . '</span>';
		}
		$komp = "<div style='padding:6px 4px;'><div class=uxlKomp>" . $batang . '</div><div class=uxlLeg>' . $leg . '</div>'
			. ($jenis == 'KEBUN' ? "<div class=redup style='margin-top:4px;'>Tanpa Capex. Budget kendaraan sudah dibebankan ke kegiatan lewat kolom VRA, jadi tidak dihitung dua kali.</div>" : "<div class=redup style='margin-top:4px;'>Tanpa Capex.</div>") . '</div>';
	}
	return array($h, $komp);
}

# grafik batang bertumpuk per bulan: Biaya (bawah) dan Capex (atas), angka lengkap muncul di tooltip
function uxl_grafik_bulan($bulan)
{
	$seri = array('Biaya (tanpa Capex)' => '#257DE0', 'Capex' => '#F47230');
	$nama = array('Biaya (tanpa Capex)' => 'Biaya', 'Capex' => 'Capex');
	$nb = array_map('ucfirst', uxl_bulan());
	$maks = max(1, max($bulan['Total']));
	$langkah = pow(10, floor(log10($maks / 4)));
	foreach (array(1, 2, 5, 10) as $kali) {
		if ($maks / ($langkah * $kali) <= 5) {
			$langkah *= $kali;
			break;
		}
	}
	$puncak = ceil($maks / $langkah) * $langkah;
	$lebar = 620;
	$tinggi = 240;
	$kiri = 92;
	$bawah = 24;
	$atas = 10;
	$y = function ($v) use ($puncak, $tinggi, $bawah, $atas) {
		return round($atas + ($tinggi - $atas - $bawah) * (1 - $v / $puncak), 2);
	};
	$svg = "<svg class=uxlGrafik viewBox='0 0 " . $lebar . ' ' . $tinggi . "' width=100% style='display:block;'>";
	for ($g = 0; $g <= $puncak + 0.5; $g += $langkah) {
		$svg .= "<line x1=" . $kiri . " x2=" . $lebar . " y1=" . $y($g) . " y2=" . $y($g) . " stroke='#EDF2F7'/><text x=" . ($kiri - 6) . " y=" . ($y($g) + 4) . " font-size=10 text-anchor=end fill='#6B7F8F'>" . uxl_n($g) . '</text>';
	}
	$kolom = ($lebar - $kiri) / 12;
	$bw = round($kolom * 0.6, 2);
	foreach ($nb as $i => $b) {
		$x = round($kiri + $i * $kolom + ($kolom - $bw) / 2, 2);
		$judul = $b;
		$isi = '';
		$dasar = 0;
		foreach ($seri as $s => $w) {
			$v = $bulan[$s][$i];
			$judul .= "\n" . $nama[$s] . ': Rp ' . uxl_n($v);
			if ($v > 0) {
				$isi .= "<rect x=" . $x . " y=" . $y($dasar + $v) . " width=" . $bw . " height=" . max(0, round($y($dasar) - $y($dasar + $v) - ($dasar > 0 ? 2 : 0), 2)) . " fill='" . $w . "' pointer-events='none'/>";
			}
			$dasar += $v;
		}
		$judul .= "\nTotal: Rp " . uxl_n($dasar);
		# kolom transparan di belakang batang untuk tooltip
		$svg .= "<rect class=kolom x=" . round($kiri + $i * $kolom, 2) . " y=" . $atas . " width=" . round($kolom, 2) . " height=" . ($tinggi - $atas - $bawah) . " fill='transparent'><title>" . uxl_h($judul) . "</title></rect>" . $isi
			. "<text x=" . round($x + $bw / 2, 2) . " y=" . ($tinggi - 8) . " font-size=10 text-anchor=middle fill='#33475B'>" . $b . '</text>';
	}
	$svg .= "<line x1=" . $kiri . " x2=" . $lebar . " y1=" . $y(0) . " y2=" . $y(0) . " stroke='#9DB3C6'/></svg>";
	$leg = '';
	foreach ($seri as $s => $w) {
		if (array_sum($bulan[$s]) != 0) {
			$leg .= "<span><i style='background-color:" . $w . ";'></i>" . $nama[$s] . ' Rp ' . uxl_n(array_sum($bulan[$s])) . '</span>';
		}
	}
	return $svg . "<div class=uxlLeg>" . $leg . "<span class=redup>arahkan kursor ke batang untuk angka per bulan</span></div>";
}

# rincian satu kelompok per akun lalu kegiatan, satu panel per kelompok, dibuka uxlKelompok() di js
function uxl_panel_kelompok($semua, $fase, $jumlahkomp, $komponen, $nol)
{
	$pakai = $komponen;
	if (abs(isset($jumlahkomp['LAIN']) ? $jumlahkomp['LAIN'] : 0) < 0.5) {
		unset($pakai['LAIN']);
	}
	$pembagi = uxl_pembagi();
	$bln = '';
	foreach (uxl_bulan() as $x) {
		$bln .= '<th align=center class=uxlBln>' . ucfirst($x) . '</th>';
	}
	$h = '';
	foreach ($semua as $f => $x) {
		if (abs($fase[$f]) < 0.5) {
			continue;
		}
		$id = 'g' . preg_replace('/[^A-Za-z0-9]/', '', $f);
		$capex = $f == 'CAPEX';
		$akhir = end($x['baris']);
		$h .= "<div class='kartu uxlPanel' data-panel=" . $id . " style='display:none;'><div class=judulK><span>Rincian " . uxl_h($x['nama']) . ' &middot; Rp ' . uxl_n($fase[$f]) . (empty($akhir['rpha']) ? '' : ' &middot; Rp ' . uxl_n($akhir['rpha']) . ' per Ha') . "</span><span style='display:flex;gap:10px;align-items:center;font-weight:normal;font-size:11px;'>"
			. "<label style='white-space:nowrap;color:#33475B;'><input type=checkbox onclick=uxlBulan(this) style='vertical-align:-2px;'> kolom per bulan</label><button type=button class=uxlTombolK onclick=uxlKelompok(this)>Tutup</button></span></div>"
			. "<div style='overflow:auto;max-height:520px;'><table class=uxlTabel cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th align=center>No. Akun</th><th align=center>Kode</th><th align=left>" . ($capex ? 'Nama Akun / Barang' : 'Nama Akun / Kegiatan') . "</th><th align=center>Total (Rp)</th><th align=center>%</th><th align=center title='" . $pembagi . "'>Rp/Ha</th>";
		foreach ($pakai as $j) {
			$h .= '<th align=center>' . $j . '</th>';
		}
		$h .= '<th align=center>Fisik</th><th align=center>Satuan</th><th align=center>Rp/Satuan</th>' . $bln . '</tr></thead><tbody>';
		$kolomkomp = function ($b) use ($pakai, $nol, $capex) {
			$isi = '';
			foreach ($pakai as $k => $j) {
				$isi .= '<td align=right nowrap>' . ($capex ? '' : $nol(isset($b[6][$k]) ? $b[6][$k] : 0)) . '</td>';
			}
			return $isi;
		};
		$kolombln = function ($b) use ($nol) {
			$isi = '';
			foreach ($b['bulan'] as $y) {
				$isi .= '<td align=right nowrap class=uxlBln>' . $nol($y) . '</td>';
			}
			return $isi;
		};
		$no = 0;
		$induk = $id;
		foreach ($x['baris'] as $ke => $b) {
			if ($b[0] == 'total') {
				continue;
			}
			$baru = rrt_baru($b[2]);
			$teks = uxl_h($baru ? substr($b[2], 7) : $b[2]) . ($baru ? '<span class=uxlTag>BARU</span>' : '');
			$nilai = rrt_total_baris($b);
			$isi = '<td align=right nowrap>' . $nol($nilai) . '</td><td align=right nowrap class=redup>' . ($fase[$f] != 0 ? uxl_n($nilai / $fase[$f] * 100, 1) . '%' : '-') . '</td><td align=right nowrap>' . $nol($b['rpha']) . '</td>' . $kolomkomp($b);
			if ($b[0] == 'jumlah') {
				$no++;
				$induk = $id . '_' . $no;
				$punyaanak = isset($x['baris'][$ke + 1]) && $x['baris'][$ke + 1][0] == 'biasa';
				$h .= "<tr class='rowcontent uxlA' data-id=" . $induk . ($punyaanak ? ' onclick=uxlBuka(this)' : '') . "><td nowrap><span class=uxlPanah>" . ($punyaanak ? '&#9656;' : '') . '</span>' . uxl_h($b[1]) . '</td><td></td><td nowrap><b>' . $teks . '</b></td>' . $isi . '<td></td><td></td><td></td>' . $kolombln($b) . '</tr>';
			} else {
				$h .= "<tr class='rowcontent uxlC' data-induk=" . $induk . " style='display:none;'><td></td><td nowrap>" . uxl_h($b[1]) . "</td><td nowrap style='padding-left:14px;'>" . $teks . '</td>' . $isi
					. '<td align=right nowrap>' . ($b['fisik'] === null ? '' : $nol($b['fisik'], 2)) . '</td><td align=center>' . uxl_h($b[3]) . '</td><td align=right nowrap>' . ($b['rpsat'] === null ? '' : $nol($b['rpsat'])) . '</td>' . $kolombln($b) . '</tr>';
			}
		}
		$h .= "<tr class=rowcontent style='font-weight:bold;background-color:#D9D9D9;'><td colspan=3>TOTAL " . uxl_h(strtoupper($x['nama'])) . '</td><td align=right nowrap>' . uxl_n($fase[$f]) . '</td><td align=right>100%</td><td align=right nowrap>' . $nol($akhir['rpha']) . '</td>' . $kolomkomp($akhir) . '<td></td><td></td><td></td>' . $kolombln($akhir) . '</tr>';
		$h .= "</tbody></table></div><div class=redup style='font-size:11px;margin-top:6px;'>Klik baris akun untuk membuka kegiatannya. " . $pembagi . ($capex ? '' : ' Kolom TK, Material, VRA, Kontrak adalah pecahan Total.') . '</div></div>';
	}
	return $h;
}

# 5 kegiatan terbesar dan baris kode baru. Unit tanpa kegiatan (HO, RO) memakai 5 akun terbesar.
function uxl_top_kegiatan($d, $semua, $total, $nol, $usulan)
{
	list($pakaiakun, $calon) = uxl_top_calon($semua);
	$h = "<div class=kartu style='margin:0 0 12px;'><div class=judulK><span>" . ($pakaiakun ? '5 akun terbesar' : '5 kegiatan terbesar') . "</span><span class=redup style='font-size:11px;font-weight:normal;'>klik baris untuk sebaran per bulan" . ($pakaiakun ? '' : ' dan per blok') . '</span></div>';
	if (count($calon) == 0) {
		$h .= '<div class=redup>Belum ada biaya.</div>';
	} else {
		$h .= "<table class=uxlTop><thead><tr><th align=left style='width:110px;'>Kode</th><th align=left>" . ($pakaiakun ? 'Nama Akun' : 'Nama Kegiatan') . "</th><th align=left>Kelompok</th><th align=right>Total (Rp)</th><th align=right style='width:90px;'>% dari total</th></tr></thead><tbody>";
		$fasenama = rrt_fase();
		$blnnama = array_map('ucfirst', uxl_bulan());
		foreach ($calon as $c) {
			list($f, $b) = $c;
			$nilai = rrt_total_baris($b);
			$baru = rrt_baru($b[2]);
			$h .= "<tr class=klik onclick=uxlTopBuka(this)><td nowrap>" . uxl_h($b[1]) . '</td><td>' . uxl_h($baru ? substr($b[2], 7) : $b[2]) . ($baru ? '<span class=uxlTag>BARU</span>' : '') . '</td><td nowrap class=redup>' . uxl_h(isset($fasenama[$f]) ? $fasenama[$f] : $f) . '</td><td align=right nowrap><b>' . uxl_n($nilai) . '</b></td><td align=right nowrap class=redup>' . ($total != 0 ? uxl_n($nilai / $total * 100, 1) . '%' : '-') . '</td></tr>';
			# sebaran per bulan, dan per blok untuk kegiatan kebun
			$rinci = '<table><tr><th>Bulan</th>';
			foreach ($blnnama as $j) {
				$rinci .= '<th>' . $j . '</th>';
			}
			$rinci .= '<th>Setahun</th></tr><tr><td>Rp</td>';
			foreach ($b['bulan'] as $y) {
				$rinci .= '<td align=right>' . $nol($y) . '</td>';
			}
			$rinci .= '<td align=right><b>' . $nol(array_sum($b['bulan'])) . '</b></td></tr></table>';
			if (!$pakaiakun and in_array($f, array('PNN', 'TM', 'TBM', 'TB', 'BBT'), true)) {
				$rinci .= uxl_top_blok($d, $b);
			}
			$h .= "<tr style='display:none;'><td colspan=5><div class=uxlRinciTop style='overflow:auto;'>" . $rinci . '</div></td></tr>';
		}
		$h .= '</tbody></table>';
	}
	# kode yang belum ada di sistem, hitungannya sama dengan kotak Pengajuan Baru
	if (count($usulan) > 0) {
		list($jml, $rp, $jenisbaru) = uxl_baru_ringkas($usulan);
		$perjenis = array();
		foreach ($jenisbaru as $j => $x) {
			$perjenis[] = $j . ' ' . uxl_n($x[0]) . ' (Rp ' . uxl_n($x[1]) . ')';
		}
		$h .= "<div class=redup style='margin-top:10px;font-size:11px;'><span class=uxlTag style='margin:0 6px 0 0;'>BARU</span>" . uxl_n($jml) . ' kode belum ada di sistem (Rp ' . uxl_n($rp) . ") &middot; <a href='javascript:void(0)' onclick=uxlTampil(this,'daftarBaru')>lihat daftar</a></div>"
			. "<div data-tempat=daftarBaru style='display:none;margin-top:6px;'><div class=redup style='font-size:11px;margin-bottom:4px;'>" . implode(' &middot; ', $perjenis) . '</div>' . uxl_usulan_html($usulan) . '</div>';
	}
	return $h . '</div>';
}

# sebaran satu kegiatan per blok dan per bulan (blok terbesar dulu)
function uxl_top_blok($d, $b)
{
	list($syarat, $isi) = rrt_syarat_budget($d);
	$rp = array();
	for ($i = 1; $i <= 12; $i++) {
		$rp[] = sprintf('sum(s.rp%02d) m%02d', $i, $i);
	}
	$data = rrt_ambil("select b.kodeorg blok, sum(b.rupiah) rp, " . implode(',', $rp) . " from bgt_budget b left join bgt_distribusi s on s.kunci=b.kunci where " . $syarat . " and b.kodebudget<>'UMUM' and " . rrt_sql_kegiatan($d) . "=? and ifnull(b.noakun,'')=?
		group by b.kodeorg order by rp desc", array_merge($isi, array((string)$b[1], (string)$b['akun'])));
	if (count($data) == 0) {
		return '';
	}
	$h = "<div style='margin-top:8px;max-height:260px;overflow:auto;'><table class=uxlBlok><tr><th>Blok</th><th>Total (Rp)</th>";
	foreach (uxl_bulan() as $j) {
		$h .= '<th>' . ucfirst($j) . '</th>';
	}
	$h .= '</tr>';
	foreach ($data as $bar) {
		# tag penutup sel dihilangkan supaya kiriman tetap kecil (kegiatan besar bisa ratusan blok), rata kanan dari css
		$h .= '<tr><td>' . uxl_h($bar['blok']) . '<td><b>' . uxl_n($bar['rp']) . '</b>';
		for ($i = 1; $i <= 12; $i++) {
			$x = (float)$bar[sprintf('m%02d', $i)];
			$h .= '<td>' . (abs($x) < 0.005 ? '-' : uxl_n($x));
		}
	}
	return $h . '</table></div><div class=redup style=\'font-size:11px;margin-top:4px;\'>' . uxl_n(count($data)) . ' blok/lokasi.</div>';
}

# $ubah: baris Rincian diberi ikon ubah dan hapus. $satu: data tersimpan satu unit, tombol riwayatnya tampil.
# $hasil: tab Hasil di Rincian unit, ditambah grafik produksi per bulan di bawah grafik biaya
function uxl_dasbor($tahun, $jenis, $unit, $syarat, $catatan, $ubah = false, $satu = false, $hasil = false)
{
	$d = rrt_data($tahun, $jenis, $unit, false, '', array('tanpaaktual' => true, 'lengkap' => true, 'syarat' => $syarat));
	$baris = rrt_ringkasan($d);

	# judul dan status sama dengan halaman 1 PDF
	$judul = uxl_judul_lihat($d);
	$info = uxl_info_status($tahun, $unit, $syarat);
	$h = '';
	foreach ($catatan as $x) {
		$h .= "<div style='padding:6px;margin:5px 0;background-color:#FCF3CF;color:#7D6608;'>" . uxl_h($x) . '</div>';
	}
	$sisip = '';
	$produksi = $hasil ? rrt_produksi($d) : array();
	if (count($produksi) > 0) {
		# Pabrik: baris pertama TBS olah. Kebun: baris terakhir total semua divisi. Digambar gambarGrafik() di js (Chart.js).
		$p = $jenis == 'PABRIK' ? $produksi[0] : $produksi[count($produksi) - 1];
		$isi = array();
		foreach ($p[2] as $y) {
			$isi[] = round($y, 2);
		}
		$sisip = "<div class=kartu style='margin:0 0 12px;'><div class=judulK><span>" . ($jenis == 'PABRIK' ? 'TBS olah per bulan (Ton)' : 'Produksi TBS per bulan (Ton)') . "</span><span class=redup style='font-size:11px;font-weight:normal;'>setahun " . uxl_n(array_sum($p[2]), 2) . " ton &middot; per divisi ada di Rincian lain</span></div>"
			. "<div style='position:relative;height:220px;'><canvas data-grafik='" . uxl_h(json_encode(array('bulan' => array_map('ucfirst', uxl_bulan()), 'satuan' => 'Ton', 'isi' => $isi))) . "'></canvas></div></div>";
	}
	list($utama, $komp) = uxl_dasbor_utama($d, $baris, uxl_usulan_data($d), $judul, $info, $sisip);
	$h .= $utama;

	# tampilan lama tetap ada, dibuka bila perlu
	$lain = array();
	if ($komp != '') {
		$lain['Komposisi jenis biaya (Tenaga Kerja, Material, VRA, Kontrak)'] = $komp;
	}
	$lain['Rincian lengkap per kegiatan dan akun (dengan kolom per unit dan per bulan)'] = uxl_dasbor_rincian($d, $ubah, $satu);
	$tabel = array();
	foreach (rrt_produksi($d) as $x) {
		$tabel[] = array($x[0], $x[1], $x[2], 2, $x[3]);
	}
	if (count($tabel) > 0) {
		$lain[$jenis == 'PABRIK' ? 'Produksi olah per bulan' : 'Produksi TBS per divisi per bulan'] = uxl_dasbor_bulan($jenis == 'PABRIK' ? 'Produksi Olah per Bulan' : 'Produksi TBS per Divisi per Bulan', $tabel);
	}

	if ($jenis == 'KEBUN' or $jenis == 'PABRIK') {
		$isi = array();
		foreach (rrt_barang($d) as $x) {
			$isi[] = array($x['kodebarang'], $x['nama'], uxl_n($x['jumlah'], 2), $x['satuan'], uxl_n($x['rp']));
		}
		$lain['Material per barang (' . uxl_n(count($isi)) . ')'] = uxl_dasbor_rinci('Material per Barang', array('Kode Barang', 'Nama Barang', 'Jumlah', 'Satuan', 'Rupiah'), $isi, 'Material di Biaya Umum tidak termasuk karena dibudgetkan per akun.');
		$isi = array();
		foreach (rrt_kendaraan($d) as $x) {
			$ada = $x['kodevhc'] != '';
			$isi[] = array($ada ? $x['kodevhc'] : '-', $ada ? $x['nama'] : 'Belum dirinci per kendaraan', $ada ? uxl_n($x['jumlah'], 2) : '', $ada ? $x['satuan'] : '', uxl_n($x['rp']));
		}
		$lain['VRA per kendaraan / alat (' . uxl_n(count($isi)) . ')'] = uxl_dasbor_rinci('VRA per Kendaraan / Alat', array('Kode', 'Kendaraan / Alat', 'Jam (HM/KM)', 'Satuan', 'Rupiah'), $isi, 'VRA di Biaya Umum tidak termasuk karena dibudgetkan per akun.');
		$lain['Budget VRA per jenis dan per kendaraan'] = rrt_html_vra($d, ''); # tombol ganti kode ada di Rincian unit, lihat uxl_rincian_unit()
	}
	$lain['Rangkuman (format sheet Rangkuman di Excel)'] = uxl_rangkuman_html($d, $baris);
	$h .= "<div class='kartu uxlLain'><div class=judulK><span>Rincian lain</span><span class=redup style='font-size:11px;font-weight:normal;'>klik judul untuk membuka</span></div>";
	foreach ($lain as $j => $x) {
		if ($x != '') {
			$h .= '<details><summary>' . uxl_h($j) . '</summary>' . $x . '</details>';
		}
	}
	# penutup div.uxlEks yang dibuka di uxl_dasbor_utama()
	return $h . '</div></div>';
}

/*
 * Panel Kode BARU di Rincian unit: semua kode sementara unit itu dalam satu tabel supaya bisa diganti sekaligus.
 * Kegiatan (newreq), akun Biaya Umum (newreq/Conserv), Capex tanpa kode barang atau kode request, kendaraan NEW.
 * Pilihan kode asli diambil dari fungsi form ganti yang sudah ada; penyimpanannya tetap satu per satu lewat ubahhitung/ubahsimpan
 * yang sama, jadi aturan tutup budget dan riwayatnya tidak berubah. Material pengajuan baru diganti lewat form kegiatannya.
 * saran = kode asli yang namanya paling mirip (kegiatan: akun yang sama dulu).
 */
function uxl_kode_baru($tahun, $jenis, $unit)
{
	$p = array('tahun' => (int)$tahun, 'unit' => (string)$unit, 'jenis' => $jenis, 'aksi' => 'UBAH', 'fase' => '');
	$hasil = array('daftar' => array(), 'kegiatan' => array(), 'akun' => array(), 'vhc' => array());
	$mirip = function ($nama, $pilihan, $kolom, $dulu = null) {
		$nilai = array();
		$nama = strtoupper(trim((string)$nama));
		foreach ($pilihan as $i => $x) {
			similar_text($nama, strtoupper($x[$kolom]), $persen);
			$nilai[$i] = ($dulu !== null && $dulu($x) ? 1000 : 0) + $persen;
		}
		arsort($nilai);
		$saran = array();
		foreach (array_slice(array_keys($nilai), 0, 8) as $i) {
			$saran[] = (string)$pilihan[$i][0];
		}
		return $saran;
	};
	$tambah = function ($jenisbaru, $judul, $kode, $nama, $rp, $info, $pilih, $saran, $salah) use (&$hasil) {
		$hasil['daftar'][] = array('jenis' => $jenisbaru, 'judul' => $judul, 'kode' => (string)$kode, 'nama' => (string)$nama, 'rp' => round((float)$rp, 2), 'info' => $info, 'pilih' => $pilih, 'saran' => $saran, 'salah' => $salah);
	};
	$usulan = uxl_usulan_data(array('tahun' => (int)$tahun, 'unit' => array($unit)));
	foreach (isset($usulan['Kegiatan']) ? $usulan['Kegiatan'] : array() as $x) {
		try {
			$f = uxl_req_form($p + array('bagian' => 'REQ', 'kode' => $x[0]));
			if (count($hasil['kegiatan']) == 0) {
				foreach ($f['kegiatan'] as $k) {
					$hasil['kegiatan'][] = array($k[0], $k[0] . ' - ' . $k[1] . ' (akun ' . $k[2] . ', ' . $k[3] . ')');
				}
			}
			$tambah('REQ', 'Kegiatan', $x[0], $x[1], $x[3], 'fase ' . $f['fase'] . ', akun ' . $f['akun'], 'kegiatan', $mirip($f['nama'], $f['kegiatan'], 1, function ($k) use ($f) {
				return $k[2] == $f['akun'];
			}), '');
		} catch (UxlException $e) {
			$tambah('REQ', 'Kegiatan', $x[0], $x[1], $x[3], '', '', array(), $e->getMessage());
		}
	}
	# daftar pilihan dipakai semua baris: urut kode (urutan "akun sama dulu" dari form ganti hanya berlaku untuk baris pertama)
	sort($hasil['kegiatan']);
	foreach (isset($usulan['Akun']) ? $usulan['Akun'] : array() as $x) {
		if (!uxl_akun_baru_sah($x[0])) {
			continue;
		}
		try {
			$f = uxl_reqakun_form($p + array('bagian' => 'REQAKUN', 'kode' => $x[0]));
			if (count($hasil['akun']) == 0) {
				foreach ($f['akun'] as $k) {
					$hasil['akun'][] = array($k[0], $k[0] . ' - ' . $k[1]);
				}
			}
			$tambah('REQAKUN', 'Akun', $x[0], $x[1], $x[3], 'Biaya Umum', 'akun', $mirip($f['nama'], $f['akun'], 1), '');
		} catch (UxlException $e) {
			$tambah('REQAKUN', 'Akun', $x[0], $x[1], $x[3], '', '', array(), $e->getMessage());
		}
	}
	# capex: kunci barisnya dipakai form ubah Capex, barang asli dicari lewat ubahbarang
	foreach (uxl_ambil("select kunci, ifnull(kodebarang,'') as kode, keterangan, hargatotal from bgt_kapital where tahunbudget=? and kodeunit=? and keterangan2=? and pta='BGT'
		and (ifnull(kodebarang,'')='' or kodebarang like 'newreq%' or kodebarang like 'conserv%') order by hargatotal desc", array($p['tahun'], $unit, UXL_TANDA)) as $bar) {
		$ket = explode('|', rrt_utf($bar['keterangan']));
		$tambah('CAPEX', 'Capex', $bar['kunci'], trim($ket[0]), $bar['hargatotal'], $bar['kode'] == '' ? 'tanpa kode barang' : 'kode ' . $bar['kode'], 'barang', array(), '');
	}
	foreach (isset($usulan['Kendaraan']) ? $usulan['Kendaraan'] : array() as $x) {
		try {
			$f = uxl_ganti_form($p + array('bagian' => 'VRA', 'kode' => $x[0]));
			if (count($hasil['vhc']) == 0) {
				foreach ($f['vhc'] as $k) {
					$hasil['vhc'][] = array($k[0], $k[0] . ' - ' . $k[1]);
				}
			}
			$tambah('VRA', 'Kendaraan', $x[0], $f['nama'] != '' ? $f['nama'] : $x[1], $f['total'], $f['jenis'] . ', ' . uxl_n($f['hm'], 2) . ' HM/KM', 'vhc', $mirip($f['nama'], $f['vhc'], 1), count($f['vhc']) == 0 ? 'Tidak ada kendaraan aktif unit ini yang belum punya budget. Daftarkan dulu di master kendaraan.' : '');
		} catch (UxlException $e) {
			$tambah('VRA', 'Kendaraan', $x[0], $x[1], $x[3], '', '', array(), $e->getMessage());
		}
	}
	return $hasil;
}

# tombol tambah baris di Rincian unit
function uxl_tombol_tambah($jenis)
{
	$h = '';
	foreach (($jenis == 'KEBUN' ? array('KEGIATAN' => 'Tambah Kegiatan') : array()) + array('UMUM' => 'Tambah Biaya Umum', 'CAPEX' => 'Tambah Capex') as $k => $x) {
		$h .= "<button class=mybutton onclick=\"ubahBaris('" . $k . "','','TAMBAH')\">" . $x . '</button> ';
	}
	if ($jenis == 'KEBUN') {
		$h .= '<button class=mybutton onclick=bukaAreal(0)>Areal</button> ';
	}
	return $h . "<button class=mybutton onclick=bukaKodeBaru() title='Ganti kode sementara (kegiatan, akun, Capex, kendaraan pengajuan baru) ke kode asli sekaligus'>Kode BARU</button> ";
}

# data dashboard satu unit yang tersimpan
function uxl_data_unit($tahun, $jenis, $unit)
{
	return rrt_data($tahun, $jenis, array($unit), false, '', array('tanpaaktual' => true, 'lengkap' => true, 'syarat' => uxl_syarat_dasbor()));
}

/*
 * Rincian satu unit di halaman, tiga tab: Input (tambah, ubah, hapus baris), Hasil (dashboard), Informasi (data pendukung).
 * Yang dikirim di sini kepala dan tab Input. Hasil dan Informasi diminta js saat tabnya dibuka, lihat uxl_rincian_tab().
 * Unit yang masih kosong bisa mulai dari sini.
 */
function uxl_rincian_unit($tahun, $jenis, $unit)
{
	if ($jenis == 'PABRIK') {
		throw new UxlException('Budget Pabrik hanya bisa diisi dan diubah lewat Upload Excel.');
	}
	$daftar = uxl_jenis();
	$tutup = uxl_sudah_tutup($tahun, array($unit));
	$ubah = count($tutup) == 0;
	list($total, , $jml) = uxl_ubah_total(array('tahun' => $tahun, 'unit' => $unit));
	$h = "<div style='display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px;padding-bottom:8px;'>
		<div><div style='font-size:18px;font-weight:bold;line-height:24px;'>RINCIAN BUDGET " . strtoupper($daftar[$jenis]['nama']) . ' ' . $tahun . "</div><div style='font-size:14px;line-height:20px;'>Unit " . uxl_h($unit) . ' &middot; ' . ($ubah ? 'Terbuka' : 'Ditutup') . ' &middot; Total Rp ' . uxl_n($total) . "</div></div>
		<div><button class=mybutton onclick=daftarUpload()>Kembali ke Daftar</button></div></div>";
	if (!$ubah) {
		$h .= "<div style='padding:6px;margin:0 0 8px;background-color:#FCF3CF;color:#7D6608;'>Budget unit ini sudah ditutup (" . uxl_h(implode(', ', $tutup)) . '), jadi barisnya tidak bisa ditambah, diubah, atau dihapus.' . ($jenis == 'KEBUN' ? ' Kode sementara kendaraan yang belum dibeli tetap bisa diganti ke kode asli di tab Informasi.' : '') . '</div>';
	}

	$isi = '';
	$lama = array();
	if ($jenis == 'KEBUN' and $jml > 0) {
		list(, $lama) = uxl_fase_lama($tahun, $unit);
	}
	if (count($lama) > 0) {
		$isi .= "<div style='padding:6px;margin:0 0 8px;background-color:#FCF3CF;color:#7D6608;'>" . count($lama) . ' kegiatan (Rp ' . uxl_n(array_sum(array_column($lama, 'rp'))) . ") masih di fase lama karena status bloknya di Areal sudah berubah. <a href='javascript:void(0)' onclick=\"pilihTab('INFO')\">Lihat di tab Informasi</a></div>";
	}
	if ($ubah) {
		$isi .= "<div style='margin:0 0 8px;'>" . uxl_tombol_tambah($jenis) . '</div>';
	}
	$isi .= '<div class=tempatForm></div>';
	if ($jml == 0) {
		$isi .= '<p style=\'margin:4px 0 8px;\'>Belum ada budget ' . $tahun . ' unit ' . uxl_h($unit) . '.' . ($ubah ? ' Isi satu per satu lewat tombol di atas, atau pakai Upload Excel untuk sekaligus.'
			. ($jenis == 'KEBUN' ? ' Kegiatan Kebun baru bisa diisi setelah Areal diisi (tombol Areal), karena biayanya dibagi ke blok menurut luas.' : '') : '') . '</p>';
	} else {
		$isi .= uxl_dasbor_rincian(uxl_data_unit($tahun, $jenis, $unit), $ubah, true, true);
	}

	$tab = array('INPUT' => 'Input', 'HASIL' => 'Hasil', 'INFO' => 'Informasi');
	$h .= '<table border=0 cellspacing=2 cellpadding=3><tr class=tab>';
	foreach ($tab as $k => $x) {
		$h .= '<td data-tab=' . $k . " onclick=\"pilihTab('" . $k . "')\" style='width:" . (($k == 'INFO' and count($lama) > 0) ? 130 : 100) . "px;text-align:center;'>" . $x . (($k == 'INFO' and count($lama) > 0) ? " <span style='display:inline-block;min-width:14px;padding:0 4px;border-radius:8px;background-color:#C0392B;color:#FFFFFF;font-weight:bold;' title='Kegiatan yang masih di fase lama'>" . count($lama) . '</span>' : '') . '</td>';
	}
	$h .= '</tr></table>';
	foreach ($tab as $k => $x) {
		$h .= '<div data-panel=' . $k . " style='display:none;border:1px solid #1E5896;border-radius:0 4px 4px 4px;padding:10px;min-width:0;'>" . ($k == 'INPUT' ? $isi : '<div class=tempatForm></div><div class=isiTab></div>') . '</div>';
	}
	return $h;
}

# isi tab Hasil atau Informasi di Rincian unit
function uxl_rincian_tab($tahun, $jenis, $unit, $tab)
{
	if ($jenis == 'PABRIK' or !in_array($tab, array('HASIL', 'INFO'), true)) {
		throw new UxlException('Tab tidak dikenal.');
	}
	list(, , $jml) = uxl_ubah_total(array('tahun' => $tahun, 'unit' => $unit));
	if ($tab == 'HASIL') {
		if ($jml == 0) {
			return "<p style='margin:4px 0;'>Belum ada budget " . $tahun . ' unit ' . uxl_h($unit) . '. Isi dulu di tab Input.</p>';
		}
		# sama dengan Lihat (gaya ringkasan eksekutif), ditambah grafik produksi; Rangkuman ada di Rincian lain
		$syarat = uxl_syarat_dasbor();
		return uxl_dasbor($tahun, $jenis, array($unit), $syarat, uxl_catatan_dasbor($tahun, $jenis, array($unit), $syarat), false, false, true);
	}
	$d = $jml > 0 ? uxl_data_unit($tahun, $jenis, $unit) : null;

	$h = '';
	if ($d !== null and $jenis == 'KEBUN') {
		$h .= uxl_fase_html_info(uxl_fase_lama($tahun, $unit), $tahun, count(uxl_sudah_tutup($tahun, array($unit))) == 0);
	}
	if ($d !== null) {
		$h .= uxl_usulan_baru($d, count(uxl_sudah_tutup($tahun, array($unit))) == 0 ? 'semua' : 'kendaraan');
		if ($jenis == 'KEBUN') {
			$h .= rrt_html_vra($d, UXL_POLA_BARU); # ganti kode boleh walau budgetnya sudah ditutup
		}
	}
	if ($jenis == 'KEBUN') {
		$h .= uxl_info_areal($tahun, $unit);
		$tabel = array();
		foreach ($d === null ? array() : rrt_produksi($d) as $x) {
			$tabel[] = array($x[0], $x[1], $x[2], 2, $x[3]);
		}
		if (count($tabel) > 0) {
			$h .= uxl_dasbor_bulan('Produksi TBS per Divisi per Bulan', $tabel);
		}
	}
	try {
		$riwayat = uxl_ubah_riwayat($tahun, $unit);
	} catch (UxlException $e) {
		$riwayat = uxl_h($e->getMessage());
	}
	return $h . "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Riwayat Perubahan</b></legend><div style='overflow:auto;max-height:420px;'>" . $riwayat . '</div></fieldset>';
}

# areal tersimpan per status tanaman
function uxl_info_areal($tahun, $unit)
{
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Areal</b></legend>";
	$areal = uxl_areal_ringkas(uxl_areal_milik($tahun, $unit));
	if (count($areal) == 0) {
		return $h . 'Belum ada Areal. Isi lewat tombol Areal di tab Input.</fieldset>';
	}
	$h .= "<table class=sortable cellspacing=1 cellpadding=4 border=0 style='min-width:420px;'><thead><tr class=rowheader><th align=center>Status</th><th align=center>Jumlah Blok</th><th align=center>Ha</th><th align=center>Pokok</th></tr></thead><tbody>";
	foreach (array('TM' => 'TM', 'TBM' => 'TBM', 'TB' => 'Rencana TB') as $k => $nama) {
		if (isset($areal[$k])) {
			$x = $areal[$k];
			$h .= '<tr class=rowcontent><td>' . $nama . '</td><td align=right>' . uxl_n($x['blok']) . '</td><td align=right>' . uxl_n($x['ha'], 2) . '</td><td align=right>' . uxl_n($x['pokok']) . '</td></tr>';
		}
	}
	return $h . '</tbody></table></fieldset>';
}

# rincian per akun dan kegiatan, satu lipatan per fase. Yang pertama langsung terbuka.
# $halaman: Rincian unit di halaman. Di Lihat (pop up) baris tidak bisa diubah.
function uxl_dasbor_rincian($d, $ubah = false, $satu = false, $halaman = false)
{
	$semua = rrt_rincian_lengkap($d);
	if (count($semua) == 0) {
		return '';
	}
	$kolom = array_keys($d['kolom'] + $d['kolomunit']);
	$komponen = rrt_komponen();
	$angka = function ($x, $desimal = 0) {
		return '<td align=right nowrap>' . ($x === null ? '' : (abs($x) < 0.005 ? '-' : uxl_n($x, $desimal))) . '</td>';
	};
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Rincian per Kegiatan dan Akun</b></legend><button class=mybutton onclick='lipatRincian(this)'>Buka Semua</button> ";
	# di halaman, tombol Tambah ada di atas form dan riwayat ada di tab Informasi
	if ($ubah and !$halaman) {
		$h .= uxl_tombol_tambah($d['jenis']);
	}
	if ($satu and !$halaman) {
		$jml = uxl_ubah_jumlah($d['tahun'], $d['unit']);
		$h .= '<button class=mybutton onclick=riwayatUbah()>Riwayat Perubahan' . (count($jml) > 0 ? ' (' . $jml[$d['unit'][0]][0] . ')' : '') . '</button> ';
	}
	# keterangan satu baris; penjelasan lengkap di tooltip
	$h .= '<small>Klik nama fase untuk membuka.' . ($ubah ? " <span title='Angka bergaris bawah (Fisik, Tenaga Kerja, Kontrak) bisa diklik untuk diubah langsung, Enter simpan, Esc batal. Ikon di kolom Aksi untuk form lengkap atau menghapus satu baris.' style='cursor:help;'>Angka bergaris bawah bisa diklik untuk diubah. <span style='color:#1F6FB2;'>(?)</span></span>" : (($satu && !$halaman) ? ' Untuk mengubah, klik ikon Edit unit ini di daftar.' : '')) . '</small>';
	# baris yang bisa diubah: array(bagian, kode), null bila tidak bisa
	$kunci = function ($f, $b) use ($ubah) {
		if (!$ubah) {
			return null;
		}
		if ($f == 'CAPEX' and isset($b['kunci'])) {
			return array('CAPEX', (string)(int)$b['kunci']);
		} else if ($f == 'UMUM' and $b[0] == 'jumlah' and (preg_match('/^\d+$/D', $b[1]) or uxl_akun_baru_sah($b[1]))) {
			return array('UMUM', $b[1]);
		} else if (!in_array($f, array('UMUM', 'CAPEX', 'BIBIT')) and $b[0] == 'biasa' and preg_match('/^[A-Za-z0-9_\-]{1,25}$/D', $b[1]) and (strpos($b[1], '_') === false or rrt_req_kode($b[1]))) {
			return array('KEGIATAN', $b[1]);
		}
		return null;
	};
	$aksi = function ($f, $b) use ($ubah, $kunci) {
		if (!$ubah) {
			return '';
		}
		$k = $kunci($f, $b);
		$arg = $k === null ? '' : "'" . $k[0] . "','" . $k[1] . "'";
		$ikon = function ($gambar, $judul, $klik) {
			return "<img src=images/" . $gambar . " class=resicon style='width:14px;height:14px;vertical-align:middle;margin:0 3px;' title='" . $judul . "' onclick=\"" . $klik . "\">";
		};
		return '<td align=center nowrap>' . ($arg == '' ? '' : $ikon('application/application_edit.png', 'Ubah', 'ubahBaris(' . $arg . ",'UBAH')") . $ikon('application/application_delete.png', 'Hapus', 'hapusBaris(' . $arg . ')')
			. (($b[0] == 'biasa' and rrt_req_kode($b[1]) and $f != 'CAPEX') ? $ikon('application/application_go.png', 'Ganti ke kode kegiatan asli', "gantiReq('" . $b[1] . "')") : '')
			. (($f == 'UMUM' and $arg != '' and uxl_akun_baru_sah($b[1])) ? $ikon('application/application_go.png', 'Ganti ke akun asli', "gantiAkun('" . $b[1] . "')") : '')) . '</td>';
	};
	$buka = ' open';
	foreach ($semua as $f => $r) {
		$akhir = end($r['baris']);
		$capex = $f == 'CAPEX';
		$pakai = $komponen;
		if (empty($akhir[6]['LAIN'])) {
			unset($pakai['LAIN']);
		}
		$h .= '<details data-fase=' . $f . $buka . " style='margin:5px 0;'><summary style='cursor:pointer;padding:5px;background-color:#D9D9D9;color:#222222;'><b>" . $r['nama'] . ' : Rp ' . uxl_n(rrt_total_baris($akhir)) . "</b></summary><div style='overflow:auto;max-height:480px;'>
			<table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader>" . ($ubah ? '<th align=center>Aksi</th>' : '') . "<th align=center>Kode</th><th align=center>" . ($capex ? 'Akun / Barang' : 'Akun / Kegiatan') . '</th><th align=center>Akun</th><th align=center>Fisik</th><th align=center>Satuan</th><th align=center>Rp/Satuan</th>';
		$buka = '';
		foreach (array_merge($capex ? array() : array_values($pakai), array('Total', 'Rp/Ha')) as $x) {
			$h .= '<th align=center>' . $x . '</th>';
		}
		foreach (count($kolom) > 1 ? $kolom : array() as $k) {
			$h .= '<th align=center>' . ($k === 'INTI' ? 'INTI (' . UXL_INTI . ')' : uxl_h($k)) . '</th>';
		}
		foreach (uxl_bulan() as $x) {
			$h .= '<th align=center>' . ucfirst($x) . '</th>';
		}
		$h .= '</tr></thead><tbody>';
		foreach ($r['baris'] as $b) {
			$k = $kunci($f, $b);
			$sel = ($k !== null and $k[0] != 'CAPEX') ? $k[0] : '';
			$isian = function ($x, $nama, $desimal = 0) use ($sel, $angka) {
				if ($sel == '' or ($nama == 'fisik' and $sel != 'KEGIATAN')) {
					return $angka($x, $desimal);
				}
				return "<td align=right nowrap class=selUbah data-inline=" . $nama . " data-nilai='" . (float)$x . "' title='Klik untuk ubah, Enter simpan, Esc batal'>" . (abs($x) < 0.005 ? '-' : uxl_n($x, $desimal)) . '</td>';
			};
			# kegiatan atau barang baru (kode request, belum ada kode HISYS) diberi latar kuning muda
			$h .= '<tr class=rowcontent' . ($sel == '' ? '' : ' data-ubah=' . $sel . " data-kode='" . uxl_h($k[1]) . "' data-fase='" . ($sel == 'KEGIATAN' ? ($f == 'TB' ? 'LC-TB' : $f) : '') . "'") . ($b[0] == 'biasa' ? (rrt_baru($b[2]) ? " style='background-color:#FFF4C2;' title='Usulan baru, belum ada kode di HISYS'" : '') : " style='font-weight:bold;" . ($b[0] == 'total' ? 'background-color:#D9D9D9;' : (rrt_baru($b[2]) ? 'background-color:#FFF4C2;' : '')) . "'") . '>' . $aksi($f, $b) . '<td>' . uxl_h($b[1]) . '</td><td nowrap>' . ($b[0] == 'biasa' ? '&nbsp;&nbsp;&nbsp;' : '') . uxl_h($b[2]) . '</td><td>' . uxl_h($b['akun']) . '</td>'
				. $isian($b['fisik'], 'fisik', 2) . '<td align=center>' . uxl_h($b[3]) . '</td>' . $angka($b['rpsat']);
			foreach ($capex ? array() : $pakai as $j => $x) {
				$nilai = isset($b[6][$j]) ? $b[6][$j] : 0;
				$h .= ($j == 'TK' or $j == 'KONTRAK') ? $isian($nilai, strtolower($j)) : $angka($nilai);
			}
			$h .= $angka(rrt_total_baris($b)) . $angka($b['rpha']);
			foreach (count($kolom) > 1 ? $kolom : array() as $k) {
				$h .= $angka($b[4][$k]);
			}
			foreach ($b['bulan'] as $x) {
				$h .= $angka($x);
			}
			$h .= '</tr>';
		}
		$h .= '</tbody></table></div></details>';
	}
	return $h . '</fieldset>';
}

# $baris: [uraian, satuan, 12 nilai, desimal, tebal]
function uxl_dasbor_bulan($judul, $baris)
{
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>" . $judul . "</b></legend><div style='overflow:auto;max-height:420px;'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th align=center>Uraian</th><th align=center>Satuan</th>";
	foreach (uxl_bulan() as $b) {
		$h .= '<th align=center>' . ucfirst($b) . '</th>';
	}
	$h .= '<th align=center>Setahun</th></tr></thead><tbody>';
	foreach ($baris as $b) {
		$h .= '<tr class=rowcontent' . ($b[4] ? " style='font-weight:bold;'" : '') . '><td nowrap>' . uxl_h($b[0]) . '</td><td align=center>' . $b[1] . '</td>';
		foreach (array_merge(array_values($b[2]), array(array_sum($b[2]))) as $x) {
			$h .= '<td align=right nowrap>' . (abs($x) < 0.005 ? '-' : uxl_n($x, $b[3])) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table></div></fieldset>';
}

# 10 baris terbesar, sisanya dibuka lewat tombol (bukaSemua() di js)
function uxl_dasbor_rinci($judul, $kolom, $baris, $ket)
{
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>" . $judul . "</b></legend>";
	if (count($baris) == 0) {
		return $h . 'Belum ada data.</fieldset>';
	}
	$h .= '<table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th align=center>No.</th>';
	foreach ($kolom as $k) {
		$h .= '<th align=center>' . $k . '</th>';
	}
	$h .= '</tr></thead><tbody>';
	foreach ($baris as $i => $b) {
		$h .= '<tr class=rowcontent' . ($i >= 10 ? ' data-sisa=1' : '') . " style='" . ($i >= 10 ? 'display:none;' : '') . (rrt_baru($b[1]) ? 'background-color:#FFF4C2;' : '') . "'><td align=center>" . ($i + 1) . '</td>';
		foreach ($b as $j => $x) {
			$h .= '<td' . (($j == 2 or $j == 4) ? ' align=right' : ($j == 3 ? ' align=center' : '')) . '>' . uxl_h($x) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table>' . (count($baris) > 10 ? '<button class=mybutton onclick=bukaSemua(this)>Lihat semua (' . count($baris) . ')</button> ' : '') . '<small>' . $ket . '</small></fieldset>';
}

/* =====================================================================================
 * TAMPILAN
 * ===================================================================================== */
function uxl_n($angka, $desimal = 0)
{
	return number_format((float)$angka, $desimal);
}

function uxl_daftar()
{
	$milik = uxl_unit_user();
	$jenis = uxl_jenis();
	$unit = array_keys($milik);
	$data = array();
	# di sini hanya unit yang punya data, status, dan waktu upload. Angkanya dari rrt_ringkasan() lewat uxl_angka_utama(), sama dengan Lihat.
	if (count($unit) > 0) {
		$in = uxl_tanya(count($unit));
		$isi = array_merge($unit, array(UXL_TANDA));
		$sumber = array(
			"select tahunbudget, left(kodeorg,4) as unit, count(*) as baris, max(tutup) as tutup, max(lastupdate) as waktu
				from bgt_budget where left(kodeorg,4) in (" . $in . ") and keterangan2=? group by tahunbudget, left(kodeorg,4)",
			"select tahunbudget, kodeunit as unit, max(tutup) as tutup, max(lastupdate) as waktuk from bgt_kapital where kodeunit in (" . $in . ") and keterangan2=? group by tahunbudget, kodeunit",
			"select tahunbudget, kodeunit as unit, max(tutup) as tutup from bgt_produksi_kebun where kodeunit in (" . $in . ") and jenisbudget=? group by tahunbudget, kodeunit"
		);
		foreach ($sumber as $sql) {
			foreach (uxl_ambil($sql, $isi) as $bar) {
				$k = $bar['tahunbudget'] . '|' . $bar['unit'];
				$tutup = max(isset($data[$k]) ? $data[$k]['tutup'] : 0, $bar['tutup']);
				$data[$k] = array_merge(isset($data[$k]) ? $data[$k] : array('baris' => 0, 'waktu' => ''), $bar);
				$data[$k]['tutup'] = $tutup;
				if (isset($bar['waktuk'])) {
					$data[$k]['waktu'] = max((string)$data[$k]['waktu'], (string)$bar['waktuk']);
				}
			}
		}
	}
	# urut: tahun terbaru, jenis (sesuai uxl_jenis), kebun inti lalu plasma
	$urutjenis = array_flip(array_keys($jenis));
	uasort($data, function ($a, $b) use ($milik, $urutjenis) {
		$kunci = array();
		foreach (array($a, $b) as $x) {
			$tipe = $milik[$x['unit']];
			$kunci[] = sprintf('%04d|%02d|%d|%s', 9999 - $x['tahunbudget'], isset($urutjenis[$tipe]) ? $urutjenis[$tipe] : 99, $x['unit'] == UXL_INTI ? 0 : 1, $x['unit']);
		}
		return strcmp($kunci[0], $kunci[1]);
	});
	# satu hitungan per tahun dan jenis untuk semua unitnya: kolom per unit dan kolom TOTAL untuk baris Semua unit
	$gabung = array();
	foreach ($data as $d) {
		$gabung[$d['tahunbudget'] . '|' . $milik[$d['unit']]][] = (string)$d['unit'];
	}
	$hitung = array();
	foreach ($gabung as $k => $daftar) {
		list($tahun, $tipe) = explode('|', $k);
		$baris = rrt_ringkasan(rrt_data((int)$tahun, $tipe, $daftar, false, '', array('tanpaaktual' => true, 'lengkap' => true, 'syarat' => uxl_syarat_dasbor())));
		foreach ($daftar as $u) {
			# unit inti ada di kolom INTI, bukan di kolom per unit
			$hitung[$k][$u] = uxl_angka_utama($baris, $tahun, count($daftar) == 1 ? '' : ($tipe == 'KEBUN' && $u == UXL_INTI ? 'INTI' : $u));
		}
		$hitung[$k][''] = uxl_angka_utama($baris, $tahun);
	}
	# satu baris per unit. Rincian jenis biaya, produksi, budget kendaraan, dan jumlah baris ada di Lihat.
	$adapabrik = in_array('PABRIK', array_map(function ($x) use ($milik) {
		return $milik[$x['unit']];
	}, $data));
	$judul = array('No.', 'Tahun', 'Jenis', 'Unit', 'Luas TM (Ha)', 'Luas TBM (Ha)', 'Total Budget (Rp)', $adapabrik ? 'Biaya Kebun / Pabrik (Rp)' : 'Biaya Kebun (Rp)', 'Biaya Umum (Rp)', 'Capex (Rp)',
		'Biaya per Ha TM (Rp)', $adapabrik ? 'Biaya per Kg TBS / TBS Olah (Rp)' : 'Biaya per Kg TBS (Rp)', 'Status', 'Aksi');
	$tanda = array('Biaya per Ha TM (Rp)' => 'Panen + Rawat TM + Biaya Umum, dibagi luas TM. Sama dengan kartu di Lihat.',
		'Biaya per Kg TBS (Rp)' => 'Panen + Rawat TM + Biaya Umum, dibagi produksi TBS. Sama dengan kartu di Lihat.',
		'Biaya per Kg TBS / TBS Olah (Rp)' => 'Kebun: Panen + Rawat TM + Biaya Umum dibagi produksi TBS. Pabrik: Biaya Pabrik + Biaya Umum dibagi TBS olah.');
	$tab = "<table class=sortable cellspacing=1 cellpadding=5 border=0 width=100%><thead><tr class=rowheader style=height:25px>";
	foreach ($judul as $j) {
		$tab .= "<th align=center" . ($j == 'Aksi' ? " style='width:1%;'" : '') . (isset($tanda[$j]) ? " title='" . $tanda[$j] . "'" : '') . ">" . $j . "</th>";
	}
	$tab .= "</tr></thead><tbody>";
	if (count($data) == 0) {
		return $tab . "<tr class=rowcontent><td colspan=" . count($judul) . " align=center>Belum ada data budget. Klik Baru untuk mengisi di sistem, atau Upload Excel.</td></tr></tbody></table>";
	}
	$no = 0;
	$boleh = uxl_boleh_tutup();
	$ikon = function ($gambar, $judul, $klik) {
		return "<img src=images/" . $gambar . " class=resicon style='width:16px;height:16px;object-fit:contain;vertical-align:middle;margin:0 4px;' title='" . $judul . "' onclick=\"" . $klik . "\">";
	};
	# tempat ikon Hapus yang tidak tampil, supaya ikon lain tetap segaris
	$sela = "<span style='display:inline-block;width:24px;'></span>";
	$nol = function ($x, $desimal = 0) {
		return abs($x) < 0.005 ? '-' : uxl_n($x, $desimal);
	};
	$angka = function ($x) use ($nol) {
		$h = '';
		foreach (array(array($x['tm'], 2), array($x['tbm'], 2)) as $y) {
			$h .= "<td align=right nowrap>" . $nol($y[0], $y[1]) . "</td>";
		}
		$h .= "<td align=right nowrap><b>" . uxl_n($x['total']) . "</b></td>";
		foreach (array(array($x['kebun'], 0), array($x['umum'], 0), array($x['capex'], 0), array($x['perha'], 0), array($x['perkg'], 2)) as $y) {
			$h .= "<td align=right nowrap>" . $nol($y[0], $y[1]) . "</td>";
		}
		return $h;
	};
	# pilihan PDF Lengkap ada di bagian atas tampilan Lihat
	$tarik = function ($arg, $tipe) use ($ikon) {
		return $ikon('skyblue/zoom.png', 'Lihat', 'lihatUpload(' . $arg . ')') . ($tipe == 'PABRIK' ? '' : $ikon('excel.jpg', 'Excel', 'tarikExcel(' . $arg . ')')) . $ikon('pdf.jpg', 'PDF', 'tarikPdf(' . $arg . ',0)');
	};
	$sudah = array();
	foreach ($data as $d) {
		$no++;
		$tipe = $milik[$d['unit']];
		$k = $d['tahunbudget'] . '|' . $tipe;
		if (!isset($sudah[$k]) and count($gabung[$k]) > 1) {
			$tab .= "<tr class=rowcontent style='font-weight:bold;background-color:#D9D9D9;'><td></td><td align=center>" . (int)$d['tahunbudget'] . "</td><td align=center>" . uxl_h(isset($jenis[$tipe]) ? $jenis[$tipe]['nama'] : $tipe) . "</td><td align=center nowrap>Semua unit (" . count($gabung[$k]) . ")</td>
				" . $angka($hitung[$k]['']) . "<td></td><td align=center nowrap>" . $sela . $tarik("'" . (int)$d['tahunbudget'] . "','','" . uxl_h($tipe) . "'", $tipe) . $sela . "</td></tr>";
		}
		$sudah[$k] = 1;
		$arg = "'" . (int)$d['tahunbudget'] . "','" . uxl_h($d['unit']) . "','" . uxl_h($tipe) . "'";
		$tab .= "<tr class=rowcontent><td align=center>" . $no . "</td><td align=center>" . (int)$d['tahunbudget'] . "</td><td align=center>" . uxl_h(isset($jenis[$tipe]) ? $jenis[$tipe]['nama'] : $tipe) . "</td><td align=center title='" . uxl_n($d['baris']) . " baris budget, upload / input awal " . ($d['waktu'] == '' ? '-' : date('d-m-Y H:i', strtotime($d['waktu']))) . "'><b>" . uxl_h($d['unit']) . "</b></td>
			" . $angka($hitung[$k][(string)$d['unit']]);
		# Edit membuka Rincian unit di halaman. Budget yang sudah ditutup tetap bisa dibuka untuk ganti kode kendaraan.
		$lihat = ($tipe == 'PABRIK' ? $sela : $ikon('application/application_edit.png', $d['tutup'] > 0 ? 'Rincian' : 'Edit', 'bukaRincian(' . $arg . ')')) . $tarik($arg, $tipe);
		if ($d['tutup'] > 0) {
			$tab .= "<td align=center>Ditutup</td><td align=center nowrap>" . $lihat . $sela
				. ($boleh ? $ikon('icons/lock_unlock.png', 'Buka Kembali', 'bukaUpload(' . $arg . ')') : '') . "</td></tr>";
		} else {
			$tab .= "<td align=center>Terbuka</td><td align=center nowrap>" . $lihat . $ikon('application/application_delete.png', 'Hapus', 'hapusUpload(' . $arg . ')')
				. ($boleh ? $ikon('icons/lock.png', 'Tutup', 'tutupUpload(' . $arg . ')') : '') . "</td></tr>";
		}
	}
	return $tab . "</tbody></table>";
}

function uxl_tampil($ctx)
{
	$r = $ctx['ringkas'];
	$tab = '';
	if ($ctx['jmlerror'] > 0) {
		$tab .= "<div style='padding:8px;margin:5px 0;background-color:#FFCCCC;color:#990000;'><b>Ditemukan " . uxl_n($ctx['jmlerror']) . " kesalahan. Tombol Simpan aktif setelah semua baris merah diperbaiki di Excel lalu di-preview lagi.</b>";
		foreach ($ctx['umum_error'] as $p) {
			$tab .= "<br>- " . uxl_h($p);
		}
		$tab .= "</div>";
	} else {
		$tab .= "<div style='padding:8px;margin:5px 0;background-color:#D5F5E3;color:#145A32;'><b>Semua baris lolos pemeriksaan, data siap disimpan (" . uxl_n($r['baris'] + count($ctx['umum']) + count($ctx['trk'])) . " baris budget).</b></div>";
	}
	# diganti ringkasan jumlah baris merah dan kuning per sheet sesudah semua sheet dihitung (lihat akhir fungsi)
	$tab .= '{{UXL_HITUNG}}';
	if (!empty($ctx['editan'])) {
		$x = array();
		foreach ($ctx['editan'] as $u => $e) {
			$x[] = uxl_h($u) . ' (' . $e[0] . ' perubahan, terakhir ' . date('d-m-Y H:i', strtotime($e[1])) . ')';
		}
		$tab .= "<div style='padding:8px;margin:5px 0;background-color:#FDEBD0;color:#784212;border:1px solid #E59866;'><b>Budget ini sudah diinput atau diubah langsung di sistem setelah upload terakhir: " . implode(', ', $x) . ".</b><br>Upload ulang mengganti semua budget unit itu, termasuk yang diinput dan diubah di sistem. Kalau file ini dibuat sebelum perubahan tersebut, tarik dulu Excel terbaru dari daftar, lalu lanjutkan dari file itu.</div>";
	}
	$info = $ctx['umum_info'];
	if (count($ctx['tb_lewat']) > 0) {
		$info[] = 'Rencana TB ' . $ctx['thn'] . ' yang belum punya kode blok, luas dan biayanya disimpan di level divisi: ' . implode('; ', $ctx['tb_lewat']) . '.';
	}
	if (count($r['tanpa_aruskas']) > 0) {
		$info[] = 'Arus kas dikosongkan untuk akun yang tidak punya tepat satu pasangan arus kas: ' . implode(', ', $r['tanpa_aruskas']) . '.';
	}
	if (count($info) > 0) {
		# catatan kuning: tidak menghalangi Simpan. Akun Umum tanpa % (dibagi rata 12 bulan) ditebalkan supaya terbaca.
		$tab .= "<details open style='padding:6px 10px;margin:5px 0;background-color:#FCF3CF;color:#7D6608;border:1px solid #F1D27A;border-radius:6px;'><summary style='cursor:pointer;'><b>Catatan (" . count($info) . ")</b> &middot; kuning, tidak menghalangi Simpan</summary><ul style='margin:4px 0 2px;padding-left:20px;line-height:1.5;'>";
		foreach ($info as $p) {
			$tab .= '<li>' . (stripos($p, 'dibagi rata') !== false ? '<b>' . uxl_h($p) . '</b>' : uxl_h($p)) . '</li>';
		}
		$tab .= "</ul></details>";
	}
	if ($ctx['jenis'] == 'KEBUN' and $ctx['jmlerror'] == 0) {
		$tab .= uxl_fase_html_upload(uxl_fase_upload($ctx), $ctx['thn']);
	}
	$tab .= uxl_dasbor_preview($ctx);
	$tab .= uxl_tampil_ringkas($ctx);
	$tab .= "<p><label><input type=checkbox id=hanyamasalah onclick=saringBaris()> Tampilkan hanya baris merah dan kuning</label></p>";

	$kolom = array(
		'Biaya_Kebun' => array('unit' => 'Unit', 'fase' => 'Fase', 'kode kegiatan' => 'Kode Kegiatan', 'nama kegiatan' => 'Nama Kegiatan', 'no akun' => 'No Akun', 'satuan' => 'Satuan', '#fisik' => 'Fisik', 'kode barang' => 'Kode Barang', 'nama barang' => 'Nama Barang', '#jumlah barang' => 'Jumlah Barang', 'satuan barang' => 'Satuan Barang', 'kode kendaraan' => 'Kode Kendaraan', 'nama kendaraan' => 'Nama Kendaraan', '#jam' => 'Jam (HM/KM)', '#tk' => 'TK (Rp)', '#material' => 'Material (Rp)', '#vra' => 'VRA (Rp)', '#kontrak' => 'Kontrak (Rp)', '#total' => 'Total (Rp)'),
		'Biaya_Pabrik' => array('unit' => 'Unit', 'stasiun' => 'Stasiun', 'nama stasiun' => 'Nama Stasiun', 'mesin' => 'Mesin', 'no akun' => 'No Akun', 'nama akun' => 'Nama Akun', 'uraian pekerjaan' => 'Uraian Pekerjaan', 'satuan' => 'Satuan', '#fisik' => 'Fisik', 'kode barang' => 'Kode Barang', 'nama barang' => 'Nama Barang', '#jumlah barang' => 'Jumlah Barang', 'satuan barang' => 'Satuan Barang', 'kode kendaraan' => 'Kode Kendaraan', 'nama kendaraan' => 'Nama Kendaraan', '#jam' => 'Jam (HM/KM)', '#tk' => 'TK (Rp)', '#material' => 'Material (Rp)', '#vra' => 'VRA (Rp)', '#kontrak' => 'Kontrak (Rp)', '#total' => 'Total (Rp)'),
		'Produksi_Olah' => array('unit' => 'Unit', 'sumber tbs' => 'Sumber TBS', 'nama sumber' => 'Nama Sumber', '#oer' => 'OER (%)', '#ker' => 'KER (%)', '#ton setahun' => 'Ton Setahun', '#ton cpo' => 'CPO (Ton)', '#ton pk' => 'PK (Ton)'),
		'Biaya_Umum' => array('unit' => 'Unit', 'no akun' => 'No Akun', 'nama akun' => 'Nama Akun', '#tk' => 'TK (Rp)', '#material' => 'Material (Rp)', '#vra' => 'VRA (Rp)', '#kontrak' => 'Kontrak (Rp)', '#total' => 'Total (Rp)'),
		'Capex' => array('unit' => 'Unit', 'no akun' => 'No Akun', 'nama akun' => 'Nama Akun', 'jenis aset' => 'Jenis Aset', 'kode barang' => 'Kode Barang', 'nama item' => 'Nama Item', '#qty' => 'Qty', '#harga satuan' => 'Harga Satuan (Rp)', '#total' => 'Total (Rp)'),
		'Areal' => array('unit' => 'Unit', 'divisi' => 'Divisi', 'blok' => 'Blok', '#ha tm' => 'Ha TM', '#ha tbm3' => 'Ha TBM3', '#ha tbm2' => 'Ha TBM2', '#ha tbm1' => 'Ha TBM1', '#ha rencana tb' => 'Ha Rencana TB', '#ha planted' => 'Ha Planted', '#pkk total' => 'Pokok'),
		'Produksi' => array('unit' => 'Unit', 'divisi' => 'Divisi', '#ton setahun' => 'Ton Setahun'),
		'Material' => array('unit' => 'Unit', 'fase' => 'Fase', 'kode kegiatan' => 'No Activity', 'nama kegiatan' => 'Pekerjaan', 'kode barang' => 'Kode Barang', 'nama barang' => 'Nama Barang', 'satuan barang' => 'Sat', '#kebutuhan 1 th' => 'Kebutuhan 1 Th', '#harga satuan' => 'Harga Sat (Rp)', '#total' => 'Total Biaya (Rp)'),
		'VRA' => array('unit' => 'Unit', 'kode input rat' => 'Kode Input RAT', 'kode kendaraan' => 'Kode Alat', 'nama kendaraan' => 'Nama Kendaraan', '#hm' => 'Total HM, KM', '#upah' => 'Upah (Rp)', '#bbm' => 'BBM (Rp)', '#pelumas' => 'Pelumas (Rp)', '#suku cadang' => 'Suku Cadang (Rp)', '#service eksternal' => 'Service Eksternal (Rp)', '#pajak & asuransi' => 'Pajak & Asuransi (Rp)', '#lain' => 'Lain-lain (Rp)', '#total' => 'Total Biaya (Rp)', '#rate' => 'Rp/HM, KM (Rp)'),
		'Alokasi_VRA' => array('fase' => 'Fase', 'kode kegiatan' => 'No Activity / Akun', 'nama kegiatan' => 'Pekerjaan', 'kode input rat' => 'Kode Input RAT', 'kode kendaraan' => 'Kode Alat', 'nama kendaraan' => 'Nama Kendaraan', '#hm' => 'Total HM, KM', '#rate' => 'Rp/HM, KM (Rp)', '#total' => 'Total Biaya (Rp)'),
		'Kebutuhan_Bibit' => array('unit' => 'Unit', 'divisi' => 'Divisi', '#pokok rencana tb' => 'Pokok Rencana TB', '#pokok sisipan' => 'Pokok Sisipan', '#total kebutuhan' => 'Total Kebutuhan', '#bibit sendiri tersedia' => 'Bibit Sendiri', '#pengadaan bibit luar' => 'Pengadaan Bibit Luar', 'kode barang' => 'Kode Barang', 'nama barang' => 'Nama Barang', '#harga per pokok' => 'Harga per Pokok (Rp)', '#biaya bibit' => 'Biaya Bibit (Rp)', 'kegiatan tanam' => 'Kegiatan Tanam', 'nama kegiatan' => 'Nama Kegiatan')
	);
	$tabel = array();
	foreach (array_intersect_key($kolom, array_flip($ctx['pakai'])) as $nama => $daftar) {
		$pisah = array();
		foreach ($ctx['sheet'][$nama] as $b) {
			$pisah[isset($b['tab']) ? $b['tab'] : $nama][] = $b;
		}
		foreach (count($pisah) > 0 ? $pisah : array($nama => array()) as $x => $isi) {
			$tabel[] = array($x, $daftar, $isi);
		}
	}
	$hitung = array();
	foreach ($tabel as $x) {
		list($nama, $daftar, $barisnya) = $x;
		$error = $kuning = 0;
		$isi = '';
		$no = 0;
		foreach ($barisnya as $b) {
			$no++;
			$warna = '';
			$kelas = 'biasa';
			if (count($b['error']) > 0) {
				$error++;
				$kelas = 'masalah';
				$warna = 'background-color:#FFCCCC;color:#990000;';
			} else if (count($b['info']) > 0 and !isset($b['lewat'])) {
				$kuning++;
				$kelas = 'masalah';
				$warna = 'background-color:#FCF3CF;';
			} else if (isset($b['lewat'])) {
				$warna = 'color:#888888;';
			}
			$isi .= "<tr class=rowcontent data-jenis=" . $kelas . "><td align=center style='" . $warna . "'>" . $b['no'] . "</td>";
			foreach ($daftar as $k => $judul) {
				if (substr($k, 0, 1) == '#') {
					$v = $b[substr($k, 1)];
					$isi .= "<td align=right style='" . $warna . "'>" . uxl_n($v, (strpos($judul, '(Rp)') === false and floor($v) != $v) ? 2 : 0) . "</td>";
				} else {
					$isi .= "<td style='" . $warna . "'>" . uxl_h($b[$k]) . "</td>";
				}
			}
			$pesan = array();
			foreach (array_merge($b['error'], array_values($b['info'])) as $p) {
				$pesan[] = uxl_h($p);
			}
			$isi .= "<td style='" . $warna . "'>" . uxl_h(isset($b['hasil']) ? $b['hasil'] : '') . "</td><td style='" . $warna . "'>" . implode('<br>', $pesan) . "</td></tr>";
		}
		$hitung[] = array($nama, $no, $error, $kuning);
		# per sheet bisa dibuka/tutup; sheet yang ada baris merah langsung terbuka
		$tab .= "<details" . ($error > 0 ? ' open' : '') . " id='sheet" . md5($nama) . "' style='margin:6px 0;background-color:#FFFFFF;border:1px solid #D6E1EC;border-radius:6px;padding:6px 10px;'><summary style='cursor:pointer;color:#275370;'><b>" . uxl_h($nama) . "</b> : " . uxl_n($no) . " baris &middot; <span style='color:#990000;'>" . $error . " merah</span> &middot; <span style='color:#7D6608;'>" . $kuning . " kuning</span></summary>
			<div style='max-height:420px;overflow:auto;margin-top:6px;'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader style=height:25px><th align=center>Baris Excel</th>";
		foreach ($daftar as $judul) {
			$tab .= "<th align=center>" . $judul . "</th>";
		}
		$tab .= "<th align=center>Disimpan Ke</th><th align=center>Keterangan</th></tr></thead><tbody>" . $isi . "</tbody></table></div></details>";
	}
	# ringkasan di atas: total merah/kuning dan sheet yang perlu dilihat (klik untuk membuka sheet itu)
	$merah = $kuning = 0;
	$tautan = array();
	foreach ($hitung as $x) {
		$merah += $x[2];
		$kuning += $x[3];
		if ($x[2] + $x[3] > 0) {
			$tautan[] = "<a href=# style='color:" . ($x[2] > 0 ? '#990000' : '#7D6608') . ";' onclick=\"var e=document.getElementById('sheet" . md5($x[0]) . "');e.open=true;e.scrollIntoView();return false;\">" . uxl_h($x[0]) . ' (' . ($x[2] > 0 ? $x[2] . ' merah' . ($x[3] > 0 ? ', ' : '') : '') . ($x[3] > 0 ? $x[3] . ' kuning' : '') . ')</a>';
		}
	}
	$ringkas = "<div style='padding:6px 10px;margin:5px 0;background-color:#FFFFFF;border:1px solid #D6E1EC;border-radius:6px;line-height:1.6;'><b style='color:#275370;'>Pemeriksaan per baris</b> &middot; " . count($hitung) . " sheet &middot; <b style='color:#990000;'>" . uxl_n($merah) . " merah</b> &middot; <b style='color:#7D6608;'>" . uxl_n($kuning) . " kuning</b>"
		. (count($tautan) > 0 ? '<br><small>Perlu dilihat: ' . implode(' &middot; ', $tautan) . '. Daftar lengkap per sheet ada di bagian bawah, klik judul sheet untuk membuka.</small>' : '<br><small>Tidak ada baris merah atau kuning. Daftar per sheet ada di bagian bawah, klik judul sheet untuk membuka.</small>') . '</div>';
	return str_replace('{{UXL_HITUNG}}', $ringkas, $tab);
}

# total Excel per unit dibanding total yang akan disimpan
function uxl_tampil_ringkas($ctx)
{
	$excel = $simpan = array();
	$label = array('Biaya_Kebun' => 'total', 'Biaya_Pabrik' => 'total', 'Biaya_Umum' => 'total', 'Capex' => 'total', 'Areal' => 'ha planted', 'Produksi' => 'ton setahun', 'Produksi_Olah' => 'ton setahun');
	$judul = array('Biaya_Pabrik' => 'Biaya Pabrik (Rp)', 'Produksi_Olah' => 'TBS Olah (Ton)', 'Biaya_Kebun' => 'Biaya Kebun + Bibit (Rp)', 'Biaya_Umum' => 'Umum (Rp)', 'Capex' => 'Capex (Rp)', 'Areal' => 'Areal (Ha)', 'Produksi' => 'Produksi (Ton)');
	$label = array_intersect_key($label, array_flip($ctx['pakai']));
	$judul = array_intersect_key($judul, $label);
	foreach ($label as $nama => $k) {
		$excel[$nama] = $simpan[$nama] = array();
		foreach ($ctx['sheet'][$nama] as $b) {
			uxl_tambah($excel[$nama], $b['unit'], $b[$k]);
		}
	}
	foreach ($ctx['sheet']['Kebutuhan_Bibit'] as $b) {
		uxl_tambah($excel['Biaya_Kebun'], $b['unit'], $b['biaya bibit']);
	}
	$simpan[$ctx['jenis'] == 'PABRIK' ? 'Biaya_Pabrik' : 'Biaya_Kebun'] = $ctx['ringkas']['unit'];
	foreach ($ctx['olah'] as $o) {
		uxl_tambah($simpan['Produksi_Olah'], $o['unit'], array_sum($o['kg']) / 1000);
	}
	foreach ($ctx['umum'] as $u) {
		uxl_tambah($simpan['Biaya_Umum'], $u['unit'], $u['rp']);
	}
	foreach ($ctx['kapital'] as $k) {
		uxl_tambah($simpan['Capex'], $k['unit'], $k['rp']);
	}
	foreach ($ctx['blok'] as $b) {
		if ($b['status'] != 'BBT') {
			uxl_tambah($simpan['Areal'], $b['unit'], $b['ha']);
		}
	}
	foreach ($ctx['produksi'] as $p) {
		uxl_tambah($simpan['Produksi'], $p['unit'], array_sum($p['kg']) / 1000);
	}
	$unit = array();
	foreach ($label as $nama => $k) {
		$unit += $excel[$nama] + $simpan[$nama];
	}
	$unit = array_keys($unit);
	sort($unit);
	$tab = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Ringkasan Excel dibanding yang akan disimpan</b></legend><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th rowspan=2 align=center>Unit</th>";
	$baris2 = '';
	foreach ($judul as $j) {
		$tab .= "<th colspan=2 align=center>" . $j . "</th>";
		$baris2 .= "<th align=center>Excel</th><th align=center>Disimpan</th>";
	}
	$tab .= "</tr><tr class=rowheader>" . $baris2 . "</tr></thead><tbody>";
	foreach ($unit as $u) {
		$tab .= "<tr class=rowcontent><td>" . uxl_h($u == '' ? '(kosong)' : $u) . "</td>";
		foreach ($judul as $nama => $j) {
			$d = in_array($nama, array('Areal', 'Produksi', 'Produksi_Olah')) ? 2 : 0;
			$tab .= "<td align=right>" . uxl_n(isset($excel[$nama][$u]) ? $excel[$nama][$u] : 0, $d) . "</td><td align=right>" . uxl_n(isset($simpan[$nama][$u]) ? $simpan[$nama][$u] : 0, $d) . "</td>";
		}
		$tab .= "</tr>";
	}
	$tab .= "<tr class=rowcontent><td><b>TOTAL</b></td>";
	foreach ($judul as $nama => $j) {
		$d = in_array($nama, array('Areal', 'Produksi', 'Produksi_Olah')) ? 2 : 0;
		$beda = abs(array_sum($excel[$nama]) - array_sum($simpan[$nama])) > 1;
		$tab .= "<td align=right><b>" . uxl_n(array_sum($excel[$nama]), $d) . "</b></td><td align=right" . ($beda ? " style='background-color:#FCF3CF;'" : "") . "><b>" . uxl_n(array_sum($simpan[$nama]), $d) . "</b></td>";
	}
	$tab .= "</tr></tbody></table><small>Baris merah tidak ikut kolom Disimpan."
		. ($ctx['jenis'] == 'KEBUN' ? " Unit PLASMA dibagi ke unit plasma masing-masing. Areal: kolom Disimpan hanya TM dan TBM, luas rencana TB disimpan terpisah." : "") . "</small></fieldset>";

	$divisi = $ctx['ringkas']['divisi'];
	if (count($divisi) > 0) {
		ksort($divisi);
		$tab .= "<fieldset style='margin:8px 0;min-width:0;'><legend><b>" . ($ctx['jenis'] == 'PABRIK' ? 'Biaya Pabrik per stasiun' : 'Biaya Kebun per divisi setelah dibagi') . "</b></legend><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th>Lokasi</th><th>Rupiah</th></tr></thead><tbody>";
		foreach ($divisi as $k => $x) {
			$tab .= "<tr class=rowcontent><td>" . uxl_h($k) . "</td><td align=right>" . uxl_n($x) . "</td></tr>";
		}
		$tab .= "</tbody></table></fieldset>";
	}
	return $tab;
}
