<?php
/*
 * Bentuk PDF budget RAT PPP (A4 landscape): kop PT, tabel dengan judul yang diulang tiap halaman, nomor halaman.
 * Dipakai dashboard Upload Budget dan laporan Ringkasan RAT. Angkanya dari lib/bgtRingkasanRat.php, di sini hanya tampilan.
 */
require_once(dirname(__FILE__) . '/fpdf.php');
require_once(dirname(__FILE__) . '/bgtRingkasanRat.php');

class RatPdf extends FPDF
{
	var $judulrat;
	var $filter;
	var $unit;
	var $pt;
	var $oleh;
	var $logo;
	var $kepala = null; # judul kolom tabel yang sedang ditulis, diulang di halaman baru

	function __construct($judul, $d)
	{
		$this->FPDF('L', 'mm', 'A4');
		$this->judulrat = $judul . ' ' . $d['tahun'];
		$this->filter = rrt_judul_filter($d);
		$this->unit = 'UNIT: ' . rrt_judul_unit($d);
		$pt = rrt_ambil("select namaorganisasi, alamat, telepon from organisasi where kodeorganisasi=?", array(RRT_PT));
		$this->pt = isset($pt[0]) ? $pt[0] : array('namaorganisasi' => RRT_PT, 'alamat' => '', 'telepon' => '');
		$this->oleh = isset($_SESSION['empl']['name']) ? $_SESSION['empl']['name'] : $_SESSION['standard']['username'];
		$this->logo = dirname(dirname(__FILE__)) . '/images/logo/' . RRT_PT . '.jpg';
		$this->SetTitle($this->judulrat);
		$this->SetMargins(8, 8, 8);
		$this->SetAutoPageBreak(false);
		$this->AliasNbPages();
		$this->SetLineWidth(0.1);
		$this->SetDrawColor(150);
		$this->AddPage();
	}

	function teks($x)
	{
		$hasil = @iconv('UTF-8', 'windows-1252//TRANSLIT', rrt_utf((string)$x));
		return $hasil === false ? preg_replace('/[^\x20-\x7E]/', '', (string)$x) : $hasil;
	}

	# teks yang lebih lebar dari selnya dipotong "..."
	function potong($x, $lebar)
	{
		$x = $this->teks($x);
		if ($this->GetStringWidth($x) <= $lebar - 2) {
			return $x;
		}
		while ($x != '' and $this->GetStringWidth($x . '...') > $lebar - 2) {
			$x = substr($x, 0, -1);
		}
		return $x . '...';
	}

	function angka($x, $desimal)
	{
		return $x === null ? '' : (abs($x) < 0.005 ? '-' : number_format($x, $desimal));
	}

	function Header()
	{
		$x = 8;
		$ukuran = is_file($this->logo) ? @getimagesize($this->logo) : false;
		if ($ukuran and $ukuran[1] > 0) {
			$this->Image($this->logo, 8, 7, 0, 13);
			$x = 8 + 13 * $ukuran[0] / $ukuran[1] + 3;
		}
		$this->SetTextColor(0);
		$this->SetXY($x, 7);
		$this->SetFont('Arial', 'B', 9);
		$this->Cell(150, 4.5, $this->teks($this->pt['namaorganisasi']), 0, 2);
		$this->SetFont('Arial', '', 7);
		$this->Cell(150, 4, $this->potong($this->pt['alamat'], 150), 0, 2);
		$this->Cell(150, 4, trim((string)$this->pt['telepon']) == '' ? '' : 'Tel: ' . $this->teks($this->pt['telepon']), 0, 0);
		$this->SetXY(8, 7);
		$this->SetFont('Arial', 'B', 11);
		$this->Cell(281, 5, $this->judulrat, 0, 2, 'R');
		$this->SetFont('Arial', 'B', 13);
		$this->Cell(281, 6, $this->potong($this->unit, 190), 0, 2, 'R');
		$this->SetFont('Arial', '', 7);
		$this->Cell(281, 4, $this->teks($this->filter), 0, 2, 'R');
		$this->Cell(281, 4, $this->teks('Dicetak ' . date('d-m-Y H:i') . ' oleh ' . rrt_utf($this->oleh)), 0, 2, 'R');
		$this->Line(8, 27, 289, 27);
		$this->SetXY(8, 29.5);
	}

	function Footer()
	{
		$this->SetXY(8, 201);
		$this->SetFont('Arial', 'I', 7);
		$this->SetTextColor(90);
		$this->Cell(281, 4, 'Halaman ' . $this->PageNo() . ' dari {nb}', 0, 0, 'R');
		$this->SetTextColor(0);
	}

	# pindah halaman bila tinggi yang dibutuhkan tidak muat
	function muat($tinggi)
	{
		if ($this->GetY() + $tinggi > 199) {
			$this->AddPage();
			return false;
		}
		return true;
	}

	function catatan($daftar)
	{
		$this->SetFont('Arial', 'I', 7);
		foreach ($daftar as $x) {
			$this->muat(8);
			$this->SetX(8);
			$this->MultiCell(281, 3.6, $this->teks($x), 0, 'L');
		}
		$this->Ln(1.5);
	}

	# kartu ringkas: daftar [judul, nilai, satuan, desimal], lima sebaris
	function kartu($daftar)
	{
		$lebar = 281 / 5;
		foreach (array_chunk($daftar, 5) as $baris) {
			$y = $this->GetY();
			foreach ($baris as $i => $k) {
				$x = 8 + $i * $lebar;
				$this->Rect($x, $y, $lebar - 2, 12);
				$this->SetXY($x + 1, $y + 1);
				$this->SetFont('Arial', '', 7);
				$this->Cell($lebar - 4, 4, $this->teks($k[0] . ' (' . $k[2] . ')'));
				$this->SetXY($x + 1, $y + 5.5);
				$this->SetFont('Arial', 'B', 11);
				$this->Cell($lebar - 4, 5, $this->angka($k[1], $k[3]));
			}
			$this->SetXY(8, $y + 14);
		}
		$this->Ln(1);
	}

	function judul($teks, $sambung = false)
	{
		$this->SetX(8);
		$this->SetFont('Arial', 'B', 9);
		$this->Cell(281, 5.5, $this->teks($teks . ($sambung ? ' (lanjutan)' : '')), 0, 1);
	}

	function kepalatabel()
	{
		list($judul, $kolom, $lebar, $ukuran) = $this->kepala;
		$this->SetX(8);
		$this->SetFont('Arial', 'B', $ukuran);
		$this->SetFillColor(220);
		foreach ($kolom as $i => $x) {
			# judul yang sedikit lebih lebar dari kolomnya dikecilkan dulu sebelum dipotong
			$this->SetFontSize(min($ukuran, max(5, $ukuran * ($lebar[$i] - 2.1) / max(1, $this->GetStringWidth($this->teks($x)) * $ukuran / $this->FontSizePt))));
			$this->Cell($lebar[$i], 5, $this->potong($x, $lebar[$i]), 1, 0, 'C', true);
		}
		$this->Ln();
	}

	/*
	 * $isi: daftar [gaya bagian|biasa|jumlah|total, teks per kolom, angka per kolom, desimal (satu angka atau per kolom)]
	 * $teks = jumlah kolom teks di kiri. Kolom teks kedua dan seterusnya yang sempit (satuan) rata tengah.
	 */
	function tabel($judul, $kolom, $lebar, $teks, $isi, $ket = '', $ukuran = 7)
	{
		if (count($isi) == 0) {
			return;
		}
		$tinggi = $ukuran * 0.62;
		$this->muat(5.5 + 5 + 4 * $tinggi + ($ket == '' ? 0 : 4));
		$this->judul($judul);
		if ($ket != '') {
			$this->SetX(8);
			$this->SetFont('Arial', 'I', 7);
			$this->Cell(281, 4, $this->teks($ket), 0, 1);
		}
		$this->kepala = array($judul, $kolom, $lebar, $ukuran);
		$this->kepalatabel();
		foreach ($isi as $b) {
			# judul bagian tidak ditinggal sendirian di bawah halaman
			if (!$this->muat($b[0] == 'bagian' ? 3 * $tinggi : $tinggi)) {
				$this->judul($judul, true);
				$this->kepalatabel();
			}
			$isiabu = ($b[0] == 'bagian' or $b[0] == 'total');
			$this->SetFont('Arial', $b[0] == 'biasa' ? '' : 'B', $ukuran);
			$this->SetFillColor(232);
			$this->SetX(8);
			if ($b[0] == 'bagian') {
				$this->Cell(array_sum($lebar), $tinggi, $this->potong($b[1][0], array_sum($lebar)), 1, 1, 'L', true);
				continue;
			}
			foreach ($lebar as $i => $w) {
				if ($i < $teks) {
					$this->Cell($w, $tinggi, $this->potong(isset($b[1][$i]) ? $b[1][$i] : '', $w), 1, 0, ($i > 0 and $w <= 20) ? 'C' : 'L', $isiabu);
				} else {
					$n = $i - $teks;
					$this->Cell($w, $tinggi, $this->angka(isset($b[2][$n]) ? $b[2][$n] : null, is_array($b[3]) ? $b[3][$n] : $b[3]), 1, 0, 'R', $isiabu);
				}
			}
			$this->Ln();
		}
		$this->kepala = null;
		$this->Ln(3);
	}

	# tabel rrt_ringkasan(). $aktual = tampilkan kolom aktual tahun lalu, selisih, dan persennya
	function ringkasan($judul, $d, $baris, $aktual)
	{
		$kolom = array('Uraian', 'Satuan');
		foreach ($d['kolom'] as $j => $unit) {
			$kolom[] = $j == 'INTI' ? 'INTI (' . RRT_INTI . ')' : $j;
		}
		$persen = -1;
		if ($aktual) {
			array_push($kolom, 'Aktual ' . $d['tahunlalu'], 'Selisih', '%');
			$persen = count($kolom) - 1;
		}
		foreach ($d['kolomunit'] as $j => $unit) {
			$kolom[] = $j;
		}
		$n = count($kolom) - 2;
		$uraian = $n > 9 ? 58 : 72;
		$w = min(34, (281 - $uraian - 12 - ($persen > 0 ? 11 : 0)) / ($n - ($persen > 0 ? 1 : 0)));
		$lebar = array($uraian, 12);
		for ($i = 2; $i < $n + 2; $i++) {
			$lebar[] = $i == $persen ? 11 : $w;
		}
		$isi = array();
		foreach ($baris as $b) {
			if ($b[0] == 'bagian') {
				$isi[] = array('bagian', array($b[1]), array(), 0);
				continue;
			}
			$nilai = $desimal = array();
			foreach ($d['kolom'] as $j => $unit) {
				$nilai[] = $b[4][$j];
				$desimal[] = $b[3];
			}
			if ($aktual) {
				list($selisih, $x) = $b[5] === null ? array(null, null) : rrt_selisih($d, $b[4], $b[5]);
				array_push($nilai, $b[5], $selisih, $x);
				array_push($desimal, 0, 0, 1);
			}
			foreach ($d['kolomunit'] as $j => $unit) {
				$nilai[] = $b[4][$j];
				$desimal[] = $b[3];
			}
			$isi[] = array($b[0], array($b[1], $b[2]), $nilai, $desimal);
		}
		$this->tabel($judul, $kolom, $lebar, 2, $isi, '', $n > 9 ? 6.3 : 7);
	}

	# $daftar: [uraian, satuan, 12 nilai, baris jumlah?, desimal]
	function bulanan($judul, $daftar)
	{
		$isi = array();
		foreach ($daftar as $b) {
			$isi[] = array($b[3] ? 'jumlah' : 'biasa', array($b[0], $b[1]), array_merge(array_values($b[2]), array(array_sum($b[2]))), $b[4]);
		}
		$kolom = array_merge(array('Uraian', 'Satuan'), array('Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'), array('Setahun'));
		$this->tabel($judul, $kolom, array_merge(array(32, 11), array_fill(0, 12, 17.6), array(26.8)), 2, $isi, '', 6.3);
	}

	/*
	 * Lampiran rrt_rincian_lengkap(). Kolomnya terlalu banyak untuk satu halaman, jadi tiap fase ditulis berurutan:
	 * komponen biaya (dengan aktual bila $aktual), per unit bila lebih dari satu unit, lalu per bulan.
	 */
	function rincian($d, $aktual)
	{
		$komponen = rrt_komponen();
		$unit = array_keys($d['kolom'] + $d['kolomunit']);
		foreach (rrt_rincian_lengkap($d) as $f => $r) {
			$capex = $f == 'CAPEX';
			$pakai = array();
			foreach ($komponen as $k => $x) {
				$ada = false;
				foreach ($r['baris'] as $b) {
					$ada = ($ada or !empty($b[6][$k]));
				}
				if (!$capex and ($k != 'LAIN' or $ada)) {
					$pakai[$k] = $x;
				}
			}
			$adaha = false;
			foreach ($r['baris'] as $b) {
				$adaha = ($adaha or abs($b['rpha']) >= 0.5);
			}
			$isi = $perunit = $perbulan = array();
			foreach ($r['baris'] as $b) {
				$teks = array($b[1], ($b[0] == 'biasa' ? '   ' : '') . $b[2]);
				$total = rrt_total_baris($b);
				$x = array($b['fisik'], $b['rpsat']);
				foreach ($pakai as $k => $n) {
					$x[] = isset($b[6][$k]) ? $b[6][$k] : 0;
				}
				$x[] = $total;
				if ($adaha) {
					$x[] = $b['rpha'];
				}
				$desimal = array_merge(array(2), array_fill(0, count($x) - 1, 0));
				if ($aktual) {
					list($selisih, $persen) = $b[5] === null ? array(null, null) : rrt_selisih($d, $b[4], $b[5]);
					array_push($x, $b[5], $selisih, $persen);
					array_push($desimal, 0, 0, 1);
				}
				$isi[] = array($b[0], array_merge($teks, array($b[3])), $x, $desimal);
				# baris yang hanya punya aktual tidak diulang di tabel per unit dan per bulan
				if (abs(array_sum(array_map('abs', $b[4]))) < 0.5) {
					continue;
				}
				$perunit[] = array($b[0], $teks, array_values($b[4]), 0);
				$perbulan[] = array($b[0], $teks, array_merge($b['bulan'], array(array_sum($b['bulan']))), 0);
			}
			$angka = array_merge(array('Fisik', 'Rp/Satuan'), array_values($pakai), array('Total Budget'), $adaha ? array('Rp/Ha') : array(), $aktual ? array('Aktual ' . $d['tahunlalu'], 'Selisih', '%') : array());
			$lebar = array(16, 0, 11);
			foreach ($angka as $x) {
				$lebar[] = $x == '%' ? 11 : (in_array($x, array('Fisik', 'Rp/Satuan', 'Rp/Ha')) ? 16 : 20);
			}
			$lebar[1] = min(95, 281 - array_sum($lebar));
			$this->tabel($r['nama'] . ' per Akun dan ' . ($capex ? 'Barang' : 'Kegiatan'), array_merge(array('Kode', $capex ? 'Akun / Barang' : 'Akun / Kegiatan', 'Satuan'), $angka), $lebar, 3, $isi, '', 6.3);
			if (count($perunit) == 0) {
				continue;
			}
			if (count($unit) > 1) {
				$kolom = array();
				foreach ($unit as $x) {
					$kolom[] = $x == 'INTI' ? 'INTI (' . RRT_INTI . ')' : $x;
				}
				$w = min(24, 195 / count($unit));
				$this->tabel($r['nama'] . ' per Unit (Rp)', array_merge(array('Kode', $capex ? 'Akun / Barang' : 'Akun / Kegiatan'), $kolom), array_merge(array(16, 70), array_fill(0, count($unit), $w)), 2, $perunit, '', 6.3);
			}
			$this->tabel($r['nama'] . ' per Bulan (Rp)', array('Kode', $capex ? 'Akun / Barang' : 'Akun / Kegiatan', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des', 'Setahun'),
				array_merge(array(16, 51), array_fill(0, 12, 16.2), array(19.6)), 2, $perbulan, '', 6);
		}
	}

	function vra($d)
	{
		$isi = array();
		foreach (rrt_tabel_vra($d) as $b) {
			$isi[] = array($b[0], $b[1], $b[2], $b[0] == 'bagian' ? 0 : array_merge(array(2), array_fill(0, count($b[2]) - 1, 0)));
		}
		$kolom = rrt_kepala_vra();
		$this->tabel('Budget VRA per Jenis dan per Kendaraan', $kolom, array_merge(array(17, 62), array_fill(0, count($kolom) - 2, 202 / (count($kolom) - 2))), 2, $isi, '', 6.3);
	}

	function kirim($nama)
	{
		$isi = $this->Output('', 'S');
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		header('Content-Type: application/pdf');
		header('Content-Disposition: inline; filename="' . $nama . '"');
		header('Content-Length: ' . strlen($isi));
		header('Cache-Control: no-store');
		echo $isi;
		exit;
	}
}
