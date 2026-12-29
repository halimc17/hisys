<?php
/*
 * Hitungan Ringkasan RAT PT PPP, dipakai bersama oleh:
 *   - bgt_slave_2ringkasanrat.php : laporan Ringkasan RAT
 *   - bgt_slave_uploadexcel.php   : dashboard di menu Upload Budget
 * Berisi pembacaan data dan susunan barisnya saja, supaya angka di kedua menu selalu sama.
 *
 * Budget : bgt_budget, bgt_kapital, bgt_blok, bgt_produksi_kebun, bgt_produksi_pks pada tahun itu.
 *          Syarat baris sama dengan view bgt_budget_detail dan bgt_kapital: BGT, atau PTA yang sudah disetujui.
 *          Budget traksi/bengkel (TRK, WS) tidak dijumlahkan karena sudah masuk ke kegiatan sebagai VRA.
 * Aktual : jurnal satu tahun sebelumnya, akun dan kolomnya sama dengan Rekap Biaya (bgt_slave_2rekapbyy.php):
 *          611, 621, 126, 128, 7, dan 127 yang punya nomor aset (keu_jurnaldt_vw.jumlah). Di sini dibaca langsung
 *          dari keu_jurnaldt supaya memakai index, isinya sama karena view hanya left join.
 */
define('RRT_PT', 'PPP');
define('RRT_INTI', 'PPPE');      # unit kebun inti, unit kebun lain adalah plasma
define('RRT_BIBIT', '909');      # 3 digit awal kode barang KECAMBAH DAN BIBIT, kode budgetnya M-909
# kegiatan baru yang belum ada di Setup Kegiatan (kode request, mis. newreq_33, Conserv_001): bgt_budget.kegiatan kosong (FK ke setup_kegiatan),
# kode dan namanya ditulis di akhir keterangan: "Upload Excel TM|#REQ=newreq_33=Nama kegiatan"
define('RRT_REQ', '|#REQ=');
define('RRT_BRG', '|#BRG='); # nama barang material pengajuan baru, ditulis paling akhir di keterangan

function rrt_ambil($sql, $isi = array())
{
	global $owlPDO;
	$st = $owlPDO->prepare($sql);
	$st->execute(array_values($isi));
	return $st->fetchAll(PDO::FETCH_ASSOC);
}

function rrt_tanya($daftar)
{
	return implode(',', array_fill(0, count($daftar), '?'));
}

# teks latin1 dari database ke utf-8
# kode request kegiatan, capex, atau barang yang belum punya kode HISYS
function rrt_req_kode($kode)
{
	return preg_match('/^(newreq|conserv)/i', trim((string)$kode)) == 1;
}

# uraian baris laporan yang diberi tanda [BARU]: kegiatan kode request, capex tanpa kode barang atau dengan kode request
function rrt_baru($uraian)
{
	return strpos((string)$uraian, '[BARU] ') === 0;
}

/*
 * Akun pengajuan baru di Biaya Umum (kode newreq/Conserv, belum ada di Daftar Akun). bgt_budget.noakun wajib ada di keu_5akun
 * (foreign key), jadi noakun dikosongkan (NULL) dan kodenya ditulis di awal keterangan: "[AKUN Conserv_001] Nama (TK x, ...)".
 */
function rrt_umum_ket($kode, $ket)
{
	return rrt_req_kode($kode) ? '[AKUN ' . $kode . '] ' . $ket : $ket;
}

# no akun baris Biaya Umum untuk SQL: noakun, atau kode akun pengajuan baru di keterangan
function rrt_akun_sql($a)
{
	return "if(" . $a . ".noakun is null and " . $a . ".keterangan like '[AKUN %',substring_index(substring(" . $a . ".keterangan,7),']',1),ifnull(" . $a . ".noakun,''))";
}

# nama akun di keterangan baris Biaya Umum hasil upload: "[AKUN kode] Nama Akun [HM ...] (TK x, Material y, ...)"
function rrt_umum_nama($ket)
{
	$ket = preg_replace('/^\[AKUN [^\]]*\] /', '', (string)$ket);
	return preg_match('/^(.*?)(?: \[HM [^\[\]]*\])? \([^()]*\)$/s', $ket, $m) ? trim($m[1]) : '';
}

# tambahan keterangan untuk kegiatan kode request
function rrt_req_ket($kode, $nama)
{
	return RRT_REQ . $kode . '=' . trim(str_replace(array('|', '='), ' ', (string)$nama));
}

# kode barang material pengajuan baru: 3 digit kelompok barang + REQ + nomor urut, contoh 311REQ001
function rrt_brg_kode($kode)
{
	return preg_match('/^\d{3}REQ\d{3}$/', trim((string)$kode)) == 1;
}

function rrt_brg_ket($nama)
{
	return RRT_BRG . trim(str_replace(array('|', '='), ' ', (string)$nama));
}

# keterangan => array(keterangan tanpa nama barang baru, nama barang baru)
function rrt_brg_pisah($ket)
{
	$ket = (string)$ket;
	$p = strpos($ket, RRT_BRG);
	return $p === false ? array($ket, '') : array(substr($ket, 0, $p), substr($ket, $p + strlen(RRT_BRG)));
}

# keterangan => array(keterangan tanpa kode request, kode request, nama)
function rrt_req_pisah($ket)
{
	list($ket) = rrt_brg_pisah($ket);
	$p = strpos($ket, RRT_REQ);
	if ($p === false) {
		return array($ket, '', '');
	}
	$x = explode('=', substr($ket, $p + strlen(RRT_REQ)), 2);
	return array(substr($ket, 0, $p), $x[0], isset($x[1]) ? $x[1] : '');
}

# SQL kode request dari keterangan baris budget alias $a, '' bila bukan kegiatan baru
function rrt_req_sql($a)
{
	return "if(" . $a . ".kegiatan is null and locate('" . RRT_REQ . "'," . $a . ".keterangan)>0,substring_index(substring_index(" . $a . ".keterangan,'" . RRT_REQ . "',-1),'=',1),'')";
}

# kegiatan kode request yang ada di budget: [kode => namakegiatan, satuan, noakun, kelompok (fase), baru]
function rrt_req_daftar($tahun, $unit)
{
	$hasil = array();
	if (count($unit) == 0) {
		return $hasil;
	}
	foreach (rrt_ambil("select b.keterangan, max(b.satuanv) satuan, max(b.noakun) noakun from bgt_budget b where b.tahunbudget=? and left(b.kodeorg,4) in (" . rrt_tanya($unit) . ")
		and b.kegiatan is null and locate('" . RRT_REQ . "',b.keterangan)>0 group by b.keterangan", array_merge(array($tahun), $unit)) as $bar) {
		list($ket, $kode, $nama) = rrt_req_pisah($bar['keterangan']);
		$fase = strtok(substr($ket, strlen('Upload Excel ')), '|,');
		$fase = $fase == 'LC-TB' ? 'TB' : $fase;
		if (!isset($hasil[$kode])) {
			$hasil[$kode] = array('kodekegiatan' => $kode, 'namakegiatan' => $nama, 'satuan' => $bar['satuan'], 'noakun' => $bar['noakun'], 'kelompok' => $fase, 'baru' => 1);
		}
	}
	return $hasil;
}

function rrt_utf($teks)
{
	$teks = trim((string)$teks);
	return preg_match('//u', $teks) ? $teks : iconv('ISO-8859-1', 'UTF-8', $teks);
}

function rrt_h($teks)
{
	return htmlspecialchars(rrt_utf($teks), ENT_QUOTES, 'UTF-8');
}

# kunci = organisasi.tipe, sama dengan dropdown di bgt_2ringkasanrat.php. 'akun' = awalan akun biaya umum.
function rrt_jenis()
{
	return array(
		'KEBUN' => array('nama' => 'Kebun', 'akun' => array('7')),
		'HOLDING' => array('nama' => 'HO', 'akun' => array('7', '8')),
		'PABRIK' => array('nama' => 'Pabrik', 'akun' => array('63', '7')),
		'KANWIL' => array('nama' => 'RO', 'akun' => array('7', '8'))
	);
}

function rrt_fase()
{
	return array('PNN' => 'Panen (PNN)', 'TM' => 'Rawat TM', 'TBM' => 'TBM', 'TB' => 'LC-TB', 'BBT' => 'Bibitan',
		'PKS' => 'Biaya Pabrik', 'BIBIT' => 'Pengadaan Bibit', 'UMUM' => 'Biaya Umum', 'CAPEX' => 'Capex', 'LAIN' => 'Lainnya (tanpa fase)');
}

/*
 * Jenis VRA mengikuti Excel RAT (sheet VRA dan Cek Alokasi VRA): nama input => array(kode, nama di rekap).
 * Dipakai template dan Upload Budget, dashboard, dan Ringkasan RAT.
 */
function rrt_jenis_vra()
{
	return array(
		'VRA Bucket' => array('BU', 'BUCKET'), 'VRA Breaker' => array('BR', 'BREAKER'), 'VRA Compactor' => array('CM', 'COMPACTOR'), 'VRA Jeep-Car' => array('CAR', 'JEEP CAR'),
		'VRA DT' => array('DT', 'DUMP TRUK'), 'VRA Excavator 200/210 Breaker' => array('EX', 'EXCAVATOR 210'), 'VRA Excavator 110/130/135' => array('EX', 'EXCAVATOR 135'),
		'VRA WTR-4 Trailer' => array('FT', 'FARM TRACTOR'), 'VRA Loader' => array('LD', 'BACKHOE LOADER'), 'VRA Bus' => array('TB', 'BUS'), 'VRA Trailer' => array('TL', 'TRAILER'),
		'VRA Genset' => array('GS', 'GENSET'), 'VRA Kompresor' => array('KOM', 'KOMPRESOR'), 'VRA Mini Excavator 50/60/65' => array('EXM', 'EXCAVATOR MINI'), 'VRA Las' => array('ML', 'LAS'),
		'VRA Mesin Lainnya' => array('MA', 'MESIN LAINNYA'), 'VRA Water Pump' => array('WP', 'MESIN POMPA AIR')
	);
}

# jenis kendaraan HISYS (vhc_5jenisvhc) ke jenis VRA di Excel RAT. Excavator dibedakan dari tipe yang tertulis di detail kendaraan.
function rrt_jenis_alat($jenis, $detail)
{
	$peta = array('BC' => 'VRA Bucket', 'BR' => 'VRA Breaker', 'CM' => 'VRA Compactor', 'DT' => 'VRA DT', 'FT' => 'VRA WTR-4 Trailer', 'LD' => 'VRA Loader', 'TB' => 'VRA Bus', 'MU' => 'VRA Bus', 'TL' => 'VRA Trailer',
		'TT' => 'VRA Trailer', 'GZ' => 'VRA Genset', 'KM' => 'VRA Kompresor', 'MC' => 'VRA Kompresor', 'LS' => 'VRA Las', 'JD' => 'VRA Mini Excavator 50/60/65');
	if ($jenis == 'EX') {
		if (stripos($detail, 'mini') !== false) {
			return 'VRA Mini Excavator 50/60/65';
		}
		return preg_match('/\b(110|130|135|138)\b/', $detail) ? 'VRA Excavator 110/130/135' : 'VRA Excavator 200/210 Breaker';
	}
	if (in_array($jenis, array('DR', 'ML', 'MT', 'PH', 'SA', 'FE', 'MP', 'JP', 'MS', 'AM', 'PU'))) {
		return 'VRA Jeep-Car';
	}
	if (in_array($jenis, array('AL', 'EF', 'PM', 'PS', 'RD', 'SB', 'MA'))) {
		return 'VRA Water Pump';
	}
	return isset($peta[$jenis]) ? $peta[$jenis] : 'VRA Mesin Lainnya';
}

# komponen biaya kendaraan: judul kolom Excel => array(kode budget, akun, nama). Kode suku cadang mengikuti jenis kendaraan.
function rrt_komponen_vra()
{
	return array(
		'upah' => array('SDM-TK', '4110201', 'Upah'), 'bbm' => array('M-351', '4110203', 'BBM'), 'pelumas' => array('M-352', '4110203', 'Pelumas'), 'suku cadang' => array('M-333', '4110204', 'Suku Cadang'),
		'service eksternal' => array('TRANSIT', '4110206', 'Service Eksternal'), 'pajak & asuransi' => array('TRANSIT', '4110207', 'Pajak & Asuransi'), 'lain' => array('TRANSIT', '4110209', 'Lain-lain')
	);
}

function rrt_komponen()
{
	return array('TK' => 'Tenaga Kerja', 'MAT' => 'Material', 'VRA' => 'VRA', 'KONTRAK' => 'Kontrak', 'LAIN' => 'Tidak dirinci');
}

# unit PPP yang boleh diakses user: kode => tipe
function rrt_unit_user()
{
	$milik = getOrgDetail(1);
	$kode = is_array($milik) ? array_keys($milik) : array();
	$unit = array();
	if (count($kode) > 0) {
		foreach (rrt_ambil("select kodeorganisasi, tipe from organisasi where induk=? and length(kodeorganisasi)=4 and kodeorganisasi in (" . rrt_tanya($kode) . ") order by kodeorganisasi", array_merge(array(RRT_PT), $kode)) as $bar) {
			$unit[$bar['kodeorganisasi']] = $bar['tipe'];
		}
	}
	return $unit;
}

function rrt_param()
{
	$tahun = checkPostGet('tahun', '');
	$jenis = checkPostGet('jenis', '');
	$unit = checkPostGet('unit', '');
	$daftar = rrt_jenis();
	if (!is_string($tahun) or !preg_match('/^20\d\d$/D', $tahun)) {
		exit('Warning : Tahun budget harus 4 angka.');
	}
	if (!is_string($jenis) or !isset($daftar[$jenis])) {
		exit('Warning : Jenis budget belum dipilih.');
	}
	$milik = array_keys(rrt_unit_user(), $jenis);
	if (count($milik) == 0) {
		exit('Warning : Anda tidak punya akses ke unit ' . $daftar[$jenis]['nama'] . ' ' . RRT_PT . '.');
	}
	if (!is_string($unit) or ($unit != '' and !in_array($unit, $milik, true))) {
		exit('Warning : Unit tidak sesuai dengan jenis budget atau akses anda.');
	}
	return array((int)$tahun, $jenis, $unit == '' ? $milik : array($unit));
}

function rrt_tambah(&$wadah, $k1, $k2, $nilai)
{
	if (!isset($wadah[$k1][$k2])) {
		$wadah[$k1][$k2] = 0;
	}
	$wadah[$k1][$k2] += $nilai;
}

/* =====================================================================================
 * DATA
 * ===================================================================================== */
# $rinci: aktual dipisah per kegiatan (lebih berat). $hanya: hanya fase ini yang dibutuhkan, akun fase lain tidak dibaca.
# $opsi dipakai dashboard Upload Budget: 'tanpaaktual' = jurnal tidak dibaca, 'lengkap' = kolom dan baris persis seperti sheet Rangkuman
# template, 'syarat' = syarat tambahan per tabel (kunci budget, kapital, blok, produksi, olah) dengan nama lain tabel b.
function rrt_data($tahun, $jenis, $unit, $rinci, $hanya = '', $opsi = array())
{
	$daftar = rrt_jenis();
	$syarat = isset($opsi['syarat']) ? $opsi['syarat'] : array();
	$d = array('tahun' => $tahun, 'jenis' => $jenis, 'namajenis' => $daftar[$jenis]['nama'], 'unit' => $unit, 'awalan' => $daftar[$jenis]['akun'],
		'lengkap' => !empty($opsi['lengkap']), 'syarat' => $syarat + array('budget' => '', 'kapital' => '', 'blok' => '', 'produksi' => '', 'olah' => ''), 'olah' => array(), 'tglaktual' => '',
		'budget' => array(), 'komponen' => array(), 'komponenrinci' => array(), 'aktual' => array(), 'areal' => array(), 'ton' => array(),
		'luar' => array(), 'faserinci' => array(), 'kegiatan' => array(), 'campur' => array(), 'akunlain' => array(), 'akunbaru' => array());

	# akun => fase menurut Setup Kegiatan; akun yang dipakai lebih dari satu fase harus dilihat per kegiatan
	$perakun = array();
	foreach (rrt_ambil("select kodekegiatan, namakegiatan, satuan, noakun, kelompok from setup_kegiatan") as $bar) {
		$d['kegiatan'][$bar['kodekegiatan']] = $bar;
		if (in_array($bar['kelompok'], array('PNN', 'TM', 'TBM', 'TB', 'BBT'))) {
			$perakun[$bar['noakun']][$bar['kelompok']] = 1;
		}
	}
	if ($jenis == 'KEBUN') {
		$d['kegiatan'] += rrt_req_daftar($tahun, $unit);
	}
	$d['faseakun'] = array();
	foreach ($perakun as $akun => $kel) {
		if (count($kel) > 1) {
			$d['campur'][] = (string)$akun;
		} else {
			$d['faseakun'][$akun] = key($kel);
		}
	}
	if ($jenis == 'PABRIK') {
		# biaya pabrik dirinci per stasiun, kode stasiun menempati tempat kode kegiatan
		foreach (rrt_ambil("select kodeorganisasi, namaorganisasi from organisasi where tipe='STATION' and left(kodeorganisasi,4) in (" . rrt_tanya($unit) . ")", $unit) as $bar) {
			$d['kegiatan'][$bar['kodeorganisasi']] = array('namakegiatan' => $bar['namaorganisasi'], 'satuan' => '', 'kelompok' => '');
		}
	}
	rrt_budget($d);
	$d['tahunlalu'] = $tahun - 1;
	if (empty($opsi['tanpaaktual'])) {
		rrt_aktual($d, $rinci, $hanya);
	}
	if ($jenis == 'KEBUN' and $hanya == '') {
		rrt_areal($d);
	}
	if ($jenis == 'PABRIK' and $hanya == '') {
		rrt_olah($d);
	}

	# kolom budget: judul => daftar unit
	$d['kolom'] = array();
	$d['kolomunit'] = array();
	if (count($unit) == 1) {
		$d['kolom'][$unit[0]] = $unit;
	} else {
		if ($jenis == 'KEBUN') {
			$d['kolom']['INTI'] = array_values(array_intersect($unit, array(RRT_INTI)));
			$d['kolom']['PLASMA'] = array_values(array_diff($unit, array(RRT_INTI)));
		}
		$d['kolom']['TOTAL'] = $unit;
		foreach ($unit as $u) {
			if ($jenis != 'KEBUN' or $u != RRT_INTI) {
				$d['kolomunit'][$u] = array($u);
			}
		}
	}
	return $d;
}

function rrt_fase_baris($d, $akun, $kegiatan)
{
	$akun = (string)$akun;
	if ($d['jenis'] == 'PABRIK' and (strpos($akun, '63') === 0 or strpos($akun, '7') === 0)) {
		# aktual akun pabrik mengikuti tempat akun itu dibudgetkan. Yang tidak dibudgetkan atau ada di dua tempat:
		# material, tenaga kerja langsung, angkut, dan mesin = Biaya Pabrik, selain itu Biaya Umum.
		if (isset($d['fasepks'][$akun]) and count($d['fasepks'][$akun]) == 1) {
			return key($d['fasepks'][$akun]);
		}
		return in_array(substr($akun, 0, 5), array('63101', '63102', '63103', '63201')) ? 'PKS' : 'UMUM';
	}
	if (isset($d['faseakun'][$akun])) {
		return $d['faseakun'][$akun];
	}
	if (in_array($akun, $d['campur'], true) and isset($d['kegiatan'][$kegiatan]) and in_array($d['kegiatan'][$kegiatan]['kelompok'], array('PNN', 'TM', 'TBM', 'TB', 'BBT'))) {
		return $d['kegiatan'][$kegiatan]['kelompok'];
	}
	if (isset($d['akunlain'][$akun])) {
		return $d['akunlain'][$akun];
	}
	foreach (array('611' => 'PNN', '621' => 'TM', '126' => 'TBM', '128' => 'BBT', '127' => 'CAPEX') as $awal => $fase) {
		if (strpos($akun, (string)$awal) === 0) {
			return $fase;
		}
	}
	foreach ($d['awalan'] as $awal) {
		if (strpos($akun, $awal) === 0) {
			return 'UMUM';
		}
	}
	return $akun == '' ? 'LAIN' : 'UMUM';
}

# kode kegiatan satu baris budget; biaya pabrik memakai kode stasiun
function rrt_sql_kegiatan($d)
{
	return $d['jenis'] == 'PABRIK' ? "if(b.kodebudget<>'UMUM' and length(b.kodeorg)>=6,left(b.kodeorg,6),'')" : "ifnull(b.kegiatan," . rrt_req_sql('b') . ")";
}

function rrt_budget(&$d)
{
	$syarat = "b.tahunbudget=? and left(b.kodeorg,4) in (" . rrt_tanya($d['unit']) . ") and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1'))" . $d['syarat']['budget'];
	$isi = array_merge(array($d['tahun']), $d['unit']);

	foreach (rrt_ambil("select tipebudget, sum(rupiah) rp from bgt_budget b where " . $syarat . " and tipebudget in ('TRK','WS') group by tipebudget", $isi) as $bar) {
		$d['luar'][$bar['tipebudget']] = (float)$bar['rp'];
	}

	# biaya umum hasil upload menyimpan rincian komponennya di keterangan, jadi dibaca per baris
	$pabrik = $d['jenis'] == 'PABRIK';
	$d['fasepks'] = array();
	$sql = "select left(b.kodeorg,4) unit, b.kodebudget, " . rrt_sql_kegiatan($d) . " kg, if(b.kodebudget='UMUM'," . rrt_akun_sql('b') . ",ifnull(b.noakun,'')) noakun,
		if(b.kodebudget='UMUM',b.keterangan,'') ket, sum(b.rupiah) rp
		from bgt_budget b where " . $syarat . " and b.tipebudget not in ('TRK','WS')
		group by unit, kodebudget, kg, noakun, ket, if(b.kodebudget='UMUM',b.kunci,0)";
	foreach (rrt_ambil($sql, $isi) as $bar) {
		$bar['kegiatan'] = $bar['kg'];
		$rp = (float)$bar['rp'];
		# akun pengajuan baru (kode newreq/Conserv, belum ada di Daftar Akun): namanya hanya ada di keterangan
		if ($bar['kodebudget'] == 'UMUM' and rrt_req_kode($bar['noakun'])) {
			$d['akunbaru'][$bar['noakun']] = rrt_umum_nama(rrt_utf($bar['ket']));
		}
		if ($pabrik) {
			$fase = $bar['kodebudget'] == 'UMUM' ? 'UMUM' : 'PKS';
			$d['fasepks'][$bar['noakun']][$fase] = 1;
			if ($fase == 'UMUM' and !rrt_akun_pokok($d, $bar['noakun'])) {
				$d['akunlain'][$bar['noakun']] = 'UMUM';
			}
		} else if ($bar['kodebudget'] == 'M-' . RRT_BIBIT) {
			$fase = 'BIBIT';
		} else if ($bar['kodebudget'] == 'UMUM') {
			$fase = 'UMUM';
			if (!rrt_akun_pokok($d, $bar['noakun'])) {
				$d['akunlain'][$bar['noakun']] = 'UMUM';
			}
		} else {
			$fase = rrt_fase_baris($d, $bar['noakun'], $bar['kegiatan']);
		}
		$kunci = $fase . '|' . $bar['noakun'] . '|' . $bar['kegiatan'];
		$d['faserinci'][$bar['kodebudget'] . '|' . $bar['noakun'] . '|' . $bar['kegiatan']] = $fase;
		rrt_tambah($d['budget'], $kunci, $bar['unit'], $rp);
		foreach (rrt_pecah_komponen($bar['kodebudget'], $bar['ket'], $rp) as $k => $x) {
			rrt_tambah($d['komponen'], $fase . '|' . $k, $bar['unit'], $x);
			rrt_tambah($d['komponenrinci'], $kunci, $k, $x);
		}
	}

	$sql = "select b.kodeunit unit, ifnull(t.akunaset,'') noakun, sum(b.hargatotal) rp from bgt_kapital b left join sdm_5tipeasset t on b.jeniskapital=t.kodetipe
		where b.tahunbudget=? and b.kodeunit in (" . rrt_tanya($d['unit']) . ") and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1'))" . $d['syarat']['kapital'] . " group by 1, 2";
	foreach (rrt_ambil($sql, $isi) as $bar) {
		# jenis aset di luar akun 127 (misalnya aset tak berwujud) ikut dicari aktualnya
		if ($bar['noakun'] != '' and !rrt_akun_pokok($d, $bar['noakun'])) {
			$d['akunlain'][$bar['noakun']] = 'CAPEX';
		}
		rrt_tambah($d['budget'], 'CAPEX|' . $bar['noakun'] . '|', $bar['unit'], (float)$bar['rp']);
	}
}

# akun yang fasenya sudah pasti dari awalan kodenya
function rrt_akun_pokok($d, $akun)
{
	foreach (array_merge(array('611', '621', '126', '127', '128'), $d['awalan']) as $awal) {
		if (strpos((string)$akun, (string)$awal) === 0) {
			return true;
		}
	}
	return false;
}

# rupiah satu baris budget => komponen TK, Material, VRA, Kontrak
function rrt_pecah_komponen($kode, $ket, $rp)
{
	if ($kode == 'UMUM') {
		# contoh keterangan dari Upload Budget: "Gaji (TK 1.000, Material 2.000)"
		$hasil = array();
		if (preg_match('/\(([^()]*)\)$/', trim((string)$ket), $m)) {
			$nama = array('TK' => 'TK', 'Material' => 'MAT', 'VRA' => 'VRA', 'Kontrak' => 'KONTRAK');
			foreach (explode(', ', $m[1]) as $x) {
				if (!preg_match('/^(TK|Material|VRA|Kontrak) ([\d.]+)$/', $x, $n)) {
					$hasil = array();
					break;
				}
				$hasil[$nama[$n[1]]] = (float)str_replace('.', '', $n[2]);
			}
		}
		# dipakai hanya bila jumlahnya memang sama dengan rupiah barisnya (selisih pembulatan ke rupiah)
		if (count($hasil) > 0 and abs(array_sum($hasil) - $rp) <= 4) {
			$akhir = key(array_slice($hasil, -1, 1, true));
			$hasil[$akhir] += $rp - array_sum($hasil);
			return $hasil;
		}
		return array('LAIN' => $rp);
	}
	if (substr($kode, 0, 2) == 'M-' or $kode == 'TOOL') {
		return array('MAT' => $rp);
	}
	if (substr($kode, 0, 3) == 'VHC') {
		return array('VRA' => $rp);
	}
	if ($kode == 'KONTRAK') {
		return array('KONTRAK' => $rp);
	}
	if (substr($kode, 0, 3) == 'SDM' or $kode == 'SUPERVISI') {
		return array('TK' => $rp);
	}
	return array('LAIN' => $rp);
}

function rrt_aktual(&$d, $rinci, $hanya)
{
	$lalu = $d['tahunlalu'];
	$dasar = "kodeorg in (" . rrt_tanya($d['unit']) . ") and tanggal between ? and ?";
	$isi = array_merge($d['unit'], array($lalu . '-01-01', $lalu . '-12-31'));
	$akhir = rrt_ambil("select max(tanggal) t from keu_jurnaldt where " . $dasar, $isi);
	$d['tglaktual'] = (string)$akhir[0]['t'];
	if ($d['tglaktual'] == '' or $hanya == 'LAIN') {
		return;
	}

	$kebun = $d['jenis'] == 'KEBUN';
	$pabrik = $d['jenis'] == 'PABRIK';
	$perfase = array('PNN' => array('611'), 'TM' => array('621'), 'TBM' => array('126'), 'TB' => array('126'), 'BBT' => array('128'), 'PKS' => $d['awalan'], 'UMUM' => $d['awalan']);
	$awalan = array();
	foreach ($perfase as $f => $x) {
		if (($f == 'UMUM' or ($f == 'PKS' ? $pabrik : $kebun)) and ($hanya == '' or $hanya == $f)) {
			$awalan = array_merge($awalan, $x);
		}
	}
	$awalan = array_values(array_unique($awalan));
	$umum = array_map('strval', array_keys($d['akunlain'], 'UMUM'));
	if ($hanya != '' and $hanya != 'UMUM') {
		# akun yang dipakai lebih dari satu fase bisa berawalan akun fase lain, misalnya Ketrek Brondolan (PNN) di akun 621
		$umum = $kebun && $hanya != 'CAPEX' ? $d['campur'] : array();
	}
	$simpan = function ($baris) use (&$d, $hanya) {
		foreach ($baris as $bar) {
			$f = rrt_fase_baris($d, $bar['noakun'], $bar['kg']);
			if ($hanya == '' or $hanya == $f) {
				rrt_tambah($d['aktual'], $f . '|' . $bar['noakun'] . '|' . $bar['kg'], $bar['kodeorg'], (float)$bar['j']);
			}
		}
	};

	if (count($awalan) + count($umum) > 0) {
		$syarat = array();
		$isi1 = $isi;
		foreach ($awalan as $a) {
			$syarat[] = 'noakun like ?';
			$isi1[] = $a . '%';
		}
		if (count($umum) > 0) {
			$syarat[] = 'noakun in (' . rrt_tanya($umum) . ')';
			$isi1 = array_merge($isi1, $umum);
		}
		$syarat = $dasar . ' and (' . implode(' or ', $syarat) . ')';
		# biaya umum dibudgetkan per akun, jadi cukup per akun
		$perkegiatan = ($rinci and $hanya != 'UMUM');
		$pisah = ($kebun and !$perkegiatan and count($d['campur']) > 0);
		$kg = $pabrik ? "if(length(kodeblok)>=6,left(kodeblok,6),'')" : "if(noakun like '7%' or noakun like '8%','',ifnull(kodekegiatan,''))";
		$simpan(rrt_ambil("select kodeorg, noakun, " . ($perkegiatan ? $kg : "''") . " kg, sum(jumlah) j from keu_jurnaldt where " . $syarat
			. ($pisah ? " and noakun not in (" . rrt_tanya($d['campur']) . ")" : "") . " group by kodeorg, noakun, kg", $pisah ? array_merge($isi1, $d['campur']) : $isi1));
		if ($pisah) {
			$simpan(rrt_ambil("select kodeorg, noakun, ifnull(kodekegiatan,'') kg, sum(jumlah) j from keu_jurnaldt where " . $syarat
				. " and noakun in (" . rrt_tanya($d['campur']) . ") group by kodeorg, noakun, kg", array_merge($isi1, $d['campur'])));
		}
	}

	if ($hanya == '' or $hanya == 'CAPEX') {
		# perolehan aset: hanya jurnal yang punya nomor aset (sama dengan Rekap Biaya), tanpa jurnal penyusutan
		$lain = array_map('strval', array_keys($d['akunlain'], 'CAPEX'));
		$simpan(rrt_ambil("select kodeorg, noakun, '' kg, sum(jumlah) j from keu_jurnaldt where " . $dasar . " and (noakun like '127%'" . (count($lain) > 0 ? " or noakun in (" . rrt_tanya($lain) . ")" : "") . ")
			and kodeasset<>'' and nojurnal not like '%/DEP%' group by kodeorg, noakun", array_merge($isi, $lain)));
	}

	# bibit di budget punya baris sendiri, jadi pemakaian bibit di jurnal dipindah dari fasenya ke baris itu
	if ($kebun and $hanya != 'UMUM' and $hanya != 'CAPEX') {
		$bibit = rrt_ambil("select kodeorg, noakun, " . ($rinci ? "ifnull(kodekegiatan,'')" : "if(noakun in (" . rrt_tanya($d['campur']) . "),ifnull(kodekegiatan,''),'')") . " kg, sum(jumlah) j from keu_jurnaldt
			where " . $dasar . " and (noakun like '126%' or noakun like '128%' or noakun like '621%') and kodebarang like '" . RRT_BIBIT . "%' group by kodeorg, noakun, kg", array_merge($rinci ? array() : $d['campur'], $isi));
		foreach ($bibit as $bar) {
			$f = rrt_fase_baris($d, $bar['noakun'], $bar['kg']);
			$ekor = '|' . $bar['noakun'] . '|' . $bar['kg'];
			if ($hanya == '' or $hanya == $f) {
				rrt_tambah($d['aktual'], $f . $ekor, $bar['kodeorg'], -(float)$bar['j']);
			}
			if ($hanya == '' or $hanya == 'BIBIT') {
				rrt_tambah($d['aktual'], 'BIBIT' . $ekor, $bar['kodeorg'], (float)$bar['j']);
			}
		}
	}
}

function rrt_areal(&$d)
{
	$isi = array_merge(array($d['tahun']), $d['unit']);
	foreach (rrt_ambil("select left(b.kodeblok,4) unit, b.statusblok, b.thntnm, sum(b.hathnini) ha, sum(if(b.statusblok='TB',greatest(b.hathnini,ifnull(b.lcthnini,0)),ifnull(b.lcthnini,0))) tb
		from bgt_blok b where b.tahunbudget=? and left(b.kodeblok,4) in (" . rrt_tanya($d['unit']) . ")" . $d['syarat']['blok'] . " group by 1, 2, 3", $isi) as $bar) {
		if ($bar['statusblok'] == 'TM') {
			rrt_tambah($d['areal'], 'TM', $bar['unit'], (float)$bar['ha']);
		} else if ($bar['statusblok'] == 'TBM') {
			$umur = min(3, max(1, $d['tahun'] - (int)$bar['thntnm']));
			rrt_tambah($d['areal'], 'TBM' . $umur, $bar['unit'], (float)$bar['ha']);
		}
		rrt_tambah($d['areal'], 'TB', $bar['unit'], (float)$bar['tb']);
	}
	foreach (rrt_ambil("select b.kodeunit unit, sum(b.totalkg)/1000 ton from bgt_produksi_kebun b where b.tahunbudget=? and b.kodeunit in (" . rrt_tanya($d['unit']) . ")" . $d['syarat']['produksi'] . " group by 1", $isi) as $bar) {
		$d['ton'][$bar['unit']] = (float)$bar['ton'];
	}
	foreach (rrt_ambil("select left(b.kodeorg,4) unit, sum(b.jumlah) pokok, sum(if(b.keterangan like 'Upload Excel%Kebutuhan Bibit',b.volume,b.jumlah)) butuh from bgt_budget b where b.tahunbudget=? and left(b.kodeorg,4) in (" . rrt_tanya($d['unit']) . ")
		and b.kodebudget='M-" . RRT_BIBIT . "' and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1'))" . $d['syarat']['budget'] . " group by 1", $isi) as $bar) {
		rrt_tambah($d['areal'], 'BIBIT', $bar['unit'], (float)$bar['pokok']);
		rrt_tambah($d['areal'], 'BUTUH', $bar['unit'], (float)$bar['butuh']);
		rrt_tambah($d['areal'], 'SEDIA', $bar['unit'], $bar['butuh'] - $bar['pokok']);
	}
}

# produksi olah pabrik dalam ton; CPO dan PK = TBS olah x rendemen, sama dengan view bgt_produksi_pks_vw
function rrt_olah(&$d)
{
	foreach (rrt_ambil("select b.millcode unit, sum(b.kgolah)/1000 tbs, sum(b.kgolah*b.oerbunch)/100000 cpo, sum(b.kgolah*b.oerkernel)/100000 pk
		from bgt_produksi_pks b where b.tahunbudget=? and b.millcode in (" . rrt_tanya($d['unit']) . ")" . $d['syarat']['olah'] . " group by 1", array_merge(array($d['tahun']), $d['unit'])) as $bar) {
		foreach (array('TBS' => 'tbs', 'CPO' => 'cpo', 'PK' => 'pk') as $k => $x) {
			rrt_tambah($d['olah'], $k, $bar['unit'], (float)$bar[$x]);
		}
	}
}

/* =====================================================================================
 * SUSUNAN LAPORAN, dipakai bersama oleh tampilan dan Excel
 * ===================================================================================== */
# Rincian tambahan. Syarat barisnya sama dengan rrt_budget(), jadi jumlahnya cocok dengan ringkasan.
function rrt_syarat_budget($d)
{
	return array("b.tahunbudget=? and left(b.kodeorg,4) in (" . rrt_tanya($d['unit']) . ") and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1')) and b.tipebudget not in ('TRK','WS')" . $d['syarat']['budget'],
		array_merge(array($d['tahun']), $d['unit']));
}

# biaya per bulan: judul => 12 nilai
function rrt_bulanan($d)
{
	list($syarat, $isi) = rrt_syarat_budget($d);
	$rp = $k = array();
	for ($i = 1; $i <= 12; $i++) {
		$rp[] = sprintf('sum(s.rp%02d)', $i);
		$k[] = sprintf('sum(b.k%02d)', $i);
	}
	$ambil = function ($sql) use ($isi) {
		$bar = rrt_ambil($sql, $isi);
		return array_map('floatval', array_values($bar[0]));
	};
	$hasil = array(
		'Biaya (tanpa Capex)' => $ambil("select " . implode(',', $rp) . " from bgt_budget b inner join bgt_distribusi s on s.kunci=b.kunci where " . $syarat),
		'Capex' => $ambil("select " . implode(',', $k) . " from bgt_kapital b where b.tahunbudget=? and b.kodeunit in (" . rrt_tanya($d['unit']) . ") and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1'))" . $d['syarat']['kapital'])
	);
	$total = array();
	foreach ($hasil['Capex'] as $i => $x) {
		$total[] = $x + $hasil['Biaya (tanpa Capex)'][$i];
	}
	$hasil['Total'] = $total;
	return $hasil;
}

# produksi per bulan dalam ton: [uraian, satuan, 12 nilai, baris jumlah?].
# Kebun: per divisi lalu TOTAL. Pabrik: TBS olah, CPO, PK, lalu TBS per sumber.
function rrt_produksi($d)
{
	$isi = array_merge(array($d['tahun']), $d['unit']);
	$hasil = $kol = array();
	if ($d['jenis'] == 'KEBUN') {
		for ($i = 1; $i <= 12; $i++) {
			$kol[] = sprintf('sum(b.kg%1$02d)/1000 as b%1$02d', $i);
		}
		$total = array_fill(0, 12, 0);
		foreach (rrt_ambil("select left(b.kodeblok,6) divisi, " . implode(',', $kol) . " from bgt_produksi_kebun b where b.tahunbudget=? and b.kodeunit in (" . rrt_tanya($d['unit']) . ")" . $d['syarat']['produksi'] . " group by 1 order by 1", $isi) as $bar) {
			$nama = array_shift($bar);
			$bar = array_map('floatval', array_values($bar));
			$hasil[] = array($nama, 'Ton', $bar, false);
			foreach ($bar as $i => $x) {
				$total[$i] += $x;
			}
		}
		if (count($hasil) > 0) {
			$hasil[] = array('TOTAL', 'Ton', $total, true);
		}
	} else if ($d['jenis'] == 'PABRIK') {
		foreach (array('a' => '', 'c' => '*b.oerbunch/100', 'k' => '*b.oerkernel/100') as $x => $kali) {
			for ($i = 1; $i <= 12; $i++) {
				$kol[] = sprintf('sum(b.olah%02d', $i) . $kali . sprintf(')/1000 as %s%02d', $x, $i);
			}
		}
		$jumlah = array_fill(0, 36, 0);
		$sumber = array();
		foreach (rrt_ambil("select if(b.kodeunit='tbsexternal',concat('TBS luar ',b.kodesupplier,' ',ifnull(max(p.namasupplier),'')),concat('TBS ',b.kodesupplier)) nama, " . implode(',', $kol) . "
			from bgt_produksi_pks b left join log_5supplier p on p.supplierid=b.kodesupplier where b.tahunbudget=? and b.millcode in (" . rrt_tanya($d['unit']) . ")" . $d['syarat']['olah'] . " group by b.kodeunit, b.kodesupplier order by b.kodeunit, b.kodesupplier", $isi) as $bar) {
			$nama = rrt_utf(array_shift($bar));
			$bar = array_map('floatval', array_values($bar));
			$sumber[] = array($nama, 'Ton', array_slice($bar, 0, 12), false);
			foreach ($bar as $i => $x) {
				$jumlah[$i] += $x;
			}
		}
		if (count($sumber) > 0) {
			$hasil = array_merge(array(array('TBS Olah', 'Ton', array_slice($jumlah, 0, 12), true), array('CPO', 'Ton', array_slice($jumlah, 12, 12), true), array('PK (Kernel)', 'Ton', array_slice($jumlah, 24, 12), true)), $sumber);
		}
	}
	return $hasil;
}

# material per barang, terbesar di atas
function rrt_barang($d)
{
	list($syarat, $isi) = rrt_syarat_budget($d);
	$hasil = array();
	foreach (rrt_ambil("select b.kodebarang, ifnull(max(m.namabarang),max(if(locate('" . RRT_BRG . "',b.keterangan)>0,substring_index(b.keterangan,'" . RRT_BRG . "',-1),null))) nama, max(b.satuanj) satuan, sum(b.jumlah) jumlah, sum(b.rupiah) rp from bgt_budget b left join log_5masterbarang m on m.kodebarang=b.kodebarang
		where " . $syarat . " and b.kodebudget like 'M-%' group by b.kodebarang having jumlah<>0 or rp<>0 order by rp desc, b.kodebarang", $isi) as $bar) {
		$bar['nama'] = (rrt_brg_kode($bar['kodebarang']) ? '[BARU] ' : '') . rrt_utf($bar['nama']);
		$bar['satuan'] = rrt_utf($bar['satuan']);
		$hasil[] = $bar;
	}
	return $hasil;
}

/*
 * Nama kendaraan yang belum ada di master (kode sementara, misalnya PPPE001NEW) menurut budget: diisi di sheet VRA Excel dan
 * tersimpan di keterangan baris TRK, 'Upload Excel VRA|komponen|jenis VRA|nama'. Barisnya ada di unit pemilik kendaraan,
 * sedangkan pemakainya bisa unit lain, jadi dicari tanpa menyaring unit. $tambah: nama dari file yang sedang di-Preview.
 */
function rrt_nama_vhc_baru($tahun, $tambah = null)
{
	static $nama = array();
	if (!isset($nama[$tahun])) {
		$nama[$tahun] = array();
		foreach (rrt_ambil("select b.kodevhc, max(b.keterangan) ket from bgt_budget b left join vhc_5master v on v.kodevhc=b.kodevhc
			where b.tahunbudget=? and b.tipebudget='TRK' and b.keterangan like 'Upload Excel VRA|%' and v.kodevhc is null group by b.kodevhc", array($tahun)) as $bar) {
			$ket = explode('|', $bar['ket'], 4);
			$nama[$tahun][$bar['kodevhc']] = isset($ket[3]) ? rrt_utf($ket[3]) : '';
		}
	}
	if ($tambah !== null) {
		$nama[$tahun] = $tambah + $nama[$tahun];
	}
	return $nama[$tahun];
}

# VRA per kendaraan, kodevhc kosong = belum dirinci
function rrt_kendaraan($d)
{
	list($syarat, $isi) = rrt_syarat_budget($d);
	$hasil = array();
	$baru = rrt_nama_vhc_baru($d['tahun']);
	foreach (rrt_ambil("select ifnull(b.kodevhc,'') kode, max(concat_ws(', ',nullif(j.namajenisvhc,''),nullif(trim(v.detailvhc),''),nullif(trim(v.nopol),''))) nama, max(b.satuanj) satuan, sum(b.jumlah) jumlah, sum(b.rupiah) rp
		from bgt_budget b left join vhc_5master v on v.kodevhc=b.kodevhc left join vhc_5jenisvhc j on j.jenisvhc=v.jenisvhc where " . $syarat . " and b.kodebudget like 'VHC%' group by kode order by rp desc, kode", $isi) as $bar) {
		$bar['kodevhc'] = $bar['kode'];
		$bar['nama'] = rrt_utf(preg_replace('/\s+/', ' ', (string)$bar['nama']));
		if ($bar['nama'] == '' and $bar['kode'] != '') {
			$bar['nama'] = trim('[BARU] ' . (isset($baru[$bar['kode']]) ? $baru[$bar['kode']] : ''));
		}
		$hasil[] = $bar;
	}
	return $hasil;
}

/*
 * Budget per kendaraan (tipe TRK, dari Upload Budget atau menu Budget Traksi), hanya informasi: biayanya sudah ada di kegiatan lewat VRA.
 * Hasil: daftar array(kodevhc, nama, jenis, hm, komponen => rupiah, total), urut jenis lalu kode.
 */
function rrt_vra($d)
{
	$hasil = $kode = array();
	foreach (rrt_ambil("select b.kodevhc, b.kodebudget, ifnull(b.noakun,'') noakun, max(ifnull(b.keterangan,'')) ket, sum(b.rupiah) rp, max(ifnull(v.jenisvhc,'')) jenisvhc, max(ifnull(v.detailvhc,'')) detail,
			max(concat_ws(', ',nullif(j.namajenisvhc,''),nullif(trim(v.detailvhc),''),nullif(trim(v.nopol),''))) nama
		from bgt_budget b left join vhc_5master v on v.kodevhc=b.kodevhc left join vhc_5jenisvhc j on j.jenisvhc=v.jenisvhc
		where b.tahunbudget=? and left(b.kodeorg,4) in (" . rrt_tanya($d['unit']) . ") and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1')) and b.tipebudget='TRK' and b.kodevhc<>''" . $d['syarat']['budget'] . "
		group by b.kodevhc, b.kodebudget, noakun", array_merge(array($d['tahun']), $d['unit'])) as $bar) {
		$k = $bar['kodevhc'];
		# keterangan upload: Upload Excel VRA|komponen|jenis VRA|nama kendaraan yang belum ada di master
		$ket = explode('|', $bar['ket']);
		$upload = ($ket[0] == 'Upload Excel VRA' and count($ket) >= 4);
		if (!isset($hasil[$k])) {
			$nama = trim(preg_replace('/\s+/', ' ', rrt_utf((string)$bar['nama'])));
			$kode[$k] = (string)$k;
			$hasil[$k] = array('kodevhc' => $k, 'nama' => $nama != '' ? $nama : ($upload ? rrt_utf($ket[3]) : ''), 'baru' => $nama == '', 'jenis' => $upload ? $ket[2] : rrt_jenis_alat($bar['jenisvhc'], $bar['detail']),
				'hm' => 0, 'komponen' => array_fill_keys(array_keys(rrt_komponen_vra()), 0), 'total' => 0);
		}
		$x = 'lain';
		if (substr($bar['kodebudget'], 0, 3) == 'SDM') {
			$x = 'upah';
		} else if ($bar['kodebudget'] == 'M-351' or $bar['kodebudget'] == 'M-352') {
			$x = $bar['kodebudget'] == 'M-351' ? 'bbm' : 'pelumas';
		} else if (substr($bar['kodebudget'], 0, 2) == 'M-') {
			$x = 'suku cadang';
		} else if ($bar['kodebudget'] == 'SERVICE' or $bar['noakun'] == '4110206') {
			$x = 'service eksternal';
		} else if ($bar['noakun'] == '4110207') {
			$x = 'pajak & asuransi';
		}
		$hasil[$k]['komponen'][$x] += $bar['rp'];
		$hasil[$k]['total'] += $bar['rp'];
	}
	if (count($hasil) == 0) {
		return array();
	}
	foreach (rrt_ambil("select kodevhc, sum(jumlahjam) jam from bgt_vhc_jam where tahunbudget=? and kodevhc in (" . rrt_tanya($kode) . ") group by kodevhc", array_merge(array($d['tahun']), array_values($kode))) as $bar) {
		if (isset($hasil[$bar['kodevhc']])) {
			$hasil[$bar['kodevhc']]['hm'] = (float)$bar['jam'];
		}
	}
	$urut = array_flip(array_keys(rrt_jenis_vra()));
	uasort($hasil, function ($a, $b) use ($urut) {
		$x = isset($urut[$a['jenis']]) ? $urut[$a['jenis']] : 99;
		$y = isset($urut[$b['jenis']]) ? $urut[$b['jenis']] : 99;
		return $x == $y ? strcmp($a['kodevhc'], $b['kodevhc']) : $x - $y;
	});
	return array_values($hasil);
}

# baris tabel budget VRA: array(gaya, kolom teks, kolom angka). Isinya rekap per jenis lalu per kendaraan, susunannya mengikuti sheet VRA di Excel RAT.
function rrt_tabel_vra($d)
{
	$daftar = rrt_vra($d);
	if (count($daftar) == 0) {
		return array();
	}
	$kosong = array('hm' => 0, 'komponen' => array_fill_keys(array_keys(rrt_komponen_vra()), 0), 'total' => 0);
	$jenis = array();
	$semua = $kosong;
	foreach ($daftar as $x) {
		if (!isset($jenis[$x['jenis']])) {
			$jenis[$x['jenis']] = $kosong;
		}
		foreach (array('hm', 'total') as $k) {
			$jenis[$x['jenis']][$k] += $x[$k];
			$semua[$k] += $x[$k];
		}
		foreach ($x['komponen'] as $k => $n) {
			$jenis[$x['jenis']]['komponen'][$k] += $n;
			$semua['komponen'][$k] += $n;
		}
	}
	$angka = function ($x) {
		return array_merge(array($x['hm']), array_values($x['komponen']), array($x['total'], $x['hm'] > 0 ? $x['total'] / $x['hm'] : 0));
	};
	$nama = rrt_jenis_vra();
	$hasil = array(array('bagian', array('REKAP PER JENIS KENDARAAN'), array()));
	foreach ($jenis as $j => $x) {
		$hasil[] = array('biasa', array(isset($nama[$j]) ? $nama[$j][0] : '', $j), $angka($x));
	}
	$hasil[] = array('total', array('', 'TOTAL'), $angka($semua));
	$hasil[] = array('bagian', array('PER KENDARAAN'), array());
	$kini = '';
	foreach ($daftar as $x) {
		if ($x['jenis'] != $kini) {
			$kini = $x['jenis'];
			$hasil[] = array('jumlah', array('', $kini), $angka($jenis[$kini]));
		}
		$hasil[] = array('biasa', array($x['kodevhc'], ($x['baru'] ? '[BARU] ' : '') . $x['nama']), $angka($x));
	}
	return $hasil;
}

function rrt_kepala_vra()
{
	$h = array('Kode', 'Jenis / Nama Kendaraan', 'Total HM, KM');
	foreach (rrt_komponen_vra() as $x) {
		$h[] = $x[2];
	}
	return array_merge($h, array('Total Biaya', 'Rp/HM, KM'));
}

# $pola: kode kendaraan yang cocok diberi tombol ganti kode (hanya tampilan Lihat satu unit di Upload Budget)
function rrt_html_vra($d, $pola = '')
{
	$baris = rrt_tabel_vra($d);
	if (count($baris) == 0) {
		return '';
	}
	$kepala = rrt_kepala_vra();
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Budget VRA per Jenis dan per Kendaraan</b></legend><div style='overflow:auto;max-height:420px;'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader>";
	foreach ($kepala as $x) {
		$h .= '<th align=center>' . $x . '</th>';
	}
	$h .= '</tr></thead><tbody>';
	foreach ($baris as $b) {
		$h .= '<tr class=rowcontent' . ($b[0] == 'biasa' ? (rrt_baru($b[1][1]) ? " style='background-color:#FFF4C2;'" : '') : " style='font-weight:bold;" . ($b[0] == 'jumlah' ? '' : 'background-color:#D9D9D9;') . "'") . '>';
		if ($b[0] == 'bagian') {
			$h .= '<td colspan=' . count($kepala) . '>' . $b[1][0] . '</td></tr>';
			continue;
		}
		$tombol = '';
		if ($pola != '' and $b[0] == 'biasa' and preg_match($pola, $b[1][0])) {
			$tombol = " <button class=mybutton onclick=\"gantiKode('" . $b[1][0] . "')\">Ganti ke kode asli</button>";
		}
		$h .= '<td nowrap>' . rrt_h($b[1][0]) . $tombol . '</td><td nowrap>' . rrt_h($b[1][1]) . '</td>';
		foreach ($b[2] as $i => $x) {
			$h .= '<td align=right nowrap>' . (abs($x) < 0.005 ? '-' : number_format($x, $i == 0 ? 2 : 0)) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table></div><small>Hanya informasi. Biaya ini sudah masuk ke kegiatan dan Biaya Umum lewat VRA, jadi tidak dijumlahkan lagi ke Total Budget.</small></fieldset>';
}

function rrt_jumlah($perunit, $unit)
{
	$x = 0;
	foreach ($unit as $u) {
		$x += isset($perunit[$u]) ? $perunit[$u] : 0;
	}
	return $x;
}

# unit yang punya biaya LC-TB tapi luas rencana TB-nya tidak tersimpan
function rrt_tb_tanpa_luas($d)
{
	$h = array();
	foreach ($d['budget'] as $kunci => $perunit) {
		if (strtok($kunci, '|') != 'TB') {
			continue;
		}
		foreach ($perunit as $unit => $rp) {
			if ($rp > 0 and empty($d['areal']['TB'][$unit])) {
				$h[$unit] = $unit;
			}
		}
	}
	sort($h);
	return $h;
}

# satu baris: gaya (bagian|biasa|jumlah|total), uraian, satuan, desimal, nilai per kolom, aktual (null = tidak dibandingkan), fase (bisa dirinci)
function rrt_ringkasan($d)
{
	$semua = $d['kolom'] + $d['kolomunit'];
	$isi = function ($perunit) use ($semua) {
		$n = array();
		foreach ($semua as $judul => $unit) {
			$n[$judul] = rrt_jumlah($perunit, $unit);
		}
		return $n;
	};
	$tambah = function ($a, $b) {
		foreach ($b as $k => $x) {
			$a[$k] = (isset($a[$k]) ? $a[$k] : 0) + $x;
		}
		return $a;
	};
	$bagi = function ($a, $b, $kali = 1) {
		$n = array();
		foreach ($a as $k => $x) {
			$n[$k] = (isset($b[$k]) and $b[$k] > 0) ? $x / ($b[$k] * $kali) : 0;
		}
		return $n;
	};
	$baris = array();
	$kebun = $d['jenis'] == 'KEBUN';
	$pabrik = $d['jenis'] == 'PABRIK';

	# biaya per fase
	$budget = $aktual = array();
	foreach (array('budget', 'aktual') as $asal) {
		foreach ($d[$asal] as $kunci => $perunit) {
			$f = strtok($kunci, '|');
			if (!isset(${$asal}[$f])) {
				${$asal}[$f] = array();
			}
			${$asal}[$f] = $tambah(${$asal}[$f], $perunit);
		}
	}
	$ada = function ($f) use ($budget, $aktual) {
		return isset($budget[$f]) or isset($aktual[$f]);
	};
	$nilai = array();
	foreach (rrt_fase() as $f => $nama) {
		$nilai[$f] = $isi(isset($budget[$f]) ? $budget[$f] : array());
	}

	if ($kebun) {
		$ha = array();
		foreach (array('TM', 'TBM3', 'TBM2', 'TBM1', 'TB', 'BIBIT', 'BUTUH', 'SEDIA') as $s) {
			$ha[$s] = $isi(isset($d['areal'][$s]) ? $d['areal'][$s] : array());
		}
		$tbm = $tambah($tambah($ha['TBM3'], $ha['TBM2']), $ha['TBM1']);
		$ton = $isi($d['ton']);
		$baris[] = array('bagian', 'A. LUAS AREAL');
		foreach (array('TM', 'TBM3', 'TBM2', 'TBM1') as $s) {
			$baris[] = array('biasa', $s, 'Ha', 2, $ha[$s], null, '');
		}
		$baris[] = array('jumlah', 'Total TBM', 'Ha', 2, $tbm, null, '');
		$baris[] = array('jumlah', 'Total TM + TBM', 'Ha', 2, $tambah($ha['TM'], $tbm), null, '');
		$baris[] = array('biasa', 'Rencana TB ' . $d['tahun'], 'Ha', 2, $ha['TB'], null, '');
		$baris[] = array('bagian', 'B. KEBUTUHAN BIBIT');
		# hasil upload menyimpan kebutuhan total di volume, bibit dari menu lain dianggap semuanya pengadaan
		$baris[] = array('biasa', 'Kebutuhan bibit', 'Pokok', 0, $ha['BUTUH'], null, '');
		$baris[] = array('biasa', 'Bibit sendiri', 'Pokok', 0, $ha['SEDIA'], null, '');
		$baris[] = array('biasa', 'Pengadaan bibit luar', 'Pokok', 0, $ha['BIBIT'], null, '');
		$baris[] = array('bagian', 'C. PRODUKSI TBS');
		$baris[] = array('biasa', 'Produksi TBS', 'Ton', 2, $ton, null, 'PRODUKSI');
		$baris[] = array('biasa', 'Hasil per Ha TM', 'Ton/Ha', 2, $bagi($ton, $ha['TM']), null, '');
	}
	if ($pabrik) {
		$olah = array();
		foreach (array('TBS', 'CPO', 'PK') as $s) {
			$olah[$s] = $isi(isset($d['olah'][$s]) ? $d['olah'][$s] : array());
		}
		$baris[] = array('bagian', 'A. PRODUKSI OLAH');
		$baris[] = array('biasa', 'TBS Olah', 'Ton', 2, $olah['TBS'], null, 'PRODUKSI');
		$baris[] = array('biasa', 'CPO', 'Ton', 2, $olah['CPO'], null, '');
		$baris[] = array('biasa', 'PK (Kernel)', 'Ton', 2, $olah['PK'], null, '');
		$baris[] = array('biasa', 'Rendemen CPO (OER)', '%', 2, $bagi($olah['CPO'], $olah['TBS'], 0.01), null, '');
		$baris[] = array('biasa', 'Rendemen PK (KER)', '%', 2, $bagi($olah['PK'], $olah['TBS'], 0.01), null, '');
	}
	$baris[] = array('bagian', ($kebun ? 'D. ' : ($pabrik ? 'B. ' : 'A. ')) . 'BIAYA');
	$total = $isi(array());
	$totalaktual = 0;
	foreach (rrt_fase() as $f => $nama) {
		if (!$ada($f) and ($f == 'LAIN' or ($f == 'PKS' ? !$pabrik : (!$kebun and $f != 'UMUM' and $f != 'CAPEX')))) {
			continue;
		}
		$a = array_sum(isset($aktual[$f]) ? $aktual[$f] : array());
		$baris[] = array('biasa', $nama, 'Rp', 0, $nilai[$f], $a, $f);
		$total = $tambah($total, $nilai[$f]);
		$totalaktual += $a;
	}
	$baris[] = array('total', 'GRAND TOTAL', 'Rp', 0, $total, $totalaktual, '');
	if ($kebun) {
		$opex = $tambah($tambah($nilai['PNN'], $nilai['TM']), $nilai['UMUM']);
		$baris[] = array('biasa', 'Biaya per kg TBS (Panen + TM + Umum)', 'Rp/Kg', 2, $bagi($opex, $ton, 1000), null, '');
		$baris[] = array('biasa', 'Biaya per Ha TM (Panen + TM + Umum)', 'Rp/Ha', 0, $bagi($opex, $ha['TM']), null, '');
		# pembagi ikut Excel RAT: TBM termasuk rencana TB, LC-TB termasuk bibit. Kolom yang luas rencana TB-nya belum lengkap dikosongkan
		$luastb = $ha['TB'];
		$luastbm = $tambah($tbm, $ha['TB']);
		$kosong = rrt_tb_tanpa_luas($d);
		foreach ($semua as $judul => $unit) {
			if (array_intersect($kosong, $unit)) {
				$luastb[$judul] = $luastbm[$judul] = 0;
			}
		}
		$baris[] = array('biasa', 'Biaya TBM per Ha (TBM + rencana TB)', 'Rp/Ha', 0, $bagi($nilai['TBM'], $luastbm), null, '');
		$baris[] = array('biasa', 'Biaya LC-TB per Ha (termasuk bibit)', 'Rp/Ha', 0, $bagi($tambah($nilai['TB'], $nilai['BIBIT']), $luastb), null, '');
	}
	if ($pabrik) {
		$opex = $tambah($nilai['PKS'], $nilai['UMUM']);
		$baris[] = array('biasa', 'Biaya per kg TBS olah (Pabrik + Umum)', 'Rp/Kg', 2, $bagi($opex, $olah['TBS'], 1000), null, '');
		$baris[] = array('biasa', 'Biaya per kg CPO + PK (Pabrik + Umum)', 'Rp/Kg', 2, $bagi($opex, $tambah($olah['CPO'], $olah['PK']), 1000), null, '');
	}

	$baris[] = array('bagian', ($kebun ? 'E. ' : ($pabrik ? 'C. ' : 'B. ')) . 'RINCIAN BIAYA PER KOMPONEN');
	$jumlah = array();
	foreach (rrt_fase() as $f => $nama) {
		$selalu = ($d['lengkap'] and $f != 'LAIN' and ($f == 'UMUM' or ($f == 'PKS' ? $pabrik : $kebun)));
		if ($f == 'CAPEX' or $f == 'BIBIT' or (!isset($budget[$f]) and !$selalu)) {
			continue;
		}
		foreach (rrt_komponen() as $k => $namak) {
			if (isset($d['komponen'][$f . '|' . $k]) or ($selalu and $k != 'LAIN')) {
				$baris[] = array('biasa', $nama . ' - ' . $namak, 'Rp', 0, $isi(isset($d['komponen'][$f . '|' . $k]) ? $d['komponen'][$f . '|' . $k] : array()), null, '');
			}
		}
	}
	foreach ($d['komponen'] as $kunci => $perunit) {
		$k = substr($kunci, strpos($kunci, '|') + 1);
		$jumlah[$k] = $tambah(isset($jumlah[$k]) ? $jumlah[$k] : array(), $perunit);
	}
	foreach (rrt_komponen() as $k => $namak) {
		if ($k != 'LAIN' or isset($jumlah[$k])) {
			$baris[] = array('jumlah', 'Jumlah ' . $namak . ' (tanpa Capex)' . (($k == 'MAT' and isset($budget['BIBIT'])) ? ', termasuk bibit' : ''), 'Rp', 0, $isi(isset($jumlah[$k]) ? $jumlah[$k] : array()), null, '');
		}
	}
	return $baris;
}

# baris rincian satu fase: gaya (jumlah = akun, biasa = kegiatan, total), kode, uraian, satuan, nilai per kolom, aktual, komponen
function rrt_rincian($d, $fase)
{
	$semua = $d['kolom'] + $d['kolomunit'];
	$akun = array();
	foreach (array('budget', 'aktual') as $asal) {
		foreach ($d[$asal] as $kunci => $perunit) {
			list($f, $a, $kg) = explode('|', $kunci);
			if ($f != $fase) {
				continue;
			}
			foreach ($perunit as $u => $x) {
				if (!isset($akun[$a][$kg][$asal][$u])) {
					$akun[$a][$kg][$asal][$u] = 0;
				}
				$akun[$a][$kg][$asal][$u] += $x;
			}
			if ($asal == 'budget' and isset($d['komponenrinci'][$kunci])) {
				$akun[$a][$kg]['komponen'] = $d['komponenrinci'][$kunci];
			}
		}
	}
	ksort($akun, SORT_STRING);
	$nama = array();
	if (count($akun) > 0) {
		$cari = array_map('strval', array_keys($akun));
		foreach (rrt_ambil("select noakun, namaakun from keu_5akun where noakun in (" . rrt_tanya($cari) . ")", $cari) as $bar) {
			$nama[$bar['noakun']] = rrt_utf($bar['namaakun']);
		}
	}
	$susun = function ($gaya, $kode, $uraian, $satuan, $x) use ($semua) {
		$n = array();
		foreach ($semua as $judul => $unit) {
			$n[$judul] = rrt_jumlah(isset($x['budget']) ? $x['budget'] : array(), $unit);
		}
		return array($gaya, $kode, $uraian, $satuan, $n, array_sum(isset($x['aktual']) ? $x['aktual'] : array()), isset($x['komponen']) ? $x['komponen'] : array());
	};
	$gabung = function (&$ke, $dari) {
		foreach ($dari as $asal => $isi) {
			foreach ($isi as $u => $x) {
				rrt_tambah($ke, $asal, $u, $x);
			}
		}
	};
	$baris = array();
	$total = array();
	foreach ($akun as $a => $perkg) {
		ksort($perkg, SORT_STRING);
		$sub = array();
		foreach ($perkg as $x) {
			$gabung($sub, $x);
		}
		$gabung($total, $sub);
		$baris[] = $susun('jumlah', (string)$a, isset($nama[$a]) ? $nama[$a] : (isset($d['akunbaru'][$a]) ? '[BARU] ' . $d['akunbaru'][$a] : ($a == '' ? '(tanpa akun)' : '(nama akun tidak ada)')), '', $sub);
		if ($fase == 'UMUM' or $fase == 'CAPEX') {
			continue;
		}
		foreach ($perkg as $kg => $x) {
			$k = isset($d['kegiatan'][$kg]) ? $d['kegiatan'][$kg] : null;
			$baris[] = $susun('biasa', (string)$kg, $k ? (isset($k['baru']) ? '[BARU] ' : '') . rrt_utf($k['namakegiatan']) : ($kg == '' ? ($fase == 'PKS' ? '(tanpa stasiun)' : '(tanpa kode kegiatan)') : '(tidak ada di Setup)'), $k ? rrt_utf($k['satuan']) : '', $x);
		}
	}
	if (count($baris) > 0) {
		$baris[] = $susun('total', '', 'TOTAL', '', $total);
	}
	return $baris;
}

/*
 * Rincian semua fase per akun dan kegiatan. Barisnya sama dengan rrt_rincian() sehingga jumlahnya selalu sama dengan ringkasan, ditambah
 * kunci 'akun', 'fisik', 'rpsat', 'rpha', dan 'bulan' (12 nilai). Capex ditambah baris per barang di bawah akunnya, satuannya kosong
 * karena tidak disimpan.
 * Hasil: fase => array('nama', 'baris'), hanya fase yang ada isinya.
 */
function rrt_rincian_lengkap($d)
{
	list($syarat, $isi) = rrt_syarat_budget($d);
	$kosong = array_fill(0, 12, 0);
	$rp = $kap = array();
	for ($i = 1; $i <= 12; $i++) {
		$rp[] = sprintf('sum(s.rp%1$02d) m%1$02d', $i);
		$kap[] = sprintf('b.k%1$02d m%1$02d', $i);
	}
	$ambilbulan = function ($bar) {
		$x = array();
		for ($i = 1; $i <= 12; $i++) {
			$x[] = (float)$bar[sprintf('m%02d', $i)];
		}
		return $x;
	};
	$jumlahkan = function ($a, $b) {
		foreach ($b as $i => $x) {
			$a[$i] += $x;
		}
		return $a;
	};
	$bulan = $volume = $satuan = array();
	# akun pengajuan baru Biaya Umum: kodenya di keterangan, sama dengan pengelompokan di rrt_data()
	$akunsql = "if(b.kodebudget='UMUM'," . rrt_akun_sql('b') . ",ifnull(b.noakun,''))";
	foreach (rrt_ambil("select left(b.kodeorg,4) unit, b.kodebudget, " . rrt_sql_kegiatan($d) . " kg, " . $akunsql . " noakun, ifnull(b.kodebarang,'') barang, ifnull(b.kodevhc,'') vhc, max(ifnull(b.satuanv,'')) satuan,
		sum(b.volume) volume, sum(b.jumlah) jumlah, " . implode(',', $rp) . " from bgt_budget b left join bgt_distribusi s on s.kunci=b.kunci where " . $syarat . "
		group by left(b.kodeorg,4), b.kodebudget, kg, " . $akunsql . ", ifnull(b.kodebarang,''), ifnull(b.kodevhc,'')", $isi) as $bar) {
		$asal = $bar['kodebudget'] . '|' . $bar['noakun'] . '|' . $bar['kg'];
		if (!isset($d['faserinci'][$asal])) {
			continue;
		}
		$kunci = $d['faserinci'][$asal] . '|' . $bar['noakun'] . '|' . $bar['kg'];
		$bulan[$kunci] = $jumlahkan(isset($bulan[$kunci]) ? $bulan[$kunci] : $kosong, $ambilbulan($bar));
		if ($bar['kodebudget'] == 'UMUM') {
			continue;
		}
		# fisik yang sama tertulis di tiap komponen: diambil dari tenaga kerja, lalu kontrak, lalu yang terbesar. Bibit: jumlah pengadaan.
		$bibit = $bar['kodebudget'] == 'M-' . RRT_BIBIT;
		$urut = substr($bar['kodebudget'], 0, 3) == 'SDM' ? 0 : ($bar['kodebudget'] == 'KONTRAK' ? 1 : 2);
		$v = (float)($bibit ? $bar['jumlah'] : $bar['volume']);
		if ($v > 0) {
			$volume[$kunci][$bar['unit']][$urut][] = $v;
			if (trim($bar['satuan']) != '') {
				$satuan[$kunci] = rrt_utf($bar['satuan']);
			}
		}
	}
	$semua = $d['kolom'] + $d['kolomunit'];
	$barang = array();
	foreach (rrt_ambil("select b.kodeunit unit, ifnull(t.akunaset,'') noakun, b.jeniskapital, b.kodebarang, b.keterangan, b.jumlah, b.hargasatuan, b.hargatotal, b.kunci, " . implode(',', $kap) . " from bgt_kapital b
		left join sdm_5tipeasset t on b.jeniskapital=t.kodetipe where b.tahunbudget=? and b.kodeunit in (" . rrt_tanya($d['unit']) . ") and (b.pta='BGT' or (b.pta='PTA' and b.statuspta='1'))" . $d['syarat']['kapital'] . " order by noakun, b.kunci",
		array_merge(array($d['tahun']), $d['unit'])) as $bar) {
		$kunci = 'CAPEX|' . $bar['noakun'] . '|';
		$x = $ambilbulan($bar);
		$bulan[$kunci] = $jumlahkan(isset($bulan[$kunci]) ? $bulan[$kunci] : $kosong, $x);
		$n = array();
		foreach ($semua as $judul => $unit) {
			$n[$judul] = in_array($bar['unit'], $unit) ? (float)$bar['hargatotal'] : 0;
		}
		$barang[$bar['noakun']][] = array('biasa', $bar['kodebarang'] != '' ? $bar['kodebarang'] : $bar['jeniskapital'], ((rrt_req_kode($bar['kodebarang']) or $bar['kodebarang'] == '') ? '[BARU] ' : '') . rrt_utf($bar['keterangan']), '', $n, null, array(),
			'akun' => (string)$bar['noakun'], 'fisik' => (float)$bar['jumlah'], 'rpsat' => (float)$bar['hargasatuan'], 'rpha' => 0, 'bulan' => $x, 'kunci' => $bar['kunci']);
	}

	# pembagi Rp/Ha sama dengan baris Biaya per Ha di ringkasan: Panen, TM, Umum = luas TM; TBM = TBM + rencana TB; LC-TB dan bibit = rencana TB
	$luas = array();
	if ($d['jenis'] == 'KEBUN') {
		$ha = array();
		foreach (array('TM', 'TBM1', 'TBM2', 'TBM3', 'TB') as $s) {
			$ha[$s] = array_sum(isset($d['areal'][$s]) ? $d['areal'][$s] : array());
		}
		$luas = array('PNN' => $ha['TM'], 'TM' => $ha['TM'], 'UMUM' => $ha['TM']);
		if (!rrt_tb_tanpa_luas($d)) {
			$luas += array('TBM' => $ha['TBM1'] + $ha['TBM2'] + $ha['TBM3'] + $ha['TB'], 'TB' => $ha['TB'], 'BIBIT' => $ha['TB']);
		}
	}
	$hasil = array();
	foreach (rrt_fase() as $f => $nama) {
		$daftar = array();
		$akun = '';
		$ke = 0;
		$total = $kosong;
		foreach (rrt_rincian($d, $f) as $b) {
			$x = $kosong;
			$b['fisik'] = $b['rpsat'] = null;
			if ($b[0] == 'jumlah') {
				$akun = $b[1];
				$ke = count($daftar);
				$b['akun'] = $akun;
				if ($f == 'UMUM' or $f == 'CAPEX') {
					$x = isset($bulan[$f . '|' . $akun . '|']) ? $bulan[$f . '|' . $akun . '|'] : $kosong;
					$total = $jumlahkan($total, $x);
				}
			} else if ($b[0] == 'biasa') {
				$kunci = $f . '|' . $akun . '|' . $b[1];
				$b['akun'] = $akun;
				$x = isset($bulan[$kunci]) ? $bulan[$kunci] : $kosong;
				foreach (isset($volume[$kunci]) ? $volume[$kunci] : array() as $v) {
					ksort($v);
					$b['fisik'] += max(reset($v));
				}
				if ($b['fisik'] > 0) {
					$b['rpsat'] = rrt_total_baris($b) / $b['fisik'];
					$b[3] = isset($satuan[$kunci]) ? $satuan[$kunci] : $b[3];
				}
				$daftar[$ke]['bulan'] = $jumlahkan($daftar[$ke]['bulan'], $x);
				$total = $jumlahkan($total, $x);
			} else {
				$b['akun'] = '';
				$b[2] = 'TOTAL ' . $nama;
				$x = $total;
			}
			$b['bulan'] = $x;
			$b['rpha'] = !empty($luas[$f]) ? rrt_total_baris($b) / $luas[$f] : 0;
			$daftar[] = $b;
			if ($f == 'CAPEX' and $b[0] == 'jumlah' and isset($barang[$akun])) {
				$daftar = array_merge($daftar, $barang[$akun]);
			}
		}
		if (count($daftar) > 0) {
			$hasil[$f] = array('nama' => $nama, 'baris' => $daftar);
		}
	}
	return $hasil;
}

# total budget satu baris rincian: kolom TOTAL, atau satu-satunya kolom unit
function rrt_total_baris($b)
{
	return isset($b[4]['TOTAL']) ? $b[4]['TOTAL'] : reset($b[4]);
}

# selisih budget terhadap aktual dan persennya; persen null bila aktual 0, keduanya null bila jurnal tahunnya belum ada
function rrt_selisih($d, $nilai, $aktual)
{
	if ($d['tglaktual'] == '') {
		return array(null, null);
	}
	$total = isset($nilai['TOTAL']) ? $nilai['TOTAL'] : reset($nilai);
	return array($total - $aktual, abs($aktual) >= 0.5 ? ($total - $aktual) / abs($aktual) * 100 : null);
}

function rrt_judul_filter($d)
{
	return 'Tahun Budget ' . $d['tahun'] . ' | Jenis ' . $d['namajenis'] . ' | Unit ' . (count($d['unit']) == 1 ? $d['unit'][0] : 'Semua (' . implode(', ', $d['unit']) . ')');
}

# unit untuk judul layar dan kop PDF. "Semua unit" hanya bila memang lengkap, selain itu kodenya disebut satu per satu.
function rrt_judul_unit($d)
{
	$nama = array();
	foreach (rrt_ambil("select kodeorganisasi, namaorganisasi from organisasi where induk=? and tipe=? and length(kodeorganisasi)=4", array(RRT_PT, $d['jenis'])) as $bar) {
		$nama[$bar['kodeorganisasi']] = rrt_utf($bar['namaorganisasi']);
	}
	if (count($d['unit']) == 1) {
		$u = reset($d['unit']);
		return $u . (isset($nama[$u]) ? ' - ' . preg_replace('/^KEBUN\s*-\s*/i', '', $nama[$u]) : '');
	}
	if (count(array_diff(array_keys($nama), $d['unit'])) > 0) {
		return implode(', ', $d['unit']);
	}
	return 'SEMUA UNIT ' . strtoupper($d['namajenis']) . ($d['jenis'] == 'KEBUN' ? ' (' . RRT_INTI . ' + PLASMA)' : '');
}

function rrt_catatan($d)
{
	$c = array();
	if ($d['tglaktual'] == '') {
		$c[] = 'Belum ada jurnal tahun ' . $d['tahunlalu'] . ', jadi kolom Aktual masih kosong.';
	} else {
		$c[] = 'Aktual ' . $d['tahunlalu'] . ' dari jurnal sampai tanggal ' . date('d-m-Y', strtotime($d['tglaktual'])) . '. Selisih = Budget dikurangi Aktual.';
	}
	foreach ($d['luar'] as $tipe => $rp) {
		$c[] = 'Budget ' . ($tipe == 'TRK' ? 'traksi' : 'bengkel') . ' Rp ' . number_format($rp) . ' tidak dijumlahkan karena dibebankan ke kegiatan lewat VRA' . ($tipe == 'TRK' ? ', rinciannya ada di bagian Budget VRA' : '') . '.';
	}
	$kosong = $d['jenis'] == 'KEBUN' ? rrt_tb_tanpa_luas($d) : array();
	if ($kosong) {
		$c[] = 'Luas rencana TB unit ' . implode(', ', $kosong) . ' belum tersimpan, jadi Biaya TBM dan LC-TB per Ha dikosongkan. Isi lewat Tambah Rencana TB di form Areal (Upload Budget). Blok yang belum punya kode disimpan di divisinya.';
	}
	return $c;
}
