# Dokumentasi REST API — FitGym UAS

* **Base URL Lokal**: `http://127.0.0.1:8000/api`
* **Autentikasi**: Laravel Sanctum Bearer Token (`Authorization: Bearer <token>`)
* **Header Standar**: `Accept: application/json`
* **Zona Waktu**: `Asia/Jakarta` (WIB)

---

## Format Standar Response

### 1. Sukses (`200`, `201`)
```json
{
  "message": "Pesan ringkas berbahasa Indonesia.",
  "data": {},
  "meta": null
}
```
Untuk endpoint daftar terpaginasi, `meta` berisi informasi pagination dan sorting aktif:
```json
{
  "message": "Daftar paket membership berhasil diambil.",
  "data": [],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 10,
    "total": 4,
    "from": 1,
    "to": 4,
    "sort": "created_at",
    "dir": "desc"
  }
}
```

### 2. Error Validasi (`422`)
```json
{
  "message": "Email wajib diisi.",
  "errors": {
    "email": ["Email wajib diisi."]
  }
}
```

### 3. Error Umum (`401`, `403`, `404`, `405`, `409`, `429`)
```json
{
  "message": "Penjelasan error berbahasa Indonesia.",
  "data": null,
  "meta": null
}
```

### 4. Parameter Daftar Umum (`BE-13`)
Semua endpoint daftar (`index`) mendukung:
* `q`: kata kunci pencarian
* `sort`: nama kolom yang di-whitelist pada masing-masing endpoint
* `dir`: `asc` atau `desc`
* `page`: nomor halaman (default `1`)
* `per_page`: jumlah item per halaman (maksimal `100`)

---

## A. Endpoint Publik

### 1. Registrasi Member Baru
* **Method & URL**: `POST /api/register`
* **Fungsi**: Mendaftarkan akun baru. Role selalu diset `member` dan `is_active = true` di server.
* **Auth**: Tidak diperlukan (Publik).
* **Body JSON**:
  * `name` (`string`, wajib, maks `255`)
  * `email` (`string`, wajib, email unik)
  * `phone` (`string`, opsional, maks `20`)
  * `password` (`string`, wajib, min `8`, dikonfirmasi lewat `password_confirmation`)
* **Contoh Response (`201`)**:
```json
{
  "message": "Registrasi berhasil.",
  "data": {
    "token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
    "token_type": "Bearer",
    "user": {
      "id": 5,
      "name": "Andi Wijaya",
      "email": "andi@gym.com",
      "phone": "081234567899",
      "role": "member",
      "is_active": true,
      "active_membership": null,
      "created_at": "2026-12-23T10:00:00+07:00",
      "updated_at": "2026-12-23T10:00:00+07:00"
    }
  },
  "meta": null
}
```

### 2. Login
* **Method & URL**: `POST /api/login`
* **Fungsi**: Mengautentikasi user aktif dan menerbitkan Bearer token. Dibatasi **5 percobaan per menit** per kombinasi `email + IP` (`429` jika melebihi).
* **Auth**: Tidak diperlukan (Publik).
* **Body JSON**:
  * `email` (`string`, wajib, format email)
  * `password` (`string`, wajib)
* **Contoh Response (`200`)**:
```json
{
  "message": "Login berhasil.",
  "data": {
    "token": "2|yyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyy",
    "token_type": "Bearer",
    "user": {
      "id": 2,
      "name": "Member Setia",
      "email": "member@gym.com",
      "phone": "081234567891",
      "role": "member",
      "is_active": true,
      "active_membership": {
        "id": 1,
        "user_id": 2,
        "plan_id": 3,
        "payment_id": 1,
        "start_date": "2026-12-13",
        "end_date": "2027-03-12",
        "status": "active",
        "phase": "running",
        "plan": {
          "id": 3,
          "name": "Paket 3 Bulan Pro",
          "duration_days": 90,
          "price": 400000
        },
        "created_at": "2026-12-23T09:40:00+07:00"
      },
      "created_at": "2026-12-23T09:40:00+07:00",
      "updated_at": "2026-12-23T09:40:00+07:00"
    }
  },
  "meta": null
}
```
* **Catatan Error**: Kredensial salah mengembalikan `422`; akun nonaktif (`is_active = false`) ditolak dengan `403`.

---

## B. Endpoint Semua User Login (`auth:sanctum` + akun aktif)

### 3. Logout
* **Method & URL**: `POST /api/logout`
* **Fungsi**: Menghapus token Bearer yang sedang dipakai agar tidak berlaku lagi.
* **Auth**: Bearer Token (Admin / Member).
* **Parameter**: Tidak ada.
* **Contoh Response (`200`)**:
```json
{
  "message": "Logout berhasil.",
  "data": null,
  "meta": null
}
```

### 4. Profil Pengguna Saat Ini
* **Method & URL**: `GET /api/me`
* **Fungsi**: Mengambil profil user yang sedang login beserta `active_membership` (fase `running`). Dipakai untuk memulihkan sesi SPA.
* **Auth**: Bearer Token (Admin / Member).
* **Parameter**: Tidak ada.
* **Contoh Response (`200`)**:
```json
{
  "message": "Profil pengguna berhasil diambil.",
  "data": {
    "id": 2,
    "name": "Member Setia",
    "email": "member@gym.com",
    "phone": "081234567891",
    "role": "member",
    "is_active": true,
    "active_membership": null,
    "created_at": "2026-12-23T09:40:00+07:00",
    "updated_at": "2026-12-23T09:40:00+07:00"
  },
  "meta": null
}
```

### 5. Dashboard (Sesuai Role)
* **Method & URL**: `GET /api/dashboard`
* **Fungsi**: Mengembalikan ringkasan dashboard sesuai role.
  * **Admin**: statistik ringkasan, 5 presensi hari ini, 5 pembayaran pending, grafik pendapatan 6 bulan terakhir (`revenue_chart`), grafik kunjungan 7 hari terakhir (`visits_chart`).
  * **Member**: statistik kunjungan, `active_membership`, 5 kunjungan terakhir (`recent_attendances`), `pending_payment` / `pending_payments`, dan maksimal 5 `upcoming_bookings`.
* **Auth**: Bearer Token (Admin / Member).
* **Parameter**: Tidak ada.
* **Contoh Response Admin (`200`)**:
```json
{
  "message": "Data dashboard admin berhasil diambil.",
  "data": {
    "role": "admin",
    "stats": {
      "active_members": 1,
      "members": 3,
      "visits_today": 1,
      "transactions_month": 320000,
      "pending_payments_count": 1
    },
    "today_attendances": [],
    "pending_payments": [],
    "revenue_chart": [
      { "month": "2026-07", "label": "Jul 2026", "total": 0, "transactions": 0 },
      { "month": "2026-12", "label": "Des 2026", "total": 320000, "transactions": 1 }
    ],
    "visits_chart": [
      { "date": "2026-12-22", "label": "22 Des", "total": 0 },
      { "date": "2026-12-23", "label": "23 Des", "total": 1 }
    ]
  },
  "meta": null
}
```
* **Contoh Response Member (`200`)**:
```json
{
  "message": "Data dashboard member berhasil diambil.",
  "data": {
    "role": "member",
    "stats": {
      "visits": 3,
      "pending_payments_count": 0,
      "upcoming_bookings_count": 1
    },
    "active_membership": {},
    "recent_attendances": [],
    "pending_payment": null,
    "pending_payments": [],
    "upcoming_bookings": []
  },
  "meta": null
}
```

### 6. Unduh / Pratinjau Bukti Pembayaran Privat
* **Method & URL**: `GET /api/payments/{payment}/proof`
* **Fungsi**: Mengambil file gambar bukti pembayaran dari disk privat (`storage/app/private`).
* **Auth**: Bearer Token (**Admin** atau **Member pemilik pembayaran**; selain itu ditolak `403`).
* **Parameter Path**: `payment` (ID pembayaran).
* **Contoh Response (`200`)**: Stream file gambar biner dengan header `Content-Type: image/jpeg` atau `image/png`.

---

## C. Endpoint Member (`role:member`)

### 7. Daftar Paket Membership Aktif
* **Method & URL**: `GET /api/plans`
* **Fungsi**: Melihat katalog paket yang `is_active = true`.
* **Auth**: Bearer Token (`member`).
* **Query**: `q`, `sort` (`name`, `duration_days`, `price`, `created_at`; default `price`), `dir` (`asc`/`desc`; default `asc`), `page`, `per_page`.
* **Contoh Response (`200`)**:
```json
{
  "message": "Daftar paket membership aktif berhasil diambil.",
  "data": [
    {
      "id": 1,
      "name": "Paket Harian",
      "duration_days": 1,
      "price": 25000,
      "description": "Akses 1 hari ke seluruh fasilitas gym.",
      "is_active": true,
      "created_at": "2026-12-23T09:40:00+07:00",
      "updated_at": "2026-12-23T09:40:00+07:00"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 10,
    "total": 4,
    "from": 1,
    "to": 4,
    "sort": "price",
    "dir": "asc"
  }
}
```

### 8. Detail Paket Membership Aktif
* **Method & URL**: `GET /api/plans/{plan}`
* **Fungsi**: Mengambil detail satu paket aktif (`404` jika nonaktif).
* **Auth**: Bearer Token (`member`).
* **Parameter Path**: `plan` (ID paket).
* **Contoh Response (`200`)**:
```json
{
  "message": "Detail paket membership berhasil diambil.",
  "data": {
    "id": 2,
    "name": "Paket Bulanan Basic",
    "duration_days": 30,
    "price": 150000,
    "description": "Akses tak terbatas selama 30 hari.",
    "is_active": true,
    "created_at": "2026-12-23T09:40:00+07:00",
    "updated_at": "2026-12-23T09:40:00+07:00"
  },
  "meta": null
}
```

### 9. Cek Kode Voucher
* **Method & URL**: `POST /api/vouchers/check`
* **Fungsi**: Memvalidasi kode voucher terhadap paket terpilih dan menghitung pratinjau diskon + total.
* **Auth**: Bearer Token (`member`).
* **Body JSON**: `code` (`string`, wajib), `plan_id` (`integer`, wajib).
* **Contoh Response (`200`)**:
```json
{
  "message": "Voucher berhasil diterapkan!",
  "data": {
    "valid": true,
    "code": "HEMATFIT",
    "type": "percent",
    "value": 20,
    "amount": 150000,
    "discount": 30000,
    "total": 120000,
    "voucher": {
      "id": 1,
      "code": "HEMATFIT",
      "type": "percent",
      "value": 20,
      "quota": 50,
      "used_count": 1,
      "remaining_quota": 49,
      "valid_from": "2026-12-16",
      "valid_until": "2027-01-22",
      "is_active": true,
      "is_valid": true
    }
  },
  "meta": null
}
```

### 10. Riwayat Pembayaran Member
* **Method & URL**: `GET /api/my/payments`
* **Fungsi**: Melihat daftar pembayaran milik member yang sedang login.
* **Auth**: Bearer Token (`member`).
* **Query**: `q`, `status` (`pending`/`approved`/`rejected`), `plan_id`, `sort` (`created_at`, `amount`, `discount`, `total`, `status`, `validated_at`), `dir`, `page`, `per_page`.
* **Contoh Response (`200`)**: Format paginasi standar dengan array `PaymentResource`.

### 11. Checkout & Upload Bukti Pembayaran
* **Method & URL**: `POST /api/my/payments`
* **Fungsi**: Mengajukan pembayaran baru dengan perhitungan harga/diskon di server dan menyimpan bukti ke disk privat.
* **Auth**: Bearer Token (`member`).
* **Body (`multipart/form-data`)**:
  * `plan_id` (`integer`, wajib)
  * `voucher_code` (`string`, opsional)
  * `proof_file` (`file`, wajib, **hanya `jpg`, `jpeg`, `png`**, maks `3072 KB` / 3 MB)
* **Contoh Response (`201`)**:
```json
{
  "message": "Pembayaran berhasil diajukan. Admin akan memverifikasi bukti pembayaran Anda.",
  "data": {
    "id": 4,
    "user_id": 2,
    "plan_id": 2,
    "voucher_id": 1,
    "amount": 150000,
    "discount": 30000,
    "total": 120000,
    "has_proof": true,
    "proof_url": "http://127.0.0.1:8000/api/payments/4/proof",
    "status": "pending",
    "reject_reason": null,
    "validated_by": null,
    "validated_at": null,
    "plan": {
      "id": 2,
      "name": "Paket Bulanan Basic",
      "duration_days": 30,
      "price": 150000
    },
    "voucher": {
      "id": 1,
      "code": "HEMATFIT",
      "type": "percent",
      "value": 20
    },
    "membership": null,
    "created_at": "2026-12-23T10:15:00+07:00",
    "updated_at": "2026-12-23T10:15:00+07:00"
  },
  "meta": null
}
```

### 12. Detail Pembayaran Member
* **Method & URL**: `GET /api/my/payments/{payment}`
* **Fungsi**: Mengambil detail transaksi milik member (`403` jika milik orang lain).
* **Auth**: Bearer Token (`member`).
* **Parameter Path**: `payment` (ID pembayaran).
* **Contoh Response (`200`)**: Objek `PaymentResource`.

### 13. Riwayat Presensi Member
* **Method & URL**: `GET /api/my/attendances`
* **Fungsi**: Melihat riwayat check-in pribadi member beserta `meta.total_visits`.
* **Auth**: Bearer Token (`member`).
* **Query**: `q`, `start_date`, `end_date`, `sort` (`checkin_at`, `created_at`), `dir`, `page`, `per_page`.
* **Contoh Response (`200`)**:
```json
{
  "message": "Riwayat kunjungan berhasil diambil.",
  "data": [
    {
      "id": 1,
      "user_id": 2,
      "membership_id": 1,
      "checkin_at": "2026-12-23T09:15:00+07:00",
      "recorded_by": 1,
      "membership": {
        "id": 1,
        "start_date": "2026-12-13",
        "end_date": "2027-03-12",
        "status": "active",
        "phase": "running"
      },
      "recorder": { "id": 1, "name": "Admin FitGym" },
      "created_at": "2026-12-23T09:15:00+07:00"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 10,
    "total": 3,
    "from": 1,
    "to": 3,
    "sort": "checkin_at",
    "dir": "desc",
    "total_visits": 3
  }
}
```

### 14. Daftar Kelas Gym untuk Member
* **Method & URL**: `GET /api/classes`
* **Fungsi**: Menampilkan daftar kelas aktif (`is_active = true`), sisa kuota (`remaining_quota`), dan status booking user saat ini (`my_booking`).
* **Auth**: Bearer Token (`member`).
* **Query**: `q`, `date` (`YYYY-MM-DD`), `upcoming` (`true`/`false`), `sort` (`name`, `trainer_name`, `starts_at`, `duration_minutes`, `capacity`, `created_at`; default `starts_at`), `dir` (`asc`/`desc`; default `asc`), `page`, `per_page`.
* **Contoh Response (`200`)**:
```json
{
  "message": "Daftar kelas gym berhasil diambil.",
  "data": [
    {
      "id": 1,
      "name": "Cosmic Flow Yoga",
      "trainer_name": "Coach Rina",
      "description": "Sesi vinyasa yoga.",
      "starts_at": "2026-12-24T08:00:00+07:00",
      "duration_minutes": 60,
      "capacity": 15,
      "occupied_quota": 1,
      "remaining_quota": 14,
      "image_url": null,
      "is_active": true,
      "my_booking": { "id": 1, "status": "booked" },
      "created_at": "2026-12-23T09:40:00+07:00",
      "updated_at": "2026-12-23T09:40:00+07:00"
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 10, "total": 3, "from": 1, "to": 3, "sort": "starts_at", "dir": "asc" }
}
```

### 15. Booking Kelas Gym
* **Method & URL**: `POST /api/classes/{gymClass}/book`
* **Fungsi**: Memesan kelas dengan transaksi & `lockForUpdate()`. Syarat: kelas aktif & belum mulai, membership aktif pada tanggal jadwal kelas, tidak pernah booking/cancel kelas ini sebelumnya (`409` jika pernah cancel), dan kuota tersedia (`409` jika penuh).
* **Auth**: Bearer Token (`member`).
* **Parameter Path**: `gymClass` (ID kelas).
* **Contoh Response (`201`)**:
```json
{
  "message": "Booking kelas berhasil dibuat.",
  "data": {
    "id": 3,
    "user_id": 2,
    "gym_class_id": 3,
    "status": "booked",
    "gym_class": {
      "id": 3,
      "name": "Core & Strength Lab",
      "trainer_name": "Coach Bagas",
      "starts_at": "2026-12-27T19:00:00+07:00",
      "duration_minutes": 60,
      "capacity": 10,
      "image_url": null,
      "is_active": true
    },
    "created_at": "2026-12-23T10:20:00+07:00",
    "updated_at": "2026-12-23T10:20:00+07:00"
  },
  "meta": null
}
```

### 16. Daftar Booking Kelas Member
* **Method & URL**: `GET /api/my/bookings`
* **Fungsi**: Melihat riwayat booking kelas milik member yang sedang login.
* **Auth**: Bearer Token (`member`).
* **Query**: `q`, `status` (`booked`/`cancelled`/`attended`), `upcoming` (`true`/`false`), `sort` (`starts_at`, `status`, `created_at`, `updated_at`), `dir`, `page`, `per_page`.
* **Contoh Response (`200`)**: Format paginasi standar dengan array `ClassBookingResource`.

### 17. Batalkan Booking Kelas
* **Method & URL**: `PATCH /api/my/bookings/{booking}/cancel`
* **Fungsi**: Membatalkan booking milik sendiri (`403` jika milik orang lain) paling lambat **2 jam sebelum kelas dimulai** (`422` jika terlambat). Setelah dibatalkan, sesi kelas yang sama tidak bisa dibooking ulang.
* **Auth**: Bearer Token (`member`).
* **Parameter Path**: `booking` (ID booking).
* **Contoh Response (`200`)**:
```json
{
  "message": "Booking kelas berhasil dibatalkan.",
  "data": {
    "id": 3,
    "user_id": 2,
    "gym_class_id": 3,
    "status": "cancelled",
    "gym_class": {},
    "created_at": "2026-12-23T10:20:00+07:00",
    "updated_at": "2026-12-23T10:21:00+07:00"
  },
  "meta": null
}
```

---

## D. Endpoint Admin (`role:admin`, prefix `/api/admin`)

### 18. CRUD Paket Membership (`/api/admin/plans`)
* **`GET /api/admin/plans`**: Daftar seluruh paket. Query: `q`, `status` (`active`/`inactive`), `sort` (`name`, `duration_days`, `price`, `is_active`, `created_at`), `dir`, `page`, `per_page`.
* **`POST /api/admin/plans`**: Tambah paket (`201`). Body: `name`, `duration_days` (`1..3650`), `price` (`>= 0`), `description` (opsional), `is_active` (`boolean`).
* **`GET /api/admin/plans/{plan}`**: Detail paket (`200`).
* **`PUT|PATCH /api/admin/plans/{plan}`**: Ubah paket (`200`).
* **`DELETE /api/admin/plans/{plan}`**: Hapus paket (`200`), ditolak `409` jika sudah terpakai di transaksi/membership.

### 19. CRUD Voucher (`/api/admin/vouchers`)
* **`GET /api/admin/vouchers`**: Daftar voucher. Query: `q` (kode), `type` (`percent`/`fixed`), `status` (`active`/`expired`/`inactive`/`exhausted`), `sort` (`code`, `type`, `value`, `quota`, `used_count`, `valid_from`, `valid_until`, `created_at`), `dir`, `page`, `per_page`.
* **`POST /api/admin/vouchers`**: Tambah voucher (`201`). Body: `code` (unik, huruf besar otomatis), `type` (`percent`/`fixed`), `value` (`>= 1`, maks `100` jika `percent`), `quota` (`>= 1`), `valid_from` (`date`), `valid_until` (`>= valid_from`), `is_active` (`boolean`).
* **`GET /api/admin/vouchers/{voucher}`**: Detail voucher (`200`).
* **`PUT|PATCH /api/admin/vouchers/{voucher}`**: Ubah voucher (`200`); `quota` tidak boleh kurang dari `used_count` (`422`).
* **`DELETE /api/admin/vouchers/{voucher}`**: Hapus voucher (`200`), ditolak `409` jika sudah dipakai transaksi.

### 20. Kelola User Tanpa Hapus (`/api/admin/users`)
* **`GET /api/admin/users`**: Daftar user. Query: `q` (name/email/phone), `role` (`admin`/`member`), `status` (`active`/`inactive`), `sort` (`name`, `email`, `role`, `is_active`, `created_at`), `dir`, `page`, `per_page`.
* **`POST /api/admin/users`**: Buat akun (`201`). Body: `name`, `email`, `phone` (opsional), `role` (`admin`/`member`), `is_active` (`boolean`), `password` (min `8`), `password_confirmation`.
* **`GET /api/admin/users/{user}`**: Detail user (`200`).
* **`PUT|PATCH /api/admin/users/{user}`**: Ubah akun (`200`). `password` opsional. Ditolak `422` bila admin menonaktifkan atau menurunkan role akunnya sendiri. Jika user dinonaktifkan, seluruh token Sanctum miliknya langsung dihapus.
* **Tidak ada `DELETE /api/admin/users/{user}`** (mengembalikan `405`).

### 21. Validasi Pembayaran (`/api/admin/payments`)
* **`GET /api/admin/payments`**: Daftar semua pembayaran. Query: `q`, `status` (`pending`/`approved`/`rejected`), `plan_id`, `sort` (`created_at`, `amount`, `discount`, `total`, `status`, `validated_at`), `dir`, `page`, `per_page`.
* **`GET /api/admin/payments/{payment}`**: Detail pembayaran (`200`).
* **`POST /api/admin/payments/{payment}/approve`**:
  * Menyetujui transaksi `pending` dengan `DB::transaction` + `lockForUpdate()`.
  * Mengecek ulang status `pending` dan kuota voucher (`409` jika gagal), menambah `used_count`, lalu membuat `membership` baru (`end_date = start_date + duration_days - 1`, disambung sehari setelah `end_date` aktif terakhir jika ada).
* **`POST /api/admin/payments/{payment}/reject`**:
  * Body JSON: `reject_reason` (`string`, wajib, maks `255`). Menolak transaksi `pending` (`422` jika alasan kosong, `409` jika status bukan `pending`).

### 22. Presensi & Member Aktif (`/api/admin/attendances`, `/api/admin/members/active`)
* **`GET /api/admin/attendances`**: Daftar catatan presensi. Query: `q`, `date` (`YYYY-MM-DD`), `start_date`, `end_date`, `user_id`, `sort` (`checkin_at`, `created_at`), `dir`, `page`, `per_page`.
* **`POST /api/admin/attendances`**: Mencatat check-in (`201`). Body JSON: `user_id` (`integer`, wajib). Hanya berlaku untuk member aktif yang memiliki membership fase `running`, maksimal 1x sehari (`422` jika ditolak).
* **`DELETE /api/admin/attendances/{attendance}`**: Menghapus catatan presensi (`200`).
* **`GET /api/admin/members/active`**: Daftar member aktif yang sedang memiliki membership fase `running`. Query: `q`, `sort` (`name`, `email`, `created_at`), `dir`, `page`, `per_page`.

### 23. Laporan Keuangan (`/api/admin/reports`)
* **Method & URL**: `GET /api/admin/reports`
* **Fungsi**: Rekap transaksi berstatus `approved`, rincian pendapatan per paket, dan daftar transaksi terpaginasi.
* **Auth**: Bearer Token (`admin`).
* **Query**: `start_date` (default awal bulan), `end_date` (default hari ini, `>= start_date`), `plan_id` (opsional), `q`, `sort` (`created_at`, `amount`, `discount`, `total`), `dir`, `page`, `per_page`.
* **Contoh Response (`200`)**:
```json
{
  "message": "Laporan keuangan berhasil diambil.",
  "data": {
    "filters": {
      "start_date": "2026-12-01",
      "end_date": "2026-12-23",
      "plan_id": null
    },
    "metrics": {
      "total_transactions": 2,
      "gross_amount": 550000,
      "total_discount": 25000,
      "total_revenue": 525000
    },
    "plan_breakdown": [
      { "plan_id": 2, "plan_name": "Paket Bulanan", "count": 2, "total": 525000 }
    ],
    "payments": []
  },
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 2,
    "from": 1,
    "to": 2,
    "sort": "created_at",
    "dir": "desc"
  }
}
```

### 24. CRUD Kelas & Kehadiran Peserta (`/api/admin/classes`, `/api/admin/bookings`)
* **`GET /api/admin/classes`**: Daftar kelas (termasuk nonaktif). Query: `q`, `status` (`active`/`inactive`), `date`, `upcoming` (`true`/`false`), `sort` (`name`, `trainer_name`, `starts_at`, `duration_minutes`, `capacity`, `is_active`, `created_at`), `dir`, `page`, `per_page`.
* **`POST /api/admin/classes`**: Buat kelas (`201`). Body (`multipart/form-data` atau JSON jika tanpa gambar): `name`, `trainer_name`, `description` (opsional), `starts_at` (`after:now`), `duration_minutes`, `capacity`, `is_active`, `image_file` (opsional, `jpg/jpeg/png/webp` maks `2 MB`).
* **`GET /api/admin/classes/{gymClass}`**: Detail kelas (`200`).
* **`PUT|PATCH /api/admin/classes/{gymClass}`**: Ubah kelas (`200`, kapasitas min = jumlah peserta aktif saat ini; mendukung `image_file` & `remove_image`). Untuk upload file via `FormData`, gunakan `POST` dengan `_method=PUT` atau `_method=PATCH`.
* **`DELETE /api/admin/classes/{gymClass}`**: Hapus kelas (`200`), ditolak `409` jika sudah punya peserta/booking.
* **`GET /api/admin/classes/{gymClass}/bookings`**: Daftar peserta pada suatu kelas (`200`), query: `q`, `status` (`booked`/`cancelled`/`attended`), `sort`, `dir`, `page`, `per_page`. Info kelas disertakan di `meta.gym_class`.
* **`PATCH /api/admin/bookings/{booking}/attend`**: Menandai peserta berstatus `booked` menjadi `attended` (`200`), ditolak `409` jika sudah `cancelled` atau `attended`.
