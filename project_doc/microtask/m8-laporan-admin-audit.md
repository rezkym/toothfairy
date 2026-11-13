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
