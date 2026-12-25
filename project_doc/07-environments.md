# 07 — Lingkungan (Lokal, Docker staging, CI GitHub, .env, Produksi)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana aplikasi disiapkan dan dijalankan di tiap lingkungan, variabel `.env` apa yang ada (nama saja), dan apa yang wajib beres sebelum data nyata |
| Sumber kebenaran | `docker-compose.yml`, `docker-compose.staging.yml`, `docker/staging/`, `docker/mysql/init/`, `docker/mysql/whatsapp-database.sh`, `whatsapp-service/Dockerfile`, `.github/workflows/tests.yml`, `.env.example`, `whatsapp-service/.env.example`, `config/`, `phpunit.xml`, `composer.json`, `package.json`, `.npmrc`, `routes/console.php`, `app/Providers/AppServiceProvider.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | Berkas tambahan: [07-environments-docker-staging.md](07-environments-docker-staging.md), [07-environments-ci.md](07-environments-ci.md), [07-environments-env.md](07-environments-env.md), [07-environments-whatsapp.md](07-environments-whatsapp.md); [02-architecture.md](02-architecture.md) §Stack, §Queue, §Scheduler; [03-data-model.md](03-data-model.md) §Aturan DB umum; [04-security-privacy.md](04-security-privacy.md) §Secret, §Checklist; [05-code-style.md](05-code-style.md) §5 Node (whatsapp-service), §6 Larangan; [06-testing.md](06-testing.md) §CI, §Cara menjalankan; [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda; [09-open-items.md](09-open-items.md) §OQ; [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) |

Aturan penulisan: nilai `.env` (kata sandi, kunci, alamat) tidak pernah ditulis di dokumen ini; hanya nama variabel. Tanda `[VERIFIKASI]` berarti belum dicek untuk dokumen ini, dengan alasannya. Keputusan beserta alasan ada di bagian terakhir; di bagian lain hanya aturan dan keadaan kode.

## Ringkasan lingkungan

| Lingkungan | `APP_ENV` | Database | Cara jalan | Seeder demo | Level log |
|---|---|---|---|---|---|
| Lokal (development) | `local` | development, di container `toothfairy-mysql` (`docker-compose.yml:6`, `127.0.0.1:3306`) | `composer run dev` + service WhatsApp manual | berjalan | debug |
| Testing (lokal dan CI) | `testing` (`phpunit.xml:28`) | `toothfairy_poli_gigi_testing` (`phpunit.xml:35`), MySQL | test ([06-testing.md](06-testing.md) §Cara menjalankan) | dipakai oleh test | tidak diatur |
| Docker staging | `staging` | container `mysql` grup `toothfairy_staging`, host `127.0.0.1:3307` (`docker-compose.staging.yml:33`) | `docker compose -f docker-compose.staging.yml up -d --build` | berjalan | info |
| CI GitHub | `testing` (dari `phpunit.xml`) | `toothfairy_poli_gigi_testing` di service `mysql:8.4` per job; job `cek` memakai `toothfairy_whatsapp_testing` untuk test service WhatsApp | `.github/workflows/tests.yml` | dipakai oleh test | tidak diatur |
| Produksi | `production` | belum ditentukan (hosting belum dipilih; [OQ-14](09-open-items.md#oq-14)) | belum ada | tidak pernah | info |

Level log per lingkungan ada di [07-environments-env.md](07-environments-env.md) §Log (baris `LOG_LEVEL`) dan cara cek di §Lokal ("Cek level log"). Aturan penjaga perilaku per `APP_ENV`: `AppServiceProvider.php:103–110` (lihat [07-environments-docker-staging.md](07-environments-docker-staging.md) "Beda staging dan production").

## Lokal

### Batas lingkungan pilot

- Pilot: satu klinik (poli gigi) dengan lebih dari satu dokter bila tersedia; struktur data mendukung banyak cabang dan dokter. Pengembangan awal berjalan di lingkungan lokal dengan MySQL; klien adalah browser desktop dan ponsel dengan tampilan responsif. Lingkup produk: [01-product.md](01-product.md) §Ruang lingkup/non-goal.
- Akses publik menyusul setelah persyaratan keamanan dipenuhi. Hosting belum dipilih dan belum menjadi lingkungan aktif: [OQ-14](09-open-items.md#oq-14) ([09-open-items.md](09-open-items.md) §OQ), syarat sebelum data nyata di §Produksi (sebelum data nyata).
- Alamat `http://localhost` hanya untuk pengembangan lokal dan akses lokal ke staging. Sebelum situs dapat diakses pengguna nyata, HTTPS (TLS 1.2 atau lebih baru) dan kontrol keamanan lain wajib diberlakukan: [04-security-privacy.md](04-security-privacy.md) §Checklist. Informasi pasien nyata tidak dipakai di setup yang belum terlindungi.
- Data sensitif mengikuti kebijakan dan hukum Indonesia yang berlaku (UU PDP, regulasi rekam medis): [04-security-privacy.md](04-security-privacy.md) §Privasi.

### Artefak pengembangan yang harus tersedia (PRD §15.4)

Daftar syarat keluaran pengembangan dan keadaannya:

| Syarat | Keadaan | Rujukan |
|---|---|---|
| Kode Laravel/React dan service Node (Baileys) dengan batas service jelas | ada: service di `whatsapp-service/`, satu repo | [02-architecture.md](02-architecture.md) §Struktur folder |
| README setup lokal (queue worker, scheduler, storage, troubleshooting Baileys) | langkah setup lokal ditulis di bagian ini; `[VERIFIKASI]` isi `README.md` akar tidak dibaca untuk dokumen ini | §Lokal |
| `.env.example` tanpa secret dan cara provisioning Superadmin | ada; Superadmin lewat `php artisan app:create-superadmin` | [07-environments-env.md](07-environments-env.md); "Seeder per lingkungan" |
| Migrasi, seeder, policy test, dokumentasi ERD | migrasi dan seeder ada di `database/`; ERD di dokumen data | [03-data-model.md](03-data-model.md) §ERD ringkas lintas domain |
| Spesifikasi API polling dan kontrak internal WhatsApp dengan keadaan galat | ditulis di dokumen arsitektur dan domain 12 | [02-architecture.md](02-architecture.md) §Polling; [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §1 Route |
| Test suites (unit, integrasi, fitur, e2e untuk alur kritis) | ada; strategi dan cara menjalankan di dokumen testing | [06-testing.md](06-testing.md) §Strategi |
| Panduan pengguna per peran (termasuk reset manual dan SOP sambung ulang WhatsApp), laporan QA, bukti UAT, catatan keamanan, incident response | belum ada; lokasi berkas diputuskan saat pekerjaannya dimulai | [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda |

### Prasyarat & versi alat lokal

| Alat | Syarat/versi | Sumber |
|---|---|---|
| macOS | mesin pengembang; Windows/Linux tidak tercatat | `[VERIFIKASI]` tidak dicek ulang |
| PHP | syarat `^8.3`; CI dan image staging memakai 8.5 | `composer.json:12`, `tests.yml:65`, `docker/staging/app.Dockerfile:11` |
| Ekstensi PHP | `pdo_mysql`, `intl`, `zip`, `gd`, `bcmath`, `exif`, `pcntl`, `sockets` | `tests.yml:67`, `app.Dockerfile:15` |
| Composer | 2 | `tests.yml:68` |
| Node.js | 24 | `tests.yml:75`, `whatsapp-service/package.json:20` (`engines.node >=24`) |
| npm | pengelola paket JS; kunci = `package-lock.json` (`npm ci` di CI dan Docker) | `tests.yml:85`, `app.Dockerfile:38` |
| Docker + Compose v2 | menjalankan MySQL lokal dan grup staging | `docker-compose.yml:1`, `docker-compose.staging.yml:4` |
| MySQL | 8.4 (image `mysql:8.4`), `utf8mb4_unicode_ci` | `docker-compose.yml:5,9–10` |
| Playwright + Chromium | diunduh per mesin ke cache Playwright (bukan ke repo); wajib untuk test Browser | `package.json:63`, `tests.yml:377–380` |
| k6 (uji beban) | belum dipasang; dipasang setelah izin user; cara instal resmi `[VERIFIKASI]` | uji beban resmi ditunda: [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda |

Versi yang tercatat di mesin pengembang terakhir: PHP 8.5.2, Composer 2.8.11, Laravel Installer 5.23.2, Node 24.19.0, npm 11.17.0, Docker 28.0.4 / Compose v2.34. `[VERIFIKASI]` angka ini belum diperiksa ulang pada mesin pengembang. Batas `composer.json` (`^8.3`) lebih longgar dari versi yang dipakai CI (8.5); versi mesin lokal tidak dikunci oleh repo.

`pnpm-workspace.yaml` ada di akar repo, tetapi tidak dipakai workflow maupun Dockerfile. `[VERIFIKASI]` tujuan berkas itu tidak tertulis.

### Aturan instalasi paket

- `.npmrc` di akar repo berisi satu baris `ignore-scripts=true` (`.npmrc:1`): skrip install paket npm tidak dijalankan. Akibatnya `npm ci` tidak mengunduh browser; Chromium dipasang sendiri dengan `npx playwright install` (CI: `npx playwright install --with-deps chromium`, `tests.yml:379–380`).
- `whatsapp-service/.npmrc` tidak ada. Paket service dipasang dengan `--ignore-scripts` eksplisit: `npm --prefix whatsapp-service ci --ignore-scripts` (`tests.yml:92`) dan `npm ci --omit=dev --ignore-scripts` (`whatsapp-service/Dockerfile:9`). `[VERIFIKASI]` apakah npm membaca `.npmrc` akar untuk perintah yang dijalankan di dalam `whatsapp-service/`: komentar `tests.yml:89–90` menyatakan tidak, komentar `whatsapp-service/Dockerfile:7` menyebut sama dengan development; belum diuji.
- Larangan menambah paket tanpa persetujuan dan memaksa instalasi: [05-code-style.md](05-code-style.md) §6 Larangan.
- Paket Composer dipasang dengan `composer install`; memaksa instalasi (`--ignore-platform-reqs`) dilarang.

### Inventaris paket langsung

Sumber: `composer.json:11–37`, `package.json:14–74`, `whatsapp-service/package.json:10–18`. Tabel ini hanya mencatat nama dan fungsi; ringkasan stack ada di [02-architecture.md](02-architecture.md) §Stack. Pemakai paket dicari di `app/`, `tests/`, `config/`, `routes/`, `database/`, `resources/`, dan `bootstrap/` serta berkas konfigurasi akar; paket yang hanya muncul di manifest ditulis demikian. Pencopotan tetap pekerjaan terpisah (§Hal terbuka).

| Kelompok | Paket | Fungsi |
|---|---|---|
| Composer, aplikasi | `laravel/framework`, `laravel/fortify`, `inertiajs/inertia-laravel`, `laravel/wayfinder`, `laravel/tinker` | kerangka, autentikasi, jembatan halaman, route bertipe untuk TypeScript, konsol interaktif |
| Composer, aplikasi | `spatie/laravel-permission`, `spatie/laravel-activitylog`, `spatie/laravel-medialibrary` | role dan izin, audit log, lampiran medis |
| Composer, aplikasi | `maatwebsite/excel`, `barryvdh/laravel-dompdf` | ekspor XLSX/CSV, ekspor PDF |
| Composer, aplikasi | `laravel/chisel` | tercantum di manifest; skrip pemasangan kit yang memakainya sudah tidak ada. Ditandai untuk dicopot (pekerjaan terpisah) |
| Composer, dev | `pestphp/pest`, `pestphp/pest-plugin-laravel`, `pestphp/pest-plugin-browser` | test; plugin Browser butuh ekstensi `sockets` |
| Composer, dev | `larastan/larastan`, `laravel/pint`, `fakerphp/faker`, `laravel/pail`, `nunomaduro/collision` | analisis statis, gaya PHP, data palsu (juga dipakai seeder demo di staging), log langsung, tampilan galat test |
| Composer, dev | `mockery/mockery` | dipakai test untuk mock objek dan fasad (`tests/Feature/Console/WhatsappSetupCommandTest.php:199–203`, `tests/Feature/Auth/RegistrationTest.php:12`, `tests/Feature/Appointments/CancelUndecidedAppointmentsTest.php:21`, `tests/Feature/Schedules/GenerateSessionsCommandTest.php:8`) |
| Composer, dev | `laravel/sail`, `laravel/pao` | tidak ada pemakai di kode repo selain manifest (`composer.json:29,31`) |
| npm, aplikasi | `react`, `react-dom`, `typescript`, `@inertiajs/react`, `@inertiajs/vite` | antarmuka, tipe, klien Inertia |
| npm, aplikasi | `vite` (dialihkan ke `@voidzero-dev/vite-plus-core`), `laravel-vite-plugin`, `@vitejs/plugin-react`, `@tailwindcss/vite`, `tailwindcss`, `tw-animate-css` | build dan CSS |
| npm, aplikasi | paket `@radix-ui/react-*` (avatar, checkbox, dialog, dropdown-menu, label, popover, select, separator, slot, tabs, toggle, toggle-group, tooltip), `class-variance-authority`, `clsx`, `tailwind-merge`, `lucide-react`, `sonner` | komponen kit di `resources/js/components/ui/*`, ikon, toast |
| npm, aplikasi | `@tanstack/react-table`, `react-day-picker`, `lottie-react`, `@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities`, `@fontsource-variable/plus-jakarta-sans`, `concurrently` | Data Table, pemilih tanggal, animasi keadaan kosong, drag-and-drop kalender, huruf aplikasi; `concurrently` tidak ada pemakai di kode repo selain manifest (`package.json:42`) |
| npm, aplikasi | `cmdk` 1.1.1 (lisensi MIT) | daftar yang dicari lalu dipilih, termasuk dengan keyboard, untuk kotak pilihan banyak (`components/ui/command.tsx`); dipasang atas izin user 23 Des 2026 |
| npm, dev | `vite-plus`, `@laravel/vite-plugin-wayfinder`, `@rolldown/plugin-babel`, `babel-plugin-react-compiler`, `@testing-library/react`, `jsdom`, `playwright`, `@types/node` | build/lint/test (`vp`), generator route, React Compiler, test komponen, Playwright |
| npm, `optionalDependencies` | `@rollup/rollup-linux-x64-gnu` dan `@rollup/rollup-win32-x64-msvc` dikunci tepat 4.9.5; `@tailwindcss/oxide-*`, `lightningcss-*` (linux-x64-gnu, win32-x64-msvc); `@laravel/multiplex` | biner per platform. Alasan kunci versi Rollup 4.9.5 tidak tertulis di kode maupun dokumen `[VERIFIKASI]`; usulan pencopotan pin menunggu bukti kebutuhan lintas platform (pekerjaan terpisah). `@laravel/multiplex` tidak ada pemakai di kode repo selain manifest (`package.json:67`); fungsinya `[VERIFIKASI]` |
| `whatsapp-service` | `@whiskeysockets/baileys` 7.0.1 (tepat), `qrcode` 1.5.4 (tepat); dev `typescript` 5.9.3, `@types/node` 24.19.2 | sambungan WhatsApp, gambar QR, tipe |
| `whatsapp-service` | `mysql2` 3.26.6 (tepat), hanya di `whatsapp-service/` | penyambung MySQL untuk database dan antrean service ([domains/12-whatsapp-service/data.md](domains/12-whatsapp-service/data.md)) |

Pencopotan paket yang tidak terpakai, identitas proyek di manifest, dan perapian lain ada di §Hal terbuka (pekerjaan kode terpisah).

### Menyiapkan lokal

Urutan menyiapkan mesin baru:
1. `docker compose up -d`, lalu `docker compose ps` sampai `toothfairy-mysql` berstatus `healthy`. Kontainer hanya MySQL; port diikat ke `127.0.0.1:3306` (`docker-compose.yml:16–17`).
2. Salin `.env.example` ke `.env`, isi `DB_PASSWORD` dan `DB_ROOT_PASSWORD`, lalu `php artisan key:generate`. Satu berkas `.env` di akar dipakai bersama Docker Compose (interpolasi `${DB_*}`, `docker-compose.yml:12–15`) dan Laravel. Komentar baris pertama contoh dipertahankan: "Salin ke .env lalu isi password. Jangan commit .env."
3. Pasang paket dan migrasi. Skrip `composer setup` (`composer.json:51–58`) merangkum: `composer install`, salin `.env` bila belum ada, `key:generate`, `migrate --force`, `npm install`, `npm run build`. CI tidak memakainya.
4. Seeder (lihat "Seeder per lingkungan" di bawah), lalu `composer run dev`.
5. Service WhatsApp, bila dibutuhkan (lihat "WhatsApp di lokal" di bawah).

Berkas yang diabaikan Git (`.gitignore`): `.env`, `.env.backup`, `.env.production`, `.env.staging`, `whatsapp-service/storage/`, `whatsapp-service/node_modules/`, `tests/Browser/Screenshots`, `tests/Browser/Traces`, serta berkas Wayfinder hasil mesin (`/resources/js/actions`, `/resources/js/routes`, `/resources/js/wayfinder`). `AGENTS.md` dan `CLAUDE.md` bagian repo (tidak diabaikan). Berkas Wayfinder dibuat oleh build (`npm run build`; plugin Vite memanggil `php artisan`) dan tidak diedit atau di-commit.

### Proses lokal

| Proses | Perintah | Catatan |
|---|---|---|
| Server, queue, log, Vite, scheduler | `composer run dev` (menjalankan `php artisan dev`, `composer.json:59–62`) | `php artisan dev:list` menampilkan lima proses: `scheduler`, `server`, `queue`, `logs`, `vite` |
| Queue | di `composer run dev`: `php artisan queue:listen --queue=default --tries=1 --timeout=0` (`AppServiceProvider.php:66`). Manual: `php artisan queue:work --queue=default` | OTP masuk ke antrean service WhatsApp |
| Scheduler | di `composer run dev`: `php artisan schedule:work` (`AppServiceProvider.php:64`) | daftar tugas dan jamnya ada di `routes/console.php:14–22`; penjelasan di [02-architecture.md](02-architecture.md) §Scheduler |
| Log langsung | proses `logs` (Pail) | hanya bila ekstensi `pcntl` dan Pail tersedia |
| WhatsApp | `npm --prefix whatsapp-service run start` | dinyalakan manual di terminal kedua; tidak ikut `composer run dev` |
| MySQL | `docker compose up -d` | lihat "Database lokal" |

Tugas terjadwal di `routes/console.php`: generator sesi harian `01:00` (zona aplikasi UTC), pembatalan pendaftaran yang belum diputuskan tiap menit, penanda terlambat tiap menit (`routes/console.php:16`; rumus batasnya milik [domains/05-queue/spec.md](domains/05-queue/spec.md)), `activitylog:clean --force` harian `03:00` menurut zona klinik (`config/clinic.php:12`), dan `app:clean-whatsapp-delivery-attempts` harian `03:00` menurut zona klinik yang sama (`routes/console.php:19–20`; pembersihan catatan pengiriman WhatsApp menurut masa simpannya, [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §6.A). `app:check-whatsapp-connections` berjalan tiap menit (`routes/console.php:22`, [12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §6). Command contoh `inspire` (`routes/console.php:10–12`) masih terdaftar.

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
| Inti (`DatabaseSeeder`: `RoleAndPermissionSeeder`, `ClinicSeeder`, `ToothConditionSeeder`, `TreatmentSeeder`, `ConsentTextSeeder`, `BranchSessionQuotaSeeder`; `DatabaseSeeder.php:14–21`) | berjalan | berjalan | berjalan | berjalan |
| `DemoDataSeeder` (akun dan pasien fiktif; dipanggil `DatabaseSeeder.php:23–25`) | berjalan | berjalan | berjalan | tidak berjalan; langsung kembali tanpa query dan tanpa keluaran (`DemoDataSeeder.php:37–38`) |
| `NearNowScheduleSeeder` (jadwal dan sesi uji dekat jam sekarang; manual, tidak dipanggil `DatabaseSeeder`) | berjalan | berjalan | berjalan | tanpa query; satu peringatan lalu kembali (`NearNowScheduleSeeder.php:41–44`) |

- `NearNowScheduleSeeder` dijalankan manual: `php artisan db:seed --class=NearNowScheduleSeeder`. Isi seeder dan tabel yang dibuatnya: [domains/03-schedule-sessions/data.md](domains/03-schedule-sessions/data.md) §5 Seeder/factory terkait; akun demo: [domains/02-access-organization/data.md](domains/02-access-organization/data.md) §5 dan [domains/01-auth-account/data.md](domains/01-auth-account/data.md) §5.
- `DemoDataSeeder` membuat akun demo semua peran (`DemoDataSeeder.php:23–29`) dan mensyaratkan `RoleAndPermissionSeeder` sudah berjalan. Sandi awal akun demo dan akun buatan petugas dipakai bersama (risiko diterima; lihat [04-security-privacy.md](04-security-privacy.md)).
- Seeder inti dapat dijalankan ulang: `ClinicSeeder`, `ConsentTextSeeder`, `BranchSessionQuotaSeeder`, dan `ToothConditionSeeder` memakai `firstOrCreate`, sehingga pengaturan yang sudah diubah admin dipertahankan. `TreatmentSeeder` hanya menambah kode tindakan bawaan yang belum ada dan memasukkan yang namanya bentrok dalam keadaan nonaktif ([spec-bank-tindakan.md §7](domains/06-clinical-records/spec-bank-tindakan.md#7-data-bawaan)). `RoleAndPermissionSeeder` memakai `findOrCreate` dan `givePermissionTo` (`RoleAndPermissionSeeder.php:17,43,51`), sehingga aman dijalankan ulang.
- Di Docker staging, menyalakan container hanya menjalankan migrasi, bukan seeder (`docker/staging/entrypoint.sh`). Pada database yang sudah berisi, tindakan bawaan dimasukkan sekali dengan `php artisan db:seed --class=TreatmentSeeder --force`; aman diulang.
- Seeder inti berjalan juga di produksi, termasuk teks persetujuan versi 1 yang aktif dengan tempat kosong (lihat §Produksi).
- Superadmin pertama dibuat dengan perintah interaktif `php artisan app:create-superadmin` (`CreateSuperadminCommand.php:18`) saat instalasi di lingkungan mana pun; seeder inti hanya membuat peran. Akun Superadmin demo hanya dari `DemoDataSeeder`. Nama cabang awal diatur `CLINIC_PILOT_BRANCH_NAME` (`config/clinic.php:10`, dipakai `ClinicSeeder.php:14`). Aturan Superadmin utama: [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) §4.
- Aturan lingkungan dengan data: tanpa data pasien nyata di lokal, testing, dan staging; data demo fiktif. Migrasi bersih harus dapat diulang. Data nyata hanya dipindah dengan kontrol (lihat §Produksi).
- **Isi ulang database (aturan disetujui).** Tidak ada migrasi data lama. Setelah perbaikan aturan jadwal dan pendaftaran, database development, testing, dan staging diisi ulang dari migrasi dan seeder, dan semua seeder (termasuk `NearNowScheduleSeeder`) wajib mematuhi aturan baru: sesi dokter tidak bentrok, satu pasien tidak punya pendaftaran aktif yang beririsan, dan sesi berada di dalam jam buka cabang. Bentrok tugas asisten lintas cabang hanya peringatan, tidak ditolak ([domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md)). Dibuktikan dengan test. **Keadaan kode sekarang:** aturan-aturan itu sudah ada di kode (bentrok sesi dokter, pendaftaran pasien beririsan, sesi di dalam jam buka), tetapi seeder belum disesuaikan dan database belum diisi ulang (PK-57); pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md). Aturan rinci: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) dan [domains/04-booking/spec.md](domains/04-booking/spec.md). Perintah isi ulang development `php artisan migrate:fresh --seed` `[VERIFIKASI]` belum dijalankan; perintah penghapus basis data hanya diblokir di produksi (`AppServiceProvider.php:105–107`).

### Cek collation database

Keunikan label kondisi gigi tanpa membedakan huruf besar/kecil bergantung pada collation kolom `tooth_conditions.label`: validasi aplikasi memakai `Rule::unique` (`StoreToothConditionRequest.php:20`, `UpdateToothConditionRequest.php:24`), kolom tidak mendeklarasikan collation, dan tidak ada indeks unik di database (`create_tooth_conditions_table.php:13–14`). Collation yang dibutuhkan: tidak peka huruf besar/kecil, mis. `utf8mb4_unicode_ci`. Rincian aturan: [domains/07-odontogram/data.md](domains/07-odontogram/data.md) §2.4.

Keunikan nama tindakan (`treatments.name`) juga bergantung pada collation: kolom tidak mendeklarasikan collation sendiri (`create_treatments_table.php:16`) dan mengikuti collation tabel, yang diisi dari `DB_COLLATION` koneksi (bawaan `utf8mb4_unicode_ci`); indeks unik `(active_scope, name)` dan pencarian bentrok memakainya. Tabel pemeriksaan di bawah berlaku juga untuk kolom ini. Rincian aturan: [domains/06-clinical-records/data.md](domains/06-clinical-records/data.md#6-bank-tindakan).

| Lingkungan | Sumber collation | Pemeriksaan |
|---|---|---|
| Lokal | server `--collation-server=utf8mb4_unicode_ci` (`docker-compose.yml:10`); kolom dari `config/database.php:57,77` (`DB_COLLATION`, bawaan `utf8mb4_unicode_ci`) | `[VERIFIKASI]` collation aktual belum dicek |
| Testing lokal | `01-create-testing-database.sql` (database dibuat `utf8mb4_unicode_ci`) | `[VERIFIKASI]` |
| Docker staging | `--collation-server=utf8mb4_unicode_ci` (`docker-compose.staging.yml:31`) | `[VERIFIKASI]` |
| CI | langkah "Samakan collation database uji": `ALTER DATABASE … utf8mb4_unicode_ci` (`tests.yml:220–225`, `:363–368`), karena service container GitHub tidak menerima argumen server | `[VERIFIKASI]` |
| Produksi | belum ada; wajib `utf8mb4` dengan collation tak peka huruf, atau `DB_COLLATION` diatur sama | wajib dicek sebelum data nyata |

Pemeriksaan (baca-saja; kueri ini ditulis untuk dokumen ini dan `[VERIFIKASI]` belum dijalankan):

```sql
SELECT @@character_set_database, @@collation_database;
SELECT TABLE_COLLATION FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('tooth_conditions', 'treatments');
SELECT COLLATION_NAME FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND ((TABLE_NAME = 'tooth_conditions' AND COLUMN_NAME = 'label')
     OR (TABLE_NAME = 'treatments' AND COLUMN_NAME = 'name'));
```

Hasil yang menunjukkan collation peka huruf (akhiran `_cs` atau `_bin`) berarti aturan keunikan nama tidak berlaku di lingkungan itu.

### Cek level log

Level log per lingkungan: lokal `debug`, staging `info`, produksi `info`. Seluruh saluran log membaca `LOG_LEVEL`; bila variabel itu tidak diberikan, saluran memakai `debug` (`config/logging.php:64,71,79,95,107,118,125`), kecuali saluran `slack` yang memakai `critical` (`:89`, tidak dipakai). Karena itu staging dan produksi wajib mengisinya eksplisit. Cara cek: (1) lihat baris `LOG_LEVEL` di berkas `.env` lingkungan itu tanpa menampilkan variabel lain; (2) level efektif dengan `php artisan config:show logging` tanpa menyalin keluarannya ke laporan. Di staging konfigurasi di-cache saat container `app` menyala (`docker/staging/entrypoint.sh:10`), jadi jalankan lewat `docker compose -f docker-compose.staging.yml exec app …` dan nyalakan ulang container setelah mengubah `.env.staging`. `.env.example` memuat `LOG_LEVEL=debug` dan `.env.staging.example` memuat `LOG_LEVEL=info`. Tidak ada contoh konfigurasi produksi di repo.

### WhatsApp di lokal

Service WhatsApp dinyalakan manual dengan `npm --prefix whatsapp-service run start` dan tidak ikut `composer run dev`. Keadaan kode service, perintah kunci bersama `php artisan app:whatsapp-setup`, hasil uji koneksi nyata, langkah pemasangan database service per lingkungan (wajib, tanpa itu service menolak menyala), dan panduan scan QR untuk nomor utama dan nomor cabang ada di [07-environments-whatsapp.md](07-environments-whatsapp.md). Variabel service: [07-environments-env.md](07-environments-env.md) §WhatsApp.

### Test dan pembatasan di Mac

Cara menjalankan test di Mac (hanya test yang berkaitan dengan perubahan, serial atau paling banyak `--processes=2`, suite penuh hanya di GitHub Actions), larangan di Mac, dan cara membaca hasil CI dimiliki [06-testing.md](06-testing.md) §Cara menjalankan dan §CI; perintahnya tidak diulang di sini. Sisi lingkungan: MySQL harus `healthy` ("Menyiapkan lokal" di atas) dan database testing mengikuti "Database lokal" di atas.

Variabel environment mengalahkan `.env`: nilai yang sudah ada di environment proses tidak diganti oleh `.env`. Pola test yang mengubah nilai env: [06-testing-konvensi.md](06-testing-konvensi.md) §Test konfigurasi.

## Docker staging

Satu grup Compose `toothfairy_staging` (`name: toothfairy_staging`, `docker-compose.staging.yml:4`) di laptop, berdampingan dengan development; `docker-compose.yml` dan `toothfairy-mysql` tidak berubah. Mode mirip produksi: `APP_ENV=staging`, `APP_DEBUG=false`, tanpa HTTPS (HTTP hanya untuk akses lokal, NFR-10). Enam container: `mysql` (`127.0.0.1:3307`), `app`, `web` (`127.0.0.1:8080`), `queue`, `scheduler`, `whatsapp`; port lain tidak dibuka ke laptop. Seeder demo berjalan di staging; level log `info`. Container `whatsapp` memakai berkas env sendiri `whatsapp-service/.env.staging` yang harus ada sebelum perintah `docker compose` apa pun dijalankan; langkahnya di [07-environments-whatsapp.md](07-environments-whatsapp.md) §Langkah pemasangan. Memasang versi baru di staging yang sudah ada punya urutan wajib (aplikasi, `queue`, dan `scheduler` lebih dulu, layanan `whatsapp` sesudahnya; bukan `up -d --build` untuk seluruh grup): [07-environments-whatsapp.md](07-environments-whatsapp.md) §Urutan memasang aplikasi dan layanan.

Isi lengkap ada di [07-environments-docker-staging.md](07-environments-docker-staging.md): §Container, §Berkas dan isi image, §Menjalankan dari nol, §Beda staging dan production, §Variabel `.env.staging`.

## CI GitHub

Berkas `.github/workflows/tests.yml` (nama workflow `tests`) menjalankan pemeriksaan penuh (gaya, tipe, test, build) pada `push` ke `main` dan `staging` dan pada `pull_request`. Suite penuh hanya dijalankan di GitHub Actions, tidak di laptop. Empat job: `cek`, `php`, `browser` (tiga shard), dan `ci` (satu nama status tetap yang menunggu ketiganya); tiga job pertama berjalan bersamaan dengan timeout 45 menit, `ci` 5 menit. Alur kerja Git: branch di-push, PR dibuka, CI hijau sebelum merge; CI berjalan pada PR ke `pre-staging` (memeriksa hasil gabungan) dan pada PR `pre-staging` ke `staging`, sedangkan push langsung ke `pre-staging` tidak menjalankannya; aturannya di [05-code-style.md](05-code-style.md#75-branch-dan-alur-menuju-staging).

Isi lengkap ada di [07-environments-ci.md](07-environments-ci.md): §Konfigurasi umum, §Job (timeout, urutan menunggu, cache per job), §Urutan langkah dan alasannya, §Artefak, §Keadaan yang diketahui. Sisi test: [06-testing.md](06-testing.md) §CI.

## .env

`.env` tidak pernah di-commit; `.env.example` dan `whatsapp-service/.env.example` adalah contoh tanpa rahasia. Nilai variabel tidak pernah ditulis di dokumen ini, hanya nama. `APP_KEY`, kata sandi database, dan `WHATSAPP_SERVICE_SECRET` dibuat acak per lingkungan. Aturan secret: [04-security-privacy.md](04-security-privacy.md) §Secret.

Tabel variabel (kolom Nama, Dipakai di, Lingkungan, Wajib) ada di [07-environments-env.md](07-environments-env.md): §Aplikasi (termasuk dampak `APP_NAME` pada judul tab dan nama klinik di layar, dan zona waktu UTC tanpa `APP_TIMEZONE`), §WhatsApp, §Log (level log per lingkungan), §Database, §Sesi, antrean, cache, disk, variabel yang tidak dipakai, dan variabel khusus CI dan Docker.

Nama bawaan untuk pengirim email dan pengguna Slack mengikuti `APP_NAME` bila `MAIL_FROM_NAME` atau `LOG_SLACK_USERNAME` tidak diisi. Tanpa ketiganya, cadangan konfigurasinya adalah nama bawaan aplikasi. `tests/Unit/AppNameConfigTest.php` menjaga kesamaan nilai tersebut.

## Produksi (sebelum data nyata)

Belum ada lingkungan produksi; hosting belum dipilih ([OQ-14](09-open-items.md#oq-14): [09-open-items.md](09-open-items.md) §OQ). Semua butir di bawah wajib beres sebelum data pasien nyata dimasukkan. Daftar periksa keamanan di [04-security-privacy.md](04-security-privacy.md) §Checklist menautkan bagian ini.

### Transport dan konfigurasi dasar

- HTTPS dengan TLS 1.2 atau lebih baru; `APP_ENV` production; `APP_DEBUG` mati; HSTS dipasang sebelum pengguna nyata.
- Saat deploy produksi HTTPS, isi `SESSION_SECURE_COOKIE=true` dan periksa atribut `Secure` pada cookie sesi di header `Set-Cookie` respons HTTPS. Kedua contoh konfigurasi memakai `false` untuk HTTP di laptop. Isi `true` juga bila staging memakai HTTPS.
- Periksa [header keamanan global](04-security-privacy.md#header-keamanan-global) pada respons akhir HTTPS produksi. Middleware `SetSecurityHeaders` memasangnya di Laravel. Pastikan hosting atau perantara tidak menghapus atau menggandakannya.
- Pengaturan aplikasi produksi: `LOG_LEVEL` diisi eksplisit (level log produksi `info`, [07-environments-env.md](07-environments-env.md) §Log); `SESSION_ENCRYPT` diaktifkan karena token reset kata sandi disimpan di sesi; `APP_KEY`, kata sandi database, dan `WHATSAPP_SERVICE_SECRET` acak khusus produksi. Seeder demo tidak berjalan di produksi (§Lokal).
- Pengaman: `DB::prohibitDestructiveCommands` aktif hanya di production (`AppServiceProvider.php:105–107`).
- Proses yang harus berjalan terus: queue worker `php artisan queue:work --queue=default` dan scheduler `php artisan schedule:work` (contoh susunan di [07-environments-docker-staging.md](07-environments-docker-staging.md) §Container); service WhatsApp sebagai proses terpisah.
- Collation database produksi tidak peka huruf besar/kecil (§Lokal, "Cek collation database").
- Alamat penerima laporan WhatsApp `/internal/whatsapp/events` wajib tidak terjangkau dari internet dan hanya dapat dicapai service WhatsApp (jaringan internal atau aturan perantara yang menolak jalur `/internal/` dari luar, termasuk lewat `/index.php/…`). Alamat laporan (`WHATSAPP_CALLBACK_URL`) diatur sendiri di dev-staging dan produksi; contoh di staging Docker: [07-environments-docker-staging.md](07-environments-docker-staging.md) §nginx.

### Alamat asli pengunjung di belakang perantara

Aturan wajib: setiap server yang berada di belakang perantara (mis. Cloudflare) wajib mengatur alamat asli pengunjung dari perantara tepercaya yang terdaftar, bukan semua perantara. Tanpa itu aplikasi melihat alamat perantara, sehingga pembatasan laju per IP (permintaan OTP, pembaruan ringkasan antrean untuk tamu, login) dibagi antar pengunjung dan catatan IP menunjukkan alamat perantara. Aturan dimiliki [04-security-privacy.md](04-security-privacy.md#alamat-asli-pengunjung); bagian ini hanya sisi lingkungan: daftar perantara tepercaya diisi lewat env `TRUSTED_PROXIES` ([07-environments-env.md](07-environments-env.md#aplikasi)).

**Keadaan kode sekarang:** `config/trustedproxy.php` membaca `TRUSTED_PROXIES` (alamat atau CIDR dipisah koma; kosong = tanpa perantara; `*`, `**`, `REMOTE_ADDR`, dan CIDR dengan netmask nol (mis. `0.0.0.0/0`, `::/0`) dibuang) untuk `TrustProxies` bawaan Laravel; `bootstrap/app.php` tidak mengaturnya. `docker/staging/nginx.conf` memuat `set_real_ip_from 172.16.0.0/12`, `real_ip_header X-Forwarded-For`, dan `real_ip_recursive on`, sehingga PHP-FPM menerima alamat asli lewat `REMOTE_ADDR` dan `TRUSTED_PROXIES` di staging kosong. Pembatasan memakai IP permintaan (`FortifyServiceProvider.php`, `AppServiceProvider.php`). Test: `tests/Feature/Security/TrustedProxiesTest.php`. Server nyata di belakang perantara wajib mengisi `TRUSTED_PROXIES` dengan alamat perantaranya (jangan memakai `*` atau CIDR dengan netmask nol; entri itu dibuang) dan memeriksa alamat yang tercatat; itu tetap syarat sebelum data nyata ([04-security-privacy-checklist.md](04-security-privacy-checklist.md#checklist) butir 11). Rincian server pengembangan sementara tidak dicatat di dokumen ini.

### Pengaturan PHP produksi

- `zend.exception_ignore_args` diatur `On`. Bila `Off`, jejak tumpukan yang tersimpan di `failed_jobs` dapat memuat argumen (mis. kode OTP) dan menjadi risiko. `docker/staging/php.ini` tidak mengatur direktif ini.
- Batas unggah PHP: bawaan PHP (`upload_max_filesize` 2M, `post_max_size` 8M) lebih kecil dari batas lampiran aplikasi 10 MB (`config/clinic.php:62`, 10240 KB). Produksi wajib menaikkannya, dan batas server web ikut (referensi staging: 12M di `docker/staging/php.ini:3–4` dan `client_max_body_size 12m` di `docker/staging/nginx.conf:13`).

### Cadangan lampiran pasien

Lampiran pasien tetap disimpan di disk privat server: disk `medical`, `storage/app/private/medical`, visibilitas privat, tanpa URL publik dan tidak ditautkan lewat `storage:link`, selalu diunduh lewat otorisasi (`config/filesystems.php:51–58`; `Visit.php:189`). Penyimpanan awan tidak dipakai. Aturan unggah dan unduh: [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md) dan [domains/06-clinical-records/backend.md](domains/06-clinical-records/backend.md) §1 Route.

Cadangan (backup) wajib diatur saat produksi. Keadaan: di staging folder ini ada di volume `toothfairy_staging-storage-app`, yang bertahan antar restart tetapi bukan cadangan. Prosedur cadangan lampiran (cakupan, frekuensi, tempat penyimpanan, uji pulih) belum ditetapkan; rincian masih terbuka (§Hal terbuka). Database MySQL dan database service WhatsApp ikut cadangan database biasa. Sesi WhatsApp disimpan lokal tanpa cadangan.

### Teks persetujuan data versi 1

Seeder inti membuat teks persetujuan versi 1 langsung aktif di semua lingkungan, termasuk produksi (`ConsentTextSeeder.php:13,30`, `is_active` true; dipanggil tanpa batas lingkungan oleh `DatabaseSeeder.php:14–21`). Butir kontak memuat tempat kosong "[alamat klinik]" dan "[nomor kontak klinik]" (`ConsentTextSeeder.php:28`). Penggantian teks adalah syarat sebelum data nyata; caranya masih terbuka dan dimiliki [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) §8 Hal terbuka ([OQ-138](09-open-items.md#oq-138)), disertai telaah hukum ([OQ-18](09-open-items.md#oq-18)). Teks diganti Superadmin lewat aplikasi: [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md); persetujuan saat daftar: [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md).

### Hal lain sebelum data nyata

- Kebijakan penghapusan data nyata ([OQ-10](09-open-items.md#oq-10)) wajib diputuskan sebelum data nyata; retensi catatan aktivitas ada di [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) dan pengaturannya di [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md).
- Uji beban dan uji keamanan resmi ditunda; sebaiknya dijalankan sebelum data nyata agar target performa dapat dibuktikan: [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda.
- Nomor WhatsApp: sesi dipasangkan sendiri di produksi ([07-environments-whatsapp.md](07-environments-whatsapp.md) "Panduan scan QR"); risiko pemblokiran akun tidak resmi diterima, tanpa panduan darurat.
- Data nyata hanya dipindah ke produksi dengan kontrol; tidak ada migrasi data dari lingkungan demo.

## Keputusan & alasan

Format: `D-xx — alasan satu kalimat`. Bagian ini mencegah aturan yang sengaja diputuskan "diperbaiki balik".

**Lingkungan dan Docker**
- D-06 — MySQL 8.4 LTS dalam container `toothfairy-mysql` di `127.0.0.1:3306`; alasan tidak tertulis di sumber.
- D-224 — di tahap pengembangan, perintah yang mengubah database development boleh dijalankan sesuai migrasi dan seeder yang disetujui, dengan batas tegas (tanpa hard delete data medis, tanpa menyentuh database lain); alasan tidak tertulis di sumber.
- D-394 — grup `toothfairy_staging` berisi enam container berdampingan dengan development, memakai database, volume, dan port sendiri; seeder demo diperluas ke staging, production tetap tanpa data demo; `HOST` service WhatsApp diatur dari env dan port tidak dibuka ke laptop; deteksi lazy loading menyala di staging dan isi ulang database demo diizinkan. Alasan yang tertulis di sumber: `HOST=0.0.0.0` agar container aplikasi dapat memanggil service, tanpa interpolasi `${...}` supaya `.env` development tidak ikut terbaca, dan paket dev ikut dipasang karena `DemoIdentity` memakai Faker; alasan keputusan lain tidak tertulis.
- D-396 — nginx staging menyelesaikan ulang alamat `app` lewat resolver Docker dan upstream berupa variabel; alasan: setelah container `app` dibuat ulang nginx menyimpan alamat lama dan menjawab 502.
- D-395 — aturan kata sandi sama di semua mode (minimal 8 karakter); alasan: perilaku seragam antara staging dan production.
- D-415 — `SESSION_SECURE_COOKIE` dicantumkan di contoh konfigurasi dan prosedur deploy, respons HTTPS diperiksa; alasan: pengaturan mudah terlewat saat HTTPS diaktifkan.
- D-587 — Contoh lokal dan staging memakai `SESSION_SECURE_COOKIE=false` karena keduanya berjalan lewat HTTP di laptop. Staging HTTPS dan produksi wajib memakai `true` (keputusan kecil paket G1-keamanan, 13 Des 2026).
- D-416 — status header keamanan repo dicatat, pemeriksaan header masuk daftar periksa sebelum data nyata, header dipasang di lapisan deploy; lapisan pemasangan diganti D-552 ([04-security-privacy-keputusan.md](04-security-privacy-keputusan.md)); alasan: syarat transport tidak boleh dianggap terpenuhi tanpa bukti.
- D-417, D-427 — level log lokal `debug`, staging `info`, production `info` (user memilih production lebih rinci dari usulan `warning`); alasan tidak tertulis di sumber.
- D-472 — setiap server di belakang perantara wajib mengatur alamat asli pengunjung dari perantara tepercaya, rincian server dev sementara tidak dicatat; dilengkapi D-553 ([04-security-privacy-keputusan.md](04-security-privacy-keputusan.md)); alasan: pembatasan per IP perlu IP klien yang benar.
- D-589 — `TRUSTED_PROXIES` (alamat atau CIDR dipisah koma, dibaca hanya di `config/trustedproxy.php`) mengisi daftar proxy tepercaya bawaan Laravel; kosong berarti tanpa perantara, dan `*`, `**`, `REMOTE_ADDR`, dan CIDR dengan netmask nol (mis. `0.0.0.0/0`, `::/0`) dibuang; alasan: aturan keamanan melarang mempercayai semua perantara dan config selalu berupa array agar cabang wildcard Laravel tidak terpakai (keputusan kecil paket G1-keamanan, 13 Des 2026).
- D-590 — `docker/staging/nginx.conf` mempercayai `X-Forwarded-For` hanya dari jaringan Docker (`172.16.0.0/12`) dengan `real_ip_recursive on`, tanpa header keamanan; alasan: port nginx staging hanya terbuka di `127.0.0.1` sehingga pengirimnya proses di host lewat gateway Docker, dan Laravel menerima alamat asli lewat FastCGI (keputusan kecil paket G1-keamanan, 13 Des 2026).
- D-433 — judul tab dan nama klinik di UI mengikuti `APP_NAME`; cadangan nama "Laravel" ganda dihapus; alasan: satu sumber nama klinik.
- D-1081 — Cadangan di `config/mail.php` dan `config/logging.php` ditulis sama dengan `config/app.php` dan terkunci oleh test karena berkas konfigurasi tidak saling memanggil `config()`.
- D-251 — `APP_NAME` menjadi sumber tunggal nama aplikasi; alasan tidak tertulis di sumber.
- D-278 — batas percobaan login dipusatkan di `config/clinic.php` dan beberapa ketidakteraturan kecil diselaraskan tanpa mengubah perilaku; alasan tidak tertulis di sumber.
- D-469 — UTC ditetapkan langsung di `config/app.php`, `APP_TIMEZONE` tidak dipakai, dan tiga sumber zona waktu dibedakan; alasan: memisahkan waktu tugas terjadwal dari jam sesi yang dilihat pasien.
- D-508 — tidak ada migrasi data lama; development, testing, dan staging diisi ulang dari migrasi dan seeder yang mematuhi aturan baru; alasan: masih tahap pengembangan tanpa data produksi.

**Seeder dan akun**
- D-88 — seeder demo menyediakan akun dokter, asisten, pasien, dan peran lain yang fiktif, dengan penjaga lingkungan; alasan tidak tertulis di sumber.
- D-414 — seeder demo boleh di local, testing, dan staging, tidak di production; alasan: staging perlu data untuk uji manual.
- D-471 — seeder jadwal uji berjalan di local, testing, dan staging, production tanpa query dan satu peringatan; alasan: kode dan test sudah mengikuti aturan ini.
- D-429 — akun Superadmin pertama dibuat dengan `app:create-superadmin` saat instalasi; seeder hanya peran dan akun demo; alasan: inisialisasi tidak boleh bergantung pada akun Admin atau seeder.
- D-53 — seeder inti memakai `firstOrCreate`; alasan: agar seed ulang mempertahankan pengaturan admin.
- D-28 — seeder demo menyediakan data fiktif hanya di lingkungan yang diizinkan; alasan tidak tertulis di sumber.
- D-413 — sandi awal bersama untuk akun buatan petugas dan akun demo staging adalah risiko yang diterima user; alasan: pilihan user.

**Variabel dan konfigurasi**
- DL-06 — satu `.env` di akar dipakai Docker Compose dan Laravel; alasan: kredensial tidak ditulis dua kali.
- D-30, D-35 — contoh env mempertahankan komentar penyalinan dan nama `DB_*` tanpa rahasia; alasan tidak tertulis di sumber.
- D-40 — berkas aturan proyek tetap dilacak Git, sementara `.env`, penyimpanan service, dan `node_modules` service diabaikan; alasan: berkas aturan itu bagian repo.
- D-53 — `CLINIC_PILOT_BRANCH_NAME` membaca env lewat `config/clinic.php`; alasan tidak tertulis di sumber.
- D-470 — paket tak terpakai, pin Rollup, Chisel, command `inspire`, komentar PHPStan, `.gitattributes`, dan identitas manifest dicatat sebagai pekerjaan kode terpisah; variabel `BCRYPT_ROUNDS` dan `BROADCAST_CONNECTION` dicatat dengan lingkungan dan status wajib; alasan: kondisi nyata terbukti sebelum diubah.
- D-447 — collation yang dibutuhkan untuk keunikan nama kondisi gigi dicatat dan database tiap lingkungan diperiksa; alasan: keunikan bergantung pada collation, bukan kode.
- D-184 (h) — batas `php.ini` unggahan menjadi catatan deployment; alasan tidak tertulis di sumber.
- D-195 (f), D-198 (c) — service WhatsApp memakai contoh konfigurasi `PORT` dan `WHATSAPP_SERVICE_SECRET` dan klien memuat nama variabel URL dan secret dengan timeout konstanta; alasan tidak tertulis di sumber.
- D-461 — bind service WhatsApp bawaan `127.0.0.1` diatur `HOST`, staging `0.0.0.0` di jaringan container tanpa publikasi port, HMAC tetap; alasan: container `app` harus bisa memanggil service tanpa membukanya ke laptop.
- D-207, DL-58 — `app:whatsapp-setup` membuat kunci bersama di dua berkas tanpa menampilkan nilainya, service dinyalakan manual; alasan: pengisian manual di dua berkas rawan berbeda.
- D-483 — service WhatsApp punya antrean dan database sendiri di MySQL yang sama, satu per lingkungan; paket penyambung MySQL baru disetujui (`mysql2`, D-704); alasan: idempotensi dan antrean tahan restart.
- D-736 — database service WhatsApp bernama `toothfairy_whatsapp` (lokal), `toothfairy_whatsapp_testing` (test), dan `toothfairy_whatsapp_staging` (staging) dengan akun `toothfairy_whatsapp` dan variabel `WHATSAPP_DB_HOST`, `WHATSAPP_DB_PORT`, `WHATSAPP_DB_DATABASE`, `WHATSAPP_DB_USERNAME`, `WHATSAPP_DB_PASSWORD`; alasan: test tidak boleh menyentuh database development dan akun service hanya berhak pada database WhatsApp (D-483).
- D-738 — database dan akun service WhatsApp dibuat satu skrip manual yang aman diulang, `docker/mysql/whatsapp-database.sh`, dijalankan di container MySQL; alasan: berkas init MySQL hanya berjalan di volume kosong, sedangkan laptop dan staging yang sudah ada memakai volume berisi.
- D-954 — pada staging yang sudah ada, layanan WhatsApp dipasang sesudah `app`, `queue`, dan `scheduler` baru sehat, antrean `otp` dikosongkan lebih dulu, `up -d --build` tidak dipakai untuk seluruh grup sekaligus, dan `migrate:rollback` tidak dipakai untuk mundur; alasan: layanan baru tidak lagi punya empat rute dan tanda tangan lama sehingga OTP lupa sandi mati bila aplikasi masih lama, job `SendPasswordResetOtp` lama di antrean `otp` tidak diambil worker baru, dan `down()` migrasi menghapus kaitan pesan yang disimpan selamanya (temuan tinjauan gabungan 23 Des 2026, disetujui orchestrator).
- D-481, D-484 — nomor utama dan nomor per cabang, sesi disimpan lokal tanpa cadangan, tanpa panduan darurat bila nomor diblokir; alasan: keputusan user (risiko diterima).
- D-196 (f) — skrip install tidak dijalankan lewat `.npmrc` akar `ignore-scripts=true`; alasan tidak tertulis di sumber.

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
- D-34 (4) — cara instal k6 dicatat di dokumen lingkungan setelah izin user; alasan tidak tertulis di sumber.

**Produksi**
- D-473 (12.5) — bagian "Produksi (sebelum data nyata)" dibuat di dokumen ini dan daftar periksa keamanan menautkannya; alasan: syarat produksi tersebar di dokumen keamanan.
- D-477 — lampiran pasien tetap di disk privat server dan cadangan wajib diatur saat produksi; alasan: keputusan user, bukan penyimpanan awan.
- D-465 — teks persetujuan versi 1 aktif di semua lingkungan dengan tempat kosong, penggantian menjadi syarat sebelum data nyata; alasan: teks dengan tempat kosong tidak layak sebagai persetujuan resmi.
- D-418 — retensi catatan aktivitas nonmedis 365 hari dikonfirmasi dan kebijakan penghapusan data nyata ([OQ-10](09-open-items.md#oq-10)) wajib diputuskan sebelum data nyata; alasan: penghapusan data nyata belum punya kebijakan.
## Hal terbuka

Tidak ada OQ lama yang dimiliki dokumen ini selain yang dirujuk di sini; daftar lengkap di [09-open-items.md](09-open-items.md) §OQ.

- [OQ-14](09-open-items.md#oq-14) (hosting dan akses publik belum dipilih), [OQ-10](09-open-items.md#oq-10) (kebijakan penghapusan data nyata), [OQ-18](09-open-items.md#oq-18) (telaah hukum teks persetujuan): ditautkan dari §Produksi.
- [OQ-139](09-open-items.md#oq-139): prosedur cadangan produksi (lampiran pasien dan database MySQL: cakupan, frekuensi, tempat penyimpanan, uji pulih).
- Cara mengganti teks persetujuan versi 1 sebelum data nyata: hal terbuka milik domain 11, [OQ-138](09-open-items.md#oq-138), [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) §8 Hal terbuka (telaah hukum tetap [OQ-18](09-open-items.md#oq-18)).
- `[VERIFIKASI]` yang masih terbuka (tersebar di dokumen ini dan berkas tambahannya): versi alat di mesin pengembang, collation aktual tiap lingkungan, level log efektif, `.npmrc` akar untuk perintah di `whatsapp-service/`, pembaca `BCRYPT_ROUNDS` dan `BROADCAST_CONNECTION`, hasil uji koneksi nyata pada commit ini.
- Pekerjaan kode terpisah yang terkait dokumen ini (bukan hal terbuka; dicatat di [09-open-items.md](09-open-items.md)): copot paket tak terpakai dan pin Rollup bila tidak dibutuhkan; copot `laravel/chisel` dan selaraskan lockfile; hapus command `inspire`; betulkan komentar PHPStan di workflow; hapus entri `.gitattributes` usang; tetapkan identitas proyek di `composer.json` dan `package-lock.json` serta tinjau langkah SQLite di `post-create-project-cmd` (`composer.json:94–98`) (lockfile npm masih bernama `feature-m12a`, `package-lock.json:2`); database dan variabel service WhatsApp; isi ulang database setelah aturan jadwal dan pendaftaran baru diterapkan.
