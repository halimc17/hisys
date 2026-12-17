<?
require_once('master_validation.php');
require_once('config/connection.php');
require_once('lib/nangkoelib.php');
require_once('lib/zLib.php');
require_once('lib/fpdf.php');
require_once('lib/terbilang.php');

$proses=isset($_GET['proses'])?$_GET['proses']:'';
$kodeorg=!empty($_POST['kdOrg'])?$_POST['kdOrg']:(isset($_GET['kdOrg'])?$_GET['kdOrg']:'');
$periode=!empty($_POST['periode'])?$_POST['periode']:(isset($_GET['periode'])?$_GET['periode']:'');

$optNm=makeOption($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi');

if($periode==''||$kodeorg=='')
{
    exit("Error:Field Tidak Boleh Kosong");
}
if(!is_string($kodeorg)||!is_string($periode)||!preg_match('/^[A-Za-z0-9]{4}$/',$kodeorg)||!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/',$periode))
{
    exit("Error:Kode Organisasi atau Periode tidak valid");
}

// akun hubungan antar unit: 121 & 122 piutang, 218 utang (dipakai sisi penerima)
$akunRK="('121','122','218')";
$kamusakun=array();
$data=array();
$datakey=array();
$datasum=array();
$kosong=array();
foreach(array('sou','tar') as $sisi){
    foreach(array('nojurnal','periode','noakun','noreferensi','kodebarang','tipetransaksi') as $kolom) $kosong[$sisi.'_'.$kolom]='';
    $kosong[$sisi.'_jumlah']=0;
}
$tab='';

if($_GET['proses']=='excel')
{
    $bg=" bgcolor=#DEDEDE";
    $brdr=1;
    $tab.="<table>
        <tr><td colspan=5 align=left><font size=3>".strtoupper('Mutasi Checker')."</font></td></tr> 
        <tr><td colspan=5 align=left>".$optNm[$kodeorg]."</td></tr>   
        <tr><td colspan=5>".$_SESSION['lang']['periode']." ".$periode."</td></tr>   
        </table>";
}
else
{ 
    $bg="";
    $brdr=0;
}

// kamus akun
$sakun=$owlPDO->query("select noakun, namaakun from ".$dbname.".keu_5akun where substr(noakun,1,3) in ".$akunRK."");
$sakun->setFetchMode(PDO::FETCH_ASSOC);
while($rakun=$sakun->fetch()){    
    $kamusakun[$rakun['noakun']]=$rakun['namaakun'];    
}

// cari nojurnal n notransaksi yang sudah masuk jurnal
$ssumber=$owlPDO->query("select a.nojurnal, substr(a.tanggal,1,7) as periode, a.noakun, a.noreferensi, a.jumlah, a.kodebarang, b.tipetransaksi, b.notransaksireferensi, b.kodegudang, b.gudangx from ".$dbname.".keu_jurnaldt a
    left join ".$dbname.".log_transaksiht b on a.noreferensi=b.notransaksi
    where a.kodeorg = '".$kodeorg."' and a.tanggal like '".$periode."%' and b.tipetransaksi in ('3', '7') and substr(a.noakun,1,3) in ".$akunRK."
        order by a.noreferensi, a.kodebarang");
//echo "sumber: ".$ssumber.'</br>';
$notrantu="(";
$ssumber->setFetchMode(PDO::FETCH_ASSOC);
while($rsumber=$ssumber->fetch()){    
    if($rsumber['notransaksireferensi']!='')$notrantu.="'".$rsumber['notransaksireferensi']."',";
    
    $key=$rsumber['noreferensi'].$rsumber['kodebarang'];
    
    $datakey[$key]=$key;
    if(!isset($data[$key])) $data[$key]=$kosong;
    $data[$key]['sou_nojurnal']=$rsumber['nojurnal'].'</br>';
    $data[$key]['sou_periode']=$rsumber['periode'];
    $data[$key]['sou_noakun']=$rsumber['noakun'];
    $data[$key]['sou_noreferensi']=$rsumber['noreferensi'];
    $data[$key]['sou_jumlah']+=$rsumber['jumlah'];
    $data[$key]['sou_kodebarang']=$rsumber['kodebarang'];
    $data[$key]['sou_tipetransaksi']=$rsumber['tipetransaksi'];
    
//    $data[$key]['tar_noreferensi'].=$rsumber['notransaksireferensi'];
}
$notrantu=substr($notrantu, 0, -1);
$notrantu.=')';
if($notrantu==')')$notrantu="('')";

// cari nojurnal tujuan yang sudah masuk jurnal
$stujuan=$owlPDO->query("select a.nojurnal, substr(a.tanggal,1,7) as periode, a.noakun, a.noreferensi, a.jumlah, a.kodebarang, b.tipetransaksi, b.notransaksireferensi, b.kodegudang, b.gudangx from ".$dbname.".keu_jurnaldt a
    left join ".$dbname.".log_transaksiht b on a.noreferensi=b.notransaksi
    where substr(a.noakun,1,3) in ".$akunRK." and a.noreferensi in ".$notrantu." and a.noreferensi<>''");
//echo "tujuan: ".$stujuan.'</br>';
$stujuan->setFetchMode(PDO::FETCH_ASSOC);
while($rtujuan=$stujuan->fetch()){    
    $key=$rtujuan['notransaksireferensi'].$rtujuan['kodebarang'];
    
    if(!isset($data[$key])) $data[$key]=$kosong;
    $data[$key]['tar_nojurnal']=$rtujuan['nojurnal'].'</br>';
    $data[$key]['tar_periode']=$rtujuan['periode'];
    $data[$key]['tar_noakun']=$rtujuan['noakun'];
    $data[$key]['tar_noreferensi']=$rtujuan['noreferensi'];
    $data[$key]['tar_jumlah']+=$rtujuan['jumlah'];
    $data[$key]['tar_kodebarang']=$rtujuan['kodebarang'];
    $data[$key]['tar_tipetransaksi']=$rtujuan['tipetransaksi'];    
}
//
//echo "<pre>";
//print_r($data);
//echo "</pre>";

//get data klo bukan pdf
if($_GET['proses']!='pdf')
{
    $tab.="<table cellpadding=1 cellspacing=1 border=".$brdr." class=sortable><thead>";
    $tab.="<tr class=rowheader>";
    $tab.="<td align=center ".$bg." colspan=7>".$_SESSION['lang']['sumber']."</td>";
    $tab.="<td align=center ".$bg." colspan=7>".$_SESSION['lang']['tujuan']."</td>";
    $tab.="</tr>";
    $tab.="<tr class=rowheader>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['notransaksi']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['tipetransaksi']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['kodebarang']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['nojurnal']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['periode']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['noakun']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['jumlah']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['notransaksi']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['tipetransaksi']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['kodebarang']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['nojurnal']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['periode']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['noakun']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['jumlah']."</td>";

    $tab.="</tr></thead><tbody>";
            
    $jmlbaris=0;
    if(!empty($datakey))foreach($datakey as $key){        
        $sou_org=substr($data[$key]['sou_nojurnal'],9,4);
        $tar_org=substr($data[$key]['tar_nojurnal'],9,4);
        
        $orgkey=$sou_org.$tar_org.$data[$key]['sou_periode'].$data[$key]['tar_periode'];
        if(!isset($datasum[$orgkey])) $datasum[$orgkey]=array('sou_jumlah'=>0,'tar_jumlah'=>0);
        $datasum[$orgkey]['transaksi']=$sou_org.' - '.$tar_org;
        $datasum[$orgkey]['periode']=$data[$key]['sou_periode'].' - '.$data[$key]['tar_periode'];
        $selisih=$data[$key]['sou_jumlah']+$data[$key]['tar_jumlah'];  
        $datasum[$orgkey]['sou_jumlah']+=$data[$key]['sou_jumlah'];        
        $datasum[$orgkey]['tar_jumlah']+=$data[$key]['tar_jumlah'];        
        
        if($data[$key]['sou_periode']!=$data[$key]['tar_periode']){
            $warnamerah=" bgcolor=pink";
            $datasum[$orgkey]['merah']=" bgcolor=pink";
        }else{
            $warnamerah="";
            $datasum[$orgkey]['merah']="";
        }
        
        if(abs($selisih)<=1){
            $warnamerah2="";
        }else{
            $warnamerah2=" bgcolor=pink";
        }
        
//        echo "</br>key:".$key.'</br>';
//        echo "sou_jumlah:".$data[$key]['sou_jumlah'].'</br>';
//        echo "tar_jumlah:".$data[$key]['tar_jumlah'].'</br>';
//        echo "selisih:".$selisih.'</br>';
//        echo "sou_periode:".$data[$key]['sou_periode'].'</br>';
//        echo "tar_periode:".$data[$key]['tar_periode'].'</br>';
        
        if((abs($selisih)<=1)&&($data[$key]['sou_periode']==$data[$key]['tar_periode'])){
            unset($data[$key]);
        }else{
            $jmlbaris++;
            $tab.="<tr class=rowcontent>";
            $tab.="<td>".$data[$key]['sou_noreferensi']."</td>";
            $tab.="<td align=center>".$data[$key]['sou_tipetransaksi']."</td>";
            $tab.="<td align=center>".$data[$key]['sou_kodebarang']."</td>";
            $tab.="<td>".$data[$key]['sou_nojurnal']."</td>";
            $tab.="<td".$warnamerah.">".substr(tanggalnormal($data[$key]['sou_periode']),1,7)."</td>";
            $tab.="<td>".$data[$key]['sou_noakun']." - ".(isset($kamusakun[$data[$key]['sou_noakun']])?$kamusakun[$data[$key]['sou_noakun']]:'')."</td>";
            $tab.="<td".$warnamerah2." align=right>".number_format($data[$key]['sou_jumlah'])."</td>";
            $tab.="<td>".$data[$key]['tar_noreferensi']."</td>";
            $tab.="<td align=center>".$data[$key]['tar_tipetransaksi']."</td>";
            $tab.="<td align=center>".$data[$key]['tar_kodebarang']."</td>";
            $tab.="<td>".$data[$key]['tar_nojurnal']."</td>";
            $tab.="<td".$warnamerah.">".substr(tanggalnormal($data[$key]['tar_periode']),1,7)."</td>";
            $tab.="<td>".$data[$key]['tar_noakun']." - ".(isset($kamusakun[$data[$key]['tar_noakun']])?$kamusakun[$data[$key]['tar_noakun']]:'')."</td>";
            $tab.="<td".$warnamerah2." align=right>".number_format($data[$key]['tar_jumlah'])."</td>";
            $tab.="</tr>";            
        }

    }         
    if($jmlbaris==0){
        $tab.="<tr class=rowcontent align=center><td colspan=14>".$_SESSION['lang']['tidakditemukan']."</td></tr>";
    }
    $tab.="</tbody></table>";    
           
//           echo "<pre>";
//           print_r($data);
//           echo "</pre>";
           
    $tab.="<table cellpadding=1 cellspacing=1 border=".$brdr." class=sortable><thead>";
    $tab.="<tr class=rowheader>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['sumber']." ".$_SESSION['lang']['tujuan']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['periode']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['jumlah']." ".$_SESSION['lang']['sumber']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['jumlah']." ".$_SESSION['lang']['tujuan']."</td>";
    $tab.="<td align=center ".$bg.">".$_SESSION['lang']['jumlah']." ".$_SESSION['lang']['selisih']."</td>";
    $tab.="</tr></thead><tbody>";           
    
    if(!empty($datasum))foreach($datasum as $key){
    $tab.="<tr class=rowcontent>";
    $tab.="<td>".$key['transaksi']."</td>";
    $tab.="<td".$key['merah'].">".$key['periode']."</td>";
    $tab.="<td align=right>".number_format($key['sou_jumlah'])."</td>";
    $tab.="<td align=right>".number_format($key['tar_jumlah'])."</td>";
    $selisih=$key['sou_jumlah']+$key['tar_jumlah'];
        if(abs($selisih)<=1){
            $warnamerah2="";
        }else{
            $warnamerah2=" bgcolor=pink";
        }    
    $tab.="<td".$warnamerah2." align=right>".number_format($selisih)."</td>";
    $tab.="</tr>";           
    }
    
    $tab.="</tbody></table>";
}

switch($proses)
{
    case'preview':

    echo $tab;
    break;

    case'excel':
    $tab.="Print Time:".date('Y-m-d H:i:s')."<br />By:".$_SESSION['empl']['name'];	
    $dte=date("YmdHis");
    $nop_="Selisih Mutasi_".$kodeorg."".$periode."_".$dte;
    if(strlen($tab)>0)
    {
    if ($handle = opendir('tempExcel')) {
        while (false !== ($file = readdir($handle))) {
            if ($file != "." && $file != ".." && $file != "index.html") {
                @unlink('tempExcel/'.$file);
            }
        }	
       closedir($handle);
    }
     $handle=fopen("tempExcel/".$nop_.".xls",'w');
     if(!fwrite($handle,$tab))
     {
      echo "<script language=javascript1.2>
            parent.window.alert('Can't convert to excel format');
            </script>";
       exit;
     }
     else
     {
      echo "<script language=javascript1.2>
            window.location='tempExcel/".$nop_.".xls';
            </script>";
     }
    fclose($handle);
    }
    break;

    default:
    break;
}
	
?>
