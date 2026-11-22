# Catatan jalur E1 — M12 (T12.5: gambar, geometri, grafik odontogram)

Diisi **hanya** oleh worker jalur E1, satu bagian per microtask. Kebutuhan perubahan dokumen bersama dituangkan di T12.8.

**Cara membaca rujukan.** `exp/<berkas>:<baris>` = `resources/js/components/odontogram/<berkas>` di worktree eksperimen `/Users/rezky/orca/workspaces/toothfairy/experimental-odontogram` (branch `experimental/odontogram-interaktif`, commit `893e658`). `exp-css` = `resources/css/app.css` di worktree itu. `a-css` = `resources/css/odontogram.css` di worktree jalur A (`feature-m12a` `c4fc45b`, **belum** di `staging`). `stg/<path>` = `staging` `7c6e8ef`. Perintah `rg`/`grep` dijalankan dari `resources/js` eksperimen kecuali disebut lain.

---

## MT-T12.5-01 — Desain pemecahan odontogram dan antarmuka dibekukan

**Apa yang dikerjakan:** membaca seluruh berkas odontogram eksperimen, CSS odontogram (eksperimen dan hasil jalur A), dua laporan arsip, backend di `staging`, lalu menyusun rencana di bawah. **Tidak ada kode, test, atau dokumen lain yang diubah.** Tidak ada test yang dijalankan (microtask desain).

**Bukti baca:** `SOUL.md`, `AGENTS.md`, `CLAUDE.md`, `DESIGN.md`; `project_doc/microtask/m12-fase-3.md` (seluruh); `06-code-style.md` §A1–A5, §C1–C6, §F3–F5; `10-decision-log.md` ringkasan status + D-210, D-215, D-228, D-240, D-252..D-260; `11-glossary.md` §6; `design/06-screens.md` baris `patient/visits/show` dan `staff/visits/show`; `handoff/arsip-eksperimen/exp-odo/LAPORAN.md` (R1–R7d) dan `exp-odo-legenda/LAPORAN.md` (EXP-ODO-07, R7b, R7c); 43 berkas `exp/*` (semua, termasuk test); `exp-css`; `a-css` + `jalur/m12-a-catatan.md`; `stg/app/Http/Resources/{OdontogramDetailResource,OdontogramDentitionResource}.php`, `stg/app/Support/PeriodontalMeasurements.php`, `stg/app/Support/DentitionSuggestion.php`, `stg/app/Http/Controllers/Staff/VisitController.php`, `stg/app/Http/Controllers/Patient/VisitHistoryController.php`, `stg/routes/staff.php`, enum `PeriodontalSite`, `Dentition`, `AdditionalToothSurface`.

### 1. Peta ketergantungan

#### 1.1 Siapa mengimpor siapa (berkas non-test)

Perintah: `perl` atas setiap `exp/*.ts(x)` non-test mencari `import … from '@/components/odontogram/…'`. Kolom "Pemilik" dari tabel "Kepemilikan berkas" `m12-fase-3.md` baris E1/E2.

| Berkas (baris) | Pemilik | Mengimpor dari folder odontogram | Diimpor oleh |
|---|---|---|---|
| `tooth-anatomy.ts` (1.576) | E1 | `periodontal-path` | `arch-gum-lines`, `odontogram-arch`, `tooth-art`, `periodontal-data`, `odontogram-marks` (tipe), `tooth-detail-scale`, **E2:** `tooth-detail`, `tooth-inspector` (tipe), `tooth-surface-picker`, `tooth-detail-line-guide`, `periodontal-probing-panel`, `odontogram-panel`, `odontogram-diff` |
| `tooth-art.tsx` (585) | E1 | `morph-path`, `periodontal-path`, `tooth-anatomy`, `tooth-detail-scale` | `odontogram-arch`, `odontogram-marks` (tipe), **E2:** `tooth-detail`, `periodontal-probing-panel`, `odontogram-diff` |
| `odontogram-arch.tsx` (1.099) | E1 | `arch-gum-lines`, `odontogram-marks`, `periodontal-data`, `periodontal-path` (tipe), `tooth-anatomy`, `tooth-art`, **E2:** `odontogram-options` | **E2:** `odontogram-panel`, `visits-history/patient-visit-odontogram` |
| `arch-gum-lines.tsx` (426) | E1 | `morph-path`, `periodontal-path`, `tooth-anatomy` | `odontogram-arch` |
| `odontogram-pills.tsx` (213) | E1 | — | **E2:** `odontogram-panel` (`PillRadioGroup`), `odontogram-mode-switch` (`useSlidingIndicator`) |
| `periodontal-data.ts` (226) | E1 | `periodontal-path` (tipe), `tooth-anatomy`, **E2:** `odontogram-options` (tipe) | `odontogram-arch`, **E2:** `odontogram-panel`, `periodontal-probing-panel`, `periodontal-summary`, `tooth-detail`, `patient-visit-odontogram`; **halaman:** `pages/staff/visits/show.tsx`, `pages/patient/visits/show.tsx` |
| `periodontal-path.ts` (142) | E1 | — | `tooth-anatomy`, `tooth-art`, `arch-gum-lines`, `periodontal-data`, `odontogram-arch`, **E2:** `tooth-detail` (tipe) |
| `dentition.ts` (68) | E1 | **E2:** `odontogram-options` (tipe) | **E2:** `odontogram-panel`; **halaman:** `pages/staff/visits/show.tsx` |
| `odontogram-marks.ts` (168) | E1 | `tooth-anatomy` (tipe), `tooth-art` (tipe), **E2:** `odontogram-options`; luar folder: `@/components/admin/tooth-condition-color` (F2) | `odontogram-arch`, **E2:** `odontogram-panel`, `tooth-detail`, `tooth-inspector`, `odontogram-diff` |
| `odontogram-transition.ts` (52) | E1 | — | **E2:** `odontogram-panel` |
| `morph-path.tsx` (78) | E1 | — | `tooth-art`, `arch-gum-lines` |
| `tooth-icons.tsx` (66) | E1 | — | **E2:** `tooth-inspector` |
| `tooth-detail-scale.tsx` (140) | E1 | `tooth-anatomy` | `tooth-art` |
| `odontogram-options.ts` (319) | E2 | — | E1: `odontogram-arch`, `odontogram-marks`, `periodontal-data`, `dentition`; E2: hampir semua; luar folder: `visits/staff-visit.ts` (A), `change-requests/change-request-options.ts` (F2), `visits-history/patient-visit-odontogram.tsx` |
| `odontogram-panel.tsx` (815) | E2 | `dentition`, `odontogram-actions`, `odontogram-alerts`, `odontogram-arch`, `odontogram-entry-list`, `odontogram-legend`, `odontogram-mode-switch`, `odontogram-options`, `odontogram-pills`, `odontogram-transition`, `periodontal-data`, `periodontal-probing-panel`, `periodontal-summary`, `odontogram-marks`, `tooth-anatomy`, `tooth-detail`; luar: `visits/request-change-dialog` | `pages/staff/visits/show.tsx` |
| `tooth-detail.tsx` (600) | E2 | `odontogram-marks`, `odontogram-options`, `tooth-anatomy`, `tooth-art`, `tooth-detail-line-guide`, `tooth-inspector`, `periodontal-data`, `periodontal-path` (tipe), `tooth-surface-picker` | `odontogram-panel` |
| `tooth-inspector.tsx` (789) | E2 | `odontogram-marks`, `odontogram-options`, `tooth-anatomy` (tipe), `tooth-icons` | `tooth-detail` |
| `periodontal-probing-panel.tsx` (524) | E2 | `periodontal-data`, `tooth-anatomy`, `tooth-art` | `odontogram-panel` |
| `tooth-detail-line-guide.tsx` (358) | E2 | `periodontal-summary`, `tooth-anatomy` | `tooth-detail` |
| `periodontal-summary.tsx` (160) | E2 | `periodontal-data` | `odontogram-panel`, `tooth-detail-line-guide` |
| `tooth-surface-picker.tsx` (153) | E2 | `odontogram-options`, `tooth-anatomy` | `tooth-detail` |
| `odontogram-diff.tsx` (122) | E2 | `odontogram-marks`, `odontogram-options`, `tooth-anatomy`, `tooth-art` | `change-requests/change-request-comparison.tsx` (F2) |
| `odontogram-mode-switch.tsx` (69) | E2 | `odontogram-options`, `odontogram-pills` | `odontogram-panel`, `patient-visit-odontogram`, `ui/toggle.test.tsx` (A) |
| `odontogram-legend.tsx` (160), `-entry-list` (82), `-actions` (69), `-alerts` (53) | E2 | `odontogram-options` | `odontogram-panel`, `patient-visit-odontogram` |
| 4 berkas mati `odontogram-chart`, `tooth-button`, `tooth-condition-dialog`, `tooth-condition-fields` | E2 (hapus, D-254 d) | `odontogram-options`, satu sama lain | hanya test-nya |

Kesimpulan arah: **E2 bergantung pada E1** (gambar, geometri, data periodontal) dan **E1 bergantung pada satu berkas E2**: `odontogram-options.ts` (tipe entri/kondisi, `sortEntries`, `odontogramLayout`, label aria). Tidak ada siklus impor.

#### 1.2 Konsumen di luar folder odontogram

Perintah: `rg -n "components/odontogram/" resources/js --glob '!resources/js/components/odontogram/**'`.

| Berkas | Mengimpor | Pemilik berkas konsumen |
|---|---|---|
| `pages/staff/visits/show.tsx:16-19` | `StaffOdontogram` (options), `OdontogramDentition` (dentition), `OdontogramDetail` (periodontal-data), `OdontogramPanel` | E2 (bagian odontogram); **tab strip ikut berubah di diff eksperimen** (lihat §7 R5) |
| `pages/patient/visits/show.tsx:13` | `OdontogramDetail` (periodontal-data) | **F1** (`pages/patient/{visits,…}/**`) — lihat §7 R4 |
| `components/visits-history/patient-visit-odontogram.tsx:3-13` | `OdontogramArch`, `OdontogramEntryList`, `OdontogramLegend`, `OdontogramModeSwitch`, `initialOdontogramMode`, tipe options, `periodontalChart`, `PeriodontalMeasurement` | E2 |
| `components/visits/staff-visit.ts:1` | `OdontogramPayloadEntry` | A (sudah ada di `staging`) |
| `components/change-requests/change-request-options.ts:1`, `change-request-comparison.tsx:3` | `OdontogramDiffEntry`, `OdontogramDiff` | F2 (sudah ada di `staging`) |
| `components/ui/toggle.test.tsx:4` | `OdontogramModeSwitch` | A (sudah ada di `staging`) |

`resources/js/types/**` **tidak** memuat tipe odontogram (`rg -ln "odontogram|periodontal" resources/js/types` kosong). Tipe props `odontogram_detail`/`odontogram_dentition` didefinisikan di `exp/periodontal-data.ts:49-57` dan `exp/dentition.ts:4-11` (milik E1) — sesuai `06-code-style.md` §C1 (tipe dipakai banyak halaman boleh di berkas domain; bila diminta dipindah ke `types/`, itu perubahan antarmuka → tanya).

#### 1.3 Berkas yang pemiliknya tidak jelas (usulan)

| Berkas | Masalah | Usulan |
|---|---|---|
| `odontogram-fixture.ts` (82, sudah di `staging`) | tidak ada di daftar E1 maupun E2; dipakai test kedua jalur | **E2** (berisi data options/panel); E1 hanya memakai, tidak mengubah |
| `odontogram-native.test.tsx`, `odontogram-r4/-r5/-r7b/-r7c.test.tsx` | MT-T12.6-03 memberi penggantian nama ke E2, tetapi sebagian kasus menguji modul E1 (`ArchGumLines` `exp/odontogram-native.test.tsx:327-380`; `toothGeometry`/`hiddenRoot` `-r7c.test.tsx:50-76`; `detailScaleLevels`/`DETAIL_SCALE_STEP_MM` `-r7b`; `toothFlags`/`clinicalToothOrder` `-r4`; `resolveDentition` `-r5`) | E1 membuat **berkas test baru** untuk modulnya; kasus E1 dipindah ke sana **tanpa mengubah harapan**; E2 menamai ulang sisanya. Perlu persetujuan (§7 P3) |
| Berkas baru hasil pemecahan (§2) | belum ada di tabel kepemilikan | **E1** untuk semua berkas baru yang dibuat dari berkas E1 |
| `tooth-icons.tsx`, `odontogram-pills.tsx`, `dentition.ts`, `odontogram-transition.ts` | milik E1 tetapi pemakainya hanya E2 | tetap E1 (tabel kepemilikan); antarmukanya dibekukan di §5 |
| `resources/css/odontogram.css` | milik A sampai A merge, lalu E1 | E1 mengubahnya hanya setelah A di `staging`; kelas yang hanya dipakai E2 tetap diubah E1 atas permintaan E2 lewat orchestrator |

### 2. Rencana pemecahan E1

Prinsip: nama berkas mengikuti pola folder (`tooth-*`, `arch-*`, `periodontal-*`, `odontogram-*`, kebab-case); **data** (tabel ukuran, bentuk titik) dipisah dari **fungsi**; tanpa barrel/re-ekspor, tanpa lapisan baru; fungsi ≤ ±80 baris (target ≤ 40); komponen ≤ ±80 baris; ternary bersarang diganti `Record`/`switch`/guard. Hook domain diletakkan di berkas `use-*.ts` di dalam `components/odontogram/` karena `resources/js/hooks/` di luar milik E1 (pola nama sama dengan `hooks/use-polling.ts`).

#### 2.1 `tooth-anatomy.ts` (1.576 baris) → 7 berkas

| Berkas baru | Isi (asal) | Jenis |
|---|---|---|
| `tooth-dimensions.ts` | tipe `Kind`, `Root`, `Spec` (`exp/tooth-anatomy.ts:31-70`); `single()` (72); tabel `PERMANENT` (75-247), `PRIMARY` (249-363); `PAD`, `FRAME` (365-370); `NAMES`, `PRIMARY_NAMES` (570-586); `toothSpec(info)` (dari `spec`, 609-612) | **data** + 1 fungsi 3 baris; tabel >80 baris boleh (data, bukan fungsi) |
| `tooth-anatomy.ts` (tetap) | `SURFACE_KEYS` (baru, lihat §4 D3) + `SurfaceKey`, `ToothView`, `ToothInfo`, `toothInfo` (588-607), `toothWidthMm` (614-617), `toothNeckMm` (566-568), `toothFrameMm` (552-564), tipe `ToothGeometry` (890-930, tanpa medan mati §4), `toothGeometry` + cache (932-973) | fungsi kecil; titik masuk publik |
| `tooth-path.ts` | `PointMap` (ganti nama `type Map` 623, yang menutupi `Map` global), `pathBuilder` (628-656), `ellipse` (658-663), `closedShape` (665-682), `line` (684-689), `crescentLeft` (691-709), `mirrorShape` (711-714), tipe `CurveSegment` (ganti `Seg` 717; nama `Seg` juga dipakai `periodontal-path.ts:7` dengan bentuk lain) | fungsi kecil bersama untuk profil + oklusal |
| `tooth-crown-edge.ts` | `crownEdge` (719-888, 170 baris) dipecah: `incisorEdge(a, b, round)`, `canineEdge(a, b)`, `premolarEdge(a, b, tip)`, `molarEdge(a, b, count, lingual)` (perulangan cusp 849-874), `crownEdge(kind, cusps, a, b, lingual)` = pemilih ≤ 20 baris | titik kontrol tetap → konstanta per jenis; fungsi hanya untuk bentuk berparameter |
| `tooth-profile.ts` | `profileGeometry` (975-1258, 284 baris) dipecah: `profileCrown` (1000-1015), `profileRoots` (1017-1041), `profileCanals` (1044-1059), `profileDetails` (1061-1111: singulum/fosa lingual anterior, alur molar, lobus labial), `profileRegions` (1113-1175), `profileDetailLines` (1192-1215: `reach`, `lineFrame`, garis gusi + skala), `profileShading` (1217-1257: `cervical`, `apex`, `fade`, `hiddenRoot`, `highlight`, `crownCenter`), `profileGeometry` = penyusun ≤ 40 baris | fungsi |
| `tooth-occlusal.ts` | `OCCLUSAL_OUTLINES` = data `occlusalOutline` (1264-1390) bertipe `Record<OutlineName, {start, segs}>`; `outlineName(kind, jaw)` (pengganti ternary bersarang 1391-1398); data `OCCLUSAL_ANATOMY` per jenis (alur, cusp, ridge — rantai `if/else` 1441-1495 menjadi data titik); `occlusalRegions` (1519-1559); `occlusalGeometry` = penyusun ≤ 40 baris | data + fungsi |
| `tooth-detail-lines.ts` | `DetailLineFrame` (372-380), `flipFor` (382-389), `detailGumPath` (391-421), `detailBonePath` (429-461), `detailDepthLabelPoints` (471-487), `DETAIL_SCALE_STEP_MM` (494), `detailLineOvershootMm` (501-519), `DETAIL_LINE_LEAD` (522), `DETAIL_SCALE_COUNT` (525), `detailScaleLevels` (532-546); konstanta baru untuk `yC + 8` dan `yC - 14` (diulang 5×: 398-399, 436-437, 478, 514, 535) | fungsi garis layar detail |

Dipakai bersama: `tooth-path.ts` (profil + oklusal), `periodontal-path.ts` (`smoothPath`, `mapPath`, `pathD`, `bandD` untuk garis detail dan garis grafik). Dihapus: `BONE_REFERENCE_MM`, `occlusalWord`, medan `gum`, `lines.bone` (§4).

#### 2.2 `tooth-art.tsx` (585 baris; `ToothArt` 72-585 ≈ 513 baris) → 4 berkas

| Berkas | Isi (asal `exp/tooth-art.tsx`) |
|---|---|
| `tooth-art.tsx` | tipe `ToothMark`, `ToothPresence` (22-32), `ToothArtProps`, `ToothArt` penyusun ≤ 80 baris: `<svg>` + `ToothArtDefs` + `ToothBody` + `ToothOutline` + `ToothArtLines` + daerah klik permukaan (571-583) |
| `tooth-art-defs.tsx` | `ToothArtDefs` (194-304: gradien enamel/sisi/akar/servikal/apeks, mask pudar, gradien cusp/fosa, filter `soft`/`feather`, clipPath mahkota/akar), dipecah `EnamelGradients`, `RootGradients`, `FadeMask`, `ToothFilters` |
| `tooth-art-body.tsx` | `ToothBody` (325-440: akar belakang/depan, apeks, warna akar, kanal, mahkota, detail, cusp, warna mahkota, kilau) dipecah `ToothRoots`, `ToothCanals`, `ToothCrown`; `ToothOutline` (446-485); `markOpacity` (53-59) |
| `tooth-art-lines.tsx` | `detailLinesFor(geometry, view, periodontal, depthLabels)` = fungsi murni dari 143-182 (garis merah/biru/area + titik angka); `ToothArtLines` (306-323 skala, 497-570 garis + daerah sorot + angka + `ToothDetailScaleLabels`) |

Dihapus: `trimmedRootMm`, `trimFade`, prop `rootKeepMm` (35-50, 102-107, 136-141), cabang `gum && !detail` (487-495) — bukti di §4.

#### 2.3 `odontogram-arch.tsx` (1.099 baris) → 8 berkas

| Berkas | Isi (asal `exp/odontogram-arch.tsx` kecuali disebut) |
|---|---|
| `arch-layout.ts` | **satu berkas konstanta bernama** grafik + penjelasan sumber: `ROW_GAP_MM` (50), `ROW_FIXED_PX` (51), `MIN_MM` (56), `MAX_MM` (57), `FILL` (59), `FILL_FOCUS` (61), `MOBILE_MM` (63), `MOBILE_GAP_MM` (64), `INNER_PAD_PX` (65), `FLAG_LEGEND_PX` (67), `FLAG_ROWS_PX` (86) dan literal §3.3; dari `exp/arch-gum-lines.tsx`: `archColumnMm` (25), `ARCH_MIDLINE_PAD_MM` (28), `ARCH_STACK_GAP_MM` (31), `archRowWidthMm` (34-39), `columns` (44-62); fungsi `rowQuadrants`, `isPrimaryRow` (88-92), `archUnits` (95-118), `archScale` (197-248, dipecah `archSizingRows` + `archGaps`), `archRows(mode, jaw, focusTooth, focusSide)` (dari 712-730) |
| `use-arch-space.ts` | `useArchSpace` (124-190) |
| `use-arch-flip.ts` | efek FLIP buka/tutup panel probing (773-857, 85 baris) → `useArchFlip(inner, archRef, focused, contentKey)` |
| `use-arch-roving-focus.ts` | `active`/`current` (735-740), `buttons` (741), `focus` (862-867), `move` (869-891) → `useArchRovingFocus(rowTeeth, heroTooth)` |
| `arch-tooth.tsx` | `ArchTooth` (381-556) dipecah: `ArchToothArt` (dua `ToothArt` 452-475), `ArchToothNumber` (439-450), `ArchTooth` ≤ 80 baris |
| `arch-tooth-chip.tsx` | `AbbreviationChip` (254-323) **tanpa** cabang `compact` (274-296, mati) |
| `arch-flags.tsx` | `FLAG_ROWS` (75-84), `FlagDots` (329-379), `FlagLegend` (559-580) + satu daftar item legenda yang dipakai ulang oleh judul baris ponsel (markup kembar 942-963) |
| `arch-row-caption.tsx` | `RowCaption` (583-603) + judul baris ponsel (927-966) dalam satu komponen dua varian; teks "Permanen"/"Susu" dari `ODONTOGRAM_MODES` (`exp/odontogram-options.ts:60-64`) |
| `odontogram-jaw-switch.tsx` | `JAWS` + `JawSwitch` (605-662); nama mengikuti `odontogram-mode-switch.tsx` |
| `odontogram-arch.tsx` (tetap) | tipe `ArchJaw`, `ArchLayer` (69-72), `OdontogramArch` penyusun ≤ 80 baris + `ArchRow` (968-1093) |

Juga: alias `const columnMm = archColumnMm` (44) dihapus; `window.innerWidth < 768` (159) memakai patokan ponsel yang sudah ada `hooks/use-is-phone.ts:4` (`(max-width: 767px)`); `toothMarks(...)` dipanggil ulang per gigi untuk `absent` (1003-1015) → dihitung sekali per baris.

#### 2.4 `arch-gum-lines.tsx` (426 baris) → 2 berkas

| Berkas | Isi (asal `exp/arch-gum-lines.tsx`) |
|---|---|
| `arch-gum-paths.ts` | fungsi murni: `scallopMm` (68-81, ternary bersarang 74-78 → tabel per jenis), `anchors` (94-111), `isEdge`, `flatIndices` (113-121), `recessions` (124-130), `APEX_MARGIN` (133), `siteOf` (135-136, ternary bersarang → `Record`), `withRowEnds` (139-145), `gumLine` (151-183), `hasData` (185-186), `toothBoneLine` (194-220), `slicePath` (223-227), `measuredTeeth` (dari 286-302), `amplitudeScale` (274) + konstanta bernama §3.4 |
| `arch-gum-lines.tsx` | `ArchGumLines` (236-425) dipecah: `GumLineSet` (= `lines()` 304-348) dan `ArchGumLines` ≤ 80 baris (svg, defs, lapis fokus) |

`archColumnMm`, `ARCH_*`, `archRowWidthMm`, `columns` pindah ke `arch-layout.ts` (§2.3). `r1` (41) memakai satu fungsi bersama (§4 D2).

#### 2.5 Berkas E1 lain

| Berkas | Rencana |
|---|---|
| `odontogram-pills.tsx` (213) | `useSlidingIndicator` (41-120) → `use-sliding-indicator.ts` (dipakai juga `odontogram-mode-switch` E2); `PILL_ITEM`, `PILL_ACTIVE_TEXT`, `PillIndicator` tidak diekspor lagi (tanpa pemakai luar, §4); `PillRadioGroup` ≤ 80 baris |
| `periodontal-data.ts` (226) | tetap; komentar usang dibetulkan (§4); `SIDE_SITES` + `PeriodontalSiteValue` boleh diturunkan dari satu daftar |
| `periodontal-path.ts` (142) | tetap; tambah ekspor `roundTenth` (pengganti tiga `r1`) |
| `dentition.ts` (68) | ternary bersarang 44-49 → guard; `isPrimary = tooth >= 51` (15) → `toothInfo(tooth).primary` |
| `odontogram-marks.ts` (168) | `SURFACES` (33-44) → `SURFACE_KEYS`; kode kondisi `'missing'`, `'extracted'`, `'root_remnant'`, `'root_canal_treatment'` (66, 72, 78) → konstanta bernama satu tempat; `CONDITION_GROUPS`, `conditionCode` tidak diekspor |
| `odontogram-transition.ts` (52) | tempat tunggal `prefersReducedMotion` dan konstanta gerak JS (`MORPH_MS` 560, durasi FLIP/indikator 420, kurva) — keputusan D-240 dulu (§7 P1) |
| `morph-path.tsx` (78) | memakai `prefersReducedMotion` + konstanta dari `odontogram-transition.ts` (duplikat 13-19) |
| `tooth-icons.tsx` (66) | `style={{fill, fillOpacity}}` (44-48) → pola D-228 `--condition-color` + kelas |
| `tooth-detail-scale.tsx` (140) | `measure` (50-95) → fungsi `hiddenLevels(...)` tanpa ternary bersarang (76-92); nama tetap (bukan duplikat, §4 D1) |

### 3. Pemetaan hardcode → token / konstanta

Nilai **tidak** ditentukan baru; semua dari kode eksperimen. Token warna ditaruh di `:root` `odontogram.css` (pola A: satu blok `:root` di awal, `a-css:1-30`). Nama token baru = usulan; dibekukan saat MT-T12.5-03.

#### 3.1 `tooth-art.tsx` — 29 nilai hex (16 nilai unik)

Perintah: `grep -n -o -E "#[0-9a-fA-F]{3,6}\b" exp/tooth-art.tsx` (29 baris hasil; `#8c8170` di 443 ada di komentar).

| Nilai | Baris `exp/tooth-art.tsx` | Arti | Tujuan |
|---|---|---|---|
| `#ffffff` | 196, 250, 271, 272, 366, 402, 434 | kilau enamel, cusp, ridge, halo kanal, kilau elips | token baru `--odo-enamel-highlight: #ffffff` (atau token tema `--white` `a-css`→`app.css:124` `oklch(1 0 0)` bila orchestrator setuju memakai token yang ada) |
| `#fbfaf6` | 197 | enamel terang | `--odo-enamel-light` |
| `#ebe5d8` | 198 | enamel tengah | `--odo-enamel-mid` |
| `#cdc3ae` | 199 | enamel bayang | `--odo-enamel-shade` |
| `#5a4626` | 202-205 | bayang sisi mahkota | `--odo-enamel-side` |
| `#d8c193` | 208 | akar tepi kiri | `--odo-root-edge` |
| `#efe0bf` | 209 | akar terang | `--odo-root-light` |
| `#f5eacf` | 210 | akar tengah | `--odo-root-center` |
| `#e1cda4` | 211 | akar sedang | `--odo-root-mid` |
| `#c9b183` | 212 | akar tepi kanan | `--odo-root-edge-far` |
| `#ead8b0` | 222, 225 | gradien leher (servikal) | `--odo-cervical` |
| `#9b7a43` | 236, 239 | bayang ujung akar | `--odo-apex` |
| `#b9ad96` | 275, 276 | fosa | `--odo-fossa` |
| `#8c7a5c` | 401 | alur (groove) | `--odo-groove` |
| `#8c8170` | 62 (`TOOTH_EDGE`) | tepi gigi, 3,8:1 thd putih (komentar 61) | `--odo-tooth-edge` |
| `#000000` | 249 | mask (luminans) | kata kunci `black` seperti preseden A (`m12-a-catatan.md` baris 40: `#000` → `black`); `#ffffff` di 250 → `white` |

Penerapan: lewat kelas CSS (`stop-color`, `fill`, `stroke`, `stroke-opacity`, `opacity`, `stroke-dasharray`, `stroke-width` adalah properti CSS untuk SVG), bukan atribut. `[VERIFIKASI]` saat MT-03: apakah `var()` di atribut presentasi SVG (`stopColor="var(--…)"`) didukung semua peramban target; bila ragu, pakai kelas.

Angka non-warna di `tooth-art.tsx` yang ikut dipindah ke CSS/konstanta: opasitas stop (0.26, 0.3, 0.95, 0.32, 0.4), `stdDeviation` 2.4 (`soft`) dan 3.4 (`feather`) (atribut-only → konstanta bernama `SOFT_BLUR`, `FEATHER_BLUR`), `markOpacity` 0.34/0.3/0.85/0.66 (53-59), opasitas `absent` 0.16 (328), `remnant` 0.08 (382), alur 0.34/2.4 dan ridge 0.75/5 (405-411), kilau 0.6/0.85 (435), kanal 0.7/7/4 (363-380), tepi 1 / 0.75 / `'3 3'` (453-470) dan 1.25 / `'4 3'` (480-482), `brightness(0.9)` akar belakang (338) — `style={{ filter }}` diganti kelas.

#### 3.2 Token `--odo-*` yang **sudah ada** di `a-css` dan dipakai E1

`--odo-pending` (`a-css:3`), `--odo-ease-enter` (6), `--odo-ease-move` (7), `--odo-mm` (35), `--odo-line-delay` (74), `--odo-detail-mm` (240), `--odo-delay` (282), `--odo-line-dash` (1352); variabel runtime yang dibaca CSS: `--odo-region-opacity` (202), `--odo-band-at` (92, 116), `--odo-line-k` (1335), `--odo-line-room` (1320), `--odo-origin` (538), `--odo-i` (296, 839). Token warna tema yang dipakai E1: `--primary`, `--info-solid`, `--danger-solid`, `--warning-solid`, `--success-solid`, `--glass-border`, `--shadow-soft`, `--input`, `--border` (semua ada di `app.css` jalur A).

#### 3.3 `odontogram-arch.tsx` — konstanta dan literal → `arch-layout.ts`

| Nilai (baris) | Arti (dari komentar eksperimen) | Tujuan |
|---|---|---|
| `ROW_GAP_MM = 1.4` (50) | jarak antarbaris rahang | konstanta, tetap |
| `ROW_FIXED_PX = 16 + 20` (51) | nomor 12px + jarak, slot chip 18px + jarak (komentar 46-48) | konstanta + rincian `NUMBER_ROW_PX`, `CHIP_SLOT_PX` |
| `MIN_MM = 3.2`, `MAX_MM = 8` (56-57) | batas px per mm (komentar 52-55) | konstanta |
| `FILL = 0.86`, `FILL_FOCUS = 0.96` (59, 61) | porsi lebar diisi gigi | konstanta |
| `MOBILE_MM = 5`, `MOBILE_GAP_MM = 2.4` (63-64) | ponsel ukuran tetap (ODONTO-08) | konstanta |
| `INNER_PAD_PX = 32` (65) | `px-4` × 2 kelas `odo-arch-inner` (902) | konstanta, sumber = kelas |
| `FLAG_LEGEND_PX = 96` (67) | `= pl-24` (komentar 66, kelas 914) | konstanta, sumber = kelas |
| `FLAG_ROWS_PX = 40` (86) | tiga baris titik 12px + jarak | konstanta |
| `+ 24` (115) | bantalan 16px + pembulatan 8px (komentar 114) | `ARCH_VERTICAL_SLACK_PX` |
| `- 12` (155) | jarak bawah layar 12px (R3b) | `VIEWPORT_BOTTOM_GAP_PX` |
| `0.4` (158) | minimal 40% tinggi layar (komentar 121-122) | `MIN_VIEWPORT_SHARE` |
| `768` (159) | patokan ponsel | `useIsPhone`/`PHONE_QUERY` yang ada (`hooks/use-is-phone.ts:4`) |
| `- 0.4` (242) | sisa pembulatan baris (mm) | `ROW_SPARE_MM` |
| `800` (793) | batas tunggu FLIP | `FLIP_SETTLE_MS` |
| `420`, `'cubic-bezier(0.22, 1, 0.36, 1)'` (851) | durasi + kurva FLIP | konstanta gerak bersama (§4 D5); kurva = `--odo-ease-enter` |
| `h-[18px]` (301, 480) | slot chip 18px | kelas CSS `odo-chip-slot` di `odontogram.css` (ukuran 18px dari eksperimen) |
| `gap-[3px]` (354) | jarak titik 3px (komentar 349) | kelas `odo-flag-dots` (sudah ada di `exp-css`) |
| `gap-[calc(var(--odo-mm)*0.6)]` (539) | = `ARCH_STACK_GAP_MM` | kelas CSS memakai `--odo-stack-gap` (token baru `0.6`) |
| `pr-[…*0.6]`/`pl-[…*0.6]` (1028-1029) | = `ARCH_MIDLINE_PAD_MM` | kelas CSS dengan token yang sama dengan `arch-layout.ts` (nilai 0.6 ditulis sekali di CSS dan sekali di TS; lihat §7 R3) |
| `max(16px, …)` (921) | jarak antarbaris Campuran ≥ 16px | `MIXED_ROW_GAP_MIN_PX` atau kelas |
| `text-[13px]` (632, 641) dan `lg:text-[13px]` (`exp/odontogram-pills.tsx:33`) | teks pil 13px desktop | token ukuran teks baru (`--text-pill` 13px) di `app.css`/`odontogram.css` — **perlu izin** karena `design/02` tidak punya ukuran 13px (§7 P5) |
| `z-[1]`, `z-[2]` (565, 593; pills 132, 208) | lapisan | kelas CSS atau `z-1`/`z-2` bawaan Tailwind 4 `[VERIFIKASI]` |
| `style={{ width: calc(var(--odo-mm) * N) }}` (462, 473, 504-506) | lebar gigi hasil hitung | variabel CSS runtime (§7 P2) |

#### 3.4 `arch-gum-lines.tsx` → `arch-gum-paths.ts`

| Nilai (baris) | Arti | Tujuan |
|---|---|---|
| `0.8` (25) | bantalan kolom gigi mm | `COLUMN_PAD_MM` |
| `0.6` (28, 31) | `ARCH_MIDLINE_PAD_MM`, `ARCH_STACK_GAP_MM` | tetap (pindah ke `arch-layout.ts`) |
| `0.25`, `2.6`, `2`, `1.4`, `0.75`, `5` (70-80) | amplitudo lengkung per jenis gigi | tabel `SCALLOP_MM` |
| `0.92`, `0.7` (103-107) | letak tepi mahkota dan bahu | `CROWN_EDGE_SHARE`, `NECK_SHOULDER_SHARE` |
| `6` (133) | `APEX_MARGIN` | tetap |
| `0.55` (170, 213-215) | bahu garis/U lebar | `SHOULDER_SHARE` |
| `10` (271) | papila 1 mm di sisi mahkota | `PAPILLA_OFFSET` |
| `(scaleMm - 2) / 3.5`, `0.65` (274) | pengecil amplitudo grafik kecil | `AMPLITUDE_*` |
| `6` (243) | `scaleMm` bawaan | konstanta |
| `1.2` (392) | blur area biru | `BAND_BLUR` |
| `1000` (368) | pembulatan `--odo-line-k` | `roundTenth`/konstanta |

#### 3.5 Lain-lain E1

`exp/odontogram-pills.tsx`: `EASE_MOVE` (26, nilainya = `--odo-ease-enter`, bukan `--odo-ease-move`), `420` (102), `-8` dan `'2px'` (75-80). `exp/tooth-detail-scale.tsx`: `LABEL_PX 12`, `HALO_PX 3`, `EDGE_PX 0`, `UNMEASURED.left -22`, `0.75` (71) — sudah bernama, tinggal penjelasan; `style={{ strokeWidth }}` (130) runtime. `exp/morph-path.tsx`: `MORPH_MS 560` (5). `exp/tooth-icons.tsx`: `0.25` (46), `'2.2 2.2'` (43), `strokeWidth 1.5/2.2` (36, 62). `exp/tooth-anatomy.ts`: angka bentuk (titik kontrol, rasio) adalah **data geometri** yang tetap tinggal sebagai data di `tooth-dimensions.ts`/`tooth-occlusal.ts`/`tooth-crown-edge.ts`, bukan token; yang dijadikan konstanta bernama hanya yang dipakai >1 tempat (`yC + 8`, `yC - 14`, `86`/`34` pudar akar 1241-1246, `52`/`46` bercak akar 1156-1159).

### 4. Duplikasi dan kode mati di wilayah E1

#### 4.1 Duplikasi

| No | Temuan | Bukti | Usulan |
|---|---|---|---|
| D1 | **`ToothScale` vs `tooth-detail-scale.tsx` bukan duplikat.** `ToothScale` (`exp/tooth-detail.tsx:87-170`, E2) = navigasi nomor gigi (`<nav aria-label="Pilih gigi">`); `ToothDetailScaleLabels` (`exp/tooth-detail-scale.tsx:29-140`, E1) = angka mm 2·4·6·8·10 di garis skala SVG | baca kedua berkas | tidak dihapus; MT-T12.5-03 butir "hapus duplikasi ToothScale" **tidak berlaku** (perlu dicatat orchestrator) |
| D2 | `const r1 = …` tiga kali | `rg -n "const r1 =" components/odontogram` → `arch-gum-lines.tsx:41`, `tooth-anatomy.ts:625`, `periodontal-path.ts:25` | satu `roundTenth` di `periodontal-path.ts` |
| D3 | daftar 10 permukaan tiga kali | `exp/odontogram-marks.ts:33-44`, `exp/odontogram-options.ts:236-247` (E2, `SURFACE_ORDER`), tipe `exp/tooth-anatomy.ts:19-29` | `SURFACE_KEYS` di `tooth-anatomy.ts` (E1); E2 boleh memakainya untuk `SURFACE_ORDER` |
| D4 | `prefersReducedMotion` dua definisi + dua `matchMedia` langsung | `exp/odontogram-transition.ts:11-17`, `exp/morph-path.tsx:13-19`, `exp/odontogram-pills.tsx:84-86`, `exp/odontogram-arch.tsx:832` | satu sumber di `odontogram-transition.ts` (tergantung §7 P1) |
| D5 | durasi 420 ms + kurva `cubic-bezier(0.22, 1, 0.36, 1)` di JS dua kali, sama dengan `--odo-ease-enter` | `exp/odontogram-pills.tsx:26,102`, `exp/odontogram-arch.tsx:851`, `a-css:6` | konstanta gerak bersama di `odontogram-transition.ts` |
| D6 | `0.6` jarak tengah/tumpuk di TS dan di kelas | `exp/arch-gum-lines.tsx:28,31` vs `exp/odontogram-arch.tsx:539,1028-1029` | §3.3 |
| D7 | `yC + 8` / `yC - 14` lima kali | `exp/tooth-anatomy.ts:398-399, 436-437, 478, 514, 535` | konstanta di `tooth-detail-lines.ts` |
| D8 | teks "Permanen/Susu" + "rahang atas/bawah" dua kali, dan sama dengan `ODONTOGRAM_MODES` | `exp/odontogram-arch.tsx:597-601`, `929-939`; `exp/odontogram-options.ts:60-64` | `arch-row-caption.tsx` memakai `ODONTOGRAM_MODES` |
| D9 | markup legenda Plak/Perdarahan/Pus dua kali | `exp/odontogram-arch.tsx:559-580` vs `942-963` | satu komponen di `arch-flags.tsx` |
| D10 | `occlusalWord` sama dengan cabang `viewCaption` | `exp/tooth-anatomy.ts:619-621` vs `exp/tooth-detail.tsx:68-80` (E2) | `occlusalWord` dihapus (mati); bila E2 butuh, E2 memakai `viewCaption` miliknya |
| D11 | `isPrimary = tooth >= 51` vs `toothInfo().primary` | `exp/dentition.ts:15`, `exp/tooth-anatomy.ts:591` | pakai `toothInfo` |
| D12 | alias tanpa guna `columnMm = archColumnMm` | `exp/odontogram-arch.tsx:44` | hapus |

#### 4.2 Kode mati (dibuktikan `rg`)

| Temuan | Bukti |
|---|---|
| `BONE_REFERENCE_MM` (`exp/tooth-anatomy.ts:549`) | `rg -l "\bBONE_REFERENCE_MM\b"` → hanya `tooth-anatomy.ts` |
| `occlusalWord` (`exp/tooth-anatomy.ts:619`) | `rg -l "\bocclusalWord\b"` → hanya `tooth-anatomy.ts` |
| `trimmedRootMm`, `trimFade`, prop `rootKeepMm` (`exp/tooth-art.tsx:35-50,102-107,136-141`) | `rg -c "rootKeepMm\|trimmedRootMm\|trimFade" .` → hanya `tooth-art.tsx:7`; R7a menghapus mode rapat (`exp-odo/LAPORAN.md` R7a #2) |
| cabang `gum && !detail` + `ToothGeometry.gum` + `gumPath` (`exp/tooth-art.tsx:487-495`, `exp/tooth-anatomy.ts:1177-1190, 1232`) + kelas `.odo-gum` (`a-css:164`) | semua pemanggil yang memberi `gum` juga memberi `detail`: `rg -n "gum=\|gum$" components` → `tooth-detail.tsx:481-482`, `periodontal-probing-panel.tsx:326-327`; grafik memakai `ArchGumLines` |
| `ToothGeometry.lines.bone` (`exp/tooth-anatomy.ts:1207, 1235`) | selalu diganti di `exp/tooth-art.tsx:146-166` (tanpa data → `null`, dengan data → dihitung ulang); `NORMAL_DEPTH_MM` tetap dipakai sebagai cadangan `screenDepths` dan dikunci test (`exp/odontogram-native.test.tsx`, R6c), jadi **tidak** dihapus |
| cabang `compact` `AbbreviationChip` (`exp/odontogram-arch.tsx:274-296`) | satu-satunya pemanggil `compact={false}` (1052) |
| ekspor tanpa pemakai luar: `conditionCode`, `CONDITION_GROUPS` (`odontogram-marks.ts`), `PILL_ITEM`, `PILL_ACTIVE_TEXT`, `PillIndicator` (`odontogram-pills.tsx`), `OdontogramTransition` (`odontogram-transition.ts`), tipe `ToothGeometry` | perulangan `rg -l "\b<nama>\b" ../..` per ekspor (hasil kosong selain berkas asal); dipakai di dalam berkasnya → cukup tidak diekspor |
| nama kelas tanpa CSS dan tanpa test: `odo-arch-row`, `odo-flag-legend`, `odo-pill-indicator`, `odo-row-caption`, `odo-tooth-art` | `grep -c` di `exp-css` = 0 dan di `a-css` = 0; `rg -l` di `resources/js` dan `tests` hanya berkas pemakainya (`odo-tooth-art` juga di `tooth-detail.tsx` E2) |
| `cusps` tampak profil selalu kosong (`exp/tooth-anatomy.ts:1062`) | tidak pernah diisi di `profileGeometry`; medan tetap (dipakai oklusal), tidak perlu dihapus |

#### 4.3 Komentar usang (bertentangan dengan perilaku setelah R7a: tanpa data **tidak** ada garis biru acuan)

`exp/periodontal-path.ts:13` ("garis biru acuan tanpa isian"), `:22`; `exp/periodontal-data.ts:152`; `exp/tooth-anatomy.ts:424-428` (`detailBonePath` "Tanpa `sites` = kedalaman normal ilustrasi"), `:902-905`; `exp/tooth-art.tsx:69-70` ("acuan tulang biru"), `:99`, `:496`; `exp/odontogram-arch.tsx:704`.

#### 4.4 Penanda eksperimen per berkas E1

Perintah: `grep -n -o -E "EXP-[A-Z]+-[0-9a-z]+( R[0-9][a-z]?)?|\bR[0-9][a-z]?\b|img-[0-9]+|user-[0-9]|\bvideo\b|eksperimen" <berkas>`.

| Berkas | Baris |
|---|---|
| `tooth-anatomy.ts` | 10, 388, 446, 467, 491, 497, 521, 528, 902, 904, 1137, 1194 |
| `tooth-art.tsx` | 61, 99, 101, 118, 143, 359, 443, 496, 526, 566 |
| `odontogram-arch.tsx` | 48, 53, 60, 71, 74, 141, 147, 180, 204, 221, 234, 296, 326, 344, 438, 558, 560, 582, 612, 665, 668, 704, 708, 710, 742, 770 |
| `arch-gum-lines.tsx` | 90, 149, 189, 230, 284, 364 |
| `odontogram-pills.tsx` | 29, 38, 138, 159 |
| `tooth-detail-scale.tsx` | 6, 22, 55, 57 |
| `periodontal-path.ts` | 2, 12, 84 |
| `periodontal-data.ts` | 8, 59, 124 |
| `dentition.ts` | 3, 18 |
| `odontogram-marks.ts` | 77, 109 |
| `morph-path.tsx` | 22 |
| `tooth-icons.tsx` | 18 |
| `odontogram-transition.ts` | — |

Isi komentar yang menjelaskan **mengapa** (alasan ukuran, kontras, urutan klinis) dipertahankan tanpa penandanya; komentar riwayat ("sebelumnya …", "bukan … seperti R3b") dibuang.

### 5. ANTARMUKA DIBEKUKAN (E1 ↔ E2)

**Aturan:** E1 tidak mengubah bentuk ekspor di bawah (nama, berkas, tipe, makna). E2 tidak mengubah berkas E1. E2 juga membekukan ekspor `odontogram-options.ts` yang dipakai E1 (§5.3). Perubahan apa pun → `orca orchestration ask` ke orchestrator. Ekspor E1 lain di luar daftar ini bebas diubah E1 (internal). Medan `ToothGeometry` yang boleh dibaca E2 hanya `widthMm`, `hiddenRoot`, `lines.frame`.

#### 5.1 Ekspor E1 yang dipakai E2 dan halaman (berkas akhir setelah pemecahan)

```ts
// ── resources/js/components/odontogram/tooth-anatomy.ts (E1) ──
export const SURFACE_KEYS: readonly [
    'mesial', 'distal', 'occlusal', 'buccal', 'lingual',
    'root', 'cervical_buccal', 'cervical_lingual',
    'class_four_mesial', 'class_four_distal',
]; // urutan = SURFACE_ORDER options (kanonik D-178 + AdditionalToothSurface)
export type SurfaceKey = (typeof SURFACE_KEYS)[number];
export type ToothView = 'buccal' | 'occlusal' | 'lingual';
export type ToothInfo = {
    number: number;
    quadrant: number;
    position: number;
    primary: boolean;
    jaw: 'upper' | 'lower';
    /** Sisi pasien; sisi kanan pasien tampil di kiri layar. */
    side: 'right' | 'left';
    anterior: boolean;
    name: string; // mis. "Kaninus kiri atas"
};
export function toothInfo(number: number): ToothInfo;
export type ToothGeometry = {
    /** Lebar kerangka gambar (mm). */
    widthMm: number;
    /** Bagian akar (mm) yang dipudarkan penuh di layar detail. */
    hiddenRoot: number;
    /** Hanya tampak bukal/lingual; null untuk oklusal. */
    lines: { frame: DetailLineFrame; /* medan lain internal E1 */ } | null;
    /* medan lain internal E1 — E2 tidak membacanya */
};
export function toothGeometry(number: number, view: ToothView, flipY: boolean): ToothGeometry;

// ── resources/js/components/odontogram/tooth-detail-lines.ts (E1) ──
export type DetailLineFrame = {
    width: number;
    height: number;
    yC: number;
    neckHalf: number;
    reach: number;
    flipY: boolean;
    mesialLeft: boolean;
};
/** Jarak antargaris skala mm layar detail (2 mm). */
export const DETAIL_SCALE_STEP_MM: number;
export function detailLineOvershootMm(
    frame: Pick<DetailLineFrame, 'yC'>,
    hiddenRoot: number,
    sites: number[] | undefined,
    recession: number[] | undefined,
): number;

// ── resources/js/components/odontogram/tooth-art.tsx (E1) ──
export type ToothMark = {
    key: string;
    /** null = seluruh mahkota. */
    surface: SurfaceKey | null;
    /** Warna CSS: nilai data klinik `#RRGGBB` (D-228) atau `var(--token)`. */
    color: string;
    tone: 'recorded' | 'pending';
};
export type ToothPresence = 'present' | 'absent' | 'remnant';
export type ToothArtProps = {
    number: number;
    view: ToothView;
    flipY?: boolean;
    marks?: ToothMark[];
    presence?: ToothPresence;
    /** Layar detail: gambar garis gusi/biru/skala (hanya berarti bila `detail`). */
    gum?: boolean;
    detail?: boolean;
    className?: string;
    /** Ukuran hasil hitung (lebar/margin dari --odo-*-mm); lihat §7 P2. */
    style?: CSSProperties;
    canal?: string | null;
    periodontal?: PeriodontalSites;
    depthLabels?: Partial<Record<'buccal' | 'lingual', (string | null)[]>>;
    onSurfacePointer?: (surface: SurfaceKey) => void;
};
export function ToothArt(props: ToothArtProps): JSX.Element;
// Kontrak DOM yang dipakai test/CSS E2: data-test "tooth-outline", "tooth-canal", "tooth-detail-lines",
// "tooth-detail-scale", "tooth-depth-label", "tooth-scale-labels", "tooth-scale-label"; data-line "gum"|"bone"|"band"|"scale";
// data-line-hit; data-hit=<SurfaceKey>; data-surface; data-tone; kelas "tooth-art", "tooth-body", "odo-line-reference",
// "odo-line-measured". Bila E1 harus mengubahnya → ask.

// ── resources/js/components/odontogram/odontogram-arch.tsx (E1) ──
export type ArchJaw = 'upper' | 'both' | 'lower';
export type ArchLayer = 'all' | 'dental' | 'perio';
export type OdontogramArchProps = {
    mode: OdontogramMode;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    invalidTeeth?: number[];
    readOnly?: boolean;
    heroTooth?: number | null;
    periodontal?: PeriodontalChart;
    measurements?: PeriodontalMeasurement[];
    layer?: ArchLayer;
    focusTooth?: number | null;
    jaw?: ArchJaw;
    focusSide?: 'right' | 'left' | null;
    onOpenTooth?: (tooth: number, element: HTMLButtonElement) => void;
};
export function OdontogramArch(props: OdontogramArchProps): JSX.Element;
// Kontrak DOM: data-test "odontogram-chart", "tooth-<n>", "odontogram-gum-upper|lower", "perio-dots-<n>",
// "odontogram-row-caption", "odontogram-row-caption-mobile", "tooth-condition-marker"; data-odo-hero, data-odo-column,
// data-jaw, data-layer, data-mixed. Atribut yang DIBACA E1 dari markup E2: [data-odo-stage] (pembanding FLIP) dan
// [data-test="odontogram-canvas"] [data-odo-probe-cell] (tinggi panel probing) — E2 wajib mempertahankannya.

// ── resources/js/components/odontogram/odontogram-jaw-switch.tsx (E1; dipindah dari odontogram-arch.tsx) ──
export type JawSwitchProps = { jaw: ArchJaw; onChange: (jaw: ArchJaw) => void; className?: string };
export function JawSwitch(props: JawSwitchProps): JSX.Element; // data-test "odontogram-jaw-switch", "odontogram-jaw-<value>"

// ── resources/js/components/odontogram/odontogram-pills.tsx (E1) ──
export type PillRadioGroupProps<T extends string> = {
    label: string;
    name: string;
    value: T;
    options: { value: T; label: ReactNode; disabled?: boolean }[];
    onChange: (value: T) => void;
    testId?: string; // data-test=<testId>, item: <testId>-<value>
    className?: string;
};
export function PillRadioGroup<T extends string>(props: PillRadioGroupProps<T>): JSX.Element;

// ── resources/js/components/odontogram/use-sliding-indicator.ts (E1; dipindah dari odontogram-pills.tsx) ──
export function useSlidingIndicator(
    container: RefObject<HTMLElement | null>,
    activeKey: string,
    shape?: 'fill' | 'underline',
): RefObject<HTMLSpanElement | null>; // posisi dari elemen [data-pill-active="true"]

// ── resources/js/components/odontogram/odontogram-marks.ts (E1) ──
export function conditionColor(conditionId: number, conditions: ToothConditionOption[]): string;
export function asSurface(value: string | null): SurfaceKey | null;
export function toothMarks(
    entries: OdontogramDraftEntry[],
    conditions: ToothConditionOption[],
): { marks: ToothMark[]; presence: ToothPresence; canal: string | null };
export function groupConditions(
    conditions: ToothConditionOption[],
): { key: string; label: string; items: ToothConditionOption[] }[];

// ── resources/js/components/odontogram/periodontal-path.ts (E1) ──
/** Urutan [distal, tengah, mesial] per sisi (mm). */
export type PeriodontalSites = {
    buccal?: number[];
    lingual?: number[];
    recession?: { buccal?: number[]; lingual?: number[] };
};
export type PeriodontalChart = Partial<Record<number, PeriodontalSites>>;

// ── resources/js/components/odontogram/periodontal-data.ts (E1) ──
export type PeriodontalSiteValue =
    | 'disto_buccal' | 'mid_buccal' | 'mesio_buccal'
    | 'disto_lingual' | 'mid_lingual' | 'mesio_lingual';
export type PeriodontalFlag = 'bleeding' | 'plaque' | 'pus' | 'tartar';
export type PeriodontalMeasurement = {
    tooth_number: number;
    site: PeriodontalSiteValue;
    probing_depth_mm: number | null; // 0–12; probing_depth_over (13) = ">12"
    recession_mm: number | null;     // positif = resesi
} & Record<PeriodontalFlag, boolean>;
export type PeriodontalSiteOption = { value: PeriodontalSiteValue; label_upper: string; label_lower: string };
export type PeriodontalLimits = {
    probing_depth_max: number;
    probing_depth_over: number;
    recession_min: number;
    recession_max: number;
};
export type AdditionalSurfaceOption = { value: string; label: string; anterior_only: boolean };
export type OdontogramDetail = {
    additional_surfaces: AdditionalSurfaceOption[];
    periodontal: {
        sites: PeriodontalSiteOption[];
        measurements: PeriodontalMeasurement[];
        limits: PeriodontalLimits;
        can: { update: boolean };
    };
};
export const PROBING_SITE_ORDER: PeriodontalSiteValue[];
export const PERIODONTAL_FLAGS: { key: PeriodontalFlag; label: string }[];
export function siteLabel(option: PeriodontalSiteOption, tooth: number): string;
export function emptySite(tooth: number, site: PeriodontalSiteValue): PeriodontalMeasurement;
export function hasValue(measurement: PeriodontalMeasurement): boolean;
export function depthText(value: number | null, limits: PeriodontalLimits): string;
export function sideDepthTexts(
    measurements: PeriodontalMeasurement[],
    limits: PeriodontalLimits,
): Record<'buccal' | 'lingual', (string | null)[]>;
export function recessionText(value: number | null): string;
export function periodontalChart(measurements: PeriodontalMeasurement[]): PeriodontalChart;
export function clinicalToothOrder(mode: OdontogramMode): number[];

// ── resources/js/components/odontogram/dentition.ts (E1) ──
export type OdontogramDentition = {
    preference: OdontogramMode | null;
    suggested: OdontogramMode | null;
    age_years: number | null;
    can: { update: boolean };
};
export type DentitionBasis = 'manual' | 'age' | 'entries' | 'default';
export function resolveDentition(
    dentition: OdontogramDentition | null | undefined,
    teeth: number[],
): { mode: OdontogramMode; basis: DentitionBasis };
export function dentitionBasisText(basis: DentitionBasis, age: number | null): string;

// ── resources/js/components/odontogram/odontogram-transition.ts (E1) ──
export type OdontogramTransition = 'open' | 'close' | 'next' | 'prev' | 'jaw' | 'probe';
export function prefersReducedMotion(): boolean; // nasib bergantung §7 P1
export function runOdontogramTransition(
    kind: OdontogramTransition,
    update: () => void,
    origin?: { x: number; y: number },
): Promise<void>; // menulis <html data-odo-transition> dan --odo-origin

// ── resources/js/components/odontogram/tooth-icons.tsx (E1) ──
export type ToothIconVariant =
    | 'reset' | 'missing' | 'pathology' | 'restoration' | 'healthy' | 'other' | 'condition';
export type ToothIconProps = { variant: ToothIconVariant; color?: string; className?: string };
export function ToothIcon(props: ToothIconProps): JSX.Element;
```

Kelas CSS `odo-*` milik grafik/gigi tetap di `odontogram.css` (E1). Kelas yang hanya dipakai markup E2 (mis. `odo-workbench`, `odo-scale`, `odo-detail-view`, `odo-cell-*`) juga di berkas itu; perubahan atas permintaan E2 lewat orchestrator.

#### 5.2 Ekspor E2 yang dipakai E1 (dibekukan oleh E2)

```ts
// ── resources/js/components/odontogram/odontogram-options.ts (E2) ──
export type OdontogramRow = {
    tooth_number: number;
    surface: string | null;
    surface_label: string;
    tooth_condition_id: number;
    condition_label: string;
    note: string | null;
};
export type ToothConditionOption = { id: number; code: string; label: string; symbol: string | null; color: string | null };
export type OdontogramDraftEntry = OdontogramRow & { recorded_on: string | null };
export type OdontogramMode = 'permanent' | 'primary' | 'mixed';
export const ODONTOGRAM_MODES: { value: OdontogramMode; label: string }[];
export type OdontogramQuadrant = { label: string; teeth: number[] };
export type OdontogramJawRow = { jaw: 'upper' | 'lower'; quadrants: [OdontogramQuadrant, OdontogramQuadrant] };
export function odontogramLayout(mode: OdontogramMode): OdontogramJawRow[];
export function entryAbbreviation(
    entry: Pick<OdontogramRow, 'tooth_condition_id' | 'condition_label'>,
    conditions: ToothConditionOption[],
): string;
export function isInactiveCondition(entry: Pick<OdontogramRow, 'tooth_condition_id'>, conditions: ToothConditionOption[]): boolean;
export function toothAriaLabel(
    tooth: number,
    entries: Pick<OdontogramRow, 'surface' | 'surface_label' | 'condition_label'>[],
): string;
export function toothDetailLines(entries: Pick<OdontogramRow, 'surface_label' | 'condition_label'>[]): string[];
export function sortEntries<T extends Pick<OdontogramRow, 'tooth_number' | 'surface'>>(entries: T[]): T[];
// SURFACE_ORDER (internal) harus memuat 10 permukaan (exp/odontogram-options.ts:236-247), sebaiknya dari SURFACE_KEYS.
```

Ketergantungan luar folder yang dipakai E1 (milik F2, sudah di `staging`): `isValidConditionColor` dari `@/components/admin/tooth-condition-color`.

#### 5.3 Antarmuka backend (dari `staging` 7c6e8ef, cocok dengan tipe §5.1)

| Prop Inertia | Sumber | Medan persis |
|---|---|---|
| `odontogram_detail` (`staff/visits/show`, selalu) | `stg/app/Http/Controllers/Staff/VisitController.php:47` → `OdontogramDetailResource` (`stg/app/Http/Resources/OdontogramDetailResource.php:22-48`) | `additional_surfaces[]: {value, label, anterior_only}`; `periodontal.sites[]: {value, label_upper, label_lower}`; `periodontal.measurements[]: {tooth_number, site, probing_depth_mm, recession_mm, bleeding, plaque, pus, tartar}` (`PeriodontalMeasurements::siteData`, `stg/app/Support/PeriodontalMeasurements.php:49-60`); `periodontal.limits: {probing_depth_max: 12, probing_depth_over: 13, recession_min: -5, recession_max: 12}` (`:15-24`); `periodontal.can.update` |
| `odontogram_detail` (`patient/visits/show`, `null` bila odontogram tidak terlihat) | `stg/app/Http/Controllers/Patient/VisitHistoryController.php:46-54` (`canUpdate: false`) | sama |
| `odontogram_dentition` (`staff/visits/show`) | `VisitController.php:48` → `OdontogramDentitionResource` (`:19-26`) + `DentitionSuggestion::forVisit` | `preference: 'permanent'\|'primary'\|'mixed'\|null`, `suggested: …\|null`, `age_years: int\|null`, `can.update: bool` |
| Simpan periodontal | `stg/routes/staff.php:41` `PUT visits/{visit}/periodontal/{tooth}` (`visits.periodontal.update`, `updateOdontogram`) | body `{ sites: [{site, probing_depth_mm, recession_mm, bleeding, plaque, pus, tartar}] }` — dipakai E2 (Wayfinder `PeriodontalController.update`) |
| Simpan jenis gigi | `stg/routes/staff.php:42` `PUT visits/{visit}/dentition` (`visits.dentition.update`) | dipakai E2 (Wayfinder `PatientDentitionController.update`) |

#### 5.4 Titik masuk halaman

```ts
// pages/staff/visits/show.tsx (E2, bagian odontogram) → OdontogramPanel (E2)
type OdontogramPanelProps = {
    visitId: number;
    patientName: string;
    branchTimezone: string;
    odontogram: StaffOdontogram;            // props `odontogram` lama, tidak berubah
    detail?: OdontogramDetail | null;        // props `odontogram_detail`
    dentition?: OdontogramDentition | null;  // props `odontogram_dentition`
    canRequestChange: boolean;
};
// pages/patient/visits/show.tsx (F1!) → PatientVisitOdontogram (E2)
type PatientVisitOdontogramProps = {
    entries: PatientOdontogramEntry[];
    measurements?: PeriodontalMeasurement[]; // = odontogram_detail?.periodontal.measurements
};
```

### 6. Urutan kerja yang disarankan

Hambatan nyata: branch E2 dibuat dari `staging`, yang **belum** punya satu pun berkas E1 (`ls stg/resources/js/components/odontogram/` hanya 19 berkas lama). Tanpa berkas E1, panel E2 tidak bisa di-build/di-test. Sebaliknya E1 tidak punya halaman yang menampilkan grafik baru sampai panel E2 ada (panel `staging` memakai `odontogram-chart.tsx` lama), sehingga tangkapan layar "sebelum/sesudah" E1 tidak bisa diambil dari aplikasi jalur E1.

Usulan urutan (rekomendasi; butuh persetujuan §7 P4):

1. **E1 MT-T12.5-02a — kerangka antarmuka (baru, kecil).** Bawa berkas E1 dari eksperimen (`git checkout experimental/odontogram-interaktif -- <berkas E1>`) **dengan nama berkas dan ekspor akhir §5** (pindah `JawSwitch`, `useSlidingIndicator`, `DETAIL_SCALE_STEP_MM`, `detailLineOvershootMm` ke berkas akhirnya; tambah `SURFACE_KEYS`; hapus kode mati §4.2; buang penanda §4.4). Tambah test **golden** (lihat P6) yang mengunci keluaran `toothGeometry` (52 gigi × 3 tampak × 2 arah), `ArchGumLines`, `periodontalChart`, dll. sama dengan eksperimen. Merge ke `staging` oleh orchestrator.
2. **Paralel setelah butir 1 di `staging`:**
   - E1 MT-T12.5-02: pecah `tooth-anatomy.ts` (§2.1) — test golden harus tetap hijau.
   - E2 MT-T12.6-01: port + pecah panel/inspector/detail/probing memakai antarmuka §5.
3. **E1 MT-T12.5-03** (setelah A di `staging`, karena butuh `odontogram.css`): token §3, pecah `tooth-art`/`odontogram-arch`/`arch-gum-lines`/`pills` (§2.2-2.5). Boleh paralel dengan E2 MT-T12.6-01/02 karena berkas terpisah; kontrak DOM §5.1 tidak berubah.
4. **E2 MT-T12.6-02** (hapus 4 berkas mati) kapan saja setelah MT-T12.6-01; tidak menyentuh E1.
5. **E2 MT-T12.6-03** (nama test + test Browser) setelah E1 memindah kasus test modul E1 ke berkas test E1 (P3) — urutan: E1 dulu, lalu E2 menamai ulang sisanya.
6. Tangkapan layar 390/768/1440 identik dengan eksperimen: setelah E1 dan E2 sama-sama di `staging` (orchestrator, atau worker yang ditunjuk), dibanding dengan worktree eksperimen.

Yang harus menunggu antarmuka: semua impor E2 dari berkas E1 (§5.1) dan impor E1 dari `odontogram-options.ts` (§5.2). Yang bebas paralel: isi internal tiap berkas.

### 7. Risiko dan pertanyaan terbuka

**Pertanyaan (butuh keputusan orchestrator/user):**

- **P1 — `prefers-reduced-motion` vs D-240.** D-240 butir 1: dukungan `prefers-reduced-motion` **tidak diterapkan**. Eksperimen menerapkannya di TS (`odontogram-transition.ts:11-17`, `morph-path.tsx:13-19,43`, `odontogram-pills.tsx:84-86`, `odontogram-arch.tsx:832`) dan CSS (`a-css` 8 blok; dicatat A di `m12-a-catatan.md` baris 41), dan test eksperimen memakainya (`exp-odo/LAPORAN.md` R6c: bentuk akhir diuji dengan `prefers-reduced-motion`). D-252 hanya menyebut tampilan/tema. **Rekomendasi:** pertahankan apa adanya (perilaku eksperimen yang disetujui user) dan catat sebagai keputusan baru yang melengkapi D-240 untuk odontogram; alternatif: hapus semua cabang (mengubah test eksperimen).
- **P2 — inline `style` untuk nilai geometri runtime.** `06-code-style.md` §C2 hanya mengizinkan `--condition-color` (D-228). E1 perlu menulis nilai hasil hitung lewat `style`: `--odo-mm`, `--odo-line-k`, `--odo-band-at`, `--odo-region-opacity`, lebar `calc(var(--odo-mm) * N)`, `rowGap`, `fontSize`/`strokeWidth` angka skala (`exp/odontogram-arch.tsx:462,473,504-506,916-923`; `exp/arch-gum-lines.tsx:318-322,362-374`; `exp/tooth-art.tsx:129-134`; `exp/tooth-detail-scale.tsx:129-130`); E2 juga (`--odo-delay`, `--odo-i`, `--odo-line-room`, `--odo-detail-mm`). **Rekomendasi:** izinkan pengecualian "variabel CSS `--odo-*` hasil hitung geometri/urutan animasi pada `style`", nilai tetapnya tetap di token/konstanta; dicatat ke `06-code-style.md` §C2 di T12.8.
- **P3 — test campuran E1/E2.** Kasus modul E1 di `odontogram-native/-r4/-r5/-r7b/-r7c.test.tsx` (lihat §1.3). **Rekomendasi:** E1 memindahkannya ke berkas test E1 baru tanpa mengubah harapan; E2 menamai ulang sisanya.
- **P4 — urutan "kerangka antarmuka" (§6 butir 1).** Microtask MT-T12.5-02a belum ada di `m12-fase-3.md`. **Rekomendasi:** tambahkan (atau perluas MT-T12.5-02) agar E2 bisa mulai.
- **P5 — teks 13px.** `text-[13px]` di pil dan pengalih rahang (`exp/odontogram-pills.tsx:33`, `exp/odontogram-arch.tsx:632,641`); `design/02` tidak punya ukuran 13px. **Rekomendasi:** token ukuran teks baru bernilai 13px (nilai dari eksperimen) di `app.css` — perlu jalur A/orchestrator karena `app.css` milik A.
- **P6 — bukti "tanpa perubahan visual".** MT-T12.5-02 meminta tangkapan layar identik, tetapi jalur E1 tidak punya halaman yang menampilkan grafik baru (§6). **Rekomendasi:** test Vitest golden: keluaran fungsi murni (`toothGeometry`, `detailGumPath`, `detailBonePath`, path `ArchGumLines`, `periodontalChart`, `archScale`) dibandingkan dengan nilai yang dihasilkan kode eksperimen `893e658` (berkas data golden dibuat sekali dari eksperimen dan dicommit). Ini menurunkan harapan dari "perilaku eksperimen yang disetujui user", bukan dari kode baru — mohon konfirmasi bahwa ini sah menurut `08-testing.md` §0 untuk refaktor murni.
- **P7 — `<label>` radio native dan `<button>` gigi native.** `PillRadioGroup` (`exp/odontogram-pills.tsx:179-209`) dan `JawSwitch` (`exp/odontogram-arch.tsx:637-659`) memakai `<label>` + `<input type="radio">` native; tombol gigi grafik `<button>` native (`exp/odontogram-arch.tsx:508-546`). Kit punya `toggle-group` (dipakai `odontogram-mode-switch`) tetapi tidak punya `radio-group`; `staging` sudah memakai `<button>` native untuk gigi (`stg/resources/js/components/odontogram/tooth-button.tsx:128`). **Rekomendasi:** tombol gigi tetap native (kontrol grafik khusus, preseden ada); pil/rahang tetap radio native (perilaku panah bawaan, test eksperimen) dan dicatat sebagai pengecualian — atau diganti `ToggleGroup` bila orchestrator mengharuskan kit (mengubah perilaku keyboard; perlu keputusan).
- **P8 — nama token warna gigi** (§3.1) dan pemakaian `--white` untuk `#ffffff`: mohon setujui nama atau tetapkan pola.
- **P9 — butir MT-T12.5-03 "hapus duplikasi `ToothScale` vs `tooth-detail-scale`"** tidak berlaku (bukan duplikat, §4 D1). Mohon dicoret dari microtask.

**Risiko:**

- **R1 — `odontogram.css` belum di `staging`.** Token §3 baru bisa ditulis E1 setelah jalur A merge. Bila A tertunda, MT-T12.5-03 tertunda.
- **R2 — kontrak DOM dua arah.** E1 membaca atribut milik markup E2 (`[data-odo-stage]` `exp/odontogram-arch.tsx:775`, `[data-test="odontogram-canvas"]`/`[data-odo-probe-cell]` 143-151, `.odo-workbench` `exp/tooth-detail-scale.tsx:63,105`). E2 wajib mempertahankannya (§5.1); bila tidak, ukuran grafik/angka skala salah tanpa error.
- **R3 — nilai ganda TS ↔ CSS.** `0.6` (jarak tengah/tumpuk), `18px` slot chip, `pl-24` = `FLAG_LEGEND_PX 96`, `px-4` = `INNER_PAD_PX 32` dipakai di perhitungan TS **dan** di kelas. Satu sumber penuh tidak mungkin tanpa membaca CSS saat runtime; usulan: konstanta TS menjadi sumber, kelas memakai token CSS bernilai sama, dan test menjaga kesamaannya.
- **R4 — `pages/patient/visits/show.tsx` milik F1**, tetapi eksperimen mengubahnya untuk meneruskan `odontogram_detail` ke `PatientVisitOdontogram` (diff `5ce0849..893e658`). Perlu ditetapkan siapa yang mengubah (E2 dengan izin, atau F1).
- **R5 — `pages/staff/visits/show.tsx`**: diff eksperimen memuat perubahan tab strip (tema, `rounded-[22px] bg-tab-strip`, `h-11`, `shadow-tab`) selain props odontogram. Bagian tema itu milik A (`pages/staff/visits/**` kecuali bagian E2).
- **R6 — kelas aneh pada backend `staging`:** `stg/app/Http/Controllers/Patient/VisitHistoryController.php:46` memakai `new ('App\Http\Resources\OdontogramDetailResource')(…)` (nama kelas sebagai string, tanpa `use`). Bukan milik E1; dilaporkan untuk jalur pemilik (B/F1).
- **R7 — perhitungan ulang mahal:** `toothMarks` dipanggil ulang per gigi per baris untuk `absent` (`exp/odontogram-arch.tsx:1003-1015`) dan lagi di `ArchTooth` (425); `entries.filter` per gigi (1036-1040). Tidak berbahaya (≤ 52 gigi), tetapi pemecahan sebaiknya menghitung sekali per render.
- **R8 — efek samping tingkat modul:** `exp/odontogram-pills.tsx:10-23` memasang pendengar `keydown`/`pointerdown` global saat modul dimuat. Dipertahankan (perilaku cincin fokus eksperimen), dicatat.

**Kebutuhan perubahan dokumen (untuk T12.8):**

- `06-code-style.md` §C2: pengecualian `style` variabel CSS runtime (bila P2 disetujui); pengecualian `<button>`/radio native odontogram (P7).
- `design/02-design-tokens.md`: token warna gigi `--odo-enamel-*`, `--odo-root-*`, `--odo-cervical`, `--odo-apex`, `--odo-fossa`, `--odo-groove`, `--odo-tooth-edge` (P8); ukuran teks 13px (P5); gerak odontogram (P1).
- `design/04-components.md` §12 (odontogram): grafik baru, pengalih rahang, pil, legenda titik.
- `11-glossary.md`: istilah grafik (tampak bukal/oklusal/lingual, garis gusi, dasar poket, situs probing) — bersama catatan jalur B.
- `m12-fase-3.md`: MT-T12.5-02a (P4), coret butir `ToothScale` (P9), kepemilikan `odontogram-fixture.ts` dan berkas baru (§1.3).

**Usulan/penyimpangan:** tidak ada kode yang dibuat. Semua usulan di atas menunggu persetujuan orchestrator.

## MT-T12.5-02a — Kerangka antarmuka E1

### Pekerjaan

- Membawa 13 modul E1 dari `893e658`: `arch-gum-lines.tsx`, `dentition.ts`, `morph-path.tsx`, `odontogram-arch.tsx`, `odontogram-marks.ts`, `odontogram-pills.tsx`, `odontogram-transition.ts`, `periodontal-data.ts`, `periodontal-path.ts`, `tooth-anatomy.ts`, `tooth-art.tsx`, `tooth-detail-scale.tsx`, dan `tooth-icons.tsx`. Salinan `odontogram-options.ts` identik dengan sumber eksperimen sesuai pengecualian E2.
- Menaruh `JawSwitch` di `odontogram-jaw-switch.tsx`, `useSlidingIndicator` di `use-sliding-indicator.ts`, serta `DetailLineFrame`, `DETAIL_SCALE_STEP_MM`, dan `detailLineOvershootMm` di `tooth-detail-lines.ts`. Tipe props ekspor dan tuple `SURFACE_KEYS` mengikuti §5.1. `archScale` diekspor dari berkas asal untuk test acuan. Pemecahan isi modul dan konstanta ukuran grafik dilanjutkan di MT-T12.5-02/03.
- Menghapus `BONE_REFERENCE_MM`, `occlusalWord`, `trimmedRootMm`, `trimFade`, `rootKeepMm`, cabang `gum && !detail`, jalur gusi profil yang terkait, medan `ToothGeometry.gum` dan `ToothGeometry.lines.bone`, kelas `.odo-gum`, cabang chip `compact`, dan alias `columnMm`. Ekspor pembantu yang hanya dipakai di berkas asal menjadi privat. Lima nama kelas tanpa aturan CSS atau pemakai test dibuang dari markup E1 sesuai §4.2. Tidak ada berkas lama yang dihapus.
- Menambah token warna gigi §3.1 dan `--odo-text-label: 13px` di `resources/css/odontogram.css` sesuai P5 dan P8. Putih memakai `--white`. Stop gradien memakai properti CSS `stop-color`, warna SVG lain memakai `fill` atau `stroke`. Akar belakang digelapkan dengan utilitas `brightness-90` pada intensitas yang sama. Penanda eksperimen pada modul E1 dibersihkan.

### Test yang dipindah dan keputusan antarmuka

| Sumber eksperimen | Tujuan di `resources/js/components/odontogram/` | Kasus |
|---|---|---:|
| `odontogram-native.test.tsx` | `tooth-anatomy.test.tsx`, `odontogram-marks.test.tsx`, `arch-gum-lines.test.tsx` | 8 |
| `odontogram-r4.test.tsx` | `periodontal-data.test.tsx` | 2 |
| `odontogram-r5.test.tsx` | `dentition.test.tsx` | 1 |
| `odontogram-r7b.test.tsx` | `tooth-detail-lines.test.tsx` | 1 |
| `odontogram-r7c.test.tsx` | `tooth-detail-lines.test.tsx` | 6 |

P3 memindahkan 18 kasus modul E1 dengan harapan yang sama. Kasus integrasi panel tetap menjadi pekerjaan E2. Judul dua kasus yang memakai penanda iterasi diganti dengan rujukan D-252 dan D-253.

Benturan desain §4.2/§5.1/P3 diselesaikan orchestrator lewat jawaban `msg_39baa5d347a2` atas `msg_2212455fcf58`. Lama (`lines.bone`) → baru (`pathD(detailBonePath(frame, undefined))`). Fungsi tersebut juga yang dulu mengisi medan itu. Data kasus, angka 1,5 mm, dan keempat assertion per gigi identik. Ekspor tipe `ToothGeometry` dan `OdontogramTransition` mengikuti §5.1. Lima nama kasus yang terdampak:

- `gigi 11: garis merah, biru, dan skala mulai 1,5 mm di kiri ujung kurva biru (simetris), bukan 0,9 × lebar gambar`
- `gigi 14: garis merah, biru, dan skala mulai 1,5 mm di kiri ujung kurva biru (simetris), bukan 0,9 × lebar gambar`
- `gigi 16: garis merah, biru, dan skala mulai 1,5 mm di kiri ujung kurva biru (simetris), bukan 0,9 × lebar gambar`
- `gigi 36: garis merah, biru, dan skala mulai 1,5 mm di kiri ujung kurva biru (simetris), bukan 0,9 × lebar gambar`
- `gigi 85: garis merah, biru, dan skala mulai 1,5 mm di kiri ujung kurva biru (simetris), bukan 0,9 × lebar gambar`

### Bukti pemeriksaan

- **Merah.** `npx vitest run resources/js/components/odontogram/odontogram-geometry-golden.test.tsx` keluar 1 dengan `Failed to resolve import "@/components/odontogram/arch-gum-lines"`. Uji merah gabungan keluar 1 dengan `Test Files 7 failed (7)` karena ketujuh suite merujuk modul yang belum dibawa. Log `storage/logs/orca/m12-e1/mt-02a-red.log` dan `mt-02a-red-e1.log`.
- **Hijau.** Vitest melaporkan `Test Files 7 passed (7)` dan `Tests 23 passed (23)` pada tujuh berkas E1. Test token tema dan test opsi odontogram yang sudah ada juga lulus, 18 kasus pada dua berkas. Log `mt-02a-e1.log` dan `mt-02a-compatibility.log`.
- **Acuan geometri.** `odontogram-geometry-golden.test.tsx` memakai `odontogram-geometry.golden.ndjson.gz` (160.018 byte), direkam sekali dari worktree eksperimen di `893e658` berdasarkan D-252, D-253 dan instruksi MT-T12.5-02a untuk P6. Isinya 312 geometri (52 FDI × 3 tampak × 2 arah) dengan semua medan yang dipertahankan, 624 pasangan path detail, lima rangkaian path SVG rahang, hasil pengelompokan data periodontal, dan 24 kombinasi skala grafik. Generator dan konfigurasi sementaranya ada di `storage/logs/orca/m12-e1/`.
- **Build dan tipe.** `npm run types:check` dan `npm run build` keluar 0. CSS hasil build memuat deklarasi `stop-color`, `fill`, `stroke`, serta aturan teks 13px yang merujuk token. `git diff --check HEAD` keluar 0.
- **Lint.** `npm run check` keluar 1 dengan dua peringatan tipe di luar E1, pada `whatsapp-service/src/server.ts:108` (`Buffer`) dan `whatsapp-service/src/whatsapp-connection.ts:397` (`NodeJS.Timeout`). `npx vp check resources/js/components/odontogram resources/css` keluar 0: 44 berkas terformat dan 42 berkas tanpa peringatan atau galat lint. F2 penuh dijadwalkan untuk pemeriksaan orchestrator sebelum merge ke `staging`.
- **Larangan.** `rg` menemukan nol penanda iterasi, `console.`, `text-white`, atau nama kode mati yang dihapus pada berkas E1. Hex produksi hanya ada dalam definisi token CSS. Dua literal hex di test adalah masukan dan harapan asli untuk contoh data warna klinik D-228. Satu penanda di komentar `odontogram-options.ts` ikut salinan persis E2. Hasil scan tercatat di `mt-02a-rg.log`.

### Pengecualian dan tindak lanjut

- P1, P2, P7 tetap mengikuti eksperimen selama menunggu konfirmasi user. Ini mencakup reduced motion, style hasil hitung (ukuran grafik/garis/angka, posisi indikator dan warna klinik), satu tombol gigi native serta dua label radio native untuk pil dan rahang. P6 dikerjakan atas instruksi sementara dalam dispatch.
- `design/02-design-tokens.md` perlu mencatat token enamel/akar/tepi dan 13px pada T12.8. `design/04-components.md` §12 dan `11-glossary.md` perlu mengikuti grafik baru. `08-testing.md` perlu mencatat acuan geometri dan perpindahan kasus E1 bila P6 disetujui. Pengecualian `06-code-style.md` §C2 tetap menunggu keputusan P1/P2/P7.
- `[VERIFIKASI]` visual pada 390/768/1440, fokus keyboard dan kontras komponen menunggu panel E2 yang memasang grafik ini, sesuai §6. Untuk impor E2, `OdontogramPanel` mengambil `JawSwitch` dari `odontogram-jaw-switch`, `OdontogramModeSwitch` mengambil `useSlidingIndicator` dari `use-sliding-indicator`, dan detail/panduan garis mengambil konstanta serta fungsi yang dipindah dari `tooth-detail-lines`.

## MT-T12.5-02 — Geometri gigi sebagai data dan fungsi kecil

### Dikerjakan

`tooth-anatomy.ts` (1.502 baris) dipecah menjadi tujuh berkas tanpa mengubah satu pun angka geometri. Bagian data dipisah dari fungsi.

| Berkas | Isi | Baris |
|---|---|---:|
| `tooth-dimensions.ts` | data: tipe `ToothKind`/`ToothRoot`/`ToothSpec`, tabel gigi permanen dan susu, kerangka bersama (`PAD`, `FrameLimits`), nama gigi, `toothSpec` | 375 |
| `tooth-anatomy.ts` | titik masuk publik: `SURFACE_KEYS`, `ToothInfo`, `toothInfo`, `toothFrameMm`, `toothNeckMm`, `toothWidthMm`, tipe `ToothGeometry`, `toothGeometry` + cache | 194 |
| `tooth-path.ts` | penyusun path bersama profil dan oklusal: `pathBuilder`, `ellipse`, `closedShape`, `line`, `crescentLeft`, `mirrorShape`, `bandShape` (baru, dipakai tiga kali) | 137 |
| `tooth-crown-edge.ts` | `crownEdge` (pemilih) + `incisorEdge`, `canineEdge`, `premolarEdge`, `molarEdge`, `molarCuspEdge` | 202 |
| `tooth-profile.ts` | `profileGeometry` (penyusun) + `profileContext`, `profileCrown`, `profileRoots`, `profileCanals`, `profileDetails`, `profileRegions`, `profileDetailLines`, `profileShading` | 417 |
| `tooth-occlusal.ts` | data `OCCLUSAL_OUTLINES` dan anatomi oklusal per jenis (alur, rigi, cusp, fosa), `occlusalGeometry` (penyusun) + `occlusalCrown`, `occlusalRegions` | 487 |
| `tooth-detail-lines.ts` | `detailGumPath`, `detailBonePath`, `detailDepthLabelPoints`, `detailScaleLevels`, `detailLineReach` (baru), `detailLineOvershootMm`, konstanta bernama | 207 |

Tidak ada fungsi di atas ±80 baris; yang lebih panjang dari itu hanyalah tabel data.

- Konstanta bernama baru: `UNITS_PER_MM`, `POCKET_FLARE` (2,1, dipakai dua tempat), `GUM_FLAT_OFFSET` (8), `GUM_DIP_OFFSET` (14; dulu `yC + 8`/`yC - 14` lima kali), `MIN_LABEL_SPACING` (22), `LINGUAL_SQUEEZE`, `ROOT_FULLY_FADED` (86), `ROOT_FADE_END` (34), `ROOT_PATCH_MAX_OFFSET` (52), `ROOT_PATCH_MAX_RADIUS` (46), `MOLAR_CUSP_START`/`MOLAR_CUSP_END`, serta tiga konstanta `toothInfo` (`LAST_ANTERIOR_POSITION`, `FIRST_PRIMARY_QUADRANT`, `PRIMARY_QUADRANT_OFFSET`).
- Tipe `Map` (menutupi `Map` global) menjadi `PointMap`; `Seg` menjadi `CurveSegment`. `r1` di `tooth-anatomy` dan `periodontal-path` menjadi satu `roundTenth` (ekspor `periodontal-path.ts`).
- Ternary bersarang pemilih bentuk oklusal diganti `outlineName`; rantai `if/else` anatomi oklusal diganti data per jenis.
- Antarmuka beku §5.1 tidak berubah: `toothInfo`, `toothGeometry`, `ToothGeometry`, `SURFACE_KEYS`, `SurfaceKey`, `ToothView`, `ToothInfo`, `DetailLineFrame`, `DETAIL_SCALE_STEP_MM`, `detailLineOvershootMm` tetap dari berkas yang sama.

### Perubahan test (hanya jalur impor, bukan harapan)

Fungsi garis detail sudah dipindah ke `tooth-detail-lines.ts` sesuai §2.1, jadi tiga test hanya mengganti asal impor. Tidak ada harapan, nama kasus, atau data yang berubah.

| Berkas test | Lama | Baru |
|---|---|---|
| `odontogram-geometry-golden.test.tsx` | `detailBonePath`, `detailGumPath` dari `tooth-anatomy` | dari `tooth-detail-lines` |
| `tooth-detail-lines.test.tsx` | `detailBonePath`, `detailScaleLevels` dari `tooth-anatomy` | dari `tooth-detail-lines` |

Konsumen non-test yang ikut menyesuaikan impor: `tooth-art.tsx` (`detailBonePath`, `detailDepthLabelPoints`, `detailGumPath`) dan `tooth-detail-scale.tsx` (`detailScaleLevels`).

### Bukti

Refaktor murni: tidak ada test baru yang ditulis, sehingga tidak ada fase merah. Pengamannya adalah test yang sudah ada.
- `npx vitest run resources/js/components/odontogram`: 13 berkas, 65 kasus lulus. Termasuk golden (312 geometri: 52 gigi × 3 tampak × 2 arah, 624 pasangan garis detail, lima rangkaian path rahang) yang cocok dengan acuan eksperimen `893e658` tanpa mengubah satu angka pun.
- `npm run types:check` dan `npx vp check resources/js/components/odontogram resources/css` bersih.

## MT-T12.5-03 — Gambar, grafik rahang, garis gusi: token dan konstanta

### Dikerjakan

Tidak ada nilai baru yang ditentukan: semua angka dan warna dipindah apa adanya dari eksperimen `893e658`.

| Berkas | Isi | Baris |
|---|---|---:|
| `tooth-art.tsx` | tipe `ToothMark`/`ToothPresence`/`ToothArtProps` dan `ToothArt` (penyusun) | 127 |
| `tooth-art-defs.tsx` | `ToothArtDefs`: gradien enamel/sisi/akar/leher/ujung akar, mask pudar, filter, clipPath; titik gradien sebagai data; `SOFT_BLUR`, `FEATHER_BLUR` | 231 |
| `tooth-art-body.tsx` | `ToothBody` (akar, kanal, mahkota), `ToothOutline`, `ToothSurfaceHitAreas`; konstanta opasitas dan garis (`ABSENT_OPACITY`, `MARK_OPACITY`, `GROOVE`, `RIDGE`, `CANAL`, `OUTLINE`, …) | 386 |
| `tooth-art-lines.tsx` | `detailLinesFor` (fungsi murni), `ToothScaleLines`, `ToothGumLines` | 176 |
| `arch-layout.ts` | semua konstanta ukuran grafik dengan nama dan satuan di akhir nama, ditambah `archScale`, `archColumns`, `archRows`, `archFocusJaw` | 252 |
| `use-arch-space.ts`, `use-arch-flip.ts`, `use-arch-roving-focus.ts` | tiga hook grafik | 92, 144, 70 |
| `arch-tooth.tsx`, `arch-tooth-chip.tsx`, `arch-flags.tsx`, `arch-row-caption.tsx` | `ArchTooth`, chip singkatan, titik dan legenda baris titik, judul baris | 213, 83, 107, 66 |
| `odontogram-arch.tsx` | `OdontogramArch`, `ArchRows`, `ArchRow`, `ArchQuadrant`, hook `useArchLayout` | 425 |
| `arch-gum-paths.ts`, `arch-gum-lines.tsx` | fungsi murni garis gusi (`archGumGeometry`) dan komponen `ArchGumLines`, `GumLineSet`, `ArchGumDefs` | 327, 226 |
| `odontogram-transition.ts` | tempat tunggal `EASE_ENTER`, `LAYOUT_MOTION_MS` (420), `MORPH_MS` (560), `prefersReducedMotion` | — |
| `arch-layout.test.tsx` | test baru: kesamaan nilai TS dan token CSS | 51 |

- **Token.** 14 token warna gigi sudah masuk `odontogram.css` di MT-T12.5-02a (lama → baru di bawah). Di langkah ini ditambah token ukuran grafik yang berpasangan dengan konstanta TS: `--odo-stack-gap`, `--odo-midline-pad`, `--odo-chip-slot`, `--odo-flag-legend`, `--odo-inner-pad`, `--odo-flag-dot-gap`, dan kelas `.odo-icon-fill` (ikon gigi, pola D-228 `--condition-color`). Kelas Tailwind `h-[18px]`, `gap-[3px]`, `gap-[calc(var(--odo-mm)*0.6)]`, `pr/pl-[…0.6]`, `md:px-4`, `md:pl-24`, `z-[1]`, `z-[2]` menjadi `h-(--odo-chip-slot)`, `gap-(--odo-flag-dot-gap)`, `gap-[calc(var(--odo-mm)*var(--odo-stack-gap))]`, `pr/pl-[calc(var(--odo-mm)*var(--odo-midline-pad))]`, `md:px-(--odo-inner-pad)`, `md:pl-(--odo-flag-legend)`, `z-1`, `z-2`. `INNER_PAD_PX` (32) adalah dua kali `--odo-inner-pad` (16px).
- **Pemetaan hex → token (lama → baru).** `#ffffff` (kilau) → `--white` (token tema); `#fbfaf6` → `--odo-enamel-light`; `#ebe5d8` → `--odo-enamel-mid`; `#cdc3ae` → `--odo-enamel-shade`; `#5a4626` → `--odo-enamel-side`; `#d8c193` → `--odo-root-edge`; `#efe0bf` → `--odo-root-light`; `#f5eacf` → `--odo-root-center`; `#e1cda4` → `--odo-root-mid`; `#c9b183` → `--odo-root-edge-far`; `#ead8b0` → `--odo-cervical`; `#9b7a43` → `--odo-apex`; `#b9ad96` → `--odo-fossa`; `#8c7a5c` → `--odo-groove`; `#8c8170` → `--odo-tooth-edge`; `#000000` → kata kunci `black`. Tidak ada hex di berkas E1 di luar blok `:root` `odontogram.css`.
- **Konstanta ajaib → nama.** `ROW_FIXED_PX` = `NUMBER_ROW_PX` 16 + `CHIP_SLOT_PX` 18 + `CHIP_SLOT_MARGIN_PX` 2; `+ 24` → `ARCH_VERTICAL_SLACK_PX`; `- 12` → `VIEWPORT_BOTTOM_GAP_PX`; `0.4` → `MIN_VIEWPORT_SHARE`; `768` → `PHONE_BREAKPOINT_PX`; `- 0.4` → `ROW_SPARE_MM`; `max(16px, …)` → `MIXED_ROW_GAP_MIN_PX`; `0.8` → `COLUMN_PAD_MM`; `800` → `FLIP_SETTLE_MS`; `420` dan kurva → `LAYOUT_MOTION_MS`, `EASE_ENTER`; `0.25/2.6/2/1.4/0.75` → `SCALLOP_MM`, `PRIMARY_SCALLOP_RATIO`; `0.92/0.7/0.55/10/6/1.2/1000` → `CROWN_EDGE_SHARE`, `NECK_SHOULDER_SHARE`, `BONE_SHOULDER_SHARE`/`SHOULDER_AMPLITUDE_SHARE`, `PAPILLA_OFFSET`, `APEX_MARGIN`, `BAND_BLUR`, `LINE_K_PRECISION`; `(scaleMm - 2) / 3.5`, `0.65` → `AMPLITUDE_*`; `2px`/`-8` indikator garis bawah → `UNDERLINE_PX`, `UNDERLINE_OFFSET_PX`.
- **Satu sumber TS ↔ CSS.** `arch-layout.test.tsx` membaca `odontogram.css` dan mengunci: `ARCH_STACK_GAP_MM` = `--odo-stack-gap`, `ARCH_MIDLINE_PAD_MM` = `--odo-midline-pad`, `CHIP_SLOT_PX` = `--odo-chip-slot`, `FLAG_LEGEND_PX` = `--odo-flag-legend`, `INNER_PAD_PX / 2` = `--odo-inner-pad`, `EASE_ENTER` = `--odo-ease-enter`.
- **R7.** `toothMarks` dihitung sekali per gigi per render (`buildArchChart`); gigi hilang untuk garis gusi memakai hasil yang sama. Entri dikelompokkan per gigi sekali (sebelumnya `entries.filter` per gigi).
- **R8.** Pendengar `keydown`/`pointerdown` global tingkat modul di `odontogram-pills.tsx` dipertahankan (perilaku eksperimen) dan dijelaskan di komentarnya.
- **Lain.** `morph-path.tsx` dan `use-sliding-indicator.ts` memakai `prefersReducedMotion` dan konstanta dari `odontogram-transition.ts` (duplikat dihapus; cabang reduced-motion tetap, menunggu P1). `dentition.ts`: `tooth >= 51` → `toothInfo().primary`, ternary bersarang → fungsi `modeFor`. `odontogram-marks.ts`: kode kondisi `missing/extracted/root_remnant/root_canal_treatment` menjadi konstanta. `tooth-detail-scale.tsx`: pengukuran dipecah menjadi `measureFit` dan `hiddenLevels`, tanpa ternary bersarang. `tooth-icons.tsx`: `style={{fill, fillOpacity}}` → `--condition-color` + `.odo-icon-fill`.

### Berkas lama yang dihapus

Tidak ada. Berkas lama (`tooth-art.tsx`, `odontogram-arch.tsx`, `arch-gum-lines.tsx`) tetap ada dengan isi yang lebih kecil; empat berkas mati odontogram lama dihapus E2 (D-254), bukan E1.

### Perubahan test

Hanya jalur impor, tanpa mengubah harapan:

| Berkas test | Lama | Baru |
|---|---|---|
| `odontogram-geometry-golden.test.tsx` | `archScale` dari `odontogram-arch` | dari `arch-layout` |

Test baru: `arch-layout.test.tsx` (6 kasus). Judul diawali `MT-T12.5-03`.

### Bukti

- **Merah.** `arch-layout.test.tsx` ditulis dulu dan gagal karena `arch-layout` belum ada: `Error: Cannot find package '@/components/odontogram/arch-layout' …`, `Test Files 1 failed`. Log `storage/logs/orca/m12-e1/mt-03-red.log`.
- **Hijau.** `npx vitest run resources/js/components/odontogram`: 14 berkas, 71 kasus lulus (golden 312 geometri, `arch-layout` 6 kasus, `arch-gum-lines`, `tooth-detail-lines`, `periodontal-data`, dan lainnya). `npm run types:check`, `npm run build` (CSS berisi `h-(--odo-chip-slot)`, `md:px-(--odo-inner-pad)`, `md:pl-(--odo-flag-legend)`, `gap-(--odo-flag-dot-gap)`, `.z-1`, `.z-2`, `.odo-icon-fill`), `npx vp check resources/js/components/odontogram resources/css`, dan `git diff --check HEAD` bersih. Log `mt-03-vitest.log`.
- **Bukti tanpa perubahan visual.** Tangkapan layar tidak bisa diambil di jalur ini (halaman baru butuh E2). Pengganti: perbandingan HTML hasil render sebelum dan sesudah pemecahan, memakai test sementara (tidak di-commit; salinan `storage/logs/orca/m12-e1/render-snapshot.test.tsx.txt`). Hasil: 150 render `ToothArt` (5 gigi × 3 tampak × 2 arah × presence/tanda/kanal/detail+gusi+poket+angka) **identik byte demi byte**; 56 render `OdontogramArch` (3 mode × 3 rahang × 3 lapisan × dengan/tanpa data, plus fokus kiri/kanan) identik setelah memetakan hanya penggantian nama kelas yang disengaja di atas.
- **Larangan.** `rg` pada berkas E1 non-test: nol hex, nol `EXP-`/`R<angka>`/`img-`, nol `console.`/`TODO`/`text-white`/`any`, nol ukuran piksel arbitrer (`[Npx]`, `text-[…]`, `z-[…]`), nol `rgb(`. Sisa yang disengaja menunggu keputusan user: `<label>` radio pada `odontogram-pills.tsx` dan `odontogram-jaw-switch.tsx` serta `<button>` gigi pada `arch-tooth.tsx` (P7); `style=` hasil hitung pada `arch-tooth.tsx`, `arch-gum-lines.tsx`, `odontogram-arch.tsx`, `tooth-art-body.tsx` (`--odo-region-opacity`), `tooth-detail-scale.tsx` (`strokeWidth`), `tooth-icons.tsx` dan `arch-tooth-chip.tsx` (`--condition-color`), `tooth-art.tsx` (lewat props) (P2).
- **Ukuran komponen.** Semua fungsi ≤ ±80 baris kecuali `OdontogramArch` (86 baris, 16 di antaranya destrukturisasi props; badan 70 baris) dan `ArchGumLines` (82 baris).

### Deviasi dari desain §2.3 dan usulan

1. §2.3 meminta `window.innerWidth < 768` diganti patokan `hooks/use-is-phone.ts`. `PHONE_QUERY` di sana tidak diekspor dan folder `hooks/` bukan milik E1, jadi dipakai konstanta `PHONE_BREAKPOINT_PX = 768` dengan komentar rujukan (perilaku sama). Usul: bila `PHONE_QUERY` diekspor oleh pemiliknya, E1 cukup memakainya.
2. Legenda Plak/Perdarahan/Pus tampil dua kali dengan markup berbeda (desktop: label lalu titik; ponsel: titik lalu label). Disatukan datanya (`FLAG_ROWS`) tetapi tetap dua varian (`FlagLegend`, `FlagLegendInline`) agar DOM tidak berubah. Hal yang sama untuk `RowCaption` dan `RowCaptionMobile`.
3. Kondisi mati dihapus di `use-arch-flip.ts`: `Math.abs(previous.width - box.width) < 2` sesudah early return yang sama tidak mungkin benar.
4. Token tambahan di luar daftar §3: `--odo-flag-dot-gap` (3px, dulu `gap-[3px]`) dan kelas `.odo-icon-fill`.
5. `periodontal-data.ts` (konstanta jumlah gigi per kuadran di `clinicalToothOrder`) dan `periodontal-path.ts` tidak diubah; usulan terpisah bila dianggap perlu.

### Kebutuhan dokumen (T12.8)

- `design/02-design-tokens.md`: token warna gigi (14 nama di atas), `--odo-text-label` 13px, token ukuran grafik (`--odo-stack-gap`, `--odo-midline-pad`, `--odo-chip-slot`, `--odo-flag-legend`, `--odo-inner-pad`, `--odo-flag-dot-gap`), `.odo-icon-fill`.
- `design/04-components.md` §12: grafik rahang (dua tampak, chip, baris titik), legenda titik, pil.
- `08-testing.md`: acuan golden `odontogram-geometry.golden.ndjson.gz` dan test kesamaan TS ↔ CSS `arch-layout.test.tsx`.
- `06-code-style.md` §C2/§C6: pengecualian `style` variabel CSS `--odo-*`, `<button>` gigi dan radio native, nilai kelas dari token (menunggu P2/P7).
- `11-glossary.md`: kolom gigi, slot chip, baris titik, garis gusi, dasar poket.

### Keputusan user D-261 dan hasil F2 (akhir sesi 3)

- **D-261 (info orchestrator, `staging` `c4794f4`).** P1 (reduced-motion diterapkan pada odontogram, mengecualikan D-240 butir 1 khusus odontogram), P2 (`style` variabel CSS `--odo-*` hasil hitung diizinkan), P6 (test golden sah untuk refaktor murni) dan P7 (pil radio, pengalih rahang, tombol gigi tetap native) disetujui sesuai rekomendasi. Pekerjaan E1 tidak berubah karena sudah mengikuti perilaku eksperimen. Kebutuhan dokumen T12.8: `06-code-style.md` §C2/§C6 (pengecualian `style` variabel CSS `--odo-*`, `<button>` gigi dan radio native odontogram), `design/04-components.md` §12, `08-testing.md` (acuan golden).
- **F2 penuh** (kunci `/tmp/toothfairy-f2.lock`, log `storage/logs/orca/m12-e1/f2-full.log`, `f2-pest.log`, `f2-queue-serial.log`):
  - `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse --memory-limit=1G` 0 galat.
  - Pest paralel (`-c phpunit.lane.xml`, Unit+Feature+Browser): 5.728 tes, 5.726 lulus, 2 gagal, keduanya timeout browser di `StaffQueueShowTest` (halaman antrean, bukan odontogram) saat beban paralel; dijalankan ulang serial: 16 dari 16 lulus. Percobaan pertama gagal seluruhnya karena nama database lane di `phpunit.lane.xml` salah tulis (`wtm12e1`, seharusnya `wt_m12e1`); itu kesalahan perintah, bukan kode, dan sudah diulang dengan nama yang benar.
  - Pest Concurrency (serial, `phpunit.xml`) lulus.
  - `npm run types:check` lulus; `npm run test` 173 berkas, 1.239 kasus lulus.
  - `npm run check` keluar 1 hanya karena dua peringatan di luar E1 (`whatsapp-service/src/server.ts:108` `Buffer`, `whatsapp-service/src/whatsapp-connection.ts:397` `NodeJS.Timeout`), sama dengan catatan MT-T12.5-02a; 0 galat; `npx vp check resources/js/components/odontogram resources/css` bersih.
- Flaky pada beban paralel yang lulus bila dijalankan sendiri: `odontogram-panel.test.tsx` dan `tooth-condition-dialog.test.tsx` (milik E2/lama, batas 5 detik) serta `lib/design-tokens.test.tsx` saat Vitest dijalankan bersama proses lain.
