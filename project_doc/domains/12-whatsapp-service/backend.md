# Domain 12 — Service WhatsApp: backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa kontrak HTTP service WhatsApp, apa yang dilakukan sisi Laravel (klien, penerima laporan, command), dan di mana kodenya. |
| Sumber kebenaran | `whatsapp-service/src/server.ts`, `whatsapp-service/src/http-routes.ts`, `whatsapp-service/src/queue-routes.ts`, `whatsapp-service/src/session-routes.ts`, `whatsapp-service/src/whatsapp-connection.ts`, `whatsapp-service/src/signature.ts`, `whatsapp-service/src/message-policy.ts`, `whatsapp-service/src/message-store.ts`, `whatsapp-service/src/message-dispatcher.ts`, `whatsapp-service/src/final-reporter.ts`, `whatsapp-service/src/signed-post.ts`, `whatsapp-service/src/message-check.ts`, `whatsapp-service/src/callback-config.ts`, `app/Integrations/`, `app/Http/Controllers/Admin/WhatsappQueueController.php`, `app/Actions/Admin/{ListWhatsappQueue,ListFailedWhatsappMessages,SendWhatsappMessageNow,ResendAppointmentWhatsapp,AuditWhatsappMessage}.php`, `app/Http/Resources/WhatsappFailedMessageResource.php`, `app/Http/Middleware/VerifyWhatsappServiceSignature.php`, `app/Http/Controllers/Internal/WhatsappEventController.php`, `app/Http/Requests/Internal/{WhatsappEventRequest,StoreWhatsappEventRequest,StoreWhatsappCheckRequest}.php`, `app/Actions/Whatsapp/{RecordWhatsappFinalResult,CheckWhatsappMessage}.php`, `app/Support/{AppointmentWhatsappValidity,PatientUninformedRule}.php`, `app/Enums/{WhatsappNotSentReason,WhatsappResendRejection}.php`, `app/Support/WhatsappSignature.php`, `routes/internal.php`, `docker/staging/nginx.conf`, `app/Console/Commands/WhatsappSetupCommand.php`, `docker/mysql/whatsapp-database.sh`, `routes/admin.php`, `config/services.php`, `app/Actions/Whatsapp/CheckWhatsappConnections.php`, `app/Console/Commands/CheckWhatsappConnectionsCommand.php`, `routes/console.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [data.md](data.md), [tests.md](tests.md), [01-auth-account/backend.md](../01-auth-account/backend.md), [11-admin-settings/backend.md](../11-admin-settings/backend.md), [09-notifications/backend.md](../09-notifications/backend.md), [02-architecture.md](../../02-architecture.md), [04-security-privacy.md](../../04-security-privacy.md), [07-environments.md](../../07-environments.md) |

Berkas ini berisi **dua kontrak** yang dipisahkan jelas: **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Rancangan adalah aturan yang disetujui user; nama final endpoint, kolom, paket, dan variabel ditandai `[VERIFIKASI saat tiket]`. Kodenya pekerjaan terpisah (urutan di [spec.md](spec.md) §8). Tidak ada rute layanan yang masih rancangan: "Kirim ulang" tidak memakai rute `retry`.

## 1. Route

### Daftar lengkap endpoint service

Semua rute service, termasuk `GET`, memakai tanda tangan HMAC yang mengikat metode, jalur, dan isi permintaan (§4 dan "Keamanan umum" di bawah). Jumlah rute akan bertambah; jangan menulis angka tetap.

| Endpoint | Status | Kegunaan |
|---|---|---|
| `POST /internal/messages` | ada di kode; dipanggil aplikasi untuk OTP lupa sandi | enqueue pesan (OTP atau pemberitahuan) |
| `GET /internal/messages/{request_id}` | ada di kode; dipanggil aplikasi untuk hasil kirim OTP lupa sandi | status satu pesan |
| `GET /internal/queue?sender=…` | ada di kode; dipanggil aplikasi untuk daftar menunggu Antrean pesan | daftar pesan menunggu |
| `POST /internal/messages/{request_id}/send-now` | ada di kode; dipanggil aplikasi untuk "Kirim sekarang" | majukan ke depan antrean nomor itu |
| `GET /internal/sessions` | ada di kode; dipanggil aplikasi untuk status semua sesi (tabel nomor dan halaman status) | status semua sesi |
| `GET /internal/sessions/{key}/pairing-qr` | ada di kode; dipanggil aplikasi untuk `main` dan `branch:<id>` | QR satu sesi |
| `POST /internal/sessions/{key}/reset` | ada di kode; dipanggil aplikasi untuk `main` dan `branch:<id>` (juga membuat sesi cabang baru) | reset satu sesi |
| `DELETE /internal/sessions/{key}` | ada di kode; dipanggil aplikasi untuk `main` dan `branch:<id>` | hapus satu sesi |
| `POST /internal/whatsapp/events` (pada Laravel) | ada di kode untuk `message.final` (service mengirim, aplikasi menerima); `session.state` tidak dipakai | laporan service ke Laravel |

Aplikasi mengirim OTP dan pemberitahuan lewat `POST /internal/messages`, membaca daftar menunggu dan memajukan pesan lewat `GET /internal/queue` dan `send-now`, dan mengelola nomor utama dan nomor cabang lewat rute sesi `main` dan `branch:<id>`. Laporan `session.state` tidak dipakai: Laravel membaca `GET /internal/sessions` tiap menit untuk peringatan sambungan.

**Dokumentasi integrasi.** Tabel di §1 dan kode galat di §7 adalah spesifikasi API internal dengan keadaan galat yang dibutuhkan artefak pengembangan produk. README setup lokal, panduan pengguna, dan prosedur pairing ulang WhatsApp: lokasi berkasnya diputuskan saat pekerjaan dimulai ([08-roadmap-status.md](../../08-roadmap-status.md) §Yang ditunda; variabel dan panduan lokal: [07-environments.md](../../07-environments.md) §Lokal, §.env).

### A. Keadaan sekarang — kontrak service

Aturan isi respons:
- `account` bernilai non-null hanya saat `connected` dan WhatsApp memberi data akun; selain itu `null` (terputus, perlu pairing, reset). `phone` = `62…` tanpa `+`, sufiks perangkat, atau domain; `null` bila hanya ada LID (nomor tidak pernah ditebak dari LID). `name` = `notify`, lalu `verifiedName`, lalu `name` (di-trim; kosong menjadi `null`) (`whatsapp-connection.ts:105-136`).
- Laravel meminta QR hanya di halaman QR sesi yang berstatus `needs_pairing`, melalui `GET /internal/sessions/{key}/pairing-qr`. Hak dan audit mengikuti §4.
- Semua jawaban `Content-Type: application/json; charset=utf-8` dan `Cache-Control: no-store` (`server.ts:88-103`).

**Rute antrean dan sesi** (`queue-routes.ts`, `session-routes.ts`; pencocokan jalur di `http-routes.ts`). Klien Laravel memanggil `POST /internal/messages`, `GET /internal/messages/{request_id}`, `GET /internal/sessions`, `GET /internal/sessions/main/pairing-qr`, dan `POST /internal/sessions/main/reset` (§3 A), ditambah `GET /internal/queue?sender=…` dan `POST /internal/messages/{request_id}/send-now` untuk Antrean pesan.

| Endpoint | Request | Sukses | Galat |
|---|---|---|---|
| `POST /internal/messages` | JSON `{ request_id (uuid), sender ("main" \| "branch:<id>"), kind ("otp" \| "notification"), phone (62…), message }` | `202 { request_id, state: "queued", scheduled_at }` | 400 `invalid_json`; 422 `invalid_request_id`, `invalid_sender`, `invalid_kind`, `invalid_phone`, `invalid_message`, `session_not_found`; 503 `queue_unavailable` |
| `GET /internal/messages/{request_id}` | tanpa body | `200 { request_id, state, attempt, error_code }`; `state`: `queued`, `attempted`, `accepted_by_client`, `failed`, `connection_disconnected` | 404 `message_not_found`; 503 `queue_unavailable` |
| `GET /internal/queue?sender=…` | tanpa body | `200 { messages: [{ request_id, kind, sender, phone, state, attempt, scheduled_at }] }` | 422 `invalid_sender`; 503 `queue_unavailable` |
| `POST /internal/messages/{request_id}/send-now` | tanpa body | `200 { request_id, state: "queued", scheduled_at }` | 404 `message_not_found`; 409 `message_not_waiting`; 503 `queue_unavailable` |
| `GET /internal/sessions` | tanpa body | `200 { sessions: [{ key, connection, account: { phone, name } \| null, last_connected_at }] }`, `main` lebih dulu | |
| `GET /internal/sessions/{key}/pairing-qr` | tanpa body | `200 { qr: data URL PNG \| null }` (PNG, `margin` 2, `width` 320, `renderQrDataUrl` di `server.ts`) | 404 `session_not_found`; 500 `qr_render_failed` |
| `POST /internal/sessions/{key}/reset` | tanpa body | `200 { key, connection, device_unlinked }`; sesi cabang yang belum ada dibuat | 404 `session_not_found` (kunci tidak sah); 500 `reset_failed` |
| `DELETE /internal/sessions/{key}` | tanpa body | `200 { key, device_unlinked }` | 404 `session_not_found`; 500 `delete_failed` |

Aturan:
- Semua waktu ISO UTC. Galat berbentuk `{ error_code }` tanpa `state` dan tanpa memantulkan nilai masukan, juga untuk 413 dan 500 umum.
- Urutan pesan ditentukan dari `kind`; tidak ada `priority` di permintaan.
- `POST /internal/messages`: isian diperiksa dulu, lalu `request_id` lama, lalu sesi pengirim. `request_id` yang sudah ada dijawab dengan jawaban pertama (jadwal pertama), juga setelah pesannya final, service dimulai ulang, atau sesinya tidak ada lagi. Cabang tanpa sesi: `session_not_found` dan pesan tidak disimpan. `kind: otp` dari nomor cabang: `invalid_sender` ([spec.md](spec.md) §4.10). Jawaban selalu menulis `request_id` dengan huruf kecil.
- `request_id` di jalur yang bukan UUID: 404 `message_not_found`.
- Tiga jalur status dan pairing yang dicopot mendapat 404 `not_found`, sedangkan `/internal/messages/send-otp` cocok dengan pola status pesan sehingga `POST` mendapat 405 dengan `Allow: GET`, `GET` bertanda tangan sah mendapat 404 `message_not_found`, dan `GET` bertanda tangan tanpa metode dan jalur mendapat 401 `invalid_signature`.
- `GET /internal/queue` memuat `queued` dan `attempted` milik satu pengirim menurut giliran kirim, dengan `phone` tersamar dan tanpa isi pesan. `sender` wajib, satu nilai, dan berbentuk kunci sah; cabang tanpa sesi dijawab dengan antreannya apa adanya.
- `send-now` hanya untuk pesan `queued`; pesan `attempted` dan final dijawab `message_not_waiting`. Jadwal baru = yang lebih akhir dari sekarang dan akhir jeda nomor itu; `attempt` tidak berubah (urutan: [spec.md](spec.md) §4.13).
- Pengirim antrean dibangunkan setelah pesan baru tersimpan dan setelah `send-now`.
- `connection` pada jawaban reset adalah keadaan sebenarnya dari registry, sama dengan `GET /internal/sessions`: cabang yang baru dibuat `disconnected` sampai QR pertamanya tiba, lalu `needs_pairing`.
- `DELETE` untuk `main` menghapus sesinya lalu langsung menyiapkan QR baru.
- Segmen jalur yang tidak bisa di-decode: 404 `not_found`.
- Log permintaan memuat pola jalur (`/internal/messages/{request_id}`), bukan nilai yang dikirim.

**Laporan service ke aplikasi: `message.final`** (`final-reporter.ts`). Penerimanya di Laravel ada (rute `POST /internal/whatsapp/events`, §1 A "rute Laravel terkait").

`POST <WHATSAPP_CALLBACK_URL>`, `Content-Type: application/json`, ditandatangani dengan HMAC (`X-Timestamp`, `X-Signature`, secret yang sama; rumus di "Keamanan umum" di bawah) atas metode `POST`, jalur dan query alamat laporan persis seperti dikirim (`pathname` + `search` dari `new URL(WHATSAPP_CALLBACK_URL)`; fragmen `#…` tidak dikirim sehingga tidak ikut), dan byte body yang benar-benar dikirim; waktu tanda tangan dibuat baru tiap percobaan. Penerima memeriksa tanda tangan atas metode dan jalur mentah yang ia terima, termasuk query.

```json
{ "event": "message.final", "request_id": "<uuid>", "kind": "otp | notification", "sender": "main | branch:<id>", "phone": "62…", "state": "accepted_by_client | failed | connection_disconnected", "attempts": 1, "error_code": null, "final_at": "<ISO UTC>" }
```

- Satu laporan per pesan final, untuk semua jalan menuju final. `attempts` = jumlah percobaan kirim; `error_code` null bila pesan diterima WhatsApp, juga setelah sempat gagal.
- Jawaban 2xx = laporan diterima dan tidak dikirim lagi. Status lain (termasuk 4xx dan pengalihan, yang tidak diikuti), batas waktu 5 dtk, atau sambungan gagal = diulang setelah 1, 2, 4 dtk dan seterusnya sampai paling lama tiap 300 dtk, tanpa batas jumlah.
- Laporan yang sama bisa datang dua kali (aplikasi menjawab 2xx tetapi jawabannya tidak sampai); penerima wajib idempoten menurut `request_id`; penerima di aplikasi menyimpan satu baris per `request_id` dan nomor percobaan (`attempts`); laporan akhir hanya memperbarui kolom hasil baris yang ditulis job karena jawaban antrean tidak diketahui (`failed` dengan `error_code` `connection_failed` atau `unexpected_response`); baris lain tidak pernah diubah laporan apa pun, termasuk `accepted_by_client` ([data.md](data.md) §2). Untuk `kind = notification` yang gagal final dan `request_id`-nya ada di tabel kaitan pesan, penerima juga membunyikan lonceng gagal kirim satu kali per `request_id` ([09-notifications/backend.md](../09-notifications/backend.md) §6.4), kecuali pesan yang ditutup karena aplikasi menjawab tidak boleh yang kabarnya sudah tidak berlaku ([spec.md](spec.md) §4.20); OTP tidak berubah.
- Body memuat nomor tujuan lengkap; isi pesan tidak pernah ikut. Body dan jawaban aplikasi tidak pernah dicatat di log.

**Pertanyaan service ke aplikasi: `message.check`** (`message-check.ts`, `signed-post.ts`). Dikirim tepat sebelum setiap percobaan kirim pemberitahuan (`kind = notification`); OTP tidak pernah ditanyakan. Aturan: [spec.md](spec.md) §4.20.

`POST <WHATSAPP_CALLBACK_URL>` (alamat yang sama dengan `message.final`, tanpa variabel env baru), `Content-Type: application/json`, tanda tangan HMAC sama persis dengan `message.final` (satu fungsi POST bertanda tangan, `postSignedJson` di `signed-post.ts`, dipakai pengirim laporan dan pemeriksa; waktu tanda tangan dibuat baru tiap pertanyaan). Body, urutan kunci tetap dan tanpa kunci lain:

```json
{ "event": "message.check", "request_id": "<uuid huruf kecil>", "phone": "62…" }
```

Jawaban yang dikenal (hanya ini; contoh persisnya di `whatsapp-service/test/fixtures/message-check-contract.json`, dibaca test layanan dan test aplikasi):

| Jawaban | Arti |
|---|---|
| HTTP 200, `{"send":true}` | boleh dikirim |
| HTTP 200, `{"send":false,"reason":"<kode>"}` dengan `<kode>` salah satu dari `superseded`, `appointment_changed`, `session_passed`, `delay_changed`, `recipient_missing`, `recipient_changed`, `message_unknown` | tidak boleh dikirim, dengan kode itu |
| selain itu | tidak terjawab |

"Selain itu" mencakup status selain 200 (401, 404, 422 dari aplikasi versi lama yang belum mengenal `message.check`, 5xx, dan pengalihan 3xx yang tidak diikuti), isi yang bukan objek JSON, `send` yang tidak ada atau bukan boolean, `send:false` tanpa `reason` atau dengan kode di luar daftar, batas waktu 5 dtk habis, dan sambungan ditolak. Daftar tujuh kode ditulis satu kali di `message-policy.ts` dan dipakai pengurai jawaban, penyimpanan, dan test.

- Body memuat nomor tujuan lengkap seperti `message.final`; isi pesan tidak pernah ikut. Jawaban aplikasi hanya boleh atau tidak dan kode alasan; body dan isi jawaban tidak pernah dicatat di log.
- Penerima di aplikasi menilai pesan itu tanpa menyimpan apa pun dan menjawab sesuai tabel di atas. Pertanyaan yang sama boleh datang berulang untuk `request_id` yang sama.

**Keamanan umum (keadaan sekarang)**
- Header `X-Timestamp` (detik UNIX) dan `X-Signature` berlaku untuk semua permintaan, laporan `message.final`, dan pertanyaan `message.check` tanpa cadangan atau penanda versi.
  - `X-Signature` = hex HMAC-SHA256(`WHATSAPP_SERVICE_SECRET`, `timestamp + "." + METODE + "." + jalur + "." + rawBody`). METODE huruf besar; jalur = jalur mentah persis seperti dikirim termasuk query (mis. `/internal/sessions/branch%3A3/reset` tetap ter-encode), tanpa decode atau perapian. Tanda tangan tanpa metode dan jalur ditolak.
  - Body kosong (`GET`, reset, hapus, `send-now`) ditandatangani sebagai string kosong sehingga masukan HMAC berakhir dengan titik.
  - Vektor contoh (secret contoh, bukan secret lingkungan mana pun): secret `contoh-kunci-bersama`, timestamp `1800000000`, `GET /internal/queue?sender=branch:3`, body kosong; string yang ditandatangani `1800000000.GET./internal/queue?sender=branch:3.`; hasil `5653c0e067aa880e97b02ec7fa56edcabfa00126e6e42c8b2bd5acbe8e9c125e` (`printf '%s' '1800000000.GET./internal/queue?sender=branch:3.' | openssl dgst -sha256 -hmac 'contoh-kunci-bersama'`; diuji di `whatsapp-service/test/signature.test.ts`).
- Penolakan: selisih waktu lebih dari 300 detik, signature salah atau berformat salah, atau header tidak ada: satu kode `invalid_signature`.
- Alamat listen bawaan `127.0.0.1`, port `3001`; diatur `HOST` dan `PORT`. Staging: `HOST` 0.0.0.0 di jaringan container, port tidak dipublikasikan ke laptop (`docker-compose.staging.yml:96-124`).
- Log service tidak pernah memuat `message`, QR, secret, atau nomor lengkap.

### A. Keadaan sekarang — rute Laravel terkait

| Nama | Metode, URL | Gerbang | Pemilik isi |
|---|---|---|---|
| `admin.whatsapp.show` | `GET /admin/whatsapp` | FormRequest `ShowWhatsappConnectionRequest` → ability `view-whatsapp` (`routes/admin.php:70`) | [11-admin-settings](../11-admin-settings/backend.md) |
| `admin.whatsapp.main.qr` | `GET /admin/whatsapp/main/qr` | FormRequest `ManageWhatsappSessionRequest` → ability `manage-whatsapp-main` (`:65`) | halaman `admin/whatsapp` dengan prop `pairing` (§5 A) |
| `admin.whatsapp.main.reset` | `POST /admin/whatsapp/main/reset` | idem (`:66`) | sambung ulang nomor utama; redirect ke `admin.whatsapp.main.qr` (sukses) atau `admin.whatsapp.show` (gagal) |
| `admin.whatsapp.main.destroy` | `DELETE /admin/whatsapp/main` | idem (`:67`) | hapus sesi nomor utama; redirect ke `admin.whatsapp.main.qr` (sukses) atau `admin.whatsapp.show` (gagal) |
| `admin.whatsapp.branches.qr` | `GET /admin/whatsapp/branches/{branch}/qr` | FormRequest `ManageWhatsappSessionRequest` → ability `manage-whatsapp-branch` dengan `{branch}` (`:68`) | halaman `admin/whatsapp` dengan prop `pairing` |
| `admin.whatsapp.branches.connect` | `POST /admin/whatsapp/branches/{branch}/connect` | idem (`:69`) | "Hubungkan" cabang yang belum punya sesi; redirect ke `admin.whatsapp.branches.qr` (sukses) atau `admin.whatsapp.show` |
| `admin.whatsapp.branches.reset` | `POST /admin/whatsapp/branches/{branch}/reset` | idem (`:70`) | sambung ulang nomor cabang; redirect seperti reset nomor utama |
| `admin.whatsapp.branches.destroy` | `DELETE /admin/whatsapp/branches/{branch}` | idem (`:71`) | hapus sesi cabang; redirect ke `admin.whatsapp.show` |
| `password.request`, `password.otp.request`, `password.otp.verify` | `GET/POST /forgot-password`, `GET /verify-otp` (`routes/web.php:25-30`) | `guest`; POST permintaan `throttle:otp-request` | [01-auth-account](../01-auth-account/backend.md) |
| `admin.whatsapp.queue` | `GET /admin/whatsapp/queue` | FormRequest `ShowWhatsappQueueRequest` → ability `view-whatsapp` (`routes/admin.php:78`) | halaman `admin/whatsapp-queue`; parameter `page` dan `per_page` untuk daftar gagal (pilihan `ListPagination::PER_PAGE_OPTIONS`, bawaan 10; §5 A) |
| `admin.whatsapp.queue.send-now` | `POST /admin/whatsapp/queue/{message}/send-now` | FormRequest `ManageWhatsappMessageRequest` → ability `manage-whatsapp-branch` atas cabang sesi potret pesan (`:74`) | "Kirim sekarang"; redirect ke `admin.whatsapp.queue` dengan toast |
| `admin.whatsapp.queue.resend` | `POST /admin/whatsapp/queue/{message}/resend` | idem (`:75`) | "Kirim ulang"; redirect ke `admin.whatsapp.queue` dengan toast |
| `internal.whatsapp.events` | `POST /internal/whatsapp/events` (`routes/internal.php`) | middleware `VerifyWhatsappServiceSignature` (tanda tangan HMAC); tanpa login | `WhatsappEventController@store` |

**Penerima peristiwa dari service** (keadaan sekarang): satu rute untuk laporan `message.final` dan pertanyaan `message.check`. Rute berada di `routes/internal.php`, didaftarkan `bootstrap/app.php` di luar grup `web`: tanpa sesi, cookie, dan CSRF; satu-satunya gerbangnya tanda tangan HMAC. Alur dalam urutan ini:
1. `VerifyWhatsappServiceSignature` memeriksa `X-Timestamp` dan `X-Signature` dengan kunci `WHATSAPP_SERVICE_SECRET` (`config('services.whatsapp.secret')`) sebelum isi dibaca: selisih waktu paling banyak 300 detik, tanda tangan = heksadesimal HMAC-SHA256(kunci, `timestamp + "." + METODE + "." + jalur + "." + rawBody`), dibandingkan dengan `hash_equals`. METODE dari metode permintaan sebenarnya; jalur = `REQUEST_URI` mentah termasuk query, bukan jalur yang sudah dirapikan (`path()`, `getPathInfo()`, `fullUrl()`). Perhitungannya satu tempat, `App\Support\WhatsappSignature::compute`, diuji terhadap vektor contoh di bagian "Keamanan umum" di atas. Tanda tangan tanpa metode dan jalur, metode lain, jalur lain, query lain, kunci kosong, dan semua penyebab lain: satu jawaban `401 {"error_code":"invalid_signature"}`, tanpa menyimpan apa pun.
2. `WhatsappEventController@store` memilih bentuk dari `event`: `message.check` diperiksa `StoreWhatsappCheckRequest`, selain itu `StoreWhatsappEventRequest` (hanya menerima `message.final`; peristiwa lain ditolak). Keduanya mewarisi `WhatsappEventRequest` yang menjadi satu-satunya tempat jawaban tolak: `422 {"error_code":"invalid_event"}`, tetap, tanpa memantulkan nilai kiriman. Penerima tidak mengirim `Accept: application/json`, sehingga jawabannya dibuat langsung oleh request itu. Isi `message.final` dan `message.check` tidak pernah sampai ke penanganan satu sama lain.
3. `message.final`: `RecordWhatsappFinalResult` menyamarkan nomor dan menyimpan satu baris (data.md §1); laporan akhir menjadi sumber kebenaran hanya untuk baris (`request_id`, percobaan) yang ditulis job karena jawaban antrean tidak diketahui (`failed` dengan `error_code` `connection_failed` atau `unexpected_response`) dan memperbarui kolom hasilnya; baris lain tidak pernah diubah laporan apa pun; satu pernyataan database (data.md §2). `message.check`: `CheckWhatsappMessage` menilai pesan dan tidak menyimpan apa pun (lihat "Penjawab `message.check`" di bawah).
4. Jawaban `message.final`: `204` tanpa isi dengan `Cache-Control: no-store`, sama untuk laporan pertama dan ulangan, sehingga layanan berhenti mengulang. Galat penyimpanan: 500 (layanan mengulang sesuai jadwal di atas). `GET` ke alamat yang sama: 405.

**Penjawab `message.check`** (`app/Actions/Whatsapp/CheckWhatsappMessage.php`). Jawaban `200` JSON persis `{"send":true}` atau `{"send":false,"reason":"<kode>"}` dengan `Cache-Control: no-store`, sama dengan berkas kontrak (§1 "Pertanyaan service ke aplikasi"). Tanpa nama, nomor, atau isi pesan di jawaban dan log. Hanya membaca: tanpa `lockForUpdate`, transaksi, audit, atau tulisan apa pun (termasuk `failure_notified_at`), sehingga tidak pernah membuat Kirim ulang menunggu. `request_id` tanpa baris kaitan dijawab `message_unknown` dan dicatat satu peringatan log `whatsapp.message_check_unknown` berisi `request_id` saja. Selain itu memanggil `AppointmentWhatsappValidity::reason` dengan sekarang (UTC), `outcomeFollowsSchedule: false`, dan nomor dari pertanyaan sebagai `queuedPhone` ([spec.md](spec.md) §4.20). Jumlah query tetap per jenis pesan: baris kaitan dengan `appointment.session` dan `appointment.patient.accountUser`, satu query pesan pengganti, dan untuk Jadwal mundur ditambah pembacaan riwayat dan keadaan sesinya.

**Pengikatan `{message}` (Antrean pesan).** `{message}` adalah model `AppointmentWhatsappMessage` yang diikat lewat kolom `request_id` (`{message:request_id}`). `request_id` yang tidak ada di tabel kaitan pesan, bukan UUID, atau milik OTP (OTP tidak punya baris kaitan) menjawab 404 sebelum Policy dan tanpa memanggil layanan. Dua rute pesan berparameter ini masuk matriks IDOR (`tests/Feature/Access/IdorTest.php`, dataset `route pesan WhatsApp berparameter`).

Jangkauan jaringan: alamat ini tidak boleh terjangkau dari internet. Di staging (`docker/staging/nginx.conf`) port web (80) menjawab 404 untuk jalur `/internal/` dan `/index.php/…`; laporan masuk lewat server kedua di port 8081 yang hanya melayani `= /internal/whatsapp/events` dan tidak dipublikasikan ke laptop, dan alamatnya `WHATSAPP_CALLBACK_URL=http://web:8081/internal/whatsapp/events`. Lingkungan lain mengatur alamat laporannya sendiri dengan syarat yang sama ([07-environments.md](../../07-environments.md) §Produksi).

### B. Rancangan disetujui — kontrak endpoint

Aturan tanda tangan, batas body, dan `no-store` sama dengan §1 A.

**Laravel ke service**

Tidak ada rute baru. "Kirim ulang" tidak memakai rute layanan: aplikasi menyusun ulang teks lewat `AppointmentWhatsappMessage::compose` dari data pendaftaran dan mengirimnya sebagai pesan baru (`request_id` baru, baris kaitan baru) lewat `POST /internal/messages` (job `SendAppointmentWhatsapp`). Isi pesan lama di layanan tetap dikosongkan saat final ([data.md](data.md) §2 A); syarat dan contoh: [spec.md](spec.md) §4.19.

**Service ke Laravel** (`POST /internal/whatsapp/events`; HMAC sama; hanya terjangkau jaringan internal):
- `session.state` tidak dipakai. Laravel membaca status sesi setiap menit (§6.A).

`accepted_by_client` bukan bukti pesan dibaca.

## 2. FormRequest

**A. Keadaan sekarang:** empat FormRequest Laravel milik domain ini: `StoreWhatsappEventRequest` untuk laporan `message.final` (tabel di bawah) dan `StoreWhatsappCheckRequest` untuk pertanyaan `message.check` (§1), keduanya turunan `WhatsappEventRequest`, serta `ShowWhatsappQueueRequest` dan `ManageWhatsappMessageRequest` untuk Antrean pesan (tabel setelahnya). Untuk rute service, validasi body dilakukan service secara manual (`queue-routes.ts:48-95`):

| Field | Aturan | Gagal |
|---|---|---|
| body | JSON objek (bukan larik) | 400 `invalid_json` |
| `request_id` | string UUID (hex 8-4-4-4-12, versi apa pun) | 422 `invalid_request_id` (tanpa memantulkan nilai) |
| `phone` | `^62\d{8,13}$` (pola yang sama dengan `PhoneNumber::NORMALIZED_PATTERN`, `app/Support/PhoneNumber.php:9`, di sana ditambah flag `D`) | 422 `invalid_phone` |
| `message` | string, tidak kosong setelah trim | 422 `invalid_message` |
| ukuran | maksimum 16 KiB | 413 `payload_too_large` |

Batas waktu request masuk: `requestTimeout` dan `headersTimeout` masing-masing 10 dtk (`server.ts:31,250-258`).

**FormRequest Antrean pesan** (`app/Http/Requests/Admin/`):

| Kelas | Gerbang | Aturan isian |
|---|---|---|
| `ShowWhatsappQueueRequest` | `Gate::authorize('view-whatsapp')` | `page` boleh kosong, bilangan bulat minimal 1; `per_page` mengikuti `ListPagination::rules()` (§5); tanpa `q` |
| `ManageWhatsappMessageRequest` | `Gate::authorize('manage-whatsapp-branch', $message->session->branch)` dengan `$message` dari pengikatan rute | tanpa isian |

Admin tanpa cabang ditolak `Gate::before` (403) seperti rute WhatsApp lain; kelas ini tidak menambah aturan.

Validasi form Lupa sandi (nomor HP) dimiliki [01-auth-account](../01-auth-account/backend.md) §2.

**`StoreWhatsappEventRequest`** (`app/Http/Requests/Internal/StoreWhatsappEventRequest.php`; `message.final`). Semua kolom wajib ada; kolom di luar daftar dan isi pesan diabaikan dan tidak disimpan. Gagal salah satu: 422 `{"error_code":"invalid_event"}` tanpa memantulkan nilai.

**`StoreWhatsappCheckRequest`** (`app/Http/Requests/Internal/StoreWhatsappCheckRequest.php`; `message.check`). `event` harus `message.check`, `request_id` UUID, `phone` berpola `^62\d{8,13}$` (pola yang sama dengan `message.final`); kolom lain diabaikan. Gagal salah satu: 422 `{"error_code":"invalid_event"}` tanpa memantulkan nilai.

| Field | Aturan |
|---|---|
| `event` | persis `message.final` |
| `request_id` | string UUID |
| `kind` | `otp` atau `notification` (`WhatsappMessageKind`) |
| `sender` | `main` atau `branch:<id>` (`<id>` bilangan bulat positif tanpa nol di depan, sama dengan kunci sesi); hanya bentuknya yang diperiksa, tanpa mencocokkan daftar cabang aplikasi, supaya laporan cabang yang sudah dinonaktifkan tetap diterima dan tidak diulang selamanya |
| `phone` | `^62\d{8,13}$` (pola yang sama dengan `PhoneNumber::NORMALIZED_PATTERN`) |
| `state` | `accepted_by_client`, `failed`, atau `connection_disconnected` |
| `attempts` | bilangan bulat 0 sampai 255 (batas kolom `attempt_number`); 0 = pesan ditutup sebelum sempat dikirim |
| `error_code` | wajib ada; `null` atau `^[a-z_]{1,50}$` |
| `final_at` | waktu UTC berbentuk `toISOString` service, mis. `2026-12-18T09:01:00.000Z` (`Y-m-d\TH:i:s.v\Z`) |

Validasi `POST /internal/messages` (`queue-routes.ts`, `parseMessage`) berurutan: body, `request_id`, `sender` (`main` atau `branch:<id>`, 422 `invalid_sender`), `kind` (`otp` atau `notification`, 422 `invalid_kind`), OTP hanya dari `main` (422 `invalid_sender`), `phone`, `message`. Aturan `request_id`, `phone`, `message`, dan ukuran sama dengan tabel di atas.

## 3. Action

### A. Keadaan sekarang — sisi Laravel

**`App\Integrations\WhatsappServiceClient`** (`app/Integrations/WhatsappServiceClient.php`; kelas `final`, config dibaca saat dipanggil, tanpa binding container)

| Metode | Panggilan | Hasil |
|---|---|---|
| `health()` | `status()->state` (`:51-54`) | `WhatsappConnectionState` |
| `status()` | sesi `main` dari `sessions()` (`:67-70`); tanpa `main` = `unexpected_response` | `WhatsappServiceStatus` {`state`, `?account`, `?lastConnectedAt`} |
| `branchSession(int $branchId)` | tanpa panggilan (`:57-60`) | kunci sesi cabang `branch:<id>` |
| `sessions()` | `GET /internal/sessions` (`:81-102`) | `array<string, WhatsappServiceStatus>` berkunci `key`, urutan jawaban layanan; kunci ganda memakai entri pertama |
| `enqueueMessage(string $requestId, string $sender, WhatsappMessageKind $kind, string $phone, string $message)` | `POST /internal/messages` (`:109-126`) | `void`; 202 dengan `request_id` sama = diterima antrean |
| `messageStatus(string $requestId)` | `GET /internal/messages/{request_id}` (`:135-161`) | `WhatsappMessageStatus` {`state`, `attempt`, `?errorCode`}, atau `null` untuk 404 `message_not_found` |
| `queue(string $sender)` | `GET /internal/queue?sender=<kunci ter-encode>` (`:106-139`) | `list<WhatsappQueuedMessage>` |
| `sendNow(string $requestId)` | `POST /internal/messages/{request_id}/send-now` (`:141-156`) | `void`; 200 dengan `request_id` sama (tanpa membedakan huruf) dan `state` `queued` = pesan dimajukan |
| `pairingQr(string $key = 'main')` | `GET /internal/sessions/{key}/pairing-qr` (`:198-217`) | data URL PNG atau `null` |
| `resetPairing(string $key = 'main')` | `POST /internal/sessions/{key}/reset` (`:229-252`); untuk cabang tanpa sesi, layanan membuatnya | `bool` `device_unlinked` |
| `deleteSession(string $key)` | `DELETE /internal/sessions/{key}` (`:262-279`) | `bool` `device_unlinked` |

Kunci nomor utama: konstanta `WhatsappServiceClient::MAIN_SESSION` = `main` (`:25`, [spec.md](spec.md) §4.10).

Aturan klien:
- Rute antrean dan sesi: `X-Signature` = `WhatsappSignature::compute(secret, timestamp, METODE, jalur, body)` atas jalur persis yang dikirim dan body persis yang dikirim; `GET`, reset, dan hapus memakai body kosong (`signedSend`, `:303-316`). Jalur sesi memakai kunci ter-encode (`rawurlencode`, mis. `/internal/sessions/branch%3A3/reset`) dan tanda tangannya dihitung atas jalur ter-encode itu (`sessionPath`, `:282-289`). Jalur yang ditandatangani adalah jalur rute layanan, sehingga `WHATSAPP_SERVICE_URL` tidak boleh memuat awalan jalur; URL berawalan jalur ditolak layanan dengan 401 `invalid_signature`.
- Body `POST` dikirim persis string `json_encode($payload, JSON_THROW_ON_ERROR)` (ASCII murni karena karakter non-ASCII di-escape `json_encode`) yang ditandatangani (`Http::withBody`). Body `enqueueMessage` tepat berisi `request_id`, `sender`, `kind`, `phone`, `message`, berurutan.
- `request_id` pada jawaban dibandingkan tanpa membedakan huruf besar dan kecil, karena layanan menyimpannya huruf kecil (`:345-348`).
- Secret atau URL kosong: `WhatsappServiceUnavailable::notConfigured()` sebelum request keluar (`:375-395`).
- `account` dibaca longgar: `account` tidak ada atau berbentuk tak valid dibaca sebagai tanpa akun, bukan galat; `phone` harus `null` atau `^62\d{8,13}$`, `name` `null` atau string (`:176-190`). Hanya `key` dan `connection` yang menentukan keabsahan jawaban `sessions()`; `last_connected_at` dibaca ke `WhatsappServiceStatus::$lastConnectedAt` (`CarbonImmutable` UTC) bila berupa waktu ISO 8601 sah, selain itu `null` tanpa galat (`:163-174`).
- Kunci sesi pada `pairingQr`, `resetPairing`, dan `deleteSession` diperiksa dengan pola yang sama dengan layanan, `^(main|branch:[1-9]\d{0,19})$`, sebelum permintaan keluar; kunci lain melempar `InvalidArgumentException` tanpa request (`:282-289`). Jawaban reset dan hapus harus berkunci sama dengan yang diminta (kunci lain = `unexpected_response`). 404 `session_not_found` untuk sesi cabang pada reset dan hapus menjadi `WhatsappServiceUnavailable` `session_not_found`; untuk sesi `main`, yang selalu ada, 404 itu tetap `unexpected_response` (`:292-297`). 500 `delete_failed` menjadi `delete_failed`.
- `queue($sender)`: kunci diperiksa dengan pola yang sama dengan layanan sebelum permintaan keluar (kunci lain = `InvalidArgumentException` tanpa request); jalur `/internal/queue?sender=` + `rawurlencode($sender)` ditandatangani termasuk query (mis. `?sender=branch%3A3`), body kosong, batas waktu status. Tiap butir jawaban wajib: `request_id` UUID, `kind` dikenal, `sender` sama dengan yang diminta, `state` `queued` atau `attempted`, `attempt` bilangan bulat tidak negatif, `scheduled_at` waktu ISO sah; satu butir yang melanggar membuat seluruh jawaban `unexpected_response` (tidak ada butir yang dibuang diam-diam). `phone` dari layanan tidak dibaca dan tidak disimpan di hasil.
- `sendNow($requestId)`: body kosong ditandatangani (masukan HMAC berakhir dengan titik), batas waktu status. 404 `message_not_found` dan 409 `message_not_waiting` menjadi `WhatsappServiceUnavailable` berkode; 503 `queue_unavailable` dan 401 seperti metode antrean lain; bentuk atau status lain `unexpected_response`.
- Klien tidak menulis log atau mengulang permintaan. Service mengatur coba ulang pengiriman (§6).
- Batas waktu di `config/services.php:33-40` adalah 2 detik untuk sambungan, 5 detik untuk antrean, status dan QR, serta 10 detik untuk reset dan hapus sesi (QR memakai batas status). Nilai ini tetap di konfigurasi.

**Hasil dan exception** (`app/Integrations/`): `WhatsappServiceStatus` (`state`, `account`, `lastConnectedAt`), `WhatsappAccount` (`phone`, `name`), `WhatsappMessageStatus` (`state`, `attempt`, `errorCode`), `WhatsappQueuedMessage` (`requestId`, `kind`, `sender`, `state`, `attempt`, `scheduledAt`; tanpa nomor), `WhatsappServiceUnavailable` (`final`, turunan `RuntimeException`, konstruktor privat dengan named constructor, properti `public readonly string $errorCode`; kode dan pesan di §7). Aksi `ResetWhatsappPairing` (`ResetWhatsappPairing.php:25-38`, kunci sesi bawaan `main`), `ConnectWhatsappBranch` (`:26-45`), dan `DeleteWhatsappSession` (`:25-38`) di `app/Actions/Admin/` memanggil klien dan mengaudit lewat `AuditWhatsappSession` (`:13-21`); dimiliki [11-admin-settings](../11-admin-settings/backend.md) §3.

**Pemakai klien di domain lain:** `app/Actions/Otp/RequestPasswordResetOtp.php` (cek awal `health()`, `enqueueMessage` OTP nomor terdaftar, dan `messageStatus` sebagai cek kesiapan antrean untuk nomor tak terdaftar) dan `app/Actions/Otp/CheckPasswordResetOtpDelivery.php` (`messageStatus` menentukan hasil kirim di Verifikasi kode, `health()` hanya menyamakan panggilan; sesi hasil beku ditulis `app/Support/PasswordResetOtpDeliverySession.php`), keduanya dimiliki [01-auth-account](../01-auth-account/backend.md) §3; `WhatsappConnectionController` dan `app/Support/WhatsappNumberRows.php` ([11-admin-settings](../11-admin-settings/backend.md)).

**Antrean pesan** (sisi Laravel, `app/Actions/Admin/`; aturan: [spec.md](spec.md) §4.19)

| Kelas | Tugas |
|---|---|
| `Http\Controllers\Admin\WhatsappQueueController` | `show` (halaman), `sendNow`, `resend`; dua aksi POST kembali ke `admin.whatsapp.queue` dengan toast `Inertia::flash('toast', …)` |
| `ListWhatsappQueue::handle(User $user, bool $isSuperadmin, array $sessions): array` | membaca `queue()` per nomor pengirim (Superadmin semua sesi; Admin cabang `main` dan sesi cabangnya), memetakan nama, nomor tersamar, dan cabang dari tabel kaitan dengan satu query tanpa N+1, dan menyaring lingkup; `sessions` tanpa `main` = `unexpected_response` |
| `ListFailedWhatsappMessages::handle(User $user, bool $isSuperadmin, int $perPage = ListPagination::PER_PAGE): LengthAwarePaginator` | daftar gagal final berhalaman menurut jumlah tervalidasi (§5), scope `WhatsappDeliveryAttempt::failedFinalNotifications()` dipakai bersama Kirim ulang; ikut memilih `error_code` catatan terbaru; memeriksa kaitan lebih baru dalam kelompok yang sama dan menghitung riwayat jadwal mundur yang berlaku sekali per halaman lewat `SessionDelayNotice::currentHistoryIds` tanpa N+1; menilai tiap baris dengan `AppointmentWhatsappValidity::reason(outcomeFollowsSchedule: true, queuedPhone: null)` pada satu waktu per halaman |
| `SendWhatsappMessageNow::handle(User $actor, AppointmentWhatsappMessage $message): WhatsappSendNowResult` | memanggil `sendNow`; hasil `success`, `not_waiting`, `not_found`, `failed`; selalu mengaudit |
| `ResendAppointmentWhatsapp::handle(User $actor, AppointmentWhatsappMessage $message): ?WhatsappResendRejection` | satu transaksi dengan `lockForUpdate` pada sesi lalu pendaftaran; `null` = berhasil, selain itu kode tolak Kirim ulang (dari `AppointmentWhatsappValidity::reason(outcomeFollowsSchedule: true, queuedPhone: null)` yang dipetakan `WhatsappResendRejection::fromReason`; aturan satu-satunya di [spec.md](spec.md) §4.20); membuat satu baris kaitan baru dan mendaftarkan job `SendAppointmentWhatsapp` lewat `DB::afterCommit`; audit di dalam transaksi |
| `AuditWhatsappMessage::handle(User $actor, string $action, ?string $session, string $result, ?string $errorCode): void` | `activity('whatsapp')` dengan properti `session`, `result`, `error_code`; tanpa subjek model |

**Penerima laporan** (sisi Laravel, `app/`)

| Kelas | Tugas |
|---|---|
| `Http\Middleware\VerifyWhatsappServiceSignature` | memeriksa tanda tangan laporan (§1 A "Penerima laporan `message.final`") |
| `Support\WhatsappSignature::compute(secret, timestamp, method, path, body): string` | satu-satunya perhitungan HMAC bentuk dengan metode dan jalur di Laravel |
| `Http\Controllers\Internal\WhatsappEventController@store` | memilih bentuk dari `event`: `message.final` memanggil `RecordWhatsappFinalResult` lalu menjawab 204 `no-store`; `message.check` memanggil `CheckWhatsappMessage` lalu menjawab 200 JSON `no-store` |
| `Actions\Whatsapp\RecordWhatsappFinalResult::handle(array $report): void` | menyamarkan nomor dengan `PhoneNumber::mask` dan menyimpan satu baris `whatsapp_delivery_attempts` dengan satu upsert yang tidak mengubah baris yang sudah ada; `created_at` = `final_at`; `otp_challenge_id` kosong ([data.md](data.md) §1 dan §3); untuk pemberitahuan gagal final yang punya baris kaitan membunyikan lonceng lewat `NotifyAppointmentWhatsappFailed` bila `error_code` bukan kode alasan tidak boleh, atau kode nomor (`recipient_missing`, `recipient_changed`), atau `PatientUninformedRule::applies` benar ([spec.md](spec.md) §4.20) |
| `Actions\Whatsapp\CheckWhatsappMessage::handle(string $requestId, string $phone): ?WhatsappNotSentReason` | menjawab `message.check`; `null` = boleh; hanya membaca (§1 "Penjawab `message.check`") |
| `Support\AppointmentWhatsappValidity::reason(AppointmentWhatsappMessage $message, bool $superseded, bool $delayCurrent, CarbonImmutable $now, bool $outcomeFollowsSchedule, ?string $queuedPhone): ?WhatsappNotSentReason` | satu-satunya aturan "masih berlaku" ([spec.md](spec.md) §4.20), dipanggil dengan argumen bernama; pembantu publik `isSuperseded`, `isDelayCurrent(message, session, $now)`, `currentPhone`; `isDelayCurrent` menerima jam `$now` yang sama dengan yang diberikan ke `reason()`, jadi satu keputusan memakai satu jam; pemanggil menyiapkan relasi `appointment.session` dan `appointment.patient.accountUser` |
| `Support\PatientUninformedRule::applies(AppointmentWhatsappMessage $link, WhatsappNotSentReason $reason): bool` | aturan lonceng untuk DISETUJUI atau DIPINDAHKAN yang ditutup `appointment_changed`; satu query rekursif untuk rantai pendaftaran pengganti (batas `CHAIN_DEPTH_LIMIT` = 50) dan satu query `exists` untuk pesan pengganti; hanya dipanggil dari `RecordWhatsappFinalResult` |

**Pembersihan** (sisi Laravel, `app/`): `Actions\Whatsapp\CleanWhatsappDeliveryAttempts::handle(): int` menghapus catatan pengiriman yang melewati masa simpan `whatsapp-deliveries`; dipanggil perintah `app:clean-whatsapp-delivery-attempts` (§6.A).

### A. Keadaan sekarang — sisi service

| Modul | Isi |
|---|---|
| `server.ts` | `createRequestHandler(deps)`, `createServer(deps)`, `readConfig(env)`, `renderQrDataUrl`; deps `{ secret, nowMs, log, routes }` (`routes` = rute antrean dan sesi); bootstrap hanya bila `import.meta.main`; Baileys dimuat dengan `import()` dinamis setelah konfigurasi lolos sehingga test server tidak memuat Baileys (`server.ts:33-38,148,250,311-313,430`). |
| `signature.ts` | `verifySignature({ secret, timestamp, signature, rawBody, nowSeconds, request }): boolean`; `rawBody` bertipe `Buffer` (byte mentah persis yang diterima); `request` wajib berisi `{ method, path }` yang dipakai apa adanya. Fungsi ini hanya mengembalikan benar atau salah. `createSignature(secret, timestamp, request, rawBody)`: isi `X-Signature`, metode ditulis huruf besar. Keduanya memakai satu perhitungan. `server.ts` memberi `{ method: req.method, path: req.url }`. |
| `whatsapp-connection.ts` | `startWhatsappConnection(options)`: satu sesi (satu folder, satu socket); `getState()`, `getAccount()`, `getQr()`, `getLastConnectedAt()`, `sendText(phone, message)`, `resetPairing()`, `discardSession({ reopen })`, `stop()`. Reset dan hapus sesi berjalan berurutan (`whatsapp-connection.ts:247-254,547-560`). Aturan koneksi dan pairing: [spec.md](spec.md) §4.5 dan §5. |
| `session-key.ts` | `SessionKey` (`main` atau `branch:<id>`), `MAIN_SESSION`, `parseSessionKey(value)`: pola `^(main\|branch:[1-9]\d{0,19})$`; nilai lain menjadi `null` sebelum menyentuh disk (`session-key.ts:8-13`). |
| `session-storage.ts` | `migrateLegacySession(rootDir, log)` (sesi versi lama ke `main/`), `listStoredSessions(rootDir)` (folder yang namanya kunci sah), `sessionDirectory(rootDir, key)` = `<rootDir>/<kunci>`, `planLegacyMove(names)` (`creds.json` paling akhir). |
| `session-registry.ts` | `createSessionRegistry({ rootDir, log, startConnection })`: `start()`, `get(key)`, `list()`, `reset(key)`, `remove(key)`, `stop()`. Aturan: [spec.md](spec.md) §4.10. `list()` memberi `{ key, state, account, lastConnectedAt }`, `main` lebih dulu lalu cabang urut angka. Hasil `reset` dan `remove`: `{ ok: true, deviceUnlinked }`, `{ ok: false }` (folder sesi gagal dipindah atau dihapus), atau `{ ok: false, notFound: true }` (kunci tidak sah, atau untuk hapus: sesi tidak terdaftar). Setiap log sesi memuat field `session` = kunci. |
| `http-routes.ts` | `Route` `{ method, pattern, handle }`, `findRoute(routes, path)` (segmen `{nama}` dinamis), `errorResponse`, `errorClass`, `databaseErrorFields` (isi log galat database: `error_class` dan `error_code`), `parseJsonObject`, `UUID_FORMAT`, `PHONE_FORMAT`. |
| `queue-routes.ts` | `createQueueRoutes({ store, hasSession, wake, nowMs, log })`: empat rute antrean. |
| `session-routes.ts` | `createSessionRoutes({ registry, renderQr, log })`: empat rute sesi. |
| `final-reporter.ts` | `createFinalReporter({ store, prepare, url, secret, nowMs, log, requestTimeoutMs?, pollIntervalMs? })`: `start()`, `stop()`. Tanda tangan laporan atas `POST` dan `pathname` + `search` dari `url`, dibuat `postSignedJson`. |
| `signed-post.ts` | `postSignedJson({ url, secret, nowMs, rawBody, timeoutMs, signal? })`: satu-satunya tempat permintaan `POST` JSON bertanda tangan dibuat (`X-Timestamp` baru tiap panggilan, `X-Signature` atas `POST` dan `pathname` + `search` dari `url`, pengalihan tidak diikuti); dipakai `final-reporter.ts` dan `message-check.ts`. |
| `message-check.ts` | `createMessageChecker({ url, secret, nowMs, timeoutMs? })`: `check(requestId, phone, signal)` bertanya `message.check` dan mengembalikan `{ result: 'send' }`, `{ result: 'reject', reason }`, atau `{ result: 'unanswered', httpStatus }` / `{ result: 'unanswered', errorClass }`; pengurai jawaban ketat menurut §1. Batas waktu bawaan `CHECK_TIMEOUT_MS`. |
| `callback-config.ts` | `readCallbackConfig(env)`: `WHATSAPP_CALLBACK_URL` wajib `http` atau `https`, tanpa spasi dan tanpa kredensial. |
| `message-policy.ts` | Angka dan aturan antrean: `SEND_GAP_MS`, `OTP_MAX_AGE_MS`, `decideAfterFailure`; pemeriksaan sebelum kirim: `CHECK_TIMEOUT_MS`, `CHECK_ANSWER_VALID_MS` (keduanya 5.000 md), `isCheckAnswerExpired(answeredAtMs, nowMs)` (benar bila umur jawaban lebih dari `CHECK_ANSWER_VALID_MS`, dipakai dua kali oleh pengirim antrean), `CHECK_RETRY_FIRST_MS` (1.000), `CHECK_RETRY_MAX_MS` (30.000), `checkRetryDelayMs(failures)` (`failures` = jumlah jawaban tidak sah berturut-turut, mulai 1: 1, 2, 4, 8, 16, 30, 30, … dtk), dan `UNSENDABLE_REASONS` (larik tujuh kode alasan, satu-satunya tempat) beserta tipe `UnsendableReason` dan `isUnsendableReason`. |
| `message-store.ts` | Penyimpanan antrean. Metode untuk pemeriksaan sebelum kirim: `claimNext(sender, connected, nowMs, answeredRequestId, onExpired?)` (argumen ke-4 wajib: `request_id` pemberitahuan yang sudah dijawab boleh, atau `null`; mengambil yang terdepan menurut urutan giliran di antara OTP dan pemberitahuan ber-`request_id` itu; pemberitahuan lain tidak pernah diambil), `nextNotificationToCheck(sender, nowMs, skipRequestIds)` (baca tanpa kunci: pemberitahuan `queued` terdepan yang jadwalnya dan giliran nomornya sudah tiba, tanpa yang ada di `skipRequestIds`; tidak mengubah baris), dan `closeUnsendable(requestId, reason, nowMs)` (menutup pesan `queued` menjadi `failed`; mengembalikan pesan yang ditutup atau `null`; kunci dan invarian: [data.md](data.md) §2 dan §3). |
| `mask-phone.ts` | `maskPhone`: `6280000001111` (contoh fiktif, rentang fixture `628000000…`) menjadi `6280****1111`; bukan hanya digit atau kurang dari 10 digit menjadi `****`; tidak pernah melempar. |

API Baileys yang dipakai: `makeWASocket`, `useMultiFileAuthState`, `DisconnectReason`, `socket.ev.on('creds.update' | 'connection.update')`, `socket.sendMessage`, `socket.logout`, `socket.end`, `socket.user` (`whatsapp-connection.ts:6-9,187-213`).

### B. Rancangan disetujui

Tidak ada. Peringatan sambungan membaca `GET /internal/sessions` tanpa laporan `session.state`, dan kirim ulang disusun ulang di Laravel tanpa rute `retry`.

## 4. Policy & otorisasi

**A. Keadaan sekarang**
- Gerbang di `WhatsappConnectionPolicy` (`app/Policies/WhatsappConnectionPolicy.php:12-47`), didaftarkan `Gate::define` di `AppServiceProvider::boot()` (`:58-60`) karena halaman tanpa model, dan dipanggil FormRequest lewat `Gate::authorize` supaya status penolakan (403 atau 404) tidak berubah:

| Ability | Metode | Izinkan | Tolak |
|---|---|---|---|
| `view-whatsapp` | `view` | Superadmin (role `superadmin` dan izin `whatsapp.manage`); Admin cabang (role `admin` dan izin `branches.manage`) | 403 peran lain |
| `manage-whatsapp-main` | `manageMain` | Superadmin | 403 Admin cabang dan peran lain |
| `manage-whatsapp-branch` | `manageBranch($branch)` | Superadmin (semua cabang); Admin cabang bila `administersBranch($branch)` | 404 Admin cabang untuk cabang lain; 403 peran lain |

  `{branch}` memakai pengikatan model `Branch`: id yang tidak ada = 404 sebelum Policy. Admin tanpa cabang ditolak 403 oleh `Gate::before` ([02-access-organization](../02-access-organization/spec.md)). Setiap penolakan terjadi sebelum service dihubungi dan sebelum audit. Superadmin tanpa izin `whatsapp.manage` tidak mendapat bypass peran. Role Admin tidak memegang `whatsapp.manage`. Model hak akses: [02-access-organization](../02-access-organization/spec.md).
- Service tidak mengenal pengguna; satu-satunya otorisasi adalah HMAC. Penerima laporan di Laravel juga tanpa pengguna: rute `internal.whatsapp.events` tanpa login dan tanpa Policy, dijaga hanya oleh tanda tangan HMAC dan jangkauan jaringan (§1 A).
- Antrean pesan: halaman `admin.whatsapp.queue` memakai ability `view-whatsapp`; `send-now` dan `resend` memakai `manage-whatsapp-branch` atas cabang sesi potret baris kaitan (`$message->session->branch`): Superadmin semua cabang, Admin cabang hanya cabangnya (cabang lain 404), peran lain 403. Antrean OTP tidak terlihat dan tidak dapat diubah Admin cabang (disaring di server, [spec.md](spec.md) §4.19). `request_id` yang tidak ada di tabel kaitan, termasuk OTP: 404 sebelum Policy. Setiap penolakan terjadi sebelum layanan dihubungi dan sebelum audit.
- Pembacaan status dan antrean tidak diaudit; membuka kode QR sesi yang perlu scan QR (`open_whatsapp_qr`, hanya bila aplikasi benar-benar meminta QR ke layanan; `result` `success`, `unavailable`, atau `failed`), sambung ulang (`reset_whatsapp_pairing`), hubungkan (`connect_whatsapp_session`), dan hapus sesi (`delete_whatsapp_session`) diaudit di kelompok `whatsapp`, juga bila gagal, dengan properti `session`, `result`, `device_unlinked`, `error_code` saja; "Kirim sekarang" (`send_whatsapp_message_now`) dan "Kirim ulang" (`resend_whatsapp_message`) diaudit dengan properti `session`, `result`, `error_code` saja, tanpa subjek model, juga bila ditolak atau gagal ([10-reports-audit](../10-reports-audit/spec.md) §4.6).

- Tanpa izin atau peran: 403. Di luar lingkup (Admin cabang membuka cabang lain): 404, mengikuti aturan umum aplikasi di [04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis.
- Aksi tulis antrean tidak menulis QR, nomor lengkap, isi pesan, `request_id`, URL, atau secret ke audit.
- HMAC dua arah dengan secret yang sama: [04-security-privacy.md](../../04-security-privacy.md) §Auth, §Secret.

**B. Rancangan disetujui**

Tidak ada. Hak peringatan sambungan mengikuti [spec.md](spec.md) §4.15 dan dimiliki [09-notifications](../09-notifications/backend.md).

## 5. Resource & props Inertia

**A. Keadaan sekarang**

Bentuk respons service dan hasil klien (kontrak data; props halaman `admin/whatsapp` dimiliki [11-admin-settings](../11-admin-settings/backend.md) §5):

| Sumber | Bentuk |
|---|---|
| `GET /internal/sessions` | `{ sessions: [{ key, connection, account, last_connected_at }] }` (§1) |
| `GET /internal/sessions/{key}/pairing-qr` | `{ qr }` |
| `POST /internal/sessions/{key}/reset` | `{ key, connection, device_unlinked }` |
| `DELETE /internal/sessions/{key}` | `{ key, device_unlinked }` |
| `GET /internal/messages/{request_id}` | `{ request_id, state, attempt, error_code }` (§1) |
| `WhatsappServiceStatus` | `{ state: WhatsappConnectionState, account: ?WhatsappAccount{phone, name}, lastConnectedAt: ?CarbonImmutable }` |
| `WhatsappMessageStatus` | `{ state: WhatsappDeliveryState, attempt: int, errorCode: ?string }` |
| `GET /internal/queue?sender=…` | `{ messages: [{ request_id, kind, sender, phone, state, attempt, scheduled_at }] }` (§1); klien memetakan ke `WhatsappQueuedMessage` tanpa `phone` |
| `WhatsappQueuedMessage` | `{ requestId, kind: WhatsappMessageKind, sender, state: WhatsappDeliveryState (queued atau attempted), attempt: int, scheduledAt: CarbonImmutable UTC }` |

**`WhatsappDeliveryAttemptResource`** (`app/Http/Resources/WhatsappDeliveryAttemptResource.php`; baris tabel pengiriman di `admin/whatsapp`; whitelist): `id`, `attempted_at` (ISO), `phone_masked` (`destination_masked`; baris lama tanpa kolom itu: `PhoneNumber::mask` dari `otp_challenges.phone`; bentuk `0812••••1111`), `attempt_number`, `delivery_state`, `delivery_state_label`, `error_code`. Tidak memuat `request_id`, `otp_challenge_id`, OTP, hash, pesan, atau nomor penuh. Pemanggil wajib memuat relasi `otpChallenge` untuk baris lama. Daftar hanya memuat baris `kind = otp`.

**Baris tabel nomor** (`app/Support/WhatsappNumberRows.php:28-45,48-61`, prop `numbers` di `admin/whatsapp`; daftar urut, bukan Resource karena barisnya gabungan cabang, sesi service, dan hitungan). Whitelist persis (9 kunci), urutan kunci tetap:

| Kunci | Isi |
|---|---|
| `session` | `main` atau `branch:<id>` |
| `name` | nama cabang persis, atau "Nomor utama (OTP)" (`lang/id/whatsapp.php` `main_number_label`) untuk nomor utama; label tampilan berasal dari server |
| `branch` | `{ id, name }` atau `null` untuk nomor utama |
| `phone_masked` | nomor akun tersamar `0813••••1111` (`PhoneNumber::mask`); `null` bila akun tidak diketahui atau cabang belum diatur |
| `account_name` | nama akun atau `null` |
| `state` | `connected`, `disconnected`, `needs_pairing`, atau `not_configured` (cabang tanpa sesi di service) |
| `state_label` | "Tersambung", "Terputus", "Perlu scan QR", atau "Belum diatur" |
| `last_connected_at` | ISO UTC atau `null` |
| `failures_24h` | jumlah gagal 24 jam per pengirim (`WhatsappStatusData::failuresBySender`; [data.md](data.md) §1), tanpa catatan yang ditutup karena jawaban tidak boleh ([spec.md](spec.md) §4.20); `null` untuk "Belum diatur" (tampil "—") |

Urutan dan lingkup baris, serta `numbers = null` saat service tidak terjangkau: [spec.md](spec.md) §7. Tanpa nomor penuh, QR, atau data pasien.

**Prop `pairing`** (halaman QR `GET main/qr` dan `GET branches/{branch}/qr`, `WhatsappConnectionController.php:41-44`): `{ session, name, state, qr }` dan `null` pada `admin.whatsapp.show`. `name` = nama cabang atau "Nomor utama (OTP)"; `state` = nilai `state` baris di atas, atau `null` bila daftar sesi tidak terbaca; `qr` hanya saat `needs_pairing` (data URL PNG; QR hanya diminta ke service bila perlu) dan `null` bila gagal diambil (`serviceError` terisi). Halaman memakai `Cache-Control: no-store`.

**Props halaman.** `numbers`, `pairing`, `serviceError`, `checkedAt`, `deliveries` dan `filters` adalah enam prop halaman. Untuk Admin cabang, `deliveries` dan `filters` bernilai `null` dan pengiriman OTP tidak dibaca. Untuk Superadmin, `deliveries` memuat halaman hasil dan `filters` berbentuk `{ q }`. Bentuk pengiriman mengikuti [Pengaturan admin](../11-admin-settings/backend.md) §5.

**Props halaman `admin/whatsapp-queue`** (`WhatsappQueueController::show`, `Inertia::render('admin/whatsapp-queue', …)`, jawaban `Cache-Control: no-store`; keberadaan halaman React diperiksa oleh `->component('admin/whatsapp-queue')` di test Feature dengan `ensure_pages_exist` menyala):

| Prop | Isi |
|---|---|
| `waiting` | daftar baris menunggu, atau `null` bila layanan galat (paragraf setelah tabel `failed`) |
| `failed` | `WhatsappFailedMessageResource::collection(paginator)`, `withQueryString`. `page` memilih halaman. `per_page` memakai `ListPagination::PER_PAGE_OPTIONS`; kosong atau bilangan bulat di luar pilihan memakai 10. |
| `serviceError` | `{ code, message }` atau `null` |
| `checkedAt` | waktu pembacaan, ISO UTC |

Baris `waiting` (daftar urut, bukan Resource karena gabungan layanan dan tabel kaitan; whitelist persis, 12 kunci):

| Kunci | Isi |
|---|---|
| `request_id` | UUID pesan yang punya kaitan; `null` untuk OTP dan pemberitahuan tanpa kaitan |
| `kind` | `otp` atau `notification` |
| `kind_label` | label jenis (§7 "Teks petugas Antrean pesan"): "Kode OTP", "Pemberitahuan" (tanpa kaitan), atau label jenis perubahan dari baris kaitan |
| `patient_name` | nama pasien dari pendaftaran; `null` bila tanpa kaitan atau OTP |
| `phone_masked` | `destination_masked` baris kaitan (`0812••••7890`); `null` bila tanpa kaitan atau OTP |
| `branch_name` | nama cabang sesi potret; `null` bila tanpa kaitan atau OTP |
| `sender_state` | `connected`, `disconnected`, atau `needs_pairing` (keadaan sesi pengirim dari daftar sesi) |
| `state`, `state_label` | `queued` atau `attempted`, dan `WhatsappDeliveryState::label()` |
| `attempt` | jumlah percobaan yang sudah diambil |
| `scheduled_at` | jadwal kirim berikutnya, ISO UTC |
| `can_send_now` | `true` hanya untuk pemberitahuan yang punya kaitan dan berstatus `queued` |

Baris `failed` (`app/Http/Resources/WhatsappFailedMessageResource.php`; whitelist persis): `request_id`, `kind_label`, `patient_name`, `phone_masked`, `branch_name`, `state` (`failed` atau `connection_disconnected`), `state_label` ("Tidak dikirim" bila `not_sent_reason` terisi, selain itu label status), `not_sent_reason` (teks alasan §7 bila `error_code` catatan terbaru salah satu kode alasan tidak boleh, selain itu `null`; tanpa `error_code` mentah), `attempt` (nomor percobaan catatan terbaru), `failed_at` (ISO UTC, waktu hasil akhir menurut catatan), `can_resend`, `resend_blocked_reason` (teks §7; `null` bila `can_resend`, atau bila penolakan Kirim ulang memakai kode yang sama dengan alasan tidak dikirim sehingga alasannya tidak ditulis dua kali).

Tanpa nomor lengkap, isi pesan, kode OTP, `request_id` OTP, `error_code` layanan, dan id pengguna. Bila `sessions()` atau satu panggilan `queue()` gagal: `waiting` = `null` dan `serviceError` terisi dengan kode dan pesan exception (tanpa baris tebakan); `failed` tetap terisi. Aturan isi dan urutan: [spec.md](spec.md) §4.19. Tampilan: [ui.md](ui.md).

## 6. Job/Command/Notification/Scheduler

### A. Keadaan sekarang

**Alur pengiriman OTP (keadaan sekarang)** (aturan: [spec.md](spec.md) §4.11)
1. Permintaan OTP: cek awal `health()` sinkron; bukan `connected` berarti berhenti ([01-auth-account](../01-auth-account/spec.md)). Controller membuat `request_id` UUID untuk permintaan itu.
2. Nomor terdaftar aktif: tantangan dibuat di transaksi, lalu sesudahnya `enqueueMessage($requestId, 'main', otp, $phone, <pesan>)` dengan pesan `trans('otp.message', …)` (`lang/id/otp.php:9`). 202 = `sending`; `WhatsappServiceUnavailable` apa pun = `failed`, tantangan tetap berlaku (`RequestPasswordResetOtp.php:60-78`).
3. Nomor tak terdaftar atau nonaktif: hash tetap dibuat, lalu `messageStatus($requestId)` sendiri: `null` (404) = antrean siap, `sent`; selain itu `failed` (`RequestPasswordResetOtp.php:85-94`).
4. Service mengantrekan, mengirim lewat Baileys, dan mencoba ulang menurut [spec.md](spec.md) §4.11 dan §4.13; hasil akhirnya dilaporkan lewat `message.final` (§1 A).
5. Sesudah 5 dtk, `CheckPasswordResetOtpDelivery` memeriksa hasil awal `sending` dan `sent` lewat `GET /internal/messages/{request_id}` lalu `GET /internal/sessions`. Panggilan kedua hanya menyamakan urutan dan jumlah panggilan. Jawaban maupun galatnya tidak memengaruhi hasil. Pemeriksaan berulang tiap 2 dtk. Jika pemeriksaan status pesan terus galat, hasilnya `sending` sampai 60 dtk lalu `failed`. Hasil pasti dikunci di sesi dan dikembalikan tanpa dinilai ulang walau kedua panggilan tetap berjalan. Aturan per jenis nomor ada di [01-auth-account/backend.md](../01-auth-account/backend.md) §3.

Pesan memuat nama klinik dari `config('app.name')`, kode, dan masa berlaku dari `config('clinic.otp_valid_minutes')`. Kode tidak masuk catatan pengiriman, log, atau `error_code`. Proses antrean Laravel dijelaskan di [02-architecture.md](../../02-architecture.md) §Queue.

**Alur Kirim ulang (keadaan sekarang)** (aturan: [spec.md](spec.md) §4.19)
1. `ManageWhatsappMessageRequest` memeriksa hak atas cabang sesi potret pesan; pesan diikat lewat `request_id`.
2. `ResendAppointmentWhatsapp` membaca id sesi pendaftaran sebelum transaksi. Di dalam transaksi, kunci sesi lalu pendaftaran sebelum bacaan biasa. Pasang sesi terkunci pada relasi pendaftaran. Periksa berurutan `not_failed`, lalu aturan bersama `AppointmentWhatsappValidity::reason(outcomeFollowsSchedule: true, queuedPhone: null)`: `superseded` dalam kelompok dari `AppointmentWhatsappType::replacementGroup`, `appointment_changed` termasuk bila id sesi berubah sejak pembacaan awal, `session_passed` (Disetujui dan Dipindahkan), `delay_changed` khusus jadwal mundur lewat `SessionDelayNotice::currentHistoryIds`, lalu `recipient_missing`.
3. Bila lolos: `AppointmentWhatsappMessage::compose(type, appointment, reason, delay_minutes)` menyusun teks dari baris lama; satu baris kaitan baru dibuat (`request_id` UUID baru, jenis, peran penerima, alasan, menit dan id riwayat sama; `requested_by_user_id` = penekan; potret status dan jadwal sekarang; `destination_masked` dari nomor sekarang); setelah commit job `SendAppointmentWhatsapp` didaftarkan dengan id kaitan baru, nomor lengkap, dan teks (hanya di payload terenkripsi). Isi pesan lama di layanan tidak dipakai.
4. Audit `resend_whatsapp_message` ditulis di dalam transaksi yang sama. Galat penyusun atau penyimpanan membatalkan kaitan, job, dan audit, dan galatnya tidak ditelan.
5. Controller kembali ke `admin.whatsapp.queue` dengan toast sukses atau peringatan (§7).

**Command `app:whatsapp-setup {--force}`** (`app/Console/Commands/WhatsappSetupCommand.php`)
- Deskripsi: "Siapkan kunci bersama dan sandi database untuk aplikasi dan layanan WhatsApp".
- Keadaan awal (kunci kosong di kedua file): membuat kunci `bin2hex(random_bytes(32))` (64 hex) dan menulisnya ke `WHATSAPP_SERVICE_SECRET` di `.env` root dan `whatsapp-service/.env` tanpa mencetak, mencatat log, atau mengaudit nilainya.
- Variabel layanan: baris `WHATSAPP_DB_*` dan `WHATSAPP_CALLBACK_URL` yang ada di `whatsapp-service/.env.example` tetapi belum ada di file service ditambahkan di akhir file dengan nilai dari contoh (akhiran baris mengikuti file); baris yang sudah ada tidak diubah. `WHATSAPP_DB_PASSWORD` yang kosong diisi `bin2hex(random_bytes(32))`; yang sudah terisi tidak pernah diganti, termasuk dengan `--force`, karena akun MySQL sudah memakainya. Nilainya tidak pernah dicetak.
- Kunci terisi dan sama (setelah trim dan buang kutip) di kedua file, tanpa `--force`: kunci dan `.env` root tidak berubah satu byte pun; hanya file service dilengkapi (baris yang kurang, sandi bila kosong). Ditolak dengan pesan "Kunci WhatsApp sudah terisi" bila tidak ada yang perlu dilengkapi. Kunci terisi hanya di satu file atau berbeda: ditolak tanpa `--force`. `--force`: kunci diganti di kedua file.
- `whatsapp-service/.env` yang belum ada dibuat dari `whatsapp-service/.env.example`; izin file service `0600`; izin file root dipertahankan; komentar, urutan, dan akhiran baris (LF atau CRLF) dipertahankan (`WhatsappSetupCommand.php`, `handle`).
- Berhenti dengan galat tanpa mengubah file bila: `.env` root atau contoh service tidak ada (contoh hanya wajib bila `whatsapp-service/.env` belum ada); baris `WHATSAPP_SERVICE_SECRET` hilang di salah satu file; kunci sudah terisi dan tidak ada yang perlu dilengkapi, atau terisi hanya di satu file atau berbeda, tanpa `--force`.
- Di production meminta konfirmasi (`ConfirmableTrait`); `--force` melewatinya.
- Bila penulisan file kedua gagal, file pertama dikembalikan (rollback); bila hanya file service yang ditulis (kunci tidak berubah) dan gagal, kedua file lama tetap utuh dengan pesan "Sandi database layanan gagal disimpan". Pesan galat tidak menyertakan pesan exception filesystem.
- Setelah sukses: kalimat kunci ("berhasil disimpan" bila kunci diganti, "tidak diubah" bila hanya file service dilengkapi), kalimat skrip database `docker/mysql/whatsapp-database.sh` hanya bila sandi database baru dibuat, petunjuk menyalakan ulang aplikasi dan service (`npm --prefix whatsapp-service run start`), dan petunjuk `php artisan config:clear` bila kunci diganti dan konfigurasi ter-cache. Service dinyalakan manual di terminal kedua. Langkah pemasangan per lingkungan: [07-environments-whatsapp.md](../../07-environments-whatsapp.md) §Langkah pemasangan.

**Pembersihan catatan pengiriman (masa simpan "Pengiriman WhatsApp")**
- Command `app:clean-whatsapp-delivery-attempts` (`app/Console/Commands/CleanWhatsappDeliveryAttemptsCommand.php`), deskripsi "Hapus catatan pengiriman WhatsApp yang melewati masa simpannya.", memanggil Action `App\Actions\Whatsapp\CleanWhatsappDeliveryAttempts::handle(): int` dan mencetak "Catatan pengiriman WhatsApp yang dihapus: {n}.".
- Action membaca masa simpan dari kunci `whatsapp-deliveries` pada `audit_retention` lewat `AuditRetention` (bawaan 1 tahun; Selamanya = tidak menjalankan query hapus sama sekali) dan menghapus baris `whatsapp_delivery_attempts` yang `created_at`-nya lebih tua dari N × 365 hari (jenis `otp` dan `notification` sama-sama; baris tepat di batas dipertahankan). Tanpa transaksi dan tanpa potongan. Tabel lain (`activity_log`, `otp_challenges`, `notifications`, `system_settings`) tidak disentuh, dan `CleanAuditLogs`/`activitylog:clean` tidak berubah.
- Jadwal: harian 03:00 zona klinik (`config('clinic.timezone')`), terpisah dari `activitylog:clean`, tanpa mutex tambahan (`routes/console.php:13–14`). Penghapusan hanya terjadi di sini, bukan saat Superadmin mengubah masa simpan ([11-admin-settings/spec.md](../11-admin-settings/spec.md) §4.B.3).

**Pemeriksaan sambungan dan layanan.** `app:check-whatsapp-connections` (`CheckWhatsappConnectionsCommand`) menjalankan `CheckWhatsappConnections` tiap menit tanpa tumpang tindih, dengan kunci yang kedaluwarsa 5 menit (`routes/console.php:16`). Action membaca `WhatsappServiceClient::sessions()` sekali dan memproses kejadian menurut [spec.md](spec.md) §4.15 dan [data.md](data.md) §3.

- Bila pembacaan melempar `WhatsappServiceUnavailable`, Action mencatat kode galat satu kali. `connection_failed` dan `unexpected_response` menjalankan `RecordWhatsappServiceOutage`, sedangkan `not_configured` dan `invalid_signature` tidak mengubah kejadian. Action melempar ulang galat layanan selama pencatatan kejadian tidak gagal. Command menampilkan satu baris keterangan dan keluar dengan kode 1 saat menerima galat layanan tersebut.
- Pada jawaban sah, Action menjalankan `CloseWhatsappServiceOutage` lebih dulu, lalu memeriksa nomor. Galat pencatatan atau penutupan layanan dicatat dengan `Log::warning('whatsapp.connection_alert_failed', ['session' => 'service', 'error' => <kelas galat>])` dan dilempar ulang. Bila penutupan gagal, pemeriksaan nomor menunggu giliran berikutnya.
- Setiap sesi nomor diproses dalam satu transaksi sendiri dan lonceng ditulis di transaksi itu. Galat penulisan sesi membatalkan transaksi sesi itu saja dan dicatat dengan kunci sesi dan kelas galat, tanpa nomor, nama, atau isi. Sesi lain tetap diproses, lalu Action melempar ulang galat pertama. Pembersihan kejadian sesi yang hilang mengecualikan baris `service`. Kelas dan teks lonceng mengikuti [09-notifications](../09-notifications/backend.md) §6.4.

**Pengirim antrean service** (`whatsapp-service/src/message-dispatcher.ts`; dinyalakan oleh `main()` di `server.ts` bersama pool database; diisi lewat `POST /internal/messages`; aplikasi memanggil rute itu untuk OTP lupa sandi)
- `start()`: menyiapkan skema (`prepare` = `ensureSchema` lalu `failInterrupted`) dan menutup pesan `attempted` lama (`send_interrupted`) sampai berhasil, lalu memeriksa antrean tiap 1 dtk; `wake()` memeriksa segera. Satu nomor memproses satu pesan pada satu waktu; nomor berbeda berjalan bersamaan. Koneksi per pengirim diambil dari registry (`registry.get(sender)`). Pengirim tanpa sesi (`null`): semua pesan `queued`-nya ditutup `store.failWaiting` menjadi `failed` `session_deleted` dengan isi kosong, satu log `message_attempt` (`warn`) per pesan; kiriman yang gagal atau terlambat setelah sesinya hilang langsung `failed` `session_deleted` tanpa kembali ke `queued` (`message-dispatcher.ts:260-278,344-391,431-435,614-621`).
- Batas kirim 20 dtk; aturan coba ulang, jeda, dan hasil terlambat: [spec.md](spec.md) §4.11 sampai §4.13.
- **Pertanyaan sebelum kirim** ([spec.md](spec.md) §4.20): dependensi wajib `checker` (pemeriksa `message.check`, §1). Untuk nomor yang tersambung, giliran tiba, dan tidak sedang mengirim, pengirim membaca pemberitahuan terdepan lewat `store.nextNotificationToCheck` (melewati `request_id` yang sedang menunggu jeda tanya ulang) dan bertanya; paling banyak satu pertanyaan berjalan per nomor, di luar penguncian pengirim sehingga OTP nomor itu dan nomor lain tetap berjalan; nomor yang masih memegang jawaban boleh yang berlaku tidak ditanyai lagi. Jawaban boleh disimpan di memori satu per nomor dan dipakai sekali oleh `store.claimNext` bila umurnya paling lama `CHECK_ANSWER_VALID_MS`, lalu `wake()`; coba ulang dan `returnToQueue` memaksa pertanyaan baru. Jawaban yang dipakai mengambil disimpan ke variabel lokal sebelum `claimNext`; sesudah pemberitahuan didapat, umurnya diukur lagi dengan `isCheckAnswerExpired` (`message-policy.ts`). Lewat batas, pesan dikembalikan lewat `store.returnToQueue` (log `message_attempt` `answer_expired`), jeda tanya ulang 1 dtk dipasang, dan pesan tidak diserahkan ke WhatsApp; pengembalian yang gagal karena database ditulis ulang sampai berhasil (pola penulisan hasil lain, nomor itu tertahan). Pemeriksaan ini sinkron tepat sebelum `deliver`; satu-satunya jeda sebelum `connection.sendText` adalah satu lompatan tugas mikro di `settle` (`message-dispatcher.ts:394-407,667-685`). Tidak boleh: `store.closeUnsendable`, satu log `message_attempt` (`warn`), lalu `wake()` agar pesan basi berikutnya langsung diproses. Tidak terjawab: pesan tetap `queued`, jeda tanya ulang per `request_id` di memori menurut `checkRetryDelayMs`. Pertanyaan memakai batas `CHECK_TIMEOUT_MS`.
- Database tidak terjangkau: dicoba lagi dengan jeda 1 dtk berlipat dua sampai 30 dtk; penulisan hasil kirim menahan nomor itu sampai berhasil, sehingga pesan tidak dikirim ulang.
- `stop()`: tidak mengambil pesan baru, membatalkan pertanyaan `message.check` yang sedang berjalan (`AbortController`) tanpa menutup atau mengubah pesan, dan menunggu kiriman berjalan paling lama 5 dtk; yang belum selesai ditutup `send_interrupted` saat mulai lagi. Pesan yang sedang ditanyakan tetap `queued`, jadi tidak terkena `send_interrupted` dan ditanyakan lagi setelah layanan menyala.
- **Menyala dan berhenti di `main()`** (`server.ts:280–428`): `readConfig`, lalu `readDatabaseConfig`, lalu `readCallbackConfig`; yang gagal dicatat `config_invalid` dengan `error_code`-nya dan kode keluar 1 sebelum Baileys dimuat. Setelah itu registry sesi dibuat dan `registry.start()` ditunggu: sesi versi lama dipindah ke `storage/auth/main/`, lalu `main` dan semua sesi cabang tersimpan dibuka. Pemindahan gagal: log `session_migration_failed` saja, kode keluar 1, tanpa koneksi, server HTTP, pool, maupun dispatcher (`server.ts:315-327`). Lalu pool, store, pemeriksa `message.check` (dari `callbackConfig.url` dan secret yang sama dengan pengirim laporan, disuntikkan ke dispatcher sebagai dependensi wajib), dispatcher, dan pengirim laporan dibuat, server HTTP menyala tanpa menunggu database, lalu `dispatcher.start()` dan `reporter.start()`; daftar sesi sudah dimuat sebelum dispatcher menyala, sehingga pesan cabang yang sesinya tersimpan tidak ditutup. Bila database tidak terjangkau, server tetap melayani rute sesi. Rute antrean menjawab 503 `queue_unavailable`, OTP gagal dikirim, dan dispatcher mencoba menyambung kembali. Saat `SIGINT`, `SIGTERM`, atau galat server: server ditutup, `dispatcher.stop()` bersama `reporter.stop()`, `registry.stop()` (semua socket ditutup tanpa logout), `pool.end()` (galat penutupan pool dicatat `database_close_failed`), lalu proses keluar.

**Pengirim laporan** (`whatsapp-service/src/final-reporter.ts`)
- `start()`: menyiapkan skema (`ensureSchema`), lalu memeriksa laporan jatuh tempo tiap 1 dtk dan mengirimnya satu per satu menurut `report_due_at`. Laporan yang gagal dijadwalkan ulang, jadi laporan lain tetap jalan; satu laporan yang tidak dijawab menahan yang lain paling lama 5 dtk.
- Kewajiban lapor ada di database ([data.md](data.md)), sehingga laporan yang belum diterima tetap dikirim setelah service dimulai ulang.
- Log `final_report` (`info` bila diterima, `warn` bila tidak): `request_id`, `state`, `report_attempt`, dan `http_status` (aplikasi menjawab, mis. 401 karena kunci berbeda) atau `error_class` (aplikasi mati atau tidak menjawab).
- Database tidak terjangkau: log `queue_database_unavailable` (kolom di tabel kode galat §7), dicoba lagi dengan jeda 1 dtk berlipat dua sampai 30 dtk.
- `stop()`: tidak mengambil laporan baru dan menunggu yang sedang berjalan (paling lama batas waktu permintaan 5 dtk).

### B. Rancangan disetujui (belum di kode)

- **Coba ulang pengiriman** dikendalikan service. OTP sudah mengikuti [spec.md](spec.md) §4.11. Aturan pemberitahuan ada di §4.12 dan dipakai aplikasi untuk perubahan pendaftaran (`SendAppointmentWhatsapp`), termasuk jadwal mundur.
- **Idempotensi:** satu `request_id` per (perubahan × nomor tujuan) untuk pemberitahuan.
- **Pemberitahuan jadwal mundur** ([09-notifications/spec.md](../09-notifications/spec.md) §4.11) dikirim sebagai `kind=notification` lewat `POST /internal/messages` yang sama; service tidak membedakannya dari pemberitahuan lain, jadi tidak ada rute atau kolom baru di service.

## 7. Kode galat & pesan

### A. Keadaan sekarang — status HTTP dan `error_code` service

Sumber: `server.ts`. `error_code` paling banyak 50 karakter (kolom `whatsapp_delivery_attempts.error_code`).

| Kasus | Status | Body |
|---|---|---|
| path tak dikenal (dinilai sebelum signature) | 404 | `{ error_code: "not_found" }` |
| method salah pada path dikenal | 405 + `Allow` | `{ error_code: "method_not_allowed" }` |
| signature atau timestamp tidak ada, salah, atau basi | 401 | `{ error_code: "invalid_signature" }` |
| body lebih dari 16 KiB | 413 | `{ error_code: "payload_too_large" }` |
| kesalahan tak terduga | 500 | `{ error_code: "internal_error" }` |

Galat khusus rute antrean dan sesi juga hanya berisi `{ error_code }`.

| Kasus | Status | `error_code` |
|---|---|---|
| JSON rusak atau bukan objek | 400 | `invalid_json` |
| isian pesan salah | 422 | `invalid_request_id`, `invalid_sender`, `invalid_kind`, `invalid_phone`, `invalid_message` |
| cabang pengirim tidak punya sesi | 422 | `session_not_found` |
| pesan tidak dikenal | 404 | `message_not_found` |
| pesan sedang dikirim atau sudah final | 409 | `message_not_waiting` |
| database antrean gagal | 503 | `queue_unavailable` |
| kunci sesi tidak sah, atau sesi tidak terdaftar (QR, hapus) | 404 | `session_not_found` |
| gambar QR gagal dibuat | 500 | `qr_render_failed` |
| folder sesi gagal dipindah atau dihapus | 500 | `reset_failed`, `delete_failed` |

Service menentukan coba ulang menurut jenis pesan dan penyebab kegagalan ([spec.md](spec.md) §4.11–§4.13). OTP dengan `send_timeout` langsung gagal final.

### A. Keadaan sekarang — kode antrean service

Kode kolom `error_code` terbaca lewat `GET /internal/messages/{request_id}`; kode log tidak dikirim lewat HTTP.

| Kode | Tempat | Arti |
|---|---|---|
| `send_failed`, `send_timeout`, `disconnected`, `needs_pairing` | kolom `error_code` | sama dengan tabel di atas |
| `otp_expired` | kolom `error_code`, `failed` | OTP menunggu 5 menit dan tidak dikirim; satu log `message_attempt` (`warn`) per pesan |
| `send_interrupted` | kolom `error_code`, `failed` | service mati sebelum hasil kiriman dicatat; tidak dikirim ulang |
| `session_deleted` | kolom `error_code`, `failed` | sesi nomor pengirim itu sudah tidak ada (sesi cabang dihapus, atau folder sesinya hilang); pesan menunggu ditutup tanpa dikirim dan tidak pindah ke nomor utama; satu log `message_attempt` (`warn`) per pesan |
| `superseded`, `appointment_changed`, `session_passed`, `delay_changed`, `recipient_missing`, `recipient_changed`, `message_unknown` | kolom `error_code`, `failed` | aplikasi menjawab pemberitahuan itu tidak boleh dikirim ([spec.md](spec.md) §4.20); pesan ditutup tanpa dikirim, isi kosong, `attempt` tidak berubah; satu log `message_attempt` (`warn`) per pesan; dilaporkan lewat `message.final` dengan kode yang sama |
| `message_check` | log (`info` bila `result` `send` atau `reject`, `warn` bila `unanswered`) | satu baris per jawaban: `sender`, `request_id`, `result` (`send`, `reject`, `unanswered`), `reason` (hanya `reject`), `http_status` atau `error_class` dan `retry_in_ms` (hanya `unanswered`); tanpa nomor, lengkap maupun tersamar, dan tanpa isi pesan |
| `answer_expired` | log `message_attempt` (`warn`), state `queued` | pemberitahuan dikembalikan ke antrean karena jawaban boleh sudah berumur lebih dari 5 dtk saat pesan didapat; percobaan tidak bertambah, tidak dikirim, ditanyakan lagi paling cepat 1 dtk kemudian ([spec.md](spec.md) §4.20) |
| `late_result_ignored` | log `message_attempt` | kiriman ternyata diterima setelah pesan gagal final; status tidak berubah |
| `queue_database_unavailable` | log (`error`) | database antrean gagal; hanya `error_class` dan, bila ada, `error_code` (kode galat sistem atau penyambung, huruf besar, angka, garis bawah, mis. `ECONNREFUSED`, `HANDSHAKE_NO_SSL_SUPPORT` bila MySQL tidak menawarkan TLS) yang dicatat, tidak pesannya |
| `message_state_conflict` | log (`error`) | hasil kiriman tidak ditulis karena baris bukan `attempted` |
| `config_invalid` | log (`error`), kode keluar 1 | service menolak menyala; `error_code`: `secret_missing`, `port_invalid`, `host_invalid` (`readConfig`), kode database di bawah (`readDatabaseConfig`), atau `callback_url_invalid`. Tepat satu baris, tanpa nilai konfigurasi |
| `db_host_invalid`, `db_port_invalid`, `db_name_invalid`, `db_username_missing`, `db_password_missing` | `error_code` pada log `config_invalid` | variabel `WHATSAPP_DB_*` kosong atau salah bentuk; urutan pemeriksaan: host, port, nama database, akun, sandi |
| `callback_url_invalid` | `error_code` pada log `config_invalid` | `WHATSAPP_CALLBACK_URL` kosong, bukan `http`/`https`, memuat spasi, atau memuat kredensial; diperiksa setelah variabel database |
| `final_report` | log (`info` atau `warn`) | satu percobaan laporan hasil ke aplikasi (§6) |
| `database_close_failed` | log (`error`) | pool database gagal ditutup saat berhenti; hanya nama kelas galat |
| `session_migrated` | log (`info`) | sesi versi lama dipindah ke `storage/auth/main/`; field `files` = jumlah berkas yang dipindah |
| `legacy_session_ignored` | log (`warn`) | `creds.json` ada di akar dan di `main/`: `main/` dipakai, berkas di akar dibiarkan |
| `session_migration_failed` | log (`error`), kode keluar 1 | sesi versi lama tidak bisa dipindah; field `reason`: `name_collision` (nama berkas sama sudah ada di `main/`, tidak ada yang diubah) atau `move_failed` (dengan `error_class`) |
| `session_created` | log (`info`) | sesi cabang baru dibuat oleh perintah reset untuk kunci itu |
| `session_removed` | log (`info`) | sesi dihapus: folder sesi aktif dihapus; field `device_unlinked` |
| `session_delete_failed` | log (`error`) | folder sesi gagal dihapus; sesi tetap terdaftar, status `disconnected`, reconnect dijadwalkan; hanya nama kelas galat |

### A. Keadaan sekarang — pemetaan di klien Laravel

| Jawaban service | Hasil klien |
|---|---|
| gagal koneksi atau timeout jaringan | `WhatsappServiceUnavailable` `connection_failed` (untuk `enqueueMessage()`: hasilnya tidak diketahui, pesan mungkin sudah tersimpan; klien tidak mengulang; `SendAppointmentWhatsapp` mengulang sekali dengan `request_id` yang sama, lalu `ConfirmAppointmentWhatsappQueued` menanyakan lagi sesudah 1 dan 5 menit sebelum pesan dicatat gagal) |
| 401 | `WhatsappServiceUnavailable` `invalid_signature` |
| 404 selain `message_not_found` pada `messageStatus()`, 405, bukan JSON objek, 200 dengan state lain, status/state/`error_code` tak dikenal | `WhatsappServiceUnavailable` `unexpected_response` |
| secret atau URL kosong | `WhatsappServiceUnavailable` `not_configured` (tanpa mengirim request) |
| `sessions()` 200 `{sessions: [...]}` dengan `key` string dan `connection` dikenal | `array<string, WhatsappServiceStatus>`; `sessions` kosong = `[]`; kunci ganda = entri pertama; `last_connected_at` bukan waktu ISO sah = `lastConnectedAt` `null` |
| `sessions()` `sessions` bukan list, `key` bukan string, `connection` tak dikenal, atau status lain | `unexpected_response` |
| `status()` / `health()` tanpa sesi `main` | `unexpected_response` |
| `enqueueMessage()` 202 dengan `request_id` sama | selesai |
| `enqueueMessage()` / `messageStatus()` 503 `queue_unavailable` | `WhatsappServiceUnavailable` `queue_unavailable` |
| `enqueueMessage()` 400, 404, 405, 422 (termasuk `session_not_found`), atau 4xx lain selain 401: layanan menjawab dan menolak, pesan tidak tersimpan (penolakan pasti) | `unexpected_response`, `isOutcomeUnknown()` salah dan `isDefiniteRejection()` benar: job tidak mengulang pada percobaan pertama; pada pengecekan lanjutan penolakan ini langsung menjadi gagal. Kolom `error_code` memakai kode yang sama dengan jawaban tidak diketahui sehingga laporan akhir boleh menimpa catatannya; aman karena pesan yang ditolak pasti tidak tersimpan di layanan dan tidak pernah dilaporkan akhir |
| `enqueueMessage()` 202 dengan `request_id` lain, 200 atau 2xx lain selain 202, 5xx selain 503 `queue_unavailable`, atau badan bukan JSON (hasilnya tidak diketahui) | `unexpected_response`, `isOutcomeUnknown()` benar: job mengulang sekali dengan `request_id`, pengirim, nomor, dan teks yang sama, lalu mengecek lagi sesudah 1 dan 5 menit bila masih tidak berhasil; klien tidak mengulang |
| `messageStatus()` 200 dengan `state` `WhatsappDeliveryState`, `attempt` bilangan bulat ≥ 0, `error_code` `null` atau `^[a-z_]{1,50}$`, `request_id` sama | `WhatsappMessageStatus` |
| `messageStatus()` 404 `message_not_found` | `null` |
| `messageStatus()` bentuk atau status lain | `unexpected_response` |
| `queue($sender)` 200 `{messages: [...]}` list dengan semua butir sah | `list<WhatsappQueuedMessage>`; `messages` kosong = `[]` |
| `queue($sender)` butir dengan `state` final, `kind` asing, `sender` lain, `attempt` negatif, `scheduled_at` rusak, atau `request_id` bukan UUID; `messages` bukan list; 422 `invalid_sender`; bentuk lain | `unexpected_response` |
| `queue($sender)` 401; 503 `queue_unavailable` | `invalid_signature`; `queue_unavailable` |
| `queue($sender)` dengan kunci di luar pola | `InvalidArgumentException` tanpa request |
| `sendNow($requestId)` 200 dengan `request_id` sama dan `state` `queued` | selesai |
| `sendNow($requestId)` 404 `message_not_found`; 409 `message_not_waiting` | `message_not_found`; `message_not_waiting` |
| `sendNow($requestId)` 401; 503 `queue_unavailable`; 200 dengan `request_id` lain; 404 dengan kode lain; bentuk lain | `invalid_signature`; `queue_unavailable`; `unexpected_response` |
| `pairingQr($key)` 404 `session_not_found`, 500 `qr_render_failed` | `unexpected_response` |
| `pairingQr`, `resetPairing`, atau `deleteSession` dengan kunci di luar pola `^(main|branch:[1-9]\d{0,19})$` | `InvalidArgumentException` tanpa request |
| `resetPairing($key)` 200 `{key: <kunci yang diminta>, connection: <WhatsappConnectionState>, device_unlinked: bool}` | `bool` |
| `resetPairing($key)` 500 `reset_failed` | `WhatsappServiceUnavailable` `reset_failed` |
| `resetPairing($key)` atau `deleteSession($key)` 404 `session_not_found` untuk kunci cabang | `WhatsappServiceUnavailable` `session_not_found` |
| `resetPairing($key)` bentuk atau status lain (termasuk `key` selain yang diminta, dan 404 untuk `main`) | `unexpected_response` |
| `deleteSession($key)` 200 `{key: <kunci yang diminta>, device_unlinked: bool}` | `bool` |
| `deleteSession($key)` 500 `delete_failed` | `WhatsappServiceUnavailable` `delete_failed` |
| `deleteSession($key)` bentuk atau status lain (termasuk `key` selain yang diminta dan 404 untuk `main`) | `unexpected_response` |
| `resetPairing()` atau `deleteSession()` gagal koneksi atau timeout (10 dtk) | `connection_failed` (ambigu: aksi mungkin sudah berjalan; UI meminta periksa status) |

Sumber: `WhatsappServiceClient.php:25-48,51-190,198-297,303-395`.

**Pesan exception** (tetap, tanpa data; `app/Integrations/WhatsappServiceUnavailable.php:53-107`)

| Kode | Pesan |
|---|---|
| `not_configured` | Layanan WhatsApp belum dikonfigurasi. |
| `connection_failed` | Layanan WhatsApp tidak dapat dihubungi. |
| `invalid_signature` | Layanan WhatsApp menolak tanda tangan permintaan. |
| `reset_failed` | Layanan WhatsApp gagal memulai pairing ulang. |
| `session_not_found` | Sesi WhatsApp tidak ditemukan di layanan. |
| `delete_failed` | Layanan WhatsApp gagal menghapus sesi. |
| `queue_unavailable` | Antrean layanan WhatsApp tidak tersedia. |
| `message_not_found` | Pesan tidak ada di antrean layanan WhatsApp. |
| `message_not_waiting` | Pesan sedang dikirim atau sudah selesai. |
| `unexpected_response` | Layanan WhatsApp memberi jawaban yang tidak dikenal. |

Pesan exception, log, dan baris percobaan tidak pernah memuat secret, OTP, atau nomor lengkap. Teks toast `admin/whatsapp` (`lang/id/whatsapp.php`): [tabel Toast aksi per sesi](ui.md#toast-aksi-per-sesi) di §4. Teks pengguna untuk Lupa sandi: [01-auth-account](../01-auth-account/ui.md) §4.

**Teks petugas Antrean pesan** (`lang/id/whatsapp.php`, dikirim server; `:name` = nama pasien)

Label jenis (`queue_kind`): `otp` "Kode OTP"; `notification` "Pemberitahuan" (pemberitahuan di layanan tanpa baris kaitan); `approved` "Disetujui"; `rejected` "Ditolak"; `rescheduled` "Dipindahkan"; `cancelled_by_staff` "Dibatalkan oleh petugas"; `cancelled_by_system` "Dibatalkan otomatis"; `cancelled_with_session` "Dibatalkan karena sesi dibatalkan"; `no_show` "Tidak Hadir"; `session_delayed` "Jadwal mundur".

| Aksi | Hasil | Jenis toast | Teks |
|---|---|---|---|
| Kirim sekarang | `success` | success | Pesan WhatsApp untuk :name dimajukan ke depan antrean. |
| Kirim sekarang | `not_waiting` | warning | Pesan WhatsApp untuk :name sedang dikirim atau sudah selesai. Muat ulang untuk melihat statusnya. |
| Kirim sekarang | `not_found` | warning | Pesan WhatsApp untuk :name tidak ada di antrean. Muat ulang untuk melihat statusnya. |
| Kirim sekarang | `failed` | error | Pesan WhatsApp untuk :name gagal dimajukan. Periksa status layanan lalu coba lagi. |
| Kirim ulang | berhasil | success | Pesan WhatsApp untuk :name disusun ulang dan dimasukkan ke antrean. |
| Kirim ulang | `not_failed` | warning | Pesan WhatsApp untuk :name tidak dikirim ulang karena pesan itu tidak gagal. Muat ulang untuk melihat statusnya. |
| Kirim ulang | `superseded` | warning | Pesan WhatsApp untuk :name tidak dikirim ulang karena sudah ada pesan yang lebih baru untuk pendaftaran ini. |
| Kirim ulang | `appointment_changed` | warning | Pesan WhatsApp untuk :name tidak dikirim ulang karena pendaftarannya sudah berubah sejak pesan itu dibuat. |
| Kirim ulang | `session_passed` | warning | Pesan WhatsApp untuk :name tidak dikirim ulang karena sesinya sudah lewat. |
| Kirim ulang | `delay_changed` | warning | Pesan WhatsApp untuk :name tidak dikirim ulang karena jadwal mundurnya sudah diubah atau tidak aktif lagi. |
| Kirim ulang | `recipient_missing` | warning | Pesan WhatsApp untuk :name tidak dikirim ulang karena nomor tujuannya sudah tidak ada. |

Keterangan baris gagal (`resend_blocked`): `superseded` "Sudah ada pesan yang lebih baru"; `appointment_changed` "Pendaftaran sudah berubah"; `session_passed` "Sesi sudah lewat"; `delay_changed` "Jadwal mundur sudah berubah"; `recipient_missing` "Nomor tujuan sudah tidak ada". Alasan "tidak dikirim" (`not_sent_reason`, kunci `lang/id/whatsapp.php` `not_sent_reason`, satu sumber teks dengan `resend_blocked`) memuat enam teks itu ditambah `recipient_changed` "Nomor tujuan sudah berubah"; label status `not_sent` "Tidak dikirim". Label audit (`lang/id/audit-log.php`): `send_whatsapp_message_now` "Kirim sekarang pesan WhatsApp"; `resend_whatsapp_message` "Kirim ulang pesan WhatsApp".

`error_code` audit "Kirim sekarang": kosong bila `success` atau pengirim kaitan kosong (`not_found` tanpa memanggil layanan); `message_not_waiting` bila `not_waiting`; `message_not_found` bila layanan 404; selain itu kode klien (`connection_failed`, `queue_unavailable`, `invalid_signature`, `unexpected_response`, `not_configured`) dengan `result` `failed`. "Kirim ulang": `result` `success` dengan `error_code` kosong, atau `rejected` dengan kode tolak Kirim ulang.

**Keadaan sekarang untuk pasien:** gagal cek awal menampilkan "Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>." ("Hubungi petugas klinik." bila nomor bantuan kosong) di Lupa password, dan hasil kirim gagal menampilkan teks yang sama di Verifikasi kode, lewat satu komponen (`resources/js/components/password-reset/otp-delivery-failed-alert.tsx`). Hasil terkirim menampilkan teks netral "Jika nomor terdaftar, kode dikirim lewat WhatsApp." Teks dan perilaku halaman dimiliki [01-auth-account](../01-auth-account/ui.md).

### A. Keadaan sekarang — jawaban penerima laporan di Laravel

| Kasus | Status | Body |
|---|---|---|
| laporan diterima, juga laporan ulang | 204 | kosong, `Cache-Control: no-store` |
| tanda tangan atau waktu tidak ada, salah, basi, tanpa metode dan jalur, atau kunci kosong | 401 | `{ "error_code": "invalid_signature" }` |
| isi tidak sah (§2) | 422 | `{ "error_code": "invalid_event" }` |
| metode selain `POST` | 405 | bawaan Laravel |
| penyimpanan gagal | 500 | bawaan Laravel tanpa rincian di mode non-debug; layanan mengulang laporan |

### B. Rancangan disetujui

- Kode yang ada tetap berlaku; tidak ada rute `retry`.
- Pesan lonceng sambungan, layanan, dan gagal kirim dimiliki [09-notifications](../09-notifications/ui.md).

## 8. Path kode

**Tanggung jawab di lapisan** (pembagian lapisan umum: [02-architecture.md](../../02-architecture.md) §Lapisan route→request→action→model→resource→page)

| Bagian | Tanggung jawab | Tidak boleh |
|---|---|---|
| `whatsapp-service/` | Kirim OTP, kelola koneksi dan QR, antrean pesan, idempotensi `request_id`, jeda per nomor, banyak sesi, callback | Menyimpan data klinis atau isi pesan setelah `accepted_by_client` atau gagal final |
| `app/Integrations/` (klien, hasil, exception) | Memanggil service dengan HMAC dan memetakan jawaban | Menulis log, menulis database, mengulang request (keputusan coba ulang ada di service) |

**Service Node** (`whatsapp-service/`)
```
whatsapp-service/
├── package.json         "type": "module"; script start, typecheck, test
├── tsconfig.json        strict, noEmit, erasableSyntaxOnly
├── Dockerfile           image staging
├── .env.example         PORT, HOST, WHATSAPP_SERVICE_SECRET, WHATSAPP_DB_*, WHATSAPP_CALLBACK_URL (nama dan nilai bawaan tanpa rahasia)
├── .env.staging.example kunci bersama, WHATSAPP_DB_*, dan WHATSAPP_CALLBACK_URL untuk container staging
├── src/
│   ├── server.ts        node:http, routing, konfigurasi saat start, penyalaan dan penghentian pool dan antrean (main)
│   ├── http-routes.ts           pencocokan jalur dinamis
│   ├── queue-routes.ts          rute antrean
│   ├── session-routes.ts        rute sesi per nomor
│   ├── signature.ts     verifikasi dan pembuatan tanda tangan HMAC dengan metode dan jalur
│   ├── callback-config.ts       alamat laporan (WHATSAPP_CALLBACK_URL)
│   ├── signed-post.ts           POST JSON bertanda tangan (dipakai laporan dan pemeriksa)
│   ├── final-reporter.ts        laporan message.final ke aplikasi
│   ├── message-check.ts         pertanyaan message.check ke aplikasi sebelum kirim pemberitahuan
│   ├── whatsapp-connection.ts   Baileys, satu sesi: status koneksi, QR terakhir, reconnect, reset pairing, hapus sesi
│   ├── session-key.ts           kunci sesi main dan branch:<id>
│   ├── session-storage.ts       folder sesi per kunci, pemindahan sesi versi lama, daftar sesi tersimpan
│   ├── session-registry.ts      banyak sesi dalam satu program (main + cabang)
│   ├── mask-phone.ts
│   ├── database.ts      konfigurasi WHATSAPP_DB_*, pool mysql2 (selalu TLS), skema antrean
│   ├── message-policy.ts        jeda, umur OTP, aturan coba ulang
│   ├── message-store.ts         tulis dan ambil pesan antrean (transaksi)
│   ├── message-dispatcher.ts    pengirim antrean per nomor; dinyalakan main() di server.ts
│   └── types/qrcode.d.ts        deklarasi tipe qrcode (hanya toDataURL)
├── test/                *.test.ts dijalankan node --test; support/ pembantu database testing; fixtures/message-check-contract.json kontrak pertanyaan dan jawaban (dibaca test layanan dan test aplikasi)
└── storage/auth/        sesi Baileys (gitignored): storage/auth/<kunci>/ per sesi, arsip storage/auth/<kunci>-logged-out-<waktu>/
```
Arsip sesi versi lama (`storage/auth-logged-out-<waktu>/`, di luar `storage/auth/`) tidak dipindah atau dihapus.

**Laravel**

| Path | Isi |
|---|---|
| `app/Integrations/WhatsappServiceClient.php` | klien HTTP + HMAC |
| `app/Integrations/WhatsappServiceStatus.php`, `WhatsappAccount.php`, `WhatsappMessageStatus.php`, `WhatsappQueuedMessage.php`, `WhatsappServiceUnavailable.php` | hasil dan exception |
| `app/Http/Controllers/Admin/WhatsappQueueController.php`, `app/Http/Requests/Admin/{ShowWhatsappQueueRequest,ManageWhatsappMessageRequest}.php`, `app/Http/Resources/WhatsappFailedMessageResource.php`, `routes/admin.php:78-80` | halaman dan aksi Antrean pesan |
| `app/Actions/Admin/ListWhatsappQueue.php`, `ListFailedWhatsappMessages.php`, `SendWhatsappMessageNow.php`, `ResendAppointmentWhatsapp.php`, `AuditWhatsappMessage.php` | Action Antrean pesan |
| `app/Console/Commands/WhatsappSetupCommand.php` | `app:whatsapp-setup` |
| `app/Actions/Otp/` | `RequestPasswordResetOtp`, `CheckPasswordResetOtpDelivery`, `VerifyPasswordResetOtp`, `ResetPasswordWithToken` (dimiliki [01-auth-account](../01-auth-account/backend.md)) |
| `app/Actions/Admin/ResetWhatsappPairing.php`, `ConnectWhatsappBranch.php`, `DeleteWhatsappSession.php`, `AuditWhatsappSession.php`, `ListWhatsappDeliveries.php` | aksi halaman admin |
| `app/Actions/Whatsapp/CleanWhatsappDeliveryAttempts.php`, `app/Console/Commands/CleanWhatsappDeliveryAttemptsCommand.php`, `routes/console.php:13–14` | pembersihan harian catatan pengiriman menurut masa simpan (§6.A) |
| `app/Actions/Whatsapp/{CheckWhatsappConnections,RecordWhatsappServiceOutage,CloseWhatsappServiceOutage}.php`, `app/Console/Commands/CheckWhatsappConnectionsCommand.php`, `app/Models/WhatsappConnectionAlert.php`, `routes/console.php:16` | Pemeriksaan sambungan dan layanan serta kejadian terbuka (§6.A) |
| `app/Http/Middleware/VerifyWhatsappServiceSignature.php`, `app/Support/WhatsappSignature.php` | pemeriksa dan penghitung tanda tangan laporan |
| `app/Http/Controllers/Internal/WhatsappEventController.php`, `app/Http/Requests/Internal/{WhatsappEventRequest,StoreWhatsappEventRequest,StoreWhatsappCheckRequest}.php`, `app/Actions/Whatsapp/{RecordWhatsappFinalResult,CheckWhatsappMessage}.php`, `app/Support/{AppointmentWhatsappValidity,PatientUninformedRule}.php`, `app/Enums/WhatsappNotSentReason.php`, `routes/internal.php` | penerima laporan `message.final` dan penjawab `message.check` |
| `app/Http/Controllers/Admin/WhatsappConnectionController.php`, `app/Http/Requests/Admin/{ShowWhatsappConnectionRequest,ManageWhatsappSessionRequest}.php`, `app/Policies/WhatsappConnectionPolicy.php` | halaman `admin/whatsapp` dan aksi per sesi ([11-admin-settings](../11-admin-settings/backend.md)) |
| `app/Support/WhatsappStatusData.php`, `app/Support/WhatsappNumberRows.php` | kegagalan per pengirim dalam 24 jam dan baris tabel nomor |
| `app/Http/Resources/WhatsappDeliveryAttemptResource.php` | baris tabel pengiriman |
| `app/Models/WhatsappDeliveryAttempt.php` (scope `failedFinalNotifications`), `app/Enums/WhatsappConnectionState.php`, `WhatsappDeliveryState.php`, `WhatsappMessageKind.php`, `WhatsappResendRejection.php`, `WhatsappSendNowResult.php` | model dan enum |
| `config/services.php:33-40` | url, secret, timeout |
| `lang/id/whatsapp.php`, `lang/id/otp.php` | teks |

Nama variabel (nilai tidak pernah ditulis): Laravel `WHATSAPP_SERVICE_URL`, `WHATSAPP_SERVICE_SECRET` (`.env.example:14-16`, `.env.staging.example:17-20`); service `PORT`, `HOST`, `WHATSAPP_SERVICE_SECRET` (`whatsapp-service/.env.example`), dan `WHATSAPP_DB_HOST`, `WHATSAPP_DB_PORT`, `WHATSAPP_DB_DATABASE`, `WHATSAPP_DB_USERNAME`, `WHATSAPP_DB_PASSWORD` (`whatsapp-service/src/database.ts`, dibaca saat start; contoh di `whatsapp-service/.env.example` dan `whatsapp-service/.env.staging.example`), serta `WHATSAPP_CALLBACK_URL` (`whatsapp-service/src/callback-config.ts`). Tabel lengkap: [07-environments.md](../../07-environments.md) §.env.

**Aturan paket dan kode service**
- `package.json`: `name` `toothfairy-whatsapp-service`, `private`, `type` `module`, `engines.node` `>=24`; script `start` = `node --env-file-if-exists=.env src/server.ts` (fitur bawaan Node, tanpa `dotenv`), `typecheck` = `tsc --noEmit`, `test` = `node --env-file-if-exists=.env --test "test/**/*.test.ts"`.
- Dependensi dikunci tepat (tanpa `^`): `@whiskeysockets/baileys` 7.0.1 (batas `engines` paket itu `node >=20.0.0`, dari `package-lock.json`), `mysql2` 3.26.6, `qrcode` 1.5.4; dev `typescript` 5.9.3, `@types/node` 24.19.2. Kebijakan pin: upgrade lewat keputusan baru dan uji kirim OTP ulang.
- TypeScript dijalankan langsung oleh Node 24 (type stripping, tanpa flag): impor relatif wajib berekstensi `.ts`; tsconfig `strict`, `erasableSyntaxOnly`, `verbatimModuleSyntax`, `rewriteRelativeImportExtensions`, `module` `nodenext`; union string, bukan `enum`.
- `qrcode` tidak membawa tipe: deklarasi lokal `src/types/qrcode.d.ts`, tanpa `@types/qrcode`.
- Gaya kode Node umum: [05-code-style.md](../../05-code-style.md) §5 Node (whatsapp-service); awalan `void` pada `describe` dan `test` ([tests.md](tests.md) §3). `npm run check` di root ikut memeriksa `whatsapp-service/`; CI memasang paket service lebih dulu ([06-testing.md](../../06-testing.md) §CI).
- Instal paket: `npm --prefix whatsapp-service ci --ignore-scripts` (`.github/workflows/tests.yml:91-92`) dan `RUN npm ci --omit=dev --ignore-scripts` (`whatsapp-service/Dockerfile:9`). Tidak ada `whatsapp-service/.npmrc`; `.npmrc` akar berisi satu baris `ignore-scripts=true`. `[VERIFIKASI]` apakah npm membaca `.npmrc` akar saat perintah dijalankan di `whatsapp-service/` (komentar di `tests.yml:88-90` menyatakan tidak; belum diuji).
- Konfigurasi dibaca dari env dan divalidasi saat start; secret kosong, `PORT` di luar 1 sampai 65535, atau `HOST` berformat salah (spasi, skema, port) menolak start (`server.ts:52-86`).
- Image staging: `node:24-slim`, `storage/auth` izin 700 milik `node`, volume bernama `toothfairy_staging-whatsapp-auth` (`whatsapp-service/Dockerfile:2-17`, `docker-compose.staging.yml:96-134`).
- `.gitignore:44-45` dan `.dockerignore:11-12` mengecualikan `whatsapp-service/storage/` dan `node_modules`.
- Hasil uji koneksi nyata (pairing dan kirim dengan ponsel nyata) `[VERIFIKASI]`: dicatat di [07-environments.md](../../07-environments.md) §Lokal; sisa UAT di [08-roadmap-status.md](../../08-roadmap-status.md) §Yang ditunda.
