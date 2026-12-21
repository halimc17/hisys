function rekapProduksi(format) {
    var unit=document.getElementById('rekap_unit').value, periode=document.getElementById('rekap_periode').value;
    if (!unit || !/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/.test(periode)) { alert('Pilih pabrik dan periode yang valid.'); return; }
    var p='unit='+encodeURIComponent(unit)+'&periode='+encodeURIComponent(periode)+'&jenis='+encodeURIComponent(document.getElementById('rekap_jenis').value)+'&format='+format;
    var endpoint = 'pabrik_slave_2rekapProduksi.php';
    if (format==='excel') { window.open(endpoint+'?'+p); return; }
    post_response_text(endpoint,p,function(){ if(con.readyState===4){ busy_off(); if(con.status===200) document.getElementById('rekap_hasil').innerHTML=con.responseText; else error_catch(con.status); }});
}
