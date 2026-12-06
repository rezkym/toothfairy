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
| QUEUE-04 | Transisi antrean memeriksa status asal sesuai tabel §5. Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir juga hanya pada hari sesi, dan semua aksi antrean ditolak pada sesi Dibatalkan (§4 [Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)). | [tests.md §1](tests.md#1-tc-prd--berkas-test) untuk transisi. Aturan hari sesi dan sesi Dibatalkan belum ada test. |
| QUEUE-05 | Petugas dapat menandai Tidak Hadir pada status yang memenuhi syarat tanpa menunggu toleransi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-06 | Sistem mengevaluasi keterlambatan berdasarkan toleransi dokter. Perilaku saat ini ada di §4. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-07 | Pasien yang tidak hadir tidak menghalangi panggilan bagi pasien Menunggu berikutnya. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-08 | Petugas dapat memulihkan pasien Terlambat atau Tidak Hadir dan memilih posisi tanpa menyela pemeriksaan aktif. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-09 | Nomor, status dan kuota aktif diperbarui tanpa memuat ulang halaman. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-10 | Perubahan status dan posisi tercatat bersama waktu dan aktor yang relevan. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| QUEUE-11 | Sesi Dibatalkan keluar dari pemilihan antrean dan semua aksi antrean pada sesi itu ditolak (§4 [Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)). Pendaftaran aktif mengikuti [aturan pembatalan sesi](../04-booking/spec.md#4-aturan-bisnis). | [tests.md §1](tests.md#1-tc-prd--berkas-test) untuk pemilihan sesi. Pembatalan otomatis pendaftaran aktif saat sesi dibatalkan dan penolakan aksi antrean pada sesi Dibatalkan belum ada test. |
| QUEUE-12 | Antrean menampilkan rekomendasi Tidak Hadir untuk pasien Terlambat. Petugas yang mengonfirmasi perubahan status. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-02 | Komponen aktif mengikuti [jadwal polling cepat](../../02-architecture.md#polling). Ringkasan sesi publik mengikuti §4. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-04 | Hasil aksi sendiri tampil dari respons halaman, tanpa menunggu polling berikutnya. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-05 | Versi respons polling dijaga agar data lama tidak menimpa data yang lebih baru. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| LIVE-06 | Komponen memberi indikator saat data basi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-14 | Antrean memakai satu nilai toleransi per dokter. Pengaturan dan audit dirujuk di §4. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| BOOK-03 | Definisi pendaftaran aktif dan dampak pengembalian kuota Tidak Hadir pada batas satu pendaftaran aktif per pasien per sesi ada di [pendaftaran](../04-booking/spec.md#3-kebutuhan). | [tests.md §1](tests.md#1-tc-prd--berkas-test) untuk perilaku antrean. Dampak aturan baru terhadap BOOK-03 belum ada test. |

## 4. Aturan bisnis

### Pemilihan sesi dan pelayanan

- Opsi layar antrean adalah sesi dalam lingkup pengguna yang mulai pada hari ini menurut zona cabang, atau sedang berlangsung menurut waktu mulai dan akhir, termasuk sesi lintas tengah malam. Sesi Dibatalkan dikeluarkan. Urutkan pilihan menurut waktu mulai lalu ID. Pemilihan bawaan mengambil sesi berjalan pertama, lalu sesi mendatang pertama, lalu sesi terakhir dalam pilihan. Pembatalan otomatis pendaftaran aktif dan pengembalian kuotanya adalah [aturan pendaftaran](../04-booking/spec.md#4-aturan-bisnis).
- Nomor awal diberikan saat pendaftaran disetujui, termasuk persetujuan pada alur walk-in petugas. Perubahan posisi panggil mempertahankan nomor antrean. Baris antrean dan pemanggilan memakai posisi kemudian ID. Hanya pasien Menunggu yang dapat dipanggil, dan paling banyak satu pasien sedang diperiksa pada satu sesi. Batas yang berlaku lintas sesi untuk satu dokter dan untuk satu pasien ada di [Satu pemeriksaan aktif per dokter dan per pasien](#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien). Petugas dapat memanggil pasien Menunggu berikutnya meskipun ada pasien Terlambat atau Tidak Hadir.
- Panggil membuka kunjungan. Selesai menutup kunjungan dan memungkinkan panggilan berikutnya. Penulisan catatan pemeriksaan diatur di [rekam medis](../06-clinical-records/spec.md).
- Pada panel kalender, ketersediaan dan alasan tombol “Selesai” diturunkan dari status dan Policy. Kelengkapan catatan medis tidak menjadi syarat tombol. Lihat [kontrak panel](../08-assistant-calendar/backend.md#7-kode-galat--pesan).
- Atur urutan mencakup seluruh baris Terdaftar, Menunggu dan Terlambat pada sesi, dengan sekurangnya dua baris dan satu alasan. [Kontrak aksi](backend.md#3-action) menjaga posisi baris dengan status lain. Kalender memakai syarat pengurutan yang sama untuk perpindahan dalam satu sesi. Pindah sesi mengikuti [pendaftaran](../04-booking/spec.md#4-aturan-bisnis).

### Hari sesi dan sesi Dibatalkan

1. **Aturan yang diputuskan:**
   - Check-in, Panggil (termasuk Panggil berikutnya), Pulihkan, dan Tandai Tidak Hadir (tunggal dan massal) hanya boleh pada **hari sesi**: tanggal hari ini menurut zona waktu cabang sama dengan tanggal mulai sesi menurut zona waktu cabang. Di luar hari sesi, server menolak aksi itu.
   - **Semua** aksi antrean (check-in, panggil, selesai, tandai Tidak Hadir, pulihkan, atur urutan) ditolak bila sesi berstatus Dibatalkan.
   - Agar Selesai tetap dapat dilakukan, sesi tidak boleh dibatalkan selama masih punya pasien Sedang Diperiksa; aturannya milik [Jadwal dan sesi](../03-schedule-sessions/spec.md#perubahan-sesi-dan-pasien-terdampak).
   - Penanda Terlambat otomatis (`MarkLateAppointments`) tidak berlaku untuk sesi Dibatalkan atau Ditutup. Bagian keterlambatan lain tetap menunggu hasil sesi diskusi keterlambatan (lihat [Evaluasi Terlambat dalam aplikasi](#evaluasi-terlambat-dalam-aplikasi)).
   - Tombol Check-in, Panggil, Pulihkan, dan Tidak Hadir di detail kalender asisten disembunyikan untuk tanggal selain hari sesi; aturan tampilannya milik [kalender asisten](../08-assistant-calendar/spec.md).
2. **Keadaan sekarang:** action antrean tidak memeriksa tanggal atau status sesi (`CheckInAppointment.php:18–36`, `StartAppointmentService.php:18–42`, `RestoreAppointmentToQueue.php:27–50`, `MarkAppointmentNoShow.php:18–35`). Policy `operateQueue` hanya memeriksa izin dan lingkup praktik (`AppointmentPolicy.php:54–77`). Halaman antrean hanya menawarkan sesi hari ini atau yang berjalan dan mengeluarkan sesi Dibatalkan (`StaffQueueData.php:81–88`), tetapi endpoint POST tidak dibatasi. Detail kalender menampilkan tombol untuk tanggal mana pun (`CalendarAppointmentDetailResource.php:81–86`). Seleksi `MarkLateAppointments` tidak menyaring status sesi (`MarkLateAppointments.php:24–29`). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
3. Harapan test yang ada berubah saat tiket: `tests/Feature/Queue/CheckInAppointmentTest.php:53` menyatakan check-in tidak dibatasi waktu sesi (sebelum mulai, saat berjalan, dan sesudah berakhir). Lihat [tests.md §2](tests.md#pekerjaan-test-terpisah).

### Satu pemeriksaan aktif per dokter dan per pasien

1. **Per dokter (aturan yang diputuskan):** Panggil ditolak selama dokter yang sama masih punya pasien Sedang Diperiksa di sesi **mana pun** (bukan hanya sesi yang dipanggil). Pesan menyebut pasien yang tertinggal agar petugas menandainya Selesai dulu. Status pasien tidak pernah diubah otomatis.
2. **Per pasien (aturan yang diputuskan):** Panggil ditolak bila pasien yang sama sedang Sedang Diperiksa di sesi lain, di cabang mana pun. Pesan menyebut cabangnya, misalnya "Pasien sedang diperiksa di cabang Padang". Aturan ini pengaman terakhir di samping aturan [satu pasien satu waktu](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan) dan aturan per dokter di atas.
3. **Keadaan sekarang:** `StartAppointmentService` hanya memeriksa pasien Sedang Diperiksa di sesi yang sama (`StartAppointmentService.php:46–53`, kunci galat `queue.another_in_service`). Pasien Sedang Diperiksa yang tertinggal setelah sesi berakhir tidak menghalangi Panggil di sesi lain dokter itu, dan pasien yang sama tidak diperiksa lintas sesi. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Tidak Hadir dan pemulihan

- Petugas dapat menandai Tidak Hadir dari status pada §5 sekalipun rekomendasi belum muncul. Aksi massal “Tandai tidak hadir” meminta konfirmasi, menjalankan aksi yang sama untuk setiap baris terpilih dan melaporkan hasil per baris yang dilewati. Satu baris gagal tidak membatalkan keberhasilan baris lain.
- Pulihkan dan Tandai Tidak Hadir hanya pada hari sesi (lihat [Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)).
- Pemulihan memakai posisi paling akhir sebagai bawaan. Petugas boleh memilih posisi setelah pasien lain yang masih ada dalam antrean sesi. Nomor antrean tetap dan pelayanan pasien yang sedang diperiksa berlanjut.
- Tempat pasien Tidak Hadir dikembalikan ke kuota sehingga dapat dipakai pasien lain. Saat sesi sudah penuh, petugas masih boleh memulihkan pasien Tidak Hadir setelah mengonfirmasi peringatan “sesi sudah penuh”. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Saat ini `AppointmentStatus::consumesCapacity()` masih menghitung Tidak Hadir dan aksi pemulihan berjalan tanpa peringatan atau konfirmasi sesi penuh. Lihat [aturan kapasitas dan BOOK-03](../04-booking/spec.md#4-aturan-bisnis) serta [hal terbuka](#8-hal-terbuka) untuk waktu pengembalian tempat.
- Pemulihan pasien Tidak Hadir ke antrean tunduk pada [aturan pendaftaran aktif](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan). Jika pasien yang sama memiliki pendaftaran aktif lain pada sesi yang beririsan, termasuk lintas cabang, pemulihan ditolak dengan pesan yang menjelaskan bentroknya. Status yang dihitung sebagai pendaftaran aktif lain mengikuti [definisi di pendaftaran](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan), bukan definisi pemakai kuota. Rumus irisan interval dimiliki [domain 03](../03-schedule-sessions/data.md#2-invarian). Saat ini `RestoreAppointmentToQueue` tidak membandingkan interval pendaftaran pasien. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Saat petugas menandai Tidak Hadir, konfirmasi penawaran kirim WhatsApp dengan bawaan “Kirim” mengikuti [aturan pemberitahuan](../09-notifications/spec.md#4-aturan-bisnis). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Evaluasi Terlambat dalam aplikasi

- `ClinicClock::lateDeadline()` menghitung batas `max(starts_at, approved_at ?? starts_at) + late_after_minutes` sebagai waktu UTC. Evaluasi hanya menyentuh status Terdaftar yang telah melewati batas. Tepat pada batas belum Terlambat. Waktu batas dihitung dari nilai dokter saat evaluasi.
- Isian saat ini menerima 1–65.535 menit. Bila nilai dokter kosong, penandaan dilewati. Pengisian awal ada di [onboarding](../02-access-organization/spec.md#4-aturan-bisnis) dan penyuntingan di [halaman jadwal](../03-schedule-sessions/ui.md#3-komponen-domain). Bentuk data ada di [data dokter](../02-access-organization/data.md#1-tabel-milik-domain), perilaku data contoh di [data sesi](../03-schedule-sessions/data.md#5-seederfactory-terkait), dan riwayat perubahan di [audit](../10-reports-audit/spec.md#4-aturan-bisnis).
- Penanda Terlambat otomatis tidak berlaku untuk sesi Dibatalkan atau Ditutup ([Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Seleksi backend saat ini memeriksa waktu mulai. Action penandaan tidak memfilter waktu akhir atau status sesi. Pemicu dan transaksi dijelaskan di [backend §6](backend.md#6-jobcommandnotificationscheduler). Rekomendasi Tidak Hadir muncul sebagai tindakan petugas, sesuai [UI](ui.md#3-komponen-domain).

Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).

### Ringkasan publik dan polling akun

- Ringkasan jadwal umum adalah satu pengecualian untuk polling yang wajib login. Endpoint publik hanya membaca, mengirim angka ringkasan dan penanda waktu tanpa identitas pasien, serta dibatasi jumlah permintaannya. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Saat ini `SessionSummaryController` masih memanggil aksi penandaan Terlambat. Bentuk respons dan pemanggil berlogin ada di [backend](backend.md#5-resource--props-inertia).
- Ringkasan publik tersedia untuk sesi yang ada, termasuk sesi tertutup, Dibatalkan, lewat waktu, di luar horizon jadwal publik, atau dengan dokter/cabang nonaktif. Halaman jadwal publik memakai [aturan pemilihan jadwal](../03-schedule-sessions/spec.md#4-aturan-bisnis).
- Data polling pasien diproyeksikan dari pendaftaran milik akun. Data polling petugas mengikuti lingkup dan pilihan sesi halaman. Lihat [otorisasi berlapis](../../04-security-privacy.md#otorisasi-berlapis) dan [indikator serta fokus](ui.md#5-keadaan-memuatkosonggalat).

## 5. Status & transisi

Definisi nilai dan label [`AppointmentStatus`](../04-booking/spec.md#6-istilah--enum) serta transisi pendaftaran di luar antrean dimiliki domain pendaftaran.

| Pemicu | Status asal | Status tujuan | Akibat |
|---|---|---|---|
| Check-in | `registered`, `late` | `waiting` | Isi waktu check-in UTC. |
| Panggil, termasuk panggil berikutnya | `waiting` | `in_service` | Buat kunjungan dan isi pointer sesi. |
| Selesai | `in_service` | `completed` | Isi waktu selesai kunjungan. Kosongkan pointer jika menunjuk pendaftaran ini. |
| Evaluasi keterlambatan saat ini | `registered` | `late` | Catat event sistem dengan aktor kosong. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq). |
| Tandai Tidak Hadir | `registered`, `late`, `waiting` | `no_show` | Konfirmasi petugas, tanpa alasan wajib. |
| Pulihkan ke antrean | `late`, `no_show` | `waiting` | Isi waktu check-in jika kosong, atur posisi sesuai pilihan petugas. |
| Atur urutan | `registered`, `waiting`, `late` | Status tetap | Tulis perubahan posisi untuk baris yang berpindah. |

Selain status asal di tabel, Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir hanya pada hari sesi, dan semua aksi ditolak pada sesi Dibatalkan ([Hari sesi dan sesi Dibatalkan](#hari-sesi-dan-sesi-dibatalkan)). Panggil juga ditolak bila dokter masih punya pasien Sedang Diperiksa di sesi mana pun atau pasien itu sedang diperiksa di sesi lain ([Satu pemeriksaan aktif per dokter dan per pasien](#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien)). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

## 6. Istilah & enum

| Istilah | Arti |
|---|---|
| Nomor antrean | Bilangan bulat per sesi, misalnya 3. Muncul sebagai “Nomor Anda” di kartu pasien. |
| Urutan antrean | Posisi panggil, disimpan sebagai `sort_order` dan diubah melalui “Atur urutan” atau pemulihan. Untuk posisi sama, urutan mengikuti ID. |
| Nomor sedang dilayani | Nomor pasien yang sedang diperiksa dalam sesi, ditampilkan dengan label “Sedang dilayani”. |
| Toleransi keterlambatan | Bilangan menit yang digunakan evaluasi §4, dengan [data milik dokter](../02-access-organization/data.md#1-tabel-milik-domain). |
| Ruang tetap (antrean) | Lihat penempatan di [UI §2](ui.md#2-susunan). |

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
- D-488 — Toleransi dan dampak keterlambatan di lapangan menunggu pembahasan khusus.
- D-494 — Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir hanya pada hari sesi, semua aksi antrean ditolak pada sesi Dibatalkan, dan penanda Terlambat otomatis tidak berlaku untuk sesi Dibatalkan atau Ditutup, karena kunjungan medis bertanggal salah dan status mustahil mudah terjadi lewat salah klik di kalender.
- D-496 — Panggil ditolak selama dokter masih punya pasien Sedang Diperiksa di sesi mana pun, dengan pesan menyebut pasien yang tertinggal, karena satu dokter tidak boleh tampak memeriksa dua pasien; status tidak pernah diubah otomatis.
- D-499 — Pemulihan antrean memakai definisi pendaftaran aktif untuk aturan satu waktu (milik pendaftaran), bukan definisi pemakai kuota, karena hanya pendaftaran yang masih berjalan yang menghalangi.
- D-509 — Panggil ditolak bila pasien itu sedang diperiksa di sesi lain di cabang mana pun, dengan pesan menyebut cabangnya, sebagai pengaman terakhir di samping D-491 dan D-496.
- D-491 — Pemulihan dari Tidak Hadir mengikuti aturan pendaftaran aktif agar pasien tidak memegang dua pendaftaran pada waktu yang sama, termasuk lintas cabang.
- DL-09 — Riwayat pendaftaran dan antrean berbagi tabel event karena peristiwa yang dicatat mencakup persetujuan dan penolakan.
- DL-10 — Pointer dan versi ditempatkan pada sesi karena keduanya berelasi satu-ke-satu dengan sesi.
- DL-16 — Batas dihitung saat evaluasi agar pemutakhiran nilai dokter berlaku tanpa penulisan ulang batas setiap pendaftaran.
- DL-17 — Perubahan toleransi dicatat melalui catatan aktivitas sehingga riwayat mudah ditelusuri.
- DL-30 — Check-in direkam sebagai waktu pada status Menunggu agar transisi layanan tetap sederhana.
- DL-36 — Satu pemeriksaan aktif per sesi dan pemulihan bawaan ke bagian akhir menjaga pemanggilan tetap berurutan.
- DL-43 — Angka antrean dan kuota dapat dilihat publik untuk mendukung pilihan sesi tanpa memberi identitas pasien.

## 8. Hal terbuka

- OQ baru: Waktu pengembalian kuota Tidak Hadir → [09-open-items](../../09-open-items.md#oq).
- OQ-51 — Lebar tabel pada tablet, termasuk kolom pemilihan dan baris Terlambat → [09-open-items](../../09-open-items.md#oq).
- Keterlambatan dokter atau pasien, pemeriksaan panjang, sesi lewat jam dan toleransi fleksibel → [09-open-items](../../09-open-items.md#oq).
- Pengukuran target kesegaran dan uji beban TC-31 → [09-open-items](../../09-open-items.md#oq).
- OQ baru: Akar timeout dialog Tidak Hadir pada test Browser → [09-open-items](../../09-open-items.md#oq).
- OQ-111 — Ketahanan flash sesi database pada permintaan polling paralel → [09-open-items](../../09-open-items.md#oq).
