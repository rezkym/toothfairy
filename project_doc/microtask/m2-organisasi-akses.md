# M2 — Organisasi, dokter, asisten, akses (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M2 (PRD tahap C). Requirement milestone: ACCESS-03..07, ACCESS-08 (bagian kelola akun), ACCESS-09, ACCESS-10 (model delegasi), ACCESS-11, SCHED-01, SCHED-02, SCHED-14. Aturan umum dan format: [`README.md`](README.md).

Catatan urutan:

- **T2.5 menunggu T3.1** (catatan dependensi di plan M2): kerjakan MT-T3.1-01..03 dulu, lalu kembali ke MT-T2.5-01..02.
- Tampilan toleransi (MT-T2.6-02) ada di tab halaman `staff/schedules/index` yang baru dibuat di T3.1, jadi juga dikerjakan setelah MT-T3.1-03 [D-29]. Urutan lengkap ada di indeks [`README.md`](README.md).
- `User::ownsPatient` sudah dibuat di T1.9 (MT-T1.9-01); T2.3 hanya `canOperatePractice` + kerangka Policy [D-29].
- Tiket baru T2.8 (`DemoDataSeeder`) dikerjakan setelah T2.7 [D-28].

---

### MT-T2.1-01 — Migration `doctors` dan `doctor_branches` + model & factory

- **Tiket induk:** T2.1
- **Requirement / TC:** SCHED-02, SCHED-14; DL-17
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §3.4, §3.5; [`04-erd.md`](../04-erd.md) §1, §4; [`08-testing.md`](../08-testing.md) §2.3 (`UserFactory::doctor()`)
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration `doctors` (`user_id` unique, `late_after_minutes` nullable tanpa default) dan `doctor_branches` (unique `doctor_id, branch_id`).
  3. Model `Doctor`, relasi `User::doctor()`, factory + state `UserFactory::doctor()`.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{Doctor,DoctorBranch}.php` (atau pivot sesuai kebutuhan), `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T1.10-02
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T2.1-02 — Migration invite, assignment, delegasi + model & factory

- **Tiket induk:** T2.1
- **Requirement / TC:** ACCESS-03, ACCESS-04, ACCESS-10 (model); D-23, D-25
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §3.6, §3.7, §4.8.4; [`11-glossary.md`](../11-glossary.md) §5.4; [`08-testing.md`](../08-testing.md) §2.3 (`assistantOf($doctor, $branch)`)
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration `doctor_assistant_invites` (`code_hash` char 64 unique), `doctor_assistant_assignments` (unique `doctor_id, assistant_user_id, branch_id`), `medical_edit_delegations` (index `assistant_user_id, doctor_id, status`; termasuk kolom `can_manage_visibility` boolean default `false` [D-25]).
  3. Model + cast enum (`InviteStatus`, `AssignmentStatus`, `DelegationStatus`, `allowed_fields` json) + factory + state `assistantOf`.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{DoctorAssistantInvite,DoctorAssistantAssignment,MedicalEditDelegation}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T2.1-01
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T2.2-01 — Area admin + kelola cabang

- **Tiket induk:** T2.2
- **Requirement / TC:** SCHED-01, OPS-07, ACCESS-08 (sebagian)
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (`routes/admin.php`, `Admin/BranchController`); [`06-code-style.md`](../06-code-style.md) B2–B6; [`11-glossary.md`](../11-glossary.md) §4 (`branches.manage`); [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/branches`
- **Pekerjaan:**
  1. Tulis test di `tests/Feature/Admin/` (nama file per fitur, 08 §3): superadmin dapat menambah/mengubah cabang; role lain 403. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Buat `routes/admin.php` (prefix `/admin`, name `admin.*`, di-require dari `web.php`), `BranchController`, FormRequest, Policy, Resource.
  3. Halaman `admin/branches`: tabel nama, alamat, zona waktu; tombol "Tambah cabang".
- **File boleh diubah/dibuat:** `routes/admin.php`, `routes/web.php`, `app/Http/Controllers/Admin/BranchController.php`, `app/Http/Requests/Admin/*`, `app/Policies/*`, `app/Http/Resources/*`, `resources/js/pages/admin/branches*`, `tests/Feature/Admin/*`, `tests/Browser/*`
- **Bergantung pada:** MT-T2.1-02
- **Bukti selesai:** test sempat merah lalu hijau; test `Feature/Admin/*` lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T2.2-02 — Admin: akun dokter (user + profil dokter + cabang)

- **Tiket induk:** T2.2
- **Requirement / TC:** SCHED-02, ACCESS-08 (sebagian); DL-38; D-28, D-35
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.5 (paragraf DL-38), §3 butir 1 (`EnsurePasswordIsChanged`); [`05-backend-schema.md`](../05-backend-schema.md) §3.1, §3.4, §3.5; [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/doctors`; [`07-security.md`](../07-security.md) §2.1, §7 (`access`)
- **Pekerjaan:**
  1. Tulis test `Feature/Admin/*`: superadmin membuat dokter = user role `doctor` + profil `doctors` + `doctor_branches`; menambah dokter tidak butuh perubahan skema (SCHED-02); perubahan privilege tercatat activitylog; akun baru `must_change_password = true` dan diarahkan ke ganti password saat login pertama. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Buat `Admin/DoctorController` + FormRequest + Policy + Resource; halaman `admin/doctors` (tabel nama, cabang chip, toleransi, jumlah asisten; tombol "Tambah dokter").
  3. Akun dokter memakai **password sementara `12345678`** dari konstanta tunggal `App\Support\TemporaryPassword::VALUE` yang dibuat di MT-T1.7-01 (`07-security.md` §2.1) [D-28, D-35, D-36]: tersimpan hash, `must_change_password = true`, wajib ganti saat login pertama lewat `EnsurePasswordIsChanged` (T1.7). Nilainya tidak dicetak di log, laporan, atau respons (test memeriksa respons tidak memuat nilai itu).
- **File boleh diubah/dibuat:** `app/Http/Controllers/Admin/DoctorController.php`, `app/Http/Requests/Admin/*`, `app/Policies/*`, `app/Http/Resources/*`, `resources/js/pages/admin/doctors*`, `tests/Feature/Admin/*`, `tests/Browser/*`
- **Bergantung pada:** MT-T2.2-01
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap (password awal: D-35)

### MT-T2.2-03 — Admin: akun asisten

- **Tiket induk:** T2.2
- **Requirement / TC:** ACCESS-08 (sebagian); DL-38; D-28, D-35
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.5 butir 2; [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/users`; [`11-glossary.md`](../11-glossary.md) §3
- **Pekerjaan:**
  1. Tulis test `Feature/Admin/*`: superadmin membuat user role `assistant` (belum punya assignment); akun memakai password sementara `12345678` dari konstanta `App\Support\TemporaryPassword::VALUE`, `must_change_password = true` [D-28, D-35, D-36] (aturan sama dengan MT-T2.2-02 langkah 3). Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Buat `Admin/UserController` bagian tambah pengguna ber-role asisten + halaman `admin/users` versi awal (tabel nama, nomor HP, role chip, badge `AccountStatus`, login terakhir; tombol "Tambah pengguna"). Kelola role/permission penuh dikerjakan di T8.3.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Admin/UserController.php`, `app/Http/Requests/Admin/*`, `resources/js/pages/admin/users*`, `tests/Feature/Admin/*`, `tests/Browser/*`
- **Bergantung pada:** MT-T2.2-02
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap (password awal: D-35)

### MT-T2.3-01 — `User::canOperatePractice`

- **Tiket induk:** T2.3
- **Requirement / TC:** ACCESS-07, ACCESS-11; TC-11 (bagian scope `canOperatePractice`); D-29, D-36
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §4; [`07-security.md`](../07-security.md) §4; [`08-testing.md`](../08-testing.md) §0, §4 baris TC-11
- **Pekerjaan:**
  1. Tulis `tests/Feature/Access/PracticeScopeTest.php` bagian scope (TC-11: dua dokter, dua cabang — `canOperatePractice` benar untuk dokter sendiri, asisten dengan assignment aktif, dokter tanpa asisten, dan salah untuk dokter/cabang lain). Jalankan → merah. Bagian jadwal TC-11 dan `DoctorWithoutAssistantTest` (TC-50) **tidak** ditulis di sini karena fiturnya belum ada; keduanya ditulis di MT-T3.1-02, MT-T4.3-01, MT-T5.1-02 [D-36].
  2. Implementasi `canOperatePractice` di `User` sesuai §4 butir 2 (superadmin: operasional saja, bukan medis). `ownsPatient` sudah ada dari MT-T1.9-01 [D-29].
- **File boleh diubah/dibuat:** `app/Models/User.php`, test terkait
- **Bergantung pada:** MT-T2.2-03
- **Bukti selesai:** test sempat merah lalu hijau; TC-11 bagian scope lulus; F2 hijau.
- **Blokir:** Siap

### MT-T2.3-02 — Kerangka Policy dan test IDOR awal

- **Tiket induk:** T2.3
- **Requirement / TC:** ACCESS-07; TC-36 (kerangka; dataset tumbuh per tiket, dicek lengkap di T9.3 [D-36]); NFR-12
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) B6; [`07-security.md`](../07-security.md) §4; [`08-testing.md`](../08-testing.md) §4 baris TC-36
- **Pekerjaan:**
  1. Tulis `tests/Feature/Access/IdorTest.php` versi awal: dataset route berparameter yang sudah ada → di luar scope 403/404.
  2. Buat kerangka Policy (permission Spatie + scope); tanpa `Gate::before` untuk superadmin.
  3. Policy pasien memakai `ownsPatient` dari MT-T1.9-01.
- **File boleh diubah/dibuat:** `app/Policies/*`, `tests/Feature/Access/IdorTest.php`
- **Bergantung pada:** MT-T2.3-01
- **Bukti selesai:** test sempat merah lalu hijau; `IdorTest` awal lulus; F2 hijau.
- **Blokir:** Siap

### MT-T2.4-01 — Undangan asisten: buat, terima, kedaluwarsa, cabut (backend)

- **Tiket induk:** T2.4
- **Requirement / TC:** ACCESS-03, ACCESS-04; TC-12; DL-37; D-23
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.5 butir 1–2; [`05-backend-schema.md`](../05-backend-schema.md) §3.6, §3.7 (undangan ulang mengaktifkan baris yang sama); [`07-security.md`](../07-security.md) §7 (`access`); [`08-testing.md`](../08-testing.md) §4 baris TC-12
- **Pekerjaan:**
  1. Tulis `tests/Feature/Assistants/AssistantInviteTest.php`: hanya dokter (`assistants.manage`) membuat invite; kode 8 karakter (huruf besar + angka tanpa karakter ambigu) tampil sekali, tersimpan SHA-256; asisten menerima → assignment `pending_configuration`; masa berlaku pilihan dokter 1–30 hari (bawaan 7; di luar rentang ditolak validasi) → `expires_at`; kode sekali pakai (`max_uses = 1`, pemakaian kedua ditolak); kedaluwarsa & dicabut ditolak; asisten tidak punya akses sebelum menerima; activitylog `access`.
  2. Buat Action `CreateAssistantInvite`, `AcceptAssistantInvite`; `AssistantInviteController`; FormRequest menerima masa berlaku (hari) dengan batas & bawaan dari `config('clinic.invite_valid_days_min')`, `invite_valid_days_max`, `invite_valid_days_default`; `max_uses` dari `config('clinic.invite_max_uses')` = 1 [D-23].
  3. Bagian OQ-08 "apakah dokter perlu approve lagi sesudah asisten join" belum dijawab: **jangan** membuat langkah approve tambahan; onboarding tetap wajib (T2.5).
- **File boleh diubah/dibuat:** `app/Actions/Assistants/{CreateAssistantInvite,AcceptAssistantInvite}.php`, `app/Http/Controllers/Staff/AssistantInviteController.php`, `routes/staff.php`, `tests/Feature/Assistants/AssistantInviteTest.php`
- **Bergantung pada:** MT-T2.3-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-12 lulus; F2 hijau.
- **Blokir:** Siap (masa berlaku & pemakaian: D-23)

### MT-T2.4-02 — Halaman `staff/assistants/index` (dokter)

- **Tiket induk:** T2.4
- **Requirement / TC:** ACCESS-03; PRD §11.3 Undangan asisten; D-23
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/assistants/index`; [`design/04-components.md`](../design/04-components.md) §5.2, §7.1, §8.1; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.1 (menu grup Dokter)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tabel asisten (nama, cabang, badge `AssignmentStatus`, sejak); seksi "Undangan" (kode tersamar, cabang, badge `InviteStatus`, kedaluwarsa).
  3. Tombol "Buat undangan" → dialog dengan pilihan masa berlaku 1–30 hari (bawaan 7) → setelah dibuat, dialog menampilkan kode sekali (24px `tabular-nums`, tombol "Salin", peringatan "Kode hanya ditampilkan sekali" dan "Kode hanya untuk satu asisten") [D-23].
  4. Item menu "Asisten" untuk role dokter.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/assistants/index.tsx`, komponen terkait, layout menu, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T2.4-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T2.6-01 — Ubah toleransi keterlambatan dokter + activitylog (backend)

- **Tiket induk:** T2.6
- **Requirement / TC:** SCHED-14; TC-14; PRD Q42; DL-17
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §7.5; [`05-backend-schema.md`](../05-backend-schema.md) §3.4; [`03-system-design.md`](../03-system-design.md) §2.2 (`UpdateDoctorLateTolerance`, `DoctorSettingController`); [`07-security.md`](../07-security.md) §7 (`doctor-settings`); [`08-testing.md`](../08-testing.md) §4 baris TC-14
- **Pekerjaan:**
  1. Tulis `tests/Feature/Schedules/DoctorLateToleranceTest.php`: asisten A set 15, asisten B ubah 30 → satu nilai 30; activitylog `doctor-settings` mencatat A dan B (nilai lama/baru); nilai ≥ 1; di luar scope ditolak; dokter tanpa asisten bisa mengubah sendiri.
  2. Buat Action `UpdateDoctorLateTolerance` + `Staff/DoctorSettingController` + FormRequest + Policy.
- **File boleh diubah/dibuat:** `app/Actions/Schedules/UpdateDoctorLateTolerance.php`, `app/Http/Controllers/Staff/DoctorSettingController.php`, `app/Http/Requests/Staff/*`, `routes/staff.php`, `tests/Feature/Schedules/DoctorLateToleranceTest.php`
- **Bergantung pada:** MT-T2.4-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-14 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T2.7-01 — Cabut assignment → akses hilang

- **Tiket induk:** T2.7
- **Requirement / TC:** ACCESS-06
- **Baca dulu:** [`07-security.md`](../07-security.md) §4 butir 4; [`08-testing.md`](../08-testing.md) §5 (baris assignment dicabut); [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/assistants/index` (cabut = dialog); [`design/04-components.md`](../design/04-components.md) §8.1
- **Pekerjaan:**
  1. Tulis `tests/Feature/Assistants/RevokeAssignmentTest.php`: setelah dicabut, request berikutnya asisten ke data dokter itu ditolak (tanpa cache izin); activitylog `access`. Tambah juga Browser test (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk elemen tampilan yang ditambah microtask ini sesuai `design/06` (teks, tombol, dialog, keyboard) [08 §0].
  2. Buat Action `RevokeAssignment` + route + Policy; tombol cabut di `staff/assistants/index` dengan dialog konfirmasi menyebut nama asisten.
- **File boleh diubah/dibuat:** `app/Actions/Assistants/RevokeAssignment.php`, controller staff terkait, `routes/staff.php`, `resources/js/pages/staff/assistants/index.tsx`, `tests/Feature/Assistants/RevokeAssignmentTest.php`, `tests/Browser/*`
- **Bergantung pada:** MT-T2.6-01
- **Bukti selesai:** test sempat merah lalu hijau; `RevokeAssignmentTest` lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T2.8-01 — `DemoDataSeeder` (data fiktif, local/testing saja)

- **Tiket induk:** T2.8
- **Requirement / TC:** PRD §15.3, NFR-18; D-28
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §6 (baris `DemoDataSeeder`); [`02-trd.md`](../02-trd.md) §7 (baris NFR-18); [`07-security.md`](../07-security.md) §5 (baris Data lokal); [`08-testing.md`](../08-testing.md) §2.3 (data fiktif, Faker `id_ID`)
- **Pekerjaan:**
  1. Tulis test: seeder membuat dokter, asisten, pasien **fiktif**; di environment `production` seeder tidak berjalan.
  2. Buat `DemoDataSeeder` hanya berisi dokter, asisten, pasien sesuai 05 §6. Data lain (jadwal, assignment, pendaftaran) **tidak** tertulis di dokumen — jangan ditambahkan; tanyakan orchestrator bila dibutuhkan.
- **File boleh diubah/dibuat:** `database/seeders/DemoDataSeeder.php`, `database/seeders/DatabaseSeeder.php` (pemanggilan khusus local/testing), test terkait
- **Bergantung pada:** MT-T2.7-01
- **Bukti selesai:** test sempat merah lalu hijau; test seeder lulus; `php artisan db:seed --class=DemoDataSeeder` sukses di local; F2 hijau.
- **Blokir:** Siap

### MT-T2.5-01 — Onboarding assignment: toleransi + jadwal wajib (backend)

- **Tiket induk:** T2.5
- **Requirement / TC:** ACCESS-05; TC-13; PRD §4.3
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §4 butir 5, §5.5 butir 3; [`05-backend-schema.md`](../05-backend-schema.md) §3.7 (`configured_at`); [`08-testing.md`](../08-testing.md) §4 baris TC-13
- **Pekerjaan:**
  1. Tulis `tests/Feature/Assistants/AssignmentOnboardingTest.php`: tanpa toleransi atau tanpa minimal satu jadwal praktik aktif dokter di cabang itu → penyelesaian ditolak; nilai yang sudah ada wajib dikonfirmasi; lengkap → `configured_at` terisi, status `active`; assignment `pending_configuration` hanya boleh membuka halaman onboarding dokter terkait.
  2. Buat Action `CompleteAssignmentOnboarding` + `AssignmentOnboardingController`; pakai `UpdateDoctorLateTolerance` (T2.6) dan `SavePracticeSchedule` (T3.1) lewat constructor.
- **File boleh diubah/dibuat:** `app/Actions/Assistants/CompleteAssignmentOnboarding.php`, `app/Http/Controllers/Staff/AssignmentOnboardingController.php`, `routes/staff.php`, middleware/Policy terkait, `tests/Feature/Assistants/AssignmentOnboardingTest.php`
- **Bergantung pada:** MT-T3.1-03, MT-T2.7-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-13 lulus; F2 hijau.
- **Blokir:** Siap (menunggu T3.1 sesuai plan)

### MT-T2.5-02 — Halaman `staff/onboarding/show`

- **Tiket induk:** T2.5
- **Requirement / TC:** ACCESS-05; PRD §11.2 Onboarding
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/onboarding/show`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.1 (onboarding tidak di menu), §8
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Kerangka onboarding (sidebar hanya "Onboarding" + "Keluar"); langkah bernomor `<ol>`: (1) masukkan kode undangan, (2) toleransi keterlambatan dokter, (3) jadwal praktik; status tiap langkah ikon + teks; tombol "Selesaikan onboarding"; tidak bisa dilewati.
  3. Pengguna dengan assignment `pending_configuration` diarahkan otomatis ke halaman ini.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/onboarding/show.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T2.5-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T2.6-02 — Tab "Toleransi terlambat" di `staff/schedules/index`

- **Tiket induk:** T2.6
- **Requirement / TC:** SCHED-14; PRD §11.3 Praktik saya
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/schedules/index`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §7; [`01-prd.md`](../01-prd.md) §16.1 R-03 (tampilkan nilai aktif + siapa yang terakhir mengubah)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Isi tab `Toleransi terlambat` di halaman jadwal (dibuat MT-T3.1-03): nilai aktif, form ubah, tombol "Simpan".
  3. Penanganan R-03 "siapa yang terakhir mengubah" bersumber PRD §16.1; tampilkan hanya bila datanya sudah tersedia dari activitylog — bila ragu, tanyakan orchestrator.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/schedules/index.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T2.5-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap
