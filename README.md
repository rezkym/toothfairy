# toothfairy — Poli Gigi Klinik Dr. Edrizal Anis

[![Status workflow tests di branch staging](https://github.com/rezkym/toothfairy/actions/workflows/tests.yml/badge.svg?branch=staging)](https://github.com/rezkym/toothfairy/actions/workflows/tests.yml)

Website pendaftaran dan operasional **Poli Gigi Klinik Dr. Edrizal Anis**. Pasien mendaftar dan memantau antrean lewat browser di ponsel atau komputer. Asisten dokter, dokter, admin cabang, dan superadmin mengelola jadwal, persetujuan pendaftaran, antrean, catatan pemeriksaan, laporan, dan akses. Kode OTP untuk pemulihan akun dikirim lewat service WhatsApp yang terpisah ([`project_doc/01-product.md`](project_doc/01-product.md#visi)).

## Status

**v0.0.1-alpha (staging).** Belum production. Semua data demo bersifat **fiktif**; data demo dibuat di local, test, dan staging, dan tidak pernah di production. Jangan memasukkan data pasien nyata ([`project_doc/04-security-privacy.md`](project_doc/04-security-privacy.md#privasi); [`project_doc/07-environments.md`](project_doc/07-environments.md#seeder-per-lingkungan)). UAT bersama klinik dan uji beban belum dikerjakan, jadi target KPI belum terbukti ([`project_doc/01-product.md`](project_doc/01-product.md#kpi); [`project_doc/06-testing.md`](project_doc/06-testing.md#yang-belum-diuji)).

## Tujuan dan masalah yang diselesaikan

Masalah awal menurut dokumen proyek (bukan pengukuran ulang; [`project_doc/01-product.md`](project_doc/01-product.md#masalah)):

- pendaftaran mengandalkan pasien datang langsung dan pencatatan antrean manual;
- waktu tunggu dilaporkan sekitar 45–60 menit;
- asisten menghabiskan sekitar 3 jam per hari untuk pencatatan dan rekap;
- pasien tidak tahu kuota dan kepastian sesi sebelum datang;
- data antrean, kunjungan, dan tindak lanjut mudah tersebar atau salah catat.

Aplikasi ini menyatukan pendaftaran online dan pendaftaran oleh petugas ke satu jadwal, satu antrean, dan satu laporan ([`project_doc/01-product.md`](project_doc/01-product.md#visi)).

## Fitur utama per peran

Nama peran dan matriks hak akses ada di [`project_doc/domains/02-access-organization/spec.md`](project_doc/domains/02-access-organization/spec.md); ringkasan peran di [`project_doc/01-product.md`](project_doc/01-product.md#peran-ringkas).

**Pasien** (ID kebutuhan: [`project_doc/domains/01-auth-account/spec.md`](project_doc/domains/01-auth-account/spec.md) dan [`project_doc/domains/04-booking/spec.md`](project_doc/domains/04-booking/spec.md), §3)

- Daftar akun dengan nama, nomor HP, dan kata sandi; masuk dengan nomor HP.
- Akun keluarga: satu akun dapat mengelola beberapa pasien, masing-masing punya Nomor Rekam Medis dan riwayat sendiri.
- Memilih dokter dan sesi hingga 12 bulan ke depan, melihat sisa kuota, dan mengajukan pendaftaran yang kemudian disetujui petugas.
- Melihat nomor antrean dan nomor yang sedang dilayani tanpa memuat ulang halaman.
- Membatalkan atau mengganti jadwal sesuai aturan (batal mandiri sampai 60 menit sebelum sesi).
- Membaca ringkasan pemeriksaan, rekomendasi, dan jadwal kontrol yang diizinkan dokter; notifikasi di dalam aplikasi.
- Pemulihan kata sandi lewat OTP WhatsApp atau bantuan asisten.

**Asisten** (ID kebutuhan: [`project_doc/domains/02-access-organization/spec.md`](project_doc/domains/02-access-organization/spec.md) dan [`project_doc/domains/08-assistant-calendar/spec.md`](project_doc/domains/08-assistant-calendar/spec.md), §3)

- Menerima undangan dokter dan menyelesaikan penyiapan awal (toleransi keterlambatan dan jadwal praktik).
- Mengatur jadwal rutin, pengecualian, sesi, dan kuota.
- Menyetujui atau menolak pendaftaran, termasuk aksi massal.
- Mendaftarkan pasien datang langsung (walk-in), termasuk membuat akun sementara atau menawarkan sesi lain saat kuota penuh.
- Mengelola antrean: check-in, panggil, urutan, status terlambat, dan tidak hadir.
- Mengunggah lampiran medis privat; mengajukan perubahan catatan klinis atau meminta delegasi dari dokter.
- Laporan harian, mingguan, dan bulanan dengan ekspor.

**Dokter** (ID kebutuhan: [`project_doc/domains/02-access-organization/spec.md`](project_doc/domains/02-access-organization/spec.md) dan [`project_doc/domains/06-clinical-records/spec.md`](project_doc/domains/06-clinical-records/spec.md), §3)

- Mengelola praktik sendiri (jadwal, sesi, toleransi keterlambatan) dan mengundang asisten.
- Menjalankan tugas operasional asisten untuk praktiknya sendiri bila tidak punya asisten; pendaftaran walk-in dan pengubahan jadwal janji pasien bukan tugas dokter ([`project_doc/01-product.md`](project_doc/01-product.md#peran-ringkas); D-266).
- Mengisi catatan pemeriksaan, odontogram (penomoran FDI), data periodontal, tindak lanjut, dan kontrol.
- Menyetujui atau menolak permintaan perubahan dari asisten, serta memberi dan mencabut delegasi.
- Mengatur bagian catatan dan lampiran yang terlihat oleh pasien (bawaan: tersembunyi untuk odontogram dan catatan internal).
- Melihat riwayat pasien dari dokter lain (hanya baca; tercatat di audit).

**Admin cabang** ([`project_doc/domains/02-access-organization/spec.md`](project_doc/domains/02-access-organization/spec.md), ACCESS-08/09, D-242, D-244)

- Peran opsional, terikat satu cabang atau lebih yang ditetapkan superadmin.
- Mengelola operasional di cabangnya: cabang, praktik dokter, akun dokter dan asisten (reset kata sandi, nonaktif/aktifkan), dan melihat audit cabangnya.
- Tanpa akses klinis.

**Superadmin** ([`project_doc/domains/11-admin-settings/spec.md`](project_doc/domains/11-admin-settings/spec.md), OPS-04, OPS-09)

- Mengelola pengguna, peran, izin, cabang, dan pengaturan sistem (misalnya daftar kondisi gigi).
- Mengelola teks persetujuan data berversi.
- Memantau status koneksi WhatsApp dan memasangkan ulang lewat QR.
- Melihat audit log. Akses ke isi klinis tetap dibatasi kebijakan akses.

## Di luar lingkup / belum ada

Menurut [`project_doc/01-product.md`](project_doc/01-product.md#tidak-termasuk-non-goal):

- aplikasi Android/iOS native, pembayaran online, kasir/billing, klaim asuransi/BPJS, telemedicine, dan AI diagnosis;
- pengingat jadwal lewat SMS, email, atau WhatsApp (WhatsApp hanya untuk OTP pemulihan akun);
- banyak organisasi klinik independen (satu organisasi, boleh banyak cabang);
- integrasi SATUSEHAT, sistem rekam medis eksternal, dan DICOM;
- layar TV antrean di ruang tunggu;
- migrasi massal rekam medis historis.

Belum dikerjakan: uji beban k6 dan UAT bersama klinik ([`project_doc/08-roadmap-status.md`](project_doc/08-roadmap-status.md#yang-ditunda), keputusan D-241). Aplikasi belum dipublikasikan ke pengguna nyata; HTTPS dan kajian privasi wajib sebelum itu ([`project_doc/07-environments.md`](project_doc/07-environments.md#produksi-sebelum-data-nyata), [`project_doc/04-security-privacy.md`](project_doc/04-security-privacy.md)).

## Teknologi

Versi mengikuti [`project_doc/02-architecture.md`](project_doc/02-architecture.md#stack) dan [`project_doc/07-environments.md`](project_doc/07-environments.md#prasyarat--versi-alat-lokal).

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

- Aplikasi web dan service WhatsApp terpisah; service hanya mengirim OTP dan mengelola koneksi, tidak menyimpan data pasien ([`project_doc/domains/12-whatsapp-service/spec.md`](project_doc/domains/12-whatsapp-service/spec.md)).
- Laravel memanggil service lewat HTTP dengan tanda tangan HMAC ([`project_doc/domains/12-whatsapp-service/backend.md`](project_doc/domains/12-whatsapp-service/backend.md)).
- Tugas terjadwal: [`project_doc/02-architecture.md`](project_doc/02-architecture.md#scheduler).

Rincian: [`project_doc/02-architecture.md`](project_doc/02-architecture.md).

## Struktur folder utama

| Folder | Isi |
|---|---|
| `app/` | Kode Laravel: Action, Policy, Model, Controller, Job, Command |
| `resources/js/` | Frontend React + TypeScript: halaman, komponen, hook |
| `database/` | Migration, factory, seeder |
| `tests/` | Test Pest: `Unit`, `Feature`, `Concurrency`, `Browser` |
| `whatsapp-service/` | Service Node.js + Baileys untuk OTP |
| `docker/` | Inisialisasi MySQL dan berkas image/nginx staging |
| `project_doc/` | Dokumen proyek: produk, arsitektur, data, keamanan, test, lingkungan, per domain, desain, hal terbuka |
| `.github/` | Workflow CI dan konfigurasi Dependabot |

## Alur pengembangan

- **Branch:** branch tiket dibuat dari `staging`, digabung ke `staging`, lalu `staging` ke `main`. Penggabungan ke `main` hanya atas izin pemilik repositori. Beberapa workspace sekaligus digabung dulu di `pre-staging` ([`project_doc/05-code-style.md`](project_doc/05-code-style.md#75-branch-dan-alur-menuju-staging); D-35, D-380).
- **TDD:** test ditulis lebih dulu dan harus sempat merah; harapan test berasal dari dokumen, bukan dari perilaku kode ([`project_doc/06-testing.md`](project_doc/06-testing.md#alur-tdd); D-36).
- **Pemeriksaan F2:** Pint, PHPStan, `npm run check`, `types:check`, Vitest, Pest paralel, Pest Concurrency, dan typecheck serta test service WhatsApp ([`project_doc/05-code-style.md`](project_doc/05-code-style.md#72-pemeriksaan-lokal-sebelum-menyatakan-selesai)). CI juga membangun aset dan memasang Chromium sebagai prasyarat; keduanya bukan pemeriksaan F2.
- **Keputusan:** keputusan ditulis di bagian "Keputusan & alasan" dokumen pemilik topik, dan usulan serta hal terbuka dicatat di [`project_doc/09-open-items.md`](project_doc/09-open-items.md); dokumen lain bukan tempat mengubah keputusan diam-diam.
- **Commit:** atas nama pengembang, format pesan di [`project_doc/05-code-style.md`](project_doc/05-code-style.md#74-commit) (D-22).
- **CI GitHub:** workflow `.github/workflows/tests.yml` menjalankan pemeriksaan F2 yang sama di `push` ke `main` dan `staging` serta di setiap pull request ([`project_doc/07-environments.md`](project_doc/07-environments.md#ci-github); D-397).

## Dokumentasi

Semua keputusan proyek ada di [`project_doc/`](project_doc/README.md). Dokumen utama:

- [`project_doc/README.md`](project_doc/README.md): peta baca (tugas → dokumen), aturan dokumen, label sumber, indeks istilah
- [`01-product.md`](project_doc/01-product.md): produk, ruang lingkup, peran, NFR dan KPI
- [`02-architecture.md`](project_doc/02-architecture.md): stack, lapisan request, polling, scheduler, queue
- [`03-data-model.md`](project_doc/03-data-model.md): aturan database umum
- [`04-security-privacy.md`](project_doc/04-security-privacy.md): keamanan dan privasi
- [`05-code-style.md`](project_doc/05-code-style.md): gaya kode, penamaan, commit, branch
- [`06-testing.md`](project_doc/06-testing.md): strategi dan cara menjalankan test
- [`07-environments.md`](project_doc/07-environments.md): lokal, Docker staging, CI GitHub, `.env`
- [`08-roadmap-status.md`](project_doc/08-roadmap-status.md): status milestone dan fitur
- [`09-open-items.md`](project_doc/09-open-items.md): hal terbuka dan usulan yang menunggu user
- [`project_doc/domains/`](project_doc/README.md#domains--satu-folder-per-domain): spec, backend, data, UI, dan test per domain
- [`DESIGN.md`](DESIGN.md) dan [`project_doc/design/`](project_doc/design/README.md): aturan tampilan
- [`SOUL.md`](SOUL.md) dan [`AGENTS.md`](AGENTS.md): sikap dan aturan kerja AI pembantu

Cara menjalankan proyek: [`project_doc/07-environments.md`](project_doc/07-environments.md#lokal).
