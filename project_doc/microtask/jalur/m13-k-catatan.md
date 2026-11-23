# Catatan jalur K1 (T13.10 tahap 1) — M13 [D-273]

Diisi **hanya** oleh worker jalur K1. Branch jalur: `feature/m13-k` (dari `staging` `0d554d4`); folder `feature-m12a`, DB `toothfairy_poli_gigi_wt_m12a` (uji: `..._wt_m12a_testing`, 49 tabel), port app 8020 / Vite 5190 (tidak dipakai: potret dan ukuran lewat Browser test Pest sementara, server milik plugin pada port acak). Log dan potret: `storage/logs/orca/m13-k/` (di-ignore git); potret di `storage/logs/orca/m13-k/shots/` (`k1-proto-*` = prototipe, `k1-final-*` = akhir: 15 halaman/keadaan × 390/768/1440 + dua potret Tab).

Keputusan yang dijawab orchestrator (23 Nov 2026) selama jalur ini: token garis baru `--table-border` (ditulis di sini dan `design/02` §4; orchestrator mencatat **D-275**), kotak "Pilih semua" nonaktif saat kosong, nama `TableEmpty`, izin mengubah kalimat usang di `design/06` (`03-system-design` tidak punya), berkas test `TableFrameEmptyStateTest`, pelonggaran lebar lewat kelas, dan izin mengubah `ui/pagination.tsx` (opsi A, paginasi di luar batas).

## MT-T13.10-01 — Komponen bersama (bingkai, baris kosong, DataTable, paginasi)

- **Branch:** `feat/t13-10-01-tabel-bergaris-baris-kosong` (dari `feature/m13-k`), commit `8c079b2`.
- **Dikerjakan:**
  - `resources/css/app.css`: token `--table-border: #cfcfcd` (+ `--color-table-border`). Kontras 1.56:1 di putih, 1.46 di `--muted`; `--border` 1.19 dan `--rule` terlalu pucat (potret prototipe nyaris tak terlihat), `--input` 3.44 terlalu tegas. Satu nilai, user dapat mengubahnya.
  - `ui/table.tsx`: `Table` membungkus `<table>` dengan `div[data-slot="table-frame"]` (`overflow-x-auto rounded-lg border border-table-border`); judul `md:bg-muted` + baris judul `md:border-b border-table-border`; baris isi `border-table-border`, `px-2` di ponsel (`md:px-0`), baris terakhir `border-b-0`; kolom pertama `md:first:pl-3`; varian baris `empty`; komponen `TableEmpty({columnCount})`.
  - `data-table/data-table.tsx`: selalu merender tabel; `emptyState` di dalam `TableEmpty` (`columnCount` = `getAllLeafColumns().length` + kolom pilih); `DataTableSortSelect` dan ringkasan pilihan hanya bila ada baris.
  - `data-table/select-cells.tsx`: kotak "Pilih semua" `disabled` dan tidak tercentang saat tanpa baris (sebelumnya `[].every` = true); sel/judul kolom pilih `md:pr-0`.
  - `ui/pagination.tsx` (izin orchestrator, opsi A): tampil bila `last_page > 1` walau `from`/`to` null; rentang "0 dari {total}".
- **Bukti merah → hijau:**
  - Vitest `ui/table.test.tsx` 12 gagal | 16 lulus (`red-table-vitest.log`) → 29/29; `data-table.test.tsx` 5 gagal (`red-datatable-vitest.log`) → hijau; `ui/pagination.test.tsx` 1 gagal | 14 lulus (`red-pagination-vitest.log`) → 15/15; Vitest penuh 1.622/1.622 (`vitest-all-3.log`).
  - Browser `TableFrameEmptyStateTest` (berkas baru, 5 test) **merah 4/4 pada kode lama** (`red-browser-frame.log`: `Cannot read properties of null`, bingkai belum ada; dibuktikan dengan memulihkan `table.tsx`, `data-table.tsx`, `select-cells.tsx`, `app.css` dari `staging`, build, jalankan, lalu mengembalikan) dan kasus `?page=99` merah sebelum build paginasi (`red-browser-pagination.log`) → hijau 5/5.
- **Test lama yang berubah (`ui/table.test.tsx`, dasar D-273 dan jawaban orchestrator Q1):**
  - "tabel tidak dibungkus pembungkus overflow dan tidak ada kelas overflow-x" (D-255) → "bingkai bergulir sendiri (`overflow-x-auto`), tanpa `overflow-hidden`/`scroll`" (bingkai adalah kontainer gulir supaya kolom menempel `report-table` D-210 a tetap bekerja);
  - "pemisah `--rule`" → "pemisah `--table-border`";
  - daftar `data-slot` ditambah `table-frame`.
- **Test lama yang berubah (`data-table.test.tsx`):** "tanpa baris: slot emptyState tampil, tabel dan paginasi tidak" (D-265) → blok "keadaan kosong (D-273)" (tabel dan judul tetap, pesan di sel yang menjangkau semua kolom termasuk kolom pilih, tanpa "Urutkan menurut"/ringkasan, kotak pilih-semua nonaktif, paginasi di halaman luar batas, tanpa paginasi bila satu halaman/tanpa paginator).
- **Temuan yang diperbaiki sepanjang jalan (terukur):**
  1. Cincin fokus tombol urut kolom pertama terpotong bingkai (4px, `-ml-2` tombol + `px-2`): terdeteksi oleh Browser test (merah dengan jarak sebenarnya; sempat lolos palsu karena argumen skrip tidak terkirim — diperbaiki dengan `sprintf`) → `md:first:pl-3`. Toleransi 0.5px untuk pembulatan sub-piksel (tombol 32px di judul 40px pas 4px).
  2. Persetujuan 768px bergulir 5px di dalam bingkai (tabel sudah pas 688/688 sebelum bingkai) → kolom pilih `md:pr-0` (+8px).
  3. Nama "Budi Santoso" patah dua baris di Persetujuan 390px (`RowOpenButton` 48px ≠ 44px, `ControlSizeCleanupTest` merah) karena `px-3` pada baris ponsel → `px-2` (test tidak diubah).
  4. `getVisibleLeafColumns` tidak ada di TanStack v9 tanpa fitur visibilitas kolom → `getAllLeafColumns()`.

## MT-T13.10-02 — Delapan Data Table

- **Branch:** `feat/t13-10-02-delapan-data-table-kosong`, commit `20a332a`.
- **Dikerjakan:** hanya `emptyState`: kelas `text-sm text-muted-foreground`/`text-muted-foreground` dibuang dari `<p data-test="…-empty">` (diurus sel `TableEmpty`); `data-test` dan teks tidak berubah (semua halaman sudah membedakan "belum ada data" dan "tidak ada yang cocok"; tidak ada teks baru). Berkas: `patient-list`, `session-table`, `assistant-table`, `invite-table`, `delegation-table`, `assistant-delegation-table`, `my-delegation-request-list`, `delegation-request-table`, `queue-table`, `pages/admin/audit-log`, `pages/staff/change-requests/index`.
- **Persetujuan:** `ApprovalTable` menerima `emptyState` (opsional); halaman merender satu tabel kosong (`othersTable`, `data-test="approval-table"`) bila `approvals.data` kosong; Alert prioritas dan judul "Sesi lainnya" tetap bersyarat. Antrean: `queue-no-session` tetap bukan tabel; `queue-empty` kini di dalam tabel antrean.
- **Test lama yang berubah (D-273, dasar D-267 b):**

  | Test | Lama → baru |
  |---|---|
  | Vitest `audit-log-table`, `assistant-table`, `change-request-table`, `delegation-request-table`, `delegation-table`, `patient-table`, `queue-data-table`, `session-table`, `pages/staff/patients/index` | "keadaan kosong menggantikan tabel" (`table` null / `queryByRole('table')` null) → "tabel ada dan pesan di dalam `tbody td`"; teks pesan tidak berubah |
  | Browser `AssistantInviteFlowTest`, `AuditLogFlowTest`, `SessionManagementFlowTest`, `StaffDelegationsIndexTest` | `assertMissing('… tbody tr')` / `assertMissing('[data-test="audit-log-table"]')` → tepat satu `tbody tr` (baris kosong) |

  Test lintas halaman (`StaffOperationalListsTest`, `ResponsiveLayoutTest`, `ControlSizeCleanupTest`, `TouchTargetSizeTest`, `kit-adoption-*`, `data-table-adoption`) **tidak perlu diubah** (hijau).
- **Bukti:** Browser lama merah 4 setelah implementasi (`browser-affected-1.log`: 4 gagal dari 151) → hijau 93/93 setelah harapan diubah; Vitest 10 gagal (`vitest-all-after-impl.log`) → hijau.

## MT-T13.10-03 — Verifikasi, dokumen, F2

- **Potret dan ukuran:** 15 halaman/keadaan × 390/768/1440 (`probe-final.json`): Pasien (data, kosong lewat cari, fokus Tab), Persetujuan (dua tabel + bilah aksi, kosong), Antrean (data, kosong), Audit log (data, kosong), Sesi (data, kosong), Delegasi (permintaan + delegasi, kosong), Asisten (asisten + undangan), Pengguna (tabel lama `ui/table`). Hasil: `scrollWidth <= innerWidth` di semua, **tanpa gulir di dalam bingkai** (`frame.scrollWidth <= clientWidth`) di semua. Polling antrean: `QueuePollingTest` hijau (tidak diubah).
- **Cincin fokus:** Browser test (Tab 30 kali di Pasien 390/768/1440) menjaga jarak cincin 4px dari tepi dalam bingkai; potret `k1-final-pasien-fokus-tab-{768,1440}.png`.
- **Kontras garis (dilaporkan apa adanya, tidak diklaim 3:1):** `--table-border` 1.56:1 di putih, 1.46 di `--muted`; garis dekoratif. Latar judul `--muted` (1.07:1 dengan putih) terbedakan terutama oleh garis bawah judul dan bingkai.
- **Dokumen yang diubah (milik K1):** `design/02` §4 (token), `design/04` §7.1/§7.1a/§7.4, `design/07` §2b/§5, `DESIGN.md` (peta + aturan 10), `11-glossary`, `06-code-style` §C2, `08-testing` (bagian T13.10), `design/06` tiga baris (atas izin orchestrator; `03-system-design` tidak punya kalimat usang).
- **F2:** lihat bagian "Hasil F2" di bawah.

## Kebutuhan perubahan dokumen (untuk jalur/orchestrator)

- `10-decision-log.md` (orchestrator): D-275 untuk token `--table-border` (nilai `#CFCFCD`, 1.56:1) dan keputusan orchestrator K1 (bingkai = kontainer gulir; kolom pilih nonaktif saat kosong); OQ-52 terjawab (D-273 (2) + perubahan `ui/pagination`).
- `09-implementation-plan.md` dan `microtask/README.md` (orchestrator): status T13.10 tahap 1.
- `microtask/jalur/m13-a/c/e/g-catatan.md`: kalimat "tabel kosong tidak dirender" adalah arsip, tidak diubah.

## Panduan untuk K2 (delapan tabel `ui/table` lain)

Berkas: `admin/{user-table,consent-text-table,tooth-condition-table,whatsapp-delivery-table}`, `branches/branch-table`, `doctors/doctor-table`, `reports/report-table`, `schedules/schedule-table`.

1. **Gaya sudah otomatis:** bingkai, judul berlatar halus, garis antar baris, `px-2` baris ponsel, `md:first:pl-3` kolom pertama datang dari `ui/table`. Jangan menambah border/radius/latar di tabelnya. Tambahan `border-b border-rule` di `TableRow` (mis. `report-table` baris judul) kini berbeda warna dari garis bawaan — ganti dengan tidak menulisnya (judul sudah bergaris `md:border-b`).
2. **Keadaan kosong:** jangan lagi mengganti tabel dengan `<p>`. Pola: tetap render `<Table>` + `<TableHeader>` penuh; bila tanpa baris, di `<TableBody>` pasang `<TableEmpty columnCount={jumlahKolom}><p data-test="…-empty">{teks yang sudah ada}</p></TableEmpty>`. `columnCount` = jumlah `<TableHead>` (kolom pertama tetap di judul; di ponsel `col-span-full` menangani grid). `<p>` tanpa kelas tampilan (sel sudah `text-center text-muted-foreground py-8`). Teks yang sudah ada dipertahankan (`admin-list-section` atau halaman sudah membedakan "Belum ada…" dan "Tidak ada yang cocok…").
3. **Paginasi:** `AdminListSection` memanggil `Pagination` di luar tabel; setelah tabel kosong tampil, pastikan paginasi dirender seperti biasa (kini juga tampil di halaman luar batas, rentang "0 dari {total}").
4. **Test:** ubah harapan "tabel hilang" menjadi "tabel ada + `tbody td` berisi pesan" dan catat "lama → baru + D-273"; tambahkan kasus `TableFrameEmptyStateTest`-style (lebar 390/768/1440, `frame.scrollWidth <= clientWidth`) untuk halaman yang diubah.
5. **Risiko yang diketahui:**
   - `report-table` memasang `overflow-x-auto` sendiri di luar `Table`; bingkai kini juga kontainer gulir, jadi pembungkus itu tidak diperlukan lagi (kolom pertama `sticky left-0 bg-card` harus tetap bekerja: periksa di potret 390).
   - Tabel dengan ≥ 7 kolom di 768px sudah di batas lebar (catatan C dan E): bingkai memakan 2px; ukur `frame.scrollWidth - frame.clientWidth` (bukan hanya halaman) karena tabel yang terlalu lebar kini bergulir **di dalam** bingkai tanpa gejala di halaman.
   - Tombol/tautan interaktif harus ≥ 4px dari tepi bingkai (cincin fokus terpotong bila lebih dekat): sel `px-2` aman; elemen dengan margin negatif (mis. tombol urut `-ml-2`) butuh `md:first:pl-3` (sudah dari `ui/table`).
   - Pengukuran di tabel lama dijalankan tanpa perubahan kode untuk Pengguna (390/768/1440 tanpa gulir).

## Usulan dan penyimpangan (tidak dikodekan)

- **Usulan:** tautan "Halaman terakhir" atau pemotongan nomor halaman di server untuk `?page=99` (Laravel `prev` menuju halaman-1 yang juga kosong): butuh keputusan user.
- **Usulan:** kontras garis 3:1 (WCAG 1.4.11) tidak dapat dipenuhi tanpa garis yang terasa berat; bila user mau, ubah satu nilai `--table-border` (ditulis di `app.css` dan `design/02` §4).
- **Catatan:** `patient-count` ("n pasien") di halaman Pasien hanya tampil bila ada baris (tidak diubah; D-273 tidak menyebutnya).
- **Penyimpangan:** tidak ada.

## Hasil F2 (23 Nov 2026, kunci `/tmp/toothfairy-f2.lock`, `phpunit.lane.xml` untuk Pest; Concurrency dengan `phpunit.xml` asli)

| Pemeriksaan | Hasil | Log |
|---|---|---|
| `vendor/bin/pint --test` | hijau | `f2-pint.log` |
| `vendor/bin/phpstan analyse --memory-limit=1G` | 0 galat | `f2-phpstan.log` |
| Pest paralel (`--parallel --testsuite=Unit,Feature,Browser`) | 6.113 test: 6.076 lulus, **37 gagal — semuanya `Timeout 5000ms exceeded`** (Playwright, di 26 berkas Browser termasuk halaman yang tidak disentuh jalur ini: login, odontogram, registrasi) saat beban mesin 24–35 (worktree lain berjalan bersamaan; satu putaran memakan ±1 jam 40 menit) | `f2-pest-parallel.log` |
| Ulang serial 26 berkas yang timeout (beban turun) | 347 test: 339 lulus, 8 gagal timeout (`f2-pest-rerun-1.log`) → 7 berkas diulang: 138 test, 136 lulus, 2 timeout (`f2-pest-rerun.log`) → `StaffWalkInCreateTest` + `StaffAppointmentShowTest` diulang: **27/27 lulus** (`f2-pest-rerun-3.log`). Tidak ada kegagalan assertion di seluruh putaran | log di atas |
| Pest Concurrency (serial, `phpunit.xml` asli) | 9/9 (464 assertion) | `f2-pest-concurrency.log` |
| `npx vp check resources vite.config.ts` | hijau (600 berkas terformat, 0 peringatan) | `f2-check.log` |
| `npm run types:check` | bersih | `f2-types.log` |
| Vitest | 1.622/1.622 (211 berkas) | `f2-vitest.log` |

Kegagalan timeout bukan akibat jalur ini: berkas yang sama lulus saat beban rendah, dan tidak satu pun assertion gagal. Worker lain sebaiknya tidak menjalankan Pest paralel bersamaan dengan beban sebesar itu.
