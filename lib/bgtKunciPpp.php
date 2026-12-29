<?php
/*
 * Pengaman budget PPP di menu budget lama.
 * Budget PPP diisi dan diubah lewat menu Budget PPP (bgt_uploadexcel.php), jadi menu input budget lama
 * tidak boleh menampilkan, mengubah, menghapus, atau menghitung ulang data unit PPP. Unit PT lain tidak berubah.
 * Unit PPP = organisasi 4 huruf yang induknya PT BGT_PPP_PT. Kode HO PPP (PPHO) tidak berawalan PPP, jadi tidak boleh dikenali dari 3 huruf awal.
 *
 * Pemakaian di slave menu lama, sesudah koneksi database tersedia:
 *   include_once('lib/bgtKunciPpp.php');
 *   bgt_ppp_jaga();                              // tolak request yang menyangkut unit PPP
 *   $sql .= bgt_ppp_bukan('kodeorg');            // query yang berlaku untuk semua unit tidak menyentuh unit PPP
 * Di halaman menu lama: echo bgt_ppp_sembunyi(); // unit PPP tidak muncul di pilihan
 */
if (!defined('BGT_PPP_PT')) {
	define('BGT_PPP_PT', 'PPP');
	define('BGT_PPP_PESAN', 'Budget PPP diubah lewat menu Budget PPP (Palma Prima Plantation).');

	# kode unit PPP => 1
	function bgt_ppp_unit()
	{
		static $unit = null;
		if ($unit === null) {
			global $owlPDO, $dbname;
			$st = $owlPDO->prepare("select kodeorganisasi from " . $dbname . ".organisasi where induk=? and length(kodeorganisasi)=4");
			$st->execute(array(BGT_PPP_PT));
			$unit = array();
			foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $kode) {
				$unit[strtoupper(trim($kode))] = 1;
			}
		}
		return $unit;
	}

	# kode organisasi (unit, divisi, blok, stasiun, traksi) milik unit PPP, atau kode PT PPP itu sendiri
	function bgt_ppp_kode($kode)
	{
		if (!is_string($kode) and !is_int($kode)) {
			return false;
		}
		$kode = strtoupper(trim((string)$kode));
		if ($kode === BGT_PPP_PT) {
			return true;
		}
		$unit = bgt_ppp_unit();
		return strlen($kode) >= 4 and isset($unit[substr($kode, 0, 4)]);
	}

	function bgt_ppp_tolak()
	{
		exit('Warning : ' . BGT_PPP_PESAN);
	}

	# syarat SQL: kode organisasi di $kolom bukan unit PPP. Untuk query yang berlaku semua unit atau unit kosong.
	function bgt_ppp_bukan($kolom)
	{
		global $dbname;
		return " and left(ifnull(" . $kolom . ",''),4) not in (select kodeorganisasi from " . $dbname . ".organisasi where induk='" . BGT_PPP_PT . "' and length(kodeorganisasi)=4)";
	}

	# true bila salah satu kunci di $tabel (bgt_budget atau bgt_kapital) milik unit PPP. $kunci: angka, daftar dipisah koma, atau array.
	# Nomor kunci kedua tabel berjalan sendiri-sendiri, jadi tabelnya harus sesuai menu.
	function bgt_ppp_kunci_ada($kunci, $tabel = 'bgt_budget')
	{
		global $owlPDO, $dbname;
		$daftar = array();
		foreach ((array)$kunci as $x) {
			foreach (explode(',', (string)$x) as $k) {
				$k = trim($k, " '\"");
				if (preg_match('/^\d+$/D', $k)) {
					$daftar[$k] = $k;
				}
			}
		}
		if (count($daftar) == 0) {
			return false;
		}
		$in = implode(',', array_fill(0, count($daftar), '?'));
		$isi = array_values($daftar);
		$kapital = $tabel == 'bgt_kapital';
		$st = $owlPDO->prepare("select 1 from " . $dbname . "." . ($kapital ? 'bgt_kapital' : 'bgt_budget') . " where kunci in (" . $in . ")" . bgt_ppp_bukan_balik($kapital ? 'kodeunit' : 'kodeorg') . " limit 1");
		$st->execute($isi);
		return $st->fetchColumn() !== false;
	}

	# kebalikan bgt_ppp_bukan(): hanya unit PPP
	function bgt_ppp_bukan_balik($kolom)
	{
		global $dbname;
		return " and left(ifnull(" . $kolom . ",''),4) in (select kodeorganisasi from " . $dbname . ".organisasi where induk='" . BGT_PPP_PT . "' and length(kodeorganisasi)=4)";
	}

	# periksa isi request (nama dan nilai, termasuk array) yang menyebut kode unit PPP
	function bgt_ppp_isi_ada($x, $lewat = array())
	{
		foreach ((array)$x as $k => $v) {
			if (in_array((string)$k, $lewat, true)) {
				continue;
			}
			if (is_string($k) and preg_match('/^[A-Z]{3}[A-Z0-9]/', $k) and bgt_ppp_kode($k)) {
				return true;
			}
			if (is_array($v)) {
				if (bgt_ppp_isi_ada($v)) {
					return true;
				}
			} else if (is_string($v) and preg_match('/^\s*[A-Za-z]{3}/', $v) and bgt_ppp_kode($v)) {
				return true;
			}
		}
		return false;
	}

	/*
	 * Tolak aksi TULIS menu lama (simpan, hapus, posting, unposting, upload, sebar, tutup) yang menyangkut budget PPP:
	 * - nilai request yang berupa kode unit PPP atau kodenya diawali kode itu (divisi, blok, stasiun, traksi),
	 * - nomor baris budget (nama parameter di $kunci) milik unit PPP, dicari di $tabel (bgt_budget atau bgt_kapital),
	 * - user yang lokasi tugasnya unit PPP, hanya di menu yang unit tujuannya diambil dari lokasi tugas ($opsi['sesi']).
	 * Aksi BACA (daftar, cari, form, pilihan, preview, excel) tidak pernah ditolak; baris PPP disembunyikan lewat bgt_ppp_bukan() di query-nya.
	 * $lewat: nama parameter yang tidak diperiksa nilainya (teks bebas).
	 * $opsi: 'sesi' => true (semua aksi tulis) atau daftar aksi tulis yang unitnya dari lokasi tugas;
	 *        'tulis' => nama aksi yang tetap dianggap tulis walau namanya seperti baca;
	 *        'kosong' => 'baca' bila request tanpa nama aksi adalah tampilan daftar (bawaan: tulis).
	 */
	function bgt_ppp_jaga($kunci = array('kunci'), $lewat = array(), $tabel = 'bgt_budget', $opsi = array())
	{
		$aksi = bgt_ppp_aksi();
		$tulis = false;
		foreach ($aksi as $a) {
			if (!bgt_ppp_aksi_baca($a) or (isset($opsi['tulis']) and in_array($a, $opsi['tulis'], true))) {
				$tulis = true;
			}
		}
		if (count($aksi) == 0) {
			$tulis = !(isset($opsi['kosong']) and $opsi['kosong'] == 'baca');
		}
		if (!$tulis) {
			return;
		}
		if (isset($opsi['sesi']) and isset($_SESSION['empl']['lokasitugas']) and bgt_ppp_kode($_SESSION['empl']['lokasitugas'])) {
			if ($opsi['sesi'] === true or (is_array($opsi['sesi']) and count(array_intersect($aksi, $opsi['sesi'])) > 0)) {
				bgt_ppp_tolak();
			}
		}
		if (bgt_ppp_isi_ada($_GET, $lewat) or bgt_ppp_isi_ada($_POST, $lewat)) {
			bgt_ppp_tolak();
		}
		foreach ($kunci as $nama) {
			foreach (array($_GET, $_POST) as $req) {
				if (isset($req[$nama]) and bgt_ppp_kunci_ada($req[$nama], $tabel)) {
					bgt_ppp_tolak();
				}
			}
		}
	}

	# nama aksi request (method, proses, cekapa, tab, jenisdata) yang terisi
	function bgt_ppp_aksi()
	{
		$aksi = array();
		foreach (array('method', 'proses', 'cekapa', 'tab', 'jenisdata') as $nama) {
			foreach (array($_GET, $_POST) as $req) {
				if (isset($req[$nama]) and is_scalar($req[$nama]) and trim((string)$req[$nama]) !== '') {
					$aksi[] = trim((string)$req[$nama]);
				}
			}
		}
		return array_values(array_unique($aksi));
	}

	# aksi yang hanya membaca: daftar, cari, ambil pilihan/form, preview, cetak. Nama lain dianggap tulis.
	function bgt_ppp_aksi_baca($aksi)
	{
		return preg_match('/^(load|get|show|cari|form|fill|preview|print|html$|list$|rekap|download|view|kalender|cekSave$|cekData|cekHead$|cekclose$|adddata$|editdetail$|pokok$|regional$|barang$|hkef$|upah$|tab[0-4]$|setKdBrg$|station$|kendaraan$|vhc$|sebaran4$|jumlahkanhk$)/i', $aksi) == 1;
	}

	# script yang membuang pilihan unit PPP dari semua select di halaman, termasuk pilihan yang diisi belakangan lewat ajax
	function bgt_ppp_sembunyi()
	{
		$unit = array_keys(bgt_ppp_unit());
		$unit[] = BGT_PPP_PT;
		return "<script>(function () {
	var ppp = " . json_encode($unit) . ";
	function buang(akar) {
		var o = (akar.querySelectorAll ? akar : document).querySelectorAll('option'), i, v;
		for (i = o.length - 1; i >= 0; i--) {
			v = String(o[i].value || '').replace(/^\\s+/, '').toUpperCase();
			if (v !== '' && (ppp.indexOf(v) >= 0 || (v.length >= 4 && ppp.indexOf(v.substr(0, 4)) >= 0))) {
				o[i].parentNode.removeChild(o[i]);
			}
		}
	}
	function mulai() {
		buang(document);
		if (window.MutationObserver) {
			new MutationObserver(function (m) {
				for (var i = 0; i < m.length; i++) {
					if (m[i].target && m[i].target.querySelectorAll) {
						buang(m[i].target);
					}
				}
			}).observe(document.body, { childList: true, subtree: true });
		}
	}
	if (document.readyState == 'loading') {
		document.addEventListener('DOMContentLoaded', mulai);
	} else {
		mulai();
	}
})();</script>";
	}
}
