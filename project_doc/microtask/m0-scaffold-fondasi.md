# M0 — Scaffold & fondasi (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M0 (PRD tahap B). Aturan umum, format, dan arti status blokir: [`README.md`](README.md).

Catatan milestone:

- Sebelum T0.1 selesai, aplikasi Laravel belum ada, jadi perintah F2 ([`06-code-style.md`](../06-code-style.md) §F2) belum bisa dijalankan. Mulai T0.3, jalankan F2 sejauh perintahnya sudah tersedia; perintah yang belum bisa jalan dilaporkan apa adanya.
- T0.2 (git) diizinkan [D-22] dan dikerjakan **langsung setelah T0.1** [D-29], karena commit awal harus berisi hasil scaffold murni. Setiap commit hanya atas nama user, tanpa `Co-Authored-By` Claude/AI.

---

### MT-T0.1-01 — Cek opsi `laravel new` untuk React starter kit dan Pest

- **Tiket induk:** T0.1
- **Requirement / TC:** PRD §15.1 tahap B; OQ-15 (versi dikunci saat scaffold)
- **Baca dulu:** [`09-implementation-plan.md`](../09-implementation-plan.md) M0 baris T0.1; [`02-trd.md`](../02-trd.md) §1, §2.1; [`10-decision-log.md`](../10-decision-log.md) D-04, D-05, D-07
- **Pekerjaan:**
  1. Jalankan `laravel new --help` [VERIFIKASI].
  2. Pastikan ada opsi untuk React starter kit dan Pest. Catat nama opsi yang benar (contoh di plan: `--react --pest --no-interaction`).
  3. Jangan menjalankan `laravel new` di microtask ini.
- **File boleh diubah/dibuat:** tidak ada (hanya laporan)
- **Bergantung pada:** —
- **Bukti selesai:** keluaran `laravel new --help` dilampirkan di laporan; nama opsi yang akan dipakai disebut jelas.
- **Blokir:** Siap

### MT-T0.1-02 — Scaffold ke folder sementara dan daftar file bentrok

- **Tiket induk:** T0.1
- **Requirement / TC:** PRD §15.1 tahap B
- **Baca dulu:** [`09-implementation-plan.md`](../09-implementation-plan.md) M0 baris T0.1; [`../../HANDOFF.md`](../../HANDOFF.md) §6; [`03-system-design.md`](../03-system-design.md) §2.1
- **Pekerjaan:**
  1. Di folder induk proyek (di luar root), jalankan scaffold dengan opsi dari MT-T0.1-01, mis. `laravel new toothfairy-scaffold --react --pest --no-interaction`.
  2. Bandingkan isi folder scaffold dengan root. Buat daftar file/folder bernama sama, terutama: `project_doc/`, `reference/`, `docker/`, `docker-compose.yml`, `SOUL.md`, `AGENTS.md`, `DESIGN.md`, `CLAUDE.md`, `HANDOFF.md`, `.gitignore`, `.env`, `.env.example`.
  3. **Laporkan daftar bentrok ke orchestrator sebelum memindahkan apa pun.** `.gitignore`, `.env`, dan `.env.example` sudah punya aturan gabung di plan [D-21, D-30, D-35]; file bentrok lain harus diputuskan user.
- **File boleh diubah/dibuat:** folder sementara di luar root saja
- **Bergantung pada:** MT-T0.1-01
- **Bukti selesai:** folder scaffold ada di luar root; daftar file bentrok dilaporkan; root belum berubah.
- **Blokir:** Siap

### MT-T0.1-03 — Pindahkan hasil scaffold ke root tanpa menimpa dan gabung `.gitignore`

- **Tiket induk:** T0.1
- **Requirement / TC:** PRD §15.1 tahap B
- **Baca dulu:** [`09-implementation-plan.md`](../09-implementation-plan.md) M0 baris T0.1; [`07-security.md`](../07-security.md) §8
- **Pekerjaan:**
  1. Pindahkan isi folder scaffold ke root **tanpa menimpa** daftar file yang dilindungi (lihat MT-T0.1-02) dan sesuai keputusan user atas file bentrok.
  2. Jangan memindahkan `.env` scaffold di microtask ini (dikerjakan MT-T0.1-04).
  3. Gabungkan `.gitignore`: tambahkan `.env`, `whatsapp-service/storage/`, `whatsapp-service/node_modules/`.
- **File boleh diubah/dibuat:** file hasil scaffold di root; `.gitignore`
- **Bergantung pada:** MT-T0.1-02 (dan keputusan user atas file bentrok)
- **Bukti selesai:** `php artisan --version` menampilkan Laravel 13.x; folder dokumen (`project_doc/`, `reference/`, `docker/`) dan file root yang dilindungi utuh (bandingkan daftar isi sebelum/sesudah); `.gitignore` memuat tiga baris di atas.
- **Blokir:** Siap (bila ada file bentrok selain `.gitignore`/`.env`: tunggu keputusan user)

### MT-T0.1-04 — Gabung `.env` dan hapus folder sementara

- **Tiket induk:** T0.1
- **Requirement / TC:** PRD §8.5; DL-06; D-21, D-30, D-35
- **Baca dulu:** [`09-implementation-plan.md`](../09-implementation-plan.md) M0 baris T0.1; [`02-trd.md`](../02-trd.md) §5; [`../../AGENTS.md`](../../AGENTS.md) §4
- **Pekerjaan:**
  1. Ambil `.env` hasil scaffold sebagai dasar.
  2. Set nilai `DB_*` dari `.env` yang sudah ada di root; pertahankan `DB_ROOT_PASSWORD`. Membaca `.env` boleh [D-21]; nilainya **tidak** ditampilkan di laporan dan tidak disalin ke dokumen.
  3. Gabung `.env.example` [D-30]: `.env.example` hasil scaffold sebagai dasar; nama & nilai contoh `DB_*` mengikuti `.env.example` lama (`DB_DATABASE=toothfairy_poli_gigi`, `DB_USERNAME=toothfairy`, `DB_PASSWORD=` kosong, `DB_ROOT_PASSWORD=` kosong); `DB_CONNECTION`/`DB_HOST`/`DB_PORT` sesuai `02-trd.md` §5. Baris komentar lama "Salin ke .env lalu isi password. Jangan commit .env." **dipertahankan** [D-35].
  4. Hapus folder scaffold sementara.
- **File boleh diubah/dibuat:** `.env` (root), `.env.example` (root)
- **Bergantung pada:** MT-T0.1-03
- **Bukti selesai:** `.env` berisi `DB_*` lama (cek tanpa menampilkan nilai, mis. bandingkan dengan `diff`/hash, bukan mencetak isi); `.env.example` berisi `DB_*` contoh tanpa nilai rahasia + baris komentar lama [D-35] (isinya boleh ditampilkan); `php artisan --version` = Laravel 13.x; folder sementara sudah tidak ada; folder dokumen utuh.
- **Blokir:** Siap (D-21 mengizinkan membaca `.env`)

### MT-T0.2-01 — Inisialisasi git dan commit awal hasil scaffold murni

- **Tiket induk:** T0.2
- **Requirement / TC:** —
- **Baca dulu:** [`09-implementation-plan.md`](../09-implementation-plan.md) M0 baris T0.2; [`06-code-style.md`](../06-code-style.md) §F4; [`../../SOUL.md`](../../SOUL.md) A3; [`../../AGENTS.md`](../../AGENTS.md) §4 (aturan commit) — D-22, D-35
- **Pekerjaan:**
  1. Pastikan `.gitignore` sudah memuat `.env` (MT-T0.1-03) sebelum commit.
  2. Pastikan `git config user.name` / `user.email` berisi identitas user; bila kosong, tanya orchestrator (jangan mengisi identitas lain).
  3. `git init`, lalu commit awal berisi hasil scaffold murni (format pesan commit: `06-code-style.md` §F4). Commit **hanya atas nama user**: **tanpa** trailer `Co-Authored-By` Claude dan tanpa menyebut Claude/AI sebagai kontributor dalam bentuk apa pun [D-22].
  4. Pastikan branch awal bernama `main` (dasar branch tiket, `06-code-style.md` §F5) [VERIFIKASI]; bila `git init` membuat `master`, langsung ganti dengan `git branch -m master main` [D-36]; nama lain → tanya orchestrator. Commit awal ini tidak memakai branch tiket. Push dilarang [D-35].
  5. Setelah commit awal, buat branch tetap `staging` dari `main` (`git branch staging main`). Branch tiket berikutnya dibuat dari `staging`; merge ke `staging` boleh langsung, merge ke `main` hanya atas izin user [D-35].
- **File boleh diubah/dibuat:** folder `.git/`
- **Bergantung pada:** MT-T0.1-04
- **Bukti selesai:** `git log` menunjukkan satu commit awal dari kit asli; `git log --format='%an <%ae>%n%b'` hanya berisi identitas user dan `grep -i "co-authored-by\|claude"` pada keluaran itu kosong; `git branch --show-current` = `main`; `git branch` memuat `main` dan `staging` yang menunjuk commit yang sama; `git status` bersih; `.env` tidak ikut ter-commit (`git ls-files | grep -x .env` kosong). (catatan: commit awal `d5fdb07` juga memuat dokumen proyek; riwayat tidak diubah)
- **Blokir:** Siap (D-22 mengizinkan `git init` + commit)

### MT-T0.3-01 — Timezone UTC, locale `id`, dan pesan validasi bahasa Indonesia

- **Tiket induk:** T0.3
- **Requirement / TC:** PRD §9.3 (waktu UTC); design/07 §4 (pesan validasi)
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §5 (`APP_TIMEZONE`, `APP_LOCALE`); [`05-backend-schema.md`](../05-backend-schema.md) §1 butir 4; [`06-code-style.md`](../06-code-style.md) B5, B11; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §4
- **Pekerjaan:**
  1. Tulis test unit yang membaca `config('app.timezone')` = `UTC` dan `config('app.locale')` = `id`.
  2. Atur `config/app.php` timezone `UTC`, locale `id`. Cek apakah Laravel 13 membaca `APP_TIMEZONE` [VERIFIKASI TRD §5]; bila tidak, set di `config/app.php`.
  3. Buat `lang/id/validation.php` (atribut field dalam bahasa Indonesia, mis. "nomor HP").
  4. Catat hasil VERIFIKASI `APP_TIMEZONE` di `02-trd.md` §5.
- **File boleh diubah/dibuat:** `config/app.php`, `lang/id/validation.php`, `tests/Unit/...`, `02-trd.md` §5 (hasil VERIFIKASI)
- **Bergantung pada:** MT-T0.2-01
- **Bukti selesai:** test sempat merah lalu hijau; test unit membaca config lulus; F2 hijau sejauh perintahnya tersedia.
- **Blokir:** Siap

### MT-T0.3-02 — `config/clinic.php` dengan semua key schema §4.12

- **Tiket induk:** T0.3
- **Requirement / TC:** PRD Q46, BR-04, AUTH-11, FILE-01; D-23, D-24, D-36
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §3.6, §4.12 (tabel key lengkap); [`07-security.md`](../07-security.md) §3 (nilai `otp_*`); [`06-code-style.md`](../06-code-style.md) A2 butir 3, B11
- **Pekerjaan:**
  1. Tulis test unit yang membaca setiap key `config('clinic.*')`.
  2. Buat `config/clinic.php` berisi **semua** key di tabel schema §4.12 dengan nilainya (termasuk `otp_requests_per_hour`, `otp_reset_token_valid_minutes`, `manual_reset_valid_minutes`, `manual_reset_max_attempts`, `alternative_sessions_max`, `notification_panel_limit`, `polling_requests_per_minute` [D-36]). Nilai harapan test diambil dari tabel itu, bukan dari file config.
  3. Tidak ada key pengunci reset manual (D-24 mengganti DL-39) dan tidak ada key password sementara (nilainya di `App\Support\TemporaryPassword`, MT-T1.7-01 [D-36]).
- **File boleh diubah/dibuat:** `config/clinic.php`, `tests/Unit/...`
- **Bergantung pada:** MT-T0.3-01
- **Bukti selesai:** test sempat merah lalu hijau; test unit membaca config lulus untuk semua key; F2 hijau sejauh perintahnya tersedia.
- **Blokir:** Siap (nilai undangan dari D-23)

### MT-T0.4-01 — `phpunit.xml` ke MySQL testing dan testsuite `Concurrency` & `Browser`

- **Tiket induk:** T0.4
- **Requirement / TC:** DL-08
- **Baca dulu:** [`08-testing.md`](../08-testing.md) §2, §2.1, §6; [`02-trd.md`](../02-trd.md) §5 (paragraf database test)
- **Pekerjaan:**
  1. Periksa isi `phpunit.xml` kit [VERIFIKASI 08 §2.1]; ganti konfigurasi SQLite (bila ada) ke MySQL.
  2. Set env test: `DB_CONNECTION=mysql`, `DB_DATABASE=toothfairy_poli_gigi_testing`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `BCRYPT_ROUNDS=4`.
  3. Tambahkan testsuite `Concurrency` dan `Browser`.
  4. Atur `tests/Pest.php`: `RefreshDatabase` untuk `Feature` dan `Browser`; folder `Concurrency` memakai `DatabaseTruncation` (08 §2.1).
  5. Catat hasil VERIFIKASI isi `phpunit.xml` kit di `08-testing.md` §2.1.
- **File boleh diubah/dibuat:** `phpunit.xml`, `tests/Pest.php`, `08-testing.md` §2.1 (hasil VERIFIKASI)
- **Bergantung pada:** MT-T0.3-02
- **Bukti selesai:** `docker compose ps` healthy; `php artisan test` hijau dengan test bawaan kit di database `toothfairy_poli_gigi_testing`.
- **Blokir:** Siap

### MT-T0.4-02 — Pasang Pest Browser plugin dan Playwright

- **Tiket induk:** T0.4
- **Requirement / TC:** D-07
- **Baca dulu:** [`08-testing.md`](../08-testing.md) §2.1 (baris Playwright), §6; [`02-trd.md`](../02-trd.md) §2.1 (baris Testing), §2.4
- **Pekerjaan:**
  1. Cek nama paket plugin browser Pest dan langkah instal resminya [VERIFIKASI nama paket & langkah].
  2. Pasang plugin + Playwright sesuai dokumentasi (rencana di 08: `npm install playwright@latest && npx playwright install`). Bila langkah resmi berbeda dari 08, laporkan dulu.
  3. Catat nama paket dan langkah yang benar di `08-testing.md` §2.1.
- **File boleh diubah/dibuat:** `composer.json`/`composer.lock`, `package.json`/`package-lock.json`, `08-testing.md` §2.1
- **Bergantung pada:** MT-T0.4-01
- **Bukti selesai:** `php artisan test` hijau; `./vendor/bin/pest tests/Browser` bisa dijalankan (boleh tanpa test bila folder masih kosong — laporkan keluarannya).
- **Blokir:** Siap

### MT-T0.4-03 — Pasang Vitest + React Testing Library untuk test komponen React

- **Tiket induk:** T0.4
- **Requirement / TC:** D-37
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.1 (baris Test komponen React), §2.4; [`08-testing.md`](../08-testing.md) §0, §2 (baris Unit JS), §6
- **Pekerjaan:**
  1. Persiapan alat (bukan kode fitur): cek apakah Vite+ kit sudah membawa Vitest (`vp test`) [VERIFIKASI]; bila ya, pakai bawaan itu. Pasang paket dev yang kurang dari daftar D-37 saja: `vitest`, `@testing-library/react`, `jsdom`.
  2. Atur lingkungan `jsdom` dan script `test` di `package.json` (nama script [VERIFIKASI], dicatat di 08 §6 dan 06 §F2).
  3. Tulis satu test contoh kecil terhadap komponen kit yang sudah ada (mis. `ui/button` menampilkan teks dan bisa difokus) untuk membuktikan alat berjalan; jalankan → hijau.
  4. Catat versi terpasang di `02-trd.md` §2.4 dan hasil VERIFIKASI di 08 §2.
- **File boleh diubah/dibuat:** `package.json`/`package-lock.json`, konfigurasi Vite/Vitest, `resources/js/components/ui/*.test.tsx`, `02-trd.md` §2.4, `08-testing.md` §2, §6, `06-code-style.md` §F2
- **Bergantung pada:** MT-T0.4-02
- **Bukti selesai:** `npm run test` hijau; tidak ada paket di luar D-37; F2 hijau.
- **Blokir:** Siap (D-37)

### MT-T0.5-01 — Hapus 2FA dan passkeys dari kit

- **Tiket induk:** T0.5
- **Requirement / TC:** DL-01
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §3; [`05-backend-schema.md`](../05-backend-schema.md) §2 (tabel `passkeys`, kolom `two_factor_*`); [`06-code-style.md`](../06-code-style.md) A2 butir 1
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Feature test bahwa route 2FA dan passkeys kit sudah tidak ada (404/route tidak terdaftar) dan kolom `two_factor_*` serta tabel `passkeys` tidak ada (schema §2). Jalankan → merah.
  2. Cek cara pakai `laravel/chisel` dengan penanda `@chisel-2fa` dan `@chisel-passkeys` [VERIFIKASI cara pakai chisel].
  3. Hapus fitur 2FA dan passkeys beserta test, route, komponen, migration/kolom sampai bersih (tanpa dead code).
- **File boleh diubah/dibuat:** file kit terkait 2FA/passkeys (hapus/ubah), test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.4-03
- **Bukti selesai:** test sempat merah lalu hijau; `grep -ri "two.factor\|passkey" app resources routes tests database config` kosong; F2 hijau. (kini tes negatif `RemovedKitFeaturesTest.php` dan `SecurityUpdateTest.php` memang memuat nama itu; lihat 09 T0.5)
- **Blokir:** Siap

### MT-T0.5-02 — Hapus verifikasi email dan reset password lewat email

- **Tiket induk:** T0.5
- **Requirement / TC:** DL-01; PRD §5.7 (reset lewat OTP)
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §3; [`05-backend-schema.md`](../05-backend-schema.md) §2 (tabel `password_reset_tokens`), §3.1
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Feature test bahwa route verifikasi email dan reset password lewat email sudah tidak ada, kolom `email_verified_at` dan tabel `password_reset_tokens` tidak ada (schema §2, §3.1). Jalankan → merah.
  2. Pakai `@chisel-email-verification` bila tersedia [VERIFIKASI].
  3. Hapus verifikasi email (termasuk kolom `email_verified_at`) dan reset password lewat link email (termasuk tabel `password_reset_tokens`), beserta test, route, komponen.
  4. Kolom `email` di `users` dibuat nullable di T1.2 dan dihapus di T1.6 (MT-T1.6-01) [D-29, D-34], bukan di sini, kecuali penghapusan itu dibutuhkan agar grep di bawah kosong — bila begitu, laporkan dulu.
- **File boleh diubah/dibuat:** file kit terkait verifikasi email & reset password email, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.5-01
- **Bukti selesai:** test sempat merah lalu hijau; `grep -ri "verify-email\|email_verified" app resources routes tests database config` kosong; F2 hijau. (kini tes negatif `RemovedKitFeaturesTest.php` dan `SecurityUpdateTest.php` memang memuat nama itu; lihat 09 T0.5)
- **Blokir:** Siap

### MT-T0.5-03 — Hapus fitur hapus akun sendiri dan cek bersih

- **Tiket induk:** T0.5
- **Requirement / TC:** DL-01; PRD §9.3 (tanpa hard delete data medis)
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §3 (baris `ProfileDeleteRequest`, `delete-user.tsx`)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Feature test bahwa route hapus akun sendiri sudah tidak ada dan halaman profil tidak menampilkan aksi hapus akun (TRD §3). Jalankan → merah.
  2. Hapus `ProfileDeleteRequest`, komponen `delete-user.tsx`, route, dan test terkait.
  3. Jalankan grep lengkap dari plan.
- **File boleh diubah/dibuat:** file kit terkait hapus akun, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.5-02
- **Bukti selesai:** test sempat merah lalu hijau; `grep -ri "two.factor\|passkey\|verify-email\|email_verified" app resources routes tests database config` kosong; semua pemeriksaan F2 hijau. (kini tes negatif `RemovedKitFeaturesTest.php` dan `SecurityUpdateTest.php` memang memuat nama itu; lihat 09 T0.5)
- **Blokir:** Siap

### MT-T0.6-01 — `preventLazyLoading` dan `CarbonImmutable` di `AppServiceProvider`

- **Tiket induk:** T0.6
- **Requirement / TC:** DL-40
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) B7, B13
- **Pekerjaan:**
  1. Tulis test: lazy loading melempar exception di environment testing.
  2. Tambahkan `Model::preventLazyLoading(! app()->isProduction())` dan `Date::use(CarbonImmutable::class)` di `AppServiceProvider`.
- **File boleh diubah/dibuat:** `app/Providers/AppServiceProvider.php`, test terkait
- **Bergantung pada:** MT-T0.5-03
- **Bukti selesai:** test sempat merah lalu hijau; test lazy-loading melempar exception di testing; F2 hijau.
- **Blokir:** Siap

### MT-T0.7-01 — Pasang `spatie/laravel-permission`

- **Tiket induk:** T0.7
- **Requirement / TC:** ACCESS-01
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.2 (aturan instalasi); [`05-backend-schema.md`](../05-backend-schema.md) §2
- **Pekerjaan:**
  1. `composer require spatie/laravel-permission` (tanpa constraint manual). Bila Composer menolak karena tidak kompatibel: **berhenti dan laporkan**, jangan `--ignore-platform-reqs`.
  2. Publish migration/config seperlunya; migration paket tidak diubah.
  3. Jalankan test.
- **File boleh diubah/dibuat:** `composer.json`, `composer.lock`, config & migration hasil publish paket
- **Bergantung pada:** MT-T0.6-01
- **Bukti selesai:** Composer sukses tanpa memaksa platform; `php artisan test` hijau; versi terpasang dicatat untuk MT-T0.8-01.
- **Blokir:** Siap

### MT-T0.7-02 — Pasang `spatie/laravel-activitylog`

- **Tiket induk:** T0.7
- **Requirement / TC:** OPS-05
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.2; [`05-backend-schema.md`](../05-backend-schema.md) §2
- **Pekerjaan:** sama dengan MT-T0.7-01 untuk paket `spatie/laravel-activitylog`.
- **File boleh diubah/dibuat:** `composer.json`, `composer.lock`, config & migration hasil publish paket
- **Bergantung pada:** MT-T0.7-01
- **Bukti selesai:** Composer sukses tanpa memaksa platform; `php artisan test` hijau; versi dicatat.
- **Blokir:** Siap

### MT-T0.7-03 — Pasang `spatie/laravel-medialibrary`

- **Tiket induk:** T0.7
- **Requirement / TC:** FILE-04
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.2; [`05-backend-schema.md`](../05-backend-schema.md) §2, §4.8.9
- **Pekerjaan:** sama dengan MT-T0.7-01 untuk paket `spatie/laravel-medialibrary`. Disk `medical` dikerjakan di T6.7, bukan di sini.
- **File boleh diubah/dibuat:** `composer.json`, `composer.lock`, config & migration hasil publish paket
- **Bergantung pada:** MT-T0.7-02
- **Bukti selesai:** Composer sukses tanpa memaksa platform; `php artisan test` hijau; versi dicatat.
- **Blokir:** Siap

### MT-T0.7-04 — Pasang `maatwebsite/excel`

- **Tiket induk:** T0.7
- **Requirement / TC:** REPORT-06
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.2
- **Pekerjaan:** sama dengan MT-T0.7-01 untuk paket `maatwebsite/excel`.
- **File boleh diubah/dibuat:** `composer.json`, `composer.lock`, config hasil publish paket (bila perlu)
- **Bergantung pada:** MT-T0.7-03
- **Bukti selesai:** Composer sukses tanpa memaksa platform; `php artisan test` hijau; versi dicatat.
- **Blokir:** Siap

### MT-T0.7-05 — Pasang `barryvdh/laravel-dompdf`

- **Tiket induk:** T0.7
- **Requirement / TC:** REPORT-06, ODONTO-09
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.2
- **Pekerjaan:** sama dengan MT-T0.7-01 untuk paket `barryvdh/laravel-dompdf`.
- **File boleh diubah/dibuat:** `composer.json`, `composer.lock`, config hasil publish paket (bila perlu)
- **Bergantung pada:** MT-T0.7-04
- **Bukti selesai:** Composer sukses tanpa memaksa platform; `php artisan test` hijau; versi dicatat.
- **Blokir:** Siap

> **MT-T0.7-06 — dihapus (D-26).** Nomor tidak dipakai ulang.

### MT-T0.8-01 — Isi versi terkunci dan catat hasil VERIFIKASI scaffold

- **Tiket induk:** T0.8
- **Requirement / TC:** OQ-15
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.4, §3 (chisel), §4 (`composer run dev`); [`06-code-style.md`](../06-code-style.md) B1 (`strict_types`); [`08-testing.md`](../08-testing.md) §2.1
- **Pekerjaan:**
  1. Isi tabel `02-trd.md` §2.4 dari `composer.lock` / `package-lock.json`.
  2. Catat hasil VERIFIKASI di dokumen terkait:
     - `strict_types` di file PHP kit → `06-code-style.md` B1;
     - isi `phpunit.xml` kit → `08-testing.md` §2.1 (bila belum di MT-T0.4-01);
     - cara pakai chisel → `02-trd.md` §3;
     - isi proses `composer run dev` → `02-trd.md` §4.
  3. Bila `composer run dev` belum menjalankan scheduler: TRD §4 menyuruh menambahkannya ke skrip `dev` + catat di decision log. Karena itu usulan baru, laporkan ke orchestrator dulu sebelum mengubah `composer.json`.
- **File boleh diubah/dibuat:** `02-trd.md`, `06-code-style.md` B1, `08-testing.md` §2.1
- **Bergantung pada:** MT-T0.7-05
- **Bukti selesai:** tabel §2.4 terisi (tidak ada lagi "_(isi saat scaffold)_" / "_(isi saat instalasi)_" untuk paket yang sudah terpasang); setiap VERIFIKASI di atas punya hasil tertulis.
- **Blokir:** Siap

### MT-T0.9-01 — Hapus appearance, toggle tema, blok `.dark`, dan kelas `dark:`

- **Tiket induk:** T0.9
- **Requirement / TC:** D-17
- **Baca dulu:** [`design/02-design-tokens.md`](../design/02-design-tokens.md) §1, §12 butir 2; [`02-trd.md`](../02-trd.md) §3 (baris Tampilan); [`design/06-screens.md`](../design/06-screens.md) §6
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Feature test bahwa route `appearance` kit tidak ada lagi (404) dan tidak ada prop/tema gelap; catat perintah bukti `grep -r "dark:" resources/js` (harus kosong). Jalankan → merah.
  2. Hapus halaman `settings/appearance`, toggle tema, blok `.dark` di CSS, dan semua kelas `dark:` di komponen kit, beserta route & test terkait.
- **File boleh diubah/dibuat:** `resources/css/app.css`, `resources/js/**`, route & test appearance kit, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.8-01
- **Bukti selesai:** test sempat merah lalu hijau; `grep -r "dark:" resources/js` kosong; tidak ada blok `.dark` di `resources/css/app.css`; F2 hijau.
- **Blokir:** Siap

### MT-T0.9-02 — Isi token warna, radius, dan bayangan di `app.css`

- **Tiket induk:** T0.9
- **Requirement / TC:** DL-47
- **Baca dulu:** [`design/02-design-tokens.md`](../design/02-design-tokens.md) §2–§5, §7.3, §8, §12; [`../../DESIGN.md`](../../DESIGN.md)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test token (`tests/Browser/DesignTokenTest.php`, nama ikuti 08 §3) di halaman login — warna latar halaman = nilai `--background`, warna tombol utama = `--primary`, radius kartu = token radius; nilai harapan diambil dari tabel `design/02-design-tokens.md`, bukan dari `app.css`. Jalankan → merah.
  2. Ganti nilai `:root` dengan token §2–§5 memakai nama shadcn bila ada padanannya (daftar di §12 butir 1).
  3. Token tambahan (`--brand-pink`, `--primary-soft`, `--info-soft`, dst.) didaftarkan di `@theme` agar menjadi kelas Tailwind.
  4. Set `--radius: 10px`; cek rumus turunan radius kit [VERIFIKASI]; tambahkan `--shadow-float`.
  5. Cek format warna kit (hex/oklch) [VERIFIKASI]; bila dikonversi ke oklch, cek ulang kontras terhadap hex di design/02.
  6. Catat hasil VERIFIKASI (rumus radius, format warna) di `design/02-design-tokens.md`.
- **File boleh diubah/dibuat:** `resources/css/app.css`, `design/02-design-tokens.md` (hasil VERIFIKASI), test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.9-01
- **Bukti selesai:** test sempat merah lalu hijau; tidak ada hex mentah di `resources/js` (grep); token ada di `app.css`; F2 hijau.
- **Blokir:** Siap

### MT-T0.9-03 — Font Plus Jakarta Sans dan uji `tabular-nums`

- **Tiket induk:** T0.9
- **Requirement / TC:** DL-46, DL-52
- **Baca dulu:** [`design/02-design-tokens.md`](../design/02-design-tokens.md) §6.1, §12 butir 4; [`02-trd.md`](../02-trd.md) §2.2 (baris `@fontsource-variable/plus-jakarta-sans`), §2.4
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: tambah ke `tests/Browser/DesignTokenTest.php` — `font-family` teks halaman memuat Plus Jakarta Sans dan angka `tabular-nums` punya lebar sama (uji yang disebut `design/02` [DL-46]). Jalankan → merah.
  2. Pasang paket npm `@fontsource-variable/plus-jakarta-sans`; import sekali di entry CSS/TS; daftarkan sebagai `--font-sans`.
  3. Cek font bawaan kit lalu hapus pemuatannya agar tidak ada dua font.
  4. Uji `tabular-nums`: bandingkan lebar "111" dan "888" [VERIFIKASI].
  5. Bila `tabular-nums` tidak bekerja: ganti ke Inter (`@fontsource-variable/inter`) dan perbarui design/02 §6.1 + DL-46, lalu laporkan.
  6. Catat versi paket font di `02-trd.md` §2.4.
- **File boleh diubah/dibuat:** `package.json`, `package-lock.json`, `resources/css/app.css` / entry TS, `design/02-design-tokens.md` §6.1, `02-trd.md` §2.4, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.9-02
- **Bukti selesai:** test sempat merah lalu hijau; hasil uji lebar digit dilaporkan (angka lebar "111" vs "888"); hanya satu font dimuat; F2 hijau.
- **Blokir:** Siap

### MT-T0.9-04 — `<Toaster />` dan flash `toast` empat jenis

- **Tiket induk:** T0.9
- **Requirement / TC:** DL-48
- **Baca dulu:** [`design/04-components.md`](../design/04-components.md) §9; [`03-system-design.md`](../03-system-design.md) §3 butir 4; [`06-code-style.md`](../06-code-style.md) C3; [`08-testing.md`](../08-testing.md) §5A (baris flash toast)
- **Pekerjaan:**
  1. Tulis `tests/Feature/Ui/FlashToastTest.php`: flash `toast` 4 jenis (`success|info|warning|error`) terkirim ke props.
  2. Cek mekanisme flash kit dan hook `use-flash-toast` [VERIFIKASI]; perluas ke 4 jenis (`type`, `message`, opsional `description`).
  3. Pasang `<Toaster />` sekali di layout akar dengan konfigurasi design/04 §9.1 (top-right, maks 3, `closeButton`, tanpa `richColors`, warna dari token, durasi per jenis, error tidak hilang otomatis).
  4. Cek perilaku Sonner versi terpasang (layar sempit, `aria-live`) [VERIFIKASI].
  5. Catat hasil VERIFIKASI: bentuk flash → `03-system-design.md` §3; perilaku Sonner → `design/04-components.md` §9.
- **File boleh diubah/dibuat:** `HandleInertiaRequests` (bila perlu), hook `use-flash-toast`, layout akar, `tests/Feature/Ui/FlashToastTest.php`, `03-system-design.md` §3, `design/04-components.md` §9
- **Bergantung pada:** MT-T0.9-03
- **Bukti selesai:** test sempat merah lalu hijau; `FlashToastTest` lulus (flash 4 jenis terkirim ke props); F2 hijau.
- **Blokir:** Siap

### MT-T0.9-05 — Varian `tone` di `ui/badge`

- **Tiket induk:** T0.9
- **Requirement / TC:** D-37; PRD §11.5 (status berupa teks)
- **Baca dulu:** [`design/04-components.md`](../design/04-components.md) §5 (tabel tone); [`06-code-style.md`](../06-code-style.md) C2, C6
- **Pekerjaan:**
  1. Tulis test lebih dulu dengan Vitest [08 §0, D-37]: `resources/js/components/ui/badge.test.tsx` — setiap `tone` (`neutral`, `info`, `success`, `warning`, `danger`, `brand`, `brand-solid`) merender teks label dan kelas token sesuai `design/04` §5; tone tidak dikenal ditolak tipe. Jalankan → merah.
  2. Tambahkan varian `tone` (`neutral`, `info`, `success`, `warning`, `danger`, `brand`, `brand-solid`) lewat `cva` di `ui/badge` yang sudah ada; ekspor tipe `BadgeTone`.
  3. Hanya kelas token, tanpa hex.
- **File boleh diubah/dibuat:** `resources/js/components/ui/badge.tsx`, `resources/js/components/ui/badge.test.tsx`
- **Bergantung pada:** MT-T0.9-04
- **Bukti selesai:** test sempat merah lalu hijau; `npm run test` hijau; `npm run check` dan `npm run types:check` bersih; F2 hijau.
- **Blokir:** Siap

### MT-T0.9-06 — Kerangka aplikasi: sidebar bisa diciutkan dan top bar

- **Tiket induk:** T0.9
- **Requirement / TC:** D-16; NFR-01
- **Baca dulu:** [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §1, §2, §4, §8; [`design/02-design-tokens.md`](../design/02-design-tokens.md) §7, §9
- **Pekerjaan:**
  1. Cek API ukuran layar Pest Browser [VERIFIKASI], lalu tulis test lebih dulu [08 §0]: Browser test kerangka aplikasi (`tests/Browser/AppShellTest.php`, nama ikuti 08 §3): sidebar ikon + tulisan bisa diciutkan/dibuka dengan keyboard, top bar tampil; dan `tests/Browser/ResponsiveLayoutTest.php`: login dan dashboard kosong di 390, 768, 1440px tanpa scroll horizontal (lebar dokumen ≤ lebar layar), fokus keyboard terlihat. Jalankan → merah.
  2. Cek nama layout sidebar kit (`AppSidebarLayout`) [VERIFIKASI nama file] dan perilaku sheet/cookie sidebar shadcn [VERIFIKASI].
  3. Ubah layout menjadi kerangka aplikasi design/03 §2: sidebar 248px ikon + tulisan, bisa diciutkan ke 72px (tooltip + `aria-label` saat ciut), latar `--background`, item aktif sesuai §2.1; top bar 64px (logo + menu user). Di <1024px sidebar menjadi sheet dari kiri (§4).
  4. Isi menu per role mengikuti §2.1; item yang belum punya halaman jangan ditampilkan (halaman dibuat di tiket masing-masing).
  5. Lonceng notifikasi dikerjakan di T5.6 (MT-T5.6-02); jangan membuat lonceng tiruan di sini.
  6. Set `<html lang="id">`.
  7. Catat hasil VERIFIKASI nama layout di `design/03-layout-navigation.md`.
- **File boleh diubah/dibuat:** layout kit di `resources/js/layouts/**`, komponen sidebar/top bar, view akar Blade, `design/03-layout-navigation.md`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.9-05
- **Bukti selesai:** test sempat merah lalu hijau; dashboard kosong tampil di kerangka baru; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T0.9-07 — Kerangka pasien ponsel (bottom nav) dan kerangka auth

- **Tiket induk:** T0.9
- **Requirement / TC:** DL-49; NFR-01
- **Baca dulu:** [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §1, §3, §8; [`design/06-screens.md`](../design/06-screens.md) §1 (kerangka auth)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test kerangka pasien & auth (`tests/Browser/PatientShellTest.php`, nama ikuti 08 §3): bottom nav tampil di 390px dan 768px, hilang di ≥ 1024px (design/03 §1, §3; DL-49 — dikoreksi D-47); kerangka auth berupa kartu di tengah. Jalankan → merah. Catatan D-47: kerangka pasien belum dipasang ke halaman mana pun, jadi bagian pasien diuji Vitest dan asersi browser bottom nav dipindah ke MT-T1.9-02.
  2. Kerangka pasien <1024px: top bar 56px + bottom nav 5 tujuan (Beranda, Daftar, Keluarga, Riwayat, Akun) dengan aturan aktif, target sentuh, dan safe-area (§3).
  3. Kerangka auth: kartu putih 440px di tengah layar mint, logo + nama klinik (design/06 §1), memakai layout auth kit dengan token baru.
  4. Tujuan bottom nav yang halamannya belum ada: ikuti aturan yang sama dengan MT-T0.9-06 butir 3 (tanyakan ke orchestrator bila ragu).
- **File boleh diubah/dibuat:** layout pasien & auth di `resources/js/layouts/**`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T0.9-06
- **Bukti selesai:** test sempat merah lalu hijau; halaman login kit tampil di kerangka auth baru; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T0.9-08 — Verifikasi browser test fondasi tampilan (390/768/1440, fokus keyboard)

- **Tiket induk:** T0.9
- **Requirement / TC:** NFR-01; design/07 §5
- **Baca dulu:** [`08-testing.md`](../08-testing.md) §5A (baris scroll horizontal); [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §5; [`09-implementation-plan.md`](../09-implementation-plan.md) M0 baris T0.9 (kolom Selesai bila)
- **Pekerjaan:**
  1. Microtask verifikasi saja (tanpa kode tampilan baru): jalankan `AppShellTest`, `PatientShellTest`, `ResponsiveLayoutTest`, `DesignTokenTest`, `FlashToastTest` dari MT-T0.9-02..07 dan laporkan keluarannya.
  2. Catat hasil VERIFIKASI API ukuran layar Pest Browser (dari MT-T0.9-06) di `08-testing.md` §5A.
  3. Bila ada kekurangan, jangan diperbaiki di sini — laporkan ke orchestrator sebagai microtask perbaikan (test-first).
- **File boleh diubah/dibuat:** `08-testing.md` §5A
- **Bergantung pada:** MT-T0.9-07
- **Bukti selesai:** semua browser test fondasi lulus; `FlashToastTest` tetap lulus; `grep -r "dark:" resources/js` kosong; F2 hijau.
- **Blokir:** Siap
