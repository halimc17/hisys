<?php
/*
 * Pemberitahuan biaya yang masih di fase lama (menu Upload Budget, dipakai bgt_slave_uploadexcel.php).
 * Waktu status blok di Areal berubah, misalnya TBM ke TM, biaya yang dulu dianggarkan untuk blok itu tetap di kegiatan fase lamanya
 * dan hanya dibagi ulang ke blok lain. Di sini bloknya dicari, lalu biayanya ditampilkan sampai kegiatannya diubah, dipindah, atau dihapus.
 * Tidak ada biaya yang dipindah otomatis, dan tidak ada tabel baru: catatannya di bgt_upload_log bagian AREAL (isibaru, kunci pindah).
 * Setup Blok hanya dibaca.
 */

function uxl_fase_nama($status)
{
	return $status == 'TB' ? 'Rencana TB' : $status;
}

/*
 * Bandingkan status per blok. $lama dan $baru: kodeblok => status, ha, lc. Sub blok digabung per induknya, karena blok yang naik dari TBM
 * ke TM bisa tersimpan di sub blok yang sama atau pindah ke sub blok lain. Baris level divisi dilewati.
 * Hasil: [divisi, blok, lama, baru, ha, porsi luas status lama yang pindah, sub blok status lama]
 */
function uxl_fase_banding($lama, $baru)
{
	$luas = $sub = array();
	foreach (array($lama, $baru) as $i => $daftar) {
		foreach ($daftar as $kode => $b) {
			$ha = $b['status'] == 'TB' ? $b['lc'] : $b['ha'];
			if (strlen($kode) < 10 or !in_array($b['status'], array('TB', 'TBM', 'TM')) or $ha <= 0) {
				continue;
			}
			$induk = substr($kode, 0, 9);
			$luas[$induk] = isset($luas[$induk]) ? $luas[$induk] : array(array(), array());
			uxl_tambah($luas[$induk][$i], $b['status'], $ha);
			if ($i == 0) {
				$sub[$induk . '|' . $b['status']][] = (string)$kode;
			}
		}
	}
	ksort($luas);
	$hasil = array();
	foreach ($luas as $induk => $x) {
		$kurang = $tambah = array();
		foreach (array('TB', 'TBM', 'TM') as $s) {
			$beda = (isset($x[1][$s]) ? $x[1][$s] : 0) - (isset($x[0][$s]) ? $x[0][$s] : 0);
			if ($beda < -0.01) {
				$kurang[$s] = -$beda;
			} else if ($beda > 0.01) {
				$tambah[$s] = $beda;
			}
		}
		foreach ($kurang as $dari => $ha) {
			foreach ($tambah as $ke => $sisa) {
				$n = round(min($ha, $sisa), 2);
				if ($n > 0) {
					$hasil[] = array('divisi' => substr($induk, 0, 6), 'blok' => substr($induk, 6), 'lama' => $dari, 'baru' => $ke, 'ha' => $n, 'porsi' => min(1, $n / $x[0][$dari]), 'sub' => $sub[$induk . '|' . $dari]);
					$ha -= $n;
					$tambah[$ke] -= $n;
				}
			}
		}
	}
	return $hasil;
}

# status blok sekarang menurut Setup Blok
function uxl_fase_setup($unit)
{
	$hasil = array();
	foreach (uxl_ambil("select a.kodeorg, a.statusblok, a.luasareaproduktif from setup_blok a where left(a.kodeorg,4)=? and length(a.kodeorg)=10 and a.statusblok in ('TM','TBM')", array($unit)) as $bar) {
		$hasil[$bar['kodeorg']] = array('status' => $bar['statusblok'], 'ha' => (float)$bar['luasareaproduktif'], 'lc' => 0);
	}
	return $hasil;
}

# biaya kegiatan tersimpan satu unit: [fase, kode, akun, blok, rp]. Bibit berfase BIBIT.
function uxl_fase_tersimpan($tahun, $unit)
{
	$hasil = array();
	foreach (uxl_ambil("select a.kodeorg, substring_index(a.keterangan,'|',1) as ket, a.kegiatan, " . rrt_req_sql('a') . " as req, max(a.noakun) as noakun, sum(a.rupiah) as rp from bgt_budget a
		where a.tahunbudget=? and left(a.kodeorg,4)=? and a.keterangan2=? and a.pta='BGT' and a.tipebudget<>'TRK' and a.kodebudget<>'UMUM' group by 1, 2, 3, 4", array($tahun, $unit, UXL_TANDA)) as $bar) {
		$fase = substr($bar['ket'], strlen('Upload Excel '));
		$hasil[] = array('fase' => strpos($fase, 'Kebutuhan Bibit') !== false ? 'BIBIT' : $fase, 'kode' => $bar['req'] != '' ? $bar['req'] : (string)$bar['kegiatan'], 'akun' => $bar['noakun'], 'blok' => $bar['kodeorg'], 'rp' => (float)$bar['rp']);
	}
	return $hasil;
}

# fase biaya => status blok yang seharusnya. Panen dan rawat TM sama-sama di blok TM.
function uxl_fase_status()
{
	return array('PNN' => 'TM', 'TM' => 'TM', 'TBM' => 'TBM', 'LC-TB' => 'TB', 'BIBIT' => 'TB');
}

# isi tiap blok yang pindah dengan biaya fase lamanya: 'biaya' => ['fase|kode' => rp]
function uxl_fase_biaya($pindah, $tersimpan)
{
	$status = uxl_fase_status();
	$perblok = array();
	foreach ($tersimpan as $x) {
		$perblok[$x['blok']][] = $x;
	}
	foreach ($pindah as $i => $p) {
		$pindah[$i]['biaya'] = array();
		foreach ($p['sub'] as $kode) {
			foreach (isset($perblok[$kode]) ? $perblok[$kode] : array() as $x) {
				if (isset($status[$x['fase']]) and $status[$x['fase']] == $p['lama'] and $x['rp'] > 0) {
					uxl_tambah($pindah[$i]['biaya'], $x['fase'] . '|' . $x['kode'], round($x['rp'] * $p['porsi'], 2));
				}
			}
		}
	}
	return $pindah;
}

# biaya semua blok yang pindah dijumlahkan per kegiatan
function uxl_fase_jumlah($pindah)
{
	$biaya = array();
	foreach ($pindah as $p) {
		foreach ($p['biaya'] as $k => $rp) {
			if (!isset($biaya[$k])) {
				$biaya[$k] = array('rp' => 0, 'ke' => $p['baru'], 'sebab' => array());
			}
			$biaya[$k]['rp'] += $rp;
			$biaya[$k]['sebab'][] = $p['blok'] . ' ' . uxl_fase_nama($p['lama']) . ' ke ' . uxl_fase_nama($p['baru']);
		}
	}
	return $biaya;
}

# total dan akun per 'fase|kode'
function uxl_fase_total($tersimpan)
{
	$total = $akun = array();
	foreach ($tersimpan as $x) {
		$k = $x['fase'] . '|' . $x['kode'];
		uxl_tambah($total, $k, $x['rp']);
		$akun[$k] = $x['akun'];
	}
	return array($total, $akun);
}

# blok yang dikembalikan ke status sebelum perubahan terakhirnya: biayanya kembali ke tempat semula, jadi tidak ada yang tertinggal
function uxl_fase_balik($pindah, $catatan)
{
	$ada = array();
	foreach ($catatan as $p) {
		$ada[$p['divisi'] . $p['blok'] . '|' . $p['baru'] . '|' . $p['lama']] = 1;
	}
	foreach ($pindah as $i => $p) {
		if (isset($ada[$p['divisi'] . $p['blok'] . '|' . $p['lama'] . '|' . $p['baru']])) {
			$pindah[$i]['biaya'] = array();
			$pindah[$i]['balik'] = 1;
		}
	}
	return $pindah;
}

# bentuk ringkas untuk disimpan di riwayat
function uxl_fase_catatan($pindah)
{
	$hasil = array();
	foreach ($pindah as $p) {
		unset($p['sub'], $p['porsi'], $p['id'], $p['balik']);
		$hasil[] = $p;
	}
	return $hasil;
}

# riwayat Areal waktu Excel di-upload dengan status blok yang berubah. Waktunya waktu upload, supaya tidak dihitung sebagai editan di sistem.
function uxl_fase_catat_upload($tahun, $unit, $pindah, $lama, $ctx)
{
	$pindah = array_values(array_filter($pindah, function ($p) {
		return !isset($p['balik']);
	}));
	if (count($pindah) == 0 or !uxl_areal_ada_log()) {
		return;
	}
	$baru = array();
	foreach ($ctx['blok'] as $kode => $b) {
		if (substr($kode, 0, 4) == $unit and $b['status'] != 'BBT') {
			$baru[$kode] = $b;
		}
	}
	$ha = $isi = array();
	foreach (array($lama, $baru) as $i => $daftar) {
		$ha[$i] = 0;
		$isi[$i] = array('areal' => array());
		foreach (uxl_areal_ringkas($daftar) as $f => $x) {
			$ha[$i] += $x['ha'];
			$isi[$i]['areal']['Ha ' . $f] = round($x['ha'], 2);
		}
	}
	$rencana = uxl_areal_rencana_ctx($ctx, $unit);
	$waktu = uxl_ubah_waktu($tahun, $unit);
	uxl_query("insert into bgt_upload_log (tahunbudget,kodeunit,bagian,aksi,fase,kode,nama,rplama,rpbaru,isilama,isibaru,alasan,updateby,waktu) values (" . uxl_tanya(14) . ")", array(
		$tahun, $unit, 'AREAL', 'UBAH', '', $waktu, 'Areal (Ha, kolom Rp berisi total Ha)', uxl_angka_db($ha[0]), uxl_angka_db($ha[1]), json_encode($isi[0]),
		json_encode($isi[1] + array('pindah' => uxl_fase_catatan($pindah)) + (count($rencana) > 0 ? array('rencana' => $rencana) : array())), 'Upload Excel, status blok berubah', $_SESSION['standard']['userid'], $waktu
	));
}

/*
 * Keadaan satu unit sekarang: array(blok yang statusnya berubah, biaya yang masih di fase lama, blok yang ganti status dibanding Setup Blok).
 * Satu kegiatan dianggap beres begitu diubah, dipindah, atau dihapus sesudah status bloknya berubah.
 */
function uxl_fase_lama($tahun, $unit)
{
	$blok = $sentuh = array();
	if (uxl_areal_ada_log()) {
		try {
			$waktu = uxl_ubah_waktu($tahun, $unit);
		} catch (UxlException $e) {
			$waktu = '';
		}
		foreach ($waktu == '' ? array() : uxl_ambil("select id, bagian, fase, kode, if(bagian='AREAL',isibaru,'') as isibaru from bgt_upload_log where tahunbudget=? and kodeunit=? and bagian in ('AREAL','KEGIATAN') and waktu>=? order by id", array($tahun, $unit, $waktu)) as $bar) {
			if ($bar['bagian'] == 'KEGIATAN') {
				$sentuh[$bar['fase'] . '|' . $bar['kode']] = $bar['id'];
				continue;
			}
			$isi = json_decode((string)$bar['isibaru'], true);
			foreach ((isset($isi['pindah']) and is_array($isi['pindah'])) ? $isi['pindah'] : array() as $p) {
				# dikembalikan ke status semula: catatan sebelumnya gugur
				$balik = $p['divisi'] . $p['blok'] . '|' . $p['baru'] . '|' . $p['lama'];
				if (isset($blok[$balik])) {
					unset($blok[$balik]);
					continue;
				}
				$p['id'] = $bar['id'];
				$blok[$p['divisi'] . $p['blok'] . '|' . $p['lama'] . '|' . $p['baru']] = $p;
			}
		}
	}

	$tersimpan = uxl_fase_tersimpan($tahun, $unit);
	list($total, $akun) = uxl_fase_total($tersimpan);
	$status = uxl_fase_status();
	$areal = uxl_areal_milik($tahun, $unit);
	$punya = $salah = array();
	foreach ($areal as $b) {
		if (($b['status'] == 'TB' ? $b['lc'] : $b['ha']) > 0) {
			$punya[$b['status']] = 1;
		}
	}
	foreach (count($areal) > 0 ? $tersimpan : array() as $x) {
		if (!isset($status[$x['fase']]) or $x['rp'] <= 0) {
			continue;
		}
		$k = $x['fase'] . '|' . $x['kode'];
		$s = $status[$x['fase']];
		if (!isset($punya[$s])) {
			# di RAT, biaya TBM unit yang belum punya blok TBM dihitung untuk rencana TB-nya
			if ($s != 'TBM' or !isset($punya['TB'])) {
				uxl_tambah($salah, $k . '|Areal tidak punya luas ' . uxl_fase_nama($s), $x['rp']);
			}
		} else if (strlen($x['blok']) == 10 and isset($areal[$x['blok']]) and $areal[$x['blok']]['status'] != $s) {
			uxl_tambah($salah, $k . '|Menempel di blok ' . uxl_fase_nama($areal[$x['blok']]['status']), $x['rp']);
		}
	}

	# yang sudah dibereskan sesudah status bloknya berubah tidak ditampilkan lagi
	foreach ($blok as $b => $p) {
		foreach ($p['biaya'] as $k => $rp) {
			if (!isset($total[$k]) or $total[$k] <= 0 or (isset($sentuh[$k]) and $sentuh[$k] > $p['id'])) {
				unset($blok[$b]['biaya'][$k]);
			}
		}
	}
	$biaya = uxl_fase_jumlah($blok);
	foreach ($salah as $k => $rp) {
		list($fase, $kode, $sebab) = explode('|', $k, 3);
		if (!isset($biaya[$fase . '|' . $kode])) {
			$biaya[$fase . '|' . $kode] = array('rp' => $rp, 'ke' => '', 'sebab' => array($sebab));
		}
	}
	$setup = uxl_fase_setup($unit);
	return array(array_values($blok), uxl_fase_baris($biaya, $total, $akun), uxl_fase_banding($setup, array_intersect_key($areal, $setup)));
}

# lengkapi nama kegiatan dan total fasenya, urut fase lalu rupiah terbesar
function uxl_fase_baris($biaya, $total, $akun)
{
	$kode = $nama = array();
	foreach ($biaya as $k => $x) {
		list(, $kg) = explode('|', $k, 2);
		$kode[$kg] = (string)$kg;
	}
	foreach (array_chunk(array_values($kode), 300) as $potong) {
		foreach (uxl_ambil("select kodekegiatan, max(namakegiatan) as nama from setup_kegiatan where kodekegiatan in (" . uxl_tanya(count($potong)) . ") group by kodekegiatan", $potong) as $bar) {
			$nama[$bar['kodekegiatan']] = trim(uxl_utf($bar['nama']));
		}
	}
	$urut = array_flip(array_keys(uxl_fase_status()));
	$hasil = array();
	foreach ($biaya as $k => $x) {
		list($fase, $kg) = explode('|', $k, 2);
		$semua = max(isset($total[$k]) ? $total[$k] : 0, 0.01);
		$hasil[] = array('fase' => $fase, 'kode' => (string)$kg, 'nama' => isset($nama[$kg]) ? $nama[$kg] : (rrt_req_kode($kg) ? '[BARU] kegiatan pengajuan baru' : ''), 'akun' => isset($akun[$k]) ? $akun[$k] : '', 'rp' => min($x['rp'], $semua), 'total' => $semua, 'ke' => $x['ke'], 'sebab' => array_values(array_unique($x['sebab'])));
	}
	usort($hasil, function ($a, $b) use ($urut) {
		return $a['fase'] != $b['fase'] ? $urut[$a['fase']] - $urut[$b['fase']] : ($a['rp'] < $b['rp'] ? 1 : ($a['rp'] > $b['rp'] ? -1 : 0));
	});
	return $hasil;
}

/*
 * Status blok di file upload dibanding Areal yang tersimpan. Biaya yang disebut adalah kegiatan fase lama yang totalnya di file masih sama
 * dengan yang tersimpan, jadi filenya belum disesuaikan.
 * Hasil per unit: array(blok yang berubah, baris biaya, blok yang ganti status dibanding Setup Blok, Areal tersimpan)
 */
function uxl_fase_upload($ctx)
{
	$file = array();
	foreach ($ctx['kelompok'] as $kunci => $daftar) {
		list($kg) = explode('|', $kunci);
		foreach ($daftar as $d) {
			$fase = (isset($d['label']) and $d['label'] == 'Kebutuhan Bibit') ? 'BIBIT' : $d['fase'];
			uxl_tambah($file, $d['unit'] . '|' . $fase . '|' . $kg, $d['rp']);
		}
	}
	$hasil = array();
	foreach (array_keys($ctx['unit']) as $u) {
		$baru = array();
		foreach ($ctx['blok'] as $kode => $b) {
			if (substr($kode, 0, 4) == $u and $b['status'] != 'BBT') {
				$baru[$kode] = $b;
			}
		}
		if (count($baru) == 0) {
			continue;
		}
		$lama = uxl_areal_milik($ctx['thn'], $u);
		$pindah = count($lama) > 0 ? uxl_fase_banding($lama, $baru) : array();
		# yang belum dibereskan dari perubahan sebelumnya ikut terbawa, kecuali di file ini status bloknya dikembalikan
		$bawaan = array();
		$catatan = count($lama) > 0 ? uxl_fase_lama($ctx['thn'], $u)[0] : array();
		foreach ($catatan as $p) {
			if (count($p['biaya']) > 0) {
				$bawaan[$p['divisi'] . $p['blok'] . '|' . $p['lama'] . '|' . $p['baru']] = $p;
			}
		}
		foreach ($pindah as $p) {
			unset($bawaan[$p['divisi'] . $p['blok'] . '|' . $p['baru'] . '|' . $p['lama']], $bawaan[$p['divisi'] . $p['blok'] . '|' . $p['lama'] . '|' . $p['baru']]);
		}
		$total = $akun = array();
		if (count($pindah) + count($bawaan) > 0) {
			$tersimpan = uxl_fase_tersimpan($ctx['thn'], $u);
			list($total, $akun) = uxl_fase_total($tersimpan);
			$pindah = array_merge(uxl_fase_balik(uxl_fase_biaya($pindah, $tersimpan), $catatan), array_values($bawaan));
			foreach ($pindah as $i => $p) {
				foreach ($p['biaya'] as $k => $rp) {
					if (!isset($file[$u . '|' . $k]) or abs($file[$u . '|' . $k] - $total[$k]) > 5) {
						unset($pindah[$i]['biaya'][$k]);
					}
				}
				if (isset($p['id']) and count($pindah[$i]['biaya']) == 0) {
					unset($pindah[$i]);
				}
			}
			$pindah = array_values($pindah);
		}
		$setup = uxl_fase_setup($u);
		$hasil[$u] = array($pindah, uxl_fase_baris(uxl_fase_jumlah($pindah), $total, $akun), uxl_fase_banding($setup, array_intersect_key($baru, $setup)), $lama);
	}
	return $hasil;
}

/* =====================================================================================
 * TAMPILAN
 * ===================================================================================== */
function uxl_fase_tabel($kolom, $isi)
{
	$h = "<div style='overflow:auto;max-height:320px;'><table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader>";
	foreach ($kolom as $j) {
		$h .= '<th align=center>' . $j . '</th>';
	}
	return $h . '</tr></thead><tbody>' . $isi . '</tbody></table></div>';
}

function uxl_fase_tabel_blok($blok)
{
	$isi = '';
	$ha = $rp = 0;
	$biaya = isset($blok[0]['biaya']);
	foreach ($blok as $p) {
		$isi .= '<tr class=rowcontent><td>' . uxl_h($p['divisi']) . '</td><td>' . uxl_h($p['blok']) . '</td><td align=center>' . uxl_fase_nama($p['lama']) . '</td><td align=center><b>' . uxl_fase_nama($p['baru']) . '</b></td><td align=right>' . uxl_n($p['ha'], 2) . '</td>'
			. ($biaya ? '<td align=right nowrap>' . uxl_n(array_sum($p['biaya'])) . '</td>' : '') . '</tr>';
		$ha += $p['ha'];
		$rp += $biaya ? array_sum($p['biaya']) : 0;
	}
	$isi .= "<tr class=rowcontent style='font-weight:bold;'><td colspan=4>Total " . count($blok) . ' blok</td><td align=right>' . uxl_n($ha, 2) . '</td>' . ($biaya ? '<td align=right nowrap>' . uxl_n($rp) . '</td>' : '') . '</tr>';
	return uxl_fase_tabel(array_merge(array('Divisi', 'Blok', 'Status Lama', 'Status Baru', 'Ha'), $biaya ? array('Biaya di Fase Lama (Rp)') : array()), $isi);
}

# $aksi: tampilkan ikon Ubah dan Hapus
function uxl_fase_tabel_biaya($baris, $aksi)
{
	$isi = '';
	$jml = 0;
	$gaya = " class=resicon style='width:14px;height:14px;vertical-align:middle;margin:0 3px;'";
	foreach ($baris as $x) {
		$jml += $x['rp'];
		$isi .= '<tr class=rowcontent>';
		if ($aksi and ($x['fase'] == 'BIBIT' or !preg_match('/^[A-Za-z0-9_\-]{1,25}$/D', $x['kode']))) {
			$isi .= "<td align=center title='Bibit diubah lewat sheet Kebutuhan_Bibit di Excel'>-</td>";
		} else if ($aksi) {
			$arg = "'KEGIATAN','" . $x['kode'] . "'";
			$persen = max(0.0001, round($x['rp'] / $x['total'] * 100, 4));
			$isi .= '<td align=center nowrap><img src=images/application/application_edit.png' . $gaya . " title='Ubah atau pindahkan ke kegiatan fase baru' onclick=\"ubahBaris(" . $arg . ",'UBAH','" . $x['fase'] . "'," . $persen . ",'" . $x['ke'] . "')\">"
				. '<img src=images/application/application_delete.png' . $gaya . " title='Hapus kegiatan ini dari fase " . $x['fase'] . "' onclick=\"hapusBaris(" . $arg . ",'" . $x['fase'] . "')\"></td>";
		}
		$sebab = $x['sebab'];
		$isi .= '<td align=center>' . ($x['fase'] == 'BIBIT' ? 'Bibit' : uxl_h($x['fase'])) . '</td><td>' . uxl_h($x['kode']) . '</td><td>' . uxl_h($x['nama']) . '</td><td>' . uxl_h($x['akun']) . '</td><td align=right nowrap>' . uxl_n($x['rp']) . '</td><td align=right nowrap>' . uxl_n($x['total'])
			. "</td><td title='" . uxl_h(implode(', ', $sebab)) . "'>" . uxl_h(implode(', ', array_slice($sebab, 0, 3))) . (count($sebab) > 3 ? ' dan ' . (count($sebab) - 3) . ' lainnya' : '') . '</td></tr>';
	}
	$isi .= "<tr class=rowcontent style='font-weight:bold;'><td colspan=" . ($aksi ? 5 : 4) . '>Total ' . count($baris) . ' kegiatan</td><td align=right nowrap>' . uxl_n($jml) . '</td><td></td><td></td></tr>';
	return uxl_fase_tabel(array_merge($aksi ? array('Aksi') : array(), array('Fase Lama', 'Kode', 'Kegiatan', 'Akun', 'Biaya di Fase Lama (Rp)', 'Total Kegiatan (Rp)', 'Sebab')), $isi);
}

function uxl_fase_tabel_setup($setup, $thn)
{
	if (count($setup) == 0) {
		return '';
	}
	return "<details style='margin:6px 0;'><summary style='cursor:pointer;'>" . count($setup) . ' blok ganti status dibanding Setup Blok sekarang. Biaya ' . $thn . ' sudah dibagi menurut status barunya.</summary>' . uxl_fase_tabel_blok($setup) . '</details>';
}

# bagian atas jendela Periksa dan Simpan Areal
function uxl_fase_html_areal($pindah, $total)
{
	if (count($pindah) == 0) {
		return '';
	}
	$baris = uxl_fase_baris(uxl_fase_jumlah($pindah), $total[0], $total[1]);
	return "<div style='margin:0 0 10px;padding:8px;border:1px solid #E59866;background-color:#FEF5E7;'><b>Status " . count($pindah) . ' blok berubah.</b> '
		. (count($baris) > 0 ? 'Biaya Rp ' . uxl_n(array_sum(array_column($baris, 'rp'))) . ' yang dianggarkan untuk blok itu masih di fase lama dan tidak dipindah otomatis. Sesudah disimpan, bereskan di tab Informasi, bagian Biaya di Fase Lama.' : 'Tidak ada biaya di fase lamanya.')
		. "<div style='margin-top:6px;'>" . uxl_fase_tabel_blok($pindah) . '</div>' . (count($baris) > 0 ? "<div style='margin-top:6px;'>" . uxl_fase_tabel_biaya($baris, false) . '</div>' : '') . '</div>';
}

# bagian di Preview upload
function uxl_fase_html_upload($data, $thn)
{
	$h = '';
	foreach ($data as $u => $x) {
		list($pindah, $baris, $setup) = $x;
		if (count($pindah) + count($setup) == 0) {
			continue;
		}
		$h .= "<div style='margin:6px 0;'><b>Unit " . uxl_h($u) . '</b>';
		if (count($pindah) > 0) {
			$h .= ': status ' . count($pindah) . ' blok berubah di Areal ' . $thn . '.' . uxl_fase_tabel_blok($pindah);
			if (count($baris) > 0) {
				$h .= "<div style='padding:6px;margin:6px 0;background-color:#FCF3CF;color:#7D6608;'>" . count($baris) . ' kegiatan masih di fase lama dan nilainya di file belum berubah. Sesuaikan di Excel, atau simpan dulu lalu bereskan di tab Informasi.</div>' . uxl_fase_tabel_biaya($baris, false);
			}
		}
		$h .= uxl_fase_tabel_setup($setup, $thn) . '</div>';
	}
	return $h == '' ? '' : "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Perubahan Status Blok</b></legend>" . $h . '</fieldset>';
}

# bagian tetap di tab Informasi
function uxl_fase_html_info($data, $thn, $ubah)
{
	list($blok, $baris, $setup) = $data;
	$h = "<fieldset style='margin:8px 0;min-width:0;'><legend><b>Biaya di Fase Lama</b></legend>";
	if (count($baris) == 0) {
		$h .= 'Tidak ada. Semua biaya kegiatan sudah sesuai dengan status bloknya di Areal ' . $thn . '.';
	} else {
		$h .= "<div style='padding:6px;margin:0 0 8px;background-color:#FCF3CF;color:#7D6608;'>" . count($baris) . ' kegiatan masih di fase lama. Biayanya tidak dipindah otomatis.'
			. ($ubah ? ' Klik ikon Ubah untuk memindahkannya ke kegiatan fase baru atau mengubah nilainya, atau ikon Hapus. Baris hilang dari daftar ini sesudah dibereskan.' : ' Budget sudah ditutup, jadi tidak bisa diubah.') . '</div>' . uxl_fase_tabel_biaya($baris, $ubah);
	}
	if (count($blok) > 0) {
		$h .= "<div style='margin:8px 0 4px;'><b>Blok yang statusnya berubah</b></div>" . uxl_fase_tabel_blok($blok);
	}
	return $h . uxl_fase_tabel_setup($setup, $thn) . '</fieldset>';
}

/* =====================================================================================
 * PINDAHKAN SEBAGIAN ATAU SELURUH KEGIATAN KE KEGIATAN FASE LAIN
 * ===================================================================================== */
# persen yang dipindah dari form, 0 bila bukan memindah
function uxl_pindah_persen($p)
{
	$x = checkPostGet('pindah', '');
	if ($x === '' or $p['bagian'] != 'KEGIATAN' or $p['aksi'] != 'UBAH') {
		return 0;
	}
	if (!is_string($x) or !is_numeric($x) or $x <= 0 or $x > 100) {
		throw new UxlException('Bagian yang dipindah harus lebih dari 0 sampai 100 persen.');
	}
	return (float)$x;
}

# isi kegiatan dikalikan $kali. Harga, rotasi, dan % per bulan tetap.
function uxl_pindah_skala($x, $kali)
{
	$kalikan = function ($daftar, $desimal) use ($kali) {
		return array_map(function ($n) use ($kali, $desimal) {
			return round($n * $kali, $desimal);
		}, $daftar);
	};
	$x['tk'] = round($x['tk'] * $kali, 2);
	$x['kontrak'] = round($x['kontrak'] * $kali, 2);
	$adabulan = array_sum($x['bulanfisik']) > 0;
	$x['bulanfisik'] = $kalikan($x['bulanfisik'], 5);
	$x['fisik'] = $adabulan ? round(array_sum($x['bulanfisik']), 5) : round($x['fisik'] * $kali, 5);
	foreach ($x['material'] as $i => $m) {
		$x['material'][$i]['jumlah'] = round($m['jumlah'] * $kali, 5);
		if ($m['bulan'] !== null) {
			$x['material'][$i]['bulan'] = $kalikan($m['bulan'], 5);
		}
	}
	foreach ($x['vra'] as $i => $v) {
		$x['vra'][$i]['hm'] = round($v['hm'] * $kali, 5);
	}
	$x['rp'] = $kalikan($x['rp'], 2);
	return $x;
}

# isi tersimpan => bentuk isian form (sebaran ditulis persen, bukan pecahan)
function uxl_pindah_isian($x)
{
	if ($x['persen'] !== null and array_sum($x['persen']) < 2) {
		$x['persen'] = array_map(function ($n) {
			return $n * 100;
		}, array_values($x['persen']));
	}
	return $x;
}

# bobot 12 bulan satu isian: % dulu, lalu Fisik, lalu rata. Jumlahnya 1.
function uxl_pindah_pola($x)
{
	foreach (array($x['persen'], $x['bulanfisik']) as $b) {
		if ($b !== null and array_sum($b) > 0) {
			$jml = array_sum($b);
			return array_map(function ($n) use ($jml) {
				return $n / $jml;
			}, array_values($b));
		}
	}
	return array_fill(0, 12, 1 / 12);
}

# kegiatan tujuan sudah ada ($a): isian yang dipindah ($b, perkiraan rupiah $rpb) ditambahkan ke sana
function uxl_pindah_gabung($a, $b, $rpb)
{
	$a = uxl_pindah_isian($a);
	$jumlahkan = function ($x, $y, $desimal = 5) {
		$h = array();
		for ($i = 0; $i < 12; $i++) {
			$h[] = round($x[$i] + $y[$i], $desimal);
		}
		return $h;
	};
	$kali = function ($pola, $n) {
		return array_map(function ($x) use ($n) {
			return $x * $n;
		}, $pola);
	};
	$pa = uxl_pindah_pola($a);
	$pb = uxl_pindah_pola($b);
	$h = $a;
	unset($h['rp']);
	$h['tk'] = round($a['tk'] + $b['tk'], 2);
	$h['kontrak'] = round($a['kontrak'] + $b['kontrak'], 2);
	$h['bulanfisik'] = $jumlahkan(array_sum($a['bulanfisik']) > 0 ? $a['bulanfisik'] : $kali($pa, $a['fisik']), array_sum($b['bulanfisik']) > 0 ? $b['bulanfisik'] : $kali($pb, $b['fisik']));
	$h['fisik'] = round(array_sum($h['bulanfisik']), 5);
	# sebaran rupiah digabung menurut besarnya
	$rpa = array_sum($a['rp']);
	if ($rpa + $rpb > 0) {
		$h['persen'] = $jumlahkan($kali($pa, 100 * $rpa / ($rpa + $rpb)), $kali($pb, 100 * $rpb / ($rpa + $rpb)), 8);
	}
	foreach ($b['material'] as $m) {
		$ketemu = null;
		foreach ($h['material'] as $i => $x) {
			if ($m['barang'] != '' and $x['barang'] == $m['barang']) {
				$ketemu = $i;
			}
		}
		if ($ketemu === null) {
			# barangnya belum ada di kegiatan tujuan: diberi jadwal sendiri supaya sebaran asalnya tetap
			$m['bulan'] = $m['bulan'] !== null ? $m['bulan'] : $kali($pb, $m['jumlah']);
			$h['material'][] = $m;
			continue;
		}
		$x = $h['material'][$ketemu];
		$jml = $x['jumlah'] + $m['jumlah'];
		$x['bulan'] = $jumlahkan($x['bulan'] !== null ? $x['bulan'] : $kali($pa, $x['jumlah']), $m['bulan'] !== null ? $m['bulan'] : $kali($pb, $m['jumlah']));
		$x['harga'] = abs($x['harga'] - $m['harga']) < 0.005 ? $x['harga'] : ($x['jumlah'] * $x['harga'] + $m['jumlah'] * $m['harga']) / $jml;
		$x['jumlah'] = round($jml, 5);
		$h['material'][$ketemu] = $x;
	}
	foreach ($b['vra'] as $v) {
		$ketemu = false;
		foreach ($h['vra'] as $i => $x) {
			if ($x['jenis'] == $v['jenis'] and $x['vhc'] == $v['vhc'] and $x['lokasi'] == $v['lokasi']) {
				$h['vra'][$i]['hm'] = round($x['hm'] + $v['hm'], 5);
				$ketemu = true;
			}
		}
		if (!$ketemu) {
			$h['vra'][] = $v;
		}
	}
	return $h;
}

/*
 * Susun pekerjaan uxl_ubah_jalan() untuk memindah: baris asal tinggal sisanya (atau dihapus), baris tujuan ditambah isian form.
 * Hasil: array(daftar [parameter, isi lama, isi baru, data tersimpan, aksi], keterangan)
 */
function uxl_pindah_kerja($p, $isian, $persen)
{
	uxl_ubah_fase_ada($p);
	$h = $hq = null;
	$lama = uxl_ubah_buka($p, $h);
	if ($lama === null) {
		throw new UxlException('Baris ini sudah tidak ada. Muat ulang Rincian unit.');
	}
	if ($isian['kegiatan'] == '' or rrt_req_kode($isian['kegiatan'])) {
		throw new UxlException('Pilih dulu kegiatan tujuannya.');
	}
	if ($isian['kegiatan'] === $p['kode'] and $isian['fase'] == $p['fase']) {
		throw new UxlException('Kegiatan tujuan sama dengan kegiatan asalnya.');
	}
	$q = array_merge($p, array('kode' => $isian['kegiatan'], 'fase' => $isian['fase']));
	uxl_ubah_fase_ada($q);
	$ada = uxl_ubah_buka($q, $hq);
	# kelompok kegiatan tujuan harus sama dengan fasenya, kecuali kegiatan itu memang sudah tersimpan di fase itu
	if ($ada === null) {
		$m = uxl_ambil("select max(kelompok) as kelompok from setup_kegiatan where kodekegiatan=?", array($q['kode']));
		$kelompok = $q['fase'] == 'LC-TB' ? 'TB' : $q['fase'];
		if (!isset($m[0]) or trim((string)$m[0]['kelompok']) != $kelompok) {
			throw new UxlException('Kegiatan ' . $q['kode'] . ' bukan kegiatan fase ' . $q['fase'] . '. Pilih kegiatan dari daftar fase itu.');
		}
	}
	$bagian = uxl_pindah_skala($lama, $persen / 100);
	$sisa = $persen < 100 ? uxl_pindah_isian(uxl_pindah_skala($lama, 1 - $persen / 100)) : null;
	$teks = rtrim(rtrim(number_format($persen, 2), '0'), '.') . '% ' . $p['kode'] . ' (' . $p['fase'] . ') dipindah ke ' . $q['kode'] . ' (' . $q['fase'] . ')';
	return array(array(
		array($p, $lama, $sisa, $h, $sisa === null ? 'HAPUS' : 'UBAH'),
		array($q, $ada, $ada === null ? $isian : uxl_pindah_gabung($ada, $isian, array_sum($bagian['rp'])), $hq, $ada === null ? 'TAMBAH' : 'UBAH')
	), $teks . ($ada === null ? '' : ', ditambahkan ke nilai yang sudah ada di sana'));
}
