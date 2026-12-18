function kirimSetupTicket(param, sukses) {
	post_response_text('it_slave_5ticket.php', param, respog);

	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert(con.responseText);
				} else {
					sukses(con.responseText);
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function loaddata() {
	kirimSetupTicket('method=loaddata', function (hasil) {
		document.getElementById('container').innerHTML = hasil;
	});
}

function simpan() {
	var kodept = document.getElementById('kodept').value;
	var aktif = document.getElementById('aktif').value;
	var email = document.getElementById('email').value.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
	var pic = $('#pic').val() || [];

	if (kodept == '') {
		alertify.alert('PT belum dipilih.');
		return;
	}
	for (var i = 0; i < email.length; i++) {
		if (!/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/.test(email[i])) {
			alertify.alert('Format email tidak valid.');
			return;
		}
	}
	if (aktif == '1' && email.length == 0) {
		alertify.alert('Email wajib diisi bila status Aktif.');
		return;
	}
	if (aktif == '1' && pic.length == 0) {
		alertify.alert('Penangan wajib dipilih bila status Aktif.');
		return;
	}

	var param = 'method=' + document.getElementById('method').value;
	param += '&kodept=' + encodeURIComponent(kodept);
	param += '&aktif=' + aktif;
	param += '&email=' + encodeURIComponent(email.join(','));
	param += '&pic=' + encodeURIComponent(pic.join(','));
	kirimSetupTicket(param, function () {
		alertify.success('Data tersimpan');
		batal();
		loaddata();
	});
}

function edit(kodept) {
	var baris = document.getElementById('baris_' + kodept);
	setValue2('kodept', kodept);
	setValue2('aktif', baris.getAttribute('data-aktif'));
	setValue2('pic', baris.getAttribute('data-pic').split(','));
	document.getElementById('email').value = baris.getAttribute('data-email');
	document.getElementById('kodept').disabled = true;
	document.getElementById('method').value = 'update';
}

function batal() {
	document.getElementById('kodept').disabled = false;
	setValue2('kodept', '');
	setValue2('aktif', '1');
	setValue2('pic', []);
	document.getElementById('email').value = '';
	document.getElementById('method').value = 'insert';
}

function hapus(kodept) {
	alertify.confirm('Hapus', 'Hapus setup Ticket PT ' + kodept + '? Tombol Ticket di PT ini akan hilang.', function () {
		kirimSetupTicket('method=delete&kodept=' + encodeURIComponent(kodept), function () {
			batal();
			loaddata();
		});
	}, function () {});
}