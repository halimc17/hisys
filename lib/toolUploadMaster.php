<?php
/* =====================================================================================
 * Upload master data awal (Administrator > Tools, tab Upload). Membutuhkan lib/toolUpload.php.
 * Semua master di sini hanya MENAMBAH. Data yang sudah ada dilewati dan diubah lewat menunya,
 * supaya upload tidak menyentuh data berjalan dan tidak melewati persetujuan perubahan.
 *
 * Kolom: [nama, tipe, wajib, contoh, keterangan, judul, pilihan]
 * tipe: teks, besar (huruf besar), angka, angkaplus, bulat, tanggal, tanggallama (tahun 19xx boleh), jam, pilih
 * pilihan: daftar [kode => nama], atau nama acuan di tum_acuan()
 * Aturan per jenis ada di fungsi tum_baris_<jenis>().
 * ===================================================================================== */

function tum_jenis()
{
	$ya = array('1' => 'Ya', '0' => 'Tidak');
	$pusat = 'Master ini dipakai bersama semua PT.';
	$aktif = 'Data baru langsung aktif tanpa lewat persetujuan.';
	$cara = 'Hanya menambah. Data yang sudah ada dilewati, perubahannya lewat menu.';
	$j = array(
		'ORG' => array('Struktur organisasi', 'Struktur Organisasi (unit, divisi, blok, gudang)', 'Administrator > Organization Chart', 'Unit, divisi, blok, gudang, traksi, bengkel, dan stasiun.',
			array('Isi dari atas ke bawah: unit, lalu divisi, lalu blok. Induk boleh baris sebelumnya di file yang sama.', 'PT dibuat lewat menu Organization Chart.', 'Unit baru baru terlihat di menu lain setelah aksesnya diberikan ke user.'),
			array(
				array('kodeorganisasi', 'besar', 1, 'PPPE01A11B', 'Unit 4 huruf, divisi/gudang/traksi 6, blok 10. Diawali kode induknya, kecuali unit', 'Kode Organisasi'),
				array('namaorganisasi', 'besar', 1, 'A11B', 'Nama', 'Nama Organisasi'),
				array('tipe', 'pilih', 1, 'BLOK', 'Tipe organisasi', 'Tipe', tum_tipe_org()),
				array('induk', 'besar', 1, 'PPPE01', 'Kode di atasnya. Unit berinduk PT', 'Kode Induk'),
				array('indukblok', 'besar', 0, 'PPPE01A11', 'Untuk blok. Kosong = 9 huruf pertama kode blok', 'Induk Blok'),
				array('namaindukblok', 'besar', 0, 'A11', 'Untuk blok. Kosong = huruf ke-7 sampai 9 kode blok', 'Nama Induk Blok'),
				array('inti', 'pilih', 0, 'Inti', 'Inti atau Plasma. Kosong = Inti', 'Inti / Plasma', array('1' => 'Inti', '0' => 'Plasma'))
			)),
		'GOL' => array('Karyawan', 'Golongan', 'Setup > Karyawan > Struktur > Golongan', 'Golongan karyawan.', array($pusat),
			array(array('kodegolongan', 'besar', 1, '10', 'Kode golongan, maksimal 8 huruf', 'Kode Golongan'), array('namagolongan', 'teks', 1, '2A', 'Nama golongan', 'Nama Golongan'))),
		'JAB' => array('Karyawan', 'Jabatan', 'Setup > Karyawan > Struktur > Jabatan', 'Jabatan karyawan. Kode jabatan dibuat sistem.', array($pusat),
			array(array('namajabatan', 'teks', 1, 'MANDOR PANEN', 'Nama jabatan', 'Nama Jabatan'))),
		'DEP' => array('Karyawan', 'Departemen', 'Setup > Karyawan > Struktur > Departemen', 'Departemen karyawan.', array($pusat),
			array(array('kode', 'besar', 1, 'KBN', 'Kode departemen, maksimal 10 huruf', 'Kode Departemen'), array('nama', 'teks', 1, 'KEBUN', 'Nama departemen', 'Nama Departemen'))),
		'KAR' => array('Karyawan', 'Data Karyawan', 'SDM > Transaksi > Data Karyawan', 'Karyawan baru. NIK dibuat sistem sesuai format NIK PT, kecuali kolom NIK diisi.',
			array($aktif, 'Karyawan dengan nomor KTP yang sudah terdaftar dilewati.', 'Foto belum ikut, tambahkan lewat menu Data Karyawan.', 'Golongan, Jabatan, dan Departemen harus sudah ada.'), tum_kolom_karyawan()),
		'KEL' => array('Karyawan', 'Keluarga Karyawan', 'SDM > Transaksi > Data Karyawan, tab Keluarga', 'Anggota keluarga karyawan.', array('Nama dan jenis kelamin yang sama untuk satu karyawan dilewati.'),
			array(
				array('nik', 'teks', 1, 'PPPPPPE0505', 'NIK karyawan', 'NIK Karyawan'), array('nama', 'teks', 1, 'SITI AMINAH', 'Nama anggota keluarga', 'Nama Keluarga'),
				array('jeniskelamin', 'pilih', 1, 'Perempuan', 'Jenis kelamin', 'Jenis Kelamin', array('L' => 'Laki-laki', 'P' => 'Perempuan')),
				array('hubungankeluarga', 'pilih', 1, 'Pasangan', 'Hubungan dengan karyawan', 'Hubungan', tum_sama(array('Pasangan', 'Anak', 'Ibu', 'Bapak', 'Adik', 'Kakak', 'Ibu Mertua', 'Bapak Mertua', 'Sepupu', 'Ponakan', 'Anak Angkat'))),
				array('status', 'pilih', 1, 'Kawin', 'Status pernikahan', 'Status', array('Kawin' => 'Kawin', 'BelumKawin' => 'Belum Kawin', 'Cerai' => 'Cerai')),
				array('tempatlahir', 'teks', 0, 'BATULICIN', 'Tempat lahir', 'Tempat Lahir'), array('tanggallahir', 'tanggallama', 0, '1990-05-17', 'Tanggal lahir, YYYY-MM-DD', 'Tanggal Lahir'),
				array('levelpendidikan', 'pilih', 0, '4', 'Pendidikan', 'Pendidikan', 'pendidikan'), array('pekerjaan', 'teks', 0, 'IBU RUMAH TANGGA', 'Pekerjaan', 'Pekerjaan'), array('telp', 'teks', 0, '', 'Nomor telepon', 'Telepon'),
				array('tanggungan', 'pilih', 0, 'Ya', 'Ditanggung karyawan. Kosong = Tidak', 'Tanggungan', $ya), array('nobpjstanggungan', 'teks', 0, '', 'Nomor BPJS anggota keluarga', 'Nomor BPJS'), array('emplasment', 'pilih', 0, 'Ya', 'Tinggal di emplasemen. Kosong = Tidak', 'Tinggal di Emplasemen', $ya)
			)),
		'CUTI' => array('Absensi dan cuti', 'Hak Cuti Tahunan', 'SDM > Setup > Cuti > Hak Cuti Tahunan', 'Jumlah hak cuti per unit dan golongan.', array('Saldo cuti karyawan tidak ikut berubah.'),
			array(
				array('kodeorg', 'pilih', 1, 'PPPE', 'Kode unit', 'Kode Unit', 'unit'), array('kodegolongan', 'pilih', 1, '10', 'Kode golongan', 'Golongan', 'golongan'), array('levelkaryawan', 'pilih', 0, '', 'Level karyawan. Kosong = semua level', 'Level Karyawan', 'level'),
				array('hakcuti', 'bulat', 1, '12', 'Jumlah hari cuti', 'Hak Cuti (Hari)'), array('type', 'pilih', 1, 'Tahunan', 'Cara cuti bertambah', 'Tipe', tum_sama(array('Tahunan', 'Bulanan'))),
				array('bulanmulai', 'pilih', 1, 'TMK', 'Awal hitung cuti', 'Mulai Dihitung', array('AwalTahun' => 'Awal Tahun', 'TMK' => 'TMK', 'TanggalPengangkatan' => 'Tanggal Pengangkatan')), array('masaberlaku', 'pilih', 1, '18', 'Masa berlaku dalam bulan', 'Masa Berlaku (Bulan)', tum_sama(array('12', '18')))
			)),
		'LIBUR' => array('Absensi dan cuti', 'Hari Libur', 'SDM > Setup > Hari Libur', 'Tanggal libur nasional atau libur unit.', array('Tanggal di periode yang payroll-nya sudah diproses ditolak.'),
			array(
				array('tanggal', 'tanggal', 1, '2027-01-01', 'Tanggal libur, YYYY-MM-DD', 'Tanggal'), array('kebun', 'pilih', 1, 'GLOBAL', 'Kode unit, atau GLOBAL untuk semua unit', 'Berlaku Untuk', 'unitglobal'),
				array('keterangan', 'pilih', 0, 'libur', 'libur atau masuk. Kosong = libur', 'Keterangan', tum_sama(array('libur', 'masuk'))), array('catatan', 'teks', 1, 'Libur Nasional', 'Nama hari libur', 'Catatan')
			)),
		'SHIFT' => array('Absensi dan cuti', 'Shift', 'SDM > Setup > Finger > Master Shift', 'Jam kerja setiap shift per unit.', array('Nama shift harus sudah ada di daftar nama shift.'),
			array(
				array('kodeorg', 'pilih', 1, 'PPPE', 'Kode unit', 'Kode Unit', 'unit'), array('shift', 'bulat', 1, '1', 'Nomor shift', 'Shift Ke'), array('namashift', 'pilih', 1, 'KTR1', 'Kode nama shift', 'Nama Shift', 'namashift'),
				array('masuk', 'jam', 1, '07:00', 'Jam masuk, JJ:MM', 'Jam Masuk'), array('keluar_ist', 'jam', 0, '12:00', 'Mulai istirahat', 'Mulai Istirahat'), array('masuk_ist', 'jam', 0, '13:00', 'Selesai istirahat', 'Selesai Istirahat'), array('keluar', 'jam', 1, '16:00', 'Jam pulang', 'Jam Pulang'),
				array('batas_awal', 'jam', 1, '06:00', 'Jam paling awal boleh absen masuk', 'Batas Awal Absen'), array('toleransi', 'bulat', 1, '5', 'Toleransi terlambat, dalam menit', 'Toleransi (Menit)'), array('tipe_shift', 'pilih', 1, 'Jam Masuk dan Keluar', 'Absen yang wajib', 'Tipe Shift', array('1' => 'Jam Masuk dan Keluar', '2' => 'Salah Satu'))
			)),
		'KLB' => array('Barang', 'Kelompok Barang', 'Pengadaan > Setup > Kelompok Barang', 'Kelompok barang dan akun persediaannya.', array($aktif, $pusat, 'Nomor akun harus sudah ada. Bila belum, upload Daftar Akun (Tahap 2) lebih dulu.'),
			array(array('kode', 'besar', 1, '311', 'Kode kelompok, 3 angka', 'Kode Kelompok'), array('kelompok', 'teks', 1, 'PUPUK', 'Nama kelompok', 'Nama Kelompok'), array('noakun', 'pilih', 1, '1150101', 'Nomor akun persediaan, 7 angka', 'Nomor Akun', 'akun'), array('kelompokbiaya', 'pilih', 1, 'Material', 'Kelompok biaya', 'Kelompok Biaya', tum_sama(array('Material', 'Kontrak', 'Mesin', 'Karyawan'))))),
		'SKL' => array('Barang', 'Sub Kelompok Barang', 'Pengadaan > Setup > Sub Kelompok Barang', 'Sub kelompok barang.', array($aktif, $pusat, 'Kelompok Barang harus sudah ada.'),
			array(array('kode', 'besar', 1, '31101', 'Kode sub kelompok, 5 angka, diawali kode kelompok', 'Kode Sub Kelompok'), array('namasubkelompok', 'teks', 1, 'PUPUK TUNGGAL', 'Nama sub kelompok', 'Nama Sub Kelompok'), array('idkategori', 'pilih', 0, '3', 'Kategori barang', 'Kategori', 'kategori'), array('kodevhc', 'pilih', 0, 'Tidak', 'Barang ini wajib kode kendaraan. Kosong = Tidak', 'Wajib Kode Kendaraan', $ya))),
		'BRG' => array('Barang', 'Master Barang', 'Pengadaan > Setup > Master Barang', 'Barang, jasa, dan capex.', array($aktif, $pusat, 'Satuan harus sudah ada. Bila belum, upload Satuan Barang (Tahap 2) lebih dulu.', 'Kode barang dibuat sistem bila kosong.', 'Nama yang sama di sub kelompok yang sama dilewati.', 'Gambar QR barang belum dibuat oleh upload.'),
			array(array('subkelompok', 'pilih', 1, '31101', 'Kode sub kelompok', 'Sub Kelompok', 'subkelompok'), array('kodebarang', 'besar', 0, '311010001', 'Kode barang, 8 atau 9 angka diawali sub kelompok. Kosong = nomor berikutnya', 'Kode Barang'), array('namabarang', 'teks', 1, 'UREA GRANUL 46%', 'Nama barang', 'Nama Barang'), array('satuan', 'pilih', 1, 'KG', 'Satuan', 'Satuan', 'satuan'),
				array('jenis', 'pilih', 0, 'fast', 'Perputaran barang', 'Jenis Perputaran', tum_sama(array('slow', 'fast', 'non'))), array('idkategorinya', 'pilih', 0, '3', 'Kategori barang', 'Kategori', 'kategori'), array('kodevhc', 'pilih', 0, 'Tidak', 'Wajib kode kendaraan. Kosong = Tidak', 'Wajib Kode Kendaraan', $ya))),
		'SAT' => array('Barang', 'Satuan Barang', 'Setup > Satuan Barang', 'Satuan barang dan kegiatan.', array($pusat), array(array('satuan', 'besar', 1, 'KG', 'Satuan, maksimal 10 huruf', 'Satuan'))),
		'MIN' => array('Barang', 'Minimum dan Maksimum Stok', 'Pengadaan > Setup > Minimum | Maksimum Stok', 'Batas stok barang per gudang.', array(),
			array(array('gudang', 'pilih', 1, 'PPPEGC', 'Kode gudang', 'Kode Gudang', 'gudangpusat'), array('kodebarang', 'besar', 1, '35201011', 'Kode barang', 'Kode Barang'), array('stok', 'angka', 1, '10', 'Stok minimum', 'Stok Minimum'), array('stokmax', 'angka', 0, '100', 'Stok maksimum. Kosong atau 0 = tanpa batas', 'Stok Maksimum'))),
		'SUP' => array('Supplier dan pelanggan', 'Supplier / Kontraktor', 'Pengadaan > Transaksi > Supplier', 'Supplier dan kontraktor beserta alamat, NPWP, dan rekening utamanya.', array($aktif, $pusat, 'Kode supplier dibuat sistem.', 'Nama yang sudah terdaftar dilewati. Titik, koma, dan spasi tidak dianggap beda.', 'Akun login supplier tidak dibuat.'),
			array(
				array('namasupplier', 'besar', 1, 'MAJU JAYA', 'Nama tanpa badan usaha', 'Nama Supplier'), array('badanusaha', 'pilih', 1, 'PT', 'Badan usaha', 'Badan Usaha', tum_sama(array('PT', 'CV', 'UD', 'KOPERASI', 'YAYASAN', 'PERORANGAN'))), array('jenisusaha', 'pilih', 1, 'BAHANBANGUNAN', 'Kode jenis usaha', 'Jenis Usaha', 'klsupplier'),
				array('namapemilik', 'teks', 1, 'BUDI', 'Nama pemilik', 'Nama Pemilik'), array('namadirektur', 'teks', 0, '', 'Nama direktur', 'Nama Direktur'), array('namapenanggungjawab', 'teks', 0, '', 'Penanggung jawab', 'Penanggung Jawab'), array('jabatan', 'teks', 0, '', 'Jabatan penanggung jawab', 'Jabatan'),
				array('alamat', 'teks', 0, 'JL. A. YANI KM 5', 'Alamat', 'Alamat'), array('kota', 'teks', 0, 'BATULICIN', 'Kota', 'Kota'), array('provinsi', 'teks', 0, 'KALIMANTAN SELATAN', 'Provinsi', 'Provinsi'), array('telepon', 'teks', 0, '', 'Telepon', 'Telepon'), array('email', 'teks', 0, '', 'Email korespondensi', 'Email'),
				array('npwp', 'teks', 0, '', 'Nomor NPWP', 'NPWP'), array('idbank', 'pilih', 0, '10013', 'Kode bank. Wajib bila rekening diisi', 'Bank', 'bank'), array('rekening', 'teks', 0, '', 'Nomor rekening', 'Nomor Rekening'), array('an', 'teks', 0, '', 'Nama pemilik rekening', 'Atas Nama'), array('cabang', 'teks', 0, '', 'Cabang bank', 'Cabang Bank')
			)),
		'RSUP' => array('Supplier dan pelanggan', 'Rekening Supplier', 'Keuangan > Setup > Daftar Rekening Supplier', 'Rekening bank tambahan untuk supplier yang sudah ada.', array($aktif, 'Hanya menjadi rekening utama bila supplier belum punya rekening utama.'),
			array(array('supplierid', 'besar', 1, 'S202407002', 'Kode supplier', 'Kode Supplier'), array('idbank', 'pilih', 1, '10013', 'Kode bank', 'Bank', 'bank'), array('rekening', 'teks', 1, '0310007944476', 'Nomor rekening', 'Nomor Rekening'), array('an', 'teks', 1, 'CV MAJU JAYA', 'Nama pemilik rekening', 'Atas Nama'), array('cabang', 'teks', 0, 'BATULICIN', 'Cabang bank', 'Cabang Bank'), array('kota', 'teks', 0, '', 'Kota', 'Kota'), array('matauang', 'pilih', 0, 'IDR', 'Mata uang. Kosong = IDR', 'Mata Uang', 'matauang'))),
		'CUS' => array('Supplier dan pelanggan', 'Customer (Pelanggan)', 'Pemasaran > Setup > Pelanggan', 'Pelanggan penjualan.', array($pusat),
			array(array('kodecustomer', 'besar', 1, 'APN', 'Kode pelanggan, maksimal 8 huruf', 'Kode Customer'), array('inisialcustomer', 'teks', 1, 'APN', 'Inisial, maksimal 10 huruf', 'Inisial'), array('namacustomer', 'teks', 1, 'PT AGRINAS PALMA NUSANTARA', 'Nama pelanggan', 'Nama Customer'), array('komoditi', 'besar', 0, '40000001', 'Kode barang yang dijual, pisahkan dengan titik koma', 'Komoditi'),
				array('alamat', 'teks', 0, '', 'Alamat', 'Alamat'), array('kota', 'teks', 0, '', 'Kota', 'Kota'), array('telepon', 'teks', 0, '', 'Telepon', 'Telepon'), array('npwp', 'teks', 0, '', 'NPWP', 'NPWP'), array('alamatnpwp', 'teks', 0, '', 'Alamat NPWP', 'Alamat NPWP'), array('penandatangan', 'teks', 0, '', 'Penandatangan kontrak', 'Penandatangan'), array('jabatan', 'teks', 0, '', 'Jabatan penandatangan', 'Jabatan'),
				array('statusinteks', 'pilih', 0, 'Eksternal', 'Internal grup atau Eksternal. Kosong = Eksternal', 'Internal / Eksternal', tum_sama(array('Eksternal', 'Internal'))), array('statusberikat', 'pilih', 0, 'Tidak', 'Kawasan berikat. Kosong = Tidak', 'Kawasan Berikat', $ya))),
		'VHC' => array('Traksi', 'Master Kendaraan dan Alat Berat', 'Traksi > Setup > Master Vehicle', 'Kendaraan, alat berat, dan mesin.', array('Kode kendaraan dibuat sistem bila kosong: unit, jenis, 2 angka tahun perolehan, nomor urut.', 'Nomor polisi yang sama dilewati.'),
			array(
				array('kodeorg', 'pilih', 1, 'PPPE', 'Kode unit', 'Kode Unit', 'unit'), array('jenisvhc', 'pilih', 1, 'DT', 'Kode jenis kendaraan', 'Jenis Kendaraan', 'jenisvhc'), array('tahunperolehan', 'bulat', 1, '2024', 'Tahun perolehan, 4 angka', 'Tahun Perolehan'), array('kodetraksi', 'pilih', 1, 'PPPETK', 'Kode traksi', 'Kode Traksi', 'traksi'),
				array('kodevhc', 'besar', 0, 'PPPEDT2401', 'Kosong = dibuat sistem', 'Kode Kendaraan'), array('nopol', 'besar', 0, 'DA 9185 GB', 'Nomor polisi', 'Nomor Polisi'), array('tahunproduksi', 'bulat', 0, '2024', 'Tahun produksi', 'Tahun Produksi'), array('nobpkb', 'besar', 0, '', 'Nomor BPKB', 'Nomor BPKB'), array('nomorrangka', 'besar', 0, '', 'Nomor rangka', 'Nomor Rangka'), array('nomormesin', 'besar', 0, '', 'Nomor mesin', 'Nomor Mesin'),
				array('warna', 'teks', 0, '', 'Warna', 'Warna'), array('beratkosong', 'angka', 0, '', 'Berat kosong, kg', 'Berat Kosong (Kg)'), array('kepemilikan', 'pilih', 0, 'Milik Sendiri', 'Milik Sendiri atau Sewa. Kosong = Milik Sendiri', 'Kepemilikan', array('1' => 'Milik Sendiri', '0' => 'Sewa')), array('detailvhc', 'teks', 0, 'DUMP TRUCK HINO 130', 'Keterangan kendaraan', 'Keterangan'),
				array('tglakhirstnk', 'tanggal', 0, '', 'Tanggal akhir STNK', 'Akhir STNK'), array('tglakhirkir', 'tanggal', 0, '', 'Tanggal akhir KIR', 'Akhir KIR'), array('tglakhirijinbm', 'tanggal', 0, '', 'Tanggal akhir izin bongkar muat', 'Akhir Izin Bongkar Muat'), array('tglakhirijinang', 'tanggal', 0, '', 'Tanggal akhir izin angkut', 'Akhir Izin Angkut'), array('tglakhirleasing', 'tanggal', 0, '', 'Tanggal akhir leasing', 'Akhir Leasing'), array('tglakhirasuransi', 'tanggal', 0, '', 'Tanggal akhir asuransi', 'Akhir Asuransi')
			)),
		'OPR' => array('Traksi', 'Operator Kendaraan', 'Traksi > Setup > Operator', 'Karyawan yang menjalankan kendaraan.', array('Operator PPP harus karyawan divisi traksi atau wakar alat berat, sama dengan aturan menu.'),
			array(array('nik', 'teks', 1, 'PPPPPPE12050015', 'NIK karyawan', 'NIK Karyawan'), array('vhc', 'besar', 1, 'PPPEDT0001', 'Kode kendaraan', 'Kode Kendaraan'), array('jabatan', 'pilih', 1, 'Operator', 'Posisi', 'Posisi', array('0' => 'Operator', '1' => 'Helper', '2' => 'Driver')))),
		'KGT' => array('Traksi', 'Kegiatan Traksi', 'Traksi > Setup > Jenis Kegiatan', 'Kegiatan kendaraan dan alat berat.', array($pusat),
			array(array('kodekegiatan', 'besar', 1, '621040101', 'Kode kegiatan, biasanya 7 angka akun ditambah 2 angka urut', 'Kode Kegiatan'), array('namakegiatan', 'teks', 1, 'ANGKUT PUPUK', 'Nama kegiatan', 'Nama Kegiatan'), array('kelompok', 'pilih', 1, 'TM', 'Kelompok kegiatan', 'Kelompok', tum_sama(array('BBT', 'KNT', 'MIL', 'PNN', 'TB', 'TBM', 'TM', 'WSH', 'EXT'))), array('satuan', 'pilih', 1, 'KG', 'Satuan prestasi', 'Satuan', 'satuan'), array('noakun', 'pilih', 1, '6210401', 'Nomor akun, 7 angka', 'Nomor Akun', 'akun'),
				array('tipe', 'pilih', 0, 'traksi', 'Kosong = traksi', 'Tipe', tum_sama(array('traksi', 'sipil', 'blok'))), array('setupkegiatan', 'pilih', 0, '621040101', 'Kode kegiatan kebun. Wajib untuk akun berawalan 128, 126, 621, 611', 'Kegiatan Kebun', 'kegiatan'), array('kelompokvhc', 'pilih', 0, 'KD', 'Kelompok kendaraan', 'Kelompok Kendaraan', array('KD' => 'Kendaraan', 'AB' => 'Alat Berat', 'MS' => 'Mesin')), array('jenisvhc', 'pilih', 0, 'DT', 'Jenis kendaraan', 'Jenis Kendaraan', 'jenisvhc'))),
		'KGK' => array('Kebun', 'Kegiatan Kebun', 'Setup > Kegiatan', 'Kegiatan kebun, kantor, dan pabrik.', array($pusat),
			array(array('kodekegiatan', 'besar', 1, '621040101', 'Nomor akun 7 angka ditambah 2 angka urut', 'Kode Kegiatan'), array('namakegiatan', 'teks', 1, 'PEMUPUKAN UREA', 'Nama kegiatan', 'Nama Kegiatan'), array('namakegiatan1', 'teks', 0, '', 'Nama dalam bahasa Inggris', 'Nama Inggris'), array('kelompok', 'pilih', 1, 'TM', 'Kelompok kegiatan', 'Kelompok', 'klpkegiatan'), array('satuan', 'pilih', 1, 'KG', 'Satuan prestasi', 'Satuan', 'satuan'), array('noakun', 'pilih', 1, '6210401', 'Nomor akun, 7 angka', 'Nomor Akun', 'akun'), array('premi', 'pilih', 0, 'Tidak', 'Kegiatan punya premi. Kosong = Tidak', 'Premi', $ya))),
		'TPH' => array('Kebun', 'TPH', 'Kebun > Setup > Tabel TPH', 'Tempat pengumpulan hasil per induk blok.', array('Kode TPH = induk blok ditambah nomor TPH.'),
			array(array('kodeorg', 'besar', 1, 'PPPE01A11', 'Induk blok, 9 huruf', 'Induk Blok'), array('keterangan', 'bulat', 1, '1', 'Nomor TPH, 1 sampai 999', 'Nomor TPH'), array('latitude', 'teks', 0, '-2.745137', 'Garis lintang', 'Latitude'), array('logitude', 'teks', 0, '116.113713', 'Garis bujur', 'Longitude'), array('luas', 'angka', 0, '', 'Luas yang dilayani, ha', 'Luas (Ha)'))),
		'MDR' => array('Kebun', 'Anggota Mandor', 'Kebun > Setup > Mandor', 'Karyawan di bawah setiap mandor.', array('Karyawan yang sudah punya mandor dilewati.'),
			array(array('nikmandor', 'teks', 1, 'PPPPPPE21090101', 'NIK mandor', 'NIK Mandor'), array('nik', 'teks', 1, 'PPPPPPE0505', 'NIK karyawan', 'NIK Karyawan'))),
		'DND' => array('Kebun', 'Denda Panen', 'Kebun > Setup > Denda Panen', 'Denda panen per unit.', array('Kode denda harus sudah ada di Kode Denda Panen.'),
			array(array('kodeorg', 'pilih', 1, 'PPPE', 'Kode unit', 'Kode Unit', 'unit'), array('kodedenda', 'pilih', 1, 'A', 'Kode denda', 'Kode Denda', 'kodedenda'), array('deskripsi', 'teks', 0, '', 'Keterangan. Kosong = dari kode denda', 'Keterangan'), array('jenisdenda', 'pilih', 1, 'JANJANG', 'Satuan denda', 'Jenis Denda', tum_sama(array('JANJANG', 'RUPIAH', 'POKOK', 'PERHARI', 'BUTIR', 'GAWANG', 'PELEPAH', 'TPH', 'KG'))), array('denda', 'angka', 1, '5000', 'Nilai denda', 'Nilai Denda'))),
		'VBKM' => array('Kebun', 'Verifikator BKM', 'Kebun > Setup > Verifikator BKM', 'Karyawan yang boleh memverifikasi BKM per unit.', array('Ini memberi hak verifikasi, periksa namanya sebelum disimpan.'),
			array(array('kodeorg', 'pilih', 1, 'PPPE', 'Kode unit', 'Kode Unit', 'unit'), array('nik', 'teks', 1, 'PPPPPPE21090101', 'NIK karyawan', 'NIK Karyawan'))),
		'AKUN' => array('Keuangan', 'Daftar Akun', 'Keuangan > Setup > Daftar Perkiraan', 'Daftar perkiraan.', array($pusat, 'Isi akun induk lebih dulu, boleh di file yang sama.'),
			array(array('noakun', 'besar', 1, '1110101', 'Nomor akun: 1, 2, 3, 5, atau 7 angka', 'Nomor Akun'), array('namaakun', 'teks', 1, 'Kas Jakarta', 'Nama akun', 'Nama Akun'), array('namaakun1', 'teks', 0, '', 'Nama dalam bahasa Inggris', 'Nama Inggris'), array('tipeakun', 'pilih', 1, 'Aktiva', 'Tipe akun', 'Tipe Akun', tum_sama(array('Aktiva', 'Passiva', 'Modal', 'Penjualan', 'Biaya', 'Lain-lain'))), array('kasbank', 'pilih', 0, 'Tidak', 'Akun kas atau bank. Kosong = Tidak', 'Kas / Bank', $ya), array('matauang', 'pilih', 0, 'IDR', 'Kosong = IDR', 'Mata Uang', 'matauang'), array('pemilik', 'besar', 0, 'GLOBAL', 'GLOBAL, HOLDING, KANWIL, KEBUN, PABRIK, atau kode unit. Kosong = GLOBAL', 'Pemilik'))),
		'RBANK' => array('Keuangan', 'Rekening Bank Perusahaan', 'Keuangan > Setup > Daftar Rek Bank Perusahaan', 'Rekening bank milik unit.', array(),
			array(array('pemilik', 'pilih', 1, 'PPPE', 'Kode unit pemilik', 'Kode Unit', 'unit'), array('namabank', 'pilih', 1, '10013', 'Kode bank', 'Bank', 'bank'), array('rekening', 'teks', 1, '0310007944476', 'Nomor rekening', 'Nomor Rekening'), array('atasnama', 'teks', 1, 'PT PALMA', 'Nama pemilik rekening', 'Atas Nama'), array('cabang', 'teks', 0, '', 'Cabang bank', 'Cabang Bank'), array('matauang', 'pilih', 0, 'IDR', 'Kosong = IDR', 'Mata Uang', 'matauang'), array('noakuncoa', 'pilih', 1, '1110229', 'Nomor akun bank', 'Nomor Akun', 'akun'),
				array('fungsi', 'pilih', 1, 'Operasional', 'Kegunaan rekening', 'Fungsi', array('Operasional' => 'Operasional', 'Pendapatan' => 'Pendapatan', 'Rekening_Gaji' => 'Rekening Gaji', 'Investasi' => 'Investasi', 'Bansos' => 'Bansos')), array('swift_code', 'teks', 0, '', 'Kode swift', 'Swift Code'), array('email', 'teks', 0, '', 'Email', 'Email')))
	);
	# Tahap 1 = master dasar, disusun sesuai urutan pengisian
	$tahap1 = array('ORG', 'GOL', 'JAB', 'DEP', 'KAR', 'KLB', 'SKL', 'BRG', 'SUP', 'VHC');
	$hasil = array();
	foreach (array_merge($tahap1, array_diff(array_keys($j), $tahap1)) as $kode) {
		$x = $j[$kode];
		$hasil[$kode] = array('grup' => in_array($kode, $tahap1, true) ? 'Master data Tahap 1' : 'Master data Tahap 2', 'nama' => $x[1], 'menu' => $x[2], 'ringkas' => $x[3], 'cara' => $cara, 'catatan' => $x[4], 'kolom' => $x[5], 'master' => 1);
	}
	return $hasil;
}

function tum_sama($isi)
{
	return array_combine($isi, $isi);
}

# tipe => [nama, panjang kode, tipe induk]
function tum_aturan_org()
{
	return array('KEBUN' => array('Kebun', 4, 'PT'), 'PABRIK' => array('Pabrik', 4, 'PT'), 'KANWIL' => array('Kantor Wilayah', 4, 'PT'), 'HOLDING' => array('Kantor Pusat', 4, 'PT'), 'AFDELING' => array('Divisi', 6, 'KEBUN'), 'BIBITAN' => array('Bibitan', 6, 'KEBUN'), 'BLOK' => array('Blok', 10, 'AFDELING,BIBITAN'),
		'TRAKSI' => array('Traksi', 6, 'KEBUN,PABRIK'), 'WORKSHOP' => array('Bengkel', 6, 'KEBUN,PABRIK'), 'GUDANG' => array('Gudang', 6, 'KEBUN,PABRIK'), 'GUDANGTEMP' => array('Gudang Divisi', 6, 'KEBUN,PABRIK'), 'STATION' => array('Stasiun Pabrik', 6, 'PABRIK'), 'STENGINE' => array('Mesin Stasiun', 10, 'STATION'));
}

function tum_tipe_org()
{
	return array_map('reset', tum_aturan_org());
}

function tum_kolom_karyawan()
{
	return array(
		array('lokasitugas', 'pilih', 1, 'PPPE', 'Kode unit', 'Kode Unit', 'unit'), array('subbagian', 'besar', 0, 'PPPE01', 'Kode divisi, traksi, atau gudang di unit itu', 'Divisi'), array('nik', 'teks', 0, '', 'Kosong = dibuat sistem', 'NIK'), array('namakaryawan', 'besar', 1, 'BUDI SANTOSO', 'Nama lengkap, maksimal 40 huruf', 'Nama Karyawan'),
		array('tipekaryawan', 'pilih', 1, '4', 'Tipe karyawan', 'Tipe Karyawan', 'tipekaryawan'), array('sistemgaji', 'pilih', 1, 'Harian', 'KHL harus Harian, selain itu Bulanan', 'Sistem Gaji', tum_sama(array('Bulanan', 'Harian'))), array('statuskaryawan', 'pilih', 1, 'Aktif', 'Status karyawan', 'Status Karyawan', tum_sama(array('Tetap', 'Kontrak', 'Percobaan', 'Aktif'))),
		array('kodejabatan', 'pilih', 1, '12', 'Kode jabatan', 'Jabatan', 'jabatan'), array('kodegolongan', 'pilih', 1, '1', 'Kode golongan', 'Golongan', 'golongan'), array('bagian', 'pilih', 1, 'KBN', 'Kode departemen', 'Departemen', 'departemen'), array('levelkaryawan', 'pilih', 0, 'PEL', 'Level karyawan. Wajib selain PT PPP', 'Level Karyawan', 'level'),
		array('tanggalmasuk', 'tanggallama', 1, '2026-12-01', 'Tanggal masuk, YYYY-MM-DD', 'Tanggal Masuk'), array('tanggalpengangkatan', 'tanggallama', 0, '', 'Wajib untuk Staff dan Non Staff', 'Tanggal Pengangkatan'),
		array('noktp', 'teks', 1, '6310012345670001', 'Nomor KTP, 16 angka', 'Nomor KTP'), array('no_keluarga', 'teks', 0, '', 'Nomor KK, 16 angka. Wajib untuk Staff dan Non Staff', 'Nomor KK'), array('tempatlahir', 'besar', 1, 'BATULICIN', 'Tempat lahir', 'Tempat Lahir'), array('tanggallahir', 'tanggallama', 1, '1990-05-17', 'Tanggal lahir, YYYY-MM-DD', 'Tanggal Lahir'),
		array('jeniskelamin', 'pilih', 1, 'Laki-laki', 'Jenis kelamin', 'Jenis Kelamin', array('L' => 'Laki-laki', 'P' => 'Perempuan')), array('agama', 'pilih', 1, 'Islam', 'Agama', 'Agama', tum_sama(array('Islam', 'Protestan', 'Katolik', 'Hindu', 'Budha', 'Konghucu', 'Lainnya'))), array('statusperkawinan', 'pilih', 1, 'Lajang', 'Status perkawinan', 'Status Perkawinan', tum_sama(array('Menikah', 'Janda', 'Duda', 'Lajang'))),
		array('levelpendidikan', 'pilih', 1, '4', 'Pendidikan', 'Pendidikan', 'pendidikan'), array('suku', 'pilih', 0, '13', 'Suku', 'Suku', 'suku'), array('golongandarah', 'pilih', 0, '', 'Golongan darah', 'Golongan Darah', tum_sama(array('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'))), array('jumlahanak', 'bulat', 0, '0', 'Jumlah anak', 'Jumlah Anak'), array('jumlahtanggungan', 'bulat', 0, '0', 'Jumlah tanggungan', 'Jumlah Tanggungan'), array('statuspajak', 'pilih', 1, 'TK0', 'Status pajak', 'Status Pajak', 'pajak'),
		array('alamataktif', 'teks', 1, 'JL. KODECO KM 10', 'Alamat KTP', 'Alamat KTP'), array('provinsi', 'pilih', 1, 'KALIMANTAN SELATAN', 'Nama provinsi', 'Provinsi', 'provinsi'), array('kabupaten', 'teks', 1, 'KABUPATEN TANAH BUMBU', 'Nama kabupaten atau kota, sama dengan pilihan di menu', 'Kabupaten / Kota'), array('kecamatan', 'teks', 1, 'SIMPANG EMPAT', 'Nama kecamatan', 'Kecamatan'), array('desa', 'teks', 1, 'SARIGADUNG', 'Nama desa atau kelurahan', 'Desa / Kelurahan'), array('kodepos', 'teks', 0, '', 'Kode pos', 'Kode Pos'), array('nohp', 'teks', 0, '', 'Nomor HP', 'Nomor HP'), array('email', 'teks', 0, '', 'Email', 'Email'),
		array('npwp', 'teks', 0, '', 'NPWP', 'NPWP'), array('jms', 'teks', 0, '', 'Nomor BPJS Ketenagakerjaan', 'BPJS Ketenagakerjaan'), array('bpjs', 'teks', 0, '', 'Nomor BPJS Kesehatan', 'BPJS Kesehatan'), array('bulandaftarbpjs', 'tanggal', 0, '', 'Tanggal daftar BPJS. Wajib untuk KHL yang punya BPJS', 'Tanggal Daftar BPJS'),
		array('namabank', 'pilih', 0, '10013', 'Kode bank. Wajib untuk Staff dan Non Staff', 'Bank', 'bank'), array('norekeningbank', 'teks', 0, '', 'Nomor rekening. Wajib untuk Staff dan Non Staff', 'Nomor Rekening'), array('pemilikrekening', 'teks', 0, '', 'Nama pemilik rekening. Wajib untuk Staff dan Non Staff', 'Pemilik Rekening')
	);
}

/* =====================================================================================
 * ACUAN: daftar pilihan [kode => nama], sama dengan yang dibaca sheet Daftar Kode
 * ===================================================================================== */
function tum_acuan($nama)
{
	static $simpan = array();
	if (isset($simpan[$nama])) {
		return $simpan[$nama];
	}
	$akses = getOrgDetail(2);
	$sql = array(
		'unit' => "select kodeorganisasi,namaorganisasi from organisasi where length(kodeorganisasi)=4 and kodeorganisasi in (" . $akses . ") order by induk,kodeorganisasi",
		'unitglobal' => "select kodeorganisasi,namaorganisasi from organisasi where length(kodeorganisasi)=4 and kodeorganisasi in (" . $akses . ") order by induk,kodeorganisasi",
		'gudangpusat' => "select kodeorganisasi,namaorganisasi from organisasi where tipe='GUDANG' and induk in (" . $akses . ") order by kodeorganisasi",
		'traksi' => "select kodeorganisasi,namaorganisasi from organisasi where tipe='TRAKSI' and induk in (" . $akses . ") order by kodeorganisasi",
		'golongan' => "select kodegolongan,namagolongan from sdm_5golongan where aktif=1 order by namagolongan",
		'jabatan' => "select kodejabatan,namajabatan from sdm_5jabatan where aktif=1 order by namajabatan",
		'departemen' => "select kode,nama from sdm_5departemen where aktif=1 order by nama",
		'level' => "select * from sdm_5levelkaryawan", 'tipekaryawan' => "select id,tipe from sdm_5tipekaryawan order by id", 'pendidikan' => "select levelpendidikan,pendidikan from sdm_5pendidikan order by levelpendidikan", 'suku' => "select * from sdm_5suku",
		'pajak' => "select inisial,inisial from sdm_5statuspajak order by inisial", 'bank' => "select kodebank,namabank from keu_5daftarbank where status='1' order by namabank", 'provinsi' => "select id,provinsi from provinsi order by provinsi", 'matauang' => "select kode,matauang from setup_matauang order by kode",
		'namashift' => "select shift,max(namashift) from sdm_5mastershift where status=1 group by shift order by shift", 'akun' => "select noakun,namaakun from keu_5akun where length(noakun)=7 and detail=1 and aktif=1 order by noakun",
		'kategori' => "select id,jenis from log_5kategoribarang order by jenis", 'subkelompok' => "select kode,namasubkelompok from log_5subklbarang where status=1 order by kode", 'satuan' => "select satuan,satuan from setup_satuan order by satuan", 'klsupplier' => "select tipe,kode from log_5klsupplier order by tipe",
		'jenisvhc' => "select jenisvhc,namajenisvhc from vhc_5jenisvhc order by jenisvhc", 'kegiatan' => "select kodekegiatan,max(namakegiatan) from setup_kegiatan where status=1 group by kodekegiatan order by kodekegiatan", 'klpkegiatan' => "select kodeklp,namakelompok from setup_klpkegiatan where kodeorg='HHO' order by kodeklp", 'kodedenda' => "select kodedenda,deskripsi from kebun_5kodedendapanen where status=1 order by kodedenda"
	);
	$hasil = $nama == 'unitglobal' ? array('GLOBAL' => 'Semua unit') : array();
	foreach (tup_query($sql[$nama])->fetchAll(PDO::FETCH_NUM) as $r) {
		if ((string)$r[0] !== '') {
			$hasil[(string)$r[0]] = trim(preg_replace('/\s+/', ' ', tup_utf($r[1])));
		}
	}
	return $simpan[$nama] = $hasil;
}

function tum_opsi($k)
{
	return is_array($k[6]) ? $k[6] : tum_acuan($k[6]);
}

# isi sheet Daftar Kode per kolom: "kode - nama"
function tum_daftar($jenis)
{
	$semua = tup_jenis();
	$hasil = array();
	foreach ($semua[$jenis]['kolom'] as $k) {
		if ($k[1] == 'pilih') {
			$hasil[$k[0]] = array();
			foreach (tum_opsi($k) as $kode => $nama) {
				$hasil[$k[0]][] = (is_array($k[6]) or (string)$kode === (string)$nama) ? (string)$nama : $kode . ' - ' . $nama;
			}
		}
	}
	return $hasil;
}

# hasil: kode, atau null bila tidak dikenal. Boleh kode, nama, atau "kode - nama".
function tum_pilih($opsi, $v)
{
	foreach (array($v, trim(preg_replace('/\s+-\s.*$/s', '', $v))) as $x) {
		if (isset($opsi[$x])) {
			return (string)$x;
		}
		if (isset($opsi[strtoupper($x)])) {
			return strtoupper($x);
		}
	}
	$sama = array();
	foreach ($opsi as $kode => $nama) {
		if (strcasecmp($nama, $v) == 0 or strcasecmp((string)$kode, $v) == 0) {
			$sama[] = (string)$kode;
		}
	}
	return count($sama) == 1 ? $sama[0] : null;
}

# jam dari Excel bisa berupa pecahan hari
function tum_jam($v)
{
	if (preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)(:\d\d)?$/', $v, $m)) {
		return sprintf('%02d:%02d', $m[1], $m[2]);
	}
	if (is_numeric($v) and $v >= 0 and $v < 1) {
		$menit = (int)round($v * 1440) % 1440;
		return sprintf('%02d:%02d', floor($menit / 60), $menit % 60);
	}
	return false;
}

/* =====================================================================================
 * PERIKSA
 * ===================================================================================== */
function tum_olah(&$ctx, $jenis, $x, $nomor)
{
	$semua = tup_jenis();
	$kolom = $semua[$jenis]['kolom'];
	$olah = 'tum_baris_' . strtolower($jenis);
	$m = array('file' => array());
	$ctx['hasil'][$jenis] = array('BARU' => 0, 'UBAH' => 0, 'SAMA' => 0, 'SALAH' => 0, 'LEWAT' => 0, 'baris' => array());
	for ($n = 1; $n < count($x); $n++) {
		$r = $tampil = array();
		$b = array('no' => $nomor[$n], 'kunci' => '', 'aksi' => 'BARU', 'ubah' => array(), 'salah' => array(), 'perhatian' => array(), 'tulis' => array(), 'pt' => '', 'id' => null);
		foreach ($kolom as $i => $k) {
			$v = isset($x[$n][$i]) ? trim((string)$x[$n][$i]) : '';
			$judul = $k[5];
			$lihat = $v;
			if ($v === '') {
				if ($k[2]) {
					$b['salah'][] = $judul . ' kosong.';
				}
			} else if ($k[1] == 'pilih') {
				$opsi = tum_opsi($k);
				$kode = tum_pilih($opsi, $v);
				if ($kode === null) {
					$b['salah'][] = $judul . ' "' . $v . '" tidak terdaftar' . (is_array($k[6]) ? ' (pilihan: ' . implode(', ', $k[6]) . ').' : ', lihat sheet Daftar Kode.');
				} else {
					$v = $kode;
					$lihat = (is_array($k[6]) or (string)$opsi[$kode] === $kode) ? $opsi[$kode] : $kode . ' ' . $opsi[$kode];
				}
			} else if ($k[1] == 'besar') {
				$v = $lihat = strtoupper($v);
			} else if ($k[1] == 'angka' or $k[1] == 'bulat') {
				if (!is_numeric($v) or $v < 0 or ($k[1] == 'bulat' and $v != floor($v))) {
					$b['salah'][] = $judul . ' "' . $v . '" harus angka' . ($k[1] == 'bulat' ? ' bulat' : '') . ' dan tidak minus.';
				} else {
					$lihat = $k[1] == 'bulat' ? (string)(int)$v : (float)$v;
				}
			} else if ($k[1] == 'tanggal' or $k[1] == 'tanggallama') {
				if (tup_tanggal($v, $k[1] == 'tanggallama') === false) {
					$b['salah'][] = $judul . ' "' . $v . '" harus berbentuk YYYY-MM-DD.';
				}
			} else if ($k[1] == 'jam') {
				$v = $lihat = tum_jam($v);
				if ($v === false) {
					$b['salah'][] = $judul . ' harus berbentuk JJ:MM, contoh 07:00.';
				}
			}
			$r[$k[0]] = $v;
			if ($v !== '') {
				$tampil[$k[0]] = array($judul, '', $lihat);
			}
		}
		$b['kunci'] = implode(' ', array_slice(array_filter($r, 'strlen'), 0, 2));
		if (count($b['salah']) == 0) {
			$b['ubah'] = $tampil;
			$ada = $olah($r, $b, $m); # hasil: alasan dilewati, atau ''
			$b['ubah'] = array_values($b['ubah']);
			if ((string)$ada !== '' and count($b['salah']) == 0) {
				$b['perhatian'] = array($ada);
				$b['tulis'] = $b['ubah'] = array();
			}
			tum_cek_panjang($b);
		}
		ups_catat($ctx, $jenis, $b);
	}
}

# teks yang lebih panjang dari kolom database akan terpotong diam-diam, jadi ditolak dulu
function tum_cek_panjang(&$b)
{
	$sudah = array();
	foreach ($b['tulis'] as $w) {
		$kolom = tur_kolom($w[1]);
		foreach ($w[2] as $k => $v) {
			if (is_string($v) and $v !== TUR_ID and isset($kolom[$k]) and $kolom[$k][5] > 0 and strlen(tur_latin($v)) > $kolom[$k][5] and !isset($sudah[$v])) {
				$sudah[$v] = true;
				$b['salah'][] = '"' . $v . '" terlalu panjang, maksimal ' . $kolom[$k][5] . ' huruf.';
			}
		}
	}
}

# kode yang sama dua kali di file
function tum_ganda(&$b, &$m, $kunci)
{
	$kunci = strtoupper($kunci);
	if (isset($m['file'][$kunci])) {
		$b['salah'][] = 'Sama dengan baris ' . $m['file'][$kunci] . '. Sisakan satu.';
		return true;
	}
	$m['file'][$kunci] = $b['no'];
	return false;
}

function tum_ada($sql, $isi)
{
	return count(tup_ambil($sql . ' limit 1', $isi)) > 0;
}

function tum_sudah($menu)
{
	return 'Sudah ada, dilewati. Perubahan lewat menu ' . $menu . '.';
}

function tum_jejak($user = 'createby', $waktu = 'createtime')
{
	$x = array('updateby' => tur_userid());
	if ($user != '') {
		$x[$user] = tur_userid();
	}
	if ($waktu != '') {
		$x[$waktu] = date('Y-m-d H:i:s');
	}
	return $x;
}

function tum_pt($unit)
{
	static $simpan = array();
	$unit = substr($unit, 0, 4);
	if (!isset($simpan[$unit])) {
		$simpan[$unit] = (string)tup_query("select induk from organisasi where kodeorganisasi=?", array($unit))->fetchColumn();
	}
	return $simpan[$unit];
}

# karyawan menurut NIK; unitnya harus bisa diakses user
function tum_karyawan($nik, &$b, $sebut = 'NIK')
{
	$k = tup_ambil("select karyawanid,namakaryawan,lokasitugas,subbagian,kodejabatan,tanggalkeluar from datakaryawan where nik=?", array($nik));
	if (count($k) != 1) {
		$b['salah'][] = $sebut . ' "' . $nik . '" ' . (count($k) == 0 ? 'tidak terdaftar.' : 'dipakai ' . count($k) . ' karyawan, isi lewat menu.');
		return null;
	}
	$unit = tum_acuan('unit');
	if (!isset($unit[$k[0]['lokasitugas']])) {
		$b['salah'][] = $sebut . ' ' . $nik . ' bukan karyawan unit yang bisa anda akses.';
		return null;
	}
	$b['pt'] = tum_pt($k[0]['lokasitugas']);
	return $k[0];
}

function tum_keluar($k)
{
	return !in_array((string)$k['tanggalkeluar'], array('', '0000-00-00'), true) and $k['tanggalkeluar'] <= date('Y-m-d');
}

/* ------------------------------------- ORGANISASI ------------------------------------- */
function tum_baris_org($r, &$b, &$m)
{
	$kode = $r['kodeorganisasi'];
	$b['kunci'] = $kode . ' ' . $r['namaorganisasi'];
	$aturan = tum_aturan_org();
	$a = $aturan[$r['tipe']];
	if (!preg_match('/^[A-Z0-9]+$/', $kode) or strlen($kode) != $a[1]) {
		$b['salah'][] = 'Kode ' . $a[0] . ' harus ' . $a[1] . ' huruf atau angka tanpa spasi.';
	}
	if (tum_ganda($b, $m, $kode)) {
		return '';
	}
	if (tum_ada("select 1 from organisasi where kodeorganisasi=?", array($kode))) {
		return tum_sudah('Organization Chart');
	}
	$induk = isset($m['org'][$r['induk']]) ? $m['org'][$r['induk']] : null;
	if ($induk === null) {
		$o = tup_ambil("select tipe,alokasi from organisasi where kodeorganisasi=?", array($r['induk']));
		$induk = count($o) > 0 ? $o[0] : null;
		if ($induk !== null) {
			$unit = tum_acuan('unit');
			if ($induk['tipe'] == 'PT' ? !in_array($r['induk'], tur_pt_user(), true) : !isset($unit[substr($r['induk'], 0, 4)])) {
				$b['salah'][] = 'Anda tidak punya akses ke ' . $r['induk'] . '.';
			}
		}
	}
	if ($induk === null) {
		$b['salah'][] = 'Kode Induk ' . $r['induk'] . ' belum ada. Isi induknya di baris sebelumnya.';
		return '';
	}
	if (!in_array($induk['tipe'], explode(',', $a[2]), true)) {
		$b['salah'][] = $a[0] . ' harus berinduk ' . implode(' atau ', array_map(function ($t) use ($aturan) {
			return $t == 'PT' ? 'PT' : $aturan[$t][0];
		}, explode(',', $a[2]))) . '.';
	}
	if ($a[2] != 'PT' and substr($kode, 0, strlen($r['induk'])) !== $r['induk']) {
		$b['salah'][] = 'Kode harus diawali kode induknya, ' . $r['induk'] . '.';
	}
	$blok = $r['tipe'] == 'BLOK';
	$indukblok = $blok ? ($r['indukblok'] !== '' ? $r['indukblok'] : substr($kode, 0, 9)) : '';
	if ($blok and (strlen($indukblok) != 9 or substr($indukblok, 0, 6) !== substr($kode, 0, 6))) {
		$b['salah'][] = 'Induk Blok harus 9 huruf dan di divisi yang sama.';
	}
	$pt = $induk['tipe'] == 'PT' ? $r['induk'] : $induk['alokasi'];
	$b['pt'] = $pt;
	if (count($b['salah']) == 0) {
		$m['org'][$kode] = array('tipe' => $r['tipe'], 'alokasi' => $pt);
	}
	$b['tulis'][] = array('insert', 'organisasi', array('kodeorganisasi' => $kode, 'namaorganisasi' => $r['namaorganisasi'], 'induk' => $r['induk'], 'tipe' => $r['tipe'], 'detail' => $blok ? 0 : 1, 'alokasi' => $pt, 'negara' => 'ID', 'inti' => $r['inti'] === '' ? 1 : $r['inti'],
		'showlaporan' => $blok ? 0 : 1, 'indukblok' => $indukblok, 'namaindukblok' => $blok ? ($r['namaindukblok'] !== '' ? $r['namaindukblok'] : substr($indukblok, 6)) : '', 'status' => 1, 'lastuser' => $_SESSION['standard']['username']));
	return '';
}

/* -------------------------------------- KARYAWAN -------------------------------------- */
function tum_baris_gol($r, &$b, &$m)
{
	$b['kunci'] = $r['kodegolongan'] . ' ' . $r['namagolongan'];
	if (tum_ganda($b, $m, $r['kodegolongan'])) {
		return '';
	}
	if (tum_ada("select 1 from sdm_5golongan where kodegolongan=?", array($r['kodegolongan']))) {
		return tum_sudah('Golongan');
	}
	$b['tulis'][] = array('insert', 'sdm_5golongan', $r + array('aktif' => 1));
	$b['tulis'][] = array('insert', 'sdm_5golongan_detail', array('kodegolongan' => $r['kodegolongan'], 'unittipe' => 'GLOBAL'));
	return '';
}

function tum_baris_jab($r, &$b, &$m)
{
	$b['kunci'] = $r['namajabatan'];
	if (tum_ganda($b, $m, $r['namajabatan'])) {
		return '';
	}
	if (tum_ada("select 1 from sdm_5jabatan where namajabatan=?", array(tur_latin($r['namajabatan'])))) {
		return tum_sudah('Jabatan');
	}
	$b['tulis'][] = array('insert', 'sdm_5jabatan', $r + array('aktif' => 1));
	$b['tulis'][] = array('insert', 'sdm_5jabatan_detail', array('kodejabatan' => TUR_ID, 'unittipe' => 'GLOBAL'));
	return '';
}

function tum_baris_dep($r, &$b, &$m)
{
	$b['kunci'] = $r['kode'] . ' ' . $r['nama'];
	if (tum_ganda($b, $m, $r['kode'])) {
		return '';
	}
	if (tum_ada("select 1 from sdm_5departemen where kode=?", array($r['kode']))) {
		return tum_sudah('Departemen');
	}
	$b['tulis'][] = array('insert', 'sdm_5departemen', $r + array('aktif' => 1));
	return '';
}

# provinsi > kabupaten > kecamatan > desa, dari nama ke id
function tum_wilayah($r, &$b, &$m)
{
	$id = array('provinsi' => $r['provinsi']);
	$induk = $r['provinsi'];
	foreach (array('kabupaten' => array('select id,kabupaten from kabupaten where id_prov=?', 'Kabupaten / Kota'), 'kecamatan' => array('select idkec,kecamatan from kecamatan where id_kab=?', 'Kecamatan'), 'desa' => array('select iddes,desa from desa where id_kec=?', 'Desa / Kelurahan')) as $k => $s) {
		if (!isset($m['wil'][$k][$induk])) {
			$m['wil'][$k][$induk] = array();
			foreach (tup_query($s[0], array($induk))->fetchAll(PDO::FETCH_NUM) as $w) {
				$m['wil'][$k][$induk][preg_replace('/[^A-Z0-9]/', '', strtoupper(tup_utf($w[1])))][] = $w[0];
			}
		}
		$cari = preg_replace('/[^A-Z0-9]/', '', strtoupper($r[$k]));
		$ketemu = array();
		foreach ($k == 'kabupaten' ? array($cari, 'KABUPATEN' . $cari, 'KAB' . $cari, 'KOTA' . $cari, preg_replace('/^(KABUPATEN|KAB)/', '', $cari)) : array($cari) as $c) {
			if (count($ketemu) == 0 and isset($m['wil'][$k][$induk][$c])) {
				$ketemu = $m['wil'][$k][$induk][$c];
			}
		}
		if (count($ketemu) != 1) {
			$b['salah'][] = $s[1] . ' "' . $r[$k] . '" ' . (count($ketemu) == 0 ? 'tidak ada di wilayah di atasnya. Samakan dengan pilihan di menu Data Karyawan.' : 'ada lebih dari satu, isi lewat menu.');
			return $id;
		}
		$id[$k] = $induk = $ketemu[0];
	}
	return $id;
}

# rumus sama dengan getnomornik() di sdm_slave_save_datakaryawan.php
function tum_nik($pt, $unit, $tipe, $masuk, &$m)
{
	if (!isset($m['format'][$pt])) {
		$m['format'][$pt] = tup_ambil("select tipekaryawan,jumlahcounter,counter,tmk,tglbulan from sdm_5formatnik where kodept=? order by id", array($pt));
	}
	foreach ($m['format'][$pt] as $n => $f) {
		$daftar = array_map('trim', explode(',', $f['tipekaryawan']));
		if (!in_array((string)$tipe, $daftar, true)) {
			continue;
		}
		$p = max(1, (int)$f['jumlahcounter']);
		$u = $pt . '|' . $unit . '|' . $n;
		if (!isset($m['urut'][$u])) {
			$m['urut'][$u] = (int)tup_query("select max(cast(right(nik," . $p . ") as unsigned)) from datakaryawan where kodeorganisasi=? and lokasitugas=? and tipekaryawan in (" . tup_tanya($daftar) . ")", array_merge(array($pt, $unit), $daftar))->fetchColumn();
		}
		$t = strtotime($masuk);
		$tengah = $f['tmk'] == 1 ? ($f['tglbulan'] == 1 ? date('my', $t) : date('ym', $t)) : '';
		do {
			$m['urut'][$u] += max(1, (int)$f['counter']);
			$nik = $pt . $unit . $tengah . str_pad((string)$m['urut'][$u], $p, '0', STR_PAD_LEFT);
		} while (isset($m['nik'][$nik]) or tum_ada("select 1 from datakaryawan where nik=?", array($nik)));
		return $nik;
	}
	return null;
}

function tum_baris_kar($r, &$b, &$m)
{
	$b['kunci'] = $r['namakaryawan'] . ' (' . $r['lokasitugas'] . ')';
	$pt = $b['pt'] = tum_pt($r['lokasitugas']);
	$salah = &$b['salah'];
	if (!preg_match('/^\d{16}$/', $r['noktp'])) {
		$salah[] = 'Nomor KTP harus 16 angka.';
		return '';
	}
	if (tum_ganda($b, $m, 'ktp' . $r['noktp'])) {
		return '';
	}
	$ada = tup_ambil("select namakaryawan,lokasitugas from datakaryawan where noktp=?", array($r['noktp']));
	if (count($ada) > 0) {
		return 'Nomor KTP sudah terdaftar atas nama ' . tup_utf($ada[0]['namakaryawan']) . ' di ' . $ada[0]['lokasitugas'] . ', dilewati.';
	}
	if ($r['subbagian'] !== '' and !tum_ada("select 1 from organisasi where kodeorganisasi=? and induk=?", array($r['subbagian'], $r['lokasitugas']))) {
		$salah[] = 'Divisi ' . $r['subbagian'] . ' tidak ada di unit ' . $r['lokasitugas'] . '.';
	}
	$tipe = $r['tipekaryawan'];
	if ($tipe != '14' and ($tipe == '4') != ($r['sistemgaji'] == 'Harian')) {
		$salah[] = 'Tipe Karyawan dan Sistem Gaji tidak sesuai. KHL harus Harian, selain itu Bulanan.';
	}
	if ($tipe == '4' and ($r['jms'] !== '' or $r['bpjs'] !== '') and $r['bulandaftarbpjs'] === '') {
		$salah[] = 'Tanggal Daftar BPJS wajib diisi.';
	}
	if ($pt != 'PPP' and $r['levelkaryawan'] === '') {
		$salah[] = 'Level Karyawan wajib diisi.';
	}
	if ($tipe == '0' or $tipe == '1') {
		foreach (array('no_keluarga' => 'Nomor KK', 'tanggalpengangkatan' => 'Tanggal Pengangkatan', 'norekeningbank' => 'Nomor Rekening', 'namabank' => 'Bank', 'pemilikrekening' => 'Pemilik Rekening') as $k => $n) {
			if ($r[$k] === '') {
				$salah[] = $n . ' wajib diisi untuk Staff dan Non Staff.';
			}
		}
	}
	if ($r['no_keluarga'] !== '' and !preg_match('/^\d{16}$/', $r['no_keluarga'])) {
		$salah[] = 'Nomor KK harus 16 angka.';
	}
	if ($r['tanggallahir'] >= $r['tanggalmasuk']) {
		$salah[] = 'Tanggal Lahir harus sebelum Tanggal Masuk.';
	}
	$wil = tum_wilayah($r, $b, $m);
	$nik = $r['nik'];
	if (count($salah) == 0) {
		if ($nik === '') {
			$nik = tum_nik($pt, $r['lokasitugas'], $tipe, $r['tanggalmasuk'], $m);
			if ($nik === null) {
				$salah[] = 'Format NIK untuk PT ' . $pt . ' dan tipe karyawan ini belum diatur.';
			}
			$b['ubah']['nik'] = array('NIK', '', (string)$nik . ' (dibuat sistem)');
		} else if (isset($m['nik'][$nik]) or tum_ada("select 1 from datakaryawan where nik=?", array($nik))) {
			$salah[] = 'NIK ' . $nik . ' sudah dipakai.';
		}
	}
	if (count($salah) > 0) {
		return '';
	}
	$m['nik'][$nik] = true;
	$b['kunci'] = $nik . ' ' . $r['namakaryawan'];
	$isi = array_merge($r, $wil, array('nik' => $nik, 'kodeorganisasi' => $pt, 'warganegara' => 'ID', 'kota' => '-', 'insstatuspajak' => $r['statuspajak'], 'kodecatu' => '0', 'lokasipenerimaan' => $wil['provinsi'], 'tmkjamsostek' => $r['tanggalmasuk'], 'tanggalkeluar' => '0000-00-00', 'tanggalpengangkatannonstaff' => '0000-00-00', 'updateby' => tur_userid()));
	foreach (array('tanggalpengangkatan' => '0000-00-00', 'jumlahanak' => 0, 'jumlahtanggungan' => 0, 'suku' => 0) as $k => $v) {
		if ($isi[$k] === '') {
			$isi[$k] = $v;
		}
	}
	$isi['bulandaftarbpjs'] = $r['bulandaftarbpjs'] === '' ? '' : date('d-m-Y', strtotime($r['bulandaftarbpjs']));
	$periode = (string)tup_query("select min(periode) from sdm_5periodegaji where kodeorg=? and jenisgaji=? and sudahproses=0", array($r['lokasitugas'], $tipe == '4' ? 'H' : 'B'))->fetchColumn();
	$b['tulis'][] = array('insert', 'datakaryawan', $isi + array('statusapproval' => 1));
	$b['tulis'][] = array('insert', 'datakaryawan_hist', $isi + array('karyawanid' => TUR_ID, 'approval_status' => 1, 'periodegaji' => $periode, 'version' => '1', 'version_type' => 'N', 'updatetime' => date('Y-m-d H:i:s')));
	return '';
}

function tum_baris_kel($r, &$b, &$m)
{
	$k = tum_karyawan($r['nik'], $b, 'NIK Karyawan');
	if ($k === null) {
		return '';
	}
	$b['kunci'] = $r['nik'] . ' ' . tup_utf($k['namakaryawan']) . ': ' . $r['nama'];
	if (tum_ganda($b, $m, $r['nik'] . '|' . $r['nama'] . '|' . $r['jeniskelamin'])) {
		return '';
	}
	if (tum_ada("select 1 from sdm_karyawankeluarga where karyawanid=? and nama=? and jeniskelamin=?", array($k['karyawanid'], tur_latin($r['nama']), $r['jeniskelamin']))) {
		return tum_sudah('Data Karyawan');
	}
	unset($r['nik']);
	foreach (array('tanggallahir', 'levelpendidikan') as $x) {
		$r[$x] = $r[$x] === '' ? null : $r[$x];
	}
	foreach (array('tanggungan', 'emplasment') as $x) {
		$r[$x] = $r[$x] === '' ? '0' : $r[$x];
	}
	$b['tulis'][] = array('insert', 'sdm_karyawankeluarga', $r + array('karyawanid' => $k['karyawanid']));
	return '';
}

/* ----------------------------------- ABSENSI DAN CUTI ----------------------------------- */
function tum_baris_cuti($r, &$b, &$m)
{
	$b['kunci'] = $r['kodeorg'] . ' golongan ' . $r['kodegolongan'] . ($r['levelkaryawan'] === '' ? '' : ' ' . $r['levelkaryawan']);
	$b['pt'] = tum_pt($r['kodeorg']);
	if (tum_ganda($b, $m, $b['kunci'])) {
		return '';
	}
	if (tum_ada("select 1 from sdm_5hakcuti where kodeorg=? and kodegolongan=? and levelkaryawan=?", array($r['kodeorg'], $r['kodegolongan'], $r['levelkaryawan']))) {
		return tum_sudah('Hak Cuti Tahunan');
	}
	$b['tulis'][] = array('insert', 'sdm_5hakcuti', $r + array('createdby' => tur_userid(), 'updateby' => tur_userid()));
	return '';
}

function tum_baris_libur($r, &$b, &$m)
{
	$b['kunci'] = $r['tanggal'] . ' ' . $r['kebun'];
	$global = $r['kebun'] == 'GLOBAL';
	$b['pt'] = $global ? '' : tum_pt($r['kebun']);
	if (tum_ganda($b, $m, $b['kunci'])) {
		return '';
	}
	if (tum_ada("select 1 from sdm_5harilibur where tanggal=?" . ($global ? '' : " and kebun in (?,'GLOBAL')"), $global ? array($r['tanggal']) : array($r['tanggal'], $r['kebun']))) {
		return tum_sudah('Hari Libur');
	}
	$p = substr($r['tanggal'], 0, 7);
	foreach ($global ? array_keys(tum_acuan('unit')) : array($r['kebun']) as $u) {
		$b['kunciperiode'][] = array('gaji', (string)$u, $p);
		$b['kunciperiode'][] = array('buku', (string)$u, $p);
	}
	$x = tur_cek_kunci($b['kunciperiode']);
	if ($x !== '') {
		$b['salah'][] = $x;
	}
	$r['keterangan'] = $r['keterangan'] === '' ? 'libur' : $r['keterangan'];
	$b['tulis'][] = array('insert', 'sdm_5harilibur', $r + array('updateby' => tur_userid()));
	return '';
}

function tum_baris_shift($r, &$b, &$m)
{
	$b['kunci'] = $r['kodeorg'] . ' ' . $r['namashift'] . ' shift ' . $r['shift'];
	$b['pt'] = tum_pt($r['kodeorg']);
	if (tum_ganda($b, $m, $b['kunci'])) {
		return '';
	}
	if (tum_ada("select 1 from sdm_5shift where kodeorg=? and shift=? and namashift=?", array($r['kodeorg'], $r['shift'], $r['namashift']))) {
		return tum_sudah('Master Shift');
	}
	if ($r['shift'] < 1) {
		$b['salah'][] = 'Shift Ke harus mulai dari 1.';
	}
	if (($r['keluar_ist'] === '') != ($r['masuk_ist'] === '')) {
		$b['salah'][] = 'Mulai dan Selesai Istirahat harus diisi dua-duanya.';
	}
	$b['tulis'][] = array('insert', 'sdm_5shift', $r + tum_jejak());
	return '';
}

/* ---------------------------------------- BARANG ---------------------------------------- */
function tum_baris_klb($r, &$b, &$m)
{
	$b['kunci'] = $r['kode'] . ' ' . $r['kelompok'];
	if (!preg_match('/^\d{3}$/', $r['kode'])) {
		$b['salah'][] = 'Kode Kelompok harus 3 angka.';
	}
	if (tum_ganda($b, $m, $r['kode'])) {
		return '';
	}
	if (tum_ada("select 1 from log_5klbarang where kode=?", array($r['kode']))) {
		return tum_sudah('Kelompok Barang');
	}
	$b['tulis'][] = array('insert', 'log_5klbarang', $r + array('kelompok1' => $r['kelompok'], 'status' => '1'));
	return '';
}

function tum_baris_skl($r, &$b, &$m)
{
	$b['kunci'] = $r['kode'] . ' ' . $r['namasubkelompok'];
	$kel = substr($r['kode'], 0, 3);
	if (!preg_match('/^\d{5}$/', $r['kode'])) {
		$b['salah'][] = 'Kode Sub Kelompok harus 5 angka.';
	} else if (!tum_ada("select 1 from log_5klbarang where kode=?", array($kel))) {
		$b['salah'][] = 'Kelompok Barang ' . $kel . ' belum ada.';
	}
	if (tum_ganda($b, $m, $r['kode'])) {
		return '';
	}
	if (tum_ada("select 1 from log_5subklbarang where kode=?", array($r['kode']))) {
		return tum_sudah('Sub Kelompok Barang');
	}
	$r['kodevhc'] = $r['kodevhc'] === '' ? '0' : $r['kodevhc'];
	$b['tulis'][] = array('insert', 'log_5subklbarang', $r + array('kelompok' => $kel, 'status' => '1') + tum_jejak());
	return '';
}

function tum_baris_brg($r, &$b, &$m)
{
	$sub = $r['subkelompok'];
	$b['kunci'] = trim($r['kodebarang'] . ' ' . $r['namabarang']);
	if (tum_ganda($b, $m, $sub . '|' . preg_replace('/\s+/', ' ', $r['namabarang'])) or ($r['kodebarang'] !== '' and tum_ganda($b, $m, $r['kodebarang']))) {
		return '';
	}
	if ($r['kodebarang'] !== '' and tum_ada("select 1 from log_5masterbarang where kodebarang=?", array($r['kodebarang']))) {
		return tum_sudah('Master Barang');
	}
	$sama = tup_ambil("select kodebarang from log_5masterbarang where kodebarang like ? and namabarang=? limit 1", array($sub . '%', tur_latin($r['namabarang'])));
	if (count($sama) > 0) {
		return 'Nama barang sudah ada dengan kode ' . $sama[0]['kodebarang'] . ', dilewati.';
	}
	$kode = $r['kodebarang'];
	if ($kode === '') {
		# nomor berikutnya mengikuti menu Master Barang: kode terbesar ditambah satu, yang pertama berakhiran 0001
		if (!isset($m['barang'][$sub])) {
			$m['barang'][$sub] = (string)tup_query("select kodebarang from log_5masterbarang where kodebarang like ? order by kodebarang desc limit 1", array($sub . '%'))->fetchColumn();
		}
		do {
			$m['barang'][$sub] = $m['barang'][$sub] === '' ? $sub . '0001' : (string)($m['barang'][$sub] + 1);
		} while (isset($m['file'][$m['barang'][$sub]]) or tum_ada("select 1 from log_5masterbarang where kodebarang=?", array($m['barang'][$sub])));
		$kode = $m['barang'][$sub];
		if (substr($kode, 0, 5) !== $sub) {
			$b['salah'][] = 'Nomor barang di sub kelompok ' . $sub . ' sudah habis.';
		}
		$b['ubah']['kodebarang'] = array('Kode Barang', '', $kode . ' (dibuat sistem)');
		$b['kunci'] = $kode . ' ' . $r['namabarang'];
	} else if (!preg_match('/^\d{8,9}$/', $kode) or substr($kode, 0, 5) !== $sub) {
		$b['salah'][] = 'Kode Barang harus 8 atau 9 angka dan diawali ' . $sub . '.';
	}
	$b['tulis'][] = array('insert', 'log_5masterbarang', array('kelompokbarang' => substr($sub, 0, 3), 'kodebarang' => $kode, 'namabarang' => $r['namabarang'], 'satuan' => $r['satuan'], 'jenis' => $r['jenis'], 'idkategorinya' => $r['idkategorinya'], 'kodevhc' => $r['kodevhc'] === '' ? '0' : $r['kodevhc'], 'inactive' => 0, 'konversi' => 0) + tum_jejak());
	return '';
}

function tum_baris_sat($r, &$b, &$m)
{
	$b['kunci'] = $r['satuan'];
	if (tum_ganda($b, $m, $r['satuan'])) {
		return '';
	}
	if (tum_ada("select 1 from setup_satuan where satuan=?", array($r['satuan']))) {
		return tum_sudah('Satuan Barang');
	}
	$b['tulis'][] = array('insert', 'setup_satuan', $r);
	return '';
}

function tum_baris_min($r, &$b, &$m)
{
	$b['kunci'] = $r['gudang'] . ' ' . $r['kodebarang'];
	$b['pt'] = tum_pt($r['gudang']);
	$brg = tup_ambil("select kelompokbarang,satuan from log_5masterbarang where kodebarang=?", array($r['kodebarang']));
	if (count($brg) == 0) {
		$b['salah'][] = 'Kode Barang ' . $r['kodebarang'] . ' tidak terdaftar.';
		return '';
	}
	if (tum_ganda($b, $m, $b['kunci'])) {
		return '';
	}
	if (tum_ada("select 1 from log_5minimunstok where gudang=? and kodebarang=?", array($r['gudang'], $r['kodebarang']))) {
		return tum_sudah('Minimum | Maksimum Stok');
	}
	$r['stokmax'] = $r['stokmax'] === '' ? 0 : $r['stokmax'];
	if ($r['stokmax'] > 0 and $r['stok'] > $r['stokmax']) {
		$b['salah'][] = 'Stok Minimum lebih besar dari Stok Maksimum.';
	}
	$b['tulis'][] = array('insert', 'log_5minimunstok', $r + array('pt' => $b['pt'], 'kodekelompok' => $brg[0]['kelompokbarang'], 'satuan' => $brg[0]['satuan']) + tum_jejak());
	return '';
}

/* -------------------------------- SUPPLIER DAN PELANGGAN -------------------------------- */
function tum_nama_rapat($nama)
{
	return preg_replace('/[\s.,]+/', '', strtoupper(tup_utf($nama)));
}

function tum_rekening($supplier, $r, $utama)
{
	$bank = tum_acuan('bank');
	return array('insert', 'log_5rekbank', array('supplierid' => $supplier, 'idbank' => $r['idbank'], 'rekening' => $r['rekening'], 'an' => $r['an'], 'cabang' => $r['cabang'], 'kota' => isset($r['kota']) ? $r['kota'] : '', 'negara' => 'INDONESIA', 'matauang' => (isset($r['matauang']) and $r['matauang'] !== '') ? $r['matauang'] : 'IDR',
		'bank' => substr(trim($bank[$r['idbank']] . ($r['cabang'] === '' ? '' : ' - ' . $r['cabang'])), 0, 50), 'def' => $utama ? 1 : 0, 'isactive' => 1, 'statusyangdiinginkan' => 1, 'statuspersetujuan' => 1, 'updateby' => tur_userid()));
}

function tum_baris_sup($r, &$b, &$m)
{
	$nama = tum_nama_rapat($r['namasupplier'] . $r['badanusaha']);
	$b['kunci'] = $r['badanusaha'] . ' ' . $r['namasupplier'];
	if (tum_ganda($b, $m, $nama)) {
		return '';
	}
	if (!isset($m['supplier'])) {
		$m['supplier'] = array();
		foreach (tup_ambil("select supplierid,namasupplier,badanusaha from log_5supplier") as $s) {
			$m['supplier'][tum_nama_rapat($s['namasupplier'] . $s['badanusaha'])] = $s['supplierid'];
		}
		# nomor supplier: S + tahun + bulan + 3 angka urut, sama dengan menu
		$m['awal'] = 'S' . date('Ym');
		$m['nosup'] = (int)substr((string)tup_query("select max(supplierid) from log_5supplier where supplierid like ?", array($m['awal'] . '%'))->fetchColumn(), 7);
		$m['klsup'] = array();
		foreach (tup_ambil("select tipe,noakun from log_5klsupplier") as $s) {
			$m['klsup'][$s['tipe']] = $s['noakun'];
		}
	}
	if (isset($m['supplier'][$nama])) {
		return 'Supplier sudah ada dengan kode ' . $m['supplier'][$nama] . ', dilewati.';
	}
	if ($r['rekening'] !== '' and ($r['idbank'] === '' or $r['an'] === '')) {
		$b['salah'][] = 'Bank dan Atas Nama wajib diisi bila Nomor Rekening diisi.';
	}
	if ($r['rekening'] === '' and $r['idbank'] !== '') {
		$b['salah'][] = 'Nomor Rekening belum diisi.';
	}
	if ($r['email'] !== '' and !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
		$b['salah'][] = 'Email tidak benar.';
	}
	if (count($b['salah']) > 0) {
		return '';
	}
	$m['nosup']++;
	$id = $m['awal'] . str_pad((string)$m['nosup'], 3, '0', STR_PAD_LEFT);
	if ($m['nosup'] > 999) {
		$b['salah'][] = 'Nomor supplier bulan ini sudah habis (999). Sisanya upload bulan depan.';
		return '';
	}
	$b['kunci'] = $id . ' ' . $b['kunci'];
	array_unshift($b['ubah'], array('Kode Supplier', '', $id . ' (dibuat sistem)'));
	$b['tulis'][] = array('insert', 'log_5supplier', array('supplierid' => $id, 'namasupplier' => $r['namasupplier'], 'badanusaha' => $r['badanusaha'], 'namapemilik' => $r['namapemilik'], 'namadirektur' => $r['namadirektur'], 'namapenanggungjawab' => $r['namapenanggungjawab'], 'jabatan' => $r['jabatan'], 'status' => 1, 'statuspersetujuan' => 1, 'statusyangdiinginkan' => 1, 'createby' => tur_userid()));
	$b['tulis'][] = array('insert', 'log_5supkelompok', array('supplierid' => $id, 'tipe' => $r['jenisusaha'], 'noakun' => $m['klsup'][$r['jenisusaha']], 'sync' => '0', 'status' => 1, 'updateby' => tur_userid()));
	if ($r['alamat'] . $r['kota'] . $r['telepon'] . $r['email'] !== '') {
		$b['tulis'][] = array('insert', 'log_5supalamat', array('supplierid' => $id, 'alamat' => $r['alamat'], 'kota' => $r['kota'], 'provinsi' => $r['provinsi'], 'telepon' => $r['telepon'], 'negara' => 'INDONESIA', 'email_koresponden' => $r['email'], 'status' => 1, 'statusyangdiinginkan' => 1, 'statuspersetujuan' => 1, 'updateby' => tur_userid()));
	}
	if ($r['npwp'] !== '') {
		$b['tulis'][] = array('insert', 'log_5supnpwp', array('supplierid' => $id, 'npwp' => $r['npwp'], 'nama_npwp' => $r['namasupplier'], 'alamat_lengkap' => $r['alamat'], 'active' => 1, 'statusyangdiinginkan' => 1, 'statuspersetujuan' => 1, 'updateby' => tur_userid()));
	}
	if ($r['rekening'] !== '') {
		$b['tulis'][] = tum_rekening($id, $r, true);
	}
	return '';
}

function tum_baris_rsup($r, &$b, &$m)
{
	$s = tup_ambil("select namasupplier from log_5supplier where supplierid=?", array($r['supplierid']));
	$b['kunci'] = $r['supplierid'] . ' ' . $r['rekening'];
	if (count($s) == 0) {
		$b['salah'][] = 'Kode Supplier ' . $r['supplierid'] . ' tidak terdaftar.';
		return '';
	}
	$b['kunci'] = $r['supplierid'] . ' ' . tup_utf($s[0]['namasupplier']) . ': ' . $r['rekening'];
	if (tum_ganda($b, $m, $r['supplierid'] . '|' . $r['rekening'])) {
		return '';
	}
	if (tum_ada("select 1 from log_5rekbank where supplierid=? and rekening=?", array($r['supplierid'], $r['rekening']))) {
		return tum_sudah('Daftar Rekening Supplier');
	}
	$utama = (!isset($m['utama'][$r['supplierid']]) and !tum_ada("select 1 from log_5rekbank where supplierid=? and def=1", array($r['supplierid'])));
	$m['utama'][$r['supplierid']] = true;
	$b['tulis'][] = tum_rekening($r['supplierid'], $r, $utama);
	return '';
}

function tum_baris_cus($r, &$b, &$m)
{
	$b['kunci'] = $r['kodecustomer'] . ' ' . $r['namacustomer'];
	if (tum_ganda($b, $m, $r['kodecustomer'])) {
		return '';
	}
	if (tum_ada("select 1 from pmn_4customer where kodecustomer=?", array($r['kodecustomer']))) {
		return tum_sudah('Pelanggan');
	}
	$komoditi = array_unique(array_filter(array_map('trim', preg_split('/[;,]/', $r['komoditi'])), 'strlen'));
	unset($r['komoditi']);
	$r['statusinteks'] = $r['statusinteks'] === '' ? 'Eksternal' : $r['statusinteks'];
	$r['statusberikat'] = $r['statusberikat'] === '' ? '0' : $r['statusberikat'];
	$b['tulis'][] = array('insert', 'pmn_4customer', $r + tum_jejak());
	foreach ($komoditi as $k) {
		$brg = tup_ambil("select inisial from log_5masterbarang where kodebarang=?", array($k));
		if (count($brg) == 0) {
			$b['salah'][] = 'Komoditi ' . $k . ' tidak ada di Master Barang.';
		} else {
			$b['tulis'][] = array('insert', 'pmn_4komoditi', array('kodecustomer' => $r['kodecustomer'], 'kodebarang' => $k, 'kodekomoditi' => substr($brg[0]['inisial'], 0, 5)) + tum_jejak());
		}
	}
	return '';
}

/* ---------------------------------------- TRAKSI ---------------------------------------- */
function tum_baris_vhc($r, &$b, &$m)
{
	$b['pt'] = tum_pt($r['kodeorg']);
	$b['kunci'] = trim($r['kodevhc'] . ' ' . $r['nopol']) === '' ? $r['kodeorg'] . ' ' . $r['jenisvhc'] : trim($r['kodevhc'] . ' ' . $r['nopol']);
	if (($r['kodevhc'] !== '' and tum_ganda($b, $m, $r['kodevhc'])) or ($r['nopol'] !== '' and tum_ganda($b, $m, 'nopol' . preg_replace('/\s+/', '', $r['nopol'])))) {
		return '';
	}
	if ($r['kodevhc'] !== '' and tum_ada("select 1 from vhc_5master where kodevhc=?", array($r['kodevhc']))) {
		return tum_sudah('Master Vehicle');
	}
	if ($r['nopol'] !== '') {
		$s = tup_ambil("select kodevhc from vhc_5master where replace(nopol,' ','')=? limit 1", array(preg_replace('/\s+/', '', $r['nopol'])));
		if (count($s) > 0) {
			return 'Nomor polisi sudah ada di kendaraan ' . $s[0]['kodevhc'] . ', dilewati.';
		}
	}
	foreach (array('tahunperolehan' => 'Tahun Perolehan', 'tahunproduksi' => 'Tahun Produksi') as $k => $n) {
		if ($r[$k] !== '' and ($r[$k] < 1980 or $r[$k] > date('Y') + 1)) {
			$b['salah'][] = $n . ' harus 4 angka antara 1980 dan ' . (date('Y') + 1) . '.';
		}
	}
	if (substr($r['kodetraksi'], 0, 4) !== $r['kodeorg']) {
		$b['salah'][] = 'Kode Traksi ' . $r['kodetraksi'] . ' bukan milik unit ' . $r['kodeorg'] . '.';
	}
	if (count($b['salah']) > 0) {
		return '';
	}
	$awal = $r['kodeorg'] . $r['jenisvhc'] . substr($r['tahunperolehan'], -2);
	if ($r['kodevhc'] === '') {
		if (!isset($m['vhc'][$awal])) {
			$m['vhc'][$awal] = (int)substr((string)tup_query("select max(kodevhc) from vhc_5master where kodevhc like ? and length(kodevhc)=?", array($awal . '%', strlen($awal) + 2))->fetchColumn(), -2);
		}
		do {
			$m['vhc'][$awal]++;
			$r['kodevhc'] = $awal . sprintf('%02d', $m['vhc'][$awal]);
		} while (isset($m['file'][$r['kodevhc']]));
		if ($m['vhc'][$awal] > 99) {
			$b['salah'][] = 'Nomor urut kendaraan ' . $awal . ' sudah habis, isi Kode Kendaraan sendiri.';
		}
		$b['ubah']['kodevhc'] = array('Kode Kendaraan', '', $r['kodevhc'] . ' (dibuat sistem)');
		$b['kunci'] = trim($r['kodevhc'] . ' ' . $r['nopol']);
	} else if (!preg_match('/^[A-Z0-9-]+$/', $r['kodevhc'])) {
		$b['salah'][] = 'Kode Kendaraan hanya huruf dan angka tanpa spasi.';
	}
	foreach ($r as $k => $v) {
		if (strpos($k, 'tglakhir') === 0 and $v === '') {
			$r[$k] = '0000-00-00';
		}
	}
	$r['tahunproduksi'] = $r['tahunproduksi'] === '' ? 0 : $r['tahunproduksi'];
	$r['beratkosong'] = $r['beratkosong'] === '' ? 0 : $r['beratkosong'];
	$r['kepemilikan'] = $r['kepemilikan'] === '' ? 1 : $r['kepemilikan'];
	$kel = tup_query("select kelompokvhc from vhc_5jenisvhc where jenisvhc=?", array($r['jenisvhc']))->fetchColumn();
	$b['tulis'][] = array('insert', 'vhc_5master', $r + array('kelompokvhc' => $kel, 'status' => 1) + tum_jejak('createdby', 'createdtime'));
	return '';
}

function tum_baris_opr($r, &$b, &$m)
{
	$k = tum_karyawan($r['nik'], $b, 'NIK Karyawan');
	if ($k === null) {
		return '';
	}
	$b['kunci'] = $r['vhc'] . ' ' . tup_utf($k['namakaryawan']) . ' (' . $r['nik'] . ')';
	if (!tum_ada("select 1 from vhc_5master where kodevhc=?", array($r['vhc']))) {
		$b['salah'][] = 'Kode Kendaraan ' . $r['vhc'] . ' tidak terdaftar.';
	}
	if (tum_keluar($k)) {
		$b['salah'][] = 'Karyawan sudah keluar.';
	}
	if ($b['pt'] == 'PPP' and $k['kodejabatan'] != '51' and !tum_ada("select 1 from organisasi where kodeorganisasi=? and tipe='TRAKSI'", array((string)$k['subbagian']))) {
		$b['salah'][] = 'Operator PPP harus karyawan divisi traksi atau wakar alat berat.';
	}
	if (tum_ganda($b, $m, $r['nik'] . '|' . $r['vhc'])) {
		return '';
	}
	if (tum_ada("select 1 from vhc_5operator where karyawanid=? and vhc=?", array($k['karyawanid'], $r['vhc']))) {
		return tum_sudah('Operator');
	}
	$b['tulis'][] = array('insert', 'vhc_5operator', array('karyawanid' => $k['karyawanid'], 'nama' => substr(tup_utf($k['namakaryawan']), 0, 45), 'vhc' => $r['vhc'], 'jabatan' => $r['jabatan'], 'aktif' => 1) + tum_jejak());
	return '';
}

function tum_baris_kgt($r, &$b, &$m)
{
	$b['kunci'] = $r['kodekegiatan'] . ' ' . $r['namakegiatan'];
	if (!preg_match('/^\d{9}$/', $r['kodekegiatan'])) {
		$b['salah'][] = 'Kode Kegiatan harus 9 angka.';
	}
	if (in_array(substr($r['noakun'], 0, 3), array('128', '126', '621', '611'), true) and $r['setupkegiatan'] === '') {
		$b['salah'][] = 'Kegiatan Kebun wajib diisi untuk akun ini.';
	}
	if (tum_ganda($b, $m, $r['kodekegiatan'])) {
		return '';
	}
	if (tum_ada("select 1 from vhc_kegiatan where kodekegiatan=?", array($r['kodekegiatan']))) {
		return tum_sudah('Jenis Kegiatan');
	}
	$r['tipe'] = $r['tipe'] === '' ? 'traksi' : $r['tipe'];
	$b['tulis'][] = array('insert', 'vhc_kegiatan', $r + array('status' => 1) + tum_jejak());
	return '';
}

/* ---------------------------------------- KEBUN ---------------------------------------- */
function tum_baris_kgk($r, &$b, &$m)
{
	$b['kunci'] = $r['kodekegiatan'] . ' ' . $r['namakegiatan'];
	if (!preg_match('/^\d{9}$/', $r['kodekegiatan']) or substr($r['kodekegiatan'], 0, 7) !== $r['noakun']) {
		$b['salah'][] = 'Kode Kegiatan harus 9 angka dan diawali Nomor Akun ' . $r['noakun'] . '.';
	}
	if (tum_ganda($b, $m, $r['kodekegiatan'])) {
		return '';
	}
	if (tum_ada("select 1 from setup_kegiatan where kodekegiatan=?", array($r['kodekegiatan']))) {
		return tum_sudah('Kegiatan');
	}
	$r['premi'] = $r['premi'] === '' ? 0 : $r['premi'];
	$b['tulis'][] = array('insert', 'setup_kegiatan', $r + array('kodeorg' => 'HHO', 'status' => 1));
	return '';
}

function tum_baris_tph($r, &$b, &$m)
{
	$unit = tum_acuan('unit');
	$induk = $r['kodeorg'];
	$b['kunci'] = $induk . ' TPH ' . $r['keterangan'];
	if (!isset($unit[substr($induk, 0, 4)]) or !tum_ada("select 1 from organisasi where tipe='BLOK' and indukblok=?", array($induk))) {
		$b['salah'][] = 'Induk Blok ' . $induk . ' tidak terdaftar di unit yang bisa anda akses.';
		return '';
	}
	$b['pt'] = tum_pt($induk);
	$no = (int)$r['keterangan'];
	if ($no < 1 or $no > 999) {
		$b['salah'][] = 'Nomor TPH harus 1 sampai 999.';
	}
	foreach (array('latitude' => array('Latitude', 90), 'logitude' => array('Longitude', 180)) as $k => $x) {
		$r[$k] = str_replace(',', '.', $r[$k]);
		if ($r[$k] !== '' and (!is_numeric($r[$k]) or abs($r[$k]) > $x[1])) {
			$b['salah'][] = $x[0] . ' harus angka antara -' . $x[1] . ' dan ' . $x[1] . '.';
		}
	}
	if (tum_ganda($b, $m, $induk . '|' . $no)) {
		return '';
	}
	# lebar nomor mengikuti TPH yang sudah ada di unit itu (2 atau 3 angka)
	$u = substr($induk, 0, 4);
	if (!isset($m['lebar'][$u])) {
		$l = (int)tup_query("select length(kode)-length(kodeorg) from kebun_5tph where kodeorg like ? and length(kodeorg)=9 group by 1 order by count(*) desc limit 1", array($u . '%'))->fetchColumn();
		$m['lebar'][$u] = ($l == 2 or $l == 3) ? $l : 3;
	}
	$kode = $induk . str_pad((string)$no, $m['lebar'][$u], '0', STR_PAD_LEFT);
	if (tum_ada("select 1 from kebun_5tph where kodeorg=? and (kode=? or cast(substr(kode,10) as unsigned)=?)", array($induk, $kode, $no))) {
		return tum_sudah('Tabel TPH');
	}
	$b['ubah'][] = array('Kode TPH', '', $kode . ' (dibuat sistem)');
	$b['tulis'][] = array('insert', 'kebun_5tph', array('kode' => $kode, 'kodeorg' => $induk, 'keterangan' => (string)$no, 'latitude' => $r['latitude'], 'logitude' => $r['logitude'], 'luas' => $r['luas'] === '' ? 0 : $r['luas'], 'status' => 'A'));
	return '';
}

function tum_baris_mdr($r, &$b, &$m)
{
	$md = tum_karyawan($r['nikmandor'], $b, 'NIK Mandor');
	$k = tum_karyawan($r['nik'], $b, 'NIK Karyawan');
	if ($md === null or $k === null) {
		return '';
	}
	$b['kunci'] = tup_utf($md['namakaryawan']) . ': ' . tup_utf($k['namakaryawan']) . ' (' . $r['nik'] . ')';
	if ($md['karyawanid'] == $k['karyawanid']) {
		$b['salah'][] = 'Mandor dan karyawan tidak boleh orang yang sama.';
	}
	if ($md['lokasitugas'] != $k['lokasitugas']) {
		$b['salah'][] = 'Mandor di ' . $md['lokasitugas'] . ', karyawan di ' . $k['lokasitugas'] . '.';
	}
	if (tum_keluar($md) or tum_keluar($k)) {
		$b['salah'][] = 'Mandor atau karyawan sudah keluar.';
	}
	if (tum_ada("select 1 from kebun_5mandor where karyawanid=?", array($md['karyawanid']))) {
		$b['salah'][] = 'Mandor ini terdaftar sebagai anggota mandor lain.';
	}
	if (tum_ganda($b, $m, $r['nik'])) {
		return '';
	}
	$ada = tup_ambil("select d.namakaryawan from kebun_5mandor a left join datakaryawan d on d.karyawanid=a.mandorid where a.karyawanid=? limit 1", array($k['karyawanid']));
	if (count($ada) > 0) {
		return 'Sudah menjadi anggota mandor ' . tup_utf($ada[0]['namakaryawan']) . ', dilewati. Perubahan lewat menu Mandor.';
	}
	$id = $md['karyawanid'];
	if (!isset($m['mandor'][$id])) {
		$m['mandor'][$id] = (int)tup_query("select max(nourut) from kebun_5mandor where mandorid=?", array($id))->fetchColumn();
	}
	$m['mandor'][$id]++;
	$b['tulis'][] = array('insert', 'kebun_5mandor', array('mandorid' => $id, 'karyawanid' => $k['karyawanid'], 'statusaktif' => 1, 'nourut' => $m['mandor'][$id], 'updateby' => tur_userid()));
	return '';
}

function tum_baris_dnd($r, &$b, &$m)
{
	$b['kunci'] = $r['kodeorg'] . ' ' . $r['kodedenda'];
	$b['pt'] = tum_pt($r['kodeorg']);
	if (tum_ganda($b, $m, $b['kunci'])) {
		return '';
	}
	if (tum_ada("select 1 from kebun_5dendapanen where kodeorg=? and kodedenda=?", array($r['kodeorg'], $r['kodedenda']))) {
		return tum_sudah('Denda Panen');
	}
	if ($r['deskripsi'] === '') {
		$d = tum_acuan('kodedenda');
		$r['deskripsi'] = $d[$r['kodedenda']];
	}
	$b['tulis'][] = array('insert', 'kebun_5dendapanen', $r);
	return '';
}

function tum_baris_vbkm($r, &$b, &$m)
{
	$k = tum_karyawan($r['nik'], $b, 'NIK Karyawan');
	if ($k === null) {
		return '';
	}
	$b['pt'] = tum_pt($r['kodeorg']);
	$b['kunci'] = $r['kodeorg'] . ' ' . tup_utf($k['namakaryawan']) . ' (' . $r['nik'] . ')';
	if (tum_keluar($k)) {
		$b['salah'][] = 'Karyawan sudah keluar.';
	}
	if (tum_ganda($b, $m, $r['kodeorg'] . '|' . $r['nik'])) {
		return '';
	}
	if (tum_ada("select 1 from kebun_5verifikasibkm where kodeorg=? and karyawanid=?", array($r['kodeorg'], $k['karyawanid']))) {
		return tum_sudah('Verifikator BKM');
	}
	$b['tulis'][] = array('insert', 'kebun_5verifikasibkm', array('kodeorg' => $r['kodeorg'], 'karyawanid' => $k['karyawanid'], 'status' => 1, 'updatetime' => date('Y-m-d H:i:s')) + tum_jejak());
	return '';
}

/* --------------------------------------- KEUANGAN --------------------------------------- */
function tum_baris_akun($r, &$b, &$m)
{
	$no = $r['noakun'];
	$b['kunci'] = $no . ' ' . $r['namaakun'];
	$level = array(1 => 1, 2 => 2, 3 => 3, 5 => 4, 7 => 5);
	if (!preg_match('/^\d+$/', $no) or !isset($level[strlen($no)])) {
		$b['salah'][] = 'Nomor Akun harus 1, 2, 3, 5, atau 7 angka.';
		return '';
	}
	if (tum_ganda($b, $m, $no)) {
		return '';
	}
	if (tum_ada("select 1 from keu_5akun where noakun=?", array($no))) {
		return tum_sudah('Daftar Perkiraan');
	}
	$potong = array(2 => 1, 3 => 2, 5 => 3, 7 => 5);
	if (strlen($no) > 1) {
		$induk = substr($no, 0, $potong[strlen($no)]);
		if (!isset($m['akun'][$induk]) and !tum_ada("select 1 from keu_5akun where noakun=?", array($induk))) {
			$b['salah'][] = 'Akun induk ' . $induk . ' belum ada. Isi di baris sebelumnya.';
		}
	}
	$pemilik = $r['pemilik'] === '' ? 'GLOBAL' : $r['pemilik'];
	$unit = tum_acuan('unit');
	if (!in_array($pemilik, array('GLOBAL', 'HOLDING', 'KANWIL', 'KEBUN', 'PABRIK'), true) and !isset($unit[$pemilik])) {
		$b['salah'][] = 'Pemilik "' . $pemilik . '" harus GLOBAL, HOLDING, KANWIL, KEBUN, PABRIK, atau kode unit.';
	}
	$rinci = strlen($no) == 7;
	if ($r['kasbank'] == '1' and !$rinci) {
		$b['salah'][] = 'Kas / Bank hanya untuk akun 7 angka.';
	}
	if (count($b['salah']) == 0) {
		$m['akun'][$no] = true;
	}
	$b['tulis'][] = array('insert', 'keu_5akun', array('noakun' => $no, 'kodeorg' => 'HHO', 'namaakun' => $r['namaakun'], 'namaakun1' => $r['namaakun1'], 'tipeakun' => $r['tipeakun'], 'kasbank' => $r['kasbank'] === '' ? 0 : $r['kasbank'], 'level' => $level[strlen($no)], 'matauang' => $r['matauang'] === '' ? 'IDR' : $r['matauang'], 'detail' => $rinci ? 1 : 0, 'fieldaktif' => '00000000000', 'pemilik' => $pemilik, 'aktif' => 1) + tum_jejak('createdby', 'createdtime'));
	return '';
}

function tum_baris_rbank($r, &$b, &$m)
{
	$b['kunci'] = $r['pemilik'] . ' ' . $r['rekening'];
	$b['pt'] = tum_pt($r['pemilik']);
	if (tum_ganda($b, $m, $b['kunci'])) {
		return '';
	}
	if (tum_ada("select 1 from keu_5akunbank where noakun=? or replace(replace(replace(rekening,'.',''),'-',''),' ','')=?", array($r['rekening'], preg_replace('/[.\-\s]/', '', $r['rekening'])))) {
		return tum_sudah('Daftar Rek Bank Perusahaan');
	}
	# inisial urut dibentuk seperti di menu: inisial bank + jumlah rekening bank itu + 1
	$bank = $r['namabank'];
	if (!isset($m['bank'][$bank])) {
		$m['bank'][$bank] = array((string)tup_query("select inisial from keu_5daftarbank where kodebank=?", array($bank))->fetchColumn(), (int)tup_query("select count(*) from keu_5akunbank where namabank=?", array($bank))->fetchColumn());
	}
	$m['bank'][$bank][1]++;
	$r['matauang'] = $r['matauang'] === '' ? 'IDR' : $r['matauang'];
	$b['tulis'][] = array('insert', 'keu_5akunbank', $r + array('noakun' => preg_replace('/[.\-\s]/', '', $r['rekening']), 'inisialurut' => $m['bank'][$bank][0] . $m['bank'][$bank][1], 'status' => 1, 'updatetime' => date('Y-m-d H:i:s'), 'updateby' => tur_userid()));
	return '';
}
