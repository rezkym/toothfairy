# Laporan worker a-readme (README.md + indeks istilah)

Task `task_0c6574a882ab` (lanjutan `task_3c2b649f673b`), workspace `a-readme` dari `eed5048`. Berkas kerja; bukan acuan tiket.

## 1. Bukti baca

| Bahan | Fakta yang dibaca |
|---|---|
| Spec `a-dokumen/spec-a-readme.md` (§1–§6, §K.1–K.4) | §K.3 menetapkan 9 butir README dengan judul bagian persis (Peta baca, Struktur folder, Aturan dokumen, Aturan desain, Label sumber, Indeks istilah, Riwayat, Keputusan & alasan) ditambah header metadata; bila >±50 KB dipecah `README.md` + `README-indeks-istilah.md`. |
| WS `AGENTS.md` | §4 aturan commit D-22: hanya atas nama user, tanpa trailer `Co-Authored-By` Claude; §7: orchestrator Opus 5.5 high dan semua delegasi lewat Orca. |
| WS `SOUL.md` | A1 butir 3: tidak ada improve diam-diam, usulan dicatat sebagai DL berstatus Diusulkan; A3: push/merge `main` hanya atas izin user. |
| WS `CLAUDE.md` | Isinya 11 byte: satu baris `@AGENTS.md`. |
| WS `DESIGN.md` (akar lama) | Memuat "10 aturan emas" (aturan 1 keterbacaan menang [D-16], aturan 2 hanya mode terang [D-17]) dan peta dokumen desain. |
| WS `project_doc/README.md` | Urutan baca 11 dokumen + `design/` + `microtask/`; aturan konflik lama "PRD > decision log (Disetujui) > dokumen 02–09, 11" (TIDAK dibawa, D-474); riwayat terakhir 2026-12-05 (D-405). |
| `kontrak-struktur.md` | §3 bentuk folder, §4 template + header metadata, §2.3 indeks istilah "satu baris per istilah → berkas tujuan, tanpa definisi", §8 aturan git. |
| `rencana-disetujui.md` | Keputusan user 6 Des: README menyebut commit `52c8d6b` sebagai titik riwayat; `microtask/` dan `serah-terima/` tidak disalin; `_root/` milik A. |
| `HANDOFF-ORCHESTRATOR-DOCS.md` §3 | Register 125 baris; D-474 (satu pemilik + berhenti & lapor), D-473 (12.6, 12.8), D-490 (pecahan >50 KB, pola umum), D-419 (pecah temuan C); nomor tertinggi D-537. |
| `jawaban-7-12/hasil-bagian-7-12.md` §12.6–12.8 | 12.6 pilihan B (aturan halaman depan GitHub di `_root/AGENTS.md`); 12.7 rumusan 4 butir D-474; 12.8 penomoran lanjut dan D-406..D-412 tidak dipakai ulang. |
| `_proses/laporan-rapikan-peta.md` | Nama bagian `README.md` tidak punya daftar kanonik (§Peta baca, §Aturan dokumen, §Label sumber, §Indeks istilah dst. memakai nama dari baris peta). |
| Peta migrasi | 264 baris bertujuan `README.md`: p09 241, p02 13, p01 4, p10 3, p03 1, p05 1, p08 1. |
| `design/README.md` | Sudah punya `## Aturan desain` (6 butir) dan `## Label sumber desain`; README ini menautkan, tidak menyalin. |
| `05-code-style.md` §2 | 2.1 Bahasa, 2.2 Konvensi nama, 2.3 pola nama per jenis, 2.4 pesan validasi (anchor dipakai di indeks dan tabel pemilik istilah). |
| Header "Tujuan" 98 berkas | Dibaca lewat skrip; dipakai untuk kolom "Tujuan" tabel Struktur folder (diringkas). |

## 2. Berkas yang ditulis

| Berkas | Ukuran | Bagian |
|---|---|---|
| `README.md` | 35.500 byte (34,7 KB) | Header; Peta baca (Tugas ke berkas, Pemilik topik); Struktur folder (pohon + tabel akar, `_root/`, `domains/`, `design/`, `_proses/`); Aturan dokumen (Satu pemilik berhenti dan lapor, Kebutuhan dan penerimaan, Menulis dokumen, Mencatat); Aturan desain; Label sumber; Indeks istilah; Riwayat; Keputusan & alasan |
| `README-indeks-istilah.md` | 43.290 byte (42,3 KB) | Header; Daftar istilah (302 baris, tabel Istilah / Jenis / Definisi di) |
| `_proses/laporan-a-readme.md` | laporan ini | |

Pecahan D-490: gabungan 78,8 KB melewati ±50 KB, maka indeks dipisah. `## Indeks istilah` tetap ada di `README.md` (cara memakai, jumlah per jenis, tautan ke berkas pecahan).

### Baris peta
- Bertujuan `README.md`: **264**. Dibawa: **264**. Tidak dibawa: **0** (tidak ada baris bertindakan TIDAK-DISALIN pada tujuan ini).
- p01 (P01-006, -022, -043, -272) → Aturan dokumen, Label sumber (hierarki lama tidak ditulis, D-474).
- p02 (P02-001, -002, -004, -005, -006, -007, -008, -020, -091, -092, -093, -100, -109) → Peta baca (termasuk berkas akar `_root/*`), Label sumber, Aturan dokumen (Mencatat).
- p03-sd1-003, p05 P05-258, p08 design1-003, p10 DL1-003/-004/-060 → Aturan dokumen, Aturan desain, Keputusan & alasan (D-02).
- p09 (241): 237 baris istilah → 302 baris indeks (indeks juga memuat istilah dari §6 spec domain, 02-access role/permission, 05-code-style §2, design/05-ux-writing, design/03 dan design/04 yang tidak ada baris peta p09-nya). 4 baris tanpa istilah: P09-116 (Aturan dokumen, Label sumber), P09-122 dan P09-275 (Indeks istilah), P09-368 (indeks: "Format nomor (No. RM, nomor referensi)" menaut ke `design/05-ux-writing.md` §15.3). Nama istilah baris p09 yang ditulis berbeda di indeks (mis. "Lampiran medis" → "Lampiran", "Kode reset (dari klinik)" → "Kode reset dari klinik") dicek manual dan semuanya ada.

## 3. Indeks istilah (K.4)

- **Jumlah istilah di indeks: 302 baris** (143 istilah, 29 enum, 24 istilah komponen, 19 izin, 15 nilai kondisi gigi bawaan, 13 istilah navigasi, 5 role, 5 label UI, 5 penamaan, dan nilai enum lainnya; rinci di tabel README §Indeks istilah).
- **Verifikasi:** tiap tautan indeks diperiksa (berkas ada, anchor cocok slug judul bagian) dan tiap istilah dicari di bagian tujuannya (nama penuh atau bagian nama sebelum/sesudah tanda kurung) → 300 dari 302 ditemukan. Dua sisanya adalah judul topik, bukan istilah bertanda sendiri: `Aturan bahasa (dokumen, kode, teks layar, komentar)` → `05-code-style.md` §2.1 dan `Pola nama kelas, berkas, route, dan test` → §2.3. Keduanya dibiarkan sebagai pintu masuk ke bagian aturan.
- **Istilah tanpa definisi di mana pun (5)** — tidak dimasukkan ke indeks; A memutuskan (tulis definisinya atau buang rujukannya):
  1. `Kunjungan terakhir` — baris peta P09-156; spec `domains/06-clinical-records/spec.md` §6 tidak mendefinisikannya.
  2. `Permintaan izin tampilan` — P09-193; tidak ada definisi di spec 06 maupun 07.
  3. `Sesi sejak awal hari ini (zona cabang)` — P09-397; `domains/03-schedule-sessions/spec.md` §6 tidak mendefinisikannya.
  4. `Pemicu Select membungkus` — P09-170; `design/04-components/01-buttons-forms.md` tidak mendefinisikannya.
  5. `Ruang tetap (antrean)` — P09-182; `domains/05-queue/spec.md:172` hanya berbunyi "Lihat penempatan di UI §2", sedangkan `domains/05-queue/ui.md` §2 tidak memuat istilah itu.
- **Istilah ganda (berkas + baris) dan pemilik yang dipilih** — baris selain pemilik tidak ditulis di indeks:

  | Istilah | Pemilik di indeks (menurut kontrak §5) | Juga ditulis di |
  |---|---|---|
  | Kode OTP | `domains/01-auth-account/spec.md:122` | `domains/12-whatsapp-service/spec.md:239` |
  | Dokter murni | `domains/02-access-organization/spec.md:235` | `domains/04-booking/spec.md:283` |
  | Nomor antrean | `domains/05-queue/spec.md:165` | `domains/04-booking/spec.md:277` |
  | Masa simpan | `domains/10-reports-audit/spec.md:293` | `domains/11-admin-settings/spec.md:195` |
  | Kelompok terkunci | `domains/10-reports-audit/spec.md:294` | `domains/11-admin-settings/spec.md:196` |
  | Kontak bantuan | `domains/11-admin-settings/spec.md:194` | `domains/12-whatsapp-service/spec.md:238` |

- **Nama sama, arti berbeda (keduanya ada di indeks):** `cancelled` sebagai nilai `SessionState` (`03-schedule-sessions/spec.md:168`) dan nilai `AppointmentStatus` (`04-booking/spec.md:301`). Dua istilah mirip yang berdiri sendiri: "Toleransi keterlambatan" (`02-access-organization/spec.md:231`) dan "Toleransi pasien terlambat (pengaturan dokter)" (`03-schedule-sessions/spec.md:158`); A mungkin ingin memastikan keduanya memang dua hal.
- **Baris penunjuk (bukan definisi) yang tidak dimasukkan:** `domains/05-queue/spec.md:168–170` (Toleransi, Jadwal mundur, Jam mulai praktik sebenarnya → sudah diindeks ke 03) dan `domains/09-notifications/spec.md:379, 380, 385` (Lonceng, Panel notifikasi → diindeks ke `design/04-components/05-overlays-feedback.md` §6; Jadwal mundur → 03).
- Baris `(tampilan tambahan)` di `domains/06-clinical-records/spec.md:363` adalah baris tabel tampilan, bukan istilah; tidak diindeks.

## 4. Pemeriksaan tautan

- Perintah: skrip Python (scratchpad sesi, `checklinks.py README.md README-indeks-istilah.md`) yang mengurai semua `[teks](tujuan)` di luar blok kode, memeriksa berkas ada, lalu anchor = slug GitHub dari judul (huruf kecil, buang tanda baca, spasi menjadi `-`, akhiran `-1` untuk judul kembar) atau `<a id>`.
- Hasil: **533 tautan, 0 rusak**. 34 tautan ke berkas worker A lain (`01-product.md`, `08-roadmap-status.md`, `09-open-items.md`, `_root/*.md`) tidak diperiksa isinya (pengecualian §3.4); anchor `09-open-items.md#cara-memakai` dan `#pekerjaan-kode-terpisah` saya cocokkan manual dengan `git show docs/project-doc-update:project_doc_update/09-open-items.md` (judul `## Cara memakai` dan `<a id="pekerjaan-kode-terpisah">` ada).
- Rujukan `README.md` dari berkas lain: `grep -rn "README.md" project_doc_update --include='*.md'` (di luar `_proses/`) menemukan 36 berkas (sebagian besar hanya tautan di baris "Baca bersama" ke `README.md` lokal `design/` atau `design/04-components/`, atau tautan umum ke README ini). Bagian README yang dirujuk dengan "§": **Aturan dokumen** (`05-code-style.md` ×4, `06-testing.md`, `README-indeks-istilah.md`), **Indeks istilah** (`05-code-style.md` ×2, `design/05-ux-writing.md` ×3, `domains/10-reports-audit/spec.md`), **Aturan desain** (`design/01-principles-brand.md` → `design/README.md`, yang punya bagian itu). Semua bagian tersebut ada di `README.md` (judul persis) atau `design/README.md`. Rujukan `peta tugas` (`05-code-style.md` baris 8 dan 210) dipenuhi oleh `## Peta baca`. Rujukan `README.md` di `07-environments.md:40` adalah README akar repo, bukan berkas ini.

## 5. Keputusan (D-xx) yang dipakai

D-474 (Aturan dokumen, Pemilik topik, Keputusan & alasan); D-473 butir 12.6 (berkas akar `_root/AGENTS.md`) dan 12.8 (penomoran lanjut, D-406..D-412 tidak dipakai ulang); D-490 (pecahan README + indeks, tabel Struktur folder memuat semua pecahan); D-01 dan D-02 (Aturan dokumen; alasan D-01 dari `05-code-style.md` §8, alasan D-02 dari peta P10-DL1-060). D-419 sengaja **tidak** ditulis di README (hanya menyangkut berkas kerja `_proses/temuan-c*.md`, spec menyebut "bila relevan"; alasannya tidak tertulis di register). D-406..D-412 hanya disebut sebagai nomor yang tidak dipakai ulang.

## 6. Ditanyakan ke A dan jawabannya

Pertanyaan `msg_fd43b655cb37`; jawaban `msg_92892ede553f`:
1. Tempat pencatatan nomor D/DL/OQ berikutnya → pilihan (a): `09-open-items.md` bagian "Cara memakai"; README menautkan `09-open-items.md#cara-memakai` dan menyebut D-406..D-412 tidak dipakai ulang; angka (D-538, DL-61, OQ-162) **tidak** ditulis di README.
2. Aturan "dokumen produk hanya diubah atas permintaan user" → dibawa ke README §Aturan dokumen (Kebutuhan dan penerimaan) sebagai "Isi `01-product.md` (kebutuhan dan keputusan produk) hanya diubah atas permintaan user." **Ini keputusan A yang bisa dibatalkan user** (D-474 tidak membahasnya; peta P02-008 BERLAKU-SEBAGIAN).

## 7. Di luar cakupan (tidak dikerjakan)

- Lima istilah tanpa definisi di atas (A memutuskan: tulis definisi di domain pemilik atau hapus rujukan peta).
- Dua istilah "Toleransi" mirip (02 dan 03) dan enam istilah ganda: bila A ingin satu definisi saja, baris di berkas bukan-pemilik perlu diganti tautan (berkas B/C, bukan milik saya).
- Tabel Struktur folder bagian akar memakai ringkasan tujuan buatan saya (satu baris), bukan salinan header; bila header berubah, baris ini perlu diperbarui (sudah dapat dibangkitkan ulang dari `find`).
- Berkas `01-product.md`, `08-roadmap-status.md`, `09-open-items.md`, `_root/*.md` tidak ada di workspace ini; ringkasan tujuannya di tabel mengikuti kontrak §3 dan harus dicocokkan A dengan header berkas aslinya saat integrasi.

## 8. Risiko

- Bila A mengganti nama bagian README (mis. "Peta baca"), enam berkas yang merujuknya harus diubah bersamaan.
- Indeks memuat 302 baris yang diverifikasi terhadap isi berkas pada `eed5048`; perubahan §6 spec setelah itu membuat indeks tertinggal sampai dibangkitkan ulang.
- Berkas B/C tidak diubah; tautan rusak atau istilah ganda yang ditemukan hanya dicatat di bagian 3.

## 9. Git

Satu commit, pesan `docs(update): tulis README project_doc_update`, author = identitas `git config` user, tanpa trailer. Hash dan `git show --stat` dilaporkan di pesan `worker_done`.
