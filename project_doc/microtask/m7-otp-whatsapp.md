# M7 — OTP WhatsApp (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M7 (PRD tahap C; dikerjakan setelah M6 [D-36]). Requirement milestone: AUTH-10, AUTH-11, AUTH-14 (reset), OPS-01..04, OPS-08. Aturan umum dan format: [`README.md`](README.md).

Catatan urutan:

- **M7 dikerjakan setelah M6 selesai, tidak paralel dan tidak dipindah lebih awal** [D-36]. Alasan: halaman yang dibutuhkan harus selesai dulu — T7.4 memakai area admin (T2.2), T7.5 memakai `staff/patients/show` (T4.10), `admin/users` (T2.2), dan tabel `notifications` (T3.4) [D-24, D-28].
- Indeks README menempatkan M7 setelah M6 dan sebelum M8 (M8 bergantung pada M7).
- Microtask yang menyentuh `whatsapp-service/` wajib menjalankan juga `npm --prefix whatsapp-service run typecheck` (F2) dan `npm --prefix whatsapp-service test`.

---

### MT-T7.1-01 — Kerangka `whatsapp-service/`: package, tsconfig, signature HMAC, masking

- **Tiket induk:** T7.1
- **Requirement / TC:** OPS-01; D-03, DL-22, DL-23, D-36
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.3; [`03-system-design.md`](../03-system-design.md) §8 (keamanan + struktur folder); [`06-code-style.md`](../06-code-style.md) Bagian D; [`08-testing.md`](../08-testing.md) §5 (baris HMAC), §6
- **Pekerjaan:**
  1. Persiapan alat (bukan kode fitur): `package.json` (`"type": "module"`, script `start`, `typecheck`, `test`), dependensi `@whiskeysockets/baileys` **`7.0.0-rc14` exact** (tanpa `^`) dan `qrcode`; devDependencies `typescript` dan `@types/node` [D-36, `02-trd.md` §2.3]; `tsconfig.json` strict, `noEmit`, `erasableSyntaxOnly`; `.env.example` (`PORT`, `WHATSAPP_SERVICE_SECRET`).
  2. Cek perilaku type stripping Node 24 dan `engines`/dependensi Baileys saat install [VERIFIKASI]; catat di `02-trd.md` §2.3 (termasuk versi `qrcode`, `typescript`, `@types/node` yang terpasang).
  3. Tulis `whatsapp-service/test/signature.test.ts` dan `whatsapp-service/test/mask-phone.test.ts` (`6281234567890` → `6281****7890`) lebih dulu dan jalankan → merah (`node --test`): signature benar diterima; salah atau selisih waktu > 300 dtk ditolak (`crypto.timingSafeEqual`).
  4. Buat `src/signature.ts` dan `src/mask-phone.ts` (`6281****7890`).
- **File boleh diubah/dibuat:** `whatsapp-service/{package.json,package-lock.json,tsconfig.json,.env.example}`, `whatsapp-service/src/{signature,mask-phone}.ts`, `whatsapp-service/test/*`, `02-trd.md` §2.3
- **Bergantung pada:** MT-T6.11-01
- **Bukti selesai:** test sempat merah lalu hijau; `npm --prefix whatsapp-service test` hijau (signature); `npm --prefix whatsapp-service run typecheck` bersih; F2 hijau.
- **Blokir:** Siap

### MT-T7.1-02 — `server.ts` 3 endpoint + idempotensi + koneksi Baileys

- **Tiket induk:** T7.1
- **Requirement / TC:** OPS-01, OPS-02, OPS-04; DL-23
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §8 (tabel endpoint, keamanan); [`01-prd.md`](../01-prd.md) §10.5; [`07-security.md`](../07-security.md) §8 (folder sesi Baileys)
- **Pekerjaan:**
  1. Tulis test routing (`node --test`): `POST /internal/messages/send-otp`, `GET /internal/health`, `GET /internal/pairing-qr`; tanpa signature valid ditolak; `request_id` sama tidak mengirim pesan kedua (Map in-memory, TTL 10 menit).
  2. `src/server.ts` dengan `node:http`, listen `127.0.0.1:3001`, menolak start bila secret kosong; `src/whatsapp-connection.ts` (inisialisasi Baileys, status `connected/disconnected/needs_pairing`, QR terakhir); `GET /internal/pairing-qr` mengembalikan QR sebagai data URL PNG yang dibuat dengan paket `qrcode` (`03-system-design.md` §8) [D-36]; sesi di `whatsapp-service/storage/auth/` (permission 700).
  3. Log tidak pernah mencetak isi pesan atau nomor lengkap.
- **File boleh diubah/dibuat:** `whatsapp-service/src/{server,whatsapp-connection}.ts`, `whatsapp-service/test/*`
- **Bergantung pada:** MT-T7.1-01
- **Bukti selesai:** test sempat merah lalu hijau; `npm --prefix whatsapp-service test` hijau (signature & routing); typecheck bersih; F2 hijau.
- **Blokir:** Siap

### MT-T7.2-01 — Migration `otp_challenges` dan `whatsapp_delivery_attempts` + model

- **Tiket induk:** T7.2
- **Requirement / TC:** AUTH-11, OPS-03; DL-28
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.10; [`04-erd.md`](../04-erd.md) §1
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration dua tabel persis schema (index `(phone, created_at)`, `reset_token_hash`; unique `(request_id, attempt_number)`).
  3. Model + cast (`OtpStatus`, `WhatsappDeliveryState`) + factory.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{OtpChallenge,WhatsappDeliveryAttempt}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T7.1-02
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T7.2-02 — `WhatsappServiceClient` (HTTP + HMAC)

- **Tiket induk:** T7.2
- **Requirement / TC:** OPS-01, OPS-03
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (`Integrations/WhatsappServiceClient`), §8; [`02-trd.md`](../02-trd.md) §5 (`WHATSAPP_SERVICE_URL`, `WHATSAPP_SERVICE_SECRET`); [`06-code-style.md`](../06-code-style.md) A6 (exception integrasi), B11; [`08-testing.md`](../08-testing.md) §2.1 (`Http::fake`)
- **Pekerjaan:**
  1. Tulis test Feature dengan `Http::fake()`: header `X-Timestamp` dan `X-Signature` benar; respons `accepted_by_client`, `failed`, `connection_disconnected` dipetakan; gagal koneksi melempar exception spesifik (mis. `WhatsappServiceUnavailable`).
  2. Buat `App\Integrations\WhatsappServiceClient`; nilai env dibaca hanya dari file `config/*.php`.
- **File boleh diubah/dibuat:** `app/Integrations/WhatsappServiceClient.php`, file config terkait, `.env.example` (nama variabel saja), test terkait
- **Bergantung pada:** MT-T7.2-01
- **Bukti selesai:** test sempat merah lalu hijau; test `Http::fake` lulus; F2 hijau.
- **Blokir:** Siap

### MT-T7.3-01 — Minta OTP (respons netral, rate limit, jeda 60 dtk) + job kirim dengan retry

- **Tiket induk:** T7.3
- **Requirement / TC:** AUTH-10, AUTH-11, OPS-03; TC-32, TC-33 (bagian kirim ulang); DL-28, DL-34
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.6; [`07-security.md`](../07-security.md) §3; [`06-code-style.md`](../06-code-style.md) B12; [`08-testing.md`](../08-testing.md) §4 baris TC-32, TC-33, §5 (baris OTP)
- **Pekerjaan:**
  1. Tulis `tests/Feature/Otp/PasswordResetOtpTest.php` (bagian minta OTP: respons sama untuk nomor terdaftar/tidak; RateLimiter `otp-request` 5/jam per nomor & IP; kirim ulang < 60 dtk ditolak; challenge lama → `expired`; OTP 6 digit tersimpan hash saja) dan `tests/Feature/Otp/SendPasswordResetOtpJobTest.php` (retry maks 2 hanya untuk kegagalan sementara, backoff 10/30 dtk; `needs_pairing` tidak di-retry; `whatsapp_delivery_attempts` tanpa kode OTP).
  2. Buat Action `RequestPasswordResetOtp`, Job `SendPasswordResetOtp` (`ShouldBeEncrypted`, `tries = 3`, queue `otp`), `OtpPasswordResetController` (minta OTP).
- **File boleh diubah/dibuat:** `app/Actions/Otp/RequestPasswordResetOtp.php`, `app/Jobs/SendPasswordResetOtp.php`, `app/Http/Controllers/Auth/OtpPasswordResetController.php`, `app/Providers/*` (rate limiter), `routes/web.php`, test terkait
- **Bergantung pada:** MT-T7.2-02
- **Bukti selesai:** test sempat merah lalu hijau; test bagian minta OTP + `SendPasswordResetOtpJobTest` lulus (TC-32 bagian retry); F2 hijau.
- **Blokir:** Siap

### MT-T7.3-02 — Verifikasi OTP dan reset password dengan token

- **Tiket induk:** T7.3
- **Requirement / TC:** AUTH-10, AUTH-11, AUTH-14; TC-33
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.6 (verify-otp, reset-password); [`07-security.md`](../07-security.md) §2 (baris Sesi), §3 (token reset), §7 (`auth`)
- **Pekerjaan:**
  1. Lengkapi `PasswordResetOtpTest`: OTP kedaluwarsa ditolak; percobaan ke-6 ditolak (`locked`); verifikasi benar → token reset 64 hex (SHA-256, 15 menit, sekali pakai); reset menyimpan hash password, status `used`, merotasi sesi (`InvalidateOtherSessions`), audit `auth` tanpa OTP/token; OTP tidak ada di `activity_log`.
  2. Buat Action `VerifyPasswordResetOtp`, `ResetPasswordWithToken` + route.
- **File boleh diubah/dibuat:** `app/Actions/Otp/{VerifyPasswordResetOtp,ResetPasswordWithToken}.php`, `app/Http/Controllers/Auth/OtpPasswordResetController.php`, `routes/web.php`, test terkait
- **Bergantung pada:** MT-T7.3-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-33 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T7.3-03 — Halaman `auth/forgot-password`, `auth/verify-otp`, `auth/reset-password`

- **Tiket induk:** T7.3
- **Requirement / TC:** AUTH-10; OPS-08
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §1 baris `auth/forgot-password`, `auth/verify-otp`, `auth/reset-password`; [`design/04-components.md`](../design/04-components.md) §2.1 (input OTP); [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §3 (nomor tersamar)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tiga halaman di kerangka auth sesuai design/06 (pesan netral, input OTP satu field `autocomplete="one-time-code"`, hitung mundur kirim ulang, sisa percobaan, alert terkunci/kedaluwarsa + "Minta kode baru").
  3. Service WhatsApp mati → alert warning "Pengiriman kode sedang bermasalah. Hubungi asisten klinik." (OPS-08).
  4. Tambahkan link "Lupa password?" di `auth/login` (lanjutan MT-T1.6-02).
- **File boleh diubah/dibuat:** `resources/js/pages/auth/{forgot-password,verify-otp,reset-password,login}.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T7.3-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T7.4-01 — Halaman Superadmin status koneksi & QR pairing

- **Tiket induk:** T7.4
- **Requirement / TC:** OPS-02, OPS-04; TC-32; D-36
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/whatsapp`; [`03-system-design.md`](../03-system-design.md) §2.2 (`Admin/WhatsappConnectionController`), §8 (`/internal/health`, `/internal/pairing-qr`); [`11-glossary.md`](../11-glossary.md) §5 (`WhatsappConnectionState`, `WhatsappDeliveryState`); [`design/04-components.md`](../design/04-components.md) §5.2; [`08-testing.md`](../08-testing.md) §4 baris TC-32
- **Pekerjaan:**
  1. Tulis `tests/Feature/Admin/WhatsappConnectionTest.php` (`Http::fake`): hanya `whatsapp.manage`; status terputus/perlu pairing tampil; QR diteruskan hanya ke halaman ini; tanpa isi OTP dan nomor penuh. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Controller + halaman `admin/whatsapp`: kartu status (badge `WhatsappConnectionState`: Terhubung/Terputus/Perlu pairing), gambar QR (data URL dari service) + langkah bila perlu pairing, tabel pengiriman terakhir dengan label D-20; tombol "Pairing ulang".
- **File boleh diubah/dibuat:** `app/Http/Controllers/Admin/WhatsappConnectionController.php`, `routes/admin.php`, `resources/js/pages/admin/whatsapp*`, `tests/Feature/Admin/WhatsappConnectionTest.php`, `tests/Browser/*`
- **Perluasan D-202 (keputusan user 13 Nov 2026):** tombol "Pairing ulang" = **paksa pairing ulang** yang benar-benar memutus sesi lama dan membuat QR baru. Bagian backend (A) kini juga mencakup: `whatsapp-service/src/{server,whatsapp-connection}.ts` + `test/*` (endpoint `POST /internal/pairing/reset`), `app/Integrations/{WhatsappServiceClient,WhatsappServiceUnavailable}.php`, `config/services.php` (`reset_timeout`), `app/Actions/Admin/ResetWhatsappPairing.php`, `app/Http/Resources/WhatsappDeliveryAttemptResource.php`, `app/Support/PhoneNumber.php` (`mask`), `lang/id/whatsapp.php`, route `POST /admin/whatsapp/pairing-reset`, audit log `whatsapp`. Nomor pengirim dan "terakhir aktif" ditunda (service belum menyediakan). Kontrak untuk bagian B: `03-system-design.md` §2.2 "Kontrak halaman status WhatsApp dan pairing ulang".
- **Bergantung pada:** MT-T7.3-03
- **Bukti selesai:** test sempat merah lalu hijau; `WhatsappConnectionTest` lulus (TC-32 bagian status); F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T7.5-01 — Reset password manual: kode reset, verifikasi, password baru (backend)

- **Tiket induk:** T7.5
- **Requirement / TC:** AUTH-14; TC-34; D-24 (mengganti DL-39; menjawab OQ-02), D-36
- **Baca dulu:** [`07-security.md`](../07-security.md) §2.2 (baris Reset password manual), §3a, §7 (`auth`); [`01-prd.md`](../01-prd.md) §12.3; [`03-system-design.md`](../03-system-design.md) §5.6 (butir Reset manual + rincian token), §9 (`ManualPasswordResetIssued`); [`05-backend-schema.md`](../05-backend-schema.md) §4.10a, §4.12; [`11-glossary.md`](../11-glossary.md) §2, §4 (`patients.manage`, `users.manage`); [`08-testing.md`](../08-testing.md) §0, §4 baris TC-34, §5
- **Pekerjaan:**
  1. Tulis `tests/Feature/Auth/ManualPasswordResetTest.php` dari spesifikasi (bukan dari kode), lalu jalankan → merah:
     - dokter/asisten (`patients.manage`, pasien dalam scope) dan Superadmin bisa membuat kode reset untuk akun pasien; akun dokter/asisten hanya oleh Superadmin (dokter/asisten mencoba → ditolak); Superadmin bisa semua akun; (diganti D-220 butir 1 dan D-221: pemegang `users.manage` boleh mereset akun lain selain akun sendiri, termasuk Admin, Dokter, Asisten, dan Pasien; Superadmin hanya boleh disentuh Superadmin lain dan Superadmin utama tidak pernah boleh disentuh; D-204 butir 2 diganti)
     - isian "cara verifikasi" + "alasan" wajib (kosong → 422) untuk **semua** pelaku; keduanya tercatat di activitylog `auth` tanpa kode;
     - kode 8 karakter dari alfabet tanpa karakter mirip; tersimpan SHA-256 di `manual_password_resets`; kode asli hanya ada di respons pembuatan (flash), tidak di DB/log/activitylog/notifikasi;
     - kode baru membatalkan kode lama yang belum dipakai (`revoked_at`);
     - HP + kode benar → diarahkan ke `auth/reset-password` dan boleh membuat password baru; lebih dari `config('clinic.manual_reset_code_requests_per_minute')` (5) percobaan per menit per IP + nomor → ditolak rate limit; kode salah menaikkan `attempt_count`, percobaan ke-6 ditolak; lewat 15 menit ditolak; kode yang sudah dipakai ditolak; semua pesan gagal netral;
     - password baru tersimpan hash, `used_at` terisi, sesi lain dihapus, activitylog `auth`;
     - notifikasi `ManualPasswordResetIssued` ke pemilik akun saat kode dibuat.
  2. Migration `manual_password_resets` persis schema §4.10a + model `ManualPasswordReset` + factory.
  3. Action `IssueManualPasswordReset`, `VerifyManualResetCode`, `ResetPasswordWithManualCode`; controller `Staff/PatientPasswordResetController`, `Admin/UserPasswordResetController`, `Auth/ManualResetCodeController`; FormRequest + Policy; RateLimiter `manual-reset-code` (nilai `config('clinic.manual_reset_code_requests_per_minute')`); notifikasi `ManualPasswordResetIssued` (tanpa kode). Nilai dari `config('clinic.manual_reset_valid_minutes')` dan `config('clinic.manual_reset_max_attempts')`. Tanpa config pengunci [D-24].
  4. Tidak ada SOP; jangan membuat daftar pilihan metode verifikasi — isian berupa teks bebas singkat [D-24].
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/ManualPasswordReset.php`, `database/factories/*`, `app/Actions/Auth/{IssueManualPasswordReset,VerifyManualResetCode,ResetPasswordWithManualCode}.php`, `app/Http/Controllers/Staff/PatientPasswordResetController.php`, `app/Http/Controllers/Admin/UserPasswordResetController.php`, `app/Http/Controllers/Auth/ManualResetCodeController.php`, `app/Http/Requests/*`, `app/Policies/*`, `app/Notifications/ManualPasswordResetIssued.php`, `app/Providers/*` (rate limiter), `routes/{web,staff,admin}.php`, `tests/Feature/Auth/ManualPasswordResetTest.php`
- **Bergantung pada:** MT-T7.4-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-34 lulus; F2 hijau.
- **Blokir:** Siap (OQ-02 terjawab D-24; token D-36)

### MT-T7.5-02 — Halaman `auth/reset-code` + dialog kode reset di `staff/patients/show` dan `admin/users`

- **Tiket induk:** T7.5
- **Requirement / TC:** AUTH-14; TC-34 (tampilan); D-24, D-36
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §1 baris `auth/forgot-password`, `auth/reset-code`, `auth/reset-password`; §4 baris `staff/patients/show`; §5 baris `admin/users`; §4 baris `staff/assistants/index` (pola dialog kode sekali tampil); [`design/04-components.md`](../design/04-components.md) §2, §8.1; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §2, §4, §5
- **Pekerjaan:**
  1. Tulis test Feature halaman (render komponen `auth/reset-code`; props `auth/reset-password` tidak memuat kode) lebih dulu. Test yang sudah ada dari MT-T7.5-01 hanya boleh **ditambah**, harapannya tidak diubah [08 §0]. Jalankan → merah. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Halaman `auth/reset-code` di kerangka auth (Nomor HP + Kode reset, pesan netral, alert rate limit); link "Punya kode reset dari klinik?" di `auth/forgot-password`; `auth/reset-password` dipakai ulang untuk alur ini.
  3. Item "Reset password" di menu "Lainnya" `staff/patients/show` (hanya untuk pasien yang punya akun) dan menu baris "Reset password" di `admin/users` (semua akun): dialog dua isian wajib → setelah berhasil, dialog menampilkan kode sekali (24px `tabular-nums`, tombol "Salin", "Berlaku 15 menit, sekali pakai. Serahkan langsung ke pemilik akun.", "Kode hanya ditampilkan sekali").
- **File boleh diubah/dibuat:** `resources/js/pages/auth/{reset-code,forgot-password,reset-password}.tsx`, `resources/js/pages/staff/patients/show.tsx`, `resources/js/pages/admin/users*`, komponen terkait, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T7.5-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T7.6-01 — Perintah `app:whatsapp-setup` (kunci bersama WhatsApp)

- **Tiket induk:** T7.6
- **Requirement / TC:** OPS-01; DL-58, DL-23
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §2.3, §4, §5 (baris `WHATSAPP_SERVICE_*`); [`03-system-design.md`](../03-system-design.md) §8; [`07-security.md`](../07-security.md) §8 dan baris secret acak per lingkungan; [`06-code-style.md`](../06-code-style.md); `app/Console/Commands/CreateSuperadminCommand.php` (pola command); `config/services.php`; `.env.example`; `whatsapp-service/.env.example`, `whatsapp-service/package.json` (`--env-file-if-exists=.env`)
- **Pekerjaan:**
  1. Tulis `tests/Feature/Console/WhatsappSetupCommandTest.php` lebih dulu (folder sementara; `.env` asli tidak pernah disentuh) → merah: kedua file berisi `WHATSAPP_SERVICE_SECRET` yang sama, 64 hex; baris lain utuh; output tidak memuat kunci; `whatsapp-service/.env` dibuat dari `.env.example`-nya bila belum ada; menolak bila salah satu file sudah berisi kunci kecuali `--force`; `--force` mengganti kunci di kedua file; production meminta konfirmasi.
  2. `app/Console/Commands/WhatsappSetupCommand.php` (`app:whatsapp-setup`, `--force`, `ConfirmableTrait`): kunci `bin2hex(random_bytes(32))`; nilai tidak pernah dicetak, di-log, atau diaudit; pesan selesai meminta menyalakan ulang `composer run dev` dan layanan WhatsApp.
  3. Perbarui `02-trd.md` §4/§5 (langkah sekali jalan) dan `03-system-design.md` §8.
- **File boleh diubah/dibuat:** `app/Console/Commands/WhatsappSetupCommand.php`, `tests/Feature/Console/WhatsappSetupCommandTest.php`, `02-trd.md` §4/§5, `03-system-design.md` §8, `10-decision-log.md`, `08-testing.md` §4
- **Bergantung pada:** MT-T7.5-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; uji manual user (perintah → dua terminal → `/admin/whatsapp` menampilkan QR).
- **Blokir:** Siap (DL-58 Disetujui user)
