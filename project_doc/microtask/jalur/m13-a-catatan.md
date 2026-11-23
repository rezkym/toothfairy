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
