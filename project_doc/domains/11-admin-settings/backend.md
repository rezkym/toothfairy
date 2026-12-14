# Domain 11 — Pengaturan Admin: backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, FormRequest, Action, Policy, props Inertia, audit, dan pesan galat apa yang melayani pengaturan sistem, teks persetujuan berversi, dan halaman status WhatsApp admin. |
| Sumber kebenaran | `routes/admin.php`, `app/Http/Controllers/Admin/{SystemSettingController,HelpContactController,ConsentTextController,WhatsappConnectionController}.php`, `app/Http/Requests/Admin/`, `app/Rules/ContactPhone.php`, `app/Actions/Admin/`, `app/Actions/Consents/`, `app/Policies/{SystemSettingPolicy,ConsentTextPolicy}.php`, `app/Http/Resources/`, `app/Support/WhatsappStatusData.php`, `lang/id/{system-settings,consent-texts,whatsapp}.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md), [01-auth-account/backend.md](../01-auth-account/backend.md), [02-access-organization/backend.md](../02-access-organization/backend.md), [03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md), [10-reports-audit/backend.md](../10-reports-audit/backend.md), [02-architecture.md](../../02-architecture.md), [04-security-privacy.md](../../04-security-privacy.md), [09-open-items.md](../../09-open-items.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Rancangan adalah aturan yang sudah disetujui user; kodenya pekerjaan terpisah (lihat [09-open-items.md](../../09-open-items.md)). Nama route, kelas, dan kolom rancangan `[VERIFIKASI saat tiket]`.

## 1. Route

### A. Keadaan sekarang

Semua route berada di grup `Route::middleware(['auth'])->prefix('admin')->name('admin.')` (`routes/admin.php:19`). Grup middleware `web` menambahkan gerbang sandi sementara, gerbang persetujuan, dan gerbang onboarding asisten untuk semua route berlogin (`bootstrap/app.php:27-33`; gerbang itu dimiliki [01-auth-account](../01-auth-account/backend.md)). Tidak ada URL yang memuat parameter pengaturan: kuncinya dikirim di badan permintaan.

| Nama | Metode dan URL | Middleware / izin | Controller@aksi | Halaman Inertia |
|---|---|---|---|---|
| `admin.settings.index` | `GET /admin/settings` (`routes/admin.php:20`) | `auth`; `Gate::authorize('viewAny', SystemSetting::class)` di controller (`SystemSettingController.php:24`) | `SystemSettingController@index` | `admin/settings` |
| `admin.settings.update` | `PATCH /admin/settings` (`:17`) | `auth`; `UpdateSystemSettingRequest::authorize()` memanggil `Gate::allows('update', SystemSetting::class)` | `SystemSettingController@update` | redirect ke `admin.settings.index` |
| `admin.settings.audit-retention.update` | `PATCH /admin/settings/audit-retention` (`routes/admin.php`) | `auth`; `UpdateAuditRetentionRequest::authorize()` memanggil `Gate::allows('updateAuditRetention', SystemSetting::class)` (role Superadmin dan `settings.manage`) | `AuditRetentionController@update` | redirect ke `admin.settings.index` |
| `admin.settings.help-contact.update` | `PATCH /admin/settings/help-contact` | `auth`; `UpdateHelpContactRequest::authorize()` memanggil `Gate::allows('update', SystemSetting::class)` | `HelpContactController@update` | redirect ke `admin.settings.index` |
| `admin.consent-texts.index` | `GET /admin/consent-texts` (`:23`) | `auth`; `IndexConsentTextRequest::authorize()` memanggil `Gate::authorize('viewAny', ConsentText::class)` | `ConsentTextController@index` | `admin/consent-texts/index` |
| `admin.consent-texts.show` | `GET /admin/consent-texts/{consentText}` (`:24`) | `auth`; `Gate::authorize('view', $consentText)` (`ConsentTextController.php:36`) | `ConsentTextController@show` | `admin/consent-texts/show` |
| `admin.consent-texts.store` | `POST /admin/consent-texts` (`:25`) | `auth`; `StoreConsentTextRequest::authorize()` memanggil `can('create', ConsentText::class)` | `ConsentTextController@store` | redirect ke `admin.consent-texts.show` versi baru |
| `admin.consent-texts.activate` | `POST /admin/consent-texts/{consentText}/activate` (`:26`) | `auth`; `Gate::authorize('publish', $consentText)` (`ConsentTextController.php:59`) | `ConsentTextController@activate` | redirect ke `admin.consent-texts.index` |
| `admin.whatsapp.show` | `GET /admin/whatsapp` (`:48`) | `auth`; `ShowWhatsappConnectionRequest` → ability `manage-whatsapp` (`WhatsappConnectionPolicy::manage`) | `WhatsappConnectionController@show` | `admin/whatsapp` |
| `admin.whatsapp.pairing-reset` | `POST /admin/whatsapp/pairing-reset` (`:49`) | `auth`; `ResetWhatsappPairingRequest` → ability `manage-whatsapp` | `WhatsappConnectionController@resetPairing` | redirect ke `admin.whatsapp.show` |

Tidak ada route ubah, hapus, atau nonaktifkan teks persetujuan; tidak ada halaman "buat" terpisah (editor ada di halaman detail); tidak ada endpoint JSON status WhatsApp dan tidak ada polling (penyegaran = muat ulang halaman). `{consentText}` memakai pengikatan model biasa: id yang tidak ada menghasilkan 404.

Status WhatsApp ditampilkan sebagai halaman HTML `GET /admin/whatsapp` (bukan endpoint JSON), dan teks persetujuan memakai empat route di atas (bukan satu `GET/POST /admin/consent-texts`). Daftar route final adalah `routes/admin.php`.

Route lain di file yang sama (kondisi gigi `tooth-conditions.*`, cabang, dokter, pengguna, audit log) dimiliki domain lain: kondisi gigi [07-odontogram](../07-odontogram/backend.md), cabang/dokter/pengguna [02-access-organization](../02-access-organization/backend.md), `admin.audit-log.index` [10-reports-audit](../10-reports-audit/backend.md). Izin `settings.manage` juga menjaga menu Kondisi gigi.

### B. Rancangan disetujui

Route baru untuk layar yang belum ada (nama dan URL `[VERIFIKASI saat tiket]`):
- Tabel kuota per cabang: baca semua cabang (Superadmin) atau cabangnya (Admin cabang); ubah satu cabang; terapkan nilai bawaan ke semua atau satu cabang. Aturan di [spec.md](spec.md) §4 "Kuota per cabang".
- Layar pengaturan masa simpan catatan aktivitas per kelompok: backend (§1.A) dan layar ([ui.md](ui.md) §2.A) sudah ada; layarnya Superadmin saja.
- Layar WhatsApp per nomor dan "Antrean pesan WhatsApp": route dan kontrak service dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §1.B; hak per aksi di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §2 (ringkasan: [spec.md](spec.md) §4.B.4). Route `admin.whatsapp.show` dan `admin.whatsapp.pairing-reset` di atas berubah bentuk bila layar per nomor berjalan (kode terpisah).

## 2. FormRequest

### A. Keadaan sekarang

| Kelas | Dipakai oleh | Otorisasi | Aturan |
|---|---|---|---|
| `UpdateSystemSettingRequest` (`app/Http/Requests/Admin/UpdateSystemSettingRequest.php`) | `admin.settings.update` | `Gate::allows('update', SystemSetting::class)` (`:14-17`) | `key`: `bail`, `required`, `Rule::enum(SystemSettingKey::class)->only([DefaultSessionCapacity])` (kunci masa simpan dan kunci kontak bantuan ditolak dengan pesan `key.enum`, sama seperti key asing; keduanya punya rute dan bentuk nilai sendiri); `value`: `bail`, `required`, `integer`, `min:1`, `max:65535` (`:23-24`) |
| `UpdateAuditRetentionRequest` (`app/Http/Requests/Admin/UpdateAuditRetentionRequest.php`) | `admin.settings.audit-retention.update` | `Gate::allows('updateAuditRetention', SystemSetting::class)` | `log_name`: `bail`, `required`, `string`, `Rule::in` sebelas kelompok yang dapat diatur (kelompok terkunci 422); `retention`: `bail`, `required`, `string`, `Rule::in` `1`, `2`, `3`, `5`, `10`, `forever` (angka JSON dibandingkan sebagai teks; boolean, pecahan, array ditolak); `confirm_shorten`: `sometimes`, `boolean`. Pesan galat: `lang/id/system-settings.php` (`audit_retention.*`) |
| `UpdateHelpContactRequest` (`app/Http/Requests/Admin/UpdateHelpContactRequest.php`) | `admin.settings.help-contact.update` | `Gate::allows('update', SystemSetting::class)` | `help_contact_phone`: `bail`, `required`, `string`, `ContactPhone`; `help_contact_hours`: `bail`, `nullable`, `string`, `max:100` (`HOURS_MAX_LENGTH`). Pangkas dan kosong-jadi-null dari middleware `TrimStrings` dan `ConvertEmptyStringsToNull` |
| `StoreConsentTextRequest` | `admin.consent-texts.store` | `user()->can('create', ConsentText::class)` (`:15-18`) | `consent_type`: `required`, `Rule::enum(ConsentType::class)`; `title`: `required`, `string`, `max:200`; `body`: `required`, `string`, `max:20000` (`BODY_MAX_LENGTH`, `:13`, `:23-27`) |
| `IndexConsentTextRequest` | `admin.consent-texts.index` | `Gate::authorize('viewAny', ConsentText::class)->allowed()` (`:10-13`) | turunan `PagedSearchListRequest`: `q` (boleh kosong, maksimal 100 karakter), `page` (`nullable`, `integer`, `min:1`), `per_page` (aturan `ListPagination::rules()`); `app/Http/Requests/SearchListRequest.php:29-35`, `Admin/PagedSearchListRequest.php:15-18` |
| `PagedSearchListRequest` | `admin.whatsapp.show` | `ShowWhatsappConnectionRequest` memanggil ability `manage-whatsapp` di `authorize()` | sama seperti di atas |

Pesan galat Indonesia (`messages()`/`attributes()`), semuanya dari `lang/id/`:

| Atribut / aturan | Pesan | Sumber |
|---|---|---|
| `key` `required` | Pilih pengaturan yang akan diubah. | `lang/id/system-settings.php:12` |
| `key` `enum` | Pengaturan ini tidak tersedia. | `lang/id/system-settings.php:13` |
| `value` `required` | Isi kuota default. | `lang/id/system-settings.php:20` |
| `value` `integer` | Kuota default harus berupa bilangan bulat. | `lang/id/system-settings.php:21` |
| `value` `min` | Kuota default minimal 1. | `lang/id/system-settings.php:22` |
| `value` `max` | Kuota default maksimal 65535. | `lang/id/system-settings.php:23` |
| `consent_type` `required`/`enum` | Jenis persetujuan tidak dikenal. | `lang/id/consent-texts.php:13` |
| `help_contact_phone` `required` | Isi nomor bantuan klinik. | `lang/id/system-settings.php` (`help_contact.phone_required`) |
| `help_contact_phone` format | Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka. | `lang/id/contact-phone.php` (`format`) |
| `help_contact_phone` panjang | Nomor bantuan klinik maksimal 30 karakter. | `lang/id/contact-phone.php` (`max`) |
| `help_contact_hours` `max` | Jam layanan maksimal 100 karakter. | `lang/id/system-settings.php` (`help_contact.hours_max`) |
| nama atribut `consent_type`, `title`, `body` | jenis persetujuan, judul, isi teks (dipakai pesan bawaan Laravel, mis. "judul wajib diisi") | `lang/id/consent-texts.php:7-11` |

`value` dikirim sebagai bilangan bulat (`(int) $request->validated('value')`, `SystemSettingController.php:40`); `'15'` bertipe teks diterima dan disimpan 15 (`tests/Feature/Admin/SystemSettingManagementTest.php:53`).

**Batas atas 65535 pada kuota (keadaan kode untuk rancangan kuota maksimal 10).** Batas bisnis yang disetujui (maksimal 10 pasien per sesi, [spec.md](spec.md) §4) belum ada di kode. Di kode, kuota divalidasi `integer|min:1|max:65535` di lima FormRequest:

| FormRequest | Baris | Atribut |
|---|---|---|
| `Admin/UpdateSystemSettingRequest` | `:24` | `value` (nilai bawaan global) |
| `Staff/UpdateSessionRequest` | `:24` | `capacity` |
| `Staff/StoreManualSessionRequest` | `:27` | `capacity` |
| `Staff/SavePracticeScheduleRequest` | `:35` | `default_capacity` |
| `Staff/CompleteAssignmentOnboardingRequest` | `:37` | `practice_schedules.*.default_capacity` |

Angka 65535 sama dengan batas kolom `unsignedSmallInteger` pada `appointment_sessions.capacity` (`database/migrations/2026_11_09_070002_create_appointment_sessions_table.php:18`) dan `practice_schedules.default_capacity` (`database/migrations/2026_11_09_070000_create_practice_schedules_table.php:19`); tidak ada keputusan bisnis yang menetapkannya.

Teks galat batas atas: `lang/id/system-settings.php:23` ("Kuota default maksimal 65535."). Seeder bawaan bernilai 5 (`database/seeders/SystemSettingSeeder.php:15`). Aturan kuota per sesi dan jadwal dimiliki [03-schedule-sessions](../03-schedule-sessions/backend.md) §2; domain ini hanya menulis nilai bawaannya.

Batas 65535 yang sama ada pada `session_duration_minutes` (`SavePracticeScheduleRequest.php:34`, `CompleteAssignmentOnboardingRequest.php:36`) dan `late_after_minutes` (`CompleteAssignmentOnboardingRequest.php:27`, `UpdateDoctorLateToleranceRequest.php:21`). Itu milik [03-schedule-sessions](../03-schedule-sessions/backend.md); domain ini tidak mengubah angkanya.

**Disetujui, belum di kode** (belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah)): toleransi pasien terlambat (`late_after_minutes`) dibatasi tidak lebih panjang dari jam praktik atau sesi terpanjang dokter itu, dan isiannya dinonaktifkan selama dokter belum punya jadwal ("Buat jadwal praktik dulu"). Aturan lengkap, termasuk saat jadwal atau sesi pertama dibuat: [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). Keadaan kode sekarang: batas atas hanya 65535 menit pada kedua request di atas, tanpa hubungan dengan jadwal dokter.

### B. Rancangan disetujui

- Aturan yang disetujui: batas kuota maksimal 10 pasien per sesi. Keadaan kode sekarang: batas 65535 (lima FormRequest di atas, `lang/id/system-settings.php:23`, tes). Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md).

## 3. Action

### A. Keadaan sekarang

Semua Action berada di `app/Actions/`, satu operasi bermakna bisnis per kelas, metode `handle()`.

| Action | Tugas | Audit | Sumber |
|---|---|---|---|
| `Admin\UpdateSystemSetting::handle(SystemSettingKey, int, User): SystemSetting` | menulis nilai di dalam transaksi dengan kunci baris; nilai sama = kembali tanpa tulis | `activity('system-settings')`, aksi `update_system_setting`, pelaku = pengubah, tanpa `subject`, properti `key`, `before.value`, `after.value` | `app/Actions/Admin/UpdateSystemSetting.php:12-29` |
| `Admin\UpdateAuditRetention::handle(string $logName, ?int $years, bool $confirmShorten, User): void` | dalam satu transaksi: nilai sama dengan yang berlaku (termasuk bawaan 1 tahun) kembali tanpa tulis; selain itu membuat baris `audit_retention` bila belum ada (`insertOrIgnore`), mengunci baris, membaca ulang nilai lama, menolak memperpendek (termasuk dari Selamanya) tanpa `confirmShorten` dengan `ValidationException` (`confirm_shorten`), lalu menulis peta dan audit; `null` = Selamanya | `activity('system-settings')`, aksi `update_audit_retention`, pelaku = pengubah, tanpa `subject`, properti `key` (`audit_retention`), `log_name`, `before.retention`, `after.retention` (`1`, `2`, `3`, `5`, `10`, atau `forever`) | `app/Actions/Admin/UpdateAuditRetention.php` |
| `Admin\ListAuditRetention::handle(): array` | 15 baris berurutan seperti spec 10 §6.1; untuk kelompok yang dapat diatur `estimates` = pilihan yang lebih pendek dari nilai sekarang → jumlah catatan kelompok itu yang lebih tua dari batas pilihan (`created_at <` sekarang − N × 365 hari), dihitung dengan satu query agregat (`SUM(CASE ...)` per pilihan, `GROUP BY log_name`) | - | `app/Actions/Admin/ListAuditRetention.php` |
| `Admin\UpdateHelpContact::handle(array, User): void` | per kunci kontak bantuan dalam satu transaksi dengan `lockForUpdate`: baris hilang dan nilai kosong dilewati; baris hilang dibuat; nilai berbeda ditulis (kosong disimpan sebagai literal JSON `null`); nilai sama dilewati | satu `activity('system-settings')`, aksi `update_system_setting`, pelaku = pengubah, tanpa `subject`, properti hanya `keys` (daftar kunci yang berubah), tanpa nomor; tidak ada baris bila tidak ada yang berubah | `app/Actions/Admin/UpdateHelpContact.php` |
| `Admin\ListConsentTexts::handle(?string, int): LengthAwarePaginator` | daftar versi berpaginasi: kolom `id`, `consent_type`, `version`, `title`, `is_active`, `published_at`, `created_at` (tanpa `body`); urut `consent_type`, `version` turun, `id` turun; `q` mencocokkan `title` (`LIKE` lewat `ListSearch::pattern`), dan bila `q` hanya angka juga `version` persis | - | `app/Actions/Admin/ListConsentTexts.php:19-28` |
| `Admin\ListConsentTexts::newVersionTargetId(): ?int` | id tujuan tombol "Buat versi baru": versi aktif; bila tidak ada, versi pertama menurut urutan daftar; daftar kosong = `null` | - | `ListConsentTexts.php:31-34` |
| `Consents\CreateConsentTextVersion::handle(ConsentType, string, string, User): ConsentText` | membuat versi baru nonaktif, nomor dari `ResolveNextConsentTextVersion` (transaksi) | `activity('consents')`, aksi `create_consent_text`, `performedOn` versi baru, properti `consent_type`, `version` | `app/Actions/Consents/CreateConsentTextVersion.php:16-37` |
| `Consents\ResolveNextConsentTextVersion::handle(ConsentType): int` | versi terbesar jenis itu + 1 (1 bila belum ada), dibaca dengan `lockForUpdate` di transaksi pemanggil; dipakai `CreateConsentTextVersion` dan `ConsentTextFactory` | - | `app/Actions/Consents/ResolveNextConsentTextVersion.php:10-16` |
| `Consents\PublishConsentText::handle(ConsentText, User): ConsentText` | mengaktifkan satu versi dan menonaktifkan yang lain pada jenis itu; kunci semua versi jenis itu berurut `id`; versi yang sudah satu-satunya aktif = kembali tanpa tulis | `activity('consents')`, aksi `publish_consent_text`, `performedOn` versi target, properti `consent_type`, `version`, `previous_version` (null bila tidak ada aktif sebelumnya) | `app/Actions/Consents/PublishConsentText.php:16-38` |
| `Consents\AcceptConsent::handle(User, ConsentText, ?string): Consent` | `firstOrCreate` bukti persetujuan akun dan versi (waktu dan IP) | - | `app/Actions/Consents/AcceptConsent.php:11-20`; dimiliki [01-auth-account](../01-auth-account/backend.md) §3 |
| `Admin\ListWhatsappDeliveries::handle(?string, int): LengthAwarePaginator` | pengiriman OTP terbaru dulu (`created_at` turun, `id` turun) dengan `otpChallenge:id,phone` dimuat; `q` mencocokkan `error_code` dan label status; nomor tujuan tidak dicari | - | `app/Actions/Admin/ListWhatsappDeliveries.php:21-39` |
| `Admin\ResetWhatsappPairing::handle(User): bool` | memanggil `WhatsappServiceClient::resetPairing()`; hasil `device_unlinked`; gagal tetap diaudit lalu melempar ulang | `activity('whatsapp')`, aksi `reset_whatsapp_pairing`, properti hanya `result` (`success` atau `failed`), `device_unlinked` (bool atau null), `error_code` (tanpa QR, nomor, URL) | `app/Actions/Admin/ResetWhatsappPairing.php:22-44` |

Aksi `activate` memakai satu perhitungan tambahan di controller: `$previouslyPublished = $consentText->published_at !== null` dibaca **sebelum** `PublishConsentText::handle()` menimpa `published_at`, untuk memilih teks toast (`ConsentTextController.php:63-69`).

Pembersihan audit (`app/Actions/Admin/CleanAuditLogs.php`) dan format baris audit dimiliki [10-reports-audit](../10-reports-audit/backend.md).

Klien service (`app/Integrations/WhatsappServiceClient.php`) dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §3; halaman ini hanya memanggil `status()`, `pairingQr()`, `resetPairing()` (`WhatsappConnectionController.php:34,40`; `ResetWhatsappPairing.php:25`).

### B. Rancangan disetujui

Action baru (nama `[VERIFIKASI saat tiket]`): menyimpan kuota per cabang dan menerapkan bawaan massal; menulis audit di kelompok `system-settings` ([spec.md](spec.md) §4). Action masa simpan per kelompok dan Kontak bantuan sudah ada (§3.A). Pembersihan tetap satu pekerjaan harian 03:00 dan membaca masa simpan per kelompok; pemilik pembersihan [10-reports-audit](../10-reports-audit/spec.md).

## 4. Policy & otorisasi

### A. Keadaan sekarang

| Policy | Metode | Aturan | Sumber |
|---|---|---|---|
| `SystemSettingPolicy` | `viewAny`, `update`, `updateAuditRetention` | role `superadmin` dan izin `settings.manage`; `update` dan `updateAuditRetention` memanggil `viewAny` | `app/Policies/SystemSettingPolicy.php` |
| `ConsentTextPolicy` | `viewAny`, `view`, `create`, `publish` | semuanya role `superadmin` dan izin `consent-texts.manage` | `app/Policies/ConsentTextPolicy.php:10-28` |
| `WhatsappConnectionPolicy` | `manage` (ability `manage-whatsapp`) | role `superadmin` dan izin `whatsapp.manage`; didaftarkan `Gate::define` di `AppServiceProvider::boot()` karena halaman tanpa model [D-583] | `app/Policies/WhatsappConnectionPolicy.php` |

Policy model ditemukan lewat konvensi nama (di `AppServiceProvider` hanya `Media` dan ability `manage-whatsapp`). Ketiga izin dipegang **hanya oleh role `superadmin`** (`database/seeders/RoleAndPermissionSeeder.php:36,37,39`). **Tidak ada pintasan role**: Superadmin yang izinnya dicabut mendapat 403 pada ketiga layar (`SystemSettingManagementTest.php:113`, `ConsentTextManagementTest.php:302`, `WhatsappConnectionTest.php:231`). Role lain tanpa izin mendapat 403 (dataset `patient`, `doctor`, `assistant`, `admin`: `SystemSettingManagementTest.php:92-103`, `ConsentTextManagementTest.php:267-285`, `WhatsappConnectionTest.php:211`); tamu diarahkan ke login (`ConsentTextManagementTest.php:260`).

Gerbang pusat `Gate::before` menolak semua kemampuan Admin yang tidak punya cabang (`app/Providers/AppServiceProvider.php:82-87`); dimiliki [02-access-organization](../02-access-organization/backend.md). Tidak berpengaruh pada layar domain ini karena izinnya milik Superadmin.

**Gerbang role Superadmin.** Pengaturan sistem, teks persetujuan, kondisi gigi, dan WhatsApp hanya untuk Superadmin lewat role: `SystemSettingPolicy`, `ToothConditionPolicy`, `ConsentTextPolicy` memeriksa role `superadmin` dan izinnya; route `admin.whatsapp.show` dan `admin.whatsapp.pairing-reset` memeriksanya lewat ability `manage-whatsapp` yang dipanggil `ShowWhatsappConnectionRequest` dan `ResetWhatsappPairingRequest` (D-577, D-578, D-583). Izin langsung per akun tidak ada, sehingga pemegang izin non-Admin tanpa role Superadmin ditolak 403 (diuji di `SystemSettingManagementTest`, `ConsentTextManagementTest`, `WhatsappConnectionTest`). Pemilik model hak akses: [02-access-organization](../02-access-organization/spec.md).

Izin `settings.manage`, `consent-texts.manage`, dan `whatsapp.manage` hanya dipegang role `superadmin` (`RoleAndPermissionSeeder.php:36,37,39`), dan gerbang role di atas melapisinya.

Hak Admin cabang atas cabangnya dimiliki [02-access-organization](../02-access-organization/spec.md#43-admin-cabang) dan tidak ditulis ulang di domain ini. Kuota per cabang dan WhatsApp per nomor adalah pengecualian yang sudah disetujui dan ditulis di bagian B.

### B. Rancangan disetujui

- Kuota per cabang: Superadmin membaca dan mengubah semua cabang dan menerapkan massal; Admin cabang membaca dan mengubah hanya cabangnya. Cabang lain untuk Admin cabang = 404 (pola pelingkupan cabang [02-access-organization](../02-access-organization/spec.md)). Cara melingkup ditetapkan saat tiket.
- WhatsApp per nomor: tabel hak per aksi di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §2; ringkasan di [spec.md](spec.md) §4.B.4. Nomor utama hanya Superadmin; Admin cabang hanya aksi tertentu pada nomor cabangnya. Penegakannya (Policy atau `can:` per sesi) `[VERIFIKASI saat tiket]`; pemilik kontrak service [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §4.

## 5. Resource & props Inertia

### A. Keadaan sekarang

**`admin/settings`** (`SystemSettingController::index`): tiga prop. Prop `systemSettings` = `SystemSettingResource` = `{ default_session_capacity: <nilai> }` (`app/Http/Resources/SystemSettingResource.php`); hanya kunci kuota yang dikirim. Prop `auditRetention` = `AuditRetentionResource::collection` dari `ListAuditRetention`: 15 baris berurutan `medical-records`, `medical-files`, `medical-edit-rights`, `system-settings`, `auth`, `access`, `schedules`, `doctor-settings`, `appointments`, `patients`, `branches`, `tooth-conditions`, `consents`, `whatsapp`, `reports`. Bidang tiap baris (whitelist): `log_name`, `label` (dari `audit-log.logs`), `locked`, `retention` (`1`, `2`, `3`, `5`, `10`, atau `forever`; kelompok terkunci selalu `forever`), dan untuk kelompok yang dapat diatur `estimates` (objek JSON `{tahun: jumlah}`, kosong `{}` bila tidak ada pilihan yang lebih pendek). Contoh: `{"log_name":"system-settings","label":"Pengaturan sistem","locked":true,"retention":"forever"}` dan `{"log_name":"auth","label":"Akun & login","locked":false,"retention":5,"estimates":{"1":120,"2":40,"3":0}}`. Toast sukses dari server: "Masa simpan {label kelompok} disimpan." (`system-settings.audit_retention_saved`). Prop `helpContact` = `HelpContactResource` = `{ help_contact_phone, help_contact_hours }`, masing-masing `null` bila baris belum ada atau nilainya `null` (`app/Http/Resources/HelpContactResource.php`).

**`admin/consent-texts/index`** (`ConsentTextController.php:26-31`):

| Prop | Isi |
|---|---|
| `consentTexts` | `ConsentTextResource::collection` (paginator): `id`, `consent_type`, `version`, `title`, `is_active`, `published_at` (ISO atau null), `created_at` (ISO). Tanpa `body` dan tanpa `published_by_user_id` (`ConsentTextResource.php:15-23`) |
| `filters` | `{ q }` |
| `new_version_target_id` | `ListConsentTexts::newVersionTargetId()` |
| `consentTypes` | `EnumOptionResource::collection(ConsentType::cases())`: `[{ value, label }]` |

**`admin/consent-texts/show`** (`ConsentTextController.php:38-41`): `consentText` = `ConsentTextDetailResource` (kolom resource daftar ditambah `body`, `ConsentTextDetailResource.php:14`) dan `consentTypes` seperti di atas. Versi lama tetap dapat dibuka.

**`admin/whatsapp`** (`WhatsappConnectionController.php:46-57`): sembilan prop; header respons `Cache-Control: no-store` (`:58`) karena QR adalah kredensial pairing.

| Prop | Isi | Sumber |
|---|---|---|
| `connection` | `{ state, label }` (`WhatsappConnectionState`) atau `null` bila layanan tidak terjangkau | `:37` |
| `qr` | data URL QR hanya saat `state = needs_pairing`; selain itu `null`; `null` juga bila pengambilan QR gagal | `:39-41` |
| `serviceError` | `{ code, message }` dari `WhatsappServiceUnavailable`, atau `null` | `:42-44` |
| `checkedAt` | `now()->toISOString()` (UTC) | `:50` |
| `deliveries` | `WhatsappDeliveryAttemptResource::collection` (paginator): `id`, `attempted_at`, `phone_masked`, `attempt_number`, `delivery_state`, `delivery_state_label`, `error_code`; whitelist: tanpa `request_id`, `otp_challenge_id`, OTP, isi pesan, atau nomor penuh | `WhatsappDeliveryAttemptResource.php:21-29` |
| `filters` | `{ q }` | `:52` |
| `account` | `{ phone, name }` bila Terhubung dan akun diketahui; selain itu `null` | `WhatsappStatusData.php:47-52` |
| `summary` | `{ status, label, reason, reason_label }`: `healthy`/"Sehat" bila Terhubung; selain itu `problem`/"Bermasalah" dengan `reason` `disconnected`, `needs_pairing`, atau `unreachable` (layanan tidak terjangkau) beserta labelnya | `WhatsappStatusData.php:22-40` |
| `deliveryFailures` | `{ count, last_failed_at }`: jumlah percobaan berstatus `failed` atau `connection_disconnected` dengan `created_at` dalam 24 jam terakhir (batas tepat 24 jam ikut) dan waktu terakhir (ISO UTC); satu agregasi SQL; dihitung dari database sehingga tetap ada saat layanan tidak terjangkau | `WhatsappStatusData.php:14,60-72` |

Aturan: nomor pengirim yang tidak diketahui dan kegagalan OTP **tidak** mengubah `summary` (hanya keterangan) (`WhatsappStatusData.php:17-18`). Halaman hanya-baca: GET tidak menulis database maupun audit (`WhatsappConnectionTest.php:200,370`). Daftar `deliveries` berpaginasi di server dan dicari lewat `q` (`ListWhatsappDeliveries`); nomor tujuan tersamar lewat `PhoneNumber::mask` dari `otp_challenges.phone` (`WhatsappDeliveryAttemptResource.php:24`; aturan nomor [01-auth-account](../01-auth-account/spec.md)). Pengambilan `deliveries` tidak menimbulkan N+1 (`WhatsappDeliveryListTest.php:90`).

Props bersama (`name` = `config('app.name')`, `clinicTimezone` = `config('clinic.timezone')`) dimiliki [02-architecture.md](../../02-architecture.md) §Alur request; `app/Http/Middleware/HandleInertiaRequests.php:54-55`.

### B. Rancangan disetujui

Props layar baru (tabel kuota per cabang; tabel WhatsApp per nomor dan Antrean pesan) `[VERIFIKASI saat tiket]`; prop masa simpan dan prop Kontak bantuan sudah ada (§5.A). Aturan isi layar: [ui.md](ui.md) §1.B dan §2.B. Props layar WhatsApp baru dan kontrak service: [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §5.

## 6. Job/Command/Notification/Scheduler

### A. Keadaan sekarang

Domain ini tidak memiliki job, command, atau notifikasi sendiri. Satu jadwal yang menyentuh datanya:
- `activitylog:clean --force` harian 03:00 zona klinik (`routes/console.php:18`) memakai `app/Actions/Admin/CleanAuditLogs.php` dan `config/activitylog.php:13`; dimiliki [10-reports-audit](../10-reports-audit/spec.md). Jadwal ini tidak menyentuh `system_settings`, `consent_texts`, atau `whatsapp_delivery_attempts`.

### B. Rancangan disetujui

Pembersihan harian 03:00 sudah membaca masa simpan per kelompok (`CleanAuditLogs`, [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4); penghapusan tetap hanya di pekerjaan harian itu, bukan saat pengaturan diubah. Membaca baris "Pengiriman WhatsApp" ([data.md](data.md) §1.B) belum diterapkan di kode; pekerjaan terpisah.

## 7. Kode galat & pesan

### A. Keadaan sekarang

| Keadaan | Respons | Pesan | Sumber |
|---|---|---|---|
| Validasi pengaturan sistem gagal | 302 balik dengan galat `key` atau `value` | tabel §2 | `UpdateSystemSettingRequest.php:30-40` |
| Pengaturan hilang di database | 404 | halaman 404 bawaan | `SystemSettingController.php:28`; `SystemSettingManagementTest.php:135` |
| Simpan pengaturan sukses | redirect + toast `success` | Pengaturan berhasil disimpan. | `SystemSettingController.php:43`; `lang/id/system-settings.php:4` |
| Validasi masa simpan gagal (`log_name` terkunci atau di luar sebelas kelompok, `retention` di luar pilihan, `confirm_shorten` bukan boolean) | 302 balik (422 bila JSON) dengan galat `log_name`, `retention`, atau `confirm_shorten` | `lang/id/system-settings.php` (`audit_retention.log_name`, `.retention`, `.confirm_shorten`) | `UpdateAuditRetentionRequest.php` |
| Memperpendek masa simpan tanpa `confirm_shorten` | 302 balik (422 bila JSON) dengan galat `confirm_shorten`; tanpa perubahan dan tanpa audit | `audit_retention.confirm_shorten` | `UpdateAuditRetention.php` |
| Simpan masa simpan sukses (juga nilai sama) | redirect ke `admin.settings.index` + toast `success` | Masa simpan {label kelompok} disimpan. | `AuditRetentionController.php`; `lang/id/system-settings.php` (`audit_retention_saved`) |
| Validasi teks persetujuan gagal | 302 balik dengan galat `consent_type`, `title`, `body` | tabel §2 dan pesan bawaan Laravel (bahasa Indonesia, `title` dan `body` memakai nama atribut di atas) | `StoreConsentTextRequest.php:31-43` |
| Simpan versi baru sukses | redirect ke detail versi baru + toast `success` | Versi :version teks persetujuan berhasil disimpan. Aktifkan agar berlaku. | `ConsentTextController.php:52`; `lang/id/consent-texts.php:4` |
| Aktifkan versi yang belum pernah diterbitkan, sukses | redirect ke daftar + toast `success` | Versi :version teks persetujuan diaktifkan. Semua pengguna akan diminta menyetujui ulang. | `ConsentTextController.php:66-69`; `lang/id/consent-texts.php:5` |
| Aktifkan versi yang pernah diterbitkan (rollback), sukses | redirect ke daftar + toast `success` | Versi :version teks persetujuan diaktifkan. Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya. | `ConsentTextController.php:63-69`; `lang/id/consent-texts.php:6` |
| Audit gagal ditulis saat simpan atau aktifkan | seluruh perubahan dibatalkan (satu transaksi) | - | `ConsentTextManagementTest.php:329` |
| Pengguna tanpa izin | 403 | halaman 403 bawaan | §4 |
| Layanan WhatsApp tidak dikonfigurasi (`not_configured`) | halaman tetap 200; `serviceError.code = not_configured` | Layanan WhatsApp belum dikonfigurasi. | `app/Integrations/WhatsappServiceUnavailable.php:35` |
| Layanan tidak terjangkau (`connection_failed`) | 200; `serviceError` terisi | Layanan WhatsApp tidak dapat dihubungi. | `WhatsappServiceUnavailable.php:40` |
| Tanda tangan ditolak (`invalid_signature`) | 200; `serviceError` terisi | Layanan WhatsApp menolak tanda tangan permintaan. | `WhatsappServiceUnavailable.php:45` |
| Jawaban tak dikenal (`unexpected_response`) | 200; `serviceError` terisi | Layanan WhatsApp memberi jawaban yang tidak dikenal. | `WhatsappServiceUnavailable.php:55` |
| Pairing ulang gagal dimulai (`reset_failed`) | redirect + toast `error` | Pairing ulang gagal dimulai. Periksa status layanan lalu coba lagi. (toast); pesan galat internal "Layanan WhatsApp gagal memulai pairing ulang." tidak ditampilkan | `WhatsappConnectionController.php:71-75`; `lang/id/whatsapp.php:6`; `WhatsappServiceUnavailable.php:50` |
| Pairing ulang sukses, perangkat lama terputus | redirect + toast `success` | Pairing ulang dimulai. Pindai kode QR baru dengan WhatsApp klinik. | `WhatsappConnectionController.php:77-78`; `lang/id/whatsapp.php:4` |
| Pairing ulang sukses, perangkat lama belum terputus | redirect + toast `warning` | Pairing ulang dimulai, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel klinik, lalu pindai kode QR baru. | `WhatsappConnectionController.php:79`; `lang/id/whatsapp.php:5` |
| Teks ringkasan Sehat / Bermasalah dan alasan | label di props `summary` | Sehat; Bermasalah; Terputus; Perlu pairing; Layanan tidak dapat dihubungi | `lang/id/whatsapp.php:7-11` |

Pesan `serviceError` sengaja tetap dan tanpa data: tidak memuat secret, nomor, atau URL. Audit `whatsapp` mencatat hasil pairing ulang termasuk saat gagal (aksi sensitif karena memutus kanal OTP). Kode galat service dan klien (`error_code` di tabel pengiriman): [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §7.

Label aksi dan kelompok audit di layar Audit log (`lang/id/audit-log.php`): kelompok `system-settings` = "Pengaturan sistem", `consents` = "Teks persetujuan", `whatsapp` = "WhatsApp"; aksi `update_system_setting` = "Ubah pengaturan sistem", `create_consent_text` = "Simpan versi teks persetujuan", `publish_consent_text` = "Aktifkan teks persetujuan", `reset_whatsapp_pairing` = "Pasangkan ulang WhatsApp" (`lang/id/audit-log.php:32-47,80,105-107`). Pemilik layar audit: [10-reports-audit](../10-reports-audit/spec.md).

### B. Rancangan disetujui

- Pesan galat batas kuota baru ("maksimal 10") dan teksnya `[VERIFIKASI saat tiket]` (teks sekarang "Kuota default maksimal 65535." di `lang/id/system-settings.php:23`).
- Teks gagal kirim OTP memuat nomor bantuan: "Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>."; bila nomor bantuan kosong: "Hubungi petugas klinik." Teks pemakaiannya dimiliki [01-auth-account](../01-auth-account/ui.md); domain ini hanya menyediakan nilai pengaturannya.
- Peringatan saat memendekkan masa simpan: memuat perkiraan jumlah catatan yang akan terhapus dan meminta konfirmasi ([ui.md](ui.md) §4.B).

## 8. Path kode

| Path | Isi |
|---|---|
| `routes/admin.php` | route `admin.settings.*`, `admin.consent-texts.*`, `admin.whatsapp.*` |
| `app/Http/Controllers/Admin/SystemSettingController.php` | halaman dan simpan pengaturan sistem |
| `app/Http/Controllers/Admin/ConsentTextController.php` | daftar, detail, simpan, aktifkan teks persetujuan |
| `app/Http/Controllers/Admin/WhatsappConnectionController.php` | halaman status WhatsApp dan pairing ulang |
| `app/Http/Requests/Admin/{UpdateSystemSettingRequest,StoreConsentTextRequest,IndexConsentTextRequest,PagedSearchListRequest}.php` | validasi dan otorisasi |
| `app/Actions/Admin/{UpdateSystemSetting,ListConsentTexts,ListWhatsappDeliveries,ResetWhatsappPairing}.php` | operasi halaman admin |
| `app/Actions/Consents/{CreateConsentTextVersion,ResolveNextConsentTextVersion,PublishConsentText}.php` | versi teks persetujuan (`AcceptConsent.php` milik 01) |
| `app/Policies/{SystemSettingPolicy,ConsentTextPolicy}.php` | otorisasi |
| `app/Http/Resources/{SystemSettingResource,ConsentTextResource,ConsentTextDetailResource,EnumOptionResource,WhatsappDeliveryAttemptResource}.php` | bentuk props |
| `app/Support/WhatsappStatusData.php` | ringkasan Sehat/Bermasalah, akun pengirim, kegagalan 24 jam |
| `app/Models/{SystemSetting,ConsentText}.php`, `app/Enums/{SystemSettingKey,ConsentType,WhatsappConnectionState,WhatsappDeliveryState}.php` | model dan enum |
| `lang/id/{system-settings,consent-texts,whatsapp}.php` | teks galat dan toast |
| `database/seeders/{SystemSettingSeeder,ConsentTextSeeder}.php` | data awal |

Berkas milik domain lain yang dipanggil: `app/Integrations/` (klien service, [12-whatsapp-service](../12-whatsapp-service/backend.md) §8), `app/Http/Middleware/EnsureConsentIsCurrent.php` ([01-auth-account](../01-auth-account/backend.md)), `app/Actions/Admin/CleanAuditLogs.php` ([10-reports-audit](../10-reports-audit/backend.md)).
