# 07 — Lingkungan (Lokal, Docker staging, CI GitHub, .env, Produksi)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana aplikasi disiapkan dan dijalankan di tiap lingkungan, variabel `.env` apa yang ada (nama saja), dan apa yang wajib beres sebelum data nyata |
| Sumber kebenaran | `docker-compose.yml`, `docker-compose.staging.yml`, `docker/staging/`, `docker/mysql/init/`, `whatsapp-service/Dockerfile`, `.github/workflows/tests.yml`, `.env.example`, `whatsapp-service/.env.example`, `config/`, `phpunit.xml`, `composer.json`, `package.json`, `.npmrc`, `routes/console.php`, `app/Providers/AppServiceProvider.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [02-architecture.md](02-architecture.md) §Stack, §Queue, §Scheduler; [03-data-model.md](03-data-model.md) §Aturan DB umum; [04-security-privacy.md](04-security-privacy.md) §Secret, §Checklist; [05-code-style.md](05-code-style.md) §Node.js; [06-testing.md](06-testing.md) §CI, §Cara menjalankan; [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda; [09-open-items.md](09-open-items.md) §OQ; [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) |

Aturan penulisan: nilai `.env` (kata sandi, kunci, alamat) tidak pernah ditulis di dokumen ini; hanya nama variabel. Tanda `[VERIFIKASI]` berarti belum dicek untuk dokumen ini, dengan alasannya. Keputusan beserta alasan ada di bagian terakhir; di bagian lain hanya aturan dan keadaan kode.

## Ringkasan lingkungan

| Lingkungan | `APP_ENV` | Database | Cara jalan | Seeder demo | Level log |
|---|---|---|---|---|---|
| Lokal (development) | `local` | development, di container `toothfairy-mysql` (`docker-compose.yml:6`, `127.0.0.1:3306`) | `composer run dev` + service WhatsApp manual | berjalan | debug |
| Testing (lokal dan CI) | `testing` (`phpunit.xml:28`) | `toothfairy_poli_gigi_testing` (`phpunit.xml:35`), MySQL | `php artisan test` | dipakai oleh test | tidak diatur |
| Docker staging | `staging` | container `mysql` grup `toothfairy_staging`, host `127.0.0.1:3307` (`docker-compose.staging.yml:33`) | `docker compose -f docker-compose.staging.yml up -d --build` | berjalan | info |
| CI GitHub | `testing` (dari `phpunit.xml`) | `toothfairy_poli_gigi_testing` di service `mysql:8.4` per job | `.github/workflows/tests.yml` | dipakai oleh test | tidak diatur |
| Produksi | `production` | belum ditentukan (hosting belum dipilih; OQ-14) | belum ada | tidak pernah | info |

Level log per lingkungan ada di §.env (baris `LOG_LEVEL`) dan cara cek di §Lokal. Aturan penjaga perilaku per `APP_ENV`: `AppServiceProvider.php:89–96` (lihat §Docker staging, "Beda staging dan production").

## Lokal

### Prasyarat & versi alat lokal

| Alat | Syarat/versi | Sumber |
|---|---|---|
| macOS | mesin pengembang; Windows/Linux tidak tercatat | `[VERIFIKASI]` tidak dicek ulang |
| PHP | syarat `^8.3`; CI dan image staging memakai 8.5 | `composer.json:12`, `tests.yml:43`, `docker/staging/app.Dockerfile:11` |
| Ekstensi PHP | `pdo_mysql`, `intl`, `zip`, `gd`, `bcmath`, `exif`, `pcntl`, `sockets` | `tests.yml:45`, `app.Dockerfile:15` |
| Composer | 2 | `tests.yml:46` |
| Node.js | 24 | `tests.yml:53`, `whatsapp-service/package.json:19` (`engines.node >=24`) |
| npm | pengelola paket JS; kunci = `package-lock.json` (`npm ci` di CI dan Docker) | `tests.yml:63`, `app.Dockerfile:38` |
| Docker + Compose v2 | menjalankan MySQL lokal dan grup staging | `docker-compose.yml:1`, `docker-compose.staging.yml:4` |
| MySQL | 8.4 (image `mysql:8.4`), `utf8mb4_unicode_ci` | `docker-compose.yml:5,9–10` |
| Playwright + Chromium | diunduh per mesin ke cache Playwright (bukan ke repo); wajib untuk test Browser | `package.json:62`, `tests.yml:347–350` |
| k6 (uji beban) | belum dipasang; dipasang setelah izin user; cara instal resmi `[VERIFIKASI]` | uji beban resmi ditunda: [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda |

Versi yang tercatat di mesin pengembang terakhir: PHP 8.5.2, Composer 2.8.11, Node 24.19.0, npm 11.17.0, Docker 28.0.4 / Compose v2.34. `[VERIFIKASI]` angka ini berasal dari dokumen lama dan tidak diperiksa ulang karena unit dokumen ini tidak menjalankan alat. Batas `composer.json` (`^8.3`) lebih longgar dari versi yang dipakai CI (8.5); versi mesin lokal tidak dikunci oleh repo.

`pnpm-workspace.yaml` ada di akar repo, tetapi tidak dipakai workflow maupun Dockerfile. `[VERIFIKASI]` tujuan berkas itu tidak tertulis.

### Aturan instalasi paket

- `.npmrc` di akar repo berisi satu baris `ignore-scripts=true` (`.npmrc:1`): skrip install paket npm tidak dijalankan. Akibatnya `npm ci` tidak mengunduh browser; Chromium dipasang sendiri dengan `npx playwright install` (CI: `npx playwright install --with-deps chromium`, `tests.yml:349–350`).
- `whatsapp-service/.npmrc` tidak ada. Paket service dipasang dengan `--ignore-scripts` eksplisit: `npm --prefix whatsapp-service ci --ignore-scripts` (`tests.yml:70`) dan `npm ci --omit=dev --ignore-scripts` (`whatsapp-service/Dockerfile:9`). `[VERIFIKASI]` apakah npm membaca `.npmrc` akar untuk perintah yang dijalankan di dalam `whatsapp-service/`: komentar `tests.yml:67–68` menyatakan tidak, komentar `whatsapp-service/Dockerfile:7` menyebut sama dengan development; belum diuji.
- Aturan instalasi paket untuk penulis kode: [05-code-style.md](05-code-style.md) §Node.js.
- Paket Composer dipasang dengan `composer install`; memaksa instalasi (`--ignore-platform-reqs`) dilarang.

### Inventaris paket langsung

Sumber: `composer.json:11–37`, `package.json:14–73`, `whatsapp-service/package.json:10–17`. Tabel ini hanya mencatat nama dan fungsi; ringkasan stack ada di [02-architecture.md](02-architecture.md) §Stack. Paket tanpa pemakai yang terbukti dicatat sebagai `[VERIFIKASI]`; deklarasi manifest saja belum membuktikan paket bisa dicopot.

| Kelompok | Paket | Fungsi |
|---|---|---|
| Composer, aplikasi | `laravel/framework`, `laravel/fortify`, `inertiajs/inertia-laravel`, `laravel/wayfinder`, `laravel/tinker` | kerangka, autentikasi, jembatan halaman, route bertipe untuk TypeScript, konsol interaktif |
| Composer, aplikasi | `spatie/laravel-permission`, `spatie/laravel-activitylog`, `spatie/laravel-medialibrary` | role dan izin, audit log, lampiran medis |
| Composer, aplikasi | `maatwebsite/excel`, `barryvdh/laravel-dompdf` | ekspor XLSX/CSV, ekspor PDF |
| Composer, aplikasi | `laravel/chisel` | tercantum di manifest; skrip pemasangan kit yang memakainya sudah tidak ada. Ditandai untuk dicopot (pekerjaan terpisah) |
| Composer, dev | `pestphp/pest`, `pestphp/pest-plugin-laravel`, `pestphp/pest-plugin-browser` | test; plugin Browser butuh ekstensi `sockets` |
| Composer, dev | `larastan/larastan`, `laravel/pint`, `fakerphp/faker`, `laravel/pail`, `nunomaduro/collision` | analisis statis, gaya PHP, data palsu (juga dipakai seeder demo di staging), log langsung, tampilan galat test |
| Composer, dev | `laravel/sail`, `laravel/pao`, `mockery/mockery` | `[VERIFIKASI]` pemakai di kode belum dicek; deklarasi dibawa kit |
| npm, aplikasi | `react`, `react-dom`, `typescript`, `@inertiajs/react`, `@inertiajs/vite` | antarmuka, tipe, klien Inertia |
| npm, aplikasi | `vite` (dialihkan ke `@voidzero-dev/vite-plus-core`), `laravel-vite-plugin`, `@vitejs/plugin-react`, `@tailwindcss/vite`, `tailwindcss`, `tw-animate-css` | build dan CSS |
| npm, aplikasi | paket `@radix-ui/react-*` (avatar, checkbox, dialog, dropdown-menu, label, popover, select, separator, slot, tabs, toggle, toggle-group, tooltip), `class-variance-authority`, `clsx`, `tailwind-merge`, `lucide-react`, `sonner` | komponen kit di `resources/js/components/ui/*`, ikon, toast |
| npm, aplikasi | `@tanstack/react-table`, `react-day-picker`, `lottie-react`, `@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities`, `@fontsource-variable/plus-jakarta-sans`, `concurrently` | Data Table, pemilih tanggal, animasi keadaan kosong, drag-and-drop kalender, huruf aplikasi; `concurrently` `[VERIFIKASI]` pemakai belum dicek |
| npm, dev | `vite-plus`, `@laravel/vite-plugin-wayfinder`, `@rolldown/plugin-babel`, `babel-plugin-react-compiler`, `@testing-library/react`, `jsdom`, `playwright`, `@types/node` | build/lint/test (`vp`), generator route, React Compiler, test komponen, Playwright |
| npm, `optionalDependencies` | `@rollup/rollup-linux-x64-gnu` dan `@rollup/rollup-win32-x64-msvc` dikunci tepat 4.9.5; `@tailwindcss/oxide-*`, `lightningcss-*` (linux-x64-gnu, win32-x64-msvc); `@laravel/multiplex` | biner per platform. Alasan kunci versi Rollup 4.9.5 tidak tertulis di kode maupun dokumen `[VERIFIKASI]`; usulan pencopotan pin menunggu bukti kebutuhan lintas platform (pekerjaan terpisah). Fungsi `@laravel/multiplex` `[VERIFIKASI]` |
| `whatsapp-service` | `@whiskeysockets/baileys` 7.0.1 (tepat), `qrcode` 1.5.4 (tepat); dev `typescript` 5.9.3, `@types/node` 24.19.2 | sambungan WhatsApp, gambar QR, tipe |

Pencopotan paket yang tidak terpakai, identitas proyek di manifest, dan perapian lain ada di §Hal terbuka (pekerjaan kode terpisah).

### Menyiapkan lokal

Urutan menyiapkan mesin baru:
1. `docker compose up -d`, lalu `docker compose ps` sampai `toothfairy-mysql` berstatus `healthy`. Kontainer hanya MySQL; port diikat ke `127.0.0.1:3306` (`docker-compose.yml:16–17`).
2. Salin `.env.example` ke `.env`, isi `DB_PASSWORD` dan `DB_ROOT_PASSWORD`, lalu `php artisan key:generate`. Satu berkas `.env` di akar dipakai bersama Docker Compose (interpolasi `${DB_*}`, `docker-compose.yml:12–15`) dan Laravel. Komentar baris pertama contoh dipertahankan: "Salin ke .env lalu isi password. Jangan commit .env."
3. Pasang paket dan migrasi. Skrip `composer setup` (`composer.json:51–58`) merangkum: `composer install`, salin `.env` bila belum ada, `key:generate`, `migrate --force`, `npm install`, `npm run build`. CI tidak memakainya.
4. Seeder (lihat "Seeder per lingkungan" di bawah), lalu `composer run dev`.
5. Service WhatsApp, bila dibutuhkan (lihat "WhatsApp di lokal").

Berkas yang diabaikan Git (`.gitignore`): `.env`, `.env.backup`, `.env.production`, `.env.staging`, `whatsapp-service/storage/`, `whatsapp-service/node_modules/`, `tests/Browser/Screenshots`, `tests/Browser/Traces`, serta berkas Wayfinder hasil mesin (`/resources/js/actions`, `/resources/js/routes`, `/resources/js/wayfinder`). `AGENTS.md` dan `CLAUDE.md` bagian repo (tidak diabaikan). Berkas Wayfinder dibuat oleh build (`npm run build`; plugin Vite memanggil `php artisan`) dan tidak diedit atau di-commit.

### Proses lokal

| Proses | Perintah | Catatan |
|---|---|---|
| Server, queue, log, Vite, scheduler | `composer run dev` (menjalankan `php artisan dev`, `composer.json:59–62`) | `php artisan dev:list` menampilkan lima proses: `scheduler`, `server`, `queue`, `logs`, `vite` |
| Queue | di `composer run dev`: `php artisan queue:listen --queue=otp,default --tries=1 --timeout=0` (`AppServiceProvider.php:52`). Manual: `php artisan queue:work --queue=otp,default` | antrean `otp` dibaca lebih dulu; job dapat menentukan jumlah percobaan sendiri (contoh `SendPasswordResetOtp::tries()`, `app/Jobs/SendPasswordResetOtp.php:45–48`) |
| Scheduler | di `composer run dev`: `php artisan schedule:work` (`AppServiceProvider.php:50`) | daftar tugas dan jamnya ada di `routes/console.php:14–18`; penjelasan di [02-architecture.md](02-architecture.md) §Scheduler |
| Log langsung | proses `logs` (Pail) | hanya bila ekstensi `pcntl` dan Pail tersedia |
| WhatsApp | `npm --prefix whatsapp-service run start` | dinyalakan manual di terminal kedua; tidak ikut `composer run dev` |
| MySQL | `docker compose up -d` | lihat "Database lokal" |

Tugas terjadwal di `routes/console.php`: generator sesi harian `01:00` (zona aplikasi UTC), pembatalan pendaftaran yang belum diputuskan tiap menit, penanda terlambat tiap menit, dan `activitylog:clean --force` harian `03:00` menurut zona klinik (`config/clinic.php:12`). Command contoh `inspire` (`routes/console.php:10–12`) masih terdaftar.

### Database lokal

- Container `toothfairy-mysql`, image `mysql:8.4`, server `utf8mb4` dan `utf8mb4_unicode_ci` (`docker-compose.yml:8–10`), data di volume `toothfairy-mysql-data`, `restart: unless-stopped`, healthcheck `mysqladmin ping` (`docker-compose.yml:21–25`).
- Dua database: development (nama dari `DB_DATABASE` di `.env`; `toothfairy_poli_gigi`) dan testing `toothfairy_poli_gigi_testing`. Database testing dibuat oleh `docker/mysql/init/01-create-testing-database.sql` (collation `utf8mb4_unicode_ci`, hak penuh untuk akun aplikasi). Berkas init hanya dijalankan image MySQL saat volume data masih kosong; volume yang sudah terisi tidak mendapat database testing otomatis.
- Test memakai MySQL, bukan SQLite, karena test konkurensi membutuhkan `SELECT … FOR UPDATE` dengan perilaku sama seperti produksi. `config/database.php:20` membawa SQLite sebagai koneksi bawaan bila `DB_CONNECTION` tidak diisi, jadi `.env` wajib memilih MySQL.
- Pengaman database testing: `phpunit.xml` mengunci `DB_CONNECTION` dan `DB_DATABASE` lewat `<env>` (`:34–35`) dan juga `<server>` (`:43–44`). Entri `<server>` ada karena variabel `DB_*` yang ter-export di shell mengalahkan entri `<env>`, sehingga test (`RefreshDatabase`, `tests/Pest.php:19`) bisa mengenai database development.
- Test paralel membuat database `toothfairy_poli_gigi_testing_test_{1..N}`. Akun MySQL test wajib punya hak pada pola `toothfairy\_poli\_gigi\_testing\_test\_%`; hak ini diberikan user secara manual, tidak ada di berkas init (`[VERIFIKASI]` pada mesin baru). Database paralel tertinggal dan dipakai ulang; hapus dengan `--drop-databases`, paksa buat ulang dengan `--recreate-databases`. Test di `tests/Concurrency` berjalan serial dan mengharuskan nama database persis `toothfairy_poli_gigi_testing` (tanpa `--parallel`).
- Memori proses test diatur `1G` di `phpunit.xml:27`.
- Perintah artisan yang mengubah database development (mis. `php artisan migrate`) boleh dijalankan selama tahap pengembangan bila sesuai migrasi dan seeder yang sudah disetujui. Database testing hanya disentuh lewat `php artisan test`. Worker menjalankan perintah database manual hanya bila spec tertulis memintanya. Tetap dilarang: hard delete data medis dan menyentuh database di luar development.

### Seeder per lingkungan

| Seeder | Lokal | Testing | Docker staging | Produksi |
|---|---|---|---|---|
| Inti (`DatabaseSeeder`: `RoleAndPermissionSeeder`, `ClinicSeeder`, `ToothConditionSeeder`, `ConsentTextSeeder`, `SystemSettingSeeder`; `DatabaseSeeder.php:14–20`) | berjalan | berjalan | berjalan | berjalan |
| `DemoDataSeeder` (akun dan pasien fiktif; dipanggil `DatabaseSeeder.php:22–24`) | berjalan | berjalan | berjalan | tidak berjalan; langsung kembali tanpa query dan tanpa keluaran (`DemoDataSeeder.php:35–38`) |
| `NearNowScheduleSeeder` (jadwal dan sesi uji dekat jam sekarang; manual, tidak dipanggil `DatabaseSeeder`) | berjalan | berjalan | berjalan | tanpa query; satu peringatan lalu kembali (`NearNowScheduleSeeder.php:41–44`) |

- `NearNowScheduleSeeder` dijalankan manual: `php artisan db:seed --class=NearNowScheduleSeeder`. Isi seeder dan tabel yang dibuatnya: [domains/03-schedule-sessions/data.md](domains/03-schedule-sessions/data.md) §5 Seeder/factory terkait; akun demo: [domains/02-access-organization/data.md](domains/02-access-organization/data.md) §5 dan [domains/01-auth-account/data.md](domains/01-auth-account/data.md) §5.
- `DemoDataSeeder` membuat akun demo semua peran (`DemoDataSeeder.php:23–29`) dan mensyaratkan `RoleAndPermissionSeeder` sudah berjalan. Sandi awal akun demo dan akun buatan petugas dipakai bersama (risiko diterima; lihat [04-security-privacy.md](04-security-privacy.md)).
- Seeder inti dapat dijalankan ulang: `ClinicSeeder`, `ConsentTextSeeder`, `SystemSettingSeeder`, dan `ToothConditionSeeder` memakai `firstOrCreate`, sehingga pengaturan yang sudah diubah admin dipertahankan. `[VERIFIKASI]` `RoleAndPermissionSeeder` tidak dicek.
- Seeder inti berjalan juga di produksi, termasuk teks persetujuan versi 1 yang aktif dengan tempat kosong (lihat §Produksi).
- Superadmin pertama dibuat dengan perintah interaktif `php artisan app:create-superadmin` (`CreateSuperadminCommand.php:18`) saat instalasi di lingkungan mana pun; seeder inti hanya membuat peran. Akun Superadmin demo hanya dari `DemoDataSeeder`. Nama cabang awal diatur `CLINIC_PILOT_BRANCH_NAME` (`config/clinic.php:10`, dipakai `ClinicSeeder.php:14`). Aturan Superadmin utama: [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) §4.
- Aturan lingkungan dengan data: tanpa data pasien nyata di lokal, testing, dan staging; data demo fiktif. Migrasi bersih harus dapat diulang. Data nyata hanya dipindah dengan kontrol (lihat §Produksi).
- **Isi ulang database (aturan disetujui).** Tidak ada migrasi data lama. Setelah perbaikan aturan jadwal dan pendaftaran, database development, testing, dan staging diisi ulang dari migrasi dan seeder, dan semua seeder (termasuk `NearNowScheduleSeeder`) wajib mematuhi aturan baru: sesi dokter tidak bentrok, satu pasien tidak punya pendaftaran aktif yang beririsan, asisten tidak ditugaskan di dua cabang pada jam beririsan, dan sesi berada di dalam jam buka cabang. Dibuktikan dengan test. **Keadaan kode sekarang:** aturan-aturan itu belum ada di kode, jadi seeder belum memeriksanya; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md). Aturan rinci: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) dan [domains/04-booking/spec.md](domains/04-booking/spec.md). Perintah isi ulang development `php artisan migrate:fresh --seed` `[VERIFIKASI]` belum dijalankan; perintah penghapus basis data hanya diblokir di produksi (`AppServiceProvider.php:91–93`).

### Cek collation database

Keunikan label kondisi gigi tanpa membedakan huruf besar/kecil bergantung pada collation kolom `tooth_conditions.label`: validasi aplikasi memakai `Rule::unique` (`StoreToothConditionRequest.php:20`, `UpdateToothConditionRequest.php:24`), kolom tidak mendeklarasikan collation, dan tidak ada indeks unik di database (`create_tooth_conditions_table.php:13–14`). Collation yang dibutuhkan: tidak peka huruf besar/kecil, mis. `utf8mb4_unicode_ci`. Rincian aturan: [domains/07-odontogram/data.md](domains/07-odontogram/data.md) §2.4.

| Lingkungan | Sumber collation | Pemeriksaan |
|---|---|---|
| Lokal | server `--collation-server=utf8mb4_unicode_ci` (`docker-compose.yml:10`); kolom dari `config/database.php:57,77` (`DB_COLLATION`, bawaan `utf8mb4_unicode_ci`) | `[VERIFIKASI]` collation aktual belum dicek |
| Testing lokal | `01-create-testing-database.sql` (database dibuat `utf8mb4_unicode_ci`) | `[VERIFIKASI]` |
| Docker staging | `--collation-server=utf8mb4_unicode_ci` (`docker-compose.staging.yml:31`) | `[VERIFIKASI]` |
| CI | langkah "Samakan collation database uji": `ALTER DATABASE … utf8mb4_unicode_ci` (`tests.yml:190–195`, `:333–338`), karena service container GitHub tidak menerima argumen server | `[VERIFIKASI]` |
| Produksi | belum ada; wajib `utf8mb4` dengan collation tak peka huruf, atau `DB_COLLATION` diatur sama | wajib dicek sebelum data nyata |

Pemeriksaan (baca-saja; kueri ini ditulis untuk dokumen ini dan `[VERIFIKASI]` belum dijalankan):

```sql
SELECT @@character_set_database, @@collation_database;
SELECT TABLE_COLLATION FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tooth_conditions';
SELECT COLLATION_NAME FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tooth_conditions' AND COLUMN_NAME = 'label';
```

Hasil yang menunjukkan collation peka huruf (akhiran `_cs` atau `_bin`) berarti aturan keunikan nama tidak berlaku di lingkungan itu.

### Cek level log

Level log per lingkungan: lokal `debug`, staging `info`, produksi `info`. Seluruh saluran log membaca `LOG_LEVEL` dan memakai `debug` bila variabel itu tidak diberikan (`config/logging.php:64,71,79,89,95,107,118,125`), jadi staging dan produksi wajib mengisinya eksplisit. Cara cek: (1) lihat baris `LOG_LEVEL` di berkas `.env` lingkungan itu tanpa menampilkan variabel lain; (2) level efektif dengan `php artisan config:show logging` `[VERIFIKASI]` perintah belum dijalankan untuk dokumen ini. Di staging konfigurasi di-cache saat container `app` menyala (`docker/staging/entrypoint.sh:10`), jadi jalankan lewat `docker compose -f docker-compose.staging.yml exec app …` dan nyalakan ulang container setelah mengubah `.env.staging`. `[VERIFIKASI]` nilai `LOG_LEVEL` pada `.env.staging.example` belum dibaca untuk dokumen ini (berkas itu tidak dibuka).

### WhatsApp di lokal

**Keadaan kode sekarang** (`whatsapp-service/`):
- Satu sesi Baileys saja; folder sesi `whatsapp-service/storage/auth/` (izin 700, di-gitignore). Idempotensi disimpan di memori proses dan hilang saat service dimulai ulang. Kontrak, rute, dan perilaku: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md).
- Konfigurasi dibaca dari env dan divalidasi saat start: `WHATSAPP_SERVICE_SECRET` kosong, `PORT` di luar 1 sampai 65535, atau `HOST` berformat salah menolak start dengan `config_invalid` dan kode keluar 1 (`whatsapp-service/src/server.ts:71–105`). Bind bawaan `127.0.0.1`, port bawaan 3001; `HOST` dapat diatur (`server.ts:89–103`).
- Perintah `npm --prefix whatsapp-service run start` memuat `whatsapp-service/.env` bila ada (`package.json:6`, `node --env-file-if-exists=.env`).

**Kunci bersama (`app:whatsapp-setup`).** Dijalankan sekali per lingkungan lokal, sebelum menyalakan service: `php artisan app:whatsapp-setup` (`WhatsappSetupCommand.php:17`).
- Membuat kunci acak 64 karakter heksadesimal dan menuliskan nilai yang sama ke `.env` akar dan `whatsapp-service/.env` (dibuat dari `whatsapp-service/.env.example` bila belum ada), tanpa pernah menampilkan nilainya. Berkas service ditulis dengan izin `0600`, berkas akar mempertahankan izinnya. Bila penulisan berkas kedua gagal, berkas pertama dipulihkan.
- Kunci yang sudah terisi di salah satu berkas ditolak kecuali dengan `--force`, yang mengganti kunci di kedua berkas (`WhatsappSetupCommand.php:124–125`). Di production perintah meminta konfirmasi (`:23`).
- Setelah sukses: nyalakan ulang aplikasi dan service; bila konfigurasi di-cache, jalankan `php artisan config:clear` lebih dulu (perintah hanya memberi petunjuk).
- Perintah bekerja pada `.env` akar; staging memakai satu berkas `.env.staging` yang diisi lewat langkah di §Docker staging. `[VERIFIKASI]` perilaku perintah di dalam container staging tidak diuji.

**Hasil uji koneksi nyata.** Terbukti pada versi Baileys 7.0.1: service mencapai status `needs_pairing`, menghasilkan QR, dan permintaan bertanda tangan dijawab 200; pairing sungguhan dengan ponsel dan OTP ke nomor asli berhasil diuji user di staging. `[VERIFIKASI]` hasil ini berasal dari uji sebelumnya dan belum diperiksa ulang pada commit `52c8d6b`. Pairing dan kirim pesan dengan ponsel nyata tetap UAT manual (bukan test otomatis): [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda; test: [domains/12-whatsapp-service/tests.md](domains/12-whatsapp-service/tests.md). Test otomatis tidak pernah menyambung ke WhatsApp sungguhan.

**Database service per lingkungan (aturan disetujui; rancangan).** Service WhatsApp mendapat antrean dan database sendiri, terpisah dari database aplikasi, di server MySQL yang sama, satu database per lingkungan (lokal, testing, staging, produksi). Idempotensi berbasis `request_id` disimpan di database itu sehingga tahan restart. Akun database service sendiri, dengan hak hanya pada database WhatsApp; kredensialnya hanya di `whatsapp-service/.env` atau `.env.staging`.
- **Keadaan kode sekarang:** belum ada database, variabel, maupun paket penyambung MySQL di service; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md).
- Nama database dan nama variabel: `[VERIFIKASI saat tiket]`. Contoh dari kesepakatan: development `toothfairy_whatsapp` dengan database testing dan staging sendiri, variabel berawalan `WHATSAPP_DB_`. Paket penyambung MySQL baru sudah disetujui; nama persisnya `[VERIFIKASI saat tiket]` dan wajib dicatat di [02-architecture.md](02-architecture.md) §Stack sebelum dipasang.
- Berkas init `docker/mysql/init/` hanya jalan saat volume kosong; pembuatan database WhatsApp lokal dan staging ditetapkan saat tiket `[VERIFIKASI]`. Di staging dan produksi database itu ikut cadangan database biasa (isinya hanya pesan aktif dan idempotensi).
- Job CI yang menjalankan test service butuh database testing service; sekarang job `cek` tanpa MySQL (§CI GitHub). Penyesuaian ditetapkan saat tiket `[VERIFIKASI]`.
- `app:whatsapp-setup` diperluas untuk variabel database service, dan `whatsapp-service/.env.example` serta compose staging disesuaikan. Itu rancangan, belum ada di kode.

**Panduan scan QR (langkah tingkat lingkungan).** Perilaku halaman dan hak akses dimiliki [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) dan [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md).
1. Pastikan service berjalan, kunci bersama sama di kedua sisi, dan status sambungan di halaman `admin/whatsapp` `needs_pairing` (QR hanya ditampilkan pada status itu; `WhatsappConnectionController.php:25–61`).
2. **Nomor utama aplikasi (OTP):** Superadmin membuka halaman WhatsApp, lalu memindai QR dengan aplikasi WhatsApp di ponsel nomor utama (fitur perangkat tertaut).
3. **Nomor cabang (pemberitahuan):** Admin cabang itu, atau Superadmin yang membantu, memindai QR di halaman WhatsApp untuk cabangnya dengan ponsel nomor cabang. **Keadaan kode sekarang:** hanya satu halaman `admin/whatsapp` untuk satu nomor; sesi per cabang belum ada di kode; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md).
4. Sesi tiap lingkungan berdiri sendiri: lokal di `whatsapp-service/storage/auth/`, staging di volume `toothfairy_staging-whatsapp-auth`. Sesi lokal tidak dibawa ke staging; staging dan produksi perlu scan sendiri.
5. Sesi disimpan lokal tanpa cadangan. Bila folder atau volume sesi hilang, scan ulang. Tidak ada panduan darurat bila nomor diblokir, dan tidak ada daftar nomor yang diizinkan di laptop (risiko akun tidak resmi diterima).

### Test dan pembatasan di Mac

Suite penuh hanya dijalankan di GitHub Actions. Di Mac hanya test yang berkaitan dengan perubahan, serial atau paling banyak `--processes=2`; aturan lengkap dan perintah: [06-testing.md](06-testing.md) §Cara menjalankan. Ringkasannya:

```bash
docker compose up -d                                          # MySQL healthy
php artisan test tests/Feature/Appointments                   # folder/berkas yang ditambah atau diubah
php artisan test --filter="BOOK-04"
php artisan test tests/Browser/NamaHalamanTest.php            # Browser: berkas halaman yang disentuh, serial
php artisan test --testsuite=Concurrency                      # serial, terpisah; hanya bila menyentuh kuota/penomoran
npm run test -- resources/js/components/ui/button.test.tsx    # Vitest berkas terkait
npm --prefix whatsapp-service test                            # hanya bila menyentuh service
```

- Dilarang di Mac: suite penuh (`php artisan test` atau `--parallel` tanpa path/filter, `--testsuite=Browser` penuh), lebih dari `--processes=2`, dan beban CPU buatan. `[VERIFIKASI]` meneruskan path Vitest lewat `npm run test --` belum dicoba.
- Variabel environment mengalahkan `.env`: repository dotenv Laravel bersifat immutable, nilai yang sudah ada di environment proses tidak diganti oleh `.env` maupun `Env::getRepository()->set()`. Test konfigurasi yang mengubah nilai env karena itu mengisi dan memulihkan `$_ENV`, `$_SERVER`, dan `putenv` (contoh `tests/Unit/ClinicConfigTest.php`, `tests/Unit/AppNameConfigTest.php`). Konvensi test: [06-testing.md](06-testing.md) §Konvensi.

## Docker staging

Satu grup Compose `toothfairy_staging` (`name: toothfairy_staging`, `docker-compose.staging.yml:4`) di laptop, berdampingan dengan development. `docker-compose.yml` dan `toothfairy-mysql` tidak berubah. Mode mirip produksi: `APP_ENV=staging`, `APP_DEBUG=false`, tanpa HTTPS (HTTP hanya untuk akses lokal, NFR-10). Staging memakai database, volume, dan port sendiri.

### Container

| Container | Isi | Port laptop |
|---|---|---|
| `mysql` | `mysql:8.4`, `utf8mb4`, volume `toothfairy_staging-mysql-data`; kredensial dari `DB_*` di `.env.staging` yang dipetakan ke `MYSQL_*` oleh entrypoint compose (`:21–26`) | `127.0.0.1:3307` |
| `app` | PHP-FPM (`php:8.5-fpm`), berjalan sebagai `www-data`; menunggu MySQL sehat, lalu entrypoint menjalankan `migrate --force`, `config:cache`, `route:cache`, `view:cache`; sehat setelah selesai dan PHP-FPM menerima koneksi di port 9000 | tidak dibuka |
| `web` | nginx 1.29-alpine; melayani `public/` dan meneruskan PHP ke `app:9000`; healthcheck `GET /up` | `127.0.0.1:8080` |
| `queue` | image `app`; `php artisan queue:work --queue=otp,default` | tidak dibuka |
| `scheduler` | image `app`; `php artisan schedule:work` | tidak dibuka |
| `whatsapp` | `node:24-slim`; `npm ci --omit=dev --ignore-scripts`; `HOST` dan `PORT` di compose; volume sesi; healthcheck koneksi TCP ke port service | tidak dibuka |

- `queue` dan `scheduler` menunggu `app` sehat (migrasi selesai) agar tidak berebut migrasi. Hanya proses `php-fpm` yang menjalankan migrasi dan cache (`docker/staging/entrypoint.sh:7–14`).
- Volume bernama: `toothfairy_staging-mysql-data`, `toothfairy_staging-storage-app` (berisi disk privat `medical`, `storage/app/private/medical`), `toothfairy_staging-storage-logs`, `toothfairy_staging-whatsapp-auth` (`docker-compose.staging.yml:122–130`). Aplikasi tidak memakai disk `public` (`storage:link` tidak diperlukan).
- Tanpa interpolasi `${...}` di `docker-compose.staging.yml`: semua nilai dari `.env.staging` lewat `env_file`, supaya `.env` development tidak terbaca tanpa sengaja. Container `whatsapp` memakai `env_file` `.env.staging` yang sama dengan `app`, dengan `HOST` dan `PORT` di blok `environment` compose (`:103–107`).
- `HOST=0.0.0.0` di container `whatsapp` agar `app`, `queue`, dan `scheduler` dapat memanggil `http://whatsapp:3001`; port 3001 tidak dipublikasikan ke laptop. Kontrak HMAC tidak berubah oleh nilai `HOST`.
- Image `app` memasang paket Composer termasuk dev (`app.Dockerfile:18–28`), karena seeder demo memakai Faker.

### Berkas dan isi image

| Berkas | Isi |
|---|---|
| `docker-compose.staging.yml` | grup, container, volume (di atas) |
| `docker/staging/app.Dockerfile` | stage `php-base`, `vendor`, `assets`, target `app` dan `web` |
| `docker/staging/entrypoint.sh` | migrasi dan cache (hanya proses `php-fpm`) |
| `docker/staging/php.ini` | `upload_max_filesize` dan `post_max_size` 12M (lampiran maksimum 10 MB, NFR-13, aturan aplikasi 10240 KB di `config/clinic.php:46`), `memory_limit` 256M, `expose_php` Off, opcache aktif tanpa cek waktu berkas |
| `docker/staging/nginx.conf` | `client_max_body_size 12m`; `resolver 127.0.0.11 valid=10s ipv6=off` dan `set $php_upstream app:9000` agar alamat `app` ditanyakan ulang bila container dibuat ulang; buffer FastCGI 32k dan 16×16k karena header `Link` preload aset Vite lebih besar dari buffer bawaan |
| `whatsapp-service/Dockerfile` | `node:24-slim`, `storage/auth` izin 700 milik `node`, `CMD node src/server.ts` |
| `.dockerignore` | konteks build tanpa rahasia (`.env`, `.env.*`), `node_modules`, `vendor`, `storage/*`, `tests`, `reference/`, `project_doc` |

Ekstensi PHP image (`docker-php-ext-install`, `app.Dockerfile:12–16`): `pdo_mysql` (koneksi MySQL); `zip`, `gd`, `exif` (paket non-dev: ekspor Excel/PhpSpreadsheet, dompdf, medialibrary; `composer check-platform-reqs --no-dev`); `intl`, `bcmath` (disarankan paket Laravel/Carbon); `pcntl` (sinyal berhenti halus untuk `queue:work`); `sockets` (paket dev `pest-plugin-browser` ikut terpasang). OPcache tidak dipasang karena sejak PHP 8.5 menjadi bagian inti.

### Menjalankan dari nol

```bash
cp .env.staging.example .env.staging           # berkas ini di-gitignore
# isi rahasia acak tanpa menampilkannya (nilai langsung ditulis ke berkas):
for key in DB_PASSWORD DB_ROOT_PASSWORD WHATSAPP_SERVICE_SECRET; do
  sed -i.bak "s|^${key}=.*|${key}=$(openssl rand -hex 32)|" .env.staging
done
sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env.staging
rm .env.staging.bak
docker compose -f docker-compose.staging.yml up -d --build
docker compose -f docker-compose.staging.yml ps                # semua running, yang punya healthcheck "healthy"
docker compose -f docker-compose.staging.yml exec app php artisan db:seed --force
docker compose -f docker-compose.staging.yml exec app php artisan db:seed --class=NearNowScheduleSeeder --force
```

- Alamat <http://localhost:8080>; akun demo dari `DemoDataSeeder` (sandi awal dipakai bersama; lihat [04-security-privacy.md](04-security-privacy.md)). MySQL staging dari laptop: `127.0.0.1:3307`.
- Log: `docker compose -f docker-compose.staging.yml logs -f <app|web|queue|scheduler|whatsapp|mysql>`; log aplikasi juga di volume `storage/logs` (`… exec app tail -f storage/logs/laravel.log`).
- Matikan tanpa menghapus data: `… down`. Hapus juga semua data staging (volume): `… down -v`.
- WhatsApp staging belum terhubung sampai sesi di-scan: lihat "Panduan scan QR" di §Lokal.
- Isi ulang database staging (aturan disetujui, lihat "Isi ulang database" di §Lokal): `… down -v`, `up -d --build`, lalu dua perintah `db:seed` di atas.

### Beda staging dan production

Penjaga perilaku di `AppServiceProvider.php:89–96`:
- `DB::prohibitDestructiveCommands` aktif hanya di production; di staging (dan lokal) data demo boleh dikosongkan dan diisi ulang.
- `Model::preventLazyLoading` aktif di semua mode selain production, jadi menyala di staging dan lokal.
- Aturan kata sandi sama di semua mode: minimal 8 karakter tanpa syarat tambahan (`Password::min(8)`).
- Seeder demo berjalan di staging, tidak di production (§Lokal, "Seeder per lingkungan").

### Variabel `.env.staging`

Grup staging memakai berkas sendiri `.env.staging` (di-gitignore); contoh tanpa rahasia: `.env.staging.example` (di-commit), bukan `.env` development. Yang diubah dibanding lokal (nama variabel): `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY`, `DB_HOST`, `DB_PORT` (nama service `mysql` di jaringan grup; port laptop 3307 hanya untuk alat di luar Docker), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `WHATSAPP_SERVICE_URL` (alamat container `whatsapp`), `WHATSAPP_SERVICE_SECRET` (satu nilai untuk `app`, `queue`, dan `whatsapp`), `LOG_STACK` (log ke berkas dan ke stderr agar terlihat di `docker compose logs`), dan `LOG_LEVEL`. Variabel lain mengikuti `.env.example`. `[VERIFIKASI]` daftar ini disusun dari compose dan temuan; `.env.staging.example` tidak dibuka untuk dokumen ini. Tabel lengkap: §.env.

## CI GitHub

Berkas `.github/workflows/tests.yml` (nama workflow `tests`) menjalankan pemeriksaan penuh: gaya, tipe, test, dan build. Suite penuh hanya dijalankan di sini, tidak di laptop. Alur kerja: branch kerja di-push, PR ke `staging`, dan CI hijau sebelum merge; aturan Git: `_root/AGENTS.md`. Sisi test (cara menjalankan, flaky): [06-testing.md](06-testing.md) §CI.

### Konfigurasi umum

| Hal | Isi (`tests.yml`) |
|---|---|
| Pemicu | `push` ke `main` dan `staging`; `pull_request` (`:10–15`) |
| Izin | `permissions: contents: read` (`:17–18`) |
| Konkurensi | satu run per ref: grup `tests-<workflow>-<ref>`, `cancel-in-progress: true`; run lama dibatalkan saat ada push baru (`:21–23`) |
| Runner | `ubuntu-latest` |
| MySQL | service container `mysql:8.4` dengan database `toothfairy_poli_gigi_testing` di job `php` dan tiap shard `browser`; healthcheck `mysqladmin ping`; kata sandi uji khusus runner tercantum di workflow, bukan rahasia |
| PHP, Node | PHP 8.5 dengan ekstensi `pdo_mysql, intl, zip, gd, bcmath, exif, pcntl, sockets` (sama dengan image staging), `memory_limit=1G`; Node 24 |
| Action | dikunci dengan SHA: `actions/checkout` v7.0.1, `shivammathur/setup-php` v2, `actions/setup-node` v7.1.0, `actions/upload-artifact` v7.0.2. `.github/dependabot.yml` memperbarui action mingguan, dikelompokkan, dengan jeda 5 hari |
| Env job | `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` (akun root karena test paralel membuat database `…_test_N`). `DB_CONNECTION` dan `DB_DATABASE` jangan diisi di env job: `phpunit.xml` mengisinya dan tidak mengalahkan variabel yang sudah ada |
| `.env` | `cp .env.example .env` lalu `php artisan key:generate` di tiap job |

### Job

| Job | Nama tampil | Timeout | Menunggu | Cache npm | MySQL |
|---|---|---|---|---|---|
| `cek` | Pemeriksaan kode | 45 menit | tidak | `package-lock.json` dan `whatsapp-service/package-lock.json` (`:55–57`) | tidak |
| `php` | Unit, Feature, Concurrency | 45 menit | tidak | `package-lock.json` (`:172–173`) | ya |
| `browser` | Browser `i`/3 (matrix `shard: [1, 2, 3]`, `fail-fast: false`) | 45 menit | tidak | `package-lock.json` (`:315–316`) | ya |
| `ci` | ci | 5 menit | `cek`, `php`, `browser` (`needs`, `:409`) | tidak | tidak |

Tiga job pertama berjalan bersamaan; `ci` menunggu ketiganya. Hanya `cek` memasukkan lockfile service WhatsApp ke kunci cache. Cache yang dipakai adalah cache paket npm lewat `setup-node`, bukan cache Composer.

**Langkah `cek`:** checkout; PHP; Node; `composer install`; `npm ci`; `npm --prefix whatsapp-service ci --ignore-scripts`; `.env` dan `key:generate`; `vendor/bin/pint --test`; `vendor/bin/phpstan analyse --memory-limit=1G`; `npm run build`; `npm run check`; `npm run types:check`; `npm run test` (Vitest, dengan `LARAVEL_BYPASS_ENV_CHECK=1` hanya di langkah ini); `npm --prefix whatsapp-service run typecheck`; `npm --prefix whatsapp-service test`.

**Langkah `php`:** checkout, PHP, Node, `composer install`, `npm ci`, `.env`, "Samakan collation database uji" (`ALTER DATABASE toothfairy_poli_gigi_testing … utf8mb4_unicode_ci` lewat `MYSQL_PWD`), `npm run build`, `php artisan test --parallel --processes=4 --testsuite=Unit,Feature --log-junit storage/logs/junit-pest.xml`, `php artisan test --testsuite=Concurrency --log-junit storage/logs/junit-concurrency.xml` (serial: test mengharuskan nama database persis `toothfairy_poli_gigi_testing`), lalu unggah junit.

**Langkah `browser`:** sama sampai build, lalu `npx playwright install --with-deps chromium`; "Catat huruf di runner" (diagnostik `fc-match` dan `fc-list`, setiap perintah `|| true`, tidak boleh menggagalkan job); `vendor/bin/pest --parallel --processes=4 --testsuite=Browser --shard=<i>/3 --log-junit storage/logs/junit-pest.xml`; unggah junit; unggah tangkapan layar bila gagal.
- Browser dijalankan lewat `vendor/bin/pest` langsung, bukan `php artisan test`: artisan menyisipkan `--runner` milik paratest yang ditolak proses `--list-tests` milik `--shard`.
- Jumlah shard 3 dan 4 proses per shard (jumlah vCPU runner, satu Chromium per proses). Mengubah jumlah shard: ubah `matrix.shard`, angka `/3` di `name`, dan di perintah (`tests.yml:251`).

**Langkah `ci`:** berjalan dengan `if: always()` agar tetap melapor bila job lain gagal atau dibatalkan; keluar dengan kode 1 bila ada hasil `failure` atau `cancelled` (`:414–421`). Nama status `ci` tetap sebagai satu nama untuk proteksi branch; nama atau jumlah job lain boleh berubah tanpa mengubah aturan.

### Urutan langkah dan alasannya

- Build sebelum `npm run check` dan `types:check`: build membuat berkas Wayfinder (di-gitignore) yang dibutuhkan keduanya, dan manifest Vite yang dibutuhkan test yang merender halaman. Pest dijalankan sesudah langkah JS.
- Paket service dipasang sebelum `npm run check`: lint tipe-aware ikut memeriksa `whatsapp-service/**/*.ts` dan keluar dengan kode 1 (peringatan) bila `whatsapp-service/node_modules` belum ada.
- `LARAVEL_BYPASS_ENV_CHECK=1` hanya di langkah Vitest: `laravel-vite-plugin` menolak menyalakan server Vite bila env `CI` ada; server itu hanya dipakai Vitest, bukan server HMR.
- Pest paralel menulis satu junit gabungan; Concurrency berjalan serial dan menulis berkasnya sendiri.
- Skrip Composer `setup` dan `ci:check` tidak dipakai CI.

### Artefak

| Artefak | Nama | Kapan | Retensi |
|---|---|---|---|
| Waktu per test (junit) job `php` | `pest-junit-php-<run_id>-<attempt>` | selalu (`if: always()`) | 14 hari |
| Waktu per test job `browser` | `pest-junit-browser-<shard>-<run_id>-<attempt>` | selalu | 14 hari |
| Tangkapan layar test Browser gagal | `browser-screenshots-<shard>-<run_id>-<attempt>` | `if: failure()`; Pest menulis `tests/Browser/Screenshots/` hanya saat assertion browser gagal; tanpa berkas, tidak ada artefak | 14 hari |

Unduh dengan `gh run download <id> -n <nama artefak>`. Batas waktu test tidak dinaikkan dan tidak ada retry otomatis. Pengunggahan artefak tidak butuh izin tambahan (memakai token internal runner).

### Keadaan yang diketahui

- Komentar di `tests.yml:26–28` menyatakan job `cek` tanpa MySQL dan bahwa build/Wayfinder tidak membuka koneksi database; ditandai `[VERIFIKASI: terbukti saat run]` di komentar itu sendiri, dan belum diverifikasi untuk dokumen ini.
- Komentar `tests.yml:26–27` menyebut konfigurasi PHPStan tanpa path migrasi, padahal `phpstan.neon:5–11` memasukkan seluruh `database/` (termasuk migrasi). Perbaikan komentar: pekerjaan terpisah.
- `.gitattributes:11` memuat `export-ignore` untuk `.github/workflows/browser-tests.yml`, berkas yang tidak ada; CI aktif dan shard Browser berada di `tests.yml`. Penghapusan entri: pekerjaan terpisah.
- Pemeriksaan waktu, urutan, dan cache di atas dibaca dari workflow; efek runtime pada run nyata tidak diukur untuk dokumen ini.

## .env

Aturan: `.env` tidak pernah di-commit (`.gitignore`); `.env.example` dan `.env.staging.example` adalah contoh tanpa rahasia dan di-commit; `.dockerignore` mengecualikan `.env` dan `.env.*` dari konteks build. `APP_KEY`, kata sandi database, dan `WHATSAPP_SERVICE_SECRET` dibuat acak per lingkungan; `whatsapp-service/.env` berizin `0600`. Membaca `.env` boleh selama tahap pengembangan; nilainya tidak ditampilkan, disalin ke dokumen, atau di-commit. Aturan secret: [04-security-privacy.md](04-security-privacy.md) §Secret.

Kolom **Lingkungan** menyebut di mana variabel itu perlu diisi: `semua` = lokal, staging, produksi (testing dan CI memakai nilai dari `phpunit.xml` dan env job). **Wajib**: Ya = aplikasi atau service gagal atau salah jalan tanpa nilai; Tidak = ada bawaan di kode; Tidak dipakai = tidak ada pembaca di kode repo.

### Aplikasi

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `APP_NAME` | `config/app.php:16`, `config/session.php:132`, `config/cache.php:121`, `HandleInertiaRequests.php:54` | semua | Tidak (bawaan di `config/app.php:16`); isi bila nama di layar harus lain. Dampak di bawah |
| `APP_ENV` | `config/app.php:29`, `DatabaseSeeder.php:22`, `DemoDataSeeder.php:35`, `NearNowScheduleSeeder.php:41`, `AppServiceProvider.php:89–96` | semua | Ya; menentukan seeder demo dan penjaga di §Docker staging |
| `APP_KEY` | `config/app.php:100` | semua (rahasia, beda per lingkungan) | Ya (tanpa bawaan) |
| `APP_DEBUG` | `config/app.php:42` | semua | Ya; mati di staging dan produksi |
| `APP_URL` | `config/app.php:55`, `config/filesystems.php:44` | semua | Ya |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | `config/app.php:81,83,85` | semua | Tidak (bawaan); contoh mengisinya |
| `APP_PREVIOUS_KEYS` | `config/app.php:104` | produksi (rotasi kunci) | Tidak; tidak ada di contoh env |
| `APP_MAINTENANCE_DRIVER` | `config/app.php:122`, `phpunit.xml:29` | semua | Tidak |
| `APP_MAINTENANCE_STORE` | `config/app.php:123` | semua (baris dikomentari di contoh) | Tidak |
| `PHP_CLI_SERVER_WORKERS` | `.env.example:21` (dikomentari); tidak dibaca kode repo, `[VERIFIKASI]` dibaca server pengembangan bawaan | lokal | Tidak |
| `BCRYPT_ROUNDS` | tidak ada pembaca di `app/`, `config/`, `routes/`, `bootstrap/`; hanya contoh env dan `phpunit.xml:31` | semua | Tidak. Repo tidak punya `config/hashing.php`; `[VERIFIKASI]` pembacaan oleh konfigurasi bawaan framework (folder `vendor/` tidak dibaca untuk dokumen ini). Kode OTP memakai cost bcrypt tetap, tidak dari variabel ini (`VerifyPasswordResetOtp.php:21`) |
| `BROADCAST_CONNECTION` | tidak ada pembaca di repo; tidak ada `config/broadcasting.php` dan tidak ada paket siaran di manifest; hanya contoh env dan `phpunit.xml:32` | semua | Tidak `[VERIFIKASI]` sama seperti `BCRYPT_ROUNDS` |
| `CLINIC_PILOT_BRANCH_NAME` | `config/clinic.php:10`, `ClinicSeeder.php:14` | semua yang menjalankan seeder inti | Tidak (bawaan); nama cabang awal |

**Dampak `APP_NAME`.** `APP_NAME` adalah satu sumber nama klinik di layar: `config('app.name')` menjadi shared prop Inertia `name` (`HandleInertiaRequests.php:54`) yang dipakai judul tab ("{judul} · {nama klinik}", `resources/js/app.tsx:8–11`), merek kerangka publik, merek halaman Masuk dan Daftar serta bar atas aplikasi, kalimat persetujuan di halaman Daftar, dan pesan WhatsApp kode pemulihan (`lang/id/otp.php:9`, parameter `:clinic`). Aturan penulisan nama di layar: [design/05-ux-writing.md](design/05-ux-writing.md). Nama cookie sesi (`config/session.php:130–132`) dan prefix cache (`config/cache.php:121`) diturunkan dari `APP_NAME` lewat `Str::slug`; mengganti `APP_NAME` membuat pengguna yang sedang masuk keluar satu kali dan cache lama tidak terbaca. `phpunit.xml:30` memasang nama yang sama dengan bawaan `config/app.php:16` agar test tidak bergantung `.env`. Tidak ikut berubah: teks persetujuan versi 1 (teks hukum di `ConsentTextSeeder`) dan nama klinik di database (`ClinicSeeder.php:12`); tabel `clinics` milik [domains/02-access-organization/data.md](domains/02-access-organization/data.md). **Keadaan kode sekarang:** `resources/views/app.blade.php:24` masih memakai cadangan `config('app.name', 'Laravel')`, nama "Laravel" ganda yang belum dihapus; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md).

**Zona waktu.** Zona aplikasi UTC ditetapkan langsung di `config/app.php:68` (`'timezone' => 'UTC'`). `APP_TIMEZONE` tidak dipakai: tidak ada pembaca di kode dan tidak ada di contoh env, sehingga menambahkannya ke `.env` tidak mengubah zona aplikasi. Zona klinik tetap `Asia/Jakarta` di `config/clinic.php:12` (bukan env), dan zona tiap cabang disimpan sebagai data (`branches.timezone`). Penggunaan ketiga sumber zona (generator, jam sesi, pembersihan audit, kalender): [02-architecture.md](02-architecture.md) dan [03-data-model.md](03-data-model.md) §Aturan DB umum. Zona cabang hanya boleh Asia/Jakarta (WIB), Asia/Makassar (WITA), atau Asia/Jayapura (WIT), dan hanya boleh diganti bila cabang belum punya sesi mendatang; aturan itu milik [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) dan [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) (belum diterapkan di kode; pekerjaan terpisah, `UpdateBranchRequest.php:23`).

**Batas bisnis tetap bukan env.** Batas login, OTP, unggah, dan sejenisnya ada di `config/clinic.php` (mis. percobaan login per menit `:26`, ukuran lampiran maksimum `:46`), bukan di `.env`; nilainya tidak diubah per lingkungan. Penjelasan batas login: [domains/01-auth-account/backend.md](domains/01-auth-account/backend.md) §2 FormRequest. Batas waktu klien WhatsApp (2/25/5/10 detik) konstanta di `config/services.php:36–40`, bukan env.

### WhatsApp

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `WHATSAPP_SERVICE_URL` | `config/services.php:34` | semua | Tidak (bawaan alamat lokal); Ya di staging dan produksi (alamat container atau host service) |
| `WHATSAPP_SERVICE_SECRET` | `config/services.php:35`; `whatsapp-service/.env`; `whatsapp-service/src/server.ts:71–105` | semua; nilai sama di aplikasi dan service | Ya. Kosong: klien melempar `not_configured`, service menolak start. Diisi `app:whatsapp-setup` (lokal) |
| `PORT` | `whatsapp-service/.env.example:1`, `server.ts` | service | Tidak (bawaan 3001) |
| `HOST` | `whatsapp-service/.env.example:3`, `server.ts:89–103`, `docker-compose.staging.yml:106` | service | Tidak (kosong = bawaan `127.0.0.1`); staging diatur di compose, bukan di `.env.staging` |
| variabel database service (nama baru) | belum ada di kode | service, semua lingkungan | rancangan; nama `[VERIFIKASI saat tiket]` |

### Log

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `LOG_CHANNEL`, `LOG_DEPRECATIONS_CHANNEL` | `config/logging.php:21,35` | semua | Tidak |
| `LOG_STACK` | `config/logging.php:57` | semua | Tidak (bawaan); staging memakainya untuk log ke berkas dan stderr |
| `LOG_LEVEL` | `config/logging.php:64,71,79,89,95,107,118,125` | semua | Ya di staging dan produksi (bawaan `debug` bila kosong): lokal `debug`, staging `info`, produksi `info` |

### Database

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `DB_CONNECTION` | `config/database.php:20`; test: `phpunit.xml:34,43` | semua | Ya (bawaan config = SQLite; wajib memilih MySQL) |
| `DB_HOST`, `DB_PORT` | `config/database.php:50–51`; CI: env job | semua | Ya (staging: nama service `mysql`) |
| `DB_DATABASE` | `config/database.php:52`; `docker-compose.yml:12`; test: `phpunit.xml:35,44` | semua | Ya |
| `DB_USERNAME`, `DB_PASSWORD` | `config/database.php:53–54`; `docker-compose.yml:13–14` | semua | Ya (`DB_PASSWORD` rahasia) |
| `DB_ROOT_PASSWORD` | `docker-compose.yml:15`, `docker-compose.staging.yml:25,37`; tidak dibaca Laravel | lokal dan staging (Docker) | Ya untuk Docker |
| `DB_COLLATION` | `config/database.php:57,77` | semua | Tidak (bawaan `utf8mb4_unicode_ci`); lihat "Cek collation database" |

### Sesi, antrean, cache, disk

| Nama | Dipakai di | Lingkungan | Wajib |
|---|---|---|---|
| `SESSION_DRIVER`, `SESSION_LIFETIME` | `config/session.php:21,35` | semua | Tidak (bawaan; sesi di database) |
| `SESSION_ENCRYPT` | `config/session.php:50` | semua | Tidak; **produksi wajib aktif** (§Produksi) |
| `SESSION_PATH`, `SESSION_DOMAIN` | `config/session.php:146,159` | semua | Tidak |
| `SESSION_SECURE_COOKIE` | `config/session.php:172` | produksi (HTTPS) | Ya di produksi; **tidak ada di `.env.example`** (§Produksi) |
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
| `LARAVEL_BYPASS_ENV_CHECK` | `tests.yml:103` | CI, hanya langkah Vitest | Ya di langkah itu |
| `MYSQL_PWD` | `tests.yml:192,335` | CI, langkah collation | Ya di langkah itu |
| `MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE` | `tests.yml:127–128,270–271` (service container MySQL) | CI | Ya |
| `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` | `docker-compose.yml:12–15` dari `DB_*`; staging dipetakan di entrypoint `docker-compose.staging.yml:25` | lokal dan staging (Docker) | Diturunkan dari `DB_*`; tidak diisi langsung |

Nilai test diatur `phpunit.xml:28–44` (`APP_ENV`, `APP_NAME`, `APP_MAINTENANCE_DRIVER`, `BCRYPT_ROUNDS`, `BROADCAST_CONNECTION`, `CACHE_STORE`, `DB_CONNECTION`, `DB_DATABASE`, `DB_URL`, `MAIL_MAILER`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, dan penanda matikan `PULSE`, `TELESCOPE`, `NIGHTWATCH`), jadi test tidak bergantung `.env` mesin.

## Produksi (sebelum data nyata)

Belum ada lingkungan produksi; hosting belum dipilih (OQ-14: [09-open-items.md](09-open-items.md) §OQ). Semua butir di bawah wajib beres sebelum data pasien nyata dimasukkan. Daftar periksa keamanan di [04-security-privacy.md](04-security-privacy.md) §Checklist menautkan bagian ini.

### Transport dan konfigurasi dasar

- HTTPS dengan TLS 1.2 atau lebih baru; `APP_ENV` production; `APP_DEBUG` mati; HSTS dipasang sebelum pengguna nyata.
- Cookie sesi bertanda Secure: `SESSION_SECURE_COOKIE` wajib diisi di produksi HTTPS dan dicantumkan di contoh konfigurasi serta prosedur deploy; respons HTTPS diperiksa. **Keadaan kode sekarang:** `config/session.php:172` membaca variabel tanpa bawaan, dan variabel itu tidak ada di `.env.example` maupun contoh staging; belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md).
- Header keamanan: periksa header respons akhir dan pasang header di lapisan deploy. **Keadaan kode sekarang:** `docker/staging/nginx.conf` dan `bootstrap/app.php` tidak menetapkan header keamanan global (HSTS, kebijakan sumber konten, pembingkaian halaman, referer). Header `X-Content-Type-Options: nosniff` hanya dipasang per respons di `MedicalFileDownloadController.php:23`, `Staff/ReportController.php:51`, dan `Staff/VisitSummaryPdfController.php:25`. Lapisan hosting atau perantara bisa menambah header dan belum diperiksa. Pemasangan header: pekerjaan terpisah.
- Pengaturan aplikasi produksi: `LOG_LEVEL` diisi eksplisit (level log produksi `info`, §.env); `SESSION_ENCRYPT` diaktifkan karena token reset kata sandi disimpan di sesi; `APP_KEY`, kata sandi database, dan `WHATSAPP_SERVICE_SECRET` acak khusus produksi. Seeder demo tidak berjalan di produksi (§Lokal).
- Pengaman: `DB::prohibitDestructiveCommands` aktif hanya di production (`AppServiceProvider.php:91–93`).
- Proses yang harus berjalan terus: queue worker `php artisan queue:work --queue=otp,default` dan scheduler `php artisan schedule:work` (contoh susunan di §Docker staging); service WhatsApp sebagai proses terpisah.
- Collation database produksi tidak peka huruf besar/kecil (§Lokal, "Cek collation database").

### Alamat asli pengunjung di belakang perantara

Aturan wajib: setiap server yang berada di belakang perantara (mis. Cloudflare) wajib mengatur alamat asli pengunjung dari perantara tepercaya. Tanpa itu aplikasi melihat alamat perantara, sehingga pembatasan laju per IP (permintaan OTP, pembaruan ringkasan antrean untuk tamu, login) dibagi antar pengunjung dan catatan IP menunjukkan alamat perantara. Aturan keamanannya dimiliki [04-security-privacy.md](04-security-privacy.md) §Auth; bagian ini hanya sisi lingkungan.

**Keadaan kode sekarang:** `docker/staging/nginx.conf` tidak memuat pengaturan alamat asli (tidak ada `real_ip` maupun `set_real_ip_from`), dan tidak ada pengaturan proxy tepercaya di `bootstrap/app.php`, `app/`, maupun `config/`. Pembatasan memakai IP permintaan (`FortifyServiceProvider.php:149–162,170–175`, `AppServiceProvider.php:41–45`). Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md). Rincian server pengembangan sementara tidak dicatat di dokumen ini.

### Pengaturan PHP produksi

- `zend.exception_ignore_args` diatur `On`. Bila `Off`, jejak tumpukan yang tersimpan di `failed_jobs` dapat memuat argumen (mis. kode OTP) dan menjadi risiko. `docker/staging/php.ini` tidak mengatur direktif ini.
- Batas unggah PHP: bawaan PHP (`upload_max_filesize` 2M, `post_max_size` 8M) lebih kecil dari batas lampiran aplikasi 10 MB (`config/clinic.php:46`, 10240 KB). Produksi wajib menaikkannya, dan batas server web ikut (referensi staging: 12M di `docker/staging/php.ini:3–4` dan `client_max_body_size 12m` di `docker/staging/nginx.conf:13`).

### Cadangan lampiran pasien

Lampiran pasien tetap disimpan di disk privat server: disk `medical`, `storage/app/private/medical`, visibilitas privat, tanpa URL publik dan tidak ditautkan lewat `storage:link`, selalu diunduh lewat otorisasi (`config/filesystems.php:51–58`; `Visit.php:133`). Penyimpanan awan tidak dipakai. Aturan unggah dan unduh: [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md) dan [domains/06-clinical-records/backend.md](domains/06-clinical-records/backend.md) §1 Route.

Cadangan (backup) wajib diatur saat produksi. Keadaan: di staging folder ini ada di volume `toothfairy_staging-storage-app`, yang bertahan antar restart tetapi bukan cadangan. Prosedur cadangan lampiran (cakupan, frekuensi, tempat penyimpanan, uji pulih) belum ditetapkan; rincian masih terbuka (§Hal terbuka). Database MySQL dan database service WhatsApp ikut cadangan database biasa. Sesi WhatsApp disimpan lokal tanpa cadangan.

### Teks persetujuan data versi 1

Seeder inti membuat teks persetujuan versi 1 langsung aktif di semua lingkungan, termasuk produksi (`ConsentTextSeeder.php:13`, `is_active` true; dipanggil tanpa batas lingkungan oleh `DatabaseSeeder.php:14–20`). Butir kontak memuat tempat kosong "[alamat klinik]" dan "[nomor kontak klinik]" (`ConsentTextSeeder.php:28`). Penggantian teks adalah syarat sebelum data nyata; caranya (nonaktifkan atau batasi ke server uji, atau isi data klinik) diputuskan sebelum data nyata, disertai telaah hukum (OQ-18). Teks diganti Superadmin lewat aplikasi: [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md); persetujuan saat daftar: [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md).

### Hal lain sebelum data nyata

- Kebijakan penghapusan data nyata (OQ-10) wajib diputuskan sebelum data nyata; retensi catatan aktivitas ada di [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) dan pengaturannya di [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md).
- Uji beban dan uji keamanan resmi ditunda; sebaiknya dijalankan sebelum data nyata agar target performa dapat dibuktikan: [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda.
- Nomor WhatsApp: sesi dipasangkan sendiri di produksi (§Lokal, "Panduan scan QR"); risiko pemblokiran akun tidak resmi diterima, tanpa panduan darurat.
- Data nyata hanya dipindah ke produksi dengan kontrol; tidak ada migrasi data dari lingkungan demo.

## Keputusan & alasan

Format: `D-xx — alasan satu kalimat`. Bagian ini mencegah aturan yang sengaja diputuskan "diperbaiki balik".

**Lingkungan dan Docker**
- D-06 — MySQL 8.4 LTS dalam container `toothfairy-mysql` di `127.0.0.1:3306`; alasan tidak tertulis di sumber.
- D-224 — di tahap pengembangan, perintah yang mengubah database development boleh dijalankan sesuai migrasi dan seeder yang disetujui; alasan: pengembangan berjalan tanpa menunggu izin per perintah, dengan batas tegas (tanpa hard delete data medis, tanpa menyentuh database lain).
- D-394 — grup `toothfairy_staging` berisi enam container berdampingan dengan development, memakai database, volume, dan port sendiri; seeder demo diperluas ke staging, production tetap tanpa data demo; `HOST` service WhatsApp diatur dari env dan port tidak dibuka ke laptop; deteksi lazy loading menyala di staging dan isi ulang database demo diizinkan; alasan: lingkungan mirip produksi di laptop tanpa mengganggu development.
- D-396 — nginx staging menyelesaikan ulang alamat `app` lewat resolver Docker dan upstream berupa variabel; alasan: setelah container `app` dibuat ulang nginx menyimpan alamat lama dan menjawab 502.
- D-395 — aturan kata sandi sama di semua mode (minimal 8 karakter); alasan: perilaku seragam antara staging dan production.
- D-415 — `SESSION_SECURE_COOKIE` dicantumkan di contoh konfigurasi dan prosedur deploy, respons HTTPS diperiksa; alasan: pengaturan mudah terlewat saat HTTPS diaktifkan.
- D-416 — status header keamanan repo dicatat, pemeriksaan header masuk daftar periksa sebelum data nyata, header dipasang di lapisan deploy; alasan: syarat transport tidak boleh dianggap terpenuhi tanpa bukti.
- D-417, D-427 — level log lokal `debug`, staging `info`, production `info`; alasan: kebutuhan diagnosis berbeda per lingkungan dan bawaan `debug` mencatat terlalu rinci bila variabel terlewat.
- D-472 — setiap server di belakang perantara wajib mengatur alamat asli pengunjung dari perantara tepercaya, nginx repo belum memuatnya, rincian server dev sementara tidak dicatat; alasan: pembatasan per IP perlu IP klien yang benar.
- D-433 — judul tab dan nama klinik di UI mengikuti `APP_NAME`; cadangan nama "Laravel" ganda dihapus lewat pekerjaan terpisah; alasan: satu sumber nama klinik.
- D-251 — `APP_NAME` menjadi sumber tunggal nama aplikasi; alasan: nama tampilan tidak boleh tersebar di banyak tempat.
- D-278 — batas percobaan login dipusatkan di `config/clinic.php` dan beberapa ketidakteraturan kecil diselaraskan tanpa mengubah perilaku; alasan: satu tempat untuk batas bisnis tetap.
- D-469 — UTC ditetapkan langsung di `config/app.php`, `APP_TIMEZONE` tidak dipakai, dan tiga sumber zona waktu dibedakan; alasan: memisahkan waktu tugas terjadwal dari jam sesi yang dilihat pasien.
- D-497 — zona cabang hanya WIB, WITA, atau WIT dan hanya boleh diganti bila cabang belum punya sesi mendatang; alasan: zona yang berubah menggeser jam sesi yang sudah terbit (aturan milik domain 02/03).
- D-508 — tidak ada migrasi data lama; development, testing, dan staging diisi ulang dari migrasi dan seeder yang mematuhi aturan baru; alasan: masih tahap pengembangan tanpa data produksi.

**Seeder dan akun**
- D-88 — seeder demo menyediakan akun dokter, asisten, pasien, dan peran lain yang fiktif, dengan penjaga lingkungan; alasan: data uji tidak boleh mencapai production.
- D-414 — seeder demo boleh di local, testing, dan staging, tidak di production; alasan: staging perlu data untuk uji manual.
- D-471 — seeder jadwal uji berjalan di local, testing, dan staging, production tanpa query dan satu peringatan; alasan: kode dan test sudah mengikuti aturan ini.
- D-429 — akun Superadmin pertama dibuat dengan `app:create-superadmin` saat instalasi; seeder hanya peran dan akun demo; alasan: inisialisasi tidak boleh bergantung pada akun Admin atau seeder.
- D-53 — seeder inti memakai `firstOrCreate` agar seed ulang mempertahankan pengaturan admin; alasan: seed ulang tidak boleh menimpa pengaturan.
- D-28 — seeder demo menyediakan data fiktif hanya di lingkungan yang diizinkan; alasan: data fiktif tidak boleh bercampur dengan data nyata.
- D-413 — sandi awal bersama untuk akun buatan petugas dan akun demo staging adalah risiko yang diterima user; alasan: pilihan user.

**Variabel dan konfigurasi**
- DL-06 — satu `.env` di akar dipakai Docker Compose dan Laravel; alasan: kredensial tidak ditulis dua kali.
- D-30, D-35 — contoh env mempertahankan komentar penyalinan dan nama `DB_*` tanpa rahasia; alasan: pengguna baru tahu cara menyiapkan berkas.
- D-40 — berkas aturan proyek tetap dilacak Git, sementara `.env`, penyimpanan service, dan `node_modules` service diabaikan; alasan: aturan bagian repo, rahasia tidak.
- D-53 — `CLINIC_PILOT_BRANCH_NAME` membaca env lewat `config/clinic.php`; alasan: nama cabang awal seeder dapat diatur per lingkungan.
- D-470 — paket tak terpakai, pin Rollup, Chisel, command `inspire`, komentar PHPStan, `.gitattributes`, dan identitas manifest dicatat sebagai pekerjaan kode terpisah; variabel `BCRYPT_ROUNDS` dan `BROADCAST_CONNECTION` dicatat dengan lingkungan dan status wajib; alasan: kondisi nyata terbukti sebelum diubah.
- D-447 — collation yang dibutuhkan untuk keunikan nama kondisi gigi dicatat dan database tiap lingkungan diperiksa; alasan: keunikan bergantung pada collation, bukan kode.
- D-184 (h) — batas `php.ini` unggahan menjadi catatan deployment; alasan: bawaan PHP lebih kecil dari lampiran 10 MB.
- D-195 (f), D-198 (c) — service WhatsApp memakai contoh konfigurasi `PORT` dan `WHATSAPP_SERVICE_SECRET` dan klien memuat nama variabel URL dan secret dengan timeout konstanta; alasan: rahasia diisi per lingkungan, bukan di kode.
- D-461 — bind service WhatsApp bawaan `127.0.0.1` diatur `HOST`, staging `0.0.0.0` di jaringan container tanpa publikasi port, HMAC tetap; alasan: container `app` harus bisa memanggil service tanpa membukanya ke laptop.
- D-207, DL-58 — `app:whatsapp-setup` membuat kunci bersama di dua berkas tanpa menampilkan nilainya, service dinyalakan manual; alasan: pengisian manual di dua berkas rawan berbeda.
- D-483 — service WhatsApp punya antrean dan database sendiri di MySQL yang sama, satu per lingkungan; paket penyambung MySQL baru disetujui; alasan: idempotensi dan antrean tahan restart.
- D-481, D-484 — nomor utama dan nomor per cabang, sesi disimpan lokal tanpa cadangan, tanpa panduan darurat bila nomor diblokir; alasan: keputusan user (risiko diterima).
- D-196 (f) — skrip install tidak dijalankan lewat `.npmrc` akar `ignore-scripts=true`; alasan: tidak ada skrip install yang dibutuhkan saat runtime.

**Test dan CI**
- DL-08 — test memakai MySQL khusus testing, bukan SQLite; alasan: perilaku `FOR UPDATE` harus sama dengan produksi.
- DL-55 — `phpunit.xml` mengunci `DB_CONNECTION` dan `DB_DATABASE` lewat `<server>`; alasan: variabel shell mengalahkan `<env>` dan test bisa mengenai database development.
- D-101, D-110 — memori test 1G di `phpunit.xml`; test paralel memakai database `…_test_N` dengan hak pola `…_test_%` dan Concurrency serial; alasan: test paralel butuh database terpisah, Concurrency butuh nama database persis.
- D-398 (1) — test konfigurasi mengubah dan memulihkan `$_ENV`, `$_SERVER`, dan `putenv`; alasan: repository dotenv immutable mengabaikan perubahan bila variabel sudah ada di environment proses.
- DL-56 — scheduler didaftarkan ke `php artisan dev` lewat `DevCommands`; alasan: tugas terjadwal ikut jalan di development.
- D-43 — tangkapan layar dan trace Pest Browser diabaikan Git; alasan: hasil mesin, bukan kode.
- D-397 — GitHub Actions menjalankan pemeriksaan penuh dan pengiriman staging lewat PR; alasan: workflow bawaan kit tidak cukup untuk kebutuhan MySQL dan Browser.
- D-398 — langkah catat huruf di runner bersifat diagnostik; alasan: tinggi kartu test Browser bergantung huruf cadangan runner.
- D-400 — CI mengunggah tangkapan layar test Browser yang gagal dan laporan waktu junit; alasan: timeout Browser butuh bukti kondisi halaman, dan waktu per test dibutuhkan untuk membagi suite.
- D-401 — suite penuh hanya di GitHub Actions, tidak di Mac; alasan: Mac terlalu panas oleh test Browser.
- D-403 — CI dipecah menjadi `cek`, `php`, tiga shard `browser`, dan `ci`; alasan: mempercepat bagian Browser yang paling berat.
- D-34 (4) — cara instal k6 dicatat di dokumen lingkungan setelah izin user; alasan: k6 belum terpasang.

**Produksi**
- D-473 (12.5) — bagian "Produksi (sebelum data nyata)" dibuat di dokumen ini dan daftar periksa keamanan menautkannya; alasan: syarat produksi tersebar di dokumen keamanan.
- D-477 — lampiran pasien tetap di disk privat server dan cadangan wajib diatur saat produksi; alasan: keputusan user, bukan penyimpanan awan.
- D-465 — teks persetujuan versi 1 aktif di semua lingkungan dengan tempat kosong, penggantian menjadi syarat sebelum data nyata; alasan: teks dengan tempat kosong tidak layak sebagai persetujuan resmi.
- D-418 — retensi catatan aktivitas nonmedis 365 hari dikonfirmasi dan kebijakan penghapusan data nyata (OQ-10) wajib diputuskan sebelum data nyata; alasan: penghapusan data nyata belum punya kebijakan.
- D-474 — satu pemilik per topik dan bila dokumen bertentangan tidak ada urutan menang otomatis; alasan: mencegah dua sumber yang tidak sinkron.

## Hal terbuka

Tidak ada OQ lama yang dimiliki dokumen ini selain yang dirujuk di sini; daftar lengkap di [09-open-items.md](09-open-items.md) §OQ.

- OQ-14 (hosting dan akses publik belum dipilih), OQ-10 (kebijakan penghapusan data nyata), OQ-18 (telaah hukum teks persetujuan): ditautkan dari §Produksi.
- OQ baru: prosedur cadangan produksi (lampiran pasien dan database MySQL: cakupan, frekuensi, tempat penyimpanan, uji pulih).
- OQ baru: cara mengganti teks persetujuan versi 1 sebelum data nyata (nonaktif atau khusus server uji, atau isi data klinik).
- `[VERIFIKASI]` (daftar dikumpulkan di laporan): versi alat di mesin pengembang, collation aktual tiap lingkungan, level log efektif, `.npmrc` akar untuk perintah di `whatsapp-service/`, pembaca `BCRYPT_ROUNDS` dan `BROADCAST_CONNECTION`, nama database dan variabel service WhatsApp, hasil uji koneksi nyata pada commit ini, isi `.env.staging.example`.
- Pekerjaan kode terpisah yang terkait dokumen ini (bukan hal terbuka; dicatat di [09-open-items.md](09-open-items.md)): copot paket tak terpakai dan pin Rollup bila tidak dibutuhkan; copot `laravel/chisel` dan selaraskan lockfile; hapus command `inspire`; betulkan komentar PHPStan di workflow; hapus entri `.gitattributes` usang; tetapkan identitas proyek di `composer.json` dan `package-lock.json` serta tinjau langkah SQLite di `post-create-project-cmd` (`composer.json:94–98`) (lockfile npm masih bernama `feature-m12a`, `package-lock.json:2`); `SESSION_SECURE_COOKIE` di contoh env dan prosedur deploy; header keamanan di lapisan deploy; pengaturan alamat asli pengunjung di nginx dan Laravel; database dan variabel service WhatsApp; hapus nama "Laravel" ganda di `resources/views/app.blade.php`; isi ulang database setelah aturan jadwal dan pendaftaran baru diterapkan.
