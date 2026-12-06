# Laporan putaran rapikan peta migrasi (setelah perbaikan R1–R4)

| Kunci | Isi |
|---|---|
| Cakupan | Butir a–e dari spec rapikan: P02-028, OQ-47/OQ-56, `.npmrc`, pemilik `ConsentType`/`AccountStatus`, pemeriksaan silang 11 peta |
| Berkas yang diubah | 11 berkas `peta-migrasi-*.md` (hanya baris terkait butir a–e) dan laporan ini |
| Bukti git | Hash dan `git show --stat` ada di `worker_done`. Commit memakai identitas `git config` user, tanpa trailer. |

## 1. Bukti baca

| Bahan | Fakta |
|---|---|
| `spec-umum.md` (perbaikan-peta) | §5 melarang trailer `Co-Authored-By`, push, rebase, amend dan test/build. §3.3 R-d: jawaban user ditulis sebagai "sesuai D-473 (12.x)" di kolom Catatan. |
| `AGENTS.md` | §4: commit hanya atas nama user (D-22); `.env` tidak dibaca atau disalin; §7: worker penulis bekerja di workspace Orca. |
| `SOUL.md` | A1: yang belum dicek ditulis `[VERIFIKASI]`, jangan mengarang. |
| `kontrak-struktur.md` | §3 daftar berkas tujuan (tidak ada `_root/glossary.md`); §5: teks persetujuan berversi milik domain 11, persetujuan saat daftar/login dan tabel `users` milik 01. |
| `rencana-disetujui.md` | Peta diperiksa sebelum dipakai B dan C menulis dokumen akhir; glosarium dilebur ke domain pemilik. |
| `spec-peta-umum.md` | Ragu `Ya` hanya untuk yang butuh keputusan; `BERLAKU-SEBAGIAN` wajib menyebut butir. |
| Laporan R1 | Daftar nama bagian non-domain kanonik ada di bagian "Nama bagian non-domain untuk penyelarasan" (01, 02, 03, 04, 06, 07, 08, 09). |
| Laporan R2 | Keputusan A: "keputusan & alasan" di berkas umum dipakai sebagai bagian `§Keputusan & alasan`; `06-testing.md §Konvensi (factory & data)` dipakai untuk factory. |
| Laporan R3 | Putusan struktur A: nilai dan label enum milik spec domain; `09-open-items.md` memakai satu §OQ. |
| Laporan R4 | Dua Ragu tersisa: P11-DL2-453 (OQ-47) dan P11-DL2-465 (OQ-56). P10-801, P10-103 dan P10-218 ditandai di luar cakupan R4 dan diserahkan ke putaran ini. |
| `HANDOFF-ORCHESTRATOR-DOCS.md` §3 | D-473 butir 12.23: pemeriksaan teknis dugaan dilakukan di pekerjaan terpisah, hasil dicatat di dokumen. Baris 294 memuat daftar putaran rapikan a–f. |
| `hasil-bagian-7-12.md` §12.23 | Pilihan final A; pengecualian hanya P06-192 dan P06-195 (menunggu sesi WhatsApp, kini D-478). |
| `project_doc/10-decision-log.md` | OQ-47 (baris 565) dan OQ-56 (baris 574) memuat catatan jawaban sebagian (D-276, D-278, D-279, D-289, D-290). D-405 (baris 417) hanya mengatur perampingan test Browser. D-196 (f) menyebut `.npmrc` akar `ignore-scripts=true`. |

## 2. Butir a — P02-028

| No | Perubahan | Alasan dan bukti |
|---|---|---|
| P02-028 (peta p02) | Tujuan ditambah `09-open-items.md §OQ` (label `[VERIFIKASI]` nama paket dan langkah Pest Browser/Playwright yang belum tertutup, diperiksa di pekerjaan terpisah). Catatan: "Sesuai D-473 (12.23)". Ragu `Ya: menunggu user` → `Tidak`. Ringkasan angka p02 diubah Ragu 1 → 0 dan bagian "Ragu" menjadi "Tidak ada". | Pola sama dengan P06-090/P06-140/P06-161/P11-DL2-055 yang memakai 12.23: pemeriksaan di pekerjaan terpisah, hasil dicatat sementara di `09-open-items.md`. Jawaban user: `hasil-bagian-7-12.md` §12.23 pilihan A. |

## 3. Butir b — OQ-47 dan OQ-56 (peta p11)

Pemeriksaan hanya membaca (kode di workspace ini, cabang `docs/project-doc-update`, 6 Des 2026). Tidak ada berkas kode yang dijalankan atau diubah.

### P11-DL2-453 — OQ-47 (a, b, d–g)

Tindakan tetap PINDAH ke `09-open-items.md §OQ` (nomor OQ-47 tetap). Sub-butir (c) sudah diselesaikan di baris P11-DL2-454. Semua sub-butir yang tersisa terbukti masih ada di kode. Ragu `Ya` → `Tidak`; bukti ditulis di kolom Catatan selisih kode.

| Sub-butir | Keadaan | Bukti |
|---|---|---|
| (a) dua gaya angka kartu | Masih terbuka | `resources/js/pages/staff/dashboard.tsx:127` memakai `text-3xl font-semibold`; `resources/js/components/queue/queue-columns.tsx:15` memakai `text-2xl font-bold` |
| (b) pil odontogram 32px | Masih terbuka | `resources/js/components/odontogram/odontogram-pills.tsx:31` `lg:h-8` |
| (c) bentuk props paginasi | Terjawab (baris 454) | D-265, D-267 (c) dan D-289 |
| (d) `singlePage()` hanya dipakai test | Masih terbuka; satu butir dengan OQ-56 (f) | `resources/js/components/paginated.ts:33`; pemakai hanya `resources/js/components/patients/patient-tab-content.test.tsx:16` |
| (e) layanan WhatsApp dipanggil setiap halaman | Masih terbuka | `app/Http/Controllers/Admin/WhatsappConnectionController.php:22-23` (komentar: dihubungi tiap halaman dibuka, tanpa cache) |
| (f) cabang tidak ikut dicari di `admin/doctors` | Masih terbuka | `app/Actions/Admin/ListDoctors.php:31` pencarian hanya `user.name` dan `display_name` |
| (g) "Akun" aktif hanya di `/settings/profile` | Masih terbuka | `resources/js/layouts/patient/patient-bottom-nav.tsx:36` dan `:54-57` (tanpa `activePrefixes` untuk Akun) |

### P11-DL2-465 — OQ-56

Campuran, jadi tindakan PINDAH → **PECAH**. Status: `OQ-TERBUKA` untuk (f), (g) `use-data-table-selection` dan sisa (k); butir lain `OQ-TERJAWAB` (oleh D-278, D-279, D-290). Tujuan: `09-open-items.md §OQ` hanya untuk yang masih terbuka; butir terjawab tidak dibawa. Ragu `Ya` → `Tidak`. Ringkasan angka p11: PINDAH 161 → 160, PECAH 236 → 237.

| Sub-butir | Keadaan | Bukti |
|---|---|---|
| (a) relasi `rescheduledAppointment()` | Terjawab, dibatalkan D-279 (relasi dipertahankan) | `app/Models/Appointment.php:65` |
| (b) kunci ganda `branch_ids` | Terjawab D-278 (5b) | `lang/id/validation.php:283-284` tinggal satu pasang kunci |
| (c) batas login tertulis `5` | Terjawab D-278 (5c) | `config/clinic.php:26` `login_attempts_per_minute` |
| (d) `VITE_APP_NAME` | Terjawab D-278 (5d) | tidak ada di `.env.example` (hanya dicari namanya, nilai `.env` tidak dibaca) |
| (e) `playwright` di dependencies | Terjawab D-278 (5e) | `package.json:62` berada setelah `devDependencies` (baris 55) |
| (f) pembantu test di folder komponen | **Masih terbuka** | `resources/js/components/appointments/approval-table-harness.tsx` dan `resources/js/components/ui/empty-table-expectation.ts` masih ada; `singlePage` lihat OQ-47 (d) |
| (g) nama test seeder | Terjawab D-278 (5g) | `tests/Feature/Database/NearNowScheduleSeederTest.php` |
| (g) `use-data-table-selection.test.tsx` | **Masih terbuka** | `resources/js/components/data-table/use-data-table-selection.test.tsx` ada, modul `use-data-table-selection` tidak ada di folder itu |
| (h) teks 12 bulan | Terjawab D-278 (2) | `resources/js/components/booking/date-strip.tsx:206` memakai `horizon_months` |
| (i) nama klinik | Terjawab D-278 (3) | `resources/js/app.tsx:7-9` nama dari `APP_NAME` |
| (j) komentar usang | Terjawab D-278 (5j) | komentar di `odontogram-options.ts` sudah contoh label baru |
| (k) sel `TableEmpty`, `user-table.tsx` 233 baris | Terjawab D-290 dan kode | `resources/js/components/ui/table.tsx:50` `max-md:block`; `user-table.tsx` kini 51 baris |
| (k) sisa: tab status 40px di 390px, pelonggaran lebar delegasi jalur E, tombol urut judul 32px | **Tidak bisa dipastikan** | tidak ditemukan bukti di kode dalam pembacaan ini. Ditulis tetap terbuka dengan `[VERIFIKASI]` di Catatan selisih kode, tidak ditebak "selesai". |

D-405 hanya mengatur perampingan test Browser (`tests/Browser`) dan tidak menutup butir (f) atau (g).

## 4. Butir c — P10-DL1-801 (`.npmrc` `ignore-scripts`)

| Pemeriksaan | Hasil |
|---|---|
| `.npmrc` akar repo | Ada, satu baris `ignore-scripts=true` (`.npmrc:1`). Berkas ini yang dibaca; `.env` tidak dibuka. |
| `whatsapp-service/.npmrc` | Tidak ada. |
| Pemasangan service | Memakai `--ignore-scripts` eksplisit: `.github/workflows/tests.yml:70`; `project_doc/02-trd.md` baris 222 dan 283. |
| Unduhan browser | `.github/workflows/tests.yml:347` menyebut `.npmrc` akar `ignore-scripts=true`, sehingga `playwright install` dijalankan sendiri. |

Perubahan pada baris P10-DL1-801:

- Tindakan `TIDAK-DISALIN` → `PECAH`.
- Tujuan: `07-environments.md §Lokal` (aturan `.npmrc` `ignore-scripts=true`, sama dengan P05-020), ditautkan dari `05-code-style.md §Node.js` (aturan instalasi paket).
- Hasil analisis allow-scripts tetap riwayat dan tidak dibawa.
- Status `PROSES` → `BERLAKU-SEBAGIAN`.
- Catatan selisih kode memuat bukti di atas dan satu `[VERIFIKASI]`: apakah npm memakai `.npmrc` akar untuk perintah di `whatsapp-service/` tidak diuji (tidak ada perintah npm yang dijalankan).
- p10: TIDAK-DISALIN 129 → 128, PECAH 603 → 604; baris daftar "TIDAK-DISALIN" untuk P10-DL1-801 dihapus.

## 5. Butir d — pemilik `ConsentType` dan `AccountStatus`

| Istilah | p09 | p10 sebelum | Hasil |
|---|---|---|---|
| `ConsentType` (P09-290, P10-DL1-103) | `domains/11-admin-settings/spec.md §6` | sama | Sudah sama. Pemilik tunggal = 11 (kolom `consent_texts.consent_type`; kontrak §5 menyebut teks persetujuan berversi milik 11, bukan 01). Domain 01 menautkan. Hanya catatan penegasan yang ditambah di kedua baris. |
| `AccountStatus` (P09-276, P10-DL1-218) | `domains/01-auth-account/spec.md §6` | `domains/02-access-organization/spec.md §6` | Berbeda → disamakan ke **01**. Alasan: kolom `users.account_status` ada di tabel `users` yang dimiliki 01 (kontrak §5, P05-127; p09 sudah 01). P10-DL1-218 sekarang: definisi nilai/label di `domains/01-auth-account/spec.md §6`; D-77 ke `domains/02-access-organization/spec.md §7`; badge kolom Status di `domains/02-access-organization/ui.md §3` dengan tautan ke 01. Catatan di P09-276 ikut diperbarui. |

Catatan: ini mengikuti aturan A (nilai dan label enum di spec domain pemilik; domain lain menautkan). Pengelolaan halaman `admin/users` tetap di 02.

## 6. Butir e — pemeriksaan silang 11 peta

### 6.1 Angka akhir (sebelum → sesudah putaran ini)

Perintah (dijalankan di `project_doc_update/_proses/`; sebelum = `git show HEAD:project_doc_update/_proses/<peta>`):

```sh
# satuan: baris tabel peta (10 kolom, kolom 4 = Tindakan)
grep -E '^\| P[0-9a-zA-Z-]+-[0-9]+[a-z]? \|' "$f" | awk -F' \\| ' '$4 ~ /^(PINDAH|GABUNG|PECAH|TIDAK-DISALIN)/ {n++}
  $4 ~ /^TIDAK-DISALIN/ {td++}  $5 ~ /TANPA-TEMPAT/ {tt++}
  {r=$10; sub(/ \|$/,"",r); if (r!="Tidak" && r!="Ragu: Tidak") ra++}
  END {print n, td, tt, ra}'
```

| Peta | Satuan | TANPA-TEMPAT | Ragu `Ya` | TIDAK-DISALIN |
|---|---:|---:|---:|---:|
| p01 | 274 → 274 | 0 → 0 | 0 → 0 | 43 → 43 |
| p02 | 126 → 126 | 0 → 0 | 1 → 0 | 21 → 21 |
| p03 | 170 → 170 | 0 → 0 | 0 → 0 | 20 → 20 |
| p04 | 145 → 145 | 0 → 0 | 0 → 0 | 7 → 7 |
| p05 | 356 → 356 | 0 → 0 | 0 → 0 | 13 → 13 |
| p06 | 255 → 255 | 0 → 0 | 0 → 0 (3 baris memakai format "Ragu: Tidak. …", kini diseragamkan) | 29 → 29 |
| p07 | 263 → 263 | 0 → 0 | 0 → 0 | 61 → 61 |
| p08 | 143 → 143 | 0 → 0 | 0 → 0 | 9 → 9 |
| p09 | 397 → 397 | 0 → 0 | 0 → 0 | 9 → 9 |
| p10 | 845 → 845 | 0 → 0 | 0 → 0 | 129 → 128 |
| p11 | 515 → 515 | 0 → 0 | 2 → 0 | 101 → 101 |
| Jumlah | 3.489 | 0 | 0 | 441 → 440 |

Satuan sama dengan angka di laporan R1–R4 (p01 274, p02 126, p03 170, p04 145, p05 356, p06 255, p07 263, p08 143, p09 397, p10 845, p11 515). Ringkasan angka di kepala peta p02, p06, p10 dan p11 diperbarui sesuai angka di atas; p01, p03–p05, p07–p09 sudah cocok.

TANPA-TEMPAT = 0 di semua peta. Ragu `Ya` = 0 di semua peta, dan tidak ada butir "menunggu user" yang tersisa (`grep -n "Ya: menunggu\|menunggu sesi WhatsApp"` kosong).

### 6.2 Nama bagian berkas non-domain

Pencarian dilakukan dengan skrip baca (daftar `§nama` per berkas non-domain di seluruh kolom, dibandingkan dengan daftar kanonik R1). Variasi yang ditemukan dan diseragamkan (hanya nama bagian; berkas tujuan tidak berubah):

| Variasi lama | Dipakai | Jumlah | Peta |
|---|---|---:|---|
| `01-product.md §Non-goal`, `§Ruang lingkup` | `§Ruang lingkup/non-goal` | 16 | p01 (13), p05 (3) |
| `01-product.md §Halaman pertama per peran` | `§Peran ringkas` | 1 | p03 |
| `01-product.md §Pemulihan sandi` | `§Ruang lingkup/non-goal` | 1 | p04 |
| `02-architecture.md §Alur request Inertia`, `§Flash Inertia` | `§Alur request` | 2 | p08, p09 |
| `02-architecture.md §Struktur folder dan props bersama` | `§Struktur folder (props bersama)` | 1 | p08 |
| `02-architecture.md §Alur request, polling, scheduler, queue` | `§Alur request, §Polling, §Scheduler, §Queue` | 15 | p10 |
| `02-architecture.md §Arsitektur` (nama tidak ada di kontrak) | per baris: `§Lapisan` (121, 153, 154, 155, 321, 350), `§Stack` (163, 198, 261, 284, 340, 347, 358, 365, 368, 397), `§Polling` (351, 398), `§Scheduler` (377), `§Struktur folder` (339) | 20 | p11 |
| `03-data-model.md §Tipe data dan enum` | `§Aturan DB umum (tipe data dan enum)` | 1 | p09 |
| `04-security-privacy.md §Autentikasi` | `§Auth` | 1 | p06 |
| `04-security-privacy.md §Otorisasi` | `§Otorisasi berlapis` | 14 | p03 (1), p04 (4), p06 (1), p09 (1), p10 (7) |
| `04-security-privacy.md §Privasi OTP/di layar/klinis/medis` | `§Privasi (OTP)`, `(di layar)`, `(klinis)`, `(medis)` | 7 | p08 (5), p09 (2) |
| `04-security-privacy.md §Audit dan privasi`, `§Auth dan privasi` | `§Audit dan §Privasi`, `§Auth dan §Privasi` | 2 | p08 |
| `04-security-privacy.md §Otorisasi berlapis, privasi, file, audit, secret` | `§Otorisasi berlapis, §Privasi, §File, §Audit, §Secret` | 7 | p10 |
| `04-security-privacy.md §Kontrol keamanan dan privasi` (nama tidak ada di kontrak) | per baris: `§Privasi` (024, 337, 350, 359, 400), `§Audit` (031, 099, 402), `§Auth` (285, 341, 346, 399), `§File` (074), `§Otorisasi berlapis` (267) | 14 | p11 |
| `06-testing.md §Konfigurasi` | `§Cara menjalankan` (P06-005, 006, 007) dan `§Konvensi` (P06-008) | 5 | p06 |
| `06-testing.md §Factory & data`, `§Level test`, `§Pola Concurrency` | `§Konvensi (factory & data)`, `§Level`, `§Level (Concurrency)` | 3 | p06 |
| `06-testing.md §Pola Data Table`, `§Pola Vitest Data Table`, `§Pola toast` | `§Konvensi (Data Table)`, `§Konvensi (Vitest Data Table)`, `§Konvensi (pola toast)` | 4 | p06 (2), p09 (2) |
| `06-testing.md §Pemeriksaan token dan font`, `§Pemeriksaan aksesibilitas`, `§Navigasi dan akses keyboard`, `§Lebar uji tampilan` | `§Konvensi (pemeriksaan token dan font)`, `§Konvensi (pemeriksaan aksesibilitas)`, `§Pola Browser (navigasi dan akses keyboard)`, `§Pola Browser (lebar uji tampilan)` | 11 | p08 (8), p09 (3) |
| `06-testing.md §Strategi dan cara menjalankan`, `§CI dan cara menjalankan` | dengan `§` pada tiap nama | 2 | p02 |
| `06-testing.md §Strategi, level dan pola Browser`, `§Strategi, level, konvensi, pola Browser, CI, cara menjalankan` | dengan `§` pada tiap nama | 35 | p10 (16), p11 (19) |
| `07-environments.md §2.3`, `§WhatsApp` | `§Lokal (WhatsApp)` | 2 | p06 |
| `07-environments.md §Lokal, Docker staging, CI GitHub, .env`, `§Lokal, staging dan CI GitHub` | dengan `§` pada tiap nama | 29 | p10 (13), p11 (16) |
| `08-roadmap-status.md §Ditunda` | `§Yang ditunda` | 6 | p06 |
| `09-open-items.md §Hal terbuka` | `§OQ` | 5 | p06 (4), p07 (1) |

Catatan:

- `07-environments.md §Produksi (sebelum data nyata)` sudah seragam di semua peta (pencarian tidak menemukan variasi), jadi tidak ada yang diganti.
- Pemetaan `§Arsitektur` dan `§Kontrol keamanan dan privasi` ke nama kanonik adalah penilaian saya per baris menurut isi Ringkasan (bukan mengubah berkas tujuan). A dapat menukar nama bagian bila tidak setuju; baris dan No tercantum di atas.
- Pemetaan `§Konfigurasi`, `§Pemeriksaan …`, `§Navigasi …` dan `§Lebar …` dari p06/p08/p09 ke `§Konvensi`/`§Pola Browser`/`§Cara menjalankan` juga penilaian nama bagian saja.
- Nama bagian yang tidak punya daftar kanonik (`05-code-style.md`, berkas di `design/`, `_root/*`, `README.md`) dibiarkan: p05 memakai label A/B/C kit (mis. `§Laravel (…)`, `§React (…)`), p08/p09/p11 memakai sub-judul deskriptif. Ini dilaporkan, tidak diubah.
- Kolom TIDAK-DISALIN: p07 dan p11 memakai `—` di kolom Tujuan, kini `-` (61 + 101 baris), sama dengan p01–p06, p08–p10. p06 memakai awalan "Ragu: Tidak" di 252 baris, kini `Tidak`; tiga baris dengan catatan di kolom Ragu (P06-003, P06-007, P06-008) catatannya dipindah ke kolom Catatan selisih kode.
- p06 ringkasan angka menyebut "Ragu: Ya 6, Ragu: Tidak 249"; sebenarnya 0 dan 255. Sudah diperbaiki.

### 6.3 Path tujuan di luar kontrak §3

Skrip mengambil semua path dari kolom Tujuan (dan semua kolom untuk `domains/…`, `design/…`, `_root/…`) lalu membandingkan dengan daftar berkas kontrak §3 (termasuk lima berkas `design/04-components/` dan README-nya). Hasil: **tidak ada** path tujuan di luar kontrak. `_root/glossary.md` dan `design/04-components.md` tidak lagi muncul sebagai tujuan. Tiga nama (`design/01-reference-analysis.md`, `design/05-booking-flow.md`, `design/06-screens.md`) hanya muncul di p08 sebagai sumber lama, bukan tujuan, dan nama `*-catatan.md` di p06 adalah nama berkas microtask yang tidak dibawa.

## 7. Ragu yang tersisa

Tidak ada (Ragu `Ya` = 0 di 11 peta). Hal yang tetap terbuka bukan Ragu pemetaan:

- Sisa (k) OQ-56 (tab status 40px di 390px, pelonggaran lebar delegasi jalur E, tombol urut judul 32px) ditulis terbuka dengan `[VERIFIKASI]` di P11-DL2-465.
- `[VERIFIKASI]` pada P10-DL1-801: apakah npm membaca `.npmrc` akar di `whatsapp-service/`.
- Pemeriksaan teknis dugaan (butir 12.23, termasuk P02-028) dikerjakan di pekerjaan terpisah.

## 8. Di luar cakupan

- Nama bagian pada `05-code-style.md`, `design/*`, `_root/*` dan `README.md` yang bervariasi tidak diseragamkan karena kontrak dan R1 tidak memberi daftar nama.
- T-13 R4 (kolom "Alasan singkat" yang masih "alasan tidak tertulis") tetap dibiarkan sesuai keputusan A.
- Risiko berkas tujuan lebih dari 50 KB sudah dicatat di laporan R1–R4; keputusan pemecahan ada pada A.
- Tidak ada perubahan pada kode, `project_doc/`, atau berkas lain. Tidak ada test, build atau perintah npm yang dijalankan.
