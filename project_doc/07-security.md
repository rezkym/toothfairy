# 07 — Security, Privacy & Audit

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026 |
| Sumber | PRD §12, §16.1, ER-3.2; referensi SRS: OWASP ASVS, UU No. 27/2022 (PDP), Permenkes No. 24/2022 — **sebagai baseline kebutuhan, bukan bukti kepatuhan** [PRD §12.6] |
| Aturan | Setiap kontrol di sini wajib punya test (lihat `08-testing.md` §5). Kontrol yang belum diterapkan tidak boleh diklaim ada. |

## 1. Model ancaman ringkas

| Aset | Ancaman utama | Kontrol utama |
|---|---|---|
| Rekam medis, odontogram, lampiran | IDOR, kebocoran lewat serialisasi/ekspor, URL file publik | Policy + scope, API Resource whitelist, disk privat, log unduhan |
| Akun pasien | Pengambilalihan akun (password sementara `12345678`, tanpa verifikasi HP), brute force | Wajib ganti password, menu terkunci, rate limit, audit (R-01 diterima klinik) |
| Akun dokter/asisten baru (buatan Superadmin) | Pengambilalihan akun sebelum login pertama (password sementara `12345678`) [D-35] | Sama dengan akun pasien sementara (§2.1): wajib ganti password, menu terkunci, rate limit, audit |
| Kuota & antrean | Race condition, manipulasi status lewat request langsung | Kunci baris sesi, transisi status di server, Policy |
| OTP | Brute force, enumerasi nomor, kebocoran kode di log | Hash, 5 menit, maks 5 percobaan, respons netral, log tanpa kode |
| WhatsApp service | Akses tidak sah ke API internal, kebocoran sesi Baileys | Bind `127.0.0.1`, HMAC + timestamp, folder sesi privat |
| Data persetujuan | Persetujuan tidak terbukti | `consents` terikat versi teks, waktu, IP |

## 2. Autentikasi [PRD §12.1, AUTH-*]

| Kontrol | Implementasi |
|---|---|
| Identitas login | Nomor HP ternormalisasi (`App\Support\PhoneNumber::normalize`) + password; Fortify `username = phone` [DL-02] |
| Normalisasi HP | Hapus spasi/`-`/`(`/`)`; `+62…` → `62…`; `0…` → `62…`; `8…` → `628…`; hasil harus `^62\d{8,13}$` [DL-14]. Method `public static function normalize(string $phone): string`; input tidak valid melempar `ValidationException::withMessages(['phone' => 'Nomor HP tidak valid. Contoh: 0812 3456 7890.'])` [D-49] |
| Hash password | Bawaan Laravel (cast `hashed`, driver default `bcrypt`) — tidak ada enkripsi reversibel |
| Aturan password | Mengikuti `PasswordValidationRules` kit [KIT]; minimal 8 karakter; password baru **tidak boleh** `12345678` |
| Rate limit login | Limiter bernama `login` dari kit: `Limit::perMinute(5)`, per kombinasi HP **ternormalisasi** + IP; request keenam diblokir sampai 60 detik sejak request pertama. Terverifikasi di MT-T1.6-01 (8 Nov 2026), `LoginTest` [D-60] |
| Sesi | Driver `database`; regenerate session ID saat login; saat reset/ganti password hapus semua baris tabel `sessions` milik user tersebut kecuali sesi yang sedang dipakai (satu Action `InvalidateOtherSessions`) |
| CSRF | Bawaan middleware `web` + Inertia |
| Cookie | `SESSION_SECURE_COOKIE=true` saat HTTPS aktif; `http_only` true, `same_site` `lax` |
| Logout | Fortify logout menghapus sesi |
| Pesan gagal login | Netral: "Nomor HP atau password salah." |

**Hasil VERIFIKASI MT-T1.6-01 (8 Nov 2026):** Fortify 1.41.0 memakai `config('fortify.limiters.login') = 'login'`; route `login.store` otomatis diberi middleware `throttle:login`. Provider kit memang menetapkan 5 request/menit, tetapi sebelumnya key memakai username mentah; sekarang key `PhoneNumber::normalize(phone) + '|' + IP`, sehingga variasi `0…`/`+62…`/`8…`/`62…` berbagi batas. Middleware menghitung request sebelum pipeline autentikasi, sehingga semua request yang mencapai limiter terhitung, bukan hanya password salah. `LoginTest` membuktikan lima kegagalan masih memakai pesan netral, request keenam terkunci walau password benar, sisa 43 detik setelah 17 detik, batas pulih tepat detik ke-60, serta bucket berbeda untuk nomor/IP berbeda. Respons kustom melempar `ValidationException`: error `throttle` dengan pesan `Terlalu banyak percobaan masuk. Coba lagi dalam :seconds detik.` (sisa detik dari middleware), berbeda dari error kredensial `credentials` (D-73; sebelumnya `phone`); form/Inertia menerima redirect + error sesi, JSON menerima 422. Kontrak frontend lengkap di `03-system-design.md` §2.2 [D-60]. Rujukan: [Fortify authentication throttling](https://laravel.com/docs/13.x/fortify#customizing-the-authentication-pipeline), [Laravel rate limiter response](https://laravel.com/docs/13.x/routing#rate-limiting).

**Hasil VERIFIKASI MT-T1.8-01 bagian A (8 Nov 2026, D-66):** settings memakai halaman kit `settings/profile` dan `settings/security`; profil hanya menerima nama maksimal 150 karakter, tanpa email dan tanpa perubahan HP/data pasien/persetujuan/akun lain. Ganti password pengaturan memerlukan password saat ini + password baru berkonfirmasi dan menolak konstanta password sementara. `ChangePassword` memperbarui hash, memanggil `InvalidateOtherSessions`, dan mencatat audit `auth` description `change_password` dengan properties persis `user_id`, `result = success`, `method = settings_password` dalam satu transaksi. Sesi aktif tetap login; sesi akun lain/tamu tidak dihapus. Test settings 33/33 (209 assertion) membuktikan validasi, flash bahasa Indonesia, sesi, audit tanpa kredensial, dan rollback hash/audit ketika invalidasi gagal. F2 akhir lulus: Pest 800/800 (2.750 assertion), Pint, PHPStan 0 error tanpa perubahan batas memori, pemeriksaan frontend/TypeScript, dan Vitest 53/53. Kontrak lengkap bagian B ada di `03-system-design.md` §2.2; React dan Browser test baru belum dikerjakan pada bagian A. `RequirePassword` GET security tetap. **Pembaruan D-73 (MT-T1.10-01):** limiter kit diganti `settings-password`, 6 request/menit per user melalui `clinic.settings_password_changes_per_minute`, lintas IP/sesi dan terpisah dari limiter password sementara. Semua request yang mencapai limiter terhitung. Request ketujuh memakai error form `throttle` (redirect/422 JSON), pesan `Terlalu banyak percobaan mengganti password. Coba lagi dalam :seconds detik.` dengan sisa detik `Retry-After`; tidak mengubah data/sesi/audit saat terkunci. Kontrak lengkap system design §2.2; temuan tertunda D-66 selesai. **Hasil verifikasi MT-T1.10-01:** test terarah 119/119 (732 assertion), F2 akhir Pest 947/947 (3.811 assertion), PHPStan 0 error; rincian bukti merah/hijau dan fixture waktu di `08-testing.md` §4.

### 2.1 Akun sementara `12345678` — risiko R-01 diterima klinik [PRD §12.2, Q53]

Kontrol minimal yang **wajib** ada (PRD §12.2 butir 1–4):
1. Disimpan sebagai hash; nilai `12345678` hanya ada di **satu** konstanta `App\Support\TemporaryPassword::VALUE` (dibuat di T1.7) [D-36], tidak pernah dicetak di log/laporan/respons. Konstanta yang sama dipakai untuk akun pasien buatan petugas (`CreateTemporaryAccount`, T4.5; juga akun baru pada pindah pasien ke akun baru `MovePatientToNewAccount`, D-145, lewat inti bersama `CreateTemporaryAccountUser`), akun dokter/asisten buatan Superadmin (T2.2), dan aturan "password baru tidak boleh `12345678`" (T1.7); kontrol butir 2–4 juga berlaku untuk akun itu, dengan aktor audit Superadmin [D-35].
2. `must_change_password = true` → middleware `EnsurePasswordIsChanged` mengunci **semua** route kecuali: halaman ganti password sementara, persetujuan data, logout. Data medis, file, riwayat **tidak** bisa diakses sebelum ganti.
3. Rate limit login + throttle khusus halaman ganti password (5/menit).
4. Audit: pembuatan akun sementara (aktor petugas), login pertama, ganti password.
5. UI petugas setelah membuat akun menampilkan pesan: "Minta pasien login dan mengganti password sekarang di klinik." [PRD §12.2 usul teknis]. Pada pindah ke akun baru pesan ini dikirim server sebagai flash `temporaryAccountMessage` [D-145].

Risiko sisa tetap tercatat di decision log; jangan menuliskan fitur ini sebagai "aman".

**Hasil VERIFIKASI MT-T2.2-03 bagian A (8 Nov 2026, D-80):** GET/POST `/admin/users` memerlukan `users.manage` melalui `UserPolicy`, tanpa bypass role. `CreateAssistant` membuat akun ber-role `assistant`, hash konstanta melalui cast `hashed`, wajib ganti password, aktif, tanpa assignment/pasien/profil dokter/consent otomatis; role/password/permission/status/assignment sisipan diabaikan. Akun/role/audit `auth/create_temporary_account` dan `access/assign_role` berada dalam satu transaksi, rollback saat salah satu audit gagal; properties whitelist sesuai system design §2.2 tanpa nama/HP/kredensial. `UserManagementTest` **31/31 (229 assertion)** membuktikan kontrak whitelist semua akun, izin termasuk admin eksplisit dan Superadmin yang izinnya dicabut, validasi HP unik global termasuk akun nonaktif, toast bernama, gerbang password/consent, login pertama wajib ganti password, rollback serta tidak ada log aplikasi pada alur sukses. Assertion kebocoran memeriksa setiap nilai secara terpisah; nomor HP fixture alur sukses dipilih tanpa substring konstanta agar pemeriksaan kredensial tidak bertabrakan dengan HP sah dalam daftar. Bukti merah/hijau dan F2 di testing §4; bagian A tidak membuat UI/sidebar/Browser test baru.

**Hasil VERIFIKASI MT-T2.2-02 bagian A (8 Nov 2026, D-78):** pembuatan dokter pada POST `/admin/doctors` memerlukan `branches.manage` melalui Policy tanpa bypass. `CreateDoctor` menyimpan akun ber-role `doctor`, profil dan cabang dalam transaksi yang sama dengan audit `auth/create_temporary_account` dan `access/assign_role`; aktor = akun petugas, subject = akun baru, rincian properti whitelist di `03-system-design.md` §2.2. Password hanya dari konstanta melalui cast `hashed`, flag wajib ganti aktif; input password/role/status/toleransi/ID akun tidak mengubah hasil. `DoctorManagementTest` membuktikan hash, respons/audit tanpa kredensial atau HP, tidak ada penulisan log aplikasi pada alur sukses, rollback seluruh data saat salah satu audit gagal, permission termasuk Superadmin yang izinnya dicabut, serta login pertama yang diarahkan ke ganti password sebelum consent. Test terarah **42/42 (359 assertion)**; bukti merah/hijau dan F2 di `08-testing.md` §4. Halaman/sidebar/Browser test tetap bagian B.

**Hasil VERIFIKASI MT-T1.7-01 bagian A (8 Nov 2026, D-62):** konstanta `TemporaryPassword::VALUE` sudah dibuat dan factory `temporaryAccount()` memakai hash dari konstanta tersebut; pencarian teks di `app/` hanya menemukan satu file `app/Support/TemporaryPassword.php`. `TemporaryPasswordGateTest` mencakup 45 kasus gerbang (termasuk route settings/Fortify dan route web baru), prioritas `auth` sebelum gerbang, pengecualian nama persis (termasuk dua nama consent yang baru dibuat pada MT-T1.7-02), penolakan password sementara, validasi kit, pembatasan POST 5/menit per akun beserta sisa waktu, audit login pertama/perubahan, dan invalidasi sesi lain dengan sesi aktif tetap login. Akun tanpa flag tidak dapat memakai endpoint ini untuk melewati password saat ini: GET redirect dashboard, POST 403, Action menolak dengan `AuthorizationException`. Login pertama tetap memakai audit D-60; perubahan password memakai description `change_password` dan properties persis `user_id`, `result = success`, `method = temporary_password`, tanpa kredensial. Pemeriksaan F2 lulus: Pest 715/715 (2.247 assertion), Pint, PHPStan 0 error tanpa menaikkan memori, pemeriksaan frontend/TypeScript, dan Vitest 50/50. Halaman baru dan Browser test **belum dibuat** pada bagian A; penyesuaian satu test kontrak Inertia yang disetujui dan kewajiban bagian B tercatat di `03-system-design.md` §2.2. Gerbang persetujuan belum diterapkan (MT-T1.7-02).

**Gerbang persetujuan data [D-64, MT-T1.7-02 bagian A, 8 Nov 2026]:** `EnsureConsentIsCurrent` pada grup web memeriksa bukti milik akun login terhadap ID teks `privacy_notice` aktif, sesudah `auth` dan `EnsurePasswordIsChanged`. Persetujuan versi lama atau milik akun lain tidak membuka akses; tanpa teks aktif gerbang gagal 404. Pengecualian nama persis: `consent.edit`, `consent.store`, `temporary-password.edit`, `temporary-password.update`, `logout`; GET persetujuan oleh akun yang masih memakai password sementara tetap ke halaman ganti password dan POST 403. POST memvalidasi centang + ID teks aktif yang telah dibaca; versi basi ditolak tanpa catatan. `AcceptConsent` D-58 menyimpan waktu UTC/IP request untuk akun sesi dan mempertahankan bukti pertama saat dikirim ulang. Kontrak halaman/validasi/flash dan batas bagian B tercatat di `03-system-design.md` §2.2; UI persetujuan belum dibuat pada bagian A. **Hasil VERIFIKASI:** `ConsentTextVersionTest` mencakup 39 kasus; F2 akhir lulus (Pest 764/764, 2.519 assertion; PHPStan 0 error tanpa menaikkan memori; Pint, pemeriksaan frontend/TypeScript, dan Vitest 50/50). Bukti merah dan koreksi assertion baru yang disetujui sesuai D-45 ada di `08-testing.md` §4.

### 2.2 Aksi sensitif [PRD AUTH-14]

| Aksi | Kontrol |
|---|---|
| Ubah nomor HP sendiri | `RequirePassword` kit pada GET/PATCH `settings/phone` + audit `auth` description `change_phone`, properties `user_id`, `result = success`, `method = settings_phone`, tanpa nomor lama/baru/password [D-68]. Nomor akun dan kontak pasien `self` diperbarui dalam satu transaksi; anggota keluarga lain tetap. Kontrak lengkap system design §2.2 |
| Reset password manual [D-24, mengganti DL-39] | Password pasien: dokter, asisten (permission `patients.manage`, pasien dalam scope), Superadmin. Password dokter/asisten: hanya Superadmin (Superadmin boleh mereset semua akun). Tanpa SOP dan tanpa config pengunci; **setiap** reset manual (termasuk oleh Superadmin) wajib isi teks bebas singkat "cara verifikasi" + "alasan", keduanya tercatat di activitylog `auth`; menghasilkan kode reset (§3a) yang diserahkan langsung ke pemilik akun; notifikasi in-app `ManualPasswordResetIssued` ke pemilik akun [D-36] |
| Ubah identitas pasien oleh petugas [PRD AUTH-18] | Permission `patients.manage` + scope detail [D-132] (pasien pernah terdaftar di praktik operable atau dibuat petugas itu; Superadmin berizin semua; lainnya 404); audit before/after di log `patients` (halaman `staff/patients/show`, tiket T4.10) [D-28] |
| Pindah pasien ke akun lain | Permission `patients.move-account` + aturan detail D-132 (di luar aturan 404) + alasan wajib + audit before/after `account_user_id` dan `relationship_to_account` [D-134]. **Ke akun baru [D-145, AUTH-19]:** kontrol yang sama + akun sementara dibuat dalam satu transaksi dengan pindah (kontrol §2.1 berlaku; tiga audit: `auth/create_temporary_account`, `access/assign_role`, `patients/move_patient_to_account`); izin diperiksa sebelum cek HP unik agar HP terdaftar tidak bisa ditebak; tanpa penautan otomatis berdasarkan HP |
| Tautkan pasien offline ke akun | Permission `patients.manage` + aturan detail D-132; petugas wajib menegaskan identitas sudah diperiksa (`identity_verified`) + audit before/after; tidak otomatis berdasarkan kesamaan HP [PRD AUTH-12, D-134]; OQ-12 terbuka |

**Hasil VERIFIKASI MT-T1.8-02 bagian A (8 Nov 2026, D-68):** `RequirePassword` kit melindungi GET dan PATCH `/settings/phone`; konfirmasi absen/basi mengarahkan form ke `password.confirm` dan menolak JSON 423. Feature test membuktikan konfirmasi salah/benar, normalisasi sebelum keunikan termasuk nomor akun nonaktif, sinkronisasi nomor akun dan pasien `self` tanpa perubahan keluarga/akun lain, audit `change_phone` tanpa nomor/kredensial, rollback saat audit gagal, serta login dengan nomor baru. `PhoneUpdateTest` **28/28, 222 assertion**; seluruh F2 lulus (**Pest 843/843, 3.054 assertion; PHPStan 0 error**, Pint, frontend/TypeScript, Vitest 53/53). Bukti merah/koreksi skenario yang disetujui ada di `08-testing.md` §4; kontrak bagian B (halaman, konfirmasi kit, Browser test dan pelepasan pelonggaran satu test Inertia) ada di `03-system-design.md` §2.2.

## 3. OTP WhatsApp [PRD §5.7, AUTH-11, §8.4]

| Parameter | Nilai | Lokasi |
|---|---|---|
| Panjang kode | 6 digit, `random_int` | [DL-34] |
| Masa berlaku | 5 menit | `config('clinic.otp_valid_minutes')` |
| Percobaan salah | maks 5, lalu `locked` | `config('clinic.otp_max_attempts')` |
| Jeda kirim ulang | ≥ 60 detik per nomor | `config('clinic.otp_resend_seconds')` |
| Retry otomatis kirim | maks 2, hanya kegagalan sementara | Job `SendPasswordResetOtp` (`tries = 3`) |
| Batas permintaan | 5 per jam per nomor dan per IP | RateLimiter `otp-request` [DL-28], nilai `config('clinic.otp_requests_per_hour')` [D-36] |
| Token reset | 64 hex acak, disimpan SHA-256, 15 menit, sekali pakai | `otp_challenges.reset_token_hash`, masa berlaku `config('clinic.otp_reset_token_valid_minutes')` [D-36] |

- Respons permintaan OTP **selalu sama** apakah nomor terdaftar atau tidak [PRD §5.7 butir 7].
- Kode OTP **tidak pernah** masuk log, activitylog, respons API, `whatsapp_delivery_attempts`, atau exception message. Job menyimpan kode hanya di payload terenkripsi (implement `ShouldBeEncrypted`) [DL-28].
- Status pengiriman tidak pernah ditampilkan sebagai "terkirim/delivered"; hanya `accepted_by_client` [PRD §8.4].

## 3a. Kode reset manual [D-24, D-36]

| Parameter | Nilai | Lokasi |
|---|---|---|
| Bentuk | 8 karakter huruf besar + angka tanpa karakter mirip (`0/O`, `1/I/L`), `random_int` | `IssueManualPasswordReset` |
| Penyimpanan | SHA-256; kode asli tidak disimpan | `manual_password_resets.code_hash` |
| Masa berlaku | 15 menit | `config('clinic.manual_reset_valid_minutes')` |
| Percobaan salah | maks 5 per kode, lalu kode tidak berlaku | `config('clinic.manual_reset_max_attempts')` |
| Pemakaian | sekali pakai; kode baru untuk akun yang sama membatalkan kode lama (`revoked_at`) | `manual_password_resets` |
| Batas permintaan halaman | 5 per menit per IP + nomor | RateLimiter `manual-reset-code`, nilai `config('clinic.manual_reset_code_requests_per_minute')` [D-37] |

- Kode tampil **sekali** di dialog yang mereset, lalu diserahkan langsung ke pemilik akun setelah identitas diperiksa. Kode tidak dikirim lewat WhatsApp/notifikasi.
- Kode **tidak pernah** masuk log, activitylog, notifikasi, props halaman berikutnya, atau exception message.
- Respons gagal di `auth/reset-code` selalu netral ("Kode tidak valid atau sudah tidak berlaku"), tidak membedakan nomor tidak terdaftar, kode salah, atau kedaluwarsa.
- Setelah password baru disimpan: sesi lain dihapus, session dirotasi, audit `auth`.

## 4. Otorisasi [PRD §4.2, ACCESS-07, NFR-12]

1. Setiap route terautentikasi melewati Policy (lewat FormRequest `authorize()` atau `$this->authorize()` / `Gate`). Tidak ada aksi tulis tanpa Policy.
2. Route model binding + Policy → mengubah ID di URL tidak membuka data di luar scope (403/404) [PRD TC-36].
3. Pemeriksaan scope (`canOperatePractice`, `ownsPatient`) di server, **bukan** hanya menyembunyikan tombol [PRD §4.4 butir 6].
4. Assignment yang dicabut langsung kehilangan akses karena Policy membaca status assignment setiap request (tanpa cache izin per-assignment) [PRD ACCESS-06].
5. Cache permission Spatie di-reset setelah perubahan role/permission (`app()[PermissionRegistrar::class]->forgetCachedPermissions()` — bawaan paket saat memakai method paket).
6. Superadmin: operasional & konfigurasi, **bukan** konten klinis [PRD §11.4]. `canOperatePractice` menolak dokter/asisten bila relasi `doctor_branches` atau cabang nonaktif serta mewajibkan asisten memiliki assignment `Active` pada pasangan dokter/cabang lewat query `exists` tanpa cache; Superadmin tetap diterima untuk pemulihan operasional, dan status akun tetap ditangani autentikasi [D-82].
7. Notifikasi: prop panel dan aksi tandai dibaca hanya menyentuh notifikasi milik user login; ID notifikasi milik orang lain → 404 [D-19, DL-53].
8. Permintaan delegasi [D-32]: asisten hanya bisa meminta ke dokter yang punya assignment aktif dengannya (cabang assignment itu); hanya dokter yang diminta yang bisa menyetujui/menolak, sekali saja; persetujuan membuat delegasi persis isi permintaan.

**Hasil verifikasi MT-T5.6-01 [D-159] (11 Nov 2026):** lookup UUID dan UPDATE dibatasi relasi morph notifikasi user sesi; ID milik user lain, ID hilang dan morph lain menghasilkan 404 tanpa perubahan. Read-all satu UPDATE hanya `read_at IS NULL`; timestamp notifikasi yang sudah dibaca tetap, termasuk klik berulang. Prop panel opsional tidak dibaca/disertakan pada request biasa; partial mengirim maksimal limit config terbaru milik user sesi melalui whitelist tepat `{id,patient_name,message,created_at,read_at,url}`, tanpa payload mentah, HP, ID akun atau atribut klinis sisipan. URL relatif dibuat server untuk enam class dikenal menurut role/permission; Policy tujuan tetap menjaga scope saat dibuka. Pengecualian terbatas §4 butir 1 dan code style B2/B3/B5 disetujui D-159 khusus kedua aksi sederhana ini: scope relasi menjadi otorisasi pemilik, tanpa Policy/Action/FormRequest tambahan. Gerbang login/password/consent/onboarding tetap berlaku; POST onboarding 403 sesuai D-92. Flash unread_count berasal dari agregat seluruh unread user melalui Resource, tanpa toast; endpoint polling D-156 tetap. Bukti merah/hijau/F2 di 08 §4; lonceng/panel/Browser test baru tetap MT-T5.6-02.

**Hasil VERIFIKASI MT-T2.7-01 bagian A (8 Nov 2026, D-86):** `RevokeAssignmentTest.php` membuktikan pencabutan lewat DELETE nyata, lalu `canOperatePractice` dan Policy toleransi menolak objek user/dokter yang sama tanpa refresh/reset cache; PATCH toleransi yang sukses sebelum cabut menjadi **404 pada request berikutnya**, nilai dokter tidak berubah. Assignment cabang/dokter/asisten lain tetap beroperasi. Route hanya dokter pemilik ber-role doctor + `assistants.manage`; tidak ada bypass Superadmin/admin/asisten walau diberi izin. Praktik/cabang/dokter nonaktif tetap dapat dicabut. Dataset DELETE baru di `IdorTest.php` membuktikan assignment dokter lain 404, tanpa izin 403, ID hilang 404, tanpa perubahan assignment/delegasi/audit. Gerbang login/password/persetujuan dan CSRF 419 tetap berlaku. Bukti merah/hijau/F2 di testing §4; tombol/dialog dan Browser test baru merupakan bagian B.

**Hasil verifikasi MT-T6.3a-01 [D-172] (12 Nov 2026):** pengajuan hanya role assistant + `medical-records.request-change`, assignment Active dokter/cabang dan praktik/cabang aktif; ID hilang/scope tidak sah satu pesan generik 422 tanpa mengungkap identitas. Persetujuan/penolakan hanya dokter pemilik request berprofil + `assistants.manage`; role lain tetap 403 walau mendapat permission manual, dokter lain/ID hilang 404 tanpa isi permintaan/perubahan. Action mengotorisasi ulang, mengunci/membaca request terbaru dan hanya memutuskan Pending sekali. Approval memakai Grant asli dengan kunci/pemeriksaan assignment ulang dan audit grant dalam transaksi luar; field/cabang/tanggal/visibility persis permintaan, tanpa menerima sisipan body. Batas waktu >now diperiksa kembali setelah menunggu kunci; habis saat menunggu membatalkan semua. Penolakan wajib catatan, tetap boleh setelah assignment dicabut/tanggal lewat. Audit request `access` atomik berisi metadata scope/field izin/status/tanggal/reviewer/FK sesuai 03 §2.2, tanpa reason/review_note/nama/HP/nilai klinis; rollback Grant/audit akhir/luar tidak meninggalkan delegasi, keputusan, audit atau callback. Notifikasi hanya nama asisten + status/pesan dan ID request, snapshot/afterCommit; Resource enam field D-159 tetap, patient_name/url null, tanpa isi alasan/catatan. URL serta GET asisten/seksi Permintaan baru MT-T6.3a-02. Gerbang global tidak dibypass; PendingConfiguration HTTP 403 dari onboarding, aturan scope Action tetap 422. Bukti merah/hijau/F2 di 08 §4.

## 5. Privasi data pasien [PRD §12.4, MED-08/09, BR-12]

| Kontrol | Implementasi |
|---|---|
| Whitelist output | Semua data ke frontend lewat API Resource; resource pasien tidak punya field `internal_note` sama sekali [DL-32] |
| Pencarian pasien oleh petugas (walk-in) | **Seluruh pasien klinik (identitas saja)** sesuai keputusan user [D-128]: wajib appointments.manage + patients.manage dan praktik operable (termasuk Superadmin berizin); tanpa praktik hasil kosong. Hanya whitelist identitas, tanpa NIK/data klinis pada respons; sesi/praktik pendaftaran tetap dalam scope. Kontrak 03 §2.2 |
| Halaman Pasien petugas | **Cari global identitas saja**: seluruh pasien klinik, whitelist identitas tanpa NIK/data klinis, wajib `patients.manage` dan praktik operable (Superadmin berizin juga), tanpa praktik hasil kosong. **Detail dan ubah identitas dibatasi**: hanya pasien yang pernah terdaftar (status apa pun) di praktik operable petugas itu atau dibuat petugas itu; Superadmin berizin semua; lainnya 404 tanpa membocorkan identitas [D-132]. Kontrak 03 §2.2 |
| Visibilitas field | `PatientVisitResource` hanya menyertakan field yang visible (§glossary 7), termasuk odontogram yang tersembunyi secara default dan hanya dikirim bila ditandai terlihat [PRD ODONTO-07]. Yang boleh mengubah: dokter kunjungan atau asisten dengan delegasi aktif `can_manage_visibility` [D-25]; asisten tanpa izin hanya bisa mengajukan permintaan izin ke dokter [D-36]; lampiran lewat `medical-files.manage` |
| Data pasien lain di antrean | Pasien hanya menerima `current_queue_number` & `queue_number` miliknya — tanpa nama/ID pasien lain [PRD QUEUE-03] |
| Akun keluarga | Pemilik akun hanya melihat pasien dengan `account_user_id = user.id`; setelah dipindah, akses hilang seketika [PRD Q62] |
| Notifikasi | Tanpa isi klinis [PRD §12.1] |
| Ekspor | Ekspor operasional tidak menyertakan kolom klinis; setiap unduhan dicatat [PRD REPORT-10] |
| Data lokal | Hanya data fiktif (`DemoDataSeeder`) [PRD NFR-18] |
| NIK | Disimpan plaintext agar dapat dicari petugas [DL-41]; tidak dienkripsi [D-11] |

**Hasil verifikasi MT-T5.7-01 [D-161] (12 Nov 2026):** dashboard tetap memerlukan `appointments.manage` melalui Policy lama, tanpa bypass gerbang global atau perubahan entry. Rekap dan daftar praktik memakai scope `operableBy` pasangan tepat; dokter/asisten hanya dokter/cabang/praktik aktif, assignment dicabut langsung hilang dari respons (assignment aktif lain mempertahankan akses melewati onboarding). Superadmin berizin dapat pemulihan praktik nonaktif. Daftar sesi memakai query bersama `StaffQueueData::optionSessions` dengan izin `queue.manage` eksplisit, termasuk Superadmin; tanpa izin itu daftar/tujuan kosong, kartu/praktik tetap sesuai scope dashboard. Resource hanya mengirim empat hitungan, metadata sesi/kuota/nomor dilayani dan dokter/cabang; whitelist sesi/praktik diuji penuh, tanpa nama/ID pasien/akun, No. RM, HP/NIK/alamat, referensi, pointer internal atau isi klinis. Nomor dilayani memakai Resource summary D-155 yang memverifikasi pointer `in_service` pada sesi sama; pointer status lain/asing menghasilkan null. GET baca-saja: tidak memanggil evaluasi Terlambat, tidak membuat event/visit/notifikasi; status terdaftar tetap berdasarkan transaksi tersimpan. Query tidak membaca tabel pasien, agregasi SQL GROUP BY/SUM dan eager loading; jumlah query HTTP tetap saat data bertambah dan penyusun ≤12 query. Bukti merah/hijau dan F2 di 08 §4; tidak ada perubahan permission/schema/route, UI tetap MT-T5.7-02.

**Hasil verifikasi MT-T5.4-02 [D-156] (11 Nov 2026):** polling antrean memakai Policy `viewQueue` (queue.manage wajib termasuk Superadmin, 403) lalu query `StaffQueueData::optionSessions` identik halaman: sesi di luar scope/waktu/state atau hilang 404 **sebelum** evaluasi Terlambat. Dokter/asisten hanya praktik aktif dalam scope; Superadmin berizin dapat pemulihan praktik nonaktif tetapi tetap terikat hari ini/sesi berjalan dan bukan Cancelled. JSON lima props memakai Resource sesi/baris halaman yang sama; nama dan No. RM dibatasi petugas terotorisasi, tanpa HP/NIK/alamat/ID pasien/akun/referensi/pointer/isi klinis. Assignment dibaca ulang; pencabutan scope target menghasilkan 404 bila asisten masih memiliki assignment aktif lain, sementara tanpa assignment aktif gerbang onboarding menghasilkan 302 sesuai kontrak lama. Endpoint hitungan notifikasi hanya satu agregat SQL relasi `unreadNotifications()` user sesi (morph type/id + `read_at IS NULL`), melalui `NotificationUnreadCountResource`: tepat `unread_count` integer, tanpa isi notifikasi dan tanpa mengubah read_at; input user lain diabaikan. Test membuktikan notifikasi user lain dan morph type lain tidak ikut, role login tanpa izin tambahan, tamu 302/401, gerbang password/consent/onboarding 302, serta limiter polling bersama (bukan bucket baru): 120 request sukses → 429 + Retry-After, pulih detik ke-60 dan berbagi dengan summary/notifikasi lintas sesi/IP/sesi login; akun berbeda terpisah. Bukti merah/hijau dan F2 di 08 §4; hook/UI/panel/tandai dibaca tetap T5.5/T5.6.

**Hasil verifikasi MT-T5.4-01 [D-155] (11 Nov 2026):** summary publik mengirim tepat enam field dan status milik akun tepat sembilan field (03 §7), JSON datar melalui Resource whitelist; tanpa nama/ID pasien/akun lain, HP, NIK, No. RM, referensi atau pointer internal. Nomor yang dilayani hanya dari pointer `in_service` pada sesi yang sama. Feature `SessionSummaryTest` membuktikan agregat SQL kuota tanpa SELECT pasien; `MyAppointmentStatusTest` membuktikan pemilik/keluarga, 403 role/izin, 404 akun lain/offline/ID hilang, pencabutan akses setelah pasien pindah akun, serta otorisasi sebelum evaluasi yang dapat menulis status Terlambat. Dataset baru TC-36 di `IdorTest` memeriksa kedua route berparameter. Throttle nyata 120 request → 429 + Retry-After, pemulihan pada detik ke-60, key bersama lintas endpoint/IP/sesi login serta isolasi akun/IP tamu dibuktikan test. Gerbang web password/consent/onboarding tetap berlaku, termasuk summary bagi login; tidak ada bypass. Rincian merah/hijau dan F2 di testing §4; endpoint petugas/notifikasi serta hook/UI tetap tiket berikutnya.

**Hasil VERIFIKASI MT-T1.9-01 (8 Nov 2026, D-70, AUTH-16/18):** endpoint keluarga menggunakan `PatientPolicy` (role `patient` **dan** permission `appointments.book-own`); role/permission salah 403, update pasien akun lain/offline atau ID tidak ada 404. `User::ownsPatient` memakai perbandingan ID ketat sesuai system design §4. Daftar melalui `PatientResource` hanya pasien dengan `account_user_id` akun sesi, termasuk `self`; whitelist tidak mengirim HP, ID akun, pembuat, timestamp, atau data klinis. Update hanya NIK/tanggal lahir/gender/alamat, dengan pemeriksaan ulang kepemilikan pada baris yang dikunci di dalam transaksi; pasien pindah akun segera hilang dari daftar dan akses ubah akun asal, bahkan saat Action menerima model lama. Test `FamilyMemberTest`, `OwnsPatientTest`, serta dataset route berparameter `Access/IdorTest` **49/49, 294 assertion** membuktikan akses, input/field sisipan, gerbang password/persetujuan, dan data opsional. Perubahan oleh pemilik akun tanpa audit sesuai D-70; audit petugas tetap T4.10. Kontrak halaman serta kewajiban melepas pelonggaran satu halaman Inertia oleh MT-T1.9-02 ada di `03-system-design.md` §2.2; bukti merah dan F2 dicatat di `08-testing.md` §4.

## 6. File medis [PRD FILE-*, §12.4]

| Kontrol | Implementasi |
|---|---|
| Lokasi | Disk `medical` → `storage/app/private/medical`, tidak di `public/`, tidak ada `storage:link` untuk disk ini |
| Tipe | `mimes:jpg,jpeg,png,pdf` **dan** `mimetypes:image/jpeg,image/png,application/pdf` (cek isi, bukan ekstensi saja) [PRD FILE-08] |
| Ukuran | `max:10240` (KB) |
| Nama file | Disimpan dengan nama acak oleh medialibrary; nama asli hanya metadata, disanitasi |
| Unduh | Hanya lewat route `GET /files/{media}/download` → Policy (scope + visibilitas) → `response()->download()` / stream; header `Content-Disposition: attachment` untuk non-gambar, `X-Content-Type-Options: nosniff` |
| Audit | Upload, ubah visibilitas, unduh, hapus → activitylog log `medical-files` |
| Hapus | Tidak ada hard delete oleh asisten/dokter; penggantian file = unggah baru + sembunyikan yang lama (tercatat) [PRD FILE-07] |

## 7. Audit trail [PRD §12.5, OPS-05]

Menggunakan `spatie/laravel-activitylog`. `log_name` per domain agar akses audit bisa dibatasi:

| `log_name` | Peristiwa | Properti minimal |
|---|---|---|
| `auth` | login berhasil/gagal, ganti password, ubah nomor HP [D-68], reset (OTP/manual), pembuatan akun sementara | user, hasil, metode — **tanpa** password/OTP/token; reset manual juga mencatat pelaku, "cara verifikasi", "alasan" [D-24]; kode reset manual tidak pernah dicatat [D-36] |
| `access` | undang/terima/cabut asisten, delegasi beri/cabut (termasuk `can_manage_visibility` [D-25]), permintaan delegasi diajukan/disetujui/ditolak [D-32], ubah role/permission | pemberi, penerima, scope, before/after |
| `schedules` | buat/ubah jadwal, pengecualian, sesi, kapasitas | before/after |
| `system-settings` | ubah default kapasitas (`update_system_setting`, D-108) | aktor melalui causedBy, properties persis `key`, `before:{value}`, `after:{value}`; subject null karena PK setting string sedangkan subject_id bigint; perubahan nilai/updated_by_user_id dan audit atomik, nilai sama tanpa write/audit |
| `doctor-settings` | ubah `late_after_minutes` | nilai lama/baru, aktor [PRD TC-14] |
| `appointments` | booking/cancel/reschedule/override | sumber, sesi lama/baru, alasan |
| (`appointment_events`) | transisi status & reorder antrean | tabel khusus, bukan activitylog [DL-09] |
| `medical-records` | ubah catatan/odontogram/visibilitas, ubah tindak lanjut (riwayat versi MED-10 [D-28]), approval request, baca riwayat lintas dokter, cetak PDF ringkasan kunjungan (T6.10) [D-28] | field berubah, versi, metode (direct/delegation/approval); untuk cetak: kunjungan & pencetak |
| `medical-files` | upload/unduh/visibilitas | file, kunjungan |
| `patients` | ubah identitas oleh petugas (`update_patient_identity`, D-132), pindah akun (`move_patient_to_account`), tautkan akun (`link_patient_to_account`) [D-134]; pindah ke akun baru memakai `move_patient_to_account` yang sama ditambah `auth/create_temporary_account` + `access/assign_role` untuk akun baru [D-145] | before/after (identitas: hanya field yang berubah; nilai sama tanpa audit; pindah/tautkan: `account_user_id` + `relationship_to_account`, pindah juga `reason`) |
| `reports` | ekspor | filter, format |
| `consents` | publikasi versi teks | versi |

Akses halaman audit hanya `audit-log.view` (Superadmin). Log `medical-records` hanya ditampilkan ke pengguna yang juga punya akses klinis — superadmin melihat metadata (siapa/kapan/apa) tanpa isi nilai klinis [PRD §12.5 usul teknis].

**Hasil verifikasi MT-T6.5-01 [D-178] (12 Nov 2026):** simpan odontogram (`PUT /staff/visits/{visit}/odontogram`) hanya untuk dokter pemilik kunjungan (role doctor + `medical-records.edit`, bukan pemilik 404) atau asisten dalam scope praktik dengan delegasi berlaku yang memuat `odontogram` (tepat di `valid_until` berlaku, dicabut/kedaluwarsa/dokter-cabang-asisten lain 403); Superadmin, pasien, admin 403 walau diberi permission manual; kunjungan hilang 404. Delegasi hanya-odontogram tidak membuka catatan teks dan sebaliknya (`updateMedicalRecord`/`DELEGABLE_FIELDS` tidak diubah). Action mengunci Visit lebih dulu, mengotorisasi ulang dan membaca ulang delegasi dengan kunci; kegagalan audit membatalkan penggantian entri. Replace-set menandai entri aktif kunjungan itu diganti (`superseded_at`) lalu menulis set baru, tanpa menghapus baris `odontogram_entries` (koreksi D-179 atas D-178; 03 §5.4); jejak lama/baru ada di activitylog `medical-records`/`save_odontogram` (subjek Visit, tanpa `version`). Jalur asisten tanpa delegasi lewat change request: diff odontogram divalidasi dengan aturan yang sama, kondisi divalidasi ulang saat approve, konflik dideteksi lewat snapshot entri. Kondisi terakhir hanya dari kunjungan pasien yang sama dengan dokter dan cabang yang sama (tidak membocorkan data lintas dokter/cabang ke asisten maupun dokter sebelum log ACCESS-12 di MT-T6.9-01); props tanpa ID kunjungan/pasien/dokter/akun. Tidak ada `.tsx`, paket, atau perintah DB manual.

**Hasil verifikasi MT-T6.4-01 [D-175] (12 Nov 2026):** pengajuan hanya asisten berizin request-change + view, bukan Superadmin, dalam `canOperatePractice` kunjungan; scope/ID asing 404, tanpa hak 403 walau diberi permission manual. **Keputusan user:** asisten boleh mengusulkan perubahan `internal_note` per kunjungan, tetapi catatan aktif baru berubah setelah approval dokter; larangan delegasi internal_note D-36 tetap. Whitelist delapan field teks, key odontogram/asing 422 (T6.5-01); diff hanya field benar-benar berubah, base_version dari DB setelah lock, alasan wajib; tidak ada record/no-op/seluruh diff tercakup delegasi 422. PATCH D-169 tetap sama. Pengajuan tanpa perubahan aktif atau audit (riwayat di request), Pending ganda diizinkan. Review hanya dokter pemilik + edit, Superadmin/role lain 403, dokter asing 404; Action mengotorisasi ulang setelah lock Visit → record → request, memeriksa relasi dan Pending terbaru. Approval versi sama menerapkan sekali dengan versi +1/updater dokter dan audit old/new `method: approval` + ID request atomik; versi berbeda Conflict tanpa write klinis. Reject wajib catatan, keputusan terminal ulang/silang 422. Dokter tetap boleh meninjau kunjungan selesai/praktik nonaktif/assignment dicabut. Audit status reject/conflict tanpa alasan atau nilai klinis; audit gagal/rollback luar membatalkan seluruh keputusan/nilai/versi/updater dan callback. Notifikasi database snapshot hanya empat key ID request/nama pasien/status/pesan, tanpa diff/diagnosis/internal_note/reason/review_note/HP, menunggu DB::afterCommit terluar; penerima dokter/asisten dibekukan. NotificationResource tetap enam key D-159, url null sampai MT-T6.4-02. Tidak menambah endpoint baca klinis/audit, `.tsx`, atau perintah DB manual. Bukti TDD/F2 dan koreksi pembacaan key galat test di 08 §4.

**Hasil verifikasi MT-T6.2-01 [D-165] (12 Nov 2026):** endpoint PATCH catatan medis hanya role dokter berizin `medical-records.edit` yang memiliki kunjungan. Superadmin/asisten/admin tetap 403 walaupun diberi permission manual; dokter lain/kunjungan hilang 404 tanpa nilai klinis dan tanpa write/audit. Scope medis mengikuti kepemilikan kunjungan (03 §4 butir 4), sehingga tidak ditambah pembatasan praktik aktif atau kunjungan belum selesai; status akun tetap autentikasi. Action membaca ulang Visit terkunci dan mengotorisasi lagi sebelum record terkunci; versi dari DB terbaru, sisipan identitas/versi/aktor/metode diabaikan. Save dan audit old/new field berubah, versi dan metode direct atomik, kegagalan audit rollback termasuk pembuatan baru; no-op tanpa audit. Audit menyimpan nilai klinis di activitylog terbatas ini; respons hanya redirect + toast nama pasien. Tidak membuat endpoint baca audit atau membuka nilai audit ke Superadmin. Bukti merah/hijau dan F2 di 08 §4; delegasi/approval/visibilitas tetap microtask berikutnya.

**Hasil verifikasi MT-T6.2-02 bagian A [D-167] (12 Nov 2026):** `GET /staff/visits/{visit}` hanya role dokter/asisten berizin `medical-records.view`. Superadmin/role lain/pasien 403 (superadmin tetap 403 walau diberi permission manual); dokter lain, asisten di luar scope/penugasan dicabut/praktik atau cabang nonaktif, dan ID hilang 404 tanpa nilai klinis; GET tidak menulis data maupun log. `internal_note` dibaca asisten dalam scope, selalu ditandai tidak terlihat pasien. Pembacaan lintas dokter + log = MT-T6.9-01.

**Hasil verifikasi MT-T6.3-01 [D-169] (12 Nov 2026):** `POST /staff/delegations` dan `DELETE /staff/delegations/{delegation}` hanya role dokter berizin `assistants.manage` yang punya profil dokter; Superadmin/admin/asisten/pasien 403 walau diberi permission manual, delegasi dokter lain/ID hilang 404 tanpa perubahan atau audit. Delegasi hanya untuk asisten ber-assignment `Active` di (dokter, cabang) itu (assignment dikunci, pesan 422 generik agar ID user tidak bisa diintip); `internal_note` tidak pernah bisa didelegasikan; `valid_until` wajib dan di masa depan. Asisten menyimpan catatan medis hanya bila role assistant + `medical-records.view` + scope praktik (D-167) + delegasi berlaku (status `active`, `valid_until >= now`, dokter/cabang sama; gabungan beberapa delegasi); dicabut, kedaluwarsa, dokter/cabang lain, assignment dicabut, praktik nonaktif = 403. Delegasi dibaca ulang dengan kunci setelah kunci Visit; hanya field yang benar-benar berubah wajib tercakup, selain itu seluruh simpan batal 422 tanpa tulis/audit. Audit `access` (`grant_/revoke_medical_edit_delegation`) dan `medical-records` (`method: delegation`, `delegation_ids`, `giver_user_id`) atomik dengan perubahan; nilai klinis tetap hanya di log terbatas `medical-records`. Tidak ada endpoint baca daftar delegasi (MT-T6.3-02). Bukti merah/hijau/F2 di 08 §4.

Log aplikasi (`storage/logs`) tidak boleh berisi isi rekam medis, password, OTP, token, atau nomor HP lengkap.

**Undangan asisten [D-83, MT-T2.4-01]:** hanya dokter pemilik dengan role doctor + `assistants.manage` mengelola; tidak ada bypass Superadmin. Penerimaan hanya role assistant. Kode 8 karakter alfabet `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` memakai `random_int`, disimpan SHA-256; input trim + huruf besar. Kode polos hanya respons JSON pembuatan 201 dengan `Cache-Control: no-store`, tanpa flash/session/props/history Inertia; masking selalu `********`. Middleware CSRF web tetap aktif; fetch asal sama meneruskan cookie XSRF-TOKEN pada header X-XSRF-TOKEN (system design §2.2). **Global** `$exceptions->dontFlash(['code'])` melindungi semua field bernama code dari `_old_input` (termasuk OTP/2FA bila kelak ditambahkan), sejalan field password bawaan Laravel. Validasi bisnis/format memakai pesan netral tanpa kode; log `access` hanya aktor, ID scope, status/tanggal before/after (bukan kode/hash/nama/HP). Audit dan perubahan invite/assignment satu transaksi; kegagalan audit rollback. Penerimaan/pencabutan mengunci undangan dan accept juga pasangan praktik; konkurensi nyata membuktikan sekali pakai dan tanpa assignment ganda. Dokter/cabang/praktik nonaktif tidak dapat menerima; revoked assignment wajib onboarding lagi. Tidak ada endpoint onboarding atau approve dokter tambahan pada tahap ini.

**Pencabutan assignment [D-86, MT-T2.7-01 bagian A]:** satu transaksi mengunci assignment, mengubah Active/PendingConfiguration → Revoked dengan `revoked_at` UTC, serta mengunci/mencabut semua delegasi medis Active pada dokter–asisten–cabang yang sama, termasuk yang sudah kedaluwarsa. Dokumen sebelumnya belum menyebut efek delegasi; keputusan cascade didasarkan PRD ACCESS-06 agar izin lama tidak hidup lagi saat undangan ulang. Setiap perubahan diaudit `access/revoke_assignment` atau `access/revoke_medical_edit_delegation`, causedBy dokter, performedOn baris terkait, properties persis pemberi/penerima/scope/before/after di system design §2.2, tanpa nama/HP/kode/isi medis. Kegagalan audit assignment atau delegasi terakhir membatalkan seluruh perubahan dan audit; delegasi Revoked/scope lain dan riwayat tidak diubah. Cabut ulang menghasilkan 422 key assignment tanpa timestamp/audit baru. `RevokeAssignmentTest` dan dataset IDOR lulus **36/36, 275 assertion** pada run terarah awal; model delegasi hanya mendapat PHPDoc hasil cast sesuai izin koordinator, tanpa perubahan cast/schema/perilaku/suppression.

## 8. Secret & konfigurasi

- `.env` tidak di-commit (`.gitignore`) dan nilainya tidak disalin ke dokumen; membaca `.env` boleh selama pengembangan [D-21]. `.env.example` tanpa nilai rahasia.
- `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `WHATSAPP_SERVICE_SECRET` dibangkitkan acak per lingkungan.
- Superadmin awal dibuat via `php artisan app:create-superadmin` (input interaktif), tidak ada kredensial di seeder/kode [PRD §4.1].
- Folder sesi Baileys `whatsapp-service/storage/auth/` gitignored, permission 700.
- MySQL container hanya listen `127.0.0.1` [D-06].

## 9. Transport & deployment (sebelum data nyata) [PRD NFR-10, §8.5]

- Lokal boleh HTTP. Sebelum pengguna nyata: HTTPS TLS ≥ 1.2, `APP_ENV=production`, `APP_DEBUG=false`, cookie secure, HSTS.
- Lingkungan hosting belum dipilih [PRD §3.3, OQ-14] — checklist deployment ditulis saat hosting diputuskan.

## 10. (Dihapus — D-26)

Nomor bagian dipertahankan agar rujukan lama tidak bergeser.

## 11. Checklist minimum (diturunkan dari OWASP ASVS — bukan klaim kepatuhan penuh)

| Area | Cek |
|---|---|
| V2 Authentication | Hash password, rate limit login & OTP, pesan gagal netral, reset sekali pakai |
| V3 Session | Regenerasi session saat login, invalidasi saat reset, cookie flags |
| V4 Access Control | Policy di setiap aksi, test IDOR lintas dokter/cabang/pasien |
| V5 Validation | FormRequest di setiap input, binding query, validasi file berbasis isi |
| V7 Error & Logging | Tidak ada data sensitif di log, audit untuk aksi sensitif |
| V8 Data Protection | Resource whitelist, internal note tidak pernah ke pasien, file privat |
| V12 Files | Tipe & ukuran dibatasi, tidak dieksekusi, unduh lewat otorisasi |
| V13 API | Endpoint polling terotorisasi & di-throttle; API internal HMAC |

## 12. Hal terbuka yang memengaruhi keamanan

| ID | Topik | Dampak sampai diputuskan |
|---|---|---|
| OQ-10 | Retensi & penghapusan data | Tidak ada fitur hapus data medis |
| OQ-14 | Hosting, retensi log, biaya | Hanya lokal |
