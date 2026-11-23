# Catatan jalur M13-B (T13.2) [D-243, D-266..D-268]

Diisi oleh worker jalur B. Kebutuhan perubahan dokumen yang bukan milik jalur B dituangkan jalur G (T13.7).

## MT-T13.2-01 — Test merah walk-in dokter

- **Branch / commit:** `test/t13-2-01-walk-in-dokter-merah`, commit `ff81c44` (digabung ke `feature/m13-b` bersama MT-02).
- **Test merah lebih dulu:** `tests/Feature/Appointments/WalkInRoleGateTest.php` (baru, 38 test; 13 gagal: dokter menerima 200/201 bukan 403 pada halaman walk-in, mode ubah jadwal, cari pasien, simpan walk-in, POST ubah jadwal; `Property [auth.user.can_walk_in] does not exist`; `can_reschedule` true untuk dokter; 25 lulus = penjaga asisten/Admin cabang/Superadmin/Admin tanpa cabang/dokter + asisten/`walk-in/accounts` dokter yang harus tetap hijau). `SharedPropsTest` 1 gagal (kunci `can_walk_in`). Vitest: 7 gagal (`app-sidebar`, `app-sidebar-nested`, `staff/patients/index`). Browser: 3 gagal (test dokter baru). Log: `storage/logs/orca/m13-m12b/mt01-red-*.log`.
- **Test lama yang harapannya berubah (dasar D-266, D-267 a):**
  - `tests/Feature/Appointments/WalkInTest.php` `beforeEach`: aktor `$this->staff` = dokter "Petugas Rina" → asisten "Petugas Rina" dari dokter yang sama (`$this->doctorUser` menyimpan akun dokter); `Role::findByName('doctor')->revokePermissionTo('schedules.manage')` → `Role::findByName('assistant')->…` (maksud sama: walk-in tidak butuh izin jadwal).
  - `RescheduleAppointmentTest.php`: `$this->registrar` (asisten) menggantikan `$this->staff` (dokter) hanya pada ubah jadwal staf (POST `staff.appointments.reschedule`, Action `RescheduleAppointment` `byStaff`, GET walk-in mode ubah jadwal) dan penegasan aktor/`approved_by`/`cancelled_by`/audit pada test itu; setuju/tolak tetap dokter.
  - `StaffAppointmentShowTest.php` (Feature): `$this->registrar` dipakai pada test yang menegaskan `can_reschedule` true; `staffShowPage(..., $this->registrar)`.
  - `PendingRescheduleAlertFlagTest.php`: test "tanpa permintaan ubah jadwal … can_reschedule tidak berubah" memakai `$this->registrar` untuk Resource petugas.
  - `IdorTest.php`: ubah jadwal petugas dan GET walk-in mode ubah jadwal: dokter tanpa praktik → Admin cabang lain (tetap 404 luar scope); walk-in body dan filter: dokter → asisten dari praktik sendiri (tetap 404).
  - `SharedPropsTest.php`: `auth.user` persis ditambah `'can_walk_in' => false` (pasien).
  - Browser: `StaffWalkInCreateTest` login dokter "Rina Wijaya" → asisten "Rina Wijaya" (dokter drg. Rina Wijaya); `StaffPatientIndexTest` test pertama, `StaffPatientShowTest` tiga test, `StaffAppointmentShowTest` tiga test ubah jadwal → aktor asisten (fixture dokter dipertahankan untuk test lain); test dokter baru ditambahkan pada tiga berkas itu.
  - Vitest: `app-sidebar.test.tsx` blok "Daftar walk-in": `doctor/assistant + dua izin` → `assistant/admin + can_walk_in`; dihapus test "tanpa kedua izin (%s) tidak tampil" (digantikan "tanpa can_walk_in" karena izin kini dihitung server); Antrean `doctor/assistant` → `assistant/admin`; test Admin cabang diberi `can_walk_in: true`. `app-sidebar-nested.test.tsx`: akun DOCTOR `can_walk_in: false` dan tanpa `nav-walk-in` (8 → 11 item); lainnya `can_walk_in: true`. `staff/patients/index.test.tsx`: fixture `can_walk_in: true`; kasus "tidak berhak" memakai dokter (izin lengkap, `can_walk_in: false`).
  - Tidak terdampak: `CreateWalkInAppointmentTest` (Action tidak digerbang peran), `AdminBranchWorkAreasTest`/`AdminBranchWorkAreasFlowTest` (Admin cabang; hijau), `InactivePracticeBookingTest` (Superadmin), `staff-appointment-actions.test.tsx` (React sudah hanya membaca `can_reschedule`).

## MT-T13.2-02 — Gerbang peran dan prop kemampuan

- **Branch / commit:** `feat/t13-2-02-gerbang-peran-dokter`, commit `151dc29`; merge ke `feature/m13-b` `9d09278`.
- **Berkas:** `User::isClinicalOnlyDoctor()` (sumber peran tunggal), `PatientPolicy` (`viewAccountSearch`, `searchAccounts`, `viewWalkIn` bergerbang peran, `searchWalkIn`), `AppointmentPolicy::rescheduleForStaff`, `SearchWalkInAccountsRequest`, `UserResource` (`can_walk_in`), `StaffAppointmentDetailResource` (`can_reschedule` memuat Policy), `types/auth.ts`, `nav-groups.ts`, `pages/staff/patients/{index,show}.tsx` (hanya sumber `canWalkIn`).
- **Keputusan pelaksanaan (D-268):** (1) `walk-in/accounts` tidak digerbang peran: dipakai dialog Pindahkan/Tautkan akun di `staff/patients/show` (`account-transfer-dialog.tsx` → `AccountPicker`); dikunci test "dokter tetap memakai walk-in/accounts". (2) Dokter murni = `doctor` tanpa `assistant`/`admin`/`superadmin`: akun ganda tetap memegang tugas peran lain. (3) 403 untuk dokter. (4) `createForStaff` (Policy pasien dan janji) tidak diubah karena dipakai Action lain; gerbang di pintu masuk (`viewWalkIn`, `rescheduleForStaff`).
- **Superadmin (dipertahankan persis):** `can_walk_in` true → tombol di halaman Pasien tampil (seperti sebelumnya); menu tidak tampil karena menu mensyaratkan peran harian (`canDailyWork`). Ketidakkonsistenan ini lama dan **tidak diperbaiki**; usulan: putuskan terpisah apakah Superadmin perlu menu atau tombolnya disembunyikan.
- **Pembuktian hijau:** Pest sempit 1.350 hijau (Appointments, Access, Ui, Patients, Requests); Browser 5 berkas 61 hijau (setelah `npm run build`); Vitest 4 berkas 148 hijau; `types:check`, `vp check`, Pint, PHPStan hijau.

## MT-T13.2-03 — Dokumen dan F2

- **Branch / commit:** `docs/t13-2-03-dokumen-walk-in-dokter`; hash merge dicatat di laporan `worker_done`.
- **Dokumen diubah:** `01-prd.md` (Q60 :20, ringkasan :61, §4.1 "Dokter tanpa asisten", matriks §4.2 dua baris, :253, §5.2 butir 1 dan Q61 butir 4); `design/03` (baris peran Dokter 8/11, katalog "Daftar walk-in"); `design/06` (`staff/walk-in/create`, `staff/appointments/show` "Ubah jadwal", `staff/patients/index`, `staff/patients/show`); `03-system-design.md` (ubah jadwal petugas, GET mode ubah jadwal, kontrak walk-in dua bullet, `can_reschedule`, `auth.user.can_walk_in`, tombol "Daftarkan ke sesi"); `07-security.md` (baris pencarian walk-in); `11-glossary.md` (dua baris: Dokter murni, Kemampuan walk-in; izin orchestrator); `08-testing.md` (bagian MT-T13.2).
- **Tidak diubah karena tidak bertentangan:** PRD BOOK-18 (:443), BR-26 (:608), TC-45 (:1245), UAT :1258, keputusan 10/52 (memakai "petugas"/"staf"). D-129 butir 3 dan D-262 (milik decision log) sudah digantikan D-266.
- **F2 (kunci `/tmp/toothfairy-f2.lock`, konfigurasi `phpunit.lane.xml`):** Pint lulus; PHPStan 0 error; `php artisan test --parallel --testsuite=Unit,Feature,Browser` 5.916/5.916 (49.151 assertion); `npm run check` lulus; `npm run types:check` lulus; `npm run test` 1.391/1.391 (193 file). **Concurrency serial: 7 gagal, semuanya karena gerbang nama database** (`'toothfairy_poli_gigi_testing'` diharapkan, jalur memakai `toothfairy_poli_gigi_wt_m12b_testing`); tidak dijalankan pada database bersama (dilarang). Perubahan jalur B tidak menyentuh Action yang diuji Concurrency; perlu dijalankan orchestrator di `staging`. Log: `storage/logs/orca/m13-m12b/f2-*.log`.

## Kebutuhan perubahan dokumen yang bukan milik jalur B

- `tests/Browser/ControlSizeCleanupTest.php` (milik jalur G, D-267 a/b): kasus `/staff/walk-in/create` masuk sebagai **dokter**; setelah jalur B halaman itu 403 sehingga test (tetap hijau) mengukur halaman galat, bukan form walk-in. Ganti aktor `controlSizeStaff()` untuk kasus itu menjadi asisten dokter tersebut.
- `design/07-ux-writing-accessibility.md:30` (pintasan walk-in di `staff/patients/index`): tambahkan "hanya bila `can_walk_in`" bila dianggap perlu (tidak bertentangan; opsional).
- Jalur D yang merombak `staff/patients/index.tsx`/`patient-list.tsx`: pertahankan sumber `canWalkIn = auth.user.can_walk_in` (jangan kembali ke cek `permissions`) dan test `index.test.tsx` blok `can_walk_in`.

## Usulan / temuan

- Superadmin: backend berizin walk-in tetapi menu tidak tampil (aturan lama, tidak diubah).
- `User::isClinicalOnlyDoctor()` menolak hanya dokter murni; bila user menginginkan semua pemegang role `doctor` ditolak (termasuk akun ganda), cukup ubah metode itu (satu tempat).
