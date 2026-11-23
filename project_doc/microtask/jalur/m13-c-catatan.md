# Catatan jalur C (T13.3) — M13 [D-243, D-265]

Diisi **hanya** oleh worker jalur C, satu bagian per microtask. Isinya dituangkan ke dokumen bersama oleh jalur G (T13.7).

---

## MT-T13.3-01 — Antrean ke Data Table

- **Branch:** `feat/t13-3-01-antrean-data-table` (dari `feature/m13-c`).
- **Berkas:** `components/queue/{queue-columns.tsx, queue-row-context.tsx, queue-row-menu.tsx, queue-table.tsx}`, `pages/staff/queue/show.tsx` (kalimat kosong `queue-empty` pindah ke slot `emptyState` `QueueTable`); test: `queue-data-table.test.tsx` (baru), `queue-table.test.tsx`, `queue-table-kit.test.tsx`; `tests/Browser/QueuePollingTest.php`. Backend antrean **tidak diubah** (tanpa `ListSort`).
- **Rancangan:** kolom di module scope (`QUEUE_COLUMNS`), tanpa `enableSorting`; handler/`processing`/zona waktu dibaca sel lewat `QueueRowContext` (hook `useQueueRow` melempar di luar provider; `tableMeta` tidak ada di `dataTableFeatures`). Props `QueueTable` tidak berubah. `useDataTable` tanpa `paginator`, tanpa `DataTableToolbar`; `getRowId` = id janji, `getRowLabel` = nama pasien; `url: show().url` hanya dibutuhkan API (urut tidak dipakai).
- **Susunan ponsel (390px) — keputusan jalur C setelah diukur:** kolom pilih (44px, di kanan) + 3 kolom lama menyempitkan kolom nama menjadi ±60–80px (nama terpotong per huruf, "Santos/o"). Diganti tiga baris: baris 1 nomor | pasien (`col-span-2`) | kotak pilih; baris 2 waktu | badge; baris 3 aksi + menu (`col-span-2`, rata kanan). Grid `grid-cols-[3rem_minmax(0,1fr)_auto_auto] gap-x-2`. Sel Waktu `max-md:min-h-10` (dua baris selalu disediakan) agar tinggi baris tidak berubah saat status/lebar badge berganti di polling. Desktop (≥768px) tidak berubah selain kolom pilih di depan.
- **Bukti merah:** `storage/logs/orca/m13-c/red-queue-vitest.log` — Vitest `queue-data-table.test.tsx` + `queue-table.test.tsx`: `Tests 8 failed | 15 passed` (6 test baru + 2 harapan lama yang bergeser). Hijau: `npx vitest run resources/js/components/queue` 60/60.
- **Test lama berubah (D-267 b; harapan perilaku tidak dilonggarkan):**
  1. `queue-table.test.tsx` "judul kolom": `['No.', 'Pasien', 'Status', 'Waktu', 'Aksi']` → `['', 'No.', 'Pasien', 'Status', 'Waktu', 'Aksi']` — kolom pilih baris baru menjadi `<th>` pertama (D-265); `thead th:last-child` tetap sr-only "Aksi".
  2. `queue-table.test.tsx` rekomendasi Tidak Hadir: `td:nth-child(2)` → `td:nth-child(3)` — sel Pasien bergeser satu karena sel pilih; yang dibuktikan tetap: rekomendasi berada di sel Pasien baris itu.
  3. `queue-table-kit.test.tsx`: `grid-cols-[3rem_minmax(0,1fr)_auto]` → `grid-cols-[3rem_minmax(0,1fr)_auto_auto]` (satu kolom `auto` untuk kotak pilih, catatan jalur A butir 3).
  4. Mock `@inertiajs/react` di `queue-table.test.tsx` dan `queue-table-kit.test.tsx`: ditambah `router` dan `usePage` (DataTable membaca URL); harapan tidak berubah.
  5. `QueuePollingTest` (kasus TC-21/TC-31/QUEUE-09, D-158, antrean petugas 390px): **lama** `pollingFocusState()` = fokus + `top` elemen fokus di viewport → **baru** helper `pollingQueueFocusState()` (hanya untuk kasus ini): fokus (elemen yang sama) + `scrollY` + `topInTable` (posisi fokus relatif terhadap tabel); helper lama tetap dipakai kasus lain. **Alasan terukur:** polling mengubah isi di atas tabel (alasan "Panggil berikutnya" muncul +72, tombol "Atur urutan" hilang −56 → net +16px) sehingga `top` viewport bergeser +16 — terjadi juga di kode lama (probe: top 619 → 635 setelah langkah 1); kode lama lulus hanya karena kebetulan: di langkah 2 baris Budi mengecil 137 → 117 px dan scroll anchoring menggeser `scrollY` 198 → 194. Baris ponsel baru bertinggi tetap, jadi koreksi kebetulan itu tidak terjadi. **Dasar: persetujuan user 23 Nov 2026 (D-269)**; fokus tetap pada elemen yang sama dan `scrollY` tetap ditegaskan.
- **Perilaku yang dipertahankan:** `data-test` (`queue-table`, `queue-row-{id}`, `queue-number-/queue-time-/queue-action-/queue-menu-{id}`, `queue-empty`, `queue-no-session`), pengembalian fokus `show.tsx` lewat `querySelector`, baris `in_service` berlatar `bg-primary-soft`, panel Atur urutan menggantikan tabel (pilihan baris direset setelahnya — sah).
- **Kebutuhan perubahan dokumen:** (disusun di akhir jalur).
- **Usulan untuk user (tidak dikodekan):** halaman antrean menggeser isi di atas tabel saat polling (alasan "Panggil berikutnya" muncul, tombol "Atur urutan" hilang) sehingga posisi baris ikut bergeser; bila ingin stabil, sediakan ruang tetap untuk alasan dan tombol itu.

### Tambahan MT-T13.3-01 — lebar tabel antrean di 768/1024 (ditemukan saat pengukuran MT-02)

- **Gejala (terukur, `storage/logs/orca/m13-c/red-queue-768-width.log`):** di 768px tabel antrean 747px dalam wadah 688px; tombol menu titik tiga terpotong (kanan 739 > 728). Penyebab: kolom pilih baris (56px) ditambahkan D-265.
- **Perbaikan (`queue-columns.tsx`):** `md:whitespace-nowrap` dihapus dari sel Waktu dan dari baris "No. RM" (nomor RM sendiri tetap `whitespace-nowrap`). Teks hanya patah bila tabel sempit; di ≥900px tetap satu baris (tabel auto layout memberi lebar penuh).
- **Test baru (hijau; merah dibuktikan oleh log ukur di atas):** `StaffQueueShowTest` "kolom pilih baris tidak membuat tabel antrean melebihi wadahnya di 768/1024/1440". Test lama tidak diubah.
- **Hasil ukur sesudah perbaikan** (tabel / wadah, px): 768 → 688/688; 1024 → 688/688; 1440 → 1104/1104 (tanpa baris Terlambat). **Keterbatasan:** dengan baris Terlambat (kartu rekomendasi, tombol "Tandai Tidak Hadir" `whitespace-nowrap` memaksa kolom Pasien ≥232px) di 1024px tabel 721/688 — bergulir di dalam wadah 33px, menu titik tiga terpotong; di 768 tetap muat (688/688). Sebelum D-265 tabel itu kira-kira 657px (dihitung: 721 − kolom pilih 64) sehingga muat. Tidak diperbaiki lebih jauh (butuh keputusan tampilan, lihat usulan).

---

## MT-T13.3-02 — Persetujuan ke Data Table

- **Branch:** `feat/t13-3-02-persetujuan-data-table` (dari `feature/m13-c`).
- **Berkas:**
  - Backend: `AppointmentApprovalIndexRequest::listSort()`, `AppointmentApprovalController::index`, `tests/Feature/Appointments/ApprovalSortTest.php` (baru).
  - Frontend: `components/appointments/{approval-columns.tsx, approval-row-context.tsx, approval-fixture.ts, approval-table.tsx, approval-filters.tsx, approval-options.ts}`, `pages/staff/approvals/index.tsx`; `components/data-table/{data-table.tsx, data-table.test.tsx}` (prop `showSortSelect`, izin orchestrator).
  - Test: `approval-data-table.test.tsx` (baru), `approval-filters.test.tsx` (baru), `approval-table.test.tsx`, `approval-table-kit.test.tsx`, `approval-options.test.tsx`.
- **Rancangan:**
  - Kolom di module scope (`APPROVAL_COLUMNS`), dipakai kedua tabel (prioritas dan lainnya); handler dan `processingId` dibaca sel lewat `ApprovalRowContext`.
  - Dapat diurutkan: `patient` (subquery nama pasien), `session` (alias `session_starts_at`), `submitted` (`created_at`). `Sumber`, `Status`, `Aksi` tidak (422 bila diminta).
  - Server: `orderByDesc('is_priority')` → pilihan pengguna (`ListSort::apply`) → `defaultOrder` (`session_starts_at`, `created_at`, `id`). Tanpa `sort` urutan identik dengan sebelumnya (test).
  - Satu `DataTableToolbar` (`#approval-search`, `pageKeys: ['page']`); pagination mandiri `ui/pagination` di bawah kedua tabel (`approval-pagination`, label "Halaman daftar persetujuan"); kedua `useDataTable` tanpa paginator.
  - `ApprovalFilters` membawa `sort`/`direction` dari URL saat filter diganti (page dibuang).
  - Tabel "Sesi lainnya" memakai `showSortSelect={priority.length === 0}`: "Urutkan menurut" di ponsel tampil sekali.
- **Bukti:**
  - Pest sempit `ApprovalSortTest` + `ApprovalSearchTest` 24/24 (termasuk prioritas tetap di atas pada setiap halaman, 422 di luar whitelist, tautan paginasi membawa sort, jumlah query halaman kecil = halaman penuh → tanpa N+1).
  - Vitest `components/appointments` + `components/data-table` 217/217. Potret dan pengukuran: `storage/logs/orca/m13-c/shots/{approvals,queue}-*.png`, `probe-approvals.log`, `probe-queue.log`.
- **Pengukuran (28 pendaftaran: 3 prioritas + 25 lain, 20 per halaman):**

  | Lebar | Scroll halaman | Tabel/wadah (px) | Setujui terpotong | Urut |
  |---|---|---|---|---|
  | 390 | tidak | 342/342 | tidak (kanan 310 ≤ 366) | satu "Urutkan menurut" ("Urutan bawaan"); kotak pilih 44px; tombol urut tersembunyi |
  | 768 | tidak | 688/688 | tidak (720 ≤ 728) | tombol urut terlihat, tanpa select |
  | 1024 | tidak | 807/688 | bergulir di wadah (lihat di bawah) | tombol urut terlihat |
  | 1440 | tidak | 1104/1104 | tidak (1376 ≤ 1388) | tombol urut terlihat |

  Di 1440 sesudah klik "Urutkan Pasien": URL `?direction=asc&sort=patient`; `aria-sort="ascending"` pada kedua tabel; baris prioritas (Budi, Lina, Siti) tetap di tabel atas. Klik kotak pilih tidak membuka sheet; fokus keyboard (`activeElementFocusRing`) terlihat pada tombol urut, kotak pilih, dan "Setujui". Pilihan baris antrean bertahan saat polling mengganti data (id sama) dan halaman tidak dimuat ulang.
- **Lebar 768/1024 (keputusan orchestrator, opsi A):**
  - Kolom pilih 56px mendorong tabel 742px ke dalam wadah 688px; di 768px "Setujui" terpotong (kanan 778 > 728), kasus NFR-01 merah.
  - Perbaikan: `approval-columns.tsx` — No. RM dan jam sesi `md:whitespace-normal` (ponsel tetap nowrap). Kasus NFR-01 **tidak diubah** dan hijau.
  - **Kode LAMA diukur** (`7e426f6^`, sementara menukar `approval-table.tsx` + `index.tsx` dari komit sebelum jalur C; dipulihkan sesudahnya; log `old-code-widths.log`). Tabel/wadah: 768 → 688/688; 900 → 820/820; **1024 → 787/688**; 1440 → 1104/1104. Jadi di 1024px tabel persetujuan **sudah bergulir di dalam wadah sebelum D-265** (bukan regresi); kini 807/688 (+20px: kolom pilih 64px dikurangi patah No. RM). Tanpa scroll halaman di semua lebar.
- **Test lama berubah (D-267 b; harapan perilaku tidak dilonggarkan):**
  1. `AppointmentApprovalFlowTest` BOOK-14: `assertSeeIn('[data-test="approval-table"] thead', 'Pasien'|'Sumber'|'Sesi'|'Diajukan'|'Status')` (5 baris) → satu `assertScript` yang memeriksa kelima judul ada di teks `<thead>`. Alasan: judul kolom yang dapat diurutkan tertulis dua kali di DOM (tombol ≥768px dan teks <768px; bawaan jalur A), sehingga `assertSeeIn` kena strict-mode Playwright (2 elemen).
  2. `approval-table.test.tsx`, `approval-table-kit.test.tsx`: mock `@inertiajs/react` ditambah `router` dan `usePage` (DataTable membaca URL). Harapan tidak berubah.
  3. `approval-options.test.tsx`: test baru `approvalsUrl` memuat `sort`/`direction` (tambahan, bukan perubahan).
- **Perilaku yang dipertahankan:** `data-test` (`approval-table`, `approval-priority-table`, `approval-{id}`, `view-approval-{id}`, `approve-approval-{id}`, `approval-original-ended-{id}`, `approval-count`, `approval-empty`, `approval-pagination`, `approval-priority-alert`, `approval-other-heading`), alert warning, `<h2>`, `RowOpenButton`, klik baris/nama membuka sheet, "Setujui" nonaktif bila `!canApprove`.
- **`data-table.tsx`:** hanya prop opsional `showSortSelect` (bawaan true) + test di `data-table.test.tsx` (izin orchestrator, tidak ada perubahan lain pada komponen jalur A).
- **Kebutuhan perubahan dokumen** (untuk jalur G):
  - `design/06-screens.md` baris persetujuan dan antrean: urut kolom (Pasien, Sesi, Diajukan), pilih baris, ringkasan "n dari m baris dipilih" per tabel; antrean tanpa urut/cari/paginasi.
  - `design/04` §7.1a: pagination mandiri untuk halaman dua tabel; prop `showSortSelect`; kolom pilih mengurangi lebar di 768–1024 (No. RM dan jam boleh patah).
  - `03-system-design.md` §2.2: query `sort`/`direction` pada `/staff/approvals` (`patient|session|submitted`; 422 untuk kolom lain); `is_priority` tetap pertama.
  - `08-testing.md`: kasus baru `ApprovalSortTest`, lebar tabel antrean, D-269 pada `QueuePollingTest`.
  - `design/07` §2: teks Data Table sudah dicatat jalur A.
- **Temuan di luar kepemilikan (tidak dikodekan):** `RowOpenButton` (`components/row-open-button.tsx`, berkas bersama) pada 768px: nama panjang ("Siti Aminah Binti Abdullah Rahman") yang patah tiga baris bertumpuk dengan baris No. RM di bawahnya (tinggi tombol terukur 40px, teks 60px). Belum diukur pada kode lama; kolom Pasien di 768px lebih sempit kini (126px vs 144px).
- **Usulan untuk user (tidak dikodekan):**
  1. Kolom pilih 56px (64px di ≥1024) memakan ruang tabel di tablet. Kandidat OQ: lebar kolom pilih lebih sempit, atau kolom Sumber digabung ke sel Pasien (opsi C).
  2. Di 1024px tabel persetujuan (dan antrean dengan baris Terlambat) bergulir di dalam wadah; kandidat: sembunyikan kolom Sumber di bawah 1280px, atau turunkan titik beralih daftar dua baris dari 768px ke 1024px.
  3. Isi di atas tabel antrean bergeser saat polling (usulan lama di MT-01).
  4. `RowOpenButton`: beri tinggi mengikuti isi pada nama yang patah.

### F2 jalur C (kunci `/tmp/toothfairy-f2.lock`, 23 Nov 2026; log `storage/logs/orca/m13-c/f2-*.log`)

- Percobaan 1: Pint, `types:check`, Vitest, build, Pest paralel `Unit,Feature,Browser` (5958/5958) dan Concurrency (`phpunit.xml` asli, 7/7) hijau. PHPStan **gagal 2 galat tipe** di `AppointmentApprovalIndexRequest` (closure `ListSort` mengembalikan `Builder`, kontrak `ListSort` meminta `void`; test memakai arrow function sehingga tidak tertangkap karena Larastan hanya memindai `app/`) → diperbaiki dengan closure `: void` (`fix/t13-3-02-phpstan-list-sort`), tanpa mengubah harapan test.
- Sesudah perbaikan: Pint lulus, `phpstan analyse --memory-limit=1G` 0 galat, `php artisan test -c phpunit.lane.xml tests/Feature/Appointments` 683/683. `npx vp check resources vite.config.ts` bersih. `npm run check` penuh memberi 2 peringatan di `whatsapp-service/src/server.ts` (tipe `Buffer`, `node_modules` service tidak dipasang; sama dengan catatan jalur A, di luar jalur C). Pest paralel penuh dan Vitest penuh tidak diulang setelah perbaikan satu berkas PHP bertipe-saja itu.

---

## MT-T13.3-03 — Antrean stabil saat polling (menggantikan D-269)

- **Branch:** `fix/t13-3-03-antrean-stabil-polling` (dari `feature/m13-c`). **Dasar: keputusan user 23 Nov 2026 (perbaiki sekarang)**; menggantikan butir 5 MT-T13.3-01 dan D-269.
- **Riwayat `QueuePollingTest` (kasus TC-21/TC-31/QUEUE-09, D-158):** `pollingFocusState()` (fokus + `top` viewport) → (sempat) `pollingQueueFocusState()` (posisi relatif tabel, D-269) → **kembali persis ke `pollingFocusState()` asli**; helper `pollingQueueFocusState()` dihapus. Berkas hasil pemulihan identik dengan sebelum komit `4687270` (`git diff 4687270^ -- tests/Browser/QueuePollingTest.php` kosong, sebelum test baru ditambahkan).
- **Bukti merah:** `storage/logs/orca/m13-c/red-polling-original.log` — test asli gagal `top` 587 → 603 (+16px). Test baru "posisi tabel antrean tidak bergeser…" (di `QueuePollingTest`, 390/768/1440) merah: `red-queue-stable.log` ("lebar 390: alasan muncul… 592 vs 576").
- **Akar:** blok alasan "Panggil berikutnya" (`queue-call-next-reason`) dan tombol "Atur urutan" dirender bersyarat di atas tabel, sehingga polling mengubah tinggi isi di atasnya (alasan muncul +72px, tombol hilang −56px di 390px).
- **Perbaikan (`pages/staff/queue/show.tsx`):** dua konstanta bernama — `CALL_NEXT_REASON_SLOT = 'min-h-[3lh] text-sm md:max-w-xs md:text-right'` (tiga baris, alasan terpanjang dari server) dan `REORDER_START_SLOT = 'min-h-11 w-full md:min-h-10 md:w-auto'` (tinggi kontrol kit). Wadah selalu dirender; isinya bersyarat. Hanya satuan `lh` dan kelas kit, tanpa hardcode piksel.
- **Hasil ukur (tinggi blok header `queue-header` dan posisi atas tabel dalam dokumen, awal → siklus 1 [alasan muncul, Atur urutan hilang] → siklus 2 [alasan hilang]):** 390 → header 264/264/264, tabel 648/648/648; 768 → 176/176/176, 440/440/440; 1440 → 224/224/224, 504/504/504. Tanpa scroll halaman. Potret: `shots/queue-stable-{390,768,1440}-1-awal.png`, `…-2-alasan.png` (390/768/1440 untuk "awal" dan "alasan").
- **Harga tampilan:** keadaan tanpa alasan menyisakan ruang kosong ±60px (tiga baris) di bawah "Panggil berikutnya" dan ±44px (390px) di atas tabel saat "Atur urutan" tidak ada. Dipilih menurut contoh keputusan user ("ruang tetap/min-height").
- **Batas:** hanya perubahan akibat polling pada dua blok itu yang dijaga. Keadaan basi (`FreshnessIndicator` menampilkan "Coba lagi") dan alert galat aksi (`queue-error`) tidak diukur.
- **Test lama berubah:** tidak ada lagi (D-269 dicabut; `QueuePollingTest` lama utuh). Test baru ditambahkan.
- **Kebutuhan dokumen:** D-269 (orchestrator) digantikan keputusan user ini; `design/04` §7.3 / `design/06`: blok alasan dan tombol "Atur urutan" memakai ruang tetap; `08-testing.md`: kasus stabilitas polling.

## MT-T13.3-04 — `RowOpenButton` tidak menimpa baris di bawahnya

- **Branch:** `fix/t13-3-04-row-open-button-tinggi`. **Berkas bersama diubah atas izin orchestrator** (temuan tumpang tindih di potret 768): `components/row-open-button.tsx` (+ `row-open-button.test.tsx` baru), `tests/Browser/AppointmentApprovalFlowTest.php` (test baru).
- **Akar (terbukti dari kode dan pengukuran):** ukuran bawaan `Button` kit `default` = `h-11 … md:h-10`. `RowOpenButton` hanya menambah `h-auto` (tanpa awalan); `tailwind-merge` tidak menimpa `md:h-10`, jadi di ≥768px tombol terkunci 40px dan nama yang patah 3 baris (60px) keluar dari kotaknya lalu menimpa No. RM. Terukur: tinggi tombol 40, teks 60, tombol berakhir `y=870` = awal baris No. RM.
- **Perbaikan:** tambah `md:h-auto` pada `className` `RowOpenButton`.
- **Bukti merah → hijau:** Browser "nama pasien panjang … tidak menimpa No. RM di sel Pasien (390/768/1024/1440)" merah di 768 (`red-overlap.log`: "lebar 768: teks nama di dalam tombol"), hijau sesudah; Vitest `row-open-button.test.tsx` merah tanpa perbaikan ("expected … to include 'md:h-auto'"), hijau sesudahnya.
- **Pemakai lain (diverifikasi dengan potret dan pengukuran 390/768/1440, nama panjang):** permintaan perubahan (`/staff/change-requests`): teks di dalam tombol, anak sel tidak saling menimpa, tinggi tombol 48/40/24, tanpa scroll halaman (`probe-change-requests.log`, `shots/change-requests-*.png`). Permintaan delegasi (`/staff/delegations`): sama; tinggi tombol 72/240/60 — di 768px nama asisten sangat panjang (±70 huruf) jadi kolom sempit dan tinggi karena lebar kolom otomatis (sebelumnya teks keluar dari kotak 40px dan menimpa baris bawahnya; kini baris ikut membesar) (`probe-delegasi.log`, `shots/delegation-requests-*.png`).
- **Hijau:** Vitest `components/{appointments,change-requests,delegations}` + `row-open-button` (37 berkas, 223 test); Browser `AppointmentApprovalFlowTest`, `StaffChangeRequestsIndexTest`, `StaffDelegationsIndexTest`, `AssistantDelegationsIndexTest`, `StaffOperationalListsTest`, `ResponsiveLayoutTest`, `StaffQueueShowTest`, `QueuePollingTest`: 94/94.
- **Lebar kolom Sesi di 768px — tidak dapat diperbaiki tanpa keputusan tampilan:** terukur (nama panjang, 1 baris) kolom pilih 56, Pasien 95, Sumber 68, Sesi 109, Diajukan 109, Status 167, Aksi 88 = 691px dalam wadah 688px. Semua kolom sudah pada lebar minimum isi (No. RM dan jam sudah boleh patah), sehingga menambah lebar Sesi berarti menyempitkan kolom lain atau melanggar NFR-01 (tombol Setujui terpotong). Sesi tinggi karena baris "drg. … · Cabang …" patah di kolom 109px (tinggi baris 165px). Opsi yang butuh keputusan user: menggabungkan Sumber ke sel Pasien (menghemat 68px), menyembunyikan Sumber di bawah 1024px, atau menaikkan titik beralih daftar dua baris dari 768px ke 1024px (usulan 1–2 di MT-T13.3-02).
- **Usulan (tidak dikodekan):** kolom Pasien sebaiknya memberi nama tombol ruang minimum (mis. `min-w`) bila daftar dua baris dipertahankan di 768px.

### F2 ulang jalur C setelah MT-T13.3-03/04 (kunci `/tmp/toothfairy-f2.lock`, 23 Nov 2026; log `storage/logs/orca/m13-c/f2-*.log`)

- `vendor/bin/pint --test` lulus; `phpstan analyse --memory-limit=1G` 0 galat; `npm run types:check` bersih; Vitest 202 berkas, 1518 test hijau; `npm run build` sukses; Concurrency (`phpunit.xml` asli) 7/7, 440 assertion; `npx vp check resources vite.config.ts` bersih (`npm run check` penuh: 2 peringatan `whatsapp-service/src/server.ts`, di luar jalur C, sama seperti sebelumnya).
- Pest paralel `Unit,Feature,Browser` 6005/6006: satu gagal di berkas yang tidak disentuh jalur C — `DoctorStatusBranchFlowTest` (kasus keyboard "Ubah cabang praktik", fokus kembali ke 'Undangan asisten'); **lulus 11/11 pada jalan ulang berkas itu** (tidak stabil di bawah beban paralel; sama seperti catatan jalur A).
