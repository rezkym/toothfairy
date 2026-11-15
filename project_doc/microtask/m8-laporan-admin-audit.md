# M8 — Laporan, admin, audit (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M8 (PRD tahap G). Requirement milestone: REPORT-01..10, OPS-05, OPS-09, ACCESS-08, ODONTO-02 (pengaturan kondisi). Aturan umum dan format: [`README.md`](README.md).

M8 bergantung pada M6 **dan** M7 (diagram dependensi plan §0).

---

### MT-T8.1-01 — Action `BuildOperationalReport` (filter, periode, scope, agregasi SQL)

- **Tiket induk:** T8.1
- **Requirement / TC:** REPORT-01..05, REPORT-07, REPORT-08; TC-04, TC-35 (angka); DL-44; OQ-13
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §10; [`02-trd.md`](../02-trd.md) §7 (baris NFR-08); [`06-code-style.md`](../06-code-style.md) B10; [`08-testing.md`](../08-testing.md) §4 baris TC-04, TC-35
- **Pekerjaan:**
  1. Tulis `tests/Feature/Reports/OperationalReportTest.php`: angka per status, "pernah terlambat" dari `appointment_events` `to_status = late`, pasien baru & kunjungan ulang (definisi DL-44), kunjungan per dokter/cabang, tindakan terbanyak (field kosong tidak dihitung, label "tidak ada data"); periode hari/minggu/bulan konsisten antarrentang; filter cabang/dokter/status/sumber; scope asisten/dokter tidak bocor lewat filter.
  2. Buat Action dengan agregasi SQL (`GROUP BY`), bukan loop PHP.
  3. Tindakan terbanyak memakai teks bebas `medical_records.treatment`; validitasnya menunggu katalog tindakan [TERBUKA OQ-13] — jangan membuat katalog.
- **File boleh diubah/dibuat:** `app/Actions/Reports/BuildOperationalReport.php`, `tests/Feature/Reports/OperationalReportTest.php`
- **Bergantung pada:** MT-T7.6-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-04 (ketepatan angka), TC-35 (bagian angka) lulus; F2 hijau. Target ≤ 5 detik diukur di T9.2.
- **Blokir:** Siap (OQ-13 dikunci sebelum UAT laporan)

### MT-T8.1-02 — `ReportController` + halaman `staff/reports/index`

- **Tiket induk:** T8.1
- **Requirement / TC:** REPORT-01..03, REPORT-07, REPORT-08
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/reports/index`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §6 (tabel laporan bergulir di bingkainya); [`design/04-components.md`](../design/04-components.md) §3 (kartu angka), §7.1
- **Pekerjaan:**
  1. Tulis test Feature lebih dulu [08 §0]: route & akses (role/permission, scope → 403/404), props Inertia (`assertInertia`: komponen + key props sesuai `design/06` dan `03-system-design.md`), Resource tanpa kolom sensitif [DL-32]. Jalankan → merah. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Controller + route + Policy (`reports.view` + scope) + Resource.
  3. Halaman: bar filter satu baris (periode segmented + rentang + cabang + dokter + status + sumber), kartu angka, tabel per dokter/cabang (angka rata kanan); bila ada grafik: satu warna `--primary`, tanpa gradasi (pakai skill dataviz saat implementasi sesuai design/06). Tombol ekspor dikerjakan MT-T8.2-01.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/ReportController.php`, `routes/staff.php`, `app/Http/Resources/*`, `resources/js/pages/staff/reports/index.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T8.1-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T8.2-01 — Ekspor PDF/CSV/XLSX + activitylog `reports`

- **Tiket induk:** T8.2
- **Requirement / TC:** REPORT-06, REPORT-10; TC-35; DL-19
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §10 (paragraf ekspor); [`07-security.md`](../07-security.md) §5 (baris Ekspor), §7 (`reports`); [`08-testing.md`](../08-testing.md) §4 baris TC-35
- **Pekerjaan:**
  1. Tulis `tests/Feature/Reports/ReportExportTest.php`: angka & filter ekspor = tampilan; ekspor operasional tanpa kolom klinis; setiap unduhan tercatat (filter, format); scope diperiksa; tanpa `reports.export` ditolak. Tambah juga Browser test (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk elemen tampilan yang ditambah microtask ini sesuai `design/06` (teks, tombol, dialog, keyboard) [08 §0].
  2. Buat `App\Exports\OperationalReportExport` (XLSX & CSV) + PDF (dompdf), sinkron tanpa tabel `export_jobs`; menu "Ekspor" (PDF, CSV, XLSX) di halaman laporan dengan kata baku design/07 §2.
- **File boleh diubah/dibuat:** `app/Exports/OperationalReportExport.php`, view PDF, `app/Http/Controllers/Staff/ReportController.php`, `routes/staff.php`, `resources/js/pages/staff/reports/index.tsx`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T8.1-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-35 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T8.3-01 — Admin: kelola pengguna, role, permission

- **Tiket induk:** T8.3
- **Requirement / TC:** ACCESS-08, ACCESS-09; OPS-05
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/users` + catatan di bawah tabel §5 (role dikelola dari `admin/users`); [`01-prd.md`](../01-prd.md) §11.4; [`11-glossary.md`](../11-glossary.md) §3, §4; [`07-security.md`](../07-security.md) §4 butir 5, §7 (`access`)
- **Pekerjaan:**
  1. Tulis test `Feature/Admin/*`: superadmin mengubah role/permission (role chip, ubah di sheet), menonaktifkan akun (dialog); cache permission Spatie di-reset; perubahan privilege tercatat activitylog `access` before/after; Admin opsional tidak punya akses otomatis. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Lengkapi `Admin/UserController` dan halaman `admin/users` (lanjutan MT-T2.2-03). Bila ternyata butuh halaman role terpisah: **jangan dibuat**, ajukan usulan lewat orchestrator (design/06 §5 catatan).
- **File boleh diubah/dibuat:** `app/Http/Controllers/Admin/UserController.php`, `app/Http/Requests/Admin/*`, `resources/js/pages/admin/users*`, `tests/Feature/Admin/*`, `tests/Browser/*`
- **Bergantung pada:** MT-T8.2-01
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T8.3-02 — Admin: pengaturan kondisi gigi

- **Tiket induk:** T8.3
- **Requirement / TC:** ODONTO-02 (pengaturan); D-12
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/tooth-conditions`; [`11-glossary.md`](../11-glossary.md) §6.2; [`05-backend-schema.md`](../05-backend-schema.md) §4.8.6
- **Pekerjaan:**
  1. Tulis test `Feature/Admin/*`: `settings.manage` dapat menambah/mengubah kondisi (label, simbol, warna, aktif); `code` stabil; role lain 403. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. `ToothConditionController` + halaman `admin/tooth-conditions` (tabel 15 kondisi; simbol/warna kosong = teks "Belum diatur"; ubah di sheet; tombol "Tambah kondisi").
- **File boleh diubah/dibuat:** `app/Http/Controllers/Admin/ToothConditionController.php`, `routes/admin.php`, `resources/js/pages/admin/tooth-conditions*`, `tests/Feature/Admin/*`, `tests/Browser/*`
- **Bergantung pada:** MT-T8.3-01
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T8.3-03 — Admin: teks persetujuan berversi

- **Tiket induk:** T8.3
- **Requirement / TC:** OPS-09; TC-53
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §12.7 (aturan teknis); [`05-backend-schema.md`](../05-backend-schema.md) §4.9; [`03-system-design.md`](../03-system-design.md) §2.2 (`PublishConsentText`, `ConsentTextController`); [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/consent-texts`; [`08-testing.md`](../08-testing.md) §4 baris TC-53
- **Pekerjaan:**
  1. Lengkapi `tests/Feature/Consents/ConsentTextVersionTest.php`: simpan = versi baru; aktifkan = hanya satu aktif per `consent_type` (dalam transaksi); persetujuan lama tetap terikat versi lama; pengguna diminta setuju ulang saat login berikutnya; activitylog `consents`. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Action `PublishConsentText` + `ConsentTextController` + halaman `admin/consent-texts` (daftar versi, editor, pratinjau seperti dilihat pasien, dialog "Semua pengguna akan diminta menyetujui ulang").
- **File boleh diubah/dibuat:** `app/Actions/Consents/PublishConsentText.php`, `app/Http/Controllers/Admin/ConsentTextController.php`, `routes/admin.php`, `resources/js/pages/admin/consent-texts*`, `tests/Feature/Consents/ConsentTextVersionTest.php`, `tests/Browser/*`
- **Bergantung pada:** MT-T8.3-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-53 lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T8.4-01 — Halaman audit log dengan pembatasan isi klinis

- **Tiket induk:** T8.4
- **Requirement / TC:** OPS-05; NFR-15
- **Baca dulu:** [`07-security.md`](../07-security.md) §7 (tabel `log_name` + paragraf akses); [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/audit-log`; [`03-system-design.md`](../03-system-design.md) §2.2 (`Admin/AuditLogController`)
- **Pekerjaan:**
  1. Tulis test Feature: hanya `audit-log.view`; filter `log_name`, aktor, waktu; log `medical-records` untuk superadmin hanya metadata (siapa/kapan/apa) tanpa nilai klinis; tidak ada password/OTP/token. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. `AuditLogController` + halaman (filter, tabel waktu/pengguna/aksi/objek, detail sebelum/sesudah di sheet).
- **File boleh diubah/dibuat:** `app/Http/Controllers/Admin/AuditLogController.php`, `routes/admin.php`, `app/Http/Resources/*`, `resources/js/pages/admin/audit-log*`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T8.3-03
- **Bukti selesai:** test sempat merah lalu hijau; test OPS-05 lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

> **MT-T8.5-01, MT-T8.5-02 (tiket T8.5) — dihapus (D-26).** Nomor tidak dipakai ulang.

---

> **T8.6 — perbaikan temuan pasca-M8 [DL-59, keputusan user D-220].** Dikerjakan berurutan setelah MT-T8.4-01. Aturan dan isi keputusan ada di D-220; jangan menambah perilaku di luar itu.

### MT-T8.6-01 — Superadmin utama + aturan aksi pengguna per pelaku

- **Tiket induk:** T8.6
- **Requirement / TC:** ACCESS-08, TC-53; DL-59, D-220 (1), D-204, D-206, D-213
- **Baca dulu:** D-220 butir (1), D-204, D-206, D-213 di [`10-decision-log.md`](../10-decision-log.md); [`03-system-design.md`](../03-system-design.md) §5.6 dan kontrak `admin/users`; [`05-backend-schema.md`](../05-backend-schema.md) tabel `users`; [`07-security.md`](../07-security.md) bagian akses & reset password; [`11-glossary.md`](../11-glossary.md) §3–4; `app/Policies/UserPolicy.php`, `app/Policies/PatientPolicy.php` (`resetPasswordForStaff`), `app/Actions/Admin/UpdateUserAccess.php`, `app/Actions/Admin/UpdateUserAccountStatus.php`, `app/Actions/Admin/EnsureActiveSuperadminRemains.php`, `app/Console/Commands/CreateSuperadminCommand.php`, `database/seeders/DemoDataSeeder.php`, resource dan komponen halaman `admin/users` (`resources/js/components/admin/user-table.tsx` dan sekitarnya)
- **Pekerjaan:**
  1. Test lebih dulu → merah: matriks pelaku × target × aksi D-220 (1) (Superadmin utama, Superadmin lain, Admin ber-`users.manage`, akun sendiri) untuk reset password manual, ubah role & izin, nonaktif/aktifkan; route `admin/users` dan `staff/patients/{patient}/password-reset` (pemilik akun Superadmin utama ditolak); `app:create-superadmin` menandai hanya Superadmin pertama; `DemoDataSeeder` menandai Superadmin demo; role `superadmin` akun utama tidak bisa dicabut; tombol/aksi di halaman Pengguna mengikuti izin backend.
  2. Migration baru kolom penanda di `users` (nama diusulkan lewat ask, ikut glossary), policy/action/command/seeder sesuai D-220 (1).
  3. Perbarui dokumen yang kontraknya berubah (03, 05, 07, 11; 08 §4).
- **File boleh diubah/dibuat:** file di "Baca dulu", migration baru, test terkait (`tests/Feature/*`, `tests/Browser/*` bila tombol berubah), dokumen di butir 3, `10-decision-log.md`
- **Bergantung pada:** MT-T8.4-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; harapan test lama yang berubah karena D-220 (1) dicatat lama→baru.
- **Blokir:** Siap (DL-59 Disetujui user)

### MT-T8.6-02 — Kalimat saat mengaktifkan versi lama teks persetujuan

- **Tiket induk:** T8.6
- **Requirement / TC:** TC-53; D-220 (2), D-216, D-217
- **Baca dulu:** D-216, D-217, D-220 (2); [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/consent-texts`; `app/Actions/Consents/PublishConsentText.php`, `app/Http/Controllers/Admin/ConsentTextController.php`, `lang/id/consent-texts.php`, `resources/js/components/admin/consent-text-activate.tsx` (+ test-nya), `app/Http/Middleware/EnsureConsentIsCurrent.php`
- **Pekerjaan:**
  1. Test lebih dulu → merah: versi yang **pernah diterbitkan** → dialog berisi tepat "Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya." dan toast "Versi :version teks persetujuan diaktifkan. Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya."; versi yang belum pernah diterbitkan → teks lama tidak berubah.
  2. Implementasi minimal (key `lang` baru; teks lama tetap).
- **File boleh diubah/dibuat:** file di "Baca dulu" kecuali middleware (hanya dibaca), test terkait, design/06 §5 bila perlu, `10-decision-log.md`
- **Bergantung pada:** MT-T8.6-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T8.6-03 — Teks petunjuk di kolom alasan teks bebas

- **Tiket induk:** T8.6
- **Requirement / TC:** D-220 (3), D-218
- **Baca dulu:** D-218, D-220 (3); [`design/04-components.md`](../design/04-components.md) bagian form/teks bantuan; `app/Http/Resources/AuditLogResource.php` (`RULES`, hanya dibaca); `resources/js/components/password-reset/manual-reset-dialog.tsx`, `resources/js/components/appointments/staff-cancel-appointment-dialog.tsx`, `resources/js/components/patients/move-account-dialog.tsx`, `resources/js/components/schedules/exception-sheet.tsx`; pola teks bantuan `resources/js/components/admin/tooth-condition-sheet.tsx` (`HELP`)
- **Pekerjaan:**
  1. Test lebih dulu → merah: teks "Jangan menulis NIK, alamat, atau data medis." tampil di bawah kolom "Cara verifikasi" + "Alasan" (satu teks untuk keduanya), "Alasan pembatalan", "Alasan pemindahan", "Alasan (opsional)", dan terhubung `aria-describedby`.
  2. Implementasi memakai pola teks bantuan yang ada; tanpa perubahan backend.
- **File boleh diubah/dibuat:** empat komponen di atas + test-nya, `tests/Browser/*` bila perlu, `10-decision-log.md`
- **Bergantung pada:** MT-T8.6-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T8.6-04 — Pembersihan audit log terjadwal + indeks `activity_log.created_at`

- **Tiket induk:** T8.6
- **Requirement / TC:** OPS-05, NFR-15; D-220 (4)(5), OQ-14
- **Baca dulu:** D-220 (4)(5); [`02-trd.md`](../02-trd.md) §6 (tugas berkala); [`05-backend-schema.md`](../05-backend-schema.md) bagian `activity_log`; [`07-security.md`](../07-security.md) §7 (log); `database/migrations/2026_11_07_112110_create_activity_log_table.php`, `app/Actions/Admin/ListAuditLogs.php`, `routes/console.php`, `vendor/spatie/laravel-activitylog` (config `clean_after_days`, `CleanActivitylogCommand`, `CleanActivityLogAction`)
- **Pekerjaan:**
  1. Test lebih dulu → merah: log lebih tua dari 365 hari terhapus; log `medical-records`/`medical-files` lama tetap; log baru tetap; jadwal terdaftar; indeks `created_at` ada.
  2. Migration baru indeks `created_at` (migration lama tidak diubah); pembersihan memakai cara paling sederhana (bawaan paket bila bisa mengecualikan log, bila tidak command kecil `app:`), diusulkan lewat ask; `EXPLAIN` query daftar sebelum/sesudah di DB testing.
  3. Perbarui 02-trd §6, 05, 07 §7, 08 §4.
- **File boleh diubah/dibuat:** migration baru, `routes/console.php`, command/config baru bila disetujui, test terkait, dokumen di butir 3, `10-decision-log.md`
- **Bergantung pada:** MT-T8.6-03
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; `migrate` di DB development hanya atas izin user.
- **Blokir:** Siap

### MT-T8.6-05 — Simbol kondisi gigi maksimal 4 karakter

- **Tiket induk:** T8.6
- **Requirement / TC:** ODONTO-02; D-220 (6), D-215
- **Baca dulu:** D-215, D-220 (6); [`03-system-design.md`](../03-system-design.md) kontrak `admin/tooth-conditions`; `app/Http/Requests/Admin/StoreToothConditionRequest.php`, `app/Http/Requests/Admin/UpdateToothConditionRequest.php`, `lang/id/tooth-conditions.php`, `resources/js/components/admin/tooth-condition-sheet.tsx` (+ test-nya)
- **Pekerjaan:**
  1. Test lebih dulu → merah: simbol 5 karakter ditolak, 4 diterima; input `maxLength` 4; teks bantuan menyebut 4.
  2. Ubah batas 10 → 4 (kolom DB tetap, tanpa migration).
- **File boleh diubah/dibuat:** file di "Baca dulu", test terkait, 03, `10-decision-log.md`
- **Bergantung pada:** MT-T8.6-04
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; harapan test lama yang berubah dicatat lama→baru.
- **Blokir:** Siap

### MT-T8.6-06 — Warna kondisi gigi di odontogram

- **Tiket induk:** T8.6
- **Requirement / TC:** ODONTO-02; D-220 (7), D-180 b, D-192, D-215
- **Baca dulu:** D-180, D-192, D-215, D-220 (7); [`design/02-design-tokens.md`](../design/02-design-tokens.md); [`design/04-components.md`](../design/04-components.md) §12; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §5; [`11-glossary.md`](../11-glossary.md) §6.2; `resources/js/components/odontogram/*`, `resources/js/components/admin/tooth-condition-color.tsx`, `resources/js/components/visits-history/patient-visit-odontogram.tsx`, resource backend yang mengirim kondisi ke odontogram
- **Pekerjaan:**
  1. Bentuk, posisi, ukuran, tepi untuk warna terang, dan kasus beberapa kondisi per gigi diusulkan lewat ask sebelum test.
  2. Test lebih dulu → merah (Vitest + Browser), lalu implementasi; `color` kosong → tanpa penanda; singkatan tetap.
  3. Perbarui design/04 §12 dan glossary §6.2.
- **File boleh diubah/dibuat:** komponen odontogram + test-nya, resource backend hanya bila warna belum dikirim (lewat ask), `tests/Browser/*`, dokumen di butir 3, `10-decision-log.md`
- **Bergantung pada:** MT-T8.6-05
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README) 390/768/1440.
- **Blokir:** Siap

### MT-T8.6-07 — Superadmin mengubah cabang praktik dan status dokter

- **Tiket induk:** T8.6
- **Requirement / TC:** OPS-07, ACCESS-08; D-222, D-79, D-88
- **Baca dulu:** D-79, D-88, D-213, D-222 di [`10-decision-log.md`](../10-decision-log.md); [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/doctors`; [`03-system-design.md`](../03-system-design.md) kontrak `admin/doctors`; [`05-backend-schema.md`](../05-backend-schema.md) `doctors`, `doctor_branches`; [`07-security.md`](../07-security.md) §7 (`access`/audit); `app/Http/Controllers/Admin/DoctorController.php`, `app/Actions/Admin/CreateDoctor.php`, `app/Http/Requests/Admin/StoreDoctorRequest.php`, `app/Policies/DoctorPolicy.php`, `app/Models/Doctor.php`, `app/Models/DoctorBranch.php` (`scopeOperableBy`), `resources/js/pages/admin/doctors.tsx`, `resources/js/components/doctors/doctor-sheet.tsx`
- **Pekerjaan:**
  1. Test lebih dulu → merah: Superadmin mengubah cabang praktik dokter yang sudah ada (hubungkan/lepas cabang aktif); melepas cabang dengan jadwal rutin aktif atau pendaftaran belum selesai ditolak; menonaktifkan/mengaktifkan dokter; audit; non-`branches.manage` 403; dataset `IdorTest`; Browser test aksi "Ubah" di `admin/doctors`.
  2. Backend (route, FormRequest, Action, audit) lalu tampilan (aksi per baris + sheet), rinciannya diputuskan lewat ask.
  3. Perbarui 03, design/06 §5, 07 §7, 08 §4.
- **File boleh diubah/dibuat:** file di "Baca dulu", `routes/admin.php`, Action/Request/Resource baru di `app/*/Admin/`, test terkait (`tests/Feature/*`, `tests/Browser/*`), dokumen di butir 3, `10-decision-log.md`
- **Bergantung pada:** MT-T8.6-06
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README) 390/768/1440.
- **Blokir:** Siap (D-222 keputusan user). Bagian tampilan juga melebarkan kolom singkatan legenda odontogram (D-230 butir 2).

### MT-T8.6-08 — Tolak pendaftaran ke sesi dokter nonaktif atau pasangan dokter–cabang terlepas

- **Tiket induk:** T8.6
- **Requirement / TC:** BOOK (ketersediaan sesi), OPS-07; D-230, D-222, D-229
- **Baca dulu:** D-229, D-230 di [`10-decision-log.md`](../10-decision-log.md); [`03-system-design.md`](../03-system-design.md) kontrak pendaftaran online, walk-in, dan pindah jadwal; `app/Actions/Appointments/EnsureAppointmentSessionAvailable.php`, `CreateOnlineAppointment.php`, `CreateStaffAppointment.php`, Action pindah jadwal, `app/Http/Requests/Patient/StoreOnlineAppointmentRequest.php`, `app/Http/Requests/Staff/StoreWalkInAppointmentRequest.php`, `app/Http/Requests/Patient/RescheduleAppointmentRequest.php`, `app/Http/Requests/PublicScheduleRequest.php` (aturan sembunyikan yang sudah ada), `app/Models/DoctorBranch.php`
- **Pekerjaan:**
  1. Test lebih dulu → merah: pendaftaran online, oleh petugas, dan pindah jadwal ke sesi milik dokter nonaktif atau pasangan dokter–cabang yang dilepas/cabang nonaktif ditolak; sesi normal tetap bisa.
  2. Perbaikan di satu tempat pemeriksaan bersama (rincian lewat ask); pesan galat memakai pesan "sesi tidak tersedia" yang sudah ada bila cocok.
  3. Perbarui 03, 08 §4.
- **File boleh diubah/dibuat:** file di "Baca dulu" yang perlu diubah, test terkait (`tests/Feature/*`), dokumen di butir 3, `10-decision-log.md`
- **Bergantung pada:** MT-T8.6-07
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau.
- **Blokir:** Siap (D-230 keputusan user)

### MT-T8.6-09 — Seeder uji jadwal dan sesi dekat jam sekarang (local/testing)

- **Tiket induk:** T8.6
- **Requirement / TC:** alat pengujian visual (bukan fitur); D-233, D-206, D-229, D-232
- **Baca dulu:** D-233 di [`10-decision-log.md`](../10-decision-log.md); [`08-testing.md`](../08-testing.md) §2 (seeder); `database/seeders/DemoDataSeeder.php`, `DatabaseSeeder.php`, `ClinicSeeder.php`; `app/Actions/Schedules/GenerateSessions.php`, `SaveSession.php`, `SavePracticeSchedule.php`; `app/Models/{PracticeSchedule,AppointmentSession,DoctorBranch,Doctor,Branch,ScheduleException}.php`; `app/Support/ClinicClock.php`; `config/clinic.php`; `tests/Feature/Database/DemoDataSeederTest.php`
- **Pekerjaan:**
  1. Test lebih dulu → merah: `tests/Feature/Database/NearNowScheduleSeederTest.php` (waktu dibekukan) sesuai D-233.
  2. Seeder `database/seeders/NearNowScheduleSeeder.php` sampai hijau.
  3. Perbarui 08 (cara menjalankan + entri §4), 02 §4 bila daftar perintah lokal ada di sana, 10 (entri persetujuan rancangan).
- **File boleh diubah/dibuat:** seeder baru, test baru, dokumen di butir 3
- **Bergantung pada:** MT-T8.6-08
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau.
- **Blokir:** Siap (D-233 keputusan user)

### MT-T8.6-10 — Seeder uji: jadwal dan sesi penuh satu minggu ke depan

- **Tiket induk:** T8.6
- **Requirement / TC:** alat pengujian visual (bukan fitur); D-235, D-233, D-234
- **Baca dulu:** D-233, D-234, D-235 di [`10-decision-log.md`](../10-decision-log.md); [`08-testing.md`](../08-testing.md) §2.3a; `database/seeders/NearNowScheduleSeeder.php`; `tests/Feature/Database/NearNowScheduleSeederTest.php`; `app/Actions/Schedules/GenerateSessions.php`; `database/factories/PracticeScheduleFactory.php`
- **Pekerjaan:**
  1. Test lebih dulu → merah: kasus minggu penuh sesuai D-235 di test seeder yang ada.
  2. Perluas `NearNowScheduleSeeder` sampai hijau.
  3. Perbarui 08 §2.3a + entri §4, 10 (entri persetujuan rancangan).
- **File boleh diubah/dibuat:** seeder dan test di "Baca dulu", dokumen di butir 3
- **Bergantung pada:** MT-T8.6-09
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau.
- **Blokir:** Siap (D-235 keputusan user)
