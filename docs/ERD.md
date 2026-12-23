# Entity Relationship Diagram (ERD) — FitGym REST API

Dokumen ini memodelkan struktur basis data FitGym (8 tabel domain + `personal_access_tokens` untuk autentikasi Bearer token Sanctum).

## Diagram ERD (Mermaid)

```mermaid
erDiagram
    users ||--o{ personal_access_tokens : "memiliki token (Sanctum)"
    users ||--o{ payments : "mengajukan pembayaran"
    users ||--o{ payments : "memvalidasi (validated_by)"
    users ||--o{ memberships : "memiliki"
    users ||--o{ attendances : "melakukan check-in"
    users ||--o{ attendances : "mencatat (recorded_by)"
    users ||--o{ class_bookings : "memesan kelas"

    membership_plans ||--o{ payments : "dipilih pada"
    membership_plans ||--o{ memberships : "menjadi paket"

    vouchers ||--o{ payments : "diterapkan (opsional)"

    payments ||--o| memberships : "mengaktifkan (1:1 unik)"

    memberships ||--o{ attendances : "mendasari check-in"

    gym_classes ||--o{ class_bookings : "memiliki peserta"

    users {
        bigint id PK
        string name
        string email UK
        string phone "nullable, max 20"
        timestamp email_verified_at "nullable"
        string password
        enum role "admin, member"
        boolean is_active "default true"
        string remember_token "nullable"
        timestamp created_at
        timestamp updated_at
    }

    personal_access_tokens {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        text name
        string token UK
        text abilities "nullable"
        timestamp last_used_at "nullable"
        timestamp expires_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    membership_plans {
        bigint id PK
        string name
        integer duration_days
        decimal price "12,2"
        text description "nullable"
        boolean is_active "default true"
        timestamp created_at
        timestamp updated_at
    }

    vouchers {
        bigint id PK
        string code UK "max 50, uppercase"
        enum type "percent, fixed"
        decimal value "12,2"
        integer quota
        integer used_count "default 0"
        date valid_from
        date valid_until
        boolean is_active "default true"
        timestamp created_at
        timestamp updated_at
    }

    payments {
        bigint id PK
        bigint user_id FK
        bigint plan_id FK
        bigint voucher_id FK "nullable"
        decimal amount "12,2"
        decimal discount "12,2"
        decimal total "12,2"
        string proof_path "nullable, disk private"
        enum status "pending, approved, rejected"
        string reject_reason "nullable"
        bigint validated_by FK "nullable"
        timestamp validated_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    memberships {
        bigint id PK
        bigint user_id FK
        bigint plan_id FK
        bigint payment_id FK "unique"
        date start_date
        date end_date "start_date + duration_days - 1"
        enum status "active, expired"
        timestamp created_at
        timestamp updated_at
    }

    attendances {
        bigint id PK
        bigint user_id FK
        bigint membership_id FK
        timestamp checkin_at
        bigint recorded_by FK "nullable"
        timestamp created_at
        timestamp updated_at
    }

    gym_classes {
        bigint id PK
        string name
        string trainer_name
        text description "nullable"
        datetime starts_at
        integer duration_minutes
        integer capacity
        string image_path "nullable, disk public"
        boolean is_active "default true"
        timestamp created_at
        timestamp updated_at
    }

    class_bookings {
        bigint id PK
        bigint user_id FK
        bigint gym_class_id FK
        enum status "booked, cancelled, attended"
        timestamp created_at
        timestamp updated_at
    }
```

## Catatan Relasi & Aturan Integritas

1. **Kunci Unik Komposit `class_bookings`**:
   * Kombinasi `(user_id, gym_class_id)` bersifat `UNIQUE`.
   * Relasi `users` ↔ `gym_classes` adalah *many-to-many* melalui tabel pivot `class_bookings`.
   * Kuota kelas terpakai dihitung dari baris dengan status `booked` dan `attended` (status `cancelled` tidak mengurangi kuota).
   * Booking yang sudah berstatus `cancelled` tidak dapat dibooking ulang pada `gym_class_id` yang sama.
2. **Relasi 1:1 `payments` → `memberships`**:
   * Kolom `memberships.payment_id` dibuat `UNIQUE` sehingga satu transaksi pembayaran yang disetujui hanya dapat menghasilkan maksimal satu membership.
3. **Lifecycle & Fase `memberships`**:
   * Kolom `status` di database hanya `active` atau `expired`.
   * Perpanjangan membership sebelum habis memakai `start_date = end_date_terakhir + 1 hari` dan `end_date = start_date + duration_days - 1`.
   * Fase (`upcoming`, `running`, `ended`) dihitung dinamis oleh accessor `Membership::phase` terhadap tanggal saat ini (`Asia/Jakarta`).
   * Artisan command `memberships:expire` dijalankan setiap hari pukul 00:00 WIB untuk mengubah `status` menjadi `expired` saat `end_date < hari ini`.
4. **Pembatasan Hapus Relasional**:
   * `users`: tidak dapat dihapus (hanya dinonaktifkan via `is_active = false`).
   * `membership_plans`: `restrictOnDelete` dari `payments` dan `memberships` (ditolak `409` jika sudah terpakai transaksi).
   * `vouchers`: ditolak `409` jika sudah dipakai di `payments`.
   * `gym_classes`: ditolak `409` jika sudah memiliki peserta di `class_bookings`.
5. **Lokasi Penyimpanan File**:
   * `payments.proof_path`: disk `local` (`storage/app/private/proofs`), hanya bisa diakses oleh pemilik transaksi atau admin melalui `GET /api/payments/{id}/proof`.
   * `gym_classes.image_path`: disk `public` (`storage/app/public/classes`), dapat diakses publik melalui `/storage/...`.
