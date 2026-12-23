# Panduan Deploy Back End ke Railway (Trial 30 Hari)

File konfigurasi Railway sudah disiapkan di dalam folder `backend/`:
* [Dockerfile](../Dockerfile) — Image produksi PHP 8.3 FPM + Nginx + ekstensi (`gd`, `pdo_mysql`, `mbstring`, `bcmath`, `zip`, `opcache`) + batas upload 10 MB.
* [railway.toml](../railway.toml) — Memakai `Dockerfile` dengan healthcheck `/up`.
* [.dockerignore](../.dockerignore) — Menghindari `.env`, `vendor`, dan symlink lokal ikut terbawa ke build container.
* [docker/start.sh](../docker/start.sh) — Otomatis membuat direktori storage pada Volume, `storage:link`, `config:cache`, `route:cache`, `migrate --force` (dengan retry saat MySQL baru bangun), dan optional `db:seed-if-empty`.

---

## Langkah Deploy di Railway

### 1. Push ke GitHub
Pastikan file `.env` tidak masuk GitHub (`.env` sudah ada di `.gitignore`).
Jika repo GitHub berisi folder `legacy/` dan `backend/` di root, ingat untuk mengatur **Root Directory** ke `backend` pada langkah ke-3.

### 2. Buat Project & Database MySQL di Railway
1. Login ke [Railway](https://railway.com) dengan akun GitHub (akun baru otomatis mendapat **30-Day Trial** gratis $5 tanpa kartu kredit).
2. Klik **New Project** → **Deploy from GitHub repo** → pilih repository `API-FitGym`.
3. Di project yang sama, klik **+ Create** → **Database** → **Add MySQL**.

### 3. Atur Service Back End Laravel
Masuk ke service Laravel kamu:
1. **Settings → Source → Root Directory**: isi `/backend` (atau `backend`) jika repo GitHub-mu membungkus folder `legacy/` dan `backend/`. *(Jika isi repo GitHub-mu langsung isi folder `backend/`, biarkan kosong).*
2. **Settings → Networking → Public Networking**: klik **Generate Domain** (contoh hasil: `https://api-fitgym-production.up.railway.app`).

### 4. Pasang Persistent Volume (WAJIB agar File Upload Tidak Hilang)
1. Di service Laravel, buka tab **Settings** (atau klik kanan service di canvas) → **Add Volume**.
2. Isi **Mount Path** persis dengan:
   ```text
   /var/www/html/storage/app
   ```
   Volume ini menjaga bukti transfer (`private/proofs`) dan gambar kelas (`public/classes`) tetap aman saat container tidur, restart, atau redeploy.

### 5. Generate `APP_KEY` & Isi Environment Variables
Generate `APP_KEY` baru dari terminal lokal:
```bash
cd backend
php artisan key:generate --show
```
Salin hasilnya (berawalan `base64:...`), lalu masuk ke tab **Variables** service Laravel di Railway dan tambahkan:

```env
APP_NAME=FitGym
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:TEMPEL_HASIL_KEY_GENERATE_DI_SINI
APP_URL=https://DOMAIN-RAILWAY-KAMU.up.railway.app
APP_LOCALE=id
APP_FALLBACK_LOCALE=en
APP_TIMEZONE=Asia/Jakarta

FRONTEND_URL=https://DOMAIN-FRONTEND-REACT-KAMU.vercel.app

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
LOG_CHANNEL=stderr

AUTO_SEED=true
```

> [!TIP]
> Pastikan nilai `FRONTEND_URL` persis dengan domain deploy Front End React (misal `https://fitgym.vercel.app`, tanpa tanda `/` di akhir). Jika ada lebih dari satu origin (misalnya saat tes lokal juga), pisahkan dengan koma: `https://fitgym.vercel.app,http://localhost:5173`.

> [!NOTE]
> `AUTO_SEED=true` hanya mengisi akun demo & data awal **sekali saja** ketika tabel `users` masih kosong (`php artisan db:seed-if-empty`). Setelah deploy pertama sukses, boleh diubah ke `false` atau dibiarkan `true` (tetap aman).

### 6. Aktifkan *App Sleeping* agar Saldo $5 Awet 30 Hari
Di **Settings** service **Laravel** dan service **MySQL**:
* Aktifkan **Serverless / App Sleeping** (Enable App Sleeping).
* Saat tidak ada traffic selama beberapa menit, container otomatis tidur (tidak memakan kredit $5) dan bangun otomatis ketika ada request baru.

### 7. Verifikasi Setelah Deploy Sukses
1. Buka `https://DOMAIN-RAILWAY-KAMU.up.railway.app/up` → harus tampil status HTTP `200`.
2. Tes `POST https://DOMAIN-RAILWAY-KAMU.up.railway.app/api/login` dengan akun demo (`admin@gym.com` / `Fitgym123` atau `member@gym.com` / `password`).
3. Di project Front End React, isi `.env` dengan:
   ```env
   VITE_API_URL=https://DOMAIN-RAILWAY-KAMU.up.railway.app/api
   ```
   *(Sesuaikan dengan apakah baseURL Axios memakai suffix `/api` atau tidak).*

### 8. Catatan Cron `memberships:expire` & Pasca-30 Hari
* **Expired membership harian**: Jika ingin `memberships:expire` jalan otomatis setiap malam, kamu bisa menambah **Cron Schedule** di Railway (`0 17 * * *` UTC = 00:00 WIB) dengan command `php artisan memberships:expire`, atau menjalankan manual saat demo lewat Railway CLI (`railway run php artisan memberships:expire`).
* **Setelah Trial 30 hari selesai**: Akun turun ke **Free Plan** yang batasnya **1 volume per project**. Jika proyek ingin tetap live gratis jangka panjang setelah UAS, pindahkan MySQL ke database eksternal gratis seperti **TiDB Cloud Serverless** sehingga 1 volume Railway cukup untuk `/var/www/html/storage/app` saja.
