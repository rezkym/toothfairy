# 09-notifications · backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, Action, resource, kelas Notification, pemicu, dan pesan WhatsApp apa yang membentuk notifikasi in-app dan pemberitahuan WhatsApp perubahan pendaftaran. |
| Sumber kebenaran | `app/Http/Controllers/NotificationController.php`, `app/Http/Controllers/Polling/NotificationCountController.php`, `app/Actions/Notifications/`, `app/Notifications/`, `app/Http/Resources/NotificationResource.php`, `app/Http/Resources/NotificationUnreadCountResource.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `routes/web.php`, `routes/polling.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [02-architecture.md](../../02-architecture.md) §Polling dan §Alur request, [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md), [01-auth-account/spec.md](../01-auth-account/spec.md) §4 (aturan penerima) |

## 1. Route

Notifikasi in-app tidak punya route daftar dan tidak punya halaman sendiri. Daftar untuk panel dibawa prop Inertia opsional `notifications` (§5). Tidak ada endpoint JSON daftar notifikasi (`GET /api/notifications` tidak ada; `routes/`, `app/`).

| Nama route | Metode | URL | Controller | Middleware / otorisasi |
|---|---|---|---|---|
| `notifications.read` | POST | `/notifications/{notification}/read` | `NotificationController@markAsRead` | grup `auth` + gerbang global grup `web`; tanpa `can` |
| `notifications.read-all` | POST | `/notifications/read-all` | `NotificationController@markAllAsRead` | sama |
| `polling.notifications.unread-count` | GET | `/polling/notifications/unread-count` | `Polling\NotificationCountController@show` | `KeepFlashDataOnPolling`, `throttle:polling`, `auth`; tanpa `can` |

Sumber: `routes/web.php:57-58`, `routes/polling.php:12,18-19`.

- Parameter `{notification}` adalah string UUID, bukan route model binding. Pencarian lewat relasi pemilik di Action (§3) supaya UUID milik pengguna lain, UUID yang tidak ada, dan baris bertipe morph lain sama-sama menghasilkan 404 setelah gerbang global berjalan. Ini pengecualian dari aturan route model binding di [05-code-style.md](../../05-code-style.md) §Laravel.
- Gerbang global grup `web`, urutan: `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`, `EnsureAssignmentOnboardingIsComplete` (`bootstrap/app.php:33-43`; letak dan urutan dijelaskan di [01-auth-account/backend.md](../01-auth-account/backend.md) §4 dan [02-access-organization/backend.md](../02-access-organization/backend.md) §4). Tidak ada pengecualian bagi route notifikasi.
- Pemicu pemberitahuan WhatsApp tidak punya route di domain ini. Field konfirmasi kirim ikut route aksi yang sudah ada milik domain pemilik aksi ([spec.md](spec.md) §4.4). Route halaman WhatsApp dan route antrean pesan dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §1.

## 2. FormRequest

Tidak ada. Kedua route tandai dibaca tidak menerima isi (body) dan tidak punya FormRequest.

Pemberitahuan WhatsApp: FormRequest aksi milik domain lain (setujui, tolak, pindah jadwal, batal oleh petugas, Tidak Hadir, setujui terpilih, Tidak Hadir terpilih, ubah jam sesi) menerima isian dari pop-up petugas (D-846). Rincian aturan per FormRequest ada di dokumen pemilik aksi: [04-booking/backend.md](../04-booking/backend.md), [05-queue/backend.md](../05-queue/backend.md), [03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md). Nama field:

- Aksi satu pendaftaran: `whatsapp_send` (wajib, boolean) dan `whatsapp_recipient` (opsional; `member` atau `member_and_account`, enum `WhatsappRecipientChoice`).
- Aksi banyak pasien: `whatsapp_send` (wajib), `whatsapp_excluded_ids` (maksimal sebanyak `ids`, tiap id harus bagian dari `ids`, tanpa ganda), dan `whatsapp_recipients` (kunci id pendaftaran dari `ids`, nilai pilihan penerima).
- Ubah jam sesi dan batal sesi: `whatsapp_send` (hanya wajib bila simpanan mengubah tanggal atau jam, atau membatalkan sesi, dan ada pendaftaran terdampak; pada batal sesi yang terdampak adalah pendaftaran yang ikut batal, D-856, D-857), `whatsapp_excluded_ids` dan `whatsapp_recipients` seperti di atas tetapi id yang bukan pendaftaran terdampak diabaikan, dan `whatsapp_reason` (opsional, maksimal 255 karakter).
- Pilihan penerima wajib hanya untuk anggota keluarga ber-HP; untuk pasien lain nilainya diabaikan. Anggota ber-HP tanpa pilihan membatalkan aksinya dengan galat pada `whatsapp_recipient` (D-855). Aturan penerimanya milik [01-auth-account/spec.md](../01-auth-account/spec.md) §4.
- Pilihan dibawa nilai `App\Support\WhatsappSendChoice` (`send`, `recipient`, `reason`) yang dibentuk controller dari FormRequest dan diterima Action sebagai argumen terakhir.

## 3. Action

| Action | Tanda tangan | Perilaku | Sumber |
|---|---|---|---|
| `MarkNotificationAsRead` | `handle(User $user, string $notificationId): DatabaseNotification` | `$user->notifications()->findOrFail($notificationId)` lalu `markAsRead()`. Klik ulang tidak mengubah `read_at` pertama | `app/Actions/Notifications/MarkNotificationAsRead.php:10-17` |
| `MarkAllNotificationsAsRead` | `handle(User $user): int` | Satu `UPDATE` `read_at = now()` atas `$user->unreadNotifications()`; mengembalikan jumlah baris diubah; tidak menyentuh baris yang sudah dibaca | `app/Actions/Notifications/MarkAllNotificationsAsRead.php:9-12` |

Controller memanggil Action, lalu `redirectWithUnreadCount`: `Inertia::flash(NotificationUnreadCountResource::make($request->user()->unreadNotifications()->count())->resolve($request))` dan `back()` (`app/Http/Controllers/NotificationController.php:28-33`). Respons tidak membawa toast.

Action pembuat notifikasi (setiap Action bisnis yang memanggil `notify()`) milik domain pemicunya; daftarnya di §6.

## 4. Policy & otorisasi

- Tidak ada Policy dan tidak ada permission untuk notifikasi. Kepemilikan menjadi otorisasi: semua pembacaan dan pembaruan lewat `User::notifications()` / `unreadNotifications()` milik pengguna sesi.
- Tamu: 302 ke login (JSON 401). Gerbang password atau persetujuan: 302 ke halamannya. Asisten yang belum menyelesaikan onboarding: 403 pada kedua POST (`tests/Feature/Notifications/MarkNotificationReadTest.php:107-132`) dan redirect ke halaman onboarding pada polling (`tests/Feature/Polling/NotificationUnreadCountTest.php:59-70`).
- UUID milik pengguna lain, UUID yang tidak ada, dan baris bertipe morph lain: 404, `read_at` tidak berubah (`MarkNotificationReadTest.php:99-105`, `MarkNotificationAsReadTest.php:33-43`). Aturan 403/404 umum aplikasi ada di [04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis.
- `unread-count` tersedia untuk semua peran yang sudah login tanpa permission tambahan; hitungan hanya milik pengguna sesi, tidak membaca `user_id` dari input (`NotificationUnreadCountTest.php:19-57`).
- Pembatas laju polling: `throttle:polling`, 120 permintaan per menit per `user:{id}` atau `ip:{IP}` (`app/Providers/AppServiceProvider.php:43-47`, `config/clinic.php:76`). Melebihi batas: 429 dengan `Retry-After` (`NotificationUnreadCountTest.php:72-82`).
- Otorisasi tujuan klik: URL tujuan dihitung server dengan memeriksa izin pengguna saat membaca (§5). Policy halaman tujuan tetap memeriksa lingkup saat halaman dibuka.

## 5. Resource & props Inertia

### 5.1 `NotificationResource` (item panel)

Tepat enam field, dibentuk dari `DatabaseNotification` (`app/Http/Resources/NotificationResource.php:32-42`). Isi `data` mentah, ID akun, nomor HP, dan atribut klinis tidak pernah dikirim.

| Field | Tipe | Isi |
|---|---|---|
| `id` | string UUID | Parameter route `notifications.read` |
| `patient_name` | string atau `null` | `data['patient_name']`, `null` bila `data` tidak punya |
| `message` | string | `data['message']` |
| `created_at` | string ISO-8601 | `created_at->toISOString()` |
| `read_at` | string ISO-8601 atau `null` | `null` = belum dibaca |
| `url` | string relatif atau `null` | Tujuan klik, aturan di §5.2 |

### 5.2 Tujuan klik (`url`)

Dihitung server dari `type` dan izin pengguna; tidak pernah diambil dari `data` dan tidak memuat objek per baris (`NotificationResource.php:44-84`).

| Kelas | Tujuan | Syarat |
|---|---|---|
| `AppointmentApproved`, `AppointmentRejected`, `AppointmentCancelledBySystem`, `AppointmentCancelledByStaff`, `AppointmentCancelledWithSession`, `AppointmentRescheduled`, `SessionChanged` | `patient.appointments.show` (`/appointments/{id}`) | `appointment_id` bilangan bulat positif, pengguna ber-role `patient` dan berizin `appointments.book-own` |
| (tujuh kelas yang sama) | `staff.appointments.show` | selain kasus di atas, pengguna berizin `appointments.manage` |
| `FollowUpScheduled` | `patient.follow-ups.index` (`/follow-ups`) | pengguna ber-role `patient` dan berizin `appointments.book-own`; selain itu `null` |
| `DelegationRequestSubmitted`, `DelegationRequestReviewed` | `staff.delegations.index` dengan `tab=permintaan` (`/staff/delegations?tab=permintaan`) | pengguna lolos `viewAny` pada `MedicalEditDelegation`; selain itu `null` |
| `MedicalChangeRequestSubmitted`, `MedicalChangeRequestReviewed` | `staff.change-requests.index` (`/staff/change-requests`) | pengguna lolos `viewAny` pada `MedicalChangeRequest`; selain itu `null` |
| `WhatsappConnectionProblem`, `WhatsappConnectionRestored`, `WhatsappServiceProblem`, `WhatsappServiceRestored` | `admin.whatsapp.show` (`/admin/whatsapp`) | pengguna lolos `view-whatsapp`, selain itu `null` |
| `ManualPasswordResetIssued` dan kelas lain | `null` | klik hanya menandai dibaca |

- Hasil pemeriksaan `viewAny` (delegasi, perubahan medis) disimpan pada atribut `Request` per pengguna selama satu request, sehingga satu panel berisi banyak notifikasi tidak memicu query izin per baris (`NotificationResource.php:86-111`).
- Tujuan `staff.delegations.index` membuka tab "Permintaan" halaman delegasi; tab dan halamannya dimiliki [06-clinical-records/ui.md](../06-clinical-records/ui.md).

### 5.3 Prop opsional `notifications`

- Dibagikan oleh `HandleInertiaRequests::share` sebagai `Inertia::optional(...)`: tidak ikut respons pertama dan tidak membaca tabel `notifications` pada request biasa atau partial reload prop lain; hanya terisi bila diminta eksplisit lewat `only: ['notifications']` (`app/Http/Middleware/HandleInertiaRequests.php:56-58`).
- Isi: array datar `NotificationResource` milik pengguna sesi, dibatasi `config('clinic.notification_panel_limit')` = 20 (`config/clinic.php:74`), baik sudah maupun belum dibaca. Tamu atau pengguna tanpa notifikasi: `[]`.
- Urutan: `created_at` menurun, seri dipecah `id` menurun. Kode menulis `$user->notifications()->orderByDesc('id')` (`HandleInertiaRequests.php:57`); `created_at` menurun berasal dari relasi `notifications()` milik `User` (trait `Notifiable`, `app/Models/User.php:40`), sehingga `id` hanya memecah seri. Bukti: test membuat 22 notifikasi ber-`created_at` sama dengan `id` berurutan, lalu satu notifikasi `created_at = now()->subDay()` ber-`id` UUID acak, dan mengharapkan hasil 20 teratas berisi `id` 22 sampai 3 dan tidak memuat notifikasi lama itu (`tests/Feature/Notifications/MarkNotificationReadTest.php:147-173`, khususnya `:165-167`; pembuat baris `:28-37`).
- Tidak ada paginasi; panel hanya memuat 20 terbaru. Informasi lengkap ada di halaman objeknya.

### 5.4 Jumlah belum dibaca

| Jalur | Bentuk | Sumber |
|---|---|---|
| Polling `GET /polling/notifications/unread-count` | JSON tepat `{"unread_count": <int>}` | `NotificationCountController.php:12-15`, `NotificationUnreadCountResource.php:11-14` |
| Flash Inertia setelah POST tandai dibaca | `unread_count` (integer ≥ 0) = seluruh notifikasi belum dibaca milik pengguna, termasuk yang di luar 20 panel | `NotificationController.php:28-33` |

- Satu query agregat `count(*)` atas `read_at is null` dengan `notifiable_type` pengguna; tanpa memuat payload atau mengubah status baca (`NotificationUnreadCountTest.php:19-46`).
- Flash bukan shared prop global dan bukan field item panel.
- Middleware `KeepFlashDataOnPolling` memanggil `session()->reflash()` sebelum `$next` agar polling tidak "memakai" flash milik redirect yang belum sampai (`app/Http/Middleware/KeepFlashDataOnPolling.php:16-21`). Arsitektur polling (interval, hook, penanganan basi) ada di [02-architecture.md](../../02-architecture.md) §Polling.
- Hitungan sidebar dan dashboard (`pendingApprovalsCount`, `pendingDelegationRequestsCount`, `pendingMedicalChangeRequestsCount`) adalah shared prop terpisah di `HandleInertiaRequests.php:59-71` dan bukan notifikasi; `pendingApprovalsCount` milik [04-booking/ui.md](../04-booking/ui.md) §3, `pendingDelegationRequestsCount` dan `pendingMedicalChangeRequestsCount` milik [06-clinical-records/ui.md](../06-clinical-records/ui.md). Pengingat persetujuan di dashboard petugas juga bukan notifikasi ([04-booking/ui.md](../04-booking/ui.md) §3).

## 6. Job/Command/Notification/Scheduler

### 6.1 Pola pengiriman notifikasi in-app (semua kelas)

- Saluran `database` saja (`via()` mengembalikan `['database']` di semua kelas `app/Notifications/*.php`). Tidak ada `ShouldQueue`, tidak ada job; pengiriman sinkron.
- Setiap Action membuat objek notifikasi di dalam transaksi (isi dibekukan di konstruktor), lalu memanggil `DB::afterCommit(fn () => $penerima->notify($notifikasi))`. Pengiriman menunggu commit transaksi terluar dan dibuang bila rollback. **Pengecualian:** lonceng gagal kirim serta lonceng gangguan dan pemulihan sambungan nomor dan layanan WhatsApp ditulis langsung di dalam transaksi yang menyimpan tandanya (§6.4); kelima kelasnya bukan `ShouldQueue` dan hanya berkanal `database` pada koneksi yang sama, sehingga barisnya ikut batal bila transaksi batal. Pola test: [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) §3 (diacu dari [tests.md](tests.md) §3).
- Notifikasi pendaftaran dikirim ke `appointment.patient.accountUser` saat keputusan (pemilik akun, termasuk untuk pasien anggota keluarga dan pendaftaran buatan petugas). Satu notifikasi per pendaftaran, sehingga dua pasien satu akun menerima dua notifikasi dengan nama pasien masing-masing. Pasien tanpa akun tidak menerima notifikasi in-app dan tidak ada penerima pengganti.
- Notifikasi tidak memuat isi klinis ([data.md](data.md) §2).
- Notifikasi tidak memunculkan toast; hanya titik dan jumlah pada lonceng ([ui.md](ui.md) §3).

### 6.2 Kelas Notification, pemicu, penerima

| Kelas | Pemicu | Penerima | Teks (`lang/id/…`) | Sumber pemicu |
|---|---|---|---|---|
| `AppointmentApproved` | Pendaftaran disetujui; tidak dikirim bila pendaftaran itu pengganti ubah jadwal yang pendaftaran lamanya masih Terdaftar atau Terlambat (`AppointmentRescheduled` menggantikannya) | Pemilik akun pasien | `appointments.approved_notification` (`appointments.php:24`): "Pendaftaran :reference_number untuk :name disetujui. Nomor antrean :number." | `app/Actions/Appointments/ApproveAppointment.php:86-99` |
| `AppointmentRejected` | Pendaftaran ditolak (alasan wajib, maks 255 karakter) | Pemilik akun | `appointments.rejected_notification` (`:22`): "Pendaftaran :reference_number untuk :name ditolak. Alasan: :reason." | `RejectAppointment.php:35-47` |
| `AppointmentCancelledByStaff` | Petugas membatalkan (alasan wajib); pembatalan atau penarikan oleh pasien sendiri tidak mengirim | Pemilik akun | `appointments.cancelled_by_staff_notification` (`:9`): "Pendaftaran :reference_number untuk :name dibatalkan oleh petugas. Alasan: :reason." | `CancelAppointment.php:74-76,111-119` |
| `AppointmentCancelledBySystem` | Pembatalan otomatis pendaftaran Menunggu Persetujuan saat sesi selesai (tugas tiap menit); satu notifikasi per pendaftaran | Pemilik akun | `appointments.cancelled_by_system_notification` (`:12`): "Pendaftaran :reference_number untuk :name dibatalkan otomatis karena sesi telah selesai. Silakan pilih sesi baru atau hubungi klinik." | `CancelUndecidedAppointments.php:60-76`; jadwal `routes/console.php:9` |
| `AppointmentRescheduled` | (a) Petugas memindahkan jadwal; (b) pendaftaran pengganti disetujui dan pendaftaran lamanya Terdaftar atau Terlambat sehingga dibatalkan. Tidak dikirim saat pasien baru mengirim permintaan ubah jadwal | Pemilik akun | `appointments.rescheduled_notification` (`:42`): "Jadwal pendaftaran :previous_reference_number untuk :name dipindahkan ke :reference_number. Nomor antrean :number." | `RescheduleAppointment.php:81-82,114-120`; `ApproveAppointment.php:86-88` |
| `AppointmentCancelledWithSession` | Petugas membatalkan sesi dan pendaftaran yang masih berjalan ikut batal; satu notifikasi per pendaftaran. Pendaftaran Selesai, Tidak Hadir, Dibatalkan, dan Ditolak tidak memicu | Pemilik akun | `appointments.cancelled_with_session_notification` (`:66`): "Pendaftaran :reference_number untuk :name dibatalkan karena sesi :date :time dibatalkan klinik. Silakan pilih sesi lain atau hubungi klinik." (`:date` dan `:time` dari `ClinicClock`, zona cabang, jam sebelum perubahan) | `app/Actions/Appointments/CancelSessionAppointments.php:42-56,66-74` |
| `SessionChanged` | Jam atau tanggal sesi berubah, atau status sesi berubah ke Dibuka atau Ditutup, pada sesi yang punya pendaftaran yang memakai kuota. Perubahan kuota saja, tanpa perubahan nyata, sesi tanpa pendaftar, dan pendaftaran Ditolak, Dibatalkan, atau Tidak Hadir (tidak lagi memakai kuota, D-639) tidak memicu | Pemilik akun tiap pendaftaran terdampak | `sessions.changed_notification` (`lang/id/sessions.php:6`): "Sesi pendaftaran :reference_number untuk :patient_name berubah. Silakan periksa jadwal terbaru atau hubungi klinik." | `app/Actions/Schedules/SaveSession.php:77-83,97-98,352-360,383-396` |
| `FollowUpScheduled` | Tindak lanjut dibuat, diubah nyata, atau dibatalkan; tidak dikirim saat status menjadi Selesai atau saat tanpa perubahan | Pemilik akun pasien | `follow-ups.created_notification` / `updated_notification` / `cancelled_notification` (`follow-ups.php:9-11`): "Jadwal kontrol untuk :name telah dibuat." / "…telah diubah." / "…dibatalkan." | `app/Actions/MedicalRecords/SaveFollowUp.php:49-51,68,94-104` |
| `MedicalChangeRequestSubmitted` | Asisten mengajukan perubahan catatan medis | Pengguna akun dokter kunjungan | `medical-records.change_request_submitted_notification` (`medical-records.php:31`): "Permintaan perubahan catatan medis untuk :name menunggu persetujuan dokter." | `app/Actions/MedicalRecords/RequestMedicalRecordChange.php:60-62` |
| `MedicalChangeRequestReviewed` | Keputusan Disetujui, Ditolak, atau Konflik | Asisten pengaju | `medical-records.change_request_approved_notification` / `…rejected…` / `…conflict…` (`medical-records.php:32-34`): "Permintaan perubahan catatan medis untuk :name disetujui." / "…ditolak." / "…mengalami konflik. Silakan ajukan ulang berdasarkan catatan terbaru." | `ApproveMedicalChangeRequest.php:56-60`, `RejectMedicalChangeRequest.php:41-44` |
| `DelegationRequestSubmitted` | Asisten meminta delegasi edit | Pengguna akun dokter yang diminta | `delegations.request_submitted_notification` (`delegations.php:17`): ":name mengajukan permintaan delegasi edit." | `app/Actions/Assistants/RequestMedicalEditDelegation.php:45-47` |
| `DelegationRequestReviewed` | Permintaan delegasi disetujui atau ditolak | Asisten pengaju | `delegations.request_approved_notification` / `request_rejected_notification` (`:18-19`): "Permintaan delegasi edit untuk :name disetujui." / "…ditolak." | `ApproveMedicalEditDelegationRequest.php:35-37`, `RejectMedicalEditDelegationRequest.php:28-30` |
| `ManualPasswordResetIssued` | Kode reset manual dibuat untuk akun; kode lama yang dibatalkan tidak memicu notifikasi tambahan | Pemilik akun target | `manual-reset.issued_notification` (`manual-reset.php:9`): "Kode reset password akun Anda dibuat oleh :role pada :time. Jika Anda tidak memintanya, segera hubungi klinik." | `app/Actions/Auth/IssueManualPasswordReset.php:53-54` |
| `AppointmentWhatsappFailed` | Pemberitahuan WhatsApp gagal final, termasuk karena galat job; tidak untuk pesan yang ditutup karena kabarnya sudah tidak berlaku (§6.4) | Petugas yang menekan "Kirim" bila masih berhak, selain itu dan untuk kiriman otomatis, dokter sesi dan asisten dengan penugasan aktif untuk pasangan dokter dan cabang itu (§6.4) | `appointments.whatsapp_failed_notification` (`lang/id/appointments.php:15`) "Pesan WhatsApp ke :nama gagal terkirim. Silakan hubungi pasien." | `App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed` (`app/Actions/Whatsapp/NotifyAppointmentWhatsappFailed.php:22-36`) |
| `WhatsappConnectionProblem` | Gangguan lebih dari 3 menit | Pengelola nomor (§6.4) | `whatsapp-connection-alerts.main_problem` / `branch_problem` (`lang/id/whatsapp-connection-alerts.php:5-6`): "WhatsApp :utama terputus sejak :jam. Kode OTP tidak terkirim. Buka halaman WhatsApp." / "WhatsApp :cabang terputus sejak :jam. Pemberitahuan cabang tidak terkirim. Buka halaman WhatsApp." | `CheckWhatsappConnections` |
| `WhatsappConnectionRestored` | Pulih setelah peringatan | Penerima awal yang masih memenuhi syarat (§6.4) | `whatsapp-connection-alerts.main_restored` / `branch_restored` (`lang/id/whatsapp-connection-alerts.php:7-8`): "WhatsApp :utama tersambung kembali." / "WhatsApp :cabang tersambung kembali." | `CheckWhatsappConnections` |
| `WhatsappServiceProblem` | Layanan tidak menjawab, sesuai [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md#415-pemantauan-dan-peringatan) §4.15 | Superadmin dan Admin cabang berakun aktif yang lolos `view-whatsapp` (§6.4) | `whatsapp-connection-alerts.service_problem` (`lang/id/whatsapp-connection-alerts.php:9`): "Layanan WhatsApp tidak menjawab sejak :jam. Kode OTP dan pemberitahuan tidak terkirim." | `RecordWhatsappServiceOutage` |
| `WhatsappServiceRestored` | Layanan kembali menjawab, sesuai [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md#415-pemantauan-dan-peringatan) §4.15 | Penerima awal yang akunnya masih ada, aktif, dan lolos `view-whatsapp` (§6.4) | `whatsapp-connection-alerts.service_restored` (`lang/id/whatsapp-connection-alerts.php:10`): "Layanan WhatsApp sudah berjalan kembali." | `CloseWhatsappServiceOutage` |

Keterangan tambahan per kelas:

- Delegasi dan perubahan medis tidak terkait pasien tertentu pada akun penerima; `DelegationRequest*` menyebut nama asisten pada `message` dan tidak mengisi `patient_name`. `MedicalChangeRequest*` menyebut nama pasien dan tidak memuat alasan, catatan keputusan, field, atau diff.
- `FollowUpScheduled` hanya menyebut nama pasien; tanpa tanggal kontrol dan catatan. Pasien tanpa akun tidak menerima notifikasi.
- `ManualPasswordResetIssued`: `:role` dari `manual-reset.role_<peran>` untuk peran aktor dengan urutan superadmin, doctor, assistant, lainnya `admin`; `:time` berformat `j M Y, H.i` dalam zona `config('clinic.timezone')` (konstruktor `app/Notifications/ManualPasswordResetIssued.php`). Isi `data` tepat tiga kunci ([data.md](data.md) §1.3). Kodenya tidak masuk notifikasi; penerbitan kode milik [01-auth-account/backend.md](../01-auth-account/backend.md) §3.
- Aturan pembatalan, persetujuan, ubah jadwal, dan perubahan sesi (status, kuota, locking) milik [04-booking/spec.md](../04-booking/spec.md) §4 dan [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) §4; di sini hanya pemicu notifikasinya.

### 6.3 Pemberitahuan WhatsApp perubahan pendaftaran

**Aturan yang disetujui.** Rincian aturan ada di [spec.md](spec.md) §4.4 sampai §4.9. Bagian ini menjelaskan jalur teknis di Laravel dan bagian yang sudah tersedia.

1. Pemicu: pendaftaran disetujui, ditolak, dipindah (termasuk jam sesi berubah), dibatalkan oleh petugas, dibatalkan otomatis karena belum disetujui sebelum batas waktu, dibatalkan karena sesi dibatalkan, dan ditandai Tidak Hadir.
2. Penerima ditentukan oleh aturan di [01-auth-account/spec.md](../01-auth-account/spec.md) §4 (pasien tanpa akun, pemilik akun atau diri sendiri, anggota keluarga tanpa HP, anggota ber-HP, kiriman otomatis, nomor sama dikirim sekali). Domain ini tidak mendefinisikan ulang daftar penerima.
3. Satu `request_id` per kombinasi perubahan dan nomor tujuan. Kontrak HTTP, idempotensi, antrean, dan jeda antarpesan per nomor dimiliki [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md).
4. Pengirim adalah nomor cabang pendaftaran; cabang yang belum diatur memakai nomor utama; cabang yang terputus tetap mengantre di nomor cabang tanpa pindah ke nomor utama. Sisi service dimiliki [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md).
5. `App\Support\AppointmentWhatsappMessage::compose($type, $appointment, $reason = null, $delayMinutes = null)` menyusun delapan jenis pesan dari `lang/id/whatsapp-notifications.php` sesuai [spec.md](spec.md) §4.6. Pemanggil memberikan pendaftaran pada sesi baru untuk DIPINDAHKAN. Untuk DIBATALKAN karena sesi dibatalkan, `SaveSession` memasang salinan sesi dengan jam sebelum simpanan lewat `setRelation('session', …)`. Penyusun memuat relasi `patient`, `session.doctor` dan `session.branch` yang belum tersedia. Kontak bantuan dibaca sekali bila diperlukan. DITOLAK dan DIBATALKAN oleh petugas tanpa alasan menghasilkan `InvalidArgumentException`.
6. Coba ulang bila gagal: langsung, lalu +1 menit, lalu +5 menit, dikerjakan layanan WhatsApp ([12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4); Laravel tidak mencoba ulang. Gagal pada percobaan terakhir adalah gagal final.
7. Gagal final di layanan, penolakan antrean oleh layanan, dan galat lain yang menggagalkan job memicu lonceng (§6.4), kecuali pesan yang ditutup layanan karena aplikasi menjawab "tidak boleh" dan kabarnya sudah tidak berlaku (§6.4). Perubahan pendaftaran tetap tersimpan.
8. Pemberitahuan jadwal mundur memakai jalur kirim yang sama (butir 3 sampai 7) dengan jenis `AppointmentWhatsappType::SessionDelayed`. Penyusun menerima `delayMinutes` yang positif dan mengabaikan `reason`. Menit kosong atau kurang dari satu untuk jenis ini, atau menit terisi untuk jenis lain, menghasilkan `InvalidArgumentException`. Pada `QueueAppointmentWhatsapp::handle`, argumen opsional `?int $delayMinutes = null` dan `?int $sessionDelayHistoryId = null` menyimpan menit dan riwayat pemicu di tiap baris kaitan ([data.md](data.md) §1.2). Aturan pemicu, penerima, dan isi pesan ada di [spec.md](spec.md) §4.11.
9. `SendSessionDelayWhatsapp` memeriksa dokter sebelum transaksi, lalu mengunci dokter bersama dan sesi urut id untuk ditulis ([data sesi §3](../03-schedule-sessions/data.md#3-transaksi--locking)). Sesudah pengecekan hak dan lingkup, `SessionDelayNotice::currentHistoryIds` menentukan riwayat yang berlaku dengan satu kueri agregat. Pendaftaran dimuat bersama pasien dan akunnya, memakai sesi terkunci beserta dokter dan cabang. Satu kueri kaitan menentukan peran yang sudah dikirimi per pendaftaran dan riwayat. `QueueAppointmentWhatsapp` melewati peran itu lewat `skipRoles` (bawaan kosong). Pesan dibuat sekali per pendaftaran yang masih memiliki penerima baru. Semua kaitan dibuat dalam satu transaksi dan job baru didaftarkan setelah commit. Bila semua pasien bernomor sudah dikirimi, Kirim ditolak juga saat ada pasien tanpa nomor. [Pesan petugas](../05-queue/backend.md#7-kode-galat--pesan).

**Fondasi yang sudah ada di kode.** Selain penyusun pada butir 5, tersedia komponen pengiriman berikut.

- `App\Support\AppointmentWhatsappRecipients` (`resolve`, `resolveMany`): menentukan nomor tujuan dari profil pasien menurut [01-auth-account/spec.md](../01-auth-account/spec.md) §4: urutan anggota lalu akun, nomor kosong dibuang, nomor sama (bentuk apa pun) satu kiriman, akun induk dimuat sekali untuk banyak pasien. Kiriman petugas ke anggota ber-HP tanpa pilihan melempar `InvalidArgumentException`: tidak ada bawaan diam-diam, validasi pilihan ada di FormRequest aksi.
- `App\Support\WhatsappNotificationSender::for($branch, $sessions)`: `branch:<id>` bila layanan punya sesi cabang itu (apa pun keadaan sambungannya), selain itu `main`.
- `App\Actions\Whatsapp\QueueAppointmentWhatsapp::handle(...)`: dipanggil di dalam transaksi aksi; per nomor tujuan membuat satu baris kaitan ([data.md](data.md) §1.2, `request_id` UUID baru) dan mendaftarkan job lewat `DB::afterCommit`; mengembalikan jumlah pesan (0 bila pasien tanpa nomor). Argumen `$requestedBy` kosong berarti kiriman otomatis.
- `App\Jobs\SendAppointmentWhatsapp` (`ShouldQueue`, `ShouldBeEncrypted`, `$tries = 1`): memuat id kaitan, nomor lengkap, dan teks pesan hanya di payload terenkripsi. Langkahnya: baca `sessions()`, tentukan pengirim, panggil `enqueueMessage(..., WhatsappMessageKind::Notification, ...)`, lalu isi `sender` di kaitan. Konstruktor job (id kaitan, nomor, teks) tidak berubah dan tidak ada properti baru di payload, supaya job yang sudah antre tetap berjalan sesudah pemasangan; pengirim percobaan pertama disimpan di variabel lokal `handle()`. **Jawaban yang hilang:** bila `enqueueMessage` melempar `WhatsappServiceUnavailable` yang hasilnya tidak diketahui (`connection_failed`, atau `unexpected_response` yang bukan penolakan pasti; pembedaannya di [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §1 tabel galat klien), job memanggil `enqueueMessage` sekali lagi dengan `request_id`, pengirim, nomor, dan teks yang sama; layanan menjawab `request_id` yang sama dengan jawaban pertama, jadi pesan tidak masuk antrean dua kali. Pengulangan tidak memakai `messageStatus` (404 tidak membuktikan pesan belum tersimpan bila permintaan pertama masih berjalan) dan tidak dilakukan oleh klien (klien juga dipakai OTP dan tidak mengulang permintaan). Kegagalan `sessions()` dan penolakan pasti (`invalid_signature`, `queue_unavailable`, `not_configured`, 4xx) pada percobaan pertama tidak diulang dan tidak dicek lagi: langsung dicatat gagal dan dilonceng. **Pengulangan yang juga tidak berhasil** (apa pun jawabannya selain 202) belum dicatat gagal dan belum dilonceng: job mendaftarkan `App\Jobs\ConfirmAppointmentWhatsappQueued` pengecekan 1 dengan `delay` 1 menit (butir berikut). Daftar kode hasil tidak diketahui (`connection_failed` atau `unexpected_response`) ditulis satu kali di `WhatsappServiceUnavailable::UNCONFIRMED_OUTCOME_CODES` dan dipakai job dan `RecordWhatsappFinalResult`. Waktu terburuk satu job: `sessions()` 5 dtk ditambah dua kali batas `status_timeout` 5 dtk = 15 dtk, di bawah batas waktu worker bawaan 60 dtk (`queue:work` tanpa `--timeout`, [07-environments-docker-staging.md](../../07-environments-docker-staging.md) §Container) dan `retry_after` antrean 90 dtk (`config/queue.php`). Bila `sessions()` gagal atau percobaan pertama `enqueueMessage` ditolak pasti, dan juga bila pengecekan lanjutan menyatakan gagal: tulis lewat pembantu bersama `App\Actions\Whatsapp\RecordAppointmentWhatsappFailure` satu baris `whatsapp_delivery_attempts` (`kind = notification`, `delivery_state = failed`, `error_code` dari exception; untuk jalur pengecekan, kode percobaan PERTAMA yang tidak diketahui, supaya laporan akhir masih dapat mengoreksinya; pengirim `main` bila `sessions()` yang gagal). Dalam SATU transaksi pembantu itu mengunci baris kaitan (urutan kunci sama dengan `NotifyAppointmentWhatsappFailed`), tidak menulis dan tidak melonceng bila SUDAH ADA baris `whatsapp_delivery_attempts` apa pun untuk `request_id` itu (laporan akhir layanan bisa tiba lebih dulu), menulis dengan sisipan yang tidak melempar dan tidak menimpa, membunyikan lonceng §6.4 hanya bila baris itu benar-benar baru ditulis, dan **tidak melempar ulang** (tidak ada failed job yang dicoba lagi tanpa batas; kegagalan tercatat di tabel dan lonceng).
- `App\Jobs\ConfirmAppointmentWhatsappQueued` (`ShouldQueue`, `ShouldBeEncrypted`, `$tries = 1`, tanpa `release()` dan tanpa `sleep`): menanyakan ulang apakah layanan menerima pesan yang jawabannya tidak diketahui. Payload terenkripsi: id kaitan, nomor, teks, pengirim percobaan pertama (`sessions()` tidak dipanggil lagi), kode galat percobaan pertama, dan nomor pengecekan (1 atau 2). Tertunda 1 menit untuk pengecekan 1 dan 5 menit untuk pengecekan 2 (konstanta bernama di kelas itu); pengecekan 2 dihitung dari selesainya pengecekan 1, jadi pesan paling cepat dinyatakan gagal sekitar 6 menit sesudah percobaan pertama. Langkah `handle()`: (1) bila sudah ada baris `whatsapp_delivery_attempts` apa pun untuk `request_id` itu, berhenti tanpa mengirim apa pun dan tanpa lonceng; (2) satu panggilan `enqueueMessage` dengan `request_id`, pengirim, nomor, dan teks yang sama (hanya `POST /internal/messages` yang sama; tidak ada jalur kirim baru, dan layanan tetap bertanya "masih berlaku?" sebelum mengirim, jadi isi yang basi tidak terkirim); (3) 202: isi `sender` di kaitan, selesai tanpa catatan gagal dan tanpa lonceng; (4) bukan 202: pengecekan 1 yang ditolak pasti (`WhatsappServiceUnavailable::isDefiniteRejection()`, yaitu 4xx selain 401; 503 `queue_unavailable` dan 401 dijawab layanan sebelum mencari `request_id` sehingga bukan bukti pesan tidak ada) langsung dicatat gagal; pengecekan 1 lain mendaftarkan pengecekan 2; pengecekan 2 yang bukan 202 dicatat gagal. `failed()` job ini: bila belum ada baris untuk `request_id` itu, dicatat gagal dengan kode pertama dan dilonceng lewat pembantu yang sama (pesan tampil di Gagal terkirim dan tetap bisa dikoreksi laporan akhir); bila sudah ada, tanpa lonceng. Job lama yang sudah antre tetap berjalan: konstruktor `SendAppointmentWhatsapp` dan `failed()`-nya tidak berubah.
- **Selama jeda** (dari percobaan pertama sampai pengecekan terakhir) tidak ada baris gagal: pesan tidak muncul di Gagal terkirim dan Kirim ulang ditolak karena belum gagal. Halaman Antrean pesan WhatsApp membaca antrean layanan; bila pesan memang tersimpan di layanan ia tampil di daftar menunggu menurut keadaan layanan, bila tidak ia tidak tampil di daftar mana pun. Job ini satu-satunya pemakai antrean Laravel untuk WhatsApp; OTP tetap tanpa job ([02-architecture.md](../../02-architecture.md) §Queue).
- Galat lain keluar dari `handle()` dan Laravel mencatat job di `failed_jobs`. Metode `SendAppointmentWhatsapp::failed(Throwable $exception)` mencari ulang kaitan berdasarkan ID. Bila ada, metode ini memanggil jalur lonceng §6.4. Bila kaitan tidak ditemukan, metode selesai tanpa galat baru. Galat job tanpa kode layanan atau klien tidak menambah baris `whatsapp_delivery_attempts` ([12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §1). Galat yang dilempar jalur lonceng dari `failed()` (misalnya penyimpanan gagal) tidak ditangkap: ia keluar dari `failed()` dan dilaporkan ke penangan galat Laravel sehingga masuk log; tidak ada mekanisme tambahan dan tidak ada yang mengulang lonceng itu, sehingga untuk jalur ini lonceng bisa tidak pernah ada (tanda `failure_notified_at` ikut batal, jadi hanya `message.final` layanan yang masih dapat memicunya).
- **Batas yang diketahui.** Bila pengulangan dan kedua pengecekan lanjutan tidak terjawab (gangguan lebih lama dari sekitar 6 menit), job mencatat gagal dan membunyikan lonceng; bila pesannya ternyata sudah tersimpan di layanan dan laporan akhir `accepted_by_client` tiba kemudian, catatan job yang berkode `connection_failed` atau `unexpected_response` dikoreksi menjadi diterima (pesan keluar dari daftar gagal dan Kirim ulang ditolak; baris berkode layanan tidak pernah diubah laporan), tetapi lonceng yang sudah berbunyi tidak ditarik, jadi lonceng keliru masih mungkin pada gangguan yang panjang. **Celah kunci:** `RecordWhatsappFinalResult` tidak mengunci baris kaitan; laporan akhir yang menyisipkan baris persis di antara pemeriksaan dan penulisan pembantu catatan gagal dapat membuat satu lonceng keliru (laporan gagal tetap satu lonceng karena jalur lonceng mengunci baris kaitan). Kolom `sender` pada kaitan hanya diisi bila `enqueueMessage` terjawab (termasuk pada pengecekan); bila semua percobaan tidak terjawab kolom itu tetap kosong sampai pesan selesai, sehingga halaman Antrean pesan tidak bisa menyebut nomor pengirimnya dan "Kirim sekarang" ditolak untuk pesan itu.
- **Batas yang diketahui: pesan ditutup layanan tanpa percobaan.** Bila layanan menutup pesan tanpa percobaan (laporan akhir bernomor percobaan 0, misalnya karena pendaftaran berubah dalam beberapa detik itu) dan laporan itu tiba sesudah catatan job ditulis (sesudah pengecekan terakhir, atau lebih awal lewat `failed()` job lanjutan), catatan job (nomor percobaan 1) tidak dikoreksi, karena koreksi hanya untuk pasangan `request_id` dan nomor percobaan yang sama. Selama jeda, laporan itu membuat job berhenti tanpa catatan dan tanpa lonceng, dan daftar Gagal terkirim menampilkan "Tidak dikirim" beserta alasannya. Akibatnya lonceng gagal kirim bisa berbunyi walau pesan memang ditutup, dan daftar Gagal terkirim pada kasus itu menampilkan catatan job berstatus gagal, bukan "Tidak dikirim" beserta alasannya, karena catatan job lebih baru menurut waktunya. Kirim ulang tetap memeriksa syarat masih berlaku, sehingga pesan tidak ganda.
- **Batas yang diketahui: galat tak terduga pada job lanjutan.** Galat tak terduga atau proses mati pada job lanjutan (misalnya sesudah pengecekan 2 dijadwalkan, atau sesudah jawaban 202 sebelum `sender` tersimpan) menutupnya lewat `failed()` dengan satu catatan berkode percobaan pertama dan satu lonceng, lebih awal dari sekitar 6 menit, walau pesan mungkin sudah tersimpan di layanan. Statusnya dikoreksi laporan akhir yang tiba kemudian; lonceng yang sudah berbunyi tidak ditarik. Kirim ulang membuat kaitan baru, sehingga pesan lama ditolak pemeriksaan "masih berlaku?" dan tidak ganda.

**Keadaan kode sekarang** (sebagian sudah dijawab fondasi di atas; yang tersisa belum diterapkan, pekerjaan terpisah, lihat [../../09-open-items.md](../../09-open-items.md) §OQ):

- Layanan WhatsApp punya rute antrean dan rute sesi (`whatsapp-service/src/queue-routes.ts`, `whatsapp-service/src/session-routes.ts`). Klien Laravel `app/Integrations/WhatsappServiceClient.php` memakai rute sesi untuk status, QR, dan reset. Untuk OTP, `enqueueMessage` memasukkan pesan ke antrean layanan dan `messageStatus` membaca hasil kirim.
- Pemicu di sisi server sudah ada. Setujui, tolak, batal oleh petugas, pindah jadwal oleh petugas, Tidak Hadir (tunggal dan terpilih), setujui terpilih, dan ubah tanggal atau jam sesi memanggil `WhatsappSendChoice::queueFor`, yang membuat pesan lewat penyusun dan `QueueAppointmentWhatsapp` di dalam transaksi aksi bila `whatsapp_send` benar (butir di bawah). Batal sesi (D-857) memanggil `queueFor` dari `SaveSession` untuk setiap pendaftaran yang ikut batal, jenis `CancelledWithSession`, dengan jadwal sesi sebelum simpanan. Pembatalan otomatis karena belum diputuskan (`CancelUndecidedAppointments`) selalu mengirim jenis DIBATALKAN otomatis tanpa pilihan petugas. Pop-up petugas tersedia (ui.md §3.3).
- Notifikasi in-app perubahan dan pembatalan sesi melewati pasien tanpa akun; WhatsApp-nya (ubah tanggal atau jam sesi D-850, batal sesi D-857) dikirim sesuai pilihan petugas, termasuk ke pasien tanpa akun yang ber-HP (`app/Actions/Schedules/SaveSession.php:388-389`, `app/Actions/Appointments/CancelSessionAppointments.php:68-69`).
- Pemeriksaan sambungan WhatsApp berjalan tiap menit (`routes/console.php:16`, §6.5).
- Tidak ada pemberitahuan keterlambatan: `app/Actions/Queue/MarkLateAppointments.php` tidak memanggil `notify()`; penandaan Terlambat berjalan tiap menit (`routes/console.php:10`) dan tidak mengirim pesan.

### 6.4 Notifikasi lonceng untuk kegagalan kirim, sambungan, dan layanan WhatsApp

**Lonceng gagal kirim.** Kelas `App\Notifications\AppointmentWhatsappFailed` (kanal `database`; `data` dibekukan di konstruktor: `appointment_id`, `patient_name`, `message` dari `appointments.whatsapp_failed_notification`). Tautan: `staff.appointments.show` lewat `NotificationResource` (kelas ini masuk daftar kelas pendaftaran yang sama dengan lainnya, §5.2).

Jalur tunggal `App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed`: transaksi pendek, baris kaitan dikunci (`lockForUpdate`), bila `failure_notified_at` kosong diisi dan lonceng ditulis **langsung di dalam transaksi yang sama** (pengecualian atas §6.1: kelasnya bukan `ShouldQueue` dan hanya berkanal `database`, sehingga bila penulisan lonceng gagal transaksi batal, `failure_notified_at` tetap kosong, dan percobaan berikutnya membunyikan lonceng tepat sekali); bila sudah terisi tidak ada lonceng. Jalur ini dipakai oleh job saat layanan menolak antrean, oleh `SendAppointmentWhatsapp::failed()` saat job gagal karena galat lain, dan oleh `RecordWhatsappFinalResult` untuk laporan `message.final` dengan `kind = notification`, status bukan `accepted_by_client`, dan `request_id` yang ada di tabel kaitan; pembaruan catatan pengiriman mengikuti [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §2 dan kait dipanggil sesudahnya. Laporan ganda, serentak, atau dengan nomor percobaan berbeda, dan kegagalan antrean yang disusul laporan final, tetap satu lonceng per `request_id`. Bila lonceng gagal ditulis saat laporan `message.final` diproses, `RecordWhatsappFinalResult` melempar galat dan penerima menjawab 500; layanan mengulang laporan itu sesuai jadwalnya ([12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §1) dan upsert catatan pengiriman bersifat idempoten, sehingga laporan yang diulang menghasilkan satu catatan dan satu lonceng.

**Pesan yang ditutup karena jawaban "tidak boleh".** Laporan `message.final` yang `error_code`-nya salah satu `WhatsappNotSentReason` (pemeriksaan sebelum kirim, [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.20) tetap disimpan, tetapi `RecordWhatsappFinalResult` hanya memanggil jalur di atas untuk sebagian kode alasan; `appointment_changed` untuk pesan DISETUJUI atau DIPINDAHKAN diputuskan oleh `PatientUninformedRule`. Kode alasan lain dari pemeriksaan sebelum kirim tidak membunyikan lonceng dan tidak mengisi `failure_notified_at`. Syarat tiap kasus dimiliki [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.20 dan tidak diulang di sini. Penerima lonceng gagal kirim: `requested_by_user_id` bila terisi **dan** peminta itu masih berhak saat lonceng dibuat; bila tidak (kiriman otomatis, petugas peminta yang akunnya sudah dihapus sehingga kolomnya kosong, atau peminta yang sudah tidak berhak), dokter sesi dan asisten dengan penugasan aktif untuk pasangan (dokter, cabang) sesi pada potret kaitan, hanya yang `account_status`-nya aktif (akun nonaktif tidak menerima); tanpa duplikat, tanpa petugas cabang lain. Peminta masih berhak bila akunnya ada, `account_status` aktif (diperiksa langsung karena gate dan policy tidak memeriksanya), dan `Gate::allows('viewForStaff', pendaftaran kaitan)` (hak yang sama dengan tautan lonceng `staff.appointments.show`) **atau** `Gate::allows('manage-whatsapp-branch', cabang sesi potret kaitan)` (hak yang sama dengan Kirim ulang, `ManageWhatsappMessageRequest`); tidak ada aturan hak baru. `appointments.appointment_session_id` tidak pernah diubah sesudah pendaftaran dibuat (pindah jadwal membuat pendaftaran baru), sehingga pendaftaran kaitan, sesi potret, dan daftar pengganti menunjuk cabang yang sama. Tidak ada galat bila dokter atau asisten tidak ada: tanpa penerima tidak ada lonceng, `failure_notified_at` tetap terisi, dan pesannya tetap terlihat di halaman Antrean pesan WhatsApp. Sisa yang diketahui: Admin cabang yang menekan Kirim ulang untuk pendaftaran di dokter atau pasangan dokter-cabang yang sudah nonaktif tetap berhak lewat hak cabang, tetapi tautan lonceng ke pendaftaran itu mungkin tidak bisa ia buka (perilaku lama, tidak diubah).

| Notifikasi | Pemicu | Penerima | Teks |
|---|---|---|---|
| Gagal kirim pemberitahuan | Pemberitahuan WhatsApp gagal final, termasuk karena galat job | Petugas yang menekan "Kirim" di pop-up bila masih berhak; selain itu dan untuk kiriman otomatis sistem: dokter dan asisten praktik itu di cabang itu | "Pesan WhatsApp ke :nama gagal terkirim. Silakan hubungi pasien." |
| Sambungan bermasalah | Sambungan satu sesi WhatsApp bermasalah lebih dari 3 menit berturut-turut; satu notifikasi per kejadian | Nomor utama: semua Superadmin. Nomor cabang: Admin cabang itu dan semua Superadmin | "WhatsApp <nomor utama / Cabang X> terputus sejak <jam>. <Kode OTP / Pemberitahuan cabang> tidak terkirim. Buka halaman WhatsApp." |
| Sambungan pulih | Sambungan yang sempat bermasalah tersambung kembali; satu notifikasi | Penerima yang sama dengan baris di atasnya | "WhatsApp <…> tersambung kembali." |
| Gangguan layanan | [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md#415-pemantauan-dan-peringatan) §4.15 | Superadmin dan Admin cabang berakun aktif yang lolos `view-whatsapp` | "Layanan WhatsApp tidak menjawab sejak :jam. Kode OTP dan pemberitahuan tidak terkirim." |
| Pemulihan layanan | [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md#415-pemantauan-dan-peringatan) §4.15 | Penerima awal yang akunnya masih ada, aktif, dan lolos `view-whatsapp` | "Layanan WhatsApp sudah berjalan kembali." |

- `CheckWhatsappConnections` membaca status tiap menit ([12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6). Kedua kelas sambungan (§6.2) membekukan `message` saat dibuat dan ditulis lewat kanal `database` langsung di dalam transaksi yang menyimpan tandanya: peringatan (`alerted_at` dan `recipient_ids`) dan pemulihan (baris peringatan dihapus) tersimpan atau batal bersama lonceng. Satu transaksi per sesi (nomor utama dan tiap cabang): bila penulisan satu sesi gagal, sesi itu batal seluruhnya (dicoba lagi pada menit berikutnya), galatnya dicatat `Log::warning('whatsapp.connection_alert_failed', ['session' => <kunci sesi>, 'error' => <kelas galat>])` tanpa nomor, nama, atau isi, sesi lain tetap diproses, dan sesudah semua sesi diproses perintah melempar ulang galat pertama supaya scheduler dan log melihatnya. ID penerima disimpan saat peringatan; saat pulih, `restore()` memuat akun penerima awal yang masih ada, menyaring yang `account_status`-nya aktif, lalu yang lolos gate yang sama dengan penentuan penerima peringatan (`manage-whatsapp-main` untuk nomor utama, `manage-whatsapp-branch` untuk cabang itu) pada saat pulih. Orang yang baru berhak sesudah peringatan tidak ikut. Tanpa penerima tersisa, tidak ada lonceng dan tidak ada galat, dan baris peringatan tetap dihapus dalam transaksi yang sama. Penentuan penerima lonceng masalah sambungan nomor tidak memeriksa `account_status`.
- `RecordWhatsappServiceOutage` dan `CloseWhatsappServiceOutage` masing-masing memakai satu transaksi yang mengunci baris `service`. Lonceng hanya menyimpan `message` yang dibekukan di konstruktor. Saat peringatan, Action menyimpan penerima di `recipient_ids` dan hanya mengirim ke akun aktif yang lolos `view-whatsapp`; saat pulih Action memakai ID penerima awal dan memeriksa ulang keberadaan akun, status aktif, dan hak tersebut. Lonceng ditulis di transaksi yang sama dengan tandanya. Galat membatalkan transaksi, dicatat, lalu dilempar ([12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6).
- Payload tidak memuat nomor lengkap, isi pesan, atau kode OTP.

### 6.5 Scheduler dan command terkait

Tidak ada command atau jadwal milik domain ini pada keadaan sekarang. Tugas yang memicu notifikasi dimiliki domain lain: `CancelUndecidedAppointmentsCommand` tiap menit (`routes/console.php:9`, [04-booking/backend.md](../04-booking/backend.md) §6). `CheckWhatsappConnectionsCommand` berjalan tiap menit (`routes/console.php:16`, [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6). Pembersihan notifikasi tidak ada ([data.md](data.md) §1.1).

## 7. Kode galat & pesan

### 7.1 Status HTTP

| Situasi | Respons |
|---|---|
| POST tandai dibaca oleh tamu | 302 ke login; JSON 401 |
| Gerbang password sementara atau persetujuan belum dipenuhi | 302 ke halaman gerbang |
| POST tandai dibaca oleh asisten yang belum selesai onboarding | 403 |
| UUID milik pengguna lain, tidak ada, atau morph lain | 404, tanpa perubahan data |
| Polling `unread-count` melebihi 120 per menit | 429 dengan `Retry-After` |
| Sukses tandai dibaca | redirect `back()` dengan flash `unread_count`, tanpa toast |

Sumber: §4.

### 7.2 Pesan WhatsApp pemberitahuan perubahan pendaftaran

[Spec §4.6 butir 6](spec.md#46-isi-pesan-whatsapp) memuat delapan teks yang disusun lewat §6.3.

Pola umum, baris demi baris:

1. `[<APP_NAME>]` (nama aplikasi dari konfigurasi).
2. "Pendaftaran atas nama <nama pasien>".
3. Jenis perubahan dengan huruf besar.
4. Hari dan tanggal, jam sesi, nama dokter, cabang.
5. "Alasan: <alasan petugas>", bila ada alasan.
6. Ajakan: "Lihat rinciannya di website klinik atau hubungi <kontak cabang / kontak bantuan>".

Pesan tidak memuat emoji, keluhan, diagnosis, tindakan, atau catatan medis. Jenis yang membawa alasan petugas dicantumkan pada tabel di bawah.

Contoh disetujui (data fiktif):

```
[Klinik Gigi Dr. Edrizal]
Pendaftaran atas nama Rina Putri
DIPINDAHKAN ke Kamis, 10 Desember 2026
pukul 09.00–12.00, drg. Sari, Cabang Padang.
Alasan: Dokter berhalangan pada jadwal semula.

Lihat rinciannya di website klinik
atau hubungi 0812-xxxx-xxxx.
```

```
Pendaftaran atas nama Rina Putri untuk
Senin, 7 Desember 2026 pukul 09.00–12.00
DIBATALKAN karena belum disetujui
sebelum batas waktu. Silakan pilih jadwal
lain di website klinik.
```

```
[Klinik Gigi Dr. Edrizal]
Pendaftaran atas nama Budi Santoso
JADWAL MUNDUR
Senin, 28 Desember 2026
pukul 09.00–12.00, drg. Sari, Cabang Padang.
Pelayanan diperkirakan mundur sekitar 40 menit.
Terima kasih atas kesabaran Anda.

Lihat rinciannya di website klinik
atau hubungi 0751 123456.
```

Jenis perubahan yang punya pesan:

| Jenis (huruf besar di pesan) | Dikirim saat | Alasan petugas ikut |
|---|---|---|
| DISETUJUI | Pendaftaran disetujui | tidak; persetujuan tidak punya isian alasan (`ApproveAppointment::handle(Appointment, User)`) |
| DITOLAK | Pendaftaran ditolak | ya, alasan penolakan wajib (`RejectAppointment.php:35`) |
| DIPINDAHKAN (termasuk jam sesi berubah) | Jadwal dipindah, atau jam sesi berubah | ya untuk pindah jadwal oleh petugas (aturan disetujui: alasan wajib di semua jalur, aturannya milik [04-booking/spec.md](../04-booking/spec.md) §4; di kode: `RescheduleAppointmentRequest.php:23` mewajibkan `reason` pada jalur petugas; parameter `?string $reason = null` di `RescheduleAppointment.php:39` tetap opsional karena jalur pasien tidak punya alasan); perubahan jam sesi: isian Alasan opsional (`whatsapp_reason`, D-854) |
| DIBATALKAN oleh petugas | Petugas membatalkan | ya, alasan wajib (`CancelAppointment.php:62-64`) |
| DIBATALKAN karena belum disetujui sebelum batas waktu | Pembatalan otomatis sistem | tidak; aksi sistem tanpa petugas |
| DIBATALKAN karena sesi dibatalkan | Sesi dibatalkan dan pendaftaran aktif dibatalkan | ya bila petugas mengisi Alasan (opsional, `whatsapp_reason`, D-857) |
| TIDAK HADIR | Petugas menandai Tidak Hadir | tidak; `MarkAppointmentNoShow::handle(Appointment, User)` tanpa isian alasan |
| JADWAL MUNDUR | Petugas memilih Kirim setelah menyimpan tanda jadwal mundur ([spec.md](spec.md) §4.11). Penyusun `SessionDelayed` menerima menit yang dicatat di baris kaitan bersama riwayat pemicunya (§6.3 butir 8). Pemicu server melalui `SendSessionDelayWhatsapp`. Pop-up belum tersedia. | tidak |

Penyusun mengikuti urutan kontak di [spec.md](spec.md) §4.6 butir 4 untuk pesan yang memakai baris kontak.

Teks pendukung (disetujui):

| Teks | Dipakai di |
|---|---|
| "Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis." | Petunjuk di bawah kolom Alasan, hanya bila pesan akan dikirim ([ui.md](ui.md) §4) |
| "Pesan WhatsApp ke :nama gagal terkirim. Silakan hubungi pasien." | Notifikasi lonceng gagal kirim (§6.4) |
| "WhatsApp <nomor utama / Cabang X> terputus sejak <jam>. <Kode OTP / Pemberitahuan cabang> tidak terkirim. Buka halaman WhatsApp." dan "WhatsApp <…> tersambung kembali." | Notifikasi lonceng sambungan (§6.4) |
| "Layanan WhatsApp tidak menjawab sejak :jam. Kode OTP dan pemberitahuan tidak terkirim." dan "Layanan WhatsApp sudah berjalan kembali." | Notifikasi lonceng layanan (§6.4) |

Teks persetujuan data (consent) tidak diubah oleh fitur ini; dampak privasinya dicatat di [04-security-privacy.md](../../04-security-privacy.md) §Privasi.

## 8. Path kode

| Peran | Path |
|---|---|
| Controller tandai dibaca | `app/Http/Controllers/NotificationController.php` |
| Controller polling jumlah | `app/Http/Controllers/Polling/NotificationCountController.php` |
| Action | `app/Actions/Notifications/MarkNotificationAsRead.php`, `app/Actions/Notifications/MarkAllNotificationsAsRead.php` |
| Resource | `app/Http/Resources/NotificationResource.php`, `app/Http/Resources/NotificationUnreadCountResource.php` |
| Kelas Notification | `app/Notifications/` (18 kelas, §6.2) |
| Prop opsional | `app/Http/Middleware/HandleInertiaRequests.php:56-58` |
| Middleware polling | `app/Http/Middleware/KeepFlashDataOnPolling.php`; limiter `app/Providers/AppServiceProvider.php:43-47` |
| Route | `routes/web.php:57-58`, `routes/polling.php:18-19` |
| Konfigurasi | `config/clinic.php:74` (`notification_panel_limit` = 20), `config/clinic.php:76` (`polling_requests_per_minute` = 120) |
| Teks notifikasi | `lang/id/appointments.php`, `lang/id/sessions.php`, `lang/id/follow-ups.php`, `lang/id/delegations.php`, `lang/id/medical-records.php`, `lang/id/manual-reset.php`, `lang/id/whatsapp-connection-alerts.php`, `lang/id/whatsapp-notifications.php` (teks pesan WhatsApp pemberitahuan, bukan notifikasi in-app) |
| Pemicu (pemanggil `notify()` atau `Notification::send()`) | `app/Actions/Appointments/{ApproveAppointment,RejectAppointment,CancelAppointment,CancelSessionAppointments,CancelUndecidedAppointments,RescheduleAppointment}.php`, `app/Actions/Schedules/SaveSession.php`, `app/Actions/MedicalRecords/{SaveFollowUp,RequestMedicalRecordChange,ApproveMedicalChangeRequest,RejectMedicalChangeRequest}.php`, `app/Actions/Assistants/{RequestMedicalEditDelegation,ApproveMedicalEditDelegationRequest,RejectMedicalEditDelegationRequest}.php`, `app/Actions/Auth/IssueManualPasswordReset.php`, `app/Actions/Whatsapp/{CheckWhatsappConnections,RecordWhatsappServiceOutage,CloseWhatsappServiceOutage}.php` |
| WhatsApp (OTP dan pemberitahuan) | `app/Integrations/WhatsappServiceClient.php`, `app/Actions/Otp/RequestPasswordResetOtp.php`, `app/Jobs/SendAppointmentWhatsapp.php`, `app/Actions/Whatsapp/NotifyAppointmentWhatsappFailed.php` (lonceng gagal final, §6.4), `whatsapp-service/src/server.ts` |
