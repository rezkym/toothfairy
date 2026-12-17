# Domain 12 — Service WhatsApp: data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel apa yang dimiliki domain ini, aturan datanya, dan bagaimana catatan pengiriman WhatsApp disimpan. |
| Sumber kebenaran | `database/migrations/2026_11_13_090001_create_whatsapp_delivery_attempts_table.php`, `app/Models/WhatsappDeliveryAttempt.php`, `database/factories/WhatsappDeliveryAttemptFactory.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [01-auth-account/data.md](../01-auth-account/data.md), [03-data-model.md](../../03-data-model.md), [11-admin-settings/spec.md](../11-admin-settings/spec.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Kodenya pekerjaan terpisah (lihat [spec.md](spec.md) §8). Nama tabel, kolom, paket, dan variabel rancangan `[VERIFIKASI saat tiket]`.

## 1. Tabel milik domain

### A. Keadaan sekarang: `whatsapp_delivery_attempts`

Satu baris per panggilan kirim OTP ke service. Hanya untuk OTP (kolom `otp_challenge_id` wajib). Sumber: migrasi baris 11-21; bentuk persis dikunci `tests/Feature/Database/WhatsappDeliveryAttemptsSchemaTest.php`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned, auto increment | tidak | - | kunci primer |
| `otp_challenge_id` | bigint unsigned | tidak | - | FK ke `otp_challenges.id`, `restrictOnDelete` |
| `request_id` | char(36) (uuid) | tidak | - | sama untuk semua percobaan satu tantangan |
| `attempt_number` | tinyint unsigned | tidak | - | nomor percobaan; job maksimum 3 (`app/Jobs/SendPasswordResetOtp.php:31`); basis data tidak membatasi sampai 3 |
| `delivery_state` | varchar(30) | tidak | - | nilai `WhatsappDeliveryState` (lihat [spec.md](spec.md) §6) |
| `error_code` | varchar(50) | ya | null | kode galat service atau klien ([backend.md](backend.md) §7); tidak pernah memuat OTP |
| `created_at`, `updated_at` | timestamp | ya | null | waktu percobaan (`created_at` dipakai halaman admin dan hitungan gagal 24 jam) |

Indeks: kunci primer `id`; unik `(request_id, attempt_number)`; indeks biasa `otp_challenge_id` (otomatis dari FK).

Model `App\Models\WhatsappDeliveryAttempt`: `fillable` `otp_challenge_id`, `request_id`, `attempt_number`, `delivery_state`, `error_code`; cast `delivery_state` ke enum `WhatsappDeliveryState`; relasi `otpChallenge()` (`belongsTo`). Pasangan `OtpChallenge::hasMany` ada di `app/Models/OtpChallenge.php:42`.

Kolom bertipe waktu milik `otp_challenges` (`expires_at`, `verified_at`, `reset_token_expires_at`, `used_at`, beserta cast `datetime`) dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §1; tabel itu hanya ditautkan dari domain ini.

Pembaca data: `app/Actions/Admin/ListWhatsappDeliveries.php` (daftar admin: terbaru dulu, `id` penentu akhir, nomor dari `otp_challenges.phone` yang disamarkan) dan `app/Support/WhatsappStatusData.php:60-72` (hitungan `failed` dan `connection_disconnected` dalam 24 jam, satu agregasi SQL).

### B. Rancangan disetujui: catatan pengiriman diperluas dan database service

**Catatan pengiriman di Laravel (OTP dan pemberitahuan).** Memuat: waktu, jenis pesan, nomor pengirim (kunci sesi: `main` atau `branch:<id>`), nomor tujuan tersamar, status, nomor percobaan, `error_code`. Tidak memuat isi pesan dan tidak memuat kode OTP. Kolom `otp_challenge_id` menjadi opsional atau diganti relasi menurut jenis pesan. Bentuk tabel (perluasan `whatsapp_delivery_attempts` atau tabel baru) dan cara menyimpan nomor tujuan tersamar untuk pemberitahuan tanpa tantangan OTP `[VERIFIKASI saat tiket]`. Catatan diisi dari callback service `message.final` ([backend.md](backend.md) §1, §6).

**Masa simpan.** Baris pengaturan masa simpan "Pengiriman WhatsApp": bawaan satu tahun, pilihan sama dengan masa simpan audit, bukan kelompok terkunci, dibersihkan di jadwal 03:00. Catatan pengiriman bukan data medis. Aturan pengaturannya dimiliki [11-admin-settings](../11-admin-settings/spec.md).

**Database service sendiri.** Database terpisah di server MySQL yang sama (dev, testing, staging masing-masing; nama persis `[VERIFIKASI saat tiket]`), dengan akun database sendiri yang hanya berhak pada database itu. Kredensial hanya di berkas lingkungan service (pola nama `WHATSAPP_DB_*` `[VERIFIKASI saat tiket]`). Paket penyambung MySQL untuk Node adalah `mysql2` (D-704), disetujui user, belum dipasang, dan hanya di `whatsapp-service/`; tercatat di [02-architecture.md](../../02-architecture.md) §Stack, versinya `[VERIFIKASI saat tiket]`. Isi minimal yang harus tersimpan (nama kolom `[VERIFIKASI saat tiket]`):

| Data | Keterangan |
|---|---|
| `request_id` | UUID, unik; kunci idempotensi |
| pengirim | `main` atau `branch:<id>` |
| jenis | `otp` atau `notification` |
| nomor tujuan | `62…` |
| isi pesan | hanya selama pesan aktif; dikosongkan saat `accepted_by_client` atau gagal final |
| prioritas | OTP didahulukan di nomor utama |
| status dan percobaan | queued, sending, accepted_by_client, failed, connection_disconnected; jumlah percobaan |
| jadwal kirim | `scheduled_at` (dasar hitung mundur) |
| `error_code`, waktu final | untuk callback dan tampilan |

Isi database service hanya pesan aktif dan jejak idempotensi, jadi ikut cadangan database biasa tanpa tambahan.

## 2. Invarian

**A. Keadaan sekarang**
- Unik `(request_id, attempt_number)`: dua percobaan dengan nomor sama untuk `request_id` yang sama ditolak; `request_id` sama dengan `attempt_number` berbeda boleh.
- `request_id` dibuat sekali oleh Action permintaan OTP dan sama untuk semua percobaan satu tantangan (`RequestPasswordResetOtp.php:42`; job meneruskannya).
- FK `otp_challenge_id` `restrict`: tantangan yang punya percobaan tidak bisa dihapus; percobaan tidak bisa menunjuk tantangan yang tidak ada. Tidak ada hapus otomatis.
- Kode OTP, hash OTP, pesan, nomor lengkap, dan secret tidak pernah disimpan di tabel ini maupun di `error_code`.
- Satu baris per panggilan job (bukan per percobaan yang dilepas tanpa panggilan); job tidak menulis baris bila tantangan bukan `pending` atau sudah kedaluwarsa.
- Tidak ada kode aplikasi yang menghapus baris tabel ini pada `52c8d6b` (penghapusan data hanya untuk sesi login lama dan audit log: `app/Actions/Auth/InvalidateOtherSessions.php:17`, `app/Actions/Admin/CleanAuditLogs.php:25`). Penghapusan permanen hanya boleh untuk data bukan medis.
- Idempotensi service pada keadaan sekarang hanya di memori proses, tanpa tabel ([spec.md](spec.md) §4.2).

**B. Rancangan disetujui**
- `request_id` unik di database service; `request_id` sama setelah service restart tidak mengirim dua kali.
- Isi pesan dikosongkan saat final; kode OTP tidak tersimpan polos lebih lama dari antrean aktifnya.
- Satu `request_id` per (perubahan × nomor tujuan) untuk pemberitahuan.
- Laravel menerima event yang sama dua kali tanpa menggandakan catatan (idempoten).
- Catatan pengiriman tidak memuat isi pesan dan kode OTP; nomor tujuan hanya tersamar.

## 3. Transaksi & locking

**A. Keadaan sekarang**
- Baris percobaan ditulis dengan `create` langsung setelah panggilan ke service, tanpa transaksi khusus (`SendPasswordResetOtp.php:92-98`).
- `lockForUpdate` pada tantangan OTP (permintaan dan verifikasi) dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §3. Tes balapan verifikasi OTP ada di `tests/Concurrency/ParallelOtpVerificationTest.php` (pemilik [01-auth-account/tests.md](../01-auth-account/tests.md)).

**B. Rancangan disetujui**
- Pemilihan pesan berikutnya per nomor pengirim di database service harus atomik agar jeda per nomor dan prioritas OTP tidak terlanggar; mekanisme `[VERIFIKASI saat tiket]`.
- Penyisipan `request_id` unik menjadi dasar idempotensi; permintaan serentak dengan `request_id` sama menghasilkan satu pesan.
- Penerimaan callback di Laravel idempoten; mekanisme (mis. unik pada kunci pesan dan percobaan) `[VERIFIKASI saat tiket]`.

## 4. ERD mermaid domain

**A. Keadaan sekarang**
```mermaid
erDiagram
    USERS ||--o{ OTP_CHALLENGES : "user_id"
    OTP_CHALLENGES ||--o{ WHATSAPP_DELIVERY_ATTEMPTS : "otp_challenge_id (restrict)"
    WHATSAPP_DELIVERY_ATTEMPTS {
        bigint id PK
        bigint otp_challenge_id FK
        char36 request_id
        tinyint attempt_number
        varchar30 delivery_state
        varchar50 error_code
    }
```
`USERS` dan `OTP_CHALLENGES` dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §4; relasi lintas domain dirujuk di [03-data-model.md](../../03-data-model.md) §ERD ringkas lintas domain.

**B. Rancangan disetujui** (nama `[VERIFIKASI saat tiket]`)
```mermaid
erDiagram
    DELIVERY_RECORDS }o--o| OTP_CHALLENGES : "otp_challenge_id opsional"
    SERVICE_MESSAGES {
        char36 request_id UK
        varchar sender
        varchar kind
        varchar state
        int attempt
        timestamp scheduled_at
    }
```
`SERVICE_MESSAGES` ada di database service sendiri; `DELIVERY_RECORDS` ada di database aplikasi. Keduanya terhubung hanya lewat `request_id` dan callback, bukan FK lintas database.

## 5. Seeder/factory terkait

**A. Keadaan sekarang**
- `WhatsappDeliveryAttemptFactory` (`database/factories/WhatsappDeliveryAttemptFactory.php`): `otp_challenge_id` dari `OtpChallenge::factory()`, `request_id` UUID acak, `attempt_number` 1, `delivery_state` `queued`, `error_code` null. `OtpChallengeFactory` dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §5.
- Tidak ada seeder untuk tabel ini. Nomor fixture seeder demo dan uji bukan tujuan WhatsApp (`database/seeders/DemoDataSeeder.php:21`, `database/seeders/NearNow/NearNowTestPatients.php:22`).
- Migrasi: `2026_11_13_090000_create_otp_challenges_table.php` (01) lalu `2026_11_13_090001_create_whatsapp_delivery_attempts_table.php`.

**B. Rancangan:** migrasi perluasan catatan pengiriman dan skema database service ditulis saat tiket; tes `request_id` sama setelah restart, jeda per nomor, OTP didahulukan, dan pengosongan isi pesan setelah final ada di [tests.md](tests.md) §3.
