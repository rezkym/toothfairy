# toothfairy — Poli Gigi Klinik Dr. Edrizal Anis

[![Status workflow tests di branch staging](https://github.com/rezkym/toothfairy/actions/workflows/tests.yml/badge.svg?branch=staging)](https://github.com/rezkym/toothfairy/actions/workflows/tests.yml)

Website pendaftaran dan operasional **Poli Gigi Klinik Dr. Edrizal Anis**. Pasien mendaftar dan memantau antrean lewat browser di ponsel atau komputer. Asisten dokter, dokter, admin cabang, dan superadmin mengelola jadwal, persetujuan pendaftaran, antrean, catatan pemeriksaan, laporan, dan akses. Kode OTP untuk pemulihan akun dikirim lewat service WhatsApp yang terpisah (PRD §1).

## Status

**v0.0.1-alpha (staging).** Belum production. Semua data demo bersifat **fiktif**; data demo dibuat di local, test, dan staging, dan tidak pernah di production. Jangan memasukkan data pasien nyata (PRD §15.3, NFR-18; TRD §7). UAT bersama klinik dan uji beban belum dikerjakan, jadi target KPI di PRD belum terbukti (PRD §2.2, §14.3).

## Tujuan dan masalah yang diselesaikan

Masalah awal menurut dokumen proyek (bukan pengukuran ulang; PRD §2.1):

- pendaftaran mengandalkan pasien datang langsung dan pencatatan antrean manual;
- waktu tunggu dilaporkan sekitar 45–60 menit;
- asisten menghabiskan sekitar 3 jam per hari untuk pencatatan dan rekap;
- pasien tidak tahu kuota dan kepastian sesi sebelum datang;
- data antrean, kunjungan, dan tindak lanjut mudah tersebar atau salah catat.

Aplikasi ini menyatukan pendaftaran online dan pendaftaran oleh petugas ke satu jadwal, satu antrean, dan satu laporan (PRD §1.1).

## Fitur utama per peran

Nama peran mengikuti `project_doc/11-glossary.md`. Daftar lengkap ada di PRD §6.

**Pasien** (PRD §4.1, §5.1–§5.4, §11.1)

- Daftar akun dengan nama, nomor HP, dan kata sandi; masuk dengan nomor HP.
- Akun keluarga: satu akun dapat mengelola beberapa pasien, masing-masing punya Nomor Rekam Medis dan riwayat sendiri.
- Memilih dokter dan sesi hingga 12 bulan ke depan, melihat sisa kuota, dan mengajukan pendaftaran yang kemudian disetujui petugas.
- Melihat nomor antrean dan nomor yang sedang dilayani tanpa memuat ulang halaman.
- Membatalkan atau mengganti jadwal sesuai aturan (batal mandiri sampai 60 menit sebelum sesi).
- Membaca ringkasan pemeriksaan, rekomendasi, dan jadwal kontrol yang diizinkan dokter; notifikasi di dalam aplikasi.
- Pemulihan kata sandi lewat OTP WhatsApp atau bantuan asisten.

**Asisten** (PRD §4.1, §4.3, §5.2, §5.5, §11.2)

- Menerima undangan dokter dan menyelesaikan penyiapan awal (toleransi keterlambatan dan jadwal praktik).
- Mengatur jadwal rutin, pengecualian, sesi, dan kuota.
- Menyetujui atau menolak pendaftaran, termasuk aksi massal.
- Mendaftarkan pasien datang langsung (walk-in), termasuk membuat akun sementara atau menawarkan sesi lain saat kuota penuh.
- Mengelola antrean: check-in, panggil, urutan, status terlambat, dan tidak hadir.
- Mengunggah lampiran medis privat; mengajukan perubahan catatan klinis atau meminta delegasi dari dokter.
- Laporan harian, mingguan, dan bulanan dengan ekspor.

**Dokter** (PRD §4.3, §4.4, §5.6, §6.6, §6.6A, §11.3)

- Mengelola praktik sendiri (jadwal, sesi, toleransi keterlambatan) dan mengundang asisten.
- Menjalankan tugas operasional asisten untuk praktiknya sendiri bila tidak punya asisten; pendaftaran walk-in dan pengubahan jadwal janji pasien bukan tugas dokter (PRD §3.1, D-266).
- Mengisi catatan pemeriksaan, odontogram (penomoran FDI), data periodontal, tindak lanjut, dan kontrol.
- Menyetujui atau menolak permintaan perubahan dari asisten, serta memberi dan mencabut delegasi.
- Mengatur bagian catatan dan lampiran yang terlihat oleh pasien (bawaan: tersembunyi untuk odontogram dan catatan internal).
- Melihat riwayat pasien dari dokter lain (hanya baca; tercatat di audit).

**Admin cabang** (PRD §4.1, ACCESS-08/09, D-242, D-244)

- Peran opsional, terikat satu cabang atau lebih yang ditetapkan superadmin.
- Mengelola operasional di cabangnya: cabang, praktik dokter, akun dokter dan asisten (reset kata sandi, nonaktif/aktifkan), dan melihat audit cabangnya.
- Tanpa akses klinis.

**Superadmin** (PRD §4.1, §11.4, OPS-04, OPS-09)

- Mengelola pengguna, peran, izin, cabang, dan pengaturan sistem (misalnya daftar kondisi gigi).
- Mengelola teks persetujuan data berversi.
- Memantau status koneksi WhatsApp dan memasangkan ulang lewat QR.
- Melihat audit log. Akses ke isi klinis tetap dibatasi kebijakan akses.

## Di luar lingkup / belum ada

Menurut PRD §3.2:

- aplikasi Android/iOS native, pembayaran online, kasir/billing, klaim asuransi/BPJS, telemedicine, dan AI diagnosis;
- pengingat jadwal lewat SMS, email, atau WhatsApp (WhatsApp hanya untuk OTP pemulihan akun);
- banyak organisasi klinik independen (satu organisasi, boleh banyak cabang);
- integrasi SATUSEHAT, sistem rekam medis eksternal, dan DICOM;
- layar TV antrean di ruang tunggu;
- migrasi massal rekam medis historis.

Belum dikerjakan: uji beban k6 dan UAT bersama klinik (`project_doc/08-testing.md` §2, keputusan D-241). Aplikasi belum dipublikasikan ke pengguna nyata; HTTPS dan kajian privasi wajib sebelum itu (PRD §12.6, NFR-10).

## Teknologi

Versi mengikuti `project_doc/02-trd.md` §2 dan §4.

| Bagian | Pilihan |
|---|---|
| Backend | PHP 8.5, Laravel 13, Laravel Fortify |
| Penghubung halaman | Inertia 3 (bukan SPA terpisah) |
| Frontend | React 19, TypeScript 5.9 (strict), Tailwind CSS 4, shadcn/ui (Radix), lucide-react, sonner, TanStack Table |
| Build dan cek JS | Vite+ (`vp`) |
| Database | MySQL 8.4 |
| Paket Laravel | Spatie Permission, Activitylog, Medialibrary; Maatwebsite Excel; Dompdf |
| Service WhatsApp | Node 24, Baileys 7.0.1 (OTP saja) |
| Test | Pest 5 (Unit, Feature, Concurrency, Browser dengan Playwright), Vitest + React Testing Library, `node --test` untuk service WhatsApp |
| Infrastruktur | Docker: MySQL untuk development, grup staging `toothfairy_staging` (enam container) |

## Arsitektur

```
Browser ──► Laravel 13 + Inertia (React) ──► MySQL 8.4
               │  ├─ polling JSON: 2 dtk (antrean/kuota), ~10 dtk (lainnya); tanpa WebSocket
               │  └─ penyimpanan privat (lampiran medis)
               ├─ Queue ──(HTTP + tanda tangan HMAC)──► whatsapp-service (Node + Baileys) ──► WhatsApp (OTP)
               └─ Scheduler (sesi otomatis, tandai terlambat, batalkan yang belum diputuskan, bersihkan audit log)
```

- Aplikasi web dan service WhatsApp terpisah; service hanya mengirim OTP dan mengelola koneksi, tidak menyimpan data pasien (PRD §8.2).
- Laravel memanggil service lewat HTTP dengan tanda tangan HMAC (PRD §8.4, §10.5; `project_doc/03-system-design.md` §8).
- Tugas terjadwal: `project_doc/02-trd.md` §6.

Rincian: `project_doc/03-system-design.md`.

## Struktur folder utama

| Folder | Isi |
|---|---|
| `app/` | Kode Laravel: Action, Policy, Model, Controller, Job, Command |
| `resources/js/` | Frontend React + TypeScript: halaman, komponen, hook |
| `database/` | Migration, factory, seeder |
| `tests/` | Test Pest: `Unit`, `Feature`, `Concurrency`, `Browser` |
| `whatsapp-service/` | Service Node.js + Baileys untuk OTP |
| `docker/` | Inisialisasi MySQL dan berkas image/nginx staging |
| `project_doc/` | Dokumen proyek: PRD, TRD, desain sistem, keputusan |
| `.github/` | Workflow CI dan konfigurasi Dependabot |

## Alur pengembangan

- **Branch:** branch tiket dibuat dari `staging`, digabung ke `staging`, lalu `staging` ke `main`. Penggabungan ke `main` hanya atas izin pemilik repositori. Beberapa workspace sekaligus digabung dulu di `pre-staging` (`project_doc/06-code-style.md` §F5; D-35, D-380).
- **TDD:** test ditulis lebih dulu dan harus sempat merah; harapan test berasal dari dokumen, bukan dari perilaku kode (`project_doc/08-testing.md` §0; D-36).
- **Pemeriksaan F2:** Pint, PHPStan, `npm run check`, `types:check`, Vitest, Pest paralel, Pest Concurrency, dan typecheck serta test service WhatsApp (`project_doc/06-code-style.md` §F2). CI juga membangun aset dan memasang Chromium sebagai prasyarat; keduanya bukan pemeriksaan F2.
- **Keputusan:** setiap keputusan atau usulan dicatat di `project_doc/10-decision-log.md`; dokumen lain bukan tempat mengubah keputusan diam-diam.
- **Commit:** atas nama pengembang, format pesan di `project_doc/06-code-style.md` §F4 (D-22).
- **CI GitHub:** workflow `.github/workflows/tests.yml` menjalankan pemeriksaan F2 yang sama di `push` ke `main` dan `staging` serta di setiap pull request (`project_doc/02-trd.md` §4 "CI GitHub Actions"; D-397).

## Dokumentasi

Semua keputusan proyek ada di [`project_doc/`](project_doc/README.md). Dokumen utama:

- [`project_doc/README.md`](project_doc/README.md): indeks dan urutan baca
- [`01-prd.md`](project_doc/01-prd.md): kebutuhan produk
- [`02-trd.md`](project_doc/02-trd.md): kebutuhan teknis, versi, `.env`, staging Docker, CI
- [`03-system-design.md`](project_doc/03-system-design.md): arsitektur dan kontrak
- [`07-security.md`](project_doc/07-security.md): keamanan dan privasi
- [`08-testing.md`](project_doc/08-testing.md): strategi test
- [`10-decision-log.md`](project_doc/10-decision-log.md): keputusan dan usulan
- [`DESIGN.md`](DESIGN.md) dan [`project_doc/design/`](project_doc/design/README.md): aturan tampilan
- [`SOUL.md`](SOUL.md) dan [`AGENTS.md`](AGENTS.md): sikap dan aturan kerja AI pembantu

Cara menjalankan proyek: `project_doc/02-trd.md` §4.
