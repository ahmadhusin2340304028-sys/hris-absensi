# Panduan deploy dan hardening produksi

## 1. Persiapan server
- PHP 8.2+ dengan ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `xml`, `dom`, `intl` (disarankan), `exif` (disarankan, untuk orientasi foto).
- MySQL 8 / MariaDB 10.6+, Node.js LTS (hanya untuk build), Composer 2.
- Web server mengarah ke folder `public/`. Folder `storage/` dan `bootstrap/cache/` harus dapat ditulis oleh user web server.
- **Wajib HTTPS.** Browser memblokir GPS dan kamera tanpa HTTPS (kecuali `localhost`).

## 2. Instalasi
```
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --force
php artisan db:seed --force        # hanya pada instalasi pertama (buat akun awal, lalu GANTI kata sandinya)
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
```
Jangan menjalankan `DemoAttendanceSeeder` di produksi, dan hapus/ubah akun `*@hris.test` hasil seeder awal.

## 3. `.env` produksi
```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://absensi.contoh.co.id
APP_LOCALE=id
DB_*=...                      # gunakan user database khusus dengan hak minimum (bukan root)
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SESSION_LIFETIME=120
CACHE_STORE=file              # atau redis jika tersedia
SECURITY_CSP=enforce          # report-only jika perlu diagnosis, lihat konsol browser
SELFIE_RETENTION_DAYS=365     # 0 = simpan selamanya
```
Atur zona waktu di `config/app.php` (`Asia/Jakarta`, `Asia/Makassar`, atau `Asia/Jayapura`). Penentuan terlambat memakai jam server.

## 4. Penjadwalan
Tambahkan satu entri cron (menjalankan alpha otomatis dan pembersihan foto):
```
* * * * * cd /path/ke/proyek && php artisan schedule:run >> /dev/null 2>&1
```

## 5. Di belakang reverse proxy / load balancer
Jika HTTPS diakhiri di proxy (Nginx, Cloudflare, tunnel), tambahkan di `bootstrap/app.php` pada `withMiddleware`:
```php
$middleware->trustProxies(at: ['IP_PROXY_ANDA']);   // jangan memakai '*' kecuali jaringan benar-benar tertutup
```
agar `isSecure()`, IP klien (pembatasan laju), dan HSTS benar.

## 6. Pencadangan dan data pribadi
- Cadangkan database **dan** folder `storage/app/private` (foto profil, selfie, lampiran) secara terjadwal, dan uji pemulihannya.
- Foto selfie dan NIK adalah data pribadi. Batasi akses server, enkripsi cadangan, dan sesuaikan `SELFIE_RETENTION_DAYS` dengan kebijakan perusahaan.
- Pantau `storage/logs/laravel.log`. Peringatan "Lazy loading terdeteksi" hanya muncul di non-produksi dan menandakan query N+1.

## 7. Daftar periksa rilis
- [ ] `php artisan test` hijau pada kode yang akan dirilis.
- [ ] `APP_DEBUG=false`, HTTPS aktif, cookie `secure`.
- [ ] Akun awal sudah diganti kata sandinya; akun uji dihapus.
- [ ] Cron scheduler berjalan; cadangan terjadwal.
- [ ] Uji manual (docs/PENGUJIAN_MANUAL.md) bagian absensi di perangkat nyata melalui HTTPS.
