# Keamanan & privasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab kontrol keamanan dan privasi apa yang berlaku di seluruh aplikasi (ancaman, auth, otorisasi, privasi, file, audit, secret) dan apa yang harus beres sebelum data nyata. |
| Sumber kebenaran | `bootstrap/app.php`, `app/Http/Middleware/`, `app/Providers/FortifyServiceProvider.php`, `app/Providers/AppServiceProvider.php`, `app/Policies/`, `app/Support/Audit/`, `app/Actions/Admin/CleanAuditLogs.php`, `config/session.php`, `config/trustedproxy.php`, `config/clinic.php`, `config/filesystems.php`, `config/activitylog.php`, `whatsapp-service/src/signature.ts`, `whatsapp-service/src/server.ts`, `docker/staging/nginx.conf`, `docker-compose.staging.yml`, `docker/mysql/whatsapp-database.sh` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [02-architecture.md](02-architecture.md), [03-data-model.md](03-data-model.md), [07-environments.md](07-environments.md#produksi-sebelum-data-nyata), [09-open-items.md](09-open-items.md#oq), [01-auth-account](domains/01-auth-account/spec.md), [02-access-organization](domains/02-access-organization/spec.md), [06-clinical-records](domains/06-clinical-records/spec.md), [10-reports-audit](domains/10-reports-audit/spec.md), [12-whatsapp-service](domains/12-whatsapp-service/spec.md) |

Berkas ini pemilik aturan keamanan dan privasi lintas domain. Aturan khusus satu domain ada di domain itu dan ditautkan dari sini. Rujukan OWASP ASVS, UU No. 27/2022 (PDP), dan Permenkes No. 24/2022 hanya baseline kebutuhan, bukan bukti kepatuhan. Setiap kontrol wajib punya test; kontrol yang belum diterapkan tidak boleh ditulis seolah ada. Aturan yang sudah diputuskan tetapi belum diikuti aplikasi ditandai "pekerjaan kode terpisah" dan dicatat di [09-open-items](09-open-items.md#pekerjaan-kode-terpisah).

## Daftar isi

- [Ancaman](#ancaman)
- [Auth](#auth)
- [Otorisasi berlapis](#otorisasi-berlapis)
- [Privasi](#privasi)
- [File](#file)
- [Header keamanan global](#header-keamanan-global)
- [Audit](#audit)
- [Secret](#secret)
- [Checklist](04-security-privacy-checklist.md#checklist) (berkas terpisah)
- [Keputusan & alasan](04-security-privacy-keputusan.md#keputusan--alasan) (berkas terpisah)
- [Hal terbuka](#hal-terbuka)

Berkas ini dipecah per tema karena ukurannya; pecahan: [04-security-privacy-checklist.md](04-security-privacy-checklist.md) dan [04-security-privacy-keputusan.md](04-security-privacy-keputusan.md).

## Ancaman

| Aset | Ancaman utama | Kontrol utama |
|---|---|---|
| Rekam medis, odontogram, lampiran | IDOR, kebocoran lewat serialisasi atau ekspor, URL file publik | Policy + scope di server, Resource whitelist, disk privat, audit unduhan ([Otorisasi berlapis](#otorisasi-berlapis), [Privasi](#privasi), [File](#file)) |
| Akun dengan sandi awal bersama (akun pasien buatan petugas, dokter, asisten, akun demo) | Pengambilalihan akun sebelum login pertama, tebakan | Wajib ganti sandi, gerbang yang mengunci semua rute lain, pembatas percobaan, audit ([Auth](#auth)) |
| Kuota dan antrean | Balapan, manipulasi status lewat request langsung | Kunci baris sesi, transisi status di server, Policy |
| Kode OTP | Brute force, enumerasi nomor, kebocoran kode di log | Hash, masa berlaku 5 menit, maksimal 5 salah, pesan dan waktu seragam, isi pesan dikosongkan saat final ([Privasi (OTP)](#privasi-otp)) |
| Service WhatsApp | Akses tidak sah ke API internal, kebocoran sesi Baileys, nomor diblokir, sandi dan nomor HP terbaca di sambungan ke MySQL | HMAC + timestamp, port tidak dipublikasikan, folder sesi permission 700, sambungan ke MySQL selalu TLS ([Auth](#auth), [Secret](#secret)) |
| Persetujuan data | Persetujuan tidak terbukti | `consents` terikat versi teks, waktu UTC, IP |
| Pembatas per IP di balik perantara | Pengunjung berbeda berbagi satu jatah karena aplikasi hanya melihat IP perantara | Aturan alamat asli pengunjung ([Auth](#auth)) |
| Isi `activity_log` | Tabel menyimpan nilai klinis dan identitas | Halaman audit memakai whitelist; akses langsung ke database di luar aplikasi tidak dilindungi |

### Risiko yang diterima

Risiko berikut diterima pemilik klinik atau user dan tidak boleh ditulis sebagai "aman":

- Satu sandi awal bersama untuk akun buatan petugas dan akun demo staging. Alasan penerimaan tidak tertulis.
- WhatsApp memakai klien tidak resmi (Baileys): akun nomor bisa diblokir. Tidak ada panduan darurat bila nomor diblokir, tidak ada allowlist nomor di laptop pengembang, dan sesi WhatsApp disimpan lokal tanpa cadangan.
- Pemerataan waktu respons OTP hanya mencakup perbandingan hash; selisih kecil tersisa untuk nomor tidak terdaftar.
- Pihak yang tahu nomor korban dapat menghabiskan 5 percobaan OTP korban (sifat batas maksimal 5 percobaan); dibatasi pembatas permintaan OTP.
- Pembuatan kode reset manual (`POST /staff/patients/{patient}/password-reset`, `POST /admin/users/{user}/password-reset`) tidak punya pembatas laju karena hanya dapat dipakai pengguna login berizin ([Pembatas laju](#pembatas-laju)); tiap pembuatan tercatat di audit.
- Kolom teks bebas diisi petugas (alasan pembatalan, alasan pindah akun, cara verifikasi dan alasan reset, alasan pengecualian jadwal, catatan tindakan) dapat memuat identitas atau situasi pasien; nama field yang berubah terlihat di audit walau nilainya tidak.
- NIK disimpan tanpa enkripsi kolom agar dapat dicari petugas.
- Sambungan service WhatsApp ke MySQL memakai TLS tetapi sertifikat server tidak diperiksa: pihak di jaringan internal container yang menyamar sebagai MySQL dapat membaca sandi akun service dan data antrean, termasuk nomor tujuan, yang dikirim lewat sambungan itu. Pemeriksaan sertifikat ditunda ([Service WhatsApp: tanda tangan HMAC](#service-whatsapp-tanda-tangan-hmac)).
- `failed_jobs.exception` dapat memuat nomor HP penuh bila `zend.exception_ignore_args=Off` ([Checklist](04-security-privacy-checklist.md#checklist) butir 13).
- Token reset OTP berada di sesi; driver `database` menyimpannya polos di `sessions.payload` sampai 15 menit kecuali `SESSION_ENCRYPT=true` ([Checklist](04-security-privacy-checklist.md#checklist) butir 13).
- Request yang sedang berjalan saat sesi akun dinonaktifkan dapat menulis ulang sesinya sampai sesi itu kedaluwarsa.
- Berkas ekspor yang sudah diunduh berada di luar kendali aplikasi.
- Satu halaman jadwal umum dengan lebih dari empat kartu sesi melampaui 120 permintaan per menit per IP sehingga angka bisa tampil basi.

## Auth

Aturan alur (registrasi, login, pemulihan sandi, pengaturan akun) ada di [01-auth-account](domains/01-auth-account/spec.md); di sini hanya kontrol keamanan lintas domain.

| Kontrol | Implementasi |
|---|---|
| Identitas login | Nomor HP ternormalisasi (`App\Support\PhoneNumber::normalize`) + sandi; Fortify `username = phone`. Aturan normalisasi di [01-auth-account](domains/01-auth-account/spec.md) |
| Hash sandi | Cast `hashed` Laravel (bcrypt); tidak ada enkripsi reversibel |
| Aturan sandi | `Password::defaults(Password::min(8))` di `AppServiceProvider`: minimal 8 karakter tanpa syarat tambahan, sama di semua lingkungan termasuk production. Sandi baru tidak boleh sama dengan sandi awal bersama (`TemporaryPassword::VALUE`) |
| Pembatas login | Limiter `login`: `clinic.login_attempts_per_minute` (5) per menit, kunci nomor ternormalisasi + IP; semua request yang mencapai limiter terhitung. Galat memakai kunci `throttle`, berbeda dari galat kredensial `credentials` |
| Pesan gagal login | Netral: sama untuk sandi salah dan akun nonaktif (`lang/id/auth.php`) |
| Akun nonaktif | `App\Actions\Fortify\AttemptToAuthenticate` hanya menerima `account_status = active`. Menonaktifkan akun menghapus semua baris `sessions` akun itu dan memutar `remember_token` |
| Sesi | Driver `database`, masa berlaku `SESSION_LIFETIME`; ID sesi dibuat ulang saat login; setelah ganti atau reset sandi, sesi lain akun itu dihapus lewat `App\Actions\Auth\InvalidateOtherSessions` (sesi aktif tetap). Payload sesi ditulis ulang tiap permintaan tanpa kunci sehingga permintaan paralel dapat saling menimpa; frekuensinya diukur dulu: [OQ-111](09-open-items.md#oq-111), rincian di [02-architecture §Alur request](02-architecture.md#alur-request) butir 9 |
| CSRF | Bawaan middleware `web` dan Inertia; kegagalan menampilkan halaman 419 netral ([Otorisasi berlapis](#otorisasi-berlapis)) |
| Cookie | `http_only` true, `same_site` `lax`. Saat HTTPS aktif, atribut `Secure` wajib lewat `SESSION_SECURE_COOKIE`. Kedua [contoh konfigurasi](07-environments-env.md#sesi-antrean-cache-disk) memuat variabel ini. Ikuti [prosedur deploy](07-environments.md#transport-dan-konfigurasi-dasar) dan periksa respons HTTPS ([Checklist](04-security-privacy-checklist.md#checklist) butir 7) |
| Logout | Fortify menghapus sesi |
| Cookie terenkripsi | `encryptCookies` aktif kecuali `sidebar_state` (`bootstrap/app.php`) |
| Penahan flash | `$exceptions->dontFlash(['code'])` melindungi semua field bernama `code` (OTP, kode undangan, kode reset) dari `_old_input` |

### Pembatas laju

Nilai di `config/clinic.php`; limiter didaftarkan di `FortifyServiceProvider` dan `AppServiceProvider`. Semua pembatas memakai cache dan kunci IP atau akun sehingga alamat asli pengunjung wajib benar (lihat [Alamat asli pengunjung](#alamat-asli-pengunjung)).

| Limiter | Rute | Batas keadaan sekarang | Kunci |
|---|---|---|---|
| `login` | `login.store` (Fortify) | 5 per menit | nomor ternormalisasi + IP |
| `settings-password` | `PUT settings/password` | 6 per menit | akun |
| `temporary-password` | `POST password/change-temporary` | 5 per menit | akun |
| `otp-request` | `POST forgot-password` | jeda 30, 60, lalu 120 detik per nomor, 5 per jam per nomor, 5 per jam per IP | nomor, IP |
| `otp-verify` | `POST verify-otp` | 5 per menit | IP |
| `password-reset` | `POST reset-password` | 5 per menit | IP |
| `manual-reset-code` | `POST reset-code` | 5 per menit | nomor + IP |
| `family-member-save` | `POST family-members`, `PATCH family-members/{patient}` (satu hitungan) | 10 per menit | akun |
| `assistant-invite-accept` | `POST staff/assistant-invites/accept` | 5 per menit | akun (IP bila tamu) |
| `polling` | grup `polling.*` | 120 per menit | akun, atau IP untuk tamu |

Setiap permintaan yang mencapai `otp-verify` atau `password-reset` memakai jatah IP untuk rute itu. Kedua jatah terpisah. Batas kesalahan per Kode OTP tetap berlaku [selama masa berlaku kode](domains/01-auth-account/spec.md#pemulihan-dengan-kode-otp). Penerbitan kode reset manual oleh staf dan admin tetap tanpa pembatas laju karena memerlukan login dan izin serta tercatat di audit. Bukti pengujian ada di [checklist butir 36](04-security-privacy-checklist.md#checklist).

Aturan OTP yang diputuskan: jeda kirim ulang bertahap dan batas per jam per nomor serta per IP, dengan `RateLimiter` Laravel (angkanya: [01-auth-account AUTH-11](domains/01-auth-account/spec.md#3-kebutuhan)). Jeda bertahap dan batas itu sudah berlaku di limiter `otp-request`. Alur rinci OTP ada di [01-auth-account](domains/01-auth-account/spec.md).

### Alamat asli pengunjung

Aturan wajib: aplikasi membaca alamat asli pengunjung hanya dari perantara yang terdaftar (proxy tepercaya Laravel); daftarnya berasal dari env dan bukan semua perantara (`*`). Bila semua perantara dipercaya, orang dapat memalsukan header untuk lolos dari pembatas berbasis IP (OTP, login, reset, polling ringkasan antrean). Daftar kosong berarti tanpa perantara dan aplikasi bekerja biasa. Tanpa pengaturan ini di server yang berada di balik perantara (mis. Cloudflare), pembatas OTP, login, reset manual, dan polling melihat IP perantara sehingga pengunjung berbeda berbagi satu jatah.

Pengaturan ini ada di kode repo:

- `config/trustedproxy.php` membaca env `TRUSTED_PROXIES` (alamat atau CIDR dipisah koma; nama variabel dan tabel: [07-environments-env.md](07-environments-env.md#aplikasi)) menjadi daftar yang dibaca middleware `TrustProxies` bawaan Laravel. Kosong berarti tanpa perantara. Entri `*`, `**`, `REMOTE_ADDR`, dan CIDR dengan netmask nol (mis. `0.0.0.0/0`, `::/0`) dibuang karena semuanya membuat semua pengirim dipercaya. `bootstrap/app.php` tidak mengatur proxy tepercaya dan memakai header bawaan Laravel.
- `docker/staging/nginx.conf` memulihkan alamat asli dari jaringan Docker (`set_real_ip_from 172.16.0.0/12`, `real_ip_header X-Forwarded-For`, `real_ip_recursive on`) sebelum meneruskan ke PHP-FPM lewat FastCGI. Port web staging hanya terbuka di `127.0.0.1` laptop, sehingga pengirim yang sampai ke nginx adalah proses di host; syarat port ada di [07-environments-docker-staging.md](07-environments-docker-staging.md). Karena `REMOTE_ADDR` di PHP sudah hasil pemulihan nginx, `TRUSTED_PROXIES` di staging kosong.
- Test: `tests/Feature/Security/TrustedProxiesTest.php` (header palsu dari sumber tak tepercaya diabaikan, perantara terdaftar dipercaya, wildcard tidak berlaku, pembatas OTP per IP tidak dapat dilewati dengan mengganti `X-Forwarded-For`) dan `tests/Feature/Security/EnvironmentExamplesTest.php` (contoh env).

Rincian server pengembangan sementara tidak dicatat. Pengaturan untuk server nyata tetap menjadi syarat sebelum data nyata ([Checklist](04-security-privacy-checklist.md#checklist) butir 11): isi `TRUSTED_PROXIES` dengan alamat perantara yang sebenarnya dan periksa alamat yang tercatat pada request dari luar. Bukti susunan server baru boleh menyusul saat server disiapkan tanpa mengubah aturan ini.

### Sandi awal bersama

Akun pasien buatan petugas (`CreateTemporaryAccountUser`, juga akun baru pada pemindahan pasien ke akun baru), akun dokter (`CreateDoctor`), akun asisten (`CreateAssistant`), dan akun demo (`DemoDataSeeder`, factory) memakai satu konstanta `App\Support\TemporaryPassword::VALUE`. Nilainya tidak ditulis di dokumen, log, laporan, atau respons. Risiko ini diterima user dan alasannya tidak tertulis.

Kontrol yang wajib ada:

1. Sandi disimpan sebagai hash; konstanta hanya satu dan dipakai juga oleh aturan "sandi baru tidak boleh sama dengan sandi awal".
2. Akun bertanda `must_change_password = true`. Middleware `EnsurePasswordIsChanged` mengunci semua rute kecuali `temporary-password.edit`, `temporary-password.update`, `consent.edit`, `consent.store`, dan `logout`. Data medis, file, dan riwayat tidak dapat diakses sebelum sandi diganti.
3. Pembatas login dan pembatas `temporary-password` (tabel di atas).
4. Audit (log `auth`): pembuatan akun sementara (aktor petugas), login pertama, ganti sandi.
5. Petugas yang membuat akun melihat pesan agar pasien login dan mengganti sandi sekarang. Letak pesan di [01-auth-account](domains/01-auth-account/spec.md).

Akun Superadmin pertama dibuat dengan `php artisan app:create-superadmin` (input interaktif; sandi diisi pembuat, `must_change_password = true`, akun pertama otomatis Superadmin utama). Seeder hanya membuat role dan, di local, testing, dan staging, akun demo; seeder demo tidak berjalan di production ([Secret](#secret)).

### Gerbang akun

Tiga middleware di grup `web` (`bootstrap/app.php`) berjalan berurutan setelah `auth`: `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`, `EnsureAssignmentOnboardingIsComplete`. `EnsureConsentIsCurrent` memeriksa bukti persetujuan akun terhadap teks `privacy_notice` aktif; tanpa teks aktif gerbang gagal 404. Letak dan urutan prioritas dijelaskan di [02-architecture.md](02-architecture.md#gerbang-middleware).

### Service WhatsApp: tanda tangan HMAC

Panggilan Laravel ke service, laporan `message.final`, dan pertanyaan `message.check` dari service ke aplikasi memakai header `X-Timestamp` dan `X-Signature`. Tanda tangan mengikat waktu, metode HTTP dalam huruf besar, jalur mentah termasuk query, dan byte body yang dikirim. Misalnya, tanda tangan `GET /internal/sessions` ditolak untuk `POST /internal/sessions/main/reset` dan sesi tetap utuh.

Service menolak tanda tangan tanpa metode dan jalur. Rumus, daftar rute, dan vektor contoh: [12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §1. Service menolak selisih waktu lebih dari 300 detik, format timestamp atau tanda tangan yang tidak valid, dan membandingkan dengan `timingSafeEqual`. Semua penolakan memakai satu respons `401 {"error_code": "invalid_signature"}` agar penyebab tidak bocor (`whatsapp-service/src/signature.ts`, `server.ts`). Pemeriksaan berlaku untuk semua rute yang dikenal sebelum dispatch.

Klien Laravel (`app/Integrations/WhatsappServiceClient.php`) hanya memanggil rute antrean dan sesi. Service menandatangani laporan hasil dan pertanyaan `message.check` (tepat sebelum mengirim pemberitahuan) ke aplikasi dengan secret yang sama dan waktu baru tiap percobaan (`whatsapp-service/src/signed-post.ts`, dipakai `final-reporter.ts` dan `message-check.ts`). Penerima di Laravel (`VerifyWhatsappServiceSignature`, rute `POST /internal/whatsapp/events`) memakai rumus yang sama dan satu jawaban 401 `invalid_signature` untuk semua penolakan. Alamat penerima itu tidak boleh terjangkau dari internet: di staging port web menjawab 404 untuk `/internal/` dan laporan masuk lewat port terpisah yang tidak dipublikasikan ([12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §1). Penerima menyamarkan nomor sebelum menyimpan dan tidak menyimpan isi pesan. Pertanyaan `message.check` memuat nomor lengkap seperti `message.final` lewat jaringan internal; jawabannya hanya boleh atau tidak dan satu kode alasan, tanpa data pasien ([12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.20).

Aturan yang diputuskan:

- HMAC dua arah dengan secret yang sama: Laravel → service dan callback service → Laravel (laporan `message.final` dan pertanyaan `message.check`).
- Akun database service hanya berhak pada database WhatsApp; kredensialnya hanya di berkas env service.
- Sambungan service ke MySQL selalu TLS (sertifikat bawaan MySQL, minimal TLS 1.2, tanpa pilihan mematikannya, tanpa `allowPublicKeyRetrieval`), sehingga sandi akun dan data antrean, termasuk nomor HP, tidak lewat jaringan sebagai teks biasa. MySQL yang tidak menawarkan TLS ditolak, bukan dilayani tanpa TLS. Sertifikat server tidak diperiksa, jadi penyamaran MySQL oleh pihak di jaringan internal tidak tercegah: penyamar dapat membaca sandi akun service dan data antrean, termasuk nomor tujuan, yang dikirim lewat sambungan itu; pemeriksaan sertifikat ditunda. Aturan dan contoh: [12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.13.
- Port service tidak dipublikasikan ke luar jaringan internal.

Tiga aturan terakhir sudah diikuti (akun database lewat skrip, kredensial di berkas env service, sambungan database selalu TLS, port staging tidak dipublikasikan). HMAC dua arah sudah lengkap: service menandatangani laporan dan Laravel memeriksanya. Pekerjaan kode terpisah yang tersisa tercatat di [09-open-items](09-open-items.md#pekerjaan-kode-terpisah). Kontrak endpoint ada di [12-whatsapp-service](domains/12-whatsapp-service/spec.md).

### Aksi sensitif akun

Aturan rinci di domain pemilik; ringkasan kontrol keamanannya:

| Aksi | Kontrol | Pemilik aturan |
|---|---|---|
| Ubah nomor HP sendiri | `RequirePassword` pada `settings/phone`; hanya akun sesi; audit `change_phone` tanpa nomor | [01-auth-account](domains/01-auth-account/spec.md) |
| Ganti sandi sendiri | Sandi lama divalidasi; limiter `settings-password`; sesi lain dihapus | [01-auth-account](domains/01-auth-account/spec.md) |
| Ganti nomor HP akun nonaktif oleh Superadmin | Role `superadmin`, target nonaktif, bukan diri sendiri, bukan Superadmin utama; alasan wajib; audit tanpa nomor | [02-access-organization](domains/02-access-organization/spec.md) |
| Reset sandi manual | Cara verifikasi dan alasan wajib; kode tampil sekali; akun sendiri ditolak; aturan per pelaku di `UserPolicy` | [01-auth-account](domains/01-auth-account/spec.md), [02-access-organization](domains/02-access-organization/spec.md) |
| Pindah atau tautkan pasien ke akun lain | Izin khusus + alasan wajib + audit before/after | [01-auth-account](domains/01-auth-account/spec.md) |
| Nonaktifkan akun, ubah role | Pengaman Superadmin aktif terakhir; sesi dihapus | [02-access-organization](domains/02-access-organization/spec.md) |

### Undangan asisten

Pembuatan undangan oleh dokter pemilik dan oleh Admin cabang untuk dokter yang berpraktik aktif di cabangnya, lewat Policy `createForDoctor` (dokter di luar cabangnya 404, Superadmin 403; [02-access-organization §4.9](domains/02-access-organization/spec-aturan-operasional.md#49-undangan-asisten)). Kode 8 karakter dari alfabet `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` dibuat dengan `random_int`, disimpan sebagai SHA-256, dan tampil polos hanya pada respons JSON pembuatan (201, `Cache-Control: no-store`) tanpa flash, sesi, atau props. Penerimaan dibatasi limiter `assistant-invite-accept`. Log `access` tidak memuat kode atau hash. Aturan lengkap di [02-access-organization](domains/02-access-organization/spec.md).

## Otorisasi berlapis

Otorisasi ditegakkan di server berlapis; menyembunyikan tombol di UI bukan kontrol.

1. **Rute.** `auth` atau `guest`, `can:`/`->can(...)`, dan `throttle:` pada rute.
2. **Gerbang akun.** Ganti sandi awal, persetujuan data, onboarding asisten ([Gerbang akun](#gerbang-akun)).
3. **FormRequest / Policy.** Setiap aksi tulis dan setiap rute yang mensyaratkan login memeriksa Policy (lewat `authorize()` FormRequest, `->can()` pada rute, atau `Gate`).
4. **Lingkup data.** Query dan Policy memeriksa lingkup: `canOperatePractice`, `operableBy`, `ownsPatient`, kepemilikan kunjungan, status assignment.
5. **Output.** Hanya lewat Resource whitelist ([Privasi](#privasi)).

### Aturan

- **Policy wajib untuk aksi tulis.** Pengecualian sempit "operasi pada akun sendiri": ubah profil dan ganti sandi hanya dijaga login dan akun sesi (`$request->user()`), tanpa Policy, dengan syarat: operasi hanya menyentuh akun sesi, tidak menerima ID target dari input, dan ganti sandi mewajibkan sandi lama. `ProfileUpdateRequest` dan `PasswordUpdateRequest` tidak punya `authorize()`. Aturan penulisan kode di [05-code-style.md](05-code-style.md).
- **403 dan 404.** Tanpa izin atau peran: 403. Di luar lingkup, yaitu data yang pengguna tidak berhak tahu keberadaannya: 404. Pola ini dipakai 17 Policy (`Response::denyAsNotFound()` di `AppointmentPolicy`, `AppointmentSessionPolicy`, `BranchPolicy`, `DoctorAssistantAssignmentPolicy`, `DoctorAssistantInvitePolicy`, `DoctorPolicy`, `MedicalChangeRequestPolicy`, `MedicalEditDelegationPolicy`, `MedicalEditDelegationRequestPolicy`, `MedicalFilePolicy`, `PatientPolicy`, `PracticeSchedulePolicy`, `SystemSettingPolicy`, `TreatmentPolicy`, `UserPolicy`, `VisitPolicy`, `WhatsappConnectionPolicy`). Contoh: `VisitPolicy::inClinicalScope` memberi 403 bila peran atau izin salah dan 404 bila dokter atau asisten di luar lingkup; `MedicalFilePolicy::download` memberi 404 bagi pasien yang bukan pemilik atau lampiran tidak terlihat.
- **Halaman galat netral.** 403, 404, 419, 500, dan 503 pada permintaan halaman memakai `errors/show` dengan `{status, title, message}` dari `lang/id/errors.php` (`bootstrap/app.php`). Pesan exception, nama model, dan ID tidak pernah dikirim, sehingga 404 karena lingkup sama persis dengan 404 rute yang tidak ada. Permintaan JSON dan exception tak tertangani saat `APP_DEBUG=true` tidak berubah. Teks halaman galat di [design/05-ux-writing.md](design/05-ux-writing.md).
- **Model hak akses.** Hak berasal dari role ditambah cabang Admin, profil dokter, atau assignment asisten. Izin langsung per akun (di luar role) tidak ada. Operasi yang dikhususkan untuk Superadmin mensyaratkan role `superadmin`: buat cabang, status dokter global, ubah role dan cabang Admin serta pengaturan akun Admin lain, pengaturan sistem (kecuali kuota sesi cabangnya sendiri bagi Admin cabang), kondisi gigi, bank tindakan untuk semua cabang (tindakan bawaan dan tambahan Superadmin), teks persetujuan, dan WhatsApp nomor utama. Admin cabang boleh, hanya untuk cabangnya: membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu, status, dan jam buka cabangnya, mengatur kuota awal dan batas maksimal sesi cabangnya, menambah dan mengubah tindakan cabangnya di [bank tindakan](domains/06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa), dan mengundang asisten. Matriks hak per peran ada di [02-access-organization](domains/02-access-organization/spec.md#42-matriks-hak-akses). Keadaan aplikasi: izin langsung per akun sudah dihapus (satu pembersihan teraudit) dan operasi khusus Superadmin memeriksa role `superadmin` dan izinnya; hak Admin cabang di atas sudah berlaku: id cabang di luar lingkupnya ditolak 422, objek di luar lingkupnya 404, dan audit catatan itu tidak membuka id cabang lain.
- **Admin cabang dan WhatsApp.** Admin cabang mengatur WhatsApp cabangnya (status, scan QR, sambung ulang, hubungkan, hapus sesi) dan melihat serta mengelola antrean pemberitahuan cabangnya ("Kirim sekarang", "Kirim ulang"); antrean OTP hanya terlihat Superadmin dan tanpa tombol; nomor utama hanya Superadmin. Tabel hak di [12-whatsapp-service](domains/12-whatsapp-service/spec.md). Rute `admin/whatsapp` dijaga FormRequest dengan ability `view-whatsapp` (Superadmin dan Admin cabang), `manage-whatsapp-main` (hanya Superadmin; Admin cabang 403), dan `manage-whatsapp-branch` (Superadmin semua cabang; Admin cabang hanya cabangnya, cabang lain atau yang tidak ada 404). Rute antrean `admin.whatsapp.queue` memakai `view-whatsapp`; `admin.whatsapp.queue.send-now` dan `admin.whatsapp.queue.resend` memakai `manage-whatsapp-branch` atas cabang sesi potret baris kaitan, dan `request_id` yang tidak ada di tabel kaitan (termasuk semua OTP) 404. Keempat rute cabang berparameter dan kedua rute pesan berparameter masuk matriks IDOR di bawah.
- **Admin cabang tidak mengatur akun Admin lain.** Hanya Superadmin yang mengubah role, cabang, atau akun Admin, supaya Admin cabang tidak dapat menaikkan haknya sendiri; hak Admin cabang atas cabangnya tidak mencakup rekam medis dan tidak mencakup menambah cabang. Aturan di [02-access-organization](domains/02-access-organization/spec.md#43-admin-cabang).
- **Superadmin hanya membaca klinis.** Superadmin (pemilik klinik) membaca semua data medis di semua cabang dengan role `superadmin` **dan** izin `medical-records.view` (`User::readsAllClinicalRecords()`), tidak dapat mengubah apa pun, dan setiap pembukaan dicatat ([06](domains/06-clinical-records/spec.md)). Aksi tulis menolaknya 403 walau izin diberikan manual; tidak ada bypass lewat `Gate::before`. Admin cabang tanpa akses klinis: penjaga klinis memeriksa role dokter atau asisten lebih dulu sehingga Admin tertutup walau diberi izin klinis.
- **Admin tanpa cabang.** `Gate::before` yang didaftarkan di `AppServiceProvider::register()` menolak semua kemampuan akun ber-role `admin` (bukan Superadmin, dokter, atau asisten) tanpa baris cabang. Gerbang ini tidak pernah mengembalikan `true`. Pendaftarannya di `register()` (bukan `boot()`) membuatnya berjalan sebelum `before` milik Spatie Permission yang mengembalikan `true` untuk pemegang izin. Halaman profil, ganti sandi, dan keterangan akun tetap terbuka.
- **Admin cabang di luar cabang.** Objek di luar cabang Admin: 404. Lingkup ditegakkan di Policy, FormRequest, Action, dan query.
- **Praktik nonaktif.** `canOperatePractice` menolak dokter, Admin, atau asisten bila relasi `doctor_branches`, dokter, atau cabang nonaktif (dokter nonaktif menutup praktiknya di semua jalur; Superadmin dikecualikan untuk pemulihan operasional) dan mewajibkan asisten memiliki assignment aktif pada pasangan dokter dan cabang lewat query tanpa cache. Pendaftaran baru ke praktik nonaktif ditolak untuk semua pelaku.
- **Assignment dicabut.** Policy membaca status assignment setiap request (tanpa cache izin per assignment), sehingga akses hilang langsung. Cache permission Spatie di-reset setelah perubahan role dan izin.
- **Notifikasi.** Panel dan tandai dibaca hanya menyentuh notifikasi milik akun sesi; ID notifikasi milik orang lain: 404.
- **JSON kalender asisten.** `staff.calendar.appointments.show` dan `staff.calendar.appointments.visit-history` dijaga `AppointmentPolicy::viewForStaff` (riwayat juga `medical-records.view` dan `VisitPolicy`), bukan role.
- **Matriks IDOR.** Setiap rute berparameter baru wajib masuk dataset `tests/Feature/Access/IdorTest.php` (ubah ID di URL di luar lingkup tidak membuka data).
- **Aksi per pelaku atas akun lain** (reset sandi, ubah role, nonaktif) diatur satu sumber `UserPolicy::canManage`; tabel di [02-access-organization](domains/02-access-organization/spec.md). Aturan delegasi edit medis dan akun dokter sekaligus asisten di [06-clinical-records](domains/06-clinical-records/spec.md).

### Polling

Semua endpoint polling memakai pembatas `polling` dan wajib login, kecuali dua pengecualian. Pengecualian pertama, ringkasan jadwal umum `GET polling/sessions/{session}/summary`, boleh tanpa login dengan syarat: hanya angka tanpa identitas pasien (tujuh field `session_id`, `queue_version`, `capacity`, `remaining_capacity`, `current_queue_number`, `server_time`, `delay_minutes` di `SessionSummaryResource`), hanya membaca, dan dibatasi jumlah permintaannya. Arsitektur polling di [02-architecture.md](02-architecture.md#polling).

Pengecualian kedua, hasil kirim Kode OTP `GET polling/password-reset/otp-delivery`, hanya untuk tamu (`guest`) dengan syarat: tanpa parameter di alamat, hanya membaca sesi pemulihan pemanggil sendiri (tanpa sesi itu: 302 ke Lupa password) dan hanya menulis ke sesi itu hasil kirim yang sudah pasti (`delivery_result`), jawabannya hanya `{"state": "sending"|"sent"|"failed"}` tanpa nomor, kode, `request_id`, atau identitas akun, nilainya dinilai dengan aturan anti-enumerasi yang sama untuk nomor terdaftar dan tidak ([01-auth-account](domains/01-auth-account/spec.md#pemulihan-dengan-kode-otp)), tidak menulis database, cache, atau log; kunci hasil beku tidak pernah dikirim ke browser dan permintaan kode baru menghapusnya (penyimpanan sesi oleh framework di akhir permintaan, termasuk penulisan hasil beku: sisa risiko di [12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.11 butir 8, [OQ-111](09-open-items.md#oq-111)), dan dibatasi pembatas `polling`.

Syarat "hanya membaca" dipenuhi: `SessionSummaryController` tidak menulis apa pun, jadi permintaan tamu tidak mengubah status atau versi antrean. Penandaan Terlambat hanya oleh scheduler tiap menit dan oleh endpoint yang wajib login. Aturan antrean di [05-queue](domains/05-queue/spec.md).

Jadwal mundur sesi tampil kepada pasien dan pengunjung jadwal umum di website hanya sebagai menit perkiraan; alasan dan nama pemasangnya tidak pernah tampil kepada mereka (aturan tampilan di [05-queue](domains/05-queue/spec.md) dan [04-booking](domains/04-booking/spec.md)). Server hanya mengirim `delay_minutes` ke respons untuk pasien dan jadwal umum.

## Privasi

Prinsip: data medis tertutup secara default; data keluar hanya lewat Resource whitelist; yang tidak boleh diketahui pengguna tidak muncul di respons, urutan, pencarian, notifikasi, log, maupun pesan WhatsApp.

| Kontrol | Implementasi |
|---|---|
| Whitelist output | Semua data ke frontend lewat API Resource per audiens; resource pasien tidak memuat `internal_note` sama sekali. Aturan kode di [05-code-style.md](05-code-style.md) |
| Antrean | Pasien hanya menerima `current_queue_number` dan `queue_number` miliknya, tanpa nama atau ID pasien lain |
| Akun keluarga | Pemilik akun hanya melihat pasien dengan `account_user_id` akunnya; setelah pasien dipindah, akses hilang seketika |
| Notifikasi | Tanpa isi klinis. Resource notifikasi hanya `{id, patient_name, message, created_at, read_at, url}` |
| Pencarian pasien oleh petugas (walk-in) | Seluruh pasien klinik, identitas saja, tanpa NIK atau data klinis; dokter murni ditolak 403 pada halaman, pencarian pasien, dan simpan walk-in. Aturan di [04-booking](domains/04-booking/spec.md) |
| Halaman Pasien petugas | Cari global identitas saja. Detail dan ubah identitas hanya untuk pasien yang pernah terdaftar di praktik yang dapat dioperasikan petugas atau dibuat petugas itu (Superadmin berizin semua); selain itu 404 |
| Kolom cari daftar | Kata cari hanya dicocokkan ke kolom yang tampil (`ListSearch::apply`; `%`, `_`, `\` dicari apa adanya). Tidak mencari data klinis atau yang tersamar: riwayat dan kontrol mencari dokter, cabang, nama anggota, nama berkas (bukan keluhan, diagnosis, saran kontrol, isi catatan); permintaan perubahan medis mencari nama pasien, No. RM, nama pengaju (bukan alasan atau nilai klinis); pengiriman WhatsApp mencari kode galat dan label status (bukan nomor tujuan); undangan asisten hanya mencari cabang. Panjang `q` dibatasi di `SearchListRequest` |
| Urut kolom daftar | Hanya kolom di whitelist `ListSort` pegangan FormRequest; kolom lain atau arah selain `asc`/`desc` adalah galat validasi, tidak pernah `orderBy` mentah. Urutan tidak boleh membocorkan data klinis (kolom klinis atau di luar hak baca tidak masuk whitelist; `sort=last_visit` di `staff/patients` ditolak) dan tidak memperluas lingkup (lingkup dan filter diterapkan sebelum urutan) |
| Aksi massal | `POST staff/appointments/approve-selected` dan `no-show-selected`: 1 sampai 20 ID unik; ID diambil lewat lingkup pelaku lalu tiap baris diproses Action dan Policy yang sama dengan aksi tunggal; ID tidak ada, di luar lingkup, atau ditolak Policy mendapat satu alasan yang sama agar keberadaan baris tidak bocor |
| Ekspor | Ekspor operasional tanpa kolom klinis dan tanpa nama, HP, atau No. RM pasien. Pengecualian tunggal: bagian "Tindakan terbanyak" (agregat per nama tindakan bank, ditambah satu angka kunjungan yang tindakannya hanya ditulis bebas, tanpa isinya) hanya bila pengguna juga boleh melihatnya di layar. Sel teks diawali `=`, `+`, `-`, `@` diberi awalan `'`; `Cache-Control: private, no-store`; `nosniff`; setiap unduhan diaudit. Aturan di [10-reports-audit](domains/10-reports-audit/spec.md) |
| NIK | Disimpan tanpa enkripsi kolom agar dapat dicari petugas; opsional. NIK unik bila diisi dan boleh kosong, dijaga indeks unik `patients_nik_unique`; NIK persis sama tidak dapat dibuat ganda (petugas memakai data lama atau mengosongkan NIK). Aturannya dimiliki [Akun dan autentikasi](domains/01-auth-account/spec.md#pasien-yang-mirip-dan-nik-unik). Pasien sendiri hanya melihat pesan netral tanpa data pasien lain (aturan di tautan yang sama). |
| Data lokal dan demo | Hanya data fiktif; tidak ada data pasien nyata di local, testing, dan staging |
| Log aplikasi | `storage/logs` tidak boleh memuat isi rekam medis, sandi, OTP, token, atau nomor HP lengkap. Level log per lingkungan (variabel `LOG_LEVEL`): [02-architecture §Level log per lingkungan](02-architecture.md#level-log-per-lingkungan); `config/logging.php` memakai `debug` bila variabel tidak diisi, jadi nilai wajib diisi di berkas lingkungan |
| Hapus permanen | Data medis tidak pernah dihapus permanen oleh aplikasi dan tidak memakai soft delete. Hapus permanen hanya untuk data bukan medis: catatan aktivitas menurut masa simpan per kelompok ([Audit](#audit)), catatan pengiriman WhatsApp menurut masa simpan baris "Pengiriman WhatsApp" ([Kelompok dan masa simpan](#kelompok-dan-masa-simpan)), sesi login kedaluwarsa, pengecualian jam buka cabang yang dihapus, dan baris jam buka mingguan untuk hari yang ditandai tutup ([aturan jam buka](domains/02-access-organization/spec-aturan-operasional.md#414-jam-buka-cabang)). Aturan umum di [03-data-model.md](03-data-model.md) |
| Retensi dan penghapusan data nyata | Kebijakan retensi dan hak atas salinan rekam medis belum diputuskan ([Hal terbuka](#hal-terbuka)) |

### Privasi (OTP)

- Respons permintaan OTP sama untuk semua nomor: pesan dan waktu seragam untuk nomor terdaftar dan tidak (anti-enumerasi). Jeda kirim ulang bertahap dan batas per jam per nomor serta per IP ([Auth](#auth); angkanya: [01-auth-account AUTH-11](domains/01-auth-account/spec.md#3-kebutuhan)); alur rinci di [01-auth-account](domains/01-auth-account/spec.md). Hasil kirim di Verifikasi kode juga seragam: diungkap setelah waktu tunggu yang sama untuk semua nomor ([01-auth-account](domains/01-auth-account/spec.md#pemulihan-dengan-kode-otp)). Teks netral baku: "Jika nomor terdaftar, kode dikirim lewat WhatsApp." (`resources/js/pages/auth/verify-otp.tsx`).
- Kode OTP tidak pernah masuk log, `activity_log`, respons, `whatsapp_delivery_attempts`, sesi, atau pesan exception. Kode dikirim ke antrean layanan WhatsApp sebagai isi pesan, dan isi itu dikosongkan begitu pesan diterima atau gagal final ([12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.13). Hanya hash yang tersimpan di `otp_challenges`.
- Status kirim yang dicatat dan ditampilkan hanya `accepted_by_client` (diterima klien WhatsApp), tidak pernah "terkirim" atau "dibaca".
- Token reset: 64 heksadesimal acak, disimpan sebagai SHA-256, 15 menit, sekali pakai; token asli berada di sesi server.
- Kode reset manual: 8 karakter huruf besar dan angka tanpa karakter mirip (`0/O`, `1/I/L`), disimpan SHA-256, 15 menit, maksimal 5 salah, sekali pakai. Kode tampil sekali di dialog (respons JSON 201, `Cache-Control: no-store`), tidak dikirim lewat WhatsApp atau notifikasi, dan tidak masuk log, audit, notifikasi, props halaman berikutnya, atau pesan exception. Respons gagal di halaman `auth/reset-code` (route `password.manual-code.store`, `POST reset-code`) netral (tidak membedakan nomor tidak terdaftar, kode salah, atau kedaluwarsa). Setelah sandi baru disimpan, sesi lain dihapus dan sesi dirotasi.

### Privasi (di layar)

Aturan tampilan privasi di layar: antrean publik tidak menampilkan identitas pasien lain; kode (undangan, reset, OTP) tidak ditampilkan ulang atau disimpan di riwayat browser; catatan internal tidak pernah tampil ke pasien; nama pasien selalu disebut pada konteks keluarga agar anggota keluarga tidak tertukar. Kalimat dan komponen tampilannya di [design/05-ux-writing.md](design/05-ux-writing.md) dan [design/06-accessibility.md](design/06-accessibility.md).

### Privasi (klinis)

- Data klinis (keluhan, diagnosis, tindakan, catatan, odontogram, data periodontal, jenis gigi) hanya dibaca dokter pemilik kunjungan, asisten dalam lingkup praktik dan izin, serta dokter yang pernah menangani pasien yang sama (baca saja, diaudit). Superadmin membaca semua (baca saja, diaudit). Admin cabang tidak membaca data klinis.
- Daftar dan pencarian pasien tidak membocorkan data klinis: kolom "Kunjungan terakhir" hanya berisi kunjungan dalam lingkup baca klinis petugas itu dan tidak dikirim sama sekali bagi pengguna tanpa hak baca klinis; urutan kolom tidak boleh membuka urutan data klinis (lihat tabel di atas).
- Catatan internal kunjungan dokter lain dikirim `null`.
- Setiap pembukaan data dokter lain menulis satu baris audit `view_cross_doctor_history` sebelum respons dikirim, dan setiap pembukaan data medis oleh Superadmin menulis `view_medical_records`; gagal menulis log menggagalkan permintaan. Aturan lengkap di [06-clinical-records](domains/06-clinical-records/spec.md).
- Cetak PDF ringkasan kunjungan memakai Policy `view` yang sama dengan halaman kunjungan, `Cache-Control: private, no-store`, `nosniff`, nama berkas tanpa nama pasien, dan menulis satu baris audit `print_visit_summary` tanpa isi klinis.
- Jawaban riwayat satu gigi memakai `Cache-Control: private, no-store` ([07 backend.md §5.6](domains/07-odontogram/backend.md#56-riwayat-satu-gigi-json)).
- Profil pasien petugas dan detail kunjungan menampilkan data sesuai izin; sakelar visibilitas hanya untuk dokter pemilik atau asisten dengan delegasi `can_manage_visibility`.

### Privasi (medis)

- Pasien hanya menerima field catatan medis yang visibel. Bawaan tertutup: tanggal, dokter, dan jadwal kontrol terlihat; `summary` dan `recommendation` terlihat menurut default enum; sisanya tersembunyi sampai ditandai. Odontogram dan data periodontal tersembunyi sampai ditandai terlihat. Catatan internal (`internal_note`) tidak pernah terlihat pasien dan tidak pernah dapat didelegasikan atau diubah visibilitasnya (422).
- Lampiran bersifat privat sampai ditandai terlihat pasien ([File](#file)).
- Ringkasan untuk pasien lewat `PatientVisitResource` yang hanya memuat field yang efektif terlihat. Istilah dan enum field di [06-clinical-records](domains/06-clinical-records/spec.md) dan [07-odontogram](domains/07-odontogram/spec.md).
- Audit jenis gigi pasien dicatat sebagai jejak medis ([Audit](#audit)).

### Privasi (WhatsApp)

- Pesan pemberitahuan perubahan pendaftaran berisi nama pasien, jadwal, dokter, cabang, dan alasan yang diisi petugas. Tidak ada data klinis (keluhan, diagnosis, tindakan, catatan medis). Pesan dikirim lewat WhatsApp dari nomor klinik atau cabang. Alasan petugas ikut terkirim; kolom Alasan memberi petunjuk bahwa alasan ikut dikirim dan tidak boleh memuat keluhan atau hal medis. Pesan jadwal mundur hanya memuat perkiraan menit, tanpa alasan petugas. Teks persetujuan data tidak mengatur pengiriman ini ([Hal terbuka](#hal-terbuka)). Alur dan teks pesan di [09-notifications](domains/09-notifications/spec.md) dan [12-whatsapp-service](domains/12-whatsapp-service/spec.md).
- Nomor tujuan tersamar di log service dan di layar daftar (`mask-phone`, contoh `6281****7890`); isi pesan tidak pernah masuk log. Nomor tujuan lengkap tersimpan di database service, juga setelah pesan selesai dan dilaporkan, sedangkan isi pesan dikosongkan; aplikasi hanya menyimpan nomor tersamar di catatan pengiriman, dan log tidak pernah memuat nomor lengkap; log galat database hanya memuat kelas dan kode galat, tidak pesannya. Laporan hasil dan pertanyaan `message.check` dari service ke aplikasi memuat nomor lengkap lewat jaringan internal; log service untuk pertanyaan itu (`message_check`) tidak memuat nomor, lengkap maupun tersamar, dan tidak memuat isi pesan. Catatan pengiriman tanpa isi pesan dan tanpa kode OTP.
- ID akun WhatsApp (JID) dan nama akun WhatsApp tidak masuk log teknis service maupun log aplikasi. Log service dijaga test (`whatsapp-service/test/whatsapp-connection.test.ts:799`, `whatsapp-service/test/session-routes.test.ts:415–430`); log aplikasi untuk WhatsApp hanya memuat kode galat, kunci sesi, atau `request_id` ([02-architecture §Level log](02-architecture.md#level-log-per-lingkungan)). Jejak aksi di halaman Audit log (kelompok `whatsapp`; aksi `reset_whatsapp_pairing`, `connect_whatsapp_session`, `delete_whatsapp_session`, `open_whatsapp_qr`, `send_whatsapp_message_now`, dan `resend_whatsapp_message`) hanya memuat `session` (`main` atau `branch:<id>`, tanpa nomor), `result`, `device_unlinked` (hanya aksi sesi), dan `error_code`, jadi juga tanpa QR, JID, atau nama akun WhatsApp; isi dan aturan audit itu milik [10-reports-audit/spec-audit-aksi.md](domains/10-reports-audit/spec-audit-aksi.md) §4.3.
- Data akun pengirim (nomor dan nama akun WhatsApp) hanya ditampilkan di halaman WhatsApp admin, diambil dari service saat halaman dibuka, dan tidak disimpan website. Superadmin melihat semua nomor, Admin cabang hanya nomor cabangnya; nomor di tabel tampil tersamar (`0812••••7890`). Tampilan tabel per cabang ada di [12-whatsapp-service/ui.md](domains/12-whatsapp-service/ui.md) §2 dan hak Admin cabangnya di [12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §2. Riwayat akun WhatsApp tidak disimpan.
- Tabel nomor di halaman admin WhatsApp menampilkan nomor pengirim tersamar ([12-whatsapp-service/ui.md](domains/12-whatsapp-service/ui.md) §2.A). Halaman memakai `Cache-Control: no-store`. Hanya rute QR sesi yang mengirim kode QR (data URL) dalam prop `pairing.qr` saat sesi itu berstatus `needs_pairing`. Halaman status tidak memuat kode QR.
- Risiko akun tidak resmi dan pemblokiran nomor diterima ([Risiko yang diterima](#risiko-yang-diterima)).

## File

| Kontrol | Implementasi |
|---|---|
| Lokasi | Disk `medical`: `storage_path('app/private/medical')`, `visibility` private, `serve` false, `throw` true, tanpa `url`; tidak di `public/` dan tanpa `storage:link` untuk disk ini |
| Tipe | `mimes:jpg,jpeg,png,pdf` dan `mimetypes:image/jpeg,image/png,application/pdf` (isi, bukan ekstensi) di `StoreMedicalFilesRequest` |
| Ukuran | `max:` `clinic.medical_file_max_kilobytes` (10240 KB). Batas PHP server harus lebih besar ([07-environments.md](07-environments.md#produksi-sebelum-data-nyata)) |
| Nama | Nama di disk acak 40 karakter + ekstensi dari isi; nama asli hanya metadata tersanitasi |
| Unduh | Satu-satunya jalan baca: `GET files/{media}/download` → `MedicalFilePolicy::download` → stream. Gambar `inline`, selain itu `attachment`; selalu `X-Content-Type-Options: nosniff` dan `Cache-Control: private, no-store`; nama unduhan = nama asli + ekstensi |
| Akses | Staf: `medical-files.manage` + lingkup kunjungan. Pasien: pemilik akun pasien kunjungan dan lampiran terlihat. Di luar lingkup atau tersembunyi: 404; tanpa izin atau peran: 403 |
| Audit | Unggah, ubah visibilitas, dan unduh diaudit di log `medical-files`; file fisik hilang: 404 tanpa audit |
| Hapus | Tidak ada route hapus atau ganti; penggantian = unggah baru dan sembunyikan yang lama |
| Penyimpanan | Lampiran tetap di disk privat server, tanpa URL publik dan tanpa penyimpanan awan; unduh hanya lewat otorisasi. Cadangan wajib saat produksi ([07-environments.md](07-environments.md#produksi-sebelum-data-nyata)) |

Route bawaan Laravel `storage/{path}` melayani disk `local` (default kit, `serve` true, root `storage/app/private`) yang memuat folder `medical/`. Tanpa URL bertanda tangan jawabannya 403 (development) atau 404 (production), jadi lampiran tidak terbuka. Kode yang kelak membuat `Storage::disk('local')->temporaryUrl()` untuk path `medical/` akan menghasilkan URL valid; hal itu dilarang. Aturan unggah dan unduh per domain di [06-clinical-records](domains/06-clinical-records/spec.md).

## Header keamanan global

Middleware global `App\Http\Middleware\SetSecurityHeaders` dipasang di awal urutan di `bootstrap/app.php` agar respons pemeliharaan 503 juga mendapat header. Middleware memasang header setelah menerima respons dari aplikasi. nginx dan web server tidak memasang ulang header ini agar aturannya tidak bertabrakan.

- `Strict-Transport-Security: max-age=31536000` hanya untuk permintaan HTTPS di produksi, tanpa `includeSubDomains` atau `preload`.
- `Content-Security-Policy-Report-Only` hanya untuk pelaporan, tanpa `report-uri` atau `report-to`. Tidak ada pengiriman laporan ke server. Kebijakan dasar `default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'` mencakup aset Vite, font lokal, gambar QR WhatsApp dan gaya sebaris.
  - Di lingkungan lokal saat server Vite aktif, sumber skrip, gaya, font dan koneksi juga mencakup alamat server Vite. Skrip sebaris diperlukan untuk React Refresh dan koneksi WebSocket untuk pembaruan langsung.
  - Khusus HTML `/up`, halaman bawaan Laravel memakai `default-src 'self'; script-src https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4; style-src 'unsafe-inline' https://fonts.bunny.net; font-src https://fonts.bunny.net`.
- `X-Frame-Options: DENY` mencegah pembingkaian halaman.
- `Referrer-Policy: strict-origin-when-cross-origin` membatasi informasi alamat yang dikirim ke situs lain.

`X-Content-Type-Options: nosniff` tidak termasuk header global; header itu tetap dipasang per respons (lihat [File](#file)). Pemeriksaan header respons akhir tetap masuk daftar periksa sebelum data nyata ([Checklist](04-security-privacy-checklist.md#checklist) butir 10; [07-environments.md](07-environments.md#produksi-sebelum-data-nyata)).

## Audit

Aplikasi memakai `spatie/laravel-activitylog`; `log_name` per kelompok agar akses audit dapat dibatasi. Daftar peristiwa per kelompok, properti, dan lingkup lihat di [10-reports-audit](domains/10-reports-audit/spec.md); tampilan halaman audit di sana juga.

### Kontrol

- Aksi sensitif diaudit atomik dengan perubahannya (gagal audit membatalkan perubahan).
- Objek hanya tipe berlabel + ID; pelaku hanya nama akun. Tidak ada penulis audit yang menyimpan sandi, OTP, token, kode reset, nomor HP, QR, atau secret.
- Halaman audit hanya membaca dan memakai whitelist per kelompok (`AuditLogResource`): kelompok atau deskripsi tak dikenal `restricted`, ditambah penyapu rekursif kunci bernama `password|otp|token|secret|hash`. Nilai klinis dan identitas pasien di `activity_log` tidak pernah dikirim ke halaman.
- Kelompok `medical-records` dan `medical-files` tidak pernah diberi cabang dan selalu disaring ulang saat dibaca.
- Pembaca dibatasi per peran dan cabang atau praktik (`BranchAuditScope`, `PracticeAuditScope`, `AuditLogViewerScope`); lingkup tanpa klausul mengembalikan nol baris. Hak lihat tidak berubah oleh aturan masa simpan.
- Audit jenis gigi pasien (`update_patient_dentition`) ditulis di kelompok `medical-records` (tidak dibersihkan; jejak lama dipindah dari `patients`); isinya tersembunyi penuh dan Admin, dokter, dan asisten tidak melihatnya. Aturan di [06-clinical-records](domains/06-clinical-records/spec.md) dan [07-odontogram](domains/07-odontogram/spec.md).

### Kelompok dan masa simpan

Bagian ini pemilik aturan masa simpan per kelompok; berkas lain menautkan ke sini. Kelompok = saringan halaman Audit log (`lang/id/audit-log.php`). Masa simpan diatur per kelompok oleh Superadmin saja.

| Label | `log_name` | Masa simpan | Dapat diatur |
|---|---|---|---|
| Rekam medis | `medical-records` | Selamanya | Tidak (terkunci) |
| Berkas medis | `medical-files` | Selamanya | Tidak (terkunci) |
| Hak ubah rekam medis | `medical-edit-rights` | Selamanya | Tidak (terkunci) |
| Pengaturan sistem | `system-settings` | Selamanya | Tidak (terkunci) |
| Akun & login | `auth` | 365 hari | Ya |
| Hak akses | `access` | 365 hari | Ya |
| Jadwal & sesi | `schedules` | 365 hari | Ya |
| Pengaturan dokter | `doctor-settings` | 365 hari | Ya |
| Pendaftaran | `appointments` | 365 hari | Ya |
| Data pasien | `patients` | 365 hari | Ya |
| Cabang | `branches` | 365 hari | Ya |
| Kondisi gigi | `tooth-conditions` | 365 hari | Ya |
| Bank tindakan | `treatments` | 365 hari | Ya |
| Teks persetujuan | `consents` | 365 hari | Ya |
| WhatsApp | `whatsapp` | 365 hari | Ya |
| Laporan | `reports` | 365 hari | Ya |
| Pengiriman WhatsApp | catatan pengiriman | 1 tahun | Ya (bukan kelompok terkunci) |

Aturan:

1. Pilihan tetap: 1, 2, 3, 5, 10 tahun, atau Selamanya. Tidak ada nilai di bawah 1 tahun dan tidak ada isian angka bebas.
2. Kelompok terkunci ditolak di server (validasi dan Action), bukan hanya disembunyikan di UI; di UI tampil terkunci "Selamanya".
3. Jejak hak ubah rekam medis (pemberian, pencabutan termasuk pencabutan berantai dari `revoke_assignment`, permintaan, persetujuan, dan penolakan permintaan delegasi edit medis) disimpan selamanya di kelompok `medical-edit-rights` yang terkunci, termasuk catatan lama yang dipindah satu kali; `revoke_assignment` sendiri tetap di `access`.
4. Setiap perubahan masa simpan diaudit di `system-settings` (aktor, kelompok, nilai lama dan baru). Nilai sama: tanpa audit.
5. Memperpendek masa simpan wajib menampilkan peringatan dengan perkiraan jumlah catatan yang akan terhapus ("tidak bisa dikembalikan") dan konfirmasi Superadmin. Penghapusan tetap terjadi di jadwal harian 03:00 zona klinik; tidak ada penghapusan seketika.
6. Kelompok terkunci dan nilai "Selamanya" tidak pernah dihapus, termasuk oleh perintah manual `activitylog:clean`.
7. Nilai bawaan 365 hari untuk kelompok yang dapat diatur; "Pengiriman WhatsApp" bawaan 1 tahun.
8. Halaman pengaturan milik [11-admin-settings](domains/11-admin-settings/spec.md); tampilan audit milik [10-reports-audit](domains/10-reports-audit/spec.md). Bentuk penyimpanan nilai: satu kunci `audit_retention` di pengaturan sistem (peta `log_name` atau `whatsapp-deliveries` → tahun atau Selamanya); `log_name` kosong atau tak dikenal tetap 365 hari.

**Keadaan aplikasi.** Penyimpanan nilai, pembersihan terjadwal, rute simpan, dan props layar masa simpan ditulis hanya di [10-reports-audit/spec.md](domains/10-reports-audit/spec.md) §4.4 ("Keadaan kode sekarang").

Baris masa simpan "Pengiriman WhatsApp" sudah ada di kode (kunci `whatsapp-deliveries`, hanya Superadmin) dan catatan pengirimannya dibersihkan perintah harian 03:00 yang terpisah dari `activitylog:clean` ([12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §6.A). Tabel `appointment_events` ([04-booking/data](domains/04-booking/data.md)) menyimpan transisi status dan antrean; tabel itu bukan activitylog dan tidak ikut pembersihan. Riwayat jadwal mundur (`session_delay_histories`) juga data domain sesi, bukan catatan aktivitas, dan tidak ikut pembersihan ([03-schedule-sessions/data](domains/03-schedule-sessions/data.md#1-tabel-milik-domain)).

Tabel kaitan pesan WhatsApp `appointment_whatsapp_messages` ([09-notifications/data.md](domains/09-notifications/data.md) §1.2) disimpan selamanya beserta isinya (alasan petugas dan nomor tersamar), bukan baris pengaturan masa simpan, dan tidak ikut `activitylog:clean` maupun `app:clean-whatsapp-delivery-attempts` (D-851, keputusan user 19 Des 2026).

Kebijakan penghapusan data nyata ([OQ-10](09-open-items.md#oq-10)) tetap terbuka dan wajib diputuskan sebelum data nyata. Pilihan masa simpan 10 tahun atau Selamanya tidak menjawab [OQ-10](09-open-items.md#oq-10).

## Secret

- `.env`, `.env.staging`, dan `whatsapp-service/.env.staging` tidak di-commit; nilainya tidak pernah disalin ke dokumen, laporan, atau Git. Berkas contoh (`.env.example`, `.env.staging.example`, `whatsapp-service/.env.example`, `whatsapp-service/.env.staging.example`) hanya memuat nama variabel tanpa nilai rahasia.
- `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, dan `WHATSAPP_SERVICE_SECRET` dibangkitkan acak per lingkungan. `WHATSAPP_SERVICE_SECRET` memakai nama yang sama di sisi Laravel (`config/services.php`) dan di service. Sandi database service (`WHATSAPP_DB_PASSWORD`) juga acak per lingkungan dan tidak pernah ditampilkan: lokal diisi `app:whatsapp-setup`, staging dengan `openssl rand -hex 32` langsung ke berkas env service.
- `whatsapp-service/.env` diberi izin `0600` oleh `app:whatsapp-setup` (`WhatsappSetupCommand`), baik berkas baru maupun lama; izin `.env` akar dipertahankan. `whatsapp-service/.env.staging` diberi izin `0600` pada langkah pembuatannya ([07-environments-whatsapp.md](07-environments-whatsapp.md) §Langkah pemasangan); perintah itu tidak menyentuhnya.
- Akun Superadmin pertama hanya lewat `php artisan app:create-superadmin`; tidak ada kredensial di seeder atau kode kecuali akun demo. Akun demo (termasuk Superadmin demo) hanya di local, testing, dan staging (`DatabaseSeeder`, `DemoDataSeeder`); di production seeder demo tidak berjalan.
- Folder sesi Baileys `whatsapp-service/storage/auth/` diabaikan Git dengan permission 700 (`process.umask(0o077)` di `server.ts`; `chmod 700` di `whatsapp-service/Dockerfile`). Tiap sesi punya folder sendiri `storage/auth/<kunci>/` (`main`, `branch:<id>`) dengan permission 700, dan arsip sesi yang diputus atau di-reset `storage/auth/<kunci>-logged-out-<waktu>/` juga 700. Nama folder hanya dari kunci sesi yang lolos validasi ([domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.10). Sesi disimpan lokal tanpa cadangan.
- Service WhatsApp mengikat `HOST` (bawaan `127.0.0.1`) dan `PORT` (bawaan 3001). Staging memakai `HOST=0.0.0.0` di jaringan container dan tidak memublikasikan port ke luar container (`docker-compose.staging.yml`). Container `whatsapp` staging memuat berkas env sendiri `whatsapp-service/.env.staging` (`env_file`), bukan `.env.staging` milik container aplikasi, sehingga layanan yang tersambung ke internet tidak memegang sandi database aplikasi dan sandi root MySQL.
- Akun database service WhatsApp: hanya berhak pada database WhatsApp (dibuat `docker/mysql/whatsapp-database.sh`, hak diberikan per database dengan garis bawah di-escape); kredensial hanya di berkas env service (`WHATSAPP_DB_*`). Sambungannya selalu TLS. Tanpa konfigurasi database yang sah service menolak menyala. Kode antreannya menyala bersama service dan menerima OTP lupa sandi dari aplikasi; database yang mati membuat OTP gagal dikirim dengan jujur.
- MySQL staging hanya dipublikasikan ke `127.0.0.1` (port 3307) dan MySQL lokal ke `127.0.0.1`.
- Stack trace: nilai `zend.exception_ignore_args` dan `SESSION_ENCRYPT` untuk production diatur sebagai syarat sebelum data nyata ([Checklist](04-security-privacy-checklist.md#checklist) butir 13).

## Hal terbuka

| Topik | Rujukan |
|---|---|
| Kebijakan retensi dan penghapusan data nyata, hak atas salinan rekam medis | [OQ-10](09-open-items.md#oq-10) |
| Hosting, retensi log, dan biaya | [OQ-14](09-open-items.md#oq-14) |
| Tinjauan privasi teks persetujuan: nama pasien, jadwal, dokter, cabang, dan alasan petugas dikirim lewat WhatsApp tetapi teks persetujuan tidak diubah | [OQ-161](09-open-items.md#oq-161) |
| Telaah hukum dasar pemrosesan, hak pasien, prosedur insiden, dan risiko pihak ketiga (rujukan PDP dan Permenkes hanya baseline) | [OQ-18](09-open-items.md#oq-18) |
| Risiko tulis ulang sesi login database pada permintaan paralel (ukur dulu, lalu putuskan) | [OQ-111](09-open-items.md#oq-111) |
