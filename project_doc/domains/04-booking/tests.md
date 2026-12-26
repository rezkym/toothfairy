# Tests — 04-booking

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: test mana yang membuktikan tiap TC PRD dan aturan domain pendaftaran, test keamanan dan tampilan wajib, serta pola test khusus domain. |
| Sumber kebenaran | `tests/Feature/Appointments/`, `tests/Concurrency/`, `tests/Browser/`, `tests/Feature/Staff/StaffDashboardTest.php`, `resources/js/**/*.test.tsx` (isi berkas dibaca saat penyelarasan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) (kolom "Diuji di"), [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [../../06-testing.md](../../06-testing.md) (cara menjalankan, pola umum, aturan test), [../05-queue/tests.md](../05-queue/tests.md), [../01-auth-account/tests.md](../01-auth-account/tests.md), [../03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) |

Aturan menulis dan menjalankan test (TDD, harapan dari dokumen, Mac hanya test terkait, suite penuh di GitHub Actions, Concurrency tanpa `--parallel`, Browser serial) dimiliki [../../06-testing.md](../../06-testing.md). Berkas ini hanya memetakan test domain 04. Path di bawah relatif terhadap `tests/` kecuali ditulis `resources/js/`.

## 1. TC PRD → berkas test

| TC | Skenario | Level | Berkas |
|---|---|---|---|
| TC-01 | Pilih dokter, sesi, konfirmasi dalam 4 menit | Browser | `Browser/PatientBookingFlowTest.php` |
| TC-02 | Pasien ke-6 ditolak pada kapasitas 5 | Feature | `Feature/Appointments/CreateOnlineAppointmentTest.php` |
| TC-03 | Pendaftaran ganda ditolak; batal 60 menit atau lebih boleh, kurang dari itu ditolak | Feature | `Feature/Appointments/CreateOnlineAppointmentTest.php`, `Feature/Appointments/CancelAppointmentTest.php` |
| TC-10 | Pendaftaran pasien tanpa akun (walk-in) | Feature | `Feature/Appointments/CreateStaffAppointmentTest.php`, `Feature/Appointments/WalkInTest.php`, `Feature/Appointments/CreateWalkInAppointmentTest.php` |
| TC-17 | Banyak request paralel ke satu slot tersisa | Concurrency | `Concurrency/ParallelBookingTest.php` |
| TC-18 | Dua request dari pasien yang sama | Concurrency | `Concurrency/ParallelBookingTest.php` |
| TC-19 | Batal tepat pada batas 60 menit dan sesudahnya | Feature | `Feature/Appointments/CancelAppointmentTest.php` (dataset `batas waktu pembatalan mandiri`) |
| TC-20 | Ubah jadwal saat sesi tujuan hampir penuh; pendaftaran lama tidak hilang | Feature | `Feature/Appointments/RescheduleAppointmentTest.php` |
| TC-36 | Pasien lain, petugas di luar cakupan, dan ID acak tidak mendapat data (IDOR) | Feature | lihat §2 |
| TC-39 | Dua anggota keluarga dan pemilik akun di sesi yang sama | Feature, Browser | `Feature/Appointments/FamilyBookingTest.php`, `Feature/Patients/FamilyMemberTest.php`, `Browser/FamilyMemberFlowTest.php` (data keluarga dimiliki [../01-auth-account/tests.md](../01-auth-account/tests.md)) |
| TC-40 | Daftar beberapa sesi sekaligus | Feature | `Feature/Appointments/CreateOnlineAppointmentTest.php` |
| TC-41 | Petugas menyetujui dan menolak | Feature | `Feature/Appointments/ApproveAppointmentTest.php`, `Feature/Appointments/RejectAppointmentTest.php` |
| TC-42 | Pending saat sesi mulai masih bisa disetujui; sesi selesai: batal otomatis | Feature | `Feature/Appointments/ApproveAppointmentTest.php`, `Feature/Appointments/CancelUndecidedAppointmentsTest.php` |
| TC-45 | Walk-in saat kuota penuh menampilkan sesi alternatif | Feature | `Feature/Appointments/CreateStaffAppointmentTest.php`, `Feature/Appointments/WalkInTest.php` |
| TC-46 | Pendaftaran 12 bulan ke depan diterima, lebih dari itu ditolak | Feature | `Feature/Appointments/CreateOnlineAppointmentTest.php`; penerbitan sesi: `Feature/Schedules/GenerateSessionsTest.php` ([../03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md)) |
| TC-50 | Dokter tanpa asisten menjalankan semua alur | Feature | `Feature/Access/DoctorWithoutAssistantTest.php`, `Feature/Queue/QueueActionHttpTest.php` (bagian antrean: [../05-queue/tests.md](../05-queue/tests.md)) |
| TC-54 | Pendaftaran oleh petugas langsung Terdaftar dan bernomor antrean | Feature | `Feature/Appointments/CreateStaffAppointmentTest.php` |

ID kebutuhan lama → berkas test (hasil pencarian label `BOOK-xx` di `tests/`; hanya berkas PHP, test Vitest ada di §2.2). Kolom "Diuji di" pada [spec.md §3](spec.md#3-kebutuhan) menautkan tabel ini.

| ID | Berkas test |
|---|---|
| BOOK-01 | `Feature/Appointments/OnlineBookingHttpTest.php`, `Feature/Appointments/InactivePracticeBookingTest.php`, `Feature/Schedules/PublicScheduleTest.php`, `Browser/PatientBookingCreateTest.php`, `Browser/PublicScheduleFlowTest.php` |
| BOOK-02 | `Feature/Appointments/CreateOnlineAppointmentTest.php`, `Feature/Database/AppointmentsSchemaTest.php` |
| BOOK-03 | `Feature/Appointments/CreateOnlineAppointmentTest.php`, `CreateStaffAppointmentTest.php`, `FamilyBookingTest.php`, `OnlineBookingHttpTest.php`, `PatientOverlappingBookingTest.php` (jam beririsan, [spec.md §4.3](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan)), `Concurrency/ParallelBookingTest.php`, `Concurrency/ParallelPatientOverlapTest.php` |
| BOOK-04 | `Feature/Appointments/CreateOnlineAppointmentTest.php`, `CreateStaffAppointmentTest.php`, `InactivePracticeBookingTest.php`, `Browser/PatientBookingCreateTest.php`, `Browser/StaffWalkInCreateTest.php` |
| BOOK-05 | `Feature/Appointments/CreateStaffAppointmentTest.php`, `Feature/Database/AppointmentsSchemaTest.php` |
| BOOK-06 | `Feature/Appointments/GenerateAppointmentReferenceTest.php`, `OnlineBookingHttpTest.php`, `PatientAppointmentShowTest.php`, `Feature/Patients/PatientDashboardTest.php`, `Browser/PatientAppointmentShowTest.php`, `Browser/PatientBookingFlowTest.php`, `Browser/PatientHomeTest.php` |
| BOOK-07 | `Feature/Appointments/CancelAppointmentTest.php`, `Browser/PatientAppointmentShowTest.php` |
| BOOK-08 | `Feature/Appointments/CancelAppointmentTest.php` |
| BOOK-09 | `Feature/Appointments/RescheduleAppointmentTest.php`, `InactivePracticeBookingTest.php`, `Browser/PatientAppointmentShowTest.php`, `Browser/PatientBookingCreateTest.php` |
| BOOK-10 | `Feature/Appointments/CancelAppointmentTest.php`, `RescheduleAppointmentTest.php`, `StaffAppointmentShowTest.php`, `StaffRescheduleReasonTest.php`, `Browser/StaffAppointmentShowTest.php`, `Browser/StaffWalkInCreateTest.php` |
| BOOK-11 | `Feature/Appointments/OnlineBookingHttpTest.php`, `Browser/PatientBookingCreateTest.php` |
| BOOK-12 | `Feature/Appointments/CreateOnlineAppointmentTest.php`, `CreateStaffAppointmentTest.php`, `Feature/Schedules/PublicScheduleTest.php` |
| BOOK-13 | `Feature/Appointments/CreateOnlineAppointmentTest.php` |
| BOOK-14 | `Feature/Appointments/ApproveAppointmentTest.php`, `RejectAppointmentTest.php`, `AppointmentApprovalIndexTest.php`, `Browser/AppointmentApprovalFlowTest.php`, `Browser/PatientBookingFlowTest.php` |
| BOOK-15 | `Feature/Appointments/RejectAppointmentTest.php` (label "BOOK-14/15"), `CancelAppointmentTest.php` |
| BOOK-16 | `Feature/Appointments/ApproveAppointmentTest.php`, `CancelUndecidedAppointmentsTest.php`, `Browser/AppointmentApprovalFlowTest.php` |
| BOOK-17 | `Feature/Appointments/DashboardPendingApprovalsTest.php`, `AppointmentApprovalIndexTest.php`, `ApprovalSortTest.php`, `Browser/StaffDashboardTest.php`, `Browser/AppointmentApprovalFlowTest.php`, `Browser/AssistantCalendarTest.php` |
| BOOK-18 | `Feature/Appointments/WalkInTest.php`, `Browser/StaffWalkInCreateTest.php` |
| BOOK-19 | `Feature/Appointments/CreateOnlineAppointmentTest.php`, `OnlineBookingHttpTest.php`, `Feature/Access/IdorTest.php`, `Feature/Patients/PatientDashboardTest.php`, `Browser/PatientBookingCreateTest.php` |
| REPORT-01 (dashboard petugas) | `Feature/Staff/StaffDashboardTest.php`, `Feature/Appointments/DashboardEntryTest.php`, `Feature/DashboardTest.php`, `Browser/StaffDashboardTest.php` |

Cakupan isi per berkas utama (apa yang diperiksa):

| Berkas | Yang dibuktikan |
|---|---|
| `CreateOnlineAppointmentTest` | kapasitas, pasien keluarga, rangkap sesi, batas horizon 12 bulan dari konfigurasi, efek pembuatan (status Menunggu Persetujuan, nomor referensi, event, notifikasi) |
| `OnlineBookingHttpTest` | kontrak HTTP booking pasien (flash `booking`, props halaman, akses pemilik) |
| `InactivePracticeBookingTest` | booking ditolak bila dokter atau cabang nonaktif atau pasangan praktik sudah dilepas |
| `CancelAppointmentTest` | batas waktu mandiri (inklusif cutoff, eksklusif akhir sesi), pembatalan pending sampai sesi berakhir, override petugas pada semua status sah, alasan wajib maksimum 255 karakter, rollback bila event atau audit gagal, notifikasi menunggu commit |
| `CancelUndecidedAppointmentsTest` | Action, command `app:cancel-undecided-appointments`, notifikasi, dan penjadwalan tiap menit |
| `ApproveAppointmentTest`, `RejectAppointmentTest` | persetujuan dan penolakan: kuota, nomor antrean, event, aktor, rollback, penggantian pada pending reschedule |
| `ApproveSelectedAppointmentsTest`, `SelectedAppointmentsAccessTest`, `Concurrency/ParallelSelectedAppointmentsTest` | aksi massal: urutan `created_at` lalu `id`, laporan sebagian gagal, batas jumlah ID 1 sampai `ListPagination::MAX_PER_PAGE` (50), baris luar cakupan dilewati dengan alasan netral, dua proses pada baris yang sama |
| `PatientOverlappingBookingTest` | jam beririsan per pasien ([spec.md §4.3](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan)) di enam jalur (daring, walk-in, pindah jadwal mandiri dan petugas, setujui, pulihkan): irisan satu menit ditolak, tepat bersambung diterima, lintas cabang ditolak, anggota keluarga diterima, sembilan status pendaftaran lain (hanya lima yang berjalan menolak), asal pindah jadwal dikecualikan sedangkan pendaftaran aktif lain tetap menolak, persetujuan pengganti, persetujuan massal melewati baris bentrok, teks pesan dan kunci galat per jalur, urutan kunci sesi lalu baris pasien lalu pemeriksaan irisan, satu query tanpa N+1, dan 422 per route HTTP |
| `Feature/Schedules/SessionShiftPatientOverlapTest` | geser jam atau tanggal sesi yang membuat pasien berjalan di sesi itu beririsan dengan pendaftaran aktif lain miliknya (sesi dokter lain, cabang lain) ditolak dengan pesan nama dan janji; bersambung dan pindah tanggal diterima; status yang tidak berjalan tidak menolak; sesi tidak berubah dan tidak ada audit atau notifikasi bila ditolak; urutan kunci dokter, sesi, pasien urut id |
| `RescheduleAppointmentTest` | jalur pasien (pengganti pending, asal tetap sah) dan jalur petugas (pengganti langsung, asal dibatalkan), kuota, pemilik, cakupan, rollback, dua sesi dikunci berurutan menurut id |
| `StaffRescheduleReasonTest` | alasan petugas tersimpan di audit dan event; panjang maksimum 255; alasan wajib (tanpa field, null, kosong, spasi saja = 422 kunci `reason` tanpa perubahan); jalur Inertia ikut menolak; pasien tidak diminta alasan |
| `PendingRescheduleAlertFlagTest`, `ApprovalOriginEndedTest` | penanda `has_pending_reschedule` dan `original_ended` hanya memuat status, label, dan catatan; tanpa N+1 |
| `CreateStaffAppointmentTest`, `CreateWalkInAppointmentTest`, `WalkInTest` | empat jalur walk-in, direktori pasien seluruh klinik (identitas saja), batas hasil pencarian 20, daftar sesi alternatif, sesi dikunci lebih dulu, rollback akun, pasien, nomor, dan audit |
| `WalkInRoleGateTest` | dokter murni 403 di halaman, pencarian, simpan walk-in, dan ubah jadwal petugas; asisten, Admin cabang, Superadmin tetap boleh; dokter yang juga asisten tetap menjalankan tugas asisten; flag `can_walk_in` dan `can_reschedule` |
| `AppointmentApprovalIndexTest`, `ApprovalSearchTest`, `ApprovalSortTest` | daftar persetujuan: filter, pengurutan, cari, whitelist, hitungan badge sidebar, cakupan akses |
| `PatientAppointmentShowTest`, `StaffAppointmentShowTest`, `StaffShortcutLinksTest` | detail pendaftaran: whitelist field, riwayat event, tombol sesuai status, `visit_url` dan `patient_url` menurut Policy |
| `DashboardEntryTest`, `DashboardPendingApprovalsTest`, `Feature/Staff/StaffDashboardTest`, `Feature/DashboardTest`, `Feature/HomeRedirectTest` | pengalihan `entry` menurut izin, kartu dan sesi dashboard petugas, pengingat pending, halaman tanpa akses |
| `Feature/Polling/MyAppointmentStatusTest` | polling status pendaftaran milik pasien |
| `GenerateAppointmentReferenceTest`, `Feature/Numbering/ReserveNextNumberTest` | format `BK-YYYYMMDD-NNNN`, urutan per kunci, upsert di dalam transaksi pemanggil, pemanggilan tanpa transaksi ditolak, rollback membatalkan kenaikan angka |
| `AppointmentFactoryNumberTest`, `Concurrency/FactoryNumberingTest` | nomor referensi factory memakai urutan yang sama dengan aplikasi (pendaftaran factory dan aplikasi di tanggal yang sama tanpa bentrok), kunci mengikuti tanggal sesi menurut zona cabang, nomor eksplisit dihormati, `make()` dan `raw()` belum bernomor, factory aman tanpa transaksi test |
| `RecordAppointmentEventTest` | pencatatan `appointment_events`: status berubah dan urutan diubah, asal boleh null untuk status awal, aktor dan alasan opsional, ikut rollback transaksi pemanggil |
| `Feature/Database/AppointmentsSchemaTest`, `AppointmentEventsSchemaTest`, `AppointmentSessionsSchemaTest`, `NumberSequencesSchemaTest` | kolom, indeks, FK, dan relasi dua arah `appointment_sessions.current_appointment_id` |

Bagian yang belum punya test:

| Aturan | Keadaan |
|---|---|
| Kartu pengingat “perlu ditangani”, jenis sesi berpasien (PK-26, D-692, D-693): sesi bertanda yang punya pendaftaran pemakai kuota dan hari sesinya belum berakhir; baris keluar bila tidak lagi ada pemakai kuota, sesi Dibatalkan, hari sesi berakhir, atau penanda dikosongkan (sesi digeser ke dalam jam buka lewat PATCH; jumlah query dashboard tetap dan anggaran `StaffDashboardData::build` tetap 12, D-670) (sesi hari ini yang jamnya lewat tetap tampil sampai tengah malam cabang; sesi lintas tengah malam sampai `ends_at`); lingkup `schedules.manage`; kunci prop tidak ada bagi pengguna tanpa izin itu; paling banyak lima baris dengan `total` semua baris; tanpa nama pasien; tautan "Lihat sesi" dapat dibuka asisten, Admin cabang, dan dokter ([spec.md §4.13.6](spec.md#413-dashboard-petugas)) | `Feature/Appointments/DashboardNeedsAttentionTest.php` (isi baris persis, hitungan pemakai kuota, semua alasan, batas hari WIB dan WIT, lingkup, urutan dan batas lima, tepat satu query), `Feature/Schedules/SessionNotPassedScopeTest.php` (`scopeNotPassed` = `! hasPassed` pada kasus batas dua zona), `Feature/Schedules/SessionBranchTodayZonesTest.php` (awal hari lokal WIB, WITA, WIT dari `BranchTimezone`), `Feature/Calendar/AssistantCalendarNeedsAttentionTest.php` (prop yang sama di kalender, asisten tanpa praktik itu, tanpa izin, anggaran query, baris hilang setelah sesi digeser dengan jumlah query tetap), `Feature/Schedules/SessionShiftClearsAttentionTest.php` (aturan pengosongan lewat geser; milik [Jadwal dan sesi](../03-schedule-sessions/tests.md)), `components/dashboard/needs-attention-card.test.tsx` dan `pages/staff/dashboard.test.tsx` (Alert warning, baris, "Lihat sesi", kalimat sisa, tempat di bawah Pengingat). Jenis kedua: baris berikutnya. |
| Alasan wajib pada ubah jadwal petugas di semua jalur ([spec.md](spec.md) §4) | `Feature/Appointments/StaffRescheduleReasonTest.php` (server menolak tanpa alasan di jalur JSON dan Inertia, pasien tetap tanpa alasan), `components/booking/reschedule-confirm-dialog.test.tsx` (kolom wajib, tombol nonaktif, galat di bawah kolom), `Browser/StaffWalkInCreateTest.php` (isi alasan lalu "Ubah jadwal"; galat server tampil di dialog) |
| Pembatalan otomatis pendaftaran berjalan saat sesi dibatalkan, dan notifikasi website ke pasien | `Feature/Schedules/CancelSessionTest.php`, `Concurrency/ParallelSessionCancellationTest.php`; sesi Dibatalkan menolak persetujuan dan pindah jadwal: `Feature/Appointments/ApproveAppointmentTest.php`, `Feature/Appointments/RescheduleAppointmentTest.php` |
| Pemberitahuan WhatsApp ke pasien saat sesi dibatalkan | `tests/Feature/Notifications/Whatsapp/Triggers/SessionCancelWhatsappTest.php` (D-857). |
| Kuota kembali bila pasien Tidak Hadir; pasien Tidak Hadir tetap ditolak mendaftar ulang di sesi yang sama (BOOK-03); pemulihan ke sesi penuh perlu konfirmasi (PK-35, D-639, D-640) | `Unit/Enums/AppointmentStatusTest.php` (tiga predikat), `Feature/Queue/MarkNoShowTest.php` (kuota dibuka, daftar daring dan walk-in, Budi tetap ditolak), `Feature/Queue/MarkSelectedAppointmentsNoShowTest.php`, `Feature/Queue/RestoreAppointmentToQueueTest.php` (sesi penuh, konfirmasi, Terlambat, urutan irisan); penggantian harapan lama di `CreateOnlineAppointmentTest`, `CreateStaffAppointmentTest`, `OnlineBookingHttpTest`, `SessionSummaryTest`, `PublicScheduleTest`, `AssistantCalendarPageTest`, `SessionChangedTest`, `UpdateSessionTest`, `StaffDashboardTest`, `AppointmentsSchemaTest`; dashboard dan laporan tidak berubah (`StaffDashboardTest`, `OperationalReportTest`) |
| Notifikasi WhatsApp untuk setuju, tolak, pindah, batal, dan tidak hadir | `tests/Feature/Notifications/Whatsapp/Triggers/` (`ApproveWhatsappTest.php`, `RejectWhatsappTest.php`, `RescheduleByStaffWhatsappTest.php`, `CancelByStaffWhatsappTest.php`, `NoShowWhatsappTest.php`); kanal `database` diuji terpisah. Pemilik topik: [../09-notifications/tests.md](../09-notifications/tests.md) dan [../12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md). |
| Kartu “perlu ditangani” memuat pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat (`ends_at` dan hari sesi, termasuk perpanjangan sesi lintas tengah malam, sudah berakhir) dengan dua aksi saja, Tandai Tidak Hadir dan Pindah jadwal (juga untuk pasien Menunggu; aksi tampil hanya bagi pemegang haknya dan tidak untuk dokter murni; alasan wajib dan pemberitahuan mengikuti [§4.7](spec.md#47-ubah-jadwal) dan [§4.10](spec.md#410-pemberitahuan-ke-pasien-aksi-mana-yang-memicu)), tanpa Batalkan, Panggil, dan Selesai; baris keluar setelah ditandai Tidak Hadir atau dipindah; status pasien tidak diubah otomatis ([spec.md §4.13.6](spec.md#413-dashboard-petugas); perilaku antrean di [../05-queue/tests.md](../05-queue/tests.md#2-test-wajib-keamanantampilan)) | `Feature/Appointments/DashboardRemainingPatientsTest.php` (whitelist baris, status yang tampil, lingkup, urutan dan batas lima, satu query, kunci tidak ada tanpa izin, `can_reschedule` per baris), `Feature/Appointments/StaffCancelPassedSessionTest.php` (Batalkan petugas 422 kunci `status`, jalur lain tidak terkena), `Feature/Appointments/StaffRescheduleRemainingTest.php` (Menunggu hanya pada sesi lewat), `Feature/Appointments/StaffRescheduleStartDateTest.php` (tanggal awal halaman ubah jadwal petugas, D-697), `Feature/Appointments/StaffAppointmentShowRemainingTest.php` (flag detail), `components/dashboard/needs-attention-card.test.tsx`, `components/queue/mark-no-show-dialog.test.tsx`, `components/appointments/staff-appointment-actions.test.tsx` (tampilan, aksi, dialog dengan kalimat server, fokus). |
| Keterangan jadwal mundur untuk pasien (kalimat baku di [05-queue/ui.md §4](../05-queue/ui.md#4-teks-ui-khusus-domain)) pada kartu "Antrean hari ini", detail pendaftaran pasien, kartu sesi jadwal publik, dan kartu sesi halaman mendaftar pasien, tanpa alasan ([spec.md §4.14](spec.md#414-keterlambatan)) | `components/appointments/queue-today.test.tsx` (kalimat dari satu sumber), `components/appointments/queue-today-card.test.tsx` (kartu pasien), `components/booking/session-card.test.tsx`, `components/booking/live-session-card.test.tsx`, `components/booking/session-summary.test.tsx`, `components/appointments/session-picker.test.tsx` (`showDelay`, kalimat tanpa alasan), Browser `QueuePollingTest.php` (kartu pasien ikut polling, alasan dan catatan tidak bocor) dan `PublicScheduleFlowTest.php` (jadwal publik). Test toleransi, rumus Terlambat, dan penandaan oleh scheduler dimiliki [../05-queue/tests.md](../05-queue/tests.md); belum ada test untuk aturan penandaan Terlambat yang memakai jadwal mundur ([spec.md §4.14](spec.md#414-keterlambatan) butir 2). |

## 2. Test wajib keamanan/tampilan

### 2.1 Keamanan (TC-36 dan aturan otorisasi)

Dasar aturan: [../../04-security-privacy.md](../../04-security-privacy.md#otorisasi-berlapis).

| Yang dijaga | Berkas | Isi |
|---|---|---|
| IDOR route pendaftaran | `Feature/Access/IdorTest.php`, dataset `route pembatalan pendaftaran`, `route ubah jadwal pendaftaran`, `route keputusan pendaftaran`, `route polling pasien berparameter`, `route halaman pasien petugas` | pasien lain, petugas di luar praktik, dan ID tidak ada ditolak tanpa membocorkan keberadaan |
| IDOR identitas pada body atau query | `Feature/Access/IdorTest.php`, dataset `identitas walk-in` dan `identitas booking online` | ID pasien, akun, dan sesi di body atau query tidak membuka data di luar cakupan |
| Aksi massal | `Feature/Appointments/SelectedAppointmentsAccessTest.php` | tamu diarahkan ke login, akun tanpa izin 403, ID praktik lain dan ID tidak ada dilewati dengan alasan sama |
| Walk-in | `Feature/Appointments/WalkInTest.php` | kedua izin wajib termasuk Superadmin (role saja tidak cukup), gerbang password dan consent, direktori seluruh klinik hanya identitas, pasangan asisten ditutup segera saat dicabut |
| Peran dokter murni | `Feature/Appointments/WalkInRoleGateTest.php` | 403 untuk walk-in dan ubah jadwal petugas; setuju, tolak, dan batal tetap boleh (diuji di `ApproveAppointmentTest`, `RejectAppointmentTest`, `CancelAppointmentTest`) |
| Dokter tanpa asisten | `Feature/Access/DoctorWithoutAssistantTest.php` | semua alur milik 04 yang boleh bagi dokter berjalan tanpa asisten |
| Detail pendaftaran | `Feature/Appointments/PatientAppointmentShowTest.php`, `StaffAppointmentShowTest.php` | hanya pemilik atau petugas berizin; response whitelist |
| Daftar persetujuan | `Feature/Appointments/AppointmentApprovalIndexTest.php` | whitelist field, cakupan praktik, hitungan sidebar |
| Praktik nonaktif | `Feature/Appointments/InactivePracticeBookingTest.php` | booking ditolak; Superadmin tetap bisa mencari, pendaftaran baru ditolak |

### 2.2 Tampilan dan aksesibilitas

Syarat umum (kontras, fokus keyboard, 390/768/1440 px) dimiliki [../../design/06-accessibility.md](../../design/06-accessibility.md) dan [ui.md](ui.md) §6.

| Halaman atau komponen | Browser | Vitest |
|---|---|---|
| Booking pasien `patient/booking/create`: dua panel, alert masalah, checklist, keyboard | `Browser/PatientBookingCreateTest.php`, `Browser/PatientBookingFlowTest.php` | `resources/js/pages/patient/booking/create.test.tsx`, `components/booking/booking-checklist.test.tsx`, `date-strip.test.tsx`, `doctor-chip.test.tsx`, `session-card.test.tsx`, `live-session-card.test.tsx`, `session-summary.test.tsx` |
| Sheet sukses `booking-summary-sheet` (fokus kembali saat ditutup) | `Browser/PatientBookingFlowTest.php` | `components/booking/booking-summary-sheet.test.tsx` |
| Ubah jadwal pasien dan petugas: pemilihan sesi, validasi, dialog ringkasan | `Browser/PatientBookingCreateTest.php`, `Browser/StaffAppointmentShowTest.php` | `components/booking/reschedule-confirm-dialog.test.tsx`, `reschedule-current-card.test.tsx`, `reschedule-notice.test.tsx` |
| Walk-in petugas `staff/walk-in/create`: tiga cara memilih identitas, sesi alternatif, validasi, ringkasan, dialog pasien mirip | `Browser/StaffWalkInCreateTest.php` | `pages/staff/walk-in/create.test.tsx`, `components/booking/walk-in-patient-field.test.tsx` |
| Beranda pasien `patient/dashboard` dan pengalihan `/dashboard` | `Browser/PatientHomeTest.php`, `Browser/FirstPageNoAccessFlowTest.php` | `pages/patient/dashboard.test.tsx` |
| Detail pendaftaran pasien | `Browser/PatientAppointmentShowTest.php` | `pages/patient/appointments/show.test.tsx`, `components/appointments/appointment-*.test.tsx` |
| Detail pendaftaran petugas | `Browser/StaffAppointmentShowTest.php` | `pages/staff/appointments/show.test.tsx`, `components/appointments/staff-appointment-*.test.tsx`, `staff-cancel-appointment-dialog.test.tsx` |
| Persetujuan: daftar, sheet detail, dialog tolak, badge sidebar, tanda asal sudah berakhir | `Browser/AppointmentApprovalFlowTest.php`, `Browser/ApprovalOriginEndedFlowTest.php` | `pages/staff/approvals/index.test.tsx`, `components/appointments/approval-*.test.tsx` |
| Aksi massal (bar, dialog, fokus) | `Browser/SelectedAppointmentsActionsTest.php` | `components/appointments/selected-appointments-bar.test.tsx`, `selected-appointments-dialog.test.tsx` |
| Dashboard petugas (kartu, pengingat, daftar sesi) | `Browser/StaffDashboardTest.php`, `Browser/ResponsiveLayoutTest.php` (kasus lengkap dan keadaan kosong) | `pages/staff/dashboard.test.tsx`, `components/dashboard/today-session-list.test.tsx` |
| Daftar operasional petugas dan tombol buka baris | `Browser/StaffOperationalListsTest.php` | `resources/js/components/row-open-button.test.tsx` |
| Tinggi kartu detail yang sebaris | `Browser/PatientAppointmentShowTest.php`, `Browser/StaffAppointmentShowTest.php` | Browser mengukur elemen Card sesungguhnya (`getBoundingClientRect`), bukan perkiraan |
| Teks petunjuk di kolom Alasan pembatalan petugas (`aria-describedby` ke petunjuk dan galat) | `Browser/StaffAppointmentShowTest.php` | `components/appointments/staff-cancel-appointment-dialog.test.tsx` |
| Ukuran target sentuh 44 px | `Browser/TouchTargetSizeTest.php` (dimiliki design) | tidak ada |

Alur booking harus bisa diselesaikan dengan keyboard dan fokus selalu terlihat; pemeriksaannya tercatat di `Browser/PatientBookingFlowTest.php` dan `Browser/PatientBookingCreateTest.php`.

## 3. Pola khusus domain

### 3.1 Test konkurensi (proses paralel)

- `Concurrency/ParallelBookingTest.php` memanggil Action yang sama dengan controller lewat skrip di `tests/Support/`, memakai `Process::pool` dengan banyak proses ke satu slot tersisa, lalu menghitung hasil di database. Dua kasus: pasien berbeda (TC-17) dan pasien sama (TC-18). Yang diperiksa: jumlah pendaftaran aktif tidak melebihi kuota, tidak ada pendaftaran ganda, jumlah event, versi antrean sesi, dan pesan penolakan. Hanya `ValidationException` berkey booking yang dihitung sebagai penolakan.
- `Concurrency/ParallelPatientOverlapTest.php` (skrip `tests/Support/attempt-overlap-booking.php`, pola yang sama): dua proses mendaftarkan pasien yang sama ke dua sesi berbeda yang beririsan, hanya satu diterima dan yang lain ditolak dengan kunci `patient_id`; dan satu proses menggeser jam sesi pasien itu bersamaan dengan proses yang mendaftarkannya ke sesi lain, tidak keduanya lolos, tanpa 500 atau deadlock.
- `Concurrency/ParallelSessionCancellationTest.php` (skrip `tests/Support/attempt-session-cancellation.php`, pola yang sama): pembatalan sesi lawan Panggil, tepat satu diterima dan sesi Dibatalkan tidak punya pasien Sedang Diperiksa; dan pembatalan sesi lawan pendaftaran daring, tidak ada pendaftaran berjalan yang tertinggal di sesi Dibatalkan. Keduanya dijalankan dengan dua urutan mulai, tanpa 500 atau deadlock.
- `Concurrency/ParallelAppointmentLockOrderTest.php` (skrip `tests/Support/attempt-appointment-lock-order.php`, D-691): empat pasangan, tiap pasangan diulang tiga kali: batal pendaftaran petugas lawan geser jam sesi, batal pendaftaran petugas lawan Panggil pasien lain, pindah jadwal petugas ke sesi dokter lain lawan geser jam sesi asal, dan setujui pengganti lawan geser jam sesi asal. Pemegang sesi berhenti sesudah mengunci sesi sampai lawannya memegang dokter (paling lama satu detik; sesudah perbaikan lawan menunggu kunci dokter). Yang diperiksa: tidak ada galat server (deadlock 1213), pendaftaran yang dituju berhasil, lawan berhasil atau ditolak galat validasi berkunci yang benar, dan sesi hanya bergeser bila geser berhasil. Test urutan query di `CancelAppointmentTest.php` dan `RescheduleAppointmentTest.php` memeriksa bacaan id, kunci bersama dokter, kunci bersama cabang, lalu kunci sesi.
- `Concurrency/ParallelSelectedAppointmentsTest.php`: dua proses aksi massal (setujui dan tandai tidak hadir) pada baris yang sama; tiap baris diproses sekali, nomor antrean unik, `queue_version` naik sebanyak baris yang berhasil, event sebanyak baris, tidak ada 500.
- Test Concurrency commit data sungguhan dan wajib memakai database bernama persis `toothfairy_poli_gigi_testing`. Jangan jalankan dengan `--parallel`. Cara menjalankan: [../../06-testing.md](../../06-testing.md#cara-menjalankan).

### 3.2 Test penguncian dan rollback

- Test Action yang menulis (`CancelAppointmentTest`, `CreateStaffAppointmentTest`, `WalkInTest`, `RescheduleAppointmentTest`, `ApproveAppointmentTest`) memeriksa bahwa SELECT pertama dalam transaksi mengunci baris sesi sebelum membaca pasien atau pendaftaran (`PatientOverlappingBookingTest` menambahkan: query kedua mengunci baris pasien sebelum pemeriksaan irisan), dan bahwa kegagalan event atau audit membatalkan seluruh perubahan.
- Test notifikasi memeriksa bahwa notifikasi dikirim sesudah commit terluar dan payload serta penerima dibekukan saat dikirim; rollback luar membuang audit, event, nomor versi, dan callback.
- Nomor referensi: `ReserveNextNumberTest` memeriksa bahwa pemanggilan di luar transaksi ditolak sebelum query dijalankan.
- Pendaftaran factory ikut memesan nomor di `number_sequences` ([data.md §5](data.md#5-seederfactory-terkait)). Test yang membuktikan "nomor ikut batal bila pendaftaran gagal" ([data.md §2](data.md#2-invarian) butir 5) membandingkan isi `number_sequences` (semua kunci dan `last_number`) sebelum dan sesudah aksi yang ditolak, bukan menegaskan tabel kosong (contoh `CreateOnlineAppointmentTest` TC-02, `CreateStaffAppointmentTest` TC-45, `WalkInTest` kegagalan booking).

### 3.3 Test kontrak data (whitelist dan tanpa N+1)

- Resource pasien dan petugas diuji sebagai whitelist: field yang tidak terdaftar tidak boleh muncul (`PatientAppointmentShowTest`, `StaffAppointmentShowTest`, `AppointmentApprovalIndexTest`, `StaffShortcutLinksTest`, `PendingRescheduleAlertFlagTest`, `ApprovalOriginEndedTest`).
- Bukti tanpa N+1 memakai pola umum di [../../06-testing.md](../../06-testing.md#konvensi): `Model::preventLazyLoading` aktif, panaskan satu permintaan, lalu bandingkan `DB::getQueryLog()` halaman kecil dengan halaman penuh. Contoh di domain ini: `ApprovalOriginEndedTest`, `ApproveSelectedAppointmentsTest` (biaya query massal naik persis satu Action per baris tambahan), `StaffShortcutLinksTest`, `Feature/Staff/StaffDashboardTest.php` (agregasi SQL dan batas tetap).

### 3.4 Dataset dan pola test lain

- Pemicu WhatsApp pada setujui, tolak, batal oleh petugas, pindah jadwal oleh petugas, setujui terpilih, dan batal otomatis diuji di `tests/Feature/Notifications/Whatsapp/Triggers/` (daftar berkas: [../09-notifications/tests.md](../09-notifications/tests.md) §3.2). Test lama yang mem-POST ke route aksi itu menambahkan `whatsapp_send` (`false`) ke payload, dan test yang memanggil Action langsung memberi `new WhatsappSendChoice(false, null)`; harapan lamanya tidak berubah.

- Batas waktu pembatalan memakai dataset `batas waktu pembatalan mandiri` (status, jam, diizinkan atau tidak, pesan): cutoff inklusif, akhir sesi eksklusif. Nilai cutoff dibaca dari konfigurasi, tidak ditulis keras di test.
- Daftar sesi alternatif walk-in: kuota penuh mengembalikan JSON 422 dengan daftar alternatif serta flash validasi Inertia standar; kuota penuh tanpa alternatif membawa pesan persis dan daftar kosong.
- Pendaftaran uji hari ini, titipan, dan riwayat `NearNowScheduleSeeder` diuji di `tests/Feature/Database/NearNowScheduleSeederTest.php`, `NearNowScheduleSeederAppointmentDataTest.php`, dan `NearNowScheduleSeederRulesTest.php`. Cakupan seeder dan batas lingkungannya ada di [Jadwal dan sesi](../03-schedule-sessions/data.md#5-seederfactory-terkait).
- Tanggal dan jam dibekukan dengan `travelTo` pada test batas waktu; pada test Concurrency jam dikirim ke skrip di `tests/Support/` lewat stdin dan dibekukan dengan `Date::setTestNow`.
- Tes polling dan penandaan Terlambat dimiliki [../05-queue/tests.md](../05-queue/tests.md).
