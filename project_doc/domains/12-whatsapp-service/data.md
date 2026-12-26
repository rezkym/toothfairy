# Domain 12 — Service WhatsApp: data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel apa yang dimiliki domain ini, aturan datanya, dan bagaimana catatan pengiriman WhatsApp disimpan. |
| Sumber kebenaran | `database/migrations/2026_11_13_090001_create_whatsapp_delivery_attempts_table.php`, `database/migrations/2026_12_18_200000_extend_whatsapp_delivery_attempts_table.php`, `database/migrations/2026_12_19_200000_add_created_at_index_to_whatsapp_delivery_attempts_table.php`, `app/Models/WhatsappDeliveryAttempt.php`, `app/Enums/WhatsappMessageKind.php`, `app/Actions/Whatsapp/RecordWhatsappFinalResult.php`, `app/Actions/Whatsapp/CleanWhatsappDeliveryAttempts.php`, `database/factories/WhatsappDeliveryAttemptFactory.php`, `whatsapp-service/src/database.ts`, `whatsapp-service/src/message-store.ts`, `database/migrations/2026_12_19_600000_create_whatsapp_connection_alerts_table.php`, `app/Models/WhatsappConnectionAlert.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [01-auth-account/data.md](../01-auth-account/data.md), [03-data-model.md](../../03-data-model.md), [11-admin-settings/spec.md](../11-admin-settings/spec.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Kode bagian B pekerjaan terpisah (lihat [spec.md](spec.md) §8); bentuk tabel rancangan `[VERIFIKASI saat tiket]`.

## 1. Tabel milik domain

### A. Keadaan sekarang: `whatsapp_delivery_attempts`

Laporan `message.final` dari service ditulis oleh penerima laporan ([backend.md](backend.md) §1): satu baris per pesan final dan nomor percobaan, untuk OTP maupun pemberitahuan, tanpa tantangan OTP (`otp_challenge_id` kosong, `destination_masked` terisi). Bentuk persis dikunci `tests/Feature/Database/WhatsappDeliveryAttemptsSchemaTest.php`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned, auto increment | tidak | - | kunci primer |
| `otp_challenge_id` | bigint unsigned | ya | null | FK ke `otp_challenges.id`, `restrictOnDelete`; kosong untuk laporan layanan |
| `kind` | varchar(20) | tidak | `otp` | jenis pesan: `otp` atau `notification` (`WhatsappMessageKind`) |
| `sender` | varchar(40) | tidak | `main` | kunci sesi pengirim: `main` atau `branch:<id>` ([spec.md](spec.md) §6) |
| `destination_masked` | varchar(20) | ya | null | nomor tujuan tersamar (`0812••••7890`, `PhoneNumber::mask`); kosong pada baris lama, yang nomornya disamarkan dari tantangan OTP saat ditampilkan |
| `request_id` | char(36) (uuid) | tidak | - | sama untuk semua percobaan satu pesan |
| `attempt_number` | tinyint unsigned | tidak | - | laporan layanan memberi jumlah percobaan kirim 0 sampai 255, dan 0 berarti pesan ditutup sebelum sempat dikirim; basis data tidak membatasi sampai 3 |
| `delivery_state` | varchar(30) | tidak | - | nilai `WhatsappDeliveryState` (lihat [spec.md](spec.md) §6) |
| `error_code` | varchar(50) | ya | null | kode galat service atau klien ([backend.md](backend.md) §7); tidak pernah memuat OTP |
| `created_at`, `updated_at` | timestamp | ya | null | `created_at` = waktu hasil akhir menurut layanan (`final_at`, laporan layanan), juga bila laporan datang terlambat; dipakai halaman admin dan hitungan gagal 24 jam. `updated_at` = waktu baris ditulis |

Indeks: kunci primer `id`; unik `(request_id, attempt_number)`; indeks biasa `otp_challenge_id` (otomatis dari FK); indeks biasa `created_at` (`whatsapp_delivery_attempts_created_at_index`, migrasi `2026_12_19_200000_add_created_at_index_to_whatsapp_delivery_attempts_table.php`), karena perkiraan jumlah di layar Pengaturan sistem dan penghapusan harian menurut masa simpan menyaring kolom itu.

Model `App\Models\WhatsappDeliveryAttempt`: `fillable` `otp_challenge_id`, `kind`, `sender`, `destination_masked`, `request_id`, `attempt_number`, `delivery_state`, `error_code`; cast `kind` ke enum `WhatsappMessageKind` dan `delivery_state` ke enum `WhatsappDeliveryState`; relasi `otpChallenge()` (`belongsTo`). Pasangan `OtpChallenge::hasMany` ada di `app/Models/OtpChallenge.php:42`.

Kolom bertipe waktu milik `otp_challenges` (`expires_at`, `verified_at`, `reset_token_expires_at`, `used_at`, beserta cast `datetime`) dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §1; tabel itu hanya ditautkan dari domain ini.

Pembaca data: `app/Actions/Admin/ListWhatsappDeliveries.php` (daftar admin hanya baris `kind = otp`: terbaru dulu, `id` penentu akhir; nomor dari `destination_masked`, atau untuk baris lama dari `otp_challenges.phone` yang disamarkan) dan `WhatsappStatusData::failuresBySender()`: hitungan `failed` dan `connection_disconnected` per kolom `sender` untuk tabel nomor, semua `kind` (OTP dan pemberitahuan), `created_at` ≥ sekarang − 24 jam (batas tepat 24 jam ikut; `created_at` UTC, tidak bergantung zona cabang), tanpa catatan yang `error_code`-nya salah satu kode alasan tidak boleh ([spec.md](spec.md) §4.20; baris tanpa `error_code` tetap dihitung), satu query `GROUP BY sender`; pengirim tanpa catatan gagal bernilai 0 dan cabang yang belum diatur bernilai `null` ([spec.md](spec.md) §7). Daftar pengiriman di layar tetap hanya baris `kind = otp`. Daftar "gagal final" di halaman Antrean pesan dibaca `app/Actions/Admin/ListFailedWhatsappMessages.php` (ikut membaca `error_code` catatan terbaru untuk label "Tidak dikirim"): baris `kind = notification` dengan `delivery_state` `failed` atau `connection_disconnected` yang `request_id`-nya ada di tabel `appointment_whatsapp_messages` dan tidak punya baris `accepted_by_client`, satu baris per `request_id` (catatan terbaru: `created_at` lalu `id`), terbaru dulu, berhalaman; baris yang sama dipakai `ResendAppointmentWhatsapp` untuk syarat "gagal final" ([spec.md](spec.md) §4.19). Job pengirim pemberitahuan menulis satu baris `kind = notification`, `delivery_state = failed` bila layanan menolak antrean ([09-notifications/backend.md](../09-notifications/backend.md) §6.3). Kaitan `request_id` → pendaftaran dan jenis perubahan ada di tabel `appointment_whatsapp_messages` milik [09-notifications/data.md](../09-notifications/data.md) §1.2; tabel itu tidak ikut masa simpan di bawah (D-851).

### A. Keadaan sekarang: `whatsapp_connection_alerts`

Tabel Laravel ini menyimpan keadaan teknis sementara, tanpa data medis atau riwayat. Migrasi `2026_12_19_600000_create_whatsapp_connection_alerts_table.php`, model `WhatsappConnectionAlert`. Action `CheckWhatsappConnections` membuat, memperbarui, dan menghapus kejadian nomor. `RecordWhatsappServiceOutage` membuat dan memperbarui kejadian layanan. `CloseWhatsappServiceOutage` menghapusnya saat layanan pulih.

| Kolom | Tipe | Makna |
|---|---|---|
| `id` | bigint unsigned, PK | ID kejadian |
| `session_key` | varchar(32), unik | `main` untuk nomor utama, `branch:<id>` untuk nomor cabang, atau `service` untuk layanan |
| `problem_since` | timestamp wajib | Untuk nomor, waktu pemeriksaan pertama yang melihat gangguan. Untuk layanan, waktu pemeriksaan pertama yang mengalami galat pembacaan sesuai [spec.md](spec.md) §4.15. Keduanya UTC. |
| `alerted_at` | timestamp nullable | Waktu peringatan, UTC |
| `recipient_ids` | JSON nullable | Daftar ID penerima peringatan untuk pemulihan |
| `created_at`, `updated_at` | timestamp nullable | Waktu pencatatan dan perubahan |

### A. Keadaan sekarang: masa simpan catatan pengiriman

**Masa simpan.** Baris pengaturan masa simpan "Pengiriman WhatsApp" (kunci peta `whatsapp-deliveries` pada `audit_retention`; bawaan satu tahun, pilihan sama dengan masa simpan audit, bukan kelompok terkunci) berlaku untuk tabel ini. Perintah `app:clean-whatsapp-delivery-attempts` (harian 03:00 zona klinik, [backend.md](backend.md) §6.A) menghapus baris, jenis `otp` maupun `notification`, yang `created_at`-nya lebih tua dari N × 365 hari; baris tepat di batas umur dipertahankan, dan Selamanya tidak menghapus apa pun. Catatan pengiriman bukan data medis. Aturan pengaturannya dimiliki [11-admin-settings](../11-admin-settings/spec.md) dan [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4.

### A. Keadaan sekarang: database antrean service

Database terpisah di server MySQL yang sama, satu per lingkungan, dengan akun database sendiri yang hanya berhak pada database itu ([spec.md](spec.md) §4.13). Kredensial hanya di berkas lingkungan service: `WHATSAPP_DB_HOST`, `WHATSAPP_DB_PORT`, `WHATSAPP_DB_DATABASE`, `WHATSAPP_DB_USERNAME`, `WHATSAPP_DB_PASSWORD` ([backend.md](backend.md) §8). Database testing bernama `toothfairy_whatsapp_testing`. Penyambung MySQL: `mysql2` 3.26.6 ([02-architecture.md](../../02-architecture.md) §Stack), pool 5 sambungan, zona `Z` (UTC), `utf8mb4`, selalu lewat TLS (sertifikat bawaan MySQL tanpa pemeriksaan, minimal TLS 1.2; [spec.md](spec.md) §4.13).

Kedua tabel dibuat service sendiri saat tersambung (`CREATE TABLE IF NOT EXISTS`, `ensureSchema` di `whatsapp-service/src/database.ts`), bukan migrasi Laravel. InnoDB, `utf8mb4_unicode_ci`. Bentuk persis dikunci `whatsapp-service/test/database.test.ts`. Semua waktu `datetime(3)` UTC, diisi dari jam service (bukan `NOW()` MySQL).

Keadaan sekarang: antrean ada, teruji, dinyalakan proses service bersama pool database ([spec.md](spec.md) §4.13), dan diisi lewat `POST /internal/messages`; aplikasi memanggil rute itu untuk OTP lupa sandi ([spec.md](spec.md) §4.11), pemberitahuan perubahan pendaftaran juga memakainya lewat `SendAppointmentWhatsapp`, termasuk jadwal mundur ([spec.md](spec.md) §4.13 dan §4.19).

**`outbound_messages`**: satu baris per `request_id` (satu pesan).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned, auto increment | tidak | - | kunci primer; penentu urutan terakhir |
| `request_id` | char(36) | tidak | - | UUID, unik, disimpan huruf kecil; kunci idempotensi |
| `sender` | varchar(40) | tidak | - | kunci sesi pengirim: `main` atau `branch:<id>` |
| `kind` | varchar(20) | tidak | - | `otp` atau `notification` |
| `phone` | varchar(15) | tidak | - | nomor tujuan `62…`; tetap tersimpan setelah pesan final dan dilaporkan |
| `body` | text | ya | null | isi pesan; null sejak `accepted_by_client` atau gagal final |
| `priority_rank` | tinyint unsigned | tidak | 0 | 2 = OTP (didahulukan), 1 = dimajukan petugas ("Kirim sekarang"), 0 = biasa. Ditentukan dari `kind`, bukan dari permintaan |
| `promoted_at` | datetime(3) | ya | null | saat pesan biasa pertama kali dimajukan; penentu urutan antarpesan yang dimajukan. Menekan lagi tidak mengubahnya; selalu null untuk OTP |
| `state` | varchar(30) | tidak | - | `queued`, `attempted`, `accepted_by_client`, `failed`, `connection_disconnected` ([spec.md](spec.md) §6) |
| `attempt` | tinyint unsigned | tidak | 0 | jumlah percobaan yang sudah diambil |
| `first_scheduled_at` | datetime(3) | tidak | - | jadwal di jawaban pertama; tidak pernah berubah |
| `scheduled_at` | datetime(3) | tidak | - | jadwal kirim berikutnya |
| `error_code` | varchar(50) | ya | null | galat terakhir; null bila pesan diterima ([backend.md](backend.md) §7). Pemberitahuan yang ditutup karena aplikasi menjawab tidak boleh dikirim berisi salah satu tujuh kode alasan ([spec.md](spec.md) §6) |
| `created_at` | datetime(3) | tidak | - | waktu masuk antrean; dasar umur OTP 5 menit |
| `final_at` | datetime(3) | ya | null | waktu status final |
| `reported_at` | datetime(3) | ya | null | waktu aplikasi menjawab 2xx atas laporan `message.final`; null = belum diterima |
| `report_attempts` | int unsigned | tidak | 0 | jumlah laporan yang sudah dicoba |
| `report_due_at` | datetime(3) | ya | null | waktu paling awal laporan berikutnya dikirim; null sebelum pesan final |

Indeks: kunci primer `id`; unik `outbound_messages_request_id_unique (request_id)`; `outbound_messages_claim_index (sender, state, priority_rank, promoted_at, scheduled_at, id)` untuk memilih pesan berikutnya; `outbound_messages_report_index (reported_at, report_due_at, id)` untuk mencari laporan yang belum diterima.

**`sender_slots`**: satu baris per nomor pengirim; kunci giliran kirim.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `sender` | varchar(40) | tidak | - | kunci primer; sama dengan `outbound_messages.sender` |
| `next_send_at` | datetime(3) | tidak | - | waktu paling awal pesan berikutnya boleh diambil (kiriman terakhir + 4 dtk) |

Tidak ada FK; isi database ini hanya pesan aktif, jejak idempotensi, status laporan, dan nomor tujuan, jadi ikut cadangan database biasa tanpa tambahan. Baris final tetap tersimpan (tanpa isi pesan) sebagai jejak idempotensi; pembersihannya belum ada.

## 2. Invarian

**A. Keadaan sekarang**
- Maksimal satu kejadian terbuka per sesi. `alerted_at` dan `recipient_ids` kosong sampai peringatan dibuat, lalu diisi bersama. Hapus baris saat pulih atau sesi hilang dari pembacaan sah ([spec.md](spec.md) §4.15).
- Unik `(request_id, attempt_number)`: dua percobaan dengan nomor sama untuk `request_id` yang sama ditolak; `request_id` sama dengan `attempt_number` berbeda boleh.
- `request_id` dibuat sekali per permintaan OTP yang lolos cek awal (UUID, `app/Http/Controllers/Auth/OtpPasswordResetController.php:73`), diteruskan ke antrean layanan, dan sama untuk semua percobaan kirim pesan itu; laporan `message.final` membawa nilai yang sama.
- FK `otp_challenge_id` `restrict`: tantangan yang punya percobaan tidak bisa dihapus; percobaan tidak bisa menunjuk tantangan yang tidak ada. Tidak ada hapus berantai; baris tabel ini dihapus hanya oleh pembersihan menurut masa simpan (butir di bawah).
- Kode OTP, hash OTP, pesan, nomor lengkap, dan secret tidak pernah disimpan di tabel ini maupun di `error_code`. Penerima laporan menyamarkan nomor sebelum menyimpan, jadi nomor lengkap tidak pernah sampai ke penyimpanan, log, atau pesan galat; kolom dan isi pesan yang tidak ada di kontrak laporan tidak disimpan.
- Laporan `message.final` yang sama boleh datang berulang atau serentak: (`request_id`, nomor percobaan) yang sudah ada dijawab seperti laporan pertama (204) dan tetap satu baris. **Laporan akhir layanan adalah sumber kebenaran hanya atas catatan job:** job pengirim menulis catatan `failed` dengan `error_code` `connection_failed` atau `unexpected_response` bila jawaban antrean tidak diketahui (pesan mungkin sudah tersimpan di layanan). Layanan tidak pernah memakai kedua kode itu (`whatsapp-service/src` tidak memuatnya), jadi keduanya penanda pasti "ditulis job, hasil belum diketahui", tanpa kolom baru. **Hanya baris seperti itu** yang diperbarui laporan akhir untuk (`request_id`, nomor percobaan) yang sama: `delivery_state`, `error_code`, `sender`, `destination_masked`, `created_at` = waktu hasil akhir menurut layanan, dan `updated_at`. `otp_challenge_id`, `kind`, `request_id`, dan `attempt_number` tidak pernah berubah. **Semua baris lain tidak pernah diubah laporan apa pun** (`accepted_by_client`, atau `failed` dan `connection_disconnected` dengan kode layanan seperti `send_failed`): laporan ganda, berisi beda, atau terlambat tidak mengubah catatan pertama. Ini bukan "laporan terakhir menang". `unexpected_response` yang job tulis untuk penolakan pasti (4xx) memakai kode yang sama di kolom, sehingga dari kolom tidak dapat dibedakan dan laporan akhir boleh menimpanya juga; itu aman karena pada penolakan pasti pesan tidak tersimpan di layanan, jadi tidak ada laporan akhir untuk `request_id` itu. Kedua kode ditulis di satu tempat (`WhatsappServiceUnavailable::UNCONFIRMED_OUTCOME_CODES`) dan dipakai job (kapan mengulang) dan `RecordWhatsappFinalResult` (kapan memperbarui). Pembaruan dilakukan dalam satu pernyataan database supaya aman saat dua laporan datang serentak. Sebaliknya, job pengirim menulis catatan gagalnya hanya bila belum ada baris hasil apa pun untuk `request_id` itu (untuk jawaban antrean yang tidak diketahui, baru sesudah pengulangan langsung dan pengecekan pada +1 dan +5 menit tidak berhasil, atau pengecekan pertama ditolak pasti), dengan sisipan yang tidak melempar dan tidak menimpa bila baris itu sudah ada. Laporan terlambat tetap dicatat dengan waktu hasil akhir menurut layanan.
- Jenis `otp` dan `notification` hidup berdampingan di tabel ini, tetapi tabel dan hitungan di halaman admin WhatsApp hanya membaca `kind = otp`.
- Satu-satunya kode aplikasi yang menghapus baris tabel ini adalah `app/Actions/Whatsapp/CleanWhatsappDeliveryAttempts.php` (dipanggil `app:clean-whatsapp-delivery-attempts`): hanya baris yang melewati masa simpannya (§1.A, bagian "Masa simpan catatan pengiriman"). Penghapusan data lain di aplikasi tidak menyentuh tabel ini (sesi login lama: `app/Actions/Auth/InvalidateOtherSessions.php:17`; audit log: `app/Actions/Admin/CleanAuditLogs.php:38,62`). Penghapusan permanen hanya boleh untuk data bukan medis.
- Pesan OTP masuk antrean layanan. Penerima `message.final` mencatat hasil akhirnya seperti pemberitahuan.
- `outbound_messages.request_id` unik dan disimpan huruf kecil; `request_id` yang sudah ada (juga setelah service restart, juga dengan nomor atau isi berbeda) tidak mengubah baris dan dijawab dengan `first_scheduled_at` baris pertama.
- `body` null sejak `accepted_by_client` atau status gagal final; dikosongkan dalam `UPDATE` yang sama yang mengisi `final_at`. Selama menunggu coba ulang (`queued`) isi tetap ada.
- Isi yang sudah dikosongkan tidak pernah dipulihkan. "Kirim ulang" tidak membutuhkannya: aplikasi menyusun ulang teks dari data pendaftaran dan mengirimnya sebagai pesan baru dengan `request_id` baru, sehingga satu baris kaitan baru di `appointment_whatsapp_messages` ([09-notifications/data.md](../09-notifications/data.md) §1.2) dan satu baris `outbound_messages` baru; baris pesan lama tidak berubah ([spec.md](spec.md) §4.19).
- Hasil kiriman (`accepted_by_client`, coba ulang, final, kembali ke antrean) hanya ditulis ke baris `attempted`; baris lain ditolak dengan galat.
- Baris `attempted` saat service mulai (hasil kiriman tidak diketahui) ditutup `failed` dengan `send_interrupted` dan tidak dikirim ulang.
- OTP `queued` yang berumur 5 menit atau lebih sejak `created_at` ditutup `failed` dengan `otp_expired` tanpa dikirim.
- Nomor cabang yang tidak punya sesi tidak boleh punya pesan `queued` (keputusan user 17 Des 2026): pesannya ditutup `failed` dengan `session_deleted`, `body` null, dan `final_at` diisi, tanpa dikirim dan **tidak pindah ke nomor utama** (`sender` tidak berubah). Baris `attempted` nomor itu tidak disentuh `failWaiting`; hasilnya ditulis pengirim antrean ([spec.md](spec.md) §4.10).
- `first_scheduled_at` tidak berubah setelah baris dibuat.
- Setiap jalan menuju final (diterima, gagal final, `send_interrupted`, `session_deleted`, `otp_expired`) mengisi `report_due_at` dalam `UPDATE` yang sama, sehingga tidak ada hasil akhir tanpa kewajiban lapor.
- `phone` tidak dikosongkan saat final (keputusan user 17 Des 2026). Nomor hanya ada di baris pesan; tidak ada tabel atau daftar kontak.
- Pemberitahuan tidak pernah menjadi `attempted` tanpa jawaban boleh yang masih berlaku untuk `request_id` itu ([spec.md](spec.md) §4.20): `claimNext` mengambil pemberitahuan hanya bila `request_id`-nya sama dengan jawaban boleh yang diberikan pemanggil, dalam transaksi yang sama dengan pengambilannya. Selama ditanyakan pesan tetap `queued` dengan `attempt` dan `scheduled_at` tidak berubah.
- Pesan yang ditutup karena jawaban tidak boleh hanya berasal dari `queued` (`closeUnsendable`); `attempt` dan `scheduled_at` tidak berubah, `next_send_at` nomor itu tidak berubah (jeda 4 dtk tidak terpakai), dan `body` null, `final_at`, serta `report_due_at` diisi dalam `UPDATE` yang sama dengan `error_code` (kode alasan). Pesan yang sudah bukan `queued` tidak diubah.

**B. Rancangan disetujui**
- Satu `request_id` per (perubahan × nomor tujuan) untuk pemberitahuan.

## 3. Transaksi & locking

**A. Keadaan sekarang**
- Setelah pembacaan berhasil, `CheckWhatsappConnections` memproses tiap sesi dalam satu transaksi sendiri dan mengunci baris gangguan sesi itu dengan `lockForUpdate`. Lonceng ditulis langsung di dalam transaksi yang sama dengan pencatatan peringatan atau penghapusan kejadian yang pulih (pengecualian atas [09-notifications/data.md](../09-notifications/data.md) §3): bila penulisan lonceng gagal, transaksi sesi itu batal dan tanda ikut batal, sehingga peringatan dicoba lagi pada pemeriksaan berikutnya.
- `RecordWhatsappServiceOutage` dan `CloseWhatsappServiceOutage` sama-sama memakai `lockForUpdate` pada kunci `service` dalam transaksi masing-masing. Penulisan lonceng ikut dalam transaksi yang sama dengan pengisian tanda peringatan (`alerted_at` dan `recipient_ids`) atau penghapusan baris layanan. Bila aturan pemulihan mengharuskan hitungan nomor diulang ([spec.md](spec.md) §4.15), transaksi penutupan juga menghapus baris nomor yang `alerted_at`-nya kosong.
- Penerima laporan menulis satu baris dengan satu upsert (`INSERT … ON DUPLICATE KEY UPDATE` yang tidak mengubah apa pun) pada indeks unik (`request_id`, nomor percobaan), tanpa transaksi khusus; pola yang sama dengan [03-data-model.md](../../03-data-model.md) §5. Sisipan biasa yang ditangkap galat duplikatnya tidak dipakai: dua laporan serentak yang tertahan di kunci yang sama dapat saling mengunci (deadlock). Tes balapan: `tests/Concurrency/ParallelWhatsappEventTest.php`.
- `lockForUpdate` pada tantangan OTP (permintaan dan verifikasi) dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §3. Tes balapan verifikasi OTP ada di `tests/Concurrency/ParallelOtpVerificationTest.php` (pemilik [01-auth-account/tests.md](../01-auth-account/tests.md)).

- Database service: setiap `enqueue` dan `claimNext` berjalan dalam satu transaksi yang lebih dulu mengunci baris `sender_slots` milik nomor itu. Baris dibuat sekaligus dikunci dengan satu upsert (`INSERT … ON DUPLICATE KEY UPDATE`), lalu dibaca `FOR UPDATE`; pola ini sama dengan [03-data-model.md](../../03-data-model.md) §5. Karena itu dua pengambilan untuk satu nomor berurutan (hanya satu yang mendapat pesan, jeda 4 dtk tidak terlanggar), sedangkan nomor lain tidak menunggu. Kedua transaksi memakai isolasi `READ COMMITTED` (bukan bawaan MySQL `REPEATABLE READ`): tanpa kunci celah (gap lock), sehingga `enqueue` serentak dari nomor berbeda tidak saling mengunci.
- `enqueue`: dalam kunci itu, `request_id` yang sudah ada dibaca tanpa kunci dan dikembalikan apa adanya; keunikan dijaga indeks unik; dua permintaan serentak dengan `request_id` sama menghasilkan satu baris. `request_id` sama dari nomor pengirim lain ditolak indeks unik dan dijawab dengan baris pertama.
- Jadwal saat masuk: OTP = yang paling akhir dari sekarang dan `next_send_at`; pemberitahuan = yang paling akhir dari sekarang, `next_send_at`, dan jadwal terakhir pesan `queued` nomor itu yang belum pernah dicoba (`attempt = 0`) ditambah 4 dtk. Pesan yang menunggu coba ulang tidak menunda pesan baru.
- `claimNext`: sebelum `next_send_at` tidak mengambil apa pun; OTP kedaluwarsa nomor itu ditutup dulu; lalu satu pesan `queued` dengan `scheduled_at` sudah tiba diambil `FOR UPDATE` dengan urutan `priority_rank` menurun, `promoted_at`, `scheduled_at`, `id`, dari antara OTP dan pemberitahuan yang `request_id`-nya sama dengan argumen jawaban boleh (tanpa argumen itu, `null`, pemberitahuan tidak pernah diambil). Nomor tidak tersambung hanya mengambil OTP. Pesan menjadi `attempted`, `attempt` naik satu, dan hanya bila tersambung `next_send_at` = sekarang + 4 dtk.
- `promote` ("Kirim sekarang"): dalam satu transaksi `READ COMMITTED` yang lebih dulu mengunci baris `sender_slots` nomor itu, hanya baris `queued` yang diubah: `priority_rank` 1 (tetap 2 untuk OTP), `promoted_at` diisi bila masih null, `scheduled_at` = yang paling akhir dari sekarang dan `next_send_at`. `attempt` dan `first_scheduled_at` tidak berubah.
- Daftar antrean satu nomor (`listWaiting`) dibaca tanpa kunci: `attempted` lebih dulu, lalu pesan yang jadwalnya sudah tiba pada giliran berikutnya (yang paling akhir dari sekarang dan `next_send_at`) memakai urutan `claimNext`, lalu sisanya menurut `scheduled_at`. Urutannya satu konstanta bersama (`TURN_ORDER` di `message-store.ts`).
- Laporan hasil: `nextDueReport` membaca satu baris dengan `reported_at` null dan `report_due_at` yang sudah lewat, urut `report_due_at, id`, tanpa kunci (hanya satu pengirim laporan per service); `markReported` mengisi `reported_at`, `postponeReport` mengundurkan `report_due_at`, dan keduanya menambah `report_attempts`.
- `closeUnsendable(requestId, reason, nowMs)`: dalam satu transaksi `READ COMMITTED` yang lebih dulu mengunci baris `sender_slots` nomor pesan itu (hanya mengunci, tidak menulisnya; pola `failWaitingLocked`), pesan dibaca `FOR UPDATE` dan hanya bila masih `queued` diubah dalam satu `UPDATE` (`CLOSE_MESSAGE`) menjadi `failed` dengan `error_code` = kode alasan. Karena kunci yang sama dipegang `claimNext`, penutupan dan pengambilan untuk satu nomor berurutan: pesan yang sudah diambil lebih dulu menjadi `attempted` dan tidak diubah. Hasilnya pesan yang ditutup (tanpa isi) untuk log, atau `null` bila tidak ada yang berubah.
- `nextNotificationToCheck(sender, nowMs, skipRequestIds)` dibaca tanpa kunci dan tidak menulis apa pun: pemberitahuan `queued` dengan `scheduled_at` sudah tiba, bila giliran nomor itu (`next_send_at`) sudah tiba, urut `TURN_ORDER`, tanpa `request_id` di `skipRequestIds`. Bila kepala antrean berubah sebelum pengambilan, `claimNext` tidak mengambil pesan yang belum dijawab.
- `failWaiting(sender, nowMs)`: dalam satu transaksi `READ COMMITTED` yang lebih dulu mengunci baris `sender_slots` nomor itu (sama seperti `enqueue` dan `claimNext`), semua baris `queued` nomor itu dibaca `FOR UPDATE` urut `id` lalu diubah dalam satu `UPDATE` menjadi `failed`, `error_code` `session_deleted`, `body` null, `final_at` = sekarang. Hasilnya daftar pesan yang ditutup (tanpa isi) untuk log per pesan. Baris `attempted` dan baris nomor lain tidak berubah (`failWaitingLocked` di `whatsapp-service/src/message-store.ts`).

## 4. ERD mermaid domain

**A. Keadaan sekarang**

`whatsapp_connection_alerts` berdiri sendiri tanpa foreign key.

```mermaid
erDiagram
    USERS ||--o{ OTP_CHALLENGES : "user_id"
    OTP_CHALLENGES |o--o{ WHATSAPP_DELIVERY_ATTEMPTS : "otp_challenge_id opsional (restrict)"
    WHATSAPP_DELIVERY_ATTEMPTS {
        bigint id PK
        bigint otp_challenge_id FK
        varchar20 kind
        varchar40 sender
        varchar20 destination_masked
        char36 request_id
        tinyint attempt_number
        varchar30 delivery_state
        varchar50 error_code
    }
```
`USERS` dan `OTP_CHALLENGES` dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §4; relasi lintas domain dirujuk di [03-data-model.md](../../03-data-model.md) §ERD ringkas lintas domain. `WHATSAPP_DELIVERY_ATTEMPTS` ada di database aplikasi dan `OUTBOUND_MESSAGES` (di bawah) di database service; keduanya terhubung hanya lewat `request_id` dan laporan `message.final`, bukan FK lintas database.

Database service (terpisah dari database aplikasi):
```mermaid
erDiagram
    SENDER_SLOTS ||--o{ OUTBOUND_MESSAGES : "sender (tanpa FK)"
    SENDER_SLOTS {
        varchar40 sender PK
        datetime3 next_send_at
    }
    OUTBOUND_MESSAGES {
        bigint id PK
        char36 request_id UK
        varchar40 sender
        varchar20 kind
        tinyint priority_rank
        datetime3 promoted_at
        varchar30 state
        tinyint attempt
        datetime3 first_scheduled_at
        datetime3 scheduled_at
        datetime3 report_due_at
        datetime3 reported_at
    }
```

## 5. Seeder/factory terkait

**A. Keadaan sekarang**
- `WhatsappDeliveryAttemptFactory` (`database/factories/WhatsappDeliveryAttemptFactory.php`): `otp_challenge_id` dari `OtpChallenge::factory()`, `kind` `otp`, `sender` `main`, `destination_masked` kosong (bentuk baris lama), `request_id` UUID acak, `attempt_number` 1, `delivery_state` `queued`, `error_code` null. Baris dari laporan layanan dibuat test dengan `otp_challenge_id` null dan `destination_masked` terisi. `OtpChallengeFactory` dimiliki [01-auth-account/data.md](../01-auth-account/data.md) §5.
- Tidak ada seeder untuk tabel ini. Nomor fixture seeder demo dan uji bukan tujuan WhatsApp (`database/seeders/DemoDataSeeder.php:21`, `database/seeders/NearNow/NearNowTestPatients.php:22`).
- Migrasi: `2026_11_13_090000_create_otp_challenges_table.php` (01), `2026_11_13_090001_create_whatsapp_delivery_attempts_table.php`, lalu `2026_12_18_200000_extend_whatsapp_delivery_attempts_table.php` (kolom `kind`, `sender`, `destination_masked`, dan `otp_challenge_id` boleh kosong). `down()` migrasi terakhir menolak dengan galat jelas bila masih ada baris tanpa `otp_challenge_id`, karena kolom itu tidak dapat dikembalikan menjadi wajib.
- Migrasi `2026_12_19_600000_create_whatsapp_connection_alerts_table.php` membuat tabel kejadian sambungan dan layanan tanpa factory dan seeder.

- Database service tidak punya seeder atau factory; test membuat baris lewat `enqueue` dengan nomor pengirim berawalan acak per berkas dan menghapus barisnya sendiri (`whatsapp-service/test/support/test-database.ts`).
