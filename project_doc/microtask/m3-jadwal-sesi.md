# M3 — Jadwal & sesi (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M3 (PRD tahap D). Requirement milestone: SCHED-03..13, OPS-07. Aturan umum dan format: [`README.md`](README.md).

Catatan milestone:

- Setelah MT-T3.1-03 selesai, kembali ke **MT-T2.5-01, MT-T2.5-02, MT-T2.6-02** (lihat indeks README), lalu **MT-T4.1-01**, lalu lanjut MT-T3.2-01 [D-34].
- Beberapa microtask M3 membutuhkan tabel `appointments` (jumlah pendaftar, sisa kuota). Karena itu **MT-T4.1-01** (migration `appointments`, `appointment_events`, FK `current_appointment_id`) dikerjakan setelah MT-T2.6-02 dan **sebelum MT-T3.2-01** [D-29, D-34]. Semua FK-nya sudah ada di titik itu (`patients` dari T1.2, `users`, `appointment_sessions` dari MT-T3.1-01). Isi microtask itu tetap di [`m4-pendaftaran.md`](m4-pendaftaran.md).
- Migration tabel `notifications` dibuat di MT-T3.4-01 [D-28].

---

### MT-T3.1-01 — Migration `practice_schedules`, `schedule_exceptions`, `appointment_sessions`

- **Tiket induk:** T3.1
- **Requirement / TC:** SCHED-03, SCHED-04, SCHED-05; DL-10, DL-12
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.1–§4.3, §4.11 butir 1; [`04-erd.md`](../04-erd.md) §2; [`08-testing.md`](../08-testing.md) §2.3 (`AppointmentSessionFactory::running()`, `->finished()`, `->withCapacity(1)`)
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration tiga tabel persis schema. `appointment_sessions.current_appointment_id` dibuat `unsignedBigInteger` nullable **tanpa** FK (FK ditambah di T4.1).
  3. Unique & index sesuai schema (`(doctor_id, starts_at)` unique, dll.).
  4. Model + cast + factory dengan state di 08 §2.3.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{PracticeSchedule,ScheduleException,AppointmentSession}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T2.8-01
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T3.1-02 — CRUD jadwal rutin & pengecualian (backend)

- **Tiket induk:** T3.1
- **Requirement / TC:** SCHED-03, SCHED-04, SCHED-11, SCHED-13; TC-15 (bagian CRUD), TC-11 (bagian jadwal), TC-50 (bagian jadwal); BR-06; D-36
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (`SavePracticeSchedule`, `SaveScheduleException`, `PracticeScheduleController`); [`05-backend-schema.md`](../05-backend-schema.md) §4.1, §4.2; [`07-security.md`](../07-security.md) §7 (`schedules`); [`08-testing.md`](../08-testing.md) §0, §4 baris TC-11, TC-15, TC-50
- **Pekerjaan:**
  1. Tulis test Feature (bagian CRUD TC-15, file mengikuti 08 §3): buat/ubah/nonaktifkan jadwal rutin (`end_time > start_time`, durasi ≥ 1, kapasitas ≥ 1, nilai awal form = `system_settings.default_session_capacity`); pengecualian unique per `(doctor, branch, date)`; di luar scope **404** (koreksi D-90 dari teks awal 403, sesuai code style A6/security §4 butir 2); activitylog `schedules` before/after.
  2. Tambah ke `tests/Feature/Access/PracticeScopeTest.php` bagian jadwal TC-11 (jadwal dokter A/cabang A tidak terlihat/terubah oleh dokter B atau cabang lain) dan buat `tests/Feature/Access/DoctorWithoutAssistantTest.php` bagian jadwal TC-50 (dokter tanpa assignment asisten membuat & mengubah jadwal sendiri, ACCESS-11) [D-36]. Jalankan → merah.
  3. Buat Action + `PracticeScheduleController` + FormRequest + Policy (`schedules.manage` + `canOperatePractice`).
- **File boleh diubah/dibuat:** `app/Actions/Schedules/{SavePracticeSchedule,SaveScheduleException}.php`, `app/Http/Controllers/Staff/PracticeScheduleController.php`, `app/Http/Requests/Staff/*`, `app/Policies/*`, `routes/staff.php`, test terkait, `tests/Feature/Access/{PracticeScopeTest,DoctorWithoutAssistantTest}.php`
- **Bergantung pada:** MT-T3.1-01
- **Bukti selesai:** test sempat merah lalu hijau; TC-15 bagian CRUD, TC-11 bagian jadwal, TC-50 bagian jadwal lulus; F2 hijau.
- **Hasil (9 Nov 2026, D-90):** selesai backend; test ditulis lebih dulu (80 kasus: 51 merah karena route/Action belum ada, 29 test lama lulus), lalu 84/84 terarah hijau (698 assertion); F2 seluruhnya hijau (Pest 1546/1546, 8290 assertion; Vitest 95/95; Pint, PHPStan nol galat, lint dan tipe lulus). Kontrak lima route dan props halaman, empat Resource serta scope DoctorBranch di `03-system-design.md` §2.2; bukti lengkap/VERIFIKASI di `08-testing.md` §4; koreksi scope 403→404 disetujui D-90. Tanpa DELETE, penerbitan/perubahan sesi atau UI; MT-T3.1-03 wajib melepas `withoutVite()`/`component(..., false)` setelah halaman tersedia.
- **Blokir:** Siap

### MT-T3.1-03 — Halaman `staff/schedules/index` (tab Jadwal rutin / Pengecualian)

- **Tiket induk:** T3.1
- **Requirement / TC:** SCHED-03, SCHED-04; PRD §11.2 Pengelolaan jadwal, §11.3 Praktik saya
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/schedules/index`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.1 (menu Jadwal), §7 (tab); [`design/04-components.md`](../design/04-components.md) §2, §7
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Halaman dengan tab `Jadwal rutin | Pengecualian | Toleransi terlambat` (isi tab Toleransi dikerjakan MT-T2.6-02); jadwal rutin = tabel hari, jam, cabang, kuota default; pengecualian = daftar baris tanggal + alasan; tombol utama "Tambah jadwal".
  3. Alert warning "Sesi yang sudah punya pendaftar tidak diubah otomatis" (design/06).
  4. Cek pola tab ber-URL (`?tab=`) di Inertia [VERIFIKASI design/03 §7]; catat hasilnya di `design/03-layout-navigation.md` §7.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/schedules/index.tsx`, komponen terkait, `design/03-layout-navigation.md` §7, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T3.1-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T3.2-01 — Action `GenerateSessions`

- **Tiket induk:** T3.2
- **Requirement / TC:** SCHED-05; TC-15, TC-46 (penerbitan 12 bulan); DL-25
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §6; [`05-backend-schema.md`](../05-backend-schema.md) §4.3 (unique `doctor_id, starts_at`); [`08-testing.md`](../08-testing.md) §4 baris TC-15, TC-46
- **Pekerjaan:**
  1. Tulis `tests/Feature/Schedules/GenerateSessionsTest.php`: blok dipotong per durasi, sisa < durasi diabaikan; tanggal pengecualian dilewati; jadwal nonaktif tidak menerbitkan; idempoten (`insertOrIgnore`); terbit sampai `today + 12 bulan`, tidak lebih; `capacity = default_capacity`; sesi berpendaftar tidak diubah otomatis.
  2. Buat `App\Actions\Schedules\GenerateSessions` (waktu via `ClinicClock`, `config('clinic.booking_horizon_months')`).
- **File boleh diubah/dibuat:** `app/Actions/Schedules/GenerateSessions.php`, `tests/Feature/Schedules/GenerateSessionsTest.php`
- **Bergantung pada:** MT-T4.1-01
- **Bukti selesai:** test sempat merah lalu hijau; `GenerateSessionsTest` lulus; F2 hijau.
- **Blokir:** Siap (tabel `appointments` untuk bagian "sesi berpendaftar tidak diubah" dari MT-T4.1-01, D-34)

### MT-T3.2-02 — Command `app:generate-sessions` + jadwal scheduler

- **Tiket induk:** T3.2
- **Requirement / TC:** SCHED-05
- **Baca dulu:** [`02-trd.md`](../02-trd.md) §6 (baris `app:generate-sessions`); [`06-code-style.md`](../06-code-style.md) B12; [`03-system-design.md`](../03-system-design.md) §2.2 (`routes/console.php`)
- **Pekerjaan:**
  1. Tulis test command: memanggil Action dan mencetak ringkasan.
  2. Buat `GenerateSessionsCommand` (tipis) dan jadwalkan harian 01:00 waktu server di `routes/console.php`.
- **File boleh diubah/dibuat:** `app/Console/Commands/GenerateSessionsCommand.php`, `routes/console.php`, test terkait
- **Bergantung pada:** MT-T3.2-01
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; `php artisan schedule:list` menampilkan command harian 01:00; F2 hijau.
- **Blokir:** Siap

### MT-T3.3-01 — Sesi manual, ubah jam/kuota/status, deteksi tumpang tindih

- **Tiket induk:** T3.3
- **Requirement / TC:** SCHED-06, SCHED-07, SCHED-10; TC-15, TC-16
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (`CreateManualSession`, `UpdateSession`, `SessionController`); [`05-backend-schema.md`](../05-backend-schema.md) §4.3, §5.1; [`11-glossary.md`](../11-glossary.md) §5.3; [`08-testing.md`](../08-testing.md) §4 baris TC-15, TC-16
- **Pekerjaan:**
  1. Tulis `tests/Feature/Schedules/UpdateSessionTest.php`: sesi manual (`practice_schedule_id = null`); ubah jam/kuota/status (`SessionState`); tumpang tindih untuk dokter yang sama ditolak (aturan "diperingatkan atau ditolak" SCHED-10 — schema punya unique `(doctor_id, starts_at)`; bila aturan tumpang tindih sebagian jam belum jelas, tanyakan orchestrator); `queue_version + 1`; activitylog `schedules`.
  2. TC-16 ("semua batasan booking mengikuti kapasitas baru") memakai tabel `appointments` yang sudah ada dari MT-T4.1-01 [D-34].
  3. Buat Action + `SessionController` + FormRequest + Policy; ubah sesi mengunci baris sesi (schema §5.1).
- **File boleh diubah/dibuat:** `app/Actions/Schedules/{CreateManualSession,UpdateSession}.php`, `app/Http/Controllers/Staff/SessionController.php`, `app/Http/Requests/Staff/*`, `routes/staff.php`, `tests/Feature/Schedules/UpdateSessionTest.php`
- **Bergantung pada:** MT-T3.2-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-15 lulus; TC-16 lulus; F2 hijau.
- **Blokir:** Siap (tabel `appointments` dari MT-T4.1-01, D-34)

### MT-T3.3-02 — Halaman `staff/sessions/index`

- **Tiket induk:** T3.3
- **Requirement / TC:** SCHED-06, SCHED-08
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/sessions/index`; [`design/04-components.md`](../design/04-components.md) §5.2 (`SessionState`), §7.1, §8.2
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Filter tanggal/dokter/cabang; tabel tanggal, jam, dokter, cabang, terisi/kapasitas (`tabular-nums`), badge sesi; tombol utama "Buat sesi manual"; ubah kuota di sheet dengan error di bawah field.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/sessions/index.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T3.3-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T3.4-01 — Tolak kapasitas < pendaftar + daftar terdampak + notifikasi `SessionChanged`

- **Tiket induk:** T3.4
- **Requirement / TC:** SCHED-09, SCHED-12; TC-16; OQ-06 (sementara: ditolak), OQ-07; D-28
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §2 (tabel `notifications`), §5.3; [`03-system-design.md`](../03-system-design.md) §6 (sesi terdampak), §9 (`SessionChanged`); [`06-code-style.md`](../06-code-style.md) B12
- **Pekerjaan:**
  1. Tulis test Feature: kapasitas baru < jumlah appointment pemakai kuota → 422 dengan pesan jumlah pendaftar; tidak ada penghapusan otomatis; perubahan jam/status sesi berpendaftar → daftar booking terdampak + notifikasi `SessionChanged` ke pemilik akun terdampak (menyebut nama pasien, tanpa isi klinis), dikirim setelah commit.
  2. Buat migration tabel `notifications` dengan `php artisan make:notifications-table` (schema §2) [D-28].
  3. Siapa yang menyetujui reschedule massal = [TERBUKA OQ-07]; jangan membuat fitur pemindahan massal.
- **File boleh diubah/dibuat:** `app/Actions/Schedules/UpdateSession.php`, `app/Notifications/SessionChanged.php`, migration `notifications`, test terkait
- **Bergantung pada:** MT-T3.3-02
- **Bukti selesai:** test sempat merah lalu hijau; test SCHED-09/SCHED-12/TC-16 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T3.4-02 — Tampilan sesi terdampak di `staff/sessions/index`

- **Tiket induk:** T3.4
- **Requirement / TC:** SCHED-12
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/sessions/index` (baris "terdampak" badge warning); [`03-system-design.md`](../03-system-design.md) §6
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Baris sesi terdampak diberi badge warning; tampilkan daftar booking terdampak (komposisi mengikuti design/04 §7; bila bentuk tampilan daftar belum jelas, tanyakan orchestrator).
- **File boleh diubah/dibuat:** `resources/js/pages/staff/sessions/index.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T3.4-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T3.5-01 — Data jadwal publik: cabang → dokter → tanggal → sesi + sisa kuota

- **Tiket induk:** T3.5
- **Requirement / TC:** BOOK-01; NFR-04 (query); DL-43
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §2.2 (`PublicScheduleController`), §7 (catatan DL-43); [`02-trd.md`](../02-trd.md) §7 (baris NFR-04); [`05-backend-schema.md`](../05-backend-schema.md) §4.3 (index); [`06-code-style.md`](../06-code-style.md) B9, B10
- **Pekerjaan:**
  1. Tulis test Feature: halaman dapat dibuka tanpa login; sesi penuh ditandai; Resource tidak memuat data pasien; sisa kuota = kapasitas − pendaftaran pemakai kuota, dihitung dengan satu query agregat (`withCount`), tanpa N+1; hanya sampai 12 bulan.
  2. Buat `PublicScheduleController` + Resource + route publik.
- **File boleh diubah/dibuat:** `app/Http/Controllers/PublicScheduleController.php`, `app/Http/Resources/*`, `routes/web.php`, test terkait
- **Bergantung pada:** MT-T3.4-02
- **Bukti selesai:** test sempat merah lalu hijau; test lulus (termasuk pemeriksaan tanpa lazy loading); F2 hijau.
- **Blokir:** Siap

### MT-T3.5-02 — Komponen `date-strip` dan `doctor-chip`

- **Tiket induk:** T3.5
- **Requirement / TC:** D-37; BOOK-01; PRD Q46
- **Baca dulu:** [`design/05-booking-flow.md`](../design/05-booking-flow.md) §3.1, §3.2, §9; [`design/04-components.md`](../design/04-components.md) §11; [`design/02-design-tokens.md`](../design/02-design-tokens.md) §2 (`--brand-pink` penanda Hari ini)
- **Pekerjaan:**
  1. Tulis test lebih dulu dengan Vitest [08 §0, D-37]: `date-strip.test.tsx` dan `doctor-chip.test.tsx` — tanggal terpilih/hari ini (`aria-label` "Hari ini")/tanpa sesi (`aria-disabled`) sesuai `design/05` §3, pilih dengan klik dan keyboard, chip dokter terpilih ditandai `aria-checked` (`role=radio` di dalam `radiogroup`, bukan `aria-pressed`; koreksi D-106). Jalankan → merah.
  2. `components/booking/date-strip`: 7 kartu tanggal + panah + pemilih bulan; state normal/terpilih/hari ini/tidak ada sesi; batas hari ini s.d. +12 bulan dengan teks bantuan; `radiogroup` dengan panah kiri/kanan; di ponsel bergulir horizontal.
  3. `components/booking/doctor-chip`: pill + state terpilih; `radiogroup`.
- **File boleh diubah/dibuat:** `resources/js/components/booking/{date-strip,doctor-chip}.tsx`, `resources/js/lib/format-date.ts` (bila belum ada), `resources/js/components/booking/{date-strip,doctor-chip}.test.tsx`
- **Bergantung pada:** MT-T3.5-01
- **Bukti selesai:** test sempat merah lalu hijau; `npm run test` hijau; F2 hijau; cek UI standar (README), termasuk operasi keyboard.
- **Blokir:** Siap

### MT-T3.5-03 — `session-card`, `remaining-capacity`, `session-picker` + halaman `public/schedule`

- **Tiket induk:** T3.5
- **Requirement / TC:** BOOK-01; PRD §11.1 Beranda/jadwal
- **Baca dulu:** [`design/05-booking-flow.md`](../design/05-booking-flow.md) §3.3; [`design/06-screens.md`](../design/06-screens.md) §2 baris `public/schedule`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §1 (kerangka publik); [`design/04-components.md`](../design/04-components.md) §5.2, §11
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Komponen `components/booking/session-card` (semua state tabel design/05 §3.3), `components/appointments/remaining-capacity`, `components/appointments/session-picker` (komposisi date-strip + doctor-chip + daftar session-card).
  3. Halaman `public/schedule` di kerangka publik: `h1` "Jadwal dokter", pemilih cabang + `session-picker` tanpa panel kanan; tombol "Masuk untuk mendaftar"; state kosong "Belum ada sesi pada tanggal ini."
  4. Sisa kuota ter-poll dipasang di T5.5 (MT-T5.5-02), bukan di sini.
- **File boleh diubah/dibuat:** `resources/js/components/booking/session-card.tsx`, `resources/js/components/appointments/{remaining-capacity,session-picker}.tsx`, `resources/js/pages/public/schedule.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T3.5-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T3.6-01 — Pengaturan `default_session_capacity` (admin)

- **Tiket induk:** T3.6
- **Requirement / TC:** OPS-07; SCHED-07
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.12; [`03-system-design.md`](../03-system-design.md) §2.2 (`Admin/SystemSettingController`); [`design/06-screens.md`](../design/06-screens.md) §5 baris `admin/settings`; [`11-glossary.md`](../11-glossary.md) §4 (`settings.manage`)
- **Pekerjaan:**
  1. Tulis test Feature: superadmin mengubah `default_session_capacity` (integer ≥ 1, divalidasi lewat `SystemSettingKey`); role lain 403; key tak terdaftar ditolak; jadwal baru memakai nilai ini sebagai nilai awal form. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Buat `SystemSettingController` + FormRequest + halaman `admin/settings` (baris label kiri + panel field kanan, satu tombol Simpan per seksi).
- **File boleh diubah/dibuat:** `app/Http/Controllers/Admin/SystemSettingController.php`, `app/Http/Requests/Admin/*`, `routes/admin.php`, `resources/js/pages/admin/settings*`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T3.5-03
- **Bukti selesai:** test sempat merah lalu hijau; test OPS-07 lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap
