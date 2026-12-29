<?php
/*
 * Form Areal budget Kebun PPP di Rincian unit (menu Upload Budget).
 * Isinya sama dengan sheet Areal di template: per blok Ha dan pokok TM, TBM3, TBM2, TBM1, dan Rencana TB.
 * Diolah oleh uxl_olah_areal() yang sama dengan upload, lalu ditulis ke bgt_blok memakai waktu upload unit itu
 * (bgt_blok dikenali pemiliknya dari waktu itu, lihat uxl_syarat_blok). Unit yang belum punya baris budget dikenali
 * dari catatan AREAL di bgt_upload_log, kolom kode berisi waktu tersebut.
 * Kalau luas berubah dan sudah ada kegiatan, pembagian biaya kegiatan ke blok dihitung ulang untuk unit itu:
 * total per kegiatan dan sebaran per bulan tetap, hanya pembagian ke bloknya yang mengikuti luas baru.
 * Baris VRA dibagi ulang di dalam divisinya saja, supaya HM per divisi di Alokasi VRA tetap sama.
 */

# kolom form: kunci isian => judul
function uxl_areal_kolom($thn)
{
	return array('ha tm' => 'Ha TM', 'pkk tm' => 'Pkk TM', 'ha tbm3' => 'Ha TBM3', 'pkk tbm3' => 'Pkk TBM3', 'ha tbm2' => 'Ha TBM2', 'pkk tbm2' => 'Pkk TBM2',
		'ha tbm1' => 'Ha TBM1', 'pkk tbm1' => 'Pkk TBM1', 'ha rencana tb' => 'Ha Rencana TB ' . $thn, 'pkk tb' => 'Pkk TB ' . $thn);
}

# tabel bagian AREAL sudah ada di bgt_upload_log (tabel versi lama belum punya)
function uxl_areal_ada_log()
{
	static $ada = null;
	if ($ada === null) {
		$ada = false;
		if (uxl_ada_log()) {
			$bar = uxl_ambil("select column_type as tipe from information_schema.columns where table_schema=database() and table_name='bgt_upload_log' and column_name='bagian'");
			$ada = (count($bar) > 0 && strpos($bar[0]['tipe'], "'AREAL'") !== false);
		}
	}
	return $ada;
}

# waktu Areal unit yang belum punya baris budget (catatan AREAL terakhir), '' bila tidak ada
function uxl_areal_waktu_log($tahun, $unit)
{
	if (!uxl_areal_ada_log()) {
		return '';
	}
	$bar = uxl_ambil("select kode from bgt_upload_log where tahunbudget=? and kodeunit=? and bagian='AREAL' order by id desc limit 1", array($tahun, $unit));
	return count($bar) > 0 ? $bar[0]['kode'] : '';
}

# konteks olah seperti uxl_ubah_ctx(), tanpa kendaraan
function uxl_areal_ctx($tahun, $unit)
{
	$ctx = array('umum_error' => array(), 'umum_info' => array(), 'jmlerror' => 0, 'thn' => (int)$tahun, 'milik' => uxl_unit_user(), 'unit' => array(), 'jenis' => 'KEBUN', 'pakai' => array(), 'kosong' => array(), 'baru' => true, 'inti' => false,
		'vra' => array(), 'trk' => array(), 'jam' => array(), 'kelompok' => array(), 'umum' => array(), 'kapital' => array(), 'blok' => array(), 'produksi' => array(), 'olah' => array(), 'planted' => array(), 'tb_ket' => array(), 'tb_lewat' => array(),
		'luas' => array('TM' => array(), 'TBM' => array(), 'TB' => array(), 'PLANTED' => array()), 'sheet' => array_fill_keys(array_keys(uxl_kolom_sheet()), array()));
	uxl_master($ctx);
	return $ctx;
}

# isian form -> baris sheet Areal, lalu diolah. Hasil: $ctx dengan $ctx['blok'], $ctx['luas'], dan kesalahan per baris
function uxl_areal_olah($tahun, $unit, $isian)
{
	$ctx = uxl_areal_ctx($tahun, $unit);
	$kolom = uxl_areal_kolom($tahun);
	$baris = array();
	foreach ($isian as $x) {
		$b = array('unit' => $unit, 'divisi' => isset($x['divisi']) ? (string)$x['divisi'] : '', 'blok' => isset($x['blok']) ? (string)$x['blok'] : '');
		foreach ($kolom as $k => $j) {
			$n = isset($x[$k]) ? $x[$k] : 0;
			if (!is_numeric($n) or $n < 0 or $n > 99999999) {
				throw new UxlException('Blok ' . $b['blok'] . ': ' . $j . ' harus angka 0 atau lebih.');
			}
			$b[$k] = round((float)$n, strpos($k, 'pkk') === 0 ? 0 : 2);
		}
		$b['ha planted'] = 0;
		$b['pkk total'] = 0;
		$baris[] = $b;
	}
	uxl_ubah_sheet($ctx, 'Areal', $baris);
	uxl_olah_areal($ctx);
	$salah = $ctx['umum_error'];
	foreach ($ctx['sheet']['Areal'] as $b) {
		foreach ($b['error'] as $e) {
			$salah[] = 'Divisi ' . $b['divisi'] . ' blok ' . $b['blok'] . ': ' . $e;
		}
	}
	if (count($salah) > 0) {
		throw new UxlException(implode("\n", array_slice($salah, 0, 30)) . (count($salah) > 30 ? "\n... dan " . (count($salah) - 30) . ' kesalahan lain.' : ''));
	}
	return $ctx;
}

# ringkas Areal per status: Ha dan pokok
function uxl_areal_ringkas($blok)
{
	$h = array();
	foreach ($blok as $b) {
		$f = $b['status'];
		if (!isset($h[$f])) {
			$h[$f] = array('ha' => 0, 'pokok' => 0, 'blok' => 0);
		}
		$h[$f]['ha'] += $f == 'TB' ? $b['lc'] : $b['ha'];
		$h[$f]['pokok'] += $b['pokok'];
		$h[$f]['blok']++;
	}
	ksort($h);
	return $h;
}

# Areal tersimpan unit itu dalam bentuk $ctx['blok']
function uxl_areal_milik($tahun, $unit)
{
	$hasil = array();
	foreach (uxl_ambil("select b.kodeblok, b.statusblok, b.hathnini, b.lcthnini, b.pokokthnini from bgt_blok b where b.tahunbudget=? and left(b.kodeblok,4)=? and b.statusblok in ('TM','TBM','TB') and " . uxl_syarat_blok(), array($tahun, $unit, UXL_TANDA, UXL_TANDA)) as $bar) {
		$hasil[$bar['kodeblok']] = array('status' => $bar['statusblok'], 'ha' => (float)$bar['hathnini'], 'lc' => (float)$bar['lcthnini'], 'pokok' => (int)$bar['pokokthnini']);
	}
	return $hasil;
}

/*
 * Rencana TB yang bloknya belum punya kode, disimpan di level divisi. Luasnya di bgt_blok (kodeblok = kode divisi), nama blok,
 * Ha, dan pokoknya di keterangan baris LC-TB, atau di riwayat Areal bila unitnya belum punya biaya LC-TB.
 */
function uxl_areal_rencana($tahun, $unit)
{
	$hasil = array();
	foreach (uxl_ambil("select a.kodeorg, max(a.keterangan) as keterangan from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.keterangan like 'Upload Excel LC-TB|%' and a.keterangan not like 'Upload Excel LC-TB|#REQ=%' and length(a.kodeorg)<10 group by a.kodeorg", array($tahun, $unit, UXL_TANDA)) as $bar) {
		list($ket) = rrt_req_pisah($bar['keterangan']);
		foreach (explode(';', substr($ket, strlen('Upload Excel LC-TB|'))) as $x) {
			$x = explode('=', $x);
			if (count($x) == 4 and $x[2] > 0) {
				$hasil[] = array('divisi' => $x[0], 'blok' => $x[1], 'ha' => (float)$x[2], 'pokok' => (float)$x[3], 'wadah' => $bar['kodeorg']);
			}
		}
	}
	if (count($hasil) > 0) {
		return $hasil;
	}
	$wadah = array();
	foreach (uxl_areal_milik($tahun, $unit) as $kode => $b) {
		if (strlen($kode) < 10 and $b['lc'] > 0) {
			$wadah[$kode] = $b['lc'];
		}
	}
	if (count($wadah) == 0) {
		return array();
	}
	$log = uxl_areal_ada_log() ? uxl_ambil("select isibaru from bgt_upload_log where tahunbudget=? and kodeunit=? and bagian='AREAL' order by id desc limit 1", array($tahun, $unit)) : array();
	$log = count($log) > 0 ? json_decode((string)$log[0]['isibaru'], true) : null;
	foreach ((isset($log['rencana']) and is_array($log['rencana'])) ? $log['rencana'] : array() as $x) {
		if (isset($wadah[$x['wadah']])) {
			$hasil[] = $x;
		}
	}
	# namanya tidak ditemukan (di-upload tanpa biaya LC-TB): luasnya tetap ditampilkan
	foreach (count($hasil) == 0 ? $wadah : array() as $kode => $ha) {
		$hasil[] = array('divisi' => (string)$kode, 'blok' => 'RENCANA', 'ha' => $ha, 'pokok' => 0, 'wadah' => (string)$kode);
	}
	return $hasil;
}

# rencana TB level divisi dari Areal yang sedang diolah
function uxl_areal_rencana_ctx($ctx, $unit)
{
	$hasil = array();
	foreach ($ctx['tb_ket'] as $wadah => $daftar) {
		foreach (substr($wadah, 0, 4) == $unit ? $daftar : array() as $x) {
			$x = explode('=', $x);
			if (count($x) == 4) {
				$hasil[] = array('divisi' => $x[0], 'blok' => $x[1], 'ha' => (float)$x[2], 'pokok' => (float)$x[3], 'wadah' => (string)$wadah);
			}
		}
	}
	return $hasil;
}

function uxl_areal_rencana_ket($x)
{
	return $x['divisi'] . '=' . $x['blok'] . '=' . $x['ha'] . '=' . $x['pokok'];
}

/* ---------- form ---------- */

# isi form: baris per blok (sama dengan sheet Areal di template) dan keterangan sumbernya. $ulang: abaikan Areal tahun ini.
function uxl_areal_form($tahun, $unit, $ulang)
{
	$tutup = uxl_sudah_tutup($tahun, array($unit));
	$awal = uxl_areal_awal(array($unit), $tahun, $ulang);
	$kolom = uxl_areal_kolom($tahun);
	$baris = array();
	foreach ($awal['areal'] as $b) {
		$x = array('divisi' => $b['Divisi'], 'blok' => $b['Blok'], 'ip' => isset($b['Inti/Plasma']) ? $b['Inti/Plasma'] : '', 'tt' => $b['Tahun Tanam'], 'halalu' => 0);
		foreach ($kolom as $k => $j) {
			$x[$k] = isset($b[$j]) ? $b[$j] : 0;
		}
		$baris[] = $x;
	}
	# rencana TB di level divisi ikut tampil, juga waktu diisi ulang dari tahun lalu, supaya tidak hilang saat disimpan
	foreach (uxl_areal_rencana($tahun, $unit) as $r) {
		$ada = false;
		foreach ($baris as &$x) {
			if ($x['divisi'] == $r['divisi'] and strtoupper($x['blok']) == strtoupper($r['blok'])) {
				$x['ha rencana tb'] = $r['ha'];
				$x['pkk tb'] = $r['pokok'];
				$ada = true;
			}
		}
		unset($x);
		if (!$ada) {
			$baris[] = array('divisi' => $r['divisi'], 'blok' => $r['blok'], 'ip' => $unit == UXL_INTI ? 'Inti' : 'Plasma', 'tt' => $tahun, 'halalu' => 0, 'tb' => 1) + array_merge(array_fill_keys(array_keys($kolom), 0), array('ha rencana tb' => $r['ha'], 'pkk tb' => $r['pokok']));
		}
	}
	# luas tahun lalu per baris: dari bgt_blok tahun lalu, kalau tidak ada dari Setup Blok (sama dengan hathnlalu yang disimpan)
	$ctx = uxl_areal_ctx($tahun, $unit);
	$lalu = array();
	foreach (uxl_ambil("select kodeblok, hathnini from bgt_blok where tahunbudget=? and left(kodeblok,4)=? and statusblok in ('TM','TBM')", array($tahun - 1, $unit)) as $bar) {
		$lalu[$bar['kodeblok']] = (float)$bar['hathnini'];
	}
	foreach ($baris as &$x) {
		$div = $x['divisi'];
		$nama = strtoupper($x['blok']);
		foreach (isset($ctx['m']['blok'][$div][$nama]) ? $ctx['m']['blok'][$div][$nama] : array() as $s) {
			$x['halalu'] += isset($lalu[$s['kodeorg']]) ? $lalu[$s['kodeorg']] : (count($lalu) > 0 ? 0 : (float)$s['luasareaproduktif']);
		}
		$x['halalu'] = round($x['halalu'], 2);
	}
	unset($x);
	$sumber = array();
	foreach ($awal['sumber'] as $s => $u) {
		$sumber[] = $s;
	}
	$ada = count(uxl_areal_milik($tahun, $unit)) > 0;
	$divisi = isset($ctx['m']['divisi'][$unit]) ? array_values($ctx['m']['divisi'][$unit]) : array();
	sort($divisi);
	return array('tahun' => (int)$tahun, 'unit' => $unit, 'baris' => $baris, 'divisi' => $divisi, 'kolom' => $kolom, 'sumber' => implode(', ', $sumber), 'ada' => $ada, 'tutup' => count($tutup) > 0 ? implode(', ', $tutup) : '',
		'kegiatan' => count(uxl_ambil("select 1 from bgt_budget a where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.kodebudget<>'UMUM' and a.tipebudget<>'TRK' limit 1", array($tahun, $unit, UXL_TANDA))) > 0);
}

/* ---------- simpan ---------- */

/*
 * Simpan Areal satu unit di dalam transaksi yang dibuka pemanggil (dipakai juga untuk menghitung dampak lalu dibatalkan).
 * Hasil: array(ringkas lama, ringkas baru, dampak pembagian kegiatan, catatan)
 */
function uxl_areal_jalan($tahun, $unit, $isian, $alasan)
{
	uxl_query("select kodeorganisasi from organisasi where kodeorganisasi=? for update", array($unit));
	$tutup = uxl_sudah_tutup($tahun, array($unit));
	if (count($tutup) > 0) {
		throw new UxlException('Budget ' . $tahun . ' unit ' . $unit . ' sudah ditutup (' . implode(', ', $tutup) . '). Areal tidak bisa diubah.');
	}
	if (!uxl_areal_ada_log()) {
		throw new UxlException('Tabel riwayat bgt_upload_log belum versi terbaru (bagian AREAL). Minta tim IT menjalankan sql/bgt_upload_log.sql dulu.');
	}
	if (!is_array($isian) or count($isian) == 0) {
		throw new UxlException('Belum ada baris Areal.');
	}
	$ctx = uxl_areal_olah($tahun, $unit, $isian);
	if (count($ctx['blok']) == 0) {
		throw new UxlException('Belum ada blok yang berisi luas. Isi Ha TM, TBM, atau Rencana TB minimal di satu blok.');
	}
	foreach ($ctx['blok'] as $kode => $b) {
		if ($b['status'] == 'BBT') {
			unset($ctx['blok'][$kode]); # blok bibitan ditulis oleh kegiatan bibitan, bukan dari Areal
		}
	}
	list($sebelum, , $jml) = uxl_ubah_total(array('tahun' => $tahun, 'unit' => $unit));
	$catatan = array();
	try {
		$waktu = uxl_ubah_waktu($tahun, $unit);
	} catch (UxlException $e) {
		$waktu = uxl_areal_waktu_log($tahun, $unit);
		if ($waktu == '') {
			$waktu = date('Y-m-d H:i:s', time() - 1);
		}
	}

	$lama = uxl_areal_milik($tahun, $unit);
	# biaya blok yang statusnya berubah dicatat sebelum pembagiannya dihitung ulang (lib/bgtFaseLama.php)
	$tersimpan = uxl_fase_tersimpan($tahun, $unit);
	$pindah = uxl_fase_biaya(count($lama) > 0 ? uxl_fase_banding($lama, $ctx['blok']) : array(), $tersimpan);
	if (count($pindah) > 0) {
		$pindah = uxl_fase_balik($pindah, uxl_fase_lama($tahun, $unit)[0]);
	}
	if (count($lama) > 0) {
		uxl_query("delete b from bgt_blok b where b.tahunbudget=? and left(b.kodeblok,4)=? and b.statusblok in ('TM','TBM','TB') and b.closed='0' and " . uxl_syarat_blok(), array($tahun, $unit, UXL_TANDA, UXL_TANDA));
	}
	$user = $_SESSION['standard']['userid'];
	$bentrok = array();
	foreach ($ctx['blok'] as $kode => $b) {
		if (count(uxl_ambil("select kodeblok from bgt_blok where tahunbudget=? and kodeblok=?", array($tahun, $kode))) > 0) {
			$bentrok[] = $kode;
			continue;
		}
		uxl_query("insert into bgt_blok (tahunbudget,kodeblok,hathnlalu,hamutasi,hathnini,pokokthnlalu,pokokmutasi,pokokthnini,statusblok,topografi,thntnm,hanonproduktif,updateby,closed,sumber,pokokproduksi,lcthnini,intiplasma,lastupdate)
			values (?,?,?,?,?,?,?,?,?,?,?,0,?,0,'LAMA',?,?,?,?)", array(
			$tahun, $kode, $b['halalu'], round($b['ha'] - $b['halalu'], 2), $b['ha'], $b['pokoklalu'], $b['pokok'] - $b['pokoklalu'], $b['pokok'],
			$b['status'], $b['topografi'], $b['tt'], $user, $b['pokok'], $b['lc'], $b['intiplasma'], $waktu
		));
	}
	if (count($bentrok) > 0) {
		throw new UxlException('Blok berikut sudah punya Areal ' . $tahun . ' dari menu lain, jadi tidak ditimpa: ' . implode(', ', array_slice($bentrok, 0, 20)) . (count($bentrok) > 20 ? ' dan ' . (count($bentrok) - 20) . ' lainnya' : '') . '.');
	}

	$dampak = uxl_areal_bagi_ulang($ctx, $tahun, $unit, $waktu, $catatan);

	$rlama = uxl_areal_ringkas($lama);
	$rbaru = uxl_areal_ringkas($ctx['blok']);
	$isi = function ($r) {
		$x = array();
		foreach ($r as $f => $y) {
			$x['Ha ' . $f] = round($y['ha'], 2);
			$x['Pokok ' . $f] = $y['pokok'];
		}
		return array('areal' => $x);
	};
	$rencana = uxl_areal_rencana_ctx($ctx, $unit);
	$haLama = $haBaru = 0;
	foreach ($rlama as $y) {
		$haLama += $y['ha'];
	}
	foreach ($rbaru as $y) {
		$haBaru += $y['ha'];
	}
	uxl_query("insert into bgt_upload_log (tahunbudget,kodeunit,bagian,aksi,fase,kode,nama,rplama,rpbaru,isilama,isibaru,alasan,updateby,waktu) values (" . uxl_tanya(13) . ",now())", array(
		$tahun, $unit, 'AREAL', count($lama) > 0 ? 'UBAH' : 'TAMBAH', '', $waktu, 'Areal (Ha, kolom Rp berisi total Ha)', uxl_angka_db($haLama), uxl_angka_db($haBaru),
		count($lama) > 0 ? json_encode($isi($rlama)) : null, json_encode($isi($rbaru) + (count($rencana) > 0 ? array('rencana' => $rencana) : array()) + (count($pindah) > 0 ? array('pindah' => uxl_fase_catatan($pindah)) : array())), uxl_db($alasan), $user
	));

	list($sesudah, $salah) = uxl_ubah_total(array('tahun' => $tahun, 'unit' => $unit));
	if ($salah > 0 or abs($sesudah - $sebelum) > 1) {
		throw new UxlException('Pemeriksaan akhir tidak cocok: total budget unit berubah (Rp ' . uxl_n($sebelum) . ' menjadi Rp ' . uxl_n($sesudah) . '). Tidak ada yang disimpan.');
	}
	foreach ($ctx['tb_lewat'] as $x) {
		$catatan[] = 'Rencana TB belum punya kode blok: ' . $x;
	}
	return array($rlama, $rbaru, $dampak, $catatan, uxl_fase_html_areal($pindah, uxl_fase_total($tersimpan)));
}

/*
 * Bagi ulang biaya kegiatan per fase ke blok menurut luas baru. Kelompok = baris yang sama kecuali bloknya.
 * Hasil: [fase => [kelompok, berubah, blok lama, blok baru, divisi => [rp lama, rp baru]]]
 */
function uxl_areal_bagi_ulang(&$ctx, $tahun, $unit, $waktu, &$catatan)
{
	$bulan = array('01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12');
	$hasil = array();
	$kelfase = array('TB' => 'LC-TB', 'TBM' => 'TBM', 'TM' => 'TM');
	$pindah = array();
	# keterangan baris LC-TB membawa nama blok, Ha, dan pokok rencana TB yang belum punya kode
	$kettb = function ($kode, $lama) use ($ctx) {
		list(, $req, $namareq) = rrt_req_pisah($lama);
		return 'Upload Excel LC-TB' . (isset($ctx['tb_ket'][$kode]) ? '|' . implode(';', $ctx['tb_ket'][$kode]) : '') . ($req != '' ? rrt_req_ket($req, $namareq) : '');
	};
	foreach (array('PNN', 'TM', 'TBM', 'LC-TB', 'Kebutuhan Bibit') as $fase) {
		$bibit = $fase == 'Kebutuhan Bibit';
		list($dasar) = uxl_dasar_blok($ctx, $bibit ? 'LC-TB' : $fase, $unit, '');
		$dasar = array_filter($dasar, function ($x) {
			return $x > 0;
		});
		$baris = uxl_ambil("select a.*, s.kunci as adasebar, " . implode(',', array_map(function ($b) {
			return 's.rp' . $b . ', s.fis' . $b;
		}, $bulan)) . " from bgt_budget a left join bgt_distribusi s on s.kunci=a.kunci
			where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.pta='BGT' and a.tipebudget<>'TRK' and a.kodebudget<>'UMUM'
			and substring_index(a.keterangan,'|',1)=? order by a.kunci", array($tahun, $unit, UXL_TANDA, 'Upload Excel ' . $fase));
		if (count($baris) == 0) {
			continue;
		}
		$h = array('kelompok' => 0, 'berubah' => 0, 'bloklama' => array(), 'blokbaru' => array(), 'divisi' => array(), 'lewat' => 0);
		$kelompok = array();
		foreach ($baris as $b) {
			$vhc = (string)$b['kodevhc'] != '';
			$k = implode('|', array($b['kegiatan'], $b['noakun'], $b['kodebudget'], $b['kodebarang'], $b['kodevhc'], $b['kodews'], $b['dept'], $b['tipebudget'], $b['satuanv'], $b['satuanj'], $b['rotasi'], $b['tutup'], ($vhc or $bibit) ? substr($b['kodeorg'], 0, 6) : '', rrt_req_pisah($b['keterangan'])[1]));
			$kelompok[$k][] = $b;
			$h['bloklama'][$b['kodeorg']] = 1;
			uxl_tambah($h['divisi'], substr($b['kodeorg'], 0, 6) . '|lama', (float)$b['rupiah']);
		}
		foreach ($kelompok as $k => $isi) {
			$h['kelompok']++;
			$bobot = $dasar;
			if ($bibit) {
				# bibit direncanakan per divisi, dibagi seperti uxl_olah_bibit()
				$kel = isset($ctx['m']['kegiatan'][$isi[0]['kegiatan']]) ? $ctx['m']['kegiatan'][$isi[0]['kegiatan']]['kelompok'] : 'TB';
				$div = substr($isi[0]['kodeorg'], 0, 6);
				list($bobot) = uxl_dasar_divisi($ctx, isset($kelfase[$kel]) ? $kelfase[$kel] : 'LC-TB', $unit, '', strlen($div) == 6 ? $div : '');
				$bobot = array_filter($bobot);
			} else if ((string)$isi[0]['kodevhc'] != '') {
				$div = substr($isi[0]['kodeorg'], 0, 6);
				$bobot = array_filter($dasar, function ($x, $kode) use ($div) {
					return substr($kode, 0, 6) == $div;
				}, ARRAY_FILTER_USE_BOTH);
				if (count($bobot) == 0) {
					$bobot = $dasar; # divisinya tidak lagi punya luas fase ini, dibagi ke semua blok unit
					$pindah[$div . '|' . $fase][$isi[0]['kodevhc']] = 1;
				}
			}
			$ada = array();
			foreach ($isi as $b) {
				$ada[$b['kodeorg']] = $b;
			}
			if (count($bobot) == 0 or $isi[0]['tutup'] == 1) {
				$h['lewat']++;
				foreach ($ada as $kode => $b) {
					$h['blokbaru'][$kode] = 1;
					uxl_tambah($h['divisi'], substr($kode, 0, 6) . '|baru', (float)$b['rupiah']);
				}
				continue;
			}
			# total kelompok
			$tot = array('volume' => 0, 'jumlah' => 0, 'rupiah' => 0);
			$sebar = array();
			$lengkap = true;
			foreach ($isi as $b) {
				foreach ($tot as $f => $x) {
					$tot[$f] += (float)$b[$f];
				}
				if ($b['adasebar'] === null) {
					$lengkap = false;
					continue;
				}
				foreach ($bulan as $m) {
					uxl_tambah($sebar, 'rp' . $m, (float)$b['rp' . $m]);
					uxl_tambah($sebar, 'fis' . $m, (float)$b['fis' . $m]);
				}
			}
			# tidak berubah bila bloknya sama dan bagiannya sudah sebanding dengan luas baru
			$sama = (count(array_diff_key($ada, $bobot)) == 0 && count(array_diff_key($bobot, $ada)) == 0);
			if ($sama and $tot['rupiah'] != 0) {
				$jb = array_sum($bobot);
				foreach ($bobot as $kode => $x) {
					if (abs((float)$ada[$kode]['rupiah'] - $tot['rupiah'] * $x / $jb) > 1) {
						$sama = false;
						break;
					}
				}
			}
			foreach (($sama and $fase == 'LC-TB') ? $ada : array() as $kode => $b) {
				$sama = $sama && $kettb($kode, $b['keterangan']) == $b['keterangan'];
			}
			if ($sama) {
				foreach ($ada as $kode => $b) {
					$h['blokbaru'][$kode] = 1;
					uxl_tambah($h['divisi'], substr($kode, 0, 6) . '|baru', (float)$b['rupiah']);
				}
				continue;
			}
			$h['berubah']++;
			$baru = array();
			foreach (array('volume' => 5, 'jumlah' => 5) as $f => $d) {
				foreach (uxl_bagi($tot[$f], $bobot, $d) as $kode => $x) {
					$baru[$kode][$f] = $x;
				}
			}
			if ($lengkap) {
				foreach ($bulan as $m) {
					foreach (uxl_bagi($sebar['rp' . $m], $bobot, 2) as $kode => $x) {
						$baru[$kode]['rp' . $m] = $x;
					}
					foreach (uxl_bagi($sebar['fis' . $m], $bobot, 5) as $kode => $x) {
						$baru[$kode]['fis' . $m] = $x;
					}
				}
				foreach ($baru as $kode => $x) {
					$rp = 0;
					foreach ($bulan as $m) {
						$rp += $x['rp' . $m];
					}
					$baru[$kode]['rupiah'] = round($rp, 2);
				}
			} else {
				foreach (uxl_bagi($tot['rupiah'], $bobot, 2) as $kode => $x) {
					$baru[$kode]['rupiah'] = $x;
				}
			}
			$contoh = $isi[0];
			foreach ($ada as $kode => $b) {
				if (!isset($baru[$kode])) {
					uxl_query("delete from bgt_distribusi where kunci=?", array($b['kunci']));
					uxl_query("delete from bgt_budget where kunci=?", array($b['kunci']));
				}
			}
			foreach ($baru as $kode => $x) {
				$ket = $contoh['keterangan'];
				if ($fase == 'LC-TB') {
					$ket = $kettb($kode, $contoh['keterangan']);
				}
				if (isset($ada[$kode])) {
					$kunci = $ada[$kode]['kunci'];
					uxl_query("update bgt_budget set volume=?, jumlah=?, rupiah=?, keterangan=?, lastupdate=lastupdate where kunci=?", array(uxl_angka_db($x['volume'], 5), uxl_angka_db($x['jumlah'], 5), uxl_angka_db($x['rupiah']), $ket, $kunci));
				} else {
					uxl_query("insert into bgt_budget (tahunbudget,kodeorg,dept,kodews,tipebudget,kodebudget,kegiatan,noakun,aruskas,volume,satuanv,rupiah,kodevhc,kodebarang,rotasi,regional,updateby,lastupdate,jumlah,satuanj,keterangan,keterangan2,tutup,pta,notransaksi,statuspta,tanggal)
						values (" . uxl_tanya(27) . ")", array($contoh['tahunbudget'], $kode, $contoh['dept'], $contoh['kodews'], $contoh['tipebudget'], $contoh['kodebudget'], $contoh['kegiatan'], $contoh['noakun'], $contoh['aruskas'],
						uxl_angka_db($x['volume'], 5), $contoh['satuanv'], uxl_angka_db($x['rupiah']), $contoh['kodevhc'], $contoh['kodebarang'], $contoh['rotasi'], $contoh['regional'], $_SESSION['standard']['userid'], $waktu,
						uxl_angka_db($x['jumlah'], 5), $contoh['satuanj'], $ket, $contoh['keterangan2'], $contoh['tutup'], $contoh['pta'], $contoh['notransaksi'], $contoh['statuspta'], $contoh['tanggal']));
					$kunci = uxl_ambil("select last_insert_id() as k");
					$kunci = $kunci[0]['k'];
				}
				if ($lengkap) {
					$kol = array();
					$nilai = array();
					foreach ($bulan as $m) {
						$kol[] = 'rp' . $m;
						$kol[] = 'fis' . $m;
						$nilai[] = uxl_angka_db($x['rp' . $m]);
						$nilai[] = uxl_angka_db($x['fis' . $m], 5);
					}
					uxl_query("delete from bgt_distribusi where kunci=?", array($kunci));
					uxl_query("insert into bgt_distribusi (kunci," . implode(',', $kol) . ",updateby) values (?," . uxl_tanya(count($kol)) . ",?)", array_merge(array($kunci), $nilai, array($_SESSION['standard']['userid'])));
				}
				$h['blokbaru'][$kode] = 1;
				uxl_tambah($h['divisi'], substr($kode, 0, 6) . '|baru', (float)$x['rupiah']);
			}
		}
		$hasil[$fase] = $h;
	}
	foreach ($pindah as $k => $x) {
		list($div, $fase) = explode('|', $k);
		$catatan[] = 'VRA ' . $fase . ' ' . $div . ' (' . count($x) . ' kendaraan) dibagi ke lokasi ' . $fase . ' yang lain, karena divisi itu tidak punya luas ' . $fase . ' lagi.';
	}
	return $hasil;
}

# tampilan konfirmasi: Areal lama dan baru, lalu dampaknya ke pembagian kegiatan
function uxl_areal_html($r)
{
	list($lama, $baru, $dampak, $catatan, $pindah) = $r;
	$h = $pindah . "<p style='margin:0 0 6px;'><b>Areal</b></p><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th>Status</th><th>Blok Lama</th><th>Ha Lama</th><th>Pokok Lama</th><th>Blok Baru</th><th>Ha Baru</th><th>Pokok Baru</th><th>Selisih Ha</th></tr></thead><tbody>";
	$tot = array(0, 0, 0, 0, 0, 0);
	foreach (array_unique(array_merge(array_keys($lama), array_keys($baru))) as $f) {
		$a = isset($lama[$f]) ? $lama[$f] : array('ha' => 0, 'pokok' => 0, 'blok' => 0);
		$b = isset($baru[$f]) ? $baru[$f] : array('ha' => 0, 'pokok' => 0, 'blok' => 0);
		$h .= '<tr class=rowcontent><td>' . ($f == 'TB' ? 'Rencana TB' : $f) . '</td><td align=right>' . $a['blok'] . '</td><td align=right>' . uxl_n($a['ha'], 2) . '</td><td align=right>' . uxl_n($a['pokok']) . '</td><td align=right>' . $b['blok'] . '</td><td align=right>' . uxl_n($b['ha'], 2) . '</td><td align=right>' . uxl_n($b['pokok']) . '</td><td align=right>' . uxl_n($b['ha'] - $a['ha'], 2) . '</td></tr>';
	}
	$h .= '</tbody></table>';
	if (count($dampak) == 0) {
		return $h . "<p style='margin:8px 0 0;'>Belum ada kegiatan kebun di unit ini, jadi tidak ada pembagian biaya yang dihitung ulang.</p>" . uxl_areal_catatan($catatan);
	}
	$h .= "<p style='margin:10px 0 6px;'><b>Pembagian biaya kegiatan ke blok</b> (total per kegiatan dan sebaran bulan tetap)</p><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th>Fase</th><th>Divisi</th><th>Rp Lama</th><th>Rp Baru</th><th>Selisih</th></tr></thead><tbody>";
	$ubah = 0;
	foreach ($dampak as $fase => $d) {
		$div = array();
		foreach ($d['divisi'] as $k => $x) {
			$div[strtok($k, '|')] = 1;
		}
		ksort($div);
		$ubah += $d['berubah'];
		$h .= "<tr class=rowcontent style='font-weight:bold;background-color:#EEF4FB;'><td colspan=5>" . $fase . ': ' . $d['berubah'] . ' dari ' . $d['kelompok'] . ' baris kegiatan dibagi ulang, blok ' . count($d['bloklama']) . ' menjadi ' . count($d['blokbaru']) . ($d['lewat'] > 0 ? ', ' . $d['lewat'] . ' dilewati (sudah ditutup atau tidak ada luas)' : '') . '</td></tr>';
		foreach ($div as $x => $y) {
			$a = isset($d['divisi'][$x . '|lama']) ? $d['divisi'][$x . '|lama'] : 0;
			$b = isset($d['divisi'][$x . '|baru']) ? $d['divisi'][$x . '|baru'] : 0;
			if (abs($a) < 0.5 and abs($b) < 0.5) {
				continue;
			}
			$h .= '<tr class=rowcontent><td>' . $fase . '</td><td>' . uxl_h($x) . '</td><td align=right>' . uxl_n($a) . '</td><td align=right>' . uxl_n($b) . "</td><td align=right" . (abs($b - $a) >= 1 ? " style='color:#B03A2E;'" : '') . '>' . uxl_n($b - $a) . '</td></tr>';
		}
	}
	$h .= '</tbody></table>';
	if ($ubah == 0) {
		$h .= "<p style='margin:6px 0 0;'>Luas yang dipakai pembagian tidak berubah, jadi baris kegiatan tetap.</p>";
	}
	return $h . uxl_areal_catatan($catatan);
}

function uxl_areal_catatan($catatan)
{
	$h = '';
	foreach (array_values(array_unique($catatan)) as $x) {
		$h .= "<div style='padding:5px;margin:4px 0;background-color:#FCF3CF;color:#7D6608;'>" . uxl_h($x) . '</div>';
	}
	return $h;
}
