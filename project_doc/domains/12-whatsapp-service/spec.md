# Domain 12 — Service WhatsApp: spec

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa batas, aturan, status, dan istilah service WhatsApp serta pengiriman OTP dan pemberitahuan lewat WhatsApp. |
| Sumber kebenaran | `whatsapp-service/src/`, `app/Integrations/`, `app/Actions/Otp/`, `config/services.php:33-40`, `config/clinic.php:34-50`, `app/Actions/Whatsapp/CheckWhatsappConnections.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [01-auth-account/spec.md](../01-auth-account/spec.md), [09-notifications/spec.md](../09-notifications/spec.md), [11-admin-settings/spec.md](../11-admin-settings/spec.md), [10-reports-audit/spec.md](../10-reports-audit/spec.md), [02-architecture.md](../../02-architecture.md), [04-security-privacy.md](../../04-security-privacy.md), [09-open-items.md](../../09-open-items.md) |

Cara membaca berkas domain ini: setiap berkas memisahkan dua hal, dan tiap bagian menyebut sendiri keadaan kodenya.
- **A. Keadaan sekarang (kode):** keadaan kode sekarang, dengan `path:baris`. Aplikasi memakai antrean service untuk OTP dan rute sesi untuk status semua sesi, QR, sambung ulang, hubungkan, dan hapus sesi nomor utama dan nomor cabang; hak per nomor dan baris tabel nomor berlaku di server dan layar.
- **B. Rancangan disetujui user:** aturan yang sudah **disetujui user**, bukan usulan; sebagian sudah ada di kode service dan teruji, sebagian belum. Sudah di kode service dan teruji: banyak sesi (§4.10), database dan antrean service (§4.11 sampai §4.13), rute antrean dan rute sesi, laporan `message.final` (§4.14), dan tanda tangan yang mengikat metode dan jalur (§4.1). Penerima laporan `message.final` di Laravel sudah ada di kode dan teruji (§4.14). Pemberitahuan perubahan pendaftaran dari aplikasi sudah di kode (`app/Jobs/SendAppointmentWhatsapp.php`, [09-notifications/backend.md](../09-notifications/backend.md) §6.3). Antrean pesan (daftar menunggu, daftar gagal, "Kirim sekarang", "Kirim ulang") sudah di kode dan teruji (§4.19), termasuk halaman `resources/js/pages/admin/whatsapp-queue.tsx`. Peringatan sambungan sudah di kode dan teruji (§4.15). Server dan pop-up petugas untuk jadwal mundur sudah ada (PK-45). Pekerjaan kode yang tersisa terpisah (urutan di §8). Yang masih terbuka ditandai `[VERIFIKASI saat tiket]`.

Jangan membaca bagian yang berstatus "belum di kode" seolah kodenya sudah ada.

## 1. Batas domain

**Termasuk**
- Service Node `whatsapp-service/`: kontrak HTTP + HMAC, idempotensi, koneksi Baileys, pairing, kirim teks.
- Sisi Laravel: `WhatsappServiceClient` dan hasilnya, permintaan OTP lewat antrean service, command `app:whatsapp-setup`, catatan pengiriman `whatsapp_delivery_attempts`, penerima laporan `message.final`, halaman "Antrean pesan WhatsApp", peringatan sambungan (command `app:check-whatsapp-connections`, §4.15).
- Rancangan: banyak sesi, antrean dan database service sendiri, endpoint pemberitahuan, callback service ke Laravel.

**Tidak termasuk (hanya ditautkan)**

| Hal | Pemilik |
|---|---|
| Alur Lupa sandi (tantangan, verifikasi, limiter permintaan, teks netral, teks pasien) | [01-auth-account](../01-auth-account/spec.md) |
| Aturan penerima pemberitahuan (pasien tanpa akun, diri sendiri, anggota keluarga, nomor sama dikirim sekali) | [01-auth-account](../01-auth-account/spec.md) |
| Isi, teks per jenis, pop-up petugas, lonceng, notifikasi website (LIVE-01..LIVE-07), polling | [09-notifications](../09-notifications/spec.md) |
| Pengaturan “Kontak bantuan”, masa simpan dan tabel pengiriman OTP | [Pengaturan admin](../11-admin-settings/spec.md) |
| Audit log kelompok `whatsapp`, pembersihan | [10-reports-audit](../10-reports-audit/spec.md) |
| Kolom "Nomor kontak cabang" | [02-access-organization/data.md](../02-access-organization/data.md) |
| `otp_challenges` | [01-auth-account/data.md](../01-auth-account/data.md) |
| Queue, scheduler, alur request | [02-architecture.md](../../02-architecture.md) §Queue, §Scheduler, §Alur request |
| HMAC dua arah, privasi isi pesan, secret | [04-security-privacy.md](../../04-security-privacy.md) §Auth, §Privasi, §Secret |
| Nama variabel `.env`, panduan scan QR | [07-environments.md](../../07-environments.md) §.env, §Lokal |

**Diagram logis (keadaan sekarang)**
```
Browser -> Laravel -(POST /internal/messages + HMAC)-> whatsapp-service [antrean] -> Baileys -> WhatsApp
whatsapp-service -(message.final + HMAC)-> Laravel
Browser -> Laravel (admin/whatsapp, Lupa sandi) -(HTTP + HMAC, sinkron)-> whatsapp-service
```
**Diagram logis (rancangan disetujui)**
```
Laravel -(enqueue, status, QR, reset, hapus sesi, antrean)-> whatsapp-service [database service sendiri] -> sesi main + sesi branch:<id> -> WhatsApp
whatsapp-service -(callback HMAC: hasil akhir)-> Laravel
```

## 2. Peran yang terlibat

**Keadaan sekarang:** hak `whatsapp.manage` dipegang role Superadmin (`database/seeders/RoleAndPermissionSeeder.php:39`). Tiga baris pertama tabel di bawah (lihat tabel, nomor utama, nomor cabang) ditegakkan di server oleh `WhatsappConnectionPolicy` lewat tiga ability (`view-whatsapp`, `manage-whatsapp-main`, `manage-whatsapp-branch`) yang dipanggil FormRequest: Superadmin (role `superadmin` dan izin `whatsapp.manage`) semua nomor; Admin cabang (role `admin`, izin `branches.manage`, dan cabang yang ia pegang) hanya nomor cabangnya; nomor utama bagi Admin cabang 403; cabang lain atau yang tidak ada 404; peran lain dan Admin tanpa cabang 403; setiap penolakan tanpa menghubungi service. Antrean pesan memakai ability yang sama: halaman `view-whatsapp`; "Kirim sekarang" dan "Kirim ulang" `manage-whatsapp-branch` atas cabang sesi potret baris kaitan pesan; `request_id` yang tidak ada di tabel kaitan, termasuk semua OTP, 404. Role Admin tidak memegang `whatsapp.manage`. Pasien hanya menerima OTP dan tidak berinteraksi dengan service. Model hak akses milik [02-access-organization](../02-access-organization/spec.md).

**Hak per nomor:** semua baris tabel berlaku di server dan halaman Antrean pesan mengikuti hak itu.

| Aksi | Superadmin | Admin cabang (cabang yang ditugaskan) | Lainnya |
|---|---|---|---|
| Lihat tabel WhatsApp | semua baris | baris cabangnya | tidak |
| Nomor utama: scan QR, sambung ulang, hapus sesi | ya | tidak | tidak |
| Nomor cabang: lihat status, scan QR, sambung ulang, hapus sesi | semua cabang | cabangnya | tidak |
| Antrean pesan: lihat | semua (OTP dan pemberitahuan) | pemberitahuan cabangnya, tanpa OTP | tidak |
| Kirim sekarang, Kirim ulang | semua kecuali OTP | pemberitahuan cabangnya | tidak |
| Kontak bantuan aplikasi (pengaturan) | ya | tidak | tidak |
| Nomor kontak cabang | ya | cabangnya | tidak |
| Masa simpan "Pengiriman WhatsApp" (pengaturan) | ya | tidak | tidak |

- Hak ini khusus WhatsApp; hak Admin cabang lain dimiliki [02-access-organization](../02-access-organization/spec.md#43-admin-cabang).
- Tidak ada tombol untuk OTP; kode OTP tidak pernah tampil di layar.
- Semua aksi tulis diaudit di kelompok `whatsapp` ([10-reports-audit](../10-reports-audit/spec.md)).

## 3. Kebutuhan

Kolom "diuji di" menaut ke [tests.md](tests.md).

| ID | Kebutuhan | Keadaan sekarang (kode) | Rancangan disetujui | Diuji di |
|---|---|---|---|---|
| OPS-01 | Service Node + Baileys terpisah dari Laravel; API internal terlindungi; bisa hidup dan mati terpisah. | Ada: `whatsapp-service/`, HMAC di semua rute (`server.ts:200-214`). | Tetap. | tests.md §1, §2 |
| OPS-02 | Nomor pengirim dikonfigurasi dan status koneksi diketahui petugas. | Service memegang banyak sesi dalam satu program: `main` dan sesi cabang tersimpan, masing-masing di `storage/auth/<kunci>/` (`server.ts:315-327`, `session-registry.ts`; §4.10). Rute sesi ada di service; aplikasi mengatur nomor cabang lewat rute per sesi (QR, sambung ulang, hubungkan, hapus) dan membaca tabel nomor dari `GET /internal/sessions`, yang memberi `connection`, `account`, dan `last_connected_at` tiap sesi (`session-routes.ts`). | Nomor utama aplikasi (OTP, Superadmin) + nomor per cabang (pemberitahuan); satu program, banyak sesi. | tests.md §1, §2 |
| OPS-03 | Pengiriman lewat antrean dan mencatat status; tidak memblokir request web. | OTP masuk antrean service. Laravel mencatat laporan akhir di `whatsapp_delivery_attempts` (§4.14). | Antrean dan idempotensi `request_id` di database service; Laravel menyimpan catatan resmi dari callback (penerima `message.final`, §4.14). | tests.md §1, §3 |
| OPS-04 | Koneksi disconnected atau logout diketahui; ada proses re-pairing. | [Status, Scan QR, dan Sambung ulang per nomor](ui.md). Lonceng saat gangguan lebih dari 3 menit dan saat pulih lewat `app:check-whatsapp-connections` tiap menit (`routes/console.php:22`, §4.15). | Admin cabang mengelola sesi cabangnya. | tests.md §1–§3, `WhatsappConnectionAlertTest.php`, `WhatsappConnectionAlertLinkTest.php`, `WhatsappConnectionAlertSchemaTest.php` |
| OPS-05 | Audit mencatat aktivitas sensitif. | Sambung ulang, hubungkan, hapus sesi dan permintaan QR diaudit kelompok `whatsapp` (`app/Actions/Admin/AuditWhatsappSession.php:13-21`); "Kirim sekarang" dan "Kirim ulang" diaudit lewat `app/Actions/Admin/AuditWhatsappMessage.php` (§4.19). | Semua aksi tulis WhatsApp diaudit. | Dimiliki [10-reports-audit](../10-reports-audit/spec.md) |
| OPS-08 | Saat service gagal, pasien mendapat informasi dan diarahkan ke pemulihan berbantuan. | Cek awal sebelum kirim dengan teks gagal dan nomor bantuan di Lupa password (§4.4); hasil kirim nyata tampil di Verifikasi kode dengan anti-enumerasi (§4.11). | Hasil kirim nyata ditampilkan dengan anti-enumerasi (§4.11). | tests.md §1 (TC-32) |
| AUTH-10, AUTH-11 (bagian pengiriman) | Kode OTP dikirim lewat WhatsApp; jeda kirim ulang dan coba ulang kirim terbatas. | Jeda kirim ulang bertahap 30, 60, 120 dtk (`config/clinic.php:39`); service mengatur percobaan kirim (§4.11). | Jeda kirim ulang bertahap dan coba ulang di service; angkanya di [01-auth-account AUTH-11](../01-auth-account/spec.md#3-kebutuhan). Aturan Lupa sandi dimiliki [01-auth-account](../01-auth-account/spec.md). | tests.md §1 (TC-32, TC-33) |
| (baru, tanpa ID lama) | Pemberitahuan perubahan pendaftaran lewat WhatsApp: sisi service (jenis kiriman, antrean, coba ulang, callback). | Aplikasi mengirim pemberitahuan lewat `POST /internal/messages` jenis `notification` (`SendAppointmentWhatsapp`), termasuk jadwal mundur. | §4.12. Isi dan teks milik [09-notifications](../09-notifications/spec.md); aturan penerima milik [01-auth-account](../01-auth-account/spec.md). | tests.md §3 (rancangan) |
| (baru, tanpa ID lama) | Halaman "Antrean pesan WhatsApp" dan peringatan sambungan. | Sisi server Antrean pesan ada: rute `admin.whatsapp.queue`, `admin.whatsapp.queue.send-now`, `admin.whatsapp.queue.resend` (`routes/admin.php:73-75`), daftar menunggu, daftar gagal, "Kirim sekarang", "Kirim ulang" (§4.19). Halaman Antrean pesan ada di `resources/js/pages/admin/whatsapp-queue.tsx`. Peringatan sambungan ada (§4.15). | [ui.md](ui.md) §1, §2; §4.15, §4.19. | tests.md §3 A "Antrean pesan, sisi server", §2 A untuk tampilan, dan §3 A "Peringatan sambungan" |

Catatan ID: OPS-06 dihapus. OPS-07 dan OPS-09 dimiliki [11-admin-settings](../11-admin-settings/spec.md). Kebutuhan AUTH lain dimiliki [01-auth-account](../01-auth-account/spec.md).

## 4. Aturan bisnis

### A. Keadaan sekarang (kode)

**4.1 Kontrak dan keamanan service**
- Semua rute berlaku HMAC termasuk `GET`. Rute yang dipakai aplikasi: rute antrean `POST /internal/messages`, `GET /internal/messages/{request_id}`, `GET /internal/queue?sender=…`, dan `POST /internal/messages/{request_id}/send-now`, rute sesi `GET /internal/sessions`, `GET /internal/sessions/main/pairing-qr`, dan `POST /internal/sessions/main/reset` (`queue-routes.ts`, `session-routes.ts`), semuanya bertanda tangan metode dan jalur. Rincian di [backend.md](backend.md) §1 dan §3 A.
- Urutan pemeriksaan: path dikenal (404) → method (405 + `Allow`) → ukuran body → signature (401) → rute (`server.ts:158-225`).
- Rute antrean, rute sesi, dan laporan `message.final` memakai satu rumus HMAC atas waktu, metode HTTP huruf besar, jalur mentah termasuk query, dan byte body ([backend.md](backend.md) §1). Tanpa metode dan jalur, tanda tangan ditolak. Tanda tangan `GET /internal/sessions` ditolak untuk `POST /internal/sessions/main/reset` dengan 401 dan sesi tetap utuh. Tanda tangan daftar antrean `?sender=main` ditolak untuk `?sender=branch:3`.
- Tanda tangan dihitung atas byte mentah body; ditolak bila selisih waktu lebih dari 300 detik, format salah, atau tidak sama (`signature.ts:4,50-79`); pembanding `timingSafeEqual`. Semua sebab penolakan memberi satu kode `invalid_signature`.
- Alamat bind bawaan `127.0.0.1`, port bawaan `3001`; `HOST` dan `PORT` dari env divalidasi saat start (`server.ts:26-27,52-86`). Staging memakai `HOST` 0.0.0.0 di jaringan container, port tidak dipublikasikan, HMAC tetap (`docker-compose.staging.yml:96-124`).
- Body maksimum 16 KiB (413), `requestTimeout` dan `headersTimeout` 10 dtk (`server.ts:30-31,250-258`). Semua jawaban `Cache-Control: no-store`.
- Log: satu baris JSON per kejadian lewat fungsi `log` yang disuntik; level `info` ke stdout, `warn` dan `error` ke stderr (`server.ts:260-273`). Tidak pernah memuat isi pesan, QR, secret, nomor lengkap, JID, atau nama akun WhatsApp ([04-security-privacy.md](../../04-security-privacy.md) §Privasi (WhatsApp)). Nomor ditulis tersamar `6281****1111` (`mask-phone.ts:10-16`).
- Secret kosong, `PORT`, `HOST`, variabel database, atau alamat laporan yang tidak sah menolak start dengan satu baris log `config_invalid` dan kode keluar 1, sebelum Baileys dimuat (`server.ts:55-57,275-278,280-305`; §4.13, §4.14). Sesi dibuat dengan `umask 077` dan folder sesi izin 700 (`server.ts:308`, `whatsapp-connection.ts:181-185`).
- Pin versi: `@whiskeysockets/baileys` 7.0.1 tepat, `qrcode` 1.5.4 (`whatsapp-service/package.json`). Upgrade Baileys hanya lewat keputusan baru dan uji kirim OTP ulang.

**4.2 Kirim OTP dan idempotensi**
- Aplikasi memasukkan OTP dengan `sender=main`, `kind=otp`, `request_id` UUID, nomor sesuai pola `^62\d{8,13}$` dan pesan yang tidak kosong (`queue-routes.ts:48-95`).
- Database antrean menyimpan satu pesan per `request_id` tanpa membedakan huruf besar dan kecil. Dua permintaan serentak dengan ID yang sama menghasilkan satu pesan. Pengulangan dengan nomor atau isi berbeda tetap mendapat jawaban pertama, termasuk setelah service dimulai ulang (§4.13).
- Service menangani sambungan terputus, kegagalan kirim, dan batas waktu menurut §4.11 dan §4.13.
- Nomor yang tidak punya WhatsApp tidak diperiksa lebih dulu; pesan ke nomor itu tetap bisa berstatus `accepted_by_client`.

**4.3 Arti status pengiriman**
- `accepted_by_client` berarti diterima klien Baileys, **bukan** bukti pesan sampai atau dibaca. Label UI tidak boleh memakai "Terkirim" atau "Sampai" (§6).

**4.4 Sisi Laravel: permintaan OTP dan antrean service**
- Cek awal sinkron: `health()` dipanggil sebelum tantangan dibuat; hanya `connected` yang lolos, status lain atau service tidak terjangkau berarti gagal cek awal (`app/Actions/Otp/RequestPasswordResetOtp.php:34-36,49-57`). Gagal cek awal menampilkan "Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>." ("Hubungi petugas klinik." bila nomor bantuan kosong) di Lupa password (`resources/js/pages/auth/forgot-password.tsx`).
- Tantangan dibuat dan pesannya masuk antrean layanan hanya untuk nomor terdaftar dan aktif; hash dibuat juga untuk nomor tak terdaftar agar waktu respons sama, lalu kesiapan antrean diperiksa (`RequestPasswordResetOtp.php:38-46,60-94,101-111`; §4.11). Alur lengkap milik [01-auth-account](../01-auth-account/spec.md).
- Service memakai `request_id` yang sama selama mencoba ulang. Aplikasi hanya mencatat hasil akhir dari `message.final` (§4.14). Kode ada di isi pesan antrean sampai pesan final (§4.13), tanpa masuk log, audit, `error_code`, atau respons.
- Klien tidak menulis log dan tidak mengulang request sendiri (`WhatsappServiceClient.php:17-21`).
- Kegagalan kirim setelah cek awal ditampilkan ke peminta di Verifikasi kode (§4.11).

**4.5 Koneksi dan pairing (per sesi)**

Aturan di bawah berlaku untuk setiap sesi sendiri-sendiri (`main` dan tiap `branch:<id>`, §4.10): satu socket, satu folder, satu `generation` per sesi.
- Reconnect otomatis dengan jeda 1, 2, 4, 8, 16, 30 dtk (maksimum 30 dtk); kembali ke 1 dtk setelah `open` (`whatsapp-connection.ts:88-91,263-280`).
- `restartRequired` membuka socket baru segera. `connectionReplaced`, `forbidden`, `badSession`, `multideviceMismatch` tidak di-reconnect (status `disconnected`; perlu tindakan operator) (`whatsapp-connection.ts:95-100,334-351`).
- Bila WhatsApp memutus tautan perangkat (`loggedOut`): status `needs_pairing`, folder sesi **dipindahkan** (tidak dihapus) ke `<kunci>-logged-out-<waktu>` di folder yang sama dengan folder sesi, mis. `storage/auth/branch:3-logged-out-<waktu>/`, folder baru dibuat, socket baru memancarkan QR (`whatsapp-connection.ts:282-329`).
- Reset pairing eksplisit: no-op bila status sudah `needs_pairing`; permintaan bersamaan berbagi satu reset; `logout()` ke WhatsApp dengan batas 3 dtk (gagal atau lambat tidak menghalangi, hasil `device_unlinked` false); socket ditutup; sesi dipindah; socket baru dibuka. Bila sesi gagal dipindah: 500 `reset_failed`, status `disconnected`, reconnect dijadwalkan (`whatsapp-connection.ts:417-494,547-559`).
- **Pengatur waktu reconnect (terbukti perilaku):** timer membawa `generation` saat dijadwalkan dan dilewati bila `generation` sudah berubah atau sudah ada socket; reset pairing, hapus sesi, dan `stop()` menaikkan `generation` (`whatsapp-connection.ts:270-279,456-458,562-564`). Bukti test: `whatsapp-service/test/whatsapp-connection.test.ts:370` (stop membatalkan timer), `:590` (timer lama diabaikan setelah reset), `:615` (reset gagal menjadwalkan timer baru, timer lama diabaikan).
- **Hapus sesi**: timer dibatalkan dan `generation` naik, `logout()` best-effort dengan batas 3 dtk yang sama, socket ditutup, lalu folder sesi aktif dihapus (bukan data medis). Arsip `*-logged-out-*` tidak ikut dihapus. Dengan buka ulang (nomor utama): folder baru 700 dan socket baru memancarkan QR; tanpa buka ulang (cabang): tidak ada socket baru. Folder gagal dihapus: hasil gagal, status `disconnected`, reconnect dijadwalkan (`whatsapp-connection.ts:498-530`). Reset dan hapus sesi berjalan berurutan, jadi tidak pernah ada dua socket hidup untuk satu sesi (`whatsapp-connection.ts:247-254`).
- Waktu tersambung terakhir: waktu `open` terakhir sejak proses mulai, atau kosong bila belum pernah. Hanya di memori, jadi kosong lagi setelah service dimulai ulang (`whatsapp-connection.ts:371,539`).
- `stop()` hanya menutup socket dan tidak pernah logout. `logout()` hanya dari reset eksplisit dan hapus sesi.
- `markOnlineOnConnect: false` agar ponsel klinik tetap menerima notifikasi; log internal Baileys dibungkam (`whatsapp-connection.ts:150-159,189-194`).

**4.6 Angka OTP yang memengaruhi pengiriman** (dimiliki [01-auth-account](../01-auth-account/spec.md))

| Parameter | Nilai | Sumber |
|---|---|---|
| Berlaku | 5 menit | `config/clinic.php:34` |
| Salah maksimum | 5 | `config/clinic.php:36` |
| Jeda kirim ulang | 30, 60, lalu 120 dtk per nomor (tahap menurut urutan permintaan diterima dalam satu jam) | `config/clinic.php:39`, limiter `app/Providers/FortifyServiceProvider.php:136-156`, tahap `app/Support/OtpResendCooldown.php` |
| Permintaan | 5 per jam per nomor dan per IP | `config/clinic.php:42` |
| Panjang kode | 6 digit | `app/Actions/Otp/RequestPasswordResetOtp.php:25` |
| Token reset | berlaku 15 menit; 64 karakter heksadesimal; disimpan sebagai SHA-256 | `config/clinic.php:50`, `app/Actions/Otp/VerifyPasswordResetOtp.php:19,63-67` |

**4.7 Kunci bersama `app:whatsapp-setup`**
- Dijalankan sekali per lingkungan lokal; mengisi `WHATSAPP_SERVICE_SECRET` di `.env` root dan `whatsapp-service/.env` dengan `bin2hex(random_bytes(32))` (64 hex) tanpa menampilkan, mencatat, atau mengaudit nilainya. Perintah yang sama mengisi `WHATSAPP_DB_PASSWORD` acak bila kosong dan menambah baris `WHATSAPP_DB_*` yang kurang. Pada kunci yang sudah terisi dan sama, tanpa `--force`, hanya file service dilengkapi dan kunci tidak berubah. Rincian: [backend.md](backend.md) §6.
- Service dinyalakan manual di terminal kedua (`npm --prefix whatsapp-service run start`).

**4.8 Risiko akun tidak resmi (R-02)**
- Baileys memakai WhatsApp Web yang bukan API resmi; protokol atau kebijakan bisa berubah, sesi bisa logout, nomor bisa diblokir. Dampak: OTP gagal dikirim. Ini risiko yang diterima dan bukan jaminan layanan (SLA).
- Penanganan yang ada: tabel nomor dan Sambung ulang, coba ulang terbatas, pemulihan berbantuan petugas setelah cek identitas ([01-auth-account](../01-auth-account/spec.md)). Tidak ada panduan darurat tambahan bila nomor diblokir (§4.18).

**4.9 Pemberitahuan di dokumen produk**
- Kanal pemberitahuan website hanya `database`; WhatsApp dipakai untuk OTP dan pemberitahuan perubahan pendaftaran (setujui, tolak, pindah, batal termasuk karena sesi dibatalkan, Tidak Hadir, termasuk jadwal mundur). Cakupan pemberitahuan WhatsApp: [09-notifications/spec.md](../09-notifications/spec.md) §4 dan §4.12 di bawah. Pengingat sebelum hari-H tetap di luar cakupan.
- Keadaan kode: service sudah memegang sesi `main` dan sesi cabang (§4.10), dan aplikasi sudah mengatur nomor cabang dari server (§4.10, [backend.md](backend.md) §1 A), dan aplikasi mengirim pemberitahuan perubahan pendaftaran lewat sesi itu ([09-notifications/backend.md](../09-notifications/backend.md) §6.3), termasuk jadwal mundur.

### B. Rancangan disetujui user (sebagian sudah di kode service dan teruji; sisanya pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md); tiap bagian menyebut keadaan kodenya)

**4.10 Nomor utama dan nomor per cabang**
- BR-16 (pilot): pengiriman WhatsApp mencakup OTP dan pemberitahuan perubahan pendaftaran. OTP dikirim dari nomor utama; pemberitahuan dari nomor cabang. Isi dan teks dimiliki [09-notifications](../09-notifications/spec.md); aturan penerima dimiliki [01-auth-account](../01-auth-account/spec.md); sisi service di §4.12. Notifikasi website tetap ada sebagai cadangan.
- Nomor utama milik aplikasi (kunci tetap `main`): hanya mengirim OTP; hanya Superadmin yang mengelolanya. Nomor cabang (kunci `branch:<id>`): mengirim pemberitahuan cabang itu.
- Cabang belum diatur: pemberitahuan memakai nomor utama. Cabang bernomor tetapi terputus: pesan tetap antre di nomor cabang itu (tidak pindah ke nomor utama) dan peringatan dikirim (§4.15). Tanpa cadangan OTP ke nomor cabang.
- Satu program Node, banyak sesi Baileys; satu socket per sesi; aturan `generation` berlaku per sesi. Folder sesi per kunci `storage/auth/<kunci>/` izin 700; pola pindah sesi `loggedOut` dan reset tetap per sesi; hapus sesi = logout best-effort lalu hapus folder sesi (bukan data medis).
- Kapasitas memori banyak sesi, **batas bawah** (diukur 17 Des 2026): heap terpakai proses tanpa sesi 18,7 MB; 1 sesi 19,5 MB; 5 sesi 20,5 MB; 10 sesi 21,7 MB, jadi sekitar 0,3 sampai 0,8 MB per sesi, atau sekitar 3 MB untuk 10 sesi. Proses dengan 10 sesi tidak lebih dari 117 MB RSS dalam pengukuran ini; RSS di Mac naik turun antara 60 dan 117 MB tanpa pola menurut jumlah sesi (macOS mengembalikan memori setelah gc), jadi RSS tidak dipakai sebagai angka per sesi.
  - Cara ukur: MacBook Apple silicon, Node 24.19.0 dengan `--expose-gc`, Baileys 7.0.1 dengan pilihan socket yang sama dengan service (log senyap, `markOnlineOnConnect: false`), kredensial baru per sesi di folder sementara. Tiap sesi menyambung ke server WebSocket palsu di `127.0.0.1`, bukan WhatsApp, dan hanya sampai mengirim satu bingkai pembuka: tanpa login, pairing, atau sinkronisasi. Satu proses untuk tiap jumlah sesi (0, 1, 5, 10), diukur 15 dtk setelah semua sesi dibuat, sesudah gc dua kali, dengan `process.memoryUsage()`.
  - Angka ini batas bawah: sesi yang sudah dipasangkan menyimpan kunci Signal dan data sinkronisasi aplikasi serta menerima pesan masuk, sehingga butuh lebih banyak. Pengukuran di Mac, bukan di container Linux. Ukuran sesi yang sudah dipasangkan di container staging masih terbuka (§8).

Aplikasi mengelola sesi `main` dan sesi cabang melalui [tabel nomor](ui.md). Peringatan sambungan mengikuti §4.15.
- Kunci sesi divalidasi dengan pola `^(main|branch:[1-9]\d{0,19})$` sebelum dipakai sebagai nama folder; nilai lain ditolak tanpa menyentuh disk (`session-key.ts`). Folder sesi = `storage/auth/<kunci>/` persis, mis. `storage/auth/branch:3/`.
- Saat mulai, registry sesi lebih dulu memindah sesi versi lama (berkas langsung di `storage/auth/`) ke `storage/auth/main/`: hanya berkas `.json` biasa di akar, `creds.json` paling akhir, tanpa menimpa atau menghapus. Terhenti di tengah: dilanjutkan saat mulai berikutnya. `creds.json` ada di akar dan di `main/`: `main/` dipakai, akar dibiarkan (`legacy_session_ignored`). Nama berkas yang sama ada di keduanya, atau pemindahan gagal: tidak ada yang diubah sesudahnya, `session_migration_failed`, service menolak menyala (kode keluar 1) tanpa membuka koneksi (`session-storage.ts`).
- Lalu `main` selalu dibuka, ditambah setiap folder `storage/auth/<kunci>/` yang namanya kunci cabang sah, juga folder kosong (mis. setelah WhatsApp memutus tautan dan service dimulai ulang). Arsip `*-logged-out-*` dan nama lain diabaikan (`session-registry.ts`, `session-storage.ts`).
- Sesi cabang baru dibuat oleh perintah reset untuk kunci itu (folder 700, satu socket yang memancarkan QR); dua reset bersamaan untuk cabang baru membuka satu socket. Reset sesi yang ada = reset pairing §4.5.
- Hapus sesi cabang: §4.5 tanpa buka ulang, lalu sesi keluar dari daftar sehingga cabang itu kembali "Belum diatur". Hapus sesi nomor utama: §4.5 dengan buka ulang (QR baru); antrean nomor utama tetap ada. Folder gagal dihapus: sesi tetap terdaftar, hasil gagal.
- **Pesan nomor cabang tanpa sesi** (keputusan user 17 Des 2026): nomor cabang yang tidak punya sesi tidak boleh punya pesan menunggu. Pesan menunggunya ditutup `failed` dengan `session_deleted`, isi dikosongkan, dan **tidak pindah ke nomor utama**. Ini berlaku saat pemeriksaan antrean (sesi baru dihapus, service mati di antara hapus folder dan penutupan pesan, atau database mati saat penghapusan) dan untuk kiriman yang gagal, terlambat, atau jam coba ulangnya tiba setelah sesinya hilang (langsung gagal final, tidak lewat `queued`). Kiriman yang ternyata diterima tetap `accepted_by_client`. Sesi cabang yang ada tetapi terputus atau perlu scan QR tetap menunggu seperti biasa. Pesan baru untuk cabang yang "Belum diatur" memakai nomor utama (butir di atas); itu keputusan aplikasi saat mengantre, bukan pemindahan pesan lama.
- Folder sesi cabang yang hilang di luar perintah hapus (mis. volume sesi hilang) diperlakukan sama: pesan menunggu cabang itu ditutup `session_deleted`. Karena itu volume sesi tidak boleh dihapus ([07-environments-whatsapp.md](../../07-environments-whatsapp.md) §Langkah pemasangan).
- Setiap log sesi memuat field `session` = kunci; tidak pernah nomor, JID, atau nama akun.

**4.11 Alur OTP lupa sandi (aturan final)**

Keadaan kode: alur ini ada di aplikasi dan service. Permintaan OTP memasukkan pesan ke antrean `kind=otp` nomor utama (`app/Actions/Otp/RequestPasswordResetOtp.php`), dan Verifikasi kode menilai hasilnya dengan `app/Actions/Otp/CheckPasswordResetOtpDelivery.php` lewat props awal dan rute cek `polling.password-reset.otp-delivery`; penulisan hasil yang sudah pasti ke sesi dilakukan satu kelas bersama `app/Support/PasswordResetOtpDeliverySession.php` ([01-auth-account/backend.md](../01-auth-account/backend.md)). Sisi service (prioritas tertinggi, coba ulang, `otp_expired`): §4.13.

1. Limiter Laravel (RateLimiter), dimiliki [01-auth-account](../01-auth-account/spec.md) dan ditulis di sini untuk alur service, sebelum apa pun: jeda kirim ulang per nomor bertahap dan batas per jam per nomor dan per IP (angkanya: [01-auth-account AUTH-11](../01-auth-account/spec.md#3-kebutuhan)). Hitungan sama untuk nomor terdaftar dan tidak.
2. Cek awal tetap: status sesi nomor utama. Tidak tersambung: semua orang melihat pesan gangguan beserta kontak bantuan.
3. Setiap permintaan yang lolos cek awal mendapat `request_id` UUID sendiri. Nomor terdaftar aktif: tantangan dibuat, lalu setelah transaksi selesai pesan di-enqueue `kind=otp`, `sender=main`, prioritas tinggi; antrean yang menolak (apa pun alasannya) membuat hasilnya gagal sedangkan tantangan tetap berlaku. Nomor tak terdaftar: tanpa kiriman; kesiapan antrean diperiksa dengan menanyakan status `request_id` permintaan itu sendiri (404 = siap, selain itu gagal). Kedua jenis nomor melakukan satu panggilan antrean saat permintaan, sehingga waktu respons sama; sesudah jeda ungkap keduanya menjalankan panggilan yang sama (butir 4).
4. Halaman verifikasi menampilkan "Sedang mengirim kode…" dan memeriksa hasil tiap 2 dtk. Hasil baru diungkap setelah 5 dtk untuk semua nomor; pesan nomor terdaftar yang masih `queued` atau `attempted`, atau pemeriksaan status pesan yang galat, tetap "sedang mengirim" sampai 60 dtk lalu dinyatakan gagal (`config/clinic.php` `otp_delivery_reveal_seconds`, `otp_delivery_wait_seconds`). Batas kirim 20 dtk di service tidak berubah. Sesudah jeda ungkap, setiap penilaian (props awal dan rute cek) untuk nomor terdaftar maupun tak terdaftar menjalankan dua panggilan yang sama dengan urutan yang sama: status `request_id` (`GET /internal/messages/{request_id}`), lalu status nomor utama (`GET /internal/sessions`); keduanya selalu dijalankan walau salah satunya galat, agar waktu jawaban tidak membedakan nomor. Status nomor utama dan galat pemeriksaannya tidak memengaruhi hasil kedua jenis nomor. Hasil gagal yang sudah pasti saat permintaan (antrean menolak, atau cek kesiapan gagal) tetap tanpa panggilan untuk kedua jenis nomor. Hasil yang sudah pasti sesudah jeda ungkap (terkirim atau gagal, kedua jenis nomor) dikunci di sesi pemulihan pemanggil dan dikembalikan tanpa menilai ulang; dua panggilan di atas tetap dijalankan walau hasilnya sudah beku (jawabannya diabaikan), karena nomor terdaftar bisa membeku lebih lambat dari nomor tak terdaftar (mis. pesan masih `queued` di 6 dtk) dan berhenti memanggil setelah beku akan membedakan keduanya. Kunci itu tidak pernah dikirim ke browser, dan permintaan kode baru menghapusnya karena sesi ditimpa utuh.
5. Hasil:
   - terdaftar, `accepted_by_client`: teks netral "Jika nomor terdaftar, kode dikirim lewat WhatsApp."; `failed`, `connection_disconnected`, atau pesan tidak dikenal layanan: "Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>."; `accepted_by_client` yang datang sesudah hasil gagal dikunci tidak mengubah tampilan karena hasil yang sudah pasti tidak dinilai ulang, tetapi kode yang tiba belakangan tetap berlaku saat diverifikasi;
   - tak terdaftar: bila antrean siap saat permintaan, hanya status `request_id` yang menentukan hasil sesudah jeda ungkap. Bila layanan tidak mengenal `request_id` (404), tampilkan teks netral yang sama. Bila pemeriksaan status pesan galat atau layanan mengenal `request_id`, tampilkan sedang mengirim sampai 60 dtk lalu pesan gagal yang sama bila keadaan itu bertahan. Bila antrean tidak siap saat permintaan, tampilkan pesan gagal setelah jeda ungkap.
   - sisa yang diterima: bila pengiriman gagal khusus untuk satu nomor saat sambungan sehat, antrean padat membuat pesan masih menunggu pada 60 dtk, atau nomor utama putus sebelum pesan keluar dan tidak pulih sampai percobaan terakhir, nomor terdaftar dapat menunjukkan gagal sedangkan nomor tak terdaftar menunjukkan terkirim. Kedua hasil dikunci di sesi masing-masing. Sesudah jeda ungkap, selama pesan nomor terdaftar masih menunggu penerimaan oleh klien WhatsApp, nomor terdaftar menunjukkan sedang mengirim sedangkan nomor tak terdaftar sudah menunjukkan terkirim. Ini dapat terjadi saat antrean ramai atau nomor utama putus lalu pulih pada percobaan ulang +5 atau +15 dtk. Hasil akhirnya sama bila klien menerima pesan sebelum 60 dtk.
6. Pesan dan waktu respons seragam untuk nomor terdaftar dan tidak, kecuali sisa di butir 5: jumlah, jenis, dan urutan panggilan ke layanan tetap sama pada tiap penilaian, termasuk sesudah hasil dikunci (butir 4).
7. Tanpa nomor bantuan di pengaturan: "Hubungi petugas klinik." (satu teks yang sama di semua tempat). Teks gagal cek awal (§4.4) dan teks gagal hasil kirim memakai teks kontak bantuan ini lewat satu komponen yang sama. Pengaturan Kontak bantuan (Nomor bantuan klinik dan Jam layanan) ada di `admin/settings` dan dimiliki [11-admin-settings](../11-admin-settings/spec.md). Teks pemakaiannya di halaman OTP dimiliki [01-auth-account](../01-auth-account/ui.md).
8. Tombol "Kirim ulang kode" muncul sesuai jeda bertahap. Permintaan baru membuat tantangan lama `expired` dan sesi hanya memegang `request_id` permintaan terbaru, sehingga halaman hanya menilai kiriman terbaru dan kode lama ditolak saat verifikasi. Percobaan kirim kode lama berhenti karena urutan waktu: coba ulang OTP di service selesai sekitar 20 dtk, sedangkan permintaan berikutnya untuk nomor yang sama paling cepat 30 dtk kemudian; service tidak diubah. Sisa risiko: antrean nomor utama yang sangat padat, atau dua permintaan yang benar-benar serentak lolos limiter, dapat membuat kode lama masih terkirim, tetapi kode itu sudah tidak berlaku. Bila pemeriksaan berkala yang sedang berjalan selesai sesudah permintaan kode baru, framework menulis ulang seluruh isi sesi dari salinan yang dibaca di awal pemeriksaan itu (juga bila pemeriksaan itu menulis hasil beku), sehingga `request_id` lama bersama hasil beku lamanya dapat kembali dan layar sesaat menilai permintaan lama; sesi tetap konsisten dan kode baru tetap berlaku. Membandingkan `request_id` sebelum menulis tidak menutup celah ini karena penulisan ulang terjadi di akhir permintaan; menutupnya butuh pengunci sesi di luar alur ini ([OQ-111](../../09-open-items.md#oq-111)). Permintaan yang gagal cek awal tidak menyentuh sesi, jadi hasil beku permintaan sebelumnya tetap menempel pada `request_id` lamanya.
9. Verifikasi kode tetap: berlaku 5 menit, salah maksimum 5, token 15 menit. Dua verifikasi bersamaan dilindungi `lockForUpdate` (`app/Actions/Otp/VerifyPasswordResetOtp.php:26,31-38`) dan dibuktikan tes balapan `tests/Concurrency/ParallelOtpVerificationTest.php` (§8 butir 1, pemilik [01-auth-account/tests.md](../01-auth-account/tests.md)).
- Coba ulang kirim OTP di service: langsung, +5 dtk, +15 dtk; gagal ketiganya (sekitar 20 dtk) menghasilkan pesan gagal. Selesai sebelum tombol kirim ulang pertama (30 dtk). Pengecualian: kiriman OTP yang melewati batas kirim 20 dtk tidak dicoba ulang dan langsung gagal final (`send_timeout`), karena mengulang setelah 20 dtk pasti melewati batas selesai sebelum tombol kirim ulang pertama (30 dtk).
- OTP yang sudah menunggu 5 menit sejak masuk antrean langsung gagal final (`otp_expired`) tanpa dikirim.

**4.12 Pemberitahuan: sisi service**

Keadaan kode: jenis `notification`, jeda, dan kebijakan coba ulang ada di service dan teruji (§4.13); aplikasi mengirim pemberitahuan perubahan pendaftaran (`SendAppointmentWhatsapp`), termasuk jadwal mundur.

- Jenis kiriman `kind=notification`; sender = sesi cabang pendaftaran. Isi dan teks per jenis dimiliki [09-notifications](../09-notifications/spec.md); aturan penerima dimiliki [01-auth-account](../01-auth-account/spec.md).
- Pemberitahuan "jadwal mundur" ([09-notifications/spec.md](../09-notifications/spec.md) §4.11, sisi server tersedia) lewat jalur kirim yang sama: `kind=notification`, antrean, jeda, coba ulang, nomor cabang, dan lonceng gagal kirim di bawah. Service hanya membedakan `otp` dan `notification` ([backend.md](backend.md) §1 B dan §2 B), jadi tidak ada jenis atau rute baru di service; isi, pemicu, dan penerima milik domain 09.
- Satu `request_id` per (perubahan × nomor tujuan). Nomor tujuan yang sama dikirim sekali.
- Coba ulang pemberitahuan: langsung, +1 menit, +5 menit, termasuk untuk kiriman yang melewati batas kirim 20 dtk; gagal final memicu callback `message.final` dan lonceng ([09-notifications](../09-notifications/spec.md)). Tepat sebelum setiap percobaan, termasuk yang pertama, layanan bertanya ke aplikasi apakah pesan masih boleh dikirim (§4.20).
- Jeda antarpesan per nomor pengirim: pembatalan sesi dengan sekitar 30 pasien tersebar sekitar 2 menit. Jedanya 4 dtk, tanpa batas per menit terpisah: 30 pesan yang masuk bersamaan pada 09.00.00 dijadwalkan 0, 4, sampai 116 dtk kemudian.

**4.13 Antrean, database, idempotensi**

Keadaan kode: antrean, database, idempotensi, jeda, dan coba ulang di bawah ini ada di `whatsapp-service/src/` (`database.ts`, `message-policy.ts`, `message-store.ts`, `message-dispatcher.ts`), teruji, dan dinyalakan `main()` di `server.ts` bersama pool database. Antrean diisi lewat `POST /internal/messages`, dan "Kirim sekarang" lewat `POST /internal/messages/{request_id}/send-now`. Aplikasi memasukkan OTP lupa sandi ke antrean (§4.11); aplikasi juga memasukkan pemberitahuan perubahan pendaftaran (`SendAppointmentWhatsapp`); aplikasi memanggil "Kirim sekarang" dan daftar antrean lewat rute Antrean pesan (§4.19).

- **Konfigurasi database wajib sah.** Variabel `WHATSAPP_DB_HOST`, `WHATSAPP_DB_PORT`, `WHATSAPP_DB_DATABASE`, `WHATSAPP_DB_USERNAME`, `WHATSAPP_DB_PASSWORD` divalidasi saat start; yang tidak sah (atau sandi kosong) membuat service menolak menyala dengan satu baris log `config_invalid`, `error_code` seperti `db_password_missing`, dan kode keluar 1. Pembuatan database dan akun: [07-environments-whatsapp.md](../../07-environments-whatsapp.md) §Langkah pemasangan.
- **Sambungan database selalu TLS.** Pool service memakai TLS dengan sertifikat bawaan MySQL, minimal TLS 1.2, tanpa pemeriksaan sertifikat, tanpa variabel env tambahan, dan tanpa pilihan mematikannya; kunci publik tidak pernah diambil lewat sambungan tanpa TLS. Contoh: MySQL baru menyala dan akun service belum pernah login, service tetap tersambung. MySQL yang tidak menawarkan TLS: service menolak menyambung (`error_code` `HANDSHAKE_NO_SSL_SUPPORT` di log), tidak pernah turun ke sambungan tanpa TLS, dan tidak ada sandi yang terkirim; OTP gagal dikirim seperti pada database mati (butir berikut). Kelemahan: sertifikat tidak diperiksa, jadi pihak di jaringan internal yang menyamar sebagai MySQL dapat membaca sandi akun service dan data antrean, termasuk nomor tujuan, yang dikirim lewat sambungan itu ([04-security-privacy.md](../../04-security-privacy.md) §Service WhatsApp: tanda tangan HMAC).
- **Database mati membuat OTP gagal dengan jujur.** Rute antrean menjawab 503 `queue_unavailable`, bukan sukses palsu, sehingga nomor terdaftar dan tidak sama-sama melihat teks gagal dengan kontak bantuan (§4.11). Bila konfigurasinya sah tetapi database tidak terjangkau (belum dibuat, akun salah, MySQL mati), service tetap menyala dan pengirim antrean mencoba menyambung lagi sendiri dengan jeda 1 dtk berlipat dua sampai 30 dtk. Setiap log `queue_database_unavailable` memuat `error_class` dan, bila kode galat sistem atau penyambung berpola huruf besar, angka, dan garis bawah (mis. `ECONNREFUSED`), `error_code`; pesan galat tidak pernah dicatat.

- Service punya antrean dan database sendiri: database terpisah di server MySQL yang sama, akun database sendiri dengan hak hanya pada database itu. Tabel, kolom, dan penguncian: [data.md](data.md) §1 dan §3. Penyambung: `mysql2` 3.26.6, hanya di `whatsapp-service/` ([02-architecture.md](../../02-architecture.md) §Stack), selalu lewat TLS (butir di atas).
- Idempotensi berbasis `request_id` di database (tahan restart): `request_id` sama setelah restart tidak mengirim dua kali dan mendapat jawaban pertama.
- Service mati setelah pesan diserahkan ke WhatsApp tetapi sebelum hasilnya dicatat: saat mulai lagi pesan itu tidak dikirim ulang dan menjadi `failed` dengan `send_interrupted`.
- Jeda minimal 4 dtk per nomor pengirim; OTP didahulukan di nomor utama dan tetap lewat jeda itu; "Kirim sekarang" memajukan pesan ke depan antrean nomor itu tetapi tetap lewat jeda minimal. Pesan yang dimajukan mendahului pesan biasa menurut urutan ditekan, tidak mendahului OTP, dan menekan ulang tidak mengubah urutannya. Contoh: dari 20 pesan menunggu, pesan ke-15 lalu ke-10 ditekan; keduanya terkirim pada dua giliran berikutnya dengan urutan itu, masing-masing setelah jeda 4 dtk.
- Kiriman yang menggantung menahan antrean nomor itu, paling lama sampai waktu coba ulangnya; nomor lain tetap berjalan. Pemberitahuan yang melewati 20 dtk tetap `attempted` sambil menunggu hasil terlambat: hasil sukses dicatat `accepted_by_client`, hasil gagal dijadwalkan coba ulang, dan bila belum ada hasil sampai waktu coba ulang menjadi `failed` dengan `send_timeout` (tidak dikirim lagi agar tidak ganda).
- Hasil yang datang setelah pesan gagal final tidak mengubah statusnya; hanya dicatat di log.
- Nomor pengirim tidak tersambung: pemberitahuan tetap menunggu di antrean tanpa mengurangi jatah percobaan dan tanpa ditanyakan ke aplikasi (§4.20); OTP dihitung satu percobaan gagal dan mengikuti coba ulang §4.11, kecuali nomor yang perlu scan QR (`needs_pairing`): langsung gagal final.
- Isi pesan di database service dihapus begitu `accepted_by_client` atau gagal final; untuk OTP, kolom isi dikosongkan saat selesai sehingga kode tidak tersimpan polos lebih lama dari antrean aktifnya. Nomor tujuan tetap tersimpan.

**4.14 Callback service ke Laravel**

Keadaan kode: service mengirim `message.final` dan aplikasi menerimanya (rute `POST /internal/whatsapp/events`); laporan `session.state` tidak dipakai.

- Laporan `message.final` (hasil akhir), ditandatangani HMAC dengan secret yang sama dalam bentuk yang mengikat metode `POST` dan jalur alamat laporan termasuk query (§4.1), hanya terjangkau jaringan internal. Alamatnya `POST /internal/whatsapp/events`, diatur `WHATSAPP_CALLBACK_URL`; alamat kosong atau salah membuat service menolak menyala (`callback_url_invalid`).
- Setiap pesan yang mencapai hasil akhir wajib dilaporkan. Kewajiban itu tersimpan di database service bersama hasilnya dan diulang 1, 2, 4 dtk dan seterusnya sampai paling lama tiap 5 menit, tanpa batas jumlah, sampai aplikasi menjawab 2xx. Contoh: pesan diterima WhatsApp 09.00 dan aplikasi sedang diperbarui sampai 09.03; laporan diterima aplikasi setelah hidup lagi, juga bila service sempat dimulai ulang.
- `message.final` memuat `kind`, `sender`, dan nomor tujuan lengkap, tanpa isi pesan.
- Alamat yang sama juga menerima pertanyaan `message.check` tepat sebelum pemberitahuan dikirim, dengan tanda tangan yang sama (§4.20; bentuk pesan: [backend.md](backend.md) §1). Pertanyaan ini bukan laporan hasil dan tidak menyimpan apa pun di aplikasi.
- Laravel membalas 2xx secara idempoten (event yang sama boleh datang dua kali). Rincian: [backend.md](backend.md) §1 dan §6.
- Aplikasi mencatat tiap laporan sebagai satu baris catatan pengiriman: jenis pesan, nomor pengirim, nomor tujuan tersamar, status, nomor percobaan, kode galat, dan waktu hasil akhir; tanpa isi pesan dan tanpa nomor lengkap ([data.md](data.md) §1). Contoh A: laporan pemberitahuan diterima untuk nomor 0812 3456 7890 dari `branch:3`, percobaan 2, pukul 09.01; yang disimpan: pemberitahuan, `branch:3`, `0812••••7890`, diterima, percobaan 2, waktu 09.01. Contoh B: laporan yang sama datang dua kali, juga serentak; tetap satu catatan dan keduanya dijawab 204. Laporan terlambat dua jam tetap tercatat dengan waktu hasil akhir (09.01), bukan waktu diterima. Contoh C: dari internet alamat laporan menjawab 404 di port web biasa, dan tanpa tanda tangan sah menjawab 401 `invalid_signature` tanpa menyimpan apa pun ([backend.md](backend.md) §1). Contoh D: tabel pengiriman OTP di halaman Superadmin dan hitungan "gagal 24 jam" hanya menghitung catatan jenis OTP; catatan pemberitahuan belum punya tabel dan hitungan sendiri.

<a id="415-pemantauan-dan-peringatan"></a>
**4.15 Pemantauan dan peringatan**

Laravel membaca `GET /internal/sessions` tiap menit tanpa laporan `session.state`. Pemeriksaan meliputi `main` bila dilaporkan serta sesi cabang yang ada di aplikasi, termasuk cabang nonaktif. Pembacaan status dan lonceng tidak dicatat dalam audit.

- `disconnected` dan `needs_pairing` memulai satu kejadian sejak pemeriksaan pertama yang melihat gangguan. Perpindahan di antara keduanya tidak mengulang waktu mulai. Setelah **lebih dari 3 menit** (tepat 3 menit belum), kirim satu lonceng per nomor. Saat `connected`, tutup kejadian dan kirim satu lonceng pulih hanya jika peringatan sudah dibuat. Penerima mengikuti [09-notifications](../09-notifications/spec.md) §4.9.
- Bila layanan tidak terjangkau atau jawabannya tidak sah, pertahankan seluruh kejadian tanpa lonceng. Pada jawaban sah, sesi yang hilang atau cabang yang sudah tidak ada ditutup tanpa lonceng pulih.
- Gagal final pemberitahuan: lonceng ke petugas yang menekan "Kirim"; kiriman otomatis sistem ke dokter dan asisten praktik itu di cabang itu ([09-notifications](../09-notifications/spec.md)).
- Masa simpan catatan "Pengiriman WhatsApp": satu tahun bawaan, pilihan sama dengan masa simpan audit, bukan kelompok terkunci. Keadaan kode: diatur Superadmin sebagai baris ke-16 di seksi masa simpan Pengaturan sistem dan dibersihkan perintah `app:clean-whatsapp-delivery-attempts` harian 03:00 zona klinik ([backend.md](backend.md) §6.A); catatan lebih tua dari masa simpannya dihapus, jenis OTP maupun pemberitahuan. Aturan pengaturannya dimiliki [11-admin-settings](../11-admin-settings/spec.md).

**4.16 Keamanan dan privasi**

Keadaan kode: tanda tangan dua bentuk dan pemeriksaannya ada di service dan teruji, begitu juga penandatanganan laporan; pemeriksa laporan di Laravel (`VerifyWhatsappServiceSignature`) ada dan teruji terhadap vektor contoh di [backend.md](backend.md) §1.

- HMAC dua arah dengan satu secret; semua rute dan laporan mengikat metode dan jalur (§4.1); bind sesuai §4.1; port tidak dipublikasikan. Rincian dan checklist: [04-security-privacy.md](../../04-security-privacy.md) §Auth, §Privasi, §Secret.
- Isi pemberitahuan berisi data jadwal dan alasan petugas; tanpa data klinis. Nomor tersamar di log service dan di layar daftar; isi pesan tidak pernah di log.
- Pembatasan laju: limiter Laravel (permintaan OTP) dan jeda per nomor pengirim di service.

**4.17 Lingkungan**

Keadaan kode: sudah berlaku di repo (compose staging, skrip database, `app:whatsapp-setup`).

- Local: service manual, sesi di `whatsapp-service/storage/auth/<kunci>/`. Testing: tidak pernah menyambung ke WhatsApp sungguhan. Staging dan produksi: container `whatsapp` dengan berkas env sendiri (`whatsapp-service/.env.staging`), volume sesi, database service di MySQL yang sama. Rincian: [07-environments.md](../../07-environments.md).
- `app:whatsapp-setup` mengisi kunci bersama dan sandi database service di lokal; database dan akunnya dibuat skrip `docker/mysql/whatsapp-database.sh`. Langkah per lingkungan: [07-environments-whatsapp.md](../../07-environments-whatsapp.md) §Langkah pemasangan.

**4.18 Yang tidak ada**
- Tidak ada panduan darurat bila nomor diblokir. Tidak ada daftar nomor yang diizinkan (allowlist) di laptop. Sesi disimpan lokal tanpa cadangan.

**4.19 Antrean pesan: daftar, Kirim sekarang, Kirim ulang**

Keadaan kode: sisi server ada (`app/Http/Controllers/Admin/WhatsappQueueController.php`, Action di `app/Actions/Admin/`, klien `queue` dan `sendNow`); halaman di `resources/js/pages/admin/whatsapp-queue.tsx`. Hak: §2. Rute, props, dan kode galat: [backend.md](backend.md) §1, §3 A, §5, §7. Teks petugas: [backend.md](backend.md) §7.

- **Daftar menunggu** dibaca dari `GET /internal/queue?sender=…` per nomor pengirim. Superadmin membaca setiap sesi dari `GET /internal/sessions`; Admin cabang membaca `main` dan sesi cabang yang ia pegang (bila ada di daftar sesi). Baris disaring di server: bagi Admin cabang hanya pemberitahuan yang `request_id`-nya ada di tabel kaitan pesan dan cabang sesi potretnya ia pegang (OTP dan baris tanpa kaitan dibuang; contoh: pemberitahuan Cabang Solok tidak tampil bagi Admin cabang Padang, juga bila lewat nomor utama). Nama pasien, nomor tersamar, dan cabang dipetakan dari tabel kaitan lewat `request_id`, bukan dari layanan.
- **Baris tanpa aksi.** Baris OTP bagi Superadmin tampil dengan jenis "Kode OTP" tanpa `request_id`, nama, nomor, dan cabang (nomor tersamar dari layanan tidak ditampilkan karena bentuk tersamar aplikasi tidak bisa disusun darinya). Pemberitahuan di layanan yang tidak punya baris kaitan tampil bagi Superadmin dengan jenis "Pemberitahuan" dan nilai kosong yang sama. Baris `attempted` (sedang dikirim) tidak dapat dimajukan.
- **Urutan**: per nomor pengirim, `main` lebih dulu lalu sesi cabang menurut urutan jawaban daftar sesi; di dalam satu pengirim mengikuti urutan giliran jawaban layanan, tidak diurutkan ulang aplikasi.
- **Layanan galat.** Bila daftar sesi atau satu panggilan antrean gagal, daftar menunggu `null` dan keterangan galat terisi; tidak ada baris tebakan. Daftar gagal tetap tampil karena dibaca dari database aplikasi.
- **Daftar gagal final** dibaca dari `whatsapp_delivery_attempts`: baris `kind = notification` dengan `delivery_state` `failed` atau `connection_disconnected` yang `request_id`-nya ada di tabel kaitan dan tidak punya baris `accepted_by_client`; satu baris per `request_id` (catatan terbaru), terbaru dulu, berhalaman, dalam lingkup cabang yang sama. Kegagalan OTP tetap hanya di tabel "Pengiriman terakhir" halaman WhatsApp. Tiap baris memuat apakah Kirim ulang boleh dan, bila tidak, keterangannya.
- **Kirim sekarang** memanggil `POST /internal/messages/{request_id}/send-now`; layanan memajukan pesan sesuai §4.13 (tetap lewat jeda 4 dtk dan tidak mendahului OTP). Aplikasi mencatat audit, lalu kembali ke halaman antrean dengan toast. Hanya pesan yang punya kaitan dan berstatus menunggu yang punya tombol; `request_id` tanpa kaitan dan OTP: 404 (§2). Hasil: `success`; `not_waiting` (layanan 409: sedang dikirim atau sudah selesai); `not_found` (layanan 404, atau baris kaitan belum punya pengirim sehingga layanan tidak dipanggil); `failed` (layanan tidak terjangkau, antrean tidak tersedia, tanda tangan ditolak, atau jawaban tak dikenal).
- **Kirim ulang** menyusun ulang pesan dari data pendaftaran dan mengirimnya sebagai pesan baru (keputusan user 18 Des 2026). Syarat berurutan, diperiksa di server dalam satu transaksi yang mengunci sesi lalu pendaftaran untuk semua jenis pesan: (1) pesan itu gagal final: ada catatan pengiriman `notification` `failed` atau `connection_disconnected` untuk `request_id` itu dan tidak ada catatan `accepted_by_client`, kalau tidak `not_failed`; (2) belum digantikan: tidak ada baris kaitan lebih baru dalam kelompok yang sama untuk pendaftaran dan peran penerima yang sama, kalau tidak `superseded` (ini juga mencegah dua kali Kirim ulang untuk pesan yang sama); (3) pendaftaran belum berubah sejak pesan itu: sesi pendaftaran harus sama dengan sesi yang dikunci, lalu status, sesi, jam mulai dan jam selesai harus sesuai potret di baris kaitan, kalau tidak `appointment_changed`; (4) penerima masih punya nomor: peran `patient` memakai nomor HP pasien, peran `account` nomor HP akun induk, kosong = `recipient_missing`. Nomor yang dipakai adalah nomor sekarang peran itu, jadi bila pasien sudah mengganti nomor, pesan baru ke nomor baru. Contoh: pesan DITOLAK untuk Budi Santoso gagal tiga kali; pendaftarannya belum berubah dan belum ada pesan lebih baru; petugas menekan Kirim ulang, aplikasi menyusun teks DITOLAK dengan alasan yang sama, membuat satu baris kaitan baru dengan `request_id` baru, dan mendaftarkan job `SendAppointmentWhatsapp` setelah commit. Bila Budi sudah dipindah ke sesi lain, Kirim ulang ditolak `appointment_changed` dan tidak ada pesan baru.
  - Jadwal mundur membentuk satu kelompok. Tujuh jenis perubahan pendaftaran membentuk kelompok lain dan tetap saling menggantikan lintas jenis. Petugas dapat mengirim ulang Disetujui dan Jadwal mundur untuk pasien yang sama dalam urutan mana pun selama keduanya masih berlaku.
  - Khusus jadwal mundur, syarat (3) tetap memeriksa sesi dan kedua jam, tetapi status sekarang boleh Terdaftar, Terlambat, atau Menunggu meskipun berbeda dari potret. Syarat (3b) sebelum pemeriksaan nomor mengharuskan riwayat asal masih berlaku menurut [09-notifications/spec.md](../09-notifications/spec.md) §4.11. Jika tidak, tolak dengan `delay_changed`. Pesan baru memakai menit dan id riwayat dari kaitan lama.
- **Pesan baru** memakai jalur kirim biasa (`POST /internal/messages` lewat job `SendAppointmentWhatsapp`): jenis, peran penerima, dan alasan sama dengan pesan lama; peminta (`requested_by_user_id`) = petugas yang menekan, sehingga lonceng gagal kirim ([09-notifications/backend.md](../09-notifications/backend.md) §6.4) bila gagal lagi ditujukan kepadanya; potret status dan jadwal diambil dari pendaftaran sekarang; nomor lengkap dan teks hanya ada di payload job terenkripsi. Pesan lama tidak diubah: tetap gagal, dan isinya di layanan tetap kosong.
- **Audit**: kelompok `whatsapp`, aksi `send_whatsapp_message_now` dan `resend_whatsapp_message`, properti hanya `session` (pengirim baris kaitan, boleh kosong), `result`, `error_code`; tanpa subjek model, nomor, isi pesan, dan `request_id`. Dicatat juga saat ditolak atau gagal; tidak dicatat saat 403 atau 404. Audit Kirim ulang ditulis di dalam transaksi yang sama: penolakan tetap tersimpan beserta auditnya, sedangkan galat penyusun atau penyimpanan membatalkan baris kaitan, job, dan audit sekaligus dan galatnya dilempar ke atas.
- Tidak ada tombol untuk OTP; kode OTP tidak pernah tampil. Pembacaan daftar tidak diaudit.

**4.20 Pemeriksaan tepat sebelum kirim pemberitahuan**

Keadaan kode: pemeriksa ada di `whatsapp-service/src/message-check.ts` dan dipakai pengirim antrean (`message-dispatcher.ts`), teruji. Bentuk pesan tanya dan jawab: [backend.md](backend.md) §1; kolom, penutupan, dan penguncian: [data.md](data.md) §2 dan §3. Penilaian "masih berlaku" dimiliki aplikasi, bukan layanan (aturan per jenis: lihat bawah).

- **Aturan.** Tepat sebelum setiap percobaan kirim pemberitahuan (`kind=notification`), layanan bertanya ke aplikasi "boleh dikirim?" lewat alamat laporan (§4.14), dan hanya mengirim bila jawabannya "boleh". Aplikasi menilai ulang nomor tujuan, pendaftaran, dan jadwal mundurnya; layanan tidak menilai isi pesan. Pesan yang sudah tidak berlaku dibatalkan dan terlihat petugas sebagai gagal kirim. Pesan yang sudah terkirim ke WhatsApp tidak bisa ditarik.
- **Tiga jawaban.** Boleh. Tidak boleh, dengan salah satu tujuh kode alasan (§6). Atau tidak terjawab: status selain 200 (termasuk aplikasi versi lama yang belum mengenal pertanyaan ini), isi bukan JSON yang dikenal, batas waktu 5 dtk habis, atau sambungan ditolak. Jawaban yang tidak dikenal tidak pernah dianggap boleh.
- **Kapan bertanya.** Hanya untuk pemberitahuan; OTP tidak pernah ditanyakan dan tetap didahulukan. Hanya saat nomor pengirim tersambung, giliran nomor itu sudah tiba (jeda 4 dtk lewat), jadwal pesan sudah tiba, dan tidak ada kiriman nomor itu yang sedang berjalan. Selama nomor terputus atau perlu scan QR tidak ada pertanyaan dan pesan tetap menunggu (§4.10). Nomor cabang tanpa sesi tetap ditutup `session_deleted` tanpa bertanya (§4.10).
- **Satu pertanyaan per nomor, tanpa menahan.** Paling banyak satu pertanyaan berjalan per nomor pengirim, untuk pemberitahuan terdepan (urutan giliran §4.13) di antara yang tidak sedang menunggu jeda tanya ulang. Pertanyaan tidak menahan nomor itu: OTP nomor itu tetap diambil dan dikirim selama menunggu jawaban, dan nomor lain tidak terpengaruh. Satu pesan yang tidak terjawab tidak menahan pesan lain di nomor yang sama.
- **Pesan tetap menunggu selama ditanyakan.** Statusnya tetap `queued`: tidak menjadi `attempted`, jumlah percobaan tidak naik, dan jadwalnya tidak berubah. Bila layanan mati di tengah pertanyaan, pesan tidak menjadi `send_interrupted` dan ditanyakan lagi setelah layanan menyala.
- **Jawaban boleh berlaku 5 dtk dan sekali pakai.** Jawaban boleh yang berumur paling lama 5 detik (tepat 5.000 md masih berlaku, 5.001 md tidak) dipakai satu kali, saat pesan itu diambil untuk dikirim. Bila giliran sempat diambil OTP dan jawaban kedaluwarsa, pesan ditanyakan lagi. Coba ulang dan pesan yang dikembalikan ke antrean karena sambungan putus di tengah kirim juga wajib ditanyakan lagi.
- **Tidak boleh: pesan ditutup tanpa dikirim.** Pesan `queued` itu menjadi `failed` dengan kode alasan sebagai `error_code`, isinya dikosongkan, jumlah percobaan tidak berubah, dan jeda 4 dtk tidak terpakai sehingga pesan basi di belakangnya tidak menunda pesan yang masih berlaku. Hasil ini dilaporkan lewat `message.final` yang sudah ada (§4.14) dan tampil di `GET /internal/messages/{request_id}`; pesan itu tidak lagi muncul di `GET /internal/queue`. Pesan yang pada saat itu sudah bukan `queued` tidak diubah.
- **Tidak terjawab: menunggu dan ditanyakan lagi.** Pesan tetap `queued` dan tidak terkirim, tidak hilang. Pertanyaan berikutnya untuk pesan itu baru boleh setelah jeda 1 dtk, lalu berlipat dua sampai paling lama 30 dtk (1, 2, 4, 8, 16, 30, 30, … dtk). Jeda dihitung per pesan dan disimpan di memori, jadi hilang saat layanan dimulai ulang (pertanyaan pertama sesudahnya langsung).
- **Contoh A (nomor cabang terputus berjam-jam).** Pukul 09.00 asisten Cabang Padang (`branch:3`) mengirim kabar "mundur 40 menit" ke Budi, tetapi WhatsApp Cabang Padang terputus. Selama terputus layanan tidak bertanya apa pun dan pesan tetap `queued`. Pukul 11.00 nomor tersambung lagi: layanan bertanya, dan aplikasi menjawab tidak boleh karena jadwal mundurnya sudah berubah (`delay_changed`). Pesan ditutup `failed` dengan `error_code` `delay_changed`, isinya dikosongkan, percobaan tetap 0, tidak ada yang dikirim ke WhatsApp, dan satu laporan `message.final` terkirim ke aplikasi sehingga petugas melihatnya.
- **Contoh B (aplikasi sedang mati).** Aplikasi tidak menjawab: pesan Budi tidak terkirim dan tidak hilang. Layanan bertanya lagi setelah 1, 2, 4, 8, 16, lalu tiap 30 dtk; begitu aplikasi hidup dan menjawab boleh, pesan terkirim satu kali. Aplikasi lama yang menjawab 404 atau 422 diperlakukan sama, sehingga pemberitahuan hanya menunggu, tidak terkirim tanpa diperiksa ([07-environments-whatsapp.md](../../07-environments-whatsapp.md) §Langkah pemasangan).
- **Contoh C (OTP tidak menunggu).** Cabang yang belum mengatur nomor memakai nomor utama `main`; satu pemberitahuan di sana sedang ditanyakan dan aplikasi lambat menjawab (menggantung 5 dtk). Pada saat itu OTP lupa sandi masuk: OTP langsung diambil dan dikirim tanpa menunggu jawaban itu.
- **Contoh D (satu pesan galat tidak menahan yang lain).** Di `branch:3` ada pesan A untuk Ani dan pesan B untuk Budi di belakangnya. Aplikasi selalu menjawab 500 untuk A (datanya janggal) dan menjawab boleh untuk B. B terkirim; A tetap `queued` dan terus ditanyakan menurut jedanya sendiri tanpa menahan B.
- **Celah yang tersisa.** Keadaan bisa berubah di antara jawaban "boleh" dan penyerahan pesan ke WhatsApp: paling lama 5 dtk masa berlaku jawaban ditambah batas kirim 20 dtk (§4.13). Celah ini tidak dicegah. Pesan yang sudah diterima WhatsApp tidak bisa ditarik; perubahan sesudahnya tidak memengaruhi pesan itu.
- **Aturan per jenis: lihat bawah.**

## 5. Status & transisi

**Status koneksi (service, per sesi)** — dibaca aplikasi dari `GET /internal/sessions` (tidak disimpan di database).

| Dari | Peristiwa (kode: `whatsapp-connection.ts`) | Ke |
|---|---|---|
| (awal) | proses mulai | `disconnected` |
| any | update `qr` | `needs_pairing` (QR tersimpan, akun kosong) |
| any | `connection: open` | `connected` (QR dikosongkan, hitung gagal 0) |
| any | `close`, `loggedOut` | `needs_pairing`; sesi dipindah; socket baru |
| any | `close`, `restartRequired` | `disconnected`; socket baru segera |
| any | `close`, penyebab tanpa reconnect | `disconnected`; tidak reconnect |
| any | `close`, penyebab lain | `disconnected`; reconnect dengan jeda 1 sampai 30 dtk |
| any | reset pairing sukses | `needs_pairing`; socket baru |
| any | reset pairing gagal pindah sesi | `disconnected`; reconnect dijadwalkan |
| any | hapus sesi nomor utama | `needs_pairing`; folder sesi baru kosong; socket baru |
| any | hapus sesi cabang | `disconnected`; tanpa socket; sesi keluar dari daftar |
| any | hapus sesi, folder gagal dihapus | `disconnected`; reconnect dijadwalkan; sesi tetap terdaftar |

**Status pengiriman (`WhatsappDeliveryState`)**: `queued` → `attempted` → `accepted_by_client` | `failed` | `connection_disconnected`. Keadaan sekarang: Laravel menulis hasil akhir tiap laporan `message.final` (`accepted_by_client`, `failed`, `connection_disconnected`) di `whatsapp_delivery_attempts`; `queued` dan `attempted` ada di enum dan label tetapi tidak masuk laporan akhir.

**Status pesan di antrean service** (kolom `outbound_messages.state`; aplikasi mengisinya untuk OTP lupa sandi, §4.11 dan §4.13) memakai nilai yang sama:

| Dari | Peristiwa | Ke |
|---|---|---|
| (baru) | masuk antrean | `queued` |
| `queued` | giliran kirim | `attempted` |
| `queued` | OTP menunggu 5 menit | `failed` (`otp_expired`) |
| `queued` | nomor pengirim tidak punya sesi (§4.10) | `failed` (`session_deleted`) |
| `queued` | pemberitahuan: aplikasi menjawab tidak boleh dikirim (§4.20) | `failed` (salah satu tujuh kode alasan di §6) |
| `attempted` | diterima klien Baileys | `accepted_by_client` |
| `attempted` | gagal dan masih ada jatah coba ulang | `queued` dengan jadwal baru |
| `attempted` | pemberitahuan, sambungan putus saat mengirim | `queued` tanpa mengurangi jatah percobaan |
| `attempted` | gagal dan jatah habis, atau OTP melewati 20 dtk | `failed`; `connection_disconnected` bila sebab terakhir sambungan |
| `attempted` | service mati sebelum hasil dicatat | `failed` (`send_interrupted`) saat service mulai lagi |
| `attempted` | gagal, atau jam coba ulang tiba tanpa hasil, setelah sesi nomor itu hilang | `failed` (`session_deleted`) |

**Kirim ulang** (kecuali OTP) tidak mengubah status pesan gagal: pesan lama tetap `failed` atau `connection_disconnected`, dan pesan baru dengan `request_id` baru mulai dari `queued` (§4.19).

## 6. Istilah & enum

| Istilah | Definisi |
|---|---|
| Service WhatsApp | Program Node.js + Baileys di `whatsapp-service/`. Keadaan sekarang: mengirim OTP. Rancangan: juga pemberitahuan perubahan pendaftaran. |
| Nomor utama | Nomor WhatsApp milik aplikasi (kunci `main`), mengirim OTP, dikelola Superadmin. Rancangan. |
| Nomor cabang | Nomor WhatsApp satu cabang (kunci `branch:<id>`), mengirim pemberitahuan cabang itu. Sesinya sudah dapat dipegang service (§4.10); pengaturannya dari aplikasi masih rancangan. |
| Kunci sesi | `main` (nomor utama) atau `branch:<id>` (nomor cabang, `<id>` = id cabang tanpa nol di depan); juga nama folder sesi `storage/auth/<kunci>/` dan nilai `sender` di antrean. |
| Antrean pesan | Daftar pesan yang menunggu dikirim service, per nomor pengirim. Antrean menyala bersama service dan menerima OTP lupa sandi dan pemberitahuan perubahan pendaftaran dari aplikasi, termasuk jadwal mundur (§4.13). Halaman "Antrean pesan WhatsApp" memuat daftar menunggu dan daftar pemberitahuan gagal final (§4.19). |
| Kirim sekarang | Aksi petugas yang memajukan satu pesan menunggu ke depan antrean nomor pengirimnya; tetap lewat jeda 4 dtk (§4.13, §4.19). |
| Kirim ulang | Aksi petugas pada pemberitahuan gagal final: aplikasi menyusun ulang pesan dari data pendaftaran dan mengirimnya sebagai pesan baru; hanya dikirim bila masih berlaku (§4.19). |
| Laporan hasil | Kiriman `message.final` dari service ke aplikasi setelah satu pesan mencapai hasil akhir (§4.14). |
| Kontak bantuan | Didefinisikan di [Pengaturan admin](../11-admin-settings/spec.md#6-istilah--enum); dipakai di pesan gagal OTP (§4.11). |
| Kode OTP | Didefinisikan di [01-auth-account](../01-auth-account/spec.md#6-istilah--enum); aturan sebutan di [design/05](../../design/05-ux-writing.md#32-kode-otp). |
| Nomor pengirim | Nomor akun sesi utama atau cabang. Layanan mengirim `account.phone` dalam bentuk `62…`. Laravel hanya meneruskan `phone_masked` seperti `0812••••7890` ke tabel. Jika nomor tidak diketahui, tabel menampilkan “—”. |

**`WhatsappConnectionState`** (`app/Enums/WhatsappConnectionState.php`, tidak disimpan di database; sumber `connection` tiap sesi di `GET /internal/sessions`)

| Nilai | Label |
|---|---|
| `connected` | Tersambung |
| `disconnected` | Terputus |
| `needs_pairing` | Perlu scan QR |

Label ini berlaku untuk tabel nomor. "Belum diatur" adalah keadaan baris tabel untuk cabang yang belum punya sesi di service, bukan nilai enum (`state` = `not_configured`, teks `whatsapp.state_not_configured`); teks tampilan: [ui.md](ui.md) §4.

**`WhatsappMessageKind`** (`app/Enums/WhatsappMessageKind.php`; kolom `whatsapp_delivery_attempts.kind`, juga kolom `kind` laporan `message.final`)

| Nilai | Arti |
|---|---|
| `otp` | pesan Kode OTP |
| `notification` | pemberitahuan perubahan pendaftaran |

**`WhatsappDeliveryState`** (`app/Enums/WhatsappDeliveryState.php`; kolom `whatsapp_delivery_attempts.delivery_state`)

| Nilai | Label |
|---|---|
| `queued` | Dalam antrean |
| `attempted` | Sedang dikirim |
| `accepted_by_client` | Diterima layanan WhatsApp |
| `failed` | Gagal |
| `connection_disconnected` | WhatsApp terputus |

Label tidak memakai "Terkirim" atau "Sampai": sistem tidak punya bukti pesan sampai ke penerima.

**Kode alasan tidak boleh dikirim** (kolom `error_code` pesan pemberitahuan yang ditutup karena jawaban tidak boleh, §4.20; satu daftar di `whatsapp-service/src/message-policy.ts`; makna per kode dinilai aplikasi)

| Kode | Arti |
|---|---|
| `superseded` | pesan ini sudah digantikan pesan lain yang lebih baru |
| `appointment_changed` | pendaftaran sudah berubah sejak pesan dibuat |
| `session_passed` | sesinya sudah lewat |
| `delay_changed` | jadwal mundur sudah berubah atau dicabut |
| `recipient_missing` | penerima tidak lagi punya nomor |
| `recipient_changed` | nomor penerima sudah berganti |
| `message_unknown` | aplikasi tidak mengenal pesan ini |

Definisi lain: `session_deleted` = kode galat pesan yang ditutup karena nomor pengirimnya tidak punya sesi lagi (§4.10); `request_id` = UUID satu permintaan kirim (sama untuk semua percobaan satu tantangan OTP); `error_code` = kode galat service/klien ([backend.md](backend.md) §7); `generation` = penghitung yang membuat event dan timer socket lama diabaikan.

## 7. Keputusan & alasan

- DL-22 — TypeScript dijalankan langsung di Node 24 dengan `node:http`: tanpa build dan dependensi tambahan.
- DL-23 — HMAC-SHA256 atas `timestamp.body`, toleransi 300 dtk, endpoint `pairing-qr`: PRD hanya menyebut HMAC secara umum.
- PRD §8.4 — API internal memakai HMAC, jaringan internal, dan log tersamar: Baileys bukan API resmi sehingga service tidak boleh terbuka dan tidak boleh membocorkan isi pesan atau nomor.
- DL-28 — OTP: RateLimiter Laravel dan job `ShouldBeEncrypted`: fitur bawaan, kode tidak tersimpan polos di tabel `jobs`; bagian job pengirim dienkripsi diganti D-570.
- DL-34 — OTP 6 digit: PRD tidak menyebut panjang kode.
- DL-58, D-207 — `app:whatsapp-setup` membuat kunci bersama di dua file tanpa menampilkannya, izin file service 0600: pengisian manual rawan tidak sama.
- D-03 — Baileys dikunci tepat; upgrade lewat keputusan baru dan uji kirim OTP ulang.
- D-396 — Baileys 7.0.1 tepat: versi WhatsApp Web bawaan versi Baileys sebelumnya terlalu tua dan ditolak server (405).
- D-05 — service di folder terpisah `whatsapp-service/`.
- D-20 — label status pengiriman berbahasa Indonesia; hindari "Terkirim" karena tidak ada bukti sampai.
- D-36 (6f) — TypeScript, tipe Node, dan `qrcode` untuk gambar QR pairing.
- D-195 — kerangka `package.json`, type stripping, script `start`: mengikuti rekomendasi resmi Node, tanpa `dotenv`.
- D-196 — kontrak HTTP, kode galat, idempotensi, reconnect, log, batas body: satu tabel agar klien Laravel memetakan tanpa menebak.
- D-197 — FK `restrict` pada catatan percobaan: tanpa hapus otomatis.
- D-198 — klien Laravel menandatangani string body yang persis dikirim, pemetaan hasil, exception berkode, timeout bukan dari env.
- D-199 — job kirim OTP: payload terenkripsi, queue `otp`, cek `health` sebelum menerbitkan tantangan; bagian job dan queue `otp` diganti D-570.
- D-202 — reset pairing eksplisit memutus tautan, memindah sesi, dan membuat QR baru: menghindari socket lama hidup bersamaan.
- D-241 — akun pengirim (`account`) ditampilkan dan `/internal/health` memuatnya: petugas perlu tahu nomor yang terhubung.
- D-246 — kegagalan OTP 24 jam hanya keterangan dan tidak mengubah status Sehat/Bermasalah: status mengikuti koneksi. Diubah D-890.
- D-394 (4), D-461 — bind bawaan `127.0.0.1` diatur `HOST`; staging `0.0.0.0` di jaringan container tanpa publikasi port, HMAC tetap: container `app` dan `queue` perlu memanggil service.
- D-462 — tabel status health `{connection, account}`; daftar endpoint ditulis lengkap (rute sekarang dan rute rancangan) tanpa menyebut angka: jumlah rute akan bertambah.
- D-430, D-431 — satu kutipan teks netral dan istilah "Kode OTP" untuk pasien: "OTP" sudah dipahami pengguna.
- D-453 — pemberitahuan perubahan pendaftaran lewat WhatsApp: kanal WhatsApp lebih mudah dijangkau pasien daripada notifikasi website.
- D-478 — OTP menampilkan hasil kirim nyata dengan anti-enumerasi; jeda kirim ulang 30, 60, 120 dtk + 5 per jam per nomor dan IP; coba ulang langsung, +5, +15 dtk; teks gagal menyebut bantuan klinik: pasien perlu tahu kegagalan tanpa membuka status nomor.
- D-479 — kontak bantuan klinik dan nomor kontak cabang: pasien perlu tahu siapa yang dihubungi saat OTP gagal.
- D-480 — pemberitahuan: isi dan teks di 09, aturan penerima di 01, coba ulang langsung, +1, +5 menit: keputusan user atas privasi dan jangkauan.
- D-481 — nomor utama (OTP, Superadmin) dan nomor per cabang (pemberitahuan); Admin cabang boleh status, scan QR, sambung ulang, hapus sesi cabangnya: setiap cabang menyiapkan nomornya sendiri.
- D-482 — lonceng sambungan bermasalah lebih dari 3 menit dan saat pulih; halaman Antrean pesan; masa simpan "Pengiriman WhatsApp" satu tahun: petugas perlu melihat dan memaksa kirim pesan yang tertahan.
- D-525 — pemberitahuan jadwal mundur memakai jalur kirim WhatsApp yang sama (antrean, jeda, coba ulang, lonceng gagal kirim, nomor cabang, penerima) sebagai jenis pemberitahuan baru, bukan jalur terpisah; isi dan pemicu di [09-notifications/spec.md](../09-notifications/spec.md) §4.11.
- D-569 — Semua layar WhatsApp memakai label sambungan "Tersambung", "Terputus", "Perlu scan QR", dan "Belum diatur" (cabang tanpa nomor sendiri); alasan: keputusan user 13 Des 2026 (satu istilah untuk semua layar agar petugas tidak bingung antara dua nama untuk keadaan yang sama).
- D-570 — Setelah jalur baru (antrean dan coba ulang di service) lulus test, jalur lama dihapus dalam pekerjaan yang sama: kirim langsung `send-otp`, queue `otp`, dan job `SendPasswordResetOtp` di Laravel; OTP ikut jalur baru; endpoint `health`, `pairing-qr`, dan `pairing/reset` dipertahankan hanya bila dipakai rute atau layar baru, dan nama `sending` dengan `attempted` disatukan menjadi satu istilah, keduanya ditetapkan saat tiket; alasan: keputusan user 13 Des 2026 (satu jalur kirim, tanpa kode mati, dan OTP tidak terkirim dua kali).
- D-571 — Nama pasien dan cabang di halaman Antrean pesan dipetakan aplikasi utama dari data pendaftaran lewat `request_id`; service tidak menyimpan nama; alasan: keputusan user 13 Des 2026 (salinan data pribadi lebih sedikit dan nama selalu terbaru).
- D-483 — service punya antrean dan database sendiri, idempotensi `request_id` di database, jeda per nomor, OTP didahulukan, callback ber-HMAC: idempotensi harus tahan restart dan jeda diatur di satu tempat.
- D-484 — tanpa panduan darurat nomor diblokir, tanpa allowlist, sesi lokal tanpa cadangan: pilihan user.
- D-704 — penyambung MySQL service WhatsApp adalah `mysql2`, dipasang hanya di `whatsapp-service/`, dengan database terpisah di server MySQL yang sama dengan aplikasi; versi paket dikunci D-730, nama database dan variabel env ditetapkan D-736 ([07-environments.md](../../07-environments.md) §Keputusan & alasan); alasan: akun layanan yang tersambung ke internet lewat pustaka WhatsApp tidak resmi hanya bisa membuka antrean pesan, bukan rekam medis, dan tabel aplikasi diatur migrasi Laravel sedangkan tabel antrean diatur layanan, sehingga keduanya tidak saling merusak (keputusan user 17 Des 2026).
- D-730 — penyambung MySQL `mysql2` dikunci di 3.26.6 tepat; alasan: lisensi MIT, tanpa skrip pemasangan, `npm audit` tanpa temuan untuk paket ini (17 Des 2026), dan memuat batas ukuran paket dari server (perbaikan keamanan 3.26.5), sedangkan 3.27.0 baru berumur dua hari dan hanya menambah fitur yang tidak dipakai.
- D-731 — jeda 4 dtk per nomor pengirim, tanpa batas per menit terpisah; alasan: 30 pesan selesai dalam 116 dtk dan jeda itu sendiri sudah membatasi 15 pesan per menit.
- D-732 — satu istilah `attempted` di service dan Laravel, `sending` tidak dipakai; alasan: nilai dan label "Sedang dikirim" sudah ada di enum, database, dan layar.
- D-733 — pesan `attempted` yang ditemukan saat service mulai menjadi `failed` dengan `send_interrupted`; alasan: kiriman ganda dilarang dan kegagalannya tetap terlihat petugas.
- D-734 — OTP yang melewati batas kirim 20 dtk langsung gagal final sedangkan pemberitahuan dicoba ulang, dan OTP yang menunggu 5 menit gagal final `otp_expired` tanpa dikirim; alasan: halaman verifikasi hanya menunggu 20 sampai 25 dtk, dan kode kedaluwarsa tidak berguna serta tidak boleh tetap tersimpan; alasan jendela 20–25 dtk diganti D-809 (batas tunggu 60 dtk), aturan batas kirim 20 dtk tetap.
- D-737 — `app:whatsapp-setup` mengisi sandi database service hanya bila kosong dan `--force` tidak pernah menggantinya; alasan: akun MySQL sudah memakai sandi itu, sehingga mengganti diam-diam memutus antrean.
- D-740 — tanpa konfigurasi database yang sah service menolak menyala, sedangkan database yang mati saat service hidup tidak mematikan jalur OTP dan antrean mencoba menyambung lagi sendiri; alasan: konfigurasi salah harus ketahuan saat start, tetapi gangguan database tidak boleh menghentikan OTP lupa sandi; diganti D-812.
- D-735 — tabel `outbound_messages` dan `sender_slots` dibuat service saat tersambung; alasan: tabel antrean diatur service, bukan migrasi Laravel (D-704).
- D-741 — sesi yang diputus WhatsApp (`loggedOut`) atau di-reset dipindah ke `<kunci>-logged-out-<waktu>` di folder yang sama dengan folder sesi; alasan: nama arsip memuat kuncinya sehingga arsip tiap nomor bisa dibedakan, dan arsip tetap di volume sesi staging yang sama.
- D-742 — sesi versi lama di `storage/auth/` dipindah langsung ke `storage/auth/main/` saat mulai, `creds.json` paling akhir; alasan: nomor utama yang sudah tersambung tetap tersambung tanpa scan QR, dan pemindahan yang terhenti bisa dilanjutkan tanpa kehilangan tautan perangkat.
- D-743 — sesi cabang dibuat oleh perintah reset untuk kunci itu; pesan cabang yang tidak punya sesi ditutup `session_deleted` oleh pengirim antrean; hapus sesi nomor utama langsung menyiapkan QR baru. Pesan yang menunggu ditutup gagal dan tidak pindah ke nomor utama adalah keputusan user 17 Des 2026; alasan: pesan cabang tidak boleh tiba-tiba dikirim dari nomor lain, dan kegagalannya tetap terlihat petugas.
- D-744 — nomor tujuan (`phone`) tetap tersimpan di database layanan setelah pesan final dan dilaporkan, sedangkan isi pesan tetap dikosongkan; hanya nomor yang memang ada di baris pesan, tanpa tabel atau daftar kontak; alasan: keputusan user 17 Des 2026 ("nomornya tetap tersimpan sebagai database contact").
- D-745 — permintaan pesan tidak punya `priority`; urutan ditentukan dari `kind`; alasan: OTP selalu didahulukan dan pemberitahuan tidak pernah, jadi dua nilai yang bisa bertentangan tidak berguna.
- D-746 — pesan yang dimajukan petugas mendahului pesan biasa nomor itu menurut urutan ditekan (waktu tekan pertama disimpan di `promoted_at`), dan tidak mendahului OTP; alasan: petugas yang menekan lebih dulu dilayani lebih dulu, dan kode OTP hanya berlaku sebentar.
- D-747 — laporan hasil disimpan sebagai kewajiban di database dan diulang 1, 2, 4 dtk dan seterusnya sampai paling lama tiap 5 menit, tanpa batas jumlah; alasan: hasil tidak boleh hilang saat aplikasi mati.
- D-748 — `message.final` memuat `kind`, `sender`, dan `phone`; alasan: aplikasi membutuhkannya untuk catatan pengiriman, dan bentuk tersamar aplikasi tidak bisa disusun dari bentuk tersamar layanan.
- D-749 — catatan pengiriman di aplikasi memperluas tabel `whatsapp_delivery_attempts` (jenis pesan, nomor pengirim, nomor tujuan tersamar, dan `otp_challenge_id` boleh kosong) dan tidak membuat tabel baru; baris job OTP yang ada tetap sah lewat nilai bawaan `otp` dan `main`. Keputusan teknis mandor paket 17 Des 2026, bukan keputusan user; alasan: satu tempat untuk riwayat pengiriman dan hitungan gagal, dan indeks unik (`request_id`, nomor percobaan) yang sudah ada langsung menjadi pengaman laporan ganda.
- D-750 — penerima laporan berada di `routes/internal.php`, didaftarkan di `bootstrap/app.php` di luar grup `web` dan hanya dijaga tanda tangan HMAC (tanpa sesi, cookie, CSRF, atau login). Keputusan teknis mandor paket 17 Des 2026, bukan keputusan user; alasan: pemanggilnya layanan, bukan pengguna, dan grup `web` memasang sesi dan gerbang akun yang tidak berarti untuk layanan; `bootstrap/app.php` hanya bertambah satu pendaftaran rute.
- D-751 — rute antrean, rute sesi, dan laporan `message.final` menandatangani `timestamp + "." + METODE + "." + jalur + "." + rawBody` (jalur mentah termasuk query) dan menolak bentuk lama tanpa cadangan atau penanda versi; empat rute lama memakai bentuk lama sampai dipindah di PK-44.6; memperluas DL-23 tanpa menghapusnya. Keputusan user 17 Des 2026 (pilihan a); alasan: tanda tangan satu perintah tidak boleh berlaku untuk perintah lain, dan rute lama menyusul di PK-44.6.
- D-752 — sambungan service ke MySQL selalu lewat TLS dengan sertifikat bawaan MySQL, tanpa pemeriksaan sertifikat, minimal TLS 1.2, tanpa variabel env baru, tanpa langkah pasang baru, tanpa cabang yang mematikannya, dan tanpa pengambilan kunci publik (`allowPublicKeyRetrieval`) sebagai cadangan; MySQL yang tidak menawarkan TLS membuat service menolak menyambung, tidak turun ke sambungan tanpa TLS. Keputusan user 17 Des 2026 (pilihan a); alasan: login pertama sebuah akun setelah MySQL menyala hanya lolos lewat TLS atau kunci publik, dan TLS sekaligus menyandikan sandi serta data, termasuk nomor HP. Kelemahan yang diterima: sertifikat tidak diperiksa, jadi pihak di jaringan internal container yang menyamar sebagai MySQL dapat membaca sandi akun service dan data antrean, termasuk nomor tujuan, yang dikirim lewat sambungan itu; pemeriksaan sertifikat ditunda.
- D-800 — klien Laravel hanya memanggil rute antrean dan rute sesi layanan, semuanya bertanda tangan metode dan jalur; halaman `admin/whatsapp` membaca status nomor utama dari `GET /internal/sessions`, QR dari `GET /internal/sessions/main/pairing-qr`, dan reset lewat `POST /internal/sessions/main/reset`, sedangkan empat rute lama tidak dipanggil lagi kecuali `send-otp` untuk job OTP sampai jalur OTP pindah ke antrean, lalu dicopot dari layanan di paket G5-otp; alasan: rute lama dipertahankan hanya bila dipakai (D-570), dan tanda tangan satu perintah tidak boleh berlaku untuk perintah lain (D-751).
- D-801 — metode klien baru `enqueueMessage`, `messageStatus`, dan `sessions`, sedangkan `status()`, `health()`, `pairingQr()`, dan `resetPairing()` tetap bernama sama dan kini membaca sesi `main`; alasan: pemanggil yang ada (permintaan OTP, halaman WhatsApp admin, reset pairing) tidak perlu berubah.
- D-802 — jawaban 503 `queue_unavailable` dari rute antrean menjadi exception klien `queue_unavailable` dengan pesan tetap "Antrean layanan WhatsApp tidak tersedia." (teks petugas, tidak terlihat pasien); alasan: pemanggil perlu membedakan antrean yang tidak tersedia dari layanan yang tidak terjangkau.
- D-803 — permintaan baru mengakhiri tantangan aktif lama dan sesi hanya memegang `request_id` permintaan terbaru, sehingga percobaan kirim kode lama berhenti karena urutan waktu (coba ulang ±20 dtk, permintaan berikutnya paling cepat 30 dtk) tanpa perubahan service; alasan: halaman hanya perlu menilai kiriman terbaru dan kode lama sudah tidak berlaku.
- D-804 — rute cek hasil kirim `GET /polling/password-reset/otp-delivery` (`polling.password-reset.otp-delivery`) di grup polling dengan `guest`, tanpa parameter, membaca sesi pemanggil sendiri, menjawab hanya `{"state": …}`, dan tidak menulis apa pun; alasan: halaman perlu membaca hasil kirim tanpa login dan tanpa membuka nomor, kode, atau `request_id`; diubah D-820 (rute cek menulis hasil beku ke sesi pemanggil sendiri).
- D-805 — sesi `password_reset` menyimpan `phone`, `requested_at`, `request_id` (UUID tiap permintaan yang lolos cek awal), dan `delivery` (`OtpDeliveryState`), tanpa migrasi, dan `request_id` serta `delivery` tidak pernah dikirim ke browser; alasan: hasil kirim perlu dinilai ulang tanpa menyimpan data baru di database dan tanpa membuka akun; diubah D-820 (sesi menambah kunci `delivery_result`).
- D-807 — antrean yang menolak OTP (`WhatsappServiceUnavailable` apa pun dari `enqueueMessage`) membuat hasil `failed` sedangkan tantangan tetap dibuat dan berlaku; alasan: kegagalan harus terlihat peminta dan tidak ditelan, sedangkan kode yang mungkin tetap tiba tidak boleh ditolak.
- D-808 — paket tidak langsung `ws` diperbarui dari 8.22.2 ke 8.23.3 lewat `npm audit fix` di `whatsapp-service/package-lock.json` dengan Baileys tetap 7.0.1; alasan: keputusan user 18 Des 2026, menambal GHSA-37g9-w4hg-h9qr tanpa mengganti Baileys.
- D-809 — hasil kirim baru diungkap setelah 5 dtk untuk semua nomor dan pesan yang masih antre atau dicoba ditunggu sampai 60 dtk (`config/clinic.php`), dinilai satu Action yang dipakai props awal Verifikasi kode dan rute cek berkala; batas kirim 20 dtk di service (D-734) tidak berubah; alasan: keputusan user 18 Des 2026 (B2) agar waktu tampil seragam dan kode yang tiba belakangan tetap berlaku.
- D-810 — nomor tak terdaftar dinilai saat permintaan dari cek awal sesi `main` dan kesiapan antrean (status `request_id` sendiri: 404 = siap, lainnya = gagal); alasan: memeriksa keduanya langsung tidak bergantung pada kiriman orang lain, dan kedua jenis nomor sama-sama melakukan satu panggilan antrean sehingga waktu respons seragam; diubah D-817.
- D-812 — database layanan yang mati saat layanan hidup membuat OTP gagal dikirim dengan jujur bagi nomor terdaftar dan tidak, sedangkan konfigurasi database yang salah tetap membuat layanan menolak menyala dan antrean tetap menyambung lagi sendiri; menggantikan D-740; alasan: keputusan user 18 Des 2026 (jalur `send-otp` dicopot menurut D-570, dan database layanan berada di server MySQL yang sama dengan aplikasi).
- D-816 — Jalur lama yang dicopot tidak diberi penanganan khusus: tiga jalur dijawab 404 `not_found` dan `/internal/messages/send-otp` dijawab menurut rute status pesan (POST 405, GET 404 `message_not_found` atau 401); alasan: pengecualian khusus jalur lama adalah sisa kode jalur lama, dan tidak ada rute yang menerima tanda tangan tanpa metode dan jalur.
- D-817 — sesudah jeda ungkap, nomor terdaftar dan tak terdaftar menjalankan panggilan yang sama tiap penilaian (status request_id lalu status nomor utama); nomor tak terdaftar terkirim hanya bila layanan tidak mengenal request_id dan nomor utama tersambung, gagal langsung bila nomor utama tidak tersambung, dan bila layanan atau antrean galat sedang mengirim sampai batas tunggu lalu gagal; mengubah D-810; alasan: keputusan user 18 Des 2026 §6 Pilihan A (gagal bila nomor utama tidak sanggup mengirim di jendela itu), waktu jawaban rute cek harus seragam (temuan peninjau T-1/T-3), dan gagal langsung memperkecil beda waktu tanpa angka baru (keputusan orchestrator 18 Des 2026); diubah D-819; diubah D-821.
- D-819 — untuk nomor tak terdaftar, nomor utama yang tidak tersambung membuat hasil gagal hanya selama batas tunggu sejak permintaan; sesudah batas itu hasil hanya dari status request_id (tidak dikenal layanan = terkirim, layanan galat = gagal), sedangkan kedua panggilan tetap dijalankan; mengubah D-817; alasan: keputusan user 18 Des 2026 §6 ("di jendela itu"), dan nomor terdaftar yang sudah terkirim tidak berubah saat nomor utama putus belakangan sehingga nomor tak terdaftar juga tidak boleh (temuan peninjau T2-1); dilengkapi D-820; diubah D-821.
- D-820 — hasil kirim Kode OTP yang sudah pasti (terkirim atau gagal) sesudah jeda ungkap dikunci di sesi pemulihan untuk kedua jenis nomor dan dikembalikan tanpa menilai ulang; rute cek dan props awal menulis kunci itu (`delivery_result`) ke sesi pemanggil sendiri lewat satu kelas bersama (`PasswordResetOtpDeliverySession`), kunci tidak pernah dikirim ke browser, dan permintaan kode baru menghapusnya; panggilan ke layanan (status `request_id` lalu status nomor utama) tetap dijalankan seragam untuk kedua jenis nomor tiap penilaian sesudah jeda ungkap walau hasil sudah beku (jawabannya diabaikan); mengubah D-804 (rute cek kini menulis hasil beku ke sesi pemanggil) dan D-805 (isi sesi), melengkapi D-819; alasan: keputusan user 18 Des 2026 (pilihan A setelah dijelaskan dasar OWASP: jawaban sama isi dan waktu; dengan gagal jujur hasil kirim diperlakukan sebagai status akhir yang dikunci), karena hasil nomor terdaftar adalah hasil pesan nyata yang final sedangkan penilaian tanpa ingatan untuk nomor tak terdaftar berubah saat nomor utama putus lalu pulih.
- D-821 — sesudah permintaan diterima, hasil kirim Kode OTP untuk nomor tak terdaftar hanya dinilai dari status request_id (tidak dikenal layanan = terkirim; layanan galat atau request_id dikenal = sedang mengirim sampai batas tunggu lalu gagal), dan status nomor utama tidak lagi menggagalkannya; GET /internal/sessions tetap dipanggil untuk kedua jenis nomor sebagai penyama panggilan; cek nomor utama saat permintaan tetap (kedua jenis langsung gagal); mengubah keputusan user 18 Des 2026 §6 (nomor utama terputus di jendela itu = pesan gagal), D-817, dan D-819; alasan: keputusan user 19 Des 2026 (pilihan 1): bila ada masalah setelah kode terkirim, pengguna meminta kode lagi dan saat itulah kegagalan diberitahukan; tanpa aturan ini nomor utama yang putus sesudah pesan nomor terdaftar diterima memberi beda isi yang dikunci D-820 (temuan peninjau T3-1).
- D-827 — catatan pengiriman WhatsApp dibersihkan perintah tersendiri `app:clean-whatsapp-delivery-attempts` (Action `App\Actions\Whatsapp\CleanWhatsappDeliveryAttempts`), harian 03:00 zona klinik tanpa mutex tambahan, terpisah dari `activitylog:clean`; menghapus baris yang `created_at`-nya lebih tua dari N × 365 hari (tepat di batas dipertahankan; Selamanya tidak menghapus). Alasan: `activitylog:clean` dan `CleanAuditLogs` tetap hanya untuk catatan aktivitas ([10-reports-audit/backend.md](../10-reports-audit/backend.md) §3.4), dan pola jadwal sama dengan pembersihan audit (D-220 (4)).
- D-828 — indeks biasa pada `whatsapp_delivery_attempts.created_at` (migrasi `2026_12_19_200000_add_created_at_index_to_whatsapp_delivery_attempts_table.php`, tanpa perubahan data). Alasan: perkiraan jumlah di layar masa simpan dan penghapusan harian sama-sama menyaring kolom itu, dan tabel bertambah dengan tiap OTP dan pemberitahuan.
- D-880 — gerbang Admin cabang meniru `SystemSettingPolicy`: role `admin` + izin `branches.manage` + `administersBranch($branch)`; `whatsapp.manage` tidak ditambahkan ke role Admin. Nomor utama bagi Admin cabang = 403 (tidak punya peran untuk nomor utama); cabang yang tidak dipegang atau tidak ada = 404 (`Response::denyAsNotFound()`); peran lain dan Admin tanpa cabang = 403. Pola 403 dan 404 mengikuti D-444 dan hak Admin cabang D-481; alasan lain tidak tertulis di sumber.
- D-881 — rute aksi per sesi: `main/qr`, `main/reset`, `main` (hapus), `branches/{branch}/qr`, `branches/{branch}/connect`, `branches/{branch}/reset`, `branches/{branch}` (hapus). QR tampil lewat rute GET yang merender halaman yang sama dengan prop `pairing`; rute lama `POST admin/whatsapp/pairing-reset` tetap ada sampai tampilan pindah. Alasan tidak tertulis di sumber. Diubah D-896.
- D-882 — `pairingQr()` dan `resetPairing()` menerima kunci sesi (bawaan `main`); `deleteSession(string $key)` baru; `sessions()` membaca `last_connected_at` ke `WhatsappServiceStatus::$lastConnectedAt`. Diizinkan orchestrator 19 Des 2026 dengan syarat pemanggil lama dan semua test OTP tetap hijau tanpa harapannya diubah. Rincian: kunci diperiksa dengan pola layanan sebelum permintaan; jawaban reset dan hapus harus berkunci sama dengan yang diminta; 404 `session_not_found` untuk sesi cabang menjadi `WhatsappServiceUnavailable` berkode, sedangkan untuk `main` yang selalu ada tetap `unexpected_response` (keputusan mandor paket G5-nomor 19 Des 2026); kunci ganda di jawaban memakai entri pertama.
- D-883 — nomor di tabel memakai `PhoneNumber::mask` (`0812••••7890`), sama dengan layar pengiriman dan `design/05-ux-writing.md` §15.3. Alasan tidak tertulis di sumber.
- D-884 — gagal kirim 24 jam per pengirim: jumlah baris `whatsapp_delivery_attempts` dengan `sender` = kunci sesi, `delivery_state` ∈ {`failed`, `connection_disconnected`}, `created_at` ≥ sekarang − 24 jam, semua jenis (OTP dan pemberitahuan), satu query berkelompok; baris "Belum diatur" bernilai `null` (tampil "—"). Alasan tidak tertulis di sumber.
- D-885 — Audit: `reset_whatsapp_pairing` (label tetap) mendapat properti `session`; aksi baru `connect_whatsapp_session`, `delete_whatsapp_session`, dan `open_whatsapp_qr` (membuka kode QR sesi yang perlu scan QR, sesuai D-481), masing-masing berproperti `session`, `result`, `device_unlinked`, `error_code`; whitelist `AuditLogResource::RULES['whatsapp']` hanya ditambah `session`. `BranchAuditScope` tidak berubah ([OQ-123](../../09-open-items.md#oq-123)). Label: "Pasangkan ulang WhatsApp", "Hubungkan WhatsApp cabang", "Hapus sesi WhatsApp", "Buka kode QR WhatsApp". `open_whatsapp_qr` dicatat saat rute QR dibuka dan sesinya `needs_pairing` sehingga aplikasi meminta QR: `result` `success` (gambar diterima), `unavailable` (layanan menjawab QR belum siap, `error_code` kosong), atau `failed` dengan `error_code`; status `connected`, `not_configured`, atau daftar sesi gagal dibaca tidak diaudit (tidak ada QR yang diminta). Alasan tidak tertulis di sumber; bagian "membuka QR tidak diaudit" dari rumusan awal dibatalkan karena menyempitkan D-481.
- D-886 — urutan baris: Superadmin = nomor utama lalu semua cabang (aktif dan nonaktif) urut `name` lalu `id`; Admin cabang = cabang yang ia pegang (`adminBranches`, aktif dan nonaktif) dengan urutan sama; kunci sesi di service untuk cabang yang tidak tampil diabaikan. Alasan tidak tertulis di sumber.
- D-887 — layanan tidak terjangkau: prop `numbers` = `null` dan `serviceError` terisi (teks galat yang sudah ada); tidak ada baris tebakan. Alasan tidak tertulis di sumber.
- D-888 — "Hubungkan" menolak bila cabang sudah punya sesi (cek `sessions()` dulu): toast peringatan, tanpa reset dan tanpa audit; bila pengecekan itu gagal: toast galat, tanpa reset dan tanpa audit (keputusan mandor paket). Alasan: supaya halaman basi tidak memutus sesi yang baru tersambung.
- D-889 — prop lama halaman `admin/whatsapp` (`connection`, `qr`, `account`, `summary`, `deliveryFailures`, `deliveries`) hanya dikirim untuk Superadmin; Admin cabang menerimanya `null` dan daftar pengiriman tidak dibaca. Alasan: data itu milik nomor utama dan OTP, yang tidak boleh dilihat Admin cabang; props lama tetap sampai tampilan baru menggantikannya (keputusan mandor paket G5-nomor 19 Des 2026). Diubah D-890.
- D-890 — User menghapus kartu status pada 19 Des 2026. Halaman hanya mengirim enam prop sesuai [backend.md](backend.md) §5. Lima prop lama `connection`, `qr`, `account`, `summary` dan `deliveryFailures` dihapus. Admin cabang menerima `deliveries` dan `filters` bernilai `null` karena pengiriman OTP hanya untuk Superadmin. Halaman status tidak meminta QR.
- D-896 — Rute `admin.whatsapp.pairing-reset` dan ability `manage-whatsapp` dihapus karena semua aksi memakai rute per sesi. Pemeriksaan Superadmin tinggal metode private `isSuperadmin` di `WhatsappConnectionPolicy`.
- D-900 — "Kirim ulang" tidak memakai rute layanan baru: aplikasi menyusun ulang teks lewat `AppointmentWhatsappMessage::compose` dan mengirimnya sebagai pesan baru (`request_id` baru, baris kaitan baru) lewat jalur antrean biasa (job `SendAppointmentWhatsapp`, `POST /internal/messages`); rute `POST /internal/messages/{request_id}/retry` tidak dibuat, layanan tidak diubah, dan isi pesan di layanan tetap dikosongkan saat final; alasan: keputusan user 18 Des 2026 (Kirim ulang menyusun ulang dari data pendaftaran), dan jalan paling sederhana karena isi lama sudah tidak ada di layanan.
- D-937 — Jadwal mundur dan tujuh jenis perubahan pendaftaran saling menggantikan hanya dalam kelompok masing-masing. Urutan petugas menekan Kirim ulang tidak boleh menghalangi kabar lain yang masih benar. Check-in tetap mengizinkan pemberitahuan jadwal mundur. Pemeriksaan riwayat sebelum nomor mencegah kabar basi terkirim meski menit yang sama dipasang ulang.
- D-940 — Semua Kirim ulang mengunci sesi lalu pendaftaran dan memeriksa ulang id sesi. Urutan ini mengganti bagian kunci D-901 agar kunci asing saat menyimpan kaitan tidak membuat Kirim ulang dan aksi antrean saling menunggu.
- D-960 — Layanan bertanya ke aplikasi tepat sebelum setiap percobaan kirim pemberitahuan dan hanya mengirim bila dijawab boleh; pemeriksaannya satu tempat dan tidak digandakan di job aplikasi; alasan: keputusan user 22 Des 2026 ("tepat sebelum mengirim, sistem memeriksa lagi nomor, pendaftaran, dan jadwal mundurnya. Pesan yang sudah tidak berlaku dibatalkan dan terlihat oleh petugas. Tes untuk perubahan setelah pesan antre ikut ditambahkan. Pesan yang sudah terkirim tetap tidak bisa ditarik."), karena penantian lama terjadi di layanan dan hanya aplikasi yang tahu keadaan pendaftaran.
- D-961 — Pertanyaan `message.check` memakai alamat dan tanda tangan laporan yang sudah ada, tanpa variabel env atau rute nginx baru, dan aplikasi dipasang lebih dulu; alasan: layanan baru dengan aplikasi lama hanya membuat pemberitahuan menunggu, tidak hilang dan tidak terkirim tanpa diperiksa.
- D-962 — Tanpa jawaban yang sah pesan tetap menunggu dan ditanyakan lagi dengan jeda per pesan 1 dtk berlipat dua sampai 30 dtk; selama satu pesan menunggu jedanya, pemberitahuan berikutnya di nomor yang sama boleh ditanyakan dan dikirim, tetap satu pertanyaan berjalan per nomor; batas tunggu satu pertanyaan 5 dtk; jawaban boleh berlaku 5 dtk dan sekali pakai; alasan: pesan tidak boleh terkirim tanpa jawaban boleh dan tidak boleh hilang, dan satu pesan yang galat tidak boleh menahan semua pemberitahuan cabang itu.
- D-963 — Pesan yang dijawab tidak boleh ditutup `failed` dengan kode alasannya, isinya dikosongkan, percobaan tidak bertambah, jeda 4 dtk tidak terpakai, dan dilaporkan lewat `message.final` yang ada; alasan: pesan basi terlihat petugas tanpa status atau laporan baru, dan pesan basi tidak menunda pesan yang masih berlaku.
- D-964 — OTP tidak ditanyakan dan pertanyaan pemberitahuan tidak menahan OTP di nomor yang sama; alasan: OTP tidak punya keadaan pendaftaran yang bisa basi dan sudah dibatasi umur 5 menit (D-734).
- D-901 — syarat Kirim ulang diperiksa di server dalam satu transaksi yang lebih dulu mengunci baris pendaftaran (`lockForUpdate`), berurutan dengan kode tolak `not_failed`, `superseded`, `appointment_changed`, `recipient_missing` (isinya di §4.19); pesan baru diminta atas nama petugas yang menekan; alasan: keputusan user 18 Des 2026 (kabar basi tidak boleh terkirim), dan tombol yang ditekan dua kali tidak boleh mengirim dua pesan. Bagian kunci diganti D-940. Cakupan `superseded` dijelaskan D-937.
- D-902 — halaman Antrean pesan memakai ability `view-whatsapp`; "Kirim sekarang" dan "Kirim ulang" memakai `manage-whatsapp-branch` atas cabang sesi potret baris kaitan, sehingga Superadmin semua cabang, Admin cabang hanya cabangnya (cabang lain 404), peran lain 403; pesan diikat lewat kolom `request_id` tabel kaitan, dan `request_id` yang tidak ada di tabel itu, termasuk semua OTP, 404 sebelum Policy; tidak ada ability baru dan `AppServiceProvider` tidak berubah; alasan: hak per nomor sudah ada (D-880, D-481) dan keduanya mengikuti pola 403 dan 404 yang sama.
- D-903 — daftar menunggu dibaca dari `GET /internal/queue?sender=…` per nomor pengirim dan disaring di server menurut lingkup (OTP dan baris tanpa kaitan dibuang bagi Admin cabang); daftar gagal final dibaca dari database aplikasi (satu baris per `request_id`, catatan terbaru, tanpa yang sudah `accepted_by_client`); layanan galat membuat daftar menunggu `null` tanpa baris tebakan; alasan: nama pasien dan cabang hanya ada di aplikasi (D-571), OTP tidak boleh sampai ke Admin cabang, dan galat harus jujur (D-887).
- D-904 — klien Laravel menambah `queue(string $sender)` dan `sendNow(string $requestId)` dengan kode galat baru `message_not_found` dan `message_not_waiting` bersama pesan tetapnya ([backend.md](backend.md) §7); satu butir antrean yang rusak menggagalkan seluruh jawaban (`unexpected_response`) dan nomor dari layanan tidak dibaca; alasan: kontrak antrean sudah ada di layanan dan aplikasi tidak boleh menebak jawaban yang tidak dikenal.
- D-905 — audit kelompok `whatsapp` aksi `send_whatsapp_message_now` ("Kirim sekarang pesan WhatsApp") dan `resend_whatsapp_message` ("Kirim ulang pesan WhatsApp"), properti hanya `session`, `result`, `error_code`, tanpa subjek model; `error_code` Kirim sekarang: kosong bila sukses atau pengirim kaitan kosong, `message_not_waiting` bila `not_waiting`, `message_not_found` bila layanan 404, selain itu kode klien (`connection_failed`, `queue_unavailable`, `invalid_signature`, `unexpected_response`, `not_configured`); audit Kirim ulang ditulis di dalam transaksi yang sama dengan keputusannya (penolakan tersimpan, galat membatalkan semuanya); alasan: OQ-123 (tanpa subjek model agar Admin cabang tidak melihat jejak), privasi nomor dan isi pesan, dan jejak penolakan tetap perlu.
- D-906 — bentuk props halaman `admin/whatsapp-queue` ([backend.md](backend.md) §5): `waiting`, `failed`, `serviceError`, `checkedAt`, jawaban `Cache-Control: no-store`; tanpa nomor lengkap, isi pesan, kode OTP, `request_id` OTP, `error_code` layanan, atau id pengguna; alasan: sama dengan halaman WhatsApp lain (D-890) dan privasi ([04-security-privacy.md](../../04-security-privacy.md) §Privasi (WhatsApp)).
- D-908 — teks petugas dari server (label jenis, toast, keterangan tolak Kirim ulang) ditulis di `lang/id/whatsapp.php` ([backend.md](backend.md) §7); pemberitahuan di layanan yang tidak punya baris kaitan berlabel "Pemberitahuan" tanpa `request_id` dan tanpa aksi; alasan: petugas dan pengguna tidak boleh membaca kode galat mentah, dan baris tanpa kaitan tidak punya aksi yang bisa dipanggil (rutenya 404).
- D-910 — urutan baris menunggu: per nomor pengirim, `main` lebih dulu lalu sesi cabang menurut urutan jawaban daftar sesi, dan di dalam satu pengirim mengikuti urutan giliran jawaban layanan tanpa diurutkan ulang aplikasi; alasan: urutan itu sama dengan urutan kirim yang sebenarnya.
- D-471 — cakupan test WhatsApp ditulis tanpa jumlah tetap; test job kirim OTP lupa sandi di domain ini: jumlah kasus cepat usang.
- D-473 (12.23) — pengatur waktu pairing ulang ditulis sebagai perilaku terbukti; tes balapan verifikasi OTP sudah ada ([01-auth-account/tests.md](../01-auth-account/tests.md)).
- D-915 — Laravel membaca semua sesi tiap menit dengan klien yang ada. Cara ini tidak memerlukan perubahan Node atau laporan PK-44.4. Waktu awal tersimpan di aplikasi karena waktu di memori layanan hilang saat restart.
- D-916 — Kunci sesi unik menjaga satu kejadian terbuka per nomor. Ambang mengikuti arti ketat “lebih dari 3 menit”. Baris dihapus saat selesai karena lonceng sudah menjadi jejaknya.
- D-917 — Terputus dan Perlu scan QR sama-sama menghalangi pengiriman sehingga dihitung sebagai satu gangguan berkelanjutan.
- D-918 — Saat layanan gagal dibaca, status tiap nomor tidak diketahui. Halaman WhatsApp menampilkan galat layanan (D-887). Tidak ada lonceng untuk layanan mati.
- D-919 — Sesi yang hilang ditutup tanpa lonceng pulih karena penghapusan sesi tidak membuktikan sambungan pulih. Cabang kembali memakai nomor utama.
- D-923 — Jadwal pemeriksaan sambungan memakai kunci tanpa tumpang tindih yang kedaluwarsa 5 menit. Mandor menetapkan batas ini atas saran peninjau agar proses yang mati di tengah pemeriksaan tidak menghentikan pemantauan sampai 24 jam tanpa tanda. Lima menit lebih panjang dari batas waktu pembacaan status.

## 8. Hal terbuka

Tautan: [09-open-items.md](../../09-open-items.md) §OQ.

**Urutan usulan pekerjaan kode** (TDD; rincian di 09, nomor `PK-44.N` mengikuti urutan ini dan bagian P bernomor `PK-44.P`; alur pengerjaan dan penggabungan: [AGENTS.md](../../../AGENTS.md) §3):
1. Tes balapan verifikasi OTP (tes Concurrency; dua verifikasi serentak kode benar menghasilkan satu token, dua salah serentak menaikkan `attempt_count` tepat atau mengunci tepat di batas). Sudah diterapkan: `tests/Concurrency/ParallelOtpVerificationTest.php`.
2. Database dan antrean service (skema antrean, idempotensi, percobaan; paket penyambung MySQL). Sudah ada di kode dan dinyalakan proses service (§4.13).
3. Multi-sesi service. Sudah ada di kode service (§4.10).
4. Kontrak endpoint baru dan callback. Sisi service sudah ada di kode (rute antrean, rute sesi, `message.final`); tidak ada rute `retry` dan laporan `session.state` tidak dipakai; penerima laporan di Laravel sudah ada (butir 5).
5. Laravel: catatan pengiriman diperluas dan penerima event. Sudah diterapkan (§4.14): tabel diperluas, penerima `message.final` idempoten, dan pembaca lama dibatasi `kind = otp`.
6. Alur OTP baru (§4.11). Sudah diterapkan: OTP masuk antrean dan hasil kirim tampil di Verifikasi kode.
7. Pemakaian Kontak bantuan dan "Nomor kontak cabang" di pesan (pengaturan dan kolomnya sudah ada).
8. Pengirim per cabang dan penerima pemberitahuan.
P. Pemicu dan pop-up "Kirim WhatsApp" di enam aksi petugas serta kiriman otomatis ([09-notifications/spec.md](../09-notifications/spec.md#44-pemberitahuan-whatsapp-perubahan-pendaftaran-pemicu-dan-pop-up-petugas) butir 3 sampai 8); dikerjakan setelah bagian 8.
9. Teks pesan dan petunjuk kolom Alasan.
10. Tabel WhatsApp dan hak Admin cabang sudah diterapkan pada server dan [layar per nomor](ui.md).
11. Antrean pesan. Server (§4.19) dan halaman `resources/js/pages/admin/whatsapp-queue.tsx` sudah diterapkan.
12. Peringatan sambungan sudah ada di kode dan teruji (§4.15).
13. Masa simpan "Pengiriman WhatsApp". Sudah diterapkan.
14. Dokumen dan perintah setup (`app:whatsapp-setup`, `.env.example` service, compose staging).

**Terbuka teknis** (diputuskan saat tiket, `[VERIFIKASI saat tiket]`):
- ukuran memori banyak sesi: batas bawah sudah diukur (§4.10); ukuran sesi yang sudah dipasangkan, di container staging, masih terbuka.

**Hal terbuka bernomor** (daftar tetap di [09-open-items.md](../../09-open-items.md) §OQ)
1. [OQ-116](../../09-open-items.md#oq-116): `.npmrc` akar di folder `whatsapp-service/`: apakah npm membaca `.npmrc` akar saat `npm --prefix whatsapp-service ci`; belum diuji. Lihat [backend.md](backend.md) §8.

**Verifikasi lain**
- `[VERIFIKASI]` apakah npm membaca `.npmrc` akar saat dijalankan di `whatsapp-service/`: lihat [backend.md](backend.md) §8.
- Hasil uji koneksi nyata (pairing dan kirim pesan dengan ponsel nyata) dicatat di [07-environments.md](../../07-environments.md) §Lokal dan [08-roadmap-status.md](../../08-roadmap-status.md) §Yang ditunda.
