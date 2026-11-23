# Catatan jalur K2 (T13.10 tahap 2) — M13 [D-273]

Diisi **hanya** oleh worker jalur K2. Branch jalur: `feature/m13-l` (dari `staging` `634b168`); folder `feature-m12a`, DB `toothfairy_poli_gigi_wt_m12a` (uji: `..._wt_m12a_testing`, 49 tabel), port app 8020 / Vite 5190 (tidak dipakai: potret dan ukuran lewat Browser test Pest sementara, server milik plugin pada port acak). Log dan potret: `storage/logs/orca/m13-l/` (di-ignore git); potret di `storage/logs/orca/m13-l/shots/` (`k2-empty-*` = keadaan kosong, `k2-data-*` = berisi data, masing-masing 390/768/1440; `probe-k2.json` = ukuran bingkai).

Keputusan orchestrator (23 Nov 2026) atas pertanyaan K2: API `emptyState` per tabel + `AdminListSection` `children` fungsi; `data-test` baru `tooth-condition-empty` dan `{testId}-empty` (report-table); dua baris pencatatan di `design/07` §2a; fallback `report-table` (baris `table-row`) bila terbukti rusak; `ui/table` tidak diubah; `user-table` > ±80 baris dicatat sebagai usulan, tidak dipecah.

## MT-T13.10-04 — Keadaan kosong tetap berbentuk tabel di delapan tabel `ui/table` lain

- **Branch:** `feat/t13-10-04-keadaan-kosong-delapan-tabel` (dari `feature/m13-l`), commit `4b7f899`; dokumen: `docs/t13-10-04-dokumen-keadaan-kosong-delapan-tabel`.

### Inventaris (sebelum pekerjaan)

| Tabel | Kolom | Kosong sebelumnya | Sisa gaya lama |
|---|---|---|---|
| `user-table` | 6 | `users.tsx`: `<p data-test="user-empty">` menggantikan tabel | tidak ada |
| `consent-text-table` | 6 | `AdminListSection` (`consent-text-empty`) menggantikan tabel | tidak ada |
| `tooth-condition-table` | 6 | halaman: `<p>` tanpa `data-test` menggantikan tabel | tidak ada |
| `whatsapp-delivery-table` | 5 | `AdminListSection` (`whatsapp-deliveries-empty`) menggantikan tabel | `last:border-b-0` pada baris (redundan dengan `TableBody`) |
| `branch-table` | 5 | `AdminListSection` (`branch-empty`) | tidak ada |
| `doctor-table` | 6 | `AdminListSection` (`doctor-empty`) | tidak ada |
| `report-table` | 2 | `<p>` tanpa `data-test` di dalam kartu | pembungkus `div.overflow-x-auto`, `border-b border-rule` di baris judul, `last:border-b-0`, sel judul menempel `bg-card` (putih di atas judul `md:bg-muted`) |
| `schedule-table` | 7 (8 bila ada kolom Dokter) | tabel selalu dirender dan `<p data-test="schedule-empty">` di bawah, di luar bingkai | tidak ada |

`components/schedules/exception-list.tsx` bukan tabel (`<ul>` daftar baris, `design/04` §7.2): tidak diubah, `exception-empty` tetap kalimat biasa. `pages/staff/onboarding/show.tsx` `schedule-empty` juga `<ul>` (di luar jalur).

### Dikerjakan

- `ui/table` **tidak diubah**. Tiap tabel menerima prop `emptyState: ReactNode` (wajib) dan memasang `TableEmpty` di `TableBody` bila tanpa baris; jumlah kolom = konstanta bernama `COLUMN_COUNT` di tiap berkas (`schedule-table`: `COLUMN_COUNT + (showDoctor ? 1 : 0)`).
- `admin-list-section.tsx`: `isEmpty` dihapus; `children` berupa fungsi `(emptyState) => ReactNode`; kalimat kosong ("Belum ada…" bila tanpa `q`, "Tidak ada {objek} yang cocok. Periksa kata kunci." bila ada) tetap dibuat di satu tempat dan diteruskan ke tabel. Halaman `admin/{branches,doctors,consent-texts}` dan `WhatsappDeliveryTable` menyesuaikan satu pemanggilan.
- `admin/users`, `admin/tooth-conditions`, `staff/schedules/index`: kalimat yang sudah ada dipindah ke `emptyState` (tanpa kelas tampilan). Teks tidak berubah; data-test baru hanya `tooth-condition-empty`.
- `report-table`: pembungkus `overflow-x-auto` dihapus (bingkai `ui/table` kontainer gulir; diganti `div` biasa hanya untuk `mt-2`), `border-rule` dan `last:border-b-0` dihapus, sel judul menempel `bg-card md:bg-muted`, baris kosong `TableRow variant="empty" className="table-row"` + `TableCell colSpan` (fallback yang disetujui: lihat temuan 1) dengan `data-test="{testId}-empty"`.
- Pembantu test `components/ui/empty-table-expectation.ts` (satu harapan "tabel kosong tetap tabel" dipakai tujuh berkas test).

### Bukti merah → hijau

- Vitest sempit (`red-vitest.log`): **14 gagal** | 181 lulus (admin-list-section 2, tujuh tabel, report-table 3, schedule-table 2, whatsapp 2). Setelah implementasi (`green-vitest.log`): folder `components`, `lib`, `pages` **1.527/1.527** (202 berkas). Tipe bersih (`npm run types:check`), `vp check` hijau (599 berkas).
- Browser `TableFrameEmptyStateTest` (lima test K1 + lima baru, `red-browser.log`): **merah 3 dari 10** — Pengguna kosong tanpa bingkai, Jadwal kosong 0 baris, latar sel judul laporan `oklch(1 0 0)` ≠ judul `rgb(247, 247, 246)`; tujuh lainnya (delapan tabel berisi data, fokus Cabang/Dokter/Jadwal, laporan lebar) hijau sejak awal karena itu penjaga regresi. Setelah implementasi 10/10 (`green-browser-1.log`).
- Browser terdampak (21 berkas halaman terkait, `browser-affected-1.log`): 209/212; **3 gagal** = tiga harapan lama "tabel hilang" (di bawah); setelah diubah 56/56 pada tiga berkas itu.

### Test lama yang berubah (dasar D-273, D-267 b)

| Test | Lama → baru |
|---|---|
| Vitest `admin-list-section.test.tsx` | `isEmpty` + "isi tidak dirender saat kosong" → `children` fungsi yang selalu dirender dan menerima kalimat kosong |
| Vitest `whatsapp-delivery-table.test.tsx` | "kosong: judul tetap, satu kalimat, tanpa tabel" → tabel dan judul lima kolom tetap, kalimat di satu baris yang menjangkau lima kolom (juga kalimat "tidak cocok") |
| Vitest `report-table.test.tsx` | "tabel kit dibungkus overflow-x-auto milik ReportTable" → bingkai `ui/table` kontainer gulir, tanpa pembungkus overflow kedua (D-210 a); tambah: judul tanpa `border-rule`, sel judul `md:bg-muted` |
| Browser `ScheduleManagementFlowTest` | `assertMissing('[data-test="schedule-table"] tbody tr')` → tepat satu `tbody tr` berisi `schedule-empty` |
| Browser `StaffReportsIndexTest` | `assertMissing('[data-test="report-doctors"] tbody tr')` dan `…report-treatments…` → satu baris berisi `report-doctors-empty` / `report-treatments-empty` |
| Browser `UserAccessManagementFlowTest` | `assertMissing('[data-test="user-table"]')` (judul "tanpa tabel") → tabel ada dengan satu baris berisi `user-empty` |

Render lama di tujuh berkas Vitest hanya diberi `emptyState={null}` (prop baru wajib), tanpa mengubah harapan. Test lintas halaman (`StaffOperationalListsTest`, `ResponsiveLayoutTest`, `ControlSizeCleanupTest`, `TouchTargetSizeTest`, dan seterusnya) tidak perlu diubah.

### Potret dan ukuran (`probe-k2.json`, 52 potret)

Delapan tabel × (kosong, berisi) × 390/768/1440: `scrollWidth <= innerWidth` di semua; **tanpa gulir di dalam bingkai** (`frame.scrollWidth - clientWidth` = 0) di semua, termasuk `schedule-table` 8 kolom (dua dokter) di 768px (bingkai 686/686): tidak ada pelonggaran kelas yang perlu dilakukan (lebar kolom tidak diubah jalur ini). Sel kosong menjangkau lebar bingkai (mis. 340/340 di 390px, 686/686 di 768px, 1102/1102 di 1440px), kecuali satu temuan di bawah. Laporan di 390px dengan nama dokter tanpa spasi: bingkai bergulir di dalamnya, kolom pertama tetap menempel (jarak ke tepi bingkai < 3px saat `scrollLeft` 60) dan halaman tidak bergulir (Browser test). Cincin fokus di Cabang, Dokter, Jadwal (Tab 80 kali, 390/768/1440) tidak terpotong bingkai.

### Temuan dan usulan (tidak dikodekan di jalur ini)

1. **Sel `TableEmpty` menyusut di <768px.** Baris kosong `block` berisi sel `table-cell` → sel berada di tabel anonim yang menyusut sesuai isi: pesan pendek bergeser dari tengah (terukur 7px: "Tidak ada versi yang cocok. Periksa kata kunci." di 390px; sel 327 dari 342px). Simulasi `display: block` pada sel menghasilkan 0px (`probe2-block-fix.json`). Usulan: tambahkan `max-md:block` pada sel di `TableEmpty` (`ui/table.tsx`, milik K1/orchestrator; berlaku juga untuk delapan Data Table). Untuk `report-table` (tetap ber-layout tabel di ponsel, `tbody` `table-row-group`) `block` tidak membantu — sel menyusut ke 220 dari 306px; karena itu `report-table` memakai baris `table-row` (fallback yang disetujui; sel 306/306px).
2. `user-table.tsx` 233 baris (> ±80 baris per komponen; menu baris + sel): tidak dipecah (YAGNI di luar spec); usulan tiket tersendiri bila diinginkan.
3. Teks baru: **tidak ada**. Dua kalimat yang sudah ada dicatat di `design/07` §2a (Kondisi gigi, Laporan).

## Kebutuhan perubahan dokumen (untuk orchestrator)

- `10-decision-log.md`: catat keputusan K2 (API `emptyState` wajib per tabel `ui/table`; `AdminListSection` `children` fungsi; fallback `report-table`); usulan butir 1 (`max-md:block` pada `TableEmpty`) bila disetujui.
- `09-implementation-plan.md` dan `microtask/README.md`: status T13.10 tahap 2 (MT-T13.10-04).
- Dokumen yang saya ubah (milik K2): `design/04` §7.1 dan §7.7, `design/06` (delapan baris halaman), `design/07` §2a (dua baris + kalimat keadaan kosong), `08-testing` (bagian "T13.10 tahap 2").
- `design/04` §7.1a (Data Table): tidak berubah.

## Hasil F2

23 Nov 2026, kunci `/tmp/toothfairy-f2.lock`, tidak ada worker lain aktif (beban mesin 2–3), `phpunit.lane.xml` untuk Pest; Concurrency dengan `phpunit.xml` asli. Log di `storage/logs/orca/m13-l/`.

| Pemeriksaan | Hasil | Log |
|---|---|---|
| `vendor/bin/pint --test` | hijau | `f2-pint.log` |
| `vendor/bin/phpstan analyse --memory-limit=1G` | 0 galat | `f2-phpstan.log` |
| Pest paralel (`--parallel --testsuite=Unit,Feature,Browser`) | **6.118/6.118 lulus**, tanpa timeout | `f2-pest-parallel.log` |
| Pest Concurrency (serial, `phpunit.xml` asli) | 9/9 (464 assertion) | `f2-pest-concurrency.log` |
| `npx vp check resources vite.config.ts` | hijau (0 galat, 0 peringatan) | `f2-check-resources.log` |
| `npx vp check resources vite.config.ts whatsapp-service/src` | 0 galat, 2 peringatan lama di `whatsapp-service/src` (`server.ts`, `whatsapp-connection.ts`; bukan berkas jalur ini) | `f2-check.log` |
| `npm run types:check` | bersih | `f2-types.log` |
| Vitest | 1.631/1.631 (212 berkas) | `f2-vitest.log` |
