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
