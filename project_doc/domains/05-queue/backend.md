# Antrean — backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan kontrak HTTP, otorisasi, aksi dan payload antrean. |
| Sumber kebenaran | `routes/staff.php`, `routes/polling.php`, `app/Http/Controllers/Staff/QueueController.php`, `app/Support/StaffQueueData.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Spesifikasi](spec.md), [transaksi](data.md#3-transaksi--locking), [arsitektur polling](../../02-architecture.md#polling), [otorisasi berlapis](../../04-security-privacy.md#otorisasi-berlapis) |

## 1. Route

Rute `staff.*` memakai `auth` dan `Staff\QueueController`. Aksi `POST` memakai FormRequest berotorisasi (§2), mengembalikan redirect kembali, dan meneruskan hasil melalui flash toast atau galat validasi.

| Metode dan URL | Nama | Method | Otorisasi |
|---|---|---|---|
| GET `/staff/queue` | `staff.queue.show` | `show` | `viewQueue` |
| POST `/staff/queue/{session}/call-next` | `staff.queue.call-next` | `callNext` | `callNext` |
| POST `/staff/queue/{session}/reorder` | `staff.queue.reorder` | `reorder` | `reorder` |
| POST `/staff/appointments/{appointment}/check-in` | `staff.appointments.check-in` | `checkIn` | `checkIn` |
| POST `/staff/appointments/{appointment}/call` | `staff.appointments.call` | `startService` | `startService` |
| POST `/staff/appointments/{appointment}/complete` | `staff.appointments.complete` | `complete` | `complete` |
| POST `/staff/appointments/{appointment}/no-show` | `staff.appointments.no-show` | `markNoShow` | `markNoShow` |
| POST `/staff/appointments/no-show-selected` | `staff.appointments.no-show-selected` | `markSelectedNoShow` | `viewQueue`, lalu `markNoShow` untuk setiap baris |
| POST `/staff/appointments/{appointment}/restore` | `staff.appointments.restore` | `restore` | `restore` |

Rute di `routes/polling.php` memakai middleware `KeepFlashDataOnPolling` dan `throttle:polling`. Semuanya mengembalikan JSON datar.

| Metode dan URL | Nama | Controller di `Polling/` | Middleware akses |
|---|---|---|---|
| GET `/polling/sessions/{session}/summary` | `polling.sessions.summary` | `SessionSummaryController::show` | Publik. Lihat gerbang global di §4. |
| GET `/polling/my-appointments/{appointment}` | `polling.my-appointments.show` | `MyAppointmentStatusController::show` | `auth`, `can('view', 'appointment')` |
| GET `/polling/staff/sessions/{session}/queue` | `polling.staff.sessions.queue` | `StaffQueueController::show` | `auth`, `can('viewQueue', Appointment::class)`, lingkup opsi sesi di controller |

Rute jadwal mundur dari halaman antrean, `staff.queue.delay.update`, `staff.queue.delay.destroy` dan `staff.queue.delay.whatsapp`, dimiliki [backend sesi](../03-schedule-sessions/backend.md#1-route). Polling tidak mendapat rute baru: keterangan jadwal mundur dibawa oleh rute di atas (§5).

Rute polling jumlah notifikasi belum dibaca ada di [backend pemberitahuan](../09-notifications/backend.md#1-route). Pengaturan toleransi dokter pada halaman jadwal ada di [backend sesi](../03-schedule-sessions/backend.md). Pemakai rute aksi dari kalender ada di [UI kalender](../08-assistant-calendar/ui.md).

## 2. FormRequest

Kelas berada di `app/Http/Requests/Staff/`.

| FormRequest | Isi dan validasi |
|---|---|
| `QueueShowRequest` | Query `session_id` opsional, `nullable`, `integer`. Bila diisi, ID harus ditemukan dalam opsi sesi yang dibentuk untuk pengguna. |
| `CallNextAppointmentRequest`, `CheckInAppointmentRequest`, `StartAppointmentServiceRequest`, `CompleteAppointmentRequest` | Binding sesi atau pendaftaran dan Gate sesuai §1. Body kosong. |
| `MarkAppointmentNoShowRequest` | Binding dan Gate sesuai §1. Isian WhatsApp: `whatsapp_send` (required, boolean) dan `whatsapp_recipient` (nullable, enum `WhatsappRecipientChoice`) ([../09-notifications/backend.md](../09-notifications/backend.md) §2, D-846). |
| `RestoreAppointmentToQueueRequest` | `after_appointment_id` boleh kosong dan harus integer bila diisi. `confirm_full_session` boleh kosong dan harus boolean bila diisi (D-640). Action memvalidasi acuan di sesi. |
| `ReorderQueueRequest` | `ordered_appointment_ids` wajib berupa list minimal dua ID integer berbeda. `reason` wajib berupa string maksimal 255 karakter. Action memvalidasi kesamaan himpunan ID terhadap sesi terkunci. |
| `MarkSelectedAppointmentsNoShowRequest` | `ids` wajib berupa array 1 sampai `ListPagination::MAX_PER_PAGE` (50), anggota integer berbeda, mengikuti `SelectedAppointmentsRequest`. Scope dan Policy diulang untuk tiap baris. Isian WhatsApp sama dengan setujui terpilih ([../04-booking/backend.md](../04-booking/backend.md) §2): `whatsapp_send` (wajib), `whatsapp_excluded_ids`, `whatsapp_recipients` (D-846). |

## 3. Action

Aksi di `App\Actions\Queue`. Perubahan status dan urutan menggunakan `RecordAppointmentEvent` dan [transaksi sesi](data.md#3-transaksi--locking).

| Action | Kerja |
|---|---|
| `CheckInAppointment::handle(Appointment, User): Appointment` | Terapkan transisi check-in dan isi `checked_in_at`. Tidak Hadir dipulihkan lewat aksi Pulihkan. Penjaga hari sesi dan sesi Dibatalkan: lihat catatan di bawah tabel. |
| `StartAppointmentService::handle(Appointment, User): Appointment` | Periksa status asal dan cari pendaftaran `in_service` dari baris sesi terkunci, independen dari pointer. Buat `visit()` dengan pasien terkait, dokter dan cabang sesi, dan `started_at` UTC. Isi pointer sesi. Pemeriksaan per dokter dan per pasien lintas sesi dan pengisian jam mulai praktik sebenarnya: lihat catatan di bawah tabel. |
| `CallNextAppointment::handle(AppointmentSession, User): Appointment` | Baca pendaftaran `waiting` pertama (kandidat) menurut `sort_order`, lalu `id`, di luar transaksi. Dalam transaksi kunci dokter, sesi, dan pasien kandidat (urutan di [data §3](data.md#3-transaksi--locking)), periksa Gate sesi dan sesi Dibatalkan, lalu baca ulang `waiting` pertama. Bila bukan kandidat (antrean berubah di antara dua bacaan), putaran diulang dengan kandidat baru; bila sama, panggil lewat `StartAppointmentService`. Tanpa `waiting`, galat `queue.no_waiting` muncul setelah Gate dan penjaga sesi. |
| `CompleteAppointment::handle(Appointment, User): Appointment` | Wajib menemukan kunjungan. Isi `finished_at` UTC dan kosongkan pointer hanya bila menunjuk pendaftaran bersangkutan. |
| `MarkAppointmentNoShow::handle(Appointment, User, WhatsappSendChoice): Appointment` | Terapkan transisi Tidak Hadir. Tempat pasien kembali ke kuota saat itu juga karena kuota dihitung dari status (`consumesCapacity()` tidak menghitung Tidak Hadir; D-639); tidak ada langkah terpisah. Lihat [aturan pengembalian kuota](spec.md#tidak-hadir-dan-pemulihan). Penjaga hari sesi dan sesi Dibatalkan: lihat catatan di bawah tabel. Bila pilihan Kirim, pesan TIDAK HADIR dibuat di transaksi yang sama lewat `QueueAppointmentWhatsapp` (anggota ber-HP tanpa pilihan penerima membatalkan aksi, D-855); notifikasi in-app untuk Tidak Hadir tidak ada. |
| `RestoreAppointmentToQueue::handle(Appointment, User, ?int $afterAppointmentId = null, bool $confirmFullSession = false): Appointment` | Untuk posisi akhir, gunakan maksimum `sort_order` di sesi + 1. Acuan harus pendaftaran lain dalam sesi yang berstatus `registered`, `waiting`, `in_service` atau `late`. Geser baris lain setelah acuan satu posisi dan catat tiap pergeseran dengan alasan dari `queue.restored_reorder_reason`. Penjaga hari sesi dan sesi Dibatalkan, pemeriksaan pendaftaran aktif lain pasien, dan konfirmasi sesi penuh: lihat catatan di bawah tabel. |
| `ReorderQueue::handle(AppointmentSession, array $orderedAppointmentIds, User, string $reason): AppointmentSession` | Cocokkan list lengkap pendaftaran `registered`, `waiting` dan `late`. Isi celah posisi positif dari 1 sampai 65.535 dengan melewati posisi status lain. Tulis event `reordered` untuk setiap baris yang berubah. |
| `MarkLateAppointments::handle(?AppointmentSession $session = null): int` | Lihat §6. Batas Terlambat memuat jadwal mundur aktif sesi. Tidak berlaku untuk sesi Dibatalkan atau Ditutup. |

- **Penjaga hari sesi dan sesi Dibatalkan (D-635).** Check-in, Panggil (termasuk Panggil berikutnya, yang mendelegasikan ke `StartAppointmentService`), Pulihkan, dan Tandai Tidak Hadir (tunggal dan massal, yang mendelegasikan ke `MarkAppointmentNoShow`) menolak bila saat ini di luar hari sesi, yaitu tanggal mulai sesi menurut zona waktu cabang yang diperpanjang sampai `ends_at` bagi sesi lintas tengah malam. Pengecualiannya, `MarkAppointmentNoShow` tidak menolak karena hari sesi bila pasien berstatus Terdaftar, Terlambat atau Menunggu pada sesi yang sudah lewat ([spec §4](spec.md#sisa-pasien-setelah-sesi-lewat)). Semua aksi antrean, termasuk Selesai dan Atur urutan, menolak bila sesi berstatus Dibatalkan. Aturan lengkap: [spec §4](spec.md#hari-sesi-dan-sesi-dibatalkan). Penjaganya satu kelas, `EnsureSessionAllowsQueueAction` (`app/Actions/Queue/`), dipanggil setelah kunci sesi dan Gate, sebelum perubahan: `ensureNotCancelled` di semua tujuh Action (`CheckInAppointment`, `StartAppointmentService`, `CallNextAppointment`, `CompleteAppointment`, `MarkAppointmentNoShow`, `RestoreAppointmentToQueue`, `ReorderQueue`), lalu `ensureOnSessionDay` di Check-in, Panggil, dan Pulihkan, atau `ensureNoShowAllowed` di Tandai Tidak Hadir, setelah pemeriksaan status asal. Predikat `allowsDayBoundAction` dan `allowsNoShow` dipakai juga `CalendarAppointmentDetailResource` agar tombol kalender dan server memakai aturan yang sama ([kalender](../08-assistant-calendar/backend.md#5-resource--props-inertia)). Jendela hari sesi ditulis sekali di `AppointmentSession` (`sessionDayStartsAt`, `sessionDayEndsAt`, `isOnSessionDay`, `hasPassed`; semua dalam UTC dan zona cabang untuk tengah malam). `AppointmentPolicy::operateQueue` tetap hanya memeriksa izin dan lingkup. `QueueAppointmentResource.actions` di halaman antrean tidak diubah: opsi sesi halaman hanya hari ini atau berjalan dan server tetap menjaga setiap POST.
- **Pemeriksaan lintas sesi saat Panggil (D-638).** `StartAppointmentService` mengunci dokter, sesi, lalu baris pasien lewat `lockForCall` sebelum bacaan biasa mana pun, lalu menolak berurutan: pasien `in_service` di sesi yang sama (`queue.another_in_service`); dokter sesi itu masih punya pasien `in_service` di sesi lain mana pun (`queue.doctor_in_service_elsewhere`); pasien yang dipanggil sedang `in_service` di sesi lain di cabang mana pun (`queue.patient_in_service_elsewhere`). Dua pemeriksaan terakhir ada di `EnsureNoActiveExaminationElsewhere` (`app/Actions/Queue/`), masing-masing satu query bergabung ke sesi, cabang, dan pasien, urut jam sesi lalu id (pasien tertinggal pertama yang disebut). Status pasien tertinggal tidak pernah diubah dan Selesai tidak dibatasi hari sesi. Aturan lengkap: [spec §4](spec.md#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien). Format tanggal dan jam sesi dipakai bersama dengan pendaftaran lewat `ClinicClock::sessionDate` dan `ClinicClock::sessionTimeRange`.
- **Jam mulai praktik sebenarnya.** `StartAppointmentService` mengisi `appointment_sessions.actual_started_at` saat Panggil pertama pada sesi itu, termasuk lewat Panggil berikutnya yang mendelegasikan ke Action ini, dengan waktu yang sama dengan `visits.started_at` kunjungan itu dan dalam simpanan sesi yang sama dengan pointer. Panggil sesudahnya tidak mengubahnya, dan Panggil yang ditolak tidak mengisinya. Tidak ada tombol tambahan. Letak kolom: [data sesi](../03-schedule-sessions/data.md#1-tabel-milik-domain).
- **Jadwal mundur hilang sendiri.** `CompleteAppointment` dan `MarkAppointmentNoShow` memanggil `EndServedSessionDelay` sesudah status berubah, di bawah kunci sesi yang sama ([data sesi](../03-schedule-sessions/data.md#3-transaksi--locking)).
- **Pemulihan dan pendaftaran aktif lain pasien.** `RestoreAppointmentToQueue` menolak bila pasien punya pendaftaran aktif lain yang jamnya beririsan menurut [definisi pendaftaran aktif di pendaftaran](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan). Pemeriksaan dijalankan lewat `EnsureNoOverlappingAppointment` hanya bila status asal Tidak Hadir, mengecualikan pendaftaran itu sendiri, dengan teks petugas dan kunci galat `status` ([../04-booking/backend.md §7](../04-booking/backend.md#7-kode-galat--pesan)). Baris pasien dikunci tepat sesudah kunci sesi ([../04-booking/data.md §3](../04-booking/data.md#3-transaksi--locking)).
- **Pemulihan ke sesi penuh (D-640).** Sesudah pemeriksaan irisan, dan hanya bila status asal Tidak Hadir, `RestoreAppointmentToQueue` menghitung pemakai kuota sesi (`consumingCapacity()`, sesudah kunci sesi) dan, bila hasilnya `>= capacity` tanpa `confirm_full_session` benar, melempar `ValidationException` berkunci `confirm_full_session` dengan `queue.restore_session_full`. Dengan konfirmasi pasien dipulihkan dan kuota boleh terlewati. Terlambat tidak pernah diperiksa. Urutan: Gate, sesi Dibatalkan, status asal, hari sesi, irisan, sesi penuh.
- Aksi massal memakai `ApplyToSelectedAppointments` di `app/Actions/Appointments/`. Aktifkan scope `operableBy` untuk `queue.manage`, proses menurut `created_at` lalu ID menaik, dan delegasikan tiap baris ke `MarkAppointmentNoShow`. Kegagalan validasi atau otorisasi dilaporkan per baris. Hasil `SelectedAppointmentsResult` diringkas melalui toast. Controller memberi tiap baris `WhatsappSendChoice::forSelected` (id dalam `whatsapp_excluded_ids` berarti Jangan kirim); baris yang gagal karena galat pilihan penerima dilewati dengan alasannya.
- `StaffQueueData::optionSessions()` memakai scope `startingToday()` dari `AppointmentSession` untuk hari lokal cabang, ditambah rentang waktu sesi berjalan. Pemilihan dan urutan ada di [spec §4](spec.md#4-aturan-bisnis). `buildProps()` memuat `patient`, `visit.doctor` dan `visit.branch`, lalu menyusun data bersama halaman dan polling.
- Ringkasan memuat pointer `currentAppointment` dan hitungan `filled_capacity` lewat agregat SQL `consumingCapacity()`. Efek baca terhadap penandaan Terlambat dibahas di §6.

## 4. Policy & otorisasi

- `AppointmentPolicy::viewQueue`, semua mutasi antrean di `AppointmentPolicy` dan `AppointmentSessionPolicy::{callNext,reorder}` mensyaratkan `queue.manage`, termasuk untuk Superadmin. Izin `appointments.manage` sendiri tidak cukup. Mutasi untuk pengguna selain Superadmin memeriksa dokter aktif dan lingkup praktik. Lingkup ditentukan lewat `canOperatePractice`. Lihat [akses organisasi](../02-access-organization/spec.md).
- `QueueController::show` dan `StaffQueueController::show` berbagi opsi sesi. ID yang di luar opsi menghasilkan 404, termasuk sesi Dibatalkan. Pemeriksaan ini berlaku sebelum penyusunan props yang dapat mengevaluasi Terlambat.
- `AppointmentPolicy::view` memeriksa izin pendaftaran pasien dan kepemilikan profil pasien oleh akun sebelum polling status memproses sesi. `SessionSummaryController` melayani ringkasan untuk sesi yang ditemukan melalui binding.
- `StaffQueueData` mengecek `VisitPolicy::view` sekali lewat kunjungan pertama yang tersedia karena semua kunjungan pada sesi memiliki pasangan dokter–cabang yang sama. Hanya baris dengan kunjungan dan izin lihat yang memperoleh tautan relatif. Isi rekam medis mengikuti [Policy klinis](../06-clinical-records/backend.md#4-policy--otorisasi).
- Gerbang akun global tetap berlaku bagi pemanggil login, termasuk saat mengakses ringkasan publik. Rujuk [alur request](../../02-architecture.md#alur-request), [otorisasi 403/404](../../04-security-privacy.md#otorisasi-berlapis) dan [privasi](../../04-security-privacy.md#privasi) dan [IP di balik proxy](../../04-security-privacy.md#alamat-asli-pengunjung).

## 5. Resource & props Inertia

### Ringkasan dan status milik akun

`SessionSummaryResource` menghasilkan persis tujuh field. Contoh bentuk respons:

```json
{
  "session_id": 7,
  "queue_version": 4,
  "capacity": 10,
  "remaining_capacity": 6,
  "current_queue_number": 2,
  "server_time": "2026-12-06T02:00:00.000000Z",
  "delay_minutes": null
}
```

- `remaining_capacity` adalah kapasitas dikurangi hitungan pendaftaran yang memakai kuota (tanpa Tidak Hadir; D-639). Angka JSON dapat negatif. `current_queue_number` berupa angka atau `null`, dan hanya diambil jika pendaftaran pada pointer berasal dari sesi itu serta berstatus `in_service`. `server_time` memakai UTC ISO dengan mikrodetik.
- `delay_minutes` berisi menit jadwal mundur yang sedang aktif atau `null`, tanpa alasan, catatan, pelaku, atau identitas. Keberadaan pasien yang belum dilayani dihitung bersama `filled_capacity`, sehingga jumlah query tidak bertambah selama sesi tidak punya penanda; bila ada, bertambah paling banyak satu query untuk zona cabang.
- `MyAppointmentStatusResource` menambahkan `status`, `status_label` dan `queue_number` (angka atau `null`) dari pendaftaran milik akun, misalnya `"waiting"`, `"Menunggu"` dan `3`. Respons publik maupun status pasien tidak menyertakan pointer internal atau identitas pasien lain.

### Antrean petugas

| Key | Isi |
|---|---|
| `session` | `QueueSessionResource` atau `null`. Objek berisi `id`, `doctor_name`, `branch_name`, `branch_timezone`, `starts_at`, `ends_at`, `state`, `state_label`, `queue_version`, `now_serving_number`, `delay`, `can_manage_delay`, `delay_blocked_reason`, `past_hours_unserved_count`. Nomor petugas berasal dari baris `in_service` (ID terkecil jika ada lebih dari satu), atau `null`. |
| `counts` | `registered`, `waiting`, `late`, `completed`, semuanya bilangan. |
| `appointments` | List `QueueAppointmentResource` untuk `registered`, `waiting`, `in_service`, `late`, `completed`, `no_show`, urut `sort_order`, lalu `id`. |
| `call_next` | `enabled` boolean, `reason` teks atau `null`. Tanpa sesi keduanya `false` dan `null`. Dengan sesi: dinonaktifkan bila ada pemeriksaan aktif atau tidak ada pasien Menunggu. |
| `reorder` | `enabled` boolean (minimal dua baris memenuhi syarat) dan `appointment_ids` list ID menurut posisi dan ID. |

- Item `appointments` berisi `id`, `queue_number`, `sort_order`, `patient_name`, `medical_record_number`, `status`, `status_label`, `approved_at`, `checked_in_at`, `visit_url` dan `actions`. Data terbatas pada daftar field tersebut, tanpa HP, NIK, akun, nomor referensi, catatan internal atau data klinis. `actions` berupa boolean `check_in`, `call`, `complete`, `mark_no_show`, `restore` mengikuti [transisi](spec.md#5-status--transisi), dengan `call` ikut nonaktif bila ada pemeriksaan aktif di sesi yang sama. Perilaku tombol ini tidak mengikuti aturan lintas sesi: Panggil yang melanggar aturan per dokter atau per pasien ([spec §4](spec.md#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien)) ditolak server dengan pesan saat ditekan.
- **Jadwal mundur pada `session`.** `delay` bernilai `null` atau berisi `minutes`, `reason`, `reason_label`, `note`, `set_by_name`, dan `set_at`; hanya untuk petugas. `can_manage_delay` berasal dari Policy. `delay_blocked_reason` bernilai `null`, atau teks server (§7) bila jadwal mundur tidak dapat dipasang karena sesi Dibatalkan, di luar hari sesi, atau tanpa pasien. Keberadaan pasien dihitung dari baris yang sudah dimuat, dan nama pelaku dimuat hanya bila ada penanda aktif. Isinya sama di halaman dan polling.
- **Tanda lewat jam praktik.** `past_hours_unserved_count` pada `session` bernilai `null` atau jumlah pendaftaran Terdaftar, Terlambat, dan Menunggu (status `REMAINING_STATUSES` di `EnsureSessionAllowsQueueAction`; Sedang Diperiksa tidak dihitung) mulai `ends_at` sampai hari sesi berakhir. Sesi Dibatalkan dan sesi di luar jendela itu bernilai `null`, begitu juga bila tidak ada pasien berstatus itu. Satu penentu, `AppointmentSession::pastHoursUnservedCount`, dipakai halaman dan polling antrean, pita sesi kalender (`past_hours_unserved_count`), dan detail kalender (`session_past_hours_unserved_count`, [backend kalender §5](../08-assistant-calendar/backend.md#5-resource--props-inertia)). Di antrean angka dihitung dari baris yang sudah dimuat tanpa query baru; isinya sama di halaman dan polling. Ringkasan publik dan status pasien tidak memuatnya.
- Polling JSON berisi tepat lima key di tabel. Inertia `staff/queue/show` menambah `sessions` (list `QueueSessionOptionResource` berisi ID, nama dokter, nama dan zona cabang, awal/akhir, state dan label, `is_running`) `filters.session_id` dari sesi terpilih, dan `delayForm`. `delayForm` berisi `max_minutes` (batas menit sesi itu) dan `has_following_sessions` (ada sesi berikutnya dokter itu hari ini yang boleh dioperasikan pengguna), atau `null` bila tidak ada sesi terpilih atau pengguna tidak boleh memasang; tidak ikut polling. Waktu dari resource diserialisasi melalui `toISOString()`.
- Setelah simpan berhasil dan jumlah calon penerima positif, flash Inertia `delayWhatsapp` berisi `{session_id: int, history_ids: list<int>, recipient_count: int}`. Id sesi menunjuk sesi asal. [Aturan penerima dan riwayat](../09-notifications/spec.md#411-pemberitahuan-jadwal-mundur) menentukan isi flash. Polling mempertahankannya untuk satu GET pengalihan.
- Flash galat dan toast untuk GET pengalihan Inertia dipertahankan oleh `KeepFlashDataOnPolling`. Lihat [alur request](../../02-architecture.md#alur-request) untuk mekanismenya.

## 6. Job/Command/Notification/Scheduler

- Saat ini Laravel Scheduler menjalankan `MarkLateAppointmentsCommand` (`app:mark-late-appointments`) tiap menit melalui `routes/console.php`. Pemanggilan tanpa sesi memeriksa kandidat dengan `lazyById` dan melaporkan “Pendaftaran yang ditandai terlambat: {jumlah}.”.
- `MarkLateAppointments` mencari sesi yang sudah mulai, memiliki dokter dengan toleransi terisi dan minimal satu pendaftaran `registered`. Dalam transaksi per sesi, baca ulang baris Terdaftar menurut ID dan terapkan [tenggat](spec.md#evaluasi-terlambat-dalam-aplikasi). Perubahan per pasien menaikkan versi dan menulis event dengan aktor kosong. Pengulangan evaluasi tidak mengubah ulang pendaftaran yang sudah Terlambat. Penanda tidak berlaku untuk sesi Dibatalkan atau Ditutup (D-637): seleksi menyaring sesi berstatus Dibuka, dan status sesi diperiksa lagi di dalam transaksi setelah kunci sesi. Sesi lintas tengah malam diperlakukan seperti sesi lain selama Dibuka.
- Jalur berlogin saat ini memakai Action yang sama untuk sesi terpilih. `StaffQueueData::buildProps()` memanggilnya sebelum menyusun halaman dan polling petugas. `MyAppointmentStatusController` memanggilnya setelah Policy lolos lalu memuat ulang pendaftaran dan sesi.
- Ringkasan publik hanya membaca: `SessionSummaryController::show` tidak memanggil Action itu, tidak menulis status, event, atau `queue_version`, dan tidak mengunci sesi.

- **Rumus Terlambat (aturan yang diputuskan).** `ClinicClock::lateDeadline` dan `MarkLateAppointments` menghitung batas dengan menit jadwal mundur aktif sesi, menurut [spec §4](spec.md#evaluasi-terlambat-dalam-aplikasi). Menit bernilai 0 bila tidak ada jadwal mundur aktif. `ClinicClock::lateDeadline` menerima menit itu sebagai argumen keempat (bawaan 0; `ClinicClock.php:32–42`) dan hanya menjumlahkannya. `MarkLateAppointments` menghitung menit sekali per sesi dari baris sesi yang sudah terkunci dengan `AppointmentSession::activeDelayMinutes`, memakai waktu sekarang yang sama dengan pembanding batas (`MarkLateAppointments.php:55`, `:57`), dan seleksi kandidat tidak menghitung batas. Setelah hari sesi berakhir menit itu 0. Evaluasi tidak pernah mencabut status Terlambat. Pemicu dan transaksi tidak berubah.
- Kedaluwarsa jadwal mundur (semua pasien sesi selesai dilayani atau hari sesi berakhir) adalah aturan [domain 03](../03-schedule-sessions/spec.md#4-aturan-bisnis); evaluasi Terlambat hanya membaca jadwal mundur yang masih aktif.

Lihat [arsitektur scheduler](../../02-architecture.md#scheduler) dan [pemberitahuan untuk Tidak Hadir](spec.md#tidak-hadir-dan-pemulihan).

## 7. Kode galat & pesan

- Tamu pada rute berlogin mendapat pengalihan ke login atau 401 untuk permintaan JSON. Lihat [aturan 403/404](../../04-security-privacy.md#otorisasi-berlapis). Batas polling bersama menghasilkan 429 pada 120 permintaan per menit per pengguna atau IP sesuai [arsitektur polling](../../02-architecture.md#polling) dan [keterbatasan kartu publik](ui.md#5-keadaan-memuatkosonggalat).
- Validasi bisnis masuk ke response sebagai 422 untuk JSON, atau galat sesi pada redirect Inertia. `errors.status` untuk transisi ilegal berisi “Status pendaftaran tidak dapat diubah dari \"%s\" ke \"%s\".” dengan label status. Kunjungan hilang pada aksi Selesai menghasilkan 404. Validasi keharusan dan panjang alasan memakai pesan validator standar.
- Aksi antrean yang ditolak karena di luar hari sesi atau sesi Dibatalkan (`queue.outside_session_day`: "Aksi ini hanya bisa dilakukan pada hari sesi, :date." dengan tanggal mulai sesi di zona cabang, mis. "Senin, 10 November 2036"; `queue.session_cancelled`: "Sesi ini sudah dibatalkan. Aksi antrean tidak bisa dilakukan."; sesi Dibatalkan didahulukan atas pesan hari sesi), dan Panggil yang ditolak karena dokter masih punya pasien Sedang Diperiksa di sesi lain atau pasien sedang diperiksa di sesi lain, memakai galat validasi 422 pada kunci `status` seperti pelanggaran transisi. Teks Panggil lintas sesi (D-638; `:date` dan `:time` dalam zona cabang sesi pasien yang tertinggal, `:branch` nama cabang apa adanya): per dokter `queue.doctor_in_service_elsewhere` ":name (nomor :number) di sesi :date :time masih Sedang Diperiksa. Tandai Selesai dulu sebelum memanggil pasien berikutnya.", mis. "Budi (nomor 3) di sesi Senin, 10 November 2036 08.00–12.00 WIB masih Sedang Diperiksa. Tandai Selesai dulu sebelum memanggil pasien berikutnya."; per pasien `queue.patient_in_service_elsewhere` ":name sedang diperiksa di :branch. Tunggu sampai pemeriksaan itu selesai.", mis. "Siti sedang diperiksa di Padang. Tunggu sampai pemeriksaan itu selesai." Pada aksi massal Tidak Hadir, penolakan ini menjadi alasan baris yang dilewati.
- Kunci `queue.another_in_service` (“Pasien nomor :number masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.”) dan `queue.no_waiting` (“Belum ada pasien yang menunggu di sesi ini.”) dipakai sebagai penjelasan tombol dan galat panggil. Pada sesi kosong (tabel tanpa pasien dan alasan jadwal mundur `queue.delay.no_patient`) halaman hanya menampilkan kalimat `no_patient` sebagai keterangan kedua tombol; server tetap mengirim kedua alasan ([ui.md §2](ui.md#2-susunan), D-718).
- Sesi penuh saat memulihkan pasien Tidak Hadir tanpa konfirmasi → `confirm_full_session`, `queue.restore_session_full`: “Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan :name ke antrean.” (`:name` = nama pasien; D-640).
- Jadwal mundur (`lang/id/queue.php` kunci `delay`), 422 pada kunci yang disebut:

  | Keadaan | Kunci galat | Teks |
  |---|---|---|
  | Menit kosong, bukan bilangan bulat, atau kurang dari 1 | `minutes` | “Jadwal mundur diisi dengan bilangan bulat, sedikitnya 1 menit.” |
  | Menit melebihi batas | `minutes` | “Jadwal mundur maksimal :max menit, sepanjang jam praktik hari itu.” |
  | Alasan kosong atau di luar pilihan | `reason` | “Pilih alasan jadwal mundur.” |
  | Alasan “Lainnya” tanpa catatan | `note` | “Catatan wajib diisi bila alasannya Lainnya.” |
  | Tidak ada pasien yang belum dilayani | `status` | “Belum ada pasien di sesi ini.” |
  | Di luar hari sesi | `status` | “Jadwal mundur hanya dapat dipasang pada hari sesi.” |
  | Sesi Dibatalkan | `status` | `queue.session_cancelled` di atas |
  | Menghapus tanda yang sudah tidak aktif | `status` | “Jadwal mundur sesi ini sudah tidak aktif.” |

  Toast: “Jadwal mundur disimpan.”; bila diterapkan ke sesi lain, “Jadwal mundur disimpan untuk sesi ini dan :count sesi berikutnya.”; bila ada yang dilewati, ditambah “ :skipped sesi berikutnya dilewati karena belum ada pasien atau :minutes menit melebihi jam praktiknya.”; dan “Jadwal mundur dihapus.”

  | Kunci Kirim dalam `queue.delay` | Hasil | Teks |
  |---|---|---|
  | `whatsapp_queued` | Sukses | “Pemberitahuan jadwal mundur dimasukkan ke antrean untuk :count pasien.” |
  | `whatsapp_missing` | Tambahan sukses dengan spasi awal | “ :missing pasien tidak dikirimi karena nomor HP belum ada.” |
  | `whatsapp_all_missing` | Peringatan | “Pemberitahuan jadwal mundur tidak dikirim karena nomor HP :count pasien belum ada.” |
  | `whatsapp_no_recipient` | Peringatan | “Tidak ada lagi pasien Terdaftar, Terlambat, atau Menunggu, jadi pemberitahuan jadwal mundur tidak dikirim.” |
  | `whatsapp_stale` | 422 `status` | “Jadwal mundur sudah diubah atau tidak aktif lagi, jadi pemberitahuan ini tidak dikirim.” |
  | `whatsapp_already_sent` | 422 `status` | “Pemberitahuan untuk jadwal mundur ini sudah dikirim.” |

- Posisi pemulihan salah → `after_appointment_id`, “Pilih pasien lain yang masih ada di antrean sesi ini.”. Himpunan urutan tidak sesuai → `ordered_appointment_ids`, “Urutan antrean tidak valid atau sudah berubah. Muat ulang antrean lalu coba lagi.”. Posisi habis → field yang sama, “Urutan antrean tidak dapat disimpan. Silakan hubungi petugas klinik.”.
- Toast aksi sukses berasal dari `lang/id/queue.php`: `checked_in`, `called`, `completed`, `marked_no_show`, `restored` dan `reordered`. Aksi massal memakai `marked_no_show_selected.{all,some,none}`. ID di luar lingkup dan ID tidak ada memakai alasan “Pendaftaran tidak ditemukan atau tidak dapat diproses.” dari `lang/id/appointments.php`.

## 8. Path kode

| Area | Path |
|---|---|
| HTTP petugas | `routes/staff.php`, `app/Http/Controllers/Staff/QueueController.php`, `app/Http/Requests/Staff/` |
| Polling | `routes/polling.php`, `app/Http/Controllers/Polling/`, `app/Http/Middleware/KeepFlashDataOnPolling.php`, `app/Providers/AppServiceProvider.php`, `config/clinic.php` |
| Aksi dan data | `app/Actions/Queue/`, `app/Actions/Appointments/ApplyToSelectedAppointments.php`, `app/Support/StaffQueueData.php`, `app/Support/ClinicClock.php`, `app/Http/Resources/` |
| Otorisasi | `app/Policies/AppointmentPolicy.php`, `app/Policies/AppointmentSessionPolicy.php`, `app/Policies/VisitPolicy.php` |
| Scheduler dan pesan | `routes/console.php`, `app/Console/Commands/MarkLateAppointmentsCommand.php`, `lang/id/queue.php` |
