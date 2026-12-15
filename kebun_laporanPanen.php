<?php
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');

// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);
            
$jenis = checkPostGet('jenis', '');
$pt = checkPostGet('pt', '');
$gudang = checkPostGet('gudang', '');
$afdeling = checkPostGet('afdeling', '');
$intiplasma = checkPostGet('intiplasma', '');
$tgl1 = checkPostGet('tgl1', '');
$tgl2 = checkPostGet('tgl2', '');


$namaOrg=makeOption($dbname,'organisasi','kodeorganisasi,namaorganisasi');
$namakar=makeOption($dbname,'datakaryawan','karyawanid,namakaryawan');
$nikkar=makeOption($dbname,'datakaryawan','karyawanid,nik');
$namaOrgindukblok=makeOption($dbname,'organisasi','indukblok,namaindukblok');

#=========== Ambil KG WB ==============#
$whwb='';
if($gudang!=''){
	$whwb.=" and kodeorg='".$gudang."'";
} else {
	$whwb.=" and kodeorg IN (".getOrgDetail(24).")";
}
if($afdeling!=''){
	$whwb.=" and divisi='".$afdeling."'";
} else {
	$whwb.=" and divisi IN (".getOrgDetail(26).")";
}
if($intiplasma!=''){
	$whwb.=" and intiplasma='".$intiplasma."'";
}
$kgwb=0;
$str="select sum(kgwb) as kgwb from ".$dbname.".kebun_spb_vw where tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$whwb."";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	$kgwb+=(float)$bar['kgwb'];
}


#=========== End Ambil KG WB ==============#

if($gudang==''){
	$where2='';
	if($afdeling!=''){
		$where2 = " and substr(a.kodeorg,1,6) = '".$afdeling."'";
	} else {
		$where2 = " and substr(a.kodeorg,1,6) IN (".getOrgDetail(26).")";
	}
	// $str="select a.tanggal,a.tahuntanam,a.unit,a.kodeorg,a.tph,sum(a.hasilkerja) as jjg,sum(jjgbuahbesar) as jjgbuahbesar,sum(jjgbuahkecil) as jjgbuahkecil,a.karyawanid,a.sesi,
	// 	sum(a.hasilkerjakg) as berat,sum(a.upahkerja) as upah,
	// 	sum(a.upahpenalty) as upahpenalty, sum(a.premibasis) as premibasis,
	// 	sum(a.upahpremi) + sum(a.upahpremilebihbasis) as premi,sum(a.rupiahpenalty) as penalty,count(a.karyawanid) as jumlahhk
	// 	,sum(hkpanenperhari) as hkpanenperhari
	// 	from ".$dbname.".kebun_prestasi_vs_hk a
		// left join ".$dbname.".organisasi c on substr(a.kodeorg,1,4)=c.kodeorganisasi 
		// where c.induk = '".$pt."' and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where2."
		// group by a.tanggal,a.kodeorg,a.tph,a.karyawanid,a.karyawanid,a.sesi";

	$str = "
		WITH data_panen AS (
			SELECT 
				a.tanggal,
				a.kodeorg,
				a.karyawanid,
				GROUP_CONCAT(DISTINCT a.tph ORDER BY a.tph SEPARATOR ',') AS tph,
				GROUP_CONCAT(DISTINCT a.sesi ORDER BY a.sesi SEPARATOR ',') AS sesi,
				SUM(a.jjgbuahbesar) AS jjgbuahbesar,
				SUM(a.jjgbuahkecil) AS jjgbuahkecil
			FROM ".$dbname.".kebun_prestasi_vs_hk a
			LEFT JOIN ".$dbname.".organisasi c on a.unit=c.kodeorganisasi 
			WHERE c.induk = '".$pt."' and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where2."
			AND a.noreferensi NOT LIKE '%PNN02%'
			GROUP BY a.tanggal, a.kodeorg, a.karyawanid
		),

		data_upah AS (
			SELECT 
				a.tanggal,
				a.kodeorg,
				a.karyawanid,
				SUM(a.hasilkerja) AS jjg,
				SUM(a.hasilkerjakg) AS berat,
				SUM(a.upahkerja) AS upah,
				SUM(a.upahpenalty) AS upahpenalty,
				SUM(a.premibasis) AS premibasis,
				SUM(a.upahpremi) + SUM(a.upahpremilebihbasis) AS premi,
				SUM(a.rupiahpenalty) AS penalty,
				COUNT(a.karyawanid) AS jumlahhk,
				SUM(a.hkpanenperhari) AS hkpanenperhari
			FROM ".$dbname.".kebun_prestasi_vs_hk a
			LEFT JOIN ".$dbname.".organisasi c on substr(a.kodeorg,1,4)=c.kodeorganisasi 
			WHERE c.induk = '".$pt."' and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where2."
			AND a.noreferensi LIKE '%PNN02%'
			GROUP BY a.tanggal, a.kodeorg, a.karyawanid
		)

		SELECT 
			COALESCE(p.tanggal, u.tanggal) AS tanggal,
			COALESCE(p.kodeorg, u.kodeorg) AS kodeorg,
			COALESCE(p.karyawanid, u.karyawanid) AS karyawanid,
			COALESCE(p.tph, '-') AS tph,
			COALESCE(p.sesi, '-') AS sesi,
			COALESCE(u.jjg, 0) AS jjg,
			COALESCE(p.jjgbuahbesar, 0) AS jjgbuahbesar,
			COALESCE(p.jjgbuahkecil, 0) AS jjgbuahkecil,
			COALESCE(u.berat, 0) AS berat,
			COALESCE(u.upah, 0) AS upah,
			COALESCE(u.upahpenalty, 0) AS upahpenalty,
			COALESCE(u.premibasis, 0) AS premibasis,
			COALESCE(u.premi, 0) AS premi,
			COALESCE(u.penalty, 0) AS penalty,
			COALESCE(u.jumlahhk, 0) AS jumlahhk,
			COALESCE(u.hkpanenperhari, 0) AS hkpanenperhari
		FROM data_panen p
		LEFT JOIN data_upah u
			ON p.tanggal = u.tanggal
			AND p.kodeorg = u.kodeorg
			AND p.karyawanid = u.karyawanid

		UNION ALL

		SELECT 
			COALESCE(p.tanggal, u.tanggal) AS tanggal,
			COALESCE(p.kodeorg, u.kodeorg) AS kodeorg,
			COALESCE(p.karyawanid, u.karyawanid) AS karyawanid,
			COALESCE(p.tph, '-') AS tph,
			COALESCE(p.sesi, '-') AS sesi,
			COALESCE(u.jjg, 0) AS jjg,
			COALESCE(p.jjgbuahbesar, 0) AS jjgbuahbesar,
			COALESCE(p.jjgbuahkecil, 0) AS jjgbuahkecil,
			COALESCE(u.berat, 0) AS berat,
			COALESCE(u.upah, 0) AS upah,
			COALESCE(u.upahpenalty, 0) AS upahpenalty,
			COALESCE(u.premibasis, 0) AS premibasis,
			COALESCE(u.premi, 0) AS premi,
			COALESCE(u.penalty, 0) AS penalty,
			COALESCE(u.jumlahhk, 0) AS jumlahhk,
			COALESCE(u.hkpanenperhari, 0) AS hkpanenperhari
		FROM data_upah u
		LEFT JOIN data_panen p
			ON u.tanggal = p.tanggal
			AND u.kodeorg = p.kodeorg
			AND u.karyawanid = p.karyawanid
		WHERE p.tanggal IS NULL;
	";

	// Total jjg (filter sama dengan data_upah) untuk BJR PKS, agar query utama tidak dijalankan 2 kali
	$strJjg = "SELECT SUM(a.hasilkerja) AS jjg
		FROM ".$dbname.".kebun_prestasi_vs_hk a
		LEFT JOIN ".$dbname.".organisasi c on substr(a.kodeorg,1,4)=c.kodeorganisasi 
		WHERE c.induk = '".$pt."' and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where2."
		AND a.noreferensi LIKE '%PNN02%'";

}else{
	$where='';
	$where2='';
	
	
	if($afdeling!=''){
		$where2 = " and substr(a.kodeorg,1,6) = '".$afdeling."'";
	} else {
		$where2 = " and substr(a.kodeorg,1,6) IN (".getOrgDetail(26).")";
	}
	
	// $str="select a.tanggal,a.tahuntanam,a.unit,a.kodeorg,a.tph,sum(a.hasilkerja) as jjg,sum(jjgbuahbesar) as jjgbuahbesar,sum(jjgbuahkecil) as jjgbuahkecil,a.karyawanid,a.sesi,
	// 	sum(a.hasilkerjakg) as berat,sum(a.upahkerja) as upah,
	// 	sum(a.upahpenalty) as upahpenalty, sum(a.premibasis) as premibasis,
	// 	sum(a.upahpremi) + sum(a.upahpremilebihbasis) as premi,sum(a.rupiahpenalty) as penalty,count(a.karyawanid) as jumlahhk  
	// 	,sum(hkpanenperhari) as hkpanenperhari
	// 	from ".$dbname.".kebun_prestasi_vs_hk a 
	// 	where unit = '".$gudang."'  and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where." ".$where2."
	// 	group by a.tanggal, a.kodeorg,a.tph,a.karyawanid,a.sesi";

	$str = "
		WITH data_panen AS (
			SELECT 
				a.tanggal,
				a.kodeorg,
				a.karyawanid,
				GROUP_CONCAT(DISTINCT a.tph ORDER BY a.tph SEPARATOR ',') AS tph,
				GROUP_CONCAT(DISTINCT a.sesi ORDER BY a.sesi SEPARATOR ',') AS sesi,
				SUM(a.jjgbuahbesar) AS jjgbuahbesar,
				SUM(a.jjgbuahkecil) AS jjgbuahkecil
			FROM ".$dbname.".kebun_prestasi_vs_hk a
			WHERE a.unit = '".$gudang."'
				and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where." ".$where2."
				AND a.noreferensi NOT LIKE '%PNN02%'
			GROUP BY a.tanggal, a.kodeorg, a.karyawanid
		),

		data_upah AS (
			SELECT 
				a.tanggal,
				a.kodeorg,
				a.karyawanid,
				SUM(a.hasilkerja) AS jjg,
				SUM(a.hasilkerjakg) AS berat,
				SUM(a.upahkerja) AS upah,
				SUM(a.upahpenalty) AS upahpenalty,
				SUM(a.premibasis) AS premibasis,
				SUM(a.upahpremi) + SUM(a.upahpremilebihbasis) AS premi,
				SUM(a.rupiahpenalty) AS penalty,
				COUNT(a.karyawanid) AS jumlahhk,
				SUM(a.hkpanenperhari) AS hkpanenperhari
			FROM ".$dbname.".kebun_prestasi_vs_hk a
			WHERE a.unit = '".$gudang."'
				and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where." ".$where2."
				AND a.noreferensi LIKE '%PNN02%'
			GROUP BY a.tanggal, a.kodeorg, a.karyawanid
		)

		SELECT 
			COALESCE(p.tanggal, u.tanggal) AS tanggal,
			COALESCE(p.kodeorg, u.kodeorg) AS kodeorg,
			COALESCE(p.karyawanid, u.karyawanid) AS karyawanid,
			COALESCE(p.tph, '-') AS tph,
			COALESCE(p.sesi, '-') AS sesi,
			COALESCE(u.jjg, 0) AS jjg,
			COALESCE(p.jjgbuahbesar, 0) AS jjgbuahbesar,
			COALESCE(p.jjgbuahkecil, 0) AS jjgbuahkecil,
			COALESCE(u.berat, 0) AS berat,
			COALESCE(u.upah, 0) AS upah,
			COALESCE(u.upahpenalty, 0) AS upahpenalty,
			COALESCE(u.premibasis, 0) AS premibasis,
			COALESCE(u.premi, 0) AS premi,
			COALESCE(u.penalty, 0) AS penalty,
			COALESCE(u.jumlahhk, 0) AS jumlahhk,
			COALESCE(u.hkpanenperhari, 0) AS hkpanenperhari
		FROM data_panen p
		LEFT JOIN data_upah u
			ON p.tanggal = u.tanggal
			AND p.kodeorg = u.kodeorg
			AND p.karyawanid = u.karyawanid

		UNION ALL

		SELECT 
			COALESCE(p.tanggal, u.tanggal) AS tanggal,
			COALESCE(p.kodeorg, u.kodeorg) AS kodeorg,
			COALESCE(p.karyawanid, u.karyawanid) AS karyawanid,
			COALESCE(p.tph, '-') AS tph,
			COALESCE(p.sesi, '-') AS sesi,
			COALESCE(u.jjg, 0) AS jjg,
			COALESCE(p.jjgbuahbesar, 0) AS jjgbuahbesar,
			COALESCE(p.jjgbuahkecil, 0) AS jjgbuahkecil,
			COALESCE(u.berat, 0) AS berat,
			COALESCE(u.upah, 0) AS upah,
			COALESCE(u.upahpenalty, 0) AS upahpenalty,
			COALESCE(u.premibasis, 0) AS premibasis,
			COALESCE(u.premi, 0) AS premi,
			COALESCE(u.penalty, 0) AS penalty,
			COALESCE(u.jumlahhk, 0) AS jumlahhk,
			COALESCE(u.hkpanenperhari, 0) AS hkpanenperhari
		FROM data_upah u
		LEFT JOIN data_panen p
			ON u.tanggal = p.tanggal
			AND u.kodeorg = p.kodeorg
			AND u.karyawanid = p.karyawanid
		WHERE p.tanggal IS NULL;
	";

	// Total jjg (filter sama dengan data_upah) untuk BJR PKS, agar query utama tidak dijalankan 2 kali
	$strJjg = "SELECT SUM(a.hasilkerja) AS jjg
		FROM ".$dbname.".kebun_prestasi_vs_hk a
		WHERE a.unit = '".$gudang."'
			and a.tanggal between ".tanggalsystem($tgl1)." and ".tanggalsystem($tgl2)." ".$where." ".$where2."
			AND a.noreferensi LIKE '%PNN02%'";

}	
// exit("Warning: ".$str);
//=================================================
$jjgkbn=0;
$res=$owlPDO->query($strJjg) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	$jjgkbn+=(float)$bar['jjg'];
}
$bjrpks=($jjgkbn>0) ? ($kgwb/$jjgkbn) : 0;

// Excel: file ditulis bertahap per baris (tidak menumpuk satu string besar di memori)
$isExcel=($jenis=='excel');
$fExcel=null;
$nop_ = "lappanen_" . date('Ymd_His');
if($isExcel){
	if ($handle = opendir('tempExcel')) {
		while (false !== ($file = readdir($handle))) {
			if ($file != "." && $file != ".." && $file != "index.html") {
				@unlink('tempExcel/' . $file);
			}
		}
		closedir($handle);
	}
	if (!class_exists('ZipArchive')) {
		echo "<script language=javascript1.2>
				parent.window.alert('Server belum mendukung pembuatan file Excel (ekstensi zip)');
				</script>";
		exit;
	}
	// isi sheet ditulis dulu ke file sementara, lalu dibungkus jadi .xlsx
	$fExcel = fopen("tempExcel/" . $nop_ . "_sheet.xml", 'w');
	if (!$fExcel) {
		echo "<script language=javascript1.2>
				parent.window.alert('Cant convert to excel format');
				</script>";
		exit;
	}
}
$brTph = $isExcel ? "\n" : "<br><br>";
$trRow = "<tr class=rowcontent style='cursor:pointer;' title='Click' >";

// Excel .xlsx (Office Open XML) ditulis manual + ZipArchive, tanpa library, agar ringan untuk data besar
function panenXlsStyle($style){
	$map=array('h'=>1,'w'=>2,'n0'=>3,'n2'=>4,'t0'=>5,'t2'=>6);
	return isset($map[$style]) ? $map[$style] : 0;
}
function panenXlsStr($v,$style=''){
	$v=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/','',(string)$v);	// karakter kontrol tidak boleh ada di XML
	$v=htmlspecialchars($v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
	return "<c t=\"inlineStr\" s=\"".panenXlsStyle($style)."\"><is><t xml:space=\"preserve\">".$v."</t></is></c>";
}
function panenXlsNum($v,$style){
	// $v hasil number_format (titik desimal, koma ribuan)
	$v=str_replace(',','',(string)$v);
	if(!is_numeric($v)){
		$v=0;
	}
	return "<c s=\"".panenXlsStyle($style)."\"><v>".$v."</v></c>";
}
function panenXlsRow($cells,$baris){
	$r="<row r=\"".$baris."\">";
	foreach($cells as $i=>$v){
		if($i==0){
			$r.=panenXlsNum($v,'n0');
		}elseif($i==6 || $i==7){
			$r.=panenXlsStr($v,'w');
		}elseif($i<8){
			$r.=panenXlsStr($v);
		}elseif($i==8 || $i==9){
			$r.=panenXlsNum($v,'n0');
		}else{
			$r.=panenXlsNum($v,'n2');
		}
	}
	return $r."</row>\n";
}

if($isExcel){
	$tab="";
}else{
	$tab="<div class='table-scroll'>";
	$tab.="<table class=sortable cellspacing=1 border=0 width=100%>";
}
$tab.="
	 <thead>
		<tr>
			  <th align=center width=50>No.</th>
			  <th align=center width=150>".$_SESSION['lang']['tanggal']."</th>
			  <th align=center width=150>".$_SESSION['lang']['nik']."</th>
			  <th align=center width=150>".$_SESSION['lang']['namakaryawan']."</th>
			  <th align=center>".$_SESSION['lang']['afdeling']."</th>
			  <th align=center>".$_SESSION['lang']['blok']."</th>
			  <th align=center>".$_SESSION['lang']['tph']."</th>    
			  <th align=center>".$_SESSION['lang']['sesi']."</th>    
			  <th align=center>".$_SESSION['lang']['janjang']." basis besar</th>
			  <th align=center>".$_SESSION['lang']['janjang']." basis kecil</th>
			  <th align=center>".$_SESSION['lang']['hasilkerjad']." (Kg)<br>Kg Kebun</th>    
			  <th align=center>".$_SESSION['lang']['hasilkerjad']." (Kg)<br>Kg PKS</th>    
			  <th align=center>".$_SESSION['lang']['jumlahhk']."</th>
			  <th align=center>".$_SESSION['lang']['upahkerja']."</th>
			  <th align=center>".$_SESSION['lang']['upahpenalty']."</th>
			  <th align=center>".$_SESSION['lang']['premibasis']."</th>
			  <th align=center>".$_SESSION['lang']['premlebihbasis']."</th>
			  <th align=center>".$_SESSION['lang']['rupiahpenalty']."</th>
			</tr>  
		 </thead>";
if($isExcel){
	$judul=array('No.',$_SESSION['lang']['tanggal'],$_SESSION['lang']['nik'],$_SESSION['lang']['namakaryawan'],
		$_SESSION['lang']['afdeling'],$_SESSION['lang']['blok'],$_SESSION['lang']['tph'],$_SESSION['lang']['sesi'],
		$_SESSION['lang']['janjang']." basis besar",$_SESSION['lang']['janjang']." basis kecil",
		$_SESSION['lang']['hasilkerjad']." (Kg)\nKg Kebun",$_SESSION['lang']['hasilkerjad']." (Kg)\nKg PKS",
		$_SESSION['lang']['jumlahhk'],$_SESSION['lang']['upahkerja'],$_SESSION['lang']['upahpenalty'],
		$_SESSION['lang']['premibasis'],$_SESSION['lang']['premlebihbasis'],$_SESSION['lang']['rupiahpenalty']);
	$lebar=array(6,11,16,24,22,7,15,6,11,11,13,13,10,15,13,13,15,13);
	$tab="<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n";
	$tab.="<worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\">";
	$tab.="<sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>";
	$tab.="<cols>";
	foreach($lebar as $k=>$l){
		$tab.="<col min=\"".($k+1)."\" max=\"".($k+1)."\" width=\"".$l."\" customWidth=\"1\"/>";
	}
	$tab.="</cols><sheetData>\n<row r=\"1\">";
	foreach($judul as $j){
		$tab.=panenXlsStr($j,'h');
	}
	$tab.="</row>\n";
}
				 
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_OBJ);

$no=0;
$batasPreview=500;	// jumlah baris Preview yang langsung digambar
$sisa='';
$totberat=$totUpah=$totUpahpenalty=$totJjg=$totPremi=$totPremibasis=$totHk=$totPenalty=0;
while($bar=$res->fetch()){
	$no+=1;
	$periode=date('Y-m-d H:i:s');
	$tanggal=$bar->tanggal; 
	$kodeorg=$bar->kodeorg;
	$expltph = explode(',',$bar->tph);
	$explsesi = explode(',',$bar->sesi);

	$impltph = implode($brTph,($expltph));
	$implsesi = implode($brTph,($explsesi));

	#onclick=\"zDetail(event,'kebun_slave_2panen.php','".$arr."');\"
	$arr="tanggal##".$tanggal."##kodeorg##".$kodeorg;	  
	$cells=array(
		$no,
		tanggalnormal($tanggal),
		$nikkar[$bar->karyawanid],
		$namakar[$bar->karyawanid],
		$namaOrg[substr($kodeorg,0,6)],
		$namaOrgindukblok[$kodeorg],
		$impltph,
		$implsesi,
		number_format($bar->jjgbuahbesar,0),
		number_format($bar->jjgbuahkecil,0),
		number_format($bar->berat,2),
		number_format($bar->jjg * $bjrpks,2),
		number_format($bar->jumlahhk,2),
		number_format($bar->upah,2),
		number_format($bar->upahpenalty,2),
		number_format($bar->premibasis,2),
		number_format($bar->premi,2),
		number_format($bar->penalty,2)
	);
	if($isExcel){
		$tab.=panenXlsRow($cells,$no+1);
	}elseif($no<=$batasPreview){
		$tab.=$trRow;
		foreach($cells as $i=>$v){
			if($i==0){
				$tab.="<td align=center width=20 >".$v."</td>";
			}elseif($i<8){
				$tab.="<td align=center>".$v."</td>";
			}else{
				$tab.="<td align=right>".$v."</td>";
			}
		}
		$tab.="</tr>";
	}else{
		// Preview: baris setelah batas dikirim sebagai data ringkas, digambar bertahap oleh JS saat scroll
		$sisa.=($sisa==''?'':',').json_encode($cells, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_PARTIAL_OUTPUT_ON_ERROR);
	}
	$totberat+=$bar->berat;
	$totUpah+=$bar->upah;
	$totUpahpenalty+=$bar->upahpenalty;
	$totJjgbs+=$bar->jjgbuahbesar;
	$totJjgkc+=$bar->jjgbuahkecil;
	$totPremi+=$bar->premi;
	$totPremibasis+=$bar->premibasis;
	$totHk+=$bar->hkpanenperhari;
	$totPenalty+=$bar->penalty;
	$ttlkgwb+=$bar->jjg * $bjrpks;
	if($isExcel){
		fwrite($fExcel, $tab);
		$tab='';
	}
}	
if($isExcel){
	$barisAkhir=$no+2;
	if($no<1){
		$tab.="<row r=\"".$barisAkhir."\">".panenXlsStr($_SESSION['lang']['tidakditemukan'])."</row>\n";
		$tab.="</sheetData>";
	}else{
		$tab.="<row r=\"".$barisAkhir."\">".panenXlsStr($_SESSION['lang']['total'],'h');
		for($k=0;$k<7;$k++){
			$tab.="<c s=\"1\"/>";
		}
		$tab.=panenXlsNum(number_format($totJjgbs,0),'t0').panenXlsNum(number_format($totJjgkc,0),'t0');
		$tab.=panenXlsNum(number_format($totberat,2),'t2').panenXlsNum(number_format($ttlkgwb,2),'t2');
		$tab.=panenXlsNum(number_format($totHk,2),'t2').panenXlsNum(number_format($totUpah,2),'t2');
		$tab.=panenXlsNum(number_format($totUpahpenalty,2),'t2').panenXlsNum(number_format($totPremibasis,2),'t2');
		$tab.=panenXlsNum(number_format($totPremi,2),'t2').panenXlsNum(number_format($totPenalty,2),'t2');
		$tab.="</row>\n";
		$tab.="</sheetData><mergeCells count=\"1\"><mergeCell ref=\"A".$barisAkhir.":H".$barisAkhir."\"/></mergeCells>";
	}
}elseif($no<1){
	$tab.="<tr class=rowcontent><td colspan=15 style='text-align:center'>".$_SESSION['lang']['tidakditemukan']."</td></tr>";
}else{
	$arr2="tgl1##".$tgl1."##tgl2##".$tgl2."##gudang##".$gudang."";
	$tab.="<tr id=panenRincianTotal class=rowcontent style='cursor:pointer;' title='Click' onclick=\"zDetailTotal(event,'kebun_slave_2panen.php','".$arr2."');\">
			  <td align=center colspan=8>".$_SESSION['lang']['total']."</td>		 
			  <td align=right>".number_format($totJjgbs,0)."</td>
			  <td align=right>".number_format($totJjgkc,0)."</td>
			  <td align=right>".number_format($totberat,2)."</td>    
			  <td align=right>".number_format($ttlkgwb,2)."</td>    
			  <td align=right>".number_format($totHk,2)."</td>
			  <td align=right>".number_format($totUpah,2)."</td>
			  <td align=right>".number_format($totUpahpenalty,2)."</td>
			  <td align=right>".number_format($totPremibasis,2)."</td>
			  <td align=right>".number_format($totPremi,2)."</td>
			  <td align=right>".number_format($totPenalty,2)."</td>
			   </tr>
			";
}
if($isExcel){
	$tab.="</worksheet>";
	fwrite($fExcel, $tab);
	fclose($fExcel);

	$xmlHead="<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n";
	$zip=new ZipArchive();
	if($zip->open("tempExcel/" . $nop_ . ".xlsx", ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){
		echo "<script language=javascript1.2>
				parent.window.alert('Cant convert to excel format');
				</script>";
		exit;
	}
	$zip->addFromString('[Content_Types].xml', $xmlHead.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
		.'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
		.'<Default Extension="xml" ContentType="application/xml"/>'
		.'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
		.'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
		.'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
		.'</Types>');
	$zip->addFromString('_rels/.rels', $xmlHead.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
		.'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
		.'</Relationships>');
	$zip->addFromString('xl/workbook.xml', $xmlHead.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
		.'<sheets><sheet name="Panen Rincian" sheetId="1" r:id="rId1"/></sheets></workbook>');
	$zip->addFromString('xl/_rels/workbook.xml.rels', $xmlHead.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
		.'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
		.'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
		.'</Relationships>');
	$zip->addFromString('xl/styles.xml', $xmlHead.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
		.'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
		.'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
		.'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
		.'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
		.'<cellXfs count="7">'
		.'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
		.'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
		.'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
		.'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
		.'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
		.'<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
		.'<xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
		.'</cellXfs>'
		.'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
		.'</styleSheet>');
	$zip->addFile("tempExcel/" . $nop_ . "_sheet.xml", 'xl/worksheets/sheet1.xml');
	$ok=$zip->close();
	@unlink("tempExcel/" . $nop_ . "_sheet.xml");
	if(!$ok){
		echo "<script language=javascript1.2>
				parent.window.alert('Cant convert to excel format');
				</script>";
		exit;
	}
	echo "<script language=javascript1.2>
			window.location='tempExcel/" . $nop_ . ".xlsx';
			</script>";
}else{
	$tab.="</table></div>";
	$info='';
	if($no>$batasPreview){
		$info="<div style='padding:3px'>Tampil <span id=panenRincianTampil>".$batasPreview."</span> dari ".number_format($no,0)." baris. Baris berikutnya muncul saat tabel di-scroll ke bawah. Total sudah dari semua baris.</div>";
		$tab.="<textarea id=panenRincianSisa style='display:none'>[".$sisa."]</textarea>";
	}
	echo $info.$tab;
}
?>