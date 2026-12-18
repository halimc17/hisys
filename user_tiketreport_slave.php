<?php
require_once('master_validation.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
require_once('lib/ticketlib.php');
include_once('lib/HtmlExcel.php');

$method   = checkPostGet('method', '');
$param = $_POST;if(count($param)==0){$param = $_GET;}
$enum_fields = ['0'=>'Perubahan','1'=>'Saran','2'=>'Bugs','3'=>'Pengecekan','4'=>'Support','5'=>'Unposting'];

switch($method){
	case 'delete':
		try {
		$owlPDO->beginTransaction();
			$where = " id='".$param['id']."'";
			$str = "delete from " . $dbname . ".log_5list_purchaser where ".$where."";
			$owlPDO->exec($str);
			
			#execute
			$owlPDO->commit();
		} catch (PDOException $e) {
			$owlPDO->rollback();
			echo "Errorcode, " . addslashes($e->getMessage());
			die();
		}
		
	break;
	case 'update':
		try {
			$owlPDO->beginTransaction();
				$data = array(
					'tipeorg'         => $param['tipeorg'],
					'managerid'       => $param['managerid'],
					'purchaserid'     => $param['purchaserid'],
					'createtime'      => date("Y-m-d H:i:s"),
					'createdby'       => $_SESSION['standard']['userid']
				);
				$where = "id='".$param['id']."'";
				$query = updateQuery($dbname,'log_5list_purchaser',$data,$where); //exit("warningcode".$query);
				$owlPDO->exec($query);
				
			$owlPDO->commit();
		} catch (PDOException $e) {$owlPDO->rollback(); echo "Errorcode, " . addslashes($e->getMessage()); die();}	
	break;
	case 'insert':
		try {
			$owlPDO->beginTransaction();
			$data = array(
				'tipeorg'         => $param['tipeorg'],
				'managerid'       => $param['managerid'],
				'purchaserid'     => $param['purchaserid'],
				'createtime'      => date("Y-m-d H:i:s"),
				'createdby'        => $_SESSION['standard']['userid']
			);
			
			$cols = array();
			foreach($data as $key=>$row) {
				$cols[] = $key;
			}

			$query = insertQuery($dbname,'log_5list_purchaser',$data,$cols); #exit("error".$query);
			$owlPDO->exec($query);
		
			$owlPDO->commit();
		} catch (PDOException $e) {$owlPDO->rollback(); echo "Errorcode, " . addslashes($e->getMessage()); die();}	
	break;
	
	case 'addnew':
		$optkodeorg="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
		$optpurc="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
		
		$str = "select distinct tipe from ".$dbname.".organisasi  where length(kodeorganisasi)='4' order by tipe";
		$res = fetchdata($str);
		foreach($res as $bar){
			$optkodeorg.="<option value='".$bar['tipe']."'>".$bar['tipe']."</option>";
		}
		
		$where=" and (tanggalkeluar = '0000-00-00' or tanggalkeluar > '".date("Y-m-d")."') and tanggalmasuk<='".date("Y-m-d")."'";
		$str = "select karyawanid,namakaryawan from ".$dbname.".`datakaryawan` where bagian='PRO'  ".$where." order by namakaryawan asc";
		$res = fetchdata($str);
		foreach($res as $bar){
			$optpurc.="<option value='".$bar['karyawanid']."'>".$bar['namakaryawan']."</option>";
		}	
		
		$tab.="
			 <table border=0 cellpadding=2 cellspacing=1>
				<tr>
					<td style=min-width:150px>".str_replace("."," ",$_SESSION['lang']['orgtype'])."</td>
					<td><select class='select2' style='width:400px;' id=tipeorg >".$optkodeorg."</select></td>
				</tr>
				<tr>
					<td>".$_SESSION['lang']['nama']." ".$_SESSION['lang']['manager']."</td>
					<td><select class='select2' style='width:400px;' id=managerid >".$optpurc."</select></td>
				</tr>
				<tr>
					<td>".$_SESSION['lang']['nama']." ".$_SESSION['lang']['purchaser']."</td>
					<td><select class='select2' style='width:400px;' id=purchaserid >".$optpurc."</select></td>
				</tr>
				
                <tr>
                    <td colspan=4 align=center>
						<input type=hidden id=id >
						<input type=hidden id=method value=insert>
						<button onclick=simpan(); style='width:150px;height:30px' class=mybutton>Save</button>
						
                    </td>
                </tr>
            </table>
		";
		echo $tab;
	break;
	case 'loaddata':
		if(!ticketBolehDipakai()){
			exit("Warning: Fitur Ticket belum aktif untuk PT Anda.");
		}
		prosesOtomatisTicket();

		## filter
		$tgldari   = checkPostGet('tgldari','');
		$tglsampai = checkPostGet('tglsampai','');
		$fpt       = checkPostGet('fpt','');
		$fstatus   = checkPostGet('fstatus','');
		$fjenis    = checkPostGet('fjenis','');
		$fprioritas= checkPostGet('fprioritas','');
		$where = "";
		## dd-mm-yyyy menjadi yyyy-mm-dd, kolom date berisi teks yyyy-mm-dd hh:mm:ss
		$keIso = function($t){ return substr($t,6,4).'-'.substr($t,3,2).'-'.substr($t,0,2); };
		if($tgldari!=''){
			if(!preg_match('/^\d{2}-\d{2}-\d{4}$/',$tgldari)){ exit("Warning: Tanggal dari tidak valid."); }
			$where.=" and date>='".$keIso($tgldari)."'";
		}
		if($tglsampai!=''){
			if(!preg_match('/^\d{2}-\d{2}-\d{4}$/',$tglsampai)){ exit("Warning: Tanggal sampai tidak valid."); }
			$where.=" and date<'".date('Y-m-d',strtotime($keIso($tglsampai).' +1 day'))."'";
		}
		if($tgldari!='' and $tglsampai!='' and $keIso($tgldari)>$keIso($tglsampai)){
			exit("Warning: Tanggal dari lebih besar dari tanggal sampai.");
		}
		if($fjenis!=''){
			if(!isset($enum_fields[$fjenis])){ exit("Warning: Jenis tidak valid."); }
			$where.=" and category_ticket='".$fjenis."'";
		}
		if($fprioritas!=''){
			if(!array_key_exists($fprioritas,TICKET_PRIORITAS)){ exit("Warning: Prioritas tidak valid."); }
			$where.=" and prioritas='".(int)$fprioritas."'";
		}
		if($fstatus!='' and !in_array($fstatus,['terbuka','menunggu','proses','selesai','solved','tolak','terlambat'],true)){
			exit("Warning: Status tidak valid.");
		}
		if($fpt!='' and !in_array($fpt,ptDitanganiTicket(),true)){
			exit("Warning: PT tidak valid.");
		}

		$no=0;$detail=$lastreply=$lastreplyby=[];
		$tab="";
		$tabel="<table id=mytable class='sortable'  cellspacing='1' cellpadding='5' border='0' width=100%>
		<thead>
			<tr class=rowheader>
				<th style='text-align:center;'>".$_SESSION['lang']['nourut']."</th>
				<th align='center'>ID</th>
				<th align='center'>Menu</th>
				<th align='center'>Tanggal</th>
				<th align='center'>Subject</th>
				<th align='center'>Jenis</th>
				<th align='center'>Prioritas</th>
				<th align='center'>From</th>
				<th align='center'>Last Reply</th>
				<th align='center'>Status</th>
				<th align='center'>Waktu Respons</th>
				<th align='center'>Waktu Penyelesaian</th>
				<th align='center'>Penilaian</th>
				<th align='center' style='width:30px'>Action</th>
			</tr>
		</thead>
		<tbody >";

		$listticket=[];
		$str = "select * from ".$dbname.".owlhelp_ticket_dt order by iddt asc";
		$res = fetchdata($str);
		foreach($res as $bar){
			$detail[$bar['idht']]=$bar['idht'];
			if($bar['pictindaklajut']==$_SESSION['standard']['userid']){
				$listticket[$bar['idht']]=$bar['idht'];
			}
			if($bar['username']==$_SESSION['standard']['username']){
				$listticket[$bar['idht']]=$bar['idht'];
			}
			$lastreply[$bar['idht']]=$bar['date'];
			$lastreplyby[$bar['idht']]=$bar['username'];
		}
		$str = "select id from ".$dbname.".owlhelp_ticket where username='".addslashes($_SESSION['standard']['username'])."'";
		$res = fetchdata($str);
		foreach($res as $bar){
			$listticket[$bar['id']]=$bar['id'];
		}

		$sudahbaca=[];
		$str = "select * from ".$dbname.".owlhelp_read where jenis='tiket' and karyawanid='".$_SESSION['standard']['userid']."'";
		$res = fetchdata($str);
		foreach($res as $bar){
			$sudahbaca[$bar['idmenu']]=$bar['idmenu'];
		}

		$st2="style=\"vertical-align:baseline;box-sizing:border-box;display:inline-block;background-color:#e74c3c;color:#ffffff;border-radius:0.3rem;text-align:center;height: 20px;padding-left:10px;padding-right:10px;padding-top:3px;padding-bottom:3px;\"";
		$st0="style=\"vertical-align:baseline;box-sizing:border-box;display:inline-block;background-color:#f1c40f;color:#ffffff;border-radius:0.3rem;text-align:center;height: 20px;padding-left:10px;padding-right:10px;padding-top:3px;padding-bottom:3px;\"";
		$st1="style=\"vertical-align:baseline;box-sizing:border-box;display:inline-block;background-color:#3498db;color:#ffffff;border-radius:0.3rem;text-align:center;height: 20px;padding-left:10px;padding-right:10px;padding-top:3px;padding-bottom:3px;\"";

		## ringkasan
		$ringkas = ['total'=>0,'menunggu'=>0,'proses'=>0,'selesai'=>0,'solved'=>0,'tolak'=>0,'terlambat'=>0];
		$jamRespons = $jamSelesai = $nilai = [];

		$str = "select * from ".$dbname.".owlhelp_ticket where 1=1 ".$where." order by field(status,0,4,1,3), prioritas desc, id desc";
		$res = fetchdata($str);
		foreach($res as $bar){
			## penangan melihat semua tiket PT yang ditangani, user lain hanya tiketnya sendiri
			$admin=isPetugasTicket($bar);
			if($admin==false and !isset($listticket[$bar['id']])){
				continue;
			}
			if($fpt!='' and ptTicket($bar)!=$fpt){
				continue;
			}
			if(!isset($detail[$bar['id']])){
				$detail[$bar['id']]=$lastreply[$bar['id']]=$lastreplyby[$bar['id']]='';
			}
			$st = statusTicket($bar,$lastreply[$bar['id']]!='');
			$terlambat = ticketTerlambat($bar);
			if($fstatus=='terbuka' and !in_array($st[0],['menunggu','proses','selesai'],true)){
				continue;
			}
			if($fstatus=='terlambat' and !$terlambat){
				continue;
			}
			if(!in_array($fstatus,['','terbuka','terlambat'],true) and $st[0]!=$fstatus){
				continue;
			}

			## angka ringkasan
			$ringkas['total']++;
			if(isset($ringkas[$st[0]])){
				$ringkas[$st[0]]++;
			}
			if($terlambat){
				$ringkas['terlambat']++;
			}
			$respons = $selesai = null;
			if(!empty($bar['responsdate'])){
				$respons = (strtotime($bar['responsdate'])-strtotime($bar['date']))/3600;
				$jamRespons[] = $respons;
			}
			$tglSelesai = !empty($bar['selesaidate']) ? $bar['selesaidate'] : (($bar['status']=='1' and !empty($bar['solveddate'])) ? $bar['solveddate'] : '');
			if($tglSelesai!=''){
				$selesai = (strtotime($tglSelesai)-strtotime($bar['date']))/3600;
				$jamSelesai[] = $selesai;
			}
			if($bar['rating']>0){
				$nilai[] = (int)$bar['rating'];
			}

			$optjenis="";
			foreach($enum_fields as $key => $value){
				if($key=='5' and $bar['category_ticket']!='5' and !unpostingAktif()){
					continue;
				}
				$disabeled = ($bar['category_ticket']=='5' and $key!='5') ? "disabled" : "";
				$optjenis.="<option value=".$key." ".$disabeled.($key==$bar['category_ticket'] ? " selected" : "").">".$value."</option>";
			}
			$no++;
			$click = ($bar['persetujuan']!='0') ? " style=cursor:pointer; title='Click to open conversations' onclick=openConvhelppopup('".$bar['id']."') " : "";

			$new="";
			if($bar['lastupdateby']!=$_SESSION['standard']['userid'] and $bar['status']=='0'){
				$new="<br><span class='badge badge-danger badge-smaller' style='vertical-align: text-top;cursor:pointer;font-size:9px;' title='New Update.'>New</span>";
			}elseif(($bar['status']=='1' or $bar['status']=='4') and empty($sudahbaca[$bar['id']])){
				$new="<br><span class='badge badge-danger badge-smaller' style='vertical-align: text-top;cursor:pointer;font-size:9px;' title='New Update.'>New</span>";
			}

			$tabel.="<tr class=rowcontent".($terlambat ? " style='background-color:#FFCCCC;color:#990000;' title='Terbuka lebih dari ".TICKET_HARI_TERLAMBAT." hari kerja'" : "").">";
			$tabel.="<td ".$click." align=center>".$no."</td>";
			$tabel.="<td ".$click." align=center>#".$bar['id']."</td>";
			$tabel.="<td onclick=jump(".(int)$bar['info_menu'].",event) style=cursor:pointer; title='Click untuk menuju ke menu ".htmlspecialchars(getNamaMenu($bar['info_menu']),ENT_QUOTES)."' align=left>".getNamaMenu2($bar['info_menu'])."</td>";
			$tabel.="<td ".$click." align=center>".$bar['date']."</td>";
			$tabel.="<td ".$click.">".htmlspecialchars($bar['subject'])."</td>";
			$tabel.="<td align=center>";
				if($bar['category_ticket']=='2'){
					$tabel.="<span ".$st2.">".$enum_fields[$bar['category_ticket']]."</span>";
				}elseif($bar['category_ticket']=='0' or $bar['category_ticket']=='5'){
					$tabel.="<span ".$st0.">".$enum_fields[$bar['category_ticket']]."</span>";
				}else{
					$tabel.="<span ".$st1.">".$enum_fields[$bar['category_ticket']]."</span>";
				}
				if($admin==true and $bar['status']=='0' and ($bar['persetujuan']=='1' or $bar['persetujuan']=='0')){
					$tabel.="<div style='clear:both;margin-top:2px;'></div><select class='select2 help' id=jenishelppopup_".$no." onchange=\"gantijenishelppopup('".$bar['id']."','".$bar['info_menu']."',this.value)\">".$optjenis."</select>";
				}
			$tabel.="</td>";
			$tabel.="<td align=center>".prioritasTicket($bar,$admin,$bar['info_menu'])."</td>";
			$tabel.="<td ".$click." align=center>".$bar['username'].($admin==true ? "<br>".linkWaTicket($bar['nohandphone'],$bar['id']) : "")."</td>";
			$tabel.="<td align=center nowrap><font color=blue>".$lastreplyby[$bar['id']]."</font><br>".str_replace(" ","<br>",$lastreply[$bar['id']])."</td>";
			$tabel.="<td align=center nowrap>".tombolStatusTicket($bar,$lastreply[$bar['id']]!='').($bar['bukaulang']>0 ? "<br><small>dibuka lagi ".(int)$bar['bukaulang']."x</small>" : "")."</td>";
			$tabel.="<td align=center nowrap>".durasiTicket($respons)."</td>";
			$tabel.="<td align=center nowrap>".durasiTicket($selesai)."</td>";
			$tabel.="<td align=center nowrap>".($bar['rating']>0 ? "<span style='color:#d4a017;' title='".htmlspecialchars($bar['ratingcatatan'],ENT_QUOTES)."'>".str_repeat('&#9733;',(int)$bar['rating'])."</span> ".(int)$bar['rating']."/5" : "-")."</td>";

			if(ticketBisaDiubah($bar) and $detail[$bar['id']]==''){
				$tabel.="<td align=center nowrap><img src=images/application/application_edit.png class=zImgBtn title='Edit' onclick=\"tambahreporthelppopup('".$bar['info_menu']."','".$bar['id']."','edit');\" >
					<img src=images/application/application_delete.png class=zImgBtn title='Delete' onclick=\"delreporthelppopup('".$bar['info_menu']."','".$bar['id']."','delete');\" ></td>";
			}else{
				$tabel.="<td ".$click." align=center><img title='Click to open conversations' class='zImgBtn' src='images/".($detail[$bar['id']]!='' ? "chat1" : "chat0").".png' onclick=openConvhelppopup('".$bar['id']."')>".$new."</td>";
			}
			$tabel.="</tr>";
		}
		$tabel.="</tbody></table>";

		## kotak ringkasan
		$kotak = [
			['Total','total','#285769',''],
			['Menunggu','menunggu','#7f8c8d','menunggu'],
			['Dalam Proses','proses','#d4a017','proses'],
			['Selesai oleh IT','selesai','#2e86c1','selesai'],
			['Solved','solved','#26a69a','solved'],
			['Ditolak','tolak','#e74c3c','tolak'],
			['Terlalu Lama','terlambat','#990000','terlambat']
		];
		$tab.="<div style='display:flex;flex-wrap:wrap;gap:8px;margin-bottom:8px;'>";
		foreach($kotak as $k){
			$tab.="<div onclick=\"filterStatusTicket('".$k[3]."')\" title='Tampilkan ".$k[0]."' style='cursor:pointer;min-width:110px;padding:8px 12px;border-radius:6px;background:#fff;border-left:5px solid ".$k[2].";box-shadow:0 1px 3px rgba(0,0,0,.15);'>
				<div style='font-size:11px;color:#5b6b75;'>".$k[0]."</div><div style='font-size:20px;font-weight:bold;color:".$k[2].";'>".$ringkas[$k[1]]."</div></div>";
		}
		$rata = function($data){ return empty($data) ? null : array_sum($data)/count($data); };
		$tab.="<div style='min-width:150px;padding:8px 12px;border-radius:6px;background:#fff;border-left:5px solid #6c3483;box-shadow:0 1px 3px rgba(0,0,0,.15);'>
				<div style='font-size:11px;color:#5b6b75;'>Rata-rata Respons</div><div style='font-size:16px;font-weight:bold;color:#6c3483;'>".durasiTicket($rata($jamRespons))."</div></div>";
		$tab.="<div style='min-width:150px;padding:8px 12px;border-radius:6px;background:#fff;border-left:5px solid #6c3483;box-shadow:0 1px 3px rgba(0,0,0,.15);'>
				<div style='font-size:11px;color:#5b6b75;'>Rata-rata Penyelesaian</div><div style='font-size:16px;font-weight:bold;color:#6c3483;'>".durasiTicket($rata($jamSelesai))."</div></div>";
		$tab.="<div style='min-width:130px;padding:8px 12px;border-radius:6px;background:#fff;border-left:5px solid #d4a017;box-shadow:0 1px 3px rgba(0,0,0,.15);'>
				<div style='font-size:11px;color:#5b6b75;'>Rata-rata Penilaian</div><div style='font-size:16px;font-weight:bold;color:#d4a017;'>".(empty($nilai) ? "-" : number_format($rata($nilai),1,',','.')." / 5 <small>(".count($nilai).")</small>")."</div></div>";
		$tab.="</div>";
		$tab.="<div style='font-size:11px;color:#5b6b75;margin-bottom:6px;'>Waktu dihitung dari tiket dibuat sampai balasan pertama IT (respons) dan sampai IT menyelesaikan (penyelesaian), dalam jam kalender. Baris merah = terbuka lebih dari ".TICKET_HARI_TERLAMBAT." hari kerja.</div>";

		echo $tab.$tabel.TICKET_OK;
	break;
}

function getNamaMenu($idmenu){
	include('lib/zLib.php');
	global $dbname;
	global $owlPDO;
	
	$menu=[];
	$str="SELECT f.* FROM (SELECT @id AS _id, (SELECT @id := parent FROM ".$dbname.".menu WHERE id = _id)FROM (SELECT @id := ".$idmenu." ) tmp1 JOIN ".$dbname.".menu ON @id <> 0) tmp2 JOIN ".$dbname.".menu f ON tmp2._id = f.Id order by action,parent";
	$res = fetchdata($str);
	foreach($res as $bar){
		if($bar['parent']==0){
			$modul  =$bar['caption'];
			$modulid=$bar['id'];
		}
		$menu[$bar['caption']]=strtoupper(strtolower($bar['caption']));
	}
	return implode(" - ",$menu);
}

function getNamaMenu2($idmenu){
	include('lib/zLib.php');
	global $dbname;
	global $owlPDO;
	
	$menu='';
	$str="SELECT * from ".$dbname.".menu where id= '".$idmenu."'";
	$res = fetchdata($str);
	foreach($res as $bar){
		$menu=strtoupper(strtolower($bar['caption']));
	}
	return $menu;
}
?>
