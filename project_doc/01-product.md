# Produk — visi, ruang lingkup, peran, NFR dan KPI, DoD

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: produk ini untuk apa dan siapa, apa yang termasuk dan tidak termasuk, bagaimana tiap peran memakainya, seberapa baik ia harus bekerja (KPI, NFR), dan kapan sebuah fitur atau pilot dianggap selesai (DoD). |
| Sumber kebenaran | `routes/web.php`, `routes/staff.php`, `routes/admin.php`, `routes/settings.php`, `routes/polling.php`, `config/clinic.php`, `app/Enums/`. Rincian perilaku ada di `domains/*/spec.md` (pemilik tiap aturan). |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md) · [08-roadmap-status.md](08-roadmap-status.md) · [09-open-items.md](09-open-items.md) · [02-architecture.md](02-architecture.md) · [04-security-privacy.md](04-security-privacy.md) · [06-testing.md](06-testing.md) · [07-environments.md](07-environments.md) · [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) |

Berkas ini adalah ringkasan produk. Aturan rinci tiap fitur ditulis di dokumen domain pemiliknya dan **tidak disalin ke sini**; di sini hanya ada arah, batas, dan tautan. ID kebutuhan (mis. `BOOK-03`, `REPORT-01`, `NFR-05`, `KPI-07`, `ER-2.1`, `TC-31`) dipertahankan sebagai jejak. Istilah didefinisikan di domain pemiliknya; daftar istilah ada di [README.md](README.md) §Indeks istilah.

## Visi

Aplikasi web untuk Poli Gigi Klinik Dr. Edrizal Anis yang menggantikan ketergantungan pada pendaftaran langsung (*walk-in*) dan pencatatan antrean manual.

- **Pasien** membuat akun (nama lengkap, nomor HP, sandi), masuk dengan nomor HP, mendaftarkan diri atau anggota keluarga dalam satu akun, memilih dokter dan sesi hingga 12 bulan ke depan, melihat sisa kuota, mengajukan pendaftaran yang kemudian disetujui petugas, mendapat nomor antrean, melihat antrean yang sedang dilayani, membatalkan atau mengganti jadwal sesuai aturan, dan membaca ringkasan pemeriksaan serta rekomendasi kontrol yang diizinkan tenaga medis.
- **Asisten dokter dan dokter** mengelola persetujuan pendaftaran, jadwal dan sesi, kuota (nilai awal 5 pasien per sesi), antrean, check-in, status pelayanan, lampiran, laporan, dan tindak lanjut. Pendaftaran walk-in dan pengubahan jadwal janji pasien oleh staf dijalankan asisten dokter atau admin, bukan dokter.
- **Dokter** mengundang dan mengelola asistennya, mengurus jadwal dan sesi, mengambil keputusan klinis, mengisi catatan termasuk odontogram, memutuskan permintaan perubahan dari asisten, dan mengatur bagian catatan yang terlihat oleh pasien.
- **Superadmin** tersedia sejak awal; peran Admin (Admin cabang) opsional. Hak akses memakai RBAC dengan batas dokter, cabang, dan pasien ([domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) §4).

Semua fitur yang disepakati termasuk cakupan versi pertama; pengerjaannya tetap bertahap menurut dependensi teknis ([08-roadmap-status.md](08-roadmap-status.md)).

### Prinsip produk

| Prinsip | Artinya |
|---|---|
| Satu sumber data operasional | Pendaftaran online dan pendaftaran oleh staf masuk ke jadwal, antrean, dan laporan yang sama. |
| Satu akun untuk satu keluarga | Satu nomor HP mengelola beberapa pasien; setiap pasien tetap punya Nomor Rekam Medis dan riwayat sendiri ([domains/01-auth-account/spec.md](domains/01-auth-account/spec.md)). |
| Pendaftaran disaring petugas | Pasien bebas mengajukan selama kuota ada; asisten dokter atau dokter yang menyetujui ([domains/04-booking/spec.md](domains/04-booking/spec.md)). |
| Fleksibel mengikuti klinik | Dokter, cabang, pola praktik, durasi sesi, kuota, dan toleransi pasien terlambat tidak dikunci statis ([domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md)). |
| Antrean tidak berhenti karena pasien absen | Asisten dapat melewati atau mengembalikan pasien yang terlambat dan masih dapat dilayani ([domains/05-queue/spec.md](domains/05-queue/spec.md)). |
| Kewenangan klinis jelas | Dokter mengedit data medis langsung (tercatat); asisten mengedit hanya lewat delegasi yang sah atau permintaan persetujuan dokter ([domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md)). |
| Data sensitif tertutup secara bawaan | Berkas medis privat; tampilan pasien mengikuti visibilitas yang dikonfigurasi; akses petugas dan admin diperiksa di server ([04-security-privacy.md](04-security-privacy.md)). |
| Perubahan data tanpa muat ulang halaman | Antrean dan sisa kuota disegarkan berkala; rancangan dan interval ada di [02-architecture.md](02-architecture.md#polling). |

### Hasil yang diharapkan per pengguna

| Pengguna | Hasil |
|---|---|
| Pasien | Cepat mendaftar, tahu kuota dan status antrean, menerima ringkasan serta saran kontrol di akun. |
| Asisten | Cepat memasukkan pasien online dan offline, mengelola sesi dan antrean, dan membuat laporan tanpa rekap berulang. |
| Dokter | Punya jadwal dan asisten yang terkoordinasi, memelihara rekam kunjungan, memberi tindak lanjut, dan menyetujui perubahan klinis. |
| Superadmin | Mampu mengoperasikan, mengamankan, memantau, dan mengatur seluruh sistem. |
| Pihak klinik | Pelayanan lebih tertib dengan audit, data, dan KPI yang dapat diukur. |

## Masalah

Angka berikut berasal dari dokumen proyek awal (SRS), **bukan pengukuran ulang**:

- Pendaftaran masih mengandalkan pasien datang langsung dan pencatatan manual.
- Waktu tunggu dilaporkan sekitar 45–60 menit; pada need statement SRS, 40% pasien disebut mengeluh (wawancara klinik tahun 2026).
- Asisten menghabiskan sekitar 3 jam per hari untuk pencatatan dan rekap antrean.
- Pasien tidak punya informasi kuota dan kepastian sesi yang memadai sebelum datang.
- Data antrean, kunjungan, dan instruksi tindak lanjut rentan tersebar atau salah catat.

**Sumber kebutuhan.** Dua dokumen proyek (SRS dan rencana manajemen proyek) dan keputusan user selama diskusi dan penyusunan dokumen. Berkas `SRS_Poli_PROTEIN.pdf` sebenarnya berjudul "Laporan Akhir Proyek Teknologi Informasi"; kebutuhan MR dan ER di dalamnya tetap menjadi sumber kebutuhan. Keputusan user yang berlaku ditulis di bagian "Keputusan & alasan" dokumen pemiliknya. Arti label sumber dan aturan bila dokumen saling bertentangan: [README.md](README.md) §Label sumber dan §Aturan dokumen.

## Ruang lingkup/non-goal

### Batas pilot

- **Satu klinik** untuk pilot, dengan struktur data yang mendukung banyak cabang dan banyak dokter; sistem tunggal organisasi (bukan multi-tenant).
- **Web responsif** (desktop dan ponsel); bukan aplikasi mobile native.
- **Lingkungan awal:** pengembangan lokal; akses publik menyusul setelah persyaratan keamanan dipenuhi ([07-environments.md](07-environments.md#lokal)). Hosting publik belum dipilih ([OQ-14](09-open-items.md#oq-14)).
- **Data pasien nyata dilarang** di lingkungan yang belum diamankan; data demo selalu fiktif ([04-security-privacy.md](04-security-privacy.md#privasi), [07-environments.md](07-environments.md#seeder-per-lingkungan)).
- Data sensitif mengikuti kebijakan dan hukum Indonesia yang berlaku, termasuk UU Pelindungan Data Pribadi dan regulasi rekam medis.
- Klinik pilot memiliki dokter PIC (drg. Heidi Mariska) sebagai sponsor proyek; ia bukan satu-satunya dokter pengguna.

### Termasuk versi pertama

| Kelompok | Cakupan | Rincian |
|---|---|---|
| Akun dan identitas | Daftar dan masuk dengan nomor HP dan sandi; profil dapat dilengkapi kemudian. Akun pasien buatan petugas dengan sandi sementara yang wajib diganti. Akun keluarga (satu nomor HP, beberapa pasien). Nomor Rekam Medis otomatis. Identitas pasien opsional (NIK, tanggal lahir, jenis kelamin, alamat). Persetujuan pasien atas penyimpanan dan pemrosesan data saat daftar. Lupa sandi lewat OTP WhatsApp atau reset manual oleh petugas. | [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md) |
| Organisasi dan hak akses | RBAC (Pasien, Asisten, Dokter, Admin cabang, Superadmin); banyak dokter; hubungan dokter–asisten lewat undangan; satu organisasi dengan banyak cabang. | [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) |
| Jadwal dan sesi | Jadwal rutin dan khusus, penerbitan sesi otomatis dan manual, kuota bawaan 5 yang dapat diubah, lama sesi diatur petugas. | [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) |
| Pendaftaran | Pendaftaran hingga 12 bulan ke depan, persetujuan petugas, anti-overbooking, pencegahan pendaftaran ganda, pembatalan dan ubah jadwal, walk-in oleh asisten atau admin. | [domains/04-booking/spec.md](domains/04-booking/spec.md) |
| Antrean | Nomor antrean otomatis, perubahan urutan oleh petugas, check-in, panggil, Terlambat otomatis, Tidak Hadir yang dikonfirmasi petugas, tampilan nomor yang sedang dilayani. | [domains/05-queue/spec.md](domains/05-queue/spec.md) |
| Rekam medis | Catatan kunjungan dengan bidang klinis fleksibel, catatan internal, tindak lanjut dan kontrol, hak edit dokter, delegasi atau permintaan persetujuan untuk perubahan dari asisten, semua perubahan tercatat, lampiran privat (JPG, JPEG, PNG, PDF; maksimal 10 MB per berkas; beberapa berkas per kunjungan). Odontogram dengan penomoran FDI. | [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md), [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md) |
| Kalender asisten | Kalender per jam untuk asisten sebagai halaman pertama asisten. | [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md) |
| Notifikasi | Notifikasi dalam website (jadwal, status antrean, perubahan, kontrol, hasil persetujuan) dan pemberitahuan WhatsApp (lihat [WhatsApp](#whatsapp-saat-ini-dan-yang-disetujui)). | [domains/09-notifications/spec.md](domains/09-notifications/spec.md) |
| Laporan dan audit | Dashboard dan laporan harian, mingguan, bulanan; filter dan statistik; ekspor PDF, XLSX, CSV; audit log; pengaturan sistem. | [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md), [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) |

Hubungan dengan tiga kebutuhan pasar di SRS: **MR-1** (daftar akun, pilih dokter, jadwal sesi) dipenuhi domain 01, 03, 04; **MR-2** (pembatasan kuota dan ketersediaan *real-time*) domain 03, 04, 05 dan polling; **MR-3** (dashboard operasional dan saran tindak lanjut) domain 04, 06, 08, 10. Estimasi jam masuk ruang praktik yang presisi **belum disepakati**: produk tidak menjanjikan prediksi waktu pasti; yang ada adalah perkembangan antrean dan, bila dipasang petugas, keterangan jadwal mundur ([domains/05-queue/spec.md](domains/05-queue/spec.md) §1).

### Tidak termasuk (non-goal)

- Aplikasi Android atau iOS native; pembayaran online, kasir, dan billing; klaim asuransi atau BPJS; telemedicine dan video call; diagnosis oleh AI.
- Pengingat jadwal sebelum hari-H lewat SMS, email, atau WhatsApp. Ini berbeda dari OTP dan dari pemberitahuan WhatsApp atas perubahan pendaftaran ([WhatsApp](#whatsapp-saat-ini-dan-yang-disetujui)).
- Platform multi-tenant untuk beberapa organisasi klinik independen.
- Integrasi sistem rekam medis eksternal, termasuk SATUSEHAT, dan DICOM.
- Pembaruan layar lewat WebSocket, Reverb, atau Pusher: pembaruan memakai polling HTTP saja ([02-architecture.md](02-architecture.md#polling)).
- Layar TV atau display antrean publik di ruang tunggu; informasi antrean cukup di akun pasien dan dashboard petugas.
- Migrasi massal rekam medis historis: belum disepakati; jalur impor tidak diasumsikan.
- Fitur dan halaman yang tidak tertulis di dokumen ini atau di `domains/*/spec.md`: tidak dibuat tanpa usulan yang disetujui ([_root/AGENTS.md](_root/AGENTS.md)).

### Ditunda

Cadangan otomatis data tidak dibangun di versi pertama (nomor kebutuhan OPS-06, NFR-16, dan TC-37 tidak dipakai; nomor tidak digeser). Namun prosedur cadangan lampiran pasien wajib diatur saat produksi ([07-environments.md](07-environments.md#cadangan-lampiran-pasien)). Uji beban, uji keamanan resmi, UAT bersama klinik, dan manual pengguna ditunda; sebaiknya selesai sebelum data nyata. Daftar dan statusnya: [08-roadmap-status.md](08-roadmap-status.md#yang-ditunda).

## Peran ringkas

Rincian role, permission, dan matriks hak akses: [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) §2 dan §4.2.

| Peran | Tugas ringkas | Halaman pertama |
|---|---|---|
| Pasien | Profil dan keluarga sendiri; daftar, batalkan, ganti jadwal sesuai aturan; melihat antrean dan notifikasi; membaca riwayat dan bagian catatan yang boleh ditampilkan. | Beranda pasien |
| Asisten | Hanya untuk pasangan dokter dan cabang dari undangan yang diterima: mendaftarkan pasien, jadwal, persetujuan, antrean, laporan, lampiran, mengajukan edit klinis. | Kalender asisten |
| Dokter | Jadwal sendiri, mengundang asisten, antrean pasien sendiri, mengisi dan mengedit data medis, memutuskan delegasi dan permintaan perubahan. | Dashboard petugas |
| Admin cabang | Pengelolaan operasional cabang yang ditetapkan Superadmin; tanpa akses rekam medis. | Dashboard petugas |
| Superadmin | Mengelola sistem, pengguna, role, klinik dan cabang, konfigurasi, audit; tanpa akses rekam medis. | Dashboard petugas |

**Halaman pertama berbeda per peran: dokter dan admin = kartu angka + daftar sesi; asisten = kalender, rekap N janji temu.** Pemetaan lengkap kebutuhan `REPORT-01` per peran: [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) §3; dashboard petugas: [domains/04-booking/spec.md](domains/04-booking/spec.md) §4.13; kalender: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md).

Aturan peran yang berlaku di seluruh produk:

- **Hak hanya dari role** (ditambah cabang Admin, profil dokter, dan penugasan asisten). Izin langsung per akun tidak ada.
- **Dokter tanpa asisten** memegang seluruh kemampuan operasional asisten untuk praktiknya sendiri, sehingga sistem tetap berjalan bila dokter belum mengundang asisten. Pengecualian: pendaftaran walk-in dan pengubahan jadwal janji pasien oleh staf dijalankan asisten atau admin, bukan dokter murni. Akun yang juga berperan asisten, admin, atau Superadmin tetap memegang tugas peran itu.
- **Superadmin tidak mengakses rekam medis.** Hak klinis hanya dari role dokter dan penugasan asisten ([domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md)).
- **Admin cabang** bertugas di cabang yang ditetapkan; Admin tanpa cabang tidak berwenang atas apa pun. Admin cabang boleh mengelola cabangnya sendiri: membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu (tunduk aturan zona waktu), status, dan jam buka cabangnya, serta mengundang asisten. Admin cabang tidak membaca atau mengubah rekam medis, tidak menambah cabang, dan tidak mengatur akun Admin lain (hanya Superadmin). Rinciannya di [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md#43-admin-cabang); aplikasi belum menerapkan perluasan ini ([Disetujui, belum diterapkan di kode](#disetujui-belum-diterapkan-di-kode)).
- **Superadmin pertama** dibuat dengan perintah saat instalasi, bukan oleh seeder ([domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) §4.4).

## Fitur per domain

Satu atau dua kalimat per domain. Aturan, status, dan kebutuhan lengkap ada di `spec.md` masing-masing; tidak disalin di sini.

- **01 Auth dan akun** — Daftar dan masuk dengan nomor HP, akun keluarga, sandi sementara, lupa sandi lewat OTP atau reset manual, pengaturan akun, dan identitas pasien. [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md)
- **02 Akses dan organisasi** — Role dan hak akses, klinik, cabang, Admin cabang, dokter dan cabang praktiknya, undangan dan penugasan asisten, pengelolaan pengguna. Jam buka cabang adalah fitur yang disetujui (lihat [Disetujui, belum diterapkan di kode](#disetujui-belum-diterapkan-di-kode)). [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md)
- **03 Jadwal dan sesi** — Jadwal rutin dan pengecualian, penerbitan dan perubahan sesi, kuota, jadwal publik, toleransi pasien terlambat, dan jadwal mundur sesi. [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md)
- **04 Pendaftaran** — Pendaftaran online dan walk-in, persetujuan, pembatalan, ubah jadwal, beranda pasien, dan dashboard petugas. [domains/04-booking/spec.md](domains/04-booking/spec.md)
- **05 Antrean** — Check-in, panggil, selesai, Terlambat, Tidak Hadir, pemulihan dan urutan antrean, serta ringkasan sesi publik. [domains/05-queue/spec.md](domains/05-queue/spec.md)
- **06 Rekam medis** — Kunjungan, catatan medis dan visibilitasnya bagi pasien, permintaan perubahan dan delegasi edit, tindak lanjut, lampiran, riwayat, dan PDF ringkasan kunjungan. [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md)
- **07 Odontogram** — Odontogram per kunjungan (nomor FDI, permukaan gigi), data periodontal, jenis gigi, dan katalog kondisi gigi. [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md)
- **08 Kalender asisten** — Kalender per jam dengan sesi dan janji temu, panel bertumpuk, wizard pemeriksaan, dan panel walk-in. [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md)
- **09 Notifikasi** — Lonceng dan panel notifikasi dalam website serta pemberitahuan WhatsApp atas perubahan pendaftaran. [domains/09-notifications/spec.md](domains/09-notifications/spec.md)
- **10 Laporan dan audit** — Laporan operasional dengan ekspor PDF, XLSX, CSV; audit log yang membatasi isi klinis. [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md)
- **11 Pengaturan admin** — Pengaturan sistem, teks persetujuan berversi, dan halaman WhatsApp admin. [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md)
- **12 Service WhatsApp** — Service Node terpisah untuk pengiriman WhatsApp beserta kontrak dan klien di sisi Laravel. [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md)

### WhatsApp: saat ini dan yang disetujui

**Di aplikasi sekarang:** WhatsApp (service Node terpisah dengan satu nomor, satu sesi) hanya dipakai untuk **OTP lupa sandi**. Perubahan status pendaftaran diberitahukan hanya lewat notifikasi dalam website.

**Disetujui, belum diterapkan di kode** (rincian teknis tidak di sini):

- **Pemberitahuan perubahan pendaftaran lewat WhatsApp:** saat pendaftaran disetujui, ditolak, dipindah, dibatalkan (oleh petugas, otomatis oleh sistem, atau karena sesi dibatalkan), dan Tidak Hadir. Petugas melihat pop-up konfirmasi "Kirim"; pembatalan otomatis oleh sistem dikirim otomatis. Isi pesan memuat data jadwal dan alasan petugas, tanpa data klinis. Gagal kirim tidak membatalkan perubahan; petugas diberi peringatan. Notifikasi website tetap ada sebagai cadangan. [domains/09-notifications/spec.md](domains/09-notifications/spec.md) §4.4–§4.10.
- **Penerima:** pasien tanpa akun ke nomornya sendiri; anggota keluarga bernomor HP sendiri (kolom opsional) ke anggota dan akun induk, nomor yang sama dikirimi sekali. [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md) §4.
- **Satu nomor utama aplikasi untuk OTP** (diatur Superadmin) **dan satu nomor per cabang untuk pemberitahuan** (diatur Admin cabang atau dibantu Superadmin). Cabang tanpa nomor memakai nomor utama. Admin cabang boleh mengatur WhatsApp cabangnya. [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md).
- **OTP yang jujur dan anti-enumerasi:** halaman menampilkan hasil kirim nyata tanpa membuka apakah nomor terdaftar; jeda kirim ulang bertahap (aturan di [01-auth-account AUTH-11](domains/01-auth-account/spec.md#3-kebutuhan)); pesan gagal menyebut kontak bantuan klinik. Pengaturan baru "Nomor bantuan klinik" dan kolom opsional "Nomor kontak cabang" dipakai di pesan. [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md), [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md).
- **Pemantauan:** lonceng otomatis saat sambungan bermasalah cukup lama dan saat pulih (batasnya di pemilik); halaman "Antrean pesan WhatsApp" (hitung mundur, Kirim sekarang, Kirim ulang); masa simpan catatan pengiriman diatur seperti masa simpan audit. [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md), [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md).
- **Tidak ada** panduan darurat bila nomor diblokir dan tidak ada daftar nomor yang diizinkan di laptop; risiko akun tidak resmi diterima ([04-security-privacy.md](04-security-privacy.md#privasi-whatsapp)).

### Disetujui, belum diterapkan di kode

Ringkasan aturan produk utama yang sudah diputuskan; daftar lengkap pekerjaan kode ada di [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah). Pemilik rincian tertaut.

| Hal | Isi produk | Pemilik |
|---|---|---|
| Kuota per cabang | Batas kuota maksimal 10 pasien per sesi, dapat diubah, dalam bentuk tabel per cabang: Superadmin menetapkan bawaan, menerapkan ke semua atau satu cabang, dan melihat kuota semua cabang beserta perubahannya; Admin cabang hanya cabangnya. | [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md), [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) |
| Tempat pasien Tidak Hadir | Dikembalikan ke kuota. Petugas tetap boleh memulihkan pasien itu ke antrean melebihi kuota setelah peringatan "sesi sudah penuh" dan konfirmasi. | [domains/04-booking/spec.md](domains/04-booking/spec.md) §4.2, [domains/05-queue/spec.md](domains/05-queue/spec.md) |
| Hak Admin cabang | Admin cabang boleh mengelola cabangnya sendiri (akun dokter dan asisten, dokter dan hubungannya ke cabang, zona waktu, status, dan jam buka cabang, undangan asisten) dan memasang jadwal mundur di cabangnya; tidak boleh membaca atau mengubah rekam medis, menambah cabang, atau mengatur akun Admin lain. Dokter yang juga praktik di cabang lain: Admin cabang hanya mengatur hubungan dokter itu dengan cabangnya. | [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md#43-admin-cabang) |
| Jam buka cabang | Tiap cabang punya jam buka per hari dan pengecualian per tanggal (tutup atau buka lebih lama). Semua sesi harus berada di dalam jam buka; sesi manual paling jauh 12 bulan ke depan. Hari tanpa baris jam buka berarti tutup; cabang tanpa baris sama sekali "belum diatur" dan sesi baru ditolak. Jam buka yang menyempit membatalkan sesi kosong di luar jam; sesi berpasien tidak disentuh dan masuk daftar "perlu ditangani". | [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md), [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) |
| Jadwal mundur (keterlambatan) | Siapa pun yang boleh menjalankan antrean sebuah praktik dapat memasang "Jadwal mundur" pada sesi di hari sesi: sejumlah menit dan alasan pilihan. Batas Terlambat pasien ikut digeser; pasien yang sudah Terlambat tidak kembali otomatis. Tanda hanya dapat dipasang pada sesi yang masih punya pasien belum dilayani, dan hilang sendiri saat semua pasien sesi itu selesai dilayani atau hari sesi berakhir. Antrean yang melewati jam praktik tetap bisa dijalankan dengan tanda "Melewati jam praktik"; tanpa pemindahan atau pembatalan otomatis. Pasien dan layar umum melihat "Jadwal mundur sekitar N menit" tanpa alasan. Pemberitahuan WhatsApp jenis baru ditawarkan lewat pop-up. Laporan menambah empat angka (sesi berjadwal mundur, rata-rata menit, rata-rata lama pemeriksaan, pasien mulai diperiksa setelah jam praktik). Toleransi pasien terlambat wajib diisi saat jadwal atau sesi pertama dibuat dan dibatasi sepanjang jam praktik dokter. | [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md), [domains/05-queue/spec.md](domains/05-queue/spec.md), [domains/09-notifications/spec.md](domains/09-notifications/spec.md), [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) |
| Sesi dan pasien tidak bentrok | Sesi satu dokter tidak boleh beririsan (lintas cabang, di semua jalur). Satu pasien tidak boleh punya dua pendaftaran aktif yang jamnya beririsan; anggota keluarga dihitung sebagai pasien lain. | [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md), [domains/04-booking/spec.md](domains/04-booking/spec.md) §4.3 |
| Sesi dibatalkan | Pendaftaran aktif di sesi yang dibatalkan dibatalkan otomatis, kuota kembali, dan pasien diberi tahu. | [domains/04-booking/spec.md](domains/04-booking/spec.md) §4.9 |
| Masa simpan catatan aktivitas | Diatur per kelompok oleh Superadmin; kelompok Rekam medis, Berkas medis, Hak ubah rekam medis, dan Pengaturan sistem terkunci selamanya. | [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) §4.4, [04-security-privacy.md](04-security-privacy.md#kelompok-dan-masa-simpan) |
| Katalog tindakan | Angka tindakan di laporan baru sah bila ada katalog tindakan; sampai itu laporan menandainya "dari teks bebas, belum sah". Rancangan katalog terbuka. | [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md), [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md) |
| Perbandingan riwayat satu gigi | Fitur perbandingan riwayat satu gigi antarkunjungan; bentuk perilakunya disetujui user dulu. | [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md) |

## NFR & KPI

Target adalah **target proyek**, bukan bukti. Keberhasilan lima test case di SRS (TC-01 sampai TC-05, 27 Oktober 2026) tidak otomatis membuktikan fitur tambahan, kinerja lapangan, UAT klinik, atau target bisnis. Kondisi uji yang harus dicatat bersama hasil: perangkat dan browser, koneksi, jumlah pengguna, volume data, server, waktu server dan klien, pola beban, serta median dan p95; satu kali uji di localhost tidak membuktikan SLA di klinik. Target performa (rekap dashboard, pekerjaan rekap, bagian performa TC-31, TC-38) **belum terbukti**: [OQ-112](09-open-items.md#oq-112); uji beban ditunda ([08-roadmap-status.md](08-roadmap-status.md#yang-ditunda)). Bukti per kebutuhan dan NFR: [06-testing.md](06-testing.md#bukti-kebutuhan-tc-dan-nfr); hal yang belum diuji: [06-testing.md](06-testing.md#yang-belum-diuji).

### KPI

| Kode | Sasaran | Baseline atau target | Cara ukur | Status |
|---|---|---|---|---|
| KPI-01 | Memangkas waktu tunggu klinik | Turun hingga 50% dari baseline 45–60 menit | Observasi waktu pasien check-in sampai dipanggil, sebelum dan sesudah pilot | Target, belum terbukti |
| KPI-02 | Mengurangi pekerjaan rekap asisten | Dari ±3 jam menjadi maksimal 30 menit per hari | Catat waktu kerja rekap nyata | Target (ER-3.1) |
| KPI-03 | Meningkatkan potensi kunjungan ulang | 20–30% (target proyek) | Tetapkan cohort, ukur kunjungan ulang sebelum dan sesudah | Target, belum terbukti |
| KPI-04 | Alur daftar akun dan masuk | Maksimal 4 menit | Uji tugas pengguna (ER-1.1) | Target |
| KPI-05 | Alur pilih dokter, pilih sesi, konfirmasi | Maksimal 4 menit | Uji tugas pengguna (ER-1.2) | Lulus pada SRS; perlu uji build aktual |
| KPI-06 | Kinerja halaman jadwal | ≤ 3 detik dengan 50 pengguna bersamaan | Uji beban (ER-1.3) | Target; uji beban ditunda |
| KPI-07 | Ketepatan kapasitas | 100% transaksi melebihi kuota ditolak | Uji berurutan dan paralel (ER-2.1) | Target |
| KPI-08 | Kesegaran sisa kuota | Perubahan terlihat ≤ 3 detik pada kondisi uji | Ukur dari commit server sampai tampilan klien lain berubah (ER-2.2) | Target dengan risiko polling |
| KPI-09 | Rekap dashboard | Tampil ≤ 5 detik | Uji dengan data realistis (ER-3.1) | Target, belum terbukti |
| KPI-10 | Keamanan minimum | Sandi di-hash, HTTPS TLS ≥ 1.2 pada lingkungan yang diakses, akses berbasis peran | Uji keamanan (ER-3.2) | Wajib sebelum pilot dengan data nyata |

### Kebutuhan teknis dari SRS (ER)

| ER | Aturan dari SRS | Terkait |
|---|---|---|
| ER-1.1 | Membuat akun dan masuk ≤ 4 menit | AUTH-01, AUTH-02, KPI-04, NFR-02, TC-06 |
| ER-1.2 | Pilih dokter, sesi, konfirmasi ≤ 4 menit | BOOK-01, BOOK-02, BOOK-06, KPI-05, NFR-03, TC-01 |
| ER-1.3 | Halaman jadwal ≤ 3 detik untuk 50 pengguna | NFR-04, TC-38 |
| ER-2.1 | Menolak 100% pendaftaran yang melewati kuota; batas mengikuti kuota sesi yang diatur | SCHED-07, SCHED-09, BOOK-04, TC-02, TC-16, TC-17 |
| ER-2.2 | Sisa kuota berubah di layar ≤ 3 detik | LIVE-02, LIVE-04, NFR-06, NFR-07, TC-31 |
| ER-2.3 | Satu pendaftaran aktif per pasien per sesi; batal mandiri hingga 1 jam sebelum sesi; kuota kembali | BOOK-03, BOOK-07, BOOK-08, BR-01, BR-04, BR-05, TC-03, TC-18, TC-19 |
| ER-3.1 | Rekap otomatis ≤ 5 detik; pekerjaan rekap asisten ≤ 30 menit per hari | REPORT-01, REPORT-09, NFR-08, NFR-09, TC-04, TC-35 |
| ER-3.2 | Sandi di-hash, HTTPS TLS ≥ 1.2, akses data medis hanya petugas berwenang | AUTH, ACCESS, MED, FILE, NFR-10, NFR-11, NFR-12, NFR-17, TC-05, TC-09, TC-30, TC-36 |

### NFR

| ID | Aspek | Kebutuhan atau target | Cara validasi |
|---|---|---|---|
| NFR-01 | Responsif | Berfungsi di browser ponsel dan desktop modern | Uji viewport dan keyboard (lebar 390, 768, 1440 px) |
| NFR-02 | Daftar dan masuk | Selesai ≤ 4 menit (ER-1.1) | Uji tugas pengguna |
| NFR-03 | Pendaftaran | Pilih dokter, sesi, konfirmasi ≤ 4 menit (ER-1.2) | Uji tugas pengguna |
| NFR-04 | Halaman jadwal | ≤ 3 detik untuk 50 pengguna bersamaan (ER-1.3) | Uji beban; catat p95 dan perangkat uji |
| NFR-05 | Konsistensi kuota | 100% pendaftaran melebihi kuota ditolak (ER-2.1) | Uji beban dan permintaan paralel |
| NFR-06 | Kesegaran sisa kuota | Terlihat di klien aktif ≤ 3 detik (ER-2.2) | Ukur dari commit sampai tampilan kedua berubah |
| NFR-07 | Refresh parsial | Polling 2 detik untuk antrean dan kuota; 10 detik untuk area lain | Network tab; uji UI tanpa muat ulang penuh |
| NFR-08 | Dashboard | Rekap tampil ≤ 5 detik (ER-3.1) | Uji dengan data realistis |
| NFR-09 | Efisiensi rekap | Maksimal 30 menit per hari (ER-3.1) | Pengamatan kerja petugas saat pilot |
| NFR-10 | Keamanan transport | HTTPS dengan TLS ≥ 1.2 untuk akses non-lokal; lokal boleh HTTP | Periksa sertifikat dan protokol di staging dan produksi |
| NFR-11 | Sandi | Hash aman, pembatasan percobaan masuk, wajib ganti untuk akun sementara | Uji database, kontrol endpoint, test negatif |
| NFR-12 | Otorisasi | Hak role, lingkup, delegasi, dan visibilitas diterapkan di server | Test IDOR, silang cabang, pasien lain, dokter lain |
| NFR-13 | Lampiran medis | Berkas privat, tipe terbatas, ≤ 10 MB, akses terotorisasi | Unggah negatif; akses URL langsung; unduh tanpa izin |
| NFR-14 | Keandalan | Batas waktu, coba ulang terbatas, status galat jelas untuk service WhatsApp dan polling | Simulasi service mati, putus, tersambung ulang |
| NFR-15 | Keutuhan audit | Perubahan medis, jadwal, antrean, izin, reset, dan ekspor terlacak | Periksa catatan aktivitas setelah tiap aksi |
| NFR-17 | Privasi | Portal pasien tidak menampilkan catatan atau berkas yang disembunyikan maupun data pasien lain | Uji API dan serialisasi respons |
| NFR-18 | Penggunaan data | Tidak ada data pasien nyata di setup lokal yang belum diamankan; data demo hanya fiktif dan hanya di lokal, testing, dan staging, tidak pernah di produksi | Periksa lingkungan dan fixture |

Nomor NFR-16 tidak dipakai. Standar aksesibilitas: WCAG 2.1 AA ([design/06-accessibility.md](design/06-accessibility.md)). Standar dan regulasi yang dirujuk SRS: ISO/IEC 25010:2023, SOP Pendaftaran Pasien Poli Gigi Dr. Edrizal (dokumen internal; isinya **tidak** tersedia di repo), OWASP ASVS, UU Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi, dan Permenkes Nomor 24 Tahun 2022 tentang Rekam Medis. Pemetaan ke checklist keamanan: [04-security-privacy.md](04-security-privacy.md#privasi).

## DoD

### Fitur dianggap selesai bila

- [ ] Frontend dan backend sesuai ID kebutuhan dan aturan bisnis yang berlaku di `spec.md` domainnya.
- [ ] Otorisasi role, konteks dokter, cabang, dan pasien, serta delegasi atau persetujuan diperiksa di server.
- [ ] Validasi input; jalur sukses, kosong, gagal, konflik, dan coba ulang diuji.
- [ ] Perubahan penting masuk audit log tanpa membuka rahasia atau data klinis ke log umum.
- [ ] Halaman responsif, dapat dipakai dengan keyboard, tidak mengandalkan warna saja.
- [ ] Test otomatis kritis dibuat (lebih dulu, sempat merah), review selesai, hasil uji manual dicatat ([06-testing.md](06-testing.md#kriteria-lulus)).
- [ ] Dokumen pemilik topik dan instruksi operasional diperbarui di perubahan yang sama ([README.md](README.md) §Aturan dokumen).
- [ ] Tidak ada bug kritis yang belum diselesaikan atau belum disetujui secara sadar.

### Pilot keseluruhan dianggap selesai bila

- [ ] Kebutuhan yang disepakati telah dibangun; usulan teknis boleh disesuaikan tanpa mengubah perilaku produk.
- [ ] TC yang relevan telah dijalankan pada build aktual dengan bukti hasil; target ER-1.1 sampai ER-3.2 diverifikasi di lingkungan uji yang jelas, dan penyimpangan terdokumentasi.
- [ ] UAT bersama klinik terlaksana: ada berita acara dan temuan terselesaikan (lihat UAT di bawah).
- [ ] Pemulihan akun manual (reset oleh dokter, asisten, atau Superadmin tanpa SOP, dengan isian cara verifikasi dan alasan, tercatat di audit) dan aturan keterlambatan telah diputuskan ([domains/01-auth-account/spec.md](domains/01-auth-account/spec.md), [domains/05-queue/spec.md](domains/05-queue/spec.md)).
- [ ] Risiko "sandi awal bersama" tercatat sebagai risiko yang diterima klinik dan kontrol minimal (wajib ganti sandi, batas percobaan masuk, audit) terbukti berjalan ([04-security-privacy.md](04-security-privacy.md#sandi-awal-bersama)).
- [ ] Teks resmi persetujuan data telah ditetapkan Superadmin lewat aplikasi. Teks versi 1 yang aktif sekarang memuat placeholder alamat dan nomor kontak klinik; mengganti teks itu adalah syarat sebelum data nyata ([domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md), [OQ-138](09-open-items.md#oq-138), [OQ-18](09-open-items.md#oq-18)).
- [ ] Dokumen privasi, akses medis, retensi, dan prosedur insiden disiapkan dan ditinjau pihak berwenang ([OQ-10](09-open-items.md#oq-10), [04-security-privacy.md](04-security-privacy.md)).
- [ ] Seed, migrasi, log, sambungan WhatsApp, dan dokumentasi setup lokal berhasil diuji ([07-environments.md](07-environments.md#lokal)).
- [ ] Manual pengguna, dokumentasi teknis, kode sumber, dan laporan akhir diserahkan.

### UAT

UAT dilakukan bersama klinik (minimal dokter PIC dan asisten) setelah seluruh pekerjaan selesai, dengan skenario nyata dan data uji aman; ini bukan demonstrasi tampilan. Bukti minimum: daftar skenario beserta langkah, hasil aktual, tanggal, penguji, perangkat, versi build, bug tersisa, dan berita acara penerimaan atau penolakan. "UAT lulus" tidak boleh ditulis sebelum bukti untuk build itu ada. Cara dan alur: [06-testing.md](06-testing.md#uat).

### Tahapan dan keluaran minimum

Urutan implementasi (bukan baseline jadwal). Status per milestone ada di [08-roadmap-status.md](08-roadmap-status.md).

| Tahap | Keluaran minimum |
|---|---|
| A. Persiapan dan analisis | Kebutuhan dan kriteria penerimaan disetujui |
| B. Infrastruktur lokal | Stack pengembangan berjalan dari petunjuk setup ([07-environments.md](07-environments.md#menyiapkan-lokal)) |
| C. Akun dan organisasi | Modul akun dan organisasi teruji |
| D. Jadwal dan pendaftaran | Ketersediaan sesi dan anti-overbooking teruji |
| E. Antrean | Operasional antrean ujung ke ujung teruji |
| F. Medis dan tindak lanjut | Alur klinis dan hak akses teruji |
| G. Laporan dan operasional | Laporan dan kontrol sistem teruji |
| H. QA dan keamanan | Bukti uji, catatan bug, hasil QA |
| I. UAT dan penerapan | Berita acara UAT, manual pengguna, rencana go-live |
| J. Serah terima | Kode sumber, konfigurasi aman, manual, laporan dan bukti serah terima |

### Artefak yang harus tersedia

| Artefak | Letak |
|---|---|
| Kode Laravel dan React, serta service Node WhatsApp terpisah dengan batas jelas | Repo; batas dan struktur: [02-architecture.md](02-architecture.md) |
| Petunjuk setup lokal (queue, scheduler, storage, service WhatsApp) dan contoh `.env` tanpa rahasia | [07-environments.md](07-environments.md#lokal), [07-environments.md](07-environments.md#env) |
| Migrasi, seeder, test kebijakan, dokumentasi ERD | [03-data-model.md](03-data-model.md#3-erd-ringkas-lintas-domain), `domains/*/data.md` |
| Spesifikasi polling dan kontrak internal service WhatsApp dengan keadaan galat | [02-architecture.md](02-architecture.md#polling), [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) |
| Suite test (unit, integrasi, fitur, uji ujung ke ujung untuk alur kritis) | [06-testing.md](06-testing.md) |
| Panduan pengguna per peran (termasuk langkah reset manual) dan prosedur pairing ulang WhatsApp | Lokasi diputuskan saat pekerjaan dimulai; status di [08-roadmap-status.md](08-roadmap-status.md#yang-ditunda) |
| Laporan QA, bukti UAT, catatan keamanan, penanganan insiden | Belum ada; ditunda ([08-roadmap-status.md](08-roadmap-status.md#yang-ditunda)); checklist: [04-security-privacy.md](04-security-privacy.md) |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan D-xx hanya di bagian ini.

- D-26 — cadangan otomatis ditunda di luar versi pertama; alasan tidak tertulis di sumber.
- D-477 — lampiran pasien tetap di disk privat server tanpa alamat publik, bukan di awan, dan cadangannya wajib diatur saat produksi; alasan: diputuskan sekarang agar penyimpanan berkas pasien tidak menunggu produksi.
- D-266 — dokter murni tidak membuat walk-in dan tidak memindah jadwal pasien; alasan: dokter difokuskan pada tindakan dan rekam medis.
- D-439 — hak hanya dari role dan lingkupnya, izin langsung per akun dihapus, Superadmin tanpa rekam medis; alasan: batas wewenang klinis dan operasional harus jelas dan tidak meluas.
- D-440 — Admin cabang diarahkan boleh mengelola cabangnya sendiri dan arah itu dirinci di D-546; alasan: user menyatakan Admin cabang "seharusnya boleh melakukan apapun di sistem cabangnya".
- D-546 — Admin cabang boleh mengelola cabangnya sendiri tetapi tidak membaca atau mengubah rekam medis, tidak menambah cabang, dan tidak mengatur akun Admin lain; alasan: user memilih "Ya, dengan batas" atas arah D-440, dan akun Admin hanya diatur Superadmin supaya Admin cabang tidak dapat menaikkan haknya sendiri.
- D-545 — Admin cabang boleh memasang, mengubah, dan menghapus jadwal mundur hanya di cabangnya; alasan: antrean cabangnya sudah menjadi haknya.
- D-464 — halaman pertama berbeda per peran (dokter dan admin kartu angka dan daftar sesi, asisten kalender dan rekap N janji temu); alasan: user meminta kalimat ini ada di dokumen produk karena asisten memakai kalender tanpa kartu angka.
- D-453 — perubahan pendaftaran diberitahukan lewat WhatsApp dengan pop-up konfirmasi bagi petugas; alasan: user menilai semua perubahan status pendaftaran seharusnya sampai ke WhatsApp pasien.
- D-478 — OTP menampilkan hasil kirim nyata dengan anti-enumerasi dan kirim ulang bertahap; alasan: pasien perlu tahu bila kode gagal terkirim tanpa membuka nomor mana yang terdaftar.
- D-479 — kontak bantuan klinik (pengaturan Superadmin) dan nomor kontak cabang ditambahkan; alasan: pasien perlu tahu siapa yang dihubungi bila pengiriman gagal.
- D-480 — kiriman otomatis untuk anggota bernomor HP ke anggota dan akun induk, dan alasan petugas ikut dikirim dengan petunjuk; alasan: pilihan user (alasan ikut dikirim bukan rekomendasi); data klinis tetap tidak dikirim.
- D-481 — nomor utama aplikasi untuk OTP dan nomor per cabang untuk pemberitahuan, serta Admin cabang mengatur WhatsApp cabangnya; alasan: user ingin tiap cabang menyiapkan nomornya sendiri.
- D-482 — lonceng sambungan WhatsApp bermasalah dan halaman "Antrean pesan WhatsApp"; alasan: user meminta petugas bisa memaksa kirim dan melihat hitung mundur pesan terjadwal.
- D-483 — service WhatsApp punya antrean dan database sendiri; alasan: pilihan user supaya idempotensi tahan restart.
- D-484 — tanpa panduan darurat nomor diblokir dan tanpa daftar nomor yang diizinkan di laptop; alasan: pilihan user (bukan rekomendasi); risiko akun tidak resmi diterima.
- D-466 — kuota maksimal 10 pasien per sesi dalam tabel per cabang; alasan: pilihan user supaya Superadmin dapat menerapkan massal dan melihat kuota semua cabang.
- D-475 — tempat pasien Tidak Hadir dikembalikan ke kuota dan pemulihan melebihi kuota diperbolehkan dengan konfirmasi; alasan: tempat itu seharusnya bisa dipakai pasien lain.
- D-503 — jam buka cabang per hari dan pengecualian per tanggal membatasi semua sesi; alasan: sesi manual tanpa batas dapat dibuat di luar waktu cabang beroperasi.
- D-515 — hari tanpa jam buka berarti tutup, cabang tanpa baris "belum diatur", dan jam yang menyempit membatalkan sesi kosong; alasan: arti data kosong tidak boleh ditebak.
- D-489 — sesi satu dokter tidak boleh bentrok di jalur mana pun; alasan: user menilai ini seharusnya sejak awal dan harus dijaga sampai akarnya.
- D-491 — satu pasien hanya punya satu pendaftaran aktif pada satu waktu; alasan: seseorang tidak mungkin hadir di dua tempat sekaligus kecuali yang didaftarkan adalah anggota keluarga.
- D-436 — sesi yang dibatalkan membatalkan otomatis pendaftaran aktif di dalamnya, mengembalikan kuota, dan memberi tahu pasien; alasan tidak tertulis di sumber.
- D-520 — jadwal mundur dipasang manusia, bukan dihitung sistem; alasan: kondisi di lapangan sangat bervariasi sehingga asisten yang tahu.
- D-521 — batas Terlambat pasien memuat jadwal mundur dan toleransi dokter dan tetap dihitung dari jam mulai sesi untuk semua pasien; alasan tidak tertulis di sumber.
- D-522 — toleransi pasien terlambat wajib diisi saat jadwal atau sesi pertama dibuat dan dibatasi sepanjang jam praktik; alasan: tidak boleh ada dokter dengan sesi tanpa toleransi.
- D-523 — antrean tetap bisa dijalankan setelah jam praktik dengan tanda, tanpa pemindahan atau pembatalan otomatis; alasan: keputusan per pasien dipegang petugas.
- D-524 — jadwal mundur tampil per peran (petugas, kalender, pasien, layar umum) dan tanpa alasan bagi pasien dan layar umum; alasan tidak tertulis di sumber.
- D-525 — pemberitahuan jadwal mundur ke WhatsApp adalah jenis pemberitahuan baru yang ditawarkan lewat pop-up; alasan: memakai antrean, jeda, dan penerima yang sama dengan pemberitahuan WhatsApp lain.
- D-526 — keterlambatan hanya dicatat sebagai data (riwayat tanda, alasan, jam mulai praktik sebenarnya), tanpa pengolahan atau perkiraan otomatis; alasan: user meminta fokus pada pengumpulan data yang berdampak.
- D-527 — laporan menambah empat angka keterlambatan; alasan tidak tertulis di sumber.
- D-528 — batas jadwal mundur untuk sesi manual mengikuti rentang jam praktik dokter hari itu dan tidak melewati jam buka cabang; alasan: mencegah salah ketik tanpa angka kaku.
- D-533 — tanda jadwal mundur hilang saat semua pasien sesi selesai dilayani atau saat hari sesi berakhir, bukan saat jam selesai lewat; alasan tidak tertulis di sumber.
- D-534 — batas jadwal mundur sesi hasil jadwal dihitung per blok jadwal tempat sesi berada; alasan tidak tertulis di sumber.
- D-535 — batas toleransi dihitung dari jadwal mingguan aktif dan sesi tidak dibatalkan di semua cabang dokter; alasan: toleransi adalah milik dokter dan berlaku di semua cabang tempat ia praktik.
- D-536 — sesi lintas tengah malam tetap dapat dijalankan sampai selesai, dan pasien yang tersisa muncul di kartu "perlu ditangani" dengan dua aksi; alasan tidak tertulis di sumber.
- D-463 — target performa (rekap, pekerjaan rekap, TC-31 bagian performa, TC-38) dicatat "belum terbukti"; alasan: belum pernah diukur dan target serta jadwal ukur diputuskan user.
- D-473 — uji beban dan uji keamanan resmi hanya ditunda, sebaiknya selesai sebelum data nyata; alasan: target performa baru dapat dibuktikan dengan uji itu.
- D-465 — teks persetujuan versi 1 yang aktif memuat placeholder dan wajib diganti sebelum data nyata; alasan: teks resmi dan telaah hukum belum ada.
- D-413 — sandi awal bersama untuk akun buatan petugas dan akun demo staging adalah risiko yang diterima; alasan tidak tertulis di sumber (pilihan user, bukan rekomendasi penulis dokumen).
- D-414 — seeder demo berjalan di lokal, testing, dan staging, tidak di produksi; alasan: data demo fiktif tidak boleh berada di produksi.
- D-467 — standar aksesibilitas tetap WCAG 2.1 AA; empat kriteria WCAG 2.2 menjadi usulan; alasan tidak tertulis di sumber.
- D-451 — masa simpan catatan aktivitas diatur per kelompok oleh Superadmin dengan empat kelompok terkunci; alasan: kelompok rekam medis harus tetap tersimpan selamanya.
- D-476 — angka tindakan baru sah bila ada katalog tindakan; alasan: angka yang dihitung dari teks bebas belum sah.
- D-445 — fitur perbandingan riwayat satu gigi antarkunjungan dibuat (ODONTO-04); alasan tidak tertulis di sumber.
- D-474 — satu pemilik per topik; bila dokumen bertentangan berhenti dan lapor; alasan: user menilai dokumen yang tidak sinkron sebagai masalah serius. Aturannya ada di [README.md](README.md) §Aturan dokumen.
- D-541 — tanda jadwal mundur hilang saat hari sesi berakhir, bukan saat pergantian tanggal, supaya batas Terlambat tidak menyusut di tengah sesi lintas tengah malam.
- D-542 — tanda jadwal mundur hanya dapat dipasang pada sesi yang punya pasien belum dilayani, karena tanda itu hanya bermakna bagi mereka.

## Hal terbuka

Detail dan nomor di [09-open-items.md](09-open-items.md); pekerjaan kode yang menunggu: [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah).

| Hal | Rujukan |
|---|---|
| Infrastruktur publik, hosting, dan biaya | [OQ-14](09-open-items.md#oq-14) |
| Kebijakan retensi, hak pasien atas salinan rekam medis, dan penghapusan data nyata | [OQ-10](09-open-items.md#oq-10) |
| Teks resmi persetujuan data dan telaah hukum; cara mengganti teks versi 1 | [OQ-18](09-open-items.md#oq-18), [OQ-138](09-open-items.md#oq-138) |
| Target performa belum terbukti; target dan jadwal ukur | [OQ-112](09-open-items.md#oq-112) |
| Prosedur cadangan dan pemulihan untuk produksi | [OQ-139](09-open-items.md#oq-139) |
| Tinjauan privasi teks persetujuan untuk pemberitahuan WhatsApp | [OQ-161](09-open-items.md#oq-161) |
| Rancangan katalog tindakan | [OQ-160](09-open-items.md#oq-160) |
| Empat kriteria WCAG 2.2 AA | [OQ-155](09-open-items.md#oq-155) |
| Estimasi jam masuk ruang praktik yang presisi | Belum disepakati; tidak dijanjikan (lihat [Ruang lingkup/non-goal](#ruang-lingkupnon-goal)) |
