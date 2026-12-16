# 07 — Lingkungan: WhatsApp service per lingkungan

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana service WhatsApp disiapkan per lingkungan (kunci bersama, database service, scan QR nomor utama dan nomor cabang) |
| Sumber kebenaran | `whatsapp-service/src/server.ts`, `whatsapp-service/package.json`, `whatsapp-service/.env.example`, `app/Console/Commands/WhatsappSetupCommand.php`, `config/services.php`, `docker-compose.staging.yml` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [07-environments.md](07-environments.md) §Lokal, §Docker staging; [07-environments-env.md](07-environments-env.md); [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md); [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md); [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) |

Berkas tambahan dari [07-environments.md](07-environments.md) (pola pemecahan berkas melewati sekitar 50 KB). Aturan penulisan sama: nilai `.env` tidak pernah ditulis, hanya nama variabel; `[VERIFIKASI]` berarti belum dicek untuk dokumen ini.

## WhatsApp: keadaan kode, kunci bersama, database service, scan QR

**Keadaan kode sekarang** (`whatsapp-service/`):
- Satu sesi Baileys saja; folder sesi `whatsapp-service/storage/auth/` (izin 700, di-gitignore). Idempotensi disimpan di memori proses dan hilang saat service dimulai ulang. Kontrak, rute, dan perilaku: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md).
- Konfigurasi dibaca dari env dan divalidasi saat start: `WHATSAPP_SERVICE_SECRET` kosong, `PORT` di luar 1 sampai 65535, atau `HOST` berformat salah menolak start dengan `config_invalid` dan kode keluar 1 (`whatsapp-service/src/server.ts:71–105,536–537`). Bind bawaan `127.0.0.1`, port bawaan 3001; `HOST` dapat diatur (`server.ts:89–103`).
- Perintah `npm --prefix whatsapp-service run start` memuat `whatsapp-service/.env` bila ada (`package.json:6`, `node --env-file-if-exists=.env`).

**Kunci bersama (`app:whatsapp-setup`).** Dijalankan sekali per lingkungan lokal, sebelum menyalakan service: `php artisan app:whatsapp-setup` (`WhatsappSetupCommand.php:17`).
- Membuat kunci acak 64 karakter heksadesimal dan menuliskan nilai yang sama ke `.env` akar dan `whatsapp-service/.env` (dibuat dari `whatsapp-service/.env.example` bila belum ada), tanpa pernah menampilkan nilainya. Berkas service ditulis dengan izin `0600`, berkas akar mempertahankan izinnya. Bila penulisan berkas kedua gagal, berkas pertama dipulihkan.
- Kunci yang sudah terisi di salah satu berkas ditolak kecuali dengan `--force`, yang mengganti kunci di kedua berkas (`WhatsappSetupCommand.php:124–125`). Di production perintah meminta konfirmasi (`:23`).
- Setelah sukses: nyalakan ulang aplikasi dan service; bila konfigurasi di-cache, jalankan `php artisan config:clear` lebih dulu (perintah hanya memberi petunjuk).
- Perintah bekerja pada `.env` akar; staging memakai satu berkas `.env.staging` yang diisi lewat langkah di [07-environments-docker-staging.md](07-environments-docker-staging.md) §Menjalankan dari nol. `[VERIFIKASI]` perilaku perintah di dalam container staging tidak diuji.

**Hasil uji koneksi nyata.** Terbukti pada versi Baileys 7.0.1: service mencapai status `needs_pairing`, menghasilkan QR, dan permintaan bertanda tangan dijawab 200; pairing sungguhan dengan ponsel dan OTP ke nomor asli berhasil diuji user di staging. `[VERIFIKASI]` hasil ini berasal dari uji sebelumnya dan belum diperiksa ulang pada commit `52c8d6b`. Pairing dan kirim pesan dengan ponsel nyata tetap UAT manual (bukan test otomatis): [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda; test: [domains/12-whatsapp-service/tests.md](domains/12-whatsapp-service/tests.md). Test otomatis tidak pernah menyambung ke WhatsApp sungguhan.

**Database service per lingkungan (aturan disetujui; rancangan).** Service WhatsApp mendapat antrean dan database sendiri, terpisah dari database aplikasi, di server MySQL yang sama, satu database per lingkungan (lokal, testing, staging, produksi). Idempotensi berbasis `request_id` disimpan di database itu sehingga tahan restart. Akun database service sendiri, dengan hak hanya pada database WhatsApp; kredensialnya hanya di `whatsapp-service/.env` atau `.env.staging`.
- **Keadaan kode sekarang:** belum ada database, variabel, maupun paket `mysql2` di service; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md).
- Nama database dan nama variabel: `[VERIFIKASI saat tiket]`. Contoh dari kesepakatan, bukan nama final: development `toothfairy_whatsapp` dengan database testing dan staging sendiri, variabel berawalan `WHATSAPP_DB_`; nama yang dipakai ditetapkan saat tiket. Paket penyambung MySQL adalah `mysql2` (disetujui, belum dipasang, hanya di `whatsapp-service/`; tercatat di [02-architecture.md](02-architecture.md) §Stack); versinya `[VERIFIKASI saat tiket]`.
- Berkas init `docker/mysql/init/` hanya jalan saat volume kosong; pembuatan database WhatsApp lokal dan staging ditetapkan saat tiket `[VERIFIKASI]`. Di staging dan produksi database itu ikut cadangan database biasa (isinya hanya pesan aktif dan idempotensi).
- Job CI yang menjalankan test service butuh database testing service; sekarang job `cek` tanpa MySQL ([07-environments-ci.md](07-environments-ci.md) §Job). Penyesuaian ditetapkan saat tiket `[VERIFIKASI]`.
- `app:whatsapp-setup` diperluas untuk variabel database service, dan `whatsapp-service/.env.example` serta compose staging disesuaikan. Itu rancangan, belum ada di kode.

**Panduan scan QR (langkah tingkat lingkungan).** Perilaku halaman dan hak akses dimiliki [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) dan [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md).
1. Pastikan service berjalan, kunci bersama sama di kedua sisi, dan status sambungan di halaman `admin/whatsapp` `needs_pairing` (QR hanya ditampilkan pada status itu; `WhatsappConnectionController.php:25–61`).
2. **Nomor utama aplikasi (OTP):** Superadmin membuka halaman WhatsApp, lalu memindai QR dengan aplikasi WhatsApp di ponsel nomor utama (fitur perangkat tertaut).
3. **Nomor cabang (pemberitahuan):** Admin cabang itu, atau Superadmin yang membantu, memindai QR di halaman WhatsApp untuk cabangnya dengan ponsel nomor cabang. **Keadaan kode sekarang:** hanya satu halaman `admin/whatsapp` untuk satu nomor; sesi per cabang belum ada di kode; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md).
4. Sesi tiap lingkungan berdiri sendiri: lokal di `whatsapp-service/storage/auth/`, staging di volume `toothfairy_staging-whatsapp-auth`. Sesi lokal tidak dibawa ke staging; staging dan produksi perlu scan sendiri.
5. Sesi disimpan lokal tanpa cadangan. Bila folder atau volume sesi hilang, scan ulang. Tidak ada panduan darurat bila nomor diblokir, dan tidak ada daftar nomor yang diizinkan di laptop (risiko akun tidak resmi diterima).
