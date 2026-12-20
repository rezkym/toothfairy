# Backend — 04-booking

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, FormRequest, Action, Policy, resource, command, dan pesan galat untuk pendaftaran, persetujuan, pembatalan, ubah jadwal, walk-in, dan dashboard. |
| Sumber kebenaran | `routes/web.php`, `routes/staff.php`, `routes/polling.php`, `routes/console.php`, `app/Actions/Appointments/`, `app/Http/Controllers/Patient/`, `app/Http/Controllers/Staff/`, `app/Http/Requests/`, `app/Policies/AppointmentPolicy.php`, `lang/id/appointments.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [data.md](data.md), [ui.md](ui.md), [../05-queue/backend.md](../05-queue/backend.md), [../03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md), [../09-notifications/backend.md](../09-notifications/backend.md), [../01-auth-account/backend.md](../01-auth-account/backend.md), [../../02-architecture.md](../../02-architecture.md), [../../04-security-privacy.md](../../04-security-privacy.md) |

Semua route di bawah ini berada di grup `auth`, kecuali `home` dan `polling.sessions.summary` yang ditandai tanpa `auth` atau publik pada kolom pengaman. Gerbang global akun (ganti sandi sementara, persetujuan data, onboarding) berlaku untuk seluruh grup dan dijelaskan di [../../02-architecture.md](../../02-architecture.md). Aturan 403/404 umum (tanpa izin = 403, di luar lingkup = 404) ada di [../../04-security-privacy.md](../../04-security-privacy.md#otorisasi-berlapis).

## 1. Route

### 1.1 Pasien (`routes/web.php`)

| Nama | Metode | URL | Controller@aksi | Pengaman di route |
|---|---|---|---|---|
| `home` | GET | `/` | `HomeController` | tanpa `auth`; tamu → `login`, pengguna login → `dashboard` |
| `dashboard` | GET | `/dashboard` | `Staff\DashboardController@entry` | `auth` |
| `patient.booking.create` | GET | `/booking` | `Patient\BookingController@create` | `can:create,Appointment` |
| `patient.appointments.store` | POST | `/appointments` | `Patient\AppointmentController@store` | Policy di `StoreOnlineAppointmentRequest` |
| `patient.appointments.show` | GET | `/appointments/{appointment}` | `Patient\AppointmentController@show` | `can:view,appointment` |
| `patient.appointments.cancel` | POST | `/appointments/{appointment}/cancel` | `Patient\AppointmentController@cancel` | Policy `cancel` di FormRequest dan Action |
| `patient.appointments.reschedule` | POST | `/appointments/{appointment}/reschedule` | `Patient\AppointmentController@reschedule` | Policy `reschedule` di FormRequest dan Action |

Beranda pasien dirender oleh `Patient\DashboardController@index`, dipanggil dari `entry` (tidak punya route sendiri). Jadwal publik `public.schedule` (`/jadwal`) dan `PublicScheduleRequest` milik [../03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md); halaman booking memakai ulang request dan resource-nya.

### 1.2 Petugas (`routes/staff.php`, prefix `/staff`, nama berawalan `staff.`)

| Nama | Metode | URL | Controller@aksi | Pengaman di route |
|---|---|---|---|---|
| `staff.dashboard` | GET | `/staff/dashboard` | `Staff\DashboardController@index` | `can:viewAny,Appointment` |
| `staff.approvals.index` | GET | `/staff/approvals` | `Staff\AppointmentApprovalController@index` | `viewAny` di FormRequest |
| `staff.appointments.show` | GET | `/staff/appointments/{appointment}` | `Staff\AppointmentController@show` | `can:viewForStaff,appointment` |
| `staff.appointments.approve` | POST | `/staff/appointments/{appointment}/approve` | `AppointmentApprovalController@approve` | Policy `approve` di FormRequest dan Action |
| `staff.appointments.approve-selected` | POST | `/staff/appointments/approve-selected` | `AppointmentApprovalController@approveSelected` | `viewAny` di FormRequest; Policy `approve` per baris |
| `staff.appointments.reject` | POST | `/staff/appointments/{appointment}/reject` | `AppointmentApprovalController@reject` | Policy `reject` |
| `staff.appointments.cancel` | POST | `/staff/appointments/{appointment}/cancel` | `Staff\AppointmentCancellationController@cancel` | Policy `cancelForStaff` |
| `staff.appointments.reschedule` | POST | `/staff/appointments/{appointment}/reschedule` | `Staff\AppointmentRescheduleController@reschedule` | Policy `rescheduleForStaff` |
| `staff.appointments.whatsapp-recipients` | POST | `/staff/appointments/whatsapp-recipients` | `Staff\AppointmentWhatsappRecipientController@index` | `throttle:whatsapp-recipient-preview`; izin di FormRequest (§2). Pratinjau penerima WhatsApp untuk pop-up: pendaftaran diambil lewat `Appointment::operableBy` sehingga id di luar lingkup dibuang dan hanya menambah `not_found_count`; isi lewat `WhatsappRecipientPreviewResource` (whitelist: id pendaftaran, nama pasien, perlu pilihan penerima, daftar nomor dengan peran dan nama akun; tanpa data klinis, NIK, alamat, atau nomor referensi); tanpa N+1. D-853. |
| `staff.walk-in.create` | GET | `/staff/walk-in/create` | `Staff\WalkInController@create` | `viewWalkIn,Patient` di FormRequest |
| `staff.walk-in.patients` | GET | `/staff/walk-in/patients` | `WalkInController@searchPatients` | `viewWalkIn,Patient` |
| `staff.walk-in.accounts` | GET | `/staff/walk-in/accounts` | `WalkInController@searchAccounts` | `viewAccountSearch,Patient` |
| `staff.walk-in.store` | POST | `/staff/walk-in` | `WalkInController@store` | `viewWalkIn,Patient` + `createForStaff` (Appointment dan Patient) |

Route antrean yang berhubungan dengan pendaftaran (`appointments.check-in`, `.call`, `.complete`, `.no-show`, `.no-show-selected`, `.restore`, `queue.*`) dan kalender asisten (`staff.calendar.appointments.*`) milik [../05-queue/backend.md](../05-queue/backend.md) dan [../08-assistant-calendar/backend.md](../08-assistant-calendar/backend.md). Daftar pasien dan pencarian akun untuk Pindahkan/Tautkan (`staff.patients.*`) milik [../01-auth-account/backend.md](../01-auth-account/backend.md).

### 1.3 Polling (`routes/polling.php`)

Grup memakai `KeepFlashDataOnPolling` dan `throttle:polling` (batas `clinic.polling_requests_per_minute`, 120 per menit).

| Nama | Metode | URL | Pengaman |
|---|---|---|---|
| `polling.my-appointments.show` | GET | `/polling/my-appointments/{appointment}` | `auth` + `can:view,appointment` (pemilik akun) |
| `polling.sessions.summary` | GET | `/polling/sessions/{session}/summary` | publik; milik [../05-queue/backend.md](../05-queue/backend.md) |

Status pendaftaran saya (`polling.my-appointments.show`) memuat tujuh field ringkasan sesi (sama dengan ringkasan publik) ditambah `status`, `status_label`, `queue_number` milik pendaftaran itu. Policy `view` berjalan sebelum evaluasi apa pun. Controller memanggil `MarkLateAppointments` untuk sesi itu sebelum membaca: pembacaan status dapat menulis status Terlambat. Aturan evaluasi Terlambat dan jalur pemicunya dimiliki [../05-queue/backend.md §6](../05-queue/backend.md#6-jobcommandnotificationscheduler). Salah satu field ringkasan itu menit jadwal mundur sesi (`delay_minutes`, tanpa alasan); kontraknya dimiliki [../05-queue/backend.md §5](../05-queue/backend.md#5-resource--props-inertia).

## 2. FormRequest

| Kelas | Dipakai oleh | Aturan |
|---|---|---|
| `Patient\BookingCreateRequest` | `patient.booking.create` | Turunan `PublicScheduleRequest` (filter cabang/dokter/tanggal, milik 03) + `reschedule_appointment_id` (nullable, integer). Bila ada, pendaftaran asal diresolve dan Policy `reschedule` dicek; cabang/dokter/tanggal diisi dari pendaftaran asal bila kosong. |
| `Patient\StoreOnlineAppointmentRequest` | `patient.appointments.store` | `patient_id` (required, integer, exists), `appointment_session_id` (required, integer, exists). `authorize`: Policy `create`. Sesudah validasi: Policy `create` dengan pasien (kepemilikan). |
| `Patient\CancelAppointmentRequest` | `patient.appointments.cancel` | Tanpa isian. `authorize`: Policy `cancel`. |
| `Patient\RescheduleAppointmentRequest` | `patient.appointments.reschedule` | `appointment_session_id` (required, integer, exists). `authorize`: Policy `reschedule`. |
| `Staff\AppointmentApprovalIndexRequest` | `staff.approvals.index` | `doctor_id`, `branch_id` (nullable, integer), `date` (nullable, `Y-m-d`), `q`, paginasi dan urut Data Table. Kolom urut yang diizinkan: `patient`, `session`, `submitted`; urutan bawaan sesi → waktu diajukan → id. Sesudah validasi: dokter/cabang yang difilter harus ada di lingkup pengguna, bila tidak 404. `authorize`: `viewAny`. |
| `Staff\ApproveAppointmentRequest` | `staff.appointments.approve` | Hanya isian WhatsApp: `whatsapp_send` (required, boolean) dan `whatsapp_recipient` (nullable, enum `WhatsappRecipientChoice`) ([../09-notifications/backend.md](../09-notifications/backend.md) §2, D-846). `authorize`: Policy `approve`. |
| `Staff\RejectAppointmentRequest` | `staff.appointments.reject` | `rejection_reason` (required, string, max 255). `authorize`: Policy `reject`. Isian WhatsApp: `whatsapp_send` (required, boolean) dan `whatsapp_recipient` (nullable, enum `WhatsappRecipientChoice`) ([../09-notifications/backend.md](../09-notifications/backend.md) §2, D-846). |
| `Staff\ApproveSelectedAppointmentsRequest` | `staff.appointments.approve-selected` | Dasar `SelectedAppointmentsRequest`: `ids` (required, array, min 1, maks `ListPagination::MAX_PER_PAGE`), `ids.*` (integer, distinct). `authorize`: `viewAny`. Isian WhatsApp (dasar `SelectedAppointmentsRequest`, juga dipakai Tidak Hadir terpilih): `whatsapp_send` (required, boolean), `whatsapp_excluded_ids` (array, maks sebanyak `ids`, `.*` integer, distinct, harus salah satu `ids`), `whatsapp_recipients` (array berkunci id dari `ids`, nilai enum `WhatsappRecipientChoice`) (D-846). |
| `Staff\CancelAppointmentRequest` | `staff.appointments.cancel` | `cancellation_reason` (required, string, max 255). `authorize`: Policy `cancelForStaff`. Isian WhatsApp: `whatsapp_send` (required, boolean) dan `whatsapp_recipient` (nullable, enum `WhatsappRecipientChoice`) ([../09-notifications/backend.md](../09-notifications/backend.md) §2, D-846). |
| `Staff\RescheduleAppointmentRequest` | `staff.appointments.reschedule` | `appointment_session_id` (required, integer), `reason` (required, string, max 255; kosong atau spasi saja = 422 kunci `reason`, D-434). Sesudah validasi: `createForStaff` pada sesi tujuan (sesi hilang atau di luar lingkup = 404). Alasan wajib di semua jalur petugas; lihat [spec.md §4.7](spec.md#47-ubah-jadwal) butir 4. Isian WhatsApp: `whatsapp_send` (required, boolean) dan `whatsapp_recipient` (nullable, enum `WhatsappRecipientChoice`) ([../09-notifications/backend.md](../09-notifications/backend.md) §2, D-846). |
| `Staff\WhatsappRecipientPreviewRequest` | `staff.appointments.whatsapp-recipients` | `ids` (required, array, 1 sampai `ListPagination::MAX_PER_PAGE`, `.*` integer, distinct), `action` (required, salah satu `approve`, `reject`, `cancel`, `reschedule`, `no_show`). `authorize`: izin `queue.manage` untuk `no_show`, selain itu `appointments.manage`; tanpa izin itu 403 (D-853). |
| `Staff\WalkInCreateRequest` | `staff.walk-in.create` | Turunan `PublicScheduleRequest` + `patient_id`, `reschedule_appointment_id`. `authorize`: `viewWalkIn,Patient`. Cabang dan dokter dibatasi pada praktik yang boleh dikelola pengguna (`DoctorBranch::operableBy`, izin `appointments.manage`). `selectedPatient()` memerlukan `searchWalkIn` atau 404. Query `reschedule_appointment_id` memeriksa Policy `rescheduleForStaff`. |
| `Staff\SearchWalkInPatientsRequest` | `staff.walk-in.patients` | `q` wajib, 2–150 karakter. `authorize`: `viewWalkIn,Patient`. Batas hasil 20 (`RESULT_LIMIT`), diurut `name`, lalu `id` naik, tanpa paginasi. |
| `Staff\SearchWalkInAccountsRequest` | `staff.walk-in.accounts` | Sama dengan di atas; `authorize`: `viewAccountSearch,Patient` (tidak digerbang peran karena dipakai dialog Pindahkan/Tautkan akun di halaman Pasien). |
| `Staff\StoreWalkInAppointmentRequest` | `staff.walk-in.store` | Lihat tabel di bawah. |

Aturan `StoreWalkInAppointmentRequest` (mode pasien `patient_mode` ∈ `existing`, `temporary_account`, `offline`, `family_member`):

| Isian | Aturan |
|---|---|
| `appointment_session_id` | required, integer |
| `patient_mode` | required, salah satu dari empat mode |
| `identity_verified` | `accepted` (petugas wajib mencentang "Identitas pasien sudah dicek") |
| `patient_id` | wajib dan hanya untuk `existing` |
| `account_user_id` | wajib dan hanya untuk `family_member` |
| `name` | wajib dan hanya untuk `temporary_account`, `offline`, `family_member`; string, maks 150 |
| `phone` | wajib dan hanya untuk `temporary_account`, `offline` |
| `relationship_to_account` | hanya `family_member`; nilai `FamilyRelationship` selain `self` |
| `nik` | hanya `offline`, `family_member`; 16 digit |
| `birth_date`, `gender`, `address` | hanya `offline`, `family_member`; format tanggal `Y-m-d`; `gender` enum `Gender` |
| `confirm_new_patient` | hanya `offline`, `family_member`; boolean; penegasan bahwa pasien mirip adalah orang lain, diperiksa ulang di Action |

Sesudah validasi: `createForStaff` pada sesi untuk `Appointment` dan untuk `Patient`; mode `existing` memuat pasien (404 bila tidak ada); mode `family_member` memuat akun pemilik berperan pasien berstatus `active`. Aturan identitas pasien (NIK, nomor HP, normalisasi, sandi sementara) milik [../01-auth-account/spec.md](../01-auth-account/spec.md).

## 3. Action

Semua Action ada di `app/Actions/Appointments/` kecuali disebut lain. Semuanya berjalan dalam satu transaksi, mengunci sesi lebih dulu, kecuali batal, ubah jadwal, dan setujui pengganti yang lebih dulu mengunci bersama dokter dan cabang sesinya lewat `LockSessionPractices` ([data.md §3](data.md#3-transaksi--locking), butir 8), mengotorisasi ulang lewat `Gate::forUser($aktor)` setelah kunci, lalu mencatat event dan menaikkan `queue_version`.

| Action | Fungsi |
|---|---|
| `EnsureAppointmentSessionAvailable` | Pemeriksaan "boleh daftar" bersama semua jalur daftar baru. Urutan: (1) praktik dokter+cabang aktif; (2) sesi `open` dan belum selesai; (3) sesi mulai sebelum batas horizon (`clinic.booking_horizon_months`); (4) pasien belum punya pendaftaran aktif di sesi (`occupiesSameSession()`, BOOK-03: Selesai dan Tidak Hadir ikut menolak); (5) jumlah pendaftaran pemakai kuota (`consumingCapacity()`, tanpa Tidak Hadir) < `capacity` (D-639). Tidak memeriksa jam beririsan; itu dilakukan `EnsureNoOverlappingAppointment` (baris di bawah) setelah pemeriksaan ini. Geser sesi oleh petugas ada di `SaveSession` milik [03](../03-schedule-sessions/backend.md). Dijalankan paling awal untuk semua pelaku termasuk Superadmin. Pelanggaran 1–2 = `appointments.session_closed`, 3 = `appointments.beyond_horizon`, 4 = `appointments.duplicate`, 5 = `AppointmentCapacityExceeded`. |
| `EnsureNoOverlappingAppointment` | Pemeriksa jam beririsan per pasien ([spec.md §4.3](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan), D-630). `handle(Patient, mulai, selesai, daftar id pendaftaran dikecualikan, kunci pesan, kunci galat)`: satu query (join `appointment_sessions`, `branches`, `patients`) mencari pendaftaran lain pasien itu berstatus `AppointmentStatus::blocksOverlappingBooking()` (`pending_approval`, `registered`, `late`, `waiting`, `in_service`; terpisah dari `consumesCapacity()`) pada sesi dengan `starts_at < selesai` dan `ends_at > mulai` (UTC); melempar `ValidationException` bila ada. Teks: `STAFF_MESSAGE` (dengan nomor referensi) atau `PATIENT_MESSAGE` ([§7](#7-kode-galat--pesan)). `handleSessionShift(sesi)`: untuk geser sesi (kunci `start_time`, pesan `sessions.patient_overlap`); `patientIdsOfSession` dan `lockPatients` menyiapkan kunci pasien ([data.md §3](data.md#3-transaksi--locking)). Pemanggil wajib sudah mengunci baris pasien. |
| `CreateOnlineAppointment` | Pasien daring. Mengunci sesi, mengunci baris pasien, memverifikasi `$owner->ownsPatient($pasien)` (galat `appointments.patient_unavailable`), memanggil `EnsureAppointmentSessionAvailable` lalu `EnsureNoOverlappingAppointment` (teks pasien; parameter `$excludedAppointmentIds` berisi pendaftaran asal pada pindah jadwal), membuat pendaftaran `online`/`pending_approval` dengan nomor referensi, mencatat event `status_changed` (dari null). Tanpa nomor antrean. |
| `CreateStaffAppointment` | Petugas. Mengunci sesi, mengunci baris pasien, mengotorisasi `createForStaff`, memanggil `EnsureAppointmentSessionAvailable`; bila kuota penuh melempar `AppointmentCapacityExceeded` berisi sesi alternatif (urut `starts_at`, lalu `id` naik). Lalu `EnsureNoOverlappingAppointment` (teks petugas; `$excludedAppointmentIds` seperti di atas). Membuat pendaftaran `offline`/`registered`, penyetuju = pembuat, nomor antrean dan urutan = `nextQueueNumber()`, event `status_changed` (dari null). Tidak mengirim notifikasi. |
| `CreateWalkInAppointment` | Walk-in. Mengunci sesi, menentukan pasien menurut `patient_mode` (`existing`: pasien yang ada; `temporary_account`: `CreateTemporaryAccount`; `offline`: `CreatePatient`; `family_member`: `AddFamilyMember`; tiga terakhir milik 01), lalu memanggil `CreateStaffAppointment`. Pasien offline dan anggota keluarga dicocokkan dulu dengan pasien yang ada ([aturan](../01-auth-account/spec.md#pasien-yang-mirip-dan-nik-unik)), setelah sesi dikunci dan hak petugas lolos, sebelum baris apa pun ditulis. Atomik: gagal di mana pun membatalkan pembuatan pasien. |
| `ApproveAppointment` | Bila pendaftaran adalah pengganti: mengunci bersama dokter dan cabang kedua sesi. Lalu mengunci sesi (dan sesi asal bila pendaftaran adalah pengganti), lalu baris pasien. Otorisasi `approve`; transisi `pending_approval → registered`; sesi harus `isOpenForApproval()` (galat `appointments.session_closed`); `EnsureNoOverlappingAppointment` dengan teks petugas, mengecualikan pendaftaran ini dan pendaftaran asal yang akan dibatalkan. Mengisi `approved_by_user_id`, `approved_at`, nomor antrean dan urutan. Event + notifikasi `AppointmentApproved`. Bila pengganti: lihat `RescheduleAppointment::replaceOriginal` di bawah. Argumen terakhir wajib `WhatsappSendChoice`: bila Kirim, pesan DISETUJUI dibuat di transaksi yang sama untuk pendaftaran yang disetujui saja (pengganti ubah jadwal pasien: pendaftaran asal tidak mendapat pesan, D-849). Anggota ber-HP tanpa pilihan penerima membatalkan aksi (D-855). |
| `RejectAppointment` | Otorisasi `reject`; transisi `pending_approval → rejected`; `rejection_reason` wajib maks 255. Event dengan alasan + notifikasi `AppointmentRejected`. Argumen terakhir wajib `WhatsappSendChoice`; pesan DITOLAK membawa `rejection_reason`, yang disimpan di kaitan (D-854). |
| `CancelAppointment` | Mengunci bersama dokter dan cabang sesi, lalu sesi. Pembatalan oleh pasien (`by_staff=false`) atau petugas (`by_staff=true`). Otorisasi `cancel` / `cancelForStaff`; transisi ke `cancelled`. Petugas: `cancellation_reason` wajib maks 255, notifikasi `AppointmentCancelledByStaff`; ditolak pada galat `status` (`appointments.cancel_remaining_after_passed`, D-696) bila pendaftarannya pasien tersisa setelah sesi lewat. Pasien: tanpa alasan, tanpa notifikasi; wajib lolos `ensureSelfCancellationAllowed` (aturan di [spec.md §4](spec.md#4-aturan-bisnis)). Mengisi `cancelled_at` (UTC), `cancelled_by_user_id`. Audit `activity('appointments')` `cancel_appointment` dengan `method` ∈ `self_withdrawal`, `self_cancellation`, `staff_override`. Argumen `?WhatsappSendChoice` wajib terisi pada jalur petugas (pesan DIBATALKAN oleh petugas dengan `cancellation_reason`) dan harus kosong pada jalur pasien, yang tidak mengirim; pertukarannya melempar `LogicException` (D-846). |
| `CancelSessionAppointments` | Dipanggil `SaveSession` (milik [03](../03-schedule-sessions/backend.md)) saat sesi berubah ke Dibatalkan, sesudah kunci dokter, sesi, dan pasien. Menolak bila ada `in_service` (kunci `state`, `sessions.patient_in_service`). Membatalkan `pending_approval`, `registered`, `late`, dan `waiting` dengan pelaku petugas itu, alasan `appointments.cancelled_with_session_reason`, audit ber-`method` `session_cancelled`, dan notifikasi `AppointmentCancelledWithSession`. Mengembalikan pendaftaran yang dibatalkan; `queue_version` dinaikkan pemanggil. |
| `RecordAppointmentCancellation` | Bagian bersama `CancelAppointment`, `CancelSessionAppointments`, dan `CancelUndecidedAppointments`: status, `cancelled_at`, pembatal, alasan, satu event, dan audit `cancel_appointment` bila `method` diberikan (pembatalan oleh sistem tanpa audit). Kunci, pemeriksaan transisi, versi, dan notifikasi milik pemanggil. |
| `CancelUndecidedAppointments` | Dijalankan command tiap menit. Untuk sesi yang `ends_at`-nya sudah lewat dan punya pendaftaran `pending_approval`: batalkan tiap pendaftaran itu per sesi (sesi terkunci, kondisi dicek ulang), isi alasan `appointments.cancelled_by_system_reason`, `cancelled_by_user_id` null, event tanpa pelaku, notifikasi `AppointmentCancelledBySystem`. Mengembalikan jumlah yang dibatalkan. Untuk tiap pendaftaran yang dibatalkan, selalu mengantrekan pesan DIBATALKAN otomatis (tanpa pilihan petugas, `requested_by_user_id` kosong), termasuk pasien tanpa akun; notifikasi in-app tetap hanya untuk pemilik akun. |
| `RescheduleAppointment` | Jalur pasien (`byStaff=false`) dan petugas (`byStaff=true`). Mengunci bersama dokter dan cabang kedua sesi (satu query urut id per jenis), lalu sesi asal dan tujuan sekaligus, lalu baris pasien; otorisasi `reschedule` / `rescheduleForStaff`; memeriksa status asal (pasien: hanya `registered` dan sebelum batas ubah jadwal mandiri; petugas: `registered` atau `late`, dan `waiting` hanya pada sesi yang sudah lewat, D-697 lewat `staffMayMove`); menolak bila sudah ada pengganti `pending_approval`; pemeriksaan jam beririsan untuk pengganti tidak menghitung pendaftaran asal ini ([spec.md §4.3](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan) butir 6; pendaftaran aktif lain tetap dihitung); membuat pengganti lewat `CreateOnlineAppointment` (pasien) atau `CreateStaffAppointment` (petugas) dan mengisi `rescheduled_from_appointment_id`. Jalur petugas langsung memanggil `replaceOriginal`; jalur pasien hanya mencatat audit `reschedule_appointment` (`method` `self_request`) dan asal tetap berlaku. Argumen `?WhatsappSendChoice` mengikuti aturan yang sama dengan `CancelAppointment`: jalur petugas wajib, jalur pasien kosong. Pesan DIPINDAHKAN dibuat untuk pendaftaran pengganti di sesi tujuan dengan `reason` (D-854); pendaftaran asal tidak mendapat pesan. |
| `RescheduleAppointment::replaceOriginal` | Membatalkan pendaftaran asal karena pengganti berlaku: status `cancelled`, alasan "Dipindahkan ke {nomor pengganti}", alasan petugas digabung bila ada ("Dipindahkan ke {nomor}: {alasan}", dipotong agar muat 255 karakter; alasan utuh ada di audit), event, audit `reschedule_appointment` (`method` `staff_override` atau `approval`), notifikasi `AppointmentRescheduled` ke pemilik akun pengganti. Dipanggil juga oleh `ApproveAppointment`. Konstanta `STAFF_MOVABLE_STATUSES` = `registered`, `late`; `waiting` pada sesi yang sudah lewat ditambahkan `staffMayMove` (D-697). |
| `ApplyToSelectedAppointments` | Aksi massal (baris yang bentrok jam beririsan dilewati dengan alasan = pesan galat `ApproveAppointment`): memproses tiap id lewat Action tunggal dengan Policy, transaksi, audit, dan notifikasinya sendiri. Hanya id dalam lingkup izin yang dimuat (`operableBy`), diurut `created_at` lalu `id` naik. Baris yang gagal validasi dilewati dengan alasan; baris di luar lingkup/izin dan id yang tidak ada mendapat alasan netral yang sama (`appointments.selected_not_found`) agar keberadaan baris tidak bocor. Hasil per baris memakai `SelectedAppointmentOutcome`. Controller membangun closure per id yang memberi tiap baris `WhatsappSendChoice::forSelected` (id dalam `whatsapp_excluded_ids` berarti Jangan kirim); satu baris yang gagal, termasuk galat pilihan penerima, dilewati dengan alasannya dan baris lain tetap diproses. |
| `RecordAppointmentEvent` | `statusChanged(...)` dan `reordered(...)`; satu-satunya penulis `appointment_events`. |
| `GenerateAppointmentReference` | `BK-YYYYMMDD-NNNN` ([data.md §2](data.md#2-invarian)). Dipakai juga `AppointmentFactory` ([data.md §5](data.md#5-seederfactory-terkait)). |
| `Numbering\ReserveNextNumber` | Penomoran atomik berkunci via `number_sequences`; definisi di [../../03-data-model.md](../../03-data-model.md#5-transaksi--locking). |

Aksi petugas yang memicu pemberitahuan ke pasien: **setujui, tolak, pindah jadwal, batal oleh petugas, batal otomatis oleh sistem, dan batal sesi**. Aksi **tidak hadir** juga termasuk aturan pemberitahuan, tetapi ditulis di Action antrean (milik [../05-queue/backend.md](../05-queue/backend.md)). Pemberitahuan masuk ke lonceng website (kanal `database`) dan, untuk setujui, tolak, pindah jadwal, batal oleh petugas, batal otomatis, dan Tidak Hadir, juga ke WhatsApp lewat pilihan Kirim petugas (kiriman otomatis untuk batal otomatis); aturan kanal WhatsApp, pop-up konfirmasi "Kirim", pengirim, teks pesan, dan coba ulang dimiliki [../09-notifications/spec.md](../09-notifications/spec.md) dan [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) dan tidak disalin di sini. Aturan penerima (anggota atau akun induk) dimiliki [../01-auth-account/spec.md](../01-auth-account/spec.md#hp-anggota-dan-penerima-pemberitahuan). Alasan yang diisi petugas pada tolak, batal, dan pindah jadwal ikut dikirim ke WhatsApp pasien; karena itu kolom Alasan memuat petunjuk ([ui.md §4](ui.md#4-teks-ui-khusus-domain)). Isian pilihan dan route pratinjau penerima untuk pop-up sudah ada di server (§1.2, §2); pop-up di halaman petugas dan pesan batal sesi belum ada, pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

## 4. Policy & otorisasi

`App\Policies\AppointmentPolicy`. Pengecekan lingkup praktik memakai `User::canOperatePractice(dokter, cabang)` dan syarat dokter aktif (Superadmin dikecualikan dari syarat dokter aktif). Hasil `denyAsNotFound` = respons 404; `deny` = 403. Aturan lingkup per peran milik [../02-access-organization/spec.md](../02-access-organization/spec.md).

| Metode | Aturan |
|---|---|
| `create(user, patient?)` | Pengguna berperan `patient` + izin `appointments.book-own`; bila `patient` diberikan, harus milik akunnya, bila tidak 404. |
| `view`, `cancel`, `reschedule` | Sama dengan `create` untuk pasien milik akun. |
| `approve`, `reject`, `viewForStaff`, `cancelForStaff` | Izin `appointments.manage` (bila tidak, 403) dan praktik dokter+cabang sesi pendaftaran boleh dikelola dan dokter aktif (bila tidak, 404). |
| `rescheduleForStaff` | Seperti `approve`, ditambah dokter murni (berperan `doctor` tanpa `assistant`/`admin`/`superadmin`, `User::isClinicalOnlyDoctor()`) ditolak 403. |
| `createForStaff(user, session)` | Izin `appointments.manage` (403) dan lingkup praktik sesi + dokter aktif (404). Dipakai walk-in dan sesi tujuan ubah jadwal petugas. |
| `viewAny` | Izin `appointments.manage`; gerbang `staff.dashboard`, `staff.approvals.index`, dan aksi massal setujui. |
| `viewQueue`, `checkIn`, `startService`, `complete`, `markNoShow`, `restore` | Milik [05](../05-queue/backend.md) (izin `queue.manage`). |

Policy pasien untuk walk-in (`App\Policies\PatientPolicy`):

| Metode | Aturan |
|---|---|
| `viewAccountSearch` | Izin `appointments.manage` dan `patients.manage`. |
| `searchAccounts` | `viewAccountSearch` dan punya praktik yang boleh dikelola. |
| `viewWalkIn` | `viewAccountSearch` dan bukan dokter murni. |
| `searchWalkIn` | `viewWalkIn` dan punya praktik yang boleh dikelola. |
| `createForStaff(user, session)` | Izin `patients.manage` dan lingkup praktik sesi + dokter aktif. |

Pencarian pasien di panel walk-in mencakup **seluruh klinik, hanya identitas** (nama, No. RM, HP, akun pemilik; tanpa data klinis dan tanpa batas praktik). Pengguna tanpa `searchWalkIn` menerima daftar kosong, bukan galat. Pencarian memakai `Patient::searchIdentity`; aturan identitas pasien dan privasinya milik [../01-auth-account/spec.md](../01-auth-account/spec.md) dan [../../04-security-privacy.md](../../04-security-privacy.md#privasi).

Akibat gerbang peran: dokter murni tidak dapat membuka halaman walk-in, mendaftarkan pasien langsung, atau memindahkan jadwal pasien; ia tetap dapat menyetujui, menolak, dan membatalkan pendaftaran praktiknya. Akun yang berperan dokter sekaligus asisten, admin, atau Superadmin tidak terkena batas ini.

Syarat menyetujui sesi (dimiliki domain ini): `AppointmentSession::isOpenForApproval()` = status sesi `open` **dan** `ends_at` belum lewat (`ClinicClock::isSessionFinished`). Domain 03 menautkan aturan ini.

## 5. Resource & props Inertia

Resource menerapkan daftar putih kolom; tidak ada identitas pasien/akun lain yang dikirim ke pasien. Bentuk datar kecuali disebut.

| Halaman (`Inertia::render`) | Props utama | Resource |
|---|---|---|
| `patient/dashboard` | `upcomingAppointments`, `nextFollowUp` | `PatientDashboardAppointmentResource`: `id`, `reference_number`, `patient_name`, `doctor_name`, `branch_name`, `branch_timezone`, `starts_at`, `ends_at`, `status`, `status_label` |
| `patient/booking/create` | props jadwal publik (`branches`, `doctors`, `filters`, `bookingWindow`, `dates`, `sessions`, `server_time`; milik 03) + `familyMembers` (diri sendiri dulu, lalu `id` naik), `defaultPatientId`, `activeAppointments` (urut `id`), `rescheduleAppointment`, `bookingRules.self_cancellation_cutoff_minutes` | `BookingPatientResource`, `BookingActiveAppointmentResource`, `RescheduleAppointmentResource` |
| `patient/appointments/show` | `appointment`, `events`, `bookingRules` | `PatientAppointmentDetailResource`, `PatientAppointmentEventResource` |
| `staff/dashboard` | `pendingApprovalsReminderCount`, `dashboardCounts`, `todaySessions` (urut `starts_at`, lalu `id`), `handledDoctors` (urut `doctor_id`, lalu `branch_id`), `nextQueueSessionId`, `needsAttention` (kunci `sessions` bagi pemegang `schedules.manage`, kunci `appointments` bagi pemegang `queue.manage`; tidak ada bila pengguna tidak memegang keduanya; [ui.md §2.7](ui.md#27-dashboard-petugas-staffdashboard) butir 1a dan 1b) | `StaffDashboardResource` (`needsAttention`: `NeedsAttentionResource`) |
| `staff/approvals/index` | `approvals` (paginator), `doctors`, `filters` | `AppointmentApprovalResource` |
| `staff/appointments/show` | `appointment`, `events` | `StaffAppointmentDetailResource`, `StaffAppointmentEventResource` |
| `staff/walk-in/create` | props jadwal publik + `rescheduleAppointment`, `selectedPatient`, `activeAppointments` (urut `id`), `bookingRules`, `familyRelationships` | `WalkInPatientResource`, `EnumOptionResource` |
| `dashboard` | `reason`, `title`, `message` | (array biasa) |

Flash Inertia: `booking` (ringkasan sukses pasien: `BookingSummaryResource` = `appointment` + `session`; `session` berbentuk sesi jadwal publik, termasuk `delay_minutes`, milik [03](../03-schedule-sessions/backend.md#jadwal-publik)), `walkInBooking` (`WalkInBookingResource`), `walkInAlternatives` (daftar `WalkInAlternativeSessionResource`), `toast` (`{type, message}`), `similar_patients` (koleksi `WalkInPatientResource`) dan `similar_reason` (`nik` atau `identity`) pada peringatan pasien mirip di walk-in (§7).

Rincian kolom:

- **`PatientAppointmentDetailResource`**: `id`, `reference_number`, `patient_name`, `doctor_name`, `branch_name`, `branch_timezone`, `starts_at`, `ends_at`, `status`, `status_label`, `queue_number`, `rejection_reason`, `cancellation_reason`, `can_cancel`, `can_reschedule`, `cancellation_cutoff_passed`, `has_pending_reschedule`.
  - `can_cancel`: `pending_approval` selama sesi belum selesai; `registered` selama belum lewat batas pembatalan mandiri; status lain false.
  - `can_reschedule`: status `registered`, belum lewat batas, dan tidak ada pengganti `pending_approval`.
  - `has_pending_reschedule`: ada pengganti `pending_approval` dan status asal bukan `cancelled`/`no_show`.
- **`PatientAppointmentEventResource`** (riwayat status pasien): hanya event `status_changed`, urut `occurred_at` lalu `id`. Kolom: `id`, `to_status`, `to_status_label`, `reason`, `occurred_at`. Nama pelaku tidak dikirim.
- **`StaffAppointmentDetailResource`**: semua status dapat dilihat sesuai lingkup. Kolom: `id`, `reference_number`, `source`, `source_label`, `status`, `status_label`, `queue_number`, `rejection_reason`, `cancellation_reason`, `patient_name`, `medical_record_number`, `doctor_name`, `branch_name`, `branch_timezone`, `starts_at`, `ends_at`, `can_cancel`, `can_reschedule`, `has_pending_reschedule`, `visit_url`, `patient_url`; kunci kondisional `can_mark_no_show` dan `no_show_notice` hanya bagi pasien tersisa setelah sesi lewat (PK-38, D-699).
  - `can_cancel`: transisi ke `cancelled` sah dari status sekarang (`pending_approval`, `registered`, `waiting`, `late`), tanpa batas waktu, tetapi false bagi pasien tersisa setelah sesi lewat (D-696).
  - `can_reschedule`: `RescheduleAppointment::staffMayMove` (status `registered` atau `late`, atau pasien tersisa setelah sesi lewat termasuk `waiting`, D-697), tidak ada pengganti `pending_approval`, dan Policy `rescheduleForStaff` lolos.
  - `can_mark_no_show`: true bagi pasien tersisa setelah sesi lewat dan pengguna boleh menjalankan antrean praktik itu; `no_show_notice` = `queue.no_show_remaining_notice`.
  - `visit_url`: tautan kunjungan hanya bila kunjungan sudah ada dan Policy `view` kunjungan lolos, selain itu null. `patient_url`: tautan ke halaman pasien hanya bila Policy lolos, selain itu null.
  - Tidak memuat nomor HP, NIK, atau nama pelaku.
- **`StaffAppointmentEventResource`**: sama dengan resource pasien.
- **`AppointmentApprovalResource`** (satu baris daftar persetujuan): `id`, `reference_number`, `source`, `source_label`, `status`, `status_label`, `created_at`, `is_priority`, `patient` {`id`, `name`, `medical_record_number`}, `session` {`id`, `doctor_id`, `doctor_name`, `branch_id`, `branch_name`, `branch_timezone`, `starts_at`, `ends_at`, `state`, `state_label`, `capacity`, `filled_capacity`, `remaining_capacity`, `is_running`, `is_finished`}, `original_ended`, `events`.
  - `original_ended`: bila pendaftaran adalah pengganti dan pendaftaran asal berstatus `cancelled` atau `no_show`: {`status`, `label`, `note`} dengan `note` `appointments.approval_origin_cancelled` / `approval_origin_no_show`; selain itu null.
  - `is_priority`: sesi pendaftaran berjalan atau mulai hari ini; baris prioritas selalu diurut lebih dulu.
  - Daftar hanya memuat `pending_approval` dalam lingkup `operableBy`, tanpa batas tanggal.
- **`DashboardCountsResource`**: `pending_approval`, `registered_today`, `waiting`, `completed_today`. Definisi hitungan di [spec.md §4](spec.md#4-aturan-bisnis).
- **Kartu pengingat “perlu ditangani”, jenis sesi berpasien (PK-26, D-692, D-693):** `NeedsAttentionSessions::build($user)` (`app/Support/NeedsAttentionSessions.php`; `LIMIT` = 5) satu query: sesi dengan `attention_reason`, `state` bukan Dibatalkan, ada pendaftaran `consumingCapacity`, `notPassed()` (`AppointmentSession::scopeNotPassed`), dan praktik dalam `DoctorBranch::operableBy($user, 'schedules.manage')`; urut `starts_at` lalu `id`, nama dokter dan cabang lewat join, `appointment_count` lewat `withCount`, total lewat `COUNT(*) OVER ()`; `null` bila tanpa `schedules.manage`. `StaffDashboardData::build` dan `AssistantCalendarData::build` memuatnya (kunci `needs_attention`); `NeedsAttentionResource::props` menjadikannya `needsAttention.sessions` {`rows`, `total`} (baris: `session_id`, `doctor_id`, `branch_id`, `date`, `date_label`, `time_label`, `doctor_name`, `branch_name`, `appointment_count`, `reason`, `reason_label`; tanpa data pasien) dan tidak mengirim kuncinya bila tanpa izin. Kelas ini hanya membaca; penanda dipasang dan dikosongkan `ReconcileAffectedSessions` dan `SaveSession` ([Jadwal dan sesi: backend §3](../03-schedule-sessions/backend.md#3-action), D-670), jadi baris hilang pada bacaan berikutnya tanpa query tambahan. 
- **Kartu pengingat “perlu ditangani”, jenis pasien tersisa setelah sesi lewat (PK-38, D-696..D-699):** `RemainingPatientsAfterPassed::build($user)` (`app/Support/RemainingPatientsAfterPassed.php`; `LIMIT` = 5) satu query: pendaftaran Terdaftar, Terlambat, atau Menunggu pada sesi `passed()` (`AppointmentSession::scopePassed`, kebalikan `scopeNotPassed`; predikat per baris `EnsureSessionAllowsQueueAction::isRemainingAfterPassed`, dasar D-635) dan bukan sesi Dibatalkan, dalam `DoctorBranch::operableBy($user, 'queue.manage')`; urut `starts_at` sesi, `sort_order`, lalu id; `can_reschedule` per baris dari satu subquery hak `appointments.manage` pada praktik itu, bukan dokter murni, dan tanpa pengganti `pending_approval` (tanpa Policy per baris); `null` bila tanpa `queue.manage`. `NeedsAttentionResource::props` menjadikannya `needsAttention.appointments` {`rows`, `total`, `no_show_notice`}; baris: `appointment_id`, `session_id`, `doctor_id`, `branch_id`, `patient_name`, `queue_number`, `status`, `status_label`, `date`, `date_label`, `time_label`, `doctor_name`, `branch_name`, `can_reschedule` (tanpa NIK, telepon, alamat, atau nomor RM); kuncinya tidak dikirim bila tanpa izin. Perilaku antrean: [../05-queue/spec.md](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat); aturannya di [spec.md §4.13.6](spec.md#413-dashboard-petugas). Kartu yang sama dipakai kalender asisten, tetapi di sana kartu seluruhnya hanya bagi pemegang `schedules.manage` (`AssistantCalendarData::attentionCards`; D-529): tanpa hak itu `needsAttention` tidak ada, dan jenis ini di dalamnya tetap menurut `queue.manage`. Di dashboard petugas (`StaffDashboardData`) jenis ini tetap bagi pemegang `queue.manage` walau tanpa `schedules.manage`. Kontrak payload kalender dimiliki [../08-assistant-calendar/backend.md](../08-assistant-calendar/backend.md).
- **`DashboardSessionResource`** (baris "Sesi hari ini"): opsi sesi antrean (milik 05) + `capacity`, `filled_capacity`, `remaining_capacity`, `current_queue_number`, `queue_url` (null bila tanpa izin `queue.manage`).
- **`WalkInPatientResource`** (hasil pencarian): `id`, `name`, `medical_record_number`, `phone`, `account_user_id`, `relationship_to_account`, `relationship_label`, `account_name`, `account_phone`. **`WalkInAccountResource`**: `id`, `name`, `phone`.
- **`WalkInAlternativeSessionResource`**: `id`, `doctor_id`, `branch_id`, `starts_at`, `ends_at`, `state`, `capacity`, `filled_capacity`, `remaining_capacity`, `doctor_name`, `branch_name`, `branch_timezone`, `state_label`, `is_running`, `is_finished`, `is_full`, `can_book`.
- **`WalkInBookingResource`**: `appointment` (ringkasan + `medical_record_number`, `queue_number`, `created_by_name`), `session`, `queue` (baris antrean sesi: `id`, `queue_number`, `patient_name`, `status`, `status_label`, `is_new`), `temporary_account_message` (hanya bila mode `temporary_account`).
- **`RescheduleAppointmentResource`**: kartu "Jadwal saat ini" (pendaftaran asal) + `reschedule_deadline_at` (jalur pasien: `starts_at` dikurangi batas ubah jadwal mandiri; jalur petugas: null).

`Staff\DashboardController::entry` (route `dashboard`) memilih tujuan: pengguna dengan izin `viewAny` pendaftaran → redirect `staff.dashboard`; pengguna yang boleh mendaftar sebagai pasien (Policy `create`) → beranda pasien; selain itu halaman keterangan `dashboard` dengan `reason` ∈ `no_branch` (Admin tanpa cabang), `no_role`, `no_access` dan teks `lang/id/dashboard.php`. `staff.dashboard` untuk asisten murni (`usesAssistantCalendar()`) merender kalender `staff/assistant-dashboard` milik [../08-assistant-calendar/backend.md](../08-assistant-calendar/backend.md); selain itu dashboard kartu angka di bawah. `StaffDashboardData` bersifat baca-saja (tidak memanggil `MarkLateAppointments`) dan memakai agregasi SQL `GROUP BY status`.

## 6. Job/Command/Notification/Scheduler

| Komponen | Keterangan |
|---|---|
| Command `app:cancel-undecided-appointments` (`CancelUndecidedAppointmentsCommand`) | Menjalankan `CancelUndecidedAppointments`. Dijadwalkan `everyMinute()` di `routes/console.php`. |
| Command `app:mark-late-appointments` | Milik [05](../05-queue/backend.md#6-jobcommandnotificationscheduler), termasuk rumus batas yang memuat jadwal mundur. |
| Notifikasi website | `AppointmentApproved`, `AppointmentRejected`, `AppointmentCancelledByStaff`, `AppointmentCancelledBySystem`, `AppointmentCancelledWithSession`, `AppointmentRescheduled`; semua kanal `database`, dikirim `afterCommit`. Isi, penerima, dan teks milik [../09-notifications/backend.md](../09-notifications/backend.md). Pasien tanpa akun tidak menerima notifikasi website. |
| Pembatalan sesi | `SaveSession` (milik [03](../03-schedule-sessions/backend.md)) memanggil `CancelSessionAppointments`: pendaftaran berjalan dibatalkan, kuota kembali, dan pemilik akun mendapat `AppointmentCancelledWithSession` ([spec.md §4.9](spec.md#49-sesi-dibatalkan)). `SessionChanged` tidak dikirim pada pembatalan. Pemberitahuan WhatsApp DIBATALKAN karena sesi dibatalkan dikirim sesuai pilihan petugas di pop-up (D-857; [03](../03-schedule-sessions/backend.md), [09](../09-notifications/backend.md) §6.3). |
| Antrean/queue job | Tidak ada job khusus domain ini. |

## 7. Kode galat & pesan

Pelanggaran aturan bisnis dilempar sebagai `ValidationException` (HTTP 422 pada Inertia/JSON), satu kunci galat dan satu pesan, tanpa menyebut pasien lain pada akun yang sama. Pelanggaran izin: 403/404 mengikuti [../../04-security-privacy.md](../../04-security-privacy.md#otorisasi-berlapis).

| Kunci galat | Pesan (`lang/id/appointments.php`) | Pemicu |
|---|---|---|
| `appointment_session_id` | "Sesi ini sudah ditutup" (`session_closed`) | Praktik tidak aktif; sesi bukan `open`; sesi sudah selesai (daftar, setujui) |
| `appointment_session_id` | "Pendaftaran paling jauh :months bulan ke depan. Silakan pilih sesi lain." (`beyond_horizon`) | Sesi melewati horizon (12 bulan) |
| `patient_id` | ":name sudah terdaftar di sesi ini (:status)" (`duplicate`) | Pasien sudah punya pendaftaran aktif di sesi |
| `patient_id` | ":name sudah punya pendaftaran lain di jam yang sama: :date :time di :branch. Pilih sesi lain." (`overlapping_booking`) | Jalur pasien (daftar daring, pindah jadwal mandiri): pasien punya pendaftaran berjalan lain yang jam sesinya beririsan, di cabang mana pun ([spec.md §4.3](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan)) |
| `patient_id` | ":name sudah punya pendaftaran lain di jam yang sama: :reference_number, :date :time di :branch. Pilih sesi lain." (`overlapping_booking_staff`) | Jalur petugas (walk-in, pindah jadwal petugas, setujui tunggal dan massal) |
| `status` | sama dengan baris sebelumnya (`overlapping_booking_staff`) | Pulihkan antrean dari Tidak Hadir |
| `start_time` | "Jam sesi tidak bisa diubah karena :name sudah punya pendaftaran lain di jam itu: :reference_number, :date :time di :branch." (`sessions.patient_overlap`, milik 03) | Geser jam atau tanggal sesi |
| `appointment_session_id` | "Kuota sesi ini sudah penuh. Silakan pilih sesi lain." (`capacity_full`, `AppointmentCapacityExceeded`) | Kuota penuh. Jalur petugas/walk-in: respons 422 juga membawa `alternativeSessions` |
| `similar_patient` | "Kemungkinan pasien yang sama." (`patients.similar_patient`, `SimilarPatientsFound`) | Walk-in `offline` atau `family_member` mirip pasien lain. JSON: status 409 dengan `similar_patients` (koleksi `WalkInPatientResource`) dan `similar_reason` (`nik` atau `identity`). Inertia: kembali ke halaman dengan isian lama dan flash berisi dua nilai yang sama. NIK pasien lain tidak dikirim |
| `nik` | "NIK ini sudah dipakai pasien lain." (`patients.nik_taken`) | Walk-in: NIK yang sama baru saja disimpan permintaan lain yang serentak |
| `patient_id` | "Pasien yang dipilih tidak tersedia dalam akun Anda. Silakan pilih pasien lain." (`patient_unavailable`) | Pasien bukan milik akun |
| `status` | `Status pendaftaran tidak dapat diubah dari "<label asal>" ke "<label tujuan>".` | Transisi tidak sah (`ensureCanTransitionTo`) |
| `status` | "Pendaftaran hanya dapat ditarik saat menunggu persetujuan atau dibatalkan saat terdaftar." (`self_cancellation_status`) | Pasien membatalkan dari status lain |
| `appointment_session_id` | "Sesi ini sudah selesai. Pendaftaran tidak dapat ditarik." (`withdrawal_closed`) | Menarik pendaftaran menunggu setelah sesi selesai |
| `appointment_session_id` | "Pembatalan mandiri paling lambat :minutes menit sebelum sesi dimulai. Silakan hubungi klinik." (`cancellation_cutoff`) | Batal mandiri melewati batas |
| `status` | "Hanya pendaftaran berstatus Terdaftar yang dapat diubah jadwalnya." (`reschedule_status`) | Ubah jadwal mandiri dari status lain |
| `status` | "Pendaftaran ini tidak dapat dipindahkan karena pasien sudah check-in atau pendaftaran sudah selesai." (`reschedule_status_staff`) | Pindah oleh petugas dari status di luar `registered`/`late`, kecuali pasien tersisa setelah sesi lewat (D-697) |
| `status` | "Pendaftaran pada sesi yang sudah lewat tidak dapat dibatalkan. Pilih Tandai Tidak Hadir atau Pindah jadwal." (`cancel_remaining_after_passed`) | Petugas membatalkan pasien tersisa setelah sesi lewat (D-696) |
| `status` | "Ubah jadwal mandiri paling lambat :minutes menit sebelum sesi dimulai. Silakan hubungi klinik." (`reschedule_cutoff`) | Ubah jadwal mandiri melewati batas |
| `status` | "Permintaan ubah jadwal untuk pendaftaran ini masih menunggu persetujuan." (`reschedule_pending`) | Sudah ada pengganti `pending_approval` |
| `status` | "Pendaftaran tidak dapat disetujui karena jadwal lama :reference_number sudah berjalan." (`reschedule_original_in_progress`) | Menyetujui pengganti saat pendaftaran asal sudah berjalan |
| `rejection_reason` / `cancellation_reason` | pesan validasi standar | Alasan kosong atau lebih dari 255 karakter |

`:date` = hari dan tanggal ("Senin, 21 Desember 2026"), `:time` = rentang jam dan zona ("09.00–10.00 WIB"), `:branch` = nama cabang apa adanya; semua dalam zona cabang sesi yang bentrok.

Pesan sukses (toast dari flash): `appointments.approved` ("Pendaftaran :name disetujui. Nomor antrean :number."), `rejected` ("Pendaftaran :name ditolak."), `cancelled` ("Pendaftaran :name dibatalkan."), `withdrawn` ("Pendaftaran :name ditarik."), `approved_selected` (`all`/`some`/`none`: ":processed pendaftaran disetujui[, :skipped dilewati. Alasan: :reasons]"). Teks otomatis di kolom alasan: `reschedule_cancellation_reason` ("Dipindahkan ke :reference_number"), `cancelled_by_system_reason` ("Sesi telah selesai sebelum pendaftaran diputuskan."). Teks isi notifikasi (`*_notification`) dan galat kalender (`appointments.calendar.*`) milik 09 dan 08.

Konfigurasi yang dipakai (`config/clinic.php`): `booking_horizon_months` (12), `self_cancellation_cutoff_minutes` (60; juga dipakai batas ubah jadwal mandiri sebagai aturan sementara, lihat [spec.md §8](spec.md#8-hal-terbuka)), `alternative_sessions_max` (5), `polling_requests_per_minute` (120).

## 8. Path kode

| Hal | Path |
|---|---|
| Route | `routes/web.php`, `routes/staff.php`, `routes/polling.php`, `routes/console.php` |
| Action | `app/Actions/Appointments/`, `app/Actions/Numbering/ReserveNextNumber.php` |
| Controller | `app/Http/Controllers/Patient/{Appointment,Booking,Dashboard}Controller.php`, `app/Http/Controllers/Staff/{AppointmentApproval,AppointmentCancellation,Appointment,AppointmentReschedule,WalkIn,Dashboard}Controller.php`, `app/Http/Controllers/HomeController.php`, `app/Http/Controllers/Polling/MyAppointmentStatusController.php` |
| FormRequest | `app/Http/Requests/Patient/`, `app/Http/Requests/Staff/` (nama di §2), `app/Http/Requests/Concerns/ResolvesRescheduleAppointment.php` |
| Policy | `app/Policies/AppointmentPolicy.php`, `app/Policies/PatientPolicy.php` |
| Model dan enum | `app/Models/Appointment.php`, `app/Models/AppointmentEvent.php`, `app/Enums/Appointment*.php`, `app/Enums/SelectedAppointmentOutcome.php` |
| Pengecualian | `app/Exceptions/AppointmentCapacityExceeded.php`, `app/Exceptions/SimilarPatientsFound.php` |
| Resource | `app/Http/Resources/` (nama di §5) |
| Data dashboard | `app/Support/StaffDashboardData.php`, `app/Support/ClinicClock.php` |
| Command | `app/Console/Commands/CancelUndecidedAppointmentsCommand.php` |
| Teks | `lang/id/appointments.php`, `lang/id/dashboard.php` |
