# Catatan jalur G (T13.7) — M13 [D-243, D-265, D-267, D-270]

Diisi **hanya** oleh worker jalur G. Branch jalur: `feature/m13-g` (dari `staging` `a0b6ab9`); folder `feature-m12g`, DB `toothfairy_poli_gigi_wt_m12g`, port 8029 (tidak dipakai: tidak ada pengukuran halaman yang membutuhkan server di jalur ini). Jawaban orchestrator atas `ask` 1 (`msg_280721fdd297`): rencana disetujui (Q1 data minimal asal harapan 44/40 tidak dilonggarkan, Q2 penjaga dengan satu pengecualian terdaftar, Q3 laporan jujur tanpa mencari-cari penghapusan, Q4 koreksi dokumen milik orchestrator cukup dicatat di sini, Q5 `[TERBUKA OQ-50/51/52]` tanpa aturan baru).

## Butir 1 — Test bersama

Baseline di `staging` (sebelum perubahan): `ControlSizeCleanupTest` 5/5, `StaffOperationalListsTest` 8/8, `ResponsiveLayoutTest` 9/9, `TouchTargetSizeTest` 4/4, Vitest `resources/js/lib` 8 berkas 81 test; semuanya hijau (`storage/logs/orca/m13-g/base-browser.log`, `base-vitest-lib.log`). Jadi tidak ada kasus yang merah; pekerjaan butir ini hanya menutup kasus yang lulus secara hampa.

- **`ControlSizeCleanupTest` (commit `c8f7b3b`):**
  - Kasus `/staff/walk-in/create` masuk sebagai dokter sehingga mengukur halaman 403 (catatan jalur B). `controlSizeStaff(bool $asAssistant = false)`: kasus walk-in kini asisten dokter yang sama; pasien dan persetujuan tetap dokter. Dataset diberi parameter ketiga (`$asAssistant`). Harapan 44/40 tidak berubah.
  - Kasus audit log (`/admin/audit-log`): disiapkan satu catatan (`activity('auth')->causedBy($superadmin)…->log('login')`) dan `assertPresent('[data-slot="checkbox"]')` sehingga kotak pilih, tombol urut, dan "Urutkan menurut" ada di DOM yang diukur (sebelumnya halaman kosong). Hasil: 5/5 hijau (136 assertion).
  - **Temuan (Q1 dari orchestrator: berhenti, laporkan, tidak mengubah harapan/komponen):** bila kasus pasien dan persetujuan juga diberi satu baris, dua kontrol berada di bawah 44/40 — tautan nama pasien `patient-name-link` (`<a>`, tinggi 24px di 390px, `/staff/patients`) dan `RowOpenButton` `view-approval-{id}` (24px di 1440px, `/staff/approvals`; kelas `md:min-h-6`, `variant="link"`). Bukti: `storage/logs/orca/m13-g/probe.log` (dihasilkan berkas probe sementara yang tidak di-commit) dan kegagalan `Failed asserting that 24 is identical to 44` / `… to 40` pada percobaan pertama (`controlsize-1.log`). Kedua kasus dikembalikan tanpa data baris (keadaan semula), sehingga **kasus pasien dan persetujuan tetap tidak mengukur kontrol Data Table**. Butuh keputusan: apakah nama-tautan di dalam baris tabel termasuk aturan "tinggi tombol/isian 44px di ponsel dan 40px di ≥768px" (`design/04` §7.1 hanya mengatakan `RowOpenButton` "44px di ponsel"; di ≥768px bertinggi min 24px dengan sengaja, `row-open-button.tsx`) `[TERBUKA]`.
- **`StaffOperationalListsTest`, `ResponsiveLayoutTest`, `TouchTargetSizeTest`:** dijalankan, hijau, **tidak diubah** (tidak ada kasus hampa yang ditemukan: kasus antrean/persetujuan di `StaffOperationalListsTest` memakai baris sungguhan; `ResponsiveLayoutTest` antrean memeriksa `thead`/`tbody tr` yang tetap ada).
- **`kit-adoption-*`:** hijau di baseline dan tidak diubah (`jalur-a` mengecualikan `approval-*`; `f2a` sudah melarang `<table>` native di `pages/admin`, `components/admin`).
- **Test lama berubah (D-267 a/b):** `ControlSizeCleanupTest` kasus walk-in: aktor dokter → asisten dokter yang sama (dasar D-266 dan D-267 a; harapan ukuran sama); kasus audit log: ditambah satu catatan dan `assertPresent` kotak pilih (menambah, tidak melonggarkan; dasar D-267 b).

## Butir 2 — Penjaga D-265

- `resources/js/lib/data-table-adoption.test.tsx` (baru, 12 test). Memindai delapan area (`AREAS` = nama + pola path): `pages/staff/{queue,approvals,patients,change-requests,sessions,assistants,delegations}`, `components/{queue,change-requests,sessions,assistants,delegations}`, `components/appointments/approval-*`, `components/patients/patient-{list,table}`, `pages/staff/patients/index`, `pages/admin/audit-log`, `components/admin/audit-log-*`. **Tidak** memindai `patient-tab-content.tsx`/`pages/staff/patients/show.tsx` (tab pasien di luar delapan).
- Aturan: (a) tiap area memasang `<DataTable`; (b) tanpa `<Table*>` kit dan `<table|thead|tbody|tfoot|tr|th|td>` native; (c) tanpa impor `@/components/ui/table`; (d) tanpa `SearchField`; (e) `ui/pagination` hanya boleh diimpor `pages/staff/approvals/index.tsx` (konstanta bernama `SHARED_PAGINATOR_FILES`: dua `DataTable` satu paginator, jalur C).
- **Bukti jujur (bukan merah karena fitur belum ada):** penjaga **hijau sejak awal** (12/12; `guard-green-awal.log`) karena kedelapan halaman sudah bermigrasi. Tidak hampa dibuktikan dengan pelanggaran sementara (tidak di-commit, berkas dipulihkan `git checkout --`): `<table>` di `pages/staff/sessions/index.tsx`, impor `SearchField` di `assistant-table.tsx`, impor `ui/pagination` di `pages/staff/queue/show.tsx`, impor `ui/table` di `audit-log-table.tsx` → 4 test gagal (masing-masing menyebut berkas yang dilanggar); `<DataTable` diubah di `queue-table.tsx` → test "memindai berkas staff/queue dan ada yang memasang <DataTable" gagal (1 dari 12). Log: `guard-merah-pelanggaran-sementara.log`. Percobaan pertama memakai `sed \b` (tidak bekerja di BSD sed) sehingga satu pelanggaran tidak berlaku; diulang dengan `perl` dan terbukti.

## Butir 3 — Kode lama yang tak terpakai

**Tidak ada kode lama yang terbukti tak terpakai; tidak ada yang dihapus** (disetujui orchestrator, Q3). Bukti (`storage/logs/orca/m13-g/g-bukti-rg.log`, dan pencarian ekspor di skrip scratchpad):

- `<Table*>`/`<table>` langsung di delapan area (tanpa test): kosong. `SearchField` di delapan area: kosong. `Pagination` di delapan area: hanya `pages/staff/approvals/index.tsx:20,193` (sengaja, dua tabel satu paginator).
- `'pagination'` level atas di `app/`: hanya `Admin/UserController` (`admin/users`, di luar delapan, dipertahankan). `PaginationMeta`/`PaginationLinks` (`ui/pagination.tsx`) dipakai `paginated.ts`, `admin-list-section.tsx`, `admin/users.tsx` (tipe bersama).
- Berkas non-test di `components/`, `pages/`, `lib/`, `hooks/` tanpa pengimpor: hanya `*-fixture.ts` (dipakai test). Ekspor tanpa pemakai di berkas sumber lain: hanya **tipe** yang dipakai di berkasnya sendiri (`MarkNoShowTarget`, `RejectTarget`, `ApprovalSession`, `ApprovalEvent`, `ApprovalOriginEnded`, `SessionBranch`, `SessionActions`, `RevokeTarget`, `QueueRowContextValue`, dst.) dan `SESSION_EXPIRED`, `APPOINTMENT_STATUS_TONE`, `sortParams`, `sessionsUrl` (dipakai di berkasnya sendiri dan test). Tidak dihapus (YAGNI; mengubah ekspor tanpa kebutuhan = perubahan di luar spec).
- `ui/table`, `ui/pagination`, `SearchField`, `ExpandableText`, `RowOpenButton` tetap dipakai halaman di luar delapan (admin/users, doctors, branches, consent-texts, whatsapp, tooth-conditions, schedules, reports, patient/visits, patient/follow-ups, tab pasien) dan `data-table`.

## Butir 4 — Dokumen yang diubah (per berkas)

| Berkas | Perubahan (sumber: catatan jalur dan kode yang dibaca) |
|---|---|
| `design/04-components.md` | §7.1a: hanya `rowSortingFeature` + `rowSelectionFeature` dan penjaga adopsi; API (`pagination={{label,testId}}`, `showSortSelect`, `selectable: false`, `pageKeys`, kunci `<daftar>_sort`); pagination mandiri untuk dua tabel; `meta.head`; context kecil per tabel; kolom bersyarat dan tab status tautan; klik baris (permintaan perubahan, audit log); `RowOpenButton` `md:h-auto` (akar terukur) dan chip Field boleh membungkus; lebar kolom pilih di tablet `[TERBUKA OQ-51]`; kotak pilih tanpa aksi `[TERBUKA OQ-48b, OQ-50]`; halaman di luar batas `[TERBUKA OQ-52]`. §7.3: antrean = Data Table tanpa urut/cari/paginasi, tiga baris di ponsel (terukur), ruang tetap saat polling [D-270] (menggantikan D-269), keterbatasan 1024px `[TERBUKA OQ-51]`. §7.7: audit log Data Table dan `Paginated<T>`, kunci urut per daftar, antrean tetap Data Table |
| `design/06-screens.md` | Delapan baris: urut kolom + kolom yang dapat diurutkan (kunci `sort`), pilih baris + ringkasan, antrean (ruang tetap), pasien (Kunjungan terakhir tidak dapat diurutkan [D-128/D-132], Nomor HP satu baris [D-270]), permintaan perubahan (tab tautan, klik baris), asisten/delegasi (kunci per daftar), audit log (`logs` `{data,meta,links}`, filter mempertahankan urutan, tanpa toolbar). Baris walk-in dari jalur B diperiksa: konsisten, tidak diubah |
| `design/07-ux-writing-accessibility.md` | §2 (pintasan walk-in hanya bila `can_walk_in`, usulan jalur B), §2b baru (teks Data Table dan tabel `getRowLabel` per halaman, dibaca dari kode), §5 dua baris (urut kolom `aria-sort`/select ponsel; pilih baris, area sentuh, perhentian Tab) |
| `design/03-layout-navigation.md` | §6: kolom pilih di kanan di ponsel, kolom grid `auto` tambahan |
| `03-system-design.md` | Bagian baru "Urut kolom daftar [D-265, D-268]" (kontrak `sort`/`direction`, kunci per halaman, whitelist per halaman, **galat validasi 302 + `errors.sort` GET / 422 JSON**, urutan penyusunan query, tanpa kolom klinis); props audit log `logs {data, meta, links}` tanpa `pagination`/`links`; query `sort`/`direction` audit log; `ListAuditLogs::handle(filters, ListSort, validated, viewer)`; `Support/ListSort`; folder `components/data-table` dan `queue`; penunjuk pada enam kontrak halaman |
| `06-code-style.md` | §B7a (pengecualian audit log dihapus, galat validasi, kolom klinis tidak masuk whitelist, lingkup sebelum urut), §C2 (penjaga `data-table-adoption`) |
| `07-security.md` | §5: baris "Urut kolom daftar" (whitelist, kolom klinis, lingkup, kotak pilih tanpa aksi) |
| `08-testing.md` | §3a butir 9–11 (selector Browser untuk Data Table, penjaga adopsi + closure `: void`, Concurrency dan `phpunit.lane.xml`); blok M13 T13.3–T13.7 (test baru, bukti merah → hijau), tabel "lama → baru + D-xx", temuan pengukuran, F2 per jalur; baris ListSort: "422" → galat validasi |
| `11-glossary.md` | Urut kolom: galat validasi; baris baru "Nama baris" (`getRowLabel`) dan "Ruang tetap (antrean)" |
| `DESIGN.md` | Peta dokumen dan aturan 10 menyebut Data Table |
| `README.md` | Indeks (M13, catatan jalur), baris riwayat 2026-11-23 |
| `02-trd.md` | Dibaca: §2.2 sudah memuat `@tanstack/react-table` 9.x (jalur A), tidak diubah |
| `04-erd.md`, `05-backend-schema.md` | Tidak ada skema baru: `rg "sort\|direction\|Data Table\|tanstack"` hanya menemukan `sort_order` (antrean, lama). Tidak diubah |

`01-prd.md`: tidak disentuh (bukan milik jalur G; PRD §5.2/Q60 sudah ditulis jalur B).

## Daftar ketidaksesuaian dokumen vs keputusan (untuk orchestrator; tidak saya ubah)

1. **`10-decision-log.md` D-265:** menyebut `manualPagination`, `manualFiltering`, dan `ui/dropdown-menu`/`pageName`/`sortName`/`directionName`. Pelaksanaannya (D-268 butir 5, jawaban orchestrator ke jalur A): paginasi = tautan server `ui/pagination`; TanStack hanya `rowSortingFeature` (manual) + `rowSelectionFeature`; tidak ada filter TanStack (cari = `q` server) dan tidak ada `ui/dropdown-menu` pada Data Table. Kunci query per daftar bernama `<daftar>_page`, `<daftar>_sort`, `<daftar>_direction`.
2. **D-268 butir 8** ("kolom di luar whitelist → 422") dan `m13-fase-4.md`: yang benar menurut kode dan test (dua jenis permintaan): **302 + `errors.sort` untuk GET browser/Inertia, 422 untuk JSON**.
3. **D-269** digantikan D-270 butir 2 (sudah tercatat di D-269); dokumen yang saya tulis tidak menganggap D-269 berlaku.
4. Perilaku baru yang belum tercatat di decision log: **filter mempertahankan urutan** (`sort`/`direction`) — audit log (jawaban orchestrator jalur F Q2 = B1), sesi (jawaban jalur E Q3), persetujuan (jalur C), asisten/delegasi (`q` membuang `*_page` tetapi mempertahankan `*_sort`); pindah tab status di permintaan perubahan mereset urut/cari/halaman (perilaku lama).
5. **Koreksi jalur F:** `PaginationMeta` adalah tipe bersama (`ui/pagination.tsx`), bukan tipe buatan halaman audit log; tidak ada yang dihapus.
6. **`09-implementation-plan.md`:** baris T13.3–T13.7 masih berstatus "Menunggu" (T13.1 dan T13.2 sudah "Selesai"); `microtask/README.md` tidak saya periksa isinya (bukan milik jalur G).
7. **D-270 butir 3 (≥900px satu baris):** di kode Persetujuan `No. RM`/jam sesi memakai `md:whitespace-normal` (teks hanya patah bila kolom sempit); ukuran terukur jalur C: 768 → 688/688, 900 → 820/820, 1024 → 807/688 (bergulir di wadah, sudah demikian sebelum D-265: 787/688). Tidak bertentangan; dicatat agar tidak dibaca sebagai "tepat 900px".
8. Teks "kotak centang disembunyikan di halaman tanpa aksi" (OQ-50, usulan lanjutan) **tidak** diterapkan di dokumen: D-265 tetap berlaku (kotak pilih di delapan tabel).

## [VERIFIKASI]

- `design/04` §7.1a/§7.3: semua klaim ukuran (56/64px kolom pilih; 688/807/721px) dipindahkan dari catatan jalur C–E hasil pengukuran browser mereka; tidak saya ukur ulang (jalur G tidak menjalankan server). Tombol urut/kotak pilih/aria-sort: dibuktikan Vitest dan Browser jalur masing-masing, dan keempat Browser bersama hijau di akhir.
- Struktur `getRowLabel` per halaman dibaca langsung dari kode (`rg getRowLabel`), bukan dari catatan.
- `phpunit.lane.xml` + Concurrency: tidak dijalankan di jalur G (tidak ada perubahan `app/`); lihat `08-testing.md` §3a butir 11.

## Usulan (tidak dikodekan)

- Nama-tautan di baris (`patient-name-link`, `RowOpenButton` ≥768px) bertinggi 24px; bila aturan 44/40 dimaksudkan berlaku, perlu keputusan komponen (bukan harapan test). Saat ini kasus pasien/persetujuan di `ControlSizeCleanupTest` tetap tanpa baris.
- `pages/staff/queue/show.tsx` memakai `min-h-[3lh]` (nilai arbitrer berunit `lh`, satu konstanta bernama; jalur C). Bukan pelanggaran token piksel; bila ingin murni token, tambahkan token tinggi baris teks.
- OQ-48b/OQ-50 (aksi kotak pilih), OQ-51 (lebar tablet), OQ-52 (halaman di luar batas) tetap terbuka; dokumen menandainya `[TERBUKA]`.

## Pemeriksaan di akhir jalur G (23 Nov 2026; log `storage/logs/orca/m13-g/f-*.log`)

- `vendor/bin/pint --test` lulus; `npm run types:check` bersih; `npm run build` sukses; `npx vp check resources vite.config.ts` bersih (589 berkas). `vp check` dengan `whatsapp-service/src` keluar kode 1 hanya karena 2 peringatan lint (`Buffer`/`NodeJS.Timeout`, `node_modules` service tidak dipasang; sama seperti jalur A, C, D, E, F).
- Vitest penuh: 206 berkas, 1577 test hijau (termasuk penjaga baru 12).
- Browser (satu per satu, `phpunit.lane.xml`): `ControlSizeCleanupTest` 5/5, `StaffOperationalListsTest` 8/8, `ResponsiveLayoutTest` 9/9, `TouchTargetSizeTest` 4/4.
- PHPStan tidak dijalankan (tidak ada perubahan di `app/`). F2 penuh (Pest paralel + Concurrency) dijalankan orchestrator.
