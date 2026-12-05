# M5 — Antrean & polling (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M5 (PRD tahap E). Requirement milestone: QUEUE-01..12, LIVE-02..07, REPORT-01 (dashboard petugas, T5.7). Aturan umum dan format: [`README.md`](README.md).

Catatan milestone:

- Migration `visits` dipindah dari T6.1 ke **awal T5.1** (MT-T5.1-01) [D-29], karena "panggil" membuat baris `visits`. ID microtask T5.1 lama bergeser: check-in/panggil/selesai = MT-T5.1-02, halaman antrean = MT-T5.1-03.
- DL-53 disetujui (D-31): T5.6 tidak lagi terblokir; kerapian panel notifikasi wajib dibuktikan (MT-T5.6-02).
- Tiket baru **T5.7** (isi penuh `staff/dashboard`) [D-28]: plan mensyaratkan setelah T5.5; indeks menaruhnya setelah T5.6 (tetap memenuhi syarat itu).

---

### MT-T5.1-01 — Migration `visits` + model & factory

- **Tiket induk:** T5.1
- **Requirement / TC:** MED-01; D-29
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §1, §4.8.1; [`04-erd.md`](../04-erd.md) (relasi `appointments` → `visits`); [`06-code-style.md`](../06-code-style.md) B7, B10
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration `create_visits_table` persis schema §4.8.1 (unique `appointment_id`, index `(patient_id, started_at)`, `(doctor_id, started_at)`); tanpa hard delete.
  3. Model `Visit` + relasi + factory.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/Visit.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T4.7-02
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T5.1-02 — Check-in, panggil (buat kunjungan), selesai (backend)

- **Tiket induk:** T5.1
- **Requirement / TC:** QUEUE-01, QUEUE-04, QUEUE-10; DL-36; TC-50 (bagian antrean; melengkapi `DoctorWithoutAssistantTest`) [D-36]
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.3 (diagram + aturan Panggil/Selesai); [`05-backend-schema.md`](../05-backend-schema.md) §4.3, §4.8.1, §5.1; [`06-code-style.md`](../06-code-style.md) B4; [`08-testing.md`](../08-testing.md) §0, §4 baris TC-50
- **Pekerjaan:**
  1. Tulis test Feature (folder `tests/Feature/Queue/`, nama ikuti 08 §3): check-in `registered`/`late` → `waiting` + `checked_in_at`; panggil hanya dari `waiting`, hanya satu `in_service` per sesi, buat `visits.started_at`, set `current_appointment_id`; selesai → `completed`, `visits.finished_at`, `current_appointment_id = null`; transisi ilegal 422; setiap perubahan `appointment_events` + `queue_version + 1`; dokter tanpa asisten bisa.
  2. Buat Action `CheckInAppointment`, `StartAppointmentService`, `CompleteAppointment`.
  3. Tambah bagian antrean ke `tests/Feature/Access/DoctorWithoutAssistantTest.php` (TC-50: dokter tanpa asisten check-in, panggil, selesai di sesinya sendiri) [D-36]. Langkah 1 dan 3 ditulis lebih dulu dan dijalankan merah sebelum langkah 2.
- **File boleh diubah/dibuat:** `app/Actions/Queue/{CheckInAppointment,StartAppointmentService,CompleteAppointment}.php`, test terkait, `tests/Feature/Access/DoctorWithoutAssistantTest.php`
- **Bergantung pada:** MT-T5.1-01
- **Bukti selesai:** test sempat merah lalu hijau; test QUEUE-01/04/10 dan TC-50 (lengkap: jadwal, persetujuan, antrean) lulus; F2 hijau.
- **Blokir:** Siap (tabel `visits` dari MT-T5.1-01, D-29)

### MT-T5.1-03 — `QueueController` + halaman `staff/queue/show` + `queue-table`

- **Tiket induk:** T5.1
- **Requirement / TC:** QUEUE-01, QUEUE-03 (sisi petugas)
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/queue/show`; [`design/04-components.md`](../design/04-components.md) §5.1, §7.3; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.1 (menu Antrean); [`03-system-design.md`](../03-system-design.md) §2.2 (`Staff/QueueController`), §2.3 (`components/queue/*`)
- **Pekerjaan:**
  1. Tulis test Feature halaman (petugas dalam scope 200, di luar scope 403/404, props tanpa kolom sensitif) dan perluas `tests/Browser/ResponsiveLayoutTest.php` dengan `staff/queue/show` [D-36]. Jalankan → merah.
  2. Controller + route + Policy (`queue.manage` + `canOperatePractice`) + Resource.
  3. Halaman: header sesi + "Sedang dilayani N" + pemilih sesi; kartu angka kecil; `queue-table` (nomor, nama + No. RM, badge, waktu, aksi per status); tombol utama "Panggil berikutnya" nonaktif bila masih ada `in_service` (dengan alasan); state kosong.
  4. Menu baris "Lihat detail" → `staff/appointments/show` (dibuat MT-T4.6-03) [D-28].
  5. Polling tabel dipasang di T5.5.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/QueueController.php`, `routes/staff.php`, `app/Http/Resources/*`, `resources/js/pages/staff/queue/show.tsx`, `resources/js/components/queue/{queue-table,now-serving-number}.tsx`, test terkait, `tests/Browser/ResponsiveLayoutTest.php`
- **Bergantung pada:** MT-T5.1-02
- **Bukti selesai:** test sempat merah lalu hijau; test halaman dan `ResponsiveLayoutTest` lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T5.2-01 — `MarkLateAppointments` + command tiap menit + evaluasi saat baca

- **Tiket induk:** T5.2
- **Requirement / TC:** QUEUE-06, QUEUE-12; TC-24, TC-43; BR-18; DL-16
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §7.5; [`03-system-design.md`](../03-system-design.md) §5.3 (aturan Terlambat); [`02-trd.md`](../02-trd.md) §6 (baris `app:mark-late-appointments` + paragraf evaluasi saat dibaca); [`08-testing.md`](../08-testing.md) §4 baris TC-24, TC-43
- **Pekerjaan:**
  1. Tulis `tests/Unit/Support/LateDeadlineTest.php` (batas = `max(starts_at, approved_at) + late_after_minutes`) dan `tests/Feature/Queue/MarkLateAppointmentsTest.php`: `registered` → `late` (aktor `null`) setelah lewat batas; disetujui saat sesi berjalan dihitung dari waktu persetujuan; status Tidak Hadir **tidak** berubah otomatis.
  2. Perhitungan batas lewat `ClinicClock` (satu tempat); Action `MarkLateAppointments`, `MarkLateAppointmentsCommand` tiap menit; evaluasi juga dipanggil saat data antrean dibaca.
- **File boleh diubah/dibuat:** `app/Support/ClinicClock.php`, `app/Actions/Queue/MarkLateAppointments.php`, `app/Console/Commands/MarkLateAppointmentsCommand.php`, `routes/console.php`, test terkait
- **Bergantung pada:** MT-T5.1-03
- **Bukti selesai:** test sempat merah lalu hijau; TC-24, TC-43 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T5.2-02 — Rekomendasi Tidak Hadir di tabel antrean

- **Tiket induk:** T5.2
- **Requirement / TC:** QUEUE-12; PRD Q44
- **Baca dulu:** [`design/04-components.md`](../design/04-components.md) §7.3 (paragraf Rekomendasi Tidak Hadir); [`03-system-design.md`](../03-system-design.md) §2.3 (`late-recommendation`)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Komponen `components/queue/late-recommendation`: alert warning kecil di bawah baris `late` + tombol outline "Tandai Tidak Hadir" (dialog konfirmasi dikerjakan MT-T5.3-03).
- **File boleh diubah/dibuat:** `resources/js/components/queue/late-recommendation.tsx`, `resources/js/components/queue/queue-table.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T5.2-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T5.3-01 — Tandai Tidak Hadir kapan saja dan pulihkan ke antrean

- **Tiket induk:** T5.3
- **Requirement / TC:** QUEUE-05, QUEUE-07, QUEUE-08; TC-22, TC-23, TC-44
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.3 (diagram, aturan Pulihkan); [`11-glossary.md`](../11-glossary.md) §5.1 (`no_show` tetap memakai kuota); [`08-testing.md`](../08-testing.md) §4 baris TC-22, TC-23, TC-44
- **Pekerjaan:**
  1. Tulis `tests/Feature/Queue/MarkNoShowTest.php` (TC-22: antrean lanjut; TC-44: sebelum batas toleransi diizinkan + tercatat) dan `RestoreAppointmentToQueueTest.php` (TC-23: `late`/`no_show` → `waiting`, posisi pilihan petugas, default paling akhir, audit event).
  2. Buat Action `MarkAppointmentNoShow`, `RestoreAppointmentToQueue`; kuota `no_show` tidak dibuka otomatis.
- **File boleh diubah/dibuat:** `app/Actions/Queue/{MarkAppointmentNoShow,RestoreAppointmentToQueue}.php`, controller/route terkait, test terkait
- **Bergantung pada:** MT-T5.2-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-22, TC-23, TC-44 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T5.3-02 — Reorder antrean dengan alasan

- **Tiket induk:** T5.3
- **Requirement / TC:** QUEUE-02; TC-21 (bagian feature)
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.3 (aturan Reorder); [`05-backend-schema.md`](../05-backend-schema.md) §4.5 (`from_sort_order`, `to_sort_order`); [`08-testing.md`](../08-testing.md) §4 baris TC-21
- **Pekerjaan:**
  1. Tulis `tests/Feature/Queue/ReorderQueueTest.php`: ubah `sort_order` beberapa appointment `registered/waiting/late` sekaligus; `reason` wajib; event `reordered` per appointment yang berubah; `queue_number` tidak berubah; `queue_version + 1`.
  2. Buat Action `ReorderQueue` (lewat `RecordAppointmentEvent::reordered()`).
- **File boleh diubah/dibuat:** `app/Actions/Queue/ReorderQueue.php`, controller/route terkait, test terkait
- **Bergantung pada:** MT-T5.3-01
- **Bukti selesai:** test sempat merah lalu hijau; bagian feature TC-21 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T5.3-03 — Tampilan dialog Tidak Hadir, Pulihkan, dan mode "Atur urutan"

- **Tiket induk:** T5.3
- **Requirement / TC:** QUEUE-02, QUEUE-05, QUEUE-08
- **Baca dulu:** [`design/04-components.md`](../design/04-components.md) §7.3 (Reorder), §8.1; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §2 (kata baku antrean), §5 (keyboard)
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Dialog "Tandai Tidak Hadir" (konfirmasi menyebut nama pasien); aksi "Pulihkan ke antrean"; mode "Atur urutan" dengan tombol naik/turun per baris (bisa keyboard) + kolom alasan wajib sebelum simpan. Tanpa drag-and-drop.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/queue/show.tsx`, `resources/js/components/queue/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T5.3-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README), termasuk reorder dengan keyboard.
- **Blokir:** Siap

### MT-T5.4-01 — `routes/polling.php`: ringkasan sesi publik + status pendaftaran saya

- **Tiket induk:** T5.4
- **Requirement / TC:** LIVE-02, QUEUE-03, QUEUE-09; TC-31 (feature); DL-33, DL-43
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §7 (tabel endpoint, paragraf prefix/throttle); [`07-security.md`](../07-security.md) §5 (baris data pasien lain di antrean); [`08-testing.md`](../08-testing.md) §4 baris TC-31, §5 (baris antrean pasien)
- **Pekerjaan:**
  1. Tulis `tests/Feature/Polling/SessionSummaryTest.php` (publik; field `session_id, queue_version, capacity, remaining_capacity, current_queue_number, server_time`) dan `tests/Feature/Polling/MyAppointmentStatusTest.php` (hanya pemilik akun; tambah `status, status_label, queue_number`; tanpa nama/ID pasien lain).
  2. Buat `routes/polling.php` (prefix `/polling`, name `polling.*`, middleware `web` + `auth` kecuali summary publik), `throttle:polling` `config('clinic.polling_requests_per_minute')` (120) req/menit/pengguna [D-36], `SessionSummaryController`, `MyAppointmentStatusController`, Resource.
- **File boleh diubah/dibuat:** `routes/polling.php`, `routes/web.php`, `app/Http/Controllers/Polling/{SessionSummaryController,MyAppointmentStatusController}.php`, `app/Providers/*` (rate limiter), `app/Http/Resources/*`, test terkait
- **Bergantung pada:** MT-T5.3-03
- **Bukti selesai:** test sempat merah lalu hijau; kedua test lulus termasuk throttle; F2 hijau.
- **Blokir:** Siap

### MT-T5.4-02 — Endpoint polling antrean petugas + jumlah notifikasi belum dibaca

- **Tiket induk:** T5.4
- **Requirement / TC:** LIVE-02, LIVE-03; QUEUE-06 (evaluasi saat baca)
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §7 (baris `/polling/staff/sessions/{session}/queue`, `/polling/notifications/unread-count`); [`02-trd.md`](../02-trd.md) §6 (evaluasi `late` saat endpoint antrean dipanggil)
- **Pekerjaan:**
  1. Tulis test Feature: antrean petugas hanya dalam scope, berisi rekomendasi tidak hadir, memicu evaluasi `late`; `unread_count` hanya milik user login.
  2. Buat `StaffQueueController`, `NotificationCountController`.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Polling/{StaffQueueController,NotificationCountController}.php`, `routes/polling.php`, test terkait
- **Bergantung pada:** MT-T5.4-01
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau.
- **Blokir:** Siap (tabel `notifications` harus sudah ada — lihat MT-T3.4-01)

### MT-T5.5-01 — Hook `usePolling` + `freshness-indicator`

- **Tiket induk:** T5.5
- **Requirement / TC:** D-37; LIVE-02, LIVE-04, LIVE-05, LIVE-06; NFR-07
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §7 (paragraf hook); [`design/04-components.md`](../design/04-components.md) §6, §10; [`06-code-style.md`](../06-code-style.md) C1, C3
- **Pekerjaan:**
  1. Tulis test lebih dulu dengan Vitest [08 §0, D-37]: `use-polling.test.tsx` dan `freshness-indicator.test.tsx` — tidak mengirim request baru saat request sebelumnya berjalan, abaikan respons `queue_version` lebih kecil, berhenti saat `document.hidden`, `isStale` setelah gagal ≥ 2 kali atau data > 3× interval (`03-system-design.md` §7), indikator menampilkan "Data belum diperbarui sejak HH:mm". Waktu dipalsukan (fake timers). Jalankan → merah.
  2. `resources/js/hooks/use-polling.ts`: `usePolling<T>(url, intervalMs)` → `{ data, isStale, lastUpdatedAt, error }`; tidak mengirim request baru saat request sebelumnya berjalan; abaikan respons dengan `queue_version` lebih kecil; berhenti saat `document.hidden`, fetch sekali saat aktif lagi; `isStale` bila gagal ≥ 2 kali atau data > 3× interval.
  3. `components/live/freshness-indicator` (keadaan segar/basi/memuat pertama).
- **File boleh diubah/dibuat:** `resources/js/hooks/use-polling.ts`, `resources/js/components/live/freshness-indicator.tsx`, `resources/js/hooks/use-polling.test.tsx`, `resources/js/components/live/freshness-indicator.test.tsx`
- **Bergantung pada:** MT-T5.4-02
- **Bukti selesai:** test sempat merah lalu hijau; `npm run test` hijau; `npm run check` dan `npm run types:check` bersih; F2 hijau.
- **Blokir:** Siap

### MT-T5.5-02 — Pasang polling: nomor dilayani, sisa kuota, antrean + browser test

- **Tiket induk:** T5.5
- **Requirement / TC:** QUEUE-03, QUEUE-09; TC-21 (browser), TC-31 (browser)
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §2, §3 (Beranda, detail pendaftaran), §4 (`staff/queue/show`); [`design/05-booking-flow.md`](../design/05-booking-flow.md) §3.3 (polling kartu terpilih), §9; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §5 (perubahan dinamis); [`08-testing.md`](../08-testing.md) §4 baris TC-21, TC-31, §5A (baris polling fokus)
- **Pekerjaan:**
  1. Tulis `tests/Browser/QueuePollingTest.php`: perubahan nomor/kuota tampil tanpa full reload; fokus tetap setelah ≥ 2 siklus polling. Jalankan → pastikan merah sebelum mengubah tampilan [08 §0].
  2. Pasang `usePolling` + indikator kesegaran di: kartu sesi terpilih (booking & publik), kartu "Antrean hari ini" di Beranda pasien (latar `--brand-pink-soft`, 32px/700), blok antrean detail pendaftaran, tabel antrean petugas.
  3. `aria-live="polite"` hanya untuk nilai terpilih/penting; polling tidak memindah fokus/scroll.
- **File boleh diubah/dibuat:** halaman & komponen terkait di `resources/js/**`, `tests/Browser/QueuePollingTest.php`
- **Bergantung pada:** MT-T5.5-01
- **Bukti selesai:** test sempat merah lalu hijau; `QueuePollingTest` lulus; F2 hijau; cek UI standar (README). Target ≤ 3 detik diukur di T9.2.
- **Blokir:** Siap

### MT-T5.6-01 — Tandai notifikasi dibaca + prop opsional `notifications` (backend)

- **Tiket induk:** T5.6
- **Requirement / TC:** LIVE-01, LIVE-03; D-19, DL-53 (disetujui D-31)
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §9 (paragraf Tampilan untuk semua role); [`07-security.md`](../07-security.md) §4 butir 7; [`08-testing.md`](../08-testing.md) §5 (baris notifikasi milik user lain); [`10-decision-log.md`](../10-decision-log.md) §2B DL-53
- **Pekerjaan:**
  1. Tulis `tests/Feature/Notifications/MarkNotificationReadTest.php`: tandai satu & semua dibaca; notifikasi milik user lain → 404; prop `notifications` berisi 20 terbaru milik user login (`config('clinic.notification_panel_limit')` [D-36]).
  2. Cek nama API prop opsional di Inertia 3 [VERIFIKASI]; catat di `03-system-design.md` §9.
  3. `NotificationController` (`POST /notifications/{notification}/read` → `notifications.read`, `POST /notifications/read-all` → `notifications.read-all`) di grup `auth` `routes/web.php`; shared prop opsional di `HandleInertiaRequests` lewat `NotificationResource`.
- **File boleh diubah/dibuat:** `app/Http/Controllers/NotificationController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `app/Http/Resources/NotificationResource.php`, `routes/web.php`, `tests/Feature/Notifications/MarkNotificationReadTest.php`, `03-system-design.md` §9
- **Bergantung pada:** MT-T5.5-02
- **Bukti selesai:** test sempat merah lalu hijau; `MarkNotificationReadTest` lulus; F2 hijau.
- **Blokir:** Siap (DL-53 disetujui D-31)

### MT-T5.6-02 — Lonceng + panel notifikasi di tempat + browser test

- **Tiket induk:** T5.6
- **Requirement / TC:** LIVE-01, LIVE-03, LIVE-04; D-19, DL-53, D-31
- **Baca dulu:** [`design/04-components.md`](../design/04-components.md) §8.3 (termasuk butir kerapian D-31); [`design/02-design-tokens.md`](../design/02-design-tokens.md) §7.1, §11; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.2 butir 1, §3; [`08-testing.md`](../08-testing.md) §5A (baris lonceng)
- **Pekerjaan:**
  1. Tulis `tests/Browser/NotificationPanelTest.php`: panel terbuka di tempat (URL tidak berubah), tandai dibaca memperbarui badge, Esc menutup panel dan fokus kembali ke lonceng. Jalankan → pastikan merah sebelum mengubah tampilan [08 §0].
  2. Cek ketersediaan `ui/popover` di kit [VERIFIKASI]; bila belum ada, tambahkan lewat generator shadcn dan catat di `design/04-components.md` §8.3. (diganti D-160 butir 1: `ui/popover` tidak ada dan tidak dipasang; panel lonceng memakai `@radix-ui/react-dialog`, lihat design/04 §8.3)
  3. `components/notifications/notification-bell` di top bar (semua kerangka yang punya lonceng): badge unread dari `/polling/notifications/unread-count` tiap 10 dtk; panel `config('clinic.notification_panel_limit')` (20) terbaru (partial reload `notifications`), state memuat/kosong/gagal, tandai satu/semua dibaca dengan `preserveScroll` + `preserveState`, badge langsung diperbarui dari respons, klik = buka objek terkait; aturan fokus/Esc design/04 §8.3; tanpa footer "Lihat semua", tanpa toast untuk notifikasi baru.
- **File boleh diubah/dibuat:** `resources/js/components/notifications/notification-bell.tsx`, `resources/js/components/ui/popover.tsx` (bila perlu), layout top bar, `tests/Browser/NotificationPanelTest.php`, `design/04-components.md` §8.3
- **Bergantung pada:** MT-T5.6-01
- **Bukti selesai:** test sempat merah lalu hijau; `NotificationPanelTest` lulus; F2 hijau; cek UI standar (README). Kerapian panel [D-31]: padding/jarak di panel hanya dari token spasi `design/02` §7.1 (tidak ada angka piksel baru di luar `design/04` §8.3); panel menempel rapi di bawah lonceng dan tidak keluar layar; dicek di lebar 390 / 768 / 1440px (lampirkan hasil cek). Bila aturan di `design/02`, `design/03`, `design/04` §8.3 tidak cukup, tanya orchestrator — jangan mengarang angka.
- **Blokir:** Siap (DL-53 disetujui D-31)

### MT-T5.7-01 — Data dashboard petugas: kartu angka, sesi hari ini, dokter & cabang (backend)

- **Tiket induk:** T5.7
- **Requirement / TC:** REPORT-01, PRD §11.2 (Dokter/cabang tugas); D-28
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/dashboard`; [`03-system-design.md`](../03-system-design.md) §4 (`canOperatePractice`); [`02-trd.md`](../02-trd.md) §7 (NFR-08: agregasi SQL); [`06-code-style.md`](../06-code-style.md) B7, B9
- **Pekerjaan:**
  1. Tulis test Feature (folder `tests/Feature/Staff/`, nama ikuti 08 §3): kartu angka (Menunggu persetujuan, Terdaftar hari ini, Sedang menunggu, Selesai hari ini) sesuai data; "Sesi hari ini" (dokter, cabang, jam, terisi/kapasitas, nomor dilayani, status sesi); "Dokter & cabang yang Anda tangani"; hanya data dalam scope praktik pengguna.
  2. Lengkapi `Staff/DashboardController` (pengingat BOOK-17 sudah ada dari MT-T4.3-03) + Resource; agregasi dengan query SQL, bukan loop PHP.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/DashboardController.php`, `app/Http/Resources/*`, test terkait
- **Bergantung pada:** MT-T5.6-02
- **Bukti selesai:** test sempat merah lalu hijau; test lulus; F2 hijau.
- **Blokir:** Siap

### MT-T5.7-02 — Halaman `staff/dashboard` lengkap

- **Tiket induk:** T5.7
- **Requirement / TC:** REPORT-01, §11.2; D-28
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/dashboard`; [`design/04-components.md`](../design/04-components.md) §3, §7.2, §10; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §5
- **Pekerjaan:**
  1. Perluas `tests/Browser/ResponsiveLayoutTest.php` dengan `staff/dashboard` lengkap [D-36]; jalankan → merah untuk bagian yang belum ada.
  2. Susun halaman sesuai design/06: (1) alert pengingat (sudah ada), (2) kartu angka 4 kolom (`tabular-nums`), (3) "Sesi hari ini" daftar baris + aksi "Buka antrean", (4) "Dokter & cabang yang Anda tangani" (chip cabang); tombol utama "Buka antrean" (sesi terdekat); state kosong "Tidak ada sesi hari ini." + link "Lihat jadwal".
- **File boleh diubah/dibuat:** `resources/js/pages/staff/dashboard.tsx`, komponen terkait, `tests/Browser/ResponsiveLayoutTest.php`
- **Bergantung pada:** MT-T5.7-01
- **Bukti selesai:** test sempat merah lalu hijau; `ResponsiveLayoutTest` lulus; F2 hijau; cek UI standar (README).
- **Blokir:** Siap
