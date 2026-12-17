# Domain 12 — Service WhatsApp: data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel apa yang dimiliki domain ini, aturan datanya, dan bagaimana catatan pengiriman WhatsApp disimpan. |
| Sumber kebenaran | `database/migrations/2026_11_13_090001_create_whatsapp_delivery_attempts_table.php`, `app/Models/WhatsappDeliveryAttempt.php`, `database/factories/WhatsappDeliveryAttemptFactory.php`, `whatsapp-service/src/database.ts`, `whatsapp-service/src/message-store.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [01-auth-account/data.md](../01-auth-account/data.md), [03-data-model.md](../../03-data-model.md), [11-admin-settings/spec.md](../11-admin-settings/spec.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Kode bagian B pekerjaan terpisah (lihat [spec.md](spec.md) §8); bentuk tabel rancangan `[VERIFIKASI saat tiket]`.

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

### A. Keadaan sekarang: database antrean service

Database terpisah di server MySQL yang sama, satu per lingkungan, dengan akun database sendiri yang hanya berhak pada database itu ([spec.md](spec.md) §4.13). Kredensial hanya di berkas lingkungan service: `WHATSAPP_DB_HOST`, `WHATSAPP_DB_PORT`, `WHATSAPP_DB_DATABASE`, `WHATSAPP_DB_USERNAME`, `WHATSAPP_DB_PASSWORD` ([backend.md](backend.md) §8). Database testing bernama `toothfairy_whatsapp_testing`. Penyambung MySQL: `mysql2` 3.26.6 ([02-architecture.md](../../02-architecture.md) §Stack), pool 5 sambungan, zona `Z` (UTC), `utf8mb4`.

Kedua tabel dibuat service sendiri saat tersambung (`CREATE TABLE IF NOT EXISTS`, `ensureSchema` di `whatsapp-service/src/database.ts`), bukan migrasi Laravel. InnoDB, `utf8mb4_unicode_ci`. Bentuk persis dikunci `whatsapp-service/test/database.test.ts`. Semua waktu `datetime(3)` UTC, diisi dari jam service (bukan `NOW()` MySQL).

Keadaan sekarang: antrean ada, teruji, dinyalakan proses service bersama pool database ([spec.md](spec.md) §4.13), dan diisi lewat `POST /internal/messages`; aplikasi belum memanggil rute itu (pekerjaan terpisah, [spec.md](spec.md) §8).

**`outbound_messages`**: satu baris per `request_id` (satu pesan).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned, auto increment | tidak | - | kunci primer; penentu urutan terakhir |
| `request_id` | char(36) | tidak | - | UUID, unik, disimpan huruf kecil; kunci idempotensi |
| `sender` | varchar(40) | tidak | - | kunci sesi pengirim: `main` atau `branch:<id>` |
| `kind` | varchar(20) | tidak | - | `otp` atau `notification` |
| `phone` | varchar(15) | tidak | - | nomor tujuan `62…`; tetap tersimpan setelah pesan final dan dilaporkan (D-744) |
| `body` | text | ya | null | isi pesan; null sejak `accepted_by_client` atau gagal final |
| `priority_rank` | tinyint unsigned | tidak | 0 | 2 = OTP (didahulukan), 1 = dimajukan petugas ("Kirim sekarang", D-746), 0 = biasa. Ditentukan dari `kind`, bukan dari permintaan (D-745) |
| `promoted_at` | datetime(3) | ya | null | saat pesan biasa pertama kali dimajukan; penentu urutan antarpesan yang dimajukan. Menekan lagi tidak mengubahnya; selalu null untuk OTP (D-746) |
| `state` | varchar(30) | tidak | - | `queued`, `attempted`, `accepted_by_client`, `failed`, `connection_disconnected` ([spec.md](spec.md) §6) |
| `attempt` | tinyint unsigned | tidak | 0 | jumlah percobaan yang sudah diambil |
| `first_scheduled_at` | datetime(3) | tidak | - | jadwal di jawaban pertama; tidak pernah berubah |
| `scheduled_at` | datetime(3) | tidak | - | jadwal kirim berikutnya |
| `error_code` | varchar(50) | ya | null | galat terakhir; null bila pesan diterima ([backend.md](backend.md) §7) |
| `created_at` | datetime(3) | tidak | - | waktu masuk antrean; dasar umur OTP 5 menit |
| `final_at` | datetime(3) | ya | null | waktu status final |
| `reported_at` | datetime(3) | ya | null | waktu aplikasi menjawab 2xx atas laporan `message.final`; null = belum diterima (D-747) |
| `report_attempts` | int unsigned | tidak | 0 | jumlah laporan yang sudah dicoba |
| `report_due_at` | datetime(3) | ya | null | waktu paling awal laporan berikutnya dikirim; null sebelum pesan final |

Indeks: kunci primer `id`; unik `outbound_messages_request_id_unique (request_id)`; `outbound_messages_claim_index (sender, state, priority_rank, promoted_at, scheduled_at, id)` untuk memilih pesan berikutnya; `outbound_messages_report_index (reported_at, report_due_at, id)` untuk mencari laporan yang belum diterima.

**`sender_slots`**: satu baris per nomor pengirim; kunci giliran kirim.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `sender` | varchar(40) | tidak | - | kunci primer; sama dengan `outbound_messages.sender` |
| `next_send_at` | datetime(3) | tidak | - | waktu paling awal pesan berikutnya boleh diambil (kiriman terakhir + 4 dtk) |

Tidak ada FK; isi database ini hanya pesan aktif, jejak idempotensi, status laporan, dan nomor tujuan (D-744), jadi ikut cadangan database biasa tanpa tambahan. Baris final tetap tersimpan (tanpa isi pesan) sebagai jejak idempotensi; pembersihannya belum ada.

### B. Rancangan disetujui: catatan pengiriman diperluas

**Catatan pengiriman di Laravel (OTP dan pemberitahuan).** Memuat: waktu, jenis pesan, nomor pengirim (kunci sesi: `main` atau `branch:<id>`), nomor tujuan tersamar, status, nomor percobaan, `error_code`. Tidak memuat isi pesan dan tidak memuat kode OTP. Kolom `otp_challenge_id` menjadi opsional atau diganti relasi menurut jenis pesan. Bentuk tabel (perluasan `whatsapp_delivery_attempts` atau tabel baru) dan cara menyimpan nomor tujuan tersamar untuk pemberitahuan tanpa tantangan OTP `[VERIFIKASI saat tiket]`. Catatan diisi dari callback service `message.final` ([backend.md](backend.md) §1, §6).

**Masa simpan.** Baris pengaturan masa simpan "Pengiriman WhatsApp": bawaan satu tahun, pilihan sama dengan masa simpan audit, bukan kelompok terkunci, dibersihkan di jadwal 03:00. Catatan pengiriman bukan data medis. Aturan pengaturannya dimiliki [11-admin-settings](../11-admin-settings/spec.md).

## 2. Invarian

**A. Keadaan sekarang**
- Unik `(request_id, attempt_number)`: dua percobaan dengan nomor sama untuk `request_id` yang sama ditolak; `request_id` sama dengan `attempt_number` berbeda boleh.
- `request_id` dibuat sekali oleh Action permintaan OTP dan sama untuk semua percobaan satu tantangan (`RequestPasswordResetOtp.php:42`; job meneruskannya).
- FK `otp_challenge_id` `restrict`: tantangan yang punya percobaan tidak bisa dihapus; percobaan tidak bisa menunjuk tantangan yang tidak ada. Tidak ada hapus otomatis.
- Kode OTP, hash OTP, pesan, nomor lengkap, dan secret tidak pernah disimpan di tabel ini maupun di `error_code`.
- Satu baris per panggilan job (bukan per percobaan yang dilepas tanpa panggilan); job tidak menulis baris bila tantangan bukan `pending` atau sudah kedaluwarsa.
- Tidak ada kode aplikasi yang menghapus baris tabel ini pada `52c8d6b` (penghapusan data hanya untuk sesi login lama dan audit log: `app/Actions/Auth/InvalidateOtherSessions.php:17`, `app/Actions/Admin/CleanAuditLogs.php:25`). Penghapusan permanen hanya boleh untuk data bukan medis.
- Idempotensi rute `send-otp` yang berjalan sekarang hanya di memori proses ([spec.md](spec.md) §4.2); antrean database di bawah belum dipakai rute itu.
- `outbound_messages.request_id` unik dan disimpan huruf kecil; `request_id` yang sudah ada (juga setelah service restart, juga dengan nomor atau isi berbeda) tidak mengubah baris dan dijawab dengan `first_scheduled_at` baris pertama.
- `body` null sejak `accepted_by_client` atau status gagal final; dikosongkan dalam `UPDATE` yang sama yang mengisi `final_at`. Selama menunggu coba ulang (`queued`) isi tetap ada.
- Hasil kiriman (`accepted_by_client`, coba ulang, final, kembali ke antrean) hanya ditulis ke baris `attempted`; baris lain ditolak dengan galat.
- Baris `attempted` saat service mulai (hasil kiriman tidak diketahui) ditutup `failed` dengan `send_interrupted` dan tidak dikirim ulang.
- OTP `queued` yang berumur 5 menit atau lebih sejak `created_at` ditutup `failed` dengan `otp_expired` tanpa dikirim.
- Nomor cabang yang tidak punya sesi tidak boleh punya pesan `queued` (D-743, keputusan user 17 Des 2026): pesannya ditutup `failed` dengan `session_deleted`, `body` null, dan `final_at` diisi, tanpa dikirim dan **tidak pindah ke nomor utama** (`sender` tidak berubah). Baris `attempted` nomor itu tidak disentuh `failWaiting`; hasilnya ditulis pengirim antrean ([spec.md](spec.md) §4.10).
- `first_scheduled_at` tidak berubah setelah baris dibuat.
- Setiap jalan menuju final (diterima, gagal final, `send_interrupted`, `session_deleted`, `otp_expired`) mengisi `report_due_at` dalam `UPDATE` yang sama, sehingga tidak ada hasil akhir tanpa kewajiban lapor (D-747).
- `phone` tidak dikosongkan saat final (D-744, keputusan user 17 Des 2026). Nomor hanya ada di baris pesan; tidak ada tabel atau daftar kontak.

**B. Rancangan disetujui**
- Satu `request_id` per (perubahan × nomor tujuan) untuk pemberitahuan.
- Laravel menerima event yang sama dua kali tanpa menggandakan catatan (idempoten).
- Catatan pengiriman tidak memuat isi pesan dan kode OTP; nomor tujuan hanya tersamar.

## 3. Transaksi & locking

**A. Keadaan sekarang**
- Baris percobaan ditulis dengan `create` langsung setelah panggilan ke service, tanpa transaksi khusus (`SendPasswordResetOtp.php:92-98`).
- `lockForUpdate` pada tantangan OTP (permintaan dan verifikasi) dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §3. Tes balapan verifikasi OTP ada di `tests/Concurrency/ParallelOtpVerificationTest.php` (pemilik [01-auth-account/tests.md](../01-auth-account/tests.md)).

- Database service: setiap `enqueue` dan `claimNext` berjalan dalam satu transaksi yang lebih dulu mengunci baris `sender_slots` milik nomor itu. Baris dibuat sekaligus dikunci dengan satu upsert (`INSERT … ON DUPLICATE KEY UPDATE`), lalu dibaca `FOR UPDATE`; pola ini sama dengan [03-data-model.md](../../03-data-model.md) §5. Karena itu dua pengambilan untuk satu nomor berurutan (hanya satu yang mendapat pesan, jeda 4 dtk tidak terlanggar), sedangkan nomor lain tidak menunggu. Kedua transaksi memakai isolasi `READ COMMITTED` (bukan bawaan MySQL `REPEATABLE READ`): tanpa kunci celah (gap lock), sehingga `enqueue` serentak dari nomor berbeda tidak saling mengunci.
- `enqueue`: dalam kunci itu, `request_id` yang sudah ada dibaca tanpa kunci dan dikembalikan apa adanya; keunikan dijaga indeks unik; dua permintaan serentak dengan `request_id` sama menghasilkan satu baris. `request_id` sama dari nomor pengirim lain ditolak indeks unik dan dijawab dengan baris pertama.
- Jadwal saat masuk: OTP = yang paling akhir dari sekarang dan `next_send_at`; pemberitahuan = yang paling akhir dari sekarang, `next_send_at`, dan jadwal terakhir pesan `queued` nomor itu yang belum pernah dicoba (`attempt = 0`) ditambah 4 dtk. Pesan yang menunggu coba ulang tidak menunda pesan baru.
- `claimNext`: sebelum `next_send_at` tidak mengambil apa pun; OTP kedaluwarsa nomor itu ditutup dulu; lalu satu pesan `queued` dengan `scheduled_at` sudah tiba diambil `FOR UPDATE` dengan urutan `priority_rank` menurun, `promoted_at`, `scheduled_at`, `id`. Nomor tidak tersambung hanya mengambil OTP. Pesan menjadi `attempted`, `attempt` naik satu, dan hanya bila tersambung `next_send_at` = sekarang + 4 dtk.
- `promote` ("Kirim sekarang", D-746): dalam satu transaksi `READ COMMITTED` yang lebih dulu mengunci baris `sender_slots` nomor itu, hanya baris `queued` yang diubah: `priority_rank` 1 (tetap 2 untuk OTP), `promoted_at` diisi bila masih null, `scheduled_at` = yang paling akhir dari sekarang dan `next_send_at`. `attempt` dan `first_scheduled_at` tidak berubah.
- Daftar antrean satu nomor (`listWaiting`) dibaca tanpa kunci: `attempted` lebih dulu, lalu pesan yang jadwalnya sudah tiba pada giliran berikutnya (yang paling akhir dari sekarang dan `next_send_at`) memakai urutan `claimNext`, lalu sisanya menurut `scheduled_at`. Urutannya satu konstanta bersama (`TURN_ORDER` di `message-store.ts`).
- Laporan hasil: `nextDueReport` membaca satu baris dengan `reported_at` null dan `report_due_at` yang sudah lewat, urut `report_due_at, id`, tanpa kunci (hanya satu pengirim laporan per service); `markReported` mengisi `reported_at`, `postponeReport` mengundurkan `report_due_at`, dan keduanya menambah `report_attempts`.
- `failWaiting(sender, nowMs)`: dalam satu transaksi `READ COMMITTED` yang lebih dulu mengunci baris `sender_slots` nomor itu (sama seperti `enqueue` dan `claimNext`), semua baris `queued` nomor itu dibaca `FOR UPDATE` urut `id` lalu diubah dalam satu `UPDATE` menjadi `failed`, `error_code` `session_deleted`, `body` null, `final_at` = sekarang. Hasilnya daftar pesan yang ditutup (tanpa isi) untuk log per pesan. Baris `attempted` dan baris nomor lain tidak berubah (`failWaitingLocked` di `whatsapp-service/src/message-store.ts`).

**B. Rancangan disetujui**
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

Database service (terpisah dari database aplikasi):
```mermaid
erDiagram
    SENDER_SLOTS ||--o{ OUTBOUND_MESSAGES : "sender (tanpa FK)"
    SENDER_SLOTS {
        varchar40 sender PK
        datetime3 next_send_at
    }
    OUTBOUND_MESSAGES {
        bigint id PK
        char36 request_id UK
        varchar40 sender
        varchar20 kind
        tinyint priority_rank
        datetime3 promoted_at
        varchar30 state
        tinyint attempt
        datetime3 first_scheduled_at
        datetime3 scheduled_at
        datetime3 report_due_at
        datetime3 reported_at
    }
```

**B. Rancangan disetujui** (nama `[VERIFIKASI saat tiket]`)
```mermaid
erDiagram
    DELIVERY_RECORDS }o--o| OTP_CHALLENGES : "otp_challenge_id opsional"
```
`DELIVERY_RECORDS` ada di database aplikasi; `OUTBOUND_MESSAGES` (bagian A) ada di database service. Keduanya terhubung hanya lewat `request_id` dan callback, bukan FK lintas database.

## 5. Seeder/factory terkait

**A. Keadaan sekarang**
- `WhatsappDeliveryAttemptFactory` (`database/factories/WhatsappDeliveryAttemptFactory.php`): `otp_challenge_id` dari `OtpChallenge::factory()`, `request_id` UUID acak, `attempt_number` 1, `delivery_state` `queued`, `error_code` null. `OtpChallengeFactory` dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §5.
- Tidak ada seeder untuk tabel ini. Nomor fixture seeder demo dan uji bukan tujuan WhatsApp (`database/seeders/DemoDataSeeder.php:21`, `database/seeders/NearNow/NearNowTestPatients.php:22`).
- Migrasi: `2026_11_13_090000_create_otp_challenges_table.php` (01) lalu `2026_11_13_090001_create_whatsapp_delivery_attempts_table.php`.

- Database service tidak punya seeder atau factory; test membuat baris lewat `enqueue` dengan nomor pengirim berawalan acak per berkas dan menghapus barisnya sendiri (`whatsapp-service/test/support/test-database.ts`).

**B. Rancangan:** migrasi perluasan catatan pengiriman ditulis saat tiket.
