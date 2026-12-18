var haEditTgl = '';
var haEditMandor = '';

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
		param += '&karyawansch=' + karyawansch;
	}
	if (tglsch != '') {
		param += '&tglsch=' + tglsch;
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
	tujuan = 'kebun_slave_hapanen.php';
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
	haEditTgl = '';
	haEditMandor = '';
}

function html(nik, tgl) {
	param = 'method=html' + '&nik=' + nik + '&tgl2=' + tgl;
	tujuan = 'kebun_slave_hapanen.php';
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

function getLuas() {
	blok = document.getElementById('blokx').value;

	param = 'method=getLuas';
	param += '&blok='+blok;
	tujuan = 'kebun_slave_hapanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					document.getElementById('luasarestax').value = con.responseText;
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function edit(tgl, namamandor, mode, labelmandor) {
	haEditTgl = tgl;
	haEditMandor = namamandor;
	// mandor yang tidak ada di dropdown (lokasi/keluar) ditambahkan sementara agar header tidak kosong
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
	tujuan = 'kebun_slave_hapanen.php';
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
					document.getElementById('contain').innerHTML = con.responseText;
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
	tujuan = 'kebun_slave_hapanen.php';
	//cek dulu perbedaan dengan data mobile; hanya keterangan, posting tetap bisa dilanjutkan
	param = 'method=cekmobile' + '&tgl2=' + tgl + '&nik=' + nik;
	post_response_text(tujuan, param, respCek);
	function respCek() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				var keterangan = con.responseText.replace(/<br\s*\/?>/gi, '\n');
				var teks = 'Apakah Anda yakin ingin posting Data ???';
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

function unposting(nikmandor, tgl, page) {
	param = 'method=unposting' + '&tgl2=' + tgl + '&nikmandor=' + nikmandor;
	tujuan = 'kebun_slave_hapanen.php';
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
	tujuan = 'kebun_slave_hapanen.php';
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
	document.getElementById('tomboldetail').disabled = true;

	param = 'method=detail';
	if (mode == 'edit') {
		param += '&nik=' + namamandor;
		param += '&tgl2=' + tgl
		param += '&mode='+ mode;
	} else {
		param += '&nik=' + namamandor + '&tgl=' + tgl;
	}
	tujuan = 'kebun_slave_hapanen.php';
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

function savedetail(mode) {
	blokx = document.getElementById('blokx').value;
	luasarestax = document.getElementById('luasarestax').value;
	tglx = document.getElementById('tgl').value;
	nikx = document.getElementById('nikx').value;
	nikmandorx = document.getElementById('namamandor').value;
	if (mode == 'edit' && haEditMandor != '') {
		tglx = haEditTgl;
		nikmandorx = haEditMandor;
	}
	if (tglx == '' || nikmandorx == '') {
		alertify.alert('Tanggal dan Mandor wajib diisi !');
		return;
	}
	luaspnnx = document.getElementById('luaspnnx').value;
	method = document.getElementById('method').value;

	if (luaspnnx == "") {
		alertify.alert('Luas Panen Wajib di isi !');
		return;
	}
	if (parseFloat(luaspnnx) > parseFloat(luasarestax)) {
		alertify.alert('Luas panen tidak boleh lebih besar dari Luas Planted !');
		return;
	}
	param = 'kodeorg=' + blokx;
	param += '&nikpemanen=' + nikx;
	param += '&nik=' + nikmandorx;
	param += '&luaspnn=' + luaspnnx;
	if (mode == 'edit') {
		param += '&tgl2=' + tglx;
		param += '&mode=' + mode;
	} else {
		param += '&tgl=' + tglx;
	}
	param += '&method=' + method;
	tujuan = 'kebun_slave_hapanen.php';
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
	nikmandor = document.getElementById('nikmandord'+row).innerHTML;
	param = 'method=deletedetail'; 
	param += '&kodeorg=' + kodeorg + '&tgl2=' + tgl + '&nikpemanen=' + nik + '&nik=' + nikmandor;
	tujuan = 'kebun_slave_hapanen.php';
	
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
						detail(haEditTgl, haEditMandor, 'edit');
					}
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

var haKoreksiMode = '';
function formKoreksiBlok(row, mode) {
	haKoreksiMode = mode;
	var kodeorgK = document.getElementById('kodeorgd' + row).innerHTML;
	var tglK = document.getElementById('tgld' + row).innerHTML;
	var nikK = document.getElementById('nikd' + row).innerHTML;
	var mandorK = document.getElementById('nikmandord' + row).innerHTML;
	if (kodeorgK == '' || tglK == '' || nikK == '' || mandorK == '') {
		alertify.alert('Data koreksi tidak lengkap, silakan muat ulang');
		return;
	}
	param = 'method=formkoreksi&kodeorg=' + encodeURIComponent(kodeorgK) + '&tgl2=' + tglK + '&nikpemanen=' + nikK + '&nik=' + mandorK;
	tujuan = 'kebun_slave_hapanen.php';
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
	if (!confirm('Pindahkan data HA panen dari blok ' + blokLama + ' ke blok ' + blokBaru + ' ?')) {
		return;
	}
	param = 'method=koreksiblok&kodeorg=' + encodeURIComponent(blokLama) + '&blokbaru=' + encodeURIComponent(blokBaru);
	param += '&tgl2=' + tglK + '&nikpemanen=' + nikK + '&nik=' + mandorK + '&alasan=' + encodeURIComponent(alasan);
	tujuan = 'kebun_slave_hapanen.php';
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					alertify.popup().destroy();
					if (haKoreksiMode == 'edit') {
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
	window.open('kebun_slave_hapanen.php?' + exportParam('pdf'), '_blank');
}

function exportExcel() {
	window.location.href = 'kebun_slave_hapanen.php?' + exportParam('excel');
}
