# Backend jadwal dan sesi

| Kunci | Isi |
|---|---|
| Tujuan | Menunjukkan rute, validasi, aksi, otorisasi, dan bentuk respons jadwal serta sesi. |
| Sumber kebenaran | `routes/staff.php`, `routes/web.php`, `routes/console.php`, `app/Http/Controllers/`, `app/Http/Requests/`, `app/Http/Resources/`, `app/Actions/Schedules/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Aturan bisnis](spec.md), [Skema dan transaksi](data.md), [Arsitektur](../../02-architecture.md), [Otorisasi](../../04-security-privacy.md#otorisasi-berlapis) |

## 1. Route

| Nama | Metode dan URL | Middleware dan pemeriksaan |
|---|---|---|
| `public.schedule` | GET `/jadwal` | Grup web, akses publik. |
| `staff.schedules.index` | GET `/staff/schedules` | Grup web, `auth`, `viewAny` pada controller. |
| `staff.schedules.store` | POST `/staff/schedules` | Grup web, `auth`, `viewAny` dan `create`. |
| `staff.schedules.update` | PATCH `/staff/schedules/{practiceSchedule}` | Grup web, `auth`, `update`. |
| `staff.schedule-exceptions.store` | POST `/staff/schedule-exceptions` | Grup web, `auth`, `viewAny` dan `create`. |
| `staff.schedule-exceptions.update` | PATCH `/staff/schedule-exceptions/{scheduleException}` | Grup web, `auth`, `update`. |
| `staff.sessions.index` | GET `/staff/sessions` | Grup web, `auth`, `viewAny`. |
| `staff.sessions.store` | POST `/staff/sessions` | Grup web, `auth`, `viewAny` di request dan `create` di Action. |
| `staff.sessions.update` | PATCH `/staff/sessions/{session}` | Grup web, `auth`, `update`. |
| `staff.doctors.late-tolerance.update` | PATCH `/staff/doctors/{doctor}/late-tolerance` | Grup web, `auth`, `DoctorPolicy::updateLateTolerance`. |

Gerbang akun grup web didokumentasikan di [Arsitektur](../../02-architecture.md#alur-request). Polling kartu publik memakai `polling.sessions.summary`, milik [Antrean](../05-queue/backend.md#1-route).

## 2. FormRequest

| Request | Masukan dan normalisasi |
|---|---|
| `PublicScheduleRequest` | `branch_id` dan `doctor_id` opsional, bilangan bulat, dipilih dari cabang/dokter/pasangan aktif. Bila kosong, ambil ID terkecil dari tiap pilihan yang relevan. `date` opsional, `Y-m-d`, bawaan hari lokal cabang. Batas tanggal inklusif hingga akhir horizon dengan `addMonthsNoOverflow`. Zona klinik dipakai bila pilihan cabang kosong. |
| `ScheduleIndexRequest` | `q` opsional, maks 100 karakter. Jadwal mencari nama dokter/cabang. Pengecualian juga mencari alasan. Dua paginator memakai `schedules_page` dan `exceptions_page`, dengan `schedules_per_page` dan `exceptions_per_page` masing-masing. |
| `SavePracticeScheduleRequest` | POST memerlukan ID dokter dan cabang, hari ISO 1–7, jam `H:i`, durasi positif, dan kuota positif. `is_active` opsional boolean. PATCH parsial mengeluarkan ID dokter dan cabang dari data tervalidasi. Jam gabungan dari payload dan nilai tersimpan harus memiliki akhir setelah awal. |
| `SaveScheduleExceptionRequest` | POST memerlukan ID dokter dan cabang serta `date` `Y-m-d`. PATCH parsial hanya untuk tanggal dan alasan. Tanggal boleh lampau, unik dalam pasangan. `reason` opsional, boleh null, maks 255 karakter. |
| `SessionIndexRequest` | `date` `Y-m-d` bila dikirim, tanpa tanggal memakai hari ini pada zona klinik. Query memakai awal tanggal lokal cabang secara inklusif hingga awal hari berikutnya secara eksklusif. `branch_id`, `doctor_id` opsional dan pasangan filter harus lolos lingkup pengguna. `q` opsional, maks 100 karakter, mencari dokter/cabang. `per_page` dan `sort`/`direction` divalidasi dengan whitelist. |
| `StoreManualSessionRequest` | ID dokter/cabang, `date` `Y-m-d`, `start_time` dan `end_time` `H:i`, `capacity` bilangan positif. `state` opsional dan tervalidasi oleh enum. |
| `UpdateSessionRequest` | `date`, `start_time`, `end_time`, `capacity`, dan `state` opsional, aturan tipe sama dengan POST. Bila waktu parsial, Action memakai waktu tersimpan dalam zona cabang. |
| `UpdateDoctorLateToleranceRequest` | `late_after_minutes` wajib, bilangan bulat 1–65535. Onboarding memakai rentang yang sama. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq). |

Lima isian kuota saat ini menerima 1–65535: `UpdateSystemSettingRequest::value`, `UpdateSessionRequest::capacity`, `StoreManualSessionRequest::capacity`, `SavePracticeScheduleRequest::default_capacity`, dan `CompleteAssignmentOnboardingRequest::practice_schedules.*.default_capacity`. Durasi `session_duration_minutes` juga dibatasi 1–65535 di dua request jadwal dan onboarding. Aturan bisnis yang disetujui ada di [Spec §4](spec.md#4-aturan-bisnis).

Contoh badan POST `/staff/sessions` sesuai request. Angka ID hanya contoh dan harus menunjuk praktik yang berwenang. Tanggal dan jam harus berada di masa depan saat disimpan.

```json
{"doctor_id":7,"branch_id":3,"date":"2030-02-10","start_time":"09:00","end_time":"09:30","capacity":5,"state":"open"}
```

## 3. Action

- `SavePracticeSchedule` menyimpan field yang diizinkan, menormalkan jam menjadi `HH:mm:00`, memeriksa urutan jam kembali pada nilai akhir, serta menulis `create_practice_schedule` / `update_practice_schedule` pada audit `schedules`. Jadwal yang baru dibuat aktif secara bawaan. Jalur onboarding mengotorisasi konfigurasi melalui assignment.
- `SaveScheduleException` menyimpan pembuat saat POST dan mempertahankannya saat PATCH. Audit `schedules` memakai `create_schedule_exception` / `update_schedule_exception`. Konflik unik di basis data dipetakan menjadi galat tanggal.
- `GenerateSessions::handle(): int` menghimpun jadwal aktif menurut ID, dengan pengecualian cabang dimuat di awal. Untuk masing-masing tanggal lokal yang memenuhi syarat, pecah blok menjadi sesi sebesar durasi yang tersimpan dan abaikan sisa pendek. Gunakan jam lokal cabang untuk membangun interval UTC. Sesi hari ini ikut diterbitkan meski jam telah lewat. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq). Sesi baru memakai `practice_schedule_id`, kuota jadwal, status Dibuka, versi 0, dan pointer kosong. `insertOrIgnore` menambah per tanggal tanpa menulis ulang sesi yang sudah ada. Jam mulai yang sama dimenangkan sesi yang sudah ada atau jadwal dengan ID terkecil. Jumlah kembali adalah insert berhasil. Lihat [cakupan bentrok](spec.md#jadwal-dan-penerbitan).
- `CreateManualSession` dan `UpdateSession` mendelegasikan ke `SaveSession`. Sesi manual memiliki `practice_schedule_id = null` dan status awal Dibuka bila tidak dikirim. Jam baru harus sesudah waktu saat ini. Jam selesai harus sesudah jam mulai. Untuk pembatas saat sesi berjalan atau selesai, lihat [Spec §5](spec.md#5-status--transisi).
- `SaveSession` memeriksa kapasitas terisi dan konflik dalam transaksi. Audit `schedules` memakai `create_manual_session` / `update_session` dan menyimpan `doctor_id`, `branch_id`, snapshot `before` dan `after`, serta `affected_appointment_ids` bila ada. Snapshot berisi dokter, cabang, sumber jadwal, awal/akhir, kapasitas, dan status. Perubahan waktu/status mengambil pendaftaran pemakai kuota dan jadwal pemberitahuan untuk akun terkait setelah commit. Pada pembatalan sesi, Action sekarang hanya mengirim `SessionChanged` kepada akun terkait dan tidak mengubah status pendaftaran. Aturan pembatalan yang disetujui ada di [Spec §4](spec.md#4-aturan-bisnis).
- Helper model `AppointmentSession::startingFromToday` mencakup sesi sejak awal hari lokal cabang. `startingToday` berbagi perhitungan dengan batas eksklusif awal hari berikutnya. Pemanggil memberi konteks tambahan, misalnya daftar pendaftaran mendatang profil petugas atau opsi sesi antrean.
- `UpdateDoctorLateTolerance` mengunci dokter, melewati simpan jika nilai sama, dan mengaudit nilai sebelum/sesudah lewat `doctor-settings` / `update_late_tolerance`. Controller memberi toast dan memakai `back()`. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).

## 4. Policy & otorisasi

- `PracticeSchedulePolicy`, `ScheduleExceptionPolicy`, dan `AppointmentSessionPolicy` memakai `schedules.manage`. Gate pada daftar dan request memeriksa izin. Action mengotorisasi model dan pasangan yang hendak disimpan. Tanpa izin menghasilkan 403. Model atau pasangan di luar lingkup menghasilkan 404.
- Dokter yang aktif dapat mengelola praktiknya yang aktif. Asisten harus memiliki penugasan aktif pada pasangan tersebut. Admin cabang dengan izin dapat mengelola pasangan praktik aktif pada cabangnya. Superadmin dengan izin dapat memulihkan praktik nonaktif. `DoctorBranch::scopeOperableBy` menyaring daftar dan pilihan. `User::canOperatePractice` memeriksa pasangan untuk mutasi.
- `PracticeSchedulePolicy::configureOnboarding` memeriksa `viewOnboarding`, asisten pemilik penugasan berstatus `PendingConfiguration`, serta kecocokan dokter dan cabang.
- `DoctorPolicy::updateLateTolerance` memerlukan `schedules.manage`. Superadmin berizin, dokter aktif pemilik profil dan pengguna berizin dengan praktik dokter dalam lingkupnya dapat menyimpan. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).
- `PublicScheduleRequest` memilih cabang/dokter aktif dan tidak membutuhkan izin staf. Lihat [aturan privasi](../../04-security-privacy.md#privasi) untuk data umum.

## 5. Resource & props Inertia

### Jadwal staf

- `staff/schedules/index` menerima `practiceSchedules`, `scheduleExceptions`, `filters: {q}`, `doctors` dan `scheduleSettings: {default_session_capacity}`. Dua daftar berformat paginator `{data, links, meta}`. Urutan jadwal `day_of_week, start_time, id`. Urutan pengecualian `date, id`.
- `PracticeScheduleResource`: `id, doctor_id, branch_id, day_of_week, start_time, end_time, session_duration_minutes, default_capacity, is_active`. Jam berupa `HH:mm`. `ScheduleExceptionResource`: `id, doctor_id, branch_id, date, reason`.
- `ScheduleDoctorResource`: `id, display_name, branches [{id, name, timezone}], late_after_minutes, late_tolerance_applies_to_other_branches, late_tolerance_last_change`. Nama dan ID cabang luar lingkup tidak dibawa oleh flag lintas cabang. Perubahan terakhir bernilai null atau `{causer_name, changed_at}`. Nama pelaku dapat null. Waktu ISO UTC, diambil dari audit terbaru menurut `created_at` lalu `id`. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).

### Sesi staf

- `staff/sessions/index` menerima `sessions` berpaginasi, `doctors` dari `SessionDoctorResource` dengan cabang dalam lingkup, `filters: {date, doctor_id, branch_id, q}`, `sessionSettings: {default_session_capacity}` dan `sessionStates [{value, label}]` dari enum. Untuk opsi sesi walk-in dan profil petugas, lihat [Pendaftaran](../04-booking/backend.md) serta [Akun](../01-auth-account/backend.md).
- Urutan bawaan `starts_at, id`. `sort` menerima `date`, `doctor`, `branch`. `direction` menerima `asc` / `desc`. Seri kembali ke urutan bawaan. Paginasi membawa query filter.
- `SessionResource` mengirim `id, doctor_id, branch_id, starts_at, ends_at, branch_timezone, capacity, filled_capacity, remaining_capacity, state, state_label, affected_appointments`. Waktu berupa ISO UTC. `filled_capacity` dihitung dengan `withCount`.
- Untuk sesi pada halaman, `SessionController::loadAffectedAppointments` menggabungkan ID dari audit `update_session`, menghapus duplikat, lalu memuat pendaftaran yang masih memakai kuota dan masih terkait sesi tersebut, urut ID. `AffectedAppointmentResource` mengirim `id, reference_number, patient_id, patient_name, status, status_label`. HP dan penanda “tanpa akun” belum dikirim. Daftar bukan salinan utuh setiap pendaftaran yang pernah terdampak. [Aturan yang disetujui](spec.md#perubahan-sesi-dan-pasien-terdampak)

### Jadwal publik

- `PublicScheduleResource` mengirim `branches [{id, name, timezone}]`, `doctors [{id, display_name, remaining_capacity}]`, `filters {branch_id, doctor_id, date}`, `bookingWindow {min_date, max_date, branch_timezone, horizon_months}`, `dates [{date, has_sessions, remaining_capacity}]`, `sessions` dan `server_time`.
- `AppointmentSession::scopeForBookingWindow` mengambil sesi cabang dan dokter yang sesuai dalam satu SELECT agregat untuk kapasitas terisi, urut awal lalu ID. Ringkasan dokter menjumlah pada tanggal terpilih. Ringkasan tanggal mencakup seluruh horizon bagi dokter terpilih. Keduanya menjumlah sesi Dibuka yang belum selesai. Status sesi lain tetap dapat tampil dalam `sessions` hari terpilih.
- Contoh satu item `sessions` sesuai `PublicScheduleSessionResource`. Resource mengirim waktu UTC dan zona cabang untuk format jam di klien. Contoh respons [ringkasan polling](../05-queue/backend.md) mengikuti `SessionSummaryResource`.

```json
{
  "id": 42,
  "doctor_id": 7,
  "doctor_name": "drg. Sari",
  "branch_id": 3,
  "branch_name": "Padang",
  "branch_timezone": "Asia/Jakarta",
  "starts_at": "2030-02-10T02:00:00.000000Z",
  "ends_at": "2030-02-10T02:30:00.000000Z",
  "capacity": 5,
  "remaining_capacity": 3,
  "is_full": false,
  "state": "open",
  "state_label": "Dibuka",
  "is_running": false,
  "is_finished": false,
  "can_book": true,
  "queue_version": 2
}
```

## 6. Job/Command/Notification/Scheduler

- `GenerateSessionsCommand` menjalankan `app:generate-sessions` tanpa argumen, memanggil generator sekali dan menulis “Sesi baru yang diterbitkan: {jumlah}.”. Terdaftar sekali per hari pukul 01.00 UTC (08.00 WIB) lewat `dailyAt('01:00')`, mengikuti zona aplikasi. Jadwal ini tidak memasang `withoutOverlapping` atau `onOneServer`. Jam dan tanggal sesi memakai zona cabang. [Scheduler lintas domain](../../02-architecture.md#scheduler)
- `SessionChanged` dimiliki [Pemberitahuan](../09-notifications/backend.md), termasuk aturan WhatsApp dan nomor pengirim.
- Saat ini `MarkLateAppointmentsCommand` dan `CancelUndecidedAppointmentsCommand` dijadwalkan tiap menit. Evaluasi keterlambatan dimiliki [Antrean](../05-queue/backend.md). Pembatalan pendaftaran yang belum diputuskan saat sesi selesai dimiliki [Pendaftaran](../04-booking/backend.md). Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).

## 7. Kode galat & pesan

- Validasi dikembalikan pada field. Pada permintaan JSON Laravel memberi 422. Pada formulir Inertia galat muncul lewat redirect dan error bag. ID yang tidak tersedia atau di luar lingkup memberi 404. Tamu pada rute staf diarahkan ke login pada permintaan web.
- `end_time` memakai “Jam selesai harus setelah jam mulai.” pada jadwal rutin, onboarding, dan sesi. Onboarding mengembalikan galat di `practice_schedules.{index}.end_time`. Pengecualian ganda memakai “Tanggal sudah dipakai.” dari `validation.unique` untuk `date`.
- `start_time`: “Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.” atau “Dokter sudah memiliki sesi pada jam mulai ini. Silakan pilih jam lain.”.
- `capacity`: “Kuota tidak boleh kurang dari :count pendaftar yang memakai kuota.”. Untuk validasi pengaturan global, `system-settings.value.max` saat ini berbunyi “Kuota default maksimal 65535.”.
- Perilaku saat ini juga memakai “Sesi harus dimulai di masa depan.”, “Jam sesi yang sudah dimulai tidak dapat diubah.”, dan “Sesi yang sudah selesai tidak dapat diubah.” pada field waktu atau status. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).
- Di jadwal publik, tanggal di luar rentang memakai `validation.after_or_equal` / `validation.before_or_equal`. Cabang atau dokter yang tidak ada dalam pilihan aktif menghasilkan 404.

## 8. Path kode

| Topik | Path |
|---|---|
| Rute, controller, Action | `routes/{staff,web,console}.php`, `app/Http/Controllers/{PublicScheduleController,Staff/PracticeScheduleController,Staff/SessionController,Staff/DoctorSettingController}.php`, `app/Actions/Schedules/` |
| Waktu dan query | `app/Support/ClinicClock.php`, `app/Models/AppointmentSession.php`, `app/Support/{ListSearch,ListPagination,ListSort}.php` |
| Scope tanggal yang dipakai pemanggil lintas domain | `AppointmentSession::startingFromToday` mencakup awal hari lokal cabang ke depan. `startingToday` mempunyai batas eksklusif awal hari berikutnya. Pemanggil seperti [profil petugas](../01-auth-account/backend.md), [dashboard dan walk-in](../04-booking/backend.md), dan [kalender](../08-assistant-calendar/backend.md) memiliki konteks sendiri. |
| Kelayakan praktik / persetujuan | `AppointmentSession::hasActivePractice` dan `isOpenForApproval` dipakai [Pendaftaran](../04-booking/backend.md). |
| Bahasa | `lang/id/{schedules,sessions,doctor-settings,system-settings,validation}.php` |
