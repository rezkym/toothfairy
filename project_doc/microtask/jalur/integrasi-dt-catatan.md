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
| tests/Unit/Support/ListPaginationTest.php:11 | `PER_PAGE` = 20 (satu kasus) | `PER_PAGE` = 10; kasus baru :15 pilihan 10/20/25/30/40/50, bawaan = pilihan pertama, `MAX_PER_PAGE` = 50 = pilihan terakhir; :21 `rules()` = `nullable`+`integer` (kunci bawaan dan kunci lain); :26 `perPage()` (dataset: pilihan sah, string URL, 3, 51, 0, −5, 99999, null → 10); :44 kunci bawaan dan kunci halaman multi-daftar | D-286 (1)(2)(3)(4), D-299 j13/j14 |
| tests/Feature/Admin/AuditLogTest.php:83, :114 | `logs.meta.per_page` = 20 | `logs.meta.per_page` = 10 | D-286 |
| tests/Feature/Admin/AuditLogTest.php:191 | Paginasi 20/halaman; fixture 25 baris (halaman 2 = 5 baris) | Paginasi 10/halaman; fixture 15 baris (halaman 1 = 10, halaman 2 = 5), `per_page`/`from`/`to` = 10/1/10 dan 10/11/15 | D-286 |
| tests/Feature/Admin/AuditLogTest.php:222 | `has('logs.data', 20)` dari 21 baris | `has('logs.data', 10)` dari 11 baris (bentuk `{data, meta, links}` tidak berubah) | D-286 |
| tests/Feature/Admin/AuditLogTest.php:206 (baru) | — (belum ada test `per_page` untuk daftar ini) | `per_page=20` dipakai; 3, 51, 0, −1, 99999 → 200 dengan `meta.per_page` = 10; `abc` dan `10.5` → redirect dengan galat `per_page` (`IndexAuditLogRequest` bukan keluarga `SearchListRequest`) | D-286 (2), D-299 j13 |
| tests/Feature/Admin/AuditLogSortTest.php:114 | `logs.data` 20 baris di halaman 1; fixture 25 baris | 10 baris; fixture 15 baris (halaman 2 tetap 5 baris) | D-286 |
| tests/Feature/Admin/UserAuditLogPaginationTest.php:48 dan :74 | Judul menyebut "halaman 20 baris"; fixture audit log 25 baris | Judul "halaman penuh 10 baris"; fixture audit log `PER_PAGE + 5` baris (halaman 2 = 5 baris) | D-286 |
| tests/Feature/Admin/BranchConsentTextListTest.php:34, :81 | 25 baris; indeks tetap `data.19`/`$branches[19]`/`[20]`/`$versions[19]`; `meta.total` 25 | `PER_PAGE + 5` baris; indeks diturunkan dari `ListPagination::PER_PAGE` (`PER_PAGE − 1`, `PER_PAGE`); `meta.total` = `PER_PAGE + 5` | D-286 |
| tests/Feature/Admin/DoctorListTest.php:50, :100 | 25 dan 22 baris; indeks `data.19`/`[19]`/`[20]`; `meta.total` 25/22 | `PER_PAGE + 5` dan `PER_PAGE + 2` baris; indeks dan total diturunkan dari `ListPagination::PER_PAGE` | D-286 |
| tests/Feature/Admin/WhatsappDeliveryListTest.php:43 | 25 baris; indeks `data.19`/`$rows[24]`; `meta.total` 25 | `PER_PAGE + 5` baris; indeks dan total diturunkan dari `ListPagination::PER_PAGE` | D-286 |
| tests/Feature/Admin/WhatsappConnectionTest.php:129 | "20 per halaman, bukan lagi 10": 11 baris tampil sekaligus (`has('deliveries.data', 11)`, `data.10` = baris tertua) | 10 baris di halaman 1 (`ListPagination::PER_PAGE`, `meta.total` 11); baris tertua pindah ke halaman 2 (`?page=2` memuat satu baris, id yang sama); sisa test (urutan, kolom whitelist, penyamaran nomor) tidak diubah | D-286 |
| tests/Feature/Appointments/AppointmentApprovalIndexTest.php:53 | `approvals.meta.per_page` = 20 | `approvals.meta.per_page` = `ListPagination::PER_PAGE` (10) | D-286 |
| tests/Feature/Appointments/AppointmentApprovalIndexTest.php:220 | 21 baris; halaman 1 = 20, halaman 2 = 1; `pendingApprovalsCount` 21 | `PER_PAGE + 1` baris; halaman 1 = `PER_PAGE`, halaman 2 = 1; `pendingApprovalsCount` = `PER_PAGE + 1` | D-286 |
| tests/Feature/Appointments/ApprovalSortTest.php:98 | Halaman 2 = `['Anggi 18', 'Anggi 19', 'Anggi 20']` (angka tetap 20) | Halaman 2 = tiga baris terakhir yang diturunkan dari `ListPagination::PER_PAGE` (`Anggi 08..10` pada 10); fixture dan baris prioritas tidak berubah | D-286 |
| tests/Feature/Appointments/SelectedAppointmentsAccessTest.php:58 (dataset :75) | Batas `ids` aksi massal = `PER_PAGE + 1` ditolak 422 (bawaan lama 20 → 21 id) | `MAX_PER_PAGE + 1` (51) ditolak 422 `ids` untuk setujui dan tandai tidak hadir, tanpa mengubah data | D-286 (5) |
| tests/Feature/Appointments/SelectedAppointmentsAccessTest.php:78 (baru) | — (hanya sisi atas batas yang diuji) | Tepat `MAX_PER_PAGE` (50) id diterima validasi (tanpa galat sesi, data tidak berubah) untuk kedua endpoint — batas bawah penjaga: pada kode lama (batas `PER_PAGE`) test ini merah | D-286 (5) |
| tests/Feature/Assistants/AssistantListPaginationTest.php:27 | `assistants.data.19.name` = `Asisten 20` | `data.{PER_PAGE−1}.name` = `sprintf('Asisten %02d', PER_PAGE)` (fixture sudah `PER_PAGE + 1`) | D-286 |
| tests/Feature/Assistants/AssistantListPaginationTest.php:41, :59 (baru) | — (kunci `*_per_page` halaman multi-daftar belum diuji) | `assistants_per_page` tidak memengaruhi `invites` dan sebaliknya; `per_page` polos tidak dipakai halaman ini; tautan halaman membawa kedua kunci; 3/51/0 → bawaan 10 tanpa galat; `abc` → galat validasi pada kuncinya | D-286 (2)(4), D-299 j13 |
| tests/Feature/MedicalRecords/ChangeRequestIndexTest.php:36 | `changeRequests.meta.per_page` = 20 | = `ListPagination::PER_PAGE` | D-286 |
| tests/Feature/MedicalRecords/ChangeRequestIndexTest.php:75 | 22 terminal; halaman 1 = 20, halaman 2 = 2 (`$items[21]` Disetujui; halaman 2 `data.0` = Ditolak dengan catatan) | `PER_PAGE + 3` terminal; halaman 1 = `PER_PAGE`, halaman 2 = 3 (`$items[PER_PAGE+2]` tetap Disetujui; catatan penolakan kini pada `data.1`, karena pola status berulang tiga) — nilai yang diperiksa sama | D-286 |
| tests/Feature/Patient/PatientHistoryListsTest.php:48, :89 | 22 kunjungan (`meta` total 22, `to` 20); 25 jadwal kontrol (total 25) | `PER_PAGE + 2` kunjungan (`to` = `PER_PAGE`); `PER_PAGE + 5` jadwal kontrol (dua halaman, urutan D-189 lintas halaman tetap diperiksa utuh) | D-286 |
| tests/Feature/Patients/StaffPatientListTest.php:34, :55 | 23 pasien, halaman 1 = `range(1, 20)`, `to` 20; 21 pasien, halaman 2 = `Cocok Uji 21` | `PER_PAGE + 3` pasien, halaman 1 = `range(1, PER_PAGE)`; `PER_PAGE + 1` pasien, halaman 2 = `Cocok Uji (PER_PAGE+1)` | D-286 |
| tests/Feature/Patients/StaffPatientSearchTest.php:115 | 22 pasien; halaman 1 = 1..20, halaman 2 = 21..22 | `PER_PAGE + 2` pasien; halaman 1 = 1..`PER_PAGE`, halaman 2 = (`PER_PAGE`+1)..(`PER_PAGE`+2) | D-286 |
| tests/Feature/Patients/StaffPatientSortTest.php:93 | 21 pasien; halaman 1 urut turun dimulai `Cocok Urut 21` | `PER_PAGE + 1` pasien; halaman 1 dimulai `Cocok Urut (PER_PAGE+1)`, halaman 2 `Cocok Urut 01` | D-286 |
| tests/Feature/Patients/StaffPatientTabListsTest.php:54, :110, :132 | Kunjungan 22 (`to` 20); Kontrol 23 (halaman 1 = 20); Lampiran 22 (halaman 1 = 20) | Kunjungan `PER_PAGE + 2`; Kontrol `PER_PAGE + 3` (halaman 1 = `PER_PAGE`, halaman 2 = 3); Lampiran `PER_PAGE + 2` (halaman 1 = `PER_PAGE`) | D-286 |
| tests/Feature/Schedules/ScheduleListPaginationTest.php:32 | `$exceptions[20]` (halaman 2 pengecualian) | `$exceptions[PER_PAGE]` (fixture sudah `PER_PAGE + 1`) | D-286 |
| tests/Feature/Schedules/ScheduleListPaginationTest.php:46, :61 (baru) | — (kunci `schedules_per_page`/`exceptions_per_page` belum diuji) | Kedua kunci mandiri (20 untuk jadwal tidak mengubah pengecualian, 25 untuk pengecualian tidak mengubah jadwal; tautan halaman membawa keduanya); 3/51/0 → bawaan 10; `abc` → galat validasi pada kuncinya | D-286 (2)(4), D-299 j13 |
| tests/Feature/Schedules/SessionListPaginationTest.php:29 | `sessions.data.19.id` = `$sessions[19]`, `$sessions[20]` | `data.{PER_PAGE−1}.id` = `$sessions[PER_PAGE−1]` dan `$sessions[PER_PAGE]` | D-286 |
| tests/Feature/Schedules/SessionListPaginationTest.php:40 (baru) | — (`per_page` daftar sesi belum diuji) | `per_page=20` dipakai dan dibawa tautan halaman; 3/51/0/−1 → 10 tanpa galat; `abc` → galat validasi | D-286 (2), D-299 j13 |
| tests/Feature/Admin/UserListFilterTest.php:24, :33, :41, :49, :56, :66, :74, :159, :171 | `users` = daftar datar (`users.0.id`, `has('users', n)`); `ulIds()` membaca `props['users']` | `users.data.*` (`users.data.0.id`, `has('users.data', n)`, `props['users']['data']`); nilai yang diperiksa (id, urutan, izin, flag kewenangan) tidak diubah | D-289 (4) |
| tests/Feature/Admin/UserListFilterTest.php:94 | `pagination` = {current_page 1, last_page 1, per_page 20, total 0, from null, to null} sebagai prop tingkat atas | `users.meta` memuat nilai yang sama dengan `per_page` 10; `pagination` dan `links` tingkat atas tidak ada (`missing`) | D-286, D-289 (4) |
| tests/Feature/Admin/UserListFilterTest.php:101 | 25 akun, halaman 1 = 20, halaman 2 = 5; `pagination` tingkat atas | 15 akun, halaman 1 = 10, halaman 2 = 5; `users.meta` (`current_page`, `last_page`, `per_page` 10, `total`, `from`, `to`) dan `users.links.prev/next` | D-286, D-289 (4) |
| tests/Feature/Admin/UserListFilterTest.php:116 (baru) | — (`per_page` tidak diuji untuk `admin/users`) | `per_page` 25 dan 50 dipakai; 3, 51, 0, −1, 99999 → `users.meta.per_page` = 10 dengan total tetap; `abc`/`10.5` → galat validasi; tautan halaman 2 membawa `per_page=25` | D-286 (2), D-299 j13 |
| tests/Feature/Admin/UserManagementTest.php:25 | `where('users', [...])` dan `missing('users.0.password')` dst. | `where('users.data', [...])` dan `missing('users.data.0.…')`; whitelist kolom Resource tidak berubah | D-289 (4) |
| tests/Feature/Admin/UserAuditLogPaginationTest.php:35 | `has('users', PER_PAGE)`, `links.prev/next` tingkat atas, fixture 28 akun | `users.data`, `users.links.prev/next`; `links` dan `pagination` tingkat atas `missing`; fixture `PER_PAGE + 4` (halaman 2 = 4 baris) | D-286, D-289 (4) |
| tests/Feature/Admin/AdminBranchUserManagementTest.php:80, :88, :109 | `inertiaProps('users')` (daftar datar) | `inertiaProps('users.data')` | D-289 (4) |
| tests/Feature/Admin/AdminBranchUserManagementTest.php:138 | Pemegang `users.manage` non-Admin melihat semua akun pada satu halaman (fixture > 10 akun) | Permintaan memakai `?per_page=MAX_PER_PAGE` agar seluruh akun fixture (> 10) ada pada satu halaman; harapan (`toContain` pasien, Admin, Superadmin, dokter cabang lain) tidak berubah dan tetap membuktikan lingkup global | D-286 (2), D-289 (4) |
| tests/Feature/Admin/AdminBranchAssignmentTest.php:208 | `props['users']` lalu `keyBy('id')` | `props['users']['data']` | D-289 (4) |
| tests/Feature/Admin/UserActionRulesTest.php:287 | `inertiaProps('users')` | `inertiaProps('users.data')` | D-289 (4) |
| tests/Feature/Admin/UserPhoneChangeTest.php:185 | `props['users']` lalu `firstWhere('id')` | `props['users']['data']` | D-289 (4) |

Catatan T1 (30 Nov 2026, worker T1, `php artisan test --parallel --testsuite=Unit,Feature` pada lane `wt_integrasi_t1`):

- **Hasil:** garis awal lokal 59 merah (54 gagal + 5 galat, di 26 berkas, sama dengan I0 d1+d2) → **0 merah**; suite penuh 5.368 test lulus (5.341 + 27 test baru), `vendor/bin/pint --test` lulus. Tidak ada `skip`/`todo`/`markTestSkipped` baru. Kode produksi tidak diubah.
- **Pengelompokan penyebab:** (a) bawaan 10 baris / `per_page` [D-286] (daftar pada tabel di atas); (b) props `admin/users` = Resource collection [D-289] pada 7 berkas (UserListFilterTest, UserManagementTest, UserAuditLogPaginationTest, AdminBranchUserManagementTest, AdminBranchAssignmentTest, UserActionRulesTest, UserPhoneChangeTest); (c) batas `ids` aksi massal = `MAX_PER_PAGE` [D-286 (5)] pada `SelectedAppointmentsAccessTest`. Tidak ada merah yang penyebabnya di luar D-285..D-299; tidak ada `ask`.
- **Cara fixture disesuaikan:** angka literal 20/21/22/25 yang menyatakan "lebih dari satu halaman" diganti ekspresi dari `ListPagination::PER_PAGE` (mis. `PER_PAGE + 5`) di berkas yang sudah mengimpor konstanta itu (atau yang saya tambahi impor-nya); makna "halaman 2 berisi 1–5 baris" dipertahankan. Di berkas yang sebelumnya memakai angka literal untuk `meta.per_page` (`AuditLogTest`, `UserListFilterTest`) nilai kontrak D-286 (10) ditulis literal, karena itu yang diuji.
- **Test baru untuk kontrak D-286 yang belum punya test** (di berkas yang sudah ada, tanpa berkas baru): `per_page` di luar pilihan → 200 dan `meta.per_page` = 10 (Audit log, Pengguna, Sesi, dan ketiga `*_per_page` halaman multi-daftar); `per_page=abc` → galat validasi (redirect dengan error `per_page`); kunci `*_per_page` mandiri di `staff/assistants` dan `staff/schedules`; batas atas `ids` tepat 50. **Bukti merah:** dengan `PER_PAGE_OPTIONS` dibalik sementara ke `[20, 10, …]` (perilaku lama: bawaan 20) dan batas `ids` diturunkan ke `PER_PAGE`, 18 dari test yang diubah/baru merah (`T1-merah-bukti.log`); dengan `invites_per_page` sementara dialihkan ke kunci `assistants_per_page`, test kunci mandiri merah. Keduanya dikembalikan (`git status app/` bersih). Test kunci mandiri `staff/delegations` tidak ditambah: pola sama dengan asisten/jadwal dan test dasarnya (`DelegationListPaginationTest`) sudah memakai `PER_PAGE`; dapat ditambah bila diminta.
- **Pemeriksaan d7 (hijau di garis awal padahal memakai `ListPagination::PER_PAGE`):** `ApprovalSearchTest`, `AssistantListSortTest`, `DelegationListPaginationTest`, `DelegationListSortTest`, `ChangeRequestSearchTest`, `ChangeRequestSortTest`, `SessionListSortTest`. Semuanya memakai `PER_PAGE + 1` baris sebagai fixture dan `has(..., PER_PAGE)` sebagai harapan, jadi tetap menguji "lebih dari satu halaman" pada bawaan 10 (nilai bawaan baru ikut konstanta). Masih bermakna, tidak diubah. Satu komentar usang ("20 per halaman") di `AuditLogPracticeScopeTest.php:76` diperbarui (fungsi `scopeIds()` menelusuri semua halaman, tidak bergantung pada angkanya).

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
