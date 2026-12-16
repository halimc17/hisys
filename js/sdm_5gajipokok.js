// segarkan tampilan select2 setelah isi/nilai dropdown diubah lewat kode
function refreshSel2(ids) {
  if (!window.jQuery) {
    return;
  }
  for (var i = 0; i < ids.length; i++) {
    var el = document.getElementById(ids[i]);
    if (el && el.tagName == "SELECT" && jQuery(el).data("select2")) {
      jQuery(el).trigger("change.select2");
    }
  }
}

function prevupdate(jenis) {
  kodeorg = document.getElementById("kodeorg").value;
  periode = document.getElementById("periode").value;
  tahun = document.getElementById("tahun").value;
  tipekary = document.getElementById("tipekary").value;
  idkomponen = document.getElementById("idkomponen").value;
  namakaryawan = document.getElementById("namakaryawan").value;

  param = "method=prevupdate";
  param += "&kodeorg=" + kodeorg;
  param += "&periode=" + periode;
  param += "&tahun=" + tahun;
  param += "&tipekary=" + tipekary;
  param += "&idkomponen=" + idkomponen;
  param += "&namakaryawan=" + namakaryawan;
  param += "&jenis=" + jenis;
  tujuan = "sdm_slave_5gajipokok";
  post_response_text(tujuan + ".php", param, respon);
  function respon() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          data = con.responseText.split("####");
          document.getElementById("containerupdate").innerHTML = data[0];
          if (jenis == "update") {
            prevupdate();
          }
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}

function getperiode(sumber) {
  kodeorg = document.getElementById("kodeorg").value;

  param = "method=getperiode";
  param += "&kodeorg=" + kodeorg;
  tujuan = "sdm_slave_5gajipokok";
  post_response_text(tujuan + ".php", param, respon);
  function respon() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          data = con.responseText.split("####");
          if (sumber == "kodeorg") {
            document.getElementById("periode").innerHTML = data[0];
            refreshSel2(["periode"]);
          }
          if (sumber == "tipekary") {
            document.getElementById("namakaryawan").innerHTML = data[2];
            refreshSel2(["namakaryawan"]);
          }
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}

function updatetrans() {
  document.getElementById("listdata").style.display = "none";
  document.getElementById("inputdata").style.display = "none";
  document.getElementById("updatedata").style.display = "block";
  document.getElementById("uploadData").style.display = "none";
}

function add_new_data() {
  document.getElementById("listdata").style.display = "block";
  document.getElementById("inputdata").style.display = "block";
  document.getElementById("updatedata").style.display = "none";
  document.getElementById("uploadData").style.display = "none";
}

// tampilkan panel Template & Upload Excel
function showUploadData() {
  document.getElementById("listdata").style.display = "block";
  document.getElementById("inputdata").style.display = "none";
  document.getElementById("updatedata").style.display = "none";
  document.getElementById("uploadData").style.display = "block";
}

function displayList() {
  document.getElementById("listdata").style.display = "block";
  document.getElementById("inputdata").style.display = "none";
  document.getElementById("updatedata").style.display = "none";
  document.getElementById("uploadData").style.display = "none";
  loadData(0);
}

function getKar() {
  kdUnit =
    document.getElementById("kdUnit").options[
      document.getElementById("kdUnit").selectedIndex
    ].value;
  tpKary =
    document.getElementById("tpKary").options[
      document.getElementById("tpKary").selectedIndex
    ].value;
  golongan =
    document.getElementById("golongan").options[
      document.getElementById("golongan").selectedIndex
    ].value;
  idKomponen =
    document.getElementById("idKomponen").options[
      document.getElementById("idKomponen").selectedIndex
    ].value;
  jabatan =
    document.getElementById("jabatan").options[
      document.getElementById("jabatan").selectedIndex
    ].value;
  pilDt =
    document.getElementById("pilInp").options[
      document.getElementById("pilInp").selectedIndex
    ].value;

  param =
    "method=getKar" +
    "&kdUnit=" +
    kdUnit +
    "&tpKary=" +
    tpKary +
    "&golongan=" +
    golongan +
    "&idKomponen=" +
    idKomponen;
  param += "&pilDt=" + pilDt + "&jabatan=" + jabatan;
  tujuan = "sdm_slave_5gajipokok";
  post_response_text(tujuan + ".php", param, respon);
  function respon() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          document.getElementById("karyawanId").innerHTML = con.responseText;
          refreshSel2(["karyawanId"]);
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}

function getKarDl() {
  kdUnit = document.getElementById("kdUnitDl").value;
  tpKary = document.getElementById("tpKaryDl").value;
  golongan = document.getElementById("golonganDl").value;
  idKomponen = document.getElementById("idKomponenDl").value;
  jabatan = document.getElementById("jabatanDl").value;

  param =
    "method=getKar" +
    "&kdUnit=" + kdUnit +
    "&tpKary=" + tpKary +
    "&golongan=" + golongan +
    "&idKomponen=" + idKomponen +
    "&jabatan=" + jabatan;

  tujuan = "sdm_slave_5gajipokok";

  function responDl() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          document.getElementById("karyawanIdDl").innerHTML = con.responseText;
          refreshSel2(["karyawanIdDl"]);
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }

  post_response_text(tujuan + ".php", param, responDl);
}

function saveFranco(fileTarget, passParam) {
  var passP = passParam.split("##");
  var param = "";

  for (i = 1; i < passP.length; i++) {
    var tmp = document.getElementById(passP[i]);
    if (i == 1) {
      param += passP[i] + "=" + getValue(passP[i]);
    } else {
      param += "&" + passP[i] + "=" + getValue(passP[i]);
    }
  }
  function respon() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          if (trim(con.responseText) != "") {
            alert(con.responseText);
          }
          alert("Berhasil Disimpan...");
          loadData();
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
  post_response_text(fileTarget + ".php", param, respon);
}

//indra
function loadData() {
  kdUnitCr =
    document.getElementById("kdUnitCr").options[
      document.getElementById("kdUnitCr").selectedIndex
    ].value;
  opt =
    document.getElementById("opttahun").options[
      document.getElementById("opttahun").selectedIndex
    ].value;
  nmkar = document.getElementById("nmKar").value;
  tpKar =
    document.getElementById("tpKaryCr").options[
      document.getElementById("tpKaryCr").selectedIndex
    ].value;
  idkomp =
    document.getElementById("idKomponenCr").options[
      document.getElementById("idKomponenCr").selectedIndex
    ].value;
  idjabatan =
    document.getElementById("idjabatan").options[
      document.getElementById("idjabatan").selectedIndex
    ].value;

  param = "method=loadData" + "&optThn=" + opt;
  if (nmkar != "") {
    param += "&namaKary=" + encodeURIComponent(nmkar);
  }
  if (tpKar != "") {
    param += "&tpKaryCr=" + tpKar;
  }
  if (idkomp != "") {
    param += "&idKomponenCr=" + idkomp;
  }
  if (idjabatan != "") {
    param += "&idjabatan=" + idjabatan;
  }
  if (kdUnitCr != "") {
    param += "&kdUnitCr=" + kdUnitCr;
  }

  //alert(param);

  tujuan = "sdm_slave_5gajipokok";
  post_response_text(tujuan + ".php", param, respon);
  function respon() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          document.getElementById("container").innerHTML = con.responseText;
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}
function cariBast(num) {
  kdUnitCr =
    document.getElementById("kdUnitCr").options[
      document.getElementById("kdUnitCr").selectedIndex
    ].value;
  opt =
    document.getElementById("opttahun").options[
      document.getElementById("opttahun").selectedIndex
    ].value;
  nmkar = document.getElementById("nmKar").value;
  tpKar =
    document.getElementById("tpKaryCr").options[
      document.getElementById("tpKaryCr").selectedIndex
    ].value;
  idkomp =
    document.getElementById("idKomponenCr").options[
      document.getElementById("idKomponenCr").selectedIndex
    ].value;
  idjabatan =
    document.getElementById("idjabatan").options[
      document.getElementById("idjabatan").selectedIndex
    ].value;
  param = "method=loadData" + "&optThn=" + opt;
  if (nmkar != "") {
    param += "&namaKary=" + encodeURIComponent(nmkar);
  }
  if (tpKar != "") {
    param += "&tpKaryCr=" + tpKar;
  }
  if (idkomp != "") {
    param += "&idKomponenCr=" + idkomp;
  }
  if (idjabatan != "") {
    param += "&idjabatan=" + idjabatan;
  }
  if (kdUnitCr != "") {
    param += "&kdUnitCr=" + kdUnitCr;
  }
  param += "&page=" + num;

  // alert(param);
  tujuan = "sdm_slave_5gajipokok.php";

  post_response_text(tujuan, param, respog);
  function respog() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          document.getElementById("container").innerHTML = con.responseText;
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}

function fillField(
  thn,
  karywnid,
  tpkary,
  kompongj,
  jmlh,
  kdUnit,
  namakar,
  golongan,
) {
  document.getElementById("listdata").style.display = "block";
  document.getElementById("inputdata").style.display = "block";
  document.getElementById("updatedata").style.display = "none";
  document.getElementById("uploadData").style.display = "none";

  document.getElementById("karyawanId").innerHTML =
    "<option value='" + karywnid + "'>" + namakar + "</option>";
  document.getElementById("golongan").innerHTML =
    "<option value='" + golongan + "'>" + golongan + "</option>";
  document.getElementById("tpKary").value = tpkary;
  document.getElementById("idKomponen").value = kompongj;
  document.getElementById("thn").value = thn;
  document.getElementById("karyawanId").value = karywnid;
  document.getElementById("karyawanId").disabled = true;
  document.getElementById("kdUnit").disabled = true;
  document.getElementById("jmlhDt").value = jmlh;
  document.getElementById("thn").value = thn;
  document.getElementById("thn").disabled = true;
  document.getElementById("golongan").disabled = true;
  document.getElementById("idKomponen").disabled = true;
  document.getElementById("tpKary").disabled = true;
  document.getElementById("method").value = "updateData";
  document.getElementById("pilInp").disabled = true;
  document.getElementById("pilInp").value = "0";
  document.getElementById("kdUnit").value = kdUnit;
  refreshSel2(["karyawanId", "golongan", "tpKary", "idKomponen", "pilInp", "kdUnit"]);
}
/*function cancelIsi(){
//"##thn##pilInp##karyawanId##idKomponen##jmlhDt##method"##tpKary;
document.getElementById('tpKary').value='';
document.getElementById('pilInp').value='';
document.getElementById('karyawanId').value='';
document.getElementById('golongan').value='';
document.getElementById('jmlhDt').value='';
document.getElementById('idKomponen').value='';
document.getElementById('thn').disabled=false;
document.getElementById('idKomponen').disabled=false;
document.getElementById('tpKary').disabled=false;
document.getElementById('pilInp').disabled=false;
document.getElementById('method').value='insert';
}
 */
function cancelIsi() {
  document.getElementById("method").value = "insert";
  document.getElementById("thn").disabled = false;
  document.getElementById("idKomponen").disabled = false;
  document.getElementById("idKomponen").value = "";
  document.getElementById("karyawanId").value = "";
  document.getElementById("tpKary").disabled = false;
  document.getElementById("pilInp").disabled = false;
  document.getElementById("kdUnit").disabled = false;
  document.getElementById("golongan").disabled = false;
  document.getElementById("golongan").value = "";
  document.getElementById("jabatan").disabled = false;
  document.getElementById("karyawanId").disabled = false;
  document.getElementById("jmlhDt").disabled = false;
  refreshSel2(["idKomponen", "karyawanId", "golongan"]);
}

function displatList() {
  document.getElementById("nmKar").value = "";
  document.getElementById("tpKaryCr").value = "";
  document.getElementById("idKomponenCr").value = "";
  document.getElementById("idKomponen").value = "";
  document.getElementById("kdUnitCr").value = "";
  refreshSel2(["tpKaryCr", "idKomponenCr", "idKomponen", "kdUnitCr"]);
  loadData();
}
function delData(thndt, karywnid, kompongj) {
  if (thndt == "" || karywnid == "" || kompongj == "") {
    alert("Data yang akan dihapus tidak lengkap");
    return;
  }
  param = "method=delData" + "&optThn=" + encodeURIComponent(thndt);
  param += "&karyawanId=" + encodeURIComponent(karywnid) + "&idKomponen=" + encodeURIComponent(kompongj);
  tujuan = "sdm_slave_5gajipokok.php";
  if (confirm("Delete, are you sure ?")) {
    post_response_text(tujuan, param, respog);
  }
  function respog() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          alert("Done");
          loadData();
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}
//dari originalnya
function loadGaji(tahun) {
  param = "optThn=" + tahun;
  param += "&method=loadData";
  post_response_text("sdm_slave_5gajipokok.php", param, respon);
  function respon() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          //eval(con.responseText);
          document.getElementById("container").innerHTML = con.responseText;
          cancelIsi();
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}
function copyTahun() {
  tahun1 = document.getElementById("tahun1");
  tahun2 = document.getElementById("tahun2");
  tahun1 = tahun1.options[tahun1.selectedIndex].value;
  tahun2 = tahun2.options[tahun2.selectedIndex].value;
  kdUnit2 = document.getElementById("kdUnit2").value;
  param = "tahun1=" + tahun1 + "&tahun2=" + tahun2 + "&kdUnit2=" + kdUnit2;
  if (tahun2 <= tahun1) {
    alert("Destination year must greater than the source");
  } else if (kdUnit == "") {
    alert("Unit Was Empty");
  } else {
    // if (confirm('Apakah anda yakin untuk menyalin upah ?')) {
    if (confirm("Apakah anda yakin untuk menyalin upah.... ?")) {
      post_response_text("sdm_slave_copyGP.php?", param, respon);
    }
    // }
  }

  function respon() {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          alert("Done");
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  }
}
function printFile(param, tujuan, title, ev) {
  tujuan = tujuan + "?" + param;
  width = "700";
  height = "400";
  content =
    "<iframe frameborder=0 width=100% height=100% src='" +
    tujuan +
    "'></iframe>";
  showDialog2(title, content, width, height, ev);
}

function dataKeExcel(ev) {
  kdUnitCr = document.getElementById("kdUnitCr").value;
  opt = document.getElementById("opttahun").value;
  nmkar = document.getElementById("nmKar").value;
  tpKar = document.getElementById("tpKaryCr").value;
  idkomp = document.getElementById("idKomponenCr").value;
  idjabatan = document.getElementById("idjabatan").value;

  param = "method=excel" + "&optThn=" + encodeURIComponent(opt);
  if (nmkar != "") {
    param += "&namaKary=" + encodeURIComponent(nmkar);
  }
  if (tpKar != "") {
    param += "&tpKaryCr=" + encodeURIComponent(tpKar);
  }
  if (idkomp != "") {
    param += "&idKomponenCr=" + encodeURIComponent(idkomp);
  }
  if (idjabatan != "") {
    param += "&idjabatan=" + encodeURIComponent(idjabatan);
  }
  if (kdUnitCr != "") {
    param += "&kdUnitCr=" + encodeURIComponent(kdUnitCr);
  }

  tujuan = "sdm_slave_5gajipokok.php";
  judul = "List Data";
  printFile(param, tujuan, judul, ev);
}

function downloadTemplate() {
  thn = document.getElementById("thnDl").value;
  kdUnit = document.getElementById("kdUnitDl").value;
  tpKar = document.getElementById("tpKaryDl").value;
  golongan = document.getElementById("golonganDl").value;
  jabatan = document.getElementById("jabatanDl").value;
  idkomp = document.getElementById("idKomponenDl").value;
  karyawanId = document.getElementById("karyawanIdDl").value;

  if (thn == "") {
    alert("Periode harus diisi!");
    return;
  }
  if (kdUnit == "") {
    alert("Unit Kerja harus dipilih!");
    return;
  }

  param = "method=downloadTemplate" + "&thn=" + encodeURIComponent(thn);
  param += "&kdUnit=" + encodeURIComponent(kdUnit);
  if (tpKar != "") param += "&tpKary=" + encodeURIComponent(tpKar);
  if (golongan != "") param += "&golongan=" + encodeURIComponent(golongan);
  if (jabatan != "") param += "&jabatan=" + encodeURIComponent(jabatan);
  if (idkomp != "") param += "&idKomponen=" + encodeURIComponent(idkomp);
  if (karyawanId != "") param += "&karyawanId=" + encodeURIComponent(karyawanId);

  window.location.href = "sdm_slave_5gajipokok.php?" + param;
}

function submitUpload() {
  var file = document.getElementById('filex').files[0];
  if (getValue('filex') == "") {
    alert("Warning : Silakan pilih file terlebih dahulu!");
    return false;
  }

  var formdata = new FormData();
  formdata.append("file", file);
  formdata.append("method", "uploadData");

  busy_on();
  var con = createXMLHttpRequest();
  con.open("POST", "sdm_slave_5gajipokok.php?method=uploadData", true);
  con.onreadystatechange = function () {
    if (con.readyState == 4) {
      if (con.status == 200) {
        busy_off();
        if (!isSaveResponse(con.responseText)) {
          alert(con.responseText);
        } else {
          alert("Berhasil diupload!");
          displayList();
        }
      } else {
        busy_off();
        error_catch(con.status);
      }
    }
  };
  con.send(formdata);
}
