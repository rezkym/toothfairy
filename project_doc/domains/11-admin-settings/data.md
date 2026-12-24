# Domain 11 — Pengaturan Admin: data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel apa yang dimiliki domain ini (pengaturan sistem, kuota sesi per cabang, dan teks persetujuan berversi), aturan datanya, kunci, transaksi, dan seeder awalnya. |
| Sumber kebenaran | `database/migrations/2026_11_07_153652_create_consent_texts_table.php`, `database/migrations/2026_11_07_153654_create_system_settings_table.php`, `database/migrations/2026_12_15_11*_*branch_session_quotas*.php`, `app/Models/{ConsentText,SystemSetting,BranchSessionQuota}.php`, `app/Support/BranchSessionQuotas.php`, `app/Enums/SystemSettingKey.php`, `app/Enums/ConsentType.php`, `database/seeders/{ConsentTextSeeder,BranchSessionQuotaSeeder}.php`, `database/factories/` |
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

Tiga kunci terdaftar di enum `App\Enums\SystemSettingKey`: `audit_retention` (`AuditRetention`, di bawah), `help_contact_phone` (`HelpContactPhone`), dan `help_contact_hours` (`HelpContactHours`). Kuota sesi disimpan per cabang di `branch_session_quotas`, bukan di tabel ini; migrasi `2026_12_15_110100_move_default_session_capacity_to_branch_session_quotas.php` memindahkan nilai global lama ke tiap cabang dan menghapus kuncinya (lihat bagian berikut).

Kunci `audit_retention` (D-602): `value` berupa peta JSON `log_name` → `1`, `2`, `3`, `5`, `10`, atau `null` (Selamanya), untuk dua belas kelompok yang dapat diatur ([10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4) dan satu kunci tambahan `whatsapp-deliveries` untuk baris "Pengiriman WhatsApp" (masa simpan catatan di `whatsapp_delivery_attempts`, bukan kelompok catatan aktivitas). Tanpa seeder: baris dibuat oleh `UpdateAuditRetention` saat pertama kali ada perubahan; tanpa baris atau tanpa kunci di peta, masa simpannya 1 tahun (365 hari). Satu baris dibaca `AuditRetention::stored()` oleh pembersihan harian, `ListAuditRetention`, dan `UpdateAuditRetention`; nilai di luar pilihan dianggap tidak ada. Kunci ini ditulis lewat route masa simpan sendiri.

**Kunci Kontak bantuan** ([spec.md](spec.md) §4.A.2a): `help_contact_phone` dan `help_contact_hours` bernilai JSON teks. Tidak ada seeder dan tidak ada migrasi: baris yang belum ada berarti belum diisi. Pengosongan jam layanan disimpan sebagai literal JSON `null` (kolom `value` NOT NULL, sehingga bukan SQL NULL) dan dibaca sebagai `null` seperti baris yang tidak ada. Kolom opsional "Nomor kontak cabang" pada data cabang dimiliki [02-access-organization/data.md](../02-access-organization/data.md).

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

### A. Tabel lain yang berkaitan

- `activity_log` (audit lintas modul, paket Spatie Activitylog): dimiliki [10-reports-audit](../10-reports-audit/data.md). Domain ini hanya menulis baris dengan nama log `system-settings`, `consents`, dan `whatsapp` ([backend.md](backend.md) §3).
- Tidak ada tabel `export_jobs` di migrasi (`database/migrations/` tidak memuatnya); ekspor laporan dimiliki [10-reports-audit](../10-reports-audit/spec.md).
- Tabel `system_settings` tidak punya kolom `scope` maupun `updated_by`; kolomnya adalah `key`, `value`, `updated_by_user_id`, `created_at`, `updated_at` (tabel di atas).

### A. Keadaan sekarang: `branch_session_quotas`

Satu baris kuota sesi per cabang: kuota awal (isian awal form) dan batas maksimal (kuota terbesar untuk satu sesi). Sumber: migrasi `2026_12_15_110000_create_branch_session_quotas_table.php`; bentuk persis dikunci `tests/Feature/Database/BranchSessionQuotasSchemaTest.php`. Model `App\Models\BranchSessionQuota`, relasi `Branch::sessionQuota()` (hasOne); pembaca tunggal `App\Support\BranchSessionQuotas` ([backend.md](backend.md) §8, D-624).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned, auto increment | tidak | - | kunci primer |
| `branch_id` | bigint unsigned | tidak | - | FK ke `branches.id`, `restrictOnDelete`, **unik** (satu baris per cabang) |
| `initial_capacity` | smallint unsigned | tidak | - | kuota awal cabang; bawaan 5 (`config('clinic.session_quota.initial_capacity')`) |
| `max_capacity` | smallint unsigned | tidak | - | batas maksimal kuota satu sesi; bawaan 10 (`config('clinic.session_quota.max_capacity')`) |
| `updated_by_user_id` | bigint unsigned | ya | null | FK ke `users.id`, `restrictOnDelete`; akun yang terakhir mengubah nilai; `null` untuk baris dari seeder atau migrasi |
| `created_at`, `updated_at` | timestamp | ya | null | waktu dibuat dan terakhir ditulis |

Aturan yang disetujui user (D-623, D-624; aturan kuota milik [03-schedule-sessions](../03-schedule-sessions/spec.md) §4 "Kuota"):
- Batas maksimal kuota bawaan **10 pasien per sesi** per cabang, dapat diubah; kuota awal tidak boleh melebihi batas maksimal.
- Cabang tanpa baris memakai bawaan konfigurasi; baris dibuat saat pertama kali diubah lewat aplikasi atau oleh `BranchSessionQuotaSeeder`, sehingga cabang baru tidak membuat baris.
- Superadmin mengubah semua cabang dan menerapkan satu nilai ke semua cabang; Admin cabang mengubah cabangnya sendiri. Tiap baris menyimpan siapa dan kapan terakhir mengubah (`updated_by_user_id`, `updated_at`); riwayat lengkap di catatan aktivitas.
- Mengubah kuota tidak mengubah sesi atau jadwal yang sudah ada.
- **Migrasi data** `2026_12_15_110100_move_default_session_capacity_to_branch_session_quotas.php` (sekali jalan): untuk tiap cabang yang belum punya baris, kuota awal = nilai global `default_session_capacity` tersimpan (hilang = 5) dan batas maksimal = 10, kecuali nilai global lebih dari 10 (maka batas = nilai itu agar kuota yang sudah berlaku tetap sah); lalu baris global dihapus. `down()` memulihkan baris global dari kuota awal cabang dengan id terkecil (tanpa cabang: 5). Dikunci `tests/Feature/Database/MoveDefaultSessionCapacityMigrationTest.php`.

### B. Pengaturan masa simpan catatan aktivitas dan catatan pengiriman WhatsApp

Masa simpan diatur Superadmin per kelompok catatan aktivitas, ditambah satu baris "Pengiriman WhatsApp" (kunci peta `whatsapp-deliveries`). Aturan, daftar kelompok, kelompok terkunci, nilai bawaan, dan pembersihan dimiliki [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4 dan §6.1; baris "Pengiriman WhatsApp" mengatur catatan `whatsapp_delivery_attempts` ([12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §1) dan dibersihkan perintah tersendiri ([12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6.A). Domain ini hanya menyimpan nilai pilihan Superadmin; aturan layar dan validasinya di [spec.md](spec.md) §4.B.3 dan [ui.md](ui.md).

Keadaan kode sekarang: bentuk simpan masa simpan per kelompok ada di §1.A (kunci `audit_retention`); nama kelompok baru `medical-edit-rights`, perlakuan catatan tanpa nama kelompok (365 hari), dan batas aksi `revoke_assignment` (tetap di `access`) ditetapkan di [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4. Baris "Pengiriman WhatsApp" memakai kunci `whatsapp-deliveries` pada peta yang sama (§1.A); tanpa kunci itu masa simpannya 1 tahun. Aturan retensi umum: [04-security-privacy.md](../../04-security-privacy.md).

## 2. Invarian

| Invarian | Penegak | Sumber |
|---|---|---|
| `(consent_type, version)` unik | indeks unik basis data | migrasi `consent_texts` `:24` |
| Nomor versi baru = versi terbesar jenis itu + 1 (1 bila belum ada), meski ada lubang atau versi nonaktif yang lebih tinggi | `ResolveNextConsentTextVersion`, dipakai `CreateConsentTextVersion` dan `ConsentTextFactory` | `app/Actions/Consents/ResolveNextConsentTextVersion.php:13-15`; `CreateConsentTextVersion.php:25` |
| Versi yang sudah tersimpan tidak pernah berubah isinya (`title`, `body`) dan tidak pernah dihapus; tidak ada route ubah, hapus, atau nonaktifkan | tidak adanya route; hanya `is_active`, `published_by_user_id`, `published_at` yang ditulis ulang saat aktivasi | `routes/admin.php:37-40`; `tests/Feature/Admin/ConsentTextManagementTest.php:245` |
| Versi baru selalu `is_active = false`, tanpa penerbit dan tanpa waktu terbit | `CreateConsentTextVersion` | `CreateConsentTextVersion.php:28` |
| Paling banyak satu versi aktif per jenis | `PublishConsentText` (transaksi, bukan batasan basis data; migrasi tidak punya indeks unik `is_active`) | `app/Actions/Consents/PublishConsentText.php:19-30`; data lama dengan dua aktif dirapikan jadi satu: `ConsentTextManagementTest.php:141` |
| Mengaktifkan versi yang sudah menjadi satu-satunya aktif = tanpa tulis dan tanpa audit | `PublishConsentText` | `PublishConsentText.php:24-26`; `ConsentTextManagementTest.php:195` |
| Mengaktifkan versi lama (rollback) boleh; `published_by_user_id` dan `published_at` ditimpa, riwayat ada di audit `consents` | `PublishConsentText` | `PublishConsentText.php:30`; `ConsentTextManagementTest.php:151` |
| Tidak ada cara menonaktifkan tanpa pengganti; tanpa versi aktif, gerbang persetujuan dan halaman persetujuan menjawab 404 | tidak adanya route; `firstOrFail()` di gerbang | `app/Http/Middleware/EnsureConsentIsCurrent.php:24-26`; `tests/Feature/Consents/ConsentTextVersionTest.php:193` |
| `title` maksimal 200 karakter; `body` maksimal 20000 karakter | FormRequest (kolom `body` longText tidak membatasi) | `StoreConsentTextRequest.php:13,25-26` |
| `body` disimpan apa adanya (tanpa `strip_tags`); HTML mentah tampil sebagai teks | `CreateConsentTextVersion` dan komponen render | `ConsentTextManagementTest.php:100`; `resources/js/components/consents/consent-text-body.tsx:4-11` |
| Versi `consent_texts` yang sudah dirujuk `consents` tidak dapat dihapus | FK `restrictOnDelete` | migrasi `consents` `:17` |
| `system_settings.key` unik (kunci primer); masa simpan dan Kontak bantuan ditulis lewat route masing-masing dengan kunci tetap | kunci primer; route dan FormRequest sendiri | `UpdateAuditRetentionRequest.php`; `UpdateHelpContactRequest.php` |
| Satu baris kuota per cabang; cabang tanpa baris dibaca sebagai bawaan konfigurasi tanpa membuat baris; kuota awal tidak melebihi batas maksimal | `branch_session_quotas.branch_id` unik; `BranchSessionQuotas::resolve`; `SessionQuotaRequest::after()` | `BranchSessionQuotasSchemaTest.php`; `BranchSessionQuotasTest.php`; `SystemSettingManagementTest.php` |
| Nilai kuota sama dengan nilai berlaku (baris atau bawaan) = tanpa tulis ulang, tanpa ubah `updated_by_user_id`, tanpa audit | `UpdateBranchSessionQuota` | `UpdateBranchSessionQuota.php`; `SystemSettingManagementTest.php` |
| Akun yang masih dirujuk `updated_by_user_id` atau `published_by_user_id` tidak dapat dihapus | FK `restrictOnDelete` | kedua migrasi |

## 3. Transaksi & locking

| Operasi | Transaksi dan kunci | Sumber |
|---|---|---|
| Simpan versi baru | `DB::transaction`: baca `max(version)` jenis itu dengan `lockForUpdate` (lewat `ResolveNextConsentTextVersion`), buat baris, tulis audit `create_consent_text`; audit gagal membatalkan simpan | `CreateConsentTextVersion.php:22-36`; `ResolveNextConsentTextVersion.php:13`; `ConsentTextManagementTest.php:329` |
| Aktifkan versi | `DB::transaction`: kunci **semua** versi jenis itu berurutan `id` (`lockForUpdate`), nonaktifkan yang aktif lain, aktifkan target, isi penerbit dan waktu, tulis audit `publish_consent_text`; audit gagal membatalkan aktivasi | `PublishConsentText.php:18-37`; `ConsentTextManagementTest.php:329` |
| Ubah kuota satu cabang | `DB::transaction`: kunci baris `branches` cabang itu (`lockForUpdate`; baris kuota bisa belum ada), bandingkan nilai berlaku, `updateOrCreate` baris kuota dengan `updated_by_user_id`, tulis audit `update_branch_session_quota`; audit gagal membatalkan nilai dan pengubah | `UpdateBranchSessionQuota.php`; `SystemSettingManagementTest.php` |
| Terapkan kuota ke semua cabang | satu `DB::transaction` yang memanggil langkah di atas per cabang urut `id`; satu audit per cabang yang berubah; audit gagal membatalkan semua cabang | `ApplySessionQuotaToAllBranches.php`; `SystemSettingManagementTest.php` |

Pada audit `system-settings`, `subject` kosong: kunci primer pengaturan berupa string sedangkan `subject_id` audit bertipe bigint, dan audit kuota mencatat cabangnya di properti `branch_id` (`UpdateBranchSessionQuota.php`).

Tidak ada tes balapan (`tests/Concurrency/`) untuk domain ini: pengaman balapan di atas (kunci baris) hanya diuji berurutan. `[VERIFIKASI saat tiket]` bila tes Concurrency untuk aktivasi serentak diinginkan.

## 4. ERD mermaid domain

```mermaid
erDiagram
    USERS ||--o{ SYSTEM_SETTINGS : "updated_by_user_id (restrict)"
    USERS ||--o{ BRANCH_SESSION_QUOTAS : "updated_by_user_id (restrict)"
    BRANCHES ||--o| BRANCH_SESSION_QUOTAS : "branch_id unik (restrict)"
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
    BRANCH_SESSION_QUOTAS {
        bigint id PK
        bigint branch_id FK "unik"
        smallint initial_capacity
        smallint max_capacity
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
| `database/seeders/BranchSessionQuotaSeeder.php` | `firstOrCreate` satu baris per cabang dengan bawaan 5/10 (`BranchSessionQuotas::defaults()`); dipanggil `DatabaseSeeder` di semua lingkungan | Seed ulang mempertahankan nilai yang sudah diatur admin (`tests/Feature/Database/BranchSessionQuotaSeederTest.php`) |
| `database/seeders/ConsentTextSeeder.php` | `firstOrCreate` `(privacy_notice, versi 1)`, judul "Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi", tujuh butir isi, `is_active = true`, tanpa penerbit dan tanpa waktu terbit (`:13-32`) | Seed ulang mempertahankan teks dan versi aktif pilihan admin (`tests/Feature/Database/ConsentTextSeederTest.php:45`). Isi versi 1 memuat penanda "[alamat klinik]" dan "[nomor kontak klinik]" di butir 7 (`:28`); teks lengkapnya di [ui.md](ui.md) §4. Seeder ini dipanggil di semua lingkungan, termasuk production (`database/seeders/DatabaseSeeder.php:14-21`); hanya `DemoDataSeeder` dibatasi ke `local`, `testing`, `staging` (`:23-25`) |
| `database/seeders/RoleAndPermissionSeeder.php` | izin `settings.manage` (`:36`), `consent-texts.manage` (`:37`), `whatsapp.manage` (`:39`) masing-masing hanya untuk role `superadmin` | Pemilik daftar izin: [02-access-organization](../02-access-organization/data.md) §5 |
| (tanpa seeder) `audit_retention` | baris dibuat saat pertama kali Superadmin mengubah satu baris masa simpan; tanpa baris, semua kelompok yang dapat diatur dan "Pengiriman WhatsApp" bernilai bawaan 1 tahun | `UpdateAuditRetention` ([10-reports-audit/data.md](../10-reports-audit/data.md)) |
| `database/factories/SystemSettingFactory.php` | kunci `help_contact_phone`, nilai nomor telepon acak, `updated_by_user_id` null | untuk test |
| `database/factories/BranchSessionQuotaFactory.php` | cabang baru, kuota awal 5, batas maksimal 10, `updated_by_user_id` null | untuk test |
| `database/factories/ConsentTextFactory.php` | jenis `privacy_notice`, versi diisi saat disimpan oleh `ResolveNextConsentTextVersion` (aturan aplikasi yang sama: terbesar jenis itu + 1; nilai eksplisit dihormati; `make()` dan `raw()` belum berversi), judul dan isi acak, `is_active` false, penerbit dan waktu terbit null | untuk test; aturan factory bernomor: [06-testing-konvensi.md](../../06-testing-konvensi.md#factory-dan-data-uji) |
| `database/factories/ConsentFactory.php` | persetujuan acak (akun, teks, waktu sekarang, IPv4) | milik [01-auth-account](../01-auth-account/data.md); dipakai test domain ini |

Teks persetujuan versi 1 yang aktif di semua lingkungan dan penggantiannya sebelum data nyata: [spec.md](spec.md) §4 (aturan) dan [09-open-items.md](../../09-open-items.md) (cara penggantian dan telaah hukum).
