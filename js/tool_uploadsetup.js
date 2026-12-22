// Administrator > Tools, tab Upload, Riwayat Upload, dan Kelengkapan Data. Keterangan jenis data (infoUpload) dan daftar unit (unitUpload) ditulis oleh tool_admin.php
var tujuanUploadSetup = 'tool_slave_uploadsetup.php';
var sidikUpload = '';

function uploadEl(id) {
	return document.getElementById(id);
}

function uploadTeks(teks) {
	var d = document.createElement('div');
	d.textContent = teks;
	return d.innerHTML;
}

// nilai atau isi pilihan diganti lewat kode: tampilan select2 ikut diperbarui
function uploadSelect2(id) {
	if (window.jQuery && jQuery.fn.select2) {
		jQuery('#' + id).trigger('change.select2');
	}
}

function uploadJenis() {
	return uploadEl('upJenis').value;
}

// ganti jenis data: tampilkan pilihan yang diperlukan dan keterangannya
function uploadGantiJenis() {
	var info = infoUpload[uploadJenis()];
	var i, x;
	var bagian = document.querySelectorAll('[data-untuk=setup]');
	for (i = 0; i < bagian.length; i++) {
		bagian[i].style.display = info && info.setup ? '' : 'none';
	}
	bagian = document.querySelectorAll('[data-untuk=ubah]');
	for (i = 0; i < bagian.length; i++) {
		bagian[i].style.display = info && info.ubah && !info.setup ? '' : 'none';
	}
	uploadEl('upCaraTambah').checked = true;
	bagian = document.querySelectorAll('[data-langkah]');
	for (i = 0; i < bagian.length; i++) {
		bagian[i].classList.toggle('upMati', !info);
	}
	uploadEl('filex').value = '';
	uploadEl('filex').accept = info && info.setup ? '.xlsx' : '.xlsx,.csv';
	uploadGantiFile();
	uploadEl('upKotakInfo').style.display = info ? '' : 'none';
	if (!info) {
		return;
	}
	x = '<h4>' + uploadTeks(info.nama) + ' <small style="font-weight:normal">' + uploadTeks(info.grup) + '</small></h4>' + uploadTeks(info.ringkas) + '<ul style="margin:8px 0 0 18px;padding:0;line-height:20px"><li><b>Saat disimpan:</b> ' + uploadTeks(info.cara) + '</li>';
	for (i = 0; i < info.catatan.length; i++) {
		x += '<li>' + uploadTeks(info.catatan[i]) + '</li>';
	}
	if (info.menu) {
		x += '<li>Hasilnya bisa dilihat di menu ' + uploadTeks(info.menu) + '.</li>';
	}
	x += '</ul>';
	if (info.kolom) {
		x += '<details style="margin-top:8px"><summary style="cursor:pointer">Lihat kolom yang diisi</summary><div style="overflow:auto"><table class=sortable cellspacing=1 cellpadding=4 border=0 style="margin-top:6px"><thead><tr class=rowheader><td>Kolom</td><td>Wajib</td><td>Contoh</td><td>Keterangan</td></tr></thead><tbody>';
		for (i = 0; i < info.kolom.length; i++) {
			var k = info.kolom[i];
			x += '<tr class=rowcontent><td>' + uploadTeks(k[0]) + '</td><td align=center>' + (k[2] == 2 ? 'Baris pertama' : (k[2] ? 'Ya' : '')) + '</td><td>' + uploadTeks(k[3]) + '</td><td>' + uploadTeks(k[4]) + '</td></tr>';
		}
		x += '</tbody></table></div></details>';
	}
	uploadEl('upInfo').innerHTML = x;
}

function uploadGantiFile() {
	var file = uploadEl('filex').files[0];
	var info = infoUpload[uploadJenis()];
	uploadEl('upNamaFile').innerHTML = file ? '<b>' + uploadTeks(file.name) + '</b><br><small>Klik untuk mengganti file</small>' : '<b>Klik untuk pilih file</b>, atau seret file ke sini<br><small>' + (info && !info.setup ? 'Excel (.xlsx) atau CSV' : 'Excel (.xlsx)') + ', maksimal 10 MB</small>';
	uploadEl('upLepas').classList.toggle('upAda', !!file);
	uploadReset();
}

function uploadCocok(cari, data) {
	var kata = jQuery.trim(cari.term || '').toLowerCase();
	if (kata == '' || (data.text || '').toLowerCase().indexOf(kata) >= 0) {
		return data;
	}
	var isi = jQuery.grep(data.children || [], function (a) {
		return a.text.toLowerCase().indexOf(kata) >= 0;
	});
	return isi.length > 0 ? jQuery.extend({}, data, { children: isi }) : null;
}

// file boleh diseret ke kotak
function uploadSiap() {
	var kotak = uploadEl('upLepas');
	if (!kotak) {
		return;
	}
	uploadGantiFile();
	// select2 pilihan data dipasang di sini karena pencariannya juga membaca nama kelompok, misalnya "tahap 1"
	if (window.jQuery && jQuery.fn.select2) {
		jQuery('#upJenis, #upCariJenis').select2({ dropdownAutoWidth: true, matcher: uploadCocok });
	}
	// isi tab dimuat saat tabnya dibuka
	uploadEl('tabFRM2').addEventListener('click', function () {
		uploadRiwayat();
	});
	uploadEl('tabFRM3').addEventListener('click', function () {
		if (uploadEl('upKelengkapan').innerHTML == '') {
			uploadKelengkapan();
		}
	});
	kotak.addEventListener('dragover', function (e) {
		e.preventDefault();
		kotak.classList.add('upSeret');
	});
	kotak.addEventListener('dragleave', function () {
		kotak.classList.remove('upSeret');
	});
	kotak.addEventListener('drop', function (e) {
		e.preventDefault();
		kotak.classList.remove('upSeret');
		if (e.dataTransfer.files.length > 0) {
			uploadEl('filex').files = e.dataTransfer.files;
			uploadGantiFile();
		}
	});
}
document.addEventListener('DOMContentLoaded', uploadSiap);

function uploadKelengkapan() {
	var data = new FormData();
	data.append('method', 'kelengkapan');
	uploadEl('upKelengkapan').innerHTML = 'Sedang dihitung...';
	uploadKirim(tujuanUploadSetup, data, function (teks) {
		var isi = uploadRespon(teks);
		uploadEl('upKelengkapan').innerHTML = isi === null ? 'Belum bisa ditampilkan. Silakan coba lagi.' : isi;
	});
}

// klik kotak di dashboard: langsung siap upload data itu untuk PT tersebut
function uploadPilih(jenis, pt) {
	uploadEl('upJenis').value = jenis;
	uploadSelect2('upJenis');
	uploadGantiJenis();
	if (infoUpload[jenis].setup) {
		uploadEl('upPT').value = pt;
		uploadSelect2('upPT');
		uploadGantiPT();
	}
	uploadEl('tabFRM1').click();
	uploadEl('contentFRM1').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function uploadGantiPT() {
	var pilih = uploadEl('upUnit');
	var daftar = unitUpload[uploadEl('upPT').value] || [];
	pilih.options.length = 0;
	pilih.options[0] = new Option('Semua unit', '');
	for (var i = 0; i < daftar.length; i++) {
		pilih.options[i + 1] = new Option(daftar[i][0] + ' - ' + daftar[i][1], daftar[i][0]);
	}
	uploadSelect2('upUnit');
	uploadReset();
}

// pilihan atau file berubah: hasil preview lama tidak berlaku lagi
function uploadReset() {
	sidikUpload = '';
	uploadEl('upSimpan').disabled = true;
	uploadEl('upHasil').innerHTML = '';
	uploadEl('upKotakHasil').style.display = 'none';
	uploadTutupPopup();
	uploadEl('upPopupIsi').innerHTML = '';
}

function uploadTutupPopup() {
	uploadEl('upPopup').style.display = 'none';
}

function uploadBukaPopup() {
	var p = uploadEl('upPopup');
	if (p.parentNode !== document.body) { // keluar dari tab supaya tetap tampil di atas halaman
		document.body.appendChild(p);
	}
	uploadEl('upPopupSimpan').style.display = sidikUpload == '' ? 'none' : '';
	uploadEl('upPopup').style.display = 'block';
}

function uploadData(method) {
	var jenis = uploadJenis();
	if (!infoUpload[jenis]) {
		alertify.alert('Info', 'Pilih jenis data dulu.');
		return null;
	}
	if (infoUpload[jenis].setup && uploadEl('upPT').value == '') {
		alertify.alert('Info', 'Pilih PT dulu.');
		return null;
	}
	var data = new FormData();
	data.append('method', method);
	data.append('jenis', jenis);
	data.append('pt', infoUpload[jenis].setup ? uploadEl('upPT').value : '');
	data.append('unit', infoUpload[jenis].setup ? uploadEl('upUnit').value : '');
	data.append('cara', infoUpload[jenis].ubah && uploadEl('upCaraUbah').checked ? 'ubah' : 'tambah');
	return data;
}

function uploadFile() {
	var file = uploadEl('filex').files[0];
	if (!file) {
		alertify.alert('Info', 'Pilih file dulu.');
		return null;
	}
	var boleh = infoUpload[uploadJenis()].setup ? /\.xlsx$/i : /\.(xlsx|csv)$/i;
	if (!boleh.test(file.name)) {
		alertify.alert('Info', infoUpload[uploadJenis()].setup ? 'Pakai file Excel .xlsx dari template.' : 'Pakai file Excel .xlsx atau CSV.');
		return null;
	}
	if (file.size <= 0 || file.size > 10485760) {
		alertify.alert('Info', 'Ukuran file maksimal 10 MB.');
		return null;
	}
	return file;
}

function uploadKirim(tujuan, data, selesai) {
	var req = new XMLHttpRequest();
	busy_on();
	req.open('POST', tujuan, true);
	req.onload = function () {
		busy_off();
		if (req.status == 200) {
			selesai(req.responseText.replace(/^\s+/, ''));
		} else {
			selesai(null);
			error_catch(req.status);
		}
	};
	req.onerror = function () {
		busy_off();
		selesai(null);
		alertify.alert('Info', 'Koneksi ke server terputus. Silakan coba lagi.');
	};
	req.send(data);
}

// Respons sukses selalu diawali OK####. isSaveResponse() tidak dipakai karena isi Excel bisa memuat kata "gagal" dsb.
function uploadRespon(teks) {
	if (teks === null) {
		return null;
	}
	if (teks.substr(0, 6) != 'OK####') {
		alertify.alert('Info', teks);
		return null;
	}
	return teks.substr(6);
}

// Diunduh lewat XHR supaya pesan penolakan dari server tetap tampil sebagai alert
function uploadTemplate() {
	var data = uploadData('template');
	if (!data) {
		return;
	}
	var req = new XMLHttpRequest();
	busy_on();
	req.open('POST', tujuanUploadSetup, true);
	req.responseType = 'blob';
	req.onload = function () {
		busy_off();
		if (req.status != 200) {
			error_catch(req.status);
			return;
		}
		if ((req.getResponseHeader('Content-Type') || '').indexOf('spreadsheetml') < 0) {
			var baca = new FileReader();
			baca.onload = function () {
				uploadRespon(baca.result.replace(/^\s+/, ''));
			};
			baca.readAsText(req.response);
			return;
		}
		var nama = /filename="([^"]+)"/.exec(req.getResponseHeader('Content-Disposition') || '');
		var a = document.createElement('a');
		a.href = URL.createObjectURL(req.response);
		a.download = nama ? nama[1] : 'Template.xlsx';
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		setTimeout(function () {
			URL.revokeObjectURL(a.href);
		}, 10000);
	};
	req.onerror = function () {
		busy_off();
		alertify.alert('Info', 'Koneksi ke server terputus. Silakan coba lagi.');
	};
	req.send(data);
}

function uploadPreview() {
	var data = uploadData('preview');
	var file = data ? uploadFile() : null;
	if (!file) {
		return;
	}
	uploadReset();
	data.append('filex', file);
	uploadKirim(tujuanUploadSetup, data, function (teks) {
		var isi = uploadRespon(teks);
		if (isi === null) {
			return;
		}
		// jumlah salah (-1 = tidak ada perubahan)####sidik file####tampilan
		var a = isi.indexOf('####');
		var b = isi.indexOf('####', a + 4);
		uploadEl('upPopupIsi').innerHTML = isi.substring(b + 4);
		if (parseInt(isi.substring(0, a), 10) === 0) {
			sidikUpload = isi.substring(a + 4, b);
			uploadEl('upSimpan').disabled = false;
		}
		uploadBukaPopup();
	});
}

function uploadSaring() {
	var aksi = uploadEl('upSaring').value;
	var baris = uploadEl('upPopupIsi').querySelectorAll('tr[data-aksi]');
	for (var i = 0; i < baris.length; i++) {
		baris[i].style.display = aksi == '' || baris[i].getAttribute('data-aksi') == aksi ? '' : 'none';
	}
}

function uploadSimpan() {
	var data = uploadData('simpan');
	var file = data ? uploadFile() : null;
	if (!file) {
		return;
	}
	if (sidikUpload == '') {
		alertify.alert('Info', 'Klik Preview dulu dan pastikan tidak ada baris salah.');
		return;
	}
	var info = infoUpload[uploadJenis()];
	var cara = info.setup ? 'Baris <b>Baru</b> ditambahkan dan baris <b>Diubah</b> mengubah data yang ada, sesuai hasil Preview.' : (info.ubah && uploadEl('upCaraUbah').checked ? 'Data yang sudah ada <b>ikut diubah</b> sesuai hasil Preview.' : 'Hanya menambah. Data yang sudah ada tidak disentuh.');
	uploadTutupPopup();
	alertify.confirm('Simpan', '<b>' + uploadTeks(info.nama) + '</b><br>' + cara + '<br><br>Simpan sekarang?', function () {
		uploadEl('upSimpan').disabled = true;
		data.append('filex', file);
		data.append('sidik', sidikUpload);
		uploadKirim(tujuanUploadSetup, data, function (teks) {
			var isi = uploadRespon(teks);
			if (isi === null) {
				uploadEl('upSimpan').disabled = false;
				return;
			}
			sidikUpload = '';
			uploadEl('upPopupIsi').innerHTML = '';
			uploadSelesai(isi);
			halRiwayat = 0;
			uploadEl('upKelengkapan').innerHTML = ''; // dihitung ulang saat tabnya dibuka
		});
	}, function () { });
}

// tanpa isian halaman = kembali ke halaman terakhir yang dibuka
var halRiwayat = 0;
function uploadRiwayat(hal) {
	if (hal !== undefined) {
		halRiwayat = hal;
	}
	var data = new FormData();
	data.append('method', 'riwayat');
	data.append('carijenis', uploadEl('upCariJenis').value);
	data.append('cari', uploadEl('upCari').value);
	data.append('dari', uploadEl('upDari').value);
	data.append('sampai', uploadEl('upSampai').value);
	data.append('hal', halRiwayat);
	uploadKirim(tujuanUploadSetup, data, uploadIsiRiwayat);
}

function uploadIsiRiwayat(teks) {
	var isi = uploadRespon(teks);
	if (isi !== null) {
		uploadEl('upRiwayat').innerHTML = isi;
	}
}

function uploadRincian(id, hal) {
	var aksi = uploadEl('upAksiRincian');
	var data = new FormData();
	data.append('method', 'rincian');
	data.append('id', id);
	data.append('aksi', aksi ? aksi.value : '');
	data.append('hal', hal);
	uploadKirim(tujuanUploadSetup, data, uploadIsiRiwayat);
}

function uploadBatal(id) {
	alertify.confirm('Batalkan upload', 'Data yang ditambahkan upload ini dihapus, dan nilai yang diubah dikembalikan seperti sebelumnya.<br>Ditolak bila datanya sudah berubah lagi, sudah dipakai, atau periodenya sudah ditutup.<br><br>Batalkan upload ini?', function () {
		var data = new FormData();
		data.append('method', 'batal');
		data.append('id', id);
		uploadKirim(tujuanUploadSetup, data, function (teks) {
			var isi = uploadRespon(teks);
			if (isi !== null) {
				alertify.success(isi);
				uploadEl('upKelengkapan').innerHTML = '';
				uploadRiwayat();
			}
		});
	}, function () { });
}

function uploadSelesai(pesan) {
	uploadEl('filex').value = '';
	uploadGantiFile();
	uploadEl('upKotakHasil').style.display = '';
	uploadEl('upHasil').innerHTML = "<div class='upPesan upBenar'>" + pesan + '</div>';
}
