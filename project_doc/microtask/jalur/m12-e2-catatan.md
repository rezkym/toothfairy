# Catatan jalur E2 — M12 (T12.6: interaksi odontogram)

Diisi **hanya** oleh worker jalur E2, satu bagian per microtask. Kebutuhan perubahan dokumen bersama dituangkan di T12.8.

Rujukan: `exp/<berkas>` = berkas di worktree eksperimen `experimental-odontogram` (branch `experimental/odontogram-interaktif`, `893e658`). Dasar jalur: `staging` `ff4d2c5`, lalu merge `staging` yang memuat D-261.

## Persiapan

`git merge --no-ff staging` bersih. Composer dan npm memasang dependensi terkunci. `db:show` = `toothfairy_poli_gigi_wt_m12e2`. Build lulus. `tests/Feature/Database` lulus 481 test (4.188 assertion); DB test jalur punya 49 tabel. Log di `storage/logs/orca/m12-e2/setup-*.log`.

## MT-T12.6-01 — Port dan pecah panel odontogram

Branch `refactor/t12-6-01-pecah-panel-odontogram`.

### Keputusan user yang berlaku (D-261)

P1 (reduced-motion diterapkan pada odontogram, mengecualikan D-240 butir 1 khusus odontogram), P2 (`style` inline untuk variabel CSS `--odo-*` hasil hitung geometri/urutan animasi), P6 (test golden sah untuk refaktor murni) dan P7 (pil radio, pengalih rahang, tombol gigi tetap native) **disetujui** (D-261). Kode mengikuti perilaku eksperimen apa adanya.

### Dikerjakan

- Panel baru menggantikan panel lama di tiga titik masuk: `pages/staff/visits/show.tsx` (meneruskan `odontogram_detail` dan `odontogram_dentition`; tab strip bertema token jalur A `bg-tab-strip`, `rounded-tab-strip`, `shadow-tab`), `pages/patient/visits/show.tsx` (meneruskan ukuran periodontal), `visits-history/patient-visit-odontogram.tsx` (grafik baru hanya-baca + label "Jenis gigi").
- Empat berkas panel lama (`odontogram-chart`, `tooth-button`, `tooth-condition-dialog`, `tooth-condition-fields`) **tidak dihapus** (MT-T12.6-02).
- Berkas E1 tidak diubah. Impor E1 hanya lewat ekspor §5.1 (`tooth-anatomy`, `tooth-art`, `tooth-detail-lines`, `odontogram-arch`, `odontogram-jaw-switch`, `odontogram-pills`, `use-sliding-indicator`, `odontogram-marks`, `periodontal-data`, `periodontal-path`, `dentition`, `odontogram-transition`, `tooth-icons`).
- Route Wayfinder: `OdontogramController.update`, `PeriodontalController.update` (`{visit, tooth}`), `PatientDentitionController.update`, sama dengan pola berkas lain; tidak ada route baru yang perlu dibangkitkan.
- `odontogram-options.ts`: komentar penanda eksperimen dibuang; daftar permukaan memakai `SURFACE_KEYS` (E1) menggantikan `SURFACE_ORDER` salinan; gigi susu memakai `toothInfo().primary` menggantikan `>= 51`; konstanta `NOTE_MAX_LENGTH` (255, D-178) dan fungsi `odontogramTeeth(mode)` ditambah (isi lama dari panel).

### Pemecahan (berkas baru dan fungsinya)

| Berkas | Fungsi |
|---|---|
| `odontogram-panel.tsx` | penyusun: memasang hook + alert, panggung, legenda, daftar entri, aksi, dialog |
| `use-odontogram-draft.ts` | draf entri, simpan PUT set lengkap, pemetaan galat 422, status "tidak ada perubahan" |
| `use-periodontal-autosave.ts` | ukuran periodontal draf + simpan otomatis per gigi (`only: odontogram_detail`) |
| `use-dentition-choice.ts` | jenis gigi: dasar otomatis/manual, simpan per pasien, "Kembali otomatis" |
| `use-tooth-detail-session.ts` | buka/pindah/tutup layar detail, titik asal zoom |
| `use-probing-session.ts` | buka/pindah/tutup panel probing, pemulihan rahang |
| `periodontal-probing-order.ts` | urutan klinis probing tanpa gigi hilang |
| `odontogram-chart-view.tsx`, `odontogram-canvas.tsx`, `odontogram-view-bar.tsx`, `odontogram-dentition-bar.tsx`, `odontogram-request-dialog.tsx` | bagian tampilan panel |
| `periodontal-probing-panel.tsx` + `probing-header`, `probing-footer`, `probing-site-card`, `probing-entry-controls`, `probing-save-state`, `use-probing-entry` | panel probing |
| `periodontal-summary.tsx`, `periodontal-site-rows.ts`, `periodontal-flag-dots.tsx`, `periodontal-exam.ts` | kartu ringkasan periodontal; satu sumber baris situs dan titik penanda |
| `tooth-detail.tsx` + `tooth-detail-stage`, `tooth-detail-workbench`, `tooth-detail-header`, `tooth-detail-views`, `tooth-scale`, `tooth-surface-cells`, `tooth-surface-panel`, `use-tooth-draft`, `tooth-draft-form` | layar detail |
| `tooth-inspector.tsx` + `tooth-inspector-levels`, `tooth-inspector-style`, `tooth-condition-cards`, `tooth-recorded-summary`, `use-tooth-condition-editor`, `animated-height`, `breakable-label` | panel kanan bertingkat |
| `tooth-detail-line-guide.tsx` + `line-guide-items`, `line-guide-sample`, `use-line-highlight` | legenda garis layar detail |
| `tooth-surface-picker.tsx`, `odontogram-legend.tsx`, `odontogram-diff.tsx`, `odontogram-mode-switch.tsx`, `odontogram-entry-list.tsx` | dirapikan/dibawa dari eksperimen |
| `odontogram-style.ts` | `FOCUS_RING`, `PANEL_BORDER`, `PENDING_COLOR`, `enterDelay`, `conditionColorStyle`, `focusToothButton` |

Perubahan bentuk (bukan perilaku): `ToothDetail` menerima `periodontalExam` ({detail, measurements, onOpen}) sebagai data. Di eksperimen panel mengirim elemen `<PeriodontalSummary>` dan `ToothDetail` membaca props elemen itu (`periodontalSummaryProps`); komentar eksperimen sendiri meminta diganti props biasa setelah digabung. Tiga test (`tooth-detail`, `tooth-inspector`, `tooth-detail-line-guide`) hanya mengganti **cara memasang** prop itu; harapan tidak berubah.

### Test (TDD)

Test dibawa dari eksperimen ke nama berdasarkan perilaku. Kasus modul E1 sudah dipindah E1 dan tidak diduplikasi.

| Berkas baru | Asal |
|---|---|
| `odontogram-panel-periodontal.test.tsx` | `odontogram-r4` (bar pil, lapisan, panel probing) + `odontogram-native` (garis gusi tanpa data) |
| `odontogram-panel-dentition.test.tsx` | `odontogram-r5` (bar atas, jenis gigi) |
| `odontogram-panel-tooth-detail.test.tsx` | `odontogram-native` (layar detail) + `odontogram-r4` (detail bertahap) |
| `tooth-detail.test.tsx` | `odontogram-r7b` (angka skala) + `odontogram-r7c` (ruang puncak garis) |
| `tooth-inspector.test.tsx` | `odontogram-r7b` (panel kanan gigi 85) |
| `tooth-detail-line-guide.test.tsx` | `tooth-detail-line-guide.test` eksperimen |
| `pages/staff/visits/show.test.tsx` (baru) | props diteruskan ke panel; tab strip bertema |
| `patient-visit-odontogram.test.tsx` (+2 kasus) | ukuran periodontal hanya-baca; label "Jenis gigi" |

Penanda iterasi (`EXP-ODO-*`, `R4`, `R7b`, `img-NN`) di judul dan komentar dibuang; harapan lain tidak diubah. Perubahan "lama → baru": tidak ada harapan test yang diubah.

**Merah** (`mt-01-red.log`, `mt-01-red-entrypoints.log`): enam berkas test E2 gagal (tiga gagal impor `tooth-detail`, 15 kasus panel gagal); empat kasus titik masuk gagal (props tidak diteruskan, tab strip belum bertema, ukuran periodontal pasien belum ada).
**Hijau** (`mt-01-final-vitest.log`): `npx vitest run resources/js/components/odontogram resources/js/pages/staff/visits resources/js/components/visits-history` → 28 berkas, 122 test lulus. Cakupan lebih luas (+ `change-requests`, `ui/toggle`, `visits`) → 40 berkas, 181 test lulus (`mt-01-green2.log`).

### Bukti

- `npm run types:check` lulus. `npm run build` lulus. `npx vp check resources/js resources/css` lulus (503 berkas, nol peringatan). `git diff --check` lulus.
- `rg` (`mt-01-rg.log`) pada berkas non-test jalur: nol hex, `EXP-`/penanda iterasi, `console.`, `TODO`, `text-white`, `: any`. `style={{` tersisa hanya untuk nilai runtime yang diizinkan D-261 P2 (variabel `--odo-*`, `--odo-i`, lebar/margin gigi hasil hitung, opasitas skala nomor, tinggi `AnimatedHeight`). `<button>` native: nol di luar P7 (tombol skala nomor dan kartu periodontal sudah memakai kit `Button`). `<label>` native tersisa pada kartu radio/checkbox (`tooth-condition-cards`, `tooth-surface-picker` ×2, `probing-entry-controls`): kit tidak punya radio-group dan test eksperimen memeriksa properti `checked` input — pola yang sama dengan P7.
- Tangkapan layar di `storage/logs/orca/m12-e2/shots/`: dokter 390/768/1440 (ringkasan, layar detail gigi 24, panel probing) dan pasien 390/768/1440. Data uji dibuat lewat tinker di DB jalur (kunjungan dengan 6 entri dan ukuran periodontal 4 gigi; consent disetujui). Potret acuan arsip adalah iterasi lebih awal sehingga tidak bisa dibandingkan piksel demi piksel; pembandingan dilakukan atas perilaku eksperimen. Satu selisih nyata ditemukan dan diperbaiki lewat potret: kit `Button` menambahkan `has-[>svg]:px-3` dan `md:h-10` yang menimpa `px-1`/`h-auto` kartu (kata "Kosongkan" terpotong, ringkasan terpotong); kini `has-[>svg]:px-1` dan `md:h-auto` ditambahkan eksplisit. Potret `fullPage` menampilkan bilah samping/atas bergeser (artefak elemen `sticky`), bukan galat.
- F2 penuh tidak dijalankan (sesuai instruksi; orchestrator menjalankannya sebelum merge ke `staging`).

### Test Browser lama yang kini gagal (bahan MT-T12.6-03; tidak diubah)

`php artisan test -c phpunit.lane.xml` pada empat berkas Browser: 35 test, 28 lulus, **7 gagal** (`mt-01-browser-old.log`).

| Test | Penyebab |
|---|---|
| `StaffVisitOdontogramTest` — ODONTO-02/05 (kondisi terakhir jadi titik awal, hover, dialog kondisi, Simpan) | mencari `[data-test="tooth-condition-dialog"] h2` "Gigi 36"; dialog diganti layar detail gigi |
| `StaffVisitOdontogramTest` — ODONTO-06/MED-04 (asisten tanpa delegasi: Ajukan perubahan) | alur membuka dialog kondisi lama (timeout) |
| `StaffVisitOdontogramTest` — ODONTO-06/D-178 (asisten berdelegasi: Simpan) | dialog kondisi lama tidak ada |
| `StaffVisitOdontogramTest` — 08-testing §5A (keyboard: Tab, panah, fokus) | dialog "Gigi 18" lama tidak ada |
| `StaffVisitOdontogramTest` — ODONTO-08/NFR-01 (ukuran 390/768/1440) | mengharapkan tombol gigi 44×44 px; grafik baru berukuran lain (59×234 di 390) |
| `StaffVisitOdontogramTest` — D-220(7)/D-228 (garis warna klinik 4px di tepi bawah tombol gigi) | ukuran tombol gigi sama seperti di atas; penanda kini `tooth-condition-marker` pada grafik baru |
| `PatientVisitsTest` — MED-12 (urutan Tab halaman kunjungan pasien) | urutan fokus kini `Sembunyikan` (tombol legenda baru) lalu `Unduh`; harapan lama hanya `Unduh` |

`StaffVisitShowTest` dan `ToggleSizeTest` lulus. Catatan orchestrator: F1 akan mengubah dua asersi lain di `PatientVisitsTest` (kolom cari D-255) lewat `staging`; di MT-03 lakukan `git merge --no-ff staging` dulu.

### Kebutuhan perubahan dokumen (untuk T12.8)

- `06-code-style.md` §C2 (pengecualian `style` variabel CSS `--odo-*` dan nilai geometri runtime, D-261 P2) dan §C6 (kontrol native odontogram: pil radio, pengalih rahang, tombol gigi, kartu radio/checkbox di layar detail dan panel probing, D-261 P7).
- `design/04-components.md` §12: grafik baru, pil tampilan/lapisan, layar detail gigi (skala nomor, tiga tampak, panel kanan bertingkat, legenda garis), panel probing, legenda "Keterangan" yang bisa disembunyikan, daftar entri tiga kolom, label "Jenis gigi".
- `design/06-screens.md` halaman kunjungan staf: tab strip bertema, tab Odontogram berisi grafik + layar detail; halaman pasien: odontogram hanya-baca dengan data periodontal.
- `design/02-design-tokens.md`: belum ada token judul 28px (judul panel kanan) dan 22px (judul panel probing); kini konstanta bernama `TITLE_CLASS` di `tooth-inspector.tsx` dan `probing-header.tsx`.
- `03-system-design.md`: props `odontogram_detail`/`odontogram_dentition` dikonsumsi UI; `08-testing.md`: daftar test baru dan 7 test Browser yang akan ditulis ulang; `11-glossary.md`: istilah "layar detail gigi", "panel probing", "situs", "pemeriksaan periodontal".

### Usulan dan catatan untuk user

- Ukuran fungsi: komponen JSX besar sisa (mis. `OdontogramPanel`, `InspectorRoot`, `ToothDetail`) masih di atas ±80 baris karena JSX; tiap berkas satu tanggung jawab. Pemecahan lebih lanjut hanya bila diminta.
- Beberapa kelas tata letak berformat arbitrer tetap ada sebagai konstanta bernama (`SHARED_COLUMNS`, `PROBE_CELL_HEIGHT`, `DETAIL_COLUMNS`, `STICKY_BELOW_TOP_BAR`, judul 28px/22px). Usulan: token/kelas di `odontogram.css` (milik E1) bila user ingin nol nilai arbitrer.
- Pengganti `Map.groupBy` dihindari agar jalan di peramban lama; tidak ada penyimpangan lain.

## MT-T12.6-02 — Hapus kode mati (sesi 2)

Branch `refactor/t12-6-02-hapus-kode-mati` (commit `3437ab6`, merge `f7f9779`). `git merge --no-ff staging` di awal sesi: "Already up to date" (staging `799dd20`, memuat pemecahan E1, F1, F2a, D-261, D-262, sudah ada di jalur). Vitest awal (odontogram, staff/visits, visits-history) 128 lulus; `types:check` dan `build` lulus: panel E2 cocok dengan antarmuka E1 yang dipecah, berkas E1 tidak diubah.

- **Bukti nol pemakai non-test:** `rg` impor `odontogram-chart|tooth-button|tooth-condition-dialog|tooth-condition-fields` di `resources`, `app` hanya menemukan berkas itu sendiri; kecocokan lain adalah nama yang berbeda (`data-test="odontogram-chart"` di `odontogram-arch.tsx`, `focusToothButton`, `ArchToothButton`, `clear-tooth-button`).
- **Dihapus (7 berkas):** `odontogram-chart.tsx`, `tooth-button.tsx`, `tooth-condition-dialog.tsx`, `tooth-condition-fields.tsx`, dan test `odontogram-chart.test.tsx` (4 test), `tooth-button.test.tsx` (11), `tooth-condition-dialog.test.tsx` (6). Vitest 128 → 107 (21 test ikut berkas yang dihapus).
- **Ekspor ikut mati?** Diperiksa semua ekspor `odontogram-options.ts` (skrip `rg` per nama): tidak ada yang hanya dipakai berkas yang dihapus. `OdontogramJawRow`, `OdontogramLatestRow` (hanya dipakai dalam berkas), `CONDITION_ABBREVIATIONS` (diekspor untuk test) sudah begitu sebelum penghapusan; tidak diubah. `isValidConditionColor` (admin, milik F2) masih dipakai `odontogram-legend`/`odontogram-marks`. Wilayah E1: tidak ada temuan.
- **Bukti:** `rg` impor tersisa kosong; `types:check`, Vitest 26 berkas/107 test, `build`, `vp check` (527 berkas) lulus.

## MT-T12.6-03 — Token judul, nama test, test Browser ditulis ulang (sesi 2)

Branch `test/t12-6-03-browser-odontogram`.

### 1. Token (butir 1)

Skala teks `app.css` tidak punya padanan 28px/22px (Tailwind: `text-3xl` 30px, `text-2xl` 24px, `text-xl` 20px; mengubahnya mengubah tampilan), jadi urutan (b): token odontogram-spesifik di `resources/css/odontogram.css`, nilai dari eksperimen, dipakai dengan pola E1 `text-(length:--odo-…)`.

| Token baru (`odontogram.css`) | Nilai | Dipakai di | Sebelumnya |
|---|---|---|---|
| `--odo-text-title-lg` | `28px` | `tooth-inspector.tsx` (judul panel kanan) | `text-[28px]` |
| `--odo-text-title-md` | `22px` | `probing-header.tsx` (judul panel probing) | `text-[22px]` |
| `--odo-shared-columns` | `21.25rem minmax(0, 1fr)` | `odontogram-canvas.tsx` | `lg:grid-cols-[21.25rem_minmax(0,1fr)]` |
| `--odo-probe-cell-height` | `clamp(28rem, calc(100svh - 14rem), 36rem)` | `odontogram-canvas.tsx` | `lg:h-[clamp(…)]` |
| `--odo-probe-sheet-max-height` | `calc(100svh - 4.5rem)` | `periodontal-probing-panel.tsx` | `max-h-[calc(…)]` |
| `--odo-sheet-tooth-mm` | `5px` | `periodontal-probing-panel.tsx` (`[--odo-detail-mm:var(--odo-sheet-tooth-mm)]`, `style` dibuang) | konstanta `SHEET_TOOTH_MM_PX` |
| `--odo-detail-columns` | `3.5rem minmax(0, 1fr) minmax(17rem, 20rem)` | `tooth-detail.tsx` | `lg:grid-cols-[3.5rem_…]` |
| `--odo-detail-sticky-top` | `4.75rem` | `tooth-detail-header.tsx` | `lg:top-[4.75rem]` |
| `--odo-legend-columns` | `repeat(auto-fill, minmax(15rem, 1fr))` | `odontogram-legend.tsx` | `grid-cols-[repeat(…)]` |
| `--odo-measured-sample-shadow` | `inset 0 -2px 0 var(--info-solid)` | `odontogram-legend.tsx` | `shadow-[inset_0_-2px_0_…]` |

Tambahan: `probing-site-card.tsx` `shadow-[inset_0_0_0_1px_var(--primary)]` → `inset-ring-1 inset-ring-primary` (hasil sama). Komentar `P2`/`P7` di 4 berkas dirujuk ke D-261. Sisa yang tidak bisa jadi token: `@min-[17.5rem]/inspector:grid-cols-3` di `tooth-inspector-style.ts` (container query tidak menerima variabel; sudah konstanta bernama `INSPECTOR_CARD_GRID`); proporsi tanpa ukuran (`grid-cols-[1fr_2fr]`, `[auto_minmax(0,1fr)]`) dibiarkan.

TDD: `odontogram-panel-tokens.test.tsx` (baru, 27 kasus: nilai token, tanpa `[…px/rem/svh]` di kelas, tanpa konstanta `'Npx'`, judul memakai token). Merah: 18 gagal (`mt03-red-tokens.log`). Hijau: 134 test lulus (`mt03-tokens-green2.log`; run pertama 15 timeout 5 dtk karena beban mesin ±20, lulus saat diulang). **Bukti tampilan tidak berubah:** potret dokter (ringkasan, detail gigi 24, probing) dan pasien di 390/768/1440 sebelum vs sesudah **identik piksel demi piksel** (12 berkas, `shots-sebelum` vs `shots-sesudah-token`, skrip `scripts/diff.mjs`).

### 2. Nama test (butir 2)

`rg -l "odontogram-(native|r[0-9])" resources/js` kosong; tidak ada berkas bernama `native/r4/r5/r7b/r7c` dan tidak ada penanda iterasi (`R4`, `EXP-`, `img-NN`) di judul/komentar test E2 (sudah dari sesi 1). Tidak ada perubahan.

### 3. Test Browser ditulis ulang (butir 3, D-254 a)

Awal sesi: 35 test, 28 lulus, 7 gagal (sama dengan sesi 1; `mt03-browser-awal.log`). Akhir: **35/35 lulus** (`mt03-browser-final.log`). `StaffVisitShowTest` dan `ToggleSizeTest` lulus dan tidak diubah. Perubahan F1 di `PatientVisitsTest` (kolom cari D-255) dipertahankan.

Pola baru semua test alur (`applyToothCondition`): klik gigi → `[data-test="tooth-detail"] h3` "Gigi n" → `@condition-group-<kunci>` → kartu kondisi → `@surface-<kunci>` (+ `#tooth-note`) → `@apply-tooth-condition-button` ("Terapkan", draf) → `@tooth-detail-back` → `@tooth-detail` hilang. Sumber: `exp-odo/LAPORAN.md` R1 §2 (alur layar detail, "Kosongkan"), R2 temuan 4 (panel bertingkat), R4 §2.7 (cakupan bawaan Sehat/Hilang = seluruh gigi), D-252, `odontogram-panel-tooth-detail.test.tsx` (Vitest, alur yang sama).

| Test (`StaffVisitOdontogramTest`) | Lama | Baru | Sumber harapan baru |
|---|---|---|---|
| ODONTO-02..05 dokter simpan | klik gigi → dialog "Gigi 36" → label Karies + Oklusal/Insisal → Terapkan | layar detail: Patologi → Karies → kotak Oklusal/Insisal + catatan → Terapkan → kembali; harapan lain (titik awal, hover tanpa menggeser gigi, toast, entri tersimpan `[36 occlusal caries 'Lubang kecil'], [46 null mobile]`) **tidak berubah** | R1–R4, D-252, D-180 b/c |
| ODONTO-06/MED-04 asisten tanpa delegasi | klik gigi 46 → `remove-tooth-entry-whole` → Terapkan; gigi 11 Sehat/normal + "Seluruh gigi" via dialog | kartu "Kosongkan" (`reset-tooth-card`) → kembali; gigi 11: kartu langsung "SOU Sehat/normal" (cakupan bawaan seluruh gigi) → Terapkan → kembali; payload permintaan `[11, null, healthy, null]` tidak berubah | R1 §2 "Reset", R2 temuan 4, R4 §2.7 |
| ODONTO-06/D-178 asisten berdelegasi | dialog: TMB Tambalan + Bukal/Labial | Restorasi → TMB Tambalan → kotak Bukal/Labial → Terapkan; entri tersimpan `[16 buccal filling], [46 null mobile]` tidak berubah | R1–R4, D-178 |
| 08-testing §5A keyboard | Enter di gigi 18 → dialog "Gigi 18", tunggu `getAnimations()==0`, Esc pada dialog | Enter → layar detail "Gigi 18", tunggu fokus berada di dalam `tooth-detail`, Esc → detail hilang, **fokus kembali ke `tooth-18`, cincin fokus `DESIGN_FOCUS_RING` tidak berubah**; Tab/panah tidak berubah | D-114, D-180 a/b, LAPORAN R3 "fokus kembali ke gigi asal" |
| ODONTO-08/NFR-01 ukuran | tombol gigi tepat 44×44 (ponsel) / 40×40 | ponsel lebar dan tinggi ≥ 44; 768/1440 tinggi ≥ 40 dan lebar ≥ 24; halaman tanpa scroll, bingkai bergulir hanya di 390, "Simpan" tidak berubah. Terukur gigi 36: 59×234, 36×152, 38×157 | D-252; LAPORAN R3 butir 1 dan R3c butir 5 (tombol selebar gigi); design/07 §5 (44×44 ponsel); WCAG 2.2 2.5.8 (24px); **keputusan orchestrator** atas pertanyaan worker (menggantikan "minimal 40×40" design/04 §12/D-180 untuk lebar) |
| D-220(7)/D-228 garis warna | garis 4px di tepi bawah tombol, ukuran 44/40 tetap | satu penanda (`tooth-condition-marker`) di tombol gigi 46: terlihat, di dalam kotak tombol, `aria-hidden=true`, warna `rgb(217, 119, 6)`, 1 penanda di grafik, 1 swatch legenda, tanpa scroll 390/768/1440, fokus + aria-label tetap. **Angka "4px, tepi bawah" dan ukuran 44/40 dihapus**; ukuran titik tidak dikunci (6px hanya dari kode) | D-228 (arti), D-252 (bentuk diganti titik di chip), **keputusan orchestrator** |

`PatientVisitsTest` MED-12: daftar tombol `main [data-slot="button"]` lama `['Unduh']` → baru `['Sembunyikan', 'Unduh']` (urutan halaman). Maksud test (tanpa tombol/form permintaan data) tidak berubah; "Sembunyikan" = melipat legenda "Keterangan". Sumber: LAPORAN R6 temuan 6 (legenda bisa dilipat), D-252, catatan E2 sesi 1.

Tidak ada test dihapus, tidak ada assertion yang dilonggarkan selain dua yang disebut (lebar tombol gigi dan penanda warna, keduanya atas keputusan orchestrator). Kode tidak menyimpang dari perilaku yang disetujui sehingga tidak ada kode yang diperbaiki.

### Kebutuhan perubahan dokumen (untuk T12.8; menambah daftar sesi 1)

- `design/04-components.md` §12: ODONTO-08/D-180 → "ponsel tombol gigi ≥ 44×44; tablet/desktop tinggi ≥ 40 dan lebar mengikuti gigi dengan minimum 24 (WCAG 2.5.8)" (keputusan orchestrator); penanda warna kondisi = titik 6px di chip singkatan (menggantikan garis 4px D-220(7)/D-228); alur layar detail (kelompok → kondisi → permukaan → Terapkan → Kembali), tombol "Kosongkan", "Sembunyikan" legenda; hapus "tooth-button", "tooth-condition-dialog" dan teks dialog.
- `design/06-screens.md`: `staff/visits/show` alur layar detail dan panel probing, label "Jenis gigi"; `patient/visits/show` kontrol halaman = "Sembunyikan" + "Unduh".
- `design/02-design-tokens.md`: token odontogram `--odo-text-title-lg` (28px), `--odo-text-title-md` (22px) dan tata letak `--odo-*-columns` dll. (tabel di atas) hidup di `odontogram.css`, bukan skala teks umum.
- `06-code-style.md` §C2/§C6: D-261 (sama dengan sesi 1); pola `text-(length:--odo-…)` dan `grid-cols-(--odo-…)`.
- `08-testing.md`: daftar test baru/berubah (tabel di atas), `odontogram-panel-tokens.test.tsx`, test golden E1; `03-system-design.md`: props `odontogram_detail`/`odontogram_dentition`; `11-glossary.md`: layar detail gigi, panel probing, situs, pemeriksaan periodontal.

### Usulan

- Container query `@min-[17.5rem]/inspector` belum bisa jadi token (CSS tidak menerima variabel di query); bila diinginkan nol nilai arbitrer, perlu `@theme --container-…` (bukan awalan `--odo-`) — butuh keputusan.
- Test timeout 5 dtk Vitest muncul saat beban mesin ±20 (jalur lain jalan bersamaan); bukan masalah kode.

### Hasil F2 dan potret akhir (akhir sesi 2)

Log di `storage/logs/orca/m12-e2/f2-*.log`; Pest dan Concurrency di dalam kunci giliran `/tmp/toothfairy-f2.lock` (dilepas).

- `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse --memory-limit=1G` 0 galat; `npm run types:check` lulus; `npm run test` (Vitest) 186 berkas / 1.322 test lulus.
- `npm run check`: 0 galat, **2 peringatan lama di `whatsapp-service/src/server.ts`** (bukan berkas jalur ini; exit 1 karena `denyWarnings`; sama dengan catatan eksperimen).
- Pest paralel `phpunit.lane.xml` (`Unit,Feature,Browser`): 5.796 test, 5.744 lulus, **52 gagal, semuanya `Timeout 5000ms exceeded` di test Browser** (23 berkas) saat beban mesin ±20–80 karena jalur lain berjalan bersamaan; tidak ada galat asersi. Ke-23 berkas itu diulang serial: **283/283 lulus** (`f2-rerun-serial.log`). Flaky paralel lulus serial dicatat, tidak ada yang diubah. Empat berkas Browser odontogram: 35/35 lulus serial.
- Concurrency (`phpunit.xml` asli): 7/7 lulus.
- Potret akhir `storage/logs/orca/m12-e2/shots-akhir/`: dokter 390/768/1440 (ringkasan, detail gigi 24, probing), pasien (kunjungan, riwayat); halaman tanpa scroll horizontal di semua lebar. Dibandingkan piksel dengan potret sebelum MT-02/03: **identik** (12 berkas). Dibanding potret acuan eksperimen (`r6/detail-1440x900-sesudah.png`, iterasi lebih awal): tata letak, panel bertingkat, legenda garis, kartu periodontal sama; selisih nyata: data uji berbeda (gigi 24 vs 14), warna enamel gigi E1 lebih putih, dan label "Sehat/normal" kini membungkus (di eksperimen meluap keluar kartu).
