# M10 — Fase 2: Admin per cabang dan akun (microtask)

Sumber:
- keputusan user D-241 dan D-242 (17 Nov 2026), yang **menggantikan** susunan M10 di D-239 butir 2;
- keputusan sebelumnya D-237, D-238, D-240;
- temuan M9 tahap 1 ([`../serah-terima/01-laporan-hasil-test.md`](../serah-terima/01-laporan-hasil-test.md) §8).

Aturan umum dan format ada di [`README.md`](README.md).

Catatan milestone:

- M10 hanya berisi pekerjaan yang sudah disetujui user (D-241 butir 1 dan 6, D-242). Tidak ada fitur di luar keputusan tercatat.
- **T10.0 (kerapian kode, D-240) sudah selesai.** Microtask lain dikerjakan berurutan sesuai indeks README §6.
- **Inti M10 = Admin berbasis cabang (D-242):**
  - satu akun Admin memegang satu atau lebih cabang, ditetapkan Superadmin;
  - paket izin operasional otomatis, hanya untuk praktik di cabangnya;
  - halaman cabang, dokter, pengguna, dan audit log terbatas cabangnya;
  - **tanpa akses klinis**;
  - Admin tanpa cabang tidak berwenang apa pun.
- **Fakta kode saat M10 ditulis (17 Nov 2026) — keadaan SEBELUM M10, sudah berubah (lihat "Status pelaksanaan" di bawah, `03-system-design.md` §4, `05` §3.8, `11-glossary.md` §3–§4):**
  - `users` tidak punya kaitan ke cabang.
  - Role `admin` tanpa izin bawaan (`database/seeders/RoleAndPermissionSeeder.php`).
  - Aturan lingkup praktik hanya mengenal Superadmin, dokter pemilik, dan asisten ber-assignment aktif:
    - `User::canOperatePractice` (`app/Models/User.php:48-69`);
    - `DoctorBranch::scopeOperableBy` (`app/Models/DoctorBranch.php:20-44`).
  - Turunan aturan itu ikut berubah bila keduanya berubah: `Appointment::scopeOperableBy`, `Patient::scopeVisibleToStaff`, `StaffQueueData`, `StaffDashboardData`, laporan.
  - Menu samping menyembunyikan menu kerja harian dari selain dokter/asisten (`resources/js/components/app-sidebar.tsx:305-353`).
- **Perubahan harapan test lama** hanya boleh karena keputusan D-242 berubah, bukan agar cocok dengan kode.
  - Setiap microtask mendaftar test lama yang harapannya diubah, dengan bentuk "lama → baru" dan dasar keputusannya, di laporan dan catatan jalur [`jalur/m10-catatan.md`](jalur/m10-catatan.md); dipindah ke `08-testing.md` §4 saat MT-T10.8-01 [D-243].
  - Contoh yang sudah diketahui:
    - `tests/Feature/Access/PracticeScopeTest.php:166-176` (Admin = false);
    - `tests/Feature/Database/RoleAndPermissionSeederTest.php:75` (Admin tanpa izin);
    - kasus Admin di `resources/js/components/app-sidebar.test.tsx`;
    - `tests/Feature/Appointments/DashboardEntryTest.php:28-33`;
    - matriks D-220 di `tests/Feature/Admin/UserActionRulesTest.php:56-85`.
  - Admin **tanpa cabang** tetap ditolak di semua test.
- **Rincian teknis** dicatat sebagai **D-244** oleh orchestrator dari hasil MT-T10.1-01, sebelum MT-T10.1-02 dimulai. Rincian itu mencakup:
  - nama tabel penghubung Admin–cabang;
  - cara izin halaman pengelolaan Admin dinyatakan;
  - cara mengaitkan catatan audit dengan cabang.
- Sisa M9 (T9.2–T9.5) ditunda/tidak dikerjakan (D-241 butir 5).

## Eksekusi paralel — jalur M10 [D-243]

- **Tempat kerja:** worktree Orca `feature#m10` (`/Users/rezky/orca/workspaces/toothfairy/feature-m10`), branch jalur `feature-m10`. Jalur M11 dikerjakan bersamaan oleh worker lain.
- **Branch microtask:** dibuat dari `feature-m10` (bukan dari `staging`), nama format `06-code-style.md` §F5, lalu merge `--no-ff` ke `feature-m10`. Di awal microtask, bila `staging` punya commit baru: `git merge --no-ff staging` ke branch jalur (tanpa rebase); konflik dilaporkan ke orchestrator. **Hanya orchestrator** yang menggabungkan ke `staging`. Push dan merge ke `main` dilarang.
- **File milik jalur ini:** model `User`/`Branch`/`DoctorBranch`, migration, seeder, factory; semua Policy kecuali `MedicalFilePolicy`; `routes/*.php`; `app/Providers/*`; `HandleInertiaRequests.php`; `app-sidebar.tsx`; `lang/id/audit-log.php`, `AuditLogResource`; area `admin/users`, `admin/branches`, `admin/doctors`, `admin/audit-log`, `staff/assistants`; `Staff/DashboardController`, `pages/dashboard.tsx`; `tests/Feature/Access/IdorTest.php`.
- **Tambahan milik jalur ini [D-244 butir 7]:** `UserResource`, `DoctorResource`, `BranchResource`, `Staff/PatientController`, `pages/staff/patients/show.tsx`, `types/auth.ts`, `StaffDashboardData`, `config/activitylog.php` + Action audit baru, `lang/id/{users,branches,doctors,assistants}.php`, `app/Http/Requests/Admin/*`, `app/Actions/Admin/*`, `app/Http/Controllers/Admin/*`, `tests/Feature/Admin/*` — kecuali file WhatsApp (milik M11).
- **File milik jalur M11 (dilarang diubah tanpa izin orchestrator):** `QueueAppointmentResource`, `StaffAppointmentDetailResource`, `PatientAppointmentDetailResource`, `StaffQueueData`; `queue-table.tsx`, `components/appointments/staff-appointment-*`; `whatsapp-service/**`, `WhatsappServiceClient`, `WhatsappConnectionController`, `whatsapp-status-card.tsx`, `pages/admin/whatsapp.tsx`; `MedicalFilePolicy`; `bootstrap/app.php` dan halaman galat; `ui/button.tsx`, `ui/input.tsx`; 8 file sisa template (MT-T11.7-01).
- **Dokumen:** `10-decision-log.md`, `09-implementation-plan.md`, `microtask/README.md` hanya diubah orchestrator (usulan lewat `ask`). Dokumen bersama (`03`, `05`, `07`, `08`, `11`, `design/*`, `DESIGN.md`) tidak diubah selama microtask; bukti F2, test lama yang harapannya berubah ("lama → baru" + dasar D-xx), dan kebutuhan perubahan dokumen dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md).
- **File di luar kedua daftar:** tanya orchestrator dulu. Test baru sebaiknya file baru.
- **Database jalur:** development `toothfairy_poli_gigi_wt_m10`, test `toothfairy_poli_gigi_wt_m10_testing`.
- **Perintah test jalur** (ganti perintah Pest §F2):
  ```bash
  sed 's/toothfairy_poli_gigi_testing"/toothfairy_poli_gigi_wt_m10_testing"/g' phpunit.xml > phpunit.lane.xml   # selalu buat ulang dulu
  php artisan test -c phpunit.lane.xml tests/Feature/...                  # test kecil TDD, kapan saja
  # F2 Pest penuh: bergiliran dengan jalur lain
  until mkdir /tmp/toothfairy-f2.lock 2>/dev/null; do sleep 20; done; echo "m10 $(date)" > /tmp/toothfairy-f2.lock/owner
  php artisan test -c phpunit.lane.xml --parallel --testsuite=Unit,Feature,Browser
  php artisan test --testsuite=Concurrency      # phpunit.xml asli, DB bersama (D-110)
  rm -f /tmp/toothfairy-f2.lock/owner && rmdir /tmp/toothfairy-f2.lock   # lepas kunci, juga bila test gagal
  ```
  Pemeriksaan F2 lain (`pint`, `phpstan`, `npm run check`, `types:check`, `npm run test`, service WhatsApp) tidak perlu kunci.
- **Port lokal:** aplikasi 8010, Vite 5183. Sesi WhatsApp klinik (`whatsapp-service/storage/`) tidak boleh disalin ke worktree.

**Status pelaksanaan:** T10.0 selesai (MT-T10.0-01, MT-T10.0-02, MT-T10.0-03). T10.1–T10.4 selesai (jalur M10, digabung ke `staging`). T10.5 dipindah ke jalur M11 (D-249; sedang dikerjakan). T10.6 selesai di jalur M11 (D-247). T10.7 selesai di jalur M11 (D-248). T10.8 (MT-T10.8-01, penyelarasan dokumen M10) selesai di jalur M10; penyelarasan dokumen T10.5 menyusul oleh jalur M11.

---

### MT-T10.0-01 — Kerapian kode backend (refactor tanpa ubah perilaku)

- **Tiket induk:** T10.0
- **Requirement / TC:** D-240 butir 2; `06-code-style.md` A3, B2, B3, B4, B13
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) Bagian A–B; [`03-system-design.md`](../03-system-design.md) bagian walk-in, antrean, notifikasi; [`08-testing.md`](../08-testing.md) §0–§3
- **Pekerjaan:**
  1. Pindahkan transaksi + kunci dari `app/Http/Controllers/Staff/WalkInController.php` (pembuatan pendaftaran walk-in) dan `app/Http/Controllers/Staff/QueueController.php` (panggil pasien berikutnya) ke Action (KataKerja+Objek). Controller hanya memanggil Action.
  2. `app/Http/Controllers/NotificationController.php`: logika tandai dibaca/tandai semua dibaca dipindah ke Action kecil, dengan route model binding bila tidak mengubah respons (404 tetap 404).
  3. `app/Notifications/ManualPasswordResetIssued.php`: konversi zona lewat ClinicClock, bukan `setTimezone(config(...))`. Teks dan nilai keluaran sama persis.
  4. Ganti nama `app/Actions/Admin/DoctorHasUnfinishedAppointments.php` (nama diganti MT-T10.0-01) menjadi nama kata kerja (mis. `CheckDoctorHasUnfinishedAppointments`) beserta semua pemakainya.
  5. `config/auth.php`: hapus broker reset password email lama (`password_reset_tokens`) **hanya bila** terbukti tidak dipakai Fortify/aplikasi; bila dipakai, biarkan dan laporkan.
  6. `tests/Feature/Access/IdorTest.php`: hapus `withoutVite()` yang tidak perlu (3 tempat) tanpa mengubah harapan test.
- **File boleh diubah/dibuat:** file di butir 1–6, Action baru di `app/Actions/**`, test Unit/Feature baru untuk Action baru, dokumen yang menyebut nama kelas/alur yang berubah (`03`, `05`, `06`, `08`)
- **Bergantung pada:** D-240
- **Bukti selesai:** semua test lama hijau tanpa perubahan harapan; F2 penuh hijau; dokumen yang menyebut nama lama diperbarui.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai; bukti di `08-testing.md` §4 MT-T10.0-01.

### MT-T10.0-02 — Kerapian kode tampilan (refactor tanpa ubah perilaku)

- **Tiket induk:** T10.0
- **Requirement / TC:** D-240 butir 2; `06-code-style.md` A2, C1, C4, C6
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) Bagian C; [`DESIGN.md`](../../DESIGN.md); [`design/04-components.md`](../design/04-components.md)
- **Pekerjaan:**
  1. `resources/js/components/sessions/session-options.ts` dan `resources/js/components/queue/queue-options.ts`: format tanggal tampilan memakai `resources/js/lib/format-date.ts` (tambah fungsi helper bila perlu). Teks keluaran sama persis.
  2. Hapus `useCallback`/`useMemo` yang tidak diperlukan di `resources/js/hooks/use-initials.tsx` dan `resources/js/components/visits-history/patient-visit-odontogram.tsx`.
  3. `resources/js/pages/staff/walk-in/create.tsx`: perbaiki dependensi hook agar `eslint-disable` tidak perlu; bila memang perlu, tulis alasannya di komentar.
  4. Hapus komentar usang "menunggu T4.9-02" di `resources/js/components/booking/booking-summary-sheet.tsx`.
  5. `resources/js/components/ui/card.tsx`: samakan default dengan dokumen **hanya bila** semua pemakaian sudah menimpa nilai yang sama (tanpa perubahan tampilan). Bila tidak, biarkan dan laporkan.
- **File boleh diubah/dibuat:** file di butir 1–5, `lib/format-date.ts`, test Vitest terkait (tambah kasus helper bila perlu, tanpa mengubah harapan lama), dokumen yang terdampak
- **Bergantung pada:** MT-T10.0-01
- **Bukti selesai:** Vitest, Browser test, dan F2 penuh hijau tanpa perubahan harapan; tampilan 390/768/1440 tidak berubah.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai; bukti di `08-testing.md` §4 MT-T10.0-02.

### MT-T10.0-03 — Periksa ulang dan selaraskan project_doc setelah T10.0

- **Tiket induk:** T10.0
- **Requirement / TC:** D-240 butir 1–2
- **Baca dulu:** D-237, D-240; laporan MT-T10.0-01/02
- **Pekerjaan:**
  1. Telusuri seluruh `project_doc/**` dan `DESIGN.md`: rujukan ke nama kelas/fungsi/alur yang berubah di MT-T10.0-01/02.
  2. Hapus/beri catatan janji `prefers-reduced-motion` dan token gerak di `design/02-design-tokens.md` §10 dan `design/07-ux-writing-accessibility.md` §5 (D-240 butir 1).
  3. Catat pengecualian yang sudah diputuskan di `06-code-style.md`: `lib/json-post.ts` (C3; D-83, D-204, D-205), `style` variabel CSS `--condition-color` (C2; D-228), contoh B4 (`RescheduleAppointment`, D-131) dan B5 (`authorize()` boleh `Response`).
- **File boleh diubah/dibuat:** `project_doc/**` (kecuali entri D-xx lama), `DESIGN.md` bila ada butir
- **Bergantung pada:** MT-T10.0-02
- **Bukti selesai:** tidak ada rujukan nama lama di `project_doc/`; tabel markdown utuh.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai; bukti: commit dokumen `docs(status): selaraskan indeks dan status T10.0 (MT-T10.0-03)` dan laporan `storage/logs/orca/sync/trace-T10.0-03.md`.

---

### MT-T10.1-01 — Penelusuran: peta perubahan Admin per cabang (baca saja)

- **Tiket induk:** T10.1
- **Requirement / TC:** D-242; PRD §4.2, ACCESS-07, ACCESS-09; TC-36
- **Baca dulu:** D-213, D-220, D-222, D-241, D-242 di [`10-decision-log.md`](../10-decision-log.md); [`03-system-design.md`](../03-system-design.md) §2.2, §4; [`05-backend-schema.md`](../05-backend-schema.md) §3; [`07-security.md`](../07-security.md) §4, §7; [`11-glossary.md`](../11-glossary.md) §3–§4; [`08-testing.md`](../08-testing.md) §0, §2.4
- **Pekerjaan (tidak mengubah file apa pun selain laporan):**
  1. Daftar semua titik yang harus mengenali Admin cabang, dengan file:baris:
     - `canOperatePractice`, `DoctorBranch::scopeOperableBy`, dan semua pemanggilnya;
     - kasus khusus `hasRole('superadmin')` di luar Policy;
     - syarat peran di `app-sidebar.tsx`;
     - `HandleInertiaRequests` (`pendingApprovalsCount`);
     - `PatientPolicy::STAFF_ROLES`;
     - `UpdateUserAccess::ASSIGNABLE_*`;
     - `ListUsers`, `BranchPolicy`, `DoctorPolicy`, `UserPolicy`;
     - `AuditLogController`/`ListAuditLogs`/`AuditLogResource`.
  2. Daftar halaman/aksi klinis yang **harus tetap tertutup** bagi Admin, dan buktikan bahwa penjaganya memakai role, bukan izin:
     - `VisitPolicy`;
     - `MedicalFilePolicy`;
     - delegasi;
     - permintaan perubahan;
     - tab kunjungan di `staff/patients/show`.
  3. **Peta audit → cabang:** setiap pemanggilan `activity('…')` di `app/**`, dengan kolom:
     - log name;
     - event;
     - subject;
     - apakah cabang bisa ditentukan (kolom `branch_id` subject, sesi → cabang, properti `scope.branch_id`, atau tidak bisa).
  4. Usulkan dua cara mengaitkan catatan audit dengan cabang beserta untung-ruginya: (a) kolom cabang yang diisi saat log ditulis; (b) diturunkan saat dibaca. Sertakan perlakuan catatan lama.
  5. Usulkan nama tabel penghubung Admin–cabang dan kolomnya, mengikuti konvensi `05-backend-schema.md` §1 dan glossary.
  6. Usulkan cara menyatakan izin halaman pengelolaan Admin: memakai izin yang ada (`branches.manage`, `users.manage`, `audit-log.view`) dengan lingkup di Policy, **atau** izin baru. Sebut dampak masing-masing ke menu samping dan test.
  7. Daftar test lama yang harapannya berubah karena D-242 (file:baris, harapan lama → baru).
- **File boleh diubah/dibuat:** hanya `storage/logs/orca/sync/trace-T10.1-01.md`
- **Bergantung pada:** MT-T10.0-03
- **Bukti selesai:** laporan butir 1–7 lengkap dengan file:baris. Orchestrator mencatat **D-244** (rincian teknis) dari laporan ini. Bila ada pilihan yang mengubah perilaku untuk user, orchestrator menanyakannya ke user dulu.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (penelusuran baca saja); laporan `storage/logs/orca/sync/trace-T10.1-01.md`; hasilnya menjadi D-244.

### MT-T10.1-02 — Tabel penghubung Admin–cabang dan paket izin role Admin

- **Tiket induk:** T10.1
- **Requirement / TC:** D-242 butir 1–2, D-244; ACCESS-09
- **Baca dulu:** D-242, D-244; laporan `storage/logs/orca/sync/trace-T10.1-01.md`; [`05-backend-schema.md`](../05-backend-schema.md) §1, §3, §6; [`11-glossary.md`](../11-glossary.md) §3–§4
- **Pekerjaan:**
  1. Test lebih dulu:
     - test skema tabel penghubung (nama dan kolom sesuai D-244, unik per pasangan Admin–cabang);
     - relasi model;
     - harapan seeder baru: role `admin` mendapat `appointments.manage`, `patients.manage`, `patients.move-account`, `schedules.manage`, `queue.manage`, `reports.view`, `reports.export`, ditambah izin halaman pengelolaan bila D-244 memilih izin yang ada. Harapan lama di `RoleAndPermissionSeederTest.php:75` diubah dengan dasar D-242.
     - Seeder ulang tetap tidak menghapus izin manual (test baris 110-115).
  2. Migration + model + relasi (`User` ↔ `Branch`) sesuai D-244. Melepas kaitan Admin–cabang boleh menghapus baris penghubung (bukan data medis) dan wajib diaudit (dikerjakan MT-T10.2-01).
  3. `RoleAndPermissionSeeder`: paket izin role `admin`.
  4. `DemoDataSeeder` (local/testing): satu akun Admin demo yang terhubung ke satu cabang demo, mengikuti pola akun demo yang ada (D-88, D-206).
- **File boleh diubah/dibuat:** migration baru di `database/migrations/`, `app/Models/User.php`, `app/Models/Branch.php`, model penghubung bila D-244 memintanya, `database/seeders/RoleAndPermissionSeeder.php`, `database/seeders/DemoDataSeeder.php`, `database/factories/UserFactory.php` (state `adminOf(...)`), test skema/seeder terkait, `05-backend-schema.md`, `11-glossary.md` §3–§4 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.1-01 dan D-244
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; daftar harapan test lama yang diubah (lama → baru, dasar D-242).**
- **Blokir:** Siap (D-244 tercatat 17 Nov 2026)
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; tuangan dokumen `03` §4, `05` §3.8/§6, `07` §4 butir 10–11, `11` §3–§4.

### MT-T10.1-03 — Aturan lingkup praktik mengenali Admin cabang

- **Tiket induk:** T10.1
- **Requirement / TC:** D-242 butir 1–2; ACCESS-07; TC-36
- **Baca dulu:** D-242, D-244; laporan MT-T10.1-01; [`03-system-design.md`](../03-system-design.md) §4; [`07-security.md`](../07-security.md) §4
- **Pekerjaan:**
  1. Test lebih dulu:
     - `PracticeScopeTest`:
       - Admin dengan cabang → boleh untuk praktik aktif di cabangnya;
       - Admin dengan cabang → tidak boleh untuk cabang lain, cabang nonaktif, atau pasangan dokter–cabang nonaktif;
       - Admin **tanpa cabang** → tidak boleh;
       - harapan lama baris 166-176 diubah dengan dasar D-242.
     - `DoctorBranch::operableBy`: Admin hanya mendapat praktik cabangnya, dan tidak mendapat apa pun tanpa izin yang diminta.
     - Dataset `IdorTest`: Admin cabang lain mendapat 404 pada route persetujuan, detail/batal/ubah jadwal pendaftaran, antrean, sesi, jadwal, pengecualian jadwal, pasien petugas, dan toleransi dokter.
     - Test bahwa Admin cabang **tetap ditolak** di kunjungan, catatan medis, odontogram, lampiran, delegasi, dan permintaan perubahan.
  2. Ubah `User::canOperatePractice` dan `DoctorBranch::scopeOperableBy`.
     - Kasus Superadmin, dokter, dan asisten tidak berubah.
     - Aturan "dokter harus aktif kecuali Superadmin" pada persetujuan/antrean tetap berlaku untuk Admin.
  3. Periksa turunan yang ikut berubah (`Appointment::scopeOperableBy`, `Patient::scopeVisibleToStaff`, laporan, dashboard, `HandleInertiaRequests`) dan buktikan dengan test.
- **File boleh diubah/dibuat:** `app/Models/User.php`, `app/Models/DoctorBranch.php`, Policy/Request terkait bila laporan MT-T10.1-01 menunjukkan perlu, `tests/Feature/Access/*`, test Feature terkait, `03-system-design.md` §4, `07-security.md` §4 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.1-02
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; dataset IDOR baru tercantum; daftar harapan test lama yang diubah.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; `03` §4 butir 2, `07` §4 butir 10.

### MT-T10.2-01 — Backend: Superadmin menetapkan cabang Admin

- **Tiket induk:** T10.2
- **Requirement / TC:** D-242 butir 1–2; ACCESS-08, ACCESS-09; OPS-05
- **Baca dulu:** D-213, D-220, D-242, D-244; [`03-system-design.md`](../03-system-design.md) §2.2 (kontrak `admin/users`); [`07-security.md`](../07-security.md) §7
- **Pekerjaan:**
  1. Test lebih dulu, pada `PUT admin/users/{user}/access` dan Resource:
     - cabang wajib minimal satu saat role `admin` dipilih, hanya cabang aktif yang ada;
     - role `admin` dicabut → kaitan cabang dilepas;
     - izin langsung tidak lagi diberikan kepada akun Admin (D-242 butir 2): kotak izin tidak berlaku dan izin langsung lama akun itu dilepas saat disimpan;
     - perubahan dicatat di log `access` / `update_user_access` dengan nilai cabang sebelum/sesudah;
     - `AdminUserResource` mengirim cabang Admin;
     - hanya Superadmin (aturan D-213 tetap).
  2. Ubah `UpdateUserAccessRequest`, `UpdateUserAccess`, `AdminUserResource`, label properti di `lang/id/audit-log.php` dan aturan tampil di `AuditLogResource`.
- **File boleh diubah/dibuat:** `app/Http/Requests/Admin/UpdateUserAccessRequest.php`, `app/Actions/Admin/UpdateUserAccess.php`, `app/Http/Resources/AdminUserResource.php`, `app/Http/Controllers/Admin/UserController.php` (opsi cabang), `lang/id/audit-log.php`, `app/Http/Resources/AuditLogResource.php`, `tests/Feature/Admin/UserAccessManagementTest.php` dan test terkait, `03-system-design.md` §2.2 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.1-03
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; kontrak `03` §2.2 "Admin cabang di `admin/users`", `05` §3.8 (migration P8).

### MT-T10.2-02 — Tampilan: pilihan cabang Admin di sheet akses pengguna

- **Tiket induk:** T10.2
- **Requirement / TC:** D-242 butir 1
- **Baca dulu:** D-242; [`DESIGN.md`](../../DESIGN.md); [`design/06-screens.md`](../design/06-screens.md) baris `admin/users`; [`design/04-components.md`](../design/04-components.md); [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md)
- **Pekerjaan:**
  1. Test lebih dulu: Vitest `user-access-sheet.test.tsx`, Browser `UserAccessManagementFlowTest`.
  2. `user-access-sheet.tsx`:
     - kotak centang "Cabang" muncul saat role Admin dicentang;
     - galat bila kosong;
     - kotak izin tambahan tidak tampil untuk Admin.
  3. `user-table.tsx`: chip cabang untuk akun Admin.
  4. Perbarui baris `admin/users` di `design/06-screens.md` (teks persis).
- **File boleh diubah/dibuat:** `resources/js/components/admin/user-access-sheet.tsx`, `user-table.tsx`, `user-options.ts`, test Vitest/Browser terkait, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.2-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; teks `design/06` (`admin/users`) dan `design/07` §4.

### MT-T10.3-01 — Backend: area kerja harian untuk Admin cabang

- **Tiket induk:** T10.3
- **Requirement / TC:** D-242 butir 2; BOOK-14..17, QUEUE-*, SCHED-*, REPORT-*; TC-36
- **Baca dulu:** D-128, D-242, D-244; laporan MT-T10.1-01; [`03-system-design.md`](../03-system-design.md) §2.2, §5
- **Pekerjaan:**
  1. Test Feature per area, untuk Admin cabangnya (boleh, data hanya cabangnya), Admin cabang lain (404/kosong), dan Admin tanpa cabang (403/kosong):
     - dashboard staf;
     - persetujuan;
     - detail/batal/ubah jadwal pendaftaran;
     - walk-in (pencarian identitas pasien tetap seluruh klinik, D-128);
     - antrean dan polling antrean;
     - sesi;
     - jadwal dan pengecualian;
     - toleransi dokter;
     - pasien petugas (identitas, pindah akun, reset password pasien);
     - laporan dan ekspor.
  2. Perbaiki titik yang tidak ikut berubah otomatis dari MT-T10.1-03, misalnya pilihan filter dokter/cabang dan validasi filter di `AppointmentApprovalIndexRequest`, `ReportIndexRequest`, `SessionController`, `PracticeScheduleController`.
  3. Halaman `staff/patients/show` untuk Admin tidak memuat data klinis (kunjungan, catatan, lampiran). Buktikan dengan test.
- **File boleh diubah/dibuat:** Controller/Request/Support/Resource di area yang disebut, test Feature terkait, `03-system-design.md` §2.2 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.2-02
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; kontrak `03` §2.2 (`can_view_clinical`, `late_tolerance_applies_to_other_branches`).

### MT-T10.3-02 — Tampilan: menu samping dan halaman untuk Admin cabang

- **Tiket induk:** T10.3
- **Requirement / TC:** D-242 butir 2
- **Baca dulu:** D-242; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md); [`design/06-screens.md`](../design/06-screens.md)
- **Pekerjaan:**
  1. Test lebih dulu:
     - Vitest `app-sidebar.test.tsx`: Admin cabang melihat Persetujuan, Dashboard, Daftar walk-in, Antrean, Pasien, Jadwal, Sesi, Laporan;
     - Admin tanpa cabang tidak melihatnya;
     - menu Dokter (Asisten, Delegasi) tetap khusus dokter;
     - harapan lama kasus Admin diubah dengan dasar D-242;
     - Browser: alur Admin cabang.
  2. `app-sidebar.tsx`: syarat peran menu kerja harian ditambah Admin yang punya cabang. Bila perlu, data "punya cabang" dikirim dari shared props.
  3. Tab/komponen klinis di halaman pasien petugas tidak tampil untuk Admin.
- **File boleh diubah/dibuat:** `resources/js/components/app-sidebar.tsx`, `app/Http/Middleware/HandleInertiaRequests.php` dan `UserResource` bila perlu, komponen halaman pasien petugas terkait, test Vitest/Browser/Feature terkait, `design/03-layout-navigation.md`, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.3-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; menu persis di `design/03` §2.1 "Menu Admin cabang".

### MT-T10.4-01 — Cabang: Admin mengubah cabangnya + audit tambah/ubah cabang

- **Tiket induk:** T10.4
- **Requirement / TC:** D-241 butir 1 (OQ-31), D-242 butir 3a; OPS-05; TC-36
- **Baca dulu:** D-76, D-77, D-242, D-244; [`07-security.md`](../07-security.md) §7; pola audit `app/Actions/Admin/UpdateToothCondition.php` (lewati bila tidak ada perubahan; `before`/`after`)
- **Pekerjaan:**
  1. Test lebih dulu:
     - `CreateBranch`/`UpdateBranch` menulis audit log baru `branches` (event `create_branch`/`update_branch`, `causedBy` pelaku, `performedOn` cabang, `before`/`after` untuk nama, alamat, zona waktu, status). Tidak ada log bila tidak ada perubahan.
     - Label log/aksi/objek "Cabang" dan properti di `lang/id/audit-log.php`, aturan tampil di `AuditLogResource`. Filter jenis log menerima `branches`.
     - Admin melihat hanya cabangnya, boleh mengubah nama dan alamat cabangnya.
     - Admin tidak boleh membuat cabang dan tidak boleh mengubah zona waktu/status (tetap Superadmin).
     - Dataset IDOR "Admin cabang lain → 404".
  2. Ubah `BranchPolicy`, `BranchController` (meneruskan pelaku), `CreateBranch`, `UpdateBranch` (transaksi + audit).
  3. Tampilan `admin/branches`:
     - Admin tidak melihat "Tambah cabang";
     - form ubah untuk Admin hanya nama dan alamat;
     - perbarui `design/06-screens.md`.
- **File boleh diubah/dibuat:** `app/Policies/BranchPolicy.php`, `app/Http/Controllers/Admin/BranchController.php`, `app/Actions/Admin/CreateBranch.php`, `UpdateBranch.php`, Request cabang terkait, `lang/id/audit-log.php`, `app/Http/Resources/AuditLogResource.php`, halaman/komponen `admin/branches`, `tests/Feature/Admin/BranchManagementTest.php`, `tests/Browser/BranchManagementFlowTest.php`, `IdorTest.php`, `07-security.md` §7, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.3-02
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; kontrak `03` §2.2 "Admin cabang di `admin/branches`". Penahanan sementara menu/halaman Dokter diganti di MT-T10.4-02.

### MT-T10.4-02 — Dokter: Admin mengatur praktik dokter di cabangnya

- **Tiket induk:** T10.4
- **Requirement / TC:** D-242 butir 3b; D-222 butir 1; OPS-07; TC-36
- **Baca dulu:** D-222, D-242, D-244; `app/Actions/Admin/UpdateDoctorBranches.php` dan `CheckDoctorHasUnfinishedAppointments`
- **Pekerjaan:**
  1. Test lebih dulu:
     - Admin melihat hanya dokter yang praktik di cabangnya.
     - Admin bisa menonaktifkan/mengaktifkan praktik dokter **di cabangnya saja** (`doctor_branches.is_active`).
     - Penolakan sama dengan D-222 butir 1: masih ada jadwal rutin aktif atau pendaftaran belum selesai di cabang itu.
     - Perubahan diaudit (log `access`).
     - Admin tidak boleh menambah dokter, mengubah status dokter global, atau menghubungkan cabang baru.
     - Dataset IDOR "Admin cabang lain → 404".
  2. `DoctorPolicy` + Action/route sesuai D-244. Pakai ulang aturan penolakan yang ada, jangan menyalin logika.
  3. Tampilan `admin/doctors` untuk Admin: daftar terbatas dan aksi "aktif/nonaktif di cabang ini"; perbarui `design/06-screens.md`.
- **File boleh diubah/dibuat:** `app/Policies/DoctorPolicy.php`, `app/Http/Controllers/Admin/DoctorController.php`, Action/Request dokter terkait, halaman/komponen `admin/doctors`, test Feature/Browser/Vitest terkait, `IdorTest.php`, `03-system-design.md` §2.2, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.4-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; kontrak `03` §2.2 "Admin cabang di `admin/doctors`".

### MT-T10.4-03 — Pengguna: Admin mengurus akun dokter dan asisten cabangnya

> **[D-248]** Mulai setelah T10.7 (jalur M11) digabung ke `staging` dan ditarik ke `feature-m10`.

- **Tiket induk:** T10.4
- **Requirement / TC:** D-242 butir 3c; D-213, D-220 butir 1; ACCESS-08; TC-36
- **Baca dulu:** D-213, D-220, D-242, D-244; `app/Policies/UserPolicy.php`; `app/Actions/Admin/ListUsers.php`
- **Pekerjaan:**
  1. Test lebih dulu:
     - `admin/users` untuk Admin hanya memuat akun dokter yang praktik di cabangnya dan asisten dengan assignment aktif di cabangnya.
     - Admin boleh reset password dan nonaktif/aktifkan akun itu.
     - Admin tidak boleh terhadap akun Admin lain, Superadmin mana pun, akun di luar cabangnya, atau akun sendiri.
     - Ubah role & izin serta membuat akun tetap Superadmin.
     - Matriks D-220 di `UserActionRulesTest.php` diperbarui (lama → baru, dasar D-242).
     - Dataset IDOR.
  2. Ubah `UserPolicy`, `ListUsers`, `AdminUserResource` (flag aksi), dan menu baris `user-table.tsx`.
- **File boleh diubah/dibuat:** `app/Policies/UserPolicy.php`, `app/Actions/Admin/ListUsers.php`, `app/Http/Resources/AdminUserResource.php`, `app/Http/Controllers/Admin/UserController.php`, komponen `admin/users` terkait, test Feature/Browser/Vitest terkait, `IdorTest.php`, `03-system-design.md` §2.2, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.4-02
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; kontrak `03` §2.2 "Admin cabang di `admin/users`".

### MT-T10.4-04 — Audit log per cabang untuk Admin

- **Tiket induk:** T10.4
- **Requirement / TC:** D-242 butir 3d; PRD §12.5; D-218
- **Baca dulu:** D-218, D-220, D-242, D-244; peta audit → cabang di laporan MT-T10.1-01; [`07-security.md`](../07-security.md) §7
- **Pekerjaan:**
  1. Ajukan rancangan teknis (sesuai D-244) ke orchestrator lewat ask **sebelum** menulis kode. Rancangan memuat:
     - migration;
     - titik penulisan log yang diubah;
     - perlakuan catatan lama.
  2. Test lebih dulu:
     - Admin hanya melihat catatan yang berkaitan dengan cabangnya.
     - Admin tidak pernah melihat log `medical-records`/`medical-files`; pilihan filter jenis log untuk Admin tidak memuatnya.
     - Catatan tanpa cabang tidak tampil untuk Admin.
     - Superadmin tetap melihat semua.
     - Admin tanpa cabang ditolak.
  3. Implementasi sesuai rancangan yang disetujui.
- **File boleh diubah/dibuat:** sesuai rancangan yang disetujui orchestrator; selalu termasuk `app/Http/Requests/Admin/IndexAuditLogRequest.php`, `app/Actions/Admin/ListAuditLogs.php` (nama Action ikut kode), `app/Http/Controllers/Admin/AuditLogController.php`, test Feature/Browser terkait, `05-backend-schema.md`, `07-security.md` §7 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.4-03
- **Bukti selesai: rancangan disetujui; test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Tanya dulu (rancangan teknis ditinjau orchestrator sebelum kode)
- **Status pelaksanaan:** selesai (jalur M10); bukti `08-testing.md` §4 "Jalur M10"; kontrak `03` §2.2 (audit log), `05` §3.9, `07` §7 "Audit per cabang untuk Admin".

### MT-T10.5-01 — Backend: pembatalan undangan asisten dan batas percobaan kode

> **[D-249]** Dikerjakan oleh **jalur M11**; catatan bukti di [`jalur/m11-catatan.md`](jalur/m11-catatan.md).

- **Tiket induk:** T10.5
- **Requirement / TC:** D-241 butir 1, D-242 butir 5, D-238 butir 1; PRD §12.1; ACCESS-03; TC-12, TC-36
- **Baca dulu:** D-83, D-238, D-241, D-242; `app/Policies/DoctorAssistantInvitePolicy.php`; `app/Actions/Assistants/RevokeAssistantInvite.php`; limiter di `app/Providers/FortifyServiceProvider.php`
- **Pekerjaan:**
  1. Test lebih dulu:
     - `DELETE staff/assistant-invites/{invite}` boleh untuk dokter pemilik, Admin yang memegang cabang undangan, dan Superadmin;
     - ditolak untuk asisten (403), dokter lain dan Admin cabang lain (404);
     - aturan undangan (tertunda, belum kedaluwarsa, belum habis) tetap;
     - audit mencatat pelaku;
     - pengalihan sesudah batal sesuai asal halaman.
     - Membuat undangan tetap hanya dokter pemilik.
     - `POST staff/assistant-invites/accept` dibatasi **5 percobaan per menit per akun**, teks galat mengikuti pola throttle yang ada.
     - Perbarui dataset IDOR `route undangan asisten berparameter`.
  2. Daftar undangan tertunda per dokter untuk Admin/Superadmin. Ajukan kontrak route/props ke orchestrator lewat ask sebelum menulis kode; route berparameter baru menambah dataset IDOR.
  3. Ubah Policy, Controller, dan limiter + middleware route.
- **File boleh diubah/dibuat:** `app/Policies/DoctorAssistantInvitePolicy.php`, `app/Http/Controllers/Staff/AssistantInviteController.php`, `app/Http/Requests/**/RevokeAssistantInviteRequest.php`, `app/Actions/Assistants/RevokeAssistantInvite.php`, `app/Providers/FortifyServiceProvider.php`, `routes/staff.php`, `routes/admin.php` (bila kontrak disetujui), test Feature terkait, `IdorTest.php`, `03-system-design.md` §2.2/§5.5, `07-security.md` §2 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.4-04
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Siap
- **Status pelaksanaan:** dipindah ke jalur M11 (D-249); status dan tuangan dokumen dicatat jalur M11.

### MT-T10.5-02 — Tampilan: tombol batalkan undangan

> **[D-249]** Dikerjakan oleh **jalur M11**; catatan bukti di [`jalur/m11-catatan.md`](jalur/m11-catatan.md).

- **Tiket induk:** T10.5
- **Requirement / TC:** D-237 butir 4, D-241 butir 1
- **Baca dulu:** D-241, D-242; [`design/06-screens.md`](../design/06-screens.md) baris `staff/assistants` dan `admin/doctors`; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md)
- **Pekerjaan:**
  1. Test lebih dulu: Vitest + Browser.
  2. `staff/assistants/index.tsx`, tabel Undangan:
     - aksi "Batalkan undangan" dengan dialog konfirmasi, hanya untuk undangan yang masih bisa dibatalkan;
     - hapus komentar "cabut undangan belum punya tombol".
  3. `admin/doctors`: aksi "Undangan asisten" per dokter. Sheet daftar undangan tertunda dengan tombol "Batalkan" untuk Admin cabang/Superadmin, sesuai kontrak MT-T10.5-01.
  4. Perbarui `design/06-screens.md` (teks persis).
- **File boleh diubah/dibuat:** `resources/js/pages/staff/assistants/index.tsx`, komponen `resources/js/components/assistants/*`, halaman/komponen `admin/doctors`, test Vitest/Browser terkait, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.5-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** dipindah ke jalur M11 (D-249); status dan tuangan dokumen dicatat jalur M11.

### MT-T10.6-01 — Halaman pertama setelah login: Admin dan akun tanpa role

> **[D-247]** Dikerjakan oleh **jalur M11** (worktree `feature#m11`); catatan bukti di [`jalur/m11-catatan.md`](jalur/m11-catatan.md). Jalur M10 melewati microtask ini dan tidak menyentuh file-filenya.

- **Tiket induk:** T10.6
- **Requirement / TC:** OQ-28, D-241 butir 1, D-242 butir 1
- **Baca dulu:** D-241, D-242; `app/Http/Controllers/Staff/DashboardController.php:22-35`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md); [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md)
- **Pekerjaan:**
  1. Test lebih dulu, Feature `DashboardEntryTest` + Browser:
     - Admin dengan cabang → dashboard staf cabangnya.
     - Admin tanpa cabang → halaman keterangan "Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin."
     - Akun tanpa role → "Akun Anda belum memiliki peran. Hubungi Superadmin."
     - Role lain tidak berubah.
     - Harapan lama baris 28-33 diubah dengan dasar D-241.
  2. Ganti halaman `resources/js/pages/dashboard.tsx` bawaan starter kit dengan halaman keterangan, memakai layout yang ada dan token desain. Hapus `PlaceholderPattern` bila tidak dipakai lagi di mana pun (cek import dan test).
  3. Tambahkan baris halaman ke `design/06-screens.md` (teks persis). Halaman ini sudah disetujui D-241.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/DashboardController.php`, `resources/js/pages/dashboard.tsx` (atau pengganti), komponen placeholder bila tak terpakai, test Feature/Browser/Vitest terkait, `design/06-screens.md`, `03-system-design.md` §2.2 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.5-02
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai di jalur M11 (D-247); bukti `08-testing.md` §4 "Jalur M11".

### MT-T10.7-01 — Backend: Superadmin mengganti nomor HP akun nonaktif

> **[D-248]** Dikerjakan oleh **jalur M11**; catatan bukti di [`jalur/m11-catatan.md`](jalur/m11-catatan.md).

- **Tiket induk:** T10.7
- **Requirement / TC:** D-237 butir 2; DL-20; AUTH-14; D-218, D-220
- **Baca dulu:** D-218, D-220, D-237; `app/Actions/Auth/ChangePhone.php`; [`07-security.md`](../07-security.md) §2.2, §7; [`05-backend-schema.md`](../05-backend-schema.md) §3.1
- **Pekerjaan:**
  1. Test lebih dulu: route baru di grup `admin/users` (nama mengikuti konvensi route yang ada).
     - Hanya Superadmin (role `superadmin` + `users.manage`).
     - Target harus berstatus nonaktif, bukan akun sendiri, bukan Superadmin utama.
     - Nomor baru divalidasi dan dinormalisasi seperti pendaftaran, unik global (DL-20). Alasan wajib.
     - Dalam satu transaksi: `users.phone` dan profil pasien `Self` milik akun ikut berubah (pola `ChangePhone`).
     - Diaudit di log `auth`. Nilai nomor di audit mengikuti aturan tampil yang ada untuk `change_phone`.
     - Nomor lama bebas dipakai mendaftar.
     - Dataset IDOR.
  2. Action baru (nama kata kerja, glossary), Request, Policy ability, dan flag `can_change_phone` di `AdminUserResource`.
- **File boleh diubah/dibuat:** Action baru di `app/Actions/Admin/`, Request baru, `app/Policies/UserPolicy.php`, `app/Http/Controllers/Admin/UserController.php` (tanpa controller WhatsApp/lainnya, D-243), `routes/admin.php`, `app/Http/Resources/AdminUserResource.php`, `lang/id/audit-log.php` bila perlu, test Feature terkait, `IdorTest.php`, `03-system-design.md` §2.2, `07-security.md` §7 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.6-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai di jalur M11 (D-248); bukti `08-testing.md` §4 "MT-T10.7-01 dan MT-T10.7-02".

### MT-T10.7-02 — Tampilan: menu "Ganti nomor HP" di halaman Pengguna

> **[D-248]** Dikerjakan oleh **jalur M11**; catatan bukti di [`jalur/m11-catatan.md`](jalur/m11-catatan.md).

- **Tiket induk:** T10.7
- **Requirement / TC:** D-237 butir 2; D-220 butir 3
- **Baca dulu:** D-220, D-237; [`design/06-screens.md`](../design/06-screens.md) baris `admin/users`; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md)
- **Pekerjaan:**
  1. Test lebih dulu: Vitest + Browser.
  2. Menu baris "Ganti nomor HP" di `user-table.tsx`, hanya bila `can_change_phone`.
  3. Sheet berisi nomor baru dan alasan, dengan petunjuk "Jangan menulis NIK, alamat, atau data medis." (D-220 butir 3), galat di bawah field, dan toast.
  4. Perbarui `design/06-screens.md`.
- **File boleh diubah/dibuat:** komponen halaman Pengguna di `resources/js/components/admin/` (`user-*`; bukan `whatsapp-status-card.tsx`, D-243), test Vitest/Browser terkait, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m10-catatan.md`](jalur/m10-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T10.7-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Siap
- **Status pelaksanaan:** selesai di jalur M11 (D-248); bukti `08-testing.md` §4 "MT-T10.7-01 dan MT-T10.7-02".

### MT-T10.8-01 — Periksa ulang dan selaraskan project_doc setelah M10

- **Tiket induk:** T10.8
- **Requirement / TC:** D-241, D-242, D-244
- **Baca dulu:** laporan MT-T10.1-01..MT-T10.7-02; catatan jalur [`jalur/m10-catatan.md`](jalur/m10-catatan.md)
- **Pekerjaan:**
  0. **[D-243]** Tunggu aba-aba orchestrator: penyelarasan dokumen dikerjakan bergiliran dengan MT-T11.9-01. Tarik `staging` ke branch jalur dulu, lalu tuangkan seluruh isi catatan jalur M10 (bukti F2 ke `08-testing.md` §4, perubahan harapan test, kebutuhan perubahan `03`/`05`/`07`/`11`/`design/*`) ke dokumen bersama. Status di `09`, README, dan decision log tetap diubah orchestrator.
  1. Telusuri `project_doc/**` dan `DESIGN.md` untuk kalimat yang masih menyebut Admin global/tanpa lingkup, undangan hanya dokter, atau halaman dashboard kosong:
     - PRD (cukup tanda "[diubah D-xx]");
     - `03` §2.2/§4/§5.5;
     - `05` §3;
     - `07` §4/§7;
     - `08` §2.4/§4;
     - `design/03`, `design/06`;
     - glossary §3–§4.
  2. Perbarui status M10 di `m10-fase-2.md`; usulkan teks status untuk `09-implementation-plan.md` dan indeks README ke orchestrator (D-243).
- **File boleh diubah/dibuat:** `project_doc/**` (kecuali isi entri D-xx lama; cukup anotasi), `DESIGN.md` bila ada butir
- **Bergantung pada:** MT-T10.7-02
- **Bukti selesai:** tidak ada rujukan yang bertentangan dengan D-242; tabel markdown utuh.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai (jalur M10, branch `docs/t10-8-01-selaraskan-dokumen-m10`); seluruh catatan jalur M10 (T10.1–T10.4) dituangkan ke `01`, `03`, `05`, `07`, `08`, `11`, `design/03`, `design/06`, `design/07`; T10.5–T10.7 tidak ditulis di sini (dokumennya milik jalur M11).
