# Antrean — pengujian

| Kunci | Isi |
|---|---|
| Tujuan | Memetakan kebutuhan antrean ke test yang ada dan mencatat perubahan harapan yang sudah diputuskan. |
| Sumber kebenaran | `tests/Feature/Queue/`, `tests/Feature/Polling/`, `tests/Browser/QueuePollingTest.php`, `tests/Browser/StaffQueueShowTest.php`, `resources/js/components/queue/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Kebutuhan](spec.md#3-kebutuhan), [backend](backend.md), [UI](ui.md), [panduan pengujian](../../06-testing.md) |

## 1. TC PRD → berkas test

Path pada tabel relatif terhadap akar repo.

| ID | Kasus | Berkas test |
|---|---|---|
| TC-14, SCHED-14 | Perubahan toleransi dokter bersama lintas cabang dan audit aktornya. | `tests/Feature/Schedules/DoctorLateToleranceTest.php`, `tests/Feature/Schedules/ScheduleLateTolerancePropsTest.php` |
| TC-21, QUEUE-02/03 | Simpan urutan baru dan tampilkan perubahan nomor dilayani tanpa reload. | `tests/Feature/Queue/ReorderQueueTest.php`, `tests/Browser/QueuePollingTest.php` |
| TC-22, QUEUE-05/07 | Pasien Tidak Hadir tidak menghalangi panggil berikutnya. | `tests/Feature/Queue/MarkNoShowTest.php`, `tests/Browser/StaffQueueShowTest.php` |
| TC-23, QUEUE-08 | Pulihkan ke posisi pilihan atau akhir, pertahankan nomor dan tulis event. | `tests/Feature/Queue/RestoreAppointmentToQueueTest.php`, `tests/Browser/StaffQueueShowTest.php` |
| TC-24, QUEUE-06/12 | Tepat pada tenggat belum Terlambat, setelah tenggat Terlambat, rekomendasi tampil, Tidak Hadir masih perlu konfirmasi. | `tests/Feature/Queue/MarkLateAppointmentsTest.php`, `tests/Browser/StaffQueueShowTest.php`, `resources/js/components/queue/late-recommendation.test.tsx` |
| TC-31, LIVE-02, QUEUE-09 | Polling mengubah status/nomor/kuota tanpa reload. | `tests/Feature/Polling/{SessionSummary,MyAppointmentStatus,StaffQueuePolling}Test.php`, `tests/Browser/QueuePollingTest.php`. Target ≤3 detik dan cakupan 50 pengguna belum terbukti. Uji beban k6 belum ada. Lihat [09-open-items](../../09-open-items.md#oq). |
| TC-36 | Akses silang lewat ID sesi atau pendaftaran, termasuk jalur polling dan mutasi. | `tests/Feature/Access/IdorTest.php` dan test akses di §2. |
| TC-43, QUEUE-06 | Tenggat memakai waktu persetujuan jika persetujuan terjadi ketika sesi berjalan. | `tests/Unit/Support/LateDeadlineTest.php`, `tests/Feature/Queue/MarkLateAppointmentsTest.php` |
| TC-44, QUEUE-05 | Override Tidak Hadir sebelum toleransi habis, dengan event yang memuat aktor. | `tests/Feature/Queue/MarkNoShowTest.php` |
| TC-50 | Dokter menjalankan check-in, panggil dan selesai pada praktik sendiri tanpa asisten. | `tests/Feature/Access/DoctorWithoutAssistantTest.php`, `tests/Feature/Queue/QueueActionHttpTest.php` |
| Panggil berikutnya | Ambil pasien Menunggu sesuai posisi sesi terkunci, atau kembalikan galat bila sesi sedang melayani atau tidak memiliki pasien Menunggu. | `tests/Feature/Queue/CallNextAppointmentTest.php` |
| QUEUE-01 | Scope opsi, sesi bawaan, props serta keadaan tanpa sesi. | `tests/Feature/Queue/QueuePageTest.php`, `resources/js/pages/staff/queue/show.test.tsx`, `resources/js/components/app-sidebar.test.tsx` |
| QUEUE-03 | Ringkasan tanpa identitas pasien dan proyeksi pasien satu akun. | `tests/Feature/Polling/{SessionSummary,MyAppointmentStatus}Test.php`, `tests/Browser/QueuePollingTest.php` |
| QUEUE-04/10 | Transisi, kunjungan, pointer, izin, event dan versi. | `tests/Feature/Queue/{CheckInAppointment,StartAppointmentService,CompleteAppointment,QueueActionHttp,QueueActionAccess}Test.php`. `CheckInAppointmentTest.php:53` menyatakan check-in tidak dibatasi waktu sesi; harapan itu berubah saat tiket ([aturan hari sesi](spec.md#hari-sesi-dan-sesi-dibatalkan)). |
| QUEUE-05 | Tidak Hadir massal dengan hasil parsial dan alasan netral untuk ID di luar lingkup. | `tests/Feature/Queue/MarkSelectedAppointmentsNoShowTest.php`, `resources/js/components/queue/queue-selected-actions.test.tsx` |
| QUEUE-11 | Sesi Dibatalkan di luar pilihan dan polling petugas. | `tests/Feature/Queue/QueuePageTest.php`, `tests/Feature/Polling/StaffQueuePollingTest.php`. Untuk pembatalan otomatis pendaftaran aktif akibat pembatalan sesi belum ada test. |
| BOOK-03 | Aturan satu pendaftaran aktif per pasien per sesi. | Lihat [test pendaftaran](../04-booking/tests.md#1-tc-prd--berkas-test). Perilaku antrean yang mempertahankan konsumsi kuota Tidak Hadir diuji di `tests/Feature/Queue/MarkNoShowTest.php`. |
| LIVE-04/05/06 | Props yang lebih baru menang atas polling, respons lama diabaikan dan data basi ditandai. | `resources/js/components/queue/queue-options.test.tsx`, `resources/js/hooks/use-polling.test.tsx`, `resources/js/components/live/freshness-indicator.test.tsx` |

Kasus yang menyangkut toleransi, penandaan otomatis dan sesi lewat jam di atas mendokumentasikan perilaku saat ini. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).

## 2. Test wajib keamanan/tampilan

### Hak akses dan data

- `tests/Feature/Access/IdorTest.php` memuat dataset “route polling antrean petugas berparameter”, “route polling pasien berparameter”, “route aksi antrean” dan “route reorder antrean per sesi”. Uji penolakan silang lingkup, termasuk tidak ada efek perubahan status yang tidak diizinkan.
- `tests/Feature/Polling/SessionSummaryTest.php` menguji tamu, payload persis enam field, hitungan kapasitas melalui agregat, pointer yang sah dan 404 untuk sesi tidak ada. `MyAppointmentStatusTest.php` menguji login, kepemilikan (termasuk keluarga), whitelist dan evaluasi setelah otorisasi. `StaffQueuePollingTest.php` menguji kesamaan lima key dengan halaman, lingkup sesi, whitelist, gerbang akun dan batas 120/menit dengan 429. Pengujian batas lintas polling termasuk `NotificationUnreadCountTest.php` milik [pemberitahuan](../09-notifications/tests.md).
- `tests/Feature/Queue/QueueActionAccessTest.php`, `QueueActionHttpTest.php` dan `QueuePageTest.php` menguji izin antrean serta respons 403/404. `MarkSelectedAppointmentsNoShowTest.php` menguji bahwa ID di luar scope mendapat alasan sama dengan ID yang tidak ada, dan keberhasilan baris lain tetap tercatat.
- `tests/Feature/Appointments/SelectedAppointmentsAccessTest.php` memeriksa validasi ID dan akses kedua aksi massal pendaftaran. `tests/Concurrency/ParallelSelectedAppointmentsTest.php` mencakup konkurensi pada aksi massal. Untuk IDOR pengaturan toleransi, lihat `tests/Feature/Access/IdorTest.php` dan `tests/Feature/Schedules/DoctorLateToleranceTest.php`.
- `tests/Feature/Queue/QueueQueryCountTest.php` membandingkan jumlah query halaman dokter untuk sedikit dan banyak baris Terdaftar. `tests/Feature/Appointments/StaffShortcutLinksTest.php` mencakup tautan pemeriksaan di antrean sesuai izin kunjungan. Untuk memeriksa eager load Policy asisten, gunakan sesi dengan beberapa baris berkaitan sebagaimana pola §3.

### UI dan aksesibilitas

- `tests/Browser/StaffQueueShowTest.php` meliputi aksi baris dan galat, dialog dan fokus, pengurutan dengan keyboard, rekomendasi dan tata letak 390/768/1440. Skenario terpisah di 390 px memeriksa pemilih “Sesi” dan “Posisi di antrean” membungkus teks panjang tanpa ellipsis. Skenario dialog Tidak Hadir memakai `NO_SHOW_DIALOG_SETTLED`. Akar timeout yang kadang muncul masih perlu diperiksa melalui [09-open-items](../../09-open-items.md#oq).
- `tests/Browser/QueuePollingTest.php` menguji fokus serta posisi elemen relatif layar saat pembaruan, mode atur urutan yang tetap terbuka, nomor/badge pasien dan kerahasiaan identitas pasien lain. Uji juga kartu sesi terpilih, kartu jadwal publik, dan indikator yang relevan. `tests/Browser/ResponsiveLayoutTest.php` berisi pemeriksaan lebar halaman terkait.
- Vitest di `resources/js/components/queue/` mencakup `now-serving-number.test.tsx`, `queue-table.test.tsx`, `queue-table-kit.test.tsx`, `queue-data-table.test.tsx`, `mark-no-show-dialog.test.tsx`, `restore-to-queue-dialog.test.tsx`, `queue-reorder-panel.test.tsx` dan `queue-selected-actions.test.tsx`. Pokok uji meliputi flag server, urutan operasional, keadaan kosong, pilihan baris, tombol dialog, pemilihan acuan dan galat. Untuk posisi kalender yang memakai pembungkus Select yang sama, lihat [test kalender](../08-assistant-calendar/tests.md).
- `resources/js/components/appointments/{queue-today.test.tsx,queue-today-card.test.tsx,session-picker.test.tsx}` menguji pemilihan pendaftaran, kartu pasien dan pemilih sesi. `resources/js/components/booking/{session-summary.test.tsx,live-session-card.test.tsx,session-card.test.tsx}` menguji data ringkasan dan kartu sesi.
- `tests/Browser/SelectedAppointmentsActionsTest.php` menguji alur aksi massal, hasil, fokus dan tampilan. Vitest `selected-appointments-bar.test.tsx` dan `selected-appointments-dialog.test.tsx` di `resources/js/components/appointments/` mencakup dialog dan bilah bersama.

### Pekerjaan test terpisah

- Ringkasan publik saat ini diuji dengan skenario yang memastikan permintaan tamu menandai Terlambat di `tests/Feature/Polling/SessionSummaryTest.php:73–83`. Kasus pengganti menguji bahwa saat tamu meminta ringkasan sesi berjalan untuk pasien Terdaftar yang telah lewat batas, status tetap `registered`, versi di respons dan database tetap, serta tidak ada event baru. Pemeriksaan query log untuk ketiadaan `SELECT … FOR UPDATE` pada sesi bersifat opsional. Uji whitelist enam field tetap berlaku. Command dan polling pasien/petugas tetap diuji terhadap perilaku yang berjalan sampai hasil pembahasan keterlambatan menentukan perubahan tersendiri.
- `tests/Feature/Queue/MarkNoShowTest.php` dan `RestoreAppointmentToQueueTest.php` mencatat perilaku kuota dan pemulihan aplikasi saat ini. Uji pengembalian tempat dan pemulihan sesi penuh setelah peringatan serta konfirmasi belum ada. Waktu pengembalian tempat masih terbuka. Lihat [09-open-items](../../09-open-items.md).
- Belum ada test yang memastikan pemulihan dari Tidak Hadir ditolak dengan pesan ketika pasien memiliki pendaftaran aktif lain pada sesi yang beririsan. Lihat [aturan pemulihan](spec.md#tidak-hadir-dan-pemulihan).
- Belum ada test untuk aturan hari sesi dan sesi Dibatalkan ([spec §4](spec.md#hari-sesi-dan-sesi-dibatalkan)): Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir ditolak di luar hari sesi (sebelum dan sesudah, dan tepat di tengah malam zona cabang); semua aksi antrean ditolak pada sesi Dibatalkan; penanda Terlambat tidak memproses sesi Dibatalkan atau Ditutup. `tests/Feature/Queue/CheckInAppointmentTest.php:53` ('check-in tidak dibatasi waktu sesi', dataset `00:00:00`, `01:30:00`, `02:30:00` pada 2036-11-10) mengukuhkan perilaku lama dan harapannya harus diganti saat pekerjaan kode terpisah dikerjakan. `tests/Feature/Queue/MarkLateAppointmentsTest.php` belum punya kasus sesi Dibatalkan atau Ditutup. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Belum ada test untuk Panggil lintas sesi ([spec §4](spec.md#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien)): ditolak bila dokter yang sama masih punya pasien Sedang Diperiksa di sesi lain (pesan menyebut pasien yang tertinggal, status tidak berubah otomatis); ditolak bila pasien itu sedang diperiksa di sesi lain atau cabang lain (pesan menyebut cabang). Test satu `in_service` per sesi yang ada di `tests/Feature/Queue/QueueActionHttpTest.php:87` hanya membuktikan batas per sesi. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Belum ada test bahwa pemulihan dari Tidak Hadir memakai definisi pendaftaran aktif milik pendaftaran (pendaftaran lain yang Selesai, Tidak Hadir, Dibatalkan, atau Ditolak tidak menolak pemulihan). Lihat [test pendaftaran](../04-booking/tests.md#1-tc-prd--berkas-test). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Konfirmasi pemberitahuan WhatsApp untuk Tidak Hadir mengikuti [cakupan uji pemberitahuan](../09-notifications/tests.md). Skenario pengiriman untuk aksi antrean belum ada test.

## 3. Pola khusus domain

- Untuk perubahan polling dengan halaman tetap terbuka, mutasikan fixture di database dan tunggu asersi Browser. Gunakan penanda di `window` untuk membuktikan halaman tidak reload. Untuk fokus, jalankan dua perubahan berturut-turut dan periksa elemen aktif serta posisinya terhadap viewport. `QueuePollingTest.php` mencontohkan pola tanpa `->wait()`.
- Untuk dialog, gunakan kondisi panel terbuka dan animasi di dalam panel selesai (`*_SETTLED`), sesuai [pola Browser](../../06-testing.md#pola-browser). Test K1 memakai lebar 390/768/1440 dan fixture sesi yang diketahui. Di pemilih dengan nama panjang, uji gaya terhitung serta nama aksesibel.
- Untuk flash, `tests/Feature/Polling/PollingFlashTest.php` menyisipkan polling di antara aksi dan GET redirect. Galat dan toast masih ada di redirect dan habis setelah dikonsumsi. Browser `StaffQueueShowTest.php` menjaga kasus galat dialog saat polling tetap berjalan.
- Untuk aksi massal, uji campuran ID sah dan ID yang ditolak. Kirim semua ID dari salinan saat dialog dibuka dan periksa bahwa backend hanya mengubah baris yang memenuhi syarat. Setelah berhasil, uji pilihan direset dan fokus kembali ke kontrol pemilihan.
- `CallNextAppointmentTest.php` dan `ReorderQueueTest.php` menjaga pemilihan setelah kunci sesi, validitas daftar lengkap dan perubahan event. Untuk pemeriksaan lazy load, gunakan beberapa baris berkaitan dan panaskan permintaan sebelum membandingkan query log, seperti di `QueueQueryCountTest.php`.
