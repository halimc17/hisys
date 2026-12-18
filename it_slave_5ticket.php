<?php
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
require_once('lib/ticketlib.php');

$method = checkPostGet('method','');
$kodept = trim(checkPostGet('kodept',''));
$aktif  = checkPostGet('aktif','');
$email  = checkPostGet('email','');
$pic    = checkPostGet('pic','');

if(!bolehSetupTicket()){
	exit("Warning: Anda tidak memiliki akses ke menu ini.");
}

switch($method){
	case'insert':
	case'update':
		$res = fetchdata("select kodeorganisasi from ".$dbname.".organisasi where tipe='PT' and kodeorganisasi='".addslashes($kodept)."'");
		if($kodept=='' or empty($res)){
			exit("Warning: PT belum dipilih atau tidak terdaftar.");
		}
		$kodept = $res[0]['kodeorganisasi'];
		if($aktif!=='0' and $aktif!=='1'){
			exit("Warning: Status tidak valid.");
		}

		$daftarEmail = array_values(array_unique(array_filter(array_map('trim',explode(',',$email)),'strlen')));
		foreach($daftarEmail as $alamat){
			if(!preg_match('/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/D',$alamat)){
				exit("Warning: Format email tidak valid : ".htmlspecialchars($alamat));
			}
		}
		$email = implode(',',$daftarEmail);
		if(strlen($email)>250){
			exit("Warning: Email maksimal 250 karakter.");
		}

		$daftarPic=[];
		foreach(array_filter(array_map('trim',explode(',',$pic)),'strlen') as $user){
			$res = fetchdata("select namauser from ".$dbname.".user where status='1' and namauser='".addslashes($user)."'");
			if(empty($res)){
				exit("Warning: User penangan tidak aktif atau tidak terdaftar : ".htmlspecialchars($user));
			}
			$daftarPic[$res[0]['namauser']]=$res[0]['namauser'];
		}
		if($aktif=='1' and empty($daftarEmail)){
			exit("Warning: Email wajib diisi bila status Aktif.");
		}
		if($aktif=='1' and empty($daftarPic)){
			exit("Warning: Penangan wajib dipilih bila status Aktif.");
		}

		$ada = fetchdata("select kodept from ".$dbname.".it_5ticket where kodept='".addslashes($kodept)."'");
		if($method=='insert' and !empty($ada)){
			exit("Warning: Setup PT ".$kodept." sudah ada, gunakan tombol edit.");
		}
		if($method=='update' and empty($ada)){
			exit("Warning: Setup PT ".$kodept." tidak ditemukan.");
		}

		$isi = "aktif='".$aktif."',email='".addslashes($email)."',pic='".addslashes(implode(',',$daftarPic))."',lastuser='".addslashes($_SESSION['standard']['username'])."'";
		if($method=='insert'){
			$str = "insert into ".$dbname.".it_5ticket set kodept='".addslashes($kodept)."',".$isi;
		}else{
			$str = "update ".$dbname.".it_5ticket set ".$isi." where kodept='".addslashes($kodept)."'";
		}
		try{
			$owlPDO->exec($str);
		}catch(PDOException $e){
			echo " Gagal: ".addslashes($e->getMessage());
		}
	break;

	case'delete':
		try{
			$owlPDO->exec("delete from ".$dbname.".it_5ticket where kodept='".addslashes($kodept)."'");
		}catch(PDOException $e){
			echo " Gagal: ".addslashes($e->getMessage());
		}
	break;

	case'loaddata':
		$res = fetchdata("select a.*,b.namaorganisasi from ".$dbname.".it_5ticket a left join ".$dbname.".organisasi b on a.kodept=b.kodeorganisasi order by a.kodept asc");
		echo"<table class=sortable cellspacing=1 border=0>
			<thead>
			<tr class=rowheader>
				<td align=center>No</td>
				<td align=center>PT</td>
				<td align=center>Status</td>
				<td align=center>Email Notifikasi</td>
				<td align=center>Penangan (PIC)</td>
				<td align=center>Diubah Oleh</td>
				<td align=center>Terakhir Diubah</td>
				<td align=center>".$_SESSION['lang']['action']."</td>
			</tr>
			</thead>
			<tbody>";
		if(empty($res)){
			echo"<tr class=rowcontent><td colspan=8 align=center>Belum ada data.</td></tr>";
		}
		$no=0;
		foreach($res as $bar){
			$no++;
			$pt = htmlspecialchars($bar['kodept'],ENT_QUOTES);
			echo"<tr class=rowcontent id='baris_".$pt."' data-aktif='".(int)$bar['aktif']."' data-email='".htmlspecialchars($bar['email'],ENT_QUOTES)."' data-pic='".htmlspecialchars($bar['pic'],ENT_QUOTES)."'>
				<td align=center>".$no."</td>
				<td>".$pt." - ".htmlspecialchars((string)$bar['namaorganisasi'])."</td>
				<td align=center>".($bar['aktif']=='1' ? "Aktif" : "Tidak Aktif")."</td>
				<td>".str_replace(',','<br>',htmlspecialchars($bar['email']))."</td>
				<td>".str_replace(',','<br>',htmlspecialchars($bar['pic']))."</td>
				<td>".htmlspecialchars($bar['lastuser'])."</td>
				<td align=center>".date('d-m-Y H:i',strtotime($bar['lastupdate']))."</td>
				<td align=center>
					<img src=images/application/application_edit.png class=resicon title='Edit' onclick=\"edit('".$pt."');\">
					<img src=images/application/application_delete.png class=resicon title='Delete' onclick=\"hapus('".$pt."');\">
				</td>
			</tr>";
		}
		echo"</tbody></table>";
	break;

	default:
	break;
}
?>