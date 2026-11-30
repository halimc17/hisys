<?php
session_start();
require_once('master_validation.php');
require_once('config/connection.php');
include_once('lib/nangkoelib.php');
include_once('lib/zLib.php');
include_once('lib/zFunction.php');
include_once('lib/HtmlExcel.php');

$param          = $_POST;
if (count($param) == 0) {
    $param = $_GET;
}

$param['jns_kerja'] = trim($param['jns_kerja']);

$lokasikerja    = $_SESSION['empl']['lokasitugas'];
$user_entry     = $_SESSION['standard']['userid'];
$proses         = checkPostGet('proses', '');
if (isset($param['tglpekerjaan'])) {
    $tgl_kerja  = tanggalsystem($param['tglpekerjaan']);
}



$optkelvhc      = makeOption($dbname, 'vhc_5jenisvhc', 'jenisvhc,kelompokvhc');
$optpt          = makeOption($dbname, 'organisasi', 'kodeorganisasi,induk');
$nmpek          = makeOption($dbname, 'vhc_kegiatan', 'kodekegiatan,namakegiatan');
$arrJab         = array("0" => "Operator", "1" => "Helper", "2" => "Driver");
$kolWakarPPP    = (isset($_SESSION['empl']['kodeorganisasi']) && $_SESSION['empl']['kodeorganisasi'] == 'PPP'); #PPP: kolom Wakar pada list

if (isset($param['no_trans'])) {
    $optKdVhc       = makeOption($dbname, 'vhc_runht', 'notransaksi,kodevhc,kodeorg', "notransaksi = '" . $param['no_trans'] . "'");
    $sKode = selectQuery($dbname, 'vhc_runht', '*', "notransaksi='" . $param['no_trans'] . "'");
    @$rKode = fetchData($sKode)[0];
}

switch ($proses) {

    case 'getsubunit':
        $optSubUnit = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $str = "select kodeorganisasi,namaorganisasi from " . $dbname . ".organisasi where induk='" . $param['kodeorg'] . "' and tipe= 'TRAKSI' order by kodeorganisasi";
        $res = fetchdata($str);
        foreach ($res as $val) {
            $optSubUnit .= "<option value='" . $val['kodeorganisasi'] . "'>" . $val['kodeorganisasi'] . " - " . $val['namaorganisasi'] . "</option>";
        }

        echo $optSubUnit;
        break;

    case 'getjenisvhc':
        $optjns = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";

        // Ambil nama jenis kendaraan
        $nmtp = makeOption($dbname, 'vhc_5jenisvhc', 'jenisvhc,namajenisvhc');

        // Ambil data jenis kendaraan dari master
        $str = selectQuery($dbname, 'vhc_5master', 'jenisvhc', "kodetraksi='" . $param['kodetraksi'] . "'", '', true);
        $res = fetchData($str);

        // Ambil mapping jenisvhc ke kelompokvhc
        $klpvhc = makeOption($dbname, 'vhc_5jenisvhc', 'jenisvhc,kelompokvhc');

        // Definisi label optgroup
        $arrjenis = array(
            'AB' => array('id' => 'Alat Berat', 'en' => 'Heavy Equipment'),
            'KD' => array('id' => 'Kendaraan', 'en' => 'Vehicle'),
            'MS' => array('id' => 'Mesin', 'en' => 'Machinery')
        );

        $n = ''; // Kelompok sebelumnya
        foreach ($res as $bar) {
            $jenis = $bar['jenisvhc'];
            $kelompok = isset($klpvhc[$jenis]) ? $klpvhc[$jenis] : '';

            // Jika kelompok berubah, tutup optgroup sebelumnya dan buka baru
            if ($kelompok != $n) {
                if ($n != '') {
                    $optjns .= "</optgroup>";
                }

                if (isset($arrjenis[$kelompok])) {
                    $label = ($_SESSION['language'] != 'EN') ? $arrjenis[$kelompok]['id'] : $arrjenis[$kelompok]['en'];
                    $optjns .= "<optgroup label='" . $label . "'>";
                }

                $n = $kelompok;
            }

            // Tambah opsi jenis
            $optjns .= "<option value='" . $jenis . "'>" . $nmtp[$jenis] . "</option>";
        }

        // Tutup optgroup terakhir jika perlu
        if ($n != '') {
            $optjns .= "</optgroup>";
        }

        ## MANDOR
        $optMandor = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $sbrg = "select * from " . $dbname . ".vhc_5mandortraksi where kodetraksi = '" . $param['kodetraksi'] . "'";
        $rbrg = fetchData($sbrg);
        foreach ($rbrg as $val) {
            $optMandor .= "<option value=" . $val['karyawanid'] . ">[" . getNik($val['karyawanid']) . "] - " . getNamaKaryawan($val['karyawanid']) . "</option>";
        }

        echo $optjns . "###" . $optMandor;
        break;
    case 'getKodeVhc':

        $optkodekendaraan = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $kdVhc = '';
        if (isset($param['no_trans']) == '') {
            $sql = selectQuery($dbname, 'vhc_5master', 'kodevhc,kodetraksi,nopol,detailvhc', "jenisvhc='" . $param['jenisvhc'] . "' and kodetraksi like '%" . $param['kodetraksi'] . "%' and status=1");
        } else {
            $sVhc = selectQuery($dbname, 'vhc_runht', 'jenisvhc,kodevhc', "notransaksi='" . $param['no_trans'] . "'");
            $rVhc = fetchData($sVhc)[0];
            $kdVhc = $rVhc['kodevhc'];
            $sql = selectQuery($dbname, 'vhc_5master', 'kodevhc,kodetraksi,nopol,detailvhc', "jenisvhc='" . $rVhc['jenisvhc'] . "' ");
        }
        $bar = fetchData($sql);
        foreach ($bar as $res) {
            if ($kdVhc == $res['kodevhc']) {
                $sel = "selected";
            } else {
                $sel = "";
            }
            $optkodekendaraan .= "<option value='" . $res['kodevhc'] . "' $sel>" . $res['kodevhc'] . " " . ($res['nopol'] != '' ? "- " . $res['nopol'] : '') . " - " . $res['kodetraksi'] . " " . ($res['detailvhc'] != '' ? "- " . $res['detailvhc'] : '') . "</option>";
        }

        echo $optkodekendaraan;
        break;
    case 'getkodekegiatan':
        $optkodvhc = makeOption($dbname, 'vhc_5master', 'kodevhc,kelompokvhc');
        $kelvhc = $optkodvhc[$param['kodevhc']];
        $n = '';
        $sjnskrj = "select * from " . $dbname . ".vhc_kegiatan where tipe ='traksi' and LEFT(kodekegiatan, 3) != '111' and (kelompokvhc='" . $kelvhc . "' or kelompokvhc='GLOBAL') and " . sqlJenisKegiatanTraksi($param['kodevhc'], $param['jenisvhc']) . " and status='1' order by noakun asc";
        $optJnsKerja = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $res = $owlPDO->query($sjnskrj) or die(print " Gagal: " . PDOException::getMessage());
        $res->setFetchMode(PDO::FETCH_ASSOC);
        $d = '';
        $rowsKeg = $res->fetchAll();
        $optJnsKerja .= susunOptKegiatanTraksi($rowsKeg);
        #PPP genset: kegiatan hanya yang khusus jenis kendaraan genset; bila hanya satu, langsung menjadi satu-satunya pilihan (tanpa "Pilih Data")
        if (kendaraanGensetPPP($param['kodevhc']) && count($rowsKeg) == 1) {
            $optJnsKerja = susunOptKegiatanTraksi($rowsKeg);
        }

        $sql = selectQuery($dbname, 'vhc_rundt', 'jenispekerjaan', "notransaksi='" . $param['no_trans'] . "'");
        $res = fetchData($sql)[0];

        echo $optJnsKerja . "###" . $res['jenispekerjaan'];
        break;
    case 'getData':
        $sql = "select * from " . $dbname . ".vhc_runht where notransaksi='" . $param['no_trans'] . "'";
        $res1 = $owlPDO->query($sql) or die(print " Gagal: " . PDOException::getMessage());
        $res1->setFetchMode(PDO::FETCH_ASSOC);
        $res = $res1->fetch();

        $sql = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "'";
        $res1 = $owlPDO->query($sql) or die(print " Gagal: " . PDOException::getMessage());
        $res1->setFetchMode(PDO::FETCH_ASSOC);
        $resdt = $res1->fetch();

        $sSpk = "select tanggal from " . $dbname . ".log_spkht where notransaksi='" . $res['notransaksi'] . "'";
        $res1 = $owlPDO->query($sSpk) or die(print " Gagal: " . PDOException::getMessage());
        $res1->setFetchMode(PDO::FETCH_ASSOC);
        $resPk = $res1->fetch();
        $thn = substr($resPk['tanggal'], 0, 4);
        $optKntrk = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $sSpk2 = "select notransaksi from " . $dbname . ".log_spkht where kodeorg='" . $lokasikerja . "' and posting<>'0' and tanggal like '%" . $thn . "%'";
        $res1 = $owlPDO->query($sSpk2) or die(print " Gagal: " . PDOException::getMessage());
        $res1->setFetchMode(PDO::FETCH_ASSOC);
        while ($rSpk = $res1->fetch()) {
            $optKntrk .= "<option value=" . $rSpk['notransaksi'] . " " . ($rSpk['notransaksi'] == $param['no_trans'] ? 'selected' : '') . ">" . $rSpk['notransaksi'] . "</option>";
        }


        ## Ambil operator
        $optKary = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $skary = "select distinct(a.karyawanid),a.nama,b.nik,a.jabatan from " . $dbname . ".vhc_5operator a left join " . $dbname . ".datakaryawan b on a.karyawanid=b.karyawanid where a.aktif='1' and a.vhc = '" . $res['kodevhc'] . "'and a.jabatan in ('0','2') and (tanggalkeluar = '0000-00-00' or tanggalkeluar>= '" . $res['tanggal'] . "')  order by a.jabatan,a.nama"; //echo $skary;
        $res1 = $owlPDO->query($skary) or die(print " Gagal: " . PDOException::getMessage());
        $res1->setFetchMode(PDO::FETCH_ASSOC);
        $optKary .= susunOptKaryawanTraksi($res1->fetchAll());

        #PPP genset (jenis kendaraan di parameter TRGENSET): operator = semua karyawan aktif unit, hanya dicatat namanya
        if (gensetPPP($res['kodeorg'], $res['jenisvhc'])) {
            $optKary = optOperatorGensetPPP($dbname, $res['kodeorg'], $res['tanggal']);
        }

        ## Ambil helper
        $optKary_Help = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $skary = "select distinct(a.karyawanid),a.nama,b.nik,a.jabatan from " . $dbname . ".vhc_5operator a left join " . $dbname . ".datakaryawan b on a.karyawanid=b.karyawanid where a.aktif='1' and a.vhc = '" . $res['kodevhc'] . "'and a.jabatan in ('1') and (tanggalkeluar = '0000-00-00' or tanggalkeluar>= '" . $res['tanggal'] . "')  order by a.jabatan,a.nama"; //echo $skary;
        $res1 = $owlPDO->query($skary) or die(print " Gagal: " . PDOException::getMessage());
        $res1->setFetchMode(PDO::FETCH_ASSOC);
        $optKary_Help .= susunOptKaryawanTraksi($res1->fetchAll());

        #= Mandor
        // $optMandor="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
        $sbrg = "select * from " . $dbname . ".vhc_5mandortraksi where karyawanid = '" . $res['mandor'] . "'";
        $rbrg = fetchData($sbrg);
        foreach ($rbrg as $val) {
            $optMandor .= "<option value=" . $val['karyawanid'] . ">[" . getNik($val['karyawanid']) . "] - " . getNamaKaryawan($val['karyawanid']) . "</option>";
        }

        //cari traksi
        $sTraksi = "select distinct kodetraksi from " . $dbname . ".vhc_5master where kodevhc='" . $res['kodevhc'] . "'";
        $res1 = $owlPDO->query($sTraksi) or die(print " Gagal: " . PDOException::getMessage());
        $res1->setFetchMode(PDO::FETCH_ASSOC);
        $rTraksi = $res1->fetch();

        $sbrg = "select * from " . $dbname . ".vhc_5jenisvhc where jenisvhc = '" . $res['jenisvhc'] . "'";
        $rbrg = fetchData($sbrg);
        foreach ($rbrg as $val) {
            $optJnsVhc .= "<option value=" . $val['jenisvhc'] . ">" . $val['jenisvhc'] . " - " . $val['namajenisvhc'] . "</option>";
        }

        #PPP: wakar dan premi wakar/mandor pada header; saat edit, pilihan mandor dan wakar lengkap dengan yang tersimpan terpilih
        $flagPPPWM = traksiPPP($res['kodeorg']) ? '1' : '0';
        $optWakarWM = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        if ($flagPPPWM == '1') {
            $optMandor = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
            $kdTrakWM = preg_replace('/[^A-Za-z0-9]/', '', (string)$rTraksi['kodetraksi']);
            foreach (fetchData("select karyawanid from " . $dbname . ".vhc_5mandortraksi where kodetraksi='" . $kdTrakWM . "' or karyawanid='" . (int)$res['mandor'] . "' group by karyawanid") as $val) {
                $optMandor .= "<option value=" . $val['karyawanid'] . ((int)$val['karyawanid'] == (int)$res['mandor'] ? " selected" : "") . ">[" . getNik($val['karyawanid']) . "] - " . getNamaKaryawan($val['karyawanid']) . "</option>";
            }
            $kdVhcWM = preg_replace('/[^A-Za-z0-9_\\-]/', '', (string)$res['kodevhc']);
            #opsi ini juga dipakai pilihan Wakar di detail (menggantikan Helper 2 untuk PPP): wakar kendaraan, wakar header lama, dan wakar yang sudah tersimpan di baris transaksi ini
            $wakarTersimpan = isset($res['wakar']) ? (int)$res['wakar'] : 0;
            $sudahWM = array();
            foreach (fetchData("select distinct(karyawanid) as karyawanid from " . $dbname . ".vhc_5operator where jabatan='3' and ((aktif='1' and vhc='" . $kdVhcWM . "') or karyawanid='" . $wakarTersimpan . "')") as $val) {
                $sudahWM[(int)$val['karyawanid']] = true;
                $optWakarWM .= "<option value=" . $val['karyawanid'] . ">[" . getNik($val['karyawanid']) . "] - " . getNamaKaryawan($val['karyawanid']) . "</option>";
            }
            if (vhcRundtAdaWakar()) {
                foreach (fetchData("select distinct wakar from " . $dbname . ".vhc_rundt where notransaksi='" . addslashes($res['notransaksi']) . "' and wakar>0") as $val) {
                    if (!isset($sudahWM[(int)$val['wakar']])) {
                        $sudahWM[(int)$val['wakar']] = true;
                        $optWakarWM .= "<option value=" . (int)$val['wakar'] . ">[" . getNik($val['wakar']) . "] - " . getNamaKaryawan($val['wakar']) . "</option>";
                    }
                }
            }
        }
        echo $res['notransaksi'] . "####" . $res['kodeorg'] . "####" . $rTraksi['kodetraksi'] . "####" . $optJnsVhc . "####" . tanggalnormal($res['tanggal']) . "####" . $optKary . "####" . $res['jenisbbm'] . "####" . $res['jlhbbm'] . "####" . $res['kontanan'] . "####" . $res['kodevhc'] . "####" . $optMandor . "####" . $optKary_Help . "####" . $optWakarWM . "####" . (isset($res['premiwakar']) ? $res['premiwakar'] : 0) . "####" . (isset($res['premimandor']) ? $res['premimandor'] : 0) . "####" . $flagPPPWM;

        break;
    case 'update_wakarmandor':
        #PPP: ubah wakar, mandor, dan premi harian pada header yang sudah tersimpan (belum diposting)
        $errWM = simpanWakarMandorHeaderPPP($dbname, $owlPDO, $param, array());
        if ($errWM != '') {
            exit($errWM);
        }
        echo "Mandor dan premi mandor tersimpan.";
        break;
    case 'getwakar':
        #PPP: wakar = operator berjabatan Wakar (3) yang aktif pada kendaraan terpilih
        $optWakarWM = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        $kdVhcWM = preg_replace('/[^A-Za-z0-9_\\-]/', '', isset($param['kodevhc']) ? $param['kodevhc'] : '');
        if (isset($param['kodeorg']) && traksiPPP($param['kodeorg']) && $kdVhcWM != '') {
            $tglWM = tanggalDbWakarPPP(isset($tgl_kerja) ? $tgl_kerja : date('Y-m-d'));
            $sWM = "select distinct(a.karyawanid),a.nama,b.nik from " . $dbname . ".vhc_5operator a left join " . $dbname . ".datakaryawan b on a.karyawanid=b.karyawanid
                where a.aktif='1' and a.jabatan='3' and a.vhc='" . $kdVhcWM . "' and (b.tanggalkeluar = '0000-00-00' or b.tanggalkeluar >= '" . $tglWM . "') order by a.nama";
            foreach (fetchData($sWM) as $rWM) {
                $optWakarWM .= "<option value=" . $rWM['karyawanid'] . ">" . $rWM['nama'] . "&nbsp; [Wakar] &nbsp;[" . $rWM['nik'] . "]</option>";
            }
        }
        echo $optWakarWM;
        break;
    case 'getKmAkhir':
        // Get Data
        $qKm = selectQuery($dbname, 'vhc_kmhm_track', '*', "kodevhc='" . $_POST['kodevhc'] . "'");
        $resKm = fetchData($qKm);
        if (empty($resKm))
            echo 0;
        else
            echo $resKm[0]['kmhmakhir'];
        break;
    case 'getPremi':

        ## Cek config premi pakek table yang mana
        $sconfig = "select * from " . $dbname . ".vhc_5configpremi where pt = '" . getindukPT($param['kodeorg']) . "' and aktif = 1";
        $res = $owlPDO->query($sconfig) or die(print " Gagal: " . PDOException::getMessage());
        $res->setFetchMode(PDO::FETCH_ASSOC);
        $rConfig = $res->fetch();

        if ($rConfig['setuppremi'] == '2') {
            echo hitungpremi_table2($param);
        } else {
            echo hitungpremi($param);
        }

        break;
    case 'getSatuan':
        $strSat = selectQuery($dbname, 'vhc_kegiatan', 'satuan', "kodekegiatan='{$param['jns_kerja']}'");
        $resSat = fetchData($strSat)[0];

        #== Ambil lokasi 
        $optOrg = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        #lokasi dibatasi sesuai detail akses; lokasi transaksi yang sedang diedit tetap ikut walau di luar akses
        $kdkbn = preg_replace('/[^A-Za-z0-9]/', '', isset($param['kdkbn']) ? $param['kdkbn'] : '');
        $sOrg   = selectQuery($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi', "length(kodeorganisasi)='4' and tipe in ('PABRIK','KEBUN','HOLDING') and (kodeorganisasi in (" . getOrgDetail(2) . ") or kodeorganisasi='" . $kdkbn . "')");
        $rOrg   = fetchData($sOrg);
        $pilihOtomatis = (count($rOrg) == 1 and ($kdkbn == '' or $kdkbn == 'undefined'));
        foreach ($rOrg as $row => $lsDt) {
            // if(substr($lsDt['kodeorganisasi'],0,4)==$_SESSION['empl']['lokasitugas']){
            if (substr($lsDt['kodeorganisasi'], 0, 4) == $kdkbn or $pilihOtomatis) {
                $optOrg .= "<option value='" . $lsDt['kodeorganisasi'] . "' selected>" . $lsDt['kodeorganisasi'] . " - " . $lsDt['namaorganisasi'] . "</option>";
            } else {
                $optOrg .= "<option value='" . $lsDt['kodeorganisasi'] . "'>" . $lsDt['kodeorganisasi'] . " - " . $lsDt['namaorganisasi'] . "</option>";
            }
        }

        echo $resSat['satuan'] . "####" . $optOrg;
        break;
    case 'getdept':
        $kepalapek = substr($param['jns_kerja'], 0, 1);
        if ($kepalapek == 7 || $kepalapek == 8) {
            $sdept = "select * from " . $dbname . ".sdm_5departemen where aktif ='1' order by nama asc";
            $optdept = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
            $res = $owlPDO->query($sdept) or die(print " Gagal: " . PDOException::getMessage());
            $res->setFetchMode(PDO::FETCH_ASSOC);
            while ($rdept = $res->fetch()) {
                $optdept .= "<option value=" . $rdept['kode'] . ">" . $rdept['kode'] . " - " . $rdept['nama'] . "</option>";
            }
        } else {
            $optdept = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        }

        echo $optdept;
        break;
    case 'getBlok':
        #== Ambil kelompok dari kegiatan traksi
        $sAlokasi = selectQuery($dbname, 'vhc_kegiatan', 'kelompok', "kodekegiatan='{$param['jns_kerja']}' and tipe='traksi'");
        $rAlokasi = fetchData($sAlokasi)[0];

        #== Ambil statusblok berdasarkan kelompok kegiatan traksi
        if ($rAlokasi['kelompok'] == 'PNN') {
            $statusblok = " and statusblok = 'TM'";
        } else if ($rAlokasi['kelompok'] == 'LC') {
            $statusblok = " and statusblok IN ('LC','TBM')";
        } else {
            $statusblok = " and statusblok = '" . $rAlokasi['kelompok'] . "'";
        }

        $optBlok = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
        if ($rAlokasi['kelompok'] == 'MIL') {
            $sBlok = selectQuery($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi', "induk like '%{$param['lokasi_kerja']}%' and tipe='STATION'", "tipe desc,kodeorganisasi");
        } elseif ($rAlokasi['kelompok'] == 'EXT') {
            $sBlok = selectQuery($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi,indukblok,namaindukblok', "induk like '%{$param['lokasi_kerja']}%' and (tipe='BLOK' OR tipe='BIBITAN') and kodeorganisasi in 
                (select distinct kodeorg from $dbname.setup_blok where left(indukblok,6)='{$param['lokasi_kerja']}' and luasareaproduktif>0 and statusblok='TM' and status='A') group by indukblok", 'tipe desc,kodeorganisasi');
        } elseif ($rAlokasi['kelompok'] == 'INF') {
            $sBlok = selectQuery($dbname, 'project', 'kode as kodeorganisasi,nama as namaorganisasi', "kodeorg like '%{$param['lokasi_kerja']}%' and posting='0'", 'nama,tanggalmulai desc');
        } else {
            if (getNamaKeg($param['jns_kerja'], 'pilihanluas') == 1) {
                $whrpiluas = "(luasbloking-lc) >0";
            } elseif (getNamaKeg($param['jns_kerja'], 'pilihanluas') == 2) {
                $whrpiluas = "(lc) >0";
            } elseif ($rAlokasi['kelompok'] == 'TB') {
                $whrpiluas = "(luasareaproduktif > 0 OR lc > 0 OR luasbloking > 0)";
            } else {
                $whrpiluas = "(luasareaproduktif) >0";
            }
            $sBlok = selectQuery($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi,indukblok,namaindukblok', "induk like '%{$param['lokasi_kerja']}%' and (tipe='BLOK' OR tipe='BIBITAN') and kodeorganisasi in 
                (select distinct kodeorg from $dbname.setup_blok where left(indukblok,4)='{$param['lokasi_kerja']}' and " . $whrpiluas . " $statusblok and status='A') group by indukblok", 'tipe desc,kodeorganisasi');
        }
        $n = '';
        $resblk = fetchData($sBlok);
        $d = '';
        $blokDipilih = isset($param['blok']) ? $param['blok'] : '';
        foreach ($resblk as $rBlok) {
            if ($rAlokasi['kelompok'] != 'INF') {
                $d = substr($rBlok['kodeorganisasi'], 0, 6);
                if ($d != $n) {
                    if ($n != '') {
                        $optBlok .= "</optgroup>";
                    }
                    $nmorg = makeOption($dbname, 'organisasi', 'kodeorganisasi,namaorganisasi,indukblok,namaindukblok', "kodeorganisasi='" . $d . "'");
                    $optBlok .= "<optgroup label='" . $nmorg[$d] . "'>";
                    $n = $d;
                }
            }
            $optBlok .= "<option value=" . $rBlok['indukblok'] . (($blokDipilih != '' and $rBlok['indukblok'] == $blokDipilih) ? " selected" : "") . ">" . $rBlok['namaindukblok'] . "</option>";
        }
        if ($n != '') {
            $optBlok .= "</optgroup>";
        }

        #khusus Project:
        // $str="select kode,nama from  ".$dbname.".project where kodeorg='".$param['lokasi_kerja']."' and posting=0";
        // $res=$owlPDO->query($str) or die(print " Gagal: ".PDOException::getMessage());
        // $res->setFetchMode(PDO::FETCH_OBJ);
        // $optBlok.="<optgroup label='PROJECT'>";
        // while($bar=$res->fetch()){
        //     $optBlok.="<option value=".$bar->kode.">".$bar->nama." [".$bar->kode."]</option>";
        // }
        // $optBlok.="</optgroup>";

        echo $optBlok . "###" . isset($param['blok']);
        break;
    case 'getUmr':
        #PPP genset: upah tetap dari absensi dan premi dari Setup Premi Tetap per Komponen, jadi tidak ada upah/premi di transaksi ini
        if (isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc'])) {
            $tipeGenset = 'kosong';
            if (isset($param['kode_karyawan']) && preg_match('/^[0-9]{1,10}$/', (string)$param['kode_karyawan'])) {
                foreach (fetchData("select tipekaryawan from " . $dbname . ".datakaryawan where karyawanid='" . $param['kode_karyawan'] . "'") as $barG) {
                    $tipeGenset = $barG['tipekaryawan'];
                }
            }
            $rConfigG = fetchData("select setuppremi from " . $dbname . ".vhc_5configpremi where pt = '" . getindukPT($rKode['kodeorg']) . "' and aktif = 1");
            echo "0####0####0####0####0####" . $tipeGenset . "####kosong####kosong####kosong####kosong####0####kerja####0####" . (isset($rConfigG[0]['setuppremi']) ? $rConfigG[0]['setuppremi'] : '') . "####" . (operatorKhususGensetPPP(isset($param['kode_karyawan']) ? $param['kode_karyawan'] : '') ? 1 : 0);
            break;
        }
        if ($_POST['tahun'] != '')
            $tahun = $_POST['tahun'];
        else {
            $tahun = date('Y');
        }

        $tgl_kerja        = tanggalsystemn($param['tglpekerjaan']);
        $err              = '';
        $dan              = '';
        $errhelp          = '';
        $errall           = '0';
        $umr              = 0;
        $umrhelp          = 0;
        $umrhelp2         = 0;
        $umrhelp3         = 0;
        $umrhelp4         = 0;
        $tipekaryawan     = 'kosong';
        $tipekaryawanhelp = 'kosong';
        $tipekaryawanhelp2 = 'kosong';
        $tipekaryawanhelp3 = 'kosong';
        $tipekaryawanhelp4 = 'kosong';


        ## OPERATOR/DRIVER
        if ($param['kode_karyawan'] != '') {
            #cek nilai umr
            $str = selectQuery($dbname, 'sdm_5gajipokok', 'jumlah', "karyawanid='{$param['kode_karyawan']}' and tahun='" . substr($tgl_kerja, 0, 7) . "' and idkomponen='1'");
            $res = fetchData($str)[0];
            $gaji = upahHarianDariGapok($param['kode_karyawan'], substr($tgl_kerja, 0, 7), $res['jumlah']);
            $umr = $gaji;

            if ($umr == '') {
                exit("Error : Gaji Pokok untuk periode " . substr($tgl_kerja, 0, 7) . " belum ada !");
            }

            $str = " select * from " . $dbname . ".datakaryawan where 1=1 and karyawanid='" . $param['kode_karyawan'] . "'";
            $res = fetchdata($str);
            foreach ($res as $bar) {
                $tipekaryawan = $bar['tipekaryawan'];
            }

            #== cek data apakah sudah ada HK karyawan tersebut di hari yang sama
            $n = 0;
            $qry = selectQuery($dbname, 'vhc_runhk_vw', 'upah,premi,notransaksi', "idkaryawan='" . $param['kode_karyawan'] . "' and tanggal='" . $tgl_kerja . "'");
            $rst = fetchData($qry);
            foreach ($rst as $v) {
                $n++;
            }

            if ($rKode['kontanan'] == 'KONTAN') {
                $str = selectQuery($dbname, 'vhc_5premikegiatan', 'upahkontanan', "kodekegiatan='{$param['jns_kerja']}' and vhc='" . $rKode['jenisvhc'] . "' and jenishari='libur' and statuspremi='1'");
                $rese = fetchData($str)[0];
                $umr = $rese['upahkontanan'];
            }

            #== bagi rata umrnya
            $sql = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and operator='" . $param['kode_karyawan'] . "'";
            $hsl = fetchData($sql);
            $jumkary = count($hsl);
            if (count($rst) > 0 && ($rst[0]['upah'] == 0 || $rst[0]['premi'] == 0)) {
                $umr = ($umr);
            } else {
                $umr = ($umr / ($jumkary + 1));
            }

            #== cek transaksi yang pertama kali ke insert 
            $string = "select distinct notransaksi from " . $dbname . ".vhc_rundt where operator='" . $param['kode_karyawan'] . "' ";
            $result = fetchdata($string);
            $notransada = [];
            foreach ($result as $val) {
                array_push($notransada, $val['notransaksi']);
            }

            if (isset($rst[0]['upah']) == 0 && count($rst) == 0 && $n == 1) {
                $umr = $umr;
            }

            if (isset($rst[0]['upah']) > 0 && count($rst) > 0 && $n > 0) {
                // if(in_array($param['no_trans'],$notransada)){
                $err = 'Operator';
                $umr = 0;
                // }
            }
            if ($param['proses_pekerjaan'] == 'update_kerja') {
                $umr = $param['uphOprt'];
            }
        }


        ## HELPER 1
        if ($param['kode_helper'] != '') {

            #UMR HELPER 1
            $str = selectQuery($dbname, 'sdm_5gajipokok', 'jumlah', "karyawanid='{$param['kode_helper']}' and tahun='" . substr($tgl_kerja, 0, 7) . "' and idkomponen='1'");
            $res = fetchData($str)[0];
            $gaji = upahHarianDariGapok($param['kode_helper'], substr($tgl_kerja, 0, 7), $res['jumlah']);
            $umrhelp = $gaji;

            if ($umrhelp == '') {
                exit("Error : Gaji Pokok untuk periode " . substr($tgl_kerja, 0, 7) . " belum ada !");
            }

            $str = " select * from " . $dbname . ".datakaryawan where 1=1 and karyawanid='" . $param['kode_helper'] . "'";
            $res = fetchdata($str);
            foreach ($res as $bar) {
                $tipekaryawanhelp = $bar['tipekaryawan'];
            }

            #== cek data apakah sudah ada HK karyawan tersebut di hari yang sama
            $n = 0;
            $qry = selectQuery($dbname, 'vhc_runhk_vw', 'upah,premi,notransaksi', "idkaryawan='" . $param['kode_helper'] . "' and tanggal='" . $tgl_kerja . "'");
            $rst = fetchData($qry);
            foreach ($rst as $v) {
                $n++;
            }

            #== bagi rata umrnya
            $sql = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $param['kode_helper'] . "' or helper='" . $param['kode_helper'] . "')";
            $hsl = fetchData($sql);
            $jumkary = count($hsl);
            if (count($rst) > 0 && ($rst[0]['upah'] == 0 || $rst[0]['premi'] == 0)) {
                $umrhelp = ($umrhelp);
            } else {
                $umrhelp = ($umrhelp / ($jumkary + 1));
            }

            #== cek transaksi yang pertama kali ke insert 
            $string = "select distinct notransaksi from " . $dbname . ".vhc_rundt where (operator='" . $param['kode_helper'] . "' or helper='" . $param['kode_helper'] . "') ";
            $result = fetchdata($string);
            $notransada = [];
            foreach ($result as $val) {
                array_push($notransada, $val['notransaksi']);
            }

            if (isset($rst[0]['upah']) == 0 && count($rst) == 0 && $n == 1) {
                $umrhelp = $umrhelp;
            }

            if (isset($rst[0]['upah']) > 0 && count($rst) > 0 && $n > 0) {
                $errhelp = 'Helper';
                $umrhelp = 0;
            }

            if ($param['proses_pekerjaan'] == 'update_kerja') {
                $umrhelp = $param['uphHelp'];
            }
        }

        ## HELPER 2
        if ($param['kode_helper2'] != '') {

            #UMR HELPER 2
            $str = selectQuery($dbname, 'sdm_5gajipokok', 'jumlah', "karyawanid='{$param['kode_helper2']}' and tahun='" . substr($tgl_kerja, 0, 7) . "' and idkomponen='1'");
            $res = fetchData($str)[0];
            $gaji = upahHarianDariGapok($param['kode_helper2'], substr($tgl_kerja, 0, 7), $res['jumlah']);
            $umrhelp2 = $gaji;

            if ($umrhelp2 == '') {
                exit("Error : Gaji Pokok untuk periode " . substr($tgl_kerja, 0, 7) . " belum ada !");
            }

            $str = " select * from " . $dbname . ".datakaryawan where 1=1 and karyawanid='" . $param['kode_helper2'] . "'";
            $res = fetchdata($str);
            foreach ($res as $bar) {
                $tipekaryawanhelp2 = $bar['tipekaryawan'];
            }

            #== cek data apakah sudah ada HK karyawan tersebut di hari yang sama
            $n = 0;
            $qry = selectQuery($dbname, 'vhc_runhk_vw', 'upah,premi,notransaksi', "idkaryawan='" . $param['kode_helper2'] . "' and tanggal='" . $tgl_kerja . "'");
            $rst = fetchData($qry);
            foreach ($rst as $v) {
                $n++;
            }

            #== bagi rata umrnya
            $sql = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $param['kode_helper2'] . "' or helper2='" . $param['kode_helper2'] . "'" . sqlOrWakar($param['kode_helper2']) . ")";
            $hsl = fetchData($sql);
            $jumkary = count($hsl);
            if (count($rst) > 0 && ($rst[0]['upah'] == 0 || $rst[0]['premi'] == 0)) {
                $umrhelp2 = ($umrhelp2);
            } else {
                $umrhelp2 = ($umrhelp2 / ($jumkary + 1));
            }

            #== cek transaksi yang pertama kali ke insert 
            $string = "select distinct notransaksi from " . $dbname . ".vhc_rundt where (operator='" . $param['kode_helper2'] . "' or helper2='" . $param['kode_helper2'] . "'" . sqlOrWakar($param['kode_helper2']) . ") ";
            $result = fetchdata($string);
            $notransada = [];
            foreach ($result as $val) {
                array_push($notransada, $val['notransaksi']);
            }

            if (isset($rst[0]['upah']) == 0 && count($rst) == 0 && $n == 1) {
                $umrhelp2 = $umrhelp2;
            }

            if (isset($rst[0]['upah']) > 0 && count($rst) > 0 && $n > 0) {
                $errhelp = ($errhelp != '' ? $errhelp . ', ' : '') . 'Helper2';
                $umrhelp2 = 0;
            }

            if ($param['proses_pekerjaan'] == 'update_kerja') {
                $umrhelp2 = $param['uphHelp2'];
            }
        }

        ## HELPER 3
        if ($param['kode_helper3'] != '') {

            #UMR HELPER 3
            $str = selectQuery($dbname, 'sdm_5gajipokok', 'jumlah', "karyawanid='{$param['kode_helper3']}' and tahun='" . substr($tgl_kerja, 0, 7) . "' and idkomponen='1'");
            $res = fetchData($str)[0];
            $gaji = upahHarianDariGapok($param['kode_helper3'], substr($tgl_kerja, 0, 7), $res['jumlah']);
            $umrhelp3 = $gaji;

            if ($umrhelp3 == '') {
                exit("Error : Gaji Pokok untuk periode " . substr($tgl_kerja, 0, 7) . " belum ada !");
            }

            $str = " select * from " . $dbname . ".datakaryawan where 1=1 and karyawanid='" . $param['kode_helper3'] . "'";
            $res = fetchdata($str);
            foreach ($res as $bar) {
                $tipekaryawanhelp3 = $bar['tipekaryawan'];
            }

            #== cek data apakah sudah ada HK karyawan tersebut di hari yang sama
            $n = 0;
            $qry = selectQuery($dbname, 'vhc_runhk_vw', 'upah,premi,notransaksi', "idkaryawan='" . $param['kode_helper3'] . "' and tanggal='" . $tgl_kerja . "'");
            $rst = fetchData($qry);
            foreach ($rst as $v) {
                $n++;
            }

            #== bagi rata umrnya
            $sql = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $param['kode_helper3'] . "' or helper3='" . $param['kode_helper3'] . "')";
            $hsl = fetchData($sql);
            $jumkary = count($hsl);
            if (count($rst) > 0 && ($rst[0]['upah'] == 0 || $rst[0]['premi'] == 0)) {
                $umrhelp3 = ($umrhelp3);
            } else {
                $umrhelp3 = ($umrhelp3 / ($jumkary + 1));
            }

            #== cek transaksi yang pertama kali ke insert 
            $string = "select distinct notransaksi from " . $dbname . ".vhc_rundt where (operator='" . $param['kode_helper3'] . "' or helper3='" . $param['kode_helper3'] . "') ";
            $result = fetchdata($string);
            $notransada = [];
            foreach ($result as $val) {
                array_push($notransada, $val['notransaksi']);
            }

            if (isset($rst[0]['upah']) == 0 && count($rst) == 0 && $n == 1) {
                $umrhelp3 = $umrhelp3;
            }

            if (isset($rst[0]['upah']) > 0 && count($rst) > 0 && $n > 0) {
                $errhelp = ($errhelp != '' ? $errhelp . ', ' : '') . 'Helper3';
                $umrhelp3 = 0;
            }

            if ($param['proses_pekerjaan'] == 'update_kerja') {
                $umrhelp3 = $param['uphHelp3'];
            }
        }

        ## HELPER 4
        if ($param['kode_helper4'] != '') {

            #UMR HELPER 4
            $str = selectQuery($dbname, 'sdm_5gajipokok', 'jumlah', "karyawanid='{$param['kode_helper4']}' and tahun='" . substr($tgl_kerja, 0, 7) . "' and idkomponen='1'");
            $res = fetchData($str)[0];
            $gaji = upahHarianDariGapok($param['kode_helper4'], substr($tgl_kerja, 0, 7), $res['jumlah']);
            $umrhelp4 = $gaji;

            if ($umrhelp4 == '') {
                exit("Error : Gaji Pokok untuk periode " . substr($tgl_kerja, 0, 7) . " belum ada !");
            }

            $str = " select * from " . $dbname . ".datakaryawan where 1=1 and karyawanid='" . $param['kode_helper4'] . "'";
            $res = fetchdata($str);
            foreach ($res as $bar) {
                $tipekaryawanhelp4 = $bar['tipekaryawan'];
            }

            #== cek data apakah sudah ada HK karyawan tersebut di hari yang sama
            $n = 0;
            $qry = selectQuery($dbname, 'vhc_runhk_vw', 'upah,premi,notransaksi', "idkaryawan='" . $param['kode_helper4'] . "' and tanggal='" . $tgl_kerja . "'");
            $rst = fetchData($qry);
            foreach ($rst as $v) {
                $n++;
            }

            #== bagi rata umrnya
            $sql = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $param['kode_helper4'] . "' or helper4='" . $param['kode_helper4'] . "')";
            $hsl = fetchData($sql);
            $jumkary = count($hsl);
            if (count($rst) > 0 && ($rst[0]['upah'] == 0 || $rst[0]['premi'] == 0)) {
                $umrhelp4 = ($umrhelp4);
            } else {
                $umrhelp4 = ($umrhelp4 / ($jumkary + 1));
            }

            #== cek transaksi yang pertama kali ke insert 
            $string = "select distinct notransaksi from " . $dbname . ".vhc_rundt where (operator='" . $param['kode_helper4'] . "' or helper4='" . $param['kode_helper4'] . "') ";
            $result = fetchdata($string);
            $notransada = [];
            foreach ($result as $val) {
                array_push($notransada, $val['notransaksi']);
            }

            if (isset($rst[0]['upah']) == 0 && count($rst) == 0 && $n == 1) {
                $umrhelp4 = $umrhelp4;
            }

            if (isset($rst[0]['upah']) > 0 && count($rst) > 0 && $n > 0) {
                $errhelp = ($errhelp != '' ? $errhelp . ', ' : '') . 'Helper4';
                $umrhelp4 = 0;
            }

            if ($param['proses_pekerjaan'] == 'update_kerja') {
                $umrhelp4 = $param['uphHelp4'];
            }
        }

        if ($err != '' || $errhelp != '') {
            if ($err != '' && $errhelp != '') {
                $dan = ' dan';
            }
            $errall = "Upah " . $err . "" . @$dan . " " . $errhelp . " sudah terdaftar ditransaksi lain pada tanggal yang sama, kolom upah akan terisi 0";
        }

        #= Cek dihari biasa libur atau minggu
        $strhr   = "SELECT * FROM " . $dbname . ".sdm_5harilibur where tanggal = '" . $tgl_kerja . "' and (kebun='GLOBAL' or kebun='" . substr($param['no_trans'], 0, 4) . "')";
        $hslhr   = fetchdata($strhr);
        $ketlibur = isset($hslhr[0]['keterangan']);
        if ($ketlibur == '') {
            $ketlibur = 'kerja';
        }

        if ($ketlibur == 'cuti bersama') {
            $ketlibur = 'libur';
        }

        $sql = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and jenispekerjaan='" . $param['jns_kerja'] . "' and (operator='" . $param['kode_karyawan'] . "' or helper='" . $param['kode_helper'] . "' or helper2='" . $param['kode_helper2'] . "' or helper3='" . $param['kode_helper3'] . "' or helper4='" . $param['kode_helper4'] . "')";
        $hsl = fetchData($sql);
        $jlhkaryperpekerjaan = count($hsl);

        // if($libur==true){
        //     @$umr=0;
        //     @$umrhelp=0;
        // }else{
        //     @$umr=$umr;
        //     @$umrhelp=$umrhelp;
        // }

        ## Ambil config premi
        $sconfig = "select * from " . $dbname . ".vhc_5configpremi where pt = '" . getindukPT($param['kodeorg']) . "' and aktif = 1";
        $res = $owlPDO->query($sconfig) or die(print " Gagal: " . PDOException::getMessage());
        $res->setFetchMode(PDO::FETCH_ASSOC);
        $rConfig = $res->fetch();

        $setupPremi = $rConfig['setuppremi'];


        echo $umr . "####" . $umrhelp . "####" . $umrhelp2 . "####" . $umrhelp3 . "####" . $umrhelp4 . "####" . $tipekaryawan . "####" . $tipekaryawanhelp . "####" . $tipekaryawanhelp2 . "####" . $tipekaryawanhelp3 . "####" . $tipekaryawanhelp4 . "####" . $errall . "####" . $ketlibur . "####" . $jlhkaryperpekerjaan . "####" . $setupPremi;

        break;
    case 'cariTransaksi':
        $limit = 10;
        $page = 0;
        if (isset($_POST['page'])) {
            $page = $_POST['page'];
            if ($page < 0)
                $page = 0;
        }
        $offset = $page * $limit;

        $where = "";
        if ($param['tgl_cari'] != '') {
            $txtTgl = tanggalsystem($param['tgl_cari']);
            $txt_tgl_a = substr($txtTgl, 0, 4);
            $txt_tgl_b = substr($txtTgl, 4, 2);
            $txt_tgl_c = substr($txtTgl, 6, 2);
            $txtTgl = $txt_tgl_a . "-" . $txt_tgl_b . "-" . $txt_tgl_c;
            if ($param['tgl_carisd'] != '') {
                $where .= " AND tanggal BETWEEN " . $txtTgl . " AND " . $param['tgl_carisd'] . " ";
            } else {
                $where .= " and tanggal='" . $txtTgl . "'";
            }
        }
        if ($param['txtCari'] != '') {
            $where .= " and notransaksi like '%" . trim($param['txtCari']) . "%'";
        }
        if ($param['kodevhc_cari'] != '') {
            $where .= " and kodevhc like '%" . trim($param['kodevhc_cari']) . "%'";
        }
        if (isset($param['kontanan_cari']) && $param['kontanan_cari'] != '' && $param['kontanan_cari'] != '%') {
            $where .= " and kontanan = '" . $param['kontanan_cari'] . "'";
        }

        $ql2 = "select count(*) as jmlhrow from " . $dbname . ".vhc_runht where substr(kodeorg,1,4) regexp '" . str_replace(',', '|', str_replace("'", "", getOrgDetail(2))) . "' " . $where . " order by tanggal desc";
        $sql = "select * from " . $dbname . ".vhc_runht where  substr(kodeorg,1,4) regexp '" . str_replace(',', '|', str_replace("'", "", getOrgDetail(2))) . "' " . $where . " order by tanggal desc limit " . $offset . "," . $limit . "";
        $res = $owlPDO->query($ql2) or die(print " Gagal: " . PDOException::getMessage());
        $res->setFetchMode(PDO::FETCH_OBJ);
        while ($jsl = $res->fetch()) {
            $jlhbrs = $jsl->jmlhrow;
        }
        $res7 = $owlPDO->query($sql) or die(print " Gagal: " . PDOException::getMessage());
        $res7->setFetchMode(PDO::FETCH_ASSOC);
        while ($res = $res7->fetch()) {
            $sSpk = "select tanggal from " . $dbname . ".log_spkht where notransaksi='" . $res['notransaksi'] . "'";
            $res1 = $owlPDO->query($sSpk) or die(print " Gagal: " . PDOException::getMessage());
            $res1->setFetchMode(PDO::FETCH_ASSOC);
            $rSpk = $res1->fetch();
            $thn = substr($rSpk['tanggal'], 0, 4);

            $sbrg = "select namabarang from " . $dbname . ".log_5masterbarang where kodebarang='" . $res['jenisbbm'] . "'";
            $res1 = $owlPDO->query($sbrg) or die(print " Gagal: " . PDOException::getMessage());
            $res1->setFetchMode(PDO::FETCH_ASSOC);
            $rbrg = $res1->fetch();
            $rbrg['namabarang'];
            $no += 1;

            $optnopol = makeOption($dbname, 'vhc_5master', 'kodevhc,nopol', "kodevhc='" . $res['kodevhc'] . "'");
            $optdet = makeOption($dbname, 'vhc_5master', 'kodevhc,detailvhc', "kodevhc='" . $res['kodevhc'] . "'");
            $optjns = makeOption($dbname, 'vhc_5jenisvhc', 'jenisvhc,namajenisvhc', "jenisvhc='" . $res['jenisvhc'] . "'");

            echo "
                <tr class=rowcontent>
                <td align=center>" . $no . "</td>
                <td align=center>" . $res['notransaksi'] . "</td>
                <td align=center>" . $res['jenisvhc'] . " - " . $optjns[$res['jenisvhc']] . "</td>
                <td align=center>" . $res['kodevhc'] . "</td>
                <td align=center>" . $optnopol[$res['kodevhc']] . "</td>
                <td align=left>" . $optdet[$res['kodevhc']] . "</td>
                <td align=center>" . tanggalnormal($res['tanggal']) . "</td>
                <td align=center>" . $rbrg['namabarang'] . "</td>
                <td align=center>" . $res['jlhbbm'] . "</td>
                ";
            if ($res['posting'] == 1) {
                echo "<td width=25px></td><td width=25px></td><td align=center width=25px><img src=images/pdf.jpg class=zImgBtn  title='Print' onclick=\"masterPDF('vhc_runht','" . $res['notransaksi'] . "," . $res['kodevhc'] . "','','vhc_slave_pekerjaanPrint',event);\"></td>";
            } else {
                echo "
                        <td align=center width=25px><img src=images/application/application_edit.png class=zImgBtn  title='Edit' 
                        onclick=\"fillField('" . $res['notransaksi'] . "','" . $thn . "');\"></td>
                        <td align=center width=25px><img src=images/application/application_delete.png class=zImgBtn  title='Delete' onclick=\"delHead('" . $res['notransaksi'] . "','" . $param['page'] . "');\" >	</td>
                        <td align=center width=25px><img src=images/pdf.jpg class=zImgBtn  title='Print' onclick=\"masterPDF('vhc_runht','" . $res['notransaksi'] . "," . $res['kodevhc'] . "','','vhc_slave_pekerjaanPrint',event);\">
                        </td>";
            }
        }
        break;
    case 'loaddata':
        #- Ambil PT/Unit dari TRDH untuk hidden helper 2, 3 & 4
        $strTRDH = "select nilai from " . $dbname . ".setup_parameterappl where kodeparameter='TRDH' ";
        $resTRDH = fetchdata($strTRDH);
        $arrTRDH = !empty($resTRDH[0]['nilai']) ? array_map('trim', explode(',', str_replace("'", "", $resTRDH[0]['nilai']))) : array();

        $userOrg = $_SESSION['empl']['lokasitugas'];
        $userPT = isset($optpt[$userOrg]) ? $optpt[$userOrg] : (isset($optpt[$_SESSION['empl']['kodeorganisasi']]) ? $optpt[$_SESSION['empl']['kodeorganisasi']] : '');
        $isTRDH = in_array($userPT, $arrTRDH) || in_array($userOrg, $arrTRDH) || in_array($_SESSION['empl']['kodeorganisasi'], $arrTRDH) || ($userPT == 'PPP' && empty($arrTRDH));
        $hiddenHelperExtraStyle = $isTRDH ? "style='display:none;'" : "";

        $limit      = 15;
        $colspan    = ($isTRDH ? 19 : 22) + ($kolWakarPPP ? 1 : 0);
        $page       = 0;
        $tgl_carisd = tanggalsystemn(checkPostGet('tgl_carisd', ''));
        if (isset($_POST['page'])) {
            $page = $_POST['page'];
            if ($page < 0)
                $page = 0;
        }
        $offset = $page * $limit;
        $maxdisplay = ($page * $limit);

        $where = "";
        if ($param['tgl_cari'] != '') {
            $txtTgl = tanggalsystem($param['tgl_cari']);
            $txt_tgl_a = substr($txtTgl, 0, 4);
            $txt_tgl_b = substr($txtTgl, 4, 2);
            $txt_tgl_c = substr($txtTgl, 6, 2);
            $txtTgl = $txt_tgl_a . "-" . $txt_tgl_b . "-" . $txt_tgl_c;
            if ($tgl_carisd != '--') {
                $where .= " AND tanggal BETWEEN '" . $txtTgl . "' AND '" . $tgl_carisd . "' ";
            } else {
                $where .= " and tanggal='" . $txtTgl . "'";
            }
        }
        if ($param['txtCari'] != '') {
            $where .= " and notransaksi like '%" . trim($param['txtCari']) . "%'";
        }
        if ($param['kodevhc_cari'] != '') {
            $where .= " and kodevhc like '%" . trim($param['kodevhc_cari']) . "%'";
        }
        if ($param['kontanan_cari'] != '%') {
            $where .= " and kontanan = '" . $param['kontanan_cari'] . "'";
        }
        if (in_array(checkPostGet('posting_cari', ''), array('0', '1'), true)) {
            $where .= " and posting = '" . $param['posting_cari'] . "'";
        }
        if (checkPostGet('periode_cari', '') != '') {
            $where .= " and left(tanggal,7) = '" . addslashes(checkPostGet('periode_cari', '')) . "'";
        }
        #filter Tahun (4 digit); bila Periode dipilih, Periode yang dipakai
        if (checkPostGet('periode_cari', '') == '' && preg_match('/^[0-9]{4}$/', checkPostGet('tahun_cari', ''))) {
            $where .= " and left(tanggal,4) = '" . checkPostGet('tahun_cari', '') . "'";
        }
        if (checkPostGet('operator_cari', '') != '') {
            $where .= " and notransaksi in (select notransaksi from " . $dbname . ".vhc_rundt where operator = '" . addslashes(checkPostGet('operator_cari', '')) . "')";
        }

        $query  = "select count(*) as jmlhrow from " . $dbname . ".vhc_runht where substr(kodeorg,1,4) regexp '" . str_replace(',', '|', str_replace("'", "", getOrgDetail(2))) . "' " . $where . " order by tanggal desc,posting asc"; // echo $ql2;
        $result = fetchData($query);
        foreach ($result as $val) {
            $jlhbrs = $val['jmlhrow'];
        }

        $sql = "select * from " . $dbname . ".vhc_runht where substr(kodeorg,1,4) regexp '" . str_replace(',', '|', str_replace("'", "", getOrgDetail(2))) . "' " . $where . " order by tanggal desc,posting asc limit " . $offset . "," . $limit . "";
        $hsl = fetchData($sql);
        if (count($hsl) > 0) {
            $no = 0;
            $no = $maxdisplay;
            $bar = $owlPDO->query($sql) or die(print " Gagal: " . PDOException::getMessage());
            $bar->setFetchMode(PDO::FETCH_ASSOC);
            while ($res = $bar->fetch()) {
                $sSpk = "select tanggal from " . $dbname . ".log_spkht where notransaksi='" . $res['notransaksi'] . "'";
                $res1 = $owlPDO->query($sSpk) or die(print " Gagal: " . PDOException::getMessage());
                $res1->setFetchMode(PDO::FETCH_ASSOC);
                $rSpk = $res1->fetch();
                $thn = substr($rSpk['tanggal'], 0, 4);

                $sbrg = "select namabarang from " . $dbname . ".log_5masterbarang where kodebarang='" . $res['jenisbbm'] . "'";
                $res1 = $owlPDO->query($sbrg) or die(print " Gagal: " . PDOException::getMessage());
                $res1->setFetchMode(PDO::FETCH_ASSOC);
                $rbrg = $res1->fetch();

                $svhc = "select detailvhc,nopol from " . $dbname . ".vhc_5master where kodevhc='" . $res['kodevhc'] . "'";
                $res2 = $owlPDO->query($svhc) or die(print " Gagal: " . PDOException::getMessage());
                $res2->setFetchMode(PDO::FETCH_ASSOC);
                $rvhc = $res2->fetch();

                $sdtx = "SELECT SQL_CALC_FOUND_ROWS `notransaksi`, GROUP_CONCAT(`operator`) as aroperator, GROUP_CONCAT(`helper`) as arhelper, GROUP_CONCAT(`helper2`) as arhelper2, " . (vhcRundtAdaWakar() ? "GROUP_CONCAT(`wakar`) as arwakar, " : "") . "GROUP_CONCAT(`helper3`) as arhelper3, GROUP_CONCAT(`helper4`) as arhelper4
                           FROM " . $dbname . ".vhc_rundt
                           WHERE notransaksi='" . $res['notransaksi'] . "'
                           GROUP BY `notransaksi`";
                $resdtx = $owlPDO->query($sdtx) or die(print " Gagal: " . PDOException::getMessage());
                $resdtx->setFetchMode(PDO::FETCH_ASSOC);
                $rdtx = $resdtx->fetch();

                $nmjenis = makeOption($dbname, 'vhc_5jenisvhc', 'jenisvhc,namajenisvhc', "jenisvhc='" . $res['jenisvhc'] . "'");
                $no += 1;

                $tab .= "<tr class=rowcontent>";
                $tab .= "<td align=center>" . $no . "</td>";
                $tab .= "<td align=center>" . $res['notransaksi'] . "</td>";
                $tab .= "<td align=center>" . $res['jenisvhc'] . " - " . $nmjenis[$res['jenisvhc']] . "</td>";
                $tab .= "<td align=center>" . $res['kodevhc'] . "</td>";
                $tab .= "<td align=center>" . $rvhc['nopol'] . "</td>";
                $tab .= "<td align=center>" . $rvhc['detailvhc'] . "</td>";
                $tab .= "<td align=center" . ($kolWakarPPP ? " style='white-space:nowrap'" : "") . ">" . nmListPPP(getNamaKaryawan($res['mandor']), $kolWakarPPP) . "</td>";
                if ($kolWakarPPP) {
                    $namaWk = array();
                    if (!empty($res['wakar'])) {
                        $namaWk[(int)$res['wakar']] = nmListPPP(getNamaKaryawan($res['wakar']), $kolWakarPPP);
                    }
                    foreach (explode(',', isset($rdtx['arwakar']) ? (string)$rdtx['arwakar'] : '') as $idWk) {
                        if ($idWk != '' && (int)$idWk > 0 && !isset($namaWk[(int)$idWk])) {
                            $namaWk[(int)$idWk] = nmListPPP(getNamaKaryawan($idWk), $kolWakarPPP);
                        }
                    }
                    $tab .= "<td align=center style='white-space:nowrap'>" . implode('<br>', $namaWk) . "</td>";
                }
                $datasupirarr = explode(',', $rdtx['aroperator']);
                $datasupir = array();
                $tab .= "<td align=center" . ($kolWakarPPP ? " style='white-space:nowrap'" : "") . ">";
                for ($i = 0; $i < count($datasupirarr); $i++) {
                    if ($datasupirarr[$i] != '0000000000') {
                        if (!isset($datasupir[$datasupirarr[$i]])) {
                            $tab .= nmListPPP(getNamaKaryawan($datasupirarr[$i]), $kolWakarPPP) . "</br>";
                            $datasupir[$datasupirarr[$i]] = 1;
                        }
                    }
                }
                $tab .= "</td>";
                $datasupirarr = explode(',', $rdtx['arhelper']);
                $datasupir = array();
                $tab .= "<td align=center" . ($kolWakarPPP ? " style='white-space:nowrap'" : "") . ">";
                for ($i = 0; $i < count($datasupirarr); $i++) {
                    if ($datasupirarr[$i] != '0000000000') {
                        if (!isset($datasupir[$datasupirarr[$i]])) {
                            $tab .= nmListPPP(getNamaKaryawan($datasupirarr[$i]), $kolWakarPPP) . "</br>";
                            $datasupir[$datasupirarr[$i]] = 1;
                        }
                    }
                }
                $tab .= "</td>";
                $datasupirarr = explode(',', $rdtx['arhelper2']);
                $datasupir = array();
                $tab .= "<td align=center " . ($kolWakarPPP ? "style='display:none'" : $hiddenHelperExtraStyle) . ">";
                for ($i = 0; $i < count($datasupirarr); $i++) {
                    if ($datasupirarr[$i] != '0000000000') {
                        if (!isset($datasupir[$datasupirarr[$i]])) {
                            $tab .= nmListPPP(getNamaKaryawan($datasupirarr[$i]), $kolWakarPPP) . "</br>";
                            $datasupir[$datasupirarr[$i]] = 1;
                        }
                    }
                }
                $tab .= "</td>";
                $datasupirarr = explode(',', $rdtx['arhelper3']);
                $datasupir = array();
                $tab .= "<td align=center " . ($kolWakarPPP && $hiddenHelperExtraStyle == "" ? "style='white-space:nowrap'" : $hiddenHelperExtraStyle) . ">";
                for ($i = 0; $i < count($datasupirarr); $i++) {
                    if ($datasupirarr[$i] != '0000000000') {
                        if (!isset($datasupir[$datasupirarr[$i]])) {
                            $tab .= nmListPPP(getNamaKaryawan($datasupirarr[$i]), $kolWakarPPP) . "</br>";
                            $datasupir[$datasupirarr[$i]] = 1;
                        }
                    }
                }
                $tab .= "</td>";
                $datasupirarr = explode(',', $rdtx['arhelper4']);
                $datasupir = array();
                $tab .= "<td align=center " . ($kolWakarPPP && $hiddenHelperExtraStyle == "" ? "style='white-space:nowrap'" : $hiddenHelperExtraStyle) . ">";
                for ($i = 0; $i < count($datasupirarr); $i++) {
                    if ($datasupirarr[$i] != '0000000000') {
                        if (!isset($datasupir[$datasupirarr[$i]])) {
                            $tab .= nmListPPP(getNamaKaryawan($datasupirarr[$i]), $kolWakarPPP) . "</br>";
                            $datasupir[$datasupirarr[$i]] = 1;
                        }
                    }
                }
                $tab .= "</td>";
                $tab .= "<td align=center>" . tanggalnormal($res['tanggal']) . "</td>";
                $tab .= "<td align=center>" . $rbrg['namabarang'] . "</td>";
                $tab .= "<td align=center>" . $res['jlhbbm'] . "</td>";
                $tab .= "<td align=center>" . ($res['kontanan'] != '' ? 'YA' : 'TIDAK') . "</td>";
                $tab .= "<td align=center" . ($kolWakarPPP ? " style='white-space:nowrap'" : "") . ">" . nmListPPP(getNamaKaryawan($res['updateby']), $kolWakarPPP) . "</td>";
                $tab .= "<td align=center>" . $res['createdtime'] . "</td>";
                if ($res['posting'] == 1) {
                    $tab .= "<td></td>";
                    $tab .= "<td></td>";
                    // if(in_array($_SESSION['empl']['jabatan'],$personPosting,true)){
                    // $icon="images/icons/04/16/04.png";
                    // $title="Unposting";
                    // }else {
                    $icon = "images/icons/04/16/02.png";
                    $title = "Posted";
                    // }
                    $tab .= "<td  align=center width=25px><img src=" . $icon . " class=zImgBtn height='30'  title='" . $title . "'></td>";
                    $tab .= " <td align=center>
                                    <img src=images/pdf.jpg class=zImgBtn  title='Print' onclick=\"masterPDF('vhc_runht','" . $res['notransaksi'] . "," . $res['kodevhc'] . "','','vhc_slave_pekerjaanPrint',event);\">
                                </td>";
                } else {
                    $tab .= " <td align=center>
                                    <img src=images/application/application_edit.png class=zImgBtn  title='Edit' onclick=\"fillField('" . $res['notransaksi'] . "','" . $thn . "');\">
                                </td>";
                    $tab .= " <td align=center>
                                    <img src=images/application/application_delete.png class=zImgBtn  title='Delete' onclick=\"delHead('" . $res['notransaksi'] . "');\" >
                                </td>";
                    $tab .= " <td align=center width=25px><img src=images/skyblue/posting.png class=zImgBtn height='30'  title='Posting' onclick=\"postingdata('" . $res['notransaksi'] . "','" . $res['kodevhc'] . "','" . $res['tanggal'] . "','" . $page . "');\"></td>";
                    $tab .= " <td align=center>
                                    <img src=images/pdf.jpg class=zImgBtn  title='Print' onclick=\"masterPDF('vhc_runht','" . $res['notransaksi'] . "," . $res['kodevhc'] . "','','vhc_slave_pekerjaanPrint',event);\">
                                </td>";
                }
            }
        } else {
            $tab .= "<tr class=rowcontent><td colspan=" . $colspan . " align=center>" . $_SESSION['lang']['errdatanotexist'] . "</td></tr>";
        }
        $totrows = ceil($jlhbrs / $limit);
        $footd = createpaging($jlhbrs, $limit, $page, $colspan, 'loaddata', 'getPage');
        echo $tab . "##" . $footd;
        break;
    case 'excel':
        #filter sama persis dengan loaddata, supaya tarikan Excel ikut filter yang lagi aktif di form Cari
        $tgl_cari   = checkPostGet('tgl_cari', '');
        $tgl_carisd = tanggalsystemn(checkPostGet('tgl_carisd', ''));
        $where = "";
        if ($tgl_cari != '') {
            $txtTgl = tanggalsystemn($tgl_cari);
            if ($tgl_carisd != '--') {
                $where .= " AND tanggal BETWEEN '" . $txtTgl . "' AND '" . $tgl_carisd . "' ";
            } else {
                $where .= " and tanggal='" . $txtTgl . "'";
            }
        }
        if (checkPostGet('txtCari', '') != '') {
            $where .= " and notransaksi like '%" . addslashes(trim(checkPostGet('txtCari', ''))) . "%'";
        }
        if (checkPostGet('kodevhc_cari', '') != '') {
            $where .= " and kodevhc like '%" . addslashes(trim(checkPostGet('kodevhc_cari', ''))) . "%'";
        }
        if (checkPostGet('kontanan_cari', '%') != '%') {
            $where .= " and kontanan = '" . addslashes(checkPostGet('kontanan_cari', '')) . "'";
        }
        if (in_array(checkPostGet('posting_cari', ''), array('0', '1'), true)) {
            $where .= " and posting = '" . checkPostGet('posting_cari', '') . "'";
        }
        if (checkPostGet('periode_cari', '') != '') {
            $where .= " and left(tanggal,7) = '" . addslashes(checkPostGet('periode_cari', '')) . "'";
        }
        #filter Tahun (4 digit); bila Periode dipilih, Periode yang dipakai
        if (checkPostGet('periode_cari', '') == '' && preg_match('/^[0-9]{4}$/', checkPostGet('tahun_cari', ''))) {
            $where .= " and left(tanggal,4) = '" . checkPostGet('tahun_cari', '') . "'";
        }
        if (checkPostGet('operator_cari', '') != '') {
            $where .= " and notransaksi in (select notransaksi from " . $dbname . ".vhc_rundt where operator = '" . addslashes(checkPostGet('operator_cari', '')) . "')";
        }
        $whereOrg = "substr(kodeorg,1,4) regexp '" . str_replace(',', '|', str_replace("'", "", getOrgDetail(2))) . "' " . $where;

        $resH = fetchData("select * from " . $dbname . ".vhc_runht where " . $whereOrg . " order by tanggal desc, notransaksi desc");

        #nama operator/helper per transaksi (unik, urut sesuai input), diambil sekali untuk semua transaksi yang difilter
        $arOpt = array();
        $resD = fetchData("select notransaksi,operator,helper,helper2,helper3,helper4" . (vhcRundtAdaWakar() ? ",wakar" : "") . " from " . $dbname . ".vhc_rundt where notransaksi in (select notransaksi from " . $dbname . ".vhc_runht where " . $whereOrg . ") order by notransaksi");
        foreach ($resD as $d) {
            foreach (array('operator', 'helper', 'helper2', 'helper3', 'helper4', 'wakar') as $k) {
                if (isset($d[$k]) && $d[$k] != '' && $d[$k] != '0000000000') {
                    $arOpt[$d['notransaksi']][$k][$d[$k]] = $d[$k];
                }
            }
        }

        $nmKar   = makeOption($dbname, 'datakaryawan', 'karyawanid,namakaryawan');
        $nmVhc   = makeOption($dbname, 'vhc_5master', 'kodevhc,nopol');
        $nmDet   = makeOption($dbname, 'vhc_5master', 'kodevhc,detailvhc');
        $nmJenis = makeOption($dbname, 'vhc_5jenisvhc', 'jenisvhc,namajenisvhc');
        $nmBbm   = makeOption($dbname, 'log_5masterbarang', 'kodebarang,namabarang', "kodebarang in (select distinct jenisbbm from " . $dbname . ".vhc_runht)");

        #kop/ditarik-oleh format standar, pakai org karyawan yang login (data lintas unit)
        $hdpt = setheadreport($_SESSION['empl']['kodeorganisasi'], $_SESSION['empl']['kodeorganisasi']);
        $kolom = 21;
        $stream = "<table>
            <tr><td colspan=" . $kolom . "><b>" . htmlspecialchars($hdpt['nama']) . "</b></td></tr>
            <tr><td colspan=" . $kolom . "><b>PEKERJAAN</b></td></tr>
            <tr><td colspan=" . $kolom . ">Ditarik oleh " . htmlspecialchars($_SESSION['empl']['name']) . " (" . htmlspecialchars($_SESSION['standard']['username']) . ") pada " . date('d-m-Y H:i:s') . "</td></tr>
            <tr><td colspan=" . $kolom . ">&nbsp;</td></tr>
            </table>";

        $stream .= "<table class=sortable cellspacing=1 cellpadding=3 border=1>
            <thead><tr>
                <th align=center>" . $_SESSION['lang']['nourut'] . "</th>
                <th align=center>" . $_SESSION['lang']['notransaksi'] . "</th>
                <th align=center>" . $_SESSION['lang']['jenisvch'] . "</th>
                <th align=center>" . $_SESSION['lang']['kodevhc'] . "</th>
                <th align=center>" . $_SESSION['lang']['nopol'] . "</th>
                <th align=center>" . $_SESSION['lang']['detail'] . "</th>
                <th align=center>" . $_SESSION['lang']['mandor'] . "</th>" . ($kolWakarPPP ? "
                <th align=center>Wakar</th>" : "") . "
                <th align=center>" . $_SESSION['lang']['operator'] . "</th>
                <th align=center>" . $_SESSION['lang']['helper'] . " 1</th>
                " . ($kolWakarPPP ? "" : "<th align=center>" . $_SESSION['lang']['helper'] . " 2</th>") . "
                <th align=center>" . $_SESSION['lang']['helper'] . " 3</th>
                <th align=center>" . $_SESSION['lang']['helper'] . " 4</th>
                <th align=center>" . $_SESSION['lang']['tanggal'] . "</th>
                <th align=center>" . $_SESSION['lang']['vhc_jenis_bbm'] . "</th>
                <th align=center>" . $_SESSION['lang']['vhc_jumlah_bbm'] . "</th>
                <th align=center>" . $_SESSION['lang']['kontanan'] . "</th>
                <th align=center>" . $_SESSION['lang']['createby'] . "</th>
                <th align=center>" . $_SESSION['lang']['createtime'] . "</th>
                <th align=center>Status Posting</th>
                <th align=center>Diposting Oleh</th>
                <th align=center>Waktu Posting</th>
            </tr></thead><tbody>";

        $no = 0;
        foreach ($resH as $r) {
            $no++;
            $nm = array();
            foreach (array('operator', 'helper', 'helper2', 'helper3', 'helper4', 'wakar') as $k) {
                $nm[$k] = array();
                if (isset($arOpt[$r['notransaksi']][$k])) {
                    foreach ($arOpt[$r['notransaksi']][$k] as $kid) {
                        $nm[$k][] = @$nmKar[$kid];
                    }
                }
            }
            $posted = ($r['posting'] == 1);
            $stream .= "<tr>
                <td align=center>" . $no . "</td>
                <td>" . $r['notransaksi'] . "</td>
                <td>" . $r['jenisvhc'] . " - " . @$nmJenis[$r['jenisvhc']] . "</td>
                <td>" . $r['kodevhc'] . "</td>
                <td>" . @$nmVhc[$r['kodevhc']] . "</td>
                <td>" . @$nmDet[$r['kodevhc']] . "</td>
                <td>" . @$nmKar[$r['mandor']] . "</td>" . ($kolWakarPPP ? "
                <td>" . implode(', ', array_unique(array_filter(array_merge(array(!empty($r['wakar']) ? @$nmKar[$r['wakar']] : ''), $nm['wakar'])))) . "</td>" : "") . "
                <td>" . implode(', ', $nm['operator']) . "</td>
                <td>" . implode(', ', $nm['helper']) . "</td>
                " . ($kolWakarPPP ? "" : "<td>" . implode(', ', $nm['helper2']) . "</td>") . "
                <td>" . implode(', ', $nm['helper3']) . "</td>
                <td>" . implode(', ', $nm['helper4']) . "</td>
                <td align=center>" . tanggalnormal($r['tanggal']) . "</td>
                <td>" . @$nmBbm[$r['jenisbbm']] . "</td>
                <td align=right>" . $r['jlhbbm'] . "</td>
                <td align=center>" . ($r['kontanan'] != '' ? 'YA' : 'TIDAK') . "</td>
                <td>" . @$nmKar[$r['updateby']] . "</td>
                <td align=center>" . ($r['createdtime'] == '0000-00-00 00:00:00' ? '' : $r['createdtime']) . "</td>
                <td align=center>" . ($posted ? 'Posted' : 'Belum Posting') . "</td>
                <td>" . ($posted ? @$nmKar[$r['postingby']] : '') . "</td>
                <td align=center>" . ($posted && $r['postedtime'] != '0000-00-00 00:00:00' ? $r['postedtime'] : '') . "</td>
            </tr>";
        }
        $stream .= "</tbody></table>";

        $xls = new HtmlExcel();
        $xls->addSheet("Pekerjaan", $stream);
        $xls->headers("Pekerjaan_" . date('YmdHis') . ".xls");
        echo $xls->buildFile();
        break;
    case 'loaddetail':
        $ttlrit         = 0;
        $ttlprestasi    = 0;
        $ttlkmhm        = 0;
        $ttluphoprt     = 0;
        $ttlprmioprt    = 0;
        $ttluphhelp     = 0;
        $ttlprmihelp    = 0;
        $ttluphhelp2    = 0;
        $ttlprmihelp2   = 0;
        $ttluphhelp3    = 0;
        $ttlprmihelp3   = 0;
        $ttluphhelp4    = 0;
        $ttlprmihelp4   = 0;
        $ttldenda       = 0;

        #- Ambil PT/Unit Untuk hidden kolom helper dari setup_parameterappl TRDH
        $str = "select nilai from " . $dbname . ".setup_parameterappl where kodeparameter='TRDH' ";
        $res = fetchdata($str);
        $arrpt = !empty($res[0]['nilai']) ? array_map('trim', explode(',', str_replace("'", "", $res[0]['nilai']))) : array();

        $hiddenHelper = '';
        if (in_array($_SESSION['empl']['kodeorganisasi'], $arrpt)) {
            $hiddenHelper = "hidden";
        } else {
            $hiddenHelper = '';
        }

        # Cek PT dari kodeorganisasi untuk Helper 3 & 4 via TRDH (jika ada di TRDH -> 2 helper, selain itu -> 4 helper)
        $ptDetail = getindukPT($rKode['kodeorg']);
        if (empty($ptDetail)) {
            $ptDetail = $rKode['kodeorg'];
        }
        $isTRDH = in_array($ptDetail, $arrpt) || in_array($rKode['kodeorg'], $arrpt) || ($ptDetail == 'PPP' && empty($arrpt));
        $hiddenHelperExtraClass = "class='helper-extra' " . ($isTRDH ? "style='display:none'" : "");

        $sql = "select a.*,b.namasegment from " . $dbname . ".vhc_rundt a left join " . $dbname . ".keu_5segment b on a.kodesegment=b.kodesegment where substring(notransaksi,1,4)='" . $rKode['kodeorg'] . "' and notransaksi='" . $param['no_trans'] . "' order by kmhmawal asc"; // echo $sql;
        $no = 0;
        $hsl = fetchData($sql);
        if (count($hsl) > 0) {
            foreach ($hsl as $res) {
                #PPP: slot Helper 2 adalah Wakar; nilai kolom wakar tampil dan dikirim (Edit/Hapus) pada posisi Helper 2
                if (wakarSlotPPP($rKode)) {
                    $res['helper2'] = $res['wakar'];
                    $res['premihelp2'] = $res['premiwakar'];
                }
                $nmpek = makeOption($dbname, 'vhc_kegiatan', 'kodekegiatan,namakegiatan', "kodekegiatan = '" . $res['jenispekerjaan'] . "'");
                $kdkndraan = makeOption($dbname, 'vhc_runht', 'notransaksi,kodevhc', "notransaksi = '" . $res['notransaksi'] . "'");
                $tglnya = makeOption($dbname, 'vhc_runht', 'notransaksi,tanggal', "notransaksi = '" . $res['notransaksi'] . "'");

                #= Cek dihari biasa libur atau minggu
                $strhr   = "SELECT * FROM " . $dbname . ".sdm_5harilibur where tanggal = '" . $tglnya[$res['notransaksi']] . "' and (kebun='GLOBAL' or kebun='" . substr($res['alokasibiaya'], 0, 4) . "')";
                $hslhr   = fetchdata($strhr);
                $ketlibur = isset($hslhr[0]['keterangan']);
                if ($ketlibur == '') {
                    $ketlibur   = 'kerja';
                }

                if ($ketlibur == 'cuti bersama') {
                    $ketlibur   = 'libur';
                }

                #= cek apakah sekarang hari libur atau bukan 
                if ($ketlibur == 'libur') {
                    $whrhari = " and jenishari='libur'";
                } else {
                    $whrhari = " and jenishari='kerja'";
                }

                $string = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $res['operator'] . "' or helper='" . $res['operator'] . "' or helper2='" . $res['operator'] . "' or helper3='" . $res['operator'] . "' or helper4='" . $res['operator'] . "')";
                $result = fetchData($string);

                $string1 = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $res['helper'] . "' or helper='" . $res['helper'] . "' or helper2='" . $res['helper'] . "' or helper3='" . $res['helper'] . "' or helper4='" . $res['helper'] . "')";
                $result1 = fetchData($string1);

                $string2 = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $res['helper2'] . "' or helper='" . $res['helper2'] . "' or helper2='" . $res['helper2'] . "' or helper3='" . $res['helper2'] . "' or helper4='" . $res['helper2'] . "'" . sqlOrWakar($res['helper2']) . ")";
                $result2 = fetchData($string2);

                $string3 = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $res['helper3'] . "' or helper='" . $res['helper3'] . "' or helper2='" . $res['helper3'] . "' or helper3='" . $res['helper3'] . "' or helper4='" . $res['helper3'] . "')";
                $result3 = fetchData($string3);

                $string4 = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "' and (operator='" . $res['helper4'] . "' or helper='" . $res['helper4'] . "' or helper2='" . $res['helper4'] . "' or helper3='" . $res['helper4'] . "' or helper4='" . $res['helper4'] . "')";
                $result4 = fetchData($string4);


                #=upah sopir/operator
                $sql = "select upah from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $res['operator'] . "'";
                $rst = fetchData($sql);

                #=upah helper
                $sql1 = "select upah from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $res['helper'] . "'";
                $rst1 = fetchData($sql1);

                #=upah helper2
                $sql2 = "select upah from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $res['helper2'] . "'";
                $rst2 = fetchData($sql2);

                #=upah helper3
                $sql3 = "select upah from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $res['helper3'] . "'";
                $rst3 = fetchData($sql3);

                #=upah helper4
                $sql4 = "select upah from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $res['helper4'] . "'";
                $rst4 = fetchData($sql4);

                $premi_operator              = $res['premiopt'];
                $premi_operator_tambahan     = $res['premitambahanopt'];
                $premi_premihelp    = $res['premihelp'];
                $premi_premihelp2   = $res['premihelp2'];
                $premi_premihelp3   = $res['premihelp3'];
                $premi_premihelp4   = isset($res['premihelp4']) ? $res['premihelp4'] : 0;

                $upahnya        = count($result) > 0 ? ($rst[0]['upah'] / count($result)) : 0;
                $upahnyahelp    = count($result1) > 0 ? ($rst1[0]['upah'] / count($result1)) : 0;
                $upahnyahelp2   = count($result2) > 0 ? ($rst2[0]['upah'] / count($result2)) : 0;
                $upahnyahelp3   = count($result3) > 0 ? ($rst3[0]['upah'] / count($result3)) : 0;
                $upahnyahelp4   = count($result4) > 0 ? ($rst4[0]['upah'] / count($result4)) : 0;

                if (strlen($res['alokasibiaya']) == 4) {
                    $orgnya = " and unit='" . substr($res['alokasibiaya'], 0, 4) . "'";
                } else {
                    $orgnya = " and divisi='" . substr($res['alokasibiaya'], 0, 6) . "'";
                }

                $strx   = "SELECT * FROM " . $dbname . ".vhc_5premikegiatan where kodekegiatan='" . $res['jenispekerjaan'] . "' " . $orgnya . " " . $whrhari . " and statuspremi='1'";
                $resx   = fetchdata($strx);
                $no += 1;
                echo "
                    <tr class=rowcontent>
                    <td align=center>" . $no . "</td>
                    <td align=center>" . $res['notransaksi'] . "</td>
                    <td>" . $res['jenispekerjaan'] . "-" . $nmpek[$res['jenispekerjaan']] . "</td>
                    <td>" . (strlen($res['alokasibiaya']) > 6 ? getIndukBlok($res['alokasibiaya']) : getNamaOrg($res['alokasibiaya'])) . "</td>
                    <td style='display:none'>" . $res['namasegment'] . "</td>
                    <td align=right>" . number_format($res['jumlahrit'], 2) . "</td>
                    <td align=right>" . number_format($res['beratmuatan'], 2) . "</td>
                    <td align=right>" . number_format($res['kmhmawal'], 2) . "</td>
                    <td align=right>" . number_format($res['kmhmakhir'], 2) . "</td>
                    <td align=right>" . number_format($res['kmhmakhir'] - $res['kmhmawal'], 2) . "</td>
                    <td align=center>" . $res['satuan'] . "</td>
                    <td align=center>" . getNamaKaryawan($res['operator']) . "</td>
                    <td align=right>" . number_format($upahnya, 2) . "</td>
                    <td align=right>" . number_format($premi_operator, 2) . "</td>
                    <td align=right>" . number_format($premi_operator_tambahan, 2) . "</td>
                    <td align=right>" . number_format($res['denda']) . "</td>
                    <td align=center >" . getNamaKaryawan($res['helper']) . "</td>
                    <td align=right >" . number_format($upahnyahelp, 2) . "</td>
                    <td align=right >" . number_format($premi_premihelp, 2) . "</td>
                    <td align=center>" . getNamaKaryawan($res['helper2']) . "</td>
                    <td align=right>" . number_format($upahnyahelp2, 2) . "</td>
                    <td align=right>" . number_format($premi_premihelp2, 2) . "</td>
                    <td align=center " . $hiddenHelperExtraClass . ">" . getNamaKaryawan($res['helper3']) . "</td>
                    <td align=right " . $hiddenHelperExtraClass . ">" . number_format($upahnyahelp3, 2) . "</td>
                    <td align=right " . $hiddenHelperExtraClass . ">" . number_format($premi_premihelp3, 2) . "</td>
                    <td align=center " . $hiddenHelperExtraClass . ">" . getNamaKaryawan($res['helper4']) . "</td>
                    <td align=right " . $hiddenHelperExtraClass . ">" . number_format($upahnyahelp4, 2) . "</td>
                    <td align=right " . $hiddenHelperExtraClass . ">" . number_format($premi_premihelp4, 2) . "</td>
                    <td align=right style='display:none'>" . number_format($res['biaya'], 2) . "</td>
                    <td>" . $res['keterangan'] . "</td>";

                $ttlrit += $res['jumlahrit'];
                $ttlprestasi += $res['beratmuatan'];
                $ttlkmhm += ($res['kmhmakhir'] - $res['kmhmawal']);
                $ttluphoprt += $upahnya;
                // $ttlprmioprt += $res['premiopt'];
                $ttlprmioprt += $premi_operator;
                $ttlprmioprt_tambahan += $premi_operator_tambahan;
                $ttluphhelp += $upahnyahelp;
                // $ttlprmihelp += $res['premihelp'];
                $ttlprmihelp += $premi_premihelp;
                $ttluphhelp2 += $upahnyahelp2;
                // $ttlprmihelp2 += $res['premihelp2'];
                $ttlprmihelp2 += $premi_premihelp2;
                $ttluphhelp3 += $upahnyahelp3;
                // $ttlprmihelp3 += $res['premihelp3'];
                $ttlprmihelp3 += $premi_premihelp3;
                $ttluphhelp4 += $upahnyahelp4;
                $ttlprmihelp4 += $premi_premihelp4;
                $ttldenda += $res['denda'];

                echo "<td align=center width=25px><img src=images/application/application_edit.png class=zImgBtn  title='Edit' 
                    onclick=\"fillFieldKrj('" . $res['jenispekerjaan'] . "','" . $res['alokasibiaya'] . "','" . $res['beratmuatan'] . "','" . $res['jumlahrit'] . "','" . $res['keterangan'] . "','" . $res['biaya'] . "','" . $res['kmhmawal'] . "','" . $res['kmhmakhir'] . "','" . $res['satuan'] . "','" . $res['kodesegment'] . "','" . $res['namasegment'] . "','" . $res['kodedept'] . "','" . $res['operator'] . "','" . $res['premiopt'] . "','" . $res['helper'] . "','" . $res['helper2'] . "','" . $res['helper3'] . "','" . (isset($res['helper4']) ? $res['helper4'] : '') . "','" . $res['premihelp'] . "','" . $res['premihelp2'] . "','" . $res['premihelp3'] . "','" . $premi_premihelp4 . "','" . ((isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc']) && isset($rst[0]['upah'])) ? $rst[0]['upah'] : $upahnya) . "','" . $upahnyahelp . "','" . $upahnyahelp2 . "','" . $upahnyahelp3 . "','" . $upahnyahelp4 . "','" . $res['denda'] . "','" . isset($resx[0]['basis']) . "','" . $res['checklembur'] . "','" . $resx[0]['premilebihbasis'] . "','" . $res['premitambahanopt'] . "');\"></td>

                    <td align=center width=25px><img src=images/application/application_delete.png class=zImgBtn  title='Delete' onclick=\"delDataKrj('" . $res['notransaksi'] . "','" . $res['jenispekerjaan'] . "','" . $res['alokasibiaya'] . "','" . $res['kodesegment'] . "','" . $res['beratmuatan'] . "','" . $res['operator'] . "','" . $res['helper'] . "','" . $res['helper2'] . "','" . $res['helper3'] . "','" . (isset($res['helper4']) ? $res['helper4'] : '') . "','" . $kdkndraan[$res['notransaksi']] . "','" . $res['kmhmawal'] . "');\" >	
                    </td>
                    </tr>
                    ";
            }
            echo "<tr class=rowcontent style='background-color:#CCC;font-weight:bold;'>
                        <td align=center colspan=4>" . $_SESSION['lang']['total'] . "</td>
                        <td align=right>" . number_format($ttlrit, 2) . "</td>
                        <td align=right>" . number_format($ttlprestasi, 2) . "</td>
                        <td align=right colspan=3>" . number_format($ttlkmhm, 2) . "</td>
                        <td align=right></td>
                        <td align=right></td>
                        <td align=right>" . number_format($ttluphoprt, 2) . "</td>
                        <td align=right>" . number_format($ttlprmioprt, 2) . "</td>
                        <td align=right>" . number_format($ttlprmioprt_tambahan, 2) . "</td>
                        <td align=right>" . number_format($ttldenda, 2) . "</td>
                        <td align=right ></td>
                        <td align=right >" . number_format($ttluphhelp, 2) . "</td>
                        <td align=right >" . number_format($ttlprmihelp, 2) . "</td>
                        <td align=right></td>
                        <td align=right>" . number_format($ttluphhelp2, 2) . "</td>
                        <td align=right>" . number_format($ttlprmihelp2, 2) . "</td>
                        <td align=right " . $hiddenHelperExtraClass . "></td>
                        <td align=right " . $hiddenHelperExtraClass . ">" . number_format($ttluphhelp3, 2) . "</td>
                        <td align=right " . $hiddenHelperExtraClass . ">" . number_format($ttlprmihelp3, 2) . "</td>
                        <td align=right " . $hiddenHelperExtraClass . "></td>
                        <td align=right " . $hiddenHelperExtraClass . ">" . number_format($ttluphhelp4, 2) . "</td>
                        <td align=right " . $hiddenHelperExtraClass . ">" . number_format($ttlprmihelp4, 2) . "</td>
                        <td align=right colspan=3></td>
                    </tr>";
        } else {
            echo "<tr class=rowcontent><td colspan=28 align=center>" . $_SESSION['lang']['errdatanotexist'] . "</td></tr>";
        }
        break;
    case 'insert_header':
        #== Create No transaksi
        $thn = substr($tgl_kerja, 0, 4);
        $bln = substr($tgl_kerja, 4, 2);
        $periode = $thn . "-" . $bln;

        $notransaksi = $param['kodeorg'] . "/RUN/" . $thn . "/" . $bln . "/";
        $sql = selectQuery($dbname, "vhc_runht", "notransaksi", "notransaksi like '%" . $notransaksi . "%'", "notransaksi desc", "", "1");
        $hsl = fetchData($sql)[0];
        if (!isset($hsl['notransaksi'])) {
            $awal = 1;
        } else {
            $awal = substr($hsl['notransaksi'], -4, 4);
            $awal = intval($awal);

            $cekbln = substr($hsl['notransaksi'], -7, 2);
            $cekthn = substr($hsl['notransaksi'], -12, 4);
            if ($thn != $cekthn) {
                $awal = 1;
            } else {
                $awal++;
            }
        }
        $counter = addZero($awal, 4);

        #== Cek periode gajinya
        cekperiodegaji($param['kodeorg'], $thn . "-" . $bln);
        $notrans_new = $param['kodeorg'] . "/RUN/" . $thn . "/" . $bln . "/" . $counter;

        if ($notrans_new == '') {
            exit("Warningsystem :Notransaksi Tidak Boleh Kosong");
        }
        //ending create notransaksi

        #== mencegah input data dengan tanggal lebih kecil dari periode awal akuntansi
        if ($tgl_kerja < $_SESSION['org']['period']['start']) {
            echo "Warningsystem : Periode akutansi bulan " . numToMonth(intval($bln), 'I', 'long') . " sudah ditutup.";
            break;
        }

        #== Validasi EOD
        // validasiInput($param['kodeorg'],'','TRK',tanggalsystemn(tanggalnormal($tgl_kerja)),$exit='1');

        #== Cek Periode akuntansi
        $str = selectQuery($dbname, "setup_periodeakuntansi", "*", "periode='$periode' and kodeorg='{$param['kodeorg']}' and tutupbuku='1'");
        $numrows = count(fetchData($str));
        if ($numrows > 0) {
            exit("Warningsystem :Periode sudah tutup buku");
        }

        #== Cek apakah sudah kendaraan atau alat kerja dihari yang sama
        $str = selectQuery($dbname, 'vhc_runht', '*', "kodevhc='{$param['kodevhc']}' and tanggal='$tgl_kerja'");
        if (count(fetchdata($str)) > 0) {
            exit("Warningsystem : Kendaraan " . $param['kodevhc'] . " - " . getVhc($param['kodevhc'], 'detailvhc') . " pada tanggal " . tanggalnormal($tgl_kerja) . " sudah diinput pada notransaksi " . fetchData($str)[0]['notransaksi'] . "\nsilahkan cari di list data dan lakukan Edit !");
        }

        #== Cek notransaksi baru sudah ada belum
        $sql = selectQuery($dbname, 'vhc_runht', 'notransaksi', "notransaksi='$notrans_new'");
        $numrows = count(fetchData($sql));
        if ($numrows < 1) {
            // Cek apakah kodevhc sudah ada di tanggal > tanggal input
            $qCek = selectQuery($dbname, 'vhc_runht', 'max(tanggal) as tgl', "kodevhc = '" . $param['kodevhc'] . "' and tanggal > '" . $tgl_kerja . "'");
            $resCek = fetchData($qCek);
            if (!empty($resCek[0]['tgl'])) {
                /*	exit("Warningsystem: Kendaraan sudah ada transaksi di tanggal yang lebih besar."."\nTanggal transaksi terakhir ".tanggalnormal($resCek[0]['tgl']));*/
            }

            $createdtime = date('Y-m-d H:i:s');
            /* Insert Header*/
            $data = array(
                'notransaksi' => $notrans_new,
                'kodeorg' => $param['kodeorg'],
                'jenisvhc' => $param['jenisvhc'],
                'kodevhc' => $param['kodevhc'],
                'tanggal' => $tgl_kerja,
                'jenisbbm' => $param['jenisbbm'],
                'jlhbbm' => $param['jmlh_bbm'],
                'kontanan' => $param['kontanan'],
                'mandor' => $param['mandor'],
                'updateby' => $user_entry,
                'createdtime' => $createdtime
            );

            #PPP: wakar dan mandor pada header menjadi kehadiran (vhc_runhk), premi harian disimpan di header; unit lain tidak berubah
            $pppWM = traksiPPP($param['kodeorg']);
            $hkWM = array();
            if ($pppWM) {
                $errWM = validasiWakarMandorPPP($dbname, $param, $tgl_kerja, $notrans_new, $hkWM);
                if ($errWM != '') {
                    exit($errWM);
                }
                $data['wakar'] = $hkWM['wakar'];
                $data['premiwakar'] = $hkWM['premiwakar'];
                $data['premimandor'] = $hkWM['premimandor'];
            }

            try {
                $sql = insertQuery($dbname, 'vhc_runht', $data, array_keys($data));
                $owlPDO->exec($sql);
                if ($pppWM) {
                    try {
                        simpanHkWakarMandorPPP($dbname, $owlPDO, $notrans_new, $tgl_kerja, $hkWM);
                    } catch (PDOException $eWM) {
                        $owlPDO->exec("delete from " . $dbname . ".vhc_runht where notransaksi='" . $notrans_new . "'");
                        throw $eWM;
                    }
                }

                $optkode = makeOption($dbname, 'vhc_5master', 'kodevhc,kelompokvhc');
                $kelvhc = $optkode[$param['kodevhc']];
                $n = '';
                #== Ambil kegiatan traksi
                $optJnsKerja = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
                $sjnskrj = selectQuery($dbname, 'vhc_kegiatan', '*', "tipe='traksi' and LEFT(kodekegiatan, 3) != '111' and (kelompokvhc='" . $kelvhc . "' or kelompokvhc='GLOBAL') and " . sqlJenisKegiatanTraksi($param['kodevhc'], $param['jenisvhc']) . " AND status='1'", "noakun");
                $rjnskrj = fetchData($sjnskrj);
                $d = '';
                $optJnsKerja .= susunOptKegiatanTraksi($rjnskrj);
                #PPP genset: kegiatan hanya yang khusus jenis kendaraan genset; bila hanya satu, langsung menjadi satu-satunya pilihan
                if (kendaraanGensetPPP($param['kodevhc']) && count($rjnskrj) == 1) {
                    $optJnsKerja = susunOptKegiatanTraksi($rjnskrj);
                }

                // #== Ambil Operator
                // $optKary="<option value=''>".$_SESSION['lang']['pilihdata']."</option>";
                // $skary  ="SELECT DISTINCT (a.karyawanid),a.nama,b.nik,a.jabatan FROM $dbname.vhc_5operator a 
                // LEFT JOIN $dbname.datakaryawan b ON a.karyawanid=b.karyawanid 
                // WHERE a.aktif='1' AND a.vhc = '{$param['kodevhc']}' AND  ORDER BY a.jabatan ";
                // $rkary  =fetchData($skary);
                // foreach ($rkary as $v) {
                //     $optKary.="<option value=".$v['karyawanid'].">".$v['nama']."&nbsp; [".$arrJab[$v['jabatan']]."] &nbsp;[".$v['nik']."]</option>";
                // }

                ## Ambil operator
                $optKary = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
                $skary = "select distinct(a.karyawanid),a.nama,b.nik,a.jabatan from " . $dbname . ".vhc_5operator a left join " . $dbname . ".datakaryawan b on a.karyawanid=b.karyawanid where a.aktif='1' and a.vhc = '" . $param['kodevhc'] . "'and a.jabatan in ('0','2') and (tanggalkeluar = '0000-00-00' or tanggalkeluar>= '" . $tgl_kerja . "')  order by a.jabatan,a.nama";

                $res1 = $owlPDO->query($skary) or die(print " Gagal: " . PDOException::getMessage());
                $res1->setFetchMode(PDO::FETCH_ASSOC);
                $optKary .= susunOptKaryawanTraksi($res1->fetchAll());

                #PPP genset (jenis kendaraan di parameter TRGENSET): operator = semua karyawan aktif unit, hanya dicatat namanya
                if (gensetPPP($param['kodeorg'], $param['jenisvhc'])) {
                    $optKary = optOperatorGensetPPP($dbname, $param['kodeorg'], $tgl_kerja);
                }

                ## Ambil Helper
                $optKary_Helper = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
                $skary = "select distinct(a.karyawanid),a.nama,b.nik,a.jabatan from " . $dbname . ".vhc_5operator a left join " . $dbname . ".datakaryawan b on a.karyawanid=b.karyawanid where a.aktif='1' and a.vhc = '" . $param['kodevhc'] . "'and a.jabatan in ('1') and (tanggalkeluar = '0000-00-00' or tanggalkeluar>= '" . $tgl_kerja . "')  order by a.jabatan,a.nama";
                $res1 = $owlPDO->query($skary) or die(print " Gagal: " . PDOException::getMessage());
                $res1->setFetchMode(PDO::FETCH_ASSOC);
                $optKary_Helper .= susunOptKaryawanTraksi($res1->fetchAll());


                #== Ambil kmhmakhir dari kendaraan dipilih.
                $sKm = selectQuery($dbname, 'vhc_kmhmakhir_vw', 'kmhmakhir', "kodevhc='{$param['kodevhc']}'", '', true);

                echo fetchData($sKm)[0]['kmhmakhir'] . "####" . $notrans_new . "####" . $optJnsKerja . "####" . $optKary . "####" . $optKary_Helper;
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }
        } else {
            echo "Warningsystem : Nomor transaksi sudah ada !";
            exit();
        }
        break;
    case 'update_head':
        if (($tgl_kerja == '') || ($param['jmlh_bbm'] == '')) {
            echo "Warningsystem:Please Complete The Form";
            exit();
        }

        // Cek apakah kodevhc sudah ada di tanggal > tanggal input
        $qCek = selectQuery(
            $dbname,
            'vhc_runht',
            'max(tanggal) as tgl',
            "kodevhc = '" . $param['kodevhc'] . "' and tanggal > '" . $tgl_kerja . "'"
        );
        $resCek = fetchData($qCek);
        $editOnly = false;
        if (!empty($resCek[0]['tgl'])) $editOnly = true;

        @$jumlah = $param['kmhm_akhir'] - $param['kmhm_awal'];
        $sql = "update " . $dbname . ".vhc_runht set jenisvhc='" . $param['jenisvhc'] . "',kodevhc='" . $param['kodevhc'] . "',tanggal='" . $tgl_kerja . "',jenisbbm='" . $param['jenisbbm'] . "',jlhbbm='" . $param['jmlh_bbm'] . "' 
                    where notransaksi='" . $param['no_trans'] . "'";
        try {
            $owlPDO->exec($sql);

            $optkode = makeOption($dbname, 'vhc_5master', 'kodevhc,kelompokvhc');
            $kelvhc = $optkode[$param['kodevhc']];

            $sjnskrj = "select * from " . $dbname . ".vhc_kegiatan where
                        tipe ='traksi' and LEFT(kodekegiatan, 3) != '111' and (kelompokvhc='" . $kelvhc . "' or kelompokvhc='GLOBAL') 
                        and " . sqlJenisKegiatanTraksi($param['kodevhc'], $param['jenisvhc']) . " AND status='1' order by noakun asc";
            $optJnsKerja = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
            $res = $owlPDO->query($sjnskrj) or die(print " Gagal: " . PDOException::getMessage());
            $res->setFetchMode(PDO::FETCH_ASSOC);
            $d = '';
            $rowsKeg = $res->fetchAll();
            $optJnsKerja .= susunOptKegiatanTraksi($rowsKeg);
            #PPP genset: kegiatan hanya yang khusus jenis kendaraan genset; bila hanya satu, langsung menjadi satu-satunya pilihan
            if (kendaraanGensetPPP($param['kodevhc']) && count($rowsKeg) == 1) {
                $optJnsKerja = susunOptKegiatanTraksi($rowsKeg);
            }


            $sKm = "select distinct kmhmakhir from " . $dbname . ".vhc_kmhmakhir_vw where kodevhc='" . $param['kodevhc'] . "'";
            $res = $owlPDO->query($sKm) or die(print " Gagal: " . PDOException::getMessage());
            $res->setFetchMode(PDO::FETCH_ASSOC);
            $rKm = $res->fetch();
            if ($editOnly) {
                $nol = 0;
                echo $nol . "####" . $optJnsKerja;
            } else {
                echo $rKm['kmhmakhir'] . "####" . $optJnsKerja;
            }
        } catch (PDOException $e) {
            print " Gagal  !: " . $e->getMessage() . "\n";
            die();
        }
        break;
    case 'deleteHead':
        $sdel = "delete from " . $dbname . ".vhc_runht where notransaksi='" . $param['no_trans'] . "'"; //echo "Warningsystem:".$sdel;
        try {
            $owlPDO->exec($sdel);
            $sdel2 = "delete from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "'";
            try {
                $owlPDO->exec($sdel2);
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }
            $sdel3 = "delete from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "'";
            try {
                $owlPDO->exec($sdel3);
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }
            updateKmHm($optKdVhc[$param['no_trans']]);
        } catch (PDOException $e) {
            print " Gagal  !: " . $e->getMessage() . "\n";
            die();
        }
        break;
    case 'insert_pekerjaan':
        #= cek headernya sudah ada belum
        $qHead = selectQuery($dbname, 'vhc_runht', '*', "notransaksi = '" . $param['no_trans'] . "'");
        $rCekHt = fetchData($qHead);
        if (count($rCekHt) < 1) {
            echo "Warningsystem: Header harus diinput terlebih dahulu.";
            exit();
        }

        #= perhitungan jumlah kmhm
        $jumlah = $param['kmhm_akhir'] - $param['kmhm_awal'];

        #PPP genset: rit dan prestasi tidak perlu diisi (prestasi = jumlah hm); upah/premi hanya untuk operator tanpa setup khusus genset
        if (gensetPPP($rCekHt[0]['kodeorg'], $rCekHt[0]['jenisvhc'])) {
            $jumlah = jumlahJamGensetPPP($param['kmhm_awal'], $param['kmhm_akhir']);
            if ($param['jmlh_rit'] == '' || $param['jmlh_rit'] == '0') {
                $param['jmlh_rit'] = 1;
            }
            if ($param['brt_muatan'] == '' || $param['brt_muatan'] == '0') {
                $param['brt_muatan'] = ($jumlah > 0) ? $jumlah : '';
            }
            batasiUpahPremiGensetPPP($param);
        }

        #= ambil tipe kode unit
        $dTip = makeOption($dbname, 'organisasi', 'kodeorganisasi,tipe', "kodeorganisasi='" . $param['lokasi_kerja'] . "'");

        #= ambil Jenis kegiatan
        $sAlokasi = "select count(b.kelompok) as countkelompok from " . $dbname . ".vhc_kegiatan a 
                        left join " . $dbname . ".setup_kegiatan b on a.noakun = b.noakun and b.kelompok in ('BBT', 'PNN', 'LC', 'TBM', 'TM') 
                        where a.kodekegiatan='" . $param['jns_kerja'] . "'";
        $rAlokasi = fetchData($sAlokasi)[0];

        if ($param['no_trans'] == '') {
            echo "Warningsystem: Notransksi tidak boleh kosong";
            exit();
        }
        if ($param['jns_kerja'] == '') {
            echo "Warningsystem: Jenis pekerjaan harus dipilih";
            exit();
        }
        if ($param['lokasi_kerja'] == '') {
            echo "Warningsystem: Lokasi harus dipilih";
            exit();
        }
        if ($rAlokasi['countkelompok'] != 0) {
            if ($param['blok'] == '') {
                echo "Warningsystem : Blok harus dipilih.";
                exit();
            }
        }
        if ($param['jmlh_rit'] == '' || $param['jmlh_rit'] == '0') {
            echo "Warningsystem: Jumlah rit harus diisi";
            exit();
        }
        if ($param['brt_muatan'] == '' || $param['brt_muatan'] == '0') {
            echo "Warningsystem: Prestasi harus diisi";
            exit();
        }
        if (!gensetPPP($rCekHt[0]['kodeorg'], $rCekHt[0]['jenisvhc']) && $param['kmhm_awal'] >= $param['kmhm_akhir']) {
            echo "Warningsystem:" . $_SESSION['lang']['vhc_kmhm_awal'] . " harus lebih kecil dari " . $_SESSION['lang']['vhc_kmhm_akhir'] . "";
            exit();
        }

        #PPP genset: jam awal dan jam akhir berupa jam dinding, tidak boleh bertumpuk dengan detail lain di transaksi yang sama
        if (gensetPPP($rCekHt[0]['kodeorg'], $rCekHt[0]['jenisvhc'])) {
            $errJam = cekJamGensetPPP($dbname, $param['no_trans'], $param['kmhm_awal'], $param['kmhm_akhir'], '');
            if ($errJam != '') {
                exit($errJam);
            }
            if (!kegiatanGensetPPPSah($dbname, $param['jns_kerja'], $rCekHt[0]['jenisvhc'])) {
                exit("Warningsystem: Kegiatan untuk genset harus kegiatan khusus genset (Pemakaian Genset).");
            }
        }

        if ($param['blok'] != '') {
            if ($dTip[$param['lokasi_kerja']] == 'KEBUN') {
                if (strlen($param['blok']) < 9) {
                    exit("Warningsystem: Blok diperlukan");
                }
            }
            $param['lokasi_kerja'] = $param['blok'];
        }

        if ($param['biaya'] == '') {
            $biaya = 0;
        }

        #= Cek nilai umr
        $str = selectQuery($dbname, 'sdm_5gajipokok', '*', "karyawanid='" . $param['kode_karyawan'] . "' and tahun='" . substr(tanggaldb($param['tglpekerjaan']), 0, 7) . "' and idkomponen='1'");
        $bar = fetchdata($str)[0];
        $gajipokok = upahHarianDariGapok($param['kode_karyawan'], substr(tanggaldb($param['tglpekerjaan']), 0, 7), $bar['jumlah']);

        if ($param['uphOprt'] > $gajipokok) {
            if ($rCekHt[0]['kontanan'] != 'KONTAN') {
                exit("Warningsystem: Nilah upah lebih besar dari nilai UMR / Hari, maksimal nilai upah = Rp. " . $gajipokok . "");
            }
        }

        #= cek sudah ada data detail yang sama belum
        $sql = selectQuery($dbname, 'vhc_rundt', '*', "notransaksi='" . $param['no_trans'] . "' and jenispekerjaan='" . $param['jns_kerja'] . "' and alokasibiaya='" . $param['blok'] . "' and kmhmawal='" . $param['kmhm_awal'] . "' and operator='{$param['kode_karyawan']}'");
        $hsl = fetchdata($sql);
        if (count($hsl) > 0) {
            exit("Warningsystem : Data dengan Notransaksi = " . $param['no_trans'] . " dan Jenis pekerjaan = " . $param['jns_kerja'] . " dan Blok = " . $param['blok'] . " dan KMHM Awal = " . $param['kmhm_awal'] . "  dan operator = {$param['kode_karyawan']} sudah tersedia ");
            die();
            echo "salah";
        } else { // jika data detail belum ada
            $arrKary = array_filter([$param['kode_karyawan'], $param['kode_helper'], $param['kode_helper2'], $param['kode_helper3'], $param['kode_helper4']]);
            $errWM = cekWakarDetailPPP($dbname, $rKode, $param['kode_helper2'], $param['no_trans']);
            if ($errWM != '') {
                exit($errWM);
            }
            $errWM = cekOperatorBukanWakarMandorPPP($dbname, $param['no_trans'], $arrKary);
            if ($errWM != '') {
                exit($errWM);
            }
            if (count($arrKary) != count(array_unique($arrKary))) { //validasi hanya 1 jabatan di 1 hari
                exit("Warningsystem : Operator dan Helper tidak boleh sama dalam hari yang sama!.");
            } else {
                $select = selectQuery($dbname, 'vhc_rundt', '*', "notransaksi='" . $param['no_trans'] . "' and jenispekerjaan='" . $param['jns_kerja'] . "' and alokasibiaya='" . $param['lokasi_kerja'] . "' and beratmuatan='" . $param['brt_muatan'] . "' and kmhmawal='" . $param['kmhm_awal'] . "' and operator='{$param['kode_karyawan']}'");
                $hasil  = fetchdata($select);
                if (count($hasil) > 0) { //kalau udah ada
                    exit("Warningsystem : Data sudah tersedia dengan rincian :\nnotransaksi =" . $param['no_trans'] . "\nJenis Pekerjaan =" . $nmpek[$param['jns_kerja']] . "\nAlokasi Biaya / Blok =" . getNamaOrg($param['lokasi_kerja']) . "\nBerat muatan =" . number_format($param['brt_muatan']) . "\nKmHm Awal =" . $param['kmhm_awal']);
                } else { // eksekusi kalo belum ada
                    $data = array(
                        'notransaksi'   => $param['no_trans'],
                        'jenispekerjaan' => $param['jns_kerja'],
                        'alokasibiaya'  => $param['lokasi_kerja'],
                        'beratmuatan'   => $param['brt_muatan'],
                        'jumlahrit'     => $param['jmlh_rit'],
                        'keterangan'    => $param['ket'],
                        'biaya'         => $biaya,
                        'kmhmawal'      => $param['kmhm_awal'],
                        'kmhmakhir'     => $param['kmhm_akhir'],
                        'jumlah'        => $jumlah,
                        'satuan'        => $param['stn'],
                        'kodesegment'   => $param['kodesegment'],
                        'operator'      => $param['kode_karyawan'],
                        'helper'        => $param['kode_helper'],
                        'helper2'       => (wakarSlotPPP($rKode) ? '' : $param['kode_helper2']),
                        'helper3'       => $param['kode_helper3'],
                        'helper4'       => $param['kode_helper4'],
                        'denda'         => $param['pnltyOprt'],
                        'checklembur'   => $param['checklembur']
                    );

                    if (wakarSlotPPP($rKode)) {
                        #PPP: slot Helper 2 adalah Wakar, disimpan di kolom wakar
                        $data['wakar'] = ($param['kode_helper2'] != '' && ctype_digit((string)$param['kode_helper2'])) ? (int)$param['kode_helper2'] : 0;
                    }
                    $sins = insertQuery($dbname, 'vhc_rundt', $data, array_keys($data));
                    try {
                        $owlPDO->exec($sins);
                        updateKmHm($optKdVhc[$param['no_trans']]);
                        $sKm = selectQuery($dbname, 'vhc_kmhmakhir_vw', 'kmhmakhir', "kodevhc='" . $optKdVhc[$param['no_trans']] . "'", '', true);
                        $rKm = fetchData($sKm)[0];
                        echo intval($rKm['kmhmakhir']);
                    } catch (PDOException $e) {
                        print " Gagal  !: " . $e->getMessage() . "\n";
                        die();
                    }
                }
            }
        }
        break;
    case 'update_kerja':
        $sAlokasi = "select count(b.kelompok) as countkelompok from " . $dbname . ".vhc_kegiatan a 
                                    left join " . $dbname . ".setup_kegiatan b 
                                    on a.noakun = b.noakun and b.kelompok in ('BBT', 'PNN', 'TB', 'TBM', 'TM') 
                                    where a.kodekegiatan='" . $param['jns_kerja'] . "'";
        $res = $owlPDO->query($sAlokasi) or die(print " Gagal: " . PDOException::getMessage());
        $res->setFetchMode(PDO::FETCH_ASSOC);
        $rAlokasi = $res->fetch();

        #PPP genset: rit dan prestasi tidak perlu diisi (prestasi = jumlah hm); upah/premi hanya untuk operator tanpa setup khusus genset
        if (isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc'])) {
            if ($param['jmlh_rit'] == '' || $param['jmlh_rit'] == '0') {
                $param['jmlh_rit'] = 1;
            }
            if ($param['brt_muatan'] == '' || $param['brt_muatan'] == '0') {
                $param['brt_muatan'] = ($param['kmhm_akhir'] != $param['kmhm_awal']) ? jumlahJamGensetPPP($param['kmhm_awal'], $param['kmhm_akhir']) : '';
            }
            batasiUpahPremiGensetPPP($param);
        }

        if (($param['brt_muatan'] == '') || ($param['jmlh_rit'] == '')) {
            echo "Warningsystem: Harap lengkapi form inputan !";
            exit();
        }

        if ($rAlokasi['countkelompok'] != 0) {
            if ($param['blok'] == '') {
                echo "Warningsystem : Blok harus dipilih.";
                exit();
            }
        }

        if ($param['blok'] != '') {
            $param['lokasi_kerja'] = $param['blok'];
            $where .= " and alokasibiaya='" . $param['lokasi_kerja'] . "'";
        } else {
            if ($param['old_lokkerja'] != $param['lokasi_kerja']) {
                $where .= " and alokasibiaya='" . $param['old_lokkerja'] . "'";
            } else {
                $where .= " and alokasibiaya='" . $param['lokasi_kerja'] . "'";
            }
        }
        if ($param['old_jnskerja'] != '') {
            if ($param['jns_kerja'] != $param['old_jnskerja']) {
                $where .= "  and jenispekerjaan='" . $param['old_jnskerja'] . "'";
            } else {
                $where .= "  and jenispekerjaan='" . $param['jns_kerja'] . "'";
            }
        }
        // $sql ="select * from ".$dbname.".vhc_rundt where notransaksi='".$param['no_trans']."' and jenispekerjaan='".$param['jns_kerja']."' and alokasibiaya='".$param['lokasi_kerja']."' ";
        // $res = fetchData($sql);
        // $brtdidt = [];
        // foreach ($res as $val) {
        //     array_push($brtdidt,$val['beratmuatan']);
        // }
        // if(in_array($param['brt_muatan'],$brtdidt)){
        //     exit("Warningsystem : Berat muatan = ".number_format($param['brt_muatan'])." sudah tersedia di notransaksi = ".$param['no_trans'].", Jenis pekerjaan ".$nmpek[$param['jns_kerja']].", alokasi biaya = ".$param['lokasi_kerja']." ");
        // }

        // if($param['oldbrt_muatan']!=''){
        //     $where.="  and beratmuatan='".$param['oldbrt_muatan']."'";		
        // }

        if (!empty($param['kodesegment'])) {
            $where .= "  and kodesegment='" . $param['oldSegment'] . "'";
        }
        if (!(isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc'])) && $param['kmhm_awal'] >= $param['kmhm_akhir']) {
            echo "Warningsystem: " . $_SESSION['lang']['vhc_kmhm_awal'] . " harus lebih kecil dari " . $_SESSION['lang']['vhc_kmhm_akhir'] . "";
            exit();
        }

        #PPP genset: jam awal dan jam akhir berupa jam dinding, tidak boleh bertumpuk dengan detail lain di transaksi yang sama
        if (isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc'])) {
            $errJam = cekJamGensetPPP($dbname, $param['no_trans'], $param['kmhm_awal'], $param['kmhm_akhir'], $where);
            if ($errJam != '') {
                exit($errJam);
            }
            if (!kegiatanGensetPPPSah($dbname, $param['jns_kerja'], $rKode['jenisvhc'])) {
                exit("Warningsystem: Kegiatan untuk genset harus kegiatan khusus genset (Pemakaian Genset).");
            }
        }

        if ($param['jns_kerja'] == '') {
            echo "Warningsystem: Jenis pekerjaan harus dipilih";
            exit();
        }
        if ($param['lokasi_kerja'] == '') {
            echo "Warningsystem: Lokasi harus dipilih";
            exit();
        }

        // Get Prev Data
        $qData  = selectQuery($dbname, 'vhc_rundt', '*', "notransaksi='" . $param['no_trans'] . "' " . $where);
        $resData = fetchData($qData);

        // All Detail in Transaksi
        $qKm    = selectQuery($dbname, 'vhc_rundt', 'max(kmhmakhir) as kmakhir', "notransaksi='" . $param['no_trans'] . "'");
        $resKm  = fetchData($qKm);
        // if($resKm[0]['kmakhir']>$resData[0]['kmhmakhir'] and $param['kmhm_akhir']!=$resData[0]['kmhmakhir']) {
        // if($param['jenisvhc'] != 'CM' || $param['jenisvhc'] != 'FT' || $param['jenisvhc'] != 'TB'){
        // exit("Warningsystem: Transaksi yang bukan terakhir tidak boleh diubah KM / HM Akhir");
        // }
        // }

        // Get Header
        $qHead  = selectQuery($dbname, 'vhc_runht', 'tanggal,kodevhc', "notransaksi = '" . $param['no_trans'] . "'");
        $resHead = fetchData($qHead);
        if (empty($resHead)) exit("Warningsystem: Data Header tidak ada");
        $resHead = $resHead[0];

        // Cek apakah kodevhc sudah ada di tanggal > tanggal input
        $qCek   = selectQuery($dbname, 'vhc_runht', 'max(tanggal) as tgl', "kodevhc = '" . $resHead['kodevhc'] . "' and tanggal > '" . $resHead['tanggal'] . "'");
        $resCek = fetchData($qCek);
        if (!empty($resCek[0]['tgl']) and $param['kmhm_akhir'] != $resData[0]['kmhmakhir']) {
            /*exit("Warningsystem: Kendaraan sudah ada transaksi di tanggal yang lebih besar."."\nPerubahan KM / HM Akhir tidak bisa dilakukan");*/
        }

        $jumlah = $param['kmhm_akhir'] - $param['kmhm_awal'];
        if (isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc'])) {
            $jumlah = jumlahJamGensetPPP($param['kmhm_awal'], $param['kmhm_akhir']);
        }

        $arrKary = array_filter([$param['kode_karyawan'], $param['kode_helper'], $param['kode_helper2'], $param['kode_helper3'], $param['kode_helper4']]);
        $errWM = cekWakarDetailPPP($dbname, $rKode, $param['kode_helper2'], $param['no_trans']);
        if ($errWM != '') {
            exit($errWM);
        }
        $errWM = cekOperatorBukanWakarMandorPPP($dbname, $param['no_trans'], $arrKary);
        if ($errWM != '') {
            exit($errWM);
        }
        if (count($arrKary) != count(array_unique($arrKary))) {
            exit("Warningsystem : Operator dan Helper tidak boleh orang yang sama!");
        }

        $h2Simpan = $param['kode_helper2'];
        $wakarSql = '';
        if (wakarSlotPPP($rKode)) {
            #PPP: slot Helper 2 adalah Wakar, disimpan di kolom wakar (helper2 dikosongkan)
            $wakarSql = ",wakar='" . (($param['kode_helper2'] != '' && ctype_digit((string)$param['kode_helper2'])) ? (int)$param['kode_helper2'] : 0) . "'";
            $h2Simpan = '';
        }
        $sup = "update " . $dbname . ".vhc_rundt set beratmuatan='" . $param['brt_muatan'] . "',jumlahrit='" . $param['jmlh_rit'] . "',keterangan='" . $param['ket'] . "',biaya='" . $param['biaya'] . "',kmhmakhir='" . $param['kmhm_akhir'] . "',jumlah='" . $jumlah . "',satuan='" . $param['stn'] . "',kodesegment='" . $param['kodesegment'] . "',denda='" . $param['pnltyOprt'] . "',operator='" . $param['kode_karyawan'] . "',helper='" . $param['kode_helper'] . "',helper2='" . $h2Simpan . "'" . $wakarSql . ",helper3='" . $param['kode_helper3'] . "',helper4='" . $param['kode_helper4'] . "',checklembur='" . $param['checklembur'] . "' where notransaksi='" . $param['no_trans'] . "' " . $where . " and kmhmawal='" . $param['kmhm_awal'] . "'";
        try {
            $owlPDO->exec($sup);
            $sKm = "select distinct kmhmakhir from " . $dbname . ".vhc_kmhmakhir_vw where kodevhc='" . $optKdVhc[$param['no_trans']] . "'";
            $res = $owlPDO->query($sKm) or die(print " Gagal: " . PDOException::getMessage());
            $res->setFetchMode(PDO::FETCH_ASSOC);
            $rKm = $res->fetch();
            updateKmHm($optKdVhc[$param['no_trans']]);
            echo intval($rKm['kmhmakhir']);
        } catch (PDOException $e) {
            print " Gagal  !: " . $e->getMessage() . "\n";
            die();
        }
        break;
    case 'deleteKrj':
        $delKrj = deleteQuery(
            $dbname,
            'vhc_rundt',
            "notransaksi='" . $param['no_trans'] . "' and 
                        jenispekerjaan='" . $param['jns_kerja'] . "' and 
                        alokasibiaya='" . $param['blok'] . "' and 
                        kmhmawal='" . $param['kmhm_awal'] . "' and 
                        kodesegment='" . $param['kodesegment'] . "' and 
                        beratmuatan='" . $param['brt_muatan'] . "'"
        );
        try {
            $owlPDO->exec($delKrj);
            $prmiOprt   = 0;
            $prmiHelp   = 0;
            $prmiHelp2  = 0;
            $prmiHelp3  = 0;

            // $whrt = "";

            // if($param['blok']!=''){
            //     $whrt = " and alokasibiaya='".$param['blok']."'";
            // }else{
            //     $whrt = " and alokasibiaya='".substr($param['Blok'],0,4)."' ";
            // }

            #= update premi di vhcrundt
            // $sup_op="update ".$dbname.".vhc_rundt set premiopt='".@$prmiOprt."' where notransaksi='".$param['no_trans']."' and jenispekerjaan='".$param['jns_kerja']."' and operator='".$param['kode_karyawan']."' ".$whrt."";
            // try{$owlPDO->exec($sup_op); echo"";}catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }

            // $sup_op1="update ".$dbname.".vhc_rundt set premihelp='".@$prmiHelp."' where notransaksi='".$param['no_trans']."' and jenispekerjaan='".$param['jns_kerja']."' and helper='".$param['kode_helper']."' ".$whrt."";
            // try{$owlPDO->exec($sup_op1); echo"";}catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }

            // $sup_op2="update ".$dbname.".vhc_rundt set premihelp2='".@$prmiHelp2."' where notransaksi='".$param['no_trans']."' and jenispekerjaan='".$param['jns_kerja']."' and helper2='".$param['kode_helper2']."' ".$whrt."";
            // try{$owlPDO->exec($sup_op2); echo"";}catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }

            // $sup_op3="update ".$dbname.".vhc_rundt set premihelp3='".@$prmiHelp3."' where notransaksi='".$param['no_trans']."' and jenispekerjaan='".$param['jns_kerja']."' and helper3='".$param['kode_helper3']."' ".$whrt."";
            // try{$owlPDO->exec($sup_op3); echo"";}catch (PDOException $e) {print " Gagal  !: " . $e->getMessage() . "\n"; die(); }

            #= update premi dan denda karyawan di vhc_runhk via syncVhcRunHk
            $karyListDelete = array_filter(array(
                isset($param['kode_karyawan']) ? trim($param['kode_karyawan']) : '',
                isset($param['kode_helper']) ? trim($param['kode_helper']) : '',
                isset($param['kode_helper2']) ? trim($param['kode_helper2']) : '',
                isset($param['kode_helper3']) ? trim($param['kode_helper3']) : '',
                isset($param['kode_helper4']) ? trim($param['kode_helper4']) : ''
            ));

            $processedKaryDelete = array();
            foreach ($karyListDelete as $kId) {
                if ($kId != '' && !isset($processedKaryDelete[$kId])) {
                    syncVhcRunHk($dbname, $owlPDO, $param['no_trans'], $kId);
                    $processedKaryDelete[$kId] = true;
                }
            }

            updateKmHm($optKdVhc[$param['no_trans']]);
        } catch (PDOException $e) {
            print " Gagal  !: " . $e->getMessage() . "\n";
            die();
        }

        break;
    case 'load_data_opt':
        $arrPos = array("Operator", "Helper", "Driver", "Wakar", "Mandor"); #PPP: posisi 3 = Wakar, 4 = Mandor
        $sql = "select * from " . $dbname . ".vhc_runhk where substring(notransaksi,1,4)='" . $rKode['kodeorg'] . "' and notransaksi='" . $param['no_trans'] . "' order by notransaksi desc"; //echo "Warningsystem:".$sql;
        $res3 = $owlPDO->query($sql) or die(print " Gagal: " . PDOException::getMessage());
        $res3->setFetchMode(PDO::FETCH_ASSOC);
        while ($res = $res3->fetch()) {
            $skry = "select `namakaryawan` from " . $dbname . ".datakaryawan where karyawanid='" . $res['idkaryawan'] . "'";
            $res4 = $owlPDO->query($skry) or die(print " Gagal: " . PDOException::getMessage());
            $res4->setFetchMode(PDO::FETCH_ASSOC);
            $rkry = $res4->fetch();
            $no += 1;
            echo "
                <tr class=rowcontent>
                <td align=center>" . $no . "</td>
                <td align=center>" . $res['notransaksi'] . "</td>
                <td>" . $rkry['namakaryawan'] . "</td>
                <td>" . $arrPos[$res['posisi']] . "</td>
                <td align=right>" . number_format($res['upah'], 2) . "</td>
                <td align=right>" . number_format($res['premi'], 2) . "</td>
                <td align=right>" . number_format($res['penalty'], 2) . "</td>
                <td>" . $res['keterangan'] . "</td>
                <td align=center>
                <img src=images/application/application_delete.png class=zImgBtn  title='Delete' onclick=\"delData('" . $res['notransaksi'] . "','" . $res['idkaryawan'] . "');\" >	
                </td>
                </tr>
                ";
        }
        break;
    case 'insert_operator':
        #PPP genset: operator khusus genset (punya Setup Komponen Tetap pendapatan aktif) hanya dicatat namanya; operator lain boleh diisi upah dan premi
        if (isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc'])) {
            batasiUpahPremiGensetPPP($param);
        }
        #= Cek periode gajinya dulu
        $sPeriode   = selectQuery($dbname, 'sdm_5periodegaji', 'periode', "kodeorg='" . substr($rKode['kodeorg'], 0, 4) . "' and periode='" . substr($tgl_kerja, 0, 4) . "-" . substr($tgl_kerja, 4, 2) . "'");
        $rPeriode   = fetchData($sPeriode)[0];
        if ($rPeriode['periode'] == '') {
            echo "Warningsystem: Tanggal transaksi diluar periode atau Periode gaji belum ada.";
            exit();
        }

        #= Cek apakah sudah bekerja di BKM
        // $jlhpjbtbkm =0;
        // if($param['kode_karyawan'] != ''){
        //     $str        =selectQuery($dbname,'kebun_aktifitas','count(*) as jumlah,notransaksi,nobkm',"(nikmandor='".$param['kode_karyawan']."' or nikmandor1='".$param['kode_karyawan']."' or nikasisten='".$param['kode_karyawan']."' or keranimuat='".$param['kode_karyawan']."') and  tanggal='".$tgl_kerja."'");
        //     $bar        =fetchData($str)[0];
        //     $jlhpjbtbkm =$bar['jumlah'];
        //     $notransbkm =$bar['notransaksi'];
        //     $nobkm      =$bar['nobkm'];
        //     if($jlhpjbtbkm>0){
        //         // exit("Warningsystem: Karyawan ditanggal ".tanggalnormal($tgl_kerja)."  sudah terdaftar absensi supervisi di BKM di nomor ".$notransbkm." / ".$nobkm." ");
        //     }
        // }

        #validasi maksimal HK BHL
        cekmaxnilaihk($param['kode_karyawan'], tanggalsystemn(isset($param['tglpekerjaan'])), '1', '0', 'new', $exit = '0');

        #query pengecekan apakah FP aktif / tidak
        $str = "select * from " . $dbname . ".sdm_5aktivasifp where kodeorg='" . substr($rKode['kodeorg'], 0, 4) . "' and tanggal<='" . tanggalsystemn($param['tglpekerjaan']) . "'";
        $res = fetchData($str);

        $statusfp    = $res[0]['status']; //1 aktif,0 tidak
        $tipevalidasi = $res[0]['tipevalidasi'];
        $detailexp   = explode(",", $res[0]['detailvalidasi']);
        foreach ($detailexp as $vald) {
            $detval[$vald] = $vald;
        }

        $arrUpload = array();
        if ($statusfp == 1) {
            $arrUpload[]['nik'] = $param['kode_karyawan'];
            // validasifp($tipevalidasi,$detval,'TRK',$arrUpload,tanggalsystemn($param['tglpekerjaan']),'1');
        }

        #= Cek absensi umum
        $str        = selectQuery($dbname, 'sdm_absensidt', '*', "karyawanid='" . $param['kode_karyawan'] . "' and tanggal='" . $tgl_kerja . "'");
        $rAbs       = fetchData($str);
        #cek absensi umum hanya berlaku untuk PT PPP (Palma); unit PT lain tidak diubah (sebelumnya pemeriksaan ini memang tidak pernah terpicu)
        $jumabs     = (isset($rAbs[0]['umr']) && isset($rKode['kodeorg']) && getindukPT($rKode['kodeorg']) == 'PPP') ? $rAbs[0]['umr'] : 0;

        if ($jumabs > 0 && $param['uphOprt'] > 0) {
            exit("Warningsystem: Karyawan ditanggal " . tanggalnormal($tgl_kerja) . "  sudah terdaftar di absensi umum, silahkan dihapus dahulu absensi umumnya");
        }

        #= Cek di BKM
        $str        = selectQuery($dbname, 'kebun_kehadiran_vw', 'notransaksi, sum(jhk) as jhk, sum(umr) as umr', "karyawanid='" . $param['kode_karyawan'] . "' and tanggal='" . $tgl_kerja . "'");
        $bar        = fetchdata($str)[0];
        $jmlhkbkm   = $bar['jhk'];
        $jmlumrbkm  = $bar['umr'];
        $notransbkm = $bar['notransaksi'];

        if (($jmlhkbkm > 0 || $jmlumrbkm > 0) && $param['uphOprt'] > 0) {
            exit("Warningsystem: Karyawan sudah terdaftar pada Keg BKM dengan no transaksi " . $notransbkm . "");
        }

        #= Cek di panen BKM
        $str        = selectQuery($dbname, 'kebun_prestasi_vw', 'count(*) as kegpanen, notransaksi', "karyawanid='" . $param['kode_karyawan'] . "' and tanggal='" . $tgl_kerja . "'");
        $bar        = fetchdata($str)[0];
        $jmlhkkegpnn = $bar['kegpanen'];
        $notrkegpnn = $bar['notransaksi'];
        if ($jmlhkkegpnn > 0 && $param['uphOprt'] > 0) {
            exit("Warningsystem: Karyawan sudah terdaftar pada Keg Panen dengan no transaksi " . $notrkegpnn . "");
        }

        #- Cek di supervisi BKM
        $str        = selectQuery($dbname, 'kebun_aktifitas', 'notransaksi', "tanggal='" . $tgl_kerja . "' and (nikmandor='" . $param['kode_karyawan'] . "' or nikmandor1='" . $param['kode_karyawan'] . "' or keranimuat='" . $param['kode_karyawan'] . "')");
        $res        = fetchdata($str);
        if (count($res) > 0 and $param['uphOprt'] > 0) {
            exit("Warningsystem: Karyawan sudah terdaftar pada header BKM dengan nomor : " . $res[0]['notransaksi'] . "");
        }

        #cek jika hari itu sudah ada upah dihari itu
        // $str        = selectQuery($dbname,'vhc_runhk_vw','count(*) as jumkar, notransaksi, premi',"idkaryawan='".$param['kode_karyawan']."' and tanggal='".$tgl_kerja."'");
        // $bar        =fetchdata($str)[0];
        // $jumtrans   =$bar['jumkar'];
        // $notr       =$bar['notransaksi'];
        // $premihk    =$bar['premi'];

        // $day        = date('D', strtotime($tgl_kerja));
        // if($day=='Sun')$libur=true; else $libur=false;

        // kamus hari libur
        // $strorg=selectQuery($dbname,'sdm_5harilibur','keterangan',"tanggal = '".$tgl_kerja."' and (kebun='GLOBAL' or kebun='".substr($param['no_trans'],0,4)."')");
        // $resorg=fetchData($strorg);
        // foreach ($resorg as $roworg) {
        //     if($roworg['keterangan']=='libur')$libur=true;
        //     if($roworg['keterangan']=='cuti bersama')$libur=true;
        //     if($roworg['keterangan']=='masuk')$libur=false;
        // }

        // if($libur==true and $param['uphOprt']>0){
        // exit("Warningsystem:Jika Hari libur/minggu maka nilai upah harus 0, upah ditambahkan ke premi");
        // }

        #PPP genset: upah yang diketik tidak boleh membuat total upah karyawan hari itu (semua transaksi traksi) melebihi 1 HK
        if (isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc']) && (float)$param['uphOprt'] > 0 && preg_match('/^[0-9]{1,10}$/', (string)$param['kode_karyawan'])) {
            $tglCekHk = tanggalDbWakarPPP($tgl_kerja);
            $rGp = fetchData("select jumlah from " . $dbname . ".sdm_5gajipokok where karyawanid='" . $param['kode_karyawan'] . "' and tahun='" . substr($tglCekHk, 0, 7) . "' and idkomponen='1'");
            $gajiHarian = isset($rGp[0]['jumlah']) ? round(upahHarianDariGapok($param['kode_karyawan'], substr($tglCekHk, 0, 7), $rGp[0]['jumlah']), 0) : 0;
            if ($gajiHarian <= 0) {
                exit("Warningsystem: Gaji pokok karyawan periode " . substr($tglCekHk, 0, 7) . " belum ada, upah tidak bisa diisi.");
            }
            $rSudah = fetchData("select coalesce(sum(upah),0) as u from " . $dbname . ".vhc_runhk where idkaryawan='" . $param['kode_karyawan'] . "' and tanggal='" . $tglCekHk . "' and notransaksi<>'" . addslashes($param['no_trans']) . "'");
            $sudahUpah = isset($rSudah[0]['u']) ? (float)$rSudah[0]['u'] : 0;
            if ($sudahUpah + (float)$param['uphOprt'] > $gajiHarian + 1) {
                exit("Warningsystem: Upah karyawan tanggal " . tanggalnormal($tglCekHk) . " melebihi 1 HK (1 HK = Rp " . number_format($gajiHarian, 0) . ", sudah terpakai Rp " . number_format($sudahUpah, 0) . " di transaksi traksi lain). Isi upah lebih kecil atau cukup isi premi.");
            }
        }

        #======================= cek premi apakah lebih besar dari perhitungan ==================
        $param = $_POST;



        #======================= cek premi apakah lebih besar dari perhitungan ==================
        #= rekalkulasi upah dan premi
        $whrt       = "";
        $qry        = selectQuery($dbname, 'vhc_rundt', '*', "notransaksi='" . $param['no_trans'] . "' and jenispekerjaan='" . $param['jns_kerja'] . "' and operator='" . $param['kode_karyawan'] . "'");
        $hsl        = fetchData($qry);

        $prmiOprt   = $param['prmiOprt'];
        $prmiOprtTambahan   = $param['prmiOprtTambahan'];
        $prmiHelp   = $param['prmiHelp'];
        $prmiHelp2  = $param['prmiHelp2'];
        $prmiHelp3  = isset($param['prmiHelp3']) ? $param['prmiHelp3'] : 0;
        $prmiHelp4  = isset($param['prmiHelp4']) ? $param['prmiHelp4'] : 0;

        if ($param['blok'] != '') {
            $whrt = " and alokasibiaya='" . $param['blok'] . "'";
        } else {
            $whrt = " and alokasibiaya='" . $param['lokasikerja'] . "' ";
        }

        $whrt       .= "and kmhmawal='" . $param['kmhm_awal'] . "'";

        if ($param['proses_pekerjaan'] == 'update_kerja' && $param['prmiOprt_old'] == $prmiOprt || $param['jnsstn'] == 'PENGALI') {
            $prmiOprt   = $param['prmiOprt'];
            $prmiOprtTambahan   = $param['prmiOprtTambahan'];
            $prmiHelp   = $param['prmiHelp'];
            $prmiHelp2  = $param['prmiHelp2'];
            $prmiHelp3  = isset($param['prmiHelp3']) ? $param['prmiHelp3'] : 0;
            $prmiHelp4  = isset($param['prmiHelp4']) ? $param['prmiHelp4'] : 0;
        }

        #PPP (bukan genset): slot Helper 2 = Wakar -> kolom premiwakar, kehadiran di vhc_runhk posisi 3; wakar berstatus staf tanpa upah dan premi
        $posisiHelper2 = '1';
        $uphHelper2 = $param['uphHelp2'];
        $premiH2Sql = "premihelp2='" . $prmiHelp2 . "'";
        if (wakarSlotPPP($rKode) && trim((string)$param['kode_helper2']) != '') {
            $posisiHelper2 = '3';
            $kkWakar = fetchData("select tipekaryawan from " . $dbname . ".datakaryawan where karyawanid='" . (int)$param['kode_helper2'] . "'");
            if (isset($kkWakar[0]) && (string)$kkWakar[0]['tipekaryawan'] === '0') {
                $uphHelper2 = 0;
                $prmiHelp2 = 0;
            }
            $premiH2Sql = "premihelp2='0',premiwakar='" . $prmiHelp2 . "'";
        }

        try {
            $owlPDO->beginTransaction();

            //Masukan nilai premi
            $sup_op = "UPDATE $dbname.vhc_rundt SET premiopt='" . $prmiOprt . "',premitambahanopt ='" . $prmiOprtTambahan . "',premihelp='" . $prmiHelp . "'," . $premiH2Sql . ",premihelp3='" . $prmiHelp3 . "',premihelp4='" . $prmiHelp4 . "' where notransaksi='" . $param['no_trans'] . "' and jenispekerjaan='" . $param['jns_kerja'] . "' " . $whrt . " and operator='" . $param['kode_karyawan'] . "'";
            $owlPDO->exec($sup_op);

            # Sinkronisasi vhc_runhk untuk seluruh karyawan unik (operator dan helper)
            $listKaryawan = array(
                array('id' => $param['kode_karyawan'], 'posisi' => '0', 'upah' => ($jlhpjbtbkm == 0 ? $param['uphOprt'] : 0), 'penalty' => $param['pnltyOprt']),
                array('id' => $param['kode_helper'],   'posisi' => '1', 'upah' => ($jlhpjbtbkm == 0 ? $param['uphHelp'] : 0), 'penalty' => $param['pnltyOprt']),
                array('id' => $param['kode_helper2'],  'posisi' => $posisiHelper2, 'upah' => ($jlhpjbtbkm == 0 ? $uphHelper2 : 0), 'penalty' => $param['pnltyOprt']),
                array('id' => (isset($param['kode_helper3']) ? $param['kode_helper3'] : ''), 'posisi' => '1', 'upah' => ($jlhpjbtbkm == 0 ? (isset($param['uphHelp3']) ? $param['uphHelp3'] : 0) : 0), 'penalty' => $param['pnltyOprt']),
                array('id' => (isset($param['kode_helper4']) ? $param['kode_helper4'] : ''), 'posisi' => '1', 'upah' => ($jlhpjbtbkm == 0 ? (isset($param['uphHelp4']) ? $param['uphHelp4'] : 0) : 0), 'penalty' => $param['pnltyOprt'])
            );

            #PPP genset: upah yang diketik di baris pekerjaan mana pun menjadi upah hari itu untuk operator ini (bukan hanya di baris pertama)
            $timpaUpahGenset = (isset($rKode['kodeorg']) && gensetPPP($rKode['kodeorg'], $rKode['jenisvhc']));
            $processedKary = array();
            foreach ($listKaryawan as $kInfo) {
                $kId = trim($kInfo['id']);
                if ($kId != '' && !isset($processedKary[$kId])) {
                    syncVhcRunHk($dbname, $owlPDO, $param['no_trans'], $kId, $kInfo['posisi'], $tgl_kerja, $kInfo['upah'], $kInfo['penalty'], $param['ketOprt'], $timpaUpahGenset);
                    $processedKary[$kId] = true;
                }
            }


            #execute
            $owlPDO->commit();
        } catch (PDOException $e) {
            $owlPDO->rollback();
            echo "Error, " . addslashes($e->getMessage());
            die();
        }
        break;
    case 'delete_opt':

        $svhc = "select * from " . $dbname . ".vhc_rundt where notransaksi='" . $param['no_trans'] . "'";
        $rvhc = fetchData($svhc);
        if (count($rvhc) == 0) {
            $sdel = "delete from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $param['kode_karyawan'] . "'";
            try {
                $owlPDO->exec($sdel);
                echo "";
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }

            $sdel = "delete from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $param['kode_helper'] . "'";
            try {
                $owlPDO->exec($sdel);
                echo "";
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }

            $sdel = "delete from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $param['kode_helper2'] . "'";
            try {
                $owlPDO->exec($sdel);
                echo "";
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }

            $sdel = "delete from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $param['kode_helper3'] . "'";
            try {
                $owlPDO->exec($sdel);
                echo "";
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }

            $sdel = "delete from " . $dbname . ".vhc_runhk where notransaksi='" . $param['no_trans'] . "' and idkaryawan='" . $param['kode_helper4'] . "'";
            try {
                $owlPDO->exec($sdel);
                echo "";
            } catch (PDOException $e) {
                print " Gagal  !: " . $e->getMessage() . "\n";
                die();
            }
        }

        break;
    case 'postingdata':
        $personPosting      = getPostingJabatan('traksi');
        if (in_array(getKary($user_entry, 'kodejabatan'), $personPosting)) {
            $dt = 0;
            $str = selectQuery($dbname, 'vhc_rundt', 'count(*) as dt', "notransaksi='" . addslashes($param['no_trans']) . "'");
            $bar = fetchData($str)[0];
            $dt = $bar['dt'];

            if ($dt < 1) {
                exit("Warningsystem : Data Detail Pekerjaan dengan notransaksi " . htmlspecialchars($param['no_trans']) . " masih kosong, harap melengkapi detail untuk dapat .
                    memposting data.");
            }

            try {
                $owlPDO->beginTransaction();
                $noTransPost = addslashes($param['no_trans']);
                #= Bentuk detail per blok kecil dari SETIAP baris vhc_rundt, sehingga jam detail = jam vhc_rundt
                #  (dipakai proses Alokasi Traksi/ALKJAM dan alokasi gaji traksi, harus sama dengan pop up Laporan Biaya Total per Kendaraan)
                #  - baris ke blok induk: jam, muatan, dan premi operator dibagi ke blok kecil aktif menurut luas (lihat porsiBlokKecilPosting)
                #  - baris ke unit sendiri, unit lain, project (AK), pabrikasi (PB), atau kode lain: disalin apa adanya
                #  - detail lama transaksi ini dihapus dulu supaya posting ulang tidak membuat baris dobel
                $owlPDO->exec("delete from " . $dbname . ".vhc_rundt_detail where notransaksi='" . $noTransPost . "'");

                #== Blok kecil aktif per blok induk
                $blokkecil = array();
                $sql = "select kodeorg,indukblok,statusblok,luasareaproduktif,luasbloking from " . $dbname . ".setup_blok
                        where status='A' and indukblok in (select alokasibiaya from " . $dbname . ".vhc_rundt where notransaksi='" . $noTransPost . "')
                        order by kodeorg";
                foreach (fetchData($sql) as $val) {
                    # Luas acuan: blok TB memakai luas bloking (luas produktifnya umumnya kosong), selain itu luas produktif
                    $luasAcuan = ($val['statusblok'] == 'TB' and $val['luasbloking'] > 0) ? $val['luasbloking'] : $val['luasareaproduktif'];
                    $blokkecil[$val['indukblok']][$val['kodeorg']] = array('status' => $val['statusblok'], 'luas' => floatval($luasAcuan));
                }

                #== Kelompok kegiatan (TB/TBM) untuk kegiatan TB kode 126
                $kelompokKeg = array();
                $sql = "select kodekegiatan,kelompok from " . $dbname . ".vhc_kegiatan
                        where tipe='traksi' and kodekegiatan in (select jenispekerjaan from " . $dbname . ".vhc_rundt where notransaksi='" . $noTransPost . "')";
                foreach (fetchData($sql) as $val) {
                    $kelompokKeg[trim($val['kodekegiatan'])] = $val['kelompok'];
                }

                #== Susun detail; baris yang kuncinya sama (kegiatan, blok, segment, km/hm awal) digabung agar tidak bentrok kunci primer
                $detailBaru = array();
                $rsx = fetchData("select * from " . $dbname . ".vhc_rundt where notransaksi='" . $noTransPost . "'");
                foreach ($rsx as $v) {
                    $jp = trim($v['jenispekerjaan']);
                    if (!isset($blokkecil[$v['alokasibiaya']])) {
                        tambahDetailPosting($detailBaru, $v, $jp, $v['alokasibiaya'], $v['jumlah'], $v['beratmuatan'], $v['premiopt']);
                        continue;
                    }
                    $porsi = porsiBlokKecilPosting($blokkecil[$v['alokasibiaya']], $jp, isset($kelompokKeg[$jp]) ? $kelompokKeg[$jp] : '');
                    $sisaJam = $v['jumlah'];
                    $sisaMuatan = $v['beratmuatan'];
                    $sisaPremi = $v['premiopt'];
                    $jmlPorsi = count($porsi);
                    $urut = 0;
                    foreach ($porsi as $kodeKecil => $p) {
                        $urut++;
                        if ($urut == $jmlPorsi) {
                            # blok terakhir menerima sisa, sehingga jumlah per blok kecil persis sama dengan baris induknya
                            $jamKecil = $sisaJam;
                            $muatanKecil = $sisaMuatan;
                            $premiKecil = $sisaPremi;
                        } else {
                            $jamKecil = $v['jumlah'] * $p;
                            $muatanKecil = $v['beratmuatan'] * $p;
                            $premiKecil = $v['premiopt'] * $p;
                            $sisaJam -= $jamKecil;
                            $sisaMuatan -= $muatanKecil;
                            $sisaPremi -= $premiKecil;
                        }
                        tambahDetailPosting($detailBaru, $v, $jp, $kodeKecil, $jamKecil, $muatanKecil, $premiKecil);
                    }
                }
                foreach ($detailBaru as $data) {
                    $sins = insertQuery($dbname, 'vhc_rundt_detail', $data, array_keys($data));
                    $owlPDO->exec($sins);
                }

                #= Update Flag Transaksi
                $postedtime = date('Y-m-d H:i:s');
                $dataUpd = array(
                    'posting' => '1',
                    'postingby' => $user_entry,
                    'postedtime' => $postedtime
                );
                $sudPost = updateQuery($dbname, 'vhc_runht', $dataUpd, "notransaksi='" . $noTransPost . "'");
                $owlPDO->exec($sudPost);

                #execute
                $owlPDO->commit();
            } catch (PDOException $e) {
                $owlPDO->rollback();
                echo "Error, " . addslashes($e->getMessage());
                die();
            }
        } else {
            exit(" Gagal : Jabatan anda belum terdaftar untuk posting transaksi\nuntuk mendaftarkan masuk ke menu <a href=\"javascript:do_load('setup_posting')\">SETUP > POSTING</a>");
        }
        break;
    default:
        break;
}
?>

<?php
#porsi blok kecil untuk satu baris pekerjaan yang dialokasikan ke blok induk (jumlah porsi = 1)
#- kegiatan 128 -> blok BBT, 611/621 -> blok TM, 126 -> blok sesuai kelompok kegiatan (TB/TBM), bila tidak ada -> blok TB dan TBM
#- kegiatan lain, atau tidak ada blok kecil yang statusnya cocok -> semua blok kecil aktif di induk itu (jam tidak boleh hilang)
#- dibagi menurut luas; bila luas blok terpilih semuanya kosong dibagi rata; blok dengan porsi 0 tidak dibuatkan detail
function porsiBlokKecilPosting($arrBlok, $jenispekerjaan, $kelompok)
{
    $jp3 = substr($jenispekerjaan, 0, 3);
    $sasaran = array();
    if ($jp3 == '128') {
        $sasaran = array('BBT');
    } else if ($jp3 == '611' || $jp3 == '621') {
        $sasaran = array('TM');
    } else if ($jp3 == '126') {
        $sasaran = array('TB', 'TBM');
        if ($kelompok == 'TB' || $kelompok == 'TBM') {
            foreach ($arrBlok as $b) {
                if ($b['status'] == $kelompok) {
                    $sasaran = array($kelompok);
                    break;
                }
            }
        }
    }

    $pilih = array();
    foreach ($arrBlok as $kode => $b) {
        if (empty($sasaran) || in_array($b['status'], $sasaran)) {
            $pilih[$kode] = $b['luas'];
        }
    }
    if (empty($pilih)) {
        foreach ($arrBlok as $kode => $b) {
            $pilih[$kode] = $b['luas'];
        }
    }

    $porsi = array();
    $ttlLuas = array_sum($pilih);
    foreach ($pilih as $kode => $luas) {
        $p = ($ttlLuas > 0) ? ($luas / $ttlLuas) : (1 / count($pilih));
        if ($p > 0) {
            $porsi[$kode] = $p;
        }
    }
    return $porsi;
}

#tambah satu baris vhc_rundt_detail ke daftar; kunci sama (kegiatan, alokasi, segment, km/hm awal) digabung jam, muatan, dan preminya
function tambahDetailPosting(&$detail, $baris, $jenispekerjaan, $alokasi, $jam, $muatan, $premi)
{
    $kunci = $jenispekerjaan . '|' . $alokasi . '|' . $baris['kodesegment'] . '|' . floatval($baris['kmhmawal']);
    if (isset($detail[$kunci])) {
        $detail[$kunci]['jumlah'] += $jam;
        $detail[$kunci]['beratmuatan'] += $muatan;
        $detail[$kunci]['premiopt'] += $premi;
        return;
    }
    $detail[$kunci] = array(
        'notransaksi'   => $baris['notransaksi'],
        'jenispekerjaan' => $jenispekerjaan,
        'alokasibiaya'  => $alokasi,
        'beratmuatan'   => $muatan,
        'jumlahrit'     => $baris['jumlahrit'],
        'keterangan'    => is_null($baris['keterangan']) ? null : addslashes($baris['keterangan']),
        'biaya'         => $baris['biaya'],
        'kmhmawal'      => $baris['kmhmawal'],
        'kmhmakhir'     => $baris['kmhmakhir'],
        'jumlah'        => $jam,
        'satuan'        => $baris['satuan'],
        'kodesegment'   => $baris['kodesegment'],
        'operator'      => $baris['operator'],
        'helper'        => $baris['helper'],
        'helper2'       => $baris['helper2'],
        'helper3'       => $baris['helper3'],
        'denda'         => $baris['denda'],
        'premiopt'      => $premi
    );
}

function updateKmHm($kodevhc)
{
    global $dbname;
    global $owlPDO;
    #PPP genset mencatat jam dinding, bukan HM mesin: pelacak HM (dipakai servis) tidak diubah
    if (kendaraanGensetPPP($kodevhc)) {
        return;
    }
    // Get KM/HM Akhir
    $qKm = selectQuery($dbname, 'vhc_kmhmakhir_vw', '*', "kodevhc='" . $kodevhc . "'");
    $resKm = fetchData($qKm);
    $param['kmhm_akhir'] = (empty($resKm)) ? 0 : $resKm[0]['kmhmakhir'];

    $dataIns = array($kodevhc, $param['kmhm_akhir']);
    $qIns = insertQuery($dbname, 'vhc_kmhm_track', $dataIns);
    try {
        $owlPDO->exec($qIns);
    } catch (PDOException $e) {
        $dataUpd = array('kmhmakhir' => $param['kmhm_akhir']);
        $qUpd = updateQuery($dbname, 'vhc_kmhm_track', $dataUpd, "kodevhc='" . $kodevhc . "'");
        try {
            $owlPDO->exec($qUpd);
        } catch (PDOException $e) {
            print " Update H/KM Gagal  !: " . $e->getMessage() . "\n";
            die();
        }
    }
}

function syncVhcRunHk($dbname, $owlPDO, $notransaksi, $idkaryawan, $posisi = '0', $tgl_kerja = '', $upah = null, $penalty = 0, $keterangan = '', $timpaUpah = false)
{
    if (empty($notransaksi) || empty($idkaryawan)) {
        return;
    }

    $qAgg = "SELECT 
        COUNT(*) AS total_pekerjaan,
        COALESCE(SUM(
            (CASE WHEN operator = '" . $idkaryawan . "' THEN (premiopt + premitambahanopt) ELSE 0 END) +
            (CASE WHEN helper   = '" . $idkaryawan . "' THEN premihelp ELSE 0 END) +
            (CASE WHEN helper2  = '" . $idkaryawan . "' THEN premihelp2 ELSE 0 END) +
            (CASE WHEN helper3  = '" . $idkaryawan . "' THEN premihelp3 ELSE 0 END) +
            (CASE WHEN helper4  = '" . $idkaryawan . "' THEN premihelp4 ELSE 0 END)" . (vhcRundtAdaWakar() ? " +
            (CASE WHEN wakar    = '" . $idkaryawan . "' THEN premiwakar ELSE 0 END)" : "") . "
        ), 0) AS total_premi,
        COALESCE(SUM(
            CASE WHEN operator = '" . $idkaryawan . "' THEN denda ELSE 0 END
        ), 0) AS total_denda
    FROM " . $dbname . ".vhc_rundt 
    WHERE notransaksi = '" . $notransaksi . "' 
      AND '" . $idkaryawan . "' IN (operator, helper, helper2, helper3, helper4" . (vhcRundtAdaWakar() ? ", wakar" : "") . ")";

    $resAgg = fetchData($qAgg);
    $agg = isset($resAgg[0]) ? $resAgg[0] : array('total_pekerjaan' => 0, 'total_premi' => 0, 'total_denda' => 0);

    $sHk = selectQuery($dbname, 'vhc_runhk', '*', "notransaksi='" . $notransaksi . "' and idkaryawan='" . $idkaryawan . "'");
    $existingHk = fetchData($sHk);

    if ($agg['total_pekerjaan'] == 0) {
        if (!empty($existingHk)) {
            $del = "DELETE FROM " . $dbname . ".vhc_runhk WHERE notransaksi='" . $notransaksi . "' AND idkaryawan='" . $idkaryawan . "'";
            $owlPDO->exec($del);
        }
        return;
    }

    $premiall = round(floatval($agg['total_premi']), 2);
    $dendaall = floatval($agg['total_denda']);
    if ($dendaall == 0 && $penalty > 0) {
        $dendaall = floatval($penalty);
    }

    if (!empty($existingHk)) {
        $upahPart = "";
        $expNoTrx = explode('/', $notransaksi);
        if (getindukPT($expNoTrx[0]) == 'PPP') {
            // PT PPP: upah hanya ditimpa pada baris pekerjaan pertama karyawan di transaksi ini; baris berikutnya mengirim 0 (anti upah ganda) dan tidak boleh menghapus upah yang sudah tersimpan
            #$timpaUpah (genset PPP): upah per hari per operator dicatat sekali di transaksi ini; yang diketik (>0) di baris pekerjaan mana pun menggantikan nilainya
            if ($upah !== null && $upah !== '' && ($agg['total_pekerjaan'] == 1 || ($timpaUpah && floatval($upah) > 0))) {
                $upahPart = ", upah='" . floatval($upah) . "'";
            }
        } else {
            // PT lain: perilaku tidak diubah (upah selalu mengikuti nilai kiriman, nilai bawaan 0)
            $upahLain = ($upah === null) ? 0 : $upah;
            if ($upahLain !== '') {
                $upahPart = ", upah='" . floatval($upahLain) . "'";
            }
        }
        #upah per hari (HKE) saat transaksi, dipakai view vhc_runhk_vw untuk menghitung HK; hanya bila kolomnya sudah ada
        if (vhcRunhkAdaUpahHarian() && $tgl_kerja !== '') {
            #$tgl_kerja dari header bisa berformat YYYYMMDD (tanggalsystem); upahHarianTersimpan butuh YYYY-MM-DD agar periode HKE terbaca
            $rtUh = upahHarianTersimpan($idkaryawan, tanggalDbWakarPPP($tgl_kerja));
            $upahPart .= ", upahharian=" . ($rtUh === null ? "NULL" : "'" . $rtUh . "'");
        }
        $sqlUpd = "UPDATE " . $dbname . ".vhc_runhk 
                   SET premi='" . $premiall . "', penalty='" . $dendaall . "'" . $upahPart . " 
                   WHERE notransaksi='" . $notransaksi . "' AND idkaryawan='" . $idkaryawan . "'";
        $owlPDO->exec($sqlUpd);
    } else {
        $upahVal = ($upah !== null && $upah !== '') ? floatval($upah) : 0;
        $sqlIns = "INSERT INTO " . $dbname . ".vhc_runhk (`notransaksi`,`idkaryawan`,`posisi`,`tanggal`,`statuskaryawan`,`upah`,`premi`,`penalty`,`keterangan`)
                   VALUES ('" . $notransaksi . "','" . $idkaryawan . "','" . $posisi . "','" . $tgl_kerja . "','','" . $upahVal . "','" . $premiall . "','" . $dendaall . "','" . addslashes($keterangan) . "')";
        $owlPDO->exec($sqlIns);
        if (vhcRunhkAdaUpahHarian() && $tgl_kerja !== '') {
            #$tgl_kerja dari header bisa berformat YYYYMMDD (tanggalsystem); upahHarianTersimpan butuh YYYY-MM-DD agar periode HKE terbaca
            $rtUh = upahHarianTersimpan($idkaryawan, tanggalDbWakarPPP($tgl_kerja));
            if ($rtUh !== null) {
                $owlPDO->exec("UPDATE " . $dbname . ".vhc_runhk SET upahharian='" . $rtUh . "' WHERE notransaksi='" . $notransaksi . "' AND idkaryawan='" . $idkaryawan . "'");
            }
        }
    }
}

function hitungpremiold($param)
{
    global $dbname;
    global $owlPDO;
    global $optkelvhc;
    $totalpremi = '';

    // echo"<pre>";
    // print_r($param);
    // echo"</pre>"; exit('error');

    $tglTrans = tanggalsystem(checkPostGet('tglTrans', ''));
    $kar1 = checkPostGet('kdKry', '');
    $kar2 = checkPostGet('kar', '');
    $jenis = checkPostGet('jenis', '');
    if ($kar1 != '') {
        $kar = $kar1;
    } else {
        $kar = $kar2;
    }
    $proses = checkPostGet('proses', '');
    $pt = checkPostGet('pt', '');
    $posisi = checkPostGet('posisi', '');
    $jenisvhc = checkPostGet('jenisvhc', '');
    $optpt = makeOption($dbname, 'organisasi', 'kodeorganisasi,induk');
    $notransaksi = checkPostGet('notransaksi', '');
    if ($notransaksi == '') {
        $notransaksi = checkPostGet('notrans', '');
    }


    #hari minggu
    @$tempUnit = explode('/', $notransaksi);
    $kodetraksi = $tempUnit[0];
    $day = date('D', strtotime($tglTrans));
    if ($day == 'Sun') $libur = true;
    else $libur = false;
    // kamus hari libur
    $strorg = "select * from " . $dbname . ".sdm_5harilibur where tanggal = '" . $tglTrans . "' and 
            (kebun='GLOBAL' or kebun='" . substr($kodetraksi, 0, 4) . "')";
    $queorg = $owlPDO->query($strorg) or die(print " Gagal: " . PDOException::getMessage());
    $queorg->setFetchMode(PDO::FETCH_ASSOC);
    while ($roworg = $queorg->fetch()) {
        if ($roworg['keterangan'] == 'libur') $libur = true;
        if ($roworg['keterangan'] == 'masuk') $libur = false;
    }
    $gapok = 0;
    #gaji pokok dan datakaryawan
    $str = " select a.karyawanid,a.namakaryawan,a.tipekaryawan,b.jumlah from " . $dbname . ".datakaryawan a left join " . $dbname . ".sdm_5gajipokok b
            on a.karyawanid=b.karyawanid where a.karyawanid='" . $kar . "' and b.tahun='" . substr($tglTrans, 0, 7) . "' and b.idkomponen=1";
    $res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
    $res->setFetchMode(PDO::FETCH_ASSOC);
    $bar = $res->fetch();
    if ($libur == true) {
        $gapok = upahHarianDariGapok($kar, substr($tglTrans, 0, 7), $bar['jumlah']);
    }

    if ($gapok == 0) {
        //exit("Warningsystem: Gaji Pokok Belum Ada !");
    }

    @$pt = $optpt[substr($kodetraksi, 0, 4)];
    @$vhckel = $optkelvhc[$jenisvhc];

    @$tempUnit = explode('/', $notransaksi);
    @$pt = $optpt[$tempUnit['0']];

    # Perhitungan premi alat berat
    $str = "select sum(a.jumlah) as jumlah,a.notransaksi,b.tanggal,c.basis,c.premibasis,c.premilebihbasis,
                a.satuan,b.kodevhc,b.jenisvhc from " . $dbname . ".vhc_rundt a  
                left join " . $dbname . ".vhc_runht b on a.notransaksi=b.notransaksi
                left join " . $dbname . ".vhc_5premialatberat c on b.jenisvhc=c.jenisvhc
                where a.notransaksi='" . $notransaksi . "' and c.kodept='" . $pt . "' and c.posisi='" . $posisi . "' and b.jenisvhc='" . $jenisvhc . "'";
    $res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
    $res->setFetchMode(PDO::FETCH_ASSOC);
    while ($bar = $res->fetch()) {
        $btshmpremi = $bar['basis'];
        $premilb1 = $bar['premibasis'];
        $premilb2 = $bar['premilebihbasis'];
        $jlhhm = $bar['jumlah'];
    }
    $premiab = '';
    if ($jlhhm > 0 and $jlhhm <= $btshmpremi) {
        $premiab += $jlhhm * $premilb1;
    } else if ($jlhhm > $btshmpremi) {
        $premiab += ($btshmpremi * $premilb1) + (($jlhhm - $btshmpremi) * $premilb2);
    } else {
        $premiab = 0;
    }

    $premikg = '';
    $pres[] = '';
    $str = "select  a.*,b.tanggal,c.basis,c.premibasis,c.premilebihbasis,b.kodevhc,b.jenisvhc 
                from " . $dbname . ".vhc_rundt a
                left join " . $dbname . ".vhc_runht b on a.notransaksi=b.notransaksi
                left join " . $dbname . ".vhc_5premikegiatan c on a.jenispekerjaan=c.kodekegiatan
                where a.notransaksi='" . $notransaksi . "' and c.kodept='" . $pt . "' and c.posisi='" . $posisi . "'
                and c.vhc='" . $jenisvhc . "'  order by kmhmawal asc";
    $res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
    $res->setFetchMode(PDO::FETCH_ASSOC);
    while ($bar = $res->fetch()) {
        @$keg[$bar['jenispekerjaan']] = $bar['jenispekerjaan'];
        $pres[$bar['jenispekerjaan']] += $bar['beratmuatan'];
        @$basis[$bar['jenispekerjaan']] = $bar['basis'];
        @$rplb[$bar['jenispekerjaan']] = $bar['premilebihbasis'];
        @$hmkm[$bar['jenispekerjaan']] = $bar['jumlah'];
    }


    foreach (@$keg as $jkeg) {
        if (@$pres[$jkeg] > 0 and @$pres[$jkeg] >= @$basis[$jkeg]) {
            @$premikg += $pres[$jkeg] * $rplb[$jkeg];
        }
    }


    if ($vhckel == 'AB') {
        @$totalpremi = $premiab + $premikg;
        @$totalpremidtl = $premiab + $premikg;
    } else {
        @$totalpremi = $premikg;
        @$totalpremidtl = $premikg;
    }

    $str = "select sum(premi) as premi from " . $dbname . ".vhc_runhk where notransaksi='" . $notransaksi . "' and posisi='" . $posisi . "'";
    $res = $owlPDO->query($str) or die(print " Gagal: " . PDOException::getMessage());
    $res->setFetchMode(PDO::FETCH_ASSOC);
    while ($bar = $res->fetch()) {
        $cekpremi = $bar['premi'];
    }

    if ($totalpremi - $cekpremi <= 0) {
        $totalpremi = 0;
    } else {
        $totalpremi = $totalpremi - $cekpremi;
    }
    $totalpremi = $totalpremi + $gapok;
    $ttlhmkm = 0;
    $ttlrppres = 0;
    #ini buat nampilkan di detail premi oprt
    if ($jenis == 'detail') {
        $tab = "";
        $no = 0;
        foreach (@$keg as $jkeg) {
            $no++;
            $nmkeg = makeOption($dbname, 'vhc_kegiatan', 'kodekegiatan,namakegiatan', "kodekegiatan='" . $jkeg . "'");
            $nmsat = makeOption($dbname, 'vhc_kegiatan', 'kodekegiatan,satuan', "kodekegiatan='" . $jkeg . "'");
            $tab .= "<tr class=rowcontent  id=tr_$no>";
            $tab .= "<td align=center>" . $no . "</td>";
            $tab .= "<td align=left>" . $jkeg . " - " . $nmkeg[$jkeg] . "</td>";
            $tab .= "<td align=left>" . $nmsat[$jkeg] . "</td>";
            $tab .= "<td align=right>" . @number_format($pres[$jkeg], 2) . "</td>";
            $tab .= "<td align=right>" . @number_format($hmkm[$jkeg], 2) . "</td>";
            $tab .= "<td align=right>" . @number_format($rplb[$jkeg], 2) . "</td>";
            $tab .= "<td align=right style=background-color:grey></td>";
            $tab .= "<td align=right>" . @number_format($pres[$jkeg] * $rplb[$jkeg]) . "</td>";
            $tab .= "<td align=right style=background-color:grey></td>";
            $tab .= "<td align=right>" . @number_format($pres[$jkeg] * $rplb[$jkeg]) . "</td>";
            $tab .= "</tr>";
            @$ttlhmkm += $hmkm[$jkeg];
            $ttlrppres += $pres[$jkeg] * $rplb[$jkeg];
        }

        if ($libur == true) {
            $tab .= "<tr class=rowcontent>";
            $tab .= "<td align=right></td>";
            $tab .= "<td align=left>Gaji Pokok (Hari Libur)</td>";
            $tab .= "<td align=left colspan=7 style=background-color:grey></td>";
            $tab .= "<td align=right>" . @number_format($gapok, 2) . "</td>";
            $tab .= "</tr>";
        }
        $tab .= "<tr class=rowcontent>";
        $tab .= "<td align=center colspan=3>TOTAL</td>";
        $tab .= "<td align=right style=background-color:grey></td>";
        $tab .= "<td align=right>" . @number_format($ttlhmkm, 2) . "</td>";
        $tab .= "<td align=right style=background-color:grey></td>";
        $tab .= "<td align=right>" . @number_format($premilb2, 2) . "</td>";
        $tab .= "<td align=right>" . @number_format($ttlrppres) . "</td>";
        $tab .= "<td align=right>" . @number_format($ttlhmkm * $premilb2, 2) . "</td>";
        $tab .= "<td align=right>" . @number_format($totalpremidtl + $gapok) . "</td>";

        echo $tab;
    } else {
        return round($totalpremi);
    }
}

function hitungpremi($param)
{
    global $dbname;
    global $tgl_kerja;

    $cekbasis               = 0;
    $hasilnya['preminya']   = 0;
    $hasilnya['premihelp']  = 0;
    $hasilnya['premihelp2'] = 0;
    $hasilnya['premihelp3'] = 0;
    $hasilnya['premihelp4'] = 0;
    $hasilnya['jnsprmi']    = '';

    #= Cek tipe karyawan
    $hasilnya['tipekaryawan'] = ($param['kode_karyawan'] != '' ? getKary($param['kode_karyawan'], 'tipekaryawan') : '');

    #= Cek apakah tgl dipilih hari libur atau bukan
    $strhr   = selectQuery($dbname, 'sdm_5harilibur', 'keterangan', "tanggal = '" . $tgl_kerja . "' and (kebun='GLOBAL' or kebun='" . $param['lokasi_kerja'] . "')");
    if (count(fetchData($strhr)) > 0) {
        $hslhr   = fetchdata($strhr);
        $hasilnya['ketlibur']   = $hslhr[0]['keterangan'];
        if ($hasilnya['ketlibur'] == '') {
            $hasilnya['ketlibur']   = 'kerja';
        } else if ($hasilnya['ketlibur'] == 'cuti bersama') {
            $hasilnya['ketlibur']   = 'libur';
        } else {
            $hasilnya['ketlibur']   = $hasilnya['ketlibur'];
        }
    } else {
        $hasilnya['ketlibur']   = '';
    }

    if ($hasilnya['ketlibur'] == 'libur') {
        $whrhari = " and jenishari='libur'";
    } else {
        $whrhari = " and jenishari='kerja'";
    }

    if ($param['kode_karyawan'] != '') { //jika operator/supir dipilih   
        #== Ambil setup premi kegiatan operator / supir berdasarkan lokasi kerja 
        $strx   = selectQuery($dbname, 'vhc_5premikegiatan', '*', "kodekegiatan='" . $param['jns_kerja'] . "' and unit='" . $param['lokasi_kerja'] . "' and divisi='" . substr($param['blok'], 0, 6) . "'  and vhc='" . $param['jenisvhc'] . "'  and posisi in ('0','2') " . $whrhari . " and statuspremi='1'");
        $resx   = fetchdata($strx);

        if (count($resx) > 0) { //jika preminya ada
            $hasilnya['jnsprmi']    = $resx[0]['jenisbasis'];

            #== Ambil data prestasi yang sudah tersimpan
            $query  = selectQuery($dbname, 'vhc_rundt', 'SUM(beratmuatan) AS brtaftinput', "notransaksi='" . $param['no_trans'] . "' AND jenispekerjaan='" . $param['jns_kerja'] . "' and operator='" . $param['kode_karyawan'] . "'");
            $hasil  = fetchdata($query);
            $brtsave = $hasil[0]['brtaftinput'];

            switch ($hasilnya['jnsprmi']) {
                case 'KMHM/RIT':
                    # Perhitungan Premi apabila basisnya menggunakan KMHM/RIT
                    $cekbasis = $param['jlhhm'] / $param['brt_muatan'];
                    if (perbandingan($cekbasis, $resx[0]['basis3'], $resx[0]['penanda3']) && $resx[0]['basis3'] != 0) {
                        $hasilnya['preminya'] = (($param['jmlh_rit'] - $resx[0]['pengurangprestasi3'])) * $resx[0]['premibasis3'];
                    } else if (perbandingan($cekbasis, $resx[0]['basis2'], $resx[0]['penanda2']) && $resx[0]['basis2'] != 0) {
                        $hasilnya['preminya'] = (($param['jmlh_rit'] - $resx[0]['pengurangprestasi2'])) * $resx[0]['premibasis2'];
                    } else if (perbandingan($cekbasis, $resx[0]['basis'], $resx[0]['penanda']) && $resx[0]['basis'] != 0) {
                        $hasilnya['preminya'] = (($param['jmlh_rit'])) * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'KMHM':
                    # Perhitungan Premi apabila basisnya menggunakan KMHM/RIT
                    $cekbasis = $param['jlhhm'];
                    if (perbandingan($cekbasis, $resx[0]['basis3'], $resx[0]['penanda3']) && $resx[0]['basis3'] != 0) {
                        $hasilnya['preminya'] = (($cekbasis - $resx[0]['pengurangprestasi3'])) * $resx[0]['premibasis3'];
                    } else if (perbandingan($cekbasis, $resx[0]['basis2'], $resx[0]['penanda2']) && $resx[0]['basis2'] != 0) {
                        $hasilnya['preminya'] = (($cekbasis - $resx[0]['pengurangprestasi2'])) * $resx[0]['premibasis2'];
                    } else if (perbandingan($cekbasis, $resx[0]['basis'], $resx[0]['penanda']) && $resx[0]['basis'] != 0) {
                        $hasilnya['preminya'] = (($cekbasis)) * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'RIT':
                    # Perhitungan Premi apabila basisnya menggunakan RIT
                    $cekbasis = $param['jmlh_rit'];
                    if (perbandingan($cekbasis, $resx[0]['basis3'], $resx[0]['penanda3']) && $resx[0]['basis3'] != 0) {
                        $hasilnya['preminya'] = (($cekbasis - $resx[0]['pengurangprestasi3'])) * $resx[0]['premibasis3'];
                    } else if (perbandingan($cekbasis, $resx[0]['basis2'], $resx[0]['penanda2']) && $resx[0]['basis2'] != 0) {
                        $hasilnya['preminya'] = (($cekbasis - $resx[0]['pengurangprestasi2'])) * $resx[0]['premibasis2'];
                    } else if (perbandingan($cekbasis, $resx[0]['basis'], $resx[0]['penanda']) && $resx[0]['basis'] != 0) {
                        $hasilnya['preminya'] = (($cekbasis)) * $resx[0]['premilebihbasis'];
                    }
                    break;
                default:
                    # Perhitungan Premi yang lainnya
                    if (perbandingan($param['brt_muatan'], $resx[0]['basis3'], $resx[0]['penanda3']) && $resx[0]['basis3'] != 0) {
                        $hasilnya['preminya'] = (($param['brt_muatan'] - $resx[0]['pengurangprestasi3'])) * $resx[0]['premibasis3'];
                    } else if (perbandingan($param['brt_muatan'], $resx[0]['basis2'], $resx[0]['penanda2']) && $resx[0]['basis2'] != 0) {
                        $hasilnya['preminya'] = (($param['brt_muatan'] - $resx[0]['pengurangprestasi2'])) * $resx[0]['premibasis2'];
                    } else if (perbandingan($param['brt_muatan'], $resx[0]['basis'], $resx[0]['penanda']) && $resx[0]['basis'] != 0) {
                        $hasilnya['preminya'] = (($param['brt_muatan'] - $resx[0]['pengurangprestasi'])) * $resx[0]['premilebihbasis'];
                    }
                    break;
            }
        }
    }

    #== jika prestasi kurang dari 0 (-) minus setelah dikurang basis maka 0 kan saja
    if ($hasilnya['preminya'] < 0) {
        $hasilnya['preminya'] = 0;
    }

    $nmkegnya       = makeOption($dbname, 'vhc_kegiatan', 'kodekegiatan,namakegiatan', "kodekegiatan='" . $param['jns_kerja'] . "'");
    $pattern = "/TBS/i";
    $hasilnya['nmkegiatantbs'] = preg_match_all($pattern, $nmkegnya[$param['jns_kerja']]);

    return json_encode($hasilnya);
}

function hitungpremi_table2($param)
{

    global $dbname;
    global $tgl_kerja;

    $cekbasis               = 0;
    $hasilnya['preminya']   = 0;
    $hasilnya['premihelp']  = 0;
    $hasilnya['premihelp2'] = 0;
    $hasilnya['premihelp3'] = 0;
    $hasilnya['premihelp4'] = 0;
    $hasilnya['jnsprmi']    = '';

    #= Cek tipe karyawan
    $hasilnya['tipekaryawan'] = ($param['kode_karyawan'] != '' ? getKary($param['kode_karyawan'], 'tipekaryawan') : '');

    #= Cek apakah tgl dipilih hari libur atau bukan
    $strhr   = selectQuery($dbname, 'sdm_5harilibur', 'keterangan', "tanggal = '" . $tgl_kerja . "' and (kebun='GLOBAL' or kebun='" . $param['lokasi_kerja'] . "')");
    if (count(fetchData($strhr)) > 0) {
        $hslhr   = fetchdata($strhr);
        $hasilnya['ketlibur']   = $hslhr[0]['keterangan'];

        if ($hasilnya['ketlibur'] == '') {
            $hasilnya['ketlibur']   = 'kerja';
        } else if ($hasilnya['ketlibur'] == 'cuti bersama') {
            $hasilnya['ketlibur']   = 'libur';
        } else {
            $hasilnya['ketlibur']   = $hasilnya['ketlibur'];
        }
    } else {
        $hasilnya['ketlibur']   = '';
    }

    if ($hasilnya['ketlibur'] == 'libur') {
        $whrhari = " and jenishari='libur'";
    } else {
        $whrhari = " and jenishari='kerja'";
    }

    ## INI PREMI OPERATOR/DRIVER
    if ($param['kode_karyawan'] != '') {
        #== Ambil setup premi kegiatan operator / supir berdasarkan lokasi kerja 
        $strx   = selectQuery($dbname, 'vhc_5premikegiatan_v2', '*', "kodekegiatan='" . $param['jns_kerja'] . "' and unit='" . $param['lokasi_kerja'] . "'  and vhc='" . $param['jenisvhc'] . "'  and posisi in ('0','2') " . $whrhari . " and statuspremi='1'");
        $resx   = fetchdata($strx);

        ## Operator
        if (count($resx) > 0) {

            $hasilnya['jnsprmi']    = $resx[0]['jenisbasis'];

            switch ($hasilnya['jnsprmi']) {
                case 'PRESTASI':
                    # Perhitungan Premi apabila basisnya menggunakan prestasi
                    $hasilKerja = $param['brt_muatan'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['preminya'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'KMHM':
                    # Perhitungan Premi apabila basisnya menggunakan KMHM
                    $hasilKerja = $param['jlhhm'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['preminya'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }

                    break;
                case 'RIT':
                    # Perhitungan Premi apabila basisnya menggunakan RIT
                    $hasilKerja = $param['jmlh_rit'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['preminya'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'TETAP':
                    $hasilnya['preminya'] = $resx[0]['premilebihbasis'];
                    break;
                default:

                    # 0 kan jika gak ada basis
                    $hasilnya['preminya'] = $resx[0]['premilebihbasis'];
            }
        }
    }

    ## INI PREMI HELPER 1
    if ($param['kode_helper'] != '') {
        #== Ambil setup premi kegiatan helper lokasi kerja 
        $strx   = selectQuery($dbname, 'vhc_5premikegiatan_v2', '*', "kodekegiatan='" . $param['jns_kerja'] . "' and unit='" . $param['lokasi_kerja'] . "'  and vhc='" . $param['jenisvhc'] . "'  and posisi in ('1') " . $whrhari . " and statuspremi='1'");
        $resx   = fetchdata($strx);

        ## Operator
        if (count($resx) > 0) {

            $hasilnya['jnsprmi']    = $resx[0]['jenisbasis'];

            switch ($hasilnya['jnsprmi']) {
                case 'PRESTASI':
                    # Perhitungan Premi apabila basisnya menggunakan prestasi
                    $hasilKerja = $param['brt_muatan'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'KMHM':
                    # Perhitungan Premi apabila basisnya menggunakan KMHM
                    $hasilKerja = $param['jlhhm'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }

                    break;
                case 'RIT':
                    # Perhitungan Premi apabila basisnya menggunakan RIT
                    $hasilKerja = $param['jmlh_rit'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'TETAP':
                    $hasilnya['premihelp'] = $resx[0]['premilebihbasis'];
                    break;
                default:

                    # 0 kan jika gak ada basis
                    $hasilnya['premihelp'] = $resx[0]['premilebihbasis'];
            }
        }
    }

    ## INI PREMI HELPER 2
    if ($param['kode_helper2'] != '') {
        #== Ambil setup premi kegiatan helper lokasi kerja 
        $strx   = selectQuery($dbname, 'vhc_5premikegiatan_v2', '*', "kodekegiatan='" . $param['jns_kerja'] . "' and unit='" . $param['lokasi_kerja'] . "'  and vhc='" . $param['jenisvhc'] . "'  and posisi in ('1') " . $whrhari . " and statuspremi='1'");
        $resx   = fetchdata($strx);

        ## Operator
        if (count($resx) > 0) {

            $hasilnya['jnsprmi']    = $resx[0]['jenisbasis'];

            switch ($hasilnya['jnsprmi']) {
                case 'PRESTASI':
                    # Perhitungan Premi apabila basisnya menggunakan prestasi
                    $hasilKerja = $param['brt_muatan'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp2'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'KMHM':
                    # Perhitungan Premi apabila basisnya menggunakan KMHM
                    $hasilKerja = $param['jlhhm'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp2'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }

                    break;
                case 'RIT':
                    # Perhitungan Premi apabila basisnya menggunakan RIT
                    $hasilKerja = $param['jmlh_rit'];

                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp2'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'TETAP':
                    $hasilnya['premihelp2'] = $resx[0]['premilebihbasis'];
                    break;
                default:

                    # 0 kan jika gak ada basis
                    $hasilnya['premihelp2'] = $resx[0]['premilebihbasis'];
            }
        }
    }

    ## INI PREMI HELPER 3
    if (isset($param['kode_helper3']) && $param['kode_helper3'] != '') {
        #== Ambil setup premi kegiatan helper lokasi kerja 
        $strx   = selectQuery($dbname, 'vhc_5premikegiatan_v2', '*', "kodekegiatan='" . $param['jns_kerja'] . "' and unit='" . $param['lokasi_kerja'] . "'  and vhc='" . $param['jenisvhc'] . "'  and posisi in ('1') " . $whrhari . " and statuspremi='1'");
        $resx   = fetchdata($strx);

        if (count($resx) > 0) {
            $hasilnya['jnsprmi']    = $resx[0]['jenisbasis'];

            switch ($hasilnya['jnsprmi']) {
                case 'PRESTASI':
                    $hasilKerja = $param['brt_muatan'];
                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp3'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'KMHM':
                    $hasilKerja = $param['jlhhm'];
                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp3'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'RIT':
                    $hasilKerja = $param['jmlh_rit'];
                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp3'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'TETAP':
                    $hasilnya['premihelp3'] = $resx[0]['premilebihbasis'];
                    break;
                default:
                    $hasilnya['premihelp3'] = $resx[0]['premilebihbasis'];
            }
        }
    }

    ## INI PREMI HELPER 4
    if (isset($param['kode_helper4']) && $param['kode_helper4'] != '') {
        #== Ambil setup premi kegiatan helper lokasi kerja 
        $strx   = selectQuery($dbname, 'vhc_5premikegiatan_v2', '*', "kodekegiatan='" . $param['jns_kerja'] . "' and unit='" . $param['lokasi_kerja'] . "'  and vhc='" . $param['jenisvhc'] . "'  and posisi in ('1') " . $whrhari . " and statuspremi='1'");
        $resx   = fetchdata($strx);

        if (count($resx) > 0) {
            $hasilnya['jnsprmi']    = $resx[0]['jenisbasis'];

            switch ($hasilnya['jnsprmi']) {
                case 'PRESTASI':
                    $hasilKerja = $param['brt_muatan'];
                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp4'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'KMHM':
                    $hasilKerja = $param['jlhhm'];
                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp4'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'RIT':
                    $hasilKerja = $param['jmlh_rit'];
                    if ($hasilKerja > $resx[0]['basis']) {
                        $hasilnya['premihelp4'] = $hasilKerja * $resx[0]['premilebihbasis'];
                    }
                    break;
                case 'TETAP':
                    $hasilnya['premihelp4'] = $resx[0]['premilebihbasis'];
                    break;
                default:
                    $hasilnya['premihelp4'] = $resx[0]['premilebihbasis'];
            }
        }
    }

    $nmkegnya = makeOption($dbname, 'vhc_kegiatan', 'kodekegiatan,namakegiatan', "kodekegiatan='" . $param['jns_kerja'] . "'");
    $pattern  = "/TBS/i";
    $hasilnya['nmkegiatantbs'] = preg_match_all($pattern, $nmkegnya[$param['jns_kerja']]);

    return json_encode($hasilnya);
}

function perbandingan($a, $b, $operator)
{
    switch ($operator) {
        case '>=':
            return $a >= $b;
        case '<=':
            return $a <= $b;
        case '>':
            return $a > $b;
        case '<':
            return $a < $b;
        case '==':
            return $a == $b;
        default:
            return '';
    }
}


/**
 * Susun pilihan Jenis Pekerjaan kendaraan: dikelompokkan TB, TBM, TM, dan Lainnya.
 * Di dalam grup urut kode kegiatan; kelompok PNN (pengangkutan panen) masuk TM.
 */
function susunOptKegiatanTraksi($rows)
{
    $peta  = array('TB' => 'TB', 'TBM' => 'TBM', 'TM' => 'TM', 'PNN' => 'TM');
    $grup  = array('TB' => array(), 'TBM' => array(), 'TM' => array(), 'Lainnya' => array());
    foreach ($rows as $r) {
        $g = isset($peta[$r['kelompok']]) ? $peta[$r['kelompok']] : 'Lainnya';
        $grup[$g][] = $r;
    }
    $opt = '';
    foreach ($grup as $label => $list) {
        if (count($list) == 0) {
            continue;
        }
        usort($list, function ($a, $b) {
            return strcmp($a['kodekegiatan'], $b['kodekegiatan']);
        });
        $opt .= "<optgroup label='" . $label . "'>";
        foreach ($list as $r) {
            $opt .= "<option value='" . $r['kodekegiatan'] . "'>" . htmlspecialchars($r['kodekegiatan'] . ' - ' . $r['namakegiatan']) . "</option>";
        }
        $opt .= "</optgroup>";
    }
    return $opt;
}


/**
 * Susun pilihan operator/supir/helper: "NAMA (NIK)"; dikelompokkan per jabatan bila ada lebih dari satu jabatan.
 */
function susunOptKaryawanTraksi($rows)
{
    $label = array('0' => 'Operator', '1' => 'Helper', '2' => 'Supir');
    $grup = array();
    foreach ($rows as $r) {
        $grup[$r['jabatan']][] = $r;
    }
    $pakaiGrup = count($grup) > 1;
    $opt = '';
    foreach ($grup as $jab => $list) {
        if ($pakaiGrup) {
            $opt .= "<optgroup label='" . (isset($label[$jab]) ? $label[$jab] : $jab) . "'>";
        }
        foreach ($list as $r) {
            $teks = strtoupper(trim($r['nama'])) . (trim($r['nik']) != '' ? ' (' . trim($r['nik']) . ')' : '');
            $opt .= "<option value='" . $r['karyawanid'] . "'>" . htmlspecialchars($teks) . "</option>";
        }
        if ($pakaiGrup) {
            $opt .= "</optgroup>";
        }
    }
    return $opt;
}


#===== PPP: Wakar dan Mandor pada header Pekerjaan Traksi (kehadiran masuk vhc_runhk, premi harian di header) =====
#Hanya unit yang induknya PPP; unit lain tidak tersentuh. vhc_runhk.posisi: 3 = Wakar, 4 = Mandor.
function traksiPPP($kodeorg)
{
    if (!preg_match('/^[A-Za-z0-9]{1,10}$/', (string)$kodeorg)) {
        return false;
    }
    return getindukPT($kodeorg) == 'PPP';
}

#PPP: daftar jenis kendaraan genset dari parameter TRGENSET (setup_parameterappl, kode jenis dipisah koma). Kendaraan berjenis ini di unit PT PPP: operator bisa
#karyawan mana pun dan hanya dicatat namanya bersama HM; upah tetap dari absensi, premi tetap dari Setup Premi Tetap per Komponen, jadi upah/premi/denda selalu 0.
function jenisGensetPPP()
{
    global $dbname;
    static $daftar = null;
    if ($daftar === null) {
        $daftar = array();
        foreach (fetchData("select nilai from " . $dbname . ".setup_parameterappl where kodeparameter='TRGENSET'") as $r) {
            foreach (explode(',', str_replace("'", "", (string)$r['nilai'])) as $j) {
                $j = trim($j);
                if ($j != '') {
                    $daftar[$j] = true;
                }
            }
        }
    }
    return $daftar;
}

function gensetPPP($kodeorg, $jenisvhc)
{
    if ($jenisvhc == '' || !traksiPPP($kodeorg)) {
        return false;
    }
    $daftar = jenisGensetPPP();
    return isset($daftar[$jenisvhc]);
}

#PPP genset: jam awal dan jam akhir = jam dinding bulat (awal 0-23, akhir 1-24). Jam akhir boleh lebih kecil dari jam awal bila pemakaian melewati
#tengah malam (22 sampai 5 = 7 jam); jam akhir tidak boleh sama dengan jam awal. Total jam = jumlahJamGensetPPP().
#Satu genset tidak bisa jalan dua kali pada jam yang sama, jadi rentang jam tidak boleh bertumpuk dengan detail lain di transaksi yang sama.
#$kunciBaris = kondisi baris yang sedang diedit (tanpa kmhmawal) supaya tidak dibandingkan dengan dirinya sendiri; kosong saat input baru.
function jumlahJamGensetPPP($awal, $akhir)
{
    $j = (float)$akhir - (float)$awal;
    if ($j < 0) {
        $j += 24;
    }
    return $j;
}

#potongan rentang jam dalam satu hari (0-24); rentang yang melewati tengah malam terbagi dua
function segmenJamGensetPPP($awal, $akhir)
{
    if ($akhir > $awal) {
        return array(array($awal, $akhir));
    }
    $seg = array(array($awal, 24));
    if ($akhir > 0) {
        $seg[] = array(0, $akhir);
    }
    return $seg;
}

function cekJamGensetPPP($dbname, $notransaksi, $awal, $akhir, $kunciBaris)
{
    if (!preg_match('/^[0-9]{1,2}$/', (string)$awal) || !preg_match('/^[0-9]{1,2}$/', (string)$akhir)) {
        return "Warningsystem: Jam awal dan jam akhir genset diisi jam bulat 0 sampai 24 (contoh: awal 8, akhir 10 = 2 jam).";
    }
    $awal = (int)$awal;
    $akhir = (int)$akhir;
    if ($awal > 23 || $akhir < 1 || $akhir > 24 || $akhir == $awal) {
        return "Warningsystem: Jam awal 0 sampai 23, jam akhir 1 sampai 24, dan jam akhir tidak boleh sama dengan jam awal (melewati tengah malam boleh, mis. 22 sampai 5 = 7 jam).";
    }
    $notr = addslashes($notransaksi);
    $sql = "select kmhmawal, kmhmakhir from " . $dbname . ".vhc_rundt where notransaksi='" . $notr . "'";
    if ($kunciBaris != '') {
        $sql .= " and not (notransaksi='" . $notr . "' " . $kunciBaris . " and kmhmawal='" . $awal . "')";
    }
    $baru = segmenJamGensetPPP($awal, $akhir);
    foreach (fetchData($sql) as $bar) {
        foreach (segmenJamGensetPPP((float)$bar['kmhmawal'], (float)$bar['kmhmakhir']) as $lama) {
            foreach ($baru as $sg) {
                if ($sg[0] < $lama[1] && $sg[1] > $lama[0]) {
                    return "Warningsystem: Jam " . $awal . " sampai " . $akhir . " bertumpuk dengan detail lain di transaksi ini. Genset tidak bisa dipakai dua kali pada jam yang sama.";
                }
            }
        }
    }
    return '';
}

#kendaraan (bukan transaksi) termasuk genset PPP: dari kode unit dan jenis di master kendaraan
function kendaraanGensetPPP($kodevhc)
{
    global $dbname;
    if ($kodevhc == '') {
        return false;
    }
    $r = fetchData("select kodeorg,jenisvhc from " . $dbname . ".vhc_5master where kodevhc='" . addslashes($kodevhc) . "'");
    return isset($r[0]) && gensetPPP($r[0]['kodeorg'], $r[0]['jenisvhc']);
}

#kegiatan traksi untuk kendaraan genset PPP = kegiatan yang jenis kendaraannya persis jenis genset (bukan GLOBAL); selain genset tetap jenis itu atau GLOBAL
function sqlJenisKegiatanTraksi($kodevhc, $jenisvhc)
{
    $j = addslashes($jenisvhc);
    if (kendaraanGensetPPP($kodevhc)) {
        return "jenisvhc='" . $j . "'";
    }
    return "(jenisvhc='" . $j . "' or jenisvhc='GLOBAL')";
}

function kegiatanGensetPPPSah($dbname, $kodekegiatan, $jenisvhc)
{
    $r = fetchData("select count(*) as jml from " . $dbname . ".vhc_kegiatan where kodekegiatan='" . addslashes($kodekegiatan) . "' and tipe='traksi' and jenisvhc='" . addslashes($jenisvhc) . "' and status='1'");
    return isset($r[0]['jml']) && $r[0]['jml'] > 0;
}

function optOperatorGensetPPP($dbname, $kodeorg, $tanggal)
{
    $tanggal = tanggalDbWakarPPP($tanggal);
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $tanggal)) {
        $tanggal = date('Y-m-d');
    }
    $opt = "<option value=''>" . $_SESSION['lang']['pilihdata'] . "</option>";
    #operator genset = semua karyawan aktif di PT unit ini (induk dari unit, mis. seluruh unit PPP), bukan hanya unit kendaraannya; unit bertipe HOLDING (mis. PPHO) dan karyawan bertipe STAFF tidak ikut
    foreach (fetchData("select karyawanid,namakaryawan,nik,lokasitugas from " . $dbname . ".datakaryawan where lokasitugas in (select kodeorganisasi from " . $dbname . ".organisasi where induk='" . addslashes(getindukPT($kodeorg)) . "' and tipe<>'HOLDING') and tipekaryawan not in (select id from " . $dbname . ".sdm_5tipekaryawan where tipe='STAFF') and (tanggalkeluar = '0000-00-00' or tanggalkeluar is null or tanggalkeluar>= '" . $tanggal . "') order by namakaryawan") as $bar) {
        $opt .= "<option value=" . $bar['karyawanid'] . ">" . htmlspecialchars($bar['namakaryawan']) . "&nbsp; [Operator] &nbsp;[" . htmlspecialchars($bar['nik']) . "] &nbsp;[" . htmlspecialchars($bar['lokasitugas']) . "]</option>";
    }
    return $opt;
}

#operator khusus genset = karyawan yang punya setup komponen pendapatan aktif di Setup Komponen Tetap (upah dari absensi, premi dari setup)
function operatorKhususGensetPPP($karyawanid)
{
    global $dbname;
    if (!preg_match('/^[0-9]{1,10}$/', (string)$karyawanid)) {
        return false;
    }
    try {
        $r = fetchData("select count(*) as jml from " . $dbname . ".sdm_5premitetapkomp s join " . $dbname . ".sdm_ho_component c on c.id=s.idkomponen where s.karyawanid='" . (int)$karyawanid . "' and s.aktif=1 and s.nominal>0 and c.plus=1");
        return isset($r[0]['jml']) && $r[0]['jml'] > 0;
    } catch (Exception $e) {
        return false;
    }
}

#PPP genset: yang boleh diisi hanya upah operator (uphOprt) dan premi operator (prmiOprtTambahan), dan hanya untuk operator yang bukan khusus genset.
#Helper, premi hitungan, dan denda selalu 0; operator khusus genset seluruhnya 0 (upah dari absensi, premi dari setup).
function batasiUpahPremiGensetPPP(&$param)
{
    $khusus = operatorKhususGensetPPP(isset($param['kode_karyawan']) ? $param['kode_karyawan'] : '');
    foreach (array('uphOprt', 'uphHelp', 'uphHelp2', 'uphHelp3', 'uphHelp4', 'prmiOprt', 'prmiOprtTambahan', 'prmiHelp', 'prmiHelp2', 'prmiHelp3', 'prmiHelp4', 'pnltyOprt') as $k) {
        $nilai = 0;
        if (!$khusus && in_array($k, array('uphOprt', 'prmiOprtTambahan'), true) && isset($param[$k])) {
            $v = str_replace(',', '', trim((string)$param[$k]));
            if ($v !== '') {
                if (!is_numeric($v) || $v < 0 || $v > 100000000) {
                    exit("Warningsystem : Nilai upah/premi harus angka 0 sampai 100.000.000.");
                }
                $nilai = $v + 0;
            }
        }
        $param[$k] = $nilai;
        $_POST[$k] = $nilai;
    }
}

#tanggal transaksi pada header bisa berbentuk YYYYMMDD; ubah ke YYYY-MM-DD
function tanggalDbWakarPPP($tgl)
{
    $tgl = (string)$tgl;
    if (preg_match('/^[0-9]{8}$/', $tgl)) {
        return substr($tgl, 0, 4) . '-' . substr($tgl, 4, 2) . '-' . substr($tgl, 6, 2);
    }
    return $tgl;
}

#Validasi wakar/mandor/premi dan hitung upah. Mengembalikan pesan kesalahan ('' bila lolos); $hasil berisi nilai yang disimpan.
function validasiWakarMandorPPP($dbname, $param, $tgl_kerja, $notransaksi, &$hasil)
{
    $hasil = array('wakar' => 0, 'premiwakar' => 0, 'premimandor' => 0, 'baris' => array());
    $tgl_kerja = tanggalDbWakarPPP($tgl_kerja);
    #Wakar kini diinput per baris di detail (kolom wakar vhc_rundt), bukan di header; isian wakar/premi wakar header diabaikan (kolom header lama tetap ada untuk transaksi lama)
    $wakar = '';
    $mandor = trim((string)(isset($param['mandor']) ? $param['mandor'] : ''));
    if (($wakar !== '' && !ctype_digit($wakar)) || ($mandor !== '' && !ctype_digit($mandor))) {
        return "Warningsystem : Data wakar/mandor tidak valid.";
    }
    $w = (int)$wakar;
    $m = (int)$mandor;
    $kodevhc = isset($param['kodevhc']) ? (string)$param['kodevhc'] : '';
    if (!preg_match('/^[A-Za-z0-9_\-]+$/', $kodevhc)) {
        return "Warningsystem : Kode kendaraan tidak valid.";
    }

    $premi = array();
    foreach (array('premiwakar' => 'wakar', 'premimandor' => 'mandor') as $kolom => $nama) {
        $v = str_replace(',', '', trim((string)(($kolom != 'premiwakar' && isset($param[$kolom])) ? $param[$kolom] : '')));
        if ($v === '') {
            $v = '0';
        }
        if (!preg_match('/^[0-9]+(\.[0-9]+)?$/', $v)) {
            return "Warningsystem : Premi " . $nama . " harus berupa angka (tidak boleh negatif).";
        }
        $premi[$nama] = (float)$v;
    }

    if ($w == 0 && $premi['wakar'] > 0) {
        return "Warningsystem : Premi wakar diisi, tetapi wakar belum dipilih.";
    }
    if ($m == 0 && $premi['mandor'] > 0) {
        return "Warningsystem : Premi mandor diisi, tetapi mandor belum dipilih.";
    }
    if ($w > 0 && $w == $m) {
        return "Warningsystem : Wakar dan mandor tidak boleh orang yang sama.";
    }
    if ($w > 0) {
        $cek = fetchData("select karyawanid from " . $dbname . ".vhc_5operator where karyawanid='" . $w . "' and jabatan='3' and aktif='1' and vhc='" . $kodevhc . "'");
        if (count($cek) == 0) {
            return "Warningsystem : Wakar belum didaftarkan di Setup Operator (jabatan Wakar) untuk kendaraan " . $kodevhc . ".";
        }
    }
    if ($m > 0) {
        $cek = fetchData("select karyawanid from " . $dbname . ".vhc_5mandortraksi where karyawanid='" . $m . "'");
        if (count($cek) == 0) {
            return "Warningsystem : Mandor belum didaftarkan di Setup Mandor Traksi.";
        }
    }

    $orang = array();
    if ($w > 0) {
        $orang[] = array('id' => $w, 'posisi' => 3, 'premi' => $premi['wakar'], 'peran' => 'Wakar');
    }
    if ($m > 0) {
        $orang[] = array('id' => $m, 'posisi' => 4, 'premi' => $premi['mandor'], 'peran' => 'Mandor');
    }

    foreach ($orang as $o) {
        $id = str_pad($o['id'], 10, '0', STR_PAD_LEFT);
        $kar = fetchData("select namakaryawan,tipekaryawan,tanggalkeluar from " . $dbname . ".datakaryawan where karyawanid='" . $o['id'] . "'");
        if (count($kar) == 0) {
            return "Warningsystem : " . $o['peran'] . " tidak ditemukan di data karyawan.";
        }
        $nama = $kar[0]['namakaryawan'];
        $label = $o['peran'] . " " . $nama;
        if ($kar[0]['tanggalkeluar'] != '' && $kar[0]['tanggalkeluar'] != '0000-00-00' && $kar[0]['tanggalkeluar'] < $tgl_kerja) {
            return "Warningsystem : " . $label . " sudah keluar sebelum tanggal transaksi.";
        }
        $staf = ((string)$kar[0]['tipekaryawan'] === '0');
        if ($staf && $o['premi'] > 0) {
            return "Warningsystem : " . $label . " berstatus staf, tidak mendapat premi.";
        }

        #bentrok kehadiran di hari yang sama
        $tglN = tanggalnormal($tgl_kerja);
        $r = fetchData("select count(*) as n from " . $dbname . ".sdm_absensidt where karyawanid='" . $id . "' and tanggal='" . $tgl_kerja . "' and (hk>0 or umr>0)");
        if ($r[0]['n'] > 0) {
            return "Warningsystem : " . $label . " pada tanggal " . $tglN . " sudah terdaftar di absensi SDM, hapus dahulu absensinya.";
        }
        $r = fetchData("select notransaksi from " . $dbname . ".kebun_kehadiran_vw where karyawanid='" . $id . "' and tanggal='" . $tgl_kerja . "' and (jhk>0 or umr>0) limit 1");
        if (count($r) > 0) {
            return "Warningsystem : " . $label . " sudah terdaftar pada kegiatan BKM dengan no transaksi " . $r[0]['notransaksi'] . ".";
        }
        $r = fetchData("select notransaksi from " . $dbname . ".kebun_prestasi_vw where karyawanid='" . $id . "' and tanggal='" . $tgl_kerja . "' limit 1");
        if (count($r) > 0) {
            return "Warningsystem : " . $label . " sudah terdaftar pada kegiatan panen dengan no transaksi " . $r[0]['notransaksi'] . ".";
        }
        $r = fetchData("select notransaksi from " . $dbname . ".kebun_aktifitas where tanggal='" . $tgl_kerja . "' and (nikmandor='" . $id . "' or nikmandor1='" . $id . "' or keranimuat='" . $id . "' or nikasisten='" . $id . "') limit 1");
        if (count($r) > 0) {
            return "Warningsystem : " . $label . " sudah terdaftar pada header BKM dengan nomor " . $r[0]['notransaksi'] . ".";
        }

        #upah: staf tidak mendapat upah; selain staf mengikuti upah global (gaji pokok / 25), sekali per hari
        $upah = 0;
        if (!$staf) {
            $gp = fetchData("select jumlah from " . $dbname . ".sdm_5gajipokok where karyawanid='" . $o['id'] . "' and tahun='" . substr($tgl_kerja, 0, 7) . "' and idkomponen='1'");
            if (count($gp) == 0 || $gp[0]['jumlah'] <= 0) {
                return "Warningsystem : Gaji pokok " . $nama . " periode " . substr($tgl_kerja, 0, 7) . " belum ada.";
            }
            $lain = fetchData("select count(*) as n from " . $dbname . ".vhc_runhk where idkaryawan='" . $id . "' and tanggal='" . $tgl_kerja . "' and upah>0 and notransaksi<>'" . $notransaksi . "'");
            if ($lain[0]['n'] == 0) {
                $upah = upahHarianDariGapok($o['id'], substr($tgl_kerja, 0, 7), $gp[0]['jumlah']);
            }
        }
        $hasil['baris'][] = array('id' => $o['id'], 'posisi' => $o['posisi'], 'upah' => $upah, 'premi' => $o['premi']);
    }
    $hasil['wakar'] = $w;
    $hasil['premiwakar'] = $premi['wakar'];
    $hasil['premimandor'] = $premi['mandor'];
    return '';
}

#Simpan kehadiran wakar/mandor di vhc_runhk (menggantikan baris posisi 3 dan 4 pada transaksi itu)
function simpanHkWakarMandorPPP($dbname, $owlPDO, $notransaksi, $tgl_kerja, $hasil)
{
    $tgl_kerja = tanggalDbWakarPPP($tgl_kerja);
    #hanya baris Mandor (posisi 4); baris Wakar (posisi 3) berasal dari detail (kolom wakar) atau header lama dan tidak disentuh
    $owlPDO->exec("delete from " . $dbname . ".vhc_runhk where notransaksi='" . $notransaksi . "' and posisi = 4");
    foreach ($hasil['baris'] as $b) {
        $ket = ($b['posisi'] == 3) ? 'WAKAR' : 'MANDOR';
        $owlPDO->exec("INSERT INTO " . $dbname . ".vhc_runhk (`notransaksi`,`idkaryawan`,`posisi`,`tanggal`,`statuskaryawan`,`upah`,`premi`,`penalty`,`keterangan`)
            VALUES ('" . $notransaksi . "','" . $b['id'] . "','" . $b['posisi'] . "','" . $tgl_kerja . "','','" . floatval($b['upah']) . "','" . floatval($b['premi']) . "','0','" . $ket . "')");
        if (vhcRunhkAdaUpahHarian()) {
            $rtUh = upahHarianTersimpan($b['id'], $tgl_kerja);
            if ($rtUh !== null) {
                $owlPDO->exec("UPDATE " . $dbname . ".vhc_runhk SET upahharian='" . $rtUh . "' WHERE notransaksi='" . $notransaksi . "' AND idkaryawan='" . $b['id'] . "'");
            }
        }
    }
}

#PPP: simpan wakar, mandor, dan premi harian ke header transaksi (vhc_runht) beserta kehadirannya di vhc_runhk. Dipakai tombol Simpan Wakar/Mandor
#dan form detail (Wakar diisi di detail tetapi tetap disimpan sebagai Wakar). $extraKary = operator/helper baris yang sedang disimpan.
#Mengembalikan pesan kesalahan ('' bila berhasil).
function simpanWakarMandorHeaderPPP($dbname, $owlPDO, $param, $extraKary)
{
    $hWM = fetchData("select * from " . $dbname . ".vhc_runht where notransaksi='" . addslashes(isset($param['no_trans']) ? $param['no_trans'] : '') . "'");
    if (count($hWM) == 0) {
        return "Warningsystem : Transaksi tidak ditemukan.";
    }
    $hWM = $hWM[0];
    if (!traksiPPP($hWM['kodeorg'])) {
        return "Warningsystem : Wakar dan mandor hanya untuk unit PPP.";
    }
    if ($hWM['posting'] == 1) {
        return "Warningsystem : Transaksi sudah diposting, wakar dan mandor tidak bisa diubah.";
    }
    $tglWM = tanggalDbWakarPPP($hWM['tanggal']);
    if (str_replace('-', '', $tglWM) < $_SESSION['org']['period']['start']) {
        return "Warningsystem : Periode akuntansi " . substr($tglWM, 0, 7) . " sudah ditutup.";
    }
    $cekTutup = fetchData("select count(*) as n from " . $dbname . ".setup_periodeakuntansi where periode='" . substr($tglWM, 0, 7) . "' and kodeorg='" . $hWM['kodeorg'] . "' and tutupbuku='1'");
    if ($cekTutup[0]['n'] > 0) {
        return "Warningsystem : Periode sudah tutup buku.";
    }
    $paramWM = $param;
    $paramWM['kodevhc'] = $hWM['kodevhc'];
    #dari form detail mandor dan premi mandor tidak ikut dikirim: pakai yang sudah tersimpan di header
    if (!isset($paramWM['mandor'])) {
        $paramWM['mandor'] = ((int)$hWM['mandor'] > 0) ? (int)$hWM['mandor'] : '';
    }
    if (!isset($paramWM['premimandor'])) {
        $paramWM['premimandor'] = $hWM['premimandor'];
    }
    $errWM = validasiWakarMandorPPP($dbname, $paramWM, $tglWM, $hWM['notransaksi'], $hkWM);
    if ($errWM != '') {
        return $errWM;
    }
    #wakar/mandor tidak boleh menjadi operator/helper pada transaksi yang sama (baris yang ada dan baris yang sedang disimpan)
    $arrKaryWM = array();
    foreach (fetchData("select operator,helper,helper2,helper3,helper4 from " . $dbname . ".vhc_rundt where notransaksi='" . $hWM['notransaksi'] . "'") as $dWM) {
        foreach ($dWM as $idWM) {
            if ($idWM != '' && (int)$idWM > 0) {
                $arrKaryWM[(int)$idWM] = $idWM;
            }
        }
    }
    foreach ($extraKary as $idWM) {
        if ($idWM != '' && ctype_digit((string)$idWM) && (int)$idWM > 0) {
            $arrKaryWM[(int)$idWM] = $idWM;
        }
    }
    foreach ($hkWM['baris'] as $bWM) {
        if (isset($arrKaryWM[(int)$bWM['id']])) {
            return "Warningsystem : " . ($bWM['posisi'] == 3 ? 'Wakar' : 'Mandor') . " sudah menjadi operator atau helper pada transaksi ini.";
        }
    }
    try {
        $owlPDO->beginTransaction();
        $owlPDO->exec("update " . $dbname . ".vhc_runht set mandor='" . (int)$paramWM['mandor'] . "',premimandor='" . $hkWM['premimandor'] . "' where notransaksi='" . $hWM['notransaksi'] . "'");
        simpanHkWakarMandorPPP($dbname, $owlPDO, $hWM['notransaksi'], $tglWM, $hkWM);
        $owlPDO->commit();
    } catch (PDOException $e) {
        $owlPDO->rollback();
        return "Error, " . addslashes($e->getMessage());
    }
    return '';
}

#Kolom wakar dan premiwakar di vhc_rundt (sql_ppp_traksi_wakar_detail.sql); sebelum skrip dijalankan Wakar tetap di header seperti semula
function vhcRundtAdaWakar()
{
    global $dbname, $owlPDO;
    static $ada = null;
    if ($ada === null) {
        $ada = false;
        try {
            $stm = $owlPDO->query("show columns from " . $dbname . ".vhc_rundt like 'wakar'");
            $ada = ($stm && $stm->fetch(PDO::FETCH_NUM)) ? true : false;
        } catch (Exception $e) {
            $ada = false;
        }
    }
    return $ada;
}

#PPP (bukan genset) dengan kolom wakar tersedia: slot "Helper 2" di form adalah Wakar dan disimpan sebagai Wakar (kolom wakar/premiwakar, vhc_runhk posisi 3)
function wakarSlotPPP($hdr)
{
    return isset($hdr['kodeorg']) && traksiPPP($hdr['kodeorg']) && !gensetPPP($hdr['kodeorg'], $hdr['jenisvhc']) && vhcRundtAdaWakar();
}

#potongan " or wakar='ID'" untuk daftar OR pencarian baris karyawan (kosong bila kolom belum ada)
function sqlOrWakar($id)
{
    if (!vhcRundtAdaWakar() || !ctype_digit((string)$id) || (int)$id == 0) {
        return '';
    }
    return " or wakar='" . (int)$id . "'";
}

#PPP (bukan genset): Wakar di slot detail harus karyawan berjabatan Wakar (Setup Operator) untuk kendaraan transaksi;
#wakar lama yang sudah tersimpan di transaksi ini tetap boleh dibiarkan saat edit.
function cekWakarDetailPPP($dbname, $hdr, $kodeWakar, $notransaksi)
{
    $kodeWakar = trim((string)$kodeWakar);
    if ($kodeWakar == '' || !wakarSlotPPP($hdr)) {
        return '';
    }
    if (!ctype_digit($kodeWakar)) {
        return "Warningsystem : Data wakar tidak valid.";
    }
    if ((int)$kodeWakar == 0) {
        return '';
    }
    $cek = fetchData("select count(*) as n from " . $dbname . ".vhc_5operator where karyawanid='" . (int)$kodeWakar . "' and jabatan='3' and vhc='" . addslashes($hdr['kodevhc']) . "'");
    if ($cek[0]['n'] > 0) {
        return '';
    }
    $lama = fetchData("select count(*) as n from " . $dbname . ".vhc_rundt where notransaksi='" . addslashes($notransaksi) . "' and wakar='" . (int)$kodeWakar . "'");
    if ($lama[0]['n'] > 0) {
        return '';
    }
    return "Warningsystem : Wakar belum didaftarkan di Setup Operator (jabatan Wakar) untuk kendaraan " . $hdr['kodevhc'] . ".";
}

#Operator/helper tidak boleh orang yang sama dengan mandor pada header (dan wakar header pada transaksi lama). Wakar yang baru ada di detail (kolom wakar).
function cekOperatorBukanWakarMandorPPP($dbname, $notransaksi, $arrKary)
{
    if ($notransaksi == '') {
        return '';
    }
    $h = fetchData("select kodeorg,wakar from " . $dbname . ".vhc_runht where notransaksi='" . addslashes($notransaksi) . "'");
    if (count($h) == 0 || !traksiPPP($h[0]['kodeorg'])) {
        return '';
    }
    foreach ($arrKary as $k) {
        if ((int)$h[0]['wakar'] > 0 && (int)$k == (int)$h[0]['wakar']) {
            return "Warningsystem : Wakar pada header tidak boleh menjadi operator atau helper di transaksi yang sama.";
        }
    }
    foreach (fetchData("select idkaryawan,posisi from " . $dbname . ".vhc_runhk where notransaksi='" . addslashes($notransaksi) . "' and posisi = 4") as $r) {
        foreach ($arrKary as $k) {
            if ((int)$k == (int)$r['idkaryawan']) {
                return "Warningsystem : Mandor pada header tidak boleh menjadi operator atau helper di transaksi yang sama.";
            }
        }
    }
    return '';
}

#PPP: nama pada list Pekerjaan Traksi huruf besar semua; pengguna perusahaan lain tidak berubah
function nmListPPP($nama, $ppp)
{
    return $ppp ? strtoupper((string)$nama) : $nama;
}
