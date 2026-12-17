<?php
/* =====================================================================================
 * Upload PO yang masih berjalan (Administrator > Tools, tab Upload), dipakai tool_slave_uploadsetup.php.
 * Hanya menambah PO baru. PO yang nomornya sudah ada di sistem ditolak.
 * Membutuhkan lib/toolUpload.php.
 * ===================================================================================== */

function tupo_kolom()
{
	# [nama, tipe, wajib (1 = setiap baris, 2 = baris pertama nomor PO), contoh, keterangan]
	return array(
		array('nopo', 'teks', 1, '612/12/2026/PO/PPPE/PPP', 'Nomor PO: nomor/bulan/tahun/PO/unit/PT. Jasa memakai SO'),
		array('kodeunit', 'pilih', 2, 'PPPE', 'Kode unit pemesan'),
		array('kodeorg', 'pilih', 0, 'PPP', 'Kode PT. Kosong = PT dari unit'),
		array('tipepo', 'pilih', 2, 'PO', 'PO barang gudang, SO jasa, CO capex, NO barang non gudang. Hanya PO yang bisa diterima di gudang'),
		array('lokalpusat', 'pilih', 0, 'Lokal', 'Lokal atau Pusat. Kosong = Lokal, atau Pusat bila nomor PO memakai -HO'),
		array('tanggal', 'tanggal', 2, '2026-12-01', 'Tanggal PO, YYYY-MM-DD'),
		array('kodesupplier', 'teks', 2, 'S202407002', 'Kode supplier'),
		array('tipesub', 'pilih', 0, 'SUPPLIER', 'Kelompok supplier. Kosong = dari master supplier'),
		array('rekening', 'teks', 0, '', 'Rekening supplier. Kosong = rekening utama di master supplier'),
		array('syaratbayar', 'pilih', 2, '30', 'Kode syarat bayar'),
		array('idfranco', 'pilih', 0, '2', 'Kode tempat kirim barang. Kosong = franco milik unit'),
		array('idfrancoinvc', 'pilih', 0, '2', 'Kode tempat kirim tagihan, menentukan unit yang mencatat tagihan. Kosong = sama dengan kirim barang'),
		array('deliverytime', 'pilih', 0, '14', 'Kode waktu pengiriman'),
		array('purchaser', 'pilih', 0, 'PPPPPPE21090101', 'NIK purchaser'),
		array('matauang', 'teks', 0, 'IDR', 'Mata uang. Kosong = IDR'),
		array('kurs', 'angka', 0, '1', 'Kurs. Wajib bila bukan IDR'),
		array('diskonpersen', 'angka', 0, '0', 'Diskon, dalam persen'),
		array('persenppn', 'angka', 0, '11', 'PPN, dalam persen. Dipakai menghitung PPN tagihan'),
		array('jenispph', 'pilih', 0, '', 'Jenis PPh, bila ada'),
		array('persenpph', 'angka', 0, '', 'PPh, dalam persen'),
		array('pbbkb', 'angka', 0, '', 'Nilai PBBKB, untuk BBM'),
		array('subtotal', 'angka', 0, '', 'Kosong = dihitung dari jumlah x harga'),
		array('nilaidiskon', 'angka', 0, '', 'Kosong = dihitung dari Diskon (%)'),
		array('ppn', 'angka', 0, '', 'Kosong = dihitung dari PPN (%)'),
		array('nilaipph', 'angka', 0, '', 'Kosong = dihitung dari PPh (%)'),
		array('nilaipo', 'angka', 0, '', 'Kosong = dihitung'),
		array('uraian', 'teks', 0, '', 'Catatan PO'),
		array('nopp', 'teks', 0, '878/12/2026/PR/PPPE', 'Nomor PR/SR barang ini'),
		array('kodebarang', 'teks', 1, '34301001', 'Kode barang'),
		array('satuan', 'teks', 0, 'PCS', 'Satuan. Kosong = satuan di master barang'),
		array('jumlahpesan', 'angkaplus', 1, '1', 'Jumlah yang belum diterima'),
		array('hargasatuan', 'angka', 1, '270000', 'Harga satuan sebelum diskon dan PPN'),
		array('ongkangkut', 'angka', 0, '', 'Ongkos angkut per satuan. Hanya dicatat, tidak menambah Nilai PO'),
		array('catatan', 'teks', 0, '', 'Spesifikasi atau catatan barang')
	);
}

function tupo_judul()
{
	return array('kodeunit' => 'Kode Unit', 'tipepo' => 'Tipe PO', 'lokalpusat' => 'Lokal/Pusat', 'tipesub' => 'Kelompok Supplier', 'rekening' => 'Rekening Supplier', 'syaratbayar' => 'Syarat Bayar', 'idfranco' => 'Franco Barang', 'idfrancoinvc' => 'Franco Tagihan',
		'deliverytime' => 'Waktu Pengiriman', 'purchaser' => 'NIK Purchaser', 'persenppn' => 'PPN (%)', 'jenispph' => 'Jenis PPh', 'persenpph' => 'PPh (%)', 'pbbkb' => 'PBBKB (Rp)', 'nilaipph' => 'PPh (Rp)', 'uraian' => 'Uraian PO', 'nopp' => 'Nomor PR', 'catatan' => 'Catatan Barang', 'hargasatuan' => 'Harga Satuan', 'ongkangkut' => 'Ongkos Angkut');
}

# nama kolom => [kolom tabel nilai, kolom tabel persen, tanda terhadap nilai PO, penambahpph22]
function tupo_pph()
{
	return array('PPh 23' => array('pph', 'persenpph', -1, 0), 'PPh 22 ditambahkan' => array('pph22', 'persenpph', 1, 1), 'PPh 22 dipotong' => array('pph22', 'persenpph', -1, 0), 'PPh 21' => array('pph21', 'persenpph21', -1, 0));
}

# isi sheet Daftar Kode dan pilihan dropdown: "kode - keterangan", yang dibaca hanya kodenya
function tupo_daftar()
{
	$sql = array(
		'kodeunit' => "select a.kodeorganisasi,a.namaorganisasi from organisasi a join organisasi b on b.kodeorganisasi=a.induk and b.tipe='PT' where length(a.kodeorganisasi)=4 order by a.induk,a.kodeorganisasi",
		'kodeorg' => "select kodeorganisasi,namaorganisasi from organisasi where tipe='PT' order by kodeorganisasi",
		'syaratbayar' => "select kode,keterangan from log_5syaratbayar order by jenis,cast(kode as unsigned),kode",
		'idfranco' => "select id_franco,concat(kodeunit,' ',franco_name) from setup_franco where status=0 order by kodeunit",
		'deliverytime' => "select kode,nama from log_5delivtime order by kode",
		'tipesub' => "select tipe,kode from log_5klsupplier order by tipe",
		'purchaser' => "select distinct b.nik,b.namakaryawan from log_5list_purchaser a join datakaryawan b on b.karyawanid=a.purchaserid where b.nik<>'' order by b.namakaryawan"
	);
	$hasil = array();
	foreach ($sql as $k => $s) {
		$hasil[$k] = array();
		foreach (tup_query($s)->fetchAll(PDO::FETCH_NUM) as $r) {
			$hasil[$k][] = $r[0] . ' - ' . trim(preg_replace('/\s+/', ' ', tup_utf($r[1])));
		}
	}
	$hasil['idfrancoinvc'] = $hasil['idfranco'];
	$hasil['tipepo'] = array('PO - barang gudang', 'SO - jasa', 'CO - capex', 'NO - barang non gudang');
	$hasil['lokalpusat'] = array('Lokal', 'Pusat');
	$hasil['jenispph'] = array_keys(tupo_pph());
	return $hasil;
}

# ambil baris master untuk kode yang dipakai file saja, hasilnya dikelompokkan per kolom pertama
function tupo_master($sql, $kode)
{
	$hasil = array();
	foreach (array_chunk(array_values(array_unique(array_filter($kode, 'strlen'))), 500) as $k) {
		foreach (tup_ambil(str_replace('##', tup_tanya($k), $sql), $k) as $r) {
			$hasil[strtoupper((string)reset($r))][] = $r;
		}
	}
	return $hasil;
}

function tupo_rp($n)
{
	return number_format((float)$n, 2, ',', '.');
}

# $x = hasil tup_baca_data. Hasil: array('po' => [nopo => [ht, dt]], 'salah' => [[baris, pesan]], 'perhatian' => [[baris, pesan]])
function tupo_periksa($x, $nomor)
{
	$kolom = tupo_kolom();
	$judul = array();
	foreach ($kolom as $i => $k) {
		$judul[$k[0]] = tup_judul('PO', $k);
		if (!isset($x[0][$i]) or $x[0][$i] != $k[0]) {
			throw new TupException('Judul kolom ke-' . ($i + 1) . ' seharusnya "' . $judul[$k[0]] . '"' . (isset($x[0][$i]) ? ', di file "' . $x[0][$i] . '"' : '') . '. Kolom PO sudah dilengkapi, silakan unduh template terbaru.');
		}
	}
	for ($i = count($kolom); $i < count($x[0]); $i++) {
		if ($x[0][$i] !== '') {
			throw new TupException('Kolom "' . $x[0][$i] . '" tidak ada di template. Hapus kolom itu.');
		}
	}
	$baris = array();
	for ($n = 1; $n < count($x); $n++) {
		$r = array('_no' => $nomor[$n]);
		foreach ($kolom as $i => $k) {
			$v = isset($x[$n][$i]) ? trim((string)$x[$n][$i]) : '';
			if ($k[1] == 'pilih') {
				$v = trim(preg_replace('/\s+-\s.*$/s', '', $v));
			}
			if (in_array($k[0], array('kodeunit', 'kodeorg', 'tipepo', 'kodesupplier', 'tipesub', 'matauang', 'kodebarang'), true)) {
				$v = strtoupper($v);
			}
			$r[$k[0]] = $v;
		}
		$baris[] = $r;
	}

	$m = array();
	$m['unit'] = tupo_master("select a.kodeorganisasi,a.induk from organisasi a join organisasi b on b.kodeorganisasi=a.induk and b.tipe='PT' where length(a.kodeorganisasi)=4 and a.kodeorganisasi in (##)", array_column($baris, 'kodeunit'));
	$m['supplier'] = tupo_master("select supplierid,namasupplier from log_5supplier where supplierid in (##)", array_column($baris, 'kodesupplier'));
	$m['barang'] = tupo_master("select kodebarang,satuan,namabarang from log_5masterbarang where kodebarang in (##)", array_column($baris, 'kodebarang'));
	$m['konversi'] = tupo_master("select kodebarang,darisatuan,satuankonversi from log_5stkonversi where kodebarang in (##)", array_column($baris, 'kodebarang'));
	$m['rekening'] = tupo_master("select supplierid,rekening from log_5rekbank where isactive=1 and supplierid in (##) order by def desc,rekening desc", array_column($baris, 'kodesupplier'));
	$m['alamat'] = tupo_master("select supplierid,id_alamat from log_5supalamat where supplierid in (##) order by status desc,id_alamat desc", array_column($baris, 'kodesupplier'));
	$m['npwp'] = tupo_master("select supplierid,npwp from log_5supnpwp where supplierid in (##) order by active desc,npwp desc", array_column($baris, 'kodesupplier'));
	$m['kelompok'] = tupo_master("select supplierid,tipe from log_5supkelompok where supplierid in (##) order by tipe='SUPPLIER',tipe", array_column($baris, 'kodesupplier'));
	$m['nik'] = tupo_master("select nik,karyawanid from datakaryawan where nik in (##)", array_column($baris, 'purchaser'));
	$m['pr'] = tupo_master("select nopp from log_prapoht where nopp in (##)", array_column($baris, 'nopp'));
	$m['ada'] = tupo_master("select nopo from log_poht where nopo in (##)", array_column($baris, 'nopo'));
	$kode = array();
	foreach (array('syaratbayar' => "select kode from log_5syaratbayar", 'deliverytime' => "select kode from log_5delivtime", 'tipesub' => "select tipe from log_5klsupplier", 'idfranco' => "select id_franco from setup_franco", 'matauang' => "select kode from setup_matauang") as $k => $s) {
		$kode[$k] = array_map('strval', tup_query($s)->fetchAll(PDO::FETCH_COLUMN));
	}
	$kode['idfrancoinvc'] = $kode['idfranco'];
	$franco = $npwporg = array();
	foreach (tup_ambil("select id_franco,kodeunit from setup_franco where status=0 order by id_franco desc") as $r) {
		$franco[$r['kodeunit']] = $r['id_franco'];
	}
	foreach (tup_ambil("select kodeorg,npwp from setup_org_npwp where status=1 order by defaults") as $r) {
		$npwporg[$r['kodeorg']] = $r['npwp'];
	}

	$po = $salah = $perhatian = $sudah = array();
	$sebelum = '';
	foreach ($baris as $r) {
		$p = $q = array();
		$nopo = $r['nopo'];
		$pertama = !isset($po[$nopo]);
		foreach ($kolom as $k) {
			$v = $r[$k[0]];
			if ($v === '') {
				if ($k[2] == 1 or ($k[2] == 2 and $pertama)) {
					$p[] = $judul[$k[0]] . ($k[2] == 2 ? ' wajib diisi di baris pertama nomor PO.' : ' kosong.');
				}
			} else if (substr($k[1], 0, 5) == 'angka' and !is_numeric($v)) {
				$p[] = $judul[$k[0]] . ' "' . $v . '" bukan angka.';
			} else if (substr($k[1], 0, 5) == 'angka' and ($v < 0 or ($k[1] == 'angkaplus' and $v == 0))) {
				$p[] = $judul[$k[0]] . ($k[1] == 'angkaplus' ? ' harus lebih dari 0.' : ' tidak boleh minus.');
			} else if (in_array($k[0], array('diskonpersen', 'persenppn', 'persenpph'), true) and $v > 100) {
				$p[] = $judul[$k[0]] . ' lebih dari 100.';
			} else if ($k[1] == 'tanggal' and tup_tanggal($v) === false) {
				$p[] = $judul[$k[0]] . ' "' . $v . '" harus berbentuk YYYY-MM-DD.';
			} else if (isset($kode[$k[0]]) and !in_array($v, $kode[$k[0]], true)) {
				$p[] = $judul[$k[0]] . ' "' . $v . '" tidak terdaftar, lihat sheet Daftar Kode.';
			}
		}

		# kepala PO dibaca dari baris pertama, baris berikutnya boleh kosong atau sama
		if ($nopo !== '' and $pertama) {
			$ht = array();
			if (strlen($nopo) > 35) {
				$p[] = 'Nomor PO lebih dari 35 huruf.';
			}
			if (isset($m['ada'][strtoupper($nopo)])) {
				$p[] = 'Nomor PO sudah ada di sistem. PO yang sudah ada tidak bisa diganti dari sini.';
			}
			$pt = '';
			if ($r['kodeunit'] !== '') {
				if (!isset($m['unit'][$r['kodeunit']])) {
					$p[] = 'Kode Unit "' . $r['kodeunit'] . '" tidak terdaftar.';
				} else {
					$pt = $m['unit'][$r['kodeunit']][0]['induk'];
					if ($r['kodeorg'] !== '' and $r['kodeorg'] !== $pt) {
						$p[] = 'Unit ' . $r['kodeunit'] . ' milik PT ' . $pt . ', bukan ' . $r['kodeorg'] . '.';
					}
				}
			}
			$pecah = explode('/', strtoupper($nopo));
			if ($pt != '' and (count($pecah) != 6 or $pecah[4] != $r['kodeunit'] or $pecah[5] != $pt)) {
				$q[] = 'Bentuk nomor PO tidak sama dengan sistem (nomor/bulan/tahun/PO/' . $r['kodeunit'] . '/' . $pt . '). Cetakan PO membaca unit dan PT dari nomor ini.';
			}
			$tipe = $r['tipepo'];
			if ($tipe !== '' and !in_array($tipe, array('PO', 'SO', 'CO', 'NO'), true)) {
				$p[] = 'Tipe PO "' . $tipe . '" harus PO, SO, CO, atau NO.';
			}
			$lokal = strtolower($r['lokalpusat']);
			if ($lokal !== '' and $lokal != 'lokal' and $lokal != 'pusat') {
				$p[] = 'Lokal/Pusat "' . $r['lokalpusat'] . '" harus Lokal atau Pusat.';
			}
			if ($lokal === '') {
				$lokal = strpos(strtoupper($nopo), '-HO/') !== false ? 'pusat' : 'lokal';
			}
			$sup = $r['kodesupplier'];
			if ($sup !== '' and !isset($m['supplier'][$sup])) {
				$p[] = 'Kode supplier "' . $sup . '" tidak terdaftar.';
			}
			$rekening = isset($m['rekening'][$sup]) ? $m['rekening'][$sup][0]['rekening'] : '';
			if ($r['rekening'] !== '') {
				if (!in_array($r['rekening'], isset($m['rekening'][$sup]) ? array_map('strval', array_column($m['rekening'][$sup], 'rekening')) : array(), true)) {
					$p[] = 'Rekening "' . $r['rekening'] . '" tidak terdaftar atau tidak aktif di supplier ' . $sup . '.';
				}
				$rekening = $r['rekening'];
			}
			$frb = $r['idfranco'] !== '' ? $r['idfranco'] : (isset($franco[$r['kodeunit']]) ? $franco[$r['kodeunit']] : '');
			if ($frb === '' and $pt != '') {
				$p[] = 'Unit ' . $r['kodeunit'] . ' tidak punya franco di sistem, isi Franco Barang.';
			}
			$karyawan = '';
			if ($r['purchaser'] === '') {
				$q[] = 'NIK Purchaser kosong, cetakan PO tanpa nama purchaser.';
			} else if (!isset($m['nik'][strtoupper($r['purchaser'])])) {
				$p[] = 'NIK Purchaser "' . $r['purchaser'] . '" tidak terdaftar.';
			} else if (count($m['nik'][strtoupper($r['purchaser'])]) > 1) {
				$p[] = 'NIK Purchaser "' . $r['purchaser'] . '" dipakai lebih dari satu karyawan.';
			} else {
				$karyawan = $m['nik'][strtoupper($r['purchaser'])][0]['karyawanid'];
			}
			$uang = $r['matauang'] === '' ? 'IDR' : $r['matauang'];
			if ($uang != 'IDR' and (!is_numeric($r['kurs']) or $r['kurs'] <= 0)) {
				$p[] = 'Kurs wajib diisi untuk mata uang ' . $uang . '.';
			}
			$pph = tupo_pph();
			$jenis = '';
			foreach ($pph as $k => $isi) {
				if (strcasecmp($k, $r['jenispph']) == 0) {
					$jenis = $k;
				}
			}
			if ($r['jenispph'] !== '' and $jenis == '') {
				$p[] = 'Jenis PPh "' . $r['jenispph'] . '" harus salah satu dari: ' . implode(', ', array_keys($pph)) . '.';
			} else if ($jenis == '' and ((float)$r['persenpph'] > 0 or (float)$r['nilaipph'] > 0)) {
				$p[] = 'Jenis PPh belum diisi.';
			} else if ($jenis != '' and (float)$r['persenpph'] <= 0) {
				$p[] = 'PPh (%) wajib diisi bila Jenis PPh diisi.';
			}
			$kelompok = $r['tipesub'] !== '' ? $r['tipesub'] : (isset($m['kelompok'][$sup]) ? $m['kelompok'][$sup][0]['tipe'] : '');
			$po[$nopo] = array('no' => $r['_no'], 'r' => $r, 'supplier' => isset($m['supplier'][$sup]) ? $m['supplier'][$sup][0]['namasupplier'] : '', 'jenispph' => $jenis, 'dt' => array(),
				'ht' => array('nopo' => $nopo, 'tanggal' => $r['tanggal'], 'tgledit' => $r['tanggal'], 'kodesupplier' => $sup, 'syaratbayar' => $r['syaratbayar'], 'uraian' => $r['uraian'], 'statuspo' => 2, 'stat_release' => 1, 'tglrelease' => $r['tanggal'], 'useridreleasae' => $_SESSION['standard']['userid'],
					'matauang' => $uang, 'kurs' => $r['kurs'] === '' ? 1 : $r['kurs'], 'idFranco' => $frb, 'idFrancoinvc' => $r['idfrancoinvc'] !== '' ? $r['idfrancoinvc'] : $frb, 'purchaser' => $karyawan === '' ? 0 : $karyawan, 'kodeorg' => $pt, 'kodeunit' => $r['kodeunit'],
					'lokalpusat' => $lokal == 'pusat' ? 0 : 1, 'tipepo' => $tipe, 'tipesub' => $kelompok, 'deliverytime' => $r['deliverytime'], 'rekening' => $rekening, 'alamatsup' => isset($m['alamat'][$sup]) ? $m['alamat'][$sup][0]['id_alamat'] : '', 'npwpsup' => isset($m['npwp'][$sup]) ? $m['npwp'][$sup][0]['npwp'] : '',
					'npwporg' => isset($npwporg[$pt]) ? $npwporg[$pt] : '', 'pbbkb' => (float)$r['pbbkb'], 'notecost' => '', 'komentartolak1' => '', 'komentartolak2' => '', 'norefrensi' => '', 'pphfinal' => 0));
		} else if ($nopo !== '') {
			if ($sebelum !== $nopo) {
				$p[] = 'Baris dengan nomor PO yang sama harus berurutan.';
			}
			foreach ($kolom as $k) {
				if (!in_array($k[0], array('nopo', 'nopp', 'kodebarang', 'satuan', 'jumlahpesan', 'hargasatuan', 'ongkangkut', 'catatan'), true) and $r[$k[0]] !== '' and $r[$k[0]] !== $po[$nopo]['r'][$k[0]]) {
					$p[] = $judul[$k[0]] . ' berbeda dengan baris ' . $po[$nopo]['no'] . ' untuk nomor PO yang sama.';
				}
			}
		}
		$sebelum = $nopo;

		# rincian barang
		$brg = $r['kodebarang'];
		if ($brg !== '' and !isset($m['barang'][$brg])) {
			$p[] = 'Kode barang "' . $brg . '" tidak terdaftar.';
		}
		# awalan kode barang: 3 barang, 8 jasa, 9 capex
		$awal = array('PO' => '3', 'NO' => '3', 'SO' => '8', 'CO' => '9');
		$tipe = isset($po[$nopo]) ? $po[$nopo]['ht']['tipepo'] : '';
		if (isset($m['barang'][$brg]) and isset($awal[$tipe]) and substr($brg, 0, 1) != $awal[$tipe]) {
			$q[] = 'Kode barang ' . $brg . ' tidak biasa untuk Tipe PO ' . $tipe . ' (biasanya berawalan ' . $awal[$tipe] . ').';
		}
		$satuan = $r['satuan'];
		if (isset($m['barang'][$brg])) {
			$pokok = (string)$m['barang'][$brg][0]['satuan'];
			if ($satuan === '') {
				$satuan = $pokok;
			} else if (strcasecmp($satuan, $pokok) != 0) {
				$ada = false;
				foreach (isset($m['konversi'][$brg]) ? $m['konversi'][$brg] : array() as $k) {
					$ada = ($ada or (strcasecmp($k['darisatuan'], $pokok) == 0 and strcasecmp($k['satuankonversi'], $satuan) == 0));
				}
				if (!$ada) {
					$p[] = 'Satuan ' . $satuan . ' berbeda dengan master barang (' . $pokok . ') dan belum ada konversinya, jumlah penerimaan gudang akan salah.';
				}
			}
		}
		if (strlen($satuan) > 10) {
			$p[] = 'Satuan lebih dari 10 huruf.';
		}
		if (strlen($r['nopp']) > 20) {
			$p[] = 'Nomor PR lebih dari 20 huruf.';
		} else if ($r['nopp'] !== '' and !isset($m['pr'][strtoupper($r['nopp'])])) {
			$q[] = 'Nomor PR ' . $r['nopp'] . ' tidak ada di sistem, hanya disimpan sebagai catatan.';
		}
		# penerimaan gudang menghitung sisa per kode barang, jadi satu barang cukup satu baris
		$u = strtoupper($nopo . '|' . $brg);
		if ($nopo !== '' and $brg !== '') {
			if (isset($sudah[$u])) {
				$p[] = 'Barang ini sudah ada di baris ' . $sudah[$u] . ' untuk PO yang sama, gabungkan jumlahnya.';
			} else {
				$sudah[$u] = $r['_no'];
			}
		}
		if ($nopo !== '') {
			$disk = (float)$po[$nopo]['r']['diskonpersen'];
			$harga = (float)$r['hargasatuan'];
			$po[$nopo]['nomor'][] = $r['_no'];
			$po[$nopo]['dt'][] = array('nopo' => $nopo, 'kodebarang' => $brg, 'jumlahpesan' => (float)$r['jumlahpesan'], 'hargasatuan' => round($harga * (1 - $disk / 100), 6), 'harganormal' => round($harga * (1 - $disk / 100), 6), 'hargasbldiskon' => $harga, 'ongkangkut' => (float)$r['ongkangkut'], 'nopp' => $r['nopp'], 'matauang' => $po[$nopo]['ht']['matauang'], 'satuan' => $satuan, 'idmerk' => '', 'catatan' => $r['catatan']);
		}
		if (count($p) > 0) {
			$salah[] = array($r['_no'], implode(' ', $p));
		}
		if (count($q) > 0) {
			$perhatian[] = array($r['_no'], implode(' ', $q));
		}
	}
	foreach ($po as $nopo => $d) {
		$po[$nopo]['ht'] = tupo_hitung($d, $perhatian);
	}
	return array('po' => $po, 'salah' => $salah, 'perhatian' => $perhatian);
}

# rumus sama dengan pembentukan PO di log_slave_approval.php; angka yang diisi user dipakai, selisihnya diberitahukan
function tupo_hitung($d, &$perhatian)
{
	$r = $d['r'];
	$ht = $d['ht'];
	$sub = 0;
	foreach ($d['dt'] as $b) {
		$sub += $b['jumlahpesan'] * $b['hargasbldiskon'];
	}
	$beda = array();
	$pakai = function ($kolom, $nama, $hitung) use ($r, &$beda) {
		if ($r[$kolom] === '' or !is_numeric($r[$kolom])) {
			return round($hitung, 2);
		}
		if (abs($r[$kolom] - $hitung) > 1) {
			$beda[] = $nama . ' diisi ' . tupo_rp($r[$kolom]) . ', hasil hitung ' . tupo_rp($hitung) . '.';
		}
		return (float)$r[$kolom];
	};
	$ht['subtotal'] = $pakai('subtotal', 'Subtotal', $sub);
	$ht['diskonpersen'] = (float)$r['diskonpersen'];
	$ht['nilaidiskon'] = $pakai('nilaidiskon', 'Nilai Diskon', $ht['subtotal'] * $ht['diskonpersen'] / 100);
	$dasar = $ht['subtotal'] - $ht['nilaidiskon'];
	$ht['persenppn'] = (float)$r['persenppn'];
	$ht['ppn'] = $pakai('ppn', 'PPN', $dasar * $ht['persenppn'] / 100);
	$ht['chkppn'] = $ht['ppn'] > 0 ? 1 : 0;
	foreach (array('pph', 'pph22', 'pph21', 'persenpph', 'persenpph21', 'penambahpph22') as $k) {
		$ht[$k] = 0;
	}
	$total = $dasar + $ht['ppn'] + $ht['pbbkb'];
	if ($d['jenispph'] != '') {
		$daftar = tupo_pph();
		$j = $daftar[$d['jenispph']];
		$ht[$j[1]] = (float)$r['persenpph'];
		$ht[$j[0]] = $pakai('nilaipph', 'PPh', $dasar * (float)$r['persenpph'] / 100);
		$ht['penambahpph22'] = $j[3];
		$total += $j[2] * $ht[$j[0]];
	}
	$ht['nilaipo'] = $pakai('nilaipo', 'Nilai PO', $total);
	if (count($beda) > 0) {
		$perhatian[] = array($d['no'], implode(' ', $beda) . ' Yang disimpan angka dari file.');
	}
	return $ht;
}

# hasil pemeriksaan dalam bentuk yang sama dengan jenis upload lain: satu baris = satu PO
function tupo_olah(&$ctx, $x, $nomor)
{
	$h = tupo_periksa($x, $nomor);
	$ctx['hasil']['PO'] = array('BARU' => 0, 'UBAH' => 0, 'SAMA' => 0, 'SALAH' => 0, 'LEWAT' => 0, 'baris' => array());
	$milik = $salah = $catatan = array();
	foreach ($h['po'] as $nopo => $d) {
		foreach ($d['nomor'] as $n) {
			$milik[$n] = $nopo;
		}
	}
	foreach ($h['salah'] as $s) {
		$nopo = isset($milik[$s[0]]) ? $milik[$s[0]] : '(tanpa nomor PO)';
		$salah[$nopo] = true;
		ups_catat($ctx, 'PO', array('no' => $s[0], 'kunci' => $nopo, 'aksi' => '', 'salah' => array($s[1])));
	}
	foreach ($h['perhatian'] as $s) {
		if (isset($milik[$s[0]])) {
			$catatan[$milik[$s[0]]][] = 'Baris ' . $s[0] . ': ' . $s[1];
		}
	}
	foreach ($h['po'] as $nopo => $d) {
		if (isset($salah[$nopo])) {
			continue;
		}
		$t = $d['ht'];
		$b = array('no' => $d['no'], 'kunci' => $nopo, 'aksi' => 'BARU', 'salah' => array(), 'perhatian' => isset($catatan[$nopo]) ? $catatan[$nopo] : array(), 'pt' => $t['kodeorg'], 'tulis' => array(array('insert', 'log_poht', $t)),
			'ubah' => array(array('Tipe', '', $t['tipepo']), array('Unit', '', $t['kodeunit']), array('Tanggal', '', $t['tanggal']), array('Supplier', '', $t['kodesupplier'] . ' ' . tup_utf($d['supplier'])), array('Syarat Bayar', '', $t['syaratbayar']), array('Franco Barang', '', $t['idFranco']), array('Franco Tagihan', '', $t['idFrancoinvc']),
				array('Subtotal', '', (float)$t['subtotal']), array('Diskon', '', (float)$t['nilaidiskon']), array('PPN', '', (float)$t['ppn']), array('PPh', '', (float)($t['pph'] + $t['pph22'] + $t['pph21'])), array('Nilai PO', '', (float)$t['nilaipo'])));
		foreach ($d['dt'] as $n => $r) {
			$b['ubah'][] = array('Barang ' . ($n + 1), '', $r['kodebarang'] . ', ' . tup_angka_teks($r['jumlahpesan']) . ' ' . $r['satuan'] . ' x ' . tupo_rp($r['hargasbldiskon']));
			$b['tulis'][] = array('insert', 'log_podt', $r);
		}
		tum_cek_panjang($b);
		ups_catat($ctx, 'PO', $b);
	}
}
