// tanggal + mandor data yang sedang diedit (mandor bisa di luar daftar dropdown header)
var mutuEditTgl = '';
var mutuEditMandor = '';

function displayList() {
	document.getElementById('karyawansch').value = '';
	document.getElementById('tglsch').value = '';
	// select2: perbarui tampilan tanpa memicu onchange (loaddata dipanggil di bawah)
	$('#unitsch').val('').trigger('change.select2');
	$('#statussch').val('').trigger('change.select2');
	$('#periodesch').val(document.getElementById('periodesch').getAttribute('data-default')).trigger('change.select2');
	document.getElementById('listData').style.display = 'block';
	document.getElementById('header').style.display = 'none';
	document.getElementById('detail').style.display = 'none';
	loaddata(0);
}

function getPage() {
	pg = document.getElementById('pages');
	pg = pg.options[pg.selectedIndex].value;
	paged = parseFloat(pg) - 1;
	loaddata(paged);
}

function loaddata(page) {
	karyawansch = document.getElementById('karyawansch').value;
	tglsch = document.getElementById('tglsch').value;
	unitsch = document.getElementById('unitsch').value;
	periodesch = document.getElementById('periodesch').value;
	param = 'method=loaddata&page=' + page;
	if (karyawansch != '') {
		param += '&karyawansch=' + encodeURIComponent(karyawansch);
	}
	if (tglsch != '') {
		param += '&tglsch=' + encodeURIComponent(tglsch);
	}
	if (unitsch != '') {
		param += '&unitsch=' + encodeURIComponent(unitsch);
	}
	if (periodesch != '') {
		param += '&periodesch=' + encodeURIComponent(periodesch);
	}
	statussch = document.getElementById('statussch').value;
	if (statussch != '') {
		param += '&statussch=' + statussch;
	}
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					isdt = con.responseText.split("####");
					document.getElementById('contain').innerHTML = isdt[0];
					document.getElementById('footData').innerHTML = isdt[1];
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function add_new_data() {
	document.getElementById('header').style.display = 'block';
	document.getElementById('listData').style.display = 'none';
	cancel();
}

function cancel() {
	document.getElementById('detail').style.display = 'none';
	document.getElementById('tomboldetail').disabled = false;
	document.getElementById('namamandor').disabled = false;
	document.getElementById('namamandor').value = '';
	document.getElementById('tgl').disabled = false;
	document.getElementById('tgl').value = '';
	
	setValue2('namamandor',null);
	mutuEditTgl = '';
	mutuEditMandor = '';
}

function html(nik, tgl) {
	param = 'method=html' + '&nik=' + nik + '&tgl2=' + tgl;
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					alertify.popup("Detail",con.responseText).set({'resizable':true,'maximizable':true}).resizeTo('80%','70%'); 
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function edit(tgl, namamandor, mode, labelmandor) {
	mutuEditTgl = tgl;
	mutuEditMandor = namamandor;
	// mandor yang tidak ada di dropdown (jabatan/lokasi/keluar) ditambahkan sementara agar header tidak kosong
	var selMandor = document.getElementById('namamandor');
	if (namamandor != '' && !selMandor.querySelector("option[value='" + namamandor + "']")) {
		var opt = document.createElement('option');
		opt.value = namamandor;
		opt.text = (labelmandor != undefined && labelmandor != '') ? labelmandor : namamandor;
		selMandor.appendChild(opt);
	}
	document.getElementById('tgl').value = tgl;
	selMandor.value = namamandor;
	document.getElementById('listData').style.display = 'none';
	document.getElementById('header').style.display = 'block';
	if (mode == 'edit') {
		detail(tgl, namamandor,'edit');
	}else {
		detail();
	}
}

function deleteData(tgl, nik, page) {
	param = 'method=delete' + '&tgl2=' + tgl + '&nik=' + nik;
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	if (confirm('Apakah Anda yakin ingin menghapus Data ???\nAksi ini hanya bisa dilakukan sekali.')) {
		post_response_text(tujuan, param, respog);
	}
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					loaddata(page);
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function posting(tgl, nik, page) {
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	//cek dulu perbedaan dengan data mobile; hanya keterangan, posting tetap bisa dilanjutkan
	param = 'method=cekmobile' + '&tgl2=' + tgl + '&nik=' + nik;
	post_response_text(tujuan, param, respCek);
	function respCek() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				var keterangan = con.responseText.replace(/<br\s*\/?>/gi, '\n');
				var teks = 'Apakah Anda yakin ingin posting Data ???\nAksi ini hanya bisa dilakukan sekali.';
				if (keterangan.replace(/\s+/g, '') != '') {
					teks = keterangan + '\n\n' + teks;
				}
				if (confirm(teks)) {
					param = 'method=posting' + '&tgl2=' + tgl + '&nik=' + nik;
					post_response_text(tujuan, param, respog);
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					loaddata(page);
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function unposting(nik, tgl, page) {
	param = 'method=unposting' + '&tgl2=' + tgl + '&nik=' + nik + '&page=' + page;
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	if (confirm('Apakah Anda yakin ingin unposting Data ???')) {
		post_response_text(tujuan, param, respog);
	}
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					loaddata(page);
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function loaddatadetail(tgl, namamandor, mode) {
	document.getElementById('namamandor').disabled = true;
	document.getElementById('tgl').disabled = true;
	param = 'method=loaddatadetail';
	param += '&nik=' + namamandor;
	if (mode == 'edit') {
		param += '&tgl2=' + tgl
		param += '&mode='+mode;
	} else {
		param += '&tgl=' + tgl	
	}
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					document.getElementById('loaddatadetail').innerHTML = con.responseText;
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function detail(tgledit, namamandoredit,mode) {
	if (tgledit == "" || tgledit == undefined) {
		tgl = document.getElementById('tgl').value;
	} else{
		tgl = tgledit;
	}

	if (namamandoredit == "" || namamandoredit == undefined) {
		namamandor = document.getElementById('namamandor').value;
	} else{
		namamandor = namamandoredit;
	}

	if (tgl == '' || namamandor == '') {
		alertify.alert('Lengkapi Pengisian');
		return;
	}
	param = 'method=detail';
	if (mode == 'edit') {
		param += '&nik=' + namamandor;
		param += '&tgl2=' + tgl
		param += '&mode='+ mode;
	} else {
		param += '&nik=' + namamandor + '&tgl=' + tgl;
	}
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					document.getElementById('detail').style.display = 'block';
					document.getElementById('detail').innerHTML = con.responseText;
					if (mode == 'edit') {
						loaddatadetail(tgl, namamandor, 'edit');
					} else {
						loaddatadetail(tgl, namamandor);
					}
					
					$(document).ready(function() {
						$('.select2').select2({
							dropdownAutoWidth:true
						});
					});
					
					$(document).on('focus', '.select2-selection.select2-selection--single', function (e) {
						$(this).closest(".select2-container").siblings('select:enabled').select2('open');
					});
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function savedetail(row,mode) {
	blokx = document.getElementById('blokx'+row).innerHTML;
	tglx = document.getElementById('tglx'+row).innerHTML;
	nikx = document.getElementById('nikx'+row).innerHTML;
	nikmandorx = document.getElementById('nikmandorx'+row).innerHTML;
	jjgbuahbesarx = document.getElementById('jjgbuahbesarx'+row).innerHTML;
	jjgbuahkecilx = document.getElementById('jjgbuahkecilx'+row).innerHTML;
	totaljjgx = document.getElementById('totaljjgx'+row).innerHTML;

	penaltiParam = '';
	var inputs = document.querySelectorAll("[id^='penaltix'][id$='_" + row + "']");
	for (var i = 0; i < inputs.length; i++) {
		var m = inputs[i].id.match(/^penaltix(\d+)_/);
		if (m) {
			penaltiParam += '&penalti' + m[1] + '=' + encodeURIComponent(inputs[i].value);
		}
	}

	method = document.getElementById('method').value;

	param = 'kodeorg=' + blokx;
	param += '&nikpemanen=' + nikx;
	param += '&tgl2=' + tglx;
	param += '&nik=' + nikmandorx;
	param += '&totaljjg=' + totaljjgx;
	param += '&jjgbuahbesar=' + jjgbuahbesarx;
	param += '&jjgbuahkecil=' + jjgbuahkecilx;

	param += penaltiParam;

	if (mode == 'edit') {
		param += '&mode=' + mode;
	}
	param += '&method=' + method;
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respon);
	function respon() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					if (mode == 'edit') {
						detail(tglx,nikmandorx,'edit');
					} else {
						detail();
					}
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function deletedetail(row,mode) {
	kodeorg = document.getElementById('kodeorgd'+row).innerHTML;
	tgl = document.getElementById('tgld'+row).innerHTML;
	nik = document.getElementById('nikd'+row).innerHTML;
	if (mode == 'edit' && mutuEditMandor != '') {
		nikmandor = mutuEditMandor;
	} else {
		nikmandor = document.getElementById('namamandor').value;
	}
	param = 'method=deletedetail';
	param += '&kodeorg=' + kodeorg + '&tgl2=' + tgl + '&nikpemanen=' + nik + '&nik=' + nikmandor;
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					if (mode != 'edit') {
						detail();
					} else {
						detail(mutuEditTgl, mutuEditMandor, 'edit');
					}
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

// Koreksi blok rincian mutu hancak ke blok Kegiatan Panen (tercatat di log koreksi)
var koreksiMode = '';
function formKoreksiBlok(row, mode) {
	koreksiMode = mode;
	var kodeorgK = document.getElementById('kodeorgd' + row).innerHTML;
	var tglK = document.getElementById('tgld' + row).innerHTML;
	var nikK = document.getElementById('nikd' + row).innerHTML;
	var mandorK = document.getElementById('mandord' + row).innerHTML;
	if (kodeorgK == '' || tglK == '' || nikK == '' || mandorK == '') {
		alertify.alert('Data koreksi tidak lengkap, silakan muat ulang');
		return;
	}
	param = 'method=formkoreksi&kodeorg=' + encodeURIComponent(kodeorgK) + '&tgl2=' + tglK + '&nikpemanen=' + nikK + '&nik=' + mandorK;
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					alertify.popup("Koreksi Blok", con.responseText).set({'resizable':true}).resizeTo('560px','380px');
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function simpanKoreksiBlok() {
	var blokLama = document.getElementById('kbBlokLama').value;
	var blokBaru = document.getElementById('kbBlokBaru').value;
	var alasan = document.getElementById('kbAlasan').value.trim();
	var tglK = document.getElementById('kbTgl').value;
	var nikK = document.getElementById('kbNik').value;
	var mandorK = document.getElementById('kbMandor').value;
	if (blokBaru == '') {
		alertify.alert('Pilih Blok Baru');
		return;
	}
	if (blokBaru == blokLama) {
		alertify.alert('Blok baru sama dengan blok lama');
		return;
	}
	if (alasan == '') {
		alertify.alert('Alasan koreksi wajib diisi');
		return;
	}
	if (alasan.length > 255) {
		alertify.alert('Alasan maksimal 255 karakter');
		return;
	}
	if (!confirm('Pindahkan data mutu hancak dari blok ' + blokLama + ' ke blok ' + blokBaru + ' ?')) {
		return;
	}
	param = 'method=koreksiblok&kodeorg=' + encodeURIComponent(blokLama) + '&blokbaru=' + encodeURIComponent(blokBaru);
	param += '&tgl2=' + tglK + '&nikpemanen=' + nikK + '&nik=' + mandorK + '&alasan=' + encodeURIComponent(alasan);
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					alertify.popup().destroy();
					if (koreksiMode == 'edit') {
						detail(tglK, mandorK, 'edit');
					} else {
						detail();
					}
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

var editJjgMode = '';
function formEditJjg(row, mode) {
	editJjgMode = mode;
	var kodeorgK = document.getElementById('kodeorgd' + row).innerHTML;
	var tglK = document.getElementById('tgld' + row).innerHTML;
	var nikK = document.getElementById('nikd' + row).innerHTML;
	var mandorK = document.getElementById('mandord' + row).innerHTML;
	if (kodeorgK == '' || tglK == '' || nikK == '' || mandorK == '') {
		alertify.alert('Data edit tidak lengkap, silakan muat ulang');
		return;
	}
	param = 'method=formjjg&kodeorg=' + encodeURIComponent(kodeorgK) + '&tgl2=' + tglK + '&nikpemanen=' + nikK + '&nik=' + mandorK;
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					alertify.popup("Edit Jjg", con.responseText).set({'resizable':true}).resizeTo('560px','430px');
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function hitungEditJjg() {
	var besar = parseFloat(document.getElementById('ejBesar').value);
	var kecil = parseFloat(document.getElementById('ejKecil').value);
	document.getElementById('ejTotal').innerHTML = (isNaN(besar) ? 0 : besar) + (isNaN(kecil) ? 0 : kecil);
}

function simpanEditJjg() {
	var besar = document.getElementById('ejBesar').value.trim();
	var kecil = document.getElementById('ejKecil').value.trim();
	var alasan = document.getElementById('ejAlasan').value.trim();
	var blokK = document.getElementById('ejBlok').value;
	var tglK = document.getElementById('ejTgl').value;
	var nikK = document.getElementById('ejNik').value;
	var mandorK = document.getElementById('ejMandor').value;
	if (besar == '' || kecil == '' || isNaN(besar) || isNaN(kecil) || parseFloat(besar) < 0 || parseFloat(kecil) < 0) {
		alertify.alert('Jjg besar dan kecil wajib angka 0 atau lebih');
		return;
	}
	if (alasan == '') {
		alertify.alert('Alasan edit wajib diisi');
		return;
	}
	if (alasan.length > 255) {
		alertify.alert('Alasan maksimal 255 karakter');
		return;
	}
	if (!confirm('Simpan jjg blok ' + blokK + ': besar ' + besar + ', kecil ' + kecil + ', total ' + (parseFloat(besar) + parseFloat(kecil)) + ' ?')) {
		return;
	}
	param = 'method=simpanjjg&kodeorg=' + encodeURIComponent(blokK) + '&tgl2=' + tglK + '&nikpemanen=' + nikK + '&nik=' + mandorK;
	param += '&jjgbesar=' + besar + '&jjgkecil=' + kecil + '&alasan=' + encodeURIComponent(alasan);
	tujuan = 'kebun_slave_mutuhancakpanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					alertify.popup().destroy();
					if (editJjgMode == 'edit') {
						detail(tglK, mandorK, 'edit');
					} else {
						detail();
					}
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function exportParam(method) {
	param = 'method=' + method;
	karyawansch = document.getElementById('karyawansch').value;
	tglsch = document.getElementById('tglsch').value;
	unitsch = document.getElementById('unitsch').value;
	periodesch = document.getElementById('periodesch').value;
	if (karyawansch != '') {
		param += '&karyawansch=' + encodeURIComponent(karyawansch);
	}
	if (tglsch != '') {
		param += '&tglsch=' + encodeURIComponent(tglsch);
	}
	if (unitsch != '') {
		param += '&unitsch=' + encodeURIComponent(unitsch);
	}
	if (periodesch != '') {
		param += '&periodesch=' + encodeURIComponent(periodesch);
	}
	statussch = document.getElementById('statussch').value;
	if (statussch != '') {
		param += '&statussch=' + statussch;
	}
	return param;
}

function exportPdf() {
	window.open('kebun_slave_mutuhancakpanen.php?' + exportParam('pdf'), '_blank');
}

function exportExcel() {
	window.location.href = 'kebun_slave_mutuhancakpanen.php?' + exportParam('excel');
}
