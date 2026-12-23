/* Kotak cari menu di bar atas, dipakai semua tema.
 * Dimuat di OPEN_BODY (lib/nangkoelib.php), kotaknya di master_mainMenu.php, tampilannya di style/responsive.css.
 * Daftarnya diambil dari menu yang sudah tampil (#qm0), jadi hanya berisi menu yang boleh dibuka user itu.
 */
window.addEventListener("load", function () {
  var input = document.getElementById("carimenu");
  var hasil = document.getElementById("hasilcarimenu");
  var menu = document.getElementById("qm0");
  if (!input || !hasil || !menu) {
    return;
  }
  var maksTampil = 50;
  var daftar = null;
  var tampil = [];
  var pilih = 0;

  function rapikan(teks) {
    return teks.replace(/\s+/g, " ").trim();
  }

  //hanya teks milik link itu sendiri; menuscript.js menambah salinan judul di dalam menu utama
  function namaMenu(a) {
    var teks = "";
    for (var i = 0; i < a.childNodes.length; i++) {
      if (a.childNodes[i].nodeType == 3) {
        teks += a.childNodes[i].nodeValue;
      }
    }
    return rapikan(teks);
  }

  //nama menu induk, contoh: KEBUN > Laporan
  function jalurMenu(a) {
    var jalur = [];
    var induk = document.getElementById("menu_" + a.getAttribute("parentid"));
    while (induk && jalur.length < 10) {
      jalur.unshift(namaMenu(induk));
      induk = document.getElementById("menu_" + induk.getAttribute("parentid"));
    }
    return jalur.join(" > ");
  }

  function susunDaftar() {
    daftar = [];
    var link = menu.querySelectorAll("a[id^='menu_'][href*='do_load(']");
    for (var i = 0; i < link.length; i++) {
      var data = {
        link: link[i],
        nomor: link[i].id.replace("menu_", ""),
        nama: namaMenu(link[i]),
        jalur: jalurMenu(link[i])
      };
      data.kunci = (data.nama + " " + data.jalur + " " + data.nomor).toLowerCase();
      daftar.push(data);
    }
  }

  //urutan: nomor menu persis, nama berawalan yang dicari, nama mengandung, lalu yang cocok di nama induknya
  function nilai(data, cari) {
    var posisi = data.nama.toLowerCase().indexOf(cari);
    if (data.nomor == cari) {
      return 0;
    }
    if (posisi == 0) {
      return 1;
    }
    return posisi > 0 ? 2 : 3;
  }

  function cariMenu(cari) {
    if (!daftar) {
      susunDaftar();
    }
    var kata = cari.split(" ");
    var cocok = [];
    daftar.forEach(function (data, urut) {
      var ada = kata.every(function (k) {
        return data.kunci.indexOf(k) > -1;
      });
      if (ada) {
        cocok.push({ data: data, nilai: nilai(data, cari), urut: urut });
      }
    });
    cocok.sort(function (a, b) {
      return a.nilai - b.nilai || a.urut - b.urut;
    });
    return cocok;
  }

  function buatBaris(kelas, teks) {
    var el = document.createElement("div");
    el.className = kelas;
    el.textContent = teks;
    return el;
  }

  function tandai(ke) {
    if (!tampil.length) {
      return;
    }
    tampil[pilih].baris.classList.remove("pilih");
    pilih = (ke + tampil.length) % tampil.length;
    tampil[pilih].baris.classList.add("pilih");
    tampil[pilih].baris.scrollIntoView({ block: "nearest" });
  }

  function tutup() {
    hasil.style.display = "none";
    tampil = [];
  }

  //sama dengan mengklik menunya, jadi menu yang aktif ikut tertandai
  function buka(data) {
    tutup();
    input.value = "";
    data.link.click();
  }

  function tampilkan() {
    var cari = rapikan(input.value).toLowerCase();
    tutup();
    hasil.innerHTML = "";
    if (cari == "") {
      return;
    }
    var cocok = cariMenu(cari);
    cocok.slice(0, maksTampil).forEach(function (c) {
      var baris = buatBaris("barishasil", "");
      baris.appendChild(buatBaris("namamenu", c.data.nama));
      baris.appendChild(buatBaris("jalurmenu", c.data.jalur));
      baris.addEventListener("click", function () {
        buka(c.data);
      });
      hasil.appendChild(baris);
      tampil.push({ data: c.data, baris: baris });
    });
    if (!cocok.length) {
      hasil.appendChild(buatBaris("infohasil", "Menu tidak ditemukan"));
    } else if (cocok.length > maksTampil) {
      hasil.appendChild(buatBaris("infohasil", "Masih ada " + (cocok.length - maksTampil) + " menu lain, ketik lebih lengkap"));
    }
    hasil.style.display = "block";
    pilih = 0;
    tandai(0);
  }

  input.addEventListener("input", tampilkan);
  input.addEventListener("focus", tampilkan);
  input.addEventListener("keydown", function (e) {
    if (e.key == "ArrowDown" || e.key == "ArrowUp") {
      e.preventDefault();
      tandai(pilih + (e.key == "ArrowDown" ? 1 : -1));
    } else if (e.key == "Enter") {
      e.preventDefault();
      if (tampil.length) {
        buka(tampil[pilih].data);
      }
    } else if (e.key == "Escape" || e.key == "Tab") {
      tutup();
    }
  });
  document.addEventListener("click", function (e) {
    if (!hasil.contains(e.target) && !input.parentNode.contains(e.target)) {
      tutup();
    }
  }, true);
});
