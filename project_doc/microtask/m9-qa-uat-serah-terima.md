# M9 — QA, UAT, serah terima (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M9 (PRD tahap H–J). Aturan umum dan format: [`README.md`](README.md).

Catatan milestone:

- Jangan menulis "lulus" (test, UAT, performa) sebelum buktinya benar-benar ada untuk build ini [PRD §14.1, §14.3].
- Perbaikan temuan tidak dikerjakan diam-diam: setiap temuan dilaporkan dulu, lalu diperbaiki per temuan sesuai persetujuan.
- Laporan hasil test, laporan performa, checklist keamanan, checklist tampilan & aksesibilitas, dan manual pengguna disimpan di folder `project_doc/serah-terima/` (nama file bernomor kebab-case [D-02]) [D-28]. Template & hasil UAT tetap di `project_doc/uat/`.

---

### MT-T9.1-01 — Jalankan seluruh TC-01..TC-54 dan buat laporan hasil

- **Tiket induk:** T9.1
- **Requirement / TC:** TC-01..TC-54; PRD §19.2
- **Baca dulu:** [`08-testing.md`](../08-testing.md) §4, §5, §5A, §6, §7; [`01-prd.md`](../01-prd.md) §14
- **Pekerjaan:**
  1. Jalankan semua suite (`php artisan test`, `--testsuite=Concurrency`, `./vendor/bin/pest tests/Browser`, `npm run test` (Vitest [D-37]), `npm --prefix whatsapp-service test`) pada build aktual.
  2. Buat tabel TC → file test → hasil (lulus/gagal/belum ada/manual). TC berlevel M/P dicatat sebagai "menunggu T9.2/T9.4" bila belum dijalankan.
  3. Jangan memperbaiki apa pun di microtask ini. Catat juga TC yang test-nya **lulus tanpa pernah merah** atau harapannya tidak cocok dengan PRD/dokumen sebagai temuan (TDD [D-36], `08-testing.md` §0).
- **File boleh diubah/dibuat:** laporan hasil test di `project_doc/serah-terima/` [D-28]
- **Bergantung pada:** MT-T8.6-06
- **Bukti selesai:** laporan berisi keluaran perintah dan status tiap TC (TC-37 dicatat "dihapus, D-26").
- **Blokir:** Siap

### MT-T9.1-02 — Perbaikan temuan T9.1 (satu temuan per sesi)

- **Tiket induk:** T9.1
- **Requirement / TC:** sesuai temuan
- **Baca dulu:** laporan MT-T9.1-01; dokumen yang dirujuk temuan; [`06-code-style.md`](../06-code-style.md) §F2, §F3
- **Pekerjaan:**
  1. Ambil satu temuan dari daftar yang sudah disetujui orchestrator.
  2. Tulis test yang membuktikan temuan lebih dulu (harus merah; harapan dari PRD/dokumen, bukan dari kode), lalu perbaiki kode sampai hijau [08 §0]. Bila perbaikan mengubah perilaku dari PRD: berhenti dan laporkan.
  3. Ulangi microtask ini untuk temuan berikutnya.
- **File boleh diubah/dibuat:** sesuai temuan
- **Bergantung pada:** MT-T9.1-01
- **Bukti selesai:** test sempat merah lalu hijau; test temuan lulus; F2 hijau; laporan MT-T9.1-01 diperbarui.
- **Blokir:** Siap (menunggu daftar temuan dari MT-T9.1-01)

### MT-T9.2-01 — Siapkan k6 dan skrip load test

- **Tiket induk:** T9.2
- **Requirement / TC:** NFR-04, NFR-06, NFR-08; TC-31 (performa), TC-38; D-13
- **Baca dulu:** [`09-implementation-plan.md`](../09-implementation-plan.md) M9 baris T9.2; [`08-testing.md`](../08-testing.md) §2 (baris Performa), §4 baris TC-31, TC-38; [`02-trd.md`](../02-trd.md) §4 (k6), §7
- **Pekerjaan:**
  1. Cek cara instal resmi k6 untuk macOS [VERIFIKASI]; laporkan langkahnya ke orchestrator dan **tunggu izin user** sebelum menginstal di mesin developer [D-28].
  2. Tulis `tests/Load/schedule-page.js` (50 virtual user membuka jadwal) dan `tests/Load/queue-polling.js` (polling 2 dtk).
  3. Catat hasil VERIFIKASI cara instal di [`02-trd.md`](../02-trd.md) §4 paragraf "Alat load test k6" [D-34].
- **File boleh diubah/dibuat:** `tests/Load/schedule-page.js`, `tests/Load/queue-polling.js`, `02-trd.md` §4 (catatan cara instal k6) [D-34]
- **Bergantung pada:** MT-T9.1-02
- **Bukti selesai:** k6 terpasang (`k6 version`); kedua skrip bisa dijalankan pada data fiktif.
- **Blokir:** Izin user — k6 dipasang setelah izin user saat T9.2 [D-28]

### MT-T9.2-02 — Jalankan load test dan tulis laporan performa

- **Tiket induk:** T9.2
- **Requirement / TC:** NFR-04, NFR-06, NFR-08; TC-38
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §13 (paragraf kondisi uji), §8.3 (paragraf Metrik); [`08-testing.md`](../08-testing.md) §2
- **Pekerjaan:**
  1. Jalankan skrip; ukur p95 halaman jadwal (NFR-04), freshness kuota (NFR-06), rekap dashboard (NFR-08).
  2. Catat kondisi uji: perangkat/browser, jaringan, jumlah pengguna, volume data, server, waktu server & klien, pola beban, median dan p95.
  3. Target yang tidak tercapai dilaporkan apa adanya; optimasi = microtask/usulan baru.
- **File boleh diubah/dibuat:** laporan performa di `project_doc/serah-terima/` [D-28]
- **Bergantung pada:** MT-T9.2-01
- **Bukti selesai:** laporan performa berisi angka + kondisi uji [PRD §13].
- **Blokir:** Siap

### MT-T9.3-01 — Uji keamanan (IDOR, privasi, OTP, file) sesuai checklist 07 §11

- **Tiket induk:** T9.3
- **Requirement / TC:** NFR-10, NFR-12, NFR-13, NFR-17; TC-05 (TLS manual + `PasswordHashingTest`), TC-30, TC-36 (cek kelengkapan); D-36
- **Baca dulu:** [`07-security.md`](../07-security.md) §11 (checklist), §1–§8; [`08-testing.md`](../08-testing.md) §5
- **Pekerjaan:**
  1. Isi checklist 07 §11 per area (V2, V3, V4, V5, V7, V8, V12, V13) dengan bukti (nama test, perintah, hasil).
  2. Pastikan setiap test keamanan wajib di 08 §5 ada dan lulus, termasuk `Feature/Access/SuperadminMedicalAccessTest.php` (dibuat di MT-T6.6-01 [D-28]).
  3. `IdorTest` mencakup semua route berparameter (dataset lengkap; dataset ditambah per tiket sejak T2.3 [D-36]) — bandingkan dengan `php artisan route:list`.
  4. Kode reset manual dan OTP tidak muncul di log/activitylog/DB plaintext (07 §3, §3a).
- **File boleh diubah/dibuat:** checklist terisi di `project_doc/serah-terima/` [D-28]; test keamanan yang disetujui
- **Bergantung pada:** MT-T9.2-02
- **Bukti selesai:** checklist terisi; test keamanan 08 §5 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T9.3a-01 — Audit tampilan & aksesibilitas: auth, publik, portal pasien

- **Tiket induk:** T9.3a
- **Requirement / TC:** NFR-01; design/07 §5
- **Baca dulu:** [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §5, §6; [`design/06-screens.md`](../design/06-screens.md) §1–§3, §6; [`design/02-design-tokens.md`](../design/02-design-tokens.md) §2–§5 (angka kontras)
- **Pekerjaan:**
  1. Untuk setiap halaman design/06 §1, §2, §3, §6: isi checklist design/07 §5 (kontras token, fokus, keyboard, label, error, perubahan dinamis, reflow), cek zoom 200%, dan tiga lebar layar 390/768/1440.
  2. Catat temuan; jangan memperbaiki di microtask ini.
- **File boleh diubah/dibuat:** checklist terisi di `project_doc/serah-terima/` [D-28]
- **Bergantung pada:** MT-T9.3-01
- **Bukti selesai:** checklist terisi per halaman dengan hasil apa adanya.
- **Blokir:** Siap

### MT-T9.3a-02 — Audit tampilan & aksesibilitas: petugas dan admin

- **Tiket induk:** T9.3a
- **Requirement / TC:** NFR-01; design/07 §5
- **Baca dulu:** [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §5; [`design/06-screens.md`](../design/06-screens.md) §4, §5; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §4, §6
- **Pekerjaan:** sama dengan MT-T9.3a-01 untuk halaman design/06 §4 dan §5 (termasuk odontogram di ponsel minimal dapat dibaca, ODONTO-08).
- **File boleh diubah/dibuat:** checklist terisi di `project_doc/serah-terima/` [D-28]
- **Bergantung pada:** MT-T9.3a-01
- **Bukti selesai:** checklist terisi per halaman dengan hasil apa adanya.
- **Blokir:** Siap

### MT-T9.4-01 — Template UAT di `project_doc/uat/`

- **Tiket induk:** T9.4
- **Requirement / TC:** PRD §14.3; TC-01 (durasi), NFR-02, NFR-03, NFR-09
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §14.3, §15.1 (tahap I); [`08-testing.md`](../08-testing.md) §8
- **Pekerjaan:**
  1. Susun template UAT: daftar skenario (booking, walk-in, pembuatan sesi, panggil antrean, late/no-show, catatan klinis, permintaan approval, ekspor, pemulihan akun), langkah, hasil aktual, tanggal, penguji, perangkat, versi build, bug tersisa, berita acara.
  2. Sertakan pengukuran durasi registrasi/login dan booking (≤ 4 menit) serta waktu rekap petugas.
- **File boleh diubah/dibuat:** `project_doc/uat/*`
- **Bergantung pada:** MT-T9.3a-02
- **Bukti selesai:** template ada di `project_doc/uat/` dan memuat semua bukti minimum PRD §14.3.
- **Blokir:** Siap

### MT-T9.4-02 — Pelaksanaan UAT bersama klinik

- **Tiket induk:** T9.4
- **Requirement / TC:** PRD §14.3, §19.2
- **Baca dulu:** template MT-T9.4-01; [`01-prd.md`](../01-prd.md) §14.3
- **Pekerjaan:**
  1. UAT dijalankan **setelah seluruh microtask lain selesai** [D-38], **bersama pihak klinik** (dokter PIC + asisten) memakai data fiktif; agent hanya membantu menyiapkan data fiktif dan merekap hasil.
- **File boleh diubah/dibuat:** `project_doc/uat/*` (hasil)
- **Bergantung pada:** MT-T9.4-01
- **Bukti selesai:** berita acara dari klinik.
- **Blokir:** Izin user — butuh jadwal dan kehadiran pihak klinik; tidak bisa dikerjakan agent sendiri.

### MT-T9.5-01 — README setup lokal

- **Tiket induk:** T9.5
- **Requirement / TC:** PRD §15.4; D-36
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §4, §5; [`08-testing.md`](../08-testing.md) §6; [`../../AGENTS.md`](../../AGENTS.md) §6; [`01-prd.md`](../01-prd.md) §15.4
- **Pekerjaan:**
  1. Tulis README setup lokal: MySQL docker, aplikasi, queue worker, scheduler, service WhatsApp, cara provisioning superadmin, dan troubleshooting Baileys. Tanpa nilai rahasia. Tidak menunggu pelaksanaan UAT [D-36].
- **File boleh diubah/dibuat:** `README.md` di root (bila dibawa scaffold, ubah isinya)
- **Bergantung pada:** MT-T9.4-01
- **Bukti selesai:** setiap perintah di README dicoba di lokal dan hasilnya dilaporkan.
- **Blokir:** Siap

### MT-T9.5-02 — Manual pengguna per role

- **Tiket induk:** T9.5
- **Requirement / TC:** PRD §15.4, §19.2
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §11, §15.4; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §1, §2
- **Pekerjaan:**
  1. Tulis manual (setelah UAT, agar sesuai hasilnya) untuk pasien, asisten, dokter, Superadmin (bahasa Indonesia sederhana, kata baku UI), termasuk SOP re-pair WhatsApp dan langkah reset password manual sesuai D-24 dan D-36 (tanpa SOP verifikasi; isian "cara verifikasi" + "alasan" wajib; kode reset diserahkan langsung, pemilik akun memasukkannya di "Punya kode reset dari klinik?").
- **File boleh diubah/dibuat:** manual pengguna di `project_doc/serah-terima/` [D-28]
- **Bergantung pada:** MT-T9.5-01, MT-T9.4-02
- **Bukti selesai:** manual per role ada dan sesuai tampilan build aktual.
- **Blokir:** Siap
