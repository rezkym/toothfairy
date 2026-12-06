# Domain 11 — Pengaturan Admin: data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel apa yang dimiliki domain ini (pengaturan sistem dan teks persetujuan berversi), aturan datanya, kunci, transaksi, dan seeder awalnya. |
| Sumber kebenaran | `database/migrations/2026_11_07_153652_create_consent_texts_table.php`, `database/migrations/2026_11_07_153654_create_system_settings_table.php`, `app/Models/ConsentText.php`, `app/Models/SystemSetting.php`, `app/Enums/SystemSettingKey.php`, `app/Enums/ConsentType.php`, `database/seeders/ConsentTextSeeder.php`, `database/seeders/SystemSettingSeeder.php`, `database/factories/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [ui.md](ui.md), [tests.md](tests.md), [01-auth-account/data.md](../01-auth-account/data.md), [02-access-organization/data.md](../02-access-organization/data.md), [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), [10-reports-audit/spec.md](../10-reports-audit/spec.md), [12-whatsapp-service/data.md](../12-whatsapp-service/data.md), [03-data-model.md](../../03-data-model.md), [09-open-items.md](../../09-open-items.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Rancangan adalah aturan yang sudah disetujui user; kodenya pekerjaan terpisah (lihat [09-open-items.md](../../09-open-items.md)). Nama tabel, kolom, dan kunci rancangan `[VERIFIKASI saat tiket]`. Jangan membaca rancangan seolah migrasinya sudah ada.

## 1. Tabel milik domain

### A. Keadaan sekarang: `system_settings`

Satu baris per pengaturan: kunci teks, nilai JSON. Sumber: migrasi `2026_11_07_153654_create_system_settings_table.php:14-19`; bentuk persis dikunci `tests/Feature/Database/SystemSettingsSchemaTest.php`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `key` | varchar(100) | tidak | - | **kunci primer** (string, bukan auto increment) |
| `value` | json | tidak | - | nilai pengaturan; model memberi cast `json` (`app/Models/SystemSetting.php:22`) |
| `updated_by_user_id` | bigint unsigned | ya | null | FK ke `users.id`, `restrictOnDelete`; akun yang terakhir mengubah nilai |
| `created_at`, `updated_at` | timestamp | ya | null | waktu dibuat dan terakhir ditulis |

Indeks: kunci primer `key`; indeks FK `updated_by_user_id` (otomatis dari FK).

Model `App\Models\SystemSetting`: `fillable` `key`, `value`, `updated_by_user_id`; atribut `#[Table(key: 'key', keyType: 'string', incrementing: false)]` (`app/Models/SystemSetting.php:12-13`). Kunci primer tidak diberi cast enum (Laravel melarang cast kunci primer); validasi kunci lewat enum dilakukan di FormRequest ([backend.md](backend.md) §2).

Satu kunci terdaftar: `default_session_capacity` (enum `App\Enums\SystemSettingKey::DefaultSessionCapacity`, `app/Enums/SystemSettingKey.php:7`). Nilai bawaan seeder **5** (`database/seeders/SystemSettingSeeder.php:15`). Nilai yang boleh disimpan lewat layar: bilangan bulat 1 sampai 65535 ([backend.md](backend.md) §2). Arti kuota (dipakai form jadwal, sesi, dan onboarding sebagai isian awal) dimiliki [03-schedule-sessions](../03-schedule-sessions/spec.md); domain ini hanya menyimpan nilainya.

Pembaca nilai di domain lain: `app/Http/Controllers/Staff/SessionController.php:55`, `app/Http/Controllers/Staff/PracticeScheduleController.php:47`, `app/Http/Controllers/Staff/AssignmentOnboardingController.php:62` (semua `findOrFail('default_session_capacity')->value`).

### A. Keadaan sekarang: `consent_texts`

Satu baris per versi teks persetujuan. Sumber: migrasi `2026_11_07_153652_create_consent_texts_table.php:14-25`; bentuk persis dikunci `tests/Feature/Database/ConsentTextsSchemaTest.php`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned, auto increment | tidak | - | kunci primer |
| `consent_type` | varchar(30) | tidak | - | nilai enum `ConsentType` (saat ini hanya `privacy_notice`; lihat [spec.md](spec.md) §6) |
| `version` | int unsigned | tidak | - | nomor versi per jenis, mulai 1 |
| `title` | varchar(200) | tidak | - | judul |
| `body` | longText | tidak | - | isi teks (Markdown sederhana: paragraf, daftar bernomor, tebal) |
| `is_active` | boolean | tidak | `false` | versi yang berlaku; satu per jenis (§2) |
| `published_by_user_id` | bigint unsigned | ya | null | FK ke `users.id`, `restrictOnDelete`; akun yang terakhir mengaktifkan |
| `published_at` | datetime | ya | null | waktu aktivasi terakhir |
| `created_at`, `updated_at` | timestamp | ya | null | waktu dibuat dan terakhir ditulis |

Indeks: kunci primer `id`; **unik `(consent_type, version)`** (`:24`); indeks FK `published_by_user_id`.

Model `App\Models\ConsentText`: `fillable` `consent_type`, `version`, `title`, `body`, `is_active`, `published_by_user_id`, `published_at`; cast `consent_type` ke enum `ConsentType`, `version` integer, `is_active` boolean, `published_at` datetime (`app/Models/ConsentText.php:18-33`). Tidak ada relasi Eloquent yang dideklarasikan.

Tabel `consents` (bukti persetujuan per akun dan versi: `user_id`, `consent_text_id`, `accepted_at`, `ip_address`; unik `(user_id, consent_text_id)`; FK `restrictOnDelete` ke `users` dan `consent_texts`; tanpa `created_at`/`updated_at`) dimiliki [01-auth-account/data.md](../01-auth-account/data.md). Domain ini hanya bergantung padanya: versi `consent_texts` yang sudah dirujuk satu baris `consents` tidak dapat dihapus karena FK `restrictOnDelete` (`2026_11_07_153653_create_consents_table.php:17`), dan memang tidak ada route hapus ([backend.md](backend.md) §1).

### A. Keadaan sekarang: tabel lain yang disebut rancangan lama

- `activity_log` (audit lintas modul, paket Spatie Activitylog): dimiliki [10-reports-audit](../10-reports-audit/data.md). Domain ini hanya menulis baris dengan nama log `system-settings`, `consents`, dan `whatsapp` ([backend.md](backend.md) §3).
- Tidak ada tabel `export_jobs` di migrasi (`database/migrations/` tidak memuatnya); ekspor laporan dimiliki [10-reports-audit](../10-reports-audit/spec.md).
- Kolom `scope` dan `updated_by` pada `system_settings` yang tertulis di rancangan PRD lama tidak ada di kode; kolom nyata adalah `key`, `value`, `updated_by_user_id`, `created_at`, `updated_at` (tabel di atas).

### B. Rancangan disetujui: kuota maksimal 10 per sesi, tabel per cabang

Aturan yang disetujui user:
- Batas bisnis kuota awal adalah **maksimal 10 pasien per sesi**, dapat diubah.
- Disimpan dalam bentuk **tabel per cabang** (satu baris kuota per cabang).
- Superadmin menetapkan nilai bawaan, menerapkannya ke **semua cabang** atau **satu cabang**, dan melihat kuota semua cabang beserta perubahannya.
- Admin cabang hanya mengubah kuota cabangnya sendiri.
- Data jadwal dan sesi yang sudah ada tidak diubah otomatis.

Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md). Keadaan kode sekarang: satu nilai global `default_session_capacity` (tabel di atas), batas atas 65535 pada lima FormRequest ([backend.md](backend.md) §2), seeder bawaan 5. Nama tabel dan kolom kuota per cabang `[VERIFIKASI saat tiket]`.

Terbuka (ditulis di [09-open-items.md](../../09-open-items.md)): (1) bentuk "tahu perubahan" bagi Superadmin (daftar perubahan di layar, lonceng, atau cukup catatan aktivitas); (2) apakah nilai bawaan `system_settings.default_session_capacity` ikut per cabang atau tetap satu nilai global di samping tabel per cabang; (3) hak Admin cabang atas kuota dibanding arah hak Admin cabang yang belum diputuskan. Pemilik aturan kuota dan jadwal adalah [03-schedule-sessions](../03-schedule-sessions/spec.md); domain ini hanya menyimpan dan menampilkan nilainya.

### B. Rancangan disetujui: pengaturan kontak bantuan

Dua pengaturan baru milik Superadmin: "Nomor bantuan klinik" dan "Jam layanan" (opsional). Dipakai di halaman Lupa sandi dan di pesan gagal kirim OTP (teks pemakaian dimiliki [01-auth-account](../01-auth-account/spec.md)). Kolom opsional "Nomor kontak cabang" pada data cabang dimiliki [02-access-organization/data.md](../02-access-organization/data.md). Bentuk simpan (kunci baru di `SystemSettingKey` dengan nilai json teks, atau tabel lain), format nomor, dan batas panjang `[VERIFIKASI saat tiket]`; keadaan kode sekarang hanya mengizinkan satu kunci bernilai bilangan bulat (§1.A).

### B. Rancangan disetujui: pengaturan masa simpan catatan aktivitas

Masa simpan diatur Superadmin per kelompok catatan aktivitas (kelompok yang sama dengan saringan Audit log).
- **Empat kelompok terkunci selamanya** (tidak dapat dipendekkan): Rekam medis, Berkas medis, Hak ubah rekam medis (kelompok baru), Pengaturan sistem.
- **Sebelas kelompok lain**: bawaan 365 hari; pilihan 1, 2, 3, 5, 10 tahun atau Selamanya; tanpa angka bebas (minimal 1 tahun).
- Baris tambahan "Pengiriman WhatsApp" (catatan `whatsapp_delivery_attempts`, [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §1): bawaan 1 tahun, pilihan sama, bukan kelompok terkunci.

Keadaan kode sekarang: satu batas global `clean_after_days = 365` (`config/activitylog.php:13`), dua nama log dikecualikan permanen `medical-records` dan `medical-files` (`app/Actions/Admin/CleanAuditLogs.php:16`), dibersihkan harian 03:00 zona klinik (`routes/console.php:18`). Belum diterapkan di kode; pekerjaan terpisah. "Nama teknis ditetapkan saat implementasi": nama `log_name` kelompok baru, bentuk simpan masa simpan per kelompok, perlakuan log tanpa nama (`log_name` NULL), dan batas aksi `revoke_assignment` `[VERIFIKASI saat tiket]` (ditulis di [09-open-items.md](../../09-open-items.md)). Daftar kelompok audit dimiliki [10-reports-audit](../10-reports-audit/spec.md); aturan retensi umum [04-security-privacy.md](../../04-security-privacy.md). Aturan layar dan validasinya di [spec.md](spec.md) §4 dan [ui.md](ui.md).

## 2. Invarian

| Invarian | Penegak | Sumber |
|---|---|---|
| `(consent_type, version)` unik | indeks unik basis data | migrasi `consent_texts` `:24` |
| Nomor versi baru = versi terbesar jenis itu + 1 (1 bila belum ada), meski ada lubang atau versi nonaktif yang lebih tinggi | `CreateConsentTextVersion` | `app/Actions/Consents/CreateConsentTextVersion.php:19-22` |
| Versi yang sudah tersimpan tidak pernah berubah isinya (`title`, `body`) dan tidak pernah dihapus; tidak ada route ubah, hapus, atau nonaktifkan | tidak adanya route; hanya `is_active`, `published_by_user_id`, `published_at` yang ditulis ulang saat aktivasi | `routes/admin.php:23-26`; `tests/Feature/Admin/ConsentTextManagementTest.php:245` |
| Versi baru selalu `is_active = false`, tanpa penerbit dan tanpa waktu terbit | `CreateConsentTextVersion` | `CreateConsentTextVersion.php:25` |
| Paling banyak satu versi aktif per jenis | `PublishConsentText` (transaksi, bukan batasan basis data; migrasi tidak punya indeks unik `is_active`) | `app/Actions/Consents/PublishConsentText.php:19-30`; data lama dengan dua aktif dirapikan jadi satu: `ConsentTextManagementTest.php:141` |
| Mengaktifkan versi yang sudah menjadi satu-satunya aktif = tanpa tulis dan tanpa audit | `PublishConsentText` | `PublishConsentText.php:24-26`; `ConsentTextManagementTest.php:195` |
| Mengaktifkan versi lama (rollback) boleh; `published_by_user_id` dan `published_at` ditimpa, riwayat ada di audit `consents` | `PublishConsentText` | `PublishConsentText.php:30`; `ConsentTextManagementTest.php:151` |
| Tidak ada cara menonaktifkan tanpa pengganti; tanpa versi aktif, gerbang persetujuan dan halaman persetujuan menjawab 404 | tidak adanya route; `firstOrFail()` di gerbang | `app/Http/Middleware/EnsureConsentIsCurrent.php:24-26`; `tests/Feature/Consents/ConsentTextVersionTest.php:193` |
| `title` maksimal 200 karakter; `body` maksimal 20000 karakter | FormRequest (kolom `body` longText tidak membatasi) | `StoreConsentTextRequest.php:13,25-26` |
| `body` disimpan apa adanya (tanpa `strip_tags`); HTML mentah tampil sebagai teks | `CreateConsentTextVersion` dan komponen render | `ConsentTextManagementTest.php:100`; `resources/js/components/consents/consent-text-body.tsx:4-11` |
| Versi `consent_texts` yang sudah dirujuk `consents` tidak dapat dihapus | FK `restrictOnDelete` | migrasi `consents` `:17` |
| `system_settings.key` unik (kunci primer) dan hanya kunci terdaftar yang dapat ditulis lewat layar | kunci primer; `Rule::enum(SystemSettingKey::class)` | `UpdateSystemSettingRequest.php:23` |
| Baris pengaturan yang hilang menghasilkan 404 tanpa nilai cadangan dan tanpa membuat baris | `findOrFail` | `SystemSettingController.php:25`; `UpdateSystemSetting.php:15`; `tests/Feature/Admin/SystemSettingManagementTest.php:135` |
| Nilai sama dengan nilai tersimpan = tanpa tulis ulang, tanpa ubah `updated_by_user_id`, tanpa audit | `UpdateSystemSetting` | `UpdateSystemSetting.php:16-18`; `SystemSettingManagementTest.php:55` |
| Akun yang masih dirujuk `updated_by_user_id` atau `published_by_user_id` tidak dapat dihapus | FK `restrictOnDelete` | kedua migrasi |

## 3. Transaksi & locking

| Operasi | Transaksi dan kunci | Sumber |
|---|---|---|
| Simpan versi baru | `DB::transaction`: baca `max(version)` jenis itu dengan `lockForUpdate`, buat baris, tulis audit `create_consent_text`; audit gagal membatalkan simpan | `CreateConsentTextVersion.php:18-33`; `ConsentTextManagementTest.php:329` |
| Aktifkan versi | `DB::transaction`: kunci **semua** versi jenis itu berurutan `id` (`lockForUpdate`), nonaktifkan yang aktif lain, aktifkan target, isi penerbit dan waktu, tulis audit `publish_consent_text`; audit gagal membatalkan aktivasi | `PublishConsentText.php:18-37`; `ConsentTextManagementTest.php:329` |
| Ubah pengaturan sistem | `DB::transaction`: kunci baris pengaturan (`lockForUpdate`), bandingkan nilai, tulis nilai dan `updated_by_user_id`, tulis audit `update_system_setting`; audit gagal membatalkan nilai dan pengubah | `UpdateSystemSetting.php:14-28`; `SystemSettingManagementTest.php:143` |

Pada audit `system-settings`, `subject` kosong karena kunci primer pengaturan berupa string sedangkan `subject_id` audit bertipe bigint; identitas pengaturan ada di properti `key` (`UpdateSystemSetting.php:22-25`).

Tidak ada tes balapan (`tests/Concurrency/`) untuk domain ini: pengaman balapan di atas (kunci baris) hanya diuji berurutan. `[VERIFIKASI saat tiket]` bila tes Concurrency untuk aktivasi serentak diinginkan.

## 4. ERD mermaid domain

```mermaid
erDiagram
    USERS ||--o{ SYSTEM_SETTINGS : "updated_by_user_id (restrict)"
    USERS ||--o{ CONSENT_TEXTS : "published_by_user_id (restrict)"
    CONSENT_TEXTS ||--o{ CONSENTS : "consent_text_id (restrict)"
    USERS ||--o{ CONSENTS : "user_id (restrict)"

    SYSTEM_SETTINGS {
        string key PK "varchar(100)"
        json value
        bigint updated_by_user_id FK "nullable"
        timestamp created_at
        timestamp updated_at
    }
    CONSENT_TEXTS {
        bigint id PK
        string consent_type "varchar(30)"
        int version "unik bersama consent_type"
        string title "varchar(200)"
        longtext body
        boolean is_active "default false"
        bigint published_by_user_id FK "nullable"
        datetime published_at "nullable"
        timestamp created_at
        timestamp updated_at
    }
    CONSENTS {
        bigint id PK
        bigint user_id FK
        bigint consent_text_id FK
        datetime accepted_at
        string ip_address "nullable"
    }
```

`CONSENTS` dan `USERS` dimiliki [01-auth-account/data.md](../01-auth-account/data.md); digambar hanya untuk menunjukkan ketergantungan.

## 5. Seeder/factory terkait

| Berkas | Isi | Catatan |
|---|---|---|
| `database/seeders/SystemSettingSeeder.php` | `firstOrCreate` kunci `default_session_capacity` bernilai **5** (`:13-16`) | Seed ulang mempertahankan nilai yang sudah diatur admin (`tests/Feature/Database/SystemSettingSeederTest.php:27`) |
| `database/seeders/ConsentTextSeeder.php` | `firstOrCreate` `(privacy_notice, versi 1)`, judul "Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi", tujuh butir isi, `is_active = true`, tanpa penerbit dan tanpa waktu terbit (`:13-32`) | Seed ulang mempertahankan teks dan versi aktif pilihan admin (`tests/Feature/Database/ConsentTextSeederTest.php:45`). Isi versi 1 memuat penanda "[alamat klinik]" dan "[nomor kontak klinik]" di butir 7 (`:28`); teks lengkapnya di [ui.md](ui.md) §4. Seeder ini dipanggil di semua lingkungan, termasuk production (`database/seeders/DatabaseSeeder.php:14-20`); hanya `DemoDataSeeder` dibatasi ke `local`, `testing`, `staging` (`:22-24`) |
| `database/seeders/RoleAndPermissionSeeder.php` | izin `settings.manage` (`:36`), `consent-texts.manage` (`:37`), `whatsapp.manage` (`:39`) masing-masing hanya untuk role `superadmin` | Pemilik daftar izin: [02-access-organization](../02-access-organization/data.md) §5 |
| `database/factories/SystemSettingFactory.php` | kunci `default_session_capacity`, nilai acak 1 sampai 20, `updated_by_user_id` null | untuk test |
| `database/factories/ConsentTextFactory.php` | jenis `privacy_notice`, versi acak unik, judul dan isi acak, `is_active` false, penerbit dan waktu terbit null | untuk test |
| `database/factories/ConsentFactory.php` | persetujuan acak (akun, teks, waktu sekarang, IPv4) | milik [01-auth-account](../01-auth-account/data.md); dipakai test domain ini |

Teks persetujuan versi 1 yang aktif di semua lingkungan dan penggantiannya sebelum data nyata: [spec.md](spec.md) §4 (aturan) dan [09-open-items.md](../../09-open-items.md) (cara penggantian dan telaah hukum).
