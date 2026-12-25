# Akses & organisasi — backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, FormRequest, Action, Policy, props Inertia, command, dan pesan galat apa yang melayani kelola cabang, dokter, pengguna, undangan & penugasan asisten, onboarding, dan inisialisasi Superadmin. |
| Sumber kebenaran | `routes/admin.php`, `routes/staff.php` (bagian asisten/onboarding), `app/Http/Controllers/Admin/`, `app/Http/Controllers/Staff/`, `app/Actions/Admin/`, `app/Actions/Assistants/`, `app/Policies/`, `app/Console/Commands/CreateSuperadminCommand.php`, `app/Providers/AppServiceProvider.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [../../04-security-privacy.md](../../04-security-privacy.md) (otorisasi berlapis, 403/404), [../../02-architecture.md](../../02-architecture.md) (lapisan, letak gerbang middleware) |

## 1. Route

Semua route di bawah memakai middleware grup `auth`. Gerbang global (wajib ganti sandi, persetujuan data, onboarding asisten) dipasang di grup `web`; letak dan urutannya dijelaskan di [../../02-architecture.md](../../02-architecture.md). Otorisasi per route dilakukan di `authorize()` FormRequest atau `Gate::authorize` di controller (bukan `can:` di route).

### 1.1 Admin (`routes/admin.php`, prefix `/admin`, nama `admin.*`)

| Nama | Metode | URL | Controller@aksi | Otorisasi |
|---|---|---|---|---|
| `admin.branches.index` | GET | `/admin/branches` | `BranchController@index` | `IndexBranchRequest` → `BranchPolicy::viewAny` |
| `admin.branches.store` | POST | `/admin/branches` | `BranchController@store` | `StoreBranchRequest` → `BranchPolicy::create` |
| `admin.branches.update` | PATCH | `/admin/branches/{branch}` | `BranchController@update` | `UpdateBranchRequest` → `BranchPolicy::update` |
| `admin.branches.opening-hours.show` | GET | `/admin/branches/{branch}/opening-hours` | `BranchOpeningHoursController@show` | `Gate::authorize('manageOpeningHours', $branch)`; JSON (§5), `Cache-Control: no-store` |
| `admin.branches.opening-hours.update` | PUT | `/admin/branches/{branch}/opening-hours` | `BranchOpeningHoursController@update` | `UpdateBranchOpeningHoursRequest` → `BranchPolicy::manageOpeningHours`; redirect kembali + toast |
| `admin.branches.opening-exceptions.store` | POST | `/admin/branches/{branch}/opening-exceptions` | `BranchOpeningExceptionController@store` | `StoreBranchOpeningExceptionRequest` → `manageOpeningHours`; redirect kembali + toast |
| `admin.branches.opening-exceptions.update` | PATCH | `/admin/branches/{branch}/opening-exceptions/{opening_exception}` | `BranchOpeningExceptionController@update` | `UpdateBranchOpeningExceptionRequest` → `manageOpeningHours`; redirect kembali + toast |
| `admin.branches.opening-exceptions.destroy` | DELETE | `/admin/branches/{branch}/opening-exceptions/{opening_exception}` | `BranchOpeningExceptionController@destroy` | `DeleteBranchOpeningExceptionRequest` → `manageOpeningHours`; redirect kembali + toast |
| `admin.doctors.index` | GET | `/admin/doctors` | `DoctorController@index` | `IndexDoctorRequest` → `DoctorPolicy::viewAny` |
| `admin.doctors.store` | POST | `/admin/doctors` | `DoctorController@store` | `StoreDoctorRequest` → `DoctorPolicy::create` |
| `admin.doctors.branches.update` | PUT | `/admin/doctors/{doctor}/branches` | `DoctorController@updateBranches` | `DoctorPolicy::updateBranches` |
| `admin.doctors.branches.status.update` | PATCH | `/admin/doctors/{doctor}/branches/{branch}/status` | `DoctorController@updateBranchStatus` | `DoctorPolicy::updatePractice` |
| `admin.doctors.status.update` | PATCH | `/admin/doctors/{doctor}/status` | `DoctorController@updateStatus` | `DoctorPolicy::updateStatus` |
| `admin.doctors.assistant-invites.index` | GET | `/admin/doctors/{doctor}/assistant-invites` | `DoctorAssistantInviteController@index` | `DoctorAssistantInvitePolicy::viewAnyForDoctor` |
| `admin.doctors.assistant-invites.store` | POST | `/admin/doctors/{doctor}/assistant-invites` | `DoctorAssistantInviteController@store` | `StoreDoctorAssistantInviteRequest` → `DoctorAssistantInvitePolicy::createForDoctor` (D-628); respons JSON 201, `Cache-Control: no-store` |
| `admin.users.index` | GET | `/admin/users` | `UserController@index` | `IndexUserRequest` → `UserPolicy::viewAny` |
| `admin.users.store` | POST | `/admin/users` | `UserController@store` | `StoreUserRequest` → `UserPolicy::create` |
| `admin.users.access.update` | PUT | `/admin/users/{user}/access` | `UserController@updateAccess` | `UserPolicy::updateAccess` |
| `admin.users.status.update` | PATCH | `/admin/users/{user}/status` | `UserController@updateStatus` | `UserPolicy::updateStatus` |
| `admin.users.phone.update` | PATCH | `/admin/users/{user}/phone` | `UserController@updatePhone` | `UserPolicy::changePhone` |
| `admin.users.password-reset.store` | POST | `/admin/users/{user}/password-reset` | `UserPasswordResetController@store` | `UserPolicy::resetPassword` (alur kode reset milik [../01-auth-account/backend.md](../01-auth-account/backend.md)) |

Route `admin.settings.*`, `admin.tooth-conditions.*`, `admin.consent-texts.*` dimiliki [../11-admin-settings/backend.md](../11-admin-settings/backend.md); `admin.treatments.*` oleh [../06-clinical-records/backend.md](../06-clinical-records/backend.md#9-bank-tindakan); `admin.audit-log.index` oleh [../10-reports-audit/backend.md](../10-reports-audit/backend.md); `admin.whatsapp.*` oleh [../12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md). Baris hak Admin cabang untuk WhatsApp ada di matriks [spec.md §4.2](spec.md#42-matriks-hak-akses).

### 1.2 Asisten dan onboarding (`routes/staff.php`, prefix `/staff`, nama `staff.*`)

| Nama | Metode | URL | Controller@aksi | Otorisasi / middleware tambahan |
|---|---|---|---|---|
| `staff.assistants.index` | GET | `/staff/assistants` | `AssistantInviteController@index` | `AssistantInviteIndexRequest`; `Gate::authorize('viewAny', DoctorAssistantInvite::class)` |
| `staff.assistant-invites.store` | POST | `/staff/assistant-invites` | `AssistantInviteController@store` | `StoreAssistantInviteRequest` → `DoctorAssistantInvitePolicy::create`; respons JSON 201, `Cache-Control: no-store` |
| `staff.assistant-invites.accept` | POST | `/staff/assistant-invites/accept` | `AssistantInviteController@accept` | `AcceptAssistantInviteRequest` → `DoctorAssistantInvitePolicy::accept`; `throttle:assistant-invite-accept` |
| `staff.assistant-invites.destroy` | DELETE | `/staff/assistant-invites/{invite}` | `AssistantInviteController@destroy` | `RevokeAssistantInviteRequest` → `DoctorAssistantInvitePolicy::revoke` |
| `staff.assistant-assignments.destroy` | DELETE | `/staff/assistant-assignments/{assignment}` | `AssistantAssignmentController@destroy` | `RevokeAssignmentRequest` → `DoctorAssistantAssignmentPolicy::revoke` |
| `staff.onboarding.index` | GET | `/staff/onboarding` | `AssignmentOnboardingController@index` | role `assistant` (403 selain itu) |
| `staff.onboarding.show` | GET | `/staff/onboarding/{assignment}` | `AssignmentOnboardingController@show` | `DoctorAssistantAssignmentPolicy::viewOnboarding`; status harus `pending_configuration` (404 bila tidak) |
| `staff.onboarding.complete` | POST | `/staff/onboarding/{assignment}/complete` | `AssignmentOnboardingController@complete` | `CompleteAssignmentOnboardingRequest` → `viewOnboarding` |

Route `staff.doctors.late-tolerance.update` (ubah toleransi dokter di luar onboarding), `staff.schedules.*`, `staff.delegations.*`, dan `staff.delegation-requests.*` bukan milik domain ini: toleransi dan jadwal di [../03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md), delegasi edit medis di [../06-clinical-records/backend.md](../06-clinical-records/backend.md).

### 1.3 Pintu halaman pertama

| Nama | Metode | URL | Controller@aksi | Catatan |
|---|---|---|---|---|
| `dashboard` | GET | `/dashboard` | `Staff\DashboardController@entry` | Memilih tujuan menurut kemampuan akun (§4.7). Berlaku untuk semua akun masuk. |

### 1.4 Jam buka cabang

Lima route di §1.1 memakai route model binding terscope: `{opening_exception}` dicari lewat `Branch::openingExceptions()`, jadi pengecualian cabang lain lewat URL cabang sendiri menjadi 404 (nama parameter `opening_exception` agar binding terscope menemukan relasinya). Hak dan layar: [spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang) dan [ui.md §2.7](ui.md#27-pengaturan-jam-buka-cabang); tabel: [data.md §1.10](data.md#110-jam-buka-cabang). Superadmin (izin `branches.manage`) mengelola semua cabang, Admin cabang hanya cabangnya (cabang lain 404), dokter, asisten, dan pasien 403.

Isian dan aturan (FormRequest di §2, pesan di §7):

- **Jam mingguan (`PUT`):** `days` tepat tujuh isian (satu per hari ISO 1–7, tanpa hari ganda); tiap hari `is_open` boolean; hari buka wajib `opens_at` dan `closes_at` berformat `H:i`, `closes_at` setelah `opens_at` (tidak melewati tengah malam); jam hari tutup diabaikan. `UpdateBranchOpeningHours` mengunci cabang, menulis ulang tujuh hari (hari tutup = tanpa baris), dan menulis audit hanya bila peta jam berubah.
- **Pengecualian (`POST`, `PATCH`):** `date` `Y-m-d`, hari ini menurut tanggal lokal cabang atau sesudahnya (`Branch::localToday()`), unik per cabang (ubah mengabaikan barisnya sendiri); `is_closed` boolean; `opens_at` dan `closes_at` wajib `H:i` bila bukan tutup (jenis tutup selalu menyimpan `null`, jam yang ikut terkirim dibuang); "buka lebih lama" harus mencakup jam mingguan hari itu (`opens_at` ≤ jam buka mingguan dan `closes_at` ≥ jam tutup mingguan) dan tidak sama persis dengannya; hari yang tutup menurut jam mingguan atau cabang yang belum diatur menerima rentang sah apa pun; `reason` boleh kosong, maks 255. `PATCH` boleh mengganti semua kolom selama tanggal lama dan tanggal baru belum lewat dan tanggal baru unik.
- **Sudah lewat:** pengecualian yang `date`-nya sebelum tanggal lokal cabang hari ini tidak dapat diubah atau dihapus (`ValidationException` pada `date`, 422); hari ini masih boleh.
- **Audit (D-620):** kelompok `branches`, satu entri per simpan yang mengubah sesuatu, dalam transaksi yang sama; properti `branch_id`, `before`, `after`. Jam mingguan: peta `monday` … `sunday` ke `HH:MM-HH:MM` jam lokal cabang atau `null` (tutup). Pengecualian: `{date, is_closed, opens_at, closes_at, reason}` (tambah: `before` null; hapus: `after` null). Subjek log adalah cabang. Aksi `update_branch_opening_hours`, `create_branch_opening_exception`, `update_branch_opening_exception`, `delete_branch_opening_exception`; labelnya di `lang/id/audit-log.php`, tanpa aturan tampil baru karena `branches` sudah menampilkan `branch_id`, `before`, dan `after` ([../10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.2). Simpan tanpa perubahan tidak menulis baris maupun audit dan tidak menyentuh `updated_at`.
- **Pembaca untuk aturan sesi:** `App\Support\BranchOpeningHours::forDate(Branch, tanggal lokal)` mengembalikan `BranchOpening` (`state` enum `BranchOpeningState`: `NotConfigured`, `Closed`, `Open`; `opensAt` dan `closesAt` `HH:MM` lokal; `startsAtUtc` dan `endsAtUtc` UTC). Pengecualian mengalahkan jam mingguan; tanpa satu pun baris mingguan hasilnya `NotConfigured` walau ada pengecualian. Tanpa cache.

**Mengubah jam buka membatalkan sesi kosong mendatang di luar jam buka baru dan menandai yang berpasien.** Keempat Action memakai bingkai `App\Actions\Admin\ChangeBranchOpening` (kunci dokter lalu cabang, perubahan, lalu `ReconcileAffectedSessions`); aturannya dimiliki [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi) (D-682..D-684, D-688). Bila sesi yang terkena terus dipakai petugas lain, simpanan ditolak pada `days` (jam mingguan) atau `date` (pengecualian). Kartu "perlu ditangani" untuk sesi berpasien yang terkena sudah ada ([../04-booking/ui.md](../04-booking/ui.md#27-dashboard-petugas-staffdashboard) butir 1a). Penolakan jadwal mingguan, baris onboarding, sesi manual, geser, dan buka kembali sesi di luar jam buka atau pada cabang "belum diatur" dan penyaringan generator sudah memakai kelas pembaca di atas lewat `SaveSession`, `SavePracticeSchedule`, `CompleteAssignmentOnboarding`, dan `PracticeScheduleSlots` ([../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi), D-503, D-647, D-674..D-680). Selain `forDate`, pembaca punya `forLoadedDate` (dari relasi `openingHours` dan `openingExceptions` yang dimuat, tanpa query) dan `weeklyForDay` (jam mingguan satu hari ISO tanpa pengecualian), dan rumus "di dalam jam buka" ada di `BranchOpening::contains`.

## 2. FormRequest

| Request | Aturan isian (ringkas) |
|---|---|
| `Admin\IndexBranchRequest`, `IndexDoctorRequest` | turunan `PagedSearchListRequest`: `q` (batas `SearchListRequest`), `page` ≥ 1, `per_page` (nilai dari `ListPagination::PER_PAGE_OPTIONS`) |
| `Admin\IndexUserRequest` | seperti di atas + `role` opsional, harus salah satu dari `patient`, `assistant`, `doctor`, `admin`, `superadmin` |
| `Admin\StoreBranchRequest` | `name` wajib, string, maks 150; `address` boleh kosong; `contact_phone` boleh kosong, string, aturan `App\Rules\ContactPhone` (8–15 angka, maksimal 30 karakter; pesan Indonesia tanpa mengulang nilai yang diketik); `timezone` (jika ada) wajib, maks 64, zona waktu valid, dan salah satu nilai enum `BranchTimezone` (`Asia/Jakarta`, `Asia/Makassar`, `Asia/Jayapura`); zona valid di luar tiga mendapat pesan `branches.timezone_unsupported`; `is_active` (jika ada) boolean |
| `Admin\UpdateBranchRequest` | semua isian `sometimes`; selain itu sama (aturan `timezone` sama dengan `StoreBranchRequest`; pergantian zona ditolak di `UpdateBranch` bila cabang punya sesi mendatang, lihat §3.1). Superadmin dan Admin cabang (cabangnya) mengirim semua isian yang sama (D-628) |
| `Admin\UpdateBranchOpeningHoursRequest` | `days` wajib array berisi tepat 7 isian; `days.*.day_of_week` integer 1–7 (nilai dari `App\Enums\IsoWeekday`), berbeda; `days.*.is_open` boolean; bila buka, `days.*.opens_at` dan `days.*.closes_at` wajib `H:i`, `closes_at` setelah `opens_at`; hari tutup melewati aturan jam (`exclude_unless`). `authorize()` memanggil `Gate::inspect('manageOpeningHours', $branch)` |
| `Admin\StoreBranchOpeningExceptionRequest` | `date` wajib `Y-m-d`, tidak sebelum `Branch::localToday()`, unik per cabang; `is_closed` wajib boolean; `opens_at`, `closes_at` wajib `H:i` dan `closes_at` setelah `opens_at` bila `is_closed` false; `reason` boleh kosong maks 255; pemeriksaan tambahan "mencakup jam mingguan dan lebih panjang" di `after()` (galat pada `opens_at`) |
| `Admin\UpdateBranchOpeningExceptionRequest` | turunan `StoreBranchOpeningExceptionRequest`; keunikan `date` mengabaikan pengecualian yang diubah |
| `Admin\DeleteBranchOpeningExceptionRequest` | tanpa isian; hanya `Gate::inspect('manageOpeningHours', $branch)` |
| `Admin\StoreDoctorRequest` | `name` wajib maks 150; `phone` dinormalisasi `PhoneNumber::normalize`, wajib, unik di `users.phone`; `display_name` wajib maks 150; `speciality` boleh kosong maks 100; `branch_ids` wajib, array, minimal 1; tiap id integer, berbeda, ada di `branches` dan aktif; bagi Admin cabang id juga harus salah satu cabang aktif yang ia pegang (selain itu 422 `validation.exists`, D-628) |
| `Admin\UpdateDoctorBranchesRequest` | `branch_ids` harus ada (boleh array kosong), tiap id integer, berbeda, cabang aktif; bagi Admin cabang id juga harus cabang aktif yang ia pegang (422 `validation.exists`); `authorize()` memanggil `Gate::inspect('updateBranches', $doctor)` |
| `Admin\UpdateDoctorBranchStatusRequest`, `UpdateDoctorStatusRequest` | `is_active` wajib boolean |
| `Admin\StoreUserRequest` | `name` wajib maks 150; `phone` dinormalisasi, wajib, unik. Hanya membuat akun asisten. Bagi Admin cabang: `created_for_branch_id` wajib, integer, cabang aktif yang ia pegang (satu cabang aktif → terisi otomatis sebelum validasi; id lain 422 `validation.exists`); Superadmin tidak memakai isian ini (D-627) |
| `Admin\StoreDoctorAssistantInviteRequest` | `authorize()` memanggil `Gate::inspect('createForDoctor', [DoctorAssistantInvite::class, $doctor])`; `branch_id` wajib, cabang aktif yang dipegang Admin dan tempat dokter itu berpraktik aktif (satu kandidat → terisi otomatis; selain itu 422 `assistants.unavailable_branch`); `valid_days` integer antara `invite_valid_days_min` dan `invite_valid_days_max`, kosong memakai bawaan (D-628) |
| `Admin\UpdateUserAccessRequest` | `roles` (harus ada, array; nilai dari lima role), `branch_ids` (opsional; cabang aktif). Tidak ada isian `permissions`: izin langsung per akun tidak ada, isian itu bila tetap dikirim diabaikan dan tidak membuat izin apa pun. Aturan tambahan: role `doctor`/`patient` ditolak; `admin` wajib ≥ 1 cabang; cabang hanya untuk `admin`; `admin` tidak boleh digabung `superadmin` |
| `Admin\ShowWhatsappConnectionRequest`, `Admin\ManageWhatsappSessionRequest` | `authorize()` memanggil `Gate::authorize('view-whatsapp')` (halaman status) atau `Gate::authorize('manage-whatsapp-main')` / `Gate::authorize('manage-whatsapp-branch', $branch)` (QR, sambung ulang, hubungkan, hapus sesi) sehingga status penolakan Policy (403 atau 404) tetap; kedua kelas memakai aturan query `PagedSearchListRequest` |
| `Admin\UpdateUserStatusRequest` | `account_status` wajib, nilai enum `AccountStatus` |
| `Admin\UpdateUserPhoneRequest` | `phone` dinormalisasi, wajib, tidak sama dengan nomor sekarang, unik (mengabaikan akun target); `reason` wajib, maks 255 |
| `Staff\AssistantInviteIndexRequest` | `q`, `tab` (hanya nilai `undangan`), `assistants_*` dan `invites_*` (`page`, `per_page`, `sort`, `direction`); urut asisten: `name`, `branch`, `since`; urut undangan: `branch`, `expires`; bawaan asisten nama asisten A–Z lalu `id`, bawaan undangan `id` turun |
| `Staff\StoreAssistantInviteRequest` | `branch_id` wajib, integer, cabang aktif dan pasangan aktif milik dokter pembuat; `valid_days` integer antara `invite_valid_days_min` dan `invite_valid_days_max` (1–30), bila kosong memakai bawaan 7 |
| `Staff\AcceptAssistantInviteRequest` | `code`: dipangkas dan diubah ke huruf besar, wajib, tepat 8 karakter dari alfabet kode; semua galat memakai satu pesan "kode tidak dapat digunakan" |
| `Staff\RevokeAssistantInviteRequest`, `RevokeAssignmentRequest` | tanpa isian; hanya otorisasi lewat Policy |
| `Staff\CompleteAssignmentOnboardingRequest` | `late_after_minutes` wajib integer 1–65535; `late_tolerance_confirmed` dan `schedules_confirmed` wajib `accepted`; `practice_schedules` (opsional) berisi `id` (opsional), `day_of_week` 1–7, `start_time` dan `end_time` format `H:i` (selesai setelah mulai), `session_duration_minutes` 1–65535 (batas penyimpanan; batas menurut jam praktik dinilai Action, D-647), `default_capacity` bilangan bulat sedikitnya 1 dan, bila jadwal baru atau nilainya berubah dari yang tersimpan (dicocokkan lewat `id`), tidak melebihi batas maksimal cabang penugasan (`lang/id/sessions.php` `capacity_above_branch_max`, D-626), `is_active` (opsional). Aturan jadwal dan kuota milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |

Batas kuota isian onboarding mengikuti batas maksimal cabang penugasan (D-626); rentang 1–65535 untuk durasi sesi dan toleransi hanya batas penyimpanan; batas menurut jam praktik (durasi sesi tidak melebihi jam praktik jadwalnya, galat di `practice_schedules.{i}.session_duration_minutes`) dan batas toleransi (galat di `late_after_minutes`, dihitung sesudah baris jadwal tersimpan dalam transaksi yang sama) dinilai `CompleteAssignmentOnboarding` (D-647, D-648). Aturan dan alasannya milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md).

## 3. Action

Setiap Action memakai transaksi dan menulis audit (kelompok log di dalam kurung). Properti audit tidak memuat nomor HP, kode, atau data klinis.

### 3.1 `app/Actions/Admin/`

| Action | Perilaku |
|---|---|
| `CreateBranch` | Membuat cabang pada klinik tunggal (`Clinic::sole()`); mengisi `name`, `address`, `contact_phone`, `timezone`, `is_active`. Audit `create_branch` (`branches`) dengan `before` null dan `after` (tanpa nomor kontak); bila nomor diisi, properti tambahan `contact_phone_changed: true`. |
| `UpdateBranch` | Mengunci cabang; bidang yang boleh diubah `name`, `address`, `contact_phone`, `timezone`, `is_active`; semua isian itu berlaku untuk Superadmin dan Admin cabang (cabangnya, D-628). Setelah kunci, zona yang berbeda dari yang tersimpan ditolak (`ValidationException` pada `timezone`, `branches.timezone_locked`) bila cabang punya sesi dengan `ends_at` belum lewat, status apa pun termasuk Dibatalkan; zona sama tidak diperiksa. Audit `update_branch` hanya bila ada perubahan; `before`/`after` tidak memuat nomor kontak, dan perubahan nomor menambah properti `contact_phone_changed: true` (perubahan nomor saja tetap menulis audit). |
| `UpdateBranchOpeningHours` | Mengunci cabang, membandingkan peta tujuh hari sekarang dengan yang dikirim, menulis ulang baris (hari tutup = tanpa baris) dan audit `update_branch_opening_hours` hanya bila berbeda. |
| `CreateBranchOpeningException`, `UpdateBranchOpeningException`, `DeleteBranchOpeningException` | Mengunci cabang (lalu baris pengecualian untuk ubah dan hapus); ubah dan hapus menolak tanggal yang sudah lewat menurut zona cabang (`ValidationException` pada `date`, `branches.opening_exception_past`). Isian dinormalisasi `BranchOpeningExceptionValues` (jenis tutup → jam `null`). Audit `create_branch_opening_exception`, `update_branch_opening_exception` (hanya bila berubah), `delete_branch_opening_exception`. |
| `CreateDoctor` | Satu transaksi: akun `users` (sandi sementara, `must_change_password` true), role `doctor`, profil `doctors`, cabang praktik aktif. Audit `create_temporary_account` (`auth`, `method` `admin_doctor`) dan `assign_role` (`access`). |
| `UpdateDoctorBranches` | Menerima himpunan cabang **aktif** yang diinginkan. Melepas = `doctor_branches.is_active=false`; menghubungkan kembali = mengaktifkan baris lama atau membuat baris baru. Pasangan ke cabang nonaktif tidak disentuh. Penolakan melepas lewat `EnsureDoctorBranchCanBeReleased`. Pelaku Admin cabang hanya menyentuh pasangan di cabang aktif yang ia pegang (pasangan dengan cabang lain dipertahankan) dan `branch_ids` dibaca sebagai himpunan cabang yang ia pegang. Audit `update_doctor_branches` (`access`) dengan `before.branch_ids` dan `after.branch_ids`; untuk Admin cabang keduanya dan `scope.branch_ids` (gabungan sebelum dan sesudah, urut) hanya berisi cabang dalam lingkupnya, untuk Superadmin penuh (D-628). Tanpa perubahan: tidak menulis. |
| `UpdateDoctorBranchStatus` | Aktif/nonaktif satu pasangan praktik. Nonaktifkan melewati `EnsureDoctorBranchCanBeReleased`. Nilai sama: tanpa tulis dan tanpa audit. Audit `update_doctor_branch_status` (`access`) dengan `scope.branch_id`. |
| `UpdateDoctorStatus` | Aktif/nonaktif dokter global. Nonaktifkan ditolak bila ada pendaftaran belum selesai (`CheckDoctorHasUnfinishedAppointments`). Audit `update_doctor_status` (`access`). |
| `EnsureDoctorBranchCanBeReleased` | Satu sumber aturan penolakan melepas praktik di satu cabang untuk Superadmin dan Admin cabang: tolak bila ada jadwal rutin aktif dokter itu di cabang tersebut, atau pendaftaran belum selesai di cabang tersebut. |
| `CheckDoctorHasUnfinishedAppointments` | Ada pendaftaran berstatus `PendingApproval`, `Registered`, `Waiting`, `InService`, atau `Late` pada sesi yang `ends_at` belum lewat; `branchId` menyempitkan ke satu cabang. |
| `CreateAssistant` | Membuat akun asisten bersandi sementara (`must_change_password` true) + role `assistant`. Bila `created_for_branch_id` ada (Admin cabang), disimpan di akun dan dicatat: `create_temporary_account` memuat `branch_id`, `assign_role` memuat `scope.branch_id` (D-627, D-628). Audit `create_temporary_account` (`auth`, `method` `admin_assistant`) dan `assign_role` (`access`). |
| `UpdateUserAccess` | Mengatur himpunan role yang dapat diubah (`assistant`, `admin`, `superadmin`) dan cabang Admin; role lain milik akun dipertahankan. Tidak menyentuh izin langsung. Menolak: mencabut role `assistant` dari akun yang masih punya penugasan `active`/`pending_configuration`; mencabut role `superadmin` dari Superadmin aktif terakhir (`EnsureActiveSuperadminRemains`); `admin` tanpa cabang aktif. Bukan Admin → semua kaitan cabang dilepas; Admin → cabang aktif yang dikirim ditambah kaitan lama ke cabang nonaktif (dipertahankan). Audit `update_user_access` (`access`) dengan `before`/`after` role dan (untuk Admin) cabang. Tanpa perubahan: tidak menulis. |
| `UpdateUserAccountStatus` | Aktif/nonaktif akun. Menonaktifkan: tolak bila Superadmin aktif terakhir atau dokter dengan pendaftaran belum selesai; memutar `remember_token` dan mengakhiri sesi login lain (`InvalidateOtherSessions`). Audit `update_account_status` (`access`). Nilai sama: tanpa tulis. |
| `ChangeInactiveUserPhone` | Mengganti nomor HP akun **nonaktif** (status dibaca ulang di bawah kunci), memperbarui `users.phone` dan profil pasien diri sendiri lewat `ChangePhone::writePhone` (milik domain 01), dengan pasien diri sendiri dikunci sebelum akun ([01 data §3](../01-auth-account/data.md#3-transaksi--locking)). Nomor lama bebas dipakai mendaftar. Audit `change_phone` (`auth`, `method` `admin_change`, `reason`); nomor tidak pernah dicatat. |
| `EnsureActiveSuperadminRemains` | Menolak perubahan bila target adalah Superadmin aktif terakhir. |
| `ListUsers`, `ListBranches`, `ListDoctors` | Daftar berpaginasi urut id, dengan pencarian. Admin cabang hanya melihat lingkupnya (lihat §4.2). Dijelaskan di §5. |

### 3.2 `app/Actions/Assistants/`

| Action | Perilaku |
|---|---|
| `CreateAssistantInvite` | `handle(array $attributes, User $actor, ?Doctor $doctor = null)`: tanpa `$doctor` dokter adalah profil pemilik (jalur dokter); dengan `$doctor` Admin cabang membuatnya untuk dokter itu (D-628). Dokter dan pasangan praktik aktif, cabang aktif. Menghasilkan kode 8 karakter (`random_int`), menyimpan hash SHA-256, `expires_at` = sekarang + `valid_days`, `max_uses` dari konfigurasi. Mengembalikan kode asli satu kali. Audit `create_assistant_invite` (`access`). |
| `AcceptAssistantInvite` | Mencari undangan lewat hash, harus `pending`, belum lewat `expires_at`, `used_count` < `max_uses`, dan pasangan praktik/dokter/cabang aktif; selain itu satu pesan "kode tidak dapat digunakan". Penugasan yang sudah `active`/`pending_configuration` untuk pasangan yang sama ditolak. Penugasan `revoked` dihidupkan lagi pada baris yang sama (`pending_configuration`). Undangan menjadi `accepted`, `used_count` bertambah. Audit `accept_assistant_invite` (`access`). |
| `RevokeAssistantInvite` | Hanya undangan yang masih dapat dicabut (`pending`, belum kedaluwarsa, belum terpakai) → `revoked`. Audit `revoke_assistant_invite` (`access`). |
| `RevokeAssignment` | Penugasan → `revoked`, `revoked_at`; cabut ulang ditolak (galat pada kunci `assignment`). Mencabut semua delegasi edit medis `Active` pada pasangan dokter+asisten+cabang yang sama (termasuk yang kedaluwarsa) dalam transaksi yang sama. Audit `revoke_assignment` dan satu `revoke_medical_edit_delegation` per delegasi (`access`). Aturan delegasi milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md). |
| `CompleteAssignmentOnboarding` | Dalam satu transaksi: memeriksa otorisasi (dua kali, sebelum dan sesudah kunci), penugasan harus `pending_configuration`, menyimpan semua baris jadwal praktik (`SavePracticeSchedule`, milik domain 03), menolak baris yang durasinya melebihi jam praktiknya atau bentrok dengan sesi lain dokter itu (`SavePracticeSchedule::durationMessage` dan `EnsureNoOverlappingDoctorSession`, milik domain 03), memastikan ada ≥ 1 jadwal aktif untuk pasangan itu, menyimpan toleransi dokter dengan batas yang dihitung dari jadwal yang baru tersimpan (`UpdateDoctorLateTolerance::applyLocked`, milik domain 03), lalu penugasan → `active` dan `configured_at`. Audit tertulis berurutan `schedules`, `doctor-settings`, lalu `access` (`complete_assignment_onboarding`). Gagal di langkah mana pun membatalkan seluruhnya. |

Action delegasi edit medis (`GrantMedicalEditDelegation`, `RevokeMedicalEditDelegation`, `RequestMedicalEditDelegation`, `ApproveMedicalEditDelegationRequest`, `RejectMedicalEditDelegationRequest`) berada di folder yang sama tetapi milik [../06-clinical-records/backend.md](../06-clinical-records/backend.md).

## 4. Policy & otorisasi

Aturan umum otorisasi berlapis (peran → izin → lingkup → kepemilikan) dan penolakan 403/404 ada di [../../04-security-privacy.md](../../04-security-privacy.md). Di domain ini: tanpa izin atau peran = 403; objek di luar lingkup Admin cabang atau dokter = 404 (`Response::denyAsNotFound`).

### 4.1 Gerbang terpusat

- **Admin tanpa cabang:** `Gate::before` (`AppServiceProvider::configureAdminWithoutBranchGate`) mengembalikan `false` untuk akun yang `isAdminWithoutBranch()` (role `admin`, bukan Superadmin/dokter/asisten, tanpa baris `admin_branches`). Didaftarkan di `register()` agar berjalan sebelum `before` milik Spatie. Tidak pernah mengembalikan `true`. Props bersama memberi daftar izin kosong untuk akun ini.
- **Halaman WhatsApp:** ability `view-whatsapp`, `manage-whatsapp-main`, dan `manage-whatsapp-branch` didaftarkan lewat `Gate::define` di `AppServiceProvider::boot()` (`:58-60`) dan dijawab `WhatsappConnectionPolicy` (`view`, `manageMain`, `manageBranch`; tanpa model karena halaman tidak punya model, kecuali cabang pada ability terakhir). `manageBranch` meniru `SystemSettingPolicy::updateSessionQuota`: Superadmin semua cabang; Admin cabang (role `admin` dan izin `branches.manage`) hanya cabang yang ia pegang, cabang lain 404 [D-583, D-880]. Tabel hak dan keputusan: [../12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §4.
- **Admin cabang:** `User::isBranchScopedAdmin()` = role `admin` dan bukan `superadmin`. Lingkupnya dibaca dari `admin_branches` (`administersBranch`).
- **Operasi praktik:** `User::canOperatePractice(doctor, branch)`: Superadmin selalu; selain itu praktik harus aktif dan pelaku adalah dokter pemilik, Admin pemegang cabang itu, atau asisten dengan penugasan `active` untuk pasangan dokter+cabang itu. Praktik aktif berarti pasangan, dokter, dan cabang aktif, diperiksa lewat satu query `DoctorBranch` dan sama dengan scope `DoctorBranch::scopeOperableBy`; dokter nonaktif menutup praktiknya, kecuali bagi Superadmin.
- **Dokter murni:** `User::isClinicalOnlyDoctor()` = role `doctor` tanpa `assistant`, `admin`, `superadmin` (tidak walk-in dan tidak mengubah jadwal janji). Aturan walk-in dan ubah jadwal milik [../04-booking/spec.md](../04-booking/spec.md).
- **Kalender asisten:** `User::usesAssistantCalendar()` = role `assistant` tanpa `doctor`, `admin`, `superadmin`.

### 4.2 `BranchPolicy`

| Metode | Aturan sekarang |
|---|---|
| `viewAny` | role `superadmin` atau `admin` dan izin `branches.manage`; selain itu 403 |
| `create` | role `superadmin` dan izin `branches.manage` (Admin cabang tidak) |
| `update` | `viewAny` terpenuhi; Superadmin → semua cabang; Admin cabang → hanya cabang yang dipegangnya, selain itu 404; role lain 403 |
| `manageOpeningHours(branch)` | aturan yang sama dengan `update` (memanggilnya); dipakai kelima route jam buka dan flag `can_manage_opening_hours` |

### 4.3 `DoctorPolicy`

| Metode | Aturan sekarang |
|---|---|
| `viewAny` | role `superadmin` atau `admin` dan izin `branches.manage` |
| `create` | (role `superadmin` atau Admin cabang) dan izin `branches.manage` (D-628) |
| `updateBranches(doctor)` | Superadmin → boleh; Admin cabang → hanya dokter yang punya pasangan (aktif atau nonaktif) di cabang yang ia pegang, selain itu 404; role lain 403 (D-628) |
| `updateStatus` | role `superadmin` dan izin `branches.manage` |
| `updatePractice(doctor, branch)` | `viewAny`; pasangan dokter–cabang harus ada (404 bila tidak); Superadmin → semua cabang; Admin cabang → hanya cabangnya, selain itu 404 |
| `updateLateTolerance` | milik domain 03 (lihat [../03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md)) |

### 4.4 `UserPolicy`

| Metode | Aturan sekarang |
|---|---|
| `viewAny` | role `superadmin` atau `admin` dan izin `users.manage` |
| `create` | (role `superadmin` atau Admin cabang) dan izin `users.manage` (D-627) |
| `resetPassword`, `updateStatus` | pelaku bukan Admin cabang (hanya Superadmin yang lolos `viewAny`) → aturan sasaran bersama `canManage`; Admin cabang → `viewAny` dan sasaran dalam lingkup (`inBranchScope`), selain itu 404 |
| `updateAccess` | pelaku ber-role `superadmin` dan lolos `canManage` |
| `changePhone` | pelaku ber-role `superadmin`, lolos `canManage`, dan sasaran berstatus `inactive` |
| `canManage` (privat) | `viewAny`; bukan akun sendiri; sasaran Superadmin hanya oleh Superadmin lain terhadap Superadmin yang **bukan utama** (Superadmin utama tidak disentuh siapa pun) |
| `inBranchScope` (privat) | sasaran bukan akun sendiri, bukan `admin`/`superadmin`, dan (dokter dengan pasangan **aktif** di cabang Admin) atau (asisten dengan penugasan `active` di cabang Admin) atau (asisten tanpa satu pun baris penugasan, status apa pun, yang `created_for_branch_id`-nya cabang Admin; D-627). Dipakai juga `ListUsers` |

### 4.5 `DoctorAssistantInvitePolicy` dan `DoctorAssistantAssignmentPolicy`

| Metode | Aturan |
|---|---|
| `Invite::viewAny` | role `doctor`, izin `assistants.manage`, punya profil dokter |
| `Invite::create` | `viewAny` dan dokter aktif |
| `Invite::accept` | role `assistant` |
| `Invite::viewAnyForDoctor` | Superadmin → semua; bukan `admin` → 403; Admin → hanya bila dokter berpraktik di salah satu cabangnya, selain itu 404 |
| `Invite::createForDoctor(doctor)` | bukan Admin cabang → 403 (Superadmin tidak punya jalur membuat undangan); Admin → dokter harus berpraktik (pasangan) di salah satu cabang yang ia pegang, selain itu 404; dokter nonaktif 403 (D-628) |
| `Invite::revoke` | Superadmin → boleh; dokter pemilik undangan → boleh; Admin pemegang cabang undangan → boleh (juga akun ganda Admin+dokter, lingkupnya sebagai Admin); Admin atau dokter yang bukan pemilik/pemegang cabang → 404; selain itu 403 |
| `Assignment::viewOnboarding` | role `assistant` dan izin `schedules.manage` (403 bila tidak); penugasan milik akun itu dan praktik (pasangan, dokter, cabang) aktif, selain itu 404 |
| `Assignment::revoke` | role `doctor`, izin `assistants.manage`, punya profil dokter (403 bila tidak); penugasan milik dokter itu, selain itu 404 |

Membuat undangan: dokter pemilik (`create`) dan Admin cabang untuk dokter berpraktik di cabangnya (`createForDoctor`); Superadmin tidak membuat undangan, hanya mencabutnya ([spec-aturan-operasional.md §4.9](spec-aturan-operasional.md#49-undangan-asisten)).

### 4.6 Gerbang onboarding asisten

`EnsureAssignmentOnboardingIsComplete` (grup `web`): berlaku untuk akun ber-role `assistant` yang **bukan** dokter atau Superadmin. Rute yang tetap dapat diakses: `staff.onboarding.index|show|complete`, `staff.assistant-invites.accept`, `temporary-password.edit|update`, `consent.edit|store`, `logout`. Aturan:

1. Ada penugasan `pending_configuration` → akun diarahkan ke `staff.onboarding.show` untuk penugasan itu.
2. Tidak ada penugasan `pending_configuration` tetapi ada penugasan `active` → lolos.
3. Tidak ada penugasan sama sekali (atau semuanya `revoked`) → diarahkan ke `staff.onboarding.index` (form kode undangan).
4. Permintaan selain GET/HEAD yang tertahan gerbang ini ditolak 403.
5. Flash Inertia diteruskan ke tujuan pengalihan.
6. Gerbang membaca penugasan asisten dengan **satu query** (`status` Perlu Konfigurasi atau Aktif; Perlu Konfigurasi didahulukan, id terkecil lebih dulu; `app/Http/Middleware/EnsureAssignmentOnboardingIsComplete.php`), agar anggaran query halaman kalender asisten tetap muat ([D-695](spec.md#7-keputusan--alasan)). Perilaku butir 1–5 tidak berubah; test: `tests/Feature/Assistants/OnboardingGateQueryTest.php`.

### 4.7 Halaman pertama (`/dashboard`)

`Staff\DashboardController@entry` memilih secara berurutan: akun yang dapat melihat dashboard petugas → `staff.dashboard`; akun yang dapat mendaftar sebagai pasien → Beranda pasien (milik [../04-booking/backend.md](../04-booking/backend.md)); selain itu halaman keterangan `dashboard` dengan `reason`:

| `reason` | Kondisi (diperiksa berurutan) |
|---|---|
| `no_branch` | `isAdminWithoutBranch()` |
| `no_role` | akun tidak punya role |
| `no_access` | selain itu (berperan tetapi tanpa izin halaman) |

### 4.8 Aturan yang diputuskan dan keadaan kodenya

Gerbang role Superadmin yang berlaku: `BranchPolicy::create`, `DoctorPolicy::updateStatus`, `UserPolicy::updateAccess/changePhone`, `SystemSettingPolicy`, `ToothConditionPolicy`, `ConsentTextPolicy`, `TreatmentPolicy::manageAll` ([bank tindakan](../06-clinical-records/backend.md#94-policy-treatmentpolicy)), dan route `admin.whatsapp.main.*` (ability `manage-whatsapp-main`, §4.1) mensyaratkan role `superadmin` **dan** izinnya; Superadmin yang izinnya dicabut tetap ditolak 403 (D-577, D-578). Hak WhatsApp Admin cabang (cabangnya saja) diatur D-880. `viewAny` Policy cabang, dokter, dan pengguna hanya untuk Superadmin atau Admin cabang yang memegang izinnya; `AuditLogViewerScope::for` memberi lingkup `all` hanya kepada Superadmin dan `IndexAuditLogRequest` menolak (403) lewat ability `view-audit-log` (`AuditLogPolicy`, D-584) akun yang tidak berrole `superadmin`, `admin`, `doctor`, atau `assistant`. Izin langsung dilepas satu kali oleh migration `2026_12_13_120000_release_all_direct_permissions_from_accounts` (D-579).

Hak Admin cabang untuk membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu dan status cabangnya, dan mengundang asisten, hanya untuk cabangnya, sudah diterapkan ([spec.md §4.3](spec.md#43-admin-cabang), D-627, D-628). Satu aturan lain belum diikuti aplikasi: penerimaan undangan lintas cabang; hak Admin cabang untuk WhatsApp sudah berlaku. Keadaan aplikasi per aturan:

| Aturan | Keadaan di aplikasi |
|---|---|
| Hak Admin cabang atas cabangnya ([spec.md §4.3](spec.md#43-admin-cabang)) | Sudah berlaku (D-627, D-628): `BranchPolicy::create` tetap hanya Superadmin; `DoctorPolicy::create` dan `updateBranches`, `UserPolicy::create`, `UpdateBranch` (semua isian), dan `DoctorAssistantInvitePolicy::createForDoctor` membuka hak bagi Admin cabang untuk cabangnya; `DoctorPolicy::updateStatus`, `UserPolicy::updateAccess`, dan `UserPolicy::changePhone` tetap hanya Superadmin. |
| Hak Admin cabang untuk WhatsApp cabangnya | Sudah berlaku (D-880): halaman `admin.whatsapp.show` dan rute `admin.whatsapp.branches.*` terbuka bagi Admin cabang untuk cabangnya (cabang lain 404); rute `admin.whatsapp.main.*` hanya Superadmin (403 bagi Admin cabang); lewat ability `view-whatsapp`, `manage-whatsapp-branch` dan `manage-whatsapp-main` (§4.1). |
| Batas kuota per cabang | Ada: batas maksimal cabang pada empat FormRequest staf ([../03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md) §2) dan layar kuota di Pengaturan sistem ([../11-admin-settings/backend.md](../11-admin-settings/backend.md)); Admin cabang cabangnya sendiri (D-623, D-625). |
| `AcceptAssistantInvite::handle` (`app/Actions/Assistants/AcceptAssistantInvite.php:17–36`) | Tidak memeriksa penugasan atau sesi asisten di cabang lain dan tidak menolak karenanya. Peringatan bentrok lintas cabang disusun controller sesudah Action selesai (`AssistantClashWarning::forAcceptedInvite`, D-650; [spec-aturan-operasional.md §4.10](spec-aturan-operasional.md#410-penugasan-asisten-dan-onboarding)); `CompleteAssignmentOnboarding` menyimpan jadwal lewat `SavePracticeSchedule` milik domain 03 dan mengembalikan jadwal tersimpan lewat relasi `savedSchedules` untuk `forOnboarding`. |
| Jam buka cabang | Pengaturan jam buka mingguan dan pengecualian sudah ada (§1.4); penolakan jadwal dan sesi di luar jam buka serta pembatalan sesi kosong saat jam menyempit atau diisi pertama kali sudah berjalan di domain 03, dan kartu "perlu ditangani" untuk sesi berpasien yang terkena sudah ada ([../04-booking/ui.md](../04-booking/ui.md#27-dashboard-petugas-staffdashboard) butir 1a; aturan: [spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang)). |

Aturan yang belum diikuti aplikasi di tabel (penerimaan undangan lintas cabang) menjadi pekerjaan kode terpisah yang tercatat di [09-open-items](../../09-open-items.md); baris lain di tabel sudah berlaku.

## 5. Resource & props Inertia

| Halaman (komponen) | Props | Catatan |
|---|---|---|
| `admin/branches` | `branches` (paginator `BranchResource`: `id`, `name`, `address`, `contact_phone`, `timezone`, `is_active`, `can_manage_opening_hours`), `filters.q`, `can_manage_all` | `can_manage_all` = bukan Admin cabang; hanya mengatur tombol "Tambah cabang" (zona waktu dan status di sheet ubah tampil untuk Admin cabang juga, D-628) |
| `admin/doctors` | `doctors` (paginator), `filters.q`, `branches` (`BranchOptionResource`: `id`, `name`; urut `id` naik; Superadmin: semua cabang aktif, Admin cabang: cabang aktif yang ia pegang), `can_manage_all` (= Superadmin; mengatur menu status dokter global), `can_create` (Policy `create`; tombol "Tambah dokter"), `can_invite` (true bagi Admin cabang; tombol "Buat undangan" di sheet undangan), `invite_settings` (`valid_days_default`, `valid_days_min`, `valid_days_max`, untuk dialog undangan) | Superadmin: `DoctorResource` (`id`, `name`, `display_name`, `branches` aktif, `late_after_minutes`, `assistants_count` unik lintas cabang, `is_active`). Admin cabang: `BranchAdminDoctorResource` (`branches` = pasangan di cabangnya dengan `practice_active`, `assistants_count` hanya di cabangnya, tanpa cabang lain) |
| `admin/users` | `users` (paginator `AdminUserResource`), `filters` (`q`, `role`), `can_manage_all`, `role_options` (`name`, `label`, `assignable`), `branch_options` (hanya Superadmin, urut `id` naik), `can_create` (Policy `create`; tombol "Tambah pengguna"), `assistant_branch_options` (`id`, `name` cabang aktif yang dipegang Admin untuk isian "Cabang"; array kosong untuk Superadmin); tanpa `permission_options` | `AdminUserResource`: `id`, `name`, `phone`, `roles` (`name`, `label`; urut `name`), `branches` (hanya akun Admin: `id`, `name`), `account_status`, `account_status_label`, `last_login_at`, `can_update_access`, `can_update_status`, `can_reset_password`, `can_change_phone` (semua dihitung Policy di server). Opsi role untuk Admin cabang dibatasi `doctor` dan `assistant` |
| `staff/assistants/index` | `assistants` (paginator `StaffAssistantResource`: `id`, `name`, `branch_id`, `branch_name`, `branch_timezone`, `status`, `status_label`, `created_at`), `invites` (paginator `AssistantInviteResource`: `id`, `masked_code` `********`, cabang, `status` efektif, `status_label`, `expires_at`, `can_revoke`), `filters.q`, `branches` (pasangan aktif dokter, urut `id` cabang), `inviteSettings` (`valid_days_default`, `valid_days_min`, `valid_days_max`) | Hanya penugasan/undangan milik dokter yang masuk |
| `staff/onboarding/show` | `onboarding` (`assignment`, `doctor` [`id`, `display_name`, `late_after_minutes`], `branch` [`id`, `name`, `timezone`], `practice_schedules` (urut `id`), `steps`), `branchQuotas` (`[{branch_id, initial_capacity, max_capacity}]` untuk cabang penugasan; kosong tanpa penugasan) | `AssignmentOnboardingResource`; tanpa penugasan semua isian null dan form kode undangan tampil |
| `dashboard` (keterangan) | `reason`, `title`, `message` | Teks dari `lang/id/dashboard.php` (§7) |
| JSON `admin/doctors/{doctor}/assistant-invites` | `invites` (`AssistantInviteListResource`: `id`, cabang, `status` selalu `pending`, `expires_at`, `can_revoke` true) | Hanya undangan yang masih dapat dicabut, urut `id` naik; Admin hanya cabangnya; `Cache-Control: no-store` |
| JSON `admin/branches/{branch}/opening-hours` | `timezone` (zona cabang), `configured` (ada minimal satu baris jam mingguan), `days` (selalu tujuh isian urut Senin–Minggu: `day_of_week` 1–7, `is_open`, `opens_at`, `closes_at` `HH:MM` jam lokal cabang atau `null` bila tutup), `exceptions` (urut `date` naik: `id`, `date` `Y-m-d`, `is_closed`, `opens_at`, `closes_at`, `reason`, `is_past` menurut tanggal lokal cabang) | `BranchOpeningHoursResource` dan `BranchOpeningExceptionResource`; tanpa `created_by_user_id`; `Cache-Control: no-store` |
| JSON `staff.assistant-invites.store` | `code`, `toast` | Kode tampil satu kali, tanpa cache |

Props bersama (`HandleInertiaRequests`): `auth.user` memakai `UserResource` (`id`, `name`, `phone`, `must_change_password`, `account_status`, `roles`, `permissions` hanya dari role (`getPermissionsViaRoles`), `can_walk_in`, waktu); izin kosong untuk Admin tanpa cabang; `name` (nama aplikasi), `clinicTimezone`. Props bersama lain (notifikasi, jumlah pending) dimiliki domain 09/04/06.

Daftar memakai paginator `Resource` (`data`, `meta`, `links`), 10 baris bawaan, `withQueryString`. Pencarian: pengguna cocok ke nomor HP ternormalisasi bila kata kunci hanya angka/pemisah nomor, selain itu ke nama; cabang ke nama dan alamat; dokter ke `display_name` dan nama akun; asisten ke nama asisten dan nama cabang; undangan ke nama cabang.

## 6. Job/Command/Notification/Scheduler

| Komponen | Isi |
|---|---|
| `php artisan app:create-superadmin` | Interaktif: nama lengkap, nomor HP, password + konfirmasi (disembunyikan). Validasi: nama wajib maks 150; nomor dinormalisasi dan unik; password mengikuti aturan sandi aplikasi. Dalam satu transaksi membuat akun `active` dengan `must_change_password` true, role `superadmin`, dan menandai Superadmin utama bila belum ada akun bertanda (dikunci). Keluaran: "Akun Superadmin berhasil dibuat." Cara resmi membuat Superadmin pertama saat instalasi; seeder tidak membuatnya. Langkah instalasi: [../../07-environments.md](../../07-environments.md). |
| `RoleAndPermissionSeeder`, `ClinicSeeder`, `DemoDataSeeder` | Lihat [data.md §5](data.md#5-seederfactory-terkait). |
| Job, Notification, Scheduler | Tidak ada milik domain ini. |

## 7. Kode galat & pesan

Pesan validasi dan galat berasal dari `lang/id/`. Galat bisnis dilempar sebagai `ValidationException` pada kunci field (status 422).

| Kunci field | Pesan | Sumber |
|---|---|---|
| `roles` | "Role Dokter dan Pasien tidak dapat diubah dari halaman ini." | `users.roles_locked` |
| `roles` | "Asisten ini masih memiliki penugasan aktif. Minta dokter mencabutnya lebih dulu." | `users.assistant_has_assignments` |
| `roles`, `account_status` | "Tidak dapat dilakukan karena ini Superadmin aktif terakhir." | `users.last_superadmin` |
| `roles` | "Admin tidak dapat digabung dengan Superadmin." | `users.admin_superadmin_conflict` |
| `account_status`, `is_active` | "Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu." | `users.doctor_has_open_appointments`, `doctors.has_open_appointments` |
| `branch_ids` | "Pilih minimal satu cabang untuk Admin." | `users.admin_branch_required` |
| `branch_ids` | "Cabang hanya berlaku untuk role Admin." | `users.branch_only_admin` |
| `phone` | "Nomor baru sama dengan nomor sekarang." | `users.phone_unchanged` |
| `account_status` | "Nomor HP hanya dapat diganti untuk akun yang nonaktif." | `users.phone_requires_inactive` |
| `timezone` | "Pilih zona waktu WIB, WITA, atau WIT." | `branches.timezone_unsupported` (zona valid di luar `Asia/Jakarta`, `Asia/Makassar`, `Asia/Jayapura`) |
| `timezone` | "Zona waktu tidak dapat diganti karena cabang ini masih punya sesi yang belum berakhir." | `branches.timezone_locked` (cabang punya sesi dengan `ends_at` belum lewat, status apa pun) |
| `days.N.closes_at`, `closes_at` | "Jam tutup harus setelah jam buka." | `branches.closes_after_opens` |
| `date` | "Tanggal pengecualian tidak boleh sebelum hari ini." | `branches.opening_exception_date_past` |
| `date` | "Pengecualian yang tanggalnya sudah lewat tidak dapat diubah atau dihapus." | `branches.opening_exception_past` (ubah dan hapus tanggal yang sudah lewat) |
| `opens_at` | "Jam buka lebih lama harus mencakup jam buka mingguan hari itu dan lebih panjang darinya." | `branches.opening_exception_must_extend` |
| `date` | "Tanggal sudah dipakai." | `validation.unique` (pengecualian ganda pada satu tanggal) |
| `branch_ids`, `is_active` | "Cabang :branch masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu." | `doctors.branch_has_active_schedule` |
| `branch_ids`, `is_active` | "Cabang :branch masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu." | `doctors.branch_has_open_appointments` |
| `code` | "Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter." | `assistants.invalid_code` (kode salah, kedaluwarsa, dicabut, terpakai, atau praktik tidak aktif) |
| `code` | "Anda sudah bergabung dengan praktik ini." | `assistants.existing_assignment` |
| `branch_id` | "Cabang praktik tidak tersedia. Silakan pilih cabang lain." | `assistants.unavailable_branch` (jalur dokter; juga undangan oleh Admin cabang untuk cabang di luar lingkupnya atau tempat dokter tidak berpraktik aktif, D-628) |
| `branch_ids`, `branch_id`, `created_for_branch_id` | "Cabang yang dipilih tidak valid." | `validation.exists` (Admin cabang mengirim id cabang di luar lingkupnya: tambah dokter, cabang praktik, tambah asisten; D-627, D-628) |
| `invite` | "Undangan ini tidak dapat dicabut." | `assistants.unavailable_invite` |
| `assignment` | "Penugasan asisten ini sudah dicabut." | `assistants.assignment_already_revoked` |
| `assignment` | "Penugasan asisten ini tidak menunggu konfigurasi." | `assistants.assignment_not_pending` |
| `practice_schedules` | "Tambahkan atau aktifkan minimal satu jadwal praktik untuk dokter di cabang ini." | `assistants.active_schedule_required` |
| (throttle) | "Terlalu banyak percobaan. Coba lagi dalam :seconds detik." | `assistants.accept_throttle`; 5 percobaan per menit per akun |

Toast sukses: `users.created` ("Pengguna :name berhasil ditambahkan."), `users.access_updated` ("Role dan izin :name berhasil disimpan."), `users.deactivated` ("Akun :name dinonaktifkan."), `users.reactivated` ("Akun :name diaktifkan kembali."), `users.phone_changed` ("Nomor HP :name berhasil diganti."), `branches.created` ("Cabang :name berhasil ditambahkan."), `branches.updated` ("Cabang :name berhasil diperbarui."), `branches.opening_hours_saved` ("Jam buka :name berhasil disimpan."), `branches.opening_exception_created` ("Pengecualian jam buka :date disimpan."), `branches.opening_exception_updated` ("Pengecualian jam buka :date diperbarui."), `branches.opening_exception_deleted` ("Pengecualian jam buka :date dihapus.") (`:date` = tanggal ringkas, mis. "25 Des 2026"), `doctors.created` ("Dokter :name berhasil ditambahkan."), `doctors.branches_updated` ("Cabang praktik :name berhasil disimpan."), `doctors.status_deactivated` ("Dokter :name dinonaktifkan."), `doctors.status_activated` ("Dokter :name diaktifkan kembali."), `doctors.practice_deactivated` ("Praktik :name di :branch dinonaktifkan."), `doctors.practice_activated` ("Praktik :name di :branch diaktifkan kembali."), `assistants.created` ("Undangan asisten berhasil dibuat."), `assistants.accepted` ("Undangan berhasil diterima. Silakan selesaikan konfigurasi praktik."), `assistants.revoked` ("Undangan asisten berhasil dicabut."), `assistants.assignment_revoked` ("Penugasan asisten berhasil dicabut."), `assistants.onboarding_completed` ("Onboarding berhasil diselesaikan.").

Halaman keterangan (`lang/id/dashboard.php`): `no_branch` = judul "Belum ada cabang", pesan "Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin."; `no_role` = "Belum ada peran", "Akun Anda belum memiliki peran. Hubungi Superadmin."; `no_access` = "Belum ada akses", "Akun Anda belum memiliki akses ke halaman ini. Hubungi Superadmin.".

Status HTTP: tanpa izin/peran 403; di luar lingkup 404; validasi 422; kode undangan dan kode reset dikembalikan 201 dengan `Cache-Control: no-store`. Aturan umum 403/404: [../../04-security-privacy.md](../../04-security-privacy.md). Pesan label atribut validasi (mis. "nama cabang", "cabang", "masa berlaku", "role", "izin") ada di `lang/id/validation.php`.

## 8. Path kode

| Hal | Path |
|---|---|
| Route | `routes/admin.php`, `routes/staff.php` |
| Controller | `app/Http/Controllers/Admin/{BranchController, DoctorController, UserController, UserPasswordResetController, DoctorAssistantInviteController, BranchOpeningHoursController, BranchOpeningExceptionController}.php`, `app/Http/Controllers/Staff/{AssistantInviteController, AssistantAssignmentController, AssignmentOnboardingController, DashboardController}.php` |
| FormRequest | `app/Http/Requests/Admin/`, `app/Http/Requests/Staff/` (nama di §2) |
| Action | `app/Actions/Admin/`, `app/Actions/Assistants/` |
| Policy | `app/Policies/{BranchPolicy, DoctorPolicy, UserPolicy, DoctorAssistantInvitePolicy, DoctorAssistantAssignmentPolicy, WhatsappConnectionPolicy}.php` |
| Gerbang | `app/Providers/AppServiceProvider.php` (`configureAdminWithoutBranchGate`; `Gate::define` di `boot()`), `app/Http/Middleware/EnsureAssignmentOnboardingIsComplete.php` |
| Model | `app/Models/{User, Clinic, Branch, Doctor, DoctorBranch, DoctorAssistantInvite, DoctorAssistantAssignment, BranchOpeningHour, BranchOpeningException}.php` (relasi: `User::doctor`, `adminBranches`, `assistantAssignments`; `Doctor::branches`, `activeBranches`; `Branch::admins`, `doctors`; scope `DoctorBranch::operableBy`) |
| Enum | `app/Enums/{InviteStatus, AssignmentStatus, IsoWeekday, BranchOpeningState}.php` (`AccountStatus` milik 01) |
| Resource | `app/Http/Resources/{AdminUserResource, AdminAccessOptionResource, BranchResource, BranchOpeningHoursResource, BranchOpeningExceptionResource, BranchOptionResource, BranchAdminDoctorResource, DoctorResource, StaffAssistantResource, AssistantInviteResource, AssistantInviteListResource, AssignmentOnboardingResource, UserResource}.php` |
| Pembaca jam buka | `app/Support/{BranchOpeningHours, BranchOpening}.php`, cast `app/Casts/HourMinute.php` |
| Command | `app/Console/Commands/CreateSuperadminCommand.php` |
| Konfigurasi | `config/clinic.php` (`pilot_branch_name`, `invite_valid_days_default|min|max`, `invite_max_uses`, `assistant_invite_accepts_per_minute`), limiter `assistant-invite-accept` di `app/Providers/FortifyServiceProvider.php` |
| Bahasa | `lang/id/{users, branches, doctors, assistants, dashboard}.php` |
| Seeder | `database/seeders/{RoleAndPermissionSeeder, ClinicSeeder, DemoDataSeeder, DatabaseSeeder}.php` |
