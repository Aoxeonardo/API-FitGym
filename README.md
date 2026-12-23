# FitGym REST API — Back End (Laravel 13)

REST API untuk sistem manajemen gym dan membership **FitGym** (versi UAS), dibangun dengan Laravel 13, PHP 8.3+, MySQL, dan Laravel Sanctum (Bearer Token).

## Fitur Utama
* **Autentikasi & Otorisasi**: Register (otomatis `member`), Login dengan throttle (5x/menit), Logout (revoke token), `/me`, middleware `role` (`admin`/`member`), serta pemblokiran akun nonaktif (`is_active = false`).
* **Master Data Admin**: CRUD paket membership, CRUD voucher diskon (`percent`/`fixed`), dan kelola akun user tanpa hapus (`DELETE` dinonaktifkan; admin tidak bisa menonaktifkan/menurunkan role sendiri).
* **Checkout & Validasi Pembayaran**: Perhitungan harga & diskon di server, upload bukti bayar **JPG/JPEG/PNG (maks. 3 MB)** di disk privat, akses bukti bayar terotorisasi (`GET /api/payments/{id}/proof`), dan validasi approve/reject dengan `DB::transaction` + `lockForUpdate()`.
* **Membership & Presensi**: Perhitungan `end_date = start_date + duration_days - 1`, perpanjangan menyambung (`upcoming` / `running` / `ended`), command harian `memberships:expire`, serta check-in maksimal 1x/hari hanya untuk membership fase `running`.
* **Kelas Gym & Booking**: CRUD kelas dengan gambar publik (`jpg/jpeg/png/webp` maks. 2 MB), booking bertransaksi (`lockForUpdate()`), cek membership aktif pada tanggal kelas, pembatalan maks. 2 jam sebelum kelas mulai, pemblokiran booking ulang setelah cancel pada sesi yang sama, dan penandaan hadir oleh Admin.
* **Dashboard & Laporan**: Statistik + grafik pendapatan 6 bulan dan kunjungan 7 hari (Admin), ringkasan member (Member), serta laporan keuangan terfilter tanggal & paket.

## Dokumentasi Lengkap
* Kontrak & Contoh Response API: [docs/API.md](docs/API.md)
* Diagram ERD (Mermaid) & Aturan Data: [docs/ERD.md](docs/ERD.md)
* Panduan Deploy ke Railway (Trial 30 Hari): [docs/RAILWAY.md](docs/RAILWAY.md)

---

## Setup Lokal

### Prasyarat
* PHP `8.3+` (ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`)
* Composer `2.x`
* MySQL `8.0+` / MariaDB

### Langkah Instalasi
```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Sesuaikan konfigurasi `.env`:
```env
APP_NAME=FitGym
APP_LOCALE=id
APP_TIMEZONE=Asia/Jakarta
FRONTEND_URL=http://localhost:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=fitgym_api
DB_USERNAME=root
DB_PASSWORD=
```

Buat database `fitgym_api` di MySQL, lalu jalankan migrasi, seeder, dan storage symlink:
```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Untuk menjalankan scheduler harian (`memberships:expire`) saat development:
```bash
php artisan schedule:work
```

### Akun Demo Seeder
| Role | Email | Password |
|---|---|---|
| Admin | `admin@gym.com` | `Fitgym123` |
| Member | `member@gym.com` | `password` |
| Member (pending payment) | `budi@gym.com` | `Santoso123` |
| Member (rejected payment) | `siti@gym.com` | `Rahma123` |

---

## Pengujian & Kualitas Kode

Pengujian berjalan terisolasi menggunakan SQLite `:memory:` (konfigurasi di `phpunit.xml`):
```bash
php artisan test
.\vendor\bin\pint --test
```

Cakupan test:
* `StageOneSchemaAndSeedTest`: skema 8 tabel + token, seeder, rumus `end_date`, fase membership, dan command `memberships:expire`.
* `AuthAndRoleApiTest`: registrasi, login, akun nonaktif + token hangus, rate limit login `429`, logout, middleware `role`, dan format JSON `401/403/404/422`.
* `PlanVoucherUserApiTest`: CRUD paket/voucher/user, proteksi hapus relasi `409`, pembatasan self-deactivate/demote, dan cek voucher.
* `PaymentAndApprovalApiTest`: upload bukti `jpg/jpeg/png` ke disk privat, otorisasi bukti bayar, locking approve + kuota voucher, stacking membership, dan reject wajib alasan.
* `AttendanceDashboardReportApiTest`: aturan check-in 1x/hari untuk `running` membership, member aktif, dashboard Admin (chart 6 bulan & 7 hari) & Member, serta laporan keuangan.
* `GymClassAndBookingApiTest`: CRUD kelas + gambar publik, proteksi hapus kelas berpeserta, booking kuota penuh, cek membership di tanggal kelas, batas batal 2 jam, blokir re-booking setelah cancel, dan tandai hadir.
* `SecurityAndCorsApiTest`: pengujian `401` dan `403` lintas role serta verifikasi header CORS terhadap `FRONTEND_URL`.

---

## Panduan Deploy Produksi

> [!IMPORTANT]
> **Peringatan Penyimpanan File Upload**:
> Bukti pembayaran (`storage/app/private/proofs`) dan gambar kelas (`storage/app/public/classes`) disimpan di filesystem lokal server secara default. **Jika deploy ke platform dengan disk ephemeral (seperti container/serverless tanpa volume permanen, mis. Railway tanpa volume, Heroku, atau Render Free), semua file upload akan hilang saat restart atau redeploy.**
> Untuk produksi, wajib gunakan **persistent volume** yang di-mount ke `storage/app`, atau ganti driver disk ke **Object Storage (S3 / Cloudflare R2 / MinIO)** melalui konfigurasi `FILESYSTEM_DISK` di `.env`.

### Checklist Deploy Server (VPS / PaaS dengan Persistent Storage)
1. **Pastikan file rahasia tidak masuk Git**: `.env` sudah masuk di `.gitignore`. Atur environment variable langsung di server (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api-domainmu.com`, `FRONTEND_URL=https://frontend-domainmu.com`).
2. **Install dependensi produksi & optimasi**:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate --force   # jika belum ada APP_KEY di env server
   php artisan migrate --force
   php artisan storage:link
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
   *(Opsional untuk data awal demo: `php artisan db:seed --force`)*
3. **Jadwalkan Cron Laravel** agar `memberships:expire` berjalan otomatis setiap hari pada pukul 00:00 WIB:
   ```cron
   * * * * * cd /path/ke/backend && php artisan schedule:run >> /dev/null 2>&1
   ```
4. **Konfigurasi Web Server & CORS**:
   * Arahkan document root Nginx/Apache ke folder `backend/public`.
   * Pastikan `FRONTEND_URL` di `.env` persis sesuai domain SPA React (termasuk skema `https://` dan tanpa trailing slash) agar request browser + pengambilan gambar bukti bayar via Axios (`blob`) tidak diblokir CORS.
   * Pastikan permission tulis diberikan ke folder `storage/` dan `bootstrap/cache/`.
