// Upload Budget dari Excel (PPP)
var tujuanUpload = 'bgt_slave_uploadexcel.php';
var sidikFile = '';
var dilihat = null; // tahun, unit, jenis yang sedang dikerjakan di Rincian unit atau form Baru
var formUbah = null; // isi form ubah dari slave

// Halaman punya tiga bagian: form Upload Excel, kotak kerja (Baru, form, Rincian unit), dan daftar
function tampilBagian(upload, kerja, daftar) {
	document.getElementById('formUpload').style.display = upload ? 'block' : 'none';
	document.getElementById('kotakKerja').style.display = kerja ? 'block' : 'none';
	document.getElementById('kotakHasil').style.display = (upload || daftar) ? '' : 'none';
	document.getElementById('hasilPreview').style.display = upload ? 'block' : 'none';
	document.getElementById('daftarBudget').style.display = daftar ? 'block' : 'none';
}

function uploadBaru() {
	tampilBagian(true, false, false);
	document.getElementById('fileBudget').value = '';
	// user yang hanya punya satu jenis tidak perlu memilih
	var jenis = document.getElementById('jenisBudget');
	jenis.selectedIndex = jenis.options.length == 2 ? 1 : 0;
	gantiJenis();
}

function gantiJenis() {
	var jenis = document.getElementById('jenisBudget');
	var unit = jenis.options[jenis.selectedIndex].getAttribute('data-unit') || '';
	document.getElementById('unitJenis').textContent = unit || '-';
	// pilihan unit untuk template
	var daftar = unit == '' ? [] : unit.split(', ');
	var pilih = document.getElementById('unitTemplate');
	pilih.options.length = 0;
	if (daftar.length != 1) {
		pilih.options[0] = new Option('Semua unit', '');
	}
	for (var i = 0; i < daftar.length; i++) {
		pilih.options[pilih.options.length] = new Option(daftar[i], daftar[i]);
	}
	segarkanSelect2();
	gantiFile();
	cekTemplate();
}

// Budget tahun dan unit itu sudah ada isinya atau belum, menentukan pilihan template Terisi atau Kosong
var urutCek = 0;
function cekTemplate() {
	var tahun = document.getElementById('tahunBudget').value, jenis = document.getElementById('jenisBudget').value;
	var urut = ++urutCek;
	document.getElementById('pilihTemplate').style.display = 'none';
	document.getElementById('templateKosong').checked = true;
	if (!/^20\d\d$/.test(tahun) || jenis == '') {
		return;
	}
	var data = new FormData();
	data.append('method', 'cektemplate');
	data.append('tahun', tahun);
	data.append('jenis', jenis);
	data.append('unit', document.getElementById('unitTemplate').value);
	var req = new XMLHttpRequest();
	req.open('POST', tujuanUpload, true);
	req.onload = function () {
		var isi = req.responseText.replace(/^\s+/, '');
		// jawaban lama dilewati bila tahun, jenis, atau unit sudah diganti lagi
		if (urut != urutCek || req.status != 200 || isi.substr(0, 6) != 'OK####') {
			return;
		}
		isi = isi.split('####');
		var ada = isi[1], belum = isi[2], bisa = ada != '' && jenis != 'PABRIK', ket;
		if (ada == '') {
			ket = 'Budget ' + tahun + ' belum diisi, jadi hanya tersedia template kosong.';
		} else if (!bisa) {
			ket = 'Template terisi belum tersedia untuk jenis Pabrik.';
		} else {
			ket = 'Yang sudah ada datanya: ' + ada + '.' + (belum == '' ? '' : ' Belum ada data, tidak ikut di template terisi: ' + belum + '.')
				+ '<br>Hati-hati: saat disimpan, isi file mengganti semua data lama unit yang ada di file.';
		}
		document.getElementById('templateTerisi').disabled = !bisa;
		document.getElementById('labelTerisi').style.color = bisa ? '' : '#888';
		document.getElementById(bisa ? 'templateTerisi' : 'templateKosong').checked = true;
		document.getElementById('ketTemplate').innerHTML = ket;
		document.getElementById('pilihTemplate').style.display = 'block';
	};
	req.send(data);
}

function unduhTemplate() {
	var tahun = ambilTahun();
	if (!tahun) {
		return;
	}
	var jenis = ambilJenis();
	if (!jenis) {
		return;
	}
	unduhExcel('template', tahun, document.getElementById('unitTemplate').value, jenis, document.getElementById('templateTerisi').checked ? 1 : 0);
}

// Diunduh lewat XHR supaya pesan penolakan dari server tetap tampil sebagai alert
function unduhExcel(method, tahun, unit, jenis, terisi) {
	var data = new FormData();
	data.append('method', method);
	data.append('tahun', tahun);
	data.append('jenis', jenis);
	data.append('unit', unit);
	data.append('terisi', terisi || 0);
	var req = new XMLHttpRequest();
	busy_on();
	req.open('POST', tujuanUpload, true);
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
				bacaRespon(baca.result);
			};
			baca.readAsText(req.response);
			return;
		}
		var nama = /filename="([^"]+)"/.exec(req.getResponseHeader('Content-Disposition') || '');
		var a = document.createElement('a');
		a.href = URL.createObjectURL(req.response);
		a.download = nama ? nama[1] : 'Budget.xlsx';
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		setTimeout(function () {
			URL.revokeObjectURL(a.href);
		}, 10000);
	};
	req.onerror = function () {
		busy_off();
		error_catch(req.status);
	};
	req.send(data);
}

function ambilTahun() {
	var tahun = document.getElementById('tahunBudget').value;
	if (!/^20\d\d$/.test(tahun)) {
		alertify.alert('Info', 'Tahun Budget harus 4 angka, contoh: ' + (new Date().getFullYear() + 1) + '.');
		return null;
	}
	return tahun;
}

function ambilJenis() {
	var jenis = document.getElementById('jenisBudget').value;
	if (!/^(KEBUN|HOLDING|PABRIK|KANWIL)$/.test(jenis)) {
		alertify.alert('Info', 'Jenis budget belum dipilih.');
		return null;
	}
	return jenis;
}

function gantiFile() {
	sidikFile = '';
	document.getElementById('btnSimpan').disabled = true;
	document.getElementById('hasilPreview').innerHTML = '';
	document.getElementById('kotakHasil').style.display = 'none';
}

function ambilFile() {
	var file = document.getElementById('fileBudget').files[0];
	if (!file) {
		alertify.alert('Info', 'File belum dipilih.');
		return null;
	}
	if (!/\.xlsx$/i.test(file.name)) {
		alertify.alert('Info', 'Format file harus .xlsx');
		return null;
	}
	if (file.size <= 0 || file.size > 10485760) {
		alertify.alert('Info', 'Ukuran file maksimal 10 MB.');
		return null;
	}
	return file;
}

// Respons sukses selalu diawali OK####. isSaveResponse() tidak dipakai karena isi Excel bisa memuat kata "gagal" dsb.
function bacaRespon(teks) {
	teks = teks.replace(/^\s+/, '');
	if (teks.substr(0, 6) != 'OK####') {
		alertify.alert('Info', teks);
		return null;
	}
	return teks.substr(6);
}

function kirimFile(method, file, selesai) {
	var data = new FormData();
	data.append('method', method);
	data.append('tahun', document.getElementById('tahunBudget').value);
	data.append('jenis', document.getElementById('jenisBudget').value);
	data.append('sidik', sidikFile);
	data.append('file', file);
	var req = createXMLHttpRequest();
	busy_on();
	req.open('POST', tujuanUpload, true);
	req.onreadystatechange = function () {
		if (req.readyState == 4) {
			busy_off();
			if (req.status == 200) {
				selesai(bacaRespon(req.responseText));
			} else {
				selesai(null);
				error_catch(req.status);
			}
		}
	};
	req.send(data);
}

function previewUpload() {
	if (!ambilTahun() || !ambilJenis()) {
		return;
	}
	var file = ambilFile();
	if (!file) {
		return;
	}
	gantiFile();
	kirimFile('preview', file, function (isi) {
		if (isi === null) {
			return;
		}
		// jumlah kesalahan####sidik file####tabel
		var a = isi.indexOf('####');
		var b = isi.indexOf('####', a + 4);
		var salah = parseInt(isi.substring(0, a), 10);
		document.getElementById('kotakHasil').style.display = '';
		document.getElementById('hasilPreview').innerHTML = isi.substring(b + 4);
		gambarGrafik(document.getElementById('hasilPreview'));
		if (salah === 0) {
			sidikFile = isi.substring(a + 4, b);
			document.getElementById('btnSimpan').disabled = false;
		}
	});
}

function simpanUpload() {
	if (!ambilTahun() || !ambilJenis()) {
		return;
	}
	var file = ambilFile();
	if (!file) {
		return;
	}
	if (sidikFile == '') {
		alertify.alert('Info', 'Klik Preview dulu dan pastikan tidak ada baris merah.');
		return;
	}
	var pilih = document.getElementById('jenisBudget');
	alertify.confirm('Simpan', 'Budget ' + pilih.options[pilih.selectedIndex].text + ' tahun ' + ambilTahun() + ' untuk unit yang ada di file akan diganti, termasuk yang diinput dan diubah di sistem. Data jenis lain tidak berubah. Lanjutkan?',
		function () {
			document.getElementById('btnSimpan').disabled = true;
			kirimFile('simpan', file, function (isi) {
				if (isi === null) {
					document.getElementById('btnSimpan').disabled = false;
					return;
				}
				alertify.alert('Info', isi);
				daftarUpload();
			});
		},
		function () { }
	);
}

function saringBaris() {
	var hanya = document.getElementById('hanyamasalah').checked;
	var baris = document.getElementById('hasilPreview').querySelectorAll('tr[data-jenis=biasa]');
	for (var i = 0; i < baris.length; i++) {
		baris[i].style.display = hanya ? 'none' : '';
	}
}

function kirimPerintah(param, selesai) {
	post_response_text(tujuanUpload, param, respog);
	function respog() {
		if (con.readyState == 4) {
			busy_off();
			if (con.status == 200) {
				var isi = bacaRespon(con.responseText);
				if (isi !== null) {
					selesai(isi);
				}
			} else {
				error_catch(con.status);
			}
		}
	}
}

function daftarUpload() {
	tampilBagian(false, false, true);
	tutupForm();
	kirimPerintah('method=daftar', function (isi) {
		document.getElementById('daftarBudget').innerHTML = isi;
	});
}

// Tombol di daftar. Unit kosong = semua unit jenis itu yang punya data upload.
function paramTarik(tahun, unit, jenis) {
	return /^20\d\d$/.test(tahun) && /^([A-Z0-9]{4})?$/.test(unit) && /^(KEBUN|HOLDING|PABRIK|KANWIL)$/.test(jenis);
}

// Data tersimpan dalam format template, bisa direvisi lalu di-upload ulang
function tarikExcel(tahun, unit, jenis) {
	if (paramTarik(tahun, unit, jenis)) {
		unduhExcel('tarik', tahun, unit, jenis);
	}
}

// Excel Ringkasan: isi sama dengan Lihat (ringkasan + rincian), bukan template upload
function tarikExcelRingkas(tahun, unit, jenis) {
	if (paramTarik(tahun, unit, jenis)) {
		unduhExcel('excelringkas', tahun, unit, jenis);
	}
}

// lengkap = 1: ditambah rincian semua fase per akun dan kegiatan
function tarikPdf(tahun, unit, jenis, lengkap) {
	if (!paramTarik(tahun, unit, jenis)) {
		return;
	}
	alertify.popuppdf('PDF', "<iframe frameborder=0 style='width:100%;height:90%;overflow:none' src='" + tujuanUpload + '?method=pdf&tahun=' + tahun + '&unit=' + unit + '&jenis=' + jenis + '&lengkap=' + (lengkap ? 1 : 0) + "#zoom=page-width'></iframe>").set({ 'resizable': true, 'maximizable': true, 'overflow': false, 'autoReset': false }).resizeTo('90%', '90%');
}

// Tombol Excel dan PDF di kanan judul dashboard. Dipakai di popup Lihat dan tab Hasil.
function alatDasbor(tahun, unit, jenis) {
	// nilai sudah diperiksa paramTarik(), jadi aman ditulis di onclick
	var arg = "('" + tahun + "','" + unit + "','" + jenis + "'";
	function tombol(gambar, nama, judul, klik) {
		return '<button type=button onclick="' + klik + '" title="' + judul + '"><img src="images/' + gambar + '" alt="">' + nama + '</button>';
	}
	return '<style>div.alatDasbor{display:flex;gap:8px;}'
		+ 'div.alatDasbor button{display:inline-flex;align-items:center;gap:6px;height:30px;padding:0 12px;border:1px solid #B5C7DA;border-radius:6px;background:#FFFFFF;color:#24506F;white-space:nowrap;font:bold 12px Tahoma,Arial;cursor:pointer;}'
		+ 'div.alatDasbor button:hover{background:#E3EEF9;border-color:#24506F;}'
		+ 'div.alatDasbor img{width:16px;height:16px;object-fit:contain;mix-blend-mode:multiply;}</style>'
		+ tombol('excel.jpg', 'Excel Ringkasan', 'Ringkasan dan rincian seperti tampilan ini (bukan untuk upload ulang)', 'tarikExcelRingkas' + arg + ')')
		+ (jenis == 'PABRIK' ? '' : tombol('excel.jpg', 'Excel Template', 'Data tersimpan dalam format template, bisa direvisi lalu di-upload ulang', 'tarikExcel' + arg + ')'))
		+ tombol('pdf.jpg', 'PDF Ringkas', 'Dashboard tanpa rincian kegiatan', 'tarikPdf' + arg + ',0)')
		+ tombol('pdf.jpg', 'PDF Lengkap', 'Ditambah rincian semua fase per akun dan kegiatan', 'tarikPdf' + arg + ',1)');
}

// Dashboard data yang sudah tersimpan. autoReset dimatikan: bawaannya mengecilkan popup setiap ukuran jendela berubah, misalnya saat zoom.
function lihatUpload(tahun, unit, jenis) {
	if (!paramTarik(tahun, unit, jenis)) {
		return;
	}
	dilihat = { tahun: tahun, unit: unit, jenis: jenis };
	kirimPerintah('method=lihat&tahun=' + encodeURIComponent(tahun) + '&unit=' + encodeURIComponent(unit) + '&jenis=' + encodeURIComponent(jenis), function (isi) {
		isi = isi.replace('<div class=alatDasbor></div>', '<div class=alatDasbor>' + alatDasbor(tahun, unit, jenis) + '</div>');
		alertify.popup('Lihat Budget', "<div id=dasborBudget style='overflow:auto;height:100%;width:100%;'>" + isi + '</div>').set({ 'resizable': true, 'maximizable': true, 'overflow': false, 'autoReset': false }).resizeTo('98%', '92%');
		// digambar setelah popup tampil, sebelum itu lebarnya belum ada
		setTimeout(function () {
			gambarGrafik(document.getElementById('dasborBudget'));
		}, 300);
	});
}

// Grafik batang per bulan, datanya dititipkan slave di atribut data-grafik
function gambarGrafik(wadah) {
	if (!wadah || typeof Chart == 'undefined') {
		return;
	}
	var kanvas = wadah.querySelectorAll('canvas[data-grafik]');
	for (var i = 0; i < kanvas.length; i++) {
		var data = JSON.parse(kanvas[i].getAttribute('data-grafik'));
		new Chart(kanvas[i].getContext('2d'), {
			type: 'bar',
			data: { labels: data.bulan, datasets: [{ data: data.isi, backgroundColor: '#2A78D6', hoverBackgroundColor: '#1C5CAB' }] },
			options: {
				maintainAspectRatio: false,
				legend: { display: false },
				tooltips: { displayColors: false, callbacks: { label: labelGrafik(data.satuan) } },
				scales: {
					xAxes: [{ maxBarThickness: 28, gridLines: { display: false } }],
					yAxes: [{ gridLines: { color: '#E5E5E5' }, ticks: { beginAtZero: true, maxTicksLimit: 6, callback: angkaGrafik } }]
				}
			}
		});
	}
}

function angkaGrafik(nilai) {
	return Number(nilai).toLocaleString('en-US', { maximumFractionDigits: 2 });
}

function labelGrafik(satuan) {
	return function (item) {
		return angkaGrafik(item.yLabel) + ' ' + satuan;
	};
}

// Rincian per fase di dashboard: buka atau tutup semuanya
function lipatRincian(tombol) {
	var fase = tombol.parentNode.querySelectorAll('details');
	var buka = tombol.getAttribute('data-buka') != '1';
	for (var i = 0; i < fase.length; i++) {
		fase[i].open = buka;
	}
	tombol.setAttribute('data-buka', buka ? '1' : '0');
	tombol.textContent = buka ? 'Tutup Semua' : 'Buka Semua';
}

// Tabel Budget per kelompok di Lihat: buka atau tutup baris anaknya. Menutup juga menutup cucunya.
function uxlBuka(baris) {
	var id = baris.getAttribute('data-id'), buka = baris.getAttribute('data-buka') != '1';
	var anak = baris.parentNode.querySelectorAll('tr[data-induk="' + id + '"]');
	if (anak.length == 0) {
		return;
	}
	baris.setAttribute('data-buka', buka ? '1' : '0');
	var panah = baris.querySelector('.uxlPanah');
	if (panah) {
		panah.innerHTML = buka ? '&#9662;' : '&#9656;';
	}
	for (var i = 0; i < anak.length; i++) {
		if (!buka && anak[i].getAttribute('data-buka') == '1') {
			uxlBuka(anak[i]);
		}
		anak[i].style.display = buka ? '' : 'none';
	}
}

// kolom per bulan di tabel rincian kelompok, tersembunyi sampai dicentang
function uxlBulan(kotak) {
	var wadah = kotak.closest('.uxlPanel') || kotak.parentNode.parentNode;
	var tabel = wadah.querySelector('table.uxlTabel');
	if (tabel) {
		tabel.className = kotak.checked ? 'uxlTabel uxlTampilBln' : 'uxlTabel';
	}
}

// Lihat: klik baris Budget per kelompok membuka panel rinciannya, klik lagi atau tombol Tutup menutupnya. Satu panel terbuka sekaligus.
function uxlKelompok(el) {
	var akar = el.closest('.uxlEks');
	if (!akar) {
		return;
	}
	var id = el.getAttribute('data-kel') || '', panel = akar.querySelectorAll('.uxlPanel'), baris = akar.querySelectorAll('.uxlKel');
	var buka = id != '' && !el.classList.contains('aktif');
	for (var i = 0; i < panel.length; i++) {
		panel[i].style.display = (buka && panel[i].getAttribute('data-panel') == id) ? '' : 'none';
	}
	for (var j = 0; j < baris.length; j++) {
		var aktif = buka && baris[j].getAttribute('data-kel') == id;
		baris[j].classList.toggle('aktif', aktif);
		var panah = baris[j].querySelector('.uxlPanah');
		if (panah) {
			panah.innerHTML = aktif ? '&#9662;' : '&#9656;';
		}
	}
	var tuju = buka ? akar.querySelector('.uxlPanel[data-panel="' + id + '"]') : null;
	if (tuju) {
		tuju.scrollIntoView({ behavior: 'smooth', block: 'start' });
	}
}

// Lihat: tampilkan atau sembunyikan bagian bernama (angka per bulan, daftar kode baru)
function uxlTampil(el, nama) {
	var akar = el.closest('.uxlEks') || document, x = akar.querySelector('[data-tempat="' + nama + '"]');
	if (x) {
		x.style.display = x.style.display == 'none' ? '' : 'none';
		if (el.tagName == 'BUTTON') {
			el.textContent = x.style.display == 'none' ? 'Lihat angka' : 'Sembunyikan angka';
		}
	}
}

// Lihat: baris 5 kegiatan terbesar membuka sebaran per bulan dan per blok di baris berikutnya
function uxlTopBuka(baris) {
	var x = baris.nextElementSibling;
	if (x) {
		x.style.display = x.style.display == 'none' ? '' : 'none';
	}
}

function bukaSemua(tombol) {
	var baris = tombol.parentNode.querySelectorAll('tr[data-sisa]');
	for (var i = 0; i < baris.length; i++) {
		baris[i].style.display = '';
	}
	tombol.style.display = 'none';
}

function aksiUnit(method, tahun, unit, jenis, judul, tanya) {
	if (!/^20\d\d$/.test(tahun) || unit == '' || jenis == '') {
		return;
	}
	alertify.confirm(judul, tanya,
		function () {
			var param = 'method=' + method + '&tahun=' + encodeURIComponent(tahun) + '&unit=' + encodeURIComponent(unit) + '&jenis=' + encodeURIComponent(jenis);
			kirimPerintah(param, function (isi) {
				alertify.alert('Info', isi);
				daftarUpload();
			});
		},
		function () { }
	);
}

function hapusUpload(tahun, unit, jenis) {
	aksiUnit('hapus', tahun, unit, jenis, 'Hapus', 'Hapus semua budget ' + tahun + ' unit ' + unit + ', hasil upload maupun yang diinput di sistem (biaya, capex, areal, produksi, TBS olah)?');
}

function tutupUpload(tahun, unit, jenis) {
	aksiUnit('tutup', tahun, unit, jenis, 'Tutup', 'Tutup budget ' + tahun + ' unit ' + unit + '? Setelah ditutup, data tidak bisa diganti lewat upload.');
}

// Buka Kembali: alasan wajib (dicek juga di server), tercatat di Riwayat
function bukaUpload(tahun, unit, jenis) {
	if (!/^20\d\d$/.test(tahun) || unit == '' || jenis == '') {
		return;
	}
	var kotak = alertify.confirm('Buka Kembali', 'Buka kembali budget ' + amanHtml(tahun) + ' unit ' + amanHtml(unit) + '? Data bisa diubah, dihapus, atau diganti upload lagi sampai ditutup ulang.'
		+ '<p style="margin:8px 0 2px;">Alasan (wajib)</p><input type=text id=alasanBuka class=myinputtext maxlength=200 style="width:98%;">',
		function () {
			var alasan = document.getElementById('alasanBuka').value.replace(/^\s+|\s+$/g, '');
			if (alasan.length < 5) {
				alertify.error('Alasan buka kembali wajib diisi (minimal 5 huruf).');
				return false;
			}
			var param = 'method=buka&tahun=' + encodeURIComponent(tahun) + '&unit=' + encodeURIComponent(unit) + '&jenis=' + encodeURIComponent(jenis) + '&alasan=' + encodeURIComponent(alasan);
			kirimPerintah(param, function (isi) {
				alertify.alert('Info', isi);
				daftarUpload();
			});
		},
		function () { }
	);
	kotak.set('labels', { ok: 'Buka Kembali', cancel: 'Batal' });
}

/* =====================================================================================
 * BARU dan RINCIAN UNIT di halaman: tambah, ubah, hapus satu baris (slave: lib/bgtUbahBudget.php)
 * ===================================================================================== */
function inputBaru() {
	tampilBagian(false, true, false);
	document.getElementById('pilihBaru').style.display = 'block';
	pasangRincian('');
	var jenis = document.getElementById('jenisInput');
	jenis.selectedIndex = jenis.options.length == 2 ? 1 : 0;
	gantiJenisInput();
}

function gantiJenisInput() {
	var jenis = document.getElementById('jenisInput'), o = jenis.options[jenis.selectedIndex];
	var unit = (o.getAttribute('data-unit') || ''), daftar = unit == '' ? [] : unit.split(', '), nama = (o.getAttribute('data-nama') || '').split('|'), i;
	var pilih = document.getElementById('unitInput');
	pilih.options.length = 0;
	if (daftar.length != 1) {
		pilih.options[0] = new Option('', '');
	}
	for (i = 0; i < daftar.length; i++) {
		pilih.options[pilih.options.length] = new Option(nama[i] || daftar[i], daftar[i]);
	}
	segarkanSelect2();
	tutupForm();
}

// Baru = langsung ke Rincian unit yang dipilih (unit yang belum punya budget juga boleh); baris ditambah dari tombol di sana
function bukaFormBaru() {
	var tahun = document.getElementById('tahunInput').value, jenis = document.getElementById('jenisInput').value, unit = document.getElementById('unitInput').value;
	if (!/^20\d\d$/.test(tahun)) {
		alertify.alert('Info', 'Tahun budget harus 4 angka, contoh: ' + (new Date().getFullYear() + 1) + '.');
		return;
	}
	if (jenis == '' || unit == '') {
		alertify.alert('Info', (jenis == '' ? 'Jenis' : 'Unit') + ' belum dipilih.');
		return;
	}
	if (jenis == 'PABRIK') {
		alertify.alert('Info', 'Budget Pabrik hanya bisa diisi lewat Upload Excel.');
		return;
	}
	bukaRincian(tahun, unit, jenis);
}

// Rincian satu unit di halaman. Dipanggil ikon Edit di daftar dan sesudah baris disimpan.
function bukaRincian(tahun, unit, jenis) {
	if (!paramTarik(tahun, unit, jenis) || unit == '') {
		return;
	}
	dilihat = { tahun: tahun, unit: unit, jenis: jenis };
	kirimUbah('method=rincian&tahun=' + encodeURIComponent(tahun) + '&unit=' + encodeURIComponent(unit) + '&jenis=' + encodeURIComponent(jenis), function (isi) {
		tampilBagian(false, true, false);
		document.getElementById('pilihBaru').style.display = 'none';
		pasangRincian(isi);
		penggulir().scrollTop = 0;
		pilihTab('INPUT');
	});
}

function tutupForm() {
	var w = document.getElementById('wadahForm');
	if (w) {
		jQuery(w).find('select.select2-hidden-accessible').select2('destroy');
		// form yang tampil di bawah baris tabel dikembalikan dulu ke tempat asalnya, baris sisipannya dibuang
		var tr = w.closest('tr.barisForm');
		if (tr) {
			var gulir = tr.closest('details').lastElementChild;
			gulir.style.maxHeight = gulir.getAttribute('data-tinggi') || '480px';
			taruhForm(true);
			tr.parentNode.removeChild(tr);
		}
		w.innerHTML = '';
		w.style.display = 'none';
	}
}

function tampilForm(isi) {
	var w = document.getElementById('wadahForm');
	tutupForm();
	taruhForm();
	w.innerHTML = isi;
	w.style.display = 'block';
	// judul form tidak tertutup bar menu atas yang menempel
	w.style.scrollMarginTop = '45px';
	w.scrollIntoView();
}

// Halaman HISYS digulir di section#bodyutama, bukan di window
function penggulir() {
	return document.getElementById('bodyutama') || document.scrollingElement || document.documentElement;
}

var namaBulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

function amanHtml(teks) {
	return String(teks === null || teks === undefined ? '' : teks).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

// Pesan penolakan bisa berisi beberapa baris, satu baris satu kesalahan
function kirimUbah(param, selesai, ditolak) {
	post_response_text(tujuanUpload, param, respog);
	function respog() {
		if (con.readyState == 4) {
			busy_off();
			if (con.status == 200) {
				var teks = con.responseText.replace(/^\s+/, '');
				if (teks.substr(0, 6) == 'OK####') {
					selesai(teks.substr(6));
					return;
				}
				alertify.alert('Info', amanHtml(teks).replace(/\n/g, '<br>'));
			} else {
				error_catch(con.status);
			}
			if (ditolak) {
				ditolak();
			}
		}
	}
}

function paramUbah(method, bagian, kode, aksi, fase) {
	return 'method=' + method + '&tahun=' + encodeURIComponent(dilihat.tahun) + '&unit=' + encodeURIComponent(dilihat.unit) + '&jenis=' + encodeURIComponent(dilihat.jenis)
		+ '&bagian=' + encodeURIComponent(bagian) + '&kode=' + encodeURIComponent(kode) + '&aksi=' + encodeURIComponent(aksi) + '&fase=' + encodeURIComponent(fase || '');
}

// bagian: KEGIATAN, UMUM, CAPEX. kode: kode kegiatan, no akun, atau nomor baris capex
// pindah: persen kegiatan yang mau dipindah ke fase lain, ke: status blok yang baru (dari daftar Biaya di Fase Lama)
function ubahBaris(bagian, kode, aksi, fase, pindah, ke) {
	if (!dilihat || dilihat.unit == '') {
		return;
	}
	kirimUbah(paramUbah('ubahform', bagian, kode, aksi, fase) + (pindah ? '&pindah=' + encodeURIComponent(pindah) : ''), function (isi) {
		formUbah = JSON.parse(isi);
		if (pindah) {
			formUbah.ke = ke || '';
			formUbah.pilihfase = { TM: 'TM', TBM: 'TBM', TB: 'LC-TB' }[formUbah.ke] || formUbah.asal;
		}
		tampilFormUbah();
	});
}

function hapusBaris(bagian, kode, fase) {
	if (!dilihat || dilihat.unit == '') {
		return;
	}
	setujuiUbah('Hapus Baris', paramUbah('ubahhitung', bagian, kode, 'HAPUS', fase), (fase ? 'Seluruh kegiatan ' + kode + ' di fase ' + fase : 'Baris ini') + ' dihapus dari budget unit ' + dilihat.unit + '.');
}

// Kendaraan yang waktu budget disusun belum dibeli: kode sementaranya diganti ke kode di master
function gantiKode(kode) {
	if (!dilihat || dilihat.unit == '') {
		return;
	}
	kirimUbah(paramUbah('ubahform', 'VRA', kode, 'UBAH', ''), function (isi) {
		var d = JSON.parse(isi), h = '<fieldset><legend><b>Ganti ke Kode Asli</b></legend><div id=formUbah>', i;
		h += '<div style="font-size:16px;font-weight:bold;line-height:22px;">Ganti ' + amanHtml(d.kode) + ' ke kode asli, tahun ' + amanHtml(d.tahun) + '</div><div style="font-size:14px;line-height:20px;">' + amanHtml(d.nama) + ' (' + amanHtml(d.jenis) + ')</div>'
			+ '<p style="margin:8px 0;">Total biaya Rp ' + rapiAngka(d.total, 0) + ', ' + rapiAngka(d.hm, 2) + ' HM/KM. Dipakai di unit ' + amanHtml(d.pakai.join(', ')) + '.</p>';
		if (d.vhc.length == 0) {
			h += '<p style="margin:8px 0;">Tidak ada kendaraan aktif unit ' + amanHtml(d.unit) + ' yang belum punya budget ' + amanHtml(d.tahun) + '. Daftarkan dulu kendaraannya di master kendaraan.</p><button class=mybutton onclick=tutupForm()>Tutup</button></div></fieldset>';
		} else {
			h += 'Kode asli <select id=kodeAsli style="width:440px;"><option value=""></option>';
			for (i = 0; i < d.vhc.length; i++) {
				h += opsi(d.vhc[i][0], d.vhc[i][0] + ' - ' + d.vhc[i][1]);
			}
			h += '</select><p style="margin:6px 0 12px;"><small>Yang tampil hanya kendaraan aktif unit ' + amanHtml(d.unit) + ' yang belum punya budget ' + amanHtml(d.tahun) + '.</small></p>'
				+ '<button class=mybutton onclick="simpanKode(\'' + amanHtml(d.kode) + '\')">Periksa dan Simpan</button> <button class=mybutton onclick=tutupForm()>Batal</button></div></fieldset>';
		}
		tampilForm(h);
		jQuery('#kodeAsli').select2({ placeholder: 'Pilih kendaraan', width: 'style', language: teksSelect2 });
	});
}

// Kegiatan baru (kode request) diganti ke kode kegiatan asli setelah kegiatannya dibuat di Setup Kegiatan
function gantiReq(kode) {
	if (!dilihat || dilihat.unit == '') {
		return;
	}
	kirimUbah(paramUbah('ubahform', 'REQ', kode, 'UBAH', ''), function (isi) {
		var d = JSON.parse(isi), h = '<fieldset><legend><b>Ganti ke Kode Kegiatan Asli</b></legend><div id=formUbah>', i;
		h += '<div style="font-size:16px;font-weight:bold;line-height:22px;">Ganti ' + amanHtml(d.kode) + ' ke kode asli, unit ' + amanHtml(d.unit) + ' tahun ' + amanHtml(d.tahun) + '</div><div style="font-size:14px;line-height:20px;">' + amanHtml(d.nama) + ' (fase ' + amanHtml(d.fase) + ', akun ' + amanHtml(d.akun) + ')</div>'
			+ '<p style="margin:8px 0;">Total Rp ' + rapiAngka(d.rp, 0) + '. Rupiah, blok, dan sebarannya tetap, hanya kodenya yang diganti. Kalau akun kegiatan asli berbeda, biayanya pindah ke akun itu.</p>'
			+ 'Kegiatan asli <select id=kodeAsli style="width:520px;"><option value=""></option>';
		for (i = 0; i < d.kegiatan.length; i++) {
			h += opsi(d.kegiatan[i][0], d.kegiatan[i][0] + ' - ' + d.kegiatan[i][1] + ' (akun ' + d.kegiatan[i][2] + ', ' + d.kegiatan[i][3] + ')');
		}
		h += '</select><p style="margin:6px 0 12px;"><small>Kegiatan dengan akun yang sama (' + amanHtml(d.akun) + ') tampil paling atas.</small></p>'
			+ '<button class=mybutton onclick="simpanReq(\'' + amanHtml(d.kode) + '\')">Periksa dan Simpan</button> <button class=mybutton onclick=tutupForm()>Batal</button></div></fieldset>';
		tampilForm(h);
		jQuery('#kodeAsli').select2({ placeholder: 'Pilih kegiatan', width: 'style', language: teksSelect2 });
	});
}

function simpanReq(kode) {
	var baru = document.getElementById('kodeAsli').value;
	if (baru == '') {
		alertify.alert('Info', 'Kegiatan asli belum dipilih.');
		return;
	}
	setujuiUbah('Ganti ke Kode Kegiatan Asli', paramUbah('ubahhitung', 'REQ', kode, 'UBAH', '') + '&kodebaru=' + encodeURIComponent(baru), '');
}

// akun pengajuan baru di Biaya Umum ke akun asli di Daftar Akun
function gantiAkun(kode) {
	if (!dilihat || dilihat.unit == '') {
		return;
	}
	kirimUbah(paramUbah('ubahform', 'REQAKUN', kode, 'UBAH', ''), function (isi) {
		var d = JSON.parse(isi), h = '<fieldset><legend><b>Ganti ke Akun Asli</b></legend><div id=formUbah>', i;
		h += '<div style="font-size:16px;font-weight:bold;line-height:22px;">Ganti ' + amanHtml(d.kode) + ' ke akun asli, unit ' + amanHtml(d.unit) + ' tahun ' + amanHtml(d.tahun) + '</div><div style="font-size:14px;line-height:20px;">[BARU] ' + amanHtml(d.nama) + ' (Biaya Umum)</div>'
			+ '<p style="margin:8px 0;">Total Rp ' + rapiAngka(d.rp, 0) + '. Rupiah, komponen, dan sebarannya tetap, hanya akun dan namanya yang diganti.' + (d.tutup ? ' Budget unit ini sudah ditutup, penggantian akun tetap boleh dan dicatat di riwayat.' : '') + '</p>'
			+ 'Akun asli <select id=kodeAsli style="width:520px;"><option value=""></option>';
		for (i = 0; i < d.akun.length; i++) {
			h += opsi(d.akun[i][0], d.akun[i][0] + ' - ' + d.akun[i][1]);
		}
		h += '</select><p style="margin:6px 0 12px;"><small>Hanya akun detail yang aktif berawalan ' + amanHtml(d.awalan) + ' dan belum dipakai di Biaya Umum unit ini.</small></p>'
			+ '<button class=mybutton onclick="simpanAkun(\'' + amanHtml(d.kode) + '\')">Periksa dan Simpan</button> <button class=mybutton onclick=tutupForm()>Batal</button></div></fieldset>';
		tampilForm(h);
		jQuery('#kodeAsli').select2({ placeholder: 'Pilih akun', width: 'style', language: teksSelect2 });
	});
}

function simpanAkun(kode) {
	var baru = document.getElementById('kodeAsli').value;
	if (baru == '') {
		alertify.alert('Info', 'Akun asli belum dipilih.');
		return;
	}
	setujuiUbah('Ganti ke Akun Asli', paramUbah('ubahhitung', 'REQAKUN', kode, 'UBAH', '') + '&kodebaru=' + encodeURIComponent(baru), '');
}

function simpanKode(kode) {
	var baru = document.getElementById('kodeAsli').value;
	if (baru == '') {
		alertify.alert('Info', 'Kode asli belum dipilih.');
		return;
	}
	setujuiUbah('Ganti ke Kode Asli', paramUbah('ubahhitung', 'VRA', kode, 'UBAH', '') + '&kodebaru=' + encodeURIComponent(baru), '');
}

/* ---- panel Kode BARU: semua kode sementara unit ini dalam satu tabel, diganti sekaligus ----
 * Tiap baris yang dicentang diperiksa dulu satu per satu dengan ubahhitung (tidak menyimpan), lalu setelah disetujui
 * disimpan satu per satu dengan ubahsimpan yang sama dengan tombol Ganti ke kode asli, jadi riwayat tercatat per baris. */
var dataKodeBaru = null;

function bukaKodeBaru() {
	if (!dilihat || dilihat.unit == '') {
		return;
	}
	kirimUbah('method=kodebaru&tahun=' + encodeURIComponent(dilihat.tahun) + '&unit=' + encodeURIComponent(dilihat.unit) + '&jenis=' + encodeURIComponent(dilihat.jenis), function (isi) {
		var d = JSON.parse(isi);
		dataKodeBaru = d;
		if (d.daftar.length == 0) {
			alertify.alert('Info', 'Tidak ada kode BARU (kegiatan, akun, Capex, atau kendaraan pengajuan baru) di unit ' + amanHtml(dilihat.unit) + '.');
			return;
		}
		var h = '<fieldset><legend><b>Kode BARU unit ' + amanHtml(dilihat.unit) + ' tahun ' + amanHtml(dilihat.tahun) + '</b></legend><div id=formUbah>'
			+ '<p style="margin:0 0 8px;">Pilih kode asli tiap baris (sudah diisi saran yang namanya paling mirip), centang, lalu Simpan yang dipilih. Rupiah dan sebarannya tetap, hanya kodenya yang diganti.</p>'
			+ '<div style="overflow:auto;max-height:520px;"><table class=sortable cellspacing=1 cellpadding=4 border=0><thead><tr class=rowheader><th align=center><input type=checkbox title="Centang semua" onclick="centangKodeBaru(this.checked)"></th>'
			+ '<th align=center>Jenis</th><th align=center>Kode sementara</th><th align=center>Nama</th><th align=center>Rp</th><th align=center>Kode asli</th></tr></thead><tbody>';
		d.daftar.forEach(function (r, i) {
			h += '<tr class=rowcontent><td align=center>' + (r.salah ? '' : '<input type=checkbox class=pilihKodeBaru data-i=' + i + '>') + '</td><td nowrap>' + amanHtml(r.judul) + '</td>'
				+ '<td nowrap>' + amanHtml(r.jenis == 'CAPEX' ? r.info : r.kode) + '</td><td>' + amanHtml(r.nama) + (r.jenis != 'CAPEX' && r.info ? '<br><small>' + amanHtml(r.info) + '</small>' : '') + '</td>'
				+ '<td align=right nowrap>' + rapiAngka(r.rp, 0) + '</td><td>';
			if (r.salah) {
				h += '<small>' + amanHtml(r.salah) + '</small>';
			} else if (r.pilih == 'barang') {
				h += '<select class="kodeAsliBaru pilihBarangBaru" data-i=' + i + ' style="width:400px;"><option value=""></option></select>';
			} else {
				var semua = d[r.pilih], saran = {}, j;
				h += '<select class=kodeAsliBaru data-i=' + i + ' style="width:400px;"><option value=""></option><optgroup label="Paling mirip">';
				r.saran.forEach(function (k) { saran[k] = 1; });
				for (j = 0; j < semua.length; j++) {
					if (saran[semua[j][0]]) {
						h += opsi(semua[j][0], semua[j][1], semua[j][0] == r.saran[0]);
					}
				}
				h += '</optgroup><optgroup label="Semua">';
				for (j = 0; j < semua.length; j++) {
					if (!saran[semua[j][0]]) {
						h += opsi(semua[j][0], semua[j][1]);
					}
				}
				h += '</optgroup></select>';
			}
			h += '</td></tr>';
		});
		h += '</tbody></table></div><p style="margin:8px 0 4px;"><small>Kegiatan: kegiatan dengan akun yang sama tampil paling atas; tidak bisa setelah budget ditutup. Akun dan kendaraan tetap bisa diganti setelah ditutup.'
			+ ' Capex: ketik kode atau nama barang di master (diganti lewat Ubah Capex, jadi mengikuti aturan ubah biasa). Material pengajuan baru diganti dari form kegiatannya.</small></p>'
			+ '<button class=mybutton id=tombolKodeBaru onclick=simpanKodeBaru()>Simpan yang dipilih</button> <button class=mybutton onclick=tutupForm()>Tutup</button></div></fieldset>';
		tampilForm(h);
		var w = document.getElementById('wadahForm');
		jQuery(w).find('select.kodeAsliBaru').not('.pilihBarangBaru').select2({ placeholder: 'Pilih kode asli', width: 'style', language: teksSelect2 });
		jQuery(w).find('select.pilihBarangBaru').select2({
			placeholder: 'Ketik kode atau nama barang', width: 'style', allowClear: true, language: teksSelect2,
			ajax: {
				url: tujuanUpload, type: 'post', dataType: 'json', delay: 300,
				data: function (p) {
					return { method: 'ubahbarang', tahun: dilihat.tahun, unit: dilihat.unit, jenis: dilihat.jenis, bagian: 'CAPEX', aksi: 'TAMBAH', cari: p.term || '' };
				}
			}
		});
		// memilih kode asli langsung mencentang barisnya
		jQuery(w).find('select.kodeAsliBaru').on('change', function () {
			var c = w.querySelector('input.pilihKodeBaru[data-i="' + this.getAttribute('data-i') + '"]');
			if (c) {
				c.checked = this.value != '';
			}
		});
	});
}

function centangKodeBaru(pilih) {
	var c = document.querySelectorAll('#wadahForm input.pilihKodeBaru'), i;
	for (i = 0; i < c.length; i++) {
		c[i].checked = pilih;
	}
}

function kirimTeks(param) {
	return fetch(tujuanUpload, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: param }).then(function (r) {
		return r.text();
	}).then(function (t) {
		t = t.replace(/^\s+/, '');
		if (t.substr(0, 6) != 'OK####') {
			throw new Error(t.replace(/^(Warning|Error) : /, ''));
		}
		return t.substr(6);
	});
}

// parameter ubahhitung satu baris. Capex: isi baris diambil dari form ubah Capex, hanya barangnya yang diganti.
function paramKodeBaru(r, baru) {
	if (r.jenis != 'CAPEX') {
		return Promise.resolve(paramUbah('ubahhitung', r.jenis, r.kode, 'UBAH', '') + '&kodebaru=' + encodeURIComponent(baru));
	}
	return kirimTeks(paramUbah('ubahform', 'CAPEX', r.kode, 'UBAH', '')).then(function (isi) {
		var d = JSON.parse(isi), i = d.isi;
		var x = { aset: i.aset, akun: i.akun, barang: baru, barangbaru: 0, nama: i.nama, spesifikasi: i.spesifikasi, kegunaan: i.kegunaan, qty: i.qty, harga: i.harga, bulan: i.bulan };
		return paramUbah('ubahhitung', 'CAPEX', r.kode, 'UBAH', '') + '&sidik=' + encodeURIComponent(d.sidik) + '&isi=' + encodeURIComponent(JSON.stringify(x));
	});
}

async function simpanKodeBaru() {
	var w = document.getElementById('wadahForm'), c = w.querySelectorAll('input.pilihKodeBaru:checked'), kerja = [], kosong = [], dobel = {}, i;
	for (i = 0; i < c.length; i++) {
		var n = c[i].getAttribute('data-i'), r = dataKodeBaru.daftar[n], baru = w.querySelector('select.kodeAsliBaru[data-i="' + n + '"]').value;
		if (baru == '') {
			kosong.push(r.kode);
			continue;
		}
		var k = r.jenis + '|' + baru;
		if (dobel[k] && r.jenis != 'CAPEX') {
			alertify.alert('Info', amanHtml(baru) + ' dipilih untuk dua kode sementara (' + amanHtml(dobel[k]) + ' dan ' + amanHtml(r.kode) + '). Satu kode asli hanya untuk satu kode sementara.');
			return;
		}
		dobel[k] = r.kode;
		kerja.push({ r: r, baru: baru, teks: w.querySelector('select.kodeAsliBaru[data-i="' + n + '"]').selectedOptions[0].textContent });
	}
	if (kosong.length > 0) {
		alertify.alert('Info', 'Kode asli belum dipilih untuk: ' + amanHtml(kosong.join(', ')) + '.');
		return;
	}
	if (kerja.length == 0) {
		alertify.alert('Info', 'Belum ada baris yang dicentang.');
		return;
	}
	var tombol = document.getElementById('tombolKodeBaru');
	tombol.disabled = true;
	// periksa dulu semua baris tanpa menyimpan
	for (i = 0; i < kerja.length; i++) {
		tombol.textContent = 'Memeriksa ' + (i + 1) + '/' + kerja.length + '...';
		try {
			kerja[i].param = await paramKodeBaru(kerja[i].r, kerja[i].baru);
			await kirimTeks(kerja[i].param);
		} catch (e) {
			kerja[i].salah = e.message;
		}
	}
	tombol.disabled = false;
	tombol.textContent = 'Simpan yang dipilih';
	var lolos = kerja.filter(function (x) { return !x.salah; }), h = '<table class=sortable cellspacing=1 cellpadding=4 border=0 width=100%><thead><tr class=rowheader><th>Kode sementara</th><th>Kode asli</th><th>Rp</th><th>Hasil periksa</th></tr></thead><tbody>';
	kerja.forEach(function (x) {
		h += '<tr class=rowcontent><td nowrap>' + amanHtml(x.r.jenis == 'CAPEX' ? x.r.nama : x.r.kode) + '</td><td>' + amanHtml(x.teks) + '</td><td align=right nowrap>' + rapiAngka(x.r.rp, 0) + '</td><td>' + (x.salah ? '<span style="color:#B00020;">' + amanHtml(x.salah) + '</span>' : 'Bisa disimpan') + '</td></tr>';
	});
	h += '</tbody></table>';
	if (lolos.length == 0) {
		alertify.alert('Ganti ke Kode Asli', '<p style="margin:0 0 8px;">Tidak ada baris yang bisa disimpan.</p>' + h);
		return;
	}
	alertify.confirm('Ganti ke Kode Asli', '<p style="margin:0 0 8px;">' + lolos.length + ' dari ' + kerja.length + ' baris bisa disimpan. Total budget unit tidak berubah.</p>' + h
		+ '<p style="margin:8px 0 2px;">Alasan (boleh kosong)</p><input type=text id=alasanUbah class=myinputtext maxlength=200 style="width:98%;">',
		async function () {
			var alasan = document.getElementById('alasanUbah').value, ok = 0, gagal = [];
			for (var j = 0; j < lolos.length; j++) {
				try {
					await kirimTeks(lolos[j].param.replace('method=ubahhitung', 'method=ubahsimpan') + '&alasan=' + encodeURIComponent(alasan));
					ok++;
				} catch (e) {
					gagal.push((lolos[j].r.jenis == 'CAPEX' ? lolos[j].r.nama : lolos[j].r.kode) + ': ' + e.message);
				}
			}
			tutupForm();
			if (ok > 0) {
				alertify.success(ok + ' kode sementara sudah diganti ke kode asli.');
			}
			if (gagal.length > 0) {
				alertify.alert('Info', 'Tidak tersimpan:<br>' + gagal.map(amanHtml).join('<br>'));
			}
			segarkanRincian();
		},
		function () { }
	).set('labels', { ok: 'Simpan', cancel: 'Batal' });
}

// Hitung dulu di server tanpa menyimpan, tampilkan total lama, baru, dan selisih, lalu simpan bila disetujui
function setujuiUbah(judul, param, ket) {
	kirimUbah(param, function (isi) {
		alertify.confirm(judul, (ket ? '<p style="margin:0 0 8px;">' + amanHtml(ket) + '</p>' : '') + isi
			+ '<p style="margin:8px 0 2px;">Alasan (boleh kosong)</p><input type=text id=alasanUbah class=myinputtext maxlength=200 style="width:98%;">',
			function () {
				var alasan = document.getElementById('alasanUbah').value;
				kirimUbah(param.replace('method=ubahhitung', 'method=ubahsimpan') + '&alasan=' + encodeURIComponent(alasan), function (pesan) {
					tutupForm();
					alertify.success(amanHtml(pesan));
					segarkanRincian();
				});
			},
			function () { }
		).set('labels', { ok: 'Simpan', cancel: 'Batal' });
	});
}

// Muat ulang Rincian unit di tempat yang sama: tab, lipatan fase, dan posisi gulirnya dipertahankan.
// Dari form Baru, sesudah simpan langsung pindah ke Rincian unit itu.
function segarkanRincian() {
	kirimUbah('method=rincian&tahun=' + encodeURIComponent(dilihat.tahun) + '&unit=' + encodeURIComponent(dilihat.unit) + '&jenis=' + encodeURIComponent(dilihat.jenis), function (isi) {
		var wadah = document.getElementById('isiRincian');
		document.getElementById('pilihBaru').style.display = 'none';
		var buka = {}, gulir = penggulir().scrollTop, i, f = wadah.querySelectorAll('details[data-fase]');
		for (i = 0; i < f.length; i++) {
			buka[f[i].getAttribute('data-fase')] = [f[i].open, f[i].lastElementChild.scrollTop, f[i].lastElementChild.scrollLeft];
		}
		var baru = !wadah.querySelector('div[data-panel]');
		pasangRincian(isi);
		pilihTab(baru ? 'INPUT' : tabRincian);
		f = wadah.querySelectorAll('details[data-fase]');
		for (i = 0; i < f.length; i++) {
			var x = buka[f[i].getAttribute('data-fase')];
			if (x) {
				f[i].open = x[0];
				f[i].lastElementChild.scrollTop = x[1];
				f[i].lastElementChild.scrollLeft = x[2];
			}
		}
		penggulir().scrollTop = gulir;
	});
}

// Tab di Rincian unit: INPUT, HASIL, INFO. Hasil dan Informasi baru diminta ke slave saat tabnya dibuka.
var tabRincian = 'INPUT';

function pilihTab(nama) {
	var wadah = document.getElementById('isiRincian'), i, x;
	var judul = wadah.querySelectorAll('td[data-tab]'), panel = wadah.querySelectorAll('div[data-panel]');
	tabRincian = nama;
	for (i = 0; i < judul.length; i++) {
		x = judul[i].getAttribute('data-tab') == nama;
		judul[i].style.backgroundColor = x ? '#1E5896' : '';
		judul[i].style.color = x ? '#FFFFFF' : '';
		judul[i].style.fontWeight = x ? 'bold' : '';
	}
	for (i = 0; i < panel.length; i++) {
		x = panel[i].getAttribute('data-panel') == nama;
		panel[i].style.display = x ? '' : 'none';
		if (x && nama != 'INPUT' && !panel[i].getAttribute('data-termuat')) {
			muatTab(nama, panel[i]);
		}
	}
}

function muatTab(nama, panel) {
	var tahun = dilihat.tahun, unit = dilihat.unit, jenis = dilihat.jenis;
	kirimUbah('method=rinciantab&tab=' + nama + '&tahun=' + encodeURIComponent(tahun) + '&unit=' + encodeURIComponent(unit) + '&jenis=' + encodeURIComponent(jenis), function (isi) {
		panel.setAttribute('data-termuat', '1');
		panel.querySelector('.isiTab').innerHTML = isi.replace('<div class=alatDasbor></div>', '<div class=alatDasbor>' + alatDasbor(tahun, unit, jenis) + '</div>');
		gambarGrafik(panel);
	});
}

// Form tampil di tab yang sedang dibuka. Di layar Baru (belum ada tab) form tetap di tempat asalnya, di atas isiRincian.
// Form dari ikon di satu baris tabel Rincian tampil tepat di bawah baris itu (barisForm), selebar kotak tabelnya.
function taruhForm(asal) {
	var w = document.getElementById('wadahForm'), rincian = document.getElementById('isiRincian');
	if (!asal && barisForm && rincian.contains(barisForm) && barisForm.closest('details')) {
		var gulir = barisForm.closest('details').lastElementChild, tr = document.createElement('tr'), td = tr.insertCell(0), div = document.createElement('div');
		tr.className = 'barisForm';
		td.colSpan = barisForm.cells.length;
		td.style.padding = '0';
		div.style.cssText = 'position:sticky;left:0;box-sizing:border-box;padding:2px 4px;white-space:normal;width:' + Math.max(600, gulir.clientWidth - 2) + 'px;';
		div.appendChild(w);
		td.appendChild(div);
		barisForm.parentNode.insertBefore(tr, barisForm.nextSibling);
		// tinggi kotak tabel dibuka selama form tampil, supaya form tidak ikut tergulung di kotak 480px
		gulir.setAttribute('data-tinggi', gulir.style.maxHeight);
		gulir.style.maxHeight = 'none';
		return;
	}
	var tempat = asal ? null : rincian.querySelector('div[data-panel=' + tabRincian + '] .tempatForm');
	if (tempat) {
		tempat.appendChild(w);
	} else {
		rincian.parentNode.insertBefore(w, rincian);
	}
}

// Ganti seluruh isi Rincian unit. Form dipindah keluar dulu supaya wadahnya tidak ikut terhapus.
function pasangRincian(isi) {
	tutupForm();
	barisForm = null;
	taruhForm(true);
	document.getElementById('isiRincian').innerHTML = isi;
	if (!document.getElementById('gayaUbahLangsung')) {
		var g = document.createElement('style');
		g.id = 'gayaUbahLangsung';
		g.textContent = 'td.selUbah{cursor:pointer;text-decoration:underline dotted #1E5896;text-underline-offset:3px;}td.selUbah:hover{background-color:#FFF4C2 !important;}'
			+ 'td.selUbah input{width:120px;text-align:right;box-sizing:border-box;}tr.barisForm>td{background-color:#FFFFFF !important;}';
		document.head.appendChild(g);
	}
}

/* ---- ubah angka langsung di tabel Rincian (Fisik, Tenaga Kerja, Kontrak) ----
 * Klik angka, ketik, Enter. Isi baris lainnya diambil dari form ubah di server (sama dengan ikon Ubah), jadi
 * material, VRA, dan sebaran tetap. Simpannya lewat Periksa dan Simpan yang sama, tercatat di Riwayat Perubahan. */
var barisForm = null; // baris tabel Rincian yang ikonnya terakhir diklik
var selUbah = null;   // sel yang sedang diubah: [td, isi lama]

document.addEventListener('click', function (e) {
	var t = e.target, rincian = document.getElementById('isiRincian');
	if (!rincian || !rincian.contains(t) || t.closest('#wadahForm')) {
		return;
	}
	var td = t.closest('td.selUbah');
	if (td && !td.querySelector('input')) {
		mulaiUbahSel(td);
		return;
	}
	if (t.tagName == 'IMG' && t.closest('details')) {
		barisForm = t.closest('tr');
	} else if (t.tagName == 'BUTTON') {
		barisForm = null;
	}
}, true);

function batalUbahSel() {
	if (selUbah) {
		selUbah[0].innerHTML = selUbah[1];
		selUbah = null;
	}
}

function mulaiUbahSel(td) {
	batalUbahSel();
	selUbah = [td, td.innerHTML];
	var n = Number(td.getAttribute('data-nilai')) || 0, desimal = td.getAttribute('data-inline') == 'fisik' ? 5 : 2;
	td.innerHTML = '<input type=text class=myinputtextnumber value="' + (n == 0 ? '' : Math.round(n * Math.pow(10, desimal)) / Math.pow(10, desimal)) + '">';
	var el = td.firstChild;
	el.focus();
	el.select();
	el.onkeydown = function (e) {
		if (e.key == 'Enter') {
			e.preventDefault();
			simpanUbahSel(td, el.value);
		} else if (e.key == 'Escape') {
			batalUbahSel();
		}
	};
	el.onblur = function () {
		setTimeout(function () {
			if (selUbah && selUbah[0] == td && td.querySelector('input') == el) {
				batalUbahSel();
			}
		}, 150);
	};
}

function simpanUbahSel(td, teks) {
	teks = String(teks).replace(/,/g, '').trim();
	if (!/^\d*\.?\d*$/.test(teks) || teks == '.') {
		alertify.alert('Info', 'Isi dengan angka, contoh 1500000 atau 12.5 (titik untuk desimal).');
		return;
	}
	var tr = td.closest('tr'), bagian = tr.getAttribute('data-ubah'), kode = tr.getAttribute('data-kode'), fase = tr.getAttribute('data-fase') || '';
	var nama = td.getAttribute('data-inline'), baru = Number(teks) || 0, lama = Number(td.getAttribute('data-nilai')) || 0;
	batalUbahSel();
	if (Math.abs(baru - lama) < 0.000005) {
		return;
	}
	kirimUbah(paramUbah('ubahform', bagian, kode, 'UBAH', fase), function (isi) {
		var d = JSON.parse(isi), x = isiUbahSel(d, nama, baru), judul = { fisik: 'Fisik', tk: 'Tenaga Kerja', kontrak: 'Kontrak' }[nama];
		var ket = judul + ' ' + kode + (bagian == 'KEGIATAN' ? ' fase ' + d.pilihfase : '') + ': ' + rapiAngka(lama, nama == 'fisik' ? 2 : 0) + ' menjadi ' + rapiAngka(baru, nama == 'fisik' ? 2 : 0) + '.'
			+ (nama == 'fisik' && x.tk != d.isi.tk ? ' Tenaga Kerja ikut Rp/Satuan lama (' + rapiAngka(d.isi.tk / d.isi.fisik, 2) + ').' : '') + ' Sebaran per bulan mengikuti pola yang sekarang.';
		setujuiUbah('Ubah ' + judul, paramUbah('ubahhitung', bagian, kode, 'UBAH', bagian == 'KEGIATAN' ? d.pilihfase : '') + '&sidik=' + encodeURIComponent(d.sidik) + '&isi=' + encodeURIComponent(JSON.stringify(x)), ket);
	});
}

// isi yang dikirim sama bentuknya dengan simpanUbah(), dari isi tersimpan dengan satu angka diganti
function isiUbahSel(d, nama, baru) {
	var i = d.isi, x;
	var persen = i.persen ? i.persen.map(function (n) { return Math.round(n * 100 * 1000000) / 1000000; }) : null;
	if (d.bagian == 'UMUM') {
		x = { tk: i.tk, kontrak: i.kontrak, persen: persen, vra: i.vra || [], akun: d.kode, material: i.material, vrarp: i.vrarp || 0 };
		x[nama] = baru;
		return x;
	}
	x = { tk: i.tk, kontrak: i.kontrak, persen: persen, vra: i.vra || [], fase: d.pilihfase, kegiatan: d.kode, fisik: i.fisik, rotasi: i.rotasi, satuan: i.satuan, bulanfisik: i.bulanfisik,
		material: (i.material || []).map(function (m) {
			return { barang: m.barang, baru: m.baru ? 1 : 0, nama: m.nama || '', satuan: m.satuan || '', kelompok: m.kelompok || '', jumlah: m.jumlah, harga: m.harga, bulan: m.bulan || null };
		}) };
	if (/^(newreq|conserv)/i.test(d.kode)) {
		x.nama = i.nama;
		x.akun = i.akun;
	}
	if (nama == 'fisik') {
		// Rp/Satuan Tenaga Kerja tetap, fisik per bulan dibagi menurut pola lama
		if (i.fisik > 0 && i.tk > 0) {
			x.tk = Math.round(i.tk / i.fisik * baru * 100) / 100;
		}
		x.bulanfisik = jumlahkan(i.bulanfisik || []) > 0 ? bagiBulan(baru, i.bulanfisik, 5) : [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
	}
	x[nama] = baru;
	return x;
}

/* ---- form Areal Kebun (Rincian unit) ---- */
var formAreal = null;

// ulang = 1: isi dari Areal tahun lalu atau Setup Blok, mengabaikan Areal yang sudah tersimpan tahun ini
function bukaAreal(ulang) {
	kirimUbah('method=arealform&tahun=' + encodeURIComponent(dilihat.tahun) + '&unit=' + encodeURIComponent(dilihat.unit) + '&jenis=' + encodeURIComponent(dilihat.jenis) + '&ulang=' + (ulang ? 1 : 0), function (isi) {
		formAreal = JSON.parse(isi);
		tampilAreal();
	});
}

// Rencana TB yang bloknya belum ada di Setup Blok: cukup divisi, nama blok, Ha, dan pokok. Disimpan di level divisi, master tidak ditambah.
function tambahRencana() {
	ingatAreal();
	formAreal.baris.push({ divisi: formAreal.divisi.length == 1 ? formAreal.divisi[0] : '', blok: '', ip: '', tt: formAreal.tahun, halalu: 0, tb: 1, baru: 1 });
	tampilAreal();
	var kotak = document.querySelectorAll('#formAreal [data-nama=blokbaru]');
	kotak[kotak.length - 1].closest('.gulirAreal').scrollTop = 100000;
	kotak[kotak.length - 1].focus();
}

function buangRencana(i) {
	ingatAreal();
	formAreal.baris.splice(i, 1);
	tampilAreal();
}

// isian di layar disalin ke formAreal supaya tidak hilang waktu tabelnya digambar ulang
function ingatAreal() {
	var baris = document.querySelectorAll('#formAreal tr[data-areal]');
	for (var j = 0; j < baris.length; j++) {
		var i = Number(baris[j].getAttribute('data-areal')), x = formAreal.baris[i];
		Object.keys(formAreal.kolom).forEach(function (k) {
			x[k] = nilaiAreal(baris[j], k, i);
		});
		if (x.baru) {
			x.divisi = baris[j].querySelector('[data-nama=divisibaru]').value;
			x.blok = baris[j].querySelector('[data-nama=blokbaru]').value.replace(/^\s+|\s+$/g, '').toUpperCase();
		}
	}
}

function tampilAreal() {
	var d = formAreal, h = '', i, k, kolom = Object.keys(d.kolom), divisi = {};
	var buka = d.tutup == '';
	var tombol = (buka ? '<button class=mybutton onclick=simpanAreal()>Periksa dan Simpan</button> <button class=mybutton onclick=ulangAreal()>Isi dari Tahun Lalu / Setup Blok</button> <button class=mybutton onclick=tambahRencana()>Tambah Rencana TB</button> ' : '') + '<button class=mybutton onclick=tutupForm()>Tutup</button>';
	h += '<style>#formAreal th{position:sticky;top:0;z-index:2;}#formAreal td{white-space:nowrap;}#formAreal tfoot td{position:sticky;bottom:0;background-color:#DCE8F5;font-weight:bold;}'
		+ '#formAreal .hitung{text-align:right;color:#333333;}#formAreal .barTombol{position:sticky;bottom:0;z-index:5;margin:8px -8px -8px;padding:8px;background-color:#E3EEF9;border-top:1px solid #9DB9D6;}</style>';
	h += '<div id=formAreal style="border:1px solid #9DB9D6;border-radius:4px;padding:8px;margin:4px 0 10px;background-color:#F7FBFF;">';
	h += '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;"><div><div style="font-size:16px;font-weight:bold;line-height:22px;">Areal Kebun, unit ' + amanHtml(d.unit) + ' tahun ' + d.tahun + '</div>'
		+ '<div style="font-size:13px;line-height:18px;">Terisi dari ' + amanHtml(d.sumber) + '. Isi Ha dan pokok per blok, sama dengan sheet Areal di Excel.</div></div><div style="white-space:nowrap;">' + tombol + '</div></div>';
	if (!buka) {
		h += '<div style="padding:6px;margin:5px 0;background-color:#FCF3CF;color:#7D6608;">Budget unit ini sudah ditutup (' + amanHtml(d.tutup) + '), Areal hanya bisa dilihat.</div>';
	} else if (d.kegiatan) {
		h += '<div style="padding:6px;margin:5px 0;background-color:#FCF3CF;color:#7D6608;">Luas berubah = biaya kegiatan dibagi ulang ke blok (total dan sebaran bulan tetap). Dampaknya tampil dulu sebelum disimpan.</div>';
	}
	for (i = 0; i < d.baris.length; i++) {
		if (d.baris[i].divisi != '') {
			divisi[d.baris[i].divisi] = 1;
		}
	}
	h += '<div style="margin:6px 0;">Divisi: <select id=saringAreal onchange=saringAreal() style="width:160px;"><option value="">Semua</option>';
	Object.keys(divisi).sort().forEach(function (x) {
		h += '<option value="' + amanHtml(x) + '">' + amanHtml(x) + '</option>';
	});
	h += '</select> <small>' + d.baris.length + ' blok &middot; Mutasi = Ha TM+TBM dikurangi Ha tahun lalu <span title="Rencana TB yang bloknya belum ada di Setup Blok: klik Tambah Rencana TB, luas dan biayanya disimpan di divisi." style="cursor:help;color:#1F6FB2;">(?)</span></small></div>';
	h += '<div class=gulirAreal style="overflow:auto;max-height:62vh;border:1px solid #C8C8C8;"><table class=sortable cellspacing=1 cellpadding=3 border=0 width=100%><thead><tr class=rowheader><th>Divisi</th><th>Blok</th><th>Inti/ Plasma</th><th>Tahun Tanam</th><th>Ha Tahun Lalu</th>';
	for (k = 0; k < kolom.length; k++) {
		h += '<th>' + amanHtml(d.kolom[kolom[k]]) + '</th>';
	}
	h += '<th>Ha Planted</th><th>Mutasi Ha</th></tr></thead><tbody>';
	for (i = 0; i < d.baris.length; i++) {
		var b = d.baris[i];
		h += '<tr class=rowcontent data-areal="' + i + '" data-divisi="' + amanHtml(b.divisi) + '"' + (b.tb ? ' style="background-color:#EEF4FB;" title="Rencana TB, bloknya belum ada di Setup Blok"' : '') + '><td>' + (b.baru ? pilihDivisi(b.divisi) : amanHtml(b.divisi)) + '</td><td>'
			+ (b.baru ? '<input type=text class=myinputtext data-nama=blokbaru maxlength=10 placeholder="mis. L19P" style="width:62px;" value="' + amanHtml(b.blok) + '">' : amanHtml(b.blok))
			+ (b.tb && buka ? ' <img src=images/application/application_delete.png class=resicon style="width:14px;height:14px;vertical-align:middle;" title="Buang baris ini" onclick="buangRencana(' + i + ')">' : '') + '</td><td>' + amanHtml(b.ip) + '</td><td>' + amanHtml(b.tt) + '</td><td class=hitung>' + rapiAngka(b.halalu, 2) + '</td>';
		for (k = 0; k < kolom.length; k++) {
			var pokok = kolom[k].indexOf('pkk') == 0;
			h += '<td>' + (b.tb && kolom[k].indexOf('tb') + 2 != kolom[k].length ? '' : buka ? kotakAngka(kolom[k], b[kolom[k]], pokok ? 70 : 64, '', pokok ? 0 : 2) : '<div class=hitung>' + rapiAngka(b[kolom[k]], pokok ? 0 : 2) + '</div>') + '</td>';
		}
		h += '<td class="hitung planted"></td><td class="hitung mutasi"></td></tr>';
	}
	h += '</tbody><tfoot><tr><td colspan=4>Total</td><td class=hitung id=arealLalu></td>';
	for (k = 0; k < kolom.length; k++) {
		h += '<td class=hitung data-total="' + kolom[k] + '"></td>';
	}
	h += '<td class=hitung id=arealPlanted></td><td class=hitung id=arealMutasi></td></tr></tfoot></table></div>';
	h += '<div class=barTombol>' + tombol + (buka ? ' <small title="Periksa dan Simpan memeriksa blok ke Setup Blok, lalu menampilkan Areal lama dan baru serta dampaknya ke pembagian kegiatan.">Data baru tersimpan sesudah klik Simpan di jendela pemeriksaan.</small>' : '') + '</div></div>';
	tampilForm(h);
	pasangSelect2(document.getElementById('formAreal'));
	hitungAreal();
}

function pilihDivisi(isi) {
	var h = '<select data-nama=divisibaru style="width:92px;"><option value="">Divisi</option>';
	formAreal.divisi.forEach(function (x) {
		h += opsi(x, x, x == isi);
	});
	return h + '</select>';
}

function nilaiAreal(tr, nama, i) {
	var el = tr.querySelector('[data-nama="' + nama + '"]');
	return el ? nilaiAngka(el) : Number(formAreal.baris[i][nama]) || 0;
}

function hitungAreal() {
	var d = formAreal, kolom = Object.keys(d.kolom), tot = {}, lalu = 0, planted = 0, mutasi = 0, k;
	var baris = document.querySelectorAll('#formAreal tr[data-areal]');
	for (var j = 0; j < baris.length; j++) {
		var tr = baris[j], i = Number(tr.getAttribute('data-areal')), tanam = 0;
		for (k = 0; k < kolom.length; k++) {
			var n = nilaiAreal(tr, kolom[k], i);
			tot[kolom[k]] = (tot[kolom[k]] || 0) + n;
		}
		tanam = nilaiAreal(tr, 'ha tm', i) + nilaiAreal(tr, 'ha tbm3', i) + nilaiAreal(tr, 'ha tbm2', i) + nilaiAreal(tr, 'ha tbm1', i);
		var p = tanam + nilaiAreal(tr, 'ha rencana tb', i), m = tanam - d.baris[i].halalu;
		tr.querySelector('.planted').textContent = rapiAngka(Math.round(p * 100) / 100, 2);
		tr.querySelector('.mutasi').textContent = Math.abs(m) < 0.005 ? '-' : rapiAngka(Math.round(m * 100) / 100, 2);
		lalu += d.baris[i].halalu;
		planted += p;
		mutasi += m;
	}
	for (k = 0; k < kolom.length; k++) {
		document.querySelector('#formAreal [data-total="' + kolom[k] + '"]').textContent = rapiAngka(Math.round((tot[kolom[k]] || 0) * 100) / 100, kolom[k].indexOf('pkk') == 0 ? 0 : 2);
	}
	document.getElementById('arealLalu').textContent = rapiAngka(Math.round(lalu * 100) / 100, 2);
	document.getElementById('arealPlanted').textContent = rapiAngka(Math.round(planted * 100) / 100, 2);
	document.getElementById('arealMutasi').textContent = rapiAngka(Math.round(mutasi * 100) / 100, 2);
}

function saringAreal() {
	var pilih = document.getElementById('saringAreal').value, baris = document.querySelectorAll('#formAreal tr[data-areal]');
	for (var i = 0; i < baris.length; i++) {
		baris[i].style.display = (pilih == '' || baris[i].getAttribute('data-divisi') == pilih) ? '' : 'none';
	}
}

function ulangAreal() {
	alertify.confirm('Isi Ulang Areal', 'Isian di form diganti dengan Areal tahun ' + (formAreal.tahun - 1) + ' (kalau belum ada, dari Setup Blok). Belum ada yang tersimpan sampai Anda klik Periksa dan Simpan. Lanjut?', function () {
		bukaAreal(1);
	}, function () { }).set('labels', { ok: 'Isi Ulang', cancel: 'Batal' });
}

function simpanAreal() {
	var d = formAreal, kolom = Object.keys(d.kolom), isi = [], baris = document.querySelectorAll('#formAreal tr[data-areal]');
	ingatAreal();
	for (var r = 0; r < d.baris.length; r++) {
		if (d.baris[r].baru && (d.baris[r].divisi == '' || !/^[A-Z0-9 ]{1,10}$/.test(d.baris[r].blok))) {
			alertify.alert('Info', 'Rencana TB baru: pilih Divisi dan isi nama Blok (huruf dan angka, misalnya L19P), atau buang barisnya.');
			return;
		}
	}
	for (var j = 0; j < baris.length; j++) {
		var i = Number(baris[j].getAttribute('data-areal')), x = { divisi: d.baris[i].divisi, blok: d.baris[i].blok };
		for (var k = 0; k < kolom.length; k++) {
			x[kolom[k]] = nilaiAreal(baris[j], kolom[k], i);
		}
		isi.push(x);
	}
	var param = 'method=arealhitung&tahun=' + encodeURIComponent(d.tahun) + '&unit=' + encodeURIComponent(d.unit) + '&jenis=KEBUN&isi=' + encodeURIComponent(JSON.stringify(isi));
	kirimUbah(param, function (hasil) {
		alertify.confirm('Simpan Areal ' + d.unit + ' ' + d.tahun, '<div style="max-height:60vh;overflow:auto;">' + hasil + '</div>'
			+ '<p style="margin:8px 0 2px;">Alasan (boleh kosong)</p><input type=text id=alasanAreal class=myinputtext maxlength=200 style="width:98%;">',
			function () {
				kirimUbah(param.replace('method=arealhitung', 'method=arealsimpan') + '&alasan=' + encodeURIComponent(document.getElementById('alasanAreal').value), function (pesan) {
					tutupForm();
					alertify.success(amanHtml(pesan));
					segarkanRincian();
				});
			},
			function () { }
		).set('labels', { ok: 'Simpan', cancel: 'Batal' }).resizeTo('80%', '80%');
	});
}

// Ukuran dipasang dua kali: popup yang baru saja ditutup masih menghapus ukurannya setelah dibuka lagi
// Petunjuk lengkap Upload Excel di jendela terpisah, supaya kotak Cara pakai tetap pendek
function bukaPetunjuk() {
	bukaPopup2('Petunjuk lengkap Upload Excel', "<div style='overflow:auto;height:100%;width:100%;'>" + document.getElementById('isiPetunjuk').innerHTML + '</div>', '70%', '80%');
}

function bukaPopup2(judul, isi, lebar, tinggi) {
	var popup = alertify.popup2(judul, isi).set({ 'resizable': true, 'maximizable': true, 'overflow': false, 'autoReset': false });
	popup.resizeTo(lebar, tinggi);
	setTimeout(function () {
		if (popup.isOpen() && popup.elements.dialog.style.width == '') {
			popup.resizeTo(lebar, tinggi);
		}
	}, 700);
}

function riwayatUbah() {
	kirimUbah('method=riwayat&tahun=' + encodeURIComponent(dilihat.tahun) + '&unit=' + encodeURIComponent(dilihat.unit) + '&jenis=' + encodeURIComponent(dilihat.jenis), function (isi) {
		bukaPopup2('Riwayat Perubahan ' + dilihat.unit + ' ' + dilihat.tahun, "<div style='overflow:auto;height:100%;width:100%;'>" + isi + '</div>', '92%', '80%');
	});
}

/* ---- angka: nilai asli disimpan di data-nilai, yang terlihat hanya bentuk rapinya ---- */
function rapiAngka(n, desimal) {
	return Number(n).toLocaleString('en-US', { maximumFractionDigits: desimal === undefined ? 5 : desimal });
}

// desimal: jumlah desimal yang tampil (nilai asli di data-nilai tetap presisi)
function kotakAngka(nama, nilai, lebar, lain, desimal) {
	nilai = Number(nilai) || 0;
	return '<input type=text class="myinputtextnumber" data-nama="' + nama + '" data-nilai="' + nilai + '"' + (desimal === undefined ? '' : ' data-desimal="' + desimal + '"') + ' value="' + (nilai == 0 ? '' : rapiAngka(nilai, desimal)) + '" style="width:' + lebar + 'px;text-align:right;" onfocus=this.select() onchange=gantiAngka(this) ' + (lain || '') + '>';
}

function desimalAngka(el) {
	var d = el.getAttribute('data-desimal');
	return d === null ? undefined : Number(d);
}

function isiAngka(el, n) {
	el.setAttribute('data-nilai', n);
	el.value = n == 0 ? '' : rapiAngka(n, desimalAngka(el));
	el.style.backgroundColor = '';
}

function nilaiAngka(el) {
	return Number(el.getAttribute('data-nilai')) || 0;
}

function cariIsian(nama, wadah) {
	return (wadah || document.getElementById('formUbah')).querySelector('[data-nama="' + nama + '"]');
}

function duaBelas(nama, wadah) {
	var hasil = [];
	for (var i = 0; i < 12; i++) {
		var el = cariIsian(nama + i, wadah);
		hasil.push(el ? nilaiAngka(el) : 0);
	}
	return hasil;
}

function jumlahkan(daftar) {
	return daftar.reduce(function (a, b) { return a + b; }, 0);
}

// Bagi total menurut bobot, sisa pembulatan masuk ke bulan yang bobotnya terbesar
function bagiBulan(total, bobot, desimal) {
	var jumlah = jumlahkan(bobot), kali = Math.pow(10, desimal), hasil = [], pakai = 0, besar = 0;
	for (var i = 0; i < bobot.length; i++) {
		hasil[i] = jumlah > 0 ? Math.round(total * bobot[i] / jumlah * kali) / kali : 0;
		pakai += hasil[i];
		if (bobot[i] > bobot[besar]) {
			besar = i;
		}
	}
	if (jumlah > 0) {
		hasil[besar] = Math.round((hasil[besar] + total - pakai) * kali) / kali;
	}
	return hasil;
}

function isiDuaBelas(nama, nilai, wadah) {
	for (var i = 0; i < 12; i++) {
		isiAngka(cariIsian(nama + i, wadah), nilai[i]);
	}
}

function gantiAngka(el) {
	var teks = el.value.replace(/,/g, '').trim();
	if (!/^\d*\.?\d*$/.test(teks) || teks == '.') {
		el.style.backgroundColor = '#FFCCCC';
		alertify.alert('Info', 'Isi dengan angka, contoh 1500000 atau 12.5 (titik untuk desimal).');
		el.value = nilaiAngka(el) == 0 ? '' : rapiAngka(nilaiAngka(el), desimalAngka(el));
		return;
	}
	isiAngka(el, Number(teks) || 0);
	if (el.closest('#formAreal')) {
		hitungAreal();
		return;
	}
	var nama = el.getAttribute('data-nama'), baris = el.closest('tbody[data-baris]'), bln;
	// setahun dan per bulan saling mengikuti
	if (nama == 'fisik') {
		bln = duaBelas('f');
		isiDuaBelas('f', bagiBulan(nilaiAngka(el), jumlahkan(bln) > 0 ? bln : [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1], 5));
		tkIkutTarif();
	} else if (/^f\d+$/.test(nama)) {
		isiAngka(cariIsian('fisik'), Math.round(jumlahkan(duaBelas('f')) * 100000) / 100000);
		tkIkutTarif();
	} else if (nama == 'tarif') {
		tkIkutTarif(true);
	} else if (nama == 'tk' && cariIsian('tarif')) {
		var fisik = nilaiAngka(cariIsian('fisik'));
		isiAngka(cariIsian('tarif'), fisik > 0 ? nilaiAngka(el) / fisik : 0);
	} else if (nama == 'jumlah' && baris) {
		bln = duaBelas('m', baris);
		if (jumlahkan(bln) > 0) {
			isiDuaBelas('m', bagiBulan(nilaiAngka(el), bln, 5), baris);
		}
	} else if (/^m\d+$/.test(nama) && baris) {
		isiAngka(cariIsian('jumlah', baris), Math.round(jumlahkan(duaBelas('m', baris)) * 100000) / 100000);
	} else if ((nama == 'qty' || nama == 'hargacapex') && !formUbah.cicil) {
		isiBulanBeli();
	} else if (nama == 'qty' || nama == 'hargacapex') {
		bln = duaBelas('c');
		if (jumlahkan(bln) > 0) {
			isiDuaBelas('c', bagiBulan(Math.round(nilaiAngka(cariIsian('qty')) * nilaiAngka(cariIsian('hargacapex')) * 100) / 100, bln, 2));
		}
	}
	hitungForm();
}

/* ---- form ---- */
function tampilFormUbah() {
	var d = formUbah, x = d.isi || {}, h = '', i;
	var judul = { KEGIATAN: 'Kegiatan', UMUM: 'Biaya Umum', CAPEX: 'Capex' }[d.bagian];
	var tombol = '<button class=mybutton onclick=simpanUbah()>Periksa dan Simpan</button> <button class=mybutton onclick=tutupForm()>Batal</button>';
	h += '<style>#formUbah table.isian td{padding:3px 6px;vertical-align:middle;}#formUbah table.isian td:first-child{width:150px;white-space:nowrap;}'
		+ '#formUbah fieldset{display:block;margin:8px 0;min-width:0;box-sizing:border-box;}#formUbah .hitung{text-align:right;white-space:nowrap;}'
		+ '#formUbah table.lebar{width:100%;}#formUbah table.lebar td,#formUbah table.lebar th{white-space:nowrap;}#formUbah .kosong td{text-align:center;color:#777777;font-style:italic;padding:6px;}'
		+ '#formUbah .select2-container{text-align:left;}#formUbah .buang{width:14px;height:14px;cursor:pointer;}#formUbah input[readonly]{background-color:#EEEEEE;color:#555555;}'
		+ '#formUbah .barTombol{position:sticky;bottom:0;z-index:5;margin:8px -8px -8px;padding:8px;background-color:#E3EEF9;border-top:1px solid #9DB9D6;}</style>';
	h += '<div id=formUbah style="border:1px solid #9DB9D6;border-radius:4px;padding:8px;margin:4px 0 10px;background-color:#F7FBFF;">';
	h += '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;"><div style="font-size:16px;font-weight:bold;line-height:22px;">' + (d.pindah ? 'Pindahkan ' : d.aksi == 'TAMBAH' ? 'Tambah ' : 'Ubah ') + judul + ', unit ' + amanHtml(d.unit) + ' tahun ' + amanHtml(d.tahun) + '</div><div style="white-space:nowrap;">' + tombol + '</div></div>';
	if (d.judul) {
		h += '<div style="font-size:14px;line-height:20px;">' + amanHtml(d.judul) + '</div>';
	}
	for (i = 0; i < d.catatan.length; i++) {
		h += '<div style="padding:6px;margin:5px 0;background-color:#FCF3CF;color:#7D6608;">' + amanHtml(d.catatan[i]) + '</div>';
	}
	h += d.bagian == 'CAPEX' ? formCapex(d, x) : formBiaya(d, x);
	h += '<fieldset><legend><b>Total</b></legend><div id=totalUbah></div></fieldset>';
	h += '<div class=barTombol>' + tombol + ' <small>Periksa dan Simpan menghitung dulu di server dan menampilkan total lama, baru, dan selisih. Data tersimpan sesudah Anda klik Simpan di jendela itu.</small></div></div>';
	tampilForm(h);

	if (d.bagian == 'KEGIATAN') {
		for (i = 0; i < (x.material || []).length; i++) {
			tambahMaterial(x.material[i]);
		}
	}
	for (i = 0; d.vra && i < (x.vra || []).length; i++) {
		tambahVra(x.vra[i]);
	}
	pasangSelect2(document.getElementById('formUbah'));
	if (d.bagian == 'KEGIATAN' && (d.aksi == 'TAMBAH' || d.pindah)) {
		gantiFaseForm();
	}
	hitungForm();
}

function opsi(nilai, teks, pilih, lain) {
	return '<option value="' + amanHtml(nilai) + '"' + (pilih ? ' selected' : '') + (lain || '') + '>' + amanHtml(teks) + '</option>';
}

function barisBulan(judul, nama, nilai, lebar, akhir, lain, desimal) {
	var h = '<tr class=rowcontent><td nowrap>' + judul + '</td>';
	for (var i = 0; i < 12; i++) {
		h += '<td align=center>' + kotakAngka(nama + i, nilai ? nilai[i] : 0, lebar, lain, desimal) + '</td>';
	}
	return h + '<td class=hitung id=' + akhir + '></td></tr>';
}

function kepalaBulan(awal) {
	var h = '<table class="sortable lebar" cellspacing=1 cellpadding=3 border=0><thead><tr class=rowheader><th align=center style="width:60px;">' + awal + '</th>';
	for (var i = 0; i < 12; i++) {
		h += '<th align=center>' + namaBulan[i] + '</th>';
	}
	return h + '<th align=center>Setahun</th></tr></thead><tbody>';
}

function formBiaya(d, x) {
	var h = '<fieldset><legend><b>Isi</b></legend><table class=isian border=0>', i, kegiatan = d.bagian == 'KEGIATAN';
	if (d.pindah) {
		var ubahLagi = "ubahBaris('KEGIATAN','" + amanHtml(d.kode) + "','UBAH','" + d.asal + "'";
		h = '<fieldset><legend><b>Pindahkan ke Fase Baru</b></legend><table class=isian border=0><tr><td>Bagian yang dipindah</td><td>' + kotakAngka('persenpindah', d.pindah, 80, '', 4).replace('gantiAngka(this)', '"gantiAngka(this);gantiPersenPindah(this)"') + ' %'
			+ ' <small>Dari ' + amanHtml(d.kode) + ' fase ' + amanHtml(d.asal) + '. Sisanya tetap di sana. Isi di bawah adalah bagian yang dipindah, boleh disesuaikan.</small></td></tr>'
			+ '<tr><td>Fase Baru</td><td><select data-nama=fase style="width:220px;" onchange=gantiFaseForm()>';
		for (i = 0; i < d.fase.length; i++) {
			h += opsi(d.fase[i][0], d.fase[i][1], d.fase[i][0] == d.pilihfase);
		}
		h += '</select></td></tr><tr><td>Kegiatan Baru</td><td><select data-nama=kegiatan class=pilihCari style="width:420px;" onchange=gantiKegiatanForm()></select>'
			+ ' <small>Kalau kegiatan itu sudah ada, nilainya ditambahkan ke sana.</small></td></tr></table>'
			+ '<small>Tidak perlu dipindah? <a href="javascript:void(0)" onclick="' + ubahLagi + ')">Ubah nilainya saja</a></small></fieldset><fieldset><legend><b>Isi yang Dipindah</b></legend><table class=isian border=0>';
	} else if (kegiatan && (d.aksi == 'TAMBAH' || d.fase.length > 1)) {
		h += '<tr><td>Sheet Fase</td><td><select data-nama=fase style="width:220px;" onchange=' + (d.aksi == 'TAMBAH' ? 'gantiFaseForm()' : '"ubahBaris(\'KEGIATAN\',\'' + amanHtml(d.kode) + '\',\'UBAH\',this.value)"') + '>';
		for (i = 0; i < d.fase.length; i++) {
			h += opsi(d.fase[i][0], d.fase[i][1], d.fase[i][0] == d.pilihfase);
		}
		h += '</select>' + (d.aksi == 'TAMBAH' ? '' : ' <small>Kegiatan ini ada di lebih dari satu sheet fase, diubah satu per satu.</small>') + '</td></tr>';
	}
	if (kegiatan && d.aksi == 'TAMBAH') {
		h += '<tr class=pilihMaster><td>Kegiatan</td><td><select data-nama=kegiatan class=pilihCari style="width:420px;" onchange=gantiKegiatanForm()></select></td></tr>'
			+ '<tr><td></td><td><label><input type=checkbox id=kegiatanBaru onclick=gantiKegiatanBaru()> Pengajuan baru (belum ada di sistem)</label> <small>Kegiatan yang belum ada di Setup Kegiatan: isi Nama Kegiatan dan No Akun, kode request newreq dibuat otomatis dan ditandai [BARU].</small></td></tr>';
	}
	var req = kegiatan && d.aksi == 'UBAH' && !d.pindah && /^(newreq|conserv)/i.test(d.kode);
	if (kegiatan && (d.aksi == 'TAMBAH' || req)) {
		var tampak = req ? '' : ' style="display:none;"';
		h += '<tr class=isiBaru' + tampak + '><td>Nama Kegiatan</td><td><input type=text class=myinputtext data-nama=namabaru maxlength=100 style="width:412px;" value="' + amanHtml(x.nama) + '"></td></tr>'
			+ '<tr class=isiBaru' + tampak + '><td>No Akun</td><td><select data-nama=akunbaru class=pilihCari style="width:420px;"><option value=""></option>';
		for (i = 0; i < (d.akunbaru || []).length; i++) {
			h += opsi(d.akunbaru[i][0], d.akunbaru[i][0] + ' - ' + d.akunbaru[i][1], d.akunbaru[i][0] == x.akun);
		}
		h += '</select></td></tr>';
	}
	if (!kegiatan && d.aksi == 'TAMBAH') {
		h += '<tr class=pilihMaster><td>No Akun</td><td><select data-nama=akun class=pilihCari style="width:420px;"><option value=""></option>';
		for (i = 0; i < d.akun.length; i++) {
			h += opsi(d.akun[i][0], d.akun[i][0] + ' - ' + d.akun[i][1]);
		}
		h += '</select></td></tr>'
			+ '<tr><td></td><td><label><input type=checkbox id=akunBaru onclick=gantiAkunBaru()> Pengajuan baru (belum ada di sistem)</label> <small>Akun yang belum ada di Daftar Akun: isi Nama Akun, kode boleh diketik (diawali newreq atau Conserv) atau dikosongkan supaya dibuat otomatis. Ditandai [BARU].</small></td></tr>'
			+ '<tr class=isiBaru style="display:none;"><td>Kode Akun Baru</td><td><input type=text class=myinputtext data-nama=kodeakunbaru maxlength=11 style="width:150px;" placeholder="otomatis"></td></tr>'
			+ '<tr class=isiBaru style="display:none;"><td>Nama Akun</td><td><input type=text class=myinputtext data-nama=namaakunbaru maxlength=100 style="width:412px;"></td></tr>';
	}
	if (kegiatan) {
		// Fisik dulu, lalu Rp/Satuan: Tenaga Kerja = Fisik x Rp/Satuan. Tenaga Kerja tetap boleh diketik, Rp/Satuan menyesuaikan.
		h += '<tr><td>Fisik setahun</td><td>' + kotakAngka('fisik', x.fisik, 150, '', 2) + ' Satuan <input type=text class=myinputtext data-nama=satuan maxlength=15 style="width:70px;" title="Satuan" value="' + amanHtml(x.satuan) + '">'
			+ ' <small>Terbagi ke 12 bulan mengikuti pola sebaran (rata kalau belum ada).</small></td></tr>'
			+ '<tr><td>Rp/Satuan TK</td><td>' + kotakAngka('tarif', x.fisik > 0 ? x.tk / x.fisik : 0, 150, '', 2) + ' <small>Tenaga Kerja = Fisik x Rp/Satuan.</small></td></tr>';
	}
	h += '<tr><td>Tenaga Kerja (Rp)</td><td>' + kotakAngka('tk', x.tk, 150) + '</td></tr>';
	if (!kegiatan) {
		h += '<tr><td>Material (Rp)</td><td>' + kotakAngka('material', x.material, 150) + '</td></tr>';
	}
	if (!kegiatan && !d.vra) {
		h += '<tr><td>VRA (Rp)</td><td>' + kotakAngka('vrarp', x.vrarp, 150) + '</td></tr>';
	}
	h += '<tr><td>Kontrak (Rp)</td><td>' + kotakAngka('kontrak', x.kontrak, 150) + '</td></tr>';
	if (kegiatan) {
		h += '<tr><td>Rotasi</td><td>' + kotakAngka('rotasi', x.rotasi, 150) + '</td></tr>';
	}
	h += '</table>' + (kegiatan ? '<small>Biaya baris ini dibagi otomatis ke blok menurut luas di Areal, tidak perlu memilih blok.</small>' : '') + '</fieldset>';
	if (kegiatan) {
		h += '<fieldset><legend><b>Material</b></legend><table class="sortable lebar" id=tabelMaterial cellspacing=1 cellpadding=4 border=0><thead><tr class=rowheader><th align=center>Barang</th><th align=center style="width:110px;">Jumlah</th><th align=center style="width:60px;">Sat</th><th align=center style="width:130px;">Harga (Rp)</th><th align=center style="width:130px;">Total (Rp)</th><th align=center style="width:140px;">Jadwal</th><th style="width:24px;"></th></tr></thead>'
			+ '<tfoot class=kosong><tr class=rowcontent><td colspan=7>Belum ada barang</td></tr></tfoot></table>'
			+ '<button class=mybutton style="margin-top:5px;" onclick="tambahMaterial(null)">Tambah Barang</button></fieldset>';
	}
	if (d.vra) {
		h += '<fieldset><legend><b>VRA</b></legend><table class="sortable lebar" id=tabelVra cellspacing=1 cellpadding=4 border=0><thead><tr class=rowheader><th align=center>Kendaraan / Alat</th><th align=center style="width:120px;">Lokasi</th><th align=center style="width:110px;">HM/KM</th><th align=center style="width:130px;">Rp per HM/KM</th><th align=center style="width:130px;">Total (Rp)</th><th style="width:24px;"></th></tr></thead>'
			+ '<tfoot class=kosong><tr class=rowcontent><td colspan=6>Belum ada kendaraan</td></tr></tfoot></table>'
			+ '<button class=mybutton style="margin-top:5px;" onclick="tambahVra(null)">Tambah Kendaraan</button> <small>Tarif diambil dari budget kendaraan yang tersimpan.</small></fieldset>';
	}
	// % tersimpan sebagai pecahan, di form ditulis persen
	var persen = x.persen ? x.persen.map(function (n) { return Math.round(n * 100 * 1000000) / 1000000; }) : null;
	h += '<fieldset><legend><b>Sebaran 12 Bulan</b></legend><div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;"><span id=ringkasSebaran></span>'
		+ '<button class=mybutton id=tombolSebaran onclick=bukaSebaran()>Ubah per bulan</button></div>'
		+ '<div id=tabelSebaran style="display:none;margin-top:6px;"><label><input type=checkbox id=ikutSebaran onclick=gantiSebaran()' + (persen ? '' : ' checked') + '> ' + (kegiatan ? '% mengikuti Fisik per bulan (rata 12 bulan kalau Fisik kosong)' : 'Bagi rata 12 bulan') + '</label>'
		+ '<div style="overflow:auto;margin-top:4px;">' + kepalaBulan('') + (kegiatan ? barisBulan('Fisik', 'f', x.bulanfisik, 70, 'jmlFisik', '', 2) : '') + barisBulan('%', 'p', persen, 70, 'jmlPersen', persen ? '' : 'readonly', 2)
		+ '<tr class=rowcontent><td>Rp</td>';
	for (i = 0; i < 12; i++) {
		h += '<td class=hitung id=rpBulan' + i + '></td>';
	}
	return h + '<td class=hitung id=jmlRp style="font-weight:bold;"></td></tr></tbody></table></div></div></fieldset>';
}

function bukaSebaran() {
	var t = document.getElementById('tabelSebaran'), buka = t.style.display == 'none';
	t.style.display = buka ? '' : 'none';
	document.getElementById('tombolSebaran').textContent = buka ? 'Sembunyikan per bulan' : 'Ubah per bulan';
}

// satu baris keterangan sebaran: dasar pembagiannya dan bulan terbesar
function ringkasSebaran(rp) {
	var el = document.getElementById('ringkasSebaran');
	if (!el) {
		return;
	}
	var ikut = document.getElementById('ikutSebaran').checked, f = formUbah.bagian == 'KEGIATAN' ? jumlahkan(duaBelas('f')) : 0, total = jumlahkan(rp), besar = 0, i;
	for (i = 1; i < 12; i++) {
		if (rp[i] > rp[besar]) {
			besar = i;
		}
	}
	var rata = rp.every(function (n) { return Math.abs(n - total / 12) <= 1; });
	el.innerHTML = (ikut ? (f > 0 ? 'Mengikuti Fisik per bulan' : 'Rata 12 bulan') : '% per bulan diisi sendiri')
		+ (total > 0 && !rata ? ' &middot; terbesar ' + namaBulan[besar] + ' Rp ' + rapiAngka(rp[besar], 0) + ' (' + rapiAngka(rp[besar] / total * 100, 1) + '%)' : (total > 0 ? ' &middot; Rp ' + rapiAngka(total / 12, 0) + ' per bulan' : ''));
}

function formCapex(d, x) {
	var h = '<fieldset><legend><b>Isi</b></legend><table class=isian border=0><tr><td>Akun dan Jenis Aset</td><td><select data-nama=aset class=pilihCari style="width:460px;"><option value=""></option>', i, ada = false;
	for (i = 0; i < d.aset.length; i++) {
		var pilih = x.aset == d.aset[i][0] && x.akun == d.aset[i][2];
		ada = ada || pilih;
		h += opsi(d.aset[i][0] + '|' + d.aset[i][2], d.aset[i][2] + ' ' + d.aset[i][3] + ' / ' + d.aset[i][0] + ' - ' + d.aset[i][1], pilih);
	}
	if (x.aset && !ada) {
		h += opsi(x.aset + '|' + x.akun, x.akun + ' / ' + x.namaaset, true);
	}
	// barang baru (belum ada di master): kode request newreq_ dibuat server. Capex lama tanpa kode barang dianggap barang baru.
	var baru = d.aksi == 'UBAH' && (!x.barang || /^(newreq|conserv)/i.test(x.barang));
	h += '</select></td></tr><tr class=pilihMaster' + (baru ? ' style="display:none;"' : '') + '><td>Barang</td><td><select data-nama=barang class=pilihBarang style="width:460px;"><option value=""></option>' + (x.barang && !baru ? opsi(x.barang, x.namabarang, true) : '') + '</select></td></tr>'
		+ '<tr><td></td><td><label><input type=checkbox id=barangBaru onclick=gantiBarangBaru()' + (baru ? ' checked' : '') + '> Pengajuan baru (belum ada di sistem)</label>'
		+ ' <small>Barang yang belum ada di master barang. ' + (baru && x.barang ? 'Kode request ' + amanHtml(x.barang) + '.' : 'Kode request newreq_ dibuat otomatis.') + ' Isi Nama Item; baris ditandai [BARU].</small></td></tr>';
	[['nama', 'Nama Item', 200], ['spesifikasi', 'Spesifikasi', 200], ['kegunaan', 'Keterangan Kegunaan', 300]].forEach(function (b) {
		h += '<tr><td>' + b[1] + '</td><td><input type=text class=myinputtext data-nama=' + b[0] + ' maxlength=' + b[2] + ' style="width:452px;" value="' + amanHtml(x[b[0]]) + '"></td></tr>';
	});
	// satu bulan beli: Rp = Qty x Harga masuk ke bulan itu. Data yang tersebar di beberapa bulan dibuka dalam tabel 12 bulan (cicil).
	var isi = (x.bulan || []).filter(function (n) { return Number(n) > 0; }).length, satu = (x.bulan || []).findIndex(function (n) { return Number(n) > 0; });
	d.cicil = isi > 1;
	h += '<tr><td>Qty</td><td>' + kotakAngka('qty', x.qty, 150) + '</td></tr><tr><td>Harga Satuan (Rp)</td><td>' + kotakAngka('hargacapex', x.harga, 150) + '</td></tr>'
		+ '<tr id=barisBulanBeli' + (d.cicil ? ' style="display:none;"' : '') + '><td>Bulan beli</td><td><select data-nama=bulanbeli style="width:150px;" onchange=isiBulanBeli()>' + opsi('', 'Pilih bulan', satu < 0);
	for (i = 0; i < 12; i++) {
		h += opsi(String(i), namaBulan[i], !d.cicil && i == satu);
	}
	h += '</select> <small>Rp = Qty x Harga masuk ke bulan ini. Beli bertahap? <a href="javascript:void(0)" onclick="modeCicil(true)">Bagi ke beberapa bulan</a></small></td></tr></table></fieldset>';
	return h + '<fieldset id=kotakCicil' + (d.cicil ? '' : ' style="display:none;"') + '><legend><b>Rencana Beli per Bulan (Rp)</b></legend><div style="overflow:auto;">' + kepalaBulan('') + barisBulan('Rp', 'c', x.bulan, 92, 'jmlCapex') + '</tbody></table></div>'
		+ '<small>Jumlah Jan-Des harus sama dengan Qty x Harga. <a href="javascript:void(0)" onclick="modeCicil(false)">Kembali ke satu bulan beli</a></small></fieldset>';
}

function tambahMaterial(x) {
	var b = document.createElement('tbody'), info = x && formUbah.barang && formUbah.barang[x.barang];
	b.setAttribute('data-baris', 'material');
	x = x || { barang: '', jumlah: 0, harga: 0, bulan: null };
	// pengajuan baru (barang belum ada di sistem): nama, kelompok, dan satuan diisi sendiri, kode 311REQ001 dibuat server
	var baru = !!x.baru, kel = '<option value=""></option>';
	(formUbah.kelompokbarang || []).forEach(function (k) { kel += opsi(k[0], k[0] + ' ' + k[1], baru && x.kelompok == k[0]); });
	b.innerHTML = '<tr class=rowcontent><td><div class=pilihMaster' + (baru ? ' style="display:none;"' : '') + '><select data-nama=barang class=pilihBarang style="width:98%;"><option value=""></option>' + (x.barang && !baru ? opsi(x.barang, x.barang + ' - ' + (info ? info.namabarang : ''), true) : '') + '</select></div>'
		+ '<div class=isiBaru' + (baru ? '' : ' style="display:none;"') + '>' + (baru && x.barang ? '<b>' + amanHtml(x.barang) + '</b> [BARU]<br>' : '') + '<input type=text class=myinputtext data-nama=namabrg maxlength=100 placeholder="Nama barang" style="width:calc(98% - 80px);box-sizing:border-box;" value="' + amanHtml(baru ? x.nama : '') + '">'
		+ ' <input type=text class=myinputtext data-nama=satbrg maxlength=15 placeholder="Satuan" style="width:70px;box-sizing:border-box;" value="' + amanHtml(baru ? x.satuan : '') + '" onkeyup="cariIsian(\'sat\', this.closest(\'tbody\')).textContent = this.value">'
		+ '<div style="height:3px;"></div><select data-nama=kelbrg class=pilihKelompok style="width:98%;"' + (baru && x.barang ? ' disabled' : '') + '>' + kel + '</select><input type=hidden data-nama=kodebrg value="' + amanHtml(baru ? x.barang : '') + '"></div>'
		+ '<label style="white-space:nowrap;"><input type=checkbox data-nama=barubrg onclick=gantiMaterialBaru(this)' + (baru ? ' checked' : '') + (baru && x.barang ? ' disabled' : '') + '> Pengajuan baru (belum ada di sistem)</label></td>'
		+ '<td>' + kotakAngka('jumlah', x.jumlah, 100) + '</td><td align=center data-nama=sat>' + amanHtml(baru ? x.satuan : (info ? info.satuan : '')) + '</td><td>' + kotakAngka('harga', x.harga, 120) + '</td><td class=hitung data-nama=total></td>'
		+ '<td><select data-nama=jadwal style="width:130px;" onchange=gantiJadwal(this)>' + opsi('', 'Ikut kegiatan', !x.bulan) + opsi('1', 'Sendiri', !!x.bulan) + '</select></td><td align=center><img src=images/application/application_delete.png class=buang title="Hapus barang" onclick=buangBaris(this)></td></tr>';
	document.getElementById('tabelMaterial').appendChild(b);
	if (x.bulan) {
		barisJadwal(b, x.bulan);
	}
	pasangSelect2(b);
	hitungForm();
}

function barisJadwal(b, nilai) {
	var tr = document.createElement('tr'), h = '<td colspan=7 style="padding:4px 8px;white-space:normal;line-height:2;">Jumlah per bulan:';
	tr.className = 'rowcontent';
	for (var i = 0; i < 12; i++) {
		h += ' <label style="white-space:nowrap;">' + namaBulan[i] + ' ' + kotakAngka('m' + i, nilai[i], 55) + '</label>';
	}
	tr.innerHTML = h + '</td>';
	b.appendChild(tr);
}

function gantiJadwal(el) {
	var b = el.closest('tbody');
	if (el.value == '1') {
		var jumlah = nilaiAngka(cariIsian('jumlah', b));
		barisJadwal(b, bagiBulan(jumlah, bobotForm(), 5));
	} else if (b.rows.length > 1) {
		b.removeChild(b.rows[1]);
	}
	hitungForm();
}

function tambahVra(x) {
	var b = document.createElement('tbody'), d = formUbah, h, i, kunci = x ? x.jenis + '|' + x.vhc : '', ada = false;
	b.setAttribute('data-baris', 'vra');
	h = '<tr class=rowcontent><td><select data-nama=kendaraan class=pilihCari style="width:98%;"><option value=""></option>';
	for (i = 0; i < d.vra.length; i++) {
		var k = d.vra[i][0] + '|' + d.vra[i][1];
		ada = ada || k == kunci;
		h += opsi(k, d.vra[i][1] == '' ? d.vra[i][2] + ' (dibagi ke semua unitnya)' : d.vra[i][1] + ' - ' + d.vra[i][2], k == kunci, ' data-tarif="' + d.vra[i][3] + '"');
	}
	if (x && !ada) {
		h += opsi(kunci, x.vhc || x.jenis, true, ' data-tarif=0');
	}
	h += '</select></td><td><select data-nama=lokasi style="width:110px;">';
	for (i = 0; i < d.lokasi.length; i++) {
		h += opsi(d.lokasi[i], d.lokasi[i], x && x.lokasi == d.lokasi[i]);
	}
	if (x && d.lokasi.indexOf(x.lokasi) < 0) {
		h += opsi(x.lokasi, x.lokasi, true);
	}
	h += '</select></td><td>' + kotakAngka('hm', x ? x.hm : 0, 100) + '</td><td class=hitung data-nama=tarif></td><td class=hitung data-nama=total></td><td align=center><img src=images/application/application_delete.png class=buang title="Hapus kendaraan" onclick=buangBaris(this)></td></tr>';
	b.innerHTML = h;
	document.getElementById('tabelVra').appendChild(b);
	pasangSelect2(b);
	hitungForm();
}

function buangBaris(el) {
	var b = el.closest('tbody');
	b.parentNode.removeChild(b);
	hitungForm();
}

var teksSelect2 = {
	noResults: function () { return 'Tidak ada yang cocok'; },
	searching: function () { return 'Mencari...'; },
	errorLoading: function () { return 'Daftar gagal dimuat, coba lagi'; }
};

// Dropdown di form Upload dan Baru, dipasang sekali saat halaman dibuka
function pasangFilter() {
	jQuery('#jenisBudget, #unitTemplate, #jenisInput, #unitInput').select2({ width: 'style', language: teksSelect2 });
	// jQuery versi HISYS tidak menaruh kursor di kotak cari saat dropdown dibuka, jadi ditaruh sendiri supaya bisa langsung mengetik
	jQuery(document).on('select2:open', function () {
		setTimeout(function () {
			var cari = document.querySelector('.select2-container--open .select2-search__field');
			if (cari) {
				cari.focus();
			}
		}, 0);
	});
}

// Pilihan yang diganti lewat kode (bukan diklik) baru terlihat sesudah select2 diberi tahu.
// jQuery ikut menjalankan onchange di tag select, jadi dilepas dulu supaya gantiJenis() tidak memanggil dirinya sendiri.
function segarkanSelect2() {
	jQuery('#jenisBudget, #unitTemplate, #jenisInput, #unitInput').each(function () {
		var klik = this.onchange;
		this.onchange = null;
		jQuery(this).trigger('change.select2');
		this.onchange = klik;
	});
}

// Semua dropdown di form. Dipanggil lagi untuk baris Barang dan Kendaraan yang baru ditambah.
// jQuery(...), bukan $(...): js/drag.js memakai nama $ untuk getElementById
function pasangSelect2(wadah) {
	jQuery(wadah).find('select.pilihCari').not('.select2-hidden-accessible').select2({ placeholder: 'Pilih', width: 'style', language: teksSelect2 }).on('change', hitungForm);
	jQuery(wadah).find('select.pilihKelompok').not('.select2-hidden-accessible').select2({ placeholder: 'Pilih kelompok barang', width: 'style', language: teksSelect2 });
	jQuery(wadah).find('select').not('.pilihBarang, .select2-hidden-accessible').select2({ width: 'style', language: teksSelect2 });
	jQuery(wadah).find('select.pilihBarang').not('.select2-hidden-accessible').select2({
		placeholder: 'Ketik kode atau nama barang', width: 'style', allowClear: !!formUbah && formUbah.bagian == 'CAPEX', language: teksSelect2,
		ajax: {
			url: tujuanUpload, type: 'post', dataType: 'json', delay: 300,
			data: function (p) {
				return { method: 'ubahbarang', tahun: dilihat.tahun, unit: dilihat.unit, jenis: dilihat.jenis, bagian: formUbah.bagian, aksi: 'TAMBAH', cari: p.term || '' };
			}
		}
	}).on('select2:select', function (e) {
		var x = e.params.data, b = this.closest('tbody[data-baris]');
		if (b) {
			cariIsian('sat', b).textContent = x.satuan || '';
			if (x.harga > 0) {
				isiAngka(cariIsian('harga', b), x.harga);
			}
		} else if (cariIsian('nama') && cariIsian('nama').value == '') {
			cariIsian('nama').value = x.text.replace(/^\S+ - /, '');
		}
		hitungForm();
	});
}

function gantiFaseForm() {
	var fase = cariIsian('fase').value, h = '<option value=""></option>', d = formUbah;
	for (var i = 0; i < d.kegiatan.length; i++) {
		if (d.kegiatan[i][3] == fase) {
			h += opsi(d.kegiatan[i][0], d.kegiatan[i][0] + ' - ' + d.kegiatan[i][1], false, ' data-satuan="' + amanHtml(d.kegiatan[i][2]) + '"');
		}
	}
	var el = cariIsian('kegiatan');
	el.innerHTML = h;
	jQuery(el).trigger('change');
}

// persen yang dipindah diganti: isi form dihitung ulang dari baris asalnya
function gantiPersenPindah(el) {
	var persen = nilaiAngka(el);
	if (!(persen > 0 && persen <= 100)) {
		alertify.alert('Info', 'Isi lebih dari 0 sampai 100 persen.');
		return;
	}
	ubahBaris('KEGIATAN', formUbah.kode, 'UBAH', formUbah.asal, persen, { TM: 'TM', PNN: 'TM', TBM: 'TBM', 'LC-TB': 'TB' }[cariIsian('fase').value] || formUbah.ke);
}

function gantiMaterialBaru(el) {
	var b = el.closest('tbody');
	b.querySelector('div.pilihMaster').style.display = el.checked ? 'none' : '';
	b.querySelector('div.isiBaru').style.display = el.checked ? '' : 'none';
	cariIsian('sat', b).textContent = el.checked ? cariIsian('satbrg', b).value : '';
	hitungForm();
}

function gantiBarangBaru() {
	var baru = document.getElementById('barangBaru').checked;
	document.getElementById('formUbah').querySelectorAll('tr.pilihMaster').forEach(function (tr) { tr.style.display = baru ? 'none' : ''; });
}

// kegiatan baru tanpa kode: nama dan akun diisi sendiri, pilihan kegiatan master disembunyikan
function gantiKegiatanBaru() {
	var baru = document.getElementById('kegiatanBaru').checked, form = document.getElementById('formUbah');
	form.querySelectorAll('tr.isiBaru').forEach(function (tr) { tr.style.display = baru ? '' : 'none'; });
	form.querySelectorAll('tr.pilihMaster').forEach(function (tr) { tr.style.display = baru ? 'none' : ''; });
}

// biaya umum dengan akun yang belum ada di Daftar Akun: kode dan nama diisi sendiri, pilihan akun master disembunyikan
function gantiAkunBaru() {
	var baru = document.getElementById('akunBaru').checked, form = document.getElementById('formUbah');
	form.querySelectorAll('tr.isiBaru').forEach(function (tr) { tr.style.display = baru ? '' : 'none'; });
	form.querySelectorAll('tr.pilihMaster').forEach(function (tr) { tr.style.display = baru ? 'none' : ''; });
}

function gantiKegiatanForm() {
	var el = cariIsian('kegiatan'), o = el.options[el.selectedIndex];
	if (o && o.value != '') {
		cariIsian('satuan').value = o.getAttribute('data-satuan');
	}
}

// Tenaga Kerja = Fisik x Rp/Satuan. paksa: Rp/Satuan baru diketik (0 = Tenaga Kerja ikut 0)
function tkIkutTarif(paksa) {
	var tarif = cariIsian('tarif');
	if (tarif && (paksa || nilaiAngka(tarif) > 0)) {
		isiAngka(cariIsian('tk'), Math.round(nilaiAngka(cariIsian('fisik')) * nilaiAngka(tarif) * 100) / 100);
	}
}

// Capex satu bulan beli: Rp = Qty x Harga masuk ke bulan itu, bulan lain nol
function isiBulanBeli() {
	var el = cariIsian('bulanbeli'), rp = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
	if (!el || formUbah.cicil) {
		return;
	}
	if (el.value !== '') {
		rp[Number(el.value)] = Math.round(nilaiAngka(cariIsian('qty')) * nilaiAngka(cariIsian('hargacapex')) * 100) / 100;
	}
	isiDuaBelas('c', rp);
	hitungForm();
}

// cicil = true: Rp per bulan diisi sendiri di tabel 12 bulan (beli bertahap)
function modeCicil(cicil) {
	formUbah.cicil = cicil;
	document.getElementById('kotakCicil').style.display = cicil ? '' : 'none';
	document.getElementById('barisBulanBeli').style.display = cicil ? 'none' : '';
	if (!cicil) {
		var c = duaBelas('c'), besar = 0;
		for (var i = 1; i < 12; i++) {
			if (c[i] > c[besar]) {
				besar = i;
			}
		}
		jQuery(cariIsian('bulanbeli')).val(jumlahkan(c) > 0 ? String(besar) : '').trigger('change.select2');
		isiBulanBeli();
	}
	hitungForm();
}

function gantiSebaran() {
	var ikut = document.getElementById('ikutSebaran').checked, bobot = bobotForm(true);
	for (var i = 0; i < 12; i++) {
		cariIsian('p' + i).readOnly = ikut;
	}
	isiDuaBelas('p', bagiBulan(100, bobot, 6));
	hitungForm();
}

// Bobot sebaran, aturannya sama dengan uxl_bobot(): % dulu, lalu Fisik, lalu rata
function bobotForm(tanpaPersen) {
	var p = duaBelas('p'), f = formUbah.bagian == 'KEGIATAN' ? duaBelas('f') : [0];
	if (!tanpaPersen && !document.getElementById('ikutSebaran').checked && jumlahkan(p) > 0) {
		return p;
	}
	return jumlahkan(f) > 0 ? f : [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1];
}

// Hitungan langsung di layar. Angka akhirnya tetap dihitung server waktu Periksa dan Simpan.
function hitungForm() {
	var d = formUbah, i, baru = {}, jadwal = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], form = document.getElementById('formUbah');
	if (!form) {
		return;
	}
	function jumlahBulan(id, n, benar, desimal) {
		var el = document.getElementById(id);
		el.textContent = rapiAngka(n, desimal);
		el.style.color = benar ? '' : '#990000';
	}
	if (d.bagian == 'CAPEX') {
		baru.CAPEX = Math.round(nilaiAngka(cariIsian('qty')) * nilaiAngka(cariIsian('hargacapex')) * 100) / 100;
		var c = jumlahkan(duaBelas('c'));
		jumlahBulan('jmlCapex', c, Math.abs(c - baru.CAPEX) <= 12, 0);
	} else {
		baru = { TK: nilaiAngka(cariIsian('tk')), MAT: 0, VRA: 0, KONTRAK: nilaiAngka(cariIsian('kontrak')) };
		if (d.bagian == 'UMUM') {
			baru.MAT = nilaiAngka(cariIsian('material'));
			baru.VRA = cariIsian('vrarp') ? nilaiAngka(cariIsian('vrarp')) : 0;
		}
		var baris = form.querySelectorAll('tbody[data-baris]');
		['tabelMaterial', 'tabelVra'].forEach(function (id) {
			var t = document.getElementById(id);
			if (t) {
				t.tFoot.style.display = t.tBodies.length ? 'none' : '';
			}
		});
		for (i = 0; i < baris.length; i++) {
			var b = baris[i], rp;
			if (b.getAttribute('data-baris') == 'material') {
				rp = Math.round(nilaiAngka(cariIsian('jumlah', b)) * nilaiAngka(cariIsian('harga', b)));
				baru.MAT += rp;
				if (b.rows.length > 1) {
					bagiBulan(rp, duaBelas('m', b), 0).forEach(function (n, j) { jadwal[j] += n; });
				}
			} else {
				var pilih = cariIsian('kendaraan', b), o = pilih.options[pilih.selectedIndex], tarif = o ? Number(o.getAttribute('data-tarif')) || 0 : 0;
				rp = Math.round(nilaiAngka(cariIsian('hm', b)) * tarif);
				baru.VRA += rp;
				cariIsian('tarif', b).textContent = rapiAngka(tarif, 2);
			}
			cariIsian('total', b).textContent = rapiAngka(rp, 0);
		}
		var bobot = bobotForm();
		if (document.getElementById('ikutSebaran').checked) {
			isiDuaBelas('p', bagiBulan(100, bobot, 6));
		}
		var p = jumlahkan(duaBelas('p')), total = baru.TK + baru.MAT + baru.VRA + baru.KONTRAK, bln = bagiBulan(total - jumlahkan(jadwal), bobot, 0);
		jumlahBulan('jmlPersen', p, Math.abs(p - 100) <= 0.05, 2);
		if (d.bagian == 'KEGIATAN') {
			jumlahBulan('jmlFisik', jumlahkan(duaBelas('f')), true, 2);
		}
		var rpbln = [];
		for (i = 0; i < 12; i++) {
			rpbln.push(bln[i] + jadwal[i]);
			document.getElementById('rpBulan' + i).textContent = rapiAngka(bln[i] + jadwal[i], 0);
		}
		ringkasSebaran(rpbln);
		document.getElementById('jmlRp').textContent = rapiAngka(total, 0);
	}
	var nama = { TK: 'Tenaga Kerja', MAT: 'Material', VRA: 'VRA', KONTRAK: 'Kontrak', CAPEX: 'Capex' }, lama = d.isi ? d.isi.rp : {}, a = 0, n = 0;
	var h = '<table class=sortable cellspacing=1 cellpadding=5 border=0 style="white-space:nowrap;margin:0;"><thead><tr class=rowheader><th align=center style="width:160px;">(Rp)</th><th align=center style="width:150px;">Lama</th><th align=center style="width:150px;">Baru</th><th align=center style="width:130px;">Selisih</th></tr></thead><tbody>';
	function tulis(judul, x, y, tebal) {
		var beda = Math.round(y - x);
		h += '<tr class=rowcontent' + (tebal ? ' style="font-weight:bold;"' : '') + '><td>' + judul + '</td><td class=hitung>' + rapiAngka(x, 0) + '</td><td class=hitung>' + rapiAngka(y, 0) + '</td><td class=hitung style="color:' + (beda < 0 ? '#990000' : '#145A32') + ';">' + (beda > 0 ? '+' : '') + rapiAngka(beda, 0) + '</td></tr>';
	}
	for (var k in nama) {
		if (baru[k] !== undefined) {
			a += lama[k] || 0;
			n += baru[k];
			tulis(nama[k], lama[k] || 0, baru[k]);
		}
	}
	if (d.bagian != 'CAPEX') {
		tulis('Total baris ini', a, n, true);
	}
	tulis('Total unit ' + amanHtml(d.unit), d.totalunit, d.totalunit - a + n, true);
	document.getElementById('totalUbah').innerHTML = h + '</tbody></table>';
}

function simpanUbah() {
	var d = formUbah, x = {}, i, form = document.getElementById('formUbah');
	function teks(nama) {
		var el = cariIsian(nama);
		return el ? el.value : '';
	}
	if (d.bagian == 'CAPEX') {
		var aset = teks('aset').split('|');
		var barangBaru = document.getElementById('barangBaru').checked;
		x = { aset: aset[0], akun: aset[1] || '', barang: barangBaru ? (d.isi && /^(newreq|conserv)/i.test(d.isi.barang || '') ? d.isi.barang : '') : teks('barang'), barangbaru: barangBaru ? 1 : 0, nama: teks('nama'), spesifikasi: teks('spesifikasi'), kegunaan: teks('kegunaan'), qty: nilaiAngka(cariIsian('qty')), harga: nilaiAngka(cariIsian('hargacapex')), bulan: duaBelas('c') };
		if (x.aset == '') {
			alertify.alert('Info', 'Akun dan Jenis Aset belum dipilih.');
			return;
		}
		if (barangBaru ? x.nama.trim() == '' : x.barang == '') {
			alertify.alert('Info', barangBaru ? 'Pengajuan baru: isi Nama Item.' : 'Pilih Barang dari master, atau centang "Pengajuan baru (belum ada di sistem)".');
			return;
		}
		if (!d.cicil && teks('bulanbeli') === '') {
			alertify.alert('Info', 'Bulan beli belum dipilih.');
			return;
		}
		var totalCapex = Math.round(x.qty * x.harga * 100) / 100;
		if (Math.abs(jumlahkan(x.bulan) - totalCapex) > 12) {
			alertify.alert('Info', 'Jumlah Rp per bulan (' + rapiAngka(jumlahkan(x.bulan), 0) + ') harus sama dengan Qty x Harga (' + rapiAngka(totalCapex, 0) + ').');
			return;
		}
	} else {
		x = { tk: nilaiAngka(cariIsian('tk')), kontrak: nilaiAngka(cariIsian('kontrak')), persen: document.getElementById('ikutSebaran').checked ? null : duaBelas('p'), vra: [] };
		if (d.bagian == 'KEGIATAN') {
			x.fase = teks('fase') || d.pilihfase;
			x.kegiatan = d.aksi == 'TAMBAH' || d.pindah ? teks('kegiatan') : d.kode;
			var baru = document.getElementById('kegiatanBaru');
			if ((baru && baru.checked) || (d.aksi == 'UBAH' && !d.pindah && /^(newreq|conserv)/i.test(d.kode))) {
				x.kegiatan = d.aksi == 'TAMBAH' ? '' : d.kode;
				x.nama = teks('namabaru').trim();
				x.akun = teks('akunbaru');
				if (x.nama == '' || x.akun == '') {
					alertify.alert('Info', 'Kegiatan baru: isi Nama Kegiatan dan No Akun.');
					return;
				}
			}
			x.fisik = nilaiAngka(cariIsian('fisik'));
			x.rotasi = nilaiAngka(cariIsian('rotasi'));
			x.satuan = teks('satuan');
			x.bulanfisik = duaBelas('f');
			x.material = [];
		} else {
			x.akun = d.aksi == 'TAMBAH' ? teks('akun') : d.kode;
			var akunBaru = document.getElementById('akunBaru');
			if (akunBaru && akunBaru.checked) {
				x.akunbaru = 1;
				x.akun = teks('kodeakunbaru').trim();
				x.nama = teks('namaakunbaru').trim();
				if (x.nama == '') {
					alertify.alert('Info', 'Akun pengajuan baru: isi Nama Akun.');
					return;
				}
				if (x.akun != '' && (x.akun.length > 11 || !/^(newreq|conserv)[A-Za-z0-9_\-]*$/i.test(x.akun))) {
					alertify.alert('Info', 'Kode akun baru harus diawali newreq atau Conserv, hanya huruf, angka, _ dan -, paling panjang 11. Kosongkan supaya dibuat otomatis.');
					return;
				}
			}
			x.material = nilaiAngka(cariIsian('material'));
			x.vrarp = cariIsian('vrarp') ? nilaiAngka(cariIsian('vrarp')) : 0;
		}
		var baris = form.querySelectorAll('tbody[data-baris]');
		for (i = 0; i < baris.length; i++) {
			var b = baris[i];
			if (b.getAttribute('data-baris') == 'material') {
				var mb = cariIsian('barubrg', b).checked;
				if (mb ? (cariIsian('namabrg', b).value.trim() == '' || cariIsian('satbrg', b).value.trim() == '' || (cariIsian('kodebrg', b).value == '' && cariIsian('kelbrg', b).value == '')) : cariIsian('barang', b).value == '') {
					alertify.alert('Info', mb ? 'Material pengajuan baru: isi Nama barang, Satuan, dan Kelompok.' : 'Material: pilih barang, atau centang Pengajuan baru (belum ada di sistem).');
					return;
				}
				x.material.push({ barang: mb ? cariIsian('kodebrg', b).value : cariIsian('barang', b).value, baru: mb ? 1 : 0, nama: mb ? cariIsian('namabrg', b).value.trim() : '', satuan: mb ? cariIsian('satbrg', b).value.trim() : '',
					kelompok: mb ? (cariIsian('kodebrg', b).value.substr(0, 3) || cariIsian('kelbrg', b).value) : '', jumlah: nilaiAngka(cariIsian('jumlah', b)), harga: nilaiAngka(cariIsian('harga', b)), bulan: b.rows.length > 1 ? duaBelas('m', b) : null });
			} else {
				var k = cariIsian('kendaraan', b).value.split('|');
				x.vra.push({ jenis: k[0], vhc: k[1] || '', lokasi: cariIsian('lokasi', b).value, hm: nilaiAngka(cariIsian('hm', b)) });
			}
		}
		if ((d.bagian == 'KEGIATAN' ? x.kegiatan + (x.nama || '') : x.akun + (x.akunbaru ? x.nama : '')) == '') {
			alertify.alert('Info', (d.bagian == 'KEGIATAN' ? 'Kegiatan' : 'No Akun') + ' belum dipilih.');
			return;
		}
	}
	setujuiUbah('Simpan Perubahan', paramUbah('ubahhitung', d.bagian, d.kode, d.aksi, d.aksi == 'TAMBAH' ? '' : (d.pindah ? d.asal : d.pilihfase)) + (d.pindah ? '&pindah=' + d.pindah : '') + '&sidik=' + encodeURIComponent(d.sidik) + '&isi=' + encodeURIComponent(JSON.stringify(x)), '');
}
