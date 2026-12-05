# Catatan jalur A (T13.1) — M13 [D-243, D-265]

Diisi **hanya** oleh worker jalur A, satu bagian per microtask. Isinya dituangkan ke dokumen bersama oleh jalur G (T13.7).

---

## MT-T13.1-01 — Paket dan test merah

- **Branch:** `test/t13-1-01-data-table-merah` (dari `feature/m13-a`); hash commit dicatat di laporan `worker_done`.
- **Paket:** `npm install @tanstack/react-table` → `^9.3.1` (terpasang 9.3.1), di blok `dependencies` `package.json` (blok yang sama dengan `@radix-ui/*`, `lucide-react`, `clsx`; proyek ini tidak memakai `devDependencies` untuk paket tampilan). Tidak ada paket lain.
- **Keputusan rancangan yang disetujui orchestrator (jawaban atas `ask` 1):**
  - tanpa trait `app/Http/Requests/Concerns/*`; `ListSort::rules()` + `listSort()` di FormRequest (YAGNI);
  - tanpa `rowPaginationFeature`/`manualPagination`/`rowCount`: **D-265 menyebut `manualPagination` sebagai arsitektur umum; pelaksanaannya adalah tautan server (`ui/pagination`)**. TanStack hanya memakai `rowSortingFeature` (`manualSorting`) dan `rowSelectionFeature`; jalur G memperbarui dokumen (D-265, `02-trd`, `design/04`) agar tidak menyebut paginasi TanStack;
  - keadaan urut dibaca dari URL (`usePage().url`), bukan dari props `filters` server;
  - ponsel: tombol urut di `<th>` disembunyikan di bawah md dan diganti `ui/select` "Urutkan menurut"; kotak centang pilih baris di kolom tambahan di kanan (`-col-start-2`), area sentuh 44px (`size-11 md:size-10`), klik tidak memicu `onClick` baris;
  - penyempurnaan API saat menulis test (bukan penyimpangan): prop paginasi `DataTable` menjadi `pagination={{ label, testId? }}` (agar `data-test` paginasi yang sudah dipakai test lama dapat dipertahankan); ringkasan pilihan ber-`data-test` `{data-test tabel}-selection`.
- **Test merah (TDD, harapan dari D-265, design/04 §7.1, design/07 §5 dan jawaban orchestrator, bukan dari kode):**
  - `resources/js/components/data-table/data-table-query.test.tsx`, `data-table.test.tsx`, `data-table-toolbar.test.tsx`, `data-table-source.test.tsx` (penjaga berkas produksi); `tests/Feature/Support/ListSortTest.php`.
  - Keluaran merah Vitest (`npm run test -- resources/js/components/data-table`): `Test Files 4 failed (4)`; tiga berkas gagal impor (`Failed to resolve import "@/components/data-table/data-table-query"`, `…/data-table`, `…/data-table-toolbar`: modulnya belum ada) dan penjaga berkas gagal 2 test ("ada berkas yang dipindai": `expected 0 to be greater than 0`; "memakai komponen kit"). 13 test penjaga lain lulus **hampa** karena belum ada berkas yang dipindai (akan bermakna setelah kode ada); bukti: `storage/logs/orca/m13-a/red-vitest.log`.
  - Keluaran merah Pest (`php artisan test -c phpunit.lane.xml tests/Feature/Support/ListSortTest.php`): `"result":"failed","tests":21,"passed":0`, semua galat `Class "App\Support\ListSort" not found`; bukti: `storage/logs/orca/m13-a/red-pest.log`.

---

## MT-T13.1-03 — `ListSort` backend

- **Branch:** `feat/t13-1-03-list-sort` (+ `fix/t13-1-03-list-sort-tipe`, perbaikan tipe Larastan; Larastan hanya memindai `app/`, sehingga galat tipe baru terlihat setelah dijalankan pada `app/Support/ListSort.php`).
- **Berkas:** `app/Support/ListSort.php`, `tests/Feature/Support/ListSortTest.php` (21 test hijau; sebelumnya 21 merah). Tidak ada trait `Concerns/*` (keputusan orchestrator, YAGNI).
- **Pola:**
  - FormRequest memegang whitelist: `listSort(): ListSort` dan `rules()` = `[...parent::rules(), ...$this->listSort()->rules()]` (kolom di luar whitelist → 422, bukan diabaikan);
  - controller: `$request->listSort()->apply($query, $request->validated())`; urutan yang harus mendahului pilihan pengguna (mis. `is_priority`) ditulis sebelum `apply()`, urutan bawaan halaman dipindah ke `defaultOrder` (selalu kunci terakhir);
  - `ListSort(columns: ['id-kolom-frontend' => 'kolom_sendiri' | closure(Builder, 'asc'|'desc')], defaultOrder: closure(Builder), sortKey: 'sort', directionKey: 'direction')`;
  - kolom relasi = closure berisi **subquery di `orderBy`** (`$query->orderBy(User::query()->select('name')->whereColumn(...), $direction)`), dipilih daripada join/`with`: tidak menggandakan baris, tidak bentrok `select *`, tetap satu query (diuji); hanya untuk relasi ke-satu;
  - `sort` tanpa `direction` = `asc`; `direction` tanpa `sort` diabaikan; kunci whitelist yang lolos validasi karena bug dilempar (`InvalidArgumentException`), tidak diabaikan;
  - nama kunci: `ListSort::DEFAULT_SORT_KEY`/`DEFAULT_DIRECTION_KEY` = `DEFAULT_QUERY_KEYS` di frontend (dikunci dua test dengan nilai harfiah yang sama).
- **Test lama berubah:** tidak ada.

## MT-T13.1-02 — Komponen `components/data-table`

- **Branch:** `feat/t13-1-02-data-table`. **Hijau:** Vitest 67/67 (4 berkas), `npm run types:check` bersih, `vp check resources/js/components/data-table` bersih, `npm run build` sukses; utilitas Tailwind `max-md:-col-start-2` dan `max-md:row-span-2` terbukti ada di CSS hasil build (`grid-column-start: calc(2 * -1)`).
- **Format test:** `vp check --fix` hanya memformat ulang empat berkas test (tanpa mengubah harapan); lihat `git diff` pada commit.
- **Berkas:** `data-table-query.ts` (fungsi murni), `data-table-features.ts` (fitur + `meta` kolom + `createDataTableColumnHelper`), `data-table-text.ts` (semua teks), `use-data-table.ts`, `data-table.tsx`, `data-table-column-header.tsx`, `data-table-sort-select.tsx`, `data-table-toolbar.tsx`, `select-cells.tsx` + empat berkas test.
- **API final (contoh satu halaman, pseudo-kode):**
  ```tsx
  const columnHelper = createDataTableColumnHelper<Patient>();
  const columns = columnHelper.columns([              // module scope
    columnHelper.accessor('name', { id: 'name', header: 'Pasien', enableSorting: true,
      cell: ({ row }) => <PatientNameCell patient={row.original} />,
      meta: { cell: 'col-start-1 row-start-1 min-w-0 md:w-1/3', testId: 'name' } }),
    columnHelper.display({ id: 'actions', header: 'Aksi', cell: …,
      meta: { hideHeader: true, cell: 'col-start-2 row-span-2 row-start-1 self-center text-right' } }),
  ]);
  // di komponen halaman
  const table = useDataTable({ columns, rows: patients.data, paginator: patients,
    getRowId: (p) => String(p.id), url: index().url, getRowLabel: (p) => p.name });
  <DataTableToolbar url={index().url} search={{ id: 'patient-search', label: 'Cari pasien', placeholder: '…', error: errors.q }} />
  <DataTable table={table} data-test="patient-table" emptyState={<p data-test="patient-empty">…</p>}
    pagination={{ label: 'Halaman daftar pasien', testId: 'patient-pagination' }}
    rowProps={(p) => ({ 'data-test': `patient-${p.id}`, interactive: true, onClick: () => open(p) })} />
  ```
  `useDataTable` mengembalikan `{ instance (TanStack), sort, sortBy, paginator, select }`; `DataTable` menerimanya lewat prop `table`.
- **Penyimpangan kecil dari usulan `ask` (dilaporkan, tidak mengubah harapan test):**
  - paginasi: prop `pagination={{ label, testId? }}` (bukan `paginationLabel`), agar `data-test` paginasi lama bertahan;
  - kolom pilih bukan kolom TanStack tetapi `SelectHeadCell`/`SelectCell` yang dirender `DataTable` (percobaan pertama sebagai kolom TanStack: tanda centang header tidak berubah dan elemen checkbox lepas dari DOM setelah klik; penyebab pastinya tidak diselidiki **[VERIFIKASI]**); tanda centang dibaca dari `rowSelection`;
  - `useDataTable` menerima `selectable: false` untuk mematikan kolom pilih (tanpa `getRowLabel`).
- **Catatan perilaku:** `header` kolom yang dapat diurutkan wajib string (dipakai tombol, `aria-label`, dan pilihan ponsel); `hideHeader` untuk judul sr-only; kolom tanpa `enableSorting: true` tidak dapat diurutkan; `getCanSort()` TanStack butuh kolom `accessor` (kolom `display` tidak dapat diurutkan); `row.toggleSelected`/`table.toggleAllRowsSelected` tidak boleh diteruskan tanpa dibungkus (memakai `this`).
- **Test lama berubah:** tidak ada.
- **Belum diuji di browser sungguhan:** tidak ada halaman yang memakai komponen ini di jalur A; Browser test 390/768/1440 dan fokus keyboard dikerjakan jalur C–F dan G (disetujui orchestrator). Yang sudah dibuktikan Vitest: kelas penempatan ponsel, `aria-sort`, area sentuh `size-11 md:size-10`, kelas fokus kit, klik checkbox tidak membuka baris.

## Yang harus dilakukan halaman jalur C–F

1. FormRequest: tambah `listSort()` (whitelist = id kolom di definisi kolom frontend) dan gabungkan `$this->listSort()->rules()`; halaman multi-daftar: satu `ListSort` per daftar dengan `sortKey`/`directionKey` sendiri (saran penamaan `<daftar>_sort`, `<daftar>_direction`, selaras `<daftar>_page`).
2. Controller: pindahkan `orderBy` sekarang menjadi `defaultOrder`, panggil `apply()` setelah urutan yang harus mendahului (mis. `is_priority`), tetap `paginate(ListPagination::PER_PAGE)->withQueryString()`.
3. Halaman: kolom di module scope; `useDataTable` + `DataTable` (+ satu `DataTableToolbar` per halaman; `pageKeys` semua nama halaman paginator). Pertahankan `data-test` lewat `rowProps` (baris), `meta.testId` (sel, sufiks `{data-test baris}-{testId}`), `pagination.testId`, `data-test` tabel. Antrean: tanpa `paginator`, tanpa toolbar; grid baris sendiri harus ditambah satu kolom `auto` (`grid-cols-[3rem_minmax(0,1fr)_auto_auto]`) karena kolom pilih menempati kolom grid terakhir.
4. Dua tabel dengan kunci sama (persetujuan: tabel prioritas dan lainnya) berbagi urutan dari URL; pilihan terpisah. Satu paginator cukup pada tabel kedua.
5. Test lama yang terkunci pada DOM tabel lama: izin D-267 (b) hanya bila `data-test`/semantik tidak dapat dipertahankan; catat lama → baru.

## MT-T13.1-04 — Dokumen dan F2

- **Branch:** `docs/t13-1-04-dokumen-data-table`.
- **Dokumen milik A yang diubah:** `02-trd.md` §2.2 (paket `@tanstack/react-table` + alasan D-265), `design/04-components.md` (§7.1 butir checkbox ditulis ulang menurut D-265, **§7.1a Data Table** baru, catatan urutan di §7.5), `06-code-style.md` (§B7a butir urut kolom `ListSort`, §C2 komponen kit), `08-testing.md` (§3a butir 8, §4 jalur M13), `11-glossary.md` (tabel data, urut kolom, pilih baris).
- **Konflik dokumen yang diselesaikan:** `design/04` §7.1 "Checkbox per baris hanya bila ada aksi massal" vs D-265 (pilih baris tanpa aksi massal) → D-265 menang, butir lama diganti (tanda sumber di butir itu).

### Kebutuhan perubahan dokumen lain (untuk jalur G, T13.7)

- `10-decision-log.md` (orchestrator): D-265 menyebut "`manualPagination`"; pelaksanaannya = tautan server `ui/pagination`, TanStack hanya `rowSortingFeature` (`manualSorting`) + `rowSelectionFeature`; fitur paginasi TanStack tidak dipakai (dikonfirmasi orchestrator, jawaban atas `ask` 1).
- `design/07-ux-writing-accessibility.md` §2/§2a: teks baru "Urutkan menurut", "Urutan bawaan", "Urutkan {judul}", "{judul}, menaik", "{judul}, menurun", "Pilih semua baris di halaman ini", "Pilih {nama}", "{n} dari {m} baris dipilih" (daftar sama ada di `design/04` §7.1a); §5 baris aksesibilitas: `aria-sort` pada `<th>`, tombol urut tersembunyi di ponsel diganti select, area sentuh checkbox.
- `design/06-screens.md`: baris kedelapan halaman menyebut urut kolom, pilih baris, ringkasan "n dari m baris dipilih"; antrean tanpa urut/cari/paginasi.
- `design/03-layout-navigation.md` §6 (tabel menjadi daftar di ponsel): kolom pilih baris di kanan pada ponsel.
- `03-system-design.md`: kontrak query urut (`sort`/`direction` atau `<daftar>_sort`/`_direction`, 422 untuk kolom di luar whitelist), `app/Support/ListSort`, bentuk props tidak berubah (keadaan urut dibaca dari URL).
- `DESIGN.md` peta dokumen: baris "tabel, paginasi" menyebut Data Table.
- `05`/`04-erd`: tidak ada perubahan.

### Usulan (tidak dikodekan)

- Penanda visual baris terpilih (mis. latar `--primary-soft`): tidak diminta D-265, tidak dibuat; checkbox saja yang menandai.
- Header tabel menempel (sticky) tetap `[TERBUKA]` di `design/04` §7.1.
- OQ-48 (aksi massal untuk pilih baris) belum ada keputusan; komponen tidak punya aksi apa pun untuk baris terpilih.

### F2 jalur A (kunci `/tmp/toothfairy-f2.lock`, 23 Nov 2026)

- Percobaan 1: Pint, Larastan, `check`, `types`, Vitest hijau; Pest paralel 5895/5896 — satu merah milik jalur A: `AppearanceRemovedTest` "tidak ada kelas dark: di resources/js" menemukan literal `dark:` di `data-table-source.test.tsx` (pola penjaga saya sendiri) → diperbaiki dengan merangkai pola (`fix/t13-1-02-source-test-dark`), bukan mengubah harapan. Concurrency dengan `phpunit.lane.xml` gagal 7/7 karena test menegaskan nama database `toothfairy_poli_gigi_testing` (bukan masalah kode); dijalankan ulang dengan `phpunit.xml` asli seperti jalur B M12.
- Percobaan 2 (hasil akhir): `vendor/bin/pint --test` lulus; `phpstan analyse --memory-limit=1G` 0 galat; Pest paralel `Unit,Feature,Browser` 5894/5896 — dua gagal di berkas yang tidak disentuh jalur A (`Admin/AdminBranchUserManagementTest` baris 95: urutan id akun; `Browser/DoctorStatusBranchFlowTest` dialog "Ubah cabang praktik" tidak terlihat), **lulus 37/37 pada dua kali jalan ulang berkas itu** (tidak stabil di bawah beban paralel; bukan dari perubahan jalur A; percobaan 1 tidak gagal di kedua test itu); Concurrency (`phpunit.xml` asli) 7/7, 440 assertion; `vp check resources vite.config.ts` bersih; `npm run types:check` bersih; Vitest 197 berkas, 1457 test hijau. `whatsapp-service/src` tidak diperiksa (tidak disentuh; `node_modules` service tidak dipasang sehingga `vp check` di sana memberi 2 peringatan tipe `Buffer`/`NodeJS.Timeout`, di luar jalur A).
- Log: `storage/logs/orca/m13-a/f2-*.log`.

---

## MT-T13.1-05 — Perbaikan `aria-sort` mengikuti URL (temuan jalur F, 23 Nov 2026)

- **Branch:** `fix/t13-1-05-aria-sort-url` (dari `staging` `69ea324`). **Berkas:** `data-table-column-header.tsx` (perbaikan), `data-table-sort-state.test.tsx` (test baru, 6 test). `data-table.tsx` tidak disentuh.
- **Gejala:** setelah klik judul kolom (navigasi Inertia di halaman yang sama, `preserveState`) URL dan baris berubah benar, tetapi `aria-sort` pada `<th>` dan ikon urut tetap netral; muat ulang halaman benar. Test lama saya hanya memasang URL tetap per render sehingga tidak menangkapnya (kekurangan test jalur A).
- **Test merah lebih dulu:** `data-table-sort-state.test.tsx` merender `Harness`, mengubah URL pada mock `usePage`, lalu `rerender` instance yang sama. Merah: 2 dari 6 gagal (`expected 'none' to be 'ascending'` pada "aria-sort dan ikon: bawaan → menaik → menurun → bawaan"; `expected 'ascending' to be 'none'` pada "pindah kolom"). Empat test lain lulus sejak awal dan menjadi jaring pengaman (bukan merah): klik berikutnya memakai arah dari URL terbaru, pilihan urut ponsel (`DataTableSortSelect`) mengikuti URL, dan pilih baris (satu baris dan "pilih semua") dapat dipakai lagi setelah URL berubah.
- **Akar masalah (terbukti dari kode dan test):** `DataTableHeadCell` membaca `column.getIsSorted()`; di `node_modules/@tanstack/table-core/dist/features/row-sorting/rowSortingFeature.utils.js:277-280` fungsi itu membaca `column.table.atoms.sorting.get()`, sedangkan nilai `state.sorting` yang kita kirim lewat opsi baru dipublikasikan ke atom oleh `useIsomorphicLayoutEffect` di `react-table/dist/useTable.js:66-68` **setelah** render. Render yang dipicu perubahan URL membaca atom lama. Setelah perbaikan, kedua test merah hijau.
- **Perbaikan:** arah diturunkan dari prop `sort` (sumber URL, sama dengan `DataTableSortSelect`/`nextSort`): `sort?.column === column.id ? sort.direction : false`. `getIsSorted()` tidak lagi dipakai di berkas produksi (`rg`).
- **Pembacaan state TanStack lain, diperiksa dengan membaca kode dan test:**
  - `select-cells.tsx` dan `data-table.tsx` membaca pilihan dari `rowSelection` (state `useDataTable`), bukan `row.getIsSelected()`/`getIsAllRowsSelected()`/`getSelectedRowModel()` (`rg` kosong): tidak rentan. `row.toggleSelected(checked)` dan `toggleAllRowsSelected(checked)` dipanggil dengan nilai eksplisit; `row_toggleSelected` (`rowSelectionFeature.utils.js:308-317`) memang memanggil `row_getIsSelected` (atom) tetapi hasilnya hanya dipakai bila `value` tidak diberikan, dan `old` datang dari `functionalUpdate(updater, rowSelection)` di hook (state kita). Dibuktikan dua test baru (pilih lagi baris yang sama setelah reset akibat URL berubah).
  - `column.getCanSort()` (tombol, `DataTableSortSelect`) bergantung pada definisi kolom saja (statis), `instance.getRowModel()`/`getHeaderGroups()` pada `data`/`columns`; tidak bergantung pada atom `sorting`/`rowSelection`.
- **Hijau:** Vitest `resources/js/components/data-table` 5 berkas, 73 test; `vp check --fix resources/js/components/data-table` bersih; `npm run types:check` bersih. Belum ada halaman lain di `staging` yang memakai `DataTable` (`rg` di luar folder itu kosong), jadi tidak ada test pemakai lain untuk dijalankan. F2 penuh tidak dijalankan (perubahan kecil, atas arahan orchestrator).
- **Test lama berubah:** tidak ada.
