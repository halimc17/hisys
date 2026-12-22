<?php
/* =====================================================================================
 * Kelengkapan data per PT (menu Administrator > Tools, tab Upload). Hanya membaca, tidak menulis data.
 * Dipanggil tool_slave_uploadsetup.php, memakai fungsi tup_* dari lib/toolUpload.php.
 *
 * Baris per unit: query menghasilkan [unit, terisi, seharusnya], lalu dijumlah per PT.
 * 'ada' = cukup punya satu data per unit, 'untuk' = tipe unit yang wajib punya.
 * ===================================================================================== */

function tkl_aktif($a)
{
	return "(" . $a . ".tanggalkeluar='0000-00-00' or " . $a . ".tanggalkeluar is null or " . $a . ".tanggalkeluar>curdate())";
}

function tkl_baris()
{
	$kebun = array('KEBUN');
	$produksi = array('KEBUN', 'PABRIK');
	return array(
		'Organisasi dan Blok' => array(
			array('nama' => 'Divisi', 'satuan' => 'kebun', 'jenis' => 'ORG', 'untuk' => $kebun, 'ada' => "select distinct left(kodeorganisasi,4) from organisasi where tipe='AFDELING'"),
			array('nama' => 'Blok', 'satuan' => 'kebun', 'jenis' => 'ORG', 'untuk' => $kebun, 'ada' => "select distinct left(kodeorganisasi,4) from organisasi where tipe='BLOK'"),
			array('nama' => 'Areal Statement (Setup Blok)', 'satuan' => 'blok', 'jenis' => 'AREAL', 'untuk' => $kebun,
				'hitung' => "select left(o.kodeorganisasi,4),count(b.kodeorg),count(*) from organisasi o left join setup_blok b on b.kodeorg=o.kodeorganisasi where o.tipe='BLOK' group by 1"),
			array('nama' => 'BJR blok TM', 'satuan' => 'blok TM', 'jenis' => 'BJR', 'untuk' => $kebun,
				'hitung' => "select left(b.kodeorg,4),count(j.kodeorg),count(*) from setup_blok b left join (select distinct kodeorg from kebun_5bjr where bjr>0) j on j.kodeorg=b.kodeorg where b.statusblok='TM' and b.luasareaproduktif>0 group by 1"),
			array('nama' => 'TPH', 'satuan' => 'induk blok', 'jenis' => 'TPH', 'untuk' => $kebun,
				'hitung' => "select left(o.i,4),count(t.kodeorg),count(*) from (select distinct indukblok as i from organisasi where tipe='BLOK' and length(indukblok)=9) o left join (select distinct kodeorg from kebun_5tph) t on t.kodeorg=o.i group by 1")
		),
		'SDM dan Gaji' => array(
			array('nama' => 'Data Karyawan', 'satuan' => 'unit', 'jenis' => 'KAR', 'ada' => "select distinct d.lokasitugas from datakaryawan d where " . tkl_aktif('d')),
			array('nama' => 'Golongan dan Jabatan karyawan', 'satuan' => 'karyawan',
				'hitung' => "select d.lokasitugas,sum(g.kodegolongan is not null and j.kodejabatan is not null),count(*) from datakaryawan d left join sdm_5golongan g on g.kodegolongan=d.kodegolongan left join sdm_5jabatan j on j.kodejabatan=d.kodejabatan where " . tkl_aktif('d') . " group by 1"),
			array('nama' => 'Status Pajak karyawan', 'satuan' => 'karyawan', 'jenis' => 'PTKP',
				'hitung' => "select d.lokasitugas,sum(s.inisial is not null),count(*) from datakaryawan d left join sdm_5statuspajak s on s.inisial=d.statuspajak where " . tkl_aktif('d') . " group by 1"),
			array('nama' => 'Gaji Pokok tahun ini', 'satuan' => 'karyawan', 'jenis' => 'GAPOK', 'untuk' => $produksi,
				'hitung' => "select d.lokasitugas,count(g.karyawanid),count(*) from datakaryawan d left join (select distinct karyawanid from sdm_5gajipokok where idkomponen=1 and jumlah>0 and tahun between concat(year(curdate()),'-01') and concat(year(curdate()),'-12')) g on g.karyawanid=d.karyawanid where d.sistemgaji in ('Bulanan','Harian') and " . tkl_aktif('d') . " group by 1"),
			array('nama' => 'HK (Hari Kerja Efektif) bulan ini', 'satuan' => '', 'jenis' => 'HK', 'hk' => true),
			array('nama' => 'Lembur', 'satuan' => 'unit', 'jenis' => 'LEMBUR', 'untuk' => $produksi, 'ada' => "select distinct kodeorg from sdm_5lembur"),
			array('nama' => 'UMP Daerah tahun ini', 'satuan' => 'unit', 'jenis' => 'UMP', 'untuk' => $produksi, 'ada' => "select distinct kodeorg from sdm_5gajipokok where idkomponen=87 and karyawanid=0 and jumlah>0 and tahun='" . date('Y') . "'"),
			array('nama' => 'Hak Cuti Tahunan', 'satuan' => 'unit', 'jenis' => 'CUTI', 'untuk' => $produksi, 'ada' => "select distinct kodeorg from sdm_5hakcuti"),
			array('nama' => 'Shift', 'satuan' => 'unit', 'jenis' => 'SHIFT', 'untuk' => $produksi, 'ada' => "select distinct kodeorg from sdm_5shift")
		),
		'Premi' => array(
			array('nama' => 'Basis Panen', 'satuan' => 'kebun', 'jenis' => 'PANEN', 'untuk' => $kebun, 'ada' => "select distinct left(kodeorg,4) from kebun_5basispanen2 where posting='1' union select distinct left(kodeorg,4) from kebun_5basispanen3"),
			array('nama' => 'Upah Angkut TBS (Basis Muat)', 'satuan' => 'kebun', 'jenis' => 'MUAT', 'untuk' => $kebun, 'ada' => "select distinct kodeorg from kebun_5premibmtbs"),
			array('nama' => 'Harga Loading dan Angkut TBS', 'satuan' => 'kebun', 'jenis' => 'ANGKUT', 'untuk' => $kebun, 'ada' => "select distinct left(blok,4) from kebun_5hargaangkut where posting='1'"),
			array('nama' => 'Premi Traksi', 'satuan' => 'kebun', 'jenis' => 'TRAKSI', 'untuk' => $kebun, 'ada' => "select distinct unit from vhc_5premikegiatan where statuspremi='1' union select distinct unit from vhc_5premikegiatan_v2"),
			array('nama' => 'Master Kendaraan', 'satuan' => 'kendaraan', 'jenis' => 'VHC', 'jumlah' => "select kodeorg,count(*) from vhc_5master group by 1"),
			array('nama' => 'Operator Kendaraan', 'satuan' => 'operator', 'jenis' => 'OPR', 'jumlah' => "select d.lokasitugas,count(distinct o.karyawanid) from vhc_5operator o join datakaryawan d on d.karyawanid=o.karyawanid where o.aktif=1 group by 1"),
			array('nama' => 'Anggota Mandor', 'satuan' => 'kebun', 'jenis' => 'MDR', 'untuk' => $kebun, 'ada' => "select distinct d.lokasitugas from kebun_5mandor m join datakaryawan d on d.karyawanid=m.karyawanid"),
			array('nama' => 'Denda Panen', 'satuan' => 'kebun', 'jenis' => 'DND', 'untuk' => $kebun, 'ada' => "select distinct kodeorg from kebun_5dendapanen"),
			array('nama' => 'Verifikator BKM', 'satuan' => 'kebun', 'jenis' => 'VBKM', 'untuk' => $kebun, 'ada' => "select distinct kodeorg from kebun_5verifikasibkm where status=1")
		),
		'Gudang dan Keuangan' => array(
			array('nama' => 'Gudang', 'satuan' => 'kebun', 'jenis' => 'ORG', 'untuk' => $kebun, 'ada' => "select distinct left(kodeorganisasi,4) from organisasi where tipe like 'GUDANG%'"),
			array('nama' => 'Saldo Awal Gudang', 'satuan' => 'gudang', 'jenis' => 'INV',
				'hitung' => "select left(o.kodeorganisasi,4),count(s.kodegudang),count(*) from organisasi o left join (select distinct kodegudang from log_5saldobulanan) s on s.kodegudang=o.kodeorganisasi where o.tipe like 'GUDANG%' group by 1"),
			array('nama' => 'Saldo Awal Akun', 'satuan' => 'unit', 'jenis' => 'ACCBAL', 'ada' => "select distinct kodeorg from keu_saldobulanan"),
			array('nama' => 'Rekening Bank Perusahaan', 'satuan' => 'rekening', 'jenis' => 'RBANK', 'jumlah' => "select pemilik,count(*) from keu_5akunbank where status=1 group by 1")
		)
	);
}

# master yang dipakai bersama semua PT: nama => [tabel, jenis upload]
function tkl_grup()
{
	return array(
		'Golongan' => array('sdm_5golongan', 'GOL'), 'Jabatan' => array('sdm_5jabatan', 'JAB'), 'Departemen' => array('sdm_5departemen', 'DEP'), 'Tipe Karyawan' => array('sdm_5tipekaryawan', ''), 'Kelompok Barang' => array('log_5klbarang', 'KLB'), 'Sub Kelompok Barang' => array('log_5subklbarang', 'SKL'),
		'Master Barang' => array('log_5masterbarang', 'BRG'), 'Satuan' => array('setup_satuan', 'SAT'), 'Supplier / Kontraktor' => array('log_5supplier', 'SUP'), 'Customer' => array('pmn_4customer', 'CUS'), 'Daftar Akun' => array('keu_5akun', 'AKUN'), 'Kegiatan Kebun' => array('setup_kegiatan', 'KGK'), 'Kegiatan Traksi' => array('vhc_kegiatan', 'KGT'), 'Tipe Kendaraan' => array('vhc_5jenisvhc', '')
	);
}

# isi satu kotak: [terisi, seharusnya, [unit yang belum lengkap]], null = tidak dipakai PT itu
function tkl_hitung($b, $unit)
{
	$hasil = array();
	if (isset($b['hk'])) { # hanya PT yang pengaturan HKE-nya aktif
		foreach (tup_ambil("select a.kodept,max(p.periode is not null) as ada from sdm_hke_pengaturan a left join sdm_hke_periode p on p.kodept=a.kodept and p.periode=? where a.aktif=1 group by a.kodept", array(date('Y-m'))) as $r) {
			$hasil[$r['kodept']] = array((int)$r['ada'], 1, array());
		}
		return $hasil;
	}
	$isi = array();
	$sql = isset($b['ada']) ? $b['ada'] : (isset($b['hitung']) ? $b['hitung'] : $b['jumlah']);
	foreach (tup_query($sql)->fetchAll(PDO::FETCH_NUM) as $r) {
		$isi[$r[0]] = isset($b['ada']) ? array(1, 1) : array((int)$r[1], isset($r[2]) ? (int)$r[2] : 0);
	}
	foreach ($unit as $u => $x) {
		if (isset($b['untuk']) and !in_array($x['tipe'], $b['untuk'], true)) {
			continue;
		}
		$n = isset($isi[$u]) ? $isi[$u] : array(0, isset($b['ada']) ? 1 : 0);
		if (!isset($hasil[$x['induk']])) {
			$hasil[$x['induk']] = array(0, 0, array());
		}
		$hasil[$x['induk']][0] += $n[0];
		$hasil[$x['induk']][1] += $n[1];
		if ($n[0] < $n[1]) {
			$hasil[$x['induk']][2][] = isset($b['ada']) ? $u : $u . ' (' . ($n[1] - $n[0]) . ')';
		}
	}
	return $hasil;
}

function tkl_tampil()
{
	$unit = $pt = $nilai = array();
	foreach (tup_ambil("select u.kodeorganisasi,u.induk,u.tipe,p.namaorganisasi from organisasi u join organisasi p on p.kodeorganisasi=u.induk and p.tipe='PT' where length(u.kodeorganisasi)=4 and u.kodeorganisasi in (" . getOrgDetail(2) . ") order by u.induk,u.kodeorganisasi") as $r) {
		$unit[$r['kodeorganisasi']] = $r;
		$pt[$r['induk']] = $r['namaorganisasi'];
		$nilai[$r['induk']] = array(0, 0);
	}
	$isi = '';
	foreach (tkl_baris() as $judul => $daftar) {
		$isi .= "<tr><td class=klJudul colspan=" . (count($pt) + 1) . ">" . tup_h($judul) . "</td></tr>";
		foreach ($daftar as $b) {
			$data = tkl_hitung($b, $unit);
			$isi .= "<tr class=rowcontent><td>" . tup_h($b['nama']) . "</td>";
			foreach ($pt as $p => $nama) {
				$n = isset($data[$p]) ? $data[$p] : null;
				if ($n === null or ($n[1] == 0 and !isset($b['jumlah']))) {
					$isi .= "<td class='kl klBebas' title='" . (isset($b['hk']) ? 'PT ini belum memakai HKE' : 'Belum ada yang perlu diisi') . "'>&ndash;</td>";
					continue;
				}
				$target = isset($b['jumlah']) ? 1 : $n[1];
				$status = $n[0] >= $target ? 'Lengkap' : ($n[0] > 0 ? 'Sebagian' : 'Kosong');
				$tanda = array('Lengkap' => '&#10003;', 'Sebagian' => '&#9680;', 'Kosong' => '&#10007;');
				$nilai[$p][1]++;
				$nilai[$p][0] += $status == 'Lengkap' ? 1 : 0;
				$teks = isset($b['hk']) ? ($n[0] ? 'Sudah diisi' : 'Belum diisi') : (isset($b['jumlah']) ? tkl_n($n[0]) . ' ' . $b['satuan'] : tkl_n($n[0]) . ' / ' . tkl_n($n[1]) . ' ' . $b['satuan']);
				$kurang = array_slice($n[2], 0, 15);
				$judulsel = count($kurang) > 0 ? 'Belum lengkap: ' . implode(', ', $kurang) . (count($n[2]) > 15 ? ', ...' : '') : $status;
				$klik = isset($b['jenis']) ? " onclick=\"uploadPilih('" . $b['jenis'] . "','" . tup_h($p) . "')\"" : '';
				$isi .= "<td class='kl kl" . $status . ($klik == '' ? '' : ' klBisa') . "' title='" . tup_h($judulsel . ($klik == '' ? '' : '. Klik untuk upload.')) . "'" . $klik . ">" . $tanda[$status] . ' ' . tup_h($teks) . "</td>";
			}
			$isi .= "</tr>";
		}
	}
	$x = "<div class=klKet><span class='kl klLengkap'>&#10003; Lengkap</span> <span class='kl klSebagian'>&#9680; Sebagian</span> <span class='kl klKosong'>&#10007; Belum ada</span> <span class='kl klBebas'>&ndash; Tidak perlu</span> Arahkan kursor ke kotak untuk melihat unit yang kurang. Kotak bergaris bawah bisa diklik untuk langsung upload.</div>";
	$x .= "<div style='overflow:auto'><table class=sortable cellspacing=1 cellpadding=4 border=0><thead><tr class=rowheader><td>Data per PT</td>";
	foreach ($pt as $p => $nama) {
		$persen = $nilai[$p][1] > 0 ? floor($nilai[$p][0] / $nilai[$p][1] * 100) : 0;
		$x .= "<td align=center title='" . tup_h($nama) . "'>" . tup_h($p) . "<br><small>" . $nilai[$p][0] . " dari " . $nilai[$p][1] . " lengkap</small><div class=klBatang><div style='width:" . $persen . "%'></div></div></td>";
	}
	$x .= "</tr></thead><tbody>" . $isi . "</tbody></table></div>";

	$x .= "<div class=upJudul>Master yang dipakai bersama semua PT</div><div class=klKartu>";
	foreach (tkl_grup() as $nama => $g) {
		$n = (int)tup_query("select count(*) from " . $g[0])->fetchColumn();
		$x .= "<div class='kl " . ($n > 0 ? 'klLengkap' : 'klKosong') . ($g[1] == '' ? "'" : " klBisa' title='Klik untuk upload' onclick=\"uploadPilih('" . $g[1] . "','')\"") . ">" . ($n > 0 ? '&#10003; ' : '&#10007; ') . tup_h($nama) . ": <b>" . tkl_n($n) . "</b></div>";
	}
	return $x . "</div>";
}

function tkl_n($n)
{
	return number_format($n, 0, ',', '.');
}
