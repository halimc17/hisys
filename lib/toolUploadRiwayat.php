<?php
/* =====================================================================================
 * Simpan, riwayat, dan pembatalan upload (Administrator > Tools, tab Upload).
 * Semua jenis upload menulis lewat tur_tulis(), jadi nilai lama dan baru selalu tercatat dan bisa dikembalikan.
 * Tabel riwayat: tool_upload_ht dan tool_upload_dt. Membutuhkan lib/toolUpload.php.
 *
 * Satu perintah tulis: [perintah insert/update/delete, tabel, [kolom => nilai], [syarat], syarat tambahan]
 * Nilai TUR_ID diganti id yang dihasilkan insert pertama di baris yang sama.
 * ===================================================================================== */

define('TUR_ID', "\x01id");

function tur_siap()
{
	if (count(tup_ambil("select table_name from information_schema.tables where table_schema=database() and table_name in ('tool_upload_ht','tool_upload_dt')")) < 2) {
		throw new TupException('Tabel riwayat upload belum ada di database ini. Minta tim IT membuat tabel tool_upload_ht dan tool_upload_dt dulu.');
	}
}

function tur_userid()
{
	return (int)$_SESSION['standard']['userid'];
}

function tur_namauser()
{
	$n = tup_query("select namakaryawan from datakaryawan where karyawanid=?", array(tur_userid()))->fetchColumn();
	return $n ? $n : (isset($_SESSION['standard']['username']) ? $_SESSION['standard']['username'] : '');
}

# hasil: [kolom => [tipe, boleh null, bawaan, primary, auto, panjang teks]]
function tur_kolom($tabel)
{
	static $simpan = array();
	if (!isset($simpan[$tabel])) {
		$simpan[$tabel] = array();
		foreach (tup_query("select column_name,data_type,is_nullable,column_default,column_key,extra,character_maximum_length from information_schema.columns where table_schema=database() and table_name=?", array($tabel))->fetchAll(PDO::FETCH_NUM) as $c) {
			# MariaDB menulis nilai bawaan dengan tanda kutip dan NULL sebagai teks
			$bawaan = ($c[3] === null or strtoupper($c[3]) == 'NULL') ? null : trim($c[3], "'");
			$simpan[$tabel][$c[0]] = array($c[1], $c[2] == 'YES', $bawaan, $c[4] == 'PRI', strpos($c[5], 'auto_increment') !== false, $c[6]);
		}
	}
	return $simpan[$tabel];
}

# kolom yang mengenali satu baris
function tur_kunci($tabel)
{
	$tetap = array('kebun_5basispanen2' => array('kodeorg', 'tahun', 'tipehari', 'tipebuah'), 'sdm_5jabatan_detail' => array('kodejabatan', 'unittipe'));
	if (isset($tetap[$tabel])) {
		return $tetap[$tabel];
	}
	$hasil = array();
	foreach (tur_kolom($tabel) as $k => $c) {
		if ($c[3]) {
			$hasil[] = $k;
		}
	}
	return $hasil;
}

# kolom pencatat waktu dan user tidak ikut dibandingkan saat mencari perubahan
function tur_jejak($kolom)
{
	return in_array($kolom, array('updateby', 'updatetime', 'lastupdate', 'lastuser', 'waktu'), true);
}

function tur_syarat($syarat)
{
	$x = array();
	foreach ($syarat as $k => $v) {
		$x[] = '`' . $k . '`=?';
	}
	return implode(' and ', $x);
}

# koneksi database memakai latin1, isi Excel selalu UTF-8
function tur_latin($v)
{
	if (!is_string($v) or !preg_match('/[^\x00-\x7F]/', $v) or !preg_match('//u', $v)) {
		return $v;
	}
	$x = @iconv('UTF-8', 'CP1252//TRANSLIT', $v);
	return $x === false ? preg_replace('/[^\x00-\x7F]/', '?', $v) : $x;
}

function tur_insert($tabel, $isi)
{
	$kolom = tur_kolom($tabel);
	foreach ($isi as $k => $v) { # isian kosong di kolom angka atau tanggal
		if ($v === '' and preg_match('/int|double|decimal|float|date|time/', $kolom[$k][0])) {
			unset($isi[$k]);
			if (!$kolom[$k][1] and preg_match('/^date/', $kolom[$k][0])) {
				$isi[$k] = '0000-00-00';
			}
		}
	}
	# kolom wajib tanpa nilai bawaan diisi kosong, supaya sama di server yang memakai mode SQL ketat
	foreach ($kolom as $k => $c) {
		if (!isset($isi[$k]) and !$c[1] and $c[2] === null and !$c[4]) {
			if (preg_match('/int|double|decimal|float/', $c[0])) {
				$isi[$k] = 0;
			} else if (preg_match('/char|text/', $c[0])) {
				$isi[$k] = '';
			}
		}
	}
	tup_query('insert into ' . $tabel . ' (`' . implode('`,`', array_keys($isi)) . '`) values (' . tup_tanya($isi) . ')', array_map('tur_latin', array_values($isi)));
}

# dipanggil di dalam transaksi. Hasil: catatan untuk riwayat
function tur_tulis($w, &$id)
{
	global $owlPDO;
	foreach (array(2, 3) as $n) {
		foreach (isset($w[$n]) ? $w[$n] : array() as $k => $v) {
			if ($v === TUR_ID) {
				$w[$n][$k] = $id;
			}
		}
	}
	$tabel = $w[1];
	if ($w[0] == 'insert') {
		$isi = array_filter($w[2], function ($v) {
			return $v !== null;
		});
		tur_insert($tabel, $isi);
		$kunci = array();
		foreach (tur_kunci($tabel) as $k) {
			$c = tur_kolom($tabel);
			if (!isset($isi[$k]) and $c[$k][4]) {
				$id = $owlPDO->lastInsertId();
				$kunci[$k] = $id;
			} else {
				$kunci[$k] = isset($isi[$k]) ? tur_latin((string)$isi[$k]) : (string)$c[$k][2];
			}
		}
		$baru = tup_ambil('select * from ' . $tabel . ' where ' . tur_syarat($kunci), $kunci);
		if (count($baru) != 1) {
			throw new Exception('baris baru ' . $tabel . ' tidak terbaca: ' . json_encode(array_map('tup_utf', $kunci)));
		}
		return array('insert', $tabel, $kunci, null, $baru[0]);
	}

	$lama = tup_ambil('select * from ' . $tabel . ' where ' . tur_syarat($w[3]) . (isset($w[4]) ? $w[4] : '') . ' for update', array_values($w[3]));
	if (count($lama) == 0) {
		throw new TupException('Data berubah saat disimpan. Silakan klik Preview lagi.');
	}
	if ($w[0] == 'delete') {
		tup_query('delete from ' . $tabel . ' where ' . tur_syarat($w[3]), array_values($w[3]));
		return array('delete', $tabel, $w[3], count($lama) == 1 ? $lama[0] : null, null);
	}
	$set = array();
	foreach ($w[2] as $k => $v) {
		$set[] = '`' . $k . '`=?';
	}
	tup_query('update ' . $tabel . ' set ' . implode(',', $set) . ' where ' . tur_syarat($w[3]) . (isset($w[4]) ? $w[4] : ''), array_merge(array_map('tur_latin', array_values($w[2])), array_values($w[3])));
	$kolom = $w[2];
	$baru = tup_ambil('select * from ' . $tabel . ' where ' . tur_syarat($w[3]), array_values($w[3]));
	# baris kembar tidak bisa dibedakan lagi, jadi tidak bisa dikembalikan otomatis
	$tunggal = (count($lama) == 1 and count($baru) == 1);
	return array('update', $tabel, $w[3], $tunggal ? array_intersect_key($lama[0], $kolom) : null, $tunggal ? array_intersect_key($baru[0], $kolom) : null);
}

function tur_json($v)
{
	array_walk_recursive($v, function (&$x) {
		if (is_string($x) and !preg_match('//u', $x)) {
			$x = "\x02" . base64_encode($x);
		}
	});
	return json_encode($v);
}

function tur_baca_json($teks)
{
	$v = json_decode($teks, true);
	if (!is_array($v)) {
		return array();
	}
	array_walk_recursive($v, function (&$x) {
		if (is_string($x) and isset($x[0]) and $x[0] === "\x02") {
			$x = base64_decode(substr($x, 1));
		}
	});
	return $v;
}

/* =====================================================================================
 * SIMPAN, dipanggil di dalam transaksi
 * $hasil = [jenis => ['baris' => [[no, kunci, aksi, ubah, tulis, kunciperiode, pt]]]]
 * ===================================================================================== */
function tur_simpan($hasil, $jenis, $cara, $pt, $unit, $namafile)
{
	global $owlPDO;
	tur_siap();
	$n = array('BARU' => 0, 'UBAH' => 0);
	$daftarpt = $pt == '' ? array() : array($pt => $pt);
	foreach ($hasil as $h) {
		foreach ($h['baris'] as $b) {
			if (isset($n[$b['aksi']])) {
				$n[$b['aksi']]++;
				if (isset($b['pt']) and $b['pt'] != '') {
					$daftarpt[$b['pt']] = $b['pt'];
				}
			}
		}
	}
	ksort($daftarpt);
	tur_insert('tool_upload_ht', array('waktu' => date('Y-m-d H:i:s'), 'userid' => tur_userid(), 'nama' => tur_namauser(), 'jenis' => $jenis, 'cara' => $cara, 'pt' => implode(',', $daftarpt), 'unit' => $unit, 'namafile' => substr(tur_latin($namafile), 0, 150), 'baru' => $n['BARU'], 'ubah' => $n['UBAH']));
	$idht = (int)$owlPDO->lastInsertId();
	foreach ($hasil as $kode => $h) {
		foreach ($h['baris'] as $b) {
			if (!isset($n[$b['aksi']])) {
				continue;
			}
			$id = null;
			$catat = array();
			foreach ($b['tulis'] as $w) {
				$catat[] = tur_tulis($w, $id);
			}
			tur_insert('tool_upload_dt', array('idht' => $idht, 'jenis' => $kode, 'baris' => (int)$b['no'], 'aksi' => $b['aksi'], 'kunci' => substr(tur_latin($b['kunci']), 0, 200), 'rincian' => tur_json($b['ubah']),
				'kunciperiode' => tur_json(isset($b['kunciperiode']) ? $b['kunciperiode'] : array()), 'tulis' => tur_json($catat)));
		}
	}
	return $idht;
}

/* =====================================================================================
 * KUNCI PERIODE
 * [macam, unit atau PT, periode YYYY-MM, jenis gaji H/B]. Hasil: alasan terkunci, atau ''.
 * ===================================================================================== */
function tur_terkunci($k)
{
	static $simpan = array();
	$id = implode('|', $k);
	if (isset($simpan[$id])) {
		return $simpan[$id];
	}
	$ada = function ($sql, $isi) {
		return count(tup_ambil($sql . ' limit 1', $isi)) > 0;
	};
	$x = '';
	switch ($k[0]) {
		case 'buku':
			if ($ada("select 1 from setup_periodeakuntansi where kodeorg=? and periode=? and tutupbuku=1", array($k[1], $k[2]))) {
				$x = 'Periode ' . $k[2] . ' ' . $k[1] . ' sudah tutup buku.';
			}
			break;
		case 'bukusesudah': # saldo awal dibawa ke bulan berikutnya, jadi bulan sesudahnya juga tidak boleh sudah ditutup
			if ($ada("select 1 from setup_periodeakuntansi where kodeorg=? and periode>=? and tutupbuku=1", array($k[1], $k[2]))) {
				$x = 'Periode ' . $k[2] . ' ' . $k[1] . ' atau sesudahnya sudah tutup buku.';
			}
			break;
		case 'gaji':
			$jenis = isset($k[3]) ? $k[3] : '';
			if ($ada("select 1 from sdm_5periodegaji where kodeorg=? and periode=? and sudahproses=1" . ($jenis == '' ? '' : ' and jenisgaji=?'), $jenis == '' ? array($k[1], $k[2]) : array($k[1], $k[2], $jenis))) {
				$x = 'Payroll ' . $k[1] . ' periode ' . $k[2] . ' sudah diproses.';
			}
			break;
		case 'gajitahun': # nilai setahun (UMP): tidak boleh ada payroll yang sudah diproses di tahun itu
			if ($ada("select 1 from sdm_5periodegaji where kodeorg=? and periode like ? and sudahproses=1", array($k[1], $k[2] . '-%'))) {
				$x = 'Payroll ' . $k[1] . ' tahun ' . $k[2] . ' sudah ada yang diproses.';
			}
			break;
		case 'gajikary':
			if ($ada("select 1 from sdm_gaji where karyawanid=? and periodegaji=?", array($k[1], $k[2]))) {
				$x = 'Payroll karyawan ini periode ' . $k[2] . ' sudah diproses.';
			}
			break;
		case 'hke':
		case 'hkekomp':
			$lebih = $k[0] == 'hkekomp';
			if (ups_payroll_sudah($k[1], $k[2], $lebih)) {
				$x = 'Payroll ' . $k[1] . ' periode ' . $k[2] . ($lebih ? ' atau sesudahnya' : '') . ' sudah diproses.';
			} else if (($trx = ups_transaksi_hke($k[1], $k[2], $lebih)) !== '') {
				$x = 'Periode ' . $k[2] . ' sudah punya transaksi (' . $trx . ').';
			}
			break;
	}
	return $simpan[$id] = $x;
}

function tur_cek_kunci($daftar)
{
	foreach ($daftar as $k) {
		$x = tur_terkunci($k);
		if ($x !== '') {
			return $x;
		}
	}
	return '';
}

/* =====================================================================================
 * PEMBATALAN
 * ===================================================================================== */

# tabel => [kolom kode, nama kolom di tabel lain yang bisa memuat kode itu]
function tur_pemakai()
{
	$org = array('kodeorg', 'kodeorganisasi', 'kodeblok', 'indukblok', 'divisi', 'unit', 'kodeunit', 'lokasitugas', 'subbagian', 'kodegudang', 'gudang', 'gudangx', 'induk', 'kodetraksi', 'blok', 'afdeling', 'kodeafdeling', 'alokasibiaya', 'pemilik', 'kebun', 'kodestation', 'mesin', 'tangki');
	return array(
		'organisasi' => array('kodeorganisasi', $org),
		'setup_blok' => array('kodeorg', array('kodeorg', 'kodeblok', 'blok')),
		'sdm_5golongan' => array('kodegolongan', array('kodegolongan', 'golongan')),
		'sdm_5jabatan' => array('kodejabatan', array('kodejabatan')),
		'sdm_5departemen' => array('kode', array('bagian', 'departemen', 'kodedepartemen', 'kodedept')),
		'datakaryawan' => array('karyawanid', array('karyawanid', 'mandorid', 'nikmandor', 'nikmandor1', 'nikasisten', 'kerani', 'nik', 'purchaser', 'purchaserid', 'userid', 'sopir', 'dibuat')),
		'log_5klbarang' => array('kode', array('kelompokbarang', 'klbarang', 'kodekelompok', 'kelompok', 'klmpkbrg')),
		'log_5masterbarang' => array('kodebarang', array('kodebarang', 'barang', 'kodebrg')),
		'log_5supplier' => array('supplierid', array('supplierid', 'kodesupplier', 'id_supplier', 'koderekanan', 'supplier')),
		'vhc_5master' => array('kodevhc', array('kodevhc', 'vhc', 'kodekendaraan', 'nokendaraan')),
		'kebun_5tph' => array('kode', array('tph', 'notph', 'kodetph', 'kodetphbesar')),
		'keu_5akun' => array('noakun', array('noakun', 'noakungit', 'noakungrir', 'noakuncoa', 'akun', 'noakundebet', 'noakunkredit')),
		'setup_satuan' => array('satuan', array('satuan', 'darisatuan', 'satuankonversi')),
		'pmn_4customer' => array('kodecustomer', array('kodecustomer', 'koderekanan', 'kodepelanggan')),
		'setup_kegiatan' => array('kodekegiatan', array('kodekegiatan', 'kegiatan', 'setupkegiatan')),
		'vhc_kegiatan' => array('kodekegiatan', array('kodekegiatan', 'kegiatan', 'jenispekerjaan')),
		'keu_5akunbank' => array('noakun', array('noakun', 'rekening', 'norekening', 'rekeningbank', 'noakunbank')),
		'log_5rekbank' => array('rekening', array('rekening', 'norekening')),
		'log_poht' => array('nopo', array('nopo'))
	);
}

# baris yang dibatalkan sudah dihapus lebih dulu, jadi yang masih ditemukan pasti milik data lain
function tur_cek_pemakai($tabel, $nilai)
{
	$daftar = tur_pemakai();
	if ($tabel == 'log_5subklbarang') {
		foreach ($nilai as $v) {
			if (count(tup_ambil("select 1 from log_5masterbarang where kodebarang like ? limit 1", array($v . '%'))) > 0) {
				return 'sub kelompok ' . $v . ' sudah dipakai master barang';
			}
		}
		return '';
	}
	if (!isset($daftar[$tabel])) {
		return '';
	}
	$kolom = array();
	foreach (tup_query("select c.table_name,c.column_name,c.data_type from information_schema.columns c join information_schema.tables t on t.table_schema=c.table_schema and t.table_name=c.table_name where c.table_schema=database() and t.table_type='BASE TABLE' and t.table_rows>0
		and c.column_name in (" . tup_tanya($daftar[$tabel][1]) . ") and t.table_name not like 'tool\_upload\_%' and t.table_name not like '%\_log' and t.table_name not like '%\_hist' order by t.table_rows", $daftar[$tabel][1])->fetchAll(PDO::FETCH_NUM) as $r) {
		$kolom[$r[0]][$r[1]] = preg_match('/int|double|decimal|float/', $r[2]) === 1;
	}
	if ($tabel == 'log_5rekbank') { # nomor yang sama boleh dimiliki supplier lain
		unset($kolom[$tabel]);
	}
	# kolom angka hanya dibandingkan dengan kode yang seluruhnya angka, karena kode berhuruf dianggap 0 oleh database
	$pakai = array();
	foreach ($nilai as $v) {
		$pakai[] = (string)$v;
	}
	foreach (array_chunk(array_values(array_unique($pakai)), 400) as $isi) {
		foreach ($kolom as $t => $k) {
			foreach ($k as $c => $angka) {
				if ($angka and count(array_filter($isi, 'ctype_digit')) < count($isi)) {
					continue;
				}
				if (count(tup_ambil('select 1 from `' . $t . '` where `' . $c . '` in (' . tup_tanya($isi) . ') limit 1', $isi)) > 0) {
					return 'datanya sudah dipakai di tabel ' . $t;
				}
			}
		}
	}
	return '';
}

# dipanggil di dalam transaksi
function tur_batal($id)
{
	tur_siap();
	$ht = tup_ambil("select * from tool_upload_ht where id=? for update", array($id));
	if (count($ht) == 0 or !tur_boleh_lihat($ht[0])) {
		throw new TupException('Riwayat upload tidak ditemukan.');
	}
	if ($ht[0]['batal'] == 1) {
		throw new TupException('Upload ini sudah dibatalkan.');
	}
	$hapus = array();
	$daftar = tur_pemakai();
	foreach (tup_ambil("select * from tool_upload_dt where idht=? order by id desc", array($id)) as $d) {
		$sebut = 'Tidak bisa dibatalkan. ' . tup_utf($d['kunci']) . ': ';
		$x = tur_cek_kunci(tur_baca_json($d['kunciperiode']));
		if ($x !== '') {
			throw new TupException($sebut . $x);
		}
		foreach (array_reverse(tur_baca_json($d['tulis'])) as $w) {
			list($perintah, $tabel, $kunci, $lama, $baru) = $w;
			if (($perintah != 'insert' and $lama === null)) {
				throw new TupException($sebut . 'datanya kembar di sistem, perbaiki lewat menunya.');
			}
			$kini = tup_ambil('select * from ' . $tabel . ' where ' . tur_syarat($kunci) . ' for update', array_values($kunci));
			if ($perintah == 'delete') {
				if (count($kini) > 0) {
					throw new TupException($sebut . 'datanya sudah diisi lagi setelah upload.');
				}
				tur_insert($tabel, array_filter($lama, function ($v) {
					return $v !== null;
				}));
				continue;
			}
			$beda = count($kini) != 1;
			foreach ($beda ? array() : $baru as $k => $v) {
				if (!tur_jejak($k) and (!array_key_exists($k, $kini[0]) or (string)$kini[0][$k] !== (string)$v)) {
					$beda = true;
				}
			}
			if ($beda) {
				throw new TupException($sebut . 'datanya sudah berubah atau dihapus setelah upload.');
			}
			if ($perintah == 'insert') {
				tup_query('delete from ' . $tabel . ' where ' . tur_syarat($kunci), array_values($kunci));
				$hapus[$tabel][] = isset($daftar[$tabel]) ? $baru[$daftar[$tabel][0]] : reset($kunci);
			} else {
				$set = array();
				foreach ($lama as $k => $v) {
					$set[] = '`' . $k . '`=?';
				}
				tup_query('update ' . $tabel . ' set ' . implode(',', $set) . ' where ' . tur_syarat($kunci), array_merge(array_values($lama), array_values($kunci)));
			}
		}
	}
	foreach ($hapus as $tabel => $nilai) {
		$x = tur_cek_pemakai($tabel, $nilai);
		if ($x !== '') {
			throw new TupException('Tidak bisa dibatalkan, ' . $x . '. Tidak ada data yang diubah.');
		}
	}
	tup_query("update tool_upload_ht set batal=1,batalwaktu=?,bataluser=?,batalnama=? where id=?", array(date('Y-m-d H:i:s'), tur_userid(), tur_namauser(), $id));
	return $ht[0];
}

/* =====================================================================================
 * TAMPILAN RIWAYAT
 * ===================================================================================== */

# PT yang unitnya boleh diakses user
function tur_pt_user()
{
	static $pt = null;
	if ($pt === null) {
		$pt = array_map('strval', tup_query("select distinct induk from organisasi where length(kodeorganisasi)=4 and kodeorganisasi in (" . getOrgDetail(2) . ")")->fetchAll(PDO::FETCH_COLUMN));
	}
	return $pt;
}

function tur_boleh_lihat($ht)
{
	return $ht['pt'] === '' or (int)$ht['userid'] == tur_userid() or count(array_diff(explode(',', $ht['pt']), tur_pt_user())) == 0;
}

# isi satu perubahan; data baru cukup ditulis nilainya
function tur_teks_ubah($ubah, $aksi)
{
	$x = array();
	foreach ($ubah as $u) {
		if ($aksi == 'BARU' and (string)$u[1] === '') {
			$x[] = tup_h($u[0]) . ': <b>' . ups_angka($u[2]) . '</b>';
		} else {
			$x[] = tup_h($u[0]) . ': ' . ((string)$u[1] === '' ? '<i>belum ada</i>' : ups_angka($u[1])) . ' &rarr; <b>' . ups_angka($u[2]) . '</b>';
		}
	}
	return implode($aksi == 'BARU' ? '; ' : '<br>', $x);
}

function tur_daftar($jenis, $cari, $dari, $sampai, $hal)
{
	tur_siap();
	$daftar = tup_info();
	$syarat = array('1=1');
	$isi = array();
	if ($jenis !== '') {
		$syarat[] = 'jenis=?';
		$isi[] = $jenis;
	}
	if ($cari !== '') {
		$syarat[] = '(nama like ? or namafile like ?)';
		$isi[] = '%' . addcslashes(tur_latin($cari), '%_\\') . '%';
		$isi[] = end($isi);
	}
	foreach (array('>=' => array($dari, ' 00:00:00'), '<=' => array($sampai, ' 23:59:59')) as $op => $t) {
		if ($t[0] === '') {
			continue;
		}
		$tgl = tup_tanggal($t[0]);
		if ($tgl === false) {
			throw new TupException('Tanggal pencarian tidak dikenal.');
		}
		$syarat[] = 'waktu' . $op . '?';
		$isi[] = $tgl . $t[1];
	}
	$baris = array();
	foreach (tup_ambil("select * from tool_upload_ht where " . implode(' and ', $syarat) . " order by id desc", $isi) as $r) {
		if (tur_boleh_lihat($r)) {
			$baris[] = $r;
		}
	}
	if (count($baris) == 0) {
		return "Belum ada upload yang sesuai.";
	}
	$per = 20;
	$akhir = (int)ceil(count($baris) / $per) - 1;
	$hal = max(0, min($akhir, (int)$hal));
	$x = "<div style='overflow:auto'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><td>Waktu</td><td>Di-upload oleh</td><td>Data</td><td align=center>PT / Unit</td><td>Nama File</td><td align=center>Baru</td><td align=center>Diubah</td><td align=center>Status</td><td align=center>Rincian</td></tr></thead><tbody>";
	foreach (array_slice($baris, $hal * $per, $per) as $r) {
		$status = $r['batal'] == 1 ? "<span class='upTanda upSALAH'>Dibatalkan</span><br><small>" . tup_h($r['batalnama']) . ', ' . date('d-m-Y H:i', strtotime($r['batalwaktu'])) . '</small>' : "<span class='upTanda upBARU'>Tersimpan</span>";
		$x .= "<tr class=rowcontent><td nowrap>" . date('d-m-Y H:i', strtotime($r['waktu'])) . "</td><td>" . tup_h($r['nama']) . "</td><td>" . tup_h(isset($daftar[$r['jenis']]) ? $daftar[$r['jenis']]['nama'] : $r['jenis']) . "</td><td align=center>" . tup_h($r['unit'] !== '' ? $r['unit'] : ($r['pt'] === '' ? 'Semua PT' : str_replace(',', ', ', $r['pt']))) . "</td><td style='word-break:break-all'>" . tup_h($r['namafile']) . "</td><td align=right>" . number_format($r['baru'], 0, ',', '.') . "</td><td align=right>" . number_format($r['ubah'], 0, ',', '.') . "</td><td align=center>" . $status . "</td><td align=center><button type=button class=mybutton onclick=uploadRincian(" . (int)$r['id'] . ",0)>Lihat</button></td></tr>";
	}
	$x .= "</tbody></table></div>";
	if ($akhir > 0) {
		$x .= "<div style='margin-top:8px'><button type=button class=mybutton" . ($hal == 0 ? ' disabled' : '') . " onclick=uploadRiwayat(" . ($hal - 1) . ")>Sebelumnya</button> Halaman " . ($hal + 1) . " dari " . ($akhir + 1) . " <button type=button class=mybutton" . ($hal == $akhir ? ' disabled' : '') . " onclick=uploadRiwayat(" . ($hal + 1) . ")>Berikutnya</button></div>";
	}
	return $x;
}

function tur_rincian($id, $aksi, $hal)
{
	tur_siap();
	$ht = tup_ambil("select * from tool_upload_ht where id=?", array($id));
	if (count($ht) == 0 or !tur_boleh_lihat($ht[0])) {
		throw new TupException('Riwayat upload tidak ditemukan.');
	}
	$ht = $ht[0];
	$daftar = tup_info();
	$nama = array('BARU' => 'Baru', 'UBAH' => 'Diubah');
	$aksi = isset($nama[$aksi]) ? $aksi : '';
	$per = 50;
	$jml = (int)tup_query("select count(*) from tool_upload_dt where idht=?" . ($aksi === '' ? '' : ' and aksi=?'), $aksi === '' ? array($id) : array($id, $aksi))->fetchColumn();
	$akhir = max(0, (int)ceil($jml / $per) - 1);
	$hal = max(0, min($akhir, (int)$hal));
	$x = "<div class=upJudul>" . tup_h(isset($daftar[$ht['jenis']]) ? $daftar[$ht['jenis']]['nama'] : $ht['jenis']) . "</div>Di-upload " . tup_h($ht['nama']) . ", " . date('d-m-Y H:i', strtotime($ht['waktu'])) . ". File: " . tup_h($ht['namafile']) . ". Cara: " . ($ht['cara'] == 'ubah' ? 'tambah dan ubah' : 'tambah saja') . ".";
	if ($ht['batal'] == 1) {
		$x .= " <b style='color:#C00000'>Dibatalkan " . tup_h($ht['batalnama']) . ", " . date('d-m-Y H:i', strtotime($ht['batalwaktu'])) . ".</b>";
	}
	$x .= "<div style='margin:8px 0'>Tampilkan: <select id=upAksiRincian class=myinputtext onchange=uploadRincian(" . (int)$id . ",0)><option value=''>Semua (" . ($ht['baru'] + $ht['ubah']) . ")</option>";
	foreach (array('BARU' => $ht['baru'], 'UBAH' => $ht['ubah']) as $k => $n) {
		$x .= "<option value=" . $k . ($aksi == $k ? ' selected' : '') . ">" . $nama[$k] . " (" . (int)$n . ")</option>";
	}
	$x .= "</select> <button type=button class=mybutton onclick=uploadRiwayat()>Kembali ke daftar</button>" . ($ht['batal'] == 1 ? '' : " <button type=button class=mybutton onclick=uploadBatal(" . (int)$id . ")>Batalkan upload ini</button>") . "</div>";
	$x .= "<div style='overflow:auto'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><td align=center width=60>Baris File</td><td width=300>Data</td><td align=center width=90>Status</td><td>Nilai Lama &rarr; Nilai Baru</td></tr></thead><tbody>";
	foreach (tup_ambil("select * from tool_upload_dt where idht=?" . ($aksi === '' ? '' : ' and aksi=?') . " order by id limit " . ($hal * $per) . "," . $per, $aksi === '' ? array($id) : array($id, $aksi)) as $d) {
		$x .= "<tr class=rowcontent><td align=center>" . (int)$d['baris'] . "</td><td>" . tup_h($d['kunci']) . "</td><td align=center><span class='upTanda up" . $d['aksi'] . "'>" . $nama[$d['aksi']] . "</span></td><td>" . tur_teks_ubah(tur_baca_json($d['rincian']), $d['aksi']) . "</td></tr>";
	}
	$x .= "</tbody></table></div>";
	if ($akhir > 0) {
		$x .= "<div style='margin-top:8px'><button type=button class=mybutton" . ($hal == 0 ? ' disabled' : '') . " onclick=uploadRincian(" . (int)$id . "," . ($hal - 1) . ")>Sebelumnya</button> Halaman " . ($hal + 1) . " dari " . ($akhir + 1) . " <button type=button class=mybutton" . ($hal == $akhir ? ' disabled' : '') . " onclick=uploadRincian(" . (int)$id . "," . ($hal + 1) . ")>Berikutnya</button></div>";
	}
	return $x;
}
