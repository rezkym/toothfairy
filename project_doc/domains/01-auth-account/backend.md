# Backend akun dan autentikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan kontrak HTTP, validasi, aksi, dan cakupan akses akun serta identitas pasien. |
| Sumber kebenaran | `routes/{web,settings,staff}.php`, `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, `app/Http/`, `app/Actions/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Spesifikasi](spec.md), [Data](data.md), [UI](ui.md), [Keamanan dan privasi](../../04-security-privacy.md) |

## 1. Route

Baris dengan dua metode memasangkan nama dan metode sesuai urutan. Semua memakai grup `web`. Gerbang lintas rute dijelaskan di §4.

| Nama | Metode | URL | Middleware dan otorisasi lokal |
|---|---|---|---|
| `home` | GET | `/` | Tamu diarahkan ke Masuk dan akun sesi ke `dashboard`. |
| `login`, `login.store` | GET, POST | `/login` | Fortify, `guest`. POST memakai limiter `login`. |
| `register`, `register.store` | GET, POST | `/register` | Fortify, `guest`; pendaftaran hanya tersedia dengan pemberitahuan privasi aktif. |
| `logout` | POST | `/logout` | Fortify, `auth`. |
| `dashboard` | GET | `/dashboard` | `auth`. `Staff\DashboardController::entry` memilih dashboard petugas, dashboard pasien atau halaman tanpa akses. |
| `password.confirm`, `password.confirm.store` | GET, POST | `/user/confirm-password` | Fortify, `auth`. |
| `password.request`, `password.otp.request` | GET, POST | `/forgot-password` | `guest`, POST `throttle:otp-request`. |
| `password.otp.verify`, `password.otp.verify.store` | GET, POST | `/verify-otp` | `guest`, POST `throttle:otp-verify`. Sesi permintaan dan penghitung percobaan per tantangan. |
| `polling.password-reset.otp-delivery` | GET | `/polling/password-reset/otp-delivery` | `routes/polling.php`, `guest`, tanpa parameter (D-804, pengecualian polling tanpa login D-811 di [keamanan](../../04-security-privacy.md#polling)). `Polling\PasswordResetOtpDeliveryController::show` membaca sesi pemulihan pemanggil: sesi tidak ada atau tidak sah dialihkan 302 ke `password.request`; selain itu JSON `{"state": "sending"\|"sent"\|"failed"}` dari `CheckPasswordResetOtpDelivery`. Satu-satunya penulisan: hasil terkirim atau gagal yang sudah pasti dikunci di sesi pemanggil sendiri (kunci `delivery_result`, D-820), tanpa database atau log; penyimpanan sesi oleh framework di akhir permintaan: sisa risiko di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.11 butir 8, [OQ-111](../../09-open-items.md#oq-111). |
| `password.new`, `password.new.store` | GET, POST | `/reset-password` | `guest`, POST `throttle:password-reset`. Bukti verifikasi dari sesi server. |
| `password.manual-code`, `password.manual-code.store` | GET, POST | `/reset-code` | `guest`, POST `throttle:manual-reset-code`. |
| `consent.edit`, `consent.store` | GET, POST | `/consent` | `auth`; bukti untuk akun sesi. |
| `temporary-password.edit`, `temporary-password.update` | GET, POST | `/password/change-temporary` | `auth`; POST `throttle:temporary-password`. |
| — | Redirect | `/settings` | `auth`; tujuan `/settings/profile`. |
| `profile.edit`, `profile.update` | GET, PATCH | `/settings/profile` | `auth`; akun sesi. |
| `phone.edit`, `phone.update` | GET, PATCH | `/settings/phone` | `auth`, `RequirePassword`. |
| `security.edit` | GET | `/settings/security` | `auth`, `RequirePassword`. |
| `user-password.update` | PUT | `/settings/password` | `auth`, `throttle:settings-password`; sandi saat ini divalidasi. |
| `patient.family-members.index`, `patient.family-members.store` | GET, POST | `/family-members` | `auth`; Policy `viewAny` atau `create`; POST `throttle:family-member-save`. |
| `patient.family-members.update` | PATCH | `/family-members/{patient}` | `auth`; Policy `update`; `throttle:family-member-save` (satu hitungan dengan POST `/family-members`). |
| `staff.patients.index` | GET | `/staff/patients` | `auth`; Policy `viewAnyForStaff`. |
| `staff.patients.show`, `staff.patients.update` | GET, PATCH | `/staff/patients/{patient}` | `auth`; Policy `viewForStaff` atau `updateForStaff`. |
| `staff.patients.move-account` | POST | `/staff/patients/{patient}/move-account` | `auth`; Policy `moveAccountForStaff`. |
| `staff.patients.move-new-account` | POST | `/staff/patients/{patient}/move-new-account` | `auth`; Policy `moveAccountForStaff`. |
| `staff.patients.link-account` | POST | `/staff/patients/{patient}/link-account` | `auth`; Policy `linkAccountForStaff`. |
| `staff.patients.password-reset.store` | POST | `/staff/patients/{patient}/password-reset` | `auth`; Policy `resetPasswordForStaff`. |

Batas per IP pada [dua rute publik](../../04-security-privacy.md#pembatas-laju) dibaca dari `clinic.otp_verify_attempts_per_minute` dan `clinic.password_reset_attempts_per_minute`. Rute penerbitan kode reset `staff.patients.password-reset.store` dan `admin.users.password-reset.store` tidak dibatasi laju.

Pencarian akun untuk dialog pindah atau tautkan memakai endpoint bersama `staff.walk-in.accounts` dengan gerbang pencarian akun. Pencarian pasien dan penyimpanan walk-in dibahas di [backend pendaftaran](../04-booking/backend.md). Fortify mengaktifkan registrasi dan menggunakan `phone` sebagai username. Reset bawaan melalui surel, verifikasi email, dua faktor dan halaman pengaturan penampilan bawaan tidak tersedia.

## 2. FormRequest

| Sumber validasi | Bidang dan aturan |
|---|---|
| `CreateNewUser` | `name` wajib maksimal 150 karakter, `phone` dinormalisasi dan unik global, `password` dikonfirmasi, `consent_accepted` wajib diterima. Validasi memakai teks privasi aktif. |
| `PasswordValidationRules` | Sandi baru wajib berupa string, minimal 8 karakter dari `Password::defaults`, dengan `password_confirmation`. |
| `AcceptConsentRequest` | `consent_accepted` diterima dan `consent_text_id` harus menunjuk versi privasi yang aktif. |
| `ChangeTemporaryPasswordRequest` | Akun sesi memiliki flag sandi sementara, validasi sandi baru memakai aturan bersama. |
| `ProfileUpdateRequest`, `PasswordUpdateRequest`, `PhoneUpdateRequest` | Profil hanya `name`. Sandi menerima `current_password` dan sandi baru. HP dinormalisasi dan harus unik di `users`, dengan pengecualian baris akun sendiri. |
| `RequestPasswordResetOtpRequest`, `VerifyPasswordResetOtpRequest`, `ResetPasswordRequest` | Permintaan menerima `phone` normal. Verifikasi membuang spasi pada `code` dan memerlukan enam digit. Reset memvalidasi sandi baru. |
| `VerifyManualResetCodeRequest`, `StorePatientPasswordResetRequest` | Verifikasi menormalisasi HP serta membuang spasi dan mengubah kode menjadi huruf besar sebelum cek alfabet dan panjang kode. Penerbitan menerima teks bebas `verification_method` dan `reason` wajib, masing-masing maksimal 255 karakter. |
| `StoreFamilyMemberRequest`, `UpdatePatientIdentityRequest`, `UpdateStaffPatientIdentityRequest` | Tambah anggota menerima nama maksimal 150, hubungan opsional selain `self`, serta identitas opsional dan `confirm_new_patient` (boolean, penegasan setelah peringatan pasien mirip). Keduanya juga menerima `phone` (teks, boleh kosong; `sometimes` pada patch) yang bentuknya diperiksa dan dinormalkan Action setelah Gate, bukan Request, agar 403/404 mendahului galat format. Patch identitas hanya menerima `phone`, NIK 16 digit, tanggal lahir `Y-m-d`, enum gender dan alamat. Bidang identitas bisa dikosongkan. NIK milik pasien lain ditolak; NIK baris itu sendiri dikecualikan. |
| `SearchStaffPatientsRequest`, `ShowStaffPatientRequest` | `q` boleh kosong. Jika terisi, panjang 2–150 karakter. Daftar menerima paginasi dan urut nama melalui whitelist. Detail memilih tab yang tersedia bagi pemanggil. |
| `ChangePatientAccountRequest`, `MovePatientToAccountRequest`, `LinkPatientToAccountRequest`, `MovePatientToNewAccountRequest` | Tujuan yang sudah ada memerlukan ID akun dan enum hubungan. Pindah memerlukan alasan maksimal 255. Tautkan memerlukan konfirmasi `identity_verified`. Akun baru menerima nama maksimal 150 dan nomor yang diperiksa oleh Action. |

## 3. Action

- `CreateNewUser` meneruskan isian tervalidasi ke `RegisterPatientAccount`. Registrasi membuat akun pasien, profil `self` dan persetujuan dalam satu transaksi. `AcceptConsent` menyimpan bukti secara idempoten.
- Pipeline `AttemptToAuthenticate` lalu `PrepareAuthenticatedSession` menormalisasi cara masuk, menolak akun nonaktif, dan menyiapkan sesi. Listener `Login` pada `login.store` memperbarui `last_login_at` sekaligus mencatat audit. Listener `Failed` mencatat hasil tanpa HP atau password.
- `ChangeTemporaryPassword` menolak sandi awal yang sama. `ChangePassword` memakai akun sesi. Keduanya mencabut sesi lain dan mengaudit aksi. `ChangePhone` memakai akun sesi serta menyelaraskan pasien `self` dalam transaksi yang sama. `ProfileController::update` memanggil `ChangeProfileName` dengan akun sesi; Action itu menulis nama akun dan menyelaraskan nama pasien `self` dalam transaksi yang sama, tanpa audit. Aturan sinkronisasi nama ada di [spesifikasi](spec.md#4-aturan-bisnis).
- `CreatePatient`, `CreateTemporaryAccount` dan `AddFamilyMember` menjaga pembuatan pasien dan No. RM tetap atomik. `GenerateMedicalRecordNumber` membentuk No. RM (aturan: [06-clinical-records/spec.md](../06-clinical-records/spec.md#413-nomor-rekam-medis-no-rm)) dan dipakai `CreatePatient` serta `PatientFactory`. `UpdatePatientIdentity` memeriksa ulang Policy saat transaksi berjalan. Untuk anggota keluarga ia juga memperbarui HP (dinormalkan lewat `PhoneNumber::normalizeOptional`); audit petugas memuat penanda `phone_changed` tanpa nomor lama dan baru (alasan: [Keputusan & alasan](spec.md#7-keputusan--alasan)). `MovePatientToAccount`, `MovePatientToNewAccount` dan `LinkPatientToAccount` memakai `AssignsPatientAccount` untuk mengunci data, memvalidasi tujuan dan mencatat perubahan. Lihat [aturan identitas](spec.md#identitas-penautan-dan-pemindahan) dan [transaksi](data.md#3-transaksi--locking).
- `FindSimilarPatients` mencari pasien yang mirip menurut [aturan](spec.md#pasien-yang-mirip-dan-nik-unik). `AddFamilyMember` memanggilnya di kedua jalurnya (jalur pemilik membawa HP anggota, jalur petugas tanpa HP), dan `CreateWalkInAppointment` ([pendaftaran](../04-booking/backend.md#3-action)) untuk pasien offline, setelah hak pemanggil lolos, di dalam transaksi, dan sebelum baris apa pun ditulis. Bila ada yang mirip dan tidak ada penegasan yang sah, Action melempar `App\Exceptions\SimilarPatientsFound`. `CreatePatient`, `RegisterPatientAccount` dan `CreateTemporaryAccount` tidak memeriksa. Pelanggaran indeks `patients_nik_unique` dari simpanan serentak diterjemahkan menjadi galat `nik` di `CreateWalkInAppointment`, `AddFamilyMember` dan `UpdatePatientIdentity`; pelanggaran indeks unik lain diteruskan apa adanya.
- `RequestPasswordResetOtp::handle(phone, requestId)` mengecek layanan sebelum mencari akun aktif dan mengembalikan `null` bila cek awal gagal. Nomor terdaftar aktif: tantangan dibuat dalam transaksi (tantangan aktif lama menjadi `expired`), lalu sesudahnya pesan masuk antrean layanan (`sending`; antrean menolak = `failed`, tantangan tetap). Nomor lain: kesiapan antrean dari status `request_id` sendiri (`sent` atau `failed`). Controller membuat `request_id` UUID, lalu menimpa sesi `password_reset` dengan `phone`, `requested_at`, `request_id`, dan `delivery`, yang sekaligus menghapus hasil beku permintaan sebelumnya, dan mengalihkan ke verifikasi tanpa toast; permintaan yang gagal cek awal tidak menyentuh sesi. `PasswordResetOtpDeliverySession::assess(request, recovery)` (`app/Support/`, dipakai props Verifikasi kode dan rute cek) memanggil `CheckPasswordResetOtpDelivery::handle(requestId, delivery, requestedAt, frozenResult)` dan, bila hasilnya `sent` atau `failed` dan belum beku, menulis kunci sesi `password_reset.delivery_result` dengan notasi titik (Action tetap hanya membaca). `CheckPasswordResetOtpDelivery::handle` menilai hasil untuk props Verifikasi kode dan rute cek: sebelum 5 detik selalu `sending` tanpa panggilan; hasil awal `failed` tetap tanpa panggilan; sesudahnya hasil awal `sending` (nomor terdaftar) dan `sent` (nomor tak terdaftar) menjalankan dua panggilan yang sama dengan urutan yang sama, status pesan di layanan lalu status nomor utama (`WhatsappServiceClient::health`), masing-masing dengan penanganan galat sendiri. Nomor terdaftar mengikuti status pesan (diterima = `sent`; antre atau dicoba = `sending` sampai 60 detik lalu `failed`; gagal, terputus, atau tidak dikenal = `failed`; pemeriksaan status pesan galat = `sending` sampai 60 detik lalu `failed`) dan mengabaikan status nomor utama. Untuk nomor tak terdaftar dengan hasil awal `sent`, `messageStatus` yang menjawab `null` (404) menghasilkan `sent`. Bila pemeriksaan status pesan galat atau layanan mengenal `request_id`, hasilnya `sending` sampai 60 detik lalu `failed` jika keadaan itu bertahan. Sesudah permintaan, `health()` hanya menyamakan panggilan. Hasil dan galatnya diabaikan untuk kedua jenis nomor. Hasil beku (`frozenResult`) dikembalikan tanpa menilai ulang, tetapi kedua panggilan tetap dijalankan dan jawabannya diabaikan agar jumlah panggilan sama untuk kedua jenis nomor. Aturan waktu dibaca dari `clinic.otp_delivery_reveal_seconds` dan `clinic.otp_delivery_wait_seconds`. Sesi yang bentuknya tidak lengkap atau `delivery` tidak dikenal dianggap tidak ada (`OtpPasswordResetController::recoveryRequest`); `delivery_result` selain `sent` dan `failed` dianggap belum ada. `VerifyPasswordResetOtp` menyimpan status dan penghitung pada tantangan yang dikunci. Saat benar, controller meregenerasi sesi dan menyimpan token hanya di sesi. `ResetPasswordWithToken` memastikan bukti masih berlaku, menggunakannya sekali, mengganti sandi dan mencabut sesi lain. Aturan pengiriman yang disepakati ada di [spesifikasi OTP](spec.md#pemulihan-dengan-kode-otp).
- `IssueManualPasswordReset` memeriksa akun aktif, mencabut kode yang masih dapat dipakai dan membuat hash kode baru. `VerifyManualResetCode` mengembalikan ID reset untuk sesi server setelah verifikasi. `ResetPasswordWithManualCode` memeriksa ulang status dan batas kode pada saat pemakaian. Kedua jalur reset memakai `OtpPasswordResetController::reset`, membersihkan bukti dari sesi lalu membuka sesi login bila berhasil.

## 4. Policy & otorisasi

- Urutan gerbang di `bootstrap/app.php` ialah autentikasi, `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`, lalu onboarding di [akses dan organisasi](../02-access-organization/backend.md). Kedua gerbang akun mengecualikan `temporary-password.edit`, `temporary-password.update`, `consent.edit`, `consent.store`, dan `logout`. Halaman persetujuan sendiri mengutamakan penggantian sandi sementara.
- Pengecualian [operasi akun sendiri](../../04-security-privacy.md#otorisasi-berlapis) berlaku untuk penyimpanan Profil dan perubahan sandi. Controller selalu mengambil pengguna sesi. Perubahan sandi juga memvalidasi sandi saat ini. Kedua operasi tidak memakai Policy. Ubah HP tetap dijaga `RequirePassword`.
- `PatientPolicy::viewAny` dan `create` memerlukan peran `patient` dan `appointments.book-own`. `update` juga menuntut kepemilikan pasien. Pemilik akun hanya menerima peserta keluarganya.
- Direktori petugas memerlukan `patients.manage`. Akses ke hasil pencarian identitas memerlukan praktik yang dapat dioperasikan. Hasil identitas mencakup seluruh klinik dan dibatasi oleh Resource. Detail dan perubahan identitas memakai `visibleToStaff`, yaitu pasien buatan petugas atau pasien yang pernah terdaftar di praktik dalam lingkupnya. Superadmin berizin memiliki cakupan global.
- Pindah memerlukan `patients.move-account` serta akses detail. Pada pindah ke akun baru, izin diperiksa sebelum cek HP unik agar HP terdaftar tidak bisa ditebak. Tautkan memerlukan akses detail. Pencarian akun tujuan memerlukan `appointments.manage`, `patients.manage` dan praktik operabel. Gerbang khusus peran walk-in berlaku pada aksi walk-in.
- Penerbitan reset mengikuti cakupan detail terlebih dulu, kemudian menolak akun sendiri. Akun pemilik berperan staf juga tunduk pada `UserPolicy::resetPassword` di [akses dan organisasi](../02-access-organization/backend.md).
- Status akses mengikuti [aturan 403 dan 404](../../04-security-privacy.md#otorisasi-berlapis). Mutasi web tunduk pada CSRF. Penyimpanan, penyamaran, sesi dan cookie mengikuti [keamanan dan privasi](../../04-security-privacy.md).
- Pembatas IP memeriksa setiap POST verifikasi OTP dan pembuatan password sebelum validasi isian. Bila ditolak, pengguna kembali ke halaman yang sama dengan [galat validasi](#7-kode-galat--pesan). Nomor HP, waktu permintaan dan bukti verifikasi di sesi tetap utuh. Batas per kode mengikuti [aturan OTP](spec.md#pemulihan-dengan-kode-otp).
- Pembatas masuk, permintaan dan verifikasi OTP, pembuatan password baru, serta verifikasi kode reset klinik membaca IP dari request Laravel. Aturan memperoleh alamat pengunjung dari proxy tepercaya dan keadaan konfigurasi penerapan dijelaskan di [keamanan autentikasi](../../04-security-privacy.md#auth).

## 5. Resource & props Inertia

- `FortifyServiceProvider` mengirim `passwordRules` dan `consentText` berisi judul, isi dan versi untuk Daftar. `ConsentController` mengirim ID, judul, isi, versi dan tanggal terbit serta `hasPreviousConsent`. Nama klinik diambil dari `APP_NAME` melalui props bersama.
- `auth/forgot-password` menerima `helpContact` berbentuk `{help_contact_phone: string|null, help_contact_hours: string|null}` dari `HelpContactResource::current()`, sama dengan `admin/settings`; tidak ada pengaturan lain. Flash `deliveryProblem` dan `resetExpired` tidak berubah.
- `auth/verify-otp` menerima `maskedPhone`, `resendAfterSeconds`, `remainingAttempts`, `codeExpired`, `otpDelivery` berbentuk `{state: "sending"|"sent"|"failed"}` (`OtpDeliveryState`, dari `CheckPasswordResetOtpDelivery`), dan `helpContact` berbentuk sama dengan `auth/forgot-password`. `request_id`, `delivery`, dan `delivery_result` mentah dari sesi tidak menjadi props. `resendAfterSeconds` adalah sisa jeda kirim ulang nomor itu dari limiter `otp-request` (`OtpResendCooldown::remainingSeconds`); sisanya berasal dari sesi dan pembatas verifikasi. Token dan kode tidak menjadi props. Kegagalan awal memakai flash `deliveryProblem`, reset kedaluwarsa memakai `resetExpired`.
- `PatientResource` untuk keluarga memuat ID, nama, No. RM, hubungan dan rincian identitas; daftar anggota urut `id` naik, tanpa paginasi, diri sendiri ikut. Halaman juga menerima opsi hubungan tanpa `self` dan opsi gender. `phone` hanya dikirim untuk anggota keluarga (`Patient::isFamilyMember`); untuk Diri sendiri kuncinya tidak ada.
- `StaffPatientListResource` memakai whitelist identitas `WalkInPatientResource` dengan tambahan `can_view_detail`. `last_visit` hanya tersedia bila pemanggil boleh membaca klinis. Daftar berpaginasi dan memakai `filters.q` serta `can_view_clinical`. Pencarian cocok sebagian pada nama dan persis pada No. RM, NIK atau nomor ternormalisasi pasien atau pemilik akun. Urutan bawaan `name`, lalu `id` naik; bila pengguna mengurutkan kolom `name` (`asc` atau `desc`), `id` tetap menjadi kunci terakhir.
- `StaffPatientResource` memberi detail identitas termasuk data pemilik akun. `ShowStaffPatientRequest` memilih Ringkasan bila tab klinis tidak tersedia. Hanya Ringkasan memuat `summary`. `upcoming_appointments` memakai aturan hari setempat cabang dan scope operabel dari [pendaftaran](../04-booking/backend.md). `StaffPatientUpcomingAppointmentResource` memuat ID pendaftaran, awal dan akhir sesi, zona cabang, nama dokter dan cabang, status dan label, serta `can_view` dari Policy. `recent_visits` bernilai `null` tanpa hak baca klinis. Props tab klinis dibahas di [backend klinis](../06-clinical-records/backend.md). `can_reset_password` menghitung kemampuan menerbitkan reset untuk pasien yang punya akun.
- Kode reset manual dikembalikan satu kali oleh endpoint penerbitan sebagai JSON 201 (`code`, `valid_minutes`, `toast`), dengan `Cache-Control: no-store`. Pesan akun sementara pada pindah ke akun baru memakai flash `temporaryAccountMessage`.

## 6. Job/Command/Notification/Scheduler

- Pesan OTP masuk antrean layanan WhatsApp setelah commit, dan coba ulang berjalan di layanan. Kontrak pengiriman, hasil percobaan dan perilaku retry dibahas di [layanan WhatsApp](../12-whatsapp-service/backend.md).
- `ManualPasswordResetIssued` memberi tahu akun yang menjadi sasaran setelah commit. Notifikasi mencantumkan peran penerbit dan waktu, tanpa kode.
- Pembentukan akun Superadmin dan seeder operasional mengikuti [akses dan organisasi](../02-access-organization/backend.md) dan [lingkungan](../../07-environments.md).

## 7. Kode galat & pesan

| Kasus | Kontrak |
|---|---|
| Masuk gagal atau akun nonaktif | `auth.failed`, dipasang sebagai galat autentikasi. Pembatas masuk memakai pasangan HP normal dan IP, dengan 5 percobaan per menit. |
| Ubah sandi terlalu cepat | Galat `throttle`; masing-masing 5 per menit per akun untuk sandi sementara dan 6 per menit per akun untuk keamanan. |
| OTP | Saat ini `otp.resend_throttle` pada jeda bertahap 30, 60, lalu 120 detik per nomor dan `otp.request_throttle` pada 5 per jam per HP dan per IP. Verifikasi salah atau kedaluwarsa memakai `otp.code_invalid`. Batas per kode memakai `otp.verify_throttle` pada `errors.throttle`. Batas per menit memakai `otp.verify_minute_throttle` pada `errors.minute_throttle`. |
| Buat password baru | Batas per menit memakai `auth.password_reset_throttle` pada `errors.throttle` untuk jalur OTP dan kode reset klinik. |
| Kode manual | `manual-reset.code_invalid` untuk kode tak dapat dipakai. Limiter 5 per menit memakai pasangan HP dan IP. Penerbitan untuk pasien offline atau akun nonaktif memberi galat bidang akun. |
| Format HP tidak valid | `PhoneNumber::normalize` melempar `ValidationException` pada bidang `phone` dengan pesan "Nomor HP tidak valid. Contoh: 0812 3456 7890." (`app/Support/PhoneNumber.php`). |
| Profil, HP, dan perpindahan | Galat validasi pada bidang terkait. Keunikan HP berlaku lintas status. Tujuan tidak sah, hubungan yang bentrok dan konfirmasi identitas yang tidak ada ditolak. |
| Pasien mirip, pemilik akun | Galat `similar_patient`: `patients.own_similar_patient` untuk pemicu lemah atau `patients.own_similar_nik` untuk NIK sama, dengan flash `can_confirm_similar` (`true` hanya untuk pemicu lemah). Tanpa data pasien lain. Kontrak petugas: [pendaftaran §7](../04-booking/backend.md#7-kode-galat--pesan). |
| NIK milik pasien lain | Galat `nik`: `patients.nik_taken` untuk petugas, `patients.own_nik_taken` untuk pemilik akun. |
| Simpan anggota keluarga terlalu cepat | `patients.family_member_throttle` pada `errors.throttle`; 10 per menit per akun, hitungan bersama Tambah anggota dan Lengkapi identitas. |
| Versi persetujuan tidak aktif | `auth.consent_text_updated` pada `consent_text_id`; halaman perlu dimuat ulang. |
| Akses | Ikuti §4. Validasi respons JSON memakai 422. Form Inertia memakai galat field dan pengalihan. |

Terjemahan autentikasi dan OTP ada di `lang/id/{auth,otp,manual-reset,validation,patients}.php`. Teks pasien untuk kedua peringatan memuat sisa detik dari `Retry-After` dan ada di [UI §4](ui.md#4-teks-ui-khusus-domain). Kontrak ke halaman: satu kalimat jadi di `errors.minute_throttle` / `errors.throttle` dengan tepat satu angka (angka awal); halaman menurunkannya tiap detik ([D-593](spec.md#7-keputusan--alasan)).

## 8. Path kode

| Lapisan | Lokasi |
|---|---|
| Rute dan konfigurasi | `routes/{web,settings,staff,polling}.php`, `config/{fortify,clinic}.php`, `app/Providers/FortifyServiceProvider.php`, `bootstrap/app.php`. |
| Controller | `app/Http/Controllers/{Auth,Settings}/`, `app/Http/Controllers/Polling/PasswordResetOtpDeliveryController.php`, `app/Http/Controllers/Patient/FamilyMemberController.php`, `app/Http/Controllers/Staff/{PatientController,PatientPasswordResetController}.php`. |
| Validasi dan kebijakan | `app/Http/Requests/{Auth,Settings,Patient,Staff}/`, `app/Concerns/`, `app/Policies/PatientPolicy.php`, `app/Support/PhoneNumber.php`. |
| Aksi dan pengiriman | `app/Actions/{Auth,Fortify,Otp,Patients,Consents}/`, `app/Support/PasswordResetOtpDeliverySession.php`, `app/Support/OtpResendCooldown.php`, `app/Integrations/WhatsappServiceClient.php`, `app/Notifications/ManualPasswordResetIssued.php`. |
| Proyeksi | `app/Http/Resources/{PatientResource,StaffPatientResource,StaffPatientListResource}.php`, `app/Http/Middleware/HandleInertiaRequests.php`. |
