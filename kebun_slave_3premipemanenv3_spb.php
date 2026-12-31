<?php
ini_set('display_errors',0);
error_reporting(0);
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
require_once('lib/fpdf.php');
require_once('lib/terbilang.php');

#=== Proses premi pemanen mengikuti UNIT dan DIVISI KARYAWAN (lokasi tugas + subbagian pada periode), bukan lokasi blok ===
#Unit/divisi karyawan: riwayat B periode itu (jika ada), cadangan data karyawan. Bila subbagian bukan divisi (AFDELING) milik unit karyawan
#(mis. traksi / bagian lain) atau datanya tidak ada, karyawan diproses di divisi blok tempat ia memanen supaya tidak ada yang terlewat.
function pemanenDivisiValid(){
	global $dbname,$owlPDO;
	static $valid=null;
	if($valid===null){
		$valid=array();
		$res=$owlPDO->query("select kodeorganisasi, induk from ".$dbname.".organisasi where tipe='AFDELING'");
		if($res){
			foreach($res->fetchAll(PDO::FETCH_ASSOC) as $r){
				$valid[$r['kodeorganisasi']]=$r['induk'];
			}
		}
	}
	return $valid;
}
function pemanenProsesKary($nik,$prd){
	global $dbname,$owlPDO;
	static $cache=array();
	$k=$prd.'|'.$nik;
	if(!array_key_exists($k,$cache)){
		$r=false;
		$res=$owlPDO->query("select lokasitugas, subbagian from ".$dbname.".datakaryawan_hist where karyawanid='".$nik."' and version_type='B' and periodegaji='".$prd."' limit 1");
		if($res){ $r=$res->fetch(PDO::FETCH_ASSOC); }
		if(!$r){
			$res=$owlPDO->query("select lokasitugas, subbagian from ".$dbname.".datakaryawan where karyawanid='".$nik."' limit 1");
			if($res){ $r=$res->fetch(PDO::FETCH_ASSOC); }
		}
		$cache[$k]=null;
		if($r){
			$valid=pemanenDivisiValid();
			if($r['lokasitugas']!='' and isset($valid[$r['subbagian']]) and $valid[$r['subbagian']]==$r['lokasitugas']){
				$cache[$k]=array($r['lokasitugas'],$r['subbagian']);
			}
		}
	}
	return $cache[$k];
}
function pemanenMasukProses($nik,$blok,$unit,$afd,$prd){
	$home=pemanenProsesKary($nik,$prd);
	if($home===null){
		return (substr($blok,0,6)==$afd and substr($blok,0,4)==$unit);
	}
	return ($home[0]==$unit and $home[1]==$afd);
}

$notes=array('spb'=>array(),'panen'=>array(),'spbblok'=>array(),'basisblok'=>array(),'basis'=>array(),'nan'=>array(),'hapost'=>array(),'mutupost'=>array(),'total0'=>array(),'status'=>array());

$proses   =checkPostGet('proses','');
$modepdf  =0;
if($proses=='pdf'){
	$proses='excel';
	$modepdf=1;
}
$unit     =checkPostGet('unit','');
$afd      =checkPostGet('afd','');
$prd      =checkPostGet('prd','');
$tahap    =checkPostGet('tahap','');
$kgbrondol=checkPostGet('kgbrondol','');
$perpot   =checkPostGet('perpot','');
$recal    =checkPostGet('recal','');
$tgl1     =tanggalsystemn(checkPostGet('tgl1',''));
$tgl2     =tanggalsystemn(checkPostGet('tgl2',''));

$tglawal1 = explode("-",$tgl1);
$tglawal2 = explode("-",$tgl2);

$prdtgl1  = $tglawal1[0]."-".$tglawal1[1];
$prdtgl2  = $tglawal2[0]."-".$tglawal2[1];

if($prd!=$prdtgl1 or $prd!=$prdtgl2){
	exit("Warning : Periode dan tanggal tidak sesuai.");
}

if($tahap=='1'){
	$rangetgl1=rangeTanggal($prdtgl1."-01", $prdtgl1."-15");
}else{
	$rangetgl2=rangeTanggal($prdtgl1."-16", tglakhir($tgl1));
}

// if($tahap=='1' and (!in_array($tgl1,$rangetgl1) or !in_array($tgl2,$rangetgl1))){
// 	exit("Warning : Range tanggal harus di antara ".$prdtgl1."-01 s/d ".$prdtgl1."-15"."");
// }elseif($tahap=='2' and (!in_array($tgl1,$rangetgl2) or !in_array($tgl2,$rangetgl2))){
// 	exit("Warning : Range tanggal harus di antara ".$prdtgl1."-16 s/d ".tglakhir($tgl1)."");
// }
/* 
if($tahap=='1'){
	$tgl1 = $prd."-01";
	$tgl2 = $prd."-15";
}else{
	$tgl1 = $prd."-16";
	$tgl2 = tglakhir($tgl1);
} */

if($prd<'2021-12'){
	exit("Warning : Proses hanya bisa dilakukan untuk periode Desember 2021 keatas.");
}

$rangetgl    =rangeTanggal($tgl1, $tgl2);
$rangetglpks =rangeTanggal($tgl1, $tgl2);
$rangetglspb =rangeTanggal($tgl1, $tgl2);

@$nmkar      =makeOption($dbname,'datakaryawan','karyawanid,namakaryawan');
@$nikkar     =makeOption($dbname,'datakaryawan','karyawanid,nik');
$nmorg2       =makeOption($dbname,'organisasi','kodeorganisasi,namaorganisasi');
$nmorg       =makeOption($dbname,'organisasi','indukblok,namaindukblok');


#Lingkup proses: semua blok yang dipanen karyawan unit+divisi ini (bisa di unit/divisi lain)
$homeKary=array();
$resHome=$owlPDO->query("select lpad(karyawanid,10,'0') from ".$dbname.".datakaryawan_hist where version_type='B' and periodegaji='".$prd."' and lokasitugas='".$unit."' and subbagian='".$afd."'
	union select lpad(karyawanid,10,'0') from ".$dbname.".datakaryawan where lokasitugas='".$unit."' and subbagian='".$afd."'
	and karyawanid not in (select karyawanid from ".$dbname.".datakaryawan_hist where version_type='B' and periodegaji='".$prd."')");
if($resHome){
	foreach($resHome->fetchAll(PDO::FETCH_NUM) as $rh){
		$homeKary[$rh[0]]=$rh[0];
	}
}
$condKary=(count($homeKary)>0) ? " or a.nik in ('".implode("','",$homeKary)."')" : "";
$scopeDiv=array($afd=>$afd);
$scopeUnit=array($unit=>$unit);
$resPre=$owlPDO->query("select distinct a.nik, a.kodeorg from ".$dbname.".kebun_prestasi a left join ".$dbname.".kebun_aktifitas b on a.notransaksi=b.notransaksi
	where b.tipetransaksi='PNN' and b.tanggal between '".$tgl1."' and '".$tgl2."' and ((b.kodeorg='".$unit."' and a.kodeorg like '".$afd."%')".$condKary.")
	and ((b.noreferensi='' and b.deviceid is null) or (b.noreferensi!='' and b.deviceid!=''))");
if($resPre){
	foreach($resPre->fetchAll(PDO::FETCH_ASSOC) as $rp){
		if(pemanenMasukProses($rp['nik'],$rp['kodeorg'],$unit,$afd,$prd)){
			$scopeDiv[substr($rp['kodeorg'],0,6)]=substr($rp['kodeorg'],0,6);
			$scopeUnit[substr($rp['kodeorg'],0,4)]=substr($rp['kodeorg'],0,4);
		}
	}
}
$sqlDivIn="'".implode("','",array_keys($scopeDiv))."'";
$sqlUnitIn="'".implode("','",array_keys($scopeUnit))."'";
$sqlSpbUnit=array();
foreach($scopeUnit as $suSpb){
	$sqlSpbUnit[]="(a.nospb like '%".$suSpb."%' and a.kodeorg='".$suSpb."')";
}
$sqlSpbUnit=implode(" or ",$sqlSpbUnit);

#Ambil data basis per blok kecil
$datablokbasis=array();
$str="select kodeorg,buahkecil from ".$dbname.".setup_blok where left(kodeorg,6) in (".$sqlDivIn.") ";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	$basisoo='';
	if($bar['buahkecil']=='0'){
		$basisoo='BESAR';
	}elseif($bar['buahkecil']=='1'){
		$basisoo='KECIL';
	}
	$datablokbasis[$bar['kodeorg']]=$basisoo;
}

#Cek Periode gaji
$str="select max(sudahproses) as prd from ".$dbname.".sdm_5periodegaji where kodeorg='".$unit."' and periode='".$prd."' ";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	$prdgaji=$bar['prd'];
}
#Cek Periode akutansi
$str="select * from ".$dbname.".setup_periodeakuntansi where kodeorg='".$unit."' and periode='".$prd."'";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	$prdakt=$bar['tutupbuku'];
}

if($afd=='%%' || $unit=='' || $prd=='' || $afd==''){
	exit("Warning : Tanggal, Unit Kerja dan Divisi wajib di isi.");
}
#unit tempat blok dikerjakan juga harus belum tutup buku
foreach($scopeUnit as $suPrd){
	if($suPrd!=$unit){
		$resSu=$owlPDO->query("select tutupbuku from ".$dbname.".setup_periodeakuntansi where kodeorg='".$suPrd."' and periode='".$prd."'");
		if($resSu){
			$rsu=$resSu->fetch(PDO::FETCH_ASSOC);
			if($rsu and $rsu['tutupbuku']=='1'){
				$prdakt='1';
			}
		}
	}
}

if(@$prdgaji=='1' || @$prdakt=='1'){

	#exit ("Warning : Periode Gaji atau Periode Akutansi sudah ditutup !");
}


#ambil kg wb
$databasisbloktidakada=0;
$w=""; $kgwb=$kgwblalu=$jjgwb=$tglpnn=$ttlkgkrm=$kgwbperblok=$nospbperblok=$tglspbperblok=$jlhblokpertk=$blokspbtanggal=array();
$w=" and tanggalpanen between '".$tgl1."' and '".$tgl2."'";
$str="select * from ".$dbname.".kebun_spbdt_detail where	1=1 ".$w." and left(blok,6) in (".$sqlDivIn.") order by nospb asc";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	if($datablokbasis[$bar['blok']]=='' and $bar['kgwbnetto']>1){
		$notes['basisblok'][$bar['blok']]=$bar['blok'];
		$databasisbloktidakada=1;
	}else{
		if(($bar['kgwbnetto']-$bar['brondolan'])<0){
			@$kgwbnetto[$bar['nospb']][$bar['tanggalpanen']][$bar['indukblok']][$datablokbasis[$bar['blok']]]+=($bar['kgwbnetto']);
		}else{
			@$kgwbnetto[$bar['nospb']][$bar['tanggalpanen']][$bar['indukblok']][$datablokbasis[$bar['blok']]]+=($bar['kgwbnetto']-$bar['brondolan']);
		}
		@$ttwb[$bar['nospb']][$bar['tanggalpanen']][$bar['indukblok']][$datablokbasis[$bar['blok']]]=$bar['blok'];
		@$jjgkirim[$bar['nospb']][$bar['tanggalpanen']][$bar['indukblok']][$datablokbasis[$bar['blok']]]+=$bar['jjg'];

	}
	
	// /* if(substr($bar['tanggalpanen'],0,7)!=$prd){
	// 	// @$kgwblalu[$bar['tahuntanam']][$bar['tanggalpanen']]+=$bar['kgwbnetto'];
	//@$kgwblalu[$bar['tahuntanam']][$bar['tanggalpanen']]+=($bar['kgwbnetto']-$bar['brondolan']);
	// 	$tglpnn[$bar['tanggalpanen']]=$bar['tanggalpanen'];
	// }else{
	// 	// @$kgwb[$bar['tahuntanam']][$bar['tanggalpanen']]+=$bar['kgwbnetto'];
	// } */
	// // if($kgbrondol=='1'){
	// // 	#Kg Sebelum Potong Brondolan
	// // 	@$kgwb[$bar['tahuntanam']][$bar['tanggalpanen']][$bar['blok']][$bar['nospb']]+=($bar['kgwbnetto']);			
	// // 	@$kgwbperblok[$bar['blok']][$bar['tanggalpanen']]+=($bar['kgwbnetto']);
	// // 	@$ttlkgkrm[$bar['tanggalpanen']]+=($bar['kgwbnetto']);
	// // 	@$kgpks[$bar['tahuntanam']]+=($bar['kgwbnetto']);
	// // }else{		
	// 	@$kgwb[$bar['tanggalpanen'][$bar['blok']]+=($bar['kgwbnetto']-$bar['brondolan']);
	// 	//@$jjgwb[$bar['tanggalpanen'][$bar['blok']]+=($bar['kgwbnetto']-$bar['brondolan']);
	// 	//@$ttlkgkrm[$bar['tanggalpanen']]+=($bar['kgwbnetto']-$bar['brondolan']);
	// 	// @$kgwb[$bar['tahuntanam']][$bar['tanggalpanen']][$bar['blok']][$bar['nospb']]+=($bar['kgwbnetto']-$bar['brondolan']);			
	// 	// @$kgwbperblok[$bar['blok']][$bar['tanggalpanen']]+=($bar['kgwbnetto']-$bar['brondolan']);
	// //}
	
	// @$jjgwbperblok[$bar['tanggalpanen']][$bar['blok']]+=($bar['jjg']);
	// @$ttlkgpksnetto[$bar['tahuntanam']]+=($bar['kgwbnetto']-$bar['brondolan']);
	
	// @$jjgwb[$bar['tahuntanam']][$bar['tanggalpanen']]+=$bar['jjg'];		
	
	// @$blokspb[$bar['blok']]=$bar['blok'];
	// $spbvspnn[$bar['blok']][$bar['nospb']]=$bar['nospb'];
	
	// $blokspbtanggal[$bar['blok']][$bar['tanggalpanen']]=$bar['blok'];
	// $nospbperblok[$bar['blok']][$bar['tanggalpanen']]=$bar['nospb'];
	// $tglspbperblok[$bar['blok']][$bar['tanggalpanen']]=$bar['tanggal'];
}

// echo "<pre>";
// print_r($kgwb);
$cek=0;
$w="";
if(count($tglpnn)!=0){
	$w=" and (b.tanggal between '".$tgl1."' and '".$tgl2."' or b.tanggal in ('".implode("','",$tglpnn)."'))";
}else{
	$w=" and b.tanggal between '".$tgl1."' and '".$tgl2."'";
}
$optspb=makeOption($dbname,'kebun_spbht','nospb,tujuan');

#TPH = tanggal panen + pemanen + blok + tph (semua sesi). TPH memakai angka SPB masing-masing (akumulasi semua sesi) bila:
#(a) sesi yang sama diangkut lebih dari 1 SPB, atau (b) total semua sesi panen = SPB tetapi rincian per sesinya beda (salah sesi).
#TPH lain tetap memakai angka panen dan sesinya harus sama dengan SPB.
$spbtph=$spbtphsesi=$spbjlhsesi=array();
$strm="select d.tanggalpanen,d.pemanen,d.blok,d.tph,d.sesi,d.nospb,sum(d.jjg) as jjg,sum(d.brondolan) as brondolan from ".$dbname.".kebun_spbdt d
	join ".$dbname.".kebun_spbht e on d.nospb=e.nospb
	where d.tanggalpanen between '".$tgl1."' and '".$tgl2."' and e.tujuan!='4' and d.pemanen<>''
	group by d.tanggalpanen,d.pemanen,d.blok,d.tph,d.sesi,d.nospb";
$resm=$owlPDO->query($strm) or die(print " Gagal: ".PDOException::getMessage());
foreach($resm->fetchAll(PDO::FETCH_ASSOC) as $bm){
	$kuncitph=strtoupper($bm['tanggalpanen'].'|'.$bm['pemanen'].'|'.$bm['blok'].'|'.$bm['tph']);
	$sesitph=(int)$bm['sesi'];
	if(!isset($spbtph[$kuncitph][$bm['nospb']])){
		$spbtph[$kuncitph][$bm['nospb']]=array('jjg'=>0,'brd'=>0);
	}
	if(!isset($spbtphsesi[$kuncitph][$sesitph])){
		$spbtphsesi[$kuncitph][$sesitph]=array('jjg'=>0,'brd'=>0);
	}
	$spbtph[$kuncitph][$bm['nospb']]['jjg']+=(float)$bm['jjg'];
	$spbtph[$kuncitph][$bm['nospb']]['brd']+=(float)$bm['brondolan'];
	$spbtphsesi[$kuncitph][$sesitph]['jjg']+=(float)$bm['jjg'];
	$spbtphsesi[$kuncitph][$sesitph]['brd']+=(float)$bm['brondolan'];
	$spbjlhsesi[$kuncitph][$sesitph][$bm['nospb']]=1;
}
$str="select a.*,b.tanggal, b.nikmandor, b.nikasisten,c.tahuntanam,c.topografi,d.nospb,max(case when a.sesi=d.sesi then 1 else 0 end) as sesicocok from ".$dbname.".kebun_prestasi a  
	left join ".$dbname.".kebun_aktifitas b on a.notransaksi=b.notransaksi  
	left join ".$dbname.".kebun_spbdt d on a.nik=d.pemanen and a.kodeorg=d.blok and a.tph=d.tph and b.tanggal=d.tanggalpanen
	left join ".$dbname.".kebun_spbht e on d.nospb=e.nospb 
	left join ".$dbname.".setup_blok c on a.kodeorg=c.kodeorg  
	where	1=1 ".$w." and ((b.kodeorg='".$unit."' and a.kodeorg like '".$afd."%')".$condKary.")  and e.tujuan!='4' 
	 and ((b.noreferensi='' and b.deviceid is null) or (b.noreferensi!='' and b.deviceid!='')) 
	 and b.tipetransaksi='PNN'
	 group by a.notransaksi,a.nourut,a.kodeorg,a.tph,a.sesi,b.tanggal,d.nospb 
	  order by b.tanggal asc";
//echo $str;

// Get Periode From Tanggal
// $exptgl = explode("-","2024-12-28");
// $prdgj = $exptgl[0]."-".$exptgl[1];

// // Cek Hist Karyawannya untuk membaca periode gaji apakah ada perubahan
// $cekHistNik = getCekHistKary("0000000884",$prdgj,"kodejabatan");
// echo "============================== YESSSS ===============================";
// // echo $cekHistNik;
// echo count($cekHistNik);
// echo "============================== YESSSS ===============================";

$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
#Total panen per TPH dan per sesi (tiap baris panen dihitung sekali walau muncul di beberapa SPB), lalu tentukan TPH yang memakai angka SPB
$rowspnn=$res->fetchAll(PDO::FETCH_ASSOC);
$pnntph=$pnntphsesi=$pnntphada=$pakaispb=$spbterpakai=array();
foreach($rowspnn as $bar){
	$kuncitph=strtoupper($bar['tanggal'].'|'.$bar['nik'].'|'.$bar['kodeorg'].'|'.$bar['tph']);
	$sesitph=(int)$bar['sesi'];
	$kuncibaris=$kuncitph.'|'.$bar['notransaksi'].'|'.$bar['nourut'].'|'.$sesitph;
	if(isset($pnntphada[$kuncibaris])){
		continue;
	}
	$pnntphada[$kuncibaris]=1;
	if(!isset($pnntph[$kuncitph])){
		$pnntph[$kuncitph]=array('besar'=>0,'kecil'=>0,'brd'=>0);
	}
	if(!isset($pnntphsesi[$kuncitph][$sesitph])){
		$pnntphsesi[$kuncitph][$sesitph]=array('jjg'=>0,'brd'=>0);
	}
	$pnntph[$kuncitph]['besar']+=(float)$bar['jjgbuahbesar'];
	$pnntph[$kuncitph]['kecil']+=(float)$bar['jjgbuahkecil'];
	$pnntph[$kuncitph]['brd']+=(float)$bar['brondolan'];
	$pnntphsesi[$kuncitph][$sesitph]['jjg']+=(float)$bar['jjgbuahbesar']+(float)$bar['jjgbuahkecil'];
	$pnntphsesi[$kuncitph][$sesitph]['brd']+=(float)$bar['brondolan'];
}
foreach($pnntph as $kuncitph => $pt){
	if(!isset($spbtph[$kuncitph])){
		continue;
	}
	$totjjgspb=$totbrdspb=0;
	$bedasesi=false;
	foreach($spbtphsesi[$kuncitph] as $sesitph => $sp){
		if(count($spbjlhsesi[$kuncitph][$sesitph])>1){
			$pakaispb[$kuncitph]=1;
		}
		$totjjgspb+=$sp['jjg'];
		$totbrdspb+=$sp['brd'];
		$pn=isset($pnntphsesi[$kuncitph][$sesitph]) ? $pnntphsesi[$kuncitph][$sesitph] : array('jjg'=>0,'brd'=>0);
		if(abs($sp['jjg']-$pn['jjg'])>0.01 or abs($sp['brd']-$pn['brd'])>0.01){
			$bedasesi=true;
		}
	}
	foreach($pnntphsesi[$kuncitph] as $sesitph => $pn){
		if(!isset($spbtphsesi[$kuncitph][$sesitph]) and ($pn['jjg']>0.01 or $pn['brd']>0.01)){
			$bedasesi=true;
		}
	}
	if($bedasesi and abs($totjjgspb-$pt['besar']-$pt['kecil'])<=0.01 and abs($totbrdspb-$pt['brd'])<=0.01){
		$pakaispb[$kuncitph]=1;
	}
}
$list=$jjgkegpnn=$blokkegpanen=array();
foreach($rowspnn as $bar){
	if(!pemanenMasukProses($bar['nik'],$bar['kodeorg'],$unit,$afd,$prd)){
		continue;
	}
	$kuncitph=strtoupper($bar['tanggal'].'|'.$bar['nik'].'|'.$bar['kodeorg'].'|'.$bar['tph']);
	if(isset($pakaispb[$kuncitph])){
		#angka SPB untuk TPH ini cukup dihitung sekali
		if(isset($spbterpakai[$kuncitph.'|'.$bar['nospb']])){
			continue;
		}
		$spbterpakai[$kuncitph.'|'.$bar['nospb']]=1;
		$jjgpanentph=$pnntph[$kuncitph]['besar']+$pnntph[$kuncitph]['kecil'];
		$bar['jjgbuahkecil']=($jjgpanentph>0) ? round($spbtph[$kuncitph][$bar['nospb']]['jjg']*$pnntph[$kuncitph]['kecil']/$jjgpanentph) : 0;
		$bar['jjgbuahbesar']=$spbtph[$kuncitph][$bar['nospb']]['jjg']-$bar['jjgbuahkecil'];
		$bar['brondolan']=$spbtph[$kuncitph][$bar['nospb']]['brd'];
	}elseif($bar['sesicocok']!='1'){
		continue;
	}
	if($optspb[$bar['nospb']]!='4'){
		$tahuntanam[$bar['tahuntanam']]=$bar['tahuntanam'];
		$karyawanid[$bar['nik']]=$bar['nik'];
		@$list[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['jjgbuahbesar'];
		@$listkecil[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['jjgbuahkecil'];

		// Get Periode From Tanggal
		$exptgl = explode("-",$bar['tanggal']);
		$prdgj = $exptgl[0]."-".$exptgl[1];

		// Cek Hist Karyawannya untuk membaca periode gaji apakah ada perubahan
		$cekHistNik = getCekHistKary($bar['nik'],$prdgj,"kodejabatan");
		$countHisNik = is_array($cekHistNik) ? count($cekHistNik) : (($cekHistNik === null) ? 0 : 1); #getCekHistKary mengembalikan nilai kolom (teks) atau null bila tidak ada histori; count() lama: teks=1, null=0

		// Jika ada perubahan data history di periode gaji tersebut maka munculkan yang versi historynya
		if ($countHisNik == "1") {
			if(($bar['jjgbuahbesar']+$bar['jjgbuahkecil'])>0 or getCekHistKary($bar['nik'],$prdgj,"kodejabatan")=='15'){
				@$list2[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['jjgbuahbesar'];
				@$listkecil2[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['jjgbuahkecil'];
			}
		} else {
			// Jika tidak ada perubahan data, maka munculkan datakaryawan saja
			if(($bar['jjgbuahbesar']+$bar['jjgbuahkecil'])>0 or getkary($bar['nik'],'kodejabatan')=='15'){
				@$list2[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['jjgbuahbesar'];
				@$listkecil2[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['jjgbuahkecil'];
			}
		}
		
		@$listbrondol[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['brondolan'];
		//@$listbrondolx[$bar['tanggal']][$bar['nik']][$bar['nospb']][$bar['nikmandor']][$bar['nikasisten']][$bar['kodeorg']]+=$bar['brondolan'];

		@$jlhblokpertk[$bar['nik']][$bar['tanggal']]+=1;
		
		
		@$jjgkegpnn[$bar['tanggal']]+=$bar['hasilkerja'];
		
		$blokkegpanen[$bar['kodeorg']][$bar['tanggal']]=$bar['kodeorg'];
		$jjgpnnperblok[$bar['kodeorg']][$bar['tanggal']]+=$bar['hasilkerja'];

	}
}

// echo"<pre>";
// print_r($list);
// echo"</pre>";


if(count($list2)==0){
	exit("warning : data kosong.");
}


#jjg panen
$w="";
$w=" and tanggal between '".$tgl1."' and '".$tgl2."'";
$str="select * from ".$dbname.".kebun_rekappnn where 1=1 ".$w." and left(divisi,6) in (".$sqlDivIn.") order by tanggal asc";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	@$jjgpanen[$bar['tanggal']]+=$bar['jjgpanen'];

}

$arrtopo=array();
$jlhtopo=array();

#ambil data Hektar panen dan denda hancak
$str = "select * from ".$dbname.".kebun_rekaphancakpanen where tanggal between '".$tgl1."' and '".$tgl2."' and left(kodeorg,6) in (".$sqlDivIn.") order by tanggal asc";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	// $dendapanen[$bar['kodeorg']][$bar['tanggal']][$bar['nik']]+=$bar['penalti1']+$bar['penalti2']+$bar['penalti3']+$bar['penalti4']+$bar['penalti5']+$bar['penalti6']+$bar['penalti7']+$bar['penalti8']+$bar['penalti9']+$bar['penalti10']+$bar['penalti11']+$bar['penalti12']+$bar['penalti13'];
	if(!pemanenMasukProses($bar['nik'],$bar['kodeorg'],$unit,$afd,$prd)){
		continue;
	}
	$Hektarpanen[$bar['tanggal']][$bar['nik']]+=$bar['hapanen'];
	$Hektarpanenx[$bar['tanggal']][$bar['kodeorg']][$bar['nik']]+=$bar['hapanen'];
	$Hektarpanenx2[$bar['tanggal']][$bar['kodeorg']][$bar['nik']]+=$bar['hapanen'];

}

$datapanentgl=array();
$datapanentglxz=array();

foreach($list as $tglpnn => $key ){
		foreach ($key as $kary => $key2) {
			foreach($key2 as $nospb => $key3){
				foreach($key3 as $mdr => $key4){
						foreach($key4 as $krn => $key5){
							foreach($key5 as $kdblok => $jjgbuahbesar){
								$jjgbuahkecil=$listkecil[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
								
								if(!isset($datapanentgl[$tglpnn][$kary])){
									$datapanentgl[$tglpnn][$kary]=0;
								}if(!isset($datapanentglxz[$tglpnn][$kary][$kdblok])){
									$datapanentglxz[$tglpnn][$kary][$kdblok]=0;
								}
								$datapanentgl[$tglpnn][$kary]+=($jjgbuahbesar+$jjgbuahkecil+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]);
								$datapanentglxz[$tglpnn][$kary][$kdblok]+=($jjgbuahbesar+$jjgbuahkecil+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]);
								//unset($Hektarpanenx2[$blok][$tglpnn][$kary]);
							}
						}
					}
				}
			}
		}
if ($proses == 'excel') {$brd="border=1";}else{$brd='';}

$tabval='';
$rowsx1='';
$dataxx=0;
foreach($Hektarpanen as $tglpnn => $key ){
	foreach ($key as $kary => $val) {
		if($datapanentgl[$tglpnn][$kary]==0 or !isset($datapanentgl[$tglpnn][$kary])){
			$rowsx1.="<tr class=rowcontent>";
			$rowsx1.="<td align=center nowrap>".tanggalnormal($tglpnn)."</td>";
			$rowsx1.="<td align=center>".$nikkar[$kary]."</td>";
			$rowsx1.="<td align=left>".$nmkar[$kary]."</td>";
			$blokx1=array();
			if(isset($Hektarpanenx[$tglpnn])){
				foreach($Hektarpanenx[$tglpnn] as $kdblokx => $lstx){
					if(isset($lstx[$kary])){
						$blokx1[]=$nmorg[$kdblokx];
					}
				}
			}
			$rowsx1.="<td align=center>".(count($blokx1)>0 ? implode(", ",$blokx1) : "-")."</td>";
			$rowsx1.="<td align=right>".@number_format($val,2)."</td>";
			$rowsx1.="</tr>";
			$dataxx+=1;
		}
	}
}

$rowsx2='';
$cntx2=0;
foreach($Hektarpanenx as $tglpnn => $key ){
	foreach($key as $kdblok => $key2 ){
		foreach ($key2 as $kary => $val) {
			if($datapanentgl[$tglpnn][$kary]>0 and !isset($datapanentglxz[$tglpnn][$kary][$kdblok])){
				$rowsx2.="<tr class=rowcontent>";
				$rowsx2.="<td align=center nowrap>".tanggalnormal($tglpnn)."</td>";
				$rowsx2.="<td align=center>".$nikkar[$kary]."</td>";
				$rowsx2.="<td align=left>".$nmkar[$kary]."</td>";
				$rowsx2.="<td align=center>".$nmorg[$kdblok]."</td>";
				$rowsx2.="<td align=right>".@number_format($val,2)."</td>";
				$rowsx2.="</tr>";
				$cntx2+=1;
			}
		}
	}
}

if($dataxx>0){
	$tabval.="<table class=sortable width=700px cellspacing=1 cellpadding=3 $brd>";
	$tabval.="<thead><tr class=rowheader><td align='center' colspan='5'>HA Panen Yang Tidak Memiliki Janjang dan Brondolan Dalam Keseluruhan Tanggal (".$dataxx." data)</td></tr>
		<tr class=rowheader>";
	$tabval.="<td align=center width=100px>Tanggal Panen</td>
		<td align=center width=120px>NIK</td>
		<td align=center width=200px>Nama Karyawan</td>
		<td align=center width=140px>Blok</td>
		<td align=center width=75px>HA</td>";
	$tabval.="</tr></thead><tbody>".$rowsx1."</tbody></table><div style=clear:both></div><hr>";
}


if($cntx2>0){
	$tab.="<table class=sortable width=700px cellspacing=1 cellpadding=3 $brd>";
	$tab.="<thead><tr class=rowheader><td align='center' colspan='5'>HA Panen Janjang 0 dan Brondolan 0 Tapi Memiliki Janjang dan Brondolan di Blok Lain (".$cntx2." data)</td></tr>
		<tr class=rowheader>";
	$tab.="<td align=center width=100px>Tanggal Panen</td>
		<td align=center width=120px>NIK</td>
		<td align=center width=200px>Nama Karyawan</td>
		<td align=center width=120px>BLOK</td>
		<td align=center width=75px>HA</td>";
	$tab.="</tr></thead><tbody>".$rowsx2."</tbody></table><div style=clear:both></div><hr>";
}

// $tab.="</table><div style=clear:both></div><hr>";

$sDenda = "SELECT id AS nourut, kodedenda, deskripsi, status FROM ".$dbname.".kebun_5kodedendapanen order by id asc";
$rDenda = fetchData($sDenda);
$kodeurut= array();
foreach ($rDenda as $val) {
	$kodeurut[$val['nourut']]=$val['kodedenda'];
}

$sDenda = "SELECT kodeorg, kodedenda, denda FROM ".$dbname.".kebun_5dendapanen where kodeorg in (".$sqlUnitIn.") order by kodedenda asc";
$rDenda = fetchData($sDenda);
$pengalidendaU= array();
foreach ($rDenda as $val) {
	$pengalidendaU[$val['kodeorg']][$val['kodedenda']]=$val['denda'];
}
$pengalidenda=isset($pengalidendaU[$unit]) ? $pengalidendaU[$unit] : array();


$dendapanen=array();
$str = "select * from ".$dbname.".kebun_rekapmutuhancakpanen where tanggal between '".$tgl1."' and '".$tgl2."' and left(kodeorg,4) in (".$sqlUnitIn.") ";
$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	// if($bar['tanggal']=='2024-08-01' and $bar['nik']=='0000000762'){
	// 	echo '1$'.$bar['penalti1'].'###'.$kodeurut['1'].'###'.$pengalidenda[$kodeurut['1']].'=='.($bar['penalti1']*$pengalidenda[$kodeurut['1']]).'<br>';
	// 	echo '2$'.$bar['penalti2'].'###'.$kodeurut['2'].'###'.$pengalidenda[$kodeurut['2']].'=='.($bar['penalti2']*$pengalidenda[$kodeurut['2']]).'<br>';
	// 	echo '3$'.$bar['penalti3'].'###'.$kodeurut['3'].'###'.$pengalidenda[$kodeurut['3']].'=='.($bar['penalti3']*$pengalidenda[$kodeurut['3']]).'<br>';
	// 	echo '4$'.$bar['penalti4'].'###'.$kodeurut['4'].'###'.$pengalidenda[$kodeurut['4']].'=='.($bar['penalti4']*$pengalidenda[$kodeurut['4']]).'<br>';
	// 	echo '5$'.$bar['penalti5'].'###'.$kodeurut['5'].'###'.$pengalidenda[$kodeurut['5']].'=='.($bar['penalti5']*$pengalidenda[$kodeurut['5']]).'<br>';
	// 	echo '6$'.$bar['penalti6'].'###'.$kodeurut['6'].'###'.$pengalidenda[$kodeurut['6']].'=='.($bar['penalti6']*$pengalidenda[$kodeurut['6']]).'<br>';
	// 	echo '7$'.$bar['penalti7'].'###'.$kodeurut['7'].'###'.$pengalidenda[$kodeurut['7']].'=='.($bar['penalti7']*$pengalidenda[$kodeurut['7']]).'<br>';
	// 	echo '8$'.$bar['penalti8'].'###'.$kodeurut['8'].'###'.$pengalidenda[$kodeurut['8']].'=='.($bar['penalti8']*$pengalidenda[$kodeurut['8']]).'<br>';
	// 	echo '9$'.$bar['penalti9'].'###'.$kodeurut['9'].'###'.$pengalidenda[$kodeurut['9']].'=='.($bar['penalti9']*$pengalidenda[$kodeurut['9']]).'<br>';
	// 	echo '10$'.$bar['penalti10'].'###'.$kodeurut['10'].'###'.$pengalidenda[$kodeurut['10']].'=='.($bar['penalti10']*$pengalidenda[$kodeurut['10']]).'<br>';
	// 	echo '11$'.$bar['penalti11'].'###'.$kodeurut['11'].'###'.$pengalidenda[$kodeurut['11']].'=='.($bar['penalti11']*$pengalidenda[$kodeurut['11']]).'<br>';
	// 	echo '12$'.$bar['penalti12'].'###'.$kodeurut['12'].'###'.$pengalidenda[$kodeurut['12']].'=='.($bar['penalti12']*$pengalidenda[$kodeurut['12']]).'<br>';
	// }

	$pengalidenda=isset($pengalidendaU[substr($bar['kodeorg'],0,4)]) ? $pengalidendaU[substr($bar['kodeorg'],0,4)] : array();
	$dendapanen[$bar['tanggal']][$bar['nik']]+=(($bar['penalti1']*$pengalidenda[$kodeurut['1']])+($bar['penalti2']*$pengalidenda[$kodeurut['2']])+($bar['penalti3']*$pengalidenda[$kodeurut['3']])+($bar['penalti4']*$pengalidenda[$kodeurut['4']])+($bar['penalti5']*$pengalidenda[$kodeurut['5']])+($bar['penalti6']*$pengalidenda[$kodeurut['6']])+($bar['penalti7']*$pengalidenda[$kodeurut['7']])+($bar['penalti8']*$pengalidenda[$kodeurut['8']])+($bar['penalti9']*$pengalidenda[$kodeurut['9']])+($bar['penalti10']*$pengalidenda[$kodeurut['10']])+($bar['penalti11']*$pengalidenda[$kodeurut['11']])+($bar['penalti12']*$pengalidenda[$kodeurut['12']]));

	// if($bar['tanggal']=='2024-08-01' and $bar['nik']=='0000000762'){
	// 	echo '<pre>';
	// 	print_r($dendapanen);
	// 	echo '</pre>';
	// }
	// $Hektarpanen[$bar['tanggal']][$bar['nik']]+=$bar['hapanen'];
	// $Hektarpanenx[$bar['kodeorg']][$bar['tanggal']][$bar['nik']]+=$bar['hapanen'];
}

//print_r($basiskg);
#ambil data denda mutubuah
// $str = "select * from ".$dbname.".kebun_prestasi_vw where tanggal between '".$tgl1."' and '".$tgl2."' and kodeorg like '".$unit."%'";
// $res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
// $res->setFetchMode(PDO::FETCH_ASSOC);
// while($bar=$res->fetch()){
// 	$dendapanen[$bar['tanggal']][$bar['karyawanid']]+=$bar['rupiahpenalty'];
// }

#ambil basis wb
$str = "select * from ".$dbname.".kebun_5basispanen2 where tahun<='".$prd."' and posting='1'";
$res = fetchdata($str);


// $str = "select * from ".$dbname.".kebun_5basispanen2 where 1=1 and tahun='".$prd."' and posting='1'";
// $jlhbss = count(fetchdata($str));
// if($jlhbss==0){
	$str="select * from ".$dbname.".kebun_5basispanen2 where 1=1 and tahun<='".$prd."'  and posting='1' order by tahun asc";	
//}

$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$res->setFetchMode(PDO::FETCH_ASSOC);
while($bar=$res->fetch()){
	$basiskg[$bar['kodeorg']][$bar['tipehari']][$bar['tipebuah']]=$bar['basis'];
	$basisha[$bar['kodeorg']][$bar['tipehari']][$bar['tipebuah']]=$bar['basisha'];
	$rplb1[$bar['kodeorg']][$bar['tipehari']][$bar['tipebuah']]=$bar['premilebihbasis'];
	$rpbrd[$bar['kodeorg']][$bar['tipehari']][$bar['tipebuah']]=$bar['premibrondolan'];
	
	$blnbasispanen=$bar['tahun'];
}
// echo '<pre>';
// print_r($basiskg);
// echo '<pre>';
// echo '------------------';
// echo '<pre>';
// print_r($basisha);
// echo '<pre>';
#cek transaksi spb belum posting
$row='';
$w="";
$w=" and tanggalpanen between '".$tgl1."' and '".$tgl2."'";
$str="select distinct(tanggal),a.nospb from ".$dbname.".kebun_spbht a left join ".$dbname.".kebun_spbdt b on a.nospb=b.nospb 
	where 1=1 ".$w." and (".$sqlSpbUnit.") and a.posting='0' and a.tujuan!='4'";
// echo $str;
$res=fetchdata($str);
$row=count($res);
$ttp=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$ttp->setFetchMode(PDO::FETCH_ASSOC);
while ($dspb = $ttp->fetch()) {
	$tglx[substr($dspb['tanggal'],8,2)]=substr($dspb['tanggal'],8,2);
	if (!empty($dspb['nospb'])) {
		$notes['spb'][$dspb['nospb']]=$dspb['nospb'];
		$cek = 1;
	}
}

#cek keg panen blm posting
$w="";
$w=" and a.tanggal between '".$tgl1."' and '".$tgl2."'";
$str="select distinct(notransaksi) as notransaksi, a.tanggal from ".$dbname.".kebun_prestasi_vs_hk a  
where 1=1 ".$w." and unit in (".$sqlUnitIn.") and left(kodeorg,6) in (".$sqlDivIn.") and jurnal='0' and notransaksi like '%/PNN/%' ";
$res=fetchdata($str);
$rowp=count($res);
$ttp=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
$ttp->setFetchMode(PDO::FETCH_ASSOC);
while ($dspbx = $ttp->fetch()) {
		$notes['panen'][$dspbx['notransaksi']]=$dspbx['tanggal'];
	$tglxp[substr($dspbx['tanggal'],8,2)]=substr($dspbx['tanggal'],8,2);
	if (!empty($dspb['notransaksi'])) {

		$cek = 1;
	}
}

#cek HA panen dan mutu hancak panen sudah diposting
$cekhapost=0;
$cekmutupost=0;
$qh="select tanggal, nikmandor from ".$dbname.".kebun_rekaphancakpanen where tanggal between '".$tgl1."' and '".$tgl2."' and left(kodeorg,6) in (".$sqlDivIn.") and posting<>'1' group by tanggal, nikmandor order by tanggal asc, nikmandor asc";
foreach(fetchdata($qh) as $v){
	$notes['hapost'][$v['tanggal'].'|'.$v['nikmandor']]=array($v['tanggal'],$v['nikmandor']);
	$cekhapost=1;
}
if(isset($karyawanid) and count($karyawanid)>0){
	$qm="select tanggal, nikmandor from ".$dbname.".kebun_rekapmutuhancakpanen where tanggal between '".$tgl1."' and '".$tgl2."' and left(kodeorg,4) in (".$sqlUnitIn.") and nik in ('".implode("','",array_keys($karyawanid))."') and posting<>'1' group by tanggal, nikmandor order by tanggal asc, nikmandor asc";
	foreach(fetchdata($qm) as $v){
		$notes['mutupost'][$v['tanggal'].'|'.$v['nikmandor']]=array($v['tanggal'],$v['nikmandor']);
		$cekmutupost=1;
	}
}

if(count($kgwbnetto)==0){
	exit('Warning : Data kosong, cek SPB apakah sudah di posting ?');
}
	$stream='';
	if($tahap=='1'){
		$nomor="001";
	}elseif($tahap=='2'){
		$nomor="002";
	}else{
		$nomor="003";
	}

// if($proses != 'excel'){
	
	
	$tab.="<table class=sortable width=700px cellspacing=1 cellpadding=3 $brd>";
	$tab.="<thead><tr class=rowheader><td align=center colspan=7>Rekap BJR per SPB</td></tr><tr class=rowheader>";
	$tab.="<td align=center width=150px>No.SPB</td>
			  <td align=center width=95px>Tanggal Panen</td>
			  <td align=center width=80px>BLOK</td>
			  <td align=center width=70px>BASIS</td>
			  <td align=center width=80px>JJG</td>
			  <td align=center width=70px>BJR</td>
			  <td align=center width=140px>Kg PKS Setelah Pot Brondol</td>";
	// $jt=0;
	// foreach($arrtopo as $topografi){
	// 	$jt++;
	// 	$tab.="<td align=center colspan=4>".$optTopografi[$topografi]."</td>";
	// }

	$tab.="</tr>";
	$tab.="</thead>";
	$bjrspb=array();
	foreach(@$ttwb as $nospb => $key1){
		foreach ($key1 as $tglpanen => $key2) {
			foreach ($key2 as $blok => $key3) {
				foreach ($key3 as $basisx => $value) {
					if($kgwbnetto[$nospb][$tglpanen][$blok][$basisx]>0 and $jjgkirim[$nospb][$tglpanen][$blok][$basisx]>0){
						$bjrspb[$nospb][$tglpanen][$blok][$basisx]=$kgwbnetto[$nospb][$tglpanen][$blok][$basisx]/$jjgkirim[$nospb][$tglpanen][$blok][$basisx];
					}else{
						$bjrspb[$nospb][$tglpanen][$blok][$basisx]=0;
					}

					$tab.="<tr class=rowcontent>";
					$tab.="<td align=center nowrap>".$nospb."</td>";
					$tab.="<td align=center nowrap>".tanggalnormal($tglpanen)."</td>";
					$tab.="<td align=center>".$nmorg[$blok]."</td>";
					$tab.="<td align=center>".$basisx."</td>";
					$tab.="<td align=right>".@number_format($jjgkirim[$nospb][$tglpanen][$blok][$basisx],2)."</td>";
					$tab.="<td align=right>".@number_format($bjrspb[$nospb][$tglpanen][$blok][$basisx],2)."</td>";
					$tab.="<td align=right>".@number_format($kgwbnetto[$nospb][$tglpanen][$blok][$basisx],2)."</td>";
					$tab.="</tr>";	
				}	
			}
		}
	}
		//print_r($bjrspb);
		$tab.="</table><div style=clear:both></div><hr>";
		
		
// }#tutup if proses != excel
	
	if ($proses == 'excel') {
		$mainStart=strlen($tab);
		$tab.="<table class=sortable cellspacing=1 border=1>";
	} else 	{
			$tab.="<label>Pada saat buah pemanen sudah dikirimkan seluruhnya maka Tombol proses akan muncul di bawah dan yang muncul hanya yang memiliki janjang , untuk yang hanya brondolan tidak muncul , inputkan di bkm rawat untuk rupiah nya</label>";
		$tab.="<style>#tblpremi td{white-space:nowrap;padding:2px 5px}#tblpremi th{white-space:normal;padding:3px 5px;vertical-align:middle}</style>";
			$tab.="<div class=table-scroll><table class=sortable id=tblpremi cellspacing=1>";
	}
	$tab.="<thead>";
	$tab.="<tr class=rowheader>";
		$tab.="<th align=center>".$_SESSION['lang']['nourut']."</th>";
		$tab.="<th align=center>Tanggal Panen</th>";
		$tab.="<th align=center>No.SPB</th>";
		$tab.="<th align=center>".$_SESSION['lang']['mandor']."</th>";
		$tab.="<th align=center>".$_SESSION['lang']['kerani']."</th>";
		$tab.="<th align=center>".$_SESSION['lang']['nik2']."</th>";
		$tab.="<th align=center>".$_SESSION['lang']['namakaryawan']."</th>";
		$tab.="<th align=center>".$_SESSION['lang']['blok']."</th>";
		$tab.="<th align=center>HA Panen</th>";
		$tab.="<th align=center>".$_SESSION['lang']['jjg']." Buah Besar</th>";
		$tab.="<th align=center>".$_SESSION['lang']['bjr']."</th>";
		$tab.="<th align=center>Total Kg</th>";
		$tab.="<th align=center>Total Kg + Brondolan</th>";
		$tab.="<th align=center>".$_SESSION['lang']['basic']." Kg</th>";
		$tab.="<th align=center> Proporsi Basis ".$_SESSION['lang']['basic']." Kg</th>";
		$tab.="<th align=center>HK</th>";
		$tab.="<th align=center>Rp. Upah</th>";
		$tab.="<th align=center>POT.HK</th>";
		$tab.="<th align=center>Rp. POT.Upah</th>";
		$tab.="<th align=center>Lebih Basis</th>";
		$tab.="<th align=center>Rp. Lebih Basis</th>";
		$tab.="<th align=center>".$_SESSION['lang']['jjg']." Buah Kecil</th>";
		$tab.="<th align=center>".$_SESSION['lang']['bjr']."</th>";
		$tab.="<th align=center>Total Kg</th>";
		$tab.="<th align=center>Total Kg + Brondolan</th>";
		$tab.="<th align=center>".$_SESSION['lang']['basic']." Kg</th>";
		$tab.="<th align=center> Proporsi Basis ".$_SESSION['lang']['basic']." Kg</th>";
		$tab.="<th align=center>HK</th>";
		$tab.="<th align=center>Rp. Upah</th>";
		$tab.="<th align=center>POT.HK</th>";
		$tab.="<th align=center>Rp. POT.Upah</th>";
		$tab.="<th align=center>Lebih Basis</th>";
		$tab.="<th align=center>Rp. Lebih Basis</th>";
		$tab.="<th align=center>".$_SESSION['lang']['brondol']." Kg</th>";
		$tab.="<th align=center>Rp. ".$_SESSION['lang']['brondol']."</th>";
		$tab.="<th align=center>".$_SESSION['lang']['denda']." panen</th>";
		$tab.="<th align=center>".$_SESSION['lang']['total']."</th>";
	$tab.="</tr>";
	$tab.="</thead>";
	
	
	// echo "<pre>";
	// print_r([$list]);
	// echo "</pre>";
	//$sql = "select * from ".$dbname.".kebun_5basispanen where kodeorg='".$unit."' and batasbawah <= '".$kgkirim."' and batasatas >= '".$kgkirim."' and tanggalberlaku <='".$tglpnn."' order by batasatas desc limit 1";
	//$recal='recal';
	if($recal!='recal'){		
		$_SESSION['temppnn']=array();
	}
	
	
	// echo "<pre>";
	// print_r($kgwb);
	// echo "</pre>";
	
	// exit();
	
	
	
	
	$nokar=0;
	$color='';$bjr=$kgkirim=0;
	$counthkpanen=array();
	@$no=$bjr=$ttlrplb1=$ttlrplb2=0;
	$jlhblktk=$rptopoperkary=0;
	$sttljjg=$sttlkgkirim=$persentasekarybrond=$persentasekary=$persentasekarykg=$persentasekarykg2=$persentasekary2=$persentasekarytotbrond=$persentasekarytot=$persentasekarytotkg=$persentasekarytotkg2=$persentasekarytot2=$basispanentotal=$countbasispanen=array();
	$datamasukke2=array();
	$listbrondolx=array();
	foreach($list2 as $tglpnn => $key ){
			$jenispremi = getjenisharikerja($unit,$tglpnn);
			if($jenispremi=='JUMAT'){
				$jenispremi='KERJA';
			}
		foreach ($key as $kary=> $key2) {
			foreach($key2 as $nospb => $key3){
				foreach($key3 as $mdr => $key4){
						foreach($key4 as $krn => $key5){
							foreach($key5 as $kdblok => $jjgbuahbesar){
									$datamasukke2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]=0;
									if(!isset($kgwbnetto[$nospb][$tglpnn][$kdblok])){
										$notes['spbblok'][$nospb.'|'.$kdblok.'|'.$tglpnn.'|'.$kary]=array($nospb,$kdblok,$tglpnn,$kary);
										$cek=1;
									}
									$counthkpanen[$tglpnn][$kary]+=1;
								if($jenispremi=='LIBUR' and $basiskg[$kdblok][$jenispremi]['BESAR']==0){
									if($jjgbuahbesar>0){
										$listbrondolzx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]=$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];

										$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= ($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondolzx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$persentasekarytotkg[$tglpnn][$kary]+= ($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondolzx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$listbrondolzx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]=0;
									}else{
										$listbrondolzx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]=$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= 0;
										$persentasekarytotkg[$tglpnn][$kary]+= 0;
									}
								}else{

									if(($jjgbuahbesar+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok])>0){
										$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= ($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR']);
									 	$persentasekary[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= (($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])/$basiskg[$kdblok][$jenispremi]['BESAR']);
									 	$persentasekarytot[$tglpnn][$kary]+= (($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])/$basiskg[$kdblok][$jenispremi]['BESAR']);
									 	$persentasekarytotkg[$tglpnn][$kary]+= ($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR']);
										$basispanentotal[$tglpnn][$kary]['BESAR']+=$basiskg[$kdblok][$jenispremi]['BESAR'];
										$countbasispanen[$tglpnn][$kary]['BESAR']+=1;

										$persentasekarybrond[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= (($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]);

										$persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= ((($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok])/$basiskg[$kdblok][$jenispremi]['BESAR']);
										$persentasekarytotbrond[$tglpnn][$kary]+=$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$persentasekarytot2[$tglpnn][$kary]+= ((($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok])/$basiskg[$kdblok][$jenispremi]['BESAR']);
												
										$persentasekarytotkg2[$tglpnn][$kary]+=(($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]);

										$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= $listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]=0;
									}else{
										$persentasekary[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= 0;
										$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']= 0;
									 	$persentasekarytot[$tglpnn][$kary]+= 0;
									 	$persentasekarytotkg[$tglpnn][$kary]+= 0;

									 	$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=0;
										$persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=0;
										$persentasekarybrond[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=0;
										$persentasekarytot2[$tglpnn][$kary]+=0;
										$persentasekarytotkg2[$tglpnn][$kary]+=0;
										$persentasekarytotbrond[$tglpnn][$kary]+=0;
									}
									

									// echo $basiskg[$kdblok][$jenispremi]['BESAR']."<br>";
									// echo $bjrspb[$tglpnn][$kdblok]."<br>";
									// echo "====".$jjgbuahbesar."<br>";
									// exit("warning");
									


									// if($nospb=='0011/PPPE/08/2024' and $kary=='0000000777'){
									// 	echo '1#'.$kdblok.'#'.$jenispremi.'#'.$persentasekary[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR'].'<br>';
									// 	echo '1#'.$kdblok.'#'.$jenispremi.'#'.$persentasekarytot[$tglpnn][$kary].'<br>';
									// 	echo '1#'.$kdblok.'#'.$jenispremi.'#'.$basisha[$kdblok][$jenispremi]['BESAR'].'<br>';
									// }
								}

								if($jenispremi=='LIBUR' and $basiskg[$kdblok][$jenispremi]['KECIL']==0){
									$jjgbuahkecil=0;
									$jjgbuahkecil=$listkecil2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
									if($jjgbuahkecil>0){
										$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= ($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondolzx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$persentasekarytotkg[$tglpnn][$kary]+= ($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondolzx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
									}else{
										$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= 0;
										$persentasekarytotkg[$tglpnn][$kary]+= 0;
									}
								}else{
									$jjgbuahkecil=0;
									$jjgbuahkecil=$listkecil2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
									if(($jjgbuahkecil+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok])>0){
									 	$persentasekary[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= (($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])/$basiskg[$kdblok][$jenispremi]['KECIL']);
									 	$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= ($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL']);
									 	$persentasekarytot[$tglpnn][$kary]+= (($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])/$basiskg[$kdblok][$jenispremi]['KECIL']);
									 	$persentasekarytotkg[$tglpnn][$kary]+= ($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL']);
									 	$basispanentotal[$tglpnn][$kary]['KECIL']+=$basiskg[$kdblok][$jenispremi]['KECIL'];
										$countbasispanen[$tglpnn][$kary]['KECIL']+=1;

										$persentasekarybrond[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']=$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];

										$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= (($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]);

										$persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= ((($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok])/$basiskg[$kdblok][$jenispremi]['KECIL']);

										$persentasekarytotbrond[$tglpnn][$kary]+=$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$persentasekarytot2[$tglpnn][$kary]+= ((($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok])/$basiskg[$kdblok][$jenispremi]['KECIL']);
										$persentasekarytotkg2[$tglpnn][$kary]+= (($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]);
										$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= $listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]=0;
									}else{
										$persentasekary[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= 0;
										$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= 0;
									 	$persentasekarytot[$tglpnn][$kary]+= 0;
									 	$persentasekarytotkg[$tglpnn][$kary]+= 0;

									 	$persentasekarybrond[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']=0;
										$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']=0;
										$persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']+=0;
										$persentasekarytot2[$tglpnn][$kary]+=0;
										$persentasekarytotbrond[$tglpnn][$kary]+=0;
										$persentasekarytotkg2[$tglpnn][$kary]+=0;
									}
								}
							}
						}
					}
				}
			}
			
		}

	
//exit('error');
		
	#HK premi pemanen yang SUDAH tersimpan di unit/divisi lain pada tanggal yang sama (batas 1 HK per orang per tanggal lintas transaksi).
	#Transaksi unit+divisi+periode ini tidak dihitung karena akan diganti oleh hasil proses ini.
	$hkLain=array();
	if(!empty($karyawanid) and is_array($karyawanid)){
		$strHkLain="select tanggalpanen, karyawanid, sum(hkbuahbesar+hkbuahkecil) as hk from ".$dbname.".kebun_3premipemanen
			where tanggalpanen between '".$tgl1."' and '".$tgl2."' and karyawanid in ('".implode("','",array_keys($karyawanid))."')
			and not (kodeorg='".$unit."' and divisi='".$afd."' and periode='".$prd."')
			group by tanggalpanen, karyawanid";
		$resHkLain=$owlPDO->query($strHkLain);
		if($resHkLain){
			$resHkLain->setFetchMode(PDO::FETCH_ASSOC);
			while($barHkLain=$resHkLain->fetch()){
				$hkLain[$barHkLain['tanggalpanen']][$barHkLain['karyawanid']]=(float)$barHkLain['hk'];
			}
		}
	}

	$cekbasis=0;
	$tglTot=array();
	$tglNan=array();
	#urutan kolom angka pada baris sub total (null = kolom kosong)
	$totCols=array('sbtthektarpanenkary','sbttjjgbuahbesar',null,'sbttkgbuahbesar','sbttkgbrondbuahbesar',null,null,'sbtthkkaryawanbesar','sbtthkkupaharyawanbesar','sbtthkkaryawanbesarpot','sbtthkkupaharyawanbesarpot','sbttkglbbuahbesar','sbttrplbbssbesar','sbttjjgbuahkecil',null,'sbttkgbuahkecil','sbttkgbrondbuahkecil',null,null,'sbtthkkaryawankecil','sbtthkkupaharyawankecil','sbtthkkaryawankecilpot','sbtthkkupaharyawankecilpot','sbttkglbbuahkecil','sbttrplbbsskecil','sbttbrondolkg','sbttrpbrondolkg','sbttdendapanenkary','sbtthtotaldapatpanenkary');
	$cekbasisblok=$basisbaru=array();
	foreach($list2 as $tglpnn => $key ){
			$jenispremi = getjenisharikerja($unit,$tglpnn);
			if($jenispremi=='JUMAT'){
				$jenispremi='KERJA';
			}
		foreach ($key as $kary => $key2) {
			foreach($key2 as $nospb => $key3){
				foreach($key3 as $mdr => $key4){
						foreach($key4 as $krn => $key5){
							foreach($key5 as $kdblok => $jjgbuahbesar){
							$counthkpanenx[$tglpnn][$kary]+=1;
										// if(@$basiskg[$tt][$optkodetopo[$kdblok]]==''){
										
										// }
										@$no+=1;
										$nokar+=1;
										
										/* if(substr($tglpnn,0,7)!=$prd){
											$bjr=$kgwblalu[$tt][$tglpnn]/$jjgpertt[$tt][$tglpnn][$topografi];
											$color=" style=background-color:yellow";
										}else{
											@$bjr=$kgwb[$tt][$tglpnn]/$jjgpertt[$tt][$tglpnn][$topografi];
											$color='';
										} */
										

										$color='';
										
										//$kgkirim=$kgwb[$tt][$tglpnn][$kdblok][$nospb];
										
										$i = "style=display:none";
										
										
										$notr2 = str_replace("-","",$tglpnn)."/".$afd."/PNN02/".$nomor;
										$tab.="<tr class=rowcontent ".$color." id=row".$no.">";	
										if($proses!='excel'){
											$tab.="<td align=center style=display:none><input disabled class=myinputtext style=width:160px;display:none value='".$notr2."' id=notransaksi_".$no."></td>";
										}	
										$tab.="<td align=center>".$nokar."</td>";
										$tab.="<td id=tglpnn_".$no." align=center>".$tglpnn."</td>";
										$tab.="<td id=nospb_".$no." align=center>".$nospb."</td>";
										if($proses!='excel'){
											$tab.="<td id=rowmdr_".$no." ".$i.">".$mdr."</td>";
											$tab.="<td id=rowkrn_".$no." ".$i.">".$krn."</td>";
											$tab.="<td id=rowkary_".$no." ".$i.">".$kary."</td>";
											$tab.="<td hidden id=rowblok_".$no.">".$kdblok."</td>";
										}
										
										
										
										$upah1hk=getUpahKary(substr($tglpnn, 0,7),$kary);
										//$persentase= (($jjgbuahbesar*$bjrspb[$tglpnn][$kdblok])/$basiskg[$kdblok][$jenispremi]['KECIL']);
										//$kglbbesar    = (($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]) - $basiskg[$kdblok][$jenispremi]['BESAR']);
										$HKbesar=0; 
										$HKbesarpot=0; 
										if(!isset($hkpanen[$tglpnn][$kary])){
											$hkpanen[$tglpnn][$kary]=0;
										}
									if($jenispremi=='LIBUR' and $basiskg[$kdblok][$jenispremi]['BESAR']==0){
										$HKbesar=0;
										$HKbesarpot=0;
										$kglbbesar= ($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR']);
									}else{
										if($persentasekarytot[$tglpnn][$kary]<1){
											$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=0;
											$HKbesar=0;
											$HKbesarpot=0;
											$kglbbesar=0;
											@$sbttkglbbuahbesar[$tglpnn][$kary]+=$kglbbesar;
												if($persentasekarytot2[$tglpnn][$kary]<1){
													if(getkary($kary,'tipekaryawan')!='4'){
														$HKbesar=($persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytot2[$tglpnn][$kary]*1);

														$hkpanen[$tglpnn][$kary]+=$HKbesar;
														if($hkpanen[$tglpnn][$kary]>1){
															$lebih=$hkpanen[$tglpnn][$kary]-1;
															$hkpanen[$tglpnn][$kary]=1;
															$HKbesar=$HKbesar-$lebih;
														}
														$HKbesarpot=($persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytot2[$tglpnn][$kary]*(1-($persentasekarytot2[$tglpnn][$kary])));
														$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=0;
													}else{
														$HKbesar=($persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytot2[$tglpnn][$kary]*$persentasekarytot2[$tglpnn][$kary]);
													}
													$basisbaru['BESAR']=(($persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytotkg2[$tglpnn][$kary])*$basiskg[$kdblok][$jenispremi]['BESAR']);
													$kglbbesar=0;
													@$sbttkglbbuahbesar[$tglpnn][$kary]+=$kglbbesar;
												}else{
													$HKbesar=($persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytotkg2[$tglpnn][$kary]);
													$basisbaru['BESAR']=(($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytotkg[$tglpnn][$kary])*$persentasekarytotkg[$tglpnn][$kary])+((($persentasekarytotkg2[$tglpnn][$kary]/$persentasekarytot2[$tglpnn][$kary])-$persentasekarytotkg[$tglpnn][$kary])*($persentasekarybrond[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytotbrond[$tglpnn][$kary]));

													$kglbbesar=0;
													$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']-$basisbaru['BESAR']-$kglbbesar;
												    @$sbttkglbbuahbesar[$tglpnn][$kary]+=$kglbbesar;

													


												}

										}else{
											$HKbesar=0;
											$HKbesarpot=0;
											$kglbbesar=0;
											@$sbttkglbbuahbesar[$tglpnn][$kary]+=$kglbbesar;
												    $HKbesar=($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytotkg[$tglpnn][$kary]);
													$basisbaru['BESAR']=(($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytotkg[$tglpnn][$kary])*($persentasekarytotkg2[$tglpnn][$kary]/$persentasekarytot2[$tglpnn][$kary]));
													$kglbbesar    = (($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR']) - $basisbaru['BESAR']);
													if($kglbbesar<=0){
														$kglbbesar=0;
													}
													$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']-$basisbaru['BESAR']-$kglbbesar;
												//@$sbttkglbbuahbesar[$tglpnn][$kary]=$kglbbesar;

												$hkpanen[$tglpnn][$kary]+=$HKbesar;

												if($hkpanen[$tglpnn][$kary]>1){
														$lebih=$hkpanen[$tglpnn][$kary]-1;
														$hkpanen[$tglpnn][$kary]=1;
														$HKbesar=$HKbesar-$lebih;
													}

											

											
										}
									}
										

													// if($nospb=='0011/PPPE/08/2024' and $kary=='0000000777' and getkary($kary,'tipekaryawan')!='4'){
													// 	echo '1#'.$persentasekary[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR'].'<br>';
													// 	echo '1#'.$persentasekarytot[$tglpnn][$kary].'<br>';
													// 	echo '1#'.(1-($hektarbesar/$basisha[$kdblok][$jenispremi]['BESAR'])).'<br>';
													// }

													// if($nospb=='0011/PPPE/08/2024' and $kary=='0000000777' and getkary($kary,'tipekaryawan')=='4'){
													// 	echo '2#'.$persentasekary[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR'].'<br>';
													// 	echo '2#'.$persentasekarytot[$tglpnn][$kary].'<br>';
													// 	echo '2#'.($hektarbesar/$basisha[$kdblok][$jenispremi]['BESAR']).'<br>';
													// }

										if(is_nan($HKbesar) and !isset($cekbasisblok[$kdblok]['BESAR'][$tglpnn][$kary])){
											$notes['basis'][$kdblok.'|Besar|'.$tglpnn.'|'.$kary]=array($kdblok,'Besar',$tglpnn,$kary,$jenispremi);
											$cekbasis=1;
											$cekbasisblok[$kdblok]['BESAR'][$tglpnn][$kary]=1;
										}

										$HKkecil=0; 
										$HKkecilpot=0; 
										$jjgbuahkecil=0;
										$jjgbuahkecil=$listkecil2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										if(!isset($hkpanen[$tglpnn][$kary])){
											$hkpanen[$tglpnn][$kary]=0;
										}

									if($jenispremi=='LIBUR' and $basiskg[$kdblok][$jenispremi]['KECIL']==0){
										$HKkecil=0;
										$HKkecilpot=0;
										$kglbkecil= ($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL']);
									}else{
										if($persentasekarytot[$tglpnn][$kary]<1){
											$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']=0;
											$HKkecil=0;
											$kglbkecil=0;
											$HKkecilpot=0;
											@$sbttkglbbuahkecil[$tglpnn][$kary]+=$kglbkecil;
												if($persentasekarytot2[$tglpnn][$kary]<1){
													if(getkary($kary,'tipekaryawan')!='4'){
													$HKkecil=($persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytot2[$tglpnn][$kary]*1);

													$hkpanen[$tglpnn][$kary]+=$HKkecil;
													if($hkpanen[$tglpnn][$kary]>1){
														$lebih=$hkpanen[$tglpnn][$kary]-1;
														$hkpanen[$tglpnn][$kary]=1;
														$HKkecil=$HKkecil-$lebih;
													}
													$HKkecilpot=($persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytot2[$tglpnn][$kary]*(1-($persentasekarytot2[$tglpnn][$kary])));
													}else{
														$HKkecil=($persentasekary2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytot2[$tglpnn][$kary]*$persentasekarytot2[$tglpnn][$kary]);
													}
													$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']=0;
													$kglbkecil=0;
													$basisbaru['KECIL']=(($persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotkg2[$tglpnn][$kary])*$basiskg[$kdblok][$jenispremi]['KECIL']);
													@$sbttkglbbuahkecil[$tglpnn][$kary]+=$kglbkecil;
												}else{
													$HKkecil=($persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotkg2[$tglpnn][$kary]);
													$basisbaru['KECIL']=(($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotkg[$tglpnn][$kary])*$persentasekarytotkg[$tglpnn][$kary])+((($persentasekarytotkg2[$tglpnn][$kary]/$persentasekarytot2[$tglpnn][$kary])-$persentasekarytotkg[$tglpnn][$kary])*($persentasekarybrond[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotbrond[$tglpnn][$kary]));

													$kglbkecil=0;
													$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']= $persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']-$basisbaru['KECIL']-$kglbkecil;
													@$sbttkglbbuahkecil[$tglpnn][$kary]+=$kglbkecil;



												}

										}else{
											$HKkecil=0;
											$kglbkecil=0;
											$HKkecilpot=0;
											@$sbttkglbbuahkecil[$tglpnn][$kary]+=$kglbkecil;
												$HKkecil=($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotkg[$tglpnn][$kary]);
													$basisbaru['KECIL']=(($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotkg[$tglpnn][$kary])*($persentasekarytotkg2[$tglpnn][$kary]/$persentasekarytot2[$tglpnn][$kary]));
													$kglbkecil    = (($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL']) - $basisbaru['KECIL']);

												if($kglbkecil<=0){
													$kglbkecil=0;
												}

												$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']=$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']-$basisbaru['KECIL']-$kglbkecil;

												@$sbttkglbbuahkecil[$tglpnn][$kary]+=$kglbkecil;

													$hkpanen[$tglpnn][$kary]+=$HKkecil;
													if($hkpanen[$tglpnn][$kary]>1){
														$lebih=$hkpanen[$tglpnn][$kary]-1;
														$hkpanen[$tglpnn][$kary]=1;
														$HKkecil=$HKkecil-$lebih;
													}
											

										}
									}

										if(is_nan($HKkecil) and !isset($cekbasisblok[$kdblok]['KECIL'][$tglpnn][$kary])){
											$notes['basis'][$kdblok.'|Kecil|'.$tglpnn.'|'.$kary]=array($kdblok,'Kecil',$tglpnn,$kary,$jenispremi);
											$cekbasis=1;
											$cekbasisblok[$kdblok]['KECIL'][$tglpnn][$kary]=1;

										}

										if($jenispremi=='LIBUR'){
											if($basiskg[$kdblok][$jenispremi]['BESAR']>0){
												$rplbbssbesar = (($kglbbesar * $rplb1[$kdblok][$jenispremi]['BESAR'])+(($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']/$persentasekarytotkg[$tglpnn][$kary])*$upah1hk));	
												$HKbesar=$HKbesarpot=$basisbaru['BESAR']=$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']=0;
											}else{
												$rplbbssbesar = (($kglbbesar * $rplb1[$kdblok][$jenispremi]['BESAR'])+($HKbesar*$upah1hk)-($HKbesarpot*$upah1hk));	
												$HKbesar=$HKbesarpot=0;
												$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]+=($listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']);
											}


											if($basiskg[$kdblok][$jenispremi]['KECIL']>0){
												$rplbbsskecil = (($kglbkecil * $rplb1[$kdblok][$jenispremi]['KECIL'])+(($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotkg[$tglpnn][$kary])*$upah1hk));	
												$HKkecil=$HKkecilpot=$basisbaru['KECIL']=$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']=0;
											}else{
												$rplbbsskecil = (($kglbkecil * $rplb1[$kdblok][$jenispremi]['KECIL'])+($HKkecil*$upah1hk)-($HKkecilpot*$upah1hk));	
												$HKkecil=$HKkecilpot=0;
												$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]+=($listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']);
											}

											$dendaproporsi=0;
											$dendaproporsi=((($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']+$persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR'])/$persentasekarytotkg[$tglpnn][$kary])*$dendapanen[$tglpnn][$kary]);
										}else{
											$rplbbssbesar = $kglbbesar * $rplb1[$kdblok][$jenispremi]['BESAR'];	
											$rplbbsskecil = $kglbkecil * $rplb1[$kdblok][$jenispremi]['KECIL'];
											$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]+=($listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']+$listbrondol2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']);
											$dendaproporsi=0;
											$dendaproporsi=((($persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']+$persentasekarykg2[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR'])/$persentasekarytotkg2[$tglpnn][$kary])*$dendapanen[$tglpnn][$kary]);
										}

										// if($kary=='0000000773' and $tglpnn=='2024-10-12'){
										// 	echo ($persentasekarykg[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']/$persentasekarytotkg[$tglpnn][$kary]).'xxx<br>';
										// 	echo ($persentasekarytotkg2[$tglpnn][$kary]/$persentasekarytot2[$tglpnn][$kary]).'yyy<br>';
										// 	echo ($persentasekarytotkg2[$tglpnn][$kary]).'yyy1<br>';
										// 	echo ($persentasekarytot2[$tglpnn][$kary]).'yyy2<br>';
										// }
										#=== Pembulatan HK dan rupiah upah ke 2 desimal, jumlah per orang per hari tetap tepat (tidak 0,99 / 1,01) ===
										#Pembulatan kumulatif per orang per tanggal: bagian tiap baris = pembulatan(jumlah berjalan) - yang sudah dibulatkan sebelumnya,
										#sehingga jumlah semua baris = pembulatan dari jumlah sebenarnya. Dihitung dalam sen (bilangan bulat) agar tidak ada selisih float.
										$rpHKbesar=$HKbesar*$upah1hk; $rpHKkecil=$HKkecil*$upah1hk; $rpHKbesarpot=$HKbesarpot*$upah1hk; $rpHKkecilpot=$HKkecilpot*$upah1hk;
										if(!is_nan($HKbesar) and !is_nan($HKkecil) and !is_nan($HKbesarpot) and !is_nan($HKkecilpot) and !is_nan($upah1hk)){
											$kunciHk=$tglpnn.'|'.$kary;
											#Sisa pembulatan mengikuti buah yang diinput: tanpa jjg buah kecil -> semua ke buah besar, tanpa jjg buah besar -> semua ke buah kecil
											$tanpaKecil=((float)$jjgbuahkecil<=0); $tanpaBesar=(!$tanpaKecil and (float)$jjgbuahbesar<=0);
											if(!isset($hkCum[$kunciHk])){
												$hkCum[$kunciHk]=array('hk'=>0,'hkr'=>0,'rp'=>0,'pot'=>0,'potr'=>0,'rpp'=>0);
											}
											#HK dibayar (besar + kecil)
											$hkCum[$kunciHk]['hk']+=($HKbesar+$HKkecil);
											$sen=(int)round($hkCum[$kunciHk]['hk']*100)-$hkCum[$kunciHk]['hkr'];
											$hkCum[$kunciHk]['hkr']+=$sen;
											$senBesar=(int)round($HKbesar*100); if($senBesar>$sen){ $senBesar=$sen; } if($tanpaKecil){ $senBesar=$sen; }elseif($tanpaBesar){ $senBesar=0; }
											$HKbesar=$senBesar/100; $HKkecil=($sen-$senBesar)/100;
											$rpSen=(int)round($hkCum[$kunciHk]['hkr']/100*$upah1hk*100)-$hkCum[$kunciHk]['rp'];
											$hkCum[$kunciHk]['rp']+=$rpSen;
											$rpSenBesar=(int)round($HKbesar*$upah1hk*100); if($rpSenBesar>$rpSen and $rpSen>=0){ $rpSenBesar=$rpSen; } if($tanpaKecil){ $rpSenBesar=$rpSen; }elseif($tanpaBesar){ $rpSenBesar=0; }
											$rpHKbesar=$rpSenBesar/100; $rpHKkecil=($rpSen-$rpSenBesar)/100;
											#HK potongan (besar + kecil)
											$hkCum[$kunciHk]['pot']+=($HKbesarpot+$HKkecilpot);
											$senP=(int)round($hkCum[$kunciHk]['pot']*100)-$hkCum[$kunciHk]['potr'];
											$hkCum[$kunciHk]['potr']+=$senP;
											$senPBesar=(int)round($HKbesarpot*100); if($senPBesar>$senP){ $senPBesar=$senP; } if($tanpaKecil){ $senPBesar=$senP; }elseif($tanpaBesar){ $senPBesar=0; }
											$HKbesarpot=$senPBesar/100; $HKkecilpot=($senP-$senPBesar)/100;
											$rpSenP=(int)round($hkCum[$kunciHk]['potr']/100*$upah1hk*100)-$hkCum[$kunciHk]['rpp'];
											$hkCum[$kunciHk]['rpp']+=$rpSenP;
											$rpSenPBesar=(int)round($HKbesarpot*$upah1hk*100); if($rpSenPBesar>$rpSenP and $rpSenP>=0){ $rpSenPBesar=$rpSenP; } if($tanpaKecil){ $rpSenPBesar=$rpSenP; }elseif($tanpaBesar){ $rpSenPBesar=0; }
											$rpHKbesarpot=$rpSenPBesar/100; $rpHKkecilpot=($rpSenP-$rpSenPBesar)/100;
											#Batas 1 HK per orang per tanggal LINTAS transaksi premi pemanen: HK yang sudah dipakai transaksi unit/divisi lain dikurangkan dari kuota.
											#Bagian yang melebihi kuota tidak dibayar sebagai HK, nilainya dipindah ke premi lebih basis supaya total rupiah tetap (sama seperti Premi BM TBS).
											if(isset($hkLain[$tglpnn][$kary]) and $hkLain[$tglpnn][$kary]>0){
												$kuotaSen=100-(int)round($hkLain[$tglpnn][$kary]*100); if($kuotaSen<0){ $kuotaSen=0; }
												if(!isset($hkCum[$kunciHk]['cap'])){ $hkCum[$kunciHk]['cap']=0; }
												$senAsli=(int)round(($HKbesar+$HKkecil)*100);
												$senBoleh=$kuotaSen-$hkCum[$kunciHk]['cap']; if($senBoleh<0){ $senBoleh=0; } if($senBoleh>$senAsli){ $senBoleh=$senAsli; }
												$hkCum[$kunciHk]['cap']+=$senBoleh;
												if($senBoleh<$senAsli){
													$netBesarLama=$rpHKbesar-$rpHKbesarpot; $netKecilLama=$rpHKkecil-$rpHKkecilpot;
													$fHk=($senAsli>0)?($senBoleh/$senAsli):0;
													$senB=(int)round($HKbesar*100*$fHk); if($senB>$senBoleh){ $senB=$senBoleh; } if($tanpaKecil){ $senB=$senBoleh; }elseif($tanpaBesar){ $senB=0; }
													$HKbesar=$senB/100; $HKkecil=($senBoleh-$senB)/100;
													$HKbesarpot=round($HKbesarpot*$fHk,2); $HKkecilpot=round($HKkecilpot*$fHk,2);
													$rpHKbesar=round($HKbesar*$upah1hk,2); $rpHKkecil=round($HKkecil*$upah1hk,2);
													$rpHKbesarpot=round($HKbesarpot*$upah1hk,2); $rpHKkecilpot=round($HKkecilpot*$upah1hk,2);
													$rplbbssbesar+=$netBesarLama-($rpHKbesar-$rpHKbesarpot);
													$rplbbsskecil+=$netKecilLama-($rpHKkecil-$rpHKkecilpot);
												}
											}
										}
										$hektarproprosi=0;
										$hektarproprosi=$Hektarpanenx[$tglpnn][$kdblok][$kary];
										unset($Hektarpanenx[$tglpnn][$kdblok][$kary]);
										$tab.="<td>".@$nmkar[$mdr]."</td>";
										$tab.="<td>".@$nmkar[$krn]."</td>";
										$tab.="<td>".@$nikkar[$kary]."</td><td>".@$nmkar[$kary]."</td>";
										$tab.="<td>".$nmorg[$kdblok]."</td>";
										$tab.="<td id=hapanen_".$no." align=right>".nb_format($hektarproprosi,2)."</td>";
										$tab.="<td id=rowjjgbesar_".$no." align=right>".nb_format($jjgbuahbesar)."</td>";
										$tab.="<td id=bjrjjgbesar_".$no." align=right>".nb_format($bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'],2)."</td>";
										
										
										$tab.="<td id=rowkgnettobesar_".$no." ".$n." align=right>".nb_format(($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR']),2)."</td>";
										$tab.="<td id=rowkgnettobesarplusbrondol_".$no." ".$n." align=right>".nb_format((($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']),2)."</td>";
										$tab.="<td id=rowkgbssbesar_".$no." align=right>".nb_format($basiskg[$kdblok][$jenispremi]['BESAR'])."</td>";
										$tab.="<td id=rowkgbssbesarpro_".$no." align=right>".nb_format($basisbaru['BESAR'])."</td>";



										$tab.="<td id=HKbesar_".$no." ".$n." align=right>".nb_format($HKbesar,2)."</td>";
										$tab.="<td id=rpHKbesar_".$no." ".$n." align=right>".number_format($rpHKbesar,2,'.','')."</td>";
										$tab.="<td id=HKbesarpot_".$no." ".$n." align=right>".number_format($HKbesarpot,2,'.','')."</td>";
										$tab.="<td id=rpHKbesarpot_".$no." ".$n." align=right>".number_format($rpHKbesarpot,2,'.','')."</td>";
										$tab.="<td id=rowkglb1besar_".$no." align=right>".nb_format($kglbbesar,2)."</td>";

										$tab.="<td id=rowhargarplb1besar_".$no." align=right>".nb_format($rplbbssbesar,2)."</td>";


										
										$tab.="<td id=rowjjgkecil_".$no." align=right>".nb_format($jjgbuahkecil)."</td>";
										$tab.="<td id=bjrjjgkecil_".$no." align=right>".nb_format($bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'],2)."</td>";
										
										
										$tab.="<td id=rowkgnettokecil_".$no." ".$n." align=right>".nb_format(($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL']),2)."</td>";
										$tab.="<td id=rowkgnettokecilplusbrondol_".$no." ".$n." align=right>".nb_format((($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']),2)."</td>";
										
										$tab.="<td id=rowkgbsskecil_".$no." align=right>".nb_format($basiskg[$kdblok][$jenispremi]['KECIL'])."</td>";
										$tab.="<td id=rowkgbsskecilpro_".$no." align=right>".nb_format($basisbaru['KECIL'])."</td>";
										//$persentase= (($jjgbuahkecil*$bjrspb[$tglpnn][$kdblok])/$basiskg[$kdblok][$jenispremi]['KECIL']);
										
										$tab.="<td id=HKkecil_".$no." ".$n." align=right>".nb_format($HKkecil,2)."</td>";
										$tab.="<td id=rpHKkecil_".$no." ".$n." align=right>".number_format($rpHKkecil,2,'.','')."</td>";
										$tab.="<td id=HKkecilpot_".$no." ".$n." align=right>".number_format($HKkecilpot,2,'.','')."</td>";
										$tab.="<td id=rpHKkecilpot_".$no." ".$n." align=right>".number_format($rpHKkecilpot,2,'.','')."</td>";
										$tab.="<td id=rowkglb1kecil_".$no." align=right>".nb_format($kglbkecil,2)."</td>";
										$tab.="<td id=rowhargarplb1kecil_".$no." align=right>".nb_format($rplbbsskecil,2)."</td>";


											
										
										$tab.="<td id=brondolankg_".$no." ".$n." align=right>".nb_format($listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok],2)."</td>";
										$tab.="<td id=rpbrondolan_".$no." ".$n." align=right>".($listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]*$rpbrd[$kdblok][$jenispremi]['BESAR'])."</td>";
										$tab.="<td id=dendapanen_".$no." align=right>".nb_format($dendaproporsi,2)."</td>";
										$totaldapat=0;
										$totaldapat=($rpHKbesar+$rpHKkecil+$rplbbssbesar+$rplbbsskecil+($listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]*$rpbrd[$kdblok][$jenispremi]['BESAR'])-$dendaproporsi-$rpHKbesarpot-$rpHKkecilpot);
										if(is_nan($totaldapat)){
											$cekbasis=1;
											$notes['nan'][$nospb.'|'.$kdblok]=array($nospb,$kdblok);
										}
										$tab.="<td id=total_".$no." ".$n." align=right>".nb_format($totaldapat,2)."</td>";
										
										
										
										
										@$sbtthektarpanenkary[$tglpnn][$kary]+=$hektarproprosi;
										@$sbtthkkaryawanbesar[$tglpnn][$kary]+=$HKbesar;
										@$sbtthkkupaharyawanbesar[$tglpnn][$kary]+=$rpHKbesar;
										@$sbtthkkaryawanbesarpot[$tglpnn][$kary]+=$HKbesarpot;
										@$sbtthkkupaharyawanbesarpot[$tglpnn][$kary]+=$rpHKbesarpot;
										@$sbtthkkaryawankecil[$tglpnn][$kary]+=$HKkecil;
										@$sbtthkkupaharyawankecil[$tglpnn][$kary]+=$rpHKkecil;
										@$sbtthkkaryawankecilpot[$tglpnn][$kary]+=$HKkecilpot;
										@$sbtthkkupaharyawankecilpot[$tglpnn][$kary]+=$rpHKkecilpot;
										@$sbttjjgbuahbesar[$tglpnn][$kary]+=$jjgbuahbesar;
										@$sbttjjgbuahkecil[$tglpnn][$kary]+=$jjgbuahkecil;
										@$sbttkgbuahbesar[$tglpnn][$kary]+=($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR']);
										@$sbttkgbuahkecil[$tglpnn][$kary]+=($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL']);
										@$sbttkgbrondbuahbesar[$tglpnn][$kary]+=(($jjgbuahbesar*$bjrspb[$nospb][$tglpnn][$kdblok]['BESAR'])+$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['BESAR']);
										@$sbttkgbrondbuahkecil[$tglpnn][$kary]+=(($jjgbuahkecil*$bjrspb[$nospb][$tglpnn][$kdblok]['KECIL'])+$listbrondolx[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]['KECIL']);
										@$sbttkglbbuahbesar[$tglpnn][$kary]+=$kglbbesar;
										@$sbttkglbbuahkecil[$tglpnn][$kary]+=$kglbkecil;
										@$sbttrplbbssbesar[$tglpnn][$kary]+=$rplbbssbesar;
										@$sbttrplbbsskecil[$tglpnn][$kary]+=$rplbbsskecil;
										@$sbttbrondolkg[$tglpnn][$kary]+=$listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok];
										@$sbttrpbrondolkg[$tglpnn][$kary]+=($listbrondol[$tglpnn][$kary][$nospb][$mdr][$krn][$kdblok]*$rpbrd[$kdblok][$jenispremi]['BESAR']);
										@$sbttdendapanenkary[$tglpnn][$kary]+=$dendaproporsi;
										@$sbtthtotaldapatpanenkary[$tglpnn][$kary]+=$totaldapat;
										
								


									
								
							}
							
						}
					
				}
			}
							$vtot=(float)@$sbtthtotaldapatpanenkary[$tglpnn][$kary];
							$bgsub=(!is_nan($vtot) and round($vtot,2)<=0) ? "background:#f8d0d0;color:#a94442" : "background:#eaf3d0";
							foreach($totCols as $ci=>$nm){
								if($nm!==null){
									$nv=@${$nm}[$tglpnn][$kary];
									if(is_float($nv) and is_nan($nv)){
										@$tglNan[$tglpnn]+=1;
									}else{
										@$tglTot[$tglpnn][$ci]+=$nv;
									}
								}
							}
							$tab.="<tr class=rowcontent>";
							$tab.="<td colspan=8 align=left style='".$bgsub.";padding-left:8px'><b>SUB TOTAL  TANGGAL ".tanggalnormal($tglpnn)." Karyawan : ".$nmkar[$kary]."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthektarpanenkary[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttjjgbuahbesar[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b></b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttkgbuahbesar[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttkgbrondbuahbesar[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b></b></td>";
							$tab.="<td style='".$bgsub."' align=right><b></b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkaryawanbesar[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkupaharyawanbesar[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkaryawanbesarpot[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkupaharyawanbesarpot[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttkglbbuahbesar[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttrplbbssbesar[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttjjgbuahkecil[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b></b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttkgbuahkecil[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttkgbrondbuahkecil[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b></b></td>";
							$tab.="<td style='".$bgsub."' align=right><b></b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkaryawankecil[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkupaharyawankecil[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkaryawankecilpot[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthkkupaharyawankecilpot[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttkglbbuahkecil[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttrplbbsskecil[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttbrondolkg[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttrpbrondolkg[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbttdendapanenkary[$tglpnn][$kary],2)."</b></td>";
							$tab.="<td style='".$bgsub."' align=right><b>".@number_format($sbtthtotaldapatpanenkary[$tglpnn][$kary],2)."</b></td>";
							
							$tab.="</tr>";
		}
			if(count($list2)>1){
				$tab.="<tr class=rowcontent>";
				$tab.="<td colspan=8 align=left style='background:#d3e4a5;padding-left:8px'><b>TOTAL TANGGAL ".tanggalnormal($tglpnn)."</b></td>";
				foreach($totCols as $ci=>$nm){
					$tab.="<td style='background:#d3e4a5' align=right><b>".($nm===null ? "" : number_format((float)@$tglTot[$tglpnn][$ci],2))."</b></td>";
				}
				$tab.="</tr>";
			}
	}
	
	
		// $tab.="<tr class=rowcontent>";
		// $tab.="<input hidden id=totalbaris value=".$no.">";
		// $tab.="<td colspan=10 align=center style='".$bgsub."'><b>GRAND TOTAL</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($ttljjg)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($ttlkgkirim,2)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b></b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($ttlkgkirimnet,2)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b></b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($ttlkglb,2)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b></b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($ttlrplb)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($gtbrd)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b></b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($gtrpbrd)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($gttopo)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($gttambah)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($gtdenda)."</b></td>";
		// $tab.="<td style='".$bgsub."' align=right><b>".@number_format($ttlrpall)."</b></td>";
		// $tab.="</tr>";
		$gt=array();
		foreach($tglTot as $tgx=>$colx){
			foreach($colx as $ci=>$vx){
				@$gt[$ci]+=$vx;
			}
		}
		reset($list2);
		$tab.="<tr class=rowcontent>";
		$tab.="<td colspan=8 align=left style='background:#b7d27a;padding-left:8px'><b>GRAND TOTAL".(count($list2)>1 ? "" : " TANGGAL ".tanggalnormal(key($list2)))."</b></td>";
		foreach($totCols as $ci=>$nm){
			$tab.="<td style='background:#b7d27a' align=right><b>".($nm===null ? "" : number_format((float)@$gt[$ci],2))."</b></td>";
		}
		$tab.="</tr>";
		$tab.="</tbody></table></div><br>";
		if(isset($mainStart)){
			$mainHtml=substr($tab,$mainStart);
		}
		
	//echo $cek.'xxxx'.$rowp.'xxxxx'.$row;
#cek total pendapatan karyawan per tanggal: 0 atau kurang dari 0 tidak boleh diproses
$cektotal0=0;
if(isset($sbtthtotaldapatpanenkary)){
	foreach($sbtthtotaldapatpanenkary as $tgx=>$lstx){
		foreach($lstx as $kyx=>$valx){
			if(!is_nan($valx) and round($valx,2)<=0){
				$notes['total0'][$tgx.'|'.$kyx]=array($tgx,$kyx,$valx);
				$cektotal0=1;
			}
		}
	}
}

if ($proses != 'excel' and $row==0 and $rowp==0 and $afd!='%%' and $cek==0 and $cekbasis==0 and $dataxx==0 and $databasisbloktidakada==0 and @$prdgaji=='0' and @$prdakt=='0' and $cekhapost==0 and $cekmutupost==0 and $cektotal0==0) {
	
	$arr="##prd##unit##afd##tahap##tgl1##tgl2##kgbrondol##perpot";
	//$r="style=display:none";
	//$tab.="<button class=mybutton ".$r." id=recal onclick=zpreviewdata('".$arr."','recal');>Rekalkulasi</button>";
	$tab.="<button class=mybutton id=proses onclick=saveAll(".$no.");>".$_SESSION['lang']['proses']."</button>";
}
else{
	// echo $proses.'{}'.$row.'{}'.$rowp.'{}'.$afd.'{}'.$cek.'<br>';
	// echo $cekbasis.'{}'.$dataxx.'{}'.$prdgaji.'{}'.$prdakt.'<br>';
	if($row!=0){
		$notes['status'][]="Data SPB ada yang belum diposting";
	}
	if($rowp!=0){
		$notes['status'][]="Data panen ada yang belum diposting";
	}
	if($afd=='%%'){
		$notes['status'][]="Divisi tidak boleh kosong";
	}
	if($databasisbloktidakada==1){
		$notes['status'][]="Ada data basis blok yang tidak ada";
	}
	if($cek==1){
		$notes['status'][]="Ada data panen dan SPB belum diposting";
	}
	if($dataxx==1){
		$notes['status'][]="Ada data panen yang memiliki hektar dan janjang kosong keseluruhan";
	}
	if($cekbasis==1){
		$notes['status'][]="Ada basis panen belum terdaftar atau SPB belum diposting";
	}
	if($prdgaji=='1'){
		$notes['status'][]="Sudah proses gaji, transaksi tidak bisa diproses";
	}

	if($prdgaji==''){
		$notes['status'][]="Periode gaji tidak ada, transaksi tidak bisa diproses";
	}

	if($prdakt=='1'){
		$notes['status'][]="Sudah tutup buku, transaksi tidak bisa diproses";
	}

	if($prdakt==''){
		$notes['status'][]="Periode akuntansi tidak ada, transaksi tidak bisa diproses";
	}
}

function nb_format($e,$i=0,$proses='preview'){
	if($proses=='preview' or $proses=='excel'){
		$n = round($e,$i);
	}else{
		$n = round($e,$i);
	}
	return $n;
}
$infoHtml='';
if($proses!='excel'){
	#tabel validasi: yang ditampilkan adalah nomor transaksi yang harus diselesaikan
	$vr=array();

	#peta No. Transaksi panen (BKM) per tanggal, blok, dan pemanen
	$mapTrx=array();
	if(count($notes['spbblok'])>0 or count($notes['basis'])>0){
		$qi="select b.notransaksi, b.tanggal, a.kodeorg, a.nik from ".$dbname.".kebun_prestasi a left join ".$dbname.".kebun_aktifitas b on a.notransaksi=b.notransaksi
			where ((b.kodeorg='".$unit."' and a.kodeorg like '".$afd."%')".$condKary.") and b.tipetransaksi='PNN' and b.tanggal between '".$tgl1."' and '".$tgl2."'
			group by b.notransaksi, a.kodeorg, a.nik";
		foreach(fetchdata($qi) as $v){
			$mapTrx[$v['tanggal']][$v['kodeorg']][$v['nik']][$v['notransaksi']]=$v['notransaksi'];
		}
	}

	#transaksi panen (BKM) yang belum diposting
	if(count($notes['panen'])>0){
		$qi="select distinct a.notransaksi from ".$dbname.".kebun_prestasi_vs_hk a where 1=1 and a.tanggal between '".$tgl1."' and '".$tgl2."' and unit in (".$sqlUnitIn.") and left(kodeorg,6) in (".$sqlDivIn.") and jurnal='0' and notransaksi like '%/PNN/%'
			order by a.notransaksi asc";
		$li=array();
		foreach(fetchdata($qi) as $v){
			$li[$v['notransaksi']]=$v['notransaksi'];
		}
		if(count($li)>0){
			$vr[]=array("Transaksi panen belum diposting (".count($li).")",implode(", ",$li));
		}
	}

	#SPB yang belum diposting
	if(count($notes['spb'])>0){
		$qi="select distinct a.nospb from ".$dbname.".kebun_spbht a left join ".$dbname.".kebun_spbdt b on a.nospb=b.nospb
			where 1=1 and b.tanggalpanen between '".$tgl1."' and '".$tgl2."' and (".$sqlSpbUnit.") and a.posting='0' and a.tujuan!='4'
			order by a.nospb asc";
		$lsp=array();
		foreach(fetchdata($qi) as $v){
			$lsp[$v['nospb']]=$v['nospb'];
		}
		if(count($lsp)>0){
			$vr[]=array("SPB belum diposting (".count($lsp).")",implode(", ",$lsp));
		}
	}

	#HA panen dan mutu hancak panen yang belum diposting, per tanggal dan mandor
	if(count($notes['hapost'])>0){
		$li=array();
		foreach($notes['hapost'] as $v){
			$li[]=tanggalnormal($v[0])." ".@$nmkar[$v[1]];
		}
		$vr[]=array("HA panen belum diposting (".count($li).")",implode("; ",$li)." <span style='color:#666'>(posting di menu Rekap Ha Panen)</span>");
	}
	if(count($notes['mutupost'])>0){
		$li=array();
		foreach($notes['mutupost'] as $v){
			$li[]=tanggalnormal($v[0])." ".@$nmkar[$v[1]];
		}
		$vr[]=array("Mutu hancak panen belum diposting (".count($li).")",implode("; ",$li)." <span style='color:#666'>(posting di menu Mutu Hancak Panen)</span>");
	}

	#data panen yang SPB-nya belum diposting / belum ada
	if(count($notes['spbblok'])>0){
		$lsp=array();
		$ltr=array();
		foreach($notes['spbblok'] as $v){
			$lsp[$v[0]]=$v[0];
			if(isset($mapTrx[$v[2]][$v[1]][$v[3]])){
				foreach($mapTrx[$v[2]][$v[1]][$v[3]] as $trx){
					$ltr[$trx]=$trx;
				}
			}
		}
		ksort($lsp);
		ksort($ltr);
		$vr[]=array("Data panen belum punya SPB terposting","No. Transaksi Panen: ".(count($ltr)>0 ? implode(", ",$ltr) : "-")."<br>No. SPB: ".implode(", ",$lsp));
	}

	#basis panen belum terdaftar
	if(count($notes['basis'])>0){
		$bl=array();
		$ltr=array();
		foreach($notes['basis'] as $v){
			$bl[$v[0]]=$v[0];
			if(isset($mapTrx[$v[2]][$v[0]][$v[3]])){
				foreach($mapTrx[$v[2]][$v[0]][$v[3]] as $trx){
					$ltr[$trx]=$trx;
				}
			}
		}
		ksort($bl);
		ksort($ltr);
		$vr[]=array("Basis panen belum terdaftar (atau SPB belum diposting)","Blok: ".implode(", ",$bl)."<br>No. Transaksi Panen: ".(count($ltr)>0 ? implode(", ",$ltr) : "-"));
	}

	#baris yang hasilnya belum bisa dihitung (NaN): sebutkan No. SPB dan blok
	if(count($notes['nan'])>0){
		$ls=array();
		$lb=array();
		foreach($notes['nan'] as $v){
			$ls[$v[0]]=$v[0];
			$lb[$v[1]]=$v[1];
		}
		ksort($ls);
		ksort($lb);
		$vr[]=array("Data belum bisa dihitung (".count($ls)." SPB)","No. SPB: ".implode(", ",$ls)."<br>Blok: ".implode(", ",$lb)." <span style='color:#666'>(SPB belum diposting atau basis / BJR belum ada)</span>");
	}

	#karyawan dengan total pendapatan 0 atau kurang dari 0
	if(count($notes['total0'])>0){
		$li=array();
		foreach($notes['total0'] as $v){
			$li[]="<span style='color:#a94442;font-weight:bold'>".tanggalnormal($v[0])." ".@$nmkar[$v[1]]." (".number_format($v[2],2).")</span>";
		}
		$vr[]=array("Total pendapatan karyawan 0 atau kurang (".count($li).")",implode("; ",$li)." <span style='color:#666'>(tidak bisa diproses)</span>");
	}

	#blok tanpa data basis
	if(count($notes['basisblok'])>0){
		$vr[]=array("Blok belum punya data basis (setup di Setup Blok)",implode(", ",$notes['basisblok']));
	}

	#pesan status yang belum terwakili baris di atas (periode gaji/akuntansi, divisi, dll.)
	$dupmap=array(
		'Data SPB ada yang belum diposting'=>count($notes['spb'])>0,
		'Data panen ada yang belum diposting'=>count($notes['panen'])>0,
		'Ada data basis blok yang tidak ada'=>count($notes['basisblok'])>0,
		'Ada data panen dan SPB belum diposting'=>count($notes['spbblok'])>0,
		'Ada basis panen belum terdaftar atau SPB belum diposting'=>(count($notes['basis'])>0 or count($notes['nan'])>0),
		'Ada data panen yang memiliki hektar dan janjang kosong keseluruhan'=>$dataxx>0
	);
	foreach($notes['status'] as $v){
		if(isset($dupmap[$v]) and $dupmap[$v]){
			continue;
		}
		$vr[]=array("Status",$v);
	}

	if(count($vr)>0){
		$infoHtml="<table class=sortable cellspacing=1 cellpadding=4 width=700px><thead><tr class=rowheader><td align=center width=200px>Validasi</td><td align=center>Keterangan</td></tr></thead><tbody>";
		foreach($vr as $r){
			$infoHtml.="<tr class=rowcontent><td valign=top style='color:#a94442;font-weight:bold'>".$r[0]."</td><td align=left>".$r[1]."</td></tr>";
		}
		$infoHtml.="</tbody></table><div style=clear:both></div><hr>";
	}
	$valContent=$infoHtml.$tabval;
	if($valContent!=''){
		$infoHtml="<div style='background:#fdeaea;border:1px solid #d9534f;color:#a94442;padding:6px 10px;margin:4px 0 8px 0;font-weight:bold;width:700px'>PERHATIAN - VALIDASI HARUS DISELESAIKAN<div style='font-weight:normal;margin-top:2px'>Tombol Proses tidak akan muncul sebelum semua data di bawah ini diselesaikan (diposting / dilengkapi), lalu klik Preview lagi.</div></div>".$valContent;
	}else{
		$infoHtml="<div style='background:#eaf6ea;border:1px solid #5cb85c;color:#3c763d;padding:6px 10px;margin:4px 0 8px 0;font-weight:bold;width:700px'>VALIDASI - semua data sudah lengkap</div>";
	}
}

#sel angka yang tidak bisa dihitung (NaN) ditampilkan '-'; hanya tampilan, tombol Proses sudah diblokir bila ada NaN
$tab=preg_replace('/(<td[^>]*align=right[^>]*>)(<b>)?(NAN|nan)(<\/b>)?(<\/td>)/','$1$2-$4$5',$tab);

#header cetak: logo PT, judul, parameter, dan waktu cetak (dipakai Excel dan PDF)
$ptkode=getindukPT($unit);
$hd=setheadreport($ptkode,$ptkode);
$waktucetak=date('d-m-Y H:i:s');
$judulcetak="DAFTAR PREMI PEMANEN";
$infocetak="Unit: ".$unit." - ".@$nmorg2[$unit]." | Divisi: ".$afd." - ".@$nmorg2[$afd]." | Periode: ".$prd." | Tahap: ".$tahap." | Tanggal: ".tanggalnormal($tgl1)." s/d ".tanggalnormal($tgl2);

switch($proses){
    case'preview':
         echo $infoHtml.$tab;
	break;
    ######EXCEL
	case 'excel':
			if($modepdf==1){
				@ini_set('memory_limit','512M');
				@set_time_limit(300);
				#ambil isi tabel utama (mode excel: tanpa sel tersembunyi), lalu gambar dengan FPDF (hemat memori untuk periode panjang)
				$mh=isset($mainHtml) ? $mainHtml : '';
				$mh=preg_replace('/(<td[^>]*align=right[^>]*>)(<b>)?(NAN|nan)(<\/b>)?(<\/td>)/','$1$2-$4$5',$mh);
				$mh=preg_replace('/<\/td>\s*<tr/','</td></tr><tr',$mh);
				$hdrcells=array();
				if(preg_match('/<thead>.*?<\/thead>/s',$mh,$mth)){
					preg_match_all('/<th[^>]*>(.*?)<\/th>/s',$mth[0],$mhc);
					foreach($mhc[1] as $c){
						$hdrcells[]=trim(html_entity_decode(strip_tags($c)));
					}
				}
				$rowsp=array();
				preg_match_all('/<tr class=rowcontent.*?<\/tr>/s',$mh,$mrows);
				foreach($mrows[0] as $mr){
					preg_match_all('/<td([^>]*)>(.*?)<\/td>/s',$mr,$mc,PREG_SET_ORDER);
					$cells=array();
					foreach($mc as $c){
						$txt=trim(html_entity_decode(strip_tags($c[2])));
						$span=(preg_match('/colspan=(\d+)/',$c[1],$ms)) ? (int)$ms[1] : 1;
						$bg=null;
						if(preg_match('/background:#([0-9a-fA-F]{6})/',$c[1],$mb)){
							$bg=$mb[1];
						}
						$red=(strpos($c[1],'color:#a94442')!==false);
						$al=(strpos($c[1],'align=right')!==false) ? 'R' : ((strpos($c[1],'align=left')!==false) ? 'L' : 'C');
						$cells[]=array(utf8_decode($txt),$span,$bg,$red,$al);
					}
					$rowsp[]=$cells;
				}
				$ncol=count($hdrcells);

				class PDFPremi extends FPDF
				{
					public $judul='';
					public $info='';
					public $namapt='';
					public $logo='';
					public $hcells=array();
					public $colw=array();
					public $fs=5;
					public $hh=9.6;
					public $waktu='';
					public $oleh='';

					function Header()
					{
						if($this->logo!='' and file_exists($this->logo)){
							$this->Image($this->logo,8,6,22);
						}
						$this->SetXY(34,6);
						$this->SetFont('Arial','B',11);
						$this->Cell(0,5,utf8_decode($this->namapt),0,2,'L');
						$this->SetFont('Arial','B',13);
						$this->Cell(0,6,$this->judul,0,2,'L');
						$this->SetFont('Arial','',7);
						$this->Cell(0,4,utf8_decode($this->info),0,2,'L');
						$this->SetXY(8,26);
						$this->SetFont('Arial','B',$this->fs-0.7);
						$this->SetFillColor(222,222,222);
						$this->SetDrawColor(80,80,80);
						$y=$this->GetY();
						$x=8;
						foreach($this->hcells as $i=>$t){
							$w=$this->colw[$i];
							$this->Rect($x,$y,$w,$this->hh,'DF');
							$this->SetXY($x,$y+0.4);
							$this->MultiCell($w,($this->fs*0.4)+0.4,utf8_decode($t),0,'C');
							$x+=$w;
						}
						$this->SetXY(8,$y+$this->hh);
					}

					function Footer()
					{
						$this->SetY(-9);
						$this->SetFont('Arial','I',7);
						$this->Cell(0,4,'Dicetak: '.$this->waktu.' oleh '.utf8_decode($this->oleh).'     Halaman '.$this->PageNo().' / {nb}',0,0,'L');
					}

					function clip($t,$w)
					{
						while($t!='' and $this->GetStringWidth($t)>($w-1.2)){
							$t=substr($t,0,-1);
						}
						return $t;
					}
				}

				$pdf=new PDFPremi('L','mm','A3');
				$pdf->AliasNbPages();
				$pdf->SetMargins(8,8,8);
				$usable=420-16;
				#pilih ukuran huruf terbesar yang masih muat 37 kolom dalam satu halaman A3
				$colw=array();
				foreach(array(6,5.5,5,4.5,4) as $fs){
					$pdf->SetFont('Arial','B',$fs);
					$nat=array_fill(0,$ncol,0);
					$pdf->SetFont('Arial','B',$fs-0.7);
					foreach($hdrcells as $i=>$t){
						foreach(preg_split('/\s+/',$t) as $wd){
							$nat[$i]=max($nat[$i],$pdf->GetStringWidth(utf8_decode($wd))+2.4);
						}
					}
					$pdf->SetFont('Arial','B',$fs);
					foreach($rowsp as $cells){
						$ci=0;
						foreach($cells as $c){
							if($c[1]==1 and $ci<$ncol){
								$nat[$ci]=max($nat[$ci],$pdf->GetStringWidth($c[0])+1.6);
							}
							$ci+=$c[1];
						}
					}
					$colw=$nat;
					if(array_sum($nat)<=$usable){
						break;
					}
				}
				$tot=array_sum($colw);
				if($tot>0){
					foreach($colw as $i=>$w){
						$colw[$i]=$w*$usable/$tot;
					}
				}
				$pdf->judul=$judulcetak;
				$pdf->namapt=$hd['nama'];
				$pdf->info=$infocetak;
				$pdf->logo=$hd['logo'];
				$pdf->hcells=$hdrcells;
				$pdf->colw=$colw;
				$pdf->fs=$fs;
				$pdf->waktu=$waktucetak;
				$pdf->oleh=$_SESSION['empl']['name'];
				$pdf->SetAutoPageBreak(true,12);
				$pdf->AddPage();
				$pdf->SetFont('Arial','',$fs);
				$pdf->SetDrawColor(80,80,80);
				$rh=($fs*0.4)+1;
				foreach($rowsp as $cells){
					$ci=0;
					foreach($cells as $c){
						$w=0;
						for($k=$ci;$k<$ci+$c[1] and $k<$ncol;$k++){
							$w+=$colw[$k];
						}
						$isbold=($c[2]!==null);
						$pdf->SetFont('Arial',$isbold ? 'B' : '',$fs);
						if($c[2]!==null){
							$pdf->SetFillColor(hexdec(substr($c[2],0,2)),hexdec(substr($c[2],2,2)),hexdec(substr($c[2],4,2)));
						}
						if($c[3]){
							$pdf->SetTextColor(169,68,66);
						}else{
							$pdf->SetTextColor(0,0,0);
						}
						$pdf->Cell($w,$rh,$pdf->clip($c[0],$w),1,0,$c[4],$c[2]!==null);
						$ci+=$c[1];
					}
					$pdf->Ln($rh);
				}
				$pdf->SetTextColor(0,0,0);
				$pdf->Output('Premi_Pemanen_'.date('YmdHis').'.pdf','I');
				exit;
			}
			$hdrexcel="<table>
			<tr><td colspan='10'><b>".$hd['nama']."</b></td></tr>
				<tr><td colspan='10'><b>".$judulcetak."</b></td></tr>
				<tr><td colspan='10'>".$infocetak."</td></tr>
				<tr><td colspan='10'>Dicetak: ".$waktucetak." oleh ".$_SESSION['empl']['name']."</td></tr>
			</table><br>";
			$stream=$hdrexcel.$tabval.$tab;;
		$stream.="Print Time : ".date('H:i:s, d/m/Y')."<br>By : ".$_SESSION['empl']['name'];
		$tglSkrg=date("Ymd");
		$nop_="daftar_premi_pemanen";
		if(strlen($stream)>0){
			if ($handle = opendir('tempExcel')) {
				while (false !== ($file = readdir($handle))) {
					if ($file != "." && $file != "..") {
						@unlink('tempExcel/'.$file);
					}
				}
				closedir($handle);
			}
			$handle=fopen("tempExcel/".$nop_.".xls",'w');
			if(!fwrite($handle,$stream)){
				echo "<script language=javascript1.2>
				parent.window.alert('Can't convert to excel format');
				</script>";
				exit;
			}else{
				echo "<script language=javascript1.2>
				window.location='tempExcel/".$nop_.".xls';
				</script>";
			}
			fclose($handle);
		}
		break;
	default:
}
?>