# Laporan perbaikan peta R2 — p03, p04, p06, p07

Pekerja: worker penulis (Orca, task `task_34748dddac2b`). Cakupan: `peta-migrasi-p03-sd1.md`, `peta-migrasi-p04-sd2.md`, `peta-migrasi-p06-test1.md`, `peta-migrasi-p07-test2.md` (semua di `project_doc_update/_proses/`). Gerbang G2: keempat peta siap dipakai tim B dan C.

## 1. Bukti baca (satu fakta per bahan)

| Bahan | Fakta yang dipakai |
|---|---|
| `AGENTS.md` / `CLAUDE.md` proyek | Commit hanya atas nama user, tanpa trailer Co-Authored-By dan tanpa penyebutan AI (D-22); tidak boleh push, rebase, amend. |
| `spec-umum.md` (perbaikan peta) | Ragu R-a/b/c/d/e punya aturan masing-masing; R-d tanpa jawaban tetap `Ragu: Ya: menunggu user`; baris keputusan wajib memuat "diubah user: D-4xx". |
| `spec-R2.md` | Hanya empat peta + laporan ini yang boleh diubah; ada daftar perhatian khusus (baris 104–106, delegasi, dashboard, 778–785, 1801–1803, PDF, No. RM, glossary, paginasi 20, tiga TIDAK-DISALIN keliru). |
| `laporan-R2.md` (peninjau) | 21 temuan; TANPA-TEMPAT p04 8 butir; Ragu 183 (p03 26, p04 24, p06 106, p07 27); TIDAK-DISALIN 122. |
| `HANDOFF-ORCHESTRATOR-DOCS.md` §3 | Register keputusan D-413..D-488; nomor berikutnya D-489; D-439 menghapus izin langsung per akun; D-466 kuota maksimal 10 per cabang; D-474 mengganti urutan "dokumen menang" dengan "satu pemilik + berhenti & lapor". |
| `hasil-bagian-7-12.md` Bagian 12 | 12.16: ">5 sesi per hari bila dijalankan ulang" = keterbatasan alat uji; 12.20: ukuran/bentuk komponen belum diputuskan dicatat sebagai hal terbuka; 12.22: hapus permanen hanya untuk data bukan medis. |
| `kesepakatan-rbac.md` | Hak hanya dari role (+cabang Admin, profil dokter, assignment asisten); izin langsung dibersihkan sekali dan diaudit. |
| `kesepakatan-label-log.md` | Masa simpan audit per kelompok (D-451); empat kelompok terkunci selamanya. |
| `kesepakatan-antrean-publik.md` | Ringkasan antrean publik hanya membaca; penandaan Terlambat oleh scheduler tiap menit (D-452). |
| `kesepakatan-whatsapp.md` | Nomor utama (OTP) + nomor per cabang (D-481); service punya antrean dan database sendiri (D-483); kirim ulang OTP 30→60→120 dtk (D-478). |
| `jawaban-4-6/hasil-bagian-4-6.md` | Dibaca sebagai konteks; tidak ada butir yang saya kutip langsung. Keputusannya terpakai lewat register D-4xx. |
| `kontrak-struktur.md` §3–§5 | Pemilik: delegasi dan No. RM → 06; dashboard petugas → 04; `admin/tooth-conditions` → 07; page `admin/whatsapp` → 11; job/klien kirim → 12; komponen desain `04-components/` punya `README` + lima berkas bernomor 01–05. |
| Keempat peta | Dibaca per potongan sampai habis (p03 170 baris, p04 148, p06 255, p07 263 satuan). |
| `project_doc/08-testing.md` baris 99–108 dan 1801–1805 | 104–106 memuat aturan factory/seeder (sudah dicakup P06-018); 1801–1803 memuat hasil hijau, cek UI dan catatan [VERIFIKASI]; baris 1804 kosong. |

## 2. Tabel per temuan peninjau

| No | Temuan | Tindakan (baris peta) | Status |
|---|---|---|---|
| 1 | p06 baris 104–106 tak terpetakan | Skrip rentang atas seluruh kolom Sumber p06: baris non-kosong yang tak tercakup hanya 262, 264–265, 374, 528–529 (pengantar tabel). 104–106 sudah ada di Sumber P06-018 ("99–102, 104–106"). Tujuan P06-018 diperjelas (`ToothConditionSeeder` ditautkan dari `domains/07-odontogram/data.md` §5); bullet ringkasan p06 diperbarui. Tidak ada baris baru. | Diperbaiki (temuan tidak tepat, dijelaskan) |
| 2 | Delegasi p06 → 02 vs kontrak 06 | P06-220..225 dipindah ke `domains/06-clinical-records/*`, "(atau …)" dibuang; P06-023, 122, 158 (bagian delegasi), 118 ke 06 dengan tautan dari 02. | Diperbaiki |
| 3 | Dashboard petugas p06 → 05/10 | P06-232, 233 → `domains/04-booking/*`; "Buka antrean" ditautkan ke 05. D-464 dicatat. | Diperbaiki |
| 4 | Baris 778–785 dipetakan dua kali | P04-SD2-001..003 dihapus; header, ringkasan dan "Baris sumber dicakup" p04 jadi 786–2175 (1.390/1.390); Pp03-sd1-169 → PECAH dengan tambahan `07-environments.md` §Lokal. | Diperbaiki |
| 5 | Baris 1801–1803 tak terpetakan | P06-255: Sumber 1795–1803, ringkasan memuat hasil hijau/cek UI/[VERIFIKASI]; catatan calon temuan "HP mentah di pemilih akun"; p07 diberi catatan pelengkap. | Diperbaiki |
| 6 | PDF ringkasan p06-201 → 07 | P06-201 utama `domains/06-clinical-records/spec.md` §4 + backend; 07 hanya tautan grafik. | Diperbaiki |
| 7 | No. RM tidak konsisten | P06-012, 019, 249 → `domains/06-clinical-records/tests.md` §3 (+ tautan `06-testing.md` §Konvensi factory & data). | Diperbaiki |
| 8 | P06-224 `_root/glossary.md` | → `domains/06-clinical-records/spec.md` §6 + `design/05-ux-writing.md`. | Diperbaiki |
| 9 | P06-218 "paginasi 20" | Angka 20 tidak dibawa; aturan 1..MAX_PER_PAGE (sekarang 50) sesuai D-471 (T-C066); catatan serupa di P06-096, 169, P07-test2-004, 005. | Diperbaiki |
| 10 | P06-119 salah TIDAK-DISALIN | PECAH → `domains/06-clinical-records/tests.md` §2. | Diperbaiki |
| 11 | P07-test2-221 | PECAH → `07-environments.md` §CI GitHub. | Diperbaiki |
| 12 | P07-test2-214 | PECAH → `06-testing.md` §Keputusan & alasan. | Diperbaiki |
| 13 | Tujuan `design/04-components/` tanpa berkas / TANPA-TEMPAT | p04: 075, 085, 086, 087, 091, 092, 095, 119. p06: 080, 092, 096, 097, 098, 100, 101, 102, 103, 111, 113, 114, 115, 124, 127, 150, 156, 158, 160, 162, 164, 167, 169, 173, 175, 184, 206, 211, 227, 229, 234, 237, 250, 251. Tabs (P06-124) → `README.md` bagian indeks komponen lain, atas keputusan A. | Diperbaiki |
| 14 | P06-251 `design/` pembuka | → `_root/DESIGN.md` (rumusan baru mengikuti D-474) + tautan dari `design/README.md`, atas keputusan A. | Diperbaiki |
| 15 | Tujuan generik P06-083, 155, 167 | Berkas pasti per domain disebut; 167 → `domains/12-whatsapp-service/tests.md` §2. | Diperbaiki |
| 16 | HP akun nonaktif 01 vs 02 | Pp03-sd1-018, P04-SD2-045, P06-172: utama 02-access-organization, tautan dari 01. | Diperbaiki |
| 17 | DL "status tak tertulis" | 20 baris p06 (001, 006, 188, 194, 197, 198, 199, 204, 209, 214, 226, 228, 230, 231, 235, 242, 245, 246, 247, 253) diisi BERLAKU atau BERLAKU-SEBAGIAN dengan butir; DL-53 lewat D-31. | Diperbaiki |
| 18 | P06-229 polling/flash | → `02-architecture.md` §Polling/§Alur request + `05-overlays-feedback.md` (toast); sisa risiko sesi → `09-open-items.md`. | Diperbaiki |
| 19 | Risiko >50 KB | Hanya dicatat (bagian 6). | Dicatat |
| 20 | P06-173 dua rentang | Sumber memakai satu rentang 822–856. | Diperbaiki |
| 21 | Gaya | p04: `—` di Tujuan TIDAK-DISALIN diganti `-` (7 baris). Awalan "Ragu:" di p06 dan `—` di p07 tidak diubah (opsional, tidak mengubah arti). | Sebagian (opsional) |

Penyelesaian Ragu per kelompok: R-a → tujuan utama + "+ tautan dari …" di Catatan, Ragu `Tidak`. R-b → status baris 11 decision log lama; OQ-05, OQ-12, OQ-10 (p03-105, 123, p06-200), OQ-51 (p06-160), OQ-110 (p06-080), OQ-67/68 (p03-164/146, p06-068) = `OQ-TERBUKA` dengan butir; OQ-72 terjawab D-434 (p03-159). R-c → nama berkas final. R-d → nomor keputusan di Catatan: 12.9, 12.10 (p03-034), 12.12, 12.13 (p04-143), 12.14, 12.15, 12.16, 12.17, 12.20, 12.22, 12.23, 12.24; D-439 (p04-098); D-414 (p06-036); D-478 (p06-192 diperiksa: kode sama dengan dokumen lama; p06-195 → satu tes Concurrency baru). p04-112 → hal terbuka baru di `09-open-items.md` merujuk D-98 (D-471, 10.8).

## 3. Angka per peta

Perintah (dijalankan di `project_doc_update/_proses/`; "sebelum" dari `git show HEAD:…`):

```
grep -E '^\| P' <peta> | grep -c 'TANPA-TEMPAT'          # TANPA-TEMPAT di tabel
grep -E '^\| P' <peta> | grep -cE '\| (Ragu: )?Ya: '    # baris Ragu
grep -E '^\| P' <peta> | grep -c '| TIDAK-DISALIN |'     # TIDAK-DISALIN
```

| Peta | Satuan sebelum → sesudah | TANPA-TEMPAT | Ragu | TIDAK-DISALIN | Baris Status/Tujuan berubah karena keputusan ("diubah user") |
|---|---|---|---|---|---|
| p03 | 170 → 170 | 0 → 0 | 26 → 0 | 20 → 20 | 15 (023, 027, 028, 029, 037, 038, 039, 040, 082, 090, 098, 099, 107, 143, 159) |
| p04 | 148 → 145 | 8 → 0 | 24 → 0 | 7 → 7 | 27 (026, 027, 031, 033, 036, 043–049 sebagian, 097, 098, 104, 110, 116, 123–126, 129, 130, 133, 135–138) |
| p06 | 255 → 255 | 0 → 0 | 106 → 0 | 32 → 29 | 25 (027, 036, 096, 118, 143, 169, 170, 182, 185, 186, 191–196, 198, 209, 218, 220, 225, 238, 239, 243, 251) |
| p07 | 263 → 263 | 0 → 0 | 27 → 0 | 63 → 61 | 19 (004, 005, 040, 041, 079, 103, 104, 113, 114, 140, 160, 177, 179, 180, 191, 209, 238, 239, 241) |

Selain baris di atas, banyak baris diberi catatan "sesuai D-4xx" (keputusan yang menegaskan isi lama), mis. D-444, D-469, D-477, D-473 (12.x).

Nomor keputusan yang dipakai: D-414, D-430, D-432, D-434, D-439, D-440, D-444, D-447, D-451, D-452, D-453, D-455, D-460, D-461, D-462, D-463, D-464, D-465, D-466, D-469, D-471, D-473, D-474, D-475, D-477, D-478, D-479, D-480, D-481, D-482, D-483, D-485, D-486, D-487, D-488. (D-198/D-199 hanya disebut sebagai keputusan lama yang diubah D-483.)

## 4. C7 yang dikeluarkan dari TIDAK-DISALIN

| No | Tujuan baru |
|---|---|
| P06-119 | PECAH → `domains/06-clinical-records/tests.md` §2 (kunci `tab` setelah aksi, `use-current-url`, menu dokter, sheet D-174); layout berdampingan/Detail tetap tidak dibawa |
| P06-140 | PECAH → `06-testing.md` §Konvensi (run ulang bukan bukti hijau, D-471 T-C062) + `09-open-items.md` (test rawan gagal, 12.23) |
| P06-161 | PECAH → `09-open-items.md` (dua berkas test tidak stabil, 12.23) |
| P07-test2-214 | PECAH → `06-testing.md` §Keputusan & alasan (tanpa penjaga pemindai nomor mentah) |
| P07-test2-221 | PECAH → `07-environments.md` §CI GitHub (`npm run check` perlu `whatsapp-service/node_modules`) |

Dalam cakupan saya P10-084, P10-114, P10-553, P11-366 dan P05-284 tidak ada. P06-163 tetap TIDAK-DISALIN karena aturan 24px sudah dibawa lewat P06-160 dan P06-162.

## 5. Ragu yang tersisa dan R-d tanpa jawaban

- Ragu `Ya` tersisa: **0** di keempat peta.
- R-d tanpa jawaban: tidak ada. P06-252 dan P06-254 dijawab A (12.20 → hal terbuka): tujuan ditambah `09-open-items.md` §OQ ("OQ baru, nomor diberikan A saat menulis 09"). Baris itu tetap PECAH (bukan PINDAH seperti usul A) karena memuat juga susunan UI di `domains/04-booking/*`; hanya bagian yang belum diputuskan ke hal terbuka.
- OQ-TERBUKA (bukan Ragu): OQ-05, OQ-12, OQ-10, OQ-51, OQ-67, OQ-68, OQ-110 (masing-masing dengan tujuan `09-open-items.md`).

## 6. Risiko >50 KB dan di luar cakupan

Risiko >50 KB (tidak diubah, A memutuskan pemecahan): `domains/04-booking/tests.md`, `domains/02-access-organization/tests.md`, `06-testing.md`, `domains/01-auth-account/tests.md`, `domains/06-clinical-records/backend.md`, `design/04-components/04-data-table.md`, serta `domains/03-schedule-sessions/data.md` (seeder demo, P06-026..053). Perbaikan ini menambah beban `domains/06-clinical-records/*` (delegasi, No. RM, PDF), `domains/04-booking/*` (dashboard) dan `design/04-components/README.md` (Tabs).

Di luar cakupan (dicatat, tidak dikerjakan):
- "Keputusan & alasan" di berkas umum (`06-testing.md`, `design/*`) tidak didefinisikan di kontrak (hanya `spec.md` domain); beberapa baris peta menunjuk ke sana.
- `—` di kolom Tujuan p07 dan awalan "Ragu:" di p06 tidak diseragamkan.
- D-440 (Admin cabang boleh apa pun di cabangnya) hanya dicatat sebagai arah; tidak dieksekusi.
- Catatan kode yang bertentangan (mis. Policy yang memeriksa permission langsung, D-439) menjadi pekerjaan kode terpisah.
- P06-255: calon temuan "HP mentah di pemilih akun" belum diputuskan.

## 7. Komit

Satu komit, atas nama user (`git config`), tanpa trailer Co-Authored-By. Hash, `git show --stat` dan konfirmasi author dilaporkan di pesan `worker_done` (hash tidak bisa ditulis di dalam berkas yang ikut dikomit).
