# 03 — System Design

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026 |
| Sumber | PRD §5, §7, §8, §10, §11; `02-trd.md`; `05-backend-schema.md`; usulan DL-xx |
| Aturan | Struktur folder, alur request, dan transisi status di sini **mengikat**. Kode yang menyimpang harus memperbarui dokumen ini + decision log lebih dulu. |

## 1. Arsitektur

```mermaid
flowchart TB
    Browser["Browser (Pasien / Asisten / Dokter / Superadmin)"]
    subgraph Laravel["Aplikasi Laravel 13 (root repo)"]
        Inertia["Inertia 3 + React 19 (halaman)"]
        Polling["Endpoint JSON polling (/polling/*)"]
        Http["Controller → FormRequest → Policy → Action"]
        Queue["Queue worker (database)"]
        Scheduler["Scheduler"]
    end
    MySQL[("MySQL 8.4 — container toothfairy-mysql")]
    Storage[("storage/app/private/medical")]
    WA["whatsapp-service (Node 24 + Baileys 7 RC)"]
    WhatsApp(("WhatsApp"))

    Browser -->|"Inertia visit / form"| Inertia --> Http
    Browser -->|"fetch tiap 2 dtk / 10 dtk"| Polling --> Http
    Http --> MySQL
    Http --> Storage
    Http -->|"dispatch job OTP"| Queue
    Queue -->|"HTTP + HMAC"| WA --> WhatsApp
    Scheduler --> Http
```

Pembagian tanggung jawab [PRD §8.2]:

| Bagian | Tanggung jawab | Tidak boleh |
|---|---|---|
| React (halaman/komponen) | Menampilkan data, form, polling, state UI | Menghitung kuota/aturan bisnis sendiri; menyembunyikan tombol sebagai satu-satunya proteksi |
| Controller | Menerima request, memanggil Action, mengembalikan Inertia page / redirect / JSON | Berisi logika bisnis; query kompleks |
| FormRequest | Validasi input + `authorize()` sederhana | Menulis ke database |
| Policy | Izin per model: permission Spatie **+** scope dokter/cabang/pasien | Mengubah data |
| Action | Satu aksi bisnis, satu method publik `handle()`, transaksi & kunci | Mengakses `request()` global, mengembalikan response HTTP |
| Model | Relasi, cast, scope query, helper kecil yang murni | Logika lintas banyak model, HTTP |
| Job / Command | Pekerjaan asinkron / terjadwal; memanggil Action | Duplikasi logika Action |
| whatsapp-service | Kirim pesan OTP, kelola koneksi/QR | Menyimpan data pasien/rekam medis |

Tidak ada lapisan Repository atau Service generik [DL-03]. Bila satu Action butuh langkah dari Action lain, inject Action tersebut lewat constructor.

## 2. Struktur folder

### 2.1 Root repo [D-05]

```
toothfairy/
├── app/  bootstrap/  config/  database/  public/  resources/  routes/  storage/  tests/   (Laravel)
├── whatsapp-service/        Node.js + Baileys (OTP)
├── docker/mysql/init/       SQL inisialisasi container (database testing)
├── docker-compose.yml       Hanya MySQL
├── project_doc/             Dokumen proyek (folder ini)
├── reference/               Bahan referensi (bukan kode aplikasi)
└── .env                     Dipakai Docker + Laravel (tidak di-commit)
```

### 2.2 Backend Laravel

```
app/
├── Actions/
│   ├── Appointments/      CreateOnlineAppointment, CreateStaffAppointment, ApproveAppointment,
│   │                      RejectAppointment, CancelAppointment, RescheduleAppointment,
│   │                      CancelUndecidedAppointments, RecordAppointmentEvent, GenerateAppointmentReference
│   ├── Queue/             CheckInAppointment, StartAppointmentService, CompleteAppointment,
│   │                      MarkAppointmentNoShow, RestoreAppointmentToQueue, ReorderQueue,
│   │                      MarkLateAppointments
│   ├── Schedules/         SavePracticeSchedule, SaveScheduleException, GenerateSessions,
│   │                      CreateManualSession, UpdateSession, UpdateDoctorLateTolerance
│   ├── Patients/          RegisterPatientAccount, CreateTemporaryAccount, CreatePatient,
│   │                      AddFamilyMember, UpdatePatientIdentity, MovePatientToAccount, LinkPatientToAccount
│   ├── Assistants/        CreateAssistantInvite, AcceptAssistantInvite, CompleteAssignmentOnboarding,
│   │                      RevokeAssignment, GrantMedicalEditDelegation, RevokeMedicalEditDelegation,
│   │                      RequestMedicalEditDelegation, ApproveMedicalEditDelegationRequest,
│   │                      RejectMedicalEditDelegationRequest [D-32]
│   ├── MedicalRecords/    SaveMedicalRecord, RequestMedicalRecordChange, ApproveMedicalChangeRequest,
│   │                      RejectMedicalChangeRequest, UpdateMedicalRecordVisibility, SaveOdontogram,
│   │                      SaveFollowUp
│   ├── MedicalFiles/      UploadMedicalFile, UpdateMedicalFileVisibility
│   ├── Otp/               RequestPasswordResetOtp, VerifyPasswordResetOtp, ResetPasswordWithToken
│   ├── Auth/              ChangeTemporaryPassword, ChangePassword [D-66], ChangePhone [D-68], InvalidateOtherSessions, IssueManualPasswordReset,
│   │                      VerifyManualResetCode, ResetPasswordWithManualCode [D-36]
│   ├── Consents/          AcceptConsent, PublishConsentText
│   ├── Reports/           BuildOperationalReport
│   └── Numbering/         ReserveNextNumber
├── Console/Commands/      GenerateSessionsCommand, MarkLateAppointmentsCommand,
│                          CancelUndecidedAppointmentsCommand, CreateSuperadminCommand
├── Enums/                 (lihat 11-glossary.md §5)
├── Exports/               OperationalReportExport (maatwebsite)
├── Http/
│   ├── Controllers/
│   │   ├── Auth/          OtpPasswordResetController, TemporaryPasswordController, ConsentController,
│   │   │                  ManualResetCodeController [D-36]
│   │   ├── Patient/       DashboardController, BookingController, AppointmentController,
│   │   │                  FamilyMemberController, VisitHistoryController, FollowUpController
│   │   ├── Staff/         DashboardController, AppointmentApprovalController, AppointmentController [D-28],
│   │   │                  WalkInController, PatientPasswordResetController [D-36],
│   │   │                  QueueController, PracticeScheduleController, SessionController,
│   │   │                  DoctorSettingController, PatientController, VisitController,
│   │   │                  MedicalRecordController, OdontogramController, MedicalFileController,
│   │   │                  MedicalChangeRequestController, AssistantInviteController, AssistantAssignmentController [D-86],
│   │   │                  AssignmentOnboardingController, DelegationController,
│   │   │                  DelegationRequestController [D-32], ReportController
│   │   ├── Admin/         UserController, UserPasswordResetController [D-36], BranchController,
│   │   │                  DoctorController, SystemSettingController,
│   │   │                  ToothConditionController, ConsentTextController, AuditLogController,
│   │   │                  WhatsappConnectionController
│   │   ├── Polling/       SessionSummaryController, MyAppointmentStatusController,
│   │   │                  StaffQueueController, NotificationCountController
│   │   ├── NotificationController.php   tandai dibaca (satu / semua), semua role [D-19, DL-53]
│   │   └── PublicScheduleController.php
│   ├── Middleware/        EnsurePasswordIsChanged, EnsureConsentIsCurrent (+ bawaan kit)
│   ├── Requests/{Patient,Staff,Admin,Auth}/   satu FormRequest per aksi tulis
│   └── Resources/         API Resource untuk SEMUA data yang dikirim ke frontend [DL-32]
├── Integrations/          WhatsappServiceClient (HTTP + HMAC ke whatsapp-service)
├── Jobs/                  SendPasswordResetOtp
├── Models/
├── Notifications/         (lihat §9)
├── Policies/
└── Support/               PhoneNumber, FdiTooth, ClinicClock, TemporaryPassword [D-36]
routes/
├── web.php                publik, auth, portal pasien; me-require staff.php, admin.php, polling.php
├── staff.php              prefix /staff, name staff.*
├── admin.php              prefix /admin, name admin.*
├── polling.php            prefix /polling, name polling.*
├── settings.php           (bawaan kit)
└── console.php            jadwal scheduler
```

Pola memecah route mengikuti cara kit me-`require` `settings.php` dari `web.php` [KIT, DL-21].

**Kontrak akun/pasien petugas [D-127, MT-T4.5-02; dipakai MT-T4.5-03]:**

- Rencana disetujui: test Feature `Patients/CreateTemporaryAccountTest.php` dan `StaffPatientCreationTest.php` ditulis dahulu → jalankan merah → implementasi Action/Policy → hijau dan regresi D-56/D-70/admin → seluruh F2 (dua Pest) → review sendiri → catat bukti 08 §4, commit identitas user, merge `--no-ff` staging. Tanpa controller/route/UI/paket/subagent/DB manual atau dokumen rencana tambahan.
- `CreateTemporaryAccount::handle(array $attributes, User $actor, AppointmentSession $session): User`; `CreatePatient::handle(array $attributes, ?User $actor = null, ?AppointmentSession $session = null): Patient`; `AddFamilyMember::handle(User $user, array $attributes, ?User $actor = null, ?AppointmentSession $session = null): Patient`. Pasangan actor/session harus lengkap. Pemakaian primitive CreatePatient tanpa pasangan tetap D-56 (internal, bukan pintu masuk HTTP); AddFamilyMember dua argumen tetap jalur pemilik akun D-70. Controller harus selalu memasok actor/session untuk jalur petugas, dan membungkus pembuatan akun/pasien bersama `CreateStaffAppointment` dalam transaksi agar kegagalan booking tidak meninggalkan akun/pasien.
- Jalur petugas memuat ulang sesi beserta dokter/cabang di transaksi lalu memeriksa `PatientPolicy::createForStaff(User, AppointmentSession): Response`: `patients.manage` wajib (403), dokter aktif dan `canOperatePractice` untuk pasangan tepat (404), pengecualian Superadmin D-120/126. Tidak memerlukan `appointments.manage` pada Action akun/pasien; booking tetap pemeriksaan D-126. Target keluarga dimuat ulang dan dikunci, wajib role patient + AccountStatus Active; selain itu/ID hilang 404.
- Akun sementara: nama string wajib max150, HP string wajib, normalisasi D-49 sebelum unique global `users.phone` (termasuk nonaktif). Bentrok, termasuk constraint DB pada race, 422 `phone` dengan `validation.unique` yang ada (**Nomor HP sudah dipakai.**); tidak menautkan otomatis atau mengubah akun lama. Akun Active, role patient, hash `TemporaryPassword::VALUE`, flag true, last_login null; satu pasien self dengan nama/HP akun dan pembuat actor, No. RM via CreatePatient. Tanpa login, consent palsu atau notifikasi; hanya mengembalikan User (password/remember_token hidden), tanpa kredensial di respons/log. Identitas opsional tidak diterima pada jalur akun sementara ini; hanya name/phone.
- Offline: nama+HP wajib, normalisasi HP; HP boleh sama pasien/akun lain; account_user_id dan hubungan null, pembuat actor. Hanya identitas opsional NIK string 16 digit/tanggal lahir Y-m-d/gender enum/alamat string nullable sesuai D-70. Keluarga petugas: nama wajib, hubungan child/spouse/parent/other (default other untuk null/kosong), self ditolak, HP null, owner eksplisit dan pembuat actor. Identitas opsional sama D-70. Field sisipan ID/akun/pembuat/No. RM/password/flag/status diabaikan; seluruh credential, sesi, consent akun lama tetap.
- Audit `auth/create_temporary_account`: causedBy actor, performedOn akun baru, properties persis `{user_id, result:'success', method:'staff_patient'}`. Pemberian role juga audit `access/assign_role` mengikuti kewajiban perubahan role 07 §7/pola admin: properties persis `{giver_user_id, receiver_user_id, scope:{account_user_id}, before:{roles:[]}, after:{roles:['patient']}}`, tanpa nama/HP/password/hash. Akun+role+profil+No. RM+kedua audit atomik. Tidak ada audit patients pada penciptaan offline/keluarga karena kategori 07 §7 untuk ubah identitas/pindah/tautkan; created_by_user_id menyimpan pelaku pembuatan.
- Pesan petugas **“Minta pasien login dan mengganti password sekarang di klinik.”** wajib pada controller/UI MT-T4.5-03/04, bukan respons Action. Setelah login akun nyata melewati gerbang password D-62 lalu persetujuan D-64 sebelum fitur lain.

**Kontrak pendaftaran petugas [D-126, MT-T4.5-01; dipakai MT-T4.5-03/04]:**

- `CreateStaffAppointment::handle(User $creator, Patient $patient, AppointmentSession $session): Appointment`, inject `GenerateAppointmentReference`, `RecordAppointmentEvent`, `EnsureAppointmentSessionAvailable`. Pasien harus sudah tersimpan; pembuatan pasien/akun tetap MT-T4.5-02. Pasien offline, akun lain, dan keluarga boleh tanpa syarat kepemilikan atau filter aktif tambahan pasien.
- SELECT pertama transaksi mengunci sesi `lockForUpdate`, lalu memuat ulang dokter/cabang dan pasien tanpa memutasi model masukan. `AppointmentPolicy::createForStaff(User, AppointmentSession): Response` wajib `appointments.manage` (**403** tanpa izin), dokter aktif + `canOperatePractice` pasangan sesi; pengecualian Superadmin sama D-120. Luar scope atau ID hilang **404**. Action memeriksa Policy setelah kunci; FormRequest MT-T4.5-03 dapat memakai Policy sama.
- Urutan validasi: scope → Open dan `now < ends_at` → horizon tanggal lokal D-116 → duplikat pemakai kuota → kuota. `EnsureAppointmentSessionAvailable::handle(Patient, AppointmentSession): void` memusatkan empat aturan sesi bagi online/petugas; ownership online tetap di Action online. Pesan/key 422 tetap `appointments.session_closed`, `beyond_horizon`, `duplicate`, `capacity_full`, tanpa teks baru.
- Sukses langsung **insert Registered/Offline**, `created_by_user_id = approved_by_user_id = creator.id`, `approved_at = now` UTC, `queue_number = max(queue_number) + 1` seluruh appointment sesi termasuk yang dibatalkan, `sort_order = queue_number`. Tidak melewati PendingApproval. Satu event `status_changed` null → Registered, aktor creator/alasan null; `queue_version +1` tepat sekali. Insert, reservasi referensi, nomor antrean, event dan versi atomik. **Tanpa notifikasi apa pun:** `AppointmentApproved` khusus persetujuan PendingApproval, bukan walk-in/offline.
- Kuota penuh melempar **`App\Exceptions\AppointmentCapacityExceeded extends ValidationException`**, status **422**, `errors() = ['appointment_session_id' => ['Kuota sesi ini sudah penuh. Silakan pilih sesi lain.']]`. Property publik readonly **`alternativeSessions`** bertipe `Illuminate\Database\Eloquent\Collection<int, AppointmentSession>` membawa alternatif, tanpa model di bag errors atau response HTTP dari Action. Untuk online, guard melempar subtype sama dengan koleksi kosong, respons validasi tetap. **MT-T4.5-03 menangkap subtype ini untuk menyajikan alternatif melalui Resource**; endpoint/flash/props/Resource belum dibuat pada microtask ini.
- Alternatif **hanya `starts_at > starts_at` sesi diminta**, urut `starts_at`, lalu `id` naik; dokter/cabang sama, Open, `ends_at > now('UTC')`, dalam horizon lokal inklusif, `filled_capacity < capacity`, pasien belum mempunyai appointment pemakai kuota di calon sesi. Filter sebelum LIMIT **`config('clinic.alternative_sessions_max')`**, saat ini **5**; boleh kosong. Sesi berjalan boleh bila memenuhi kondisi. Hitungan memakai scope `consumingCapacity`, sumber online/offline berbagi kuota. Hasil hanya informasi saat dibaca; pilihan alternatif harus memvalidasi/mengunci ulang, tanpa reservasi atau pendaftaran otomatis.
- Model alternatif hanya memilih `id`, `doctor_id`, `branch_id`, `starts_at`, `ends_at`, `state`, `capacity`, ditambah integer `filled_capacity` dan `remaining_capacity = capacity - filled_capacity`. Tanpa identitas pasien/akun/klinis. Whitelist HTTP/format tanggal oleh Resource MT-T4.5-03/04, bukan serialisasi model langsung.
- `AppointmentSession::bookingHorizonEndsAt(): CarbonImmutable` mengembalikan UTC **batas eksklusif awal hari sesudah tanggal horizon lokal**, dihitung dengan `addMonthsNoOverflow`; guard/alternatif memakai batas sama. `AppointmentSession::nextQueueNumber(): int` dipakai ApproveAppointment dan Staff; **wajib sesi sudah dikunci pemanggil**. Harapan test online/persetujuan/konkurensi tetap. Config `alternative_sessions_max` sudah ada = 5; tidak ada perubahan schema/enum/route/config/teks.

**Rencana D-126:** branch `feat/t4-5-walk-in-petugas` dari staging → Feature `CreateStaffAppointmentTest` merah dahulu (TC-10/45/54, scope, batas waktu/horizon/config, rollback, SELECT pertama berkunci, tanpa notifikasi) → Action/Policy/ekstraksi helper diizinkan → hijau dan regresi online/persetujuan → seluruh F2 dua Pest → self-review sendiri → bukti 08 §4/decision log → commit identitas user/merge --no-ff staging. Tanpa controller/route/UI/pasien baru/DB manual/subagent/paket/rencana tambahan. Referensi API: [validasi](https://laravel.com/docs/13.x/validation#manually-creating-validators), [kunci sesi](https://laravel.com/docs/13.x/queries#pessimistic-locking), [agregasi relasi](https://laravel.com/docs/13.x/eloquent-relationships#counting-related-models), [respons Policy](https://laravel.com/docs/13.x/authorization#policy-responses).

**Kontrak pembatalan otomatis [D-125, MT-T4.4-01]:**

- `CancelUndecidedAppointments::handle(): int` tanpa argumen mengembalikan jumlah pendaftaran dibatalkan; constructor meng-inject `RecordAppointmentEvent`. Calon sesi `ends_at <= now('UTC')` yang masih mempunyai PendingApproval diiterasi `lazyById()` bawaan Laravel, tanpa batas batch bisnis baru. Semua state sesi dan praktik nonaktif termasuk; tidak ada pembatasan dokter/cabang/akun.
- Satu transaksi per sesi; SELECT pertama di transaksi mengunci baris sesi `lockForUpdate`, lalu waktu terbaru diperiksa melalui `ClinicClock::isSessionFinished`: **tepat now = ends_at sudah selesai**. Pending terkini dimuat berurutan ID dengan eager loading `patient.accountUser`. Setiap pendaftaran menjalankan `ensureCanTransitionTo(Cancelled)`, menyimpan `status=cancelled`, `cancelled_at=now` UTC, `cancelled_by_user_id=null`, `cancellation_reason` dari `appointments.cancelled_by_system_reason`: **Sesi telah selesai sebelum pendaftaran diputuskan.**
- Event melalui `RecordAppointmentEvent::statusChanged(from: PendingApproval, actor: null, reason: alasan sistem)` dan **queue_version +1 per appointment** berada dalam transaksi yang sama. Kuota kembali melalui `consumingCapacity`; kapasitas sesi, nomor antrean dan status selain PendingApproval tidak diubah. Kegagalan satu event membatalkan seluruh batch sesi serta callback-nya; sesi lain mempunyai transaksi sendiri. Jalan ulang tidak menggandakan pembatalan/event/versi/notifikasi. Waktu dan pending diperiksa ulang setelah pemilihan calon sesi agar perubahan sebelumnya dihormati.
- `CancelUndecidedAppointmentsCommand`, signature **`app:cancel-undecided-appointments`**, memanggil Action sekali dan mencetak **`Pendaftaran yang dibatalkan otomatis: {jumlah}.`** termasuk 0, lalu `SUCCESS`; description **Batalkan pendaftaran yang belum diputuskan setelah sesi selesai.** `routes/console.php`: `Schedule::command(CancelUndecidedAppointmentsCommand::class)->everyMinute()`, zona server dari app.timezone, cron **`* * * * *`**, tanpa `withoutOverlapping`/`onOneServer` sesuai D-125 karena kunci sesi dan pemeriksaan pending menjaga idempotensi. Tidak ada route/props/UI baru; panel notifikasi tetap T5.6.
- Rencana disetujui: Feature `CancelUndecidedAppointmentsTest.php` ditulis dahulu dan dijalankan merah; Action/command/notifikasi/terjemahan/scheduler diimplementasikan; test hijau, F2 lengkap termasuk dua perintah Pest, `php artisan schedule:list` baca-saja, review F3 sendiri; kontrak §2.2/§9, bukti 08 §4 dan D-125 diperbarui, commit identitas user lalu merge `--no-ff` staging. Tanpa subagent, DB manual, atau dokumen rencana tambahan.

Rujukan: [lazyById Laravel 13](https://laravel.com/docs/13.x/eloquent#chunking-using-lazy-collections), [pessimistic locking](https://laravel.com/docs/13.x/queries#pessimistic-locking), [scheduler](https://laravel.com/docs/13.x/scheduling#scheduling-artisan-commands).

**Kontrak event dan referensi pendaftaran [D-115, MT-T4.1-02]:**

- `RecordAppointmentEvent::statusChanged(Appointment $appointment, ?AppointmentStatus $from, ?User $actor = null, ?string $reason = null): AppointmentEvent` menulis `StatusChanged`, asal dari `$from` (null untuk status awal), tujuan dari status model setelah perubahan, kolom urutan null.
- `RecordAppointmentEvent::reordered(Appointment $appointment, int $fromSortOrder, ?User $actor = null, ?string $reason = null): AppointmentEvent` menulis `Reordered`, asal urutan dari parameter, tujuan dari `sort_order` model setelah perubahan, kolom status null. Kedua method memakai `occurred_at = now()` UTC, aktor null berarti sistem, tidak mengubah appointment/nomor antrean dan tidak memeriksa transisi. Pemanggil menyatukan perubahan appointment dan event dalam transaksi (§5.1); Action ini hanya mencatat event.
- `GenerateAppointmentReference::handle(AppointmentSession $session): string` meng-inject `ReserveNextNumber`, memuat cabang dengan `loadMissing('branch')`, dan memakai tanggal `starts_at` di zona cabang melalui `ClinicClock`. Key **global per tanggal lokal sesi**, `appointment_reference:YYYYMMDD`, dipakai lintas cabang/dokter/sesi; hasil `BK-YYYYMMDD-NNNN` minimum empat digit, 9999 dilanjutkan 10000. Tanggal pembuatan booking tidak dipakai.
- Referensi wajib dibuat **dalam transaksi pemanggil yang sama dengan insert appointment**, tanpa transaksi tambahan di Action. `ReserveNextNumber` menolak pemanggilan tanpa transaksi dengan `LogicException`; rollback membatalkan reservasi bersama insert. Tidak ada endpoint/controller/notifikasi baru dalam microtask ini.

**Kontrak pengingat dashboard petugas [D-123, MT-T4.3-03 bagian A]:**

- **GET `/staff/dashboard`**, nama **`staff.dashboard`**, `Staff\DashboardController::index(Request)`, Inertia **`staff/dashboard`**. Middleware route `can:viewAny,Appointment` memakai `AppointmentPolicy::viewAny`: wajib **appointments.manage**, termasuk Superadmin; tanpa izin 403. Auth dan gerbang global password sementara, consent, onboarding tetap. User berizin tanpa scope memperoleh angka 0.
- Prop halaman hanya **`pendingApprovalsReminderCount: number`** (integer ≥0), whitelist `DashboardPendingApprovalsResource`. SQL COUNT hanya PendingApproval dalam `Appointment::operableBy(user)` untuk **tanggal starts_at = hari ini lokal cabang ATAU starts_at <= now UTC < ends_at**. Awal tanggal lokal inklusif, tengah malam berikutnya eksklusif. Sesi lintas tengah malam yang masih berjalan termasuk; sesi besok/kemarin selesai dan luar scope tidak termasuk. State sesi tidak menjadi syarat: Open/Closed/Cancelled dan sesi hari ini yang selesai tetap dihitung. GET tidak membuat notifikasi atau mengubah pendaftaran.
- `Appointment::prioritySessions()` adalah scope bersama pengingat dan subquery `is_priority` daftar persetujuan D-121. Konversi tengah malam memakai `ClinicClock`; tanpa penghitungan per baris PHP. Scope operasional/pencabutan assignment tetap D-121. Shared **pendingApprovalsCount** tetap seluruh pending scope tanpa batas prioritas, sehingga kedua angka bisa berbeda; tidak menimpa shared prop.
- **Entry `/dashboard` [D-124, MT-T4.3-03 bagian B — penundaan di bawah SUDAH dilepas]:** `Staff\DashboardController::entry(Request)` melayani route `dashboard` (`routes/web.php`, nama tetap): user lolos `can('viewAny', Appointment::class)` (= `appointments.manage`, sama dengan gerbang `staff.dashboard`) → redirect **`staff.dashboard`**; lainnya render Inertia `dashboard` (kit, tidak dihapus) sampai `patient/dashboard` T4.9-01. Login dan redirect lain ke `route('dashboard')` tidak berubah; flash toast tetap sampai ke `staff.dashboard` melalui dua redirect. Item sidebar "Dashboard" memakai `staff.dashboard` bila user berizin `appointments.manage` (design/03 §2.1).
- **Penundaan entry `/dashboard` (revisi D-123; dilepas oleh D-124):** bagian A mempertahankan route kit `/dashboard` bernama `dashboard` tanpa perubahan pada `routes/web.php`. **MT-T4.3-03 bagian B** membuat `staff/dashboard.tsx` sekaligus pengalihan user berizin **appointments.manage** dari `/dashboard` ke **`staff.dashboard`**; lainnya tetap kit sampai `patient/dashboard` T4.9-01. Method entry dan test entry ditunda, bukan bagian A. Bagian B perlu menyesuaikan penggunaan URL dashboard dalam test flash/akses dengan kontrak pengalihan sambil mempertahankan harapan bisnis lama; jangan mengubah diam-diam. Halaman kit tidak diubah/dihapus dalam bagian A, login tetap redirect ke `/dashboard`.
- **Kontrak bagian B:** halaman `resources/js/pages/staff/dashboard.tsx` menerima `pendingApprovalsReminderCount`, menampilkan alert warning bila >0 dengan teks **“N pendaftaran menunggu untuk sesi hari ini”** dan tombol **“Tinjau”** menuju **`staff.approvals.index`** (`/staff/approvals`). Pada 0 alert tidak ditampilkan. Tidak ada props kartu angka/sesi/dokter/cabang tambahan (T5.7), polling atau notifikasi baru. Bagian A sementara memakai Feature **withoutVite() + component('staff/dashboard', false)**; bagian B melepas pengecualian tersebut setelah halaman ada, tanpa mengubah harapan lain. **Selesai di bagian B [D-124]:** halaman `staff/dashboard.tsx` ada dan pengecualian dilepas dari `DashboardPendingApprovalsTest`; teks h1/judul/breadcrumb "Dashboard".

**Rencana D-123:** Feature `DashboardPendingApprovalsTest` merah → controller/Resource/route/scope bersama + adaptasi subquery approvals → hijau termasuk regresi D-121/login/dashboard kit/shared props → seluruh F2 dua Pest → self-review sendiri → bukti 08 §4/decision log → commit identitas user/merge --no-ff staging. Tanpa `.tsx`, Browser test baru, DB manual, paket, subagent atau dokumen rencana tambahan. Referensi API: [local scopes](https://laravel.com/docs/13.x/eloquent#local-scopes), [otorisasi route](https://laravel.com/docs/13.x/authorization#via-middleware).

**Kontrak daftar persetujuan petugas [D-121, MT-T4.3-02 bagian A]:**

- **GET `/staff/approvals`**, nama **`staff.approvals.index`**, `AppointmentApprovalController::index(AppointmentApprovalIndexRequest)`, Inertia **`staff/approvals/index`**. Auth dan seluruh gerbang global tetap. `AppointmentPolicy::viewAny` wajib `appointments.manage` (403 termasuk Superadmin bila tidak punya), tanpa syarat `schedules.manage`. User berizin tanpa scope mendapat daftar kosong.
- Scope daftar/count sama D-120: dokter/cabang/pasangan `doctor_branches` aktif + pemilik dokter atau assignment **Active pada pasangan tepat**. Superadmin berizin melihat seluruh sesi termasuk praktik nonaktif dan sesi tanpa pasangan. `Appointment::operableBy(User)` dipakai daftar/count; `DoctorBranch::operableBy(User, string $permission = 'schedules.manage')` mendapat argumen `appointments.manage` untuk opsi/filter halaman ini. Default semua pemakai jadwal tetap.
- Query filter **doctor_id/branch_id nullable integer**, **date nullable Y-m-d**, default **semuanya null** = seluruh pending. Format salah mengikuti validasi D-113 (JSON 422/form redirect); ID tidak ada/di luar scope atau pasangan filter di luar scope **404**. Superadmin hanya memeriksa masing-masing ID ada, tanpa kewajiban pasangan. Tanggal memakai **starts_at lokal cabang**, batas tengah malam inklusif sampai tengah malam berikutnya eksklusif. Input lain tidak menjadi filter.
- Hanya `PendingApproval`, **termasuk sesi Closed/Cancelled/selesai**; GET tidak mengubah status, pembatalan otomatis tetap T4.4. **is_priority** true bila tanggal starts_at = hari ini lokal cabang **ATAU** sesi sedang berjalan (`starts_at <= now < ends_at`, termasuk lintas tengah malam), tanpa syarat state. Urutan global sebelum pagination: prioritas dahulu → starts_at naik → created_at naik → id naik. UI mengelompokkan baris prioritas sebagai “Sesi hari ini/berjalan” di atas **pada setiap halaman paginator**.

| Prop halaman | Kontrak |
|---|---|
| `filters` | `{doctor_id: number|null, branch_id: number|null, date: string|null}` |
| `doctors` | `[{id, display_name, branches: [{id, name, timezone}]}]` melalui `SessionDoctorResource`/`ScheduleBranchResource`, semua pasangan scope tanpa dipersempit filter, urut doctor_id lalu branch_id. Superadmin juga menerima pasangan nonaktif; sesi tanpa pasangan tetap tampil tetapi tidak menambah opsi |
| `approvals` | Paginator Resource Laravel standar **`{data, links, meta}`**, **20/baris**, query `page` bawaan, tautan mempertahankan query. `links={first,last,prev,next}` (prev/next nullable); `meta` bawaan memuat current_page/from/last_page/links/path/per_page/to/total; from/to null saat kosong. `meta.links` entri `{url: string|null,label: string,active: boolean,page?: number|null}` (page tidak ada pada pemisah “...”, sesuai Laravel 13) |

Whitelist persis **`approvals.data[]`** (semua id/kuota/urutan = number; enum bernilai string glossary):

```text
{
  id, reference_number,
  source, source_label, status: 'pending_approval', status_label: 'Menunggu Persetujuan',
  created_at, is_priority: boolean,
  patient: {id, name, medical_record_number},
  session: {
    id, doctor_id, doctor_name, branch_id, branch_name, branch_timezone,
    starts_at, ends_at, state, state_label,
    capacity, filled_capacity, remaining_capacity,
    is_running: boolean, is_finished: boolean
  },
  events: [{
    id, event_type, event_type_label,
    from_status: AppointmentStatus|null, from_status_label: string|null,
    to_status: AppointmentStatus|null, to_status_label: string|null,
    from_sort_order: number|null, to_sort_order: number|null,
    reason: string|null, occurred_at
  }]
}
```

- Semua timestamp **ISO-8601 UTC**, frontend memformat di `session.branch_timezone`; seluruh label enum dari server. `filled_capacity` SQL COUNT scope consumingCapacity (pending termasuk), `remaining_capacity = capacity - filled_capacity`. Events hanya milik pendaftaran tersebut, urut occurred_at lalu id naik, kosong `[]`. Relasi pasien/sesi/dokter/cabang/events eager loaded; jumlah query tidak bertambah per baris. Tanpa HP/NIK/alamat/akun pasien, actor_user_id, kredensial atau data klinis/internal_note.
- Shared prop **`pendingApprovalsCount: number`**, lazy closure `HandleInertiaRequests` lewat whitelist `PendingApprovalsCountResource`, tersedia pada **semua halaman Inertia**. Jumlah seluruh PendingApproval scope **sebelum filter/pagination**, termasuk sesi closed/cancelled/selesai; **0 untuk tamu/tanpa appointments.manage**. Scope dibaca ulang setiap request, pencabutan assignment/keputusan langsung tercermin. Bagian B menambah tipe shared prop dan badge neutral “Persetujuan N” di sidebar; tanpa polling baru.
- Sheet memakai data baris, tanpa GET detail tambahan. `id` cukup untuk tautan “Lihat detail” tujuan `staff/appointments/show` yang **baru tersedia MT-T4.6-03**, jangan menganggap route sudah ada. Aksi memakai dua POST D-120 di bawah, Setujui hanya Open dan belum selesai, Tolak tanpa batas state/waktu; flash toast tetap D-120, redirect GET memperbarui daftar/count. Bagian A tidak membuat `.tsx`/Browser test baru; Feature sementara **withoutVite() + component('staff/approvals/index', false)** sampai bagian B.

**Rencana D-121:** Feature `AppointmentApprovalIndexTest` + tambahan `SharedPropsTest` merah dahulu → controller/request/policy/route/Resource/scope/shared props → hijau → semua F2 dua perintah Pest → self-review sendiri → bukti 08 §4/decision log → commit identitas user dan merge --no-ff staging. Tanpa DB manual, paket, perubahan harapan test jadwal/sesi, subagent atau dokumen rencana tambahan. Referensi API: [Resource pagination](https://laravel.com/docs/13.x/eloquent-resources#pagination), [local scopes](https://laravel.com/docs/13.x/eloquent#local-scopes).

**Kontrak keputusan pendaftaran petugas [D-120, MT-T4.3-01]:**

- `POST /staff/appointments/{appointment}/approve` (`staff.appointments.approve`, `AppointmentApprovalController::approve`, `ApproveAppointmentRequest`) menerima body kosong; input lain diabaikan. `POST /staff/appointments/{appointment}/reject` (`staff.appointments.reject`, method `reject`, `RejectAppointmentRequest`) menerima hanya **`rejection_reason`**: required/string/max255, trim middleware standar. Pesan Indonesia standar D-113 dengan attribute **Alasan penolakan**. Binding Appointment, auth dan gerbang global tetap; tanpa GET/props daftar pada microtask ini (MT-T4.3-02).
- `AppointmentPolicy::approve/reject(User, Appointment)` memerlukan `appointments.manage` (403 bila tidak ada), dokter sesi aktif dan `canOperatePractice(doctor, branch)`; Superadmin berizin dapat mengoperasikan praktik nonaktif seperti AppointmentSessionPolicy. Luar scope atau ID hilang **404**, memperbaiki teks microtask “403” melalui D-120. FormRequest memanggil Policy; Action mengulangi Policy pada model terbaru setelah kunci agar scope yang dicabut tidak lolos.
- `ApproveAppointment::handle(Appointment $appointment, User $approver): Appointment` dan `RejectAppointment::handle(Appointment $appointment, User $actor, string $reason): Appointment`. Satu transaksi: **SELECT pertama mengunci sesi FOR UPDATE**, lalu membaca ulang appointment, Policy dan transisi enum dari PendingApproval. Approve memerlukan sesi Open dan `!ClinicClock::isSessionFinished(ends_at)` (galat 422 `appointment_session_id`, `appointments.session_closed`); boleh saat sesi berjalan dan walau kuota penuh karena pending sudah memakai kuota. Reject **tidak dibatasi state/waktu sesi**, menyimpan alasan; tidak mengisi kolom persetujuan/antrean. Validasi alasan yang sama dijaga di Action untuk pemanggilan langsung.
- Approve menyimpan Registered, approved_by_user_id, approved_at now UTC, queue_number = max seluruh nomor sesi +1, sort_order = nomor itu. Reject menyimpan Rejected dan rejection_reason. Kedua perubahan, `RecordAppointmentEvent::statusChanged(from: PendingApproval, actor: petugas, reason: null/alasan)`, dan `queue_version +1` atomik. Kapasitas tersimpan tidak diubah; reject melepas satu pemakaian melalui scope consumingCapacity. Keputusan ulang/model stale mendapat 422 `status` pesan enum D-48 tanpa tulisan/event/versi/notifikasi tambahan. Pembatalan booking lama saat reschedule tetap MT-T4.7-01; otomatis batal akhir sesi T4.4.
- Sukses **redirect back** dan `Inertia::flash('toast', {type:'success', message:...})`. `lang/id/appointments.php`: `approved` = **Pendaftaran :name disetujui. Nomor antrean :number.**; `rejected` = **Pendaftaran :name ditolak.** Nama dari pasien keputusan dan nomor dari hasil Action. Validasi gagal mengikuti respons Laravel biasa (JSON 422 + errors atau form redirect kembali + errors), tanpa toast sukses. Notifikasi sesuai §9.

**Rencana eksekusi MT-T4.3-01 [D-120]:**

1. Branch `feat/t4-3-persetujuan-pendaftaran` dari staging; test pertama dataset dua route berparameter di `tests/Feature/Access/IdorTest.php`, lalu `ApproveAppointmentTest.php`, `RejectAppointmentTest.php`, bagian persetujuan `DoctorWithoutAssistantTest.php`: antrean max+1/urutan/waktu, batas sesi, alasan, kuota tepat sekali, scope/permission, pemilik akun dan snapshot notifikasi, rollback/event/versi → jalankan merah sebelum kode.
2. Dua Action meng-inject RecordAppointmentEvent; controller tipis, dua FormRequest/Policy, dua notifikasi immutable/database/DB::afterCommit, route dan terjemahan berizin → jalankan test di atas sampai hijau. Tanpa React/DB manual/GET daftar/reschedule.
3. Jalankan seluruh F2: Pint, PHPStan 1G, Pest Unit/Feature/Browser paralel lalu Concurrency serial, npm check/types:check/test; service WhatsApp tidak disentuh. Self-review sendiri (tanpa helper), hasil dan log di 08 §4; commit identitas user dan merge --no-ff staging, branch dipertahankan.

**Kontrak pendaftaran online [D-116, MT-T4.2-01]:**

- `CreateOnlineAppointment::handle(User $owner, Patient $patient, AppointmentSession $session): Appointment` meng-inject `GenerateAppointmentReference` dan `RecordAppointmentEvent`. Satu `DB::transaction` mengunci dan membaca ulang baris sesi dengan `lockForUpdate` **di awal transaksi, sebelum pembacaan pasien**, lalu membaca ulang pasien tanpa memutasi model masukan (schema §5.1, MT-T4.2-02). Penulis pada sesi yang sama menunggu kunci sebelum membaca data untuk validasi duplikat/kuota; kunci dilepas saat commit/rollback. Urutan validasi di bawah tetap. Test konkurensi sempat merah pada 64 proses untuk slot terakhir dan dua proses pasien sama, lalu hijau sesudah kunci. Policy/permission dan endpoint tetap MT-T4.2-03.
- Urutan validasi persis §5.1, berhenti pada pelanggaran pertama: `ownsPatient` → `Open` dan `! ClinicClock::isSessionFinished(ends_at)` → horizon tanggal lokal → duplikat pasien memakai scope `consumingCapacity` → jumlah scope itu `< capacity`. Tidak ada batas bawah `starts_at` (sesi berjalan boleh sampai sebelum `ends_at`) atau filter tambahan akun/dokter/cabang aktif.
- Horizon **tanggal**, bukan timestamp UTC: `ClinicClock::toBranchTimezone(now('UTC'), branch.timezone)->startOfDay()->addMonthsNoOverflow((int) config('clinic.booking_horizon_months'))`; bandingkan dengan tanggal lokal cabang dari `starts_at`, inklusif seluruh tanggal terakhir, termasuk akhir bulan/tahun kabisat yang dijepit. Penyelarasan dengan generator D-98 dan jadwal publik D-105 diputuskan orchestrator dan dilaporkan ke user [D-116].
- Berhasil menyimpan `patient_id` terpilih, sesi, `source = Online`, `status = PendingApproval`, `created_by_user_id = owner.id`; kolom persetujuan/antrean/penolakan/check-in/pembatalan/reschedule null. Referensi D-115, insert appointment, event `statusChanged(appointment, from: null, actor: owner)`, dan `queue_version + 1` berada di transaksi yang sama; kegagalan salah satu membatalkan semuanya. Tidak membuat notifikasi, controller, route atau halaman.
- Semua pelanggaran melempar `ValidationException` (status 422) dengan **satu** key dan satu pesan; template fitur `lang/id/appointments.php` [D-113/116]:

| Pelanggaran | Key error | Key terjemahan | Teks persis |
|---|---|---|---|
| Pasien bukan milik akun, termasuk offline/model sebelum dipindahkan | `patient_id` | `appointments.patient_unavailable` | Pasien yang dipilih tidak tersedia dalam akun Anda. Silakan pilih pasien lain. |
| Sesi bukan Open atau `now >= ends_at` | `appointment_session_id` | `appointments.session_closed` | Sesi ini sudah ditutup |
| Tanggal lokal sesi sesudah horizon | `appointment_session_id` | `appointments.beyond_horizon` | Pendaftaran paling jauh :months bulan ke depan. Silakan pilih sesi lain. |
| Pasien sudah punya pendaftaran yang memakai kuota pada sesi yang sama | `patient_id` | `appointments.duplicate` | :name sudah terdaftar di sesi ini (:status) |
| Kuota penuh | `appointment_session_id` | `appointments.capacity_full` | Kuota sesi ini sudah penuh. Silakan pilih sesi lain. |

`:months` dari config, `:name` nama pasien yang telah terbukti milik akun, `:status` label enum pendaftaran aktif. Tidak membocorkan nama/status pasien akun lain. Tidak mengembalikan HTTP response dari Action; adaptor HTTP menyusul di microtask berikutnya.

Rujukan resmi: [Laravel 13 transaksi dan rollback](https://laravel.com/docs/13.x/database#database-transactions), [Laravel 13 penguncian baris](https://laravel.com/docs/13.x/queries#pessimistic-locking), [Laravel 13 respons validasi](https://laravel.com/docs/13.x/validation#validation-error-response-format).

**Kontrak HTTP booking pasien [D-117, MT-T4.2-03; dipakai MT-T4.2-04/05]:**

- `GET /booking` (`patient.booking.create`, `Patient\BookingController::create`) merender **`patient/booking/create`**. `POST /appointments` (`patient.appointments.store`, `Patient\AppointmentController::store`) membuat booking melalui `CreateOnlineAppointment` D-116. Keduanya dalam grup `auth`, mengikuti gerbang password sementara D-62, persetujuan D-64 dan onboarding global; tanpa notifikasi baru. Tidak ada parameter identitas di URL.
- `AppointmentPolicy::create(User $user, ?Patient $patient = null)` memerlukan **role `patient` dan permission `appointments.book-own`**, tanpa bypass Superadmin. Tanpa keduanya 403; pasien akun lain/offline 404 melalui `denyAsNotFound`. GET tanpa argumen pasien memeriksa role/permission saja. Policy ditemukan otomatis dari konvensi model/class Laravel, tanpa pendaftaran provider. Guard kepemilikan 422 dalam Action tetap pertahanan lapis kedua bila pasien berpindah setelah Policy diperiksa.
- GET memakai `PublicScheduleRequest`; query opsional **`branch_id/doctor_id/date`**, default, zona cabang, horizon inklusif, filter aktif, 404 pilihan tidak tersedia dan 422 bentuk/tanggal mengikuti D-105 **persis**. `patient_id` bukan filter GET; pasien dipilih di UI. **Hasil VERIFIKASI design/05 §3.3:** tujuh props `branches`, `doctors`, `filters`, `bookingWindow`, `dates`, `sessions`, `server_time` memakai empat Resource jadwal publik dan bentuk tabel D-105 di bawah; `sessions` hanya dokter+cabang+tanggal terpilih, `dates` seluruh horizon. Tidak mengirim seluruh sesi horizon ke frontend. `AppointmentSession::scopeForBookingWindow` menyatukan SELECT horizon cabang/dokter + satu `withCount` pemakai kuota untuk halaman publik dan booking; tidak memuat relasi appointments/pasien pada setiap sesi.

| Prop tambahan | Bentuk persis / arti |
|---|---|
| `familyMembers` | `{id:number,name:string,medical_record_number:string,relationship_to_account:string\|null,relationship_label:string\|null}[]` melalui `BookingPatientResource`, **hanya milik akun login**; `self` dahulu lalu ID naik; tanpa HP, NIK, alamat, tanggal lahir, ID pemilik/pembuat atau timestamps |
| `defaultPatientId` | ID `self`, atau anggota pertama, atau null bila kosong |
| `activeAppointments` | `{id:number,patient_id:number,appointment_session_id:number,status:string,status_label:string}[]` melalui `BookingActiveAppointmentResource`, hanya milik seluruh pasien akun login yang `consumingCapacity` pada **sessions yang tampil**, urut ID; untuk penanda duplikat pasien terpilih dan ID tautan detail; tanpa identitas/booking akun lain |
| `bookingRules` | `{self_cancellation_cutoff_minutes:number}`, nilai dari config, dikirim melalui Resource whitelist; bukan nilai 60 yang ditulis ulang di klien |

- `StoreOnlineAppointmentRequest` menerima **`patient_id`** dan **`appointment_session_id`** (`required`, `integer`, `exists`); field lain diabaikan. Input kosong/bentuk salah/ID tidak ada → 422 standar `lang/id/validation.php` D-113; attributes **`patient_id = Pasien`**, **`appointment_session_id = Sesi`**. Authorization role/permission sebelum validasi, lalu Policy dengan pasien tervalidasi sebelum Action. ID pasien asing/offline yang ada → 404; ID sesi tidak ada → 422 `exists`. Lookup model ID body di FormRequest, tanpa parameter model route baru.
- Lima pesan/key bisnis D-116 di atas dipertahankan; controller tidak menangkap/mengganti pesan. JSON menerima 422 + `errors`; form/Inertia redirect kembali + errors field. Tidak mengirim sukses/flash booking ketika gagal.
- Sukses redirect ke **`patient.booking.create`** dengan query **`branch_id/doctor_id/date`** dari sesi tersimpan (tanggal lokal cabang), agar kartu yang dibooking tetap tampil. **`Inertia::flash('booking', ...)`** melalui `BookingSummaryResource` dikirim di **`page.flash.booking`** satu respons, bukan props. **Tidak ada toast**, sesuai sheet sukses design/05 §5. Bentuk:

```ts
{
    appointment: {
        id: number; reference_number: string;
        patient_id: number; patient_name: string; doctor_name: string;
        branch_name: string; branch_timezone: string;
        starts_at: string; ends_at: string; created_at: string; // ISO-8601 UTC
        status: string; status_label: string;
    };
    session: PublicScheduleSession; // bentuk sessions D-105, COUNT/queue_version terbaru setelah Action
}
```

- Ringkasan hanya booking pasien terpilih dalam akun sendiri; tanpa `queue_number`, nomor RM, pembuat/penyetuju, metadata internal, atau daftar pasien/antrean lain. Status awal `pending_approval`/Menunggu Persetujuan, tidak memiliki nomor antrean. ID disediakan untuk tautan detail; endpoint detail tetap MT-T4.9-02. Alternatif sesi otomatis DL-42 tetap MT-T4.5-01; microtask ini menyediakan pilihan tanggal/dokter dari props D-105.
- **Batas UI:** MT-T4.2-04 membuat file React halaman serta melepas `withoutVite()` dan argumen `false` pada assertion `component('patient/booking/create', false)` di `OnlineBookingHttpTest` dan kasus booking `IdorTest`; config `ensure_pages_exist` global tidak berubah. **Selesai MT-T4.2-05 (D-119, staging `5e65c3a`):** sheet sukses memakai flash di atas, ditutup melalui “Daftar lagi”/×/Esc, mengosongkan sesi terpilih dan mempertahankan pasien/filter; fokus kembali ke tombol Daftar bila aktif atau paragraf alasan bila nonaktif. Browser `PatientBookingFlowTest` membuktikan alur dan kuota terbaru; tautan detail tetap tertunda T4.9-02. Tidak ada file `.tsx`, Browser test baru, notifikasi atau DB manual pada bagian backend ini. **Selesai (MT-T4.2-04, D-118):** halaman `resources/js/pages/patient/booking/create.tsx`, komponen `components/booking/booking-checklist.tsx`, prop opsional `registeredPatientName` pada `components/appointments/session-picker.tsx`; `withoutVite()` dan argumen `false` sudah dihapus dari `OnlineBookingHttpTest` dan kasus booking `IdorTest` (assertion lain tetap); Browser test `tests/Browser/PatientBookingCreateTest.php`. Props/route tidak berubah.

**Rencana eksekusi MT-T4.2-03 [D-117]:** checkout `feat/t4-2-pendaftaran-online`, fast-forward staging; tulis `tests/Feature/Appointments/OnlineBookingHttpTest.php` dan kasus identitas body/query pada `IdorTest.php` lebih dulu → jalankan merah → tambah route, dua controller, FormRequest, Policy, tiga Resource booking, scope sesi bersama dan label validasi → test hijau beserta `PublicScheduleTest` tanpa perubahan harapan → seluruh F2 (Pest paralel lalu Concurrency serial), self-review sendiri → catat bukti `08` §4, commit identitas user, merge `--no-ff` staging. Rencana/kontrak di bagian ini, tanpa dokumen rencana tambahan atau subagent.

Rujukan resmi: [Laravel 13 discovery Policy dan denyAsNotFound](https://laravel.com/docs/13.x/authorization), [FormRequest dan validasi](https://laravel.com/docs/13.x/validation), [local scope Eloquent](https://laravel.com/docs/13.x/eloquent#local-scopes); flash diverifikasi pada `vendor/inertiajs/inertia-laravel/src/ResponseFactory.php`, `Response.php` dan `Testing/AssertableInertia.php` terpasang v3.7.0.

**Kontrak pengaturan sistem [D-108, MT-T3.6-01 bagian A; dipakai bagian B]:**

- `GET /admin/settings` (`admin.settings.index`, `Admin\SystemSettingController::index`) dan `PATCH /admin/settings` (`admin.settings.update`, `update`) di `routes/admin.php`; tanpa parameter URL. Tetap melalui auth, gerbang password sementara dan persetujuan global. `SystemSettingPolicy::viewAny/update` memerlukan `settings.manage` tanpa bypass role: role lain tanpa permission 403, admin dengan permission eksplisit boleh, Superadmin yang permission-nya dicabut 403. Tidak ada dataset route IDOR baru karena tidak ada parameter identitas di URL.
- GET merender **`admin/settings`**, prop whitelist **`systemSettings:{default_session_capacity:number}`** melalui `SystemSettingResource`; tidak mengirim key asing di DB, aktor, timestamps atau model mentah. Hanya key `SystemSettingKey::DefaultSessionCapacity` yang dibaca; setting hilang 404 tanpa nilai fallback atau pembuatan otomatis.
- PATCH memakai `UpdateSystemSettingRequest`, body **`{key:'default_session_capacity',value:number}`**. `key` wajib dan `Rule::enum(SystemSettingKey::class)`; `value` wajib, integer **1..65535** (batas atas D-108 agar default dapat dipakai pada kapasitas jadwal/sesi unsignedSmallInteger). String integer dari form diterima dan disimpan sebagai angka JSON. Field lain diabaikan. Galat JSON 422 atau galat field Inertia mengikuti request; pesan `lang/id/system-settings.php`: `key.required` **"Pilih pengaturan yang akan diubah."**, `key.enum` **"Pengaturan ini tidak tersedia."**, `value.required` **"Isi kuota default."**, `value.integer` **"Kuota default harus berupa bilangan bulat."**, `value.min` **"Kuota default minimal 1."**, `value.max` **"Kuota default maksimal 65535."**.
- `UpdateSystemSetting::handle(SystemSettingKey $key,int $value,User $actor):SystemSetting` mengunci baris setting dengan `lockForUpdate` dalam transaksi, memperbarui nilai serta `updated_by_user_id`. Nilai integer sama = no-op (termasuk input string integer), tanpa write, perubahan aktor/timestamps atau audit. Nilai berubah mencatat audit **`system-settings/update_system_setting`**, causedBy aktor, properties persis **`{key:'default_session_capacity',before:{value:number},after:{value:number}}`**. Subject **null**: PK setting string tidak kompatibel dengan `activity_log.subject_id` bigint; identitas setting ada di properties.key, tanpa perubahan migration audit. Kegagalan audit membatalkan seluruh perubahan. Setting tidak ditemukan tetap 404, tanpa upsert.
- Sukses (termasuk no-op) redirect `admin.settings.index`, `page.flash.toast` melalui `Inertia::flash`: `{type:'success',message:'Pengaturan berhasil disimpan.'}` (`system-settings.saved`). Tidak menambah cache: pembaca D-90/D-92/D-100 tetap query DB pada setiap request, sehingga form jadwal, sesi manual dan onboarding berikutnya memakai nilai baru. Jadwal dan sesi yang sudah tersimpan tidak diubah.

**Rencana eksekusi MT-T3.6-01 bagian A [D-108]:**

1. Branch `feat/t3-6-pengaturan-kuota` dari staging; tulis `tests/Feature/Admin/SystemSettingManagementTest.php` dahulu. Jalankan `php artisan test tests/Feature/Admin/SystemSettingManagementTest.php` dan pastikan merah karena endpoint belum ada.
2. Implementasi controller/FormRequest/Policy/Resource/Action/route/terjemahan persis kontrak di atas; jalankan file test sampai hijau. Test mencakup whitelist, akses/gerbang, key enum, batas nilai, no-op, rollback audit serta tiga form membaca default baru tanpa perubahan data lama.
3. Jalankan seluruh F2 (Pint, PHPStan `--memory-limit=1G`, Pest lengkap, check, types:check, Vitest); catat bukti di testing §4. Periksa diff sendiri sesuai dispatch, commit identitas user, merge `--no-ff` staging; tanpa React, Browser test baru, paket, subagent atau DB manual.

**Kewajiban MT-T3.6-01 bagian B — SELESAI [D-109, 9 Nov 2026]:** halaman `resources/js/pages/admin/settings.tsx` + komponen `resources/js/components/admin/settings-section.tsx`, menu "Pengaturan sistem" di `app-sidebar.tsx`, Browser test `tests/Browser/SystemSettingFlowTest.php`; `withoutVite()` dan `component('admin/settings', false)` sudah dilepas dari `SystemSettingManagementTest`. Teks dan struktur: D-109. Daftar kewajiban semula:

- Buat halaman React **`admin/settings`** sesuai design/06 §5: baris judul/deskripsi di kiri, panel field di kanan, satu tombol **Simpan** per seksi; seksi saat ini hanya kuota default. Nilai awal form dari `systemSettings.default_session_capacity`, PATCH melalui Wayfinder `admin.settings.update`, body `{key:'default_session_capacity',value}`. Backend mengembalikan galat pada **key/value**; hubungkan galat `value` ke field kuota dan tampilkan galat `key` bila ada. Toast memakai mekanisme bersama `page.flash.toast`. Label/deskripsi UI lain yang belum tertulis perlu diputuskan coordinator.
- Lepas **`withoutVite()`** di `beforeEach` serta **`component('admin/settings', false)`** di `SystemSettingManagementTest` setelah halaman tersedia, bangun aset dan jalankan kembali Feature ini. Jangan mengubah harapan nilai/akses/audit backend untuk menyesuaikan UI.
- Tulis Browser test dahulu sampai merah, lalu implementasi halaman; cakup h1, tombol utama, nilai tersimpan, galat, alur keyboard/fokus, toast dan akses. Gunakan token desain, lebar 390/768/1440 tanpa scroll horizontal, kontras/fokus sesuai design/07 §5; jalankan F2 lengkap. Bagian A hanya kontrak backend, belum memenuhi pemeriksaan halaman ini.

**Kontrak jadwal publik [D-105, MT-T3.5-01; dipakai MT-T3.5-02/03]:**

- `GET /jadwal` di `routes/web.php`, nama **`public.schedule`**, `PublicScheduleController::index(PublicScheduleRequest $request)`, merender Inertia **`public/schedule`**. Tamu dapat membuka tanpa login; tidak menambah cache atau throttle. Gerbang global yang sudah ada tidak diubah. Summary polling masih T5.4, pemasangan polling di halaman T5.5.
- Query opsional **`branch_id`**, **`doctor_id`**, **`date`** (`Y-m-d` lokal cabang). Tanpa pilihan cabang/dokter (termasuk nilai null/kosong), pilih ID terkecil dari pilihan aktif yang sesuai; tanggal default hari ini di zona cabang terpilih, **tidak** melompat ke tanggal bersesi. Cabang/dokter tidak tersedia → ID null, pilihan dan sesi terkait `[]`; tanpa dokter `dates = []`. Tidak ada route berparameter, pagination, rentang tanggal input, atau pilihan semua dokter/cabang pada satu respons.
- `PublicScheduleRequest` mengizinkan publik dan memvalidasi bentuk ID integer/tanggal sebelum lookup. Bentuk salah atau tanggal di luar horizon → HTTP 422 JSON dengan galat field terkait; kunjungan Inertia/form kembali dengan `errors.branch_id/doctor_id/date` melalui pesan validasi Indonesia. ID yang tidak ditemukan/nonaktif atau dokter di luar pasangan aktif cabang terpilih → 404. Parameter selain tiga filter tidak dipakai.
- Pilihan cabang = `branches.is_active`; pilihan dokter = `doctors.is_active` dengan pasangan `doctor_branches.is_active` pada cabang terpilih; urut ID naik. Tidak menambah filter status akun user, klinik atau onboarding [D-98]. Seluruh state sesi tampil, termasuk `closed`, `cancelled` dan sesi hari ini yang sudah selesai, mengikuti state kartu design/05 §3.3.
- Horizon inklusif **hari ini sampai hari ini + `config('clinic.booking_horizon_months')` bulan (12)**, memakai tanggal lokal cabang dan `addMonthsNoOverflow` seperti D-98; akhir bulan/tahun kabisat dijepit. Batas SELECT berupa tengah malam lokal hari pertama sampai sebelum tengah malam sehari sesudah tanggal terakhir, dikonversi UTC lewat `ClinicClock`. Tanpa cabang, metadata kalender memakai zona `config('clinic.timezone')`; daftar sesi/tanggal tetap kosong.
- Empat Resource khusus audiens publik: **`PublicScheduleResource`** (payload halaman), **`PublicScheduleBranchResource`**, **`PublicScheduleDoctorResource`**, **`PublicScheduleSessionResource`**. Waktu `starts_at/ends_at/server_time` ISO-8601 UTC; `date/min_date/max_date` tanggal kalender lokal `Y-m-d`. Props bersama seperti `clinicTimezone` tetap tersedia; jam/kartu publik memakai `branch_timezone` atau zona di pilihan cabang.

| Prop | Bentuk persis / arti |
|---|---|
| `branches` | `{ id: number, name: string, timezone: string }[]`, seluruh cabang aktif |
| `doctors` | `{ id: number, display_name: string, remaining_capacity: number }[]`, seluruh dokter aktif pada cabang terpilih; sisa adalah jumlah sisa sesi **Open dan belum selesai** pada **tanggal terpilih**, per dokter |
| `filters` | `{ branch_id: number \| null, doctor_id: number \| null, date: string }`, pilihan efektif termasuk default |
| `bookingWindow` | `{ min_date: string, max_date: string, branch_timezone: string }`, batas kalender inklusif |
| `dates` | `{ date: string, has_sessions: boolean, remaining_capacity: number }[]`, setiap hari berurutan dalam horizon untuk **dokter+cabang terpilih**; `has_sessions` termasuk Closed/Cancelled/selesai; sisa hanya jumlah sesi Open belum selesai, tanpa sesi = false/0 |
| `sessions` | `{ id: number, doctor_id: number, doctor_name: string, branch_id: number, branch_name: string, branch_timezone: string, starts_at: string, ends_at: string, capacity: number, remaining_capacity: number, is_full: boolean, state: 'open' \| 'closed' \| 'cancelled', state_label: string, is_running: boolean, is_finished: boolean, can_book: boolean, queue_version: number }[]`, **hanya dokter+cabang+tanggal terpilih**, urut `starts_at`, lalu `id` |
| `server_time` | string ISO-8601 UTC saat respons dibuat |

Sisa sesi **`capacity − jumlah appointments.consumingCapacity()`**, semua status kecuali Rejected/Cancelled [D-97], tanpa menjepit nilai ke 0; `is_full = remaining_capacity <= 0`. `can_book = state Open && !is_finished && remaining_capacity > 0`; sesi berjalan tetap bisa selama `now < ends_at` [BOOK-12]. `is_running/is_finished` lewat `ClinicClock`, label state dari enum. Tidak menambahkan status berjalan/selesai ke nilai enum. Nilai negatif tetap jujur pada data yang terlanjur melebihi kapasitas.

Query halaman mengambil kolom sesi yang diperlukan **seluruh horizon cabang terpilih dan seluruh dokter aktifnya**, dengan **satu SELECT `withCount(['appointments as filled_capacity' => consumingCapacity])`**, tanpa mengambil baris appointments/pasien. Koleksi pilihan yang sudah dimuat menyediakan nama/zona tanpa query relasi per sesi. Resource merangkum hasil count SQL menjadi strip tanggal dan sisa tiap dokter, lalu menyaring kartu sesi tanggal terpilih di memori; frontend tidak menerima seluruh sesi 12 bulan. `dates[].remaining_capacity` dan `doctors[].remaining_capacity` menjumlahkan hasil SQL, tidak menghitung baris pendaftaran dalam PHP. Bukti query tetap dan lazy-loading guard: `tests/Feature/Schedules/PublicScheduleTest.php`.

Whitelist publik **tidak** memuat pasien/akun/HP/nomor RM, referensi pendaftaran, `user_id`, `current_appointment_id`, `affected_appointments`, catatan medis, speciality, alamat, pivot atau timestamps internal. Resource staf tidak digunakan untuk halaman publik. MT-T3.5-01 hanya backend: Feature test sementara **`withoutVite()` + `component('public/schedule', false)`**; **MT-T3.5-03 wajib melepas keduanya** setelah halaman/aset tersedia, menambah Browser test dan pemeriksaan UI 390/768/1440. Kontrak pilihan/tanggal di atas dipakai komponen MT-T3.5-02 tanpa membuat route/props lain. **Selesai (MT-T3.5-03, D-107):** halaman `resources/js/pages/public/schedule.tsx` di kerangka publik baru `layouts/public-layout.tsx` (`app.tsx`: `public/*` → `PublicLayout`), komponen `components/booking/session-card.tsx`, `components/appointments/remaining-capacity.tsx` dan `components/appointments/session-picker.tsx`; `withoutVite()` dan argumen `false` sudah dihapus dari `PublicScheduleTest` (assertion lain tetap); Browser test `tests/Browser/PublicScheduleFlowTest.php`. Props/route tidak berubah.

Rujukan resmi Laravel 13: [withCount dan constraint](https://laravel.com/docs/13.x/eloquent-relationships#counting-related-models), [FormRequest after](https://laravel.com/docs/13.x/validation#performing-additional-validation), [Resource](https://laravel.com/docs/13.x/eloquent-resources).

**Kontrak command penerbitan sesi [D-99, MT-T3.2-02]:** `App\Console\Commands\GenerateSessionsCommand` terdaftar otomatis dari `app/Console/Commands`; signature **`app:generate-sessions`**, tanpa argumen/opsi bisnis tambahan, description **`Terbitkan sesi otomatis berdasarkan jadwal praktik.`**. Method **`handle(GenerateSessions $generateSessions): int`** menerima Action melalui dependency injection, memanggil `handle()` sekali tanpa argumen, mencetak **`Sesi baru yang diterbitkan: {jumlah}.`** dari jumlah insert D-98 (termasuk 0) dan mengembalikan `Command::SUCCESS`; kegagalan Action dibiarkan naik sesuai code style A6. `routes/console.php` memakai **`Schedule::command(GenerateSessionsCommand::class)->dailyAt('01:00')`**, harian pada zona server `app.timezone` (UTC), tanpa override zona, `withoutOverlapping` atau `onOneServer` (D-99). Test kontrak dan jadwal: `tests/Feature/Schedules/GenerateSessionsCommandTest.php`; bukti TDD/F2 dan `schedule:list` di testing §4. Tidak ada HTTP route, props UI atau perubahan kontrak generator. Rujukan resmi: [Artisan dependency injection](https://laravel.com/docs/13.x/artisan#command-structure), [scheduler](https://laravel.com/docs/13.x/scheduling#scheduling-artisan-commands), [API Schedule::events](https://api.laravel.com/docs/13.x/Illuminate/Console/Scheduling/Schedule.html#method_events).

**Kontrak admin cabang [D-76, MT-T2.2-01 bagian A]:**

- `routes/admin.php` di-require dari `web.php`, grup `auth`, prefix `/admin`, name `admin.*`; gerbang password sementara dan consent pada grup web tetap berlaku. GET `/admin/branches` (`admin.branches.index`) → `Admin/BranchController::index`, POST alamat sama (`admin.branches.store`) → `store`, PATCH `/admin/branches/{branch}` (`admin.branches.update`) → `update` dengan route model binding. Tidak ada endpoint hapus atau halaman create/edit/show terpisah.
- `BranchPolicy::viewAny/create/update`: permission `branches.manage`, tanpa batas role tambahan/bypass Superadmin. Tamu redirect login, akun tanpa permission 403 (termasuk admin bawaan); admin yang diberi permission eksplisit boleh [ACCESS-09]. ID cabang tidak ditemukan 404. Cabang adalah data organisasi yang dapat dikelola lintas cabang oleh pemegang permission ini.
- GET merender Inertia **`admin/branches`**. Prop **`branches: { id: number, name: string, address: string | null, timezone: string, is_active: boolean }[]`** melalui `BranchResource`, semua cabang aktif/nonaktif urut ID naik tanpa pagination. Tidak mengirim `clinic_id`, timestamps atau relasi dokter. Props bersama tetap tersedia; daftar kosong `[]`.
- `StoreBranchRequest`: `name` wajib string max150; `address` opsional nullable string; `timezone` opsional, bila absen default `Asia/Jakarta`, bila dikirim wajib string max64 dan zona IANA valid (`timezone` Laravel); `is_active` opsional boolean, default true bila absen. `CreateBranch::handle(array $attributes): Branch` memakai **`Clinic::sole()`** pilot (tidak memilih diam-diam saat klinik nol/lebih dari satu) dan whitelist input; `clinic_id`, `id` dan timestamps sisipan diabaikan.
- `UpdateBranchRequest`: PATCH parsial; hanya `name`, `address`, `timezone`, `is_active` yang dikirim diperbarui, field absen dipertahankan. `name/timezone/is_active` yang dikirim tidak boleh null/kosong; batas/tipe sama seperti store. Alamat boleh dikosongkan menjadi null. `UpdateBranch::handle(Branch $branch, array $attributes): Branch` membatasi empat field tersebut; klinik tidak dapat dipindahkan lewat input. `is_active=false` menonaktifkan, true mengaktifkan kembali, tanpa menghapus cabang/relasi dokter.
- Validasi form/Inertia: redirect kembali dengan `errors.name/address/timezone/is_active`; JSON: HTTP 422 dengan array pesan pada key yang sama. Pesan memakai `lang/id/validation.php`; atribut nama cabang, alamat, zona waktu, status aktif. Sukses: redirect `admin.branches.index`, **`page.flash.toast = { type: 'success', message: 'Cabang <nama tersimpan> berhasil ditambahkan.' }`** atau **`'Cabang <nama tersimpan> berhasil diperbarui.'`** dari `lang/id/branches.php`, melalui `Inertia::flash`.
- Batas bagian A: test kontrak GET sementara memakai `withoutVite()` + `component('admin/branches', false)`. **Bagian B wajib menghapus `withoutVite()` dan argumen false**, setelah halaman/aset tersedia, serta membuat Browser test dan UI 390/768/1440 sesuai design/06 §5. **Selesai (bagian B, D-77):** halaman `resources/js/pages/admin/branches.tsx`, sheet `components/branches/branch-sheet.tsx`, konstanta zona waktu `lib/branch-timezones.ts`; `withoutVite()` dan argumen false sudah dihapus. Tidak mengubah `ensure_pages_exist` global.
- Urutan pelaksanaan bagian A: tulis `Feature/Admin/BranchManagementTest.php` dan dataset TC-36 terlebih dahulu → pastikan merah → implementasi route/Policy/FormRequest/Action/Resource/controller → pastikan hijau → semua F2 → dokumentasikan bukti, commit, merge `--no-ff` ke staging.

Rujukan resmi: [FormRequest dan validasi zona waktu Laravel 13](https://laravel.com/docs/13.x/validation#rule-timezone), [Policy discovery](https://laravel.com/docs/13.x/authorization#policy-discovery), [Resource](https://laravel.com/docs/13.x/eloquent-resources).

**Kontrak admin dokter [D-78, MT-T2.2-02 bagian A]:**

- `routes/admin.php`: GET `/admin/doctors` (`admin.doctors.index`) → `Admin/DoctorController::index`, POST alamat sama (`admin.doctors.store`) → `store`; grup `auth` admin dan gerbang password/persetujuan web yang sudah ada tetap berlaku. Hanya daftar + tambah, tanpa endpoint ubah/nonaktif/hapus atau halaman form terpisah pada microtask ini. Tidak ada route berparameter baru sehingga dataset TC-36 tidak bertambah.
- `DoctorPolicy::viewAny/create`: permission **`branches.manage`** saja sesuai glossary §4 (kelola klinik/cabang/dokter), tanpa batas role tambahan atau bypass. Tamu redirect login; akun tanpa permission 403, termasuk admin bawaan, pemegang `users.manage` saja, dan Superadmin yang permission-nya dicabut; admin dengan permission eksplisit boleh.
- GET merender Inertia **`admin/doctors`**. Prop **`doctors: { id: number, name: string, display_name: string, branches: { id: number, name: string }[], late_after_minutes: number | null, assistants_count: number }[]`** melalui `DoctorResource`; seluruh dokter aktif/nonaktif urut ID naik tanpa pagination. `name` = nama akun, `display_name` = nama tampil dokter. `branches` dalam baris = hanya pasangan `doctor_branches.is_active = true` dengan `branches.is_active = true`, urut ID cabang. `assistants_count` = SQL **COUNT DISTINCT `assistant_user_id`** dari assignment berstatus **`Active`** untuk dokter itu di seluruh cabang; akun yang bertugas di dua cabang dihitung satu kali, `PendingConfiguration`/`Revoked` tidak dihitung. Tidak ada filter akun/cabang tambahan pada hitungan ini. Toleransi null tetap null untuk ditampilkan bagian B sebagai belum dikonfigurasi.
- Prop **`branches: { id: number, name: string }[]`** = pilihan cabang aktif urut ID naik. `BranchOptionResource` dipakai untuk pilihan maupun chip; tidak mengubah kontrak `BranchResource` pengelolaan cabang. Daftar kosong memakai `[]`. Dokter/cabang tidak mengirim model mentah, nomor HP, hash/password, role, ID akun, spesialisasi, status, pivot atau timestamps. Query list memakai eager loading akun/cabang dan agregasi SQL, tanpa menghitung assignment di PHP.
- `StoreDoctorRequest`: field **`name`** wajib string max150, **`phone`** wajib string, dinormalisasi D-49 sebelum unique `users.phone` (termasuk akun nonaktif), **`display_name`** wajib string max150, **`speciality`** opsional nullable string max100, **`branch_ids`** wajib array minimal satu dengan setiap ID integer, distinct dan ada pada cabang aktif. Field tidak valid → redirect kembali dengan error form, atau JSON HTTP 422; key `name/phone/display_name/speciality/branch_ids/branch_ids.<indeks>`, memakai pesan Indonesia `lang/id/validation.php`. Galat format HP tetap teks D-49 pada `phone`.
- `CreateDoctor::handle(array $attributes, User $actor): Doctor`: satu transaksi membuat akun, `assignRole('doctor')`, profil dokter, pasangan cabang dan kedua audit. `users.name/phone` dari input tervalidasi, password hanya dari `TemporaryPassword::VALUE` melalui cast `hashed`, `must_change_password = true`, akun aktif dan `last_login_at = null`. Profil memakai `display_name/speciality`, toleransi null, aktif; pasangan cabang aktif. Field sisipan password/role/status/toleransi/ID akun tidak dipakai. Tidak membuat pasien, persetujuan, asisten atau jadwal otomatis. Kegagalan salah satu audit membatalkan semua data dan audit transaksi tersebut.
- Audit **`auth`**, description **`create_temporary_account`**, properties persis `{ user_id, result: 'success', method: 'admin_doctor' }`; audit **`access`**, description **`assign_role`**, properties persis `{ giver_user_id, receiver_user_id, scope: { doctor_id, branch_ids }, before: { roles: [] }, after: { roles: ['doctor'] } }`. Keduanya `causedBy($actor)` dan `performedOn($user)` akun baru, tanpa nama/nomor HP/kredensial. Login pertama dan ganti password tetap audit D-60/D-62; gerbang mewajibkan password baru sebelum akses lain, kemudian consent.
- Sukses POST redirect **`admin.doctors.index`**, **`page.flash.toast = { type: 'success', message: 'Dokter <display_name tersimpan> berhasil ditambahkan.' }`**, memakai `lang/id/doctors.php` melalui `Inertia::flash`. Password sementara tidak dikirim dalam respons atau dicatat di log. Tidak ada limiter baru pada endpoint tambah.
- **Kewajiban bagian B:** membuat halaman `resources/js/pages/admin/doctors*`, menu sidebar dan Browser test sesuai design/06 §5, serta pemeriksaan UI 390/768/1440 dan keyboard. Pada `tests/Feature/Admin/DoctorManagementTest.php`, hapus **`$this->withoutVite()`** di `beforeEach` dan argumen **`false`** pada seluruh `component('admin/doctors', false)` setelah file/aset tersedia; pertahankan semua assertion data/izin/audit dan jangan ubah `ensure_pages_exist` global. Bagian A tidak menyentuh `resources/js` atau `tests/Browser`; judul/state/dialog/teks UI lain yang belum tertulis diputuskan bagian B.
- **Hasil bagian B [D-79, 8 Nov 2026]:** halaman `resources/js/pages/admin/doctors.tsx` + `components/doctors/doctor-sheet.tsx`, menu "Dokter" di `app-sidebar.tsx`; `withoutVite()` dan argumen `false` dihapus dari `DoctorManagementTest`. Sheet memakai komponen bersama `components/form-sheet.tsx` + `hooks/use-is-phone.ts` (diekstrak dari `branch-sheet`/`family-member-sheets`). Kotak centang cabang mengirim `branch_ids[]`; kotak pertama ber-id `branch_ids` sebagai target fokus galat. Teks UI: D-79.
- Urutan bagian A: test Feature dari microtask + D-78 → merah karena endpoint/Action belum tersedia → implementasi Controller/FormRequest/Policy/Resource/Action/route → test hijau → F2 → catat bukti di testing §4, commit dan merge `--no-ff` ke staging.

Rujukan resmi: [persiapan input dan validasi FormRequest Laravel 13](https://laravel.com/docs/13.x/validation#preparing-input-for-validation), [Eloquent subquery selects](https://laravel.com/docs/13.x/eloquent#subquery-selects), [transaksi Laravel](https://laravel.com/docs/13.x/database#database-transactions), [Spatie role](https://spatie.be/docs/laravel-permission/v7/basic-usage/role-permissions), [Spatie audit subject/causer/properties](https://spatie.be/docs/laravel-activitylog/v4/basic-usage/logging-activity).


**Kontrak admin pengguna/asisten [D-80, MT-T2.2-03 bagian A]:**

- `routes/admin.php`: GET `/admin/users` (`admin.users.index`) → `Admin/UserController::index`, POST alamat sama (`admin.users.store`) → `store`; grup `auth` admin serta gerbang password/persetujuan web tetap berlaku. Hanya daftar dan tambah akun **assistant**, tanpa endpoint ubah/nonaktif/hapus/role/permission/reset. Tidak ada route berparameter baru sehingga dataset TC-36 tidak bertambah.
- `UserPolicy::viewAny/create` memerlukan **`users.manage`** saja (glossary §4), tanpa batas role atau bypass. Tamu redirect login; tanpa izin 403, termasuk pemegang `branches.manage` saja dan Superadmin yang izinnya dicabut; admin dengan izin eksplisit boleh [ACCESS-09].
- GET merender Inertia **`admin/users`**, prop **`users: { id: number, name: string, phone: string, roles: { name: string, label: string }[], account_status: 'active' | 'inactive', account_status_label: string, last_login_at: string | null }[]`** melalui whitelist `AdminUserResource`. Memuat **semua akun semua role, aktif/nonaktif**, urut ID naik; relasi role di-eager-load dan urut nama. Nama/label role persis glossary §3 (Pasien/Asisten/Dokter/Admin/Superadmin); akun tanpa role menerima `[]`. Status/label dari `AccountStatus`. HP dikirim normalisasi `62…`, bagian B menampilkan `0…` berkelompok sesuai design/07 §3. Login terakhir ISO-8601 UTC/null (belum pernah masuk), frontend memformat memakai `clinicTimezone` shared D-73. Tanpa hash/password/remember_token, permissions, flag password sementara, pasien, assignment, timestamps atau model mentah.
- **Daftar tanpa pagination/cari/filter bersifat sementara sampai T8.3**; temuan tertunda: jumlah akun pasien bisa besar. Kelola role/permission/nonaktif penuh tetap T8.3; reset password tetap T7.5. Bagian B pada microtask ini mengikuti kontrak awal ini.
- `StoreUserRequest`: `name` wajib string maksimal 150, `phone` wajib string dan normalisasi D-49 sebelum unique global `users.phone`, termasuk akun nonaktif. Error form/Inertia redirect kembali dengan `errors.name/phone`; JSON 422, pesan Indonesia dari `lang/id/validation.php`. Field sisipan role/password/permissions/status/ID/assignment/cabang tidak dipakai.
- `CreateAssistant::handle(array $attributes, User $actor): User`: transaksi membuat akun dari whitelist name/phone, password konstanta `TemporaryPassword::VALUE` melalui cast `hashed`, `must_change_password=true`, role `assistant`, status aktif dan login terakhir null. Tidak membuat assignment, profil dokter, pasien atau consent otomatis; asisten bergabung ke dokter nanti lewat undangan §5.5. Dua audit di transaksi yang sama; kegagalan salah satunya membatalkan akun/role/seluruh audit.
- Audit `auth`, description `create_temporary_account`, properties persis `{user_id, result:'success', method:'admin_assistant'}`; audit `access`, description `assign_role`, properties persis `{giver_user_id, receiver_user_id, scope:{assignment_ids:[]}, before:{roles:[]}, after:{roles:['assistant']}}`. Keduanya `causedBy($actor)` dan `performedOn($user)` akun baru, tanpa nama/HP/kredensial. Password tidak dikirim dalam respons atau ditulis ke log aplikasi; login pertama tetap melewati gerbang ganti password D-62 lalu consent D-64.
- Sukses POST redirect **`admin.users.index`**, **`page.flash.toast = {type:'success', message:'Pengguna <nama tersimpan> berhasil ditambahkan.'}`** dari `lang/id/users.php` lewat `Inertia::flash`. Tidak menambah limiter baru.
- **Kewajiban bagian B:** halaman `resources/js/pages/admin/users*`, menu sidebar dan Browser test sesuai design/06 §5, cek UI 390/768/1440 dan keyboard; judul/state/dialog/teks lain diputuskan bagian B bila belum tertulis. Pada `tests/Feature/Admin/UserManagementTest.php`, hapus **`$this->withoutVite()`** di `beforeEach` dan seluruh argumen **`false`** pada `component('admin/users', false)` setelah halaman/aset tersedia; pertahankan assertion kontrak/izin/audit, jangan ubah `ensure_pages_exist` global. Bagian A tidak menyentuh `resources/js` atau `tests/Browser`.
- **Hasil bagian B [D-81, 8 Nov 2026]:** halaman `resources/js/pages/admin/users.tsx` + `components/users/user-sheet.tsx`, helper `lib/format-phone.ts` dan `formatDateTime` (`lib/format-date.ts`), menu "Pengguna" di `app-sidebar.tsx`; `withoutVite()` dan argumen `false` dihapus dari `UserManagementTest`. Teks UI: D-81.
- Rencana eksekusi bagian A: tulis Feature dari microtask/D-80 → jalankan merah karena endpoint/Action belum ada → implementasi route/Policy/FormRequest/Action/Resource/controller → jalankan hijau → semua F2 → catat hasil di testing/security, commit, merge `--no-ff` ke staging dan kembali ke staging.

Rujukan resmi: [FormRequest Laravel 13](https://laravel.com/docs/13.x/validation#preparing-input-for-validation), [Policy discovery](https://laravel.com/docs/13.x/authorization#policy-discovery), [Resource whitelist](https://laravel.com/docs/13.x/eloquent-resources), [transaksi dan rollback](https://laravel.com/docs/13.x/database#database-transactions).

**Kontrak undangan asisten [D-83, MT-T2.4-01 backend]:**

- `routes/staff.php`, grup `auth`, dimuat satu baris dari web.php. Gerbang password dan consent web tetap berlaku. GET `/staff/assistants` (`staff.assistants.index`) → `AssistantInviteController::index`; POST `/staff/assistant-invites` (`staff.assistant-invites.store`) → `store`; POST `/staff/assistant-invites/accept` (`staff.assistant-invites.accept`) → `accept`; DELETE `/staff/assistant-invites/{invite}` (`staff.assistant-invites.destroy`) → `destroy`. Binding invite, tanpa endpoint/halaman onboarding atau approve dokter tambahan.
- `DoctorAssistantInvitePolicy::viewAny/create/revoke` mensyaratkan role **doctor**, `assistants.manage`, profil dokter; create juga profil aktif. Revoke hanya undangan dokter pemilik. Tanpa izin 403; undangan dokter lain 404 melalui Policy `denyAsNotFound`; ID tidak ada 404. `accept` hanya role **assistant**; tidak memakai helper Superadmin sebagai bypass.
- `StoreAssistantInviteRequest`: `branch_id` wajib integer dari `branches.is_active=true` **dan** `doctor_branches.is_active=true` milik dokter login; dokter memilih eksplisit meskipun satu cabang. `valid_days` wajib integer jika dikirim; bila tidak ada, default `clinic.invite_valid_days_default`; batas `invite_valid_days_min/max`. Null tidak dianggap default. Field lain diabaikan. Branch tidak tersedia → `branch_id`, pesan `Cabang praktik tidak tersedia. Silakan pilih cabang lain.`; masa berlaku memakai pesan validasi Indonesia bawaan.
- GET Inertia **`staff/assistants/index`**, seluruh baris milik dokter login urut ID naik, tanpa pagination; Resource whitelist + eager loading, tidak ada hash/password/nomor HP/model/pivot mentah. Props:
  - `assistants: {id:number,name:string,branch_id:number,branch_name:string,branch_timezone:string,status:AssignmentStatus,status_label:string,created_at:string|null}[]`, melalui `StaffAssistantResource`; semua status, name = `assistantUser.name`, sejak = created_at assignment asli (tidak direset saat undangan ulang).
  - `invites: {id:number,masked_code:string,branch_id:number,branch_name:string,branch_timezone:string,status:InviteStatus,status_label:string,expires_at:string}[]`, melalui `AssistantInviteResource`; semua status, `masked_code` selalu **`********`**, tanpa bagian asli/hash. Status Pending dengan `expires_at <= now()` ditampilkan Expired; Accepted/Revoked/Expired tetap. Perhitungan ini tidak mengubah database.
  - `branches: {id:number,name:string}[]` dari cabang aktif dengan pasangan praktik aktif milik dokter, urut ID, melalui `BranchOptionResource`; `inviteSettings: {valid_days_default:number,valid_days_min:number,valid_days_max:number}` dari config. Daftar kosong `[]`; tanggal ISO-8601 UTC, UI memakai branch_timezone.
- `CreateAssistantInvite::handle(array{branch_id:int,valid_days:int}, User): string` membuat kode 8 karakter dari **`ABCDEFGHJKLMNPQRSTUVWXYZ23456789`** dengan `random_int` per karakter, lalu satu transaksi menyimpan hanya SHA-256, expires_at, max_uses config (=1), used_count=0, status Pending, dan audit. Kode polos hanya variabel memori dan **respons JSON HTTP 201 `{code:string,toast:{type:'success',message:'Undangan asisten berhasil dibuat.'}}`**, header **`Cache-Control: no-store`**. Tidak redirect atau flash/session. Tidak mengirim kode di props atau history Inertia.
- **Cara frontend membuat kode:** lakukan `fetch` asal yang sama ke URL store dengan `method:'POST'`, `credentials:'same-origin'`, `cache:'no-store'`, header `Accept:'application/json'`, `Content-Type:'application/json'`, **`X-XSRF-TOKEN`** berisi nilai cookie **`XSRF-TOKEN` yang di-decode dengan `decodeURIComponent`**, body JSON `{branch_id,valid_days}`. Jangan menambah header `X-Inertia` atau meta csrf-token. Laravel mengenkripsi cookie token dan middleware web memvalidasi header; test endpoint mengaktifkan pemeriksaan CSRF (bypass test bawaan dimatikan hanya dalam test) dan membuktikan 419 tanpa token serta 201 dengan header cookie valid. Bila cookie tidak tersedia, jangan mengirim POST; muat ulang halaman untuk memperoleh token. Tangani 422 sebagai error form field, 419 sebagai sesi/token perlu dimuat ulang; respons lain mengikuti pola galat halaman bersama. Kode respons hanya disimpan pada state lokal dialog sampai ditutup/halaman ditinggal; tanpa local/session storage, URL, log, flash atau remember. Setelah sukses, tampilkan toast JSON, buka kode sekali + tombol salin, dan `router.reload({only:['invites']})` untuk memperbarui tabel. Bagian tampilan MT-T2.4-02 mengerjakan fetch/dialog, bukan controller.
- `AcceptAssistantInviteRequest`: input `code` string dinormalisasi **trim + strtoupper** sebelum validasi/hash; harus tepat delapan karakter alfabet tersebut. Semua galat format memakai pesan netral key **code**. `AcceptAssistantInvite::handle(string, User): DoctorAssistantAssignment`: transaksi lock invite, verifikasi Pending, `expires_at > now()`, used_count < max_uses; lock baris doctor_branches agar dua kode untuk scope sama juga serial; verifikasi dokter/cabang/praktik aktif, lalu lock assignment scope. Buat PendingConfiguration atau gunakan lagi baris Revoked, FK invite baru dan configured_at/revoked_at null; created_at lama tetap. Assignment Active/PendingConfiguration ditolak tanpa memakai kode: `Anda sudah bergabung dengan praktik ini.`. Sukses invite Accepted + used_count naik, assignment belum beroperasi (onboarding T2.5). Kode salah/terpakai/kedaluwarsa/dicabut/praktik nonaktif memakai **`Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter.`**, tidak mengubah data/audit. Controller **redirect back** dengan `page.flash.toast={type:'success',message:'Undangan berhasil diterima. Silakan selesaikan konfigurasi praktik.'}`; halaman onboarding nanti memakai form Inertia biasa.
- `RevokeAssistantInvite::handle(DoctorAssistantInvite, User): DoctorAssistantInvite`: transaksi + lock invite yang sama dengan accept; hanya Pending belum expired/belum terpakai → Revoked, audit access; status lain → key **invite**, `Undangan ini tidak dapat dicabut.`. Redirect index dengan `page.flash.toast={type:'success',message:'Undangan asisten berhasil dicabut.'}`. Tidak mencabut assignment/delegasi (T2.7).
- Semua teks `lang/id/assistants.php`. `bootstrap/app.php` menambah **`$exceptions->dontFlash(['code'])`**: global untuk semua field bernama code (termasuk OTP/2FA bila kelak ada), sehingga ValidationException format maupun bisnis tidak menyalin kode ke `_old_input`/session/database. Inertia::flash dipakai hanya toast accept/revoke, tanpa kode. Model invite/assignment hanya ditambah PHPDoc tipe enum/tanggal, cast/schema/perilaku tidak berubah.
- Audit **access**, description `create_assistant_invite`, `accept_assistant_invite`, `revoke_assistant_invite`, di transaksi data yang sama, `causedBy` aktor dan `performedOn` invite. Properties `{giver_user_id,receiver_user_id:null|asisten,scope:{doctor_id,branch_id,invite_id,assignment_id:null|id},before:{status:null|statusLama},after:{status:statusBaru}}`. Giver = dokter pembuat/pemilik. Pada accept, before/after juga memuat assignment_status (null bila baru), configured_at, revoked_at; tanggal ISO/null. Tidak memuat kode/hash/nama/HP. Kegagalan audit rollback undangan/pemakaian/assignment.
- **Kewajiban MT-T2.4-02:** membuat React halaman/dialog/menu dan Browser test sesuai design/06 §4; **tidak mengubah controller**. Hapus `withoutVite()` dan argumen `false` pada `component('staff/assistants/index', false)` dalam `AssistantInviteTest.php` setelah halaman/aset tersedia; pertahankan assertion kontrak/izin/audit/CSRF. Belum ada halaman atau route GET onboarding.
- **Hasil bagian tampilan MT-T2.4-02 [D-84, 8 Nov 2026]:** halaman `resources/js/pages/staff/assistants/index.tsx` + `components/assistants/invite-dialog.tsx`, helper `formatDateTimeWithZone` (`lib/format-date.ts`), grup menu "Dokter" → "Asisten" di `app-sidebar.tsx`; `withoutVite()` dan argumen `false` dihapus dari `AssistantInviteTest`. Fetch store, penanganan 422/419/cookie hilang, dan kode sekali mengikuti kontrak di atas; controller/route/Resource tidak diubah. Teks UI: D-84. Tombol cabut undangan belum ada (design/06 tidak menyebutnya).
- Rencana eksekusi satu worker: dataset TC-36 DELETE lebih dulu → Feature TC-12 + Concurrency + skrip testing merah → Actions/Requests/Policy/Resources/controller/routes → hijau → seluruh F2 → dokumen bukti → commit di branch T2.4 dari staging, merge `--no-ff` dan kembali staging. Konkurensi nyata memakai Process::pool + guard database testing, bukan DB manual; dua asisten satu kode dan satu asisten dua kode harus masing-masing tepat satu berhasil.

Rujukan resmi yang diperiksa: [Laravel 13 CSRF dan X-XSRF-TOKEN](https://laravel.com/docs/13.x/csrf#x-xsrf-token), [Inertia v3 CSRF](https://inertiajs.com/docs/v3/security/csrf-protection), [Laravel FormRequest](https://laravel.com/docs/13.x/validation#preparing-input-for-validation), [transaksi dan lockForUpdate](https://laravel.com/docs/13.x/queries#pessimistic-locking), [PHP random_int](https://www.php.net/manual/en/function.random-int.php). Implementasi Inertia Laravel terpasang `ResponseFactory::flash` menyimpan session; karena itu store memakai JSON langsung.

**Kontrak toleransi keterlambatan [D-85, MT-T2.6-01 backend]:**

- PATCH `/staff/doctors/{doctor}/late-tolerance` (`staff.doctors.late-tolerance.update`) pada grup `auth` di `routes/staff.php`, dengan binding `Doctor` dan gerbang password/consent web → `Staff/DoctorSettingController::update`. Tidak ada GET, halaman, tab, atau onboarding baru. MT-T2.6-02 akan memakai endpoint ini dari tab toleransi halaman `staff/schedules/index` setelah M3/T3.1; props/form halaman tersebut tetap pekerjaan tiket berikutnya.
- `UpdateDoctorLateToleranceRequest::authorize()` memanggil `DoctorPolicy::updateLateTolerance`. Wajib `schedules.manage` (tanpa permission 403, termasuk Superadmin); pemilik dokter aktif boleh tanpa asisten maupun cabang. Asisten ber-role assistant boleh bila sedikitnya satu pasangan praktik dokter dapat dioperasikan lewat `canOperatePractice(Doctor, Branch)` (D-82: assignment Active, praktik/cabang aktif, query tanpa cache); PendingConfiguration/Revoked ditolak. Dokter nonaktif ditolak untuk pemilik/asisten. Superadmin berizin boleh semua dokter sebagai pemulihan operasional; admin dengan permission saja tidak punya scope. Luar scope 404, ID hilang 404; status akun tetap ditangani autentikasi.
- Payload whitelist `{late_after_minutes: number|string}` wajib integer ≥ 1, maksimal 65535 sesuai kapasitas `unsignedSmallInteger` (batas penyimpanan, bukan batas bisnis tambahan). Null/kosong/tidak diisi ditolak; field lain diabaikan. Form/Inertia redirect back dengan `errors.late_after_minutes`; JSON 422. Pesan Indonesia dari `lang/id/validation.php`, atribut `late_after_minutes` = "toleransi keterlambatan".
- `UpdateDoctorLateTolerance::handle(Doctor $doctor, int $lateAfterMinutes, User $actor): Doctor`: `DB::transaction`, baca ulang dokter dengan `lockForUpdate`, ambil nilai lama terbaru lalu simpan satu nilai per dokter. Audit dan perubahan atomik; gagal audit membatalkan perubahan. Nilai sama sukses tanpa write/timestamp baru atau audit. Audit log `doctor-settings`, description `update_late_tolerance`, `causedBy($actor)`, `performedOn($doctor)`, properties persis `{doctor_id,before:{late_after_minutes},after:{late_after_minutes}}`; waktu memakai `created_at` audit. Tanpa nama/HP atau field sisipan.
- Sukses redirect back dan `Inertia::flash('toast', ...)` mengirim `page.flash.toast = {type:'success', message:'Toleransi keterlambatan berhasil diperbarui.'}` (termasuk nilai sama); teks dari `lang/id/doctor-settings.php` key `updated`.
- Rencana eksekusi: (1) tulis `DoctorLateToleranceTest.php` dari TC-14/D-85 dan dataset PATCH baru di `IdorTest.php`; (2) jalankan `php artisan test tests/Feature/Schedules/DoctorLateToleranceTest.php tests/Feature/Access/IdorTest.php` sampai merah karena route/Action belum ada; (3) implementasi route, FormRequest, method DoctorPolicy, Action, controller dan terjemahan sesuai kontrak; (4) jalankan perintah test yang sama sampai hijau; (5) jalankan semua F2, catat bukti di testing §4; (6) commit hanya atas nama user, merge `--no-ff` ke staging dan kembali ke staging. Tidak menyentuh service WhatsApp atau menjalankan perintah database manual.

Rujukan resmi: [Laravel 13 otorisasi dan denyAsNotFound](https://laravel.com/docs/13.x/authorization#customizing-the-http-response-status), [validasi integer/min/max](https://laravel.com/docs/13.x/validation), [transaksi dan lockForUpdate](https://laravel.com/docs/13.x/queries#pessimistic-locking), [Spatie activitylog v5 manual logging](https://spatie.be/docs/laravel-activitylog/v5/basic-usage/logging-activity).

**Kontrak pencabutan assignment [D-86, MT-T2.7-01 bagian A]:**

- DELETE `/staff/assistant-assignments/{assignment}` (`staff.assistant-assignments.destroy`) di `routes/staff.php`, binding `DoctorAssistantAssignment`, controller baru `Staff/AssistantAssignmentController::destroy`. Tetap grup auth dan middleware web (CSRF, gerbang password sementara, persetujuan). `RevokeAssignmentRequest::authorize()` memanggil `DoctorAssistantAssignmentPolicy::revoke`; tidak menerima field body apa pun.
- Hanya dokter pemilik: role `doctor`, permission `assistants.manage`, profil dokter yang sesuai `assignment.doctor_id`. Tanpa hak kelola/profil 403; assignment dokter lain 404; ID hilang 404. Superadmin/admin/asisten tidak punya bypass meskipun diberi permission. Pencabutan tetap boleh saat dokter/cabang/praktik nonaktif atau pasangan praktik tidak ada.
- `RevokeAssignment::handle(DoctorAssistantAssignment $assignment, User $actor): DoctorAssistantAssignment`: satu `DB::transaction`, baca ulang assignment memakai `lockForUpdate`; Active atau PendingConfiguration menjadi Revoked, `revoked_at = now()` UTC. `configured_at`, FK undangan dan `created_at` dipertahankan; akun/role/permission/undangan tidak diubah atau dihapus. Model pemanggil tidak dimutasi; hasil berupa model terbaru. Assignment sudah Revoked → `ValidationException` key **assignment**, teks **`Penugasan asisten ini sudah dicabut.`**, tanpa perubahan tanggal/audit tambahan; JSON 422, form/Inertia kembali dengan `errors.assignment`.
- **Cascade delegasi D-86:** dokumen sebelumnya tidak menyebut efek ke delegasi; berdasarkan PRD ACCESS-06, seluruh `medical_edit_delegations` berstatus Active pada `(doctor_id, assistant_user_id, branch_id)` assignment ikut Revoked (termasuk yang sudah kedaluwarsa), `revoked_at` sama persis. Baca/kunci delegasi urut ID di transaksi yang sama. Delegasi Revoked dan scope lain tetap. Tidak hard delete; undangan ulang D-83 tetap memakai assignment yang sama, tanpa menghidupkan delegasi lama.
- Audit **access**, description **revoke_assignment**, `causedBy($actor)`, `performedOn($assignment)`, properties persis `{giver_user_id:doctor.user_id,receiver_user_id:assistant_user_id,scope:{doctor_id,branch_id,assignment_id},before:{status,configured_at,revoked_at},after:{status,configured_at,revoked_at}}`. Setiap delegasi yang berubah mendapat audit **access**, description **revoke_medical_edit_delegation**, aktor sama, `performedOn($delegation)`, properties persis `{giver_user_id,receiver_user_id,scope:{doctor_id,branch_id,assignment_id,delegation_id},before:{status,revoked_at},after:{status,revoked_at}}`. Tanggal ISO-8601 UTC/null; waktu aksi dari created_at audit. Tanpa nama/HP/kode/isi medis. Kegagalan audit assignment atau salah satu delegasi membatalkan seluruh perubahan/audit.
- Sukses redirect **`staff.assistants.index`** + `Inertia::flash('toast', ...)`: **`page.flash.toast={type:'success',message:'Penugasan asisten berhasil dicabut.'}`**. `lang/id/assistants.php`: `assignment_revoked` dan `assignment_already_revoked` untuk dua teks di atas.
- **Kontrak bagian B:** props `assistants[]` dan `StaffAssistantResource` tetap kontrak D-83. `id` adalah ID assignment untuk DELETE; `name` untuk dialog konfirmasi menyebut nama; tombol **Cabut** hanya untuk `status = active/pending_configuration`, tidak untuk revoked. Tidak menambah flag boleh dicabut. Bagian B membuat tombol/dialog di halaman yang ada dan Browser test teks/keyboard/390–768–1440; backend bagian A tidak mengubah `resources/js/**` atau `tests/Browser/**`.
- Rencana/bukti: dataset DELETE `IdorTest.php` ditulis lebih dulu bersama `RevokeAssignmentTest.php`; jalankan keduanya merah sebelum implementasi. Test membuktikan PATCH toleransi D-85 sukses sebelum cabut dan 404 pada request berikutnya, `canOperatePractice` serta Gate pada objek user/dokter sama tanpa refresh/reset cache; scope lain tetap boleh. Jalankan ulang sampai hijau, seluruh F2, catat di testing §4/§5 dan security §4/§7, commit atas nama user lalu merge `--no-ff` ke staging. Tanpa perintah DB manual.
- **Hasil bagian B [D-87, MT-T2.7-01]:** `staff/assistants/index` memakai kontrak di atas tanpa perubahan backend: kolom "Aksi" + tombol **Cabut** (`revoke-assignment-{id}`, id = ID assignment) hanya untuk `status` `active`/`pending_configuration`; dialog `components/assistants/revoke-dialog.tsx` memanggil `router.delete(destroy.url(id))` tanpa body (Wayfinder `@/routes/staff/assistant-assignments`); sukses = toast `page.flash.toast` + badge "Dicabut" dari props baru; 422 `errors.assignment` ditampilkan sebagai alert di dalam dialog. Tidak ada flag boleh-dicabut baru. Browser test: `tests/Browser/AssistantInviteFlowTest.php`.

Rujukan resmi: [Laravel 13 Policy discovery/denyAsNotFound](https://laravel.com/docs/13.x/authorization), [transaksi dan lockForUpdate](https://laravel.com/docs/13.x/queries#pessimistic-locking), [Spatie activitylog v5](https://spatie.be/docs/laravel-activitylog/v5/basic-usage/logging-activity).

`App\Support\TemporaryPassword`: satu-satunya tempat nilai password sementara `12345678` (konstanta `VALUE`) untuk semua akun yang dibuat petugas/Superadmin; dibuat di T1.7 [D-36, `07-security.md` §2.1].

`App\Support\ClinicClock`: satu-satunya tempat konversi waktu UTC ↔ zona cabang dan perhitungan "sesi berjalan/selesai", agar logika waktu tidak tersebar (DRY).

Method static [D-50]: `toBranchTimezone(CarbonImmutable $utc, string $timezone): CarbonImmutable` (zona eksplisit dari `branches.timezone`, tanpa default), `toUtc(CarbonImmutable $local): CarbonImmutable`, `isSessionRunning(CarbonImmutable $startsAt, CarbonImmutable $endsAt): bool`, dan `isSessionFinished(CarbonImmutable $endsAt): bool`; perbandingan memakai waktu saat ini (`now()`) dalam UTC, dengan batas berjalan/selesai sesuai glossary §5.3.

Registrasi [D-58]: `RegisterPatientAccount::handle(array $attributes, ?string $ipAddress): User` menerima data tervalidasi dari adaptor Fortify dan membuat akun, role, pasien `self` melalui `CreatePatient`, serta persetujuan dalam satu transaksi; `AcceptConsent::handle(User $user, ConsentText $consentText, ?string $ipAddress): Consent` menyimpan bukti penerimaan pertama per akun/versi.

**Kontrak login Fortify [D-60, diperbarui D-73/MT-T1.10-01]:**

- `POST /login` (`login.store`) menerima `phone`, `password`, dan `remember` opsional. `phone` dinormalisasi melalui pipeline resmi `Fortify::authenticateThrough` sebelum autentikasi; limiter bernama `login` juga memakai nomor ternormalisasi + IP.
- Sukses: Fortify membuat sesi dengan ID baru, memperbarui `users.last_login_at` (UTC), lalu mengalihkan ke `/dashboard` sesuai config kit. Setelah redirect, gerbang wajib ganti password MT-T1.7-01 berlaku (kontrak berikut).
- Kredensial salah: `ValidationException` pada key **`credentials`** [D-73], pesan **`Nomor HP atau password salah.`**; tampilan menggunakan alert danger. Nomor berformat tidak valid memakai pesan D-49 pada key `phone`.
- Percobaan keenam dalam 60 detik: respons limiter kustom melempar `ValidationException` pada key **`throttle`**, pesan **`Terlalu banyak percobaan masuk. Coba lagi dalam :seconds detik.`**; tampilan menggunakan alert warning. `:seconds` diganti sisa detik dari `Retry-After` yang dihitung middleware Laravel (mis. 43 setelah 17 detik berlalu), bukan waktu tunggu tetap atau field terpisah. Key `phone` dan `credentials` tidak dipakai untuk keadaan terkunci.
- Request form/Inertia mendapat redirect kembali beserta error sesi; halaman membaca `errors.credentials` / `errors.phone` / `errors.password` / `errors.throttle` (string). Request JSON mendapat HTTP **422** dengan key yang sama (array pesan). Galat `credentials` pada alert danger di atas field; `phone`/`password` di bawah field terkait, `throttle` pada alert warning. Pembatasan ini tidak mengembalikan halaman HTTP 429 bawaan yang tidak dapat dibaca form Inertia.
- Audit login password memakai `log_name = auth`, description `login`, properties persis `{ user_id: ID|null, result: success|failed, method: phone_password }`; sukses memiliki causer user dan gagal anonim. Listener hanya berlaku pada `login.store`; registrasi tidak dianggap sebagai login password.

Rujukan resmi: [Fortify authentication pipeline](https://laravel.com/docs/13.x/fortify#customizing-the-authentication-pipeline), [respons rate limiter Laravel](https://laravel.com/docs/13.x/routing#rate-limiting), [respons validasi Laravel](https://laravel.com/docs/13.x/validation#validation-error-response-format).

**Kontrak ganti password sementara [D-62, MT-T1.7-01 bagian A]:**

- `GET /password/change-temporary` (`temporary-password.edit`) memerlukan `auth` dan merender Inertia **`auth/change-temporary-password`** melalui `TemporaryPasswordController::edit()`. Prop halaman **`passwordRules: string`** mengikuti `Password::defaults()->toPasswordRulesString()` kit, berupa string atribut HTML **`passwordrules`** (`minlength: 8;` pada testing/local; kebijakan production kit tetap). Props bersama Inertia tetap tersedia; tidak ada prop password sementara/hash/password akun. Format ini mengikuti [dokumentasi API Laravel](https://api.laravel.com/docs/13.x/Illuminate/Validation/Rules/Password.html#method_toPasswordRulesString) dan [source resmi Laravel 13](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Validation/Rules/Password.php).
- Akun dengan `must_change_password = false`: GET halaman ini dialihkan ke **`dashboard`**; POST ditolak **403** oleh `ChangeTemporaryPasswordRequest::authorize()` tanpa perubahan hash/sesi/audit. Action juga menolak akun tanpa flag melalui `AuthorizationException`, sehingga endpoint sementara tidak dapat melewati kewajiban password saat ini di `settings/security`.
- `POST /password/change-temporary` (`temporary-password.update`, controller `update()`) menerima **`password`** dan **`password_confirmation`**, tanpa `current_password`. Validasi memakai `PasswordValidationRules` kit: wajib string, minimal delapan karakter, konfirmasi sama. Error aturan kit memakai **`errors.password`** (bahasa Indonesia dari `lang/id/validation.php`). Password baru sama dengan `TemporaryPassword::VALUE` ditolak oleh Action pada key yang sama dengan pesan **`Buat password baru yang berbeda dari password sementara.`**; nilai rahasia tidak dicetak pada pesan/error/flash/audit.
- Limiter bernama **`temporary-password`** menghitung setiap POST yang mencapai limiter, termasuk validasi gagal; batas **5 request/menit per user** dari `clinic.temporary_password_changes_per_minute`, tidak terpisah menurut IP/sesi. Request keenam menghasilkan key **`throttle`** dengan pesan **`Terlalu banyak percobaan mengganti password. Coba lagi dalam :seconds detik.`** (`Retry-After` dari middleware; 43 detik setelah 17 detik berlalu). GET halaman tidak memakai batas POST.
- Form/Inertia menerima redirect kembali + error sesi string `errors.password` / `errors.throttle`; JSON menerima HTTP **422** dengan array pesan pada key tersebut. Password dan konfirmasinya tidak di-flash sebagai old input. Bagian B menampilkan error password di dekat field dan error throttle sebagai alert warning.
- Sukses: hash password diperbarui melalui cast `hashed`, `must_change_password = false`, seluruh sesi lain milik akun yang mengganti password di tabel `sessions` dihapus (sesi aktif serta sesi akun lain/tamu dipertahankan), audit disimpan, lalu redirect **`dashboard`** (bukan intended URL dari request). Flash **`page.flash.toast = { type: 'success', message: 'Password Anda berhasil diubah.' }`** melalui `Inertia::flash`; sesi aktif tetap login. Gerbang persetujuan diterapkan pada microtask MT-T1.7-02 setelah gerbang password.
- Action **`ChangeTemporaryPassword::handle(User $user, string $password, string $currentSessionId): void`** menerima password tervalidasi dan mengerjakan perubahan akun, invalidasi sesi, serta audit dalam satu transaksi. **`InvalidateOtherSessions::handle(User $user, string $currentSessionId): void`** memakai koneksi/tabel session dari config dan dapat dipakai ulang untuk alur reset/ganti password berikutnya, tanpa membaca request/session global.
- Audit perubahan: `log_name = auth`, description **`change_password`**, causer akun tersebut, properties persis **`{ user_id: ID, result: success, method: temporary_password }`**, tanpa password/HP/token. Login pertama tetap memakai satu audit **`login`** D-60; tidak menambah peristiwa login kedua.
- Gerbang **`EnsurePasswordIsChanged`** dipasang pada grup **`web`** di `bootstrap/app.php` dengan prioritas sesudah middleware **`auth`**. Hanya akun terautentikasi dengan flag aktif yang dialihkan ke `temporary-password.edit`; tamu tetap mengikuti login/registrasi kit. Pengecualian nama **persis**: `temporary-password.edit`, `temporary-password.update`, `consent.edit`, `consent.store`, `logout` (tanpa wildcard). Dua nama consent dipakai oleh route persetujuan D-64 (MT-T1.7-02); middleware persetujuan dipasang sesudah gerbang ini sehingga urutan tetap `auth` → `EnsurePasswordIsChanged` → `EnsureConsentIsCurrent`.
- **Batas verifikasi bagian A (disetujui orchestrator):** file halaman dan Browser test dibuat bagian B. Hanya test kontrak halaman bagian A memakai `$this->withoutVite()` + GET biasa dan `component('auth/change-temporary-password', false)` agar tetap memeriksa komponen/props/rahasia tanpa mensyaratkan file/aset yang belum dibuat; config global `ensure_pages_exist` tidak diubah. **Bagian B wajib menghapus `withoutVite()` dan argumen `false`** setelah membuat file halaman, membangun aset, dan menguji halaman di browser. `X-Inertia` tidak dipakai: helper `assertInertia` pada paket terpasang 3.7.0 membaca `viewData('page')`, sehingga respons JSON ditolak sebagai `Not a valid Inertia response`.

Rujukan resmi: [grup dan urutan middleware Laravel](https://laravel.com/docs/13.x/middleware#sorting-middleware), [named limiter dan respons kustom](https://laravel.com/docs/13.x/routing#rate-limiting), [FormRequest](https://laravel.com/docs/13.x/validation#form-request-validation), [session database](https://laravel.com/docs/13.x/session).

**Kontrak persetujuan data dan persetujuan ulang [D-64, MT-T1.7-02 bagian A]:**

- `GET /consent` (**`consent.edit`**, `ConsentController::edit()`) dan `POST /consent` (**`consent.store`**, `store()`) memerlukan `auth`. `EnsureConsentIsCurrent` dipasang pada grup **`web`** di `bootstrap/app.php`, dengan prioritas sesudah `EnsurePasswordIsChanged`: urutan **`auth` → `EnsurePasswordIsChanged` → `EnsureConsentIsCurrent`**. Akun tanpa bukti penerimaan teks **`privacy_notice` aktif** dialihkan ke `consent.edit` sebelum handler route lain berjalan, termasuk settings/Fortify dan route web baru. Tamu tetap mengikuti auth/login/registrasi kit.
- Pengecualian gerbang memakai nama **persis**, tanpa wildcard: `consent.edit`, `consent.store`, `temporary-password.edit`, `temporary-password.update`, `logout`. Halaman ganti password dan logout dapat dipakai tanpa persetujuan dan tanpa teks aktif. Untuk menjaga urutan saat URL persetujuan dibuka langsung: akun dengan `must_change_password = true` mendapat **GET redirect `temporary-password.edit`**, **POST 403** dari `AcceptConsentRequest::authorize()`, tanpa catatan persetujuan. Setelah mengganti password, redirect dashboard melewati gerbang persetujuan sebelum akses aplikasi dibuka.
- GET merender Inertia **`auth/accept-consent`**, props **`consentText: { id: number, title: string, body: string, version: number, published_at: string | null }`** dan **`hasPreviousConsent: boolean`**. `published_at` dikirim ISO-8601 UTC (contoh `2026-11-07T09:00:00.000000Z`); seed draf D-53 memiliki null, sehingga **baris tanggal berlaku tidak ditampilkan** oleh bagian B. `hasPreviousConsent` memeriksa riwayat penerimaan milik akun tersebut, bukan nomor versi dan bukan bukti akun lain; nilainya false untuk akun pertama login yang belum pernah setuju meskipun versi aktif > 1. Props bersama Inertia tetap tersedia; hash, remember token, penerbit, dan bukti akun lain tidak dikirim dalam props halaman.
- Bagian B mengikuti `design/06` §1: judul/isi/versi dari server; wadah teks bergulir `max-w-prose` 16px; label centang **"Saya telah membaca dan menyetujui"**; tombol utama **"Setuju dan lanjutkan"**. Bila `hasPreviousConsent = true` dan tanggal tersedia, info versi baru **"Teks persetujuan diperbarui pada …"** menggunakan `published_at`. Teks halaman, info versi baru tanpa tanggal, dan helper tanggal diputuskan di D-65 (tanpa mengarang tanggal pengganti). Kerangka auth D-47 tanpa menu aplikasi (design/03 §8).
- POST melalui **`AcceptConsentRequest`**: **`consent_accepted`** harus memenuhi aturan Laravel `accepted`; **`consent_text_id`** wajib integer dan sama dengan ID teks aktif ketika request divalidasi. Field ID dikirim dari prop GET agar versi yang belum dibaca tidak disetujui otomatis. Input akun, waktu, dan IP dari klien diabaikan; identitas diambil dari sesi dan IP dari request.
- Error centang memakai **`errors.consent_accepted`**: **`Persetujuan penyimpanan dan pemrosesan data wajib disetujui.`**; ID kosong: **`errors.consent_text_id`** = **`Teks persetujuan wajib diisi.`**; ID bukan integer: **`Teks persetujuan harus berupa bilangan bulat.`**. ID basi/tidak ada/bukan aktif: **`Teks persetujuan telah diperbarui. Muat ulang halaman dan baca versi terbaru.`** pada key yang sama (terjemahan `auth.consent_text_updated`); tidak ada bukti penerimaan yang dibuat. Form/Inertia mendapat redirect kembali + error sesi string; JSON mendapat **422** + array pesan, sesuai mekanisme Laravel.
- Sukses memanggil **`AcceptConsent::handle(User, ConsentText, ?string $ipAddress)`** D-58: satu bukti per akun/teks, `accepted_at = now()` UTC, IP IPv4/IPv6 dari request. Pengiriman ulang idempoten dan mempertahankan waktu/IP awal. Lalu redirect **`dashboard`** (bukan intended URL) + **`page.flash.toast = { type: 'success', message: 'Persetujuan Anda berhasil disimpan.' }`** melalui `Inertia::flash` (`auth.consent_accepted`). GET oleh akun yang sudah menerima versi aktif langsung ke dashboard. Tanpa teks aktif: gerbang route lain dan GET/POST persetujuan **404**, tanpa catatan persetujuan; tidak membuka akses aplikasi.
- Fixture lama yang menguji halaman setelah gerbang memakai state eksplisit **`User::factory()->withCurrentConsent()`** (membuat/memakai teks `privacy_notice` aktif serta bukti melalui `Consent::factory()`). Factory default, `temporaryAccount()`, dan `patientWithSelfProfile()` tetap **tanpa persetujuan** kecuali state ini dipanggil secara eksplisit [D-58, D-64]. Assertion test lama tidak diubah; test alur dua gerbang menggunakan akun yang memang belum setuju.
- **Batas bagian A/B:** file `resources/js/pages/auth/accept-consent.tsx` dan Browser test persetujuan dibuat bagian B. Hanya test kontrak halaman dalam `ConsentTextVersionTest` sementara memakai **`withoutVite()`** dan **`component('auth/accept-consent', false)`** sesuai D-62/D-64; config global `ensure_pages_exist` tetap. **Bagian B wajib menghapus `withoutVite()` dan argumen `false`**, membangun aset, serta menguji browser (termasuk 390/768/1440px, fokus keyboard, kontrak props, validasi dan versi basi). Fixture pada Browser test lama sudah disesuaikan di bagian A atas izin D-64; tidak ada halaman React atau Browser test baru yang dibuat bagian A.

Rujukan resmi: [urutan middleware Laravel](https://laravel.com/docs/13.x/middleware#sorting-middleware), [FormRequest dan validasi](https://laravel.com/docs/13.x/validation#form-request-validation).

**Kontrak profil dan password pengaturan [D-66, MT-T1.8-01 bagian A]:**

- Semua endpoint berikut tetap melewati `auth` dan dua gerbang D-62/D-64. `GET /settings/profile` (`profile.edit`) merender **`settings/profile`**. Nama dan nomor HP berasal dari props bersama **`auth.user.name: string`**, **`auth.user.phone: string`**; email tidak ada, `password`/`remember_token` tersembunyi. Tidak ada prop profil tambahan. Bagian B menampilkan nama yang dapat diedit dan nomor HP hanya-baca; aksi ubah HP baru dikerjakan MT-T1.8-02.
- **`PATCH /settings/profile` (`profile.update`)** menerima hanya **`name`** melalui `ProfileUpdateRequest` + `ProfileValidationRules`: wajib, string, maksimal **150** karakter sesuai schema §3.1. Field lain diabaikan. Sukses redirect `profile.edit` + **`page.flash.toast = { type: 'success', message: 'Profil Anda berhasil diperbarui.' }`** (`auth.profile_updated`). Hanya nama akun dan timestamp pembaruannya berubah; data pasien (termasuk profil self), bukti persetujuan, HP/password/status akun dan akun lain tetap.
- Error profil pada **`errors.name`**: kosong → **`Nama lengkap wajib diisi.`**, bukan string → **`Nama lengkap harus berupa teks.`**, >150 → **`Nama lengkap tidak boleh lebih dari 150 karakter.`** (validasi bahasa Indonesia yang sudah tersedia). Form/Inertia mendapat redirect kembali + string error; JSON mendapat **422** + array pesan.
- **`GET /settings/security` (`security.edit`)** merender **`settings/security`**, tambahan prop **`passwordRules: string`** dari `Password::defaults()->toPasswordRulesString()` (testing/local **`minlength: 8;`**). Middleware kit **`RequirePassword` tetap**, sehingga tanpa konfirmasi password yang masih berlaku redirect `password.confirm`. Bagian B tetap harus mendukung alur confirm password kit sebelum halaman ini.
- **`PUT /settings/password` (`user-password.update`)** melalui `PasswordUpdateRequest` menerima **`current_password`**, **`password`**, **`password_confirmation`**. Password saat ini wajib string dan harus benar; password baru wajib string, mengikuti `PasswordValidationRules` kit (`Password::default()`, minimum 8 pada testing/local), dan `confirmed`. Kebijakan production dari provider tetap. Field selain password yang tervalidasi tidak digunakan untuk pembaruan akun. Larangan nilai password sementara diperiksa di Action menggunakan konstanta tunggal.
- Error **`errors.current_password`** untuk password saat ini kosong/salah (salah: **`Password salah.`**); **`errors.password`** untuk password baru kosong/pendek, konfirmasi kosong/berbeda (**`Konfirmasi password tidak sama.`**), atau nilai password sementara (**`Buat password baru yang berbeda dari password sementara.`**, terjemahan `auth.temporary_password_rejected`). Form/Inertia redirect kembali + string error; JSON **422** + array pesan. Penolakan tidak mengubah hash, sesi, atau audit.
- Controller memanggil **`ChangePassword::handle(User $user, string $password, string $currentSessionId): void`** dengan akun sesi, password tervalidasi dan ID sesi aktif. Dalam satu transaksi: hash lewat cast `hashed`, `InvalidateOtherSessions` D-62 menghapus seluruh sesi lain milik akun itu sambil mempertahankan sesi aktif/akun lain/tamu, audit `auth` description **`change_password`**, causer akun tersebut dan properties persis **`{ user_id: ID, result: success, method: settings_password }`** tanpa kredensial. Nama/HP/status akun tidak diubah; sesi aktif tetap login. Gagal invalidasi membatalkan hash dan audit.
- Sukses password redirect kembali (form mengirim dari `security.edit`) + **`page.flash.toast = { type: 'success', message: 'Password Anda berhasil diubah.' }`** (`auth.password_changed`). Limiter **`settings-password`** [D-73, MT-T1.10-01] menggantikan `throttle:6,1`; tetap **6 request/menit per user** dari `clinic.settings_password_changes_per_minute`, lintas IP/sesi dan terpisah dari `temporary-password`. Semua PUT yang mencapai limiter terhitung, termasuk input invalid. Request ketujuh mengembalikan **`errors.throttle`** dengan pesan **`Terlalu banyak percobaan mengganti password. Coba lagi dalam :seconds detik.`** (`auth.password_change_throttle`), sisa detik dari `Retry-After` middleware (43 setelah 17 detik), pulih tepat detik ke-60. Form/Inertia redirect kembali + string error; JSON **422** + array pesan; tanpa halaman 429 bawaan dan tanpa perubahan hash/sesi/audit saat terkunci. UI MT-T1.10-02 menampilkan alert warning. Temuan tertunda D-66 diselesaikan oleh D-73.
- **Batas bagian A/B:** halaman React dan Browser test baru dikerjakan bagian B; bagian A tidak menyentuh `resources/js` atau `tests/Browser`. Test kontrak halaman settings berjalan memakai berkas/aset kit yang sudah tersedia: **tidak memerlukan `withoutVite()` maupun `component(..., false)`**, jadi tidak ada pelonggaran yang harus dibalik bagian B. Bagian B menguji UI sesuai design/06 §6, termasuk nomor HP hanya-baca, tiga field password, validasi, flash, keyboard, dan lebar 390/768/1440px.

Rujukan resmi: [validasi Laravel](https://laravel.com/docs/13.x/validation), [transaksi database](https://laravel.com/docs/13.x/database#database-transactions).

**Kontrak ubah nomor HP [D-68, MT-T1.8-02 bagian A]:**

- **`GET /settings/phone` (`phone.edit`)** dan **`PATCH /settings/phone` (`phone.update`)** menggunakan `PhoneController::edit()`/`update()` dalam grup `auth`, melewati dua gerbang D-62/D-64, dan **keduanya memakai `RequirePassword` kit**. Tanpa konfirmasi atau setelah timeout kit (`auth.password_timeout`), request form/Inertia diarahkan ke **`password.confirm`**; request JSON ditolak **423** bawaan kit. Konfirmasi yang salah tetap menutup akses. Konfirmasi berhasil menyimpan `auth.password_confirmed_at`, lalu kembali ke intended URL; GET form dahulu menjaga intended URL menuju halaman ubah HP. Keberhasilan ubah HP tidak menghapus konfirmasi; masa berlaku tetap kit. Tidak ada limiter baru.
- GET merender **`settings/phone`** tanpa props tambahan; nomor awal memakai shared **`auth.user.phone: string`**. Email/kredensial tidak dikirim. Tombol **“Ubah nomor HP”** pada profil menuju `phone.edit` agar alur konfirmasi kit dijalankan sebelum form dibuka. Pembuatan halaman serta penyesuaian teks/aksesibilitas `auth/confirm-password` dikerjakan bagian B.
- PATCH menerima hanya **`phone`** melalui **`PhoneUpdateRequest`**: wajib string, dinormalisasi **`PhoneNumber::normalize` D-49 sebelum unique `users.phone`**, mengabaikan ID akun sesi sendiri. Nomor akun lain termasuk akun nonaktif ditolak, walaupun format input berbeda. ID user/pasien dan field tambahan dari klien diabaikan; akun diambil dari sesi.
- Error pada **`errors.phone`**: kosong → **`Nomor HP wajib diisi.`**; bukan string → **`Nomor HP harus berupa teks.`**; format salah → **`Nomor HP tidak valid. Contoh: 0812 3456 7890.`**; sudah dipakai akun lain → **`Nomor HP sudah dipakai.`**. Form/Inertia mendapat redirect kembali + string error sesi; JSON **422** + array pesan. Pesan required/string/unique berasal dari `lang/id/validation.php` yang sudah ada. Penolakan tidak mengubah nomor akun/pasien atau membuat audit.
- Controller memanggil **`ChangePhone::handle(User $user, string $phone): void`** dengan nomor tervalidasi ternormalisasi. Dalam **satu transaksi**, perbarui **`users.phone`**, **`patients.phone` hanya untuk `account_user_id` akun itu dan `relationship_to_account = self`**, lalu catat audit **`auth`**, description **`change_phone`**, causer akun tersebut, properties persis **`{ user_id: ID, result: success, method: settings_phone }`**. Nomor lama/baru dan password tidak dicatat. Gagal audit membatalkan kedua perubahan. Anggota keluarga selain `self`, pasien akun lain/offline, nama/identitas pasien, kolom akun selain HP/timestamp, dan persetujuan tetap. Akun tanpa profil `self` tetap dapat mengubah HP tanpa membuat pasien baru. Mengirim nomor sendiri yang sama diterima sebagai update biasa + audit.
- Sukses redirect **`profile.edit`** + **`page.flash.toast = { type: 'success', message: 'Nomor HP Anda berhasil diubah.' }`** melalui `Inertia::flash` (`auth.phone_changed`). Sesi tetap login; login berikutnya menggunakan nomor baru dan nomor lama tidak lagi diterima untuk akun tersebut.
- **Batas bagian A/B:** bagian A tidak mengubah `resources/js` atau Browser test. Satu test kontrak halaman di **`tests/Feature/Settings/PhoneUpdateTest.php`** sementara menggunakan **`withoutVite()` + `component('settings/phone', false)`** karena halaman/aset belum dibuat. **Bagian B wajib melepas keduanya**, membangun aset, dan menguji browser (konfirmasi kit, input/galat/flash, serta 390/768/1440px dan keyboard). Config global Inertia tetap. Nama/teks UI halaman yang belum ditentukan desain tetap perlu keputusan sebelum bagian B menulisnya.

Rujukan resmi: [konfirmasi password Laravel](https://laravel.com/docs/13.x/authentication#password-confirmation), [persiapan input validasi](https://laravel.com/docs/13.x/validation#preparing-input-for-validation), [unique dan ignore akun sendiri](https://laravel.com/docs/13.x/validation#rule-unique), [transaksi database](https://laravel.com/docs/13.x/database#database-transactions).

**Kontrak anggota keluarga [D-70, MT-T1.9-01; untuk MT-T1.9-02]:**

| Metode dan URL | Nama route | Controller | Hasil |
|---|---|---|---|
| `GET /family-members` | `patient.family-members.index` | `FamilyMemberController::index` | Inertia `patient/family-members/index` |
| `POST /family-members` | `patient.family-members.store` | `FamilyMemberController::store` | Tambah pasien melalui `AddFamilyMember::handle(User, array): Patient` → `CreatePatient` (No. RM otomatis/transaksi D-56/D-57) |
| `PATCH /family-members/{patient}` | `patient.family-members.update` | `FamilyMemberController::update` | Lengkapi identitas melalui `UpdatePatientIdentity::handle(Patient, array, User): Patient` |

- **Akses:** semua route dalam grup `auth`, melewati gerbang global password sementara D-62 lalu persetujuan D-64. `PatientPolicy::viewAny/create/update` mensyaratkan **role `patient` dan permission `appointments.book-own`**, tanpa bypass Superadmin. Kegagalan role/permission **403**. `update` memakai `User::ownsPatient(Patient): bool` (`account_user_id === user.id`); pasien akun lain/offline **404**, juga ID tidak ditemukan. FormRequest mempertahankan status Policy melalui `Gate::inspect`. Action memeriksa Policy juga; update membaca ulang pasien di dalam transaksi dengan `lockForUpdate` sebelum pemeriksaan kepemilikan agar model lama tidak mempertahankan akses setelah perpindahan akun. Tidak ada endpoint edit terpisah: form **“Lengkapi identitas” di sheet** memakai PATCH ini (`design/06` §3).
- **Props halaman:** ketiganya array langsung (**tanpa pembungkus `data`**), dihasilkan Resource dan `resolve($request)`:
  - `familyMembers: PatientResource[]`: semua pasien `account_user_id = user.id`, **termasuk `self`**, urut `id` naik, tanpa pagination. Whitelist persis **`id: number`, `name: string`, `medical_record_number: string`, `relationship_to_account: 'self'|'child'|'spouse'|'parent'|'other'|null`, `relationship_label: string|null`, `nik: string|null`, `birth_date: string|null`, `gender: 'male'|'female'|null`, `gender_label: string|null`, `address: string|null`**. `birth_date` berupa tanggal kalender **`YYYY-MM-DD`**, tanpa konversi zona waktu (bukan timestamp). Label dari enum; nilai kosong null. Tidak mengirim HP, ID akun, pembuat, timestamp, relasi akun, atau data klinis.
  - `familyRelationships: { value, label }[]`: `child`/Anak, `spouse`/Pasangan, `parent`/Orang tua, `other`/Lainnya dalam urutan tersebut (**tanpa `self`**), melalui `EnumOptionResource`.
  - `genders: { value, label }[]`: `male`/Laki-laki, `female`/Perempuan melalui `EnumOptionResource`.
- **POST**, `StoreFamilyMemberRequest`: `name` wajib string maksimal 150; `relationship_to_account` opsional nullable enum **selain `self`**, kosong/absen default `other`; `nik` opsional nullable string tepat **16 digit** (nol di depan dipertahankan, tidak unique), `birth_date` opsional nullable **tanggal valid format `Y-m-d`**, `gender` opsional nullable enum `Gender`, `address` opsional nullable string. Hanya nama cukup menurut PRD §5.1A. Tidak ada batas tanggal masa depan atau batas alamat tambahan. `phone` selalu null, `created_by_user_id` dan `account_user_id` dari aktor sesi. Field sisipan ID/akun/No. RM/HP/pembuat tidak digunakan.
- **PATCH**, `UpdatePatientIdentityRequest`: hanya **`nik`, `birth_date`, `gender`, `address`**, rule sama POST dengan `sometimes`; field absen tetap, null/string kosong mengosongkan field itu. Tidak mengubah nama pasien, relasi, HP, akun, pembuat, No. RM maupun akun login. `self` juga boleh dilengkapi. Field lain diabaikan; Action tetap melakukan whitelist.
- **Error field:** Form/Inertia redirect kembali dengan `errors.<field>` string; JSON **422** + array pesan Indonesia dari `lang/id/validation.php`. Contoh: `name` kosong → **“Nama lengkap wajib diisi.”**, terlalu panjang → **“Nama lengkap tidak boleh lebih dari 150 karakter.”**; hubungan `self`/tidak dikenal → **“Hubungan keluarga yang dipilih tidak valid.”**; NIK kurang/lebih/non-digit → **“NIK harus terdiri dari 16 digit.”**, NIK non-string → **“NIK harus berupa teks.”**; tanggal salah → **“Tanggal lahir harus sesuai format Y-m-d.”**; gender salah → **“Jenis kelamin yang dipilih tidak valid.”**; alamat non-string → **“Alamat harus berupa teks.”**. Input ditolak sebelum data ditulis. Tidak ada toast untuk validasi.
- **Sukses:** kedua operasi redirect **`patient.family-members.index`**, `Inertia::flash` mengirim **`page.flash.toast = { type: 'success', message }`**: POST **“Anggota keluarga {name} berhasil ditambahkan.”** (`patients.family_member_added`), PATCH **“Identitas {name} berhasil diperbarui.”** (`patients.identity_updated`) [D-73]. Parameter terjemahan `:name` berasal dari pasien yang dikembalikan Action, termasuk nama tersimpan terbaru pada PATCH, bukan input nama yang disisipkan. **Tanpa audit** untuk perubahan oleh pemilik akun; audit perubahan oleh petugas tetap pekerjaan T4.10 (PRD AUTH-18).
- **Batas backend/UI:** MT-T1.9-01 tidak menyentuh `resources/js` dan `tests/Browser`. **`tests/Feature/Patients/FamilyMemberTest.php`** memakai `withoutVite()` pada `beforeEach` dan `component('patient/family-members/index', false)`; **`tests/Feature/Access/IdorTest.php`** memakai keduanya hanya pada test perpindahan akun. Ini sementara seperti D-62/D-64 karena file halaman belum ada. **MT-T1.9-02 wajib menghapus semua `withoutVite()` dan argumen `false` tersebut**, membangun aset, membuat halaman/sheet, memasang `PatientLayout`/bottom nav sesuai microtask, serta Browser test. **Selesai di MT-T1.9-02 [D-71]:** kedua file test tidak lagi memakai `withoutVite()`/argumen `false`; halaman `resources/js/pages/patient/family-members/index.tsx` + `components/family-members/family-member-sheets.tsx`; Browser test `tests/Browser/FamilyMemberFlowTest.php`. Assertion data/akses tetap; config Inertia global tidak diubah. Seluruh teks UI yang belum ditentukan desain harus diputuskan sebelum implementasi UI.

Rujukan resmi: [Policy Laravel dan status 404](https://laravel.com/framework/docs/13.x/authorization#customizing-the-http-response-status), [validasi](https://laravel.com/framework/docs/13.x/validation), [API Resource](https://laravel.com/framework/docs/13.x/eloquent-resources).

**Kontrak shared props dan perbaikan pasca-M1 [D-73, DL-57, MT-T1.10-01 → MT-T1.10-02]:**

- `HandleInertiaRequests` membagikan **`auth.user`** melalui `UserResource` (tanpa pembungkus `data`). Tamu tetap **null**; akun login memakai whitelist field lama `id`, `name`, `phone`, `must_change_password`, `account_status`, `last_login_at`, `created_at`, `updated_at`, ditambah **`roles: string[]`** (nama role glossary §3) dan **`permissions: string[]`** (izin efektif, gabungan langsung + role tanpa duplikasi). Tanggal ISO-8601 UTC atau null. Tidak mengirim password, remember token, email, objek/pivot role/permission, atau atribut tambahan model. Relasi role/izin dimuat sebelum serialisasi agar tidak memicu lazy loading.
- Shared **`clinicTimezone: string`** selalu berasal dari **`config('clinic.timezone')`**, termasuk pada halaman tamu. Ini zona klinik untuk tanggal umum/keluarga/persetujuan; zona cabang eksplisit (`branch_timezone`) tetap dipakai untuk waktu sesi sesuai kontraknya. MT-T1.10-02 memperbarui tipe shared props dan meneruskan prop `clinicTimezone` ke `formatLongDate`; `formatShortDate` untuk tanggal kalender `Y-m-d` sengaja tanpa zona agar hari tidak bergeser; literal zona waktu di frontend dihapus (temuan D-65).
- Menu **Keluarga** dalam grup sidebar desktop **Pasien** mensyaratkan `auth.user.roles` memuat **`patient`** dan `auth.user.permissions` memuat **`appointments.book-own`**, sama seperti `PatientPolicy`. Hanya tujuan yang halamannya sudah tersedia ditampilkan. Props untuk visibilitas menu; server tetap memeriksa Policy pada setiap endpoint.
- Adaptor **`App\Actions\Fortify\AttemptToAuthenticate`** memperluas action resmi Fortify dan dibind melalui container di `FortifyServiceProvider::register()`. Hanya key kredensial gagal diubah menjadi `credentials`; normalisasi D-49, audit gagal, guard, remember, sesi dan limiter login D-60 tetap. Field nomor invalid tetap `phone` dan password wajib tetap `password`. Bagian A hanya memindahkan pembacaan alert danger login ke `errors.credentials` sesuai izin D-73; penataan galat field/fokus/ARIA tetap bagian B.
- **Hasil verifikasi backend (MT-T1.10-01, 8 Nov 2026):** test terarah 119/119 (732 assertion); F2 akhir Pest 947/947 (3.811 assertion), PHPStan 0 error, Pint/frontend/TypeScript dan Vitest 55/55. Bukti merah dan penyelarasan assertion yang disetujui D-73 tercatat di `08-testing.md` §4. Backend juga menyelesaikan toast bernama pasien dan limiter password pengaturan sesuai kontrak di atas. Bagian B menangani sidebar, tombol password, judul tab, galat field/alert warning, helper tanggal, dan latar outline (DL-57); seluruh detail harus diuji merah → hijau serta UI 390/768/1440px.
- **Hasil verifikasi UI (MT-T1.10-02, 8 Nov 2026):** `app-sidebar.tsx` menampilkan grup "Pasien" (hanya Keluarga) dari `auth.user.roles` + `auth.user.permissions`; `password-input.tsx` tanpa `tabindex="-1"` dengan cincin `--ring` 2px berjarak 2px; `app.tsx` memberi judul `{h1} · Poli Gigi Klinik Dr. Edrizal Anis` (design/07 §5); `login.tsx` menampilkan `errors.phone` di bawah field (`aria-describedby="phone-error"`, fokus ke field); `settings/security.tsx` menampilkan `errors.throttle` sebagai alert warning; `formatLongDate(iso, timeZone)` mewajibkan zona dari shared prop `clinicTimezone` (dipakai `accept-consent.tsx`); `formatShortDate` untuk tanggal kalender `Y-m-d` tetap dibaca sebagai tanggal UTC tanpa zona klinik agar hari tidak bergeser; tombol outline berlatar `--card`. Tipe `User` memuat `roles`/`permissions`; shared props memuat `clinicTimezone`. Bukti: `08-testing.md` §4.

Rujukan resmi: [resource Laravel](https://laravel.com/docs/13.x/eloquent-resources), [pipeline Fortify](https://laravel.com/docs/13.x/fortify#customizing-the-authentication-pipeline), [named limiter dan respons kustom](https://laravel.com/docs/13.x/routing#rate-limiting), [izin efektif dan nama role Spatie](https://spatie.be/docs/laravel-permission/v7/basic-usage/basic-usage).

**Kontrak sesi manual dan perubahan sesi [D-100, MT-T3.3-01]:**

- `routes/staff.php`, grup auth/gerbang password sementara/consent/onboarding yang sudah ada. `Staff/SessionController::index/store/update`: GET/POST **`/staff/sessions`** (`staff.sessions.index/store`), PATCH **`/staff/sessions/{session}`** (`staff.sessions.update`, model binding `AppointmentSession`); tanpa DELETE atau halaman create/edit/show terpisah. `AppointmentSessionPolicy::viewAny/create/update` wajib permission **`schedules.manage`**, tanpa permission 403; ID hilang/scope luar 404. Dokter pemilik aktif atau asisten assignment Active melalui `canOperatePractice`, pasangan/cabang aktif, pemulihan Superadmin berizin termasuk praktik nonaktif/tanpa pasangan; admin berizin tanpa scope kosong/tulis 404 (D-90). Gerbang global D-92 tetap berlaku, termasuk Pending GET redirect onboarding dan tulis 403.
- `StoreManualSessionRequest`: POST wajib **doctor_id, branch_id** integer, **date** Y-m-d, **start_time/end_time** HH:mm lokal cabang, **capacity** integer **1..65535**; **state** opsional default `open`, nilai enum SessionState. `UpdateSessionRequest`: PATCH parsial hanya date/start_time/end_time/capacity/state; field absen dipertahankan, null/kosong untuk field terkirim ditolak. Pasangan dokter/cabang, practice_schedule_id, pointer, queue_version, ID/timestamps dan input lain tidak dapat diubah lewat payload. Waktu akhir harus setelah awal pada hari lokal yang sama; PATCH satu field waktu digabung dengan tanggal/jam tersimpan di zona cabang. Konversi lewat ClinicClock, simpan UTC. Sesi manual bersumber **practice_schedule_id=null**, pointer null, version 0; sumber sesi otomatis tetap saat diedit.
- Awal sesi baru dan awal hasil perubahan jam/tanggal wajib **setelah sekarang**. Jam/tanggal sesi yang sudah dimulai tidak dapat diubah, termasuk tepat starts_at; sesi berjalan boleh kuota dan state Open/Closed; seluruh edit sesi selesai (now >= ends_at) ditolak. Pada sesi mendatang kosong semua transisi Open/Closed/Cancelled boleh; tidak menyimpan state running/finished. Buka kembali memeriksa bentrok, termasuk Closed → Open dan Cancelled → Open/Closed. Request dengan nilai yang sama tidak menulis timestamp/audit/version (sesi selesai tetap read-only).
- **Keputusan USER 9 November 2026, SCHED-10:** dokter sama, di cabang mana pun, overlap penuh/sebagian **ditolak 422**. Predikat interval setengah terbuka: awal calon < akhir sesi lain **dan** akhir calon > awal sesi lain; berakhir tepat saat sesi lain mulai sah. Closed dihitung; sesi Cancelled (termasuk calon Cancelled) tidak dihitung bentrok. Unique `(doctor_id,starts_at)` tetap berlaku **juga pada Cancelled**. Abaikan diri sendiri saat update; cek pada create/perubahan jam/tanggal/membuka kembali. Perubahan kuota saja tidak terhambat overlap lama dari generator; generator D-98 tetap hanya menambah tanpa perubahan di microtask ini.
- **SCHED-09/12 [D-103, MT-T3.4-01]:** kapasitas baru di bawah jumlah appointments pemakai kuota ditolak 422 dengan jumlah saat ini, tanpa penghapusan otomatis (schema §5.3). Count dan daftar terdampak memakai scope **consumingCapacity**, yaitu semua status kecuali Rejected/Cancelled, termasuk PendingApproval/Completed/NoShow. Guard sementara D-100 atas perubahan jam/tanggal atau pembatalan sesi berpendaftar **diganti**: perubahan nyata `starts_at`/`ends_at` (termasuk tanggal) atau **setiap** perubahan `state` diperbolehkan sesuai batas waktu/bentrok D-100, mencatat daftar terdampak dan menghasilkan `SessionChanged` setelah commit (§9). Seluruh transisi state, termasuk Closed → Open dan Cancelled → Open/Closed, mengikuti alur ini. Kuota saja dan no-op tidak memicu dampak/notifikasi. Booking tetap pada sesi/status semula; reschedule massal tidak dibuat karena OQ-07 terbuka. TC-16 menguji kapasitas/count/sisa; booking HTTP diteruskan di M4.
- `SessionIndexRequest`: filter GET **date** tunggal Y-m-d (default hari ini menurut `config('clinic.timezone')` melalui ClinicClock), **doctor_id/branch_id** opsional integer/null. Invalid format 422 (Inertia/form redirect errors), ID tidak ada/di luar scope **404**, termasuk pasangan filter yang tidak dapat dioperasikan; Superadmin berizin boleh ID yang ada tanpa pasangan praktik. Daftar hanya tanggal **lokal masing-masing cabang**, batas awal hari inklusif/awal hari berikutnya eksklusif, seluruh state, urut **starts_at lalu id naik**, **tanpa pagination**. Scope pasangan memakai correlated exists DoctorBranch::operableBy, tidak menggabungkan ID dokter dan cabang secara terpisah. Count agregat SQL/eager load cabang; hanya whitelist pendaftar terdampak D-103 di bawah yang ditambahkan, tanpa rekam medis.
- GET merender **`staff/sessions/index`** dengan Resource whitelist: **sessions: {id:number,doctor_id:number,branch_id:number,starts_at:string,ends_at:string,branch_timezone:string,capacity:number,filled_capacity:number,remaining_capacity:number,state:string,state_label:string,affected_appointments:{id:number,reference_number:string,patient_id:number,patient_name:string,status:string,status_label:string}[]}[]** via SessionResource, waktu ISO-8601 UTC; tanggal/jam lokal diformat UI menggunakan branch_timezone. **doctors: {id:number,display_name:string,branches:{id:number,name:string,timezone:string}[]}[]** via SessionDoctorResource + ScheduleBranchResource, semua pilihan praktik dalam scope urut ID dokter/cabang, tanpa properti toleransi/audit. **filters: {date:string,doctor_id:number|null,branch_id:number|null}**, **sessionSettings: {default_session_capacity:number}** dari SystemSetting tanpa fallback, **sessionStates: {value:string,label:string}[]** melalui EnumOptionResource (Open/Closed/Cancelled). Daftar sesi dan daftar terdampak kosong `[]`; tidak mengirim model mentah, sumber jadwal, pointer/versi, timestamps audit, nomor HP, pemilik akun atau data klinis. Identitas pasien terbatas pada `patient_id` dan `patient_name` di whitelist terdampak D-103.
- `CreateManualSession::handle(array $attributes, User $actor): AppointmentSession` dan `UpdateSession::handle(AppointmentSession $session, array $attributes, User $actor): AppointmentSession` memakai implementasi bersama **SaveSession::handle(?AppointmentSession, array, User)**. Identitas dokter immutable dibaca sebelum transaksi, lalu **lock dokter → reload/lock sesi** sebelum consistent read lain agar snapshot MySQL tidak terbentuk sebelum menunggu lock; scope dicek ulang pada model terbaru. Validasi waktu/bentrok/kuota, penulisan dan audit satu transaksi; kegagalan audit rollback, unique database menjadi 422 Indonesia. Perubahan nyata jam/kuota/state menaikkan **queue_version tepat +1** termasuk perubahan beberapa field bersamaan; buat tetap 0, pointer dipertahankan.
- Audit `schedules`, description **create_manual_session/update_session**, causer aktor/subject sesi. Properties **{doctor_id,branch_id,before,after}**, ditambah **affected_appointment_ids:list<int>** hanya saat perubahan jam/state memiliki pendaftar terdampak [D-103]; before null saat buat, selain itu snapshot sebelumnya; snapshot **{doctor_id,branch_id,practice_schedule_id,starts_at,ends_at,capacity,state}**, waktu ISO UTC, tanpa pointer/versi/isi booking; daftar tambahan hanya ID booking. Tidak ada audit no-op.
- Sukses redirect **staff.sessions.index**, flash **page.flash.toast** melalui Inertia::flash: `lang/id/sessions.php` **created** “Sesi manual berhasil ditambahkan.”, **updated** “Sesi berhasil diperbarui.”. Galat key **start_time**: overlap “Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.”, duplicate “Dokter sudah memiliki sesi pada jam mulai ini. Silakan pilih jam lain.”, not_future “Sesi harus dimulai di masa depan.”, started “Jam sesi yang sudah dimulai tidak dapat diubah.”; **end_time** “Jam selesai harus setelah jam mulai.”; **capacity** “Kuota tidak boleh kurang dari :count pendaftar yang memakai kuota.”; **state** finished “Sesi yang sudah selesai tidak dapat diubah.”, pembatalan sesi berjalan memakai not_future. Pesan guard sementara `bookings_affected` dihapus setelah penggantian alur D-103. Semua dari sessions.php; atribut validasi bahasa Indonesia di validation.php.
- **Kewajiban MT-T3.3-02 — selesai [D-102] (9 Nov 2026):** halaman `resources/js/pages/staff/sessions/index.tsx` + `components/sessions/*` dibuat; `withoutVite()` dan argumen `false` pada `component('staff/sessions/index', false)` sudah dilepas dari `UpdateSessionTest`, `ensure_pages_exist` global tetap. Tampilan: filter Tanggal/Dokter/Cabang langsung diterapkan lewat GET query, tabel tanggal/jam/dokter/cabang/terisi/status, sheet "Buat sesi manual"/"Ubah sesi" dengan galat di bawah field; karena redirect sukses tanpa query, UI kembali ke filter aktif lewat `router.get` (D-102 butir 9). Badge "terdampak" milik MT-T3.4-02. Bukti Browser/Vitest/390/768/1440 di testing §4.

**Kontrak daftar terdampak untuk MT-T3.4-02 [D-103]:**

- Penanda persisten memakai properti tambahan `affected_appointment_ids` pada audit `schedules/update_session`, dengan subject sesi serta aktor yang sama; ditulis atomik bersama sesi dan kenaikan versi. Tidak menambah kolom/tabel penanda bisnis. ID berasal dari pendaftar `consumingCapacity` pada saat perubahan dan diurutkan naik. Pasien tanpa akun tetap masuk daftar.
- GET sesi mengambil audit **hanya bagi sesi dalam scope dan filter yang sedang ditampilkan**, menggabungkan ID per **subject sesi** tanpa duplikasi, lalu mencocokkan booking yang **masih pada sesi subject tersebut** dan masih `consumingCapacity`. Booking yang berpindah sesi tidak ikut sebagai dampak di tujuan hanya karena ID-nya terdapat pada audit sesi asal. Booking baru sesudah perubahan belum dianggap terdampak sampai ada perubahan jam/state berikutnya. Count tetap SQL; audit/booking/pasien dimuat berkelompok, tanpa N+1.
- `sessions[].affected_appointments` selalu array, urut `id` naik. Whitelist **persis** `{id, reference_number, patient_id, patient_name, status, status_label}` melalui `AffectedAppointmentResource`; label dari `AppointmentStatus::label()`. Seluruh properti sesi lama dipertahankan. Daftar tidak bergantung flash, sehingga bertahan setelah reload, pergantian filter dan GET kedua D-102; GET tidak membuat notifikasi baru.
- MT-T3.4-02 menurunkan badge warning dari `affected_appointments.length > 0` dan memakai daftar ini pada baris/detail yang dibuka; komposisi tampilan final dikerjakan tiket UI tersebut. Tidak ada endpoint baru atau perubahan bentuk redirect/toast.
- **Kewajiban MT-T3.4-02 — selesai [D-104] (9 Nov 2026):** badge `warning` "Terdampak" di sel Status baris yang `affected_appointments` tidak kosong; daftar baca-saja "Pendaftar terdampak" (nama pasien, nomor referensi, badge `status_label`) di sheet "Ubah sesi" di atas field, tanpa tautan/aksi (OQ-07). Hanya membaca props D-103; tidak ada perubahan backend, endpoint, props, redirect atau toast. Bukti Browser/Vitest/390/768/1440 di testing §4.
- Rencana eksekusi yang disetujui: Feature/skema merah → generator `make:notifications-table` tanpa migrate dev → implementasi daftar/notifikasi → hijau → F2 lengkap → review sendiri → commit identitas user → merge `--no-ff` ke staging. Pengujian afterCommit memakai transaksi aplikasi bersarang di atas wrapper `RefreshDatabase` Laravel, tanpa mengganti transaction manager atau melakukan commit fixture ke database development.

Rujukan resmi: [pessimistic locking Laravel 13](https://laravel.com/docs/13.x/queries#pessimistic-locking), [FormRequest](https://laravel.com/docs/13.x/validation#form-request-validation), [Resource](https://laravel.com/docs/13.x/eloquent-resources), [database notifications](https://laravel.com/docs/13.x/notifications#database-notifications), [Connection::afterCommit](https://api.laravel.com/docs/13.x/Illuminate/Database/Connection.html#method_afterCommit).

**Kontrak jadwal rutin dan pengecualian [D-90, MT-T3.1-02]:**

- `routes/staff.php`, grup `auth`/gerbang password sementara dan persetujuan yang sudah ada. Semua endpoint memakai `Staff/PracticeScheduleController`: GET `/staff/schedules` (`staff.schedules.index`) → `index`; POST alamat sama (`staff.schedules.store`) → `store`; PATCH `/staff/schedules/{practiceSchedule}` (`staff.schedules.update`) → `update`; POST `/staff/schedule-exceptions` (`staff.schedule-exceptions.store`) → `storeException`; PATCH `/staff/schedule-exceptions/{scheduleException}` (`staff.schedule-exceptions.update`) → `updateException`. Route model binding pada kedua PATCH; tidak ada DELETE/create/edit/show terpisah.
- `PracticeSchedulePolicy` dan `ScheduleExceptionPolicy`: permission `schedules.manage` wajib; tanpa permission **403**, ID hilang/di luar scope **404**. Dokter aktif pemilik praktik atau asisten role assistant dengan assignment Active pada pasangan dokter/cabang aktif melalui `canOperatePractice` (D-82). Superadmin berizin boleh pemulihan termasuk dokter/cabang/praktik nonaktif atau tanpa pasangan; admin berizin tanpa scope mendapat daftar kosong dan tulis 404. Tidak ada bypass permission Superadmin; status akun tetap autentikasi. **Koreksi teks microtask “di luar scope 403” disetujui D-90**, mengikuti code style A6/security §4 butir 2/D-85.
- GET merender Inertia **`staff/schedules/index`**, props whitelist melalui empat Resource (DL-32), tanpa pagination: **`practiceSchedules: {id,doctor_id,branch_id,day_of_week,start_time,end_time,session_duration_minutes,default_capacity,is_active}[]`** (semua angka number, waktu string **HH:mm lokal cabang**, is_active boolean); **`scheduleExceptions: {id,doctor_id,branch_id,date,reason}[]`** (date **Y-m-d lokal cabang**, reason string/null); kedua daftar urut ID naik, termasuk jadwal nonaktif. **`doctors: {id:number,display_name:string,branches:{id:number,name:string,timezone:string}[],late_after_minutes:number|null,late_tolerance_last_change:{causer_name:string|null,changed_at:string}|null}[]`** [D-95] = dokter/cabang yang boleh dioperasikan, urut ID dokter lalu cabang; **`scheduleSettings: {default_session_capacity:number}`** dari `SystemSetting` key `default_session_capacity` (schema §4.12), tanpa nilai fallback bila setting hilang. Daftar kosong = `[]`. Tidak mengirim model mentah, pembuat jadwal, timestamps jadwal, data akun/medis atau onboarding. Pengecualian D-95: hanya nama akun pengubah toleransi dan waktu audit terakhir, sesuai kontrak berikut. Nama cabang/dokter untuk baris diambil UI dari pilihan berscope ini.
- Scope SQL terpusat `DoctorBranch::scopeOperableBy(Builder $query, User $user): void`: memeriksa permission, dokter/cabang/praktik aktif dan kepemilikan/assignment Active tanpa cache; Superadmin berizin boleh semua pasangan. Daftar jadwal/pengecualian memakai pasangan **dokter dan cabang bersama** melalui correlated exists (bukan gabungan dua daftar ID terpisah); Superadmin boleh semua baris termasuk tanpa pasangan. `PracticeScheduleResource`/`ScheduleExceptionResource` untuk daftar; `ScheduleDoctorResource`/`ScheduleBranchResource` untuk pilihan.
- `SavePracticeScheduleRequest`: POST wajib `doctor_id`, `branch_id` integer dan scope sah, `day_of_week` integer **1–7**, `start_time`/`end_time` format **HH:mm**, end > start, `session_duration_minutes`/`default_capacity` integer **1–65535** (batas penyimpanan unsignedSmallInteger); `is_active` opsional boolean default true. PATCH parsial: hanya field yang dikirim diubah, pasangan dokter/cabang **tetap**, input pasangan/ID/timestamps/pembuat sisipan diabaikan; pasangan jam tervalidasi bersama nilai tersimpan. Bila `end_time <= start_time`, key **`end_time`** memakai pesan persis **“Jam selesai harus setelah jam mulai.”** dari `schedules.end_time_after_start`, sama pada FormRequest dan Action [D-93]; `validation.after` global tetap untuk tanggal. HTTP onboarding D-92 memakai pesan yang sama pada key **`practice_schedules.{index}.end_time`** melalui pesan khusus aturan `after` di FormRequest, sedangkan Action langsung tetap key `end_time`. `is_active=false` = nonaktif, true = aktif kembali, tanpa menghapus riwayat.
- `SaveScheduleExceptionRequest`: POST wajib scope dokter/cabang dan `date` format **Y-m-d**, tanpa syarat masa depan; `reason` opsional nullable string max255, default null; pembuat dari aktor. PATCH parsial hanya tanggal/alasan, dokter/cabang/pembuat tetap. Unique `(doctor_id,branch_id,date)` mengabaikan model sendiri pada PATCH; scope luar tetap 404 termasuk tanggal duplikat, tanpa membocorkan data unique. Konflik unique database juga menjadi validasi date. Form/Inertia redirect errors, JSON 422; pesan Indonesia dari `lang/id/validation.php`, atribut dokter/cabang/hari/jam mulai/jam selesai/durasi sesi/kuota default/tanggal/alasan/status aktif; unique memakai teks yang ada **“Tanggal sudah dipakai.”**.
- `SavePracticeSchedule::handle(?PracticeSchedule $practiceSchedule, array $attributes, User $actor): PracticeSchedule` dan `SaveScheduleException::handle(?ScheduleException $scheduleException, array $attributes, User $actor): ScheduleException`: null berarti buat, selain itu baca ulang dengan `lockForUpdate`; whitelist dan periksa ulang Policy pada baris terbaru di transaksi. Audit `schedules`, description **create_practice_schedule / update_practice_schedule / create_schedule_exception / update_schedule_exception**, causedBy aktor, performedOn baris terkait, properties **`{doctor_id,branch_id,before,after}`**. before null pada buat; snapshot rutin persis field yang dapat dikirim props **tanpa id**, snapshot pengecualian `{doctor_id,branch_id,date,reason,created_by_user_id}`; waktu/tanggal seperti props, tanpa timestamp. Perubahan dan audit satu transaksi, kegagalan audit rollback, nilai sama sukses tanpa perubahan timestamp/audit.
- Sukses redirect **`staff.schedules.index`**, `Inertia::flash('toast', {type:'success',message})` pada `page.flash.toast`. `lang/id/schedules.php`: **created** “Jadwal rutin berhasil ditambahkan.”, **updated** “Jadwal rutin berhasil diperbarui.”, **exception_created** “Pengecualian jadwal berhasil ditambahkan.”, **exception_updated** “Pengecualian jadwal berhasil diperbarui.”
- Tidak menerbitkan, mengubah atau menghapus **sesi apa pun** di sini, termasuk sesi tanpa pendaftar. Generator/daftar terdampak/perubahan sesi milik T3.2/T3.4 (§6). Tidak ada penambahan batas durasi terhadap rentang blok atau pemeriksaan tumpang tindih baru pada jadwal rutin.
- **Kewajiban MT-T3.1-03 — selesai [D-91]:** halaman dan Browser/Vitest UI sudah digabung ke staging **`b4f8546`** (9 Nov 2026); `tests/Browser/ScheduleManagementFlowTest.php` memuat **25 test**. `withoutVite()` dan argumen `false` pada `component('staff/schedules/index', false)` sudah dilepas dari `PracticeScheduleManagementTest.php` serta bagian jadwal `PracticeScopeTest.php`; `ensure_pages_exist` global tetap. Props onboarding dipisahkan pada kontrak D-92; props toleransi ditambahkan D-95 berikut.
- Rencana pelaksanaan: dataset IDOR terlebih dahulu + Feature CRUD/kontrak/otorisasi/rollback, TC-11 bagian jadwal dan TC-50 bagian jadwal → merah → Action/Controller/FormRequest/Policy/Resource/scope/route/terjemahan → hijau → semua F2 → dokumentasi bukti, commit dan merge staging. Rujukan resmi: [validasi Laravel 13](https://laravel.com/docs/13.x/validation), [Policy/404](https://laravel.com/docs/13.x/authorization#customizing-the-http-response-status), [query scope Eloquent](https://laravel.com/docs/13.x/eloquent#local-scopes).

**Kontrak data toleransi di halaman jadwal [D-95, MT-T2.6-02 bagian A]:**

- `ScheduleDoctorResource` memperluas setiap `doctors[]` D-90 dengan **`late_after_minutes: number | null`** dari nilai aktif `doctors.late_after_minutes` (satu nilai per dokter, bukan per cabang/assignment) dan **`late_tolerance_last_change: {causer_name: string | null, changed_at: string} | null`**. Tanpa riwayat yang sesuai → objek null, termasuk bila nilai aktif sudah ada. Nilai toleransi null tetap null; tidak ada fallback angka.
- Riwayat hanya activitylog yang subject-nya dokter terkait (tipe morph Doctor dan ID), `log_name = doctor-settings`, `description = update_late_tolerance`. Pilih `created_at` terbesar, lalu `id` terbesar bila waktu sama. `changed_at` dari `created_at`, ISO-8601 UTC (contoh `2036-11-09T03:00:00.000000Z`). `causer_name` = `User.name` saat dibaca, bukan `Doctor.display_name`; causer null/terhapus/bukan User → nama null dengan waktu tetap ada. Semua aktor sah termasuk Superadmin dan subaction onboarding D-92 ditampilkan; konfirmasi nilai sama tidak menciptakan audit sehingga perubahan terakhir tetap D-85.
- `Doctor::lateToleranceLastChange(): MorphOne<Activity, $this>` memilih satu audit via `ofMany(['created_at'=>'max','id'=>'max'], filter log/description)` di SQL; `PracticeScheduleController::index` eager load `doctor.lateToleranceLastChange.causer`. Scope daftar dokter/cabang D-90 tetap dari `DoctorBranch::operableBy`; tidak mengambil atau mengirim dokter luar scope. Resource hanya membaca relasi yang sudah dimuat, tidak melakukan query per baris. Rujukan resmi: [Eloquent one of many](https://laravel.com/docs/13.x/eloquent-relationships#advanced-has-one-of-many-relationships) dan [polymorphic one of many](https://laravel.com/docs/13.x/eloquent-relationships#one-of-many-polymorphic).
- **Kewajiban MT-T2.6-02 bagian B — selesai [D-96] (9 Nov 2026):** tab "Toleransi keterlambatan" (`?tab=late-tolerance`) di `staff/schedules/index` memakai `doctors[].late_after_minutes` dan `late_tolerance_last_change` apa adanya, form ke PATCH D-85 (galat 422 di field, toast `page.flash.toast`), tanggal pengubah terakhir di zona `clinicTimezone` (D-73); teks dan keputusan di D-96, bukti Browser/Vitest di `08-testing.md` §4. Kewajiban semula: tambahkan tipe dua field baru pada tipe frontend yang dipakai halaman, tampilkan tab **Toleransi keterlambatan**, nilai aktif dan nama/waktu pengubah terakhir dari kontrak ini, serta form ke PATCH D-85. Format tanggal dan teks untuk nama null/tanpa riwayat mengikuti keputusan UI bagian B, bukan fallback backend. Tulis Browser/Vitest lebih dulu dan buktikan merah → hijau, cek UI 390/768/1440, fokus/kontras, serta seluruh F2; bagian A tidak membuat React atau mengubah endpoint/audit D-85.
- Rencana pelaksanaan bagian A (di blok kontrak yang diizinkan): Feature `ScheduleLateTolerancePropsTest` untuk null/nilai aktif, aktor dokter/asisten/Superadmin, aktor null/terhapus/bukan User, urutan/filter audit, konfirmasi sama, onboarding dan scope, serta jumlah query tetap satu ke empat dokter dengan larangan lazy loading → merah → relasi/eager load/Resource → hijau → F2 penuh → dokumentasi 03/08/D-95 → commit dan merge staging. Perluasan whitelist dua field pada test D-90 lama disetujui eksplisit D-95; assertion lain tetap.

**Kontrak onboarding assignment [D-92, MT-T2.5-01 backend]:**

- Aktor = asisten pemilik assignment, role `assistant` + permission `schedules.manage`; dokter/cabang/pasangan praktik harus aktif. Tanpa role/permission 403; assignment orang lain, ID hilang, pasangan nonaktif atau ID jadwal luar pasangan 404. Halaman show hanya PendingConfiguration; penyelesaian Active/Revoked ditolak 422 key `assignment`, teks **“Penugasan asisten ini tidak menunggu konfigurasi.”**. Tidak memberi dokter/Superadmin hak menyelesaikan assignment orang lain.
- `AssignmentOnboardingController::index/show/complete`, grup auth di `routes/staff.php`: GET **`/staff/onboarding`** (`staff.onboarding.index`), GET **`/staff/onboarding/{assignment}`** (`staff.onboarding.show`), POST **`/staff/onboarding/{assignment}/complete`** (`staff.onboarding.complete`), binding assignment. Index memilih Pending ID terkecil → redirect show; tanpa Active/Pending (termasuk hanya Revoked) merender langkah kode; hanya Active → dashboard. Show Pending milik sendiri boleh dipilih langsung walau bukan ID terkecil. Kode dikirim ke endpoint accept D-83 dan kembali; GET index berikutnya memilih assignment baru. Complete sukses → index bila masih ada Pending, selain itu dashboard.
- `CompleteAssignmentOnboardingRequest` whitelist **`late_after_minutes`** wajib integer 1..65535 meski nilai lama ada; **`late_tolerance_confirmed`**, **`schedules_confirmed`** wajib `accepted` (atribut “konfirmasi toleransi keterlambatan” / “konfirmasi jadwal praktik”). **`practice_schedules`** opsional array: setiap baris `{id?:number,day_of_week,start_time,end_time,session_duration_minutes,default_capacity,is_active?}`. ID berarti ubah jadwal pasangan assignment, tanpa ID buat; field jadwal wajib dengan aturan D-90 (hari ISO 1..7, jam HH:mm lokal cabang, selesai > mulai, durasi/kapasitas 1..65535, is_active boolean/default true untuk baru). Dokter/cabang selalu dari assignment, field sisipan diabaikan. Tanpa array berarti konfirmasi jadwal lama. Setelah perubahan harus ada ≥1 jadwal aktif pasangan tersebut; jika tidak, 422 key **`practice_schedules`**, **“Tambahkan atau aktifkan minimal satu jadwal praktik untuk dokter di cabang ini.”**. Semua perubahan/audit rollback pada kegagalan apa pun.
- `CompleteAssignmentOnboarding::handle(DoctorAssistantAssignment, array, User): DoctorAssistantAssignment`, constructor `UpdateDoctorLateTolerance` dan `SavePracticeSchedule`. Transaksi mengunci/membaca ulang praktik, dokter, assignment serta jadwal yang diubah; pemeriksaan scope/status terbaru sebelum subaction. Tidak menyalin logika perubahan toleransi/jadwal. SavePracticeSchedule mendapat argumen opsional keempat `?DoctorAssistantAssignment $onboardingAssignment = null` dan Policy khusus konteks onboarding yang memeriksa pasangan/pemilik/Pending terbaru; caller lama dan Policy endpoint biasa D-85/D-90 tetap mensyaratkan Active. Setelah lengkap isi `configured_at = now()` UTC + status Active, tanpa mengubah undangan/created_at/revoked_at atau sesi.
- GET merender Inertia **`staff/onboarding/show`**. Prop **`onboarding`** melalui `AssignmentOnboardingResource`: `{assignment:null|{id:number,status:AssignmentStatus,status_label:string},doctor:null|{id:number,display_name:string,late_after_minutes:number|null},branch:null|{id:number,name:string,timezone:string},practice_schedules:PracticeScheduleResource[],steps:{invitation:{completed:boolean},late_tolerance:{completed:false},practice_schedules:{completed:false}}}`. Daftar jadwal semua status hanya pasangan terkait, urut ID; field persis D-90 (waktu HH:mm, angka number, is_active boolean). Tanpa assignment: tiga objek null, daftar `[]`, invitation false; dengan assignment invitation true. Konfirmasi toleransi/jadwal **selalu false dari server** karena review baru belum disimpan; UI mengubah state lokal lewat checkbox lalu kirim dua field accepted. **`scheduleSettings:{default_session_capacity:number}`** dari SystemSetting, tanpa fallback. Tidak ada kode undangan/hash/akun/identitas/relasi mentah. UI tiga langkah `<ol>`: kode undangan, toleransi dokter, jadwal praktik; label dan tata letak mengikuti design/06 dan MT-T2.5-02.
- **Gerbang global (keputusan USER, D-92):** `EnsureAssignmentOnboardingIsComplete` terdaftar web di bootstrap sesudah password/consent dan sebelum Inertia. Berlaku akun assistant **tanpa role doctor/superadmin**; ada Pending walau juga Active → wajib onboarding; tanpa Active/Pending → langkah kode. Hanya `staff.onboarding.index/show/complete`, `staff.assistant-invites.accept`, `temporary-password.edit/update`, `consent.edit/store`, `logout` lolos. GET/HEAD di luar daftar redirect show Pending ID terkecil atau index; request tulis lain 403. Akun dengan Active saja bebas gerbang; profil/pengaturan biasa terkunci sampai onboarding selesai. Redirect gerbang meneruskan `Inertia::getFlashed($request)` melalui `Inertia::flash` bila ada, karena middleware Inertia yang biasanya me-reflash belum berjalan; toast penerimaan undangan D-83 tidak hilang setelah GET dashboard dialihkan ke onboarding. Bukan pembuka akses praktik Pending: `canOperatePractice` dan endpoint D-85/D-90 tidak berubah. Browser tanpa sesi tetap gerbang auth.
- Audit **`access/complete_assignment_onboarding`**, causedBy asisten, performedOn assignment, properties persis `{giver_user_id:doctor.user_id,receiver_user_id:assistant_user_id,scope:{doctor_id,branch_id,assignment_id},before:{status,configured_at,revoked_at},after:{status,configured_at,revoked_at}}`, tanggal ISO UTC/null. Audit toleransi/jadwal tetap D-85/D-90 satu transaksi; nilai sama tidak menambah audit subaction. Audit assignment tetap ada. Tidak menyimpan kolom konfirmasi baru. Sukses `page.flash.toast={type:success,message:Onboarding berhasil diselesaikan.}`; key `onboarding_completed/assignment_not_pending/active_schedule_required` di `lang/id/assistants.php`.
- **Kewajiban MT-T2.5-02 — selesai [D-94] (9 Nov 2026):** halaman `resources/js/pages/staff/onboarding/show.tsx` + `components/onboarding/*` (langkah `<ol>`, sheet jadwal lokal, payload `practice_schedules[]` hanya baris baru/diubah) dan kerangka onboarding (sidebar "Onboarding" + "Keluar", "Pengaturan akun" disembunyikan di sidebar dan menu user) sudah dibuat; `tests/Browser/AssignmentOnboardingFlowTest.php` memuat **18 test**. `withoutVite()` dan argumen `false` pada `component('staff/onboarding/show', false)` sudah dilepas dari AssignmentOnboardingTest dan kasus navigasi toast undangan di AssistantInviteTest; controller, middleware dan `ensure_pages_exist` global tidak diubah. Teks/pola UI di D-94.
- Rencana TDD: dataset route IDOR ditulis pertama lalu Feature TC-13/props/gerbang/otorisasi/audit rollback, jalankan merah karena route/Action belum ada → implementasi minimum → hijau → seluruh F2 → catat bukti di testing §4 → commit branch T2.5 lalu merge --no-ff staging. Fixture test fitur lain boleh Active supaya lolos gerbang; koreksi harapan HTTP untuk dua dataset Pending dan navigasi toast D-83 disetujui lanjutan D-92, dengan Gate scope tetap 404 (mapping persis di testing §4). Harapan lainnya tetap. Rujukan resmi: [Laravel Policy additional context](https://laravel.com/docs/13.x/authorization#supplying-additional-context), [urutan middleware](https://laravel.com/docs/13.x/middleware#sorting-middleware), [validasi nested array](https://laravel.com/docs/13.x/validation#validating-nested-array-input).

#### Pola pesan validasi standar [D-113]

Bagian ini **mencatat yang sudah berlaku** (bukan aturan baru; teks yang tampil ke pengguna tidak berubah). Pesan validasi (JSON 422 dan `errors.<field>` Inertia) dirakit dari tiga bahan: kalimat dasar per aturan Laravel di `lang/id/validation.php`, label atribut di bagian `attributes` file yang sama (bahasa Indonesia, `design/07` §4), dan parameter aturan di FormRequest (`:min`, `:max`, `:digits`, `:format`).

- **Kalimat dasar** diambil dari kunci aturan. Aturan bervarian tipe (`min`, `max`, `size`, `between`) memakai varian sesuai tipe nilai: `numeric`, `string`, `array`, `file`.
- **`:Attribute`** (huruf awal kapital) diganti label atribut, jadi pesan selalu diawali huruf besar ("Toleransi keterlambatan wajib diisi."). Kunci `confirmed` memakai `:attribute` setelah kata "Konfirmasi".
- **Atribut khusus FormRequest** lewat `attributes()`: `StoreBranchRequest` dan `UpdateBranchRequest` memetakan field `name` ke `validation.attributes.branch_name` ("nama cabang"), agar tidak menjadi "nama lengkap" (kunci `name`).
- **Pesan khusus satu fitur** (kalimat yang tidak bisa dirakit dari pola) berada di `lang/id/<modul>.php` atau di `messages()`/`attributes()` FormRequest. Contoh yang ada: `UpdateSystemSettingRequest::messages()` → `system-settings.*`; `CompleteAssignmentOnboardingRequest::messages()` → `schedules.end_time_after_start`; `AcceptConsentRequest::messages()` → `auth.consent_text_updated`; `StoreAssistantInviteRequest::messages()` → `assistants.unavailable_branch`; `AcceptAssistantInviteRequest::messages()` → `assistants.invalid_code`; Action memakai `ValidationException::withMessages()` dengan kunci `schedules.*`, `sessions.*`, `assistants.*`, `auth.*`.
- **Pengecualian teks literal di kode** yang sudah diputuskan: `app/Support/PhoneNumber.php` ([D-49], "Nomor HP tidak valid. Contoh: 0812 3456 7890.") dan `app/Enums/AppointmentStatus.php` ([D-48], "Status pendaftaran tidak dapat diubah dari … ke ….").

**Pola aturan** (teks persis dari `lang/id/validation.php`; hanya aturan yang dipakai fitur/test saat ini):

| Aturan | Pola persis | Baris | Contoh hasil |
|---|---|---|---|
| `required` | `:Attribute wajib diisi.` | 144 | Toleransi keterlambatan wajib diisi. |
| `min` (numeric) | `:Attribute minimal :min.` | 112 | Toleransi keterlambatan minimal 1. |
| `min` (string) | `:Attribute minimal :min karakter.` | 113 | Password minimal 8 karakter. |
| `max` (string) | `:Attribute tidak boleh lebih dari :max karakter.` | 104 | Nama lengkap tidak boleh lebih dari 150 karakter. |
| `integer` | `:Attribute harus berupa bilangan bulat.` | 80 | Kuota default harus berupa bilangan bulat. |
| `string` | `:Attribute harus berupa teks.` | 162 | Nama lengkap harus berupa teks. |
| `confirmed` | `Konfirmasi :attribute tidak sama.` | 38 | Konfirmasi password tidak sama. |
| `accepted` | `:Attribute wajib disetujui.` | 15 | Persetujuan penyimpanan dan pemrosesan data wajib disetujui. |
| `in` / `exists` / `enum` | `:Attribute yang dipilih tidak valid.` | 77 / 59 / 58 | Hubungan keluarga yang dipilih tidak valid. |
| `timezone` | `:Attribute harus berupa zona waktu yang valid.` | 163 | Zona waktu harus berupa zona waktu yang valid. |
| `unique` | `:Attribute sudah dipakai.` | 164 | Nomor HP sudah dipakai. |
| `digits` | `:Attribute harus terdiri dari :digits digit.` | 48 | NIK harus terdiri dari 16 digit. |
| `date_format` | `:Attribute harus sesuai format :format.` | 43 | Tanggal lahir harus sesuai format Y-m-d. |

**Atribut** (kunci → label persis dari bagian `attributes` di `lang/id/validation.php`):

| Kunci | Label | Baris |
|---|---|---|
| `late_after_minutes` | toleransi keterlambatan | 212 |
| `valid_days` | masa berlaku | 232 |
| `branch_id` | cabang | 231 |
| `branch_ids`, `branch_ids.*` | cabang | 229, 230 |
| `branch_name` (dipakai `attributes()` cabang untuk field `name`) | nama cabang | 224 |
| `day_of_week` / `practice_schedules.*.day_of_week` | hari | 205 / 198 |
| `password` | password | 215 |
| `display_name` | nama tampil dokter | 227 |
| `timezone` | zona waktu | 225 |
| `default_capacity` / `practice_schedules.*.default_capacity` | kuota default | 209 / 202 |
| `name` | nama lengkap | 213 |
| `phone` | nomor HP | 214 |

**Aturan rujukan:** teks yang dirakit dari satu baris tabel pola + satu label tabel atribut dianggap **tertulis di dokumen ini**, sehingga test boleh memeriksa teks lengkapnya tanpa kutipan tambahan di dokumen lain. Pesan khusus fitur (`lang/id/<modul>.php`) tetap dikutip di kontrak fiturnya. "Kuota default minimal 1." punya **dua sumber dengan kalimat sama**: kunci `system-settings.value.min` (`lang/id/system-settings.php`, pengaturan sistem) dan pola `min` numeric + atribut `default_capacity` (jadwal rutin).

### 2.3 Frontend React

```
resources/js/
├── pages/                 1 file = 1 halaman Inertia, kebab-case
│   ├── auth/              login, register, forgot-password (OTP), verify-otp, reset-code (kode reset manual [D-36]), reset-password,
│   │                      change-temporary-password, accept-consent
│   ├── public/            schedule (jadwal & kuota tanpa login)
│   ├── patient/           dashboard, booking/create, appointments/show, family-members/index,
│   │                      visits/index, visits/show, follow-ups/index
│   │                      (tanpa halaman notifikasi: daftar = panel lonceng [D-19])
│   ├── staff/             dashboard, approvals/index, appointments/show [D-28], walk-in/create, queue/show, schedules/index,
│   │                      sessions/index, patients/index, patients/show, visits/show,
│   │                      change-requests/index, assistants/index, onboarding/show,
│   │                      delegations/index, reports/index
│   ├── admin/             users, branches, doctors, settings, tooth-conditions, consent-texts,
│   │                      audit-log, whatsapp
│   └── settings/          (profile, security dari kit; phone [D-68]; appearance dihapus [D-17])
├── components/
│   ├── ui/                shadcn — dihasilkan generator, jangan diedit manual kecuali perlu
│   ├── appointments/      appointment-status-badge, session-picker, remaining-capacity
│   ├── booking/           date-strip, doctor-chip, session-card, booking-checklist,
│   │                      booking-summary-sheet (design/05)
│   ├── live/              freshness-indicator (design/04 §6)
│   ├── notifications/     notification-bell (lonceng + panel, design/04 §8.3)
│   ├── queue/             queue-table, now-serving-number, late-recommendation
│   ├── odontogram/        odontogram-chart, tooth-button, tooth-condition-dialog
│   └── …                  dikelompokkan per domain, bukan per jenis
├── hooks/                 use-polling.ts (+ bawaan kit)
├── layouts/               (bawaan kit)
├── lib/                   utils.ts (kit), format-date.ts
├── types/                 models.ts (tipe data dari Resource), index.ts (kit)
├── routes/, actions/      DIHASILKAN Wayfinder — jangan diedit
```

## 3. Alur request standar

```mermaid
sequenceDiagram
    participant UI as React page
    participant R as Route (middleware auth, password, consent)
    participant C as Controller
    participant FR as FormRequest
    participant P as Policy
    participant A as Action
    participant DB as MySQL
    UI->>R: POST (Inertia useForm / Wayfinder)
    R->>C: request lolos middleware
    C->>FR: validasi + authorize()
    FR->>P: Gate / can()
    P-->>FR: boleh / 403
    FR-->>C: data tervalidasi
    C->>A: handle(data tervalidasi, actor)
    A->>DB: transaksi + lockForUpdate bila perlu
    A-->>C: model hasil
    C-->>UI: redirect()->back() + flash / Inertia::render(Resource)
```

Aturan:
1. Middleware grup terautentikasi: `auth`, `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent` (urutan ini). Selama `must_change_password = true`, semua route selain ganti password, persetujuan, dan logout diarahkan ke halaman ganti password [PRD AUTH-07].
2. Pelanggaran aturan bisnis yang bisa diperbaiki pengguna (kuota penuh, sudah terdaftar, lewat cutoff) dilempar sebagai `ValidationException::withMessages([...])` → HTTP 422 dan tampil di dekat field via Inertia [DL-35]. 403 untuk tidak berizin, 404 untuk data di luar scope.
3. Semua data ke frontend lewat **API Resource** (whitelist kolom). Model Eloquent tidak pernah dikirim langsung ke `Inertia::render` [DL-32].
4. Hasil aksi ditampilkan lewat flash `toast` (`type`: `success|info|warning|error`, `message`, opsional `description`) → toast `sonner` lewat hook kit `use-flash-toast` yang diperluas ke 4 jenis [KIT, DL-48]. Bentuk flash mengikuti mekanisme kit. Aturan tampilan dan kapan memakai toast: `design/04-components.md` §9.
   Hasil VERIFIKASI (MT-T0.9-04, 7 Nov 2026), dicek di kode terpasang `inertiajs/inertia-laravel` v3.7.0 (`src/ResponseFactory.php` `flash()`, `src/Response.php` `resolveFlashData()`) dan `@inertiajs/react` v3:
   - Controller memanggil `Inertia::flash('toast', ['type' => 'success', 'message' => '…', 'description' => '…'])` lalu redirect (contoh kit: `ProfileController`, `SecurityController`). Data disimpan di session dan ikut **satu** respons Inertia berikutnya.
   - Flash dikirim di kunci **`page.flash`** (sejajar `props`), **bukan** di `page.props`, dan tidak disimpan di riwayat browser. Jadi `HandleInertiaRequests` tidak perlu membagikan flash.
   - Frontend menerima flash lewat event router `flash` (`router.on('flash', e => e.detail.flash)`) di hook `use-flash-toast`; tipe `FlashToast` di `resources/js/types/ui.ts` (`type`, `message`, `description?`).
   - Test Laravel memakai `assertInertia(fn ($page) => $page->hasFlash('toast', [...]))` / `missingFlash(...)` atau `assertInertiaFlash()`. Bukti: `tests/Feature/Ui/FlashToastTest.php`.

## 4. Otorisasi berlapis [PRD §4.2, ACCESS-07]

1. **Role & permission (Spatie)** — `11-glossary.md` §3–4.
2. **Scope praktik** — method di `User`:
   - `canOperatePractice(Doctor $doctor, Branch $branch): bool` → `true` bila user adalah dokter itu dan praktik di cabang itu, **atau** asisten dengan assignment `active` untuk `(doctor, branch)`, **atau** superadmin (operasional saja, bukan medis). Dokter/asisten hanya diterima bila `doctor_branches.is_active = true` dan `branches.is_active = true` melalui query `exists` tanpa cache; Superadmin tetap diterima untuk pemulihan operasional pada praktik/cabang nonaktif, sedangkan status akun ditangani autentikasi, bukan helper [D-82].
   - `ownsPatient(Patient $patient): bool` → `patient.account_user_id === user.id`.
3. **Policy** menggabungkan keduanya. Contoh `AppointmentPolicy::approve`: `can('appointments.manage') && canOperatePractice(session.doctor, session.branch)`.
4. **Medis**: dokter boleh **membaca** riwayat pasien mana pun yang pernah ia tangani **dan** riwayat dari dokter lain untuk pasien itu [PRD Q54]; **mengedit** hanya rekam medis kunjungan miliknya. Asisten membaca medis hanya untuk kunjungan dalam scope praktiknya. Setiap pembacaan riwayat lintas dokter dicatat activitylog [PRD ACCESS-12]. **Visibilitas field untuk pasien** (termasuk `odontogram`, tersembunyi secara default [PRD ODONTO-07]) diatur dokter kunjungan atau asisten dengan delegasi aktif `can_manage_visibility = true` dari dokter itu di cabang itu (semua field kecuali `internal_note`) [D-25]; asisten tanpa izin dapat meminta izin itu lewat permintaan delegasi §5.4a [D-36]; visibilitas lampiran tetap lewat permission `medical-files.manage` [DL-05].
5. Assignment `pending_configuration` hanya boleh mengakses halaman onboarding dokter terkait [PRD ACCESS-05]. Gerbang global D-92 (§2.2) juga mengunci akun assistant tanpa role doctor/superadmin yang mempunyai Pending walau ada Active; pengecualian hanya route onboarding, accept undangan, gerbang password/consent dan logout. Tanpa Active/Pending diarahkan langkah kode; GET/HEAD lain redirect, tulis lain 403.

## 5. Alur utama

### 5.1 Pendaftaran online & persetujuan [PRD §5.3]

```mermaid
sequenceDiagram
    participant P as Pemilik akun
    participant S as Laravel
    participant DB as MySQL
    participant T as Petugas
    P->>S: POST booking (patient_id, session_id)
    S->>DB: BEGIN, lock sesi FOR UPDATE
    S->>DB: cek state/waktu, ≤12 bln, kuota, duplikat pasien
    S->>DB: insert appointment pending_approval + ref BK-… + event
    S->>DB: queue_version+1, COMMIT
    S-->>P: "Menunggu Persetujuan"
    T->>S: POST approve
    S->>DB: BEGIN, lock sesi, status masih pending?
    S->>DB: registered, queue_number = max+1, sort_order, approved_at
    S->>DB: bila reschedule: booking lama → cancelled, COMMIT
    S-->>P: notifikasi in-app "Disetujui, nomor antrean N"
```

Validasi booking (urut, berhenti di pelanggaran pertama):
1. Pasien milik akun (online) / dalam scope (petugas).
2. Sesi `state = open` dan `now < ends_at` [PRD BOOK-12].
3. Tanggal lokal cabang `starts_at` ≤ hari ini lokal + `booking_horizon_months` bulan (inklusif, `addMonthsNoOverflow`) [PRD Q46, D-98, D-105, D-116].
4. Pasien belum punya appointment yang memakai kuota di sesi ini [PRD BOOK-03].
5. Jumlah appointment memakai kuota < `capacity` [PRD BOOK-04].
Petugas (offline): langsung `registered` + nomor antrean dalam transaksi yang sama [PRD Q61]. Kuota penuh → `AppointmentCapacityExceeded` (ValidationException 422) membawa `alternativeSessions`: hanya sesi **sesudah sesi diminta**, urut starts_at/id, dokter/cabang sama, Open, belum selesai, dalam horizon lokal, kuota tersedia, tanpa duplikat pasien; maks `config('clinic.alternative_sessions_max')` = 5, boleh kosong [PRD BOOK-18, DL-42, D-126]. Daftar bukan reservasi kuota. Guard sesi dan penomoran digunakan bersama online/persetujuan; kontrak lengkap §2.2. Pendaftaran petugas **tidak mengirim notifikasi** [D-126].

### 5.2 Pembatalan & reschedule [PRD §5.4]

| Kasus | Aturan |
|---|---|
| Pasien menarik `pending_approval` | Boleh kapan saja sebelum `ends_at` [PRD Q61] |
| Pasien membatalkan `registered` | Boleh bila `now ≤ starts_at − 60 menit` (tepat 60 menit diizinkan) [PRD BR-04] |
| Petugas membatalkan | Kapan saja, wajib `cancellation_reason` [PRD BOOK-10] |
| Reschedule oleh pasien | Hanya dari `registered` [DL-31]; membuat booking baru `pending_approval` dengan `rescheduled_from_appointment_id`; booking lama **tetap** sampai booking baru disetujui; bila ditolak booking lama tidak berubah [PRD Q61]. Batas waktu reschedule mandiri = [TERBUKA OQ-05] → sementara pakai cutoff 60 menit yang sama (key config `clinic.self_cancellation_cutoff_minutes`) dan ditandai di UI sebagai aturan sementara [DL-45] |
| Reschedule oleh petugas | Booking baru langsung `registered`; booking lama `cancelled` dalam transaksi yang sama (kunci kedua sesi urut `id`) |

### 5.3 Antrean

```mermaid
stateDiagram-v2
    [*] --> pending_approval: online
    [*] --> registered: petugas
    pending_approval --> registered: setujui
    pending_approval --> rejected: tolak
    pending_approval --> cancelled: ditarik pasien / sesi selesai (sistem)
    registered --> waiting: check-in
    registered --> late: sistem (lewat toleransi)
    registered --> no_show: petugas (override)
    registered --> cancelled: pasien ≥60 mnt / petugas
    late --> waiting: pasien datang (check-in)
    late --> no_show: petugas konfirmasi rekomendasi
    late --> cancelled: petugas
    waiting --> in_service: panggil
    waiting --> no_show: petugas
    waiting --> cancelled: petugas
    no_show --> waiting: petugas pulihkan
    in_service --> completed: selesai
    rejected --> [*]
    cancelled --> [*]
    completed --> [*]
```

Transisi didefinisikan **satu kali** di `AppointmentStatus::allowedTransitions(): array` dan diperiksa oleh setiap Action sebelum menulis (transisi ilegal → 422) [PRD QUEUE-04].

Aturan antrean:
- **Terlambat** [PRD §7.5]: berlaku untuk status `registered` saat `now ≥ starts_at` dan `now > max(starts_at, approved_at) + doctor.late_after_minutes`. **Batas waktunya** dihitung, tidak disimpan di kolom tersendiri [DL-16]; status `late` tetap ditulis oleh `MarkLateAppointments` (command tiap menit + evaluasi saat baca).
- **Rekomendasi Tidak Hadir**: tampil di UI petugas untuk setiap appointment `late`; status hanya berubah setelah petugas klik konfirmasi [PRD Q44].
- **Panggil** (`StartAppointmentService`): hanya dari `waiting`; membuat `visits` (`started_at`), set `appointment_sessions.current_appointment_id`. Hanya satu `in_service` per sesi; memanggil pasien berikutnya mensyaratkan pasien sebelumnya `completed` [DL-36].
- **Selesai**: `completed`, `visits.finished_at`, `current_appointment_id = null`.
- **Pulihkan** (`RestoreAppointmentToQueue`): `late`/`no_show` → `waiting`, `sort_order` = posisi pilihan petugas (default paling akhir) [PRD QUEUE-08].
- **Reorder**: ubah `sort_order` beberapa appointment `registered/waiting/late` sekaligus + `reason` wajib → event `reordered` per appointment yang berubah [PRD QUEUE-02].
- Setiap perubahan → `appointment_events` + `queue_version + 1`.

### 5.4 Catatan medis & approval [PRD §7.4]

| Aktor | Kondisi | Hasil |
|---|---|---|
| Dokter kunjungan | — | `SaveMedicalRecord` langsung, `version + 1`, activitylog old/new |
| Asisten | Delegasi aktif mencakup **semua** field yang diubah, belum lewat `valid_until` | Langsung tersimpan seperti dokter, activitylog menyebut delegasi |
| Asisten | Tanpa delegasi / sebagian field di luar delegasi | `RequestMedicalRecordChange` → `pending` dengan `base_version` |
| Dokter menyetujui | `medical_records.version == base_version` | Terapkan atomik, `approved` |
| Dokter menyetujui | versi berbeda | Status `conflict`, tidak diterapkan, asisten diminta mengajukan ulang |

Odontogram mengikuti aturan yang sama dengan field `odontogram` [PRD ODONTO-06]. Simpan odontogram = mengganti seluruh entri kunjungan tersebut dalam satu transaksi.

### 5.4a Permintaan delegasi oleh asisten [D-32, DL-54]

1. Asisten (`medical-records.request-change`) mengisi permintaan di `staff/delegations/index`: dokter + cabang dari assignment **aktif**-nya, field yang diminta (`MedicalRecordField`, tanpa `internal_note`; boleh kosong bila hanya meminta izin tampilan `can_manage_visibility` [D-36]), `valid_until` **wajib** dan di masa depan [D-38], `can_manage_visibility`, alasan (wajib) → `RequestMedicalEditDelegation` → baris `medical_edit_delegation_requests` berstatus `pending` + notifikasi `DelegationRequestSubmitted` ke dokter.
2. Dokter itu (`assistants.manage`) memutuskan, **tanpa mengubah isi**:
   - **Setujui** (`ApproveMedicalEditDelegationRequest`): dalam satu transaksi buat `medical_edit_delegations` dengan isi persis permintaan, isi `medical_edit_delegation_id`, status `approved`.
   - **Tolak** (`RejectMedicalEditDelegationRequest`): status `rejected` + `review_note`.
   - Keduanya mengirim `DelegationRequestReviewed` ke asisten dan tercatat activitylog `access`.
   - **Permintaan izin tampilan** [D-36]: asisten tanpa izin visibilitas membuka form yang sama dari tab Visibilitas `staff/visits/show` (tombol "Minta izin ke dokter"); dokter + cabang terisi dari kunjungan itu, centang `can_manage_visibility` sudah tercentang.
3. Hanya permintaan `pending` yang bisa diputuskan, sekali saja (seperti permintaan perubahan medis, §5.4). Assignment aktif diperiksa saat mengajukan **dan** saat menyetujui.

```mermaid
stateDiagram-v2
    [*] --> pending: asisten mengajukan
    pending --> approved: dokter setujui (delegasi terbentuk)
    pending --> rejected: dokter tolak (+ catatan)
    approved --> [*]
    rejected --> [*]
```

### 5.5 Onboarding asisten [PRD §4.3]

1. Dokter membuat invite → kode acak 8 karakter (huruf besar + angka tanpa karakter ambigu) ditampilkan **sekali**; disimpan sebagai SHA-256 [DL-37]. Dokter memilih masa berlaku 1–30 hari (bawaan 7 hari) → `expires_at`; satu kode sekali pakai (`max_uses = 1`) [D-23].
2. Asisten (sudah punya akun ber-role `assistant`, dibuat Superadmin) memasukkan kode (trim + huruf besar, D-83) → assignment `pending_configuration`; undangan menjadi `accepted` dan tidak bisa dipakai lagi [D-23].
   Kontrak endpoint/props/teks/CSRF dan audit: §2.2 [D-83]. Expired efektif dihitung saat dibaca tanpa menulis database; penerimaan mengunci undangan + pasangan dokter/cabang dalam transaksi, memakai ulang baris assignment Revoked dan menolak assignment Active/PendingConfiguration tanpa memakai kode. Kode polos store hanya respons JSON no-store (tanpa session); field code global tidak di-flash.
3. Halaman onboarding: isi/konfirmasi `late_after_minutes` dokter **dan** minimal satu jadwal praktik aktif dokter di cabang itu (buat baru atau konfirmasi yang ada) → `configured_at`, status `active`.
Pembuatan akun asisten oleh Superadmin = [DL-38] (PRD tidak menyebut cara asisten mendapat akun).

### 5.6 Pemulihan password OTP [PRD §5.7, §8.4]

```mermaid
sequenceDiagram
    participant U as Pengguna
    participant L as Laravel
    participant Q as Queue (otp)
    participant W as whatsapp-service
    U->>L: POST /forgot-password (phone)
    L->>L: rate limit, nomor terdaftar & jeda ≥60 dtk?
    L->>L: buat otp_challenges (hash, +5 mnt), challenge lama → expired
    L->>Q: SendPasswordResetOtp(challenge, request_id)
    L-->>U: respons netral "Jika nomor terdaftar, kode dikirim"
    Q->>W: POST /internal/messages/send-otp (HMAC)
    W-->>Q: accepted_by_client / error terklasifikasi
    Q->>Q: retry maks 2 bila sementara (backoff 10 dtk, 30 dtk)
    U->>L: POST /verify-otp (phone, code)
    L->>L: cek hash, expired, attempt ≤5 → token reset (15 mnt)
    U->>L: POST /reset-password (token, password)
    L->>L: hash password, status used, rotasi session, audit
```

- OTP 6 digit angka [DL-34].
- Isi pesan (draf, dapat diubah): "Kode pemulihan akun Poli Gigi Klinik Dr. Edrizal Anis: {kode}. Berlaku 5 menit. Jangan berikan kode ini kepada siapa pun." [DL-34]
- Kegagalan permanen (`needs_pairing`, nomor tidak valid) tidak di-retry [PRD §8.4].
- Bila service mati: halaman menampilkan arahan "hubungi asisten klinik" [PRD OPS-08].
- **Reset manual** [D-24, mengganti DL-39]: password pasien boleh direset dokter, asisten (menu "Lainnya" di `staff/patients/show`, permission `patients.manage`), dan Superadmin (`admin/users`); password dokter/asisten hanya oleh Superadmin. Tanpa SOP; setiap reset manual wajib mengisi teks bebas "cara verifikasi" + "alasan" (keduanya masuk activitylog `auth`), lalu menghasilkan kode reset dan notifikasi in-app ke pemilik akun. Tidak ada config pengunci. Rincian token [D-36]:
  1. **Membuat kode** (`IssueManualPasswordReset`, controller `Staff/PatientPasswordResetController` atau `Admin/UserPasswordResetController`): validasi isian, batalkan kode lama akun itu yang belum dipakai (`revoked_at`), buat kode 8 karakter (alfabet tanpa karakter mirip, `random_int`), simpan SHA-256 di `manual_password_resets` (`expires_at` = +`config('clinic.manual_reset_valid_minutes')`), activitylog `auth` (aktor, target, cara verifikasi, alasan — tanpa kode), notifikasi `ManualPasswordResetIssued`. Kode dikembalikan **sekali** lewat flash untuk dialog; tidak disimpan di props halaman berikutnya.
  2. **Menyerahkan kode:** yang mereset menyerahkan kode langsung ke pemilik akun (tatap muka atau telepon) setelah memeriksa identitas. Kode tidak dikirim lewat WhatsApp.
  3. **Memakai kode** (`VerifyManualResetCode`, `Auth/ManualResetCodeController`, halaman `auth/reset-code`): pemilik akun mengisi Nomor HP + kode. Respons gagal selalu netral ("Kode tidak valid atau sudah tidak berlaku"); setiap kode salah untuk nomor itu menaikkan `attempt_count`; throttle `config('clinic.manual_reset_code_requests_per_minute')` = 5/menit per IP + nomor [D-37]. Berhasil → id reset disimpan di session → halaman `auth/reset-password`.
  4. **Password baru** (`ResetPasswordWithManualCode`): cek ulang kode masih berlaku, simpan hash password, `must_change_password = false`, `used_at`, hapus sesi lain (`InvalidateOtherSessions`), rotasi session, activitylog `auth`, lalu login + toast success.

## 6. Pembuatan sesi otomatis [PRD SCHED-05, DL-25]

`App\Actions\Schedules\GenerateSessions::handle(): int` tanpa argumen mengembalikan jumlah sesi yang benar-benar dibuat; pengulangan tanpa perubahan menghasilkan 0 [D-98]. Untuk setiap `practice_schedules` aktif, dokter aktif, cabang aktif, serta pasangan `doctor_branches` yang ada dan aktif, setiap tanggal **lokal cabang** dari hari ini sampai `today + config('clinic.booking_horizon_months')` bulan (12), **inklusif**, yang `dayOfWeekIso` cocok dan tidak ada `schedule_exceptions` pada pasangan dokter/cabang/tanggal lokal yang sama:
- potong rentang `start_time–end_time` menjadi blok `session_duration_minutes`; sisa waktu yang lebih pendek dari durasi **tidak** dijadikan sesi;
- hitung batas bulan dengan `addMonthsNoOverflow` (29 Februari → 28 Februari tahun berikutnya); semua sesi pada hari ini tetap diterbitkan meski jamnya sudah lewat. Tidak menambah filter status akun user/klinik/onboarding [D-98];
- baca jam jadwal sebagai jam lokal `branches.timezone`, konversi melalui `ClinicClock` ke UTC untuk `starts_at`/`ends_at` dan timestamps;
- insert bila `(doctor_id, starts_at)` belum ada (`insertOrIgnore`), `capacity = default_capacity`, `practice_schedule_id` = sumber, `state = SessionState::Open`, `queue_version = 0`, `current_appointment_id = null`. Proses jadwal urut ID naik; bila awal sesi sama, jadwal ID terkecil menang [D-98].

Generator **hanya menambah**, tidak menghapus/mengubah sesi yang sudah terbit, termasuk sesi kosong, manual, beda cabang, Closed/Cancelled, maupun sesi dengan pendaftar dalam status apa pun; seluruh ID, atribut, pointer dan timestamps sesi lama dipertahankan [D-98]. Perubahan jadwal yang punya pendaftar ditangani eksplisit sebagai "terdampak" di T3.4 [PRD SCHED-12, OQ-07], bukan pekerjaan generator ini. Opsi **hapus dan terbit ulang sesi kosong di masa depan DITUNDA**, menjadi temuan terbuka untuk user; tidak dilaksanakan pada MT-T3.2-01 [D-98]. Command/scheduler ada di MT-T3.2-02, tanpa notifikasi dari Action ini.

**Penanganan sesi berpendaftar [D-103, MT-T3.4-01]:** `UpdateSession` melalui `SaveSession` menangani perubahan eksplisit jam/tanggal/state sesi, mencatat ID booking terdampak dalam audit transaksi dan mendaftarkan notifikasi `SessionChanged` setelah commit. Kontrak daftar persisten ada di §2.2, pemicu/penerima/payload di §9. Perubahan jadwal rutin/generator tidak memindahkan, membatalkan atau mengubah booking; kewenangan reschedule massal tetap OQ-07.

## 7. Polling (tanpa reload halaman) [PRD §8.3, LIVE-02..06]

| Endpoint (GET) | Interval | Pengguna | Respons |
|---|---|---|---|
| `/polling/sessions/{session}/summary` | 2 dtk | publik & semua role | `session_id, queue_version, capacity, remaining_capacity, current_queue_number, server_time` |
| `/polling/my-appointments/{appointment}` | 2 dtk | pemilik akun | ditambah `status, status_label, queue_number` |
| `/polling/staff/sessions/{session}/queue` | 2 dtk | petugas dalam scope | daftar antrean + rekomendasi tidak hadir |
| `/polling/notifications/unread-count` | 10 dtk | login | `unread_count` |

Prefix `/polling` (bukan `/api` seperti contoh PRD §10) karena endpoint memakai sesi web, bukan API token [DL-33]. Didefinisikan di `routes/polling.php`, middleware `web` + `auth` (kecuali summary publik [DL-43]), `throttle:polling` (`config('clinic.polling_requests_per_minute')` = 120 req/menit/pengguna).

**DL-43 / D-105:** halaman publik **`GET /jadwal` (`public.schedule`)** beserta whitelist props sudah ditetapkan di §2.2 (MT-T3.5-01); tidak memakai Resource staf/data pasien atau cache/throttle tambahan. Endpoint `/polling/sessions/{session}/summary` di tabel ini tetap pekerjaan MT-T5.4-01, limiter polling hanya untuk endpoint polling, dan pemasangan polling ke kartu publik tetap MT-T5.5-02. Data awal sisa kuota memakai satu query `withCount`, bukan endpoint polling.

Hook `resources/js/hooks/use-polling.ts`:
- `usePolling<T>(url, intervalMs)` → `{ data, isStale, lastUpdatedAt, error }`.
- Tidak mengirim request baru selama request sebelumnya belum selesai.
- Mengabaikan respons dengan `queue_version` lebih kecil dari yang sudah ditampilkan [PRD LIVE-05].
- Saat tab tersembunyi (`document.hidden`) polling berhenti; saat kembali aktif langsung fetch sekali [PRD §8.3 butir 6].
- `isStale = true` bila gagal ≥ 2 kali berturut-turut atau data > 3× interval → UI menampilkan "Data belum diperbarui sejak HH:mm" [PRD LIVE-06].
Setelah aksi pengguna sendiri, halaman memakai data dari respons Inertia (tidak menunggu polling) [PRD LIVE-04].

## 8. Kontrak internal Laravel ↔ whatsapp-service [PRD §10.5, DL-23]

| Endpoint | Request | Respons |
|---|---|---|
| `POST /internal/messages/send-otp` | JSON `{ "request_id": "uuid", "phone": "6281…", "message": "…" }` | `200 { "request_id", "state": "accepted_by_client" }` atau `4xx/5xx { "request_id", "state": "failed" \| "connection_disconnected", "error_code": "…" }` |
| `GET /internal/health` | — | `200 { "connection": "connected" \| "disconnected" \| "needs_pairing" }` |
| `GET /internal/pairing-qr` | — | `200 { "qr": "data:image/png;base64,… \| null" }` — gambar QR dibuat service dari string QR Baileys dengan paket `qrcode` [D-36]; hanya diteruskan ke halaman Superadmin |

Keamanan:
- Header `X-Timestamp` (detik UNIX) dan `X-Signature` = hex HMAC-SHA256(`WHATSAPP_SERVICE_SECRET`, `timestamp + "." + rawBody`). Tolak bila selisih waktu > 300 dtk atau signature salah (`crypto.timingSafeEqual`).
- Service hanya listen di `127.0.0.1:3001`.
- Idempotensi: service menyimpan `request_id` yang sudah diterima (Map in-memory, TTL 10 menit); request ulang dengan `request_id` sama tidak mengirim pesan kedua.
- Log service tidak pernah mencetak `message` atau nomor lengkap (masking `6281****7890`).

Struktur `whatsapp-service/`:
```
whatsapp-service/
├── package.json         "type": "module", script start/typecheck/test; dependensi `@whiskeysockets/baileys`, `qrcode`; dev `typescript`, `@types/node` [D-36]
├── tsconfig.json        strict, noEmit, erasableSyntaxOnly
├── .env.example         PORT, WHATSAPP_SERVICE_SECRET
├── src/
│   ├── server.ts        node:http, routing 3 endpoint
│   ├── signature.ts     verifikasi HMAC
│   ├── whatsapp-connection.ts   inisialisasi Baileys, status koneksi, QR terakhir
│   └── mask-phone.ts
├── test/                test `node --test` (mis. `signature.test.ts`) [08-testing §5]
└── storage/auth/        sesi Baileys (gitignored)
```

## 9. Notifikasi in-app [PRD LIVE-01]

Channel `database` saja. Penerima: akun pemilik pasien (online) atau petugas terkait. Setiap pesan menyebut **nama pasien** [PRD §11.5].

| Class | Pemicu | Penerima |
|---|---|---|
| `AppointmentApproved` | Disetujui | Pemilik akun |
| `AppointmentRejected` | Ditolak (+ alasan) | Pemilik akun |
| `AppointmentCancelledBySystem` | Otomatis batal di akhir sesi | Pemilik akun |
| `AppointmentCancelledByStaff` | Dibatalkan petugas | Pemilik akun |
| `AppointmentRescheduled` | Booking pindah sesi disetujui | Pemilik akun |
| `SessionChanged` | Jam/status sesi berubah saat ada pendaftar | Pemilik akun terdampak |
| `FollowUpScheduled` | Jadwal kontrol dibuat/diubah (yang terlihat pasien) | Pemilik akun |
| `MedicalChangeRequestSubmitted` | Asisten mengajukan perubahan | Dokter kunjungan |
| `MedicalChangeRequestReviewed` | Disetujui/ditolak/konflik | Asisten pengaju |
| `DelegationRequestSubmitted` | Asisten meminta delegasi [D-32] | Dokter yang diminta |
| `DelegationRequestReviewed` | Permintaan delegasi disetujui/ditolak [D-32] | Asisten pengaju |
| `ManualPasswordResetIssued` | Kode reset manual dibuat untuk akun ini (menyebut waktu dan peran pembuat, tanpa kode) [D-24, D-36] | Pemilik akun |
| `PendingApprovalsReminder` | Tidak dikirim sebagai notifikasi; ditampilkan sebagai kartu di dashboard petugas [PRD BOOK-17] | — |

Notifikasi tidak memuat isi klinis (diagnosis dll.) [PRD §12.1].

**`AppointmentCancelledBySystem` [D-125, MT-T4.4-01]:**

- Satu notifikasi **database saja**, sinkron `DB::afterCommit` yang menunggu commit transaksi aplikasi terluar dan dibuang saat rollback. Penerima `appointment.patient.accountUser` saat pembatalan, termasuk keluarga; dua pasien satu akun mendapat dua pesan, pasien offline tanpa fallback ke pembuat/petugas. Payload dan penerima dibekukan sebelum commit, mengikuti D-103/120; tanpa ShouldQueue/job.
- Constructor menerima Appointment; `toArray()` **persis** `{appointment_id:number, appointment_session_id:number, patient_id:number, patient_name:string, reference_number:string, message:string, cancellation_reason:string}`. Template `appointments.cancelled_by_system_notification` di `lang/id/appointments.php`: **Pendaftaran :reference_number untuk :name dibatalkan otomatis karena sesi telah selesai. Silakan pilih sesi baru atau hubungi klinik.** Alasan sistem sesuai §2.2. Tidak memuat isi klinis, HP, ID akun/aktor atau URL; `notifications.type` nama class Laravel, `read_at=null`.
- **Hasil VERIFIKASI:** tabel notifications dan User Notifiable yang ada cukup tanpa migration/model baru. Test membuktikan batas waktu, status/state, event/kuota/versi/idempotensi, penerima terkini/keluarga/offline, whitelist immutable, commit terluar dan rollback batch; `schedule:list` memuat `* * * * * php artisan app:cancel-undecided-appointments` tanpa menjalankan Action ke development.

**`AppointmentApproved` / `AppointmentRejected` [D-120, MT-T4.3-01]:**

- Satu notifikasi database per keputusan berhasil ke **appointment.patient.accountUser saat keputusan**, termasuk anggota keluarga dan booking buatan petugas. Akun pembuat/petugas tidak menjadi fallback; pasien tanpa akun tidak menerima notifikasi. Keputusan ulang dan transaksi gagal tidak mengirim.
- `DB::afterCommit` sinkron di dalam transaksi Action, mengikuti D-103: menunggu commit aplikasi terluar dan callback dibuang bila rollback. Constructor menerima Appointment dan membekukan payload sebelum commit; mutasi model hasil Action, nama pasien atau pemilik akun sesudah keputusan tidak mengubah pesan/penerima pertama. Tanpa ShouldQueue atau job.
- `AppointmentApproved::toArray()` **persis** `{appointment_id:number, appointment_session_id:number, patient_id:number, patient_name:string, reference_number:string, message:string, queue_number:number}`. Template `appointments.approved_notification`: **Pendaftaran :reference_number untuk :name disetujui. Nomor antrean :number.**
- `AppointmentRejected::toArray()` **persis** `{appointment_id:number, appointment_session_id:number, patient_id:number, patient_name:string, reference_number:string, message:string, rejection_reason:string}`. Template `appointments.rejected_notification`: **Pendaftaran :reference_number untuk :name ditolak. Alasan: :reason.** Kedua template di `lang/id/appointments.php`; nama pasien dan referensi selalu disebut. Tanpa isi klinis, HP, ID akun/aktor atau URL; type nama class Laravel, read_at null. Teks alasan operasional penolakan disertakan sesuai BOOK-14, bukan kolom klinis.
- **Hasil VERIFIKASI MT-T4.3-01:** tabel notifications dan User Notifiable yang sudah ada cukup, tanpa migration/perubahan User. Test membuktikan penerima terkini, pasien tanpa akun, payload immutable, database channel, commit terluar dan rollback; panel tetap T5.6.

Rujukan resmi: [transaksi Laravel 13](https://laravel.com/docs/13.x/database#database-transactions), [kunci pesimistis](https://laravel.com/docs/13.x/queries#pessimistic-locking), [Policy denyAsNotFound](https://laravel.com/docs/13.x/authorization#customizing-the-http-response-status), [database notifications](https://laravel.com/docs/13.x/notifications#database-notifications).

**`SessionChanged` [D-103, MT-T3.4-01]:**

- Pemicu: perubahan nyata `starts_at`/`ends_at` (termasuk tanggal) atau perubahan apa pun antara Open/Closed/Cancelled pada sesi yang mempunyai pendaftar `consumingCapacity`. Kuota saja, no-op, sesi kosong, booking Rejected/Cancelled dan transaksi gagal tidak menghasilkan notifikasi. Batas waktu dan bentrok D-100 tetap berlaku.
- Penerima: **`appointment.patient.accountUser` saat perubahan**, termasuk pasien keluarga dan pendaftaran yang dibuat petugas. Satu notifikasi per appointment; dua pasien satu akun mendapat dua notifikasi agar nama pasien jelas. Pasien tanpa akun tetap tercantum pada daftar terdampak, tanpa fallback ke petugas.
- Channel **database saja**, pengiriman sinkron melalui **`DB::afterCommit`**, tanpa `ShouldQueue` atau job baru. Callback menunggu commit transaksi aplikasi **terluar** dan dibuang bila transaksi/savepoint terkait rollback; tidak mengirim hanya karena transaksi Action bagian dalam selesai. Kegagalan audit membatalkan perubahan sesi, audit, dan callback.
- `SessionChanged::toArray()` mengembalikan **persis** `{appointment_id:number, appointment_session_id:number, patient_id:number, patient_name:string, reference_number:string, branch_timezone:string, before:{starts_at:string, ends_at:string, state:string}, after:{starts_at:string, ends_at:string, state:string}, message:string}`. Waktu **ISO-8601 UTC**, state nilai enum; seluruh payload dibekukan sebelum commit agar perubahan model atau perubahan sesi kedua dalam transaksi luar tidak mengubah isi notifikasi pertama. Tidak memuat diagnosis/isi klinis, HP, ID akun, aktor atau URL; halaman detail pendaftaran belum tersedia pada tiket ini. `notifications.type` memakai nama class Laravel dan `read_at` awal null.
- Teks **`lang/id/sessions.php` → `changed_notification`**: “Sesi pendaftaran :reference_number untuk :patient_name berubah. Silakan periksa jadwal terbaru atau hubungi klinik.”. Nama pasien dan nomor pendaftaran selalu disebut. Model `User` sudah memakai `Notifiable`; tidak diubah.
- Migration `notifications` dibuat memakai **`php artisan make:notifications-table`** sesuai D-28/schema §2; hasil generator bawaan Laravel dipertahankan: UUID PK, `type`, morph `notifiable` bigint + indeks, `data` text, nullable `read_at`, timestamps. Diterapkan hanya lewat `RefreshDatabase` test pada pekerjaan ini; tidak menjalankan migrate manual ke dev. Panel notifikasi tetap T5.6.

**Tampilan untuk semua role [D-19, DL-53]:** daftar notifikasi tampil di **panel yang terbuka langsung di bawah lonceng** (top bar), tidak ada halaman notifikasi tersendiri.

- Jumlah belum dibaca: `/polling/notifications/unread-count` tiap 10 dtk (§7).
- Isi panel: shared prop Inertia **opsional** `notifications` di `HandleInertiaRequests` (`config('clinic.notification_panel_limit')` = 20 notifikasi terbaru milik user login, lewat `NotificationResource`). Prop ini **tidak** ikut di setiap request; dimuat hanya saat panel dibuka dengan partial reload `router.reload({ only: ['notifications'] })` [VERIFIKASI nama API prop opsional di Inertia 3 saat T5.6].
- Tandai dibaca: `POST /notifications/{notification}/read` (`notifications.read`) dan `POST /notifications/read-all` (`notifications.read-all`) di `routes/web.php` grup `auth`, `NotificationController`. Hanya notifikasi milik user login (selain itu 404). Dipanggil dengan `preserveScroll` + `preserveState` agar halaman yang sedang dibuka tidak berubah.
- Klik satu notifikasi = tandai dibaca + buka objek terkait (mis. detail pendaftaran). Notifikasi tanpa objek tujuan hanya ditandai dibaca.
- Panel hanya memuat 20 terbaru (tanpa paginasi). Informasi lengkap tetap ada di halaman objeknya (pendaftaran, kunjungan, permintaan perubahan).

## 10. Laporan [PRD §6.8]

- `BuildOperationalReport` menerima filter (`date_from`, `date_to`, `period` day/week/month, `branch_id`, `doctor_id`, `status`, `source`) dan scope pengguna; semua agregasi via SQL.
- Metrik [DL-44]: jumlah per status (terdaftar, selesai, dibatalkan, tidak hadir), jumlah "pernah terlambat" (dari `appointment_events` `to_status = late`), pasien baru (kunjungan `completed` pertama pasien dalam rentang), pasien kunjungan ulang (sudah punya kunjungan `completed` sebelum rentang), kunjungan per dokter/cabang, tindakan terbanyak (dari `medical_records.treatment` non-kosong — teks bebas, valid hanya bila katalog tindakan ada [TERBUKA OQ-13]).
- Ekspor: PDF (dompdf), XLSX & CSV (maatwebsite) **sinkron** — tanpa tabel `export_jobs` [DL-19]; tiap unduhan dicatat activitylog (`reports`, filter, format) [PRD REPORT-10].
