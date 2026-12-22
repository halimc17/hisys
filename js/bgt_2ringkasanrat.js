// Laporan Ringkasan RAT (PPP)
var tujuanRat = 'bgt_slave_2ringkasanrat.php';
var filterRat = ''; // filter yang sedang tampil, dipakai rincian supaya angkanya sama dengan tabel

$(document).ready(function () {
	$('.select2').select2({ dropdownAutoWidth: true });
	// kursor langsung di kotak cari saat dropdown dibuka, jQuery versi HISYS tidak melakukannya sendiri
	$(document).on('select2:open', function () {
		setTimeout(function () {
			var cari = document.querySelector('.select2-container--open .select2-search__field');
			if (cari) {
				cari.focus();
			}
		}, 0);
	});
	gantiJenisRat();
});

function gantiJenisRat() {
	var jenis = document.getElementById('jenis');
	var unit = document.getElementById('unit');
	unit.options.length = 0;
	if (jenis.selectedIndex < 0) {
		return;
	}
	var daftar = (jenis.options[jenis.selectedIndex].getAttribute('data-unit') || '').split('##');
	if (daftar.length > 1) {
		unit.options[0] = new Option('Semua', '');
	}
	for (var i = 0; i < daftar.length; i++) {
		var x = daftar[i].split('|');
		unit.options[unit.options.length] = new Option(x[0] + ' - ' + x[1], x[0]);
	}
	$(unit).trigger('change.select2');
}

function getFilterParamRat() {
	var tahun = document.getElementById('tahun').value;
	var jenis = document.getElementById('jenis').value;
	var unit = document.getElementById('unit').value;
	if (!/^20\d\d$/.test(tahun)) {
		alertify.alert('Info', 'Tahun Budget belum dipilih.');
		return null;
	}
	if (!/^(KEBUN|HOLDING|PABRIK|KANWIL)$/.test(jenis)) {
		alertify.alert('Info', 'Jenis budget belum dipilih.');
		return null;
	}
	return 'tahun=' + tahun + '&jenis=' + jenis + '&unit=' + encodeURIComponent(unit);
}

// Respons sukses diawali OK####. isSaveResponse() tidak dipakai karena nama akun/kegiatan bisa memuat kata yang ditolaknya.
function kirimRat(param, selesai) {
	post_response_text(tujuanRat, param, respog);
	function respog() {
		if (con.readyState == 4) {
			busy_off();
			if (con.status == 200) {
				var isi = con.responseText.replace(/^\s+/, '');
				if (isi.substr(0, 6) != 'OK####') {
					alertify.alert('Info', isi);
				} else {
					selesai(isi.substr(6));
				}
			} else {
				error_catch(con.status);
			}
		}
	}
}

function cariRat() {
	var param = getFilterParamRat();
	if (param === null) {
		return;
	}
	kirimRat('method=preview&' + param, function (isi) {
		filterRat = param;
		document.getElementById('hasilRat').innerHTML = '<div style="margin:0 0 8px 0;"><button class=mybutton onclick="pdfRat(1)" title="Ditambah rincian semua fase per akun dan kegiatan">PDF Lengkap</button></div>' + isi;
	});
}

function rincianRat(fase) {
	kirimRat('method=rincian&fase=' + encodeURIComponent(fase) + '&' + filterRat, function (isi) {
		alertify.popup('Rincian per Akun dan Kegiatan', "<div style='overflow:auto;height:100%;width:100%;'>" + isi + '</div>').set({ 'resizable': true, 'maximizable': true, 'overflow': false }).resizeTo('98%', '92%');
	});
}

function excelRat() {
	var param = getFilterParamRat();
	if (param === null) {
		return;
	}
	alertify.popup('Report Ms.Excel', "<iframe frameborder=0 style='width:100%;height:100%;overflow:none' src='" + tujuanRat + '?method=excel&' + param + "'></iframe>").set({ 'resizable': true, 'maximizable': true, 'overflow': false }).resizeTo('80%', '70%');
}

// lengkap = 1: ditambah rincian semua fase per akun dan kegiatan, tombolnya di atas hasil preview jadi memakai filter preview itu
function pdfRat(lengkap) {
	var param = lengkap ? filterRat : getFilterParamRat();
	if (param === null) {
		return;
	}
	alertify.popuppdf('PDF', "<iframe frameborder=0 style='width:100%;height:90%;overflow:none' src='" + tujuanRat + '?method=pdf&lengkap=' + (lengkap ? 1 : 0) + '&' + param + "#zoom=page-width'></iframe>").set({ 'resizable': true, 'maximizable': true, 'overflow': false }).resizeTo('90%', '90%');
}
