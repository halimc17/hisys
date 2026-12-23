/* Menu garis 3, dipakai semua tema: di layar kecil, dan di laptop kalau judul menu tidak muat sebaris.
 * Dimuat di OPEN_BODY (lib/nangkoelib.php), tombolnya di master_mainMenu.php, tampilannya di style/responsive.css.
 * Kalau judul menu muat sebaris, menu tetap memakai menuscript.js.
 */
//batas lebar layar kecil hanya diatur di responsive.css
function layarKecil() {
  return getComputedStyle(document.documentElement).getPropertyValue("--layar-kecil").trim() == "1";
}

//pilih menu biasa atau garis 3; dipanggil master_mainMenu.php sebelum menu digambar, lalu setiap lebar bar berubah (termasuk zoom)
function aturMenuHp() {
  var bar = document.getElementById("barmenu");
  var menu = document.getElementById("qm0");
  if (!bar || !menu) {
    return;
  }
  var ringkas = layarKecil();
  if (!ringkas) {
    //selalu diukur dalam bentuk menu biasa tanpa huruf tebal menu aktif, supaya hasilnya sama di semua halaman dan tidak bolak-balik
    bar.classList.remove("menuringkas");
    var lebar = 16; //cadangan untuk judul aktif yang hurufnya tebal
    for (var i = 0; i < menu.children.length; i++) {
      var judul = menu.children[i];
      if (judul.tagName != "A") {
        continue;
      }
      var aktif = judul.classList.contains("active");
      judul.classList.remove("active");
      var gaya = getComputedStyle(judul);
      lebar += judul.getBoundingClientRect().width + parseFloat(gaya.marginLeft) + parseFloat(gaya.marginRight);
      judul.classList.toggle("active", aktif);
    }
    ringkas = lebar > menu.clientWidth;
  }
  bar.classList.toggle("menuringkas", ringkas);
  bar.classList.remove("belumdiukur");
  if (!ringkas) {
    bukaTutupMenuHp(false);
  }
}

//tombol garis 3 terlihat = menu garis 3 dipakai
function menuHpAktif() {
  var tombol = document.getElementById("tombolmenuhp");
  return !!tombol && tombol.offsetWidth > 0;
}

function bukaTutupMenuHp(buka) {
  var kotak = document.getElementById("menuhp");
  var tombol = document.getElementById("tombolmenuhp");
  if (!kotak || !tombol) {
    return;
  }
  if (typeof buka == "undefined") {
    buka = !kotak.classList.contains("buka");
  }
  if (buka) {
    //buka cabang menu dari halaman yang sedang aktif
    var aktif = kotak.querySelectorAll("a.active");
    for (var i = 0; i < aktif.length; i++) {
      if (aktif[i].cdiv) {
        aktif[i].classList.add("buka");
        aktif[i].cdiv.classList.add("buka");
      }
    }
    kotak.classList.add("buka");
  } else {
    kotak.classList.remove("buka");
  }
  tombol.setAttribute("aria-expanded", buka ? "true" : "false");
}

window.addEventListener("load", function () {
  var kotak = document.getElementById("menuhp");
  var tombol = document.getElementById("tombolmenuhp");
  var menu = document.getElementById("qm0");
  if (!kotak || !tombol || !menu) {
    return;
  }
  //tandai menu yang punya submenu
  var link = menu.getElementsByTagName("a");
  for (var i = 0; i < link.length; i++) {
    if (link[i].cdiv) {
      link[i].classList.add("adasub");
    }
  }
  tombol.addEventListener("click", function (e) {
    bukaTutupMenuHp();
    //dibuka dari keyboard (Enter/spasi): langsung ke menu pertama
    if (e.detail === 0 && kotak.classList.contains("buka")) {
      link[0].focus();
    }
  });
  document.addEventListener("keydown", function (e) {
    if (e.key == "Escape" && kotak.classList.contains("buka")) {
      bukaTutupMenuHp(false);
      tombol.focus();
    }
  });
  //lebar bar berubah: jendela, zoom, atau munculnya scrollbar
  var bar = document.getElementById("barmenu");
  var lebarBar = bar.clientWidth;
  aturMenuHp();
  new ResizeObserver(function () {
    if (bar.clientWidth != lebarBar) {
      lebarBar = bar.clientWidth;
      aturMenuHp();
    }
  }).observe(bar);
  //menuscript.js membuka submenu lewat mouseover; di menu garis 3 diganti ketuk atau klik
  menu.addEventListener("mouseover", function (e) {
    if (menuHpAktif()) {
      e.stopPropagation();
    }
  }, true);
  menu.addEventListener("click", function (e) {
    if (!menuHpAktif()) {
      return;
    }
    var a = e.target;
    while (a && a !== menu && a.tagName != "A") {
      a = a.parentNode;
    }
    if (a && a.cdiv) {
      e.preventDefault();
      e.stopPropagation();
      var buka = !a.cdiv.classList.contains("buka");
      a.classList.toggle("buka", buka);
      a.cdiv.classList.toggle("buka", buka);
    } else if (a && a !== menu) {
      //menu yang dipilih langsung ditandai selama halamannya dimuat
      var aktif = menu.querySelectorAll("a.active");
      for (var i = 0; i < aktif.length; i++) {
        aktif[i].classList.remove("active");
      }
      a.classList.add("active");
    }
  }, true);
  //warna menu yang sedang ditekan; hilang begitu jari dilepas atau digeser
  function lepasTekan() {
    var tekan = menu.querySelectorAll("a.tekan");
    for (var i = 0; i < tekan.length; i++) {
      tekan[i].classList.remove("tekan");
    }
  }
  menu.addEventListener("pointerdown", function (e) {
    var a = e.target.closest("a");
    if (a && menuHpAktif()) {
      a.classList.add("tekan");
    }
  });
  ["pointerup", "pointercancel", "pointerleave"].forEach(function (nama) {
    menu.addEventListener(nama, lepasTekan);
  });
  //ketuk di luar menu untuk menutup; pointerdown karena Safari iPad tidak mengirim click dari area kosong
  document.addEventListener("pointerdown", function (e) {
    if (kotak.classList.contains("buka") && !kotak.contains(e.target) && !tombol.contains(e.target)) {
      bukaTutupMenuHp(false);
    }
  }, true);
});

//lonceng dan ikon user: di layar sentuh dibuka dan ditutup dengan ketuk; dengan mouse tetap memakai :hover di master_mainMenu.php
window.addEventListener("load", function () {
  var popup = document.querySelectorAll("#barmenu .useremailBody, #barmenu .useridentifyandlogoutBody");
  Array.prototype.forEach.call(popup, function (isi) {
    var ikon = isi.parentNode;
    ikon.addEventListener("click", function (e) {
      if (!isi.contains(e.target) && window.matchMedia("(pointer: coarse)").matches) {
        ikon.classList.toggle("buka");
      }
    });
    document.addEventListener("pointerdown", function (e) {
      if (!ikon.contains(e.target)) {
        ikon.classList.remove("buka");
      }
    }, true);
  });
});
