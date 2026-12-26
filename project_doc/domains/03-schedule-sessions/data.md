# Data jadwal dan sesi

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan tabel, invarian, penguncian, dan fixture jadwal serta sesi. |
| Sumber kebenaran | `database/migrations/`, `app/Models/{PracticeSchedule,ScheduleException,AppointmentSession,SessionDelayHistory}.php`, `app/Actions/Schedules/`, `app/Actions/Queue/{SaveSessionDelay,RemoveSessionDelay,EndServedSessionDelay}.php`, `database/seeders/NearNow/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Aturan bisnis](spec.md), [Backend](backend.md), [Model data umum](../../03-data-model.md) |

## 1. Tabel milik domain

Semua tabel memakai `id` BIGINT UNSIGNED auto-increment sebagai PK, dan selain `session_delay_histories` memakai `created_at`, `updated_at` TIMESTAMP nullable. Kolom lain wajib dan tanpa nilai bawaan kecuali disebut. Aksi hapus FK ditulis pada masing-masing tabel. Zona penyimpanan lintas domain dijelaskan di [Model data umum](../../03-data-model.md#1-aturan-db-umum).

### practice_schedules

Migrasi `2026_11_09_070000_create_practice_schedules_table.php`.

| Kolom | Tipe / aturan penyimpanan |
|---|---|
| `doctor_id`, `branch_id` | BIGINT UNSIGNED, FK `doctors.id` dan `branches.id` dengan RESTRICT. |
| `day_of_week` | TINYINT UNSIGNED, ISO 1–7. |
| `start_time`, `end_time` | TIME, jam lokal cabang. |
| `session_duration_minutes`, `default_capacity` | SMALLINT UNSIGNED. |
| `is_active` | BOOLEAN, bawaan true. |

Indeks `(doctor_id, branch_id, is_active)` dan indeks FK yang diperlukan.

### schedule_exceptions

Migrasi `2026_11_09_070001_create_schedule_exceptions_table.php`.

| Kolom | Tipe / aturan penyimpanan |
|---|---|
| `doctor_id`, `branch_id` | BIGINT UNSIGNED, FK `doctors.id` dan `branches.id` dengan RESTRICT. |
| `date` | DATE, tanggal lokal cabang. |
| `reason` | VARCHAR(255), nullable. |
| `created_by_user_id` | BIGINT UNSIGNED, FK `users.id` dengan RESTRICT. |

Unik `(doctor_id, branch_id, date)` dan indeks FK yang diperlukan.

### appointment_sessions

Migrasi `2026_11_09_070002_create_appointment_sessions_table.php`, `2026_11_09_080002_add_current_appointment_foreign_key_to_appointment_sessions_table.php`, `2026_12_16_100000_add_issued_slot_to_appointment_sessions_table.php`, `2026_12_17_140000_add_attention_reason_to_appointment_sessions_table.php`, dan `2026_12_18_100000_add_delay_and_actual_start_to_appointment_sessions_table.php`.

| Kolom | Tipe / aturan penyimpanan |
|---|---|
| `doctor_id`, `branch_id` | BIGINT UNSIGNED, FK `doctors.id` dan `branches.id` dengan RESTRICT. |
| `practice_schedule_id` | BIGINT UNSIGNED nullable, FK `practice_schedules.id` dengan RESTRICT. Kosong untuk sesi manual. |
| `starts_at`, `ends_at` | DATETIME dalam UTC, cast `datetime` pada model. |
| `issued_starts_at`, `issued_ends_at` | DATETIME nullable dalam UTC, cast `datetime`. Ingatan slot: jam mulai dan selesai saat sesi terbit dari jadwalnya. Terisi bersama atau kosong bersama; kosong untuk sesi manual. Hanya ditulis saat sesi terbit (generator, seeder uji, factory), tidak pernah diubah `SaveSession`, dan tidak dikirim ke frontend maupun audit. |
| `active_starts_at` | DATETIME nullable, kolom turunan (virtual): sama dengan `starts_at`, atau kosong bila `state` = `cancelled`. Hanya untuk penjaga unik; tidak ditulis aplikasi. |
| `capacity` | SMALLINT UNSIGNED. |
| `state` | VARCHAR(20), bawaan `open`, cast [`SessionState`](spec.md#6-istilah--enum). |
| `attention_reason` | VARCHAR(255) nullable, cast [`SessionAttentionReason`](spec.md#6-istilah--enum). Penanda sesi berpasien yang tidak lagi sesuai jadwal atau jam buka; kosong berarti tidak ada penanda. Ditulis `ReconcileAffectedSessions` (dipasang dan dikosongkan tanpa menaikkan `queue_version`) dan `SaveSession` (dikosongkan, atau diganti pengecualian dokter, saat jam atau tanggal sesi digeser; `queue_version` naik oleh geser itu sendiri). Dikosongkan bila sesinya beres: digeser petugas atau penyebabnya dibatalkan (D-670, D-671, D-672); tanpa catatan aktivitas tersendiri. Dibaca `NeedsAttentionSessions` (saringan `whereNotNull`, kartu “perlu ditangani”) dan dikirim ke frontend oleh `NeedsAttentionResource` sebagai `reason` dan `reason_label`. Tanpa indeks: migrasi hanya menambah kolom, dan query kartu dibatasi lingkup praktik pemegang izin serta paling banyak lima baris. |
| `current_appointment_id` | BIGINT UNSIGNED nullable, FK `appointments.id` dengan SET NULL. Penjelasan pemasangan [FK sirkular](../../03-data-model.md#4-fk-sirkular). |
| `queue_version` | INT UNSIGNED, bawaan 0. |
| `actual_started_at` | DATETIME nullable dalam UTC, cast `datetime`. [Jam mulai praktik sebenarnya](spec.md#6-istilah--enum): sama dengan `visits.started_at` Panggil pertama pada sesi itu. Kosong selama belum ada pasien yang dipanggil; diisi `StartAppointmentService` milik [Antrean](../05-queue/backend.md#3-action) dan tidak diubah sesudahnya. Sesi yang sudah berjalan sebelum kolom ini ada tidak diisi. |
| `delay_minutes` | SMALLINT UNSIGNED nullable. Menit jadwal mundur; kosong berarti tidak ada penanda. |
| `delay_reason` | VARCHAR(40) nullable, cast [`SessionDelayReason`](spec.md#6-istilah--enum). |
| `delay_note` | VARCHAR(255) nullable. Catatan; hanya terisi untuk alasan “Lainnya”. |
| `delay_set_at` | DATETIME nullable dalam UTC, cast `datetime`. Waktu simpanan terakhir. |
| `delay_set_by_user_id` | BIGINT UNSIGNED nullable, FK `users.id` dengan RESTRICT. Pelaku simpanan terakhir. |

Dua indeks unik:

- `(doctor_id, active_starts_at)`: seorang dokter tidak bisa punya dua sesi berjam mulai sama, lintas cabang, kecuali salah satunya Dibatalkan.
- `(issued_starts_at, issued_ends_at, practice_schedule_id)`: satu slot jadwal hanya diingat satu sesi. Sesi manual tidak dibatasi karena ingatannya kosong. `practice_schedule_id` di urutan akhir agar indeks FK-nya tetap ada dan migrasi dapat dibalik.

Indeks `(doctor_id, starts_at)` mendukung query per dokter; `(branch_id, starts_at)` dan `(doctor_id, branch_id, starts_at, state)` mendukung query daftar. Ada indeks FK yang diperlukan, termasuk `delay_set_by_user_id`. Kolom jadwal mundur lain tanpa indeks karena selalu dibaca bersama sesinya.

Sesi hasil jadwal yang sudah ada sebelum migrasi ingatan slot diisi dari jam tersimpannya dan tidak ditelusuri ke audit, karena masih tahap pengembangan dan basis data diisi ulang ([§5](#pengisian-ulang-dan-kepatuhan-seeder)). Akibatnya sesi lama yang sudah digeser mengingat jam barunya, sehingga slot asalnya dapat terbit sekali lagi. Pembalikan migrasi berhenti dengan galat sebelum mengubah skema bila seorang dokter punya dua sesi berjam mulai sama.

`appointments` dimiliki [Pendaftaran](../04-booking/data.md), dokter/cabang dan kolom toleransi dimiliki [Organisasi](../02-access-organization/data.md), dan `branch_session_quotas` dimiliki [Pengaturan sistem](../11-admin-settings/data.md#a-keadaan-sekarang-branch_session_quotas).

### Jadwal mundur dan jam mulai praktik sebenarnya

Aturan ada di [Spec: Jadwal mundur](spec.md#jadwal-mundur) dan istilahnya di [Spec §6](spec.md#6-istilah--enum).

**Penanda aktif** disimpan di lima kolom `delay_*` pada [`appointment_sessions`](#appointment_sessions), satu penanda per sesi. Kelimanya diisi dan dikosongkan bersama, tidak masuk `#[Fillable]`, dan tidak ikut bentuk sesi di catatan aktivitas (`auditValues`). Kolom yang terisi belum tentu aktif: penentunya satu, `AppointmentSession::activeDelayMinutes`, dan semua pembaca memakainya. Penanda aktif bila semua syarat ini terpenuhi:

- `delay_minutes` terisi dan `state` bukan `cancelled`;
- sesi punya pendaftaran Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa (`AppointmentSession::UNSERVED_STATUSES`);
- saat dibaca masih di dalam [hari sesi](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan);
- `delay_set_at` tidak sebelum awal hari sesi yang sekarang, sehingga sesi yang digeser ke hari lain tidak membawa penanda.

### session_delay_histories

Riwayat jadwal mundur. Migrasi `2026_12_18_100100_create_session_delay_histories_table.php`.

| Kolom | Tipe / aturan penyimpanan |
|---|---|
| `id` | BIGINT UNSIGNED (PK). |
| `appointment_session_id` | BIGINT UNSIGNED, FK `appointment_sessions.id` dengan RESTRICT. |
| `action` | VARCHAR(20), cast [`SessionDelayAction`](spec.md#6-istilah--enum): `set`, `changed`, atau `removed`. |
| `old_minutes` | SMALLINT UNSIGNED nullable. Menit penanda aktif sebelum perubahan; kosong pada `set`. |
| `new_minutes` | SMALLINT UNSIGNED nullable. Menit sesudah perubahan; kosong pada `removed`. |
| `reason`, `note` | VARCHAR(40) nullable (cast `SessionDelayReason`) dan VARCHAR(255) nullable. Isi yang disimpan; pada `removed`, alasan dan catatan yang dihapus. |
| `actor_user_id` | BIGINT UNSIGNED, FK `users.id` dengan RESTRICT. |
| `applied_to_following_sessions` | BOOLEAN. Benar pada semua baris dari satu simpanan yang centang “Terapkan juga ke sesi berikutnya”-nya dipilih, termasuk baris sesi asal. Nilainya mencatat pilihan petugas, bukan bukti bahwa ada sesi lain yang ikut tersimpan. Selalu salah pada `removed`. |
| `created_at` | TIMESTAMP. Tanpa `updated_at` karena baris tidak pernah diubah. |

Aturan pada tabel riwayat:
- Satu baris per sesi untuk setiap pasang, ubah, dan hapus, juga saat satu simpanan diterapkan ke beberapa sesi. Baris tidak diubah dan tidak dihapus permanen. Penanda yang hilang sendiri tidak menulis baris dan tidak menghapus riwayatnya.
- Laporan menghitung langsung per `appointment_session_id` ([Laporan dan audit](../10-reports-audit/spec.md)): sesi yang pernah ditandai adalah jumlah `appointment_session_id` yang berbeda, dan angka terbesar satu sesi adalah `MAX(new_minutes)` miliknya. Contoh: dipasang 20 lalu diubah 40 menghasilkan 40.
- Riwayat ini data domain sesi, bukan catatan aktivitas: tidak termasuk kelompok audit, tidak punya baris masa simpan, dan tidak ikut pembersihan otomatis catatan aktivitas ([Keamanan: Audit](../../04-security-privacy.md#kelompok-dan-masa-simpan)). Penghapusannya kelak hanya mengikuti kebijakan retensi data nyata ([OQ-10](../../09-open-items.md#oq-10)).
- Tidak ada pengolahan atau perkiraan otomatis dari data ini. Data lain tetap dipakai apa adanya: `appointments.checked_in_at`, `visits.started_at` dan `visits.finished_at`, serta peristiwa status pendaftaran dengan `occurred_at` ([Pendaftaran](../04-booking/data.md), [Rekam klinis](../06-clinical-records/data.md)).

## 2. Invarian

- Pengecualian berlaku untuk dokter, cabang, dan tanggal lokal. Jadwal yang diedit atau dinonaktifkan tidak menghapus jadwal historis, sesi terbit, maupun pendaftar.
- Aturan bentrok berlaku di [semua jalur](spec.md#jadwal-dan-penerbitan). Ubah kedua interval ke UTC. Gunakan interval setengah terbuka `[mulai, selesai)`. Sesi dokter yang sama bentrok bila `mulaiA < selesaiB && mulaiB < selesaiA`. Tepat bersambung diperbolehkan. Jadwal mingguan diperiksa per slot pada tiap tanggal sampai batas pemesanan. Pemeriksaan dan simpan memakai satu transaksi dengan kunci dokter. Rumus ini juga dipakai tiga aturan lain, yang menautkan ke sini dan tidak mengulangnya: [peringatan asisten dua cabang](spec.md#asisten-dan-sesi-di-dua-cabang), [pasien terdaftar yang digeser](spec.md#perubahan-sesi-dan-pasien-terdampak), dan [satu pasien satu waktu](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan).
- Dalam kode, rumus irisan ada di dua tempat saja: `App\Support\OverlappingSessionTime` untuk query SQL (bentrok dokter dan bentrok pasien) dan `App\Support\OccupiedTimes` untuk slot lawan slot di memori. Slot jadwal dibentuk hanya oleh `App\Support\PracticeScheduleSlots`, dipakai generator dan pemeriksa bentrok; syarat “belum mulai” juga ada di sana, dan syarat “sudah pernah terbit” hanya ada di `App\Support\DoctorStoredSessions::hasIssued` (juga lewat `unissuedSlots` dan `pendingSlots`, yang dipakai pemeriksa bentrok dokter dan peringatan asisten). Pemeriksaan jam mulai yang sama (`sessions.duplicate`) dan pemeriksaan irisan sama-sama mengabaikan sesi Dibatalkan.
- Setiap sesi berada seluruhnya di dalam jam buka cabang pada tanggal lokal sesi itu. Jam mulai dan selesai sesi diubah ke zona cabang lalu dibandingkan dengan jam buka hari itu, termasuk pengecualian tanggal. Tabel jam buka sudah ada dan dimiliki [Organisasi](../02-access-organization/data.md#110-jam-buka-cabang); tabel ini tidak menyimpan jam buka. Hari tanpa baris jam buka berarti tutup, dan cabang tanpa baris jam buka sama sekali berstatus “belum diatur” sehingga sesi baru ditolak sampai jam buka diisi. Sesi manual paling jauh 12 bulan ke depan. Rumus tunggalnya (`BranchOpening::contains`): jam lokal `[mulai, selesai)` berada di dalam `[buka, tutup]`, yaitu `buka <= mulai` dan `selesai <= tutup` (tepat sampai jam tutup boleh), dengan selesai sesudah mulai pada hari yang sama; jam yang melewati tengah malam tidak pernah di dalam jam buka. Jam buka tanggal itu setelah pengecualian dibaca `BranchOpeningHours::forDate` (satu tanggal) atau `forLoadedDate` (banyak tanggal dari relasi `openingHours` dan `openingExceptions` yang dimuat sekali, jumlah query tetap); jadwal mingguan memakai jam buka mingguan hari itu saja (`weeklyForDay`, D-674). Slot jadwal yang tidak di dalam jam buka tidak akan terbit dan tidak dihitung sebagai pembanding bentrok: `PracticeScheduleSlots` menyaringnya sehingga generator, pemeriksa bentrok, dan peringatan asisten memakai satu definisi. Aturan lengkap, termasuk pembatalan sesi kosong saat jam buka menyempit, ada di [Spec](spec.md#jam-buka-cabang-dan-horizon-sesi). Penolakan jadwal, sesi, onboarding, geser, buka kembali, status “belum diatur”, horizon 12 bulan sesi manual, dan penyaringan generator sudah ada di aplikasi (D-674..D-680); pembatalan sesi kosong dan penandaan sesi berpasien saat jam buka menyempit juga sudah ada (`ChangeBranchOpening` dan `ReconcileAffectedSessions`, D-682..D-684).
- Lama sesi (D-647): `session_duration_minutes` jadwal tidak melebihi menit antara `start_time` dan `end_time` jadwal itu, dan sesi di luar blok jadwal aktif dokter itu di cabang itu pada hari lokal yang sama tidak lebih lama dari jam buka cabang pada tanggal lokalnya. Tidak ada kolom baru; batasnya dihitung saat simpan ([Spec](spec.md#jadwal-dan-penerbitan)).
- Generator mengingat slot yang pernah terbit lewat `issued_starts_at` dan `issued_ends_at`: slot tidak diterbitkan bila ada sesi jadwal itu, apa pun statusnya, dengan ingatan jam mulai dan selesai yang sama, walau `starts_at` sesinya sudah berubah. Pembacaan ingatan mencakup sesi yang jamnya sudah selesai selama slot asalnya belum selesai, misalnya sesi 21 Desember yang dimajukan ke 17 Desember. Slot yang dibatalkan tetap diingat, sehingga tidak terbit lagi walau pola dikembalikan; sesi manual pada jam yang sama tetap boleh dibuat. Aturan ada di [Spec](spec.md#slot-terbit-dan-penerbitan-ulang) dan [Spec](spec.md#perubahan-pola-jadwal-mingguan).
- Pembatalan sesi kosong karena perubahan pola jadwal, penonaktifan jadwal, pengecualian, atau jam buka yang menyempit mengubah status menjadi Dibatalkan dan tidak menghapus baris, sehingga tidak ada hapus permanen. Sesi itu tetap terkait jadwal asalnya. Sesi berpasien berarti punya pendaftaran yang memakai kuota ([Spec](spec.md#perubahan-pola-jadwal-mingguan)); sesi itu tidak diubah otomatis.
- Zona cabang menentukan jam lokal sesi dan hanya boleh diubah bila cabang belum punya sesi mendatang. Aturan data cabang dimiliki [Organisasi](../02-access-organization/spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik); dampaknya di [Spec](spec.md#zona-waktu-cabang-dan-jam-sesi).
- Satu sesi paling banyak punya satu jadwal mundur aktif. Jadwal mundur hanya ada pada sesi yang tidak Dibatalkan, hanya dipasang pada hari sesi, dan hanya bila sesi punya pendaftaran Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa ([Spec](spec.md#jadwal-mundur); definisi hari sesi di [Antrean](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan)). Jadwal mundur tidak mengubah `starts_at`, `ends_at`, `capacity`, maupun `state`. Jam mulai praktik sebenarnya diisi satu kali oleh panggil pertama pada sesi itu.
- Dua sesi berbeda dokter dapat berlangsung bersamaan. Pada jalur manual, perubahan kuota saja dapat dilakukan pada sesi yang sudah mempunyai bentrok lama, dengan syarat validasi kuota terpenuhi.
- Sesi baru dimulai dengan `queue_version = 0` dan pointer kosong. Perubahan sesi oleh `SaveSession` menaikkan versi sekali saat ada perubahan. Aksi antrean dan pointer dimiliki [Antrean](../05-queue/data.md).
- Daftar terdampak diturunkan dari audit, tidak disimpan di tabel tersendiri: ID pada audit `update_session` yang pendaftarannya masih memakai kuota, ditambah pendaftaran Dibatalkan yang punya audit `cancel_appointment` ber-`method` `session_cancelled` dan `appointment_session_id` sesi itu. Keduanya hanya bila pendaftaran masih terkait sesi tersebut, dan ikut masa simpan audit ([Laporan dan audit](../10-reports-audit/spec.md)). Lihat [kontrak Resource](backend.md#5-resource--props-inertia) dan [aturan](spec.md#perubahan-sesi-dan-pasien-terdampak).

## 3. Transaksi & locking

Kirim jadwal mundur membaca id sesi riwayat dan mencocokkan dokter sebelum transaksi. Di dalam transaksi, kunci bersama dokter lalu kunci tulis seluruh sesi terkait termasuk sesi asal dalam satu kueri urut id. Baru sesudah itu baca relasi, sisa pasien, riwayat, hak, pendaftaran dan kaitan pesan. Dengan demikian Kirim yang menunggu melihat hasil Kirim atau perubahan antrean sebelumnya. Lihat [alur pemberitahuan](../09-notifications/backend.md#63-pemberitahuan-whatsapp-perubahan-pendaftaran).

- `SaveSession` membaca identitas dokter dan cabang yang tetap di luar transaksi. Query pertama di transaksi mengunci dokter dengan `lockForUpdate`, lalu mengunci baris `branches` cabang sesi itu dengan kunci bersama (`sharedLock`), lalu mengunci sesi yang ada. Setelah otorisasi ulang, Action menguji aturan waktu, kapasitas, dan bentrok, menyimpan versi, serta menulis audit dalam transaksi. Bila perubahan kosong, Action mengembalikan model tanpa simpan, audit atau kenaikan versi. Pelanggaran indeks unik dipetakan ke galat `start_time`.
- Geser jam atau tanggal sesi mengunci juga baris pasien yang berjalan di sesi itu (urut id) sesudah kunci dokter dan sesi dan sebelum bacaan biasa mana pun, supaya pendaftaran paralel pasien yang sama ke sesi lain berurutan dengan geseran (D-631). Alasannya snapshot REPEATABLE READ: bacaan biasa sebelum menunggu kunci pasien tidak melihat pendaftaran yang baru di-commit. Id pasien dibaca sebelum transaksi karena bacaan mengunci pada `appointments` menahan gap lock yang menimbulkan deadlock dengan INSERT pendaftaran. Pemeriksaan: `EnsureNoOverlappingAppointment` ([Pendaftaran](../04-booking/data.md#3-transaksi--locking)).
- Membatalkan sesi memakai urutan kunci yang sama (dokter, cabang dengan kunci bersama, sesi, baris pasien yang berjalan), lalu membaca pasien Sedang Diperiksa dan pendaftaran yang akan dibatalkan sesudah semua kunci didapat. Panggil dan pendaftaran baru juga mengunci sesi lebih dulu, sehingga yang datang belakangan melihat hasil yang pertama: sesi Dibatalkan tidak pernah memuat pendaftaran yang masih berjalan. Pembatalan pendaftaran, event, audit, dan perubahan sesi berada dalam satu transaksi ([Pendaftaran](../04-booking/data.md#3-transaksi--locking)).
- `SavePracticeSchedule` serta `SaveScheduleException` membaca identitas dokter dan cabang di luar transaksi, mengunci dokter sebagai query pertama, lalu baris `branches` cabangnya dengan kunci bersama, lalu mengunci baris yang ada untuk PATCH. Jumlah query pemeriksaan bentrok tetap, tidak bergantung pada jumlah tanggal atau slot. Mutasi serta audit atomik. Pembuatan pengecualian dilindungi juga oleh indeks unik gabungan. Onboarding membungkus konfigurasi dalam [transaksi milik Organisasi](../02-access-organization/backend.md), yang mengunci dokter, lalu cabang dengan kunci bersama, lalu `doctor_branches`, lalu penugasan.
- Batal pendaftaran, ubah jadwal, dan setujui pengganti yang punya pendaftaran asal mengunci dokter dan cabang sesinya (kunci bersama) sebelum sesi, supaya tidak saling menunggu dengan simpan sesi, geser sesi, dan Panggil; aturan dan alasannya milik [Pendaftaran](../04-booking/data.md#3-transaksi--locking) butir 8.
- Urutan kunci global jam buka (D-680): **dokter → cabang → jadwal/pengecualian → sesi (urut id) → pasien**. Kunci cabang bersama (`lockForShare`) diambil tepat sesudah kunci dokter dan sebelum bacaan biasa mana pun, karena Action jam buka mengunci `branches` ([Organisasi: data §3](../02-access-organization/data.md)), sehingga sesi yang dibuat tepat saat jam buka menyempit diserialkan dengannya; id cabang dibaca sebelum transaksi atau dari baris yang sudah terkunci. Keempat Action jam buka membaca id dokter yang punya sesi mendatang di cabang itu sebelum transaksi, lalu mengunci bersama baris dokter itu (urut id) sebelum `branches`. Gate dan eager load termasuk bacaan biasa. Test: `tests/Concurrency/ParallelScheduleReconciliationTest.php`.
- `GenerateSessions` memakai satu transaksi pendek per dokter: mengunci dokter, lalu semua cabang jadwal dokter itu dengan kunci bersama dalam satu query urut id (id cabang dibaca sebelum transaksi), membaca ulang jadwal dan sesi sesudah kunci, dibatasi ke cabang yang terkunci (jadwal di cabang yang baru muncul di antara kedua bacaan dilewati sampai penerbitan berikutnya dan dicatat satu baris Log; jadwal baru menerbitkan sesinya sendiri saat disimpan, sehingga celah ini hanya menunda), lalu menyisipkan slot tiap jadwal (paling banyak 500 baris per perintah). Pelanggaran indeks unik tidak ditelan: transaksi dokter itu dibatalkan dan perintah gagal. Pengulangan tanpa kandidat baru mempertahankan ID, atribut, pointer dan timestamps. Aturan yang diputuskan menambah syarat penerbitan: di dalam jam buka ([Spec](spec.md#jam-buka-cabang-dan-horizon-sesi)).
- Pemeriksaan peringatan asisten dua cabang membandingkan sesi dua dokter yang berbeda dan hanya membaca. Tidak ada simpanan yang ditolak karenanya, sehingga tidak ada yang perlu diserialkan di luar kunci per dokter. Pemeriksaan berjalan sesudah simpanan selesai dan dasarnya ada di [Spec](spec.md#asisten-dan-sesi-di-dua-cabang) (D-650); jam praktik lawan dibaca `App\Support\PracticeUpcomingHours` untuk banyak praktik sekaligus.
- Pembuatan sesi baru saat jadwal disimpan termasuk jalur pemeriksaan bentrok, sehingga memakai satu transaksi dengan kunci dokter seperti [aturan bentrok](spec.md#jadwal-dan-penerbitan).
- `UpdateDoctorLateTolerance` mengunci dokter dan menyimpan audit perubahan di transaksi yang sama. Batas maksimum dihitung saat menyimpan dari jadwal mingguan aktif dan sesi bukan Dibatalkan dokter itu di semua cabang (`App\Support\LateToleranceLimit`, dua query terkelompok MAX menit; tidak ada kolom atau tabel baru), dibaca di dalam transaksi setelah kunci dokter, sehingga penulisan jadwal atau sesi serentak yang juga mengunci dokter itu menunggu ([Spec](spec.md#toleransi-pasien-terlambat), D-648). Pada formulir Tambah jadwal dan Buat sesi manual, jadwal atau sesi yang sedang disimpan sudah tersimpan di transaksi yang sama sebelum batas dibaca, dan ikut dibatalkan bila toleransi ditolak.
- `SaveSessionDelay` dan `RemoveSessionDelay` masing-masing satu transaksi. Id dokter, dan id sesi berikutnya bila dicentang, dibaca sebelum transaksi. Di dalam transaksi: baris dokter dikunci bersama (`sharedLock`), lalu semua sesi dikunci dalam satu `SELECT … ORDER BY id FOR UPDATE`, baru bacaan biasa (cabang, hitungan pasien, batas menit) dan otorisasi ulang. Urutannya sama dengan Panggil dan simpan sesi, sehingga tidak menimbulkan deadlock dengan keduanya. Sesi asal yang ditolak membatalkan seluruh simpanan. Tiap sesi yang berubah mendapat satu baris riwayat dan `queue_version` naik satu, agar polling melihat perubahan; isi yang sama persis dengan penanda aktif tidak menulis apa pun.
- Penanda yang hilang karena pasien terakhir selesai dilayani dikosongkan `EndServedSessionDelay`, di bawah kunci sesi milik Action yang mengubah status pasien itu (Selesai, Tidak Hadir, batal, batal bersama sesi, pindah jadwal). Tanpa baris riwayat dan tanpa kenaikan versi tambahan, karena Action pemanggil sudah menaikkannya; tanpa query bila `delay_minutes` kosong. Hari sesi yang berakhir dan sesi yang digeser tidak menulis apa pun: penandanya dihitung tidak aktif saat dibaca.
- Test Concurrency jadwal mundur: `tests/Concurrency/ParallelSessionDelayTest.php`.
- Pembatalan dan penandaan otomatis karena perubahan jadwal, pengecualian, atau jam buka berjalan dalam transaksi yang sama dengan perubahan itu, bersama catatan aktivitas dan penerbitan langsungnya ([Spec](spec.md#perubahan-pola-jadwal-mingguan)). Urutannya tetap: simpan semua baris → batalkan atau tandai → periksa bentrok → terbitkan (D-689). Penolakan di langkah mana pun membatalkan semuanya.
- Sesi terkena dibaca tanpa kunci bersama `queue_version` dan keberadaan pendaftaran pemakai kuota, lalu dikunci sekaligus urut id dengan `FOR UPDATE NOWAIT` (D-688). Menunggu tidak boleh: jalur jam buka memegang kunci cabang eksklusif lalu membutuhkan sesi, sedangkan pendaftaran walk-in dengan akun sementara mengunci sesi (`CreateWalkInAppointment.php:50`), lalu menulis catatan aktivitas `auth` (`CreateTemporaryAccountUser.php:54`) yang menyisipkan `activity_log_branches` dan meminta kunci bersama baris cabang lewat FK, dalam transaksi yang sama sebelum sesi dilepas; menunggu sesi akan saling menunggu dengan jalur itu. Batal pendaftaran, ubah jadwal, dan setujui pengganti tidak lagi menimbulkannya karena mengunci dokter dan cabang lebih dulu ([Pendaftaran](../04-booking/data.md#3-transaksi--locking) butir 8). Alasan ini hasil membaca kode; belum ada test Concurrency walk-in lawan jam buka yang membuktikannya. `queue_version` yang berbeda berarti pendaftaran berubah di antara kedua bacaan, karena setiap perubahan yang memengaruhi kuota menaikkannya. Baris `appointments` tidak dikunci karena gap lock-nya menimbulkan deadlock dengan pendaftaran baru.
- Sesi yang sedang dipegang, `queue_version` yang berubah, atau sesi milik dokter yang belum terkunci (jam buka) melempar `AffectedSessionsBusy`. `App\Support\AffectedSessionsRetry` mengulang seluruh transaksi dari awal, paling banyak lima kali dengan jeda 200 milidetik di luar transaksi, lalu menolak dengan `schedules.sessions_busy`. Hanya pemanggil terluar yang mengulang, karena pengulangan di transaksi dalam hanya kembali ke savepoint dengan snapshot lama; `SavePracticeSchedule` yang dipanggil onboarding tidak mengulang sendiri.
- Pemberitahuan perubahan sesi dijadwalkan hanya setelah transaksi berhasil. Aturan [kapasitas booking](../04-booking/data.md#3-transaksi--locking) dan [retensi audit](../10-reports-audit/spec.md) didokumentasikan di domain pemilik.

## 4. ERD mermaid domain

```mermaid
erDiagram
    doctors ||--o{ practice_schedules : memiliki
    branches ||--o{ practice_schedules : memiliki
    doctors ||--o{ schedule_exceptions : memiliki
    branches ||--o{ schedule_exceptions : memiliki
    users ||--o{ schedule_exceptions : membuat
    doctors ||--o{ appointment_sessions : memiliki
    branches ||--o{ appointment_sessions : memiliki
    practice_schedules o|--o{ appointment_sessions : menerbitkan
    appointment_sessions ||--o{ appointments : menampung
    appointments o|--o{ appointment_sessions : pointer_aktif
    users o|--o{ appointment_sessions : memasang_jadwal_mundur
    appointment_sessions ||--o{ session_delay_histories : mencatat
    users ||--o{ session_delay_histories : mengubah

    practice_schedules {
        bigint id PK
        bigint doctor_id FK
        bigint branch_id FK
        tinyint day_of_week
        time start_time
        time end_time
        smallint session_duration_minutes
        smallint default_capacity
        boolean is_active
    }
    schedule_exceptions {
        bigint id PK
        bigint doctor_id FK
        bigint branch_id FK
        date date
        varchar reason
        bigint created_by_user_id FK
    }
    appointment_sessions {
        bigint id PK
        bigint doctor_id FK
        bigint branch_id FK
        bigint practice_schedule_id FK
        datetime starts_at
        datetime ends_at
        datetime issued_starts_at
        datetime issued_ends_at
        datetime active_starts_at
        smallint capacity
        varchar state
        varchar attention_reason
        bigint current_appointment_id FK
        int queue_version
        datetime actual_started_at
        smallint delay_minutes
        varchar delay_reason
        varchar delay_note
        datetime delay_set_at
        bigint delay_set_by_user_id FK
    }
    session_delay_histories {
        bigint id PK
        bigint appointment_session_id FK
        varchar action
        smallint old_minutes
        smallint new_minutes
        varchar reason
        varchar note
        bigint actor_user_id FK
        boolean applied_to_following_sessions
        timestamp created_at
    }
```

## 5. Seeder/factory terkait

### Pengaturan dan factory

- `BranchSessionQuotaSeeder` membuat baris kuota 5/10 per cabang yang belum punya baris melalui `firstOrCreate` (D-624); tabelnya dimiliki [Pengaturan sistem](../11-admin-settings/data.md). Lingkungan dan cara menjalankan seeder dimiliki [Lingkungan](../../07-environments.md#lokal).
- `BranchFactory` tidak mengisi jam buka secara bawaan, agar keadaan “belum diatur” tidak tersembunyi; state `withOpeningHours()` membuat jam buka tujuh hari ISO 00.00–23.59 untuk test yang membuat jadwal atau sesi di jam apa pun. `PracticeScheduleFactory` membuat Senin 08.00–10.00, durasi 30 menit dan kuota 5, aktif. `ScheduleExceptionFactory` membuat tanggal besok dengan alasan kosong serta pembuat akun dokter fixture. `AppointmentSessionFactory` membuat sesi besok mulai 08.00 UTC, durasi 30 menit, kapasitas 5, Dibuka, sumber/pointer kosong dan versi 0. Bila `practice_schedule_id` diisi, ingatan slot mengikuti jam sesinya; sebut `issued_starts_at` dan `issued_ends_at` untuk sesi yang sudah digeser. Gunakan `withPractice()` bila perlu pasangan praktik aktif. `withCapacity()`, `running()` dan `finished()` menyediakan fixture kapasitas dan waktu. Kolom jadwal mundur dan `actual_started_at` kosong secara bawaan.

### Pengisian ulang dan kepatuhan seeder

- Tidak ada migrasi atau laporan untuk data lama yang bentrok. Setelah perbaikan kode, basis data development, testing, dan staging diisi ulang dari migrasi dan seeder. Cara mengisi ulang dan lingkungan yang diizinkan dimiliki [Lingkungan](../../07-environments.md#lokal).
- Semua seeder, termasuk `NearNowScheduleSeeder` dan pembantunya, wajib mematuhi aturan bentrok sesi dokter, satu pasien satu waktu, dan jam buka cabang, serta melengkapi jam buka cabang dan toleransi dokter yang masih kosong sesuai aturan data uji di bawah. Peringatan asisten dua cabang bukan penolakan sehingga tidak menjadi syarat kepatuhan seeder. Kepatuhan itu dibuktikan test; strategi dan konvensi tes umum dimiliki [Strategi tes](../../06-testing.md). Pemetaan tes ada di [Tes §3](tests.md#3-pola-khusus-domain).
- **Keadaan sekarang.** Seeder memeriksa irisan sesi dokter di semua cabang dan status, menyaring slot menurut jam buka, dan memilih pasien sesuai aturan satu pasien satu waktu. Jadwal yang dibuat mengikuti jam buka mingguan. Sesi yang dibuat, termasuk sesi riwayat, juga mengikuti jam buka pada tanggal setempat beserta pengecualiannya. `DemoDataSeeder` tetap tidak membuat jadwal, sesi, atau penugasan asisten dan membiarkan toleransi dokter kosong.

### NearNowScheduleSeeder

- Seeder manual untuk data uji lokal, testing, dan staging. Di luar lingkungan itu, mengeluarkan satu peringatan dan kembali sebelum query. `DatabaseSeeder` tidak memanggilnya. Cara menjalankan dan batas lingkungan dirujuk di [Lingkungan](../../07-environments.md#lokal).
- Dokter aktif memakai pasangan aktif pertama dengan cabang aktif. Bila memang tanpa pasangan, seeder dapat mengaitkan ke cabang pilot aktif bila ada sesi baru yang dapat dibuat. Tanpa pasangan dan tanpa sesi baru, dokter tetap mendapat ringkasan jadwal tetapi tidak dibuatkan riwayat atau pendaftaran. Dokter nonaktif atau pasangan yang ada tetapi tidak bisa dioperasikan dilewati. Seeder memakai zona cabang, menghormati pengecualian per tanggal, melewati interval dokter yang sudah terisi termasuk lintas cabang, melewati slot asal sesi yang sudah digeser, dan memakai ulang jadwal identik meski nonaktif. Bagian penulisan jadwal dan sesi menggunakan model langsung tanpa audit maupun pemberitahuan dan mengisi ingatan slot, sehingga sesi hari ini yang sedang berjalan serta sesi riwayat tetap ada walau generator hanya menerbitkan sesi mendatang.
- `NearNowSettings` mengisi jam buka Senin–Sabtu 08.00–20.00 untuk cabang yang dipakai dan belum punya satu baris jam buka mingguan pun. Seeder harus berjalan sendiri saat mengisi jam buka. Jika petugas menyimpan jam pertama cabang di antara pemeriksaan dan pengisian, seeder dapat menimpa jam tersebut. Superadmin aktif, dengan Superadmin utama didahulukan, menjadi pelaku `UpdateBranchOpeningHours` sebelum transaksi seeder dimulai. Sesuai [aturan pengisian jam buka pertama](spec.md#jam-buka-cabang-dan-horizon-sesi), sesi kosong mendatang di luar jam buka baru menjadi Dibatalkan dan sesi berpasien ditandai perlu ditangani. Keluaran menyebut cabang, jam buka, serta jumlah sesi yang baru dibatalkan dan baru ditandai. Jika tidak ada Superadmin aktif, dokter di cabang yang belum punya jam buka dilewati dan alasannya dilaporkan.
- `NearNowSettings` juga mengisi [toleransi pasien terlambat](spec.md#toleransi-pasien-terlambat) yang kosong lewat `UpdateDoctorLateTolerance::fillWhenEmpty` di dalam transaksi, sesudah sesi dibuat dan dengan dokter sebagai pelaku. Nilai contoh adalah 15 menit atau batas dokter bila lebih kecil. Bila tidak ada batas dari jadwal aktif atau sesi yang tidak Dibatalkan, toleransi dibiarkan kosong. Evaluasi antrean yang menandai status Terlambat.
- Hari ini direncanakan sampai lima sesi 60 menit dengan kapasitas 1. Sesi mulai pada jam penuh. Waktu mulai diambil dari yang lebih akhir antara jam lokal sekarang yang dibulatkan turun dan jam buka tanggal itu yang dibulatkan naik. Misalnya, sebelum cabang buka pukul 08.30, sesi pertama direncanakan mulai pukul 09.00. Hanya slot yang muat dalam jam buka mingguan dan jam buka tanggal itu yang dipakai. Bila cabang tutup atau tak ada slot yang muat, seeder tidak membuat sesi hari ini. Sesi yang mulai atau berakhir pada hari berikutnya, termasuk pukul 00.00, dilewati. Seeder juga mencoba enam hari berikutnya. Batas hari dihitung per dokter, termasuk sesi yang telah ada dalam tanggal yang diperiksa. Profil mingguan dipilih dari `doctor_id % 3`.

| Profil | Senin | Selasa | Rabu | Kamis | Jumat | Sabtu | Minggu |
|---|---|---|---|---|---|---|---|
| Pagi | 08.00 × 3 | 08.00 × 5 | 08.00 × 2 | 08.00 × 4 | 08.00 × 1 | — | — |
| Sore | 15.00 × 2 | — | 15.00 × 4 | 15.00 × 3 | 15.00 × 5 | 15.00 × 1 | — |
| Pagi dan sore | 09.00 × 2, 16.00 × 2 | 09.00 × 1, 16.00 × 2 | — | 09.00 × 3, 16.00 × 1 | 09.00 × 2 | 09.00 × 1, 16.00 × 1 | — |

- Jadwal yang dibuat adalah jadwal aktif biasa. Generator dapat menerbitkan dari jadwal tersebut dan petugas dapat menonaktifkannya. Pengulangan pada jam sama tidak menambah set data. Jatah sesi dihitung dari jendela yang memenuhi jam buka sebelum penyaringan jadwal, dikurangi sesi yang sudah ada. Lima sesi lama menghabiskan jatah hari ini, tetapi sesi kosong yang belum berakhir tetap dapat dipakai untuk pendaftaran. Rentang bebas yang ditambahkan pada hari berbeda dapat membuat jumlah slot mingguan melebihi lima. Generator dapat menerbitkan lebih dari lima sesi pada hari itu di minggu lain.
- Untuk hari ini, enam hari berikutnya, dan riwayat, `NearNowScheduleBlocks` membandingkan slot dengan blok [jadwal dokter yang bisa terbit](spec.md#jadwal-dan-penerbitan) di semua cabang. Untuk dokter tanpa pasangan, jadwal aktif di cabang pilot juga dihitung karena akan bisa terbit saat pasangan dibuat. `OccupiedTimes` memeriksa irisan dalam UTC untuk tanggal slot serta sehari sebelum dan sesudahnya menurut zona tiap cabang. Jadwal lama tetap utuh. Slot yang persis cocok di cabang yang sama memakai jadwal itu, termasuk bila sesinya belum terbit. Durasi harus sama, awal slot berjarak kelipatan durasi dari awal jadwal, dan akhirnya masih di dalam jadwal. Slot lain yang beririsan dilewati dan jumlahnya dilaporkan. Setiap rentang bersambung yang bebas dapat menjadi jadwal tersendiri. Misalnya, di samping jadwal 08.00–13.00 tanpa sesi, jendela 10.00–15.00 memakai jadwal lama untuk tiga sesi dan membuat jadwal 13.00–15.00 untuk dua sesi.
- Aplikasi menolak jadwal baru yang slot mendatangnya bertabrakan dengan sesi manual aktif. Seeder tetap dapat membuat pola mingguan dan melewati slot yang ditempati sesi manual hanya pada tanggal tersebut.
- Keluaran mencakup ringkasan hari ini, profil mingguan, jumlah slot di luar jam buka, tanggal yang dilewati, serta “Sesi dibuat: N; dokter dilewati: M.” Pendaftaran dan kunjungan uji memerlukan akun pasien demo aktif pertama menurut ID yang memiliki pasien. Bila tidak ada, seeder tetap dapat membuat jadwal dan sesi, lalu memberi peringatan agar menjalankan `DemoDataSeeder`. Jika ada, keluaran melaporkan pasien uji baru dan jumlah pendaftaran hari ini, titipan, kunjungan, serta Tidak Hadir per dokter.
- `NearNowTestPatients` melengkapi hingga tiga anggota keluarga dan 13 pasien tanpa akun. Nomor fiktif bertanda awalan `628000000`. `DemoIdentity` membuat identitas fiktif dari profil usia dan jenis kelamin, termasuk NIK 16 digit dan umur keluarga yang masuk akal. Alur pasien dan nomor RM merujuk [Akun](../01-auth-account/data.md) serta [Rekam klinis](../06-clinical-records/data.md).
- Untuk set pendaftaran, seeder mengambil sesi kosong hari ini secara urut. Rencana statusnya adalah Dibatalkan dan Sedang Diperiksa di sesi pertama, Menunggu di sesi kedua, Menunggu Persetujuan di sesi ketiga, Terdaftar di sesi keempat, dan sesi kelima dibiarkan kosong. Sebelum cabang buka, langkah Menunggu dan Sedang Diperiksa menjadi Terdaftar, termasuk untuk dokter yang masih punya pasien Sedang Diperiksa. Pendaftaran daring Menunggu Persetujuan dan Terdaftar yang tidak kebagian sesi hari ini dititipkan ke sesi kosong paling awal yang memenuhi jam buka dalam enam hari berikutnya. Titipan bisa jatuh sesudah hari praktik terdekat jika sesi kosong di hari itu tidak cukup. Jika tidak ada sesi yang sesuai, langkah itu dilewati.
- Set pendaftaran dilewati bila dokter sudah punya pendaftaran pasien uji bertanda yang dibuat hari ini menurut tanggal lokal cabang. Titipan yang dibuat malam sebelumnya tidak menghalangi set baru pada pagi berikutnya.
- `NearNowAvailablePatient` mencari pasien uji secara bergilir dengan pemeriksa [irisan pendaftaran pasien](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan). Bila langkahnya memerlukan pemeriksaan, pasien yang masih Sedang Diperiksa juga dilewati. Jika tidak ada pasien bebas, langkah dilewati dan jumlahnya dilaporkan. Pemeriksa irisan dipanggil tanpa mengunci pasien. Action pendaftaran tetap menentukan apakah pendaftaran diterima. Seeder mengasumsikan tidak ada proses lain yang mendaftarkan pasien demo saat seeder berjalan. Pendaftaran yang dibuat proses lain pada saat itu dapat tidak terlihat oleh pemilih pasien.
- Riwayat semua dokter dibuat sebelum set pendaftaran hari ini untuk mengikuti [aturan satu pemeriksaan aktif](../05-queue/spec.md#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien). Bila dokter masih punya pasien Sedang Diperiksa di sesi mana pun, seluruh riwayat baru dokter itu dilewati, termasuk Tidak Hadir. Langkah Sedang Diperiksa hari ini menjadi Menunggu setelah cabang buka. Seeder mempertahankan pemeriksaan yang masih aktif, termasuk dari hari lain, dan melaporkan tanggal serta jam lokal sesi tersebut.
- `NearNowVisitHistory` melengkapi hingga empat kunjungan Selesai dan satu Tidak Hadir per dokter pada tanggal praktik dari satu sampai enam hari yang lalu. Kunjungan mencoba slot pertama yang lolos jam buka dan penyaringan jadwal pada tiap tanggal. Tidak Hadir mencari slot yang tersedia pada tanggal-tanggal itu. Pada database yang sudah berisi, riwayat dapat memakai sesi lama yang masih terbuka dan kosong dengan jam mulai yang sama, tanpa memeriksa jam selesainya. Seeder memakai Action pendaftaran dan antrean dengan dokter sebagai aktor. `NearNowAppointmentFlow::atTime` membekukan jam untuk langkah yang bergantung waktu dan memulihkannya melalui `finally`. Data medis sintetis bervariasi melalui `NearNowMedicalCases`, `ToothConditionSeeder`, `SaveMedicalRecord`, dan `SaveOdontogram`. Rincian pendaftaran dan catatan medis dimiliki [Pendaftaran](../04-booking/data.md) dan [Rekam klinis](../06-clinical-records/data.md).
- Alur pendaftaran dan kunjungan menghasilkan audit dan notifikasi database dari Action yang digunakan. Cakupan pengujian transport dan pengulangan ada di [Tes §3](tests.md#3-pola-khusus-domain). Pembantu seeder ada di `database/seeders/NearNow/`. Jika transaksi seeder gagal, jadwal, sesi, pendaftaran, dan toleransi yang baru ditulis di dalamnya dibatalkan. Jam buka yang diisi sebelum transaksi beserta dampaknya pada sesi lama tetap tersimpan. Seeder dapat dijalankan kembali setelah penyebab gagal ditangani.
