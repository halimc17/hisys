// JS Laporan Perjanjian (lgl_2perjanjian)
function preview(tipe) {
	pt = document.getElementById('pt').value;
	tglacuan = document.getElementById('tglacuan').value;

	param = 'method=' + tipe.replace('html', 'preview') + '&pt=' + encodeURIComponent(pt) + '&tglacuan=' + encodeURIComponent(tglacuan);
	tujuan = 'lgl_2slave_perjanjian.php';
	if (tipe == 'excel') {
		alertify.popup('Report Ms.Excel', "<iframe frameborder=0 style='width:100%;height:100%;overflow:none' src='" + tujuan + "?" + param + "'></iframe>").set({ 'resizable': true, 'maximizable': true, 'overflow': false }).resizeTo('80%', '70%');
		return;
	}
	if (tipe == 'pdf') {
		alertify.popuppdf("PDF", "<iframe frameborder=0 style='width:100%;height:90%;overflow:none' src='" + tujuan + "?" + param + "'></iframe>").set({ 'resizable': true, 'overflow': false }).resizeTo('80%', '70%');
		return;
	}
	post_response_text(tujuan, param, respog);
	function respog() {
		if (con.readyState == 4) {
			if (con.status == 200) {
				busy_off();
				if (!isSaveResponse(con.responseText)) {
					alertify.alert('Informasi', con.responseText);
				} else {
					if (con.responseText == 'kosong') {
						alertify.alert('Informasi', 'Data Kosong');
						document.getElementById('printContainer').innerHTML = '';
					} else {
						document.getElementById('printContainer').innerHTML = con.responseText;
					}
				}
			} else {
				busy_off();
				error_catch(con.status);
			}
		}
	}
}

function batal() {
	setValue2('pt', document.getElementById('pt').options[0].value);
	document.getElementById('printContainer').innerHTML = '';
}
