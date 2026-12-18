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
- FK: tidak ada (relasi morph). Aksi hapus: tidak ada; aplikasi tidak menghapus notifikasi dan tidak ada tugas terjadwal pembersih notifikasi (`routes/console.php:14–20` hanya menjadwalkan penerbitan sesi, pembatalan otomatis, penandaan Terlambat, pembersihan catatan aktivitas, dan pembersihan catatan pengiriman WhatsApp).
- Sumber: `database/migrations/2026_11_09_094120_create_notifications_table.php:14-21`.

### 1.2 Tabel baru untuk pemberitahuan WhatsApp

Tidak ada tabel di domain ini. Catatan pengiriman pemberitahuan WhatsApp (waktu, jenis, nomor pengirim, nomor tujuan tersamar, status, percobaan, `error_code`; tanpa isi pesan dan tanpa kode OTP) dimiliki [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §1. Bentuk tabelnya belum diputuskan (perluasan tabel yang ada atau tabel baru), lihat [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §8 dan [../../09-open-items.md](../../09-open-items.md) §OQ.

Notifikasi lonceng untuk kegagalan kirim dan untuk sambungan WhatsApp bermasalah memakai tabel `notifications` §1.1 tanpa kolom baru.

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

- Pembuatan baris `notifications` dilakukan **setelah commit transaksi aplikasi terluar** lewat `DB::afterCommit(fn () => $penerima->notify($notifikasi))`. Callback dibuang bila transaksi rollback. Pola dan pemicu per kelas: [backend.md](backend.md) §6; pola test: [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) §3 dan [tests.md](tests.md) §3.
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

## 5. Seeder/factory terkait

Tidak ada. Tidak ada seeder atau factory yang membuat baris `notifications`; test membuat baris lewat `$user->notifications()->create([...])` ([tests.md](tests.md) §3).
