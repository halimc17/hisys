<?php
/*
 * Laporan Ringkasan RAT (khusus PT PPP).
 *   preview : ringkasan per fase, susunannya mengikuti sheet Rangkuman di template Upload Budget
 *   rincian : satu fase dirinci per akun dan kegiatan (popup)
 *   excel   : sheet Ringkasan, Rincian semua fase, Produksi, dan Budget VRA
 *   pdf     : isi yang sama dengan preview, lengkap=1 menambah rincian semua fase per akun dan kegiatan
 *
 * Pembacaan budget dan aktual ada di lib/bgtRingkasanRat.php, dipakai juga oleh dashboard Upload Budget.
 */
ob_start(); # spasi dari file include tidak boleh ikut ke file Excel
require_once('master_validation.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
include_once('lib/zFunction.php');
require_once('lib/bgtRingkasanRat.php');

@set_time_limit(600);
@ini_set('memory_limit', '512M');

$method = checkPostGet('method', '');
try {
	switch ($method) {
		case 'preview':
			list($tahun, $jenis, $unit) = rrt_param();
			$d = rrt_data($tahun, $jenis, $unit, false);
			echo 'OK####' . rrt_html_ringkasan($d);
			break;

		case 'rincian':
			list($tahun, $jenis, $unit) = rrt_param();
			$fase = checkPostGet('fase', '');
			$nama = rrt_fase();
			if ($fase === 'PRODUKSI') {
				echo 'OK####' . rrt_html_produksi(rrt_data($tahun, $jenis, $unit, false, '', array('tanpaaktual' => true)));
				break;
			}
			if (!is_string($fase) or !isset($nama[$fase])) {
				exit('Warning : Fase tidak dikenal.');
			}
			$d = rrt_data($tahun, $jenis, $unit, true, $fase);
			echo 'OK####' . rrt_html_rincian($d, $fase);
			break;

		case 'excel':
			list($tahun, $jenis, $unit) = rrt_param();
			rrt_excel(rrt_data($tahun, $jenis, $unit, true));
			break;

		case 'pdf':
			list($tahun, $jenis, $unit) = rrt_param();
			$lengkap = checkPostGet('lengkap', '') === '1';
			$d = rrt_data($tahun, $jenis, $unit, $lengkap);
			require_once('lib/bgtRatPdf.php');
			$pdf = new RatPdf('RINGKASAN RAT ' . strtoupper($d['namajenis']) . ' ' . RRT_PT, $d);
			$pdf->catatan(rrt_catatan($d));
			$pdf->ringkasan('Ringkasan', $d, rrt_ringkasan($d), true);
			$pdf->vra($d);
			if ($lengkap) {
				$pdf->rincian($d, true);
			}
			$pdf->kirim('Ringkasan_RAT_' . ($lengkap ? 'Lengkap_' : '') . $d['namajenis'] . (count($unit) == 1 ? '_' . $unit[0] : '') . '_' . $tahun . '.pdf');
			break;

		default:
			exit('Warning : Perintah tidak dikenal.');
	}
} catch (Exception $e) {
	error_log('bgt_slave_2ringkasanrat: ' . $e->getMessage());
	exit('Error : Laporan tidak bisa ditampilkan, silakan hubungi tim IT.');
}

/* =====================================================================================
 * TAMPILAN
 * ===================================================================================== */
function rrt_angka($x, $desimal)
{
	return abs($x) < 0.005 ? '-' : number_format($x, $desimal);
}

function rrt_kepala_html($d)
{
	$h = '';
	foreach ($d['kolom'] as $judul => $unit) {
		$h .= '<th align=center>' . ($judul == 'INTI' ? 'INTI (' . RRT_INTI . ')' : $judul) . '</th>';
	}
	$h .= '<th align=center>Aktual ' . $d['tahunlalu'] . '</th><th align=center>Selisih</th><th align=center>%</th>';
	return $h;
}

function rrt_unit_html($d)
{
	$h = '';
	foreach ($d['kolomunit'] as $judul => $unit) {
		$h .= '<th align=center>' . $judul . '</th>';
	}
	return $h;
}

function rrt_nilai_html($d, $nilai, $aktual, $desimal, $tengah = '')
{
	$h = '';
	foreach ($d['kolom'] as $judul => $unit) {
		$h .= '<td align=right>' . rrt_angka($nilai[$judul], $desimal) . '</td>';
	}
	if ($aktual === null) {
		$h .= '<td></td><td></td><td></td>';
	} else {
		list($selisih, $persen) = rrt_selisih($d, $nilai, $aktual);
		$h .= '<td align=right>' . rrt_angka($aktual, 0) . '</td><td align=right>' . ($selisih === null ? '-' : rrt_angka($selisih, 0)) . '</td><td align=right>' . ($persen === null ? '-' : number_format($persen, 1)) . '</td>';
	}
	$h .= $tengah;
	foreach ($d['kolomunit'] as $judul => $unit) {
		$h .= '<td align=right>' . rrt_angka($nilai[$judul], $desimal) . '</td>';
	}
	return $h;
}

function rrt_gaya_html($gaya)
{
	return $gaya == 'biasa' ? '' : " style='font-weight:bold;" . ($gaya == 'jumlah' ? '' : 'background-color:#D9D9D9;') . "'";
}

function rrt_html_ringkasan($d)
{
	$lebar = 5 + count($d['kolom']) + count($d['kolomunit']);
	$h = '<div><b>RINGKASAN RAT ' . strtoupper($d['namajenis']) . ' ' . RRT_PT . ' ' . $d['tahun'] . '</b><br>' . rrt_h(rrt_judul_filter($d)) . '</div>';
	# catatan di layar digabung jadi satu baris pendek (PDF dan Excel tetap memakai catatan lengkap)
	$cat = array();
	foreach (rrt_catatan($d) as $c) {
		$cat[] = rrt_h($c);
	}
	$cat[] = 'Klik nama biaya untuk rincian' . ($d['jenis'] == 'PABRIK' ? ', klik TBS Olah untuk ton per bulan' : ($d['jenis'] == 'KEBUN' ? ', klik Produksi TBS untuk ton per divisi' : '')) . '.';
	$h .= "<div style='margin:2px 0 6px;color:#555555;line-height:1.5;'><small>" . implode(' &middot; ', $cat) . '</small></div>';
	$h .= '<table class=sortable cellpadding=4 cellspacing=1 border=0 width=100%><thead><tr class=rowheader><th align=center>Uraian</th><th align=center>Satuan</th>' . rrt_kepala_html($d) . rrt_unit_html($d) . '</tr></thead><tbody>';
	foreach (rrt_ringkasan($d) as $b) {
		if ($b[0] == 'bagian') {
			$h .= '<tr class=rowcontent' . rrt_gaya_html('bagian') . '><td colspan=' . $lebar . '>' . $b[1] . '</td></tr>';
			continue;
		}
		$uraian = $b[6] == '' ? rrt_h($b[1]) : "<a href='javascript:void(0)' onclick=\"rincianRat('" . $b[6] . "')\" title='Lihat rincian'>" . rrt_h($b[1]) . '</a>';
		$h .= '<tr class=rowcontent' . rrt_gaya_html($b[0]) . '><td nowrap>' . $uraian . '</td><td align=center>' . $b[2] . '</td>' . rrt_nilai_html($d, $b[4], $b[5], $b[3]) . '</tr>';
	}
	return $h . '</tbody></table>' . rrt_html_vra($d);
}

function rrt_bulan()
{
	return array('Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des');
}

# produksi per bulan: Kebun per divisi, Pabrik TBS olah, CPO, PK, dan per sumber TBS
function rrt_html_produksi($d)
{
	$baris = rrt_produksi($d);
	$h = '<div><b>Produksi per Bulan (Ton)</b><br>' . rrt_h(rrt_judul_filter($d)) . '</div>';
	if (count($baris) == 0) {
		return $h . '<div>Tidak ada data.</div>';
	}
	$h .= '<table class=sortable cellpadding=4 cellspacing=1 border=0 width=100%><thead><tr class=rowheader><th align=center>' . ($d['jenis'] == 'KEBUN' ? 'Divisi' : 'Uraian') . '</th>';
	foreach (rrt_bulan() as $b) {
		$h .= '<th align=center>' . $b . '</th>';
	}
	$h .= '<th align=center>Setahun</th></tr></thead><tbody>';
	foreach ($baris as $b) {
		$h .= '<tr class=rowcontent' . rrt_gaya_html($b[3] ? 'jumlah' : 'biasa') . '><td nowrap>' . rrt_h($b[0]) . '</td>';
		foreach (array_merge($b[2], array(array_sum($b[2]))) as $x) {
			$h .= '<td align=right>' . rrt_angka($x, 2) . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</tbody></table>';
}

function rrt_html_rincian($d, $fase)
{
	$nama = rrt_fase();
	$baris = rrt_rincian($d, $fase);
	$h = '<div><b>' . rrt_h($nama[$fase]) . '</b><br>' . rrt_h(rrt_judul_filter($d)) . '</div>';
	if (count($baris) == 0) {
		return $h . '<div>Tidak ada data.</div>';
	}
	$komponen = $fase == 'CAPEX' ? array() : rrt_komponen();
	$h .= '<table class=sortable cellpadding=4 cellspacing=1 border=0 width=100%><thead><tr class=rowheader><th align=center>Kode</th><th align=center>Akun / Kegiatan</th><th align=center>Satuan</th>' . rrt_kepala_html($d);
	foreach ($komponen as $k) {
		$h .= '<th align=center>' . $k . '</th>';
	}
	$h .= rrt_unit_html($d) . '</tr></thead><tbody>';
	foreach ($baris as $b) {
		$tengah = '';
		foreach ($komponen as $k => $x) {
			$tengah .= '<td align=right>' . rrt_angka(isset($b[6][$k]) ? $b[6][$k] : 0, 0) . '</td>';
		}
		$h .= '<tr class=rowcontent' . (($b[0] == 'biasa' and rrt_baru($b[2])) ? " style='background-color:#FFF4C2;'" : rrt_gaya_html($b[0])) . '><td>' . rrt_h($b[1]) . '</td><td nowrap>' . ($b[0] == 'biasa' ? '&nbsp;&nbsp;&nbsp;' : '') . rrt_h($b[2]) . '</td><td align=center>' . rrt_h($b[3]) . '</td>'
			. rrt_nilai_html($d, $b[4], $b[5], 0, $tengah) . '</tr>';
	}
	return $h . '</tbody></table>';
}

/* =====================================================================================
 * EXCEL
 * ===================================================================================== */
function rrt_excel($d)
{
	require_once('dompdf/PHPExcel.php');
	$pt = rrt_ambil("select namaorganisasi from organisasi where kodeorganisasi=?", array(RRT_PT));
	$oleh = isset($_SESSION['empl']['name']) ? $_SESSION['empl']['name'] : $_SESSION['standard']['username'];
	$xls = new PHPExcel();

	$kepala = array();
	foreach ($d['kolom'] as $judul => $unit) {
		$kepala[] = $judul == 'INTI' ? 'INTI (' . RRT_INTI . ')' : $judul;
	}
	array_push($kepala, 'Aktual ' . $d['tahunlalu'], 'Selisih', '%');
	$angka = function ($nilai, $aktual, $tengah) use ($d) {
		$n = array();
		foreach ($d['kolom'] as $judul => $unit) {
			$n[] = $nilai[$judul];
		}
		if ($aktual === null) {
			array_push($n, null, null, null);
		} else {
			list($selisih, $persen) = rrt_selisih($d, $nilai, $aktual);
			array_push($n, $aktual, $selisih, $persen);
		}
		$n = array_merge($n, $tengah);
		foreach ($d['kolomunit'] as $judul => $unit) {
			$n[] = $nilai[$judul];
		}
		return $n;
	};

	# Ringkasan
	$isi = array();
	foreach (rrt_ringkasan($d) as $b) {
		$isi[] = $b[0] == 'bagian' ? array('bagian', array($b[1]), array(), 0) : array($b[0], array($b[1], $b[2]), $angka($b[4], $b[5], array()), $b[3]);
	}
	rrt_excel_sheet($xls->getActiveSheet(), $d, 'Ringkasan', 'RINGKASAN RAT ' . strtoupper($d['namajenis']), $pt, $oleh, array_merge(array('Uraian', 'Satuan'), $kepala, array_keys($d['kolomunit'])), array(46, 9), $isi, 2 + count($d['kolom']) + 2);

	# Rincian semua fase dalam satu sheet supaya mudah difilter
	$isi = array();
	foreach (rrt_rincian_lengkap($d) as $f => $r) {
		$nama = $r['nama'];
		foreach ($r['baris'] as $b) {
			$tengah = array();
			foreach (rrt_komponen() as $k => $x) {
				$tengah[] = isset($b[6][$k]) ? $b[6][$k] : 0;
			}
			$isi[] = array($b[0], array($nama, $b[1], $b[2], $b[3]),
				array_merge($angka($b[4], $b[5], $tengah), array($b['fisik'], $b['rpsat'], $b['rpha']), $b['bulan']), 0);
		}
	}
	rrt_excel_sheet($xls->createSheet(), $d, 'Rincian', 'RINCIAN RAT ' . strtoupper($d['namajenis']) . ' PER AKUN DAN KEGIATAN', $pt, $oleh,
		array_merge(array('Fase', 'Kode', 'Akun / Kegiatan', 'Satuan'), $kepala, array_values(rrt_komponen()), array_keys($d['kolomunit']), array('Fisik', 'Rp/Satuan', 'Rp/Ha'), rrt_bulan()), array(20, 12, 48, 9), $isi, 4 + count($d['kolom']) + 2);
	$isi = array();
	foreach (rrt_produksi($d) as $b) {
		$isi[] = array($b[3] ? 'jumlah' : 'biasa', array($b[0], $b[1]), array_merge($b[2], array(array_sum($b[2]))), 2);
	}
	if (count($isi) > 0) {
		rrt_excel_sheet($xls->createSheet(), $d, 'Produksi', 'PRODUKSI ' . strtoupper($d['namajenis']) . ' PER BULAN', $pt, $oleh, array_merge(array('Uraian', 'Satuan'), rrt_bulan(), array('Setahun')), array(34, 9), $isi, -1);
	}
	$isi = array();
	foreach (rrt_tabel_vra($d) as $b) {
		$isi[] = array($b[0], $b[1], $b[2], 0);
	}
	if (count($isi) > 0) {
		rrt_excel_sheet($xls->createSheet(), $d, 'Budget VRA', 'REKAP RAT VRA PER UNIT', $pt, $oleh, rrt_kepala_vra(), array(14, 46), $isi, -1);
	}
	$xls->setActiveSheetIndex(0);

	$tulis = new PHPExcel_Writer_Excel2007($xls);
	$berkas = tempnam(sys_get_temp_dir(), 'rrt');
	$tulis->save($berkas);
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
	header('Content-Disposition: attachment; filename="Ringkasan_RAT_' . $d['namajenis'] . (count($d['unit']) == 1 ? '_' . $d['unit'][0] : '') . '_' . $d['tahun'] . '.xlsx"');
	header('Content-Length: ' . filesize($berkas));
	header('Cache-Control: no-store');
	readfile($berkas);
	unlink($berkas);
	exit;
}

# $isi: daftar array(gaya, kolom teks, kolom angka, desimal); $kolpersen = nomor kolom % (mulai 0), -1 bila tidak ada
function rrt_excel_sheet($s, $d, $nama, $judul, $pt, $oleh, $kepala, $lebar, $isi, $kolpersen)
{
	$s->setTitle($nama);
	$s->setCellValue('A1', isset($pt[0]) ? rrt_utf($pt[0]['namaorganisasi']) : RRT_PT);
	$s->setCellValue('A2', $judul . ' ' . $d['tahun']);
	$s->setCellValue('A3', rrt_judul_filter($d));
	$s->setCellValue('A4', 'Ditarik oleh ' . rrt_utf($oleh) . ' pada ' . date('d-m-Y H:i'));
	$s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(12);
	$no = 5;
	foreach (rrt_catatan($d) as $c) {
		$s->setCellValue('A' . $no, $c);
		$no++;
	}
	$no++;
	$atas = $no;
	$teks = count($lebar);
	$ujung = PHPExcel_Cell::stringFromColumnIndex(count($kepala) - 1);
	foreach ($kepala as $i => $j) {
		$k = PHPExcel_Cell::stringFromColumnIndex($i);
		$s->setCellValueExplicit($k . $no, (string)$j, PHPExcel_Cell_DataType::TYPE_STRING);
		$s->getColumnDimension($k)->setWidth($i < $teks ? $lebar[$i] : ($i == $kolpersen ? 9 : 19));
	}
	$abu = array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'startcolor' => array('rgb' => 'D9D9D9')));
	foreach ($isi as $b) {
		$no++;
		foreach ($b[1] as $i => $x) {
			if ((string)$x !== '') {
				$s->setCellValueExplicit(PHPExcel_Cell::stringFromColumnIndex($i) . $no, (string)$x, PHPExcel_Cell_DataType::TYPE_STRING);
			}
		}
		foreach ($b[2] as $i => $x) {
			if ($x !== null) {
				$s->setCellValue(PHPExcel_Cell::stringFromColumnIndex($i + $teks) . $no, round($x, 4));
			}
		}
		if ($b[0] == 'bagian' or $b[0] == 'total') {
			$s->getStyle('A' . $no . ':' . $ujung . $no)->applyFromArray($abu);
		} else if ($b[0] == 'jumlah') {
			$s->getStyle('A' . $no . ':' . $ujung . $no)->getFont()->setBold(true);
		}
		if ($b[3] > 0) {
			$s->getStyle(PHPExcel_Cell::stringFromColumnIndex($teks) . $no . ':' . $ujung . $no)->getNumberFormat()->setFormatCode('#,##0.00');
		}
	}
	$awal = PHPExcel_Cell::stringFromColumnIndex($teks);
	foreach ($isi as $i => $b) {
		if ($b[3] == 0) {
			$s->getStyle($awal . ($atas + 1 + $i) . ':' . $ujung . ($atas + 1 + $i))->getNumberFormat()->setFormatCode('#,##0');
		}
	}
	if ($kolpersen >= 0) {
		$persen = PHPExcel_Cell::stringFromColumnIndex($kolpersen);
		$s->getStyle($persen . ($atas + 1) . ':' . $persen . max($no, $atas + 1))->getNumberFormat()->setFormatCode('#,##0.0');
	}
	$s->getStyle('A' . $atas . ':' . $ujung . $atas)->applyFromArray($abu);
	$s->getStyle('A' . $atas . ':' . $ujung . $atas)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
	$s->getStyle('A' . $atas . ':' . $ujung . $no)->applyFromArray(array('borders' => array('allborders' => array('style' => PHPExcel_Style_Border::BORDER_THIN, 'color' => array('rgb' => 'BFBFBF')))));
	$s->freezePane($awal . ($atas + 1));
}
