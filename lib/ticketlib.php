<?php
/*
 * Fungsi bantu fitur Ticket (tombol Ticket di samping judul menu dan menu Ticket Report).
 * Diatur per PT di IT > Setup > Setup Ticket (it_5ticket.php), tabel it_5ticket : aktif, email, pic (username).
 * Email dan pic boleh lebih dari satu, dipisah koma. PT yang tidak ada di tabel dianggap belum aktif.
 * Email dikirim lewat akun MAILSYS (Setup > IP Timbangan). Telegram belum dipakai.
 */
## Penanda respons berhasil, supaya isi tiket yang memuat kata error / gagal tidak dianggap kesalahan oleh JS
if(!defined('TICKET_OK')){
	define('TICKET_OK','<!--TICKET_OK-->');
}

## Nilai bawaan, hanya dipakai selama tabel it_5ticket belum dibuat
if(!defined('TICKET_BAWAAN')){
	define('TICKET_BAWAAN',[['kodept'=>'PPP','aktif'=>'1','email'=>'it.palmadev@hiplantation.co.id','pic'=>'sendi.bagaskara']]);
}

## Status tiket (kolom status) : 0 buka, 4 selesai oleh penangan dan menunggu konfirmasi pelapor, 1 solved, 3 ditolak
if(!defined('TICKET_PRIORITAS')){
	define('TICKET_PRIORITAS',['0'=>'Rendah','1'=>'Normal','2'=>'Tinggi','3'=>'Mendesak']);
	define('TICKET_HARI_PENGINGAT',1);      ## hari kerja tanpa balasan penangan sebelum pengingat
	define('TICKET_HARI_TERLAMBAT',3);      ## hari kerja tiket terbuka sebelum ditandai terlalu lama
}

## Status tampilan : kode, label, warna
function statusTicket($bar,$adaBalasan=false){
	if($bar['status']=='3'){
		return ['tolak','Ditolak','#e74c3c'];
	}
	if($bar['status']=='1'){
		return ['solved','Solved','#26a69a'];
	}
	if($bar['status']=='4'){
		return ['selesai','Selesai oleh IT','#2e86c1'];
	}
	if($bar['persetujuan']=='9'){
		return ['approval','Waiting Approval','#084a04'];
	}
	if($bar['persetujuan']=='0'){
		return ['draft','Belum Post','#c0392b'];
	}
	if(!empty($bar['responsdate']) or $adaBalasan){
		return ['proses','Dalam Proses','#d4a017'];
	}
	return ['menunggu','Menunggu','#7f8c8d'];
}

## Tombol status di daftar tiket. Belum Post dan Waiting Approval tetap memakai aksi lama.
function tombolStatusTicket($bar,$adaBalasan=false){
	$st = statusTicket($bar,$adaBalasan);
	$gaya = "style=\"background-color:".$st[2].";color:white;border-color:".$st[2].";\"";
	if($st[0]=='draft'){
		$label = ($bar['category_ticket']=='5') ? "Ajukan" : "Post";
		return "<button style=\"background-color:red;color:white;border-color:white;\" title='Post ?' class=mybutton onclick=getticketsupportajukan(".(int)$bar['id'].",".(int)$bar['info_menu'].")>".$label."</button>";
	}
	if($st[0]=='approval' or ($st[0]=='tolak' and $bar['persetujuan']=='3')){
		return "<button ".$gaya." onclick=gethistoriapproval('".(int)$bar['id']."','event','UNPOST') class=mybutton>".$st[1]."</button>";
	}
	$judul = ($st[0]=='selesai') ? "Menunggu konfirmasi pelapor" : "Click untuk membuka ticket";
	return "<button ".$gaya." title='".$judul."' class=mybutton onclick=openConvhelppopup('".(int)$bar['id']."')>".$st[1]."</button>";
}

function namaPrioritasTicket($nilai){
	$daftar = TICKET_PRIORITAS;
	return isset($daftar[(string)$nilai]) ? $daftar[(string)$nilai] : 'Normal';
}

## Prioritas : pilihan untuk penangan selama tiket belum Solved, selain itu label berwarna
function prioritasTicket($bar,$bisaUbah,$idmenu=0){
	$warna = ['0'=>'#7f8c8d','1'=>'#3498db','2'=>'#e67e22','3'=>'#c0392b'];
	$nilai = isset($warna[(string)$bar['prioritas']]) ? (string)$bar['prioritas'] : '1';
	if($bisaUbah and ($bar['status']=='0' or $bar['status']=='4') and $bar['persetujuan']=='1'){
		$opt='';
		foreach(TICKET_PRIORITAS as $kode=>$nama){
			$opt.="<option value='".$kode."'".($kode==$nilai ? " selected" : "").">".$nama."</option>";
		}
		return "<select class='select2 help' onchange=\"gantiprioritasticket('".(int)$bar['id']."','".(int)$idmenu."',this.value)\">".$opt."</select>";
	}
	return "<span style=\"display:inline-block;background-color:".$warna[$nilai].";color:#fff;border-radius:0.3rem;padding:3px 10px;\">".namaPrioritasTicket($nilai)."</span>";
}

## Pilihan penilaian 1-5 untuk pelapor
function pilihanRatingTicket(){
	$label = ['1'=>'Sangat Kurang','2'=>'Kurang','3'=>'Cukup','4'=>'Baik','5'=>'Sangat Baik'];
	$hasil = "";
	foreach($label as $nilai=>$nama){
		$hasil.="<label style='margin-right:12px;cursor:pointer;white-space:nowrap;'><input type=radio name=ratingticket value='".$nilai."'> <span style='color:#d4a017;'>".str_repeat('&#9733;',(int)$nilai)."</span> ".$nama."</label>";
	}
	return $hasil;
}

## Hari libur GLOBAL dari Setup Hari Libur
function hariLiburTicket(){
	global $dbname;
	global $owlPDO;
	static $libur=null;

	if($libur===null){
		$libur=[];
		$res = $owlPDO->query("select tanggal from ".$dbname.".sdm_5harilibur where kebun='GLOBAL' and keterangan='libur' and tanggal>='".date('Y-m-d',strtotime('-2 year'))."'")->fetchAll(PDO::FETCH_ASSOC);
		foreach($res as $bar){
			$libur[$bar['tanggal']]=true;
		}
	}
	return $libur;
}

## Jumlah hari kerja penuh di antara dua tanggal (tidak menghitung tanggal awal dan akhir), tanpa Sabtu, Minggu, dan libur
function hariKerjaTicket($dari,$sampai){
	$libur = hariLiburTicket();
	$jumlah = 0;
	$tgl = strtotime(date('Y-m-d',strtotime($dari)).' +1 day');
	$akhir = strtotime(date('Y-m-d',strtotime($sampai)));
	while($tgl<$akhir and $jumlah<1000){
		if(date('N',$tgl)<6 and !isset($libur[date('Y-m-d',$tgl)])){
			$jumlah++;
		}
		$tgl = strtotime('+1 day',$tgl);
	}
	return $jumlah;
}

## Tiket terbuka yang sudah terlalu lama
function ticketTerlambat($bar){
	return $bar['status']=='0' and $bar['persetujuan']=='1' and hariKerjaTicket($bar['date'],date('Y-m-d H:i:s'))>=TICKET_HARI_TERLAMBAT;
}

## Durasi dalam jam menjadi teks
function durasiTicket($jam){
	if($jam===null or $jam===''){
		return '-';
	}
	$jam = max(0,(float)$jam);
	if($jam<24){
		return number_format($jam,1,',','.')." jam";
	}
	return floor($jam/24)." hari ".round(fmod($jam,24))." jam";
}

## Proses otomatis : pengingat ke penangan. Tiket hanya Solved lewat konfirmasi pelapor. Paling sering 10 menit sekali.
function prosesOtomatisTicket(){
	global $dbname;
	global $owlPDO;
	static $sudah=false;

	if($sudah){
		return;
	}
	$sudah=true;
	$penanda = __DIR__.'/../fileupload/owlreport/.otomatis';
	if(is_file($penanda) and filemtime($penanda)>time()-600){
		return;
	}
	if(!is_dir(dirname($penanda))){
		@mkdir(dirname($penanda),0777,true);
	}
	@touch($penanda);

	try{
		## Pengingat, sekali sehari per tiket, untuk tiket yang belum dibalas penangan
		$res = $owlPDO->query("select id,date from ".$dbname.".owlhelp_ticket where status='0' and persetujuan='1' and responsdate is null
			and (pengingatdate is null or pengingatdate<'".date('Y-m-d')."') and date<'".date('Y-m-d')."'")->fetchAll(PDO::FETCH_ASSOC);
		foreach($res as $bar){
			if(hariKerjaTicket($bar['date'],date('Y-m-d H:i:s'))<TICKET_HARI_PENGINGAT){
				continue;
			}
			$owlPDO->exec("update ".$dbname.".owlhelp_ticket set pengingatdate='".date('Y-m-d')."' where id='".(int)$bar['id']."'");
			kabariTicket($bar['id'],'pengingat','','',true);
		}
	}catch(Throwable $e){
		error_log('Proses otomatis ticket : '.$e->getMessage());
	}
}

## Pop up sekali untuk pelapor saat tiketnya diselesaikan atau ditandai Solved oleh IT. Dipanggil dari pengecekan lonceng.
function popupTicket(){
	global $dbname;
	global $owlPDO;

	try{
		prosesOtomatisTicket();
		$res = $owlPDO->query("select id,subject,info_menu,status,selesaidate,solveddate from ".$dbname.".owlhelp_ticket
			where username='".addslashes($_SESSION['standard']['username'])."' and status in ('4','1') and popup=0 order by id asc limit 1")->fetchAll(PDO::FETCH_ASSOC);
		if(empty($res)){
			return null;
		}
		## hanya tampil di satu halaman, walau beberapa halaman mengecek bersamaan
		if($owlPDO->exec("update ".$dbname.".owlhelp_ticket set popup=1 where id='".(int)$res[0]['id']."' and popup=0")<1){
			return null;
		}
		$catatan='';
		$dt = $owlPDO->query("select description from ".$dbname.".owlhelp_ticket_dt where idht='".(int)$res[0]['id']."' order by iddt desc limit 1")->fetchAll(PDO::FETCH_ASSOC);
		if(!empty($dt)){
			$catatan = trim(html_entity_decode(strip_tags(str_replace(['<br>','<br />','</p>'],"\n",$dt[0]['description'])),ENT_QUOTES,'UTF-8'));
		}
		## pastikan UTF-8 supaya json_encode lonceng tidak gagal
		$utf8 = function($teks){ return mb_check_encoding($teks,'UTF-8') ? $teks : mb_convert_encoding($teks,'UTF-8','ISO-8859-1'); };
		return [
			'id'      => (int)$res[0]['id'],
			'subject' => $utf8((string)$res[0]['subject']),
			'status'  => ($res[0]['status']=='1' ? 'solved' : 'selesai'),
			'tanggal' => date('d-m-Y H:i',strtotime($res[0]['status']=='1' ? $res[0]['solveddate'] : $res[0]['selesaidate'])),
			'catatan' => mb_substr($utf8($catatan),0,500,'UTF-8')
		];
	}catch(Throwable $e){
		## kolom baru belum ada atau kesalahan lain : lonceng tetap jalan
		return null;
	}
}

## Setup ticket seluruh PT : [kodept => [aktif, email, pic[]]]
function setupTicket(){
	global $dbname;
	global $owlPDO;
	static $setup=null;

	if($setup===null){
		## tidak memakai fetchdata, karena tabel yang belum ada akan menghentikan semua halaman
		try{
			$res = $owlPDO->query("select kodept,aktif,email,pic from ".$dbname.".it_5ticket")->fetchAll(PDO::FETCH_ASSOC);
		}catch(PDOException $e){
			$res = ($e->getCode()=='42S02') ? TICKET_BAWAAN : [];
		}
		$setup=[];
		foreach($res as $bar){
			$pic = array_filter(array_map('trim',explode(',',$bar['pic'])),'strlen');
			$setup[$bar['kodept']] = [
				'aktif' => ($bar['aktif']=='1' and !empty($pic)),
				'email' => str_replace(' ','',$bar['email']),
				'pic'   => $pic
			];
		}
	}
	return $setup;
}

## Akses menu Setup Ticket, mengikuti aturan tampil menu di master_mainMenu.php
function bolehSetupTicket(){
	global $dbname;

	if(isset($_SESSION['security']) and $_SESSION['security']=='off'){
		return true;
	}
	$res = fetchdata("select id,access_level from ".$dbname.".menu where action='it_5ticket'");
	if(empty($res)){
		return false;
	}
	if($_SESSION['access_type']=='detail'){
		return in_array($res[0]['id'],explode(',',isset($_SESSION['allpriv']) ? $_SESSION['allpriv'] : ''));
	}
	return $res[0]['access_level']>=$_SESSION['standard']['access_level'];
}

function ptTicketAktif($pt){
	$setup = setupTicket();
	return $pt!='' and isset($setup[$pt]) and $setup[$pt]['aktif'];
}

## PT aktif yang ditangani user login
function ptDitanganiTicket(){
	$hasil=[];
	foreach(setupTicket() as $pt=>$val){
		if($val['aktif'] and in_array(strtolower($_SESSION['standard']['username']),array_map('strtolower',$val['pic']),true)){
			$hasil[]=$pt;
		}
	}
	return $hasil;
}

## Tombol dan menu ticket : user dari PT yang aktif, atau penangan tiket
function ticketBolehDipakai(){
	if(!empty($_SESSION['empl']['lokasitugas']) and ptTicketAktif(getindukPT($_SESSION['empl']['lokasitugas']))){
		return true;
	}
	return count(ptDitanganiTicket())>0;
}

## Tombol Ticket untuk menu yang judulnya tidak memakai getMenu(), dipanggil dari OPEN_BOX. Hanya sekali per halaman.
function judulDenganTicket($title){
	global $dbname;
	static $selesai=false;

	if($selesai or trim(strip_tags($title))==''){
		return $title;
	}
	$selesai=true;
	$file = basename($_SERVER['SCRIPT_NAME']);
	if(strpos($file,'slave')!==false or !empty($GLOBALS['getMenuDipakai']) or !is_file($file) or stripos(file_get_contents($file),'getMenu(')!==false or !ticketBolehDipakai()){
		return $title;
	}
	$res = fetchdata("select id from ".$dbname.".menu where action='".addslashes(basename($file,'.php'))."' order by hide asc limit 1");
	if(empty($res)){
		return $title;
	}
	$tombol = "&nbsp;<span class='badge badge-warning badge-smaller' style='vertical-align: text-top;cursor:pointer;' title='Add Ticket' onclick=reporthelppopup('".$res[0]['id']."');>Ticket</span>";
	$posisi = strpos($title,'</span>');
	if($posisi===false){
		return $title.$tombol;
	}
	return substr($title,0,$posisi+7).$tombol.substr($title,$posisi+7);
}
## PT pemilik tiket, dari unit pelapor
function ptTicket($ticket){
	return empty($ticket['kodeorg']) ? '' : getindukPT(substr($ticket['kodeorg'],0,4));
}

function isPetugasTicket($ticket){
	return !empty($ticket) and in_array(ptTicket($ticket),ptDitanganiTicket(),true);
}

## karyawanid penangan tiket untuk satu PT
function petugasTicket($pt){
	global $dbname;

	$setup = setupTicket();
	if(!ptTicketAktif($pt)){
		return [];
	}
	$nama=[];
	foreach($setup[$pt]['pic'] as $user){
		$nama[]=addslashes($user);
	}
	$petugas=[];
	$res = fetchdata("select karyawanid from ".$dbname.".user where status='1' and namauser in ('".implode("','",$nama)."')");
	foreach($res as $bar){
		$petugas[]=(int)$bar['karyawanid'];
	}
	return $petugas;
}

## Jenis Unposting hanya tampil bila approval UNPOST sudah di-setup
function unpostingAktif(){
	global $dbname;

	$res = fetchdata("select count(*) as jumlah from ".$dbname.".setup_approval where jenispersetujuan='UNPOST'");
	return $res[0]['jumlah']>0;
}

function getTicket($id){
	global $dbname;

	$res = fetchdata("select * from ".$dbname.".owlhelp_ticket where id='".(int)$id."'");
	return empty($res) ? [] : $res[0];
}

function isPemilikTicket($ticket){
	return !empty($ticket) and strtolower($ticket['username'])==strtolower($_SESSION['standard']['username']);
}

## Boleh diubah / dihapus : pemilik, belum diajukan, belum ditutup, belum ada balasan
function ticketBisaDiubah($ticket){
	global $dbname;

	if(!isPemilikTicket($ticket) or $ticket['status']!='0' or $ticket['persetujuan']!='0'){
		return false;
	}
	$res = fetchdata("select count(*) as jumlah from ".$dbname.".owlhelp_ticket_dt where idht='".(int)$ticket['id']."'");
	return $res[0]['jumlah']==0;
}

## Boleh membalas : penangan, pemilik, yang ditunjuk menindaklanjuti, atau yang pernah membalas
function ticketBisaDibalas($ticket){
	global $dbname;

	if(empty($ticket) or $ticket['status']!='0' or $ticket['persetujuan']!='1'){
		return false;
	}
	if(isPetugasTicket($ticket) or isPemilikTicket($ticket)){
		return true;
	}
	$res = fetchdata("select count(*) as jumlah from ".$dbname.".owlhelp_ticket_dt where idht='".(int)$ticket['id']."'
		and (username='".addslashes($_SESSION['standard']['username'])."' or (pictindaklajut!='' and pictindaklajut+0='".(int)$_SESSION['standard']['userid']."'))");
	return $res[0]['jumlah']>0;
}

## Nomor WhatsApp menjadi 62xxxx, kosong bila tidak valid
function normalisasiWa($nomor){
	$nomor = preg_replace('/[\s().+-]/','',(string)$nomor);
	if(!preg_match('/^[0-9]+$/',$nomor)){
		return '';
	}
	if(substr($nomor,0,1)=='0'){
		$nomor = '62'.substr($nomor,1);
	}elseif(substr($nomor,0,1)=='8'){
		$nomor = '62'.$nomor;
	}
	return preg_match('/^628[0-9]{7,11}$/',$nomor) ? $nomor : '';
}

function linkWaTicket($nomor,$id){
	$wa = normalisasiWa($nomor);
	if($wa==''){
		return '';
	}
	$pesan = rawurlencode('Halo, kami dari Tim IT terkait Ticket #'.(int)$id.'.');
	return "<a href='https://wa.me/".$wa."?text=".$pesan."' target='_blank' rel='noopener noreferrer' onclick='event.stopPropagation();' style='color:#128C7E;font-weight:bold;' title='Chat WhatsApp'>WA: ".$wa."</a>";
}

## Nomor WA terakhir yang dipakai user, bila belum ada diambil dari data karyawan
function waTerakhir(){
	global $dbname;

	$res = fetchdata("select nohandphone from ".$dbname.".owlhelp_ticket where username='".addslashes($_SESSION['standard']['username'])."' and nohandphone!='' order by id desc limit 1");
	if(!empty($res)){
		return normalisasiWa($res[0]['nohandphone']);
	}
	$res = fetchdata("select nohp from ".$dbname.".datakaryawan where karyawanid='".(int)$_SESSION['standard']['userid']."'");
	return empty($res) ? '' : normalisasiWa($res[0]['nohp']);
}

## Isi editor : hanya tag dan atribut yang aman
function bersihkanHtmlTicket($html){
	$html = preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is','',(string)$html);
	$html = strip_tags($html,'<p><br><b><strong><i><em><u><s><sub><sup><ul><ol><li><table><thead><tbody><tr><th><td><caption><blockquote><h1><h2><h3><h4><h5><h6><pre><span><div><hr><a><img>');
	if(trim($html)==''){
		return '';
	}
	$boleh = ['href','src','alt','title','width','height','colspan','rowspan','align','border','cellpadding','cellspacing','style'];
	$lama = libxml_use_internal_errors(true);
	$dom = new DOMDocument();
	$dom->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'.$html.'</body></html>');
	libxml_clear_errors();
	libxml_use_internal_errors($lama);

	foreach($dom->getElementsByTagName('*') as $el){
		if(in_array($el->nodeName,['html','head','meta','body'])){
			continue;
		}
		$hapus=[];
		foreach($el->attributes as $atr){
			$nama  = strtolower($atr->nodeName);
			$nilai = strtolower(preg_replace('/[\x00-\x20]+/','',$atr->nodeValue));
			if(!in_array($nama,$boleh)){
				$hapus[]=$atr->nodeName;
			}elseif($nama=='href' and !preg_match('#^(https?:|mailto:)#',$nilai)){
				$hapus[]=$atr->nodeName;
			}elseif($nama=='src' and !preg_match('#^(https?:|data:image/(png|jpe?g|gif);)#',$nilai)){
				$hapus[]=$atr->nodeName;
			}elseif($nama=='style' and preg_match('#url\(|expression|position|javascript|behavior|\\\\#',$nilai)){
				$hapus[]=$atr->nodeName;
			}
		}
		foreach($hapus as $nama){
			$el->removeAttribute($nama);
		}
	}

	$hasil='';
	foreach($dom->getElementsByTagName('body')->item(0)->childNodes as $anak){
		$hasil.=$dom->saveHTML($anak);
	}
	return $hasil;
}

## Nama file lampiran yang aman dan tidak melebihi kolom tabel (5 file dalam 250 karakter)
function namaFileTicket($awalan,$nama){
	$ext  = strtolower(pathinfo($nama,PATHINFO_EXTENSION));
	$base = preg_replace('/[^A-Za-z0-9_-]+/','_',pathinfo($nama,PATHINFO_FILENAME));
	return substr($awalan.$base,0,42).'.'.$ext;
}

## Simpan lampiran, hasil : nama file dipisah | . Dipanggil di dalam transaksi.
function simpanLampiranTicket($idhelp,$awalan,$valid_ext){
	if(empty($_FILES['file']['name']) or !is_array($_FILES['file']['name'])){
		return '';
	}
	$file = $_FILES['file'];
	$jumlah = count($file['name']);
	if($jumlah>5){
		throw new PDOException("Jumlah maksimal hanya 5 file.");
	}
	if(array_sum($file['size'])>250000000){
		throw new PDOException("File size terlalu besar.");
	}
	## periksa semua dulu, baru disimpan
	for($i=0;$i<$jumlah;$i++){
		if($file['error'][$i]==UPLOAD_ERR_NO_FILE){
			continue;
		}
		if($file['error'][$i]!=0){
			throw new PDOException("File ".$file['name'][$i]." tidak terkirim, periksa ukurannya.");
		}
		if(!in_array(strtolower(pathinfo($file['name'][$i],PATHINFO_EXTENSION)),$valid_ext,true)){
			throw new PDOException("File tidak diizinkan.");
		}
	}
	$path = "fileupload/owlreport/".(int)$idhelp."/";
	if(!file_exists($path)){
		mkdir($path,0777,true);
	}
	$hasil='';
	for($i=0;$i<$jumlah;$i++){
		if($file['error'][$i]!=0){
			continue;
		}
		$nama = namaFileTicket($awalan.($i+1)."_",$file['name'][$i]);
		if(!move_uploaded_file($file['tmp_name'][$i],$path.$nama)){
			throw new PDOException("File tidak bisa disimpan.");
		}
		$hasil.=$nama."|";
	}
	return $hasil;
}

## Lampiran lama tetap ada saat tiket diedit
function gabungLampiranTicket($lama,$baru){
	$semua = array_unique(array_filter(explode('|',$lama.'|'.$baru),'strlen'));
	if(count($semua)>5){
		throw new PDOException("Jumlah maksimal hanya 5 file.");
	}
	return implode('|',$semua).'|';
}

## Notifikasi lonceng. Kejadian dari user tidak dikirim ke pelakunya sendiri, kejadian dari sistem dikirim ke semua.
function notifTicket($id,$isi,$penerima,$sistem=false){
	$pelaku = $sistem ? 0 : (int)$_SESSION['standard']['userid'];
	foreach(array_unique($penerima) as $karyawanid){
		if((int)$karyawanid>0 and (int)$karyawanid!=$pelaku){
			createnotif((int)$id,'TICKET',addslashes($isi),(int)$karyawanid,date('Y-m-d H:i:s'));
		}
	}
}

## Judul tiap kejadian tiket
function kejadianTicket(){
	return [
		'baru'      => 'Tiket Baru',
		'balasan'   => 'Balasan Tiket',
		'selesai'   => 'Tiket Diselesaikan IT',
		'solved'    => 'Tiket Solved',
		'bukaulang' => 'Tiket Dibuka Kembali',
		'tolak'     => 'Tiket Ditolak',
		'pengingat' => 'Pengingat Tiket Belum Dibalas'
	];
}

## Kirim lonceng dan email untuk satu kejadian. Tidak boleh menggagalkan transaksi tiket.
## Penangan dan email PT selalu diberi tahu; pelapor diberi tahu bila bukan dia pelakunya; pengingat hanya ke penangan.
function kabariTicket($id,$kejadian,$catatan='',$tindaklanjut='',$sistem=false){
	$judulKejadian = kejadianTicket();
	try{
		$ticket = getTicket($id);
		if(empty($ticket) or !isset($judulKejadian[$kejadian])){
			return;
		}
		$pelaku = $sistem ? 'Sistem' : $_SESSION['standard']['username'];
		$isi = $judulKejadian[$kejadian]." #".(int)$id."<br>Dari : ".htmlspecialchars($pelaku)."<br>Subject : ".htmlspecialchars($ticket['subject']);
		if($kejadian=='selesai'){
			$isi.="<br>Mohon buka tiket untuk konfirmasi apakah masalah sudah beres.";
		}

		$pt = ptTicket($ticket);
		$setup = setupTicket();
		$penerima = petugasTicket($pt);
		$pelapor = (int)$ticket['pic_client'];
		if($kejadian!='pengingat'){
			$penerima[] = $pelapor;
		}
		if($tindaklanjut!=''){
			$penerima[] = $tindaklanjut;
		}
		notifTicket($id,$isi,$penerima,$sistem);

		$alamat = [];
		if(isset($setup[$pt]) and $setup[$pt]['email']!=''){
			$alamat = explode(',',$setup[$pt]['email']);
		}
		$tambahan = [];
		if($tindaklanjut!=''){
			$tambahan[] = (int)$tindaklanjut;
		}
		if($kejadian!='pengingat' and $kejadian!='baru' and $pelapor>0 and ($sistem or $pelapor!=(int)$_SESSION['standard']['userid'])){
			$tambahan[] = $pelapor;
		}
		foreach($tambahan as $karyawanid){
			if($karyawanid>0){
				$email = getUserEmail($karyawanid);
				if($email!=''){
					$alamat = array_merge($alamat,explode(',',$email));
				}
			}
		}
		$alamat = array_unique(array_filter(array_map('trim',$alamat),'strlen'));
		if(empty($alamat)){
			return;
		}
		$subjek = "[TICKET #".sprintf('%05d',$id)."] ".$judulKejadian[$kejadian]." - ".preg_replace('/[\r\n]+/',' ',$ticket['subject']);
		kirimEmailTicket(implode(',',$alamat),$subjek,isiEmailTicket($ticket,$kejadian,$judulKejadian[$kejadian],$catatan,$pelaku));
	}catch(Throwable $e){
		error_log('Notifikasi ticket #'.(int)$id.' : '.$e->getMessage());
	}
}

function isiEmailTicket($ticket,$kejadian,$judul,$catatan='',$pelaku=''){
	global $enum_fields;

	$status = ['baru'=>'Menunggu','balasan'=>'Dalam Proses','selesai'=>'Selesai oleh IT, menunggu konfirmasi pelapor','solved'=>'Solved','bukaulang'=>'Dalam Proses (dibuka kembali)','tolak'=>'Ditolak','pengingat'=>'Menunggu, belum dibalas'];
	$warna  = ['baru'=>'#285769','balasan'=>'#b7791f','selesai'=>'#2e86c1','solved'=>'#1e7e5a','bukaulang'=>'#b7791f','tolak'=>'#b83227','pengingat'=>'#b83227'];
	if($pelaku==''){
		$pelaku = $_SESSION['standard']['username'];
	}
	$prioritas = TICKET_PRIORITAS;
	$wa     = normalisasiWa($ticket['nohandphone']);
	$pelapor= getKary((int)$ticket['pic_client']);

	$baris = [
		'Nomor Tiket'   => '#'.sprintf('%05d',$ticket['id']),
		'Tanggal'       => date('d-m-Y H:i',strtotime($ticket['date'])),
		'Status'        => $status[$kejadian],
		'Prioritas'     => isset($prioritas[$ticket['prioritas']]) ? $prioritas[$ticket['prioritas']] : 'Normal',
		'Jenis'         => isset($enum_fields[$ticket['category_ticket']]) ? $enum_fields[$ticket['category_ticket']] : '-',
		'Menu'          => function_exists('getNamaMenu2') ? getNamaMenu2((int)$ticket['info_menu']) : '-',
		'Pelapor'       => ($pelapor!='' ? $pelapor.' ('.$ticket['username'].')' : $ticket['username']),
		'Unit'          => ($ticket['kodeorg']!='' ? $ticket['kodeorg'].' - '.getNamaOrg($ticket['kodeorg']) : '-'),
		'No. WhatsApp'  => ($wa!='' ? $wa : '-'),
		'Subject'       => $ticket['subject']
	];

	$td = "padding:8px 12px;border:1px solid #d5dde3;font-size:13px;vertical-align:top;";
	$tab = "<html><body style='margin:0;padding:20px;background-color:#f2f5f7;font-family:Segoe UI,Arial,sans-serif;color:#1f3036;'>
	<table width='680' align='center' cellspacing='0' cellpadding='0' style='background-color:#ffffff;border:1px solid #d5dde3;'>
	<tr><td style='background-color:".$warna[$kejadian].";color:#ffffff;padding:16px 20px;'>
		<div style='font-size:12px;'>HISYS - IT SUPPORT</div>
		<div style='font-size:19px;font-weight:bold;'>".$judul."</div>
	</td></tr>
	<tr><td style='padding:20px;font-size:13px;'>
		Dengan hormat,<br><br>Berikut kami sampaikan informasi tiket dukungan aplikasi HISYS:<br><br>
		<table width='100%' cellspacing='0' cellpadding='0' style='border-collapse:collapse;'>";
	foreach($baris as $label=>$nilai){
		$nilai = htmlspecialchars($nilai);
		if($label=='No. WhatsApp' and $wa!=''){
			$nilai = "<a href='https://wa.me/".$wa."'>".$nilai."</a>";
		}
		$tab.="<tr><td width='150' style='".$td."background-color:#eef3f6;font-weight:bold;'>".$label."</td><td style='".$td."'>".$nilai."</td></tr>";
	}
	$tab.="</table><br>
		<b>Penjelasan</b>
		<div style='border:1px solid #d5dde3;padding:10px 12px;margin-top:6px;'>".bersihkanHtmlTicket($ticket['description'])."</div>";
	if($catatan!=''){
		$tab.="<br><b>Tanggapan dari ".htmlspecialchars($pelaku)." (".date('d-m-Y H:i').")</b>
		<div style='border:1px solid #d5dde3;padding:10px 12px;margin-top:6px;'>".$catatan."</div>";
	}
	if($kejadian=='selesai'){
		$tab.="<br>Mohon pelapor mengonfirmasi melalui aplikasi apakah masalah sudah beres. Tiket berstatus Solved setelah pelapor mengonfirmasi.<br>";
	}elseif($kejadian=='solved'){
		$tab.="<br>Tiket berstatus Solved pada ".date('d-m-Y H:i')." oleh ".htmlspecialchars($pelaku).($ticket['rating']>0 ? ", penilaian pelapor ".(int)$ticket['rating']." dari 5" : "").".<br>";
	}
	$tab.="<br>Tindak lanjut dilakukan melalui aplikasi HISYS, menu IT - Ticket Report.<br><br>
		Demikian disampaikan, terima kasih.<br><br>Hormat kami,<br><b>IT Support HISYS</b>
	</td></tr>
	<tr><td style='background-color:#eef3f6;padding:10px 20px;font-size:11px;color:#5b6b75;'>Email ini dikirim otomatis oleh sistem. Mohon tidak membalas email ini.</td></tr>
	</table></body></html>";
	return $tab;
}

## Akun pengirim diambil dari setup MAILSYS. Bila belum ada, email dilewati dan tiket tetap tersimpan.
function kirimEmailTicket($to,$subjek,$isi){
	global $dbname;

	$res = fetchdata("select * from ".$dbname.".setup_remotetimbangan where lokasi='MAILSYS'");
	if(empty($res) or trim($res[0]['ip'])=='' or !stream_resolve_include_path('Mail.php')){
		error_log('Email ticket tidak dikirim : setup MAILSYS atau PEAR Mail belum tersedia.');
		return false;
	}
	$akun = $res[0];
	$host = trim($akun['ip']);
	if(in_array(strtoupper(trim($akun['dbname'])),['YES','TRUE','SSL'])){
		$host = 'ssl://'.$host;
	}
	$pengirim = strpos($akun['username'],'@') ? trim($akun['username']) : trim(explode(',',$to)[0]);

	require_once 'Mail.php';
	$mail = Mail::factory('smtp',array(
		'host'     => $host,
		'auth'     => true,
		'port'     => trim($akun['port']),
		'username' => trim($akun['username']),
		'password' => trim($akun['password']),
		'timeout'  => 10
	));
	$headers = array(
		'From'         => 'IT Support HISYS <'.$pengirim.'>',
		'To'           => $to,
		'Subject'      => '=?UTF-8?B?'.base64_encode($subjek).'?=',
		'MIME-Version' => '1.0',
		'Content-Type' => 'text/html; charset=UTF-8'
	);
	$kirim = $mail->send($to,$headers,$isi);
	if(PEAR::isError($kirim)){
		error_log('Email ticket tidak terkirim : '.$kirim->getMessage());
		return false;
	}
	return true;
}
?>