# Antrean — spesifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menetapkan siapa yang dapat mengoperasikan antrean per sesi, bagaimana status berubah, dan informasi apa yang dapat dilihat. |
| Sumber kebenaran | `app/Actions/Queue/`, `app/Support/StaffQueueData.php`, `routes/polling.php`, `app/Enums/AppointmentStatus.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Backend](backend.md), [data](data.md), [UI](ui.md), [test](tests.md) |

## 1. Batas domain

- Check-in, panggil satu pasien atau panggil berikutnya, selesaikan pelayanan, evaluasi keterlambatan, tandai Tidak Hadir, pulihkan dan atur urutan antrean per sesi.
- Polling antrean petugas, proyeksi status milik akun pasien, dan ringkasan sesi publik.
- Sisi antrean dari jadwal mundur sesi (tombol, badge, tampilan untuk pasien), rumus batas Terlambat yang memuat jadwal mundur, dan tanda sesi melewati jam praktik. Definisi, aturan pemasangan, hak, batas menit dan data jadwal mundur dimiliki [Jadwal dan sesi](../03-schedule-sessions/spec.md#4-aturan-bisnis).
- Portal menampilkan perkembangan antrean. Estimasi jam masuk ruang praktik yang presisi masih terbuka dalam [ruang lingkup produk](../../01-product.md#ruang-lingkupnon-goal).
- Persetujuan, penerbitan nomor awal dan pembatalan pendaftaran mengikuti [pendaftaran](../04-booking/spec.md). Penjadwalan dan jadwal publik mengikuti [sesi](../03-schedule-sessions/spec.md). Catatan pemeriksaan dan hak melihat kunjungan mengikuti [rekam medis](../06-clinical-records/spec.md).
- Kalender asisten menggunakan aksi antrean yang sama. Alur panel dan fungsi lintas sesi ada di [kalender asisten](../08-assistant-calendar/ui.md). Mekanisme bersama ada di [arsitektur polling](../../02-architecture.md#polling).

## 2. Peran yang terlibat

| Pelaku | Lingkup antrean |
|---|---|
| Tamu | Melihat ringkasan tanpa identitas pasien. |
| Pasien | Melihat status dan nomor pendaftaran untuk profil pasien yang dimiliki akun, termasuk anggota keluarga. |
| Asisten | Mengelola antrean pasangan dokter dan cabang sesuai penugasan. |
| Dokter | Mengelola antrean praktik sendiri di cabang tempat praktik, termasuk saat bekerja tanpa asisten. |
| Admin cabang | Mengelola antrean dalam praktik di cabangnya, sesuai lingkup dan izin. |
| Superadmin | Mengelola antrean lintas praktik jika memiliki izin antrean. Akses isi rekam medis mengikuti aturan domain medis. |

Definisi hak dan rencana penerapan hak berbasis peran ada di [akses organisasi](../02-access-organization/spec.md). Pemeriksaan aplikasi dijelaskan di [backend §4](backend.md#4-policy--otorisasi).

## 3. Kebutuhan

| ID | Kebutuhan | Diuji di |
|---|---|---|
| QUEUE-01 | Petugas melihat pasien, status, nomor, urutan dan waktu check-in sesuai lingkup dokter, cabang dan sesi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-02 | Petugas mengatur posisi panggil dengan alasan, menyimpan posisi asal dan tujuan. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-03 | Pasien melihat nomor sendiri dan nomor yang sedang dilayani tanpa identitas pasien lain. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-04 | Transisi antrean memeriksa status asal sesuai tabel §5. Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir juga hanya pada hari sesi, kecuali Tandai Tidak Hadir bagi pasien yang tersisa setelah sesi lewat (§4 [Sisa pasien setelah sesi lewat](#sisa-pasien-setelah-sesi-lewat)), dan semua aksi antrean ditolak pada sesi Dibatalkan (§4 [Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)). | [tests.md §1](tests.md#1-tc-prd--berkas-test) untuk transisi. Hari sesi dan sesi Dibatalkan: `tests/Feature/Queue/QueueSessionDayTest.php`, `tests/Feature/Queue/CheckInAppointmentTest.php`, `tests/Feature/Calendar/CalendarQueueActionsSessionDayTest.php`. |
| QUEUE-05 | Petugas dapat menandai Tidak Hadir pada status yang memenuhi syarat tanpa menunggu toleransi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-06 | Sistem mengevaluasi keterlambatan pasien berdasarkan toleransi pasien terlambat dokter dan jadwal mundur aktif sesi (§4 [Evaluasi Terlambat](#evaluasi-terlambat-dalam-aplikasi)). | [tests.md §1](tests.md#1-tc-prd--berkas-test) untuk toleransi dan jadwal mundur dalam rumus. |
| QUEUE-07 | Pasien yang tidak hadir tidak menghalangi panggilan bagi pasien Menunggu berikutnya. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-08 | Petugas dapat memulihkan pasien Terlambat atau Tidak Hadir dan memilih posisi tanpa menyela pemeriksaan aktif. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-09 | Nomor, status dan kuota aktif diperbarui tanpa memuat ulang halaman. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-10 | Perubahan status dan posisi tercatat bersama waktu dan aktor yang relevan. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-11 | Sesi Dibatalkan keluar dari pemilihan antrean dan semua aksi antrean pada sesi itu ditolak (§4 [Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)). Pendaftaran aktif mengikuti [aturan pembatalan sesi](../04-booking/spec.md#4-aturan-bisnis). | [tests.md §1](tests.md#1-tc-prd--berkas-test) untuk pemilihan sesi. Penolakan aksi antrean pada sesi Dibatalkan dan penanda Terlambat yang melewati sesi Dibatalkan atau Ditutup: `tests/Feature/Queue/QueueSessionDayTest.php`, `tests/Feature/Queue/MarkLateAppointmentsTest.php`. Pembatalan otomatis pendaftaran berjalan saat sesi dibatalkan: `tests/Feature/Schedules/CancelSessionTest.php`. |
| QUEUE-12 | Antrean menampilkan rekomendasi Tidak Hadir untuk pasien Terlambat. Petugas yang mengonfirmasi perubahan status. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-02 | Komponen aktif mengikuti [jadwal polling cepat](../../02-architecture.md#polling). Ringkasan sesi publik mengikuti §4. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-04 | Hasil aksi sendiri tampil dari respons halaman, tanpa menunggu polling berikutnya. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-05 | Versi respons polling dijaga agar data lama tidak menimpa data yang lebih baru. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-06 | Komponen memberi indikator saat data basi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-14 | Antrean memakai satu nilai toleransi per dokter. Pengaturan dan audit dirujuk di §4. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| BOOK-03 | Definisi pendaftaran aktif dan dampak pengembalian kuota Tidak Hadir pada batas satu pendaftaran aktif per pasien per sesi ada di [pendaftaran](../04-booking/spec.md#3-kebutuhan). | [tests.md §1](tests.md#1-tc-prd--berkas-test) untuk perilaku antrean. Dampaknya terhadap BOOK-03 (pasien Tidak Hadir tetap ditolak mendaftar ulang di sesi yang sama) diuji di `tests/Feature/Queue/MarkNoShowTest.php` dan dicatat di [test pendaftaran](../04-booking/tests.md#1-tc-prd--berkas-test). |

## 4. Aturan bisnis

### Pemilihan sesi dan pelayanan

- Opsi layar antrean adalah sesi dalam lingkup pengguna yang mulai pada hari ini menurut zona cabang, atau sedang berlangsung menurut waktu mulai dan akhir, termasuk sesi lintas tengah malam. Sesi Dibatalkan dikeluarkan. Urutkan pilihan menurut waktu mulai lalu ID. Pemilihan bawaan mengambil sesi berjalan pertama, lalu sesi mendatang pertama, lalu sesi terakhir dalam pilihan. Pembatalan otomatis pendaftaran aktif dan pengembalian kuotanya adalah [aturan pendaftaran](../04-booking/spec.md#4-aturan-bisnis).
- Nomor awal diberikan saat pendaftaran disetujui, termasuk persetujuan pada alur walk-in petugas. Perubahan posisi panggil mempertahankan nomor antrean. Baris antrean dan pemanggilan memakai posisi kemudian ID. Hanya pasien Menunggu yang dapat dipanggil, dan paling banyak satu pasien sedang diperiksa pada satu sesi. Batas yang berlaku lintas sesi untuk satu dokter dan untuk satu pasien ada di [Satu pemeriksaan aktif per dokter dan per pasien](#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien). Petugas dapat memanggil pasien Menunggu berikutnya meskipun ada pasien Terlambat atau Tidak Hadir.
- Panggil membuka kunjungan. Selesai menutup kunjungan dan memungkinkan panggilan berikutnya. Penulisan catatan pemeriksaan diatur di [rekam medis](../06-clinical-records/spec.md).
- Pada panel kalender, ketersediaan dan alasan tombol “Selesai” diturunkan dari status dan Policy. Kelengkapan catatan medis tidak menjadi syarat tombol. Lihat [kontrak panel](../08-assistant-calendar/backend.md#7-kode-galat--pesan).
- Atur urutan mencakup seluruh baris Terdaftar, Menunggu dan Terlambat pada sesi, dengan sekurangnya dua baris dan satu alasan. [Kontrak aksi](backend.md#3-action) menjaga posisi baris dengan status lain. Kalender memakai syarat pengurutan yang sama untuk perpindahan dalam satu sesi. Pindah sesi mengikuti [pendaftaran](../04-booking/spec.md#4-aturan-bisnis).

### Hari sesi dan sesi Dibatalkan

1. **Aturan yang diputuskan:**
   - Check-in, Panggil (termasuk Panggil berikutnya), Pulihkan, dan Tandai Tidak Hadir (tunggal dan massal) hanya boleh pada **hari sesi**. Hari sesi adalah tanggal mulai sesi menurut zona waktu cabang, diperpanjang sampai `ends_at` sesi itu bila sesi melewati tengah malam zona cabang, sehingga antrean sesi lintas tengah malam tetap dapat dijalankan sampai `ends_at`. Aksi hanya diterima bila saat ini berada dalam hari sesi itu; di luar hari sesi, server menolak aksi itu. Satu-satunya pengecualian adalah Tandai Tidak Hadir bagi pasien yang tersisa setelah sesi lewat ([Sisa pasien setelah sesi lewat](#sisa-pasien-setelah-sesi-lewat)).
   - **Semua** aksi antrean (check-in, panggil, selesai, tandai Tidak Hadir, pulihkan, atur urutan) ditolak bila sesi berstatus Dibatalkan.
   - Agar Selesai tetap dapat dilakukan, sesi tidak boleh dibatalkan selama masih punya pasien Sedang Diperiksa; aturannya milik [Jadwal dan sesi](../03-schedule-sessions/spec.md#perubahan-sesi-dan-pasien-terdampak).
   - Penanda Terlambat otomatis (`MarkLateAppointments`) tidak berlaku untuk sesi Dibatalkan atau Ditutup. Rumus batas Terlambat ada di [Evaluasi Terlambat dalam aplikasi](#evaluasi-terlambat-dalam-aplikasi) dan sesi yang melewati jam praktik di [Lewat jam praktik](#lewat-jam-praktik).
   - Tombol Check-in, Panggil, Pulihkan, dan Tidak Hadir di detail kalender asisten disembunyikan untuk tanggal selain hari sesi; aturan tampilannya milik [kalender asisten](../08-assistant-calendar/spec.md). Pengecualiannya Tandai Tidak Hadir bagi pasien yang tersisa setelah sesi lewat ([Sisa pasien setelah sesi lewat](#sisa-pasien-setelah-sesi-lewat)).
2. **Keadaan sekarang:** sudah mengikuti aturan ini. `EnsureSessionAllowsQueueAction` adalah satu-satunya penjaga: `ensureNotCancelled` dipanggil `CheckInAppointment`, `StartAppointmentService`, `CallNextAppointment`, `RestoreAppointmentToQueue`, `MarkAppointmentNoShow`, `CompleteAppointment`, dan `ReorderQueue`; `ensureOnSessionDay` dipanggil `CheckInAppointment`, `StartAppointmentService`, dan `RestoreAppointmentToQueue`; `ensureNoShowAllowed` dipanggil `MarkAppointmentNoShow` (D-635). Jendela hari sesi dihitung sekali di `AppointmentSession::sessionDayStartsAt`, `sessionDayEndsAt`, `isOnSessionDay`, dan `hasPassed`. Policy `operateQueue` tetap hanya memeriksa izin dan lingkup. `MarkLateAppointments` hanya memilih sesi Dibuka dan memeriksanya lagi setelah kunci (D-637). Detail kalender memakai predikat yang sama untuk flag tombolnya (D-636). Halaman antrean hanya menawarkan sesi hari ini atau yang berjalan dan mengeluarkan sesi Dibatalkan (`StaffQueueData.php:138–145`), sehingga flag baris di halaman itu tidak diubah; server tetap menolak aksi yang dikirim langsung ke endpoint POST.
3. Harapan test lama berubah: `tests/Feature/Queue/CheckInAppointmentTest.php` dulu menyatakan check-in tidak dibatasi waktu sesi (sebelum mulai, saat berjalan, dan sesudah berakhir). Harapan barunya: diterima di dalam hari sesi pada tiga waktu itu dan ditolak di luar hari sesi (pesan di [Kode galat](backend.md#7-kode-galat--pesan)). Lihat [tests.md §2](tests.md#pekerjaan-test-terpisah).

### Satu pemeriksaan aktif per dokter dan per pasien

1. **Per dokter (aturan yang diputuskan):** Panggil ditolak selama dokter yang sama masih punya pasien Sedang Diperiksa di sesi **mana pun** (bukan hanya sesi yang dipanggil). Pesan menyebut pasien yang tertinggal agar petugas menandainya Selesai dulu. Status pasien tidak pernah diubah otomatis.
2. **Per pasien (aturan yang diputuskan):** Panggil ditolak bila pasien yang sama sedang Sedang Diperiksa di sesi lain, di cabang mana pun. Pesan menyebut cabangnya: "{nama pasien} sedang diperiksa di {nama cabang}. Tunggu sampai pemeriksaan itu selesai." dengan nama cabang apa adanya, misalnya "Siti Aminah sedang diperiksa di Payakumbuh. Tunggu sampai pemeriksaan itu selesai." (teks di `lang/id/queue.php` kunci `patient_in_service_elsewhere`, D-638; [design/05-ux-writing-galat.md](../../design/05-ux-writing-galat.md)). Aturan ini pengaman terakhir di samping aturan [satu pasien satu waktu](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan) dan aturan per dokter di atas.
3. **Keadaan sekarang:** sudah mengikuti aturan ini (D-638). `StartAppointmentService` memeriksa berurutan: pasien Sedang Diperiksa di sesi yang sama (`queue.another_in_service`), lalu lewat `EnsureNoActiveExaminationElsewhere` pasien Sedang Diperiksa milik dokter yang sama di sesi lain mana pun (`queue.doctor_in_service_elsewhere`), lalu pasien yang dipanggil sedang Sedang Diperiksa di sesi lain di cabang mana pun (`queue.patient_in_service_elsewhere`), masing-masing satu query dan galat kunci `status`. Teksnya di [Kode galat](backend.md#7-kode-galat--pesan). Panggil berikutnya mendelegasikan ke Action yang sama. Dokter, sesi, lalu baris pasien dikunci lebih dulu dengan urutan di [data §3](data.md#3-transaksi--locking), sehingga dua Panggil paralel tidak lolos bersamaan. Selesai tidak dibatasi hari sesi, jadi pasien tertinggal tetap bisa ditandai Selesai sesudah hari sesinya. Flag `call` di detail kalender dan `call_next` di antrean tetap hanya memeriksa sesi yang sama; penolakan lintas sesi tampil dari pesan server saat tombol ditekan.

### Tidak Hadir dan pemulihan

- Petugas dapat menandai Tidak Hadir dari status pada §5 sekalipun rekomendasi belum muncul. Aksi massal “Tandai tidak hadir” meminta konfirmasi, menjalankan aksi yang sama untuk setiap baris terpilih dan melaporkan hasil per baris yang dilewati. Satu baris gagal tidak membatalkan keberhasilan baris lain.
- Pulihkan dan Tandai Tidak Hadir hanya pada hari sesi (lihat [Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)); Tandai Tidak Hadir juga diizinkan bagi pasien yang tersisa setelah sesi lewat ([Sisa pasien setelah sesi lewat](#sisa-pasien-setelah-sesi-lewat)).
- Pemulihan memakai posisi paling akhir sebagai bawaan. Petugas boleh memilih posisi setelah pasien lain yang masih ada dalam antrean sesi. Nomor antrean tetap dan pelayanan pasien yang sedang diperiksa berlanjut.
- Tempat pasien Tidak Hadir dikembalikan ke kuota saat itu juga: begitu petugas menandai Tidak Hadir, tempatnya langsung dapat dipakai pasien lain, dalam transaksi yang sama dengan perubahan status (kuota dihitung dari status, tanpa langkah terpisah; D-639). Sama seperti pembatalan yang langsung mengembalikan kuota ([04-booking §4.6](../04-booking/spec.md#46-pembatalan) butir 1). Pasien itu tetap tidak dapat didaftarkan lagi di sesi yang sama (BOOK-03). Saat sesi sudah penuh lagi, memulihkan pasien Tidak Hadir ke antrean meminta konfirmasi petugas: server menolak dengan galat berkunci `confirm_full_session` dan teks “Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan {nama} ke antrean.”; petugas melihat dialog “Sesi sudah penuh” dengan tombol “Kembali” dan “Tetap pulihkan”, dan dengan konfirmasi pasien dipulihkan walau kuota terlewati (D-640). Pemulihan dari Terlambat tidak pernah ditanya karena Terlambat masih memakai kuota. Urutan pemeriksaan: izin, sesi Dibatalkan, status asal, hari sesi, irisan jam pendaftaran lain, sesi penuh; bentrok jam tetap ditolak walau petugas sudah mengonfirmasi. Lihat [aturan kapasitas dan BOOK-03](../04-booking/spec.md#4-aturan-bisnis).
- Pemulihan pasien Tidak Hadir ke antrean tunduk pada [aturan pendaftaran aktif](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan). Jika pasien yang sama memiliki pendaftaran aktif lain pada sesi yang beririsan, termasuk lintas cabang, pemulihan ditolak dengan pesan yang menjelaskan bentroknya. Status yang dihitung sebagai pendaftaran aktif lain mengikuti [definisi di pendaftaran](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan), bukan definisi pemakai kuota. Rumus irisan interval dimiliki [domain 03](../03-schedule-sessions/data.md#2-invarian). Pemeriksaan hanya untuk pemulihan dari Tidak Hadir (status Tidak Hadir tidak dihitung, sehingga pemulihan mengaktifkannya lagi; Terlambat sudah dihitung) dan mengecualikan pendaftaran itu sendiri; galat berkunci `status` dengan teks petugas ([Pendaftaran](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan) butir 7). Dijalankan `RestoreAppointmentToQueue` lewat `EnsureNoOverlappingAppointment`.
- Saat petugas menandai Tidak Hadir, konfirmasi penawaran kirim WhatsApp dengan bawaan “Kirim” mengikuti [aturan pemberitahuan](../09-notifications/spec.md#4-aturan-bisnis). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Evaluasi Terlambat dalam aplikasi

1. **Aturan yang diputuskan:**
   - Batas Terlambat pasien = `max(starts_at, approved_at)` + menit jadwal mundur aktif sesi + toleransi pasien terlambat dokter. Menit jadwal mundur bernilai 0 bila sesi tidak punya jadwal mundur aktif. Batas dihitung saat evaluasi dari nilai pada saat itu dan tidak disimpan. Tepat pada batas belum Terlambat.
   - Contoh: sesi mulai 09.00, jadwal mundur 40 menit, toleransi 15 menit. Batas 09.55; pasien belum Terlambat pada 09.55 tepat dan Terlambat sesudahnya. Pendaftaran yang disetujui saat sesi berjalan tetap dihitung dari waktu persetujuan.
   - Semua pasien satu sesi dihitung dari jam mulai sesi (atau waktu persetujuan bila lebih akhir), bukan dari giliran masing-masing.
   - Evaluasi hanya menyentuh status Terdaftar. Status Terlambat tidak dicabut otomatis: pasien yang sudah Terlambat tetap Terlambat bila jadwal mundur dipasang, diperbesar, diperkecil atau dihapus belakangan. Petugas tetap dapat check-in atau memulihkan pasien ([Tidak Hadir dan pemulihan](#tidak-hadir-dan-pemulihan)).
   - Penanda Terlambat otomatis tidak berlaku untuk sesi Dibatalkan atau Ditutup ([Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)).
   - Setelah hari sesi berakhir jadwal mundur tidak aktif, sehingga batas pasien yang masih Terdaftar dihitung tanpa menit jadwal mundur.
   - Pengertian toleransi pasien terlambat, jadwal mundur dan batas pengisiannya ada di [Jadwal dan sesi](../03-schedule-sessions/spec.md#6-istilah--enum); tidak diulang di sini.
2. **Keadaan sekarang:**
   - `ClinicClock::lateDeadline()` menghitung `max(starts_at, approved_at ?? starts_at) + menit jadwal mundur + late_after_minutes` sebagai waktu UTC (`ClinicClock.php:32–42`); menit jadwal mundur adalah argumen keempat, bawaan 0. `MarkLateAppointments` membaca menit itu sekali per sesi dari baris sesi yang sudah terkunci lewat `AppointmentSession::activeDelayMinutes` (`MarkLateAppointments.php:55`). Evaluasi hanya menyentuh status Terdaftar yang melewati batas, dan batas dihitung dari nilai dokter dan jadwal mundur saat evaluasi (`MarkLateAppointments.php:57`).
   - Seleksi backend memeriksa sesi Dibuka, waktu mulai, toleransi dokter terisi dan sedikitnya satu pendaftaran Terdaftar; status sesi dibaca ulang setelah kunci, sehingga sesi Dibatalkan atau Ditutup tidak diproses (D-637). Action tidak memfilter waktu akhir: sesi lintas tengah malam dievaluasi seperti sesi lain selama Dibuka. Pemicu dan transaksi dijelaskan di [backend §6](backend.md#6-jobcommandnotificationscheduler).
   - Isian toleransi menerima 1–65.535 menit sebagai batas penyimpanan (`UpdateDoctorLateToleranceRequest.php:21`, `CompleteAssignmentOnboardingRequest.php:60`), dan nilainya dibatasi menurut jam praktik dokter oleh domain 03. Bila nilai dokter kosong, penandaan dilewati.
   - Tidak ada pemberitahuan keterlambatan di aplikasi.
   - Pengisian awal ada di [onboarding](../02-access-organization/spec.md#4-aturan-bisnis) dan penyuntingan di [halaman jadwal](../03-schedule-sessions/ui.md#3-komponen-domain). Bentuk data ada di [data dokter](../02-access-organization/data.md#1-tabel-milik-domain), perilaku data contoh di [data sesi](../03-schedule-sessions/data.md#5-seederfactory-terkait), dan riwayat perubahan di [audit](../10-reports-audit/spec.md#4-aturan-bisnis). Rekomendasi Tidak Hadir muncul sebagai tindakan petugas, sesuai [UI](ui.md#3-komponen-domain).

### Jadwal mundur di antrean

Definisi, aturan pemasangan (siapa, kapan, batas menit, alasan, tawaran sesi berikutnya hari itu, ubah, hapus, kedaluwarsa) dan data riwayat dimiliki [Jadwal dan sesi](../03-schedule-sessions/spec.md#4-aturan-bisnis). Bagian ini hanya menulis sisi antrean.

1. **Aturan yang diputuskan:**
   - Petugas memasang, mengubah dan menghapus jadwal mundur dari halaman antrean. Halaman menampilkan tombol dan dialog Jadwal mundur serta baris tanda jadwal mundur aktif dengan Ubah dan Hapus ([UI §2](ui.md#2-susunan)). Hak dan hari sesi mengikuti aturan di domain 03. Pada sesi tanpa pasien Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa, tombol Jadwal mundur tidak aktif dengan keterangan “Belum ada pasien di sesi ini.”
   - Jadwal mundur tidak mengubah status, nomor atau posisi pendaftaran mana pun dan tidak memindahkan atau membatalkan pendaftaran. Pengaruhnya pada antrean hanya batas Terlambat ([Evaluasi Terlambat](#evaluasi-terlambat-dalam-aplikasi)).
   - Pemasangan, perubahan dan penghapusan ikut polling yang ada, tanpa jalur polling baru. Pasien menerima keterangan jadwal mundur yang hanya dibaca; kalimatnya baku di [05-queue/ui.md §4](ui.md#4-teks-ui-khusus-domain). Keterangan itu tidak memuat alasan, catatan, pelaku atau identitas pasien. Ringkasan publik tetap hanya membaca ([Ringkasan publik dan polling akun](#ringkasan-publik-dan-polling-akun)).
   - Panggil pertama pada sesi mengisi jam mulai praktik sebenarnya sesi itu. Panggil berikutnya tidak mengubahnya. Pengertian istilah dan letak kolom ada di domain 03 ([istilah](../03-schedule-sessions/spec.md#6-istilah--enum), [data](../03-schedule-sessions/data.md#1-tabel-milik-domain)).
2. **Keadaan sekarang:** pemasangan, perubahan, penghapusan, riwayat, dan jam mulai praktik sebenarnya sudah ada di server, dan datanya ikut halaman antrean, polling petugas, ringkasan publik, dan status pasien ([backend §5](backend.md#5-resource--props-inertia)). Tombol, dialog, baris tanda, dan kalimat untuk pasien sudah ada di layar (PK-30, D-715, D-716).

### Lewat jam praktik

1. **Aturan yang diputuskan:**
   - Antrean tetap dapat dijalankan pada [hari sesi](#hari-sesi-dan-sesi-dibatalkan) setelah `ends_at`. Tidak ada batas jam akhir untuk aksi antrean selama hari sesi belum berakhir.
   - Mulai `ends_at` dan selama hari sesi belum berakhir, bila masih ada pendaftaran Terdaftar, Terlambat atau Menunggu, halaman antrean menampilkan tanda "Melewati jam praktik, N pasien belum dilayani". N adalah jumlah pendaftaran berstatus itu; pasien Sedang Diperiksa tidak dihitung. Sesi Ditutup menampilkan tanda, sesi Dibatalkan tidak. Pada sesi lintas tengah malam tanda tidak pernah tampil, karena hari sesinya berakhir pada `ends_at`. Penanda sesi yang sama pada kalender asisten dimiliki [kalender asisten](../08-assistant-calendar/spec.md).
   - Petugas memutuskan per pasien dengan aksi yang sudah ada: layani, pindah jadwal (alasan wajib, [aturan pendaftaran](../04-booking/spec.md#47-ubah-jadwal)) atau Tidak Hadir. Tidak ada pemindahan atau pembatalan otomatis.
   - Pasien yang mulai diperiksa setelah `ends_at` dihitung sebagai dilayani setelah jam praktik untuk [laporan](../10-reports-audit/spec.md).
2. **Keadaan sekarang:** aksi antrean tidak dibatasi jam; Policy hanya memeriksa izin dan praktik yang dapat dioperasikan (`AppointmentPolicy.php:117–127`, `AppointmentSessionPolicy.php:50–58`). Perilaku itu sudah sesuai aturan. Tanda lewat jam praktik sudah ada di halaman antrean dan ikut polling petugas ([backend §5](backend.md#5-resource--props-inertia)). Kalender asisten menampilkannya di pita sesi dan panel detail ([../08-assistant-calendar/spec.md §4.14](../08-assistant-calendar/spec.md#414-keterlambatan-jadwal-mundur-dan-jam-praktik-terlewati)).

### Sisa pasien setelah sesi lewat

Sesi lewat adalah sesi yang `ends_at`-nya sudah terlewati dan [hari sesi](#hari-sesi-dan-sesi-dibatalkan), termasuk perpanjangannya bagi sesi lintas tengah malam, sudah berakhir.

1. **Aturan yang diputuskan:**
   - Pasien Terdaftar, Terlambat atau Menunggu yang tersisa pada sesi lewat tidak diubah otomatis. Sistem tidak memindahkan, membatalkan atau menandai mereka Tidak Hadir.
   - Mereka muncul di kartu “perlu ditangani” pada dashboard petugas, kartu yang sama dengan sesi berpasien yang tidak disentuh perubahan jadwal. Isi kartu, letak, dan kapan sebuah baris keluar dari kartu dimiliki [Pendaftaran](../04-booking/spec.md#413-dashboard-petugas).
   - Kartu menawarkan dua aksi saja: Tandai Tidak Hadir, atau Pindah jadwal. Dua aksi yang sama berlaku di semua layar tempat pasien itu ditangani (kartu, kalender asisten, halaman detail pendaftaran); Batalkan tidak ditawarkan, sebagai pengecualian atas [pembatalan petugas](../04-booking/spec.md#46-pembatalan). Alasan dan pemberitahuan pada Pindah jadwal mengikuti [ubah jadwal](../04-booking/spec.md#47-ubah-jadwal) dan [pemberitahuan ke pasien](../04-booking/spec.md#410-pemberitahuan-ke-pasien-aksi-mana-yang-memicu); aturannya tidak diulang di sini. Kartu tidak menawarkan Panggil maupun Selesai untuk sesi lewat; pasien Sedang Diperiksa yang tertinggal tidak termasuk tiga status itu dan tetap mengikuti aturan Selesai yang ada (tidak dibatasi hari sesi, wajib diselesaikan menurut [Satu pemeriksaan aktif per dokter dan per pasien](#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien)). Pindah jadwal dari kartu berlaku juga untuk pasien Menunggu menurut pengecualian di [ubah jadwal](../04-booking/spec.md#47-ubah-jadwal).
   - Tandai Tidak Hadir diizinkan pada pasien tersisa di sesi lewat walau hari sesi sudah berakhir. Ini pengecualian dari aturan hari sesi; Check-in, Panggil dan Pulihkan tetap hanya pada hari sesi, dan semua aksi tetap ditolak pada sesi Dibatalkan.
2. **Keadaan sekarang:** halaman antrean hanya menawarkan sesi hari ini atau yang berjalan, sehingga sesi lewat keluar dari pilihan (`StaffQueueData.php:138–145`). Bagian aturan di atas yang menyangkut antrean sudah mengikuti aturan: `MarkAppointmentNoShow` menerima Tandai Tidak Hadir bagi pasien Terdaftar, Terlambat, atau Menunggu setelah sesi lewat, sementara Check-in, Panggil, dan Pulihkan ditolak (`EnsureSessionAllowsQueueAction`, D-635); detail kalender hanya menawarkan Tandai Tidak Hadir di antara aksi antrean bagi pasien itu (D-636). Kartu “perlu ditangani” jenis pasien tersisa, Pindah jadwal bagi pasien Menunggu, dan penolakan Batalkan petugas bagi pasien tersisa sudah ada (PK-38, D-696..D-699): predikat server tunggal `EnsureSessionAllowsQueueAction::isRemainingAfterPassed` (status Terdaftar, Terlambat, atau Menunggu pada sesi yang tidak Dibatalkan dan sudah lewat) dipakai Batalkan, Pindah jadwal, kartu, dan flag aksi di kalender serta halaman detail pendaftaran. Satu hal tersisa: `ReorderQueue` (atur urutan) belum dibatasi bagi sesi lewat; ini bagian rujukan [kalender asisten §4.7 butir 1](../08-assistant-calendar/spec.md) dan dicatat di [09-open-items](../../09-open-items.md).

### Ringkasan publik dan polling akun

- Ringkasan jadwal umum adalah satu pengecualian untuk polling yang wajib login. Endpoint publik hanya membaca, mengirim angka ringkasan dan penanda waktu tanpa identitas pasien, serta dibatasi jumlah permintaannya. Aplikasi mengikuti aturan ini: `SessionSummaryController` tidak memanggil aksi penandaan Terlambat. Bentuk respons dan pemanggil berlogin ada di [backend](backend.md#5-resource--props-inertia).
- Ringkasan publik tersedia untuk sesi yang ada, termasuk sesi tertutup, Dibatalkan, lewat waktu, di luar horizon jadwal publik, atau dengan dokter/cabang nonaktif. Halaman jadwal publik memakai [aturan pemilihan jadwal](../03-schedule-sessions/spec.md#4-aturan-bisnis).
- Data polling pasien diproyeksikan dari pendaftaran milik akun. Data polling petugas mengikuti lingkup dan pilihan sesi halaman. Lihat [otorisasi berlapis](../../04-security-privacy.md#otorisasi-berlapis) dan [indikator serta fokus](ui.md#5-keadaan-memuatkosonggalat).

## 5. Status & transisi

Definisi nilai dan label [`AppointmentStatus`](../04-booking/spec.md#6-istilah--enum) serta transisi pendaftaran di luar antrean dimiliki domain pendaftaran.

| Pemicu | Status asal | Status tujuan | Akibat |
|---|---|---|---|
| Check-in | `registered`, `late` | `waiting` | Isi waktu check-in UTC. |
| Panggil, termasuk panggil berikutnya | `waiting` | `in_service` | Buat kunjungan dan isi pointer sesi. |
| Selesai | `in_service` | `completed` | Isi waktu selesai kunjungan. Kosongkan pointer jika menunjuk pendaftaran ini. |
| Evaluasi keterlambatan | `registered` | `late` | Catat event sistem dengan aktor kosong. Batas memuat jadwal mundur aktif ([Evaluasi Terlambat](#evaluasi-terlambat-dalam-aplikasi)). Status Terlambat tidak dicabut otomatis. |
| Tandai Tidak Hadir | `registered`, `late`, `waiting` | `no_show` | Konfirmasi petugas, tanpa alasan wajib. |
| Pulihkan ke antrean | `late`, `no_show` | `waiting` | Isi waktu check-in jika kosong, atur posisi sesuai pilihan petugas. |
| Atur urutan | `registered`, `waiting`, `late` | Status tetap | Tulis perubahan posisi untuk baris yang berpindah. |

Selain status asal di tabel, Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir hanya pada hari sesi (Tandai Tidak Hadir juga bagi pasien tersisa setelah sesi lewat, [Sisa pasien setelah sesi lewat](#sisa-pasien-setelah-sesi-lewat)), dan semua aksi ditolak pada sesi Dibatalkan ([Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)). Aturan hari sesi dan sesi Dibatalkan sudah diterapkan di aplikasi (D-635). Panggil juga ditolak bila dokter masih punya pasien Sedang Diperiksa di sesi mana pun atau pasien itu sedang diperiksa di sesi lain ([Satu pemeriksaan aktif per dokter dan per pasien](#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien)); aturan ini sudah diterapkan di aplikasi (D-638).

## 6. Istilah & enum

| Istilah | Arti |
|---|---|
| Nomor antrean | Bilangan bulat per sesi, misalnya 3. Muncul sebagai “Nomor Anda” di kartu pasien. |
| Urutan antrean | Posisi panggil, disimpan sebagai `sort_order` dan diubah melalui “Atur urutan” atau pemulihan. Untuk posisi sama, urutan mengikuti ID. |
| Nomor sedang dilayani | Nomor pasien yang sedang diperiksa dalam sesi, ditampilkan dengan label “Sedang dilayani”. |
| Toleransi pasien terlambat (pengaturan dokter) | Didefinisikan di [Jadwal dan sesi](../03-schedule-sessions/spec.md#6-istilah--enum). Dipakai evaluasi §4, dengan [data milik dokter](../02-access-organization/data.md#1-tabel-milik-domain). |
| Jadwal mundur | Didefinisikan di [Jadwal dan sesi](../03-schedule-sessions/spec.md#6-istilah--enum). Sisi antrean di §4 [Jadwal mundur di antrean](#jadwal-mundur-di-antrean). |
| Jam mulai praktik sebenarnya | Didefinisikan di [Jadwal dan sesi](../03-schedule-sessions/spec.md#6-istilah--enum). Panggil pertama mengisinya (§4 [Jadwal mundur di antrean](#jadwal-mundur-di-antrean)). |
| Melewati jam praktik | Keadaan sesi yang sudah mencapai `ends_at`, hari sesinya belum berakhir, dan masih punya pendaftaran Terdaftar, Terlambat atau Menunggu. Ditandai di halaman antrean dengan jumlah pasien belum dilayani (§4 [Lewat jam praktik](#lewat-jam-praktik)). Setelah hari sesi berakhir, pasien yang tersisa ditangani lewat §4 [Sisa pasien setelah sesi lewat](#sisa-pasien-setelah-sesi-lewat). |
| Ruang tetap (antrean) | Wadah bertinggi minimum untuk alasan "Panggil berikutnya" dan tombol "Atur urutan" (`CALL_NEXT_REASON_SLOT`, `REORDER_START_SLOT`), agar tabel antrean tidak bergeser saat polling. Penempatan: [UI §2](ui.md#2-susunan). |

Untuk istilah komponen lihat [Data Table](../../design/04-components/04-data-table.md) dan [navigasi](../../design/03-layout-navigation.md).

## 7. Keputusan & alasan

- D-48 — Validasi transisi memakai pesan seragam dengan label status asal dan tujuan agar petugas memahami kegagalan.
- D-147 — Kunci sesi dan periksa status serta kunjungan sebelum menulis agar satu sesi hanya memiliki satu pemeriksaan aktif; Check-in dan Panggil dibatasi pada hari sesi dan sesi yang tidak Dibatalkan (D-494) supaya kunjungan tidak bertanggal salah.
- D-148 — Halaman dan aksi petugas memakai izin antrean dan lingkup praktik sebagai batas akses.
- D-149 — Tombol per baris mengikuti aksi yang tersedia dan fokus kembali ke baris yang dioperasikan.
- D-150 — Evaluasi yang berjalan di aplikasi memakai nilai dokter saat pengecekan agar perubahan nilai tidak memerlukan sinkronisasi massal.
- D-151 — Rekomendasi ditampilkan di dalam baris pasien dan pesannya tidak bergantung pada angka toleransi yang tidak dikirim ke UI.
- D-152 — Petugas dapat melanjutkan antrean tanpa menunggu toleransi dan dapat memulihkan pasien ke posisi yang dipilih.
- D-153 — Urut ulang memakai daftar lengkap dan alasan agar perubahan posisi konsisten dan dapat ditelusuri.
- D-154 — Pengubahan status yang perlu konfirmasi dan pengaturan posisi memakai kontrol bernama agar dapat dilakukan dengan keyboard.
- D-155 — Proyeksi JSON datar membatasi informasi untuk tiap permukaan dan tetap menghormati gerbang akun.
- D-156 — Halaman dan polling petugas berbagi pembentuk data dan lingkup pemilihan sesi agar hasilnya selaras.
- D-157 — Satu hook menjaga versi dan kesegaran data di semua permukaan ter-poll.
- D-158 — Permukaan ter-poll memakai data awal dan indikator kesegaran agar perubahan dapat dipantau tanpa reload dan tanpa mengganggu fokus.
- D-166 — Flash dijaga melewati permintaan polling agar hasil aksi tampil pada permintaan redirect yang menunggunya.
- D-241 — Antrean menyediakan pintasan pemeriksaan bagi petugas yang dapat membuka kunjungan.
- D-265 — Antrean memakai Data Table dengan urutan operasional karena pengurutan manual adalah aksi tersendiri.
- D-270 — Ruang tetap untuk alasan panggil dan tombol pengurutan mempertahankan letak tabel saat polling.
- D-271 — Aksi massal antrean dibatasi pada Tidak Hadir dengan konfirmasi dan hasil parsial untuk baris yang dapat diproses.
- D-272 — Aksi massal memakai urutan waktu pendaftaran dan ID supaya urutan pemrosesan konsisten terlepas dari urutan pilihan.
- D-286 — Batas request aksi massal mengikuti jumlah baris terbesar yang dapat dipilih pada satu halaman daftar.
- D-316 — Pengurutan oleh kalender memakai syarat dan kontrak aksi pengurutan sesi yang sama.
- D-317 — Posisi dan ID menjadi pengurut yang sama di antrean dan kotak berantrean kalender.
- D-384 — Pemilihan sesi berbagi scope awal hari di zona cabang agar perhitungan kalender seragam.
- D-387 — Satu gaya Select membungkus dipakai pada pemilih yang harus menampilkan nama lengkap.
- D-391 — Relasi kunjungan dimuat di awal agar Policy kunjungan dapat memeriksa praktik asisten tanpa lazy loading.
- D-436 — Sesi Dibatalkan dikeluarkan dari pilihan antrean dan pembatalan pendaftaran aktif ditangani dengan aturan pendaftaran.
- D-439 — Hak antrean hanya berasal dari role, profil dokter, dan penugasan asisten (tanpa izin langsung per akun) dan dibatasi menurut praktik, agar tidak meluas ke praktik lain.
- D-444 — Aturan otorisasi lintas aplikasi melindungi keberadaan data di luar lingkup pengguna.
- D-452 — Ringkasan angka publik hanya membaca agar permintaan anonim tidak memutasi data antrean.
- D-453 — Pemberitahuan untuk Tidak Hadir memberi pasien informasi yang dapat ditindaklanjuti melalui saluran yang disepakati.
- D-463 — Target keterlambatan tampilan TC-31 tetap dicatat sebagai belum terbukti sampai pengukuran diputuskan.
- D-472 — Ketepatan limiter per IP bergantung pada alamat pengunjung asli dari perantara tepercaya.
- D-473 — Contoh payload polling memakai struktur aplikasi dan pointer serta versi dicatat pada sesi.
- D-475 — Tempat Tidak Hadir bisa dipakai pasien lain dengan jalur pemulihan oleh petugas bila pasien datang.
- D-556 — Kuota pasien Tidak Hadir kembali saat itu juga dalam transaksi yang sama dengan perubahan status, melengkapi D-475 dan menutup OQ-140 (keputusan user, 13 Des 2026); alasan: tempat itu seharusnya langsung bisa dipakai pasien lain, sama seperti pembatalan.
- D-488 — Toleransi pasien terlambat tidak diberi angka bawaan karena kondisi di lapangan bervariasi; keterlambatan yang sebenarnya ditangani petugas lewat jadwal mundur (D-520), bukan lewat angka tetap.
- D-494 — Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir hanya pada hari sesi (Tandai Tidak Hadir juga bagi pasien tersisa setelah sesi lewat), semua aksi antrean ditolak pada sesi Dibatalkan, dan penanda Terlambat otomatis tidak berlaku untuk sesi Dibatalkan atau Ditutup, karena kunjungan medis bertanggal salah dan status mustahil mudah terjadi lewat salah klik di kalender.
- D-496 — Panggil ditolak selama dokter masih punya pasien Sedang Diperiksa di sesi mana pun, dengan pesan menyebut pasien yang tertinggal, karena satu dokter tidak boleh tampak memeriksa dua pasien; status tidak pernah diubah otomatis.
- D-638 — Pemeriksaan lintas sesi dijalankan `StartAppointmentService` setelah pemeriksaan sesi yang sama, berurutan per dokter lalu per pasien, dengan teks "{nama} (nomor {n}) di sesi {hari, tanggal} {jam} masih Sedang Diperiksa. Tandai Selesai dulu sebelum memanggil pasien berikutnya." dan "{nama} sedang diperiksa di {cabang}. Tunggu sampai pemeriksaan itu selesai."; dokter, sesi, lalu baris pasien dikunci sebelum bacaan biasa mana pun; flag tombol tidak diubah; alasan: petugas mendapat jalan keluar yang jelas (siapa yang harus diselesaikan atau di mana pasien diperiksa), dua Panggil paralel tidak boleh sama-sama lolos, dan menunggu sampai tombol tahu seluruh keadaan lintas sesi akan menambah query tiap polling.
- D-499 — Pemulihan antrean memakai definisi pendaftaran aktif untuk aturan satu waktu (milik pendaftaran), bukan definisi pemakai kuota, karena hanya pendaftaran yang masih berjalan yang menghalangi.
- D-509 — Panggil ditolak bila pasien itu sedang diperiksa di sesi lain di cabang mana pun, dengan pesan menyebut cabangnya, sebagai pengaman terakhir di samping D-491 dan D-496.
- D-520 — Sisi antrean jadwal mundur (tombol, dialog, badge, Ubah dan Hapus, ikut polling) ada di halaman antrean karena petugas yang menjalankan antrean yang tahu bahwa pelayanan mundur, dan sistem tidak menebak.
- D-521 — Batas Terlambat memuat menit jadwal mundur supaya pasien tidak ditandai Terlambat karena dokter atau antrean mundur; status Terlambat tidak dicabut otomatis karena hanya petugas yang mengembalikan pasien ke antrean.
- D-523 — Antrean tetap bisa dijalankan setelah jam praktik selesai dengan tanda jumlah pasien belum dilayani dan keputusan per pasien oleh petugas, karena keadaan di lapangan tidak bisa ditebak sistem dan tidak boleh ada pemindahan atau pembatalan otomatis.
- D-524 — Pasien melihat keterangan jadwal mundur hanya baca, tanpa alasan dan tanpa identitas, supaya orang yang menunggu tahu tanpa membuka data pasien lain (sejalan D-452; disesuaikan D-797).
- D-703 — kalimat jadwal mundur untuk pasien baku dan dipakai persis (teksnya di [ui.md §4](ui.md#4-teks-ui-khusus-domain)); badge petugas dan penanda kalender asisten tetap memakai teks petugas, dan teks WhatsApp tidak berubah; alasan: kalimatnya tenang dan jelas bagi pasien tanpa menyalahkan siapa pun (keputusan user 17 Des 2026; disesuaikan D-797).
- D-715 — Layar antrean petugas untuk jadwal mundur: tombol “Jadwal mundur” dan “Panggil berikutnya” mulai 768 px satu baris dengan aksi kedua di kiri tombol utama, sedangkan di bawah 768 px keduanya bertumpuk dan sama-sama selebar wadah dengan “Panggil berikutnya” di atas “Jadwal mundur”; urutan kode tetap “Jadwal mundur” lalu “Panggil berikutnya” (`flex-col-reverse md:flex-row`, pola [`queue-reorder-panel.tsx`](../../../resources/js/components/queue/queue-reorder-panel.tsx) dan footer dialog di [01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) dan [05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md): tumpukan tombol menaruh aksi utama di atas, dan [design/03-layout-navigation.md §5](../../design/03-layout-navigation.md) butir 5 meminta tombol utama melebar penuh); “Jadwal mundur” tetap tombol di ponsel dan tidak masuk menu “Lainnya”, dan ini pengecualian atas keputusan user 17 Des 2026, aturan dan alasannya ada di [design/03-layout-navigation.md §5](../../design/03-layout-navigation.md#5-header-halaman) butir 5 dan D-719 di bagian “Keputusan & alasan” berkas itu; urutan Tab di ponsel berbeda dari urutan tampilan, sama dengan pola footer dialog, dan itu bagian dari [OQ-152](../../09-open-items.md#oq-152) yang belum diputuskan; keterangan (termasuk keterangan tunggal sesi kosong, D-718) tetap di bawah kedua tombol; tanpa “Jadwal mundur”, “Panggil berikutnya” tetap seperti sebelum paket ini (penuh lebar di ponsel, selebar isinya mulai 768 px); letak tombol di ponsel adalah keputusan orchestrator 17 Des 2026 setelah satu baris di semua lebar (keputusan mandor sebelumnya) melanggar butir 5 itu; baris tanda memakai permukaan kartu angka; dialog pasang, ubah, dan hapus mengikuti pola dialog Pulihkan dan Tidak Hadir (teksnya di [ui.md §4](ui.md#4-teks-ui-khusus-domain)); fokus kembali ke pemicu, ke “Ubah” sesudah pasang, dan ke “Jadwal mundur” atau judul header sesudah hapus lewat `onCloseAutoFocus` dialog dengan hasil terakhir dicatat di `delayOutcome` (bukan `pendingFocus`, karena fokus harus ditetapkan saat dialog selesai menutup); tombol “Jadwal mundur” dan “Ubah” hanya tampil bila halaman punya `delayForm` (data itu hanya ikut halaman, bukan polling), sedangkan “Hapus” hanya butuh hak mengelola; ruang keterangan di bawah kedua tombol tetap setinggi tiga baris seperti slot yang sudah ada (D-158), karena alasan “Jadwal mundur” paling banyak dua baris dan datang bersama alasan “Panggil berikutnya” satu baris, jadi totalnya paling banyak tiga baris; gabungan yang melewati tiga baris hanya terjadi bila halaman dibiarkan terbuka melewati hari sesi sementara masih ada pasien Sedang Diperiksa, dan gabungan itu tidak diberi ruang tambahan; alasan: petugas harus bisa memasang dan menghapus tanda dari satu layar tanpa tombol yang tidak berbuat apa-apa dan tanpa tabel bergeser saat polling (keputusan mandor 17 Des 2026 atas pertanyaan tukang).
- D-716 — Kalimat jadwal mundur untuk pasien ditulis sekali (`patientDelayText`) dan dipakai di kartu “Antrean hari ini” (Beranda dan detail pendaftaran), kartu sesi jadwal publik, dan kartu sesi di halaman mendaftar pasien; halaman walk-in petugas tidak memasangnya; alasan: pasien tahu bahwa pelayanan mundur di tempat ia melihat sesinya, dengan kalimat yang sama persis (D-703), hanya menit dan tanpa alasan (D-524); halaman walk-in petugas tidak termasuk karena petugas sudah melihat tanda di antrean.
- D-718 — keputusan user 17 Des 2026: pada sesi kosong satu kalimat “Belum ada pasien di sesi ini.” menjadi keterangan kedua tombol, “Jadwal mundur” dan “Panggil berikutnya”; mempersempit D-714 untuk keadaan sesi kosong; alasan: dua kalimat hampir sama tanpa petunjuk pemiliknya membingungkan petugas. Batas tafsir (keputusan mandor): sesi kosong = tabel antrean sesi itu tidak berisi pasien sama sekali (`appointments` yang sama dengan yang dirender tabel, `show.tsx`) dan alasan server “Jadwal mundur” adalah `no_patient` (dikenali dari teksnya karena server hanya mengirim teks; tanpa field server baru). Sesi yang hanya berisi pasien Selesai atau Tidak Hadir bukan sesi kosong dan tetap menampilkan dua kalimat (sisa yang disadari); keadaan lain tidak berubah; ruang tiga baris dan test “tabel tidak bergeser” tetap berlaku.
- D-714 — Teks petugas untuk pesan tolak dan toast jadwal mundur ditetapkan di [backend §7](backend.md#7-kode-galat--pesan); alasan: teksnya menyebut apa yang perlu dibetulkan petugas dengan istilah yang sudah dipakai di halaman ini, dan sesi Dibatalkan memakai pesan antrean yang sudah ada.
- D-526 — Jam mulai praktik sebenarnya diisi saat Panggil pertama tanpa tombol tambahan, karena user hanya meminta pengumpulan data dan Panggil pertama sudah menandai awal pemeriksaan.
- D-536 — Sesi lintas tengah malam tetap dapat dijalankan sampai `ends_at` dan pasien yang tersisa setelah sesi lewat tidak diubah otomatis, melainkan diserahkan ke petugas lewat kartu “perlu ditangani” dengan dua aksi saja, karena sistem tidak boleh menebak nasib pasien yang belum terlayani.
- D-491 — Pemulihan dari Tidak Hadir mengikuti aturan pendaftaran aktif agar pasien tidak memegang dua pendaftaran pada waktu yang sama, termasuk lintas cabang.
- DL-09 — Riwayat pendaftaran dan antrean berbagi tabel event karena peristiwa yang dicatat mencakup persetujuan dan penolakan.
- DL-10 — Pointer dan versi ditempatkan pada sesi karena keduanya berelasi satu-ke-satu dengan sesi.
- DL-16 — Batas dihitung saat evaluasi agar pemutakhiran nilai dokter berlaku tanpa penulisan ulang batas setiap pendaftaran.
- DL-17 — Perubahan toleransi dicatat melalui catatan aktivitas sehingga riwayat mudah ditelusuri.
- DL-30 — Check-in direkam sebagai waktu pada status Menunggu agar transisi layanan tetap sederhana.
- DL-36 — Satu pemeriksaan aktif per sesi dan pemulihan bawaan ke bagian akhir menjaga pemanggilan tetap berurutan.
- DL-43 — Angka antrean dan kuota dapat dilihat publik untuk mendukung pilihan sesi tanpa memberi identitas pasien.
- D-541 — Jadwal mundur hilang saat semua pasien sesi selesai dilayani atau saat hari sesi berakhir; definisi hari sesi di bagian "Hari sesi dan sesi Dibatalkan", dan aturan kedaluwarsanya milik 03.
- D-542 — Tombol Jadwal mundur tidak aktif dengan keterangan “Belum ada pasien di sesi ini.” pada sesi tanpa pasien Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa, karena tanda itu hanya bermakna bagi pasien yang belum dilayani; pada sesi kosong kalimat ini menjadi satu-satunya keterangan kedua tombol (D-718).
- D-635 — Aturan sesi untuk aksi antrean ditulis sekali di `EnsureSessionAllowsQueueAction` dan jendela hari sesi sekali di `AppointmentSession`, dengan teks petugas "Sesi ini sudah dibatalkan. Aksi antrean tidak bisa dilakukan." dan "Aksi ini hanya bisa dilakukan pada hari sesi, {hari, tanggal}."; alasan: server, tombol kalender, dan test memakai satu aturan yang sama sehingga tidak bisa berbeda, dan pesan menyebut hari yang benar sebagai jalan keluar.
- D-636 — Flag aksi di detail kalender memakai predikat penjaga yang sama; semua flag antrean mati pada sesi Dibatalkan dan alasan Selesai nonaktif untuk pasien yang belum selesai menyebut sesi dibatalkan; `cancel` dan `reschedule` tidak diubah (pekerjaan lain); alasan: tombol tidak boleh menawarkan aksi yang pasti ditolak server.
- D-637 — Penanda Terlambat hanya memilih sesi Dibuka dan memeriksa ulang status sesi setelah kunci; sesi lintas tengah malam diperlakukan seperti sesi lain selama Dibuka; alasan: sesi Dibatalkan atau Ditutup tidak boleh mengubah status pasien, dan status sesi bisa berubah antara pemilihan dan kunci.
- D-539 — Pasien tersisa setelah sesi lewat hanya punya Tandai Tidak Hadir dan Pindah jadwal di semua layar; Batalkan tidak ditawarkan; pengecualiannya tertulis di aturan pembatalan petugas milik 04.
- D-780 — Menit jadwal mundur untuk batas Terlambat dibaca dari baris sesi yang sudah terkunci lewat penentu tanda aktif yang sudah ada (`AppointmentSession::activeDelayMinutes`), dan pemilihan kandidat tidak menghitung batas; alasan: pemasangan yang serentak dengan evaluasi menghasilkan satu hasil yang pasti, dan rumus batas hanya ada di satu tempat.
- D-781 — Tanda "Melewati jam praktik" dihitung satu fungsi di `AppointmentSession` (`pastHoursUnservedCount`) yang dipakai antrean, pita kalender, dan panel detail kalender; hasilnya angka atau `null`, tampil mulai tepat `ends_at` sampai hari sesi berakhir, sesi Ditutup ikut dan sesi Dibatalkan tidak; alasan: tiga layar tidak boleh menampilkan angka yang berbeda, dan aksi antrean pada sesi Ditutup masih boleh sehingga pasien yang tersisa tetap perlu ditandai. Angka ini berbeda dari laporan (D-763), yang menghitung pasien yang mulai diperiksa setelah `ends_at`.
- D-782 — Tanda "Melewati jam praktik" di Antrean adalah baris tersendiri tepat di atas kartu angka, terpisah dari baris jadwal mundur, memakai kartu yang sama (`border-0 bg-muted`) dengan ikon `TimerOff`; bukan badge karena kalimatnya tidak muat di 390 px, bukan alert karena polling tidak boleh diumumkan; tanpa ruang cadangan, jadi tanpa tanda tidak ada tempat kosong; alasan: dua keadaan itu berbeda artinya (jadwal mundur adalah perkiraan, lewat jam adalah keadaan sesi) dan tidak boleh tertukar atau menyatu.
- D-797 — sebutan layar antrean umum dihapus dari aturan antrean karena layar TV di ruang tunggu bukan cakupan produk ([01-product.md](../../01-product.md#tidak-termasuk-non-goal)); alasan: keputusan user 17 Des 2026, menghindari aturan untuk layar yang tidak ada.

## 8. Hal terbuka

- [OQ-51](../../09-open-items.md#oq-51) — Lebar tabel pada tablet, termasuk kolom pemilihan dan baris Terlambat → [09-open-items](../../09-open-items.md#oq).
- Pengukuran target kesegaran dan uji beban TC-31 → [09-open-items](../../09-open-items.md#oq).
- [OQ-133](../../09-open-items.md#oq-133) — Akar timeout dialog Tidak Hadir pada test Browser, bagian dari pemeriksaan teknis testing yang masih dugaan → [09-open-items](../../09-open-items.md#oq-133).
- [OQ-111](../../09-open-items.md#oq-111) — Ketahanan flash sesi database pada permintaan polling paralel → [09-open-items](../../09-open-items.md#oq).
