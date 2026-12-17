# 07 — Lingkungan: CI GitHub

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa yang dijalankan GitHub Actions pada tiap push dan pull request, per job (timeout, urutan menunggu, cache, artefak) |
| Sumber kebenaran | `.github/workflows/tests.yml`, `.github/dependabot.yml`, `phpunit.xml`, `composer.json`, `.gitattributes` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [07-environments.md](07-environments.md) §Lokal; [06-testing.md](06-testing.md) §CI, §Cara menjalankan; [07-environments-env.md](07-environments-env.md) (variabel khusus CI) |

Berkas tambahan dari [07-environments.md](07-environments.md) (pola pemecahan berkas melewati sekitar 50 KB). Aturan penulisan sama: nilai `.env` tidak pernah ditulis, hanya nama variabel; `[VERIFIKASI]` berarti belum dicek untuk dokumen ini.

## CI GitHub

Berkas `.github/workflows/tests.yml` (nama workflow `tests`) menjalankan pemeriksaan penuh: gaya, tipe, test, dan build. Suite penuh hanya dijalankan di sini, tidak di laptop. Alur kerja: branch di-push, PR dibuka, dan CI hijau sebelum merge; pemicu CI ada di [07-environments.md](07-environments.md#ci-github); aturan Git: [05-code-style.md](05-code-style.md#75-branch-dan-alur-menuju-staging). Sisi test (cara menjalankan, flaky): [06-testing.md](06-testing.md) §CI.

### Konfigurasi umum

| Hal | Isi (`tests.yml`) |
|---|---|
| Pemicu | `push` ke `main` dan `staging`; `pull_request` (`:10–15`) |
| Izin | `permissions: contents: read` (`:17–18`) |
| Konkurensi | satu run per ref: grup `tests-<workflow>-<ref>`, `cancel-in-progress: true`; run lama dibatalkan saat ada push baru (`:21–23`) |
| Runner | `ubuntu-latest` |
| MySQL | service container `mysql:8.4` dengan database `toothfairy_poli_gigi_testing` di job `php` dan tiap shard `browser`, dan `toothfairy_whatsapp_testing` (akun `toothfairy_whatsapp`) di job `cek`; healthcheck `mysqladmin ping`; kata sandi uji khusus runner tercantum di workflow, bukan rahasia |
| PHP, Node | PHP 8.5 dengan ekstensi `pdo_mysql, intl, zip, gd, bcmath, exif, pcntl, sockets` (sama dengan image staging), `memory_limit=1G`; Node 24 |
| Action | dikunci dengan SHA: `actions/checkout` v7.0.1, `shivammathur/setup-php` v2, `actions/setup-node` v7.1.0, `actions/upload-artifact` v7.0.2. `.github/dependabot.yml` memperbarui action mingguan, dikelompokkan, dengan jeda 5 hari |
| Env job `php` dan `browser` | `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` (akun root karena test paralel membuat database `…_test_N`). `DB_CONNECTION` dan `DB_DATABASE` jangan diisi di env job: `phpunit.xml` mengisinya dan tidak mengalahkan variabel yang sudah ada |
| `.env` | `cp .env.example .env` lalu `php artisan key:generate` di tiap job |

### Job

| Job | Nama tampil | Timeout | Menunggu | Cache npm | MySQL |
|---|---|---|---|---|---|
| `cek` | Pemeriksaan kode | 45 menit | tidak | `package-lock.json` dan `whatsapp-service/package-lock.json` (`:77–79`) | ya, hanya untuk test service WhatsApp |
| `php` | Unit, Feature, Concurrency | 45 menit | tidak | `package-lock.json` (`:202–203`) | ya |
| `browser` | Browser `i`/3 (matrix `shard: [1, 2, 3]`, `fail-fast: false`) | 45 menit | tidak | `package-lock.json` (`:345–346`) | ya |
| `ci` | ci | 5 menit | `cek`, `php`, `browser` (`needs`, `:439`) | tidak | tidak |

Tiga job pertama berjalan bersamaan; `ci` menunggu ketiganya. Hanya `cek` memasukkan lockfile service WhatsApp ke kunci cache. Cache yang dipakai adalah cache paket npm lewat `setup-node`, bukan cache Composer.

Perintah pemeriksaan dan test di tiap job (Pint, PHPStan, `npm run check`, `npm run types:check`, Vitest, test service WhatsApp, Pest Unit/Feature paralel, Concurrency serial, Pest Browser per shard), alasan Browser dijalankan lewat `vendor/bin/pest`, jumlah shard dan proses, serta cara mengubah jumlah shard dimiliki [06-testing.md](06-testing.md) §CI dan §Cara menjalankan; tidak diulang di sini. Yang tertulis di bawah hanya langkah menyiapkan runner.

**Langkah `cek`:** checkout; PHP; Node; `composer install`; `npm ci`; `npm --prefix whatsapp-service ci --ignore-scripts`; `.env` dan `key:generate`; build aset; lalu pemeriksaan kode dan test JS (perintah: 06-testing §CI). Variabel `LARAVEL_BYPASS_ENV_CHECK=1` hanya di langkah Vitest; variabel `WHATSAPP_DB_*` hanya di langkah "Test service WhatsApp".

**Langkah `php`:** checkout, PHP, Node, `composer install`, `npm ci`, `.env`, "Samakan collation database uji" (`ALTER DATABASE toothfairy_poli_gigi_testing … utf8mb4_unicode_ci` lewat `MYSQL_PWD`), build aset, lalu test Unit, Feature, dan Concurrency serta unggah junit (perintah: 06-testing §CI). Concurrency serial karena test mengharuskan nama database persis `toothfairy_poli_gigi_testing`.

**Langkah `browser`:** sama sampai build, lalu `npx playwright install --with-deps chromium`; "Catat huruf di runner" (diagnostik `fc-match` dan `fc-list`, setiap perintah `|| true`, tidak boleh menggagalkan job); test Browser per shard (perintah: 06-testing §CI); unggah junit; unggah tangkapan layar bila gagal. Jumlah shard ada di `matrix.shard` dan angka `/3` pada `name` job (`tests.yml:281`).

**Langkah `ci`:** berjalan dengan `if: always()` agar tetap melapor bila job lain gagal atau dibatalkan; keluar dengan kode 1 bila ada hasil `failure` atau `cancelled` (`:444–451`). Nama status `ci` tetap sebagai satu nama untuk proteksi branch; nama atau jumlah job lain boleh berubah tanpa mengubah aturan.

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

Cara mengunduh artefak dan membaca hasil CI: [06-testing.md](06-testing.md) §CI. Batas waktu test tidak dinaikkan dan tidak ada retry otomatis. Pengunggahan artefak tidak butuh izin tambahan (memakai token internal runner).

### Keadaan yang diketahui

- Komentar di `tests.yml:26–29` menyatakan MySQL di job `cek` hanya untuk test service WhatsApp dan bahwa build/Wayfinder tidak membuka koneksi database; ditandai `[VERIFIKASI: terbukti saat run]` di komentar itu sendiri, dan belum diverifikasi untuk dokumen ini.
- Komentar `tests.yml:27–28` menyebut konfigurasi PHPStan tanpa path migrasi, padahal `phpstan.neon:5–11` memasukkan seluruh `database/` (termasuk migrasi). Perbaikan komentar: pekerjaan terpisah.
- `.gitattributes:11` memuat `export-ignore` untuk `.github/workflows/browser-tests.yml`, berkas yang tidak ada; CI aktif dan shard Browser berada di `tests.yml`. Penghapusan entri: pekerjaan terpisah.
- Pemeriksaan waktu, urutan, dan cache di atas dibaca dari workflow; efek runtime pada run nyata tidak diukur untuk dokumen ini.
