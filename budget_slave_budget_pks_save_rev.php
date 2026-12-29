<?php
// file creator: dhyaz sep 20, 2011
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
include_once('lib/bgtKunciPpp.php');
bgt_ppp_jaga(array('kunci'), array(), 'bgt_budget', array('sesi' => true));

$station   = checkPostGet('station', '');
$tab=$_POST['tab'];
$aruskas=checkPostGet('aruskas','');
if(count($_POST)>0){
	$param=$_POST;
}else{
	$param=$_GET;
}
if($tab=='0'){
	if($aruskas==''){
		exit("Warning : Aruskas harus diisi.");
	}
	$tipebudget     =$_POST['tipebudget'];
	$tahunbudget    =$_POST['tahunbudget'];
	$mesin          =$_POST['mesin'];
	$station        =$_POST['station'];
	$kodebudget0    =$_POST['kodebudget0'];
	$jumlahpertahun0=$_POST['jumlahpertahun0'];
	$kunci          =$_POST['kunci'];
	
	if($kunci!=''){
		#edit
		$str = "delete from ".$dbname.".bgt_budget where kunci = '".$kunci."'";
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		$str="select * from ".$dbname.".bgt_budget
			where tipebudget = '".$tipebudget."' and tahunbudget ='".$tahunbudget."' and kodeorg ='".$mesin."' and kodebudget ='".$kodebudget0."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$hkef.=$bar->kodebudget." ".$bar->rupiah." ";
		}
		if($hkef!=''){
			$hkef='Data sudah ada : '.$hkef;
			echo $hkef;
			exit;
		}
		$str="select * from ".$dbname.".bgt_kode where kodebudget = '".$kodebudget0."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$akun='';
		while($bar=$res->fetch()){
			$akun=$bar->noakun;
		}

		if($akun==''){
			$akun="No Akun ".$kodebudget0." belum diset. Silakan diset terlebih dahulu.";
			echo $akun;
			exit;
		}
		
		$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`noakun` ,`rupiah` ,`updateby` ,`lastupdate`,`aruskas`)
			VALUES ('".$tipebudget."', '".$tahunbudget."', '".$mesin."', '".$kodebudget0."', '".$akun."', '".($jumlahpertahun0)."', '".$_SESSION['standard']['userid']."',CURRENT_TIMESTAMP,'".$aruskas."')"; #exit("error".$str);
	    try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }	
	   
	}else{
		#input
		$str="select * from ".$dbname.".bgt_budget
			where tipebudget = '".$tipebudget."' and tahunbudget ='".$tahunbudget."' and kodeorg ='".$mesin."' and kodebudget ='".$kodebudget0."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$hkef.=$bar->kodebudget." ".$bar->rupiah." ";
		}
		if($hkef!=''){
			$hkef='Data sudah ada : '.$hkef;
			echo $hkef;
			exit;
		}
		$str="select * from ".$dbname.".bgt_kode where kodebudget = '".$kodebudget0."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$akun='';
		while($bar=$res->fetch()){
			$akun=$bar->noakun;
		}

		if($akun==''){
			$akun="No Akun ".$kodebudget0." belum diset. Silakan diset terlebih dahulu.";
			echo $akun;
			exit;
		}
		
		$str = "delete from ".$dbname.".bgt_budget where tahunbudget = '".$tahunbudget."'  and tipebudget='".$tipebudget."' and kodebudget='".$kodebudget0."' and kodeorg like '".$station."%'".bgt_ppp_bukan('kodeorg');
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		
		$str="select kodeorganisasi, namaorganisasi from ".$dbname.".organisasi where induk = '".$station."'";
		$jlh = count(fetchdata($str));
		$res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_ASSOC);
		while($bar=$res->fetch()){
			$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`noakun` ,`rupiah` ,`updateby` ,`lastupdate`,`aruskas`)
			VALUES ('".$tipebudget."', '".$tahunbudget."', '".$bar['kodeorganisasi']."', '".$kodebudget0."', '".$akun."', '".($jumlahpertahun0/$jlh)."', '".$_SESSION['standard']['userid']."',
			CURRENT_TIMESTAMP,'".$aruskas."')";
		   try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }	
		}
	}
}

if($tab=='cekclose'){

    $tipebudget=$_POST['tipebudget'];
    $tahunbudget=$_POST['tahunbudget'];
    $lokasi=substr($_SESSION['empl']['lokasitugas'],0,4);

    $str="select * from ".$dbname.".bgt_budget
        where tutup = 1 and tipebudget = '".$tipebudget."' and kodebudget != 'UMUM' and tahunbudget ='".$tahunbudget."' and kodeorg like '".$lokasi."%' limit 0, 1";
    $res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
    $res->setFetchMode(PDO::FETCH_OBJ);
    $hkef='';
    while($bar= $res->fetch())
    {
        $hkef.="Error: Data sudah ditutup.";
    }
    if($hkef!='')
       echo $hkef;
}

//tutup
if($tab=='tutup'){

    $pabrik=$_POST['pabrik'];
    $tahuntutup=$_POST['tahuntutup'];
    
        //proteksi sebaran harus benar
    $strx="select noakun,kodeorg
                FROM bgt_budget_detail where tahunbudget=".$tahuntutup." and kodeorg like '".$pabrik."%'
                and abs((rp01+rp02+rp03+rp04+rp05+rp06+rp07+rp08+rp09+rp10+rp11+rp12)-rupiah)>90";
    $res=$owlPDO->query($strx) or die(print " Gagal: ".PDOException::getMessage());
    $res->setFetchMode(PDO::FETCH_OBJ);
    $numrows=owlBaris($res);
    if($numrows>0){
        $cap="Sebaran masih salah untuk data dibawah:\n";
        while($bar=$res->fetch()){
            $cap+="Noakun:".$bar->noakun." | Kegiatan:".$bar->kodeorg."\n";                      
        }
        exit(" Error: ".$cap);
    }
    //======================


    $str="update ".$dbname.".bgt_budget set tutup = '1'
        where tahunbudget = '".$tahuntutup."' and tipebudget ='MILL' and kodebudget != 'UMUM' and kodeorg like '".$_SESSION['empl']['lokasitugas']."%'".bgt_ppp_bukan('kodeorg');
    try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }
}

//save tab1
if($tab=='1'){
	if($aruskas==''){
		exit("Warning : Aruskas harus diisi.");
	}
	$tipebudget =$_POST['tipebudget'];
	$tahunbudget=$_POST['tahunbudget'];
	$mesin      =$_POST['mesin'];
	$kodebudget1=$_POST['kodebudget1'];
	$jenis1     =$_POST['jenis1'];
	$totalharga1=$_POST['totalharga1'];
	$kodebarang1=$_POST['kodebarang1'];
	$regional1  =$_POST['regional1'];
	$jumlah1    =$_POST['jumlah1'];
	$satuan1    =$_POST['satuan1'];
	$anggaranKd =$_POST['anggaranKd'];
	$kunci      =$_POST['kunci'];
	$nomesin    =$_POST['nomesin'];
	
	
	
	
    if($anggaranKd==''){
        exit("Error:".$_SESSION['lang']['kodeanggaran']." tidak boleh kosong");
    }
	
	if($kunci!=''){
		#edit
		$str = "delete from ".$dbname.".bgt_budget where kunci = '".$kunci."'";
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`noakun`,`regional` ,`kodebarang` ,`jumlah` ,`satuanj` ,`rupiah` ,`keterangan` ,`updateby` ,`lastupdate`,`aruskas` )
		VALUES ('".$tipebudget."', '".$tahunbudget."', '".$nomesin."', '".$kodebudget1."','".$anggaranKd."','".$regional1."', '".$kodebarang1."', '".($jumlah1)."', '".$satuan1."', '".($totalharga1)."', '".$jenis1."', '".$_SESSION['standard']['userid']."',CURRENT_TIMESTAMP,'".$aruskas."')";
		try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }
	}else{
		#input
			
		$str="select * from ".$dbname.".bgt_budget
			where tipebudget = '".$tipebudget."' and 
			kodebudget like 'M%' and tahunbudget ='".$tahunbudget."' 
			and kodeorg ='".$mesin."' and kodebarang ='".$kodebarang1."'
			and noakun='".$anggaranKd."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$hkef.=$bar->kodebarang." ".$bar->jumlah." ".$bar->satuanj;
		}
		if($hkef!=''){
			$hkef='Data sudah ada : '.$hkef;
			echo $hkef;
			exit;
		}
		
		$str = "delete from ".$dbname.".bgt_budget where tahunbudget = '".$tahunbudget."'  and tipebudget='".$tipebudget."' and kodebudget='".$kodebudget1."' and kodeorg like '".$station."%' and kodebarang='".$kodebarang1."'".bgt_ppp_bukan('kodeorg');
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		$str="select kodeorganisasi, namaorganisasi from ".$dbname.".organisasi where induk = '".$station."'";
		$jlh = count(fetchdata($str));
		$res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_ASSOC);
		while($bar=$res->fetch()){	
			$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`noakun`,`regional` ,`kodebarang` ,`jumlah` ,`satuanj` ,`rupiah` ,`keterangan` ,`updateby` ,`lastupdate`,`aruskas` )
			VALUES ('".$tipebudget."', '".$tahunbudget."', '".$bar['kodeorganisasi']."', '".$kodebudget1."','".$anggaranKd."','".$regional1."', '".$kodebarang1."', '".($jumlah1/$jlh)."', '".$satuan1."', '".($totalharga1/$jlh)."', '".$jenis1."', '".$_SESSION['standard']['userid']."',CURRENT_TIMESTAMP,'".$aruskas."')";
			try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }
		}
	}		
}

//save tab0
if($tab=='2'){
	if($aruskas==''){
		exit("Warning : Aruskas harus diisi.");
	}
	$tipebudget     =$_POST['tipebudget'];
	$tahunbudget    =$_POST['tahunbudget'];
	$mesin          =$_POST['mesin'];
	$kodebudget2    =$_POST['kodebudget2'];
	$jumlahpertahun2=$_POST['jumlahpertahun2'];
	$kunci          =$_POST['kunci'];
	$nomesin        =$_POST['nomesin'];
	
	if($kunci!=''){
		#edit
		$str = "delete from ".$dbname.".bgt_budget where kunci = '".$kunci."'";
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		$str="select * from ".$dbname.".bgt_kode  where kodebudget = '".$param['kodebudget2']."'";
		$res=fetchdata($str);
		$akun=$res[0]['noakun'];
			
		if(count($res)=='0'){
			$akun="No Akun ".$param['kodebudget2']." belum diset. Silakan diset terlebih dahulu.";
			echo $akun;
			exit;
		}
		
		if($param['kodebudget2']=='PKSM'){
			$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`noakun` ,`rupiah` ,`updateby` ,`lastupdate`,`aruskas`)
			VALUES ('".$tipebudget."', '".$tahunbudget."', '".$nomesin."', '".$kodebudget2."', '".$akun."', '".($jumlahpertahun2)."', '".$_SESSION['standard']['userid']."',
			CURRENT_TIMESTAMP,'".$aruskas."')";
			try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }	
		}
		if($param['kodebudget2']=='SERVICE'){			
			$str="insert into ".$dbname.".bgt_budget (tahunbudget, kodeorg, tipebudget, kodebudget,`noakun` ,kodevhc, rupiah,jumlah,satuanj,updateby,aruskas) values
			('".$tahunbudget."','".$nomesin."','".$tipebudget."','".$kodebudget2."', '".$akun."','".$nomesin."','".($jumlahpertahun2)."','".($param['jamws'])."','JAM','".$_SESSION['standard']['userid']."','".$aruskas."')";
			try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }
		}
	}else{
		#input
		$str="select * from ".$dbname.".bgt_budget
			where tipebudget = '".$tipebudget."' and tahunbudget ='".$tahunbudget."' and kodeorg ='".$mesin."' and kodebudget ='".$kodebudget2."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$hkef.=$bar->kodebudget." ".$bar->rupiah." ";
		}
		if($hkef!=''){
			$hkef='Data sudah ada : '.$hkef;
			echo $hkef;
			exit;
		}
		$str="select * from ".$dbname.".bgt_kode  where kodebudget = '".$param['kodebudget2']."'";
		$res=fetchdata($str);
		$akun=$res[0]['noakun'];
			
		if(count($res)=='0'){
			$akun="No Akun ".$param['kodebudget2']." belum diset. Silakan diset terlebih dahulu.";
			echo $akun;
			exit;
		}
		
		$str = "delete from ".$dbname.".bgt_budget where tahunbudget = '".$tahunbudget."'  and tipebudget='".$tipebudget."' and kodebudget='".$kodebudget2."' and kodeorg like '".$station."%'".bgt_ppp_bukan('kodeorg');
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		$str="select kodeorganisasi, namaorganisasi from ".$dbname.".organisasi where induk = '".$station."'";
		$res = fetchdata($str);
		$jlh = count($res);
		foreach($res as $bar){
			if($param['kodebudget2']=='PKSM'){
				$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`noakun` ,`rupiah` ,`updateby` ,`lastupdate`,`aruskas`)
				VALUES ('".$tipebudget."', '".$tahunbudget."', '".$bar['kodeorganisasi']."', '".$kodebudget2."', '".$akun."', '".($jumlahpertahun2/$jlh)."', '".$_SESSION['standard']['userid']."',
				CURRENT_TIMESTAMP,'".$aruskas."')";
				try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }	
			}
			if($param['kodebudget2']=='SERVICE'){			
				$str="insert into ".$dbname.".bgt_budget (tahunbudget, kodeorg, tipebudget, kodebudget,`noakun` ,kodevhc, rupiah,jumlah,satuanj,updateby,aruskas) values
				('".$tahunbudget."','".$bar['kodeorganisasi']."','".$tipebudget."','".$kodebudget2."', '".$akun."','".$bar['kodeorganisasi']."','".($jumlahpertahun2/$jlh)."','".($param['jamws']/$jlh)."','JAM','".$_SESSION['standard']['userid']."','".$aruskas."')";
				try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }
			}
		}
	}	
}
//save tab3
if($tab=='3'){  
	if($aruskas==''){
		#exit("Warning : Aruskas harus diisi.");
	}
	$tipebudget =$_POST['tipebudget'];
	$tahunbudget=$_POST['tahunbudget'];
	$mesin      =$_POST['mesin'];
	$kodebudget3=$_POST['kodebudget3'];
	$totalbiaya3=$_POST['totalbiaya3'];
	$kodevhc3   =$_POST['kodevhc3'];
	$jumlahjam3 =$_POST['jumlahjam3'];
	$satuan3    =$_POST['satuan3'];
	
	$kunci      =$_POST['kunci'];
	$nomesin    =$_POST['nomesin'];
	
	if($kunci!=''){
		#edit
		$str="select * from ".$dbname.".bgt_biaya_jam_ken_vs_alokasi where tahunbudget ='".$tahunbudget."' and kodevhc ='".$kodevhc3."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$sisajam.=($bar->jamsetahun)-($bar->teralokasi);
			$setahunjam=$bar->jamsetahun;
			$teralokasijam=$bar->teralokasi;
		}
		if($jumlahjam3>$sisajam){
			$hkef="Error: Kendaraan ".$kodevhc3." sudah teralokasi sebesar ".$teralokasijam." jam dari total ".$setahunjam." jam, hanya dapat digunakan sebanyak ".$sisajam." jam.";
			echo $hkef;
			exit;
		}
		$str = "delete from ".$dbname.".bgt_budget where kunci = '".$kunci."'";
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		$str="select * from ".$dbname.".bgt_budget where tipebudget = '".$tipebudget."' and kodebudget like 'VHC%' and tahunbudget ='".$tahunbudget."' and kodeorg ='".$mesin."' and kodevhc ='".$kodevhc3."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$hkef.=$bar->kodevhc." ".$bar->rupiah;
		}
		if($hkef!=''){
			$hkef='Error: Data sudah ada : '.$hkef;
			echo $hkef;
			exit;
		}

		$str="select * from ".$dbname.".bgt_kode where kodebudget = 'VHC'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$akun='';
		while($bar= $res->fetch()){
			$akun.=$bar->noakun;
		}
		if($akun==''){
			$akun='Error:No Akun VHC untuk PKS belum ada. Silakan diset terlebih dahulu.';
			echo $akun;
			exit;
		}
		
		$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`kodevhc` ,`volume` ,`jumlah`,`satuanv`,`noakun`,`rupiah` ,`updateby` ,`lastupdate`,`aruskas`)
		VALUES ('".$tipebudget."', '".$tahunbudget."', '".$nomesin."', '".$kodebudget3."', '".$kodevhc3."', '".$jumlahjam3."','".$jumlahjam3."', '".$satuan3."','".$akun."','".($totalbiaya3)."', '".$_SESSION['standard']['userid']."',CURRENT_TIMESTAMP,'".$aruskas."')";
		try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }	
		
	}else{
		#input
		
		$str="select * from ".$dbname.".bgt_biaya_jam_ken_vs_alokasi
			where tahunbudget ='".$tahunbudget."' and kodevhc ='".$kodevhc3."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$sisajam.=($bar->jamsetahun)-($bar->teralokasi);
			$setahunjam=$bar->jamsetahun;
			$teralokasijam=$bar->teralokasi;
		}
		if($jumlahjam3>$sisajam){
			$hkef="Error: Kendaraan ".$kodevhc3." sudah teralokasi sebesar ".$teralokasijam." jam dari total ".$setahunjam." jam, hanya dapat digunakan sebanyak ".$sisajam." jam.";
			echo $hkef;
			exit;
		}
		$str="select * from ".$dbname.".bgt_budget
			where tipebudget = '".$tipebudget."' and kodebudget like 'VHC%' and tahunbudget ='".$tahunbudget."' and kodeorg ='".$mesin."' and kodevhc ='".$kodevhc3."'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$hkef='';
		while($bar= $res->fetch()){
			$hkef.=$bar->kodevhc." ".$bar->rupiah;
		}
		if($hkef!=''){
			$hkef='Error: Data sudah ada : '.$hkef;
			echo $hkef;
			exit;
		}

		$str="select * from ".$dbname.".bgt_kode where kodebudget = 'VHC'";
		$res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_OBJ);
		$akun='';
		while($bar= $res->fetch()){
			$akun.=$bar->noakun;
		}
		if($akun==''){
			$akun='Error:No Akun VHC untuk PKS belum ada. Silakan diset terlebih dahulu.';
			echo $akun;
			exit;
		}
		
		$str = "delete from ".$dbname.".bgt_budget where tahunbudget = '".$tahunbudget."'  and tipebudget='".$tipebudget."' and kodebudget='".$kodebudget3."' and kodeorg like '".$station."%' and kodevhc='".$kodevhc3."'".bgt_ppp_bukan('kodeorg'); //exit("error".$str);
		try{$owlPDO->exec($str);}catch(PDOException $e){echo " Gagal," . addslashes($e->getMessage());}
		
		$str="select kodeorganisasi, namaorganisasi from ".$dbname.".organisasi where induk = '".$station."'";
		$jlh = count(fetchdata($str));
		$res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
		$res->setFetchMode(PDO::FETCH_ASSOC);
		while($bar=$res->fetch()){	
			$str="INSERT INTO ".$dbname.".`bgt_budget` (`tipebudget` ,`tahunbudget` ,`kodeorg` ,`kodebudget` ,`kodevhc` ,`volume` ,`jumlah`,`satuanv`,`noakun`,`rupiah` ,`updateby` ,`lastupdate`,`aruskas`)
			VALUES ('".$tipebudget."', '".$tahunbudget."', '".$bar['kodeorganisasi']."', '".$kodebudget3."', '".$kodevhc3."', '".($jumlahjam3/$jlh)."','".($jumlahjam3/$jlh)."', '".$satuan3."','".$akun."','".($totalbiaya3/$jlh)."', '".$_SESSION['standard']['userid']."',CURRENT_TIMESTAMP,'".$aruskas."')";
			try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }	
		}
	}
}

//save sebaran
if($tab=='9'){

    $kunci=$_POST['kunci'];
    $rp01=$_POST['rp01'];
    $rp02=$_POST['rp02'];
    $rp03=$_POST['rp03'];
    $rp04=$_POST['rp04'];
    $rp05=$_POST['rp05'];
    $rp06=$_POST['rp06'];
    $rp07=$_POST['rp07'];
    $rp08=$_POST['rp08'];
    $rp09=$_POST['rp09'];
    $rp10=$_POST['rp10'];
    $rp11=$_POST['rp11'];
    $rp12=$_POST['rp12'];
    $fis01=$_POST['fis01'];
    $fis02=$_POST['fis02'];
    $fis03=$_POST['fis03'];
    $fis04=$_POST['fis04'];
    $fis05=$_POST['fis05'];
    $fis06=$_POST['fis06'];
    $fis07=$_POST['fis07'];
    $fis08=$_POST['fis08'];
    $fis09=$_POST['fis09'];
    $fis10=$_POST['fis10'];
    $fis11=$_POST['fis11'];
    $fis12=$_POST['fis12'];

    $str="select * from ".$dbname.".bgt_distribusi where kunci = '".$kunci."'";
    $res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
    $res->setFetchMode(PDO::FETCH_OBJ);
    $hkef='';
    while($bar= $res->fetch())
    {
        $hkef.=$bar->kunci;
    }
    if($hkef!=''){
        $hkef='Error:Data sudah ada : '.$hkef;
    }

    
    if($hkef=='')
    $str="INSERT INTO ".$dbname.".`bgt_distribusi` (
    `kunci` ,
    `rp01` ,
    `rp02` ,
    `rp03` ,
    `rp04` ,
    `rp05` ,
    `rp06` ,
    `rp07` ,
    `rp08` ,
    `rp09` ,
    `rp10` ,
    `rp11` ,
    `rp12` ,
    `fis01` ,
    `fis02` ,
    `fis03` ,
    `fis04` ,
    `fis05` ,
    `fis06` ,
    `fis07` ,
    `fis08` ,
    `fis09` ,
    `fis10` ,
    `fis11` ,
    `fis12` ,
    `updateby` ,
    `lastupdate` 
    )
    VALUES (
    '".$kunci."', '".$rp01."', '".$rp02."', '".$rp03."', '".$rp04."', '".$rp05."', '".$rp06."', '".$rp07."', '".$rp08."', '".$rp09."', '".$rp10."', '".$rp11."', '".$rp12."', 
        '".$fis01."', '".$fis02."', '".$fis03."', '".$fis04."', '".$fis05."', '".$fis06."', '".$fis07."', '".$fis08."', '".$fis09."', '".$fis10."', '".$fis11."', '".$fis12."',
        '".$_SESSION['standard']['userid']."',
    CURRENT_TIMESTAMP 
    )"; else
    $str="UPDATE ".$dbname.".`bgt_distribusi` SET `rp01` = '".$rp01."', `rp02` = '".$rp02."', `rp03` = '".$rp03."', `rp04` = '".$rp04."', `rp05` = '".$rp05."', `rp06` = '".$rp06."', `rp07` = '".$rp07."', `rp08` = '".$rp08."', `rp09` = '".$rp09."', `rp10` = '".$rp10."', `rp11` = '".$rp11."', `rp12` = '".$rp12."',
        `fis01` = '".$fis01."', `fis02` = '".$fis02."', `fis03` = '".$fis03."', `fis04` = '".$fis04."', `fis05` = '".$fis05."', `fis06` = '".$fis06."', `fis07` = '".$fis07."', `fis08` = '".$fis08."', `fis09` = '".$fis09."', `fis10` = '".$fis10."', `fis11` = '".$fis11."', `fis12` = '".$fis12."' WHERE kunci = '".$kunci."'";
  try{$owlPDO->exec($str); }catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }
}
?>