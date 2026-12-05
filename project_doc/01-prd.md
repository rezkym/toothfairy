# Product Requirements Document (PRD)
## Sistem Website Pendaftaran dan Operasional Poli Gigi Klinik Dr. Edrizal Anis

| Metadata | Nilai |
|---|---|
| Versi dokumen | **1.6 - Data demo fiktif juga boleh di staging Docker, tetap tidak pernah di production (4 Desember 2026) [D-394]**; sebelumnya 1.5 - Kalimat persetujuan halaman Daftar memakai nama klinik dari `APP_NAME` (25 November 2026) [D-278 butir 3, D-280]; sebelumnya 1.4 - Diselaraskan dengan kode `staging` `d37ed82` dan keputusan D-19, D-253, D-258, D-265, D-266, D-271, DL-26, DL-30, DL-35 (24 November 2026) [D-276] |
| Tanggal penyusunan | 6 November 2026 (v1.0); revisi v1.1, v1.2, dan v1.3 pada 6 November 2026; revisi v1.4 pada 24 November 2026; revisi v1.5 pada 25 November 2026; revisi v1.6 pada 4 Desember 2026 |
| Status | **Siap sebagai acuan desain dan pengembangan; risiko serta keputusan terbuka tercatat** |
| Produk | Website pendaftaran, antrean, pelayanan, tindak lanjut, dan pelaporan poli gigi |
| Pelanggan / pilot | Poli Gigi Klinik Dr. Edrizal Anis |
| PIC pihak klinik | **drg. Heidi Mariska**, sebagai PIC/sponsor proyek, **bukan satu-satunya dokter pengguna** |
| Platform | Web responsif untuk desktop dan ponsel; **bukan** aplikasi mobile native |
| Teknologi disepakati | **Laravel React Starter Kit**, **MySQL**, **Baileys sebagai service Node.js terpisah** |
| Lingkungan awal | Local development / local pilot; deployment publik menyusul setelah persyaratan keamanan dipenuhi |
| Ruang organisasi | **Satu klinik untuk pilot**, struktur data mendukung banyak lokasi/cabang dan banyak dokter |
| Sumber utama | `SRS_Poli_PROTEIN.pdf` (18 halaman; berjudul Laporan Akhir Proyek TI), `Project_Management_Plan_Poli_Gigi.docx.pdf` (24 halaman), dan keputusan diskusi 1-64 pada 5-6 November 2026 (42-60 ditambahkan pada v1.1, 61-64 pada v1.2) |

> **Cara membaca dokumen:** **[DISEPAKATI]** berarti keputusan eksplisit dari diskusi; **[SUMBER]** berarti tercantum dalam salah satu PDF; **[USUL TEKNIS]** berarti rancangan implementasi untuk memudahkan developer tetapi belum disetujui secara khusus; **[TERBUKA]** berarti keputusan yang perlu dikunci sebelum implementasi bagian terkait atau sebelum go-live. Bila terjadi pertentangan, keputusan terbaru pengguna menjadi baseline produk; pertentangan terhadap PDF asli tetap dicatat dan tidak dihapus diam-diam.

> **Istilah "asisten dokter/dokter" [DISEPAKATI Q60]:** seorang dokter bisa saja tidak memiliki asisten. Karena itu, setiap tugas operasional yang dalam dokumen ini disebut milik asisten (mengatur jadwal, toleransi keterlambatan, menyetujui pendaftaran, check-in, antrean, laporan) **juga dapat dijalankan sendiri oleh dokter** untuk praktiknya. Pembatasan yang hanya berlaku bagi asisten (mis. edit medis perlu delegasi/approval) tidak berlaku bagi dokter pada pasiennya sendiri. **Pengecualian [D-266, 23 Nov 2026]:** pendaftaran walk-in dan pengubahan jadwal janji pasien oleh staf bukan lagi tugas dokter; keduanya dijalankan asisten dokter atau admin klinik. Tugas operasional lain pada daftar ini tidak berubah.

### Riwayat perubahan dokumen

| Versi | Tanggal | Perubahan utama |
|---|---|---|
| 1.0 | 6 Nov 2026 | Baseline awal dari kedua PDF dan keputusan diskusi 1-41 |
| 1.1 | 6 Nov 2026 | Keputusan 42-60: toleransi terlambat **milik dokter** (satu nilai per dokter); definisi terlambat dan rekomendasi tidak hadir (bukan otomatis); durasi sesi diatur asisten dokter/dokter; booking hingga **12 bulan** ke depan; pendaftaran online terbuka selama kuota ada; **akun keluarga** (satu nomor HP untuk beberapa pasien); pasien boleh mendaftar di banyak jadwal dengan **persetujuan asisten dokter/dokter**; booking menunggu persetujuan memakai kuota; walk-in saat kuota penuh ditawarkan sesi lain; password sementara `12345678` dikukuhkan; dokter boleh melihat riwayat lintas dokter; **odontogram FDI**; **format Nomor Rekam Medis**; identitas pasien opsional; persetujuan data pasien; SATUSEHAT dan layar TV antrean dikeluarkan dari scope |
| 1.2 | 6 Nov 2026 | Keputusan 61-64: lima usulan teknis v1.1 disetujui (booking oleh petugas langsung disetujui, nomor antrean saat disetujui, booking lama dipertahankan saat reschedule, pendaftaran menunggu boleh ditarik, odontogram tersembunyi dari pasien); anggota keluarga **dapat pindah ke akun sendiri** beserta riwayat; **daftar kondisi gigi odontogram disetujui**; **draf teks persetujuan data** ditambahkan dan teks resmi dapat diubah Superadmin melalui aplikasi |
| 1.3 | 6 Nov 2026 | Atas permintaan user (`10-decision-log.md` D-27): isi yang dikeluarkan dari MVP oleh D-26 dihapus (nomor OPS-06, NFR-16, TC-37 ditandai dihapus, tidak digeser); **OQ-02 terjawab** (D-24: reset manual oleh dokter/asisten/Superadmin tanpa SOP, wajib isian cara verifikasi + alasan, tercatat di audit); **OQ-08 terjawab sebagian** (D-23: masa berlaku undangan dipilih dokter 1-30 hari, bawaan 7 hari; satu kode sekali pakai); **permintaan delegasi oleh asisten** (D-32, menyentuh ACCESS-10/MED-06): asisten mengajukan permintaan izin edit ke dokter, dokter menyetujui apa adanya atau menolak (§4.4 butir 7). Isi lain tidak diubah |
| 1.4 | 24 Nov 2026 | Diselaraskan dengan kode `staging` `d37ed82` [D-276]; kode menjadi patokan deskripsi teknis, perilaku produk tidak ditambah di luar keputusan yang disetujui. Dokter tidak lagi mendaftarkan walk-in dan tidak mengubah jadwal janji (§3.1, ACCESS-11, BR-28; D-266). Odontogram: jenis gigi Permanen/Susu/Campuran, permukaan akar/servikal/kelas 4, data periodontal ODONTO-10 (D-253, D-258; menjawab OQ-42). Visibilitas bawaan empat field klinis (DL-26). Daftar status booking mengikuti sembilan status kode (DL-30). Kontrak galat memakai 422 untuk pelanggaran aturan bisnis (DL-35). Halaman Notifikasi diganti panel di tempat (D-19, DL-53). Paket Data Table dan aksi massal Persetujuan/Antrean (D-265, D-271). Endpoint odontogram §10.3 mengikuti rute. Versi runtime sudah dikunci (OQ-15 dijawab sebagian). Isi lain tidak diubah |
| 1.5 | 25 Nov 2026 | Kalimat persetujuan halaman Daftar memakai nama klinik dari `APP_NAME` [D-278 (3), D-280]; isi teks persetujuan versi 1 dan judul dokumen tidak diubah |
| 1.6 | 4 Des 2026 | Atas izin user (4 Des 2026) dan rujukan D-394: kalimat bahwa data demo hanya di local/testing (§15.3 butir 2 dan butir 4) ditambah `staging` (grup Docker `toothfairy_staging`); data demo tetap fiktif dan tidak pernah ada di production. NFR-18 dan isi lain tidak berubah |

---

## Daftar Isi

1. [Ringkasan Eksekutif](#1-ringkasan-eksekutif)
2. [Latar Belakang, Masalah, dan Sasaran](#2-latar-belakang-masalah-dan-sasaran)
3. [Ruang Lingkup dan Batasan](#3-ruang-lingkup-dan-batasan)
4. [Pengguna, RBAC, dan Kewenangan](#4-pengguna-rbac-dan-kewenangan)
5. [Alur Pengguna Utama](#5-alur-pengguna-utama)
6. [Kebutuhan Fungsional Terperinci](#6-kebutuhan-fungsional-terperinci)
7. [Aturan Bisnis dan Mesin Status](#7-aturan-bisnis-dan-mesin-status)
8. [Arsitektur Aplikasi dan Teknologi](#8-arsitektur-aplikasi-dan-teknologi)
9. [Rancangan Data dan Relasi Entitas](#9-rancangan-data-dan-relasi-entitas)
10. [Kontrak Endpoint dan Integrasi (Usulan)](#10-kontrak-endpoint-dan-integrasi-usulan)
11. [Desain Halaman dan Pengalaman Pengguna](#11-desain-halaman-dan-pengalaman-pengguna)
12. [Keamanan, Privasi, dan Audit](#12-keamanan-privasi-dan-audit)
13. [Kebutuhan Nonfungsional dan KPI](#13-kebutuhan-nonfungsional-dan-kpi)
14. [Pengujian dan Acceptance Criteria](#14-pengujian-dan-acceptance-criteria)
15. [Rencana Implementasi, Migrasi, dan UAT](#15-rencana-implementasi-migrasi-dan-uat)
16. [Risiko, Konflik Sumber, dan Pertanyaan Terbuka](#16-risiko-konflik-sumber-dan-pertanyaan-terbuka)
17. [Matriks Keputusan Diskusi 1-64](#17-matriks-keputusan-diskusi-1-64)
18. [Traceability ke Dokumen Sumber](#18-traceability-ke-dokumen-sumber)
19. [Definition of Done dan Persetujuan](#19-definition-of-done-dan-persetujuan)

---

## 1. Ringkasan Eksekutif

**[SUMBER + DISEPAKATI]** Proyek membangun aplikasi web untuk menggantikan ketergantungan pada pendaftaran langsung (*walk-in*) dan pencatatan antrean manual di Poli Gigi Klinik Dr. Edrizal Anis. Pasien dapat membuat akun memakai nama lengkap, nomor HP, dan password; login dengan nomor HP; mendaftarkan dirinya maupun **anggota keluarga dalam satu akun**; memilih dokter dan sesi hingga **12 bulan ke depan**; mengetahui kapasitas tersisa; mengajukan pendaftaran yang kemudian **disetujui asisten dokter/dokter**; memperoleh nomor antrean; melihat antrean yang sedang dilayani; membatalkan atau mengganti jadwal sesuai aturan; dan membaca ringkasan pemeriksaan serta rekomendasi kontrol yang diizinkan tenaga medis.

Asisten dokter/dokter mengelola persetujuan pendaftaran online, jadwal dokter, kapasitas fleksibel (nilai awal **5 pasien/sesi**), antrean, check-in, status pelayanan, file pendukung, laporan, dan administrasi tindak lanjut. Pendaftaran kunjungan langsung (walk-in) dan pengubahan jadwal janji pasien oleh staf dijalankan asisten dokter atau admin klinik, bukan dokter [D-266]. Dokter mengelola asisten melalui undangan/kode join, jadwal dan sesi, pengambilan keputusan klinis, catatan termasuk **odontogram**, persetujuan perubahan yang diajukan asisten, serta pengaturan bagian catatan yang terlihat oleh pasien. Superadmin tersedia sejak awal; peran Admin bersifat opsional. Pengaturan akses memakai RBAC dengan pembatasan konteks dokter, cabang, dan pasien.

**Semua fitur yang telah disepakati termasuk cakupan versi pertama**; tidak ada rencana memindahkan fitur-fitur inti tersebut ke fase produk lain. Namun pengembangan tetap bisa dikerjakan bertahap menurut dependensi teknis.

### 1.1 Prinsip produk

- **Satu sumber data operasional:** pendaftaran online dan pendaftaran oleh staf masuk ke jadwal, antrean, dan laporan yang sama.
- **Satu akun untuk satu keluarga:** satu nomor HP dapat mengelola beberapa pasien; setiap pasien tetap mempunyai Nomor Rekam Medis dan riwayat sendiri.
- **Pendaftaran disaring petugas:** pasien bebas mengajukan pendaftaran selama kuota ada, tetapi asisten dokter/dokter yang menyetujui.
- **Fleksibel mengikuti klinik:** dokter, cabang, pola praktik, durasi sesi, kapasitas, dan toleransi keterlambatan tidak dikunci secara statis.
- **Antrean tidak berhenti karena pasien absen:** asisten dapat melewati atau mengembalikan pasien terlambat yang masih dapat dilayani.
- **Kewenangan klinis jelas:** dokter dapat mengedit data medis langsung (dengan log); asisten mengedit hanya melalui delegasi yang sah atau permintaan persetujuan dokter.
- **Data sensitif tertutup secara default:** berkas medis privat; tampilan pasien mengikuti visibilitas yang dikonfigurasi; akses petugas dan administrasi diperiksa pada sisi server.
- **Perubahan data UI tanpa reload halaman:** polling bagian antrean/kuota setiap **2 detik** sebagai rancangan untuk target freshness **3 detik**; area lain secara umum setiap **10 detik**.

## 2. Latar Belakang, Masalah, dan Sasaran

### 2.1 Masalah awal [SUMBER]

- Pendaftaran masih mengandalkan pasien datang langsung dan pencatatan manual.
- Waktu tunggu yang dilaporkan sekitar **45-60 menit**; pada need statement SRS, **40% pasien** disebut mengeluh (berdasarkan wawancara klinik tahun 2026).
- Asisten menghabiskan sekitar **3 jam/hari** untuk pencatatan dan rekap antrean.
- Pasien tidak mempunyai informasi kuota dan kepastian sesi yang memadai sebelum datang.
- Data antrean, kunjungan, dan instruksi tindak lanjut rentan tersebar atau salah catat.

Angka tersebut berasal dari dokumen proyek, **bukan pengukuran ulang yang dilakukan saat menulis PRD**.

### 2.2 Sasaran produk dan metrik keberhasilan

| Kode | Sasaran | Baseline/target | Metode pengukuran | Status |
|---|---|---|---|---|
| KPI-01 | Memangkas waktu tunggu klinik | Target penurunan hingga **50%** dari baseline 45-60 menit | Observasi waktu pasien check-in sampai dipanggil pada periode sebelum/sesudah pilot | Target, belum terbukti |
| KPI-02 | Mengurangi pekerjaan rekap asisten | Dari kurang lebih 3 jam menjadi **maks. 30 menit/hari** | Catat waktu total kerja rekap nyata | Target ER-3.1 |
| KPI-03 | Meningkatkan potensi kunjungan ulang | **20-30%** (target proyek) | Definisikan cohort dan ukur kunjungan ulang sebelum/sesudah | Target, belum terbukti |
| KPI-04 | Alur registrasi akun dan login | Maks. **4 menit** | Uji tugas pengguna ER-1.1 | Target |
| KPI-05 | Alur pilih dokter, pilih sesi, konfirmasi | Maks. **4 menit** | Uji tugas pengguna ER-1.2 | Terdokumentasi lulus pada SRS, perlu uji build aktual |
| KPI-06 | Kinerja halaman jadwal | **<=3 detik** dengan 50 pengguna bersamaan | Uji beban ER-1.3 pada lingkungan uji yang disepakati | Target |
| KPI-07 | Ketepatan kapasitas | **100%** transaksi melebihi kuota ditolak | Uji sekuensial dan paralel ER-2.1 | Target |
| KPI-08 | Kesegaran sisa kuota | Perubahan terlihat **<=3 detik** pada kondisi uji | Ukur dari commit server hingga tampilan klien lain berubah, ER-2.2 | Target dengan risiko polling |
| KPI-09 | Rekap dashboard | Tampil **<=5 detik** | Uji ER-3.1 | Target |
| KPI-10 | Keamanan minimum | Password hashed, HTTPS TLS 1.2+ pada lingkungan yang diakses, akses berbasis peran | Uji keamanan ER-3.2 | Wajib sebelum pilot dengan data nyata |

**Catatan:** Laporan Akhir SRS mencatat lima test case (TC-01 sampai TC-05) berstatus lulus pada 27 Oktober 2026. Status dokumen tersebut **tidak otomatis membuktikan** bahwa seluruh fitur tambahan hasil diskusi, kinerja lapangan, UAT klinik, atau target bisnis telah tervalidasi.

### 2.3 Outcome pengguna

| Aktor | Outcome yang ingin dicapai |
|---|---|
| Pasien | Cepat mendaftar, mengetahui kuota dan status antrean, menerima ringkasan serta saran kontrol pada akun |
| Asisten | Cepat memasukkan pasien online/offline, mengelola sesi/antrean, dan membuat laporan tanpa rekap berulang |
| Dokter | Mempunyai jadwal dan asisten yang terkoordinasi, memelihara rekam kunjungan, memberikan tindak lanjut, dan menyetujui perubahan klinis |
| Superadmin | Mampu mengoperasikan, mengamankan, memantau, dan mengatur keseluruhan sistem |
| Pihak klinik | Pelayanan lebih tertib dengan audit, data, dan KPI yang dapat diukur |

## 3. Ruang Lingkup dan Batasan

### 3.1 Termasuk versi pertama [DISEPAKATI]

1. Registrasi/login nomor HP dan password; profil pasien dapat dilengkapi kemudian.
2. Akun pasien yang dibuat petugas dengan password sementara `12345678` dan wajib ganti saat login pertama.
3. Pendaftaran mandiri online dan pendaftaran offline oleh asisten dokter, admin klinik (cabangnya), atau superadmin sesuai izin, termasuk opsi tanpa akun terlebih dahulu; dokter tidak mendaftarkan walk-in [D-266].
4. Lupa password melalui OTP WhatsApp (Baileys) atau bantuan asisten bila proses pemulihan gagal.
5. RBAC memakai Spatie Permission; role awal Pasien, Asisten, Dokter, Superadmin; Admin opsional.
6. Dokter jamak, relasi dokter-asisten many-to-many, undangan/kode join dari dokter.
7. Struktur cabang sejak awal walau pilot di satu klinik; jadwal masing-masing dokter/cabang.
8. Jadwal rutin dan khusus, generasi sesi otomatis, penyesuaian manual, kuota awal 5 dan dapat diubah.
9. Booking hingga 12 bulan ke depan, **persetujuan pendaftaran oleh asisten dokter/dokter**, anti-overbooking, pencegahan pendaftaran ganda, pembatalan dan penjadwalan ulang.
10. Nomor antrean otomatis, perubahan urutan oleh asisten, check-in, pemanggilan, status terlambat otomatis, **rekomendasi** tidak hadir yang dikonfirmasi petugas, tampilan nomor sedang dilayani.
11. Catatan kunjungan lengkap namun field klinis fleksibel, **odontogram (penomoran FDI)**, catatan internal, tindak lanjut dan kontrol.
12. Hak edit klinis dokter; delegasi atau approval untuk perubahan dari asisten; semua perubahan dilog.
13. Upload file medis privat, beberapa file per kunjungan; JPG/JPEG/PNG/PDF maksimal 10 MB/file.
14. Dashboard dan pelaporan harian, mingguan, bulanan; filter, statistik, PDF/Excel/CSV; analitik tindakan bila data tersedia.
15. Notifikasi dalam website untuk jadwal, status antrean, perubahan, kontrol, dan hasil approval; **WhatsApp hanya untuk OTP pemulihan akun pada pilot**.
16. Audit log, pengaturan sistem, dan pemeriksaan keamanan.
17. **Akun keluarga:** satu akun/nomor HP dapat menambahkan dan mendaftarkan beberapa pasien; informasi semua pasien tersebut tampil di akun itu.
18. **Nomor Rekam Medis (No. RM) otomatis** untuk setiap pasien.
19. **Data identitas pasien opsional** (NIK, tanggal lahir, jenis kelamin, alamat), dapat dilengkapi pasien atau dibantu asisten dokter/dokter.
20. **Persetujuan pasien** atas penyimpanan dan pemrosesan data saat registrasi; teksnya dapat diubah Superadmin melalui aplikasi.

### 3.2 Tidak termasuk dalam scope yang disepakati

- Aplikasi Android/iOS native, pembayaran online, kasir/billing, klaim asuransi/BPJS, telemedicine/video call, AI diagnosis.
- Pengiriman pengingat jadwal melalui SMS/email/WhatsApp pada pilot (berbeda dari OTP WhatsApp untuk pemulihan password).
- Platform multi-tenant untuk beberapa **organisasi klinik independen**. Sistem hanya satu organisasi, tetapi dapat punya lebih dari satu lokasi/cabang.
- Integrasi sistem rekam medis eksternal, **termasuk SATUSEHAT** [DISEPAKATI Q57], dan DICOM.
- **Layar TV / display antrean publik di ruang tunggu** [DISEPAKATI Q59]; bukan objektif utama. Informasi antrean cukup tampil di akun pasien dan dashboard petugas.
- Migrasi massal rekam medis historis: belum disepakati; disediakan jalur import di masa depan tanpa mengasumsikan data tersedia.

### 3.3 Batasan proyek dan produk

| Aspek | Batasan |
|---|---|
| Jangka waktu proyek yang dinyatakan PMP/SRS | **2 bulan**, atau maksimum **62 hari kalender**; PMP menuliskan rentang 10 Oktober-8 Desember 2026 |
| Total anggaran rencana PMP/SRS | **Rp1.000.000**, perlu rekonsiliasi dengan rincian pengadaan dan biaya operasional |
| Pilot | Poli gigi satu klinik, dengan lebih dari satu dokter bila tersedia |
| Client | Browser desktop dan ponsel; UI responsif |
| Pengembangan awal | Local environment, MySQL |
| Hosting | Cloud hosting direncanakan pada PMP, tetapi belum dipilih dan belum menjadi lingkungan aktif |
| Data sensitif | Harus mengikuti kebijakan dan hukum Indonesia yang berlaku, termasuk UU PDP dan regulasi rekam medis |

### 3.4 Hirarki keputusan bila sumber tidak konsisten

1. Keputusan eksplisit terbaru dalam percakapan 1-64 (termasuk koreksi terbaru pengguna).
2. Persyaratan SRS yang tidak dibatalkan oleh keputusan baru (MR-1 sampai MR-3, ER-1.1 sampai ER-3.2).
3. Asumsi Project Management Plan untuk organisasi, anggaran, jadwal, deliverable, dan penerimaan.
4. Usulan teknis dalam PRD, yang **tidak boleh diperlakukan sebagai keputusan final** sebelum disetujui.

## 4. Pengguna, RBAC, dan Kewenangan

### 4.1 Peran [DISEPAKATI]

| Peran | Ketersediaan | Ringkasan kewenangan |
|---|---|---|
| **Pasien** | Role tersedia dari awal | Profil sendiri, daftar/cancel/reschedule sesuai aturan, antrean, notifikasi, riwayat dan bagian catatan medis sendiri yang boleh ditampilkan |
| **Asisten** | Role tersedia dari awal | Mendaftar pasien, mengurus dokter/cabang yang ditugaskan, jadwal, antrean, laporan, lampiran medis, pengajuan edit klinis/delegasi |
| **Dokter** | Role tersedia dari awal | Jadwal sendiri, invite asisten, antrean pasien sendiri, mengisi/edit data medis, mendelegasikan izin atau memutuskan permintaan perubahan |
| **Admin** | **Opsional**, tidak wajib disemai atau diaktifkan | Pengelolaan operasional dan akun sesuai permission yang dikonfigurasi, bukan otomatis akses rekam medis [diubah D-242: Admin berbasis cabang — satu atau lebih cabang ditetapkan Superadmin; paket izin operasional otomatis hanya untuk cabangnya; halaman cabang, dokter, pengguna, dan audit log terbatas cabangnya; tetap tanpa akses klinis] |
| **Superadmin** | **Wajib ada sejak initial seeding** | Mengelola sistem, pengguna, role, permission, klinik/cabang, konfigurasi, audit dan pemulihan operasional; akses konten medis tetap tunduk kebijakan akses sensitif |

**Dokter tanpa asisten [DISEPAKATI Q60]:** dokter memiliki seluruh kemampuan operasional asisten untuk praktiknya sendiri, sehingga sistem tetap dapat berjalan walaupun dokter belum/tidak mengundang asisten. **Pengecualian [D-266]:** pendaftaran walk-in dan pengubahan jadwal janji pasien oleh staf tidak dijalankan dokter; akun yang juga berperan asisten, admin, atau superadmin tetap memegang tugas peran itu.

**Seed awal:** buat record role dan permission untuk Pasien, Asisten, Dokter, Superadmin; buat minimal satu **akun Superadmin awal** secara aman. Tidak berarti seluruh pasien, dokter, dan asisten riil otomatis dibuat. Role Admin dapat disiapkan tetapi tidak wajib dibuatkan akun. [USUL TEKNIS] Kredensial Superadmin awal harus diatur melalui environment/CLI yang aman dan wajib diganti; jangan ditanam permanen dalam kode sumber.

### 4.2 Matriks hak akses garis besar

Legenda: **M** = membaca; **T** = menulis/mengeksekusi; **S** = berdasarkan scope dokter/cabang; **A** = perlu persetujuan/delegasi; **K** = konfigurasi permission eksplisit; **-** = tidak berwenang.

[Diubah D-242: kolom Admin untuk baris operasional (profil/registrasi pasien, booking, persetujuan, keluarga, toleransi, jadwal/sesi, antrean, laporan) dibaca **T-S/M-S untuk cabang miliknya**, bukan K; baris klinis tetap "default tidak".]

| Fitur / data | Pasien | Asisten | Dokter | Admin opsional | Superadmin |
|---|---|---|---|---|---|
| Profil pasien sendiri | M/T | M/T-S untuk administrasi yang sah | M-S | K | K |
| Registrasi pasien offline (walk-in) | - | T-S | - [D-266] | K | K |
| Melihat jadwal/kuota publik yang layak ditampilkan | M | M | M | M | M |
| Membuat/membatalkan booking pasien | T-sendiri dan anggota keluarga di akunnya | T-S | T-S hanya membatalkan; membuat (walk-in) dan mengubah jadwal bukan tugas dokter [D-266] | K | K |
| Menyetujui/menolak pendaftaran | - | T-S | T-S | K | K |
| Kelola anggota keluarga (profil pasien dalam akun) | M/T-akun sendiri | M/T-S | M/T-S | K | K |
| Atur toleransi keterlambatan dokter | - | T-S | T-sendiri | K | K |
| Atur jadwal, sesi, kuota | - | T-S | T-S | K | K |
| Mengubah urutan dan status antrean | M-sendiri | T-S | T-S (jika diberi fungsi) | K | K |
| Membuat invite asisten [diubah D-83: undangan asisten hanya dibuat, dicabut, dan dikelola oleh dokter pemilik (role doctor + izin assistants.manage + profil dokter); tidak ada jalur Superadmin atau Admin, walau diberi izin. Kolom Admin dan Superadmin pada baris ini tidak berlaku.] [diubah D-241/D-242: undangan yang belum dipakai juga boleh **dibatalkan** Admin cabang undangan dan Superadmin; membuat undangan tetap hanya dokter pemilik] | - | - | T-S | K | K |
| Lihat catatan medis privat | M-bagian yang terlihat milik pasien di akunnya | M-S dengan kewenangan kerja | M, **termasuk riwayat dari dokter lain** [Q54] | K, default tidak | K, default tidak tanpa dasar akses klinis |
| Ubah catatan medis | - | A-S | T-S dan diaudit | K, default tidak | K, default tidak untuk perubahan klinis |
| Upload lampiran medis | - | T-S | T-S | K | K |
| Laporan operasional | M-data sendiri | M-S | M-S | K | K |
| Kelola role, permission, sistem | - | - | - kecuali delegasi asisten | K | T |
| Audit log sistem [~~sekarang hanya Superadmin/Admin ber-izin `audit-log.view`; akses dokter/asisten dikerjakan M11~~ **[dirinci D-250, MT-T11.8-01/-02, D-238 butir 2: dokter melihat catatan operasional praktiknya sendiri + `medical-*` kunjungan yang ia tangani (hanya siapa/kapan/apa, tanpa isi klinis, D-218); asisten melihat catatan operasional praktik dokter yang ia bantu (assignment Active), tidak pernah `medical-*`; akun ganda = gabungan; lingkup ditentukan role, pemegang izin tanpa role tetap global (D-244 P4)]**, D-238 butir 2 dan D-239] [diubah D-242 butir 3d, D-244 butir 5 + P7: kolom Admin = catatan operasional yang berkaitan dengan **cabangnya** saja, tanpa log `medical-records`/`medical-files`] | - | M-terbatas pada tugas sendiri bila diizinkan | M-perubahan klinis relevan | K | M |

**Aturan penerapan:** izin Spatie saja tidak cukup; setiap permintaan server juga wajib memeriksa *ownership*, `branch_id`, `doctor_id`, relasi dokter-asisten yang aktif, status persetujuan, dan visibilitas data. Contoh: seorang asisten yang boleh membaca jadwal tidak otomatis boleh membaca seluruh catatan pasien semua dokter.

### 4.3 Relasi dokter dan asisten: many-to-many

- Satu dokter bisa mengundang **banyak** asisten; satu asisten bisa bergabung dengan **banyak** dokter.
- Undangan/kode join **dibuat oleh akun dokter**; bukan assignment sepihak oleh asisten.
- [USUL TEKNIS] Invite ditautkan ke dokter serta cabang, memiliki status `pending/accepted/expired/revoked`, masa berlaku, dan batas pemakaian, disimpan dalam bentuk aman (token yang disimpan ter-hash).
- Asisten menerima undangan dari akunnya. Relasi baru berada pada status **perlu konfigurasi** sebelum beroperasi.
- **[DISEPAKATI] Pada pertama kali asisten di-assign ke dokter X, asisten wajib mengisi toleransi keterlambatan dan membuat atau mengonfigurasi jadwal praktik dokter tersebut.** Tidak boleh melewati langkah onboarding ini. Jika toleransi dan jadwal dokter X sudah diisi sebelumnya (oleh dokter atau asisten lain), asisten baru wajib **meninjau dan mengonfirmasi** nilai tersebut, dan boleh mengubahnya.
- **[DISEPAKATI Q42] Toleransi keterlambatan melekat pada dokter, bukan pada asisten.** Satu dokter hanya memiliki **satu nilai toleransi yang berlaku**. Contoh: asisten A mengisi 15 menit; bila asisten B menginginkan 30 menit, asisten B **mengubah** nilai 15 menjadi 30, dan nilai 30 itulah yang berlaku untuk semua pihak. Setiap perubahan dicatat (siapa, kapan, nilai lama/baru).
- Dokter tanpa asisten mengisi toleransi dan jadwal praktiknya sendiri saat mulai menggunakan sistem.
- Dokter maupun asisten dengan assignment aktif dapat mengubah jadwal/sesi secara manual; perubahan disimpan pada audit log.

### 4.4 Izin khusus edit data medis

1. Dokter menulis atau mengubah catatan medis terkait pelayanan yang menjadi kewenangannya. Perubahan langsung berlaku dan **selalu** menghasilkan audit trail.
2. Asisten dapat menyiapkan permintaan perubahan. Sistem menyimpan perubahan **sebagai draft/pending**, bukan langsung menimpa catatan aktif.
3. Dokter terkait melihat isi perubahan, data sebelumnya, pembuat, dan alasan; dokter memilih **setujui** atau **tolak**, dengan catatan bila perlu.
4. **Alternatif yang disetujui:** dokter dapat memberikan wewenang (delegasi) khusus kepada asisten untuk mengubah bidang klinis tertentu. Perubahan tetap dicatat, dikaitkan dengan pemberi delegasi, dan dibatasi ruang lingkupnya.
5. [USUL TEKNIS] Delegasi memuat dokter pemberi, asisten penerima, field/aksi yang boleh diedit, cakupan cabang, waktu berlaku dan status pencabutan. Delegasi tidak otomatis berlaku untuk dokter lain.
6. Semua operasi di sisi server diverifikasi ulang meskipun tombol UI tersembunyi.
7. **[DISEPAKATI v1.3, D-32]** Asisten dapat **mengajukan permintaan delegasi** kepada dokter yang punya assignment aktif dengannya: memilih field, cabang assignment, waktu berlaku (opsional), izin mengatur bagian yang terlihat pasien, dan alasan. Dokter mendapat notifikasi lalu **menyetujui apa adanya** (delegasi terbentuk) atau **menolak** dengan catatan. Semua langkah tercatat di audit.

## 5. Alur Pengguna Utama

### 5.1 Pasien baru: daftar akun online

1. Buka halaman Daftar.
2. Isi **nama lengkap**, **nomor HP**, dan **password** saja, lalu **mencentang persetujuan penyimpanan dan pemrosesan data** [DISEPAKATI Q58]. **Tidak meminta data medis/identitas tambahan saat awal mendaftar**. Tanpa centang persetujuan, akun tidak dibuat.
3. Sistem menormalisasi nomor HP dan memeriksa duplikasi akun; tidak menjalankan verifikasi nomor HP/OTP pada proses registrasi [DISEPAKATI Q41].
4. Akun dibuat, pasien dapat login menggunakan **nomor HP + password**.
5. Pasien dapat melengkapi profil tambahan sesudah akun dibuat; kolom tambahan tidak menjadi penghalang untuk melihat jadwal/booking, kecuali ada kebutuhan keselamatan/layanan yang sah dan ditetapkan kemudian.
6. [KEAMANAN] Karena tidak ada verifikasi nomor, kepemilikan nomor HP **belum terbukti**; tindakan berisiko tinggi perlu kontrol terpisah.
7. Saat akun dibuat, sistem otomatis membuat **profil pasien pertama** (pemilik akun) beserta **Nomor Rekam Medis**.

### 5.1A Akun keluarga [DISEPAKATI Q48]

Satu nomor HP dapat dipakai untuk mendaftarkan lebih dari satu orang, misalnya seorang ibu mendaftarkan dirinya dan anak-anaknya.

- **Akun** = identitas login (nomor HP + password). Satu nomor HP tetap hanya untuk satu akun login.
- **Pasien** = orang yang diperiksa. Satu akun dapat memiliki **beberapa pasien** (pemilik akun + anggota keluarga).
- Setiap pasien memiliki **Nomor Rekam Medis, riwayat kunjungan, catatan medis, odontogram, dan tindak lanjut sendiri**; data antarpasien tidak tercampur.
- Pemilik akun dapat menambah anggota keluarga (minimal nama lengkap; data identitas lain opsional) dan memilih **untuk siapa** pendaftaran dibuat.
- Semua informasi anggota keluarga (jadwal, nomor antrean, status, notifikasi, ringkasan pemeriksaan yang diizinkan) **ter-share dan tampil di akun tersebut**.
- Asisten dokter juga dapat menambahkan anggota keluarga ke akun yang sudah ada saat pendaftaran langsung.
- Aturan "satu pendaftaran aktif per sesi" berlaku **per pasien**, bukan per akun; ibu dan anak boleh terdaftar pada sesi yang sama.
- **[DISEPAKATI Q62]** Anggota keluarga (mis. anak yang sudah dewasa) dapat **pindah ke akun sendiri beserta seluruh riwayatnya** (booking, kunjungan, catatan medis, odontogram, lampiran, tindak lanjut). Pemindahan dilakukan melalui asisten dokter/dokter atau Superadmin; **No. RM tidak berubah**; akun asal tidak lagi dapat melihat data pasien tersebut setelah dipindah; seluruh proses tercatat di audit.

### 5.2 Pendaftaran pasien datang langsung

1. Asisten dokter, admin klinik (cabangnya), dan superadmin berwenang membuka form pendaftaran walk-in; **dokter tidak** [D-266].
2. Cari pasien melalui nomor HP atau identitas yang sudah tersedia; jangan mengubah password akun lama hanya karena pasien melakukan kunjungan baru.
3. Bila pasien belum punya akun, petugas bisa memilih:
   - **Buat akun sekaligus:** isi nama lengkap dan nomor HP, sistem menetapkan password sementara **`12345678`**, menandai `must_change_password=true`, kemudian membuat booking.
   - **Booking tanpa akun:** catat identitas minimal kunjungan (nama dan nomor HP) sebagai pasien offline, buat booking, akun dapat dibuat/dihubungkan kemudian dengan pemeriksaan identitas.
   - **Tambah ke akun keluarga yang sudah ada:** bila nomor HP sudah terdaftar milik anggota keluarganya, petugas menambahkan pasien baru ke akun tersebut tanpa mengubah password akun.
4. Pilih dokter, cabang, tanggal, sesi, dan lihat kuota. Semua booking online/offline memakai kapasitas dan urutan antrean yang **sama**.
   - **Jika kuota sesi penuh [DISEPAKATI Q52]:** pasien tetap dilayani dalam arti **tidak ditolak begitu saja**, tetapi tidak dimasukkan melebihi kuota. Petugas melihat daftar sesi lain yang masih tersedia dan **menawarkan/mendaftarkan pasien ke sesi tersebut**.
   - **[DISEPAKATI Q61]** Pendaftaran yang dibuat langsung oleh asisten dokter dianggap **langsung disetujui**, karena dibuat oleh pihak yang berwenang menyetujui.
5. Saat pemilik akun sementara login pertama kali, **wajib ganti password sebelum mengakses fitur lain** [DISEPAKATI Q53]. Risiko password bersama tetap dicatat pada bagian 12.2 dan 16.1.
6. Jika belum ada koneksi akun, laporan tetap memasukkan kunjungan; penggabungan ke akun nanti harus memakai proses aman, bukan percaya nomor HP semata.

### 5.3 Pasien mendaftar ke sesi dokter

```mermaid
flowchart TD
    A[Pasien login atau dibantu petugas] --> A2[Pilih pasien: diri sendiri atau anggota keluarga]
    A2 --> B[Pilih cabang, dokter, tanggal dan sesi hingga 12 bulan ke depan]
    B --> C{Pasien ini sudah punya pendaftaran aktif di sesi ini?}
    C -- Ya --> D[Tolak booking ganda]
    C -- Tidak --> E{Sesi belum selesai dan kuota tersedia?}
    E -- Tidak --> F[Tolak dan tampilkan alasan / sesi lain]
    E -- Ya --> G[Transaksi booking: kuota langsung dipesan]
    G --> H[Status Menunggu Persetujuan]
    H --> K{Asisten dokter/dokter memutuskan}
    K -- Setujui --> L[Status Terdaftar + nomor antrean]
    K -- Tolak --> M[Status Ditolak, kuota kembali, pasien diberi tahu]
    K -- Sampai sesi selesai belum diputuskan --> N[Otomatis dibatalkan, kuota kembali, pasien diberi tahu]
    L --> I[Dashboard petugas dan akun pasien diperbarui]
```

- **[DISEPAKATI Q49]** Pasien boleh mendaftar di **banyak jadwal sekaligus** (berbeda sesi/dokter/tanggal). Setiap pendaftaran **wajib disetujui** asisten dokter/dokter sebelum menjadi pendaftaran yang pasti.
- **[DISEPAKATI Q50]** Selama berstatus **Menunggu Persetujuan**, pendaftaran **sudah memakai kuota**, sehingga sisa kuota yang terlihat pasien lain akurat. Jika ditolak atau dibatalkan, kuota kembali.
- **[DISEPAKATI Q51]** Jika sesi sudah dimulai dan pendaftaran masih menunggu persetujuan, asisten dokter/dokter **masih dapat menyetujuinya selama sesi berjalan**. Jika sampai **sesi selesai** belum diputuskan, pendaftaran **otomatis dibatalkan** dan pasien mendapat notifikasi. Dashboard petugas menampilkan **pengingat** pendaftaran yang belum diputuskan.
- **[DISEPAKATI Q47]** Pendaftaran online **tidak ditutup** selama kuota masih ada, termasuk ketika sesi sedang berjalan; pendaftaran baru ditolak setelah sesi selesai/ditutup.
- **[DISEPAKATI Q46]** Pasien dapat mendaftar untuk sesi hingga **12 bulan ke depan**.
- **[DISEPAKATI Q61]** Nomor antrean diberikan saat pendaftaran **disetujui**, mengikuti urutan persetujuan, agar nomor tidak bolong karena pendaftaran yang ditolak. Asisten dokter/dokter tetap boleh mengatur ulang urutan dan sistem menyimpan alasan serta riwayat perubahan.
- Validasi kuota dan pendaftaran ganda dilakukan **di database dalam satu transaksi atomik**, bukan hanya menonaktifkan tombol pada UI.
- Konfirmasi tidak menjanjikan jam mulai pemeriksaan yang pasti, melainkan sesi, status persetujuan, nomor antrean, dan status terkini.

### 5.4 Pasien membatalkan atau mengubah jadwal

- **Batalkan sendiri:** berlaku sampai **1 jam sebelum sesi dimulai**. Sesudah cutoff sistem menolak pembatalan mandiri dan menyarankan menghubungi asisten.
- Pembatalan yang berhasil melepaskan satu unit kapasitas dan mengubah status booking menjadi dibatalkan.
- **[DISEPAKATI Q61]** Pendaftaran yang masih **Menunggu Persetujuan** dapat ditarik/dibatalkan pasien kapan saja sebelum sesi selesai, karena belum menjadi pendaftaran pasti.
- **Ubah jadwal:** pasien memilih sesi baru dengan kuota tersedia; sistem harus menghindari kehilangan booking lama jika sesi baru ternyata penuh. [USUL TEKNIS] Pakai transaksi atomik untuk pemindahan sesi. **[DISEPAKATI Q61]** Karena setiap pendaftaran perlu persetujuan, booking baru berstatus Menunggu Persetujuan dan **booking lama tetap berlaku sampai booking baru disetujui**; bila booking baru ditolak, booking lama tidak hilang.
- Asisten dapat mengubah/membatalkan jadwal dalam situasi khusus sesuai permission, wajib mengisi alasan dan menghasilkan audit log.
- [TERBUKA] Cutoff untuk reschedule mandiri disarankan sama dengan pembatalan (1 jam) tetapi belum diputuskan secara eksplisit; perlu dikunci sebelum fitur reschedule dipublikasikan. [sementara DL-45 (D-10): batas reschedule mandiri = batas pembatalan mandiri 60 menit sebelum sesi, ditandai "aturan sementara" di UI. OQ-05 tetap terbuka.]

### 5.5 Antrean, check-in, dan no-show

```mermaid
flowchart TD
    A[Terdaftar / disetujui] --> B[Check-in ketika hadir]
    B --> C[Menunggu]
    C --> D[Sedang diperiksa]
    D --> E[Selesai]
    A --> F{Sesi sudah mulai dan belum check-in melewati toleransi dokter?}
    F -- Ya --> G[Status otomatis: Terlambat]
    G --> R[Sistem menampilkan rekomendasi: tandai Tidak Hadir?]
    R -- Petugas setuju --> H[Tidak hadir]
    R -- Pasien datang --> B
    A -- Petugas override kapan saja --> H
    G -- Petugas override kapan saja --> H
    A --> J[Dibatalkan sesuai aturan]
    C --> J
```

- **[DISEPAKATI Q43] Definisi terlambat:** pasien dianggap **Terlambat** apabila **sesinya sudah berjalan** tetapi pasien **belum di-check-in** oleh asisten dokter/dokter setelah melewati **toleransi keterlambatan milik dokter** tersebut. Contoh: sesi mulai 08.00, toleransi dokter 15 menit; pukul 08.15 pasien belum check-in maka status berubah menjadi Terlambat.
- **[DISEPAKATI Q43]** Untuk pendaftaran yang **disetujui ketika sesi sudah berjalan**, toleransi dihitung **sejak waktu persetujuan**, bukan sejak awal sesi.
- **[DISEPAKATI Q44] Tidak hadir bukan status otomatis.** Setelah batas toleransi terlewati, sistem hanya **memberi rekomendasi** kepada asisten dokter/dokter (mis. *"Pasien no. 3 sudah lewat 15 menit. Tandai Tidak Hadir?"*). Keputusan akhir tetap pada asisten dokter/dokter.
- **[DISEPAKATI Q44]** Asisten dokter/dokter dapat **langsung menandai Tidak Hadir kapan saja (override)** dan melanjutkan memanggil pasien berikutnya. [lihat D-152 butir 2: asal registered/late/waiting]
- Antrean berikutnya dapat dipanggil apabila pasien sebelumnya belum hadir; sistem **tidak** menunggu pasien terlambat/tidak hadir.
- Jika pasien terlambat datang, asisten bisa memasukkannya kembali ke posisi antrean yang tersedia, tanpa memutus pelayanan pasien lain.
- Status **nomor antrean sedang dilayani** tampil untuk pasien dan diperbarui tanpa reload halaman.

### 5.6 Pemeriksaan, catatan medis, dan tindak lanjut

1. Setelah pasien sedang/selesai diperiksa, dokter membuka kunjungan terkait.
2. Isi field klinis seperlunya (mis. keluhan, pemeriksaan, diagnosis, tindakan, resep/obat, catatan, rekomendasi, tanggal kontrol); **tidak semua field wajib**.
3. Isi **odontogram** bila diperlukan: klik gigi pada gambar susunan gigi, pilih kondisi dan permukaan gigi (rincian di bagian 6.6A).
4. Dokter/asisten berwenang dapat mengunggah beberapa berkas pendukung secara privat.
5. Dokter mengatur bagian catatan dan lampiran yang tampil di portal pasien; default ditetapkan pada bagian 6.
6. Asisten yang tidak memiliki delegasi membuat **request perubahan** untuk persetujuan dokter; sebelum disetujui data utama tetap tidak berubah.
7. Pasien melihat informasi yang diizinkan, rekomendasi, serta jadwal kontrol; pengingat tampil **di website**, bukan WhatsApp/SMS/email untuk pilot.

### 5.7 Pemulihan password via WhatsApp

1. Pasien memilih Lupa Password dan memasukkan nomor HP terdaftar.
2. Laravel menerbitkan OTP dengan masa berlaku **5 menit**, menyimpan **hash OTP** dan membatasi permintaan.
3. Laravel Queue mengirim pekerjaan ke service internal **Node.js + Baileys** untuk pengiriman melalui WhatsApp.
4. Pasien memasukkan kode; maksimal **5 percobaan** per OTP, jeda kirim ulang minimal **60 detik**.
5. Jika kegagalan sementara, ulangi pengiriman secara terbatas (maksimal **2 retry otomatis**). Jika WhatsApp logout/disconnected, beri status layanan dan lakukan perbaikan koneksi/QR oleh petugas berwenang.
6. Jika tidak berhasil, pasien **menghubungi asisten klinik**; asisten menjalankan pemeriksaan identitas sebelum membantu reset. Tidak ada jalur bypass OTP tanpa verifikasi identitas alternatif.
7. Jangan memberi respons yang membocorkan apakah nomor HP terdaftar; gunakan respons netral dan rate limit.

**Penting:** penggunaan Baileys hanya untuk OTP pemulihan akun pada pilot, bukan notifikasi pemeriksaan. Integrasi ini memakai WhatsApp Web yang tidak resmi; stabilitas dan risiko akun WhatsApp harus diperhitungkan.

---
## 6. Kebutuhan Fungsional Terperinci

Bagian ini menggunakan kode requirement agar setiap modul dapat diturunkan menjadi tiket implementasi dan test case. Kriteria penerimaan berlaku pada server **dan** UI, kecuali disebut hanya salah satunya. Hak akses dan pembatasan doctor/cabang selalu berlaku sekalipun tidak diulang pada setiap baris.

### 6.1 Akun, registrasi, dan autentikasi (AUTH)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| AUTH-01 | Pasien dapat registrasi dengan **nama lengkap, nomor HP, password**; field tambahan ditunda ke profil. | Ketiga data valid menghasilkan satu akun; tidak meminta alamat/tanggal lahir saat awal. |
| AUTH-02 | Login memakai **nomor HP + password**, bukan email. | Kredensial benar mengembalikan sesi login; salah menghasilkan pesan aman. |
| AUTH-03 | Nomor HP distandarkan (mis. format nomor Indonesia) dan unik untuk akun login yang aktif. [diubah DL-20: nomor HP unik untuk semua akun, termasuk nonaktif; Superadmin mengganti nomor akun nonaktif lewat fitur M10, D-237 butir 2] | Variasi penulisan nomor yang sama tidak membuat dua akun login. |
| AUTH-04 | Registrasi mandiri **tidak memerlukan OTP/verifikasi HP**. | Tidak ada layar OTP pada registrasi; status kepemilikan nomor tidak dianggap terverifikasi. |
| AUTH-05 | Setelah registrasi, pasien dapat menambah informasi profil dan kontak lain secara opsional. | Penyimpanan profil tidak memengaruhi booking yang sudah ada. |
| AUTH-06 | Akun pasien yang dibuat oleh petugas berwenang menerima password sementara **`12345678`**. | Akun berstatus `must_change_password=true` dan password tersimpan sebagai hash. |
| AUTH-07 | Pada login pertama akun sementara, penggantian password wajib dilakukan. | Endpoint profil/booking/rekam medis tidak dapat diakses selama status wajib ganti aktif. |
| AUTH-08 | Petugas boleh memilih **buat akun dan booking** atau **booking offline tanpa akun**. | Kedua jalur membuat booking terhitung di kapasitas dan laporan yang sama. |
| AUTH-09 | Jika pasien telah punya akun, staf dapat menautkan kunjungan secara sah tanpa mereset password lama. | Booking baru tidak mengubah credential akun yang ada. |
| AUTH-10 | Lupa password melalui OTP WhatsApp atau bantuan asisten bila OTP gagal. | Alur dapat selesai melalui verifikasi OTP; jalur petugas meminta pemeriksaan identitas dan menghasilkan log. |
| AUTH-11 | OTP kadaluarsa 5 menit, maks. 5 kesalahan, jeda resend >=60 detik, maksimal 2 retry otomatis atas kegagalan sementara. | OTP kedaluwarsa/gagal batas percobaan ditolak; tidak ada pengiriman tak terbatas. |
| AUTH-12 | Profil pasien tidak boleh digabungkan otomatis hanya berdasarkan kesamaan nomor HP yang belum diverifikasi. | Merge/claim akun memerlukan proses validasi dan dicatat di audit. |
| AUTH-13 | Logout, manajemen sesi, dan pembatasan percobaan login harus tersedia. | Sesi keluar tidak dapat digunakan ulang; brute force diperlambat/ditolak. |
| AUTH-14 | Perubahan nomor HP atau reset password adalah aksi sensitif. | Wajib pemeriksaan identitas/otorisasi yang lebih kuat dari sekadar mengetahui nomor HP. |
| AUTH-15 | Registrasi mewajibkan **centang persetujuan penyimpanan dan pemrosesan data** beserta tautan pemberitahuan privasi [Q58]. | Tanpa centang, akun tidak dibuat; waktu, versi teks persetujuan, dan akun tercatat. Untuk akun yang dibuat petugas, persetujuan dicatat saat pasien pertama login/ganti password. Teks persetujuan dikelola Superadmin dan berversi (OPS-09, draf pada 12.7). |
| AUTH-16 | **Akun keluarga:** satu akun dapat memiliki beberapa profil pasien [Q48]. | Pemilik akun dapat menambah, melihat, dan mendaftarkan anggota keluarga; satu nomor HP tetap satu akun login. |
| AUTH-17 | Setiap profil pasien memperoleh **Nomor Rekam Medis** otomatis (format pada bagian 6.6B). | Nomor unik, tidak berubah, terbentuk untuk pasien online maupun offline. |
| AUTH-18 | Data identitas (NIK, tanggal lahir, jenis kelamin, alamat, dsb.) **opsional** dan dapat dilengkapi kapan saja oleh pasien/pemilik akun atau dibantu asisten dokter/dokter [Q56]. | Booking tetap bisa dilakukan tanpa data tersebut; perubahan oleh petugas tercatat di audit. |
| AUTH-19 | Anggota keluarga dapat **dipindahkan ke akun sendiri** (akun baru atau akun yang sudah ada) beserta seluruh riwayatnya [Q62]. | No. RM dan riwayat tetap utuh; akun lama kehilangan akses ke pasien tersebut; akun baru melihat seluruh riwayat; tercatat di audit. |

### 6.2 Role, permission, pengguna, dan organisasi (ACCESS)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| ACCESS-01 | Gunakan **Spatie Laravel Permission** untuk role/permission. | Seeder menciptakan role inti dan permission; server memblokir aksi tanpa izin. |
| ACCESS-02 | Superadmin di-seed saat inisialisasi; Admin opsional. | Tersedia jalur bootstrap superadmin; tidak bergantung pada user Admin. |
| ACCESS-03 | Dokter dapat membuat kode join atau mengundang asisten. | Hanya dokter/role berwenang dapat membuat invite dan melihat statusnya. |
| ACCESS-04 | Assignment dokter-asisten bersifat **many-to-many**. | Satu dokter dapat memiliki banyak asisten dan sebaliknya tanpa duplikasi assignment aktif. |
| ACCESS-05 | Saat assignment pertama ke dokter, asisten **wajib mengisi (atau meninjau dan mengonfirmasi) toleransi keterlambatan dokter** dan **konfigurasi jadwal praktik**. | Tidak dapat menyelesaikan onboarding assignment bila salah satu belum lengkap/terkonfirmasi. |
| ACCESS-06 | Dokter dapat mencabut akses asisten. | Asisten yang dicabut segera kehilangan akses terhadap data/aksi baru milik dokter tersebut. |
| ACCESS-07 | Akses dibatasi menurut dokter, cabang, kepemilikan pasien, dan tindakan klinis. | Mengubah ID pada URL/API tidak dapat membuka data di luar scope. |
| ACCESS-08 | Superadmin dapat mengelola akun, izin, cabang, konfigurasi, dan audit. | Setiap perubahan privilege dilog, dan akses konten klinis memerlukan kebijakan khusus. [diubah D-242 butir 3, D-244 butir 2: Admin cabang mengelola cabangnya (nama/alamat), praktik dokter di cabangnya, akun dokter/asisten di cabangnya (reset password, nonaktif/aktifkan), dan melihat audit cabangnya; membuat cabang/akun/dokter, ubah role/izin, dan konfigurasi tetap Superadmin] |
| ACCESS-09 | Hak Admin dapat dikonfigurasi apabila role diaktifkan. | Tidak ada akses otomatis hanya karena label Admin; izin aktual menentukan tindakan. [diubah D-242: izin aktual Admin = paket izin role `admin` + cabang yang ditetapkan Superadmin; Admin tanpa cabang tidak berwenang apa pun] |
| ACCESS-10 | Dokter dapat mendelegasikan aksi edit medis secara terbatas kepada asisten terkait. | Delegasi hanya berlaku untuk bidang, waktu, dokter, dan cabang yang ditentukan. |
| ACCESS-11 | Dokter tanpa asisten dapat menjalankan seluruh fungsi operasional asisten untuk praktiknya sendiri [Q60], **kecuali** pendaftaran walk-in dan pengubahan jadwal janji pasien oleh staf, yang dijalankan asisten dokter atau admin klinik [D-266]. [TERBUKA OQ-49: perluasan pengecualian ke tugas operasional dokter lain belum diputuskan.] | Dokter tanpa assignment asisten tetap bisa mengatur jadwal, toleransi, persetujuan pendaftaran, check-in, dan antrean. |
| ACCESS-12 | Dokter boleh melihat riwayat kunjungan dan catatan medis pasien yang ditangani **dokter lain** [Q54]. | Dokter dapat membuka riwayat lintas dokter; mengedit catatan milik kunjungan dokter lain tetap tidak diizinkan; akses tercatat di audit. |

### 6.3 Klinik, cabang, dokter, dan jadwal (SCHED)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| SCHED-01 | Sistem memiliki satu entitas klinik dengan banyak cabang potensial sejak awal. | Semua jadwal, sesi, dan laporan dapat ditautkan ke `branch_id`. |
| SCHED-02 | Banyak dokter dapat aktif dan ditambahkan kapan saja. | Menambah dokter tidak memerlukan perubahan skema database maupun kode aplikasi. |
| SCHED-03 | Dokter/asisten terotorisasi membuat jadwal praktik rutin berdasarkan hari dan jam. | Jadwal berulang menghasilkan calon sesi sesuai aturan yang dipilih. |
| SCHED-04 | Dokter/asisten dapat menambahkan jadwal khusus serta pengecualian/libur. | Sesi baru tidak dibuat pada hari pengecualian yang diblokir. |
| SCHED-05 | Sistem dapat **membuat sesi otomatis** berdasarkan jadwal praktik dan durasi sesi yang dikonfigurasi, hingga **12 bulan ke depan** [Q46]. | Sesi mempunyai dokter, cabang, awal/akhir, dan kapasitas tersimpan; sesi tersedia untuk dipesan hingga 12 bulan ke depan. |
| SCHED-06 | Dokter/asisten dapat mengubah sesi **secara manual** (jam, kuota, status) dengan izin. | Perubahan tervalidasi, dicatat, dan tercermin pada jadwal pasien. |
| SCHED-07 | Kapasitas default **5 pasien per sesi** namun dapat diubah per sesi, termasuk nilai berbeda antardokter. | Sesi baru memakai default yang berlaku; sesi khusus dapat memakai kapasitas lain. |
| SCHED-08 | Sisa kuota dihitung dari kapasitas dikurangi booking yang masih menggunakan kapasitas. | Pembatalan sah meningkatkan sisa kuota tepat satu kali. |
| SCHED-09 | Perubahan kuota tidak boleh membuat data tidak konsisten. | Jika kuota baru kurang dari booking aktif, sistem menolak atau menjalankan kebijakan penanganan yang disetujui, tanpa menghapus pasien diam-diam. |
| SCHED-10 | Konflik jadwal dokter/cabang terdeteksi. | Sesi tumpang tindih untuk dokter yang sama diperingatkan atau ditolak sesuai aturan; tidak membuat antrean ganda tak disengaja. |
| SCHED-11 | Jadwal dokter dapat dinonaktifkan sementara tanpa menghilangkan riwayat. | Jadwal historis tetap dapat dipakai laporan/audit; sesi mendatang tidak diterbitkan lagi. |
| SCHED-12 | Perubahan jadwal yang telah memiliki pasien harus ditangani eksplisit. | Sistem menampilkan daftar booking terdampak dan menghasilkan notifikasi dalam website; bukan pemindahan diam-diam. |
| SCHED-13 | **Durasi sesi** dan jumlah pasien per sesi diatur oleh asisten dokter/dokter [Q45]. | Tidak ada durasi sesi yang dikunci di kode; nilai tervalidasi (bilangan positif). |
| SCHED-14 | **Toleransi keterlambatan disimpan per dokter** (satu nilai berlaku) dan dapat diubah asisten dokter/dokter yang berwenang [Q42]. | Mengubah nilai menggantikan nilai lama untuk semua pihak; riwayat perubahan tersimpan. |

### 6.4 Pendaftaran, kuota, dan pembatalan (BOOK)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| BOOK-01 | Pasien/petugas dapat melihat dokter, cabang, tanggal, sesi, dan kuota tersedia. | Slot penuh ditandai dan tidak dapat dipesan melalui jalur biasa. |
| BOOK-02 | Booking online dan offline menggunakan satu mekanisme reservasi. | Semua pendaftaran menggunakan tabel, aturan kuota, dan dashboard sama. |
| BOOK-03 | Maksimal **1 pendaftaran aktif per pasien per sesi** (dihitung per profil pasien, bukan per akun). Pendaftaran Menunggu Persetujuan termasuk "aktif". | Upaya kedua untuk pasien yang sama ditolak, termasuk dua request paralel; anggota keluarga lain dalam akun yang sama tetap boleh mendaftar di sesi itu. |
| BOOK-04 | Sistem tidak boleh menerima pendaftaran di atas kapasitas pada seluruh jalur. | Booking pasien ke-(kapasitas+1) gagal tanpa menambah jumlah aktif. |
| BOOK-05 | Nomor antrean awal diberikan secara otomatis. | Dua booking yang berhasil tidak memperoleh nomor antrean identik pada sesi sama. |
| BOOK-06 | Konfirmasi booking menyimpan nomor referensi, dokter, lokasi, sesi, dan antrean. | Pasien dan staf dapat menemukan kembali bukti pendaftaran. |
| BOOK-07 | Pasien bisa membatalkan sendiri maksimal sampai **1 jam sebelum mulai sesi**. | Tepat di batas cutoff diperbolehkan; setelah cutoff ditolak. |
| BOOK-08 | Pembatalan berhasil mengembalikan kapasitas. | Pembatalan berulang tidak mengembalikan kuota dua kali. |
| BOOK-09 | Pasien dapat menjadwal ulang bila target sesi tersedia dan sesuai aturan. | Tidak ada duplikasi aktif/overbooking ketika pindah sesi. |
| BOOK-10 | Staf berizin boleh override pembatalan/perubahan dalam kasus khusus. | Harus mengisi alasan; rekam perubahan dan pengambil keputusan. |
| BOOK-11 | Jika booking gagal karena kompetisi kuota, pasien memperoleh alasan yang jelas. | Tidak tampil status berhasil bila transaksi dibatalkan server. |
| BOOK-12 | Pendaftaran online **tetap dibuka selama kuota tersedia**, termasuk saat sesi sedang berjalan; setelah sesi selesai/ditutup tidak menerima booking baru [Q47]. | Validasi dilakukan pada backend. |
| BOOK-13 | Pasien boleh mendaftar di **banyak jadwal sekaligus** [Q49]. | Tidak ada batas jumlah pendaftaran lintas sesi; tetap berlaku BOOK-03. |
| BOOK-14 | Setiap pendaftaran oleh pasien berstatus **Menunggu Persetujuan** dan wajib disetujui/ditolak asisten dokter/dokter [Q49]. | Pasien melihat status persetujuan; nomor antrean diberikan setelah disetujui; penolakan dapat disertai alasan. |
| BOOK-15 | Pendaftaran Menunggu Persetujuan **sudah memakai kuota** [Q50]. | Sisa kuota berkurang saat pengajuan; bertambah kembali tepat satu kali bila ditolak/dibatalkan. |
| BOOK-16 | Pendaftaran yang belum diputuskan saat sesi dimulai **masih dapat disetujui selama sesi berjalan**; bila sampai sesi selesai belum diputuskan, **otomatis dibatalkan** dan pasien diberi notifikasi [Q51]. | Tugas terjadwal membatalkan pendaftaran yang masih menunggu pada akhir sesi; tercatat di log. |
| BOOK-17 | Dashboard petugas menampilkan **pengingat** pendaftaran yang belum diputuskan, terutama untuk sesi hari ini/yang sedang berjalan. | Jumlah pendaftaran menunggu terlihat jelas tanpa membuka setiap sesi. |
| BOOK-18 | Pasien datang langsung saat kuota penuh **tidak dimasukkan melebihi kuota**; petugas ditunjukkan sesi lain yang masih tersedia untuk ditawarkan [Q52]. | Form walk-in menampilkan alternatif sesi terdekat dengan sisa kuota. |
| BOOK-19 | Pemilik akun memilih **untuk pasien mana** pendaftaran dibuat (diri sendiri atau anggota keluarga). | Booking tersimpan atas nama profil pasien yang dipilih. |

### 6.5 Antrean dan pelayanan (QUEUE)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| QUEUE-01 | Asisten dapat melihat antrean per dokter/cabang/sesi. | Urutan, nomor, status, waktu check-in dan pasien terkait tersedia sesuai izin. |
| QUEUE-02 | Asisten dapat mengubah urutan antrean dan mencatat alasan. | Urutan baru diterapkan konsisten; data asal dan perubahan disimpan. |
| QUEUE-03 | Pasien melihat nomor antreannya dan **nomor yang sedang dilayani**. | Tidak membocorkan identitas/rekam medis pasien lain. |
| QUEUE-04 | Mendukung status menunggu persetujuan, terdaftar, check-in/menunggu, sedang diperiksa, selesai, terlambat, tidak hadir, ditolak, dibatalkan. | Setiap transisi memvalidasi state sebelumnya; transisi ilegal ditolak. |
| QUEUE-05 | Asisten dokter/dokter dapat mengubah status secara manual, termasuk **menandai Tidak Hadir kapan saja** [Q44]. [diubah D-152 butir 2: "kapan saja" = tanpa menunggu toleransi; asal status yang boleh ditandai Tidak Hadir: registered, late, waiting. Pendaftaran in_service dan completed tidak dapat ditandai Tidak Hadir.] | Perubahan langsung memengaruhi tampilan terotorisasi dan tercatat di log. |
| QUEUE-06 | Sistem memberi status **Terlambat otomatis** bila sesi sudah berjalan dan pasien belum check-in melewati toleransi dokter (untuk booking yang disetujui saat sesi berjalan: sejak waktu persetujuan) [Q42, Q43]. | Batas waktu diambil dari pengaturan dokter, tidak dikodekan tetap; tugas penilaian terjadwal dapat diuji. |
| QUEUE-12 | Setelah status Terlambat, sistem **merekomendasikan** penandaan Tidak Hadir, tetapi **tidak mengubahnya otomatis** [Q44]. | Rekomendasi tampil di dashboard antrean; status Tidak Hadir hanya berubah setelah dikonfirmasi petugas. |
| QUEUE-07 | Pasien yang tidak hadir tidak memblokir pemanggilan berikutnya. | Asisten dapat lanjut memanggil pasien eligible berikutnya. |
| QUEUE-08 | Asisten dapat mengembalikan pasien terlambat ke antrean jika masih bisa dilayani. | Pasien mendapat posisi baru sesuai keputusan asisten; tidak menggantikan pemeriksaan yang sedang berjalan. |
| QUEUE-09 | Status terpilih di-refresh tanpa reload halaman. | Polling 2 detik untuk nomor sedang dilayani, status aktif, dan kuota. |
| QUEUE-10 | Aktivitas check-in, panggil, mulai, selesai, skip, dan restore terekam. | Log mencatat waktu, aktor, pasien terkait, dan perubahan state. |
| QUEUE-11 | Sistem dapat menangani perubahan status akibat pembatalan/perubahan sesi. | Booking dibatalkan tidak dipanggil dan tidak dihitung antrean aktif. |

### 6.6 Rekam pemeriksaan, follow-up, dan persetujuan perubahan (MED)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| MED-01 | Setiap kunjungan yang terjadi dapat memiliki catatan klinis. | Catatan ditautkan ke pasien, dokter, cabang, booking/kunjungan, waktu. |
| MED-02 | Form menyediakan keluhan, hasil pemeriksaan, diagnosis, tindakan, obat/resep, ringkasan, rekomendasi, dan tanggal kontrol. | Field tertentu boleh kosong; form tidak memaksa seluruh komponen terisi. |
| MED-03 | Dokter berwenang menulis/mengedit catatan langsung. | Versi lama dan baru serta identitas dokter tercatat. |
| MED-04 | Asisten tanpa delegasi dapat mengajukan perubahan, bukan menimpa catatan. | Status request `pending`; catatan aktif tidak berubah. |
| MED-05 | Dokter dapat menyetujui/menolak request asisten. | Persetujuan menerapkan perubahan sekali; penolakan menjaga data aktif. |
| MED-06 | Asisten dengan delegasi yang berlaku bisa mengubah hanya bidang yang didelegasikan. | Ubah field di luar delegasi ditolak; perubahan selalu dilog. |
| MED-07 | Kontrol lanjutan dapat dicatat dan ditampilkan pada akun pasien. | Saran dan tanggal kontrol yang diizinkan tersedia di riwayat pasien. |
| MED-08 | Visibilitas bagian catatan dan file pasien dapat diatur dokter serta asisten dengan izin relevan. | Portal pasien menampilkan hanya bagian yang ditandai dapat dilihat. |
| MED-09 | Catatan internal tenaga medis dipisah dari ringkasan pasien. | Catatan internal tidak pernah dikirim melalui respons API pasien. |
| MED-10 | Tindak lanjut dapat diperbarui sesuai keputusan dokter/delegasi. | Riwayat versi, pengubah, dan waktu tersedia. |
| MED-11 | Riwayat kunjungan tersusun per pasien, dokter, dan tanggal. | Pemilik akun hanya mengakses pasien dalam akunnya; dokter dapat melihat riwayat lintas dokter (ACCESS-12); asisten hanya pasien dalam scope. |
| MED-12 | Akses informasi pasien mempertimbangkan hak pasien menurut regulasi, bukan sekadar toggle UI. | Tersedia proses yang sah bila pasien meminta informasi yang tidak ditampilkan portal. |

**Default visibilitas portal pasien [DISEPAKATI Q34]:**

| Elemen | Default di portal pasien | Catatan |
|---|---|---|
| Tanggal pemeriksaan | Terlihat | Dari kunjungan terkait |
| Nama dokter | Terlihat | Untuk kunjungan pasien tersebut |
| Ringkasan pemeriksaan | Terlihat | Konten ringkasan yang siap dibagikan |
| Rekomendasi perawatan | Terlihat | Termasuk saran tindak lanjut |
| Jadwal kontrol berikutnya | Terlihat | Jika telah diisi |
| Diagnosis detail | Tersembunyi | Dokter/asisten berizin dapat mengubah visibilitas; hak akses pasien tetap mengikuti hukum |
| Keluhan, hasil pemeriksaan, tindakan, obat/resep | Tersembunyi | Tidak disebut pada keputusan Q34; bawaan tersembunyi mengikuti DL-26 (D-10). Dokter/asisten berizin dapat mengubah visibilitas |
| Odontogram | Tersembunyi | Dokter dapat memilih untuk menampilkannya ke pasien [DISEPAKATI Q61] |
| Catatan internal dokter | Tersembunyi | Khusus operasional/klinis internal |
| Lampiran medis | Tersembunyi | Dapat dibuka per berkas dengan izin |

### 6.6A Odontogram (ODONTO) [DISEPAKATI Q55; daftar kondisi disetujui Q63]

**Konsep:** gambar susunan gigi interaktif. Dokter cukup **mengklik gigi**, lalu memilih kondisi dan permukaan yang bermasalah.

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| ODONTO-01 | Penomoran gigi memakai standar **FDI (ISO 3950)**: gigi permanen **11-18, 21-28, 31-38, 41-48** (32 gigi) dan gigi susu **51-55, 61-65, 71-75, 81-85** (20 gigi). | **Jenis gigi** dapat dipilih **Permanen, Susu, atau Campuran** (Campuran menampilkan gigi permanen dan gigi susu; berguna untuk pasien anak dan masa gigi campuran) [D-253]. Saran otomatis dari umur pasien saat kunjungan: di bawah 6 tahun Susu, 6-12 tahun Campuran, 13 tahun ke atas Permanen; tanpa tanggal lahir tidak ada saran. Pilihan manual dokter disimpan per pasien dan menggantikan saran. Jenis gigi adalah bagian rekam medis: hanya dokter kunjungan, atau asisten dengan delegasi aktif yang mencakup `odontogram`, yang boleh memilihnya [D-258]. |
| ODONTO-02 | Setiap gigi dapat diberi **kondisi** dari daftar baku. | Daftar kondisi **disetujui klinik [Q63]**: Sehat/normal, Karies (berlubang), Tambalan, Tambalan sementara, Sisa akar, Gigi hilang, Dicabut (pada kunjungan ini), Mahkota/crown, Jembatan/bridge, Perawatan saluran akar, Gigi tiruan, Implan, Belum erupsi/impaksi, Goyang, Fraktur. Daftar dapat diubah melalui pengaturan tanpa mengubah kode. |
| ODONTO-03 | Kondisi dapat dicatat per **permukaan gigi**: Mesial, Distal, Oklusal/Insisal, Bukal/Labial, Lingual/Palatal. Permukaan tambahan [D-253]: **Akar**, **Servikal bukal/labial**, **Servikal lingual/palatal**, **Kelas 4 mesial**, dan **Kelas 4 distal** (kelas 4 hanya untuk gigi depan; pada gigi belakang ditolak). | Satu gigi dapat memiliki kondisi berbeda pada permukaan berbeda. |
| ODONTO-04 | Odontogram **melekat pada kunjungan**. Sistem menampilkan **kondisi gigi terakhir** pasien sebagai titik awal kunjungan berikutnya. | Riwayat perubahan gigi dapat dibandingkan antarkunjungan. |
| ODONTO-05 | Setiap isian gigi dapat diberi catatan singkat dan dikaitkan dengan tindakan pada kunjungan tersebut. | Catatan dan tindakan tersimpan bersama kunjungan. |
| ODONTO-06 | Hak edit mengikuti aturan catatan medis: dokter langsung; asisten melalui delegasi atau persetujuan dokter. | Perubahan odontogram tercatat di audit dengan versi lama/baru. |
| ODONTO-07 | Odontogram **tersembunyi** dari portal pasien secara default; dokter dapat menampilkannya. | Pasien hanya melihat odontogram yang ditandai terlihat. |
| ODONTO-08 | Tampilan odontogram dapat dipakai di desktop dan tablet; di ponsel minimal dapat dibaca. | Uji tampilan pada lebar layar desktop, tablet, dan ponsel. |
| ODONTO-09 | Odontogram dapat ikut dicetak/diekspor bersama ringkasan kunjungan untuk keperluan internal. | Hasil cetak sesuai data kunjungan dan izin akses. |
| ODONTO-10 | **Data periodontal** dicatat **per gigi per kunjungan** untuk enam situs probing (tiga di sisi bukal, tiga di sisi dalam: palatal pada rahang atas, lingual pada rahang bawah): kedalaman poket, resesi, perdarahan, plak, pus, dan karang gigi [D-253]. Penyimpanan baru menandai baris lama `superseded_at`, **tanpa hapus permanen**. Hak edit: dokter langsung; asisten hanya lewat delegasi yang mencakup `odontogram`. | Nilai tersimpan per kunjungan; riwayat lama tetap ada dan dapat ditelusuri; perubahan tercatat di audit. [TERBUKA OQ-45: jalur "Ajukan perubahan" data periodontal oleh asisten belum dibuat dan belum diputuskan.] |

### 6.6B Nomor Rekam Medis (No. RM) [DISEPAKATI Q55 - format diserahkan kepada rekomendasi tim]

| Aspek | Ketentuan |
|---|---|
| Format | **`RM-YYYY-NNNNN`**, contoh **`RM-2026-00001`** |
| Arti | `RM` = penanda rekam medis; `YYYY` = tahun pasien pertama kali dibuat di sistem; `NNNNN` = nomor urut 5 digit dalam tahun tersebut |
| Kapan dibuat | Otomatis saat profil pasien pertama kali dibuat: registrasi online, anggota keluarga baru, atau pasien offline/walk-in |
| Sifat | **Unik untuk seluruh klinik** (semua cabang), **tidak pernah berubah**, tidak dipakai ulang walaupun pasien tidak aktif |
| Batas | Hingga 99.999 pasien baru per tahun; bila terlampaui, digit urut bertambah otomatis tanpa mengubah nomor lama |
| Teknis [USUL TEKNIS] | Penomoran dibuat di dalam transaksi database dengan penguncian agar dua pasien tidak mendapat nomor yang sama |

**Nomor lain [USUL TEKNIS]:** nomor referensi pendaftaran memakai format **`BK-YYYYMMDD-NNNN`** (tanggal sesi + urut), sedangkan nomor antrean tetap angka sederhana per sesi (1, 2, 3, ...).

### 6.7 Lampiran medis (FILE)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| FILE-01 | Upload **JPG, JPEG, PNG, PDF**; maks. **10 MB/file**. | Tipe/ukuran lain ditolak server dengan pesan jelas. |
| FILE-02 | Satu kunjungan dapat memiliki banyak lampiran; upload tidak wajib. | Kunjungan dapat disimpan tanpa file; beberapa file ditautkan ke kunjungan. |
| FILE-03 | Dokter dan asisten berizin dapat mengunggah file. | Pengguna di luar scope atau tanpa izin menerima 403. |
| FILE-04 | File disimpan privat dan tidak dapat dibaca dari URL publik langsung. | Permintaan file selalu melalui otorisasi atau URL sementara aman. |
| FILE-05 | Visibilitas pasien dikontrol per file. | File tersembunyi tidak muncul dan tidak dapat diunduh pasien. |
| FILE-06 | Metadata file mencatat uploader, kunjungan, nama, ukuran, MIME, dan waktu. | Audit metadata tersedia ketika ditinjau. |
| FILE-07 | Penghapusan/penggantian berkas harus terdokumentasi. | Log dan riwayat memungkinkan menelusuri siapa mengubah lampiran. |
| FILE-08 | File berbahaya tidak boleh dieksekusi oleh server. | Validasi isi/MIME; ekstensi saja tidak dipercaya; berkas tidak disajikan sebagai skrip. |

### 6.8 Dashboard, laporan, dan ekspor (REPORT)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| REPORT-01 | Dashboard operasional menampilkan daftar sesi, antrean, dan rekap harian. | Rekap sesuai transaksi aktual, bukan cache usang tanpa indikator. |
| REPORT-02 | Laporan tersedia per **hari, minggu, dan bulan**. | Tanggal/rentang dapat dipilih; hasil konsisten antarrentang. |
| REPORT-03 | Filter berdasarkan cabang, dokter, tanggal, status dan sumber booking. | Scope akses diperiksa saat filter dan ekspor. |
| REPORT-04 | Metrik: terdaftar, selesai, dibatalkan, terlambat, tidak hadir. | Hasil dihitung dari definisi status yang sama dengan operasional. |
| REPORT-05 | Metrik: pasien baru, pasien kunjungan ulang, kunjungan per dokter dan per cabang. | Definisi kunjungan ulang konsisten dan terdokumentasi. |
| REPORT-06 | Tersedia ekspor **PDF, CSV, XLSX (Excel)**. | Angka dan filter ekspor cocok dengan tampilan laporan. |
| REPORT-07 | Analitik jenis tindakan terbanyak tersedia jika data tindakan sudah dicatat. | Tidak menghitung field kosong sebagai jenis tindakan; label "tidak ada data" bila kosong. |
| REPORT-08 | Asisten/dokter hanya melihat laporan scope kerja; Superadmin sesuai izin. | Filter URL tidak membuka data lintas scope. |
| REPORT-09 | Rekap harian mendukung target tampilan <=5 detik dan pekerjaan rekap <=30 menit. | Dibuktikan lewat uji performa serta pengamatan petugas pada pilot. |
| REPORT-10 | Ekspor data sensitif memiliki pembatasan kolom dan log unduhan. | Ekspor klinis tidak otomatis terbuka kepada pengguna laporan operasional. |

### 6.9 Notifikasi di website dan polling (LIVE)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| LIVE-01 | Menampilkan notifikasi di aplikasi terkait booking, **hasil persetujuan pendaftaran (disetujui/ditolak/otomatis batal)**, perubahan jadwal, status antrean, approval, dan kontrol; notifikasi anggota keluarga tampil di akun keluarga. | Notifikasi terlihat oleh penerima yang berhak setelah login. |
| LIVE-02 | **Polling 2 detik** pada bagian antrean aktif, nomor sedang dilayani, dan sisa kuota. | Hanya endpoint/komponen terkait dimuat ulang, **bukan satu halaman**. |
| LIVE-03 | **Polling sekitar 10 detik** pada data nonkritis yang perlu penyegaran berkala. | Tidak me-reload seluruh halaman. |
| LIVE-04 | Setelah aksi yang dilakukan pengguna sendiri, UI memperbarui state segera dari respons server. | Tidak perlu menunggu interval polling berikutnya untuk melihat tindakan sendiri. |
| LIVE-05 | Polling menangani koneksi lambat, duplikasi request, cache, dan error tanpa merusak state. | Tidak muncul antrean mundur/stale karena respons lama datang belakangan. |
| LIVE-06 | Saat data tidak segar atau server gagal, UI memberi indikator yang jujur. | Tidak diam-diam mengklaim data real-time saat koneksi offline. |
| LIVE-07 | Tidak ada pemberitahuan jadwal WhatsApp/SMS/email pada pilot. | Pesan WhatsApp yang dikirim sistem hanya OTP pemulihan akun. |

### 6.10 Integrasi OTP WhatsApp, audit, dan operasi (OPS)

| ID | Kebutuhan / aturan | Kriteria penerimaan |
|---|---|---|
| OPS-01 | Node.js service dengan Baileys dipisah dari Laravel. | Laravel berkomunikasi via API internal terlindungi; service bisa hidup/mati terpisah. |
| OPS-02 | Satu nomor WhatsApp klinik digunakan untuk pengiriman OTP. | Identitas akun pengirim dikonfigurasi dan status koneksi diketahui petugas. |
| OPS-03 | Pengiriman OTP berjalan via Laravel Queue dan mencatat status pengiriman. | Pengiriman tidak memblokir request web lama; status gagal ditangani. |
| OPS-04 | Koneksi Baileys disconnected/logout dapat diketahui Superadmin. | Dashboard menampilkan status dan proses re-pairing saat dibutuhkan. |
| OPS-05 | Log audit mencatat login sensitif, reset, perubahan permission, antrean, jadwal, approval, rekam medis, dan berkas. | Perubahan dapat ditelusuri dengan aktor, waktu, dan target data. |
| OPS-06 | **Dihapus v1.3 (D-26).** | - |
| OPS-07 | Pengaturan cabang, status dokter, kapasitas default, serta kebijakan operasional tersedia sesuai permission. | Tidak perlu mengedit database manual untuk pengaturan rutin. |
| OPS-08 | Saat terjadi kegagalan service WhatsApp, pasien mendapat informasi dan diarahkan ke pemulihan berbantuan asisten. | Tidak ada kode OTP yang dibocorkan atau bypass tanpa verifikasi identitas. |
| OPS-09 | Superadmin dapat **mengubah teks persetujuan data dan pemberitahuan privasi** melalui aplikasi [Q64]. | Perubahan tersimpan sebagai versi baru; hanya satu versi aktif; persetujuan pengguna terikat pada versi yang disetujuinya; perubahan tercatat di audit. |

## 7. Aturan Bisnis dan Mesin Status

### 7.1 Aturan bisnis utama

| ID | Aturan | Kepastian |
|---|---|---|
| BR-01 | Satu pasien paling banyak memiliki satu booking aktif pada **sesi yang sama**. | [SUMBER + DISEPAKATI] |
| BR-02 | Kapasitas awal sesi **5**; dokter/asisten boleh mengubahnya, dengan validasi. | [DISEPAKATI] |
| BR-03 | Booking yang menyebabkan jumlah aktif melampaui kuota **selalu ditolak**. | [SUMBER] |
| BR-04 | Pembatalan mandiri diperbolehkan hingga tepat **60 menit** sebelum mulai sesi; setelah itu ditolak. | [SUMBER + DISEPAKATI] |
| BR-05 | Booking yang dibatalkan tidak mengonsumsi kapasitas dan tidak bisa dibatalkan dua kali secara efektif. | [SUMBER] |
| BR-06 | Dokter/asisten berwenang dapat memodifikasi jadwal/sesi; setiap perubahan diaudit. | [DISEPAKATI] |
| BR-07 | Antrean awal otomatis menurut urutan diterimanya booking, lalu dapat diubah asisten. Dengan adanya persetujuan, "diterima" berarti **disetujui**. | [DISEPAKATI Q61] |
| BR-08 | Pasien terlambat/tidak hadir tidak menghentikan antrean; asisten bisa mengembalikan pasien terlambat. | [DISEPAKATI] |
| BR-09 | Toleransi keterlambatan adalah **pengaturan milik dokter** (satu nilai berlaku); wajib diisi/dikonfirmasi asisten saat pertama assignment ke dokter, atau oleh dokter sendiri bila tanpa asisten. | [DISEPAKATI Q33, Q42] |
| BR-10 | Dokter dapat mengundang beberapa asisten dan asisten bisa menangani beberapa dokter. | [DISEPAKATI] |
| BR-11 | Perubahan medis dokter berlaku langsung dan tercatat; perubahan asisten memakai izin delegasi atau approval dokter. | [DISEPAKATI] |
| BR-12 | Portal pasien hanya mendapat data miliknya dan field yang diizinkan. | [DISEPAKATI + SUMBER] |
| BR-13 | File medis opsional, privat, dan diakses sesuai role/scope/visibilitas. | [DISEPAKATI] |
| BR-14 | Password awal akun pasien yang dibuat petugas adalah `12345678`, sementara, wajib diganti saat login pertama. | [DISEPAKATI Q16, dikukuhkan Q53; RISIKO DITERIMA KLINIK] |
| BR-15 | Pasien registrasi sendiri **tanpa verifikasi HP**. | [DISEPAKATI; RISIKO] |
| BR-16 | Untuk pilot, seluruh pemberitahuan non-OTP cukup tampil di website. | [DISEPAKATI] |
| BR-17 | Data cabang tersedia sejak awal, pilot hanya satu klinik. | [DISEPAKATI] |
| BR-18 | Pasien **Terlambat** = sesi sudah berjalan dan belum check-in melewati toleransi dokter; untuk booking yang disetujui saat sesi berjalan, dihitung sejak waktu persetujuan. | [DISEPAKATI Q43] |
| BR-19 | **Tidak Hadir** hanya ditetapkan oleh asisten dokter/dokter; sistem sebatas memberi rekomendasi. Petugas boleh menandai Tidak Hadir kapan saja. [lihat D-152 butir 2: asal registered/late/waiting] | [DISEPAKATI Q44] |
| BR-20 | Durasi sesi diatur asisten dokter/dokter; pasien dapat mendaftar hingga 12 bulan ke depan. | [DISEPAKATI Q45, Q46] |
| BR-21 | Pendaftaran online terbuka selama kuota tersedia, termasuk saat sesi berjalan. | [DISEPAKATI Q47] |
| BR-22 | Satu akun (nomor HP) dapat mengelola beberapa pasien; informasi semua pasien itu tampil di akun tersebut. | [DISEPAKATI Q48] |
| BR-23 | Pasien boleh mendaftar di banyak jadwal; setiap pendaftaran wajib disetujui asisten dokter/dokter. | [DISEPAKATI Q49] |
| BR-24 | Pendaftaran Menunggu Persetujuan memakai kuota; ditolak/dibatalkan mengembalikan kuota. | [DISEPAKATI Q50] |
| BR-25 | Pendaftaran yang belum diputuskan masih bisa disetujui selama sesi berjalan; otomatis batal saat sesi selesai. | [DISEPAKATI Q51] |
| BR-26 | Walk-in saat kuota penuh tidak melebihi kuota; petugas menawarkan sesi lain yang tersedia. | [DISEPAKATI Q52] |
| BR-27 | Dokter boleh melihat riwayat pasien dari dokter lain. | [DISEPAKATI Q54] |
| BR-28 | Dokter tanpa asisten menjalankan sendiri seluruh fungsi asisten untuk praktiknya, **kecuali** pendaftaran walk-in dan pengubahan jadwal janji pasien oleh staf (dijalankan asisten dokter atau admin klinik) [D-266]. [TERBUKA OQ-49: perluasan ke tugas operasional dokter lain belum diputuskan.] | [DISEPAKATI Q60; diubah D-266] |

### 7.2 Satu sumber kebenaran untuk kapasitas

- Kapasitas tidak boleh hanya disimpan sebagai angka sisa yang diubah terpisah di setiap layar. [USUL TEKNIS] Hitung `sisa_kuota = kapasitas - jumlah_booking_yang_mengonsumsi_kuota`, dengan cache/aggregate hanya sebagai optimasi.
- Transaksi booking dan pembatalan harus memakai **locking/constraint/idempotency** yang cukup untuk mencegah race condition.
- Status `pending_approval` **mengonsumsi kuota** [Q50]; status `rejected` dan `cancelled` tidak.
- Status `cancelled` tidak mengonsumsi kuota; `no_show` secara historis telah menggunakan slot dan cara melepasnya setelah sesi berjalan belum disepakati. **Jangan otomatis membuka sesi yang sudah berjalan** tanpa aturan klinik.
- Perubahan kapasitas yang sudah memiliki banyak pendaftar tidak boleh otomatis menghapus booking.

### 7.3 Usulan daftar status dan transisi booking

| Status booking | Makna | Transisi yang relevan |
|---|---|---|
| `pending_approval` | Pendaftaran diajukan pasien, **sudah memakai kuota**, menunggu keputusan asisten dokter/dokter | `registered` (disetujui), `rejected`, `cancelled` (ditarik pasien atau otomatis saat sesi selesai) |
| `rejected` | Pendaftaran ditolak asisten dokter/dokter | Terminal; kuota dilepas |
| `registered` | Booking disetujui dan memiliki antrean | `waiting` (check-in), `late`, `no_show`, `cancelled` [diubah DL-30: `checked_in` dan `rescheduled` bukan status] |
| `waiting` | Pasien sudah check-in (`checked_in_at` terisi) dan menunggu untuk dipanggil [DL-30: menggantikan `checked_in`] | `in_service`, `no_show` (petugas, D-152), `cancelled` (override berizin) |
| `late` | Sesi berjalan dan belum check-in melewati toleransi dokter (otomatis) | `waiting` bila pasien datang (check-in) atau dipulihkan, `no_show` **setelah dikonfirmasi petugas**, atau `cancelled` |
| `no_show` | Ditetapkan **manual** oleh asisten dokter/dokter (atas rekomendasi sistem atau override langsung) | Pemulihan manual berizin jika masih memungkinkan |
| `in_service` | Sedang dilayani dokter | `completed` |
| `completed` | Kunjungan selesai | Terminal untuk alur antrean normal |
| `cancelled` | Dibatalkan | Terminal; kuota dilepas bila sesuai aturan |

> **[USUL TEKNIS]** Detail nama dan jumlah status internal bisa berbeda, selama UI membedakan kondisi **Menunggu Persetujuan, Ditolak, Terdaftar, Check-in/Menunggu, Sedang Diperiksa, Selesai, Terlambat, Tidak Hadir, Dibatalkan** dan riwayat transisinya tetap dapat ditelusuri. `rescheduled` boleh menjadi event historis alih-alih status tersendiri. [diubah DL-30 (D-10): 9 status sesuai §11.5 (pending_approval, rejected, registered, waiting, in_service, completed, late, no_show, cancelled). checked_in digabung ke waiting (+ kolom checked_in_at). rescheduled menjadi peristiwa: booking lama cancelled dan booking pengganti menyimpan rescheduled_from_appointment_id.]

### 7.4 Persetujuan perubahan klinis

```mermaid
flowchart LR
    A[Asisten menyiapkan perubahan] --> B{Punya delegasi sah untuk field ini?}
    B -- Ya --> C[Terapkan perubahan dan catat log]
    B -- Tidak --> D[Ajukan request pending]
    D --> E[Dokter meninjau diff dan alasan]
    E --> F{Disetujui?}
    F -- Ya --> G[Terapkan perubahan secara atomik]
    F -- Tidak --> H[Tolak, simpan alasan dan riwayat]
    C --> I[Versi catatan terbaru]
    G --> I
```

**Aturan tambahan [USUL TEKNIS]:** bila catatan sudah diubah dokter setelah asisten membuat permintaan, tandai `conflict` dan minta review ulang daripada menimpa perubahan dokter yang lebih baru. Permintaan yang disetujui/ditolak tidak dapat dieksekusi lagi.

### 7.5 Penghitungan keterlambatan

**[DISEPAKATI]** Tidak ada angka default 10, 15, atau 30 menit yang dipaksakan untuk seluruh klinik. Toleransi wajib diisi/dikonfirmasi pada onboarding asisten ke dokter (atau oleh dokter sendiri bila tanpa asisten), bersamaan dengan pengaturan jadwal praktik.

**[DISEPAKATI Q42] Pemilik nilai:** toleransi adalah **pengaturan dokter**, satu nilai berlaku per dokter. Asisten mana pun yang berwenang (atau dokter) dapat mengubahnya; perubahan **menggantikan** nilai sebelumnya untuk semua pihak dan dicatat.

**[DISEPAKATI Q43] Rumus terlambat:**

- Booking disetujui **sebelum** sesi dimulai: `batas_terlambat = waktu_mulai_sesi + toleransi_dokter`.
- Booking disetujui **saat sesi sudah berjalan**: `batas_terlambat = waktu_persetujuan + toleransi_dokter`.
- Bila waktu sekarang melewati `batas_terlambat` dan pasien belum check-in, status otomatis menjadi **Terlambat**.

**[DISEPAKATI Q44] Tidak hadir:** begitu pasien Terlambat, sistem menampilkan **rekomendasi** "tandai Tidak Hadir" di dashboard antrean. Status Tidak Hadir **hanya** berubah setelah asisten dokter/dokter mengonfirmasi. Petugas juga dapat menandai Tidak Hadir **kapan saja** tanpa menunggu rekomendasi, lalu memanggil pasien berikutnya.

**[USUL TEKNIS]** Simpan toleransi sebagai bilangan menit positif (`late_after_minutes`) pada data dokter beserta riwayat perubahannya. Tidak diperlukan `no_show_after_minutes` karena tidak hadir ditetapkan manual. Penilaian status Terlambat dijalankan oleh Laravel Scheduler (mis. setiap menit) dan juga dihitung saat endpoint antrean dipanggil agar tampilan tidak tertinggal.

---
## 8. Arsitektur Aplikasi dan Teknologi

### 8.1 Stack yang dipilih

| Lapisan | Teknologi | Status / fungsi |
|---|---|---|
| Aplikasi inti | **Laravel React Starter Kit** | [DISEPAKATI] Satu aplikasi Laravel dengan frontend React bawaan starter kit; struktur aktual mengikuti versi starter kit yang dipasang |
| Integrasi halaman | **Inertia.js** | [USUL TEKNIS] Pola umum starter kit React Laravel untuk rendering halaman tanpa SPA/API terpisah penuh; validasi pada versi yang dipakai |
| Frontend | **React** | [DISEPAKATI] Komponen UI, formulir, dashboard, polling parsial |
| Database relasional | **MySQL** | [DISEPAKATI] Data akun, jadwal, booking, klinis, hak akses, dan audit |
| Lingkungan kerja awal | **Local environment** | [DISEPAKATI] Pengembangan, demo, dan pengujian awal sebelum deployment |
| Service WhatsApp | **Node.js + `@whiskeysockets/baileys`** | [DISEPAKATI] Service terpisah, satu akun/nomor WhatsApp klinik untuk OTP |
| RBAC | `spatie/laravel-permission` | [DISEPAKATI] Role dan permission |
| Audit | `spatie/laravel-activitylog` | [DISEPAKATI] Perubahan dan aktivitas penting |
| Berkas | `spatie/laravel-medialibrary` | [DISEPAKATI] Metadata dan pengelolaan lampiran privat |
| Ekspor tabular | `maatwebsite/excel` | [DISEPAKATI] XLSX dan CSV |
| Ekspor PDF | `barryvdh/laravel-dompdf` | [DISEPAKATI] PDF laporan |
| Queue/penjadwalan | Laravel Queue + Laravel Scheduler | [USUL TEKNIS] Pengiriman OTP, tugas berkala antrean, pembuatan sesi, laporan besar |
| Polling UI | Fetch/HTTP berkala ke endpoint JSON | [DISEPAKATI] 2 detik untuk antrean/kuota, sekitar 10 detik untuk area lain; **tanpa WebSocket** |
| Data Table | `@tanstack/react-table` `^9.3.1` | [DISEPAKATI D-265] Paket baru disetujui user (23 Nov 2026). Tabel headless untuk delapan daftar petugas/admin (antrean, persetujuan, pasien, permintaan perubahan, sesi, asisten, delegasi, audit log): urut kolom dan pilih baris; urut, cari, dan paginasi dikerjakan server (paginasi berupa tautan; antrean tanpa urut kolom, cari, dan paginasi). Tanpa pemilih kolom tampil/sembunyi |

Tidak menentukan nomor versi Laravel, React, Node, PHP, dan paket sekarang: **[TERBUKA]** pilih versi stabil yang kompatibel bersama saat repositori dibuat, lalu kunci `composer.lock` dan lockfile npm/pnpm yang dipakai. [Hasil VERIFIKASI 24 Nov 2026: versi sudah dipilih dan dikunci; `composer.json` (`laravel/framework ^13.17`, `inertiajs/inertia-laravel ^3.0`), `package.json` (`react ^19.2.0`, `@inertiajs/react ^3.0.0`, `tailwindcss ^4.0.0`), `composer.lock` (Laravel v13.40.0), `package-lock.json`; ringkasan di `02-trd.md` §2. Lihat OQ-15 pada §16.3.] Jangan menganggap package-package tersebut dapat dipasang bersamaan tanpa pemeriksaan kompatibilitas.

### 8.2 Diagram arsitektur logis

```mermaid
flowchart TB
    U[Browser Pasien / Asisten / Dokter / Superadmin] --> L[Laravel + React Starter Kit / Inertia]
    L --> APP[Service layer & Policies / RBAC]
    APP --> DB[(MySQL)]
    APP --> FS[(Private file storage)]
    APP --> LOG[(Audit log)]
    APP --> Q[Laravel Queue]
    Q --> WAPI[Internal WhatsApp adapter API]
    WAPI --> WA[Node.js service + Baileys]
    WA --> WH[WhatsApp penerima OTP]
    L --> POLL[Endpoint polling terotorisasi]
    POLL --> APP
    SCH[Laravel Scheduler] --> APP
```

**Pembagian tanggung jawab:**

- **React:** input formulir, status loading/error, hasil booking, tampilan queue, notifikasi, visualisasi data.
- **Laravel controllers/actions:** autentikasi, validasi, otorisasi, representasi halaman atau JSON.
- **Domain services:** transaksi booking, pembangkitan sesi, antrean, transisi status, perubahan catatan medis dan approval, ekspor, OTP.
- **MySQL:** sumber kebenaran data transaksi dan aturan relasional.
- **Private storage:** file medis yang tidak dapat disajikan publik.
- **Queue + Scheduler:** pekerjaan asinkron dan perhitungan status/periodik.
- **Node.js Baileys:** mengirim OTP saja, mengelola koneksi/QR; **tidak** menyimpan data rekam medis.

### 8.3 Strategi refresh parsial

1. Komponen jadwal/kuota dan antrean aktif melakukan polling **setiap 2 detik** selama halaman relevan terbuka.
2. Komponen rekap nonkritis/notifikasi umum boleh polling **sekitar 10 detik**, sesuai kebutuhan halaman.
3. Polling meminta data minimal, mis. `version`, `updated_at`, `current_number`, `remaining_capacity`, status booking terkait; gunakan ETag/conditional request atau versi data bila berguna.
4. Tidak boleh membuat request baru jika request sebelumnya untuk resource yang sama masih berjalan dan berpotensi menyebabkan tabrakan update. Respons lama tidak boleh menimpa data dengan versi lebih baru.
5. Setelah user melakukan booking/cancel/check-in/panggil antrean, UI melakukan **mutasi + update dari respons server**, bukan menunggu 2 detik.
6. [USUL TEKNIS] Kurangi frekuensi saat tab tidak aktif bila aman, tetapi lakukan refresh saat kembali aktif dan **jangan mengklaim memenuhi target <=3 detik** ketika tab di-pause/offline.
7. Endpoint polling wajib diotorisasi, diberi indeks database, dan dibatasi agar 50 pengguna simultan tidak membuat beban tak terkendali.

**Metrik:** dengan interval 2 detik, peristiwa dapat tetap memerlukan waktu jaringan dan proses tambahan. Karena itu <=3 detik harus **dibuktikan dalam pengujian**, bukan diasumsikan otomatis terpenuhi. Jika pengujian gagal, optimasi query, server, atau interval diperlukan.

### 8.4 Integrasi Baileys dan ketahanan gagal

```mermaid
sequenceDiagram
    participant P as Pasien
    participant L as Laravel
    participant Q as Queue Worker
    participant B as Node.js Baileys
    participant W as WhatsApp
    P->>L: Minta OTP (nomor HP)
    L->>L: Buat OTP, hash, rate limit, expiry
    L->>Q: Enqueue pengiriman + request_id
    L-->>P: Permintaan diproses (jawaban netral)
    Q->>B: POST internal kirim OTP (auth + request_id)
    alt Koneksi siap
        B->>W: Kirim pesan OTP
        B-->>Q: Status accepted / gagal sesuai hasil library
    else Service terputus/gagal
        B-->>Q: Error terklasifikasi
        Q->>Q: Retry terbatas jika sementara
    end
    P->>L: Masukkan OTP
    L->>L: Periksa hash, expiry, jumlah percobaan
    L-->>P: Reset password atau pesan aman
```

**Aturan operasional yang disepakati dari rekomendasi Q25:**

- OTP berlaku 5 menit, lima percobaan masukan, resend paling cepat setelah 60 detik.
- Maksimal dua percobaan ulang otomatis untuk **kegagalan sementara**; kesalahan tetap (mis. belum ter-pairing) tidak diulang terus-menerus.
- Membedakan status `queued`, `attempted`, `accepted_by_client`, `failed`, `connection_disconnected`; tidak menjanjikan **delivered** tanpa bukti/ack yang valid.
- Supervisor/Superadmin dapat melihat status koneksi dan melakukan re-pair WhatsApp sesuai hak akses, bukan melihat isi OTP.
- Gunakan **idempotency key** untuk mengurangi pengiriman ganda ketika queue mencoba ulang.
- [USUL TEKNIS] API internal diautentikasi via shared secret/HMAC, hanya dapat diakses jaringan lokal/private, batas ukuran payload, serta sanitasi log dan rahasia session Baileys.
- Jika service gagal total: tampilkan panduan **hubungi asisten** untuk pemulihan manual **dengan verifikasi identitas**, tanpa mengirim password/OTP melalui cara tidak aman.
- WhatsApp Web via Baileys bukan layanan WhatsApp Business API resmi; perubahan protokol atau kebijakan platform bisa mengganggu layanan. Risiko ini dicatat, tidak dianggap SLA yang dijamin.

### 8.5 Konfigurasi local environment [USUL TEKNIS]

Komponen minimum: PHP/Composer, Node.js/package manager, MySQL, Laravel app, frontend dev server, queue worker, scheduler, Node.js Baileys service, dan private storage. Setiap pengembang mempunyai `.env` masing-masing; secret tidak dikomit.

Contoh nama variabel (bukan nilai rahasia):

```dotenv
APP_ENV=local
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=toothfairy_poli_gigi
DB_USERNAME=...
DB_PASSWORD=...
QUEUE_CONNECTION=database
WHATSAPP_SERVICE_URL=http://127.0.0.1:3001
WHATSAPP_SERVICE_TOKEN=...
FILESYSTEM_DISK=private
```

[diubah D-184, DL-58 (D-207): FILESYSTEM_DISK memakai default framework (local). Berkas medis memakai disk khusus medical (privat, storage/app/private/medical, tanpa URL publik, D-184). Kunci layanan WhatsApp bernama WHATSAPP_SERVICE_SECRET (64 hex), diisi php artisan app:whatsapp-setup.]

**Catatan:** contoh `http://localhost` untuk pengembangan lokal saja. Sebelum situs dapat diakses pengguna nyata, persyaratan HTTPS TLS 1.2+ dan kontrol keamanan lainnya harus diberlakukan. Jangan memakai informasi pasien nyata di setup yang belum terlindungi.

## 9. Rancangan Data dan Relasi Entitas

**Status bagian ini: [USUL TEKNIS]**. Ini merupakan model konseptual untuk memandu migration Laravel; nama tabel/kolom boleh berubah saat desain database selama aturan bisnis dan relasinya tetap terpenuhi. Semua tabel transaksi disarankan menyimpan `id`, `created_at`, `updated_at` serta identitas aktor bila relevan.

### 9.1 Entitas dan field penting

| Entitas / tabel usulan | Field inti | Relasi dan aturan |
|---|---|---|
| `clinics` | `id`, `name`, `status` | Satu organisasi klinik untuk pilot |
| `branches` | `id`, `clinic_id`, `name`, `address`, `timezone`, `status` | Banyak cabang per klinik; cabang pertama di-seed |
| `users` | `id`, `full_name`, `phone_normalized`, `password`, `must_change_password`, `account_status`, `last_login_at` | Nomor HP unik untuk akun; password **hash**, tidak menyimpan plaintext. Satu user (akun) dapat memiliki **banyak** pasien (akun keluarga) |
| `patients` | `id`, `account_user_id` nullable, `medical_record_number` (unik), `full_name`, `phone`, `relationship_to_account` (diri sendiri/anak/pasangan/orang tua/lainnya), `nik`, `birth_date`, `gender`, `address` (semua opsional), `created_by` | **Banyak pasien per akun**; pasien offline dapat tidak punya akun; tautan ke akun perlu validasi |
| `consents` | `id`, `user_id`, `consent_type`, `consent_text_version`, `accepted_at`, `ip_address` | Bukti persetujuan penyimpanan/pemrosesan data [Q58] |
| `consent_texts` | `id`, `consent_type`, `version`, `title`, `body`, `is_active`, `published_by`, `published_at` | Teks persetujuan berversi yang dikelola Superadmin [Q64] |
| `doctors` | `id`, `user_id`, `display_name`, `status`, `speciality` opsional, `late_after_minutes` | Satu user dokter dapat terkait beberapa cabang; **toleransi keterlambatan disimpan di sini** (satu nilai per dokter) [Q42] |
| `doctor_setting_changes` | `id`, `doctor_id`, `setting_key`, `old_value`, `new_value`, `changed_by`, `changed_at` | Riwayat perubahan toleransi dan pengaturan dokter lain |
| `doctor_branches` | `doctor_id`, `branch_id`, `status` | Praktik dokter per lokasi |
| `doctor_assistant_invites` | `id`, `doctor_id`, `branch_id`, `invite_token_hash`, `expires_at`, `usage_limit`, `status` | Undangan yang dibuat dokter |
| `doctor_assistant_assignments` | `id`, `doctor_id`, `assistant_user_id`, `branch_id`, `status`, `configured_at` | Many-to-many; aturan onboarding wajib (`configured_at` terisi setelah toleransi dan jadwal dikonfirmasi). Toleransi **tidak** disimpan per assignment |
| `practice_schedules` | `id`, `doctor_id`, `branch_id`, `day_of_week`, `start_time`, `end_time`, `session_duration_minutes`, `default_capacity`, `active` | Jadwal rutin; dibuat/diubah dokter atau asisten berizin |
| `schedule_exceptions` | `id`, `doctor_id`, `branch_id`, `date`, `kind`, `reason` | Cuti, libur, perubahan khusus |
| `appointment_sessions` | `id`, `doctor_id`, `branch_id`, `practice_schedule_id` nullable, `starts_at`, `ends_at`, `capacity`, `state`, `lock_version` | Unit yang dapat dipesan; kapasitas dinamis |
| `appointments` | `id`, `reference_number`, `patient_id`, `booked_by_user_id`, `session_id`, `source`, `status`, `approved_by`, `approved_at`, `rejected_reason`, `queue_number`, `sort_order`, `late_deadline_at`, `checked_in_at`, `cancelled_at`, `cancel_reason`, `created_by`, `rescheduled_from_id` | Registrasi online/staf; kuota dan duplikasi dihitung di sini; `pending_approval` ikut dihitung sebagai pemakai kuota |
| `queue_events` | `id`, `appointment_id`, `from_status`, `to_status`, `actor_id`, `reason`, `occurred_at` | Jejak perubahan antrean dan reordering |
| `queue_service_states` | `session_id`, `current_appointment_id`, `updated_at`, `version` | Nomor yang sedang dilayani; query polling ringan |
| `visits` | `id`, `appointment_id`, `patient_id`, `doctor_id`, `branch_id`, `started_at`, `finished_at` | Satu layanan/kunjungan nyata, kaitkan dengan booking |
| `medical_records` | `id`, `visit_id`, `complaint`, `findings`, `diagnosis`, `treatment`, `medication`, `summary`, `internal_note`, `follow_up_plan`, `next_control_at`, `version` | Field klinis opsional; catatan medis terkait kunjungan |
| `medical_visibility` | `medical_record_id`, `field_key`, `visible_to_patient`, `changed_by`, `changed_at` | Kebijakan tampilan per field/kunjungan |
| `tooth_conditions` | `id`, `code`, `label`, `symbol`, `color`, `active` | Daftar kondisi gigi yang dapat diatur (ODONTO-02) |
| `odontogram_entries` | `id`, `visit_id`, `patient_id`, `tooth_number` (FDI), `surface` nullable (M/D/O/B/L), `tooth_condition_id`, `note`, `recorded_by`, `version` | Odontogram per kunjungan; kondisi terakhir pasien diturunkan dari entri terbaru per gigi/permukaan |
| `medical_record_number_sequences` | `year`, `last_number` | Penomoran No. RM dengan penguncian transaksi |
| `medical_edit_delegations` | `doctor_id`, `assistant_user_id`, `scope_json`, `branch_id`, `valid_until`, `status` | Delegasi eksplisit dokter |
| `medical_change_requests` | `id`, `medical_record_id`, `requested_by`, `reviewed_by`, `before_json`, `proposed_json`, `reason`, `status`, `review_note`, `base_version` | Approval/penolakan/konflik perubahan |
| `media` | Struktur tabel Spatie Media Library, `model_type`, `model_id`, `collection_name`, `disk`, `file_name`, `mime_type`, `size`, metadata | Private medical files, terhubung ke visit/record |
| `media_visibility` | `media_id`, `visible_to_patient`, `updated_by` | Pengendalian tampilan lampiran |
| `follow_ups` | `id`, `patient_id`, `visit_id`, `doctor_id`, `recommendation`, `due_at`, `status` | Saran kontrol dan pengingat di website |
| `notifications` | Struktur notifikasi Laravel atau tabel setara | Pesan in-app per pengguna |
| `otp_challenges` | `id`, `user_id` nullable, `phone`, `otp_hash`, `expires_at`, `attempt_count`, `request_count`, `consumed_at`, `status` | OTP hashed, tidak dicatat plaintext |
| `whatsapp_delivery_attempts` | `id`, `otp_challenge_id`, `request_id`, `attempt_no`, `delivery_state`, `error_code`, `created_at` | Log status tanpa kode OTP |
| `activity_log` | Struktur tabel Spatie Activitylog | Audit lintas modul; data sensitif disanitasi |
| `system_settings` | `key`, `value`, `scope`, `updated_by` | Konfigurasi yang boleh diubah melalui UI |
| `export_jobs` | `id`, `requested_by`, `report_type`, `filters_json`, `status`, `file_path`, `expires_at` | Ekspor skala besar dengan akses terbatas |

[diubah keputusan tercatat (D-10 dan lainnya; §9 berstatus [USUL TEKNIS], nama tabel/kolom boleh berubah). Kontrak final: 05-backend-schema.md dan 04-erd.md. Tabel tidak dibuat: doctor_setting_changes (DL-17, pakai activitylog), queue_service_states (DL-10, memakai current_appointment_id dan queue_version di appointment_sessions), medical_record_number_sequences (DL-15, memakai number_sequences), media_visibility (DL-18, memakai custom_properties media), export_jobs (DL-19, ekspor sinkron). Diganti nama: queue_events menjadi appointment_events (DL-09); medical_visibility menjadi medical_record_visibilities. Kolom tidak dibuat: clinics.status (DL-27), appointment_sessions.lock_version (DL-07), schedule_exceptions.kind (DL-12), appointments.late_deadline_at (DL-16), medical_records.follow_up_plan dan next_control_at (DL-13), odontogram_entries.version (DL-24; riwayat lewat superseded_at, D-179), otp_challenges.request_count (DL-28), system_settings.scope (satu klinik). Kolom diganti nama: users.full_name menjadi name dan phone_normalized menjadi phone, unik global (DL-20); patients.full_name menjadi name dan created_by menjadi created_by_user_id; branches/doctors/doctor_branches.status, practice_schedules.active, tooth_conditions.active menjadi is_active; otp_challenges.consumed_at menjadi used_at; whatsapp_delivery_attempts.attempt_no menjadi attempt_number; consents.consent_type + consent_text_version diganti consent_text_id (FK ke consent_texts, D-30); follow_ups.recommendation menjadi note dan due_at menjadi due_on (DL-13); appointments.session_id menjadi appointment_session_id, approved_by menjadi approved_by_user_id, rejected_reason menjadi rejection_reason; doctor_assistant_invites.invite_token_hash menjadi code_hash dan usage_limit menjadi max_uses + used_count; consent_texts.published_by menjadi published_by_user_id; system_settings.updated_by menjadi updated_by_user_id. Tabel tambahan yang sudah ada di kode: periodontal_measurements dan patient_dentition_preferences (D-253); admin_branches (D-244); medical_edit_delegation_requests (DL-54, D-32); manual_password_resets (D-36); activity_log_branches (D-244) dan activity_log_practices (D-250), penyaring catatan audit per cabang dan per praktik. odontogram_entries.surface juga menerima permukaan tambahan akar, servikal, dan kelas 4 (D-253). Daftar ini bukan kamus lengkap; nama final per tabel ada di 05.]

### 9.2 Relasi utama (konseptual)

```mermaid
erDiagram
    CLINICS ||--o{ BRANCHES : memiliki
    USERS ||--o{ PATIENTS : akun_keluarga
    USERS ||--o{ CONSENTS : menyetujui
    VISITS ||--o{ ODONTOGRAM_ENTRIES : odontogram
    USERS ||--o| DOCTORS : identitas_dokter
    DOCTORS ||--o{ DOCTOR_ASSISTANT_ASSIGNMENTS : mengundang
    USERS ||--o{ DOCTOR_ASSISTANT_ASSIGNMENTS : asisten
    BRANCHES ||--o{ DOCTOR_ASSISTANT_ASSIGNMENTS : konteks
    DOCTORS ||--o{ PRACTICE_SCHEDULES : memiliki
    BRANCHES ||--o{ PRACTICE_SCHEDULES : lokasi
    PRACTICE_SCHEDULES ||--o{ APPOINTMENT_SESSIONS : membangkitkan
    DOCTORS ||--o{ APPOINTMENT_SESSIONS : praktik
    PATIENTS ||--o{ APPOINTMENTS : memesan
    APPOINTMENT_SESSIONS ||--o{ APPOINTMENTS : menampung
    APPOINTMENTS ||--o| VISITS : menghasilkan
    VISITS ||--o| MEDICAL_RECORDS : dicatat
    MEDICAL_RECORDS ||--o{ MEDICAL_CHANGE_REQUESTS : perlu_review
    MEDICAL_RECORDS ||--o{ MEDICAL_VISIBILITY : mengatur
    VISITS ||--o{ MEDIA : berkas
    VISITS ||--o{ FOLLOW_UPS : tindak_lanjut
```

Catatan: diagram menunjukkan hubungan operasional, bukan ERD final yang mencakup seluruh tabel paket. `MEDIA` menggunakan relasi polimorfik Spatie pada implementasi.

### 9.3 Indeks, constraints, dan konsistensi data

- Unique untuk `users.phone_normalized` pada akun aktif dengan strategi penanganan nomor yang dinonaktifkan; nomor HP tidak boleh dipakai sebagai satu-satunya bukti identitas. [diubah DL-20: kolom users.phone (bukan phone_normalized) unik global termasuk akun nonaktif; "strategi penanganan nomor nonaktif" = Superadmin mengganti nomor akun nonaktif, dibuat di M10 (D-237 butir 2).]
- Unique untuk `patients.medical_record_number` dan `appointments.reference_number`.
- Indeks `patients(account_user_id)` untuk menampilkan anggota keluarga, serta `odontogram_entries(patient_id, tooth_number)`.
- Indeks `appointments(session_id, status)` dipakai juga untuk menghitung pendaftaran `pending_approval` dan pengingat persetujuan.
- Indeks kombinasi `appointment_sessions(doctor_id, branch_id, starts_at, state)`.
- Indeks `appointments(session_id, status)`, `(patient_id, status)`, `(session_id, sort_order)`.
- Cegah pendaftaran ganda aktif per pasien/sesi secara transaksional. Karena MySQL tidak mempunyai partial unique index seperti PostgreSQL, **[USUL TEKNIS]** pertimbangkan unique generated key/guard table/serialized transaction, diuji dengan request paralel.
- `appointment_sessions.capacity` harus bilangan bulat positif; nilai default 5 hanya nilai awal, bukan batas maksimum permanen.
- Perbarui `queue_service_states.version` ketika posisi/status/nomor dilayani berubah, sehingga klien dapat mengenali respons stale.
- Simpan seluruh waktu dalam UTC pada database bila relevan; tampilkan menurut timezone cabang (Indonesia pada pilot), sertakan tanggal dan zona waktu pada jadwal.
- Hindari hard delete untuk catatan medis dan riwayat pelayanan; prosedur retensi/penghapusan harus mengikuti kebijakan hukum yang ditetapkan.
- Uji pemindahan booking pada dua sesi bersama agar perubahan kuota lama/baru tidak menyebabkan double booking.

### 9.4 Data tambahan pasien bersifat opsional

**[DISEPAKATI Q56]** Data identitas **NIK, tanggal lahir, jenis kelamin, dan alamat** disediakan sebagai field **opsional** di profil setiap pasien. Data ini dapat diisi oleh pemilik akun setelah login, atau dibantu/diubah oleh asisten dokter/dokter (perubahan oleh petugas tercatat di audit). **[USUL TEKNIS]** Field lain seperti kontak darurat dapat ditambahkan belakangan; **jangan memaksa pasien mengisi semuanya saat membuat akun**. Sistem dapat menampilkan penanda "data identitas belum lengkap" pada dashboard petugas sebagai pengingat, tanpa memblokir booking. Field kesehatan sensitif tidak ditambahkan tanpa keperluan layanan dan kebijakan privasi yang jelas.

## 10. Kontrak Endpoint dan Integrasi (Usulan)

**[USUL TEKNIS]** Contoh URL ini adalah rencana kontrak untuk backend/frontend, bukan keputusan endpoint final. Halaman dapat memakai Inertia dan form actions; endpoint JSON digunakan untuk polling atau integrasi ringan. Seluruh endpoint perlu auth, authorization policy, validasi, perlindungan CSRF untuk sesi browser, dan respons error konsisten. [Kontrak final mengikuti routes/*.php dan 03-system-design §2.2; beda utama: /forgot-password, /verify-otp, /reset-password (bukan /password/*); /settings/profile; /staff/reports/export (GET); /polling/* memakai sesi web (DL-33), bukan /api/*; tidak ada endpoint JSON /admin/whatsapp/health (D-202 a).]

### 10.1 Autentikasi dan profil

| Metode | Path usulan | Fungsi / keluaran |
|---|---|---|
| `POST` | `/register` | Registrasi 3 field + persetujuan data; tidak mengirim OTP |
| `POST` | `/login` | Login nomor HP + password |
| `POST` | `/logout` | Keluar dari sesi |
| `POST` | `/password/forgot` | Minta OTP WhatsApp dengan respons netral |
| `POST` | `/password/verify-otp` | Verifikasi OTP dan token reset terbatas |
| `POST` | `/password/reset` | Reset password setelah bukti reset valid |
| `POST` | `/password/change-temporary` | Paksa ganti password akun sementara |
| `GET/PATCH` | `/profile` | Profil sendiri, field opsional |
| `POST` | `/staff/patients` | Buat pasien/akun oleh staf, profil offline, atau anggota keluarga pada akun yang ada |
| `GET/POST` | `/family-members` | Daftar dan tambah pasien (anggota keluarga) dalam akun sendiri |
| `PATCH` | `/family-members/{patient}` | Lengkapi data identitas opsional anggota keluarga |
| `POST` | `/staff/patients/{patient}/move-account` | Pindahkan anggota keluarga ke akun sendiri beserta riwayatnya (petugas) |

### 10.2 Dokter, undangan, jadwal, booking

| Metode | Path usulan | Fungsi / keluaran |
|---|---|---|
| `GET` | `/api/branches` | Daftar cabang yang relevan |
| `GET` | `/api/doctors?branch_id=...` | Daftar dokter yang tersedia |
| `POST` | `/doctors/{doctor}/assistant-invites` | Dokter membuat undangan/kode join |
| `POST` | `/assistant-invites/accept` | Asisten menerima invite |
| `POST` | `/assignments/{id}/onboarding` | Konfigurasi wajib toleransi dan jadwal |
| `POST/PATCH` | `/practice-schedules` | Jadwal rutin/khusus; policy dokter/asisten |
| `POST` | `/sessions/generate` | Membuat sesi dari praktik sesuai konfigurasi |
| `PATCH` | `/sessions/{id}` | Ubah jam/kuota/status sesi |
| `GET` | `/api/sessions?doctor_id=&branch_id=&date=` | Ketersediaan sesi dan sisa kuota |
| `PATCH` | `/doctors/{doctor}/settings` | Ubah toleransi keterlambatan dokter (satu nilai berlaku) |
| `POST` | `/appointments` | Transaksi booking online/offline (`patient_id` = pasien dalam akun) |
| `GET` | `/staff/appointments/pending` | Daftar pendaftaran Menunggu Persetujuan dalam scope petugas |
| `POST` | `/appointments/{id}/approve` | Setujui pendaftaran, berikan nomor antrean |
| `POST` | `/appointments/{id}/reject` | Tolak pendaftaran dengan alasan, kuota dilepas |
| `POST` | `/appointments/{id}/cancel` | Batalkan sesuai cutoff/override |
| `POST` | `/appointments/{id}/reschedule` | Pindah sesi dengan validasi atomik |

### 10.3 Antrean, kunjungan, medis, laporan

| Metode | Path usulan | Fungsi / keluaran |
|---|---|---|
| `GET` | `/api/sessions/{id}/queue-summary` | `version`, nomor dilayani, statistik status, waktu update |
| `GET` | `/api/sessions/{id}/remaining-capacity` | Kapasitas dan sisa kuota terbaru |
| `GET` | `/api/my-appointments/{id}/status` | Status antrean milik pasien |
| `POST` | `/appointments/{id}/check-in` | Check-in pasien |
| `POST` | `/appointments/{id}/queue-transition` | Panggil/layani/skip/no-show/restore |
| `PATCH` | `/sessions/{id}/queue-order` | Susun ulang antrean, dengan alasan |
| `GET` | `/visits/{id}` | Detail kunjungan dengan filter visibilitas |
| `POST/PATCH` | `/visits/{id}/medical-record` | Dokter atau asisten berdelegasi mengedit catatan |
| `POST` | `/medical-records/{id}/change-requests` | Asisten mengajukan perubahan |
| `POST` | `/medical-change-requests/{id}/approve` | Dokter menyetujui perubahan |
| `POST` | `/medical-change-requests/{id}/reject` | Dokter menolak perubahan |
| `PUT` | `/staff/visits/{visit}/odontogram` | Simpan odontogram kunjungan (dokter, atau asisten berdelegasi) [diubah D-178: tidak ada rute `GET` odontogram terpisah; odontogram kunjungan dikirim sebagai props halaman kunjungan] |
| `PUT` | `/staff/visits/{visit}/dentition` | Simpan pilihan jenis gigi pasien pada kunjungan (hak edit sama dengan odontogram; dokter kunjungan atau asisten berdelegasi `odontogram`) [D-253, D-258] |
| `PUT` | `/staff/visits/{visit}/periodontal/{tooth}` | Simpan data periodontal satu gigi (hak edit sama dengan odontogram) [D-253] |
| — | (kondisi gigi terakhir pasien) | Tidak ada rute `/patients/{id}/odontogram/latest`; dihitung server (`LatestOdontogram`) dan dikirim sebagai props halaman kunjungan [D-178] |
| `POST` | `/visits/{id}/files` | Upload berkas medis privat |
| `GET` | `/files/{id}/download` | Download setelah policy dan visibility check |
| `GET` | `/reports` | Dashboard/filter laporan |
| `POST` | `/reports/exports` | Generate PDF/CSV/XLSX yang terotorisasi |
| `GET` | `/api/notifications` | Notifikasi in-app untuk akun aktif |
| `GET` | `/admin/whatsapp/health` | Status service/WhatsApp untuk Superadmin |
| `GET/POST` | `/admin/consent-texts` | Kelola versi teks persetujuan data (Superadmin) |

### 10.4 Contoh payload dan respons [USUL TEKNIS]

Pembuatan sesi oleh petugas:

```json
{
  "doctor_id": 12,
  "branch_id": 1,
  "starts_at": "2026-11-20T08:00:00+07:00",
  "ends_at": "2026-11-20T09:00:00+07:00",
  "capacity": 5
}
```

Ringkasan polling untuk komponen antrean (pasien tidak boleh menerima data sensitif pasien lain):

```json
{
  "session_id": 105,
  "version": 17,
  "updated_at": "2026-11-20T08:12:03+07:00",
  "capacity": 5,
  "remaining_capacity": 1,
  "current_queue_number": 3,
  "my_queue_number": 4,
  "my_status": "waiting"
}
```

**Kontrak error usulan:** HTTP 401 (belum login), 403 (tidak diizinkan), 404 (tidak ditemukan dalam scope), 409 (konflik kuota/versi/status), 422 (input tidak valid), 429 (rate limited), 503 (service sementara gagal). Pesan tidak boleh mengungkap data privat yang tidak sah. [diubah DL-35 (D-10): kode tidak memakai 409. Pelanggaran aturan bisnis (kuota penuh, pendaftaran ganda, lewat batas pembatalan) dikembalikan sebagai **422** `ValidationException`; konflik versi persetujuan perubahan medis (§7.4) bukan galat HTTP, melainkan status permintaan `conflict`.]

### 10.5 Kontrak internal Laravel -> Baileys [USUL TEKNIS]

- `POST /internal/messages/send-otp` dengan `request_id`, tujuan nomor terformat, pesan OTP, dan signature rahasia.
- `GET /internal/health` mengembalikan health service dan status koneksi `connected/disconnected/needs_pairing` tanpa membocorkan sesi.
- Laravel menerima acknowledgement pengiriman dengan `request_id` sama, dan tidak menyamakan `accepted` dengan `delivered` tanpa bukti.
- Payload dan response jangan masuk access log berisi OTP. Hapus/masking isi pesan serta nomor pribadi di log umum.
- QR pairing hanya tampil untuk staf berkewenangan teknis, tidak untuk pasien/asisten biasa.

## 11. Desain Halaman dan Pengalaman Pengguna

### 11.1 Portal pasien

| Halaman | Komponen dan tindakan wajib |
|---|---|
| Beranda/jadwal | Pilih cabang, dokter, tanggal; lihat sesi, kuota tersedia, status penuh; informasikan kapan sesi berlangsung |
| Daftar akun | Nama, nomor HP, password, centang persetujuan data; ringkas, responsif, tanpa OTP |
| Anggota keluarga | Daftar pasien dalam akun beserta No. RM; tambah anggota; lengkapi identitas opsional |
| Login | Nomor HP dan password; lupa password |
| Ganti password pertama | Mengunci akses fitur lain bagi akun sementara sampai selesai |
| Dashboard pasien | Booking terdekat **seluruh anggota keluarga**, status persetujuan, nomor antrean, nomor sedang dilayani, status, pengingat kontrol |
| Detail booking | Nama pasien, lokasi, dokter, sesi, status persetujuan, nomor antrean, status, cancel/reschedule sesuai cutoff |
| Riwayat kunjungan | Daftar kunjungan serta catatan yang memang boleh dilihat pasien |
| Tindak lanjut | Rekomendasi dan jadwal kontrol berikutnya |
| Profil | Lengkapi informasi tambahan, ubah password, permintaan perubahan nomor HP [diubah D-68 (rujuk AUTH-14): pasien mengubah nomor HP sendiri di Pengaturan, langsung berlaku setelah konfirmasi password; tidak ada alur permintaan ke petugas. Nomor HP profil self ikut berubah.] |
| Notifikasi | [diubah D-19, DL-53 (D-31): tidak ada halaman Notifikasi terpisah] Panel daftar pesan dalam aplikasi yang dibuka dari lonceng di bar atas (20 notifikasi terbaru); ditandai telah dibaca satu per satu atau sekaligus |

### 11.2 Dashboard asisten

| Halaman | Komponen dan tindakan wajib |
|---|---|
| Onboarding assignment | Terima invite, isi atau konfirmasi toleransi keterlambatan dokter, atur jadwal dokter yang di-assign; wajib diselesaikan |
| Persetujuan pendaftaran | Daftar pendaftaran Menunggu Persetujuan (dengan pengingat untuk sesi hari ini/berjalan), setujui/tolak dengan alasan; aksi massal "Setujui yang dipilih" dengan konfirmasi, baris yang tidak dapat disetujui dilewati dan dilaporkan [D-271] |
| Dokter/cabang tugas | Daftar dokter dan cabang yang ditangani |
| Pengelolaan jadwal | Jadwal rutin, pengecualian, generasi sesi otomatis, ubah sesi/kuota |
| Pendaftaran walk-in | Cari pasien/akun keluarga, buat akun sementara, tambah anggota keluarga, atau booking tanpa akun; pilih sesi; bila penuh tampil sesi alternatif |
| Dashboard antrean | Check-in, nomor dilayani, panggil berikutnya, reorder, status terlambat, **rekomendasi tidak hadir**, tandai tidak hadir kapan saja (juga massal untuk baris terpilih lewat "Tandai tidak hadir" dengan konfirmasi, baris yang tidak dapat ditandai dilewati dan dilaporkan [D-271]), restore terlambat |
| Catatan & lampiran | Data administrasi dan identitas pasien, upload file privat, request edit klinis/odontogram atau edit terdelegasi |
| Permintaan perubahan | Status pending/approved/rejected beserta alasan |
| Laporan | Filter dan ekspor harian/mingguan/bulanan |

### 11.3 Dashboard dokter

| Halaman | Komponen dan tindakan wajib |
|---|---|
| Praktik saya | Jadwal dan sesi sendiri di tiap cabang, durasi sesi, kuota, **toleransi keterlambatan**, modifikasi manual |
| Undangan asisten | Buat invite/kode join, pantau status, cabut assignment/delegasi |
| Persetujuan pendaftaran | Sama seperti asisten; wajib tersedia untuk dokter tanpa asisten |
| Antrean saya | Seluruh fungsi dashboard antrean asisten (check-in, panggil, terlambat, tidak hadir) |
| Kunjungan pasien | Riwayat terkait **termasuk dari dokter lain**, catatan pemeriksaan, **odontogram**, rekomendasi dan kontrol |
| Approval klinis | Bandingkan perubahan sebelum/sesudah, setujui/tolak dengan audit |
| Delegasi kewenangan | Beri/cabut permission klinis spesifik kepada asisten terkait |
| Visibilitas data | Tentukan bagian catatan/lampiran yang ditampilkan pasien |
| Laporan dokter | Hanya data dalam scope dokter/cabang |

### 11.4 Dashboard Superadmin dan Admin opsional

- Manajemen akun dan status pengguna, dokter, asisten, lokasi/cabang, role dan permission.
- Konfigurasi default kapasitas, parameter sistem yang aman, dan monitoring layanan.
- **Kelola teks persetujuan data dan pemberitahuan privasi**: ubah, simpan sebagai versi baru, dan aktifkan [Q64].
- Status koneksi Baileys dan permintaan re-pairing terbatas.
- Audit log serta riwayat perubahan permission dan aktivitas penting. [dirinci D-250: dokter dan asisten melihat riwayat perubahan praktiknya sendiri, lihat §4.2] [diubah D-242 butir 3d, D-244 butir 5 + P7: Admin cabang hanya melihat catatan yang berkaitan dengan cabangnya (jenis operasional, tanpa log medis)]
- Laporan agregat lintas cabang sesuai hak akses.
- **Akses teknis tingkat tinggi tidak otomatis membenarkan membaca/mengubah isi klinis**; tetap memerlukan permission dan dasar akses eksplisit.

### 11.5 Prinsip UI/UX dan aksesibilitas

- Gunakan label bahasa Indonesia yang konsisten, mis. **Menunggu Persetujuan, Ditolak, Terdaftar, Menunggu, Sedang Diperiksa, Selesai, Terlambat, Tidak Hadir, Dibatalkan**.
- Tampilkan waktu dalam zona lokasi klinik dengan tanggal lengkap, terutama saat reschedule dan cutoff.
- Kuota, status booking, dan nomor dilayani diberi indikator **terakhir diperbarui** serta pesan bila koneksi gagal.
- Status antrean menggunakan label teks, **bukan hanya warna**; tombol kritik seperti batal/pindah meminta konfirmasi.
- Password tidak pernah ditampilkan kembali; login awal akun sementara memaksa ganti password melalui alur khusus.
- Gunakan loading/skeleton pada polling pertama, dan hindari perubahan scroll/fokus saat komponen diperbarui.
- Tampilkan kesalahan validasi di dekat field. Pastikan navigasi keyboard, kontras, dan tampilan ponsel memadai.
- Tampilan antrean di akun pasien tidak menampilkan identitas pasien lain; cukup nomor antrean dan status agregat. (Layar TV antrean publik dikeluarkan dari scope [Q59].)
- Di akun keluarga, setiap booking/notifikasi selalu menyebut **nama pasien** yang bersangkutan agar tidak tertukar antaranggota keluarga.

---
## 12. Keamanan, Privasi, dan Audit

### 12.1 Keamanan autentikasi

- Simpan password menggunakan **hash password yang sesuai Laravel**, bukan plaintext atau enkripsi yang dapat dibalik.
- Semua fitur dan file sensitif hanya dilayani setelah autentikasi, otorisasi per role **dan** per konteks data.
- Terapkan rate limit pada login, permintaan OTP, verifikasi OTP, invite join, dan perubahan password. [sudah diterapkan untuk invite join: 5 percobaan/menit per akun, jalur M11, D-238 butir 1, D-249]
- Password reset membatalkan atau merotasi sesi yang relevan; gunakan token reset sekali pakai dan masa berlaku pendek.
- Simpan OTP sebagai hash dan jangan pernah memasukkannya ke log audit, respons API setelah penerbitan, pesan error, atau hasil ekspor.
- Konten klinis dan data pasien tidak boleh muncul di notifikasi umum atau log error tanpa alasan pemrosesan yang sah.
- Terapkan CSRF protection untuk autentikasi berbasis cookie dan pastikan cookie sesi memiliki atribut keamanan yang sesuai ketika HTTPS aktif.

### 12.2 Risiko kritis dari keputusan password sementara [DISEPAKATI]

**Keputusan produk tetap:** semua akun pasien yang dibuat oleh asisten, dokter, atau Superadmin menerima **password sementara yang sama: `12345678`**, lalu harus menggantinya saat login pertama. **Registrasi mandiri tidak mewajibkan verifikasi nomor HP.**

**Risiko:** siapa pun yang mengetahui nomor HP pasien dan password default dapat mencoba login **lebih dulu daripada pasien**. Memaksa pergantian password setelah berhasil login **tidak cukup** untuk membuktikan bahwa yang login adalah pasien sebenarnya. Karena itu, pendekatan tersebut tidak boleh dinyatakan aman hanya karena ada flag `must_change_password`.

**Kontrol minimal yang dapat diterapkan segera (tidak mengubah password pilihan pengguna):**

1. Simpan password default hanya sebagai hash, tidak pernah menyimpan atau mengirim plaintext di database/log; hindari mencetak password dalam laporan.
2. Saat akun sementara digunakan, batasi semua menu selain proses **aktivasi/pemulihan identitas** dan penggantian password; jangan tampilkan data medis, file, atau riwayat sebelum identitas dibuktikan.
3. Batasi percobaan login dan aktivitas dari perangkat/IP yang mencurigakan.
4. Audit pembuatan akun sementara, percobaan aktivasi, perubahan password, dan reset manual.
5. Dapatkan bukti kepemilikan/identitas melalui kanal atau proses yang disetujui klinik **sebelum** membuka data pasien.

**[DISEPAKATI Q53 - RISIKO DITERIMA KLINIK]** Pihak klinik memutuskan **tetap memakai `12345678`** sebagai password sementara, dengan kontrol utama berupa **kewajiban mengganti password saat login pertama**. Tidak ada langkah verifikasi identitas tambahan pada aktivasi. Risiko pengambilalihan akun sebelum pasien login pertama kali **tetap ada** dan dicatat sebagai risiko yang diterima secara sadar (R-01). Kontrol minimal 1-4 di atas tetap diterapkan. [USUL TEKNIS] Petugas menyarankan pasien segera login dan mengganti password di klinik saat akun dibuat, sehingga jeda waktu risiko menjadi sangat singkat.

### 12.3 Pemulihan akun secara manual oleh asisten

[DISEPAKATI Q26] Pasien dapat menghubungi **asisten** bila OTP gagal. [USUL TEKNIS] Operasionalnya:

1. Asisten membuka tiket/permintaan reset akun dari dashboard berizin.
2. Asisten memeriksa identitas pasien dengan cara yang tidak mengandalkan pengetahuan nomor HP saja.
3. Asisten mencatat cara pemeriksaan identitas, waktu, dan alasan reset, tanpa menaruh foto identitas sensitif secara sembarangan.
4. Sistem menyediakan jalur pemulihan terbatas (misalnya token aktivasi/reset sekali pakai) dan mengharuskan pasien membuat password baru.
5. Semua aktivitas terekam dan pasien mendapat pemberitahuan in-app bila akun dapat diakses.

**[DISEPAKATI v1.3, D-24 — menjawab OQ-02]** Tidak ada SOP verifikasi baku. Password **pasien** boleh direset oleh **dokter, asisten, dan Superadmin**; password **dokter dan asisten** direset oleh Superadmin. Cara memeriksa identitas ditentukan sendiri oleh yang mereset; setiap reset manual **wajib** mengisi teks bebas singkat "cara verifikasi" dan "alasan", keduanya tercatat di log audit. [diubah D-220 butir 1 dan D-221 (menggantikan D-204 butir 2): password akun berperan staf (dokter, asisten, Admin, Superadmin) direset menurut aturan UserPolicy. Akun sendiri tidak dapat direset siapa pun (D-204 butir 1). Superadmin utama tidak dapat disentuh siapa pun; Superadmin lain tidak dapat menyentuh Superadmin utama; pemegang users.manage yang bukan Superadmin hanya boleh terhadap akun non-Superadmin.] [diubah D-242 butir 3c, D-244 butir 2 + P3/P4, MT-T10.4-03: **Admin** memegang `users.manage` terbatas cabangnya — hanya reset password dan nonaktif/aktifkan akun **dokter dan asisten di cabangnya**; akun pasien tetap lewat halaman pasien petugas; pemegang izin langsung non-Admin tetap global]

### 12.4 Keamanan informasi medis dan pengelolaan file

- Lokasi file **privat**, tidak memakai path publik langsung. Kontrol setiap permintaan download/preview di server.
- Validasi tipe berkas berdasarkan isi dan MIME, batasi ukuran 10 MB, sanitasi nama file, hindari file executable.
- Gunakan signed URL berumur pendek jika sistem memerlukan akses file melalui storage terpisah.
- Catat upload, perubahan visibilitas, download sensitif, dan penghapusan sesuai ketentuan audit.
- Pisahkan field *ringkasan untuk pasien* dari *catatan internal* agar tidak bocor melalui serialisasi JSON atau ekspor.
- Supervisor teknis dengan hak konfigurasi belum tentu sah membaca konten medis; penerapan RBAC harus tetap menerapkan prinsip kebutuhan akses minimal.
- Lindungi rahasia Baileys dan database di luar repositori.

### 12.5 Audit trail minimum

| Peristiwa | Data audit minimal |
|---|---|
| Login/aktivasi/reset akun | User, waktu, hasil, metode (tanpa password/OTP) |
| Undang, terima, cabut asisten | Dokter, asisten, cabang, aksi, waktu |
| Perubahan permission/delegasi | Pemberi, penerima, permission, scope, sebelum/sesudah |
| Buat/ubah jadwal/kuota | Aktor, dokter, cabang, sesi, nilai sebelum/sesudah |
| Booking/cancel/reschedule | Aktor, sumber online/offline, sesi lama/baru, alasan override |
| Reorder/status antrean | Aktor, antrean, status/posisi lama/baru, alasan |
| Ubah catatan medis | Dokter/asisten, visit, field yang berubah, versi, metode direct/delegasi/approval |
| Approval medis | Peminta, reviewer dokter, keputusan, alasan, waktu |
| Upload/unduh/publikasi file | Aktor, file, pasien/kunjungan, jenis aksi, waktu |
| Ekspor laporan | Pembuat ekspor, scope, filter, format, waktu |

**[USUL TEKNIS]** Audit log dapat menyimpan nilai sebelum/sesudah untuk data operasional. Untuk informasi klinis sensitif, simpan perubahan secara terlindungi dengan akses audit ketat; jangan mencatat password, OTP, token, atau payload rekam medis mentah di log aplikasi umum. Log keamanan yang perlu dipertahankan harus mempunyai retensi dan kontrol akses yang jelas.

### 12.6 Kepatuhan dan penilaian legal

Dokumen SRS merujuk pada **ISO/IEC 25010**, **OWASP ASVS**, **UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi**, dan **Permenkes No. 24 Tahun 2022 tentang Rekam Medis**. Referensi tersebut menjadi *requirement baseline*, **bukan bukti otomatis bahwa implementasi sudah patuh**. [TERBUKA] Klinik perlu menetapkan dan meninjau: pemberitahuan privasi dan dasar pemrosesan, pengendali/prosesor data, hak akses pasien, retensi dan pemusnahan arsip, prosedur insiden, serta persyaratan sistem rekam medis bila aplikasi benar-benar menangani data medis riil. Penggunaan Baileys dan pemrosesan nomor WhatsApp juga harus masuk kajian privasi dan risiko layanan pihak ketiga.

### 12.7 Draf teks persetujuan data pasien [DISEPAKATI Q64 - DRAF]

**Status:** draf dari tim untuk keperluan development. Teks resmi dapat diubah kapan saja oleh **Superadmin melalui aplikasi** (OPS-09), tanpa perlu mengubah kode. Draf ini **belum** merupakan hasil telaah hukum; sebelum data pasien nyata digunakan, klinik disarankan meninjau teks final terhadap UU No. 27 Tahun 2022 (PDP) dan Permenkes No. 24 Tahun 2022.

**Label centang pada form registrasi:**

> ☐ Saya telah membaca dan menyetujui **Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi** {nama klinik}.

*(v1.5 [D-278 butir 3, D-280]: {nama klinik} = nilai `APP_NAME`, bawaan "Klinik Gigi Dr. Edrizal", dibaca dari props bersama `name` di `resources/js/pages/auth/register.tsx`. Sebelumnya tertulis "Poli Gigi Klinik Dr. Edrizal Anis". Isi pemberitahuan di bawah tidak berubah.)*

**Isi pemberitahuan (ditampilkan saat tautan dibuka):**

> **Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi**
>
> Dengan membuat akun dan mencentang persetujuan ini, saya menyatakan bahwa:
>
> 1. **Data yang diberikan.** Saya memberikan data pribadi saya, dan data anggota keluarga yang saya daftarkan melalui akun ini, secara sukarela kepada Poli Gigi Klinik Dr. Edrizal Anis ("Klinik"). Data tersebut dapat meliputi nama, nomor HP, data identitas (seperti NIK, tanggal lahir, jenis kelamin, alamat), data pendaftaran dan antrean, serta data kesehatan gigi dan mulut yang dicatat oleh tenaga medis.
> 2. **Tujuan penggunaan.** Data digunakan untuk: (a) pendaftaran, penjadwalan, dan antrean; (b) pelayanan pemeriksaan dan perawatan gigi; (c) pencatatan rekam medis; (d) tindak lanjut dan jadwal kontrol; (e) pemulihan akun melalui kode OTP WhatsApp; dan (f) laporan operasional internal Klinik.
> 3. **Perlindungan dan akses.** Data disimpan secara aman dan hanya dapat diakses oleh dokter dan petugas Klinik yang berwenang sesuai tugasnya. Klinik tidak menjual data saya dan tidak memberikannya kepada pihak lain, kecuali diwajibkan oleh peraturan perundang-undangan.
> 4. **Anggota keluarga.** Jika saya mendaftarkan anggota keluarga, saya menyatakan berwenang melakukannya (sebagai orang tua/wali atau telah mendapat izin dari yang bersangkutan) dan memahami bahwa informasi pendaftaran dan ringkasan pemeriksaan mereka akan tampil di akun saya. Anggota keluarga dapat meminta dipindahkan ke akun sendiri melalui petugas Klinik.
> 5. **Hak saya.** Saya berhak mengakses, memperbaiki, dan meminta informasi atas data saya, serta menarik persetujuan ini, sesuai ketentuan hukum yang berlaku. Penarikan persetujuan tidak menghapus rekam medis yang wajib disimpan Klinik menurut peraturan.
> 6. **Perubahan.** Klinik dapat memperbarui pemberitahuan ini. Jika ada perubahan, saya akan diminta membaca dan menyetujui versi terbaru.
> 7. **Kontak.** Pertanyaan atau permintaan terkait data pribadi dapat disampaikan kepada petugas Klinik di [alamat klinik] atau [nomor kontak klinik].

**Aturan teknis:**

- Setiap teks memiliki **nomor versi**; hanya satu versi yang aktif.
- Persetujuan pengguna disimpan bersama versi teks yang disetujuinya, waktu, dan alamat IP.
- [USUL TEKNIS] Jika Superadmin mengaktifkan versi baru, pengguna diminta menyetujui ulang saat login berikutnya sebelum melanjutkan.
- Akun yang dibuat petugas menyetujui teks ini saat login pertama, bersamaan dengan penggantian password sementara.

## 13. Kebutuhan Nonfungsional dan KPI

| ID | Aspek | Requirement / target | Cara validasi |
|---|---|---|---|
| NFR-01 | Responsif | Berfungsi di browser ponsel dan desktop modern | Pengujian manual viewport dan keyboard |
| NFR-02 | Registrasi/login | Pengguna dapat menyelesaikan dalam <=4 menit (ER-1.1) | Task-based usability test |
| NFR-03 | Booking | Pilih dokter-sesi-konfirmasi <=4 menit (ER-1.2) | Task-based usability test |
| NFR-04 | Halaman jadwal | <=3 detik untuk 50 pengguna bersamaan (ER-1.3) | Load test, metrik p95 dan detail perangkat uji dicatat |
| NFR-05 | Konsistensi kuota | 100% booking melebihi kuota ditolak (ER-2.1) | Uji beban dan request paralel |
| NFR-06 | Freshness sisa kuota | Terlihat di klien aktif <=3 detik (ER-2.2) | Ukur dari commit hingga tampilan kedua berubah |
| NFR-07 | Refresh parsial | Polling 2 detik antrean/kuota; sekitar 10 detik area lain | Network tab, test UI tanpa full reload |
| NFR-08 | Dashboard | Rekap tampil <=5 detik (ER-3.1) | Uji data realistis dan throughput |
| NFR-09 | Efisiensi rekap | Maksimal 30 menit/hari (ER-3.1) | Pengamatan kerja petugas saat pilot |
| NFR-10 | Keamanan transport | HTTPS dengan TLS >=1.2 untuk akses non-lokal pengguna | Periksa sertifikat/protokol di test/prod |
| NFR-11 | Password | Hash aman, perlindungan login, forced change untuk akun sementara | Uji database, kontrol endpoint, tes negatif |
| NFR-12 | Otorisasi | Hak akses role + scope + delegasi + visibility diterapkan di server | Test IDOR, silang cabang, pasien lain, dokter lain |
| NFR-13 | Lampiran medis | File privat, tipe terbatas, <=10 MB, akses terotorisasi | Upload negatif, akses URL langsung, unduh tanpa izin |
| NFR-14 | Keandalan | Timeout, retry terbatas, status kesalahan jelas untuk Baileys dan polling | Simulasi service down/putus/reconnect |
| NFR-15 | Keutuhan audit | Perubahan medis, jadwal, antrean, izin, reset dan ekspor terlacak | Cek event log setelah tiap aksi |
| NFR-16 | **Dihapus v1.3 (D-26)** | - | - |
| NFR-17 | Privasi | Portal pasien tidak memunculkan catatan/file yang disembunyikan dan data pasien lain | Uji API dan serialisasi respons |
| NFR-18 | Penggunaan data | Tidak ada data pasien nyata pada setup lokal yang belum diamankan | Pemeriksaan environment dan fixture |

**Kondisi uji perlu dicatat:** perangkat/browser, koneksi jaringan, jumlah pengguna, volume data, server, waktu server dan klien, pola beban, serta metrik median dan p95. Hasil satu kali uji pada localhost tidak cukup untuk membuktikan SLA pada lingkungan klinik yang berbeda.

## 14. Pengujian dan Acceptance Criteria

### 14.1 Trace test case dari Laporan Akhir SRS [SUMBER]

| TC sumber | ER | Skenario yang sudah tertulis di PDF | Ekspektasi pengujian PRD |
|---|---|---|---|
| **TC-01** | ER-1.2 | Pendaftaran dari pilih dokter, pilih sesi hingga konfirmasi | Selesai <=4 menit, data booking valid |
| **TC-02** | ER-2.1 | Menolak pasien ke-6 ketika kuota 5 | Pasien ke-6 ditolak, total tetap 5 **untuk sesi dengan kapasitas 5** |
| **TC-03** | ER-2.3 | Menolak pendaftaran ganda, membatalkan >1 jam sebelum sesi, menolak <1 jam | Tepat satu booking aktif/sesi, kuota dilepas saat pembatalan sah |
| **TC-04** | ER-3.1 | Rekap pendaftaran harian otomatis | Data sesuai sumber, tampil <=5 detik, rekap <=30 menit |
| **TC-05** | ER-3.2 | HTTPS/TLS, hash password, akses role | Transport aman, password bukan plaintext, akses klinis dibatasi |

**Penting:** PDF mencentang lima skenario tersebut sebagai **lulus**, tetapi PRD mengharuskan pengujian kembali pada implementasi Laravel + React yang dibangun. Test case awal bukan bukti fitur baru seperti multi-dokter, cabang, Baileys, undangan, approval klinis, upload dan polling sudah diuji.

### 14.2 Test case tambahan wajib

| TC baru | Skenario | Hasil yang diharapkan |
|---|---|---|
| TC-06 | Registrasi mandiri dengan 3 field dan login nomor HP | Akun terbentuk tanpa OTP; login berhasil; data tambahan opsional |
| TC-07 | Dua nomor HP dalam variasi format yang sama | Tidak membuat akun login ganda |
| TC-08 | Petugas membuat akun dengan password `12345678` | Password tersimpan hash; akses sebelum ganti password dibatasi |
| TC-09 | Simulasi penyerang tahu HP + password sementara | Kontrol minimal (paksa ganti password, batas login, audit, menu terkunci sebelum ganti) berjalan; risiko sisa tercatat sebagai risiko diterima (R-01) |
| TC-10 | Petugas booking pasien tanpa akun | Masuk kuota dan laporan yang sama; dapat ditautkan kemudian secara sah |
| TC-11 | Banyak dokter dan cabang | Jadwal terpisah per dokter/cabang; tidak bocor antar scope |
| TC-12 | Dokter membuat invite dan asisten menerima | Assignment baru muncul; asisten tidak dapat akses sebelum diterima |
| TC-13 | Onboarding assignment tanpa toleransi/jadwal | Sistem menolak penyelesaian onboarding |
| TC-14 | Asisten A set toleransi 15 menit, lalu asisten B mengubah menjadi 30 menit | Hanya satu nilai berlaku (30 menit) untuk dokter tersebut; riwayat perubahan mencatat A dan B |
| TC-15 | Jadwal rutin + pengecualian + sesi otomatis + edit manual | Sesi sesuai jadwal dan perubahan terotorisasi |
| TC-16 | Ubah kapasitas 5 menjadi angka lain | Semua batasan booking mengikuti kapasitas aktual baru |
| TC-17 | Puluhan request paralel ke satu slot tersisa | Hanya satu booking berhasil; tidak overbooking |
| TC-18 | Dua request booking oleh pasien yang sama | Maksimal satu booking aktif pada sesi itu |
| TC-19 | Cancel tepat 60 menit sebelum sesi dan sesudah cutoff | Tepat batas diizinkan; sesudahnya ditolak |
| TC-20 | Reschedule saat sesi target hampir penuh | Tidak kehilangan booking lama bila transfer gagal |
| TC-21 | Reorder antrean dan ubah nomor sedang dilayani | Perubahan disimpan, muncul di akun pasien tanpa reload |
| TC-22 | Pasien tidak hadir saat dipanggil | Antrean berikutnya dapat dilayani tanpa terhenti |
| TC-23 | Pasien terlambat dipulihkan | Masuk antrean sesuai keputusan asisten dan audit tersedia |
| TC-24 | Sesi berjalan, pasien belum check-in melewati toleransi dokter | Status otomatis Terlambat; muncul rekomendasi Tidak Hadir; status Tidak Hadir **tidak** berubah tanpa konfirmasi petugas |
| TC-25 | Asisten edit diagnosis tanpa delegasi | Hanya mengajukan request; isi utama tidak berubah sebelum approval |
| TC-26 | Dokter approve/reject usulan perubahan | Aksi sekali saja, informasi sebelum/sesudah dan alasan tercatat |
| TC-27 | Dokter mengubah data langsung | Langsung tersimpan dengan versi dan audit log |
| TC-28 | Dokter memberi dan mencabut delegasi medis | Hak edit hanya untuk field, scope dan periode yang diberikan |
| TC-29 | Upload banyak JPG/PNG/PDF sampai 10 MB dan file tidak valid | File benar diterima privat; format/ukuran salah ditolak |
| TC-30 | Pasien meminta berkas/catatan tersembunyi atau milik pasien lain | Backend menolak, tidak hanya menyembunyikan tombol |
| TC-31 | Realtime komponen via polling 2 detik | Tampilan nomor/kuota berubah tanpa full reload, diuji target <=3 detik |
| TC-32 | Baileys disconnected / WhatsApp logout | Retry terbatas; status ditampilkan, fallback bantuan asisten |
| TC-33 | OTP expired, percobaan ke-6, resend terlalu cepat | Semua request yang melanggar ditolak |
| TC-34 | Reset manual oleh asisten | Pemeriksaan identitas, audit dan jalur reset aman dilakukan |
| TC-35 | Laporan filter per hari/minggu/bulan/dokter/cabang/status | Angka dan ekspor PDF/CSV/XLSX konsisten |
| TC-36 | Akses lewat ID URL di luar doctor/branch scope | 403/404, tidak ada data yang bocor |
| TC-37 | **Dihapus v1.3 (D-26)** | - |
| TC-38 | Load test 50 pengguna bersamaan | Halaman jadwal <=3 detik sesuai skenario uji |
| TC-39 | Pemilik akun menambah 2 anggota keluarga dan mendaftarkan ketiganya ke sesi yang sama | Ketiga pendaftaran diterima (berbeda pasien); masing-masing punya No. RM; semua tampil di akun |
| TC-40 | Pasien mendaftar di beberapa sesi berbeda | Semua pengajuan berstatus Menunggu Persetujuan dan memakai kuota masing-masing sesi |
| TC-41 | Petugas menyetujui dan menolak pendaftaran | Disetujui: nomor antrean terbit; ditolak: kuota kembali tepat satu kali, pasien menerima notifikasi |
| TC-42 | Pendaftaran masih menunggu saat sesi dimulai, lalu sampai sesi selesai | Masih dapat disetujui selama sesi; otomatis batal saat sesi selesai dan pasien diberi tahu |
| TC-43 | Booking disetujui saat sesi sudah berjalan | Batas terlambat dihitung dari waktu persetujuan |
| TC-44 | Petugas menandai Tidak Hadir sebelum batas toleransi | Diizinkan (override), tercatat di log, antrean lanjut |
| TC-45 | Walk-in ketika kuota penuh | Booking melebihi kuota ditolak; sistem menampilkan sesi alternatif yang tersedia |
| TC-46 | Booking untuk sesi 12 bulan ke depan dan lebih dari 12 bulan | 12 bulan diterima; di luar batas ditolak/tidak ditampilkan |
| TC-47 | Registrasi tanpa centang persetujuan data | Akun tidak dibuat; dengan centang, persetujuan tercatat |
| TC-48 | Odontogram: isi kondisi per gigi dan permukaan, kunjungan berikutnya | Data tersimpan per kunjungan; kunjungan berikutnya menampilkan kondisi terakhir; tersembunyi dari pasien secara default |
| TC-49 | Pembuatan No. RM bersamaan (paralel) | Tidak ada No. RM ganda; format `RM-YYYY-NNNNN` |
| TC-50 | Dokter tanpa asisten menjalankan jadwal, persetujuan, dan antrean | Seluruh alur berjalan tanpa assignment asisten |
| TC-51 | Dokter membuka riwayat pasien dari dokter lain | Dapat dibaca, tidak dapat diubah, akses tercatat |
| TC-52 | Petugas memindahkan anak dari akun ibu ke akun sendiri | No. RM dan seluruh riwayat ikut pindah; akun ibu tidak lagi melihat data anak; tercatat di audit |
| TC-53 | Superadmin mengubah teks persetujuan data | Versi baru aktif; persetujuan lama tetap terikat versi lama; pengguna diminta menyetujui ulang saat login berikutnya |
| TC-54 | Petugas membuat pendaftaran untuk pasien | Pendaftaran langsung berstatus Terdaftar (tanpa Menunggu Persetujuan) dan mendapat nomor antrean |

### 14.3 UAT (User Acceptance Test)

UAT dilakukan **bersama pihak klinik**, minimal dokter PIC dan asisten pengguna, dengan skenario nyata menggunakan data uji yang aman. UAT bukan hanya demontrasi tampilan; petugas menjalankan sendiri alur booking, walk-in, pembuatan sesi, panggil antrean, late/no-show, catatan klinis, permintaan approval, ekspor, dan pemulihan akun.

**Bukti minimum:** daftar skenario beserta langkah, hasil aktual, tanggal, penguji, perangkat, versi build, bug yang tersisa, serta berita acara penerimaan/penolakan. Berdasarkan PMP, produk diterima setelah review stakeholder, perbaikan temuan, dan berita acara serah terima. Jangan menuliskan "UAT telah lulus" sebelum hasil tersebut benar-benar ada untuk build ini.

## 15. Rencana Implementasi, Migrasi, dan UAT

### 15.1 Tahapan kerja (berdasarkan WBS PMP, diperkaya kebutuhan teknis)

| Tahap | Kelompok pekerjaan | Output minimum |
|---|---|---|
| A. Persiapan dan analisis | Validasi PRD, SOP klinik, risiko password/privasi, peran, diagram, backlog | PRD baseline dan acceptance criteria yang disetujui |
| B. Infrastruktur lokal | Laravel React Starter Kit, MySQL, seeder, permission, queue, Baileys service lokal | Development stack berjalan dari README |
| C. Pondasi akun dan organisasi | Login/registrasi, akun sementara, role, cabang, dokter, undangan asisten, onboarding wajib | Modul akun + organisasi teruji |
| D. Penjadwalan dan booking | Jadwal rutin/khusus, generasi sesi, kapasitas dinamis, booking online/offline, cancel/reschedule | Ketersediaan sesi dan anti-overbooking teruji |
| E. Antrean | Nomor otomatis/manual, check-in, panggil/skip, late/no-show, polling parsial | Operasional antrean end-to-end teruji |
| F. Medis dan tindak lanjut | Riwayat, catatan fleksibel, delegasi, approval, lampiran privat, visibilitas, notifikasi | Workflow klinis dan hak akses teruji |
| G. Laporan dan operasional | Dashboard, ekspor, audit, status Baileys | Laporan dan kontrol sistem teruji |
| H. QA dan security | TC-01 sampai TC-54, load test, uji batas akses, simulasi koneksi gagal | Bukti uji, bug log, hasil QA |
| I. UAT dan penerapan | Simulasi di klinik, edukasi petugas, penyesuaian, rencana deploy aman | Berita acara UAT, manual pengguna, rencana go-live |
| J. Serah terima | Dokumentasi instalasi dan operasional, laporan akhir | Source project, konfigurasi aman, manual, laporan dan bukti serah terima |

**Catatan jadwal:** PMP memuat jadwal 2 bulan/62 hari dengan akhir 8 Desember 2026, sementara detail WBS dan anggaran di beberapa tabel tidak konsisten. Tahapan di atas adalah **urutan implementasi**, bukan revisi tanggal atau durasi resmi. Baseline jadwal baru harus direkonsiliasi oleh Project Manager.

### 15.2 Strategi pekerjaan paralel

- Backend dan frontend dapat berjalan paralel setelah kontrak data, role dan endpoint disetujui.
- Pengembangan modul klinis dan file privat dimulai setelah policy/authorization dapat diuji.
- Pemulihan akun/OTP dikembangkan paralel; pemulihan manual tidak menunggu SOP (v1.3, D-24).
- QA dilakukan per modul, bukan hanya di akhir; code review dan dokumen review sebagaimana direncanakan PMP.

### 15.3 Seed, migrasi, dan data uji

1. Seed role Pasien, Asisten, Dokter, Superadmin; Admin bila diperlukan.
2. Seed permission per fitur dan satu Superadmin awal dengan kredensial yang dibangkitkan secara aman. [diubah (usulan PRD §4.1 diadopsi, 10-decision-log §3; D-206): Superadmin awal dibuat lewat php artisan app:create-superadmin dengan kredensial yang diisi operator secara interaktif (tidak dibangkitkan otomatis, tidak ditanam di kode). Di local/testing, DemoDataSeeder juga membuat satu Superadmin fiktif (D-206). v1.6 [D-394]: juga di staging; di production tidak pernah.]
3. Seed organisasi klinik, satu cabang pilot, dan konfigurasi awal kapasitas sesi = 5; dokter dapat ditambah.
4. Gunakan **data pasien fiktif** untuk local development dan pengujian. [v1.6, D-394: juga untuk staging Docker (`toothfairy_staging`); data demo tidak pernah dibuat di production.]
5. Jangan memindahkan data riil manual tanpa persetujuan, pemetaan kualitas data, dan mekanisme perlindungan.
6. Migration database wajib bisa dijalankan ulang di lingkungan bersih dengan instruksi yang konsisten; perubahan skema tidak boleh merusak riwayat kunjungan.

### 15.4 Artefak pengembangan yang harus tersedia

- Source code Laravel/React dan Node.js Baileys terpisah atau dalam monorepo dengan batas service jelas.
- README setup local termasuk queue worker, scheduler, storage, dan troubleshooting Baileys.
- File contoh `.env.example` tanpa secret dan cara provisioning superadmin.
- Database migrations, seeders, policy tests, dan dokumentasi ERD.
- Spesifikasi API polling dan internal Baileys dengan error states.
- Test suites (unit/integration/feature/e2e minimal untuk alur kritis).
- Panduan pengguna pasien, asisten, dokter, Superadmin (termasuk langkah reset manual, D-24); SOP re-pair WhatsApp.
- Laporan QA, bukti UAT, catatan keamanan, dan incident response.

## 16. Risiko, Konflik Sumber, dan Pertanyaan Terbuka

### 16.1 Risiko prioritas

| ID | Prioritas | Risiko | Dampak | Penanganan minimum |
|---|---|---|---|---|
| R-01 | **Kritis - diterima klinik (Q53)** | Password sementara sama `12345678` + tidak ada verifikasi nomor pada pendaftaran | Akun dapat diambil alih sebelum pasien login pertama; kebocoran medis, termasuk data anggota keluarga dalam akun | Paksa ganti password saat login pertama, menu terkunci sebelum ganti, batas login, audit; sarankan pasien login dan ganti password di klinik saat akun dibuat |
| R-02 | Tinggi | Baileys bukan API WhatsApp resmi, session logout/protokol berubah | OTP gagal dikirim | Health monitor, retry terbatas, SOP re-pair, reset lewat asisten setelah cek identitas |
| R-03 | Rendah (terjawab Q42) | Asisten saling mengubah toleransi dokter yang sama | Nilai berganti-ganti tanpa disadari | Satu nilai per dokter, tampilkan nilai aktif + siapa yang terakhir mengubah, riwayat tercatat |
| R-04 | Sedang | Toleransi dihitung dari awal sesi, padahal pasien antrean belakang pada sesi panjang wajar datang lebih siang | Banyak pasien berstatus Terlambat padahal tidak bermasalah | Dampak dibatasi karena Tidak Hadir **tidak otomatis** (Q44); petugas mengatur durasi sesi dan toleransi yang wajar; evaluasi saat UAT |
| R-05 | Tinggi | Booking paralel dan perubahan kapasitas | Overbooking, nomor antrean ganda | Transaction + row lock/constraint + test concurrency |
| R-06 | Tinggi | Kebocoran catatan/file dari API, ekspor atau storage publik | Pelanggaran privasi dan kepercayaan | Policy server, private storage, least privilege, audit download |
| R-07 | Sedang | Polling 2 detik mengakibatkan beban server tinggi | Kinerja jadwal turun, target <=3 detik terlewat | Endpoint ringan, indeks, versi, uji 50 pengguna, tuning |
| R-08 | Sedang | Jadwal dokter mendadak berubah | Pasien sudah booking menjadi terdampak | Jadwal khusus, notifikasi in-app, penanganan booking terdampak |
| R-09 | Sedang | Scope semua fitur pada waktu/biaya yang kecil | Jadwal melewati batas dan QA kurang | Prioritaskan urutan implementasi, validasi kapasitas tim/anggaran, change control |
| R-10 | Sedang | Data pasien offline ganda / salah ditautkan | Duplikasi dan akses pasien salah | Pencarian, penanda offline, pemeriksaan identitas sebelum merge |
| R-11 | Sedang | File medis besar/tidak aman | Storage penuh atau file berbahaya | Limit 10 MB, validasi, private disk, monitoring |
| R-12 | Sedang | Perubahan medis asisten menimpa perubahan dokter terbaru | Hilangnya informasi klinis | Approval berbasis versi, deteksi konflik, audit |
| R-13 | Sedang | Akun keluarga: informasi medis anggota keluarga dewasa terlihat oleh pemilik akun | Privasi anggota keluarga dewasa | Tampilkan jelas di persetujuan data; sediakan pemindahan anggota ke akun sendiri (Q62) |
| R-14 | Sedang | Pendaftaran menumpuk karena belum disetujui petugas | Kuota terlihat penuh padahal belum pasti; pasien menunggu kepastian | Pengingat di dashboard, notifikasi, pembatalan otomatis saat sesi selesai |
| R-15 | Sedang | Pasien memesan banyak sesi sekaligus tanpa batas | Kuota tertahan oleh pendaftaran yang tidak serius | Petugas menyaring lewat persetujuan; laporan pendaftaran ditolak/batal untuk evaluasi |

### 16.2 Pertentangan dan ketidakselarasan sumber yang sengaja dipertahankan

| Topik | Isi PDF / konteks awal | Keputusan PRD / tindakan |
|---|---|---|
| Kuota sesi | SRS MR-2 dan ER-2.1 menyebut maks. **5 pasien per sesi** | **Default 5 tetapi dapat diubah**. Tes ER-2.1 pada sesi kapasitas 5 tetap valid; sistem umum harus menolak di atas kapasitas yang dikonfigurasi. Perubahan requirement dari batas permanen harus dicatat dalam dokumen SRS jika disinkronkan. |
| Refresh kuota | SRS ER-2.2 menargetkan **<=3 detik** | Awalnya diskusi memilih polling 10 detik; akhirnya **2 detik untuk antrean/kuota**, 10 detik untuk nonkritis. Target 3 detik dipertahankan dan wajib diukur. |
| Jumlah dokter | Dokumen banyak menyebut drg. Heidi Mariska | Beliau PIC pihak klinik, bukan satu-satunya dokter; aplikasi mendukung banyak dokter. |
| Registrasi dan keamanan | SRS meminta hash/HTTPS/role; tidak merinci shared password default/no-verification | Diskusi menetapkan password sementara seragam dan registrasi tanpa OTP; ini **risiko baru**, bukan bukti pemenuhan keamanan. |
| Scope klinik | PMP menetapkan satu poli gigi | Pilot satu klinik; sejak awal database mendukung cabang dan banyak dokter. |
| Status uji | SRS menuliskan lima TC lulus | Tidak boleh disimpulkan bahwa fitur baru atau UAT klinik sudah lulus; semua fitur tambahan wajib diuji ulang. |
| Anggaran | PMP: total proyek Rp1.000.000; tabel procurement sendiri Rp600.000 hosting/domain + Rp400.000 database/SSL | Kedua angka tidak boleh otomatis dijumlahkan sebagai biaya tambahan; perlu klarifikasi apakah procurement **sudah termasuk** dalam WBS budget atau perhitungan alternatif. |
| Jadwal dan cost baseline | PMP menyebut 2 bulan/62 hari; tabel pemantauan biaya memakai Bulan 1-3 dan tabel baseline berbeda pembagiannya | Jadwal proyek resmi dan alokasi biaya harus direkonsiliasi sebelum laporan biaya/kemajuan dipakai sebagai baseline. |
| Durasi pekerjaan | Durasi pada Project Schedule dan Cost Estimating PMP berbeda untuk beberapa komponen | Jangan menjadikan keduanya jadwal implementasi final tanpa pengesahan ulang. |
| Judul file pertama | Nama file `SRS_Poli_PROTEIN.pdf` | Isi halaman judul sebenarnya **Laporan Akhir Proyek Teknologi Informasi**, bukan dokumen SRS formal berdiri sendiri; MR/ER di dalamnya tetap dipakai sebagai sumber kebutuhan. |

### 16.3 Keputusan yang masih terbuka (bukan alasan menunda penulisan PRD)

| ID | Pertanyaan tersisa | Usulan arah / konsekuensi jika belum diputuskan | Sebelum tahap |
|---|---|---|---|
| OQ-01 | Bagaimana membuktikan identitas pemilik akun dengan password awal bersama? | **Terjawab v1.1 (Q53):** tetap `12345678` + wajib ganti saat login pertama; risiko diterima klinik. | - |
| OQ-02 | Apa SOP asisten memverifikasi identitas untuk reset manual? | **Terjawab v1.3 (D-24):** tanpa SOP; password pasien boleh direset dokter, asisten, dan Superadmin; password dokter/asisten oleh Superadmin; cara memeriksa identitas ditentukan yang mereset; wajib isian teks bebas "cara verifikasi" + "alasan", tercatat di audit. | - |
| OQ-03 | Jika beberapa asisten punya toleransi berbeda untuk dokter yang sama, nilai mana efektif? | **Terjawab v1.1 (Q42):** satu nilai milik dokter; asisten yang ingin nilai lain mengubah nilai tersebut. | - |
| OQ-04 | Toleransi dihitung dari awal sesi, jam estimasi kedatangan, atau panggilan? | **Terjawab v1.1 (Q43, Q44):** dari awal sesi (atau waktu persetujuan bila disetujui saat sesi berjalan); Tidak Hadir hanya rekomendasi. | - |
| OQ-05 | Batas reschedule mandiri, dan apakah kasus setelah cutoff dapat di-override staf? | Disarankan mengikuti pembatalan (1 jam), override staf dengan alasan. Booking baru hasil reschedule perlu persetujuan; booking lama dipertahankan sampai disetujui **[DISEPAKATI Q61]**. Batas waktu reschedule mandiri masih perlu dikunci. [sementara DL-45: 60 menit; OQ-05 tetap terbuka.] | UAT reschedule |
| OQ-06 | Bagaimana jika kapasitas sesi dikurangi di bawah jumlah booking yang ada? | Tolak perubahan atau minta proses pemindahan/penanganan pasien eksplisit. [sementara dijawab: perubahan kuota di bawah jumlah pendaftar yang memakai kuota ditolak (05 §5.3; 10-decision-log §4). OQ-06 tetap tercatat terbuka.] | UAT jadwal |
| OQ-07 | Jika jadwal dokter berubah sesudah ada booking, siapa menyetujui reschedule massal? | Buat daftar pasien terdampak, hak override dan notifikasi in-app. | UAT jadwal |
| OQ-08 | Lama berlaku invite, single-use/multi-use, dan apakah dokter perlu approve lagi sesudah asisten join? | **Terjawab sebagian v1.3 (D-23):** masa berlaku dipilih dokter saat membuat undangan, 1-30 hari, bawaan 7 hari; satu kode sekali pakai (1 asisten). **Masih terbuka:** perlu approve lagi sesudah join? Usulan: invite bisa dicabut, kedaluwarsa, konfigurasi onboarding tetap wajib. | UAT undangan |
| OQ-09 | Batas edit medan klinis yang didelegasikan vs selalu butuh approval | Disarankan field- dan doctor-scoped; perlu keputusan dokter/klinik. **Bagian masa berlaku terjawab (`10-decision-log.md` D-38): delegasi wajib punya tanggal berakhir.** | UAT medis |
| OQ-10 | Masa retensi, hak pasien atas salinan rekam medis, dan prosedur penghapusan data | Ditentukan setelah telaah UU PDP dan Permenkes terkait, jangan hardcode asumsi. | Go-live data nyata |
| OQ-11 | Nilai minimum/maksimum kapasitas, durasi sesi, dan jumlah hari penerbitan sesi ke depan | **Sebagian terjawab (Q45, Q46):** durasi sesi diatur asisten dokter/dokter; sesi dibuka hingga 12 bulan ke depan. Batas min/maks kapasitas dan durasi tetap di pengaturan tervalidasi. | UAT jadwal |
| OQ-12 | Penanganan pasien offline tanpa akun yang kemudian mengklaim akun atau nomor yang sama | Prosedur verifikasi dan deduplikasi aman, tidak auto-link. | UAT pendaftaran offline |
| OQ-13 | Apakah analitik tindakan memerlukan katalog tindakan baku? | Agar laporan terbanyak valid, disarankan katalog tindakan; dapat dimulai dari entri terstruktur. | UAT laporan |
| OQ-14 | Durasi penyimpanan log, infrastruktur publik dan biaya riil (topik lain di baris ini dikeluarkan dari MVP, D-26) [terjawab sebagian D-220 butir 4 dan D-226: audit log dihapus otomatis setelah 365 hari (harian 03.00 zona klinik), kecuali log medical-records dan medical-files. Infrastruktur publik dan biaya riil tetap terbuka.] | Tetapkan bersama klinik/PM ketika pindah dari lokal ke hosting. | Deployment |
| OQ-15 | Versi runtime, package dan desain API final | Validasi kompatibilitas saat membuat repositori, kunci lockfile. **Terjawab sebagian:** versi runtime dan paket sudah dikunci (`composer.lock`, `package-lock.json`; ringkasan `02-trd.md` §2; `10-decision-log.md` §4); kontrak API final mengikuti `routes/*.php` dan `03-system-design.md` §2.2 (catatan §10). | Awal implementasi |
| OQ-16 | Bolehkah anggota keluarga (mis. anak yang sudah dewasa) dipindahkan ke akun sendiri beserta riwayatnya? | **Terjawab v1.2 (Q62):** boleh, beserta seluruh riwayat, melalui petugas, tercatat di audit. | - |
| OQ-17 | Daftar kondisi gigi final untuk odontogram dan simbol/warnanya | **Terjawab v1.2 (Q63):** daftar kondisi pada ODONTO-02 disetujui. | - |
| OQ-18 | Teks pemberitahuan privasi dan persetujuan data yang resmi | **Terjawab v1.2 (Q64):** draf pada bagian 12.7 dipakai selama development; teks resmi diubah Superadmin melalui aplikasi. Telaah hukum tetap disarankan sebelum data nyata. | Go-live data nyata (teks final) |

---
## 17. Matriks Keputusan Diskusi 1-64

Berikut jejak ringkas keputusan agar developer tidak menebak atau mengulang pertanyaan yang sudah dijawab. **Penomoran sekitar 26-31 sempat bergeser saat pengguna menjawab lebih banyak butir dari pertanyaan sebelumnya; isi jawaban dipetakan menurut substansi, bukan secara paksa menurut angka.** Keputusan yang lebih baru menggantikan opsi awal jika berbeda.

| No. | Topik pertanyaan | Keputusan pengguna yang menjadi baseline |
|---|---|---|
| 1 | Kelengkapan fitur versi pertama | **Seluruh fitur disepakati dibuat langsung**, tidak memilih MVP subset. |
| 2 | Pendaftaran online/offline | Keduanya; untuk pasien offline **staf mendaftarkan**. |
| 3 | Jadwal dan kuota | Jadwal diatur asisten mengikuti SOP klinik; **default kuota 5 tetapi dapat diubah**. |
| 4 | Data pendaftaran awal | Cukup **nomor HP, nama, password**; login menggunakan nomor HP; profil lain bisa diisi belakangan. |
| 5 | Kanal informasi pilot | Informasi/pengingat cukup **di dalam website**. |
| 6 | Role utama | Pasien, Asisten, Dokter; tambah **Superadmin**; sistem menggunakan RBAC. |
| 7 | Nomor dan status antrean | Nomor otomatis tetapi asisten boleh mengatur ulang; pasien melihat nomor sedang dilayani. |
| 8 | Pembatalan dan reschedule | Setuju cutoff pembatalan 1 jam, kuota kembali otomatis, reschedule tersedia, staf boleh menangani kasus khusus. |
| 9 | Catatan medis | **Lengkap bertahap**, field tidak semuanya wajib. |
| 10 | Walk-in | Staf bisa membuat akun maupun booking tanpa akun; saat membuat akun pasien, password sementara awal `12345678` dan wajib diubah. |
| 11 | Admin vs Superadmin | Admin **opsional**; Superadmin ada sejak seeding bersama role Pasien, Asisten, Dokter. |
| 12 | Banyak dokter | Sistem **multi-dokter**; drg. Heidi Mariska adalah PIC pihak klien. |
| 13 | Status antrean | Alur terdaftar, check-in, diperiksa, selesai (serta batal/no-show) disetujui; asisten mengubah status manual, pasien mendapat update. |
| 14 | Lupa password dan HP ganda | Pemulihan melalui bantuan asisten **dan** OTP tersedia. |
| 15 | Visibilitas medis | Dokter dan asisten dengan kewenangan dapat mengatur apa yang dapat dilihat pasien; catatan internal dipisah. |
| 16 | Kebijakan password sementara | **Tetap `12345678`**, sama untuk pasien baru yang dibuat staf. |
| 17 | Kanal OTP | **WhatsApp menggunakan WhiskeySockets/Baileys**. |
| 18 | Cabang | Pilot satu klinik, sistem disiapkan mendukung **lokasi/cabang**. |
| 19 | Lampiran medis | Upload dokumen medis oleh dokter/asisten, **opsional**. |
| 20 | Teknologi | **Laravel-React** + **MySQL**, awalnya berjalan di **local environment**. |
| 21 | Pendekatan Laravel + React | **Laravel React Starter Kit**, bukan proyek REST backend dan SPA terpisah penuh. |
| 22 | Package RBAC | **Spatie Laravel Permission**. |
| 23 | Package lain | Setuju Activitylog, Medialibrary, Excel, DomPDF; dapat ditambah kemudian. (v1.3: satu paket dikeluarkan dari MVP, D-26) |
| 24 | Pembaruan data | Awalnya polling bagian tertentu setiap 10 detik tanpa full page reload; kemudian disesuaikan menjadi **2 detik untuk antrean/kuota**, lainnya ~10 detik. |
| 25 | Arsitektur Baileys dan gagal kirim | **Node.js service terpisah**; setuju rekomendasi OTP 5 menit, 5 percobaan, resend 60 detik, retry terbatas, status koneksi, bantuan asisten jika gagal. |
| 26 | Pemulihan saat OTP gagal total | Pilih **B: pasien menghubungi asisten**, setelah pemeriksaan identitas. |
| 27* | Pembuatan jadwal | Setuju model **gabungan**: jadwal rutin/manual/khusus yang fleksibel. |
| 28* | Target refresh | Tetap ingin **maksimal 3 detik** sesuai ER-2.2. |
| 29* | Konfigurasi keterlambatan | Memilih konfigurasi fleksibel; kemudian diperjelas pada jawaban 33. |
| 30* | Penanganan terlambat dan absen | Status **Terlambat** dan **Tidak Hadir**; asisten dapat restore pasien terlambat; antrean berikutnya tetap berjalan. |
| 31* | Desain cabang | Struktur cabang sejak awal, meski pilot baru satu lokasi. |
| 32 | Polling untuk 3 detik | Pilih **A: polling setiap 2 detik untuk antrean dan kuota**, lainnya 10 detik. |
| 33 | Nilai toleransi keterlambatan | **Bukan default global**; setiap asisten **wajib mengisinya saat pertama di-assign ke dokter X**, bersama pengaturan jadwal praktik. |
| 34 | Default rekam medis yang tampil ke pasien | Setuju ringkasan/tanggal/dokter/rekomendasi/kontrol terlihat; diagnosis detail/catatan internal/lampiran tersembunyi secara default. |
| 35 | Aturan file | Setuju JPG/JPEG/PNG/PDF, 10 MB/file, multi-file, private storage, akses sesuai izin. |
| 36 | Laporan | Setuju laporan harian/mingguan/bulanan, metrik antrean dan pasien, filter, PDF/Excel/CSV; analitik tindakan jika data tersedia. |
| 37 | Assignment dokter-asisten | **Many-to-many**; **dokter** yang membuat kode join atau invite. |
| 38 | Auto-status keterlambatan/no-show | Sistem mengubah otomatis menurut toleransi yang ditentukan, asisten dapat override manual. **Diperbarui Q44:** hanya Terlambat yang otomatis; Tidak Hadir berupa rekomendasi yang dikonfirmasi petugas. |
| 39 | Membuat sesi dari jadwal | Sistem dapat generate otomatis; **asisten atau dokter** dapat mengubah manual. |
| 40 | Hak edit medis asisten | Asisten dapat membuat request **approval dokter** atau menerima **delegasi izin dari dokter**; dokter dapat edit langsung dan semuanya dilog. |
| 41 | Verifikasi nomor HP saat registrasi | **Tidak perlu** verifikasi nomor HP saat pasien daftar akun. |
| 42 | Pemilik nilai toleransi keterlambatan | **Melekat pada dokter**, satu nilai berlaku. Asisten A set 15 menit; asisten B yang ingin 30 menit harus **mengubah** nilai itu menjadi 30. |
| 43 | Definisi terlambat | Sesi sudah berjalan dan pasien belum di-check-in melewati toleransi dokter. Untuk booking yang disetujui saat sesi berjalan, dihitung **sejak waktu persetujuan**. |
| 44 | Tidak hadir | Sistem hanya **memberi rekomendasi** setelah batas waktu; asisten dokter/dokter memutuskan dan dapat **override langsung** menandai Tidak Hadir lalu lanjut ke pasien berikutnya. |
| 45 | Durasi sesi | Diatur oleh asisten dokter/dokter. |
| 46 | Jangkauan pendaftaran | Maksimal **12 bulan ke depan**. |
| 47 | Penutupan pendaftaran online | **Tidak ditutup** selama kuota masih ada. |
| 48 | Satu nomor HP untuk beberapa orang | **Akun keluarga**: satu nomor dapat mendaftarkan lebih dari satu orang; informasinya ter-share ke nomor/akun tersebut. |
| 49 | Pendaftaran di banyak jadwal | Boleh; setiap pendaftaran **wajib disetujui** asisten dokter/dokter. |
| 50 | Kuota saat menunggu persetujuan | **Sudah terpakai**; kembali bila ditolak/dibatalkan. |
| 51 | Pendaftaran belum disetujui saat sesi dimulai | **Pilihan B:** masih bisa disetujui selama sesi berjalan; otomatis batal saat sesi selesai, pasien diberi tahu; ada pengingat di dashboard petugas. |
| 52 | Walk-in saat kuota penuh | Tetap dilayani dengan cara **ditawarkan sesi/jadwal lain** yang tersedia; tidak melebihi kuota. |
| 53 | Password sementara | **Tetap `12345678`**; sistem otomatis meminta ganti password saat login pertama. |
| 54 | Riwayat pasien lintas dokter | Dokter **boleh** melihat riwayat pasien dari dokter lain. |
| 55 | Odontogram dan No. RM | Diserahkan pada rekomendasi tim: odontogram penomoran **FDI** dengan kondisi per gigi/permukaan; No. RM **`RM-YYYY-NNNNN`**. |
| 56 | Data identitas pasien | Opsional; diisi pasien setelah login atau dibantu asisten dokter/dokter. |
| 57 | SATUSEHAT | **Tidak** ada koneksi ke SATUSEHAT. |
| 58 | Persetujuan pasien | **Ditambahkan** persetujuan penyimpanan/pemrosesan data saat registrasi. |
| 59 | Layar TV antrean | **Dihapus** dari scope; bukan objektif utama. |
| 60 | Istilah "asisten dokter/dokter" | Dokter bisa tidak memiliki asisten, sehingga dokter dapat menjalankan semua tugas asisten sendiri. [diganti sebagian D-266: kecuali pendaftaran walk-in dan pengubahan jadwal janji pasien oleh staf] |
| 61 | Usulan teknis v1.1 | **Disetujui:** pendaftaran oleh petugas langsung disetujui; nomor antrean diberikan saat disetujui; booking lama dipertahankan sampai reschedule disetujui; pendaftaran menunggu boleh ditarik pasien kapan saja; odontogram tersembunyi dari pasien kecuali ditampilkan dokter. |
| 62 | Anggota keluarga pindah akun | **Ya**, anak/anggota keluarga dapat pindah ke akun sendiri beserta riwayatnya. |
| 63 | Daftar kondisi gigi odontogram | **Disetujui** sesuai daftar pada ODONTO-02. |
| 64 | Teks persetujuan data | Tim membuat **draf** agar development berlanjut; teks resmi dapat diubah **Superadmin melalui aplikasi**. |

`*` Penomoran hasil diskusi 27-31 mengalami pergeseran. Baris tersebut merekam maksud jawaban yang kemudian sudah dipertegas pada pertanyaan 32-33 dan keputusan-keputusan berikutnya; **bukan** mengarang pilihan huruf pada pertanyaan yang tidak memilikinya.

## 18. Traceability ke Dokumen Sumber

### 18.1 Tiga kelompok kebutuhan pasar

| Referensi sumber | Uraian dokumen awal | Implementasi PRD terkait |
|---|---|---|
| **MR-1** (SRS hal. 4-5) | Registrasi akun, pilih dokter, jadwal sesi | AUTH, BOOK, portal pasien, dokter/cabang |
| **MR-2** (SRS hal. 4-5) | Pembatasan kuota dan ketersediaan real-time | SCHED, BOOK, QUEUE, LIVE; default 5, jumlah dapat diubah sesuai keputusan terbaru |
| **MR-3** (SRS hal. 4-5) | Dashboard operasional dan edukasi/saran tindak lanjut | REPORT, MED, FILE, notifikasi dan kontrol |

**Catatan sumber:** Lampiran Form 1a (SRS hal. 18) merumuskan MR dengan redaksi berbeda: formulir tidak diulang, estimasi kedatangan/antrean, dan rekomendasi tindak lanjut di akun. PRD ini mempertahankan substansinya melalui registrasi satu kali, antrean yang terlihat pasien, dan saran kontrol di portal. **Algoritme estimasi waktu masuk ruang praktik yang presisi belum disepakati**; jangan mengklaim fitur prediksi waktu pasti sudah diputuskan.

### 18.2 Kebutuhan teknis (Engineering Requirements)

| ER | Batas/aturan dari SRS hal. 5 | PRD / pengujian |
|---|---|---|
| **ER-1.1** | Pembuatan akun dan login <=4 menit | AUTH-01/02, KPI-04, NFR-02, TC-06 |
| **ER-1.2** | Pilih dokter-sesi-konfirmasi <=4 menit | BOOK-01/02/06, KPI-05, NFR-03, TC-01 |
| **ER-1.3** | Halaman jadwal <=3 detik untuk 50 pengguna | NFR-04, TC-38 |
| **ER-2.1** | Menolak 100% booking yang melewati kuota, pada sumber maks. 5 | SCHED-07/09, BOOK-04, TC-02/16/17; batas baru mengikuti kuota sesi terkonfigurasi |
| **ER-2.2** | Sisa kuota berubah di layar <=3 detik | LIVE-02/04, NFR-06/07, TC-31; polling 2 detik dan uji end-to-end |
| **ER-2.3** | Satu booking aktif/pasien/sesi; cancel hingga 1 jam sebelum sesi; kuota kembali | BOOK-03/07/08, BR-01/04/05, TC-03/18/19 |
| **ER-3.1** | Rekap otomatis <=5 detik; rekap pekerjaan asisten <=30 menit/hari | REPORT-01/09, NFR-08/09, TC-04/35 |
| **ER-3.2** | Password hash, HTTPS TLS >=1.2, akses data medis oleh petugas berwenang | AUTH, ACCESS, MED, FILE, NFR-10/11/12/17, TC-05/09/30/36 |

### 18.3 Keterkaitan dengan PMP

| Rujukan PMP | Kontribusi pada PRD |
|---|---|
| Bab 1: Introduction | Alasan, tujuan bisnis dan fitur produk |
| Bab 2: Scope Management | Lingkup, deliverable, WBS, acceptance criteria, keterlibatan stakeholder |
| Bab 3: Time/Schedule | Target 2 bulan/62 hari, jadwal kerja dan kebijakan perubahan |
| Bab 4: Cost Management | Anggaran rencana Rp1.000.000 dan risiko perlu rekonsiliasi tabel |
| Bab 5: Quality Management | Code review, black-box testing, persetujuan kebutuhan, UAT |
| Bab 6: Human Resource | Peran tim proyek; **berbeda dari role aplikasi RBAC** |
| Bab 7: Communication | Komunikasi stakeholder, ClickUp, WhatsApp tim, email dan rapat |
| Bab 8: Risk Management | Risiko jadwal dokter berubah, masalah komunikasi, kebocoran data, keterbatasan sumber daya |
| Bab 9: Procurement | Rencana cloud hosting/domain dan database/SSL; belum menjadi pilihan provider final |
| Bab 10: Stakeholder Management | drg. Heidi Mariska sebagai sponsor/PIC klinik; jalur review dan UAT |

### 18.4 Standar dan dokumen rujukan sebagaimana tertulis di SRS

1. ISO/IEC 25010:2023, model kualitas produk perangkat lunak.
2. SOP Pendaftaran Pasien Poli Gigi Dr. Edrizal, dokumen internal tidak dipublikasikan.
3. OWASP Application Security Verification Standard (ASVS) versi yang dirujuk dokumen SRS.
4. Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi.
5. Peraturan Menteri Kesehatan Nomor 24 Tahun 2022 tentang Rekam Medis.

**Tidak ada klaim bahwa isi lengkap SOP internal klinik telah tersedia:** PDF hanya **merujuk** SOP, bukan melampirkan keseluruhan dokumen SOP. Detail pembagian sesi, aturan terlambat/no-show, dan proses identifikasi pasien yang tidak tertulis eksplisit tetap ditandai terbuka.

## 19. Definition of Done dan Persetujuan

### 19.1 Definition of Done per fitur

Sebuah fitur baru dianggap selesai apabila:

- [ ] Implementasi frontend dan backend sesuai requirement ID dan business rules yang berlaku.
- [ ] Authorization role, konteks dokter/cabang/pasien, dan delegasi/approval diperiksa di server.
- [ ] Validasi input, jalur sukses, kosong, gagal, konflik dan retry diuji.
- [ ] Perubahan penting masuk audit log tanpa mengekspos secret atau data klinis ke log umum.
- [ ] Halaman responsif, dapat digunakan keyboard, tidak mengandalkan warna saja.
- [ ] Uji otomatis kritis dibuat, code review diselesaikan, hasil uji manual dicatat.
- [ ] Dokumentasi endpoint/DB dan instruksi operasional diperbarui.
- [ ] Tidak ada bug kritis yang belum diselesaikan atau disetujui secara sadar untuk fase yang aman.

### 19.2 Definition of Done untuk pilot keseluruhan

- [ ] Requirement yang **disepakati** dalam bagian 6 telah dibangun; usulan teknis dapat disesuaikan tanpa mengubah perilaku produk.
- [ ] TC-01 sampai TC-54 yang relevan telah dijalankan pada build aktual dan ada bukti hasilnya.
- [ ] Target ER-1.1 sampai ER-3.2 diverifikasi pada lingkungan uji yang jelas; deviasi terdokumentasi.
- [ ] UAT dokter/asisten di klinik dilaksanakan; ada berita acara dan penyelesaian temuan.
- [ ] Aturan pemulihan manual telah diputuskan (v1.3, D-24: tanpa SOP, wajib isian cara verifikasi + alasan); aturan keterlambatan dan titik acuan sudah diputuskan pada v1.1.
- [ ] Risiko **password sementara bersama + tidak ada verifikasi HP** tercatat sebagai risiko yang diterima klinik, dan kontrol minimal (paksa ganti password, batas login, audit) terbukti berjalan.
- [ ] Teks resmi persetujuan data telah ditetapkan Superadmin melalui aplikasi (draf bagian 12.7 dipakai selama development).
- [ ] Dokumen privasi, akses medis, retensi, dan prosedur insiden disiapkan/ditinjau pihak yang berwenang.
- [ ] Seed, migration, log, koneksi Baileys, dan dokumentasi local/setup berhasil diuji.
- [ ] Manual pengguna, dokumentasi teknis, source code, serta laporan akhir diserahkan sesuai PMP.

### 19.3 Kriteria persetujuan dokumen

**Baseline PRD:** isi yang ditandai **[DISEPAKATI]** bersumber dari percakapan dan boleh dijadikan pekerjaan tim. Isi **[USUL TEKNIS]** harus di-review oleh tech lead saat desain detail. Isi **[TERBUKA]** harus mendapat keputusan sebelum fitur/deployment yang bergantung padanya diaktifkan. Dokumen ini **belum** menjadi berita acara persetujuan formal dari pihak klinik.

| Pemeriksa | Peran persetujuan | Status |
|---|---|---|
| PIC klinik (drg. Heidi Mariska) | Validasi alur klinik, privasi, keterlambatan, medis dan UAT | Belum ditandatangani |
| Project Manager | Scope, biaya, jadwal, dan serah terima | Belum ditandatangani |
| Tech Lead / tim developer | Feasibility, DB, keamanan, integrasi dan test | Belum ditandatangani |
| QA | Traceability, test plan, evidence dan acceptance | Belum ditandatangani |

---

## Penutup

PRD ini adalah **baseline kebutuhan produk yang lengkap berdasarkan kedua PDF dan 64 keputusan diskusi** (v1.2; disesuaikan v1.3 oleh D-27; diselaraskan dengan kode v1.4 oleh D-276; kalimat persetujuan halaman Daftar v1.5 oleh D-280). Fokusnya membangun website registrasi, antrean, operasional klinik, rekam pemeriksaan, tindak lanjut, dan pelaporan dengan Laravel React Starter Kit + MySQL; OTP memakai service Baileys terpisah; dan data antrean/kuota disegarkan tanpa reload halaman. Setiap keputusan yang belum didukung sumber eksplisit dibedakan sebagai usulan atau pertanyaan terbuka. **Keberhasilan uji di PDF dan tercapainya KPI bisnis tidak otomatis dianggap terbukti untuk implementasi baru**.

**Nama file sumber:** `SRS_Poli_PROTEIN.pdf` dan `Project_Management_Plan_Poli_Gigi.docx.pdf`.

