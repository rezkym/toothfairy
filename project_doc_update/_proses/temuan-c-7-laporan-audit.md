# Temuan C — 7. Laporan & audit

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk laporan operasional, ekspor, dan audit log (domain 10), untuk diputuskan user |
| Sumber kebenaran | `app/Actions/Reports/`, `app/Support/StaffDashboardData.php`, `app/Actions/Admin/CleanAuditLogs.php`, `tests/` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 7. Laporan & audit

### T-C053 — Target performa rekap harian dan halaman tidak punya uji dan tidak punya jadwal pembuktian
- Dokumen lama & bagian: `project_doc/01-prd.md` §6.8 REPORT-09 (baris 553) dan NFR-08 (baris 1182); `project_doc/08-testing.md` §2 (baris 53) dan §4 TC-31 serta TC-38 (baris 2515, 2522); `project_doc/09-implementation-plan.md` §M9 (baris 201, 208, 334–338); `project_doc/10-decision-log.md` §1 D-241 (baris 273).
- Bukti kode: folder `tests/Load/` tidak ada (`git ls-files tests/Load` kosong; isi `tests/` hanya `Browser`, `Concurrency`, `Feature`, `Unit`, `Support`); tidak ada skrip k6 di repo.
- Jenis: lain (target tanpa mekanisme pembuktian; penundaan D-241).
- Uraian: REPORT-09 meminta rekap harian tampil dalam 5 detik dan pekerjaan rekap 30 menit, dibuktikan lewat uji performa dan pengamatan di pilot. NFR-04, NFR-06 dan NFR-08 dibuktikan lewat tiket T9.2 (k6, TC-38 dan bagian performa TC-31). D-241 menunda T9.2 dan dokumen testing menulis berkas load test "belum dibuat". Dokumen konsisten dengan kode, tetapi tidak ada keputusan apakah target dan dua TC itu dipertahankan, dengan cara apa dibuktikan, dan kapan. Yang ada hanya uji jumlah query laporan (enam SELECT agregat).
- Opsi: (a) Catat di dokumen baru dan daftar hal terbuka bahwa target performa belum terbukti, lalu minta user memutuskan apakah dipertahankan dan kapan diukur. (b) Hapus TC-31 bagian performa dan TC-38 dari tabel sampai diputuskan. (c) Buat uji beban di tiket terpisah.
- Rekomendasi: (a), karena keputusan penundaan ada pada user dan (a) tidak mengubah apa pun sebelum diputuskan.
- Dampak bila dibiarkan: AI berikutnya mengira berkas load test ada, atau menganggap target 5 detik sudah terbukti.
- Asal & tujuan: REPORT-09 (verifikasi sendiri) + P6c-03 → `domains/10-reports-audit/spec.md` dan `tests.md`, `06-testing.md`, `09-open-items.md` (milik A). TC-38 (halaman jadwal) juga menyentuh milik B: `domains/03-schedule-sessions/tests.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) target performa ditulis "belum terbukti" dan masuk hal terbuka; D-463)

### T-C054 — REPORT-01 belum mencerminkan dashboard kalender asisten
- Dokumen lama & bagian: `project_doc/01-prd.md` §6.8 REPORT-01 (baris 545); `project_doc/design/06-screens.md` baris `staff/dashboard` (baris 74); `project_doc/10-decision-log.md` §1 D-307 (baris 339); `project_doc/design/04-components.md` §14.1 (baris 626).
- Bukti kode: `app/Support/StaffDashboardData.php:20–74` (rekap dihitung dengan SQL pada setiap permintaan, tanpa cache), `resources/js/pages/staff/dashboard.tsx:34–37,43`, `resources/js/pages/staff/assistant-dashboard.tsx` dan `resources/js/components/assistant-calendar/toolbar-count.tsx:14–15`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: REPORT-01 meminta dashboard operasional dengan daftar sesi, antrean, dan rekap harian yang sesuai transaksi aktual. Dashboard dokter dan admin memenuhinya: empat kartu angka, daftar sesi hari ini, dan tombol "Buka antrean"; angka dihitung langsung, halaman tanpa polling (design/06 baris 74). Untuk peran asisten murni, D-307 mengganti halaman itu dengan kalender yang tidak punya kartu angka dan daftar "Sesi hari ini"; rekap hanya "N janji temu" di toolbar. PRD tidak menyebut varian ini dan hanya diubah atas permintaan user.
- Opsi: (a) User meminta PRD diperbarui sehingga REPORT-01 menyebut dashboard per peran. (b) Dokumen baru mencatat pemetaan REPORT-01 per peran tanpa mengubah PRD. (c) Biarkan.
- Rekomendasi: (b) lebih dulu, karena PRD hanya diubah atas permintaan user, lalu (a) bila user ingin PRD selaras.
- Dampak bila dibiarkan: pembaca menguji REPORT-01 pada asisten dan menyimpulkan ada kartu atau daftar sesi yang hilang.
- Asal & tujuan: REPORT-01 (verifikasi sendiri) → `domains/10-reports-audit/spec.md` (ID kebutuhan) dan `domains/08-assistant-calendar/spec.md`. Dashboard petugas dokter dan admin milik B: `domains/04-booking/spec.md` (kontrak §5).
- Status: Terjawab (6 Des 2026, jawaban user: (b) lalu (a): pemetaan REPORT-01 per peran dicatat di dokumen kalender dan laporan, dan dokumen produk baru memuat kalimat halaman pertama berbeda per peran (ditulis A); project_doc lama tidak diubah; D-464)
