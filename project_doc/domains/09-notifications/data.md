# 09-notifications · data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel apa yang dimiliki domain notifikasi, bentuk isi `data` per jenis notifikasi, dan tabel baru apa yang disepakati untuk pemberitahuan WhatsApp. |
| Sumber kebenaran | `database/migrations/2026_11_09_094120_create_notifications_table.php`, `app/Notifications/`, `app/Models/User.php` (trait `Notifiable`, baris 37) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) (catatan pengiriman WhatsApp), [04-booking/data.md](../04-booking/data.md) |

## 1. Tabel milik domain

### 1.1 `notifications` (keadaan sekarang)

Tabel bawaan Laravel (`php artisan make:notifications-table`), tanpa model atau kolom tambahan buatan proyek. Notifikasi dibuat lewat `User::notify()` (trait `Notifiable` pada `app/Models/User.php:40`) dan dibaca lewat relasi `notifications()` / `unreadNotifications()` milik `User`. Tidak ada model, factory, atau seeder khusus notifikasi.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | `uuid` | tidak | — | Kunci utama; menjadi parameter `{notification}` pada route tandai dibaca |
| `type` | `string` | tidak | — | Nama kelas Notification lengkap (mis. `App\Notifications\AppointmentApproved`) |
| `notifiable_type`, `notifiable_id` | `morphs` (string + bigint) | tidak | — | Pemilik notifikasi; seluruh pemicu kode sekarang menargetkan `App\Models\User` |
| `data` | `text` | tidak | — | JSON hasil `toArray()` kelas Notification (bentuk per jenis di §1.3) |
| `read_at` | `timestamp` | ya | `null` | `null` = belum dibaca |
| `created_at`, `updated_at` | `timestamp` | ya | `null` | Dibuat oleh `timestamps()` |

- Indeks: kunci utama `id` dan indeks gabungan `(notifiable_type, notifiable_id)` dari `morphs()`.
- FK: tidak ada (relasi morph). Aksi hapus: tidak ada; aplikasi tidak menghapus notifikasi dan tidak ada tugas terjadwal pembersih notifikasi (`routes/console.php:8–16` hanya menjadwalkan penerbitan sesi, pembatalan otomatis, penandaan Terlambat, pembersihan catatan aktivitas, pembersihan catatan pengiriman WhatsApp, dan pemeriksaan sambungan WhatsApp).
- Sumber: `database/migrations/2026_11_09_094120_create_notifications_table.php:14-21`.

### 1.2 Tabel kaitan pesan WhatsApp (`appointment_whatsapp_messages`)

Satu tabel milik domain ini: `appointment_whatsapp_messages` (kaitan pesan, model `App\Models\AppointmentWhatsappMessage`). Migrasi: `2026_12_19_300000_create_appointment_whatsapp_messages_table.php` dan `2026_12_19_700000_add_session_delay_to_appointment_whatsapp_messages_table.php`. Satu baris per pesan WhatsApp pemberitahuan pendaftaran, yaitu per (perubahan × nomor tujuan). Fungsinya: menghubungkan `request_id` yang dikenal layanan WhatsApp dengan pendaftaran, jenis perubahan, peran penerima, dan jadwal saat pesan dikirim, sehingga halaman Antrean pesan dapat menyusun ulang pesan dari data pendaftaran ("Kirim ulang") dan menolaknya bila pendaftaran sudah berubah, dan lonceng gagal kirim tahu pendaftaran dan penerimanya. "Kirim ulang" menambah satu baris kaitan baru untuk pesan baru (`request_id` baru, jenis, peran penerima, dan alasan sama, `requested_by_user_id` = petugas yang menekan, potret jadwal sekarang) dan tidak mengubah baris lama. Aturannya dimiliki [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.19.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint unsigned PK | |
| `request_id` | char(36), unik | UUID baru per pesan; sama dengan `request_id` di layanan dan di `whatsapp_delivery_attempts` |
| `appointment_id` | FK `appointments`, restrict | |
| `type` | string(40) | enum `AppointmentWhatsappType`: `approved`, `rejected`, `rescheduled`, `cancelled_by_staff`, `cancelled_by_system`, `cancelled_with_session`, `no_show`, `session_delayed` |
| `recipient_role` | string(20) | enum `WhatsappRecipientRole`: `patient` (HP pasien atau anggota), `account` (HP akun induk) |
| `destination_masked` | string(20) | nomor tersamar (`PhoneNumber::mask`); tidak ada nomor lengkap di tabel |
| `sender` | string(40), kosong boleh | `main` atau `branch:<id>`; diisi job saat layanan menerima pesan ke antrean |
| `reason` | string(255), kosong boleh | alasan petugas yang ikut dikirim: tolak, batal oleh petugas, pindah jadwal, ubah jam sesi, dan batalkan sesi (D-854, D-857); kosong untuk pesan tanpa alasan. |
| `delay_minutes` | smallint unsigned, kosong boleh | menit yang dikirim, hanya jenis jadwal mundur. Kosong untuk jenis lain. |
| `session_delay_history_id` | FK `session_delay_histories`, restrict, kosong boleh | riwayat yang memicu pesan, hanya jenis jadwal mundur. Kosong untuk jenis lain. |
| `requested_by_user_id` | FK `users`, null saat user dihapus | petugas yang menekan "Kirim"; kosong = kiriman otomatis sistem |
| `appointment_status` | string(30) | status pendaftaran saat pesan dikirim (potret) |
| `appointment_session_id` | FK `appointment_sessions`, restrict | sesi pendaftaran saat pesan dikirim (potret) |
| `session_starts_at`, `session_ends_at` | datetime | jam sesi saat pesan dikirim (potret) |
| `failure_notified_at` | datetime, kosong boleh | diisi sekali saat lonceng gagal kirim dibunyikan; penanda satu lonceng per `request_id` ([backend.md](backend.md) §6.4, D-843) |
| `created_at`, `updated_at` | timestamp | |

Indeks: unik `request_id`, `(appointment_id, created_at)`, dan `(session_delay_history_id, appointment_id)`. Tidak ada kolom isi pesan dan tidak ada nomor lengkap: nomor lengkap dan teks hanya ada di payload job yang terenkripsi ([backend.md](backend.md) §6.3). Potret jadwal tidak ikut berubah bila pendaftaran, sesi, atau keluarga pasien berubah sesudahnya.

**Masa simpan (D-851).** Tabel ini disimpan selamanya beserta isinya (alasan petugas, nomor tersamar). Tabel ini bukan catatan audit dan bukan catatan pengiriman: tidak ikut `activitylog:clean` maupun `app:clean-whatsapp-delivery-attempts`, dan baris masa simpan "Pengiriman WhatsApp" tidak mengaturnya ([04-security-privacy.md](../../04-security-privacy.md) §Kelompok dan masa simpan).

Catatan pengiriman pemberitahuan WhatsApp (waktu, jenis, nomor pengirim, nomor tujuan tersamar, status, percobaan, `error_code`; tanpa isi pesan dan tanpa kode OTP) tetap dimiliki [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §1: satu baris per laporan hasil akhir dari layanan, dan satu baris `failed` yang ditulis job bila layanan menolak antrean. Kaitan pesan dan catatan pengiriman bertemu pada `request_id`.

Notifikasi lonceng untuk kegagalan kirim dan untuk sambungan WhatsApp bermasalah memakai tabel `notifications` §1.1 tanpa kolom baru. Bentuk `data` lonceng gagal kirim (`AppointmentWhatsappFailed`, D-843): `appointment_id`, `patient_name`, `message`; tanpa nomor, isi pesan, atau data klinis.

### 1.3 Bentuk `data` per jenis notifikasi (keadaan sekarang)

Semua jenis berkas di `app/Notifications/`; `via()` = `['database']` untuk semuanya. Kunci `message` selalu ada; `NotificationResource` membaca `message` dan `patient_name` (jika ada) dari sini ([backend.md](backend.md) §5).

| Kelas | Kunci di `data` |
|---|---|
| `AppointmentApproved` | `appointment_id`, `appointment_session_id`, `patient_id`, `patient_name`, `reference_number`, `message`, `queue_number` |
| `AppointmentRejected` | `appointment_id`, `appointment_session_id`, `patient_id`, `patient_name`, `reference_number`, `message`, `rejection_reason` |
| `AppointmentCancelledByStaff` | `appointment_id`, `appointment_session_id`, `patient_id`, `patient_name`, `reference_number`, `message`, `cancellation_reason` |
| `AppointmentCancelledBySystem` | `appointment_id`, `appointment_session_id`, `patient_id`, `patient_name`, `reference_number`, `message`, `cancellation_reason` |
| `AppointmentCancelledWithSession` | `appointment_id`, `appointment_session_id`, `patient_id`, `patient_name`, `reference_number`, `message`, `cancellation_reason` |
| `AppointmentRescheduled` | `appointment_id`, `appointment_session_id`, `patient_id`, `patient_name`, `reference_number`, `previous_appointment_id`, `previous_reference_number`, `queue_number`, `message` |
| `AppointmentWhatsappFailed` | `appointment_id`, `patient_name`, `message` |
| `WhatsappConnectionProblem`, `WhatsappConnectionRestored`, `WhatsappServiceProblem`, `WhatsappServiceRestored` | `message` |
| `SessionChanged` | `appointment_id`, `appointment_session_id`, `patient_id`, `patient_name`, `reference_number`, `branch_timezone`, `before` {`starts_at`, `ends_at`, `state`}, `after` {`starts_at`, `ends_at`, `state`}, `message` |
| `FollowUpScheduled` | `follow_up_id`, `patient_name`, `status`, `message` |
| `MedicalChangeRequestSubmitted` | `change_request_id`, `patient_name`, `status`, `message` |
| `MedicalChangeRequestReviewed` | `change_request_id`, `patient_name`, `status`, `message` |
| `DelegationRequestSubmitted` | `delegation_request_id`, `assistant_name`, `status`, `message` |
| `DelegationRequestReviewed` | `delegation_request_id`, `assistant_name`, `status`, `message` |
| `ManualPasswordResetIssued` | `issued_by_role`, `issued_at`, `message` |

Sumber: konstruktor tiap kelas di `app/Notifications/*.php` (konstruktor membekukan isi `data`; `toArray()` mengembalikannya tanpa perubahan).

## 2. Invarian

1. `data` dibekukan di konstruktor kelas Notification pada saat aksi bisnis; perubahan model atau nama pasien sesudahnya tidak mengubah notifikasi yang sudah dibuat (`app/Notifications/*.php`, properti `private readonly array $data`).
2. `data` tidak memuat isi klinis (diagnosis, keluhan, tindakan, catatan medis), nomor HP, ID akun, ID aktor, kode OTP, kode reset, atau URL. Tujuan klik dihitung server saat membaca ([backend.md](backend.md) §5), tidak disimpan di `data`.
3. `ManualPasswordResetIssued` tidak memuat kode reset, nama penerbit, ataupun nomor HP (hanya peran penerbit, waktu terbit, dan kalimat).
4. Notifikasi milik satu pengguna: seluruh pembacaan dan pembaruan melewati relasi `User::notifications()`, sehingga baris milik pengguna lain atau milik tipe morph lain tidak pernah terbaca atau berubah ([backend.md](backend.md) §3).
5. `read_at` yang sudah terisi tidak diubah lagi oleh tandai dibaca satu (klik ulang menjaga waktu pertama) maupun tandai semua (hanya menyentuh baris `read_at` `null`).

## 3. Transaksi & locking

- Pembuatan baris `notifications` dilakukan **setelah commit transaksi aplikasi terluar** lewat `DB::afterCommit(fn () => $penerima->notify($notifikasi))`. Callback dibuang bila transaksi rollback. **Pengecualian:** lonceng gagal kirim serta lonceng gangguan dan pemulihan sambungan nomor dan layanan WhatsApp ditulis langsung di dalam transaksi yang menyimpan tandanya (`failure_notified_at`, `alerted_at`, penghapusan baris peringatan); barisnya ikut batal bila transaksi batal ([backend.md](backend.md) §6.4). Pola dan pemicu per kelas: [backend.md](backend.md) §6; pola test: [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) §3 dan [tests.md](tests.md) §3.
- Tandai dibaca satu: `findOrFail` lewat relasi pemilik lalu `markAsRead()`, tanpa transaksi dan tanpa kunci baris.
- Tandai dibaca semua: satu `UPDATE ... SET read_at = now()` atas `unreadNotifications()` milik pengguna, tanpa memuat model.
- Tidak ada kunci pesimistis pada tabel `notifications`.

## 4. ERD

```mermaid
erDiagram
    USERS ||--o{ NOTIFICATIONS : "notifiable (morph)"
    NOTIFICATIONS {
        uuid id PK
        string type
        string notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at
    }
```

Relasi `notifiable` adalah relasi morph tanpa FK; semua baris yang dibuat kode sekarang bertipe `App\Models\User`.

```mermaid
erDiagram
    APPOINTMENTS ||--o{ APPOINTMENT_WHATSAPP_MESSAGES : "pesan WhatsApp"
    APPOINTMENT_SESSIONS ||--o{ APPOINTMENT_WHATSAPP_MESSAGES : "potret sesi"
    USERS |o--o{ APPOINTMENT_WHATSAPP_MESSAGES : "petugas peminta"
    APPOINTMENT_WHATSAPP_MESSAGES {
        bigint id PK
        char request_id UK
        bigint appointment_id FK
        string type
        string recipient_role
        string destination_masked
        string sender
        bigint requested_by_user_id FK
        bigint appointment_session_id FK
        datetime failure_notified_at
    }
```

## 5. Seeder/factory terkait

Tidak ada seeder. Tidak ada factory yang membuat baris `notifications`; test membuat baris lewat `$user->notifications()->create([...])` ([tests.md](tests.md) §3). Baris `appointment_whatsapp_messages` untuk test dibuat `AppointmentWhatsappMessageFactory` (`database/factories/AppointmentWhatsappMessageFactory.php`).
