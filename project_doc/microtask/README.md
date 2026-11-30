# Microtask — Pecahan kerja M0–M13

Folder ini memecah **seluruh** tiket di [`09-implementation-plan.md`](../09-implementation-plan.md) (milestone M0–M13) menjadi microtask: potongan kerja kecil yang bisa dikerjakan **satu agent dalam satu sesi pendek** dan bisa dicek hasilnya.

Microtask **tidak menambah** pekerjaan. Setiap langkah diambil dari dokumen yang dirujuk. Bila microtask dan dokumen sumber berbeda, **dokumen sumber yang benar**; laporkan perbedaannya ke orchestrator.

Dibuat 6 November 2026; diselaraskan dengan keputusan D-21..D-33 pada hari yang sama; diperbaiki D-34..D-38 (7 Nov 2026). Total terkini **288 baris microtask** pada indeks §6 (M0–M13) untuk **120 tiket** (nilai unik kolom Tiket di indeks) (D-36 memecah T7.5 menjadi MT-T7.5-01 backend dan MT-T7.5-02 tampilan; D-37 menambah MT-T0.4-03 Vitest; DL-57 menambah MT-T1.10-01/02 perbaikan pasca-M1; DL-58 menambah MT-T7.6-01 perintah `app:whatsapp-setup`; DL-59 menambah MT-T8.6-01..08 perbaikan pasca-M8; D-233 menambah MT-T8.6-09 seeder uji jadwal dan sesi; D-235 menambah MT-T8.6-10 minggu penuh pada seeder itu; D-240 menambah MT-T10.0-01..03; D-241/D-242 menambah MT-T10.1-01..MT-T10.8-01 dan MT-T11.1-01..MT-T11.9-01; D-250 menambah MT-T11.8-01..03; D-251 menambah tiket T11.10 dengan MT-T11.10-01..06; D-252..D-256 menambah M12, MT-T12.1-01..MT-T12.8c-01; D-265 menambah MT-T13.1-01..MT-T13.7-01; D-271, D-273, dan D-274 menambah MT-T13.8-01..MT-T13.11-01, tercatat di catatan jalur H–L (`jalur/m13-h-catatan.md` … `m13-l-catatan.md`), tidak di `m13-fase-4.md`). Nomor yang dihapus tidak dipakai ulang: MT-T0.7-06, MT-T8.5-01, MT-T8.5-02 (tiket T8.5) — dihapus (D-26).

## 1. Cara pakai

1. Orchestrator memilih microtask **pertama** di indeks (§6) yang belum selesai dan tidak terblokir.
2. Spec worker memuat ID microtask + aturan wajib dari [`../../HANDOFF.md`](../../HANDOFF.md) §5.
3. Worker membaca, berurutan:
   - [`../../SOUL.md`](../../SOUL.md) dan [`../../AGENTS.md`](../../AGENTS.md);
   - aturan eksekusi tiket di [`09-implementation-plan.md`](../09-implementation-plan.md) §0;
   - semua dokumen di baris **Baca dulu** microtask itu.
4. Worker mengerjakan **hanya** microtask itu, lalu melapor dengan bukti di baris **Bukti selesai**.
5. Orchestrator mencocokkan bukti, lalu lanjut ke microtask berikutnya.

Satu tiket selesai bila semua microtask-nya selesai **dan** kolom Test/Bukti tiket di plan terpenuhi.

## 2. Format satu microtask

Setiap microtask di file `mX-*.md` memakai susunan tetap:

| Baris | Isi |
|---|---|
| Judul `### MT-Tx.y-NN — …` | ID unik + judul singkat |
| **Tiket induk** | Nomor tiket di plan |
| **Requirement / TC** | ID PRD (AUTH-, BOOK-, …), TC-xx, D-xx/DL-xx/OQ-xx terkait |
| **Baca dulu** | Path dokumen + bagian (§) yang wajib dibaca |
| **Pekerjaan** | Langkah konkret dan kecil |
| **File boleh diubah/dibuat** | Path dari dokumen. `*` = beberapa file dalam folder itu. Tanda "terkait" = file yang langsung dibutuhkan langkah; bila ragu, tanya |
| **Bergantung pada** | Microtask yang harus selesai lebih dulu |
| **Bukti selesai** | Test/perintah/pemeriksaan dari plan, `08-testing.md`, dan F2 |
| **Blokir** | Status (§5) + alasan |

Skema ID: `MT-<tiket>-<urut 2 digit>`, contoh `MT-T0.1-01`, `MT-T9.3a-02`. Urutan di dalam satu tiket mengikuti angka urut.

Singkatan yang dipakai di baris **Bukti selesai**:

- **F2 hijau** = semua perintah [`06-code-style.md`](../06-code-style.md) §F2 lulus (Pint, Larastan, `php artisan test`, `npm run check`, `npm run types:check`, `npm run test` (Vitest [D-37]), serta `npm --prefix whatsapp-service run typecheck` dan `npm --prefix whatsapp-service test` bila menyentuh service). Hasil dilaporkan apa adanya; test gagal = gagal.
- **Cek UI standar** = untuk halaman/komponen:
  - hanya token dari [`design/02-design-tokens.md`](../design/02-design-tokens.md) (tanpa hex/ukuran mentah, tanpa `dark:`);
  - dicek di lebar 390 / 768 / 1440px tanpa scroll horizontal;
  - fokus keyboard terlihat, kontras dan label sesuai [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §5;
  - satu tombol utama, state memuat/kosong/galat ([`design/04-components.md`](../design/04-components.md) §10), checklist UI [`06-code-style.md`](../06-code-style.md) §F3.

## 3. Aturan yang berlaku untuk setiap microtask

Tidak diulang di tiap microtask:

1. **TDD wajib** [D-36] (plan §0 butir 3, [`08-testing.md`](../08-testing.md) §0): langkah "Tulis test" **selalu dikerjakan pertama**, apa pun urutan penulisannya di microtask; jalankan dan pastikan merah karena fitur belum ada; baru implementasi sampai hijau. Harapan test diambil dari PRD/acceptance criteria/TC/dokumen, **bukan** dari perilaku kode. Dilarang mengubah harapan test agar cocok dengan kode — bila dokumen keliru atau tidak jelas, berhenti dan lapor. Bukti selesai selalu menyebut bahwa test sempat merah. Jenis test pertama: migration → test skema; backend → Feature; komponen/hook React → Vitest [D-37]; halaman → Browser + Feature (08 §0). Tidak ada pengecualian.
2. Nama dari [`11-glossary.md`](../11-glossary.md); schema dari [`05-backend-schema.md`](../05-backend-schema.md); gaya kode dari [`06-code-style.md`](../06-code-style.md).
3. Cek [`10-decision-log.md`](../10-decision-log.md): usulan berstatus **Diusulkan** yang menyentuh microtask → berhenti dan tanya.
4. Hal bertanda `[VERIFIKASI]` dicek saat itu juga; hasilnya ditulis ke dokumen yang disebut di microtask.
5. Bila kontrak berubah (schema, route, enum, permission), perbarui dokumen terkait dalam microtask yang sama.
6. **Tidak ada improve diam-diam.** Ide perbaikan atau pertentangan dokumen → laporkan ke orchestrator; usulan resmi ditulis sebagai DL baru hanya bila orchestrator/user memintanya.
7. Larangan [`../../AGENTS.md`](../../AGENTS.md) §4 selalu berlaku: push dilarang; ubah riwayat git (rebase, force, amend) dan merge ke `main` hanya atas izin user; membuat branch boleh, satu branch per tiket dari `staging`, merge ke `staging` boleh langsung, nama sesuai [`06-code-style.md`](../06-code-style.md) §F5 [D-35]; commit hanya atas nama user, tanpa `Co-Authored-By` Claude/AI [D-22]; nilai `.env` tidak ditampilkan/disalin/di-commit (membaca boleh [D-21]); tanpa membaca `reference/` selain dua file UI yang diizinkan; tanpa paket di luar TRD/decision log; tanpa hard delete data medis; tanpa mematikan test.
8. Microtask yang menambah route berparameter juga menambah dataset `tests/Feature/Access/IdorTest.php` (TC-36) di langkah test pertamanya [D-36]; kelengkapannya dicek di MT-T9.3-01.
9. Bila microtask menulis "nama file ikuti 08 §3", nama file test dipilih sesuai konvensi `<NamaFitur>Test.php` ([`08-testing.md`](../08-testing.md) §3) dan dilaporkan.

## 4. Aturan urutan

1. **Dikerjakan berurutan sesuai kolom "No" di indeks §6. Satu agent sekali jalan. Tidak paralel.** Alasan:
   - semua agent memakai folder kerja yang sama (sebelum T0.2 belum ada git, jadi belum bisa worktree terpisah — `HANDOFF.md` §6);
   - semua test memakai **satu** database test `toothfairy_poli_gigi_testing`; dua worker yang menjalankan test bersamaan saling merusak data.
2. Urutan milestone mengikuti plan: M0 → M1 → M2 → M3 → M4 → M5 → M6 → M7 → M8 → M9.
   - **M7 dikerjakan setelah M6** [D-36] — halaman yang dibutuhkan harus selesai dulu (T7.4: area admin T2.2; T7.5: `staff/patients/show` T4.10, `admin/users` T2.2, tabel `notifications` T3.4). M7 **tidak boleh** dipindah lebih awal.
3. Catatan urutan plan yang diikuti indeks ([`09-implementation-plan.md`](../09-implementation-plan.md) §0 "Catatan urutan antartiket", D-29):
   - T0.2 (git) langsung setelah T0.1.
   - Kolom `email` dihapus di T1.6 (MT-T1.6-01), bukan T1.2; di MT-T1.2-01 kolom itu dibuat nullable bila di kit NOT NULL [D-34]; bukti "superadmin login" T1.3 dicek di MT-T1.6-01.
   - `User::ownsPatient` dibuat di MT-T1.9-01; T2.3 hanya `canOperatePractice` + kerangka Policy.
   - Tiket baru T2.8 (`DemoDataSeeder`) setelah T2.7.
   - **T2.5 menunggu T3.1** → MT-T2.5-01, MT-T2.5-02 dikerjakan setelah MT-T3.1-03; tab toleransi (MT-T2.6-02) juga setelah MT-T3.1-03.
   - MT-T4.1-01 (migration `appointments`) setelah MT-T3.1-03 dan MT-T2.5/MT-T2.6-02, **sebelum MT-T3.2-01** [D-34].
   - Tiket baru T4.10 (halaman pasien petugas) sebelum T4.8.
   - Tampilan pasien T4.6/T4.7 (MT-T4.6-02, MT-T4.7-02) setelah MT-T4.9-02; halaman `staff/appointments/show` (MT-T4.6-03) setelah MT-T4.6-02.
   - Migration `visits` = MT-T5.1-01 (dipindah dari T6.1). ID microtask T5.1 lama bergeser +1.
   - Konstanta password sementara `App\Support\TemporaryPassword::VALUE` dibuat di MT-T1.7-01, dipakai MT-T2.2-02/03 dan MT-T4.5-02 [D-36].
   - Tab "Kunjungan" `patient/follow-ups/index` dan `staff/patients/show` diisi di MT-T6.9-02 (halaman tujuannya baru ada di sana) [D-36].
   - MT-T9.5-01 (README setup) tidak menunggu UAT; MT-T9.5-02 (manual) menunggu UAT [D-36].
   - UAT bersama klinik (MT-T9.4-02) dijalankan setelah seluruh microtask lain selesai [D-38]; MT-T9.5-02 menyusul sesudahnya.
   - Tiket baru T5.7: plan mensyaratkan setelah T5.5; indeks menaruhnya setelah T5.6. Tiket baru T6.3a (permintaan delegasi, D-32) langsung setelah T6.3.
4. **Microtask terblokir:** orchestrator boleh melewatinya dan lanjut ke microtask berikutnya **hanya bila** microtask berikutnya tidak menyebut microtask terblokir itu di baris **Bergantung pada**. Catat yang dilewati; kerjakan setelah blokirnya selesai.
5. Jangan memulai microtask yang dependensinya belum selesai.

## 5. Arti status blokir

| Status | Arti | Yang dilakukan |
|---|---|---|
| **Siap** | Tidak ada blokir dari dokumen. Keterangan dalam kurung (bila ada) = catatan, bukan blokir | Kerjakan |
| **Izin user** | Butuh izin/kehadiran user (memasang k6, pihak klinik) | Orchestrator meminta izin user dulu |
| **DL-xx** | Bergantung pada usulan yang masih **Diusulkan** (saat ini tidak ada) | Tunggu user menyetujui/menolak |
| **OQ-xx** | Bergantung pada pertanyaan terbuka `[TERBUKA OQ-xx]` di decision log §4 / PRD §16.3 | Tanyakan nilai/keputusan ke user; jangan menebak |
| **Tanya dulu** | Dokumen tidak jelas, bertentangan, atau urutan tiket di plan tidak cocok dengan kebutuhan microtask | Orchestrator menanyakan ke user sebelum dispatch |
| **Ditunda** | Ditunda atau tidak dikerjakan atas keputusan user (D-241); keterangan dalam kurung menyebut alasannya | Jangan dikerjakan sampai user memutuskan lain |

Ringkasan saat dibuat: Siap 137 · Tanya dulu 17 · Izin user 3 · OQ-08 2 · DL-53 2 · OQ-02 1 · OQ-14 1.

Ringkasan setelah D-21..D-37: **Siap 169 · Izin user 2** (MT-T9.2-01 memasang k6, MT-T9.4-02 UAT bersama klinik). Tidak ada lagi status Tanya dulu, OQ, atau DL.

Ringkasan per 16 Nov 2026 (setelah D-237): **Siap 182 · Izin user 2** (total 184). Baris di atas tetap sebagai catatan.

Ringkasan per 17 Nov 2026 (setelah D-241/D-242): **Siap 203 · Tanya dulu 2 · Ditunda 10** (total 215, hanya microtask di indeks), dengan rincian:
- Tanya dulu: MT-T10.4-04 menunggu rancangan teknis ditinjau orchestrator. (MT-T10.1-02 menjadi Siap setelah D-244.)
- Progres paralel [D-243]: **T11.8 (D-250, jalur M10) dan T11.10 (D-251, kedua jalur) selesai 18 Nov 2026** — uji gabungan akhir staging `68939cc` hijau, dokumen di staging `327b7b7`; sebelumnya **M10 dan M11 selesai** — T10.5 (MT-T10.5-01..02, jalur M11) di staging `0c66c16`; tersisa T11.8 (menunggu user); T10.8 (MT-T10.8-01) di staging `3f799b9`; tersisa MT-T10.5-02 (jalur M11) dan T11.8 (menunggu user); T10.4 (MT-T10.4-01..04) di staging `a387ba0`; T10.7 (MT-T10.7-01..02, jalur M11) di staging `6357181`; **M11 selesai** — T11.9 (MT-T11.9-01) di staging `ecd2ade`; T10.6 (MT-T10.6-01, jalur M11) di staging `d128dc7`; MT-T11.4-02 di staging `fb6bcb8`; T10.3 (MT-T10.3-01..02) di staging `0108361`; T11.7 (MT-T11.7-01) di staging `8d952c9`; T11.6 (MT-T11.6-01) di staging `f71a183`; T11.5 (MT-T11.5-01) di staging `331127c`; T10.2 (MT-T10.2-01..02) di staging `3cccd28`; T11.1 (MT-T11.1-01, MT-T11.1-02) di staging `5d9d2d7`; T11.4 (MT-T11.4-01) di staging `6267b73`; T11.3 (MT-T11.3-01) di staging `ce097c7`; T11.2 (MT-T11.2-01..03) di staging `e5e2d68`; T10.1 (MT-T10.1-01..03) di staging `15e0a22`.
- Ditunda: sisa M9, No 162–171.

Ringkasan per 24 Nov 2026 (setelah M13, 288 baris): **Selesai 278 · Ditunda 10**. Rincian: 104 baris M10–M13 Selesai (status dan hash dari kolom "Status pelaksanaan" di [`09-implementation-plan.md`](../09-implementation-plan.md)); 173 baris M0–M8 dan MT-T9.1-01 Selesai tanpa hash (`09` menyatakan M0–M8 selesai dan M9 tahap 1 selesai, tetapi tidak mencatat hash); sisa M9 (10 baris) tetap Ditunda [D-241].

## 5A. Eksekusi paralel M10 ∥ M11 [D-243]

M10 dan M11 dikerjakan **bersamaan** oleh dua worker Orca. Orchestrator utama memberi tugas, meninjau, menggabungkan ke `staging`, dan menjaga dokumen keputusan.

| Jalur | Worktree Orca | Folder | Branch jalur | Database dev / test | Port aplikasi / Vite |
|---|---|---|---|---|---|
| M10 | `feature#m10` | `/Users/rezky/orca/workspaces/toothfairy/feature-m10` | `feature-m10` | `toothfairy_poli_gigi_wt_m10` / `..._wt_m10_testing` | 8010 / 5183 |
| M11 | `feature#m11` | `/Users/rezky/orca/workspaces/toothfairy/feature-m11` | `feature-m11` | `toothfairy_poli_gigi_wt_m11` / `..._wt_m11_testing` | 8011 / 5184 |

| Siapa | Boleh mengubah |
|---|---|
| Worker M10 | Daftar "File milik jalur ini" di kepala [`m10-fase-2.md`](m10-fase-2.md) + catatan [`jalur/m10-catatan.md`](jalur/m10-catatan.md) |
| Worker M11 | Daftar "File milik jalur ini" di kepala [`m11-fase-2-lanjutan.md`](m11-fase-2-lanjutan.md) + catatan [`jalur/m11-catatan.md`](jalur/m11-catatan.md) |
| Orchestrator | `10-decision-log.md`, `09-implementation-plan.md`, file ini (status indeks), merge ke `staging` |
| Penyelarasan dokumen (MT-T10.8-01, MT-T11.9-01) | Dokumen bersama `03`, `05`, `07`, `08`, `11`, `design/*`, `DESIGN.md`; bergiliran atas aba-aba orchestrator |

Alur satu microtask:

| Langkah | Siapa | Isi |
|---|---|---|
| 1 | Orchestrator | Kirim spec microtask lewat `orca orchestration` |
| 2 | Worker | Tarik `staging` ke branch jalur bila ada commit baru (`git merge --no-ff staging`, tanpa rebase) |
| 3 | Worker | Branch microtask dari branch jalur → test merah → kode → F2 (Pest penuh bergiliran dengan kunci `/tmp/toothfairy-f2.lock`) → commit atas nama user → merge `--no-ff` ke branch jalur → isi catatan jalur → `worker_done` |
| 4 | Orchestrator | Tinjau diff (F3, tanpa hapus permanen data medis, tanpa file jalur lain, perubahan harapan test berdasar D-xx) |
| 5 | Orchestrator | Tiket selesai → merge `--no-ff` branch jalur ke `staging`; uji gabungan F2 di `staging` bila berisi hasil jalur lain → perbarui status indeks |

Perintah test jalur dan daftar file terlarang tertulis di kepala file microtask masing-masing.

## 6. Indeks

Jumlah per milestone: M0 28 · M1 24 · M2 15 · M3 13 · M4 26 · M5 16 · M6 23 · M7 11 · M8 17 · M9 11 · M10 20 · M11 21 · M12 31 · M13 32 (total **288**; MT-T12.1-05 dan MT-T12.1-06 (susulan jalur A, D-257) ditambah sebagai sisipan 203a/b (2 baris); MT-T13.8-01..MT-T13.11-01 ditambah 24 Nov 2026 (10 baris); MT-T13.1-05, MT-T13.3-03, MT-T13.3-04, MT-T13.4-03, MT-T13.4-04 (susulan jalur A, C, D) ditambah sebagai sisipan 230a, 235a/b, 237a/b (5 baris); MT-T12.7c-01, MT-T12.8a/b/c-01 ditambah 22 Nov 2026; M12 ditambah D-252..D-256; MT-T11.4-02 ditambah D-246; MT-T11.8-01..03 ditambah D-250; MT-T11.10-01..06 ditambah D-251). Hasil hitungan baris indeks per milestone dengan `awk` (baris di antara `INDEX:START` dan `INDEX:END` yang diawali nomor; milestone diambil dari ID `MT-T<milestone>.…`; tiket unik = nilai unik kolom Tiket). T11.8 dan MT-T11.10-04 dikerjakan di jalur M10; MT-T11.10 lainnya di jalur M11 [D-243].

| File | Milestone |
|---|---|
| [`m0-scaffold-fondasi.md`](m0-scaffold-fondasi.md) | M0 Scaffold & fondasi |
| [`m1-akun-auth.md`](m1-akun-auth.md) | M1 Akun, registrasi, login, persetujuan |
| [`m2-organisasi-akses.md`](m2-organisasi-akses.md) | M2 Organisasi, dokter, asisten, akses |
| [`m3-jadwal-sesi.md`](m3-jadwal-sesi.md) | M3 Jadwal & sesi |
| [`m4-pendaftaran.md`](m4-pendaftaran.md) | M4 Pendaftaran |
| [`m5-antrean-polling.md`](m5-antrean-polling.md) | M5 Antrean & polling |
| [`m6-klinis.md`](m6-klinis.md) | M6 Klinis |
| [`m7-otp-whatsapp.md`](m7-otp-whatsapp.md) | M7 OTP WhatsApp |
| [`m8-laporan-admin-audit.md`](m8-laporan-admin-audit.md) | M8 Laporan, admin, audit |
| [`m9-qa-uat-serah-terima.md`](m9-qa-uat-serah-terima.md) | M9 QA, UAT, serah terima |
| [`m10-fase-2.md`](m10-fase-2.md) | M10 Fase 2: Admin per cabang dan akun (T10.0 selesai; T10.1–T10.8) [D-237, D-240, D-241, D-242] |
| [`m11-fase-2-lanjutan.md`](m11-fase-2-lanjutan.md) | M11 Fase 2: perbaikan lanjutan (T11.1–T11.10; T11.8 D-250, T11.10 D-251) [D-238, D-239, D-241] |
| [`m12-fase-3.md`](m12-fase-3.md) | M12 Fase 3: eksperimen masuk `staging`, tabel/paginasi, UI kit, menu (T12.1–T12.8) [D-252..D-256] |
| [`m13-fase-4.md`](m13-fase-4.md) | M13 Fase 4: Data Table TanStack untuk delapan daftar + cabut walk-in dari dokter (T13.1–T13.7 di file ini; T13.8–T13.11 di catatan jalur H–L, `jalur/m13-h-catatan.md` … `m13-l-catatan.md`) [D-265..D-267; T13.8–T13.11 D-271, D-273, D-274] |

Kolom "No" = urutan pengerjaan. Sisipan 161a..161c mempertahankan nomor lama: T10.0 dikerjakan setelah M9 tahap 1 dan sebelum sisa M9 [D-237, D-240]. **Sisa M9 (No 162–171) berstatus Ditunda [D-241]**; M10 dan M11 (No 172–199) dikerjakan lebih dulu, berurutan. Kolom "Blokir" menyatakan blokir; untuk microtask yang sudah dikerjakan kolom itu memuat "Selesai (jalur, staging hash)" menurut kolom "Status pelaksanaan" di `09` (seluruh milestone M0–M13 berstatus Selesai kecuali sisa M9 yang Ditunda [D-241], per 24 Nov 2026; M0–M9 tanpa hash; bukti T10.0 di `m10-fase-2.md` dan `08-testing.md` §4). Baris T13.8–T13.11 (No 244–253) memakai urutan di dalam tiket sebagai dependensi; rencana `m13-fase-4.md` tidak memuat keempat tiket itu.

**Integrasi Data Table (30 Nov 2026, D-285..D-299):** penggabungan `ready-to-staging` + `experimental/datatable-shadcn` ke `staging` dan penyelarasan test lamanya tidak menambah baris microtask: indeks di atas tetap **288 baris**. Catatan kerjanya memakai pola catatan jalur M13 H–L (lama → baru + D-xx): [`jalur/integrasi-dt-catatan.md`](jalur/integrasi-dt-catatan.md) (tabel per worker test T1 Pest Unit/Feature, T2 Vitest + `tsc`, T3 Pest Browser; angka garis awal). Ringkasan dan status ada di `09-implementation-plan.md` (catatan status integrasi).

<!-- INDEX:START -->
| No | ID | Judul | Tiket | Bergantung pada | Blokir | File |
|---:|---|---|---|---|---|---|
| 1 | `MT-T0.1-01` | Cek opsi `laravel new` untuk React starter kit dan Pest | T0.1 | — | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 2 | `MT-T0.1-02` | Scaffold ke folder sementara dan daftar file bentrok | T0.1 | MT-T0.1-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 3 | `MT-T0.1-03` | Pindahkan hasil scaffold ke root tanpa menimpa dan gabung `.gitignore` | T0.1 | MT-T0.1-02 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 4 | `MT-T0.1-04` | Gabung `.env` dan hapus folder sementara | T0.1 | MT-T0.1-03 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 5 | `MT-T0.2-01` | Inisialisasi git dan commit awal hasil scaffold murni | T0.2 | MT-T0.1-04 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 6 | `MT-T0.3-01` | Timezone UTC, locale `id`, dan pesan validasi bahasa Indonesia | T0.3 | MT-T0.2-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 7 | `MT-T0.3-02` | `config/clinic.php` dengan semua key schema §4.12 | T0.3 | MT-T0.3-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 8 | `MT-T0.4-01` | `phpunit.xml` ke MySQL testing dan testsuite `Concurrency` & `Browser` | T0.4 | MT-T0.3-02 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 9 | `MT-T0.4-02` | Pasang Pest Browser plugin dan Playwright | T0.4 | MT-T0.4-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 10 | `MT-T0.4-03` | Pasang Vitest + React Testing Library untuk test komponen React | T0.4 | MT-T0.4-02 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 11 | `MT-T0.5-01` | Hapus 2FA dan passkeys dari kit | T0.5 | MT-T0.4-03 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 12 | `MT-T0.5-02` | Hapus verifikasi email dan reset password lewat email | T0.5 | MT-T0.5-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 13 | `MT-T0.5-03` | Hapus fitur hapus akun sendiri dan cek bersih | T0.5 | MT-T0.5-02 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 14 | `MT-T0.6-01` | `preventLazyLoading` dan `CarbonImmutable` di `AppServiceProvider` | T0.6 | MT-T0.5-03 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 15 | `MT-T0.7-01` | Pasang `spatie/laravel-permission` | T0.7 | MT-T0.6-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 16 | `MT-T0.7-02` | Pasang `spatie/laravel-activitylog` | T0.7 | MT-T0.7-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 17 | `MT-T0.7-03` | Pasang `spatie/laravel-medialibrary` | T0.7 | MT-T0.7-02 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 18 | `MT-T0.7-04` | Pasang `maatwebsite/excel` | T0.7 | MT-T0.7-03 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 19 | `MT-T0.7-05` | Pasang `barryvdh/laravel-dompdf` | T0.7 | MT-T0.7-04 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 20 | `MT-T0.8-01` | Isi versi terkunci dan catat hasil VERIFIKASI scaffold | T0.8 | MT-T0.7-05 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 21 | `MT-T0.9-01` | Hapus appearance, toggle tema, blok `.dark`, dan kelas `dark:` | T0.9 | MT-T0.8-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 22 | `MT-T0.9-02` | Isi token warna, radius, dan bayangan di `app.css` | T0.9 | MT-T0.9-01 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 23 | `MT-T0.9-03` | Font Plus Jakarta Sans dan uji `tabular-nums` | T0.9 | MT-T0.9-02 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 24 | `MT-T0.9-04` | `<Toaster />` dan flash `toast` empat jenis | T0.9 | MT-T0.9-03 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 25 | `MT-T0.9-05` | Varian `tone` di `ui/badge` | T0.9 | MT-T0.9-04 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 26 | `MT-T0.9-06` | Kerangka aplikasi: sidebar bisa diciutkan dan top bar | T0.9 | MT-T0.9-05 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 27 | `MT-T0.9-07` | Kerangka pasien ponsel (bottom nav) dan kerangka auth | T0.9 | MT-T0.9-06 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 28 | `MT-T0.9-08` | Verifikasi browser test fondasi tampilan (390/768/1440, fokus keyboard) | T0.9 | MT-T0.9-07 | Selesai (M0 selesai, `09`) | [m0-scaffold-fondasi.md](m0-scaffold-fondasi.md) |
| 29 | `MT-T1.1-01` | Enum `AppointmentStatus`: label, kuota, transisi | T1.1 | MT-T0.9-08 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 30 | `MT-T1.1-02` | Enum lain dari glossary §5.2–§7 | T1.1 | MT-T1.1-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 31 | `MT-T1.1-03` | `App\Support\PhoneNumber` (normalisasi nomor HP) | T1.1 | MT-T1.1-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 32 | `MT-T1.1-04` | `App\Support\ClinicClock` dan `App\Support\FdiTooth` | T1.1 | MT-T1.1-03 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 33 | `MT-T1.2-01` | Migration `users` (ubah), `clinics`, `branches` + model & factory | T1.2 | MT-T1.1-04 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 34 | `MT-T1.2-02` | Migration `number_sequences` dan `patients` + model & factory | T1.2 | MT-T1.2-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 35 | `MT-T1.2-03` | Migration `consent_texts`, `consents`, `system_settings` + model & factory | T1.2 | MT-T1.2-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 36 | `MT-T1.3-01` | `RoleAndPermissionSeeder` | T1.3 | MT-T1.2-03 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 37 | `MT-T1.3-02` | `ClinicSeeder`, `ConsentTextSeeder`, `SystemSettingSeeder` | T1.3 | MT-T1.3-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 38 | `MT-T1.3-03` | Command `app:create-superadmin` | T1.3 | MT-T1.3-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 39 | `MT-T1.4-01` | Action `ReserveNextNumber` | T1.4 | MT-T1.3-03 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 40 | `MT-T1.4-02` | Pembuatan No. RM `RM-YYYY-NNNNN` + test konkurensi TC-49 | T1.4 | MT-T1.4-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 41 | `MT-T1.5-01` | Registrasi Fortify: akun + pasien `self` + No. RM + persetujuan | T1.5 | MT-T1.4-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 42 | `MT-T1.5-02` | Halaman `auth/register` + browser test registrasi | T1.5 | MT-T1.5-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 43 | `MT-T1.6-01` | Login nomor HP, rate limit, `last_login_at`, audit `auth` | T1.6 | MT-T1.5-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 44 | `MT-T1.6-02` | Halaman `auth/login` | T1.6 | MT-T1.6-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 45 | `MT-T1.7-01` | Middleware `EnsurePasswordIsChanged` + ganti password sementara | T1.7 | MT-T1.6-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 46 | `MT-T1.7-02` | Middleware `EnsureConsentIsCurrent` + halaman persetujuan | T1.7 | MT-T1.7-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 47 | `MT-T1.8-01` | Profil tanpa email dan ubah password | T1.8 | MT-T1.7-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 48 | `MT-T1.8-02` | Ubah nomor HP dengan konfirmasi password | T1.8 | MT-T1.8-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 49 | `MT-T1.9-01` | `User::ownsPatient` + anggota keluarga: daftar, tambah, lengkapi identitas (backend) | T1.9 | MT-T1.8-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 50 | `MT-T1.9-02` | Halaman `patient/family-members/index` | T1.9 | MT-T1.9-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 50a | `MT-T1.10-01` | Perbaikan temuan M1: backend + penyelarasan dokumen | T1.10 | MT-T1.9-02 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 50b | `MT-T1.10-02` | Perbaikan temuan M1: tampilan | T1.10 | MT-T1.10-01 | Selesai (M1 selesai, `09`) | [m1-akun-auth.md](m1-akun-auth.md) |
| 51 | `MT-T2.1-01` | Migration `doctors` dan `doctor_branches` + model & factory | T2.1 | MT-T1.10-02 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 52 | `MT-T2.1-02` | Migration invite, assignment, delegasi + model & factory | T2.1 | MT-T2.1-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 53 | `MT-T2.2-01` | Area admin + kelola cabang | T2.2 | MT-T2.1-02 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 54 | `MT-T2.2-02` | Admin: akun dokter (user + profil dokter + cabang) | T2.2 | MT-T2.2-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 55 | `MT-T2.2-03` | Admin: akun asisten | T2.2 | MT-T2.2-02 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 56 | `MT-T2.3-01` | `User::canOperatePractice` | T2.3 | MT-T2.2-03 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 57 | `MT-T2.3-02` | Kerangka Policy dan test IDOR awal | T2.3 | MT-T2.3-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 58 | `MT-T2.4-01` | Undangan asisten: buat, terima, kedaluwarsa, cabut (backend) | T2.4 | MT-T2.3-02 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 59 | `MT-T2.4-02` | Halaman `staff/assistants/index` (dokter) | T2.4 | MT-T2.4-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 60 | `MT-T2.6-01` | Ubah toleransi keterlambatan dokter + activitylog (backend) | T2.6 | MT-T2.4-02 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 61 | `MT-T2.7-01` | Cabut assignment → akses hilang | T2.7 | MT-T2.6-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 62 | `MT-T2.8-01` | `DemoDataSeeder` (data fiktif, local/testing saja) | T2.8 | MT-T2.7-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 63 | `MT-T3.1-01` | Migration `practice_schedules`, `schedule_exceptions`, `appointment_sessions` | T3.1 | MT-T2.8-01 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 64 | `MT-T3.1-02` | CRUD jadwal rutin & pengecualian (backend) | T3.1 | MT-T3.1-01 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 65 | `MT-T3.1-03` | Halaman `staff/schedules/index` (tab Jadwal rutin / Pengecualian) | T3.1 | MT-T3.1-02 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 66 | `MT-T2.5-01` | Onboarding assignment: toleransi + jadwal wajib (backend) | T2.5 | MT-T3.1-03, MT-T2.7-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 67 | `MT-T2.5-02` | Halaman `staff/onboarding/show` | T2.5 | MT-T2.5-01 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 68 | `MT-T2.6-02` | Tab "Toleransi terlambat" di `staff/schedules/index` | T2.6 | MT-T2.5-02 | Selesai (M2 selesai, `09`) | [m2-organisasi-akses.md](m2-organisasi-akses.md) |
| 69 | `MT-T4.1-01` | Migration `appointments`, `appointment_events`, FK `current_appointment_id` | T4.1 | MT-T3.1-01, MT-T2.6-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 70 | `MT-T3.2-01` | Action `GenerateSessions` | T3.2 | MT-T4.1-01 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 71 | `MT-T3.2-02` | Command `app:generate-sessions` + jadwal scheduler | T3.2 | MT-T3.2-01 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 72 | `MT-T3.3-01` | Sesi manual, ubah jam/kuota/status, deteksi tumpang tindih | T3.3 | MT-T3.2-02 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 73 | `MT-T3.3-02` | Halaman `staff/sessions/index` | T3.3 | MT-T3.3-01 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 74 | `MT-T3.4-01` | Tolak kapasitas < pendaftar + daftar terdampak + notifikasi `SessionChanged` | T3.4 | MT-T3.3-02 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 75 | `MT-T3.4-02` | Tampilan sesi terdampak di `staff/sessions/index` | T3.4 | MT-T3.4-01 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 76 | `MT-T3.5-01` | Data jadwal publik: cabang → dokter → tanggal → sesi + sisa kuota | T3.5 | MT-T3.4-02 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 77 | `MT-T3.5-02` | Komponen `date-strip` dan `doctor-chip` | T3.5 | MT-T3.5-01 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 78 | `MT-T3.5-03` | `session-card`, `remaining-capacity`, `session-picker` + halaman `public/schedule` | T3.5 | MT-T3.5-02 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 79 | `MT-T3.6-01` | Pengaturan `default_session_capacity` (admin) | T3.6 | MT-T3.5-03 | Selesai (M3 selesai, `09`) | [m3-jadwal-sesi.md](m3-jadwal-sesi.md) |
| 80 | `MT-T4.1-02` | `RecordAppointmentEvent` dan nomor referensi `BK-YYYYMMDD-NNNN` | T4.1 | MT-T3.6-01, MT-T4.1-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 81 | `MT-T4.2-01` | Action `CreateOnlineAppointment` + test Feature | T4.2 | MT-T4.1-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 82 | `MT-T4.2-02` | Test konkurensi booking paralel (TC-17, TC-18) + kunci sesi | T4.2 | MT-T4.2-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 83 | `MT-T4.2-03` | Route, controller, FormRequest, Policy, dan props halaman booking | T4.2 | MT-T4.2-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 84 | `MT-T4.2-04` | Halaman `patient/booking/create`: dua panel, alert masalah, checklist | T4.2 | MT-T4.2-03 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 85 | `MT-T4.2-05` | Sheet sukses `booking-summary-sheet` + browser test alur booking | T4.2 | MT-T4.2-04 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 86 | `MT-T4.3-01` | Approve & reject pendaftaran + notifikasi | T4.3 | MT-T4.2-05 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 87 | `MT-T4.3-02` | Halaman `staff/approvals/index` + sheet detail + dialog tolak | T4.3 | MT-T4.3-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 88 | `MT-T4.3-03` | Pengingat pendaftaran menunggu di `staff/dashboard` | T4.3 | MT-T4.3-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 89 | `MT-T4.4-01` | `CancelUndecidedAppointments` + command tiap menit | T4.4 | MT-T4.3-03 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 90 | `MT-T4.5-01` | Action `CreateStaffAppointment` + sesi alternatif | T4.5 | MT-T4.4-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 91 | `MT-T4.5-02` | Akun sementara, pasien offline, tambah anggota ke akun yang ada (petugas) | T4.5 | MT-T4.5-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 92 | `MT-T4.5-03` | `WalkInController`: cari pasien/akun, route, FormRequest, Policy | T4.5 | MT-T4.5-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 93 | `MT-T4.5-04` | Halaman `staff/walk-in/create` (varian petugas) | T4.5 | MT-T4.5-03 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 94 | `MT-T4.6-01` | Pembatalan: tarik pending, batal ≤ cutoff, override petugas (backend) | T4.6 | MT-T4.5-04 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 95 | `MT-T4.7-01` | Reschedule pasien & petugas (backend) | T4.7 | MT-T4.6-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 96 | `MT-T4.10-01` | Cari & lihat pasien (petugas) + ubah identitas pasien oleh petugas (backend) | T4.10 | MT-T4.7-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 97 | `MT-T4.10-02` | Halaman `staff/patients/index` dan `staff/patients/show` (tab Ringkasan + Ubah identitas) | T4.10 | MT-T4.10-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 98 | `MT-T4.8-01` | Tautkan pasien offline ke akun & pindah pasien ke akun lain (backend) | T4.8 | MT-T4.10-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 99 | `MT-T4.8-02` | Menu "Lainnya" di `staff/patients/show`: pindahkan & tautkan akun | T4.8 | MT-T4.8-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 100 | `MT-T4.9-01` | Dashboard pasien (Beranda): booking seluruh anggota keluarga | T4.9 | MT-T4.8-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 101 | `MT-T4.9-02` | Halaman detail pendaftaran `patient/appointments/show` | T4.9 | MT-T4.9-01 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 102 | `MT-T4.6-02` | Tombol "Batalkan pendaftaran" / "Tarik pendaftaran" di detail pendaftaran | T4.6 | MT-T4.9-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 103 | `MT-T4.6-03` | Halaman `staff/appointments/show` + tombol batal petugas (alasan wajib) | T4.6 | MT-T4.6-02 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 104 | `MT-T4.7-02` | Mode ubah jadwal di halaman booking (pasien & petugas) | T4.7 | MT-T4.6-03 | Selesai (M4 selesai, `09`) | [m4-pendaftaran.md](m4-pendaftaran.md) |
| 105 | `MT-T5.1-01` | Migration `visits` + model & factory | T5.1 | MT-T4.7-02 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 106 | `MT-T5.1-02` | Check-in, panggil (buat kunjungan), selesai (backend) | T5.1 | MT-T5.1-01 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 107 | `MT-T5.1-03` | `QueueController` + halaman `staff/queue/show` + `queue-table` | T5.1 | MT-T5.1-02 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 108 | `MT-T5.2-01` | `MarkLateAppointments` + command tiap menit + evaluasi saat baca | T5.2 | MT-T5.1-03 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 109 | `MT-T5.2-02` | Rekomendasi Tidak Hadir di tabel antrean | T5.2 | MT-T5.2-01 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 110 | `MT-T5.3-01` | Tandai Tidak Hadir kapan saja dan pulihkan ke antrean | T5.3 | MT-T5.2-02 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 111 | `MT-T5.3-02` | Reorder antrean dengan alasan | T5.3 | MT-T5.3-01 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 112 | `MT-T5.3-03` | Tampilan dialog Tidak Hadir, Pulihkan, dan mode "Atur urutan" | T5.3 | MT-T5.3-02 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 113 | `MT-T5.4-01` | `routes/polling.php`: ringkasan sesi publik + status pendaftaran saya | T5.4 | MT-T5.3-03 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 114 | `MT-T5.4-02` | Endpoint polling antrean petugas + jumlah notifikasi belum dibaca | T5.4 | MT-T5.4-01 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 115 | `MT-T5.5-01` | Hook `usePolling` + `freshness-indicator` | T5.5 | MT-T5.4-02 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 116 | `MT-T5.5-02` | Pasang polling: nomor dilayani, sisa kuota, antrean + browser test | T5.5 | MT-T5.5-01 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 117 | `MT-T5.6-01` | Tandai notifikasi dibaca + prop opsional `notifications` (backend) | T5.6 | MT-T5.5-02 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 118 | `MT-T5.6-02` | Lonceng + panel notifikasi di tempat + browser test | T5.6 | MT-T5.6-01 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 119 | `MT-T5.7-01` | Data dashboard petugas: kartu angka, sesi hari ini, dokter & cabang (backend) | T5.7 | MT-T5.6-02 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 120 | `MT-T5.7-02` | Halaman `staff/dashboard` lengkap | T5.7 | MT-T5.7-01 | Selesai (M5 selesai, `09`) | [m5-antrean-polling.md](m5-antrean-polling.md) |
| 121 | `MT-T6.1-01` | Migration `medical_records`, `medical_record_visibilities` | T6.1 | MT-T5.7-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 122 | `MT-T6.1-02` | Migration change request, kondisi gigi, odontogram, tindak lanjut + `ToothConditionSeeder` | T6.1 | MT-T6.1-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 123 | `MT-T6.2-01` | `SaveMedicalRecord` oleh dokter (versi + activitylog) | T6.2 | MT-T6.1-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 124 | `MT-T6.2-02` | Halaman `staff/visits/show` tab Pemeriksaan | T6.2 | MT-T6.2-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 125 | `MT-T6.3-01` | Delegasi beri/cabut + edit asisten berdelegasi | T6.3 | MT-T6.2-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 126 | `MT-T6.3-02` | Halaman `staff/delegations/index` | T6.3 | MT-T6.3-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 127 | `MT-T6.3a-01` | Permintaan delegasi: ajukan, setujui apa adanya, tolak (backend) | T6.3a | MT-T6.3-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 128 | `MT-T6.3a-02` | `staff/delegations/index` untuk asisten + seksi "Permintaan" untuk dokter | T6.3a | MT-T6.3a-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 129 | `MT-T6.4-01` | Request perubahan asisten + review dokter (approve/reject/conflict) | T6.4 | MT-T6.3a-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 130 | `MT-T6.4-02` | Halaman `staff/change-requests/index` + tombol "Ajukan perubahan" | T6.4 | MT-T6.4-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 131 | `MT-T6.5-01` | Simpan odontogram per kunjungan + kondisi terakhir (backend) | T6.5 | MT-T6.4-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 132 | `MT-T6.5-02` | Komponen odontogram + tab Odontogram (responsif) | T6.5 | MT-T6.5-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 133 | `MT-T6.6-01` | Visibilitas field & odontogram untuk pasien; Resource pasien vs staf | T6.6 | MT-T6.5-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 134 | `MT-T6.6-02` | Tab Visibilitas di `staff/visits/show` | T6.6 | MT-T6.6-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 135 | `MT-T6.7-01` | Upload lampiran medis ke disk privat | T6.7 | MT-T6.6-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 136 | `MT-T6.7-02` | Unduh terotorisasi + visibilitas per file | T6.7 | MT-T6.7-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 137 | `MT-T6.7-03` | Tab Lampiran (petugas) | T6.7 | MT-T6.7-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 138 | `MT-T6.8-01` | Tindak lanjut/kontrol + notifikasi `FollowUpScheduled` | T6.8 | MT-T6.7-03 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 139 | `MT-T6.8-02` | `patient/follow-ups/index`, tab Kontrol petugas, kartu "Kontrol berikutnya" | T6.8 | MT-T6.8-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 140 | `MT-T6.9-01` | Riwayat kunjungan pasien & riwayat lintas dokter + log baca | T6.9 | MT-T6.8-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 141 | `MT-T6.9-02` | Halaman `patient/visits/index`, `patient/visits/show` + riwayat di `staff/visits/show` | T6.9 | MT-T6.9-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 142 | `MT-T6.10-01` | Cetak/ekspor ringkasan kunjungan + odontogram (PDF internal) | T6.10 | MT-T6.9-02 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 143 | `MT-T6.11-01` | MED-12: arahan "minta informasi lengkap ke petugas klinik" | T6.11 | MT-T6.10-01 | Selesai (M6 selesai, `09`) | [m6-klinis.md](m6-klinis.md) |
| 144 | `MT-T7.1-01` | Kerangka `whatsapp-service/`: package, tsconfig, signature HMAC, masking | T7.1 | MT-T6.11-01 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 145 | `MT-T7.1-02` | `server.ts` 3 endpoint + idempotensi + koneksi Baileys | T7.1 | MT-T7.1-01 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 146 | `MT-T7.2-01` | Migration `otp_challenges` dan `whatsapp_delivery_attempts` + model | T7.2 | MT-T7.1-02 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 147 | `MT-T7.2-02` | `WhatsappServiceClient` (HTTP + HMAC) | T7.2 | MT-T7.2-01 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 148 | `MT-T7.3-01` | Minta OTP (respons netral, rate limit, jeda 60 dtk) + job kirim dengan retry | T7.3 | MT-T7.2-02 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 149 | `MT-T7.3-02` | Verifikasi OTP dan reset password dengan token | T7.3 | MT-T7.3-01 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 150 | `MT-T7.3-03` | Halaman `auth/forgot-password`, `auth/verify-otp`, `auth/reset-password` | T7.3 | MT-T7.3-02 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 151 | `MT-T7.4-01` | Halaman Superadmin status koneksi & QR pairing | T7.4 | MT-T7.3-03 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 152 | `MT-T7.5-01` | Reset password manual: kode reset, verifikasi, password baru (backend) | T7.5 | MT-T7.4-01 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 153 | `MT-T7.5-02` | Halaman `auth/reset-code` + dialog kode reset di `staff/patients/show` dan `admin/users` | T7.5 | MT-T7.5-01 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 153a | `MT-T7.6-01` | Perintah `app:whatsapp-setup` (kunci bersama WhatsApp) | T7.6 | MT-T7.5-02 | Selesai (M7 selesai, `09`) | [m7-otp-whatsapp.md](m7-otp-whatsapp.md) |
| 154 | `MT-T8.1-01` | Action `BuildOperationalReport` (filter, periode, scope, agregasi SQL) | T8.1 | MT-T7.6-01 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 155 | `MT-T8.1-02` | `ReportController` + halaman `staff/reports/index` | T8.1 | MT-T8.1-01 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 156 | `MT-T8.2-01` | Ekspor PDF/CSV/XLSX + activitylog `reports` | T8.2 | MT-T8.1-02 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 157 | `MT-T8.3-01` | Admin: kelola pengguna, role, permission | T8.3 | MT-T8.2-01 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 158 | `MT-T8.3-02` | Admin: pengaturan kondisi gigi | T8.3 | MT-T8.3-01 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 159 | `MT-T8.3-03` | Admin: teks persetujuan berversi | T8.3 | MT-T8.3-02 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160 | `MT-T8.4-01` | Halaman audit log dengan pembatasan isi klinis | T8.4 | MT-T8.3-03 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160a | `MT-T8.6-01` | Superadmin utama + aturan aksi pengguna per pelaku | T8.6 | MT-T8.4-01 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160b | `MT-T8.6-02` | Kalimat saat mengaktifkan versi lama teks persetujuan | T8.6 | MT-T8.6-01 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160c | `MT-T8.6-03` | Teks petunjuk di kolom alasan teks bebas | T8.6 | MT-T8.6-02 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160d | `MT-T8.6-04` | Pembersihan audit log terjadwal + indeks `activity_log.created_at` | T8.6 | MT-T8.6-03 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160e | `MT-T8.6-05` | Simbol kondisi gigi maksimal 4 karakter | T8.6 | MT-T8.6-04 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160f | `MT-T8.6-06` | Warna kondisi gigi di odontogram | T8.6 | MT-T8.6-05 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160g | `MT-T8.6-07` | Superadmin mengubah cabang praktik dan status dokter | T8.6 | MT-T8.6-06 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160h | `MT-T8.6-08` | Tolak pendaftaran ke sesi dokter nonaktif atau pasangan dokter–cabang terlepas | T8.6 | MT-T8.6-07 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160i | `MT-T8.6-09` | Seeder uji jadwal dan sesi dekat jam sekarang (local/testing) | T8.6 | MT-T8.6-08 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 160j | `MT-T8.6-10` | Seeder uji: jadwal dan sesi penuh satu minggu ke depan | T8.6 | MT-T8.6-09 | Selesai (M8 selesai, `09`) | [m8-laporan-admin-audit.md](m8-laporan-admin-audit.md) |
| 161 | `MT-T9.1-01` | Jalankan seluruh TC-01..TC-54 dan buat laporan hasil | T9.1 | MT-T8.6-10 | Selesai (M9 tahap 1, `09`) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 161a | `MT-T10.0-01` | Kerapian kode backend (refactor tanpa ubah perilaku) | T10.0 | D-240 | Selesai (D-240; bukti di `08-testing.md` §4) | [m10-fase-2.md](m10-fase-2.md) |
| 161b | `MT-T10.0-02` | Kerapian kode tampilan (refactor tanpa ubah perilaku) | T10.0 | MT-T10.0-01 | Selesai (D-240; bukti di `08-testing.md` §4) | [m10-fase-2.md](m10-fase-2.md) |
| 161c | `MT-T10.0-03` | Periksa ulang dan selaraskan project_doc setelah T10.0 | T10.0 | MT-T10.0-02 | Selesai (D-240; bukti di `08-testing.md` §4) | [m10-fase-2.md](m10-fase-2.md) |
| 162 | `MT-T9.1-02` | Perbaikan temuan T9.1 (satu temuan per sesi) | T9.1 | MT-T9.1-01 | Ditunda (D-241: tergantikan M10/M11) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 163 | `MT-T9.2-01` | Siapkan k6 dan skrip load test | T9.2 | MT-T9.1-02 | Ditunda (D-241: tidak dikerjakan) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 164 | `MT-T9.2-02` | Jalankan load test dan tulis laporan performa | T9.2 | MT-T9.2-01 | Ditunda (D-241: tidak dikerjakan) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 165 | `MT-T9.3-01` | Uji keamanan (IDOR, privasi, OTP, file) sesuai checklist 07 §11 | T9.3 | MT-T9.2-02 | Ditunda (D-241: tidak dikerjakan) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 166 | `MT-T9.3a-01` | Audit tampilan & aksesibilitas: auth, publik, portal pasien | T9.3a | MT-T9.3-01 | Ditunda (D-241: diuji langsung user) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 167 | `MT-T9.3a-02` | Audit tampilan & aksesibilitas: petugas dan admin | T9.3a | MT-T9.3a-01 | Ditunda (D-241: diuji langsung user) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 168 | `MT-T9.4-01` | Template UAT di `project_doc/uat/` | T9.4 | MT-T9.3a-02 | Ditunda (D-241: nanti) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 169 | `MT-T9.4-02` | Pelaksanaan UAT bersama klinik | T9.4 | MT-T9.4-01 | Ditunda (D-241: nanti) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 170 | `MT-T9.5-01` | README setup lokal | T9.5 | MT-T9.4-01 | Ditunda (D-241: tidak dikerjakan) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 171 | `MT-T9.5-02` | Manual pengguna per role | T9.5 | MT-T9.5-01, MT-T9.4-02 | Ditunda (D-241: nanti) | [m9-qa-uat-serah-terima.md](m9-qa-uat-serah-terima.md) |
| 172 | `MT-T10.1-01` | Penelusuran: peta perubahan Admin per cabang (baca saja) | T10.1 | MT-T10.0-03 | Selesai (jalur M10, D-243, staging `15e0a22`) | [m10-fase-2.md](m10-fase-2.md) |
| 173 | `MT-T10.1-02` | Tabel penghubung Admin–cabang dan paket izin role Admin | T10.1 | MT-T10.1-01, D-244 | Selesai (jalur M10, D-243, staging `15e0a22`) | [m10-fase-2.md](m10-fase-2.md) |
| 174 | `MT-T10.1-03` | Aturan lingkup praktik mengenali Admin cabang | T10.1 | MT-T10.1-02 | Selesai (jalur M10, D-243, staging `15e0a22`) | [m10-fase-2.md](m10-fase-2.md) |
| 175 | `MT-T10.2-01` | Backend: Superadmin menetapkan cabang Admin | T10.2 | MT-T10.1-03 | Selesai (jalur M10, D-243, staging `3cccd28`) | [m10-fase-2.md](m10-fase-2.md) |
| 176 | `MT-T10.2-02` | Tampilan: pilihan cabang Admin di sheet akses pengguna | T10.2 | MT-T10.2-01 | Selesai (jalur M10, D-243, staging `3cccd28`) | [m10-fase-2.md](m10-fase-2.md) |
| 177 | `MT-T10.3-01` | Backend: area kerja harian untuk Admin cabang | T10.3 | MT-T10.2-02 | Selesai (jalur M10, D-243, staging `0108361`) | [m10-fase-2.md](m10-fase-2.md) |
| 178 | `MT-T10.3-02` | Tampilan: menu samping dan halaman untuk Admin cabang | T10.3 | MT-T10.3-01 | Selesai (jalur M10, D-243, staging `0108361`) | [m10-fase-2.md](m10-fase-2.md) |
| 179 | `MT-T10.4-01` | Cabang: Admin mengubah cabangnya + audit tambah/ubah cabang | T10.4 | MT-T10.3-02 | Selesai (jalur M10, D-243, staging `a387ba0`) | [m10-fase-2.md](m10-fase-2.md) |
| 180 | `MT-T10.4-02` | Dokter: Admin mengatur praktik dokter di cabangnya | T10.4 | MT-T10.4-01 | Selesai (jalur M10, D-243, staging `a387ba0`) | [m10-fase-2.md](m10-fase-2.md) |
| 181 | `MT-T10.4-03` | Pengguna: Admin mengurus akun dokter dan asisten cabangnya | T10.4 | MT-T10.4-02 | Selesai (jalur M10, D-243, staging `a387ba0`) | [m10-fase-2.md](m10-fase-2.md) |
| 182 | `MT-T10.4-04` | Audit log per cabang untuk Admin | T10.4 | MT-T10.4-03 | Selesai (jalur M10, D-243, staging `a387ba0`) | [m10-fase-2.md](m10-fase-2.md) |
| 183 | `MT-T10.5-01` | Backend: pembatalan undangan asisten dan batas percobaan kode | T10.5 | MT-T10.4-04 | Selesai (dikerjakan jalur M11, D-249, staging `0c66c16`) | [m10-fase-2.md](m10-fase-2.md) |
| 184 | `MT-T10.5-02` | Tampilan: tombol batalkan undangan | T10.5 | MT-T10.5-01 | Selesai (dikerjakan jalur M11, D-249, staging `0c66c16`) | [m10-fase-2.md](m10-fase-2.md) |
| 185 | `MT-T10.6-01` | Halaman pertama setelah login: Admin dan akun tanpa role | T10.6 | MT-T10.5-02 | Selesai (dikerjakan jalur M11, D-247, staging `d128dc7`) | [m10-fase-2.md](m10-fase-2.md) |
| 186 | `MT-T10.7-01` | Backend: Superadmin mengganti nomor HP akun nonaktif | T10.7 | MT-T10.6-01 | Selesai (dikerjakan jalur M11, D-248, staging `6357181`) | [m10-fase-2.md](m10-fase-2.md) |
| 187 | `MT-T10.7-02` | Tampilan: menu "Ganti nomor HP" di halaman Pengguna | T10.7 | MT-T10.7-01 | Selesai (dikerjakan jalur M11, D-248, staging `6357181`) | [m10-fase-2.md](m10-fase-2.md) |
| 188 | `MT-T10.8-01` | Periksa ulang dan selaraskan project_doc setelah M10 | T10.8 | MT-T10.7-02 | Selesai (jalur M10, D-243, staging `3f799b9`) | [m10-fase-2.md](m10-fase-2.md) |
| 189 | `MT-T11.1-01` | Backend: data pintasan ke halaman kunjungan dan halaman pasien | T11.1 | — (jalur M11 paralel, D-243) | Selesai (jalur M11, D-243, staging `5d9d2d7`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 190 | `MT-T11.1-02` | Tampilan: "Buka pemeriksaan" dan tautan pasien | T11.1 | MT-T11.1-01 | Selesai (jalur M11, D-243, staging `5d9d2d7`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 191 | `MT-T11.2-01` | whatsapp-service: identitas akun pengirim di health | T11.2 | MT-T11.1-02 | Selesai (jalur M11, D-243, staging `e5e2d68`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 192 | `MT-T11.2-02` | Laravel: ringkasan sehat/bermasalah dan akun pengirim | T11.2 | MT-T11.2-01 | Selesai (jalur M11, D-243, staging `e5e2d68`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 193 | `MT-T11.2-03` | Tampilan: kartu status WhatsApp | T11.2 | MT-T11.2-02 | Selesai (jalur M11, D-243, staging `e5e2d68`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 194 | `MT-T11.3-01` | Lampiran untuk akun pasien sekaligus staf | T11.3 | MT-T11.2-03 | Selesai (jalur M11, D-243, staging `ce097c7`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 195 | `MT-T11.4-01` | Alert ubah jadwal pada pendaftaran asal yang sudah selesai statusnya | T11.4 | MT-T11.3-01 | Selesai (jalur M11, D-243, staging `6267b73`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 196 | `MT-T11.5-01` | Halaman galat 403/404/500/503 berbahasa Indonesia | T11.5 | MT-T11.4-01 | Selesai (jalur M11, D-243, staging `331127c`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 197 | `MT-T11.6-01` | Tinggi bawaan tombol dan kolom isian 44px di ponsel | T11.6 | MT-T11.5-01 | Selesai (jalur M11, D-243, staging `f71a183`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 198 | `MT-T11.7-01` | Hapus file sisa starter kit yang tidak dipakai | T11.7 | MT-T11.6-01 | Selesai (jalur M11, D-243, staging `8d952c9`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 198a | `MT-T11.4-02` | Catatan di daftar persetujuan untuk ubah jadwal dari pendaftaran asal yang sudah selesai | T11.4 | MT-T11.7-01 | Selesai (jalur M11, D-246, staging `fb6bcb8`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199 | `MT-T11.9-01` | Periksa ulang dan selaraskan project_doc setelah M11 | T11.9 | MT-T11.4-02 | Selesai (jalur M11, D-243, staging `ecd2ade`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199a | `MT-T11.8-01` | Backend: lingkup riwayat perubahan untuk dokter dan asisten (jalur M10) | T11.8 | MT-T10.8-01 | Selesai (jalur M10, staging `d50dd87`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199b | `MT-T11.8-02` | Tampilan: menu dan halaman Audit log untuk dokter dan asisten (jalur M10) | T11.8 | MT-T11.8-01 | Selesai (jalur M10, staging `d50dd87`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199c | `MT-T11.10-04` | Riwayat Admin: reset password dan akun sementara milik pasien (jalur M10) | T11.10 | MT-T11.8-02 | Selesai (jalur M10, staging `68939cc`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199d | `MT-T11.8-03` | Selaraskan dokumen setelah T11.8 dan MT-T11.10-04 (jalur M10) | T11.8 | MT-T11.10-04 | Selesai (jalur M10, staging `ad03668`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199e | `MT-T11.10-01` | Akun Admin+dokter membatalkan undangan dokter lain di cabangnya (jalur M11) | T11.10 | MT-T10.5-02 | Selesai (jalur M11, staging `63fb842`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199f | `MT-T11.10-02` | Halaman 419 berbahasa Indonesia dan nama aplikasi (jalur M11) | T11.10 | MT-T11.10-01 | Selesai (jalur M11, staging `36faea2`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199g | `MT-T11.10-03` | Tombol toggle 44/40 dan paket npm yang tidak terpakai (jalur M11) | T11.10 | MT-T11.10-02 | Selesai (jalur M11, staging `9787f4e`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199h | `MT-T11.10-05` | Rapikan `CONTROL_SIZE` yang berlebihan (jalur M11, setelah T11.8 di staging) | T11.10 | MT-T11.10-03 | Selesai (jalur M11, staging `84dd58b`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 199i | `MT-T11.10-06` | Selaraskan dokumen setelah T11.10 jalur M11 | T11.10 | MT-T11.10-05, MT-T11.8-03 | Selesai (jalur M11, staging `327b7b7`) | [m11-fase-2-lanjutan.md](m11-fase-2-lanjutan.md) |
| 200 | `MT-T12.1-01` | Token tema dan CSS odontogram terpisah (jalur A) | T12.1 | — | Selesai (jalur A, D-243, staging `dd3e596`) | [m12-fase-3.md](m12-fase-3.md) |
| 201 | `MT-T12.1-02` | Layout dan kerangka (jalur A) | T12.1 | MT-T12.1-01 | Selesai (jalur A, D-243, staging `dd3e596`) | [m12-fase-3.md](m12-fase-3.md) |
| 202 | `MT-T12.1-03` | Komponen kit dipakai semestinya pada berkas jalur A (jalur A) | T12.1 | MT-T12.1-02 | Selesai (jalur A, D-243, staging `dd3e596`) | [m12-fase-3.md](m12-fase-3.md) |
| 203 | `MT-T12.1-04` | Catatan dokumen dan uji jalur A (jalur A) | T12.1 | MT-T12.1-03 | Selesai (jalur A, D-243, staging `dd3e596`) | [m12-fase-3.md](m12-fase-3.md) |
| 203a | `MT-T12.1-05` | Selector tema pada test F2 milik jalur lain dan bahan keputusan (jalur A, susulan) | T12.1 | MT-T12.1-04 | Selesai (jalur A, D-243, staging `dd3e596`) | [jalur/m12-a-catatan.md](jalur/m12-a-catatan.md) |
| 203b | `MT-T12.1-06` | Harapan ukuran mengikuti lembar inset, D-257 (jalur A, susulan) | T12.1 | MT-T12.1-05 | Selesai (jalur A, D-243, staging `dd3e596`) | [jalur/m12-a-catatan.md](jalur/m12-a-catatan.md) |
| 204 | `MT-T12.2-01` | Test merah backend periodontal (jalur B) | T12.2 | — | Selesai (jalur B, staging `ba94289`) | [m12-fase-3.md](m12-fase-3.md) |
| 205 | `MT-T12.2-02` | Skema, model, enum, action (jalur B) | T12.2 | MT-T12.2-01 | Selesai (jalur B, staging `ba94289`) | [m12-fase-3.md](m12-fase-3.md) |
| 206 | `MT-T12.2-03` | Controller, request, resource, route (jalur B) | T12.2 | MT-T12.2-02 | Selesai (jalur B, staging `ba94289`) | [m12-fase-3.md](m12-fase-3.md) |
| 207 | `MT-T12.2-04` | Catatan dokumen dan F2 jalur B (jalur B) | T12.2 | MT-T12.2-03 | Selesai (jalur B, staging `ba94289`) | [m12-fase-3.md](m12-fase-3.md) |
| 208 | `MT-T12.3-01` | `ui/table` (jalur D) | T12.3 | — | Selesai (jalur D, staging `ba27a92`) | [m12-fase-3.md](m12-fase-3.md) |
| 209 | `MT-T12.3-02` | `ui/pagination`, kolom cari, "Tampilkan selengkapnya" (jalur D) | T12.3 | MT-T12.3-01 | Selesai (jalur D, staging `ba27a92`) | [m12-fase-3.md](m12-fase-3.md) |
| 210 | `MT-T12.3-03` | Helper backend paginasi + cari (jalur D, bersyarat) | T12.3 | MT-T12.3-02 | Selesai (jalur D, staging `ba27a92`) | [m12-fase-3.md](m12-fase-3.md) |
| 211 | `MT-T12.4a-01` | Usulan pengurangan menu (jalur C, dokumen saja) | T12.4a | — | Selesai (jalur C, staging `d67d490`) | [m12-fase-3.md](m12-fase-3.md) |
| 212 | `MT-T12.4b-01` | Terapkan opsi menu pilihan user (jalur C) | T12.4b | MT-T12.4a-01, pilihan user (D-256) | Selesai (jalur H, staging `3556f21`) | [m12-fase-3.md](m12-fase-3.md) |
| 213 | `MT-T12.5-01` | Desain pemecahan odontogram dan antarmuka dibekukan (jalur E1, dikerjakan Opus) | T12.5 | T12.1, T12.2 di `staging` | Selesai (jalur E1) | [m12-fase-3.md](m12-fase-3.md) |
| 213a | `MT-T12.5-02a` | Kerangka antarmuka E1 ke `staging` (jalur E1) | T12.5 | MT-T12.5-01, T12.1, T12.2 di `staging` | Selesai (jalur E1, staging `ff4d2c5`) | [m12-fase-3.md](m12-fase-3.md) |
| 214 | `MT-T12.5-02` | Geometri gigi sebagai data dan fungsi kecil (jalur E1) | T12.5 | MT-T12.5-01 | Selesai (jalur E1, staging `799dd20`) | [m12-fase-3.md](m12-fase-3.md) |
| 215 | `MT-T12.5-03` | Gambar, grafik rahang, garis gusi: token dan konstanta (jalur E1) | T12.5 | MT-T12.5-02 | Selesai (jalur E1, staging `799dd20`) | [m12-fase-3.md](m12-fase-3.md) |
| 216 | `MT-T12.6-01` | Port dan pecah panel/inspector/detail/probing (jalur E2) | T12.6 | MT-T12.5-01, T12.2 di `staging` | Selesai (jalur E2, staging `0ed7dcf`) | [m12-fase-3.md](m12-fase-3.md) |
| 217 | `MT-T12.6-02` | Hapus kode mati (jalur E2) | T12.6 | MT-T12.6-01 | Selesai (jalur E2, staging `0ed7dcf`) | [m12-fase-3.md](m12-fase-3.md) |
| 218 | `MT-T12.6-03` | Test berdasarkan perilaku dan Browser ditulis ulang (jalur E2) | T12.6 | MT-T12.6-02 | Selesai (jalur E2, staging `0ed7dcf`) | [m12-fase-3.md](m12-fase-3.md) |
| 219 | `MT-T12.7a-01` | `/staff/patients` tabel langsung + paginasi + cari (jalur F1) | T12.7a | T12.1, T12.3 di `staging` | Selesai (jalur F1, staging `807e6f3`) | [m12-fase-3.md](m12-fase-3.md) |
| 220 | `MT-T12.7a-02` | Tab pasien, riwayat, dan kontrol berpaginasi + cari (jalur F1) | T12.7a | MT-T12.7a-01 | Selesai (jalur F1, staging `807e6f3`) | [m12-fase-3.md](m12-fase-3.md) |
| 221 | `MT-T12.7b-01` | Halaman admin berpaginasi + cari (jalur F2) | T12.7b | T12.1, T12.3 di `staging` | Selesai (jalur F2a, staging `2fe80b6`) | [m12-fase-3.md](m12-fase-3.md) |
| 222 | `MT-T12.7b-02` | Halaman operasional berpaginasi + cari, responsif (jalur F2) | T12.7b | MT-T12.7b-01 | Selesai (jalur F2b, staging `e9d04c7`, data uji `da4070d`) | [m12-fase-3.md](m12-fase-3.md) |
| 223 | `MT-T12.8-01` | Selaraskan dokumen M12 (bergiliran per jalur) | T12.8 | semua jalur terkait di `staging` | Selesai (jalur I `939bffd`, jalur J `e733365`, jalur K `d7cac93` dan `e5112e1`; lihat No 224–226) | [m12-fase-3.md](m12-fase-3.md) |
| 223 | `MT-T12.7c-01` | Seragamkan pencarian daftar (jalur G) | T12.7c | T12.7a, T12.7b di `staging` | Selesai (jalur G, staging `4c2f632`) | [m12-fase-3.md](m12-fase-3.md) |
| 224 | `MT-T12.8a-01` | Selaraskan dokumen desain M12 (jalur I) | T12.8 | semua jalur kode di `staging` | Selesai (jalur I, staging `939bffd`) | [m12-fase-3.md](m12-fase-3.md) |
| 225 | `MT-T12.8b-01` | Selaraskan dokumen sistem, backend, test M12 (jalur J) | T12.8 | semua jalur kode di `staging` | Selesai (jalur J, staging `e733365`) | [m12-fase-3.md](m12-fase-3.md) |
| 226 | `MT-T12.8c-01` | Perbarui design/03 menu bersarang dan kerangka (jalur K) | T12.8 | MT-T12.4b | Selesai (jalur K, staging `d7cac93`; perapian MT-T12.8d `e5112e1`) | [m12-fase-3.md](m12-fase-3.md) |
| 227 | `MT-T13.1-01` | Paket dan test merah DataTable (jalur A) | T13.1 | — | Selesai (jalur A, staging `6f2f8f2`) | [m13-fase-4.md](m13-fase-4.md) |
| 228 | `MT-T13.1-02` | Komponen DataTable (jalur A) | T13.1 | MT-T13.1-01 | Selesai (jalur A, staging `6f2f8f2`) | [m13-fase-4.md](m13-fase-4.md) |
| 229 | `MT-T13.1-03` | `ListSort` backend (jalur A) | T13.1 | MT-T13.1-01 | Selesai (jalur A, staging `6f2f8f2`) | [m13-fase-4.md](m13-fase-4.md) |
| 230 | `MT-T13.1-04` | Dokumen dan F2 jalur A | T13.1 | MT-T13.1-02, MT-T13.1-03 | Selesai (jalur A, staging `6f2f8f2`) | [m13-fase-4.md](m13-fase-4.md) |
| 230a | `MT-T13.1-05` | Perbaikan `aria-sort` mengikuti URL (jalur A) | T13.1 | MT-T13.1-04 | Selesai (jalur A, staging `6f2f8f2`) | [jalur/m13-a-catatan.md](jalur/m13-a-catatan.md) |
| 231 | `MT-T13.2-01` | Test merah walk-in dokter (jalur B) | T13.2 | — | Selesai (jalur B, staging `5efcf81`) | [m13-fase-4.md](m13-fase-4.md) |
| 232 | `MT-T13.2-02` | Gerbang peran dan prop kemampuan (jalur B) | T13.2 | MT-T13.2-01 | Selesai (jalur B, staging `5efcf81`) | [m13-fase-4.md](m13-fase-4.md) |
| 233 | `MT-T13.2-03` | Dokumen dan F2 jalur B | T13.2 | MT-T13.2-02 | Selesai (jalur B, staging `5efcf81`) | [m13-fase-4.md](m13-fase-4.md) |
| 234 | `MT-T13.3-01` | Antrean ke DataTable (jalur C) | T13.3 | T13.1, T13.2 di `staging` | Selesai (jalur C, staging `fcfdf37`/`91d7f91`) | [m13-fase-4.md](m13-fase-4.md) |
| 235 | `MT-T13.3-02` | Persetujuan ke DataTable (jalur C) | T13.3 | MT-T13.3-01 | Selesai (jalur C, staging `fcfdf37`/`91d7f91`) | [m13-fase-4.md](m13-fase-4.md) |
| 235a | `MT-T13.3-03` | Antrean stabil saat polling, menggantikan D-269 (jalur C) | T13.3 | MT-T13.3-02 | Selesai (jalur C, staging `fcfdf37`/`91d7f91`) | [jalur/m13-c-catatan.md](jalur/m13-c-catatan.md) |
| 235b | `MT-T13.3-04` | `RowOpenButton` tidak menimpa baris di bawahnya (jalur C) | T13.3 | MT-T13.3-03 | Selesai (jalur C, staging `fcfdf37`/`91d7f91`) | [jalur/m13-c-catatan.md](jalur/m13-c-catatan.md) |
| 236 | `MT-T13.4-01` | Pasien ke DataTable (jalur D) | T13.4 | T13.1, T13.2 di `staging` | Selesai (jalur D, staging `54e95de`, `62f6493`) | [m13-fase-4.md](m13-fase-4.md) |
| 237 | `MT-T13.4-02` | Permintaan perubahan ke DataTable (jalur D) | T13.4 | MT-T13.4-01 | Selesai (jalur D, staging `54e95de`, `62f6493`) | [m13-fase-4.md](m13-fase-4.md) |
| 237a | `MT-T13.4-03` | Closure urut `void` agar PHPStan lulus (jalur D) | T13.4 | MT-T13.4-02 | Selesai (jalur D, staging `54e95de`, `62f6493`) | [jalur/m13-d-catatan.md](jalur/m13-d-catatan.md) |
| 237b | `MT-T13.4-04` | Nomor HP pasien satu baris (jalur D) | T13.4 | MT-T13.4-03 | Selesai (jalur D, staging `54e95de`, `62f6493`) | [jalur/m13-d-catatan.md](jalur/m13-d-catatan.md) |
| 238 | `MT-T13.5-01` | Sesi ke DataTable (jalur E) | T13.5 | T13.1, T13.2 di `staging` | Selesai (jalur E, staging `5655f1f`) | [m13-fase-4.md](m13-fase-4.md) |
| 239 | `MT-T13.5-02` | Asisten dan undangan ke DataTable (jalur E) | T13.5 | MT-T13.5-01 | Selesai (jalur E, staging `5655f1f`) | [m13-fase-4.md](m13-fase-4.md) |
| 240 | `MT-T13.5-03` | Delegasi ke DataTable (jalur E) | T13.5 | MT-T13.5-02 | Selesai (jalur E, staging `5655f1f`) | [m13-fase-4.md](m13-fase-4.md) |
| 241 | `MT-T13.6-01` | Bentuk data audit log menjadi `Paginated<T>` (jalur F) | T13.6 | T13.1 di `staging` | Selesai (jalur F, staging `21b5966`) | [m13-fase-4.md](m13-fase-4.md) |
| 242 | `MT-T13.6-02` | Audit log ke DataTable (jalur F) | T13.6 | MT-T13.6-01 | Selesai (jalur F, staging `21b5966`) | [m13-fase-4.md](m13-fase-4.md) |
| 243 | `MT-T13.7-01` | Integrasi test bersama dan dokumen (jalur G) | T13.7 | T13.3–T13.6 di `staging` | Selesai (jalur G, staging `9c79a6d`) | [m13-fase-4.md](m13-fase-4.md) |
| 244 | `MT-T13.8-01` | Backend aksi massal "Setujui yang dipilih" dan "Tandai tidak hadir" (jalur H) | T13.8 | — | Selesai (jalur H, staging `0d554d4`) | [jalur/m13-h-catatan.md](jalur/m13-h-catatan.md) |
| 245 | `MT-T13.8-02` | Tampilan aksi massal: bilah aksi dan dialog konfirmasi (jalur H) | T13.8 | MT-T13.8-01 | Selesai (jalur H, staging `0d554d4`) | [jalur/m13-h-catatan.md](jalur/m13-h-catatan.md) |
| 246 | `MT-T13.8-03` | Dokumen aksi massal (jalur H) | T13.8 | MT-T13.8-02 | Selesai (jalur H, staging `0d554d4`) | [jalur/m13-h-catatan.md](jalur/m13-h-catatan.md) |
| 247 | `MT-T13.9-01` | Kotak pilih disembunyikan di halaman tanpa aksi massal (jalur I) | T13.9 | — | Selesai (jalur I, staging `e51807f`) | [jalur/m13-i-catatan.md](jalur/m13-i-catatan.md) |
| 248 | `MT-T13.9-02` | Target sentuh tautan nama baris (jalur I) | T13.9 | MT-T13.9-01 | Selesai (jalur I, staging `e51807f`) | [jalur/m13-i-catatan.md](jalur/m13-i-catatan.md) |
| 249 | `MT-T13.10-01` | Komponen bersama: bingkai, baris kosong, DataTable, paginasi (jalur K1) | T13.10 | — | Selesai (jalur K1, staging `6d7bce7`) | [jalur/m13-k-catatan.md](jalur/m13-k-catatan.md) |
| 250 | `MT-T13.10-02` | Delapan Data Table berbingkai dengan keadaan kosong (jalur K1) | T13.10 | MT-T13.10-01 | Selesai (jalur K1, staging `6d7bce7`) | [jalur/m13-k-catatan.md](jalur/m13-k-catatan.md) |
| 251 | `MT-T13.10-03` | Verifikasi, dokumen, F2 tahap 1 (jalur K1) | T13.10 | MT-T13.10-02 | Selesai (jalur K1, staging `6d7bce7`) | [jalur/m13-k-catatan.md](jalur/m13-k-catatan.md) |
| 252 | `MT-T13.10-04` | Keadaan kosong tetap berbentuk tabel di delapan tabel `ui/table` lain (jalur K2) | T13.10 | MT-T13.10-03 | Selesai (jalur K2, staging `b5af2cd`) | [jalur/m13-l-catatan.md](jalur/m13-l-catatan.md) |
| 253 | `MT-T13.11-01` | `NearNowScheduleSeeder` juga membuat pendaftaran dan kunjungan uji (jalur J) | T13.11 | — | Selesai (jalur J, staging `22f1784`) | [jalur/m13-j-catatan.md](jalur/m13-j-catatan.md) |
<!-- INDEX:END -->
