# Laporan perbaikan peta R1

| Kunci | Isi |
|---|---|
| Cakupan | Peta p01 PRD, p02 akar dan p05 TRD/ERD/schema/gaya kode/keamanan |
| Acuan | Baseline dokumentasi `52c8d6b`, laporan peninjau R1 dan register keputusan D-413–D-488 |
| Bukti git | Hash dan `git show --stat` ada di `worker_done`. Identitas commit diambil dari `git config` user, tanpa trailer. |

## Bukti baca

| Bahan | Fakta |
|---|---|
| `spec-umum.md` dan spec khusus R1 | Tugas membatasi perubahan pada tiga peta dan satu laporan. Keputusan user harus terlihat pada baris terdampak meski peninjau tidak menyebutnya. |
| `AGENTS.md` | §7 membedakan worker penulis, penelusur dan peninjau. Berkas kerja diubah di child worktree Orca. |
| `SOUL.md` | A1 meminta pernyataan teknis bersumber dan keraguan dinyatakan terbuka. |
| `CLAUDE.md` | Satu baris `@AGENTS.md` memuat panduan yang sama. |
| `project_doc/README.md` | `[VERIFIKASI]` berarti perlu pemeriksaan langsung dan pembaruan dokumen. |
| `kontrak-struktur.md` | §4 menetapkan template domain dan target sekitar 50 KB per berkas. §5 menempatkan identitas pasien di domain 01 dan walk-in di domain 04. |
| `rencana-disetujui.md` | Peta diperiksa sebelum dipakai tim B dan C menulis dokumen akhir. |
| `spec-peta-umum.md` | Satu unit per judul atau blok topik. Satuan campuran membawa aturan aktif dan mencatat bagian historis. |
| `tinjau-peta/laporan-R1.md` | T-14 menemukan baris 302 di gaya kode belum dipetakan. T-20 memperkirakan risiko ukuran untuk tujuh berkas. |
| `HANDOFF-ORCHESTRATOR-DOCS.md` §3 | D-406–D-412 sudah dialokasikan ke GA. Register pekerjaan dokumentasi mulai D-413 dan nomor berikutnya D-489. |
| `jawaban-7-12/hasil-bagian-7-12.md` | 12.3 menyimpan status UAT/manual di roadmap dan menentukan lokasi hasil saat pekerjaan dimulai. 12.4 menempatkan verifikasi CI di bagian CI dokumen tes. |
| `rbac/kesepakatan-rbac.md` | Izin langsung per akun dicabut. Hak berasal dari peran dan lingkup. D-481 menyusul dengan pengecualian WhatsApp cabang. |
| `label-log/kesepakatan-label-log.md` | Lima aksi delegasi disimpan selamanya pada kelompok Hak ubah rekam medis. |
| `antrean-publik/kesepakatan-antrean-publik.md` | Ringkasan jadwal publik hanya membaca. Scheduler dan halaman berlogin tetap menandai Terlambat. |
| `whatsapp/kesepakatan-whatsapp.md` | Nomor utama dipakai untuk OTP. Pemberitahuan memakai nomor cabang dengan aturan fallback, dan service memiliki antrean sendiri. |
| `jawaban-4-6/hasil-bagian-4-6.md` | §6.1 menandai target performa belum terbukti. §6.2 merinci REPORT-01 per peran. |
| Peta p01 dan `01-prd.md` | BR-16 berada di P01-062. §9.1 baris 843 menjelaskan letak kolom antrean yang menggantikan rancangan tabel. |
| Peta p02 dan `09-implementation-plan.md` | P02-058 perlu mencakup rujukan template UAT pada baris 203 dan 211. |
| Peta p05 dan `07-security.md` | Baris 89 menyebut kondisi risiko `zend.exception_ignore_args=Off` dan mengarahkan pengaturan `On` di produksi. |
| `project_doc/10-decision-log.md` | Baris 11 menjawab OQ-39 dengan D-246. Baris 531 memuat status OQ PRD. |

## Temuan peninjau

| ID | Tindakan | Status |
|---|---|---|
| T-01 | Seragamkan tujuan non-domain pada ketiga peta. Contoh P01-029/042/068, P02-059, P05-035/079/268/270. Daftar bagian ada di bawah. | Diperbaiki |
| T-02 | P05-079/353 mengarah ke checklist TLS dan kesiapan produksi. | Diperbaiki |
| T-03 | P05-058/260 ke CI bertanda belum diverifikasi. P05-287/288/316 ke bagian produksi, ditautkan dari checklist keamanan. D-473 (12.4–12.5). | Diperbaiki |
| T-04 | P05-284 membawa middleware, galat 423 dan normalisasi nomor sebelum cek keunikan, termasuk akun nonaktif. | Diperbaiki |
| T-05 | P01-027 hanya mencakup frasa dicoret pada baris 210. P01-026 membawa anotasi cabang dan undangan dokter pemilik. | Diperbaiki |
| T-06 | P01-071/077/083/102/108/128/140/171 menjelaskan bagian yang ditinggal dan unit yang membawa aturan. | Diperbaiki |
| T-07 | P02-057 membawa status pekerjaan serah terima ke roadmap. Lokasi hasil ditentukan saat pekerjaan dimulai (D-473 12.3). | Diperbaiki |
| T-08 | P02-058 membawa status template UAT, mencakup baris 203 dan 211. P01-174 tetap memuat manual dan UAT sebagai syarat keluaran (D-473 12.3). | Diperbaiki |
| T-09 | P01-094, P02-050, P05-096/177 menetapkan `otp_challenges` di domain 01 dan catatan pengiriman di 12. | Diperbaiki |
| T-10 | P01-089, P02-024 dan P05-102/104/151/323 menetapkan `appointment_events` di domain 04. Domain 05 dan 10 menautkan. | Diperbaiki |
| T-11 | P01-092 dan P05-100/152/199 menempatkan definisi `number_sequences` di model data lintas domain. No. RM dan referensi pendaftaran menautkan. | Diperbaiki |
| T-12 | P02-041/082 dan P05-281/306/307 menetapkan halaman Pasien dan privasinya di 01. Pencarian walk-in di 04 mengikuti aturan privasi 01, panelnya di 08. | Diperbaiki |
| T-13 | P05-018 membawa pin exact dan batas engines ke backend 12 bersama P05-015. P05-020 memegang konfigurasi skrip instalasi. Bukti instalasi dan peringatannya tinggal di riwayat. | Diperbaiki |
| T-14 | P05-223 mencakup baris 302–311. | Diperbaiki |
| T-15 | P02-066 mencatat OQ-39 terjawab D-246. P02-079 mencatat pre-staging masuk staging 4 Desember 2026. | Diperbaiki |
| T-16 | P01-070/194 mencatat status OQ-15. P05-006/256/356 mencatat status DL-29, OQ-110, OQ-10 dan OQ-14, termasuk retensi terbaru. | Diperbaiki |
| T-17 | Status OQ PRD berasal dari baris 531. D-451 dan D-466/D-488 diperhitungkan pada baris terkait. | Diperbaiki, cek sumber |
| T-18 | Header p01 dan p02 merujuk path kontrak di `storage/logs/orca/docs-update/`. | Diperbaiki |
| T-19 | P05-184 memindahkan zona waktu ke model data dan nama cabang pilot ke seeder organisasi. | Diperbaiki |
| T-20 | Catat risiko ukuran untuk keputusan A, sesuai bagian Risiko. | Diperbaiki, dicatat |

## Nama bagian non-domain untuk penyelarasan

- `01-product.md` §Visi, §Masalah, §Ruang lingkup/non-goal, §Peran ringkas, §NFR & KPI, §DoD.
- `02-architecture.md` §Stack, §Struktur folder, §Lapisan, §Alur request, §Polling, §Scheduler, §Queue.
- `03-data-model.md` §Aturan DB umum, §ERD ringkas lintas domain, §FK sirkular, §Transaksi & locking.
- `04-security-privacy.md` §Ancaman, §Auth, §Otorisasi berlapis, §Privasi, §File, §Audit, §Secret, §Checklist.
- `06-testing.md` §Strategi, §Level, §Konvensi, §Pola Browser, §CI, §Cara menjalankan. Checklist menautkan tes wajib keamanan dari `tests.md §2` pada domain pemilik.
- `07-environments.md` §Lokal, §Docker staging, §CI GitHub, §.env, §Produksi (sebelum data nyata).
- `08-roadmap-status.md` §Status milestone/fitur, §Yang ditunda.
- `09-open-items.md` satu §OQ, plus bagian usulan DL yang menunggu user. Nomor OQ baru diberikan A saat menulis 09.

## Hasil pemeriksaan

| Peta | Satuan | Judul sumber | TANPA-TEMPAT sebelum → sesudah | Ragu sebelum → sesudah | TIDAK-DISALIN sebelum → sesudah | Baris keputusan user yang mengubah status atau tujuan |
|---|---:|---:|---:|---:|---:|---:|
| p01 | 274 | 103 | 0 → 0 | 16 → 0 | 43 → 43 | 86 |
| p02 | 126 | 40 | 1 → 0 | 26 → 1 | 22 → 21 | 16 |
| p05 | 356 | 119 | 0 → 0 | 59 → 0 | 15 → 13 | 67 |

Nomor keputusan pada baris yang status atau tujuannya berubah:

- p01: D-413, D-414, D-429, D-432, D-434, D-435, D-436, D-439, D-440, D-444, D-445, D-446, D-451, D-452, D-453, D-463, D-464, D-465, D-466, D-469, D-473, D-474, D-475, D-476, D-477, D-478, D-479, D-480, D-481, D-482, D-483, D-485, D-486, D-488.
- p02: D-439, D-463, D-466, D-468, D-469, D-473, D-474, D-481, D-483, D-488.
- p05: D-414, D-415, D-416, D-417, D-427, D-428, D-433, D-439, D-444, D-451, D-452, D-453, D-461, D-466, D-468, D-469, D-470, D-472, D-473, D-475, D-477, D-478, D-479, D-480, D-481, D-482, D-483, D-484, D-485, D-486, D-488.
- P05-284 juga memakai D-473 (12.2) untuk pengecualian C7 yang mempertahankan aturan aktif.

Perintah hitung dipakai untuk tiap peta. Untuk angka sebelum perubahan, ganti `cat "$p"` dengan `git show "HEAD:$p"` sebelum commit.

```sh
baris='^\| P[0-9]{2}-[0-9]+ \|.* \| (PINDAH|GABUNG|PECAH|TIDAK-DISALIN)( \([^|]*\))? \|'
cat "$p" | grep -Ec "$baris"
cat "$p" | grep -E "$baris" | grep -Ec ' \| TANPA-TEMPAT \|'
cat "$p" | grep -E "$baris" | grep -Ec ' \| Ya: [^|]* \|
```

Pemeriksaan baca-saja membandingkan daftar ID dengan baseline, memeriksa 10 kolom per baris utama dan menghitung judul sumber dengan pola `^#{2,4} `. Rentang p01 tetap menutup seluruh 1.546 baris dan Q1–Q64. Rentang p05 kini memuat baris 302 gaya kode. Judul p05 sebagian diwakili label bagian pada kolom Sumber, sesuai tinjauan R1. `git diff --check` bersih.

## C7 yang dibawa

| No | Tujuan aturan yang dibawa |
|---|---|
| P02-057 | `08-roadmap-status.md §Yang ditunda` untuk status laporan dan manual. Lokasi lama tinggal di riwayat. |
| P05-018 | `domains/12-whatsapp-service/backend.md §8` untuk pin paket dan batas engines. |
| P05-284 | `domains/01-auth-account/backend.md §1/§7` dan `spec.md §4` untuk perlindungan perubahan HP dan keunikan nomor. |

P01-027 tetap di daftar untuk frasa yang dicoret. Aturan aktif baris 191 dan 204 dibawa melalui P01-026.

## Ragu yang tersisa

- **P02-028** (R-d) menunggu user. Bahan yang dibaca tidak memuat jawaban khusus tentang penutupan label verifikasi nama paket dan langkah Pest Browser/Playwright pada tiket fondasi. Arah umum D-473 (12.23) menempatkan pemeriksaan teknis di pekerjaan terpisah.
- P01-105/106 tetap perlu verifikasi bentuk payload saat penulisan sesuai D-473 (12.10). P05-058/260 tetap bertanda belum diverifikasi di bagian CI. Keputusan tentang tempat dan perlakuan butir ini sudah ada.

## Risiko ukuran dan batas pekerjaan

Perkiraan kasar R1 dari rentang sumber: domain 01 `spec.md` sekitar 110 KB, 04 sekitar 84 KB, 05 sekitar 92 KB, 06 sekitar 80 KB, 02 sekitar 71 KB, `02-architecture.md` sekitar 62 KB, dan `01-product.md` sekitar 62 KB. Domain 03 sekitar 45 KB. Rentang bertumpang tindih, teks akhir dapat diringkas dan peta lain dapat menambah isi. Keputusan pemecahan ada pada A dan user.

Perubahan aplikasi, verifikasi CI/produksi, penulisan dokumen akhir, dan peta lain berada di luar cakupan. Pemeriksaan terbatas pada dokumen dan git sesuai kontrak.

```

Pemeriksaan baca-saja membandingkan daftar ID dengan baseline, memeriksa 10 kolom per baris utama dan menghitung judul sumber dengan pola `^#{2,4} `. Rentang p01 tetap menutup seluruh 1.546 baris dan Q1–Q64. Rentang p05 kini memuat baris 302 gaya kode. Judul p05 sebagian diwakili label bagian pada kolom Sumber, sesuai tinjauan R1. `git diff --check` bersih.

## C7 yang dibawa

| No | Tujuan aturan yang dibawa |
|---|---|
| P02-057 | `08-roadmap-status.md §Yang ditunda` untuk status laporan dan manual. Lokasi lama tinggal di riwayat. |
| P05-018 | `domains/12-whatsapp-service/backend.md §8` untuk pin paket dan batas engines. |
| P05-284 | `domains/01-auth-account/backend.md §1/§7` dan `spec.md §4` untuk perlindungan perubahan HP dan keunikan nomor. |

P01-027 tetap di daftar untuk frasa yang dicoret. Aturan aktif baris 191 dan 204 dibawa melalui P01-026.

## Ragu yang tersisa

- **P02-028** (R-d) menunggu user. Bahan yang dibaca tidak memuat jawaban khusus tentang penutupan label verifikasi nama paket dan langkah Pest Browser/Playwright pada tiket fondasi. Arah umum D-473 (12.23) menempatkan pemeriksaan teknis di pekerjaan terpisah.
- P01-105/106 tetap perlu verifikasi bentuk payload saat penulisan sesuai D-473 (12.10). P05-058/260 tetap bertanda belum diverifikasi di bagian CI. Keputusan tentang tempat dan perlakuan butir ini sudah ada.

## Risiko ukuran dan batas pekerjaan

Perkiraan kasar R1 dari rentang sumber: domain 01 `spec.md` sekitar 110 KB, 04 sekitar 84 KB, 05 sekitar 92 KB, 06 sekitar 80 KB, 02 sekitar 71 KB, `02-architecture.md` sekitar 62 KB, dan `01-product.md` sekitar 62 KB. Domain 03 sekitar 45 KB. Rentang bertumpang tindih, teks akhir dapat diringkas dan peta lain dapat menambah isi. Keputusan pemecahan ada pada A dan user.

Perubahan aplikasi, verifikasi CI/produksi, penulisan dokumen akhir, dan peta lain berada di luar cakupan. Pemeriksaan terbatas pada dokumen dan git sesuai kontrak.
