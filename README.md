# API FitGym

Backend REST API untuk sistem manajemen gym, membership, dan booking kelas **FitGym** (Tugas UAS Pemrograman Web Tingkat Mahir). Dibuat menggunakan Laravel 13, PHP 8.3+, MySQL, dan Laravel Sanctum.

## Stack & Fitur

- Laravel 13 & PHP 8.3+
- MySQL / MariaDB + Laravel Sanctum (Bearer Token)
- Zona waktu `Asia/Jakarta`
- Autentikasi & pembatasan role (`admin`, `member`), login dibatasi 5x/menit
- CRUD paket membership, voucher diskon (`percent` / `fixed`), dan kelola user (tanpa hapus)
- Checkout dengan perhitungan diskon di server, upload bukti bayar privat (`jpg`/`jpeg`/`png`, maks 3 MB), dan validasi pembayaran oleh admin
- Presensi harian member aktif (maks 1x/hari) dan command otomatis `memberships:expire`
- CRUD kelas gym (gambar maks 2 MB) dan booking kelas dengan batas kuota & batas pembatalan 2 jam sebelum mulai
- Dashboard (termasuk data grafik 6 bulan & 7 hari untuk admin) dan laporan keuangan

## Dokumentasi

- Daftar endpoint & contoh response: [docs/API.md](docs/API.md)
- Desain database & relasi (Mermaid): [docs/ERD.md](docs/ERD.md)
- Catatan deploy ke Railway: [docs/RAILWAY.md](docs/RAILWAY.md)

## Menjalankan di Lokal

Pastikan sudah terpasang PHP 8.3+, Composer, dan MySQL.

```bash
git clone https://github.com/Aoxeonardo/API-FitGym.git
cd API-FitGym
composer install
cp .env.example .env
php artisan key:generate
```

Buka `.env`, sesuaikan koneksi database MySQL dan URL frontend React:

```env
APP_TIMEZONE=Asia/Jakarta
FRONTEND_URL=http://localhost:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=fitgym_api
DB_USERNAME=root
DB_PASSWORD=
```

Buat database `fitgym_api` di MySQL, lalu jalankan migrasi, seeder, symlink storage, dan server lokal:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Untuk menjalankan scheduler harian (`memberships:expire`) secara lokal:

```bash
php artisan schedule:work
```

### Akun Demo (Seeder)

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@gym.com` | `Fitgym123` |
| Member | `member@gym.com` | `password` |
| Member (pending) | `budi@gym.com` | `Santoso123` |
| Member (rejected) | `siti@gym.com` | `Rahma123` |

## Testing

Semua feature test memakai SQLite `:memory:` (lihat `phpunit.xml`):

```bash
php artisan test
.\vendor\bin\pint --test
```

## Deploy

Konfigurasi container untuk deploy sudah tersedia di `Dockerfile`, `railway.toml`, dan `docker/start.sh`. Detail pengisian environment variable di Railway bisa dilihat di [docs/RAILWAY.md](docs/RAILWAY.md).

Hal yang perlu diperhatikan saat deploy ke hosting mana pun:
- Jangan commit file `.env` ke Git.
- Pasang `FRONTEND_URL` sesuai domain aplikasi React agar CORS berjalan normal.
- File upload disimpan di `storage/app/private/proofs` dan `storage/app/public/classes`. Jika memakai container/PaaS seperti Railway, pastikan volume permanen dipasang ke `/var/www/html/storage/app` (atau gunakan object storage S3/R2) supaya file tidak hilang saat redeploy.
- Jalankan `php artisan schedule:run` lewat cron jika ingin `memberships:expire` berjalan otomatis setiap hari.
