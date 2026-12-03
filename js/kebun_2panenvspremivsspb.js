/* Laporan Kegiatan Panen vs Premi Pemanen vs SPB (pola js/kebun_2pemeliharaan.js) */
var tujuanPanenPremiSpb = 'kebun_slave_2panenvspremivsspb';

function showheader() {
	if (document.getElementById('tableheader').style.display == "none") {
		document.getElementById('tableheader').style.display = "block";
		document.getElementById('showhead').innerHTML = "Hide Filter";
		document.getElementById('tombolexport').style.display = "none";
	} else {
		document.getElementById('tableheader').style.display = "none";
		document.getElementById('tombolexport').style.display = "block";
		document.getElementById('showhead').innerHTML = "Show Filter";
	}
}

function ubahTglPanenPremiSpb(tgl) {
	/* dd-mm-yyyy -> Date */
	if (!/^\d{2}-\d{2}-\d{4}$/.test(tgl)) {
		return null;
	}
	var d = new Date(tgl.substr(6, 4), parseInt(tgl.substr(3, 2), 10) - 1, tgl.substr(0, 2));
	return isNaN(d.getTime()) ? null : d;
}

/* periode yyyy-mm -> tanggal awal dan akhir (dd-mm-yyyy) */
function rentangPeriodePanenPremiSpb(prd) {
	if (!/^\d{4}-\d{2}$/.test(prd)) {
		return null;
	}
	var th = parseInt(prd.substr(0, 4), 10);
	var bl = parseInt(prd.substr(5, 2), 10);
	if (bl < 1 || bl > 12) {
		return null;
	}
	var akhir = new Date(th, bl, 0).getDate();
	return {
		awal: '01-' + prd.substr(5, 2) + '-' + prd.substr(0, 4),
		akhir: (akhir < 10 ? '0' : '') + akhir + '-' + prd.substr(5, 2) + '-' + prd.substr(0, 4)
	};
}

/* periode dipilih -> Tgl Panen diisi tanggal awal dan akhir periode */
function periodePanenPremiSpb(i) {
	var rg = rentangPeriodePanenPremiSpb(document.getElementById('periode' + i).value);
	if (rg == null) {
		return;
	}
	document.getElementById('tgl1' + i).value = rg.awal;
	document.getElementById('tgl2' + i).value = rg.akhir;
}

function validasiPanenPremiSpb(i) {
	var unit = document.getElementById('kdUnit' + i).value;
	var tgl1 = document.getElementById('tgl1' + i).value;
	var tgl2 = document.getElementById('tgl2' + i).value;
	if (unit == '') {
		alert('Kebun tidak boleh kosong');
		return false;
	}
	var periode = document.getElementById('periode' + i).value;
	if (rentangPeriodePanenPremiSpb(periode) == null) {
		alert('Periode tidak boleh kosong');
		return false;
	}
	var kelompok = document.getElementById('kelompok' + i);
	if (kelompok && ['tanggal', 'karyawan', 'nospb'].indexOf(kelompok.value) < 0) {
		alert('Pilihan subtotal tidak valid');
		return false;
	}
	if (tgl1 == '' || tgl2 == '') {
		alert('Tanggal panen tidak boleh kosong');
		return false;
	}
	var d1 = ubahTglPanenPremiSpb(tgl1);
	var d2 = ubahTglPanenPremiSpb(tgl2);
	if (d1 == null || d2 == null) {
		alert('Format tanggal tidak valid');
		return false;
	}
	if (d1 > d2) {
		alert('Tanggal pertama tidak boleh lebih besar dari tanggal kedua');
		return false;
	}
	var blnPeriode = periode.substr(5, 2) + '-' + periode.substr(0, 4);
	if (tgl1.substr(3, 7) != blnPeriode || tgl2.substr(3, 7) != blnPeriode) {
		alert('Tgl Panen harus di dalam periode ' + periode);
		return false;
	}
	var hari = Math.round((d2 - d1) / 86400000) + 1;
	if (hari > 31) {
		alert('Rentang tanggal maksimal 31 hari');
		return false;
	}
	return true;
}

function paramStrPanenPremiSpb(arr) {
	var p = arr.split('##');
	var s = '';
	for (var i = 1; i < p.length; i++) {
		s += (i == 1 ? '' : '&') + p[i] + '=' + encodeURIComponent(getValue(p[i]));
	}
	return s;
}

/* isi divisi setelah kebun dipilih */
function getDivisiPanenPremiSpb(i) {
	var kdUnit = document.getElementById('kdUnit' + i).value;
	if (kdUnit == '') {
		document.getElementById('divisi' + i).innerHTML = "<option value=''></option>";
		jQuery('#divisi' + i).val('').trigger('change');
		return;
	}
	var param = 'kdUnit=' + kdUnit + '&proses=getdivisi';
	post_response_text('slave_option.php', param, respon);
	function respon() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alert(con.responseText);
				} else {
					document.getElementById('divisi' + i).innerHTML = con.responseText;
					jQuery('#divisi' + i).val('').trigger('change');
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function previewPanenPremiSpb(i, arr) {
	if (!validasiPanenPremiSpb(i)) {
		return;
	}
	zPreview(tujuanPanenPremiSpb, arr, 'printContainer');
	showheader();
}

function excelPanenPremiSpb(ev, i, arr) {
	if (!validasiPanenPremiSpb(i)) {
		return;
	}
	zExcel(ev, tujuanPanenPremiSpb + '.php', arr);
}

function pdfPanenPremiSpb(i, arr) {
	if (!validasiPanenPremiSpb(i)) {
		return;
	}
	var src = tujuanPanenPremiSpb + '.php?proses=pdf&' + paramStrPanenPremiSpb(arr) + '#zoom=page-width';
	alertify.popuppdf("PDF", "<iframe frameborder=0 style='width:100%;height:90%;overflow:none' src='" + src + "'></iframe>").set({'title': 'Kegiatan Panen vs Premi Pemanen vs SPB', 'resizable': true, 'overflow': false}).resizeTo('90%', '90%');
}

function batalPanenPremiSpb(i) {
	/* kembali ke periode terakhir beserta tanggal awal dan akhirnya */
	var elPeriode = document.getElementById('periode' + i);
	if (elPeriode.options.length > 0) {
		jQuery('#periode' + i).val(elPeriode.options[0].value).trigger('change.select2');
	}
	periodePanenPremiSpb(i);
	jQuery('#kdUnit' + i).val('').trigger('change.select2');
	document.getElementById('divisi' + i).innerHTML = "<option value=''></option>";
	jQuery('#divisi' + i).val('').trigger('change.select2');
	jQuery('#statusposting' + i).val('semua').trigger('change.select2');
	if (document.getElementById('selisihsaja' + i)) {
		jQuery('#selisihsaja' + i).val('0').trigger('change.select2');
	}
	if (document.getElementById('kelompok' + i)) {
		jQuery('#kelompok' + i).val('tanggal').trigger('change.select2');
	}
	document.getElementById('printContainer').innerHTML = '';
}

/* rincian no transaksi per tanggal-blok */
function detailPanenPremiSpb(blok, tgl, statusposting) {
	var param = 'blok=' + encodeURIComponent(blok) + '&tgl=' + encodeURIComponent(tgl)
		+ '&statusposting=' + encodeURIComponent(statusposting);
	var src = 'kebun_slave_2panenvspremivsspb_detail.php?' + param;
	alertify.popuppdf("Detail", "<iframe frameborder=0 style='width:100%;height:95%;overflow:auto' src='" + src + "'></iframe>").set({'title': 'Rincian Transaksi Blok ' + blok + ' Tanggal ' + tgl, 'resizable': true, 'overflow': false}).resizeTo('85%', '85%');
}
/* kolom kiri tabel hasil (sel class bk1..bk3) tetap terlihat saat digeser ke kanan,
   dan header 2 tingkat tetap di atas. Hanya membaca posisi 3 sel header lalu menulis
   satu aturan CSS, supaya tetap ringan untuk ribuan baris. */
function bekukanKolomPanenPremiSpb() {
	var gaya = document.getElementById('gayaBekuPanenPremiSpb');
	if (!gaya) {
		gaya = document.createElement('style');
		gaya.id = 'gayaBekuPanenPremiSpb';
		document.getElementsByTagName('head')[0].appendChild(gaya);
	}
	var tabel = document.querySelector('#printContainer table[data-beku]');
	/* tabel sangat besar (lebih dari 2000 baris): kolom tidak dibekukan supaya browser tidak macet */
	if (!tabel || !tabel.tHead || !tabel.tBodies[0] || tabel.tBodies[0].rows.length > 2000) {
		gaya.textContent = '';
		return;
	}
	var css = '';
	for (var i = 1; i <= 3; i++) {
		var th = tabel.tHead.querySelector('th.bk' + i);
		if (!th) {
			break;
		}
		css += '#printContainer .bk' + i + '{position:sticky;left:' + th.offsetLeft + 'px;}';
	}
	css += '#printContainer tbody td.bk1,#printContainer tbody td.bk2,#printContainer tbody td.bk3{z-index:2;background:#AED6F1;}';
	css += '#printContainer thead th.bk1,#printContainer thead th.bk2,#printContainer thead th.bk3{z-index:5 !important;}';
	if (tabel.tHead.rows.length > 1) {
		css += '#printContainer thead tr:nth-child(2) th{top:' + tabel.tHead.rows[0].offsetHeight + 'px !important;}';
	}
	gaya.textContent = css;
}

(function () {
	function pasang() {
		var wadah = document.getElementById('printContainer');
		if (!wadah || !window.MutationObserver) {
			return;
		}
		new MutationObserver(function () {
			setTimeout(bekukanKolomPanenPremiSpb, 0);
		}).observe(wadah, {childList: true});
	}
	if (document.readyState == 'loading') {
		document.addEventListener('DOMContentLoaded', pasang);
	} else {
		pasang();
	}
})();
