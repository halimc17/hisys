<?php
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
include_once('lib/HtmlExcel.php');
require_once('dompdf/autoload.inc.php');
use Dompdf\Dompdf;

$method    = checkPostGet('method', '');
$pt        = checkPostGet('pt', '');
$tglacuan  = checkPostGet('tglacuan', '');

#=== Pengamanan: format parameter sebelum dipakai di query (kosong boleh); teks undefined/null dari JS dianggap kosong ===
$polaPJJ = array(
	'method'    => '/^[a-z]{1,10}$/',
	'pt'        => '/^[A-Za-z0-9]{1,6}$/',
	'tglacuan'  => '/^[0-9]{2}-[0-9]{2}-[0-9]{4}$/'
);
foreach ($polaPJJ as $kunciPJJ => $polaX) {
	$nilaiX = $$kunciPJJ;
	if ($nilaiX === 'undefined' || $nilaiX === 'null') {
		$nilaiX = $$kunciPJJ = '';
	}
	if ($nilaiX !== '' && (!is_string($nilaiX) || !preg_match($polaX, $nilaiX))) {
		exit("Warning : Parameter " . $kunciPJJ . " tidak valid.");
	}
}
#selain holding hanya boleh PT sesi
if ($_SESSION['empl']['tipelokasitugas'] != 'HOLDING') {
	$pt = $_SESSION['empl']['kodeorganisasi'];
}
#tanggal acuan status aktif & tenggat; kosong = hari ini
$tglacuan = $tglacuan == '' ? date('Y-m-d') : tanggalsystemn($tglacuan);

#kontrak jual (posting 1 disetujui / 9 proses approval, belum close) + kontrak beli TBS, satu baris per kontrak
function pjjDataKontrak()
{
	global $dbname, $owlPDO, $pt;
	$bersih = "replace(replace(replace(ifnull(%s,''),char(10),' '),char(13),' '),char(9),' ')";
	$whrJual = $whrBeli = "";
	if ($pt != '') {
		$whrJual .= " and k.kodept=" . $owlPDO->quote($pt);
		$whrBeli .= " and o.induk=" . $owlPDO->quote($pt);
	}
	#akhir jual: sdtanggal, fallback tanggalberlaku (TBS sdtanggal selalu 0000-00-00)
	$sqlJual = "select 'Jual' arah, k.kodept, o.namaorganisasi pt, k.koderekanan pihak2kode, c.namacustomer pihak2,
		k.kodebarang, b.namabarang, k.nokontrak, k.tanggalkontrak tgl,
		case when k.sdtanggal>'2000-01-01' then k.sdtanggal when k.tanggalberlaku>'2000-01-01' then k.tanggalberlaku else '' end akhir,
		k.kuantitaskontrak qty, k.satuan, k.hargasatuan hmin, k.hargasatuan hmax, k.tipepenjualan tipe, k.kdtermin termin, k.posting,
		" . sprintf($bersih, 'k.catatanlain') . " cat
		from " . $dbname . ".pmn_kontrakjual k
		left join " . $dbname . ".organisasi o on o.kodeorganisasi=k.kodept
		left join " . $dbname . ".pmn_4customer c on c.kodecustomer=k.koderekanan
		left join " . $dbname . ".log_5masterbarang b on b.kodebarang=k.kodebarang
		where k.posting in (1,9) and k.close=0 " . $whrJual;
	#beli: PT = induk unit (CARM -> CAR); harga header selalu 0, ambil dari pmn_5hargabelitbs
	$sqlBeli = "select 'Beli' arah, o.induk kodept, p.namaorganisasi pt, k.kodesupplier pihak2kode, s.namasupplier pihak2,
		k.kodebarang, b.namabarang, k.notransaksi nokontrak, k.tanggal tgl, k.tanggalsampai akhir,
		k.kuantitaskontrak qty, 'KG' satuan, ifnull(h.hmin,0) hmin, ifnull(h.hmax,0) hmax, '' tipe, k.kdtermin termin, k.posting,
		" . sprintf($bersih, 'k.keterangan') . " cat
		from " . $dbname . ".pmn_kontrakbeli k
		left join " . $dbname . ".organisasi o on o.kodeorganisasi=k.unit
		left join " . $dbname . ".organisasi p on p.kodeorganisasi=o.induk
		left join " . $dbname . ".log_5supplier s on s.supplierid=k.kodesupplier
		left join " . $dbname . ".log_5masterbarang b on b.kodebarang=k.kodebarang
		left join (select notransaksi, min(harga) hmin, max(harga) hmax from " . $dbname . ".pmn_5hargabelitbs group by notransaksi) h on h.notransaksi=k.notransaksi
		where k.posting in ('1','9') " . $whrBeli;
	return fetchData("select * from (" . $sqlJual . " union all " . $sqlBeli . ") x order by namabarang, arah desc, kodept, pihak2, tgl, nokontrak");
}

#nilai unik tidak kosong, digabung ' / '
function pjjUnik($rows, $kolom)
{
	$hasil = array();
	foreach ($rows as $r) {
		if ($r[$kolom] != '' && $r[$kolom] != '0') {
			$hasil[$r[$kolom]] = $r[$kolom];
		}
	}
	sort($hasil);
	return implode(' / ', $hasil);
}

#perjanjian induk (arah + PT + pihak 2 + komoditas) yang masih aktif per tanggal acuan, dikelompokkan per komoditas
function pjjDataInduk()
{
	global $tglacuan;
	$grp = array();
	foreach (pjjDataKontrak() as $r) {
		$grp[$r['namabarang'] . '|' . $r['arah'] . '|' . $r['kodept'] . '|' . $r['pihak2kode']][] = $r;
	}
	$acuan = new DateTime($tglacuan);
	$sec = array();
	foreach ($grp as $rs) {
		$akhir = '';
		$tgl = $rs[0]['tgl'];
		$qty = 0;
		$hmin = $hmax = array();
		foreach ($rs as $r) {
			if ($r['akhir'] > '2000' && $r['akhir'] > $akhir) {
				$akhir = $r['akhir'];
			}
			if ($r['tgl'] < $tgl) {
				$tgl = $r['tgl'];
			}
			$qty += $r['qty'];
			if ($r['hmin'] > 0) {
				$hmin[] = $r['hmin'];
			}
			if ($r['hmax'] > 0) {
				$hmax[] = $r['hmax'];
			}
		}
		$sisa = null;
		if ($akhir != '') {
			$sisa = (int)$acuan->diff(new DateTime($akhir))->format('%r%a');
			if ($sisa < 0) {
				continue; #sudah berakhir: tidak tampil
			}
		}
		$last = $rs[count($rs) - 1];
		$sat = $last['satuan'] != '' ? $last['satuan'] : 'KG';
		$isi = array(count($rs) . ' Kontrak', 'Total ' . number_format($qty) . ' ' . $sat);
		if (count($hmin) > 0) {
			$isi[] = 'Harga ' . number_format(min($hmin)) . ' - ' . number_format(max($hmax)) . ' / ' . $sat;
		}
		if (pjjUnik($rs, 'termin') != '') {
			$isi[] = 'Termin ' . pjjUnik($rs, 'termin');
		}
		if (pjjUnik($rs, 'tipe') != '') {
			$isi[] = pjjUnik($rs, 'tipe');
		}
		$sec[$last['namabarang']][] = array(
			'nama'  => 'Perjanjian ' . $last['arah'] . ' ' . $last['namabarang'],
			'p1'    => $last['pt'] != '' ? $last['pt'] : $last['kodept'],
			'p2'    => $last['pihak2'] != '' ? $last['pihak2'] : $last['pihak2kode'],
			'isi'   => $isi,
			'tgl'   => $tgl,
			'akhir' => $akhir,
			'sisa'  => $sisa === null ? '' : $sisa . ' hari',
			'status'=> $last['posting'] == '9' ? 'Proses Approval' : 'Aktif',
			'cat'   => trim($last['cat']) != '' ? trim($last['cat']) : '-',
			'nokontrak' => $last['nokontrak']
		);
	}
	return $sec;
}

function pjjTgl($tgl)
{
	return ($tgl == '' || $tgl == '0000-00-00') ? '-' : tanggalnormal($tgl);
}

#satu tabel per komoditas (huruf A, B, C... hanya untuk komoditas yang tampil); dipakai preview, Excel dan PDF
function pjjRender($sec, $mode)
{
	$br = "<br style='mso-data-placement:same-cell'>"; #baris baru di dalam 1 sel Excel
	#preview cukup class sortable (warna dari tema); Excel/PDF tidak punya CSS tema, jadi pakai inline style
	$border = 'border=0';
	$th = $td = '';
	if ($mode != 'html') {
		$border = 'border=1';
		$th = "style='border:0.5px solid black;background-color:#ccc'";
		$td = "style='border:0.5px solid black;vertical-align:top;mso-number-format:\"\\@\"'";
	}
	$judul = array('No', 'Nama Perjanjian', 'Pihak 1', 'Pihak 2', 'Isi Perjanjian', 'Tanggal Perjanjian', 'Tanggal Berakhir Perjanjian', 'Tenggat Waktu', 'Keterangan');
	$stream = "";
	$huruf = 0;
	foreach ($sec as $brg => $items) {
		$stream .= "<h3>" . chr(65 + $huruf) . ". Perjanjian Jual Beli " . htmlspecialchars($brg) . "</h3>";
		$huruf++;
		$stream .= "<table class=sortable " . $border . " cellspacing=1 cellpadding=3 width=100%><thead><tr class=rowheader>";
		foreach ($judul as $j) {
			$stream .= "<th align=center " . $th . ">" . $j . "</th>";
		}
		$stream .= "</tr></thead><tbody>";
		$no = 0;
		foreach ($items as $d) {
			$no++;
			$isi = array();
			foreach ($d['isi'] as $x) {
				$isi[] = '- ' . htmlspecialchars($x);
			}
			$ket = '- Status : ' . $d['status'] . $br . '- Catatan : ' . htmlspecialchars($d['cat']) . $br . $br
				. '- No. Terakhir Kontrak / Perjanjian :' . $br . htmlspecialchars($d['nokontrak']);
			$stream .= "<tr class=rowcontent>";
			$stream .= "<td align=center " . $td . ">" . $no . "</td>";
			$stream .= "<td " . $td . ">" . htmlspecialchars($d['nama']) . "</td>";
			$stream .= "<td " . $td . ">" . htmlspecialchars($d['p1']) . "</td>";
			$stream .= "<td " . $td . ">" . htmlspecialchars($d['p2']) . "</td>";
			$stream .= "<td nowrap " . $td . ">" . implode($br, $isi) . "</td>";
			$stream .= "<td align=center " . $td . ">" . pjjTgl($d['tgl']) . "</td>";
			$stream .= "<td align=center " . $td . ">" . pjjTgl($d['akhir']) . "</td>";
			$stream .= "<td align=center " . $td . ">" . $d['sisa'] . "</td>";
			$stream .= "<td " . $td . ">" . $ket . "</td>";
			$stream .= "</tr>";
		}
		$stream .= "</tbody></table><br>";
	}
	return $stream;
}

#kop laporan Excel/PDF
function pjjKop()
{
	global $pt, $tglacuan;
	$kdpt = $pt != '' ? $pt : $_SESSION['empl']['kodeorganisasi'];
	$hdpt = setheadreport($kdpt, $kdpt);
	$info = 'PT: ' . ($pt != '' ? htmlspecialchars($hdpt['nama']) : 'Seluruhnya')
		. ' | Aktif per: ' . tanggalnormal($tglacuan);
	return "<h2>" . ($pt != '' ? htmlspecialchars($hdpt['nama']) : 'Seluruh PT') . "</h2>
		<h2>LAPORAN PERJANJIAN</h2>
		<div>" . $info . "</div>
		<div>Ditarik oleh " . htmlspecialchars($_SESSION['empl']['name']) . " pada " . date('d-m-Y H:i:s') . "</div><br>";
}

switch ($method) {
	case 'preview':
		$sec = pjjDataInduk();
		if (count($sec) < 1) {
			echo "kosong";
			break;
		}
		echo pjjRender($sec, 'html');
	break;

	case 'excel':
		$sec = pjjDataInduk();
		$stream = pjjKop() . (count($sec) < 1 ? "Data tidak ditemukan" : pjjRender($sec, 'excel'));
		$xls = new HtmlExcel();
		$xls->addSheet("Laporan Perjanjian", $stream);
		$xls->headers("Laporan_Perjanjian_" . date('YmdHis') . ".xls");
		echo $xls->buildFile();
		exit;

	case 'pdf':
		$sec = pjjDataInduk();
		$stream = "<style>body{font-family:Arial,sans-serif;font-size:9px} h2{font-size:12px;margin:0} h3{font-size:10px;margin:6px 0 3px} table{border-collapse:collapse}</style>";
		$stream .= pjjKop() . (count($sec) < 1 ? "Data tidak ditemukan" : pjjRender($sec, 'pdf'));
		$dompdf = new Dompdf();
		$dompdf->loadHtml($stream);
		$dompdf->setPaper('A4', 'landscape');
		$dompdf->render();
		$dompdf->stream("Laporan_Perjanjian_" . date('YmdHis') . ".pdf", array("Attachment" => 0));
		exit;

	default:
	break;
}
?>
