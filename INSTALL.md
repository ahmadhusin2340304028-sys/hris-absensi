# Panduan instalasi (Windows + XAMPP)

## Kebutuhan
- PHP 8.2 atau lebih baru dengan ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `xml`, `dom`, `pdo_sqlite` (untuk tes). Cek dengan `php -m`.
  Jika ada yang kurang, buka `php.ini` (lokasinya tampil di `php --ini`), hapus tanda `;` di depan `extension=...` yang bersangkutan, lalu buka terminal baru.
- Composer 2, Node.js LTS (20.19+ atau 22.12+), MySQL/MariaDB (XAMPP) yang sudah menyala.

## Langkah
```
cd hris-absensi

composer install
copy .env.example .env
php artisan key:generate

mysql -u root -e "CREATE DATABASE hris_absensi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```
Buka `.env`, periksa `DB_USERNAME` dan `DB_PASSWORD`, dan atur `APP_TIMEZONE` sesuai lokasi kantor
(`Asia/Jakarta` WIB, `Asia/Makassar` WITA, atau `Asia/Jayapura` WIT). Lalu:
```
php artisan migrate --seed
php artisan db:seed --class=DemoAttendanceSeeder     (opsional: data demo 90 hari, hanya untuk development)

npm install
npm run build

php artisan test
php artisan serve
```
Buka http://127.0.0.1:8000.

## Akun uji (kata sandi `password`)
`admin@hris.test`, `hrd@hris.test`, `manager@hris.test`, `karyawan@hris.test`

## Sebelum mencoba absen
1. Login sebagai HRD, buka **Lokasi absensi**, ubah "Kantor Pusat" (bawaan seeder berada di Jakarta) ke titik Anda dengan tombol "Pakai lokasi saya".
2. Pastikan karyawan yang dites belum punya catatan hari ini. Data demo mengisi sebagian karyawan; hapus dengan:
   `php artisan tinker --execute="App\Models\Attendance::where('attendance_date','>=',today())->delete();"`
3. GPS dan kamera hanya jalan di `localhost`/`127.0.0.1` atau lewat **HTTPS**. Untuk uji dari HP, pakai tunnel HTTPS (mis. ngrok atau Cloudflare Tunnel).

## Perintah harian
| Perintah | Fungsi |
|---|---|
| `npm run dev` | Server Vite dengan hot reload (terminal terpisah dari `php artisan serve`) |
| `php artisan schedule:work` | Menjalankan alpha otomatis dan pembersihan selfie saat development |
| `php artisan test` | Seluruh tes otomatis |

## Masalah umum
| Gejala | Penyebab dan solusi |
|---|---|
| "Vite manifest not found" | Jalankan `npm run build` (atau `npm run dev`). |
| `composer install` menolak paket (ext-gd / ext-zip) | Aktifkan ekstensi di `php.ini` (lihat Kebutuhan). |
| Tes gagal dengan "could not find driver" | Aktifkan `pdo_sqlite` di `php.ini` (tes memakai SQLite di memori). |
| Waktu terlambat/hari kerja tidak sesuai | Periksa `APP_TIMEZONE` di `.env`, lalu `php artisan config:clear`. |
| Fitur terblokir di browser (peta/skrip) | Ubah sementara `SECURITY_CSP=report-only` di `.env`, lihat konsol browser. |

Panduan produksi: `docs/DEPLOY.md`. Daftar uji manual: `docs/PENGUJIAN_MANUAL.md`. Ringkasan proyek: `README.md`.
