# Kalender asisten — backend

| Kunci | Isi |
|---|---|
| Tujuan | Menyatakan route, validasi, otorisasi, props Inertia, dan JSON panel milik kalender asisten, serta route domain lain yang dipanggil kalender. |
| Sumber kebenaran | `routes/staff.php`, `app/Http/Controllers/Staff/DashboardController.php`, `CalendarAppointmentController.php`, `CalendarVisitHistoryController.php`, `app/Http/Requests/Staff/AssistantCalendarRequest.php`, `app/Support/AssistantCalendarData.php`, `app/Http/Resources/{AssistantCalendarResource, CalendarAppointmentDetailResource, CalendarWizardResource, CalendarVisitHistoryResource}.php`, `app/Policies/AppointmentPolicy.php`, `app/Models/User.php`, `lang/id/appointments.php`, `lang/id/queue.php`. |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [data.md](data.md), [ui.md](ui.md), [ui-calendar-grid.md](ui-calendar-grid.md), [ui-panels.md](ui-panels.md), [tests.md](tests.md), [../04-booking/backend.md](../04-booking/backend.md), [../05-queue/backend.md](../05-queue/backend.md), [../06-clinical-records/backend.md](../06-clinical-records/backend.md), [../02-access-organization/backend.md](../02-access-organization/backend.md). |

## 1. Route

### Milik kalender

| Nama | Metode dan path | Controller | Izin di route | Keluaran |
|---|---|---|---|---|
| `staff.dashboard` | `GET staff/dashboard` | `DashboardController@index` | `can('viewAny', Appointment::class)` (= izin `appointments.manage`) | Inertia `staff/assistant-dashboard` bila `User::usesAssistantCalendar()`; selain itu `staff/dashboard` (halaman lain, bukan kalender) |
| `staff.calendar.appointments.show` | `GET staff/calendar/appointments/{appointment}` | `CalendarAppointmentController@show` | `whereNumber('appointment')` + `can('viewForStaff', 'appointment')` | JSON detail untuk panel Detail |
| `staff.calendar.appointments.visit-history` | `GET staff/calendar/appointments/{appointment}/visit-history` | `CalendarVisitHistoryController@index` | `whereNumber('appointment')` + `can('viewForStaff', 'appointment')` + `can('medical-records.view')` | JSON riwayat untuk panel Riwayat |

`routes/staff.php:70–73`. Pemilihan varian: `User::usesAssistantCalendar()` benar untuk pengguna berperan `assistant` yang bukan `doctor`, `admin`, atau `superadmin` (`app/Models/User.php:149–152`). Akun ganda tetap memakai `staff/dashboard`. Pilihan kalender untuk akun ganda: lihat [09-open-items.md](../../09-open-items.md) [OQ-68](../../09-open-items.md#oq-68) (terbuka).

### Route domain lain yang dipanggil kalender

Kalender tidak mendefinisikan ulang aksi ini; aturan, validasi, dan transaksinya milik domain pemilik.

| Aksi di kalender | Route | Pemilik |
|---|---|---|
| Setujui, Tolak (kotak menunggu, panel Detail, daftar sesi) | `POST staff/appointments/{appointment}/approve`, `.../reject` | [../04-booking/backend.md](../04-booking/backend.md) |
| Batalkan pendaftaran (dialog konfirmasi) | `POST staff/appointments/{appointment}/cancel` (`staff.appointments.cancel`) | [../04-booking/backend.md](../04-booking/backend.md) |
| Pindah jadwal (drag antar sesi, "Pindahkan…") | `POST staff/appointments/{appointment}/reschedule`; kalender mengirim `appointment_session_id` dan `reason` lewat `postJson`; 201 membawa `booking`, 422 membawa `alternativeSessions` | [../04-booking/backend.md](../04-booking/backend.md) |
| Urut ulang dalam sesi | `POST staff/queue/{session}/reorder` (`staff.queue.reorder`) dengan `ordered_appointment_ids` dan `reason` lewat Inertia | [../05-queue/backend.md](../05-queue/backend.md) |
| Check-in, Panggil, Selesai, Tandai Tidak Hadir, Pulihkan | `POST staff/appointments/{appointment}/check-in`, `/call`, `/complete`, `/no-show`, `/restore` | [../05-queue/backend.md](../05-queue/backend.md) |
| Daftar walk-in dari panel | `POST staff/walk-in` (`staff.walk-in.store`); 201 → hasil, 422 → masalah + sesi alternatif | [../04-booking/backend.md](../04-booking/backend.md) |
| Pencarian pasien dan akun di panel walk-in | `GET staff/walk-in/patients`, `GET staff/walk-in/accounts` | [../04-booking/backend.md](../04-booking/backend.md) (pencarian lintas klinik: [../01-auth-account/spec.md](../01-auth-account/spec.md)) |
| Halaman walk-in terpisah (menu samping "Daftar walk-in") | `GET staff/walk-in/create` (`staff.walk-in.create`) | [../04-booking/backend.md](../04-booking/backend.md) |
| Simpan catatan pemeriksaan | `PATCH staff/visits/{visit}/medical-record` (`staff.visits.medical-record.update`) | [../06-clinical-records/backend.md](../06-clinical-records/backend.md) |
| Ajukan perubahan catatan | `POST staff/visits/{visit}/medical-record/change-requests` | [../06-clinical-records/backend.md](../06-clinical-records/backend.md) |
| Atur visibilitas bagian catatan | `PUT staff/visits/{visit}/medical-record/visibility` | [../06-clinical-records/backend.md](../06-clinical-records/backend.md) |
| Unggah lampiran | `POST staff/visits/{visit}/files` (`staff.visits.files.store`) | [../06-clinical-records/backend.md](../06-clinical-records/backend.md) |
| Tombol "N menunggu" | `GET staff/approvals` (`staff.approvals.index`) | [../04-booking/backend.md](../04-booking/backend.md) |

Rantai simpan wizard: PATCH catatan, lalu POST permintaan perubahan, lalu PUT visibilitas, berurutan; bila yang terakhir gagal, perubahan sebelumnya sudah tersimpan ([ui-panels.md](ui-panels.md) §3.11).

Kalender tidak memakai route `staff.doctors.late-tolerance.update`; pengaturan toleransi terlambat milik [../03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md).

## 2. FormRequest

`AssistantCalendarRequest` (`app/Http/Requests/Staff/AssistantCalendarRequest.php`), hanya diresolve di varian kalender (`DashboardController::assistantCalendar`); varian `staff/dashboard` tidak memvalidasi query ini.

| Field query | Aturan | Bawaan |
|---|---|---|
| `date` | `sometimes`, `required`, `date_format:Y-m-d`; tanggal lampau dan mendatang diterima | hari ini di zona sumbu |
| `view` | `sometimes`, `in:day,week` | `day` |
| `doctor_id` | `nullable`, `integer`; setelah validasi dasar lolos, harus ada pada `DoctorBranch::operableBy($user, 'appointments.manage')`, bila tidak gagal dengan aturan `in` | semua dokter (Hari); dokter pertama dalam cakupan, urut `doctor_id` (Minggu) |

`authorize()` selalu benar karena izin ditegakkan route dan cakupan. Nilai bawaan tidak ditulis ke URL oleh klien ([ui.md](ui.md) §2.2).

JSON panel (`show`, `visit-history`) tidak memakai FormRequest; keduanya hanya membaca model dari route binding. Validasi aksi (alasan, urutan, payload walk-in, field catatan) milik domain pemilik route di §1.

## 3. Action

Tidak ada Action milik kalender. Pembaca data:

| Kelas | Tugas |
|---|---|
| `App\Support\AssistantCalendarData` | Menyusun kolom (satu per dokter untuk Hari, urut `doctor_id`; satu per hari untuk Minggu), sesi, kotak, kotak menunggu, cuti, sumbu, dan hitungan; murni baca |
| `App\Support\StaffDashboardData::reminderCount` | Jumlah pendaftaran menunggu pada sesi hari ini atau yang sedang berjalan dalam cakupan (BOOK-17) |
| `App\Support\StaffQueueData::ROW_STATUSES` | Status yang tampil sebagai kotak berantrean |
| `ReorderQueue::REORDERABLE_STATUSES` | Status yang boleh diurut ulang: Terdaftar, Menunggu, Terlambat |
| `RescheduleAppointment::STAFF_MOVABLE_STATUSES`, `RescheduleAppointment::staffMayMove` | Status yang boleh dipindah petugas: Terdaftar, Terlambat; `staffMayMove` menambah pasien Menunggu pada sesi yang sudah lewat (D-697) |
| `SaveMedicalRecord::DELEGABLE_FIELDS` | Tujuh field catatan yang dikenal wizard |

Aturan penyusunan:

- Cakupan: sesi dibatasi `whereExists` terhadap `DoctorBranch::operableBy($user, 'appointments.manage')`; asisten hanya mendapat pasangan dokter dan cabang yang assignment-nya berstatus aktif (`app/Models/DoctorBranch.php:39–41`).
- Hari: sesi non-batal yang beririsan dengan hari kolom ikut tampil; cuti dipetakan ke irisan hari lewat `columnExceptions` (`AssistantCalendarData.php:236`).
- Tampilan Minggu: Senin sampai Minggu satu dokter, bawaan dokter pertama (urut `doctor_id`).
- Sumbu: zona = zona cabang pertama (urut `branch_id`) dalam cakupan; tanpa praktik memakai `config('clinic.timezone')`; `DEFAULT_AXIS = [8, 17]`.
- Urutan kotak berantrean: `sort_order` lalu `id`. Urutan kotak menunggu: `created_at` lalu `id`.
- Anggaran query halaman, penyusun data, dan JSON panel dijaga test dan tetap terhadap jumlah dokter, sesi, dan pasien: nilai di [data.md](data.md) §2 Anggaran query, test di [tests.md](tests.md) §2 butir Keamanan 6.

## 4. Policy & otorisasi

| Pemeriksaan | Sumber | Hasil bila gagal |
|---|---|---|
| Halaman `staff.dashboard` | `AppointmentPolicy::viewAny` → izin `appointments.manage` | 403 |
| JSON detail dan riwayat | `AppointmentPolicy::viewForStaff` = `approve`: izin `appointments.manage` + dokter aktif (kecuali Superadmin) + `User::canOperatePractice(dokter, cabang)` (`AppointmentPolicy.php:90–98`) | tanpa izin 403; di luar cakupan atau dokter nonaktif 404 (`denyAsNotFound`) |
| Riwayat kunjungan | tambahan `medical-records.view` dan `Visit::clinicallyViewableBy($user)` | 403 / baris kunjungan di luar cakupan klinis tidak dikirim |
| Aksi pada kotak | `AppointmentPolicy::approve/reject/cancelForStaff` (izin `appointments.manage`), `operateQueue` (izin `queue.manage`) | 403 / 404 seperti di atas |

Izin yang dihitung sekali per respons halaman (`AssistantCalendarResource::toArray`), bukan per sesi atau per kotak, karena cakupan praktik sudah dijamin query sesi:

| Kunci | Rumus |
|---|---|
| `walk_in` | `appointments.manage` dan `viewWalkIn(Patient)` |
| `reschedule` | `appointments.manage` dan bukan `isClinicalOnlyDoctor()` |
| `reorder` | `queue.manage` |
| `approve` | `appointments.manage` |

Aturan peran:

- Asisten hanya melihat pasangan dokter dan cabang dari undangan yang assignment-nya aktif.
- Superadmin tidak memakai varian kalender. Isi wizard pemeriksaan tidak dikirim kepadanya (`wizard` tidak aktif, `reason: forbidden`), sedangkan `visit_url` tetap dikirim; riwayat kunjungan di kalender dibacanya dan dicatat ([06 §4.14](../06-clinical-records/spec.md)).
- Dokter murni tidak mendaftarkan walk-in dan tidak memindahkan jadwal; akunnya memakai `staff/dashboard`.
- Panel Detail memakai memo Policy per kelompok sehingga setiap kelompok diperiksa sekali (`CalendarAppointmentDetailResource`).
- Wizard: mode `direct` bila `VisitPolicy::updateMedicalRecord` mengizinkan; dokter pemilik mendapat semua field; asisten mendapat irisan `allowed_fields` delegasi berlaku (`MedicalEditDelegation::effectiveFor`) dengan `DELEGABLE_FIELDS`; mode `request_change` bila `MedicalChangeRequest` boleh dibuat; selain itu `unavailable` (`CalendarWizardResource::toArray`).
- Hak sunting rekam medis akun yang memegang peran dokter dan asisten sekaligus berjalan lewat izin edit dokter pemberi (jalur asisten) pada kunjungan di praktik penugasannya; aturannya di [06-clinical-records/spec.md](../06-clinical-records/spec.md) §4.4. Pilihan halaman kalender untuk akun ganda tetap [OQ-68](../../09-open-items.md#oq-68).
- Pembuatan catatan pertama oleh asisten tanpa delegasi: [OQ-67](../../09-open-items.md#oq-67) di [09-open-items.md](../../09-open-items.md), terbuka. Sekarang wizard berstatus `unavailable` bila catatan belum ada (`CalendarWizardResource.php:46–52`).

## 5. Resource & props Inertia

### Props halaman `staff/assistant-dashboard` (`AssistantCalendarResource`)

| Prop | Isi |
|---|---|
| `pendingApprovalsReminderCount` | `int` |
| `calendarFilters` | `{date, view, doctor_id}` hasil validasi |
| `calendarDoctors` | dokter dalam cakupan, dikelompokkan per `doctor_id` (`SessionDoctorResource`) |
| `familyRelationships` | pilihan hubungan keluarga tanpa `Self`, untuk panel walk-in |
| `bookingRules` | `{self_cancellation_cutoff_minutes}` untuk ringkasan di panel walk-in |
| `calendar` | `{timezone, today, axis, appointment_count, columns[]}` |
| `needsAttention` | Kartu "perlu ditangani" (kunci `sessions` dan `appointments`), hanya bagi pemegang `schedules.manage`; rinciannya di bawah (Kartu "perlu ditangani") |

Kolom: `{key, date, doctor{id, display_name}, patient_count, sessions[], exceptions[]}`; `exceptions[]` = `{branch_name, reason, start_minute, end_minute}`.

Sesi: `id, doctor_name, branch_name, branch_timezone, starts_at, ends_at, start_minute, end_minute, continues_before, continues_after, state, state_label, is_running, capacity, filled_capacity, remaining_capacity, delay_minutes, past_hours_unserved_count, walk_in{available, reason}, move_target{available, reason}, can_reorder, appointments[], pending_appointments[]`.

Alasan `walk_in` dan `move_target` mengikuti urutan: tanpa izin (`forbidden`), sesi tidak `open` (`closed`), sudah selesai (`finished`), kuota habis (`full`); tersedia bila tidak ada alasan (`AssistantCalendarResource::availability`).

Kotak berantrean: `id, is_pending=false, queue_number, sort_order, patient_name, medical_record_number, status, status_label, source, source_label, source_short_label, can_reorder, can_reschedule, can_drag`.

- `can_reorder` (kotak) = `reorder`, sesi belum lewat (D-696), dan status ∈ `REORDERABLE_STATUSES`; `can_reorder` sesi = `reorder` dan sesi belum lewat.
- `can_reschedule` = `reschedule` dan `RescheduleAppointment::staffMayMove` (status ∈ `STAFF_MOVABLE_STATUSES`, atau pasien Menunggu pada sesi lewat, D-697) dan tanpa pengganti `pending_approval` (`has_pending_replacement`).
- `can_drag` = `can_reorder` atau `can_reschedule`.

Kotak menunggu: `id, is_pending=true, queue_number=null, patient_name, medical_record_number, status, status_label, source..., submitted_at, can_approve, can_reject, can_drag=false, is_reschedule_request`.

- `can_approve` = `approve` dan `AppointmentSession::isOpenForApproval()` (sesi terbuka dan belum selesai).
- `can_reject` = `approve`.
- `is_reschedule_request` benar bila `rescheduled_from_appointment_id` terisi.

Props tidak memuat NIK, nomor HP, akun, alamat, catatan internal, atau isi rekam medis. Tipe klien: `resources/js/types/assistant-calendar.ts`.

Bagian keterlambatan pada props: status `late` tampil sebagai kotak berantrean biasa karena `ROW_STATUSES` memuat Terlambat; `can_reorder` dan `can_reschedule` memuat Terlambat lewat dua konstanta di §3. Kalender tidak menghitung terlambat sendiri; status datang dari domain antrean ([../05-queue/spec.md](../05-queue/spec.md)).

**Kartu "perlu ditangani" (PK-26, D-692, D-694):** props memuat `needsAttention.sessions` {`rows`, `total`} (kunci tidak ada bagi pengguna tanpa `schedules.manage`; bentuk baris dan query di [../04-booking/backend.md](../04-booking/backend.md)), dibangun `AssistantCalendarData::build` lewat `NeedsAttentionSessions` dengan satu query dan ditulis `NeedsAttentionResource::props` (`AssistantCalendarResource.php:54`). Kunci itu ikut `only` reload periodik. Jenis kedua (PK-38, D-698) menambah kunci `needsAttention.appointments` {`rows`, `total`, `no_show_notice`} (hanya pemegang `schedules.manage` yang juga memegang `queue.manage`; `RemainingPatientsAfterPassed`, satu query tambahan yang tidak dijalankan bila tanpa `schedules.manage`; bentuk baris di [../04-booking/backend.md](../04-booking/backend.md)); `AssistantCalendarData::build` (`attentionCards`) mengembalikan kedua jenis dan kunci reload tetap satu (`needsAttention`). Tanpa `schedules.manage` `needsAttention` tidak ada sama sekali di kalender, walau pengguna memegang `queue.manage` (D-529). Baris sesi berpasien hilang pada reload berikutnya setelah penandanya dikosongkan (sesi digeser atau penyebabnya dibatalkan, D-670); jumlah query halaman tidak berubah karena kartu hanya membaca.

**Penanda sesi:** `delay_minutes` tiap sesi berisi menit jadwal mundur yang sedang aktif atau `null`, dihitung dari kotak yang sudah dimuat tanpa query tambahan; alasan, catatan, dan pelaku tidak dikirim ke kalender. Penanda jadwal mundur sudah di kode (PK-30, D-717). `past_hours_unserved_count` berisi jumlah pasien Terdaftar, Terlambat, dan Menunggu mulai `ends_at` sampai hari sesi berakhir atau `null` (satu penentu `AppointmentSession::pastHoursUnservedCount`; aturannya milik [Antrean](../05-queue/spec.md#lewat-jam-praktik)); dihitung dari kotak yang sudah dimuat tanpa query tambahan. Kalender menampilkannya di pita sesi dan panel detail (PK-37, [spec.md §4.14](spec.md#414-keterlambatan-jadwal-mundur-dan-jam-praktik-terlewati)); jenis isi kartu pasien tersisa sudah di kode (paragraf di atas). Penanda berasal dari [Jadwal dan sesi](../03-schedule-sessions/backend.md) dan [Antrean](../05-queue/backend.md). Pembatasan lingkup, hak aksi, dan jenis isi kartu mengikuti [Pendaftaran](../04-booking/spec.md#413-dashboard-petugas). Saat ini `AssistantCalendarResource.php` membawa `is_running` dan memakai `finished` untuk alasan `availability`.

### JSON detail (`CalendarAppointmentDetailResource`)

Whitelist datar: `id, reference_number, source, source_label, status, status_label, queue_number, rejection_reason, cancellation_reason, patient_name, medical_record_number, session_id, doctor_name, branch_name, branch_timezone, starts_at, ends_at, session_delay_minutes, session_past_hours_unserved_count, visit_id`, lalu `visit_url` dan `patient_url` hanya bila Policy mengizinkan, `reschedule_from` (jadwal lama untuk permintaan pindah jadwal yang menunggu, dengan `note` "Jadwal lama dibatalkan bila permintaan ini disetujui." untuk status asal Terdaftar atau Terlambat), `wizard` (`CalendarWizardResource`), dan `actions`:

| Kunci `actions` | Benar bila |
|---|---|
| `check_in` | status Terdaftar atau Terlambat, hari sesi (sesi tidak Dibatalkan, saat ini dalam hari sesi), dan Policy `checkIn` mengizinkan |
| `call` | status Menunggu, hari sesi, belum ada pasien Sedang Diperiksa di sesi yang sama, dan Policy `startService` mengizinkan |
| `complete`, `complete_reason` | Sedang Diperiksa, sesi tidak Dibatalkan, dan Policy `complete`; bila tidak, `complete_reason` berisi satu kalimat alasan tombol "Selesai" nonaktif. Tidak dibatasi hari sesi |
| `mark_no_show` | transisi ke Tidak Hadir termasuk `allowedTransitions()` status sekarang, sesi tidak Dibatalkan dan (hari sesi, atau sesi sudah lewat dan status Terdaftar, Terlambat, atau Menunggu), dan Policy `markNoShow` mengizinkan |
| `restore` | status Terlambat atau Tidak Hadir, hari sesi, dan Policy `restore` mengizinkan |
| `cancel` | transisi ke Dibatalkan termasuk `allowedTransitions()`, bukan pasien tersisa setelah sesi lewat (D-696), dan Policy `cancelForStaff` mengizinkan |
| `approve`, `reject` | hanya status Menunggu Persetujuan; `approve` juga mensyaratkan `AppointmentSession::isOpenForApproval()` |
| `reorder` | status ∈ `REORDERABLE_STATUSES`, sesi tidak Dibatalkan dan belum lewat, dan izin `queue.manage`. Tidak dibatasi hari sesi sebelum sesi lewat (D-696) |
| `reschedule` | `RescheduleAppointment::staffMayMove` (status ∈ `STAFF_MOVABLE_STATUSES`, atau pasien Menunggu pada sesi lewat, D-697), izin sama dengan kotak, bukan dokter murni, tanpa pengganti menunggu |

Aturan aksi tercantum di [spec.md §4.7](spec.md#47-aksi-dari-kalender). Flag di JSON detail sudah mengikuti batas hari sesi yang diperpanjang, pengecualian Tandai Tidak Hadir bagi pasien tersisa setelah sesi lewat, dan sesi Dibatalkan (D-636): `CalendarAppointmentDetailResource` memanggil predikat `EnsureSessionAllowsQueueAction::allowsDayBoundAction` dan `allowsNoShow`, yang sama dengan penjaga di Action antrean ([../05-queue/backend.md](../05-queue/backend.md#3-action)), tanpa query tambahan (sesi dan cabang sudah dimuat). Flag `cancel` bernilai false bagi pasien tersisa setelah sesi lewat dan `reschedule` memakai `RescheduleAppointment::staffMayMove` (PK-38, D-696, D-697); `reorder` false pada sesi lewat; kunci kondisional `no_show_notice` hanya bagi pasien tersisa (D-699). Belum dikerjakan: `call` hanya menimbang pasien Sedang Diperiksa di sesi yang sama (aturan Panggil lintas sesi); `ReorderQueue` di server belum menolak urut ulang pada sesi lewat. Pekerjaan kode terpisah tercatat di [09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah). Simpanan wizard ikut cek versi ([spec.md](spec.md) §4.11 butir 8) lewat jalur simpan rekam medis; JSON wizard memuat `record_version`.

Server menentukan alasan tombol Selesai nonaktif dari status atau Policy; kelengkapan catatan medis tidak diuji. Jadwal lama pada permintaan pindah dimuat eager (`rescheduledFromAppointment.session.doctor|branch`) hanya untuk status Menunggu Persetujuan.

Bagian keterlambatan menurut kode sekarang: `actions.check_in` dan `actions.restore` memuat status Terlambat pada hari sesi (`CalendarAppointmentDetailResource.php:98,103`), `reschedule_from.replaced` berlaku untuk asal Terdaftar atau Terlambat (`:135`), dan `complete_reason` untuk Terdaftar atau Terlambat bernilai `not_checked_in` (`:155`), kecuali pada sesi Dibatalkan. `session_delay_minutes` berisi menit jadwal mundur aktif sesi pendaftaran itu atau `null`; query tambahan hanya dijalankan bila sesinya punya penanda. `session_past_hours_unserved_count` berisi jumlah pasien Terdaftar, Terlambat, dan Menunggu di seluruh sesi (bukan hanya pendaftaran ini) mulai `ends_at` sampai hari sesi berakhir, selain itu `null`; tepat satu query hitung tambahan, dan hanya di dalam jendela itu.

### JSON wizard (`CalendarWizardResource`)

`active`, `reason`, `mode` (`direct | request_change | unavailable`), `direct_fields`, `request_fields`, `can_manage_visibility`, `can_manage_files`, `has_record`, `has_content` (benar bila salah satu field teks berisi atau ada pilihan tindakan yang berlaku), `record` (tujuh field teks: keluhan, hasil pemeriksaan, diagnosis, tindakan, obat/resep, ringkasan, rekomendasi; dan `treatment_choices`, daftar `{id, name}` pilihan yang berlaku dengan salinan nama, urut dipilih), `record_version` (versi catatan untuk `base_version`; 0 bila catatan belum ada atau wizard tidak aktif), `treatment_options` (daftar `{id, name}` yang boleh dipilih di cabang kunjungan, dari `TreatmentChoices::options`; hanya bila `treatment` ada di `direct_fields` atau `request_fields`, selain itu `[]` tanpa query), `fields[]` (`key, label, is_visible_to_patient`), `files[]` (hanya bila boleh mengelola lampiran). Tanpa `internal_note` dan `odontogram`. Tidak aktif (`active=false`) bila belum ada kunjungan (`no_visit`) atau Policy `VisitPolicy::view` menolak (`forbidden`).

### JSON riwayat (`CalendarVisitHistoryResource`)

`visits[]` (maksimal 10, terbaru dulu menurut `started_at` lalu `id`, tanpa kunjungan pendaftaran yang dibuka, hanya kunjungan yang `clinicallyViewableBy` pengguna) dengan `id, started_at, doctor_name, branch_name, branch_timezone, visit_url, record` (tujuh field dan `treatment_choices` `[{id, name}]`; pilihan seluruh daftar dimuat satu query) dan `total` (jumlah seluruhnya). Tanpa `internal_note`.

## 6. Job/Command/Notification/Scheduler

Tidak ada. Kalender tidak memiliki job, command, notifikasi, atau jadwal. Pembaruan data di layar memakai polling klien ([ui.md](ui.md) §5). Pemberitahuan ke pasien saat jadwal dipindah atau dibatalkan petugas milik [../09-notifications/spec.md](../09-notifications/spec.md); pengiriman lewat WhatsApp milik [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md).

## 7. Kode galat & pesan

Pesan server yang tampil di kalender (bahasa Indonesia, `lang/id/`):

| Kunci | Teks | Dipakai di |
|---|---|---|
| `appointments.calendar.walk_in.closed` / `move.closed` | "Sesi sudah ditutup." | alasan `walk_in` dan `move_target` |
| `appointments.calendar.walk_in.finished` / `move.finished` | "Sesi sudah selesai." | idem |
| `appointments.calendar.walk_in.full` / `move.full` | "Kuota penuh." | idem |
| `appointments.calendar.walk_in.forbidden` / `move.forbidden` | pesan izin | idem |
| `appointments.calendar.reschedule_from.replaced` | "Jadwal lama dibatalkan bila permintaan ini disetujui." | catatan jadwal lama |
| `queue.calendar.wizard_reason.no_visit` | "Catatan pemeriksaan bisa diisi setelah pasien dipanggil." | wizard nonaktif |
| `queue.calendar.wizard_reason.forbidden` | "Anda tidak punya akses ke kunjungan ini." | wizard nonaktif |
| `queue.calendar.complete_reason.*` | `forbidden`, `waiting`, `not_checked_in`, `completed`, `no_show`, `pending_approval`, `rejected`, `cancelled`, `session_cancelled` ("Sesi ini sudah dibatalkan."; dipakai bagi pasien yang belum selesai pada sesi Dibatalkan; teks di `lang/id/queue.php`) | alasan tombol Selesai nonaktif |

Kode HTTP yang ditangani kalender di klien:

| Kode | Arti bagi panel |
|---|---|
| 404 pada JSON detail/riwayat | pendaftaran di luar cakupan atau sudah tidak ada; semua panel ditutup dan pesan "Pendaftaran tidak ditemukan." / "Anda tidak lagi punya akses ke pendaftaran ini." tampil ([ui-panels.md](ui-panels.md) §3.10) |
| 403 pada aksi | izin dicabut; pesan "Anda tidak punya izin menyimpan catatan ini." untuk wizard |
| 422 pada walk-in atau pindah sesi | alasan kuota/penutupan; panel menampilkan masalah dan sesi alternatif (maksimal 5) |
| jaringan gagal | "Gagal menyimpan. Periksa koneksi lalu coba lagi." |

Teks klien lengkap: [ui.md](ui.md) §4.

## 8. Path kode

| Peran | Path |
|---|---|
| Route | `routes/staff.php:70–73` |
| Controller | `app/Http/Controllers/Staff/DashboardController.php`, `CalendarAppointmentController.php`, `CalendarVisitHistoryController.php` |
| Request | `app/Http/Requests/Staff/AssistantCalendarRequest.php` |
| Penyusun data | `app/Support/AssistantCalendarData.php` |
| Resource | `app/Http/Resources/AssistantCalendarResource.php`, `CalendarAppointmentDetailResource.php`, `CalendarWizardResource.php`, `CalendarVisitHistoryResource.php` |
| Policy | `app/Policies/AppointmentPolicy.php`, `app/Policies/VisitPolicy.php` |
| Model dan scope | `app/Models/User.php` (`usesAssistantCalendar`), `app/Models/DoctorBranch.php` (`operableBy`), `app/Models/Visit.php` (`clinicallyViewableBy`) |
| Bahasa | `lang/id/appointments.php` (bagian `calendar`), `lang/id/queue.php` (bagian `calendar`) |
| Tipe klien | `resources/js/types/assistant-calendar.ts` |
| Halaman | `resources/js/pages/staff/assistant-dashboard.tsx` |
| Modul Wayfinder | Folder `resources/js/routes/` dihasilkan generator dan diabaikan git (`.gitignore:11`); klien kalender mengimpor fungsi route dari `@/routes/...`: `show` dan `visitHistory` dari `@/routes/staff/calendar/appointments` (`panels/calendar-panels.tsx:15`, `panels/visit-history-panel.tsx:18`); `approve` dan `reschedule` dari `@/routes/staff/appointments` (`panels/use-approve-appointment.ts:9`, `panels/use-move-submit.ts:15`, aksi status di `panels/use-status-actions.ts:17`); `reorder` dari `@/routes/staff/queue` (`panels/use-move-submit.ts:16`, `panels/use-session-reorder.ts:6`); `store` dan `create` dari `@/routes/staff/walk-in` (`panels/use-walk-in-submit.ts:19`, `use-move-dialog.ts:3`); `index` dari `@/routes/staff/approvals` (`toolbar-pending-button.tsx:7`); `dashboard` dari `@/routes/staff` (`calendar-url.ts:1`); `update` dari `@/routes/staff/visits/medical-record`, `.../change-requests`, dan `.../visibility`, serta `store` dari `@/routes/staff/visits/files` (`panels/use-wizard-save.ts:24–26`, `panels/wizard-files.tsx:20`). Semua path di bawah `resources/js/components/assistant-calendar/`. Pemakaian di komponen: [ui.md](ui.md) §3.14 |
