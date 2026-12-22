# Domain 12 — Service WhatsApp: tests

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: test apa yang membuktikan service WhatsApp, klien Laravel, pengiriman OTP, dan catatan pengiriman; apa yang wajib ada; dan apa yang belum ada. |
| Sumber kebenaran | `whatsapp-service/test/`, `tests/Feature/Integrations/`, `tests/Feature/Otp/PasswordResetOtpMessageTest.php`, `tests/Feature/Admin/Whatsapp*Test.php`, `tests/Feature/Console/WhatsappSetupCommandTest.php`, `tests/Feature/Database/WhatsappDeliveryAttemptsSchemaTest.php`, `tests/Browser/Whatsapp*FlowTest.php`, `resources/js/**/whatsapp*.test.tsx`, `tests/Feature/Notifications/Whatsapp/WhatsappConnectionAlert*Test.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [06-testing.md](../../06-testing.md), [01-auth-account/tests.md](../01-auth-account/tests.md), [11-admin-settings/tests.md](../11-admin-settings/tests.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Cakupan ditulis tanpa jumlah kasus tetap: jumlah cepat usang. Lokasi dan cakupan di bawah ini bersumber dari isi berkas test pada `52c8d6b`. Strategi, level, dan cara menjalankan test: [06-testing.md](../../06-testing.md).

## 1. TC PRD → berkas test

### A. Keadaan sekarang

| TC | Skenario PRD | Level | Berkas test |
|---|---|---|---|
| TC-32 | Baileys disconnected atau WhatsApp logout: retry terbatas; status ditampilkan; fallback bantuan asisten | Feature, Node, Browser, Vitest | `tests/Feature/Otp/PasswordResetOtpDeliveryTest.php` dan `tests/Feature/Polling/PasswordResetOtpDeliveryPollingTest.php` (hasil kirim lewat antrean: terkirim, gagal, antrean menolak, batas 5 dan 60 dtk, anti-enumerasi termasuk panggilan layanan yang sama untuk nomor terdaftar dan tak terdaftar meski nomor utama putus atau pemeriksaan sesi galat setelah permintaan, 404 untuk nomor tak terdaftar menghasilkan `sent`, galat status pesan menghasilkan `sending` sampai 60 dtk lalu `failed`; pemilik [01-auth-account/tests.md](../01-auth-account/tests.md)); `tests/Browser/ForgotPasswordFlowTest.php` dan `resources/js/pages/auth/verify-otp.test.tsx` (teks gagal dan kontak bantuan di Verifikasi kode); `whatsapp-service/test/message-policy.test.ts` dan `message-dispatcher.test.ts` (coba ulang dan kegagalan permanen); `tests/Feature/Admin/WhatsappConnectionTest.php` (status, QR, sambung ulang; pemilik [11-admin-settings/tests.md](../11-admin-settings/tests.md) §2); `whatsapp-service/test/session-routes.test.ts` dan `whatsapp-service/test/whatsapp-connection.test.ts` (status koneksi, reset pairing); `tests/Browser/WhatsappConnectionFlowTest.php` (alur layar) |
| TC-33 | OTP expired, percobaan ke-6, resend terlalu cepat | Feature | `tests/Feature/Otp/PasswordResetOtpTest.php` (milik [01-auth-account/tests.md](../01-auth-account/tests.md)). `message-dispatcher.test.ts` memeriksa OTP kedaluwarsa di antrean |

**ID kebutuhan → berkas test** (kolom "diuji di" di [spec.md](spec.md) §3)

| ID | Dibuktikan oleh |
|---|---|
| OPS-01 | `whatsapp-service/test/server.test.ts`, `whatsapp-service/test/startup.test.ts`, `whatsapp-service/test/signature.test.ts`, `whatsapp-service/test/http-routes.test.ts`, `whatsapp-service/test/callback-config.test.ts`, `whatsapp-service/test/session-routes.test.ts` dan `whatsapp-service/test/queue-routes.test.ts` (tanda tangan terikat metode dan jalur), `tests/Feature/Integrations/WhatsappServiceClientTest.php`, `tests/Feature/Console/WhatsappSetupCommandTest.php` |
| OPS-02 | `session-routes.test.ts` (daftar sesi memuat `account`), `whatsapp-connection.test.ts` (identitas akun), `tests/Feature/Integrations/WhatsappServiceClientAccountTest.php`, `tests/Feature/Admin/WhatsappHealthSummaryTest.php`, `tests/Feature/Admin/WhatsappNumberTableTest.php` (baris tabel nomor), `tests/Feature/Admin/WhatsappSessionAccessTest.php` (hak per nomor), `tests/Feature/Admin/WhatsappSessionActionTest.php` (QR, sambung ulang, hubungkan, hapus sesi) |
| OPS-03 | `tests/Feature/Database/WhatsappDeliveryAttemptsSchemaTest.php`, `tests/Feature/Integrations/WhatsappEventReceiverTest.php`, `tests/Concurrency/ParallelWhatsappEventTest.php`, `tests/Feature/Admin/WhatsappDeliveryKindScopeTest.php`, `tests/Feature/Admin/WhatsappDeliveryListTest.php`; antrean service: `message-policy.test.ts`, `message-store.test.ts`, `message-dispatcher.test.ts`, `database.test.ts`; rute antrean: `queue-routes.test.ts`; laporan hasil: `final-reporter.test.ts` |
| OPS-04 | `whatsapp-connection.test.ts` (reconnect, `loggedOut`, reset pairing), `session-routes.test.ts` (daftar, QR, reset, hapus per sesi), `WhatsappConnectionTest.php`, `WhatsappSessionActionTest.php`, `tests/Browser/WhatsappConnectionFlowTest.php`, `tests/Feature/Notifications/Whatsapp/WhatsappConnectionAlertTest.php`, `WhatsappConnectionAlertLinkTest.php`, `WhatsappConnectionAlertSchemaTest.php` (lonceng sambungan bermasalah dan pulih) |
| OPS-08 | `WhatsappEventReceiverTest.php` (kegagalan tercatat), `WhatsappConnectionTest.php` (galat layanan ditampilkan jujur), `tests/Feature/Otp/PasswordResetOtpTest.php` (cek awal; milik 01) |
| AUTH-10, AUTH-11 (pengiriman) | `PasswordResetOtpMessageTest.php` (kode, nama klinik dan masa berlaku dari konfigurasi), `message-policy.test.ts` (jeda coba ulang), `PasswordResetOtpTest.php` (milik 01) |

**Pemetaan lain**
- Status, nomor tersamar, akun dan kegagalan per pengirim diperiksa di `WhatsappHealthSummaryTest.php`, `WhatsappNumberTableTest.php` dan `resources/js/components/admin/whatsapp-number-table.test.tsx`. Kontrak layanan diuji di `WhatsappServiceClientAccountTest.php` dan `whatsapp-service/test/session-routes.test.ts`.
- Daftar pengiriman berpaginasi dan cari: `WhatsappDeliveryListTest.php`.
- Hak per nomor (Superadmin semua; Admin cabang hanya cabangnya; nomor utama 403; cabang lain atau tidak ada 404; peran lain dan Admin tanpa cabang 403; tamu ke login; setiap penolakan tanpa panggilan service dan tanpa audit; Superadmin yang juga Admin cabang): `WhatsappSessionAccessTest.php`.
- Baris tabel nomor (urutan, lingkup Admin cabang, cabang nonaktif, "Belum diatur", label D-569, nomor tersamar, `last_connected_at`, gagal 24 jam per pengirim dengan batas tepat 24 jam, jumlah query tetap, service tidak terjangkau, kunci ganda dan tak dikenal, whitelist, `no-store`, prop nomor utama dan OTP hanya untuk Superadmin): `WhatsappNumberTableTest.php`.
- Halaman QR per sesi, sambung ulang, hubungkan (termasuk penolakan bila cabang sudah punya sesi dan bila daftar sesi gagal dibaca), hapus sesi, toast dan redirect, audit (termasuk `open_whatsapp_qr`: `success`, `unavailable`, `failed`, dan tanpa audit saat tersambung atau belum diatur) tanpa QR, nomor, URL, atau secret, dan jejak tidak terlihat Admin cabang: `WhatsappSessionActionTest.php`.
- Metode sesi klien (kunci, jalur ter-encode, tanda tangan, kode galat, kunci tidak sah tanpa request, `last_connected_at`): `WhatsappServiceClientTest.php`.
- Enum: `tests/Unit/Enums/WhatsappConnectionStateTest.php`, `tests/Unit/Enums/WhatsappDeliveryStateTest.php` (nilai dan label).

### B. Rancangan disetujui

Pemetaan TC dan ID kebutuhan untuk rancangan ditulis saat tiket. Test yang diharapkan: §3 bagian B. TC-32 akan memerlukan penyesuaian harapan karena coba ulang pindah ke service; TC-33 sudah mengikuti jeda kirim ulang bertahap ([spec.md](spec.md) §4.11).

## 2. Test wajib keamanan/tampilan

### A. Keadaan sekarang — keamanan

| Aturan | Test |
|---|---|
| HMAC berlaku di semua rute service termasuk `GET`; tanpa tanda tangan, tanda tangan salah, secret lain, body diubah, dan timestamp basi ditolak 401 | `whatsapp-service/test/http-routes.test.ts`, `server.test.ts` (body diubah); `signature.test.ts` (karakter diubah, body lain, secret lain, timestamp diubah, secret kosong) |
| Rute dinamis memakai urutan dan tanda tangan yang sama: 404, 405 dengan `Allow`, 413, 401 dengan body sama persis; galat tanpa nilai masukan; log memuat pola jalur saja | `whatsapp-service/test/http-routes.test.ts` |
| Laporan ke aplikasi ditandatangani atas `POST`, jalur dan query yang diterima penerima, dan byte yang dikirim, dihitung ulang penerima palsu dari rumusnya; alamat ber-query ikut query-nya, fragmen tidak | `whatsapp-service/test/final-reporter.test.ts` |
| Tanda tangan `GET /internal/sessions` tidak berlaku untuk reset sesi. Semua rute menolak tanda tangan tanpa metode dan jalur, metode lain, jalur lain atau query lain. Jalur ter-encode ditandatangani persis seperti dikirim. Tiga jalur yang dihapus mendapat 404. Jalur yang cocok dengan pola status pesan mendapat 405 untuk `POST` dan pemeriksaan tanda tangan untuk `GET` | `signature.test.ts`, `http-routes.test.ts`, `session-routes.test.ts`, `queue-routes.test.ts` |
| Vektor tetap bentuk baru dari [backend.md](backend.md) §1 (dihitung dengan `openssl`, dipakai ulang sisi Laravel) | `signature.test.ts` |
| Log rute antrean, rute sesi, dan laporan tanpa isi pesan, kode OTP, nomor lengkap, QR, atau nama akun, juga saat galat database atau jawaban aplikasi memuat nomor | `queue-routes.test.ts`, `session-routes.test.ts`, `final-reporter.test.ts` |
| Batas waktu 300 dtk: tepat 300 diterima, 301 ditolak, ke dua arah | `signature.test.ts` |
| Urutan pemeriksaan: path tak dikenal 404 sebelum signature; method salah 405 dengan `Allow` | `server.test.ts` (kelompok routing) |
| Klien Laravel memanggil rute antrean dan sesi dengan tanda tangan metode dan jalur (`WhatsappSignature::compute`) atas jalur dan byte body persis yang terkirim, `GET` dan reset atas body kosong (berakhir titik), detik perbatasan `1800000000`; hanya memanggil rute antrean dan sesi; signature dihitung ulang di test | `tests/Feature/Integrations/WhatsappServiceClientTest.php` (T1-a sampai T1-e) |
| Pemetaan jawaban klien: `enqueueMessage` (202 `request_id` sama, 503 `queue_unavailable`, 422/400/200 = `unexpected_response`), `messageStatus` (404 = `null`, `state` `sending` dan `attempt` tidak sah ditolak), `sessions`/`status` (kosong, tanpa `main`, `connection` tak dikenal, `account` rusak = tanpa akun), `resetPairing` (keadaan sebenarnya, `key` selain `main` ditolak), `not_configured` tanpa request | `WhatsappServiceClientTest.php` (T1-f sampai T1-j), `WhatsappServiceClientAccountTest.php` |
| Log service tidak memuat isi pesan, nomor lengkap, QR, secret, nomor, JID, atau nama akun WhatsApp | `server.test.ts` (body diubah), `session-routes.test.ts`, `whatsapp-connection.test.ts` (log koneksi dan identitas akun) |
| Penyamaran nomor | `whatsapp-service/test/mask-phone.test.ts`; di sisi Laravel `WhatsappDeliveryListTest.php` (q tidak mencari nomor tujuan; baris hasil cari tetap tersamar) dan `WhatsappConnectionTest.php` (nomor tersamar di tabel) |
| Pesan exception klien, log, dan baris percobaan tidak memuat secret, OTP, isi pesan, atau nomor lengkap, juga untuk metode antrean dan sesi (satu nilai per asersi) | `WhatsappServiceClientTest.php` (termasuk T1-k); `WhatsappEventReceiverTest.php`, `PasswordResetOtpTest.php` |
| Permintaan OTP tidak memasukkan job ke antrean Laravel | `PasswordResetOtpTest.php` |
| Props halaman status tanpa OTP, hash, nomor penuh, `request_id`, id tantangan; enam prop halaman sesuai daftar yang diizinkan | `WhatsappConnectionTest.php`, `WhatsappHealthSummaryTest.php` |
| Membuka status tidak menulis audit atau meminta QR. Permintaan QR dan aksi sesi diaudit tanpa data rahasia. Rute lama mengembalikan 404. | `WhatsappConnectionTest.php`, `WhatsappSessionActionTest.php` |
| Role lain ditolak 403 dan service tidak dihubungi; Superadmin tanpa izin tidak mendapat bypass; tamu, sandi sementara, dan tanpa persetujuan digerbang | `WhatsappConnectionTest.php` (pemilik [11-admin-settings/tests.md](../11-admin-settings/tests.md) §2). Satu test di berkas itu memastikan pemegang izin langsung `whatsapp.manage` tanpa role Superadmin ditolak 403; model hak akses dimiliki [02-access-organization](../02-access-organization/spec.md) |
| Perintah kunci bersama tidak mencetak kunci maupun sandi database; galat tidak membocorkan secret; rollback bila penulisan kedua gagal; pada kunci yang sudah terisi dan sama hanya file service yang berubah, dan `--force` tidak pernah mengganti sandi database yang terisi | `tests/Feature/Console/WhatsappSetupCommandTest.php` |
| Service menolak start bila secret kosong; port dan `HOST` divalidasi; variabel database yang tidak sah atau sandi kosong juga menolak start dengan satu baris `config_invalid` tanpa nilai rahasia; begitu juga alamat laporan (`callback_url_invalid`); memuat `server.ts` tidak memuat Baileys | `server.test.ts` (kelompok konfigurasi saat start dan `HOST`); `whatsapp-service/test/startup.test.ts` (menjalankan proses `node src/server.ts` sungguhan, hanya dengan konfigurasi tidak sah) |
| Klien menolak secret atau URL kosong sebelum request keluar (`not_configured`) | `WhatsappServiceClientTest.php`, `WhatsappConnectionTest.php` |
| Folder sesi izin 700; sesi `loggedOut` dipindah dan tidak dihapus; arsip `<kunci>-logged-out-<waktu>` di folder yang sama | `whatsapp-connection.test.ts` |
| Kunci sesi divalidasi sebelum menjadi nama folder (`branch:0`, `branch:01`, `../main`, `branch:1/../main`, `MAIN`, kosong ditolak) | `whatsapp-service/test/session-key.test.ts` |
| Pemindahan sesi versi lama ke `main/`: isi berkas sama persis, `creds.json` terakhir, dilanjutkan setelah terhenti, tabrakan nama atau gagal pindah tidak mengubah apa pun dan service tidak membuka koneksi | `whatsapp-service/test/session-storage.test.ts` |
| Log sesi memuat `session` = kunci tanpa nomor, JID, atau nama akun; log penutupan `session_deleted` tanpa isi dan nomor lengkap | `session-registry.test.ts`, `message-dispatcher.test.ts` |

**Perilaku terbukti: pengatur waktu reconnect dan pairing ulang** (`generation`). Timer yang sudah terjadwal tidak membuka socket setelah `stop()`, setelah reset pairing, atau setelah reset yang gagal memindah sesi: `whatsapp-service/test/whatsapp-connection.test.ts:370` (stop membatalkan timer), `:590` (timer lama diabaikan setelah reset), `:615` (reset gagal menjadwalkan timer baru, timer lama diabaikan). Dua permintaan reset serentak berbagi satu reset; `stop()` tidak pernah logout; event dari socket lama diabaikan. Setelah hapus sesi, timer dan event socket lama juga diabaikan; hapus sesi dan reset berjalan berurutan tanpa dua socket hidup; reset satu sesi tidak membatalkan timer sesi lain (`whatsapp-connection.test.ts` kelompok "hapus sesi", `session-registry.test.ts` Contoh C).

### A. Keadaan sekarang — tampilan

| Cakupan | Test |
|---|---|
| Tujuh kolom, empat status, nilai kosong dan nol, nomor tersamar, waktu zona klinik, menu dan Hubungkan | `resources/js/components/admin/whatsapp-number-table.test.tsx` |
| QR utama dan cabang, langkah, teks alternatif, kondisi tanpa gambar, alert, penyegaran dan penutupan | `resources/js/components/admin/whatsapp-qr-dialog.test.tsx` |
| Empat konfirmasi per aksi dan jenis nomor, fokus awal dan satu permintaan saat klik ganda | `resources/js/components/admin/whatsapp-session-dialogs.test.tsx` |
| Tabel pengiriman: kolom, nomor tersamar, tone badge per status, keadaan kosong, pencarian dan rentang | `resources/js/components/admin/whatsapp-delivery-table.test.tsx` |
| Judul, waktu pemeriksaan, pengiriman OTP khusus Superadmin, gangguan layanan dan pembukaan QR | `resources/js/pages/admin/whatsapp.test.tsx` |
| Muat ulang, QR, galat, sambung ulang, menu Hapus sesi, fokus keyboard, ukuran QR dan aksi di 390/768/1440 px. Aksi di dalam bingkai untuk nama 40 karakter berspasi pada 768/1024/1280 px dan nama 40 karakter dengan satu kata panjang tanpa spasi pada 1440 px. Aksi sebaris mulai 1280 px. Kata tetap utuh pada judul, nama cabang, nama akun, waktu terakhir tersambung dan catatan “(memakai nomor utama)” dengan data biasa di 768/1024/1440 px. | `tests/Browser/WhatsappConnectionFlowTest.php` |
| Nama panjang tanpa gulir halaman di 390/768/1440, kontras empat badge dan keterangan nomor utama minimal 4,5:1, status berupa teks | `tests/Browser/WhatsappHealthSummaryFlowTest.php` |
| Label status pengiriman tidak memuat "Terkirim" atau "Sampai" | `WhatsappConnectionTest.php`, `tests/Unit/Enums/WhatsappDeliveryStateTest.php` |
| Keadaan kosong tabel mengikuti pembantu bersama: tabel tetap, judul semua kolom, satu baris isi dengan `colSpan` sebanyak kolom | `resources/js/components/ui/empty-table-expectation.ts` dipakai `whatsapp-delivery-table.test.tsx`; aturan umum di [06-testing.md](../../06-testing.md) §Konvensi |
| Daftar pengiriman: paginasi, urutan deterministik (waktu sama diurut `id` turun), pencarian `q` (kode galat, label status), batas `q`, tanpa N+1 | `tests/Feature/Admin/WhatsappDeliveryListTest.php` |

### B. Rancangan disetujui

Pengujian Antrean pesan mengikuti §3.B dan [ui.md](ui.md) §6.

## 3. Pola khusus domain

### A. Keadaan sekarang

**Tidak ada WhatsApp sungguhan di test**
- Laravel: `Http::fake()` dan `Http::preventStrayRequests()` di test klien, permintaan OTP, dan Browser; test tidak pernah menghubungi service nyata.
- Service Node: koneksi Baileys diganti socket palsu lewat `openSocket` yang disuntikkan (`createFakeSocket` di `whatsapp-connection.test.ts` dan `session-registry.test.ts`); server HTTP nyata dijalankan di `127.0.0.1` port 0 dengan koneksi palsu dan jam palsu (`server.test.ts`).
- Tidak diuji: pairing dan kirim pesan dengan ponsel nyata, dan queue worker sungguhan. Itu UAT manual; sisanya di [08-roadmap-status.md](../../08-roadmap-status.md) §Yang ditunda; hasil uji koneksi nyata `[VERIFIKASI]` di [07-environments.md](../../07-environments.md) §Lokal.

**Pola test service Node**
- `node:test` dijalankan dengan `node --env-file-if-exists=.env --test "test/**/*.test.ts"` (script `test` di `whatsapp-service/package.json`); `describe` dan `test` diawali `void` ([05-code-style.md](../../05-code-style.md) §5 Node (whatsapp-service)).
- `signature.test.ts` menguji selisih waktu tepat 300 detik dan 301 detik ke dua arah.

**Antrean service (memakai MySQL sungguhan)**
- Database selalu `toothfairy_whatsapp_testing`, apa pun isi `WHATSAPP_DB_DATABASE`; host, akun, dan sandi dari `WHATSAPP_DB_*`. Variabel yang kosong menggagalkan test dengan pesan jelas, bukan dilewati (`whatsapp-service/test/support/test-database.ts`).
- Berkas test berjalan bersamaan pada satu database: tiap berkas memakai nomor pengirim berawalan acak dan menghapus barisnya sendiri; `message-store.test.ts` dan `message-dispatcher.test.ts` bergiliran lewat `GET_LOCK` karena penutupan pesan `attempted` menyentuh semua baris.
- `database.test.ts`: validasi variabel, kolom dan indeks kedua tabel, pembuatan ulang aman, database tak terjangkau ditolak.
- `database-tls.test.ts`: akun yang belum pernah login sejak MySQL menyala tetap tersambung (keadaan dibuat dengan `ALTER USER CURRENT_USER() IDENTIFIED BY` sandi yang sama lewat sambungan TLS tersendiri, tanpa akun root); sambungan pool memakai TLS (`Ssl_cipher` tidak kosong, `Ssl_version` TLSv1.2 atau lebih baru); server TCP palsu yang tidak menawarkan TLS ditolak dengan `HANDSHAKE_NO_SSL_SUPPORT` dan tidak menerima satu byte pun dari klien (tidak ada sandi terkirim); konfigurasi pool diperiksa langsung (`ssl` berisi `rejectUnauthorized` false dan `minVersion` `TLSv1.2`, tanpa `allowPublicKeyRetrieval`), sehingga menghapus atau menurunkan batas TLS 1.2 menggagalkan test. `http-routes.test.ts` menguji `databaseErrorFields` (kode berpola dicatat, selain itu dihilangkan, pesan tidak pernah ikut); `final-reporter.test.ts`, `message-dispatcher.test.ts`, dan `queue-routes.test.ts` memeriksa `error_code` di log `queue_database_unavailable`.
- `message-policy.test.ts`: jadwal coba ulang OTP dan pemberitahuan, OTP lewat 20 dtk langsung final, jeda 4 dtk.
- `message-store.test.ts`: `request_id` sama (berurutan, serentak, huruf besar) menghasilkan satu pesan dan jawaban pertama; 30 pesan dijadwalkan 0 sampai 116 dtk; OTP didahulukan tetapi tetap lewat jeda; dua pengambilan serentak hanya satu yang mendapat pesan; `enqueue` dan `claimNext` serentak dari nomor berbeda semuanya berhasil (tanpa deadlock); OTP 5 menit ditutup; isi dikosongkan saat final; pesan `attempted` ditutup `send_interrupted`.
- `message-store.test.ts`: `failWaiting` menutup semua `queued` satu nomor (termasuk yang menunggu coba ulang) menjadi `session_deleted` dengan isi kosong; baris `attempted` dan nomor lain tidak berubah; menunggu kunci `sender_slots` nomor itu.
- `message-dispatcher.test.ts`: jam dan koneksi palsu dengan database sungguhan; service mati setelah menyerahkan pesan tidak mengirim dua kali; coba ulang, batas kirim, dan hasil terlambat; nomor lain tetap berjalan saat satu nomor menggantung; database putus; `stop()`; satu log per OTP kedaluwarsa; log tanpa isi pesan dan nomor lengkap. Banyak sesi lewat registry nyata atas folder test: satu cabang terputus dan cabang lain tetap mengirim; nomor tanpa sesi ditutup `session_deleted` dengan satu log `warn` per pesan (menggantikan harapan lama "nomor tanpa sesi diperlakukan terputus"); kiriman gagal setelah sesi dihapus langsung `session_deleted`, kiriman sukses tetap `accepted_by_client`; kasus 20 dtk saat sesi dihapus (hasil gagal, sukses, atau tidak pernah datang); mulai ulang setelah folder dihapus; folder sesi kosong tetap terdaftar dan pesannya tetap menunggu; tidak ada pesan cabang ditutup sebelum daftar sesi dimuat.

**Rute antrean, rute sesi, dan laporan hasil**
- `support/http-client.ts`: server nyata di `127.0.0.1` port 0 dengan koneksi WhatsApp palsu, jam disuntik, dan tanda tangan yang dihitung sendiri; tanda tangan dihitung atas metode dan jalur permintaan itu persis seperti dikirim, kecuali ketika menguji penolakan tanda tangan. Berkas yang membuat pesan `attempted` atau final memegang `GET_LOCK` yang sama dengan test antrean, karena pengirim laporan membaca semua baris.
- `queue-routes.test.ts`: titip dua kali (berurutan, serentak, huruf besar) dijawab sama dan tersimpan sekali, juga setelah pesan terkirim, store dibuat ulang, dan sesinya hilang; tiap kode 400 dan 422; OTP dari cabang ditolak; cabang tanpa sesi tidak menyimpan pesan; status tiap keadaan; daftar antrean urut giliran tanpa isi dan nomor lengkap; "Kirim sekarang" untuk dua pesan setelah jeda 4 dtk dan di belakang OTP; 409 untuk `attempted` dan final; database mati = 503.
- `session-routes.test.ts`: registry palsu; daftar, QR, reset (cabang baru menjawab keadaan sebenarnya), hapus, gagal, dan kunci tidak sah seperti `branch:1/../main`.
- `final-reporter.test.ts`: server penerima palsu; isi persis; tiap jalan final satu laporan; 500, 4xx, pengalihan, batas waktu, sambungan ditolak lalu diterima; jeda 1, 2, 4 sampai 300 dtk; service dimulai ulang; satu laporan gagal tidak menahan yang lain; setelah diterima isi pesan kosong dan nomornya tetap ada; log membedakan status HTTP dari aplikasi yang mati.

**Banyak sesi (folder di `storage/test-<acak>`, socket palsu; `storage/auth` sungguhan tidak disentuh)**
- `session-registry.test.ts`: Contoh C (WhatsApp memutus cabang 3: cabang 3 minta QR, nomor utama dan cabang 5 tetap mengirim; `generation` per sesi); sesi tersimpan dibuka saat mulai termasuk folder kosong, arsip dan nama asing tidak; reset membuat cabang baru, dua reset bersamaan satu socket; hapus cabang, hapus nomor utama (objek koneksi tetap sama), kunci tak dikenal, folder gagal dihapus; `stop()` tanpa logout; urutan daftar; log per sesi.
- Kegagalan sistem berkas dibuat dengan folder induk tanpa izin tulis (`chmod 500`) yang dikembalikan di akhir test, bukan dengan parameter khusus test. Butuh runner bukan root (Mac dan `ubuntu-latest`).
- Penyalaan `main()` dengan konfigurasi sah tidak diuji otomatis (menyambung ke WhatsApp sungguhan); urutan "registry dimuat sebelum dispatcher" dibuktikan lewat test registry dan dispatcher di atas.

**Pola test klien Laravel dan pengiriman OTP**
- Jawaban tak dikenal dan masalah integrasi melempar `WhatsappServiceUnavailable` berkode.
- Test kontrak klien memeriksa nilai konfigurasi batas waktu sambungan 2 detik, status dan antrean 5 detik, serta reset 10 detik.
- Test layar WhatsApp per nomor memalsukan service dengan `Http::fake` (jawaban `GET /internal/sessions` dengan beberapa sesi lewat helper `whatsappSessionsResponse` di `tests/Pest.php`), membekukan waktu dengan `travelTo` untuk hitungan 24 jam, dan membaca toast pada permintaan halaman berikutnya (`hasFlash`); properti audit dibandingkan dengan `toEqual` karena kolom JSON database tidak menjaga urutan kunci.
- `tests/Feature/Otp/PasswordResetOtpMessageTest.php:11–34` memeriksa kode dalam pesan yang masuk antrean, nama klinik dari `config('app.name')` dan masa berlaku dari `config('clinic.otp_valid_minutes')`.
- Test klien dan lapisan Integrations: kontrak klien, hasil, dan exception diuji sebagai satu kelompok di `tests/Feature/Integrations/`.

**Pola test penyalaan service (`startup.test.ts`)**
- Menjalankan `node src/server.ts` sebagai proses anak dengan `spawnSync`, lingkungan anak disusun dari nol (tidak mewarisi `whatsapp-service/.env`), batas waktu 20 dtk. **Hanya konfigurasi tidak sah** yang dijalankan, jadi pemeriksa alamat laporan tidak boleh dilepas saat test ini berjalan: konfigurasi sah akan menyambung ke WhatsApp sungguhan. Yang dipastikan: kode keluar 1, tepat satu baris log JSON `config_invalid` dengan `error_code` yang benar, dan tidak ada nilai kunci maupun sandi di keluaran.
- Yang tidak diuji otomatis: penyambungan setelah konfigurasi lolos (pool, dispatcher, pengirim laporan, penutupan pool saat berhenti, database mati saat service hidup); itu diperiksa manual saat pemasangan karena memerlukan service dan MySQL sungguhan.

**Pola test perintah `app:whatsapp-setup`**
- Fixture dibuat di folder acak `storage/framework/testing/whatsapp-setup-<acak>` (berisi `.env` root, `whatsapp-service/.env`, dan `.env.example` service) sehingga berkas `.env` asli tidak tersentuh; folder dibersihkan setelah test.
- Contoh service di fixture lama tidak memuat baris `WHATSAPP_DB_*`, sehingga test lama tidak berubah; test baru menulis sendiri contoh yang memuat kelima baris. Satu test membaca `whatsapp-service/.env.example` dan `whatsapp-service/.env.staging.example` yang asli dan memastikan kelima baris ada dengan sandi kosong beserta alamat laporannya, supaya contoh yang tidak lengkap ketahuan.
- Kasus yang dicakup: kunci sama di dua file, komentar dan urutan dan akhiran baris (LF atau CRLF) utuh, izin file, pembuatan dari contoh, penolakan kunci lama tanpa `--force`, `--force`, konfirmasi production, baris kunci hilang, file tidak ada, petunjuk `config:clear`, rollback. Tambahan variabel layanan: sandi database acak 64 hex tidak tampil, kunci sama dan sandi kosong hanya mengisi sandi (kunci dan `.env` akar identik), kunci dan sandi terisi ditolak, kunci berbeda ditolak, `--force` tidak mengganti sandi terisi, file lama tanpa baris database (LF, CRLF, tanpa baris baru di akhir), baris yang kurang saja ditambah saat kunci dan sandi terisi, sandi tidak ada di keluaran saat sukses maupun gagal menulis, dan gagal menulis saat hanya sandi diisi membiarkan kedua file utuh. Tambahan alamat laporan: baris `WHATSAPP_CALLBACK_URL` ditambahkan ke file lama tanpa mengubah baris lain (LF, CRLF), dan alamat yang sudah terisi tidak diubah, juga dengan `--force`.

**Skema**
- `WhatsappDeliveryAttemptsSchemaTest.php` mengunci kolom (termasuk `kind`, `sender`, `destination_masked`, dan `otp_challenge_id` boleh kosong), indeks unik `(request_id, attempt_number)`, indeks biasa `created_at`, FK `restrict`, baris tanpa tantangan OTP yang sah dengan nilai bawaan, baris bertantangan yang tetap terlindungi dari penghapusan tantangan, dan `down()` migrasi perluasan yang menolak tanpa mengubah tabel bila ada baris tanpa tantangan ([data.md](data.md) §1 dan §5).

**Pembersihan catatan pengiriman (masa simpan "Pengiriman WhatsApp")**
- `tests/Feature/Admin/CleanWhatsappDeliveryAttemptsTest.php`: waktu dibekukan dengan `travelTo`; catatan dibuat lewat `DB::table` dengan `created_at` tertentu. Kasus: bawaan 1 tahun (tepat 365 hari dipertahankan, lebih satu detik terhapus, keluaran `Catatan pengiriman WhatsApp yang dihapus: 2.`), tabel kosong (0), 2/5/10 tahun (dataset batas), Selamanya tidak menghapus apa pun, nilai tersimpan tak sah (4, teks) dianggap bawaan, jenis `otp` dan `notification` sama-sama, `activity_log`, `otp_challenges`, `notifications`, dan `system_settings` tidak tersentuh, umur dihitung UTC (tidak bergantung zona klinik), jadwal tepat satu event `0 3 * * *` zona klinik tanpa `withoutOverlapping` dan `onOneServer`, jatuh tempo 03:00 WIB dan tidak pada 02:59 atau 03:01, dan jadwal `activitylog:clean` tetap satu event terpisah.
- Penjaga pembersihan audit: `CleanAuditLogsTest.php` memastikan `activitylog:clean --force` tidak menyentuh `whatsapp_delivery_attempts`; `AuditLogTest.php` memastikan filter Jenis log tetap 15 kelompok dan `whatsapp-deliveries` ditolak 422.
- Baris di layar Pengaturan sistem (pemilik layar dan prop: [11-admin-settings/tests.md](../11-admin-settings/tests.md) dan [10-reports-audit/tests.md](../10-reports-audit/tests.md)):
  - `tests/Unit/Support/AuditRetentionTest.php`: `rows()` 16 baris (15 kelompok lalu `whatsapp-deliveries`), `groups()`, `CONFIGURABLE`, dan `LOCKED` tidak berubah, nilai tersimpan sah dibaca dan tak sah dibuang, bawaan 1 tahun dan Selamanya untuk `null`, label "Pengiriman WhatsApp".
  - `tests/Feature/Admin/AuditRetentionPropsTest.php`: prop `auditRetention` berisi 16 baris berurutan, baris ke-16 bawaan 1 tahun, `estimates` dari `whatsapp_delivery_attempts.created_at` (semua jenis, tepat batas tidak dihitung, tabel kosong 0, Selamanya memuat kelima pilihan, catatan aktivitas kelompok `whatsapp` tidak tercampur), jumlah query tetap.
  - `tests/Feature/Admin/AuditRetentionUpdateTest.php`: simpan `whatsapp-deliveries` lewat `PATCH admin/settings/audit-retention`: memperpanjang 1 ke 5 tahun tanpa konfirmasi, memperpendek 2 ke 1 tahun wajib `confirm_shorten`, 3 tahun lalu Selamanya bergantian dengan kunci `auth` (peta menyimpan nilai kedua kunci dengan tipe persis, `null` untuk Selamanya), nilai sama tidak menulis dan tidak diaudit, pilihan di luar daftar 422, menyimpan tidak menghapus catatan; hak hanya Superadmin pemegang `settings.manage` (penolakan peran lain; pemegang izin langsung diuji dengan kelompok `auth`); audit `update_audit_retention`.
  - `tests/Browser/AuditRetentionSettingsTest.php`: baris ke-16 di 390/768/1440 px tanpa scroll horizontal dan dengan keyboard saja.

**Penerima laporan `message.final` (sisi Laravel)**
- `tests/Feature/Integrations/WhatsappEventReceiverTest.php`: laporan sah menyimpan satu catatan (jenis, pengirim, nomor tersamar, status, percobaan, waktu hasil akhir) dan dijawab 204 `no-store`; laporan ganda dan laporan berisi beda untuk (`request_id`, percobaan) yang sama tetap satu catatan pertama; percobaan berbeda menjadi catatan terpisah; semua status akhir dan percobaan 0; laporan terlambat memakai `final_at`; `sender` hanya diperiksa bentuknya; tanda tangan (tanpa header, salah, kunci lain, isi diubah, jalur atau query lain, metode lain, waktu basi, tepat 300 detik diterima, bentuk lama ditolak, kunci kosong, vektor contoh yang sama dengan `whatsapp-service/test/signature.test.ts`, alamat ber-query ditandatangani seperti layanan) dengan satu jawaban 401 `invalid_signature` dan tanda tangan diperiksa sebelum isi; isi tidak sah per kolom dan kolom hilang 422 `invalid_event` tanpa memantulkan nilai; isi pesan dan kolom asing tidak disimpan; nomor lengkap tidak ada di baris, jawaban, dan log, juga saat penyimpanan gagal (500, tidak ada catatan tersimpan); tanpa sesi, cookie, dan CSRF; `GET` 405.
- `tests/Concurrency/ParallelWhatsappEventTest.php` (anak: `tests/Support/post-whatsapp-event.php`): dua laporan yang sama tertahan di baris yang sedang ditulis lalu melihatnya commit, dua laporan mulai bersamaan tanpa baris lebih dulu, dan dua laporan berisi beda untuk kunci yang sama: tetap satu catatan dan dua jawaban 204, tanpa deadlock.
- `tests/Feature/Admin/WhatsappDeliveryKindScopeTest.php`: tabel pengiriman hanya `kind = otp`, hitungan gagal 24 jam mencakup semua jenis dari pengirim yang sama; nomor dari `destination_masked` atau, untuk baris lama, dari tantangan OTP; bentuk baris tabel tidak berubah; pencarian tidak menemukan catatan pemberitahuan; jumlah query tidak tumbuh menurut jumlah baris.
- Jalur nginx staging (`/internal/` dan `/index.php/…` 404 di port web, hanya `= /internal/whatsapp/events` di port laporan) tidak punya test otomatis; diperiksa dengan `nginx -t` dan permintaan nyata saat staging dibangun ulang ([07-environments-docker-staging.md](../../07-environments-docker-staging.md)).

**Tes balapan verifikasi OTP (sudah ada)**
- Dua verifikasi serentak diuji di `tests/Concurrency/ParallelOtpVerificationTest.php` (anak: `tests/Support/attempt-otp-verification.php`). Kuncinya ada di `app/Actions/Otp/VerifyPasswordResetOtp.php:26,31-38`. Isi tes dan pemiliknya: [01-auth-account/tests.md](../01-auth-account/tests.md) (urutan: [spec.md](spec.md) §8 butir 1). Daftar berkas Concurrency lain: [06-testing.md](../../06-testing.md) §Concurrency.

**Peringatan sambungan (butir 12)**

Di `tests/Feature/Notifications/Whatsapp/`, `WhatsappConnectionAlertTest.php`, `WhatsappConnectionAlertLinkTest.php`, `WhatsappConnectionAlertSchemaTest.php` menguji batas tiga menit, satu lonceng per kejadian dan saat pulih, lonceng masalah setelah commit transaksi terluar, penerima, privasi, zona waktu, gangguan layanan, sesi hilang, jadwal, audit, tautan dan skema.

### B. Rancangan disetujui: test yang diharapkan tiket (belum ada)

Urutan mengikuti [spec.md](spec.md) §8. Harapan diambil dari rancangan yang disetujui, bukan dari kode. Test tidak ditulis seolah sudah ada.

| Butir | Test yang diharapkan |
|---|---|
| 1. Tes balapan OTP | sudah ada, pemilik [01-auth-account/tests.md](../01-auth-account/tests.md) |
| 2. Database dan antrean service | sudah ada, lihat bagian A "Antrean service" |
| 3. Multi-sesi | sudah ada, lihat bagian A "Banyak sesi" |
| 4. Kontrak endpoint dan callback | sisi service sudah ada, lihat bagian A "Rute antrean, rute sesi, dan laporan hasil" dan tabel tanda tangan di §2 (bentuk dengan metode dan jalur); Laravel menerima `message.final` sudah ada, lihat bagian A "Penerima laporan"; belum ada: `retry`. `session.state` tidak dipakai |
| 5. Catatan pengiriman diperluas | sudah ada, lihat bagian A "Skema" dan "Penerima laporan" |
| 6. Alur OTP baru | sudah ada (pemilik [01-auth-account/tests.md](../01-auth-account/tests.md)): limiter bertahap 30, 60, 120 dtk dan 5 per jam, anti-enumerasi permintaan awal, kontak bantuan saat cek awal gagal, hasil kirim lewat antrean dan rute cek, anti-enumerasi hasil kirim (dataset nomor terdaftar dan tidak, antrean siap dan tidak), teks gagal dan kontak bantuan pada hasil kirim, permintaan serentak (`tests/Concurrency/ParallelOtpRequestTest.php`), Vitest dan Browser untuk halaman |
| 7. Pemakaian Kontak bantuan dan nomor kontak cabang di pesan | tampil dan kosong; pengaturan, kolom, dan hak isi sudah diuji di 11 dan 02 |
| 8. Pengirim per cabang dan penerima | cabang pendaftaran menentukan pengirim; cabang belum diatur memakai nomor utama; aturan penerima dan nomor sama sekali kirim (aturan penerima milik [01-auth-account](../01-auth-account/spec.md); diuji di [01-auth-account/tests.md](../01-auth-account/tests.md)) |
| 9. Teks pesan dan petunjuk kolom Alasan | diuji di [09-notifications/tests.md](../09-notifications/tests.md) (urutan: [spec.md](spec.md) §8 butir 9) |
| 10. Tabel WhatsApp dan hak Admin cabang | Akses, lingkup, audit, aksi dan tampilan diuji di §1 dan §2.A. `UserAccessManagementTest.php` memastikan Admin cabang hanya menerima nomor cabangnya, tanpa izin `whatsapp.manage`, pengiriman atau filter OTP. |
| 11. Antrean pesan | hitung mundur; "Kirim sekarang" tetap lewat jeda minimal; "Kirim ulang"; Admin cabang tanpa OTP; audit |
| 13. Masa simpan | baris "Pengiriman WhatsApp", bawaan satu tahun, pembersihan jadwal 03:00: sudah ada, lihat bagian A "Pembersihan catatan pengiriman" |
| 14. Setup | `app:whatsapp-setup` dan contoh `.env` untuk variabel database service |

Pemberitahuan jadwal mundur lewat jalur kirim yang sama (butir 2, 8, 12): tidak ada test service tambahan; harapan isi pesan, penerima, dan pilihan petugas ada di [09-notifications/tests.md](../09-notifications/tests.md) §3.2. Tes tampilan dua layar baru ditulis saat tiket butir 10 dan 11. Test tidak pernah menyambung ke WhatsApp sungguhan.
