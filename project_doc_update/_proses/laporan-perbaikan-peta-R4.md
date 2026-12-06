# Laporan perbaikan peta migrasi R4 (decision log: p10-dl1 dan p11-dl2)

Pekerja: tugas "Spec khusus R4 — peta p10, p11 (decision log)". Berkas yang diubah: `peta-migrasi-p10-dl1.md`, `peta-migrasi-p11-dl2.md`, dan laporan ini. Tidak ada berkas lain yang disentuh (kode, `project_doc/`, peta lain, `JAWABAN-TEMUAN*.md`).

## 1. Bukti baca (satu fakta per sumber)

| Sumber | Fakta yang dibaca |
|---|---|
| `spec-umum.md` (perbaikan-peta) | Satu commit saja, pesan `docs(update): perbaiki peta migrasi p10 dan p11 sesuai tinjauan R4 dan keputusan user`, tanpa trailer dan tanpa menyebut AI. |
| `kontrak-struktur.md` §3–§5 | `design/04-components/` berisi README dan lima berkas (`01-buttons-forms` sampai `05-overlays-feedback`); target ukuran sekitar 50 KB per berkas tujuan. |
| `rencana-disetujui.md` | Nomor setelah D-405 dipakai branch Google Analytics (D-406..D-412), jadi tidak dipakai ulang. |
| `spec-peta-umum.md` | `BERLAKU-SEBAGIAN` harus menyebut butirnya, dan butir dengan tujuan berbeda dipecah per baris. |
| `laporan-R4.md` (tinjauan) | 18 temuan T-01..T-18, 1 TANPA-TEMPAT di p11 (P11-DL2-292), Ragu p10 = 23 dan p11 = 77. |
| `hasil-bagian-7-12.md` | 12.6 dipilih B: aturan halaman depan GitHub ditulis di `_root/AGENTS.md` tanpa berkas baru; 12.19 dan 12.20 dipilih B (hal terbuka). |
| `hasil-bagian-4-6.md` | D-455 (T-C045): Spasi MEMBUKA panel pada kotak tanpa `can_drag`. |
| `kesepakatan-rbac.md` | D-439: izin langsung per akun DIHAPUS; hak hanya dari role (+cabang, profil dokter, penugasan asisten). |
| `kesepakatan-label-log.md` | D-451: masa simpan audit per kelompok; empat kelompok terkunci selamanya (Rekam medis, Berkas medis, Hak ubah rekam medis, Pengaturan sistem). |
| `kesepakatan-antrean-publik.md` | D-452: ringkasan antrean publik hanya membaca; penandaan Terlambat oleh scheduler tiap menit dan halaman berlogin. |
| `kesepakatan-whatsapp.md` | D-481: user mengubah "satu nomor untuk semua" (OPS-02) menjadi nomor utama (OTP) + nomor per cabang (pemberitahuan). |
| `HANDOFF-ORCHESTRATOR-DOCS.md` §3 | Register keputusan user D-413..D-488; nomor berikutnya D-489. |
| `JAWABAN-TEMUAN.md` | 12.17 → P11-DL2-205; 12.23 → P11-DL2-055, 312, 347, 419; 12.6 → P11-DL2-292. |
| `project_doc/10-decision-log.md` baris 11 | "D-335..D-339 dan D-345..D-359 tidak dipakai" dan "D-375 dan D-377 (3) oleh D-378". |
| `AGENTS.md` repo | §4 aturan commit D-22: hanya atas nama user, tanpa trailer `Co-Authored-By` Claude. |

## 2. Temuan peninjau → tindakan → status

Baris di p10 diawali `P10-DL1-`, di p11 `P11-DL2-`. Akhiran huruf = baris baru.

| Temuan | Tindakan (No baris peta) | Status |
|---|---|---|
| T-01 BERLAKU polos padahal sebagian diganti (p11) | 079–084, 087–090, 099, 028, 030, 134, 187, 188, 189, 196, 216, 218–219, 221, 228, 255 → `BERLAKU-SEBAGIAN` dengan butir dan pengganti dari baris 11; D-308 (b) dipisah ke 188a (TIDAK-DISALIN + DIGANTI D-312 (U2)). D-324 (1)/(10) dan D-326 (2)–(3) disebut di status satu baris karena butirnya tidak punya baris sendiri. | Selesai |
| T-02 D-375 dan D-318 | 252, 253 → TIDAK-DISALIN + `DIGANTI (oleh D-378)`; 253a, 253b untuk butir (3)–(4); 208 → label "D-318 (2), (6)", butir 6 diganti D-360. | Selesai |
| T-03 aturan berlaku ter-TIDAK-DISALIN (p10) | 084 → `_root/AGENTS.md` + `_root/SOUL.md`; 114 → `_root/AGENTS.md` + `05-code-style.md` (push diganti D-401); 553 → `06-testing.md`. | Selesai |
| T-04 butir tanpa baris + label salah (p11) | Baris baru: 128a (D-270 (4)), 145a (D-278 (7)), 150a–b (D-282 (3)–(4)), 157a–b (D-289 (2)–(3)), 219a–f (D-326 (3)–(8)), 232a–b (D-341 (4)–(7)), 251a–c (D-374 (3)–(5)), 253a–b (D-375 (3)–(4)). Label dibetulkan: 158 → (4), 196 → (1)-(2), 197 → (3), 208, 232 → (2-3). | Selesai |
| T-05 D-177 (c)–(f), D-188 (e)–(g) (p10) | Baris baru 679a–d dan 751a–c. | Selesai |
| T-06 BERLAKU-SEBAGIAN tanpa butir (p11) | 33 baris diisi butir/pengganti dari baris 11 (lihat catatan jujur di §6). | Selesai |
| T-07 TIDAK-DIPAKAI untuk yang Disetujui | p10: 068, 069, 079, 089, 105, 137, 141, 144, 166, 605; p11: 075, 085, 104, 166, 170, 176, 288, 290 → `PROSES`. Sesudahnya tidak ada `TIDAK-DIPAKAI` (grep §3). | Selesai |
| T-08 OQ-33 (a), P10-405 | 437 → `OQ-TERJAWAB (oleh D-241: ditunda)` ke `08-roadmap-status.md §Yang ditunda`; P10-405 → `DIGANTI (oleh D-145)`. | Selesai |
| T-09 DL-47 palet | 366 → `BERLAKU-SEBAGIAN` (tema teal/mint diganti D-252, aksen pink tetap), PINDAH ke `design/02-design-tokens.md` (D-473 12.2). | Selesai |
| T-10 nama berkas komponen | 38 baris p11 diberi nama berkas final (01–05); 112 → `design/03-layout-navigation.md`; 223 → rujukan design/04 dicabut (domain 02 sudah cukup). Kalimat di Ringkasan angka p11 diperbarui. | Selesai |
| T-11 izin berkas jadi aturan (p10) | 637 dan 733 → TIDAK-DISALIN (catatan proses). | Selesai |
| T-12 ringkasan terpotong (p10) | 152, 204, 288, 384, 438, 456, 499, 672 dilengkapi. | Selesai |
| T-13 "alasan tidak tertulis" padahal ada alasan | Diuji dengan skrip pencari kata "karena/agar/supaya": 145 kandidat di p10, banyak bukan alasan keputusan (hasil berisik). Tidak diisi otomatis agar tidak mengarang alasan. | **Belum dikerjakan** (§5) |
| T-14 alasan keliru | P10-373 → alasan "pasien lama lintas praktik harus bisa ditemukan agar tidak dibuat ulang"; P10-076 → "alasan tidak tertulis". | Selesai |
| T-15 dua calon pemilik | P10-103 (ConsentType) dan P10-218 (AccountStatus) → satu pemilik, tautan dari domain lain (D-474). | Selesai; perlu cek silang p09 (§6) |
| T-16 GABUNG beberapa tujuan | Dibiarkan (opsi "Biarkan"); dijelaskan di catatan perbaikan kedua peta. | Dibiarkan |
| T-17 DIGANTI oleh kontrak | P10-067 dan P10-100 → `PROSES`. | Selesai |
| T-18 ukuran >50 KB | Hanya dicatat (§6). | Dicatat |
| C5 TANPA-TEMPAT | p10: 177, 180, 211, 229, 424, 715 diberi tujuan; p11: 292 → `_root/AGENTS.md §Aturan kerja` (D-473 12.6). | 0 tersisa |
| R-d (8 butir) | P10-337 → D-473 12.19; P10-560 → 12.20; P10-830 → 12.12; P11-055, 312, 347, 419 → 12.23; P11-205 → 12.17. Semua diberi catatan "sesuai D-473 (12.x)". | Semua terjawab |

## 3. Angka per berkas

Perintah yang dipakai (jalankan di akar repo; sebelum = `git show HEAD:<berkas>`):

```
grep -cE '^\| P1[01]-DL[12]-[0-9]+[a-z]? \|' <berkas>
grep -E '^\| P1[01]-DL[12]-' <berkas> | awk -F' \\| ' '$5 ~ /TANPA-TEMPAT/' | wc -l
grep -E '^\| P1[01]-DL[12]-' <berkas> | awk -F' \\| ' '{c=$10; sub(/ \|$/,"",c); if (c!="Tidak") n++} END{print n+0}'
grep -E '^\| P1[01]-DL[12]-' <berkas> | awk -F' \\| ' '$7 ~ /^TIDAK-DIPAKAI/' | wc -l
```

| Ukuran | p10-dl1 sebelum → sesudah | p11-dl2 sebelum → sesudah |
|---|---|---|
| Baris tabel | 838 → 845 (+7) | 494 → 515 (+21) |
| TANPA-TEMPAT (kolom Tujuan) | 6 → 0 | 1 → 0 |
| Ragu (kolom 10 bukan "Tidak") | 23 → 0 | 77 → 2 |
| TIDAK-DIPAKAI | 10 → 0 | 8 → 0 |
| TIDAK-DISALIN (kolom Tindakan) | 128 → 129 | 89 → 101 |
| Ukuran berkas | 338 KB (berkas kerja peta) | 239 KB |
| Baris berubah isinya | 91 baris | 172 baris |
| Baris ber-D-413..D-488 di Status/Catatan | 48 (26 "diubah user") | 76 (30 "diubah user", 4 "dijawab user", 34 "terkait user") |

"Terkait user" = hanya rujukan silang; aturan lama tidak berubah dan statusnya tidak diubah.

Nomor keputusan yang dipakai (selain keputusan lama D-400..D-405):
- p10: D-413, D-414, D-434, D-436, D-439, D-451, D-452, D-453, D-461, D-466, D-471, D-473, D-475, D-477, D-478, D-481, D-483, D-485, D-488.
- p11: D-413, D-414, D-418, D-420, D-421, D-422, D-429, D-430, D-431, D-433, D-434, D-435, D-436, D-437, D-438, D-439, D-440, D-441, D-442, D-451, D-452, D-453, D-456, D-459, D-461, D-464, D-465, D-466, D-469, D-472, D-473, D-475, D-477, D-478, D-481, D-482, D-483, D-485, D-486, D-488.
- Nomor baru: tidak ada. Perbaikan ini tidak membuat keputusan baru, jadi D-489 belum dipakai. D-406..D-412 tidak dipakai (hanya P10-010 menyebut "D-406" sebagai nomor berikutnya pada snapshot, tetap TIDAK-DISALIN).

Contoh keputusan user yang sudah diterapkan: D-198/D-199 → D-483 (P10-798, 813, 822, 823, 825); WhatsApp hanya OTP → D-453 dan terkait (P10-370, 355, 378, 379: D-453, D-436, D-434); satu nomor → D-481 (P10-799, 806; P11-004, 006, 073, 083); izin langsung per akun → D-439 (P10-216, 222, 230, 323, 326; P11-012, 026, 027, 033, 041, 090, 099); retensi audit → D-451 (P10-620, 640; P11-036, 046, 383); D-98 → baris OQ baru di `09-open-items.md` lewat D-471 (P10-293); D-286, D-305, D-316 (P11-154, 185, 198, 203).

## 4. Baris yang dikeluarkan dari TIDAK-DISALIN (C7) dan yang masuk

Keluar dari TIDAK-DISALIN (aturan yang masih berlaku, kini dibawa):

| No | Tujuan baru |
|---|---|
| P10-DL1-084 | `_root/AGENTS.md` + `_root/SOUL.md` (PECAH) |
| P10-DL1-114 | `_root/AGENTS.md` + `05-code-style.md` (BERLAKU-SEBAGIAN; push diganti D-401) |
| P10-DL1-553 | `06-testing.md §Konvensi` |
| P11-DL2-366 | `design/02-design-tokens.md` (BERLAKU-SEBAGIAN; aksen pink) |

Masuk TIDAK-DISALIN (dengan alasan tertulis): P10-637 dan 733 (izin berkas, T-11); P10-679d (diganti D-288/D-290/D-294); P10-751c (proses); P11-252, 253 (diganti D-378); P11-480 (OQ-72 dijawab D-434); dan baris baru bertindakan TIDAK-DISALIN: P11-011a, 128a, 145a, 150b, 188a, 232b, 251b, 251c, 253a, 253b (butir proses, duplikat, atau diganti).

## 5. Ragu yang tersisa dan R-d tanpa jawaban

- R-d tanpa jawaban: tidak ada (delapan butir R-d semuanya punya jawaban D-473).
- Ragu tersisa (2, keduanya p11, `Ragu: Ya`):
  - P11-DL2-453 (OQ-47 (a,b,d-g)): keadaan terbaru tiap sub-butir belum dicek satu per satu; (d) beririsan dengan OQ-56.
  - P11-DL2-465 (OQ-56 terbuka): sisa butir belum dibandingkan satu per satu dengan perampingan D-405.
  - Keduanya butuh pembacaan OQ-47/OQ-56 dan D-405 butir per butir; tidak dijawab oleh baris 11 maupun saran peninjau, jadi tidak ditebak.
- Belum dikerjakan: T-13 (alasan singkat). Alasannya: pencarian kata "karena/agar" menghasilkan 145 kandidat di p10 dengan banyak kalimat yang bukan alasan keputusan; mengisi otomatis berisiko mengarang. Sisa kolom "alasan tidak tertulis" tidak fatal menurut tinjauan R4.

## 6. Risiko, batasan, dan di luar cakupan

Risiko ukuran >50 KB (T-18, hanya dicatat; perkiraan peninjau): `domains/06-clinical-records/spec.md` ±113 KB, `04-booking/spec.md` ±99 KB, `01-auth-account/spec.md` ±98 KB, `02-access-organization/spec.md` ±93 KB, `08-assistant-calendar/spec.md` ±90 KB dan `ui.md` ±85 KB, `design/04-components/` ±80 KB (kini dibagi lima berkas), `10-reports-audit/spec.md` ±60 KB, `06-clinical-records/ui.md` ±54 KB, `03-schedule-sessions/spec.md` ±52 KB. Peta p10 dan p11 sendiri (338 KB dan 239 KB) adalah berkas kerja, bukan dokumen tujuan.

Batasan jujur:
- Untuk sekitar 19 baris p11 yang oleh peninjau "tetap ragu" (mis. 052, 056–059, 117, 118, 138, 144, 194, 210, 222, 230, 238, 243, 247), nama bagian yang diganti diambil dari catatan Ragu peta awal (nama keputusan penggantinya), bukan dari membaca ulang teks tiap keputusan pengganti. Penulis dokumen tetap membaca keputusan penggantinya.
- P11-218 (D-326 (1)) dan beberapa pembatasan butir (D-324 (1)/(10), D-326 (2)–(3)) dibuat konservatif: butirnya disebut di satu baris karena sumber tidak memisahkannya sebagai butir tersendiri.
- P11-134 (D-273 (2)) dan P11-139 ditafsirkan sebagian: bagian "tetap di dalam tabel" berlaku, cara keluar dari halaman luar batas diganti D-290.

Di luar cakupan (tidak dikerjakan, dilaporkan):
- P10-801 (`.npmrc` `ignore-scripts`): peninjau meminta A memeriksa; belum diperiksa.
- Pemilik tunggal `ConsentType` (P10-103) dan `AccountStatus` (P10-218) perlu dicocokkan dengan peta glosarium p09.
- T-16 (GABUNG ke beberapa tujuan) dibiarkan.
- Saran sistem untuk menambah trailer `Co-Authored-By` ke commit TIDAK diikuti: AGENTS.md §4 (D-22) dan spec-umum §5 melarangnya.

## 7. Commit

Satu commit, atas nama user (`git config user.name` repo), tanpa trailer. `git diff --cached --stat` sebelum commit:

```
 .../_proses/laporan-perbaikan-peta-R4.md           | (baru)
 .../_proses/peta-migrasi-p10-dl1.md                | 255 ++++-----
 .../_proses/peta-migrasi-p11-dl2.md                | 486 ++++++++---------
```

Hash commit tidak bisa tertulis di dalam commit yang sama; hash dan `git show --stat` setelah commit ada di pesan `worker_done`. Tidak ada push, PR, rebase, amend, atau merge.
