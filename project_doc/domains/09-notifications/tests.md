# 09-notifications · tests

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: test mana yang membuktikan kebutuhan notifikasi in-app dan lonceng, test keamanan dan tampilan yang wajib, test apa yang disepakati untuk pemberitahuan WhatsApp yang belum dibuat, dan di mana pola test "notifikasi setelah commit" ditulis. |
| Sumber kebenaran | `tests/Feature/Notifications/`, `tests/Feature/Polling/NotificationUnreadCountTest.php`, `tests/Feature/Access/IdorTest.php`, `tests/Browser/NotificationPanelTest.php`, `resources/js/components/notifications/notification-bell.test.tsx`, serta test per Action pemicu (§1) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) §3, [backend.md](backend.md), [ui.md](ui.md), [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) §3, [06-testing.md](../../06-testing.md) §Pola Browser dan §Konvensi |

Cara menjalankan test (lokal ringan, suite penuh di CI): [06-testing.md](../../06-testing.md) §Cara menjalankan dan §CI. Test WhatsApp tidak pernah menyambung ke WhatsApp sungguhan (socket palsu); lihat [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md).

## 1. TC PRD → berkas test

Nomor baris menunjuk judul `it(...)` pada `52c8d6b`.

| ID PRD | Berkas test | Yang dibuktikan |
|---|---|---|
| LIVE-01 | `tests/Feature/Notifications/MarkNotificationReadTest.php:147` | Prop panel: paling banyak 20 milik pengguna, whitelist enam field, urutan |
| LIVE-01 | `MarkNotificationReadTest.php:175,202` | Tujuh kelas pendaftaran/sesi memakai URL server menurut peran; tanpa objek atau kelas tak dikenal → `url` null; tamu dan pengguna tanpa notifikasi → `[]` |
| LIVE-01 | `MarkNotificationReadTest.php:220,243,263` | URL delegasi dan perubahan medis hanya bila `viewAny` lolos, tanpa query otorisasi per baris |
| LIVE-01 | `tests/Browser/NotificationPanelTest.php:84` | Lonceng membuka panel di tempat lewat partial reload; fokus, Tab, Esc |
| LIVE-03 | `tests/Feature/Polling/NotificationUnreadCountTest.php:19` | `unread_count` integer, hanya `read_at` kosong milik pengguna login, tanpa payload |
| LIVE-03 | `MarkNotificationReadTest.php:134` | Request biasa dan partial lain tidak memuat prop `notifications` dan tidak membaca tabel |
| LIVE-03 | `resources/js/components/notifications/notification-bell.test.tsx:140` | Jumlah dari polling 10 detik |
| LIVE-04 | `MarkNotificationReadTest.php:51,70` | Tandai satu dan semua: redirect kembali dengan flash `unread_count` seluruh unread, tanpa toast, klik ulang idempoten |
| LIVE-04 | `NotificationPanelTest.php:126`, `notification-bell.test.tsx:376,405,420,430,450` | Angka dari respons POST tanpa menunggu polling; panel tetap terbuka bila tanpa objek; nilai terbaru menang |
| LIVE-07 (fondasi, D-841, D-842, D-843, D-851) | `tests/Feature/Notifications/Whatsapp/AppointmentWhatsappRecipientsTest.php` | Penerima per kombinasi aturan, pilihan petugas, nomor sama beda bentuk, akun induk tanpa HP, 20 pasien tanpa N+1 |
| LIVE-07 | `WhatsappNotificationSenderTest.php` | Pengirim: cabang tanpa sesi → `main`; cabang punya sesi (tersambung, terputus, perlu scan QR) → `branch:<id>`; sesi cabang lain tidak dihitung |
| LIVE-07 | `QueueAppointmentWhatsappTest.php` | Satu job dan satu baris kaitan per nomor, `request_id` unik, potret jadwal tetap, job baru terdaftar sesudah commit, rollback membuang job dan baris, pasien tanpa nomor 0 pesan, tanpa nomor lengkap dan teks di tabel, kiriman otomatis |
| LIVE-07 | `SendAppointmentWhatsappJobTest.php` | Kirim ke `POST /internal/messages` dengan pengirim yang benar, `sender` terisi, layanan menolak atau `sessions()` gagal → catatan `failed` + lonceng tanpa melempar, job terenkripsi `tries = 1` |
| LIVE-07 | `SendAppointmentWhatsappJobTest.php` | `RuntimeException` tetap dilempar dan memicu satu lonceng per penerima (peminta atau dokter dan asisten aktif cabang) tanpa isi pesan, nomor atau alasan. Tidak ada catatan percobaan buatan. `failed()` tidak menggandakan lonceng setelah layanan gagal dan selesai tanpa galat baru bila kaitan tidak ada. |
| LIVE-07 | `AppointmentWhatsappFailedNotificationTest.php` | Teks dan `data` lonceng, penerima petugas atau dokter+asisten aktif pasangan dokter-cabang, `NotificationResource` memberi `staff.appointments.show` |
| LIVE-07 | `WhatsappNotificationFinalReportTest.php` | Gagal final → satu lonceng; laporan ganda, nomor percobaan berbeda, dan gagal antrean + gagal final tetap satu; `accepted_by_client`, `kind = otp`, `request_id` tak dikenal tanpa lonceng; lewat rute bertanda tangan |
| LIVE-07 (pesan ditutup karena jawaban "tidak boleh") | `WhatsappNotSentBellTest.php` | Kabar yang sudah tidak berlaku (`superseded`, `session_passed`, `delay_changed`) tanpa lonceng dan `failure_notified_at` kosong; nomor kosong atau berganti satu lonceng; DISETUJUI atau DIPINDAHKAN yang ditutup `appointment_changed` melonceng hanya bila tanpa pesan pengganti, pasien belum check-in, dan bukan perubahan oleh pasien sendiri; rantai dari ujungnya tepat satu lonceng; laporan ganda tetap satu |
| LIVE-07 (pemeriksaan sebelum kirim) | `WhatsappMessageCheckTest.php`, `AppointmentWhatsappValidityTest.php`, `WhatsappFreshMessageCheckTest.php`, `tests/Unit/Enums/WhatsappNotSentReasonTest.php` | Kabar DISETUJUI dan DIPINDAHKAN tetap boleh bila pasien Terlambat dan belum check-in; pesan segar dari setiap pemicu dijawab boleh; rincian per berkas di [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) |
| LIVE-07 | `AppointmentWhatsappMessageSchemaTest.php`, `AppointmentWhatsappMessageRetentionTest.php` | Bentuk tabel kaitan; pembersihan masa simpan menghapus catatan pengiriman lama tetapi tidak baris kaitan (D-851) |
| SCHED-12, TC-16 | `tests/Feature/Schedules/SessionChangedTest.php:33,97,109,133,183,218,237,252,264` | `SessionChanged` sesudah commit, tanpa kapasitas-saja, per status pemakai kuota, per transisi selain pembatalan, akun keluarga satu per pasien, rollback, payload dibekukan; milik [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) |
| SCHED-12 (sesi dibatalkan) | `tests/Feature/Schedules/CancelSessionTest.php:311,333,343,361,379,396`, `SessionChangedTest.php:151` | `AppointmentCancelledWithSession`: teks persis di tiga zona, jam lama, satu per pendaftaran, tanpa akun dilewati, sesudah commit, rollback, tanpa `SessionChanged`; perubahan jam tetap `SessionChanged` |
| BOOK-16, TC-42 | `tests/Feature/Appointments/CancelUndecidedAppointmentsTest.php:31,112,123,137` | Pembatalan otomatis: aktor sistem, event, kuota, notifikasi; dua kali jalan tidak menggandakan; satu per pasien termasuk keluarga; penerima pemilik terkini tanpa fallback pasien offline |
| TC-41 | `tests/Feature/Appointments/ApproveAppointmentTest.php:189,199,226,239` | Keputusan disetujui dan ditolak: notifikasi setelah commit, payload dibekukan, rollback membuang callback, penerima pemilik terkini |
| TC-41 (cabang aksi lain) | `tests/Feature/Appointments/CancelAppointmentTest.php:166,282`, `RescheduleAppointmentTest.php`, `ApproveSelectedAppointmentsTest.php:46` | Pembatalan petugas, pindah jadwal, dan aksi massal memanggil Action yang sama sehingga notifikasi sama dengan satu-satu |
| MED-07, MED-10 | `tests/Feature/FollowUps/SaveFollowUpTest.php:175,193,210,218,235` | `FollowUpScheduled`: dibuat, diubah nyata, dibatalkan; tidak saat selesai atau no-op; pasien tanpa akun tanpa notifikasi; setelah commit; audit gagal tidak mengirim |
| PRD §5.6 butir 6 | `tests/Feature/MedicalRecords/RequestMedicalRecordChangeTest.php:156,226`, `ReviewMedicalChangeRequestTest.php:69,121,228` | Notifikasi pengajuan dan keputusan perubahan medis, termasuk konflik dan rollback |
| PRD §5.6 butir 7, ACCESS-10 | `tests/Feature/Assistants/MedicalEditDelegationRequestTest.php:60,190,198,231,362,382` | Notifikasi permintaan delegasi: pengajuan, setuju, tolak (catatan wajib), setelah commit, rollback |
| PRD §12.3 butir 5, AUTH-14 | `tests/Feature/Auth/ManualPasswordResetTest.php:222,280,306`, `ManualPasswordResetIssuedTimeTest.php:7` | `ManualPasswordResetIssued`: tanpa kode, nama penerbit, nomor, URL; satu per kode baru; waktu mengikuti zona klinik termasuk pergantian tanggal |
| TC-36 | `MarkNotificationReadTest.php:99`, `tests/Feature/Notifications/MarkNotificationAsReadTest.php:33`, `IdorTest.php:161-179` | Notifikasi milik pengguna lain dan baris morph lain: 404, `read_at` utuh |
| (Action) | `MarkNotificationAsReadTest.php:23,33,45` | `MarkNotificationAsRead` dan `MarkAllNotificationsAsRead`: satu dan semua dibaca, klik ulang menjaga waktu pertama, satu `UPDATE` tanpa mengubah notifikasi lain |

Test Vitest `notification-bell.test.tsx` per kelompok: lonceng (baris 139-189), komponen kit (190-210), memuat/kosong/gagal (211-283), isi panel (284-374), tandai dibaca (375-475).

Fondasi pemberitahuan WhatsApp (penerima, pengirim, kaitan pesan, job, lonceng gagal kirim) sudah teruji (baris LIVE-07 di atas). Pemicu di sisi server pada aksi petugas, kiriman otomatis, dan rute pratinjau penerima sudah teruji di `tests/Feature/Notifications/Whatsapp/Triggers/` (§3.2). Pesan batal sesi (D-857) teruji di `tests/Feature/Notifications/Whatsapp/Triggers/SessionCancelWhatsappTest.php`. Test lonceng sambungan ada di §3.2.

## 2. Test wajib keamanan/tampilan

**Keamanan**

| Test | Berkas | Membuktikan |
|---|---|---|
| Notifikasi asing 404 | `MarkNotificationReadTest.php:99`, `IdorTest.php:161-179` (dataset `route notifikasi berparameter`), `MarkNotificationAsReadTest.php:33` | UUID milik pengguna lain, UUID tidak ada, dan morph lain 404; isi tidak bocor; data tidak berubah |
| Gerbang global tanpa pengecualian | `MarkNotificationReadTest.php:107`, `NotificationUnreadCountTest.php:59` | Tamu 302 (JSON 401); gerbang password, persetujuan, dan onboarding tetap berlaku untuk kedua POST dan polling |
| Hitungan hanya milik sendiri | `NotificationUnreadCountTest.php:19,48` | Tidak membaca `user_id` dari input, tanpa payload, tersedia untuk semua peran login tanpa permission tambahan |
| Pembatas laju polling | `NotificationUnreadCountTest.php:72` | 120 permintaan per menit lalu 429 dengan `Retry-After`, pulih detik ke-60 |
| Whitelist dan URL server | `MarkNotificationReadTest.php:147,175,220,243,263` | Item panel hanya enam field; `data` mentah, ID akun, HP, atribut klinis tidak keluar; URL delegasi (`/staff/delegations?tab=permintaan`) dan perubahan medis dihitung server hanya bila `viewAny` lolos |
| Tanpa data klinis di notifikasi | `ManualPasswordResetTest.php:222,280`, `SaveFollowUpTest.php:175` | Kode reset tidak ada di notifikasi; payload kontrol empat kunci tanpa isi klinis, tanggal, atau URL |

**Tampilan**

| Test | Berkas | Membuktikan |
|---|---|---|
| Panel di tempat, fokus | `NotificationPanelTest.php:84` | Panel terbuka tanpa pindah halaman (penanda `window` tetap); fokus ke judul; Tab tetap di panel; Esc menutup dan fokus kembali ke lonceng; cincin fokus; `aria-haspopup` dan `aria-expanded` |
| Tandai dibaca tanpa toast | `NotificationPanelTest.php:126` | Angka dari respons POST, panel tetap terbuka, tandai semua, tanpa toast |
| Klik di luar | `NotificationPanelTest.php:171` | Panel tertutup, fokus kembali ke lonceng |
| Geometri 390 / 768 / 1440 | `NotificationPanelTest.php:193` | Ukuran dan posisi panel, radius, bayangan, tanpa gulir horizontal ([ui.md](ui.md) §6) |
| Pasien ponsel | `NotificationPanelTest.php:233` | Lonceng di top bar pasien; klik notifikasi ber-objek menandai dibaca lalu membuka detail pendaftaran |
| Komponen | `notification-bell.test.tsx:139-475` | State memuat (3 skeleton), kosong, gagal dengan "Coba lagi"; header; baris belum dibaca; judul tanpa nama pasien; tanpa footer "Lihat semua"; tandai dibaca |
| Daftar pasien terdampak di layar | `resources/js/components/sessions/affected-appointments.test.tsx`, `tests/Browser/SessionManagementFlowTest.php`, data dari server di `tests/Feature/Schedules/CancelSessionTest.php` (semuanya milik [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md)) | Daftar menampilkan HP, "Tanpa akun", "Nomor HP belum ada." dan kalimat keterangan bagi pasien tanpa akun |
| Pop-up pemberitahuan jadwal mundur | `session-delay-whatsapp-dialog.test.tsx`, `pages/staff/queue/show.test.tsx`, `tests/Browser/StaffQueueShowTest.php` | Fokus di judul dengan cincin token (diukur tidak menumpuk tombol ×) dan Enter ganda tidak mengirim, Tab pertama ke tombol dengan cincin fokus, klik luar (klik peramban nyata) tidak menutup, Esc dan × tanpa kiriman, selama Kirim berjalan "Jangan kirim" nonaktif dan Esc serta × tidak menutup, galat di dalam pop-up dengan fokus kembali ke judul, ubah alasan saja tanpa pop-up, tata letak 390 / 768 / 1440, polling tidak mengubahnya ([ui.md](ui.md) §3.3) |

Test layout lain yang memuat lonceng memakai tiruan `NotificationBell` (`resources/js/components/app-top-bar.test.tsx:19`) sehingga perubahan lonceng tidak mengubah test top bar.

## 3. Pola khusus domain

### 3.1 Pola yang berlaku sekarang

1. **Notifikasi setelah commit.** Pola test (transaksi aplikasi di dalam transaksi pembungkus, notifikasi baru ada setelah commit luar, rollback luar membuang callback, payload dan penerima dibekukan) **ditulis di [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) §3**; domain ini hanya menautkannya. Pola yang sama diterapkan test per Action pemicu di §1 (jadwal, pendaftaran, asisten, rekam medis, akun). **Pengecualian (D-947):** tiga lonceng (gagal kirim, sambungan bermasalah, sambungan pulih) ditulis di dalam transaksi yang menyimpan tandanya; testnya membuktikan bahwa penulisan lonceng yang gagal membatalkan tandanya dan percobaan berikutnya membunyikan lonceng tepat sekali, serta bahwa rollback transaksi luar membuang lonceng; bukan bahwa lonceng menunggu commit.
2. **Membuat notifikasi di test.** Baris dibuat lewat `$user->notifications()->create([...])` dengan `id` UUID, `type` nama kelas, dan `data` (tidak ada factory atau seeder notifikasi; [data.md](data.md) §5). Morph lain dibuat lewat `DB::table('notifications')->insert(...)` (`tests/Feature/Access/IdorTest.php:170-173`).
3. **Penerima dan rollback.** Pembatalan otomatis dan keputusan diuji dengan dua hal: penerima adalah pemilik akun terkini tanpa fallback ke pembuat untuk pasien tanpa akun, dan rollback luar membuang pembatalan, event, versi, serta callback (`CancelUndecidedAppointmentsTest.php:137,170,183`).
4. **Atribut `data-test`** lonceng dan panel ada di [ui.md](ui.md) §3.1; Vitest dan Browser memilih elemen lewat atribut itu.
5. **Hitungan sidebar** (misalnya "Delegasi N") bukan notifikasi; testnya di [06-clinical-records/tests.md](../06-clinical-records/tests.md).
6. **Isi pesan WhatsApp.** `tests/Feature/Notifications/Whatsapp/AppointmentWhatsappMessageTest.php` membandingkan tujuh pesan perubahan pendaftaran dengan teks persis dari [spec.md](spec.md) §4.6. Test mencakup sesi baru, tanggal dan jam lokal cabang, nama pasien, pilihan kontak, alasan wajib dan opsional, titik penutup, serta ketiadaan emoji, keluhan, NIK, alamat dan nomor referensi.

### 3.2 Harapan test untuk pekerjaan terpisah

Fondasi di §1 mencakup Penerima, Pengirim, Coba ulang, Penerima lonceng gagal dan Layanan mati. Test di §3.1 butir 6 mencakup Isi pesan dan Alasan opsional pada penyusun. Pemicu di sisi server sudah teruji di `tests/Feature/Notifications/Whatsapp/Triggers/` (`ApproveWhatsappTest`, `ApproveSelectedWhatsappTest`, `RejectWhatsappTest`, `CancelByStaffWhatsappTest`, `RescheduleByStaffWhatsappTest`, `NoShowWhatsappTest`, `CancelUndecidedWhatsappTest`, `SessionTimeChangeWhatsappTest`, `SessionCancelWhatsappTest`, `WhatsappRecipientPreviewTest`, `SessionWhatsappRecipientPreviewTest`) dan dataset `IdorTest`. Pop-up di layar petugas (D-845, D-847, D-848) teruji di Vitest `components/whatsapp/whatsapp-send-choice.test.tsx`, `whatsapp-send-dialog.test.tsx`, `hooks/use-whatsapp-recipients.test.tsx`, dan test dialog pemasangnya (tolak, batal petugas, Tidak Hadir, terpilih, ubah jadwal, Pindahkan kalender, dialog status kalender, sheet sesi), serta Browser: `AppointmentApprovalFlowTest` (tolak dengan Kirim dan dengan Jangan kirim), `SelectedAppointmentsActionsTest` (Tidak Hadir terpilih dengan pengecualian), `SessionManagementFlowTest` (ubah jam sesi dengan dialog dan tanpa pendaftar; batal sesi dengan dialog, centang per pasien, dan sesi kosong), `AssistantCalendarV2Test` (Setujui dari kalender, reload dijeda). Pop-up JADWAL MUNDUR teruji di Vitest `components/whatsapp/session-delay-whatsapp-dialog.test.tsx` dan `pages/staff/queue/show.test.tsx`, serta Browser `StaffQueueShowTest` (§2 Tampilan).

Harapan diambil dari keputusan, bukan dari kode. Test ditulis lebih dulu dan harus merah sebelum kode ([06-testing.md](../../06-testing.md) §Strategi).

| Hal | Harapan | Jenis |
|---|---|---|
| Pop-up petugas | Aksi setujui, tolak, pindah, batal, tidak hadir, ubah jam sesi, batal sesi (D-857, `SessionCancelWhatsappTest`): bila field konfirmasi "kirim" dikirim, job WhatsApp dibuat sesuai pilihan; "jangan kirim" tidak membuat pesan; notifikasi in-app tetap dibuat | Feature |
| Pop-up | Tampil, bawaan "Kirim", menampilkan nama dan nomor tujuan, fokus keyboard | Vitest dan Browser |
| Pop-up banyak pasien | Aksi setujui terpilih, Tandai Tidak Hadir terpilih, ubah jam sesi, dan batal sesi menampilkan satu pop-up berisi semua pasien terdampak; pasien yang dikecualikan tidak dibuatkan job WhatsApp tetapi tetap mendapat notifikasi in-app | Feature; pop-up: Vitest dan Browser |
| Alasan opsional | Ubah jam sesi dan batal sesi: Alasan terisi → baris Alasan ada di pesan; kosong → tanpa baris Alasan | Feature |
| Kiriman otomatis | Batal otomatis karena belum disetujui → pesan WhatsApp otomatis; Terlambat → tidak ada pesan; pembatalan oleh pasien sendiri → tidak ada pesan | Feature |
| Pratinjau penerima | Dua route baca (D-853): bentuk JSON empat profil pasien, id cabang lain dibuang dan dihitung `not_found_count`, 403 tanpa izin, tanpa NIK, alamat, nomor referensi, atau keluhan, jumlah query tetap untuk 50 id, 429 pada permintaan ke-61 dalam semenit, route sesi `time` dan `cancel` memberi himpunan status yang benar | Feature |
| Penerima | Dataset setiap kombinasi aturan penerima (milik [01-auth-account/tests.md](../01-auth-account/tests.md)); di sini hanya diuji bahwa job dibuat untuk nomor hasil aturan itu dan satu `request_id` per perubahan dan nomor | Feature |
| Coba ulang | Gagal → ulang langsung, +1 menit, +5 menit; gagal final → lonceng "Pesan WhatsApp ke :nama gagal terkirim. Silakan hubungi pasien."; perubahan pendaftaran tetap tersimpan | Feature |
| Penerima lonceng gagal | Aksi petugas → petugas yang menekan "Kirim" bila masih berhak (D-946: akun ada dan aktif, dan lolos `viewForStaff` atas pendaftaran atau `manage-whatsapp-branch` atas cabang sesi potret); peminta yang tidak lagi berhak (penugasan dicabut, pindah cabang, kehilangan cabang, akun nonaktif) → dokter dan asisten aktif praktik itu; Superadmin aktif tetap; Admin cabang Kirim ulang untuk dokter nonaktif tetap; asisten dan dokter sesi yang akunnya nonaktif tidak menerima pengalihan; tanpa penerima sama sekali (termasuk semua nonaktif) → tanpa lonceng, `failure_notified_at` terisi, tanpa galat; satu lonceng per `request_id`; kiriman otomatis → dokter dan asisten praktik itu di cabang itu | Feature: `AppointmentWhatsappFailedEntitlementTest.php` |
| Lonceng ditulis bersama tandanya | D-947: penulisan lonceng dibuat gagal → `failure_notified_at` kosong, `alerted_at` kosong, atau baris peringatan masih ada; percobaan berikutnya membunyikan lonceng tepat sekali; satu sesi yang gagal tidak menahan sesi lain dan perintah melempar ulang galat pertama; `failed()` tidak menelan galat lonceng; laporan `message.final` yang gagal di lonceng dijawab 500 lalu laporan yang sama menghasilkan satu catatan dan satu lonceng; ketiga kelas lonceng bukan `ShouldQueue` dan hanya berkanal `database` (penjaga) | Feature: `WhatsappBellAtomicTest.php`, `WhatsappNotificationFinalReportTest.php` |
| Jawaban antrean yang hilang | D-948: jawaban pertama hilang lalu pengulangan berhasil → tanpa catatan gagal dan tanpa lonceng, kedua panggilan memakai `request_id`, pengirim, nomor, dan teks yang sama; `unexpected_response` yang tidak diketahui diulang sekali; penolakan pasti dan kegagalan `sessions()` tidak diulang; pengulangan yang juga hilang → gagal dan lonceng; bila pengulangan juga gagal atau ditolak pasti, catatan memakai kode percobaan pertama; laporan akhir sesudah catatan job berkode `connection_failed` atau `unexpected_response` → pesan keluar dari daftar gagal dan Kirim ulang ditolak, sedangkan catatan berkode layanan tidak berubah; laporan akhir lebih dulu dari catatan job → tanpa galat kunci ganda dan tanpa lonceng palsu; job yang dibuat dengan tiga argumen konstruktor yang sama tetap berjalan; permintaan OTP tetap satu panggilan enqueue saat waktu habis | Feature: `SendAppointmentWhatsappJobTest.php`, `WhatsappNotificationFinalReportTest.php`, `tests/Feature/Otp/PasswordResetOtpDeliveryTest.php` |
| Layanan mati | Saat service WhatsApp mati, perubahan pendaftaran tetap tersimpan dan status gagal tercatat | Feature |
| Petunjuk kolom Alasan | Teks petunjuk tampil hanya bila pesan akan dikirim | Vitest |
| Isi pesan | Memuat nama aplikasi, nama pasien, jenis perubahan, jadwal, dokter, cabang, alasan petugas bila ada, kontak cabang atau kontak bantuan; tidak memuat data klinis; kontak cabang kosong memakai kontak bantuan | Feature |
| Pengirim | Pesan memakai nomor cabang pendaftaran; cabang belum diatur memakai nomor utama; cabang terputus tetap antre di nomor cabang | Feature (bersama [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md)) |
| Lonceng sambungan | Sambungan bermasalah lebih dari 3 menit → satu lonceng per kejadian ke penerima yang benar (nomor utama: Superadmin; cabang: Admin cabang itu dan Superadmin); pulih → satu lonceng; lonceng masalah dan pulih ditulis di transaksi yang sama dengan tandanya (D-947; tidak ada lonceng bila transaksi luar di-rollback) | `tests/Feature/Notifications/Whatsapp/` — `WhatsappConnectionAlertTest.php`, `WhatsappConnectionAlertLinkTest.php`, `WhatsappConnectionAlertSchemaTest.php` |
| Jadwal mundur: isi pesan | Teks persis, tanggal dan jam cabang, menit positif dan penutup sesuai kontak yang tersedia. Pesan tidak memuat data medis atau alasan jadwal mundur ([spec.md](spec.md) §4.6 dan §4.11). | `tests/Feature/Notifications/Whatsapp/AppointmentWhatsappMessageTest.php` |
| Jadwal mundur: penerima | Job dibuat hanya untuk pendaftaran berstatus Terdaftar, Terlambat, atau Menunggu pada sesi yang diberi tanda, dan pada sesi berikutnya dokter itu hari itu bila tanda diterapkan ke sana; status lain (Sedang Dilayani, Selesai, Dibatalkan, Tidak Hadir) tidak dapat pesan | `Feature/Notifications/Whatsapp/Triggers/SessionDelayedWhatsappTest.php` (termasuk batas hari, transaksi utuh, peran, query dan riwayat basi), `Concurrency/ParallelSessionDelayWhatsappTest.php` (Kirim, ubah, hapus, Panggil) |
| Jadwal mundur: pilihan petugas | Pilihan "Kirim" membuat job; memilih tidak mengirim tidak membuat pesan apa pun dan tanda tetap tersimpan; mengubah angka menit memunculkan pop-up lagi dengan tombol utama "Kirim" | `Feature/Notifications/Whatsapp/Triggers/SessionDelayFlashTest.php` dan `Feature/Queue/SessionDelayWhatsappAccessTest.php`. Pop-up: Vitest `components/whatsapp/session-delay-whatsapp-dialog.test.tsx` (judul untuk N = 4 dan N = 1, kalimat akibat, tanpa daftar atau isian, fokus awal di judul, "Jangan kirim", Esc dan × tanpa permintaan, klik luar tidak menutup, memproses, galat 422 dan galat jaringan di dalam pop-up, atribut `data-variant`), Vitest `pages/staff/queue/show.test.tsx`, dan Browser `StaffQueueShowTest.php`. |
| Jadwal mundur: jalur kirim | Pesan jadwal mundur memakai antrean, jeda, coba ulang, nomor pengirim cabang, dan lonceng gagal kirim yang sama dengan jenis pesan lain. Kaitan mencatat menit dan riwayat untuk tiap nomor tujuan. Daftar menunggu dan gagal memakai label "Jadwal mundur". | `tests/Feature/Notifications/Whatsapp/` (`QueueAppointmentWhatsappTest.php`, `AppointmentWhatsappMessageSchemaTest.php`, `AppointmentWhatsappFailedNotificationTest.php`) dan `tests/Feature/Admin/WhatsappQueuePageTest.php`. Aturan layanan diuji di [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md). |

Aturan pop-up untuk banyak pasien (satu pop-up, pasien dikecualikan tidak dapat pesan) dan Alasan opsional pada ubah jam dan batalkan sesi: [spec.md](spec.md) §4.4 butir 3 dan §4.6 butir 3.

## Keputusan & alasan

- Penggantian harapan lama pada `AppointmentWhatsappMessageSchemaTest.php` menambah dua kolom, satu indeks gabungan, dan satu FK ke daftar persis yang diuji agar mengikuti skema [data.md](data.md) §1.2; alasannya di [spec.md](spec.md) §7 (D-936). Semua entri dan asersi sebelumnya dipertahankan. Kasus tambahan memastikan riwayat yang dirujuk pesan tidak bisa dihapus.
