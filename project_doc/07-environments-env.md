# 07 — Lingkungan: Variabel .env

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: variabel `.env` apa yang ada, dipakai di mana, untuk lingkungan mana, dan wajib atau tidak (nama saja, tanpa nilai) |
| Sumber kebenaran | `.env.example`, `whatsapp-service/.env.example`, `whatsapp-service/.env.staging.example`, `config/` (`app.php`, `trustedproxy.php`, `database.php`, `session.php`, `queue.php`, `cache.php`, `filesystems.php`, `logging.php`, `services.php`, `clinic.php`), `phpunit.xml`, `docker-compose.yml`, `docker-compose.staging.yml`, `.github/workflows/tests.yml` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [07-environments.md](07-environments.md) §.env, §Produksi (sebelum data nyata); [07-environments-docker-staging.md](07-environments-docker-staging.md); [02-architecture.md](02-architecture.md); [03-data-model.md](03-data-model.md) §Aturan DB umum; [04-security-privacy.md](04-security-privacy.md) §Secret |

Berkas tambahan dari [07-environments.md](07-environments.md) (pola pemecahan berkas melewati sekitar 50 KB). Aturan penulisan sama: nilai `.env` tidak pernah ditulis, hanya nama variabel; `[VERIFIKASI]` berarti belum dicek untuk dokumen ini.

## .env

Aturan: `.env` tidak pernah di-commit (`.gitignore`); `.env.example` dan `.env.staging.example` adalah contoh tanpa rahasia dan di-commit; `.dockerignore` mengecualikan `.env` dan `.env.*` dari konteks build. `APP_KEY`, kata sandi database, dan `WHATSAPP_SERVICE_SECRET` dibuat acak per lingkungan; `whatsapp-service/.env` dan `whatsapp-service/.env.staging` berizin `0600`. Membaca `.env` boleh selama tahap pengembangan; nilainya tidak ditampilkan, disalin ke dokumen, atau di-commit. Aturan secret: [04-security-privacy.md](04-security-privacy.md) §Secret.

Kolom **Lingkungan** menyebut di mana variabel itu perlu diisi: `semua` = lokal, staging, produksi (testing dan CI memakai nilai dari `phpunit.xml` dan env job). **Wajib**: Ya = aplikasi atau service gagal atau salah jalan tanpa nilai; Tidak = ada bawaan di kode; Tidak dipakai = tidak ada pembaca di kode repo.

### Aplikasi

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `APP_NAME` | `config/app.php:16`, `config/session.php:132`, `config/cache.php:121`, `HandleInertiaRequests.php:54` | semua | Tidak (bawaan di `config/app.php:16`); isi bila nama di layar harus lain. Dampak di bawah |
| `APP_ENV` | `config/app.php:29`, `DatabaseSeeder.php:22`, `DemoDataSeeder.php:37`, `NearNowScheduleSeeder.php:41`, `AppServiceProvider.php:96–103` | semua | Tidak (bawaan kode `production`, `config/app.php:29`), tetapi isi eksplisit di tiap lingkungan; menentukan seeder demo dan penjaga di [07-environments-docker-staging.md](07-environments-docker-staging.md) "Beda staging dan production" |
| `APP_KEY` | `config/app.php:100` | semua (rahasia, beda per lingkungan) | Ya (tanpa bawaan) |
| `APP_DEBUG` | `config/app.php:42` | semua | Tidak (bawaan kode `false`, `config/app.php:42`), tetapi isi eksplisit per lingkungan; mati di staging dan produksi |
| `APP_URL` | `config/app.php:55`, `config/filesystems.php:44` | semua | Tidak (ada bawaan di `config/app.php:55`), tetapi isi eksplisit per lingkungan |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | `config/app.php:81,83,85` | semua | Tidak (bawaan); contoh mengisinya |
| `APP_PREVIOUS_KEYS` | `config/app.php:104` | produksi (rotasi kunci) | Tidak; tidak ada di contoh env |
| `APP_MAINTENANCE_DRIVER` | `config/app.php:122`, `phpunit.xml:29` | semua | Tidak |
| `APP_MAINTENANCE_STORE` | `config/app.php:123` | semua (baris dikomentari di contoh) | Tidak |
| `PHP_CLI_SERVER_WORKERS` | `.env.example:21` (dikomentari); tidak dibaca kode repo, `[VERIFIKASI]` dibaca server pengembangan bawaan | lokal | Tidak |
| `BCRYPT_ROUNDS` | tidak ada pembaca di `app/`, `config/`, `routes/`, `bootstrap/`; hanya contoh env dan `phpunit.xml:31` | semua | Tidak. Repo tidak punya `config/hashing.php`; `[VERIFIKASI]` pembacaan oleh konfigurasi bawaan framework (folder `vendor/` tidak dibaca untuk dokumen ini). Kode OTP memakai cost bcrypt tetap, tidak dari variabel ini (`VerifyPasswordResetOtp.php:21`) |
| `BROADCAST_CONNECTION` | tidak ada pembaca di repo; tidak ada `config/broadcasting.php` dan tidak ada paket siaran di manifest; hanya contoh env dan `phpunit.xml:32` | semua | Tidak `[VERIFIKASI]` sama seperti `BCRYPT_ROUNDS` |
| `TRUSTED_PROXIES` | `config/trustedproxy.php:14` | semua; kosong di lokal dan staging (nginx staging memulihkan alamat asli, [docker staging](07-environments-docker-staging.md)); diisi di server di belakang perantara HTTP | Tidak (kosong = tanpa perantara). Alamat atau CIDR dipisah koma. `*`, `**`, dan `REMOTE_ADDR` tidak berlaku (dibuang); CIDR dengan netmask nol (mis. `0.0.0.0/0`, `::/0`) setara `*` sehingga juga dibuang. Aturan: [04-security-privacy.md](04-security-privacy.md#alamat-asli-pengunjung) |
| `CLINIC_PILOT_BRANCH_NAME` | `config/clinic.php:10`, `ClinicSeeder.php:14` | semua yang menjalankan seeder inti | Tidak (bawaan); nama cabang awal |

**Dampak `APP_NAME`.** `APP_NAME` adalah satu sumber nama klinik di layar: `config('app.name')` menjadi shared prop Inertia `name` (`HandleInertiaRequests.php:54`) yang dipakai judul tab ("{judul} · {nama klinik}", `resources/js/app.tsx:8–11`), merek kerangka publik, merek halaman Masuk dan Daftar serta bar atas aplikasi, kalimat persetujuan di halaman Daftar, dan pesan WhatsApp kode pemulihan (`lang/id/otp.php:10`, parameter `:clinic`). Aturan penulisan nama di layar: [design/05-ux-writing.md](design/05-ux-writing.md). Nama cookie sesi (`config/session.php:130–132`) dan prefix cache (`config/cache.php:121`) diturunkan dari `APP_NAME` lewat `Str::slug`; mengganti `APP_NAME` membuat pengguna yang sedang masuk keluar satu kali dan cache lama tidak terbaca. `phpunit.xml:30` memasang nama yang sama dengan bawaan `config/app.php:16` agar test tidak bergantung `.env`. Tidak ikut berubah: teks persetujuan versi 1 (teks hukum di `ConsentTextSeeder`) dan nama klinik di database (`ClinicSeeder.php:12`); tabel `clinics` milik [domains/02-access-organization/data.md](domains/02-access-organization/data.md). **Keadaan kode sekarang:** `resources/views/app.blade.php:24` masih memakai cadangan `config('app.name', 'Laravel')`, nama "Laravel" ganda yang belum dihapus; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md).

**Zona waktu.** Zona aplikasi UTC ditetapkan langsung di `config/app.php:68` (`'timezone' => 'UTC'`). `APP_TIMEZONE` tidak dipakai: tidak ada pembaca di kode dan tidak ada di contoh env, sehingga menambahkannya ke `.env` tidak mengubah zona aplikasi. Zona klinik tetap `Asia/Jakarta` di `config/clinic.php:12` (bukan env), dan zona tiap cabang disimpan sebagai data (`branches.timezone`). Penggunaan ketiga sumber zona (generator, jam sesi, pembersihan audit, kalender): [02-architecture.md](02-architecture.md) dan [03-data-model.md](03-data-model.md) §Aturan DB umum. Aturan zona cabang: [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) (zona yang diizinkan) dan [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) (zona terkunci bila ada sesi mendatang).

**Batas bisnis tetap bukan env.** Batas login, OTP, unggah, dan sejenisnya ada di `config/clinic.php` (mis. percobaan login per menit `:32`, ukuran lampiran maksimum `:58`), bukan di `.env`; nilainya tidak diubah per lingkungan. Penjelasan batas login: [domains/01-auth-account/backend.md](domains/01-auth-account/backend.md) §2 FormRequest. Batas waktu klien WhatsApp (2/25/5/10 detik) konstanta di `config/services.php:36–40`, bukan env.

### WhatsApp

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `WHATSAPP_SERVICE_URL` | `config/services.php:34` | semua | Tidak (bawaan alamat lokal); Ya di staging dan produksi (alamat container atau host service) |
| `WHATSAPP_SERVICE_SECRET` | `config/services.php:35`; `whatsapp-service/.env`; `whatsapp-service/src/server.ts:89–123` | semua; nilai sama di aplikasi dan service | Ya. Kosong: klien melempar `not_configured`, service menolak start. Diisi `app:whatsapp-setup` (lokal); staging: `.env.staging` untuk `app` dan `queue`, salinan di `whatsapp-service/.env.staging` untuk container `whatsapp` (D-739) |
| `PORT` | `whatsapp-service/.env.example:1`, `server.ts` | service | Tidak (bawaan 3001) |
| `HOST` | `whatsapp-service/.env.example:3`, `server.ts:107–121`, `docker-compose.staging.yml:110` | service | Tidak (kosong = bawaan `127.0.0.1`); staging diatur di compose, bukan di `.env.staging` |
| `WHATSAPP_DB_HOST`, `WHATSAPP_DB_PORT`, `WHATSAPP_DB_DATABASE`, `WHATSAPP_DB_USERNAME`, `WHATSAPP_DB_PASSWORD` | `whatsapp-service/src/database.ts`; `tests.yml` job `cek` | service | Ya. Dibaca saat service start dan divalidasi; tidak sah atau sandi kosong: service menolak start (`config_invalid`, D-740). Contoh: `whatsapp-service/.env.example` (lokal) dan `whatsapp-service/.env.staging.example` (staging); sandi lokal diisi `app:whatsapp-setup`. Test service memakai `toothfairy_whatsapp_testing` (`tests.yml` job `cek`). Nama dan pembuatan: [07-environments-whatsapp.md](07-environments-whatsapp.md) §Langkah pemasangan |
| `WHATSAPP_CALLBACK_URL` | `whatsapp-service/src/callback-config.ts` | service | Ya. Alamat aplikasi yang menerima laporan hasil kiriman, `http` atau `https`, tanpa kredensial. Kosong atau salah: service menolak start (`callback_url_invalid`, D-747). Lokal: `http://127.0.0.1:8000/internal/whatsapp/events`, ditambahkan `app:whatsapp-setup`. `http://web:8081/internal/whatsapp/events` hanya untuk `docker-compose.staging.yml` di repo ini; lingkungan lain mengatur alamatnya sendiri |

### Log

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `LOG_CHANNEL`, `LOG_DEPRECATIONS_CHANNEL` | `config/logging.php:21,35` | semua | Tidak |
| `LOG_STACK` | `config/logging.php:57` | semua | Tidak (bawaan); staging memakainya untuk log ke berkas dan stderr |
| `LOG_LEVEL` | `config/logging.php:64,71,79,89,95,107,118,125` | semua | Ya di staging dan produksi (bawaan `debug` bila kosong; satu-satunya pengecualian saluran `slack`, bawaan `critical`, `config/logging.php:89`, tidak dipakai): lokal `debug`, staging `info`, produksi `info` |

### Database

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `DB_CONNECTION` | `config/database.php:20`; test: `phpunit.xml:34,43` | semua | Ya (bawaan config = SQLite; wajib memilih MySQL) |
| `DB_HOST`, `DB_PORT` | `config/database.php:50–51`; CI: env job | semua | Ya (staging: nama service `mysql`) |
| `DB_DATABASE` | `config/database.php:52`; `docker-compose.yml:12`; test: `phpunit.xml:35,44` | semua | Ya |
| `DB_USERNAME`, `DB_PASSWORD` | `config/database.php:53–54`; `docker-compose.yml:13–14` | semua | Ya (`DB_PASSWORD` rahasia) |
| `DB_ROOT_PASSWORD` | `docker-compose.yml:15`, `docker-compose.staging.yml:25,37`; tidak dibaca Laravel | lokal dan staging (Docker) | Ya untuk Docker |
| `DB_COLLATION` | `config/database.php:57,77` | semua | Tidak (bawaan `utf8mb4_unicode_ci`); lihat [07-environments.md](07-environments.md) §Lokal, "Cek collation database" |

### Sesi, antrean, cache, disk

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `SESSION_DRIVER`, `SESSION_LIFETIME` | `config/session.php:21,35` | semua | Tidak (bawaan; sesi di database) |
| `SESSION_ENCRYPT` | `config/session.php:50` | semua | Tidak; **produksi wajib aktif** ([07-environments.md](07-environments.md) §Produksi) |
| `SESSION_PATH`, `SESSION_DOMAIN` | `config/session.php:146,159` | semua | Tidak |
| `SESSION_SECURE_COOKIE` | `config/session.php:172` | semua | Ya saat HTTPS aktif. Tercantum di `.env.example` dan `.env.staging.example` ([prosedur produksi](07-environments.md#transport-dan-konfigurasi-dasar)) |
| `QUEUE_CONNECTION` | `config/queue.php:16` | semua | Tidak (bawaan; antrean di database) |
| `CACHE_STORE` | `config/cache.php:18` | semua | Tidak (bawaan; cache di database) |
| `CACHE_PREFIX` | `config/cache.php:121` | semua (dikomentari di contoh) | Tidak |
| `FILESYSTEM_DISK` | `config/filesystems.php:16` | semua | Tidak (bawaan `local`). Disk `medical` untuk lampiran medis tetap, tidak dari env (`config/filesystems.php:51–58`) |

### Tidak dipakai (sisa contoh kit)

Tidak ada kode di `app/`, `routes/`, `bootstrap/`, atau `database/` yang memakai surel, Redis, Memcached, atau S3 (pencarian nama kelas dan fasad terkait tidak menemukan pemakai); notifikasi memakai saluran database. Variabel berikut ada di `.env.example` tetapi tidak dibutuhkan saat ini:

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `MEMCACHED_HOST` | `config/cache.php:74` | — | Tidak dipakai |
| `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` | `config/database.php:148–161` | — | Tidak dipakai |
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `config/mail.php:17–47,114–115` | — | Tidak dipakai (tanpa email di produk) |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT` | `config/filesystems.php:62–68` (disk `s3` tidak dipakai) | — | Tidak dipakai |

### Variabel khusus CI dan Docker

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `LARAVEL_BYPASS_ENV_CHECK` | `tests.yml:125` | CI, hanya langkah Vitest | Ya di langkah itu |
| `MYSQL_PWD` | `tests.yml:222,365` | CI, langkah collation | Ya di langkah itu |
| `MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE` | `tests.yml:157–158,300–301` (service container MySQL job `php` dan `browser`) | CI | Ya |
| `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` | `docker-compose.yml:12–15` dari `DB_*`; staging dipetakan di entrypoint `docker-compose.staging.yml:25` | lokal dan staging (Docker) | Diturunkan dari `DB_*`; tidak diisi langsung |

Nilai test diatur `phpunit.xml:28–44` (`APP_ENV`, `APP_NAME`, `APP_MAINTENANCE_DRIVER`, `BCRYPT_ROUNDS`, `BROADCAST_CONNECTION`, `CACHE_STORE`, `DB_CONNECTION`, `DB_DATABASE`, `DB_URL`, `MAIL_MAILER`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, dan penanda matikan `PULSE`, `TELESCOPE`, `NIGHTWATCH`), jadi test tidak bergantung `.env` mesin.
