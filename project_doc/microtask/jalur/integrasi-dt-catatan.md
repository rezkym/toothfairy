# Catatan jalur integrasi Data Table (penyelarasan test) — [D-285..D-299]

Diisi oleh worker test integrasi: **T1** (Pest Unit/Feature), **T2** (Vitest + `tsc`), **T3** (Pest Browser). Tiap worker hanya mengisi bagiannya. Pola isi mengikuti catatan jalur M13 (mis. [`m13-l-catatan.md`](m13-l-catatan.md)): harapan lama → harapan baru + D-xx.

## Kepala

- **Tujuan:** menggabungkan `ready-to-staging` dan `experimental/datatable-shadcn` ke `staging` tanpa kode rusak. Test lama yang harapannya sudah diganti keputusan D-285..D-299 diselaraskan **berdasarkan keputusan itu saja** (`08-testing.md` §0 dan §3b); dokumen diperbarui lebih dulu, test sesudahnya.
- **Branch:** `chore/integrasi-staging-datatable` (dari `staging` `d37ed82`; isi: `staging` + `ready-to-staging` + `experimental/datatable-shadcn`, dua commit merge, tanpa konflik).
- **Keputusan dasar:** D-285 (semua tabel daftar menjadi Data Table), D-286 (paginasi bawaan 10 + `per_page`), D-287 (cari otomatis 300 ms, tanpa tombol "Cari"), D-288 (teks jumlah daftar dihapus), D-289 (daftar `<ul>` menjadi tabel), D-290 (paginasi selalu tampil, pesan kosong rata tengah di ponsel), D-291 (satu bar atas untuk semua daftar), D-292 (pemilih tanggal dengan pilihan cepat), D-293 (paket `react-day-picker` + `@radix-ui/react-popover`), D-294 (paginasi bernomor), D-295 (Laporan memakai bar atas tanpa cari), D-296 (hapus `approvalsCountText`, `sessionsCountText`, `isCompleteDate` bersama test-nya), D-297 (tombol baris 44px ponsel / 32px mulai 768px), D-298 (tinggi baris `patient/visits` diukur di `tr`), D-299 (item terbuka memakai default kode).
- **Aturan:**
  - Setiap baris tabel di bawah menyebut D-xx pendukungnya. Harapan yang tidak punya D-xx pendukung tidak diubah; bila merah, laporkan dan tanya.
  - Titipan yang harus utuh: `formatPhone` (D-282), `ListUsers::matchKeyword` (OQ-58), `Appointment::rescheduledAppointment()` (D-279).
  - Worker menulis nomor baris dari berkas **setelah** perubahannya.

## T1 — Pest Unit/Feature

| Berkas:baris | Harapan lama | Harapan baru | Dasar (D-xx) |
|---|---|---|---|
| | | | |

## T2 — Vitest + tsc

| Berkas:baris | Harapan lama | Harapan baru | Dasar (D-xx) |
|---|---|---|---|
| T2b: `components/data-table/data-table-pagination.test.tsx:1` | (belum ada test) | `pageItems` (pola nomor + elipsis, celah satu halaman diisi, siblings), `DataTablePagination` (aria-current, "Ke halaman N", « ‹ › », pola lebar 640/768px, page=1 tidak ditulis ke URL, selalu tampil dan nonaktif). Satu `it` ("Ke halaman terakhir" aktif di `?page=99` dari 12) sempat merah karena kode menyimpang dari design/04 §7.4; kode `data-table-pagination.tsx` diperbaiki atas persetujuan user 30 Nov 2026 (hanya tombol "Ke halaman terakhir"), test tidak diubah | D-286 (1), D-290, D-294 |
| T2b: `components/data-table/data-table-info-bar.test.tsx` | (belum ada test) | Rentang "1–10 dari N" / "0 dari N", "Baris per halaman" 10/20/25/30/40/50, ganti jumlah baris → halaman 1 dan bawaan tidak ditulis, kunci per-daftar, ringkasan, "Urutkan menurut", tanpa paginator tidak dirender | D-286, D-291 (3), D-294 |
| T2b: `components/data-table/data-table-filter-select.test.tsx` | (belum ada test) | Pemicu "Dokter: Semua", `aria-label`, tanpa `<label>`, "Semua dokter" → `null`, galat server (`aria-invalid`/`aria-describedby`), ukuran 44/40px | D-291 (2) |
| T2b: `components/date-range-filter.test.tsx` | (belum ada test) | Label tombol, pilihan cepat menurut zona klinik, X lalu Y / dibalik / hari sama, kalimat bantuan, nilai sama tidak dikirim ulang, "Hapus tanggal" (tidak saat `required`), Esc + fokus kembali, dua bulan vs satu bulan, Senin awal pekan, `maxDays` | D-292 (1), (3), D-295 |
| T2b: `components/date-picker-filter.test.tsx` | (belum ada test) | Hari ini/Besok menurut zona klinik, `required` tanpa "Hapus tanggal", "Semua tanggal", kalender satu tanggal | D-292 (2), D-121 |
| T2b: `components/ui/calendar.test.tsx`, `components/ui/popover.test.tsx` | (belum ada test; pola test primitif `ui/*` ada) | Sel 44px/36px, penanda hari ini `--brand-pink-soft` + teks gelap, ujung/tengah rentang, tanpa warna mentah; popover `shadow-float`, Esc + fokus kembali | D-292 (4), D-293, D-299 i1/i3 |
| T2b: `hooks/use-debounced-search.test.tsx` | (belum ada test) | 300 ms, ketik ulang mengulang hitungan, Enter langsung, kata sama tidak dikirim, kosong dikirim, `minLength` 2, `replace: true`, balapan cari + filter (batal, kirim ulang sekali, event non-filter diabaikan, kunjungan milik hook sendiri diabaikan) | D-287 (1), (2), (4) |
| T2b: `exception-table`, `patient-visit-table`, `patient-follow-up-table`, `staff-visit-history-table`, `patient-medical-file-table`, `staff-patient-follow-up-table` (`*.test.tsx`) | (belum ada test) | Kolom, isi baris, `data-test` (D-289), tombol `h-11 md:h-8`, tanpa urut kolom dan tanpa teks jumlah, bar info + paginasi bernomor selalu tampil (kunci `exceptions_*`), keadaan kosong di dalam tabel | D-285, D-286 (4), D-288, D-289, D-290, D-294, D-297, D-299 j1/j8 |
| T2b: `visits-history/patient-visit-table.test.tsx` (kasus tanggal lintas hari) | (kasus ini ada di `patient-visit-list.test.tsx`, dihapus T2a karena komponennya diganti) | 2036-11-09 17.30 UTC di Asia/Makassar tampil "Senin, 10 November 2036" (zona cabang) pada baris `<tr>` tabel | D-289, D-73, D-192 |
| | | | |

## T3 — Pest Browser

| Berkas:baris | Harapan lama | Harapan baru | Dasar (D-xx) |
|---|---|---|---|
| | | | |

## Garis awal (sebelum penyelarasan test)

Diukur worker I0 pada `4982504` (30 Nov 2026), tanpa perbaikan apa pun; laporan lengkap di luar repo (`storage/logs/orca/integrasi-dt/I0-LAPORAN.md`, di-ignore git). Ringkasan sebagai titik awal:

| Pemeriksaan | Hasil garis awal |
|---|---|
| `vendor/bin/pint --test` | lulus, 0 pelanggaran |
| `vendor/bin/phpstan analyse --memory-limit=1G` | lulus, 0 galat |
| `npm run check` | lulus setelah `npm --prefix whatsapp-service ci` (0 galat/format di aplikasi; sebelumnya merah hanya karena `whatsapp-service/node_modules` belum ada di worktree baru) |
| `npm run types:check` | **54 galat** di 17 berkas, semuanya berkas test |
| `npm run test` (Vitest) | 214 berkas: 177 lulus, **37 gagal** (36 dengan test gagal + 1 gagal dimuat); 1.635 test: 1.514 lulus, **121 gagal** |
| `npm run build` | lulus |
| Pest paralel `--testsuite=Unit,Feature,Browser` | 6.130 test: 5.995 lulus, **135 merah** (130 gagal + 5 galat "Undefined array key") |
| Pest Concurrency (serial) | lulus, 9/9 |

Rincian merah Pest (135):

| Kelompok | Merah | Sudah diperkirakan sebelum integrasi | **Tidak** diperkirakan |
|---|---|---|---|
| Pest Unit | 1 | 1 | 0 |
| Pest Feature | 58 | 48 | 10 |
| Pest Browser | 76 | 69 | 7 |
| **Pest total** | **135** | **118** | **17** |
| Vitest (per berkas) | 37 | 31 | 6 berkas (13 test) |
| `tsc` | 54 galat / 17 berkas | 54 | 0 |

Catatan dari I0 untuk T1–T3:

- Dari 17 Pest yang tidak diperkirakan, 13 efek perubahan kontrak/teks yang sama dengan yang diperkirakan (bawaan 10 baris, props `users` berbentuk `{data, meta, links}`, teks jumlah `audit-log-count` dihapus). Empat test di empat berkas sempat **tidak pasti**:
  - `StaffVisitFilesTest` dan `StaffPatientShowTest` (tinggi tombol baris 32px di 768px): diputuskan **D-297**;
  - `PatientVisitsTest` (tinggi diukur pada tautan, bukan baris): diputuskan **D-298**;
  - `AuditLogDataTableFlowTest:81` (Timeout; klik `[data-test="audit-log-pagination"] div > :last-child`): kemungkinan hanya selektor usang karena paginasi bernomor [D-294], belum diperiksa di DOM. T3 memeriksa dulu; bila ternyata kode yang salah, tanya.
- Vitest: 6 berkas (13 test) yang tidak diperkirakan: `audit-log-table.test.tsx`, `tooth-condition-table.test.tsx` (butuh `usePage`), `data-table-query.test.tsx` (`DEFAULT_QUERY_KEYS` kini punya `perPage`), `pages/admin/doctors.test.tsx`, `pages/patient/follow-ups/index.test.tsx`, `pages/patient/visits/index.test.tsx` (mock `usePage` tanpa `url`).
- Hijau di garis awal padahal diperkirakan merah (T3/T2 periksa apakah masih menguji perilaku baru, tanpa melemahkan harapan): `DoctorManagementFlowTest`, `BranchManagementFlowTest`, `ConsentTextManagementFlowTest`, `WhatsappConnectionFlowTest`, `ToothConditionManagementFlowTest`, `ToggleSizeTest`, `TouchTargetSizeTest`, `ControlSizeCleanupTest`, Vitest `data-table-source.test.tsx`, `data-table-toolbar.test.tsx`, `kit-adoption-jalur-*`.
- Tidak ada test labil di garis awal; `DoctorStatusBranchFlowTest` hijau (D-284 bertemu tabel Dokter yang baru; tetap diperiksa).
- Lane DB uji worktree integrasi: `toothfairy_poli_gigi_wt_integrasi_testing` lewat `phpunit.lane.xml` (di-ignore git).
