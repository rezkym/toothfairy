# M4 — Pendaftaran (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M4 (PRD tahap D). Requirement milestone: BOOK-01..19, AUTH-06, AUTH-08, AUTH-09, AUTH-12, AUTH-18 (perubahan oleh petugas, T4.10), AUTH-19, LIVE-01 (notifikasi pendaftaran). Aturan umum dan format: [`README.md`](README.md).

Catatan urutan:

- **MT-T4.1-01** (migration `appointments`) dikerjakan lebih awal: setelah MT-T2.6-02 (sesudah T3.1), **sebelum MT-T3.2-01** [D-29, D-34]. MT-T4.1-02 tetap di awal M4.
- Tombol batal/tarik (T4.6) dan ubah jadwal (T4.7) pasien berada di halaman `patient/appointments/show` yang dibuat di T4.9. Karena itu bagian tampilan T4.6 dan T4.7 (**MT-T4.6-02, MT-T4.6-03, MT-T4.7-02**) dikerjakan setelah MT-T4.9-02 [D-29].
- Tiket baru **T4.10** (halaman `staff/patients/index` & `staff/patients/show`, ubah identitas oleh petugas) dikerjakan **sebelum T4.8** [D-28, D-29].
- Urutan lengkap ada di indeks README.
- Semua perubahan kuota/antrean wajib mengunci baris sesi ([`05-backend-schema.md`](../05-backend-schema.md) §5.1).

---

### MT-T4.1-01 — Migration `appointments`, `appointment_events`, FK `current_appointment_id`

- **Tiket induk:** T4.1
- **Requirement / TC:** BOOK-02, BOOK-05, QUEUE-10; DL-09, DL-10; D-29, D-34 (dikerjakan sebelum MT-T3.2-01)
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.4, §4.5, §4.11; [`04-erd.md`](../04-erd.md) §2; [`08-testing.md`](../08-testing.md) §2.3 (`AppointmentFactory::pendingApproval()`, `->registered()`, `->late()`)
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration `create_appointments_table` (unique `reference_number`, unique `(appointment_session_id, queue_number)`, index sesuai schema), `create_appointment_events_table` (tanpa timestamps), lalu `add_current_appointment_foreign_key_to_appointment_sessions_table` (`nullOnDelete`).
  3. Model `Appointment` (relasi `session()`, scope `consumingCapacity`), `AppointmentEvent`; cast enum; factory + state 08 §2.3.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{Appointment,AppointmentEvent}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T3.1-01, MT-T2.6-02
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T4.1-02 — `RecordAppointmentEvent` dan nomor referensi `BK-YYYYMMDD-NNNN`

- **Tiket induk:** T4.1
- **Requirement / TC:** BOOK-06, QUEUE-10; PRD §6.6B
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) B4 (aturan `RecordAppointmentEvent`); [`11-glossary.md`](../11-glossary.md) §8; [`05-backend-schema.md`](../05-backend-schema.md) §4.6 (key `appointment_reference:YYYYMMDD`), §5.2
- **Pekerjaan:**
  1. Tulis test: `statusChanged()` dan `reordered()` menulis `appointment_events` (actor `null` = sistem); referensi memakai tanggal sesi (zona cabang) + urut per tanggal, bertambah digit bila > 9.999.
  2. Buat `App\Actions\Appointments\RecordAppointmentEvent` dan pembuatan referensi lewat `ReserveNextNumber`.
- **File boleh diubah/dibuat:** `app/Actions/Appointments/RecordAppointmentEvent.php`, Action/helper referensi di `app/Actions/Appointments/`, test terkait
- **Bergantung pada:** MT-T3.6-01, MT-T4.1-01
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau.
- **Blokir:** Siap

### MT-T4.2-01 — Action `CreateOnlineAppointment` + test Feature

- **Tiket induk:** T4.2
- **Requirement / TC:** BOOK-02..04, BOOK-12..15, BOOK-19; TC-02, TC-03 (ganda), TC-39, TC-40, TC-46
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.1 (urutan validasi); [`05-backend-schema.md`](../05-backend-schema.md) §5.1; [`06-code-style.md`](../06-code-style.md) A6, B4; [`08-testing.md`](../08-testing.md) §3 (contoh test), §4 baris TC-02, TC-03, TC-39, TC-40, TC-46
- **Pekerjaan:**
  1. Tulis `tests/Feature/Appointments/CreateOnlineAppointmentTest.php` (TC-02, TC-03 bagian ganda, TC-40, TC-46) dan `tests/Feature/Appointments/FamilyBookingTest.php` (TC-39).
  2. Buat Action dalam `DB::transaction` (penguncian baris sesi `lockForUpdate` ditambahkan di MT-T4.2-02 setelah test konkurensinya merah [D-36]), validasi urut §5.1 (pasien milik akun, sesi `open` dan `now < ends_at`, ≤ 12 bulan, belum terdaftar, kuota), insert `pending_approval` + referensi + event, `queue_version + 1`. Pelanggaran = `ValidationException` 422 [DL-35].
- **File boleh diubah/dibuat:** `app/Actions/Appointments/CreateOnlineAppointment.php`, test terkait
- **Bergantung pada:** MT-T4.1-02
- **Bukti selesai:** test sempat merah lalu hijau; test di atas lulus; F2 hijau.
- **Blokir:** Siap

### MT-T4.2-02 — Test konkurensi booking paralel (TC-17, TC-18) + kunci sesi

- **Tiket induk:** T4.2
- **Requirement / TC:** BOOK-03, BOOK-04; TC-17, TC-18; NFR-05; D-36
- **Baca dulu:** [`08-testing.md`](../08-testing.md) §0, §2.2, §4 baris TC-17, TC-18, §6; [`05-backend-schema.md`](../05-backend-schema.md) §5.1
- **Pekerjaan:**
  1. Buat `tests/Support/attempt-booking.php <sessionId> <patientId>` yang mem-bootstrap Laravel (env testing) dan memanggil Action yang sama.
  2. Tulis `tests/Concurrency/ParallelBookingTest.php` (`DatabaseTruncation` + `Process::pool`): puluhan request ke satu slot tersisa → satu berhasil; dua request pasien sama → maksimal satu aktif. Jalankan → harus merah karena Action belum mengunci sesi (bila kebetulan hijau, naikkan jumlah proses paralel dan laporkan).
  3. Tambahkan `lockForUpdate` pada baris sesi di `CreateOnlineAppointment` sesuai schema §5.1 sampai test hijau; `CreateOnlineAppointmentTest` tetap hijau.
- **File boleh diubah/dibuat:** `tests/Support/attempt-booking.php`, `tests/Concurrency/ParallelBookingTest.php`, `app/Actions/Appointments/CreateOnlineAppointment.php`
- **Bergantung pada:** MT-T4.2-01
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan test --testsuite=Concurrency` hijau (TC-17, TC-18); F2 hijau.
- **Blokir:** Siap

### MT-T4.2-03 — Route, controller, FormRequest, Policy, dan props halaman booking

- **Tiket induk:** T4.2
- **Requirement / TC:** BOOK-01, BOOK-11, BOOK-19
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) B2, B3, B5, B9; [`03-system-design.md`](../03-system-design.md) §2.2 (`Patient/BookingController`, `Patient/AppointmentController`), §3; [`design/05-booking-flow.md`](../design/05-booking-flow.md) §3.3 (paragraf sumber data)
- **Pekerjaan:**
  1. Tulis test Feature lebih dulu [08 §0]: route & akses (role/permission, scope → 403/404), props Inertia (`assertInertia`: komponen + key props sesuai `design/06` dan `03-system-design.md`), Resource tanpa kolom sensitif [DL-32]. Jalankan → merah.
  2. Route `patient.appointments.store`, `StoreOnlineAppointmentRequest` (contoh 06 B5), Policy `create` (`appointments.book-own` + `ownsPatient`).
  3. Controller halaman booking mengirim props (anggota keluarga, dokter/cabang, sesi per tanggal) lewat Resource.
  4. Tentukan bentuk props daftar sesi [VERIFIKASI design/05 §3.3] dan catat di `03-system-design.md`.
- **File boleh diubah/dibuat:** `routes/web.php`, `app/Http/Controllers/Patient/{BookingController,AppointmentController}.php`, `app/Http/Requests/Patient/StoreOnlineAppointmentRequest.php`, `app/Policies/AppointmentPolicy.php`, `app/Http/Resources/*`, `03-system-design.md`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.2-02
- **Bukti selesai:** test sempat merah lalu hijau; test HTTP (gaya contoh 08 §3) lulus; F2 hijau.
- **Blokir:** Siap

### MT-T4.2-04 — Halaman `patient/booking/create`: dua panel, alert masalah, checklist

- **Tiket induk:** T4.2
- **Requirement / TC:** BOOK-01, BOOK-11, BOOK-14, BOOK-19; D-15, DL-50
- **Baca dulu:** [`design/05-booking-flow.md`](../design/05-booking-flow.md) §1, §2, §3.4, §4, §7, §9; [`design/06-screens.md`](../design/06-screens.md) §3 baris `patient/booking/create`; [`design/04-components.md`](../design/04-components.md) §4, §11
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Halaman varian pasien: panel kiri `session-picker`, panel kanan "Detail pendaftaran" (select anggota keluarga, ringkasan, alert, `booking-checklist`, tombol "Daftar" dengan alasan nonaktif terlihat).
  3. Tampilkan masalah dari 422 server di tempat yang sama (tabel design/05 §4); gagal jaringan = toast error, isian tetap.
  4. Tata letak ponsel design/05 §7 (tombol menempel di bawah).
- **File boleh diubah/dibuat:** `resources/js/pages/patient/booking/create.tsx`, `resources/js/components/booking/booking-checklist.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.2-03
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.2-05 — Sheet sukses `booking-summary-sheet` + browser test alur booking

- **Tiket induk:** T4.2
- **Requirement / TC:** BOOK-06, BOOK-14; TC-01 (alur); LIVE-04
- **Baca dulu:** [`design/05-booking-flow.md`](../design/05-booking-flow.md) §5, §9; [`design/04-components.md`](../design/04-components.md) §8.2; [`08-testing.md`](../08-testing.md) §4 baris TC-01, §5A (baris keyboard)
- **Pekerjaan:**
  1. Tulis `tests/Browser/PatientBookingFlowTest.php` (TC-01 alur): alur pilih dokter → sesi → konfirmasi; skenario keyboard saja dengan fokus terlihat. Perluas `tests/Browser/ResponsiveLayoutTest.php` dengan halaman booking (390/768/1440px tanpa scroll horizontal) [D-36]. Jalankan → pastikan merah sebelum mengubah tampilan [08 §0].
  2. `components/booking/booking-summary-sheet` varian pasien ("Pendaftaran terkirim", badge Menunggu Persetujuan, tanpa nomor antrean); tanpa toast saat sheet terbuka; fokus ke judul sheet lalu kembali ke tombol "Daftar".
  3. Sisa kuota kartu terpilih diperbarui dari respons server.
- **File boleh diubah/dibuat:** `resources/js/components/booking/booking-summary-sheet.tsx`, `resources/js/pages/patient/booking/create.tsx`, `tests/Browser/PatientBookingFlowTest.php`, `tests/Browser/ResponsiveLayoutTest.php`
- **Bergantung pada:** MT-T4.2-04
- **Bukti selesai:** test sempat merah lalu hijau; `PatientBookingFlowTest` (TC-01 alur) dan `ResponsiveLayoutTest` lulus; F2 hijau; cek UI standar (README). Durasi ≤ 4 menit (TC-01) diukur saat UAT, bukan di sini.
- **Blokir:** Siap

### MT-T4.3-01 — Approve & reject pendaftaran + notifikasi

- **Tiket induk:** T4.3
- **Requirement / TC:** BOOK-14, BOOK-15, BOOK-16 (bagian setujui saat sesi berjalan), LIVE-01; TC-41, TC-42 (bagian setujui), TC-50 (bagian persetujuan) [D-36]
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) B3, B4 (contoh `ApproveAppointment`); [`03-system-design.md`](../03-system-design.md) §5.1, §9 (`AppointmentApproved`, `AppointmentRejected`); [`05-backend-schema.md`](../05-backend-schema.md) §4.4, §5.2; [`08-testing.md`](../08-testing.md) §0, §4 baris TC-41, TC-42, TC-50
- **Pekerjaan:**
  1. Tulis `tests/Feature/Appointments/ApproveAppointmentTest.php` (nomor antrean `max + 1`, `sort_order`, `approved_at`, masih bisa disetujui saat sesi berjalan) dan `RejectAppointmentTest.php` (alasan, kuota kembali tepat satu kali, notifikasi ke pemilik akun); di luar scope 403. Tambah bagian persetujuan ke `tests/Feature/Access/DoctorWithoutAssistantTest.php` (TC-50: dokter tanpa asisten menyetujui & menolak pendaftaran praktiknya) [D-36]. Jalankan → merah.
  2. Buat Action `ApproveAppointment` (contoh 06 B4), `RejectAppointment`; `AppointmentApprovalController`; notifikasi setelah commit, menyebut nama pasien, tanpa isi klinis.
  3. Bagian "bila reschedule: booking lama → cancelled" (03 §5.1) ditambahkan di MT-T4.7-01.
- **File boleh diubah/dibuat:** `app/Actions/Appointments/{ApproveAppointment,RejectAppointment}.php`, `app/Http/Controllers/Staff/AppointmentApprovalController.php`, `app/Http/Requests/Staff/*`, `app/Notifications/{AppointmentApproved,AppointmentRejected}.php`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T4.2-05
- **Bukti selesai:** test sempat merah lalu hijau; TC-41, bagian setujui TC-42, dan bagian persetujuan TC-50 lulus; F2 hijau.
- **Blokir:** Siap (tabel `notifications` harus sudah ada — lihat MT-T3.4-01)

### MT-T4.3-02 — Halaman `staff/approvals/index` + sheet detail + dialog tolak

- **Tiket induk:** T4.3
- **Requirement / TC:** BOOK-14, BOOK-17
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/approvals/index`; [`design/04-components.md`](../design/04-components.md) §7.1, §8.1, §8.2, §9.4; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §2, §4
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Filter (dokter, cabang, tanggal); grup "Sesi hari ini/berjalan" di atas; tabel; klik baris → sheet detail; "Setujui" (utama di sheet) + "Tolak" (outline merah → dialog alasan).
  3. Setujui → toast success menyebut nomor antrean dan nama pasien; state kosong sesuai design/06.
  4. Hitungan "Persetujuan N" di item sidebar (badge neutral, design/03 §2.1).
- **File boleh diubah/dibuat:** `resources/js/pages/staff/approvals/index.tsx`, komponen terkait, layout menu, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.3-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.3-03 — Pengingat pendaftaran menunggu di `staff/dashboard`

- **Tiket induk:** T4.3
- **Requirement / TC:** BOOK-17
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/dashboard` butir (1); [`03-system-design.md`](../03-system-design.md) §9 (baris `PendingApprovalsReminder`: kartu dashboard, bukan notifikasi)
- **Pekerjaan:**
  1. Tulis test Feature: jumlah pendaftaran menunggu untuk sesi hari ini/berjalan dalam scope petugas terkirim ke props. Tambah juga Browser test (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk elemen tampilan yang ditambah microtask ini sesuai `design/06` (teks, tombol, dialog, keyboard) [08 §0].
  2. Alert warning "N pendaftaran menunggu untuk sesi hari ini" + tombol "Tinjau" di `staff/dashboard`.
  3. Isi lain `staff/dashboard` (kartu angka, sesi hari ini, dokter & cabang) dikerjakan di T5.7 (MT-T5.7-01/02) [D-28] — **jangan dikerjakan di sini**.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/DashboardController.php`, `resources/js/pages/staff/dashboard.tsx`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T4.3-02
- **Bukti selesai:** test sempat merah lalu hijau; test BOOK-17 lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.4-01 — `CancelUndecidedAppointments` + command tiap menit

- **Tiket induk:** T4.4
- **Requirement / TC:** BOOK-16; TC-42 (bagian otomatis batal)
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §6 (baris `app:cancel-undecided-appointments`); [`03-system-design.md`](../03-system-design.md) §9 (`AppointmentCancelledBySystem`); [`05-backend-schema.md`](../05-backend-schema.md) §4.4 (`cancelled_by_user_id = null`); [`08-testing.md`](../08-testing.md) §4 baris TC-42
- **Pekerjaan:**
  1. Tulis `tests/Feature/Appointments/CancelUndecidedAppointmentsTest.php`: `pending_approval` pada sesi yang `ends_at` lewat → `cancelled` (aktor sistem), event tercatat, kuota kembali, pemilik akun diberi notifikasi; sesi belum selesai tidak disentuh.
  2. Buat Action, `CancelUndecidedAppointmentsCommand`, jadwal tiap menit di `routes/console.php`, notifikasi `AppointmentCancelledBySystem`.
- **File boleh diubah/dibuat:** `app/Actions/Appointments/CancelUndecidedAppointments.php`, `app/Console/Commands/CancelUndecidedAppointmentsCommand.php`, `app/Notifications/AppointmentCancelledBySystem.php`, `routes/console.php`, test terkait
- **Bergantung pada:** MT-T4.3-03
- **Bukti selesai:** test sempat merah lalu hijau; TC-42 lulus; `php artisan schedule:list` memuat command tiap menit; F2 hijau.
- **Blokir:** Siap

### MT-T4.5-01 — Action `CreateStaffAppointment` + sesi alternatif

- **Tiket induk:** T4.5
- **Requirement / TC:** BOOK-02, BOOK-18, AUTH-08; TC-10, TC-45, TC-54; DL-42
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.1 (paragraf petugas); [`01-prd.md`](../01-prd.md) §5.2; [`08-testing.md`](../08-testing.md) §4 baris TC-10, TC-45, TC-54
- **Pekerjaan:**
  1. Tulis `tests/Feature/Appointments/CreateStaffAppointmentTest.php`: langsung `registered` + nomor antrean dalam transaksi yang sama (TC-54); pasien tanpa akun masuk kuota yang sama (TC-10); kuota penuh → ditolak + daftar maks 5 sesi alternatif terdekat, dokter & cabang sama, masih ada kuota (TC-45).
  2. Buat Action `CreateStaffAppointment` (source `offline`, `approved_by_user_id` = pembuat).
- **File boleh diubah/dibuat:** `app/Actions/Appointments/CreateStaffAppointment.php`, test terkait
- **Bergantung pada:** MT-T4.4-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-10, TC-45, TC-54 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T4.5-02 — Akun sementara, pasien offline, tambah anggota ke akun yang ada (petugas)

- **Tiket induk:** T4.5
- **Requirement / TC:** AUTH-06, AUTH-08, AUTH-09; TC-08 (lengkap); D-35, D-36
- **Baca dulu:** [`07-security.md`](../07-security.md) §2.1 (butir 1, 4, 5); [`01-prd.md`](../01-prd.md) §5.2 butir 3; [`03-system-design.md`](../03-system-design.md) §2.2 (`CreateTemporaryAccount`, `CreatePatient`, `AddFamilyMember`); [`08-testing.md`](../08-testing.md) §4 baris TC-08
- **Pekerjaan:**
  1. Tulis `tests/Feature/Patients/CreateTemporaryAccountTest.php`: password `12345678` tersimpan hash, `must_change_password = true`, nilai diambil dari konstanta tunggal `App\Support\TemporaryPassword::VALUE` (MT-T1.7-01) — `CreateTemporaryAccount` tidak punya salinan nilai sendiri [D-36], tidak muncul di log/respons; audit `auth` dengan aktor petugas; pasien offline wajib nama + HP; tambah anggota ke akun yang ada tidak mengubah password.
  2. Buat/lengkapi Action `CreateTemporaryAccount`, `CreatePatient` (offline), `AddFamilyMember` (jalur petugas).
- **File boleh diubah/dibuat:** `app/Actions/Patients/*`, test terkait
- **Bergantung pada:** MT-T4.5-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-08 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T4.5-03 — `WalkInController`: cari pasien/akun, route, FormRequest, Policy

- **Tiket induk:** T4.5
- **Requirement / TC:** AUTH-08, BOOK-18; ACCESS-07
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (`Staff/WalkInController`); [`design/05-booking-flow.md`](../design/05-booking-flow.md) §1 (pencarian nama, HP, No. RM, NIK; dokter/cabang dalam scope); [`06-code-style.md`](../06-code-style.md) B2–B6, B9
- **Pekerjaan:**
  1. Tulis test Feature: pencarian pasien (nama, HP, No. RM, NIK) dalam scope; dokter/cabang hanya dalam scope petugas; store memanggil Action T4.5-01/02.
  2. Buat controller, route `staff.*`, FormRequest, Policy (`appointments.manage`, `patients.manage` + `canOperatePractice`), Resource.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/WalkInController.php`, `app/Http/Requests/Staff/*`, `app/Policies/*`, `app/Http/Resources/*`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T4.5-02
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau.
- **Blokir:** Siap

### MT-T4.5-04 — Halaman `staff/walk-in/create` (varian petugas)

- **Tiket induk:** T4.5
- **Requirement / TC:** BOOK-18; PRD §11.2 Pendaftaran walk-in; D-15
- **Baca dulu:** [`design/05-booking-flow.md`](../design/05-booking-flow.md) §1, §3.4, §4, §5, §7; [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/walk-in/create`; [`07-security.md`](../07-security.md) §2.1 butir 5
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Varian petugas: kolom cari + hasil + tombol "Pasien baru" (buat akun sementara / tanpa akun / tambah ke akun keluarga); checkbox wajib "Identitas pasien sudah dicek"; tombol "Daftarkan pasien".
  3. Kuota penuh → alert + tombol sesi alternatif; sheet sukses varian petugas (badge Terdaftar, nomor antrean, daftar antrean sesi dengan baris baru disorot).
  4. Setelah membuat akun sementara tampilkan pesan "Minta pasien login dan mengganti password sekarang di klinik."
- **File boleh diubah/dibuat:** `resources/js/pages/staff/walk-in/create.tsx`, komponen `components/booking/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.5-03
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.6-01 — Pembatalan: tarik pending, batal ≤ cutoff, override petugas (backend)

- **Tiket induk:** T4.6
- **Requirement / TC:** BOOK-07, BOOK-08, BOOK-10; TC-03 (batal), TC-19; BR-04, BR-05
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.2 (tabel kasus), §9 (`AppointmentCancelledByStaff`); [`06-code-style.md`](../06-code-style.md) A4 (contoh benar); [`07-security.md`](../07-security.md) §7 (`appointments`); [`08-testing.md`](../08-testing.md) §4 baris TC-03, TC-19
- **Pekerjaan:**
  1. Tulis `tests/Feature/Appointments/CancelAppointmentTest.php` (dataset batas waktu): tarik `pending_approval` kapan saja sebelum `ends_at`; batal `registered` tepat 60 menit diizinkan, sesudahnya ditolak; batal berulang tidak mengembalikan kuota dua kali; petugas kapan saja dengan `cancellation_reason` wajib + notifikasi; activitylog `appointments`.
  2. Buat Action `CancelAppointment` (cutoff dari `config('clinic.self_cancellation_cutoff_minutes')`) + route pasien & petugas + FormRequest + Policy.
  3. Tampilan petugas (halaman `staff/appointments/show` + tombol batal) dikerjakan di MT-T4.6-03 [D-28]; di sini cukup route/Action.
- **File boleh diubah/dibuat:** `app/Actions/Appointments/CancelAppointment.php`, `app/Notifications/AppointmentCancelledByStaff.php`, controller/request terkait, `routes/web.php`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T4.5-04
- **Bukti selesai:** test sempat merah lalu hijau; TC-03 (bagian batal), TC-19 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T4.7-01 — Reschedule pasien & petugas (backend)

- **Tiket induk:** T4.7
- **Requirement / TC:** BOOK-09, BOOK-10; TC-20; DL-30, DL-31, DL-45; OQ-05
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.1 (approve + reschedule), §5.2, §9 (`AppointmentRescheduled`); [`05-backend-schema.md`](../05-backend-schema.md) §5.1 (kunci dua sesi urut `id`); [`11-glossary.md`](../11-glossary.md) §5.1 (reschedule bukan status); [`08-testing.md`](../08-testing.md) §4 baris TC-20
- **Pekerjaan:**
  1. Tulis `tests/Feature/Appointments/RescheduleAppointmentTest.php`: pasien hanya dari `registered`; booking baru `pending_approval` + `rescheduled_from_appointment_id`; booking lama tetap sampai disetujui; ditolak → lama tidak berubah; disetujui → lama `cancelled` dengan alasan "Dipindahkan ke BK-…"; target hampir penuh → booking lama tidak hilang; petugas → baru `registered`, lama `cancelled` dalam satu transaksi.
  2. Buat Action `RescheduleAppointment`; lengkapi `ApproveAppointment` untuk kasus reschedule; notifikasi `AppointmentRescheduled`.
  3. Batas reschedule mandiri = [TERBUKA OQ-05]; pakai aturan sementara cutoff 60 menit [DL-45].
- **File boleh diubah/dibuat:** `app/Actions/Appointments/{RescheduleAppointment,ApproveAppointment}.php`, `app/Notifications/AppointmentRescheduled.php`, controller/request terkait, routes, test terkait
- **Bergantung pada:** MT-T4.6-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-20 lulus; F2 hijau.
- **Blokir:** Siap (OQ-05 memakai aturan sementara DL-45; batas final dikunci sebelum UAT reschedule)

### MT-T4.10-01 — Cari & lihat pasien (petugas) + ubah identitas pasien oleh petugas (backend)

- **Tiket induk:** T4.10
- **Requirement / TC:** AUTH-18 (perubahan oleh petugas tercatat di audit); PRD §11.2 (Catatan: cari pasien); D-28
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (`Staff/PatientController`, `UpdatePatientIdentity`), §4; [`05-backend-schema.md`](../05-backend-schema.md) §4.7; [`07-security.md`](../07-security.md) §2.2 (baris ubah identitas oleh petugas), §5, §7 (`patients`); [`11-glossary.md`](../11-glossary.md) §4 (`patients.manage`)
- **Pekerjaan:**
  1. Tulis test Feature (nama file ikuti 08 §3, folder `Feature/Patients/`): petugas dalam scope mencari pasien (nama, nomor HP, No. RM, NIK) dan membuka detail; petugas mengubah identitas opsional pasien → activitylog `patients` before/after; tanpa `patients.manage` atau di luar scope → 403/404.
  2. `Staff/PatientController` (index = pencarian, show = detail) + FormRequest + Policy + Resource (whitelist [DL-32]); aksi ubah identitas memakai Action `UpdatePatientIdentity` yang sudah ada (MT-T1.9-01) dengan pencatatan audit untuk petugas.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/PatientController.php`, `app/Actions/Patients/UpdatePatientIdentity.php`, `app/Http/Requests/Staff/*`, `app/Http/Resources/*`, `app/Policies/*`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T4.7-01
- **Bukti selesai:** test sempat merah lalu hijau; test lulus (perubahan oleh petugas tercatat di audit); F2 hijau.
- **Blokir:** Siap

### MT-T4.10-02 — Halaman `staff/patients/index` dan `staff/patients/show` (tab Ringkasan + Ubah identitas)

- **Tiket induk:** T4.10
- **Requirement / TC:** AUTH-18; PRD §11.2 Catatan & lampiran; D-28
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/patients/index`, `staff/patients/show`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §5, §7; [`design/04-components.md`](../design/04-components.md) §2, §3, §8.2
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. `staff/patients/index`: kolom cari (nama, HP, No. RM, NIK) + tabel; state belum mencari & tidak ditemukan (+ link "Daftarkan walk-in").
  3. `staff/patients/show`: header objek pasien, tab Ringkasan (kartu info identitas, kosong = "—"); menu "Lainnya" dengan "Ubah identitas" (form di sheet); tombol utama "Daftarkan ke sesi". Item menu lain ditambah di MT-T4.8-02 (pindah/tautkan) dan MT-T7.5-02 (reset password); tab Lampiran diisi MT-T6.7-03, Kontrol MT-T6.8-02, Kunjungan MT-T6.9-02 [D-36]. Tidak ada tab Odontogram [D-36].
- **File boleh diubah/dibuat:** `resources/js/pages/staff/patients/{index,show}.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.10-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.8-01 — Tautkan pasien offline ke akun & pindah pasien ke akun lain (backend)

- **Tiket induk:** T4.8
- **Requirement / TC:** AUTH-09, AUTH-12, AUTH-19; TC-52; OQ-12
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §5.1A (Q62); [`07-security.md`](../07-security.md) §2.2 (baris pindah & tautkan), §7 (`patients`); [`04-erd.md`](../04-erd.md) §4 (baris `users` → `patients`); [`08-testing.md`](../08-testing.md) §4 baris TC-52
- **Pekerjaan:**
  1. Tulis `tests/Feature/Patients/MovePatientToAccountTest.php`: No. RM & seluruh riwayat ikut; akun lama langsung kehilangan akses; akun baru melihat riwayat; permission `patients.move-account` + alasan wajib; audit before/after `account_user_id`. Tambah test tautkan: tidak otomatis berdasarkan kesamaan HP; perlu konfirmasi petugas + audit.
  2. Buat Action `MovePatientToAccount`, `LinkPatientToAccount` + route + FormRequest + Policy.
  3. Prosedur verifikasi/deduplikasi pasien offline yang mengklaim akun = [TERBUKA OQ-12]; jangan membuat auto-link.
- **File boleh diubah/dibuat:** `app/Actions/Patients/{MovePatientToAccount,LinkPatientToAccount}.php`, `app/Http/Controllers/Staff/PatientController.php`, `app/Http/Requests/Staff/*`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T4.10-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-52 lulus; test tautkan lulus; F2 hijau.
- **Blokir:** Siap (OQ-12 dikunci sebelum UAT pendaftaran offline)

### MT-T4.8-02 — Menu "Lainnya" di `staff/patients/show`: pindahkan & tautkan akun

- **Tiket induk:** T4.8
- **Requirement / TC:** AUTH-09, AUTH-19; PRD §11.2 Catatan & lampiran
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/patients/show`; [`design/04-components.md`](../design/04-components.md) §8.1
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tambah item menu "Lainnya" di halaman `staff/patients/show` (dibuat MT-T4.10-02): "Pindahkan ke akun lain" (dialog + alasan), "Tautkan ke akun".
- **File boleh diubah/dibuat:** `resources/js/pages/staff/patients/show.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.8-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap (halaman dari T4.10, D-28)

### MT-T4.9-01 — Dashboard pasien (Beranda): booking seluruh anggota keluarga

- **Tiket induk:** T4.9
- **Requirement / TC:** BOOK-06, BOOK-19; QUEUE-11; PRD §11.1 Dashboard pasien; D-36
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §3 baris `patient/dashboard`; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §6; [`07-security.md`](../07-security.md) §5 (baris akun keluarga, antrean)
- **Pekerjaan:**
  1. Tulis test Feature: props hanya berisi booking pasien dalam akun; **semua** pendaftaran mendatang terkirim (tanpa batas 5), urut tanggal; tiap baris menyebut nama pasien; booking `cancelled` tidak dihitung antrean aktif; tidak ada data pasien lain. Perluas `tests/Browser/ResponsiveLayoutTest.php` dengan Beranda pasien [D-36]. Jalankan → merah.
  2. Halaman Beranda: sapaan nama pemilik akun (tanpa emoji), "Pendaftaran mendatang" (semua pendaftaran mendatang, **tanpa** link "Lihat semua" [D-36]), tombol "Daftar ke dokter", state kosong. Kartu "Antrean hari ini" ter-poll dipasang di T5.5; kartu "Kontrol berikutnya" di T6.8.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Patient/DashboardController.php`, `app/Http/Resources/*`, `resources/js/pages/patient/dashboard.tsx`, test terkait, `tests/Browser/ResponsiveLayoutTest.php`
- **Bergantung pada:** MT-T4.8-02
- **Bukti selesai:** test sempat merah lalu hijau; test BOOK-19 dan `ResponsiveLayoutTest` lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.9-02 — Halaman detail pendaftaran `patient/appointments/show`

- **Tiket induk:** T4.9
- **Requirement / TC:** BOOK-06; PRD §11.1 Detail booking
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §3 baris `patient/appointments/show`; [`design/04-components.md`](../design/04-components.md) §3, §5.1
- **Pekerjaan:**
  1. Tulis test Feature: pemilik akun dapat membuka detail; akun lain 403/404; riwayat status dari `appointment_events`. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Header objek "Pendaftaran BK-…" + badge + "Nomor antrean" (atau "—"); kartu info; alasan penolakan/pembatalan (alert); riwayat status. Tombol batal/tarik/ubah jadwal ditambahkan di MT-T4.6-02 dan MT-T4.7-02; blok antrean ter-poll di T5.5.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Patient/AppointmentController.php`, `resources/js/pages/patient/appointments/show.tsx`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T4.9-01
- **Bukti selesai:** test sempat merah lalu hijau; test BOOK-06 lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.6-02 — Tombol "Batalkan pendaftaran" / "Tarik pendaftaran" di detail pendaftaran

- **Tiket induk:** T4.6
- **Requirement / TC:** BOOK-07, BOOK-08
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §3 baris `patient/appointments/show` (kolom Aksi utama, Kosong/catatan); [`design/04-components.md`](../design/04-components.md) §1 (`destructive`), §8.1; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §2, §4
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tombol outline merah + dialog konfirmasi menyebut nama pasien; lewat cutoff: tombol tidak tampil, diganti teks "Batas pembatalan sudah lewat (60 menit sebelum sesi). Hubungi petugas."
  3. Hasil = toast success menyebut nama pasien.
- **File boleh diubah/dibuat:** `resources/js/pages/patient/appointments/show.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.9-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.6-03 — Halaman `staff/appointments/show` + tombol batal petugas (alasan wajib)

- **Tiket induk:** T4.6
- **Requirement / TC:** BOOK-10; D-28
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/appointments/show`, `staff/approvals/index`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.1 (halaman tidak di menu), §5; [`03-system-design.md`](../03-system-design.md) §5.2 (baris Petugas membatalkan), §5.3; [`design/04-components.md`](../design/04-components.md) §1, §8.1; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §2, §4
- **Pekerjaan:**
  1. Tulis test Feature: petugas dalam scope membuka detail pendaftaran; di luar scope → 403/404; Resource tanpa kolom sensitif [DL-32]. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Halaman `staff/appointments/show`: header objek "Pendaftaran BK-…" + badge status + nomor antrean; kartu info (pasien + No. RM, dokter, cabang, sesi, sumber); alasan penolakan/pembatalan (alert); riwayat status dari `appointment_events`.
  3. Tombol "Batalkan pendaftaran" (outline merah → dialog **alasan wajib**) memakai route petugas dari MT-T4.6-01; tampil hanya untuk status yang boleh dibatalkan petugas.
  4. Tautan "Lihat detail" di sheet detail `staff/approvals/index`. Tautan dari baris antrean ditambahkan di MT-T5.1-03 (halaman antrean dibuat di T5.1).
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/AppointmentController.php` (`03-system-design.md` §2.2 [D-28]), `routes/staff.php`, `app/Http/Resources/*`, `resources/js/pages/staff/appointments/show.tsx`, `resources/js/pages/staff/approvals/index.tsx`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T4.6-02
- **Bukti selesai:** test sempat merah lalu hijau; test lulus (halaman + BOOK-10 lewat tombol petugas; aturan batal petugas sendiri diuji di `CancelAppointmentTest`, MT-T4.6-01); F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T4.7-02 — Mode ubah jadwal di halaman booking (pasien & petugas)

- **Tiket induk:** T4.7
- **Requirement / TC:** BOOK-09; DL-45; OQ-05; D-35
- **Baca dulu:** [`design/05-booking-flow.md`](../design/05-booking-flow.md) §6; [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/appointments/show`; [`design/04-components.md`](../design/04-components.md) §4 (alert info aturan sementara), §8.1
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tombol "Ubah jadwal" di detail pendaftaran `registered` (pasien) → halaman booking dengan pasien terkunci, dokter/cabang terisi, kartu "Jadwal saat ini"; alert info jadwal lama tetap berlaku; teks "Aturan sementara" [DL-45].
  3. Petugas: tombol "Ubah jadwal" di halaman `staff/appointments/show` (dibuat MT-T4.6-03) → halaman booking mode ubah jadwal → dialog konfirmasi pindah [D-35]. Halaman antrean (T5.1) membuka `staff/appointments/show` lewat menu baris "Lihat detail", jadi tidak perlu tombol terpisah di antrean.
  4. Sheet sukses berjudul "Permintaan ubah jadwal terkirim" (pasien) / "Jadwal dipindahkan" (petugas).
- **File boleh diubah/dibuat:** `resources/js/pages/patient/booking/create.tsx`, `resources/js/pages/patient/appointments/show.tsx`, `resources/js/pages/staff/appointments/show.tsx`, `resources/js/pages/staff/walk-in/create.tsx`, komponen `components/booking/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.6-03
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap (OQ-05: aturan sementara DL-45)
