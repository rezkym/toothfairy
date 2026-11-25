# INTEGRASI-DATATABLE.md — Catatan untuk agent integrasi

Branch kode: `experimental/datatable-shadcn` (worktree `datatable_fix`), dibuat dari `d37ed82`. Isinya: perombakan semua tabel daftar menjadi Data Table shadcn/TanStack (perintah user, 25 Nov 2026). Dikerjakan lima worker (W1–W5) + orchestrator.

Berkas ini **bukan** dokumen proyek. Ini bahan kerja untuk agent yang nanti menggabungkan branch ini dan menyelaraskan `project_doc/`. Tidak ada berkas `project_doc/**`, `AGENTS.md`, `CLAUDE.md`, `SOUL.md`, atau `DESIGN.md` yang diubah di branch ini. Tidak ada test yang diubah atau dimatikan.

> **Peringatan nomor dan dokumen terbaru.** Dokumen terbaru ada di branch **`ready-to-staging`** (PRD v1.5, decision log sampai **D-281**), **bukan** `staging`. Perbarui `project_doc/` di atas `ready-to-staging`; jangan menimpa dokumen dengan versi `staging` yang lama. Nomor keputusan perombakan ini mulai dari **D-282** (nomor bisa bertambah lagi; agent integrasi wajib membaca baris "Ringkasan status" `ready-to-staging`). Agent integrasi **wajib mengecek baris "Ringkasan status"** di `project_doc/10-decision-log.md` pada `ready-to-staging` saat integrasi, karena nomornya bisa sudah bertambah. Nomor D-282…D-287 di bagian (c) hanya usulan urutan.

---

## (a) Perintah user (25 Nov 2026) dan keputusan user di sesi ini

Perintah user: **semua tabel daftar menjadi Data Table shadcn/TanStack penuh.**

- **Cakupan semua tabel.** Semua tabel daftar, bukan hanya delapan di D-265. Daftar `<ul>` yang menampilkan data daftar juga menjadi tabel.
- **Cari otomatis dengan jeda.** Tombol "Cari" dihapus.
- **Paginasi bawaan TanStack + `DataTablePagination` shadcn**, dengan pilihan jumlah baris `per_page`. Tidak di-hardcode. Selalu tampil.
- **Teks jumlah dihapus** (mis. "{n} pasien", "{n} pendaftaran").
- **Daftar harus berbentuk tabel bergaris.** Keluhan user: "tidak ada garis, tidak ada pemisah, benar-benar cuma teks yang diberi spasi".
  - Garis tabel sudah dicek di 1440/768/390: bingkai dan garis antar baris jelas.
  - **Tetap tanpa garis tegak** antar kolom (D-273). Token `--table-border` tidak diubah.
- **Antrean (`staff/queue`) tanpa cari dan tanpa paginasi.**
- **Tanpa test berat.** Pest/Vitest/Dusk/PHPStan penuh tidak dijalankan. Test lama yang merah tidak diubah dan tidak dimatikan, hanya didaftar (bagian g).
- Dokumen proyek tidak ditulis di branch ini; penyelarasan dikerjakan agent integrasi.

### Keputusan user tambahan (25 Nov 2026, dikerjakan W5)

1. **Tiga panel `staff/visits/show` menjadi Data Table bergaris.** `MedicalFileList` (tab Lampiran), `StaffFollowUpList` (tab Kontrol), `StaffVisitHistoryList` (tabel "Riwayat kunjungan dari dokter lain") tidak lagi `<ul>` dalam `Card`.
   - Teks jumlah "{n} lampiran/jadwal kontrol/kunjungan" dihapus.
   - Aksi (sakelar visibilitas, "Unduh", "Ubah", menu titik tiga, "Lihat kunjungan") pindah ke kolom.
   - Isi yang tampil dan aturan visibilitas data klinis tidak berubah (D-128/D-132); Resource, scope, dan Policy tidak disentuh.
   - Tanpa cari dan tanpa paginasi (dimuat utuh, seperti `admin/tooth-conditions`); tidak ada paginasi server baru.
2. **`per_page` dibatasi ke pilihan shadcn (10/20/25/30/40/50).** Nilai bilangan bulat lain di URL (mis. `?per_page=3`, `51`, `0`, `99999`) tidak menjadi galat: server memakai bawaan 10, sehingga pemilih "Baris per halaman" selalu terisi. Nilai yang bukan bilangan bulat (`?per_page=abc`) tetap ditolak validasi `integer` (alihkan kembali dengan galat, perilaku Laravel biasa untuk GET).

---

## (b) Keputusan orchestrator (dasar: perintah user 25 Nov)

1. **Jeda cari 300 ms** (`LIST_SEARCH_DEBOUNCE_MS`). Tombol "Cari" dihapus di semua pemakai `SearchField`. Enter mengirim langsung.
2. **`replace: true`** pada kunjungan cari. Tombol Kembali tidak melewati tiap pencarian.
3. **Minimal 2 huruf** untuk halaman pasien/riwayat/kontrol (`PATIENT_LIST_SEARCH_MIN_LENGTH = 2`). Satu huruf tidak dikirim.
4. **`per_page`:** aturan `nullable|integer`; `ListPagination::perPage()` memakai nilainya hanya bila ada di `ListPagination::PER_PAGE_OPTIONS` (10/20/25/30/40/50, cermin `PAGE_SIZE_OPTIONS` frontend), selain itu bawaan **10** (`PER_PAGE`). Maksimum **50** (`MAX_PER_PAGE`, opsi terakhir). *(Diubah W5; semula `min:1|max:50` yang menjawab 422 untuk nilai di luar rentang.)*
5. **Kunci `*_per_page`** untuk halaman multi-daftar (bagian d).
6. **`SelectedAppointmentsRequest`:** batas `ids` aksi massal = `MAX_PER_PAGE` (50), bukan `PER_PAGE`.
7. **Teks jumlah dihapus:** persetujuan, permintaan perubahan, sesi, "{n} pasien", audit log "{n} catatan", admin "{n} pengguna/dokter/cabang/versi/pengiriman", judul kartu "{n} kunjungan/lampiran/jadwal kontrol" (tab pasien).
   - **Tetap:** rentang paginasi "1–10 dari N", ringkasan "N dari M baris dipilih", dan alert prioritas persetujuan (bukan teks jumlah daftar).
8. **Daftar `<ul>` → Data Table:** pengecualian jadwal, tab Kunjungan/Lampiran/Kontrol di `staff/patients/show`, `patient/visits`, `patient/follow-ups`, dan (W5) tiga panel `staff/visits/show`. **`patient/family-members` tidak diubah** (kartu anggota keluarga, bukan daftar berpaginasi).
9. **Audit log:** kolom teks "Pengguna" ikut cari otomatis; filter pilihan (jenis, tanggal) terkirim saat berubah, tanpa tombol.
10. **`admin/users`:** props diseragamkan menjadi `Resource::collection` (`data/meta/links`).
11. **Daftar Kelompok 2 dan 3 tanpa urut kolom baru** (`enableSorting` false bawaan). Whitelist `ListSort` tidak ditambah.
12. **`admin/tooth-conditions`:** Data Table tanpa cari dan tanpa paginasi (daftar referensi kecil, `get()`).
13. **DB uji terpisah:** `toothfairy_poli_gigi_wt_datatable` (dan `..._wt_datatable_testing` untuk Pest). Port worktree: app 8031, Vite 5201.
14. **Satu hook cari:** logika jeda hanya di `useDebouncedSearch` (dipakai `SearchField` dan filter "Pengguna" audit log).

---

## (c) Keputusan lama yang berubah, dan usulan nomor D-xx (mulai D-282)

Setiap baris: keputusan lama → apa yang berubah → usulan nomor baru. Agent integrasi memberi nomor final dan menulisnya di `10-decision-log.md`; jangan mengubah teks keputusan lama diam-diam, tulis "Diganti sebagian oleh D-xxx".

| Keputusan lama | Yang berubah | Usulan |
|---|---|---|
| **D-133 butir 2** (`staff/patients`: tombol "Cari" submit/Enter, tanpa debounce) | Cari otomatis setelah 300 ms, tanpa tombol; Enter langsung; kunjungan `replace`. Berlaku di semua `SearchField`. | D-284 |
| **D-133 butir 5** ("{n} pasien" dan "Menampilkan 20 pasien pertama…") | Teks jumlah dihapus; kalimat 20 pertama sudah tidak ada di kode sejak M12. | D-285 |
| **D-213 (g)** (`admin/users` paginasi 20/halaman) | Bawaan 10, bisa dipilih lewat `per_page` (pilihan 10/20/25/30/40/50). | D-283 |
| **D-255** (a) `PER_PAGE = 20`, satu nilai; (b) `ui/pagination` = satu komponen paginasi; (c) daftar "yang kini memakai `get()` penuh" wajib paginasi; (d) `admin/users` dan `admin/audit-log` pengecualian bentuk props | (a) bawaan 10, `per_page` hanya pilihan 10/20/25/30/40/50 (lainnya = bawaan, bukan galat), kunci `*_per_page` per daftar; (b) `ui/pagination` **dihapus**, diganti `DataTablePagination`; (c) uraian itu tidak sesuai kode (hampir semua sudah berpaginasi sejak M12; hanya `tooth-conditions` memang tanpa paginasi, disengaja); (d) pengecualian `admin/users` dicabut. | D-283, D-286 |
| **D-265** (delapan daftar; "tanpa `rowPaginationFeature`/`manualPagination`"; paginasi = tautan server `ui/pagination`; cari = `SearchField` tanpa jeda) | Cakupan jadi semua tabel daftar. TanStack kini memakai `rowPaginationFeature` + `manualPagination` (`pageCount`, `rowCount`, `onPaginationChange` → `router.get`). Paginasi = `DataTablePagination`. Cari otomatis. | D-282, D-283 |
| **D-268 butir 5** (tanpa `manualPagination`; paginasi tautan server) | Dibalik: `manualPagination` dipakai. | D-283 |
| **D-268 butir 10** (`PaginationMeta` tipe bersama di `ui/pagination.tsx`) | Tipe `PaginationMeta`/`PaginationLinks` pindah ke `components/paginated.ts`; `ui/pagination.tsx` dihapus. | D-283 |
| **D-273** (tabel bergaris; keadaan kosong di dalam tabel; "paginasi tetap tampil bila halaman melewati batas") | Tampilan bergaris dan keadaan kosong **tetap**, berlaku juga untuk tabel baru. Dua perubahan: (1) paginasi **selalu tampil** (menjawab OQ-52 sebaliknya dari "hanya bila melewati batas"); (2) `TableEmpty` diberi `max-md:block` supaya pesan kosong rata tengah di ponsel (menutup `[TERBUKA]` K2 di `design/04` §7.1). | D-287 |
| **OQ-48 (a)** (migrasi tabel lain ke Data Table?) | **Terjawab** oleh perintah user: semua tabel daftar. Pengecualian: `staff/reports` (tabel laporan, D-210 a, bergulir sendiri) dan `patient/family-members`. Tiga panel `staff/visits/show` kini juga Data Table (W5, bagian a). | D-286 |
| **OQ-48 (b)** (aksi pilih baris) | Tidak berubah; pilih baris tetap hanya di Persetujuan dan Antrean. | — |
| **OQ-52** (paginasi dua tabel / melewati batas) | Terjawab oleh D-287 butir 1. | D-287 |

**Usulan susunan keputusan baru (ringkas):**
- **D-282** — Perintah user 25 Nov 2026: semua tabel daftar = Data Table; antrean dan kondisi gigi tanpa cari/paginasi.
- **D-283** — Paginasi bawaan TanStack + `DataTablePagination`; `per_page` hanya 10/20/25/30/40/50 (nilai lain = bawaan 10, tanpa galat), bawaan 10, maks 50; kunci `*_per_page`; `ui/pagination` dihapus.
- **D-284** — Cari otomatis 300 ms, `replace`, minimal 2 huruf (halaman pasien), tanpa tombol "Cari".
- **D-285** — Teks jumlah dihapus (daftar rinci di bagian b butir 7).
- **D-286** — Daftar `<ul>` jadi tabel (termasuk tiga panel `staff/visits/show`); props `admin/users` berbentuk Resource collection; OQ-48 (a) terjawab.
- **D-287** — Paginasi selalu tampil; `TableEmpty` rata tengah di ponsel.

---

## (d) Kontrak baru

### Backend

```php
// app/Support/ListPagination.php
ListPagination::PER_PAGE_OPTIONS  // [10, 20, 25, 30, 40, 50]; cermin PAGE_SIZE_OPTIONS di data-table-pagination.tsx (docblock saling merujuk)
ListPagination::PER_PAGE      // 10 (= PER_PAGE_OPTIONS[0])
ListPagination::MAX_PER_PAGE  // 50 (= PER_PAGE_OPTIONS[5], opsi terbesar; batas ids aksi massal SelectedAppointmentsRequest)
ListPagination::DEFAULT_KEY   // 'per_page'
ListPagination::rules(string $key = 'per_page')   // [$key => ['nullable','integer']]
ListPagination::perPage(array $validated, string $key = 'per_page'): int   // nilai bila ada di PER_PAGE_OPTIONS, selain itu PER_PAGE

// SearchListRequest::rules() sudah memuat ListPagination::rules(); semua subkelas ikut (yang menimpa rules() memanggil parent::rules()).
$request->perPage();                       // satu daftar
$request->perPage('schedules_per_page');   // halaman multi-daftar
```

- Controller satu daftar: `->paginate($request->perPage())->withQueryString()`.
- Halaman multi-daftar menambah `...ListPagination::rules('<daftar>_per_page')` di `rules()` request-nya.
- **Resource `paginatedFor`** menerima `int $perPage` sebagai argumen terakhir: `StaffVisitHistoryResource`, `StaffMedicalFileResource`, `StaffFollowUpResource`, `PatientFollowUpResource`.
- `IndexAuditLogRequest` bukan keluarga `SearchListRequest`: `per_page` ditambahkan langsung; `ListAuditLogs::handle` memakai `ListPagination::perPage($validated)`.
- `ListUsers`, `ListDoctors`, `ListBranches`, `ListConsentTexts`, `ListWhatsappDeliveries`: parameter `int $perPage = ListPagination::PER_PAGE`.

### Kunci query

| Halaman | Kunci halaman | Kunci jumlah baris |
|---|---|---|
| Satu daftar (default) | `page` | `per_page` |
| `staff/assistants` | `assistants_page`, `invites_page` | `assistants_per_page`, `invites_per_page` |
| `staff/delegations` | `delegations_page`, `requests_page`, `my_delegations_page`, `my_requests_page` | `delegations_per_page`, `requests_per_page`, `my_delegations_per_page`, `my_requests_per_page` |
| `staff/schedules` | `schedules_page`, `exceptions_page` | `schedules_per_page`, `exceptions_per_page` (`?tab=` ikut terbawa) |
| `staff/patients/show` (tab Kunjungan/Lampiran/Kontrol) | `page` | `per_page` (hanya tab aktif yang dimuat, jadi satu kunci cukup; `?tab=` dan `q` ikut terbawa) |
| `patient/visits` | `page` | `per_page` (`?patient=` ikut terbawa) |
| `patient/follow-ups` | `page` | `per_page` |

Kunci lain: `q` (cari, bersama semua daftar satu halaman), `sort`/`direction` (hanya daftar yang punya whitelist `ListSort`).

### Frontend

- **`data-table-query.ts`:** `DataTableKeys = { page; sort; direction; perPage? }` (`perPage` kosong = `per_page`); `DEFAULT_QUERY_KEYS.perPage`; `perPageKey(keys)`; `paginationQuery(...)` (jumlah baris berubah → halaman 1; `page=1` dan jumlah bawaan tidak ditulis ke URL); `filterQuery(query, pageKeys, name, value)` (filter non-cari, mis. role).
- **`useDataTable({ columns, rows, paginator?, getRowId, url, keys?, selectable?, getRowLabel? })`:** `manualPagination`; `pageIndex = current_page - 1`, `pageSize = per_page`, `pageCount = last_page`, `rowCount = total`.
- **`DataTable`:** prop `pagination?: { label, testId? }` merender `DataTablePagination`. Tanpa `paginator` (antrean, tooth-conditions) tidak ada paginasi.
- **`DataTablePagination({ table, label, 'data-test'?, summary? })`:** `PAGE_SIZE_OPTIONS = [10, 20, 25, 30, 40, 50]`; kiri rentang "1–10 dari N" (atau `summary`); kanan "Baris per halaman", "Halaman x dari y", tombol pertama/sebelumnya/berikutnya/terakhir. **Selalu tampil.**
- **`DataTableToolbar({ url, search, pageKeys? })`:** membungkus `SearchField`; `q` dan filter lain dibaca dari URL. `search` menerima `minLength`/`maxLength`.
- **`SearchField`:** prop `minLength` (bawaan 0). Konstanta di `list-search.ts`: `LIST_SEARCH_MAX_LENGTH` 100, `PATIENT_LIST_SEARCH_MAX_LENGTH` 150, `PATIENT_LIST_SEARCH_MIN_LENGTH` 2, `LIST_SEARCH_DEBOUNCE_MS` 300.
- **`hooks/use-debounced-search.ts`:** `useDebouncedSearch({ value, minLength, visit }) → { query, processing, change, submit, cancel }`. Opsi yang dipasok ke `router.get`: `{ preserveState, preserveScroll, replace: true, onStart, onFinish }`.
- **`components/paginated.ts`:** `Paginated<T>`, `PaginationMeta` (`current_page?`, `per_page?` opsional), `PaginationLinks`, `DEFAULT_PAGE_SIZE = 10`, `singlePage()`.
- **`AdminListSection`** dipertahankan sebagai pembungkus Data Table bersama (toolbar + hook + tabel + kalimat kosong + paginasi). Prop: `id`, `data-test`, `noun`, `search`, `url`, `q`, `list`, `columns`, `getRowId`, `emptyText`, `paginationLabel`, `rowProps`.
- **Pola kolom:** kolom di module scope (`createDataTableColumnHelper`), penempatan sel ponsel di `meta.cell`, aksi baris dan data tambahan lewat context kecil per tabel (`*-context.tsx`) atau `usePage()` (zona waktu).
- **`ui/table`:** `TableEmpty` bersel `max-md:block`.

### Bentuk props `admin/users`

```
users: { data: AdminUser[], links: {first,last,prev,next}, meta: {current_page,last_page,per_page,total,from,to,path,links,...} }
filters: { q, role }
role_options, permission_options, branch_options, can_manage_all   // tidak berubah
```
Tidak ada lagi `pagination` dan `links` di tingkat atas. `UserFilters` menerima `role` (bukan `filters`) dan membaca `q`/`per_page` dari URL. `usersUrl` dihapus.

### `ListPagination` untuk tab pasien (W4)

Tab Kunjungan/Lampiran/Kontrol memakai `ShowStaffPatientRequest` (turunan `PatientSearchListRequest` → `SearchListRequest`), jadi `per_page` sudah divalidasi. Controller mengoper `$request->perPage()` ke `paginatedFor(...)`.

### Berkas daftar baru/berubah (W4)

- Baru: `components/visits-history/staff-visit-history-table.tsx`, `components/medical-files/patient-medical-file-table.tsx`, `components/follow-ups/staff-patient-follow-up-table.tsx`, `components/visits-history/patient-visit-table.tsx`, `components/follow-ups/patient-follow-up-table.tsx`.
- Dihapus: `components/ui/pagination.tsx`, `components/visits-history/patient-visit-list.tsx`, `PatientFollowUpList` (di `patient-follow-up-list.tsx`; `PatientFollowUpRow` dipertahankan, masih dipakai kartu kontrol berikutnya dan detail kunjungan pasien).
- `data-test` baru: `patient-visit-history-table`, `patient-visit-history-pagination`, `medical-file-table`, `medical-file-pagination`, `staff-follow-up-table`, `staff-follow-up-pagination`, `patient-visits-pagination`, `patient-follow-ups-pagination`. Dipertahankan: `patient-visit-history`, `patient-visit-history-{id}`, `medical-file-list`, `medical-file-{id}`, `medical-file-status-{id}`, `medical-file-download-{id}`, `medical-file-visit-{id}`, `staff-follow-up-list`, `staff-follow-up-{id}`, `follow-up-visit-{id}`, `patient-visits`, `patient-visit-{id}`, `patient-follow-ups`, `patient-follow-up-{id}`. Baris kini `<tr>` (dulu `<li>`); wadah `patient-visits` dan `patient-follow-ups` kini `<table>`.
- `PatientTabContent`: prop `timeZone` dihapus (sel membaca `clinicTimezone` lewat `usePage()`).

### Berkas panel `staff/visits/show` (W5)

Nama komponen dan propnya **dipertahankan**, hanya isinya jadi Data Table (tanpa paginator; `url` = `usePage().url`, tidak pernah dipakai karena tanpa paginasi/urut). Tidak ada daftar `<ul>` lama yang tersisa, jadi tidak ada komponen yang dihapus.
- `components/medical-files/medical-file-list.tsx` (`MedicalFileList`): kolom Berkas, Status, Diunggah, dan aksi (sakelar visibilitas bila `visibility` diberi + "Unduh"). Zona waktu dan `visibility` lewat konteks baru `medical-file-list-context.tsx`. `NoFilePermissionAlert` tetap di berkas ini (dipakai tab pasien). `FileNameCell` dipakai bersama `patient-medical-file-table.tsx` (kini diekspor dan menerima `StaffMedicalFile`).
- `components/follow-ups/staff-follow-up-list.tsx` (`StaffFollowUpList`): kolom Tanggal kontrol, Status, Saran kontrol (`ExpandableText`, dua baris lalu "Tampilkan selengkapnya"; teks utuh tetap di DOM), dan kolom aksi ("Ubah" + menu titik tiga, hanya baris `can_update`) hanya bila `actions` diberi. Aksi lewat konteks baru `staff-follow-up-list-context.tsx`.
- `components/visits-history/staff-visit-history-list.tsx` (`StaffVisitHistoryList`): memakai `visitColumns` yang kini diekspor dari `staff-visit-history-table.tsx` (kolom Tanggal, Dokter, Cabang, "Lihat kunjungan"; sama dengan tab Kunjungan pasien, tanpa duplikasi).
- `data-test`: dipertahankan `medical-file-list`, `medical-file-{id}`, `medical-file-status-{id}`, `medical-file-switch-{id}`, `medical-file-download-{id}`, `staff-follow-up-list`, `staff-follow-up-{id}`, `follow-up-edit-{id}`, `follow-up-menu-{id}`, `visit-history`, `visit-history-{id}`. Baru: `medical-file-table`, `staff-follow-up-table`, `visit-history-table`. Baris kini `<tr>` (dulu `<li>`); wadah panel `<section>` (dulu `Card` role region).
- `visit-files-panel.tsx`, `visit-follow-ups-panel.tsx`, `pages/staff/visits/show.tsx`: tidak berubah selain satu kata di docblock `show.tsx`.

---

## (e) Daftar commit per worker (`git log --oneline d37ed82..HEAD`)

**W1 — fondasi + pilot `staff/approvals`**
```
e33698e feat(table): jumlah baris per halaman per_page dari ListPagination [experimental]
85331c5 feat(table): paginasi bawaan TanStack dan DataTablePagination shadcn dengan baris per halaman [experimental]
ef6615d feat(table): cari otomatis setelah jeda 300 ms tanpa tombol Cari [experimental]
e6ed39e feat(table): pilot persetujuan memakai paginasi bersama dan tanpa teks jumlah [experimental]
```

**W2 — Kelompok 1 (pasien, permintaan perubahan, sesi, asisten, delegasi, audit log, antrean)**
```
7a35f5a feat(table): hook cari berjeda bersama dan kunjungan cari memakai replace [experimental]
a514ba9 feat(table): daftar pasien memakai jumlah baris per halaman, cari minimal 2 huruf, tanpa teks jumlah [experimental]
7d32302 feat(table): permintaan perubahan memakai jumlah baris per halaman dan tanpa teks jumlah [experimental]
fd5aa7f feat(table): sesi memakai jumlah baris per halaman, tanpa teks jumlah, dan jumlah baris terbawa saat filter berubah [experimental]
2729329 feat(table): asisten dan undangan memakai jumlah baris per halaman sendiri [experimental]
0babf08 feat(table): empat daftar delegasi memakai jumlah baris per halaman sendiri [experimental]
e007ada chore(table): rapikan format kolom cari dan filter sesi [experimental]
fa1e70a feat(table): audit log cari pengguna otomatis, filter langsung berlaku, jumlah baris per halaman, tanpa teks jumlah [experimental]
d33208d feat(table): antrean tanpa sesi tetap menampilkan tabel kosong dengan pesan di dalam tabel [experimental]
```

**W3 — Kelompok 2 (jadwal + tabel admin)**
```
87f26cc feat(table): jadwal rutin dan pengecualian menjadi Data Table dengan jumlah baris per halaman sendiri [experimental]
fd20c5e feat(table): pengguna menjadi Data Table, props berbentuk Resource collection, cari otomatis, jumlah baris per halaman, tanpa teks jumlah [experimental]
9fcb2e7 feat(table): dokter menjadi Data Table lewat pembungkus AdminListSection bersama, jumlah baris per halaman, tanpa teks jumlah [experimental]
0f78b0c feat(table): cabang menjadi Data Table dengan jumlah baris per halaman dan tanpa teks jumlah [experimental]
059f7ca feat(table): teks persetujuan menjadi Data Table dengan jumlah baris per halaman dan tanpa teks jumlah [experimental]
0ec20d6 feat(table): pengiriman WhatsApp menjadi Data Table dengan jumlah baris per halaman dan tanpa teks jumlah [experimental]
75f6009 feat(table): kondisi gigi menjadi Data Table tanpa cari dan paginasi, dengan keadaan kosong di dalam tabel [experimental]
```
Catatan: commit `9fcb2e7` memuat `AdminListSection` baru; `tsc` di commit antara `9fcb2e7` dan `0ec20d6` sempat merah, hijau lagi di `75f6009`.

**W4 — Kelompok 3 + perapian + berkas ini**
```
bde2167 feat(table): riwayat, lampiran, dan kontrol pasien memakai jumlah baris per halaman dari server [experimental]
122ec6c feat(table): tab Kunjungan, Lampiran, dan Kontrol pasien menjadi Data Table dengan cari minimal 2 huruf dan tanpa teks jumlah [experimental]
cc9c9d5 feat(table): riwayat kunjungan pasien menjadi Data Table dengan cari minimal 2 huruf dan paginasi bawaan [experimental]
c6c945d chore(table): hapus daftar kunjungan pasien lama yang digantikan Data Table [experimental]
3c4d119 feat(table): jadwal kontrol pasien menjadi Data Table dengan cari minimal 2 huruf dan paginasi bawaan [experimental]
7fa14dd feat(table): filter persetujuan membawa jumlah baris per halaman [experimental]
ca6dc78 feat(table): kolom Pengguna audit log memakai batas panjang kolom cari [experimental]
be8ccef fix(table): pesan keadaan kosong rata tengah di ponsel [experimental]
13f0ff3 refactor(table): tipe paginasi pindah ke paginated.ts dan komponen Pagination lama dihapus karena tak ada pemakai [experimental]
1d58628 fix(table): kolom Saran kontrol tab Kontrol pasien diberi lebar agar tidak sempit [experimental]
(commit terakhir W4: docs(table): catatan integrasi perombakan Data Table [experimental] — berkas ini)

**W5 — `per_page` dibatasi ke pilihan + tiga panel `staff/visits/show`**
```
32f9307 feat(table): per_page dibatasi ke pilihan baris per halaman, nilai lain memakai bawaan 10 [experimental]
8d8489c feat(table): lampiran di detail kunjungan menjadi Data Table, tanpa teks jumlah, sakelar dan unduh di kolom [experimental]
adbee4a feat(table): jadwal kontrol di detail kunjungan menjadi Data Table, tanpa teks jumlah, ubah dan menu titik tiga di kolom [experimental]
443b096 feat(table): riwayat kunjungan dokter lain di detail kunjungan menjadi Data Table memakai kolom tab Kunjungan pasien [experimental]
(commit terakhir W5: docs(table): … — berkas ini)
```
```

Berkas non-test yang sempat diubah W4 di luar daftar daftar-daftar, dan alasannya:
- `components/follow-ups/visit-follow-ups-panel.tsx` dan `components/medical-files/visit-files-panel.tsx`: hanya membuang prop `variant`/`timeZone` yang tidak dipakai lagi oleh `StaffFollowUpList`/`MedicalFileList` (varian pasien dihapus). Satu baris per berkas.

---

## (f) Dokumen yang perlu diselaraskan

Gabungan W1 §7, W2 §8, W3 §8, ditambah temuan W4. Semuanya **belum dikerjakan**.

**`project_doc/10-decision-log.md`**
- Tambah D-282…D-287 (bagian c). Tandai D-133 butir 2 dan 5, D-213 (g), D-255, D-265, D-268 butir 5 dan 10, D-273 sebagai "diganti sebagian".
- OQ-48 (a) terjawab; OQ-52 terjawab.
- D-255: uraian "yang kini memakai `get()` penuh" tidak sesuai kode. Hampir semua sudah berpaginasi.
- Perbarui baris "Ringkasan status" (D-xx berikutnya).

**`project_doc/design/04-components.md`**
- §7.1: "total di atas daftar" dihapus; keadaan kosong; tutup `[TERBUKA]` K2 (sudah `max-md:block`); "Pola ini dikemas `AdminListSection`".
- §7.1a: daftar halaman Data Table kini semua tabel daftar (tambah Pengguna, Dokter, Cabang, Teks persetujuan, WhatsApp, Kondisi gigi, Jadwal rutin, Pengecualian, tab Kunjungan/Lampiran/Kontrol pasien, `patient/visits`, `patient/follow-ups`). `approval-count`/`change-request-count` menjadi `*-list`.
- §7.2: baris "Daftar baris … pengecualian jadwal … bukan tabel" dan daftar riwayat berbentuk `<ul>` diganti tabel.
- §7.4–7.5: paginasi `ui/pagination` → `DataTablePagination` (jumlah baris per halaman, selalu tampil); tombol "Cari" → cari otomatis 300 ms, minimal 2 huruf (pasien).
- §7.7.

**`project_doc/design/06-screens.md`:** `staff/schedules`, `admin/*`, `staff/patients/show` (tiga tab), `patient/visits`, `patient/follow-ups` memakai tabel.

**`project_doc/design/07-ux-writing-accessibility.md`:** §2 (kata "Cari", "Sebelumnya/Berikutnya" → "Ke halaman sebelumnya/berikutnya", "Baris per halaman", "Halaman x dari y"); §2a (label, "N pasien" dihapus).

**`project_doc/03-system-design.md` §2.2:** props `admin/users` (Resource collection, tanpa `pagination`/`links`); `patient/visits` dan `patient/follow-ups` (`per_page`); kunci `*_per_page`.

**`project_doc/06-code-style.md`**
- §B7a: `PER_PAGE = 10` (bukan 20) dan `per_page` 1–50; pengecualian `admin/users` dicabut; minimal 2 huruf dan `replace: true`; kunci `*_per_page`; `paginatedFor(..., int $perPage)`.
- §C2: penjaga D-265 ("delapan halaman", "`ui/pagination` hanya di approvals") berubah; `ui/pagination` dihapus; tabel kit = `components/data-table`.
- Checklist review.

**`project_doc/08-testing.md`, `09-implementation-plan.md`, `README.md` (riwayat), `11-glossary.md`** (Kolom cari, Tabel data, Baris per halaman, Paginasi), **`microtask/jalur/*`** (catatan "lama → baru + D-xx" untuk test yang berubah). **`DESIGN.md`** (peta dokumen baris tabel/paginasi: "delapan daftar").

`project_doc/01-prd.md` tidak diubah kecuali atas permintaan user.

---

## (g) Test lama yang akan merah

Tidak ada test yang dijalankan atau diubah. Daftar ini berasal dari membaca kode. Harapan baru adalah saran; sumbernya D-282…D-287 setelah ditulis.

### Pest Feature / Unit

| Berkas:baris | Test | Alasan | Harapan baru (saran) |
|---|---|---|---|
| `tests/Unit/Support/ListPaginationTest.php` | "D-255: … adalah 20" | `PER_PAGE` kini 10 | 10; tambah `MAX_PER_PAGE` 50, `rules()`, `perPage()` |
| `tests/Feature/Appointments/AppointmentApprovalIndexTest.php:219` | "D-121: pagination 20" | 10 per halaman | `has('approvals.data', 10)`, `last_page` 3 untuk 21 data |
| `tests/Feature/Appointments/SelectedAppointmentsAccessTest.php:75` | dataset "di atas batas halaman" | `PER_PAGE+1` (11) id kini sah (batas 50) | batas `MAX_PER_PAGE + 1` (51) → 422 |
| `tests/Feature/Patient/PatientHistoryListsTest.php:57,105` | visits 22 data; followUps 25 data | `last_page 2, to 20` | `last_page 3, to 10` (22 data); `last_page 3` (25 data) |
| `tests/Feature/Patients/StaffPatientTabListsTest.php:63,120,140` | visits 22; follow_ups 21; files 21 | `to 20`, `has(…,20)` | 10 per halaman; dua halaman lagi |
| `tests/Feature/Patients/StaffPatientListTest.php:41`, `StaffPatientSearchTest.php:122–124` | 23 data, 20 baris pertama | 10 per halaman | `to 10`, `last_page 3` |
| `tests/Feature/MedicalRecords/ChangeRequestIndexTest.php:40,82` | `per_page` literal 20 | 10 | 10 |
| `tests/Feature/Admin/AuditLogTest.php:104,116,199–203,212`; `AuditLogSortTest.php:124` | `per_page` 20, `has('logs.data', 20)`, `last_page 2` (25 data) | 10 per halaman | 10 dan `last_page 3` |
| `tests/Feature/Admin/UserListFilterTest.php` (baris 29, 38, 46, 53, 62–63, 71, 78, 94–110) | `has('users', N)`, `users.0.id`, `pagination` datar, `per_page` 20 | `users` kini `{data,meta,links}`; `pagination` dihapus; 10 per halaman | `has('users.data', N)`, `users.data.0.id`, `users.meta.*`, `per_page` 10 |
| `tests/Feature/Admin/UserAuditLogPaginationTest.php:38,43` | `has('users', PER_PAGE)`, `links.next` | bentuk lama | `users.data`, `users.links.next` |
| `tests/Feature/Admin/UserManagementTest.php:63–64` | `missing('users.0.password')` | path | `users.data.0.*` |
| `tests/Unit/Support/ListPaginationTest.php` (tambahan W5) | harapan `rules()` memuat `min:1`/`max:50`, `perPage()` mengembalikan nilai apa adanya | `rules()` kini hanya `nullable`,`integer`; `perPage()` hanya menerima `PER_PAGE_OPTIONS` | `perPage(['per_page'=>3])` = 10, `=20` → 20, `=51` → 10; tambah `PER_PAGE_OPTIONS` |
| Test request/feature yang mengharapkan **422** untuk `per_page` di luar 1–50 (mis. `per_page=0`/`51`/`100`) | pencarian `grep` di `tests/` tidak menemukan yang eksplisit, tetapi cek `SearchListRequestTest`, `ApprovalSearchTest`, `StaffPatientSearchTest` | nilai bilangan bulat di luar pilihan kini 200 dengan bawaan 10 | harapan baru: 200 dan `per_page` meta = 10; hanya `per_page=abc` yang tetap 422 |
| `tests/Feature/Requests/SearchListRequestTest.php` | harapan aturan request | `per_page` ikut aturan, request jadwal baru (`ScheduleIndexRequest`) | cek harapan daftar aturan |
| yang memakai `ListPagination::PER_PAGE`: `ApprovalSearchTest`, `ChangeRequestSearch/SortTest`, `ScheduleListPaginationTest`, `Branch/Doctor/Whatsapp/User/AuditLogList*`, `Session/Assistant/DelegationListPaginationTest`, `DoctorListTest:50,107`, `WhatsappDeliveryListTest:43` | — | mengikuti konstanta; **kemungkinan hijau**, cek literal `to`/`last_page` | — |

### Pest Browser (Dusk)

- `tests/Browser/AppointmentApprovalFlowTest.php:91,119,135,155,161,173` — `assertSeeIn('@approval-count', 'N pendaftaran')`; elemen dihapus → pakai `@approval-list` / rentang paginasi.
- `SelectedAppointmentsActionsTest.php:79` — fokus ke `approval-count`, kini `approval-list`.
- `UserAccessManagementFlowTest.php:77,92,105,123,136,142–152,386,398` — `@user-count`, paginasi 20 per halaman, `ui/pagination` lama ("1–20 dari 26").
- `StaffPatientIndexTest.php:61,91,124,126–128,162–179,172` — `@patient-count`, urutan Tab "Cari" → nama, paginasi 20.
- `StaffChangeRequestsIndexTest.php:91,166,305–319,314` — `@change-request-count` (kini `change-request-list`), rentang 20.
- `AuditLogFlowTest.php:111,140,154,162,169–171,180,192–203,214,217–245,227` — `@audit-log-count`, tombol `@audit-log-causer-submit`, 20 per halaman.
- `StaffSessionAssistantDelegationTableTest.php:44,56,93–94,110,152–153,174,210–211`, `StaffOperationalListsTest.php:81,99–105,121,181` — rentang "1–20 dari 21", tombol "Cari", tautan "Berikutnya".
- `StaffQueueShowTest.php:237–245` — `assertMissing('[data-test="queue-table"]')` tanpa sesi; tabel kini tetap tampil (`queue-no-session` tetap lolos).
- `TableFrameEmptyStateTest.php:179–187` — paginasi pasien "0 dari 23" dan tautan "Sebelumnya" lama.
- `ScheduleManagementFlowTest.php:150,180` — `[data-test="exception-list"]` (dihapus, kini `exception-table`).
- `DoctorManagementFlowTest`, `BranchManagementFlowTest`, `ConsentTextManagementFlowTest`, `WhatsappConnectionFlowTest`, `ToothConditionManagementFlowTest` — tombol "Cari", `@*-count`, paginasi lama, 20 baris per halaman.
- **W4:**
  - `StaffPatientShowTest.php:667–668,689–698,716,721–726,769–770,797–798,808–830,833–868` — `@medical-file-list '2 lampiran'`, `'2 jadwal kontrol'`, `'2 kunjungan'`, `'21 kunjungan'`; `[data-test="patient-visit-history"] li` (kini `tr`); `assertMissing('… ul')` (lolos); tombol `form[role=search] button[type=submit]` (dihapus); fokus "Cari" (`:726`); tautan "Berikutnya". Harapan baru: tanpa teks jumlah, `tr`, rentang "1–10 dari N" (default 10), ketik 2+ huruf lalu tunggu jeda, `Ke halaman berikutnya`.
  - `PatientVisitsTest.php:195–200` — fokus ke tombol "Cari" setelah kolom cari; kini setelah kolom cari fokus ke kontrol di bawahnya (`Baris per halaman`/tombol tabel).
  - `PatientHistoryListsTest.php` (Browser) `:16,21,41,64` — 21 data "dua halaman" (kini tiga di 10 per halaman), `Berikutnya` membawa `q` (kini `Ke halaman berikutnya`), tombol "Cari".
  - `PatientFollowUpsTest.php:23` — selektor `[data-test="patient-follow-ups"]` kini `<table>`; cek `li` di dalamnya.
  - **W5** (panel `staff/visits/show` kini tabel, tanpa teks jumlah):
  - `StaffVisitFollowUpsTest.php:99` — `assertSeeIn('@staff-follow-up-list', '1 jadwal kontrol')` **merah** (teks jumlah dihapus). Harapan baru: lihat tanggal/status/saran di `@staff-follow-up-{id}` atau `@staff-follow-up-table`. Aksi `follow-up-edit-{id}` / `follow-up-menu-{id}` dan fokus kembali ke pemicu **dicek di browser W5 dan bekerja**.
  - `StaffVisitShowTest.php:439–445` — `assertSeeIn("@visit-history-{id}", 'drg. Budi · Cabang Timur')` **merah** (dokter dan cabang kini dua sel: "drg. Budi", "Cabang Timur"). Klik `[data-test="visit-history-{id}"] a` tetap bekerja.
  - `StaffVisitFilesTest.php:126,159+` — `[data-test="medical-file-list"] h2` tetap ada; test sakelar (`medical-file-switch-{id}`) seharusnya tetap hijau, tetapi cek selektor `li`/`ul` bila ada.
- `ControlSizeCleanupTest` (kemungkinan) — kontrol paginasi lama; belum memeriksa tautan nama baris `view-change-request-` dan `view-delegation-request-` (titipan d).

### Vitest / tsc

`npx tsc --noEmit` merah **hanya** di berkas test berikut (kode non-test: 0 error). Format `path:baris (kode)`:

- `components/admin/admin-list-section.test.tsx`: 50 (TS2322), 65 (TS2339), 103 (TS2353), 111 (TS2322), 147 (TS2322)
- `components/admin/consent-text-table.test.tsx`: 57, 77, 103, 117, 133, 149 (TS2739)
- `components/admin/user-access-branches.test.tsx`: 275 (TS2739)
- `components/admin/user-filters.test.tsx`: 12 (TS2305), 71, 90, 104, 132 (TS2322)
- `components/admin/user-phone-menu.test.tsx`: 45 (TS2739)
- `components/admin/user-table.test.tsx`: 47, 190 (TS2739)
- `components/admin/whatsapp-delivery-table.test.tsx`: 88, 145, 161, 184, 204 (TS2322)
- `components/branches/branch-table.test.tsx`: 67, 94, 123, 139 (TS2739)
- `components/doctors/doctor-table.test.tsx`: 41, 93, 136 (TS2739)
- `components/schedules/schedule-table.test.tsx`: 26 (TS2739)
- `components/ui/card.test.tsx`: 65 (TS2322)
- `components/follow-ups/patient-follow-up-list.test.tsx`: 5 (TS2724, `PatientFollowUpList` dihapus)
- `components/follow-ups/staff-follow-up-list.test.tsx`: 53, 96, 133, 146, 170 (TS2322; prop `variant`/`timeZone`, varian pasien dihapus)
- `components/medical-files/medical-file-list.test.tsx`: 54, 109, 132, 160 (TS2322; prop `variant`, varian pasien dihapus)
- `components/patients/patient-tab-content.test.tsx`: 88 (TS2322; prop `timeZone` dihapus)
- `components/ui/pagination.test.tsx`: 4 (TS2307; komponen dihapus → hapus test-nya)
- `components/visits-history/patient-visit-list.test.tsx`: 6 (TS2307; komponen diganti `PatientVisitTable`)

Harapan runtime Vitest yang berubah (tanpa error tipe):
- `components/search-field.test.tsx`: `:105` (tombol "Cari" bertipe submit), `:129` (mengetik saja tidak mengirim, tanpa debounce), `:158/167` (tombol nonaktif saat memuat); harapan yang mencocokkan persis opsi `router.get` (kini `replace: true`). Harapan baru: kirim setelah 300 ms, Enter langsung, kata sama tidak dikirim, `minLength`.
- `components/admin/audit-log-filters.test.tsx`: `:114–124`, `:166–180`, `:324–337` (tombol "Cari" / `audit-log-causer-submit`; kini jeda 300 ms atau Enter, `replace: true`).
- `components/admin/user-filters.test.tsx`: `:68` (tombol Cari), `:101` ("tanpa menunggu").
- `components/admin/admin-list-section.test.tsx`: seluruh berkas (total, `meta/links` server, paginasi lama, submit lewat tombol).
- `components/{consent-text,user,branch,doctor,schedule,whatsapp-delivery}-table.test.tsx`: tabel memakai `useDataTable`/`usePage` → butuh konteks halaman Inertia dan prop `Paginated`.
- `components/data-table/data-table.test.tsx`: `:271` (paginasi di luar batas, teks "Sebelumnya/Berikutnya"), `:292` ("satu halaman … tidak ada paginasi"), `:743` ("membungkus ui/pagination").
- `components/data-table/data-table-source.test.tsx:47` (daftar kit memuat `ui/pagination`).
- `lib/data-table-adoption.test.tsx:116` (`ui/pagination` hanya di approvals) dan kemungkinan pemindaian "delapan halaman"; `lib/kit-adoption-jalur-*.test.tsx`, `kit-adoption-jalur-f2a.test.tsx` (memindai berkas tabel `ui/table`/`whatsapp-delivery-table.tsx`).
- `pages/staff/approvals/index.test.tsx:162` (fokus `approval-count`, teks total); `pages/staff/patients/index.test.tsx:100,105,114–123` ("1 pasien", tombol Cari, Sebelumnya/Berikutnya); `pages/admin/consent-texts/index.test.tsx` (`consent-text-count`).
- `components/patients/patient-table.test.tsx:279–291`, `components/change-requests/change-request-table.test.tsx:266,283`: paginasi berupa tautan "Sebelumnya/Berikutnya" lama.
- `components/visits-history/staff-visit-history-list.test.tsx`: kemungkinan memakai prop `total` yang dihapus (cek). **W5:** daftar kini Data Table (butuh konteks halaman Inertia karena `useDataTable` memakai `usePage()`); harapan teks "{n} kunjungan", `li`, dan `role="region"` pada `Card` **merah**.
- **W5:** `components/medical-files/medical-file-list.test.tsx` ("{n} lampiran", `li`, `Card`), `components/follow-ups/staff-follow-up-list.test.tsx` ("{n} jadwal kontrol", `li`), `components/medical-files/visit-files-panel.test.tsx` dan `components/follow-ups/visit-follow-ups-panel.test.tsx` (memakai komponen di atas; butuh konteks halaman Inertia) — kemungkinan merah. `tsc` baru merah di tiga berkas `*-list.test.tsx` bila fixture/prop berbeda; kode non-test 0 error.
- **W5:** `components/data-table/data-table-pagination.test.tsx`/`data-table.test.tsx` yang mengharapkan pemilih kosong untuk `per_page` di luar pilihan — tidak ada (frontend tidak berubah selain docblock).
- `components/appointments/approval-options.test.tsx` dan `sessions/session-options.test.tsx`: **tetap hijau** (`approvalsCountText` dan `sessionsCountText` masih diimpor test; lihat bagian j).

---

## (h) Titipan sesi `sync-docs-with-staging` (TIDAK dikerjakan di branch ini)

Titipan (OQ-56 (f)(g), OQ-57 di `ready-to-staging`):
- **(a)** `singlePage()` di `components/paginated.ts` hanya dipakai test.
- **(b)** Pembantu test di folder produksi: `components/appointments/approval-table-harness.tsx`, `components/ui/empty-table-expectation.ts`.
- **(c)** Nama test menyesatkan: `components/data-table/use-data-table-selection.test.tsx`.
- **(d)** `tests/Browser/ControlSizeCleanupTest.php` belum memeriksa tautan nama baris `view-change-request-` dan `view-delegation-request-`.

Semuanya **tidak dikerjakan**; butir (a) tetap benar (fungsi `singlePage()` tetap ada di `paginated.ts`).

Pekerjaan kode sesi itu (cabang dari `ready-to-staging`) menyentuh berkas yang **tidak** diubah branch ini: `walk-in-patient-field.tsx` (+test), `date-strip.tsx`, `app.tsx`, `config/app.php`, `config/clinic.php`, `.env.example`, blade, `FortifyServiceProvider`, `package.json`/`package-lock.json`, `lang/id/validation.php`, `Appointment::rescheduledAppointment()` (**tidak dihapus**, D-279), rename `tests/Feature/Database/NearNowAppointmentSeederTest.php`; tindak lanjut FIX-D278: `resources/js/types/ui.ts`, `layouts/public-layout.tsx`, `components/app-logo.tsx`, `components/app-logo-icon.tsx` (dihapus di worktree itu), `tests/Browser/StaffWalkInCreateTest.php`. Branch ini tidak menyentuhnya, jadi konflik gabungan seharusnya kecil.

---

## (i) Data uji tambahan di DB `toothfairy_poli_gigi_wt_datatable`

Hanya DB khusus worktree ini, bukan DB bersama. Tidak ada data yang dihapus. Tanpa `migrate:fresh`/`db:wipe`. Semua dibuat lewat factory/tinker, atau lewat UI (persetujuan).

- **W1:** akun superadmin demo menerima persetujuan data lewat `/consent`; `must_change_password` diubah orchestrator.
- **W2:** cabang "Cabang Uji W2" (id 2); akun dokter "Uji Fiktif Dokter W2" (HP `6280000009901`, tanpa ganti password); 12 asisten aktif + 12 delegasi, 3 undangan, 3 permintaan delegasi untuk dokter itu. Skrip ada di scratchpad worker W2 (tidak ikut repo).
- **W3:** 12 `whatsapp_delivery_attempts` + `otp_challenges`; 13 `schedule_exceptions` (satu tanpa alasan, satu panjang); akun Admin demo (`6280000000401`) menerima persetujuan lewat UI.
- **W4:** akun pasien "Uji Fiktif Pasien W4" (HP `6280000009902`, tanpa ganti password, persetujuan privasi sudah ada) dengan dua pasien ("Uji Fiktif Pasien W4" id 22, "Uji Fiktif Anak W4" id 23); 12 sesi lampau (dokter W2, Cabang Uji W2), 12 pendaftaran berstatus selesai, 12 kunjungan, 12 jadwal kontrol (campuran Terjadwal/Selesai/Dibatalkan, satu tanpa tanggal, satu tanpa saran, satu saran panjang berbaris-baris), 12 lampiran (nama "Rontgen uji N.pdf"; isi teks biasa sehingga jenis tampil "text/plain"; selang-seling Terlihat pasien/Tersembunyi).
- **W5:** untuk kunjungan 14 (pasien "Uji Fiktif Pasien W4", dokter uji W2): +3 jadwal kontrol (tanpa tanggal, saran panjang, selesai tanpa saran), +3 lampiran ("Foto uji W5 N.pdf"), +2 kunjungan lampau oleh dokter demo (untuk "Riwayat kunjungan dari dokter lain"); 13 pendaftaran Menunggu persetujuan ("Uji Fiktif Persetujuan W5 N") pada satu sesi dokter uji W2 (3 hari lagi). Sakelar satu lampiran sempat dibalik lalu dikembalikan.
- Akun demo asli (dokter/asisten/pasien seeder) tidak diubah.
- Sesi browser Orca terakhir login sebagai dokter uji W2 (tidak berubah di W5).

---

## (j) Hal yang masih terbuka / perlu keputusan user

1. **`exception-list.tsx` dihapus** (W3), diganti `exception-table.tsx`. `data-test="exception-list"` hilang → `exception-table`. Bila perlu nama lama, katakan.
2. **Fungsi teks jumlah tak terpakai:**
   - `approvalsCountText` (`approval-options.ts`) dan `sessionsCountText` (`session-options.ts`) **dipertahankan** karena masih diimpor test lama. Hapus bersama test-nya saat penyelarasan test.
   - `changeRequestsCountText` sudah **dihapus** (tidak diimpor test mana pun). Bila mau seragam, kembalikan atau hapus yang lain.
3. **`staff/reports`** masih `ui/table` buatan sendiri (tabel laporan yang memang bergulir, D-210 a) dan **`patient/family-members`** tidak diubah (keputusan orchestrator). Keduanya perlu dicatat di OQ-48 (a).
4. **`PaginationMeta.current_page`/`per_page` dibuat opsional** agar fixture test lama tetap lolos `tsc`. Setelah fixture diperbarui, jadikan wajib.
5. **Chip anggota keluarga** (`patient/visits`) dan **tab pasien** (`PatientTabs`) membuat tautan baru tanpa `per_page`/`q`. Pindah chip atau tab mengembalikan jumlah baris ke bawaan 10. Dibiarkan; ubah bila user ingin jumlah baris menetap.
6. **Pilih baris** belum punya aksi massal (OQ-48 b).
7. **Nomor D-xx bisa bergeser:** cek "Ringkasan status" `ready-to-staging` sebelum menulis (lihat peringatan di atas).
8. **Penamaan:** judul "Saran kontrol" sebagai kolom; "Tanggal kontrol" (staff) vs "Kontrol" (pasien) dibiarkan sesuai teks lama. Catat bila `design/07` menyeragamkan istilah kolom.
9. **Artefak data uji:** jenis berkas "text/plain" di tab Lampiran hanya akibat isi uji, bukan bug.
10. **`full-screenshot` Orca** pada halaman panjang kadang menyambung gambar dua kali; itu artefak alat, bukan halaman.
11. **Pemeriksaan yang tidak dijalankan sesuai perintah:** Pest/Vitest/Dusk/PHPStan penuh. Yang dijalankan di W4: `pint --dirty`, `npm run check`, `npm run build`, `tsc --noEmit`, PHPStan hanya 7 berkas PHP yang diubah. Cek browser: lihat laporan W4. W5: `pint --dirty`, `npm run check`, `npm run build`, `tsc --noEmit`, PHPStan pada tiga berkas PHP yang diubah; browser di 1440 dan 390.
12. **Saran kontrol di tab Kontrol kunjungan (W5):** kini memakai `ExpandableText` (dua baris, "Tampilkan selengkapnya"), seperti tab Kontrol pasien (W4), karena teks panjang membuat baris tabel menjulang. Dulu di daftar `<ul>` tampil utuh. Teks utuh tetap di DOM dan baris baru dipertahankan. Bila user ingin tampil utuh, ganti sel `note` di `staff-follow-up-list.tsx` dengan `<p className="whitespace-pre-line">`.
13. **`per_page=abc`** (bukan bilangan bulat) tetap ditolak validasi (`integer`): halaman dialihkan kembali dengan galat validasi. Bila ingin diam-diam memakai bawaan juga untuk ini, hapus `integer` dari `ListPagination::rules()` (keputusan user W5 hanya menyebut nilai bilangan bulat di luar pilihan).
14. **`MAX_PER_PAGE = PER_PAGE_OPTIONS[5]`** diturunkan lewat indeks karena konstanta PHP tidak bisa memanggil `max()`; bila daftar pilihan diubah panjangnya, perbarui indeksnya.
