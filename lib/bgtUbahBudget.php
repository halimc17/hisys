<?php
/*
 * Ubah, tambah, dan hapus satu baris budget hasil upload atau input di sistem (dipakai bgt_slave_uploadexcel.php, form dan Rincian unit di halaman).
 * Unit yang belum punya data boleh diisi dari nol (uxl_ubah_mulai), kecuali kegiatan Kebun yang perlu Areal dari Excel.
 * Satu baris = satu kegiatan pada satu fase, satu akun Biaya Umum, atau satu barang Capex, sama dengan satu baris di Excel.
 * Isi form disusun menjadi baris sheet lalu dilewatkan ke fungsi upload yang sama (uxl_baris_sheet, uxl_olah_*, uxl_tulis),
 * jadi validasi dan pembagian ke bloknya tidak berbeda dengan upload. Hanya baris itu yang ditulis ulang.
 * Baris baru memakai lastupdate upload aslinya, karena bgt_blok, bgt_vhc_jam, dan bgt_produksi_pks dikenali pemiliknya dari waktu itu.
 * Siapa dan kapan mengubah dicatat di bgt_upload_log, lengkap dengan isi lama dan barunya.
 * Kode sementara kendaraan yang belum dibeli bisa diganti ke kode aslinya (uxl_ganti_*), rupiah dan HM-nya tidak berubah.
 * Bibit, Areal, Produksi, dan budget per kendaraan (sheet VRA) tetap diubah lewat Excel.
 */

function uxl_ubah_fase()
{
	return array('PNN', 'TM', 'TBM', 'LC-TB', 'BBT');
}

# parameter bersama. kode: kode kegiatan, no akun, atau kunci bgt_kapital. Kosong = baris baru.
function uxl_ubah_param()
{
	list($tahun, $unit) = uxl_param_unit();
	$jenis = uxl_param_jenis();
	$p = array('tahun' => (int)$tahun, 'unit' => (string)$unit, 'jenis' => $jenis);
	foreach (array('bagian' => '/^(KEGIATAN|UMUM|CAPEX|VRA|REQ|REQAKUN)$/D', 'kode' => '/^[A-Za-z0-9_\-]{0,25}$/D', 'fase' => '/^(PNN|TM|TBM|LC-TB|BBT)?$/D', 'aksi' => '/^(TAMBAH|UBAH|HAPUS)$/D') as $k => $pola) {
		$x = checkPostGet($k, $k == 'aksi' ? 'UBAH' : '');
		if (!is_string($x) or !preg_match($pola, $x)) {
			exit('Warning : Pilihan ' . $k . ' tidak dikenal.');
		}
		$p[$k] = $x;
	}
	if ($jenis == 'PABRIK' or (in_array($p['bagian'], array('KEGIATAN', 'VRA', 'REQ')) and $jenis != 'KEBUN')) {
		exit('Warning : Budget ini hanya bisa diubah lewat upload Excel.');
	}
	if ($p['bagian'] == 'VRA' and ($p['aksi'] != 'UBAH' or !preg_match(UXL_POLA_BARU, $p['kode']))) {
		exit('Warning : Hanya kode sementara kendaraan yang belum dibeli (kode unit, 3 angka, lalu NEW) yang bisa diganti.');
	}
	if ($p['bagian'] == 'REQ' and ($p['aksi'] != 'UBAH' or !rrt_req_kode($p['kode']))) {
		exit('Warning : Hanya kegiatan baru (kode request) yang bisa diganti ke kode kegiatan asli.');
	}
	if ($p['bagian'] == 'REQAKUN' and ($p['aksi'] != 'UBAH' or !uxl_akun_baru_sah($p['kode']))) {
		exit('Warning : Hanya akun pengajuan baru (kode newreq atau Conserv) yang bisa diganti ke akun asli.');
	}
	if ($p['aksi'] != 'TAMBAH' and $p['kode'] == '') {
		exit('Warning : Baris yang diubah belum dipilih.');
	}
	return $p;
}

function uxl_ada_log()
{
	static $ada = null;
	if ($ada === null) {
		$ada = count(uxl_ambil("select 1 from information_schema.tables where table_schema=database() and table_name='bgt_upload_log'")) > 0;
	}
	return $ada;
}

# waktu upload satu unit. Baris hasil edit tetap memakai waktu ini.
function uxl_ubah_waktu($tahun, $unit)
{
	$bar = uxl_ambil("select max(w) as waktu, sum(n) as jml from (select max(lastupdate) as w, count(*) as n from bgt_budget where tahunbudget=? and left(kodeorg,4)=? and keterangan2=?
		union all select max(lastupdate), count(*) from bgt_kapital where tahunbudget=? and kodeunit=? and keterangan2=?) x", array($tahun, $unit, UXL_TANDA, $tahun, $unit, UXL_TANDA));
	if ($bar[0]['jml'] <= 0) {
		throw new UxlException('Data upload ' . $tahun . ' unit ' . $unit . ' tidak ditemukan.');
	}
	return $bar[0]['waktu'];
}

# waktu tersimpan untuk baris yang ditulis. Unit yang belum punya data mulai dari sekarang, kurang 1 detik supaya riwayat pertamanya tetap dihitung
# sesudah waktu itu (lihat uxl_ubah_jumlah dan uxl_ubah_riwayat). Kegiatan Kebun dibagi ke blok menurut luas, jadi perlu Areal dulu.
function uxl_ubah_mulai($p)
{
	if ($p['bagian'] == 'KEGIATAN' and $p['aksi'] == 'TAMBAH') {
		$bar = uxl_ambil("select count(*) as jml from bgt_blok b where b.tahunbudget=? and left(b.kodeblok,4)=? and (b.hathnini>0 or b.lcthnini>0) and " . uxl_syarat_blok(), array($p['tahun'], $p['unit'], UXL_TANDA, UXL_TANDA));
		if ($bar[0]['jml'] == 0) {
			throw new UxlException('Unit ' . $p['unit'] . ' belum punya Areal budget ' . $p['tahun'] . '. Biaya kegiatan dibagi ke blok menurut luasnya, jadi isi dulu Areal lewat tombol Areal di Rincian unit ini (atau sheet Areal di Upload Excel). Biaya Umum dan Capex bisa diisi sekarang.');
		}
	}
	try {
		return uxl_ubah_waktu($p['tahun'], $p['unit']);
	} catch (UxlException $e) {
		if ($p['aksi'] != 'TAMBAH') {
			throw $e;
		}
		# unit yang baru punya Areal dari form memakai waktu Areal itu
		$areal = uxl_areal_waktu_log($p['tahun'], $p['unit']);
		return $areal != '' ? $areal : date('Y-m-d H:i:s', time() - 1);
	}
}

# syarat baris bgt_budget (atau bgt_kapital) milik satu baris yang diubah: array(syarat, isi)
function uxl_ubah_syarat($p)
{
	if ($p['bagian'] == 'CAPEX') {
		return array("tahunbudget=? and kodeunit=? and keterangan2=? and pta='BGT' and kunci=?", array($p['tahun'], $p['unit'], UXL_TANDA, $p['kode']));
	}
	$isi = array($p['tahun'], $p['unit'], UXL_TANDA, $p['kode']);
	$dasar = "a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.pta='BGT' and a.tipebudget<>'TRK' and ";
	if ($p['bagian'] == 'UMUM') {
		return array($dasar . "a.kodebudget='UMUM' and " . (rrt_req_kode($p['kode']) ? rrt_akun_sql('a') : 'a.noakun') . "=?", $isi);
	}
	$isi[] = 'Upload Excel ' . $p['fase'];
	return array($dasar . "a.kodebudget<>'UMUM' and " . uxl_ubah_kg_sql($p['kode']) . " and substring_index(a.keterangan,'|',1)=?", $isi);
}

# syarat kode kegiatan baris alias a: kegiatan baru (kode request) tersimpan tanpa kode kegiatan, kodenya di keterangan
function uxl_ubah_kg_sql($kode)
{
	return rrt_req_kode($kode) ? rrt_req_sql('a') . '=?' : 'a.kegiatan=?';
}

# fase tempat satu kegiatan tersimpan: array(fase => rupiah), dan rupiah bibitnya
function uxl_ubah_fase_ada($p)
{
	$fase = array();
	$bibit = 0;
	foreach (uxl_ambil("select substring_index(a.keterangan,'|',1) as ket, sum(a.rupiah) as rp from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.pta='BGT' and a.kodebudget<>'UMUM' and a.tipebudget<>'TRK' and " . uxl_ubah_kg_sql($p['kode']) . "
		group by substring_index(a.keterangan,'|',1)", array($p['tahun'], $p['unit'], UXL_TANDA, $p['kode'])) as $bar) {
		$f = substr($bar['ket'], strlen('Upload Excel '));
		if (strpos($f, 'Kebutuhan Bibit') !== false) {
			$bibit += $bar['rp'];
		} else if (in_array($f, uxl_ubah_fase(), true) and !($f == 'BBT' and $p['unit'] != UXL_INTI)) {
			$fase[$f] = (float)$bar['rp'];
		} else {
			throw new UxlException('Kegiatan ' . $p['kode'] . ' tersimpan gabungan (' . $f . '). Ubah lewat Excel: tarik Excel, perbaiki, lalu upload ulang.');
		}
	}
	return array($fase, $bibit);
}

/*
 * Isi satu baris yang tersimpan, dalam bentuk isian form. null bila tidak ada.
 * 'rp' = rupiah per komponen. $h diisi hasil uxl_tersimpan() karena budget kendaraannya dipakai lagi sebagai tarif.
 */
function uxl_ubah_buka($p, &$h)
{
	$u = $p['unit'];
	$h = null;
	if ($p['bagian'] == 'CAPEX') {
		if (!preg_match('/^\d+$/D', $p['kode'])) {
			return null;
		}
		$h = uxl_tersimpan($p['jenis'], array($u), $p['tahun'], '-');
		foreach ($h['capex'] as $x) {
			if ($x['kunci'] == $p['kode']) {
				return array('akun' => $x['No Akun'], 'aset' => strtok($x['Jenis Aset'], ' '), 'namaaset' => $x['Jenis Aset'], 'barang' => (string)strtok($x['Kode Barang'], ' '), 'namabarang' => $x['Kode Barang'], 'nama' => $x['Nama Item Capital'], 'spesifikasi' => $x['Spesifikasi'],
					'kegunaan' => $x['Keterangan Kegunaan'], 'qty' => $x['Qty Item'], 'harga' => $x['Harga Sat (Rp)'], 'bulan' => $x['bulan'], 'rp' => array('CAPEX' => round(array_sum($x['bulan']), 2)));
			}
		}
		return null;
	}

	$vra = function ($fase) use (&$h, $p) {
		$hasil = array();
		foreach ($h['alokasi'] as $x) {
			if ($x[0] == $fase and (string)$x[1] === $p['kode']) {
				foreach ($x[5] as $lokasi => $hm) {
					$hasil[] = array('jenis' => $x[2], 'vhc' => (string)$x[4], 'lokasi' => (string)$lokasi, 'hm' => round($hm, 5));
				}
			}
		}
		return $hasil;
	};
	if ($p['bagian'] == 'UMUM') {
		list($syarat, $isi) = uxl_ubah_syarat($p);
		$nama = '';
		$hanya = '-';
		$ada = uxl_ambil("select a.keterangan from bgt_budget a where " . $syarat . " order by a.kunci", $isi);
		foreach ($ada as $i => $bar) {
			$ket = uxl_utf($bar['keterangan']);
			if ($i == 0) {
				$nama = rrt_umum_nama($ket);
			}
			# data lama belum menyimpan HM: perkiraannya butuh alokasi semua kegiatan
			if (strpos($ket, 'VRA ') !== false and strpos($ket, ' [HM ') === false) {
				$hanya = null;
			}
		}
		if (count($ada) == 0) {
			return null;
		}
		$h = uxl_tersimpan($p['jenis'], array($u), $p['tahun'], $hanya);
		$x = $h['umum'][$u][$p['kode']];
		return array('akun' => $p['kode'], 'nama' => $nama, 'tk' => round($x['TK'], 2), 'material' => round($x['MAT'], 2), 'kontrak' => round($x['KONTRAK'], 2), 'vrarp' => $p['jenis'] == 'KEBUN' ? 0 : round($x['VRA'], 2),
			'persen' => $x['persen'], 'vra' => $vra('UMUM'), 'rp' => array('TK' => round($x['TK'], 2), 'MAT' => round($x['MAT'], 2), 'VRA' => round($x['VRA'], 2), 'KONTRAK' => round($x['KONTRAK'], 2)));
	}

	$h = uxl_tersimpan($p['jenis'], array($u), $p['tahun'], $p['kode'] == '' ? '-' : $p['kode']);
	$tab = uxl_tab_fase();
	foreach ($h['biaya'] as $sheet => $x) {
		if ($tab[$sheet] != $p['fase'] or !isset($x[$u][$p['kode']])) {
			continue;
		}
		$b = $x[$u][$p['kode']];
		$req = isset($h['req'][$p['kode']]) ? $h['req'][$p['kode']] : null;
		$hasil = array('fase' => $p['fase'], 'kegiatan' => $p['kode'], 'nama' => $req === null ? '' : $req[1], 'akun' => $req === null ? '' : $req[2], 'tk' => $b['tk'], 'kontrak' => $b['kontrak'], 'fisik' => round(array_sum($b['fisik']), 5), 'rotasi' => $b['rotasi'], 'satuan' => $b['satuan'],
			'bulanfisik' => count($b['fisik']) == 12 ? array_values($b['fisik']) : array_fill(0, 12, 0), 'persen' => $b['persen'], 'material' => array(), 'vra' => $vra($p['fase']), 'rp' => array('TK' => $b['tk'], 'MAT' => 0, 'VRA' => 0, 'KONTRAK' => $b['kontrak']));
		foreach ($h['material'] as $m) {
			if ($m['fase'] == $p['fase'] and (string)$m['kegiatan'] === $p['kode']) {
				$hasil['material'][] = array('barang' => (string)$m['barang'], 'jumlah' => $m['butuh'], 'harga' => $m['harga'], 'bulan' => $m['bulan'] === null ? null : array_values($m['bulan']))
					+ (rrt_brg_kode($m['barang']) ? array('baru' => 1, 'nama' => isset($m['namabaru']) ? $m['namabaru'] : '', 'satuan' => isset($m['satbaru']) ? $m['satbaru'] : '', 'kelompok' => substr($m['barang'], 0, 3)) : array());
				$hasil['rp']['MAT'] += $m['rp'];
			}
		}
		list($syarat, $isi) = uxl_ubah_syarat($p);
		$bar = uxl_ambil("select ifnull(sum(a.rupiah),0) as rp from bgt_budget a where " . $syarat . " and a.kodebudget='VHC' and ifnull(a.kodevhc,'')<>''", $isi);
		$hasil['rp']['VRA'] = round($bar[0]['rp'], 2);
		$hasil['rp']['MAT'] = round($hasil['rp']['MAT'], 2);
		return $hasil;
	}
	return null;
}

# tanda isi tersimpan, supaya perubahan orang lain sejak form dibuka tidak tertimpa
function uxl_ubah_sidik($isi)
{
	return md5(json_encode($isi));
}

/* =====================================================================================
 * ISI FORM
 * ===================================================================================== */
function uxl_ubah_angka($x, $nama)
{
	if ($x === '' or $x === null) {
		return 0;
	}
	if (!is_numeric($x) or !is_finite((float)$x)) {
		throw new UxlException($nama . ' bukan angka.');
	}
	if ((float)$x < 0) {
		throw new UxlException($nama . ' tidak boleh negatif.');
	}
	return (float)$x;
}

function uxl_ubah_teks($x, $nama, $maks)
{
	if (!is_scalar($x) and $x !== null) {
		throw new UxlException($nama . ' tidak dikenal.');
	}
	$x = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$x));
	if (mb_strlen($x, 'UTF-8') > $maks) {
		throw new UxlException($nama . ' paling panjang ' . $maks . ' huruf.');
	}
	return $x;
}

# 12 angka, null bila tidak diisi sama sekali
function uxl_ubah_bulan($x, $nama)
{
	if (!is_array($x)) {
		return null;
	}
	$hasil = array();
	foreach (uxl_bulan() as $i => $b) {
		$hasil[] = uxl_ubah_angka(isset($x[$i]) ? $x[$i] : '', $nama . ' ' . ucfirst($b));
	}
	return array_sum($hasil) > 0 ? $hasil : null;
}

# isian form dari browser => bentuk yang sama dengan uxl_ubah_buka(), tanpa 'rp'
function uxl_ubah_isian($p)
{
	$x = json_decode(checkPostGet('isi', ''), true);
	if (!is_array($x)) {
		throw new UxlException('Isi form tidak terbaca, silakan buka lagi formnya.');
	}
	$ambil = function ($k) use ($x) {
		return isset($x[$k]) ? $x[$k] : null;
	};
	$daftar = function ($k) use ($x) {
		$isi = (isset($x[$k]) and is_array($x[$k])) ? array_values($x[$k]) : array();
		if (count($isi) > 300) {
			throw new UxlException('Baris rincian terlalu banyak.');
		}
		return $isi;
	};
	$vra = array();
	foreach ($daftar('vra') as $i => $b) {
		$n = 'VRA baris ' . ($i + 1);
		$b = is_array($b) ? $b + array('jenis' => '', 'vhc' => '', 'lokasi' => '', 'hm' => 0) : array('jenis' => '', 'vhc' => '', 'lokasi' => '', 'hm' => 0);
		$b = array('jenis' => uxl_ubah_teks($b['jenis'], $n, 30), 'vhc' => uxl_ubah_teks($b['vhc'], $n, 25), 'lokasi' => strtoupper(uxl_ubah_teks($b['lokasi'], $n, 10)), 'hm' => uxl_ubah_angka($b['hm'], $n . ' HM/KM'));
		if ($b['jenis'] == '') {
			throw new UxlException($n . ': kendaraan belum dipilih.');
		}
		if ($b['lokasi'] != $p['unit'] and ($p['bagian'] == 'UMUM' or !preg_match('/^' . $p['unit'] . '[A-Z0-9]{2}$/D', $b['lokasi']))) {
			throw new UxlException($n . ': lokasi harus unit ' . $p['unit'] . ($p['bagian'] == 'UMUM' ? '' : ' atau divisinya') . '.');
		}
		if ($b['hm'] <= 0) {
			throw new UxlException($n . ': HM/KM kosong, isi atau hapus barisnya.');
		}
		$k = $b['jenis'] . '|' . $b['vhc'] . '|' . $b['lokasi'];
		if (isset($vra[$k])) {
			throw new UxlException($n . ': kendaraan dan lokasi yang sama sudah ada, gabungkan HM/KM-nya.');
		}
		$vra[$k] = $b;
	}
	$vra = array_values($vra);
	if ($p['bagian'] == 'CAPEX') {
		$bulan = uxl_ubah_bulan($ambil('bulan'), 'Rp');
		$total = uxl_ubah_angka($ambil('qty'), 'Qty') * uxl_ubah_angka($ambil('harga'), 'Harga Satuan');
		if (abs(($bulan === null ? 0 : array_sum($bulan)) - $total) > UXL_TOLERANSI) {
			throw new UxlException($bulan === null ? 'Bulan beli belum dipilih.' : 'Jumlah Rp per bulan (' . uxl_n(array_sum($bulan)) . ') harus sama dengan Qty x Harga Satuan (' . uxl_n($total) . ').');
		}
		return array('akun' => uxl_ubah_teks($ambil('akun'), 'No Akun', 11), 'aset' => uxl_ubah_teks($ambil('aset'), 'Jenis Aset', 6), 'barang' => uxl_ubah_teks($ambil('barang'), 'Kode Barang', 12), 'barangbaru' => $ambil('barangbaru') ? 1 : 0, 'nama' => uxl_ubah_teks($ambil('nama'), 'Nama Item', 200),
			'spesifikasi' => uxl_ubah_teks($ambil('spesifikasi'), 'Spesifikasi', 200), 'kegunaan' => uxl_ubah_teks($ambil('kegunaan'), 'Keterangan Kegunaan', 300), 'qty' => uxl_ubah_angka($ambil('qty'), 'Qty'), 'harga' => uxl_ubah_angka($ambil('harga'), 'Harga Satuan'),
			'bulan' => $bulan === null ? array_fill(0, 12, 0) : $bulan);
	}
	$persen = uxl_ubah_bulan($ambil('persen'), '%');
	if ($p['bagian'] == 'UMUM') {
		return array('akun' => uxl_ubah_teks($ambil('akun'), 'No Akun', 11), 'akunbaru' => $ambil('akunbaru') ? 1 : 0, 'nama' => uxl_ubah_teks($ambil('nama'), 'Nama Akun', 100),
			'tk' => uxl_ubah_angka($ambil('tk'), 'Tenaga Kerja'), 'material' => uxl_ubah_angka($ambil('material'), 'Material'), 'kontrak' => uxl_ubah_angka($ambil('kontrak'), 'Kontrak'),
			'vrarp' => $p['jenis'] == 'KEBUN' ? 0 : uxl_ubah_angka($ambil('vrarp'), 'VRA'), 'persen' => $persen, 'vra' => $p['jenis'] == 'KEBUN' ? $vra : array());
	}
	$fase = uxl_ubah_teks($ambil('fase'), 'Fase', 5);
	if (!in_array($fase, uxl_ubah_fase(), true) or ($fase == 'BBT' and $p['unit'] != UXL_INTI)) {
		throw new UxlException('Fase belum dipilih.');
	}
	$bulan = uxl_ubah_bulan($ambil('bulanfisik'), 'Fisik');
	$hasil = array('fase' => $fase, 'kegiatan' => uxl_ubah_teks($ambil('kegiatan'), 'Kegiatan', 25), 'nama' => uxl_ubah_teks($ambil('nama'), 'Nama Kegiatan', 100), 'akun' => uxl_ubah_teks($ambil('akun'), 'No Akun', 11), 'tk' => uxl_ubah_angka($ambil('tk'), 'Tenaga Kerja'), 'kontrak' => uxl_ubah_angka($ambil('kontrak'), 'Kontrak'), 'fisik' => uxl_ubah_angka($ambil('fisik'), 'Fisik'),
		'rotasi' => uxl_ubah_angka($ambil('rotasi'), 'Rotasi'), 'satuan' => uxl_ubah_teks($ambil('satuan'), 'Satuan', 15), 'bulanfisik' => $bulan === null ? array_fill(0, 12, 0) : $bulan, 'persen' => $persen, 'material' => array(), 'vra' => $vra);
	if ($bulan !== null and abs(array_sum($bulan) - $hasil['fisik']) > 0.01) {
		throw new UxlException('Jumlah Fisik Jan-Des (' . uxl_n(array_sum($bulan), 2) . ') tidak sama dengan Fisik setahun (' . uxl_n($hasil['fisik'], 2) . ').');
	}
	$sudah = array();
	foreach ($daftar('material') as $i => $b) {
		$n = 'Material baris ' . ($i + 1);
		$kosong = array('barang' => '', 'jumlah' => 0, 'harga' => 0, 'bulan' => null, 'baru' => 0, 'nama' => '', 'satuan' => '', 'kelompok' => '');
		$b = is_array($b) ? $b + $kosong : $kosong;
		$b = array('barang' => uxl_ubah_teks($b['barang'], $n, 9), 'jumlah' => uxl_ubah_angka($b['jumlah'], $n . ' jumlah'), 'harga' => uxl_ubah_angka($b['harga'], $n . ' harga'), 'bulan' => uxl_ubah_bulan($b['bulan'], $n),
			'baru' => $b['baru'] ? 1 : 0, 'nama' => uxl_ubah_teks($b['nama'], $n . ' nama barang', 100), 'satuan' => uxl_ubah_teks($b['satuan'], $n . ' satuan', 15), 'kelompok' => uxl_ubah_teks($b['kelompok'], $n . ' kelompok barang', 3));
		if ($b['baru']) {
			# pengajuan baru (belum ada di sistem): kode dibuat saat disimpan, kecuali barang baru yang sudah punya kode
			if (!rrt_brg_kode($b['barang'])) {
				$b['barang'] = '';
			}
			if ($b['nama'] == '' or $b['satuan'] == '' or ($b['barang'] == '' and !preg_match('/^\d{3}$/', $b['kelompok']))) {
				throw new UxlException($n . ': barang baru, isi Nama Barang, Kelompok, dan Satuan.');
			}
		} else if ($b['barang'] == '' or rrt_brg_kode($b['barang'])) {
			throw new UxlException($n . ': barang belum dipilih. Barang yang belum ada di sistem: centang Pengajuan baru.');
		}
		if ($b['jumlah'] <= 0) {
			throw new UxlException($n . ': jumlah kosong, isi atau hapus barisnya.');
		}
		$k = $b['barang'] != '' ? $b['barang'] : 'baru|' . strtoupper($b['nama']);
		if (isset($sudah[$k])) {
			throw new UxlException($n . ': barang ' . ($b['barang'] != '' ? $b['barang'] : $b['nama']) . ' sudah ada di baris ' . $sudah[$k] . ', gabungkan jumlahnya.');
		}
		$sudah[$k] = $i + 1;
		$hasil['material'][] = $b;
	}
	return $hasil;
}

/* =====================================================================================
 * OLAH: memakai fungsi upload
 * ===================================================================================== */
# $ctx seperti buatan uxl_olah(), luasnya dibaca dari areal yang tersimpan
function uxl_ubah_ctx($p, $h, $waktu)
{
	$kebun = $p['jenis'] == 'KEBUN';
	$ctx = array('umum_error' => array(), 'umum_info' => array(), 'req' => array(), 'jmlerror' => 0, 'thn' => $p['tahun'], 'milik' => uxl_unit_user(), 'unit' => array(), 'jenis' => $p['jenis'], 'pakai' => array(), 'kosong' => array(), 'baru' => $kebun, 'inti' => false,
		'vra' => array(), 'trk' => array(), 'jam' => array(), 'kelompok' => array(), 'umum' => array(), 'kapital' => array(), 'blok' => array(), 'produksi' => array(), 'olah' => array(), 'planted' => array(), 'tb_ket' => array(), 'tb_lewat' => array(),
		'luas' => array('TM' => array(), 'TBM' => array(), 'TB' => array(), 'PLANTED' => array()), 'sheet' => array_fill_keys(array_keys(uxl_kolom_sheet()), array()), 'waktu' => $waktu);
	uxl_master($ctx);
	if (!$kebun) {
		return $ctx;
	}
	$u = $p['unit'];
	foreach (uxl_ambil("select b.kodeblok, b.statusblok, b.hathnini, b.lcthnini from bgt_blok b where b.tahunbudget=? and left(b.kodeblok,4)=? and " . uxl_syarat_blok() . " order by b.kodeblok", array($p['tahun'], $u, UXL_TANDA, UXL_TANDA)) as $bar) {
		if (($bar['statusblok'] == 'TM' or $bar['statusblok'] == 'TBM') and $bar['hathnini'] > 0) {
			$ctx['luas'][$bar['statusblok']][$u][$bar['kodeblok']] = (float)$bar['hathnini'];
			$ctx['luas']['PLANTED'][$u][$bar['kodeblok']] = (float)$bar['hathnini'];
		}
		if ($bar['lcthnini'] > 0) {
			$ctx['luas']['TB'][$u][$bar['kodeblok']] = (float)$bar['lcthnini'];
		}
	}
	# rencana TB yang belum punya kode blok: namanya di keterangan baris LC-TB. Luasnya sudah terbaca dari bgt_blok level divisi,
	# kecuali upload lama yang luasnya hanya ada di keterangan.
	$adadivisi = false;
	foreach (isset($ctx['luas']['TB'][$u]) ? $ctx['luas']['TB'][$u] : array() as $kode => $x) {
		$adadivisi = $adadivisi || strlen($kode) < 10;
	}
	foreach ($adadivisi ? uxl_areal_rencana($p['tahun'], $u) : array() as $x) {
		$ctx['tb_ket'][$x['wadah']][] = uxl_areal_rencana_ket($x);
	}
	foreach ($adadivisi ? array() : uxl_ambil("select a.kodeorg, max(a.keterangan) as keterangan from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.keterangan like 'Upload Excel LC-TB|%' and a.keterangan not like 'Upload Excel LC-TB|#REQ=%' group by a.kodeorg", array($p['tahun'], $u, UXL_TANDA)) as $bar) {
		list($ket) = rrt_req_pisah($bar['keterangan']); # kegiatan baru menulis kode requestnya di akhir keterangan
		$ket = explode(';', substr($ket, strlen('Upload Excel LC-TB|')));
		foreach ($ket as $x) {
			$x = explode('=', $x);
			if (count($x) == 4 and $x[2] > 0) {
				if (!isset($ctx['luas']['TB'][$u])) {
					$ctx['luas']['TB'][$u] = array();
				}
				uxl_tambah($ctx['luas']['TB'][$u], $bar['kodeorg'], (float)$x[2]);
			}
		}
		$ctx['tb_ket'][$bar['kodeorg']] = $ket;
	}
	foreach ($h['vra'] as $x) {
		$v = (string)$x['kodevhc'];
		$ctx['vra'][$v] = array('no' => 0, 'unit' => UXL_INTI, 'jenis' => $x['jenis'], 'nama' => $x['nama'], 'baru' => !isset($ctx['m']['vhc'][$v]), 'hm' => $x['hm'], 'total' => $x['total'], 'nilai' => $x['komponen'],
			'satuan' => isset($ctx['m']['vhc'][$v]) ? $ctx['m']['vhc'][$v]['satuan'] : 'HM', 'bulan' => array_fill(0, 12, 1));
	}
	return $ctx;
}

# satu sheet dengan isi $baris (judul => nilai), dibaca lewat uxl_baris_sheet() seperti sheet di file Excel
function uxl_ubah_sheet(&$ctx, $nama, $baris)
{
	$daftar = uxl_kolom_sheet();
	$kolom = $daftar[$nama];
	$judul = array_merge(array('tahun'), $kolom['teks'], $kolom['angka']);
	foreach ($baris as $b) {
		$judul = array_merge($judul, array_keys($b));
	}
	$judul = array_values(array_unique($judul));
	$isi = array(1 => $judul);
	foreach ($baris as $b) {
		$b['tahun'] = $ctx['thn'];
		$sel = array();
		foreach ($judul as $j) {
			$sel[] = isset($b[$j]) ? (string)$b[$j] : '';
		}
		$isi[] = $sel;
	}
	$ctx['sheet'][$nama] = uxl_baris_sheet($ctx, $nama, $isi, $kolom);
}

function uxl_ubah_kolom($awalan, $nilai, $bagi = 1)
{
	$hasil = array();
	foreach ($nilai === null ? array() : uxl_bulan() as $i => $b) {
		$hasil[$awalan . $b] = $nilai[$i] / $bagi;
	}
	return $hasil;
}

# isian form => $ctx siap ditulis. Hasil: array(rupiah per komponen, pesan salah, catatan)
function uxl_ubah_olah(&$ctx, $p, $x, $nama = '')
{
	$u = $p['unit'];
	$sheet = array('KEGIATAN' => 'Biaya_Kebun', 'UMUM' => 'Biaya_Umum', 'CAPEX' => 'Capex');
	$sheet = $sheet[$p['bagian']];
	$kode = '';
	if ($p['bagian'] == 'CAPEX') {
		uxl_ubah_sheet($ctx, $sheet, array(array('unit' => $u, 'no akun' => $x['akun'], 'jenis aset' => $x['aset'], 'kode barang' => $x['barang'], 'nama item' => $x['nama'], 'spesifikasi' => $x['spesifikasi'], 'keterangan kegunaan' => $x['kegunaan'],
			'qty' => $x['qty'], 'harga satuan' => $x['harga']) + uxl_ubah_kolom('rp ', $x['bulan'])));
		uxl_olah_capex($ctx);
	} else {
		$kegiatan = $p['bagian'] == 'KEGIATAN';
		$kode = $kegiatan ? $x['kegiatan'] : $x['akun'];
		$fase = $kegiatan ? $x['fase'] : 'UMUM';
		if ($kegiatan) {
			$b = (rrt_req_kode($kode) ? array('nama kegiatan' => isset($x['nama']) ? $x['nama'] : '', 'no akun' => isset($x['akun']) ? $x['akun'] : '') : array())
				+ array('unit' => $u, 'fase' => $fase, 'kode kegiatan' => $kode, 'satuan' => $x['satuan'], 'fisik' => $x['fisik'], 'rotasi' => $x['rotasi'], 'tk' => $x['tk'], 'kontrak' => $x['kontrak']) + uxl_ubah_kolom('fisik ', $x['bulanfisik']);
			$material = array();
			foreach ($x['material'] as $m) {
				$baru = !empty($m['baru']);
				$material[] = array('unit' => $u, 'fase' => $fase, 'kode kegiatan' => $kode, 'kode barang' => $m['barang'], 'kebutuhan 1 th' => $m['jumlah'], 'harga satuan' => $m['harga'],
					'nama barang' => $baru ? $m['nama'] : '', 'satuan' => $baru ? $m['satuan'] : '', 'kelompok barang' => $baru ? $m['kelompok'] : '') + uxl_ubah_kolom('kebutuhan ', $m['bulan']);
			}
			uxl_ubah_sheet($ctx, 'Material', $material);
		} else {
			$b = array('unit' => $u, 'no akun' => $kode, 'nama akun' => $nama, 'tk' => $x['tk'], 'material' => $x['material'], 'vra' => $x['vrarp'], 'kontrak' => $x['kontrak']);
		}
		uxl_ubah_sheet($ctx, $sheet, array($b + uxl_ubah_kolom('% ', $x['persen'], 100)));
		$alokasi = array();
		foreach ($x['vra'] as $v) {
			$k = $v['jenis'] . '|' . $v['vhc'];
			if (!isset($alokasi[$k])) {
				$alokasi[$k] = array('fase' => $fase, 'kode kegiatan' => $kode, 'kode input rat' => $v['jenis'], 'kode kendaraan' => $v['vhc']);
			}
			$alokasi[$k]['hm ' . strtolower($v['lokasi'])] = $v['hm'];
		}
		uxl_ubah_sheet($ctx, 'Alokasi_VRA', array_values($alokasi));
		uxl_olah_rinci($ctx);
		if ($kegiatan) {
			if ($fase == 'LC-TB' and !isset($ctx['luas']['TB'][$u])) {
				# upload lama belum menyimpan luas rencana TB per divisi. Biayanya dulu dibagi menurut luas itu, jadi perbandingannya sama.
				foreach (uxl_ambil("select a.kodeorg, sum(a.rupiah) as rp from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.keterangan='Upload Excel LC-TB' and length(a.kodeorg)=6 and a.kodebudget<>'VHC' group by a.kodeorg having rp>0", array($p['tahun'], $u, UXL_TANDA)) as $bar) {
					$ctx['luas']['TB'][$u][$bar['kodeorg']] = (float)$bar['rp'];
				}
			}
			uxl_olah_biaya($ctx);
		} else {
			uxl_olah_umum($ctx);
		}
	}
	$salah = $ctx['umum_error'];
	$info = array();
	$rp = array();
	foreach ($ctx['sheet'] as $n => $baris) {
		foreach ($baris as $b) {
			$awal = $n == 'Material' ? 'Material ' . $b['kode barang'] . ': ' : ($n == 'Alokasi_VRA' ? 'VRA ' . ($b['kode kendaraan'] != '' ? $b['kode kendaraan'] : $b['kode input rat']) . ': ' : '');
			foreach ($b['error'] as $e) {
				$salah[] = $awal . $e;
			}
			foreach ($b['info'] as $e) {
				if (strpos($e, 'No Akun diambil dari master') !== 0) { # form memang tidak meminta no akun kegiatan
					$info[] = $awal . $e;
				}
			}
			if ($n == $sheet) {
				if (isset($b['lewat'])) {
					$salah[] = 'Totalnya nol. Kalau baris ini tidak dipakai lagi, pakai ikon Hapus.';
				}
				$rp = $p['bagian'] == 'CAPEX' ? array('CAPEX' => round($b['total'], 2)) : array('TK' => round($b['tk'], 2), 'MAT' => round($b['material'], 2), 'VRA' => round($b['vra'], 2), 'KONTRAK' => round($b['kontrak'], 2));
			}
		}
	}
	if (count($rp) == 0 and count($salah) == 0) {
		$salah[] = 'Nilainya masih kosong.';
	}
	return array($rp, array_values(array_unique($salah)), array_values(array_unique($info)));
}

/* =====================================================================================
 * SIMPAN
 * ===================================================================================== */
# total tersimpan satu unit: array(rupiah biaya dan capex, jumlah baris yang sebarannya tidak cocok)
function uxl_ubah_total($p)
{
	$isi = array($p['tahun'], $p['unit'], UXL_TANDA);
	$a = uxl_ambil("select ifnull(sum(a.rupiah),0) as rp, sum(case when s.kunci is null or abs(s.rp01+s.rp02+s.rp03+s.rp04+s.rp05+s.rp06+s.rp07+s.rp08+s.rp09+s.rp10+s.rp11+s.rp12-a.rupiah)>1 then 1 else 0 end) as salah, count(*) as jml
		from bgt_budget a left join bgt_distribusi s on s.kunci=a.kunci where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.tipebudget<>'TRK'", $isi);
	$b = uxl_ambil("select ifnull(sum(hargatotal),0) as rp, count(*) as jml from bgt_kapital where tahunbudget=? and kodeunit=? and keterangan2=?", $isi);
	return array($a[0]['rp'] + $b[0]['rp'], (int)$a[0]['salah'], $a[0]['jml'] + $b[0]['jml']);
}

# HM per kendaraan yang tersimpan di satu baris
function uxl_ubah_jam($p)
{
	list($syarat, $isi) = uxl_ubah_syarat($p);
	$jam = array();
	if ($p['bagian'] == 'KEGIATAN') {
		foreach (uxl_ambil("select a.kodevhc, sum(a.jumlah) as jam from bgt_budget a where " . $syarat . " and a.kodebudget='VHC' and ifnull(a.kodevhc,'')<>'' group by a.kodevhc", $isi) as $bar) {
			$jam[(string)$bar['kodevhc']] = (float)$bar['jam'];
		}
	} else if ($p['bagian'] == 'UMUM') {
		foreach (uxl_ambil("select a.keterangan from bgt_budget a where " . $syarat, $isi) as $bar) {
			uxl_ubah_jam_ket($jam, $bar['keterangan']);
		}
	}
	return $jam;
}

# tambah HM yang tertulis di keterangan biaya umum, [HM kode=jam;kode=jam]
function uxl_ubah_jam_ket(&$jam, $ket)
{
	if (preg_match('/ \[HM ([^\[\]]+)\] \(/', $ket, $m)) {
		foreach (explode(';', $m[1]) as $x) {
			$x = explode('=', $x);
			if (count($x) == 2) {
				uxl_tambah($jam, $x[0], (float)$x[1]);
			}
		}
	}
}

/*
 * HM kendaraan unit inti yang dipakai unit plasma dicatat per unit di bgt_vhc_jam, sisanya di unit pemilik (lihat uxl_hasil_vra()).
 * Bila HM baris unit plasma berubah, selisihnya dipindahkan dari atau ke unit pemilik supaya total HM dan tarifnya tetap.
 * Hasil: catatan untuk user.
 */
function uxl_ubah_geser_jam($ctx, $p, $lama, $baru)
{
	$catatan = array();
	$kolom = array('jumlahjam');
	for ($i = 1; $i <= 12; $i++) {
		$kolom[] = sprintf('jam%02d', $i);
	}
	foreach ($lama + $baru as $v => $x) {
		$v = (string)$v;
		$beda = round((isset($baru[$v]) ? $baru[$v] : 0) - (isset($lama[$v]) ? $lama[$v] : 0), 5);
		$asal = isset($ctx['vra'][$v]) ? $ctx['vra'][$v]['unit'] : UXL_INTI;
		if (abs($beda) < 0.0001 or $asal == $p['unit']) {
			continue;
		}
		$ada = array();
		foreach (uxl_ambil("select j.* from bgt_vhc_jam j where j.tahunbudget=? and j.kodevhc=? and j.unitalokasi in (?,?) and j.tutup='0' and " . uxl_syarat_jam() . " for update", array($p['tahun'], $v, $asal, $p['unit'])) as $bar) {
			$ada[$bar['unitalokasi']] = $bar;
		}
		$dari = $beda > 0 ? $asal : $p['unit'];
		$ke = $beda > 0 ? $p['unit'] : $asal;
		$n = abs($beda);
		if (!isset($ada[$dari]) or $ada[$dari]['jumlahjam'] < $n - 0.001) {
			$catatan[] = 'HM ' . $v . ' per unit di Budget Traksi belum ikut berubah karena sisa HM ' . $dari . ' tidak cukup atau budget kendaraannya sudah ditutup.';
			continue;
		}
		$bagian = min(1, $n / $ada[$dari]['jumlahjam']);
		$set = $isi = array();
		foreach ($kolom as $k) {
			$set[] = $k . '=round(' . $k . '+?,5)';
			$isi[] = round($ada[$dari][$k] * $bagian, 5);
		}
		# lastupdate sengaja dipertahankan, lihat uxl_syarat_jam()
		$sql = "update bgt_vhc_jam set " . implode(',', $set) . ", lastupdate=lastupdate where tahunbudget=? and kodevhc=? and unitalokasi=?";
		if (isset($ada[$ke])) {
			uxl_query($sql, array_merge($isi, array($p['tahun'], $v, $ke)));
		} else {
			$b = $ada[$dari];
			uxl_query("insert into bgt_vhc_jam (tahunbudget,kodevhc,unitalokasi," . implode(',', $kolom) . ",kodetraksi,updateby,lastupdate,tutup) values (" . uxl_tanya(19) . ",0)", array_merge(array($p['tahun'], $v, $ke), $isi, array($b['kodetraksi'], $_SESSION['standard']['userid'], $b['lastupdate'])));
		}
		if ($ada[$dari]['jumlahjam'] - $n < 0.001) {
			uxl_query("delete from bgt_vhc_jam where tahunbudget=? and kodevhc=? and unitalokasi=?", array($p['tahun'], $v, $dari));
		} else {
			uxl_query($sql, array_merge(array_map(function ($x) {
				return -$x;
			}, $isi), array($p['tahun'], $v, $dari)));
		}
	}
	return $catatan;
}

# kendaraan di baris ini yang HM-nya dialokasikan melebihi budget kendaraannya, sama dengan catatan saat upload
function uxl_ubah_lebih_hm($ctx, $p, $jam)
{
	$vhc = array_map('strval', array_keys($jam));
	if (count($vhc) == 0) {
		return array();
	}
	$pakai = array();
	foreach (uxl_ambil("select a.kodevhc, sum(a.jumlah) as jam from bgt_budget a where a.tahunbudget=? and a.keterangan2=? and a.kodebudget='VHC' and a.kodevhc in (" . uxl_tanya(count($vhc)) . ") group by a.kodevhc", array_merge(array($p['tahun'], UXL_TANDA), $vhc)) as $bar) {
		uxl_tambah($pakai, (string)$bar['kodevhc'], (float)$bar['jam']);
	}
	foreach (uxl_ambil("select a.keterangan from bgt_budget a where a.tahunbudget=? and a.keterangan2=? and a.kodebudget='UMUM' and a.keterangan like '%[HM %'", array($p['tahun'], UXL_TANDA)) as $bar) {
		uxl_ubah_jam_ket($pakai, $bar['keterangan']);
	}
	$hasil = array();
	foreach ($vhc as $v) {
		if (isset($ctx['vra'][$v]) and isset($pakai[$v]) and $pakai[$v] > $ctx['vra'][$v]['hm'] + 0.5) {
			$hasil[] = 'HM/KM ' . $v . ' dialokasikan ' . uxl_n($pakai[$v], 2) . ', melebihi budget kendaraannya ' . uxl_n($ctx['vra'][$v]['hm'], 2) . '.';
		}
	}
	return $hasil;
}

/*
 * Jalankan satu perubahan di dalam transaksi yang sudah dibuka pemanggil. Dipakai dua kali: waktu menghitung total baru (lalu dibatalkan)
 * dan waktu menyimpan, jadi yang dilihat user sebelum menyetujui sama dengan yang disimpan.
 * Hasil: array(lama, baru, total unit lama, total unit baru, catatan)
 */
function uxl_ubah_jalan($p)
{
	$alasan = uxl_ubah_teks(checkPostGet('alasan', ''), 'Alasan', 200);
	uxl_query("select kodeorganisasi from organisasi where kodeorganisasi=? for update", array($p['unit']));
	$tutup = uxl_sudah_tutup($p['tahun'], array($p['unit']));
	if (count($tutup) > 0) {
		throw new UxlException('Budget ' . $p['tahun'] . ' unit ' . $p['unit'] . ' sudah ditutup (' . implode(', ', $tutup) . ').');
	}
	if (!uxl_ada_log()) {
		throw new UxlException('Tabel riwayat bgt_upload_log belum ada di database. Minta tim IT menjalankan sql/bgt_upload_log.sql dulu.');
	}
	$waktu = uxl_ubah_mulai($p);
	list($sebelum, , $jml) = uxl_ubah_total($p);

	$kerja = array();
	$catatan = array();
	$sidik = checkPostGet('sidik', '');
	if ($p['aksi'] == 'HAPUS') {
		# satu kegiatan di Rincian bisa berasal dari dua sheet fase
		$fase = array('');
		if ($p['bagian'] == 'KEGIATAN') {
			list($fase, $bibit) = uxl_ubah_fase_ada($p);
			$fase = array_keys($p['fase'] == '' ? $fase : array_intersect_key($fase, array($p['fase'] => 1)));
			if ($bibit > 0) {
				$catatan[] = 'Biaya bibit kegiatan ini Rp ' . uxl_n($bibit) . ' tidak ikut dihapus, ubah lewat sheet Kebutuhan_Bibit di Excel.';
			}
		}
		foreach ($fase as $f) {
			$q = array_merge($p, array('fase' => $f));
			$kerja[] = array($q, uxl_ubah_buka($q, $h), null, $h);
		}
	} else {
		$isian = uxl_ubah_isian($p);
		if ($p['bagian'] == 'CAPEX') {
			# capex: barang dipilih dari master, atau barang baru yang diberi kode request (newreq_) dan ditandai BARU
			if ($isian['barangbaru']) {
				if ($isian['nama'] == '') {
					throw new UxlException('Pengajuan baru: isi Nama Item.');
				}
				if (!rrt_req_kode($isian['barang'])) {
					$tmp = array('thn' => $p['tahun'], 'sheet' => array());
					$isian['barang'] = uxl_req_berikut($tmp);
				}
			} else if ($isian['barang'] == '' or rrt_req_kode($isian['barang'])) {
				throw new UxlException('Pilih Barang dari master barang, atau centang "Pengajuan baru (belum ada di sistem)".');
			}
		}
		if ($p['aksi'] == 'TAMBAH' and $p['bagian'] == 'KEGIATAN' and $isian['kegiatan'] == '' and $isian['nama'] != '') {
			# kegiatan baru yang belum ada di Setup Kegiatan: diberi kode request berikutnya, nama yang sama di unit ini tidak boleh dobel
			foreach (rrt_req_daftar($p['tahun'], array($p['unit'])) as $k => $x) {
				if (strcasecmp(trim(rrt_utf($x['namakegiatan'])), $isian['nama']) == 0) {
					throw new UxlException('Kegiatan baru "' . $isian['nama'] . '" sudah ada dengan kode request ' . $k . '. Ubah baris itu, atau pakai nama lain.');
				}
			}
			$tmp = array('thn' => $p['tahun'], 'sheet' => array());
			$isian['kegiatan'] = uxl_req_berikut($tmp);
		}
		if ($p['bagian'] == 'UMUM') {
			uxl_ubah_akun_baru($p, $isian);
		}
		if ($p['aksi'] == 'TAMBAH') {
			$p['kode'] = $p['bagian'] == 'CAPEX' ? '' : $isian[$p['bagian'] == 'KEGIATAN' ? 'kegiatan' : 'akun'];
			$p['fase'] = $p['bagian'] == 'KEGIATAN' ? $isian['fase'] : '';
			if ($p['bagian'] != 'CAPEX' and $p['kode'] == '') {
				throw new UxlException(($p['bagian'] == 'KEGIATAN' ? 'Kegiatan' : 'Akun') . ' belum dipilih.');
			}
		} else if ($p['bagian'] == 'KEGIATAN') {
			uxl_ubah_fase_ada($p);
			$pindah = $isian;
			$isian['kegiatan'] = $p['kode'];
			$isian['fase'] = $p['fase'];
		} else if ($p['bagian'] == 'UMUM') {
			$isian['akun'] = $p['kode'];
		}
		$persen = uxl_pindah_persen($p);
		if ($persen > 0) {
			# memindah ke kegiatan fase lain: baris asal dan baris tujuan ditulis dalam satu transaksi (lib/bgtFaseLama.php)
			list($kerja, $teks) = uxl_pindah_kerja($p, $pindah, $persen);
			$catatan[] = $teks . '.';
			$alasan = mb_substr($teks . ($alasan != '' ? '. ' . $alasan : ''), 0, 200, 'UTF-8');
		} else {
			$kerja[] = array($p, uxl_ubah_buka($p, $h), $isian, $h);
		}
	}
	if (count($kerja) == 0) {
		throw new UxlException('Baris ini sudah tidak ada. Muat ulang Rincian unit.');
	}

	$hasil = array('lama' => array(), 'baru' => array());
	$hapus = 0;
	foreach ($kerja as $i => $k) {
		list($q, $lama, $isian, $h) = $k;
		$aksi = isset($k[4]) ? $k[4] : $p['aksi'];
		if ($aksi == 'TAMBAH' and $lama !== null) {
			throw new UxlException(($q['bagian'] == 'KEGIATAN' ? 'Kegiatan ' . $q['kode'] . ' sudah ada di fase ' . $q['fase'] : 'Akun ' . $q['kode'] . ' sudah ada di Biaya Umum') . '. Ubah baris yang sudah ada itu.');
		}
		if ($aksi != 'TAMBAH' and $lama === null) {
			throw new UxlException('Baris ini sudah tidak ada. Muat ulang Rincian unit.');
		}
		if ($p['aksi'] == 'UBAH' and $i == 0 and $sidik !== uxl_ubah_sidik($lama)) {
			throw new UxlException('Baris ini sudah diubah orang lain sejak form dibuka. Tutup form lalu buka lagi.');
		}
		$ctx = uxl_ubah_ctx($q, $h === null ? uxl_tersimpan($q['jenis'], array($q['unit']), $q['tahun'], '-') : $h, $waktu);
		$rp = array();
		if ($isian !== null) {
			list($rp, $salah, $info) = uxl_ubah_olah($ctx, $q, $isian, $q['bagian'] != 'UMUM' ? '' : ($lama !== null ? $lama['nama'] : $isian['nama']));
			if (count($salah) > 0) {
				throw new UxlException(implode("\n", $salah));
			}
			$catatan = array_merge($catatan, $info);
			if ($q['bagian'] == 'UMUM') {
				$isian['nama'] = $lama !== null ? $lama['nama'] : (isset($ctx['m']['akun'][$q['kode']]) ? uxl_utf($ctx['m']['akun'][$q['kode']]['namaakun']) : $isian['nama']);
			}
		}
		$jamlama = $lama === null ? array() : uxl_ubah_jam($q);

		if ($lama !== null) {
			list($syarat, $isi) = uxl_ubah_syarat($q);
			if ($q['bagian'] == 'CAPEX') {
				$hapus += uxl_query("delete from bgt_kapital where " . $syarat, $isi)->rowCount();
			} else {
				uxl_query("delete s from bgt_distribusi s inner join bgt_budget a on a.kunci=s.kunci where " . $syarat, $isi);
				$hapus += uxl_query("delete a from bgt_budget a where " . $syarat, $isi)->rowCount();
			}
		}
		$jambaru = array();
		if ($isian !== null) {
			foreach ($ctx['jam'] as $x => $n) {
				uxl_tambah($jambaru, strtok($x, '|'), $n);
			}
			$ctx['jam'] = array();
			uxl_tulis($ctx);
			if ($q['bagian'] == 'CAPEX' and $lama !== null) {
				# nomor baris dipertahankan supaya urutannya tidak berubah
				uxl_query("update bgt_kapital set kunci=?, lastupdate=lastupdate where kunci=last_insert_id() and keterangan2=?", array($q['kode'], UXL_TANDA));
			}
		}
		if (count($jamlama) + count($jambaru) > 0) {
			$catatan = array_merge($catatan, uxl_ubah_geser_jam($ctx, $q, $jamlama, $jambaru), uxl_ubah_lebih_hm($ctx, $q, array_filter($jambaru, function ($n, $v) use ($jamlama) {
				return $n > (isset($jamlama[$v]) ? $jamlama[$v] : 0) + 0.001; # hanya yang HM-nya ditambah
			}, ARRAY_FILTER_USE_BOTH)));
		}
		foreach (array('lama' => $lama === null ? array() : $lama['rp'], 'baru' => $rp) as $s => $x) {
			foreach ($x as $komponen => $n) {
				uxl_tambah($hasil[$s], $komponen, $n);
			}
		}
		if ($isian !== null) {
			$isian['rp'] = $rp;
		}
		uxl_ubah_catat($q, $aksi, $lama, $isian, $alasan, $ctx);
	}

	list($sesudah, $salah, $jmlbaru) = uxl_ubah_total($p);
	if ($jmlbaru == 0) {
		throw new UxlException('Ini baris terakhir unit ' . $p['unit'] . '. Untuk mengosongkan budget unit, pakai ikon Hapus di daftar.');
	}
	if ($salah > 0 or abs(($sesudah - $sebelum) - (array_sum($hasil['baru']) - array_sum($hasil['lama']))) > 1) {
		throw new UxlException('Pemeriksaan akhir tidak cocok: total unit berubah di luar baris ini. Tidak ada yang disimpan.');
	}
	return array($hasil['lama'], $hasil['baru'], $sebelum, $sesudah, array_values(array_unique($catatan)));
}

function uxl_ubah_nama($q, $isi, $ctx)
{
	if ($q['bagian'] == 'CAPEX') {
		return $isi['nama'];
	}
	if ($q['bagian'] == 'UMUM') {
		return $isi['nama'];
	}
	if (rrt_req_kode($q['kode'])) {
		return '[BARU] ' . (isset($isi['nama']) ? $isi['nama'] : '');
	}
	return isset($ctx['m']['kegiatan'][$q['kode']]) ? trim(uxl_utf($ctx['m']['kegiatan'][$q['kode']]['namakegiatan'])) : '';
}

function uxl_ubah_catat($q, $aksi, $lama, $baru, $alasan, $ctx)
{
	$isi = $baru === null ? $lama : $baru;
	uxl_query("insert into bgt_upload_log (tahunbudget,kodeunit,bagian,aksi,fase,kode,nama,rplama,rpbaru,isilama,isibaru,alasan,updateby,waktu) values (" . uxl_tanya(13) . ",now())", array(
		$q['tahun'], $q['unit'], $q['bagian'], $aksi, $q['fase'], $q['bagian'] == 'CAPEX' ? $isi['akun'] : $q['kode'], uxl_db(mb_substr(uxl_ubah_nama($q, $isi, $ctx), 0, 200, 'UTF-8')),
		uxl_angka_db($lama === null ? 0 : array_sum($lama['rp'])), uxl_angka_db($baru === null ? 0 : array_sum($baru['rp'])),
		$lama === null ? null : json_encode($lama), $baru === null ? null : json_encode($baru), uxl_db($alasan), $_SESSION['standard']['userid']
	));
}

/* =====================================================================================
 * GANTI KODE KENDARAAN yang waktu budget disusun belum dibeli
 * ===================================================================================== */
# budget satu kode sementara: array(unit => rupiah yang dibebankan), nama, jenis, total biaya dan HM kendaraannya
function uxl_ganti_isi($p)
{
	$h = array('unit' => array(), 'nama' => '', 'jenis' => '', 'total' => 0, 'hm' => 0, 'baris' => 0);
	foreach (uxl_ambil("select left(a.kodeorg,4) as unit, a.tipebudget, max(a.keterangan) as keterangan, sum(a.rupiah) as rp, count(*) as jml from bgt_budget a where a.tahunbudget=? and a.kodevhc=? group by left(a.kodeorg,4), a.tipebudget", array($p['tahun'], $p['kode'])) as $bar) {
		uxl_tambah($h['unit'], $bar['unit'], $bar['tipebudget'] == 'TRK' ? 0 : (float)$bar['rp']);
		$h['baris'] += $bar['jml'];
		if ($bar['tipebudget'] == 'TRK') {
			$ket = explode('|', uxl_utf((string)$bar['keterangan']));
			$h['total'] += $bar['rp'];
			if ($bar['unit'] == $p['unit'] and count($ket) >= 4) {
				$h['jenis'] = $ket[2];
				$h['nama'] = $ket[3];
			}
		}
	}
	if ($h['jenis'] == '') {
		throw new UxlException('Budget kendaraan ' . $p['kode'] . ' tahun ' . $p['tahun'] . ' tidak ditemukan di unit ' . $p['unit'] . '. Muat ulang Rincian unit.');
	}
	foreach (uxl_ambil("select unitalokasi, jumlahjam from bgt_vhc_jam where tahunbudget=? and kodevhc=?", array($p['tahun'], $p['kode'])) as $bar) {
		uxl_tambah($h['unit'], $bar['unitalokasi'], 0);
		$h['hm'] += $bar['jumlahjam'];
	}
	# Biaya Umum menyimpan kendaraannya di keterangan
	foreach (uxl_ambil("select distinct left(a.kodeorg,4) as unit from bgt_budget a where a.tahunbudget=? and a.keterangan2=? and a.kodebudget='UMUM' and a.keterangan like ?", array($p['tahun'], UXL_TANDA, '% [HM %' . $p['kode'] . '=%')) as $bar) {
		uxl_tambah($h['unit'], $bar['unit'], 0);
	}
	ksort($h['unit']);
	return $h;
}

# Cukup akses ke unit pemilik kendaraan (uxl_param_unit() dan uxl_ganti_isi()), walau kodenya ikut berubah di unit pemakai lain.
# Boleh juga setelah budget ditutup, karena kendaraannya biasanya baru datang sesudah itu dan angkanya tidak berubah. Hasil: unit yang sudah ditutup.
function uxl_ganti_tutup($p, $h)
{
	$hasil = array();
	foreach (uxl_sudah_tutup($p['tahun'], array_map('strval', array_keys($h['unit']))) as $x) {
		$hasil[substr($x, -4)] = substr($x, -4);
	}
	ksort($hasil);
	return array_values($hasil);
}

# kendaraan di master milik unit ini. $kode kosong = semua yang aktif dan belum punya budget tahun itu.
function uxl_ganti_master($p, $kode = '')
{
	return uxl_ambil("select v.kodevhc, v.nopol, v.detailvhc, v.status, v.jenisvhc, v.kodetraksi, left(if(v.kodetraksi<>'',v.kodetraksi,v.kodeorg),4) as unit, if(v.kelompokvhc='KD','KM','HM') as satuan, j.namajenisvhc
		from vhc_5master v left join vhc_5jenisvhc j on j.jenisvhc=v.jenisvhc where " . ($kode != '' ? 'v.kodevhc=?' : "left(if(v.kodetraksi<>'',v.kodetraksi,v.kodeorg),4)=? and v.status='1'
		and not exists (select 1 from bgt_budget a where a.tahunbudget=? and a.kodevhc=v.kodevhc) and not exists (select 1 from bgt_vhc_jam b where b.tahunbudget=? and b.kodevhc=v.kodevhc)") . " order by v.kodevhc",
		$kode != '' ? array($kode) : array($p['unit'], $p['tahun'], $p['tahun']));
}

function uxl_ganti_nama($bar)
{
	return implode(', ', array_filter(array(trim(uxl_utf((string)$bar['namajenisvhc'])), trim(preg_replace('/\s+/', ' ', uxl_utf((string)$bar['detailvhc']))), trim(uxl_utf((string)$bar['nopol']))), 'strlen'));
}

function uxl_ganti_form($p)
{
	$h = uxl_ganti_isi($p);
	$hasil = array('bagian' => 'VRA', 'tahun' => $p['tahun'], 'unit' => $p['unit'], 'kode' => $p['kode'], 'nama' => $h['nama'], 'jenis' => $h['jenis'], 'total' => $h['total'], 'hm' => $h['hm'], 'pakai' => array_map('strval', array_keys($h['unit'])), 'vhc' => array());
	foreach (uxl_ganti_master($p) as $bar) {
		$hasil['vhc'][] = array((string)$bar['kodevhc'], uxl_ganti_nama($bar));
	}
	return $hasil;
}

/*
 * Ganti kode sementara di semua tabel budget tahun itu, dalam transaksi yang sudah dibuka pemanggil. bgt_distribusi ikut lewat kunci.
 * Kode asli yang sudah punya budget ditolak, tidak digabung. lastupdate dipertahankan, lihat uxl_syarat_jam().
 */
function uxl_ganti_jalan($p)
{
	$alasan = uxl_ubah_teks(checkPostGet('alasan', ''), 'Alasan', 200);
	$baru = checkPostGet('kodebaru', '');
	if (!is_string($baru) or !preg_match('/^[A-Za-z0-9\-]{1,20}$/D', $baru)) {
		throw new UxlException('Kode kendaraan asli belum dipilih.');
	}
	$log = uxl_ambil("select column_type as tipe from information_schema.columns where table_schema=database() and table_name='bgt_upload_log' and column_name='bagian'");
	if (count($log) == 0 or strpos($log[0]['tipe'], "'VRA'") === false) {
		throw new UxlException('Tabel riwayat bgt_upload_log belum ada atau belum versi terbaru. Minta tim IT menjalankan sql/bgt_upload_log.sql dulu.');
	}
	uxl_query("select kodeorganisasi from organisasi where induk=? order by kodeorganisasi for update", array(UXL_PT));
	$h = uxl_ganti_isi($p);
	$tutup = uxl_ganti_tutup($p, $h);

	$v = uxl_ganti_master($p, $baru);
	if (count($v) == 0) {
		throw new UxlException('Kendaraan ' . $baru . ' tidak ada di master kendaraan.');
	}
	$v = $v[0];
	$baru = (string)$v['kodevhc'];
	if ($v['status'] != '1') {
		throw new UxlException('Kendaraan ' . $baru . ' tidak aktif.');
	}
	if ($v['unit'] !== $p['unit']) {
		throw new UxlException('Kendaraan ' . $baru . ' milik unit ' . $v['unit'] . ', bukan ' . $p['unit'] . '.');
	}
	$ada = uxl_ambil("select (select count(*) from bgt_budget where tahunbudget=? and kodevhc=?) + (select count(*) from bgt_vhc_jam where tahunbudget=? and kodevhc=?)
		+ (select count(*) from bgt_budget where tahunbudget=? and keterangan2=? and kodebudget='UMUM' and (keterangan like ? or keterangan like ?)) as jml",
		array($p['tahun'], $baru, $p['tahun'], $baru, $p['tahun'], UXL_TANDA, '% [HM ' . $baru . '=%', '% [HM %;' . $baru . '=%'));
	if ($ada[0]['jml'] > 0) {
		throw new UxlException('Kendaraan ' . $baru . ' sudah punya budget tahun ' . $p['tahun'] . ', jadi tidak bisa dipakai untuk mengganti ' . $p['kode'] . '. Pilih kendaraan lain.');
	}

	$jumlah = function () use ($p) {
		$a = uxl_ambil("select count(*) as jml, ifnull(sum(rupiah),0) as rp, ifnull(sum(tutup='1'),0) as tutup from bgt_budget where tahunbudget=?", array($p['tahun']));
		$b = uxl_ambil("select count(*) as jml, ifnull(sum(jumlahjam),0) as jam, ifnull(sum(tutup),0) as tutup from bgt_vhc_jam where tahunbudget=?", array($p['tahun']));
		return array($a[0]['jml'], $a[0]['rp'], $b[0]['jml'], $b[0]['jam'], $a[0]['tutup'] . '|' . $b[0]['tutup']);
	};
	$sebelum = $jumlah();
	$traksi = trim((string)$v['kodetraksi']) != '' ? trim($v['kodetraksi']) : $p['unit'] . 'TK';
	# Budget Traksi mengikuti traksi di master. Nama di keterangan dikosongkan karena sekarang diambil dari master, sama dengan upload.
	uxl_query("update bgt_budget set kodeorg=?, keterangan=concat(substring_index(keterangan,'|',3),'|'), lastupdate=lastupdate where tahunbudget=? and kodevhc=? and tipebudget='TRK' and keterangan2=? and keterangan like 'Upload Excel VRA|%'", array($traksi, $p['tahun'], $p['kode'], UXL_TANDA));
	uxl_query("update bgt_budget set satuanj=?, lastupdate=lastupdate where tahunbudget=? and kodevhc=? and tipebudget<>'TRK' and kodebudget='VHC'", array($v['satuan'], $p['tahun'], $p['kode']));
	uxl_query("update bgt_budget set kodevhc=?, lastupdate=lastupdate where tahunbudget=? and kodevhc=?", array($baru, $p['tahun'], $p['kode']));
	uxl_query("update bgt_budget set keterangan=replace(replace(keterangan,?,?),?,?), lastupdate=lastupdate where tahunbudget=? and keterangan2=? and kodebudget='UMUM' and keterangan like ?",
		array('[HM ' . $p['kode'] . '=', '[HM ' . $baru . '=', ';' . $p['kode'] . '=', ';' . $baru . '=', $p['tahun'], UXL_TANDA, '% [HM %' . $p['kode'] . '=%'));
	uxl_query("update bgt_vhc_jam set kodevhc=?, kodetraksi=?, lastupdate=lastupdate where tahunbudget=? and kodevhc=?", array($baru, $traksi, $p['tahun'], $p['kode']));

	$sesudah = $jumlah();
	$sisa = uxl_ambil("select (select count(*) from bgt_budget where tahunbudget=? and kodevhc=?) + (select count(*) from bgt_vhc_jam where tahunbudget=? and kodevhc=?) + (select count(*) from bgt_budget where tahunbudget=? and keterangan2=? and kodebudget='UMUM' and keterangan like ?) as jml",
		array($p['tahun'], $p['kode'], $p['tahun'], $p['kode'], $p['tahun'], UXL_TANDA, '% [HM %' . $p['kode'] . '=%'));
	if ($sisa[0]['jml'] > 0 or $sebelum[0] != $sesudah[0] or $sebelum[2] != $sesudah[2] or $sebelum[4] !== $sesudah[4] or abs($sebelum[1] - $sesudah[1]) > 1 or abs($sebelum[3] - $sesudah[3]) > 0.01) {
		throw new UxlException('Pemeriksaan akhir tidak cocok. Tidak ada yang disimpan.');
	}
	$nama = uxl_ganti_nama($v);
	foreach ($h['unit'] as $u => $rp) {
		uxl_query("insert into bgt_upload_log (tahunbudget,kodeunit,bagian,aksi,fase,kode,nama,rplama,rpbaru,isilama,isibaru,alasan,updateby,waktu) values (" . uxl_tanya(13) . ",now())", array($p['tahun'], $u, 'VRA', 'UBAH', '', $p['kode'], uxl_db(mb_substr($h['nama'], 0, 200, 'UTF-8')),
			uxl_angka_db($rp), uxl_angka_db($rp), json_encode(array('kendaraan' => $p['kode'], 'nama' => $h['nama'])), json_encode(array('kendaraan' => $baru, 'nama' => $nama) + (in_array((string)$u, $tutup, true) ? array('status' => 'Diganti setelah budget unit ini ditutup') : array())), uxl_db($alasan), $_SESSION['standard']['userid']));
	}
	$catatan = array();
	if (count($tutup) > 0) {
		$catatan[] = 'Budget unit ' . implode(', ', $tutup) . ' sudah ditutup. Hanya kode kendaraannya yang diganti, budgetnya tetap tertutup.';
	}
	$jenis = rrt_jenis_alat($v['jenisvhc'], (string)$v['detailvhc']);
	if ($jenis != $h['jenis']) {
		$catatan[] = 'Jenis di budget ' . $h['jenis'] . ', sedangkan ' . $baru . ' di master termasuk ' . $jenis . '. Budgetnya tetap tercatat sebagai ' . $h['jenis'] . '. Pastikan kendaraannya benar.';
	}
	if ($v['satuan'] != 'HM') {
		$catatan[] = 'Kendaraan ini memakai satuan ' . $v['satuan'] . '. Angkanya tetap, hanya satuannya yang berubah dari HM.';
	}
	return $h + array('baru' => $baru, 'namabaru' => $nama, 'catatan' => $catatan);
}

/* =====================================================================================
 * GANTI KODE REQUEST kegiatan baru ke kode kegiatan asli (setelah kegiatannya dibuat di Setup Kegiatan)
 * ===================================================================================== */
# baris budget satu kode request di unit itu
function uxl_req_baris($p)
{
	return uxl_ambil("select a.kunci, a.kodeorg, a.kodebudget, a.noakun, a.kodebarang, a.kodevhc, a.keterangan, a.rupiah from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.pta='BGT' and " . rrt_req_sql('a') . "=?",
		array($p['tahun'], $p['unit'], UXL_TANDA, $p['kode']));
}

function uxl_req_form($p)
{
	$tutup = uxl_sudah_tutup($p['tahun'], array($p['unit']));
	if (count($tutup) > 0) {
		throw new UxlException('Budget ' . $p['tahun'] . ' unit ' . $p['unit'] . ' sudah ditutup (' . implode(', ', $tutup) . ').');
	}
	$daftar = rrt_req_daftar($p['tahun'], array($p['unit']));
	if (!isset($daftar[$p['kode']])) {
		throw new UxlException('Kegiatan ' . $p['kode'] . ' tidak ada di budget unit ' . $p['unit'] . '. Muat ulang Rincian unit.');
	}
	$req = $daftar[$p['kode']];
	$rp = 0;
	foreach (uxl_req_baris($p) as $bar) {
		$rp += $bar['rupiah'];
	}
	$kel = array('PNN' => 'PNN', 'TM' => 'TM', 'TBM' => 'TBM', 'TB' => 'LC-TB', 'BBT' => 'BBT');
	$pilih = array(array(), array());
	foreach (uxl_ambil("select kodekegiatan, max(namakegiatan) as nama, max(noakun) as noakun, min(kelompok) as kelompok from setup_kegiatan where status='1' group by kodekegiatan order by kodekegiatan") as $bar) {
		if (isset($kel[$bar['kelompok']])) {
			$pilih[trim((string)$bar['noakun']) == (string)$req['noakun'] ? 0 : 1][] = array((string)$bar['kodekegiatan'], trim(uxl_utf($bar['nama'])), trim((string)$bar['noakun']), $kel[$bar['kelompok']]);
		}
	}
	return array('tahun' => $p['tahun'], 'unit' => $p['unit'], 'kode' => $p['kode'], 'nama' => rrt_utf($req['namakegiatan']), 'akun' => (string)$req['noakun'], 'fase' => $req['kelompok'] == 'TB' ? 'LC-TB' : $req['kelompok'], 'rp' => round($rp, 2),
		'kegiatan' => array_merge($pilih[0], $pilih[1]));
}

# ganti di dalam transaksi pemanggil. Hasil: array(rupiah, jumlah baris, catatan, nama kegiatan asli)
function uxl_req_ganti_jalan($p)
{
	$alasan = uxl_ubah_teks(checkPostGet('alasan', ''), 'Alasan', 200);
	$baru = checkPostGet('kodebaru', '');
	if (!is_string($baru) or !preg_match('/^[A-Za-z0-9\-]{1,12}$/D', $baru)) {
		throw new UxlException('Kode kegiatan asli belum dipilih.');
	}
	uxl_query("select kodeorganisasi from organisasi where kodeorganisasi=? for update", array($p['unit']));
	$tutup = uxl_sudah_tutup($p['tahun'], array($p['unit']));
	if (count($tutup) > 0) {
		throw new UxlException('Budget ' . $p['tahun'] . ' unit ' . $p['unit'] . ' sudah ditutup (' . implode(', ', $tutup) . ').');
	}
	if (!uxl_ada_log()) {
		throw new UxlException('Tabel riwayat bgt_upload_log belum ada di database. Minta tim IT menjalankan sql/bgt_upload_log.sql dulu.');
	}
	$m = uxl_ambil("select kodekegiatan, max(namakegiatan) as nama, max(noakun) as noakun, min(kelompok) as kelompok, max(status) as status from setup_kegiatan where kodekegiatan=? group by kodekegiatan", array($baru));
	if (count($m) == 0 or $m[0]['status'] != '1') {
		throw new UxlException('Kegiatan ' . $baru . ' tidak ada atau tidak aktif di Setup Kegiatan.');
	}
	$m = $m[0];
	$akun = trim((string)$m['noakun']);
	$baris = uxl_req_baris($p);
	if (count($baris) == 0) {
		throw new UxlException('Kegiatan ' . $p['kode'] . ' tidak ada di budget unit ' . $p['unit'] . '. Muat ulang Rincian unit.');
	}
	$catatan = array();
	$aruskas = '';
	$ak = uxl_ambil("select min(a.noaruskas) as noaruskas from keu_5aruskas a inner join keu_5aruskas_detail b on a.noaruskas=b.noaruskas where a.tipetransaksi='K' and a.level='3' and a.status='1' and b.noakun=? having count(distinct a.noaruskas)=1", array($akun));
	if (count($ak) > 0) {
		$aruskas = (string)$ak[0]['noaruskas'];
	}
	$kel = array('PNN' => 'PNN', 'TM' => 'TM', 'TBM' => 'TBM', 'LC-TB' => 'TB', 'BBT' => 'BBT');
	$rp = 0;
	$akunlama = array();
	foreach ($baris as $b) {
		list($ket) = rrt_req_pisah($b['keterangan']);
		$fase = strtok(substr($ket, strlen('Upload Excel ')), '|,');
		if (isset($kel[$fase]) and $kel[$fase] != $m['kelompok']) {
			$catatan['fase'] = 'Kegiatan ' . $baru . ' di Setup Kegiatan termasuk ' . $m['kelompok'] . ', sedangkan budget ini di fase ' . $fase . '. Budgetnya tetap di fase ' . $fase . '.';
		}
		$akunlama[(string)$b['noakun']] = 1;
		$ada = uxl_ambil("select count(*) as jml from bgt_budget where tahunbudget=? and kodeorg=? and kodebudget=? and kegiatan=? and noakun=? and ifnull(kodebarang,'')=? and ifnull(kodevhc,'')=?",
			array($p['tahun'], $b['kodeorg'], $b['kodebudget'], $baru, $akun, (string)$b['kodebarang'], (string)$b['kodevhc']));
		if ($ada[0]['jml'] > 0) {
			throw new UxlException('Kegiatan ' . $baru . ' sudah punya budget di ' . $b['kodeorg'] . ' dengan komponen yang sama. Gabungkan lewat Excel (tarik Excel, pindahkan angkanya ke baris ' . $baru . ', hapus baris ' . $p['kode'] . ', upload ulang), atau pilih kegiatan lain.');
		}
		uxl_query("update bgt_budget set kegiatan=?, noakun=?, aruskas=if(kodebudget='VHC',aruskas,?), keterangan=?, lastupdate=lastupdate where kunci=?", array($baru, $akun, $aruskas, $ket, $b['kunci']));
		$rp += $b['rupiah'];
	}
	unset($akunlama[$akun]);
	if (count($akunlama) > 0) {
		$catatan['akun'] = 'No Akun berubah dari ' . implode(', ', array_keys($akunlama)) . ' ke ' . $akun . ' (akun kegiatan ' . $baru . ' di Setup Kegiatan). Biayanya pindah akun di laporan.';
	}
	if (count(uxl_req_baris($p)) > 0) {
		throw new UxlException('Pemeriksaan akhir tidak cocok. Tidak ada yang disimpan.');
	}
	$nama = trim(uxl_utf($m['nama']));
	$req = rrt_req_pisah($baris[0]['keterangan']);
	uxl_query("insert into bgt_upload_log (tahunbudget,kodeunit,bagian,aksi,fase,kode,nama,rplama,rpbaru,isilama,isibaru,alasan,updateby,waktu) values (" . uxl_tanya(13) . ",now())", array($p['tahun'], $p['unit'], 'KEGIATAN', 'UBAH', '', $baru,
		uxl_db(mb_substr('Ganti kode ' . $p['kode'] . ' ke ' . $baru . ' ' . $nama, 0, 200, 'UTF-8')), uxl_angka_db($rp), uxl_angka_db($rp),
		json_encode(array('kegiatan' => $p['kode'], 'nama' => rrt_utf($req[2]), 'akun' => implode(', ', array_keys($akunlama + array($akun => 1))))), json_encode(array('kegiatan' => $baru, 'nama' => $nama, 'akun' => $akun)), uxl_db($alasan), $_SESSION['standard']['userid']));
	return array($rp, count($baris), array_values($catatan), $nama, $akun);
}

function uxl_req_ganti_html($p, $x)
{
	list($rp, $jml, $catatan, $nama, $akun) = $x;
	$h = '<p style="margin:0 0 6px;">Kegiatan ' . uxl_h($p['kode']) . ' diganti menjadi <b>' . uxl_h(checkPostGet('kodebaru', '') . ' - ' . $nama) . '</b> (akun ' . uxl_h($akun) . ') di budget ' . $p['tahun'] . ' unit ' . uxl_h($p['unit']) . ': ' . uxl_n($jml) . ' baris, Rp ' . uxl_n($rp) . '. Rupiah tidak berubah, tanda BARU hilang.</p>';
	foreach ($catatan as $c) {
		$h .= "<div style='padding:6px;margin:6px 0;background-color:#FCF3CF;color:#7D6608;'>" . uxl_h($c) . '</div>';
	}
	return $h;
}

function uxl_ganti_html($p, $x)
{
	$h = "<table class=sortable cellspacing=1 cellpadding=5 border=0 width=100%><thead><tr class=rowheader><th align=center></th><th align=center>Lama</th><th align=center>Baru</th></tr></thead><tbody>";
	foreach (array(array('Kode', $p['kode'], $x['baru']), array('Nama', $x['nama'], $x['namabaru']), array('Total Biaya (Rp)', uxl_n($x['total']), uxl_n($x['total'])), array('Total HM, KM', uxl_n($x['hm'], 2), uxl_n($x['hm'], 2))) as $b) {
		$h .= '<tr class=rowcontent><td nowrap>' . $b[0] . '</td><td>' . uxl_h($b[1]) . '</td><td>' . uxl_h($b[2]) . '</td></tr>';
	}
	$h .= '</tbody></table><p style="margin:6px 0;">Diganti di budget ' . $p['tahun'] . ' unit ' . uxl_h(implode(', ', array_keys($x['unit']))) . '. Rupiah dan HM tidak berubah.</p>';
	foreach ($x['catatan'] as $c) {
		$h .= "<div style='padding:6px;margin:6px 0;background-color:#FCF3CF;color:#7D6608;'>" . uxl_h($c) . '</div>';
	}
	return $h;
}

/* =====================================================================================
 * TAMPILAN
 * ===================================================================================== */
# total lama, baru, dan selisih sebelum user menyetujui
function uxl_ubah_html($p, $x)
{
	list($lama, $baru, $sebelum, $sesudah, $catatan) = $x;
	$nama = array('TK' => 'Tenaga Kerja', 'MAT' => 'Material', 'VRA' => 'VRA', 'KONTRAK' => 'Kontrak', 'CAPEX' => 'Capex');
	$baris = array();
	foreach ($nama as $k => $n) {
		$a = isset($lama[$k]) ? $lama[$k] : 0;
		$b = isset($baru[$k]) ? $baru[$k] : 0;
		if ($a != 0 or $b != 0) {
			$baris[] = array($n, $a, $b, false);
		}
	}
	if (count($baris) > 1) {
		$baris[] = array('Total baris ini', array_sum($lama), array_sum($baru), true);
	}
	$baris[] = array('Total unit ' . $p['unit'], $sebelum, $sesudah, true);
	$h = "<table class=sortable cellspacing=1 cellpadding=5 border=0 width=100%><thead><tr class=rowheader><th align=center>(Rp)</th><th align=center>Lama</th><th align=center>Baru</th><th align=center>Selisih</th></tr></thead><tbody>";
	foreach ($baris as $b) {
		$beda = round($b[2] - $b[1], 2);
		$h .= '<tr class=rowcontent' . ($b[3] ? " style='font-weight:bold;'" : '') . '><td>' . uxl_h($b[0]) . '</td><td align=right nowrap>' . uxl_n($b[1]) . '</td><td align=right nowrap>' . uxl_n($b[2]) . "</td><td align=right nowrap style='color:" . ($beda < 0 ? '#990000' : '#145A32') . ";'>" . ($beda > 0 ? '+' : '') . (abs($beda) < 0.5 ? '0' : uxl_n($beda)) . '</td></tr>';
	}
	$h .= '</tbody></table>';
	if (count($catatan) > 0) {
		$h .= "<div style='padding:6px;margin:6px 0;background-color:#FCF3CF;color:#7D6608;max-height:120px;overflow:auto;'>";
		foreach ($catatan as $c) {
			$h .= '- ' . uxl_h($c) . '<br>';
		}
		$h .= '</div>';
	}
	return $h;
}

# data yang dibutuhkan form di js
function uxl_ubah_form($p)
{
	$tutup = uxl_sudah_tutup($p['tahun'], array($p['unit']));
	if (count($tutup) > 0) {
		throw new UxlException('Budget ' . $p['tahun'] . ' unit ' . $p['unit'] . ' sudah ditutup (' . implode(', ', $tutup) . ').');
	}
	uxl_ubah_mulai($p);
	$hasil = array('tahun' => $p['tahun'], 'unit' => $p['unit'], 'jenis' => $p['jenis'], 'bagian' => $p['bagian'], 'aksi' => $p['aksi'], 'kode' => $p['kode'], 'judul' => '', 'catatan' => array(), 'fase' => array(), 'isi' => null, 'sidik' => '');
	$h = null;
	if ($p['aksi'] == 'UBAH') {
		if ($p['bagian'] == 'KEGIATAN') {
			list($fase, $bibit) = uxl_ubah_fase_ada($p);
			if (count($fase) == 0) {
				throw new UxlException($bibit > 0 ? 'Kegiatan ini hanya berisi bibit. Ubah lewat sheet Kebutuhan_Bibit di Excel.' : 'Baris ini sudah tidak ada. Muat ulang Rincian unit.');
			}
			if ($p['fase'] == '' or !isset($fase[$p['fase']])) {
				$p['fase'] = (string)key($fase);
			}
			foreach ($fase as $f => $rp) {
				$hasil['fase'][] = array($f, $f . ' (Rp ' . uxl_n($rp) . ')');
			}
			if ($bibit > 0) {
				$hasil['catatan'][] = 'Biaya bibit kegiatan ini Rp ' . uxl_n($bibit) . ' tidak tampil di sini, ubah lewat sheet Kebutuhan_Bibit di Excel.';
			}
		}
		$hasil['isi'] = uxl_ubah_buka($p, $h);
		if ($hasil['isi'] === null) {
			throw new UxlException('Baris ini sudah tidak ada. Muat ulang Rincian unit.');
		}
		$hasil['sidik'] = uxl_ubah_sidik($hasil['isi']);
		$persen = uxl_pindah_persen($p);
		if ($persen > 0) {
			$hasil['pindah'] = $persen;
			$hasil['asal'] = $p['fase'];
			$hasil['isi'] = uxl_pindah_skala($hasil['isi'], $persen / 100);
		}
	}
	if ($h === null) {
		$h = uxl_tersimpan($p['jenis'], array($p['unit']), $p['tahun'], '-');
	}
	$hasil['pilihfase'] = $p['fase'];

	if ($p['bagian'] == 'KEGIATAN') {
		# kelompok barang untuk material pengajuan baru = kode budget M-xxx yang aktif
		$hasil['kelompokbarang'] = array();
		foreach (uxl_ambil("select kodebudget, nama from bgt_kode where kodebudget like 'M-___' and status='1' order by kodebudget") as $bar) {
			$hasil['kelompokbarang'][] = array(substr($bar['kodebudget'], 2), trim(uxl_utf($bar['nama'])));
		}
		$kel = array('PNN' => 'PNN', 'TM' => 'TM', 'TBM' => 'TBM', 'LC-TB' => 'TB', 'BBT' => 'BBT');
		if ($p['unit'] != UXL_INTI) {
			unset($kel['BBT']);
		}
		$balik = array_flip($kel);
		if ($p['aksi'] == 'TAMBAH' or isset($hasil['pindah'])) {
			$hasil['fase'] = array();
			foreach ($kel as $f => $x) {
				$hasil['fase'][] = array($f, $f);
			}
			$hasil['kegiatan'] = array();
			foreach (uxl_ambil("select kodekegiatan, max(namakegiatan) as nama, max(satuan) as satuan, min(kelompok) as kelompok from setup_kegiatan where status='1' group by kodekegiatan order by kodekegiatan") as $bar) {
				if (isset($balik[$bar['kelompok']])) {
					$hasil['kegiatan'][] = array((string)$bar['kodekegiatan'], trim(uxl_utf($bar['nama'])), trim(uxl_utf($bar['satuan'])), $balik[$bar['kelompok']]);
				}
			}
			$hasil['akunbaru'] = uxl_ubah_akun_kegiatan();
		}
		if ($p['aksi'] == 'TAMBAH') {
			# judul dan barang hanya untuk baris yang sudah ada
		} else if (rrt_req_kode($p['kode'])) {
			$hasil['judul'] = $p['kode'] . ' - [BARU] ' . $hasil['isi']['nama'] . ' (kegiatan baru, belum ada di Setup Kegiatan)';
			$hasil['akunbaru'] = uxl_ubah_akun_kegiatan();
			$kode = array();
			foreach ($hasil['isi']['material'] as $x) {
				$kode[] = array('kode barang' => $x['barang']);
			}
			$hasil['barang'] = uxl_barang($kode);
		} else {
			$bar = uxl_ambil("select max(namakegiatan) as nama, max(noakun) as noakun from setup_kegiatan where kodekegiatan=?", array($p['kode']));
			$hasil['judul'] = $p['kode'] . ' - ' . trim(uxl_utf($bar[0]['nama']));
			$kode = array();
			foreach ($hasil['isi']['material'] as $x) {
				$kode[] = array('kode barang' => $x['barang']);
			}
			$hasil['barang'] = uxl_barang($kode);
		}
	} else if ($p['bagian'] == 'UMUM') {
		if ($p['aksi'] == 'TAMBAH') {
			$hasil['akun'] = uxl_ubah_akun($p['jenis']);
		} else {
			$hasil['judul'] = $p['kode'] . ' - ' . (rrt_req_kode($p['kode']) ? '[BARU] ' . $hasil['isi']['nama'] . ' (akun pengajuan baru, belum ada di Daftar Akun)' : $hasil['isi']['nama']);
		}
	} else {
		# jenis aset membawa akunnya, sama dengan pilihan di sheet Capex
		$hasil['aset'] = array();
		foreach (uxl_ambil("select t.kodetipe, t.namatipe, t.akunaset, max(a.namaakun) as namaakun from sdm_5tipeasset t inner join keu_5akun a on a.noakun=t.akunaset where t.aktif='1' and length(t.kodetipe)<=6 and t.akunaset<>'' and a.aktif='1' group by t.kodetipe, t.namatipe, t.akunaset order by t.akunaset, t.kodetipe") as $bar) {
			$hasil['aset'][] = array($bar['kodetipe'], trim(uxl_utf($bar['namatipe'])), $bar['akunaset'], trim(uxl_utf($bar['namaakun'])));
		}
		$hasil['judul'] = $p['aksi'] == 'UBAH' ? $hasil['isi']['nama'] : '';
	}

	if ($p['jenis'] == 'KEBUN' and $p['bagian'] != 'CAPEX') {
		$hasil['vra'] = $perjenis = array();
		foreach ($h['vra'] as $x) {
			if ($x['hm'] > 0 and $x['total'] > 0) {
				$hasil['vra'][] = array($x['jenis'], (string)$x['kodevhc'], (empty($x['baru']) ? '' : '[BARU] ') . $x['nama'], $x['total'] / $x['hm']);
				uxl_tambah($perjenis, $x['jenis'] . '|hm', $x['hm']);
				uxl_tambah($perjenis, $x['jenis'] . '|total', $x['total']);
			}
		}
		foreach (array_keys(rrt_jenis_vra()) as $j) {
			if (isset($perjenis[$j . '|hm'])) {
				$hasil['vra'][] = array($j, '', 'Semua ' . $j, $perjenis[$j . '|total'] / $perjenis[$j . '|hm']);
			}
		}
		$hasil['lokasi'] = array($p['unit']);
		if ($p['bagian'] == 'KEGIATAN') {
			foreach (uxl_ambil("select distinct left(a.kodeorg,6) as divisi from setup_blok a where left(a.kodeorg,4)=? and length(a.kodeorg)=10 and a.statusblok<>'BBT' order by 1", array($p['unit'])) as $bar) {
				$hasil['lokasi'][] = $bar['divisi'];
			}
		}
	}
	list($hasil['totalunit']) = uxl_ubah_total($p);
	return $hasil;
}

/*
 * Biaya Umum dengan akun pengajuan baru (belum ada di Daftar Akun): kode newreq/Conserv diketik sendiri atau dibuat otomatis
 * (newreq berikutnya), nama akunnya wajib dan disimpan di keterangan. Nama yang sama di unit ini tidak boleh dobel.
 */
function uxl_ubah_akun_baru($p, &$isian)
{
	if ($p['aksi'] != 'TAMBAH') {
		$isian['nama'] = '';
		return;
	}
	if (!$isian['akunbaru']) {
		$isian['nama'] = '';
		if (rrt_req_kode($isian['akun'])) {
			throw new UxlException('Akun ' . $isian['akun'] . ' adalah kode pengajuan baru: centang "Pengajuan baru (belum ada di sistem)".');
		}
		return;
	}
	$isian['nama'] = trim(preg_replace('/\s+/u', ' ', str_replace(array('[', ']', '|'), ' ', $isian['nama'])));
	if ($isian['nama'] == '') {
		throw new UxlException('Akun pengajuan baru: isi Nama Akun.');
	}
	if ($isian['akun'] == '') {
		$tmp = array('thn' => $p['tahun'], 'sheet' => array());
		$isian['akun'] = uxl_req_berikut($tmp);
	} else if (!uxl_akun_baru_sah($isian['akun'])) {
		throw new UxlException('Kode akun pengajuan baru harus diawali newreq atau Conserv, hanya huruf, angka, _ dan -, paling panjang 11. Kosongkan supaya dibuat otomatis.');
	}
	foreach (uxl_ambil("select " . rrt_akun_sql('a') . " as noakun, a.keterangan from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.kodebudget='UMUM' and a.noakun is null and a.keterangan like '[AKUN %' group by 1, 2",
		array($p['tahun'], $p['unit'], UXL_TANDA)) as $bar) {
		if (strcasecmp(rrt_umum_nama(uxl_utf($bar['keterangan'])), $isian['nama']) == 0 and strcasecmp($bar['noakun'], $isian['akun']) != 0) {
			throw new UxlException('Akun baru "' . $isian['nama'] . '" sudah ada dengan kode ' . $bar['noakun'] . '. Ubah baris itu, atau pakai nama lain.');
		}
	}
}

/* =====================================================================================
 * GANTI AKUN PENGAJUAN BARU di Biaya Umum ke akun asli (setelah akunnya dibuat di Daftar Akun)
 * ===================================================================================== */
function uxl_reqakun_baris($p)
{
	return uxl_ambil("select a.kunci, a.keterangan, a.rupiah from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.kodebudget='UMUM' and a.noakun is null and " . rrt_akun_sql('a') . "=? order by a.kunci",
		array($p['tahun'], $p['unit'], UXL_TANDA, $p['kode']));
}

function uxl_reqakun_form($p)
{
	$baris = uxl_reqakun_baris($p);
	if (count($baris) == 0) {
		throw new UxlException('Akun ' . $p['kode'] . ' tidak ada di Biaya Umum unit ' . $p['unit'] . '. Muat ulang Rincian unit.');
	}
	$rp = 0;
	foreach ($baris as $bar) {
		$rp += $bar['rupiah'];
	}
	$daftar = uxl_jenis();
	$pakai = array();
	foreach (uxl_ambil("select distinct noakun from bgt_budget where tahunbudget=? and left(kodeorg,4)=? and keterangan2=? and kodebudget='UMUM'", array($p['tahun'], $p['unit'], UXL_TANDA)) as $bar) {
		$pakai[(string)$bar['noakun']] = 1;
	}
	$akun = array();
	foreach (uxl_ubah_akun($p['jenis']) as $x) {
		$awal = false;
		foreach ($daftar[$p['jenis']]['akun'] as $y) {
			$awal = ($awal or strpos($x[0], $y) === 0);
		}
		if ($awal and !isset($pakai[$x[0]])) {
			$akun[] = $x;
		}
	}
	return array('tahun' => $p['tahun'], 'unit' => $p['unit'], 'kode' => $p['kode'], 'nama' => rrt_umum_nama(uxl_utf($baris[0]['keterangan'])), 'rp' => round($rp, 2),
		'awalan' => implode(', ', $daftar[$p['jenis']]['akun']), 'tutup' => count(uxl_sudah_tutup($p['tahun'], array($p['unit']))) > 0, 'akun' => $akun);
}

/*
 * Ganti di dalam transaksi pemanggil. Rupiah, sebaran, dan komponennya tetap, hanya noakun dan nama di keterangan yang diganti.
 * Boleh setelah budget ditutup (akunnya biasanya baru dibuat sesudah itu), dicatat di riwayat. Akun asli yang sudah punya Biaya Umum
 * di unit itu ditolak, tidak digabung. Hasil: array(rupiah, jumlah baris, catatan, nama akun asli)
 */
function uxl_reqakun_jalan($p)
{
	$alasan = uxl_ubah_teks(checkPostGet('alasan', ''), 'Alasan', 200);
	$baru = checkPostGet('kodebaru', '');
	if (!is_string($baru) or !preg_match('/^\d{1,11}$/D', $baru)) {
		throw new UxlException('Akun asli belum dipilih.');
	}
	uxl_query("select kodeorganisasi from organisasi where kodeorganisasi=? for update", array($p['unit']));
	if (!uxl_ada_log()) {
		throw new UxlException('Tabel riwayat bgt_upload_log belum ada di database. Minta tim IT menjalankan sql/bgt_upload_log.sql dulu.');
	}
	$m = uxl_ambil("select noakun, max(namaakun) as namaakun, max(aktif) as aktif, max(detail) as detail from keu_5akun where noakun=? group by noakun", array($baru));
	if (count($m) == 0 or $m[0]['aktif'] != '1' or $m[0]['detail'] != '1') {
		throw new UxlException('Akun ' . $baru . ' tidak ada, tidak aktif, atau bukan akun detail di Daftar Akun.');
	}
	$daftar = uxl_jenis();
	$awal = false;
	foreach ($daftar[$p['jenis']]['akun'] as $y) {
		$awal = ($awal or strpos($baru, $y) === 0);
	}
	if (!$awal) {
		throw new UxlException('Akun ' . $baru . ' bukan akun Biaya Umum ' . $daftar[$p['jenis']]['nama'] . ' (awalan ' . implode(', ', $daftar[$p['jenis']]['akun']) . ').');
	}
	$baris = uxl_reqakun_baris($p);
	if (count($baris) == 0) {
		throw new UxlException('Akun ' . $p['kode'] . ' tidak ada di Biaya Umum unit ' . $p['unit'] . '. Muat ulang Rincian unit.');
	}
	$ada = uxl_ambil("select count(*) as jml from bgt_budget where tahunbudget=? and left(kodeorg,4)=? and keterangan2=? and kodebudget='UMUM' and noakun=?", array($p['tahun'], $p['unit'], UXL_TANDA, $baru));
	if ($ada[0]['jml'] > 0) {
		throw new UxlException('Akun ' . $baru . ' sudah punya Biaya Umum di unit ' . $p['unit'] . '. Pindahkan angkanya lewat Ubah (tambahkan ke baris ' . $baru . ', lalu hapus baris ' . $p['kode'] . '), atau pilih akun lain.');
	}
	$aruskas = '';
	$ak = uxl_ambil("select min(a.noaruskas) as noaruskas from keu_5aruskas a inner join keu_5aruskas_detail b on a.noaruskas=b.noaruskas where a.tipetransaksi='K' and a.level='3' and a.status='1' and b.noakun=? having count(distinct a.noaruskas)=1", array($baru));
	if (count($ak) > 0) {
		$aruskas = (string)$ak[0]['noaruskas'];
	}
	$nama = trim(uxl_utf($m[0]['namaakun']));
	$namalama = '';
	$rp = 0;
	foreach ($baris as $b) {
		$ket = preg_replace('/^\[AKUN [^\]]*\] /', '', uxl_utf($b['keterangan']));
		$lama = rrt_umum_nama($ket);
		if ($namalama == '') {
			$namalama = $lama;
		}
		$sisa = ($lama != '' and strpos($ket, $lama) === 0) ? substr($ket, strlen($lama)) : '';
		uxl_query("update bgt_budget set noakun=?, aruskas=?, keterangan=?, lastupdate=lastupdate where kunci=?", array($baru, $aruskas, uxl_db($nama . $sisa), $b['kunci']));
		$rp += $b['rupiah'];
	}
	if (count(uxl_reqakun_baris($p)) > 0) {
		throw new UxlException('Pemeriksaan akhir tidak cocok. Tidak ada yang disimpan.');
	}
	$catatan = array();
	$tutup = count(uxl_sudah_tutup($p['tahun'], array($p['unit']))) > 0;
	if ($tutup) {
		$catatan[] = 'Budget unit ' . $p['unit'] . ' sudah ditutup. Hanya akunnya yang diganti, budgetnya tetap tertutup.';
	}
	uxl_query("insert into bgt_upload_log (tahunbudget,kodeunit,bagian,aksi,fase,kode,nama,rplama,rpbaru,isilama,isibaru,alasan,updateby,waktu) values (" . uxl_tanya(13) . ",now())", array($p['tahun'], $p['unit'], 'UMUM', 'UBAH', '', $baru,
		uxl_db(mb_substr('Ganti akun ' . $p['kode'] . ' ke ' . $baru . ' ' . $nama, 0, 200, 'UTF-8')), uxl_angka_db($rp), uxl_angka_db($rp),
		json_encode(array('akun' => $p['kode'], 'nama' => $namalama)), json_encode(array('akun' => $baru, 'nama' => $nama) + ($tutup ? array('status' => 'Diganti setelah budget unit ini ditutup') : array())), uxl_db($alasan), $_SESSION['standard']['userid']));
	return array($rp, count($baris), $catatan, $nama, $namalama);
}

function uxl_reqakun_html($p, $x)
{
	list($rp, $jml, $catatan, $nama, $namalama) = $x;
	$h = '<p style="margin:0 0 6px;">Akun ' . uxl_h($p['kode'] . ' - ' . $namalama) . ' diganti menjadi <b>' . uxl_h(checkPostGet('kodebaru', '') . ' - ' . $nama) . '</b> di Biaya Umum ' . $p['tahun'] . ' unit ' . uxl_h($p['unit']) . ': ' . uxl_n($jml) . ' baris, Rp ' . uxl_n($rp)
		. '. Rupiah, komponen, dan sebarannya tidak berubah, tanda BARU hilang, dan biayanya masuk ke akun asli di laporan.</p>';
	foreach ($catatan as $c) {
		$h .= "<div style='padding:6px;margin:6px 0;background-color:#FCF3CF;color:#7D6608;'>" . uxl_h($c) . '</div>';
	}
	return $h;
}

# akun biaya umum, yang biasa dipakai jenis ini di atas, sama dengan urutan di template
function uxl_ubah_akun($jenis)
{
	$daftar = uxl_jenis();
	$hasil = array(array(), array());
	foreach (uxl_ambil("select noakun, max(namaakun) as namaakun from keu_5akun where aktif='1' and detail='1' group by noakun order by noakun") as $bar) {
		$utama = false;
		foreach ($daftar[$jenis]['akun'] as $x) {
			$utama = ($utama or strpos((string)$bar['noakun'], $x) === 0);
		}
		$hasil[$utama ? 0 : 1][] = array((string)$bar['noakun'], trim(uxl_utf($bar['namaakun'])));
	}
	return array_merge($hasil[0], $hasil[1]);
}

# no akun untuk kegiatan baru (kode request): akun biaya kebun (611, 621, 126, 128) dulu, lalu akun lain
function uxl_ubah_akun_kegiatan()
{
	$hasil = array(array(), array());
	foreach (uxl_ambil("select noakun, max(namaakun) as namaakun from keu_5akun where aktif='1' and detail='1' group by noakun order by noakun") as $bar) {
		$utama = in_array(substr((string)$bar['noakun'], 0, 3), array('611', '621', '126', '128'), true);
		$hasil[$utama ? 0 : 1][] = array((string)$bar['noakun'], trim(uxl_utf($bar['namaakun'])));
	}
	return array_merge($hasil[0], $hasil[1]);
}

# pencarian barang untuk select2. Harganya memakai aturan uxl_harga_barang(), hanya untuk barang yang ketemu.
function uxl_ubah_barang($p, $cari)
{
	$cari = uxl_ubah_teks($cari, 'Pencarian', 50);
	$isi = array();
	$syarat = '';
	foreach (preg_split('/\s+/', $cari, -1, PREG_SPLIT_NO_EMPTY) as $x) {
		$x = '%' . addcslashes(uxl_db($x), '%_\\') . '%';
		$syarat .= ' and (b.kodebarang like ? or b.namabarang like ?)';
		array_push($isi, $x, $x);
	}
	if ($p['bagian'] == 'CAPEX') {
		$sql = "select b.kodebarang, b.namabarang, b.satuan from log_5masterbarang b where b.inactive='0' and b.kodebarang like '9%'" . $syarat . " order by b.kodebarang limit 50";
	} else {
		$sql = "select b.kodebarang, b.namabarang, b.satuan from log_5masterbarang b inner join bgt_kode k on k.kodebudget=concat('M-',left(b.kodebarang,3)) and k.status='1'
			where b.inactive='0' and b.kodebarang like '3%' and left(b.kodebarang,2) not in ('32','33','34')" . $syarat . " order by b.kodebarang limit 50";
	}
	$hasil = $kode = array();
	foreach (uxl_ambil($sql, $isi) as $bar) {
		$kode[] = (string)$bar['kodebarang'];
		$hasil[$bar['kodebarang']] = array('id' => (string)$bar['kodebarang'], 'text' => $bar['kodebarang'] . ' - ' . trim(uxl_utf($bar['namabarang'])), 'satuan' => trim(uxl_utf($bar['satuan'])), 'harga' => 0);
	}
	if (count($kode) > 0 and $p['bagian'] != 'CAPEX') {
		$in = uxl_tanya(count($kode));
		foreach (uxl_ambil("select a.kodebarang, sum(a.jumlah*a.hargarata)/sum(a.jumlah) as harga from log_transaksidt a inner join log_transaksiht b on a.notransaksi=b.notransaksi
			where a.kodebarang in (" . $in . ") and b.tipetransaksi=5 and b.post=1 and b.untukpt=? and b.tanggal>=? and a.jumlah>0 and a.hargarata>0 group by a.kodebarang", array_merge($kode, array(UXL_PT, date('Y-m-d', strtotime('-12 months'))))) as $bar) {
			$hasil[$bar['kodebarang']]['harga'] = round((float)$bar['harga'], 2);
		}
		foreach (uxl_ambil("select a.kodebarang, a.hargasatuan from bgt_masterbarang a inner join bgt_regional_assignment r on r.regional=a.regional where a.kodebarang in (" . $in . ") and r.kodeunit=? and a.tahunbudget in (?,?) and a.hargasatuan>1 order by a.tahunbudget", array_merge($kode, array(UXL_INTI, $p['tahun'] - 1, $p['tahun']))) as $bar) {
			$hasil[$bar['kodebarang']]['harga'] = (float)$bar['hargasatuan'];
		}
	}
	return array_values($hasil);
}

# jumlah editan sejak upload terakhir per unit, untuk peringatan di Preview dan Lihat
function uxl_ubah_jumlah($tahun, $unit)
{
	$hasil = array();
	if (count($unit) == 0 or !uxl_ada_log()) {
		return $hasil;
	}
	foreach ($unit as $u) {
		try {
			$waktu = uxl_ubah_waktu($tahun, $u);
		} catch (UxlException $e) {
			continue;
		}
		$bar = uxl_ambil("select count(*) as jml, max(waktu) as akhir from bgt_upload_log where tahunbudget=? and kodeunit=? and waktu>? and aksi in ('TAMBAH','UBAH','HAPUS')", array($tahun, $u, $waktu));
		if ($bar[0]['jml'] > 0) {
			$hasil[$u] = array((int)$bar[0]['jml'], $bar[0]['akhir']);
		}
	}
	return $hasil;
}

# isi baris untuk dibandingkan di riwayat: uraian => nilai
function uxl_ubah_urai($x)
{
	$hasil = array();
	if (!is_array($x)) {
		return $hasil;
	}
	$angka = function ($n) {
		return rtrim(rtrim(number_format((float)$n, 4), '0'), '.');
	};
	# rupiah tampil penuh tanpa desimal, sama dengan tampilan lain; fisik/rotasi/qty tetap berdesimal
	$rupiah = array('tk' => 1, 'material' => 1, 'vrarp' => 1, 'kontrak' => 1, 'harga' => 1);
	foreach (array('tk' => 'Tenaga Kerja', 'material' => 'Material', 'vrarp' => 'VRA', 'kontrak' => 'Kontrak', 'fisik' => 'Fisik', 'rotasi' => 'Rotasi', 'qty' => 'Qty', 'harga' => 'Harga') as $k => $n) {
		if (isset($x[$k]) and !is_array($x[$k]) and $x[$k] != 0) {
			$hasil[$n] = isset($rupiah[$k]) ? number_format(round((float)$x[$k])) : $angka($x[$k]);
		}
	}
	foreach (array('kendaraan' => 'Kode Kendaraan', 'status' => 'Catatan', 'satuan' => 'Satuan', 'akun' => 'No Akun', 'aset' => 'Jenis Aset', 'barang' => 'Barang', 'nama' => 'Nama', 'spesifikasi' => 'Spesifikasi', 'kegunaan' => 'Kegunaan') as $k => $n) {
		if (isset($x[$k]) and $x[$k] !== '') {
			$hasil[$n] = (string)$x[$k];
		}
	}
	foreach ((isset($x['areal']) and is_array($x['areal'])) ? $x['areal'] : array() as $k => $n) {
		$hasil[$k] = $angka($n);
	}
	foreach ((isset($x['pindah']) and is_array($x['pindah'])) ? $x['pindah'] : array() as $n) {
		$hasil['Status blok ' . $n['divisi'] . $n['blok']] = uxl_fase_nama($n['lama']) . ' menjadi ' . uxl_fase_nama($n['baru']) . ' (' . $angka($n['ha']) . ' Ha)';
	}
	foreach ((isset($x['material']) and is_array($x['material'])) ? $x['material'] : array() as $m) {
		$hasil['Material ' . $m['barang']] = $angka($m['jumlah']) . ' x ' . $angka($m['harga']);
		if ($m['bulan'] !== null) {
			$hasil['Jadwal ' . $m['barang']] = implode(' / ', array_map($angka, $m['bulan']));
		}
	}
	foreach (isset($x['vra']) ? $x['vra'] : array() as $v) {
		$hasil['VRA ' . ($v['vhc'] != '' ? $v['vhc'] : $v['jenis']) . ' ' . $v['lokasi']] = $angka($v['hm']) . ' HM/KM';
	}
	foreach (array('bulanfisik' => 'Fisik per bulan', 'persen' => 'Sebaran', 'bulan' => 'Rp per bulan') as $k => $n) {
		if (!empty($x[$k]) and is_array($x[$k]) and array_sum($x[$k]) > 0) {
			# persen tersimpan sebagai pecahan, dari form sebagai persen
			$kali = ($k == 'persen' and array_sum($x[$k]) < 2) ? 100 : 1;
			$hasil[$n] = uxl_ubah_sebaran(array_values($x[$k]), $kali, $k == 'persen' ? '%' : ($k == 'bulan' ? 'rp' : ''), $angka);
		}
	}
	return $hasil;
}

# 12 angka per bulan diringkas: "Rata 12 bulan", "Feb 50%, Jul 50%", atau bulan berisi + yang terbesar
function uxl_ubah_sebaran($isi, $kali, $jenis, $angka)
{
	$nama = array('Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des');
	$tulis = function ($v) use ($jenis, $angka) {
		if ($jenis == 'rp') {
			return number_format(round($v));
		}
		return $angka(round($v, $jenis == '%' ? 1 : 2)) . ($jenis == '%' ? '%' : '');
	};
	$ada = array();
	foreach ($isi as $i => $v) {
		$v = (float)$v * $kali;
		if (round($v, 4) != 0 and isset($nama[$i])) {
			$ada[$nama[$i]] = $v;
		}
	}
	if (count($ada) == 0) {
		return '-';
	}
	if (count($ada) == 12 and max($ada) - min($ada) < 0.01 * max(1, abs(max($ada)))) {
		return 'Rata 12 bulan' . ($jenis == '%' ? '' : ' @ ' . $tulis(reset($ada)));
	}
	if (count($ada) <= 4) {
		$x = array();
		foreach ($ada as $b => $v) {
			$x[] = $b . ' ' . $tulis($v);
		}
		return implode(', ', $x);
	}
	$kunci = array_keys($ada);
	arsort($ada);
	$besar = key($ada);
	return count($kunci) . ' bulan (' . $kunci[0] . '-' . end($kunci) . '), terbesar ' . $besar . ' ' . $tulis($ada[$besar]);
}

function uxl_ubah_riwayat($tahun, $unit)
{
	if (!uxl_ada_log()) {
		throw new UxlException('Tabel riwayat bgt_upload_log belum ada di database. Minta tim IT menjalankan sql/bgt_upload_log.sql dulu.');
	}
	$waktu = '';
	try {
		$waktu = uxl_ubah_waktu($tahun, $unit);
	} catch (UxlException $e) {
		# unitnya sudah dikosongkan, riwayatnya tetap boleh dilihat
	}
	$bagian = array('KEGIATAN' => 'Kegiatan', 'UMUM' => 'Biaya Umum', 'CAPEX' => 'Capex', 'VRA' => 'Kendaraan', 'AREAL' => 'Areal', 'BUDGET' => 'Status Budget');
	$aksi = array('TAMBAH' => 'Tambah', 'UBAH' => 'Ubah', 'HAPUS' => 'Hapus', 'TUTUP' => 'Tutup', 'BUKA' => 'Buka Kembali');
	$h = "<table class=sortable cellspacing=1 cellpadding=5 border=0 width=100%><thead><tr class=rowheader style=height:25px>";
	# kolom nilai berisi rupiah; baris Areal (isinya Ha) tidak memakai kolom ini, rinciannya di Yang Berubah
	foreach (array('No.', 'Waktu', 'Oleh', 'Aksi', 'Bagian', 'Kode', 'Nama', 'Nilai Lama', 'Nilai Baru', 'Selisih', 'Yang Berubah', 'Alasan') as $j) {
		$h .= '<th align=center>' . $j . '</th>';
	}
	$h .= '</tr></thead><tbody>';
	$daftar = uxl_ambil("select l.*, k.namakaryawan from bgt_upload_log l left join datakaryawan k on k.karyawanid=l.updateby where l.tahunbudget=? and l.kodeunit=? order by l.id desc limit 500", array($tahun, $unit));
	if (count($daftar) == 0) {
		return $h . '<tr class=rowcontent><td colspan=12 align=center>Belum ada perubahan.</td></tr></tbody></table>';
	}
	foreach ($daftar as $i => $bar) {
		$a = uxl_ubah_urai(json_decode((string)$bar['isilama'], true));
		$b = uxl_ubah_urai(json_decode((string)$bar['isibaru'], true));
		$beda = array();
		foreach ($bar['aksi'] == 'UBAH' ? $a + $b : array() as $k => $x) {
			$dari = isset($a[$k]) ? $a[$k] : '(tidak ada)';
			$ke = isset($b[$k]) ? $b[$k] : '(dihapus)';
			if (strpos($k, 'Status blok ') === 0) {
				$beda[] = uxl_h($k . ': ' . $ke);
			} else if ($dari !== $ke) {
				$beda[] = uxl_h($k) . ': ' . uxl_h($dari) . ' &rarr; ' . uxl_h($ke);
			}
		}
		foreach ($bar['aksi'] == 'UBAH' ? array() : ($bar['aksi'] == 'HAPUS' ? $a : $b) as $k => $x) {
			if ($k != 'Nama' and $k != 'No Akun') {
				$beda[] = uxl_h($k) . ': ' . uxl_h($x);
			}
		}
		$areal = ($bar['bagian'] == 'AREAL');
		# Tutup / Buka Kembali: hanya status unit yang berubah, angkanya tidak
		$status = ($bar['bagian'] == 'BUDGET');
		if ($status) {
			$x = json_decode((string)$bar['isilama'], true);
			$y = json_decode((string)$bar['isibaru'], true);
			$beda = array('Status: ' . uxl_h(isset($x['status']) ? $x['status'] : '-') . ' &rarr; ' . uxl_h(isset($y['status']) ? $y['status'] : '-')
				. (isset($y['baris']) ? ' (' . uxl_n($y['baris']) . ' baris)' : ''));
		}
		if (count($beda) == 0) {
			$beda[] = 'Tidak ada perubahan angka';
		}
		# Areal: kolom kode berisi waktu upload (penanda versi, dipakai daftar unit), bukan kode untuk dibaca user
		$kode = ($areal or $status) ? '-' : uxl_h($bar['kode']);
		$nama = $areal ? 'Areal' : ($status ? 'Status budget' : uxl_h(uxl_utf($bar['nama'])));
		$nilai = ($areal or $status) ? '<td align=center>-</td><td align=center>-</td><td align=center>-</td>'
			: '<td align=right nowrap>' . uxl_n($bar['rplama']) . '</td><td align=right nowrap>' . uxl_n($bar['rpbaru']) . '</td><td align=right nowrap>' . uxl_n($bar['rpbaru'] - $bar['rplama']) . '</td>';
		$diganti = (!$status && ($waktu == '' or $bar['waktu'] < $waktu or ($bar['waktu'] == $waktu and $bar['bagian'] != 'AREAL')));
		$h .= '<tr class=rowcontent' . ($diganti ? " style='color:#888888;' title='Sudah diganti upload berikutnya'" : '') . '><td align=center>' . ($i + 1) . '</td><td align=center nowrap>' . date('d-m-Y H:i', strtotime($bar['waktu'])) . ($diganti ? '<br><small>sudah diganti upload</small>' : '') . '</td><td>' . uxl_h($bar['namakaryawan'] === null ? $bar['updateby'] : uxl_utf($bar['namakaryawan'])) . '</td><td align=center>' . $aksi[$bar['aksi']] . '</td><td nowrap>'
			. $bagian[$bar['bagian']] . ($bar['fase'] != '' ? ' ' . uxl_h($bar['fase']) : '') . '</td><td nowrap>' . $kode . '</td><td>' . $nama . '</td>' . $nilai . "<td><small>" . implode('<br>', $beda) . '</small></td><td>' . uxl_h(uxl_utf($bar['alasan'])) . '</td></tr>';
	}
	return $h . '</tbody></table>';
}
