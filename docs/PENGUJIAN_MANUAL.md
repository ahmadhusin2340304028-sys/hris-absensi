# Daftar pengujian manual

Tes otomatis (`php artisan test`) mencakup logika, validasi, hak akses, dan alur menyeluruh.
Daftar ini untuk hal yang **tidak bisa** diotomatisasi: kamera, GPS, tampilan, dan perilaku browser.

**Persiapan:** `php artisan migrate:fresh --seed`, `php artisan db:seed --class=DemoAttendanceSeeder`, `npm run build`,
lalu `php artisan serve`. Akun uji (kata sandi `password`): `admin@`, `hrd@`, `manager@`, `karyawan@` + `hris.test`.
Untuk GPS dan kamera di HP, buka lewat **HTTPS** (mis. tunnel) atau `localhost`.

Tandai setiap baris: Lulus / Gagal (catat versi browser dan perangkat).

## 1. Login dan sesi
- [ ] Kata sandi salah menampilkan pesan; setelah 5 kali salah muncul pesan "terlalu banyak percobaan" dengan hitung mundur.
- [ ] Centang "Ingat saya", tutup browser, buka lagi: masih masuk.
- [ ] Nonaktifkan akun yang sedang login dari akun HRD: klik berikutnya di jendela akun itu mengarah ke login dengan pesan akun dinonaktifkan.
- [ ] Setelah Keluar, tombol Back browser tidak menampilkan isi halaman yang dilindungi.

## 2. Absensi (perangkat nyata)
Ubah lokasi "Kantor Pusat" ke titik Anda lewat **Lokasi absensi** (tombol "Pakai lokasi saya").
- [ ] Izin lokasi ditolak: muncul pesan jelas dan tombol absen tetap nonaktif.
- [ ] Di dalam radius: status hijau "Di dalam radius", jarak tampil, tombol aktif setelah selfie diambil.
- [ ] Di luar radius (pindah > radius atau perkecil radius jadi 20 m): status merah dan tombol nonaktif.
- [ ] Kamera depan terbuka, "Ambil foto" menampilkan pratinjau, "Foto ulang" membuka kamera lagi.
- [ ] Izin kamera ditolak: muncul pilihan "Pilih foto dari perangkat" dan tetap bisa absen.
- [ ] Check-in lalu check-out berhasil; foto bisa dilihat dari Riwayat kehadiran; durasi dan lembur sesuai.
- [ ] Tekan Check-in dua kali cepat (atau dari dua tab): hanya satu catatan.
- [ ] Android Chrome dan iPhone Safari: GPS dan kamera berfungsi, tata letak tidak terpotong.

## 3. Cuti, izin, sakit
- [ ] Kotak "hari kerja" di form berubah saat tanggal diganti dan mengabaikan akhir pekan dan hari libur.
- [ ] Sakit 2 hari tanpa lampiran ditolak; dengan PDF diterima; file `.exe` yang diganti nama jadi `.pdf` ditolak.
- [ ] Atasan menerima notifikasi (lonceng), menyetujui; pemohon menerima hasilnya dan catatan penyetuju.
- [ ] Tolak tanpa alasan ditolak; dengan alasan tersimpan dan terlihat oleh pemohon.
- [ ] Setelah cuti disetujui untuk hari ini/besok, tombol absen karyawan itu terblokir dengan pesan cuti.
- [ ] HRD mencabut cuti yang disetujui: absen kembali tersedia.

## 4. Data master
- [ ] Departemen, Jabatan, Shift, Jadwal kerja, Hari libur, Lokasi: tambah, ubah, hapus lewat modal; error validasi tampil di bawah kolom; tabel ter-refresh tanpa reload.
- [ ] Item yang masih dipakai tidak bisa dihapus (tombol nonaktif atau pesan penolakan).
- [ ] Karyawan: foto tampil pratinjau; ganti foto menghapus yang lama; NIK salah ditolak.
- [ ] Penugasan shift: tanggal mulai sama untuk target yang sama ditolak; penugasan lebih baru menimpa yang lama.

## 5. Dashboard dan laporan
- [ ] Angka dashboard cocok dengan Rekap tim hari yang sama.
- [ ] Grafik berganti 14 hari / 6 bulan tanpa reload.
- [ ] Laporan: filter tanggal, departemen, karyawan; Excel terbuka di Excel/LibreOffice dengan kolom rapi; PDF terbaca (landscape untuk laporan lebar).
- [ ] Laporan lebih dari 1.500 baris: PDF ditolak dengan saran memakai Excel; Excel tetap berhasil.

## 6. Tampilan dan aksesibilitas
- [ ] Lebar 360 px, 768 px, dan 1280 px: sidebar berubah jadi menu geser di bawah 992 px; tabel bisa digeser horizontal; tidak ada scroll horizontal pada halaman.
- [ ] Navigasi hanya dengan keyboard (Tab/Enter/Esc): menu, modal, dropdown, dan konfirmasi hapus dapat dioperasikan; fokus terlihat.
- [ ] Pembaca layar membacakan label formulir dan pesan error; zoom 200% tetap terbaca.
- [ ] Kontras teks pada tombol dan lencana status terbaca di layar terang.

## 7. Hak akses (spot check dengan URL langsung)
- [ ] Karyawan membuka `/karyawan`, `/laporan`, `/persetujuan`: 403.
- [ ] Manager membuka karyawan di luar timnya (`/karyawan/{id}`): 403.
- [ ] Karyawan membuka foto selfie atau lampiran milik orang lain lewat URL: 403.
