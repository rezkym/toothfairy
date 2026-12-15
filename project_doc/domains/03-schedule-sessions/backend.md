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

Rute untuk memasang, mengubah, dan menghapus jadwal mundur belum ada. Rancangannya dipanggil dari halaman antrean ([Antrean: route](../05-queue/backend.md#1-route)); nama, metode, dan URL ditetapkan saat tiket ([Spec: Jadwal mundur](spec.md#jadwal-mundur)).

Gerbang akun grup web didokumentasikan di [Arsitektur](../../02-architecture.md#alur-request). Polling kartu publik memakai `polling.sessions.summary`, milik [Antrean](../05-queue/backend.md#1-route).

## 2. FormRequest

| Request | Masukan dan normalisasi |
|---|---|
| `PublicScheduleRequest` | `branch_id` dan `doctor_id` opsional, bilangan bulat, dipilih dari cabang/dokter/pasangan aktif. Bila kosong, ambil ID terkecil dari tiap pilihan yang relevan. `date` opsional, `Y-m-d`, bawaan hari lokal cabang. Batas tanggal inklusif hingga akhir horizon dengan `addMonthsNoOverflow`. Zona klinik dipakai bila pilihan cabang kosong. |
| `ScheduleIndexRequest` | `q` opsional, maks 100 karakter. Jadwal mencari nama dokter/cabang. Pengecualian juga mencari alasan. Dua paginator memakai `schedules_page` dan `exceptions_page`, dengan `schedules_per_page` dan `exceptions_per_page` masing-masing. |
| `SavePracticeScheduleRequest` | POST memerlukan ID dokter dan cabang, hari ISO 1–7, jam `H:i`, durasi positif, dan kuota positif. `is_active` opsional boolean. PATCH parsial mengeluarkan ID dokter dan cabang dari data tervalidasi. Jam gabungan dari payload dan nilai tersimpan harus memiliki akhir setelah awal. |
| `SaveScheduleExceptionRequest` | POST memerlukan ID dokter dan cabang serta `date` `Y-m-d`. PATCH parsial hanya untuk tanggal dan alasan. Tanggal boleh lampau, unik dalam pasangan. `reason` opsional, boleh null, maks 255 karakter. |
| `SessionIndexRequest` | `date` `Y-m-d` bila dikirim, tanpa tanggal memakai hari ini pada zona klinik. Query memakai awal tanggal lokal cabang secara inklusif hingga awal hari berikutnya secara eksklusif. `branch_id`, `doctor_id` opsional dan pasangan filter harus lolos lingkup pengguna. `q` opsional, maks 100 karakter, mencari dokter/cabang. `per_page` dan `sort`/`direction` divalidasi dengan whitelist. |
| `StoreManualSessionRequest` | ID dokter/cabang, `date` `Y-m-d`, `start_time` dan `end_time` `H:i`, `capacity` bilangan positif yang tidak melebihi batas maksimal cabang pilihan (`BranchSessionQuotas::capacityError`, D-626). `state` opsional dan tervalidasi oleh enum. |
| `UpdateSessionRequest` | `date`, `start_time`, `end_time`, `capacity`, dan `state` opsional, aturan tipe sama dengan POST. `capacity` tidak melebihi batas maksimal cabang sesi, kecuali sama dengan kuota tersimpan sesi (D-626). Bila waktu parsial, Action memakai waktu tersimpan dalam zona cabang. |
| `UpdateDoctorLateToleranceRequest` | Saat ini `late_after_minutes` wajib, bilangan bulat 1–65535 (`UpdateDoctorLateToleranceRequest.php:21`), dan onboarding memakai rentang yang sama (`CompleteAssignmentOnboardingRequest.php:60`). Aturan yang diputuskan: nilai paling besar sepanjang jam praktik atau sesi terpanjang dokter itu dan ditolak dengan pesan yang menyebut batasnya; isian tidak dapat diubah selama dokter belum punya jadwal atau sesi; request jadwal mingguan pertama dan sesi manual pertama mewajibkan `late_after_minutes` bila toleransi dokter masih kosong, dengan batas dihitung dari jadwal atau sesi yang sedang disimpan; onboarding memakai jadwal pada permintaan yang sama ([Spec](spec.md#toleransi-pasien-terlambat)). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). |
| Request jadwal mundur (rancangan) | Menit bilangan bulat sedikitnya 1 dan paling besar sepanjang jam praktik dokter hari itu ([Spec](spec.md#jadwal-mundur)), alasan dari tiga pilihan, catatan wajib bila “Lainnya”, dan pilihan menerapkan ke sesi berikutnya dokter hari itu. Nama request dan kunci ditetapkan saat tiket. Belum ada di aplikasi. |

Empat isian kuota form petugas dibatasi batas maksimal cabang (D-626): `UpdateSessionRequest::capacity`, `StoreManualSessionRequest::capacity`, `SavePracticeScheduleRequest::default_capacity`, dan `CompleteAssignmentOnboardingRequest::practice_schedules.*.default_capacity`. Pemeriksaannya ada di `after()` tiap request lewat `BranchSessionQuotas::capacityError(cabang, kuota, nilai tersimpan)`, bukan di Action; nilai yang sama dengan nilai tersimpan (sesi, atau jadwal lewat `id`) diterima. Kuota awal dan batas maksimal cabang diubah lewat [Pengaturan sistem](../11-admin-settings/backend.md#2-formrequest). Durasi `session_duration_minutes` juga dibatasi 1–65535 di dua request jadwal dan onboarding. Aturan bisnis yang disetujui ada di [Spec §4](spec.md#4-aturan-bisnis). Aturan jam buka cabang dan batas 12 bulan untuk sesi manual belum ada di request mana pun ([Spec](spec.md#jam-buka-cabang-dan-horizon-sesi)).

Contoh badan POST `/staff/sessions` sesuai request. Angka ID hanya contoh dan harus menunjuk praktik yang berwenang. Tanggal dan jam harus berada di masa depan saat disimpan.

```json
{"doctor_id":7,"branch_id":3,"date":"2030-02-10","start_time":"09:00","end_time":"09:30","capacity":5,"state":"open"}
```

## 3. Action

- `SavePracticeSchedule` menyimpan field yang diizinkan, menormalkan jam menjadi `HH:mm:00`, memeriksa urutan jam kembali pada nilai akhir, serta menulis `create_practice_schedule` / `update_practice_schedule` pada audit `schedules`. Jadwal yang baru dibuat aktif secara bawaan. Jalur onboarding mengotorisasi konfigurasi melalui assignment. Saat ini Action tidak menyentuh sesi. Aturan yang diputuskan: saat pola berubah atau jadwal dinonaktifkan, Action membatalkan sesi kosong yang mendatang; sesi dibuat langsung saat simpan untuk pola yang berubah, jadwal baru, dan jadwal yang diaktifkan kembali; setiap pembatalan otomatis dicatat di catatan aktivitas ([Spec](spec.md#perubahan-pola-jadwal-mingguan)).
- `SaveScheduleException` menyimpan pembuat saat POST dan mempertahankannya saat PATCH. Audit `schedules` memakai `create_schedule_exception` / `update_schedule_exception`. Konflik unik di basis data dipetakan menjadi galat tanggal. Saat ini Action tidak menyentuh sesi. Aturan yang diputuskan: pengecualian yang ditambah, atau yang tanggalnya diubah, membatalkan sesi kosong hasil jadwal pada tanggal itu, dan tidak membatalkan sesi manual; pembatalannya dicatat di catatan aktivitas ([Spec](spec.md#perubahan-pola-jadwal-mingguan)).
- `GenerateSessions::handle(): int` menghimpun jadwal aktif menurut ID, dengan pengecualian cabang dimuat di awal. Untuk masing-masing tanggal lokal yang memenuhi syarat, pecah blok menjadi sesi sebesar durasi yang tersimpan dan abaikan sisa pendek. Gunakan jam lokal cabang untuk membangun interval UTC. Sesi hari ini ikut diterbitkan meski jam telah lewat atau sedang berjalan (`GenerateSessions.php:39,46,62–68`); aturan yang diputuskan hanya menerbitkan sesi yang belum mulai ([Spec](spec.md#slot-terbit-dan-penerbitan-ulang)). Sesi baru memakai `practice_schedule_id`, kuota jadwal, status Dibuka, versi 0, dan pointer kosong. `insertOrIgnore` menambah per tanggal tanpa menulis ulang sesi yang sudah ada. Jam mulai yang sama dimenangkan sesi yang sudah ada atau jadwal dengan ID terkecil. Jumlah kembali adalah insert berhasil. Lihat [cakupan bentrok](spec.md#jadwal-dan-penerbitan).
- `CreateManualSession` dan `UpdateSession` mendelegasikan ke `SaveSession`. Sesi manual memiliki `practice_schedule_id = null` dan status awal Dibuka bila tidak dikirim. Jam baru harus sesudah waktu saat ini. Jam selesai harus sesudah jam mulai. Untuk pembatas saat sesi berjalan atau selesai, lihat [Spec §5](spec.md#5-status--transisi).
- `SaveSession` memeriksa kapasitas terisi dan konflik dalam transaksi. Audit `schedules` memakai `create_manual_session` / `update_session` dan menyimpan `doctor_id`, `branch_id`, snapshot `before` dan `after`, serta `affected_appointment_ids` bila ada. Snapshot berisi dokter, cabang, sumber jadwal, awal/akhir, kapasitas, dan status. Perubahan waktu/status mengambil pendaftaran pemakai kuota dan jadwal pemberitahuan untuk akun terkait setelah commit; pasien Tidak Hadir bukan pemakai kuota sehingga tidak ikut diberi tahu (D-639, [../04-booking/spec.md §7](../04-booking/spec.md)). Pada pembatalan sesi, Action sekarang hanya mengirim `SessionChanged` kepada akun terkait dan tidak mengubah status pendaftaran. Aturan pembatalan yang disetujui ada di [Spec §4](spec.md#4-aturan-bisnis).
- Helper model `AppointmentSession::startingFromToday` mencakup sesi sejak awal hari lokal cabang. `startingToday` berbagi perhitungan dengan batas eksklusif awal hari berikutnya. Pemanggil memberi konteks tambahan, misalnya daftar pendaftaran mendatang profil petugas atau opsi sesi antrean.
- `UpdateDoctorLateTolerance` mengunci dokter, melewati simpan jika nilai sama, dan mengaudit nilai sebelum/sesudah lewat `doctor-settings` / `update_late_tolerance`. Controller memberi toast dan memakai `back()`. Aturan yang diputuskan menambah batas maksimum menurut jam praktik dan sesi dokter, dan menolak simpanan selama dokter belum punya jadwal atau sesi ([Spec](spec.md#toleransi-pasien-terlambat)). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Action jadwal mundur (rancangan; belum ada di aplikasi; nama ditetapkan saat tiket) memasang, mengubah, dan menghapus jadwal mundur pada satu sesi. Aturannya dimiliki [Spec](spec.md#jadwal-mundur): pemegang izin antrean dengan praktik yang dapat dioperasikan, hanya pada hari sesi, bukan sesi Dibatalkan, menit dalam batas jam praktik hari itu, alasan wajib dengan catatan wajib bila “Lainnya”, dan pilihan menerapkan ke sesi berikutnya dokter hari itu. Setiap perubahan menaikkan `queue_version` dan menulis baris riwayat ([Data §1](data.md#jadwal-mundur-dan-jam-mulai-praktik-sebenarnya-rancangan)). Jam mulai praktik sebenarnya diisi oleh aksi Panggil milik [Antrean](../05-queue/backend.md), bukan oleh Action ini.

### Jalur penulisan jadwal dan sesi

Tabel ini mencatat setiap jalur yang menulis atau membatalkan jadwal rutin atau sesi, pemeriksaan yang ada sekarang, dan aturan yang diputuskan untuk jalur itu. Kolom terakhir memuat penolakan atau pelewatan untuk bentrok dokter, jam buka, dan slot, tetapi hanya peringatan untuk asisten dua cabang. Rumus irisan ada di [Data §2](data.md#2-invarian). Aturan ada di [Spec §4](spec.md#4-aturan-bisnis): [bentrok sesi dokter](spec.md#jadwal-dan-penerbitan), [peringatan asisten dua cabang](spec.md#asisten-dan-sesi-di-dua-cabang), [jam buka dan horizon](spec.md#jam-buka-cabang-dan-horizon-sesi), [slot terbit](spec.md#slot-terbit-dan-penerbitan-ulang), [perubahan pola](spec.md#perubahan-pola-jadwal-mingguan), dan [geser sesi dengan pendaftar](spec.md#perubahan-sesi-dan-pasien-terdampak).

| Jalur | Path kode sekarang | Pemeriksaan sekarang | Aturan yang diputuskan berlaku |
|---|---|---|---|
| Jadwal mingguan: buat, ubah, aktifkan kembali | `PracticeScheduleController.php:51–62` → `SavePracticeScheduleRequest.php:42–72` → `SavePracticeSchedule.php:20–45` | Hanya jam selesai setelah jam mulai (`SavePracticeSchedule.php:30–32`). Tidak ada pemeriksaan irisan, tidak mengunci dokter, tidak menyentuh sesi yang sudah terbit. | Bentrok dokter per tanggal dalam masa berlaku, peringatan asisten dua cabang, jam buka cabang, lama sesi tidak melebihi blok, pembatalan sesi kosong saat pola berubah atau jadwal dinonaktifkan, pembuatan sesi langsung saat simpan (termasuk jadwal baru dan jadwal yang diaktifkan kembali), catatan aktivitas untuk setiap pembatalan, dan toleransi dokter wajib terisi pada jadwal mingguan pertama. |
| Penerbitan otomatis | `routes/console.php:14`, `GenerateSessionsCommand.php:10–20`, `GenerateSessions.php:16–71` | Hanya indeks unik `(doctor_id, starts_at)` lewat `insertOrIgnore` (`GenerateSessions.php:71`). Tanpa pemeriksaan irisan, tanpa kunci dokter, tanpa catatan sesi yang dilewati. | Bentrok dokter (lewati dan catat), jam buka (tidak diterbitkan), hanya sesi yang belum mulai, dan slot yang belum pernah terbit. Bentrok asisten dua cabang tidak melewati dan tidak menolak sesi. |
| Sesi manual | `SessionController.php:60–64` → `CreateManualSession.php:13–16` → `SaveSession.php:68–83,118–132,208–228` | Irisan sesi dokter lintas cabang, kecuali bila kandidat atau sesi lain berstatus Dibatalkan (`SaveSession.php:210–219`). Dokter dikunci pada query pertama transaksi (`SaveSession.php:71`). Pola jadwal yang belum terbit tidak dibandingkan. | Bentrok dokter termasuk terhadap pola jadwal, peringatan asisten dua cabang, jam buka cabang, tanggal paling jauh 12 bulan, dan toleransi dokter wajib terisi pada sesi manual pertama. |
| Ubah jam atau tanggal sesi, buka kembali | `SessionController.php:67–72` → `UpdateSession.php:13–16` → `SaveSession.php:106–115,126–127,203–220` | Rumus sesi manual yang sama dan mengabaikan sesi itu sendiri. Pasien yang berjalan di sesi diperiksa terhadap pendaftaran aktif lain miliknya (`EnsureNoOverlappingAppointment::handleSessionShift`, kunci pasien di `lockSession`); penugasan asisten tidak diperiksa. | Bentrok dokter, peringatan asisten dua cabang, dan jam buka cabang. |
| Penugasan baru atau terima undangan | `AcceptAssistantInvite.php:16–35`; penugasan dibuat berstatus Perlu Konfigurasi di `:56–67` | Hanya kode undangan, praktik aktif, dan penugasan ganda (`:23–27`). Sesi tidak dilihat. Penugasan dimiliki [Organisasi](../02-access-organization/spec-aturan-operasional.md#410-penugasan-asisten-dan-onboarding). | Peringatan asisten dua cabang, tampil kepada asisten yang menerima undangan. |
| Onboarding asisten | `CompleteAssignmentOnboarding.php:25–53` (penugasan menjadi Aktif di `:48`), `:55–66` menyimpan jadwal lewat `SavePracticeSchedule`; `CompleteAssignmentOnboardingRequest.php:57–72` | Hanya `after:` jam mulai pada tiap baris. Tidak ada pemeriksaan irisan antarbaris, dengan jadwal tersimpan, maupun dengan sesi manual. | Bentrok dokter, peringatan asisten dua cabang, jam buka cabang, lama sesi tidak melebihi blok, dan batas toleransi yang dihitung dari jadwal pada permintaan yang sama. |
| Pengecualian jadwal dokter: tambah atau ubah | `PracticeScheduleController.php:65–77` → `SaveScheduleExceptionRequest.php` → `SaveScheduleException.php:18–43` | Hanya keunikan tanggal per dokter dan cabang. Tidak menyentuh sesi yang sudah terbit. | Pembatalan sesi kosong hasil jadwal pada tanggal pengecualian, juga pada tanggal baru saat tanggal pengecualian diubah; sesi manual tidak dibatalkan; sesi berpasien tidak disentuh dan masuk kartu pengingat; setiap pembatalan dicatat di catatan aktivitas ([Spec](spec.md#perubahan-pola-jadwal-mingguan)). |
| Jam buka cabang: ubah jam buka mingguan atau pengecualian per tanggal | Pengaturan sudah ada dan dimiliki [Organisasi](../02-access-organization/backend.md#14-jam-buka-cabang); mengubahnya belum memengaruhi sesi apa pun | Tidak ada. | Pembatalan sesi kosong di luar jam buka baru dan pencatatan setiap pembatalan di catatan aktivitas; sesi berpasien tidak disentuh dan masuk kartu pengingat; pengecualian boleh diubah atau dihapus selama tanggal belum lewat ([Spec](spec.md#jam-buka-cabang-dan-horizon-sesi)). |
| Jadwal mundur sesi: pasang, ubah, hapus | Belum ada | Tidak ada. | Hanya pada hari sesi, bukan sesi Dibatalkan, dan hanya bila sesi punya pendaftaran Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa; izin antrean dan praktik yang dapat dioperasikan; menit dalam batas jam praktik hari itu; riwayat dan `queue_version`; opsi menerapkan ke sesi berikutnya dokter hari itu ([Spec](spec.md#jadwal-mundur)). |
| Seeder uji `NearNowScheduleSeeder` | `NearNowScheduleSeeder.php:84–133`, `NearNowSessions.php:17–23,41–56,65–75`, `NearNowVisitHistory.php:53–65` | Irisan sesi dokter pada semua cabang dan status (`NearNowSessions.php:17–23`). Tanpa jam buka dan tanpa asisten. Pasien uji dipilih dari kumpulan bersama tanpa pemeriksaan irisan pendaftaran pasien yang sama antardokter. | Aturan bentrok dokter dan jam buka cabang di atas, serta aturan satu pasien satu waktu milik [Pendaftaran](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan), dibuktikan test ([Data §5](data.md#5-seederfactory-terkait)). |

Jalur berikut tidak menulis jadwal atau sesi, tetapi mengubah kandidat penerbitan otomatis berikutnya sehingga efeknya lewat baris penerbitan otomatis: pengaktifan praktik atau dokter (`UpdateDoctorBranchStatus.php`, `UpdateDoctorBranches.php`, `UpdateDoctorStatus.php`), serta zona dan status cabang (`UpdateBranch.php`). Semuanya dimiliki [Organisasi](../02-access-organization/backend.md).

## 4. Policy & otorisasi

- `PracticeSchedulePolicy`, `ScheduleExceptionPolicy`, dan `AppointmentSessionPolicy` memakai `schedules.manage`. Gate pada daftar dan request memeriksa izin. Action mengotorisasi model dan pasangan yang hendak disimpan. Tanpa izin menghasilkan 403. Model atau pasangan di luar lingkup menghasilkan 404.
- Dokter yang aktif dapat mengelola praktiknya yang aktif. Asisten harus memiliki penugasan aktif pada pasangan tersebut. Admin cabang dengan izin dapat mengelola pasangan praktik aktif pada cabangnya. Superadmin dengan izin dapat memulihkan praktik nonaktif. `DoctorBranch::scopeOperableBy` menyaring daftar dan pilihan. `User::canOperatePractice` memeriksa pasangan untuk mutasi.
- `PracticeSchedulePolicy::configureOnboarding` memeriksa `viewOnboarding`, asisten pemilik penugasan berstatus `PendingConfiguration`, serta kecocokan dokter dan cabang.
- `DoctorPolicy::updateLateTolerance` memerlukan `schedules.manage`. Superadmin berizin, dokter aktif pemilik profil dan pengguna berizin dengan praktik dokter dalam lingkupnya dapat menyimpan (`DoctorPolicy.php:68–88`). Aturan hak ini tidak berubah.
- Hak memasang jadwal mundur sama dengan hak menjalankan antrean praktik itu: izin `queue.manage` dan praktik yang dapat dioperasikan pengguna, dengan dokter yang aktif kecuali bagi Superadmin (`AppointmentSessionPolicy.php:44–52`, `AppointmentPolicy.php:117–127`). Admin cabang boleh memasang, mengubah, dan menghapus hanya di cabangnya ([Organisasi §4.2](../02-access-organization/spec.md#42-matriks-hak-akses)). Policy khusus jadwal mundur belum ada; bentuknya ditetapkan saat tiket.
- `PublicScheduleRequest` memilih cabang/dokter aktif dan tidak membutuhkan izin staf. Lihat [aturan privasi](../../04-security-privacy.md#privasi) untuk data umum.

## 5. Resource & props Inertia

### Jadwal staf

- `staff/schedules/index` menerima `practiceSchedules`, `scheduleExceptions`, `filters: {q}`, `doctors` dan `branchQuotas: [{branch_id, initial_capacity, max_capacity}]` (cabang praktik yang dapat dioperasikan pengguna, urut `branch_id`, dari `BranchSessionQuotas::forBranches`; D-626). Dua daftar berformat paginator `{data, links, meta}`. Urutan jadwal `day_of_week, start_time, id`. Urutan pengecualian `date, id`.
- `PracticeScheduleResource`: `id, doctor_id, branch_id, day_of_week, start_time, end_time, session_duration_minutes, default_capacity, is_active`. Jam berupa `HH:mm`. `ScheduleExceptionResource`: `id, doctor_id, branch_id, date, reason`.
- `ScheduleDoctorResource`: `id, display_name, branches [{id, name, timezone}], late_after_minutes, late_tolerance_applies_to_other_branches, late_tolerance_last_change`. Nama dan ID cabang luar lingkup tidak dibawa oleh flag lintas cabang. Perubahan terakhir bernilai null atau `{causer_name, changed_at}`. Nama pelaku dapat null. Waktu ISO UTC, diambil dari audit terbaru menurut `created_at` lalu `id`. Aturan yang diputuskan membutuhkan props tambahan untuk menonaktifkan isian selama dokter belum punya jadwal atau sesi dan untuk menampilkan batas maksimum; bentuknya ditetapkan saat tiket. Props jadwal mundur untuk halaman antrean, pasien, dan layar umum dimiliki [Antrean](../05-queue/backend.md#5-resource--props-inertia).

### Sesi staf

- `staff/sessions/index` menerima `sessions` berpaginasi, `doctors` dari `SessionDoctorResource` dengan cabang dalam lingkup (urut `doctor_id`, lalu `branch_id`), `filters: {date, doctor_id, branch_id, q}`, `branchQuotas` (bentuk dan sumber sama dengan `staff/schedules/index`) dan `sessionStates [{value, label}]` dari enum. Untuk opsi sesi walk-in dan profil petugas, lihat [Pendaftaran](../04-booking/backend.md) serta [Akun](../01-auth-account/backend.md).
- Urutan bawaan `starts_at, id`. `sort` menerima `date`, `doctor`, `branch`. `direction` menerima `asc` / `desc`. Seri kembali ke urutan bawaan. Paginasi membawa query filter.
- `SessionResource` mengirim `id, doctor_id, branch_id, starts_at, ends_at, branch_timezone, capacity, filled_capacity, remaining_capacity, state, state_label, affected_appointments`; `affected_appointments` urut `id` naik. Waktu berupa ISO UTC. `filled_capacity` dihitung dengan `withCount`.
- Untuk sesi pada halaman, `SessionController::loadAffectedAppointments` menggabungkan ID dari audit `update_session`, menghapus duplikat, lalu memuat pendaftaran yang masih memakai kuota (tanpa Tidak Hadir, D-639) dan masih terkait sesi tersebut, urut ID. `AffectedAppointmentResource` mengirim `id, reference_number, patient_id, patient_name, status, status_label`. HP dan penanda “tanpa akun” belum dikirim. Daftar bukan salinan utuh setiap pendaftaran yang pernah terdampak. [Aturan yang disetujui](spec.md#perubahan-sesi-dan-pasien-terdampak)

### Jadwal publik

- `PublicScheduleResource` mengirim `branches [{id, name, timezone}]` urut `id`, `doctors [{id, display_name, remaining_capacity}]` urut `id`, `filters {branch_id, doctor_id, date}`, `bookingWindow {min_date, max_date, branch_timezone, horizon_months}`, `dates [{date, has_sessions, remaining_capacity}]`, `sessions` dan `server_time`.
- `AppointmentSession::scopeForBookingWindow` mengambil sesi cabang dan dokter yang sesuai dalam satu SELECT agregat untuk kapasitas terisi, urut awal lalu ID. Ringkasan dokter menjumlah pada tanggal terpilih. Ringkasan tanggal mencakup seluruh horizon bagi dokter terpilih. Keduanya menjumlah sesi Dibuka yang belum selesai. Status sesi lain tetap dapat tampil dalam `sessions` hari terpilih.
- Penanda penuh dan bisa dipesan per sesi: `is_full = remaining_capacity <= 0`; `can_book = state Open && !is_finished && remaining_capacity > 0`. Sesi yang sedang berjalan tetap bisa dipesan selama `now < ends_at` (BOOK-12). Sisa tidak dijepit ke 0 ([Kuota](spec.md#kuota)).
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
- Saat ini `MarkLateAppointmentsCommand` dan `CancelUndecidedAppointmentsCommand` dijadwalkan tiap menit. Evaluasi keterlambatan dimiliki [Antrean](../05-queue/backend.md). Pembatalan pendaftaran yang belum diputuskan saat sesi selesai dimiliki [Pendaftaran](../04-booking/backend.md). Rumus Terlambat yang memakai menit jadwal mundur dimiliki Antrean. Kapan jadwal mundur hilang sendiri adalah aturan [Spec](spec.md#jadwal-mundur); apakah itu dihitung saat dibaca atau lewat perintah terjadwal ditetapkan saat tiket.

## 7. Kode galat & pesan

- Validasi dikembalikan pada field. Pada permintaan JSON Laravel memberi 422. Pada formulir Inertia galat muncul lewat redirect dan error bag. ID yang tidak tersedia atau di luar lingkup memberi 404. Tamu pada rute staf diarahkan ke login pada permintaan web.
- `end_time` memakai “Jam selesai harus setelah jam mulai.” pada jadwal rutin, onboarding, dan sesi. Onboarding mengembalikan galat di `practice_schedules.{index}.end_time`. Pengecualian ganda memakai “Tanggal sudah dipakai.” dari `validation.unique` untuk `date`.
- `start_time`: “Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.” atau “Dokter sudah memiliki sesi pada jam mulai ini. Silakan pilih jam lain.”.
- `capacity`: “Kuota tidak boleh kurang dari :count pendaftar yang memakai kuota.”. Di atas batas maksimal cabang (sesi manual, ubah sesi, jadwal rutin `default_capacity`, dan onboarding `practice_schedules.{index}.default_capacity`): “Kuota maksimal :max pasien per sesi di cabang ini.” (`lang/id/sessions.php` `capacity_above_branch_max`, D-626). Pesan validasi tabel kuota Pengaturan sistem ada di [domain 11](../11-admin-settings/backend.md#2-formrequest).
- Perilaku saat ini juga memakai “Sesi harus dimulai di masa depan.”, “Jam sesi yang sudah dimulai tidak dapat diubah.”, dan “Sesi yang sudah selesai tidak dapat diubah.” pada field waktu atau status.
- Aturan yang diputuskan menolak simpanan dengan pesan baru yang belum ditulis: toleransi melebihi batas jam praktik (pesan menyebut batas, mis. 181 menit untuk blok 09.00–12.00; field `late_after_minutes`), toleransi kosong pada jadwal mingguan pertama atau sesi manual pertama, toleransi diubah selama dokter belum punya jadwal atau sesi, jadwal mundur di luar hari sesi atau pada sesi Dibatalkan, menit jadwal mundur kurang dari 1 atau melebihi jam praktik hari itu, dan catatan kosong saat alasan “Lainnya”. Teksnya ditetapkan saat tiket dan ditulis di [teks UI](../../design/05-ux-writing.md). Pesan geser sesi yang membuat pasien beririsan (`sessions.patient_overlap`, kunci `start_time`) sudah diterapkan: [spec](spec.md#perubahan-sesi-dan-pasien-terdampak).
- Aturan yang diputuskan menolak simpanan dengan pesan baru yang belum ditulis: pembatalan sesi yang masih punya pendaftaran Sedang Diperiksa (pesan menyebut pasien yang harus ditandai Selesai dulu; field `state`; saat ini hanya pembatalan sesi berjalan yang ditolak, `SaveSession.php:144–146`), jam di luar jam buka cabang, cabang yang belum diatur jam bukanya (sesi baru ditolak), tanggal sesi manual lebih dari 12 bulan, dan zona cabang yang terkunci (milik [Organisasi](../02-access-organization/backend.md)). Teksnya ditetapkan saat tiket dan ditulis di [teks UI](../../design/05-ux-writing.md).
- Bentrok asisten dua cabang bukan galat dan tidak menolak simpanan. Simpanan berhasil dan yang menyimpan melihat peringatan, contohnya “Asisten X juga bertugas untuk dokter Y di cabang Z pada jam ini”. Teks dan cara menampilkannya ditetapkan saat tiket dan ditulis di [teks UI](../../design/05-ux-writing.md).
- Di jadwal publik, tanggal di luar rentang memakai `validation.after_or_equal` / `validation.before_or_equal`. Cabang atau dokter yang tidak ada dalam pilihan aktif menghasilkan 404.

## 8. Path kode

| Topik | Path |
|---|---|
| Rute, controller, Action | `routes/{staff,web,console}.php`, `app/Http/Controllers/{PublicScheduleController,Staff/PracticeScheduleController,Staff/SessionController,Staff/DoctorSettingController}.php`, `app/Actions/Schedules/` |
| Waktu dan query | `app/Support/ClinicClock.php`, `app/Models/AppointmentSession.php`, `app/Support/{ListSearch,ListPagination,ListSort}.php` |
| Scope tanggal yang dipakai pemanggil lintas domain | `AppointmentSession::startingFromToday` mencakup awal hari lokal cabang ke depan. `startingToday` mempunyai batas eksklusif awal hari berikutnya. Pemanggil seperti [profil petugas](../01-auth-account/backend.md), [dashboard dan walk-in](../04-booking/backend.md), dan [kalender](../08-assistant-calendar/backend.md) memiliki konteks sendiri. |
| Kelayakan praktik / persetujuan | `AppointmentSession::hasActivePractice` dan `isOpenForApproval` dipakai [Pendaftaran](../04-booking/backend.md). |
| Jalur tulis jadwal dan sesi | Daftar lengkap di [§3](#jalur-penulisan-jadwal-dan-sesi). |
| Zona dan jam buka cabang | `app/Actions/Admin/UpdateBranch.php`, `app/Http/Requests/Admin/UpdateBranchRequest.php`, dimiliki [Organisasi](../02-access-organization/backend.md). |
| Bahasa | `lang/id/{schedules,sessions,doctor-settings,system-settings,validation}.php` |
