# M1 — Akun, registrasi, login, persetujuan (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M1 (PRD tahap C). Requirement milestone: AUTH-01..07, AUTH-13, AUTH-15..18, OPS-09 (bagian model), ACCESS-01, ACCESS-02. Aturan umum dan format: [`README.md`](README.md).

Catatan milestone:

- Kolom `email` **tidak** dihapus di T1.2; penghapusannya dipindah ke T1.6 bersama login nomor HP [D-29], agar email tetap tersedia untuk autentikasi kit. Di T1.2 kolom itu dibuat **nullable** (bila di kit NOT NULL), supaya registrasi HP di T1.5 tanpa email tidak gagal [D-34].
- Pengecualian user D-51: `users.phone` langsung NOT NULL dan unique tanpa default sementara. Test registrasi kit `new users can register` (dan test lain yang gagal hanya karena `phone` wajib) dibiarkan merah dari T1.2 sampai MT-T1.5-01; jangan skip, mengubah harapannya, atau menyentuh `CreateNewUser` di T1.2. Semua test lain wajib hijau.
- `User::ownsPatient` dibuat di T1.9 [D-29] (MT-T1.9-01).
- Bukti "superadmin login" T1.3 dicek di T1.6 [D-29] (MT-T1.6-01).

---

### MT-T1.1-01 — Enum `AppointmentStatus`: label, kuota, transisi

- **Tiket induk:** T1.1
- **Requirement / TC:** QUEUE-04; PRD §7.3, §11.5; DL-30
- **Baca dulu:** [`11-glossary.md`](../11-glossary.md) §5.1, §9; [`03-system-design.md`](../03-system-design.md) §5.3 (diagram transisi); [`06-code-style.md`](../06-code-style.md) B8
- **Pekerjaan:**
  1. Tulis test unit enum: label tiap nilai, `consumesCapacity()`, `capacityConsumingValues()`, `allowedTransitions()`, `ensureCanTransitionTo()` melempar `ValidationException` untuk transisi ilegal.
  2. Buat `app/Enums/AppointmentStatus.php` dengan 9 nilai, label, aturan kuota (glossary §5.1), dan transisi persis diagram `03-system-design.md` §5.3.
- **File boleh diubah/dibuat:** `app/Enums/AppointmentStatus.php`, `tests/Unit/...`
- **Bergantung pada:** MT-T0.9-08
- **Bukti selesai:** test sempat merah lalu hijau; test unit enum lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.1-02 — Enum lain dari glossary §5.2–§7

- **Tiket induk:** T1.1
- **Requirement / TC:** DL-04
- **Baca dulu:** [`11-glossary.md`](../11-glossary.md) §5.2, §5.3, §5.4, §6.1, §7
- **Pekerjaan:**
  1. Tulis test unit untuk label dan method khusus tiap enum (mis. `MedicalRecordField::isVisibleToPatientByDefault()` — default di glossary §7).
  2. Buat enum: `AppointmentSource`, `SessionState`, `AccountStatus`, `Gender`, `FamilyRelationship`, `InviteStatus`, `AssignmentStatus`, `DelegationStatus`, `ChangeRequestStatus`, `FollowUpStatus`, `OtpStatus`, `WhatsappDeliveryState` (label D-20), `WhatsappConnectionState` (label D-36), `AppointmentEventType`, `ConsentType`, `ToothSurface`, `MedicalRecordField`.
  3. Enum `SystemSettingKey` (schema §4.12) dibuat bila dibutuhkan T1.2/T1.3; nilainya hanya `default_session_capacity`.
- **File boleh diubah/dibuat:** `app/Enums/*.php`, `tests/Unit/...`
- **Bergantung pada:** MT-T1.1-01
- **Bukti selesai:** test sempat merah lalu hijau; test unit enum lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.1-03 — `App\Support\PhoneNumber` (normalisasi nomor HP)

- **Tiket induk:** T1.1
- **Requirement / TC:** AUTH-03; TC-07 (bagian unit); DL-14
- **Baca dulu:** [`07-security.md`](../07-security.md) §2 (baris Normalisasi HP); [`11-glossary.md`](../11-glossary.md) §8; [`08-testing.md`](../08-testing.md) §4 baris TC-07
- **Pekerjaan:**
  1. Tulis `tests/Unit/Support/PhoneNumberTest.php` (dataset variasi: spasi, `-`, `(`, `)`, `+62…`, `0…`, `8…`, nomor tidak valid).
  2. Buat `App\Support\PhoneNumber::normalize`: hasil harus `^62\d{8,13}$`.
- **File boleh diubah/dibuat:** `app/Support/PhoneNumber.php`, `tests/Unit/Support/PhoneNumberTest.php`
- **Bergantung pada:** MT-T1.1-02
- **Bukti selesai:** test sempat merah lalu hijau; `PhoneNumberTest` lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.1-04 — `App\Support\ClinicClock` dan `App\Support\FdiTooth`

- **Tiket induk:** T1.1
- **Requirement / TC:** PRD §9.3; ODONTO-01; TC-48 (bagian unit)
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (paragraf `ClinicClock`); [`11-glossary.md`](../11-glossary.md) §5.3 (berjalan/selesai), §6.3; [`06-code-style.md`](../06-code-style.md) B13
- **Pekerjaan:**
  1. Tulis `tests/Unit/Support/ClinicClockTest.php` (konversi UTC ↔ zona cabang, sesi berjalan = `starts_at ≤ now < ends_at`, selesai = `now ≥ ends_at`; waktu dibekukan dengan `travelTo`).
  2. Tulis `tests/Unit/Support/FdiToothTest.php` (32 nomor permanen, 20 nomor susu, `isValid`).
  3. Buat `ClinicClock` dan `FdiTooth` (`permanentNumbers()`, `primaryNumbers()`, `isValid(int $number)`).
- **File boleh diubah/dibuat:** `app/Support/ClinicClock.php`, `app/Support/FdiTooth.php`, test unit terkait
- **Bergantung pada:** MT-T1.1-03
- **Bukti selesai:** test sempat merah lalu hijau; `ClinicClockTest` dan `FdiToothTest` lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.2-01 — Migration `users` (ubah), `clinics`, `branches` + model & factory

- **Tiket induk:** T1.2
- **Requirement / TC:** SCHED-01; DL-20, DL-27; D-29, D-34
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §1, §3.1–§3.3; [`04-erd.md`](../04-erd.md) §1; [`06-code-style.md`](../06-code-style.md) B7, B10; [`08-testing.md`](../08-testing.md) §2.3
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Ubah tabel `users` sesuai schema §3.1 (tambah `phone` unique, `must_change_password`, `account_status`, `last_login_at`) melalui migration baru, tanpa mengedit migration kit [D-51]. Kolom `email` **belum** dihapus — dikerjakan di MT-T1.6-01 [D-29]. Hasil VERIFIKASI (7 Nov 2026): migration kit `0001_01_01_000000_create_users_table.php` memuat `string('email')->unique()` **NOT NULL**; migration baru `2026_11_07_151910_update_users_table.php` membuatnya **nullable** agar registrasi HP di T1.5 tanpa email tidak gagal [D-34].
  3. Buat migration `clinics` dan `branches` (§3.2–§3.3), satu migration satu tabel.
  4. Model + cast enum + factory (state `UserFactory::temporaryAccount()` dari 08 §2.3 dengan `must_change_password = true`; password state ini diarahkan ke konstanta `App\Support\TemporaryPassword::VALUE` di MT-T1.7-01 [D-36]; state lain ditambah saat modelnya ada).
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{User,Clinic,Branch}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T1.1-04
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T1.2-02 — Migration `number_sequences` dan `patients` + model & factory

- **Tiket induk:** T1.2
- **Requirement / TC:** AUTH-16, AUTH-17, AUTH-18; DL-15, DL-41
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.6, §4.7; [`11-glossary.md`](../11-glossary.md) §2, §5.4
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration `number_sequences` (`key` string primary) dan `patients` (index `account_user_id`, `phone`, `nik`, `name`; NIK tidak unique).
  3. Model `Patient` (relasi `accountUser()`), cast `Gender`/`FamilyRelationship`, factory.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{NumberSequence,Patient}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T1.2-01
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T1.2-03 — Migration `consent_texts`, `consents`, `system_settings` + model & factory

- **Tiket induk:** T1.2
- **Requirement / TC:** AUTH-15, OPS-07, OPS-09 (bagian model)
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.9, §4.12
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration `consent_texts` (unique `consent_type, version`), `consents` (tanpa timestamps, unique `user_id, consent_text_id`), `system_settings` (`key` primary, `value` json).
  3. Model + cast + factory.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{ConsentText,Consent,SystemSetting}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T1.2-02
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T1.3-01 — `RoleAndPermissionSeeder`

- **Tiket induk:** T1.3
- **Requirement / TC:** ACCESS-01, ACCESS-02, ACCESS-09; DL-05
- **Baca dulu:** [`11-glossary.md`](../11-glossary.md) §3, §4 (tabel + catatan); [`05-backend-schema.md`](../05-backend-schema.md) §6; [`07-security.md`](../07-security.md) §4 butir 5
- **Pekerjaan:**
  1. Tulis test: seeder idempoten (dijalankan dua kali tidak menggandakan); role & permission persis glossary §3–§4; superadmin tidak punya `medical-records.*`; role `admin` tanpa permission bawaan.
  2. Buat seeder.
- **File boleh diubah/dibuat:** `database/seeders/RoleAndPermissionSeeder.php`, test terkait
- **Bergantung pada:** MT-T1.2-03
- **Bukti selesai:** test sempat merah lalu hijau; test seeder idempoten lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.3-02 — `ClinicSeeder`, `ConsentTextSeeder`, `SystemSettingSeeder`

- **Tiket induk:** T1.3
- **Requirement / TC:** SCHED-01, SCHED-07, OPS-09; PRD §12.7, §15.3
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §3.2, §4.9, §4.12, §6; [`01-prd.md`](../01-prd.md) §12.7; [`02-trd.md`](../02-trd.md) §5 (`CLINIC_PILOT_BRANCH_NAME`)
- **Pekerjaan:**
  1. Tulis test idempoten untuk ketiga seeder.
  2. `ClinicSeeder`: 1 klinik "Klinik Dr. Edrizal Anis" + 1 cabang dari `CLINIC_PILOT_BRANCH_NAME` (default "Cabang Utama").
  3. `ConsentTextSeeder`: versi 1 = draf PRD §12.7 apa adanya, `is_active = true`. Draf memuat tempat isian "[alamat klinik]" dan "[nomor kontak klinik]" — jangan diisi tebakan [OQ-18 teks final].
  4. `SystemSettingSeeder`: `default_session_capacity = 5`.
- **File boleh diubah/dibuat:** `database/seeders/{ClinicSeeder,ConsentTextSeeder,SystemSettingSeeder}.php`, `DatabaseSeeder.php`, test terkait
- **Bergantung pada:** MT-T1.3-01
- **Bukti selesai:** test sempat merah lalu hijau; test idempoten lulus; `php artisan migrate:fresh --seed` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T1.3-03 — Command `app:create-superadmin`

- **Tiket induk:** T1.3
- **Requirement / TC:** ACCESS-02; PRD §4.1
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §6 (paragraf superadmin); [`07-security.md`](../07-security.md) §8; [`03-system-design.md`](../03-system-design.md) §2.2 (`CreateSuperadminCommand`)
- **Pekerjaan:**
  1. Tulis test command: input interaktif nomor HP & password → user role `superadmin`, password ter-hash, nomor ternormalisasi.
  2. Buat `CreateSuperadminCommand` (tanpa kredensial di kode/seeder).
- **File boleh diubah/dibuat:** `app/Console/Commands/CreateSuperadminCommand.php`, test terkait
- **Bergantung pada:** MT-T1.3-02
- **Bukti selesai:** test sempat merah lalu hijau; test command lulus; F2 hijau. Bukti "superadmin login" dicek di MT-T1.6-01 [D-29].
- **Blokir:** Siap

### MT-T1.4-01 — Action `ReserveNextNumber`

- **Tiket induk:** T1.4
- **Requirement / TC:** PRD §6.6B; DL-15
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.6, §5.2; [`06-code-style.md`](../06-code-style.md) B4
- **Pekerjaan:**
  1. Tulis test Feature: baris dibuat bila belum ada, `last_number` naik, angka dikembalikan, dipanggil di dalam transaksi pemanggil dengan `lockForUpdate`. (diganti D-57: memakai satu upsert `INSERT … ON DUPLICATE KEY UPDATE`, bukan `lockForUpdate`)
  2. Buat `App\Actions\Numbering\ReserveNextNumber`.
- **File boleh diubah/dibuat:** `app/Actions/Numbering/ReserveNextNumber.php`, test terkait
- **Bergantung pada:** MT-T1.3-03
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.4-02 — Pembuatan No. RM `RM-YYYY-NNNNN` + test konkurensi TC-49

- **Tiket induk:** T1.4
- **Requirement / TC:** AUTH-17; TC-49
- **Baca dulu:** [`11-glossary.md`](../11-glossary.md) §8; [`01-prd.md`](../01-prd.md) §6.6B; [`08-testing.md`](../08-testing.md) §2.2, §4 baris TC-49; [`03-system-design.md`](../03-system-design.md) §2.2 (`Patients/CreatePatient`)
- **Pekerjaan:**
  1. Tulis test unit format (`RM-2026-00001`; digit bertambah bila > 99.999). (lokasi nyata: `tests/Feature/Patients/CreatePatientTest.php`)
  2. Tulis `tests/Concurrency/ParallelMedicalRecordNumberTest.php` dengan `Process::pool` + skrip di `tests/Support/` (pola 08 §2.2; nama skrip belum ditentukan dokumen — laporkan nama yang dipakai).
  3. Implementasi pembuatan No. RM memakai `ReserveNextNumber` (key `medical_record:YYYY`) di dalam transaksi insert pasien.
- **File boleh diubah/dibuat:** Action pembuat pasien/No. RM di `app/Actions/Patients/`, `tests/Concurrency/ParallelMedicalRecordNumberTest.php`, `tests/Support/*`
- **Bergantung pada:** MT-T1.4-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-49 lulus (tidak ada No. RM ganda, format benar); `php artisan test --testsuite=Concurrency` hijau; F2 hijau.
- **Blokir:** Siap

### MT-T1.5-01 — Registrasi Fortify: akun + pasien `self` + No. RM + persetujuan

- **Tiket induk:** T1.5
- **Requirement / TC:** AUTH-01, AUTH-03, AUTH-04, AUTH-15, AUTH-17; TC-05 (bagian hash password), TC-06, TC-07, TC-47; NFR-11; DL-02, D-36
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §3 (baris Registrasi); [`01-prd.md`](../01-prd.md) §5.1, §6.1, §14 TC-05; [`03-system-design.md`](../03-system-design.md) §2.2 (`RegisterPatientAccount`, `AcceptConsent`); [`05-backend-schema.md`](../05-backend-schema.md) §3.1, §4.7, §4.9; [`08-testing.md`](../08-testing.md) §0, §2.3, §4 baris TC-05, TC-06, TC-07, TC-47
- **Pekerjaan:**
  1. Tulis `tests/Feature/Auth/RegistrationTest.php`: 3 field + centang → user role `patient`, pasien pertama `relationship_to_account = self`, No. RM, baris `consents` terikat versi aktif + waktu + IP; tanpa centang → akun tidak dibuat; variasi format HP sama → tidak membuat akun kedua; tidak ada OTP.
  2. Tulis `tests/Feature/Security/PasswordHashingTest.php` (TC-05 bagian hash) [D-36]: password tersimpan bukan teks asli, `Hash::check` cocok, dan nilai password tidak muncul di respons/log.
  3. Tambah state factory `UserFactory::patientWithSelfProfile()` (pemilik akun + pasien `self`) dari 08 §2.3.
  4. Jalankan test → pastikan merah (fitur belum ada) [08 §0].
  5. Ubah `CreateNewUser` kit: field `name`, `phone`, `password`, `password_confirmation`, `consent_accepted`; panggil Action registrasi dalam satu transaksi.
- **File boleh diubah/dibuat:** `app/Actions/Fortify/CreateNewUser.php`, `app/Actions/Patients/RegisterPatientAccount.php`, `app/Actions/Consents/AcceptConsent.php`, `database/factories/UserFactory.php`, `tests/Feature/Auth/RegistrationTest.php`, `tests/Feature/Security/PasswordHashingTest.php`
- **Bergantung pada:** MT-T1.4-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-05 (bagian hash), TC-06 (bagian registrasi), TC-07, TC-47 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.5-02 — Halaman `auth/register` + browser test registrasi

- **Tiket induk:** T1.5
- **Requirement / TC:** AUTH-01, AUTH-15; TC-06 (browser); NFR-02
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §1 baris `auth/register`; [`design/04-components.md`](../design/04-components.md) §2, §8.1; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §2, §4, §5; [`08-testing.md`](../08-testing.md) §5A (baris error validasi)
- **Pekerjaan:**
  1. Tulis `tests/Browser/RegistrationFlowTest.php`: alur daftar berhasil; error validasi tampil di bawah field dan terhubung `aria-describedby`.
  2. Halaman `auth/register`: Nama lengkap, Nomor HP (`inputmode="tel"`), Password, Ulangi password, centang persetujuan + link "Baca selengkapnya" (dialog teks persetujuan aktif); tombol "Daftar akun" nonaktif sampai dicentang, dengan teks bantuan.
- **File boleh diubah/dibuat:** `resources/js/pages/auth/register.tsx`, komponen terkait, `tests/Browser/RegistrationFlowTest.php`
- **Bergantung pada:** MT-T1.5-01
- **Bukti selesai:** test sempat merah lalu hijau; `RegistrationFlowTest` lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T1.6-01 — Login nomor HP, rate limit, `last_login_at`, audit `auth`

- **Tiket induk:** T1.6
- **Requirement / TC:** AUTH-02, AUTH-03, AUTH-13; TC-06 (login); DL-20; D-29
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §3 (baris Login); [`05-backend-schema.md`](../05-backend-schema.md) §3.1; [`07-security.md`](../07-security.md) §2, §7 (`log_name` `auth`); [`08-testing.md`](../08-testing.md) §4 baris TC-06
- **Pekerjaan:**
  1. Tulis `tests/Feature/Auth/LoginTest.php`: login HP (variasi format) + password berhasil; salah → pesan netral "Nomor HP atau password salah."; rate limit; `last_login_at` terisi; activitylog `auth` tanpa password; logout membuat sesi tidak bisa dipakai ulang; superadmin dari `app:create-superadmin` bisa login (bukti T1.3).
  2. `config/fortify.php`: `'username' => 'phone'`, `'lowercase_usernames' => false`; normalisasi nomor sebelum autentikasi.
  3. Cek nilai rate limit Fortify `login` (5/menit per phone+IP) [VERIFIKASI]; catat hasil di `07-security.md` §2.
  4. Hapus kolom `users.email` (migration baru; kolom ini nullable sejak MT-T1.2-01 [D-34]) beserta pemakaiannya di kode/test/factory kit [D-29, DL-20]; cek `grep -rn "email" app database tests resources/js` tidak menyisakan pemakaian kolom itu.
- **File boleh diubah/dibuat:** `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, `database/migrations/*`, `app/Models/User.php`, `database/factories/UserFactory.php`, file kit yang memakai `email`, `tests/Feature/Auth/LoginTest.php`, `07-security.md` §2
- **Bergantung pada:** MT-T1.5-02
- **Bukti selesai:** test sempat merah lalu hijau; `LoginTest` lulus (AUTH-13 tercakup, superadmin T1.3 bisa login); kolom `email` tidak ada lagi di `users`; F2 hijau.
- **Blokir:** Siap

### MT-T1.6-02 — Halaman `auth/login`

- **Tiket induk:** T1.6
- **Requirement / TC:** AUTH-02; NFR-02
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §1 baris `auth/login`; [`design/04-components.md`](../design/04-components.md) §2.1, §4; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §2, §4
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Halaman `auth/login`: Nomor HP, Password; link "Belum punya akun? Daftar"; gagal login = alert danger netral; terkunci rate limit = alert warning dengan sisa waktu.
  3. Link "Lupa password?" menuju halaman OTP yang baru dibuat di T7.3; jangan buat link ke halaman yang belum ada (tambahkan di MT-T7.3-03).
- **File boleh diubah/dibuat:** `resources/js/pages/auth/login.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T1.6-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T1.7-01 — Middleware `EnsurePasswordIsChanged` + ganti password sementara

- **Tiket induk:** T1.7
- **Requirement / TC:** AUTH-06 (nilai password sementara), AUTH-07; TC-08 (bagian gerbang akses), TC-09; PRD §12.2, BR-14; D-35, D-36
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §3 aturan 1; [`07-security.md`](../07-security.md) §2 (baris Sesi), §2.1; [`08-testing.md`](../08-testing.md) §4 baris TC-08, TC-09; [`design/06-screens.md`](../design/06-screens.md) §1 baris `auth/change-temporary-password`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §8
- **Pekerjaan:**
  1. Tulis `tests/Feature/Auth/TemporaryPasswordGateTest.php` (pakai factory `temporaryAccount()`), lalu pastikan merah: semua route selain ganti password, persetujuan, logout diarahkan ke halaman ganti password; password baru tidak boleh `12345678`; throttle 5/menit; audit `auth` (login pertama, ganti password); sesi lain dihapus. Tambahkan juga pemeriksaan bahwa nilai `12345678` hanya muncul di `app/Support/TemporaryPassword.php` (pencarian teks di `app/`). Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Buat konstanta tunggal `App\Support\TemporaryPassword::VALUE = '12345678'` [D-36, `07-security.md` §2.1] dan arahkan factory `temporaryAccount()` ke konstanta itu. Tidak ada salinan nilai `12345678` lain di `app/`.
  3. Buat middleware `EnsurePasswordIsChanged` (password baru ditolak bila sama dengan `TemporaryPassword::VALUE`), Action `ChangeTemporaryPassword`, Action `InvalidateOtherSessions` (security §2 baris Sesi), `TemporaryPasswordController`.
  4. Halaman `auth/change-temporary-password` di kerangka auth tanpa menu (hanya link "Keluar").
- **File boleh diubah/dibuat:** `app/Support/TemporaryPassword.php`, `database/factories/UserFactory.php`, `app/Http/Middleware/EnsurePasswordIsChanged.php`, `app/Actions/Auth/{ChangeTemporaryPassword,InvalidateOtherSessions}.php`, `app/Http/Controllers/Auth/TemporaryPasswordController.php`, `resources/js/pages/auth/change-temporary-password.tsx`, `routes/web.php`, `tests/Feature/Auth/TemporaryPasswordGateTest.php`, `tests/Browser/*`
- **Bergantung pada:** MT-T1.6-02
- **Bukti selesai:** test sempat merah lalu hijau; `TemporaryPasswordGateTest` lulus (TC-08 bagian gerbang, TC-09); konstanta hanya di `app/Support/TemporaryPassword.php`; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T1.7-02 — Middleware `EnsureConsentIsCurrent` + halaman persetujuan

- **Tiket induk:** T1.7
- **Requirement / TC:** AUTH-15, OPS-09; TC-53 (bagian persetujuan ulang)
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §12.7 (aturan teknis); [`03-system-design.md`](../03-system-design.md) §3 aturan 1; [`design/06-screens.md`](../design/06-screens.md) §1 baris `auth/accept-consent`; [`08-testing.md`](../08-testing.md) §4 baris TC-53
- **Pekerjaan:**
  1. Tulis bagian persetujuan ulang di `tests/Feature/Consents/ConsentTextVersionTest.php`: user tanpa persetujuan versi aktif diarahkan ke halaman persetujuan; setelah setuju tercatat `consents` (versi, waktu, IP); akun buatan petugas menyetujui saat login pertama bersama ganti password. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Buat middleware `EnsureConsentIsCurrent` (urutan grup: `auth`, `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`), `ConsentController`, halaman `auth/accept-consent`.
- **File boleh diubah/dibuat:** `app/Http/Middleware/EnsureConsentIsCurrent.php`, `app/Http/Controllers/Auth/ConsentController.php`, `resources/js/pages/auth/accept-consent.tsx`, `routes/web.php`, `tests/Feature/Consents/ConsentTextVersionTest.php`, `tests/Browser/*`
- **Bergantung pada:** MT-T1.7-01
- **Bukti selesai:** test sempat merah lalu hijau; test bagian persetujuan ulang lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T1.8-01 — Profil tanpa email dan ubah password

- **Tiket induk:** T1.8
- **Requirement / TC:** AUTH-05
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §3 (baris Pengaturan profil); [`design/06-screens.md`](../design/06-screens.md) §6; [`07-security.md`](../07-security.md) §2 (baris Sesi, Aturan password)
- **Pekerjaan:**
  1. Tulis test Feature: simpan nama; ubah password (password saat ini, baru, ulangi) menghapus sesi lain (`InvalidateOtherSessions`); profil tidak memengaruhi data lain (AUTH-05). Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Ubah halaman kit `settings/profile` (tanpa email) dan `settings/security` (nama halaman kit [cek saat implementasi]).
- **File boleh diubah/dibuat:** controller/request settings kit, `resources/js/pages/settings/*`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T1.7-02
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T1.8-02 — Ubah nomor HP dengan konfirmasi password

- **Tiket induk:** T1.8
- **Requirement / TC:** AUTH-14
- **Baca dulu:** [`07-security.md`](../07-security.md) §2.2 (baris Ubah nomor HP); [`02-trd.md`](../02-trd.md) §3 (baris Confirm password); [`design/06-screens.md`](../design/06-screens.md) §6 baris `settings/profile`
- **Pekerjaan:**
  1. Tulis test Feature: tanpa konfirmasi password ditolak; nomor dinormalisasi & unik; perubahan tercatat audit.
  2. Nomor HP hanya-baca di profil + tombol "Ubah nomor HP" → konfirmasi password (fitur kit).
- **File boleh diubah/dibuat:** controller/request/halaman settings terkait, test terkait
- **Bergantung pada:** MT-T1.8-01
- **Bukti selesai:** test sempat merah lalu hijau; test AUTH-14 lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T1.9-01 — `User::ownsPatient` + anggota keluarga: daftar, tambah, lengkapi identitas (backend)

- **Tiket induk:** T1.9
- **Requirement / TC:** AUTH-16, AUTH-18; TC-39 (bagian data); D-29
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §5.1A, §9.4; [`03-system-design.md`](../03-system-design.md) §2.2 (`AddFamilyMember`, `UpdatePatientIdentity`, `FamilyMemberController`), §4 butir 2 (`ownsPatient`); [`05-backend-schema.md`](../05-backend-schema.md) §4.7; [`07-security.md`](../07-security.md) §5 (baris Akun keluarga)
- **Pekerjaan:**
  1. Tulis test Feature (nama file ikuti 08 §3): tambah 2 anggota → masing-masing punya No. RM; daftar hanya pasien dengan `account_user_id = user.id`; data identitas opsional; pasien akun lain → 403/404. Tambah test unit/feature `User::ownsPatient` (`patient.account_user_id === user.id`).
  2. Buat method `User::ownsPatient(Patient $patient): bool` [D-29] (03 §4 butir 2).
  3. Buat Action `AddFamilyMember`, `UpdatePatientIdentity`, `FamilyMemberController`, FormRequest, Resource; pemeriksaan kepemilikan memakai `ownsPatient`.
- **File boleh diubah/dibuat:** `app/Models/User.php`, `app/Actions/Patients/*`, `app/Http/Controllers/Patient/FamilyMemberController.php`, `app/Http/Requests/Patient/*`, `app/Http/Resources/*`, `routes/web.php`, test terkait
- **Bergantung pada:** MT-T1.8-02
- **Bukti selesai:** test sempat merah lalu hijau; test bagian data TC-39, AUTH-16, AUTH-18 lulus; test `ownsPatient` lulus; F2 hijau.
- **Blokir:** Siap

### MT-T1.9-02 — Halaman `patient/family-members/index`

- **Tiket induk:** T1.9
- **Requirement / TC:** AUTH-16, AUTH-18
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §3 baris `patient/family-members/index`; [`design/04-components.md`](../design/04-components.md) §2.1, §7.2, §8.2; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §6
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Daftar baris anggota (inisial, nama, hubungan, No. RM badge neutral, tanggal lahir bila ada); menu baris "Lengkapi identitas" (form di sheet, field opsional bertanda "(opsional)"); tombol utama "Tambah anggota"; state kosong sesuai design/06.
  3. Halaman pasien pertama [D-47]: pasang `PatientLayout` (`resources/js/layouts/patient-layout.tsx`, design/03 §3.1) untuk halaman `patient/*` di `resources/js/app.tsx`, tambah item "Keluarga" di `resources/js/layouts/patient/patient-bottom-nav.tsx` (urutan design/03 §3), dan tambah asersi browser bottom nav di `tests/Browser/PatientShellTest.php` (test dulu): tampil di 390 dan 768px, hilang di ≥ 1024px (uji 1440), tinggi bar 56px, item ≥ 56×48px, padding bawah safe-area, item aktif `aria-current="page"`.
- **File boleh diubah/dibuat:** `resources/js/pages/patient/family-members/index.tsx`, komponen terkait, `resources/js/app.tsx`, `resources/js/layouts/patient/patient-bottom-nav.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T1.9-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap


### MT-T1.10-01 — Perbaikan temuan M1: backend + penyelarasan dokumen

- **Tiket induk:** T1.10
- **Requirement / TC:** AUTH-02, AUTH-03, AUTH-05, AUTH-13, AUTH-16, AUTH-18; DL-57; D-73; design/03 §2.1, design/07 §6
- **Baca dulu:** `SOUL.md`, `AGENTS.md`; `09-implementation-plan.md` §0; `microtask/README.md` §2–3; `06-code-style.md`; `11-glossary.md`; `10-decision-log.md` D-60/D-62/D-65/D-66/D-70/D-71/D-73/DL-57; `01-prd.md` §5.1A, AUTH-02/03/05/13/16/18; `03-system-design.md` §2.2–3; `05-backend-schema.md` §3.1/§4.12; `07-security.md` §2/§5; `08-testing.md` §0/§4; `DESIGN.md`, `design/03` §2.1, `design/06` §1/§3/§6, `design/07` §5–6.
- **Pekerjaan:**
  1. Selaraskan dokumen dahulu: catat DL-57 Disetujui, D-73, tiket T1.10, dua microtask dan indeks 50a/50b; tulis kontrak konsumsi bagian UI di system design §2.2.
  2. Tulis test lebih dulu: `SharedPropsTest` untuk role/izin efektif, tamu null, whitelist tanpa kredensial dan zona waktu config; `LoginTest` untuk key kredensial terpisah dari validasi HP/limiter (form dan JSON); `SecurityUpdateTest` untuk enam request diterima lalu ketujuh ditolak, sisa detik/menit pulih, bucket per user lintas IP/sesi dan tanpa perubahan data saat terkunci; `FamilyMemberTest` untuk toast bernama hasil Action; `ClinicConfigTest` untuk key baru. Selaraskan hanya assertion Feature lama yang kontraknya diubah D-73. Jalankan → merah, simpan keluaran di `storage/logs/mt-t1-10-01-red.log`.
  3. Implementasi (a) shared role/izin melalui `UserResource`; (b3) adaptor Fortify mengubah hanya key kredensial; (b4) limiter `settings-password` dari config 6/menit per user dengan respons `throttle` D-62; (b5) shared `clinicTimezone`; (b6) toast menyebut nama pasien dari hasil Action. Ubah minimal alert login agar membaca `errors.credentials` sesuai izin D-73.
  4. Jalankan test terarah → hijau, lalu seluruh F2 (`phpstan --memory-limit=1G`); catat hasil verifikasi, commit sesuai F4, merge `--no-ff` ke staging dan kembali ke staging. Browser merah akibat kontrak baru → berhenti dan ask; jangan ubah assertion Browser tanpa keputusan berikutnya.
- **File boleh diubah/dibuat:** `app/Http/Middleware/HandleInertiaRequests.php`, `app/Http/Resources/UserResource.php`, `app/Actions/Fortify/AttemptToAuthenticate.php`, `app/Providers/FortifyServiceProvider.php`, `routes/settings.php`, `config/clinic.php`, `app/Http/Controllers/Patient/FamilyMemberController.php`, `lang/id/auth.php`, `lang/id/patients.php`, `tests/Feature/Ui/SharedPropsTest.php`, `tests/Feature/Auth/LoginTest.php`, `tests/Feature/Settings/SecurityUpdateTest.php`, `tests/Feature/Patients/FamilyMemberTest.php`, `tests/Unit/ClinicConfigTest.php`, Feature PHP terkait kontrak D-73; dokumen terkait kontrak dan log bukti di `storage/logs/`; pengecualian D-73 hanya alert kredensial `resources/js/pages/auth/login.tsx`; file React lainnya tidak diubah; pengecualian lanjutan D-73 hanya tepat tiga assertion toast `tests/Browser/FamilyMemberFlowTest.php` yang masih memakai teks lama, serta `tests/Feature/Settings/PhoneUpdateTest.php` untuk key kredensial login.
- **Bergantung pada:** MT-T1.9-02
- **Bukti selesai:** dokumen DL-57/D-73 dan kontrak bagian UI selaras; merah terarah 22 gagal/97 lulus (647 assertion), hijau terarah 119/119 (732 assertion); F2 akhir Pest 947/947 (3.811 assertion), PHPStan 0 error dengan 1G, Pint/check/TypeScript dan Vitest 55/55; tepat tiga assertion Browser diselaraskan atas persetujuan D-73; commit + merge `--no-ff`, aktif di staging. Bukti lengkap di `08-testing.md` §4.
- **Blokir:** Siap (kontrak dan teks disetujui D-73).

### MT-T1.10-02 — Perbaikan temuan M1: tampilan

- **Tiket induk:** T1.10
- **Requirement / TC:** AUTH-02, AUTH-05, AUTH-16; DL-57; D-73; design/03 §2.1, design/04, design/07 §5–6
- **Baca dulu:** `SOUL.md`, `AGENTS.md`; `09-implementation-plan.md` §0; `microtask/README.md` §2–3; `06-code-style.md`; `11-glossary.md`; `10-decision-log.md` D-73/DL-57; `03-system-design.md` §2.2 (kontrak MT-T1.10-01); `08-testing.md` §0/§5A; `DESIGN.md`; `design/02-design-tokens.md`; `design/03-layout-navigation.md` §2.1; `design/04-components.md` §1–2; `design/06-screens.md` §1/§3/§6; `design/07-ux-writing-accessibility.md` §3/§5–6.
- **Pekerjaan:**
  1. Tulis test lebih dulu (Browser/Vitest sesuai jenis perubahan): sidebar hanya role/izin yang berhak; tombol tampil/sembunyi password terjangkau Tab; judul tab persis design/07; login menempatkan `errors.credentials` pada alert danger dan `errors.phone` di bawah field; settings password warning `errors.throttle`; format tanggal memakai prop server; outline berlatar card. Jalankan → merah.
  2. Implementasi (a) grup sidebar desktop Pasien, hanya tujuan tersedia (Keluarga), dari `auth.user.roles` + `auth.user.permissions`; (b1) hapus tabIndex -1 pada tombol password dan ganti ring mentah dengan token; (b2) judul `{h1} · Poli Gigi Klinik Dr. Edrizal Anis`; (b3) galat phone di bawah field, fokus/ARIA sesuai design; (b4) warning sisa detik settings; (b5) helper tanggal menerima `clinicTimezone` dari shared prop tanpa salinan literal Asia/Jakarta; (b7) outline memakai card.
  3. Perbarui tipe shared props; pertahankan whitelist server serta Policy; tujuan halaman yang belum ada tidak ditambahkan. Catat hasil verifikasi dan selaraskan dokumen kontrak bila berubah.
  4. Jalankan F2 dan cek UI standar di 390/768/1440px (fokus keyboard, kontras, tanpa scroll horizontal), commit F4, merge `--no-ff` ke staging, kembali ke staging.
- **File boleh diubah/dibuat:** `resources/js/components/app-sidebar.tsx`, komponen navigasi terkait, `resources/js/components/password-input.tsx`, `resources/js/components/ui/button.tsx`, `resources/js/app.tsx`, `resources/js/pages/auth/login.tsx`, `resources/js/pages/settings/security.tsx`, `resources/js/lib/format-date.ts`, halaman pemakai helper tanggal, `resources/js/types/*`, Vitest terkait, `tests/Browser/*` terkait, dokumen terkait; backend hanya bila kontrak tertulis memerlukannya dan disetujui orchestrator.
- **Bergantung pada:** MT-T1.10-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar; semua butir a/b1/b2/b3/b4/b5/b7 tampil sesuai DL-57/D-73; tidak menambah halaman; commit + merge `--no-ff`, aktif di staging.
- **Blokir:** Siap setelah MT-T1.10-01 selesai.
