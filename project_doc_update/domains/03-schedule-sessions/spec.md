# Jadwal praktik dan sesi

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan aturan jadwal praktik, penerbitan sesi, kuota, dan perubahan sesi. |
| Sumber kebenaran | `app/Actions/Schedules/`, `app/Models/AppointmentSession.php`, `app/Enums/SessionState.php`, `config/clinic.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Backend](backend.md), [Data](data.md), [Tampilan](ui.md), [Tes](tests.md) |

## 1. Batas domain

- Jadwal rutin, pengecualian/libur, penerbitan sesi otomatis dan manual, perubahan sesi, daftar pendaftar terdampak, halaman jadwal umum, kuota, lama sesi, dan pengaturan toleransi dokter.
- [Organisasi](../02-access-organization/spec.md) memiliki cabang, dokter, penugasan, dan onboarding. [Pendaftaran](../04-booking/spec.md) memiliki kelayakan mendaftar, syarat menyetujui sesi, status pendaftaran dan pengembalian kuota. [Antrean](../05-queue/spec.md) memiliki evaluasi keterlambatan dan ringkasan sesi publik. [Pemberitahuan](../09-notifications/spec.md) memiliki saluran dan teks pesan. [Pengaturan sistem](../11-admin-settings/ui.md) memiliki tabel pengaturan kuota.

## 2. Peran yang terlibat

- Tamu dan pengguna masuk dapat melihat jadwal umum.
- Dokter berizin mengelola praktiknya sendiri. Asisten berizin bekerja dalam pasangan dokter–cabang yang ditugaskan. Dokter dapat mengatur toleransi miliknya walau belum punya cabang praktik.
- Superadmin tetap memerlukan izin operasi di aplikasi dan dapat mengakses praktik di luar cakupan staf, termasuk pemulihan praktik nonaktif. Lingkup Admin cabang dan model hak akses mengikuti [Organisasi](../02-access-organization/spec.md). Rincian izin pengaturan batas kuota ada di §4.

## 3. Kebutuhan

| ID | Kebutuhan | Diuji di |
|---|---|---|
| SCHED-03 | Kelola jadwal mingguan menurut hari dan jam dengan izin praktik. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-04 | Kelola pengecualian tanggal dan terbitkan sesi khusus secara manual. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-05 | Terbitkan sesi berdasarkan panjang blok sampai 12 bulan ke depan. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-06 | Ubah tanggal, jam, kuota, dan status sesi dengan validasi dan audit. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-07 | Isi awal kuota berasal dari pengaturan yang dapat diubah. Kuota dapat berbeda per sesi atau praktik. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-08 | Hitung sisa kuota dari kapasitas aktual dan status yang memakai kuota. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-09 | Tolak penurunan kuota di bawah pemakaian aktual. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-10 | Cegah bentrok sesi dokter di semua jalur, termasuk lintas cabang. Cakupan lintas jalur yang disetujui belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-11 | Jadwal dapat dinonaktifkan sehingga generator berhenti menerbitkan dari jadwal tersebut dan riwayat tetap tersedia. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-12 | Tampilkan pendaftar terdampak dan beri tahu pasien saat sesi berubah. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-13 | Dokter atau asisten berizin mengatur lama dan kuota sesi. Pembatasan lama berdasarkan blok praktik belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-14 | Simpan satu nilai toleransi per dokter dan audit setiap perubahan nilai. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| OPS-07 | Sediakan pengelolaan kuota bawaan lewat aplikasi. Tabel batas per cabang belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |

SCHED-01 dan SCHED-02 milik [Organisasi](../02-access-organization/spec.md#3-kebutuhan). Kebutuhan pendaftaran dan antrean ditautkan dari §1.

## 4. Aturan bisnis

### Jadwal dan penerbitan

- Jadwal rutin memakai hari ISO dan jam lokal cabang. Jam selesai wajib setelah jam mulai. Pengecualian memblokir generator untuk dokter, cabang, dan tanggal lokal yang sama. Sesi manual dapat terbit pada tanggal pengecualian. [Kalender](../08-assistant-calendar/backend.md) mengatur tampilan sesi dan pengecualian.
- BR-06 mengharuskan izin dan audit saat mengubah jadwal atau sesi. Pembatasan peran untuk dokter yang bekerja tanpa asisten (BR-28) mengikuti [Organisasi](../02-access-organization/spec.md).
- Generator menerbitkan dari jadwal, dokter, cabang, dan pasangan praktik yang aktif. Rentang mencakup hari ini sampai akhir horizon lokal, termasuk tanggal terakhir (BR-20). Generator hanya menambah sesi. Menyetel atau menonaktifkan jadwal dan menyimpan pengecualian tidak mengubah sesi yang telah terbit.
- Lama sesi tidak boleh melebihi jam praktik jadwal itu. Blok 09.00–12.00 mengizinkan maksimal 180 menit. Simpanan yang melampaui durasi blok ditolak dengan pesan. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Lihat [validasi yang berlaku](backend.md#2-formrequest).
- Sesi dokter yang sama tidak boleh bentrok lintas cabang. Aturan berlaku saat membuat sesi manual, mengubah jam, mengelola pengecualian, menyimpan atau mengubah jadwal mingguan, mengisi jadwal melalui onboarding, dan menerbitkan sesi otomatis. Aturan berlaku untuk dokter, asisten, Admin cabang, dan Superadmin. Pemeriksaan dan simpan harus satu transaksi dengan kunci per dokter. Jadwal mingguan diperiksa per tanggal dalam rentang berlakunya terhadap jadwal lain dan sesi manual. Generator melewati dan mencatat sesi yang bentrok. Rumus interval UTC ada di [Data §2](data.md#2-invarian). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Saat ini pembuatan sesi manual, perubahan waktunya, dan pembukaan kembali memeriksa irisan sesi dokter lintas cabang. Generator hanya mengabaikan sesi dokter dengan jam mulai yang sama. Penyimpanan jadwal rutin dan jalur onboarding memeriksa urutan jam dan dapat menerima jadwal beririsan. Penyimpanan pengecualian memeriksa keunikan tanggal dan tidak mengevaluasi bentrok sesi.

### Kuota

- Nilai awal pengaturan global adalah 5 (BR-02). Form tambah sesi manual, jadwal praktik, dan onboarding memakai nilai awal pengaturan. Generator menyalin kuota jadwal. Kuota sesi tersimpan dapat disunting dan pengubahan nilai awal tidak mengubah data sesi atau jadwal yang tersimpan.
- Sisa kuota adalah kapasitas dikurangi jumlah pendaftaran yang [memakai kuota](../04-booking/spec.md). Nilai dapat negatif di respons agregat. Penurunan kapasitas di bawah pemakaian ditolak. Penerimaan pendaftaran dan penguncian untuk mencegah kelebihan kuota dimiliki [Pendaftaran](../04-booking/data.md).
- Batas bisnis bawaan adalah 10 pasien per sesi dan dapat diubah lewat [tabel per cabang](../11-admin-settings/ui.md). Superadmin menetapkan batas bawaan, menerapkannya massal atau ke satu cabang serta melihat batas dan perubahannya. Admin cabang hanya mengubah batas cabangnya sesuai [hak akses](../02-access-organization/spec.md). Validasi memakai batas yang berlaku pada simpanan baru di lima isian kuota. Data tersimpan tidak diubah otomatis. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Perubahan sesi dan pasien terdampak

- Perubahan waktu atau status sesi mencatat pendaftar terdampak. Audit dan pengiriman saat ini dijelaskan di [Backend §3](backend.md#3-action). Perubahan kuota saja tidak membuat daftar dampak baru. Perubahan sesi tidak memindahkan pendaftaran.
- Saat petugas membatalkan sesi, [pendaftaran aktif dibatalkan otomatis dan kuota dikembalikan](../04-booking/spec.md). Pasien diberi tahu sesuai [aturan pemberitahuan](../09-notifications/backend.md). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Daftar staf tetap perlu menampilkan pasien yang pendaftarannya batal karena sesi dibatalkan, beserta HP dan penanda “tanpa akun” bila sesuai. Saat ini daftar hanya memuat pendaftar pemakai kuota dan hanya menampilkan data seperti dijelaskan di [Tampilan §3](ui.md#3-komponen-domain). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Jadwal umum dan toleransi

- Jadwal umum memakai tanggal lokal cabang, menyediakan pilihan praktik aktif dan tidak menampilkan identitas pasien. Ringkasan publik hanya boleh membaca. Saat ini controller ringkasan dapat menandai Terlambat. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Kontrak endpoint dimiliki [Antrean](../05-queue/backend.md).
- Toleransi saat ini disimpan sebagai satu nilai pada dokter dan berlaku untuk semua cabang praktiknya (BR-09). Pengisian melalui [onboarding](../02-access-organization/spec.md) atau pengaturan dokter menerima bilangan 1–65535 menit. Jadwal menampilkan perubahan terakhir bila tersedia. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).

## 5. Status & transisi

- Sesi mendatang dapat diubah ke salah satu nilai `SessionState` sesuai validasi, termasuk bila ada pendaftar. Pembukaan kembali memeriksa bentrok. `closed` dan `cancelled` menghentikan penerimaan pendaftaran. Syarat menyetujui pendaftaran dimiliki [Pendaftaran](../04-booking/spec.md).
- Perilaku kode ketika sesi berjalan, yakni `starts_at <= now < ends_at`, mengizinkan pengubahan kuota serta perubahan status ke Dibuka atau Ditutup dengan validasi yang berlaku. Pengubahan jam serta peralihan ke Dibatalkan ditolak. Sesi selesai ketika `now >= ends_at` dan aplikasi menolak perubahan. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).

## 6. Istilah & enum

| Istilah | Arti |
|---|---|
| Jadwal praktik (rutin) | `PracticeSchedule`. Pola mingguan berisi hari, jam, lama sesi, dan kuota awal sesi yang diterbitkan. |
| Pengecualian jadwal / libur | `ScheduleException`. Tanggal lokal yang diblokir untuk penerbitan otomatis pada satu praktik. |
| Jadwal khusus | Sesi yang diterbitkan manual dengan `practice_schedule_id` kosong. |
| Sesi | `AppointmentSession`. Unit waktu praktik yang memiliki kapasitas dan dapat menerima pendaftaran sesuai statusnya. |
| Kuota / kapasitas | `appointment_sessions.capacity`. Batas jumlah pendaftaran yang memakai kuota dalam satu sesi. |
| Sisa kuota | `remaining_capacity` di Resource dan props. Hasil mengurangi `capacity` dengan jumlah pendaftaran yang memakai kuota dan tidak disimpan di basis data. |
| Toleransi keterlambatan | Lihat [Antrean](../05-queue/spec.md#6-istilah--enum). |

Enum `SessionState` pada `appointment_sessions.state`. Label berasal dari `SessionState::label()`.

| Nilai | Label |
|---|---|
| `open` | Dibuka |
| `closed` | Ditutup |
| `cancelled` | Dibatalkan |

Enum `SystemSettingKey` dan pengelolaan `system_settings` dimiliki [Pengaturan sistem](../11-admin-settings/spec.md#6-istilah--enum).

## 7. Keputusan & alasan

- D-50 — Gunakan `ClinicClock` agar pembandingan waktu sesi konsisten meski zona cabang berbeda.
- D-85 — Simpan satu toleransi per dokter dengan perubahan atomik dan dapat ditelusuri.
- D-89 — Jadwal rutin, pengecualian, dan sesi memiliki tabel dan relasi tersendiri agar pola praktik, cuti, dan sesi terbit dapat dipakai secara independen.
- D-90 — Lingkup pasangan dokter–cabang berlaku pada daftar dan mutasi jadwal.
- D-91 — Tab ber-URL dan formulir tambah/ubah menunjukkan aksi yang sesuai dengan jenis jadwal yang dibuka.
- D-93 — Jam selesai yang tidak sah memakai pesan yang sama untuk jadwal serta onboarding.
- D-94 — Field formulir jadwal yang juga dipakai onboarding dibagikan agar perilaku input konsisten.
- D-95 — Pengubah terakhir berasal dari audit dan nama aktor boleh kosong bila identitas tidak dapat ditampilkan.
- D-96 — Toleransi tersedia dalam satu panel per dokter agar pengubah dapat melihat nilai aktif dan jejaknya.
- D-98 — Penerbitan idempoten mempertahankan sesi terbit, termasuk yang kosong, agar pengulangan tidak mengubah sesi yang dikenal pasien.
- D-99 — Jalankan satu command harian dan laporkan jumlah sesi yang berhasil diterbitkan.
- D-100 — Jadikan dokter baris pertama yang dikunci agar pemeriksaan bentrok sesi manual mencakup penulisan serentak lintas cabang.
- D-102 — Pertahankan filter daftar sesi agar petugas tetap melihat tanggal yang sedang dikelola setelah menyimpan.
- D-103 — Audit menyimpan ID pendaftar terdampak dan pemberitahuan dijalankan setelah commit agar pembatalan transaksi tidak mengirim pesan.
- D-104 — Badge dan daftar di sheet memberi cara mencari pendaftar yang perlu ditindaklanjuti.
- D-105 — Jadwal umum memilih praktik aktif, menghitung kapasitas di SQL dan mengirim daftar field publik.
- D-106 — Pemilih dokter dan tanggal dapat dioperasikan dengan keyboard, dan teks horizon mengikuti konfigurasi.
- D-107 — Jadwal umum membuka login dari aksi utama dan mempertahankan posisi saat filter berganti.
- D-108 — Kuota awal dapat diatur lewat aplikasi sehingga perubahan operasional tidak memerlukan edit basis data.
- D-155 — Ringkasan publik dibatasi pada angka sesi tanpa identitas pasien.
- D-158 — Kartu yang tampil memperbarui ringkasan sesinya sendiri dan menunjukkan kesegaran data.
- D-206 — Data demo hanya dijalankan di lingkungan yang diizinkan.
- D-229 — Seeder menghormati praktik atau cabang nonaktif dan tidak mengaktifkannya kembali.
- D-233 — Seeder dekat waktu sekarang menyediakan sesi untuk uji visual tanpa menunggu jadwal rutin.
- D-234 — Pilih praktik aktif atau cabang pilot, pakai ulang jadwal identik, dan laporkan slot yang dilewati.
- D-235 — Seeder menyediakan contoh hari ini dan enam hari berikutnya.
- D-236 — Satu rencana per tanggal memakai pengecualian dan bentrok yang sama untuk menghindari membuat blok tanpa slot bebas.
- D-244 — Toleransi dokter yang melintasi cabang ditandai tanpa mengungkap nama cabang di luar lingkup.
- D-255 — Daftar memakai paginasi dan pencarian server untuk membatasi query.
- D-265 — Daftar sesi memakai Data Table dan mengurutkan tanggal, dokter, atau cabang dari server.
- D-274 — Isi pendaftaran dan kunjungan uji menggunakan alur aplikasi agar data dapat dipakai untuk demonstrasi.
- D-277 — Data kunjungan uji memakai seeder yang sama dengan sesi terkait.
- D-278 — Teks horizon memakai properti konfigurasi agar angka bantuan sesuai rentang yang berlaku.
- D-286 — Dua tabel jadwal memiliki jumlah baris dan halaman masing-masing.
- D-288 — Waktu tampil menurut zona cabang dan jumlah terisi memakai angka berlebar tetap.
- D-289 — Jadwal rutin dan pengecualian memakai Data Table agar pola daftar konsisten.
- D-299 — Daftar pengecualian memakai tabel dengan identitas baris yang dapat diperiksa.
- D-301 — Pencarian pada tab bawaan tidak memaksa penambahan query tab.
- D-341 — Pendaftaran mendatang pada profil petugas memakai awal hari cabang sesi.
- D-384 — Dua scope tanggal sesi memakai fungsi tengah malam cabang yang sama agar batas harinya konsisten.
- D-393 — Data uji mempunyai variasi praktik, status, dan riwayat yang cukup untuk mendemonstrasikan alur.
- D-394 — Staging boleh memakai data demo untuk uji, dengan production dikecualikan.
- D-414 — Lingkup seeder demo mencakup local, testing, dan staging.
- D-436 — Pembatalan sesi harus memberi kepastian yang sama pada sesi dan status pendaftaran aktif.
- D-444 — Penolakan di luar lingkup memakai 404 agar keberadaan data tidak terungkap.
- D-452 — Ringkasan publik hanya membaca agar akses tamu tidak memutasi pendaftaran.
- D-453 — Pemberitahuan perubahan sesi dan daftar pasien terdampak mendukung tindak lanjut petugas dan pasien.
- D-466 — Batas kuota dapat berbeda antarcabang dan Superadmin memerlukan visibilitas semua perubahan.
- D-469 — Jam generator mengikuti UTC dan tanggal sesi mengikuti cabang agar acuan masing-masing jelas.
- D-471 — Cakupan uji dan data seeder jadwal dimiliki domain ini agar rujukan tetap dekat dengan perubahan jadwal.
- D-473 — Contoh teknis mengikuti bentuk Resource yang dipakai dan batas alat uji ditulis sesuai kode.
- D-480 — Pengiriman perubahan sesi mengikuti aturan penerima, teks, dan penanganan kegagalan milik Pemberitahuan.
- D-488 — Batasi lama sesi menurut panjang blok praktik agar durasi yang disimpan dapat menghasilkan sesi di jadwal tersebut.
- D-489 — Cegah irisan sesi dokter di semua jalur agar satu dokter tidak dijadwalkan bersamaan, termasuk saat cabang dan zona waktunya berbeda.

## 8. Hal terbuka

- OQ-06 — Kebijakan untuk permintaan menurunkan kuota di bawah jumlah yang terisi. [Daftar OQ](../../09-open-items.md#oq)
- OQ-07 — Wewenang menyetujui pemindahan massal pendaftar terdampak. [Daftar OQ](../../09-open-items.md#oq)
- OQ-11 — Rincian batas kapasitas dan durasi yang belum tercakup oleh keputusan yang sudah disetujui. [Daftar OQ](../../09-open-items.md#oq)
- OQ baru: hapus dan terbitkan kembali sesi kosong di masa depan. [Daftar OQ](../../09-open-items.md#oq)
- OQ baru: cara Superadmin mengetahui perubahan batas kuota. [Daftar OQ](../../09-open-items.md#oq)
- OQ baru: apakah kuota awal sistem juga disimpan per cabang. [Daftar OQ](../../09-open-items.md#oq)
- OQ baru: keterlambatan dokter, pasien, efek domino, sesi lewat jam, dan toleransi fleksibel. [Daftar OQ](../../09-open-items.md#oq)
