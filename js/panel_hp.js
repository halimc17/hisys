/* Panel atas halaman transaksi di layar kecil: baris ikon (Buat Baru, List Data, ...) dan kotak Cari.
 * Dimuat di OPEN_BODY (lib/nangkoelib.php), tampilannya di style/responsive.css (.panelhp).
 * Hanya panel yang terpotong layar yang disusun ulang; panel yang sudah muat tidak disentuh.
 */
function kotakGeser(el) {
  while (el && !/auto|scroll/.test(getComputedStyle(el).overflowX)) {
    el = el.parentElement;
  }
  return el;
}

//tandai isi kotak Cari: "isian" = sel berisi input, "penuh" = sel tombol atau tabel di dalam tabel
function tandaiIsian(panel) {
  var sel = panel.querySelectorAll("table:not(.sortable) > tbody > tr > td");
  for (var i = 0; i < sel.length; i++) {
    if (
      sel[i].querySelector("table") ||
      (sel[i].querySelector("button") &&
        !sel[i].querySelector("input,select,textarea"))
    ) {
      sel[i].classList.add("penuh");
    } else if (sel[i].querySelector("input,select,textarea")) {
      sel[i].classList.add("isian");
    }
  }
}

function susunPanelHp() {
  var ikon = document.querySelectorAll(".delliconBig");
  var baris = [];
  for (var i = 0; i < ikon.length; i++) {
    var tr = ikon[i].closest("tr");
    if (tr && baris.indexOf(tr) < 0 && !tr.closest(".sortable")) {
      baris.push(tr);
    }
  }
  baris.forEach(function (tr) {
    var panel = tr.closest("table");
    panel.classList.remove("panelhp");
    if (!layarKecil() || !panel.offsetWidth) {
      return;
    }
    var kotak = kotakGeser(panel.parentElement);
    if (!kotak || kotak.scrollWidth <= kotak.clientWidth + 1) {
      return;
    }
    for (var i = 0; i < tr.cells.length; i++) {
      tr.cells[i].classList.toggle(
        "selikon",
        !!tr.cells[i].querySelector(".delliconBig"),
      );
    }
    tandaiIsian(tr);
    panel.classList.add("panelhp");
  });
}

window.addEventListener("load", susunPanelHp);
//keyboard HP juga memicu resize; susun ulang hanya kalau lebarnya berubah
var lebarPanelHp = window.innerWidth;
window.addEventListener("resize", function () {
  if (window.innerWidth != lebarPanelHp) {
    lebarPanelHp = window.innerWidth;
    susunPanelHp();
  }
});
