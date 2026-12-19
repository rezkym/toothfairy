# Domain 11 — Pengaturan Admin: backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, FormRequest, Action, Policy, props Inertia, audit, dan pesan galat apa yang melayani pengaturan sistem, teks persetujuan berversi, dan halaman status WhatsApp admin. |
| Sumber kebenaran | `routes/admin.php`, `app/Http/Controllers/Admin/{SystemSettingController,BranchSessionQuotaController,HelpContactController,ConsentTextController,WhatsappConnectionController}.php`, `app/Http/Requests/Admin/`, `app/Rules/ContactPhone.php`, `app/Actions/Admin/`, `app/Actions/Consents/`, `app/Policies/{SystemSettingPolicy,ConsentTextPolicy}.php`, `app/Http/Resources/`, `app/Support/{WhatsappStatusData,BranchSessionQuotas}.php`, `lang/id/{system-settings,consent-texts,whatsapp}.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md), [01-auth-account/backend.md](../01-auth-account/backend.md), [02-access-organization/backend.md](../02-access-organization/backend.md), [03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md), [10-reports-audit/backend.md](../10-reports-audit/backend.md), [02-architecture.md](../../02-architecture.md), [04-security-privacy.md](../../04-security-privacy.md), [09-open-items.md](../../09-open-items.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Rancangan adalah aturan yang sudah disetujui user; kodenya pekerjaan terpisah (lihat [09-open-items.md](../../09-open-items.md)). Nama route, kelas, dan kolom rancangan `[VERIFIKASI saat tiket]`.

## 1. Route

### A. Keadaan sekarang

Semua route berada di grup `Route::middleware(['auth'])->prefix('admin')->name('admin.')` (`routes/admin.php`). Grup middleware `web` menambahkan gerbang sandi sementara, gerbang persetujuan, dan gerbang onboarding asisten untuk semua route berlogin (`bootstrap/app.php:33-39`; gerbang itu dimiliki [01-auth-account](../01-auth-account/backend.md)). Satu-satunya parameter pengaturan di URL adalah `{branch}` pada kuota per cabang; kunci pengaturan lain dikirim di badan permintaan.

| Nama | Metode dan URL | Middleware / izin | Controller@aksi | Halaman Inertia |
|---|---|---|---|---|
| `admin.settings.index` | `GET /admin/settings` | `auth`; `Gate::authorize('viewAny', SystemSetting::class)` di controller (Superadmin, atau Admin cabang: role `admin` dan izin `branches.manage`) | `SystemSettingController@index` | `admin/settings` |
| `admin.settings.session-quotas.update` | `PATCH /admin/settings/session-quotas/{branch}` | `auth`; `UpdateBranchSessionQuotaRequest::authorize()` memanggil `Gate::inspect('updateSessionQuota', [SystemSetting::class, $branch])`: Superadmin semua cabang, Admin cabang hanya cabangnya (cabang lain 404), role lain 403 | `BranchSessionQuotaController@update` | redirect ke `admin.settings.index` |
| `admin.settings.session-quotas.update-all` | `PATCH /admin/settings/session-quotas` | `auth`; `UpdateAllBranchSessionQuotasRequest::authorize()` memanggil `Gate::allows('updateAllSessionQuotas', SystemSetting::class)`: hanya Superadmin (Admin cabang 403) | `BranchSessionQuotaController@updateAll` | redirect ke `admin.settings.index` |
| `admin.settings.audit-retention.update` | `PATCH /admin/settings/audit-retention` (`routes/admin.php`) | `auth`; `UpdateAuditRetentionRequest::authorize()` memanggil `Gate::allows('updateAuditRetention', SystemSetting::class)` (role Superadmin dan `settings.manage`) | `AuditRetentionController@update` | redirect ke `admin.settings.index` |
| `admin.settings.help-contact.update` | `PATCH /admin/settings/help-contact` | `auth`; `UpdateHelpContactRequest::authorize()` memanggil `Gate::allows('update', SystemSetting::class)` | `HelpContactController@update` | redirect ke `admin.settings.index` |
| `admin.consent-texts.index` | `GET /admin/consent-texts` (`:31`) | `auth`; `IndexConsentTextRequest::authorize()` memanggil `Gate::authorize('viewAny', ConsentText::class)` | `ConsentTextController@index` | `admin/consent-texts/index` |
| `admin.consent-texts.show` | `GET /admin/consent-texts/{consentText}` (`:32`) | `auth`; `Gate::authorize('view', $consentText)` (`ConsentTextController.php:36`) | `ConsentTextController@show` | `admin/consent-texts/show` |
| `admin.consent-texts.store` | `POST /admin/consent-texts` (`:33`) | `auth`; `StoreConsentTextRequest::authorize()` memanggil `can('create', ConsentText::class)` | `ConsentTextController@store` | redirect ke `admin.consent-texts.show` versi baru |
| `admin.consent-texts.activate` | `POST /admin/consent-texts/{consentText}/activate` (`:34`) | `auth`; `Gate::authorize('publish', $consentText)` (`ConsentTextController.php:59`) | `ConsentTextController@activate` | redirect ke `admin.consent-texts.index` |
| `admin.whatsapp.show` | `GET /admin/whatsapp` (`:64`) | `auth`; `ShowWhatsappConnectionRequest` → ability `view-whatsapp` (`WhatsappConnectionPolicy::view`: Superadmin dan Admin cabang) | `WhatsappConnectionController@show` | `admin/whatsapp` |
| `admin.whatsapp.pairing-reset` | `POST /admin/whatsapp/pairing-reset` (`:65`) | `auth`; `ResetWhatsappPairingRequest` → ability `manage-whatsapp` | `WhatsappConnectionController@resetPairing` | redirect ke `admin.whatsapp.show` |
| `admin.whatsapp.main.*`, `admin.whatsapp.branches.*` (7 route: QR (diaudit `open_whatsapp_qr` bila QR diminta), sambung ulang, hubungkan, hapus sesi; `routes/admin.php:66-72`) | lihat [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §1 A | `auth`; `ManageWhatsappSessionRequest` → ability `manage-whatsapp-main` atau `manage-whatsapp-branch` | `WhatsappConnectionController@{qr,reset,connect,destroy}` | `admin/whatsapp` (QR) atau redirect |

Tidak ada route ubah, hapus, atau nonaktifkan teks persetujuan; tidak ada halaman "buat" terpisah (editor ada di halaman detail); tidak ada endpoint JSON status WhatsApp dan tidak ada polling (penyegaran = muat ulang halaman). `{consentText}` memakai pengikatan model biasa: id yang tidak ada menghasilkan 404.

Status WhatsApp ditampilkan sebagai halaman HTML `GET /admin/whatsapp` (bukan endpoint JSON), dan teks persetujuan memakai empat route di atas (bukan satu `GET/POST /admin/consent-texts`). Daftar route final adalah `routes/admin.php`.

Route lain di file yang sama (kondisi gigi `tooth-conditions.*`, cabang, dokter, pengguna, audit log) dimiliki domain lain: kondisi gigi [07-odontogram](../07-odontogram/backend.md), cabang/dokter/pengguna [02-access-organization](../02-access-organization/backend.md), `admin.audit-log.index` [10-reports-audit](../10-reports-audit/backend.md). Izin `settings.manage` juga menjaga menu Kondisi gigi.

### B. Rancangan disetujui

Route baru untuk layar yang belum ada (nama dan URL `[VERIFIKASI saat tiket]`):
- Layar pengaturan masa simpan catatan aktivitas per kelompok: backend (§1.A) dan layar ([ui.md](ui.md) §2.A) sudah ada; layarnya Superadmin saja.
- WhatsApp per nomor: route dan kontrak service dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §1 A; hak per aksi di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §2 (ringkasan: [spec.md](spec.md) §4.B.4). Route lama `admin.whatsapp.pairing-reset` tetap sampai tampilan pindah ke route per sesi (kode terpisah). "Antrean pesan WhatsApp" belum di kode.

## 2. FormRequest

### A. Keadaan sekarang

| Kelas | Dipakai oleh | Otorisasi | Aturan |
|---|---|---|---|
| `UpdateBranchSessionQuotaRequest` (`app/Http/Requests/Admin/UpdateBranchSessionQuotaRequest.php`) | `admin.settings.session-quotas.update` | `Gate::inspect('updateSessionQuota', [SystemSetting::class, $this->route('branch')])` | turunan `SessionQuotaRequest`: `initial_capacity`: `bail`, `required`, `integer`, `min:1`; `max_capacity`: `bail`, `required`, `integer`, `min:1`, `max:65535` (`BranchSessionQuotas::COLUMN_LIMIT`, batas kolom `unsignedSmallInteger`); di `after()`, hanya bila kedua isian lolos aturan dasar, `initial_capacity` yang melebihi `max_capacity` ditolak dengan "Kuota awal tidak boleh melebihi batas maksimal." pada `initial_capacity`. Pesan: `lang/id/system-settings.php` (`session_quota.*`) |
| `UpdateAllBranchSessionQuotasRequest` (`app/Http/Requests/Admin/UpdateAllBranchSessionQuotasRequest.php`) | `admin.settings.session-quotas.update-all` | `Gate::allows('updateAllSessionQuotas', SystemSetting::class)` | aturan `SessionQuotaRequest` yang sama |
| `UpdateAuditRetentionRequest` (`app/Http/Requests/Admin/UpdateAuditRetentionRequest.php`) | `admin.settings.audit-retention.update` | `Gate::allows('updateAuditRetention', SystemSetting::class)` | `log_name`: `bail`, `required`, `string`, `Rule::in` `AuditRetention::ADJUSTABLE` = sebelas kelompok yang dapat diatur ditambah kunci `whatsapp-deliveries` (kelompok terkunci 422); `retention`: `bail`, `required`, `string`, `Rule::in` `1`, `2`, `3`, `5`, `10`, `forever` (angka JSON dibandingkan sebagai teks; boolean, pecahan, array ditolak); `confirm_shorten`: `sometimes`, `boolean`. Pesan galat: `lang/id/system-settings.php` (`audit_retention.*`) |
| `UpdateHelpContactRequest` (`app/Http/Requests/Admin/UpdateHelpContactRequest.php`) | `admin.settings.help-contact.update` | `Gate::allows('update', SystemSetting::class)` | `help_contact_phone`: `bail`, `required`, `string`, `ContactPhone`; `help_contact_hours`: `bail`, `nullable`, `string`, `max:100` (`HOURS_MAX_LENGTH`). Pangkas dan kosong-jadi-null dari middleware `TrimStrings` dan `ConvertEmptyStringsToNull` |
| `StoreConsentTextRequest` | `admin.consent-texts.store` | `user()->can('create', ConsentText::class)` (`:15-18`) | `consent_type`: `required`, `Rule::enum(ConsentType::class)`; `title`: `required`, `string`, `max:200`; `body`: `required`, `string`, `max:20000` (`BODY_MAX_LENGTH`, `:13`, `:23-27`) |
| `IndexConsentTextRequest` | `admin.consent-texts.index` | `Gate::authorize('viewAny', ConsentText::class)->allowed()` (`:10-13`) | turunan `PagedSearchListRequest`: `q` (boleh kosong, maksimal 100 karakter), `page` (`nullable`, `integer`, `min:1`), `per_page` (aturan `ListPagination::rules()`); `app/Http/Requests/SearchListRequest.php:29-35`, `Admin/PagedSearchListRequest.php:15-18` |
| `PagedSearchListRequest` | `admin.whatsapp.show`, `admin.whatsapp.main.qr`, `admin.whatsapp.branches.qr` | `ShowWhatsappConnectionRequest` memanggil ability `view-whatsapp`, `ManageWhatsappSessionRequest` memanggil ability per sesi, lewat `Gate::authorize` di `authorize()` | sama seperti di atas |

Pesan galat Indonesia (`messages()`/`attributes()`), semuanya dari `lang/id/`:

| Atribut / aturan | Pesan | Sumber |
|---|---|---|
| `initial_capacity` `required` / `integer` / `min` | Isi kuota awal. / Kuota awal harus berupa bilangan bulat. / Kuota awal minimal 1. | `lang/id/system-settings.php` (`session_quota.initial_*`) |
| `initial_capacity` melebihi `max_capacity` | Kuota awal tidak boleh melebihi batas maksimal. | `lang/id/system-settings.php` (`session_quota.initial_above_max`) |
| `max_capacity` `required` / `integer` / `min` / `max` | Isi batas maksimal. / Batas maksimal harus berupa bilangan bulat. / Batas maksimal minimal 1. / Batas maksimal paling besar 65535. | `lang/id/system-settings.php` (`session_quota.max_*`) |
| `consent_type` `required`/`enum` | Jenis persetujuan tidak dikenal. | `lang/id/consent-texts.php:13` |
| `help_contact_phone` `required` | Isi nomor bantuan klinik. | `lang/id/system-settings.php` (`help_contact.phone_required`) |
| `help_contact_phone` format | Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka. | `lang/id/contact-phone.php` (`format`) |
| `help_contact_phone` panjang | Nomor bantuan klinik maksimal 30 karakter. | `lang/id/contact-phone.php` (`max`) |
| `help_contact_hours` `max` | Jam layanan maksimal 100 karakter. | `lang/id/system-settings.php` (`help_contact.hours_max`) |
| nama atribut `consent_type`, `title`, `body` | jenis persetujuan, judul, isi teks (dipakai pesan bawaan Laravel, mis. "judul wajib diisi") | `lang/id/consent-texts.php:7-11` |

Kuota awal dan batas maksimal dikirim sebagai angka (teks angka seperti `'15'` diterima dan disimpan sebagai bilangan bulat) dan disimpan per cabang lewat `UpdateBranchSessionQuota` ([spec.md](spec.md) §4.A.2, [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) §4 "Kuota").

**Batas atas kuota pada form petugas.** Empat FormRequest staf menolak kuota di atas batas maksimal cabang (`Staff/UpdateSessionRequest`, `Staff/StoreManualSessionRequest`, `Staff/SavePracticeScheduleRequest`, `Staff/CompleteAssignmentOnboardingRequest`) lewat `BranchSessionQuotas::capacityError` di `after()` dengan pesan `sessions.capacity_above_branch_max`; kontraknya dimiliki [03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md) §2 [D-626]. Angka 65535 hanya tinggal sebagai batas atas isian batas maksimal (`BranchSessionQuotas::COLUMN_LIMIT`), sama dengan batas kolom `unsignedSmallInteger` pada `appointment_sessions.capacity` dan `practice_schedules.default_capacity`.

Batas 65535 yang sama ada pada `session_duration_minutes` (`SavePracticeScheduleRequest.php:35`, `CompleteAssignmentOnboardingRequest.php:69`) dan `late_after_minutes` (`CompleteAssignmentOnboardingRequest.php:60`, `UpdateDoctorLateToleranceRequest.php:21`, `SavePracticeScheduleRequest.php:39`, `StoreManualSessionRequest.php:32`). Itu milik [03-schedule-sessions](../03-schedule-sessions/backend.md); domain ini tidak mengubah angkanya.

### B. Rancangan disetujui

Toleransi pasien terlambat (`late_after_minutes`) dibatasi tidak lebih panjang dari jam praktik atau sesi terpanjang dokter itu, dan isiannya dinonaktifkan selama dokter belum punya jadwal ("Buat jadwal praktik dulu"); keduanya sudah ditegakkan oleh Action domain 03 (D-648), bukan oleh kedua request di atas, yang hanya menjaga batas penyimpanan 65535 menit. Aturan lengkap, termasuk saat jadwal atau sesi pertama dibuat: [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md).

## 3. Action

### A. Keadaan sekarang

Semua Action berada di `app/Actions/`, satu operasi bermakna bisnis per kelas, metode `handle()`.

| Action | Tugas | Audit | Sumber |
|---|---|---|---|
| `Admin\UpdateBranchSessionQuota::handle(Branch, array, User): void` | dalam satu transaksi: mengunci baris cabang (baris kuota bisa belum ada), membandingkan nilai berlaku (baris atau bawaan) dengan nilai baru; sama = kembali tanpa tulis dan tanpa audit; berbeda = `updateOrCreate` baris dengan `updated_by_user_id` lalu audit; audit gagal membatalkan simpanan | `activity('system-settings')`, aksi `update_branch_session_quota`, pelaku = pengubah, tanpa `subject`, properti `branch_id`, `before`, `after` (masing-masing `{initial_capacity, max_capacity}`) | `app/Actions/Admin/UpdateBranchSessionQuota.php` |
| `Admin\ApplySessionQuotaToAllBranches::handle(array, User): void` | dalam satu transaksi memanggil `UpdateBranchSessionQuota` untuk setiap cabang urut `id`; cabang yang nilainya sudah sama dilewati (tanpa tulis dan tanpa audit); satu audit per cabang yang berubah; audit gagal membatalkan semua cabang | sama seperti di atas, satu baris per cabang yang berubah | `app/Actions/Admin/ApplySessionQuotaToAllBranches.php` |
| `Admin\UpdateAuditRetention::handle(string $logName, ?int $years, bool $confirmShorten, User): void` | dalam satu transaksi: nilai sama dengan yang berlaku (termasuk bawaan 1 tahun) kembali tanpa tulis; selain itu membuat baris `audit_retention` bila belum ada (`insertOrIgnore`), mengunci baris, membaca ulang nilai lama, menolak memperpendek (termasuk dari Selamanya) tanpa `confirmShorten` dengan `ValidationException` (`confirm_shorten`), lalu menulis peta dan audit; `null` = Selamanya | `activity('system-settings')`, aksi `update_audit_retention`, pelaku = pengubah, tanpa `subject`, properti `key` (`audit_retention`), `log_name`, `before.retention`, `after.retention` (`1`, `2`, `3`, `5`, `10`, atau `forever`) | `app/Actions/Admin/UpdateAuditRetention.php` |
| `Admin\ListAuditRetention::handle(): array` | 16 baris berurutan (`AuditRetention::rows()`): 15 kelompok seperti [10-reports-audit/spec.md](../10-reports-audit/spec.md) §6.1, lalu baris ke-16 "Pengiriman WhatsApp" (`whatsapp-deliveries`); untuk setiap baris yang dapat diatur `estimates` = pilihan yang lebih pendek dari nilai sekarang → jumlah catatan yang lebih tua dari batas pilihan (`created_at <` sekarang − N × 365 hari): untuk kelompok catatan aktivitas dari `activity_log` (satu query agregat `SUM(CASE ...)` per pilihan, `GROUP BY log_name`), untuk Pengiriman WhatsApp dari `whatsapp_delivery_attempts` semua jenis pesan (satu query agregat `SUM(CASE ...)` per pilihan); jumlah query halaman tidak tumbuh dengan jumlah baris | - | `app/Actions/Admin/ListAuditRetention.php` |
| `Admin\UpdateHelpContact::handle(array, User): void` | per kunci kontak bantuan dalam satu transaksi dengan `lockForUpdate`: baris hilang dan nilai kosong dilewati; baris hilang dibuat; nilai berbeda ditulis (kosong disimpan sebagai literal JSON `null`); nilai sama dilewati | satu `activity('system-settings')`, aksi `update_system_setting`, pelaku = pengubah, tanpa `subject`, properti hanya `keys` (daftar kunci yang berubah), tanpa nomor; tidak ada baris bila tidak ada yang berubah | `app/Actions/Admin/UpdateHelpContact.php` |
| `Admin\ListConsentTexts::handle(?string, int): LengthAwarePaginator` | daftar versi berpaginasi: kolom `id`, `consent_type`, `version`, `title`, `is_active`, `published_at`, `created_at` (tanpa `body`); urut `consent_type`, `version` turun, `id` turun; `q` mencocokkan `title` (`LIKE` lewat `ListSearch::pattern`), dan bila `q` hanya angka juga `version` persis | - | `app/Actions/Admin/ListConsentTexts.php:19-28` |
| `Admin\ListConsentTexts::newVersionTargetId(): ?int` | id tujuan tombol "Buat versi baru": versi aktif; bila tidak ada, versi pertama menurut urutan daftar; daftar kosong = `null` | - | `ListConsentTexts.php:31-34` |
| `Consents\CreateConsentTextVersion::handle(ConsentType, string, string, User): ConsentText` | membuat versi baru nonaktif, nomor dari `ResolveNextConsentTextVersion` (transaksi) | `activity('consents')`, aksi `create_consent_text`, `performedOn` versi baru, properti `consent_type`, `version` | `app/Actions/Consents/CreateConsentTextVersion.php:16-37` |
| `Consents\ResolveNextConsentTextVersion::handle(ConsentType): int` | versi terbesar jenis itu + 1 (1 bila belum ada), dibaca dengan `lockForUpdate` di transaksi pemanggil; dipakai `CreateConsentTextVersion` dan `ConsentTextFactory` | - | `app/Actions/Consents/ResolveNextConsentTextVersion.php:10-16` |
| `Consents\PublishConsentText::handle(ConsentText, User): ConsentText` | mengaktifkan satu versi dan menonaktifkan yang lain pada jenis itu; kunci semua versi jenis itu berurut `id`; versi yang sudah satu-satunya aktif = kembali tanpa tulis | `activity('consents')`, aksi `publish_consent_text`, `performedOn` versi target, properti `consent_type`, `version`, `previous_version` (null bila tidak ada aktif sebelumnya) | `app/Actions/Consents/PublishConsentText.php:16-38` |
| `Consents\AcceptConsent::handle(User, ConsentText, ?string): Consent` | `firstOrCreate` bukti persetujuan akun dan versi (waktu dan IP) | - | `app/Actions/Consents/AcceptConsent.php:11-20`; dimiliki [01-auth-account](../01-auth-account/backend.md) §3 |
| `Admin\ListWhatsappDeliveries::handle(?string, int): LengthAwarePaginator` | pengiriman OTP (`kind = otp`) terbaru dulu (`created_at` turun, `id` turun) dengan `otpChallenge:id,phone` dimuat untuk baris lama; `q` mencocokkan `error_code` dan label status; nomor tujuan tidak dicari | - | `app/Actions/Admin/ListWhatsappDeliveries.php:22-32` |
| `Admin\ResetWhatsappPairing::handle(User, string $session = 'main'): bool` | memanggil `WhatsappServiceClient::resetPairing($session)`; hasil `device_unlinked`; gagal tetap diaudit lalu melempar ulang | `activity('whatsapp')`, aksi `reset_whatsapp_pairing`, properti hanya `session`, `result` (`success` atau `failed`), `device_unlinked` (bool atau null), `error_code` (tanpa QR, nomor, URL) | `app/Actions/Admin/ResetWhatsappPairing.php:25-38` |
| `Admin\ConnectWhatsappBranch::handle(User, Branch): bool` | membaca `sessions()` lebih dulu (gagal = lempar tanpa audit); cabang sudah punya sesi = `false` tanpa tulis dan tanpa audit; selain itu `resetPairing('branch:<id>')` | aksi `connect_whatsapp_session`, properti seperti di atas | `ConnectWhatsappBranch.php:26-45` |
| `Admin\DeleteWhatsappSession::handle(User, string): bool` | memanggil `WhatsappServiceClient::deleteSession()`; hasil `device_unlinked`; gagal tetap diaudit lalu melempar ulang | aksi `delete_whatsapp_session`, properti seperti di atas | `DeleteWhatsappSession.php:25-38` |
| `Support\WhatsappNumberRows::handle(User, bool, array): list<array>` | baris tabel nomor; bentuk dan aturan: [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §5 A | tanpa tulis | `app/Support/WhatsappNumberRows.php:28-45` |

Audit ditulis lewat `AuditWhatsappSession::handle` (`app/Actions/Admin/AuditWhatsappSession.php:13-21`): kelompok `whatsapp`, tanpa `performedOn`, hanya properti di atas.

Aksi `activate` memakai satu perhitungan tambahan di controller: `$previouslyPublished = $consentText->published_at !== null` dibaca **sebelum** `PublishConsentText::handle()` menimpa `published_at`, untuk memilih teks toast (`ConsentTextController.php:63-69`).

Pembersihan audit (`app/Actions/Admin/CleanAuditLogs.php`) dan format baris audit dimiliki [10-reports-audit](../10-reports-audit/backend.md).

Klien service (`app/Integrations/WhatsappServiceClient.php`) dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §3; halaman ini memanggil `sessions()`, `pairingQr()`, `resetPairing()`, `deleteSession()` (`WhatsappConnectionController.php:155,170,211`; `ResetWhatsappPairing.php`, `ConnectWhatsappBranch.php`, `DeleteWhatsappSession.php`).

### B. Rancangan disetujui

Action masa simpan per kelompok dan Kontak bantuan sudah ada (§3.A). Pembersihan tetap satu pekerjaan harian 03:00 dan membaca masa simpan per kelompok; pemilik pembersihan [10-reports-audit](../10-reports-audit/spec.md).

## 4. Policy & otorisasi

### A. Keadaan sekarang

| Policy | Metode | Aturan | Sumber |
|---|---|---|---|
| `SystemSettingPolicy` | `viewAny`, `update`, `updateAuditRetention`, `updateSessionQuota`, `updateAllSessionQuotas` | `viewAny`: role `superadmin` dan izin `settings.manage`, atau role `admin` dan izin `branches.manage`; `update` (Kontak bantuan) dan `updateAuditRetention`: hanya Superadmin (role dan izin); `updateSessionQuota(User, Branch)`: 403 bila `viewAny` ditolak, diizinkan untuk Superadmin atau Admin yang memegang cabang itu (`administersBranch`), selain itu 404; `updateAllSessionQuotas`: hanya Superadmin | `app/Policies/SystemSettingPolicy.php` |
| `ConsentTextPolicy` | `viewAny`, `view`, `create`, `publish` | semuanya role `superadmin` dan izin `consent-texts.manage` | `app/Policies/ConsentTextPolicy.php:10-28` |
| `WhatsappConnectionPolicy` | `manage` (ability `manage-whatsapp`), `view` (`view-whatsapp`), `manageMain` (`manage-whatsapp-main`), `manageBranch` (`manage-whatsapp-branch`) | Superadmin (role `superadmin` dan izin `whatsapp.manage`); `view` dan `manageBranch` juga Admin cabang (role `admin`, izin `branches.manage`, cabang yang dipegang; cabang lain 404); didaftarkan `Gate::define` di `AppServiceProvider::boot()` karena halaman tanpa model [D-583, D-880]; tabel lengkap: [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §4 A | `app/Policies/WhatsappConnectionPolicy.php:12-47` |

Policy model ditemukan lewat konvensi nama (di `AppServiceProvider` hanya `Media` dan empat ability WhatsApp). Ketiga izin dipegang **hanya oleh role `superadmin`** (`database/seeders/RoleAndPermissionSeeder.php:36,37,39`). **Tidak ada pintasan role**: Superadmin yang izinnya dicabut mendapat 403 pada ketiga layar (`SystemSettingManagementTest.php` (D-577), `ConsentTextManagementTest.php:302`, `WhatsappConnectionTest.php:231`). Role lain tanpa izin mendapat 403 (dataset `patient`, `doctor`, `assistant`, `admin`: `SystemSettingManagementTest.php`, `ConsentTextManagementTest.php:267-285`, `WhatsappConnectionTest.php:211`); tamu diarahkan ke login (`ConsentTextManagementTest.php:260`).

Gerbang pusat `Gate::before` menolak semua kemampuan Admin yang tidak punya cabang (`app/Providers/AppServiceProvider.php:86-91`); dimiliki [02-access-organization](../02-access-organization/backend.md). Untuk Pengaturan sistem ini berarti Admin tanpa cabang selalu 403, termasuk di halaman kuota.

**Gerbang role Superadmin.** Teks persetujuan, kondisi gigi, WhatsApp, serta Masa simpan dan Kontak bantuan di Pengaturan sistem hanya untuk Superadmin lewat role: `SystemSettingPolicy::update`/`updateAuditRetention`, `ToothConditionPolicy`, `ConsentTextPolicy` memeriksa role `superadmin` dan izinnya; route `admin.whatsapp.show` dan `admin.whatsapp.pairing-reset` memeriksanya lewat ability `manage-whatsapp` yang dipanggil `ShowWhatsappConnectionRequest` dan `ResetWhatsappPairingRequest` (D-577, D-578, D-583). Izin langsung per akun tidak ada, sehingga pemegang izin non-Admin tanpa role Superadmin ditolak 403 (diuji di `SystemSettingManagementTest`, `ConsentTextManagementTest`, `WhatsappConnectionTest`). Satu pengecualian: kuota per cabang dapat dibuka dan diubah Admin cabang untuk cabangnya ([spec.md](spec.md) §4.A.2, D-623, D-625). Pemilik model hak akses: [02-access-organization](../02-access-organization/spec.md).

Izin `settings.manage`, `consent-texts.manage`, dan `whatsapp.manage` hanya dipegang role `superadmin` (`RoleAndPermissionSeeder.php:36,37,39`), dan gerbang role di atas melapisinya.

Hak Admin cabang atas cabangnya dimiliki [02-access-organization](../02-access-organization/spec.md#43-admin-cabang) dan tidak ditulis ulang di domain ini. WhatsApp per nomor adalah pengecualian yang sudah disetujui dan ditulis di bagian B.

### B. Rancangan disetujui

- WhatsApp per nomor: tabel hak per aksi di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §2; ringkasan di [spec.md](spec.md) §4.B.4. Nomor utama hanya Superadmin; Admin cabang hanya aksi pada nomor cabangnya. Sudah berlaku lewat `WhatsappConnectionPolicy` dan FormRequest (D-880); pemilik kontrak [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §4 A.

## 5. Resource & props Inertia

### A. Keadaan sekarang

**`admin/settings`** (`SystemSettingController::index`): prop untuk semua pemegang akses (Superadmin dan Admin cabang): `sessionQuotas` = `BranchSessionQuotaResource::collection` (whitelist per cabang: `branch_id`, `branch_name`, `timezone`, `initial_capacity`, `max_capacity`, `updated_by_name`, `updated_at` ISO UTC; `updated_by_name` dan `updated_at` `null` bila belum pernah diubah lewat aplikasi; cabang tanpa baris dikirim dengan bawaan; relasi `sessionQuota.updatedBy` dimuat sekaligus) dan `canApplyToAll` (hanya Superadmin `true`). Superadmin menerima semua cabang urut `name`, `id`; Admin cabang hanya cabang yang ia pegang (`adminBranches`), urut sama. Tiga prop berikut **hanya dikirim ke Superadmin** (Admin cabang tidak menerimanya sama sekali): Prop `quotaDefaults` = `{initial_capacity, max_capacity}` bawaan `config('clinic.session_quota')`, nilai awal dialog "Terapkan kuota ke semua cabang" (dialog "Ubah" mulai dari nilai baris cabang, jadi Admin cabang tidak memerlukannya). Prop `auditRetention` = `AuditRetentionResource::collection` dari `ListAuditRetention`: 16 baris berurutan `medical-records`, `medical-files`, `medical-edit-rights`, `system-settings`, `auth`, `access`, `schedules`, `doctor-settings`, `appointments`, `patients`, `branches`, `tooth-conditions`, `consents`, `whatsapp`, `reports`, lalu `whatsapp-deliveries`. Bidang tiap baris (whitelist): `log_name`, `label` (dari `audit-log.logs`; baris `whatsapp-deliveries` dari `system-settings.whatsapp_deliveries_label`, "Pengiriman WhatsApp"), `locked`, `retention` (`1`, `2`, `3`, `5`, `10`, atau `forever`; kelompok terkunci selalu `forever`), dan untuk kelompok yang dapat diatur `estimates` (objek JSON `{tahun: jumlah}`, kosong `{}` bila tidak ada pilihan yang lebih pendek). Contoh: `{"log_name":"system-settings","label":"Pengaturan sistem","locked":true,"retention":"forever"}` dan `{"log_name":"auth","label":"Akun & login","locked":false,"retention":5,"estimates":{"1":120,"2":40,"3":0}}`. Toast sukses dari server: "Masa simpan {label} disimpan." (`system-settings.audit_retention_saved`; untuk baris ke-16 "Masa simpan Pengiriman WhatsApp disimpan."). Prop `helpContact` = `HelpContactResource` = `{ help_contact_phone, help_contact_hours }`, masing-masing `null` bila baris belum ada atau nilainya `null` (`app/Http/Resources/HelpContactResource.php`).

**`admin/consent-texts/index`** (`ConsentTextController.php:26-31`):

| Prop | Isi |
|---|---|
| `consentTexts` | `ConsentTextResource::collection` (paginator): `id`, `consent_type`, `version`, `title`, `is_active`, `published_at` (ISO atau null), `created_at` (ISO). Tanpa `body` dan tanpa `published_by_user_id` (`ConsentTextResource.php:15-23`) |
| `filters` | `{ q }` |
| `new_version_target_id` | `ListConsentTexts::newVersionTargetId()` |
| `consentTypes` | `EnumOptionResource::collection(ConsentType::cases())`: `[{ value, label }]` |

**`admin/consent-texts/show`** (`ConsentTextController.php:38-41`): `consentText` = `ConsentTextDetailResource` (kolom resource daftar ditambah `body`, `ConsentTextDetailResource.php:14`) dan `consentTypes` seperti di atas. Versi lama tetap dapat dibuka.

**`admin/whatsapp`** (`WhatsappConnectionController.php:185-198`): sebelas prop; header respons `Cache-Control: no-store` (`:199`) karena QR adalah kredensial pairing. Prop `numbers` dan `pairing` dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §5 A. Prop `connection`, `qr`, `account`, `summary`, `deliveryFailures`, dan `deliveries` (data nomor utama dan OTP) hanya dikirim untuk Superadmin; Admin cabang menerimanya `null` dan daftar pengiriman tidak dibaca (D-889).

| Prop | Isi | Sumber |
|---|---|---|
| `connection` | `{ state, label }` (`WhatsappConnectionState`) atau `null` bila layanan tidak terjangkau atau pemintanya bukan Superadmin | `:158-163` |
| `qr` | data URL QR nomor utama hanya saat `state = needs_pairing`; selain itu `null`; `null` juga bila pengambilan QR gagal | `:167-171` |
| `serviceError` | `{ code, message }` dari `WhatsappServiceUnavailable`, atau `null` | `:181-183` |
| `checkedAt` | `now()->toISOString()` (UTC) | `:191` |
| `deliveries` | `WhatsappDeliveryAttemptResource::collection` (paginator): `id`, `attempted_at`, `phone_masked`, `attempt_number`, `delivery_state`, `delivery_state_label`, `error_code`; whitelist: tanpa `request_id`, `otp_challenge_id`, OTP, isi pesan, atau nomor penuh | `WhatsappDeliveryAttemptResource.php:22-30` |
| `filters` | `{ q }` | `:193` |
| `account` | `{ phone, name }` bila Tersambung dan akun diketahui; selain itu `null` | `WhatsappStatusData.php:48-53` |
| `summary` | `{ status, label, reason, reason_label }`: `healthy`/"Sehat" bila Tersambung; selain itu `problem`/"Bermasalah" dengan `reason` `disconnected`, `needs_pairing`, atau `unreachable` (layanan tidak terjangkau) beserta labelnya | `WhatsappStatusData.php:23-41` |
| `deliveryFailures` | `{ count, last_failed_at }`: jumlah percobaan OTP (`kind = otp`) berstatus `failed` atau `connection_disconnected` dengan `created_at` dalam 24 jam terakhir (batas tepat 24 jam ikut) dan waktu terakhir (ISO UTC); satu agregasi SQL; dihitung dari database sehingga tetap ada saat layanan tidak terjangkau | `WhatsappStatusData.php:15,81-94` |

Aturan: nomor pengirim yang tidak diketahui dan kegagalan OTP **tidak** mengubah `summary` (hanya keterangan) (`WhatsappStatusData.php:18-19`). Halaman status hanya-baca: `GET admin.whatsapp.show` tidak menulis database maupun audit (`WhatsappConnectionTest.php:200,370`); halaman QR per sesi menulis satu audit `open_whatsapp_qr` hanya bila QR diminta ke layanan ([12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §4 A). Daftar `deliveries` berpaginasi di server dan dicari lewat `q` (`ListWhatsappDeliveries`); nomor tujuan dari `destination_masked`, atau untuk baris lama `PhoneNumber::mask` dari `otp_challenges.phone` (`WhatsappDeliveryAttemptResource.php:25`; aturan nomor [01-auth-account](../01-auth-account/spec.md)). Pengambilan `deliveries` tidak menimbulkan N+1 (`WhatsappDeliveryListTest.php:90`).

Props bersama (`name` = `config('app.name')`, `clinicTimezone` = `config('clinic.timezone')`) dimiliki [02-architecture.md](../../02-architecture.md) §Alur request; `app/Http/Middleware/HandleInertiaRequests.php:54-55`.

### B. Rancangan disetujui

Props layar "Antrean pesan WhatsApp" `[VERIFIKASI saat tiket]`; props tabel WhatsApp per nomor sudah ada (di atas); prop kuota per cabang, masa simpan, dan Kontak bantuan sudah ada (§5.A). Aturan isi layar: [ui.md](ui.md) §1.B dan §2.B. Props layar WhatsApp baru dan kontrak service: [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §5.

## 6. Job/Command/Notification/Scheduler

### A. Keadaan sekarang

Domain ini tidak memiliki job, command, atau notifikasi sendiri. Dua jadwal yang menyentuh datanya:
- `activitylog:clean --force` harian 03:00 zona klinik (`routes/console.php:18`) memakai `app/Actions/Admin/CleanAuditLogs.php` dan `config/activitylog.php:13`; dimiliki [10-reports-audit](../10-reports-audit/spec.md). Jadwal ini tidak menyentuh `system_settings`, `consent_texts`, atau `whatsapp_delivery_attempts`.
- `app:clean-whatsapp-delivery-attempts` harian 03:00 zona klinik (`routes/console.php:19–20`) membaca masa simpan baris "Pengiriman WhatsApp" (kunci peta `whatsapp-deliveries`) dan menghapus catatan pengiriman yang lebih tua; dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6.A.

### B. Rancangan disetujui

Pembersihan harian 03:00 sudah membaca masa simpan per kelompok (`CleanAuditLogs`, [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4); penghapusan tetap hanya di pekerjaan harian itu, bukan saat pengaturan diubah. Baris "Pengiriman WhatsApp" ([data.md](data.md) §1.B) dibaca pembersihan harian terpisah (§6.A); keduanya tidak saling menyentuh.

## 7. Kode galat & pesan

### A. Keadaan sekarang

| Keadaan | Respons | Pesan | Sumber |
|---|---|---|---|
| Validasi kuota per cabang gagal | 302 balik dengan galat `initial_capacity` atau `max_capacity` (422 bila JSON); tanpa tulis dan tanpa audit | tabel §2 | `SessionQuotaRequest.php` |
| Cabang tidak ada, atau cabang lain bagi Admin cabang | 404 | halaman 404 bawaan | `UpdateBranchSessionQuotaRequest.php`; `SystemSettingManagementTest.php` |
| Admin cabang memakai "terapkan ke semua cabang" | 403 | halaman 403 bawaan | `SystemSettingPolicy::updateAllSessionQuotas` |
| Simpan kuota satu cabang sukses (juga nilai sama) | redirect ke `admin.settings.index` + toast `success` | Kuota :name disimpan. | `BranchSessionQuotaController.php`; `lang/id/system-settings.php` (`session_quota_saved`) |
| Terapkan kuota ke semua cabang sukses | redirect ke `admin.settings.index` + toast `success` | Kuota semua cabang disimpan. | `lang/id/system-settings.php` (`session_quota_all_saved`) |
| Simpan Kontak bantuan sukses | redirect ke `admin.settings.index` + toast `success` | Pengaturan berhasil disimpan. | `HelpContactController.php`; `lang/id/system-settings.php:4` |
| Validasi masa simpan gagal (`log_name` terkunci atau di luar kelompok yang dapat diatur, `retention` di luar pilihan, `confirm_shorten` bukan boolean) | 302 balik (422 bila JSON) dengan galat `log_name`, `retention`, atau `confirm_shorten` | `lang/id/system-settings.php` (`audit_retention.log_name`, `.retention`, `.confirm_shorten`) | `UpdateAuditRetentionRequest.php` |
| Memperpendek masa simpan tanpa `confirm_shorten` | 302 balik (422 bila JSON) dengan galat `confirm_shorten`; tanpa perubahan dan tanpa audit | `audit_retention.confirm_shorten` | `UpdateAuditRetention.php` |
| Simpan masa simpan sukses (juga nilai sama) | redirect ke `admin.settings.index` + toast `success` | Masa simpan {label kelompok} disimpan. | `AuditRetentionController.php`; `lang/id/system-settings.php` (`audit_retention_saved`) |
| Validasi teks persetujuan gagal | 302 balik dengan galat `consent_type`, `title`, `body` | tabel §2 dan pesan bawaan Laravel (bahasa Indonesia, `title` dan `body` memakai nama atribut di atas) | `StoreConsentTextRequest.php:31-43` |
| Simpan versi baru sukses | redirect ke detail versi baru + toast `success` | Versi :version teks persetujuan berhasil disimpan. Aktifkan agar berlaku. | `ConsentTextController.php:52`; `lang/id/consent-texts.php:4` |
| Aktifkan versi yang belum pernah diterbitkan, sukses | redirect ke daftar + toast `success` | Versi :version teks persetujuan diaktifkan. Semua pengguna akan diminta menyetujui ulang. | `ConsentTextController.php:66-69`; `lang/id/consent-texts.php:5` |
| Aktifkan versi yang pernah diterbitkan (rollback), sukses | redirect ke daftar + toast `success` | Versi :version teks persetujuan diaktifkan. Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya. | `ConsentTextController.php:63-69`; `lang/id/consent-texts.php:6` |
| Audit gagal ditulis saat simpan atau aktifkan | seluruh perubahan dibatalkan (satu transaksi) | - | `ConsentTextManagementTest.php:329` |
| Pengguna tanpa izin | 403 | halaman 403 bawaan | §4 |
| Layanan WhatsApp tidak dikonfigurasi (`not_configured`) | halaman tetap 200; `serviceError.code = not_configured` | Layanan WhatsApp belum dikonfigurasi. | `app/Integrations/WhatsappServiceUnavailable.php:41` |
| Layanan tidak terjangkau (`connection_failed`) | 200; `serviceError` terisi | Layanan WhatsApp tidak dapat dihubungi. | `WhatsappServiceUnavailable.php:46` |
| Tanda tangan ditolak (`invalid_signature`) | 200; `serviceError` terisi | Layanan WhatsApp menolak tanda tangan permintaan. | `WhatsappServiceUnavailable.php:51` |
| Jawaban tak dikenal (`unexpected_response`) | 200; `serviceError` terisi | Layanan WhatsApp memberi jawaban yang tidak dikenal. | `WhatsappServiceUnavailable.php:76` |
| Pairing ulang gagal dimulai (`reset_failed`) | redirect + toast `error` | Pairing ulang gagal dimulai. Periksa status layanan lalu coba lagi. (toast); pesan galat internal "Layanan WhatsApp gagal memulai pairing ulang." tidak ditampilkan | `WhatsappConnectionController.php:60-64`; `lang/id/whatsapp.php:6`; `WhatsappServiceUnavailable.php:56` |
| Pairing ulang sukses, perangkat lama terputus | redirect + toast `success` | Pairing ulang dimulai. Pindai kode QR baru dengan WhatsApp klinik. | `WhatsappConnectionController.php:66-67`; `lang/id/whatsapp.php:4` |
| Pairing ulang sukses, perangkat lama belum terputus | redirect + toast `warning` | Pairing ulang dimulai, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel klinik, lalu pindai kode QR baru. | `WhatsappConnectionController.php:68`; `lang/id/whatsapp.php:5` |
| Teks ringkasan Sehat / Bermasalah dan alasan | label di props `summary` | Sehat; Bermasalah; Terputus; Perlu scan QR; Layanan tidak dapat dihubungi | `lang/id/whatsapp.php:7-11` |

Pesan `serviceError` sengaja tetap dan tanpa data: tidak memuat secret, nomor, atau URL. Audit `whatsapp` mencatat hasil pairing ulang, sambung ulang, hubungkan, hapus sesi, dan pembukaan QR yang meminta QR ke layanan termasuk saat gagal (aksi sensitif karena dapat memutus kanal pengiriman). Teks toast aksi per sesi (`lang/id/whatsapp.php:15-25`): [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §7. Kode galat service dan klien (`error_code` di tabel pengiriman): [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §7.

Label aksi dan kelompok audit di layar Audit log (`lang/id/audit-log.php`): kelompok `system-settings` = "Pengaturan sistem", `consents` = "Teks persetujuan", `whatsapp` = "WhatsApp"; aksi `update_system_setting` = "Ubah pengaturan sistem" (Kontak bantuan), `update_branch_session_quota` = "Ubah kuota sesi cabang" (properti `initial_capacity` = "Kuota awal", `max_capacity` = "Batas maksimal"; hanya terlihat Superadmin, [10-reports-audit](../10-reports-audit/spec.md) §3, §4.2), `create_consent_text` = "Simpan versi teks persetujuan", `publish_consent_text` = "Aktifkan teks persetujuan", `reset_whatsapp_pairing` = "Pasangkan ulang WhatsApp", `connect_whatsapp_session` = "Hubungkan WhatsApp cabang", `delete_whatsapp_session` = "Hapus sesi WhatsApp", `open_whatsapp_qr` = "Buka kode QR WhatsApp" (`lang/id/audit-log.php:32-47,82,84,113-118`). Pemilik layar audit: [10-reports-audit](../10-reports-audit/spec.md).

### B. Rancangan disetujui

- Teks gagal kirim OTP memuat nomor bantuan: "Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>."; bila nomor bantuan kosong: "Hubungi petugas klinik." Teks pemakaiannya dimiliki [01-auth-account](../01-auth-account/ui.md); domain ini hanya menyediakan nilai pengaturannya.
- Peringatan saat memendekkan masa simpan: memuat perkiraan jumlah catatan yang akan terhapus dan meminta konfirmasi ([ui.md](ui.md) §4.A).

## 8. Path kode

| Path | Isi |
|---|---|
| `routes/admin.php` | route `admin.settings.*`, `admin.consent-texts.*`, `admin.whatsapp.*` |
| `app/Http/Controllers/Admin/{SystemSettingController,BranchSessionQuotaController}.php` | halaman pengaturan sistem; simpan kuota satu cabang dan semua cabang |
| `app/Http/Controllers/Admin/ConsentTextController.php` | daftar, detail, simpan, aktifkan teks persetujuan |
| `app/Http/Controllers/Admin/WhatsappConnectionController.php` | halaman WhatsApp, aksi per sesi, dan pairing ulang |
| `app/Http/Requests/Admin/{SessionQuotaRequest,UpdateBranchSessionQuotaRequest,UpdateAllBranchSessionQuotasRequest,StoreConsentTextRequest,IndexConsentTextRequest,PagedSearchListRequest}.php` | validasi dan otorisasi |
| `app/Actions/Admin/{UpdateBranchSessionQuota,ApplySessionQuotaToAllBranches,ListConsentTexts,ListWhatsappDeliveries,ResetWhatsappPairing,ConnectWhatsappBranch,DeleteWhatsappSession,AuditWhatsappSession}.php` | operasi halaman admin |
| `app/Actions/Consents/{CreateConsentTextVersion,ResolveNextConsentTextVersion,PublishConsentText}.php` | versi teks persetujuan (`AcceptConsent.php` milik 01) |
| `app/Policies/{SystemSettingPolicy,ConsentTextPolicy}.php` | otorisasi |
| `app/Http/Resources/{BranchSessionQuotaResource,ConsentTextResource,ConsentTextDetailResource,EnumOptionResource,WhatsappDeliveryAttemptResource}.php` | bentuk props |
| `app/Support/{WhatsappStatusData,WhatsappNumberRows}.php` | ringkasan Sehat/Bermasalah, akun pengirim, kegagalan 24 jam, baris tabel nomor |
| `app/Support/BranchSessionQuotas.php` | satu-satunya pembaca kuota per cabang (D-624); juga dipakai FormRequest staf dan prop `branchQuotas` ([03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md)) |
| `app/Models/{SystemSetting,BranchSessionQuota,ConsentText}.php`, `app/Enums/{SystemSettingKey,ConsentType,WhatsappConnectionState,WhatsappDeliveryState}.php` | model dan enum |
| `lang/id/{system-settings,consent-texts,whatsapp}.php` | teks galat dan toast |
| `database/seeders/{BranchSessionQuotaSeeder,ConsentTextSeeder}.php` | data awal |

Berkas milik domain lain yang dipanggil: `app/Integrations/` (klien service, [12-whatsapp-service](../12-whatsapp-service/backend.md) §8), `app/Http/Middleware/EnsureConsentIsCurrent.php` ([01-auth-account](../01-auth-account/backend.md)), `app/Actions/Admin/CleanAuditLogs.php` ([10-reports-audit](../10-reports-audit/backend.md)), `app/Actions/Whatsapp/CleanWhatsappDeliveryAttempts.php` dan `app/Console/Commands/CleanWhatsappDeliveryAttemptsCommand.php` ([12-whatsapp-service](../12-whatsapp-service/backend.md) §6.A). Daftar baris masa simpan dan labelnya: `app/Support/Audit/AuditRetention.php` (`rows()`, `rowLabel()`).
