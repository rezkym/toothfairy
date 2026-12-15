# Jadwal praktik dan sesi

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan aturan jadwal praktik, penerbitan sesi, kuota, dan perubahan sesi. |
| Sumber kebenaran | `app/Actions/Schedules/`, `app/Models/{AppointmentSession,BranchSessionQuota}.php`, `app/Support/BranchSessionQuotas.php`, `app/Enums/SessionState.php`, `config/clinic.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Backend](backend.md), [Data](data.md), [Tampilan](ui.md), [Tes](tests.md) |

## 1. Batas domain

- Jadwal rutin, pengecualian/libur, penerbitan sesi otomatis dan manual, perubahan sesi, daftar pendaftar terdampak, halaman jadwal umum, kuota, lama sesi, pengaturan toleransi pasien terlambat milik dokter, dan jadwal mundur sebagai atribut sesi beserta istilahnya ([§6](#6-istilah--enum)).
- [Organisasi](../02-access-organization/spec.md) memiliki cabang, dokter, penugasan, dan onboarding. [Pendaftaran](../04-booking/spec.md) memiliki kelayakan mendaftar, syarat menyetujui sesi, status pendaftaran dan pengembalian kuota. [Antrean](../05-queue/spec.md) memiliki evaluasi keterlambatan pasien (yang memakai jadwal mundur dan toleransi dari halaman ini), tombol dan tampilan jadwal mundur di halaman antrean, dan ringkasan sesi publik. [Pemberitahuan](../09-notifications/spec.md) memiliki saluran dan teks pesan, termasuk pesan jadwal mundur. [Laporan dan audit](../10-reports-audit/spec.md) memiliki angka laporan keterlambatan dan tampilan catatan aktivitas. [Pengaturan sistem](../11-admin-settings/ui.md) memiliki tabel pengaturan kuota.

## 2. Peran yang terlibat

- Tamu dan pengguna masuk dapat melihat jadwal umum.
- Dokter berizin mengelola praktiknya sendiri. Asisten berizin bekerja dalam pasangan dokter–cabang yang ditugaskan. Saat ini dokter dapat mengatur toleransi miliknya walau belum punya cabang praktik. Aturan yang diputuskan menonaktifkan isian itu selama dokter belum punya jadwal atau sesi ([Toleransi pasien terlambat](#toleransi-pasien-terlambat)). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Jadwal mundur dipasang oleh siapa pun yang boleh menjalankan antrean praktik itu, yaitu pemegang izin antrean yang praktiknya dapat ia operasikan: asisten dalam penugasannya, dokter, dan Superadmin. Admin cabang boleh memasang, mengubah, dan menghapusnya hanya di cabangnya; hak dasarnya ada di [matriks hak akses](../02-access-organization/spec.md#42-matriks-hak-akses).
- Superadmin tetap memerlukan izin operasi di aplikasi dan dapat mengakses praktik di luar cakupan staf, termasuk pemulihan praktik nonaktif. Lingkup Admin cabang dan model hak akses mengikuti [Organisasi](../02-access-organization/spec.md). Rincian izin pengaturan batas kuota ada di §4.

## 3. Kebutuhan

| ID | Kebutuhan | Diuji di |
|---|---|---|
| SCHED-03 | Kelola jadwal mingguan menurut hari dan jam dengan izin praktik. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-04 | Kelola pengecualian tanggal dan terbitkan sesi khusus secara manual. Sesi manual berada di dalam jam buka cabang dan paling jauh 12 bulan ke depan; aturan ini belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-05 | Terbitkan sesi berdasarkan panjang blok sampai 12 bulan ke depan. Hanya sesi yang belum mulai dan berada di dalam jam buka cabang yang diterbitkan; syarat jam buka belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-06 | Ubah tanggal, jam, kuota, dan status sesi dengan validasi dan audit. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-07 | Isi awal kuota berasal dari pengaturan yang dapat diubah. Kuota dapat berbeda per sesi atau praktik. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-08 | Hitung sisa kuota dari kapasitas aktual dan status yang memakai kuota. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-09 | Tolak penurunan kuota di bawah pemakaian aktual. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-10 | Cegah bentrok sesi dokter di semua jalur, termasuk lintas cabang. Bila asisten bertugas di dua cabang pada waktu beririsan, petugas yang menyimpan hanya diberi peringatan dan simpanan tidak ditolak ([§4](#asisten-dan-sesi-di-dua-cabang)). Penolakan bentrok dokter berlaku dan diuji di semua jalur; peringatan asisten dua cabang belum ada di aplikasi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-11 | Jadwal dapat dinonaktifkan sehingga generator berhenti menerbitkan dari jadwal tersebut, sesi mendatang yang kosong dibatalkan, dan riwayat tetap tersedia ([§4](#perubahan-pola-jadwal-mingguan)). Pembatalan sesi kosong belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-12 | Tampilkan pendaftar terdampak dan beri tahu pasien saat sesi berubah. Saat pola jadwal mingguan berubah, jadwal dinonaktifkan, pengecualian ditambah atau diubah tanggalnya (hanya sesi hasil jadwal yang dibatalkan, bukan sesi manual), atau jam buka cabang dipersempit, sesi mendatang yang kosong dibatalkan dan setiap pembatalan otomatis dicatat di catatan aktivitas, sedangkan sesi berpasien tidak disentuh melainkan masuk daftar “perlu ditangani”, yaitu kartu pengingat di dashboard petugas ([§4](#perubahan-pola-jadwal-mingguan), [kartu](../04-booking/spec.md#413-dashboard-petugas)). Bagian ini belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-13 | Dokter atau asisten berizin mengatur lama dan kuota sesi. Pembatasan lama berdasarkan blok praktik belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-14 | Simpan satu nilai toleransi pasien terlambat per dokter dan audit setiap perubahan nilai. Nilainya dibatasi menurut jam praktik dokter, dan wajib terisi sebelum dokter mempunyai sesi ([§4](#toleransi-pasien-terlambat)). Batas dan kewajiban isi belum ada test. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| OPS-07 | Sediakan pengelolaan kuota awal dan batas maksimal per cabang lewat aplikasi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |

SCHED-01 dan SCHED-02 milik [Organisasi](../02-access-organization/spec.md#3-kebutuhan). Kebutuhan pendaftaran dan antrean ditautkan dari §1.

## 4. Aturan bisnis

### Jadwal dan penerbitan

- Jadwal rutin memakai hari ISO dan jam lokal cabang. Jam selesai wajib setelah jam mulai. Pengecualian memblokir generator untuk dokter, cabang, dan tanggal lokal yang sama. Saat ini sesi manual dapat terbit pada tanggal pengecualian jadwal dokter. Pengecualian jadwal dokter berbeda dari pengecualian jam buka cabang ([Jam buka cabang dan horizon sesi](#jam-buka-cabang-dan-horizon-sesi)). [Kalender](../08-assistant-calendar/backend.md) mengatur tampilan sesi dan pengecualian.
- BR-06 mengharuskan izin dan audit saat mengubah jadwal atau sesi. Pembatasan peran untuk dokter yang bekerja tanpa asisten (BR-28) mengikuti [Organisasi](../02-access-organization/spec.md).
- Generator menerbitkan dari jadwal, dokter, cabang, dan pasangan praktik yang aktif. Rentang mencakup hari ini sampai akhir horizon lokal, termasuk tanggal terakhir (BR-20). Generator hanya menambah sesi; ia tidak membatalkan atau mengubah sesi yang telah terbit. Menonaktifkan jadwal, mengubah pola jadwal mingguan, dan menambah pengecualian mengikuti [aturan tersendiri](#perubahan-pola-jadwal-mingguan). Generator hanya menerbitkan sesi yang belum mulai, memakai slot yang belum pernah terbit, dan berada di dalam jam buka cabang ([Slot terbit dan penerbitan ulang](#slot-terbit-dan-penerbitan-ulang)).
- Lama sesi tidak boleh melebihi jam praktik jadwal itu. Blok 09.00–12.00 mengizinkan maksimal 180 menit. Simpanan yang melampaui durasi blok ditolak dengan pesan. Batas untuk sesi manual di luar blok jadwal mingguan dokter ada di [Jam buka cabang](#jam-buka-cabang-dan-horizon-sesi). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Lihat [validasi yang berlaku](backend.md#2-formrequest).
- Sesi dokter yang sama tidak boleh bentrok lintas cabang. Aturan berlaku saat membuat sesi manual, mengubah jam, membuka kembali sesi, memindah tanggal pengecualian, menyimpan atau mengubah jadwal mingguan, mengisi jadwal melalui onboarding, dan menerbitkan sesi otomatis. Aturan berlaku untuk dokter, asisten, Admin cabang, dan Superadmin. Pemeriksaan dan simpan satu transaksi dengan kunci per dokter. Contoh: drg. Sari punya sesi 08.00–12.00 WIB di Padang; jadwal mingguan 11.00–13.00 di Bukittinggi pada hari yang sama ditolak, jadwal 12.00–14.00 diterima karena tepat bersambung. Rumus interval UTC ada di [Data §2](data.md#2-invarian). Daftar jalur tulis beserta path kode ada di [Backend §3](backend.md#jalur-penulisan-jadwal-dan-sesi).
- Pembanding bentrok seorang dokter, di semua cabang, ada dua:
  - sesi tersimpan yang tidak Dibatalkan;
  - slot jadwal mingguan lain yang masih akan terbit dari hari ini sampai batas pemesanan: jadwal, dokter, cabang, dan pasangan praktiknya aktif, jamnya belum mulai, tanggalnya bukan pengecualian, slotnya belum pernah terbit, dan slotnya tidak akan dilewati generator karena beririsan dengan sesi tersimpan. Arti “sudah pernah terbit” ada di [Slot terbit](#slot-terbit-dan-penerbitan-ulang). Yang dihitung adalah slotnya, bukan seluruh blok jadwal, jadi sisa blok yang tidak menjadi sesi tetap bebas.
- Jadwal mingguan diperiksa saat dibuat aktif, saat hari, jam mulai, jam selesai, atau lama sesinya berubah, dan saat diaktifkan kembali. Mengubah kuota saja atau menonaktifkan jadwal tidak pernah ditolak karena bentrok. Sesi yang terbit dari jadwal itu sendiri tidak dihitung bentrok. Jadwal pada dokter, cabang, atau pasangan praktik yang nonaktif tidak diperiksa karena tidak akan terbit; bila praktiknya diaktifkan lagi, generator yang melewati slot bentroknya. Pesan menyebut tanggal bentrok paling awal.
- Pada onboarding semua baris jadwal disimpan dulu lalu diperiksa dalam transaksi yang sama, sehingga dua baris yang bertukar jam diterima. Bila dua baris saling bentrok, keduanya ditandai, masing-masing dengan tanggalnya; baris lama yang tidak berubah tidak ditandai.
- Menambah pengecualian tidak pernah ditolak karena bentrok. Memindah tanggal pengecualian ditolak bila slot jadwal dokter dan cabang itu pada tanggal lama, yang terbuka lagi, beririsan dengan sesi tersimpan lain atau slot jadwal lain dokter itu. Mengubah alasan saja tidak diperiksa.
- Generator melewati slot yang beririsan dengan sesi tersimpan yang tidak Dibatalkan, tetap menerbitkan slot lain, dan mencatat yang dilewati di log aplikasi. Antara dua jadwal yang bentrok, jadwal dengan ID terkecil yang terbit.
- Pesan bentrok tidak menyebut nama cabang, jam, atau rincian sesi lain. Teksnya ada di [Backend §7](backend.md#7-kode-galat--pesan).

### Slot terbit dan penerbitan ulang

- Generator hanya menerbitkan sesi yang jam mulainya setelah saat ini. Sesi yang sudah lewat, sedang berjalan, atau mulai tepat saat ini tidak diterbitkan. Contoh: generator berjalan pukul 09.00 pada jadwal 08.00–10.00 dengan sesi 30 menit; yang terbit hari itu hanya sesi 09.30.
- Generator mengingat slot yang sudah pernah terbit untuk satu jadwal pada satu tanggal, dan tidak menerbitkannya ulang walau sesi dari slot itu kemudian digeser jamnya, dipindah tanggalnya, atau dibatalkan. Asisten dan pengelola sesi berizin lainnya tetap boleh menggeser sesi hasil jadwal, berapa kali pun. Contoh: sesi Senin 21 Desember 08.00–12.00 digeser ke 13.00–17.00; penerbitan berikutnya tidak menambah sesi 08.00–12.00 pada tanggal itu.
- Slot dikenali dari jadwal, jam mulai, dan jam selesai saat terbit. Slot dengan jam selesai lain adalah slot lain: bila lama sesi berubah dari 60 ke 90 menit, slot 08.00–09.30 belum pernah terbit walau 08.00–09.00 sudah. Slot yang diingat dilewati tanpa dicatat sebagai bentrok. Penyimpanannya ada di [Data §1](data.md#appointment_sessions).
- Sesi Dibatalkan tidak menempati jam dokter. Sesi manual boleh dibuat pada jam mulai yang sama walau jadwal asalnya masih aktif, dan membuka kembali sesi Dibatalkan ditolak selama jamnya dipakai sesi lain. Sesi manual Dibatalkan juga tidak menahan slot jadwal yang belum pernah terbit.

### Perubahan pola jadwal mingguan

- Pola jadwal mingguan adalah hari, jam mulai, jam selesai, dan lama sesi. Sesi berpasien adalah sesi yang punya sedikitnya satu pendaftaran yang [memakai kuota](../04-booking/spec.md#42-kuota); sesi tanpa pendaftaran seperti itu disebut sesi kosong. Definisi pemakai kuota dimiliki Pendaftaran; sejak D-639 pemakai kuota tidak menghitung Tidak Hadir, jadi sesi yang hanya berisi pasien Tidak Hadir termasuk sesi kosong. Sesi berpasien dan sesi kosong ikut berubah bersama definisi itu.
- Tiga perubahan membatalkan sesi kosong yang mendatang. Sesi diberi status Dibatalkan dan tidak dihapus.
  - Salah satu dari empat unsur pola diubah: sesi kosong dari pola lama dibatalkan.
  - Jadwal dinonaktifkan: sesi kosong yang berasal dari jadwal itu dibatalkan.
  - Pengecualian jadwal dokter ditambah pada tanggal lokal yang punya sesi kosong, atau tanggal pengecualian yang sudah ada diubah ke tanggal yang punya sesi kosong: sesi kosong pada tanggal itu, untuk dokter dan cabang pengecualian tersebut, dibatalkan. Hanya sesi hasil jadwal yang dibatalkan, yaitu sesi yang `practice_schedule_id`-nya terisi. Sesi manual tidak dibatalkan oleh pengecualian.
- Sesi dibuat langsung saat simpan, tidak menunggu generator harian. Ini berlaku untuk pola yang berubah, jadwal baru yang disimpan, dan jadwal yang diaktifkan kembali. Sesi baru tunduk pada syarat penerbitan yang sama dengan generator: belum mulai, di dalam jam buka cabang, slot belum pernah terbit, dan tidak bentrok ([Jadwal dan penerbitan](#jadwal-dan-penerbitan), [Slot terbit](#slot-terbit-dan-penerbitan-ulang)).
- Setiap sesi kosong yang dibatalkan otomatis, baik karena pola berubah, jadwal dinonaktifkan, pengecualian, maupun [jam buka cabang](#jam-buka-cabang-dan-horizon-sesi) yang menyempit, dicatat di catatan aktivitas sesuai BR-06. Catatan memuat pelaku, yaitu pengguna yang mengubah jadwal, jam buka, atau pengecualian; sesi yang dibatalkan; dan alasannya. Kelompok dan masa simpan catatan ada di [Keamanan: Audit](../../04-security-privacy.md#kelompok-dan-masa-simpan), dan tampilannya dimiliki [Laporan dan audit](../10-reports-audit/spec.md).
- Sesi berpasien tidak disentuh dan muncul di daftar “perlu ditangani”. Daftar itu adalah kartu pengingat di dashboard petugas, dirancang di [Pendaftaran](../04-booking/spec.md#413-dashboard-petugas); halaman ini hanya menautkannya. Kapan sesi keluar dari kartu dan di mana kartu tampil, termasuk di kalender asisten, juga dimiliki [Pendaftaran](../04-booking/spec.md#413-dashboard-petugas). Kartu yang sama juga memuat pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat ([Antrean](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat)).
- Sesi baru dari pola baru yang beririsan dengan sesi yang tidak disentuh itu tidak dibuat. Rumus irisan ada di [Data §2](data.md#2-invarian).
- Slot yang sudah dibatalkan tidak terbit lagi walau pola dikembalikan ([Slot terbit](#slot-terbit-dan-penerbitan-ulang)). Admin boleh membuat sesi manual pada jam itu; hak membuat sesi manual mengikuti [Policy](backend.md#4-policy--otorisasi).
- Aturan ini memenuhi SCHED-12 untuk perubahan pola. Perubahan jam buka cabang membatalkan sesi dengan cara yang sama ([Jam buka cabang](#jam-buka-cabang-dan-horizon-sesi)). Perubahan kuota awal jadwal tidak mengubah sesi yang telah terbit ([Kuota](#kuota)).
- Saat ini `SavePracticeSchedule.php:26–59` dan `SaveScheduleException.php:20–51` memeriksa bentrok, lalu menyimpan data dan audit tanpa menyentuh sesi yang sudah terbit, dan sesi baru hanya muncul dari generator harian (`routes/console.php:14`, `PracticeScheduleSlots` melewati tanggal pengecualian untuk slot baru dan `PracticeSchedule::scopeIssuable` hanya memilih jadwal aktif). Jadwal Senin yang dipindah ke Selasa meninggalkan sesi Senin lama tetap Dibuka dan generator menambah sesi Selasa. Jadwal yang dinonaktifkan atau tanggal yang diberi pengecualian meninggalkan sesi yang sudah terbit tetap Dibuka dan dapat dipesan. Lama sesi yang berubah belum terlihat pada tanggal yang sesinya sudah terbit: sesi lama tetap ada dan generator melewati slot baru yang beririsan dengannya. Contoh: jadwal Senin 08.00–11.00 diubah dari 60 ke 90 menit; Senin yang sudah terbit tetap berisi tiga sesi 60 menit, dan sesi 90 menit baru muncul pada Senin yang belum terbit. Kartu pengingat dashboard saat ini hanya menghitung pendaftaran menunggu persetujuan (`StaffDashboardData.php:64–67`) dan tidak ada daftar “perlu ditangani”. Jadwal baru dan jadwal yang diaktifkan kembali juga tidak langsung menerbitkan sesi, dan pembatalan otomatis tidak ada sehingga tidak ada catatan aktivitas untuk pembatalan itu; audit hanya mencatat penyimpanan jadwal atau pengecualiannya (`SavePracticeSchedule.php:52–55`, `SaveScheduleException.php:40–43`). `SaveScheduleException` tidak menyentuh sesi sama sekali, jadi tidak membedakan sesi hasil jadwal dari sesi manual. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Jam buka cabang dan horizon sesi

- Tiap cabang punya jam buka untuk setiap hari dalam seminggu dan pengecualian per tanggal, yaitu tutup atau libur dan buka lebih lama. Tabel, layar pengaturan, dan hak mengisinya dimiliki [Organisasi: data](../02-access-organization/data.md), [Organisasi: tampilan](../02-access-organization/ui.md), dan [Organisasi: aturan](../02-access-organization/spec.md). Pengecualian jam buka cabang berbeda dari pengecualian jadwal dokter di [Jadwal dan penerbitan](#jadwal-dan-penerbitan).
- Semua sesi wajib berada di dalam jam buka cabang pada tanggal lokal sesi itu: jadwal mingguan, sesi hasil generator, sesi manual, dan sesi yang digeser. Simpanan jadwal mingguan, sesi manual, dan geser sesi yang berada di luar jam buka ditolak dengan pesan. Generator tidak menerbitkan sesi di luar jam buka dan mencatatnya. Rumus perbandingannya ada di [Data §2](data.md#2-invarian).
- Hari yang tidak punya baris jam buka berarti cabang tutup pada hari itu. Cabang yang tidak punya baris jam buka sama sekali berstatus “belum diatur”: sesi baru ditolak, dan generator tidak menerbitkan, sampai jam buka diisi. Seeder mengisi jam buka cabang agar data uji dapat memakai aturan ini. Tabel dan hak mengisi jam buka dimiliki [Organisasi: aturan](../02-access-organization/spec-aturan-operasional.md#414-jam-buka-cabang) dan [Organisasi: data](../02-access-organization/data.md).
- Bila jam buka diperpendek atau suatu tanggal ditandai tutup, sesi kosong mendatang yang berada di luar jam buka baru otomatis Dibatalkan dan tidak dihapus. Sesi berpasien tidak disentuh dan masuk daftar “perlu ditangani”, yaitu kartu pengingat yang sama dengan [perubahan pola](#perubahan-pola-jadwal-mingguan). Setiap pembatalan otomatis itu dicatat di catatan aktivitas seperti pada perubahan pola.
- Pengecualian jam buka per tanggal boleh diubah atau dihapus selama tanggalnya belum lewat. Perubahan itu mengikuti aturan pembatalan sesi di atas, dan sesi yang sudah Dibatalkan tidak dibuka kembali ([Slot terbit](#slot-terbit-dan-penerbitan-ulang)).
- Tanggal sesi manual paling jauh 12 bulan ke depan, sama dengan horizon pemesanan ([BR-20](#jadwal-dan-penerbitan)). Sesi manual di dalam blok jadwal mingguan dokter dibatasi lamanya oleh blok itu. Sesi manual boleh berada di luar blok jadwal mingguan dokter selama di dalam jam buka cabang pada hari itu, dan batas lamanya adalah jam buka cabang hari itu tanpa batas tambahan.
- Saat ini kode sesi tidak mengenal jam buka cabang: tabel dan pengaturan jam buka sudah ada ([Organisasi: data](../02-access-organization/data.md#110-jam-buka-cabang)) beserta kelas pembaca `BranchOpeningHours`, tetapi tidak ada kode sesi yang memakainya dan mengubah jam buka belum memengaruhi sesi apa pun. `StoreManualSessionRequest.php:26–28` hanya memeriksa format tanggal dan jam, dan `SaveSession.php:123,144` hanya memeriksa jam selesai setelah jam mulai serta jam mulai di masa depan. Tanggal sesi manual tidak punya batas atas, sedangkan pemesanan dibatasi horizon di `EnsureAppointmentSessionAvailable.php:25`. Sesi tidak menolak status “belum diatur”, tidak ada pembatalan sesi saat jam buka berubah, dan seeder tidak mengisi jam buka. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Zona waktu cabang dan jam sesi

- Jam sesi disimpan dalam UTC dan dihitung serta ditampilkan menurut zona cabang. Pilihan zona cabang hanya Asia/Jakarta, Asia/Makassar, dan Asia/Jayapura, dan zona hanya boleh diubah bila cabang belum punya sesi mendatang. Aturan data cabang ini dimiliki [Organisasi](../02-access-organization/spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik).
- Dampaknya di domain ini: selama ada sesi mendatang, jam lokal sesi yang sudah terbit tidak bergeser dan generator tidak menerbitkan sesi di jam lama.

### Asisten dan sesi di dua cabang

- Sesi atau jadwal dokter tidak pernah ditolak karena asisten yang ditugaskan ke dokter itu juga bertugas untuk dokter lain di cabang lain pada jam yang beririsan. Dokter tetap dapat praktik tanpa asisten. Yang menyimpan hanya melihat peringatan, mis. “Asisten X juga bertugas untuk dokter Y di cabang Z pada jam ini”, dan simpanan tetap berhasil. Peringatan hanya untuk cabang yang berbeda; di cabang yang sama tidak ada peringatan. Saat asisten sendiri menerima undangan yang menimbulkan bentrok seperti itu, peringatan tampil kepada asisten itu, karena ia pihak yang menyimpan. Rumus irisan sama dengan bentrok sesi dokter ([Data §2](data.md#2-invarian)). Penugasan asisten dimiliki [Organisasi](../02-access-organization/spec-aturan-operasional.md#410-penugasan-asisten-dan-onboarding).
- Asisten melihat kedua sesi dan memilih sendiri mana yang ia kerjakan. Tidak ada data yang diubah otomatis. Penerbitan otomatis tidak melewati sesi karena bentrok asisten.
- Peringatan muncul di setiap jalur yang bisa menimbulkan kondisi itu: simpan, ubah, atau aktifkan kembali jadwal mingguan; pembuatan sesi manual; geser sesi dan pembukaan kembali; penugasan baru atau penerimaan undangan (peringatan tampil kepada asisten yang menerima); dan onboarding asisten. Penerbitan otomatis termasuk daftar jalur tetapi tidak menolak maupun melewati sesi. Daftar jalur beserta path kode ada di [Backend §3](backend.md#jalur-penulisan-jadwal-dan-sesi).
- Catatan teknis, ditetapkan saat tiket: dasar pemeriksaan peringatan, yaitu status penugasan yang dihitung (Perlu Konfigurasi atau hanya Aktif), apakah pola jadwal yang belum terbit ikut dibandingkan, dan apakah sesi Dibatalkan atau Ditutup dihitung; juga bentuk peringatan di tiap jalur.
- Saat ini tidak ada pemeriksaan maupun peringatan di jalur mana pun. Penugasan hanya unik per dokter, asisten, dan cabang (`AcceptAssistantInvite.php:23–27`), dan tidak ada konsep asisten yang bertugas pada sesi tertentu. Asisten yang ditugaskan ke drg. A di Padang dan drg. B di Bukittinggi dapat menjalankan dua antrean pada jam yang sama. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Kuota

- Kuota awal ([istilah](#6-istilah--enum)) ditetapkan per cabang, bukan satu angka untuk semua cabang; bawaan 5 untuk tiap cabang (BR-02, `config('clinic.session_quota')`) dan dapat diubah lewat aplikasi. Cabang tanpa baris kuota memakai bawaan itu, dan baris dibuat saat pertama kali diubah atau oleh seeder [D-624]. Form tambah sesi manual, jadwal praktik, dan onboarding memakai kuota awal cabang sesi atau jadwal itu: Kuota terisi otomatis dan berganti mengikuti cabang yang dipilih [D-626]. Kuota awal tidak boleh melebihi batas maksimal kuota cabang itu. Generator menyalin kuota jadwal. Kuota sesi tersimpan dapat disunting dan pengubahan kuota awal atau batas maksimal tidak mengubah data sesi atau jadwal yang tersimpan.
- Sisa kuota adalah kapasitas dikurangi jumlah pendaftaran yang [memakai kuota](../04-booking/spec.md). Nilai dapat negatif di respons agregat. Penurunan kapasitas di bawah pemakaian ditolak. Penerimaan pendaftaran dan penguncian untuk mencegah kelebihan kuota dimiliki [Pendaftaran](../04-booking/data.md).
- Batas maksimal kuota bawaan adalah 10 pasien per sesi per cabang dan dapat diubah lewat [tabel kuota per cabang](../11-admin-settings/ui.md), yang memuat kuota awal dan batas maksimal tiap cabang. Superadmin mengubah nilai semua cabang, menerapkannya massal ke semua cabang, dan melihat nilai beserta siapa dan kapan terakhir mengubahnya. Admin cabang mengubah kuota awal dan batas maksimal cabangnya sendiri dan tidak melihat cabang lain ([hak akses](../02-access-organization/spec.md), [D-623]). Kuota awal tidak boleh melebihi batas maksimal yang disimpan bersamanya: "Kuota awal tidak boleh melebihi batas maksimal." Batas maksimal paling besar 65535, batas kolom `unsignedSmallInteger` ([data.md](data.md)).
- Validasi pada simpanan baru di empat isian kuota form petugas (sesi manual, ubah sesi, jadwal praktik, dan onboarding) memakai batas maksimal cabang pilihan; lebih dari itu ditolak dengan "Kuota maksimal :max pasien per sesi di cabang ini." [D-626]. Nilai yang sama dengan nilai tersimpan selalu diterima, sehingga sesi atau jadwal lama dengan kuota di atas batas baru tetap dapat disunting bagian lainnya tanpa mengubah kuotanya. Data tersimpan tidak diubah otomatis.

### Perubahan sesi dan pasien terdampak

- Perubahan waktu atau status sesi mencatat pendaftar terdampak. Audit dan pengiriman saat ini dijelaskan di [Backend §3](backend.md#3-action). Perubahan kuota saja tidak membuat daftar dampak baru. Perubahan sesi tidak memindahkan pendaftaran.
- Mengubah jam atau tanggal sesi ditolak bila perubahan itu membuat pasien yang terdaftar di sesi tersebut beririsan dengan pendaftaran aktif lain milik pasien yang sama. Ini sisi sesi dari aturan satu pasien satu waktu milik [Pendaftaran](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan), yang juga menentukan status pendaftaran yang dihitung aktif. Rumus irisan ada di [Data §2](data.md#2-invarian). Pemeriksaannya `EnsureNoOverlappingAppointment::handleSessionShift`, dipanggil `SaveSession` hanya untuk sesi yang sudah ada, bukan Dibatalkan, yang jam atau tanggalnya berubah; membuka kembali sesi Dibatalkan tanpa mengubah jam tidak diperiksa. Pendaftaran di sesi itu sendiri tidak dihitung; pasien pertama menurut id yang bentrok yang disebut. Galat memakai kunci `start_time` dan pesan `sessions.patient_overlap`: "Jam sesi tidak bisa diubah karena {nama} sudah punya pendaftaran lain di jam itu: {nomor referensi}, {hari, tanggal} {jam mulai}–{jam selesai} {zona} di {nama cabang}." (hari, tanggal, jam, dan zona dalam zona cabang sesi yang bentrok; nama cabang apa adanya; keputusan D-633 di [Pendaftaran](../04-booking/spec.md#7-keputusan--alasan)). Tidak ada perubahan sesi, audit, atau notifikasi bila ditolak.
- Saat petugas membatalkan sesi, [pendaftaran aktif dibatalkan otomatis dan kuota dikembalikan](../04-booking/spec.md). Pasien diberi tahu sesuai [aturan pemberitahuan](../09-notifications/backend.md). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Sesi tidak boleh dibatalkan selama masih punya pendaftaran berstatus Sedang Diperiksa (`in_service`). Petugas menandai pasien itu Selesai dulu, baru sesi dapat dibatalkan; status pasien tidak pernah diubah otomatis. Saat ini `SaveSession.php:147–149` hanya menolak pembatalan sesi yang sedang berjalan (`starts_at <= now < ends_at`, pesan `sessions.not_future`) dan tidak memeriksa status pendaftaran, sehingga sesi yang belum berjalan tetapi sudah punya pasien Sedang Diperiksa dapat dibatalkan. Sesi yang sudah selesai ditolak semua perubahannya (`SaveSession.php:98–103`). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Aksi antrean pada sesi Dibatalkan ditolak menurut [Antrean](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan).
- Daftar staf tetap perlu menampilkan pasien yang pendaftarannya batal karena sesi dibatalkan, beserta HP dan penanda “tanpa akun” bila sesuai. Saat ini daftar hanya memuat pendaftar pemakai kuota dan hanya menampilkan data seperti dijelaskan di [Tampilan §3](ui.md#3-komponen-domain). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Jadwal umum

- Jadwal umum memakai tanggal lokal cabang, menyediakan pilihan praktik aktif dan tidak menampilkan identitas pasien. Ringkasan publik hanya boleh membaca. Saat ini controller ringkasan dapat menandai Terlambat. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Kontrak endpoint dimiliki [Antrean](../05-queue/backend.md).
### Toleransi pasien terlambat

- Toleransi pasien terlambat ([istilah](#6-istilah--enum)) adalah satu nilai pada dokter yang berlaku untuk semua cabang praktiknya (BR-09). Nilainya dipakai [Antrean](../05-queue/spec.md#evaluasi-terlambat-dalam-aplikasi) untuk menandai pasien Terlambat. Jadwal menampilkan perubahan terakhir bila tersedia.
- Isian toleransi dinonaktifkan selama dokter belum punya jadwal atau sesi, dengan teks “Buat jadwal praktik dulu”.
- Saat formulir jadwal mingguan pertama atau formulir sesi manual pertama dokter disimpan dan toleransi dokter masih kosong, formulir yang sama mewajibkan toleransi. Batas nilainya dihitung dari jadwal atau sesi yang sedang disimpan. [Onboarding](../02-access-organization/spec.md) tetap meminta toleransi dan jadwal bersamaan.
- Sesudah itu toleransi dapat diubah kapan saja, termasuk saat praktik berjalan. Nilainya paling besar sepanjang jam praktik atau sesi terpanjang dokter itu: jam praktik 09.00–12.00 membatasi nilai sampai 180 menit, dan 181 ditolak dengan pesan yang menyebut batasnya. Batas dihitung dari jadwal mingguan yang aktif dan sesi yang tidak Dibatalkan di semua cabang dokter itu. Batas berlaku di halaman pengaturan, di formulir pertama, dan di onboarding. Bila jadwal kemudian dipendekkan, nilai toleransi yang sudah tersimpan tidak diubah otomatis; validasi batas berlaku saat toleransi disimpan berikutnya, dan petugas diminta menyesuaikan nilainya saat itu.
- Saat ini toleransi dapat diisi dokter yang belum punya jadwal atau sesi: `late-tolerance-panel.tsx:100–126` menampilkan isian tanpa keadaan nonaktif untuk dokter mana pun, dan tidak ada formulir jadwal atau sesi manual yang meminta toleransi. Request menerima bilangan bulat 1–65535 menit tanpa batas menurut jam praktik (`UpdateDoctorLateToleranceRequest.php:21`, `CompleteAssignmentOnboardingRequest.php:60`); onboarding juga mewajibkan konfirmasi (`CompleteAssignmentOnboardingRequest.php:61`). Nilai boleh kosong dan pengisiannya tidak diwajibkan sebelum sesi ada. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Jadwal mundur

- Jadwal mundur ([istilah](#6-istilah--enum)) adalah atribut satu sesi: keterangan bahwa pelayanan sesi itu diperkirakan mundur sekitar N menit dari jadwal. Pemasangnya manusia; sistem tidak menghitungnya.
- Pemasang adalah siapa pun yang boleh menjalankan antrean praktik itu ([Peran](#2-peran-yang-terlibat)); Admin cabang boleh memasang, mengubah, dan menghapusnya hanya di cabangnya. Jadwal mundur hanya dapat dipasang pada [hari sesi](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan) dan tidak untuk sesi Dibatalkan. Jadwal mundur hanya dapat dipasang bila sesi punya sedikitnya satu pendaftaran Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa; pada sesi tanpa pasien tombolnya tidak aktif dengan keterangan “Belum ada pasien di sesi ini.”
- Isiannya menit, bilangan bulat sedikitnya 1, dan alasan yang dipilih dari tiga pilihan: “Dokter terlambat datang”, “Pasien sebelumnya lama”, atau “Lainnya”. Pilihan “Lainnya” mewajibkan catatan singkat.
- Menit paling besar sepanjang jam praktik dokter pada hari itu. Jam praktik 09.00–12.00 membatasi sampai 180 menit; angka lebih besar ditolak dengan pesan. Jam praktik hari itu untuk sesi hasil jadwal dan untuk sesi manual dirumuskan di [Jam praktik hari itu](#jam-praktik-hari-itu).
- Saat menyimpan, pemasang ditawari centang “Terapkan juga ke sesi berikutnya {dokter} hari ini”, yaitu sesi dokter yang sama pada tanggal lokal cabang yang sama yang belum selesai.
- Jadwal mundur dapat diubah, yaitu menit atau alasannya, atau dihapus kapan saja oleh pengguna yang boleh memasangnya. Jadwal mundur hilang sendiri saat semua pasien sesi itu selesai dilayani, yaitu sesi tidak lagi punya pendaftaran Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa; lewatnya `ends_at` saja tidak menghilangkannya. Jadwal mundur juga hilang sendiri saat [hari sesi](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan) sesi itu berakhir; pada sesi lintas tengah malam, hari sesi diperpanjang sampai `ends_at`. Riwayat pemasangan, perubahan, dan penghapusan disimpan sebagai data domain sesi, bukan catatan aktivitas, dan tidak ikut pembersihan otomatis maupun dihapus permanen ([Data §1](data.md#jadwal-mundur-dan-jam-mulai-praktik-sebenarnya-rancangan)).
- Jadwal mundur tidak memindahkan, membatalkan, atau mengubah urutan pendaftaran apa pun, dan tidak mengubah jam, kuota, atau status sesi.
- Pemakainya dimiliki domain lain dan hanya ditautkan di sini. Batas Terlambat pasien yang memakai menit jadwal mundur, tombol, dialog, dan tampilan di halaman antrean dimiliki [Antrean](../05-queue/spec.md). Pemberitahuan WhatsApp “jadwal mundur” dimiliki [Pemberitahuan](../09-notifications/spec.md). Empat angka keterlambatan di laporan dan ekspor dimiliki [Laporan dan audit](../10-reports-audit/spec.md).
- Saat ini aplikasi tidak mengenal jadwal mundur, dokter terlambat, maupun jam mulai praktik sebenarnya. Tabel sesi tidak memiliki kolom untuknya (`2026_11_09_070002_create_appointment_sessions_table.php`) dan tidak ada kode yang mencatatnya. Batas Terlambat saat ini hanya memakai jam mulai sesi dan toleransi (`ClinicClock.php:32–38`). Jam pemanggilan hanya tersimpan di kunjungan sebagai `visits.started_at` (`2026_11_11_090000_create_visits_table.php:17`, `StartAppointmentService.php:35–40`). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### Jam praktik hari itu

- Untuk batas menit jadwal mundur pada sesi hasil jadwal mingguan (`practice_schedule_id` terisi), jam praktik hari itu adalah blok jadwal tempat sesi itu berada, yaitu rentang jam mulai sampai jam selesai jadwal itu. Dokter yang punya blok 09.00–12.00 dan 16.00–19.00 mendapat batas 180 menit untuk sesi pagi dan 180 menit untuk sesi sore, bukan jumlah kedua blok.
- Untuk batas menit jadwal mundur pada sesi manual, jam praktik hari itu adalah rentang dari mulai sesi pertama sampai selesai sesi terakhir dokter itu pada tanggal tersebut, dan tidak melewati [jam buka cabang](#jam-buka-cabang-dan-horizon-sesi).
- Saat ini jam buka cabang tersimpan dan terbaca lewat `BranchOpeningHours`, tetapi batas menit jadwal mundur belum ada dan kode sesi belum memakai jam buka, sehingga kedua rumus ini belum dipakai. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

## 5. Status & transisi

- Sesi mendatang dapat diubah ke salah satu nilai `SessionState` sesuai validasi, termasuk bila ada pendaftar. Pembukaan kembali memeriksa bentrok. `closed` dan `cancelled` menghentikan penerimaan pendaftaran. Sesi kosong yang mendatang juga menjadi `cancelled` secara otomatis saat pola jadwal berubah, jadwal dinonaktifkan, pengecualian ditambah, atau jam buka cabang menyempit ([§4](#perubahan-pola-jadwal-mingguan)); sesi berpasien tidak diubah otomatis dan sesi yang sudah `cancelled` tidak dibuka kembali otomatis. Syarat menyetujui pendaftaran dimiliki [Pendaftaran](../04-booking/spec.md).
- Perilaku kode ketika sesi berjalan, yakni `starts_at <= now < ends_at`, mengizinkan pengubahan kuota serta perubahan status ke Dibuka atau Ditutup dengan validasi yang berlaku. Pengubahan jam serta peralihan ke Dibatalkan ditolak. Sesi selesai ketika `now >= ends_at` dan aplikasi menolak perubahan.
- Jadwal mundur bukan nilai `SessionState` dan tidak mengubah status, jam, atau kuota sesi ([Jadwal mundur](#jadwal-mundur)).

## 6. Istilah & enum

| Istilah | Arti |
|---|---|
| Jadwal praktik (rutin) | `PracticeSchedule`. Pola mingguan berisi hari, jam, lama sesi, dan kuota awal sesi yang diterbitkan. |
| Pengecualian jadwal / libur | `ScheduleException`. Tanggal lokal yang diblokir untuk penerbitan otomatis pada satu praktik. |
| Jadwal khusus | Sesi yang diterbitkan manual dengan `practice_schedule_id` kosong. |
| Sesi | `AppointmentSession`. Unit waktu praktik yang memiliki kapasitas dan dapat menerima pendaftaran sesuai statusnya. |
| Kuota / kapasitas | `appointment_sessions.capacity`. Batas jumlah pendaftaran yang memakai kuota dalam satu sesi. |
| Batas maksimal kuota | Angka terbesar yang boleh diisi untuk kuota satu sesi di sebuah cabang; ditetapkan per cabang, bawaan 10 pasien per sesi ([§4](#kuota)). Bukan [kuota awal cabang](#6-istilah--enum), yaitu nilai jumlah pasien per sesi yang terisi otomatis di form (bawaan 5). |
| Kuota awal cabang | Jumlah pasien per sesi yang terisi otomatis di form tambah sesi manual, jadwal praktik, dan onboarding untuk sesi sebuah cabang. Ditetapkan per cabang, bawaan 5, dan tidak boleh melebihi batas maksimal kuota cabang itu ([§4](#kuota)). Disimpan di `branch_session_quotas` ([Pengaturan sistem](../11-admin-settings/data.md)). |
| Sisa kuota | `remaining_capacity` di Resource dan props. Hasil mengurangi `capacity` dengan jumlah pendaftaran yang memakai kuota dan tidak disimpan di basis data. |
| Jadwal mundur | Keterangan pada satu sesi bahwa pelayanan diperkirakan mundur sekitar N menit dari jadwal, dengan alasan terpilih. Dipasang manusia dan bukan dihitung sistem, dan hanya berlaku pada hari sesi. Aturan di [§4](#jadwal-mundur). Tidak sama dengan toleransi pasien terlambat. |
| Toleransi pasien terlambat (pengaturan dokter) | Jumlah menit kedatangan pasien yang masih ditoleransi setelah jam mulai sesi, satu nilai per dokter untuk semua cabang, disimpan di `doctors.late_after_minutes`. Bukan tentang dokter yang terlambat. Aturan di [§4](#toleransi-pasien-terlambat), pemakaiannya di [Antrean](../05-queue/spec.md#evaluasi-terlambat-dalam-aplikasi). Label di layar tetap “Toleransi keterlambatan”. |
| Jam mulai praktik sebenarnya | Waktu pasien pertama di sesi itu dipanggil, yaitu mulai diperiksa. Disimpan per sesi. Diisi oleh aksi Panggil milik [Antrean](../05-queue/spec.md). Rancangan penyimpanan di [Data §1](data.md#jadwal-mundur-dan-jam-mulai-praktik-sebenarnya-rancangan). |
| Jam praktik hari itu | Dasar batas menit jadwal mundur. Rumus untuk sesi hasil jadwal (per blok jadwal) dan untuk sesi manual di [§4](#jam-praktik-hari-itu). |
| Sesi sejak awal hari ini (zona cabang) | Satu aturan awal hari menurut zona cabang tiap sesi (bukan zona klinik atau UTC). `startingFromToday`: sesi yang mulai hari ini atau sesudahnya; `startingToday`: hanya yang mulai hari ini (sebelum awal hari berikutnya). Rincian pemanggil: [backend.md](backend.md). |

Enum `SessionState` pada `appointment_sessions.state`. Label berasal dari `SessionState::label()`.

| Nilai | Label |
|---|---|
| `open` | Dibuka |
| `closed` | Ditutup |
| `cancelled` | Dibatalkan |

Alasan jadwal mundur adalah pilihan tetap berlabel “Dokter terlambat datang”, “Pasien sebelumnya lama”, dan “Lainnya”. Nama nilai penyimpanannya ditetapkan saat tiket ([Data §1](data.md#jadwal-mundur-dan-jam-mulai-praktik-sebenarnya-rancangan)).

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
- D-98 — Penerbitan berulang bersifat idempoten dan tidak mengubah sesi yang sudah terbit, termasuk yang kosong, agar sesi yang dikenal pasien tetap sama. Perubahan pola jadwal mengikuti aturan tersendiri.
- D-99 — Jalankan satu command harian dan laporkan jumlah sesi yang berhasil diterbitkan.
- D-100 — Jadikan dokter baris pertama yang dikunci agar pemeriksaan bentrok sesi manual mencakup penulisan serentak lintas cabang.
- D-102 — Pertahankan filter daftar sesi agar petugas tetap melihat tanggal yang sedang dikelola setelah menyimpan.
- D-103 — Audit menyimpan ID pendaftar terdampak dan pemberitahuan dijalankan setelah commit agar pembatalan transaksi tidak mengirim pesan.
- D-104 — Badge dan daftar di sheet memberi cara mencari pendaftar yang perlu ditindaklanjuti.
- D-105 — Jadwal umum memilih praktik aktif, menghitung kapasitas di SQL dan mengirim daftar field publik.
- D-106 — Pemilih dokter dan tanggal dapat dioperasikan dengan keyboard, dan teks horizon mengikuti konfigurasi.
- D-107 — Jadwal umum membuka login dari aksi utama dan mempertahankan posisi saat filter berganti.
- D-108 — Kuota awal dapat diatur lewat aplikasi sehingga perubahan operasional tidak memerlukan edit basis data; diperjelas D-564 dan dipindah ke tabel per cabang oleh D-623 dan D-624.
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
- D-466 — Batas kuota dapat berbeda antarcabang dan Superadmin memerlukan visibilitas semua perubahan; diperjelas D-564.
- D-469 — Jam generator mengikuti UTC dan tanggal sesi mengikuti cabang agar acuan masing-masing jelas.
- D-471 — Cakupan uji dan data seeder jadwal dimiliki domain ini agar rujukan tetap dekat dengan perubahan jadwal.
- D-473 — Contoh teknis mengikuti bentuk Resource yang dipakai dan batas alat uji ditulis sesuai kode.
- D-563 — Sesi manual boleh berada di luar blok jadwal mingguan dokter selama di dalam jam buka cabang, dan batas lamanya adalah jam buka cabang hari itu tanpa batas tambahan, sedangkan di dalam blok batas blok (D-488) tetap; alasan: keputusan user 13 Des 2026 (petugas perlu menambah sesi di luar jam praktik rutin dokter, tetapi sesi tetap tidak boleh di luar jam buka cabang sesuai D-503).
- D-564 — Kuota awal ditetapkan per cabang, bukan satu angka global, dengan bawaan seeder 5 per cabang dan tidak boleh melebihi batas maksimal cabang itu, dan memperjelas D-108 dan D-466; alasan: keputusan user 13 Des 2026 (menyimpang dari rekomendasi satu angka global karena tiap cabang dapat punya kebiasaan kuota sendiri).
- D-480 — Pengiriman perubahan sesi mengikuti aturan penerima, teks, dan penanganan kegagalan milik Pemberitahuan.
- D-488 — Batasi lama sesi menurut panjang blok praktik agar durasi yang disimpan dapat menghasilkan sesi di jadwal tersebut.
- D-489 — Cegah irisan sesi dokter di semua jalur agar satu dokter tidak dijadwalkan bersamaan, termasuk saat cabang dan zona waktunya berbeda.
- D-512 — Mencegah dokter terkunci tidak bisa memanggil pasien karena masih ada pasien Sedang Diperiksa di sesi yang batal.
- D-492 — Ingat slot yang sudah terbit per jadwal dan tanggal agar sesi yang digeser atau dibatalkan tidak muncul lagi sebagai sesi baru dan tidak bertumpuk dengan sesi hasil geseran.
- D-497 — Batasi pilihan zona cabang ke tiga zona Indonesia dan kunci zona selama ada sesi mendatang agar jam lokal sesi yang tersimpan tidak bergeser dan generator tidak menerbitkan sesi ganda.
- D-498 — Tolak penggeseran sesi yang membuat pendaftarnya beririsan dengan janji aktifnya sendiri, dan sebut pasien serta janjinya agar petugas dapat memperbaikinya.
- D-516 — Dokter tetap bisa praktik tanpa asisten, jadi bentrok asisten cukup diperingatkan.
- D-503 — Jam buka cabang per hari dan pengecualian tanggal membatasi semua sesi, dan sesi manual dibatasi horizon pemesanan, agar sesi tidak jatuh pada jam atau tanggal yang tidak masuk akal.
- D-504 — Generator hanya menerbitkan sesi yang belum mulai agar sesi yang sudah lewat atau sedang berjalan tidak muncul sebagai sesi baru yang dapat dipesan.
- D-507 — Sesi mendatang berpola lama yang kosong dibatalkan, bukan dihapus, lalu pola baru menerbitkan penggantinya, sedangkan sesi berpendaftar dibiarkan dan diserahkan ke petugas, sesuai SCHED-12.
- D-508 — Tidak ada migrasi atau laporan data lama karena masih tahap pengembangan; basis data diisi ulang dari migrasi dan seeder yang semuanya mematuhi aturan baru, dan kepatuhan itu dibuktikan test.
- D-514 — Perubahan jadwal langsung membatalkan sesi kosong dan membuat sesi baru saat simpan, supaya sesi yang dilihat pasien selalu sesuai jadwal, sedangkan sesi berpasien diserahkan ke petugas lewat kartu pengingat.
- D-515 — Jam buka yang menyempit membatalkan sesi kosong di luar jam buka dan menyerahkan sesi berpasien ke petugas, dan hari tanpa jam buka dianggap tutup supaya tidak ada sesi di jam yang tidak pasti.
- D-520 — Keterlambatan sesi dipasang petugas sebagai jadwal mundur pada sesi, bukan dihitung sistem, karena keadaan di lapangan sangat bervariasi dan tidak dapat ditebak; istilah “toleransi pasien terlambat (pengaturan dokter)” dibedakan dari dokter terlambat agar tidak tertukar.
- D-522 — Toleransi dibatasi menurut jam praktik dokter dan wajib terisi pada jadwal atau sesi pertama supaya tidak ada dokter dengan sesi tanpa toleransi dan salah ketik tidak menghasilkan angka yang mustahil, tanpa angka kaku.
- D-544 — Riwayat jadwal mundur disimpan sebagai data domain sesi, bukan catatan aktivitas, dan tidak ikut pembersihan otomatis, supaya data untuk perkiraan di masa depan tidak terhapus oleh masa simpan bawaan sebelum terpakai; datanya kecil dan tanpa data medis atau identitas pasien, dan penghapusannya kelak hanya mengikuti kebijakan retensi data nyata ([OQ-10](../../09-open-items.md#oq-10)).
- D-545 — Admin cabang boleh memasang, mengubah, dan menghapus jadwal mundur hanya di cabangnya, karena matriks hak sudah memberinya persetujuan dan antrean di cabangnya, sehingga hak ini tidak lagi bergantung pada arah hak Admin cabang yang kini sudah menjadi aturan.
- D-526 — Hanya data yang dicatat, yaitu riwayat jadwal mundur dan jam mulai praktik sebenarnya, supaya kelak ada bahan untuk memahami lamanya pemeriksaan tanpa membangun perkiraan otomatis sekarang.
- D-528 — Jam praktik hari itu untuk sesi manual diturunkan dari sesi dokter pada tanggal itu karena sesi manual tidak punya blok jadwal mingguan, dan dibatasi jam buka cabang.
- D-533 — Jadwal mundur hilang saat semua pasien sesi selesai dilayani, bukan saat `ends_at` lewat, karena antrean yang mundur sering masih berjalan setelah jam selesai dan pasien yang menunggu masih memerlukan keterangannya.
- D-534 — Batas menit jadwal mundur pada sesi hasil jadwal memakai blok jadwal tempat sesi berada, supaya dokter dengan dua blok sehari mendapat batas menurut blok yang sedang berjalan, bukan menurut rentang seluruh hari.
- D-535 — Batas toleransi dihitung dari jadwal aktif dan sesi yang tidak Dibatalkan di semua cabang dokter, dan nilai tersimpan tidak diubah otomatis saat jadwal dipendekkan, karena satu nilai toleransi berlaku untuk semua cabang dokter dan hanya petugas yang menentukan nilai penggantinya.
- D-529 — Pengecualian hanya membatalkan sesi kosong hasil jadwal, dan sesi dibuat langsung untuk jadwal baru atau yang diaktifkan kembali, supaya sesi yang dilihat pasien sesuai jadwal tanpa membatalkan sesi manual yang dibuat petugas.
- D-530 — Pembatalan sesi otomatis dicatat di catatan aktivitas supaya dapat ditelusuri siapa yang mengubah jadwal, jam buka, atau pengecualian sehingga sesi dibatalkan, sesuai BR-06.
- D-531 — Peringatan bentrok asisten hanya untuk cabang lain, dan saat asisten menerima undangan peringatan tampil kepada asisten itu sebagai pihak yang menyimpan.
- D-541 — Jadwal mundur hilang saat semua pasien sesi selesai dilayani atau saat hari sesi berakhir, bukan saat pergantian tanggal, supaya batas Terlambat tidak menyusut di tengah sesi lintas tengah malam; untuk sesi biasa hasilnya sama.
- D-542 — Jadwal mundur hanya dapat dipasang pada sesi yang punya pasien Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa, karena tanda itu hanya bermakna bagi pasien yang belum dilayani; pada sesi tanpa pasien tombolnya tidak aktif dengan keterangan.
- D-540 — Satu istilah baku “Toleransi pasien terlambat (pengaturan dokter)”, didefinisikan di bagian istilah dokumen ini, supaya tidak tertukar dengan dokter terlambat dan istilah “toleransi keterlambatan” tidak dipakai di badan dokumen.
- D-623 — Admin cabang boleh mengubah kuota awal dan batas maksimal cabangnya sendiri, Superadmin semua cabang beserta penerapan massal ke semua cabang, dan nilai global lama dipindah ke tiap cabang saat migrasi (kuota awal = nilai global tersimpan atau 5; batas maksimal = 10, atau nilai global bila lebih dari 10) lalu baris global dihapus; test yang mengunci batas 65535 dan seksi global diganti padanannya per cabang; alasan: keputusan user 14 Des 2026 (hak Admin cabang atas kuota cabangnya dan pemindahan data lama), menggantikan arah "hanya Superadmin" pada dokumen lama.
- D-624 — Kuota per cabang disimpan di tabel `branch_session_quotas` (satu baris per cabang, dibuat saat pertama kali diubah atau oleh seeder) dan dibaca hanya lewat `App\Support\BranchSessionQuotas` dengan bawaan `config('clinic.session_quota')` untuk cabang tanpa baris; alasan: kuota awal dan batas maksimal bukan lagi satu nilai global di `system_settings`, dan satu pembaca mencegah aturan bawaan tersebar.
- D-625 — Pengaturan sistem untuk Admin cabang hanya memuat seksi kuota cabangnya dan menunya tanpa anak, simpan lewat `PATCH admin/settings/session-quotas/{branch}` (Admin cabang lain 404) dan `PATCH admin/settings/session-quotas` khusus Superadmin (Admin cabang 403) yang menggantikan `admin.settings.update`, dan tiap perubahan tercatat di kelompok `system-settings` aksi `update_branch_session_quota` yang hanya terlihat Superadmin; alasan: keputusan user 14 Des 2026 agar Admin cabang dapat mengatur kuota cabangnya tanpa membuka pengaturan milik Superadmin.
- D-626 — Batas atas kuota pada empat FormRequest staf adalah batas maksimal cabang (nilai tersimpan yang tidak berubah tetap diterima) dengan pesan `sessions.capacity_above_branch_max`, dan form staf menerima prop `branchQuotas` (menggantikan `sessionSettings` dan `scheduleSettings`) yang mengisi Kuota dengan kuota awal cabang pilihan; alasan: aturan batas per cabang harus ditegakkan di server dan terlihat di form tanpa mengubah sesi atau jadwal yang sudah ada.
- D-642 — Bentrok sesi dokter dihitung terhadap sesi tersimpan yang tidak Dibatalkan dan slot jadwal lain yang benar-benar masih akan terbit; jadwal hanya diperiksa saat slotnya berubah, sesi terbitannya sendiri tidak dihitung, jadwal pada praktik nonaktif tidak diperiksa, kedua baris onboarding yang bentrok ditandai, dan pesan hanya menyebut tanggal; alasan: menegakkan D-489 tanpa menolak simpanan karena slot yang tidak akan pernah menjadi sesi atau karena bentrok lama yang tidak disentuh, dan tanpa membuka jadwal cabang lain kepada petugas (D-244).
- D-643 — Menambah pengecualian jadwal tidak pernah ditolak karena bentrok, sedangkan memindah tanggalnya ditolak bila slot di tanggal lama yang terbuka lagi bentrok; alasan: pengecualian baru hanya mengurangi sesi, tetapi membuka lagi tanggal lama dapat menerbitkan sesi yang bertumpuk.
- D-644 — Ingatan slot disimpan di baris sesi sebagai jam mulai dan jam selesai saat terbit, dan penjaga unik jam mulai dokter hanya berlaku antarsesi yang tidak Dibatalkan; data lama diisi dari jam tersimpan tanpa ditelusuri ke audit; alasan: satu tempat ingatan tanpa tabel baru, sesi manual pengganti sesi Dibatalkan dapat dibuat (D-492), dua sesi aktif berjam mulai sama tetap mustahil di basis data, dan data lama tidak perlu ditelusuri karena masih tahap pengembangan dan basis data diisi ulang (D-508).

## 8. Hal terbuka

- [OQ-06](../../09-open-items.md#oq-06) — Kebijakan untuk permintaan menurunkan kuota di bawah jumlah yang terisi. [Daftar OQ](../../09-open-items.md#oq)
- [OQ-07](../../09-open-items.md#oq-07) — Wewenang menyetujui pemindahan massal pendaftar terdampak. [Daftar OQ](../../09-open-items.md#oq)
- [OQ-11](../../09-open-items.md#oq-11) — Rincian batas kapasitas dan durasi yang belum tercakup oleh keputusan yang sudah disetujui. [Daftar OQ](../../09-open-items.md#oq)
- [OQ-134](../../09-open-items.md#oq-134) — Hapus atau terbitkan ulang sesi kosong oleh generator, yang saat ini hanya menambah. Kasus perubahan pola, penonaktifan jadwal, pengecualian, dan jam buka sudah diputuskan di [§4](#perubahan-pola-jadwal-mingguan) dan bukan bagian OQ ini. [Daftar OQ](../../09-open-items.md#oq-134)
